<?php
/**
 * Security hardening. This covers what the code can do; the hosting, wp-config.php and account
 * steps are in docs/SECURITY.md. Every item here is standard WordPress hardening practice.
 *
 *  1. Security headers on every page (and a Content Security Policy: off / report-only / enforce).
 *  2. No file editing from the dashboard; WordPress version hidden.
 *  3. XML-RPC switched off (an old remote-publishing interface, a common brute-force target).
 *  4. Usernames not exposed (author pages, REST user list, oEmbed, sitemaps).
 *  5. Login protection: vague error messages, lockout after 5 failed attempts for 15 minutes.
 *  6. Application passwords only for the racedar bot account.
 *  7. /.well-known/security.txt so people can report problems responsibly.
 */

defined( 'ABSPATH' ) || exit;

/* 2. No theme/plugin file editor in the dashboard (code changes only come from GitHub). */
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

/* 1. Security headers. */
function racedar_security_headers() {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Cross-Origin-Opener-Policy: same-origin' );
	// Geolocation is used by "Use my location"; everything else is off.
	header( 'Permissions-Policy: geolocation=(self), camera=(), microphone=(), payment=(), usb=(), magnetometer=(), gyroscope=()' );
	if ( is_ssl() && get_option( 'racedar_hsts', 0 ) ) {
		header( 'Strict-Transport-Security: max-age=31536000' );
	}
}
add_action( 'send_headers', 'racedar_security_headers' );
add_action( 'login_init', 'racedar_security_headers' );
add_action( 'admin_init', 'racedar_security_headers' );

/** Content Security Policy for the public site. Filter "racedar_csp" to add a source. */
function racedar_csp() {
	$policy = array(
		'default-src'     => array( "'self'" ),
		// 'unsafe-inline' is needed because WordPress core prints small inline scripts.
		'script-src'      => array( "'self'", "'unsafe-inline'", 'https://cdn.jsdelivr.net' ),
		'style-src'       => array( "'self'", "'unsafe-inline'", 'https://cdn.jsdelivr.net' ),
		'img-src'         => array( "'self'", 'data:', 'https://*.tile.openstreetmap.org', 'https://secure.gravatar.com' ),
		'font-src'        => array( "'self'", 'data:' ),
		'connect-src'     => array( "'self'" ),
		'frame-src'       => array( "'self'", 'https://www.youtube-nocookie.com', 'https://www.youtube.com' ),
		'frame-ancestors' => array( "'self'" ),
		'base-uri'        => array( "'self'" ),
		'form-action'     => array( "'self'" ),
		'object-src'      => array( "'none'" ),
	);
	$policy = apply_filters( 'racedar_csp', $policy );
	$parts  = array();
	foreach ( $policy as $directive => $sources ) {
		$parts[] = $directive . ' ' . implode( ' ', array_unique( $sources ) );
	}
	if ( is_ssl() ) {
		$parts[] = 'upgrade-insecure-requests';
	}
	return implode( '; ', $parts );
}

add_action( 'send_headers', function () {
	$mode = get_option( 'racedar_csp_mode', 'report' );
	if ( headers_sent() || is_admin() || 'off' === $mode ) {
		return;
	}
	header( ( 'enforce' === $mode ? 'Content-Security-Policy: ' : 'Content-Security-Policy-Report-Only: ' ) . racedar_csp() );
} );

/* 3. XML-RPC off. (docs/SECURITY.md also blocks the file at server level.) */
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter( 'wp_headers', function ( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
} );
remove_action( 'wp_head', 'rsd_link' );

/* 4. Don't expose usernames. */
add_action( 'template_redirect', function () {
	// phpcs:ignore WordPress.Security.NonceVerification
	if ( ! is_user_logged_in() && ( is_author() || isset( $_GET['author'] ) ) ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}, 1 );

add_filter( 'rest_endpoints', function ( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
	}
	return $endpoints;
} );

add_filter( 'oembed_response_data', function ( $data ) {
	unset( $data['author_name'], $data['author_url'] );
	return $data;
} );

add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );

