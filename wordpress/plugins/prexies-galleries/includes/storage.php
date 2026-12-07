<?php
/**
 * Photo storage: Cloudflare R2 (any S3-compatible service) + hiding photos' files.
 *
 * Configure in wp-config.php (secrets never go in the database):
 *
 *   define( 'PREXIES_S3_ENDPOINT',   'https://<account-id>.r2.cloudflarestorage.com' );
 *   define( 'PREXIES_S3_BUCKET',     'prexies-photos' );
 *   define( 'PREXIES_S3_KEY',        '<access key id>' );
 *   define( 'PREXIES_S3_SECRET',     '<secret access key>' );
 *   define( 'PREXIES_S3_PUBLIC_URL', 'https://photos.example.com' );  // R2 custom domain on the bucket
 *   define( 'PREXIES_S3_REGION',     'auto' );                         // optional; 'auto' for R2
 *   define( 'PREXIES_S3_REMOVE_LOCAL', true );                         // optional; delete server copies once offloaded
 *
 * When configured, new gallery photos (original + sizes) are copied to the bucket and served from
 * PREXIES_S3_PUBLIC_URL. Downloads redirect to the bucket. Existing photos: Galleries → Storage,
 * or `wp prexies offload`.
 *
 * Hidden photos: their files move to an unguessable "hidden/<token>/" location (in the bucket and on
 * the server), so direct links stop working. Showing the photo moves them back.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------------ */
/* Config                                                              */
/* ------------------------------------------------------------------ */
function storage_config(): array {
	$c = fn( $name, $default = '' ) => defined( $name ) ? constant( $name ) : $default;
	return [
		'endpoint'     => rtrim( (string) $c( 'PREXIES_S3_ENDPOINT' ), '/' ),
		'bucket'       => (string) $c( 'PREXIES_S3_BUCKET' ),
		'key'          => (string) $c( 'PREXIES_S3_KEY' ),
		'secret'       => (string) $c( 'PREXIES_S3_SECRET' ),
		'region'       => (string) $c( 'PREXIES_S3_REGION', 'auto' ),
		'public_url'   => rtrim( (string) $c( 'PREXIES_S3_PUBLIC_URL' ), '/' ),
		'remove_local' => (bool) $c( 'PREXIES_S3_REMOVE_LOCAL', false ),
	];
}

function storage_enabled(): bool {
	$c = storage_config();
	return $c['endpoint'] && $c['bucket'] && $c['key'] && $c['secret'] && $c['public_url'];
}

/* ------------------------------------------------------------------ */
/* Minimal S3 client (AWS Signature V4, path-style). Works with R2 and MinIO. */
/* ------------------------------------------------------------------ */
class S3 {
	private array $c;

	public function __construct( ?array $config = null ) {
		$this->c = $config ?? storage_config();
	}

	private static function encode_key( string $key ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
	}

