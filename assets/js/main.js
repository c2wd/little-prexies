import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger.js';
import Lenis from 'lenis';
import { photo, heroPhotos, sports, galleries, cropPresets, downloadSizes } from './data.js';
import { createHeroGL } from './hero-gl.js';

gsap.registerPlugin(ScrollTrigger);

const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => [...c.querySelectorAll(s)];
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

/* ------------------------------------------------------------------ */
/* Render data-driven sections                                         */
/* ------------------------------------------------------------------ */
function renderContent() {
  $('[data-sports]').innerHTML = sports.map((s, i) => `
    <li class="sport-row" data-img="${photo(s.img, 700)}">
      <a href="#galleries" data-cursor="view">
        <span class="sport-row__idx">${String(i + 1).padStart(2, '0')}</span>
        <span class="sport-row__name">${s.name}</span>
        <span class="sport-row__season">${s.season}</span>
        <span class="sport-row__count"><b>${s.galleries}</b> galleries</span>
      </a>
    </li>`).join('');

  $('[data-reel-track]').innerHTML = galleries.map((g) => `
    <article class="card">
      <a class="card__media" href="#find" data-cursor="view">
        <img src="${photo(g.img, 900)}" alt="${g.title}: ${g.meta}" loading="lazy" decoding="async">
        <span class="card__badge">${g.meta}</span>
        <span class="card__count">${g.count}<small>Photos</small></span>
      </a>
      <h3 class="card__title">${g.title}</h3>
      <div class="card__meta"><span>${g.date}</span><span>Open gallery →</span></div>
    </article>`).join('') + `
    <article class="card card--end">
      <h3>Every<br>game.<br><span class="outline">Every<br>season.</span></h3>
      <a class="btn btn--red" href="#find"><span>All galleries</span><svg><use href="#arrow"/></svg></a>
    </article>`;

  $('[data-crop-chips]').innerHTML = cropPresets.map((p, i) => `
    <button class="chip" role="radio" aria-checked="${i === 0}" data-i="${i}">
      ${p.label}<small>${ratioLabel(p)}</small>
    </button>`).join('');

  $('[data-sizes]').innerHTML = downloadSizes.map((s) => `
    <li class="size"><b>${s.label}</b><span>${s.note}</span><code>${s.px}</code></li>`).join('');

  // CTA background: 6 columns of photos that drift at different speeds
  const pool = [...heroPhotos, ...galleries.map((g) => g.img)];
  const cols = Array.from({ length: 6 }, (_, c) =>
    `<div>${Array.from({ length: 4 }, (_, r) =>
      `<img src="${photo(pool[(c * 4 + r) % pool.length], 400)}" alt="" loading="lazy">`).join('')}</div>`);
  $('[data-cta-bg]').innerHTML = cols.join('');

  $('[data-year]').textContent = new Date().getFullYear();
}

function ratioLabel(p) {
  if (p.label === 'Facebook Cover') return '820×312';
  return `${p.w}:${p.h}`;
}

/* ------------------------------------------------------------------ */
/* Text splitting (tiny, dependency-free)                              */
/* ------------------------------------------------------------------ */
function splitChars(el) {
  const text = el.textContent;
  el.innerHTML = [...text].map((c) => `<span class="char">${c === ' ' ? '&nbsp;' : c}</span>`).join('');
  return $$('.char', el);
}
function splitWords(el) {
  const words = el.textContent.trim().split(/\s+/);
  el.innerHTML = words.map((w) => `<span class="word">${w}</span>`).join(' ');
  return $$('.word', el);
}
function splitLines(el) {
  const parts = el.innerHTML.split(/<br\s*\/?>/i);
  el.innerHTML = parts.map((p) => `<span class="line-mask"><span class="line">${p.trim()}</span></span>`).join('');
  return $$('.line', el);
}

/* ------------------------------------------------------------------ */
/* Smooth scroll                                                       */
/* ------------------------------------------------------------------ */
let lenis = null;
function initScroll(onVelocity) {
  if (reduced) return;
  lenis = new Lenis({ lerp: 0.09, smoothWheel: true });
  lenis.on('scroll', (e) => { ScrollTrigger.update(); onVelocity && onVelocity(e.velocity); });
  gsap.ticker.add((t) => lenis.raf(t * 1000));
  gsap.ticker.lagSmoothing(0);
  lenis.stop();

  $$('a[href^="#"]').forEach((a) => a.addEventListener('click', (e) => {
    const id = a.getAttribute('href');
    if (id.length < 2) return;
    const target = $(id);
    if (!target) return;
    e.preventDefault();
    $('[data-nav]').classList.remove('is-open');
    lenis.scrollTo(target, { offset: id === '#top' ? 0 : -20, duration: 1.6 });
  }));
}

