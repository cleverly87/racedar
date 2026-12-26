<?php
/**
 * Local legends: athlete cards, searched and paged on the server (24 a page).
 * Address keys: q (name, club or event), clubid, pg. "clubid" rather than "club", which WordPress uses itself.
 */
defined( 'ABSPATH' ) || exit;
get_header();

// phpcs:disable WordPress.Security.NonceVerification -- read-only filters
$racedar_q    = mb_substr( sanitize_text_field( wp_unslash( is_scalar( $_GET['q'] ?? '' ) ? ( $_GET['q'] ?? '' ) : '' ) ), 0, 100 );
$racedar_club = absint( $_GET['clubid'] ?? 0 );
$racedar_page = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$racedar_args  = racedar_athlete_args( array( 'q' => $racedar_q, 'club' => $racedar_club, 'page' => $racedar_page, 'per_page' => 24 ) );
$racedar_found = racedar_find_athletes( $racedar_args );
$racedar_clubs = racedar_clubs_with_athletes();
$racedar_base  = get_post_type_archive_link( 'athlete' ) ?: home_url( '/legends/' );
$racedar_link  = fn( $n ) => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'q' => $racedar_args['q'], 'clubid' => $racedar_args['club'] ?: '', 'pg' => $n > 1 ? $n : '' ) ) ), $racedar_base );
$racedar_corr  = get_page_by_path( 'corrections' );
?>
<section class="page-hero">
	<div class="wrap">
		<h1>Know your local legends</h1>
		<p>Who's who among senior club runners, by club and region. Every profile uses public results only, and track and road bests are shown for 5km and 10km.</p>
	</div>
</section>
<div class="wrap">
	<form class="rd-card filters" role="search" method="get" action="<?php echo esc_url( $racedar_base ); ?>" data-autosubmit>
		<div class="field" style="flex:1 1 260px">
			<label for="rd-legend-q">Search</label>
			<input type="search" id="rd-legend-q" name="q" value="<?php echo esc_attr( $racedar_args['q'] ); ?>" placeholder="Name, club or event">
		</div>
		<?php if ( $racedar_clubs ) : ?>
			<div class="field">
				<label for="rd-legend-club">Club</label>
				<select id="rd-legend-club" name="clubid">
					<option value="">All clubs</option>
					<?php foreach ( $racedar_clubs as $cid => $cname ) : ?>
						<option value="<?php echo (int) $cid; ?>"<?php selected( $racedar_args['club'], $cid ); ?>><?php echo esc_html( $cname ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
		<div class="filters__actions">
			<button type="submit" class="rd-btn rd-btn--dark">Search</button>
			<?php if ( $racedar_args['q'] || $racedar_args['club'] ) : ?><a class="link-btn" href="<?php echo esc_url( $racedar_base ); ?>">Clear</a><?php endif; ?>
		</div>
	</form>

	<p style="margin-top:20px"><strong><?php echo esc_html( number_format_i18n( $racedar_found['total'] ) ); ?></strong> <?php echo esc_html( _n( 'athlete', 'athletes', $racedar_found['total'], 'racedar' ) ); ?><?php if ( $racedar_found['pages'] > 1 ) : ?> · page <?php echo (int) $racedar_args['page']; ?> of <?php echo (int) $racedar_found['pages']; ?><?php endif; ?></p>
	<div class="athletes" id="rd-athletes">
		<?php
		foreach ( $racedar_found['ids'] as $racedar_id ) {
			echo racedar_athlete_card( racedar_athlete_data( get_post( $racedar_id ) ) ); // phpcs:ignore -- escaped inside
		}
		if ( ! $racedar_found['ids'] ) {
			echo '<p class="empty">' . esc_html( $racedar_args['q'] || $racedar_args['club'] ? 'No athletes match that search.' : 'Profiles are on their way.' ) . '</p>';
		}
		?>
	</div>
	<?php echo racedar_pager( $racedar_args['page'], $racedar_found['pages'], $racedar_link, 'Athlete list pages' ); // phpcs:ignore -- escaped inside ?>

	<div class="grid" style="margin-top:32px">
		<div class="rd-card" style="background:var(--orange-soft);border:0">
			<h2 style="font-size:18px">Spot something wrong?</h2>
			<p style="color:var(--ink-2)">Ask us to correct or remove a profile. Your request comes straight to us by email and isn't stored on the site.</p>
			<?php if ( $racedar_corr ) : ?><a class="rd-btn rd-btn--dark" href="<?php echo esc_url( get_permalink( $racedar_corr ) ); ?>">Request a correction or removal</a><?php endif; ?>
		</div>
		<div class="rd-card">
			<h2 style="font-size:18px">How profiles work</h2>
			<p style="color:var(--ink-2)">Senior athletes only, listed with their agreement. Every profile is built from public results and rankings. We hold no private details: no dates of birth, addresses or contact information.</p>
		</div>
	</div>
</div>
<?php
get_footer();
