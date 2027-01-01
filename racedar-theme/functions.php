<?php
/**
 * racedar theme setup and template helpers.
 */

defined( 'ABSPATH' ) || exit;

define( 'RACEDAR_THEME_VERSION', '0.2.0' );

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'racedar', get_stylesheet_uri(), array(), RACEDAR_THEME_VERSION );

	$deps = array();
	if ( is_post_type_archive( 'race' ) || is_tax( array( 'race_type', 'region' ) ) ) {
		// Leaflet map library. Map tiles come from OpenStreetMap (see README: tile usage policy).
		// The deploy workflow puts a copy in assets/vendor/leaflet, so visitors never load it from a third party.
		$local = file_exists( get_theme_file_path( 'assets/vendor/leaflet/leaflet.js' ) );
		$base  = $local ? get_theme_file_uri( 'assets/vendor/leaflet/' ) : 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/';
		wp_enqueue_style( 'leaflet', $base . 'leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'leaflet', $base . 'leaflet.js', array(), '1.9.4', true );
		$deps[] = 'leaflet';
	}
	if ( wp_script_is( 'racedar-lookup', 'registered' ) ) {
		$deps[] = 'racedar-lookup'; // search boxes, from the racedar core plugin
	}
	wp_enqueue_script( 'racedar', get_theme_file_uri( 'assets/js/racedar.js' ), $deps, RACEDAR_THEME_VERSION, true );
	wp_localize_script( 'racedar', 'racedarData', array(
		'api'   => esc_url_raw( rest_url( 'racedar/v1/' ) ),
		'races' => esc_url_raw( get_post_type_archive_link( 'race' ) ?: home_url( '/races/' ) ),
		'towns' => racedar_towns(),
	) );
} );

/** Preset areas for "races near you" (rounded positions, no exact locations stored). */
function racedar_towns() {
	return array(
		array( 'Swansea', 51.62, -3.94 ), array( 'Cardiff', 51.48, -3.18 ), array( 'Newport', 51.58, -3.00 ),
		array( 'Carmarthen', 51.86, -4.31 ), array( 'Llanelli', 51.68, -4.16 ), array( 'Bridgend', 51.50, -3.58 ),
		array( 'Merthyr Tydfil', 51.75, -3.38 ), array( 'Aberystwyth', 52.41, -4.08 ), array( 'Haverfordwest', 51.80, -4.97 ),
		array( 'Brecon', 51.95, -3.39 ), array( 'Bangor', 53.23, -4.13 ), array( 'Wrexham', 53.05, -2.99 ),
	);
}

/**
 * The race finder and the legends page run their own paged searches, so WordPress's built-in
 * query for those archives only needs to confirm the page exists. Keep it to one row.
 */
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() && $q->is_main_query() && ( $q->is_post_type_archive( array( 'race', 'athlete' ) ) || $q->is_tax( array( 'race_type', 'region' ) ) ) ) {
		$q->set( 'posts_per_page', 1 );
		$q->set( 'no_found_rows', true );
	}
} );

/** Finder page link with these filters (empty values left out). Paging uses ?pg= so it never clashes with WordPress's own /page/2/. */
function racedar_finder_link( array $params ) {
	$base = get_post_type_archive_link( 'race' ) ?: home_url( '/races/' );
	return add_query_arg( array_map( 'rawurlencode', array_filter( $params, fn( $v ) => '' !== (string) $v && false !== $v && null !== $v ) ), $base );
}

/** The next 12 months, for the finder's month filter: [ 'YYYY-MM' => 'January 2027', … ] */
function racedar_next_months() {
	$out   = array();
	$start = strtotime( wp_date( 'Y-m-01' ) );
	for ( $i = 0; $i < 12; $i++ ) {
		$t                         = strtotime( "+$i month", $start );
		$out[ gmdate( 'Y-m', $t ) ] = gmdate( 'F Y', $t );
	}
	return $out;
}

