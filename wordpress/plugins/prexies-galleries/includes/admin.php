<?php
/**
 * Admin: game details, the Photos panel (chunked bulk upload + grid), list columns.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const NONCE = 'prexies_galleries';

/* ------------------------------------------------------------------ */
/* Meta boxes                                                          */
/* ------------------------------------------------------------------ */
add_action(
	'add_meta_boxes_' . CPT,
	function (): void {
		add_meta_box( 'prexies_photos', __( 'Photos', 'prexies-galleries' ), __NAMESPACE__ . '\\render_photos_box', CPT, 'normal', 'high' );
		add_meta_box( 'prexies_details', __( 'Game details', 'prexies-galleries' ), __NAMESPACE__ . '\\render_details_box', CPT, 'side', 'high' );
	}
);

function render_details_box( \WP_Post $post ): void {
	wp_nonce_field( 'prexies_details', 'prexies_details_nonce' );
	$v = fn( $k ) => esc_attr( (string) get_post_meta( $post->ID, $k, true ) );
	$ha = (string) get_post_meta( $post->ID, '_px_home_away', true );
	?>
	<p><label for="px-date"><strong><?php esc_html_e( 'Event date', 'prexies-galleries' ); ?></strong></label><br>
		<input type="date" id="px-date" name="px_event_date" value="<?php echo $v( '_px_event_date' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" class="widefat"></p>
	<p><label for="px-opp"><strong><?php esc_html_e( 'Opponent', 'prexies-galleries' ); ?></strong></label><br>
		<input type="text" id="px-opp" name="px_opponent" value="<?php echo $v( '_px_opponent' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" class="widefat" placeholder="Ridgeview"></p>
	<p><label for="px-venue"><strong><?php esc_html_e( 'Venue', 'prexies-galleries' ); ?></strong></label><br>
		<input type="text" id="px-venue" name="px_venue" value="<?php echo $v( '_px_venue' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" class="widefat" placeholder="Home Stadium"></p>
	<p><label for="px-ha"><strong><?php esc_html_e( 'Home / away', 'prexies-galleries' ); ?></strong></label><br>
		<select id="px-ha" name="px_home_away" class="widefat">
			<option value=""><?php esc_html_e( 'Not set', 'prexies-galleries' ); ?></option>
			<?php foreach ( [ 'home' => 'Home', 'away' => 'Away', 'neutral' => 'Neutral site' ] as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $ha, $k ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></p>
	<p class="description"><?php esc_html_e( 'Pick the Sport and Level in their boxes below. The season is set from the event date.', 'prexies-galleries' ); ?></p>
	<?php
}

add_action(
	'save_post_' . CPT,
	function ( int $post_id ): void {
		if ( ! isset( $_POST['prexies_details_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['prexies_details_nonce'] ), 'prexies_details' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$date = sanitize_text_field( wp_unslash( $_POST['px_event_date'] ?? '' ) );
		update_post_meta( $post_id, '_px_event_date', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '' );
		update_post_meta( $post_id, '_px_opponent', sanitize_text_field( wp_unslash( $_POST['px_opponent'] ?? '' ) ) );
		update_post_meta( $post_id, '_px_venue', sanitize_text_field( wp_unslash( $_POST['px_venue'] ?? '' ) ) );
		$ha = sanitize_key( $_POST['px_home_away'] ?? '' );
		update_post_meta( $post_id, '_px_home_away', in_array( $ha, [ 'home', 'away', 'neutral' ], true ) ? $ha : '' );
	},
	10
);

function photo_card_data( int $id ): array {
	$thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
	$terms = photo_terms( $id );
	return [
		'id'      => $id,
		'thumb'   => $thumb ? $thumb[0] : '',
		'file'    => source_name( $id ),
		'jerseys' => $terms['jerseys'],
		'types'   => $terms['types'],
		'hidden'  => (bool) get_post_meta( $id, '_prexies_hidden', true ),
		'hero'    => is_hero_photo( $id ),
		'suggest' => array_column( ai_suggestion( $id ), 'number' ),
		'ai'      => (string) ( ( get_post_meta( $id, AI_META, true ) ?: [] )['status'] ?? ( get_post_meta( $id, '_px_ai_queued', true ) ? 'queued' : '' ) ),
	];
}

function render_photos_box( \WP_Post $post ): void {
	$ids    = gallery_photo_ids( $post->ID, true );
	$cards  = array_map( __NAMESPACE__ . '\\photo_card_data', $ids );
	$config = [
		'ajax'      => admin_url( 'admin-ajax.php' ),
		'nonce'     => wp_create_nonce( NONCE ),
		'galleryId' => $post->ID,
		'coverId'   => (int) get_post_thumbnail_id( $post->ID ),
		'photos'    => $cards,
		'types'     => photo_types(),
		'chunk'     => '1mb',
		'downloads' => (object) photo_download_counts( $post->ID ),
		'ai'        => ai_enabled(),
	];
	?>
	<div class="pxg" data-pxg>
		<div class="pxg-drop" data-drop>
			<p class="pxg-drop__title"><?php esc_html_e( 'Drop your Lightroom export here', 'prexies-galleries' ); ?></p>
			<p class="pxg-drop__sub"><?php esc_html_e( 'JPEGs only. Jersey numbers and photo types are read from the Lightroom keywords. Files already in this gallery are skipped, so you can re-drop a folder after an interruption.', 'prexies-galleries' ); ?></p>
			<p>
				<button type="button" class="button button-primary" data-browse><?php esc_html_e( 'Choose photos', 'prexies-galleries' ); ?></button>
				<button type="button" class="button" data-folder><?php esc_html_e( 'Choose a folder', 'prexies-galleries' ); ?></button>
				<input type="file" data-folder-input webkitdirectory multiple hidden>
			</p>
		</div>
		<div class="pxg-progress" data-progress hidden>
			<div class="pxg-progress__bar"><i data-bar></i></div>
			<p class="pxg-progress__text" data-progress-text></p>
			<ul class="pxg-errors" data-errors></ul>
		</div>
		<div class="pxg-ai" data-ai-bar>
			<button type="button" class="button" data-ai-run><?php esc_html_e( 'Suggest jersey numbers', 'prexies-galleries' ); ?></button>
			<span class="pxg-ai__status" data-ai-status><?php esc_html_e( 'Claude reads the numbers on untagged photos. Nothing is tagged until you accept.', 'prexies-galleries' ); ?></span>
		</div>
		<div class="pxg-toolbar">
			<strong data-count></strong>
			<label><input type="checkbox" data-untagged> <?php esc_html_e( 'Only photos without a jersey number', 'prexies-galleries' ); ?></label>
		</div>
		<div class="pxg-bulk" data-bulk>
			<span class="pxg-bulk__sel">
				<strong data-selected-count>0 selected</strong>
				<button type="button" class="button-link" data-select-all><?php esc_html_e( 'Select all shown', 'prexies-galleries' ); ?></button>
				<button type="button" class="button-link" data-select-none><?php esc_html_e( 'Clear', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__group">
				<label class="screen-reader-text" for="pxg-bulk-jerseys"><?php esc_html_e( 'Jersey numbers', 'prexies-galleries' ); ?></label>
				<input type="text" id="pxg-bulk-jerseys" inputmode="numeric" placeholder="<?php esc_attr_e( 'Jersey #, e.g. 13, 7', 'prexies-galleries' ); ?>" data-bulk-jerseys>
				<button type="button" class="button" data-bulk="add_jerseys"><?php esc_html_e( 'Add #', 'prexies-galleries' ); ?></button>
				<button type="button" class="button" data-bulk="remove_jerseys"><?php esc_html_e( 'Remove #', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__group">
				<label class="screen-reader-text" for="pxg-bulk-type"><?php esc_html_e( 'Photo type', 'prexies-galleries' ); ?></label>
				<select id="pxg-bulk-type" data-bulk-type>
					<option value=""><?php esc_html_e( 'No type', 'prexies-galleries' ); ?></option>
					<?php foreach ( photo_types() as $t ) : ?>
						<option><?php echo esc_html( $t ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button" data-bulk="set_type"><?php esc_html_e( 'Set type', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__group" data-ai-only>
				<button type="button" class="button" data-bulk="ai_accept"><?php esc_html_e( 'Accept suggestions', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__group">
				<button type="button" class="button" data-bulk="hero_on" title="<?php esc_attr_e( 'Show these photos in the home page hero', 'prexies-galleries' ); ?>"><?php esc_html_e( 'Add to homepage', 'prexies-galleries' ); ?></button>
				<button type="button" class="button" data-bulk="hero_off"><?php esc_html_e( 'Remove from homepage', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__group">
				<button type="button" class="button" data-bulk="hide"><?php esc_html_e( 'Hide', 'prexies-galleries' ); ?></button>
				<button type="button" class="button" data-bulk="show"><?php esc_html_e( 'Show', 'prexies-galleries' ); ?></button>
				<button type="button" class="button pxg-danger" data-bulk="delete"><?php esc_html_e( 'Delete', 'prexies-galleries' ); ?></button>
			</span>
			<span class="pxg-bulk__hint"><?php esc_html_e( 'Click photos to select them. Shift-click selects a range.', 'prexies-galleries' ); ?></span>
		</div>
		<ul class="pxg-grid" data-grid></ul>
	</div>
	<script type="application/json" id="pxg-config"><?php echo wp_json_encode( $config ); ?></script>
	<?php
}

add_action(
	'admin_enqueue_scripts',
	function ( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || CPT !== $screen->post_type || ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		wp_enqueue_script( 'plupload-all' );
		wp_enqueue_style( 'prexies-admin', PREXIES_GALLERIES_URL . 'assets/admin.css', [], VERSION );
		wp_enqueue_script( 'prexies-admin', PREXIES_GALLERIES_URL . 'assets/admin.js', [ 'plupload-all' ], VERSION, true );
	}
);

/* ------------------------------------------------------------------ */
/* AJAX: chunked upload                                                */
/* ------------------------------------------------------------------ */
add_action( 'wp_ajax_prexies_upload', __NAMESPACE__ . '\\ajax_upload' );

function ajax_upload(): void {
	check_ajax_referer( NONCE );
	$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
	if ( ! $gallery_id || ! is_gallery( $gallery_id ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $gallery_id ) ) {
		wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
	}
	// Keep the Lightroom name for display and duplicate checks; WordPress gets a filesystem-safe copy.
	$source = sanitize_text_field( wp_basename( wp_unslash( $_POST['name'] ?? ( $_FILES['file']['name'] ?? '' ) ) ) );
	$name   = sanitize_file_name( $source );
	$chunk  = absint( $_POST['chunk'] ?? 0 );
	$chunks = max( 1, absint( $_POST['chunks'] ?? 1 ) );
	if ( ! preg_match( '/\.jpe?g$/i', $name ) ) {
		wp_send_json_error( [ 'message' => __( 'Only JPEG files can be added to a gallery.', 'prexies-galleries' ) ], 415 );
	}
	if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) {
		wp_send_json_error( [ 'message' => __( 'Upload failed. The chunk may be larger than the server allows.', 'prexies-galleries' ) ], 400 );
	}

	$uploads = wp_upload_dir();
	$dir     = trailingslashit( $uploads['basedir'] ) . 'prexies-tmp';
	wp_mkdir_p( $dir );
	if ( ! file_exists( $dir . '/index.html' ) ) {
		file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	$tmp = $dir . '/' . md5( get_current_user_id() . '|' . $gallery_id . '|' . $source ) . '.part';

	// Skip files already in this gallery (re-dropping a folder after an interruption).
	// Checked on the first chunk, and on any later chunk that has no partial file to append to.
	if ( 0 === $chunk || ! file_exists( $tmp ) ) {
		$existing = find_by_source_name( $gallery_id, $source );
		if ( $existing ) {
			wp_send_json_success( photo_card_data( $existing ) + [ 'duplicate' => true ] );
		}
		if ( $chunk > 0 ) {
			wp_send_json_error( [ 'message' => __( 'Upload was interrupted. Drop the file again.', 'prexies-galleries' ) ], 409 );
		}
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions
	$out = fopen( $tmp, 0 === $chunk ? 'wb' : 'ab' );
	$in  = fopen( $_FILES['file']['tmp_name'], 'rb' );
	if ( ! $out || ! $in ) {
		wp_send_json_error( [ 'message' => __( 'Could not write the upload.', 'prexies-galleries' ) ], 500 );
	}
	stream_copy_to_stream( $in, $out );
	fclose( $in );
	fclose( $out );
	// phpcs:enable

	if ( $chunk < $chunks - 1 ) {
		wp_send_json_success( [ 'chunk' => $chunk ] );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$id = with_gallery_upload_dir(
		$gallery_id,
		fn() => media_handle_sideload(
			[ 'name' => $name, 'tmp_name' => $tmp ],
			$gallery_id,
			null,
			[ 'post_title' => preg_replace( '/\.[^.]+$/', '', $name ) ]
		)
	);
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( is_wp_error( $id ) ) {
		wp_send_json_error( [ 'message' => $id->get_error_message() ], 500 );
	}
	update_post_meta( $id, '_px_source_name', $source );
	if ( ! has_post_thumbnail( $gallery_id ) ) {
		set_post_thumbnail( $gallery_id, $id );
	}
	bust_cache();
	wp_send_json_success( photo_card_data( $id ) );
}

function find_by_source_name( int $gallery_id, string $name ): int {
	$found = get_posts(
		[
			'post_type'      => 'attachment',
			'post_parent'    => $gallery_id,
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_px_source_name', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $name,             // phpcs:ignore WordPress.DB.SlowDBQuery
		]
	);
	return $found ? (int) $found[0] : 0;
}

/* ------------------------------------------------------------------ */
/* AJAX: photo actions (tags, cover, hide, delete)                     */
/* ------------------------------------------------------------------ */
add_action( 'wp_ajax_prexies_photo', __NAMESPACE__ . '\\ajax_photo' );

function ajax_photo(): void {
	check_ajax_referer( NONCE );
	$id      = absint( $_POST['id'] ?? 0 );
	$gallery = $id ? attachment_gallery_id( $id ) : 0;
	if ( ! $gallery || ! current_user_can( 'edit_post', $gallery ) ) {
		wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
	}
	$do = sanitize_key( $_POST['do'] ?? '' );
	switch ( $do ) {
		case 'tags':
			$raw     = sanitize_text_field( wp_unslash( $_POST['jerseys'] ?? '' ) );
			$jerseys = array_values( array_unique( array_filter( array_map( fn( $j ) => preg_replace( '/\D/', '', $j ), preg_split( '/[\s,]+/', $raw ) ), fn( $j ) => '' !== $j && strlen( $j ) <= 2 ) ) );
			$jerseys = array_values( array_unique( array_map( __NAMESPACE__ . '\\jersey_key', $jerseys ) ) );
			wp_set_object_terms( $id, $jerseys, 'jersey', false );
			if ( isset( $_POST['type'] ) ) {
				$type = sanitize_text_field( wp_unslash( $_POST['type'] ) );
				wp_set_object_terms( $id, in_array( $type, photo_types(), true ) ? [ $type ] : [], 'photo_type', false );
			}
			break;
		case 'cover':
			set_post_thumbnail( $gallery, $id );
			break;
		case 'hero_on':
		case 'hero_off':
			set_hero_photo( $id, 'hero_on' === $do );
			break;
		case 'hide':
			set_photo_hidden( $id, true );
			break;
		case 'show':
			set_photo_hidden( $id, false );
			break;
		case 'delete':
			if ( ! current_user_can( 'delete_post', $id ) ) {
				wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
			}
			wp_delete_attachment( $id, true );
			bust_cache();
			wp_send_json_success( [ 'deleted' => $id ] );
			break;
		default:
			wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
	}
	bust_cache();
	wp_send_json_success( photo_card_data( $id ) + [ 'coverId' => (int) get_post_thumbnail_id( $gallery ) ] );
}

/* ------------------------------------------------------------------ */
/* AJAX: bulk actions on selected photos                               */
/* ------------------------------------------------------------------ */
add_action( 'wp_ajax_prexies_bulk', __NAMESPACE__ . '\\ajax_bulk' );

function parse_jerseys( string $raw ): array {
	$parts = preg_split( '/[\s,]+/', $raw );
	$out   = [];
	foreach ( $parts as $p ) {
		$p = preg_replace( '/\D/', '', $p );
		if ( '' !== $p && strlen( $p ) <= 2 ) {
			$out[] = (string) (int) $p;
		}
	}
	return array_values( array_unique( $out ) );
}

function ajax_bulk(): void {
	check_ajax_referer( NONCE );
	$gallery = absint( $_POST['gallery_id'] ?? 0 );
	if ( ! $gallery || ! is_gallery( $gallery ) || ! current_user_can( 'edit_post', $gallery ) ) {
		wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
	}
	$ids = array_map( 'absint', (array) ( $_POST['ids'] ?? [] ) );
	// Only photos that belong to this gallery.
	$ids = array_values( array_filter( $ids, fn( $id ) => $id && attachment_gallery_id( $id ) === $gallery ) );
	if ( ! $ids ) {
		wp_send_json_error( [ 'message' => __( 'No photos selected.', 'prexies-galleries' ) ], 400 );
	}
	$do      = sanitize_key( $_POST['do'] ?? '' );
	$jerseys = parse_jerseys( sanitize_text_field( wp_unslash( $_POST['jerseys'] ?? '' ) ) );
	$type    = sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) );

	if ( in_array( $do, [ 'add_jerseys', 'remove_jerseys' ], true ) && ! $jerseys ) {
		wp_send_json_error( [ 'message' => __( 'Enter one or more jersey numbers.', 'prexies-galleries' ) ], 400 );
	}
	if ( 'set_type' === $do && '' !== $type && ! in_array( $type, photo_types(), true ) ) {
		wp_send_json_error( [ 'message' => __( 'Unknown photo type.', 'prexies-galleries' ) ], 400 );
	}

	$deleted = [];
	foreach ( $ids as $id ) {
		switch ( $do ) {
			case 'add_jerseys':
				wp_set_object_terms( $id, $jerseys, 'jersey', true );
				break;
			case 'remove_jerseys':
				wp_remove_object_terms( $id, $jerseys, 'jersey' );
				break;
			case 'set_type':
				wp_set_object_terms( $id, '' === $type ? [] : [ $type ], 'photo_type', false );
				break;
			case 'hide':
				set_photo_hidden( $id, true );
				break;
			case 'show':
				set_photo_hidden( $id, false );
				break;
			case 'hero_on':
			case 'hero_off':
				set_hero_photo( $id, 'hero_on' === $do );
				break;
			case 'delete':
				if ( current_user_can( 'delete_post', $id ) && wp_delete_attachment( $id, true ) ) {
					$deleted[] = $id;
				}
				break;
			default:
				wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
		}
	}
	bust_cache();
	$cards = array_map( __NAMESPACE__ . '\\photo_card_data', array_values( array_diff( $ids, $deleted ) ) );
	wp_send_json_success( [ 'photos' => $cards, 'deleted' => $deleted, 'coverId' => (int) get_post_thumbnail_id( $gallery ) ] );
}

/* ------------------------------------------------------------------ */
/* List table columns                                                  */
/* ------------------------------------------------------------------ */
add_filter(
	'manage_' . CPT . '_posts_columns',
	function ( array $cols ): array {
		$new = [];
		foreach ( $cols as $k => $v ) {
			if ( 'title' === $k ) {
				$new['px_cover'] = '';
			}
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['px_event'] = __( 'Event date', 'prexies-galleries' );
				$new['px_count'] = __( 'Photos', 'prexies-galleries' );
			}
		}
		return $new;
	}
);
add_action(
	'manage_' . CPT . '_posts_custom_column',
	function ( string $col, int $post_id ): void {
		if ( 'px_cover' === $col ) {
			echo get_the_post_thumbnail( $post_id, [ 60, 60 ], [ 'style' => 'width:60px;height:60px;object-fit:cover' ] ); // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'px_event' === $col ) {
			$d = get_post_meta( $post_id, '_px_event_date', true );
			echo esc_html( $d ? format_event_date( $d, 'M j, Y' ) : '—' );
		} elseif ( 'px_count' === $col ) {
			echo esc_html( (string) count( gallery_photo_ids( $post_id, true ) ) );
		}
	},
	10,
	2
);
