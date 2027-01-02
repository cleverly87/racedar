<?php
/**
 * finalap's own database tables, in the same MySQL/MariaDB database as WordPress.
 *
 *   {prefix}finalap_race_index  One row per published race: date, month, map position and flags.
 *                               Lets the race finder and the API filter by date, place and distance,
 *                               count the matches and page through them in a single fast query,
 *                               instead of loading every race into PHP.
 *                               It is a copy of data held on the race itself, kept in step when a race
 *                               is saved, published, unpublished or deleted, and rebuilt nightly.
 *                               Safe to empty: `wp finalap reindex` rebuilds it.
 *
 *   {prefix}finalap_clicks      Referral clicks per race, per month, per link type. Each click adds one
 *                               with a single atomic UPDATE, so simultaneous clicks are never lost.
 *
 * Tables are created or updated automatically after a deploy (see finalap_maybe_upgrade below), or
 * by `wp finalap upgrade`, which the deploy workflow runs.
 */

defined( 'ABSPATH' ) || exit;

const FINALAP_DB_VERSION = '1';

function finalap_index_table() {
	global $wpdb;
	return $wpdb->prefix . 'finalap_race_index';
}

function finalap_clicks_table() {
	global $wpdb;
	return $wpdb->prefix . 'finalap_clicks';
}

function finalap_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$index   = finalap_index_table();
	$clicks  = finalap_clicks_table();

	// dbDelta is fussy: two spaces after PRIMARY KEY, one column per line.
	dbDelta( "CREATE TABLE {$index} (
  race_id bigint(20) unsigned NOT NULL,
  sort_date date NOT NULL,
  ym char(7) NOT NULL,
  month tinyint(3) unsigned NOT NULL DEFAULT 0,
  lat decimal(9,6) DEFAULT NULL,
  lng decimal(9,6) DEFAULT NULL,
  pro tinyint(1) NOT NULL DEFAULT 0,
  fast tinyint(1) NOT NULL DEFAULT 0,
  featured tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (race_id),
  KEY upcoming (pro,sort_date),
  KEY position (lat,lng)
) {$charset};" );

	dbDelta( "CREATE TABLE {$clicks} (
  race_id bigint(20) unsigned NOT NULL,
  ym char(7) NOT NULL,
  link varchar(10) NOT NULL,
  clicks int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (race_id,ym,link),
  KEY ym (ym)
) {$charset};" );
}

/**
 * Create or update the tables when the code is newer than the database.
 * Runs on the first request after a deploy; a short lock stops two requests doing it at once.
 */
add_action( 'init', 'finalap_maybe_upgrade', 20 );
function finalap_maybe_upgrade( $force = false ) {
	if ( ! $force && get_option( 'finalap_db_version' ) === FINALAP_DB_VERSION ) {
		return;
	}
	if ( ! $force && get_transient( 'finalap_upgrading' ) ) {
		return;
	}
	set_transient( 'finalap_upgrading', 1, 10 * MINUTE_IN_SECONDS );
	finalap_install_tables();
	finalap_migrate_click_meta();
	finalap_reindex_races();
	update_option( 'finalap_db_version', FINALAP_DB_VERSION );
	delete_transient( 'finalap_upgrading' );
}

/** Move click counts from the old per-race field into the clicks table (once), then remove the field. */
function finalap_migrate_click_meta() {
	global $wpdb;
	$table = finalap_clicks_table();
	$rows  = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'rd_clicks'" ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $row ) {
		$clicks = json_decode( (string) $row->meta_value, true );
		foreach ( is_array( $clicks ) ? $clicks : array() as $ym => $links ) {
			if ( ! preg_match( '/^\d{4}-\d{2}$/', (string) $ym ) || ! is_array( $links ) ) {
				continue;
			}
			foreach ( $links as $link => $n ) {
				if ( ! isset( finalap_go_targets()[ $link ] ) || (int) $n < 1 ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (race_id, ym, link, clicks) VALUES (%d, %s, %s, %d) ON DUPLICATE KEY UPDATE clicks = clicks + VALUES(clicks)", $row->post_id, $ym, $link, (int) $n ) );
			}
		}
		delete_post_meta( (int) $row->post_id, 'rd_clicks' );
	}
}

/* ---------- Race index: keeping it in step ---------- */

