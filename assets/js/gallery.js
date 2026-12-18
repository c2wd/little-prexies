import {
  photo, galleries, findGallery, galleryUrl, buildGallery, photoTags, socialSizes, downloadFormats, sportUrl, findSport,
  currentGallerySlug,
} from './data.js';
import { favorites, follows, favKey, followKey, initSavedBadge } from './favorites.js';
import {
  gsap, ScrollTrigger, $, $$, reduced, lenis,
  splitChars, splitLines, initScroll, navScroll, cursor, menu, pageTransitions,
} from './common.js';

const PAGE = 24;
const g = findGallery(currentGallerySlug());
const all = buildGallery(g);
const initialQ = (new URLSearchParams(location.search).get('q') || '').trim();
const state = { tag: 'All', q: initialQ.toLowerCase(), list: all, shown: 0 };

/* Sized stand-in URL for a photo; keeps the photo's own aspect. */
const src = (p, w) => photo(p.id, w, `&h=${Math.round((w * p.h) / p.w)}`);
const sport = findSport(g.sport);
const HEART = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-7.4-4.5-9.3-9.1C1.3 7.8 3.5 4.6 7 4.6c2 0 3.6 1.1 5 3 1.4-1.9 3-3 5-3 3.5 0 5.7 3.2 4.3 6.8-1.9 4.6-9.3 9.1-9.3 9.1z" stroke-width="1.8" stroke-linejoin="round"/></svg>';

/* What a favorite remembers about a photo (enough to show and link it without reloading the gallery). */
const favItem = (p) => ({
  key: favKey(g.slug, p.n), gallery: g.slug, title: g.title, sport: g.sport, date: g.date, n: p.n, file: p.file,
  jersey: jerseysOf(p)[0] || '', img: p.id, w: p.w, h: p.h, pid: p.pid || null, url: galleryUrl(g),
});

/* ------------------------------------------------------------------ */
/* Hero + meta                                                         */
/* ------------------------------------------------------------------ */
function renderHero() {
  $('[data-ghero-img]').src = photo(g.img, 1800, '&w=2000');
  $('[data-gtitle]').textContent = g.title;
  $('[data-crumb-title]').textContent = g.title;
  $('[data-crumb-sport]').textContent = g.sport;
  $('[data-crumb-sport]').href = sportUrl(findSport(g.sport));
  $('[data-gindex]').textContent = String(galleries.indexOf(g) + 1).padStart(2, '0');
  $('[data-gmeta]').innerHTML = [
    ['Sport', g.sport], ['Level', g.level], ['Date', g.date], ['Venue', g.venue], ['Photos', g.count],
  ].map(([k, v]) => `<div><dt>${k}</dt><dd>${v}</dd></div>`).join('');
  $('[data-year]').textContent = new Date().getFullYear();
}

function heroIntro() {
  const title = $('[data-gtitle]');
  // wrap each word in a mask so its letters rise from below
  title.innerHTML = title.textContent.split(' ')
    .map((w) => `<span class="wmask"><span class="w">${w}</span></span>`).join(' ');
  const chars = $$('.w', title).flatMap(splitChars);
  if (reduced) return;
  const tl = gsap.timeline({ delay: 0.55, defaults: { ease: 'expo.out' } });
  tl.from('[data-ghero-img]', { scale: 1.25, duration: 2.2 })
    .from(chars, { yPercent: 110, duration: 1.3, stagger: 0.03 }, 0.2)
    .from('.crumbs, .ghero__meta div, .ghero__actions .btn', { autoAlpha: 0, y: 24, duration: 1, stagger: 0.06 }, 0.5)
    .from('[data-gindex]', { autoAlpha: 0, x: 60, duration: 1.4 }, 0.4);

  gsap.to('[data-ghero-img]', {
    yPercent: -12, ease: 'none',
    scrollTrigger: { trigger: '[data-ghero]', start: 'top top', end: 'bottom top', scrub: true },
  });
  gsap.to('.ghero__inner', {
    yPercent: -20, autoAlpha: 0.3, ease: 'none',
    scrollTrigger: { trigger: '[data-ghero]', start: 'center center', end: 'bottom top', scrub: true },
  });
}

