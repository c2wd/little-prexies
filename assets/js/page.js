/* WordPress: any page added in WP admin (theme template singular.php). No static design page uses it. */
import { $$, gsap, reduced, heroIn, reveals, bootChrome } from './common.js';

bootChrome();
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn();
reveals();

// Blocks in the page body rise in as they scroll into view.
if (!reduced) {
  $$('[data-prose] > *').forEach((el) => {
    gsap.from(el, { autoAlpha: 0, y: 40, duration: 1, ease: 'expo.out', scrollTrigger: { trigger: el, start: 'top 92%', once: true } });
  });
}
