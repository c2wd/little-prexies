/**
 * Hero "jumbotron ring": a slowly turning cylinder of game-day photos.
 * Cards bend to the cylinder in the vertex shader; the fragment shader keeps the
 * front cards in full color and fades the ones turning away into a red duotone.
 * Scroll velocity adds spin and an RGB split.
 */
import * as THREE from 'three';

const vert = /* glsl */ `
  uniform float uRadius;
  uniform float uVelocity;
  varying vec2 vUv;
  varying float vFront;
  void main() {
    vUv = uv;
    vec3 p = position;
    float a = p.x / uRadius;
    p.x = sin(a) * uRadius;
    p.z = cos(a) * uRadius - uRadius;
    // a little flag-wave when the ring is moving fast
    p.y += sin(a * 6.0 + uVelocity * 2.0) * uVelocity * 0.04;
    vec4 world = modelMatrix * vec4(p, 1.0);
    vFront = clamp(world.z / uRadius, -1.0, 1.0);
    gl_Position = projectionMatrix * viewMatrix * world;
  }
`;

const frag = /* glsl */ `
  precision highp float;
  uniform sampler2D uTex;
  uniform float uImgAspect;
  uniform float uPlaneAspect;
  uniform float uVelocity;
  uniform float uReveal;
  uniform float uLoaded;
  varying vec2 vUv;
  varying float vFront;

  vec2 cover(vec2 uv) {
    vec2 s = vec2(min(uPlaneAspect / uImgAspect, 1.0), min(uImgAspect / uPlaneAspect, 1.0));
    return (uv - 0.5) * s + 0.5;
  }

  void main() {
    vec2 uv = vUv;
    if (!gl_FrontFacing) uv.x = 1.0 - uv.x;
    uv = cover(uv);
    float shift = uVelocity * 0.012;
    vec3 col;
    col.r = texture2D(uTex, uv + vec2(shift, 0.0)).r;
    col.g = texture2D(uTex, uv).g;
    col.b = texture2D(uTex, uv - vec2(shift, 0.0)).b;
    col = mix(vec3(0.08), col, uLoaded);

    float lum = dot(col, vec3(0.299, 0.587, 0.114));
    vec3 ink = vec3(0.043, 0.043, 0.047);
    vec3 red = vec3(0.784, 0.063, 0.180);
    vec3 duo = mix(ink, red, smoothstep(0.05, 0.85, lum));

    float front = smoothstep(0.15, 0.92, vFront);
    vec3 outCol = mix(duo * 0.55, col * 1.04, front);
    if (!gl_FrontFacing) outCol = duo * 0.28;

    // bottom-up reveal wipe used by the intro
    float edge = smoothstep(uReveal - 0.08, uReveal, 1.0 - vUv.y);
    float alpha = 1.0 - edge;
    gl_FragColor = vec4(outCol, alpha);
  }
`;

