<?php
/**
 * Any page (or post) you add in WP admin: the title as a page hero, then the editor content.
 * The designed pages (Sports, Downloads, …) have their own page-<slug>.php templates and skip this.
 */
defined( 'ABSPATH' ) || exit;

$GLOBALS['lp_page'] = 'page';
get_header();

while ( have_posts() ) :
	the_post();
	$lp_lede = has_excerpt() ? get_the_excerpt() : '';
	?>
	<main id="top">
		<section class="phero phero--page">
			<div class="phero__inner">
				<nav class="crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'little-prexies' ); ?>" data-hero-fade>
					<a href="<?php echo esc_url( lp_url( 'home' ) ); ?>"><?php esc_html_e( 'Home', 'little-prexies' ); ?></a>
					<?php foreach ( array_reverse( get_post_ancestors( get_the_ID() ) ) as $lp_parent ) : ?>
						<span>/</span><a href="<?php echo esc_url( get_permalink( $lp_parent ) ); ?>"><?php echo esc_html( get_the_title( $lp_parent ) ); ?></a>
					<?php endforeach; ?>
					<span>/</span><span aria-current="page"><?php the_title(); ?></span>
				</nav>
				<h1 class="phero__title">
					<span class="phero__line"><span data-hero-word><?php the_title(); ?></span></span>
				</h1>
				<?php if ( $lp_lede ) : ?>
					<div class="phero__foot">
						<p class="phero__lede" data-hero-fade><?php echo esc_html( $lp_lede ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</section>

		<article class="prose" data-prose>
			<?php
			the_content();
			wp_link_pages();
			?>
		</article>
	</main>
	<?php
endwhile;

get_footer();
