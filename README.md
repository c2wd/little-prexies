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

### Static design build

ES modules need http, so don't open the file directly:

```bash
npm run serve        # http://localhost:5173
```

### WordPress (plugin + theme)

Needs Docker Desktop (WSL 2 backend on Windows). Work from a normal local folder, not a Google Drive folder: Docker can't reliably share Drive's virtual drive.

```bash
npm install
npm run wp:start     # builds the theme parts, then starts WordPress at http://localhost:8888 (admin / password)
npm run wp -- plugin list   # any WP-CLI command
npm run wp:stop
```

On Git Bash, set `MSYS_NO_PATHCONV=1` before WP-CLI commands that take paths like `/%postname%/`.

Plugin commands (WP-CLI):

```bash
npm run wp -- prexies import wp-content/prexies-dev/fixtures --title="Senior Night" --sport=football --level=Varsity --date=2026-10-24 --publish
npm run wp -- prexies offload          # move existing photos to the storage bucket
npm run wp -- prexies storage-test     # check the bucket
npm run wp -- prexies suggest --gallery=senior-night   # read jersey numbers with Claude (needs an API key)
npm run wp -- prexies watermark        # remake display images after changing Galleries → Watermark
```

The plugin's PHP dependencies (the official Anthropic SDK, for jersey suggestions) live in a git-ignored `vendor/`: run `npm run plugin:deps` after cloning (uses Composer's Docker image). Everything else works without it.

Jersey suggestions are off until wp-config.php has `PREXIES_ANTHROPIC_API_KEY` (optional: `PREXIES_AI_MODEL`, `PREXIES_AI_TEAM_HINT`, `PREXIES_AI_AUTO`). `npm run wp -- eval-file wp-content/prexies-dev/ai-mock-test.php <photo-id>` tests the whole path against canned responses, with no API calls.

Testing R2 storage locally: run an S3-compatible server (SeaweedFS) and point the plugin at it with a git-ignored `.wp-env.override.json`:

```bash
# scripts/wp/s3-dev.json (git-ignored):
# {"identities":[{"name":"dev","credentials":[{"accessKey":"prexiesdev","secretKey":"prexiesdev-secret-123"}],"actions":["Admin","Read","Write","List","Tagging"]},{"name":"anonymous","actions":["Read"]}]}
docker run -d --name prexies-s3 -p 8333:8333 -v "C:/dev/little-prexies/scripts/wp/s3-dev.json:/etc/seaweedfs/s3.json:ro" chrislusf/seaweedfs server -s3 -s3.config=/etc/seaweedfs/s3.json
```

`.wp-env.override.json`:

```json
{ "config": {
  "PREXIES_S3_ENDPOINT": "http://host.docker.internal:8333", "PREXIES_S3_BUCKET": "prexies",
  "PREXIES_S3_KEY": "prexiesdev", "PREXIES_S3_SECRET": "prexiesdev-secret-123", "PREXIES_S3_REGION": "us-east-1",
  "PREXIES_S3_PUBLIC_URL": "http://host.docker.internal:8333/prexies", "PREXIES_S3_REMOVE_LOCAL": true } }
```

Then `npm run wp:start`, create the bucket once (`npm run wp -- eval '(new Prexies\Galleries\S3())->request("PUT", "");'`) and run `npm run wp -- prexies storage-test`.

Dev helpers (mapped into the container at `wp-content/prexies-dev`):

```bash
npm run wp -- eval-file wp-content/prexies-dev/make-fixtures.php      # Lightroom-style test JPEGs (git-ignored)
npm run wp -- eval-file wp-content/prexies-dev/check-gallery.php 5    # what the plugin did with gallery 5's photos
```

**The static pages are the source of truth for page content.** After editing an `.html` page or anything in `assets/`, run `npm run theme` to regenerate the theme's page parts and copy the assets. Don't edit `wordpress/themes/little-prexies/parts/generated/` or the theme's `assets/` by hand.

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
gallery.html          inner page: one gallery (gallery.html?g=<slug>&photo=<n>) with filters, lightbox, download + crop, favorites
favorites.html        saved photos + followed athletes (browser-only storage), share links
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
assets/js/favorites.js  favorites/follows store (localStorage) + nav badge
assets/js/favorites-page.js  favorites page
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

## WordPress

```
wordpress/plugins/prexies-galleries/   the plugin: galleries, sports/levels/seasons, jersey + photo-type tags,
                                       chunked uploads + bulk tagging, Lightroom keyword import, GPS stripping,
                                       on-demand download sizes, REST API (/wp-json/prexies/v1/...),
                                       contact form + removal queue, R2/S3 storage, download stats,
                                       Claude jersey suggestions, watermarking + server-side crops,
                                       `wp prexies` commands
wordpress/themes/little-prexies/       the theme: hand-written head/nav/footer/functions.php around page parts
                                       generated from the static pages (scripts/build-theme.mjs)
```

The page scripts are shared. On WordPress the theme prints `window.PREXIES` (sports, galleries, photos, URLs, REST base), and `assets/js/data.js` uses it instead of the Unsplash stand-ins. On GitHub Pages it's absent, so the static build behaves as before.

### Installing on a host