/* ------------------------------------------------------------------ */
/* Filters + search                                                    */
/* ------------------------------------------------------------------ */
function renderFilters() {
  if (initialQ) { $('[data-gsearch]').value = initialQ; state.list = all.filter(matches); }
  const counts = Object.fromEntries(photoTags.map((t) => [t, all.filter((p) => typesOf(p).includes(t)).length]));
  $('[data-gfilters]').innerHTML = ['All', ...photoTags].map((t) => `
    <button class="fchip" role="tab" type="button" aria-selected="${t === state.tag}" data-tag="${t}">
      ${t}<small>${t === 'All' ? all.length : counts[t]}</small>
    </button>`).join('');
  $$('.fchip').forEach((b) => b.addEventListener('click', () => {
    state.tag = b.dataset.tag;
    $$('.fchip').forEach((x) => x.setAttribute('aria-selected', String(x === b)));
    applyFilter();
  }));

  let t;
  $('[data-gsearch]').addEventListener('input', (e) => {
    clearTimeout(t);
    t = setTimeout(() => { state.q = e.target.value.trim().toLowerCase(); applyFilter(); }, 180);
  });
}

/* A photo can carry several jersey numbers and types (WordPress); stand-ins carry one. */
const jerseysOf = (p) => p.jerseys || (p.jersey ? [p.jersey] : []);
const typesOf = (p) => p.types || (p.tag ? [p.tag] : []);

