<?php
/**
 * Data API.
 *
 * Public (read-only, cached):
 *   GET /wp-json/racedar/v1/races      ?region=slug&type=slug&month=1-12&near=lat,lng&radius=km&fast=1&limit=n
 *   GET /wp-json/racedar/v1/athletes   ?club=ID
 *
 * Bot (needs the racedar_bot capability, via an Application Password):
 *   GET  /wp-json/racedar/v1/sources/due
 *   POST /wp-json/racedar/v1/sources/{id}/result   {code, health, error, changed}
 *   POST /wp-json/racedar/v1/races/draft           {title, date, month_hint, place, lat, lng, distance, headline, type, region, entry_url, source_id, source_ref}
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', function () {
	$ns = 'racedar/v1';

	register_rest_route( $ns, '/races', array(
		'methods'             => 'GET',
		'callback'            => 'racedar_rest_races',
		'permission_callback' => '__return_true',
	) );

	register_rest_route( $ns, '/athletes', array(
		'methods'             => 'GET',
		'callback'            => 'racedar_rest_athletes',
		'permission_callback' => '__return_true',
	) );

	$bot = fn() => current_user_can( 'racedar_bot' ) || current_user_can( 'racedar_manage' );

	register_rest_route( $ns, '/sources/due', array(
		'methods'             => 'GET',
		'callback'            => 'racedar_rest_sources_due',
		'permission_callback' => $bot,
	) );

	register_rest_route( $ns, '/sources/(?P<id>\d+)/result', array(
		'methods'             => 'POST',
		'callback'            => 'racedar_rest_source_result',
		'permission_callback' => $bot,
	) );

	register_rest_route( $ns, '/races/draft', array(
		'methods'             => 'POST',
		'callback'            => 'racedar_rest_race_draft',
		'permission_callback' => $bot,
	) );
} );

/** Clear cached API responses whenever races or athletes change. */
add_action( 'save_post', function ( $id, $post ) {
	if ( in_array( $post->post_type, array( 'race', 'athlete', 'club' ), true ) ) {
		update_option( 'racedar_cache_version', time(), false );
	}
}, 20, 2 );

function racedar_cache_key( $name, $args ) {
	return 'racedar_' . $name . '_' . md5( wp_json_encode( $args ) . get_option( 'racedar_cache_version', 0 ) );
}

/** One race as API data. */
function racedar_race_data( $post ) {
	$id    = $post->ID;
	$date  = get_post_meta( $id, 'rd_date', true );
	$month = $date ? (int) substr( $date, 5, 2 ) : (int) get_post_meta( $id, 'rd_month_hint', true );
	$types = wp_get_post_terms( $id, 'race_type', array( 'fields' => 'names' ) );
	$regs  = wp_get_post_terms( $id, 'region' );
	$reg   = $regs ? $regs[0] : null;
	foreach ( $regs as $r ) {
		if ( $r->parent ) {
			$reg = $r; // prefer the most specific region
		}
	}
	return array(
		'id'         => $id,
		'title'      => get_the_title( $post ),
		'url'        => get_permalink( $post ),
		'date'       => $date ?: null,
		'month'      => $month ?: null,
		'day'        => $date ? (int) substr( $date, 8, 2 ) : null,
		'date_note'  => get_post_meta( $id, 'rd_date_note', true ),
		'place'      => get_post_meta( $id, 'rd_place', true ),
		'lat'        => is_numeric( get_post_meta( $id, 'rd_lat', true ) ) ? (float) get_post_meta( $id, 'rd_lat', true ) : null,
		'lng'        => is_numeric( get_post_meta( $id, 'rd_lng', true ) ) ? (float) get_post_meta( $id, 'rd_lng', true ) : null,
		'distance'   => get_post_meta( $id, 'rd_distance', true ),
		'headline'   => get_post_meta( $id, 'rd_headline', true ) ?: 'other',
		'type'       => is_wp_error( $types ) || ! $types ? '' : $types[0],
		'region'     => $reg ? $reg->name : '',
		'region_slug'=> $reg ? $reg->slug : '',
		'licensed'   => (bool) get_post_meta( $id, 'rd_licensed', true ),
		'fast'       => (bool) get_post_meta( $id, 'rd_fast', true ),
		'featured'   => (bool) get_post_meta( $id, 'rd_featured', true ),
		'entry_url'  => racedar_go_url( $id, 'entry' ),
		'pro'        => (bool) get_post_meta( $id, 'rd_pro', true ),
		'pro_series' => get_post_meta( $id, 'rd_pro_series', true ),
		'country'    => get_post_meta( $id, 'rd_country', true ),
	);
}

