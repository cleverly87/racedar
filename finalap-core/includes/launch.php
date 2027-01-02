<?php
/**
 * Launch controls: "coming soon" mode and the Pro races switch.
 *
 * COMING SOON (on until you tick "Site is live" under Settings → finalap)
 *   Anyone not logged in as a finalap team member sees only the coming-soon page, whatever address
 *   they try. The real site is not reachable through any of the usual back doors:
 *     - every page, race, athlete, club and search address       → coming-soon page
 *     - /go/ short links, feeds, sitemaps, ?p=123 style links      → coming-soon page
 *     - the data API (/wp-json/…) for anyone not signed in         → 401
 *     - public forms and admin-ajax for anyone not signed in       → 403
 *     - robots.txt tells search engines to stay away, and every response is marked noindex
 *   Signed-in administrators, editors and race editors see the real site as normal, with a banner.
 *   The finalap bot still works: it signs in to the API with its application password.
 *   The WordPress login page stays reachable (you need it), and sign-ups are always off.
 *
 *   One thing a plugin can't cover: files uploaded to the Media Library are plain files, so anyone
 *   with an exact image address could still open that image. Don't upload anything private.
 *
 * PRO RACES (hidden until you tick "Show Pro races")
 *   Hidden from the public: the menu item, the Pro races page, pro race pages, the elite entry form
 *   and pro races in the API and race search. Team members can still see and build them.
 */

defined( 'ABSPATH' ) || exit;

/** Is the site open to the public? Off by default. */
function finalap_site_is_live() {
	return (bool) get_option( 'finalap_site_live', 0 );
}

/** Can the current person see the unfinished site? (Administrators, editors and race editors.) */
function finalap_can_preview() {
	return is_user_logged_in() && current_user_can( 'finalap_preview' );
}

/** Should the current person see Pro races? */
function finalap_pro_visible() {
	return (bool) get_option( 'finalap_pro_enabled', 0 ) || finalap_can_preview();
}

/* ---------------------------------------------------------------------------------------------
 * Coming soon
 * ------------------------------------------------------------------------------------------- */

function finalap_gate_active() {
	return ! finalap_site_is_live() && ! finalap_can_preview();
}

// The gate runs before anything else that answers a page request (including /go/ redirects).
add_action( 'template_redirect', function () {
	if ( ! finalap_gate_active() || is_robots() ) {
		return;
	}
	finalap_render_coming_soon();
}, 0 );

// Belt and braces for requests that finish before template_redirect (e.g. feeds and trackbacks).
add_action( 'do_feed', 'finalap_feed_gate', 0 );
foreach ( array( 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments' ) as $finalap_feed ) {
	add_action( $finalap_feed, 'finalap_feed_gate', 0 );
}
function finalap_feed_gate() {
	if ( finalap_gate_active() ) {
		finalap_render_coming_soon();
	}
}

// No sitemaps while closed.
add_filter( 'wp_sitemaps_enabled', fn( $on ) => finalap_site_is_live() ? $on : false );

// robots.txt: keep search engines out while closed.
add_filter( 'robots_txt', function ( $txt ) {
	return finalap_site_is_live() ? $txt : "User-agent: *\nDisallow: /\n";
}, 99 );

// Every response says "don't index" while closed (including pages team members see).
add_action( 'send_headers', function () {
	if ( ! finalap_site_is_live() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
	}
} );
add_filter( 'wp_robots', function ( $robots ) {
	if ( ! finalap_site_is_live() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
} );

// Data API: signed-in users only while closed. (The bot signs in with its application password.)
add_filter( 'rest_authentication_errors', function ( $result ) {
	if ( ! empty( $result ) || finalap_site_is_live() || is_user_logged_in() ) {
		return $result;
	}
	return new WP_Error( 'finalap_coming_soon', 'finalap is coming soon.', array( 'status' => 401 ) );
}, 99 );

// Public forms (admin-post.php) and admin-ajax.php: nothing for visitors while closed.
// admin_init only runs for signed-out visitors on those two files: the rest of wp-admin sends them to log in first.
add_action( 'admin_init', function () {
	if ( finalap_site_is_live() || is_user_logged_in() ) {
		return;
	}
	wp_die( 'finalap is coming soon.', 'Coming soon', array( 'response' => 403 ) );
}, 0 );

// No public sign-ups, ever: finalap holds no visitor accounts.
add_filter( 'pre_option_users_can_register', '__return_zero' );

/** The coming-soon page. Self-contained: no theme, no scripts, nothing loaded from elsewhere. */
function finalap_render_coming_soon() {
	nocache_headers();
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	$mark = function_exists( 'finalap_logo_svg' ) ? finalap_logo_svg( true, 72 ) : '';
	$name = esc_html( get_bloginfo( 'name' ) ?: 'finalap' );
	?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo $name; // phpcs:ignore -- escaped above ?>: coming soon</title>
<style>
	html, body { height: 100%; margin: 0; }
	body { background: #14213D; color: #fff; font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; display: flex; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box; }
	main { max-width: 560px; text-align: center; }
	.mark { display: inline-block; margin-bottom: 24px; }
	h1 { font-size: clamp(40px, 8vw, 64px); letter-spacing: -0.03em; margin: 0; font-weight: 800; line-height: 1; }
	h1 span { color: #FF9A6B; }
	.tag { font-size: 14px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #F2A27E; margin: 18px 0 0; }
	p { font-size: 18px; line-height: 1.55; color: #C9D3E6; margin: 20px 0 0; }
	.lanes { margin: 36px auto 0; height: 6px; max-width: 280px; border-radius: 6px; background: linear-gradient(90deg, rgba(255,255,255,.15) 0 70%, #C2410C 70% 100%); }
</style>
</head>
<body>
<main>
	<div class="mark"><?php echo $mark; // phpcs:ignore -- our own SVG ?></div>
	<h1>fina<span>l</span>ap</h1>
	<p class="tag">Coming soon</p>
	<p>Every race in one place: road, track, cross country, trail and indoor, starting in Wales. We're on the final lap of building it.</p>
	<div class="lanes" aria-hidden="true"></div>
</main>
</body>
</html>
	<?php
	exit;
}

/* Reminder for the team while the site is closed. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( finalap_site_is_live() || ! finalap_can_preview() ) {
		return;
	}
	$bar->add_node( array(
		'id'    => 'finalap-coming-soon',
		'title' => 'Coming soon mode: public can’t see the site',
		'href'  => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=finalap' ) : false,
		'meta'  => array( 'class' => 'finalap-coming-soon' ),
	) );
}, 100 );
add_action( 'wp_head', 'finalap_admin_bar_style' );
add_action( 'admin_head', 'finalap_admin_bar_style' );
function finalap_admin_bar_style() {
	if ( ! finalap_site_is_live() && is_admin_bar_showing() ) {
		echo '<style>#wpadminbar .finalap-coming-soon > .ab-item { background: #C2410C !important; color: #fff !important; font-weight: 600; }</style>';
	}
}

/* ---------------------------------------------------------------------------------------------
 * Pro races switch
 * ------------------------------------------------------------------------------------------- */

// Pro races page and pro race pages: "not found" for the public while hidden.
add_action( 'template_redirect', function () {
	if ( finalap_pro_visible() ) {
		return;
	}
	$is_pro_page = is_page( 'pro-races' ) || ( is_singular( 'race' ) && get_post_meta( get_queried_object_id(), 'rd_pro', true ) );
	if ( $is_pro_page ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 1 );