/** Page links: « Previous  1 2 3 … 9  Next ». $link( n ) gives the URL of page n. */
function racedar_pager( $page, $pages, callable $link, $label = 'Pages' ) {
	if ( $pages < 2 ) {
		return '';
	}
	$show = array_unique( array_filter( array( 1, $page - 1, $page, $page + 1, $pages ), fn( $n ) => $n >= 1 && $n <= $pages ) );
	sort( $show );
	$out  = '<nav class="pager" aria-label="' . esc_attr( $label ) . '">';
	if ( $page > 1 ) {
		$out .= '<a class="rd-btn" rel="prev" href="' . esc_url( $link( $page - 1 ) ) . '">← Previous</a>';
	}
	$last = 0;
	foreach ( $show as $n ) {
		if ( $n - $last > 1 ) {
			$out .= '<span class="pager__gap" aria-hidden="true">…</span>';
		}
		$out .= $n === $page
			? '<span class="rd-btn rd-btn--dark" aria-current="page">' . (int) $n . '</span>'
			: '<a class="rd-btn" href="' . esc_url( $link( $n ) ) . '"><span class="screen-reader-text">Page </span>' . (int) $n . '</a>';
		$last = $n;
	}
	if ( $page < $pages ) {
		$out .= '<a class="rd-btn" rel="next" href="' . esc_url( $link( $page + 1 ) ) . '">Next →</a>';
	}
	return $out . '</nav>';
}

/** The racedar mark: a runner with radar pings. $dark = header on navy. */
function racedar_logo_svg( $dark = false, $size = 38 ) {
	$tile = $dark ? '#C2410C' : '#14213D';
	$ping = $dark ? '#FFFFFF' : '#C2410C';
	$op   = $dark ? '0.7' : '1';
	return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 64 64" aria-hidden="true"><rect width="64" height="64" rx="14" fill="' . $tile . '"/><g fill="none" stroke="' . $ping . '" stroke-opacity="' . $op . '" stroke-width="3" stroke-linecap="round"><path d="M49 6 A9 9 0 0 0 58 15"/><path d="M42 6 A16 16 0 0 0 58 22"/></g><g transform="translate(30 35) scale(0.8) translate(-32 -30)"><g fill="none" stroke="#FFFFFF" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"><path d="M37 21 L30 36"/><path d="M36 22 L44 28 L50 25"/><path d="M35 23 L27 24 L22 30"/><path d="M30 36 L39 43 L37 54"/><path d="M30 36 L24 46 L14 47"/></g><circle cx="41" cy="11" r="5.5" fill="#FFFFFF"/></g></svg>';
}

/** Main navigation items: [label, url, is_current]. */
function racedar_nav_items() {
	$page = function ( $slug ) {
		$p = get_page_by_path( $slug );
		return $p ? get_permalink( $p ) : home_url( '/' . $slug . '/' );
	};
	return array(
		array( 'Find a race', get_post_type_archive_link( 'race' ) ?: home_url( '/races/' ), is_post_type_archive( 'race' ) || ( is_singular( 'race' ) && ! get_post_meta( get_the_ID(), 'rd_pro', true ) ) || is_tax( array( 'race_type', 'region' ) ) ),
		array( 'Pro races', racedar_page_url( 'pro-races' ), is_page( 'pro-races' ) || ( is_singular( 'race' ) && get_post_meta( get_the_ID(), 'rd_pro', true ) ) ),
		array( 'Local legends', get_post_type_archive_link( 'athlete' ) ?: home_url( '/legends/' ), is_post_type_archive( 'athlete' ) || is_singular( 'athlete' ) ),
		array( 'Race organisers', racedar_page_url( 'race-organisers' ), is_page( 'race-organisers' ) ),
		array( 'Injury & science', $page( 'injury-science' ), is_page( 'injury-science' ) ),
	);
}

/** Link to one of the pages racedar core creates, by its slug. */
function racedar_page_url( $slug ) {
	$p = get_page_by_path( $slug );
	return $p ? get_permalink( $p ) : home_url( '/' . $slug . '/' );
}

function racedar_add_race_url() {
	return racedar_page_url( 'race-organisers' ) . '#add-race';
}

/** Month and day boxes for a race. */
function racedar_date_parts( $race ) {
	$months = array( '', 'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC' );
	return array( $months[ (int) $race['month'] ] ?? '', $race['day'] ? (string) $race['day'] : 'TBC' );
}

