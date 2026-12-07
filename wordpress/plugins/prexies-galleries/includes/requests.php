<?php
/**
 * Contact form backend and the photo-removal queue.
 *
 * POST /wp-json/prexies/v1/contact stores a private "Request" and emails the site admin.
 * Removal requests show the matching photos in the admin with a one-click Hide.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const REQUEST_CPT    = 'prexies_request';
const REQUEST_TOPICS = [
	'general'   => 'General',
	'removal'   => 'Photo removal',
	'game'      => 'Request a game',
	'downloads' => 'Download help',
];
const REQUEST_FIELDS = [ 'topic', 'name', 'email', 'role', 'team', 'gallery', 'filename', 'sport', 'date', 'message' ];

add_action(
	'init',
	function (): void {
		register_post_type(
			REQUEST_CPT,
			[
				'labels'          => [
					'name'          => __( 'Requests', 'prexies-galleries' ),
					'singular_name' => __( 'Request', 'prexies-galleries' ),
					'edit_item'     => __( 'Request', 'prexies-galleries' ),
					'all_items'     => __( 'Requests', 'prexies-galleries' ),
					'not_found'     => __( 'No requests yet.', 'prexies-galleries' ),
				],
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=' . CPT,
				'supports'        => [ 'title' ],
				'capability_type' => 'post',
				'capabilities'    => [ 'create_posts' => 'do_not_allow' ], // only the form creates them
				'map_meta_cap'    => true,
			]
		);
		register_post_status(
			'px_done',
			[
				'label'                     => __( 'Done', 'prexies-galleries' ),
				'public'                    => false,
				'internal'                  => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count'               => _n_noop( 'Done <span class="count">(%s)</span>', 'Done <span class="count">(%s)</span>', 'prexies-galleries' ),
			]
		);
	}
);

/* ------------------------------------------------------------------ */
/* REST: submit                                                        */
/* ------------------------------------------------------------------ */
add_action(
	'rest_api_init',
	function (): void {
		register_rest_route(
			'prexies/v1',
			'/contact',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => __NAMESPACE__ . '\\submit_request',
			]
		);
	}
);

