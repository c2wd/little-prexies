/**
 * Site search. Galleries, sports and help topics are matched in the browser.
 * Jersey-number photo lookups use the plugin's REST API on WordPress (/prexies/v1/photos),
 * and the stand-in data on the static build.
 */
import { photo, sports, galleries, galleryUrl, sportUrl, buildGallery, urls, searchParam, restBase, withParam } from './data.js';
import { gsap, ScrollTrigger, $, $$, reduced, lenis, heroIn, reveals, bootChrome } from './common.js';

const PHOTO_PAGE = 24;
const GAL_PAGE = 9;

/* Help topics that point into the content pages. */
const help = [
  { title: 'Download sizes', text: 'S, M, L, XL and original. Which one to pick.', url: urls.downloads, k: 'download size sizes resolution original jpeg xl large small medium px pixels file' },
  { title: 'Crop for Instagram', text: 'Portrait, square, story and profile crops at exact sizes.', url: `${urls.downloads}#picker`, k: 'crop instagram ig story portrait square social reel' },
  { title: 'Crop for Facebook & X', text: 'Cover photos, profile pictures, cards and in-stream sizes.', url: `${urls.downloads}#picker`, k: 'crop facebook fb cover x twitter header social' },
  { title: 'Print guide', text: '4×6 to 20×30, and the download to use for each.', url: urls.downloads, k: 'print prints printing frame poster banner 4x6 5x7 8x10 11x14 16x20 dpi' },
  { title: 'Saving to your phone', text: 'Where downloads go on iPhone and Android.', url: urls.downloads, k: 'phone iphone android save camera roll photos files download' },
  { title: 'How galleries are posted', text: 'From the final whistle to live in about 48 hours.', url: urls.how, k: 'when posted how long turnaround 48 hours edit upload live soon' },
  { title: 'Finding your athlete', text: 'Search any gallery by jersey number and filter by type.', url: `${urls.how}#steps`, k: 'find athlete jersey number search filter name kid son daughter' },
  { title: 'Photo removal request', text: 'Ask me to take a photo down.', url: `${urls.contact}?topic=removal#message`, k: 'remove removal take down delete privacy photo request' },
  { title: 'Request a game', text: 'Ask me to cover a Prexies game, meet or event.', url: `${urls.contact}?topic=game#message`, k: 'request game coverage cover shoot schedule media day senior night book booking' },
  { title: 'Usage & sharing', text: 'What you can do with the photos.', url: urls.downloads, k: 'usage license licensing share sharing commercial sell rights copyright credit' },
  { title: 'Contact', text: 'Questions, ideas or anything else.', url: urls.contact, k: 'contact email message help question support' },
];

const suggestions = ['#13', 'Football', 'Senior Night', 'Varsity', 'Playoffs', 'Ridgeview', 'Crop'];

/* Lazily build each gallery's photo list once. */
const photoCache = new Map();
const photosOf = (g) => {
  if (!photoCache.has(g.slug)) photoCache.set(g.slug, buildGallery(g));
  return photoCache.get(g.slug);
};