/** CSS class for a race type chip. */
function racedar_type_class( $type ) {
	return 'rd-chip rd-chip--' . sanitize_title( $type );
}

/** Render an athlete card (used on the legends page and the single athlete page). */
function racedar_athlete_card( $a, $heading = 'h3', $link = true ) {
	$initials = implode( '', array_map( fn( $w ) => mb_substr( $w, 0, 1 ), array_slice( preg_split( '/\s+/', $a['name'] ), 0, 2 ) ) );
	$dash     = fn( $v ) => '' !== (string) $v ? $v : '–';
	ob_start();
	?>
	<article class="rd-card athlete" data-club="<?php echo (int) $a['club_id']; ?>">
		<div class="athlete__head">
			<div class="athlete__badge" aria-hidden="true"><?php echo esc_html( $initials ); ?></div>
			<div>
				<<?php echo tag_escape( $heading ); ?>><?php if ( $link ) : ?><a href="<?php echo esc_url( $a['url'] ); ?>"><?php endif; ?><?php echo esc_html( $a['name'] ); ?><?php if ( $link ) : ?></a><?php endif; ?></<?php echo tag_escape( $heading ); ?>>
				<div class="muted"><?php echo esc_html( $a['club'] ); ?></div>
			</div>
		</div>
		<div class="tag-row">
			<?php if ( $a['events'] ) : ?><span class="rd-chip"><?php echo esc_html( $a['events'] ); ?></span><?php endif; ?>
			<?php if ( $a['category'] ) : ?><span class="rd-chip"><?php echo esc_html( $a['category'] ); ?></span><?php endif; ?>
		</div>
		<div class="stats">
			<?php foreach ( array( '5km' => array( $a['k5_track'], $a['k5_road'] ), '10km' => array( $a['k10_track'], $a['k10_road'] ) ) as $label => $t ) : ?>
				<div class="stat"><small><?php echo esc_html( $label ); ?></small>
					<div class="stat__row">Track <b><?php echo esc_html( $dash( $t[0] ) ); ?></b></div>
					<div class="stat__row">Road <b><?php echo esc_html( $dash( $t[1] ) ); ?></b></div>
				</div>
			<?php endforeach; ?>
			<?php foreach ( $a['extra'] as $x ) : ?>
				<div class="stat"><small><?php echo esc_html( $x['label'] ); ?></small><b><?php echo esc_html( $dash( $x['value'] ) ); ?></b></div>
			<?php endforeach; ?>
		</div>
		<?php if ( $a['coach'] || $a['socials'] ) : ?>
			<div class="tag-row tags">
				<?php if ( $a['coach'] ) : ?>
					<details class="tag-coach"><summary>Coach ▾</summary><div class="tag-links">
						<?php foreach ( $a['coach'] as $l ) : ?><a href="<?php echo esc_url( $l['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $l['label'] ); ?></a><?php endforeach; ?>
					</div></details>
				<?php endif; ?>
				<?php if ( $a['socials'] ) : ?>
					<details class="tag-social"><summary>Socials ▾</summary><div class="tag-links">
						<?php foreach ( $a['socials'] as $l ) : ?><a href="<?php echo esc_url( $l['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $l['type'] . ': ' . $l['label'] ); ?></a><?php endforeach; ?>
					</div></details>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $a['highlight'] ) : ?><p class="muted" style="margin:0"><?php echo esc_html( $a['highlight'] ); ?></p><?php endif; ?>
		<?php if ( $link ) : ?><a class="invite-link" href="<?php echo esc_url( add_query_arg( 'athlete', (int) $a['id'], racedar_page_url( 'race-organisers' ) ) . '#invite' ); ?>">Organisers: invite <?php echo esc_html( strtok( $a['name'], ' ' ) ); ?> to your race →</a><?php endif; ?>
	</article>
	<?php
	return ob_get_clean();
}

add_action( 'admin_notices', function () {
	if ( ! function_exists( 'racedar_race_data' ) ) {
		echo '<div class="notice notice-error"><p>The racedar theme needs the <strong>racedar core</strong> plugin. Please activate it.</p></div>';
	}
} );
