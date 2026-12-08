<?php
/**
 * Homepage hero photos: pick photos for the home page's spinning ring, like picking a gallery cover.
 *
 * Mark photos from a gallery's Photos panel ("Add to homepage", or the bulk action). Galleries →
 * Homepage lists them. The ring shows the marked photos (newest marked first, up to HERO_MAX);
 * with fewer than HERO_MIN marked, it's topped up with the latest gallery covers.
 * Hidden photos and photos in unpublished galleries are skipped.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const HERO_META = '_px_hero'; // time the photo was added to the homepage
const HERO_MAX  = 24;
const HERO_MIN  = 6;  // the ring needs at least this many

function is_hero_photo( int $id ): bool {
	return (bool) get_post_meta( $id, HERO_META, true );
}

function set_hero_photo( int $id, bool $on ): void {
	if ( $on ) {
		if ( ! is_hero_photo( $id ) ) {
			update_post_meta( $id, HERO_META, time() );
		}
	} else {
		delete_post_meta( $id, HERO_META );
	}
	bust_cache();
}

/** Marked photo IDs, newest marked first. $public: only photos visitors can see. */
function hero_photo_ids( bool $public = true ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT a.ID FROM {$wpdb->posts} a
			JOIN {$wpdb->postmeta} m ON m.post_id = a.ID AND m.meta_key = %s
			JOIN {$wpdb->posts} g ON g.ID = a.post_parent AND g.post_type = %s
			WHERE a.post_type = 'attachment'" . ( $public ? " AND g.post_status = 'publish'" : '' ) . '
			ORDER BY CAST(m.meta_value AS UNSIGNED) DESC, a.ID DESC',
			HERO_META,
			CPT
		)
	);
	$ids = array_map( 'intval', $ids );
	if ( $public ) {
		$ids = array_values( array_filter( $ids, fn( $id ) => ! get_post_meta( $id, '_prexies_hidden', true ) ) );
	}
	return $ids;
}

/**
 * The photos for the homepage ring as image refs: the marked ones, topped up with the latest
 * gallery covers when there are fewer than HERO_MIN.
 */
function hero_photos( array $galleries ): array {
	$key    = 'prexies_hero_' . get_option( 'prexies_cache_v', '0' );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$refs = array_values( array_filter( array_map( __NAMESPACE__ . '\\image_ref', array_slice( hero_photo_ids(), 0, HERO_MAX ) ) ) );
	if ( count( $refs ) < HERO_MIN ) {
		$seen = array_column( $refs, 'grid' );
		foreach ( $galleries as $g ) {
			if ( count( $refs ) >= 14 ) {
				break;
			}
			if ( ! empty( $g['img'] ) && ! in_array( $g['img']['grid'], $seen, true ) ) {
				$refs[] = $g['img'];
				$seen[] = $g['img']['grid'];
			}
		}
	}
	set_transient( $key, $refs, DAY_IN_SECONDS );
	return $refs;
}

/* ------------------------------------------------------------------ */
/* Admin: Galleries → Homepage                                         */
/* ------------------------------------------------------------------ */
add_action(
	'admin_menu',
	function (): void {
		add_submenu_page( 'edit.php?post_type=' . CPT, __( 'Homepage hero photos', 'prexies-galleries' ), __( 'Homepage', 'prexies-galleries' ), 'edit_posts', 'prexies-hero', __NAMESPACE__ . '\\render_hero_page' );
	}
);

function render_hero_page(): void {
	$ids     = hero_photo_ids( false );
	$visible = hero_photo_ids();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Homepage hero photos', 'prexies-galleries' ); ?></h1>
		<p style="max-width:70ch">
			<?php
			printf(
				/* translators: 1: max photos, 2: min photos */
				esc_html__( 'These photos spin in the ring at the top of the home page. Add photos from a gallery\'s Photos panel: "Add to homepage" on a photo, or select several and use the bulk button. The newest %1$d are shown. With fewer than %2$d, the ring is filled out with the latest gallery covers.', 'prexies-galleries' ),
				(int) HERO_MAX,
				(int) HERO_MIN
			);
			?>
		</p>
		<p><strong>
			<?php
			printf(
				/* translators: 1: photos on the home page, 2: photos marked */
				esc_html__( 'Showing %1$d of %2$d marked photos.', 'prexies-galleries' ),
				min( count( $visible ), HERO_MAX ),
				count( $ids )
			);
			?>
		</strong>
		<?php if ( count( $ids ) > count( $visible ) ) : ?>
			<?php esc_html_e( 'Photos that are hidden or in unpublished galleries are skipped.', 'prexies-galleries' ); ?>
		<?php endif; ?>
		</p>
		<?php if ( ! $ids ) : ?>
			<p><em><?php esc_html_e( 'No photos marked yet: the home page is using the latest gallery covers.', 'prexies-galleries' ); ?></em></p>
		<?php else : ?>
			<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin-top:16px">
				<?php
				$n = 0;
				foreach ( $ids as $id ) :
					$shown   = in_array( $id, $visible, true ) && ++$n <= HERO_MAX;
					$gallery = attachment_gallery_id( $id );
					$remove  = wp_nonce_url( admin_url( 'admin-post.php?action=prexies_hero_remove&id=' . $id ), 'prexies_hero_' . $id );
					?>
					<li style="margin:0;background:#fff;border:1px solid #dcdcde;padding:6px;<?php echo $shown ? '' : 'opacity:.5'; ?>">
						<?php echo wp_get_attachment_image( $id, 'thumbnail', false, [ 'style' => 'width:100%;height:auto;aspect-ratio:1;object-fit:cover;display:block' ] ); ?>
						<div style="font-size:12px;margin-top:6px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
							<a href="<?php echo esc_url( get_edit_post_link( $gallery ) ); ?>"><?php echo esc_html( get_the_title( $gallery ) ); ?></a>
						</div>
						<div style="font-size:12px;display:flex;justify-content:space-between;gap:6px">
							<span style="color:#646970"><?php echo $shown ? esc_html__( 'On the home page', 'prexies-galleries' ) : esc_html__( 'Not shown', 'prexies-galleries' ); ?></span>
							<a href="<?php echo esc_url( $remove ); ?>" style="color:#b32d2e"><?php esc_html_e( 'Remove', 'prexies-galleries' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

add_action(
	'admin_post_prexies_hero_remove',
	function (): void {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'prexies_hero_' . $id );
		$gallery = attachment_gallery_id( $id );
		if ( ! $gallery || ! current_user_can( 'edit_post', $gallery ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ), 403 );
		}
		set_hero_photo( $id, false );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . CPT . '&page=prexies-hero' ) );
		exit;
	}
);
