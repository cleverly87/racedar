<?php
/**
 * Race invitations: organisers ask racedar to approach athletes about their race.
 *
 *   [racedar_invite_form]  On the "For organisers" page.
 *
 * The organiser chooses their race from a list of upcoming races, or adds it there and then (saved as
 * pending for review). Athletes are suggested nearest first by their club's location (we don't know
 * where athletes live), within a distance the organiser can widen. They pick up to RACEDAR_INVITE_MAX
 * athletes (searchable), can name others
 * who aren't on the site, sets out the package (entry, travel, accommodation, appearance fee,
 * prize money, bonuses) and must accept the organiser terms, which include racedar's finder's fee
 * if an introduced athlete races.
 *
 * racedar holds no athlete contact details, so the request is emailed to you and you pass it on.
 * Nothing from the form is stored on the site.
 */

defined( 'ABSPATH' ) || exit;

define( 'RACEDAR_INVITE_MAX', 10 );

add_shortcode( 'racedar_invite_form', 'racedar_invite_form' );
add_action( 'admin_post_nopriv_racedar_invite', 'racedar_handle_invite' );
add_action( 'admin_post_racedar_invite', 'racedar_handle_invite' );

/** Athletes listed on racedar (published profiles, which already need consent). */
function racedar_invitable_athletes() {
	return get_posts( array(
		'post_type'   => 'athlete',
		'post_status' => 'publish',
		'numberposts' => 2000,
		'orderby'     => 'title',
		'order'       => 'ASC',
	) );
}

/** The package an organiser can offer. key => [ label, detail field label (or '' for none), placeholder ]. */
function racedar_invite_offers() {
	return array(
		'entry'   => array( 'Free entry', '', '' ),
		'travel'  => array( 'Travel', 'Travel details', 'e.g. up to £150 each, or train fares paid' ),
		'accom'   => array( 'Accommodation', 'Nights and where', 'e.g. 2 nights, hotel near the start' ),
		'fee'     => array( 'Appearance fee', 'Amount per athlete', 'e.g. £250' ),
		'prize'   => array( 'Prize money', 'Prizes', 'e.g. 1st £500, 2nd £250, 3rd £100 (men and women)' ),
		'bonus'   => array( 'Time or course record bonus', 'Bonus', 'e.g. £200 for a course record' ),
		'pacing'  => array( 'Paid pacing role', 'Pacing details', 'e.g. pace the 32-minute group, £100' ),
	);
}

/** Upcoming published races for the "Which race?" list (pro races included). */
function racedar_invite_races() {
	return get_posts( array(
		'post_type'   => 'race',
		'post_status' => 'publish',
		'numberposts' => 1000,
		'meta_query'  => array( array( 'key' => 'rd_sort_date', 'value' => wp_date( 'Y-m-d' ), 'compare' => '>=' ) ),
		'meta_key'    => 'rd_sort_date',
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
	) );
}

/** Towns with a map position, taken from clubs. [ 'Swansea' => [51.62, -3.94], … ] */
function racedar_invite_towns() {
	$towns = array();
	foreach ( get_posts( array( 'post_type' => 'club', 'post_status' => 'publish', 'numberposts' => 2000 ) ) as $c ) {
		$town = get_post_meta( $c->ID, 'rd_town', true );
		$lat  = get_post_meta( $c->ID, 'rd_lat', true );
		$lng  = get_post_meta( $c->ID, 'rd_lng', true );
		if ( $town && is_numeric( $lat ) && is_numeric( $lng ) && ! isset( $towns[ $town ] ) ) {
			$towns[ $town ] = array( (float) $lat, (float) $lng );
		}
	}
	ksort( $towns );
	return $towns;
}

function racedar_terms_url() {
	$p = get_page_by_path( 'organiser-terms' );
	return $p ? get_permalink( $p ) : home_url( '/organiser-terms/' );
}

/** Date shown in the race list, e.g. "12 Sep 2027" or "TBC (Sep)". */
function racedar_invite_race_label( $race ) {
	$date = get_post_meta( $race->ID, 'rd_date', true );
	if ( $date ) {
		$when = wp_date( 'j M Y', strtotime( $date ) );
	} else {
		$m    = (int) get_post_meta( $race->ID, 'rd_month_hint', true );
		$when = 'TBC' . ( $m ? ' (' . wp_date( 'M', mktime( 0, 0, 0, $m, 1 ) ) . ')' : '' );
	}
	$place = get_post_meta( $race->ID, 'rd_place', true );
	return $race->post_title . ' · ' . $when . ( $place ? ' · ' . $place : '' );
}

