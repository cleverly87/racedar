<?php
/**
 * Nightly source checker.
 *
 * For each source that is due (Automatic or Change-watched), fetch the page and record:
 *  - the HTTP status code, any error, and how many failures in a row;
 *  - a fingerprint of the page text, to spot changes;
 *  - whether the "expected text" is present.
 * Then set a health light: green (fine), amber (changed / moved / blocked / expected text missing),
 * red (gone, or failing 3 nights running). Red sources are emailed to you.
 */

defined( 'ABSPATH' ) || exit;

const RACEDAR_USER_AGENT = 'racedar-checker/0.1 (+%s; running fixtures listing)';

add_action( 'racedar_check_sources', 'racedar_check_due_sources' );

function racedar_check_due_sources() {
	$sources = get_posts( array(
		'post_type'   => 'rd_source',
		'post_status' => 'publish',
		'numberposts' => -1,
		'meta_query'  => array(
			array( 'key' => 'rd_check_method', 'value' => array( 'Automatic', 'Change-watched' ), 'compare' => 'IN' ),
		),
	) );
	$red = array();
	foreach ( $sources as $source ) {
		if ( ! racedar_source_is_due( $source->ID ) ) {
			continue;
		}
		$result = racedar_check_source( $source->ID );
		if ( 'red' === $result['health'] && 'red' !== $result['previous_health'] ) {
			$red[] = $source;
		}
		sleep( 1 ); // be polite between requests
	}
	if ( $red ) {
		$lines = array_map( fn( $s ) => '- ' . $s->post_title . ': ' . get_post_meta( $s->ID, 'rd_last_error', true ) . ' (' . get_edit_post_link( $s->ID, 'raw' ) . ')', $red );
		wp_mail( racedar_notify_email(), '[racedar] ' . count( $red ) . ' source(s) need attention', "These sources turned red overnight:\n\n" . implode( "\n", $lines ) );
	}
	update_option( 'racedar_last_check_run', time(), false );
}

function racedar_source_is_due( $id ) {
	$last = (int) get_post_meta( $id, 'rd_last_checked', true );
	$freq = get_post_meta( $id, 'rd_check_frequency', true ) ?: 'Nightly';
	$gap  = array( 'Nightly' => 20 * HOUR_IN_SECONDS, 'Weekly' => 6 * DAY_IN_SECONDS, 'Monthly' => 27 * DAY_IN_SECONDS )[ $freq ] ?? 20 * HOUR_IN_SECONDS;
	return ( time() - $last ) >= $gap;
}