function matches(p) {
  if (state.tag !== 'All' && !typesOf(p).includes(state.tag)) return false;
  const q = state.q.replace(/^#/, '');
  if (!q) return true;
  // "07" finds 7; "0" and "00" are different numbers
  if (/^\d+$/.test(q) && q.length <= 2) return jerseysOf(p).includes(/^0+$/.test(q) ? q : String(+q));
  return p.file.toLowerCase().includes(q) || typesOf(p).some((t) => t.toLowerCase().includes(q));
}

function applyFilter() {
  state.list = all.filter(matches);
  state.shown = 0;
  layoutColumns(true);
  appendPage();
  ScrollTrigger.refresh();
  if (lenis && window.scrollY > $('[data-gbar]').offsetTop) lenis.scrollTo('#photos', { offset: -70, duration: 0.8 });
}

/* ------------------------------------------------------------------ */
/* Grid                                                                */
/* ------------------------------------------------------------------ */
function itemHTML(p, i) {
  return `
    <li class="gitem">
      <button class="gitem__btn" type="button" data-i="${i}" data-cursor="view" aria-label="Open ${p.file}">
        <img src="${src(p, 720)}" width="${p.w}" height="${p.h}" alt="${g.title}, ${(p.tag || 'game').toLowerCase()} photo ${p.n}" loading="lazy" decoding="async">
        <span class="gitem__over"><span class="gitem__name">${p.file}</span>${jerseysOf(p).length ? `<span class="gitem__tag">#${jerseysOf(p).join(' #')}</span>` : ''}</span>
      </button>
      <button class="gitem__fav" type="button" data-fav="${i}" aria-pressed="${favorites.has(favKey(g.slug, p.n))}" aria-label="Save photo ${p.n} to favorites">${HEART}</button>
    </li>`;
}

/* Masonry: each photo goes, in order, into whichever column is shortest so far.
   Heights come from the photos' known sizes, so nothing waits on images loading. */
const masonry = { cols: [], heights: [] };
let density = 3;

function columnCount() {
  const grid = $('[data-ggrid]');
  if (window.innerWidth <= 900) return 2;
  const gap = parseFloat(getComputedStyle(grid).columnGap) || 16;
  const fit = Math.floor((grid.clientWidth + gap) / (240 + gap));
  return Math.max(1, Math.min(density, fit));
}

function placeItem(el) {
  const p = state.list[+el.querySelector('.gitem__btn').dataset.i];
  const k = masonry.heights.indexOf(Math.min(...masonry.heights));
  masonry.cols[k].appendChild(el);
  masonry.heights[k] += (p && p.w ? p.h / p.w : 1) + 0.05; // 0.05 is about the gap, in column widths
}

/* Rebuild the columns. clear: drop the photos too (new filter); otherwise re-place the ones shown. */
function layoutColumns(clear) {
  const grid = $('[data-ggrid]');
  const items = clear ? [] : $$('.gitem', grid).sort((a, b) =>
    a.querySelector('.gitem__btn').dataset.i - b.querySelector('.gitem__btn').dataset.i);
  const n = columnCount();
  grid.replaceChildren();
  masonry.cols = Array.from({ length: n }, () => {
    const ul = document.createElement('ul');
    ul.className = 'gcol';
    grid.appendChild(ul);
    return ul;
  });
  masonry.heights = new Array(n).fill(0);
  items.forEach(placeItem);
}

function appendPage() {
  const next = state.list.slice(state.shown, state.shown + PAGE);
  const start = state.shown;
  const tmp = document.createElement('ul');
  tmp.innerHTML = next.map((p, k) => itemHTML(p, start + k)).join('');
  const els = [...tmp.children];
  els.forEach(placeItem);
  state.shown += next.length;

  if (!reduced && els.length) {
    gsap.set(els, { autoAlpha: 0, y: 60 });
    ScrollTrigger.batch(els, {
      start: 'top 95%', once: true,
      onEnter: (batch) => gsap.to(batch, { autoAlpha: 1, y: 0, duration: 1, ease: 'expo.out', stagger: 0.06 }),
    });
  }

  const total = state.list.length;
  $('[data-gcount]').textContent = `${Math.min(state.shown, total)} of ${total} photo${total === 1 ? '' : 's'}`;
  $('[data-gempty]').hidden = total > 0;
  $('.gmore').hidden = state.shown >= total;
  $('[data-gprogress]').style.width = `${total ? (state.shown / total) * 100 : 0}%`;
  ScrollTrigger.refresh();
}

function gridEvents() {
  $('[data-ggrid]').addEventListener('click', (e) => {
    const fav = e.target.closest('[data-fav]');
    if (fav) {
      const on = favorites.toggle(favItem(state.list[+fav.dataset.fav]));
      fav.setAttribute('aria-pressed', String(on));
      fav.classList.remove('is-pop'); void fav.offsetWidth; fav.classList.add('is-pop');
      toast(on ? 'Saved to favorites' : 'Removed from favorites');
      return;
    }
    const b = e.target.closest('.gitem__btn');
    if (b) openLightbox(+b.dataset.i);
  });
  $('[data-gmore]').addEventListener('click', appendPage);
  // auto-load as the button comes into view
  ScrollTrigger.create({
    trigger: '.gmore', start: 'top bottom+=400',
    onEnter: () => !$('.gmore').hidden && appendPage(),
  });

  $$('[data-density]').forEach((b) => b.addEventListener('click', () => {
    $$('[data-density]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    const grid = $('[data-ggrid]');
    gsap.to(grid, {
      autoAlpha: 0, duration: 0.25, onComplete: () => {
        density = +b.dataset.density;
        layoutColumns();
        ScrollTrigger.refresh();
        gsap.to(grid, { autoAlpha: 1, duration: 0.4 });
      },
    });
  }));
}

/* ------------------------------------------------------------------ */
/* Lightbox                                                            */
/* ------------------------------------------------------------------ */
const lb = {
  el: $('[data-lb]'), img: $('[data-lb-img]'), frame: $('[data-lb-frame]'), crop: $('[data-lb-crop]'),
  dims: $('[data-lb-dims]'), i: 0, cropping: false,
  ratio: null, out: null, rect: null, // crop state (rect in displayed-image px)
};
const cur = () => state.list[lb.i];

function fmtMB(px) { return (px * 4.56e-7).toFixed(2); }

function formatDims(p, f) {
  if (!f.long) return [p.w, p.h];
  const long = Math.max(p.w, p.h);
  const k = Math.min(1, f.long / long); // never larger than the original
  return [Math.round(p.w * k), Math.round(p.h * k)];
}

function updateDownload() {
  const p = cur();
  const f = downloadFormats[+$('[data-lb-format]').value];
  const [w, h] = formatDims(p, f);
  const mb = f.original ? fmtMB(w * h) : (w * h * 2.1e-7).toFixed(2);
  $('[data-lb-size]').textContent = `${w} × ${h} / ${mb} MB`;
  const link = $('[data-lb-download]');
  if (p.download) {
    // WordPress: the plugin's download endpoint (sizes made on first request, then cached)
    link.href = `${p.download}${p.download.includes('?') ? '&' : '?'}size=${f.key}`;
    link.setAttribute('download', '');
    link.removeAttribute('target');
  } else {
    // Static build: a sized stand-in copy on Unsplash
    const linkW = Math.min(w, 4000);
    link.href = photo(p.id, linkW, `&h=${Math.round((linkW * p.h) / p.w)}&dl=${encodeURIComponent(p.file)}`);
  }
}

function showPhoto(i, dir = 0) {
  lb.i = (i + state.list.length) % state.list.length;
  const p = cur();
  $('[data-lb-count]').innerHTML = `<b>${p.n}</b> / ${String(state.list.length).padStart(3, '0')}`;
  $('[data-lb-file]').textContent = p.file;
  $('[data-lb-filename]').textContent = p.file;
  updateDownload();
  updateSaved();

  const next = new Image();
  next.crossOrigin = 'anonymous';
  next.src = src(p, 1800);
  const swap = () => {
    lb.img.src = next.src;
    lb.img.alt = `${g.title}, photo ${p.n}`;
    if (!reduced) gsap.fromTo(lb.img, { autoAlpha: 0, x: dir * 60, scale: 0.98 }, { autoAlpha: 1, x: 0, scale: 1, duration: 0.7, ease: 'expo.out' });
    if (lb.cropping) requestAnimationFrame(resetCrop);
  };
  if (!reduced && dir) gsap.to(lb.img, { autoAlpha: 0, x: -dir * 40, duration: 0.2, onComplete: () => next.decode().then(swap, swap) });
  else next.decode().then(swap, swap);
  // warm the neighbours
  [1, -1].forEach((d) => { const q = state.list[(lb.i + d + state.list.length) % state.list.length]; if (q) { const im = new Image(); im.src = src(q, 1800); } });
}

/* Lightbox heart + follow button for the current photo. */
function followTarget(p) {
  const js = jerseysOf(p);
  const q = state.q.replace(/^#/, '');
  return js.includes(q) ? q : js[0] || '';
}
function updateSaved() {
  const p = cur();
  $('[data-lb-fav]').setAttribute('aria-pressed', String(favorites.has(favKey(g.slug, p.n))));
  const jersey = followTarget(p);
  const btn = $('[data-lb-follow]');
  btn.hidden = !jersey || !sport.slug;
  if (!btn.hidden) {
    const on = follows.has(followKey(sport.slug, jersey));
    btn.setAttribute('aria-pressed', String(on));
    btn.textContent = on ? `Following #${jersey}` : `Follow #${jersey} · ${g.sport}`;
  }
}