/** Write (or remove) one race's index row from its saved fields. */
function finalap_index_race( $race_id ) {
	global $wpdb;
	$race_id = (int) $race_id;
	$table   = finalap_index_table();
	if ( 'race' !== get_post_type( $race_id ) || 'publish' !== get_post_status( $race_id ) ) {
		$wpdb->delete( $table, array( 'race_id' => $race_id ), array( '%d' ) );
		return;
	}
	$sort = get_post_meta( $race_id, 'rd_sort_date', true );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $sort ) ) {
		$sort = '9999-12-31';
	}
	$date  = get_post_meta( $race_id, 'rd_date', true );
	$month = $date ? (int) substr( $date, 5, 2 ) : (int) get_post_meta( $race_id, 'rd_month_hint', true );
	$lat   = get_post_meta( $race_id, 'rd_lat', true );
	$lng   = get_post_meta( $race_id, 'rd_lng', true );
	$has_position = is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180;

	$row = array(
		'race_id'   => $race_id,
		'sort_date' => $sort,
		'ym'        => substr( $sort, 0, 7 ),
		'month'     => $month,
		'pro'       => get_post_meta( $race_id, 'rd_pro', true ) ? 1 : 0,
		'fast'      => get_post_meta( $race_id, 'rd_fast', true ) ? 1 : 0,
		'featured'  => get_post_meta( $race_id, 'rd_featured', true ) ? 1 : 0,
	);
	$formats = array( '%d', '%s', '%s', '%d', '%d', '%d', '%d' );
	if ( $has_position ) {
		$row['lat'] = round( (float) $lat, 6 );
		$row['lng'] = round( (float) $lng, 6 );
		array_push( $formats, '%f', '%f' );
	}
	// replace() clears lat/lng to NULL when a race no longer has a position.
	$wpdb->replace( $table, $row, $formats );
}

/** Status changes (publish, unpublish, trash, restore). */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'race' === $post->post_type && $new !== $old ) {
		finalap_index_race( $post->ID );
		update_option( 'finalap_cache_version', time(), false );
	}
}, 20, 3 );

add_action( 'deleted_post', function ( $post_id ) {
	global $wpdb;
	$wpdb->delete( finalap_index_table(), array( 'race_id' => (int) $post_id ), array( '%d' ) );
} );

/** Region and race type are taxonomies, set separately from the fields: clear cached lists when they change. */
add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( in_array( $taxonomy, array( 'region', 'race_type' ), true ) && 'race' === get_post_type( $object_id ) ) {
		update_option( 'finalap_cache_version', time(), false );
	}
}, 10, 4 );

/**
 * Rebuild the whole index. Also recalculates each race's sort date, so races with a TBC date
 * roll forward to the next time their usual month comes round. Runs nightly with the checker.
 */