function racedar_rest_races( WP_REST_Request $req ) {
	$args = array(
		'region' => sanitize_title( (string) $req['region'] ),
		'type'   => sanitize_title( (string) $req['type'] ),
		'month'  => absint( $req['month'] ),
		'near'   => preg_match( '/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', (string) $req['near'] ) ? (string) $req['near'] : '',
		'radius' => min( 400, max( 1, absint( $req['radius'] ?: 50 ) ) ),
		'fast'   => (bool) $req['fast'],
		'pro'    => (bool) $req['pro'],
		'limit'  => min( 500, max( 1, absint( $req['limit'] ?: 500 ) ) ),
	);
	$key    = racedar_cache_key( 'races', $args );
	$cached = get_transient( $key );
	if ( false !== $cached ) {
		return rest_ensure_response( $cached );
	}

	$tax = array();
	if ( $args['region'] ) {
		$tax[] = array( 'taxonomy' => 'region', 'field' => 'slug', 'terms' => $args['region'], 'include_children' => true );
	}
	if ( $args['type'] ) {
		$tax[] = array( 'taxonomy' => 'race_type', 'field' => 'slug', 'terms' => $args['type'] );
	}
	$meta = array( array( 'key' => 'rd_sort_date', 'value' => gmdate( 'Y-m-d', strtotime( '-1 day' ) ), 'compare' => '>=' ) );
	if ( $args['fast'] ) {
		$meta[] = array( 'key' => 'rd_fast', 'value' => 1 );
	}
	// Pro races live in their own section: left out unless asked for with ?pro=1.
	$meta[] = racedar_pro_meta_query( $args['pro'] );
	$posts = get_posts( array(
		'post_type'      => 'race',
		'post_status'    => 'publish',
		'posts_per_page' => 1000,
		'tax_query'      => $tax,
		'meta_query'     => $meta,
		'meta_key'       => 'rd_sort_date',
		'orderby'        => 'meta_value',
		'order'          => 'ASC',
	) );

	$out = array();
	foreach ( $posts as $p ) {
		$r = racedar_race_data( $p );
		if ( $args['month'] && $r['month'] !== $args['month'] ) {
			continue;
		}
		if ( $args['near'] ) {
			if ( null === $r['lat'] ) {
				continue;
			}
			list( $lat, $lng ) = array_map( 'floatval', explode( ',', $args['near'] ) );
			$r['distance_km'] = round( racedar_distance_km( $lat, $lng, $r['lat'], $r['lng'] ), 1 );
			if ( $r['distance_km'] > $args['radius'] ) {
				continue;
			}
		}
		$out[] = $r;
		if ( count( $out ) >= $args['limit'] ) {
			break;
		}
	}
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return rest_ensure_response( $out );
}

/** One athlete as API data (published profiles only). */
function racedar_athlete_data( $post ) {
	$id   = $post->ID;
	$club = (int) get_post_meta( $id, 'rd_club_id', true );
	$m    = fn( $k ) => get_post_meta( $id, 'rd_' . $k, true );
	return array(
		'id'        => $id,
		'name'      => get_the_title( $post ),
		'url'       => get_permalink( $post ),
		'club'      => $club ? get_the_title( $club ) : '',
		'club_id'   => $club,
		'category'  => $m( 'category' ),
		'events'    => $m( 'events' ),
		'k5_track'  => $m( 'k5_track' ),
		'k5_road'   => $m( 'k5_road' ),
		'k10_track' => $m( 'k10_track' ),
		'k10_road'  => $m( 'k10_road' ),
		'extra'     => array_values( array_filter( array(
			$m( 'extra1_label' ) ? array( 'label' => $m( 'extra1_label' ), 'value' => $m( 'extra1' ) ) : null,
			$m( 'extra2_label' ) ? array( 'label' => $m( 'extra2_label' ), 'value' => $m( 'extra2' ) ) : null,
		) ) ),
		'highlight' => $m( 'highlight' ),
		'coach'     => racedar_parse_links( $m( 'coach_links' ) ),
		'socials'   => racedar_parse_links( $m( 'social_links' ), true ),
	);
}