function racedar_invite_form() {
	$athletes = racedar_invitable_athletes();
	$selected = absint( $_GET['athlete'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- only preselects a box
	ob_start();
	?>
	<form id="rd-form-invite" class="rd-form rd-invite" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php echo racedar_form_notice( 'invite' ); // phpcs:ignore ?>
		<input type="hidden" name="action" value="racedar_invite">
		<?php wp_nonce_field( 'racedar_invite', '_rdnonce' ); ?>
		<?php echo racedar_honeypot(); // phpcs:ignore ?>

		<h3>Your race</h3>
		<p><label for="rd-iv-race">Which race are you inviting athletes to?</label>
		<select id="rd-iv-race" name="race_id" required>
			<option value="">Choose your race</option>
			<?php foreach ( racedar_invite_races() as $r ) :
				$lat = get_post_meta( $r->ID, 'rd_lat', true );
				$lng = get_post_meta( $r->ID, 'rd_lng', true );
				?>
				<option value="<?php echo (int) $r->ID; ?>"<?php if ( is_numeric( $lat ) && is_numeric( $lng ) ) : ?> data-lat="<?php echo esc_attr( $lat ); ?>" data-lng="<?php echo esc_attr( $lng ); ?>"<?php endif; ?>><?php echo esc_html( racedar_invite_race_label( $r ) ); ?></option>
			<?php endforeach; ?>
			<option value="new">My race isn't listed: add it free</option>
		</select></p>

		<div class="rd-newrace" id="rd-newrace" hidden>
			<p class="muted">We'll add your race to the calendar for free once we've checked it.</p>
			<p><label for="rd-nr-name">Race name</label><input id="rd-nr-name" name="new_name" maxlength="200"></p>
			<p><label for="rd-nr-date">Date</label><input id="rd-nr-date" type="date" name="new_date"></p>
			<p><label for="rd-nr-place">Venue and town</label><input id="rd-nr-place" name="new_place" maxlength="200" placeholder="e.g. Swansea seafront"></p>
			<p><label for="rd-nr-town">Nearest town (for suggesting local athletes)</label>
			<select id="rd-nr-town" name="new_town">
				<option value="">Choose the nearest town</option>
				<?php foreach ( racedar_invite_towns() as $town => $ll ) : ?>
					<option value="<?php echo esc_attr( $town ); ?>" data-lat="<?php echo esc_attr( $ll[0] ); ?>" data-lng="<?php echo esc_attr( $ll[1] ); ?>"><?php echo esc_html( $town ); ?></option>
				<?php endforeach; ?>
				<option value="other">Somewhere else</option>
			</select></p>
			<p><label for="rd-nr-dist">Distances</label><input id="rd-nr-dist" name="new_distance" maxlength="200" placeholder="e.g. 10km and 2km fun run"></p>
			<p><label for="rd-nr-type">Race type</label><select id="rd-nr-type" name="new_type">
				<?php foreach ( get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) ) as $t ) : ?><option><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?>
			</select></p>
			<p><label for="rd-nr-entry">Entry link (optional)</label><input id="rd-nr-entry" type="url" name="new_entry_url" maxlength="500"></p>
		</div>

		<h3>Athletes</h3>
		<fieldset class="rd-picker" data-max="<?php echo (int) RACEDAR_INVITE_MAX; ?>">
			<legend>Who would you like to invite? Choose up to <?php echo (int) RACEDAR_INVITE_MAX; ?>.</legend>
			<p class="rd-picker__near" hidden>Showing athletes whose club is within
				<label for="rd-iv-radius" class="screen-reader-text">Distance</label>
				<select id="rd-iv-radius">
					<option value="25">25 miles</option>
					<option value="50" selected>50 miles</option>
					<option value="100">100 miles</option>
					<option value="0">any distance</option>
				</select>
				of your race, nearest first. We go by club, as we don't know where athletes live.</p>
			<p><label for="rd-iv-search" class="screen-reader-text">Search athletes</label>
			<input id="rd-iv-search" type="search" placeholder="Search by name, club or event" autocomplete="off"></p>
			<p class="rd-picker__count" role="status"><span>0</span> of <?php echo (int) RACEDAR_INVITE_MAX; ?> chosen</p>
			<div class="rd-picker__list">
				<?php foreach ( $athletes as $a ) :
					$club_id = (int) get_post_meta( $a->ID, 'rd_club_id', true );
					$club    = $club_id ? get_the_title( $club_id ) : '';
					$clat    = $club_id ? get_post_meta( $club_id, 'rd_lat', true ) : '';
					$clng    = $club_id ? get_post_meta( $club_id, 'rd_lng', true ) : '';
					$events  = get_post_meta( $a->ID, 'rd_events', true );
					?>
					<label data-search="<?php echo esc_attr( strtolower( $a->post_title . ' ' . $club . ' ' . $events ) ); ?>"<?php if ( is_numeric( $clat ) && is_numeric( $clng ) ) : ?> data-lat="<?php echo esc_attr( $clat ); ?>" data-lng="<?php echo esc_attr( $clng ); ?>"<?php endif; ?>>
						<input type="checkbox" name="athletes[]" value="<?php echo (int) $a->ID; ?>"<?php checked( $selected, $a->ID ); ?>>
						<span><?php echo esc_html( $a->post_title ); ?> <small><?php echo esc_html( implode( ' · ', array_filter( array( $club, $events ) ) ) ); ?><b class="rd-picker__miles"></b></small></span>
					</label>
				<?php endforeach; ?>
			</div>
			<label><input type="checkbox" name="any" value="1"<?php checked( ! $selected ); ?>> Also suggest other suitable athletes</label>
		</fieldset>
		<p><label for="rd-iv-other">Athletes not on racedar (optional)</label><input id="rd-iv-other" name="other_athletes" maxlength="500" placeholder="Names, separated by commas"></p>
		<p><label for="rd-iv-level">Level you're looking for (optional)</label><input id="rd-iv-level" name="level" maxlength="200" placeholder="e.g. sub-30 10km men, sub-34 women"></p>

		<h3>What you're offering</h3>
		<fieldset class="rd-offers">
			<legend>Tick everything that's included</legend>
			<?php foreach ( racedar_invite_offers() as $key => $o ) : ?>
				<div class="rd-offer">
					<label><input type="checkbox" name="offer[<?php echo esc_attr( $key ); ?>]" value="1"> <?php echo esc_html( $o[0] ); ?></label>
					<?php if ( $o[1] ) : ?>
						<div class="rd-offer__detail"><label for="rd-iv-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $o[1] ); ?></label>
						<input id="rd-iv-<?php echo esc_attr( $key ); ?>" name="offer_detail[<?php echo esc_attr( $key ); ?>]" maxlength="300" placeholder="<?php echo esc_attr( $o[2] ); ?>"></div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</fieldset>
		<p><label for="rd-iv-notes">Anything else (optional)</label><textarea id="rd-iv-notes" name="notes" rows="3" maxlength="2000" placeholder="Field size, who else is coming, deadlines for a reply…"></textarea></p>

		<h3>Your details</h3>
		<p><label for="rd-iv-name">Your name</label><input id="rd-iv-name" name="name" required maxlength="200"></p>
		<p><label for="rd-iv-role">Your role (optional)</label><input id="rd-iv-role" name="role" maxlength="200" placeholder="e.g. Race director"></p>
		<p><label for="rd-iv-email">Your email</label><input id="rd-iv-email" type="email" name="email" required maxlength="200">
		<small>So we can reply with who's interested. It's sent to us by email and isn't stored on the site.</small></p>
		<p class="rd-terms"><label><input type="checkbox" name="terms" value="1" required> I agree to the <a href="<?php echo esc_url( racedar_terms_url() ); ?>" target="_blank">organiser terms</a>, including racedar's finder's fee if an athlete we introduce turns up and runs.</label></p>
		<p><button type="submit" class="rd-btn rd-btn--primary">Send invitation request</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function racedar_handle_invite() {
	$guard = racedar_form_guard( 'racedar_invite' );
	if ( 'spam' === $guard ) {
		racedar_back( 'invite', 'invite' );
	}
	if ( 'ok' !== $guard ) {
		racedar_back( $guard, 'invite' );
	}
	$text  = fn( $key, $max = 300 ) => mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ), 0, $max );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$name  = $text( 'name', 200 );
	if ( ! is_email( $email ) || ! $name || empty( $_POST['terms'] ) ) {
		racedar_back( 'error', 'invite' );
	}

	// The race: one already on racedar, or a new one added as a draft for review.
	$race_id  = sanitize_key( wp_unslash( $_POST['race_id'] ?? '' ) );
	$new_race = 'new' === $race_id;
	if ( $new_race ) {
		$race = $text( 'new_name', 200 );
		if ( ! $race ) {
			racedar_back( 'error', 'invite' );
		}
		$race_id = racedar_invite_add_race( $race, $text );
		if ( ! $race_id ) {
			racedar_back( 'error', 'invite' );
		}
	} else {
		$race_id = absint( $race_id );
		if ( 'race' !== get_post_type( $race_id ) || 'publish' !== get_post_status( $race_id ) ) {
			racedar_back( 'error', 'invite' );
		}
		$race = get_the_title( $race_id );
	}

	// Athletes: only real, published profiles, and no more than the limit.
	$allowed = wp_list_pluck( racedar_invitable_athletes(), 'post_title', 'ID' );
	$picked  = array();
	foreach ( (array) ( $_POST['athletes'] ?? array() ) as $id ) {
		$id = absint( $id );
		if ( isset( $allowed[ $id ] ) && count( $picked ) < RACEDAR_INVITE_MAX ) {
			$picked[ $id ] = $allowed[ $id ];
		}
	}
	$any   = ! empty( $_POST['any'] );
	$other = $text( 'other_athletes', 500 );
	if ( ! $picked && ! $any && ! $other ) {
		racedar_back( 'error', 'invite' );
	}

	// The package.
	$ticked  = (array) ( $_POST['offer'] ?? array() );
	$details = (array) ( $_POST['offer_detail'] ?? array() );
	$package = array();
	foreach ( racedar_invite_offers() as $key => $o ) {
		if ( empty( $ticked[ $key ] ) ) {
			continue;
		}
		$d         = isset( $details[ $key ] ) ? mb_substr( sanitize_text_field( wp_unslash( $details[ $key ] ) ), 0, 300 ) : '';
		$package[] = '  - ' . $o[0] . ( $d ? ': ' . $d : '' );
	}

	$lines = array(
		'Race invitation request',
		'',
		'Race: ' . racedar_invite_race_label( get_post( $race_id ) ),
		$new_race ? 'NEW RACE, added as pending for you to review: ' . get_edit_post_link( $race_id, 'raw' ) : 'Race page: ' . get_permalink( $race_id ),
		'',
		'Athletes asked for: ' . ( $picked ? implode( ', ', $picked ) : '(none picked)' ),
	);
	if ( $other ) {
		$lines[] = 'Not on racedar: ' . $other;
	}
	if ( $any ) {
		$lines[] = 'Also wants suggestions of other suitable athletes';
	}
	if ( $text( 'level', 200 ) ) {
		$lines[] = 'Level wanted: ' . $text( 'level', 200 );
	}
	$lines[] = '';
	$lines[] = 'Offering:';
	$lines[] = $package ? implode( "\n", $package ) : '  (nothing ticked)';
	$lines[] = '';
	$lines[] = 'Notes:';
	$lines[] = sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ) ?: '(none)';
	$lines[] = '';
	$lines[] = sprintf( 'From: %s%s <%s>', $name, $text( 'role', 200 ) ? ' (' . $text( 'role', 200 ) . ')' : '', $email );
	$lines[] = 'Agreed to the organiser terms: yes, ' . wp_date( 'j M Y H:i' ) . ' (' . racedar_terms_url() . ')';
	$lines[] = '';
	$lines[] = "Next step: pass the invitation on to the athletes and reply to the organiser with who's interested.";
	$lines[] = 'Keep this email: it is the record that the organiser accepted the terms. Nothing from this form is stored on the site.';

	wp_mail( racedar_notify_email(), '[racedar] Invitation request: ' . $race, implode( "\n", $lines ), array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
	racedar_back( $new_race ? 'race_invite' : 'invite', 'invite' );
}

/** Add an organiser's race from the invitation form, as pending, with its rough position from the nearest town. */
function racedar_invite_add_race( $title, $text ) {
	$id = wp_insert_post( array( 'post_type' => 'race', 'post_status' => 'pending', 'post_title' => $title ) );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	$towns = racedar_invite_towns();
	$town  = $text( 'new_town', 100 );
	$ll    = $towns[ $town ] ?? null; // only towns from our own list
	racedar_save_fields( $id, 'race', array(
		'date'      => $text( 'new_date', 20 ),
		'place'     => $text( 'new_place', 200 ) ?: ( $ll ? $town : '' ),
		'distance'  => $text( 'new_distance', 200 ),
		'entry_url' => wp_unslash( $_POST['new_entry_url'] ?? '' ),
		'lat'       => $ll ? $ll[0] : '',
		'lng'       => $ll ? $ll[1] : '',
	) );
	$type = $text( 'new_type', 100 );
	if ( $type && term_exists( $type, 'race_type' ) ) {
		wp_set_object_terms( $id, $type, 'race_type' );
	}
	return $id;
}
