<?php
/**
 * Find a race: filters, a paged list and a map.
 *
 * Filters are a plain GET form, so every search has its own shareable address and works without
 * JavaScript (the script just submits the form as soon as a filter changes). The search runs in the
 * database over every upcoming race, then the list shows one page of the matches. The map shows
 * every match, not only the current page.
 *
 * Address keys: area (region slug), racetype (race type slug), month (YYYY-MM), from / to (dates),
 * near (lat,lng), miles, sort (date|distance), fast, pg (page), view (list|map).
 * "area" and "racetype" rather than "region" and "type", which WordPress already uses itself.
 */
defined( 'ABSPATH' ) || exit;
get_header();

// phpcs:disable WordPress.Security.NonceVerification -- read-only filters
$racedar_get = map_deep( wp_unslash( $_GET ), fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '' );
// phpcs:enable

// Region and race-type pages (/region/west-wales/) open the finder with that filter chosen.
$racedar_qo = get_queried_object();
if ( $racedar_qo instanceof WP_Term && empty( $racedar_get['area'] ) && empty( $racedar_get['racetype'] ) ) {
	$racedar_get[ 'race_type' === $racedar_qo->taxonomy ? 'racetype' : 'area' ] = $racedar_qo->slug;
}
$racedar_val = fn( $k ) => isset( $racedar_get[ $k ] ) && is_scalar( $racedar_get[ $k ] ) ? (string) $racedar_get[ $k ] : '';

$racedar_radii = array( 10, 25, 50, 100 );
$racedar_miles = in_array( (int) $racedar_val( 'miles' ), $racedar_radii, true ) ? (int) $racedar_val( 'miles' ) : 25;
$racedar_args  = racedar_race_args( array(
	'region'   => $racedar_val( 'area' ),
	'type'     => $racedar_val( 'racetype' ),
	'month'    => $racedar_val( 'month' ),
	'from'     => $racedar_val( 'from' ),
	'to'       => $racedar_val( 'to' ),
	'near'     => $racedar_val( 'near' ),
	'radius'   => (int) round( $racedar_miles * 1.609 ),
	'fast'     => $racedar_val( 'fast' ),
	'sort'     => $racedar_val( 'sort' ),
	'page'     => $racedar_val( 'pg' ),
	'per_page' => 25,
) );
$racedar_view = 'map' === $racedar_val( 'view' ) ? 'map' : 'list';

// The filters as they go in links (paging, clearing one filter), in the page's own address keys.
$racedar_params = array(
	'area'     => $racedar_args['region'],
	'racetype' => $racedar_args['type'],
	'month'    => $racedar_args['month'],
	'from'     => $racedar_args['from'],
	'to'       => $racedar_args['to'],
	'near'     => $racedar_args['near'],
	'miles'    => $racedar_args['near'] ? $racedar_miles : '',
	'sort'     => 'distance' === $racedar_args['sort'] ? 'distance' : '',
	'fast'     => $racedar_args['fast'] ? 1 : '',
	'view'     => 'map' === $racedar_view ? 'map' : '',
);
$racedar_filtered = (bool) array_filter( array_diff_key( $racedar_params, array( 'view' => 1, 'sort' => 1 ) ) );

$racedar_found   = racedar_find_races( $racedar_args );
$racedar_markers = racedar_find_race_markers( $racedar_args );
$racedar_races   = array();
foreach ( $racedar_found['ids'] as $racedar_id ) {
	$racedar_races[] = racedar_race_data( get_post( $racedar_id ) ) + array( 'distance_km' => $racedar_found['distance_km'][ $racedar_id ] ?? null );
}
$racedar_first = ( $racedar_args['page'] - 1 ) * $racedar_args['per_page'] + 1;
$racedar_last  = $racedar_first + count( $racedar_races ) - 1;

$racedar_regions = get_terms( array( 'taxonomy' => 'region', 'hide_empty' => false ) );
$racedar_types   = get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) );
$racedar_towns   = racedar_towns();
$racedar_near_known = false;
foreach ( $racedar_towns as $t ) {
	$racedar_near_known = $racedar_near_known || $racedar_args['near'] === round( $t[1], 2 ) . ',' . round( $t[2], 2 );
}
?>
<section class="page-hero">
	<div class="wrap">
		<p class="hero__kicker">Now live in South Wales · rolling out across the UK</p>
		<h1>Every UK race, in one place.</h1>
		<p>Road, track, cross country, trail, mountain and relays. Filter by region, date, race type or distance from you, see where each one is on the map, and check past winning times before you enter.</p>
	</div>
