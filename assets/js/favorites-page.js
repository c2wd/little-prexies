/**
 * Favorites page: followed athletes (newest photos across their sport's galleries),
 * saved photos, and share links. Everything comes from this browser's storage.
 */
import { photo, sports, galleries, galleryUrl, buildGallery, restBase, withParam, urls, searchParam } from './data.js';
import { favorites, follows, favKey, onSavedChange } from './favorites.js';
import { gsap, $, $$, reduced, heroIn, reveals, bootChrome } from './common.js';

const PER_ATHLETE = 8;
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const bySlug = new Map(galleries.map((g) => [g.slug, g]));
const when = (g) => Date.parse(g.iso || g.date) || 0;

let toastT;
function toast(msg) {
  const t = $('[data-toast]');
  t.textContent = msg;
  t.classList.add('is-on');
  clearTimeout(toastT);
  toastT = setTimeout(() => t.classList.remove('is-on'), 2600);
}

/* Link to a photo: its gallery, opened at that photo. */
const photoLink = (f) => withParam(f.url || galleryUrl(bySlug.get(f.gallery) || { slug: f.gallery, url: '#' }), 'photo', f.n);

function tile(f, { removable = true } = {}) {
  const h = f.w && f.h ? Math.round((380 * f.h) / f.w) : 507;
  return `
    <li class="fvtile" data-key="${esc(f.key)}">
      <a href="${esc(photoLink(f))}" data-cursor="view">
        <img src="${esc(photo(f.img, 380, `&h=${h}`))}" alt="${esc(f.title)}, photo ${esc(f.n)}" loading="lazy" decoding="async">
        ${f.jersey ? `<span class="fvtile__jersey">#${esc(f.jersey)}</span>` : ''}
        <span class="fvtile__meta"><b>${esc(f.title)}</b><span>${esc(f.sport)} · ${esc(f.date)} · ${esc(f.n)}</span></span>
      </a>
      ${removable ? `<button class="fvtile__x" type="button" data-remove="${esc(f.key)}" aria-label="Remove from favorites">&times;</button>` : ''}
    </li>`;
}

/* ------------------------------------------------------------------ */
/* Saved photos                                                        */
/* ------------------------------------------------------------------ */
function renderFavorites() {
  const list = favorites.all();
  $('[data-favs]').innerHTML = list.map((f) => tile(f)).join('');
  $('[data-favs-empty]').hidden = list.length > 0;
  $('[data-fav-actions]').hidden = list.length === 0;
  $('[data-fav-total]').textContent = list.length ? `(${list.length})` : '';
}

function favEvents() {
  $('[data-favs]').addEventListener('click', (e) => {
    const x = e.target.closest('[data-remove]');
    if (!x) return;
    const li = x.closest('.fvtile');
    const done = () => { favorites.remove(x.dataset.remove); toast('Removed from favorites'); };
    if (reduced) done(); else gsap.to(li, { scale: 0.85, autoAlpha: 0, duration: 0.3, onComplete: done });
  });
  $('[data-clear-favs]').addEventListener('click', () => {
    if (window.confirm('Remove all saved photos from this browser?')) favorites.clear();
  });
  $('[data-share-favs]').addEventListener('click', async () => {
    const keys = favorites.all().slice(0, 60).map((f) => f.key).join(',');
    const url = new URL(location.href);
    url.search = '';
    url.hash = '';
    url.searchParams.set('shared', keys);
    try {
      if (navigator.share) await navigator.share({ title: 'Little Prexies favorites', url: url.href });
      else { await navigator.clipboard.writeText(url.href); toast('Share link copied'); }
    } catch { /* cancelled */ }
  });
}

/* ------------------------------------------------------------------ */
/* Photos lookup (static: stand-in data; WordPress: REST)              */
/* ------------------------------------------------------------------ */
const photoCache = new Map();
async function galleryPhotos(g) {
  if (photoCache.has(g.slug)) return photoCache.get(g.slug);
  let list = buildGallery(g);
  if (restBase && !list.length) {
    list = await fetch(`${restBase}galleries/${encodeURIComponent(g.slug)}/photos`).then((r) => (r.ok ? r.json() : [])).catch(() => []);
  }
  photoCache.set(g.slug, list);
  return list;
}

const toFav = (g, p) => ({
  key: favKey(g.slug, p.n), gallery: g.slug, title: g.title, sport: g.sport, date: g.date, n: p.n, file: p.file,
  jersey: (p.jerseys || [p.jersey])[0] || '', img: p.id, w: p.w, h: p.h, pid: p.pid || null, url: galleryUrl(g),
});

/** Newest photos of one jersey number across a sport's galleries. */
async function athletePhotos(follow) {
  const sportName = (sports.find((s) => s.slug === follow.sport) || {}).name || follow.sportName;
  const sportGalleries = galleries.filter((g) => g.sport === sportName).sort((a, b) => when(b) - when(a));
  const out = [];
  if (restBase) {
    const qs = new URLSearchParams({ jersey: follow.jersey, galleries: sportGalleries.map((g) => g.slug).join(',') });
    const rows = sportGalleries.length ? await fetch(`${restBase}photos?${qs}`).then((r) => (r.ok ? r.json() : [])).catch(() => []) : [];
    rows.forEach((r) => { const g = bySlug.get(r.gallery); if (g) out.push({ g, p: r.photo }); });
  } else {
    for (const g of sportGalleries) {
      (await galleryPhotos(g)).forEach((p) => { if ((p.jerseys || [p.jersey]).includes(follow.jersey)) out.push({ g, p }); });
      if (out.length >= 60) break;
    }
  }
  return { sportName, items: out, galleries: sportGalleries };
}

/* ------------------------------------------------------------------ */
/* Followed athletes                                                   */
/* ------------------------------------------------------------------ */
async function renderFollows() {
  const list = follows.all();
  const wrap = $('[data-follows]');
  $('[data-follows-empty]').hidden = list.length > 0;
  wrap.innerHTML = list.map((f) => `<div class="fvathlete" data-follow="${esc(f.key)}"><p class="fvathlete__loading">Loading #${esc(f.jersey)}…</p></div>`).join('');
  await Promise.all(list.map(async (f) => {
    const box = wrap.querySelector(`[data-follow="${CSS.escape(f.key)}"]`);
    const { sportName, items, galleries: gs } = await athletePhotos(f);
    const fresh = gs.filter((g) => when(g) > (f.seen || 0) && items.some((i) => i.g === g)).length;
    const searchUrl = `${urls.search}${urls.search.includes('?') ? '&' : '?'}${searchParam}=${encodeURIComponent(`${sportName} ${f.jersey}`)}`;
    box.innerHTML = `
      <header class="fvathlete__head">
        <div class="fvathlete__id"><b>#${esc(f.jersey)}</b><span>${esc(sportName)}</span>${fresh ? `<em>${fresh} new game${fresh === 1 ? '' : 's'}</em>` : ''}</div>
        <div class="fvathlete__actions">
          <a class="btn btn--ghost btn--sm" href="${esc(searchUrl)}"><span>All ${items.length} photo${items.length === 1 ? '' : 's'}</span></a>
          <button class="btn btn--ghost btn--sm" type="button" data-unfollow="${esc(f.key)}"><span>Unfollow</span></button>
        </div>
      </header>
      ${items.length
        ? `<ul class="fvgrid fvgrid--row">${items.slice(0, PER_ATHLETE).map(({ g, p }) => tile(toFav(g, p), { removable: false })).join('')}</ul>`
        : `<p class="fvempty">No photos tagged #${esc(f.jersey)} in ${esc(sportName)} yet. They'll show up here as galleries are posted.</p>`}`;
    follows.markSeen(f.key);
  }));
}