function racedar_rest_athletes( WP_REST_Request $req ) {
	$club = absint( $req['club'] );
	$key  = racedar_cache_key( 'athletes', array( $club ) );
	if ( false !== ( $cached = get_transient( $key ) ) ) {
		return rest_ensure_response( $cached );
	}
	$q = array( 'post_type' => 'athlete', 'post_status' => 'publish', 'posts_per_page' => 1000, 'orderby' => 'title', 'order' => 'ASC' );
	if ( $club ) {
		$q['meta_query'] = array( array( 'key' => 'rd_club_id', 'value' => $club ) );
	}
	$out = array_map( 'racedar_athlete_data', get_posts( $q ) );
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return rest_ensure_response( $out );
}

function racedar_rest_sources_due() {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'rd_source', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $s ) {
		if ( 'Manual' === get_post_meta( $s->ID, 'rd_check_method', true ) || ! racedar_source_is_due( $s->ID ) ) {
			continue;
		}
		$out[] = array(
			'id'          => $s->ID,
			'name'        => $s->post_title,
			'url'         => get_post_meta( $s->ID, 'rd_url', true ),
			'method'      => get_post_meta( $s->ID, 'rd_check_method', true ),
			'format'      => get_post_meta( $s->ID, 'rd_format', true ),
			'expect_text' => get_post_meta( $s->ID, 'rd_expect_text', true ),
		);
	}
	return rest_ensure_response( $out );
}

function racedar_rest_source_result( WP_REST_Request $req ) {
	$id = absint( $req['id'] );
	if ( 'rd_source' !== get_post_type( $id ) ) {
		return new WP_Error( 'not_found', 'No such source', array( 'status' => 404 ) );
	}
	$health = in_array( $req['health'], array( 'green', 'amber', 'red' ), true ) ? $req['health'] : 'amber';
	racedar_store_check( $id, array(
		'code'       => absint( $req['code'] ),
		'health'     => $health,
		'error'      => sanitize_text_field( (string) $req['error'] ),
		'fail_count' => 'green' === $health ? 0 : (int) get_post_meta( $id, 'rd_fail_count', true ) + 1,
	) );
	if ( $req['changed'] ) {
		update_post_meta( $id, 'rd_last_changed', time() );
		update_post_meta( $id, 'rd_reviewed', 0 );
	}
	return rest_ensure_response( array( 'ok' => true ) );
}

function racedar_rest_race_draft( WP_REST_Request $req ) {
	$title = sanitize_text_field( (string) $req['title'] );
	if ( ! $title ) {
		return new WP_Error( 'missing_title', 'A title is required', array( 'status' => 400 ) );
	}
	// Duplicate check: same source reference, or same title on the same date.
	$ref   = sanitize_text_field( (string) $req['source_ref'] );
	$query = array( 'post_type' => 'race', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' );
	if ( $ref ) {
		$query['meta_query'] = array( array( 'key' => 'rd_source_ref', 'value' => $ref ) );
	} else {
		$query['title']      = $title;
		$query['meta_query'] = array( array( 'key' => 'rd_date', 'value' => sanitize_text_field( (string) $req['date'] ) ) );
	}
	$existing = get_posts( $query );
	if ( $existing ) {
		return rest_ensure_response( array( 'ok' => true, 'id' => $existing[0], 'duplicate' => true ) );
	}

	$id = wp_insert_post( array( 'post_type' => 'race', 'post_status' => 'draft', 'post_title' => $title ), true );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$values = array();
	foreach ( array( 'date', 'month_hint', 'date_note', 'place', 'lat', 'lng', 'distance', 'headline', 'entry_url', 'organiser_url', 'source_id', 'source_ref' ) as $k ) {
		if ( null !== $req[ $k ] ) {
			$values[ $k ] = (string) $req[ $k ];
		}
	}
	racedar_save_fields( $id, 'race', $values );
	if ( $req['type'] ) {
		wp_set_object_terms( $id, sanitize_text_field( (string) $req['type'] ), 'race_type' );
	}
	if ( $req['region'] ) {
		wp_set_object_terms( $id, sanitize_text_field( (string) $req['region'] ), 'region' );
	}
	return rest_ensure_response( array( 'ok' => true, 'id' => $id, 'duplicate' => false ) );
}
