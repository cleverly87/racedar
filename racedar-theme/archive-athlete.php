<?php
defined( 'ABSPATH' ) || exit;
get_header();
$racedar_athletes = array_map( 'racedar_athlete_data', get_posts( array( 'post_type' => 'athlete', 'post_status' => 'publish', 'posts_per_page' => 1000, 'orderby' => 'title', 'order' => 'ASC' ) ) );
$racedar_clubs    = array();
foreach ( $racedar_athletes as $a ) {
	if ( $a['club_id'] ) {
		$racedar_clubs[ $a['club_id'] ] = $a['club'];
	}
}
asort( $racedar_clubs );
$racedar_corr = get_page_by_path( 'corrections' );
?>
<section class="page-hero">
	<div class="wrap">
		<h1>Know your local legends</h1>
		<p>Who's who among senior club runners, by club and region. Every profile uses public results only, and track and road bests are shown for 5km and 10km.</p>
	</div>
</section>
<div class="wrap" style="padding-top:28px">
	<?php if ( $racedar_clubs ) : ?>
		<div class="pills" role="group" aria-label="Club">
			<button type="button" class="rd-pill" data-club="" aria-pressed="true">All clubs</button>
			<?php foreach ( $racedar_clubs as $cid => $cname ) : ?>
				<button type="button" class="rd-pill" data-club="<?php echo (int) $cid; ?>" aria-pressed="false"><?php echo esc_html( $cname ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<p style="margin-top:20px"><strong id="rd-athlete-count"><?php echo count( $racedar_athletes ); ?></strong> athletes shown</p>
	<div class="athletes" id="rd-athletes">
		<?php
		foreach ( $racedar_athletes as $a ) {
			echo racedar_athlete_card( $a ); // phpcs:ignore -- escaped inside
		}
		if ( ! $racedar_athletes ) {
			echo '<p class="empty">Profiles are on their way.</p>';
		}
		?>
	</div>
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