function followEvents() {
  $('[data-follows]').addEventListener('click', (e) => {
    const b = e.target.closest('[data-unfollow]');
    if (b) { follows.remove(b.dataset.unfollow); toast('Stopped following'); }
  });
}

/* ------------------------------------------------------------------ */
/* Shared list (?shared=slug:n,slug:n)                                 */
/* ------------------------------------------------------------------ */
async function renderShared() {
  const raw = new URLSearchParams(location.search).get('shared');
  if (!raw) return;
  const keys = raw.split(',').map((k) => k.trim()).filter((k) => /^[a-z0-9-]+:\d{1,4}$/.test(k)).slice(0, 60);
  const items = [];
  for (const key of keys) {
    const [slug, n] = key.split(':');
    const g = bySlug.get(slug);
    if (!g) continue;
    const p = (await galleryPhotos(g)).find((x) => x.n === n);
    if (p) items.push(toFav(g, p));
  }
  if (!items.length) return;
  $('[data-shared]').hidden = false;
  $('[data-shared-title]').textContent = `${items.length} shared photo${items.length === 1 ? '' : 's'}`;
  $('[data-shared-grid]').innerHTML = items.map((f) => tile(f, { removable: false })).join('');
  $('[data-save-shared]').addEventListener('click', () => {
    items.slice().reverse().forEach((f) => { if (!favorites.has(f.key)) favorites.add(f); });
    toast(`Saved ${items.length} photos to your favorites`);
  });
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */
bootChrome();
renderFavorites();
favEvents();
followEvents();
onSavedChange(() => { renderFavorites(); });
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn();
reveals();
await renderShared();
await renderFollows();
let followCount = follows.all().length;
onSavedChange(() => { if (follows.all().length !== followCount) { followCount = follows.all().length; renderFollows(); } });
