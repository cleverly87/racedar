<?php
/**
 * Settings → finalap: email for forms and alerts, checker contact address.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_options_page( 'finalap', 'finalap', 'manage_options', 'finalap', 'finalap_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'finalap', 'finalap_notify_email', array( 'sanitize_callback' => 'sanitize_email' ) );
	register_setting( 'finalap', 'finalap_removal_days', array( 'sanitize_callback' => 'absint', 'default' => 7 ) );
	register_setting( 'finalap', 'finalap_utm', array( 'sanitize_callback' => fn( $v ) => $v ? 1 : 0, 'default' => 1 ) );
	register_setting( 'finalap', 'finalap_security_email', array( 'sanitize_callback' => 'sanitize_email' ) );
	register_setting( 'finalap', 'finalap_csp_mode', array( 'sanitize_callback' => fn( $v ) => in_array( $v, array( 'off', 'report', 'enforce' ), true ) ? $v : 'report', 'default' => 'report' ) );
	register_setting( 'finalap', 'finalap_site_live', array( 'sanitize_callback' => fn( $v ) => $v ? 1 : 0, 'default' => 0 ) );
	register_setting( 'finalap', 'finalap_pro_enabled', array( 'sanitize_callback' => fn( $v ) => $v ? 1 : 0, 'default' => 0 ) );
	register_setting( 'finalap', 'finalap_hsts', array( 'sanitize_callback' => fn( $v ) => $v ? 1 : 0, 'default' => 0 ) );
} );

function finalap_settings_page() {
	?>
	<div class="wrap">
		<h1>finalap settings</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'finalap' ); ?>
			<h2>Launch</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Site is live</th>
					<td><label><input type="checkbox" name="finalap_site_live" value="1" <?php checked( get_option( 'finalap_site_live', 0 ) ); ?> onchange="if(this.checked && !confirm('Open the site to everyone? Visitors and search engines will see it straight away.')){this.checked=false;}"> Open the site to the public</label>
					<p class="description">While this is off, visitors only see the coming-soon page and search engines are told to stay away. You, editors and race editors see the real site when signed in. The bot can still add races.</p></td>
				</tr>
				<tr>
					<th scope="row">Pro races</th>
					<td><label><input type="checkbox" name="finalap_pro_enabled" value="1" <?php checked( get_option( 'finalap_pro_enabled', 0 ) ); ?>> Show Pro races to the public</label>
					<p class="description">While this is off, the Pro races menu item, page, pro race pages and elite entry form are hidden from visitors. Team members can still see and edit them.</p></td>
				</tr>
			</table>

			<h2>General</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="finalap_notify_email">Email for requests and alerts</label></th>
					<td><input class="regular-text" type="email" id="finalap_notify_email" name="finalap_notify_email" value="<?php echo esc_attr( get_option( 'finalap_notify_email' ) ); ?>">
					<p class="description">Correction and removal requests, race submissions and broken-source alerts go here. Nothing from those forms is saved on the site.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="finalap_removal_days">Removal promise (days)</label></th>
					<td><input type="number" min="1" max="30" id="finalap_removal_days" name="finalap_removal_days" value="<?php echo esc_attr( get_option( 'finalap_removal_days', 7 ) ); ?>">
					<p class="description">Shown to people who ask for a profile to be removed. The profile is hidden straight away either way.</p></td>
				</tr>
				<tr>
					<th scope="row">Referral tracking</th>
					<td><label><input type="checkbox" name="finalap_utm" value="1" <?php checked( get_option( 'finalap_utm', 1 ) ); ?>> Add <code>utm_source=finalap</code> to links to race sites</label>
					<p class="description">Lets organisers see finalap in their own analytics. Counts are under Races → Referrals.</p></td>
				</tr>
			</table>

			<h2>Security</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="finalap_security_email">Security contact email</label></th>
					<td><input class="regular-text" type="email" id="finalap_security_email" name="finalap_security_email" value="<?php echo esc_attr( get_option( 'finalap_security_email' ) ); ?>">
					<p class="description">Published at <code>/.well-known/security.txt</code> so people can report problems. Uses the alert email if empty.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="finalap_csp_mode">Content Security Policy</label></th>
					<td><select id="finalap_csp_mode" name="finalap_csp_mode">
						<?php foreach ( array( 'report' => 'Report only (testing)', 'enforce' => 'Enforce', 'off' => 'Off' ) as $v => $l ) : ?>
							<option value="<?php echo esc_attr( $v ); ?>" <?php selected( get_option( 'finalap_csp_mode', 'report' ), $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">Blocks scripts and content from sites finalap doesn't use. Test on staging in report-only mode first.</p></td>
				</tr>
				<tr>
					<th scope="row">HSTS</th>
					<td><label><input type="checkbox" name="finalap_hsts" value="1" <?php checked( get_option( 'finalap_hsts', 0 ) ); ?>> Tell browsers to always use HTTPS for a year</label>
					<p class="description">Only tick once HTTPS has worked reliably for a week. Hard to undo quickly.</p></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2>Security checklist</h2>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
			<?php foreach ( finalap_security_checks() as $c ) : ?>
				<tr>
					<td style="width:28px"><?php echo $c[0] ? '<span style="color:#008a20">✔</span>' : '<span style="color:#b32d2e">✘</span>'; ?></td>
					<td><strong><?php echo esc_html( $c[1] ); ?></strong><?php if ( ! $c[0] ) : ?><br><span class="description"><?php echo esc_html( $c[2] ); ?></span><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">Hosting, wp-config.php and GitHub steps are in docs/SECURITY.md.</p>
	</div>
	<?php
}
