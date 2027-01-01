<?php
/**
 * Searching athletes and towns. Everything is filtered, sorted and paged on the server, so lists
 * never need to load every athlete or club into the page.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clean up athlete search options.
 *   q       name, club or event (2+ characters)    club    club ID
 *   near    "lat,lng"                              radius  km from near (0 = any distance, default 80)
 *   sort    name (default) | distance (needs near) page / per_page (per_page 1–100, default 24)
 */
function racedar_athlete_args( array $raw ) {
	$s    = fn( $k ) => isset( $raw[ $k ] ) && is_scalar( $raw[ $k ] ) ? trim( (string) $raw[ $k ] ) : '';
	$near = racedar_race_args( array( 'near' => $s( 'near' ) ) )['near']; // same checks and rounding as races
	$q    = mb_substr( sanitize_text_field( $s( 'q' ) ), 0, 100 );
	return array(
		'q'        => mb_strlen( $q ) >= 2 ? $q : '',
		'club'     => absint( $s( 'club' ) ),
		'near'     => $near,
		'radius'   => '' === $s( 'radius' ) ? 80 : min( 1000, absint( $s( 'radius' ) ) ),
		'sort'     => 'distance' === $s( 'sort' ) && $near ? 'distance' : 'name',
		'page'     => max( 1, absint( $s( 'page' ) ) ),
		'per_page' => min( 100, max( 1, absint( $s( 'per_page' ) ) ?: 24 ) ),
	);
}

/**
 * Find published athletes. Returns [ 'ids' => [...], 'total' => n, 'pages' => n, 'distance_km' => [ id => km ] ].
 *
 * One query fetches the matching athletes with their club's position; distance, sorting and paging
 * are then done in PHP. That stays quick into the tens of thousands of athletes, and API results are
 * cached for an hour on top.
 */
function racedar_find_athletes( array $args ) {
	global $wpdb;
	$where = array( "p.post_type = 'athlete'", "p.post_status = 'publish'" );
	if ( $args['q'] ) {
		$like    = '%' . $wpdb->esc_like( $args['q'] ) . '%';
		$where[] = $wpdb->prepare( '( p.post_title LIKE %s OR cp.post_title LIKE %s OR ev.meta_value LIKE %s )', $like, $like, $like );
	}
	if ( $args['club'] ) {
		$where[] = $wpdb->prepare( 'c.meta_value = %s', (string) $args['club'] );
	}
	$where_sql = implode( ' AND ', $where );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are ours, values prepared above
	$rows = $wpdb->get_results(
		"SELECT p.ID, MIN(p.post_title) AS name, MIN(la.meta_value) AS lat, MIN(ln.meta_value) AS lng
		FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} c  ON c.post_id = p.ID AND c.meta_key = 'rd_club_id'
		LEFT JOIN {$wpdb->posts} cp    ON cp.ID = c.meta_value AND cp.post_type = 'club'
		LEFT JOIN {$wpdb->postmeta} ev ON ev.post_id = p.ID AND ev.meta_key = 'rd_events'
		LEFT JOIN {$wpdb->postmeta} la ON la.post_id = cp.ID AND la.meta_key = 'rd_lat'
		LEFT JOIN {$wpdb->postmeta} ln ON ln.post_id = cp.ID AND ln.meta_key = 'rd_lng'
		WHERE {$where_sql}
		GROUP BY p.ID
		ORDER BY name ASC, p.ID ASC"
	);
	// phpcs:enable

	$dist = array();
	$ids  = array();
	$origin = $args['near'] ? array_map( 'floatval', explode( ',', $args['near'] ) ) : null;
	foreach ( $rows as $row ) {
		$id = (int) $row->ID;
		if ( $origin ) {
			$km = is_numeric( $row->lat ) && is_numeric( $row->lng ) ? round( racedar_distance_km( $origin[0], $origin[1], (float) $row->lat, (float) $row->lng ), 1 ) : null;
			// A name search finds anyone, however far. Otherwise keep to the distance asked for.
			if ( ! $args['q'] && $args['radius'] && ( null === $km || $km > $args['radius'] ) ) {
				continue;
			}
			$dist[ $id ] = $km;
		}
		$ids[] = $id;
	}
	if ( 'distance' === $args['sort'] ) {
		// Nearest first; athletes whose club position isn't known go last. usort is stable, so ties stay A–Z.
		usort( $ids, fn( $a, $b ) => ( $dist[ $a ] ?? INF ) <=> ( $dist[ $b ] ?? INF ) );
	}
	$total = count( $ids );
	$ids   = array_slice( $ids, ( $args['page'] - 1 ) * $args['per_page'], $args['per_page'] );
	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}
	return array(
		'ids'         => $ids,
		'total'       => $total,
		'pages'       => max( 1, (int) ceil( $total / $args['per_page'] ) ),
		'distance_km' => array_intersect_key( $dist, array_flip( $ids ) ),
	);
}

/** Clubs that have at least one published athlete, A–Z: [ id => name ]. For the legends club filter. */
function racedar_clubs_with_athletes() {
	global $wpdb;
	$key = racedar_cache_key( 'clubs_with_athletes', array() );
	if ( false !== ( $out = get_transient( $key ) ) ) {
		return $out;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are ours
	$rows = $wpdb->get_results( "SELECT DISTINCT cp.ID, cp.post_title FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = 'rd_club_id' JOIN {$wpdb->posts} cp ON cp.ID = c.meta_value AND cp.post_type = 'club' WHERE p.post_type = 'athlete' AND p.post_status = 'publish' ORDER BY cp.post_title ASC" );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->ID ] = $row->post_title;
	}
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return $out;
}

/** Towns starting with (or containing) $q that have a published club with a position: [ [ name, lat, lng ], … ]. */
function racedar_find_towns( $q, $limit = 10 ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are ours
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT t.meta_value AS name, MIN(la.meta_value) AS lat, MIN(ln.meta_value) AS lng
		FROM {$wpdb->postmeta} t
		JOIN {$wpdb->posts} p ON p.ID = t.post_id AND p.post_type = 'club' AND p.post_status = 'publish'
		JOIN {$wpdb->postmeta} la ON la.post_id = p.ID AND la.meta_key = 'rd_lat'
		JOIN {$wpdb->postmeta} ln ON ln.post_id = p.ID AND ln.meta_key = 'rd_lng'
		WHERE t.meta_key = 'rd_town' AND t.meta_value LIKE %s
		GROUP BY t.meta_value
		ORDER BY ( t.meta_value LIKE %s ) DESC, t.meta_value ASC
		LIMIT %d",
		'%' . $wpdb->esc_like( $q ) . '%',
		$wpdb->esc_like( $q ) . '%',
		$limit
	) );
	$out = array();
	foreach ( $rows as $row ) {
		if ( is_numeric( $row->lat ) && is_numeric( $row->lng ) ) {
			$out[] = array( 'name' => $row->name, 'lat' => round( (float) $row->lat, 2 ), 'lng' => round( (float) $row->lng, 2 ) );
		}
	}
	return $out;
}

/** Position of a town from our club list, or null. Only towns we know are accepted. */
function racedar_town_position( $town ) {
	foreach ( racedar_find_towns( $town, 20 ) as $t ) {
		if ( 0 === strcasecmp( $t['name'], $town ) ) {
			return array( $t['lat'], $t['lng'] );
		}
	}
	return null;
}

/** A published athlete by exact name (any case), or 0. Used when the correction form is sent without a choice from the list. */
function racedar_athlete_by_name( $name ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'athlete' AND post_status = 'publish' AND post_title = %s LIMIT 1", $name ) );
}
