<?php
/**
 * WP-CLI: wp prexies import <folder> ...
 * Loads every JPEG in a folder (on the server) into a gallery, the same way the Photos panel does.
 */

namespace Prexies\Galleries;

use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

class CLI {

	/**
	 * Import a folder of JPEGs (a Lightroom export) into a gallery.
	 *
	 * Files already in the gallery (same filename) are skipped, so you can re-run it after an interruption.
	 * Jersey numbers and photo types are read from the Lightroom keywords; GPS is stripped.
	 *
	 * ## OPTIONS
	 *
	 * <folder>
	 * : Folder of .jpg files on the server.
	 *
	 * [--gallery=<id|slug>]
	 * : Add to an existing gallery.
	 *
	 * [--title=<title>]
	 * : Create a new gallery with this title (when --gallery isn't given).
	 *
	 * [--sport=<slug>]
	 * : Sport for a new gallery, e.g. football, track-and-field.
	 *
	 * [--level=<name>]
	 * : Level for a new gallery, e.g. Varsity, JV, Freshman. Separate several with commas: "JH,Varsity".
	 *
	 * [--date=<Y-m-d>]
	 * : Event date for a new gallery.
	 *
	 * [--opponent=<name>]
	 * : Opponent for a new gallery.
	 *
	 * [--venue=<name>]
	 * : Venue for a new gallery.
	 *
	 * [--home-away=<home|away|neutral>]
	 * : Home or away for a new gallery.
	 *
	 * [--publish]
	 * : Publish the gallery when the import finishes (new galleries start as drafts).
	 *
	 * [--dry-run]
	 * : List what would be imported without changing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     # New gallery from a Lightroom export, published at the end
	 *     wp prexies import /srv/exports/2026-10-24-senior-night --title="Senior Night" --sport=football --level=Varsity --date=2026-10-24 --opponent=Ridgeview --home-away=home --publish
	 *
	 *     # Finish an interrupted upload into an existing gallery
	 *     wp prexies import /srv/exports/2026-10-24-senior-night --gallery=senior-night
	 *
	 * @when after_wp_load
	 */
	public function import( array $args, array $assoc ): void {
		[ $folder ] = $args;
		$folder     = rtrim( $folder, '/\\' );
		if ( ! is_dir( $folder ) ) {
			WP_CLI::error( "Folder not found: $folder" );
		}
		$files = array_values( array_filter( (array) scandir( $folder ), fn( $f ) => preg_match( '/\.jpe?g$/i', $f ) && is_file( "$folder/$f" ) ) );
		natcasesort( $files );
		$files = array_values( $files );
		if ( ! $files ) {
			WP_CLI::error( "No .jpg files in $folder" );
		}
		$dry = (bool) Utils\get_flag_value( $assoc, 'dry-run', false );

		$gallery = $this->resolve_gallery( $assoc, $dry );
		$todo    = [];
		$skipped = 0;
		foreach ( $files as $f ) {
			if ( $gallery && find_by_source_name( $gallery, $f ) ) {
				++$skipped;
			} else {
				$todo[] = $f;
			}
		}
		WP_CLI::log( sprintf( '%d JPEGs in folder: %d to import, %d already in the gallery.', count( $files ), count( $todo ), $skipped ) );
		if ( $dry ) {
			foreach ( $todo as $f ) {
				WP_CLI::log( "  would import: $f" );
			}
			WP_CLI::success( 'Dry run: nothing changed.' );
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_raise_memory_limit( 'image' );

		$progress = Utils\make_progress_bar( 'Importing', count( $todo ) );
		$ok       = 0;
		$failed   = [];
		foreach ( $todo as $f ) {
			// media_handle_sideload moves the file, so hand it a temporary copy.
			$tmp = wp_tempnam( $f );
			if ( ! copy( "$folder/$f", $tmp ) ) {
				$failed[] = "$f: could not copy";
				$progress->tick();
				continue;
			}
			$id = with_gallery_upload_dir(
				$gallery,
				fn() => media_handle_sideload(
					[ 'name' => sanitize_file_name( $f ), 'tmp_name' => $tmp ],
					$gallery,
					null,
					[ 'post_title' => preg_replace( '/\.[^.]+$/', '', $f ) ]
				)
			);
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( is_wp_error( $id ) ) {
				$failed[] = "$f: " . $id->get_error_message();
			} else {
				update_post_meta( $id, '_px_source_name', sanitize_text_field( $f ) );
				if ( ! has_post_thumbnail( $gallery ) ) {
					set_post_thumbnail( $gallery, $id );
				}
				++$ok;
			}
			$progress->tick();
		}
		$progress->finish();
		bust_cache();

		if ( Utils\get_flag_value( $assoc, 'publish', false ) && 'publish' !== get_post_status( $gallery ) ) {
			wp_update_post( [ 'ID' => $gallery, 'post_status' => 'publish' ] );
			WP_CLI::log( 'Gallery published.' );
		}
		foreach ( $failed as $msg ) {
			WP_CLI::warning( $msg );
		}
		$photos = count( gallery_photo_ids( $gallery, true ) );
		$msg    = sprintf( 'Imported %d photo%s into "%s" (%d photos in the gallery). Edit: %s', $ok, 1 === $ok ? '' : 's', get_the_title( $gallery ), $photos, admin_url( 'post.php?post=' . $gallery . '&action=edit' ) );
		$failed ? WP_CLI::warning( $msg ) : WP_CLI::success( $msg );
	}

	/**
	 * Move gallery photos that are still only on this server to the storage bucket (Cloudflare R2).
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Stop after this many photos.
	 *
	 * [--dry-run]
	 * : Count what would be moved.
	 *
	 * @when after_wp_load
	 */
	public function offload( array $args, array $assoc ): void {
		if ( ! storage_enabled() ) {
			WP_CLI::error( 'Storage is not configured. Add the PREXIES_S3_* constants to wp-config.php (see Galleries → Storage).' );
		}
		$limit = (int) ( $assoc['limit'] ?? -1 );
		$ids   = pending_offload_ids( $limit > 0 ? $limit : -1 );
		WP_CLI::log( sprintf( '%d photo%s to move.', count( $ids ), 1 === count( $ids ) ? '' : 's' ) );
		if ( Utils\get_flag_value( $assoc, 'dry-run', false ) || ! $ids ) {
			return;
		}
		$progress = Utils\make_progress_bar( 'Moving', count( $ids ) );
		$failed   = 0;
		foreach ( $ids as $id ) {
			$res = offload_attachment( $id );
			if ( is_wp_error( $res ) ) {
				++$failed;
				WP_CLI::warning( "#$id: " . $res->get_error_message() );
			}
			$progress->tick();
		}
		$progress->finish();
		bust_cache();
		$failed ? WP_CLI::warning( "$failed failed." ) : WP_CLI::success( 'All moved.' );
	}

	/**
	 * Check the storage bucket: upload, read back from the public URL, delete.
	 *
	 * @subcommand storage-test
	 * @when after_wp_load
	 */
	public function storage_test(): void {
		if ( ! storage_enabled() ) {
			WP_CLI::error( 'Storage is not configured.' );
		}
		$res = ( new S3() )->test();
		is_wp_error( $res ) ? WP_CLI::error( $res->get_error_message() ) : WP_CLI::success( 'Storage works.' );
	}

	/**
	 * Read jersey numbers with Claude for photos that have none, and store them as suggestions.
	 *
	 * ## OPTIONS
	 *
	 * [--gallery=<id|slug>]
	 * : Only this gallery (default: every gallery).
	 *
	 * [--limit=<n>]
	 * : Stop after this many photos.
	 *
	 * [--accept]
	 * : Tag the suggested numbers right away instead of leaving them for review.
	 *
	 * @when after_wp_load
	 */
	public function suggest( array $args, array $assoc ): void {
		if ( ! ai_enabled() ) {
			WP_CLI::error( 'Jersey suggestions are off: define PREXIES_ANTHROPIC_API_KEY in wp-config.php and run composer install in the plugin folder.' );
		}
		$gallery = 0;
		if ( ! empty( $assoc['gallery'] ) ) {
			$g       = $assoc['gallery'];
			$post    = ctype_digit( (string) $g ) ? get_post( (int) $g ) : get_post( find_gallery_by_text( (string) $g ) );
			$gallery = $post && CPT === $post->post_type ? (int) $post->ID : 0;
			if ( ! $gallery ) {
				WP_CLI::error( "No gallery found for --gallery=$g" );
			}
		}
		$ids = ai_pending_ids( $gallery, (int) ( $assoc['limit'] ?? -1 ) );
		WP_CLI::log( sprintf( '%d untagged photo%s to read with %s.', count( $ids ), 1 === count( $ids ) ? '' : 's', ai_config()['model'] ) );
		$accept = (bool) Utils\get_flag_value( $assoc, 'accept', false );
		$in      = 0;
		$out     = 0;
		$found   = 0;
		foreach ( $ids as $id ) {
			$res = suggest_jerseys( $id );
			if ( is_wp_error( $res ) ) {
				WP_CLI::warning( "#$id: " . $res->get_error_message() );
				continue;
			}
			$in  += $res['usage']['in'] ?? 0;
			$out += $res['usage']['out'] ?? 0;
			$nums = array_column( $res['numbers'], 'number' );
			$found += count( $nums );
			if ( $accept ) {
				ai_accept( $id );
			}
			WP_CLI::log( sprintf( '  %-32s %s', source_name( $id ), $nums ? '#' . implode( ' #', $nums ) : ( 'refused' === $res['status'] ? '(declined)' : '(none)' ) ) );
		}
		bust_cache();
		WP_CLI::success( sprintf( '%d numbers found. Tokens: %s in, %s out.', $found, number_format( $in ), number_format( $out ) ) );
	}

	/**
	 * Remake photos' grid and viewer images with the current watermark (Galleries → Watermark), move
	 * originals in the bucket to their private location, and clear cached downloads.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Redo every gallery photo, not just those made with older settings.
	 *
	 * [--limit=<n>]
	 * : Stop after this many photos.
	 *
	 * @when after_wp_load
	 */
	public function watermark( array $args, array $assoc ): void {
		if ( Utils\get_flag_value( $assoc, 'all', false ) ) {
			global $wpdb;
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT a.ID FROM {$wpdb->posts} a JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE 'image/%%' ORDER BY a.ID", CPT ) ) ); // phpcs:ignore WordPress.DB
			$lim = (int) ( $assoc['limit'] ?? 0 );
			$ids = $lim > 0 ? array_slice( $ids, 0, $lim ) : $ids;
		} else {
			$ids = pending_watermark_ids( (int) ( $assoc['limit'] ?? -1 ) );
		}
		WP_CLI::log( sprintf( '%d photos to update (%s, %s).', count( $ids ), wm_active() ? 'watermark v' . wm_version() : 'no watermark set', image_lib() ) );
		$progress = Utils\make_progress_bar( 'Updating', count( $ids ) );
		$failed   = 0;
		foreach ( $ids as $id ) {
			$res = apply_watermark( $id );
			if ( is_wp_error( $res ) ) {
				++$failed;
				WP_CLI::warning( "#$id: " . $res->get_error_message() );
			}
			$progress->tick();
		}
		$progress->finish();
		bust_cache();
		$failed ? WP_CLI::warning( "$failed failed." ) : WP_CLI::success( 'Done.' );
	}

	/**
	 * Read the Lightroom keywords again and add any missing jersey and type tags.
	 * Fixes photos uploaded before 0.5.3, where WordPress dropped every keyword when the first was "0".
	 * Tags are only added, never removed, so hand-made tags stay.
	 *
	 * ## OPTIONS
	 *
	 * [--gallery=<id|slug>]
	 * : Only this gallery. Default: every gallery.
	 *
	 * [--all]
	 * : Every photo. Default: only photos with no jersey tag.
	 *
	 * [--dry-run]
	 * : Show what would be tagged without changing anything.
	 *
	 * @when after_wp_load
	 */
	public function rekeyword( array $args, array $assoc ): void {
		global $wpdb;
		$dry     = (bool) Utils\get_flag_value( $assoc, 'dry-run', false );
		$gallery = ! empty( $assoc['gallery'] ) ? $this->resolve_gallery( [ 'gallery' => $assoc['gallery'] ], true ) : 0;
		$sql     = "SELECT a.ID FROM {$wpdb->posts} a JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE 'image/%%'" . ( $gallery ? ' AND g.ID = %d' : '' ) . ' ORDER BY a.ID';
		$ids     = array_map( 'intval', $wpdb->get_col( $gallery ? $wpdb->prepare( $sql, CPT, $gallery ) : $wpdb->prepare( $sql, CPT ) ) ); // phpcs:ignore WordPress.DB
		if ( ! Utils\get_flag_value( $assoc, 'all', false ) ) {
			$ids = array_values( array_filter( $ids, fn( $id ) => ! photo_terms( $id )['jerseys'] ) );
		}
		WP_CLI::log( sprintf( '%d photos to check.', count( $ids ) ) );
		$changed = 0;
		$failed  = 0;
		foreach ( $ids as $id ) {
			$tmp  = '';
			$file = (string) get_attached_file( $id );
			$key  = (string) get_post_meta( $id, '_px_orig_key', true );
			if ( $key && storage_enabled() ) {
				// The clean original in the bucket (the server copy may be gone or watermarked).
				$tmp = work_dir() . 'kw-' . wp_generate_password( 12, false ) . '.jpg';
				$res = ( new S3() )->get_to_file( $key, $tmp );
				if ( is_wp_error( $res ) ) {
					++$failed;
					WP_CLI::warning( "#$id: " . $res->get_error_message() );
					wp_delete_file( $tmp );
					continue;
				}
				$file = $tmp;
			}
			if ( ! $file || ! is_readable( $file ) ) {
				++$failed;
				WP_CLI::warning( "#$id: original file not found." );
				continue;
			}
			$keywords = read_keywords( $file );
			if ( $tmp ) {
				wp_delete_file( $tmp );
			}
			$before = photo_terms( $id );
			if ( $dry ) {
				$found = [ 'jerseys' => [], 'types' => [] ];
				foreach ( $keywords as $kw ) {
					$kw = trim( (string) $kw );
					$kw = str_contains( $kw, '|' ) ? trim( substr( strrchr( $kw, '|' ), 1 ) ) : $kw;
					if ( preg_match( '/^(?:jersey\s*)?#?(\d{1,2})$/i', $kw, $m ) ) {
						$found['jerseys'][] = jersey_key( $m[1] );
					} else {
						foreach ( photo_types() as $t ) {
							if ( 0 === strcasecmp( $t, $kw ) ) {
								$found['types'][] = $t;
							}
						}
					}
				}
				$new_j = array_diff( $found['jerseys'], $before['jerseys'] );
				$new_t = array_diff( $found['types'], $before['types'] );
			} else {
				apply_keywords( $id, $keywords );
				$after = photo_terms( $id );
				$new_j = array_diff( $after['jerseys'], $before['jerseys'] );
				$new_t = array_diff( $after['types'], $before['types'] );
			}
			if ( $new_j || $new_t ) {
				++$changed;
				WP_CLI::log( sprintf( '#%d %s: %s%s', $id, wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ), $new_j ? '#' . implode( ' #', $new_j ) . ' ' : '', $new_t ? '(' . implode( ', ', $new_t ) . ')' : '' ) );
			}
		}
		bust_cache();
		$msg = sprintf( '%d photo%s %s new tags.', $changed, 1 === $changed ? '' : 's', $dry ? 'would get' : 'got' );
		$failed ? WP_CLI::warning( "$msg $failed could not be read." ) : WP_CLI::success( $msg );
	}

