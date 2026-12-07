import { photo } from './data.js';
import { gsap, ScrollTrigger, $, $$, reduced, heroIn, reveals, accordion, bootChrome } from './common.js';

/* One visual per step, with a little UI overlay that hints at the product. */
const steps = [
  { img: '1763494392794-a07d77898569', ui: '<span class="ui-chip"><b>●</b> REC · 2nd quarter</span><span class="ui-chip">ISO 6400 · 1/1000</span>' },
  { img: '1537882111161-c3379a777c8b', ui: '<span class="ui-chip">1,284 frames</span><span class="ui-chip ui-chip--red">412 keepers</span>' },
  { img: '1663563624897-de8972d7ce93', ui: '<span class="ui-chip ui-chip--red">Live</span><span class="ui-chip">Senior Night · 412 photos</span>' },
  { img: '1770237711452-037a780f2a87', ui: '<span class="ui-chip">⌕ #13</span><span class="ui-chip"><b>2</b> photos</span><span class="ui-chip">Action</span>' },
  { img: '1774285712636-11b8e51d1287', ui: '<span class="ui-chip">Instagram Portrait · 1080 × 1350</span><span class="ui-chip ui-chip--red">↓ Download</span>' },
];

function story() {
  const imgs = $$('[data-story-img]');
  imgs.forEach((img, i) => { img.src = photo(steps[i].img, 1100, '&h=1375'); });
  const ui = $('[data-story-ui]');
  const num = $('[data-story-num]');
  const stepEls = $$('[data-step]');
  let current = -1;

  function show(i) {
    if (i === current) return;
    const dir = i > current ? 1 : -1;
    current = i;
    stepEls.forEach((s, k) => s.classList.toggle('is-active', k === i));
    ui.innerHTML = steps[i].ui;
    num.textContent = String(i + 1).padStart(2, '0');
    if (reduced) { imgs.forEach((im, k) => { im.style.opacity = k === i ? 1 : 0; }); return; }
    imgs.forEach((im, k) => {
      if (k === i) gsap.fromTo(im, { opacity: 0, scale: 1.12 }, { opacity: 1, scale: 1, duration: 1.1, ease: 'expo.out', overwrite: true });
      else gsap.to(im, { opacity: 0, duration: 0.6, ease: 'power2.out', overwrite: true });
    });
    gsap.fromTo(num, { yPercent: 60 * dir, autoAlpha: 0 }, { yPercent: 0, autoAlpha: 1, duration: 0.6, ease: 'expo.out' });
    gsap.from(ui.children, { y: 16, autoAlpha: 0, duration: 0.6, ease: 'expo.out', stagger: 0.07 });
  }

  stepEls.forEach((el, i) => {
    ScrollTrigger.create({
      trigger: el, start: 'top 55%', end: 'bottom 55%',
      onToggle: (s) => s.isActive && show(i),
    });
  });
  show(0);

  gsap.to('[data-story-rail]', {
    scaleX: 1, ease: 'none',
    scrollTrigger: { trigger: '.story__steps', start: 'top 55%', end: 'bottom 55%', scrub: true },
  });
}

function clock() {
  if (reduced) { gsap.set('[data-clock-line]', { scaleX: 1 }); return; }
  gsap.to('[data-clock-line]', {
    scaleX: 1, ease: 'none',
    scrollTrigger: { trigger: '[data-clock]', start: 'top 80%', end: 'top 30%', scrub: true },
  });
  gsap.from('.clock__marks li', {
    autoAlpha: 0, y: 40, duration: 1, ease: 'expo.out', stagger: 0.15,
    scrollTrigger: { trigger: '[data-clock]', start: 'top 80%' },
  });
}

function schools() {
  const img = $('[data-schools-img]');
  img.src = photo('1611000273610-f4fb9c7fd0be', 1400);
  if (reduced) return;
  gsap.fromTo(img, { yPercent: -6 }, {
    yPercent: 6, ease: 'none',
    scrollTrigger: { trigger: '.schools', start: 'top bottom', end: 'bottom top', scrub: true },
  });
}

bootChrome();
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn();
story();
clock();
schools();
accordion();
reveals();
