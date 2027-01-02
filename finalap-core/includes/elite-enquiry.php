<?php
/**
 * Elite entry enquiries: an athlete asks finalap to find out how to get into a pro race.
 *
 *   [finalap_elite_enquiry]  On the Pro races page. ?race=ID preselects the race.
 *
 * Emailed to you, nothing stored on the site. The athlete's email is needed so you can reply.
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'finalap_elite_enquiry', 'finalap_elite_enquiry_form' );
add_action( 'admin_post_nopriv_finalap_elite', 'finalap_handle_elite_enquiry' );
add_action( 'admin_post_finalap_elite', 'finalap_handle_elite_enquiry' );

function finalap_pro_races_upcoming() {
	return get_posts( array(
		'post_type'   => 'race',
		'post_status' => 'publish',
		'numberposts' => 500,
		'meta_query'  => array(
			array( 'key' => 'rd_sort_date', 'value' => wp_date( 'Y-m-d' ), 'compare' => '>=' ),
			finalap_pro_meta_query( true ),
		),
		'meta_key'    => 'rd_sort_date',
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
	) );
}

function finalap_elite_enquiry_form() {
	if ( ! finalap_pro_visible() ) {
		return '';
	}
	$selected = absint( $_GET['race'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- only preselects
	ob_start();
	?>
	<form id="rd-form-elite" class="rd-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php echo finalap_form_notice( 'elite' ); // phpcs:ignore ?>
		<input type="hidden" name="action" value="finalap_elite">
		<?php wp_nonce_field( 'finalap_elite', '_rdnonce' ); ?>
		<?php echo finalap_honeypot(); // phpcs:ignore ?>
		<p><label for="rd-el-race">Which race?</label>
		<select id="rd-el-race" name="race_id" required>
			<option value="">Choose a race</option>
			<?php foreach ( finalap_pro_races_upcoming() as $r ) : ?>
				<option value="<?php echo (int) $r->ID; ?>"<?php selected( $selected, $r->ID ); ?>><?php echo esc_html( finalap_invite_race_label( $r ) ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<p><label for="rd-el-name">Your name</label><input id="rd-el-name" name="name" required maxlength="200"></p>
		<p><label for="rd-el-club">Club</label><input id="rd-el-club" name="club" maxlength="200"></p>
		<p><label for="rd-el-event">Event you'd race</label><input id="rd-el-event" name="event" maxlength="200" placeholder="e.g. Marathon, elite men"></p>
		<p><label for="rd-el-pbs">Recent bests</label><input id="rd-el-pbs" name="pbs" maxlength="300" placeholder="e.g. 10km 29:40, half 65:10 (2026)"></p>
		<p><label for="rd-el-po10">Power of 10 or World Athletics profile (optional)</label><input id="rd-el-po10" type="url" name="profile_url" maxlength="500"></p>
		<p><label for="rd-el-notes">Anything else (optional)</label><textarea id="rd-el-notes" name="notes" rows="3" maxlength="2000" placeholder="e.g. need travel help, aiming for a qualifying time"></textarea></p>
		<p><label for="rd-el-email">Your email</label><input id="rd-el-email" type="email" name="email" required maxlength="200">
		<small>So we can reply with what we find. It's emailed to us and not stored on the site.</small></p>
		<p><button type="submit" class="rd-btn rd-btn--primary">Ask about elite entry</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function finalap_handle_elite_enquiry() {
	if ( ! finalap_pro_visible() ) {
		finalap_back( 'error', 'elite' );
	}
	$guard = finalap_form_guard( 'finalap_elite' );
	if ( 'spam' === $guard ) {
		finalap_back( 'elite', 'elite' );
	}
	if ( 'ok' !== $guard ) {
		finalap_back( $guard, 'elite' );
	}
	$t     = fn( $k, $max = 300 ) => mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) ), 0, $max );
	$race  = absint( $_POST['race_id'] ?? 0 );
	$name  = $t( 'name', 200 );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	if ( ! $name || ! is_email( $email ) || 'race' !== get_post_type( $race ) || 'publish' !== get_post_status( $race ) || ! get_post_meta( $race, 'rd_pro', true ) ) {
		finalap_back( 'error', 'elite' );
	}
	$routes = array( 'entry' => 'Through the race entry site', 'organiser' => 'Contact the organiser / elite coordinator', 'agent' => 'Only through an athlete representative' );
	$route  = $routes[ get_post_meta( $race, 'rd_elite_route', true ) ] ?? 'Not known yet';
	$body   = implode( "\n", array(
		'Elite entry enquiry',
		'',
		'Race: ' . finalap_invite_race_label( get_post( $race ) ),
		'What finalap has on file: ' . $route . ( get_post_meta( $race, 'rd_elite_url', true ) ? ' (' . get_post_meta( $race, 'rd_elite_url', true ) . ')' : '' ),
		'Edit race: ' . get_edit_post_link( $race, 'raw' ),
		'',
		'Athlete: ' . $name,
		'Club: ' . ( $t( 'club', 200 ) ?: '(not given)' ),
		'Event: ' . ( $t( 'event', 200 ) ?: '(not given)' ),
		'Recent bests: ' . ( $t( 'pbs' ) ?: '(not given)' ),
		'Profile: ' . ( esc_url_raw( wp_unslash( $_POST['profile_url'] ?? '' ) ) ?: '(not given)' ),
		'',
		'Notes:',
		sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ) ?: '(none)',
		'',
		'Reply to: ' . $email,
		'Nothing from this form is stored on the site.',
	) );
	wp_mail( finalap_notify_email(), '[finalap] Elite entry enquiry: ' . get_the_title( $race ), $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
	finalap_back( 'elite', 'elite' );
}
