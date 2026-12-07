<?php
/**
 * Galleries → Watermark: choose the mark (a PNG with transparency), where it goes and how strong it is,
 * preview it on a real photo, and bring existing photos up to date.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function (): void {
		add_submenu_page( 'edit.php?post_type=' . CPT, __( 'Watermark', 'prexies-galleries' ), __( 'Watermark', 'prexies-galleries' ), 'manage_options', 'prexies-watermark', __NAMESPACE__ . '\\render_watermark_page' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( string $hook ): void {
		if ( str_ends_with( $hook, 'prexies-watermark' ) ) {
			wp_enqueue_media();
		}
	}
);

/** Newest visible gallery photo, for the preview. */
function sample_photo_id(): int {
	global $wpdb;
	return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT a.ID FROM {$wpdb->posts} a JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s
			LEFT JOIN {$wpdb->postmeta} h ON h.post_id = a.ID AND h.meta_key = '_prexies_hidden'
			WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE 'image/%%' AND h.meta_id IS NULL ORDER BY a.ID DESC LIMIT 1",
			CPT
		)
	);
}

function render_watermark_page(): void {
	$s       = wm_settings();
	$pending = count( pending_watermark_ids() );
	$sample  = sample_photo_id();
	$mark    = $s['image'] ? wp_get_attachment_image_url( $s['image'], 'medium' ) : '';
	$saved   = isset( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Watermark', 'prexies-galleries' ); ?></h1>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Watermark saved. New downloads and crops use it right away; update existing photos below to change the images shown on the site.', 'prexies-galleries' ); ?></p></div>
		<?php endif; ?>
		<p style="max-width:760px"><?php esc_html_e( 'Upload clean exports from Lightroom (no watermark). The site adds this mark to every image it shows or hands out: grid and viewer images, every download size, and every crop. It is added last, after any crop, so it can\'t be cropped out. The clean original is never linked.', 'prexies-galleries' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:grid;grid-template-columns:minmax(320px,440px) 1fr;gap:32px;align-items:start;max-width:1400px">
			<input type="hidden" name="action" value="prexies_wm_save">
			<?php wp_nonce_field( 'prexies_wm_save' ); ?>
			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Mark', 'prexies-galleries' ); ?></th>
					<td>
						<div data-wm-thumb style="background:repeating-conic-gradient(#ddd 0 25%,#fff 0 50%) 0 0/16px 16px;border:1px solid #dcdcde;min-height:60px;max-width:260px;display:<?php echo $mark ? 'block' : 'none'; ?>;padding:8px">
							<img src="<?php echo esc_url( $mark ); ?>" alt="" style="max-width:100%;display:block">
						</div>
						<input type="hidden" name="image" value="<?php echo esc_attr( (string) $s['image'] ); ?>" data-wm-image>
						<p>
							<button type="button" class="button" data-wm-pick><?php echo $mark ? esc_html__( 'Change PNG', 'prexies-galleries' ) : esc_html__( 'Choose PNG', 'prexies-galleries' ); ?></button>
							<button type="button" class="button-link button-link-delete" data-wm-clear style="margin-left:8px;<?php echo $mark ? '' : 'display:none'; ?>"><?php esc_html_e( 'Remove', 'prexies-galleries' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'A PNG with a transparent background, ideally 1000+ px wide (white or light marks read best on sports photos).', 'prexies-galleries' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wm-position"><?php esc_html_e( 'Position', 'prexies-galleries' ); ?></label></th>
					<td><select id="wm-position" name="position">
						<?php foreach ( WM_POSITIONS as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><label for="wm-size"><?php esc_html_e( 'Size', 'prexies-galleries' ); ?></label></th>
					<td><input id="wm-size" name="size" type="number" min="5" max="60" value="<?php echo esc_attr( (string) $s['size'] ); ?>" class="small-text"> %
						<p class="description"><?php esc_html_e( 'Width of the mark, as a share of the photo\'s shorter side. The same share is used on every size and crop.', 'prexies-galleries' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="wm-opacity"><?php esc_html_e( 'Opacity', 'prexies-galleries' ); ?></label></th>
					<td><input id="wm-opacity" name="opacity" type="number" min="10" max="100" value="<?php echo esc_attr( (string) $s['opacity'] ); ?>" class="small-text"> %</td>
				</tr>
				<tr>
					<th scope="row"><label for="wm-margin"><?php esc_html_e( 'Margin', 'prexies-galleries' ); ?></label></th>
					<td><input id="wm-margin" name="margin" type="number" min="0" max="15" value="<?php echo esc_attr( (string) $s['margin'] ); ?>" class="small-text"> %</td>
				</tr>
				<tr><td colspan="2" style="padding-left:0"><?php submit_button( __( 'Save watermark', 'prexies-galleries' ), 'primary', 'submit', false ); ?></td></tr>
			</tbody></table>

			<div>
				<h2 style="margin-top:12px"><?php esc_html_e( 'Preview', 'prexies-galleries' ); ?></h2>
				<?php if ( $sample && $s['image'] ) : ?>
					<img src="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=prexies_wm_preview&v=' . $s['version'] ), 'prexies_wm_preview' ) ); ?>" alt="<?php esc_attr_e( 'Newest gallery photo with the watermark', 'prexies-galleries' ); ?>" style="max-width:100%;max-height:70vh;display:block;border:1px solid #dcdcde">
					<p class="description"><?php esc_html_e( 'Your newest gallery photo, as visitors will see it. Save to refresh.', 'prexies-galleries' ); ?></p>
				<?php elseif ( ! $s['image'] ) : ?>
					<p><?php esc_html_e( 'Choose a PNG and save to see a preview.', 'prexies-galleries' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Upload a gallery photo to see a preview.', 'prexies-galleries' ); ?></p>
				<?php endif; ?>
			</div>
		</form>

		<h2><?php esc_html_e( 'Existing photos', 'prexies-galleries' ); ?></h2>
		<p>
			<strong data-wm-pending><?php echo esc_html( (string) $pending ); ?></strong>
			<?php esc_html_e( 'photos still show the previous watermark (or none).', 'prexies-galleries' ); ?>
			<?php if ( $pending ) : ?>
				<button type="button" class="button button-primary" data-wm-run style="margin-left:8px"><?php esc_html_e( 'Update existing photos', 'prexies-galleries' ); ?></button>
				<span data-wm-status style="margin-left:8px"></span>
			<?php endif; ?>
		</p>
		<p class="description"><?php esc_html_e( 'Remakes each photo\'s grid and viewer images from its clean original and clears cached downloads. Large libraries are faster from the server command line: wp prexies watermark', 'prexies-galleries' ); ?></p>
		<p class="description"><?php esc_html_e( 'Photos exported with the watermark already in them (from Lightroom) will show two marks: re-export those without it and upload again.', 'prexies-galleries' ); ?></p>
	</div>
	<script>
	(function () {
		const input = document.querySelector('[data-wm-image]');
		const thumb = document.querySelector('[data-wm-thumb]');
		const clear = document.querySelector('[data-wm-clear]');
		let frame;
		document.querySelector('[data-wm-pick]').addEventListener('click', () => {
			frame = frame || wp.media({ title: 'Watermark PNG', library: { type: 'image/png' }, multiple: false, button: { text: 'Use as watermark' } });
			frame.off('select').on('select', () => {
				const a = frame.state().get('selection').first().toJSON();
				input.value = a.id;
				thumb.querySelector('img').src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
				thumb.style.display = 'block';
				clear.style.display = '';
			});
			frame.open();
		});
		clear.addEventListener('click', () => { input.value = ''; thumb.style.display = 'none'; clear.style.display = 'none'; });

		const run = document.querySelector('[data-wm-run]');
		if (!run) return;
		const status = document.querySelector('[data-wm-status]');
		const pending = document.querySelector('[data-wm-pending]');
		run.addEventListener('click', async () => {
			run.disabled = true;
			let done = 0;
			for (;;) {
				const body = new FormData();
				body.append('action', 'prexies_wm_batch');
				body.append('_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'prexies_wm_batch' ) ); ?>);
				const r = await fetch(ajaxurl, { method: 'POST', body, credentials: 'same-origin' }).then((x) => x.json()).catch(() => null);
				if (!r || !r.success) { status.textContent = (r && r.data && r.data.message) || 'Stopped: request failed.'; run.disabled = false; return; }
				done += r.data.done;
				pending.textContent = r.data.remaining;
				status.textContent = `Updated ${done}…`;
				if (!r.data.remaining || !r.data.done) break;
			}
			status.textContent = `Done: updated ${done} photos.`;
		});
	})();
	</script>
	<?php
}

add_action(
	'admin_post_prexies_wm_save',
	function (): void {
		check_admin_referer( 'prexies_wm_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		$old   = wm_settings();
		$image = absint( $_POST['image'] ?? 0 );
		if ( $image && 'image/png' !== get_post_mime_type( $image ) ) {
			$image = $old['image']; // only PNGs (they carry transparency)
		}
		$new = [
			'image'    => $image,
			'position' => sanitize_key( wp_unslash( $_POST['position'] ?? 'br' ) ),
			'size'     => absint( $_POST['size'] ?? 22 ),
			'opacity'  => absint( $_POST['opacity'] ?? 70 ),
			'margin'   => absint( $_POST['margin'] ?? 3 ),
		];
		update_option( WM_OPTION, $new + [ 'version' => $old['version'] ], false );
		$clean = wm_settings(); // clamped values
		unset( $clean['version'], $old['version'] );
		if ( $clean !== $old ) {
			update_option( WM_OPTION, $clean + [ 'version' => wm_version() + 1 ], false );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . CPT . '&page=prexies-watermark&saved=1' ) );
		exit;
	}
);

add_action(
	'admin_post_prexies_wm_preview',
	function (): void {
		check_admin_referer( 'prexies_wm_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		$id  = sample_photo_id();
		$src = $id ? original_path( $id ) : new \WP_Error( 'none', 'No photos yet.' );
		if ( is_wp_error( $src ) ) {
			wp_die( esc_html( $src->get_error_message() ) );
		}
		$dst  = work_dir() . 'preview-' . wp_generate_password( 12, false ) . '.jpg';
		$made = render_images( $src, [ [ 'dst' => $dst, 'fit' => 1400, 'quality' => 82, 'stamp' => true ] ] );
		if ( is_wp_error( $made ) ) {
			wp_die( esc_html( $made->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $dst ) );
		readfile( $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $dst );
		exit;
	}
);

add_action(
	'wp_ajax_prexies_wm_batch',
	function (): void {
		check_ajax_referer( 'prexies_wm_batch' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
		}
		$done = 0;
		foreach ( pending_watermark_ids( 3 ) as $id ) {
			$res = apply_watermark( $id );
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( [ 'message' => sprintf( 'Photo #%d: %s', $id, $res->get_error_message() ) ], 500 );
			}
			++$done;
		}
		bust_cache();
		wp_send_json_success( [ 'done' => $done, 'remaining' => count( pending_watermark_ids() ) ] );
	}
);
