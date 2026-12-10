/**
 * Shared by every page: smooth scroll, nav behaviour, cursor, menu, page transitions
 * and tiny text-splitting helpers. (WP: enqueue as a module dependency of each page script.)
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger.js';
import Lenis from 'lenis';
import { initSavedBadge } from './favorites.js';

gsap.registerPlugin(ScrollTrigger);

export const $ = (s, c = document) => c.querySelector(s);
export const $$ = (s, c = document) => [...c.querySelectorAll(s)];
export const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
export const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

/* ---------- text splitting ---------- */
export function splitChars(el) {
  const text = el.textContent;
  el.innerHTML = [...text].map((c) => `<span class="char">${c === ' ' ? '&nbsp;' : c}</span>`).join('');
  return $$('.char', el);
}
export function splitWords(el) {
  const words = el.textContent.trim().split(/\s+/);
  el.innerHTML = words.map((w) => `<span class="word">${w}</span>`).join(' ');
  return $$('.word', el);
}
export function splitLines(el) {
  const parts = el.innerHTML.split(/<br\s*\/?>/i);
  el.innerHTML = parts.map((p) => `<span class="line-mask"><span class="line">${p.trim()}</span></span>`).join('');
  return $$('.line', el);
}

/* ---------- smooth scroll ---------- */
export let lenis = null;
export function initScroll({ onVelocity, startStopped = false } = {}) {
  if (reduced) return null;
  lenis = new Lenis({ lerp: 0.09, smoothWheel: true });
  lenis.on('scroll', (e) => { ScrollTrigger.update(); onVelocity && onVelocity(e.velocity); });
  gsap.ticker.add((t) => lenis.raf(t * 1000));
  gsap.ticker.lagSmoothing(0);
  if (startStopped) lenis.stop();

  $$('a[href^="#"]').forEach((a) => a.addEventListener('click', (e) => {
    const id = a.getAttribute('href');
    if (id.length < 2) return;
    const target = $(id);
    if (!target) return;
    e.preventDefault();
    $('[data-nav]').classList.remove('is-open');
    lenis.scrollTo(target, { offset: id === '#top' ? 0 : -20, duration: 1.6 });
  }));
  return lenis;
}

/* ---------- nav: frosted once scrolled, hides on the way down ---------- */
export function navScroll() {
  const nav = $('[data-nav]');
  ScrollTrigger.create({
    start: 0, end: 'max',
    onUpdate: (s) => {
      const y = s.scroll();
      nav.classList.toggle('is-scrolled', y > 80);
      document.body.classList.toggle('nav-hidden', s.direction === 1 && y > 600 && !nav.classList.contains('is-open'));
      if (!nav.classList.contains('is-open')) nav.classList.toggle('is-hidden', s.direction === 1 && y > 600);
    },
  });
}

/* ---------- cursor ---------- */
export function cursor() {
  if (!finePointer) return;
  const c = $('.cursor');
  if (!c) return;
  const xTo = gsap.quickTo(c, 'x', { duration: 0.25, ease: 'power3' });
  const yTo = gsap.quickTo(c, 'y', { duration: 0.25, ease: 'power3' });
  window.addEventListener('pointermove', (e) => { xTo(e.clientX); yTo(e.clientY); });
  document.addEventListener('pointerover', (e) => {
    const link = e.target.closest('a, button, input, select');
    // [data-cursor="view"] or "drag": the big cursor with that word. A link or button *inside* such an
    // area (the hero's search) gets the normal link cursor instead.
    const area = e.target.closest('[data-cursor]');
    const view = area && (!link || link.contains(area)) ? area : null;
    if (view) c.querySelector('.cursor__label').textContent = view.dataset.cursor;
    c.classList.toggle('is-view', !!view);
    c.classList.toggle('is-drag', !!view && view.dataset.cursor === 'drag');
    c.classList.toggle('is-link', !view && !!link);
  });
  window.addEventListener('pointerdown', () => c.classList.add('is-down'));
  window.addEventListener('pointerup', () => c.classList.remove('is-down'));
}

export function menu() {
  const nav = $('[data-nav]');
  $('[data-menu-toggle]').addEventListener('click', () => nav.classList.toggle('is-open'));
}