	/** Existing gallery from --gallery, or a new draft from --title and friends. */
	private function resolve_gallery( array $assoc, bool $dry ): int {
		if ( ! empty( $assoc['gallery'] ) ) {
			$g    = $assoc['gallery'];
			$post = ctype_digit( (string) $g ) ? get_post( (int) $g ) : get_post( find_gallery_by_text( (string) $g ) );
			if ( ! $post || CPT !== $post->post_type ) {
				WP_CLI::error( "No gallery found for --gallery=$g" );
			}
			WP_CLI::log( sprintf( 'Gallery: %s (#%d, %s)', $post->post_title, $post->ID, $post->post_status ) );
			return (int) $post->ID;
		}
		if ( empty( $assoc['title'] ) ) {
			WP_CLI::error( 'Give --gallery=<id|slug> for an existing gallery, or --title=<title> to create one.' );
		}
		$sport = $assoc['sport'] ?? '';
		if ( $sport && ! term_exists( $sport, 'sport' ) ) {
			WP_CLI::error( "Unknown sport '$sport'. Sports: " . implode( ', ', wp_list_pluck( get_terms( [ 'taxonomy' => 'sport', 'hide_empty' => false ] ), 'slug' ) ) );
		}
		$date = $assoc['date'] ?? '';
		if ( $date && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			WP_CLI::error( '--date must look like 2026-10-24' );
		}
		if ( $dry ) {
			WP_CLI::log( "Would create gallery \"{$assoc['title']}\"." );
			return 0;
		}
		$id = wp_insert_post( [ 'post_type' => CPT, 'post_status' => 'draft', 'post_title' => $assoc['title'] ], true );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id );
		}
		if ( $sport ) {
			wp_set_object_terms( $id, $sport, 'sport' );
		}
		if ( ! empty( $assoc['level'] ) ) {
			wp_set_object_terms( $id, array_filter( array_map( 'trim', explode( ',', $assoc['level'] ) ) ), 'level' );
		}
		$meta = [ '_px_event_date' => $date, '_px_opponent' => $assoc['opponent'] ?? '', '_px_venue' => $assoc['venue'] ?? '', '_px_home_away' => $assoc['home-away'] ?? '' ];
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, sanitize_text_field( $v ) );
		}
		if ( $date ) {
			wp_set_object_terms( $id, current_school_year( strtotime( $date ) ), 'season' );
		}
		WP_CLI::log( sprintf( 'Created draft gallery "%s" (#%d).', $assoc['title'], $id ) );
		return (int) $id;
	}
}

WP_CLI::add_command( 'prexies', __NAMESPACE__ . '\\CLI' );
