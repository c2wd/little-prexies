<?php
/**
 * Image engine: watermarking, the two display sizes, downloads and server-side crops.
 *
 * The photographer uploads clean exports. Every image that leaves the site is made here from the clean
 * original and gets the watermark stamped on last, after any resize or crop, so it can't be cropped out:
 *   - the grid (720) and viewer (1800) sizes, made when a photo is uploaded (and remade when the
 *     watermark changes: Galleries → Watermark, or `wp prexies watermark`);
 *   - every download size (S/M/L/XL/full/original), made on first request and cached;
 *   - crops (social sizes or custom), made per request from the full-size original.
 * The clean original itself is never linked: in the bucket it lives under an unguessable
 * "originals/<token>/" key; on the server, uploads/galleries/.htaccess blocks it (Apache).
 *
 * Uses Imagick when available, otherwise GD.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const WM_OPTION    = 'prexies_watermark';
const WM_POSITIONS = [
	'br' => 'Bottom right',
	'bl' => 'Bottom left',
	'tr' => 'Top right',
	'tl' => 'Top left',
	'c'  => 'Center',
];
const DISPLAY_SIZES = [ SIZE_VIEW => [ 1800, 85 ], SIZE_GRID => [ 720, 80 ] ]; // long edge, JPEG quality
const CROP_MAX      = 4800; // longest edge of a crop
const CROPS_PER_MIN = 30;   // per visitor, to keep the server responsive

/* ------------------------------------------------------------------ */
/* Watermark settings                                                  */
/* ------------------------------------------------------------------ */

function wm_settings(): array {
	$s = (array) get_option( WM_OPTION, [] );
	return [
		'image'    => (int) ( $s['image'] ?? 0 ),
		'position' => isset( WM_POSITIONS[ $s['position'] ?? '' ] ) ? $s['position'] : 'br',
		'size'     => max( 5, min( 60, (int) ( $s['size'] ?? 22 ) ) ),    // mark width, % of the image's short edge
		'opacity'  => max( 10, min( 100, (int) ( $s['opacity'] ?? 70 ) ) ),
		'margin'   => max( 0, min( 15, (int) ( $s['margin'] ?? 3 ) ) ),    // % of the short edge
		'version'  => (int) ( $s['version'] ?? 0 ),                        // bumps on every change
	];
}

/** The watermark PNG on disk, or '' when none is set. */
function wm_file(): string {
	$id = wm_settings()['image'];
	if ( ! $id ) {
		return '';
	}
	$file = (string) get_attached_file( $id );
	return $file && is_readable( $file ) ? $file : '';
}

function wm_active(): bool {
	return '' !== wm_file();
}

function wm_version(): int {
	return wm_settings()['version'];
}

/** Where the mark goes on a $iw × $ih image, for a $mw × $mh mark: [x, y, w, h]. */
function wm_box( int $iw, int $ih, int $mw, int $mh ): array {
	$s     = wm_settings();
	$short = min( $iw, $ih );
	$w     = max( 8, (int) round( $short * $s['size'] / 100 ) );
	$h     = max( 1, (int) round( $w * $mh / max( 1, $mw ) ) );
	if ( $h > $ih * 0.4 ) { // a tall logo: cap the height instead
		$h = (int) round( $ih * 0.4 );
		$w = max( 1, (int) round( $h * $mw / max( 1, $mh ) ) );
	}
	$m = (int) round( $short * $s['margin'] / 100 );
	switch ( $s['position'] ) {
		case 'bl':
			return [ $m, $ih - $h - $m, $w, $h ];
		case 'tr':
			return [ $iw - $w - $m, $m, $w, $h ];
		case 'tl':
			return [ $m, $m, $w, $h ];
		case 'c':
			return [ (int) round( ( $iw - $w ) / 2 ), (int) round( ( $ih - $h ) / 2 ), $w, $h ];
		default:
			return [ $iw - $w - $m, $ih - $h - $m, $w, $h ];
	}
}

/* ------------------------------------------------------------------ */
/* Rendering                                                           */
/* ------------------------------------------------------------------ */