/* ---------- page transitions: red curtain between pages ---------- */
export function pageTransitions() {
  let curtain = $('.curtain');
  if (!curtain) {
    curtain = document.createElement('div');
    curtain.className = 'curtain';
    curtain.setAttribute('aria-hidden', 'true');
    curtain.innerHTML = '<svg class="curtain__mark"><use href="#crest"/></svg>';
    document.body.append(curtain);
  }
  // Coming in: if the curtain starts closed (inner pages), lift it.
  if (curtain.classList.contains('is-closed')) {
    gsap.to(curtain, {
      yPercent: -100, duration: 1.1, ease: 'expo.inOut', delay: 0.15,
      onComplete: () => { curtain.classList.remove('is-closed'); gsap.set(curtain, { yPercent: 100 }); },
    });
  } else {
    gsap.set(curtain, { yPercent: 100 });
  }
  // Going out: drop it over the page, then navigate.
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
    const url = new URL(a.href, location.href);
    if (url.origin !== location.origin) return;
    if (url.pathname === location.pathname && url.search === location.search) return; // same page / anchor
    e.preventDefault();
    gsap.fromTo(curtain, { yPercent: 100 }, {
      yPercent: 0, duration: 0.8, ease: 'expo.inOut',
      onComplete: () => { location.href = url.href; },
    });
  });
  // Restore if the user comes back via bfcache
  window.addEventListener('pageshow', (e) => { if (e.persisted) gsap.set(curtain, { yPercent: 100 }); });
}

/* ---------- inner-page hero: letters rise, then the fades ---------- */
export function heroIn({ words = '[data-hero-word]', fades = '[data-hero-fade]', delay = 0.55 } = {}) {
  const chars = $$(words).flatMap(splitChars);
  if (reduced) return null;
  return gsap.timeline({ delay, defaults: { ease: 'expo.out' } })
    .from(chars, { yPercent: 110, duration: 1.4, stagger: 0.035 })
    .from(fades, { autoAlpha: 0, y: 24, duration: 1, stagger: 0.08 }, 0.4);
}

/* ---------- generic scroll reveals ---------- */
export function reveals() {
  $$('[data-split-lines]').forEach((el) => {
    const lines = splitLines(el);
    if (!reduced) gsap.from(lines, { yPercent: 105, duration: 1.3, ease: 'expo.out', stagger: 0.1, scrollTrigger: { trigger: el, start: 'top 85%' } });
  });
  if (reduced) return;
  // [data-reveal] children rise in as their parent enters
  $$('[data-reveal]').forEach((group) => {
    gsap.from(group.children, {
      autoAlpha: 0, y: 50, duration: 1.1, ease: 'expo.out', stagger: 0.08,
      scrollTrigger: { trigger: group, start: 'top 85%' },
    });
  });
  const year = $('[data-year]');
  if (year) year.textContent = new Date().getFullYear();
}

/* ---------- FAQ accordion (one open at a time, animated height) ---------- */
export function accordion(root = document) {
  $$('.faq__item', root).forEach((item) => {
    const btn = $('.faq__q', item);
    const panel = $('.faq__a', item);
    btn.addEventListener('click', () => {
      const open = btn.getAttribute('aria-expanded') === 'true';
      $$('.faq__item', root).forEach((other) => {
        if (other === item) return;
        const ob = $('.faq__q', other);
        if (ob.getAttribute('aria-expanded') === 'true') {
          ob.setAttribute('aria-expanded', 'false');
          gsap.to($('.faq__a', other), { height: 0, duration: reduced ? 0 : 0.5, ease: 'expo.inOut', onComplete() { this.targets()[0].hidden = true; } });
        }
      });
      btn.setAttribute('aria-expanded', String(!open));
      if (open) {
        gsap.to(panel, { height: 0, duration: reduced ? 0 : 0.5, ease: 'expo.inOut', onComplete: () => { panel.hidden = true; ScrollTrigger.refresh(); } });
      } else {
        panel.hidden = false;
        gsap.fromTo(panel, { height: 0 }, { height: 'auto', duration: reduced ? 0 : 0.6, ease: 'expo.inOut', onComplete: () => ScrollTrigger.refresh() });
      }
    });
  });
}

/* ---------- boot shared chrome for an inner page ---------- */
export function bootChrome() {
  initSavedBadge();
  menu();
  cursor();
  initScroll();
  navScroll();
  pageTransitions();
}

export { gsap, ScrollTrigger };