function finalap_reindex_races() {
	global $wpdb;
	$page = 0;
	do {
		$ids = get_posts( array(
			'post_type'              => 'race',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => 200,
			'offset'                 => $page * 200,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			foreach ( $ids as $id ) {
				finalap_update_race_flags( $id ); // writes the index row too
			}
		}
		$page++;
	} while ( count( $ids ) === 200 );

	// Remove rows for races that are no longer published.
	$table = finalap_index_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are ours
	$wpdb->query( "DELETE i FROM {$table} i LEFT JOIN {$wpdb->posts} p ON p.ID = i.race_id WHERE p.ID IS NULL OR p.post_type <> 'race' OR p.post_status <> 'publish'" );
	update_option( 'finalap_cache_version', time(), false );
}
add_action( 'finalap_check_sources', 'finalap_reindex_races', 5 );

/* ---------- Finding races ---------- */

/**
 * Clean up race search options from a request (the finder page or the API). Unknown values are dropped.
 *
 *   region  region slug (includes its sub-regions)    type   race type slug
 *   month   YYYY-MM, or 1–12 for the next such month   from / to  YYYY-MM-DD
 *   near    "lat,lng"                                  radius km (1–400, default 50)
 *   fast    1 = fast fields only                       pro    1 = pro races only (otherwise left out)
 *   sort    date (default) | distance (needs near)     page / per_page (per_page 1–100)
 */
function finalap_race_args( array $raw ) {
	$s   = fn( $k ) => isset( $raw[ $k ] ) && is_scalar( $raw[ $k ] ) ? trim( (string) $raw[ $k ] ) : '';
	$day = '/^\d{4}-\d{2}-\d{2}$/';

	$month = $s( 'month' );
	if ( ctype_digit( $month ) && (int) $month >= 1 && (int) $month <= 12 ) {
		// Bare month number: the next time that month comes round.
		$year  = (int) wp_date( 'Y' ) + ( (int) $month < (int) wp_date( 'n' ) ? 1 : 0 );
		$month = sprintf( '%04d-%02d', $year, (int) $month );
	}
	$month = preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ? $month : '';

	$near = $s( 'near' );
	$near = preg_match( '/^-?\d{1,2}(\.\d+)?,-?\d{1,3}(\.\d+)?$/', $near ) ? $near : '';
	if ( $near ) {
		list( $lat, $lng ) = array_map( 'floatval', explode( ',', $near ) );
		// Rounded to about 1km: we never need, or keep, an exact position.
		$near = abs( $lat ) <= 90 && abs( $lng ) <= 180 ? round( $lat, 2 ) . ',' . round( $lng, 2 ) : '';
	}

	$per_page = absint( $s( 'per_page' ) ?: $s( 'limit' ) );
	return array(
		'region'   => sanitize_title( $s( 'region' ) ),
		'type'     => sanitize_title( $s( 'type' ) ),
		'month'    => $month,
		'from'     => preg_match( $day, $s( 'from' ) ) ? $s( 'from' ) : '',
		'to'       => preg_match( $day, $s( 'to' ) ) ? $s( 'to' ) : '',
		'near'     => $near,
		'radius'   => min( 400, max( 1, absint( $s( 'radius' ) ) ?: 50 ) ),
		'fast'     => (bool) $s( 'fast' ),
		'pro'      => (bool) $s( 'pro' ),
		'blocked'  => (bool) $s( 'pro' ) && ! finalap_pro_visible(), // Pro races switched off: find nothing
		'sort'     => 'distance' === $s( 'sort' ) && $near ? 'distance' : 'date',
		'page'     => max( 1, absint( $s( 'page' ) ) ),
		'per_page' => min( 100, max( 1, $per_page ?: 25 ) ),
	);
}

/** Term IDs for a slug and everything below it (a nation includes its regions). */
function finalap_term_ids_with_children( $slug, $taxonomy ) {
	$term = get_term_by( 'slug', $slug, $taxonomy );
	if ( ! $term ) {
		return array( 0 ); // unknown slug: matches nothing
	}
	$children = get_term_children( $term->term_id, $taxonomy );
	return array_map( 'intval', array_merge( array( $term->term_id ), is_wp_error( $children ) ? array() : $children ) );
}

/**
 * SQL conditions for a race search: [ where SQL, distance expression or '' ]. Every value is prepared.
 */
function finalap_race_where( array $args ) {
	global $wpdb;
	$where   = array( $wpdb->prepare( 'i.sort_date >= %s', wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ) );
	$where[] = $wpdb->prepare( 'i.pro = %d', $args['pro'] ? 1 : 0 );
	if ( ! empty( $args['blocked'] ) ) {
		$where[] = '1 = 0';
	}

	if ( $args['month'] ) {
		$where[] = $wpdb->prepare( 'i.ym = %s', $args['month'] );
	}
	if ( $args['from'] ) {
		$where[] = $wpdb->prepare( 'i.sort_date >= %s', $args['from'] );
	}
	if ( $args['to'] ) {
		$where[] = $wpdb->prepare( 'i.sort_date <= %s', $args['to'] );
	}
	if ( $args['fast'] ) {
		$where[] = 'i.fast = 1';
	}
	foreach ( array( 'region' => 'region', 'type' => 'race_type' ) as $arg => $taxonomy ) {
		if ( ! $args[ $arg ] ) {
			continue;
		}
		$ids     = implode( ',', finalap_term_ids_with_children( $args[ $arg ], $taxonomy ) );
		$where[] = $wpdb->prepare(
			"i.race_id IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tt.term_id IN ({$ids}) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ints only
			$taxonomy
		);
	}

	$distance = '';
	if ( $args['near'] ) {
		list( $lat, $lng ) = array_map( 'floatval', explode( ',', $args['near'] ) );
		$km = (float) $args['radius'];
		// A cheap box first (uses the position index), then the exact distance.
		$dlat    = $km / 111.045;
		$dlng    = $km / ( 111.045 * max( 0.01, cos( deg2rad( $lat ) ) ) );
		$where[] = $wpdb->prepare( 'i.lat BETWEEN %f AND %f AND i.lng BETWEEN %f AND %f', $lat - $dlat, $lat + $dlat, $lng - $dlng, $lng + $dlng );
		$distance = $wpdb->prepare(
			'( 12742 * ASIN( SQRT( POW( SIN( RADIANS( i.lat - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( i.lat ) ) * POW( SIN( RADIANS( i.lng - %f ) / 2 ), 2 ) ) ) )',
			$lat, $lat, $lng
		);
		$where[] = $wpdb->prepare( "{$distance} <= %f", $km ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared above
	}
	return array( implode( ' AND ', $where ), $distance );
}

/**
 * Find upcoming races. All filtering, counting and paging happens in the database, so filters
 * always search every race, not just the first page.
 *
 * Returns [ 'ids' => [...], 'total' => n, 'pages' => n, 'distance_km' => [ id => km ] ].
 */
function finalap_find_races( array $args ) {
	global $wpdb;
	$table = finalap_index_table();
	list( $where_sql, $distance ) = finalap_race_where( $args );
	// Soonest first, with featured listings at the top of their month. Or nearest first.
	$order = 'distance' === $args['sort'] && $distance
		? 'distance_km ASC, i.sort_date ASC, i.race_id ASC'
		: 'i.ym ASC, i.featured DESC, i.sort_date ASC, i.race_id ASC';
	$select = 'i.race_id' . ( $distance ? ", {$distance} AS distance_km" : '' );
	$limit  = $wpdb->prepare( 'LIMIT %d OFFSET %d', $args['per_page'], ( $args['page'] - 1 ) * $args['per_page'] );
	$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} i WHERE {$where_sql}" ); // phpcs:ignore WordPress.DB
	$rows   = $wpdb->get_results( "SELECT {$select} FROM {$table} i WHERE {$where_sql} ORDER BY {$order} {$limit}" ); // phpcs:ignore WordPress.DB

	$ids  = array();
	$dist = array();
	foreach ( $rows as $row ) {
		$ids[] = (int) $row->race_id;
		if ( isset( $row->distance_km ) ) {
			$dist[ (int) $row->race_id ] = round( (float) $row->distance_km, 1 );
		}
	}
	if ( $ids ) {
		// Load all the fields for these races in one go rather than one query per field.
		_prime_post_caches( $ids, true, true );
	}
	return array(
		'ids'         => $ids,
		'total'       => $total,
		'pages'       => max( 1, (int) ceil( $total / $args['per_page'] ) ),
		'distance_km' => $dist,
	);
}

/**
 * Map pins for every race matching a search (not just one page), up to 5,000.
 * Kept deliberately small, in two queries, so thousands of races don't mean thousands of lookups:
 * [ [ 'id', 'title', 'url', 'lat', 'lng', 'type', 'place' ], … ]
 */
function finalap_find_race_markers( array $args ) {
	global $wpdb;
	$table = finalap_index_table();
	list( $where_sql ) = finalap_race_where( $args );
	// phpcs:disable WordPress.DB -- table names are ours, conditions prepared in finalap_race_where
	$rows = $wpdb->get_results(
		"SELECT i.race_id, i.lat, i.lng, p.post_title, p.post_name, pl.meta_value AS place
		FROM {$table} i
		JOIN {$wpdb->posts} p ON p.ID = i.race_id
		LEFT JOIN {$wpdb->postmeta} pl ON pl.post_id = i.race_id AND pl.meta_key = 'rd_place'
		WHERE {$where_sql} AND i.lat IS NOT NULL
		LIMIT 5000"
	);
	$types = array();
	if ( $rows ) {
		$ids  = implode( ',', array_map( fn( $r ) => (int) $r->race_id, $rows ) );
		$type_rows = $wpdb->get_results(
			"SELECT tr.object_id, MIN(t.name) AS name FROM {$wpdb->term_relationships} tr
			JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'race_type'
			JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tr.object_id IN ({$ids}) GROUP BY tr.object_id"
		);
		foreach ( $type_rows as $t ) {
			$types[ (int) $t->object_id ] = $t->name;
		}
	}
	// phpcs:enable
	$pretty = (bool) get_option( 'permalink_structure' );
	$out    = array();
	foreach ( $rows as $r ) {
		$id = (int) $r->race_id;
		if ( isset( $out[ $id ] ) ) {
			continue; // a race with a duplicated place field
		}
		$out[ $id ] = array(
			'id'    => $id,
			'title' => html_entity_decode( $r->post_title, ENT_QUOTES ),
			'url'   => $pretty ? home_url( user_trailingslashit( 'races/' . $r->post_name ) ) : add_query_arg( 'race', $r->post_name, home_url( '/' ) ),
			'lat'   => (float) $r->lat,
			'lng'   => (float) $r->lng,
			'type'  => $types[ $id ] ?? '',
			'place' => (string) $r->place,
		);
	}
	return array_values( $out );
}