function image_lib(): string {
	$forced = defined( 'PREXIES_IMAGE_LIB' ) ? (string) PREXIES_IMAGE_LIB : '';
	if ( 'gd' === $forced ) {
		return 'gd';
	}
	if ( class_exists( '\Imagick' ) && \Imagick::queryFormats( 'JPEG' ) ) {
		return 'imagick';
	}
	return function_exists( 'imagecreatefromjpeg' ) ? 'gd' : '';
}

/** Output size for an image of $w × $h: an exact size, or fit within a long edge (never enlarged). */
function target_dims( int $w, int $h, array $o ): array {
	if ( ! empty( $o['size'] ) ) {
		return [ max( 1, (int) $o['size'][0] ), max( 1, (int) $o['size'][1] ) ];
	}
	$fit = (int) ( $o['fit'] ?? 0 );
	if ( $fit && max( $w, $h ) > $fit ) {
		$k = $fit / max( $w, $h );
		return [ max( 1, (int) round( $w * $k ) ), max( 1, (int) round( $h * $k ) ) ];
	}
	return [ $w, $h ];
}

/**
 * Make one or more JPEGs from $src, all from a single read of the file.
 *
 * @param string     $src     Source image.
 * @param array      $outputs Each: dst, fit (long edge) or size [w, h], quality, stamp (bool).
 *                            Listed largest first (each one is made from the previous, smaller step).
 * @param array|null $crop    [x, y, w, h] as fractions (0–1) of the upright image.
 * @return array|\WP_Error   [ [ width, height, filesize ], … ] in the same order.
 */
function render_images( string $src, array $outputs, ?array $crop = null ) {
	if ( ! is_readable( $src ) ) {
		return new \WP_Error( 'image_missing', 'Source image is missing.' );
	}
	wp_raise_memory_limit( 'image' );
	$lib = image_lib();
	try {
		if ( 'imagick' === $lib ) {
			return render_imagick( $src, $outputs, $crop );
		}
		if ( 'gd' === $lib ) {
			return render_gd( $src, $outputs, $crop );
		}
	} catch ( \Throwable $e ) {
		return new \WP_Error( 'image_render', 'Image processing failed: ' . $e->getMessage() );
	}
	return new \WP_Error( 'image_lib', 'This server has neither Imagick nor GD.' );
}

function crop_px( int $w, int $h, array $crop ): array {
	[ $fx, $fy, $fw, $fh ] = array_map( 'floatval', $crop );
	$cx = max( 0, min( $w - 1, (int) round( $fx * $w ) ) );
	$cy = max( 0, min( $h - 1, (int) round( $fy * $h ) ) );
	$cw = max( 1, min( $w - $cx, (int) round( $fw * $w ) ) );
	$ch = max( 1, min( $h - $cy, (int) round( $fh * $h ) ) );
	return [ $cx, $cy, $cw, $ch ];
}