const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const reEsc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/* ------------------------------------------------------------------ */
/* Query parsing + matching                                            */
/* ------------------------------------------------------------------ */
function parse(raw) {
  const q = raw.trim();
  const tokens = q.toLowerCase().split(/\s+/).filter(Boolean);
  const jerseys = tokens.filter((t) => /^#?\d{1,2}$/.test(t)).map((t) => t.replace('#', '')).map((t) => (/^0+$/.test(t) ? t : String(+t)));
  const words = tokens.filter((t) => !/^#?\d{1,2}$/.test(t));
  return { q, jerseys, words };
}

const hay = (g) => `${g.title} ${g.sport} ${g.level} ${g.venue} ${g.date}`.toLowerCase();

function search(raw) {
  const { q, jerseys, words } = parse(raw);
  if (!q) return null;
  const matchWords = (text) => words.every((w) => text.includes(w));

  const sportHits = sports.filter((s) => words.length && words.some((w) => s.name.toLowerCase().includes(w) || s.slug.includes(w)));
  // galleries: every word must match the gallery (sport words count)
  const galHits = words.length
    ? galleries.filter((g) => matchWords(hay(g))).sort((a, b) => Date.parse(b.date) - Date.parse(a.date))
    : [];

  // photos: only when a jersey number is in the query. Scope to matching galleries if words were given.
  let photoHits = [];
  let loading = false;
  if (jerseys.length && restBase) {
    // WordPress: ask the REST API (cached per query)
    if (!words.length || galHits.length) {
      const scope = words.length ? galHits.map((g) => g.slug).join(',') : '';
      const key = `${jerseys.join(',')}|${scope}`;
      if (remote.has(key)) photoHits = remote.get(key);
      else { loading = true; fetchPhotos(key, jerseys, scope); }
    }
  } else if (jerseys.length) {
    const scope = words.length ? galHits : galleries;
    scope.forEach((g) => {
      photosOf(g).forEach((p) => { if (jerseys.includes(p.jersey)) photoHits.push({ g, p }); });
    });
    photoHits.sort((a, b) => Date.parse(b.g.date) - Date.parse(a.g.date));
  }

  const helpHits = words.length
    ? help.filter((h) => words.every((w) => `${h.title} ${h.text} ${h.k}`.toLowerCase().includes(w)))
    : [];

  return { q, jerseys, words, sports: sportHits, galleries: galHits, photos: photoHits, help: helpHits, loading };
}

/* WordPress jersey lookups: fetch once per query, then re-render if it's still the current one. */
const remote = new Map();
const inflight = new Set();
async function fetchPhotos(key, jerseys, scope) {
  if (inflight.has(key)) return;
  inflight.add(key);
  try {
    const qs = new URLSearchParams({ jersey: jerseys.join(',') });
    if (scope) qs.set('galleries', scope);
    const rows = await fetch(`${restBase}photos?${qs}`).then((r) => (r.ok ? r.json() : []));
    const bySlug = new Map(galleries.map((g) => [g.slug, g]));
    remote.set(key, rows.filter((r) => bySlug.has(r.gallery)).map((r) => ({ g: bySlug.get(r.gallery), p: r.photo })));
  } catch {
    remote.set(key, []);
  } finally {
    inflight.delete(key);
  }
  const cur = parse($('[data-sq]').value);
  if (cur.jerseys.join(',') === jerseys.join(',')) render();
}

function mark(text, words) {
  let out = esc(text);
  words.filter((w) => w.length > 1).forEach((w) => {
    out = out.replace(new RegExp(`(${reEsc(esc(w))})`, 'ig'), '<mark>$1</mark>');
  });
  return out;
}

/* ------------------------------------------------------------------ */
/* Render                                                              */
/* ------------------------------------------------------------------ */
const state = { res: null, tab: 'all', photoShown: 0, galShown: 0 };
const order = ['photos', 'sports', 'galleries', 'help'];
const labels = { photos: 'Photos', galleries: 'Galleries', sports: 'Sports', help: 'Help' };

function photoHTML({ g, p }) {
  const want = state.res ? state.res.jerseys : [];
  const jersey = (p.jerseys || [p.jersey]).find((j) => want.includes(j)) || p.jersey;
  const url = withParam(galleryUrl(g), 'q', `#${jersey}`);
  return `
    <li class="sphoto">
      <a href="${url}" data-cursor="view" aria-label="#${p.jersey} in ${esc(g.title)}, photo ${p.n}">
        <img src="${photo(p.id, 380, '&h=507')}" alt="" loading="lazy" decoding="async">
        <span class="sphoto__jersey">#${p.jersey}</span>
        <span class="sphoto__meta"><b>${esc(g.title)}</b><span>${g.sport} · ${g.date} · ${p.n}</span></span>
      </a>
    </li>`;
}

function galleryHTML(g, words) {
  const url = galleryUrl(g);
  return `
    <article class="card">
      <a class="card__media" href="${url}" data-cursor="view">
        <img src="${photo(g.img, 800, '&h=600')}" alt="${esc(g.title)}: ${esc(g.meta)}" loading="lazy" decoding="async">
        <span class="card__badge">${esc(g.sport)}</span>
        <span class="card__count">${g.count}<small>Photos</small></span>
      </a>
      <h3 class="card__title"><a href="${url}">${mark(g.title, words)}</a></h3>
      <div class="card__meta"><span>${mark(`${g.date} · ${g.level}`, words)}</span><span>${mark(g.venue, words)}</span></div>
    </article>`;
}

function render() {
  const raw = $('[data-sq]').value;
  const res = search(raw);
  state.res = res;
  state.photoShown = 0;
  state.galShown = 0;

  const url = new URL(location.href);
  if (raw.trim()) url.searchParams.set(searchParam, raw.trim()); else url.searchParams.delete(searchParam);
  history.replaceState(null, '', url);
  document.title = raw.trim() ? `“${raw.trim()}” — Search — Little Prexies` : 'Search — Little Prexies';

  const empty = $('[data-empty]');
  const sres = $('[data-sres]');
  const tabsWrap = $('[data-stabs-wrap]');

  if (!res) {
    sres.hidden = true; tabsWrap.hidden = true; empty.hidden = false;
    $('[data-empty-title]').textContent = 'Start typing.';
    $('[data-empty-text]').textContent = 'Search galleries, sports and help topics. Add a jersey number to find photos of one athlete.';
    $('.sempty__big').textContent = '?';
    renderChips();
    return;
  }

  const counts = Object.fromEntries(order.map((k) => [k, res[k].length]));
  const total = order.reduce((n, k) => n + counts[k], 0);

  if (!total && res.loading) {
    sres.hidden = true; tabsWrap.hidden = true; empty.hidden = false;
    $('.sempty__big').textContent = '#';
    $('[data-empty-title]').textContent = 'Searching photos…';
    $('[data-empty-text]').textContent = `Looking for #${res.jerseys.join(', #')} in every gallery.`;
    $('[data-empty-chips]').innerHTML = '';
    return;
  }
  if (!total) {
    sres.hidden = true; tabsWrap.hidden = true; empty.hidden = false;
    $('.sempty__big').textContent = '0';
    $('[data-empty-title]').innerHTML = `No results for “${esc(res.q)}”.`;
    $('[data-empty-text]').textContent = res.jerseys.length && res.words.length
      ? `No #${res.jerseys.join(', #')} photos in galleries matching “${res.words.join(' ')}”. Try the number on its own.`
      : 'Athlete names aren\'t searchable, so try a jersey number, a sport, an opponent or an event instead.';
    renderChips();
    return;
  }

  empty.hidden = true; sres.hidden = false; tabsWrap.hidden = false;
  $('[data-summary]').innerHTML = `<b>${total.toLocaleString()}</b> result${total === 1 ? '' : 's'} for “<b>${esc(res.q)}</b>”`;

  if (state.tab !== 'all' && !counts[state.tab]) state.tab = 'all';
  $('[data-stabs]').innerHTML = [['all', 'All', total], ...order.map((k) => [k, labels[k], counts[k]])]
    .map(([k, l, n]) => `<button class="stab" role="tab" type="button" data-tab="${k}" aria-selected="${state.tab === k}" ${n ? '' : 'disabled'}>${l}<small>${n.toLocaleString()}</small></button>`)
    .join('');
  $$('.stab').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.tab)));

  order.forEach((k) => { $(`[data-n="${k}"]`).textContent = `${counts[k].toLocaleString()} found`; });

  // photos
  $('[data-photos]').innerHTML = '';
  $('[data-photos-note]').innerHTML = res.jerseys.length
    ? `Photos tagged <b>#${res.jerseys.join(', #')}</b>${res.words.length ? ` in galleries matching <b>${esc(res.words.join(' '))}</b>` : ' across every gallery'}, newest first.`
    : '';
  morePhotos(false);

  // galleries
  $('[data-galleries]').innerHTML = '';
  moreGalleries(false);

  // sports
  $('[data-sports]').innerHTML = res.sports.map((s) => {
    const n = galleries.filter((g) => g.sport === s.name).length;
    return `<li class="ssport"><a href="${sportUrl(s)}" data-cursor="view">
      <img src="${photo(s.img, 700)}" alt="" loading="lazy"><b>${mark(s.name, res.words)}</b><span>${s.season}<br>${n} galleries</span></a></li>`;
  }).join('');

  // help
  $('[data-help]').innerHTML = res.help.map((h) => `
    <li><a href="${h.url}"><b>${mark(h.title, res.words)}</b><span>${mark(h.text, res.words)}</span><svg><use href="#arrow"/></svg></a></li>`).join('');

  applyTab(false);
}