function openLightbox(i) {
  lenis && lenis.stop();
  lb.el.showModal();
  setTab('download');
  showPhoto(i);
  if (!reduced) gsap.from('.lb__panel', { x: 60, autoAlpha: 0, duration: 0.8, ease: 'expo.out' });
}
function closeLightbox() {
  lb.el.close();
}

function setTab(name) {
  $$('[data-lb-tab]').forEach((t) => t.setAttribute('aria-selected', String(t.dataset.lbTab === name)));
  $$('[data-lb-pane]').forEach((p) => { p.hidden = p.dataset.lbPane !== name; });
  lb.cropping = name === 'crop';
  lb.el.classList.toggle('is-cropping', lb.cropping);
  lb.crop.hidden = !lb.cropping;
  lb.dims.hidden = !lb.cropping;
  if (lb.cropping) {
    if (!lb.ratio && !lb.out) setAspect('original');
    requestAnimationFrame(resetCrop);
  }
}

/* ---------- crop ---------- */
function imgBox() { return { w: lb.img.clientWidth, h: lb.img.clientHeight }; }

function setAspect(kind) {
  $$('[data-aspect]').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.aspect === kind)));
  const p = cur();
  lb.out = null;
  $('[data-lb-social]').value = '';
  lb.ratio = kind === 'original' ? p.w / p.h : kind === 'custom' ? null : +kind;
  resetCrop();
}

