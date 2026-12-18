<?php
defined( 'ABSPATH' ) || exit;
get_header();

$racedar_posts = get_posts( array(
	'post_type'      => 'race',
	'post_status'    => 'publish',
	'posts_per_page' => 1000,
	'meta_query'     => array(
		array( 'key' => 'rd_sort_date', 'value' => gmdate( 'Y-m-d', strtotime( '-1 day' ) ), 'compare' => '>=' ),
		racedar_pro_meta_query( false ), // pro races have their own page
	),
	'meta_key'       => 'rd_sort_date',
	'orderby'        => 'meta_value',
	'order'          => 'ASC',
) );
$racedar_races = array_map( 'racedar_race_data', $racedar_posts );
// Featured listings first within their month.
usort( $racedar_races, function ( $a, $b ) {
	return array( $a['month'] ?? 13, $b['featured'] ? 1 : 0 ) <=> array( $b['month'] ?? 13, $a['featured'] ? 1 : 0 );
} );
$racedar_regions = get_terms( array( 'taxonomy' => 'region', 'hide_empty' => false ) );
$racedar_types   = get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) );
$racedar_month_names = array( 1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );
?>
<section class="page-hero">
	<div class="wrap">
		<p class="hero__kicker">Now live in South Wales · rolling out across the UK</p>
		<h1>Every UK race, in one place.</h1>
		<p>Road, track, cross country, trail, mountain and relays. Filter by region, month and race type, see where each one is on the map, and check past winning times before you enter.</p>
	</div>
</section>

