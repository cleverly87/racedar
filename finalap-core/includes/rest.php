<?php
/**
 * Data API.
 *
 * Public (read-only, cached). Lists are paged: page=n&per_page=n (max 100), with the totals in the
 * X-WP-Total and X-WP-TotalPages headers. Filters are applied before paging, so they search everything.
 *   GET /wp-json/finalap/v1/races         ?region=slug&type=slug&month=YYYY-MM|1-12&from=YYYY-MM-DD&to=YYYY-MM-DD
 *                                         &near=lat,lng&radius=km&sort=date|distance&fast=1&pro=1
 *   GET /wp-json/finalap/v1/athletes      ?q=name, club or event&club=ID&near=lat,lng&radius=km (0 = any)&sort=name|distance
 *   GET /wp-json/finalap/v1/races/search  ?q=name   Upcoming races by name (search boxes)
 *   GET /wp-json/finalap/v1/towns         ?q=name   Towns with a club position (search boxes)
 *
 * Admin (signed in, can edit that content):
 *   GET /wp-json/finalap/v1/lookup        ?type=club|rd_source|athlete|race&q=name
 *
 * Bot (needs the finalap_bot capability, via an Application Password):
 *   GET  /wp-json/finalap/v1/sources/due
 *   POST /wp-json/finalap/v1/sources/{id}/result   {code, health, error, changed}
 *   POST /wp-json/finalap/v1/races/draft           {title, date, month_hint, place, lat, lng, distance, headline, type, region, entry_url, source_id, source_ref}
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', function () {
	$ns = 'finalap/v1';

	register_rest_route( $ns, '/races', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_races',
		'permission_callback' => '__return_true',
	) );

	register_rest_route( $ns, '/athletes', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_athletes',
		'permission_callback' => '__return_true',
	) );

	register_rest_route( $ns, '/races/search', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_race_search',
		'permission_callback' => '__return_true',
	) );

	register_rest_route( $ns, '/towns', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_towns',
		'permission_callback' => '__return_true',
	) );

	register_rest_route( $ns, '/lookup', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_lookup',
		'args'                => array(
			'type' => array( 'required' => true, 'enum' => array( 'club', 'rd_source', 'athlete', 'race' ) ),
		),
		'permission_callback' => function ( WP_REST_Request $req ) {
			$type = get_post_type_object( (string) $req['type'] );
			return $type && current_user_can( $type->cap->edit_posts );
		},
	) );

	$bot = fn() => current_user_can( 'finalap_bot' ) || current_user_can( 'finalap_manage' );

	register_rest_route( $ns, '/sources/due', array(
		'methods'             => 'GET',
		'callback'            => 'finalap_rest_sources_due',
		'permission_callback' => $bot,
	) );

	register_rest_route( $ns, '/sources/(?P<id>\d+)/result', array(
		'methods'             => 'POST',
		'callback'            => 'finalap_rest_source_result',
		'permission_callback' => $bot,
	) );

	register_rest_route( $ns, '/races/draft', array(
		'methods'             => 'POST',
		'callback'            => 'finalap_rest_race_draft',
		'permission_callback' => $bot,
	) );
} );

/** Clear cached API responses whenever races or athletes change. */
add_action( 'save_post', function ( $id, $post ) {
	if ( in_array( $post->post_type, array( 'race', 'athlete', 'club' ), true ) ) {
		update_option( 'finalap_cache_version', time(), false );
	}
}, 20, 2 );

function finalap_cache_key( $name, $args ) {
	return 'finalap_' . $name . '_' . md5( wp_json_encode( $args ) . get_option( 'finalap_cache_version', 0 ) );
}

/** One race as API data. */
function finalap_race_data( $post ) {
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
		'entry_url'  => finalap_go_url( $id, 'entry' ),
		'pro'        => (bool) get_post_meta( $id, 'rd_pro', true ),
		'pro_series' => get_post_meta( $id, 'rd_pro_series', true ),
		'country'    => get_post_meta( $id, 'rd_country', true ),
	);
}

/**
 * Races, filtered and paged in the database (see finalap_find_races). The body is the list of races
 * on the requested page; the X-WP-Total and X-WP-TotalPages headers give the number of matches and pages.
 */
function finalap_rest_races( WP_REST_Request $req ) {
	$args   = finalap_race_args( $req->get_query_params() );
	$key    = finalap_cache_key( 'races', $args );
	$result = get_transient( $key );
	if ( false === $result ) {
		$found  = finalap_find_races( $args );
		$items  = array();
		foreach ( $found['ids'] as $id ) {
			$r = finalap_race_data( get_post( $id ) );
			if ( isset( $found['distance_km'][ $id ] ) ) {
				$r['distance_km'] = $found['distance_km'][ $id ];
			}
			$items[] = $r;
		}
		$result = array( 'items' => $items, 'total' => $found['total'], 'pages' => $found['pages'] );
		set_transient( $key, $result, HOUR_IN_SECONDS );
	}
	return finalap_paged_response( $result );
}

/** A list response with the standard WordPress paging headers. */
function finalap_paged_response( array $result ) {
	$response = rest_ensure_response( $result['items'] );
	$response->header( 'X-WP-Total', (string) (int) $result['total'] );
	$response->header( 'X-WP-TotalPages', (string) (int) $result['pages'] );
	return $response;
}

/** One athlete as API data (published profiles only). */
function finalap_athlete_data( $post ) {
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
		'coach'     => finalap_parse_links( $m( 'coach_links' ) ),
		'socials'   => finalap_parse_links( $m( 'social_links' ), true ),
	);
}

/**
 * Athletes, searched and paged (see finalap_find_athletes). With near=lat,lng each athlete gets
 * club_km: how far their club is from that point (we go by club, as we don't know where athletes live).
 */
