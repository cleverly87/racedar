<?php defined( 'ABSPATH' ) || exit; ?>
</main>
<footer class="site-footer">
	<div class="wrap">
		<span>finalap · every race in one place</span>
		<span>Race data from organisers and governing-body listings. Always check the organiser's page before entering.
			<?php $privacy = get_page_by_path( 'privacy' ); if ( $privacy ) : ?> · <a href="<?php echo esc_url( get_permalink( $privacy ) ); ?>">Privacy</a><?php endif; ?>
			· <a href="<?php echo esc_url( finalap_page_url( 'race-organisers' ) ); ?>">Race organisers</a>
			<?php $corr = get_page_by_path( 'corrections' ); if ( $corr ) : ?> · <a href="<?php echo esc_url( get_permalink( $corr ) ); ?>">Corrections</a><?php endif; ?>
		</span>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
