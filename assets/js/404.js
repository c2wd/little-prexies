import { gsap, $, $$, reduced, heroIn, reveals, bootChrome } from './common.js';

/* The <base> tag on this page makes "#arrow" resolve against the site root, so
   point every inline-sprite reference back at this document. */
const here = location.href.split('#')[0];
$$('use[href^="#"]').forEach((u) => u.setAttribute('href', here + u.getAttribute('href')));

/* Show the address that missed (path only, never the query string). */
$('[data-path]').textContent = decodeURIComponent(location.pathname.replace(/^\/little-prexies/, '')) || '/';

/* Pre-fill the search box with words from the bad URL, e.g. /senior-night-2025 → "senior night 2025". */
const guess = location.pathname.split('/').filter(Boolean).pop() || '';
const words = guess.replace(/\.html?$/, '').replace(/[-_+]+/g, ' ').replace(/[^\w #]/g, '').trim();
if (words && words !== 'little prexies' && words !== '404') $('[data-nf-q]').value = words;

/* Scoreboard: each digit spins through numbers, then lands on 4 · 0 · 4. */
function board() {
  const digits = $$('[data-digit]');
  if (reduced) return;
  digits.forEach((d, i) => {
    const final = d.dataset.digit;
    const seq = Array.from({ length: 10 + i * 4 }, () => Math.floor(Math.random() * 10));
    seq.push(final);
    d.innerHTML = `<span class="board__roll">${seq.map((n) => `<span>${n}</span>`).join('')}</span>`;
    const roll = d.firstElementChild;
    gsap.fromTo(roll, { yPercent: 0 }, {
      yPercent: -100 * (seq.length - 1) / seq.length,
      duration: 1.6 + i * 0.35, ease: 'expo.inOut', delay: 0.7,
      onComplete: () => { d.textContent = final; },
    });
  });
  gsap.from('[data-board]', { y: 60, rotateX: 18, autoAlpha: 0, duration: 1.4, ease: 'expo.out', delay: 0.4, transformPerspective: 900 });

  // the ticker crawls forever
  const t = $('[data-ticker]');
  t.textContent = t.textContent.repeat(3);
  gsap.to(t, { xPercent: -33.333, duration: 14, ease: 'none', repeat: -1 });

  // the flag sways
  gsap.to('[data-flag]', { rotate: -4, duration: 3, ease: 'sine.inOut', yoyo: true, repeat: -1 });
}

bootChrome();
await (document.fonts ? document.fonts.ready : Promise.resolve());
board();
heroIn();
reveals();
