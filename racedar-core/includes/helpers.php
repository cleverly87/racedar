<?php
/**
 * Small shared helpers: times, distances, field estimates.
 */

defined( 'ABSPATH' ) || exit;

/** Headline distances a race can be filed under, with fast-field thresholds in seconds. */
function racedar_distances() {
	return array(
		'5k'       => array( 'label' => '5km', 'fast' => 15 * 60 ),
		'10k'      => array( 'label' => '10km', 'fast' => 30 * 60 ),
		'10mile'   => array( 'label' => '10 miles', 'fast' => 60 * 60 ),
		'half'     => array( 'label' => 'Half marathon', 'fast' => 70 * 60 ),
		'marathon' => array( 'label' => 'Marathon', 'fast' => 0 ),
		'other'    => array( 'label' => 'Other', 'fast' => 0 ),
	);
}

/** Parse "28:21", "1:02:30" or "13:33.60" into seconds (float). Returns null if invalid. */
function racedar_parse_time( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || ! preg_match( '/^\d{1,2}(:\d{1,2}){1,2}(\.\d+)?$/', $value ) ) {
		return null;
	}
	$fraction = 0.0;
	if ( false !== strpos( $value, '.' ) ) {
		list( $value, $frac ) = explode( '.', $value, 2 );
		$fraction = (float) ( '0.' . $frac );
	}
	$parts = array_map( 'intval', explode( ':', $value ) );
	$secs  = 0;
	foreach ( $parts as $p ) {
		$secs = $secs * 60 + $p;
	}
	return $secs + $fraction;
}

/** Format seconds as m:ss or h:mm:ss. */
function racedar_format_time( $secs ) {
	$secs = (int) round( $secs );
	$h    = intdiv( $secs, 3600 );
	$m    = intdiv( $secs % 3600, 60 );
	$s    = $secs % 60;
	return $h ? sprintf( '%d:%02d:%02d', $h, $m, $s ) : sprintf( '%d:%02d', $m, $s );
}

/**
 * Parse the top 5 text box. One finisher per line:
 *   2026 | W | 1 | Name | Club | 33:10
 * Returns array[year]['W'|'M'] = list of [pos, name, club, time].
 */
function racedar_parse_top5( $text ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$cols = array_map( 'trim', explode( '|', $line ) );
		if ( count( $cols ) < 6 || ! ctype_digit( $cols[0] ) ) {
			continue;
		}
		$cat = strtoupper( substr( $cols[1], 0, 1 ) ) === 'M' ? 'M' : 'W';
		$out[ $cols[0] ][ $cat ][] = array( (int) $cols[2], $cols[3], $cols[4], $cols[5] );
	}
	krsort( $out );
	foreach ( $out as $year => $cats ) {
		foreach ( $cats as $cat => $rows ) {
			usort( $rows, fn( $a, $b ) => $a[0] <=> $b[0] );
			$out[ $year ][ $cat ] = array_slice( $rows, 0, 5 );
		}
	}
	return $out;
}

/**
 * Parse the field benchmarks text box. One year per line:
 *   2026 | finishers | winner | 10% | 25% | 50% | 75% | 90%
 * Returns array[year] = ['n' => int, 't' => [6 times in seconds]].
 */
function racedar_parse_field( $text ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$cols = array_map( 'trim', explode( '|', $line ) );
		if ( count( $cols ) < 8 || ! ctype_digit( $cols[0] ) || ! ctype_digit( $cols[1] ) ) {
			continue;
		}
		$times = array();
		foreach ( array_slice( $cols, 2, 6 ) as $t ) {
			$s = racedar_parse_time( $t );
			if ( null === $s ) {
				continue 2;
			}
			$times[] = $s;
		}
		$out[ $cols[0] ] = array( 'n' => (int) $cols[1], 't' => $times );
	}
	krsort( $out );
	return $out;
}

/** Most recent field benchmarks for a race, or null. */
function racedar_latest_field( $post_id ) {
	$field = racedar_parse_field( get_post_meta( $post_id, 'rd_field', true ) );
	if ( ! $field ) {
		return null;
	}
	$year = array_key_first( $field );
	return array( 'year' => (int) $year ) + $field[ $year ];
}