</section>

<div class="wrap">
	<form class="rd-card filters" id="rd-filters" role="search" method="get" action="<?php echo esc_url( get_post_type_archive_link( 'race' ) ?: home_url( '/races/' ) ); ?>">
		<input type="hidden" name="view" value="<?php echo esc_attr( 'map' === $racedar_view ? 'map' : '' ); ?>">
		<div class="field">
			<label for="rd-region">Region</label>
			<select id="rd-region" name="area">
				<option value="">All of the UK</option>
				<?php foreach ( $racedar_regions as $t ) : if ( $t->parent ) { continue; } ?>
					<optgroup label="<?php echo esc_attr( $t->name ); ?>">
						<option value="<?php echo esc_attr( $t->slug ); ?>"<?php selected( $racedar_args['region'], $t->slug ); ?>>All of <?php echo esc_html( $t->name ); ?></option>
						<?php foreach ( $racedar_regions as $c ) : if ( $c->parent !== $t->term_id ) { continue; } ?>
							<option value="<?php echo esc_attr( $c->slug ); ?>"<?php selected( $racedar_args['region'], $c->slug ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="field">
			<label for="rd-near">Near</label>
			<select id="rd-near" name="near">
				<option value="">Anywhere</option>
				<?php if ( $racedar_args['near'] && ! $racedar_near_known ) : ?>
					<option value="<?php echo esc_attr( $racedar_args['near'] ); ?>" selected>Your location</option>
				<?php endif; ?>
				<?php foreach ( $racedar_towns as $t ) : $v = round( $t[1], 2 ) . ',' . round( $t[2], 2 ); ?>
					<option value="<?php echo esc_attr( $v ); ?>"<?php selected( $racedar_args['near'], $v ); ?>><?php echo esc_html( $t[0] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="link-btn" id="rd-locate" hidden>Use my location</button>
		</div>
		<div class="field">
			<label for="rd-miles">Within</label>
			<select id="rd-miles" name="miles">
				<?php foreach ( $racedar_radii as $m ) : ?><option value="<?php echo (int) $m; ?>"<?php selected( $racedar_miles, $m ); ?>><?php echo (int) $m; ?> miles</option><?php endforeach; ?>
			</select>
		</div>

		<div class="field">
			<label for="rd-month">Month</label>
			<select id="rd-month" name="month">
				<option value="">Any month</option>
				<?php foreach ( racedar_next_months() as $ym => $name ) : ?><option value="<?php echo esc_attr( $ym ); ?>"<?php selected( $racedar_args['month'], $ym ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
			</select>
		</div>
		<div class="field">
			<label for="rd-from">From</label>
			<input type="date" id="rd-from" name="from" value="<?php echo esc_attr( $racedar_args['from'] ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
		</div>
		<div class="field">
			<label for="rd-to">To</label>
			<input type="date" id="rd-to" name="to" value="<?php echo esc_attr( $racedar_args['to'] ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
		</div>

		<fieldset class="field field--wide">
			<legend class="label">Race type</legend>
			<div class="pills">
				<label class="rd-pill"><input type="radio" name="racetype" value=""<?php checked( '', $racedar_args['type'] ); ?>> All</label>
				<?php foreach ( $racedar_types as $t ) : ?>
					<label class="rd-pill"><input type="radio" name="racetype" value="<?php echo esc_attr( $t->slug ); ?>"<?php checked( $racedar_args['type'], $t->slug ); ?>> <?php echo esc_html( $t->name ); ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="field">
			<label for="rd-sort">Order</label>
			<select id="rd-sort" name="sort">
				<option value="">Soonest first</option>
				<option value="distance"<?php selected( $racedar_args['sort'], 'distance' ); ?>>Nearest first (choose "Near")</option>
			</select>
		</div>
		<label class="filters__check"><input type="checkbox" name="fast" value="1"<?php checked( $racedar_args['fast'] ); ?>> Fast fields only</label>

		<div class="filters__actions">
			<button type="submit" class="rd-btn rd-btn--dark">Show races</button>
			<?php if ( $racedar_filtered ) : ?><a class="link-btn" href="<?php echo esc_url( racedar_finder_link( array( 'view' => $racedar_params['view'] ) ) ); ?>">Clear filters</a><?php endif; ?>
		</div>
	</form>

	<div class="view-toggle" role="group" aria-label="View">
		<button type="button" data-view="list" aria-pressed="<?php echo 'list' === $racedar_view ? 'true' : 'false'; ?>">List</button>
		<button type="button" data-view="map" aria-pressed="<?php echo 'map' === $racedar_view ? 'true' : 'false'; ?>">Map</button>
	</div>

	<div class="finder<?php echo 'map' === $racedar_view ? ' show-map' : ''; ?>" id="rd-finder">
		<section class="finder__list" aria-labelledby="rd-count">
			<h2 id="rd-count" style="font-size:24px">
				<?php echo esc_html( number_format_i18n( $racedar_found['total'] ) . ' ' . _n( 'race', 'races', $racedar_found['total'], 'racedar' ) ); ?>
				<?php if ( $racedar_filtered ) : ?><span class="muted" style="font-size:15px;font-family:var(--font)"> match your filters</span><?php endif; ?>
			</h2>
			<?php if ( $racedar_found['pages'] > 1 && $racedar_races ) : ?>
				<p class="muted" style="margin:0">Showing <?php echo (int) $racedar_first; ?>–<?php echo (int) $racedar_last; ?>, page <?php echo (int) $racedar_args['page']; ?> of <?php echo (int) $racedar_found['pages']; ?></p>
			<?php endif; ?>

			<?php foreach ( $racedar_races as $r ) :
				list( $mon, $day ) = racedar_date_parts( $r );
				$miles = null !== $r['distance_km'] ? 'about ' . max( 1, round( $r['distance_km'] * 0.621 ) ) . ' miles away' : '';
				?>
				<article class="race-row" id="race-<?php echo (int) $r['id']; ?>" data-id="<?php echo (int) $r['id']; ?>">
					<div class="race-row__date" aria-label="<?php echo esc_attr( $r['date'] ? wp_date( 'j F Y', strtotime( $r['date'] ) ) : 'Date to be confirmed' ); ?>"><small><?php echo esc_html( $mon ); ?></small><b><?php echo esc_html( $day ); ?></b></div>
					<div class="race-row__main">
						<?php if ( $r['type'] ) : ?><span class="<?php echo esc_attr( racedar_type_class( $r['type'] ) ); ?>"><?php echo esc_html( $r['type'] ); ?></span><?php endif; ?>
						<span class="race-row__meta"><?php echo esc_html( $r['distance'] ); ?></span>
						<?php if ( $r['featured'] ) : ?><span class="featured-tag">· Featured</span><?php endif; ?>
						<h3><a href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a></h3>
						<div class="race-row__meta"><?php echo esc_html( implode( ' · ', array_filter( array( $r['place'], $r['region'], $miles, $r['date_note'] ) ) ) ); ?></div>
					</div>
					<div class="race-row__actions">
						<?php if ( null !== $r['lat'] ) : ?><button type="button" class="rd-btn" data-show="<?php echo (int) $r['id']; ?>">Show on map</button><?php endif; ?>
						<a class="rd-btn rd-btn--dark" href="<?php echo esc_url( $r['url'] ); ?>">Race page</a>
					</div>
				</article>
			<?php endforeach; ?>

			<?php if ( ! $racedar_races ) : ?>
				<p class="empty">
					<?php if ( $racedar_args['page'] > 1 && $racedar_found['total'] ) : ?>
						There aren't that many pages. <a href="<?php echo esc_url( racedar_finder_link( $racedar_params ) ); ?>">Back to the first page</a>.
					<?php elseif ( $racedar_filtered ) : ?>
						No races match those filters. Try a wider distance, another month or region, or <a href="<?php echo esc_url( racedar_finder_link( array() ) ); ?>">clear the filters</a>.
					<?php else : ?>
						No upcoming races yet.
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php
			echo racedar_pager( $racedar_args['page'], $racedar_found['pages'], fn( $n ) => racedar_finder_link( $racedar_params + array( 'pg' => $n > 1 ? $n : '' ) ), 'Race list pages' ); // phpcs:ignore -- escaped inside
			?>
		</section>

		<aside class="finder__map" id="map" aria-labelledby="rd-map-h">
			<div class="rd-card">
				<h2 id="rd-map-h" style="font-size:20px;margin-bottom:12px">Where they are</h2>
				<?php if ( count( $racedar_markers ) < $racedar_found['total'] ) : ?>
					<p class="muted" style="margin:-4px 0 10px">Races without a confirmed venue aren't on the map.</p>
				<?php endif; ?>
				<div id="rd-map" role="region" aria-label="Map of all <?php echo (int) count( $racedar_markers ); ?> matching races"></div>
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
<script type="application/json" id="rd-races-data"><?php echo wp_json_encode( $racedar_markers ); ?></script>
<?php
get_footer();
