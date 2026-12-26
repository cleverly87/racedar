<?php
/**
 * Tracked outbound links ("how many people did we send to your race?").
 *
 * Every Enter / Race website / Watch button points at racedar's own short link:
 *   /go/{race id}/entry   →  affiliate link if set, otherwise the entry link
 *   /go/{race id}/site    →  organiser website
 *   /go/{race id}/elite   →  elite entry page (pro races)
 *
 * The visitor is sent straight on, with utm_source=racedar added so the organiser can see us in
 * their own analytics. racedar counts the click against the race by month and link type.
 *
 * Counts live in the racedar_clicks table (see db.php): one row per race, month and link type.
 *
 * Privacy: no cookies, no IP addresses stored. Repeat clicks from the same visitor within
 * 30 minutes are counted once, using a hashed key that expires after 30 minutes.
 * Bots and logged-in editors aren't counted.
 *
 * Safety: the destination is always read from the race's saved fields, never from the URL,
 * so the short link can't be used to send people to an arbitrary site.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'racedar_go_rewrite' );
function racedar_go_rewrite() {
	add_rewrite_rule( '^go/([0-9]+)/(entry|site|elite)/?$', 'index.php?racedar_go=$matches[1]&racedar_go_to=$matches[2]', 'top' );
}

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'racedar_go';
	$vars[] = 'racedar_go_to';
	return $vars;
} );

/** Field that holds the destination for each link type. */
function racedar_go_targets() {
	return array(
		'entry' => array( 'rd_affiliate_url', 'rd_entry_url' ),
		'site'  => array( 'rd_organiser_url' ),
		'elite' => array( 'rd_elite_url' ),
	);
}

/** The real destination for a race link, or '' if there isn't one. */
function racedar_go_destination( $race_id, $to, &$is_affiliate = false ) {
	$is_affiliate = false;
	foreach ( racedar_go_targets()[ $to ] ?? array() as $key ) {
		$url = get_post_meta( $race_id, $key, true );
		if ( $url && preg_match( '#^https?://#i', $url ) ) {
			$is_affiliate = 'rd_affiliate_url' === $key;
			return $url;
		}
	}
	return '';
}

/** racedar's short link for a race button, or '' if the race has no such link. */
function racedar_go_url( $race_id, $to ) {
	if ( ! racedar_go_destination( $race_id, $to ) ) {
		return '';
	}
	return home_url( '/go/' . (int) $race_id . '/' . $to . '/' );
}

/** rel attribute for outbound buttons. Affiliate links are marked "sponsored" as search engines ask. */
function racedar_go_rel( $race_id, $to ) {
	$aff = false;
	racedar_go_destination( $race_id, $to, $aff );
	return $aff ? 'sponsored noopener' : 'nofollow noopener';
}

add_action( 'template_redirect', function () {
	$id = absint( get_query_var( 'racedar_go' ) );
	if ( ! $id ) {
		return;
	}
	$to = sanitize_key( get_query_var( 'racedar_go_to' ) );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );

	if ( 'race' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
		wp_safe_redirect( get_post_type_archive_link( 'race' ) ?: home_url( '/' ), 302 );
		exit;
	}
	$aff = false;
	$url = racedar_go_destination( $id, $to, $aff );
	if ( ! $url ) {
		wp_safe_redirect( get_permalink( $id ), 302 );
		exit;
	}

	racedar_count_click( $id, $to );

	// Affiliate links carry their own tracking, and some entry sites break with extra tags.
	if ( ! $aff && get_option( 'racedar_utm', 1 ) && ! get_post_meta( $id, 'rd_no_utm', true ) ) {
		$url = add_query_arg( array(
			'utm_source'   => 'racedar',
			'utm_medium'   => 'referral',
			'utm_campaign' => rawurlencode( get_post_field( 'post_name', $id ) ),
		), $url );
	}
	// Destination comes from our own saved field (validated as http/https above), so an
	// external redirect is intended here. wp_safe_redirect would block other hosts.
	wp_redirect( esc_url_raw( $url ), 302, 'racedar' ); // phpcs:ignore WordPress.Security.SafeRedirect
	exit;
} );

function racedar_is_bot() {
	$ua = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
	if ( '' === $ua ) {
		return true;
	}
	return (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|curl|wget|python|httpclient|headless|lighthouse|monitor/', $ua );
}

/** Add one click to the race's monthly tally. */
function racedar_count_click( $race_id, $to ) {
	if ( racedar_is_bot() || current_user_can( 'edit_posts' ) ) {
		return;
	}
	$seen = racedar_ip_key( 'racedar_go_' . $race_id . '_' . $to . '_' );
	if ( get_transient( $seen ) ) {
		return;
	}
	set_transient( $seen, 1, 30 * MINUTE_IN_SECONDS );

	// One atomic statement: the database adds 1 itself, so clicks at the same moment are all counted.
	global $wpdb;
	$table = racedar_clicks_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (race_id, ym, link, clicks) VALUES (%d, %s, %s, 1) ON DUPLICATE KEY UPDATE clicks = clicks + 1", $race_id, wp_date( 'Y-m' ), $to ) );
}

/** Monthly clicks for one race: [ '2026-12' => [ 'entry' => 12, 'site' => 3 ], … ] */
function racedar_clicks( $race_id ) {
	global $wpdb;
	$table = racedar_clicks_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ym, link, clicks FROM {$table} WHERE race_id = %d ORDER BY ym", $race_id ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ $row->ym ][ $row->link ] = (int) $row->clicks;
	}
	return $out;
}