/** Check one source now. Returns the stored result. */
function racedar_check_source( $id ) {
	$url      = get_post_meta( $id, 'rd_url', true );
	$previous = get_post_meta( $id, 'rd_health', true ) ?: 'grey';
	$fails    = (int) get_post_meta( $id, 'rd_fail_count', true );
	$now      = time();
	$health   = 'green';
	$error    = '';
	$code     = 0;

	if ( ! $url || ! wp_http_validate_url( $url ) ) {
		return racedar_store_check( $id, array( 'code' => 0, 'health' => 'amber', 'error' => 'No address set', 'fail_count' => $fails, 'previous_health' => $previous ) );
	}

	if ( ! racedar_robots_allows( $url ) ) {
		return racedar_store_check( $id, array( 'code' => 0, 'health' => 'amber', 'error' => 'Site asks crawlers not to check this page (robots.txt). Check it by hand or ask permission.', 'fail_count' => $fails, 'previous_health' => $previous ) );
	}

	$response = wp_remote_get( $url, array(
		'timeout'     => 20,
		'redirection' => 0, // handle redirects ourselves so moves can be flagged
		'user-agent'  => sprintf( RACEDAR_USER_AGENT, home_url( '/' ) ),
	) );

	// Follow up to 5 redirects, noting permanent moves.
	$moved_to = '';
	for ( $i = 0; $i < 5 && ! is_wp_error( $response ); $i++ ) {
		$c = (int) wp_remote_retrieve_response_code( $response );
		if ( $c < 300 || $c >= 400 ) {
			break;
		}
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( ! $location ) {
			break;
		}
		$location = WP_Http::make_absolute_url( $location, $url );
		if ( in_array( $c, array( 301, 308 ), true ) && ! $moved_to ) {
			$moved_to = $location;
		}
		$response = wp_remote_get( $location, array( 'timeout' => 20, 'redirection' => 0, 'user-agent' => sprintf( RACEDAR_USER_AGENT, home_url( '/' ) ) ) );
	}

	if ( is_wp_error( $response ) ) {
		$fails++;
		$error  = 'No response: ' . $response->get_error_message();
		$health = $fails >= 3 ? 'red' : 'amber';
	} else {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			$fails = 0;
			$text  = racedar_page_text( $body );
			$print = md5( $text );
			$old   = get_post_meta( $id, 'rd_fingerprint', true );
			if ( $old && $old !== $print ) {
				$health = 'amber';
				$error  = 'Page changed since last check: look for new fixtures, then mark as reviewed.';
				update_post_meta( $id, 'rd_last_changed', $now );
				update_post_meta( $id, 'rd_reviewed', 0 );
			}
			update_post_meta( $id, 'rd_fingerprint', $print );

			$expect = trim( (string) get_post_meta( $id, 'rd_expect_text', true ) );
			if ( $expect && false === stripos( $text, $expect ) ) {
				$health = 'amber';
				$error  = 'Page loaded but the expected text "' . $expect . '" is missing (maintenance page or empty list?).';
			}
			if ( $moved_to ) {
				$health = 'amber';
				$error  = 'Page has moved permanently to ' . $moved_to . ': update the address.';
			}
			if ( 'amber' !== $health && ! get_post_meta( $id, 'rd_reviewed', true ) && get_post_meta( $id, 'rd_last_changed', true ) ) {
				$health = 'amber';
				$error  = 'Changed earlier and not yet reviewed.';
			}
		} elseif ( in_array( $code, array( 404, 410 ), true ) ) {
			$fails++;
			$health = 'red';
			$error  = "Page gone ($code). Often a new season's page: find the new address.";
		} elseif ( in_array( $code, array( 401, 403, 429 ), true ) ) {
			$fails++;
			$health = 'amber';
			$error  = "Blocked or rate-limited ($code). The checker will try less often; consider asking permission.";
			update_post_meta( $id, 'rd_check_frequency', 'Weekly' );
		} else {
			$fails++;
			$error  = "Server problem ($code).";
			$health = $fails >= 3 ? 'red' : 'amber';
		}
	}

	return racedar_store_check( $id, array( 'code' => $code, 'health' => $health, 'error' => $error, 'fail_count' => $fails, 'previous_health' => $previous ) );
}

function racedar_store_check( $id, array $r ) {
	update_post_meta( $id, 'rd_last_checked', time() );
	update_post_meta( $id, 'rd_last_status', $r['code'] );
	update_post_meta( $id, 'rd_last_error', $r['error'] );
	update_post_meta( $id, 'rd_fail_count', $r['fail_count'] );
	update_post_meta( $id, 'rd_health', $r['health'] );
	return $r;
}

/** Visible text of a page, with scripts, styles and whitespace noise removed, for fingerprinting. */
function racedar_page_text( $html ) {
	$html = preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $html );
	$text = wp_strip_all_tags( $html );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 );
	// Ignore things that change on every load, like times and dates in footers.
	$text = preg_replace( '/\b\d{1,2}:\d{2}(:\d{2})?\b/', '', $text );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

/** Basic robots.txt check for our user agent and "*". Cached for a week per host. */
function racedar_robots_allows( $url ) {
	$parts = wp_parse_url( $url );
	if ( empty( $parts['host'] ) ) {
		return true;
	}
	$key   = 'racedar_robots_' . md5( $parts['host'] );
	$rules = get_transient( $key );
	if ( false === $rules ) {
		$res   = wp_remote_get( ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . '/robots.txt', array( 'timeout' => 10 ) );
		$rules = ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) ? wp_remote_retrieve_body( $res ) : '';
		set_transient( $key, $rules, WEEK_IN_SECONDS );
	}
	$path     = ( $parts['path'] ?? '/' ) ?: '/';
	$applies  = false;
	$disallow = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $rules ) as $line ) {
		$line = trim( preg_replace( '/#.*/', '', $line ) );
		if ( preg_match( '/^user-agent:\s*(.+)$/i', $line, $m ) ) {
			$agent   = strtolower( trim( $m[1] ) );
			$applies = ( '*' === $agent || str_starts_with( 'racedar-checker', $agent ) );
		} elseif ( $applies && preg_match( '/^disallow:\s*(.*)$/i', $line, $m ) && '' !== trim( $m[1] ) ) {
			$disallow[] = trim( $m[1] );
		}
	}
	foreach ( $disallow as $rule ) {
		if ( str_starts_with( $path, $rule ) ) {
			return false;
		}
	}
	return true;
}