function setSocial(idx) {
  if (idx === '') return setAspect('original');
  const s = socialSizes[+idx];
  $$('[data-aspect]').forEach((b) => b.setAttribute('aria-checked', 'false'));
  lb.ratio = s.w / s.h;
  lb.out = s;
  resetCrop();
}

function resetCrop() {
  if (!lb.cropping) return;
  const { w, h } = imgBox();
  if (!w) return;
  const r = lb.ratio || (cur().w / cur().h);
  let cw = w, ch = cw / r;
  if (ch > h) { ch = h; cw = ch * r; }
  if (!lb.ratio) { cw *= 0.8; ch *= 0.8; }
  const target = { x: (w - cw) / 2, y: (h - ch) / 2, w: cw, h: ch };
  if (lb.rect && !reduced) {
    gsap.to(lb.rect, { ...target, duration: 0.6, ease: 'expo.inOut', onUpdate: drawCrop });
  } else {
    lb.rect = target; drawCrop();
  }
}

function drawCrop() {
  const r = lb.rect;
  // the image is centred inside the frame
  const ox = lb.img.offsetLeft, oy = lb.img.offsetTop;
  Object.assign(lb.crop.style, { left: `${ox + r.x}px`, top: `${oy + r.y}px`, width: `${r.w}px`, height: `${r.h}px` });
  const p = cur();
  const k = p.w / imgBox().w;
  const sw = Math.round(r.w * k), sh = Math.round(r.h * k);
  lb.dims.textContent = lb.out ? `${lb.out.w} × ${lb.out.h} px · ${lb.out.label}` : `${sw} × ${sh} px`;
}

function cropDrag() {
  let mode = null, start, startRect;
  lb.crop.addEventListener('pointerdown', (e) => {
    e.preventDefault();
    mode = e.target.dataset.k || 'move';
    start = { x: e.clientX, y: e.clientY };
    startRect = { ...lb.rect };
    lb.crop.setPointerCapture(e.pointerId);
  });
  lb.crop.addEventListener('pointermove', (e) => {
    if (!mode) return;
    const { w: W, h: H } = imgBox();
    const dx = e.clientX - start.x, dy = e.clientY - start.y;
    const r = { ...startRect };
    if (mode === 'move') {
      r.x = gsap.utils.clamp(0, W - r.w, startRect.x + dx);
      r.y = gsap.utils.clamp(0, H - r.h, startRect.y + dy);
    } else {
      const west = mode.includes('w'), north = mode.includes('n');
      // anchor is the opposite corner
      const ax = west ? startRect.x + startRect.w : startRect.x;
      const ay = north ? startRect.y + startRect.h : startRect.y;
      let nw = gsap.utils.clamp(40, west ? ax : W - ax, startRect.w + (west ? -dx : dx));
      let nh = gsap.utils.clamp(40, north ? ay : H - ay, startRect.h + (north ? -dy : dy));
      if (lb.ratio) {
        // keep aspect: follow whichever drag axis moved more, then fit inside bounds
        if (Math.abs(dx) > Math.abs(dy)) nh = nw / lb.ratio; else nw = nh * lb.ratio;
        const maxW = west ? ax : W - ax, maxH = north ? ay : H - ay;
        if (nw > maxW) { nw = maxW; nh = nw / lb.ratio; }
        if (nh > maxH) { nh = maxH; nw = nh * lb.ratio; }
      }
      r.w = nw; r.h = nh;
      r.x = west ? ax - nw : ax;
      r.y = north ? ay - nh : ay;
    }
    lb.rect = r;
    drawCrop();
  });
  const end = () => { mode = null; };
  lb.crop.addEventListener('pointerup', end);
  lb.crop.addEventListener('pointercancel', end);
}