function render_imagick( string $src, array $outputs, ?array $crop ): array {
	$img = new \Imagick();
	// Decoding hint: a big JPEG can be decoded at a fraction of its size when only small outputs are needed.
	if ( ! $crop && ! array_filter( $outputs, fn( $o ) => ! empty( $o['size'] ) || empty( $o['fit'] ) ) ) {
		$max = 2 * max( array_map( fn( $o ) => (int) $o['fit'], $outputs ) );
		$img->setOption( 'jpeg:size', $max . 'x' . $max );
	}
	$img->readImage( $src );
	switch ( $img->getImageOrientation() ) {
		case \Imagick::ORIENTATION_BOTTOMRIGHT:
			$img->rotateImage( '#000', 180 );
			break;
		case \Imagick::ORIENTATION_RIGHTTOP:
			$img->rotateImage( '#000', 90 );
			break;
		case \Imagick::ORIENTATION_LEFTBOTTOM:
			$img->rotateImage( '#000', -90 );
			break;
	}
	$img->setImageOrientation( \Imagick::ORIENTATION_TOPLEFT );
	// Drop camera metadata (GPS is already gone) but keep the colour profile.
	$profiles = $img->getImageProfiles( 'icc', true );
	$img->stripImage();
	if ( ! empty( $profiles['icc'] ) ) {
		$img->profileImage( 'icc', $profiles['icc'] );
	}
	if ( $crop ) {
		[ $cx, $cy, $cw, $ch ] = crop_px( $img->getImageWidth(), $img->getImageHeight(), $crop );
		$img->cropImage( $cw, $ch, $cx, $cy );
		$img->setImagePage( 0, 0, 0, 0 );
	}

	$mark = null;
	$out  = [];
	$last = count( $outputs ) - 1;
	foreach ( array_values( $outputs ) as $i => $o ) {
		[ $tw, $th ] = target_dims( $img->getImageWidth(), $img->getImageHeight(), $o );
		if ( $tw !== $img->getImageWidth() || $th !== $img->getImageHeight() ) {
			$img->resizeImage( $tw, $th, \Imagick::FILTER_LANCZOS, 1 );
			$img->unsharpMaskImage( 0.25, 0.25, 8, 0.065 ); // same light sharpening WordPress uses
		}
		$frame = $i === $last ? $img : clone $img; // the last output can use the image itself
		if ( ! empty( $o['stamp'] ) && wm_active() ) {
			$mark = $mark ?? new \Imagick( wm_file() );
			[ $x, $y, $w, $h ] = wm_box( $tw, $th, $mark->getImageWidth(), $mark->getImageHeight() );
			$m = clone $mark;
			$m->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
			$m->resizeImage( $w, $h, \Imagick::FILTER_LANCZOS, 1 );
			$opacity = wm_settings()['opacity'];
			if ( $opacity < 100 ) {
				$m->evaluateImage( \Imagick::EVALUATE_MULTIPLY, $opacity / 100, \Imagick::CHANNEL_ALPHA );
			}
			$frame->compositeImage( $m, \Imagick::COMPOSITE_OVER, $x, $y );
			$m->clear();
		}
		$frame->setImageFormat( 'jpeg' );
		$frame->setImageCompressionQuality( (int) ( $o['quality'] ?? 85 ) );
		$frame->setInterlaceScheme( \Imagick::INTERLACE_PLANE ); // progressive
		wp_mkdir_p( dirname( $o['dst'] ) );
		$frame->writeImage( 'jpeg:' . $o['dst'] );
		if ( $frame !== $img ) {
			$frame->clear();
		}
		clearstatcache( true, $o['dst'] );
		$out[] = [ 'width' => $tw, 'height' => $th, 'filesize' => (int) filesize( $o['dst'] ) ];
	}
	$img->clear();
	if ( $mark ) {
		$mark->clear();
	}
	return $out;
}