1. `npm run package`: builds the theme, installs the plugin's packages and writes `dist/little-prexies.zip` and `dist/prexies-galleries.zip` (needs Python).
2. Upload `wordpress/plugins/prexies-galleries` to `wp-content/plugins/` and `wordpress/themes/little-prexies` to `wp-content/themes/` (zip and upload in WP admin, or SFTP).
3. Activate the plugin, then the theme. The theme creates the Sports, How it works, Downloads, Contact and Favorites pages and the four menus.
4. Settings → Permalinks: "Post name".
5. Put the `PREXIES_*` constants (storage, API key) in `wp-config.php` as `define()` lines.

After design changes: `npm run theme`, then upload the theme folder again — or let the deploy workflow do it.

### Automatic deploys (xCloud)

`.github/workflows/deploy.yml` builds the theme, installs the plugin's Composer packages and copies both folders to the server over SSH (rsync) on every push to `main` that touches the theme, plugin or design files. You can also run it by hand: Actions → *Deploy to xCloud* → Run workflow. Only `wp-content/themes/little-prexies` and `wp-content/plugins/prexies-galleries` are replaced; uploads, `wp-config.php`, the database and other plugins are left alone. Until the secrets are set, the workflow skips itself.

One-time setup:

1. Make a deploy key on your computer (no passphrase):
   `ssh-keygen -t ed25519 -f "$HOME\.ssh\prexies_deploy" -N '""' -C prexies-deploy`
2. In xCloud, open the site → *Access Data* (SSH/SFTP) and note the site user, the server IP and the site folder (the one that holds `wp-config.php`, usually `/var/www/<domain>`). Add the contents of `prexies_deploy.pub` as an SSH key for that site user, and make sure SSH access is enabled for it.
3. Get the server's host key: `& "C:\Program Files\Git\usr\bin\ssh-keyscan.exe" <server-ip>` (Windows' built-in `ssh-keyscan` is too old for current servers and fails with "unsupported KEX method").
4. In GitHub: repo → Settings → Secrets and variables → Actions → *New repository secret*:
   - `XCLOUD_HOST`: server IP
   - `XCLOUD_USER`: site user
   - `XCLOUD_WP_PATH`: site folder, e.g. `/var/www/example.com`
   - `XCLOUD_SSH_KEY`: the whole contents of the private key file `prexies_deploy` (no `.pub`)
   - `XCLOUD_KNOWN_HOSTS`: the output of step 3
   - `XCLOUD_SSH_PORT`: only if it isn't 22
5. Actions → *Deploy to xCloud* → Run workflow, and check the run is green.

The first install (activating the plugin and theme, permalinks, `wp-config.php` constants) is still done once by hand, as above. Asset URLs carry each file's modified time, so browsers pick up new CSS and JS straight after a deploy. The last step runs `wp cache flush`; if xCloud's page cache is on and a page looks stale, purge it in xCloud.

### Pages and menus

- **Designed pages** (home, sports, galleries, gallery, downloads, how it works, contact, search, favorites, 404) come from the static `.html` pages. Their text is edited there, not in WP admin.
- **Any other page** you add in WP admin (Pages → Add New) uses `singular.php`: the title as a page hero, the excerpt (if set) as its intro line, then the editor content styled to match (`assets/css/page.css`). Blog posts use it too.
- **Branding** (Appearance → Customize):
  - *Site Identity → Logo* replaces the crest and "Little Prexies" in the nav.
  - *Site Identity → Icon* replaces the crest in the footer, on the loading screen and during page changes.
  - *Site Identity → Site Icon* is the favicon. Without one, the crest is used, in the accent color.
  - *Colors → Accent color* replaces the red everywhere. The lighter and darker shades are worked out from it (`inc/branding.php`). Text on it is light, so pick a fairly dark, strong color.
- **Homepage hero photos:** in a gallery's Photos panel, use *Add to homepage* on a photo, or select several and use the bulk button. *Galleries → Homepage* lists them. The ring shows the newest 24 picked. With fewer than 6, it's topped up with the latest gallery covers, and a short list repeats to fill the ring. Hidden photos and unpublished galleries are skipped.
- **Menus:** Appearance → Menus has four locations: *Main navigation* and *Footer: column 1–3*. On first run the theme makes the menus *Main*, *Explore*, *Help* and *Follow* with the standard links. A footer column's heading is its menu's name, and assigning an empty menu hides the column. With no menu assigned, a location shows the standard links. The design has no dropdowns, so only top-level items show. Keep the main nav to about six items, or it gets crowded on smaller laptops.

### WordPress conversion notes

The photo upload workflow, data model, storage and build phases are planned in [docs/wordpress-uploads-plan.md](docs/wordpress-uploads-plan.md).

- `header.php` / `footer.php`: the `<header class="nav">` and `<footer>` blocks.
- Hero, sports index, galleries reel, tools, how-it-works and CTA each become a template part (marked in comments).
- `data.js` has the shape the theme should output: sports as a taxonomy, galleries as a CPT or the photo plugin's API.
  Pass it to the page with `wp_add_inline_script()` (or a REST endpoint) and keep `main.js` unchanged.
- Enqueue the scripts as `type="module"`. On WP 6.5+, use `wp_register_script_module()` / `wp_enqueue_script_module()`
  plus the import map.