function submit_request( \WP_REST_Request $r ) {
	// Honeypot: a field people can't see. Bots fill it; pretend success.
	if ( '' !== trim( (string) $r->get_param( 'website' ) ) ) {
		return rest_ensure_response( [ 'ok' => true ] );
	}

	// Rate limit: 5 per hour per visitor (hashed IP, never stored raw).
	$ip_hash = wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$key     = 'prexies_rl_' . substr( $ip_hash, 0, 20 );
	$count   = (int) get_transient( $key );
	if ( $count >= 5 ) {
		return new \WP_Error( 'rate_limited', __( 'Too many messages. Please try again in an hour.', 'prexies-galleries' ), [ 'status' => 429 ] );
	}

	$f = [];
	foreach ( REQUEST_FIELDS as $field ) {
		$value       = (string) $r->get_param( $field );
		$f[ $field ] = 'message' === $field ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}
	$f['topic'] = isset( REQUEST_TOPICS[ $f['topic'] ] ) ? $f['topic'] : 'general';
	$f['email'] = sanitize_email( $f['email'] );

	$errors = [];
	if ( '' === $f['name'] ) {
		$errors['name'] = __( 'Please add your name.', 'prexies-galleries' );
	}
	if ( ! is_email( $f['email'] ) ) {
		$errors['email'] = __( 'Please add a valid email address.', 'prexies-galleries' );
	}
	if ( '' === $f['message'] ) {
		$errors['message'] = __( 'Add a short note so I know how to help.', 'prexies-galleries' );
	}
	if ( 'removal' === $f['topic'] && '' === $f['gallery'] ) {
		$errors['gallery'] = __( 'Which gallery is it in?', 'prexies-galleries' );
	}
	if ( mb_strlen( $f['message'] ) > 2000 ) {
		$errors['message'] = __( 'Please keep the message under 2,000 characters.', 'prexies-galleries' );
	}
	if ( $errors ) {
		return new \WP_Error( 'invalid', __( 'Please check the highlighted fields.', 'prexies-galleries' ), [ 'status' => 400, 'fields' => $errors ] );
	}

	$topic_label = REQUEST_TOPICS[ $f['topic'] ];
	$id          = wp_insert_post(
		[
			'post_type'   => REQUEST_CPT,
			'post_status' => 'publish', // "New"; resolved requests move to px_done
			'post_title'  => sprintf( '%s: %s', $topic_label, $f['name'] ),
		],
		true
	);
	if ( is_wp_error( $id ) ) {
		return new \WP_Error( 'save_failed', __( 'Could not send your message. Please try again.', 'prexies-galleries' ), [ 'status' => 500 ] );
	}
	foreach ( $f as $field => $value ) {
		update_post_meta( $id, '_px_' . $field, $value );
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );

	// Email the admin. Reply-To is the sender.
	$lines = [];
	foreach ( $f as $field => $value ) {
		if ( '' !== $value ) {
			$lines[] = ucfirst( $field ) . ': ' . $value;
		}
	}
	$lines[] = '';
	$lines[] = __( 'Open in WordPress:', 'prexies-galleries' ) . ' ' . admin_url( 'post.php?post=' . $id . '&action=edit' );
	wp_mail(
		get_option( 'admin_email' ),
		sprintf( '[%s] %s from %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $topic_label, $f['name'] ),
		implode( "\n", $lines ),
		[ 'Reply-To: ' . $f['name'] . ' <' . $f['email'] . '>' ]
	);

	return rest_ensure_response( [ 'ok' => true ] );
}

/* ------------------------------------------------------------------ */
/* Admin: request screen                                               */
/* ------------------------------------------------------------------ */
add_action(
	'add_meta_boxes_' . REQUEST_CPT,
	function ( \WP_Post $post ): void {
		remove_meta_box( 'submitdiv', REQUEST_CPT, 'side' );
		add_meta_box( 'px_request', __( 'Message', 'prexies-galleries' ), __NAMESPACE__ . '\\render_request_box', REQUEST_CPT, 'normal', 'high' );
		add_meta_box( 'px_request_status', __( 'Status', 'prexies-galleries' ), __NAMESPACE__ . '\\render_request_status', REQUEST_CPT, 'side', 'high' );
		if ( 'removal' === get_post_meta( $post->ID, '_px_topic', true ) ) {
			add_meta_box( 'px_request_photos', __( 'Matching photos', 'prexies-galleries' ), __NAMESPACE__ . '\\render_request_photos', REQUEST_CPT, 'normal', 'high' );
		}
	}
);

function request_meta( int $id ): array {
	$out = [];
	foreach ( REQUEST_FIELDS as $field ) {
		$out[ $field ] = (string) get_post_meta( $id, '_px_' . $field, true );
	}
	return $out;
}

function render_request_box( \WP_Post $post ): void {
	$m      = request_meta( $post->ID );
	$labels = [ 'name' => 'Name', 'email' => 'Email', 'role' => 'Role', 'team' => 'Team / grad year', 'gallery' => 'Gallery', 'filename' => 'Filename(s)', 'sport' => 'Sport', 'date' => 'Date(s)' ];
	echo '<table class="form-table" role="presentation"><tbody>';
	printf( '<tr><th>%s</th><td><strong>%s</strong></td></tr>', esc_html__( 'Topic', 'prexies-galleries' ), esc_html( REQUEST_TOPICS[ $m['topic'] ] ?? $m['topic'] ) );
	foreach ( $labels as $k => $label ) {
		if ( '' === $m[ $k ] ) {
			continue;
		}
		$value = 'email' === $k ? sprintf( '<a href="mailto:%1$s">%1$s</a>', esc_attr( $m[ $k ] ) ) : esc_html( $m[ $k ] );
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $label ), $value ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Received', 'prexies-galleries' ), esc_html( get_the_date( 'M j, Y g:i a', $post ) ) );
	echo '</tbody></table>';
	printf( '<div style="white-space:pre-wrap;background:#f6f7f7;padding:14px;border-radius:4px;font-size:14px">%s</div>', esc_html( $m['message'] ) );
	if ( $m['email'] ) {
		printf(
			'<p><a class="button button-primary" href="%s">%s</a></p>',
			esc_url( 'mailto:' . $m['email'] . '?subject=' . rawurlencode( 'Re: ' . get_the_title( $post ) ) ),
			esc_html__( 'Reply by email', 'prexies-galleries' )
		);
	}
}

function render_request_status( \WP_Post $post ): void {
	$done = 'px_done' === $post->post_status;
	$url  = wp_nonce_url( admin_url( 'admin-post.php?action=prexies_request_status&id=' . $post->ID . '&to=' . ( $done ? 'new' : 'done' ) ), 'prexies_request_' . $post->ID );
	printf( '<p><strong>%s</strong></p>', $done ? esc_html__( 'Done', 'prexies-galleries' ) : esc_html__( 'New', 'prexies-galleries' ) );
	printf( '<p><a class="button %s" href="%s">%s</a></p>', $done ? '' : 'button-primary', esc_url( $url ), $done ? esc_html__( 'Reopen', 'prexies-galleries' ) : esc_html__( 'Mark done', 'prexies-galleries' ) );
	printf( '<p><a class="submitdelete" href="%s">%s</a></p>', esc_url( get_delete_post_link( $post->ID ) ), esc_html__( 'Move to Trash', 'prexies-galleries' ) );
}

add_action(
	'admin_post_prexies_request_status',
	function (): void {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'prexies_request_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) || REQUEST_CPT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		$to = 'done' === ( $_GET['to'] ?? '' ) ? 'px_done' : 'publish';
		wp_update_post( [ 'ID' => $id, 'post_status' => $to ] );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
);

/** Find the gallery a removal request points at: a gallery URL, slug or title. */
function request_gallery( string $text ): int {
	$text = trim( $text );
	if ( '' === $text ) {
		return 0;
	}
	if ( preg_match( '#/galleries/([a-z0-9-]+)#i', $text, $m ) || preg_match( '/^[a-z0-9-]+$/', $text, $m ) ) {
		$p = get_page_by_path( $m[1] ?? $m[0], OBJECT, CPT );
		if ( $p ) {
			return $p->ID;
		}
	}
	$found = get_posts( [ 'post_type' => CPT, 'post_status' => 'any', 's' => $text, 'posts_per_page' => 1, 'fields' => 'ids' ] );
	return $found ? (int) $found[0] : 0;
}

/**
 * Photos in that gallery matching the filename text. Accepts full names ("012, Senior Night_LP_0424.jpg"),
 * camera numbers ("0424") or gallery positions ("012"), comma or newline separated.
 */
function request_photos( int $gallery, string $filenames ): array {
	$ids    = gallery_photo_ids( $gallery, true );
	$tokens = array_filter( array_map( 'trim', preg_split( '/[\n,;]+/', $filenames ) ) );
	if ( ! $tokens ) {
		return [];
	}
	$out = [];
	foreach ( $ids as $i => $id ) {
		$name = strtolower( source_name( $id ) );
		$pos  = str_pad( (string) ( $i + 1 ), 3, '0', STR_PAD_LEFT );
		foreach ( $tokens as $t ) {
			$t = strtolower( preg_replace( '/\.jpe?g$/i', '', $t ) );
			if ( '' === $t ) {
				continue;
			}
			if ( str_contains( $name, $t ) || ( ctype_digit( $t ) && ( str_pad( $t, 3, '0', STR_PAD_LEFT ) === $pos || str_contains( $name, '_' . str_pad( $t, 4, '0', STR_PAD_LEFT ) ) ) ) ) {
				$out[] = $id;
				break;
			}
		}
	}
	return $out;
}

function render_request_photos( \WP_Post $post ): void {
	$m       = request_meta( $post->ID );
	$gallery = request_gallery( $m['gallery'] );
	if ( ! $gallery ) {
		echo '<p>' . esc_html__( 'No gallery matched. Open the gallery and hide the photo from its Photos panel.', 'prexies-galleries' ) . '</p>';
		return;
	}
	printf(
		'<p>%s <a href="%s">%s</a></p>',
		esc_html__( 'Gallery:', 'prexies-galleries' ),
		esc_url( get_edit_post_link( $gallery ) ),
		esc_html( get_the_title( $gallery ) )
	);
	$photos = request_photos( $gallery, $m['filename'] );
	if ( ! $photos ) {
		echo '<p>' . esc_html__( 'No photos matched the filename. Open the gallery to find it.', 'prexies-galleries' ) . '</p>';
		return;
	}
	echo '<ul class="pxg-grid" data-px-request>';
	foreach ( $photos as $id ) {
		$c = photo_card_data( $id );
		printf(
			'<li class="pxg-card%1$s" data-id="%2$d"><div class="pxg-card__img"><img src="%3$s" alt=""></div><div class="pxg-card__name">%4$s</div><div class="pxg-card__actions"><button type="button" class="button %5$s" data-px-hide="%6$s">%7$s</button></div></li>',
			$c['hidden'] ? ' is-hidden' : '',
			(int) $id,
			esc_url( $c['thumb'] ),
			esc_html( $c['file'] ),
			$c['hidden'] ? '' : 'button-primary',
			$c['hidden'] ? 'show' : 'hide',
			$c['hidden'] ? esc_html__( 'Hidden: show again', 'prexies-galleries' ) : esc_html__( 'Hide this photo', 'prexies-galleries' )
		);
	}
	echo '</ul>';
	?>
	<script>
	document.querySelector('[data-px-request]').addEventListener('click', async (e) => {
		const b = e.target.closest('[data-px-hide]');
		if (!b) return;
		b.disabled = true;
		const body = new FormData();
		body.append('action', 'prexies_photo');
		body.append('_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( NONCE ) ); ?>);
		body.append('do', b.dataset.pxHide);
		body.append('id', b.closest('[data-id]').dataset.id);
		const r = await fetch(ajaxurl, { method: 'POST', body, credentials: 'same-origin' }).then((x) => x.json()).catch(() => null);
		if (r && r.success) location.reload(); else { b.disabled = false; alert('Could not update the photo.'); }
	});
	</script>
	<?php
}

/* List table: topic and status columns, "New" count in the menu. */
add_filter(
	'manage_' . REQUEST_CPT . '_posts_columns',
	fn( $cols ) => [ 'cb' => $cols['cb'], 'title' => __( 'Request', 'prexies-galleries' ), 'px_topic' => __( 'Topic', 'prexies-galleries' ), 'px_status' => __( 'Status', 'prexies-galleries' ), 'date' => $cols['date'] ]
);
add_action(
	'manage_' . REQUEST_CPT . '_posts_custom_column',
	function ( string $col, int $id ): void {
		if ( 'px_topic' === $col ) {
			$t = get_post_meta( $id, '_px_topic', true );
			echo esc_html( REQUEST_TOPICS[ $t ] ?? $t );
		} elseif ( 'px_status' === $col ) {
			echo 'px_done' === get_post_status( $id ) ? esc_html__( 'Done', 'prexies-galleries' ) : '<strong>' . esc_html__( 'New', 'prexies-galleries' ) . '</strong>';
		}
	},
	10,
	2
);
add_action(
	'admin_menu',
	function (): void {
		global $submenu;
		$parent = 'edit.php?post_type=' . CPT;
		$new    = (int) ( wp_count_posts( REQUEST_CPT )->publish ?? 0 );
		if ( $new && isset( $submenu[ $parent ] ) ) {
			foreach ( $submenu[ $parent ] as &$item ) {
				if ( 'edit.php?post_type=' . REQUEST_CPT === $item[2] ) {
					$item[0] .= ' <span class="awaiting-mod">' . $new . '</span>';
				}
			}
		}
	},
	99
);
/* Admin CSS for the matching-photos grid. */
add_action(
	'admin_enqueue_scripts',
	function (): void {
		$s = get_current_screen();
		if ( $s && REQUEST_CPT === $s->post_type ) {
			wp_enqueue_style( 'prexies-admin', PREXIES_GALLERIES_URL . 'assets/admin.css', [], VERSION );
		}
	}
);
