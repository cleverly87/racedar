<?php
/**
 * Public forms. Neither form stores the sender's details on the site: requests are emailed to you.
 *
 *   [racedar_correction_form]  Correct or remove an athlete profile. "Remove" hides the profile straight away.
 *   [racedar_submit_race]      Organisers add a race. The race is saved as a draft for review; the sender's
 *                              name and email go only in the notification email.
 *
 * Spam protection: a hidden honeypot field and a per-visitor rate limit (5 per 10 minutes, kept only
 * as a short-lived hashed key). No CAPTCHA, so no third-party tracking.
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'racedar_correction_form', 'racedar_correction_form' );
add_shortcode( 'racedar_submit_race', 'racedar_submit_race_form' );

add_action( 'admin_post_nopriv_racedar_correction', 'racedar_handle_correction' );
add_action( 'admin_post_racedar_correction', 'racedar_handle_correction' );
add_action( 'admin_post_nopriv_racedar_submit_race', 'racedar_handle_submit_race' );
add_action( 'admin_post_racedar_submit_race', 'racedar_handle_submit_race' );

/** Status message for one form. $form: 'correction', 'race' or 'invite' (so two forms on one page don't both show it). */
function racedar_form_notice( $form = '' ) {
	$sent = sanitize_key( $_GET['racedar'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$msgs = array(
		'sent'    => 'Thanks, your request has been sent.',
		'removed' => sprintf( 'Thanks, request sent. The profile is hidden straight away while we check, and removals are completed within %d days.', (int) get_option( 'racedar_removal_days', 7 ) ),
		'race'    => 'Thanks, your race has been sent for review. It will appear once checked.',
		'elite'   => "Thanks, your enquiry has been sent. We'll find out how entry works for that race and reply by email.",
		'race_invite' => "Thanks. Your race has been added for review, and your invitation request has been sent. We'll check who's interested and reply by email.",
		'invite'  => "Thanks, your request has been sent. We'll check who's interested and reply by email.",
		'slow'    => 'Too many requests in a short time. Please try again in a few minutes.',
		'error'   => 'Something was missing. Please check the form and try again.',
	);
	$for = sanitize_key( $_GET['rdform'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $form && $for && $for !== $form ) {
		return '';
	}
	return isset( $msgs[ $sent ] ) ? '<p class="rd-notice" role="status">' . esc_html( $msgs[ $sent ] ) . '</p>' : '';
}

function racedar_form_guard( $action ) {
	if ( ! isset( $_POST['_rdnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_rdnonce'] ), $action ) ) {
		return 'error';
	}
	if ( ! empty( $_POST['website_url'] ) ) { // honeypot: people never see this field
		return 'spam';
	}
	$key = racedar_ip_key( 'racedar_rl_' );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) {
		return 'slow';
	}
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
	return 'ok';
}

function racedar_back( $status, $form = '' ) {
	$back = remove_query_arg( array( 'racedar', 'rdform' ), wp_get_referer() ?: home_url( '/' ) );
	$back = add_query_arg( array( 'racedar' => $status, 'rdform' => $form ), $back );
	wp_safe_redirect( $back . '#' . ( $form ? 'rd-form-' . $form : 'rd-form' ) );
	exit;
}

function racedar_honeypot() {
	return '<div aria-hidden="true" style="position:absolute;left:-9999px"><label>Leave this empty <input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>';
}

function racedar_correction_form() {
	$selected = absint( $_GET['athlete'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- only preselects
	$selected = $selected && 'athlete' === get_post_type( $selected ) && 'publish' === get_post_status( $selected ) ? $selected : 0;
	ob_start();
	?>
	<form id="rd-form-correction" class="rd-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php echo racedar_form_notice( 'correction' ); // phpcs:ignore ?>
		<input type="hidden" name="action" value="racedar_correction">
		<?php wp_nonce_field( 'racedar_correction', '_rdnonce' ); ?>
		<?php echo racedar_honeypot(); // phpcs:ignore ?>
		<p><label for="rd-profile">Which profile?</label>
		<input type="search" id="rd-profile" name="athlete_name" class="rd-search" required maxlength="200" autocomplete="off" placeholder="Start typing the athlete's name" value="<?php echo esc_attr( $selected ? get_the_title( $selected ) : '' ); ?>">
		<input type="hidden" name="athlete_id" id="rd-profile-id" value="<?php echo $selected ? (int) $selected : ''; ?>">
		<small>Choose the profile from the list as you type, or type the name exactly as it appears on the profile.</small></p>
		<fieldset><legend>What would you like us to do?</legend>
			<label><input type="radio" name="request" value="correct" checked> Correct it</label>
			<label><input type="radio" name="request" value="remove"> Remove it</label>
		</fieldset>
		<p><label for="rd-details">Details (optional)</label>
		<textarea id="rd-details" name="details" rows="3" maxlength="2000"></textarea></p>
		<p><label for="rd-email">Your email (optional)</label>
		<input id="rd-email" type="email" name="email" maxlength="200">
		<small>Only if you'd like a reply. Used once to confirm it's done, then deleted.</small></p>
		<p><button type="submit" class="rd-btn rd-btn--primary">Send request</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function racedar_handle_correction() {
	$guard = racedar_form_guard( 'racedar_correction' );
	if ( 'spam' === $guard ) {
		racedar_back( 'sent', 'correction' ); // pretend it worked
	}
	if ( 'ok' !== $guard ) {
		racedar_back( $guard, 'correction' );
	}
	$id = absint( $_POST['athlete_id'] ?? 0 );
	if ( ! $id ) {
		// Sent without choosing from the list (or without JavaScript): match the name exactly.
		$id = racedar_athlete_by_name( mb_substr( sanitize_text_field( wp_unslash( $_POST['athlete_name'] ?? '' ) ), 0, 200 ) );
	}
	$request = 'remove' === ( $_POST['request'] ?? '' ) ? 'remove' : 'correct';
	if ( 'athlete' !== get_post_type( $id ) ) {
		racedar_back( 'error', 'correction' );
	}
	$details = sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );

	if ( 'remove' === $request && 'publish' === get_post_status( $id ) ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) ); // hidden from the public site straight away
	}

	$body  = sprintf( "Request: %s\nProfile: %s\nEdit: %s\n\nDetails:\n%s\n\nReply to: %s\n\n", 'remove' === $request ? 'REMOVE (profile already hidden)' : 'Correct', get_the_title( $id ), get_edit_post_link( $id, 'raw' ), $details ?: '(none)', $email ?: '(no reply wanted)' );
	$body .= "Nothing from this form is stored on the site. Delete this email once the request is dealt with.";
	$headers = $email ? array( 'Reply-To: ' . $email ) : array();
	wp_mail( racedar_notify_email(), '[racedar] ' . ( 'remove' === $request ? 'Removal' : 'Correction' ) . ' request: ' . get_the_title( $id ), $body, $headers );

	racedar_back( 'remove' === $request ? 'removed' : 'sent', 'correction' );
}

function racedar_submit_race_form() {
	$types = get_terms( array( 'taxonomy' => 'race_type', 'hide_empty' => false ) );
	ob_start();
	?>
	<form id="rd-form-race" class="rd-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php echo racedar_form_notice( 'race' ); // phpcs:ignore ?>
		<input type="hidden" name="action" value="racedar_submit_race">
		<?php wp_nonce_field( 'racedar_submit_race', '_rdnonce' ); ?>
		<?php echo racedar_honeypot(); // phpcs:ignore ?>
		<p><label for="rd-name">Race name</label><input id="rd-name" name="race_name" required maxlength="200"></p>
		<p><label for="rd-date">Date</label><input id="rd-date" type="date" name="date"> <small>Leave blank if not confirmed.</small></p>
		<p><label for="rd-place">Venue and town</label><input id="rd-place" name="place" required maxlength="200"></p>
		<p><label for="rd-distance">Distances</label><input id="rd-distance" name="distance" required maxlength="200" placeholder="e.g. 10km and 2km fun run"></p>
		<p><label for="rd-type">Race type</label><select id="rd-type" name="type">
			<?php foreach ( $types as $t ) : ?><option value="<?php echo esc_attr( $t->name ); ?>"><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?>
		</select></p>
		<p><label for="rd-entry">Entry link</label><input id="rd-entry" type="url" name="entry_url" maxlength="500"></p>
		<p><label for="rd-site">Race website</label><input id="rd-site" type="url" name="organiser_url" maxlength="500"></p>
		<p><label><input type="checkbox" name="licensed" value="1"> UKA / Welsh Athletics licensed</label></p>
		<p><label for="rd-notes">Anything else (optional)</label><textarea id="rd-notes" name="notes" rows="3" maxlength="2000"></textarea></p>
		<p><label for="rd-from">Your email (optional)</label><input id="rd-from" type="email" name="email" maxlength="200">
		<small>Only so we can ask a question. It isn't stored on the site.</small></p>
		<p><button type="submit" class="rd-btn rd-btn--primary">Send race</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function racedar_handle_submit_race() {
	$guard = racedar_form_guard( 'racedar_submit_race' );
	if ( 'spam' === $guard ) {
		racedar_back( 'race', 'race' );
	}
	if ( 'ok' !== $guard ) {
		racedar_back( $guard, 'race' );
	}
	$name = sanitize_text_field( wp_unslash( $_POST['race_name'] ?? '' ) );
	if ( ! $name ) {
		racedar_back( 'error', 'race' );
	}
	$id = wp_insert_post( array( 'post_type' => 'race', 'post_status' => 'pending', 'post_title' => $name ) );
	if ( ! $id || is_wp_error( $id ) ) {
		racedar_back( 'error', 'race' );
	}
	racedar_save_fields( $id, 'race', array(
		'date'          => sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ),
		'place'         => wp_unslash( $_POST['place'] ?? '' ),
		'distance'      => wp_unslash( $_POST['distance'] ?? '' ),
		'entry_url'     => wp_unslash( $_POST['entry_url'] ?? '' ),
		'organiser_url' => wp_unslash( $_POST['organiser_url'] ?? '' ),
		'licensed'      => ! empty( $_POST['licensed'] ) ? '1' : '0',
	) );
	$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) );
	if ( $type && term_exists( $type, 'race_type' ) ) {
		wp_set_object_terms( $id, $type, 'race_type' );
	}
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$notes = sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) );
	$body  = sprintf( "New race submitted: %s\nReview it: %s\n\nNotes:\n%s\n\nSubmitted by: %s\n\nThe submitter's email is not stored on the site.", $name, get_edit_post_link( $id, 'raw' ), $notes ?: '(none)', $email ?: '(not given)' );
	wp_mail( racedar_notify_email(), '[racedar] New race: ' . $name, $body, $email ? array( 'Reply-To: ' . $email ) : array() );
	racedar_back( 'race', 'race' );
}
