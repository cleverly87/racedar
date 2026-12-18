<?php
/**
 * Pro races: elite races kept separate from the main calendar.
 * A race appears here when "Pro / elite race" is ticked on it. Any country: set Country on the race.
 */
defined( 'ABSPATH' ) || exit;
get_header();

$racedar_all = array_map( 'racedar_race_data', get_posts( array(
	'post_type'      => 'race',
	'post_status'    => 'publish',
	'posts_per_page' => 200,
	'meta_query'     => array(
		array( 'key' => 'rd_sort_date', 'value' => gmdate( 'Y-m-d', strtotime( '-1 day' ) ), 'compare' => '>=' ),
		racedar_pro_meta_query( true ),
	),
	'meta_key'       => 'rd_sort_date',
	'orderby'        => 'meta_value',
	'order'          => 'ASC',
) ) );

// Filters (plain links/form, no script needed). Countries come from the races themselves; empty = UK.
$racedar_country_of = fn( $r ) => $r['country'] ?: 'United Kingdom';
$racedar_countries  = array_unique( array_map( $racedar_country_of, $racedar_all ) );
sort( $racedar_countries );
$racedar_types_used = array_values( array_unique( array_filter( wp_list_pluck( $racedar_all, 'type' ) ) ) );
sort( $racedar_types_used );
// phpcs:disable WordPress.Security.NonceVerification -- read-only filters
$racedar_f_country = sanitize_text_field( wp_unslash( $_GET['country'] ?? '' ) );
$racedar_f_type    = sanitize_text_field( wp_unslash( $_GET['type'] ?? '' ) );
// phpcs:enable
$racedar_pro = array_values( array_filter( $racedar_all, fn( $r ) =>
	( ! $racedar_f_country || $racedar_country_of( $r ) === $racedar_f_country ) && ( ! $racedar_f_type || $r['type'] === $racedar_f_type ) ) );
?>
<section class="pro-hero">
	<div class="wrap">
		<p class="hero__kicker">Pro races</p>
		<h1><?php the_title(); ?></h1>
		<?php while ( have_posts() ) : the_post(); ?>
			<div class="entry-content"><?php the_content(); ?></div>
		<?php endwhile; ?>
	</div>
</section>

<div class="wrap">
	<form class="rd-card filters" method="get" style="margin-top:24px">
		<div class="field">
			<label for="rd-pro-country">Country</label>
			<select id="rd-pro-country" name="country">
				<option value="">All countries</option>
				<?php foreach ( $racedar_countries as $c ) : ?><option<?php selected( $racedar_f_country, $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
			</select>
		</div>
		<div class="field">
			<label for="rd-pro-type">Race type</label>
			<select id="rd-pro-type" name="type">
				<option value="">All types</option>
				<?php foreach ( $racedar_types_used as $t ) : ?><option<?php selected( $racedar_f_type, $t ); ?>><?php echo esc_html( $t ); ?></option><?php endforeach; ?>
			</select>
		</div>
		<button type="submit" class="rd-btn rd-btn--dark" style="align-self:flex-end">Show races</button>
	</form>
	<div class="pro-list">
		<?php foreach ( $racedar_pro as $r ) :
			list( $mon, $day ) = racedar_date_parts( $r );
			$elite = racedar_go_url( $r['id'], 'elite' );
			$route = racedar_elite_route_label( $r['id'] );
			?>
			<article class="rd-card pro-race">
				<div class="race-mini__date" aria-label="<?php echo esc_attr( $r['date'] ? wp_date( 'j F Y', strtotime( $r['date'] ) ) : 'Date to be confirmed' ); ?>"><small><?php echo esc_html( $mon ); ?></small><b><?php echo esc_html( $day ); ?></b></div>
				<div>
					<?php if ( $r['pro_series'] ) : ?><span class="rd-chip rd-chip--pro"><?php echo esc_html( $r['pro_series'] ); ?></span><?php endif; ?>
					<?php if ( $r['type'] ) : ?><span class="<?php echo esc_attr( racedar_type_class( $r['type'] ) ); ?>"><?php echo esc_html( $r['type'] ); ?></span><?php endif; ?>
					<h2><a href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a></h2>
					<div class="race-row__meta"><?php echo esc_html( implode( ' · ', array_filter( array( $r['place'], $racedar_country_of( $r ), $r['distance'], $r['date_note'] ) ) ) ); ?></div>
					<div class="race-row__meta"><strong>Elite entry:</strong> <?php echo esc_html( $route ); ?></div>
				</div>
				<div class="tag-row">
					<?php if ( $elite ) : ?><a class="rd-btn rd-btn--dark" href="<?php echo esc_url( $elite ); ?>" target="_blank" rel="nofollow noopener">Elite entry page</a><?php endif; ?>
					<a class="rd-btn rd-btn--primary" href="<?php echo esc_url( add_query_arg( 'race', (int) $r['id'] ) . '#enquire' ); ?>">Ask us</a>
					<a class="rd-btn" href="<?php echo esc_url( $r['url'] ); ?>">Race page</a>
				</div>
			</article>
		<?php endforeach; ?>
		<?php if ( ! $racedar_pro ) : ?><p class="empty"><?php echo $racedar_all ? 'No pro races match those filters.' : 'No pro races listed yet.'; ?></p><?php endif; ?>
	</div>

	<section class="rd-card" id="enquire" style="margin-bottom:48px">
		<h2>Ask about elite entry</h2>
		<p class="muted">Racing at elite level? Tell us which race and a bit about you, and we'll find out how entry works and who to contact, then reply by email.</p>
		<?php echo do_shortcode( '[racedar_elite_enquiry]' ); ?>
	</section>
</div>
<?php
get_footer();
