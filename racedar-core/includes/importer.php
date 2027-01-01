<?php
/**
 * CSV importers for clubs, sources, races and athletes.
 * Safe to run again: records are matched by slug and updated rather than duplicated.
 * Column formats are documented in docs/DATA.md.
 */

defined( 'ABSPATH' ) || exit;

/** Read a CSV file into an array of rows keyed by lower-case header. */
function racedar_read_csv( $file ) {
	$rows = array();
	$fh   = fopen( $file, 'r' );
	if ( ! $fh ) {
		return new WP_Error( 'csv', 'Could not open file' );
	}
	$header = fgetcsv( $fh, 0, ',', '"', '\\' );
	if ( ! $header ) {
		return new WP_Error( 'csv', 'File is empty' );
	}
	$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] ); // strip BOM
	$header    = array_map( fn( $h ) => strtolower( trim( $h ) ), $header );
	while ( ( $line = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) {
		if ( count( array_filter( $line, 'strlen' ) ) === 0 ) {
			continue;
		}
		$rows[] = array_combine( $header, array_pad( array_slice( $line, 0, count( $header ) ), count( $header ), '' ) );
	}
	fclose( $fh );
	return $rows;
}

/**
 * Import a CSV. $type: clubs | sources | races | athletes.
 * Returns ['created' => n, 'updated' => n, 'skipped' => n, 'problems' => [..]].
 */
function racedar_import( $type, $file, $dry_run = false ) {
	$rows = racedar_read_csv( $file );
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	$map = array( 'clubs' => 'club', 'sources' => 'rd_source', 'races' => 'race', 'athletes' => 'athlete' );
	if ( ! isset( $map[ $type ] ) ) {
		return new WP_Error( 'type', 'Unknown import type. Use clubs, sources, races or athletes.' );
	}
	$post_type = $map[ $type ];
	$report    = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'problems' => array() );

	foreach ( $rows as $i => $row ) {
		$line = $i + 2;
		$prep = call_user_func( 'racedar_prepare_' . $type, $row );
		if ( is_string( $prep ) ) {
			$report['skipped']++;
			$report['problems'][] = "Row $line: $prep";
			continue;
		}
		$existing = get_page_by_path( $prep['slug'], OBJECT, $post_type );
		if ( $dry_run ) {
			$existing ? $report['updated']++ : $report['created']++;
			foreach ( $prep['warnings'] ?? array() as $w ) {
				$report['problems'][] = "Row $line: $w";
			}
			continue;
		}
		$postarr = array(
			'post_type'   => $post_type,
			'post_title'  => $prep['title'],
			'post_name'   => $prep['slug'],
			'post_status' => 'draft', // athletes are published below only if consent is recorded
		);
		if ( isset( $prep['content'] ) ) {
			$postarr['post_content'] = $prep['content'];
		}
		if ( $existing ) {
			$postarr['ID']          = $existing->ID;
			$postarr['post_status'] = $existing->post_status;
			$id                     = wp_update_post( $postarr, true );
			$report['updated']++;
		} else {
			$id = wp_insert_post( $postarr, true );
			$report['created']++;
		}
		if ( is_wp_error( $id ) ) {
			$report['problems'][] = "Row $line: " . $id->get_error_message();
			continue;
		}
		racedar_save_fields( $id, $post_type, $prep['fields'] );
		foreach ( $prep['terms'] ?? array() as $tax => $terms ) {
			$ids = array();
			foreach ( (array) $terms as $t ) {
				$ids[] = racedar_term_id( $t, $tax );
			}
			$ids = array_filter( $ids );
			if ( $ids ) {
				wp_set_object_terms( $id, $ids, $tax );
			}
		}
		$status = $prep['status'] ?? 'publish';
		if ( ! $existing || ( $prep['force_status'] ?? false ) ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => $status ) );
		}
		foreach ( $prep['warnings'] ?? array() as $w ) {
			$report['problems'][] = "Row $line: $w";
		}
	}
	update_option( 'racedar_cache_version', time(), false );
	return $report;
}