function saveBlob(blob, name) {
  const a = document.createElement('a');
  a.download = name;
  a.href = URL.createObjectURL(blob);
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
  toast(`Saved ${name}`);
}

async function finishCrop() {
  const p = cur();
  const suffix = lb.out ? lb.out.label.replace(/[^A-Za-z]+/g, '-') : 'crop';
  const name = p.file.replace(/\.jpe?g$/i, '') + `_${suffix}.jpg`;

  // WordPress: the server crops the full-size original and adds the watermark to the result,
  // so it can't be cropped out. Only the crop box (as fractions of the photo) is sent.
  if (p.crop) {
    const { w, h } = imgBox();
    const r = lb.rect;
    const q = new URLSearchParams({
      x: (r.x / w).toFixed(5), y: (r.y / h).toFixed(5),
      w: Math.min(r.w / w, 1).toFixed(5), h: Math.min(r.h / h, 1).toFixed(5),
      label: lb.out ? lb.out.label : 'Custom',
    });
    if (lb.out) { q.set('ow', lb.out.w); q.set('oh', lb.out.h); }
    const btn = $('[data-lb-crop-done]');
    btn.disabled = true;
    toast('Preparing your crop…');
    try {
      const res = await fetch(`${p.crop}${p.crop.includes('?') ? '&' : '?'}${q}`);
      if (!res.ok) throw new Error(res.status === 429 ? 'busy' : 'failed');
      saveBlob(await res.blob(), name);
    } catch (e) {
      toast(e.message === 'busy' ? 'Lots of crops at once. Wait a minute and try again.' : 'That crop didn’t work. Try again, or download the photo instead.');
    } finally {
      btn.disabled = false;
    }
    return;
  }

  // Static build: crop the on-screen image in the browser.
  const img = lb.img;
  const k = img.naturalWidth / imgBox().w;
  const r = lb.rect;
  const sx = r.x * k, sy = r.y * k, sw = r.w * k, sh = r.h * k;
  let ow = Math.round(sw), oh = Math.round(sh);
  if (lb.out) { ow = lb.out.w; oh = lb.out.h; }
  const canvas = document.createElement('canvas');
  canvas.width = ow; canvas.height = oh;
  const ctx = canvas.getContext('2d');
  ctx.imageSmoothingQuality = 'high';
  try {
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, ow, oh);
    const blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', 0.92));
    saveBlob(blob, name);
  } catch {
    toast('This photo can’t be cropped in the browser. Try downloading it instead.');
  }
}