function morePhotos(animate = true) {
  const list = state.res.photos;
  const next = list.slice(state.photoShown, state.photoShown + PHOTO_PAGE);
  const ul = $('[data-photos]');
  const start = ul.children.length;
  ul.insertAdjacentHTML('beforeend', next.map(photoHTML).join(''));
  state.photoShown += next.length;
  $('[data-more-photos]').closest('.sgroup__more').hidden = state.photoShown >= list.length;
  if (animate) intro([...ul.children].slice(start));
}

function moreGalleries(animate = true) {
  const list = state.res.galleries;
  const next = list.slice(state.galShown, state.galShown + GAL_PAGE);
  const wrap = $('[data-galleries]');
  const start = wrap.children.length;
  wrap.insertAdjacentHTML('beforeend', next.map((g) => galleryHTML(g, state.res.words)).join(''));
  state.galShown += next.length;
  $('[data-more-galleries]').closest('.sgroup__more').hidden = state.galShown >= list.length;
  if (animate) intro([...wrap.children].slice(start));
}

function setTab(tab) {
  state.tab = tab;
  $$('.stab').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === tab)));
  applyTab(true);
  if (lenis && window.scrollY > $('[data-sres]').offsetTop - 200) lenis.scrollTo($('[data-sres]'), { offset: -150, duration: 0.8 });
}