function render_gd( string $src, array $outputs, ?array $crop ): array {
	$type = wp_getimagesize( $src )[2] ?? 0;
	$img  = match ( $type ) {
		IMAGETYPE_JPEG => imagecreatefromjpeg( $src ),
		IMAGETYPE_PNG  => imagecreatefrompng( $src ),
		IMAGETYPE_WEBP => function_exists( 'imagecreatefromwebp' ) ? imagecreatefromwebp( $src ) : false,
		default        => false,
	};
	if ( ! $img ) {
		throw new \RuntimeException( 'GD cannot read this file.' );
	}
	if ( IMAGETYPE_JPEG === $type && function_exists( 'exif_read_data' ) ) {
		$exif   = @exif_read_data( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$rotate = [ 3 => 180, 6 => -90, 8 => 90 ][ (int) ( $exif['Orientation'] ?? 1 ) ] ?? 0;
		if ( $rotate ) {
			$upright = imagerotate( $img, $rotate, 0 );
			imagedestroy( $img );
			$img = $upright;
		}
	}
	$sx = 0;
	$sy = 0;
	$sw = imagesx( $img );
	$sh = imagesy( $img );
	if ( $crop ) {
		[ $sx, $sy, $sw, $sh ] = crop_px( $sw, $sh, $crop );
	}

	// Memory: GD holds 4 bytes a pixel (a 24 MP photo ≈ 100 MB), so avoid extra full-size copies.
	$out  = [];
	$last = count( $outputs ) - 1;
	foreach ( array_values( $outputs ) as $i => $o ) {
		[ $tw, $th ] = target_dims( $sw, $sh, $o );
		if ( $sx || $sy || $tw !== $sw || $th !== $sh ) {
			$next = imagecreatetruecolor( $tw, $th );
			imagecopyresampled( $next, $img, 0, 0, $sx, $sy, $tw, $th, $sw, $sh );
			imagedestroy( $img );
			$img = $next;
			$sx  = 0;
			$sy  = 0;
			$sw  = $tw;
			$sh  = $th;
		}
		$frame = $img;
		if ( $i !== $last ) {
			$frame = imagecreatetruecolor( $tw, $th );
			imagecopy( $frame, $img, 0, 0, 0, 0, $tw, $th );
		}
		if ( ! empty( $o['stamp'] ) && wm_active() ) {
			gd_stamp( $frame, $tw, $th );
		}
		imageinterlace( $frame, true );
		wp_mkdir_p( dirname( $o['dst'] ) );
		imagejpeg( $frame, $o['dst'], (int) ( $o['quality'] ?? 85 ) );
		if ( $frame !== $img ) {
			imagedestroy( $frame );
		}
		clearstatcache( true, $o['dst'] );
		$out[] = [ 'width' => $tw, 'height' => $th, 'filesize' => (int) filesize( $o['dst'] ) ];
	}
	imagedestroy( $img );
	return $out;
}

function gd_stamp( \GdImage $frame, int $iw, int $ih ): void {
	$mark = imagecreatefrompng( wm_file() );
	if ( ! $mark ) {
		return;
	}
	[ $x, $y, $w, $h ] = wm_box( $iw, $ih, imagesx( $mark ), imagesy( $mark ) );
	$m                 = imagecreatetruecolor( $w, $h );
	imagealphablending( $m, false );
	imagesavealpha( $m, true );
	imagefill( $m, 0, 0, imagecolorallocatealpha( $m, 0, 0, 0, 127 ) );
	imagecopyresampled( $m, $mark, 0, 0, 0, 0, $w, $h, imagesx( $mark ), imagesy( $mark ) );
	imagedestroy( $mark );
	$k = wm_settings()['opacity'] / 100;
	if ( $k < 1 ) {
		for ( $py = 0; $py < $h; $py++ ) {
			for ( $px = 0; $px < $w; $px++ ) {
				$c = imagecolorat( $m, $px, $py );
				$a = 127 - (int) round( ( 127 - ( ( $c >> 24 ) & 0x7F ) ) * $k );
				imagesetpixel( $m, $px, $py, ( $c & 0xFFFFFF ) | ( $a << 24 ) );
			}
		}
	}
	imagealphablending( $frame, true );
	imagecopy( $frame, $m, $x, $y, 0, 0, $w, $h );
	imagedestroy( $m );
}

/* ------------------------------------------------------------------ */
/* The clean original                                                  */
/* ------------------------------------------------------------------ */

/** Scratch folder outside the web root for originals fetched from the bucket (kept an hour). */
function work_dir(): string {
	$dir = trailingslashit( get_temp_dir() ) . 'prexies-work/';
	wp_mkdir_p( $dir );
	foreach ( glob( $dir . '*' ) ?: [] as $f ) {
		if ( filemtime( $f ) < time() - HOUR_IN_SECONDS ) {
			wp_delete_file( $f );
		}
	}
	return $dir;
}

/** Bucket key of an attachment's original: private "originals/<token>/…" once moved there. */
function original_key( int $id ): string {
	$key = (string) get_post_meta( $id, '_px_orig_key', true );
	if ( $key ) {
		return $key;
	}
	$token = hidden_token( $id );
	return ( $token ? "hidden/$token/" : '' ) . (string) get_post_meta( $id, '_wp_attached_file', true );
}

/** Path to a readable copy of the clean original: the server copy, or fetched from the bucket. */
function original_path( int $id ) {
	$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
	if ( ! $rel ) {
		return new \WP_Error( 'not_found', 'Photo has no file.' );
	}
	[ $basedir ] = uploads_base();
	$token       = hidden_token( $id );
	foreach ( array_filter( [ $token ? "prexies-hidden/$token/" : null, '' ], 'is_string' ) as $prefix ) {
		if ( is_readable( $basedir . $prefix . $rel ) ) {
			return $basedir . $prefix . $rel;
		}
	}
	if ( ! is_offloaded( $id ) || ! storage_enabled() ) {
		return new \WP_Error( 'not_found', 'Original file is missing.' );
	}
	$key  = original_key( $id );
	$path = work_dir() . $id . '-' . md5( $key ) . '.jpg';
	if ( is_readable( $path ) ) {
		touch( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $path;
	}
	$got = ( new S3() )->get_to_file( $key, $path . '.part' );
	if ( is_wp_error( $got ) ) {
		wp_delete_file( $path . '.part' );
		return $got;
	}
	rename( $path . '.part', $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $path;
}

/* ------------------------------------------------------------------ */
/* Display sizes (grid + viewer)                                       */
/* ------------------------------------------------------------------ */

/** Gallery photos: WordPress makes only the small admin thumbnail; we make the two display sizes. */
add_filter(
	'wp_generate_attachment_metadata',
	function ( array $metadata, int $id, string $context = 'create' ): array {
		if ( 'create' !== $context || ! attachment_gallery_id( $id ) ) {
			return $metadata;
		}
		protect_originals_dir();
		$res = build_display_sizes( $id, (string) get_attached_file( $id ), $metadata, dirname( (string) get_attached_file( $id ) ) );
		if ( is_wp_error( $res ) ) {
			update_post_meta( $id, '_px_wm_error', $res->get_error_message() );
		}
		return $metadata;
	},
	25, // after tagging/GPS (20), before the bucket upload (30)
	3
);

/**
 * Make the grid and viewer sizes from $src into $dir, stamped, and record them in $metadata.
 * File names carry the watermark version, so a changed watermark gets new URLs (no stale CDN copies).
 */
function build_display_sizes( int $id, string $src, array &$metadata, string $dir ) {
	$v    = wm_version();
	$base = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_FILENAME );
	[ $w, $h ] = [ (int) ( $metadata['width'] ?? 0 ), (int) ( $metadata['height'] ?? 0 ) ];
	if ( ! $w || ! $h ) {
		[ $w, $h ] = wp_getimagesize( $src ) ?: [ 0, 0 ];
	}
	$outputs = [];
	$names   = [];
	foreach ( DISPLAY_SIZES as $size => [ $long, $quality ] ) {
		[ $tw, $th ]    = target_dims( (int) $w, (int) $h, [ 'fit' => $long ] );
		$names[ $size ] = "$base-{$tw}x{$th}-w$v.jpg";
		$outputs[]      = [ 'dst' => trailingslashit( $dir ) . $names[ $size ], 'fit' => $long, 'quality' => $quality, 'stamp' => true ];
	}
	$made = render_images( $src, $outputs );
	if ( is_wp_error( $made ) ) {
		return $made;
	}
	$i = 0;
	foreach ( DISPLAY_SIZES as $size => $_ ) {
		$metadata['sizes'][ $size ] = [
			'file'      => $names[ $size ],
			'width'     => $made[ $i ]['width'],
			'height'    => $made[ $i ]['height'],
			'mime-type' => 'image/jpeg',
			'filesize'  => $made[ $i ]['filesize'],
		];
		++$i;
	}
	update_post_meta( $id, '_px_wm', $v );
	delete_post_meta( $id, '_px_wm_error' );
	return true;
}

/**
 * Bring a photo up to date with the current watermark: move its original to the private location
 * (bucket), remake the display sizes, replace them in the bucket, and drop cached downloads.
 */
function apply_watermark( int $id ) {
	if ( is_offloaded( $id ) && storage_enabled() ) {
		$moved = privatize_original( $id );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
	}
	$src = original_path( $id );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	$meta = wp_get_attachment_metadata( $id );
	if ( ! is_array( $meta ) ) {
		return new \WP_Error( 'no_meta', 'Photo has no image data.' );
	}
	$rel         = (string) get_post_meta( $id, '_wp_attached_file', true );
	$rel_dir     = dirname( $rel );
	$rel_dir     = '.' === $rel_dir ? '' : $rel_dir . '/';
	$token       = hidden_token( $id );
	[ $basedir ] = uploads_base();
	$local_dir   = $basedir . ( $token ? "prexies-hidden/$token/" : '' ) . $rel_dir;
	$old         = [];
	foreach ( array_keys( DISPLAY_SIZES ) as $size ) {
		if ( ! empty( $meta['sizes'][ $size ]['file'] ) ) {
			$old[] = $meta['sizes'][ $size ]['file'];
		}
	}

	$res = build_display_sizes( $id, $src, $meta, $local_dir );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$new = array_map( fn( $s ) => $meta['sizes'][ $s ]['file'], array_keys( DISPLAY_SIZES ) );

	if ( is_offloaded( $id ) && storage_enabled() ) {
		$s3     = new S3();
		$prefix = ( $token ? "hidden/$token/" : '' ) . $rel_dir;
		foreach ( $new as $file ) {
			$put = $s3->put_file( $prefix . $file, $local_dir . $file, [ 'Cache-Control' => 'public, max-age=31536000, immutable' ] );
			if ( is_wp_error( $put ) ) {
				return $put;
			}
			if ( storage_config()['remove_local'] ) {
				wp_delete_file( $local_dir . $file );
			}
		}
		foreach ( array_diff( $old, $new ) as $file ) {
			$s3->delete( $prefix . $file );
		}
	}
	foreach ( array_diff( $old, $new ) as $file ) {
		wp_delete_file( $local_dir . $file );
	}
	wp_update_attachment_metadata( $id, $meta );
	purge_sized_copies( $id );
	return true;
}

/** Move an offloaded original from its public key to "originals/<token>/…". */
function privatize_original( int $id ) {
	if ( get_post_meta( $id, '_px_orig_key', true ) ) {
		return true;
	}
	$from = original_key( $id );
	$to   = 'originals/' . wp_generate_password( 24, false ) . '/' . (string) get_post_meta( $id, '_wp_attached_file', true );
	$s3   = new S3();
	$res  = $s3->copy( $from, $to );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	update_post_meta( $id, '_px_orig_key', $to );
	$s3->delete( $from );
	return true;
}

/** Gallery photos not yet made with the current watermark settings. */
function pending_watermark_ids( int $limit = -1 ): array {
	global $wpdb;
	$sql = "SELECT a.ID FROM {$wpdb->posts} a
		JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s
		LEFT JOIN {$wpdb->postmeta} w ON w.post_id = a.ID AND w.meta_key = '_px_wm'
		WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE 'image/%%'
		AND ( w.meta_id IS NULL OR w.meta_value <> %s )
		ORDER BY a.ID" . ( $limit > 0 ? ' LIMIT ' . (int) $limit : '' );
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, CPT, (string) wm_version() ) ) ); // phpcs:ignore WordPress.DB
}