function lightboxEvents() {
  $('[data-lb-format]').innerHTML = downloadFormats.map((f, i) => `<option value="${i}">${f.label}</option>`).join('');
  $('[data-lb-social]').innerHTML = '<option value="">None</option>' +
    socialSizes.map((s, i) => `<option value="${i}">${s.label}</option>`).join('');

  $('[data-lb-format]').addEventListener('change', updateDownload);
  $('[data-lb-social]').addEventListener('change', (e) => setSocial(e.target.value));
  $$('[data-aspect]').forEach((b) => b.addEventListener('click', () => setAspect(b.dataset.aspect)));
  $$('[data-lb-tab]').forEach((t) => t.addEventListener('click', () => setTab(t.dataset.lbTab)));
  $('[data-lb-close]').addEventListener('click', closeLightbox);
  $('[data-lb-prev]').addEventListener('click', () => showPhoto(lb.i - 1, -1));
  $('[data-lb-next]').addEventListener('click', () => showPhoto(lb.i + 1, 1));
  $('[data-lb-crop-cancel]').addEventListener('click', () => setTab('download'));
  $('[data-lb-crop-done]').addEventListener('click', finishCrop);
  $('[data-lb-fav]').addEventListener('click', () => {
    const on = favorites.toggle(favItem(cur()));
    updateSaved();
    const gridBtn = document.querySelector(`[data-fav="${lb.i}"]`);
    if (gridBtn) gridBtn.setAttribute('aria-pressed', String(on));
    toast(on ? 'Saved to favorites' : 'Removed from favorites');
  });
  $('[data-lb-follow]').addEventListener('click', () => {
    const jersey = followTarget(cur());
    const on = follows.toggle({ sport: sport.slug, sportName: g.sport, jersey });
    updateSaved();
    toast(on ? `Following #${jersey} in ${g.sport}. New photos show on your Favorites page.` : `Stopped following #${jersey}`);
  });
  lb.el.addEventListener('close', () => { lenis && lenis.start(); lb.rect = null; });
  lb.el.addEventListener('keydown', (e) => {
    if (e.target.matches('select, input')) return;
    if (e.key === 'ArrowRight' && !lb.cropping) showPhoto(lb.i + 1, 1);
    if (e.key === 'ArrowLeft' && !lb.cropping) showPhoto(lb.i - 1, -1);
  });
  // swipe on touch
  let sx = null;
  $('[data-lb-stage]').addEventListener('pointerdown', (e) => { if (!lb.cropping && e.pointerType !== 'mouse') sx = e.clientX; });
  $('[data-lb-stage]').addEventListener('pointerup', (e) => {
    if (sx === null) return;
    const dx = e.clientX - sx; sx = null;
    if (Math.abs(dx) > 50) showPhoto(lb.i + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1);
  });
  window.addEventListener('resize', () => { if (lb.cropping) { lb.rect = null; resetCrop(); } });
  window.addEventListener('resize', () => {
    if (masonry.cols.length && columnCount() !== masonry.cols.length) { layoutColumns(); ScrollTrigger.refresh(); }
  });
  cropDrag();
}

/* ------------------------------------------------------------------ */
/* Related, share, toast                                               */
/* ------------------------------------------------------------------ */
function renderRelated() {
  const idx = galleries.indexOf(g);
  const picks = [1, 2, 3].map((d) => galleries[(idx + d) % galleries.length]);
  $('[data-related]').innerHTML = picks.map((r) => `
    <article class="card">
      <a class="card__media" href="${galleryUrl(r)}" data-cursor="view">
        <img src="${photo(r.img, 900)}" alt="${r.title}: ${r.meta}" loading="lazy" decoding="async">
        <span class="card__badge">${r.meta}</span>
        <span class="card__count">${r.count}<small>Photos</small></span>
      </a>
      <h3 class="card__title"><a href="${galleryUrl(r)}">${r.title}</a></h3>
      <div class="card__meta"><span>${r.date}</span><span>Open gallery →</span></div>
    </article>`).join('');
}

let toastT;
function toast(msg) {
  const t = $('[data-toast]');
  t.textContent = msg;
  t.classList.add('is-on');
  clearTimeout(toastT);
  toastT = setTimeout(() => t.classList.remove('is-on'), 2600);
}

