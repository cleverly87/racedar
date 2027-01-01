<?php
defined( 'ABSPATH' ) || exit;
get_header();
?>
<div class="wrap" style="padding-top:40px">
	<?php if ( have_posts() ) : ?>
		<?php while ( have_posts() ) : the_post(); ?>
			<article <?php post_class( 'entry-content' ); ?> style="margin-bottom:40px">
				<?php if ( is_singular() ) : ?>
					<h1 style="font-size:clamp(30px,5vw,44px);margin-bottom:20px"><?php the_title(); ?></h1>
					<?php the_content(); ?>
				<?php else : ?>
					<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					<?php the_excerpt(); ?>
				<?php endif; ?>
			</article>
		<?php endwhile; ?>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<h1>Nothing here</h1>
		<p>Try <a href="<?php echo esc_url( home_url( '/races/' ) ); ?>">finding a race</a> instead.</p>
	<?php endif; ?>
</div>
<?php
get_footer();