/** Find a term by name or slug (creating "Nation > Region" pairs if needed). */
function racedar_term_id( $name, $tax ) {
	$name = trim( $name );
	if ( '' === $name ) {
		return 0;
	}
	$parent = 0;
	if ( false !== strpos( $name, '>' ) ) {
		list( $p, $name ) = array_map( 'trim', explode( '>', $name, 2 ) );
		$parent = racedar_term_id( $p, $tax );
	}
	$term = term_exists( $name, $tax, $parent ?: null );
	if ( ! $term ) {
		$term = term_exists( sanitize_title( $name ), $tax );
	}
	if ( ! $term ) {
		$term = wp_insert_term( $name, $tax, array( 'parent' => $parent ) );
	}
	return is_wp_error( $term ) ? 0 : (int) $term['term_id'];
}

function racedar_slug_from( $row, $title ) {
	return sanitize_title( ! empty( $row['slug'] ) ? $row['slug'] : $title );
}

function racedar_find_post_id( $value, $post_type ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	$p = get_page_by_path( sanitize_title( $value ), OBJECT, $post_type );
	if ( ! $p ) {
		$found = get_posts( array( 'post_type' => $post_type, 'title' => $value, 'post_status' => 'any', 'numberposts' => 1 ) );
		$p     = $found ? $found[0] : null;
	}
	return $p ? $p->ID : 0;
}

/* ---- Per-type preparation: return an array, or a string explaining why the row was skipped. ---- */

function racedar_prepare_clubs( $row ) {
	$title = trim( $row['club_name'] ?? $row['name'] ?? '' );
	if ( ! $title ) {
		return 'missing club_name';
	}
	$nation = trim( $row['nation'] ?? '' );
	$region = trim( $row['region'] ?? '' );
	return array(
		'title'  => $title,
		'slug'   => racedar_slug_from( $row, $title ),
		'fields' => array(
			'town'          => $row['town'] ?? '',
			'lat'           => $row['lat'] ?? '',
			'lng'           => $row['lng'] ?? '',
			'website'       => $row['website'] ?? '',
			'club_type'     => $row['club_type'] ?? $row['club_type_guess'] ?? '',
			'affiliated_to' => $row['affiliated_to'] ?? '',
		),
		'terms'  => array( 'region' => array_filter( array( $nation && $region ? "$nation > $region" : $nation ) ) ),
	);
}

function racedar_prepare_sources( $row ) {
	$title = trim( $row['source_name'] ?? $row['name'] ?? '' );
	if ( ! $title ) {
		return 'missing source_name';
	}
	// Only the four home nations become region terms; wider coverage ("UK", "international") goes in the notes.
	$nations  = array_values( array_intersect( array_map( 'trim', explode( ';', $row['nations'] ?? '' ) ), array( 'Wales', 'England', 'Scotland', 'Northern Ireland' ) ) );
	$warnings = array();
	if ( empty( $row['url'] ) && 'Manual' !== ( $row['check_method'] ?? '' ) ) {
		$warnings[] = "\"$title\" has no address yet; it will show amber until you add one.";
	}
	$notes = trim( ( $row['notes'] ?? '' ) . "\nCoverage: " . trim( ( $row['nations'] ?? '' ) . ' / ' . ( $row['regions'] ?? '' ), ' /' ) );
	return array(
		'title'    => $title,
		'slug'     => racedar_slug_from( $row, $title ),
		'fields'   => array(
			'url'             => $row['url'] ?? '',
			'url_checked'     => $row['url_checked'] ?? '',
			'source_type'     => $row['source_type'] ?? '',
			'race_types'      => $row['race_types'] ?? '',
			'provides'        => $row['provides'] ?? '',
			'format'          => $row['format'] ?? '',
			'check_method'    => $row['check_method'] ?? 'Manual',
			'check_frequency' => preg_replace( '/\s*\(.*\)$/', '', $row['check_frequency'] ?? 'Weekly' ),
			'priority'        => $row['priority'] ?? '2',
			'permission'      => $row['permission'] ?? '',
			'expect_text'     => $row['expect_text'] ?? '',
			'notes'           => $notes,
		),
		'terms'    => array( 'region' => $nations ),
		'warnings' => $warnings,
	);
}