export function createHeroGL(canvas, urls, { onProgress } = {}) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
  } catch (e) {
    return null;
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
  renderer.setClearColor(0x0b0b0c, 1);

  const scene = new THREE.Scene();
  scene.fog = new THREE.Fog(0x0b0b0c, 10, 22);
  const camera = new THREE.PerspectiveCamera(35, 1, 0.1, 100);

  const count = urls.length;
  const W = 2.2, H = 3.0, GAP = 0.32;
  const R = (count * (W + GAP)) / (Math.PI * 2);
  const baseCamZ = R + 8.2;
  camera.position.set(0, 0, baseCamZ);

  const ring = new THREE.Group();
  const tilt = new THREE.Group();
  tilt.rotation.set(0.16, 0, 0.07);
  tilt.add(ring);
  scene.add(tilt);

  const geo = new THREE.PlaneGeometry(W, H, 40, 1);
  const manager = new THREE.LoadingManager();
  const loader = new THREE.TextureLoader(manager);
  loader.setCrossOrigin('anonymous');
  manager.onProgress = (_u, loaded, total) => onProgress && onProgress(loaded / total);

  const materials = [];
  urls.forEach((url, i) => {
    const mat = new THREE.ShaderMaterial({
      vertexShader: vert,
      fragmentShader: frag,
      transparent: true,
      side: THREE.DoubleSide,
      uniforms: {
        uTex: { value: null },
        uImgAspect: { value: 2 / 3 },
        uPlaneAspect: { value: W / H },
        uRadius: { value: R },
        uVelocity: { value: 0 },
        uReveal: { value: 0 },
        uLoaded: { value: 0 },
      },
    });
    loader.load(url, (tex) => {
      tex.colorSpace = THREE.SRGBColorSpace;
      tex.anisotropy = renderer.capabilities.getMaxAnisotropy();
      mat.uniforms.uTex.value = tex;
      mat.uniforms.uImgAspect.value = tex.image.width / tex.image.height;
      mat.uniforms.uLoaded.value = 1;
    }, undefined, () => {});
    materials.push(mat);

    const mesh = new THREE.Mesh(geo, mat);
    const a = (i / count) * Math.PI * 2;
    mesh.position.set(Math.sin(a) * R, 0, Math.cos(a) * R);
    mesh.rotation.y = a;
    ring.add(mesh);
  });

  // Floating dust for depth
  const dustCount = 420;
  const pos = new Float32Array(dustCount * 3);
  for (let i = 0; i < dustCount; i++) {
    const r = R * (0.4 + Math.random() * 1.4);
    const a = Math.random() * Math.PI * 2;
    pos[i * 3] = Math.sin(a) * r;
    pos[i * 3 + 1] = (Math.random() - 0.5) * 9;
    pos[i * 3 + 2] = Math.cos(a) * r;
  }
  const dustGeo = new THREE.BufferGeometry();
  dustGeo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
  const dust = new THREE.Points(dustGeo, new THREE.PointsMaterial({
    // the accent colour (WordPress can change it), as hex
    color: new THREE.Color(getComputedStyle(document.documentElement).getPropertyValue('--red-hot').trim() || '#ff2d46'), size: 0.035, transparent: true, opacity: 0.7, depthWrite: false,
  }));
  scene.add(dust);

  // ---- state ----
  const state = {
    rot: 0, speed: 0.0018, velocity: 0, targetVel: 0,
    mx: 0, my: 0, tmx: 0, tmy: 0,
    scroll: 0, reveal: 0, running: true,
  };

  function resize() {
    const w = canvas.clientWidth, h = canvas.clientHeight;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    // pull back on narrow screens so the front card still fits
    camera.position.z = baseCamZ + (w < h ? 4.5 : 0);
    camera.updateProjectionMatrix();
  }
  resize();
  window.addEventListener('resize', resize);

  window.addEventListener('pointermove', (e) => {
    state.tmx = (e.clientX / window.innerWidth) * 2 - 1;
    state.tmy = (e.clientY / window.innerHeight) * 2 - 1;
  });

  const io = new IntersectionObserver(([entry]) => { state.running = entry.isIntersecting; });
  io.observe(canvas);

  let last = performance.now();
  const t0 = last;
  function tick() {
    requestAnimationFrame(tick);
    if (!state.running) return;
    const now = performance.now();
    const dt = Math.min((now - last) / 1000, 0.05) * 60;
    last = now;
    const elapsed = (now - t0) / 1000;

    state.velocity += (state.targetVel - state.velocity) * 0.08 * dt;
    state.targetVel *= 0.9;
    state.rot += (state.speed + state.velocity * 0.004) * dt;
    ring.rotation.y = state.rot;

    state.mx += (state.tmx - state.mx) * 0.05 * dt;
    state.my += (state.tmy - state.my) * 0.05 * dt;
    tilt.rotation.x = 0.16 + state.my * 0.06 + state.scroll * 0.35;
    tilt.rotation.z = 0.07 - state.mx * 0.04;
    camera.position.x = state.mx * 0.6;
    camera.position.y = -state.my * 0.3 - state.scroll * 1.2;
    camera.lookAt(0, -state.scroll * 1.6, 0);

    dust.rotation.y = state.rot * 0.4;
    dust.position.y = Math.sin(elapsed * 0.3) * 0.15;

    const v = Math.max(-4, Math.min(4, state.velocity));
    for (const m of materials) {
      m.uniforms.uVelocity.value = v;
      m.uniforms.uReveal.value = state.reveal;
    }
    renderer.render(scene, camera);
  }
  tick();

  return {
    state,
    /** scroll velocity from Lenis (px/frame) */
    setVelocity(v) { state.targetVel = v * 0.35; },
    /** 0..1 progress through the hero */
    setScroll(p) { state.scroll = p; },
  };
}
