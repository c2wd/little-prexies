import { photo, socialSizes } from './data.js';
import { gsap, ScrollTrigger, $, $$, reduced, heroIn, reveals, accordion, bootChrome } from './common.js';

/* Long edge in px against a 4000 × 6000 original. */
const sizes = [
  { key: 'S',        long: 600,  dims: '400 × 600',   mb: '0.1 MB', best: 'Texts & quick shares', note: 'Loads instantly on any connection.' },
  { key: 'M',        long: 1200, dims: '800 × 1200',  mb: '0.3 MB', best: 'Social posts', note: 'Sharp on every phone screen.' },
  { key: 'L',        long: 2400, dims: '1600 × 2400', mb: '0.8 MB', best: '4×6 and 5×7 prints', note: 'Also great for recruiting profiles.' },
  { key: 'XL',       long: 4800, dims: '3200 × 4800', mb: '3.2 MB', best: '8×10 and 11×14 prints', note: 'Room to crop and still print well.' },
  { key: 'Original', long: 6000, dims: '4000 × 6000', mb: '≈11 MB', best: 'Posters & banners', note: 'Every pixel off the camera.' },
];

const uses = [
  { label: 'Text or email', sub: 'Phone to phone', size: 'M', px: '1200 px long edge', why: 'Plenty sharp on any phone and small enough to send over cell data.', how: 'Image format → JPEG - M (1200 px)' },
  { label: 'Instagram post', sub: 'Feed', size: 'Crop', px: '1080 × 1350', why: 'Portrait 4:5 takes up the most room in the feed, and nothing gets trimmed.', how: 'Crop tab → Instagram Portrait' },
  { label: 'Instagram story', sub: 'Stories & reels cover', size: 'Crop', px: '1080 × 1920', why: 'Full-screen 9:16, so it doesn\'t get letterboxed.', how: 'Crop tab → Instagram Story' },
  { label: 'Facebook cover', sub: 'Profile header', size: 'Crop', px: '820 × 312', why: 'Wide and short. Slide the frame to keep heads out of the profile-photo corner.', how: 'Crop tab → Facebook Cover' },
  { label: 'Recruiting profile', sub: 'Hudl, NCSA & co.', size: 'L', px: '2400 px long edge', why: 'Big enough to look crisp on a coach\'s laptop without a giant upload.', how: 'Image format → JPEG - L (2400 px)' },
  { label: '4×6 or 5×7 print', sub: 'Frames & scrapbooks', size: 'L', px: '2400 px long edge', why: 'More than 300 dpi at these sizes. Any print shop will be happy.', how: 'Image format → JPEG - L (2400 px)' },
  { label: '8×10 or 11×14 print', sub: 'Wall & desk', size: 'XL', px: '4800 px long edge', why: 'Holds detail up close and leaves room to crop to the paper shape.', how: 'Image format → JPEG - XL (4800 px)' },
  { label: 'Poster or banner', sub: '16×20 and up', size: 'Orig.', px: '4000 × 6000', why: 'Use every pixel. Senior-night banners and bedroom posters need it.', how: 'Image format → Original file' },
];

const prints = [
  ['4 × 6',   '1200 × 1800', 'L',        'Frames, fridge, grandparents'],
  ['5 × 7',   '1500 × 2100', 'L',        'Desk frames & cards'],
  ['8 × 10',  '2400 × 3000', 'XL',       'Classic wall print'],
  ['11 × 14', '3300 × 4200', 'XL',       'Bigger wall print'],
  ['16 × 20', '4800 × 6000', 'Original', 'Posters'],
  ['20 × 30', '6000 × 9000', 'Original', 'Banners (prints well at ~200 dpi)'],
];

