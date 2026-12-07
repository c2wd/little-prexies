# Little Prexies

Photo site for the Prexies: game-day galleries for every Prexies high school team, shot and uploaded by the team photographer.

**Live preview (GitHub Pages):** https://c2wd.github.io/little-prexies/

This repo is the design/build stage. It's a static site served straight from `main` by GitHub Pages, and it will be converted into a WordPress theme afterwards.

## Stack

No build step. Everything loads as native ES modules through an import map in `index.html`.

| Piece | Library |
| --- | --- |
| Hero "jumbotron ring" (curved photo cards, duotone + RGB-split shader) | [Three.js](https://threejs.org) 0.187 |
| Intro, scroll scenes, pinned horizontal galleries, crop demo | [GSAP](https://gsap.com) 3.15 + ScrollTrigger |
| Smooth scrolling | [Lenis](https://lenis.darkroom.engineering) 1.3 |
| Type | Big Shoulders Display, Inter Tight, JetBrains Mono (Google Fonts) |

## Run locally

ES modules need http, so don't open the file directly:

```bash
node scripts/serve.mjs        # http://localhost:5173
```

## Layout

```
index.html            landing page; each section is commented with its future WP template part
how-it-works.html     how it works: scroll-driven steps, game-day clock, schools & leagues, FAQ
downloads.html        download guide: size guide, size picker, social crops, print guide, usage, FAQ
contact.html          contact: quick-route cards, topic-aware form with validation (?topic=booking|removal|game)
404.html              not found: LED scoreboard 4·0·4, search pre-filled from the bad URL (served by Pages for any missing path)
search.html           search results: jersey-number photo search + galleries, sports, help (search.html?q=...)
galleries.html        galleries index: search, sport/level filters, sort, grid/list views, grouped by month (state in the URL)
sports.html           sports index: season filter, sport tiles, latest galleries per sport (sports.html#<sport>)
gallery.html          inner page: one gallery (gallery.html?g=<slug>) with filters, lightbox, download + crop
assets/css/main.css   tokens at the top, then one block per section (shared by every page)
assets/css/gallery.css  gallery page only
assets/css/sports.css   sports index only
assets/css/galleries.css  galleries index only
assets/css/pages.css      how-it-works, downloads, contact, 404
assets/css/search.css     search results only
assets/js/data.js     sports, galleries, crop presets, download sizes, photo IDs
assets/js/hero-gl.js  Three.js hero
assets/js/common.js   shared: smooth scroll, nav, cursor, menu, page-transition curtain
assets/js/main.js     landing page: content, preloader/intro, scroll scenes
assets/js/gallery.js  gallery page: grid, filters/search, lightbox, download + crop-to-social export
assets/js/how.js      how it works: sticky story, clock line
assets/js/downloads.js  downloads: size boxes, picker, crop shapes, print table
assets/js/contact.js  contact form: topics, extra fields, validation, success state (no backend yet)
assets/js/404.js      404: scoreboard roll, path echo, search guess
assets/js/search.js   search: query parsing (jersey numbers + words), tabs, result groups
assets/js/galleries.js  galleries index: filters, URL state, grid/list, hover preview
assets/js/sports.js   sports index: season filter (GSAP Flip), per-sport sections
```

## Photos

The photos are **stand-ins** from Unsplash (free license), hotlinked by ID in `assets/js/data.js`.
Swap them for real Little Prexies galleries before launch. The hero ring needs CORS-enabled image
URLs, because WebGL textures can't load cross-origin images without it. The WordPress media library
on the same domain will be fine.

## WordPress conversion notes

The photo upload workflow, data model, storage and build phases are planned in [docs/wordpress-uploads-plan.md](docs/wordpress-uploads-plan.md).

- `header.php` / `footer.php`: the `<header class="nav">` and `<footer>` blocks.
- Hero, sports index, galleries reel, tools, how-it-works and CTA each become a template part (marked in comments).
- `data.js` has the shape the theme should output: sports as a taxonomy, galleries as a CPT or the photo plugin's API.
  Pass it to the page with `wp_add_inline_script()` (or a REST endpoint) and keep `main.js` unchanged.
- Enqueue the scripts as `type="module"`. On WP 6.5+, use `wp_register_script_module()` / `wp_enqueue_script_module()`
  plus the import map.
