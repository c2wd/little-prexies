<?php
/**
 * REST API: /wp-json/prexies/v1/...
 *   galleries                     list (filters: sport, level, season, q)
 *   galleries/{slug}/photos       photos in one gallery (filters: jersey, type)
 *   sports                        sports with counts and tile images
 *   photos?jersey=13,7&galleries= photos by jersey number across galleries (site search)
 *   download/{id}?size=S|M|L|XL|full|original   the file itself, watermarked (made on first request, then cached)
 *   crop/{id}?x&y&w&h[&ow&oh&label]             a crop of the original, watermarked (images.php)
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const DOWNLOAD_SIZES = [ 'S' => 600, 'M' => 1200, 'L' => 2400, 'XL' => 4800 ];

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );

function register_routes(): void {
	$ns = 'prexies/v1';

	register_rest_route(
		$ns,
		'/galleries',
		[
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [
				'sport'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_title' ],
				'level'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'season' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'q'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
			'callback'            => function ( \WP_REST_Request $r ) {
				$out = galleries_data();
				$q   = strtolower( (string) $r['q'] );
				$out = array_values(
					array_filter(
						$out,
						fn( $g ) => ( ! $r['sport'] || $g['sportSlug'] === $r['sport'] )
							&& ( ! $r['level'] || in_array( $r['level'], $g['levels'], true ) )
							&& ( ! $r['season'] || $g['season'] === $r['season'] )
							&& ( ! $q || str_contains( strtolower( "{$g['title']} {$g['sport']} {$g['level']} {$g['venue']} {$g['opponent']}" ), $q ) )
					)
				);
				return rest_ensure_response( $out );
			},
		]
	);

	register_rest_route(
		$ns,
		'/galleries/(?P<slug>[a-z0-9-]+)/photos',
		[
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [
				'jersey' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'type'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
			'callback'            => function ( \WP_REST_Request $r ) {
				$post = get_page_by_path( $r['slug'], OBJECT, CPT );
				if ( ! $post || 'publish' !== $post->post_status ) {
					return new \WP_Error( 'not_found', 'No such gallery.', [ 'status' => 404 ] );
				}
				$photos = photos_data( $post->ID );
				if ( null !== $r['jersey'] && '' !== trim( (string) $r['jersey'] ) ) {
					$j      = jersey_key( $r['jersey'] );
					$photos = array_values( array_filter( $photos, fn( $p ) => in_array( $j, $p['jerseys'], true ) ) );
				}
				if ( $r['type'] ) {
					$photos = array_values( array_filter( $photos, fn( $p ) => in_array( $r['type'], $p['types'], true ) ) );
				}
				return rest_ensure_response( $photos );
			},
		]
	);

	register_rest_route(
		$ns,
		'/sports',
		[
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => fn() => rest_ensure_response( sports_data() ),
		]
	);

	register_rest_route(
		$ns,
		'/photos',
		[
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [
				'jersey'    => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
				'galleries' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
			'callback'            => function ( \WP_REST_Request $r ) {
				$jerseys = array_map( fn( $j ) => ltrim( trim( $j ), '#' ), explode( ',', (string) $r['jersey'] ) );
				$slugs   = null;
				if ( null !== $r['galleries'] && '' !== $r['galleries'] ) {
					$slugs = array_map( 'sanitize_title', explode( ',', (string) $r['galleries'] ) );
				}
				return rest_ensure_response( jersey_photos( $jerseys, $slugs ) );
			},
		]
	);

	register_rest_route(
		$ns,
		'/download/(?P<id>\d+)',
		[
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => [
				'size' => [ 'type' => 'string', 'default' => 'original', 'enum' => [ 'S', 'M', 'L', 'XL', 'full', 'original' ] ],
			],
			'callback'            => __NAMESPACE__ . '\\serve_download',
		]
	);
}

/**
 * Stream a photo at the requested size. Every size, 'original' included, is made from the clean
 * original with the watermark stamped on, once, then served from cache (server or bucket).
 */
function serve_download( \WP_REST_Request $r ) {
	$id      = (int) $r['id'];
	$gallery = attachment_gallery_id( $id );
	if ( ! $gallery || 'publish' !== get_post_status( $gallery ) || get_post_meta( $id, '_prexies_hidden', true ) ) {
		return new \WP_Error( 'not_found', 'Photo not available.', [ 'status' => 404 ] );
	}

	$size = (string) $r['size'];
	record_download( $id, $size );

	// Photos in the bucket: redirect there (sizes are made once and kept in the bucket).
	if ( is_offloaded( $id ) && storage_enabled() ) {
		$url = remote_download_url( $id, $size );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		wp_redirect( $url, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- our own bucket
		exit;
	}

	$file = sized_copy( $id, $size );
	if ( is_wp_error( $file ) ) {
		return $file;
	}
	stream_file( $file, download_name( $id, $size ) );
}

/** uploads/prexies-dl/{id}-{size}-{mtime}-w{version}.jpg, made on first request. */
function sized_copy( int $id, string $size ) {
	$original = original_path( $id );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	$uploads = wp_upload_dir();
	$path    = sprintf( '%s/prexies-dl/%d-%s-%d-w%d.jpg', untrailingslashit( $uploads['basedir'] ), $id, $size, (int) filemtime( $original ), wm_version() );
	if ( is_readable( $path ) ) {
		return $path;
	}
	$made = make_download( $id, $size, $path );
	return is_wp_error( $made ) ? $made : $path;
}

/** Remove cached sizes for a photo (used when it's hidden, deleted or re-watermarked). */
function purge_sized_copies( int $id ): void {
	purge_remote_downloads( $id );
	$uploads = wp_upload_dir();
	foreach ( glob( trailingslashit( $uploads['basedir'] ) . "prexies-dl/{$id}-*.jpg" ) ?: [] as $f ) {
		wp_delete_file( $f );
	}
}
add_action( 'delete_attachment', fn( $id ) => purge_sized_copies( (int) $id ) );

/** Send a file as a download and stop. $temporary files (crops) are deleted after sending. */
function stream_file( string $file, string $download_name, bool $temporary = false ): void {
	$ascii = preg_replace( '/[^\x20-\x7E]|["\\\\]/', '_', $download_name );
	header( 'Content-Type: image/jpeg' );
	header( 'Content-Length: ' . filesize( $file ) );
	header( 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
	header( 'Cache-Control: ' . ( $temporary ? 'private, no-store' : 'public, max-age=31536000' ) );
	header( 'X-Content-Type-Options: nosniff' );
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $temporary ) {
		wp_delete_file( $file );
	}
	exit;
}