/* ---------- size guide ---------- */
function sizeGuide() {
  $('[data-size-img]').src = photo('1589748263853-21d0bd847017', 900, '&h=1350');
  $('[data-size-list]').innerHTML = sizes.map((s) => `
    <li class="sizes2__item" data-key="${s.key}" tabindex="0">
      <b>${s.key}</b><strong>${s.best}</strong><code>${s.dims} · ${s.mb}</code><span>${s.note}</span>
    </li>`).join('');

  // nested boxes, all anchored bottom-left, scaled by long edge
  $$('.sizes2__box').forEach((box) => {
    const s = sizes.find((x) => x.key === box.dataset.box);
    const k = s.long / 6000;
    box.style.width = `${k * 100}%`;
    box.style.height = `${k * 100}%`;
  });

  const setOn = (key) => {
    $$('.sizes2__box').forEach((b) => b.classList.toggle('is-on', b.dataset.box === key));
    $$('.sizes2__item').forEach((li) => li.classList.toggle('is-on', li.dataset.key === key));
  };
  $$('.sizes2__item').forEach((li) => {
    li.addEventListener('pointerenter', () => setOn(li.dataset.key));
    li.addEventListener('focus', () => setOn(li.dataset.key));
  });
  $('[data-size-list]').addEventListener('pointerleave', () => setOn(null));

  if (reduced) return;
  gsap.from('.sizes2__box', {
    scale: 0, duration: 1.4, ease: 'expo.out', stagger: { each: 0.12, from: 'end' },
    scrollTrigger: { trigger: '[data-size-viz]', start: 'top 75%' },
  });
  gsap.from('.sizes2__item', {
    autoAlpha: 0, x: 40, duration: 1, ease: 'expo.out', stagger: 0.08,
    scrollTrigger: { trigger: '[data-size-list]', start: 'top 80%' },
  });
}

/* ---------- "what size do I need?" ---------- */
function picker() {
  const wrap = $('[data-uses]');
  wrap.innerHTML = uses.map((u, i) => `
    <button class="use" type="button" role="radio" aria-checked="${i === 0}" data-i="${i}">
      <i></i><span>${u.label}<small>${u.sub}</small></span>
    </button>`).join('');
  const r = { size: $('[data-r-size]'), px: $('[data-r-px]'), why: $('[data-r-why]'), how: $('[data-r-how]') };

  function pick(i, animate = true) {
    const u = uses[i];
    $$('.use', wrap).forEach((b, k) => b.setAttribute('aria-checked', String(k === i)));
    const write = () => {
      r.size.textContent = u.size; r.px.textContent = u.px; r.why.textContent = u.why; r.how.textContent = u.how;
    };
    if (!animate || reduced) return write();
    gsap.timeline()
      .to([r.size, r.px, r.why, r.how], { y: -20, autoAlpha: 0, duration: 0.2, stagger: 0.03, ease: 'power2.in' })
      .add(write)
      .fromTo([r.size, r.px, r.why, r.how], { y: 30, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.6, stagger: 0.05, ease: 'expo.out' });
  }
  $$('.use', wrap).forEach((b) => b.addEventListener('click', () => pick(+b.dataset.i)));
  // arrow keys move through the radio group
  wrap.addEventListener('keydown', (e) => {
    if (!['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight'].includes(e.key)) return;
    e.preventDefault();
    const cur = $$('.use', wrap).findIndex((b) => b.getAttribute('aria-checked') === 'true');
    const n = (cur + (e.key === 'ArrowDown' || e.key === 'ArrowRight' ? 1 : -1) + uses.length) % uses.length;
    pick(n);
    $$('.use', wrap)[n].focus();
  });
  pick(0, false);
}

/* ---------- social crop shapes ---------- */
function crops() {
  const bg = photo('1770237711807-10f1d12d0e9c', 600);
  $('[data-crops]').innerHTML = socialSizes.map((s) => {
    const wide = s.w >= s.h;
    return `
    <li class="cropcard">
      <div class="cropcard__shape"><span style="aspect-ratio:${s.w}/${s.h};${wide ? 'width:100%' : 'height:100%'};background-image:url('${bg}')"></span></div>
      <div><h3>${s.label}</h3><code>${s.w} × ${s.h}</code></div>
    </li>`;
  }).join('');
  if (reduced) return;
  ScrollTrigger.batch('.cropcard', {
    start: 'top 92%', once: true,
    onEnter: (b) => gsap.fromTo(b, { autoAlpha: 0, y: 50 }, { autoAlpha: 1, y: 0, duration: 1, ease: 'expo.out', stagger: 0.05 }),
  });
  gsap.set('.cropcard', { autoAlpha: 0 });
}

/* ---------- print table ---------- */
function printTable() {
  $('[data-prints]').innerHTML = prints.map(([p, px, dl, use]) => `
    <div class="prints__row" role="row">
      <b role="cell">${p}</b><code role="cell">${px}</code><span role="cell" class="tag">${dl}</span><span role="cell">${use}</span>
    </div>`).join('');
  if (reduced) return;
  gsap.from('.prints__row:not(.prints__row--head)', {
    autoAlpha: 0, x: -30, duration: 0.9, ease: 'expo.out', stagger: 0.06,
    scrollTrigger: { trigger: '.prints__table', start: 'top 80%' },
  });
}

bootChrome();
sizeGuide();
picker();
crops();
printTable();
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn();
accordion();
reveals();