/* ------------------------------------------------------------------ */
/* Downloads                                                           */
/* ------------------------------------------------------------------ */

/** Render options for a download size. 'original' is the full-size file at high quality. */
function download_options( string $size ): array {
	$fit = DOWNLOAD_SIZES[ $size ] ?? 0;
	return [
		'fit'     => $fit,
		'quality' => 'original' === $size ? 92 : ( $fit && $fit <= 1200 ? 82 : 85 ),
		'stamp'   => true,
	];
}

function download_name( int $id, string $size ): string {
	$name = source_name( $id );
	return isset( DOWNLOAD_SIZES[ $size ] ) ? (string) preg_replace( '/\.(jpe?g)$/i', "_{$size}.$1", $name ) : $name;
}

/** Make a download into $dst. */
function make_download( int $id, string $size, string $dst ) {
	$src = original_path( $id );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	$made = render_images( $src, [ [ 'dst' => $dst ] + download_options( $size ) ] );
	return is_wp_error( $made ) ? $made : true;
}

/* ------------------------------------------------------------------ */
/* Crops                                                               */
/* ------------------------------------------------------------------ */

add_action(
	'rest_api_init',
	function (): void {
		$fraction = [ 'type' => 'number', 'required' => true, 'minimum' => 0, 'maximum' => 1 ];
		register_rest_route(
			'prexies/v1',
			'/crop/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => [
					'x'     => $fraction,
					'y'     => $fraction,
					'w'     => $fraction,
					'h'     => $fraction,
					'ow'    => [ 'type' => 'integer', 'minimum' => 16, 'maximum' => CROP_MAX ],
					'oh'    => [ 'type' => 'integer', 'minimum' => 16, 'maximum' => CROP_MAX ],
					'label' => [ 'type' => 'string', 'default' => 'Custom', 'pattern' => '^[A-Za-z/ -]{1,32}$' ],
				],
				'callback'            => __NAMESPACE__ . '\\serve_crop',
			]
		);
	}
);

