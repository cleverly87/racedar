<?php
defined( 'ABSPATH' ) || exit;
get_header();
while ( have_posts() ) :
	the_post();
	$a = finalap_athlete_data( get_post() );
	?>
	<div class="wrap" style="padding-top:28px;max-width:760px">
		<nav aria-label="Breadcrumb" class="muted" style="font-size:14px;margin-bottom:20px">
			<a href="<?php echo esc_url( get_post_type_archive_link( 'athlete' ) ); ?>">Local legends</a> › <?php the_title(); ?>
		</nav>
		<?php echo finalap_athlete_card( $a, 'h1', false ); // phpcs:ignore -- escaped inside ?>
		<?php if ( get_the_content() ) : ?><div class="rd-card entry-content" style="margin-top:16px"><?php the_content(); ?></div><?php endif; ?>
		<?php $po10 = get_post_meta( get_the_ID(), 'rd_po10_url', true ); $checked = get_post_meta( get_the_ID(), 'rd_checked_on', true ); ?>
		<p class="muted" style="margin-top:16px">
			<?php if ( $checked ) : ?>Figures checked <?php echo esc_html( wp_date( 'j M Y', strtotime( $checked ) ) ); ?>.<?php endif; ?>
			<?php if ( $po10 ) : ?> <a href="<?php echo esc_url( $po10 ); ?>" target="_blank" rel="noopener">Source profile</a>.<?php endif; ?>
			<?php $corr = get_page_by_path( 'corrections' ); if ( $corr ) : ?> <a href="<?php echo esc_url( add_query_arg( 'athlete', get_the_ID(), get_permalink( $corr ) ) ); ?>">Request a correction or removal</a>.<?php endif; ?>
		</p>
	</div>
	<?php
endwhile;
get_footer();