	/** Signed request. $body is a string; $file streams a file as the body; $sink writes the response to a file. */
	public function request( string $method, string $key, array $headers = [], string $body = '', ?string $file = null, ?string $sink = null ) {
		$c    = $this->c;
		$host = (string) wp_parse_url( $c['endpoint'], PHP_URL_HOST );
		$port = wp_parse_url( $c['endpoint'], PHP_URL_PORT );
		if ( $port ) {
			$host .= ':' . $port;
		}
		$uri  = '/' . $c['bucket'] . ( '' !== $key ? '/' . self::encode_key( $key ) : '' );
		$now  = time();
		$amzd = gmdate( 'Ymd\THis\Z', $now );
		$day  = gmdate( 'Ymd', $now );

		if ( null !== $file ) {
			$body = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$payload_hash = hash( 'sha256', $body );

		$sign = [
			'host'                 => $host,
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $amzd,
		];
		foreach ( $headers as $name => $value ) {
			if ( str_starts_with( strtolower( $name ), 'x-amz-' ) ) {
				$sign[ strtolower( $name ) ] = trim( $value );
			}
		}
		ksort( $sign );
		$canonical_headers = '';
		foreach ( $sign as $k => $v ) {
			$canonical_headers .= $k . ':' . $v . "\n";
		}
		$signed_headers = implode( ';', array_keys( $sign ) );
		$canonical      = implode( "\n", [ $method, $uri, '', $canonical_headers, $signed_headers, $payload_hash ] );
		$scope          = "$day/{$c['region']}/s3/aws4_request";
		$to_sign        = implode( "\n", [ 'AWS4-HMAC-SHA256', $amzd, $scope, hash( 'sha256', $canonical ) ] );
		$k_date         = hash_hmac( 'sha256', $day, 'AWS4' . $c['secret'], true );
		$k_region       = hash_hmac( 'sha256', $c['region'], $k_date, true );
		$k_service      = hash_hmac( 'sha256', 's3', $k_region, true );
		$k_signing      = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature      = hash_hmac( 'sha256', $to_sign, $k_signing );

		$all_headers = array_merge(
			$headers,
			[
				'x-amz-content-sha256' => $payload_hash,
				'x-amz-date'           => $amzd,
				'Authorization'        => "AWS4-HMAC-SHA256 Credential={$c['key']}/$scope, SignedHeaders=$signed_headers, Signature=$signature",
			]
		);
		$args = [ 'method' => $method, 'headers' => $all_headers, 'body' => $body, 'timeout' => 120 ];
		if ( $sink ) {
			$args['stream']   = true;
			$args['filename'] = $sink;
		}
		$res = wp_remote_request( $c['endpoint'] . $uri, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 ) {
			$msg = wp_remote_retrieve_body( $res );
			if ( preg_match( '#<Message>(.*?)</Message>#s', (string) $msg, $m ) ) {
				$msg = $m[1];
			}
			return new \WP_Error( 's3_' . $code, "Storage $method $key failed ($code): " . wp_strip_all_tags( (string) $msg ) );
		}
		return $res;
	}

	public function put_file( string $key, string $file, array $headers = [] ) {
		$headers += [ 'Content-Type' => wp_check_filetype( $file )['type'] ?: 'application/octet-stream' ];
		return $this->request( 'PUT', $key, $headers, '', $file );
	}

	public function get_to_file( string $key, string $dest ) {
		return $this->request( 'GET', $key, [], '', null, $dest );
	}

	public function delete( string $key ) {
		// Never send a key-less DELETE: on S3 that targets the bucket itself.
		if ( '' === trim( $key, '/ ' ) ) {
			return new \WP_Error( 's3_empty_key', 'Refusing to delete without an object key.' );
		}
		return $this->request( 'DELETE', $key );
	}

	public function copy( string $from, string $to ) {
		if ( '' === trim( $from, '/ ' ) || '' === trim( $to, '/ ' ) ) {
			return new \WP_Error( 's3_empty_key', 'Refusing to copy without object keys.' );
		}
		return $this->request( 'PUT', $to, [ 'x-amz-copy-source' => '/' . $this->c['bucket'] . '/' . self::encode_key( $from ) ] );
	}

	/** Round-trip test: put, read back, delete a tiny object. */
	public function test() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$key = 'prexies-test/' . wp_generate_password( 12, false ) . '.txt';
		$tmp = wp_tempnam( 'prexies-test' );
		file_put_contents( $tmp, 'ok' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$put = $this->put_file( $key, $tmp, [ 'Content-Type' => 'text/plain' ] );
		wp_delete_file( $tmp );
		if ( is_wp_error( $put ) ) {
			return $put;
		}
		$public = wp_remote_get( storage_config()['public_url'] . '/' . $key, [ 'timeout' => 20 ] );
		$this->delete( $key );
		if ( is_wp_error( $public ) || 'ok' !== trim( (string) wp_remote_retrieve_body( $public ) ) ) {
			return new \WP_Error( 'public_url', 'Upload worked, but the file is not reachable at PREXIES_S3_PUBLIC_URL. Check the bucket\'s public access / custom domain.' );
		}
		return true;
	}
}

/* ------------------------------------------------------------------ */
/* Attachment files                                                    */
/* ------------------------------------------------------------------ */

/** Relative paths (under uploads) of an attachment's files: original + every size. */
function attachment_rel_files( int $id ): array {
	$meta = wp_get_attachment_metadata( $id );
	$rel  = (string) get_post_meta( $id, '_wp_attached_file', true );
	if ( ! $rel ) {
		return [];
	}
	$dir   = dirname( $rel );
	$dir   = '.' === $dir ? '' : $dir . '/';
	$files = [ $rel ];
	foreach ( (array) ( $meta['sizes'] ?? [] ) as $size ) {
		if ( ! empty( $size['file'] ) ) {
			$files[] = $dir . $size['file'];
		}
	}
	if ( ! empty( $meta['original_image'] ) ) {
		$files[] = $dir . $meta['original_image'];
	}
	return array_values( array_unique( $files ) );
}

function uploads_base(): array {
	$u = wp_upload_dir( null, false );
	return [ trailingslashit( $u['basedir'] ), trailingslashit( $u['baseurl'] ) ];
}

function is_offloaded( int $id ): bool {
	return (bool) get_post_meta( $id, '_px_s3', true );
}

function hidden_token( int $id ): string {
	return (string) get_post_meta( $id, '_px_hidden_token', true );
}

/** Copy an attachment's files to the bucket. Optionally delete the server copies. */
function offload_attachment( int $id ) {
	if ( ! storage_enabled() || is_offloaded( $id ) || hidden_token( $id ) ) {
		return false;
	}
	[ $basedir ] = uploads_base();
	$s3          = new S3();
	$rel_files   = attachment_rel_files( $id );
	$original    = (string) get_post_meta( $id, '_wp_attached_file', true );
	foreach ( $rel_files as $rel ) {
		$path = $basedir . $rel;
		if ( ! is_readable( $path ) ) {
			continue;
		}
		$headers = [ 'Cache-Control' => 'public, max-age=31536000, immutable' ];
		if ( $rel === $original ) {
			// Originals download as a file with the Lightroom name.
			$headers['Content-Disposition'] = content_disposition( source_name( $id ) );
		}
		$res = $s3->put_file( $rel, $path, $headers );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
	}
	update_post_meta( $id, '_px_s3', 1 );
	if ( storage_config()['remove_local'] ) {
		foreach ( $rel_files as $rel ) {
			wp_delete_file( $basedir . $rel );
		}
	}
	return true;
}

function content_disposition( string $name ): string {
	$ascii = preg_replace( '/[^\x20-\x7E]|["\\\\]/', '_', $name );
	return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $name );
}

