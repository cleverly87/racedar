<?php
/**
 * Local legends: athlete cards, searched and paged on the server (24 a page).
 * Address keys: q (name, club or event), clubid, pg. "clubid" rather than "club", which WordPress uses itself.
 */
defined( 'ABSPATH' ) || exit;
get_header();

// phpcs:disable WordPress.Security.NonceVerification -- read-only filters
$finalap_q    = mb_substr( sanitize_text_field( wp_unslash( is_scalar( $_GET['q'] ?? '' ) ? ( $_GET['q'] ?? '' ) : '' ) ), 0, 100 );
$finalap_club = absint( $_GET['clubid'] ?? 0 );
$finalap_page = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$finalap_args  = finalap_athlete_args( array( 'q' => $finalap_q, 'club' => $finalap_club, 'page' => $finalap_page, 'per_page' => 24 ) );
$finalap_found = finalap_find_athletes( $finalap_args );
$finalap_clubs = finalap_clubs_with_athletes();
$finalap_base  = get_post_type_archive_link( 'athlete' ) ?: home_url( '/legends/' );
$finalap_link  = fn( $n ) => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'q' => $finalap_args['q'], 'clubid' => $finalap_args['club'] ?: '', 'pg' => $n > 1 ? $n : '' ) ) ), $finalap_base );
$finalap_corr  = get_page_by_path( 'corrections' );
?>
<section class="page-hero">
	<div class="wrap">
		<h1>Know your local legends</h1>
		<p>Who's who among senior club runners, by club and region. Every profile uses public results only, and track and road bests are shown for 5km and 10km.</p>
	</div>
</section>
<div class="wrap">
	<form class="rd-card filters" role="search" method="get" action="<?php echo esc_url( $finalap_base ); ?>" data-autosubmit>
		<div class="field" style="flex:1 1 260px">
			<label for="rd-legend-q">Search</label>
			<input type="search" id="rd-legend-q" name="q" value="<?php echo esc_attr( $finalap_args['q'] ); ?>" placeholder="Name, club or event">
		</div>
		<?php if ( $finalap_clubs ) : ?>
			<div class="field">
				<label for="rd-legend-club">Club</label>
				<select id="rd-legend-club" name="clubid">
					<option value="">All clubs</option>
					<?php foreach ( $finalap_clubs as $cid => $cname ) : ?>
						<option value="<?php echo (int) $cid; ?>"<?php selected( $finalap_args['club'], $cid ); ?>><?php echo esc_html( $cname ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
		<div class="filters__actions">
			<button type="submit" class="rd-btn rd-btn--dark">Search</button>
			<?php if ( $finalap_args['q'] || $finalap_args['club'] ) : ?><a class="link-btn" href="<?php echo esc_url( $finalap_base ); ?>">Clear</a><?php endif; ?>
		</div>
	</form>

	<p style="margin-top:20px"><strong><?php echo esc_html( number_format_i18n( $finalap_found['total'] ) ); ?></strong> <?php echo esc_html( _n( 'athlete', 'athletes', $finalap_found['total'], 'finalap' ) ); ?><?php if ( $finalap_found['pages'] > 1 ) : ?> · page <?php echo (int) $finalap_args['page']; ?> of <?php echo (int) $finalap_found['pages']; ?><?php endif; ?></p>
	<div class="athletes" id="rd-athletes">
		<?php
		foreach ( $finalap_found['ids'] as $finalap_id ) {
			echo finalap_athlete_card( finalap_athlete_data( get_post( $finalap_id ) ) ); // phpcs:ignore -- escaped inside
		}
		if ( ! $finalap_found['ids'] ) {
			echo '<p class="empty">' . esc_html( $finalap_args['q'] || $finalap_args['club'] ? 'No athletes match that search.' : 'Profiles are on their way.' ) . '</p>';
		}
		?>
	</div>
	<?php echo finalap_pager( $finalap_args['page'], $finalap_found['pages'], $finalap_link, 'Athlete list pages' ); // phpcs:ignore -- escaped inside ?>

	<div class="grid" style="margin-top:32px">
		<div class="rd-card" style="background:var(--orange-soft);border:0">
			<h2 style="font-size:18px">Spot something wrong?</h2>
			<p style="color:var(--ink-2)">Ask us to correct or remove a profile. Your request comes straight to us by email and isn't stored on the site.</p>
			<?php if ( $finalap_corr ) : ?><a class="rd-btn rd-btn--dark" href="<?php echo esc_url( get_permalink( $finalap_corr ) ); ?>">Request a correction or removal</a><?php endif; ?>
		</div>
		<div class="rd-card">
			<h2 style="font-size:18px">How profiles work</h2>
			<p style="color:var(--ink-2)">Senior athletes only, listed with their agreement. Every profile is built from public results and rankings. We hold no private details: no dates of birth, addresses or contact information.</p>
		</div>
	</div>
</div>
<?php
get_footer();