/** Parse "Label | URL" lines (coach links) or "Instagram | Label | URL" lines (socials). */
function racedar_parse_links( $text, $with_type = false ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$cols = array_map( 'trim', explode( '|', $line ) );
		if ( $with_type && count( $cols ) >= 3 ) {
			$type = in_array( strtolower( $cols[0] ), array( 'youtube', 'instagram' ), true ) ? ucfirst( strtolower( $cols[0] ) ) : null;
			if ( $type === 'Youtube' ) {
				$type = 'YouTube';
			}
			if ( $type && wp_http_validate_url( $cols[2] ) ) {
				$out[] = array( 'type' => $type, 'label' => $cols[1], 'url' => esc_url_raw( $cols[2] ) );
			}
		} elseif ( ! $with_type && count( $cols ) >= 2 && wp_http_validate_url( $cols[1] ) ) {
			$out[] = array( 'label' => $cols[0], 'url' => esc_url_raw( $cols[1] ) );
		}
	}
	return $out;
}

/** Distance between two points in km (haversine). */
function racedar_distance_km( $lat1, $lng1, $lat2, $lng2 ) {
	$r    = 6371;
	$dlat = deg2rad( $lat2 - $lat1 );
	$dlng = deg2rad( $lng2 - $lng1 );
	$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlng / 2 ) ** 2;
	return 2 * $r * asin( min( 1, sqrt( $a ) ) );
}

/** Email address that receives forms and alerts. */
function racedar_notify_email() {
	$email = get_option( 'racedar_notify_email' );
	return is_email( $email ) ? $email : get_option( 'admin_email' );
}

/**
 * Meta query clause for the pro/community split.
 * $pro true = pro races only; false = everything else (including races with no flag set).
 */
function racedar_pro_meta_query( $pro = false ) {
	if ( $pro ) {
		return array( 'key' => 'rd_pro', 'value' => 1 );
	}
	return array(
		'relation' => 'OR',
		array( 'key' => 'rd_pro', 'compare' => 'NOT EXISTS' ),
		array( 'key' => 'rd_pro', 'value' => 1, 'compare' => '!=' ),
	);
}

/**
 * The visitor's IP, for rate limits only (never stored: it's hashed into a short-lived key).
 * Behind Cloudflare, add define( 'RACEDAR_BEHIND_CLOUDFLARE', true ); to wp-config.php.
 */
function racedar_client_ip() {
	if ( defined( 'RACEDAR_BEHIND_CLOUDFLARE' ) && RACEDAR_BEHIND_CLOUDFLARE && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} else {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/** A hashed, salted key for an IP so raw addresses are never written to the database. */
function racedar_ip_key( $prefix ) {
	return $prefix . md5( wp_salt( 'nonce' ) . racedar_client_ip() );
}

/**
 * Race contacts, one per line "Label | email, phone or web address".
 * Returns [ [ 'label' => …, 'text' => …, 'href' => mailto:/tel:/https:// or '' ], … ]
 */
function racedar_parse_contacts( $text ) {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		$value = $parts[1] ?? $parts[0];
		$label = isset( $parts[1] ) ? $parts[0] : 'Contact';
		if ( '' === $value ) {
			continue;
		}
		if ( is_email( $value ) ) {
			$href = 'mailto:' . $value;
		} elseif ( preg_match( '#^https?://#i', $value ) ) {
			$href = $value;
		} elseif ( preg_match( '/^\+?[0-9 ()-]{7,}$/', $value ) ) {
			$href = 'tel:' . preg_replace( '/[^0-9+]/', '', $value );
		} else {
			$href = '';
		}
		$out[] = array( 'label' => $label, 'text' => $value, 'href' => $href );
	}
	return $out;
}

/** How elite athletes get into a pro race, in words. */
function racedar_elite_route_label( $race_id ) {
	$routes = array(
		'entry'     => 'through the race entry site',
		'organiser' => 'contact the organiser or elite coordinator',
		'agent'     => 'only through an athlete representative',
	);
	return ucfirst( $routes[ get_post_meta( $race_id, 'rd_elite_route', true ) ] ?? 'not known yet. Ask us and we\'ll find out' );
}