/** New gallery photos go to the bucket once WordPress has made the sizes (and media.php has tagged/stripped GPS). */
add_filter(
	'wp_generate_attachment_metadata',
	function ( array $metadata, int $id, string $context = 'create' ): array {
		if ( 'create' === $context && storage_enabled() && attachment_gallery_id( $id ) ) {
			// Metadata isn't saved yet: save it first so attachment_rel_files() can see the sizes.
			wp_update_attachment_metadata( $id, $metadata );
			$res = offload_attachment( $id );
			if ( is_wp_error( $res ) ) {
				update_post_meta( $id, '_px_s3_error', $res->get_error_message() );
			}
		}
		return $metadata;
	},
	30,
	3
);

/** Bucket (or hidden-location) URLs for offloaded / hidden photos. Sizes derive from this URL's folder. */
add_filter(
	'wp_get_attachment_url',
	function ( string $url, int $id ): string {
		$token = hidden_token( $id );
		$rel   = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( ! $rel ) {
			return $url;
		}
		if ( is_offloaded( $id ) ) {
			$base = storage_config()['public_url'] . '/';
			return $base . ( $token ? "hidden/$token/" : '' ) . $rel;
		}
		if ( $token ) {
			[ , $baseurl ] = uploads_base();
			return $baseurl . "prexies-hidden/$token/" . $rel;
		}
		return $url;
	},
	20,
	2
);

/* ------------------------------------------------------------------ */
/* Hide / show                                                         */
/* ------------------------------------------------------------------ */

/**
 * Hide or show a photo: listings, cached download sizes, and the files themselves.
 * Hidden files move to hidden/<token>/ (bucket) or uploads/prexies-hidden/<token>/ (server).
 */