/* ------------------------------------------------------------------ */
/* Preloader + intro                                                   */
/* ------------------------------------------------------------------ */
function intro(gl, getProgress) {
  const countEl = $('[data-loader-count]');
  const bar = $('.loader__bar span');
  const chars = $$('[data-split]').flatMap(splitChars);
  const shown = { v: 0 };

  gsap.set(chars, { yPercent: 110 });
  gsap.set('[data-fade]', { autoAlpha: 0, y: 24 });
  gsap.set('.hero__meta, .hero__scroll, .nav', { autoAlpha: 0 });

  return new Promise((resolve) => {
    const start = performance.now();
    const tick = () => {
      const target = Math.max(getProgress(), Math.min((performance.now() - start) / 2600, 0.92));
      shown.v += (target - shown.v) * 0.12;
      const done = getProgress() >= 1 || performance.now() - start > 6000;
      const value = done ? Math.min(shown.v + 0.04, 1) : shown.v;
      shown.v = value;
      countEl.textContent = String(Math.round(value * 100)).padStart(3, '0');
      gsap.set(bar, { scaleX: value });
      if (value >= 0.999 && performance.now() - start > 1200) return resolve();
      requestAnimationFrame(tick);
    };
    tick();
  }).then(() => {
    const tl = gsap.timeline({
      defaults: { ease: 'expo.out' },
      onComplete: () => {
        document.body.classList.remove('is-loading');
        lenis && lenis.start();
        ScrollTrigger.refresh();
      },
    });
    tl.to('.loader__inner', { autoAlpha: 0, y: -30, duration: 0.6, ease: 'power3.in' })
      .to('.loader', { clipPath: 'inset(0 0 100% 0)', duration: 1.1, ease: 'expo.inOut' }, '-=0.1')
      .set('.loader', { display: 'none' })
      .to(gl ? gl.state : {}, { reveal: 1.1, duration: 2.0, ease: 'power3.out' }, '-=0.7')
      .to(chars, { yPercent: 0, duration: 1.4, stagger: { each: 0.045, from: 'center' } }, '<0.15')
      .to('[data-fade]', { autoAlpha: 1, y: 0, duration: 1.1, stagger: 0.1 }, '-=1.0')
      .to('.hero__meta, .hero__scroll, .nav', { autoAlpha: 1, duration: 1 }, '<');
    if (gl) {
      // a quick spin-in as the ring appears
      tl.fromTo(gl.state, { speed: 0.06 }, { speed: 0.0018, duration: 2.6, ease: 'expo.out' }, '<-1.2');
    }
  });
}

