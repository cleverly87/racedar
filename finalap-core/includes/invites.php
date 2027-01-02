<?php
/**
 * Race invitations: organisers ask finalap to approach athletes about their race.
 *
 *   [finalap_invite_form]  On the "For organisers" page.
 *
 * The organiser searches for their race among upcoming races, or adds it there and then (saved as
 * pending for review). Athletes are suggested nearest first by their club's location (we don't know
 * where athletes live), within a distance the organiser can widen. They pick up to FINALAP_INVITE_MAX
 * athletes (searchable), can name others
 * who aren't on the site, sets out the package (entry, travel, accommodation, appearance fee,
 * prize money, bonuses) and must accept the organiser terms, which include finalap's finder's fee
 * if an introduced athlete races.
 *
 * finalap holds no athlete contact details, so the request is emailed to you and you pass it on.
 * Nothing from the form is stored on the site.
 */

defined( 'ABSPATH' ) || exit;

define( 'FINALAP_INVITE_MAX', 10 );

add_shortcode( 'finalap_invite_form', 'finalap_invite_form' );
add_action( 'admin_post_nopriv_finalap_invite', 'finalap_handle_invite' );
add_action( 'admin_post_finalap_invite', 'finalap_handle_invite' );

/** A published athlete (published profiles already need consent), or false. */
function finalap_is_invitable( $id ) {
	return 'athlete' === get_post_type( $id ) && 'publish' === get_post_status( $id );
}

