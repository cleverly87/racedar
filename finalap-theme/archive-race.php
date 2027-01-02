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
$finalap_get = map_deep( wp_unslash( $_GET ), fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '' );
// phpcs:enable

// Region and race-type pages (/region/west-wales/) open the finder with that filter chosen.
$finalap_qo = get_queried_object();
if ( $finalap_qo instanceof WP_Term && empty( $finalap_get['area'] ) && empty( $finalap_get['racetype'] ) ) {
	$finalap_get[ 'race_type' === $finalap_qo->taxonomy ? 'racetype' : 'area' ] = $finalap_qo->slug;
}
$finalap_val = fn( $k ) => isset( $finalap_get[ $k ] ) && is_scalar( $finalap_get[ $k ] ) ? (string) $finalap_get[ $k ] : '';

$finalap_radii = array( 10, 25, 50, 100 );
$finalap_miles = in_array( (int) $finalap_val( 'miles' ), $finalap_radii, true ) ? (int) $finalap_val( 'miles' ) : 25;
$finalap_args  = finalap_race_args( array(
	'region'   => $finalap_val( 'area' ),
	'type'     => $finalap_val( 'racetype' ),
	'month'    => $finalap_val( 'month' ),
	'from'     => $finalap_val( 'from' ),
	'to'       => $finalap_val( 'to' ),
	'near'     => $finalap_val( 'near' ),
	'radius'   => (int) round( $finalap_miles * 1.609 ),
	'fast'     => $finalap_val( 'fast' ),
	'sort'     => $finalap_val( 'sort' ),
	'page'     => $finalap_val( 'pg' ),
	'per_page' => 25,
) );
$finalap_view = 'map' === $finalap_val( 'view' ) ? 'map' : 'list';

// The filters as they go in links (paging, clearing one filter), in the page's own address keys.
$finalap_params = array(
	'area'     => $finalap_args['region'],
	'racetype' => $finalap_args['type'],
	'month'    => $finalap_args['month'],
	'from'     => $finalap_args['from'],
	'to'       => $finalap_args['to'],
	'near'     => $finalap_args['near'],
	'miles'    => $finalap_args['near'] ? $finalap_miles : '',
	'sort'     => 'distance' === $finalap_args['sort'] ? 'distance' : '',
	'fast'     => $finalap_args['fast'] ? 1 : '',
	'view'     => 'map' === $finalap_view ? 'map' : '',
);
$finalap_filtered = (bool) array_filter( array_diff_key( $finalap_params, array( 'view' => 1, 'sort' => 1 ) ) );

$finalap_found   = finalap_find_races( $finalap_args );
$finalap_markers = finalap_find_race_markers( $finalap_args );
$finalap_races   = array();
foreach ( $finalap_found['ids'] as $finalap_id ) {
	$finalap_races[] = finalap_race_data( get_post( $finalap_id ) ) + array( 'distance_km' => $finalap_found['distance_km'][ $finalap_id ] ?? null );
}
$finalap_first = ( $finalap_args['page'] - 1 ) * $finalap_args['per_page'] + 1;
$finalap_last  = $finalap_first + count( $finalap_races ) - 1;

