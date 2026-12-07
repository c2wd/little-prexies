import { photo, sports, galleries, galleryUrl } from './data.js';
import {
  gsap, ScrollTrigger, $, $$, reduced, lenis,
  splitChars, splitLines, initScroll, navScroll, cursor, menu, pageTransitions,
} from './common.js';
import { Flip } from 'gsap/Flip.js';

gsap.registerPlugin(Flip);

const seasons = ['All', 'Fall', 'Winter', 'Spring', 'All Year'];
const bySport = (s) => galleries
  .filter((g) => g.sport === s.name)
  .sort((a, b) => Date.parse(b.date) - Date.parse(a.date));

/* ------------------------------------------------------------------ */
/* Render                                                              */
/* ------------------------------------------------------------------ */
function renderTotals() {
  const photos = galleries.reduce((n, g) => n + g.count, 0);
  $('[data-stotals]').innerHTML = [
    ['Sports', sports.length], ['Galleries', galleries.length], ['Photos', photos],
  ].map(([k, v]) => `<div><dd data-count="${v}">${v.toLocaleString()}</dd><dt>${k}</dt></div>`).join('');
}

function renderSeasons() {
  $('[data-seasons]').innerHTML = seasons.map((s) => {
    const n = s === 'All' ? sports.length : sports.filter((x) => x.season === s).length;
    return `<button class="schip" role="tab" type="button" aria-selected="${s === 'All'}" data-season="${s}">${s}<small>${n}</small></button>`;
  }).join('');
}

function renderTiles() {
  const tiles = $('[data-tiles]');
  tiles.classList.add('is-all');
  tiles.innerHTML = sports.map((s, i) => {
    const n = bySport(s).length;
    return `
    <li class="tile" data-season="${s.season}" data-flip-id="${s.slug}">
      <a href="#${s.slug}" data-cursor="view">
        <img src="${photo(s.img, i === 0 ? 1400 : 800)}" alt="" loading="${i < 3 ? 'eager' : 'lazy'}" decoding="async">
        <span class="tile__idx">${String(i + 1).padStart(2, '0')}</span>
        <span class="tile__season">${s.season}</span>
        <span class="tile__body">
          <span class="tile__name">${s.name}</span>
          <span class="tile__row"><span><b>${s.galleries}</b> galleries · ${n} posted</span><span class="tile__go">View<svg><use href="#arrow"/></svg></span></span>
        </span>
      </a>
    </li>`;
  }).join('');
}

function cardHTML(g) {
  return `
    <article class="card">
      <a class="card__media" href="${galleryUrl(g)}" data-cursor="view">
        <img src="${photo(g.img, 1000)}" alt="${g.title}: ${g.meta}" loading="lazy" decoding="async">
        <span class="card__badge">${g.level}</span>
        <span class="card__count">${g.count}<small>Photos</small></span>
      </a>
      <h3 class="card__title"><a href="${galleryUrl(g)}">${g.title}</a></h3>
      <div class="card__meta"><span>${g.date}</span><span>${g.venue}</span></div>
    </article>`;
}

function renderSections() {
  $('[data-ssecs]').innerHTML = sports.map((s, i) => {
    const list = bySport(s);
    const photos = list.reduce((n, g) => n + g.count, 0);
    return `
    <section class="ssec" id="${s.slug}" data-season="${s.season}" aria-labelledby="h-${s.slug}">
      <aside class="ssec__aside">
        <span class="ssec__idx" aria-hidden="true">${String(i + 1).padStart(2, '0')}</span>
        <h2 class="ssec__name" id="h-${s.slug}">${s.name}</h2>
        <dl class="ssec__facts">
          <div><dt>Season</dt><dd>${s.season}</dd></div>
          <div><dt>Photos posted</dt><dd>${photos.toLocaleString()}</dd></div>
        </dl>
        <p class="ssec__note">Showing the ${list.length} latest of ${s.galleries} galleries this season.</p>
        <a class="btn btn--ghost ssec__all" href="galleries.html?sport=${s.slug}"><span>All ${s.name} galleries</span><svg><use href="#arrow"/></svg></a>
      </aside>
      <div class="ssec__list">${list.map(cardHTML).join('')}</div>
    </section>`;
  }).join('');
  $('[data-year]').textContent = new Date().getFullYear();
}