function racedar_clicks_total( $race_id, array $months ) {
	global $wpdb;
	if ( ! $months ) {
		return 0;
	}
	$table = racedar_clicks_table();
	$in    = implode( ',', array_fill( 0, count( $months ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours, placeholders built above
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(clicks) FROM {$table} WHERE race_id = %d AND ym IN ({$in})", array_merge( array( (int) $race_id ), $months ) ) );
}

function racedar_recent_months( $count = 6 ) {
	$out = array();
	for ( $i = $count - 1; $i >= 0; $i-- ) {
		$out[] = wp_date( 'Y-m', strtotime( "first day of -$i month" ) );
	}
	return $out;
}

/* ---------- Admin: column on Races, and a Referrals report with CSV export ---------- */

add_filter( 'manage_race_posts_columns', function ( $cols ) {
	$cols['rd_clicks'] = 'Sent (this month)';
	return $cols;
} );

add_action( 'manage_race_posts_custom_column', function ( $col, $id ) {
	if ( 'rd_clicks' === $col ) {
		echo (int) racedar_clicks_total( $id, array( wp_date( 'Y-m' ) ) );
	}
}, 10, 2 );

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=race', 'Referrals', 'Referrals', 'edit_others_races', 'racedar-referrals', 'racedar_referrals_page' );
} );

/** Races with clicks in these months, busiest first. Only races that had clicks are read. */
function racedar_referrals_rows( $months ) {
	global $wpdb;
	$table = racedar_clicks_table();
	$in    = implode( ',', array_fill( 0, count( $months ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours, placeholders built above
	$clicks = $wpdb->get_results( $wpdb->prepare( "SELECT race_id, ym, link, clicks FROM {$table} WHERE ym IN ({$in})", $months ) );
	$by_race = array();
	foreach ( $clicks as $c ) {
		$by_race[ (int) $c->race_id ][ $c->ym ][ $c->link ] = (int) $c->clicks;
	}
	if ( $by_race ) {
		_prime_post_caches( array_keys( $by_race ), false, true );
	}
	$rows = array();
	foreach ( $by_race as $race_id => $c ) {
		$race = get_post( $race_id );
		if ( ! $race || 'race' !== $race->post_type ) {
			continue; // deleted since
		}
		$row = array( 'race' => $race, 'months' => array(), 'entry' => 0, 'site' => 0, 'elite' => 0 );
		foreach ( $months as $m ) {
			$row['months'][ $m ] = array_sum( $c[ $m ] ?? array() );
			foreach ( array( 'entry', 'site', 'elite' ) as $t ) {
				$row[ $t ] += $c[ $m ][ $t ] ?? 0;
			}
		}
		$row['total'] = array_sum( $row['months'] );
		if ( $row['total'] ) {
			$rows[] = $row;
		}
	}
	usort( $rows, fn( $a, $b ) => $b['total'] <=> $a['total'] );
	return $rows;
}

function racedar_referrals_page() {
	$months = racedar_recent_months( 6 );
	$rows   = racedar_referrals_rows( $months );
	$csv    = wp_nonce_url( admin_url( 'admin-post.php?action=racedar_referrals_csv' ), 'racedar_referrals_csv' );
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Referrals</h1>
		<a class="page-title-action" href="<?php echo esc_url( $csv ); ?>">Download CSV</a>
		<p>Visitors racedar sent to each race's entry page, website or elite entry page over the last six months. Use these numbers when talking to organisers about featured listings or referral fees. Bots and logged-in editors are not counted; repeat clicks within 30 minutes count once.</p>
		<table class="widefat striped">
			<thead><tr><th>Race</th><?php foreach ( $months as $m ) : ?><th><?php echo esc_html( wp_date( 'M y', strtotime( $m . '-01' ) ) ); ?></th><?php endforeach; ?><th>Entry</th><th>Website</th><th>Elite entry</th><th>Total</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="<?php echo count( $months ) + 5; ?>">No clicks yet.</td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_post_link( $row['race'] ) ); ?>"><?php echo esc_html( get_the_title( $row['race'] ) ); ?></a></td>
					<?php foreach ( $row['months'] as $n ) : ?><td><?php echo (int) $n; ?></td><?php endforeach; ?>
					<td><?php echo (int) $row['entry']; ?></td><td><?php echo (int) $row['site']; ?></td><td><?php echo (int) $row['elite']; ?></td><td><strong><?php echo (int) $row['total']; ?></strong></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

add_action( 'admin_post_racedar_referrals_csv', function () {
	if ( ! current_user_can( 'edit_others_races' ) || ! check_admin_referer( 'racedar_referrals_csv' ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	$months = racedar_recent_months( 12 );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=racedar-referrals-' . wp_date( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array_merge( array( 'race', 'date' ), $months, array( 'entry', 'website', 'elite_entry', 'total' ) ) );
	foreach ( racedar_referrals_rows( $months ) as $row ) {
		// Prefix cells that a spreadsheet could treat as a formula.
		$title = preg_replace( '/^([=+\-@])/', "'$1", get_the_title( $row['race'] ) );
		fputcsv( $out, array_merge( array( $title, get_post_meta( $row['race']->ID, 'rd_date', true ) ), array_values( $row['months'] ), array( $row['entry'], $row['site'], $row['elite'], $row['total'] ) ) );
	}
	fclose( $out );
	exit;
} );