/** Crop the clean original, stamp the watermark on the result, and send it as a download. */
function serve_crop( \WP_REST_Request $r ) {
	$id      = (int) $r['id'];
	$gallery = attachment_gallery_id( $id );
	if ( ! $gallery || 'publish' !== get_post_status( $gallery ) || get_post_meta( $id, '_prexies_hidden', true ) ) {
		return new \WP_Error( 'not_found', 'Photo not available.', [ 'status' => 404 ] );
	}
	$crop = [ (float) $r['x'], (float) $r['y'], (float) $r['w'], (float) $r['h'] ];
	if ( $crop[2] < 0.01 || $crop[3] < 0.01 || $crop[0] + $crop[2] > 1.001 || $crop[1] + $crop[3] > 1.001 ) {
		return new \WP_Error( 'invalid_crop', 'That crop is outside the photo.', [ 'status' => 400 ] );
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		// A light per-visitor limit (hashed address, kept one minute) so crops can't swamp the server.
		$key = 'prexies_crop_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt( 'nonce' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= CROPS_PER_MIN ) {
			return new \WP_Error( 'busy', 'Too many crops at once. Try again in a minute.', [ 'status' => 429 ] );
		}
		set_transient( $key, $n + 1, MINUTE_IN_SECONDS );
	}

	$src = original_path( $id );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	$size = $r['ow'] && $r['oh'] ? [ (int) $r['ow'], (int) $r['oh'] ] : null;
	$dst  = work_dir() . 'crop-' . wp_generate_password( 16, false ) . '.jpg';
	$made = render_images( $src, [ [ 'dst' => $dst, 'size' => $size, 'fit' => CROP_MAX, 'quality' => 90, 'stamp' => true ] ], $crop );
	if ( is_wp_error( $made ) ) {
		wp_delete_file( $dst );
		return $made;
	}
	$label = (string) $r['label'];
	record_download( $id, 'crop:' . $label );
	$suffix = trim( (string) preg_replace( '/[^A-Za-z]+/', '-', $label ), '-' );
	$name   = (string) preg_replace( '/\.(jpe?g)$/i', '', source_name( $id ) ) . "_$suffix.jpg";
	stream_file( $dst, $name, true );
}

/* ------------------------------------------------------------------ */
/* Server copies of originals: not reachable by URL (Apache)           */
/* ------------------------------------------------------------------ */

/**
 * uploads/galleries/.htaccess refuses any image that isn't a generated size (name-WxH[-wN].jpg).
 * Nginx ignores .htaccess: there, add the equivalent rule (see docs) or keep originals only in the bucket.
 */
function protect_originals_dir(): void {
	[ $basedir ] = uploads_base();
	$file        = $basedir . 'galleries/.htaccess';
	$rules       = "# Prexies Galleries: originals are never served directly (downloads and crops go through the site).\n"
		. "<IfModule mod_rewrite.c>\nRewriteEngine On\n"
		. "RewriteCond %{REQUEST_FILENAME} !-[0-9]+x[0-9]+(-w[0-9]+)?\\.(jpe?g|png|webp)$ [NC]\n"
		. "RewriteRule \\.(jpe?g|png|webp)$ - [F,NC]\n</IfModule>\n";
	if ( ! is_readable( $file ) || file_get_contents( $file ) !== $rules ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
add_action( 'admin_init', __NAMESPACE__ . '\\protect_originals_dir' );