/** Share gallery: a panel with the link (copy), an email field and social networks. */
function share() {
  const dlg = $('[data-share-dialog]');
  const field = (sel) => dlg.querySelector(sel);
  const linkEl = field('[data-share-link]');
  const toEl = field('[data-share-to]');
  const msgEl = field('[data-share-msg]');
  const copyBtn = field('[data-share-copy]');
  const enc = encodeURIComponent;
  const url = () => { const u = new URL(location.href); u.hash = ''; u.searchParams.delete('photo'); return u.href; };
  const text = () => `${g.title}: game photos`;
  let msgT;
  const say = (m) => { msgEl.textContent = m; clearTimeout(msgT); msgT = setTimeout(() => { msgEl.textContent = ''; }, 3000); };

  function refresh() {
    const u = url();
    linkEl.value = u;
    const nets = {
      facebook: `https://www.facebook.com/sharer/sharer.php?u=${enc(u)}`,
      x: `https://x.com/intent/post?url=${enc(u)}&text=${enc(text())}`,
      whatsapp: `https://wa.me/?text=${enc(`${text()} ${u}`)}`,
      sms: `sms:?&body=${enc(`${text()} ${u}`)}`,
    };
    dlg.querySelectorAll('[data-net]').forEach((a) => { a.href = nets[a.dataset.net]; });
  }

  async function copy() {
    const u = linkEl.value;
    try { await navigator.clipboard.writeText(u); }
    catch { linkEl.select(); linkEl.setSelectionRange(0, u.length); if (!document.execCommand('copy')) { say('Press Ctrl+C to copy'); return; } }
    copyBtn.querySelector('use').setAttribute('href', '#i-check');
    say('Link copied');
    setTimeout(() => copyBtn.querySelector('use').setAttribute('href', '#i-copy'), 2000);
  }

  $('[data-share]').addEventListener('click', () => {
    refresh();
    msgEl.textContent = '';
    toEl.classList.remove('is-invalid');
    lenis && lenis.stop();
    dlg.showModal();
  });
  dlg.addEventListener('close', () => { lenis && lenis.start(); });
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
  dlg.querySelectorAll('[data-share-close]').forEach((b) => b.addEventListener('click', () => dlg.close()));
  linkEl.addEventListener('focus', () => linkEl.select());
  copyBtn.addEventListener('click', copy);

  // Email opens the visitor's own mail app with the link filled in (nothing is sent from here).
  field('[data-share-email]').addEventListener('submit', (e) => {
    e.preventDefault();
    const to = toEl.value.trim();
    if (to && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to)) { toEl.classList.add('is-invalid'); say('Check the email address'); toEl.focus(); return; }
    toEl.classList.remove('is-invalid');
    location.href = `mailto:${to}?subject=${enc(text())}&body=${enc(`${text()}\n${url()}`)}`;
  });
  toEl.addEventListener('input', () => toEl.classList.remove('is-invalid'));

  // Phones and tablets: the system share sheet covers every app they have.
  const more = field('[data-share-native]');
  if (navigator.share) {
    more.hidden = false;
    more.addEventListener('click', async () => {
      try { await navigator.share({ title: text(), url: url() }); } catch { /* cancelled */ }
    });
  }
}

function scenes() {
  $$('[data-split-lines]').forEach((el) => {
    const lines = splitLines(el);
    if (reduced) return;
    gsap.from(lines, { yPercent: 105, duration: 1.3, ease: 'expo.out', stagger: 0.1, scrollTrigger: { trigger: el, start: 'top 85%' } });
  });
  if (reduced) return;
  gsap.from('.related .card', {
    y: 80, autoAlpha: 0, duration: 1.2, ease: 'expo.out', stagger: 0.1,
    scrollTrigger: { trigger: '[data-related]', start: 'top 85%' },
  });
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */
renderHero();
renderFilters();
renderRelated();
initSavedBadge();
menu();
cursor();
initScroll();
navScroll();
pageTransitions();
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIntro();
layoutColumns(true);
appendPage();
gridEvents();
lightboxEvents();
share();
scenes();

// ?photo=012 opens that photo (used by links from the Favorites page)
const wanted = new URLSearchParams(location.search).get('photo');
if (wanted) {
  const i = state.list.findIndex((p) => p.n === wanted.padStart(3, '0'));
  if (i >= 0) openLightbox(i);
}