/* ------------------------------------------------------------------ */
/* Scroll scenes                                                       */
/* ------------------------------------------------------------------ */
function scenes(gl) {
  // Hero parallax out
  gsap.to('.hero__title', {
    yPercent: -30, scale: 0.92, autoAlpha: 0.2, ease: 'none',
    scrollTrigger: { trigger: '[data-hero]', start: 'top top', end: 'bottom top', scrub: true },
  });
  if (gl) {
    ScrollTrigger.create({
      trigger: '[data-hero]', start: 'top top', end: 'bottom top',
      onUpdate: (s) => gl.setScroll(s.progress),
    });
  }

  // Nav: frosted after the hero, hides on scroll down
  const nav = $('[data-nav]');
  ScrollTrigger.create({
    start: 80, end: 'max',
    onUpdate: (s) => {
      nav.classList.toggle('is-scrolled', s.scroll() > 80);
      if (!nav.classList.contains('is-open')) nav.classList.toggle('is-hidden', s.direction === 1 && s.scroll() > 600);
    },
  });

  // Ticker: endless marquee that speeds up with scroll velocity
  const track = $('[data-ticker]');
  track.innerHTML += track.innerHTML;
  const loop = gsap.to(track, { xPercent: -50, duration: 28, ease: 'none', repeat: -1 });
  ScrollTrigger.create({
    onUpdate: (s) => {
      const v = s.getVelocity() / 300;
      gsap.to(loop, { timeScale: Math.sign(v || 1) * Math.min(Math.max(Math.abs(v), 1), 6), duration: 0.2, overwrite: true });
      gsap.to(loop, { timeScale: Math.sign(v || 1), duration: 1.2, delay: 0.2 });
    },
  });

  // Manifesto: words light up as you read
  const words = splitWords($('[data-words]'));
  gsap.to(words, {
    opacity: 1, stagger: 0.08, ease: 'none',
    scrollTrigger: { trigger: '[data-words]', start: 'top 80%', end: 'bottom 45%', scrub: true },
  });

  // Count-ups
  $$('[data-count]').forEach((el) => {
    const end = +el.dataset.count;
    const suffix = el.dataset.suffix || (end >= 1000 ? '+' : '');
    const o = { v: 0 };
    gsap.to(o, {
      v: end, duration: 2.2, ease: 'expo.out',
      scrollTrigger: { trigger: el, start: 'top 90%', once: true },
      onUpdate: () => { el.textContent = Math.round(o.v).toLocaleString() + suffix; },
    });
  });

  // Section titles: line-by-line rise
  $$('[data-split-lines]').forEach((el) => {
    const lines = splitLines(el);
    gsap.from(lines, {
      yPercent: 105, duration: 1.3, ease: 'expo.out', stagger: 0.1,
      scrollTrigger: { trigger: el, start: 'top 85%' },
    });
  });

  // Sports rows
  gsap.from('.sport-row', {
    autoAlpha: 0, y: 40, duration: 1, ease: 'expo.out', stagger: 0.06,
    scrollTrigger: { trigger: '[data-sports]', start: 'top 85%' },
  });

  // Galleries: pinned horizontal travel on desktop
  const mm = gsap.matchMedia();
  mm.add('(min-width: 901px)', () => {
    const tr = $('[data-reel-track]');
    const pin = $('[data-reel]');
    const dist = () => tr.scrollWidth - (window.innerWidth - tr.getBoundingClientRect().left) + 40;
    const tween = gsap.to([tr, $('.reel__head', pin)], {
      x: () => -dist(), ease: 'none',
      scrollTrigger: { trigger: pin, start: 'top top', end: () => '+=' + dist(), pin: true, scrub: 0.8, invalidateOnRefresh: true },
    });
    // inner image parallax while travelling
    $$('.card__media img', tr).forEach((img) => {
      gsap.fromTo(img, { xPercent: -6 }, {
        xPercent: 6, ease: 'none',
        scrollTrigger: { trigger: img.closest('.card'), containerAnimation: tween, start: 'left right', end: 'right left', scrub: true },
      });
    });
  });

  // How it works
  $$('.step').forEach((step, i) => {
    ScrollTrigger.create({ trigger: step, start: 'top 80%', once: true, onEnter: () => setTimeout(() => step.classList.add('is-in'), i * 150) });
    gsap.from(step.children, {
      y: 50, autoAlpha: 0, duration: 1.2, ease: 'expo.out', stagger: 0.08, delay: i * 0.12,
      scrollTrigger: { trigger: step, start: 'top 82%' },
    });
  });

  // CTA: drifting photo columns + giant words sliding in
  $$('[data-cta-bg] > div').forEach((col, i) => {
    gsap.fromTo(col, { yPercent: i % 2 ? -12 : 4 }, {
      yPercent: i % 2 ? 4 : -12, ease: 'none',
      scrollTrigger: { trigger: '.cta', start: 'top bottom', end: 'bottom top', scrub: true },
    });
  });
  $$('[data-cta-line]').forEach((line, i) => {
    gsap.fromTo(line, { xPercent: i % 2 ? 40 : -40 }, {
      xPercent: 0, ease: 'none',
      scrollTrigger: { trigger: '.cta', start: 'top bottom', end: 'center center', scrub: true },
    });
  });

  // Footer wordmark rises
  gsap.from('[data-footer-word]', {
    yPercent: 60, autoAlpha: 0, duration: 1.6, ease: 'expo.out',
    scrollTrigger: { trigger: '.footer', start: 'top 75%' },
  });
}

/* ------------------------------------------------------------------ */
/* Sports hover image that trails the cursor                           */
/* ------------------------------------------------------------------ */
function sportsHover() {
  if (!finePointer) return;
  const float = $('[data-sports-float]');
  const img = $('img', float);
  const xTo = gsap.quickTo(float, 'x', { duration: 0.6, ease: 'power3' });
  const yTo = gsap.quickTo(float, 'y', { duration: 0.6, ease: 'power3' });
  let lastX = 0;
  // preload
  $$('.sport-row').forEach((r) => { const i = new Image(); i.src = r.dataset.img; });

  window.addEventListener('pointermove', (e) => {
    xTo(e.clientX); yTo(e.clientY);
    const dx = e.clientX - lastX; lastX = e.clientX;
    gsap.to(float, { rotate: gsap.utils.clamp(-12, 12, dx * 0.6), duration: 0.6, ease: 'power3' });
  });
  const list = $('[data-sports]');
  $$('.sport-row', list).forEach((row) => {
    row.addEventListener('pointerenter', () => {
      img.src = row.dataset.img;
      gsap.to(float, { autoAlpha: 1, scale: 1, duration: 0.5, ease: 'expo.out' });
    });
  });
  list.addEventListener('pointerleave', () => gsap.to(float, { autoAlpha: 0, scale: 0.6, duration: 0.4, ease: 'power3.in' }));
}

