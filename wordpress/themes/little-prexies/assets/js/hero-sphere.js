/**
 * Hero "inside the sphere" gallery.
 *
 * A wall of photo tiles in a brick pattern, bent onto the inside of a sphere around the camera
 * (partly: uCurve blends between a flat wall and the sphere so the bend stays gentle). The wall
 * wraps endlessly in both directions. Drag with the mouse (or sideways with a finger) to look
 * around; the movement eases toward where you let go, Lenis-style, with a little fling.
 *
 * Each tile gets a colour wash (the accent red, blue, purple, teal, gold or slate). Near the
 * pointer the wash lifts and the photo shows in its own colours.
 */
import * as THREE from 'three';

const vert = /* glsl */ `
  uniform vec2 uPos;        // tile centre on the wall (arc length), after wrapping
  uniform float uRadius;
  uniform float uCurve;     // 0 = flat wall, 1 = full sphere
  uniform float uReveal;    // intro, 0..1.2
  uniform float uMaxDist;
  varying vec2 vUv;
  varying float vShow;
  varying float vEdge;

  void main() {
    vUv = uv;
    // intro: tiles grow in from the middle outward
    float d = length(uPos) / uMaxDist;
    vShow = smoothstep(d * 0.55, d * 0.55 + 0.45, uReveal);
    float s = mix(0.6, 1.0, vShow);

    vec2 g = uPos + position.xy * s;
    float th = g.x / uRadius;
    float ph = g.y / uRadius;
    vec3 sphere = vec3(sin(th) * cos(ph), sin(ph), -cos(th) * cos(ph)) * uRadius;
    vec3 wall = vec3(g, -uRadius);
    vec3 p = mix(wall, sphere, uCurve);

    vEdge = clamp(length(g) / uMaxDist, 0.0, 1.0);
    gl_Position = projectionMatrix * viewMatrix * vec4(p, 1.0);
  }
`;

const frag = /* glsl */ `
  precision highp float;
  uniform sampler2D uTex;
  uniform float uImgAspect;
  uniform float uPlaneAspect;
  uniform float uLoaded;
  uniform vec3 uTint;
  uniform float uTintAmt;
  uniform vec2 uMouse;      // pointer in pixels (gl_FragCoord space)
  uniform float uSpot;      // spotlight radius in pixels (0 = off)
  uniform float uFade;      // scroll-out darkening
  uniform float uShift;     // drag speed → colour split
  varying vec2 vUv;
  varying float vShow;
  varying float vEdge;

  vec2 cover(vec2 uv) {
    vec2 s = vec2(min(uPlaneAspect / uImgAspect, 1.0), min(uImgAspect / uPlaneAspect, 1.0));
    return (uv - 0.5) * s + 0.5;
  }

  void main() {
    vec2 uv = cover(vUv);
    vec3 col;
    col.r = texture2D(uTex, uv + vec2(uShift, 0.0)).r;
    col.g = texture2D(uTex, uv).g;
    col.b = texture2D(uTex, uv - vec2(uShift, 0.0)).b;
    col = mix(vec3(0.09, 0.09, 0.11), col, uLoaded);

    float lum = dot(col, vec3(0.299, 0.587, 0.114));
    // colour wash: a duotone from near-black to the tint, with a little of the photo's own colour
    // like a colour-blend layer over a black-and-white print: shadows stay dark, mids and lights take the tint
    float l = smoothstep(0.0, 0.9, lum);
    vec3 wash = uTint * (0.22 + l * 1.55) + vec3(l * 0.16);
    wash = mix(wash, col, 0.1);
    vec3 tinted = mix(col * 0.85, wash, uTintAmt);

    // the wash lifts near the pointer
    float spot = uSpot > 0.0 ? 1.0 - smoothstep(uSpot * 0.35, uSpot, distance(gl_FragCoord.xy, uMouse)) : 0.0;
    vec3 outCol = mix(tinted, col * 1.02, spot * 0.85);

    // darker toward the edges of the view, and as the page scrolls away
    outCol *= mix(1.0, 0.6, smoothstep(0.45, 1.0, vEdge));
    outCol *= 1.0 - uFade;

    // thin dark seam inside each tile so neighbours read as separate prints
    vec2 e = min(vUv, 1.0 - vUv);
    outCol *= mix(0.35, 1.0, smoothstep(0.0, 0.008, min(e.x, e.y)));

    gl_FragColor = vec4(outCol, vShow);
  }
`;

/* deterministic random, so the layout is the same on every visit */
function rng(seed) {
  let s = seed >>> 0;
  return () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);
}

