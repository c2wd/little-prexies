# WordPress photo uploads: plan

How the Little Prexies site will handle the photographer's uploads once it moves from this static GitHub Pages build to WordPress.

**Status:** planned, not built. Decisions below were made on 2026-12-07.

## Decisions

| Question | Decision |
|---|---|
| Editing app | **Lightroom Classic.** Jersey numbers and photo types are tagged as keywords and read from each JPEG on upload. |
| Hosting | **Not chosen yet.** Recommendation: a managed WordPress host plus Cloudflare R2 for photo storage (see [Hosting](#hosting)). |
| "Original" download | **Full resolution (4000 × 6000), JPEG quality 85**, about 4–6 MB each instead of about 11 MB. |
| Visibility | **Public and indexed.** Galleries, sports and the galleries list can appear in Google. Individual attachment pages stay off. |

## Scale

- **One game:** about 200–400 keepers. At quality 85 that's about 1–2.4 GB.
- **One season:** 9 sports, home and away. That's 100+ galleries and 40,000+ photos, roughly 100+ GB of originals.

At that volume the plain media library isn't enough. The plan needs its own data model, upload path and storage.

## 1. Photographer workflow

### One-time Lightroom Classic setup

- **Keyword hierarchy:**
  - `Prexies Jersey` → `1` … `99`
  - `Photo Type` → `Action`, `Sideline`, `Team`, `Portraits`

  Put these in a **Keyword Set** so tagging is one keystroke while culling.
- **Export preset "Prexies Web":**
  - Format: JPEG, **quality 85**, sRGB
  - Image sizing: **off** (full resolution)
  - Output sharpening: Screen, Standard
  - Metadata: All except Camera Raw info. **Include keywords. Check "Remove Location Info"**, so no GPS goes out on photos of students.
  - File naming: `{Sequence # (001)}, {Custom Text}_LP_{Filename number suffix}`, which gives names like `012, Senior Night_LP_0424.jpg`

### Per game

1. Cull and edit.
2. Tag jersey numbers and photo types with the keyword set.
3. Export with **Prexies Web** to a folder named for the event.
4. In WordPress: **Galleries → Add New**. Set the title, sport, level, opponent, home/away, date and venue.
5. Drag the export folder onto the **Photos** panel. Files upload in chunks, with a progress bar per file.
6. Review the grid, fix missing tags with bulk tagging, pick the cover, and **Publish**.

**Large events:** `wp prexies import <folder> --gallery=<id|slug>` (WP-CLI). This creates or fills a gallery from a folder on the server, with no browser upload.

**Later option:** WP/LR Sync (Meow Apps), to publish a Lightroom collection straight to WordPress. Evaluate it after Phase 1 works.

## 2. Data model (plugin: `prexies-galleries`)

The plugin is kept separate from the theme, so the content survives a redesign.

| Piece | Type | Fields / notes |
|---|---|---|
| `prexies_gallery` | Custom post type | title, event date, opponent, venue, home/away, cover (featured image), photo count (cached) |
| `sport` | Taxonomy on galleries | season (Fall / Winter / Spring / All Year), tile image, order |
| `level` | Taxonomy on galleries | Varsity, JV, Freshman, Girls/Boys variants |
| `season` | Taxonomy on galleries | e.g. `2026-27` |
| Photos | Attachments | `post_parent` = gallery. Ordered by EXIF capture time, then filename. |
| `jersey` | Taxonomy on attachments | Filled from `Prexies Jersey › N` keywords |
| `photo_type` | Taxonomy on attachments | Filled from `Photo Type › …` keywords |
| `_prexies_hidden` | Attachment meta | Set by a removal request. Hides the photo everywhere. |

**Keyword import:** hook `wp_generate_attachment_metadata` / `add_attachment`. Read the IPTC keywords from the file (`wp_read_image_metadata()` → `keywords`), then map `Prexies Jersey|N` and `Photo Type|X` to the taxonomies. Unknown keywords are ignored.

## 3. Admin screens

- **Gallery edit → Photos panel:** drag-and-drop (plupload, chunked, at least 3 parallel), per-file progress, retry on failure, and auto-attach to the gallery.
- **Bulk-tag grid:** select photos, then add or remove jersey numbers, set the type, hide or remove, set the cover, or reorder.
- **Removal queue:** contact-form requests with topic "Photo removal" land here. One click hides the photo and marks the request done.

## 4. Images and storage

- **Generated at upload (gallery photos only):**
  - `prexies-grid`: 720 px long edge
  - `prexies-view`: 1800 px long edge

  All other WordPress sizes are switched off for these attachments (filter `intermediate_image_sizes_advanced` when the parent is a `prexies_gallery`). That's about 70% less processing and disk.
- **Download sizes, made on demand:** `GET /prexies/v1/download/{id}?size=S|M|L|XL|original`. The resize happens with `WP_Image_Editor` on first request and is then cached. Long edges: S 600, M 1200, L 2400, XL 4800. The response sets `Content-Disposition: attachment` with the original filename.
- **Social crops:** these stay client-side (canvas), as in the current gallery page. That needs the images served from the site's own domain or with CORS headers.
- <a id="hosting"></a>**Hosting:** a managed WordPress host (e.g. Cloudways, SiteGround GrowBig, Kinsta) with an upload limit of at least 64 MB, SSH/WP-CLI access and PHP 8.2+. Offload media to **Cloudflare R2** (WP Offload Media or similar) behind the Cloudflare CDN. That's about $0.015/GB-month with no download fees, roughly $1–3/month for a season.

## 5. Front end

- **REST endpoints** return the same shapes as today's `assets/js/data.js`, so `main.js`, `gallery.js`, `sports.js`, `galleries.js` and `search.js` barely change:
  - `/prexies/v1/galleries` (filters: sport, level, season, q)
  - `/prexies/v1/galleries/{slug}/photos` (paged; `?jersey=13&type=Action`)
  - `/prexies/v1/sports`
  - `/prexies/v1/search?q=volleyball+7`
- **Theme templates:** `front-page.php`, `archive-prexies_gallery.php` (galleries), `single-prexies_gallery.php`, `taxonomy-sport.php` / sports index, `search.php`, `404.php`, and page templates for How it works, Downloads and Contact.
- **Scripts:** load as modules (`wp_register_script_module`) with the import map (GSAP, Lenis, Three.js).
- **Contact form:** swap in a form plugin (Gravity Forms / WPForms / CF7) and keep the topics: General, Photo removal, Request a game, Download help.

## 6. Privacy and SEO

- No athlete names, only jersey numbers.
- **Indexed:** gallery, sport and galleries-list pages, with titles, descriptions, `ImageGallery` / `SportsEvent` structured data and an XML sitemap.
- **Not indexed:** attachment pages (redirected to their gallery) and search results (`noindex`).
- GPS location is stripped at export (Lightroom). As a backstop, the plugin strips any GPS EXIF it finds on upload.
- Removal requests hide a photo immediately. Cached download files for that photo are deleted.

## 7. Build phases

**Phase 1: working site**
1. `prexies-galleries` plugin: post type, taxonomies, keyword import, chunked upload panel, the two image sizes, the on-demand download endpoint, and the REST endpoints.
2. Theme: convert the current static pages to templates, with `data.js` replaced by REST calls.
3. Local development with `wp-env` (needs Docker; not yet checked on the dev machine).

**Phase 2: scale and workflow**
- Cloudflare R2 offload and the CDN
- `wp prexies import` folder import (WP-CLI)
- Bulk-tag grid
- Removal queue tied to the contact form

**Phase 3: nice to have**
- Automatic jersey-number suggestions (number detection on photos, confirmed by the photographer)
- Download stats per gallery and photo
- Favorites per athlete
- Evaluate WP/LR Sync for publishing straight from Lightroom

## Open items

- Choose a host. The recommendation above has the requirements.
- Confirm Docker is available for `wp-env`, or pick another local WordPress setup.
- Decide whether JV and freshman galleries share a season page with varsity or get their own filters by default.
