import { photo, sports, galleries, galleryUrl } from './data.js';
import { initSavedBadge } from './favorites.js';
import {
  gsap, ScrollTrigger, $, $$, reduced, finePointer, lenis,
  splitChars, initScroll, navScroll, cursor, menu, pageTransitions,
} from './common.js';

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const levelOrder = ['Varsity', 'Girls Varsity', 'Boys JV', 'JV', 'Freshman'];
const levelsOf = (g) => g.levels || (g.level ? [g.level] : []); // a gallery can have several levels
const levels = [...new Set(galleries.flatMap(levelsOf))]
  .sort((a, b) => (levelOrder.indexOf(a) + 99) % 99 - (levelOrder.indexOf(b) + 99) % 99);

/* School year (July to June), e.g. "2026-27": the same year the gallery's address uses. */
function yearOf(g) {
  if (g.schoolYear) return g.schoolYear;
  const d = new Date(Date.parse(g.date));
  if (Number.isNaN(d.getTime())) return '';
  const y = d.getFullYear() - (d.getMonth() < 6 ? 1 : 0);
  return `${y}-${String((y + 1) % 100).padStart(2, '0')}`;
}
const seasons = [...new Set(galleries.map(yearOf).filter(Boolean))].sort().reverse();
const seasonLabel = (s) => s.replace('-', '–');

/* Filter state lives in the URL so a filtered view can be shared or bookmarked. */
const params = new URLSearchParams(location.search);
const state = {
  q: params.get('q') || '',
  sport: params.get('sport') || '',
  level: params.get('level') || '',
  season: params.get('school-year') || '',
  sort: params.get('sort') || 'new',
  view: params.get('view') === 'list' ? 'list' : 'grid',
};

function syncURL() {
  const p = new URLSearchParams();
  if (state.q) p.set('q', state.q);
  if (state.sport) p.set('sport', state.sport);
  if (state.level) p.set('level', state.level);
  if (state.season) p.set('school-year', state.season);
  if (state.sort !== 'new') p.set('sort', state.sort);
  if (state.view !== 'grid') p.set('view', state.view);
  const qs = p.toString();
  history.replaceState(null, '', qs ? `?${qs}` : location.pathname);
}

/* ------------------------------------------------------------------ */
/* Controls                                                            */
/* ------------------------------------------------------------------ */
function renderControls() {
  $('[data-ix-sport]').innerHTML = '<option value="">All sports</option>' +
    sports.map((s) => `<option value="${s.slug}">${s.name}</option>`).join('');
  $('[data-ix-level]').innerHTML = '<option value="">All levels</option>' +
    levels.map((l) => `<option value="${l}">${l}</option>`).join('');
  $('[data-ix-season]').innerHTML = '<option value="">All seasons</option>' +
    seasons.map((s) => `<option value="${s}">${seasonLabel(s)}</option>`).join('');
  if (!seasons.includes(state.season)) state.season = '';

  $('[data-ix-q]').value = state.q;
  $('[data-ix-sport]').value = state.sport;
  $('[data-ix-level]').value = state.level;
  $('[data-ix-season]').value = state.season;
  $('[data-ix-sort]').value = state.sort;
  setView(state.view, true);

  let t;
  $('[data-ix-q]').addEventListener('input', (e) => {
    clearTimeout(t);
    t = setTimeout(() => { state.q = e.target.value.trim(); update(); }, 200);
  });
  [['[data-ix-sport]', 'sport'], ['[data-ix-level]', 'level'], ['[data-ix-season]', 'season'], ['[data-ix-sort]', 'sort']].forEach(([sel, key]) =>
    $(sel).addEventListener('change', (e) => { state[key] = e.target.value; update(); }));
  $$('[data-ix-view]').forEach((b) => b.addEventListener('click', () => { setView(b.dataset.ixView); syncURL(); }));
  $('[data-ix-reset]').addEventListener('click', () => {
    Object.assign(state, { q: '', sport: '', level: '', season: '', sort: 'new' });
    $('[data-ix-q]').value = '';
    $('[data-ix-sport]').value = '';
    $('[data-ix-level]').value = '';
    $('[data-ix-season]').value = '';
    $('[data-ix-sort]').value = 'new';
    update();
  });
}