function racedar_prepare_races( $row ) {
	$title = trim( $row['title'] ?? $row['name'] ?? '' );
	if ( ! $title ) {
		return 'missing title';
	}
	$warnings = array();
	if ( '' === trim( $row['lat'] ?? '' ) || '' === trim( $row['lng'] ?? '' ) ) {
		$warnings[] = "\"$title\" has no map position (lat/lng).";
	}
	$source_id = racedar_find_post_id( $row['source'] ?? '', 'rd_source' );
	if ( ! empty( $row['source'] ) && ! $source_id ) {
		$warnings[] = "\"$title\": source \"{$row['source']}\" not found (import sources first).";
	}
	$region = trim( $row['region'] ?? '' );
	$nation = trim( $row['nation'] ?? 'Wales' );
	return array(
		'title'        => $title,
		'slug'         => racedar_slug_from( $row, $title ),
		'content'      => $row['description'] ?? '',
		'fields'       => array(
			'date'          => $row['date'] ?? '',
			'month_hint'    => $row['month_hint'] ?? '',
			'date_note'     => $row['date_note'] ?? '',
			'place'         => $row['place'] ?? '',
			'lat'           => $row['lat'] ?? '',
			'lng'           => $row['lng'] ?? '',
			'distance'      => $row['distance'] ?? '',
			'headline'      => $row['headline'] ?? 'other',
			'licensed'      => $row['licensed'] ?? '',
			'entry_url'     => $row['entry_url'] ?? '',
			'organiser_url' => $row['organiser_url'] ?? '',
			'fee'           => $row['fee'] ?? '',
			'course_record' => $row['course_record'] ?? '',
			'top5'          => str_replace( ';;', "\n", $row['top5'] ?? '' ),
			'field'         => str_replace( ';;', "\n", $row['field'] ?? '' ),
			'source_id'     => $source_id ?: '',
			'source_ref'    => $row['source_ref'] ?? '',
		) + array_map( fn( $v ) => str_replace( ';;', "\n", $v ), racedar_present_columns( $row, array( 'pro', 'pro_series', 'country', 'pro_contacts', 'elite_route', 'elite_url', 'elite_notes', 'affiliate_url', 'results_url' ) ) ),
		'terms'        => array(
			'race_type' => array_filter( array( $row['type'] ?? '' ) ),
			'region'    => array_filter( array( $region ? "$nation > $region" : $nation ) ),
		),
		'status'       => in_array( $row['status'] ?? '', array( 'draft', 'pending' ), true ) ? $row['status'] : 'publish',
		'warnings'     => $warnings,
	);
}

function racedar_prepare_athletes( $row ) {
	$title = trim( $row['name'] ?? '' );
	if ( ! $title ) {
		return 'missing name';
	}
	$club_id  = racedar_find_post_id( $row['club'] ?? '', 'club' );
	$warnings = array();
	if ( ! empty( $row['club'] ) && ! $club_id ) {
		$warnings[] = "\"$title\": club \"{$row['club']}\" not found (import clubs first).";
	}
	$consent = in_array( strtolower( trim( $row['consent'] ?? '' ) ), array( 'yes', '1', 'true' ), true );
	if ( ! $consent ) {
		$warnings[] = "\"$title\" saved as a draft: no consent recorded yet.";
	}
	return array(
		'title'        => $title,
		'slug'         => racedar_slug_from( $row, $title ),
		'fields'       => array(
			'club_id'      => $club_id ?: '',
			'prev_clubs'   => $row['prev_clubs'] ?? '',
			'category'     => $row['category'] ?? '',
			'events'       => $row['events'] ?? '',
			'k5_track'     => $row['k5_track'] ?? '',
			'k5_road'      => $row['k5_road'] ?? '',
			'k10_track'    => $row['k10_track'] ?? '',
			'k10_road'     => $row['k10_road'] ?? '',
			'extra1_label' => $row['extra1_label'] ?? '',
			'extra1'       => $row['extra1'] ?? '',
			'extra2_label' => $row['extra2_label'] ?? '',
			'extra2'       => $row['extra2'] ?? '',
			'highlight'    => $row['highlight'] ?? '',
			'coach_links'  => str_replace( ';;', "\n", $row['coach_links'] ?? '' ),
			'social_links' => str_replace( ';;', "\n", $row['social_links'] ?? '' ),
			'po10_url'     => $row['po10_url'] ?? '',
			'checked_on'   => $row['checked_on'] ?? '',
			'consent'      => $consent ? '1' : '0',
		),
		'status'       => $consent ? 'publish' : 'draft',
		'force_status' => true,
		'warnings'     => $warnings,
	);
}

/** Only the listed columns that are actually in the file, so older files don't wipe newer fields. */
function racedar_present_columns( $row, array $keys ) {
	return array_intersect_key( $row, array_flip( $keys ) );
}
