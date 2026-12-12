<?php
/**
 * Media handling for gallery photos: sizes, keyword tagging, ordering, GPS stripping.
 * Only applies to attachments whose parent is a gallery; the rest of the media library is untouched.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const SIZE_GRID = 'prexies-grid'; // thumbnails in the gallery grid
const SIZE_VIEW = 'prexies-view'; // full-screen viewer

add_action(
	'after_setup_theme',
	function (): void {
		add_image_size( SIZE_GRID, 720, 720, false );
		add_image_size( SIZE_VIEW, 1800, 1800, false );
	}
);

/* ------------------------------------------------------------------ */
/* Where gallery photos are stored: uploads/galleries/<gallery-id>/    */
/* ------------------------------------------------------------------ */

/**
 * Run an upload into a gallery's own folder. Used by the Photos panel and `wp prexies import`.
 * Per-gallery folders keep bucket keys from colliding across games, even when the server copy
 * has been removed (WordPress only checks the disk for name clashes).
 */
function with_gallery_upload_dir( int $gallery_id, callable $fn ) {
	$dir_filter = function ( array $dirs ) use ( $gallery_id ): array {
		$sub            = '/galleries/' . $gallery_id;
		$dirs['subdir'] = $sub;
		$dirs['path']   = $dirs['basedir'] . $sub;
		$dirs['url']    = $dirs['baseurl'] . $sub;
		return $dirs;
	};
	// Also check the database, so a name whose file now lives only in the bucket isn't reused.
	$name_filter = function ( string $filename, string $ext, string $dir ) use ( $gallery_id ): string {
		$base = pathinfo( $filename, PATHINFO_FILENAME );
		$n    = 1;
		while ( attached_file_exists( "galleries/$gallery_id/$filename" ) ) {
			$filename = $base . '-' . ( ++$n ) . $ext;
		}
		return $filename;
	};
	add_filter( 'upload_dir', $dir_filter, 99 );
	add_filter( 'wp_unique_filename', $name_filter, 10, 3 );
	try {
		return $fn();
	} finally {
		remove_filter( 'upload_dir', $dir_filter, 99 );
		remove_filter( 'wp_unique_filename', $name_filter, 10 );
	}
}

function attached_file_exists( string $rel ): bool {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $rel ) ); // phpcs:ignore WordPress.DB
}

/**
 * Gallery photos: WordPress makes only the admin thumbnail (it normally makes 6+ sizes). The grid and
 * viewer sizes are made by images.php, watermarked.
 */
add_filter(
	'intermediate_image_sizes_advanced',
	function ( array $sizes, array $meta, int $attachment_id = 0 ): array {
		if ( ! $attachment_id || ! attachment_gallery_id( $attachment_id ) ) {
			return $sizes;
		}
		$keep = [];
		foreach ( [ 'thumbnail' ] as $name ) {
			if ( isset( $sizes[ $name ] ) ) {
				$keep[ $name ] = $sizes[ $name ];
			}
		}
		return $keep; // 'thumbnail' stays so the admin media grid has a small preview
	},
	10,
	3
);

/** Keep the full-res export as the original: no "-scaled" copy for gallery photos. */
add_filter(
	'big_image_size_threshold',
	function ( $threshold, $imagesize, $file, $attachment_id = 0 ) {
		return $attachment_id && attachment_gallery_id( (int) $attachment_id ) ? false : $threshold;
	},
	10,
	4
);

/**
 * After WordPress has read the file's metadata (EXIF/IPTC), tag and order the photo,
 * then strip GPS from the original as a backstop to Lightroom's "Remove Location Info".
 */
add_filter(
	'wp_generate_attachment_metadata',
	function ( array $metadata, int $attachment_id, string $context = 'create' ): array {
		if ( 'create' !== $context || ! attachment_gallery_id( $attachment_id ) ) {
			return $metadata;
		}
		$file     = get_attached_file( $attachment_id );
		$keywords = read_keywords( (string) $file, (array) ( $metadata['image_meta']['keywords'] ?? [] ) );
		apply_keywords( $attachment_id, $keywords );
		set_order( $attachment_id, $file, (int) ( $metadata['image_meta']['created_timestamp'] ?? 0 ) );
		if ( $file && strip_gps( $file ) ) {
			update_post_meta( $attachment_id, '_prexies_gps_stripped', 1 );
		}
		return $metadata;
	},
	20,
	3
);

/**
 * The photo's IPTC keywords, read straight from the file.
 * WordPress drops *every* keyword when the first one is "0" (it tests the first with empty()),
 * and Lightroom sorts keywords so a jersey 0 comes first. Falls back to what WordPress found.
 */
function read_keywords( string $file, array $fallback = [] ): array {
	if ( $file && is_readable( $file ) && function_exists( 'iptcparse' ) ) {
		$info = [];
		@getimagesize( $file, $info ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! empty( $info['APP13'] ) ) {
			$iptc = iptcparse( $info['APP13'] );
			if ( isset( $iptc['2#025'] ) && is_array( $iptc['2#025'] ) ) {
				return array_values( array_map( fn( $k ) => seems_utf8( $k ) ? $k : mb_convert_encoding( $k, 'UTF-8', 'ISO-8859-1' ), $iptc['2#025'] ) );
			}
		}
	}
	return $fallback;
}

