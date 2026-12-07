# WordPress photo uploads: plan

How the Little Prexies site will handle the photographer's uploads once it moves from this static GitHub Pages build to WordPress.

**Status:** Phases 1–3 built and tested locally (wp-env) on 2026-12-07. Jersey suggestions tested live on a real game gallery on 2026-12-07 with Claude Haiku 5.5: about 90% of suggestions correct; Haiku kept as the model. Decisions below were made on 2026-12-07; storage choice and costs updated the same day.

## Decisions

| Question | Decision |
|---|---|
| Editing app | **Lightroom Classic.** Jersey numbers and photo types are tagged as keywords and read from each JPEG on upload. |
| Hosting | **Web host not chosen yet.** A managed WordPress host for the site itself (see [Hosting](#hosting)). |
| Photo storage + CDN | **Cloudflare R2 + Cloudflare CDN**, chosen over Amazon S3 + CloudFront (see [Storage: R2 vs. S3](#storage-r2-vs-s3)). |
| "Original" download | **Full resolution (4000 × 6000), JPEG quality 85**, about 4–6 MB each instead of about 11 MB. |
| Visibility | **Public and indexed.** Galleries, sports and the galleries list can appear in Google. Individual attachment pages stay off. |

## Scale

- **One game:** about 200–400 keepers. At quality 85 that's about 1–2.4 GB.
- **One season:** 9 sports, home and away. That's 100+ galleries and 40,000+ photos: about **200 GB of originals** (about 5 MB each) plus about 30 GB of grid and viewer sizes, so **about 230 GB stored per season**. Old seasons stay online, so storage grows every year.
- **Traffic:** about 200–500 GB/month delivered in season, with spikes when a big game is shared.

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

  All other WordPress sizes are switched off for these attachments (filter `intermediate_image_sizes_advanced` when the parent is a `prexies_gallery`; WordPress makes only the small admin thumbnail). The two display sizes are made by the plugin, watermarked (see [Watermarking](#watermarking)).
- **Download sizes, made on demand:** `GET /prexies/v1/download/{id}?size=S|M|L|XL|full|original`. Each is made from the clean original, watermarked, on first request and then cached. Long edges: S 600, M 1200, L 2400, XL 4800. The response sets `Content-Disposition: attachment` with the original filename.
- **Social crops:** made on the server (`GET /prexies/v1/crop/{id}`) from the full-size original, watermarked after cropping. The static GitHub Pages build still crops in the browser.
- <a id="hosting"></a>**Web hosting:** a managed WordPress host (e.g. Cloudways, SiteGround GrowBig, Kinsta) with an upload limit of at least 64 MB, SSH/WP-CLI access and PHP 8.2+. Photos don't live on the host, so it doesn't need much disk.
- **Photo storage:** offload uploads to **Cloudflare R2** with a media-offload plugin that supports R2 (R2 speaks the S3 API; confirm R2 support in the plugin's current version before buying). Serve them from a subdomain like `photos.<domain>` through the Cloudflare CDN, which needs the domain's DNS on Cloudflare (free plan).
- **Backups:** R2 is not the only copy. Keep the Lightroom originals on a local drive **plus** one cold cloud backup (Backblaze B2, or S3 Glacier Deep Archive at about $1/TB-month).

### Storage: R2 vs. S3

**Decision: Cloudflare R2 + Cloudflare CDN.**

Estimated monthly cost (list prices checked 2026-12-07; confirm current rates before signing up):

| | Cloudflare R2 + Cloudflare CDN | Amazon S3 + CloudFront (pay-as-you-go) |
|---|---|---|
| Storage, first season (~230 GB) | $0.015/GB-month, first 10 GB free → **≈ $3.30** | ~$0.023/GB-month → **≈ $5.30** |
| Uploads (~150k writes a season) | Free (1M Class A ops/month included) | ≈ $0.75 a season |
| Delivery to visitors | **$0: no egress fees** | $0 up to 1 TB/month (free tier), then ~$0.085/GB |
| CDN | Free plan | Included above |
| **Typical month, first season** | **≈ $2–4** | **≈ $5–6** |
| **Typical month, second season (~460 GB)** | **≈ $7** | **≈ $11** |

Why R2:
1. **No delivery bill, ever.** The site exists for parents to view and download full-res photos. A playoff gallery that goes viral costs nothing extra; on AWS, going past 1 TB in a month bills about $8.50 per 100 GB.
2. **About 35% cheaper storage**, and the gap widens every season because old galleries stay online.
3. **Simpler setup:** one dashboard. The free Cloudflare plan also caches and protects the WordPress site.
4. **Room to grow:** Cloudflare can resize images at the edge, which could later replace the WordPress-side download resizer.

When S3 would win instead: an existing AWS account, a need for Glacier-class cold storage in the same place, or CloudFront's flat-rate plans (no overages; Pro is $15/month, and the Free plan only includes 100 GB of transfer).

Sources: [Cloudflare R2 pricing](https://developers.cloudflare.com/r2/pricing/), [R2 calculator](https://r2-calculator.cloudflare.com/), [CloudFront pricing](https://aws.amazon.com/cloudfront/pricing), [CloudFront flat-rate plans](https://aws.amazon.com/about-aws/whats-new/2025/11/aws-flat-rate-pricing-plans).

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

**Phase 1: working site** (done)
1. `prexies-galleries` plugin: post type, taxonomies, keyword import, chunked upload panel, the two image sizes, the on-demand download endpoint, and the REST endpoints. Also: GPS stripping on upload, skip-duplicates on re-drop, inline jersey/type editing, cover/hide/delete per photo.
2. Theme: page parts generated from the static pages (`scripts/build-theme.mjs`); `data.js` reads `window.PREXIES` printed by the theme, and site search uses `/prexies/v1/photos` for jersey lookups.
3. Local development with `wp-env` (Docker Desktop, WSL 2), from a local clone outside Google Drive.

What Phase 1 testing showed:
- Uploads: 9 test photos including a 6.5 MB file in 1 MB chunks. All Lightroom keyword styles parsed (`13`, `#4`, `Prexies Jersey|13`).
- Processing time: a few seconds per 24 MP photo under Docker on Windows. A real host with Imagick should be faster; a 400-photo game takes a while either way, so leave the tab open while it uploads.
- **Hosting requirement found:** resizing 24 MP originals needs **Imagick, or 256–512 MB of PHP memory** for GD. Add this to the host checklist.
- The contact form is still the front-end preview (no email sent); wiring a form plugin is still open.

**Phase 2: scale and workflow** (done)
- **Cloudflare R2 storage.** Built into the plugin (no extra plugin to buy), using the S3 API with its own request signing. Configured by `PREXIES_S3_*` constants in wp-config.php. New gallery photos (original + sizes) go to the bucket and are served from its public URL; server copies can be deleted (`PREXIES_S3_REMOVE_LOCAL`). Downloads redirect to the bucket; S/M/L/XL are made once and kept there. Existing photos move with **Galleries → Storage → Move existing photos** or `wp prexies offload`. `wp prexies storage-test` / the **Test connection** button check the setup. Tested against SeaweedFS (S3-compatible) locally.
- **`wp prexies import <folder>`** (WP-CLI): creates or fills a gallery from a folder, skips files already there, `--dry-run`, `--publish`.
- **Bulk-tag grid:** click or Shift-click photos in the Photos panel, then add or remove jersey numbers, set the type, hide, show or delete them together.
- **Contact form + removal queue:** the form posts to `/prexies/v1/contact` (honeypot + 5/hour rate limit), saves a private **Request** (Galleries → Requests, with a "new" count) and emails the site admin. Removal requests show the matching photos (by filename, camera number or gallery position) with one-click **Hide**, and **Mark done**.

What Phase 2 testing found and fixed:
- **Hidden photos' files were still reachable by direct URL** (Phase 1 only removed them from listings). Hiding now moves the files to an unguessable `hidden/<token>/` location, on the server and in the bucket, and deletes cached download sizes. Showing moves them back.
- **Filename collisions once server copies are deleted:** WordPress only checks the disk for duplicate names, so a second game's `004-….jpg` could overwrite the first game's file in the bucket. Gallery photos now go in per-gallery folders (`galleries/<gallery-id>/`), and names are also checked against the database.
- A key-less delete could have targeted the bucket itself; the client now refuses it.
- Photos uploaded during Phase 1 testing stay in `2026/12/`; everything new is per-gallery.

#### Cloudflare R2 setup (when the site goes live)
1. Cloudflare dashboard → **R2** → create a bucket, e.g. `prexies-photos`.
2. Bucket → **Settings → Custom Domains** → connect `photos.<your-domain>` (domain's DNS must be on Cloudflare). That makes the bucket publicly readable at that address.
3. Bucket → **Settings → CORS policy** → add (needed for the lightbox and crop tool):
   ```json
   [{ "AllowedOrigins": ["https://<your-domain>"], "AllowedMethods": ["GET", "HEAD"], "AllowedHeaders": ["*"], "MaxAgeSeconds": 86400 }]
   ```
4. R2 → **Manage API tokens** → create a token with **Object Read & Write** on this bucket only. Copy the Access Key ID and Secret.
5. Add to wp-config.php:
   ```php
   define( 'PREXIES_S3_ENDPOINT',   'https://<account-id>.r2.cloudflarestorage.com' );
   define( 'PREXIES_S3_BUCKET',     'prexies-photos' );
   define( 'PREXIES_S3_KEY',        '<access key id>' );
   define( 'PREXIES_S3_SECRET',     '<secret>' );
   define( 'PREXIES_S3_PUBLIC_URL', 'https://photos.<your-domain>' );
   define( 'PREXIES_S3_REMOVE_LOCAL', true );
   ```
6. WordPress → **Galleries → Storage → Test connection**, then **Move existing photos to the bucket**.
7. Keep your own backup of originals (local drive + Backblaze B2 or S3 Glacier Deep Archive): with `REMOVE_LOCAL`, the bucket is the only online copy.

**Phase 3: nice to have** (done; details below)
- Automatic jersey-number suggestions (number detection on photos, confirmed by the photographer)
- Download stats per gallery and photo
- Favorites per athlete
- Evaluate WP/LR Sync for publishing straight from Lightroom

### Phase 3 as built

- **Download stats.** Each download (S/M/L/XL/original) and each social crop is counted per photo, per size, per day, in a small table (`wp_prexies_downloads`). No visitor data is stored (no IPs, no cookies; the crop limit below keeps a hashed address for one minute); downloads by logged-in editors and obvious bots aren't counted. Shown in a **Downloads** box on each gallery, a column on the galleries list, a "downloads this week" dashboard widget, and a ↓ count on each photo card.
- **Favorites and followed athletes.** Visitors heart photos (grid and lightbox) and follow an athlete (sport + jersey #) from the lightbox. Everything is saved in their own browser (localStorage): no accounts, nothing on the server. The **Favorites** page (`/favorites/`, `noindex`) shows followed athletes' newest photos across that sport's galleries (with a "new games" badge), the saved photos, and a share link that someone else can open and save. A heart in the nav shows the count. Gallery links accept `?photo=012` to open a photo directly.
- **Jersey-number suggestions (Claude API).** Uses the official Anthropic PHP SDK (`npm run plugin:deps` installs it; requests go through WordPress's HTTP API, no Guzzle). Off until `PREXIES_ANTHROPIC_API_KEY` is set in wp-config.php. New photos without a jersey keyword are read in the background (WP-Cron); there's also **Suggest jersey numbers** in the Photos panel and `wp prexies suggest`. Suggestions show on each card with **Accept** / **✕** and a bulk **Accept suggestions**; nothing is tagged until accepted. Opponents' numbers and low-confidence guesses are dropped; a `PREXIES_AI_TEAM_HINT` (e.g. "The Prexies wear red and black.") helps tell teams apart.
  - Model: `claude-haiku-5-5` (Claude Haiku 5.5) by default (change with `PREXIES_AI_MODEL`), low effort, structured JSON output. Haiku has no server-side refusal fallback, so a declined photo is just marked "refused" and left for manual tagging; if the model is switched to Opus/Sonnet, the server-side fallback is turned on automatically. Sends the 1800 px viewer copy.
  - Rough cost: about $0.0004 per photo on Claude Haiku 5.5 (measured: ~3,500 tokens in, ~80 out), about $15 for a 40,000-photo season if every photo needs it. Photos already tagged from Lightroom keywords aren't sent. (Opus 5.5 would be roughly 40× that, about $400.) Live test: about 90% of suggestions were correct, so Haiku stays; suggestions are still reviewed before tagging. If accuracy drops (new uniforms, night games), Opus is one `PREXIES_AI_MODEL` setting away.
  - **Privacy:** photos of students are sent to Anthropic's API for this. Check this fits the school's photo policy before turning it on.
  - Tested offline: real SDK requests against canned responses (normal, refusal, repeated 429). Then run live on a real gallery (about 90% correct).
### Watermarking
<a id="watermarking"></a>

Added 2026-12-07. Lightroom no longer adds the watermark: export clean JPEGs, and the site stamps the mark onto every image it shows or hands out, **after** any crop, so it can't be cropped out.

- **Settings:** Galleries → **Watermark**. A PNG with transparency, position (corners or center), size (mark width as % of the photo's short side, default 22%), opacity (default 70%), margin. Live preview on the newest gallery photo.
- **Where it's applied:**
  - the grid (720) and viewer (1800) images, made at upload;
  - every download (S/M/L/XL/full/original), made on first request and cached;
  - every crop: the browser sends only the crop box (fractions of the photo) and the output size. The server crops the full-size original, resizes, stamps the mark in the corner of the result, and sends it (`private, no-store`, not cached). Crops are sharper than before (from the original, not the 1800 px viewer copy).
- **The clean original is never linked.** In the bucket it lives at `originals/<random token>/…` and no page or API returns that key. The site's image data no longer includes the original's URL (`full` now points at the viewer image). Hiding a photo moves its public sizes; the private original stays put. Deleting a photo deletes it.
  - Optional hardening on Cloudflare: a WAF rule that blocks `/originals/*` on the photos domain (the server reads originals through the S3 API, not the public URL).
  - When photos are kept on the web server too (`PREXIES_S3_REMOVE_LOCAL` off), `uploads/galleries/.htaccess` refuses any image that isn't a generated size (Apache; tested). On **Nginx**, add the equivalent (two regex locations, in this order: the first match wins):
    ```nginx
    location ~* ^/wp-content/uploads/galleries/.*-\d+x\d+(-w\d+)?\.(jpe?g|png|webp)$ { }  # generated sizes
    location ~* ^/wp-content/uploads/galleries/.*\.(jpe?g|png|webp)$ { return 403; }      # originals
    ```
    Or keep `PREXIES_S3_REMOVE_LOCAL` on.
- **Changing the watermark:** saving new settings bumps a version. Downloads and crops use the new mark right away; the grid/viewer images are remade with **Update existing photos** on the Watermark page or `wp prexies watermark` (about 1–2 s a photo). New files get new names (`…-1800x1200-w2.jpg`), so the CDN never serves a stale copy; old files and cached downloads are deleted.
- **Already-uploaded photos with the Lightroom watermark baked in** will show two marks: re-export them clean and upload again.
- **Abuse limit:** crops are made per request, so each visitor gets 30 a minute (a hashed address in a one-minute transient, nothing stored long term). Logged-in editors aren't limited.
- **Server needs:** Imagick (preferred) or GD. GD holds 4 bytes a pixel in memory, so a 24 MP original needs about 100 MB and a 45 MP one about 180 MB: with GD, give PHP 512 MB for image work (`WP_MAX_MEMORY_LIMIT`). Originals fetched from the bucket are cached in the server's temp folder for an hour, so a run of crops on one photo downloads it once.
- **Tested locally** (wp-env + SeaweedFS), with both Imagick (website) and GD (WP-CLI): uploads, the 24-photo update run, hide/show, delete, every download size, social and custom crops (checked against a labelled grid photo), the lightbox crop button, and the Apache rule.

- **WP/LR Sync:** evaluated, not adopted for now. See [wplr-sync-evaluation.md](wplr-sync-evaluation.md).

## Open items

- Choose a web host. The requirements are under [Hosting](#hosting), plus Imagick or 256–512 MB PHP memory for resizing. Photo storage is decided: Cloudflare R2.
- Do the R2 setup steps above once the web host and domain are chosen.
- Jersey suggestions: confirm with the school that sending photos to the Claude API is OK, and add the API key to the live site's wp-config.php.
- Watermark: upload the real logo PNG (Galleries → Watermark), turn off the watermark in the Lightroom export preset, and re-export any galleries that already have it baked in.
- Set up a cold backup of originals (Backblaze B2 or S3 Glacier Deep Archive).
- Decide whether JV and freshman galleries share a season page with varsity or get their own filters by default.