/* ------------------------------------------------------------------ */
/* Season filter (GSAP Flip reflows the tiles)                         */
/* ------------------------------------------------------------------ */
function seasonFilter() {
  const tiles = $('[data-tiles]');
  $$('.schip').forEach((chip) => chip.addEventListener('click', () => {
    const season = chip.dataset.season;
    $$('.schip').forEach((c) => c.setAttribute('aria-selected', String(c === chip)));
    const state = Flip.getState($$('.tile'));
    $$('.tile').forEach((t) => { t.hidden = season !== 'All' && t.dataset.season !== season; });
    tiles.classList.toggle('is-all', season === 'All');
    $$('.ssec').forEach((s) => { s.hidden = season !== 'All' && s.dataset.season !== season; });
    if (reduced) { ScrollTrigger.refresh(); return; }
    Flip.from(state, {
      duration: 0.9, ease: 'expo.inOut', absolute: true, scale: true, nested: true,
      onEnter: (els) => gsap.fromTo(els, { autoAlpha: 0, scale: 0.85 }, { autoAlpha: 1, scale: 1, duration: 0.7, ease: 'expo.out', delay: 0.2 }),
      onLeave: (els) => gsap.to(els, { autoAlpha: 0, scale: 0.85, duration: 0.4, ease: 'power3.in' }),
      onComplete: () => ScrollTrigger.refresh(),
    });
  }));
}

/* ------------------------------------------------------------------ */
/* Motion                                                              */
/* ------------------------------------------------------------------ */
function intro() {
  const chars = $$('.shero__word').flatMap(splitChars);
  if (reduced) return;
  const tl = gsap.timeline({ delay: 0.55, defaults: { ease: 'expo.out' } });
  tl.from(chars, { yPercent: 110, duration: 1.4, stagger: 0.04 })
    .from('.crumbs, [data-sfade]', { autoAlpha: 0, y: 24, duration: 1, stagger: 0.08 }, 0.4)
    .from('.sindex__bar', { autoAlpha: 0, y: 30, duration: 1 }, 0.6)
    .from('.tile', { autoAlpha: 0, y: 80, duration: 1.2, stagger: 0.07 }, 0.7);

  $$('[data-count]').forEach((el) => {
    const end = +el.dataset.count;
    const o = { v: 0 };
    tl.to(o, { v: end, duration: 2, onUpdate: () => { el.textContent = Math.round(o.v).toLocaleString(); } }, 0.6);
  });

  // tile images drift slightly inside their frames
  $$('.tile img').forEach((img) => {
    gsap.fromTo(img, { yPercent: -4 }, {
      yPercent: 4, ease: 'none',
      scrollTrigger: { trigger: img.closest('.tile'), start: 'top bottom', end: 'bottom top', scrub: true },
    });
  });
}

function scenes() {
  $$('[data-split-lines]').forEach((el) => {
    const lines = splitLines(el);
    if (!reduced) gsap.from(lines, { yPercent: 105, duration: 1.3, ease: 'expo.out', stagger: 0.1, scrollTrigger: { trigger: el, start: 'top 85%' } });
  });
  if (reduced) return;
  $$('.ssec').forEach((sec) => {
    gsap.from($('.ssec__idx', sec), { yPercent: 60, autoAlpha: 0, duration: 1.4, ease: 'expo.out', scrollTrigger: { trigger: sec, start: 'top 80%' } });
    gsap.from($('.ssec__name', sec), { x: -40, autoAlpha: 0, duration: 1.2, ease: 'expo.out', scrollTrigger: { trigger: sec, start: 'top 78%' } });
    ScrollTrigger.batch($$('.card', sec), {
      start: 'top 90%', once: true,
      onEnter: (b) => gsap.fromTo(b, { autoAlpha: 0, y: 70 }, { autoAlpha: 1, y: 0, duration: 1.1, ease: 'expo.out', stagger: 0.08 }),
    });
    gsap.set($$('.card', sec), { autoAlpha: 0 });
  });
  gsap.from('[data-footer-word]', {
    yPercent: 60, autoAlpha: 0, duration: 1.6, ease: 'expo.out',
    scrollTrigger: { trigger: '.footer', start: 'top 75%' },
  });
}

/* Arriving from the landing page with #sport: jump there once layout settles. */
function jumpToHash() {
  const id = decodeURIComponent(location.hash.slice(1));
  const target = id && document.getElementById(id);
  if (!target) return;
  ScrollTrigger.refresh();
  if (lenis) lenis.scrollTo(target, { offset: -20, immediate: true });
  else target.scrollIntoView();
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */
renderTotals();
renderSeasons();
renderTiles();
renderSections();
menu();
cursor();
initScroll();   // after rendering, so tile #anchors get smooth scrolling
navScroll();
pageTransitions();
seasonFilter();
await (document.fonts ? document.fonts.ready : Promise.resolve());
intro();
scenes();
jumpToHash();