/**
 * One jersey number as stored: "#07" → "7", "13" → "13". "0" and "00" stay as typed,
 * since they are different numbers on a roster. Returns '' for anything else.
 */
function jersey_key( $j ): string {
	$j = ltrim( trim( (string) $j ), '#' );
	if ( ! preg_match( '/^\d{1,2}$/', $j ) ) {
		return '';
	}
	return preg_match( '/^0+$/', $j ) ? $j : ltrim( $j, '0' );
}

/**
 * Map Lightroom keywords to taxonomies.
 *   "13", "#13", "Jersey 13" → jersey 13   (Lightroom exports the leaf of "Prexies Jersey › 13")
 *   a name from Media → Photo Types (e.g. "Action", "Sideline") → photo_type
 * Everything else is ignored.
 */
function apply_keywords( int $attachment_id, array $keywords ): array {
	$jerseys = [];
	$types   = [];
	$types_l = photo_types();
	$known   = $types_l ? array_change_key_case( array_combine( $types_l, $types_l ), CASE_LOWER ) : [];
	foreach ( $keywords as $kw ) {
		$kw = trim( wp_strip_all_tags( (string) $kw ) );
		// Lightroom may export hierarchy as "Prexies Jersey|13".
		if ( str_contains( $kw, '|' ) ) {
			$parts = explode( '|', $kw );
			$kw    = trim( end( $parts ) );
		}
		if ( preg_match( '/^(?:jersey\s*)?#?(\d{1,2})$/i', $kw, $m ) ) {
			$jerseys[] = jersey_key( $m[1] );
		} elseif ( isset( $known[ strtolower( $kw ) ] ) ) {
			$types[] = $known[ strtolower( $kw ) ];
		}
	}
	$jerseys = array_values( array_unique( $jerseys ) );
	$types   = array_values( array_unique( $types ) );
	if ( $jerseys ) {
		wp_set_object_terms( $attachment_id, $jerseys, 'jersey', true );
	}
	if ( $types ) {
		wp_set_object_terms( $attachment_id, $types, 'photo_type', true );
	}
	return [ 'jerseys' => $jerseys, 'types' => $types ];
}

/**
 * Order by the export sequence ("012, Senior Night_LP_0424.jpg" → 12): that's the order
 * the photographer arranged in Lightroom. Falls back to capture time.
 */
function set_order( int $attachment_id, string $file, int $taken ): void {
	$name  = wp_basename( $file );
	$order = preg_match( '/^(\d{1,5})\b/', $name, $m ) ? (int) $m[1] : ( $taken ? (int) ( $taken % 100000000 ) : 0 );
	wp_update_post( [ 'ID' => $attachment_id, 'menu_order' => $order ] );
	if ( $taken ) {
		update_post_meta( $attachment_id, '_px_taken', $taken );
	}
}

/**
 * Remove the EXIF (APP1) segment from a JPEG if it carries GPS data. Lossless: pixel data is untouched.
 * Returns true when something was removed.
 */
function strip_gps( string $file ): bool {
	if ( ! is_readable( $file ) || ! preg_match( '/\.jpe?g$/i', $file ) ) {
		return false;
	}
	if ( function_exists( 'exif_read_data' ) ) {
		$gps = @exif_read_data( $file, 'GPS', false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( empty( $gps ) || empty( array_filter( array_keys( $gps ), fn( $k ) => str_starts_with( (string) $k, 'GPS' ) ) ) ) {
			return false;
		}
	}
	$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( false === $data || "\xFF\xD8" !== substr( $data, 0, 2 ) ) {
		return false;
	}
	$out     = "\xFF\xD8";
	$pos     = 2;
	$len     = strlen( $data );
	$removed = false;
	while ( $pos + 4 <= $len && "\xFF" === $data[ $pos ] ) {
		$marker = ord( $data[ $pos + 1 ] );
		if ( 0xDA === $marker ) { // start of scan: copy the rest verbatim
			break;
		}
		$seg_len = unpack( 'n', substr( $data, $pos + 2, 2 ) )[1];
		$segment = substr( $data, $pos, 2 + $seg_len );
		if ( 0xE1 === $marker && str_starts_with( substr( $segment, 4, 6 ), "Exif\0\0" ) ) {
			$removed = true; // drop EXIF (incl. GPS); IPTC (APP13) and XMP stay
		} else {
			$out .= $segment;
		}
		$pos += 2 + $seg_len;
	}
	if ( ! $removed ) {
		return false;
	}
	$out .= substr( $data, $pos );
	return false !== file_put_contents( $file, $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/** Photo taxonomies' term lists, for one attachment. */
function photo_terms( int $attachment_id ): array {
	$jerseys = wp_get_object_terms( $attachment_id, 'jersey', [ 'fields' => 'names' ] );
	$types   = wp_get_object_terms( $attachment_id, 'photo_type', [ 'fields' => 'names' ] );
	$jerseys = is_wp_error( $jerseys ) ? [] : $jerseys;
	usort( $jerseys, fn( $a, $b ) => [ (int) $a, strlen( $a ) ] <=> [ (int) $b, strlen( $b ) ] );
	return [
		'jerseys' => array_values( $jerseys ),
		'types'   => is_wp_error( $types ) ? [] : array_values( $types ),
	];
}
