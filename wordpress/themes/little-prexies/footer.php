<?php
/**
 * Footer, then any after-footer parts (e.g. the gallery lightbox).
 */
defined( 'ABSPATH' ) || exit;
?>

	<footer class="footer">
		<div class="footer__top">
			<div class="footer__col">
				<?php lp_footer_mark(); // Customize → Site Identity → Icon ?>
				<p><?php esc_html_e( 'Game-day photos of every Prexies team.', 'little-prexies' ); ?><br><?php esc_html_e( 'Every sport, every season, all in one place.', 'little-prexies' ); ?></p>
			</div>
			<?php
			// Appearance → Menus: "Footer: column 1–3" (heading = the menu's name)
			lp_footer_menu( 'footer-explore' );
			lp_footer_menu( 'footer-help' );
			lp_footer_menu( 'footer-follow' );
			?>
		</div>
		<div class="footer__bottom">
			<span>© <span data-year><?php echo esc_html( wp_date( 'Y' ) ); ?></span> Chris Crawford Photography<?php
			// Settings → Privacy page, once it's published.
			$lp_privacy = get_privacy_policy_url();
			if ( $lp_privacy ) {
				printf( ' · <a href="%s">%s</a>', esc_url( $lp_privacy ), esc_html__( 'Privacy', 'little-prexies' ) );
			}
			?></span>
			<span><?php esc_html_e( 'Not affiliated with Washington School District.', 'little-prexies' ); ?></span>
			<a class="footer__totop" href="#top"><?php esc_html_e( 'Back to top', 'little-prexies' ); ?> <svg aria-hidden="true"><use href="#arrow"/></svg></a>
		</div>
	</footer>

<?php lp_part( 'post' ); ?>
<?php wp_footer(); ?>
</body>
</html>
