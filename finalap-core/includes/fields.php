<?php
/**
 * Custom fields for races, athletes, clubs and sources, with simple edit boxes.
 * No ACF needed: fields are defined here once and used for the edit screen, saving and the API.
 */

defined( 'ABSPATH' ) || exit;

/** Field definitions per post type. Keys are stored as post meta with the rd_ prefix. */
function finalap_fields( $post_type ) {
	$distances = array();
	foreach ( finalap_distances() as $key => $d ) {
		$distances[ $key ] = $d['label'];
	}
	$months = array( '' => '—' );
	for ( $m = 1; $m <= 12; $m++ ) {
		$months[ $m ] = gmdate( 'F', mktime( 0, 0, 0, $m, 1 ) );
	}

	$fields = array(
		'race'      => array(
			'date'          => array( 'label' => 'Race date', 'type' => 'date', 'help' => 'Leave empty if the date is not confirmed yet.' ),
			'month_hint'    => array( 'label' => 'Usual month', 'type' => 'select', 'options' => $months, 'help' => 'Used while the date is TBC.' ),
			'date_note'     => array( 'label' => 'Date note', 'type' => 'text', 'help' => 'e.g. "usually early November" or "venue TBC".' ),
			'place'         => array( 'label' => 'Venue / town', 'type' => 'text' ),
			'lat'           => array( 'label' => 'Latitude', 'type' => 'number', 'step' => 'any' ),
			'lng'           => array( 'label' => 'Longitude', 'type' => 'number', 'step' => 'any' ),
			'distance'      => array( 'label' => 'Distances (text)', 'type' => 'text', 'help' => 'e.g. "10km, 3km & 1km".' ),
			'headline'      => array( 'label' => 'Headline distance', 'type' => 'select', 'options' => $distances, 'help' => 'Used for the finish estimator and the fast-field tag.' ),
			'licensed'      => array( 'label' => 'UKA / Welsh Athletics licensed', 'type' => 'checkbox' ),
			'entry_url'     => array( 'label' => 'Entry link', 'type' => 'url' ),
			'organiser_url' => array( 'label' => 'Organiser website', 'type' => 'url' ),
			'fee'           => array( 'label' => 'Entry fee', 'type' => 'text', 'help' => 'e.g. "£18 (£16 affiliated)".' ),
			'course_record' => array( 'label' => 'Course record', 'type' => 'text', 'help' => 'e.g. "28:21 Dewi Griffiths (2024)".' ),
			'featured'      => array( 'label' => 'Featured listing', 'type' => 'checkbox' ),
			'pro'           => array( 'label' => 'Pro / elite race', 'type' => 'checkbox', 'help' => 'Shows in the separate Pro races section instead of the main calendar.' ),
			'pro_series'    => array( 'label' => 'Series or label', 'type' => 'text', 'help' => 'Pro races only, e.g. "World Athletics Gold Label", "Diamond League", "British Championships".' ),
			'country'       => array( 'label' => 'Country', 'type' => 'text', 'help' => 'Pro races only, e.g. "Germany". Leave empty for UK races.' ),
			'pro_contacts'  => array( 'label' => 'Race contacts', 'type' => 'textarea', 'rows' => 3, 'help' => 'Pro races only. One per line: <code>Elite coordinator | elite@race.com</code>, or a phone number or contact page. Only publish contacts the race lists publicly.' ),
			'elite_route'   => array( 'label' => 'How elite athletes get in', 'type' => 'select', 'options' => array( '' => 'Not known yet', 'entry' => 'Through the race entry site', 'organiser' => 'Contact the organiser / elite coordinator', 'agent' => 'Only through an athlete representative' ), 'help' => 'Pro races only.' ),
			'elite_url'     => array( 'label' => 'Elite entry page', 'type' => 'url', 'help' => 'Pro races only: the elite or championship entry page, or the elite contact page.' ),
			'elite_notes'   => array( 'label' => 'Elite entry notes', 'type' => 'textarea', 'rows' => 2, 'help' => 'Pro races only, e.g. "Elite field by invitation; standards on the website; apply by 1 March".' ),
			'affiliate_url' => array( 'label' => 'Affiliate entry link', 'type' => 'url', 'private' => true, 'help' => 'Optional. If an entry platform gives you an affiliate link for this race, put it here and the Enter button uses it.' ),
			'no_utm'        => array( 'label' => "Don't add tracking tags", 'type' => 'checkbox', 'private' => true, 'help' => 'Tick if the entry site breaks when finalap adds utm_source=finalap to the link.' ),
			'top5'          => array( 'label' => 'Top 5 by year', 'type' => 'textarea', 'rows' => 10, 'help' => 'One finisher per line: <code>2026 | W | 1 | Name | Club | 33:10</code> (W or M).' ),
			'results_url'   => array( 'label' => 'Full results link', 'type' => 'url', 'help' => "Where the full results are published (organiser, timing company or governing body). finalap doesn't store full results: it links to them." ),
			'field'         => array( 'label' => 'Field benchmarks', 'type' => 'textarea', 'rows' => 3, 'help' => 'One year per line: <code>2026 | finishers | winner | 10% | 25% | 50% | 75% | 90%</code> e.g. <code>2026 | 2800 | 28:21 | 36:30 | 41:00 | 47:30 | 55:00 | 62:00</code>' ),
			'source_id'     => array( 'label' => 'Source', 'type' => 'post', 'post_type' => 'rd_source', 'private' => true ),
			'source_ref'    => array( 'label' => 'Source reference', 'type' => 'text', 'private' => true, 'help' => 'The listing ID or URL at the source, used to spot duplicates.' ),
		),
		'athlete'   => array(
			'club_id'       => array( 'label' => 'Current club', 'type' => 'post', 'post_type' => 'club' ),
			'prev_clubs'    => array( 'label' => 'Previous clubs', 'type' => 'text' ),
			'category'      => array( 'label' => 'Category', 'type' => 'select', 'options' => array( 'Senior men' => 'Senior men', 'Senior women' => 'Senior women', 'Masters men' => 'Masters men', 'Masters women' => 'Masters women' ) ),
			'events'        => array( 'label' => 'Main events', 'type' => 'text', 'help' => 'e.g. "Marathon · Half · XC".' ),
			'k5_track'      => array( 'label' => '5km best (track)', 'type' => 'text' ),
			'k5_road'       => array( 'label' => '5km best (road)', 'type' => 'text' ),
			'k10_track'     => array( 'label' => '10km best (track)', 'type' => 'text' ),
			'k10_road'      => array( 'label' => '10km best (road)', 'type' => 'text' ),
			'extra1_label'  => array( 'label' => 'Extra stat 1 label', 'type' => 'text', 'help' => 'e.g. "Marathon PB".' ),
			'extra1'        => array( 'label' => 'Extra stat 1', 'type' => 'text' ),
			'extra2_label'  => array( 'label' => 'Extra stat 2 label', 'type' => 'text' ),
			'extra2'        => array( 'label' => 'Extra stat 2', 'type' => 'text' ),
			'highlight'     => array( 'label' => 'Highlight line', 'type' => 'text', 'help' => 'e.g. "Nine-time Welsh XC champion".' ),
			'coach_links'   => array( 'label' => 'Coaching links', 'type' => 'textarea', 'rows' => 2, 'help' => 'One per line: <code>The Dewi Plan | https://…</code>' ),
			'social_links'  => array( 'label' => 'Social links', 'type' => 'textarea', 'rows' => 3, 'help' => 'One per line, Instagram or YouTube only: <code>Instagram | Instagram (personal) | https://…</code>' ),
			'po10_url'      => array( 'label' => 'Power of 10 profile', 'type' => 'url', 'help' => 'Where the figures were checked.' ),
			'checked_on'    => array( 'label' => 'Figures checked on', 'type' => 'date' ),
			'consent'       => array( 'label' => 'Athlete has agreed to be listed', 'type' => 'checkbox', 'private' => true, 'help' => 'Profiles without consent stay as drafts.' ),
		),
		'club'      => array(
			'town'          => array( 'label' => 'Town', 'type' => 'text' ),
			'lat'           => array( 'label' => 'Latitude', 'type' => 'number', 'step' => 'any', 'help' => "Roughly where the club is based (its town is fine). Used to suggest nearby athletes to race organisers." ),
			'lng'           => array( 'label' => 'Longitude', 'type' => 'number', 'step' => 'any' ),
			'website'       => array( 'label' => 'Website', 'type' => 'url' ),
			'club_type'     => array( 'label' => 'Club type', 'type' => 'select', 'options' => array( '' => '—', 'Athletics club' => 'Athletics club', 'Running club' => 'Running club', 'Trail & fell club' => 'Trail & fell club', 'Triathlon club' => 'Triathlon club' ) ),
			'affiliated_to' => array( 'label' => 'Affiliated to', 'type' => 'text' ),
		),
		'rd_source' => array(
			'url'             => array( 'label' => 'Address (URL)', 'type' => 'url' ),
			'source_type'     => array( 'label' => 'Type', 'type' => 'select', 'options' => finalap_options( array( 'Governing body', 'Entry & results platform', 'Rankings / results', 'Regional league', 'Association calendar', 'National series', 'Event organiser', 'Club fixtures page', 'Submission', 'Other' ) ) ),
			'race_types'      => array( 'label' => 'Race types covered', 'type' => 'text' ),
			'provides'        => array( 'label' => 'Provides', 'type' => 'text', 'help' => 'e.g. "Fixtures; results".' ),
			'format'          => array( 'label' => 'Format', 'type' => 'text', 'help' => 'Web page, PDF, calendar feed, CSV, API…' ),
			'check_method'    => array( 'label' => 'How it is checked', 'type' => 'select', 'options' => finalap_options( array( 'Automatic', 'Change-watched', 'Manual' ) ) ),
			'check_frequency' => array( 'label' => 'How often', 'type' => 'select', 'options' => finalap_options( array( 'Nightly', 'Weekly', 'Monthly', 'As needed' ) ) ),
			'priority'        => array( 'label' => 'Priority', 'type' => 'select', 'options' => finalap_options( array( '1', '2', '3' ) ) ),
			'expect_text'     => array( 'label' => 'Expected text', 'type' => 'text', 'help' => 'Optional. If this text is missing from the page, the source goes amber.' ),
			'permission'      => array( 'label' => 'Permission', 'type' => 'text' ),
			'contact'         => array( 'label' => 'Contact', 'type' => 'text' ),
			'url_checked'     => array( 'label' => 'Address confirmed', 'type' => 'checkbox' ),
			'notes'           => array( 'label' => 'Notes', 'type' => 'textarea', 'rows' => 3 ),
		),
	);
	return $fields[ $post_type ] ?? array();
}

