<?php
/**
 * Footer, then any after-footer parts (e.g. the gallery lightbox).
 */
defined( 'ABSPATH' ) || exit;
?>

	<footer class="footer">
		<div class="footer__top">
			<div class="footer__col">
				<svg class="footer__crest"><use href="#crest"/></svg>
				<p><?php esc_html_e( 'Game-day photos of every Prexies team.', 'little-prexies' ); ?><br><?php esc_html_e( 'Every sport, every season, all in one place.', 'little-prexies' ); ?></p>
			</div>
			<div class="footer__col">
				<h4><?php esc_html_e( 'Explore', 'little-prexies' ); ?></h4>
				<a href="<?php echo esc_url( lp_url( 'sports' ) ); ?>"><?php esc_html_e( 'Sports', 'little-prexies' ); ?></a><a href="<?php echo esc_url( lp_url( 'galleries' ) ); ?>"><?php esc_html_e( 'Galleries', 'little-prexies' ); ?></a><a href="<?php echo esc_url( lp_url( 'downloads' ) ); ?>"><?php esc_html_e( 'Downloads', 'little-prexies' ); ?></a><a href="<?php echo esc_url( lp_url( 'how' ) ); ?>"><?php esc_html_e( 'How it works', 'little-prexies' ); ?></a>
			</div>
			<div class="footer__col">
				<h4><?php esc_html_e( 'Help', 'little-prexies' ); ?></h4>
				<a href="<?php echo esc_url( lp_url( 'contact' ) ); ?>"><?php esc_html_e( 'Contact', 'little-prexies' ); ?></a><a href="<?php echo esc_url( lp_url( 'contact' ) ); ?>?topic=removal#message"><?php esc_html_e( 'Photo removal request', 'little-prexies' ); ?></a><a href="<?php echo esc_url( lp_url( 'downloads' ) ); ?>"><?php esc_html_e( 'Usage &amp; licensing', 'little-prexies' ); ?></a><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Log in', 'little-prexies' ); ?></a>
			</div>
			<div class="footer__col">
				<h4><?php esc_html_e( 'Follow', 'little-prexies' ); ?></h4>
				<a href="#">Instagram</a><a href="#">Facebook</a><a href="#">X / Twitter</a>
			</div>
		</div>
		<div class="footer__bottom">
			<span>© <span data-year><?php echo esc_html( wp_date( 'Y' ) ); ?></span> Little Prexies</span>
			<span><?php esc_html_e( 'Every Prexies team, every season.', 'little-prexies' ); ?></span>
		</div>
	</footer>

<?php lp_part( 'post' ); ?>
<?php wp_footer(); ?>
</body>
</html>
