<?php
/**
 * Sources screen: status lights, check now, mark reviewed, races per source, dashboard summary.
 */

defined( 'ABSPATH' ) || exit;

function racedar_health_light( $health ) {
	$colours = array( 'green' => '#1a7f37', 'amber' => '#b45309', 'red' => '#b91c1c', 'grey' => '#6b7280' );
	$labels  = array( 'green' => 'Fine', 'amber' => 'Needs a look', 'red' => 'Broken', 'grey' => 'Not checked yet' );
	$health  = isset( $colours[ $health ] ) ? $health : 'grey';
	return sprintf( '<span style="display:inline-flex;align-items:center;gap:6px"><span aria-hidden="true" style="width:10px;height:10px;border-radius:50%%;background:%s"></span>%s</span>', $colours[ $health ], esc_html( $labels[ $health ] ) );
}

add_filter( 'manage_rd_source_posts_columns', function ( $cols ) {
	return array(
		'cb'           => $cols['cb'],
		'title'        => 'Source',
		'rd_health'    => 'Status',
		'rd_type'      => 'Type',
		'taxonomy-region' => 'Region',
		'rd_method'    => 'Check',
		'rd_checked'   => 'Last checked',
		'rd_races'     => 'Races',
	);
} );

add_action( 'manage_rd_source_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'rd_health':
			echo racedar_health_light( get_post_meta( $id, 'rd_health', true ) ); // phpcs:ignore -- escaped inside
			$err = get_post_meta( $id, 'rd_last_error', true );
			if ( $err ) {
				echo '<br><small>' . esc_html( $err ) . '</small>';
			}
			break;
		case 'rd_type':
			echo esc_html( get_post_meta( $id, 'rd_source_type', true ) );
			break;
		case 'rd_method':
			echo esc_html( trim( get_post_meta( $id, 'rd_check_method', true ) . ' · ' . get_post_meta( $id, 'rd_check_frequency', true ), ' ·' ) );
			break;
		case 'rd_checked':
			$t    = (int) get_post_meta( $id, 'rd_last_checked', true );
			$code = get_post_meta( $id, 'rd_last_status', true );
			echo $t ? esc_html( human_time_diff( $t ) . ' ago' . ( $code ? " ($code)" : '' ) ) : '—';
			break;
		case 'rd_races':
			$q = new WP_Query( array( 'post_type' => 'race', 'post_status' => 'any', 'meta_key' => 'rd_source_id', 'meta_value' => $id, 'fields' => 'ids', 'posts_per_page' => 1 ) );
			echo (int) $q->found_posts;
			break;
	}
}, 10, 2 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'rd_source' !== $post->post_type ) {
		return $actions;
	}
	$actions['rd_check']    = sprintf( '<a href="%s">Check now</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=racedar_source&do=check&id=' . $post->ID ), 'racedar_source_' . $post->ID ) ) );
	$actions['rd_reviewed'] = sprintf( '<a href="%s">Mark reviewed</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=racedar_source&do=reviewed&id=' . $post->ID ), 'racedar_source_' . $post->ID ) ) );
	if ( $url = get_post_meta( $post->ID, 'rd_url', true ) ) {
		$actions['rd_open'] = sprintf( '<a href="%s" target="_blank" rel="noopener">Open page</a>', esc_url( $url ) );
	}
	return $actions;
}, 10, 2 );

add_action( 'admin_post_racedar_source', function () {
	$id = absint( $_GET['id'] ?? 0 );
	check_admin_referer( 'racedar_source_' . $id );
	if ( ! current_user_can( 'edit_post', $id ) ) {
		wp_die( 'Not allowed.' );
	}
	$do = sanitize_key( $_GET['do'] ?? '' );
	if ( 'check' === $do ) {
		racedar_check_source( $id );
	} elseif ( 'reviewed' === $do ) {
		update_post_meta( $id, 'rd_reviewed', 1 );
		update_post_meta( $id, 'rd_health', 'green' );
		update_post_meta( $id, 'rd_last_error', '' );
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=rd_source' ) );
	exit;
} );

/** Filter the list by status light. */
add_action( 'restrict_manage_posts', function ( $post_type ) {
	if ( 'rd_source' !== $post_type ) {
		return;
	}
	$current = sanitize_key( $_GET['rd_health'] ?? '' );
	echo '<select name="rd_health"><option value="">All statuses</option>';
	foreach ( array( 'red' => 'Broken', 'amber' => 'Needs a look', 'green' => 'Fine', 'grey' => 'Not checked' ) as $k => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $current, $k, false ), esc_html( $label ) );
	}
	echo '</select>';
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'rd_source' !== $q->get( 'post_type' ) ) {
		return;
	}
	$health = sanitize_key( $_GET['rd_health'] ?? '' );
	if ( 'grey' === $health ) {
		$q->set( 'meta_query', array( array( 'key' => 'rd_health', 'compare' => 'NOT EXISTS' ) ) );
	} elseif ( $health ) {
		$q->set( 'meta_query', array( array( 'key' => 'rd_health', 'value' => $health ) ) );
	}
} );

/** Show the last check details on the source's edit screen. */
add_action( 'add_meta_boxes_rd_source', function () {
	add_meta_box( 'racedar_status', 'Checker status', function ( $post ) {
		$t = (int) get_post_meta( $post->ID, 'rd_last_checked', true );
		echo '<p>' . racedar_health_light( get_post_meta( $post->ID, 'rd_health', true ) ) . '</p>'; // phpcs:ignore
		echo '<p>Last checked: ' . esc_html( $t ? wp_date( 'j M Y H:i', $t ) : 'never' ) . '<br>';
		echo 'Response: ' . esc_html( get_post_meta( $post->ID, 'rd_last_status', true ) ?: '—' ) . '<br>';
		echo 'Failures in a row: ' . (int) get_post_meta( $post->ID, 'rd_fail_count', true ) . '</p>';
		$err = get_post_meta( $post->ID, 'rd_last_error', true );
		if ( $err ) {
			echo '<p><em>' . esc_html( $err ) . '</em></p>';
		}
	}, 'rd_source', 'side' );
} );

/** Dashboard summary panel. */
add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'edit_rd_sources' ) ) {
		return;
	}
	wp_add_dashboard_widget( 'racedar_summary', 'racedar today', function () {
		$count = function ( $health ) {
			$q = new WP_Query( array( 'post_type' => 'rd_source', 'post_status' => 'publish', 'meta_key' => 'rd_health', 'meta_value' => $health, 'fields' => 'ids', 'posts_per_page' => 1 ) );
			return (int) $q->found_posts;
		};
		$drafts = new WP_Query( array( 'post_type' => 'race', 'post_status' => array( 'draft', 'pending' ), 'fields' => 'ids', 'posts_per_page' => 1 ) );
		$last   = (int) get_option( 'racedar_last_check_run' );
		echo '<ul>';
		printf( '<li><a href="%s">%d source(s) broken</a></li>', esc_url( admin_url( 'edit.php?post_type=rd_source&rd_health=red' ) ), $count( 'red' ) );
		printf( '<li><a href="%s">%d source(s) changed or need a look</a></li>', esc_url( admin_url( 'edit.php?post_type=rd_source&rd_health=amber' ) ), $count( 'amber' ) );
		printf( '<li><a href="%s">%d race(s) waiting for review</a></li>', esc_url( admin_url( 'edit.php?post_type=race&post_status=draft' ) ), (int) $drafts->found_posts );
		echo '</ul>';
		echo '<p class="description">Last checker run: ' . esc_html( $last ? human_time_diff( $last ) . ' ago' : 'not yet' ) . '</p>';
	} );
} );