/** The package an organiser can offer. key => [ label, detail field label (or '' for none), placeholder ]. */
function finalap_invite_offers() {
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

function finalap_terms_url() {
	$p = get_page_by_path( 'organiser-terms' );
	return $p ? get_permalink( $p ) : home_url( '/organiser-terms/' );
}

/** Date shown in the race list, e.g. "12 Sep 2027" or "TBC (Sep)". */
function finalap_invite_race_label( $race ) {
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

function finalap_invite_form() {
	// phpcs:disable WordPress.Security.NonceVerification -- only preselect a race or athlete
	$selected = absint( $_GET['athlete'] ?? 0 );
	$selected = $selected && finalap_is_invitable( $selected ) ? $selected : 0;
	$race     = absint( $_GET['race'] ?? 0 );
	$race     = $race && 'race' === get_post_type( $race ) && 'publish' === get_post_status( $race ) && ( finalap_pro_visible() || ! get_post_meta( $race, 'rd_pro', true ) ) ? get_post( $race ) : null;
	// phpcs:enable
	ob_start();
	?>
	<form id="rd-form-invite" class="rd-form rd-invite" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php echo finalap_form_notice( 'invite' ); // phpcs:ignore ?>
		<input type="hidden" name="action" value="finalap_invite">
		<?php wp_nonce_field( 'finalap_invite', '_rdnonce' ); ?>
		<?php echo finalap_honeypot(); // phpcs:ignore ?>

		<h3>Your race</h3>
		<?php
		$race_lat = $race ? get_post_meta( $race->ID, 'rd_lat', true ) : '';
		$race_lng = $race ? get_post_meta( $race->ID, 'rd_lng', true ) : '';
		?>
		<p><label for="rd-iv-race-q">Which race are you inviting athletes to?</label>
		<input type="search" id="rd-iv-race-q" class="rd-search" placeholder="Start typing the race name" autocomplete="off" value="<?php echo esc_attr( $race ? finalap_invite_race_label( $race ) : '' ); ?>">
		<input type="hidden" name="race_id" id="rd-iv-race" value="<?php echo $race ? (int) $race->ID : ''; ?>"<?php if ( is_numeric( $race_lat ) && is_numeric( $race_lng ) ) : ?> data-lat="<?php echo esc_attr( $race_lat ); ?>" data-lng="<?php echo esc_attr( $race_lng ); ?>"<?php endif; ?>>
		<small>Choose your race from the list as you type.</small></p>
		<p><label class="rd-check"><input type="checkbox" id="rd-iv-new" name="race_new" value="1"> My race isn't listed: add it free</label></p>

		<div class="rd-newrace" id="rd-newrace" hidden>
			<p class="muted">We'll add your race to the calendar for free once we've checked it.</p>
			<p><label for="rd-nr-name">Race name</label><input id="rd-nr-name" name="new_name" maxlength="200"></p>
			<p><label for="rd-nr-date">Date</label><input id="rd-nr-date" type="date" name="new_date"></p>
			<p><label for="rd-nr-place">Venue and town</label><input id="rd-nr-place" name="new_place" maxlength="200" placeholder="e.g. Swansea seafront"></p>
			<p><label for="rd-nr-town">Nearest town (for suggesting local athletes)</label>
			<input type="search" id="rd-nr-town" name="new_town" class="rd-search" maxlength="100" placeholder="Start typing the town" autocomplete="off">
			<small>Choose from the list if your town is there. If it isn't, just type it.</small></p>
			<p><label for="rd-nr-dist">Distances</label><input id="rd-nr-dist" name="new_distance" maxlength="200" placeholder="e.g. 10km and 2km fun run"></p>
			<p><label for="rd-nr-type">Race type</label><select id="rd-nr-type" name="new_type">
				<?php foreach ( get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) ) as $t ) : ?><option><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?>
			</select></p>
			<p><label for="rd-nr-entry">Entry link (optional)</label><input id="rd-nr-entry" type="url" name="new_entry_url" maxlength="500"></p>
		</div>

		<h3>Athletes</h3>
		<fieldset class="rd-picker" data-max="<?php echo (int) FINALAP_INVITE_MAX; ?>">
			<legend>Who would you like to invite? Choose up to <?php echo (int) FINALAP_INVITE_MAX; ?>.</legend>
			<p class="rd-picker__near" hidden>Showing athletes whose club is within
				<label for="rd-iv-radius" class="screen-reader-text">Distance</label>
				<select id="rd-iv-radius">
					<option value="25">25 miles</option>
					<option value="50" selected>50 miles</option>
					<option value="100">100 miles</option>
					<option value="0">any distance</option>
				</select>
				of your race, nearest first. We go by club, as we don't know where athletes live.</p>
			<p class="rd-picker__count" role="status"><span><?php echo $selected ? 1 : 0; ?></span> of <?php echo (int) FINALAP_INVITE_MAX; ?> chosen</p>
			<ul class="rd-picker__chosen"><?php if ( $selected ) : ?><li data-id="<?php echo (int) $selected; ?>"><?php echo esc_html( get_the_title( $selected ) ); ?> <button type="button" aria-label="<?php echo esc_attr( 'Remove ' . get_the_title( $selected ) ); ?>">×</button><input type="hidden" name="athletes[]" value="<?php echo (int) $selected; ?>"></li><?php endif; ?></ul>
			<p><label for="rd-iv-search" class="screen-reader-text">Search athletes</label>
			<input id="rd-iv-search" type="search" placeholder="Search by name, club or event" autocomplete="off"></p>
			<div class="rd-picker__list" aria-live="polite"><p class="muted">Choose your race to see athletes nearby, or search by name.</p></div>
			<p class="rd-picker__more" hidden><button type="button" class="link-btn">Show more athletes</button></p>
			<noscript><p class="muted">Picking athletes needs JavaScript. You can still name them in the box below.</p></noscript>
			<label><input type="checkbox" name="any" value="1"<?php checked( ! $selected ); ?>> Also suggest other suitable athletes</label>
		</fieldset>
		<p><label for="rd-iv-other">Athletes not on finalap (optional)</label><input id="rd-iv-other" name="other_athletes" maxlength="500" placeholder="Names, separated by commas"></p>
		<p><label for="rd-iv-level">Level you're looking for (optional)</label><input id="rd-iv-level" name="level" maxlength="200" placeholder="e.g. sub-30 10km men, sub-34 women"></p>

		<h3>What you're offering</h3>
		<fieldset class="rd-offers">
			<legend>Tick everything that's included</legend>
			<?php foreach ( finalap_invite_offers() as $key => $o ) : ?>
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
		<p class="rd-terms"><label><input type="checkbox" name="terms" value="1" required> I agree to the <a href="<?php echo esc_url( finalap_terms_url() ); ?>" target="_blank">organiser terms</a>, including finalap's finder's fee if an athlete we introduce turns up and runs.</label></p>
		<p><button type="submit" class="rd-btn rd-btn--primary">Send invitation request</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function finalap_handle_invite() {
	$guard = finalap_form_guard( 'finalap_invite' );
	if ( 'spam' === $guard ) {
		finalap_back( 'invite', 'invite' );
	}
	if ( 'ok' !== $guard ) {
		finalap_back( $guard, 'invite' );
	}
	$text  = fn( $key, $max = 300 ) => mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ), 0, $max );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$name  = $text( 'name', 200 );
	if ( ! is_email( $email ) || ! $name || empty( $_POST['terms'] ) ) {
		finalap_back( 'error', 'invite' );
	}

	// The race: one already on finalap, or a new one added as a draft for review.
	$new_race = ! empty( $_POST['race_new'] );
	if ( $new_race ) {
		$race = $text( 'new_name', 200 );
		if ( ! $race ) {
			finalap_back( 'error', 'invite' );
		}
		$race_id = finalap_invite_add_race( $race, $text );
		if ( ! $race_id ) {
			finalap_back( 'error', 'invite' );
		}
	} else {
		$race_id = absint( $_POST['race_id'] ?? 0 );
		if ( 'race' !== get_post_type( $race_id ) || 'publish' !== get_post_status( $race_id ) ) {
			finalap_back( 'error', 'invite' );
		}
		$race = get_the_title( $race_id );
	}

	// Athletes: only real, published profiles, and no more than the limit.
	$picked = array();
	foreach ( (array) ( $_POST['athletes'] ?? array() ) as $id ) {
		$id = absint( $id );
		if ( finalap_is_invitable( $id ) && count( $picked ) < FINALAP_INVITE_MAX ) {
			$picked[ $id ] = get_the_title( $id );
		}
	}
	$any   = ! empty( $_POST['any'] );
	$other = $text( 'other_athletes', 500 );
	if ( ! $picked && ! $any && ! $other ) {
		finalap_back( 'error', 'invite' );
	}

	// The package.
	$ticked  = (array) ( $_POST['offer'] ?? array() );
	$details = (array) ( $_POST['offer_detail'] ?? array() );
	$package = array();
	foreach ( finalap_invite_offers() as $key => $o ) {
		if ( empty( $ticked[ $key ] ) ) {
			continue;
		}
		$d         = isset( $details[ $key ] ) ? mb_substr( sanitize_text_field( wp_unslash( $details[ $key ] ) ), 0, 300 ) : '';
		$package[] = '  - ' . $o[0] . ( $d ? ': ' . $d : '' );
	}

	$lines = array(
		'Race invitation request',
		'',
		'Race: ' . finalap_invite_race_label( get_post( $race_id ) ),
		$new_race ? 'NEW RACE, added as pending for you to review: ' . get_edit_post_link( $race_id, 'raw' ) : 'Race page: ' . get_permalink( $race_id ),
		'',
		'Athletes asked for: ' . ( $picked ? implode( ', ', $picked ) : '(none picked)' ),
	);
	if ( $other ) {
		$lines[] = 'Not on finalap: ' . $other;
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
	$lines[] = 'Agreed to the organiser terms: yes, ' . wp_date( 'j M Y H:i' ) . ' (' . finalap_terms_url() . ')';
	$lines[] = '';
	$lines[] = "Next step: pass the invitation on to the athletes and reply to the organiser with who's interested.";
	$lines[] = 'Keep this email: it is the record that the organiser accepted the terms. Nothing from this form is stored on the site.';

	wp_mail( finalap_notify_email(), '[finalap] Invitation request: ' . $race, implode( "\n", $lines ), array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
	finalap_back( $new_race ? 'race_invite' : 'invite', 'invite' );
}

/** Add an organiser's race from the invitation form, as pending, with its rough position from the nearest town. */
function finalap_invite_add_race( $title, $text ) {
	$id = wp_insert_post( array( 'post_type' => 'race', 'post_status' => 'pending', 'post_title' => $title ) );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	$town = $text( 'new_town', 100 );
	$ll   = $town ? finalap_town_position( $town ) : null; // only towns from our own club list get a position
	finalap_save_fields( $id, 'race', array(
		'date'      => $text( 'new_date', 20 ),
		'place'     => $text( 'new_place', 200 ) ?: $town,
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
