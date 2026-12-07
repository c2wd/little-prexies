# WP/LR Sync (Photo Engine): evaluation

**Question:** should the photographer publish galleries straight from Lightroom Classic with Meow Apps' WP/LR Sync, instead of exporting a folder and dropping it on the Photos panel (or `wp prexies import`)?

**Recommendation: not now.** Keep the export-and-drop workflow for the first season. Revisit if exporting and dropping folders turns out to be the slow part of game night. If it does, the integration is feasible (about a day of work), and outlined below.

*Researched 2026-12-07. Prices and versions change; check the vendor pages before buying.*

## What it is

- Two parts:
  - **Photo Engine**, the WordPress plugin: free on wordpress.org. Version 6.6.3, 2,000+ installs, tested with current WordPress, needs PHP 8.1+.
  - **WP/LR Sync**, the Lightroom Classic publish-service plugin: paid, from the Meow Apps store.
- **Price:** on the vendor page at the time of writing, the "Professional" tier (20 sites) was **$59/year or $199 lifetime**. The page's own structured data listed different tier prices, so confirm before buying.
- **Lightroom Classic only.** Lightroom (cloud) and the mobile apps can't run plugins. That's fine here: the photographer uses Classic.
- **What it does:** publishes photos from Lightroom into the WordPress Media Library and keeps Lightroom folders, collections, keywords and metadata in sync. Re-editing in Lightroom and re-publishing replaces the file ("Switch Photos").
- **Developer hooks:** actions for extensions. The current docs list `wplr_add_media_to_collection( $mediaId, $collectionId )` and its remove counterpart; Meow Apps' own extensions also hook `wplr_create_collection( $collectionId, $inFolderId, $collection )`. There are also read functions (`get_media_from_collection()`, `get_hierarchy()`) and a REST API (`wplr/v1`).

## How it fits this site

| | Export + drop (current) | WP/LR Sync as-is | WP/LR Sync + a bridge |
|---|---|---|---|
| Photos land in the right gallery | ✅ | ❌ go to the general Media Library | ✅ via `wplr_add_media_to_collection` |
| Only 2 image sizes made, originals kept full size | ✅ | ❌ WordPress's 6+ sizes, 2560 px "-scaled" copy | ⚠️ needs re-processing after upload |
| Jersey/type tags from keywords | ✅ | ❌ (not a gallery photo when tagged) | ✅ re-run on attach |
| GPS stripped, per-gallery folders, R2 offload, AI suggestions | ✅ | ❌ | ✅ re-run on attach |
| Re-edit in Lightroom → updates the site | ❌ (delete + re-upload) | ✅ | ⚠️ sizes/offload must refresh on replace |
| Cost | $0 | $59/yr or $199 | same + about a day of work |

**Why "as-is" doesn't work:** every piece of this plugin's gallery handling runs when WordPress generates the attachment's metadata, and only for attachments whose parent is a gallery. WP/LR Sync uploads first and assigns collections afterwards, so its photos would skip all of it.

## If we build the bridge later

A small "Prexies ↔ WP/LR Sync" extension inside the plugin would need to:
1. Map each Lightroom collection to a gallery: on `wplr_create_collection`, create a draft gallery (or match an existing one by name).
2. On `wplr_add_media_to_collection`, attach the photo to that gallery, then re-run this plugin's processing for it:
   - regenerate sizes as a gallery photo (drop WordPress's extra sizes and the "-scaled" copy);
   - read keywords into jersey numbers and photo types, set the order and strip GPS;
   - move it into `galleries/<id>/`, offload to R2, and queue AI suggestions.
3. On the remove action, detach (or hide) the photo; on "Switch Photos", purge cached download sizes and re-offload.
4. Test with real Lightroom publishes, because this relies on WP/LR Sync's upload order and hook arguments, which aren't fully documented.

The double processing (WordPress makes its default sizes, then we clean up) costs server time on every photo. Worth it only if Lightroom publishing saves real time.

## Sources
- [Photo Engine on wordpress.org](https://wordpress.org/plugins/wplr-sync/)
- [WP/LR Sync on meowapps.com](https://meowapps.com/plugin/wplr-sync/)
- [WP/LR Sync API](https://meowapps.com/wplr-sync/api/)
- Meow Apps' [Basic Collections](https://github.com/jordymeow/wplr-collections/blob/master/collections.php) and [Basic Posts](https://github.com/jordymeow/wplr-posts/blob/master/posts.php) extensions (hook usage)