/* 5. Login protection. */
add_filter( 'login_errors', function () {
	return 'Those details are not right. Please try again.';
} );

define( 'RACEDAR_LOGIN_MAX', 5 );
define( 'RACEDAR_LOGIN_LOCK', 15 * MINUTE_IN_SECONDS );

add_filter( 'authenticate', function ( $user ) {
	if ( (int) get_transient( racedar_ip_key( 'racedar_lf_' ) ) >= RACEDAR_LOGIN_MAX ) {
		return new WP_Error( 'racedar_locked', sprintf( 'Too many failed attempts. Try again in %d minutes.', RACEDAR_LOGIN_LOCK / MINUTE_IN_SECONDS ) );
	}
	return $user;
}, 30 );

add_action( 'wp_login_failed', function () {
	$key = racedar_ip_key( 'racedar_lf_' );
	$n   = (int) get_transient( $key ) + 1;
	set_transient( $key, $n, RACEDAR_LOGIN_LOCK );
	if ( RACEDAR_LOGIN_MAX === $n ) {
		$day = 'racedar_lockouts_' . wp_date( 'Ymd' );
		set_transient( $day, (int) get_transient( $day ) + 1, 2 * DAY_IN_SECONDS );
	}
} );

add_action( 'wp_login', function () {
	delete_transient( racedar_ip_key( 'racedar_lf_' ) );
} );

/* 6. Application passwords: only the racedar bot uses them. */
add_filter( 'wp_is_application_passwords_available_for_user', function ( $available, $user ) {
	return $available && user_can( $user, 'racedar_bot' );
}, 10, 2 );

/* 7. security.txt (RFC 9116). */
add_action( 'parse_request', function () {
	$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
	if ( '/.well-known/security.txt' !== $path ) {
		return;
	}
	$email = get_option( 'racedar_security_email' ) ?: racedar_notify_email();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo 'Contact: mailto:' . esc_html( $email ) . "\n";
	echo 'Expires: ' . esc_html( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '+1 year' ) ) ) . "\n";
	echo "Preferred-Languages: en, cy\n";
	echo 'Canonical: ' . esc_url( home_url( '/.well-known/security.txt' ) ) . "\n";
	exit;
} );

/* Checklist shown on Settings → racedar. */
function racedar_security_checks() {
	$admins     = get_users( array( 'role' => 'administrator', 'fields' => array( 'user_login' ) ) );
	$has_admin  = in_array( 'admin', wp_list_pluck( $admins, 'user_login' ), true );
	$two_factor = class_exists( 'Two_Factor_Core' ) || defined( 'WORDFENCE_LS_VERSION' );
	return array(
		array( is_ssl() || 0 === strpos( home_url(), 'https://' ), 'Site runs on HTTPS', 'Turn on SSL in cPanel and set the site address to https:// (Settings → General).' ),
		array( DISALLOW_FILE_EDIT, 'Dashboard file editor off', 'Set by racedar automatically.' ),
		array( ! ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY && defined( 'WP_DEBUG' ) && WP_DEBUG ), 'Errors not shown to visitors', "In wp-config.php: define( 'WP_DEBUG_DISPLAY', false );" ),
		array( ! $has_admin, 'No account called "admin"', 'Create a new administrator with a different username, log in as it and delete "admin".' ),
		array( $two_factor, 'Two-factor login available', 'Install the "Two-Factor" plugin and turn it on for every administrator and editor.' ),
		array( count( $admins ) <= 2, 'Two administrators or fewer (' . count( $admins ) . ' now)', 'Give helpers the Editor or Race editor role instead.' ),
		array( 'enforce' === get_option( 'racedar_csp_mode', 'report' ), 'Content Security Policy enforced', 'Check the browser console on staging for "Content-Security-Policy" warnings, then switch to Enforce below.' ),
		array( (bool) get_option( 'racedar_hsts', 0 ), 'HTTPS enforced in browsers (HSTS)', 'Once HTTPS has worked for a week, tick HSTS below.' ),
		array( (bool) get_option( 'racedar_notify_email' ), 'Alert email set', 'Add an email above so you get alerts.' ),
	);
}