function setView(view, silent) {
  state.view = view;
  $$('[data-ix-view]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.ixView === view)));
  const res = $('[data-ixres]');
  if (silent || reduced) { res.dataset.view = view; ScrollTrigger.refresh(); return; }
  gsap.to(res, {
    autoAlpha: 0, duration: 0.25, onComplete: () => {
      res.dataset.view = view;
      ScrollTrigger.refresh();
      gsap.to(res, { autoAlpha: 1, duration: 0.4 });
      revealItems();
    },
  });
}

/* ------------------------------------------------------------------ */
/* Results                                                             */
/* ------------------------------------------------------------------ */
function results() {
  const sport = sports.find((s) => s.slug === state.sport);
  const q = state.q.toLowerCase();
  const list = galleries.filter((g) =>
    (!sport || g.sport === sport.name) &&
    (!state.level || levelsOf(g).includes(state.level)) &&
    (!state.season || yearOf(g) === state.season) &&
    (!q || `${g.title} ${g.venue} ${g.sport} ${g.level}`.toLowerCase().includes(q)));
  const by = {
    new: (a, b) => Date.parse(b.date) - Date.parse(a.date),
    old: (a, b) => Date.parse(a.date) - Date.parse(b.date),
    big: (a, b) => b.count - a.count,
    az: (a, b) => a.title.localeCompare(b.title),
  }[state.sort];
  return list.sort(by);
}

function groups(list) {
  if (state.sort === 'big' || state.sort === 'az') {
    return [{ label: state.sort === 'big' ? 'Most <span>photos</span>' : 'A <span>to Z</span>', items: list }];
  }
  const out = [];
  list.forEach((g) => {
    const d = new Date(Date.parse(g.date));
    const key = `${d.getFullYear()}-${d.getMonth()}`;
    let grp = out.find((x) => x.key === key);
    if (!grp) out.push(grp = { key, label: `${MONTHS[d.getMonth()]} <span>${d.getFullYear()}</span>`, items: [] });
    grp.items.push(g);
  });
  return out;
}

function itemHTML(g) {
  const url = galleryUrl(g);
  return `
    <article class="card ix-item">
      <a class="card__media" href="${url}" data-cursor="view">
        <img src="${photo(g.img, 900, '&h=675')}" alt="${g.title}: ${g.meta}" loading="lazy" decoding="async">
        <span class="card__badge">${g.sport}</span>
        <span class="card__count">${g.count}<small>Photos</small></span>
      </a>
      <h3 class="card__title"><a href="${url}">${g.title}</a></h3>
      <div class="card__meta"><span>${g.date} · ${g.level}</span><span>${g.venue}</span></div>
    </article>
    <div class="ixrow ix-item" data-img="${photo(g.img, 600, '&h=750')}">
      <a href="${url}">
        <span class="ixrow__date">${g.date}</span>
        <span class="ixrow__title">${g.title}</span>
        <span class="ixrow__meta">${g.sport} · ${g.level}</span>
        <span class="ixrow__venue">${g.venue}</span>
        <span class="ixrow__n">${g.count}</span>
        <svg><use href="#arrow"/></svg>
      </a>
    </div>`;
}

function update(first) {
  const list = results();
  $('[data-ix-groups]').innerHTML = groups(list).map((grp) => `
    <section class="ixgroup">
      <header class="ixgroup__head">
        <h2 class="ixgroup__month">${grp.label}</h2>
        <span class="ixgroup__n">${grp.items.length} galler${grp.items.length === 1 ? 'y' : 'ies'}</span>
      </header>
      <div class="ixgrid">${grp.items.map(itemHTML).join('')}</div>
    </section>`).join('');
  $('[data-ix-empty]').hidden = list.length > 0;
  $('[data-ix-count]').textContent = `${list.length} of ${galleries.length} galleries`;
  syncURL();
  ScrollTrigger.refresh();
  revealItems();
  // keep the user at the top of the results when filters change mid-page
  const bar = $('[data-ixbar]');
  if (!first && lenis && window.scrollY > bar.offsetTop + 10) lenis.scrollTo($('[data-ixres]'), { offset: -150, duration: 0.8 });
}

function revealItems() {
  if (reduced) return;
  const view = $('[data-ixres]').dataset.view;
  const items = $$(view === 'list' ? '.ixrow' : '.card', $('[data-ix-groups]'));
  const heads = $$('.ixgroup__head', $('[data-ix-groups]'));
  gsap.set([...items, ...heads], { autoAlpha: 0, y: 40 });
  ScrollTrigger.batch([...heads, ...items], {
    start: 'top 95%', once: true,
    onEnter: (b) => gsap.to(b, { autoAlpha: 1, y: 0, duration: 0.9, ease: 'expo.out', stagger: 0.05, overwrite: true }),
  });
}

/* Image that trails the cursor over list rows */
function listHover() {
  if (!finePointer) return;
  const float = $('[data-ix-float]');
  const img = $('img', float);
  const xTo = gsap.quickTo(float, 'x', { duration: 0.6, ease: 'power3' });
  const yTo = gsap.quickTo(float, 'y', { duration: 0.6, ease: 'power3' });
  let pos = null;
  let shown = false;
  const show = (row) => {
    if (row && $('[data-ixres]').dataset.view !== 'list') row = null;
    if (row) {
      if (img.getAttribute('src') !== row.dataset.img) img.src = row.dataset.img;
      if (!shown) gsap.to(float, { autoAlpha: 1, scale: 1, duration: 0.5, ease: 'expo.out', overwrite: 'auto' });
    } else if (shown) {
      gsap.to(float, { autoAlpha: 0, scale: 0.6, duration: 0.35, ease: 'power3.in', overwrite: 'auto' });
    }
    shown = !!row;
  };
  window.addEventListener('pointermove', (e) => { pos = [e.clientX, e.clientY]; xTo(e.clientX + 40); yTo(e.clientY); });
  const groupsEl = $('[data-ix-groups]');
  groupsEl.addEventListener('pointerover', (e) => show(e.target.closest('.ixrow')));
  groupsEl.addEventListener('pointerout', (e) => {
    if (e.relatedTarget && e.relatedTarget.closest && e.relatedTarget.closest('.ixrow')) return;
    show(null);
  });
  // Scrolling moves rows under a still mouse without firing pointer events: re-check what's under it.
  window.addEventListener('scroll', () => {
    if (!shown || !pos) return;
    const el = document.elementFromPoint(pos[0], pos[1]);
    show(el && el.closest('.ixrow'));
  }, { passive: true });
  document.documentElement.addEventListener('pointerleave', () => show(null));
}

/* ------------------------------------------------------------------ */
/* Hero                                                                */
/* ------------------------------------------------------------------ */
function hero() {
  const total = $('[data-ix-total]');
  total.textContent = galleries.length;
  const covers = galleries.slice(0, 16);
  $('[data-ix-strip]').innerHTML = [...covers, ...covers].map((g) =>
    `<img src="${photo(g.img, 440, '&h=586')}" alt="" loading="lazy">`).join('');
  const chars = $$('.ixhero__word').flatMap(splitChars);
  if (reduced) return;

  const tl = gsap.timeline({ delay: 0.55, defaults: { ease: 'expo.out' } });
  tl.from(chars, { yPercent: 110, duration: 1.4, stagger: 0.035 })
    .from('.crumbs, [data-ix-fade]', { autoAlpha: 0, y: 24, duration: 1, stagger: 0.08 }, 0.4)
    .from('[data-ix-strip]', { autoAlpha: 0, x: 200, duration: 1.8 }, 0.3)
    .from('[data-ixbar]', { autoAlpha: 0, y: 30, duration: 1 }, 0.8);
  const o = { v: 0 };
  tl.to(o, { v: galleries.length, duration: 2, onUpdate: () => { total.textContent = Math.round(o.v); } }, 0.3);

  // the strip drifts on its own and is pushed along by scrolling
  const strip = $('[data-ix-strip]');
  const drift = gsap.to(strip, { xPercent: -50, duration: 80, ease: 'none', repeat: -1 });
  ScrollTrigger.create({
    trigger: '.ixhero', start: 'top top', end: 'bottom top',
    onUpdate: (s) => {
      drift.timeScale(1 + Math.min(Math.abs(s.getVelocity()) / 120, 12));
      gsap.to(drift, { timeScale: 1, duration: 1.2, overwrite: true, delay: 0.1 });
    },
  });
}

function footer() {
  $('[data-year]').textContent = new Date().getFullYear();
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */
initSavedBadge();
menu();
cursor();
initScroll();
navScroll();
pageTransitions();
renderControls();
await (document.fonts ? document.fonts.ready : Promise.resolve());
hero();
update(true);
listHover();
footer();
