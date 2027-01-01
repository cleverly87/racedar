<?php
defined( 'ABSPATH' ) || exit;
get_header();
$races_url   = get_post_type_archive_link( 'race' ) ?: home_url( '/races/' );
$legends_url = get_post_type_archive_link( 'athlete' ) ?: home_url( '/legends/' );
?>
<section class="hero">
	<svg class="hero__lanes" viewBox="0 0 1440 520" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
		<path d="M760,560 C860,300 1080,170 1500,150" fill="none" stroke="#C2410C" stroke-width="56"/>
		<path d="M840,560 C930,350 1120,240 1500,228" fill="none" stroke="#B23A0B" stroke-width="56"/>
		<path d="M800,560 C896,325 1100,205 1500,189" fill="none" stroke="#FFFFFF" stroke-opacity="0.5" stroke-width="2"/>
		<path d="M880,560 C962,376 1140,276 1500,267" fill="none" stroke="#FFFFFF" stroke-opacity="0.5" stroke-width="2"/>
	</svg>
	<div class="wrap">
		<div class="hero__inner">
			<p class="hero__kicker">Now live in South Wales · rolling out across the UK</p>
			<h1>Find your next race.</h1>
			<p>Every road, track, cross country, trail, mountain and relay race in one place. See where it is, when it is and how fast last year's winners ran.</p>
			<div class="hero__ctas">
				<a class="rd-btn rd-btn--primary rd-btn--big" href="<?php echo esc_url( $races_url ); ?>">Browse all races →</a>
				<a class="rd-btn rd-btn--big" href="<?php echo esc_url( $legends_url ); ?>">Meet the local legends</a>
			</div>
		</div>
	</div>
</section>

<section class="section">
	<div class="wrap">
		<h2>What's on the site</h2>
		<p class="section__lead">Four things, all free.</p>
		<div class="grid">
			<?php
			$features = array(
				array( 'Race calendar', 'Every race, filtered by region, month and race type. Updated automatically every night.', 'Browse races', $races_url, '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>' ),
				array( 'Race map', 'Not sure where a race is? Every race is pinned on the map, with directions.', 'Open the map', $races_url . '#map', '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>' ),
				array( 'Past winning times', 'The top 5 from recent years for each race, so you know how fast it runs before you enter.', 'Find a race', $races_url, '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 2h6"/>' ),
				array( 'Local legends', "Who's who among club runners near you, with their best times and coaching or social links.", 'Meet them', $legends_url, '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4zM7 6H4a3 3 0 0 0 3 4M17 6h3a3 3 0 0 1-3 4"/>' ),
			);
			foreach ( $features as $f ) :
				?>
				<a class="rd-card feature" href="<?php echo esc_url( $f[3] ); ?>">
					<span class="feature__icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#C2410C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $f[4]; // phpcs:ignore -- static SVG ?></svg></span>
					<strong><?php echo esc_html( $f[0] ); ?></strong>
					<span><?php echo esc_html( $f[1] ); ?></span>
					<em><?php echo esc_html( $f[2] ); ?> →</em>
				</a>
			<?php endforeach; ?>
		</div>
	</div>
</section>

<section class="section" style="padding-top:0">
	<div class="wrap">
		<div class="section-head">
			<div>
				<h2>Next 3 races near you</h2>
				<div class="area-bar">
					<span class="area-chip" id="rd-area-label">Choose your area</span>
					<button type="button" class="link-btn" id="rd-use-location">Use my location</button>
					<label class="screen-reader-text" for="rd-area-select">Change area</label>
					<select id="rd-area-select" class="rd-pill" style="min-height:44px">
						<option value="">Change area…</option>
					</select>
				</div>
			</div>
			<a href="<?php echo esc_url( $races_url ); ?>" style="font-weight:700">All races →</a>
		</div>
		<div class="grid" id="rd-near" aria-live="polite">
			<p class="empty">Choose your area or use your location to see races near you.</p>
		</div>
	</div>
</section>

<section class="section" style="padding-top:0">
	<div class="wrap">
		<div class="fast-block">
			<div class="section-head">
				<div>
					<p class="hero__kicker" style="margin-bottom:8px">Fast fields</p>
					<h2>Next 3 big races</h2>
					<p>Races where last year's winner ran under 15 minutes for 5km, 30 minutes for 10km, 60 minutes for 10 miles or 70 minutes for the half marathon.</p>
				</div>
			</div>
			<div class="grid" id="rd-fast" aria-live="polite"><p>Loading…</p></div>
		</div>
	</div>
</section>

<section class="section" style="padding-top:0">
	<div class="wrap">
		<div class="callout">
			<div>
				<h2>Organising a race?</h2>
				<p>List it free and runners across the UK can find it. See how many runners we send your way, and invite senior athletes to your race.</p>
			</div>
			<div class="tag-row">
				<a class="rd-btn rd-btn--big" href="<?php echo esc_url( racedar_add_race_url() ); ?>">Add your race</a>
				<a class="rd-btn rd-btn--big rd-btn--ghost" href="<?php echo esc_url( racedar_page_url( 'race-organisers' ) . '#invite' ); ?>">Invite athletes</a>
			</div>
		</div>
	</div>
</section>
<?php
get_footer();