$finalap_regions = get_terms( array( 'taxonomy' => 'region', 'hide_empty' => false ) );
$finalap_types   = get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) );
$finalap_towns   = finalap_towns();
$finalap_near_known = false;
foreach ( $finalap_towns as $t ) {
	$finalap_near_known = $finalap_near_known || $finalap_args['near'] === round( $t[1], 2 ) . ',' . round( $t[2], 2 );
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
		<input type="hidden" name="view" value="<?php echo esc_attr( 'map' === $finalap_view ? 'map' : '' ); ?>">
		<div class="field">
			<label for="rd-region">Region</label>
			<select id="rd-region" name="area">
				<option value="">All of the UK</option>
				<?php foreach ( $finalap_regions as $t ) : if ( $t->parent ) { continue; } ?>
					<optgroup label="<?php echo esc_attr( $t->name ); ?>">
						<option value="<?php echo esc_attr( $t->slug ); ?>"<?php selected( $finalap_args['region'], $t->slug ); ?>>All of <?php echo esc_html( $t->name ); ?></option>
						<?php foreach ( $finalap_regions as $c ) : if ( $c->parent !== $t->term_id ) { continue; } ?>
							<option value="<?php echo esc_attr( $c->slug ); ?>"<?php selected( $finalap_args['region'], $c->slug ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="field">
			<label for="rd-near">Near</label>
			<select id="rd-near" name="near">
				<option value="">Anywhere</option>
				<?php if ( $finalap_args['near'] && ! $finalap_near_known ) : ?>
					<option value="<?php echo esc_attr( $finalap_args['near'] ); ?>" selected>Your location</option>
				<?php endif; ?>
				<?php foreach ( $finalap_towns as $t ) : $v = round( $t[1], 2 ) . ',' . round( $t[2], 2 ); ?>
					<option value="<?php echo esc_attr( $v ); ?>"<?php selected( $finalap_args['near'], $v ); ?>><?php echo esc_html( $t[0] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="link-btn" id="rd-locate" hidden>Use my location</button>
		</div>
		<div class="field">
			<label for="rd-miles">Within</label>
			<select id="rd-miles" name="miles">
				<?php foreach ( $finalap_radii as $m ) : ?><option value="<?php echo (int) $m; ?>"<?php selected( $finalap_miles, $m ); ?>><?php echo (int) $m; ?> miles</option><?php endforeach; ?>
			</select>
		</div>

		<div class="field">
			<label for="rd-month">Month</label>
			<select id="rd-month" name="month">
				<option value="">Any month</option>
				<?php foreach ( finalap_next_months() as $ym => $name ) : ?><option value="<?php echo esc_attr( $ym ); ?>"<?php selected( $finalap_args['month'], $ym ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
			</select>
		</div>
		<div class="field">
			<label for="rd-from">From</label>
			<input type="date" id="rd-from" name="from" value="<?php echo esc_attr( $finalap_args['from'] ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
		</div>
		<div class="field">
			<label for="rd-to">To</label>
			<input type="date" id="rd-to" name="to" value="<?php echo esc_attr( $finalap_args['to'] ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
		</div>

		<fieldset class="field field--wide">
			<legend class="label">Race type</legend>
			<div class="pills">
				<label class="rd-pill"><input type="radio" name="racetype" value=""<?php checked( '', $finalap_args['type'] ); ?>> All</label>
				<?php foreach ( $finalap_types as $t ) : ?>
					<label class="rd-pill"><input type="radio" name="racetype" value="<?php echo esc_attr( $t->slug ); ?>"<?php checked( $finalap_args['type'], $t->slug ); ?>> <?php echo esc_html( $t->name ); ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="field">
			<label for="rd-sort">Order</label>
			<select id="rd-sort" name="sort">
				<option value="">Soonest first</option>
				<option value="distance"<?php selected( $finalap_args['sort'], 'distance' ); ?>>Nearest first (choose "Near")</option>
			</select>
		</div>
		<label class="filters__check"><input type="checkbox" name="fast" value="1"<?php checked( $finalap_args['fast'] ); ?>> Fast fields only</label>

		<div class="filters__actions">
			<button type="submit" class="rd-btn rd-btn--dark">Show races</button>
			<?php if ( $finalap_filtered ) : ?><a class="link-btn" href="<?php echo esc_url( finalap_finder_link( array( 'view' => $finalap_params['view'] ) ) ); ?>">Clear filters</a><?php endif; ?>
		</div>
	</form>

	<div class="view-toggle" role="group" aria-label="View">
		<button type="button" data-view="list" aria-pressed="<?php echo 'list' === $finalap_view ? 'true' : 'false'; ?>">List</button>
		<button type="button" data-view="map" aria-pressed="<?php echo 'map' === $finalap_view ? 'true' : 'false'; ?>">Map</button>
	</div>

	<div class="finder<?php echo 'map' === $finalap_view ? ' show-map' : ''; ?>" id="rd-finder">
		<section class="finder__list" aria-labelledby="rd-count">
			<h2 id="rd-count" style="font-size:24px">
				<?php echo esc_html( number_format_i18n( $finalap_found['total'] ) . ' ' . _n( 'race', 'races', $finalap_found['total'], 'finalap' ) ); ?>
				<?php if ( $finalap_filtered ) : ?><span class="muted" style="font-size:15px;font-family:var(--font)"> match your filters</span><?php endif; ?>
			</h2>
			<?php if ( $finalap_found['pages'] > 1 && $finalap_races ) : ?>
				<p class="muted" style="margin:0">Showing <?php echo (int) $finalap_first; ?>–<?php echo (int) $finalap_last; ?>, page <?php echo (int) $finalap_args['page']; ?> of <?php echo (int) $finalap_found['pages']; ?></p>
			<?php endif; ?>

			<?php foreach ( $finalap_races as $r ) :
				list( $mon, $day ) = finalap_date_parts( $r );
				$miles = null !== $r['distance_km'] ? 'about ' . max( 1, round( $r['distance_km'] * 0.621 ) ) . ' miles away' : '';
				?>
				<article class="race-row" id="race-<?php echo (int) $r['id']; ?>" data-id="<?php echo (int) $r['id']; ?>">
					<div class="race-row__date" aria-label="<?php echo esc_attr( $r['date'] ? wp_date( 'j F Y', strtotime( $r['date'] ) ) : 'Date to be confirmed' ); ?>"><small><?php echo esc_html( $mon ); ?></small><b><?php echo esc_html( $day ); ?></b></div>
					<div class="race-row__main">
						<?php if ( $r['type'] ) : ?><span class="<?php echo esc_attr( finalap_type_class( $r['type'] ) ); ?>"><?php echo esc_html( $r['type'] ); ?></span><?php endif; ?>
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

			<?php if ( ! $finalap_races ) : ?>
				<p class="empty">
					<?php if ( $finalap_args['page'] > 1 && $finalap_found['total'] ) : ?>
						There aren't that many pages. <a href="<?php echo esc_url( finalap_finder_link( $finalap_params ) ); ?>">Back to the first page</a>.
					<?php elseif ( $finalap_filtered ) : ?>
						No races match those filters. Try a wider distance, another month or region, or <a href="<?php echo esc_url( finalap_finder_link( array() ) ); ?>">clear the filters</a>.
					<?php else : ?>
						No upcoming races yet.
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php
			echo finalap_pager( $finalap_args['page'], $finalap_found['pages'], fn( $n ) => finalap_finder_link( $finalap_params + array( 'pg' => $n > 1 ? $n : '' ) ), 'Race list pages' ); // phpcs:ignore -- escaped inside
			?>
		</section>

		<aside class="finder__map" id="map" aria-labelledby="rd-map-h">
			<div class="rd-card">
				<h2 id="rd-map-h" style="font-size:20px;margin-bottom:12px">Where they are</h2>
				<?php if ( count( $finalap_markers ) < $finalap_found['total'] ) : ?>
					<p class="muted" style="margin:-4px 0 10px">Races without a confirmed venue aren't on the map.</p>
				<?php endif; ?>
				<div id="rd-map" role="region" aria-label="Map of all <?php echo (int) count( $finalap_markers ); ?> matching races"></div>
				<div class="legend">
					<span><i style="background:#2457D6"></i>Road</span><span><i style="background:#0F8A82"></i>Track</span>
					<span><i style="background:#A0661A"></i>Cross country</span><span><i style="background:#C98A00"></i>Trail</span>
					<span><i style="background:#1F7A3E"></i>Mountain</span><span><i style="background:#6D3BD6"></i>Relay</span>
				</div>
			</div>
			<div class="finder__extra rd-card" style="background:var(--orange-soft);border:0">
				<?php if ( finalap_pro_visible_safe() ) : ?><p style="margin:0 0 12px"><a href="<?php echo esc_url( finalap_page_url( 'pro-races' ) ); ?>" style="font-weight:700">Looking for the elite races? See Pro races →</a></p><?php endif; ?>
				<h3 style="font-size:18px">Organising a race?</h3>
				<p style="margin:6px 0 12px;color:var(--ink-2)">Add it free. Featured listings put your race at the top of its month and region.</p>
				<a href="<?php echo esc_url( finalap_add_race_url() ); ?>" style="font-weight:700">Add your race</a>
			</div>
		</aside>
	</div>
</div>
<script type="application/json" id="rd-races-data"><?php echo wp_json_encode( $finalap_markers ); ?></script>
<?php
get_footer();