function set_photo_hidden( int $id, bool $hide ): void {
	if ( $hide === (bool) get_post_meta( $id, '_prexies_hidden', true ) ) {
		return;
	}
	purge_sized_copies( $id );
	if ( $hide ) {
		$token = wp_generate_password( 24, false );
		move_files( $id, '', "prexies-hidden/$token/", '', "hidden/$token/" );
		update_post_meta( $id, '_px_hidden_token', $token );
		update_post_meta( $id, '_prexies_hidden', 1 );
	} else {
		$token = hidden_token( $id );
		if ( $token ) {
			move_files( $id, "prexies-hidden/$token/", '', "hidden/$token/", '' );
		}
		delete_post_meta( $id, '_px_hidden_token' );
		delete_post_meta( $id, '_prexies_hidden' );
	}
	bust_cache();
}

/** Move an attachment's files between prefixes, on the server and in the bucket. */
function move_files( int $id, string $local_from, string $local_to, string $remote_from, string $remote_to ): void {
	[ $basedir ] = uploads_base();
	foreach ( attachment_rel_files( $id ) as $rel ) {
		$src = $basedir . $local_from . $rel;
		if ( is_file( $src ) ) {
			$dst = $basedir . $local_to . $rel;
			wp_mkdir_p( dirname( $dst ) );
			if ( $local_to && ! file_exists( $basedir . 'prexies-hidden/index.html' ) ) {
				wp_mkdir_p( $basedir . 'prexies-hidden' );
				file_put_contents( $basedir . 'prexies-hidden/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			rename( $src, $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( is_offloaded( $id ) && storage_enabled() ) {
			$s3  = new S3();
			$res = $s3->copy( $remote_from . $rel, $remote_to . $rel );
			if ( ! is_wp_error( $res ) ) {
				$s3->delete( $remote_from . $rel );
			}
		}
	}
}

/** Deleting a photo also deletes its bucket objects and any hidden copies. */
add_action(
	'delete_attachment',
	function ( int $id ): void {
		[ $basedir ] = uploads_base();
		$token       = hidden_token( $id );
		$rels        = attachment_rel_files( $id );
		if ( $token ) {
			foreach ( $rels as $rel ) {
				wp_delete_file( $basedir . "prexies-hidden/$token/" . $rel );
			}
		}
		if ( is_offloaded( $id ) && storage_enabled() ) {
			$s3 = new S3();
			foreach ( $rels as $rel ) {
				$s3->delete( ( $token ? "hidden/$token/" : '' ) . $rel );
			}
			foreach ( array_filter( (array) get_post_meta( $id, '_px_dl_keys', true ) ) as $key ) {
				$s3->delete( $key );
			}
		}
	},
	5
);

/* ------------------------------------------------------------------ */
/* Downloads from the bucket                                           */
/* ------------------------------------------------------------------ */

/**
 * Public URL for a download of an offloaded photo. Originals are already in the bucket;
 * S/M/L/XL are made once (from the server copy, or fetched from the bucket), uploaded, and reused.
 */
function remote_download_url( int $id, string $size, int $long_edge ) {
	require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() outside wp-admin
	$c   = storage_config();
	$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
	if ( ! $long_edge ) {
		return $c['public_url'] . '/' . $rel;
	}
	$keys = array_filter( (array) get_post_meta( $id, '_px_dl_keys', true ) );
	if ( ! empty( $keys[ $size ] ) ) {
		return $c['public_url'] . '/' . $keys[ $size ];
	}

	[ $basedir ] = uploads_base();
	$original    = $basedir . $rel;
	$tmp_orig    = null;
	if ( ! is_readable( $original ) ) {
		$tmp_orig = wp_tempnam( 'prexies-orig' );
		$got      = ( new S3() )->get_to_file( $rel, $tmp_orig );
		if ( is_wp_error( $got ) ) {
			wp_delete_file( $tmp_orig );
			return $got;
		}
		$original = $tmp_orig;
	}
	[ $w, $h ] = wp_getimagesize( $original ) ?: [ 0, 0 ];
	if ( max( $w, $h ) <= $long_edge ) {
		if ( $tmp_orig ) {
			wp_delete_file( $tmp_orig );
		}
		return $c['public_url'] . '/' . $rel; // smaller than the size asked for: the original is it
	}
	$editor = wp_get_image_editor( $original );
	if ( is_wp_error( $editor ) ) {
		return $editor;
	}
	$editor->set_quality( $long_edge <= 1200 ? 82 : 85 );
	$editor->resize( $long_edge, $long_edge, false );
	$tmp   = wp_tempnam( 'prexies-dl' ) . '.jpg';
	$saved = $editor->save( $tmp, 'image/jpeg' );
	if ( $tmp_orig ) {
		wp_delete_file( $tmp_orig );
	}
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	$key  = 'prexies-dl/' . $id . '-' . $size . '-' . wp_generate_password( 8, false ) . '.jpg';
	$name = preg_replace( '/\.(jpe?g)$/i', "_{$size}.$1", source_name( $id ) );
	$put  = ( new S3() )->put_file( $key, $saved['path'], [ 'Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'Content-Disposition' => content_disposition( $name ) ] );
	wp_delete_file( $saved['path'] );
	if ( is_wp_error( $put ) ) {
		return $put;
	}
	$keys[ $size ] = $key;
	update_post_meta( $id, '_px_dl_keys', $keys );
	return $c['public_url'] . '/' . $key;
}

/** Remove bucket download copies (when a photo is hidden). Called from purge_sized_copies(). */
function purge_remote_downloads( int $id ): void {
	$keys = array_filter( (array) get_post_meta( $id, '_px_dl_keys', true ) );
	if ( $keys && storage_enabled() ) {
		$s3 = new S3();
		foreach ( $keys as $key ) {
			$s3->delete( $key );
		}
	}
	delete_post_meta( $id, '_px_dl_keys' );
}

/* ------------------------------------------------------------------ */
/* Admin: Galleries → Storage                                          */
/* ------------------------------------------------------------------ */
add_action(
	'admin_menu',
	function (): void {
		add_submenu_page( 'edit.php?post_type=' . CPT, __( 'Photo storage', 'prexies-galleries' ), __( 'Storage', 'prexies-galleries' ), 'manage_options', 'prexies-storage', __NAMESPACE__ . '\\render_storage_page' );
	}
);

/** IDs of gallery photos not yet in the bucket. */
function pending_offload_ids( int $limit = -1 ): array {
	global $wpdb;
	$sql = "SELECT a.ID FROM {$wpdb->posts} a
		JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s
		LEFT JOIN {$wpdb->postmeta} m ON m.post_id = a.ID AND m.meta_key = '_px_s3'
		LEFT JOIN {$wpdb->postmeta} h ON h.post_id = a.ID AND h.meta_key = '_px_hidden_token'
		WHERE a.post_type = 'attachment' AND m.meta_id IS NULL AND h.meta_id IS NULL
		ORDER BY a.ID" . ( $limit > 0 ? ' LIMIT ' . (int) $limit : '' );
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, CPT ) ) ); // phpcs:ignore WordPress.DB
}

function render_storage_page(): void {
	$c       = storage_config();
	$enabled = storage_enabled();
	$pending = $enabled ? count( pending_offload_ids() ) : 0;
	$test    = get_transient( 'prexies_storage_test' );
	delete_transient( 'prexies_storage_test' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Photo storage', 'prexies-galleries' ); ?></h1>
		<?php if ( $test ) : ?>
			<div class="notice notice-<?php echo 'ok' === $test ? 'success' : 'error'; ?>"><p><?php echo 'ok' === $test ? esc_html__( 'Connection works: uploaded, read back from the public URL, and deleted a test file.', 'prexies-galleries' ) : esc_html( $test ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $enabled ) : ?>
			<p><?php esc_html_e( 'Photos are stored on this server. To store them in Cloudflare R2 (or any S3-compatible bucket), add these to wp-config.php:', 'prexies-galleries' ); ?></p>
			<pre style="background:#fff;padding:12px;border:1px solid #dcdcde;max-width:900px;overflow:auto">define( 'PREXIES_S3_ENDPOINT',   'https://&lt;account-id&gt;.r2.cloudflarestorage.com' );
define( 'PREXIES_S3_BUCKET',     'prexies-photos' );
define( 'PREXIES_S3_KEY',        '&lt;access key id&gt;' );
define( 'PREXIES_S3_SECRET',     '&lt;secret access key&gt;' );
define( 'PREXIES_S3_PUBLIC_URL', 'https://photos.your-domain.com' );
define( 'PREXIES_S3_REMOVE_LOCAL', true ); // optional</pre>
		<?php else : ?>
			<table class="form-table" role="presentation"><tbody>
				<tr><th><?php esc_html_e( 'Endpoint', 'prexies-galleries' ); ?></th><td><code><?php echo esc_html( $c['endpoint'] ); ?></code></td></tr>
				<tr><th><?php esc_html_e( 'Bucket', 'prexies-galleries' ); ?></th><td><code><?php echo esc_html( $c['bucket'] ); ?></code> (<?php echo esc_html( $c['region'] ); ?>)</td></tr>
				<tr><th><?php esc_html_e( 'Public URL', 'prexies-galleries' ); ?></th><td><code><?php echo esc_html( $c['public_url'] ); ?></code></td></tr>
				<tr><th><?php esc_html_e( 'Server copies', 'prexies-galleries' ); ?></th><td><?php echo $c['remove_local'] ? esc_html__( 'Deleted after upload (bucket is the only copy online: keep your own backup)', 'prexies-galleries' ) : esc_html__( 'Kept on this server as well', 'prexies-galleries' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Not yet in the bucket', 'prexies-galleries' ); ?></th><td><strong data-pending><?php echo esc_html( (string) $pending ); ?></strong> <?php esc_html_e( 'photos', 'prexies-galleries' ); ?></td></tr>
			</tbody></table>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=prexies_storage_test' ), 'prexies_storage_test' ) ); ?>"><?php esc_html_e( 'Test connection', 'prexies-galleries' ); ?></a>
				<?php if ( $pending ) : ?>
					<button type="button" class="button button-primary" data-offload><?php esc_html_e( 'Move existing photos to the bucket', 'prexies-galleries' ); ?></button>
					<span data-offload-status style="margin-left:8px"></span>
				<?php endif; ?>
			</p>
			<p class="description"><?php esc_html_e( 'Large libraries are faster from the server command line: wp prexies offload', 'prexies-galleries' ); ?></p>
			<script>
			(function () {
				const btn = document.querySelector('[data-offload]');
				if (!btn) return;
				const status = document.querySelector('[data-offload-status]');
				const pending = document.querySelector('[data-pending]');
				btn.addEventListener('click', async () => {
					btn.disabled = true;
					let done = 0;
					for (;;) {
						const body = new FormData();
						body.append('action', 'prexies_offload_batch');
						body.append('_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'prexies_offload' ) ); ?>);
						const r = await fetch(ajaxurl, { method: 'POST', body, credentials: 'same-origin' }).then((x) => x.json()).catch(() => null);
						if (!r || !r.success) { status.textContent = (r && r.data && r.data.message) || 'Stopped: request failed.'; btn.disabled = false; return; }
						done += r.data.done;
						pending.textContent = r.data.remaining;
						status.textContent = `Moved ${done}…`;
						if (!r.data.remaining || !r.data.done) break;
					}
					status.textContent = `Done: moved ${done} photos.`;
				});
			})();
			</script>
		<?php endif; ?>
	</div>
	<?php
}

add_action(
	'admin_post_prexies_storage_test',
	function (): void {
		check_admin_referer( 'prexies_storage_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		$res = ( new S3() )->test();
		set_transient( 'prexies_storage_test', is_wp_error( $res ) ? $res->get_error_message() : 'ok', 60 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . CPT . '&page=prexies-storage' ) );
		exit;
	}
);

add_action(
	'wp_ajax_prexies_offload_batch',
	function (): void {
		check_ajax_referer( 'prexies_offload' );
		if ( ! current_user_can( 'manage_options' ) || ! storage_enabled() ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
		}
		$done = 0;
		foreach ( pending_offload_ids( 5 ) as $id ) {
			$res = offload_attachment( $id );
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( [ 'message' => $res->get_error_message() ], 500 );
			}
			++$done;
		}
		bust_cache();
		wp_send_json_success( [ 'done' => $done, 'remaining' => count( pending_offload_ids() ) ] );
	}
);