function applyTab(animate) {
  const res = state.res;
  order.forEach((k) => {
    const sec = $(`[data-group="${k}"]`);
    sec.hidden = !res[k].length || (state.tab !== 'all' && state.tab !== k);
  });
  ScrollTrigger.refresh();
  const visible = $$('.sgroup:not([hidden])');
  if (animate || !reduced) intro(visible.flatMap((s) => [s.querySelector('.sgroup__head'), ...s.querySelectorAll('.sphoto, .card, .ssport, .shelp li')]));
}

function intro(els) {
  if (reduced || !els.length) return;
  gsap.set(els, { autoAlpha: 0, y: 40 });
  ScrollTrigger.batch(els, {
    start: 'top 96%', once: true,
    onEnter: (b) => gsap.to(b, { autoAlpha: 1, y: 0, duration: 0.9, ease: 'expo.out', stagger: 0.04, overwrite: true }),
  });
}

function renderChips() {
  $('[data-empty-chips]').innerHTML = suggestions.map((s) => `<button type="button" data-suggest="${esc(s)}">${esc(s)}</button>`).join('');
}

/* ------------------------------------------------------------------ */
/* Events + boot                                                       */
/* ------------------------------------------------------------------ */
function events() {
  const input = $('[data-sq]');
  let t;
  input.addEventListener('input', () => { clearTimeout(t); t = setTimeout(render, 220); });
  $('[data-sform]').addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(t); render(); input.blur(); });
  document.addEventListener('click', (e) => {
    const s = e.target.closest('[data-suggest]');
    if (!s) return;
    input.value = s.dataset.suggest;
    render();
  });
  $('[data-more-photos]').addEventListener('click', () => morePhotos());
  $('[data-more-galleries]').addEventListener('click', () => moreGalleries());
  // "/" focuses the search box from anywhere on the page
  document.addEventListener('keydown', (e) => {
    if (e.key === '/' && document.activeElement !== input && !e.target.matches('input, textarea, select')) {
      e.preventDefault(); input.focus(); input.select();
    }
  });
}

bootChrome();
const input = $('[data-sq]');
input.value = (new URLSearchParams(location.search).get(searchParam) || '').trim();
events();
render();
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn({ words: '.__none' });
reveals();
if (!input.value) input.focus({ preventScroll: true });