/* ------------------------------------------------------------------ */
/* Crop demo                                                           */
/* ------------------------------------------------------------------ */
function cropDemo() {
  const root = $('[data-crop]');
  const stage = $('.crop__stage', root);
  const img = $('[data-crop-img]', root);
  const frame = $('[data-crop-frame]', root);
  const dims = $('[data-crop-dims]', root);
  const chips = $$('.chip', root);
  img.src = photo('1786093471879-73ff8b4ba54c', 1000, '&h=1500');
  const SRC_W = 4000, SRC_H = 6000;
  let current = 0, auto = true, timer;

  function apply(i, instant) {
    current = i;
    chips.forEach((c, j) => c.setAttribute('aria-checked', String(j === i)));
    const p = cropPresets[i];
    const box = img.getBoundingClientRect();
    const st = stage.getBoundingClientRect();
    const ratio = p.w / p.h;
    // largest box of this ratio that fits inside the photo
    let w = box.width, h = w / ratio;
    if (h > box.height) { h = box.height; w = h * ratio; }
    // source pixel dims
    let sw = SRC_W, sh = sw / ratio;
    if (sh > SRC_H) { sh = SRC_H; sw = sh * ratio; }
    const cx = box.left - st.left + box.width / 2;
    const cy = box.top - st.top + box.height / 2;
    gsap.to(frame, {
      width: w, height: h, left: cx - w / 2, top: cy - h / 2,
      duration: instant ? 0 : 0.9, ease: 'expo.inOut',
    });
    const o = { w: parseInt(dims.dataset.w || SRC_W), h: parseInt(dims.dataset.h || SRC_H) };
    gsap.to(o, {
      w: sw, h: sh, duration: instant ? 0 : 0.9, ease: 'expo.inOut',
      onUpdate: () => { dims.textContent = `${Math.round(o.w)} × ${Math.round(o.h)} px`; },
    });
    dims.dataset.w = Math.round(sw); dims.dataset.h = Math.round(sh);
  }

  chips.forEach((c) => c.addEventListener('click', () => { auto = false; clearInterval(timer); apply(+c.dataset.i); }));
  const start = () => {
    apply(0, true);
    ScrollTrigger.create({
      trigger: root, start: 'top 75%', end: 'bottom top',
      onToggle: (s) => {
        clearInterval(timer);
        if (s.isActive && auto) timer = setInterval(() => apply((current + 1) % cropPresets.length), 2200);
      },
    });
  };
  if (img.complete) start(); else img.addEventListener('load', start, { once: true });
  window.addEventListener('resize', () => apply(current, true));
}

/* ------------------------------------------------------------------ */
/* Cursor + menu                                                       */
/* ------------------------------------------------------------------ */
function cursor() {
  if (!finePointer) return;
  const c = $('.cursor');
  const xTo = gsap.quickTo(c, 'x', { duration: 0.25, ease: 'power3' });
  const yTo = gsap.quickTo(c, 'y', { duration: 0.25, ease: 'power3' });
  window.addEventListener('pointermove', (e) => { xTo(e.clientX); yTo(e.clientY); });
  document.addEventListener('pointerover', (e) => {
    const view = e.target.closest('[data-cursor="view"]');
    const link = e.target.closest('a, button, input');
    c.classList.toggle('is-view', !!view);
    c.classList.toggle('is-link', !view && !!link);
  });
}
function menu() {
  const nav = $('[data-nav]');
  $('[data-menu-toggle]').addEventListener('click', () => nav.classList.toggle('is-open'));
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */
renderContent();
menu();
cursor();

let progress = 0;
const gl = createHeroGL(
  $('[data-hero-gl]'),
  heroPhotos.map((id) => photo(id, 640, '&h=880')),
  { onProgress: (p) => { progress = p; } },
);
if (!gl) progress = 1;

initScroll((v) => gl && gl.setVelocity(v));

await (document.fonts ? document.fonts.ready : Promise.resolve());

if (reduced) {
  $('.loader').style.display = 'none';
  document.body.classList.remove('is-loading');
  if (gl) gl.state.reveal = 1.1;
  splitWords($('[data-words]'));
} else {
  scenes(gl);
  await intro(gl, () => progress);
}
sportsHover();
cropDemo();