<div class="wrap">
	<div class="rd-card filters" role="search">
		<div class="field">
			<label for="rd-region">Region</label>
			<select id="rd-region">
				<option value="">All of the UK</option>
				<?php foreach ( $racedar_regions as $t ) : if ( $t->parent ) { continue; } ?>
					<optgroup label="<?php echo esc_attr( $t->name ); ?>">
						<option value="<?php echo esc_attr( $t->slug ); ?>">All of <?php echo esc_html( $t->name ); ?></option>
						<?php foreach ( $racedar_regions as $c ) : if ( $c->parent !== $t->term_id ) { continue; } ?>
							<option value="<?php echo esc_attr( $c->slug ); ?>" data-parent="<?php echo esc_attr( $t->slug ); ?>"><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="field">
			<label for="rd-month">Month</label>
			<select id="rd-month">
				<option value="">Any month</option>
				<?php foreach ( $racedar_month_names as $n => $name ) : ?><option value="<?php echo (int) $n; ?>"><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
			</select>
		</div>
		<div class="field" style="flex:1 1 380px">
			<span class="label" id="rd-type-label">Race type</span>
			<div class="pills" role="group" aria-labelledby="rd-type-label">
				<button type="button" class="rd-pill" data-type="" aria-pressed="true">All</button>
				<?php foreach ( $racedar_types as $t ) : ?>
					<button type="button" class="rd-pill" data-type="<?php echo esc_attr( $t->name ); ?>" aria-pressed="false"><?php echo esc_html( $t->name ); ?></button>
				<?php endforeach; ?>
			</div>
		</div>
		<button type="button" class="link-btn" id="rd-clear">Clear filters</button>
	</div>

	<div class="view-toggle" role="group" aria-label="View">
		<button type="button" data-view="list" aria-pressed="true">List</button>
		<button type="button" data-view="map" aria-pressed="false">Map</button>
	</div>

	<div class="finder" id="rd-finder">
		<section class="finder__list" aria-labelledby="rd-count">
			<h2 id="rd-count" style="font-size:24px"><span id="rd-count-n"><?php echo count( $racedar_races ); ?></span> races</h2>
			<p class="empty" id="rd-none" hidden>No races match those filters. Try another month or region.</p>
			<?php foreach ( $racedar_races as $r ) :
				list( $mon, $day ) = racedar_date_parts( $r );
				$parent_slug = '';
				$term = get_term_by( 'slug', $r['region_slug'], 'region' );
				if ( $term && $term->parent ) {
					$parent_slug = get_term( $term->parent, 'region' )->slug ?? '';
				}
				?>
				<article class="race-row" id="race-<?php echo (int) $r['id']; ?>" data-id="<?php echo (int) $r['id']; ?>" data-region="<?php echo esc_attr( $r['region_slug'] ); ?>" data-nation="<?php echo esc_attr( $parent_slug ?: $r['region_slug'] ); ?>" data-month="<?php echo (int) $r['month']; ?>" data-type="<?php echo esc_attr( $r['type'] ); ?>">
					<div class="race-row__date" aria-label="<?php echo esc_attr( $r['date'] ? wp_date( 'j F Y', strtotime( $r['date'] ) ) : 'Date to be confirmed' ); ?>"><small><?php echo esc_html( $mon ); ?></small><b><?php echo esc_html( $day ); ?></b></div>
					<div class="race-row__main">
						<?php if ( $r['type'] ) : ?><span class="<?php echo esc_attr( racedar_type_class( $r['type'] ) ); ?>"><?php echo esc_html( $r['type'] ); ?></span><?php endif; ?>
						<span class="race-row__meta"><?php echo esc_html( $r['distance'] ); ?></span>
						<?php if ( $r['featured'] ) : ?><span class="featured-tag">· Featured</span><?php endif; ?>
						<h3><a href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a></h3>
						<div class="race-row__meta"><?php echo esc_html( implode( ' · ', array_filter( array( $r['place'], $r['region'], $r['date_note'] ) ) ) ); ?></div>
					</div>
					<div class="race-row__actions">
						<?php if ( null !== $r['lat'] ) : ?><button type="button" class="rd-btn" data-show="<?php echo (int) $r['id']; ?>">Show on map</button><?php endif; ?>
						<a class="rd-btn rd-btn--dark" href="<?php echo esc_url( $r['url'] ); ?>">Race page</a>
					</div>
				</article>
			<?php endforeach; ?>
			<?php if ( ! $racedar_races ) : ?><p class="empty">No upcoming races yet.</p><?php endif; ?>
		</section>

		<aside class="finder__map" id="map" aria-labelledby="rd-map-h">
			<div class="rd-card">
				<h2 id="rd-map-h" style="font-size:20px;margin-bottom:12px">Where they are</h2>
				<div id="rd-map" role="region" aria-label="Map of races"></div>
				<div class="legend">
					<span><i style="background:#2457D6"></i>Road</span><span><i style="background:#0F8A82"></i>Track</span>
					<span><i style="background:#A0661A"></i>Cross country</span><span><i style="background:#C98A00"></i>Trail</span>
					<span><i style="background:#1F7A3E"></i>Mountain</span><span><i style="background:#6D3BD6"></i>Relay</span>
				</div>
			</div>
			<div class="finder__extra rd-card" style="background:var(--orange-soft);border:0">
				<p style="margin:0 0 12px"><a href="<?php echo esc_url( racedar_page_url( 'pro-races' ) ); ?>" style="font-weight:700">Looking for the elite races? See Pro races →</a></p>
				<h3 style="font-size:18px">Organising a race?</h3>
				<p style="margin:6px 0 12px;color:var(--ink-2)">Add it free. Featured listings put your race at the top of its month and region.</p>
				<a href="<?php echo esc_url( racedar_add_race_url() ); ?>" style="font-weight:700">Add your race</a>
			</div>
		</aside>
	</div>
</div>
<script type="application/json" id="rd-races-data"><?php echo wp_json_encode( array_map( fn( $r ) => array( 'id' => $r['id'], 'title' => $r['title'], 'url' => $r['url'], 'lat' => $r['lat'], 'lng' => $r['lng'], 'type' => $r['type'], 'place' => $r['place'], 'distance' => $r['distance'] ), $racedar_races ) ); ?></script>
<?php
get_footer();