function finalap_options( array $values ) {
	return array_combine( $values, $values );
}

/** Register meta so the REST API and block editor know about public fields. */
add_action( 'init', function () {
	foreach ( array( 'race', 'athlete', 'club', 'rd_source' ) as $pt ) {
		foreach ( finalap_fields( $pt ) as $key => $f ) {
			register_post_meta( $pt, 'rd_' . $key, array(
				'type'          => in_array( $f['type'], array( 'checkbox' ), true ) ? 'boolean' : ( in_array( $f['type'], array( 'post' ), true ) ? 'integer' : 'string' ),
				'single'        => true,
				'show_in_rest'  => 'rd_source' !== $pt && empty( $f['private'] ),
				'auth_callback' => fn() => current_user_can( 'edit_posts' ),
			) );
		}
	}
} );

/** Edit boxes. */
add_action( 'add_meta_boxes', function () {
	$titles = array( 'race' => 'Race details', 'athlete' => 'Athlete details', 'club' => 'Club details', 'rd_source' => 'Source details' );
	foreach ( $titles as $pt => $title ) {
		add_meta_box( 'finalap_fields', $title, 'finalap_render_fields', $pt, 'normal', 'high' );
	}
} );

function finalap_render_fields( $post ) {
	wp_nonce_field( 'finalap_save_fields', 'finalap_fields_nonce' );
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( finalap_fields( $post->post_type ) as $key => $f ) {
		$name  = 'rd_' . $key;
		$value = get_post_meta( $post->ID, $name, true );
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
		switch ( $f['type'] ) {
			case 'textarea':
				printf( '<textarea class="large-text code" rows="%d" id="%s" name="%s">%s</textarea>', (int) ( $f['rows'] ?? 4 ), esc_attr( $name ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $name ), esc_attr( $name ) );
				foreach ( $f['options'] as $opt => $label ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $opt ), selected( (string) $value, (string) $opt, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'checkbox':
				printf( '<input type="checkbox" id="%s" name="%s" value="1"%s>', esc_attr( $name ), esc_attr( $name ), checked( (bool) $value, true, false ) );
				break;
			case 'post':
				// Search box rather than a drop-down: there can be thousands of clubs.
				// The chosen ID goes in the hidden field; the text box is only for searching.
				$current = $value ? get_post( (int) $value ) : null;
				printf(
					'<div class="rd-lookup" data-lookup="%1$s" data-hidden="%2$s"><input type="search" class="regular-text" id="%2$s" value="%3$s" placeholder="Start typing to search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"><input type="hidden" name="%2$s" value="%4$s"></div>',
					esc_attr( $f['post_type'] ),
					esc_attr( $name ),
					esc_attr( $current ? $current->post_title : '' ),
					$current ? (int) $current->ID : ''
				);
				$f['help'] = trim( ( $f['help'] ?? '' ) . ' Type part of the name and choose from the list. Clear the box to remove it.' );
				break;
			default:
				$type = in_array( $f['type'], array( 'url', 'date', 'number' ), true ) ? $f['type'] : 'text';
				printf( '<input class="regular-text" type="%s" id="%s" name="%s" value="%s"%s>', esc_attr( $type ), esc_attr( $name ), esc_attr( $name ), esc_attr( $value ), isset( $f['step'] ) ? ' step="' . esc_attr( $f['step'] ) . '"' : '' );
		}
		if ( ! empty( $f['help'] ) ) {
			echo '<p class="description">' . wp_kses( $f['help'], array( 'code' => array() ) ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

add_action( 'save_post', function ( $post_id, $post ) {
	if ( ! isset( $_POST['finalap_fields_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['finalap_fields_nonce'] ), 'finalap_save_fields' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$values = array();
	foreach ( finalap_fields( $post->post_type ) as $key => $f ) {
		$raw            = wp_unslash( $_POST[ 'rd_' . $key ] ?? '' );
		$values[ $key ] = $raw;
	}
	finalap_save_fields( $post_id, $post->post_type, $values );
}, 10, 2 );

/** Sanitise and store field values. Used by the edit screen and the importers. */
function finalap_save_fields( $post_id, $post_type, array $values ) {
	foreach ( finalap_fields( $post_type ) as $key => $f ) {
		if ( ! array_key_exists( $key, $values ) ) {
			continue;
		}
		$v = $values[ $key ];
		switch ( $f['type'] ) {
			case 'checkbox':
				$v = in_array( strtolower( (string) $v ), array( '1', 'yes', 'true', 'on' ), true ) ? 1 : 0;
				break;
			case 'url':
				$v = esc_url_raw( trim( (string) $v ) );
				break;
			case 'number':
				$v = is_numeric( $v ) ? (string) (float) $v : '';
				break;
			case 'post':
				$v = absint( $v ) ?: '';
				break;
			case 'date':
				$v = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ? $v : '';
				break;
			case 'textarea':
				$v = sanitize_textarea_field( (string) $v );
				break;
			default:
				$v = sanitize_text_field( (string) $v );
		}
		if ( '' === $v || null === $v ) {
			delete_post_meta( $post_id, 'rd_' . $key );
		} else {
			update_post_meta( $post_id, 'rd_' . $key, $v );
		}
	}
	if ( 'race' === $post_type ) {
		finalap_update_race_flags( $post_id );
	}
}

/** Athletes without recorded consent can't be published: they stay as drafts. */
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
	if ( 'athlete' !== $data['post_type'] || 'publish' !== $data['post_status'] ) {
		return $data;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- nonce is checked in save_post; this only reads the box.
	$consent = isset( $_POST['finalap_fields_nonce'] )
		? ! empty( $_POST['rd_consent'] )
		: (bool) get_post_meta( (int) ( $postarr['ID'] ?? 0 ), 'rd_consent', true );
	if ( ! $consent ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}, 10, 2 );

add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( $screen && 'athlete' === $screen->post_type && 'post' === $screen->base ) {
		echo '<div class="notice notice-info"><p>Athlete profiles can only be published once <strong>Athlete has agreed to be listed</strong> is ticked. Use public race data only: no dates of birth, addresses or contact details.</p></div>';
	}
} );

/** Work out the fast-field tag and a sortable date for a race. */
function finalap_update_race_flags( $post_id ) {
	$headline = get_post_meta( $post_id, 'rd_headline', true ) ?: 'other';
	$limit    = finalap_distances()[ $headline ]['fast'] ?? 0;
	$field    = finalap_latest_field( $post_id );
	$winner   = $field ? $field['t'][0] : null;
	if ( null === $winner ) {
		// No benchmarks yet: use the fastest winner (men or women) from the latest year in the top 5.
		$top5 = finalap_parse_top5( get_post_meta( $post_id, 'rd_top5', true ) );
		if ( $top5 ) {
			foreach ( reset( $top5 ) as $rows ) {
				foreach ( $rows as $row ) {
					$t = 1 === $row[0] ? finalap_parse_time( $row[3] ) : null;
					if ( null !== $t && ( null === $winner || $t < $winner ) ) {
						$winner = $t;
					}
				}
			}
		}
	}
	$fast     = $limit && null !== $winner && $winner < $limit;
	update_post_meta( $post_id, 'rd_fast', $fast ? 1 : 0 );

	// Sort key: the real date if known, otherwise the 15th of the usual month next time it comes round.
	$date = get_post_meta( $post_id, 'rd_date', true );
	if ( ! $date ) {
		$month = (int) get_post_meta( $post_id, 'rd_month_hint', true );
		if ( $month ) {
			$year = (int) gmdate( 'Y' );
			if ( $month < (int) gmdate( 'n' ) ) {
				$year++;
			}
			$date = sprintf( '%04d-%02d-15', $year, $month );
		}
	}
	update_post_meta( $post_id, 'rd_sort_date', $date ?: '9999-12-31' );

	finalap_index_race( $post_id ); // keep the race finder's index in step
}
