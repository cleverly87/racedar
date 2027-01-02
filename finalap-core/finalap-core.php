<?php
/**
 * Plugin Name: finalap core
 * Description: Races, clubs, athletes and fixture sources for finalap, with the nightly source checker, data API, forms and importers.
 * Version: 0.6.0
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: finalap
 * Text Domain: finalap
 */

defined( 'ABSPATH' ) || exit;

define( 'FINALAP_VERSION', '0.6.0' );
define( 'FINALAP_DIR', plugin_dir_path( __FILE__ ) );
define( 'FINALAP_URL', plugin_dir_url( __FILE__ ) );

require_once FINALAP_DIR . 'includes/helpers.php';
require_once FINALAP_DIR . 'includes/launch.php';
require_once FINALAP_DIR . 'includes/db.php';
require_once FINALAP_DIR . 'includes/search.php';
require_once FINALAP_DIR . 'includes/assets.php';
require_once FINALAP_DIR . 'includes/security.php';
require_once FINALAP_DIR . 'includes/post-types.php';
require_once FINALAP_DIR . 'includes/fields.php';
require_once FINALAP_DIR . 'includes/roles.php';
require_once FINALAP_DIR . 'includes/settings.php';
require_once FINALAP_DIR . 'includes/checker.php';
require_once FINALAP_DIR . 'includes/admin-sources.php';
require_once FINALAP_DIR . 'includes/rest.php';
require_once FINALAP_DIR . 'includes/forms.php';
require_once FINALAP_DIR . 'includes/invites.php';
require_once FINALAP_DIR . 'includes/elite-enquiry.php';
require_once FINALAP_DIR . 'includes/tracking.php';
require_once FINALAP_DIR . 'includes/importer.php';
require_once FINALAP_DIR . 'includes/admin-import.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once FINALAP_DIR . 'includes/cli.php';
}

register_activation_hook( __FILE__, function () {
	finalap_register_post_types();
	finalap_register_taxonomies();
	finalap_seed_terms();
	finalap_add_roles();
	finalap_create_pages();
	finalap_go_rewrite();
	finalap_maybe_upgrade( true ); // create finalap's tables and fill the race index
	if ( ! wp_next_scheduled( 'finalap_check_sources' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 02:15' ), 'daily', 'finalap_check_sources' );
	}
	flush_rewrite_rules();
} );

/** Pages the theme links to. Created once; edit their wording freely afterwards. */
function finalap_create_pages() {
	$pages = array(
		'corrections'    => array( 'Corrections and removals', "Spot something wrong on an athlete profile? Ask us to correct or remove it.\n\n[finalap_correction_form]" ),
		'pro-races'      => array( 'Pro races', 'Elite professional races around the world: how elite athletes get in, and who to contact. Listed separately from the main calendar.' ),
		'race-organisers' => array( 'Race organisers', "<p>List your race on finalap for free, see how many runners we send you, and invite athletes to your race.</p>

<h2 id=\"add-race\">Add your race</h2>
<p>Send us the details and we'll add it to the calendar once checked.</p>

[finalap_submit_race]

<h2 id=\"invite\">Invite athletes</h2>
<p>Choose your race, pick the athletes you'd like and set out what you're offering. We'll pass the invitation on and come back to you with who's interested.</p>

[finalap_invite_form]" ),
		'organiser-terms' => array( 'Organiser terms', finalap_terms_draft() ),
		'injury-science' => array( 'Injury & science', 'Coming soon: how injuries happen, sensible training to prevent fatigue, and the science behind it.' ),
		'privacy'        => array( 'Privacy', "finalap lists races and senior athletes using public race data only. We don't hold dates of birth, addresses or contact details, and there are no user accounts.\n\nCorrection and removal requests are emailed to us and not stored on the site. Your area for \"races near you\" is kept in a cookie in your own browser.\n\n[Add your contact details and full privacy notice here before launch.]" ),
	);
	foreach ( $pages as $slug => $page ) {
		if ( ! get_page_by_path( $slug ) ) {
			wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $page[0], 'post_content' => $page[1] ) );
		}
	}
}

/** First draft of the organiser terms. Edit the page in WordPress; get it checked before charging anyone. */
function finalap_terms_draft() {
	return <<<'TERMS'
<p><strong>DRAFT: these terms are not in force yet. The fee and the details below are still to be decided.</strong></p>

<h2>1. What finalap does</h2>
<p>When you send an invitation request, finalap passes your invitation to the athletes you named (and, if you asked, to other suitable athletes) and tells you who is interested. finalap puts you in touch. Arrangements are then made directly between you and the athlete.</p>

<h2>2. What you agree to</h2>
<ul>
<li>The package you describe (entry, travel, accommodation, appearance fee, prize money, bonuses) is a genuine offer, and you will honour it for any athlete who accepts it.</li>
<li>You pay the athlete directly, as you agree with them.</li>
<li>You will tell finalap which introduced athletes started your race, and let finalap check this against the official results.</li>
</ul>

<h2>3. finalap's fee</h2>
<p>finalap's fee is a finder's fee, and it is only due if an athlete introduced by finalap <strong>turns up and runs</strong> in your race (starts the race). For each such athlete you pay finalap <strong>[amount to be confirmed]</strong>. finalap will invoice you after the race, payable within <strong>[30]</strong> days.</p>
<p>An athlete counts as introduced by finalap if finalap passed on your invitation, or put you in touch, in the <strong>[12]</strong> months before the race. The fee applies to that race and to any of your races in that period.</p>
<p>No fee is due if the athlete doesn't start, for any reason, including withdrawing beforehand. finalap is not the athlete's agent and does not represent the athlete.</p>

<h2>4. No guarantees</h2>
<p>finalap can't guarantee that any athlete will accept, take part or achieve a particular result. Athletes make their own decisions.</p>

<h2>5. Contact details</h2>
<p>finalap doesn't hold or share athletes' contact details. Athletes choose whether to get in touch with you.</p>

<h2>6. Changes</h2>
<p>finalap may update these terms. The version in force when you send a request applies to that request.</p>
TERMS;
}

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'finalap_check_sources' );
	flush_rewrite_rules();
} );