export function createHeroSphere(canvas, urls, { onProgress, reduced = false } = {}) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
  } catch (e) {
    return null;
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
  renderer.setClearColor(0x0b0b0c, 1);

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(52, 1, 0.1, 100);
  camera.position.set(0, 0, 0);

  // ---- the wall ----
  const R = 10;            // sphere radius
  const TW = 2.7, TH = 2.7; // tile size (arc length)
  const GAP = 0.03;
  const COLS = 10, ROWS = 6; // even ROWS: the brick offset must line up when the wall wraps
  const WT = COLS * (TW + GAP);
  const HT = ROWS * (TH + GAP);
  const maxDist = Math.hypot(WT, HT) * 0.42;

  const css = getComputedStyle(document.documentElement);
  const accent = css.getPropertyValue('--red').trim() || '#c8102e';
  const palette = [accent, '#1f5fb4', '#6c3aa8', '#2a8a74', '#b0852c', '#5b6680', '#2b3f86', '#8a2f6b'].map((c) => new THREE.Color(c));

  const unique = [...new Set(urls)];
  const n = unique.length;
  const rand = rng(2026);

  // ---- textures (one per photo, shared by its tiles) ----
  const manager = new THREE.LoadingManager();
  const loader = new THREE.TextureLoader(manager);
  loader.setCrossOrigin('anonymous');
  manager.onProgress = (_u, loaded, total) => onProgress && onProgress(loaded / total);
  const texInfo = unique.map((url) => {
    const info = { tex: null, aspect: 1, mats: [] };
    loader.load(url, (tex) => {
      tex.colorSpace = THREE.SRGBColorSpace;
      tex.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
      info.tex = tex;
      info.aspect = tex.image.width / tex.image.height;
      info.mats.forEach((m) => {
        m.uniforms.uTex.value = tex;
        m.uniforms.uImgAspect.value = info.aspect;
        m.uniforms.uLoaded.value = 1;
      });
    }, undefined, () => {});
    return info;
  });
  if (!n && onProgress) onProgress(1);

  // ---- tiles ----
  const geo = new THREE.PlaneGeometry(TW, TH, 12, 12);
  const tiles = [];
  const grid = []; // [row][col] → { photo, tint } for neighbour checks
  for (let r = 0; r < ROWS; r++) {
    grid[r] = [];
    for (let c = 0; c < COLS; c++) {
      // pick a photo and a tint that differ from the left and upper neighbours
      const near = [grid[r][c - 1], grid[r - 1] && grid[r - 1][c], grid[r - 1] && grid[r - 1][c + (r % 2 ? 1 : -1)]].filter(Boolean);
      let photo = Math.floor(rand() * Math.max(n, 1));
      for (let k = 0; k < 8 && n > 2 && near.some((x) => x.photo === photo); k++) photo = Math.floor(rand() * n);
      let tint = Math.floor(rand() * palette.length);
      for (let k = 0; k < 8 && near.some((x) => x.tint === tint); k++) tint = Math.floor(rand() * palette.length);
      grid[r][c] = { photo, tint };

      const info = texInfo[photo];
      const mat = new THREE.ShaderMaterial({
        vertexShader: vert,
        fragmentShader: frag,
        transparent: true,
        depthWrite: false,
        uniforms: {
          uTex: { value: info ? info.tex : null },
          uImgAspect: { value: info ? info.aspect : 1 },
          uPlaneAspect: { value: TW / TH },
          uLoaded: { value: info && info.tex ? 1 : 0 },
          uPos: { value: new THREE.Vector2() },
          uRadius: { value: R },
          uCurve: { value: 0.72 },
          uReveal: { value: 0 },
          uMaxDist: { value: maxDist },
          uTint: { value: palette[tint] },
          uTintAmt: { value: 0.86 + rand() * 0.12 },
          uMouse: { value: new THREE.Vector2(-9999, -9999) },
          uSpot: { value: 0 },
          uFade: { value: 0 },
          uShift: { value: 0 },
        },
      });
      if (info) info.mats.push(mat);
      const mesh = new THREE.Mesh(geo, mat);
      mesh.frustumCulled = false; // positions are set in the shader
      scene.add(mesh);
      tiles.push({
        mat,
        bx: c * (TW + GAP) + (r % 2) * (TW + GAP) / 2,
        by: (r - (ROWS - 1) / 2) * (TH + GAP),
      });
    }
  }

  // ---- state ----
  const state = {
    x: 0, y: 0, tx: 0, ty: 0,           // wall offset: current and target
    vx: 0, vy: 0,                        // drag velocity (for the fling)
    drift: reduced ? 0 : 0.0045,         // idle drift per frame
    dragging: false, curve: 0.72,
    reveal: 0, scroll: 0, running: true,
    mouse: { x: -9999, y: -9999, on: false }, spot: 0,
  };
  const wrap = (v, size) => ((((v + size / 2) % size) + size) % size) - size / 2;

  function worldPerPixel() {
    const h = canvas.clientHeight || 1;
    return (2 * R * Math.tan(THREE.MathUtils.degToRad(camera.fov / 2))) / h;
  }

  function resize() {
    const w = canvas.clientWidth, h = canvas.clientHeight;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    // narrow screens: widen the view a little so more than two tiles fit across
    camera.fov = w < h ? 64 : 52;
    camera.updateProjectionMatrix();
  }
  resize();
  window.addEventListener('resize', resize);

  // ---- drag ----
  const host = canvas.closest('[data-hero]') || canvas;
  const skip = (t) => t.closest('a, button, input, select, textarea, label, form');
  let last = null, lastT = 0, pointerId = null, touch = false;

  host.addEventListener('pointerdown', (e) => {
    if (e.button !== 0 || skip(e.target)) return;
    pointerId = e.pointerId;
    touch = e.pointerType === 'touch';
    state.dragging = true;
    state.vx = state.vy = 0;
    last = { x: e.clientX, y: e.clientY };
    lastT = performance.now();
    host.classList.add('is-dragging');
    if (!touch) { try { host.setPointerCapture(e.pointerId); } catch (err) { /* pointer already gone */ } }
  });
  host.addEventListener('pointermove', (e) => {
    const rect = canvas.getBoundingClientRect();
    const dpr = renderer.getPixelRatio();
    state.mouse.x = (e.clientX - rect.left) * dpr;
    state.mouse.y = (rect.bottom - e.clientY) * dpr;
    state.mouse.on = e.pointerType === 'mouse';
    if (!state.dragging || e.pointerId !== pointerId) return;
    const k = worldPerPixel() * 1.15;
    const dx = (e.clientX - last.x) * k;
    const dy = touch ? 0 : (e.clientY - last.y) * k; // a finger only pans sideways; up/down scrolls the page
    const now = performance.now();
    const dt = Math.max(now - lastT, 1);
    state.tx += dx;
    state.ty -= dy;
    state.vx = state.vx * 0.6 + (dx / dt) * 16 * 0.4;
    state.vy = state.vy * 0.6 + (-dy / dt) * 16 * 0.4;
    last = { x: e.clientX, y: e.clientY };
    lastT = now;
  });
  const end = (e) => {
    if (!state.dragging || (e && e.pointerId !== pointerId)) return;
    state.dragging = false;
    host.classList.remove('is-dragging');
    // fling: carry on in the direction of the drag, then ease to a stop
    if (performance.now() - lastT < 80) {
      state.tx += state.vx * 14;
      state.ty += state.vy * 14;
    }
    if (state.vx) state.drift = reduced ? 0 : Math.sign(state.vx) * 0.0045;
  };
  host.addEventListener('pointerup', end);
  host.addEventListener('pointercancel', end);
  host.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') state.mouse.on = false; });

  const io = new IntersectionObserver(([entry]) => { state.running = entry.isIntersecting; });
  io.observe(canvas);

  // ---- loop ----
  let prev = performance.now();
  function tick() {
    requestAnimationFrame(tick);
    if (!state.running) return;
    const now = performance.now();
    const dt = Math.min((now - prev) / 1000, 0.05);
    prev = now;
    const f = dt * 60;

    if (!state.dragging) state.tx += state.drift * f;
    // Lenis-style easing toward the target
    const ease = 1 - Math.exp(-dt * (state.dragging ? 9 : 4.2));
    const ddx = (state.tx - state.x) * ease;
    const ddy = (state.ty - state.y) * ease;
    state.x += ddx;
    state.y += ddy;
    const speed = Math.min(Math.hypot(ddx, ddy) / Math.max(f, 0.001), 0.6);

    // bend a touch more while moving; the colour split follows the speed
    const curveTarget = 0.72 + Math.min(speed * 0.35, 0.12);
    state.curve += (curveTarget - state.curve) * (1 - Math.exp(-dt * 5));
    const spotTarget = state.mouse.on && !state.dragging ? Math.min(canvas.width, canvas.height) * 0.22 : 0;
    state.spot += (spotTarget - state.spot) * (1 - Math.exp(-dt * 6));

    camera.rotation.x = state.scroll * 0.35;

    for (const t of tiles) {
      const u = t.mat.uniforms;
      u.uPos.value.set(wrap(t.bx + state.x, WT), wrap(t.by + state.y, HT));
      u.uCurve.value = state.curve;
      u.uReveal.value = state.reveal;
      u.uMouse.value.set(state.mouse.x, state.mouse.y);
      u.uSpot.value = state.spot;
      u.uFade.value = Math.min(state.scroll * 0.6, 0.6);
      u.uShift.value = Math.min(speed * 0.02, 0.008);
    }
    renderer.render(scene, camera);
  }
  tick();

  return {
    state,
    /** page scroll velocity from Lenis (px/frame): nudges the wall up/down */
    setVelocity(v) { if (!state.dragging) state.ty += v * 0.0025; },
    /** 0..1 progress through the hero */
    setScroll(p) { state.scroll = p; },
  };
}