function finalap_rest_athletes( WP_REST_Request $req ) {
	$args   = finalap_athlete_args( $req->get_query_params() );
	$key    = finalap_cache_key( 'athletes', $args );
	$result = get_transient( $key );
	if ( false === $result ) {
		$found = finalap_find_athletes( $args );
		$items = array();
		foreach ( $found['ids'] as $id ) {
			$a = finalap_athlete_data( get_post( $id ) );
			if ( $args['near'] ) {
				$a['club_km'] = $found['distance_km'][ $id ] ?? null;
			}
			$items[] = $a;
		}
		$result = array( 'items' => $items, 'total' => $found['total'], 'pages' => $found['pages'] );
		set_transient( $key, $result, HOUR_IN_SECONDS );
	}
	return finalap_paged_response( $result );
}

/** Public: upcoming races (pro included) whose name matches, for the "Which race?" search boxes. */
function finalap_rest_race_search( WP_REST_Request $req ) {
	$q = mb_substr( sanitize_text_field( (string) $req['q'] ), 0, 100 );
	if ( mb_strlen( $q ) < 2 ) {
		return rest_ensure_response( array() );
	}
	$show_pro = finalap_pro_visible();
	$key      = finalap_cache_key( 'race_search', array( $q, (bool) $req['pro'], $show_pro ) );
	if ( false !== ( $out = get_transient( $key ) ) ) {
		return rest_ensure_response( $out );
	}
	global $wpdb;
	$table = finalap_index_table();
	$pro   = ! $show_pro ? ' AND i.pro = 0' : ( $req['pro'] ? ' AND i.pro = 1' : '' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are ours
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT i.race_id FROM {$table} i JOIN {$wpdb->posts} p ON p.ID = i.race_id WHERE i.sort_date >= %s{$pro} AND p.post_title LIKE %s ORDER BY i.sort_date ASC LIMIT 20", wp_date( 'Y-m-d' ), '%' . $wpdb->esc_like( $q ) . '%' ) );
	$out = array();
	foreach ( $ids as $id ) {
		$lat   = get_post_meta( $id, 'rd_lat', true );
		$lng   = get_post_meta( $id, 'rd_lng', true );
		$out[] = array(
			'id'    => (int) $id,
			'label' => finalap_invite_race_label( get_post( $id ) ),
			'lat'   => is_numeric( $lat ) ? (float) $lat : null,
			'lng'   => is_numeric( $lng ) ? (float) $lng : null,
		);
	}
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return rest_ensure_response( $out );
}

/** Public: towns that have a club with a map position, for "nearest town" search boxes. */
function finalap_rest_towns( WP_REST_Request $req ) {
	$q = mb_substr( sanitize_text_field( (string) $req['q'] ), 0, 100 );
	if ( mb_strlen( $q ) < 2 ) {
		return rest_ensure_response( array() );
	}
	$key = finalap_cache_key( 'towns', array( $q ) );
	if ( false === ( $out = get_transient( $key ) ) ) {
		$out = finalap_find_towns( $q );
		set_transient( $key, $out, HOUR_IN_SECONDS );
	}
	return rest_ensure_response( $out );
}

/** Admin: search clubs, sources, athletes or races by name (drafts included) for the edit screens. */
function finalap_rest_lookup( WP_REST_Request $req ) {
	$q     = mb_substr( sanitize_text_field( (string) $req['q'] ), 0, 100 );
	$posts = get_posts( array(
		'post_type'      => $req['type'],
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		's'              => $q,
		'search_columns' => array( 'post_title' ),
		'posts_per_page' => 20,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	) );
	$out = array();
	foreach ( $posts as $p ) {
		$sub = array();
		if ( 'club' === $p->post_type ) {
			$sub[] = get_post_meta( $p->ID, 'rd_town', true );
		} elseif ( 'athlete' === $p->post_type && ( $club = (int) get_post_meta( $p->ID, 'rd_club_id', true ) ) ) {
			$sub[] = get_the_title( $club );
		} elseif ( 'race' === $p->post_type ) {
			$sub[] = get_post_meta( $p->ID, 'rd_date', true );
		}
		if ( 'publish' !== $p->post_status ) {
			$sub[] = get_post_status_object( $p->post_status )->label ?? $p->post_status;
		}
		$out[] = array( 'id' => $p->ID, 'label' => $p->post_title, 'sub' => implode( ' · ', array_filter( $sub ) ) );
	}
	return rest_ensure_response( $out );
}

function finalap_rest_sources_due() {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'rd_source', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $s ) {
		if ( 'Manual' === get_post_meta( $s->ID, 'rd_check_method', true ) || ! finalap_source_is_due( $s->ID ) ) {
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

function finalap_rest_source_result( WP_REST_Request $req ) {
	$id = absint( $req['id'] );
	if ( 'rd_source' !== get_post_type( $id ) ) {
		return new WP_Error( 'not_found', 'No such source', array( 'status' => 404 ) );
	}
	$health = in_array( $req['health'], array( 'green', 'amber', 'red' ), true ) ? $req['health'] : 'amber';
	finalap_store_check( $id, array(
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

function finalap_rest_race_draft( WP_REST_Request $req ) {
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
	finalap_save_fields( $id, 'race', $values );
	if ( $req['type'] ) {
		wp_set_object_terms( $id, sanitize_text_field( (string) $req['type'] ), 'race_type' );
	}
	if ( $req['region'] ) {
		wp_set_object_terms( $id, sanitize_text_field( (string) $req['region'] ), 'region' );
	}
	return rest_ensure_response( array( 'ok' => true, 'id' => $id, 'duplicate' => false ) );
}
