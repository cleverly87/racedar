<?php
/**
 * Tools → racedar import: the same importers as WP-CLI, for hosts without command-line access.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_management_page( 'racedar import', 'racedar import', 'racedar_manage', 'racedar-import', 'racedar_import_page' );
} );

function racedar_import_page() {
	$report = null;
	if ( isset( $_POST['racedar_import_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['racedar_import_nonce'] ), 'racedar_import' ) && current_user_can( 'racedar_manage' ) ) {
		$type = sanitize_key( $_POST['type'] ?? '' );
		$dry  = ! empty( $_POST['dry_run'] );
		if ( ! empty( $_FILES['csv']['tmp_name'] ) && is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) {
			$ext = strtolower( pathinfo( sanitize_file_name( $_FILES['csv']['name'] ), PATHINFO_EXTENSION ) );
			$report = 'csv' === $ext ? racedar_import( $type, $_FILES['csv']['tmp_name'], $dry ) : new WP_Error( 'csv', 'Please upload a .csv file.' );
		} else {
			$report = new WP_Error( 'csv', 'Choose a CSV file first.' );
		}
	}
	?>
	<div class="wrap">
		<h1>racedar import</h1>
		<p>Import in this order: <strong>clubs → sources → races → athletes</strong>. Run a dry run first. Importing the same file again updates records rather than duplicating them. Take a backup before a big import.</p>
		<?php if ( is_wp_error( $report ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $report->get_error_message() ); ?></p></div>
		<?php elseif ( $report ) : ?>
			<div class="notice notice-success"><p>
				<?php echo esc_html( sprintf( '%s: %d created, %d updated, %d skipped.', ! empty( $_POST['dry_run'] ) ? 'Dry run (nothing changed)' : 'Done', $report['created'], $report['updated'], $report['skipped'] ) ); ?>
			</p>
			<?php if ( $report['problems'] ) : ?>
				<ul style="list-style:disc;margin-left:20px"><?php foreach ( $report['problems'] as $p ) : ?><li><?php echo esc_html( $p ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?></div>
		<?php endif; ?>
		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'racedar_import', 'racedar_import_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="rd-type">What are you importing?</label></th>
				<td><select id="rd-type" name="type">
					<option value="clubs">Clubs</option><option value="sources">Sources</option><option value="races">Races</option><option value="athletes">Athletes</option>
				</select></td></tr>
				<tr><th scope="row"><label for="rd-csv">CSV file</label></th><td><input id="rd-csv" type="file" name="csv" accept=".csv"></td></tr>
				<tr><th scope="row">Dry run</th><td><label><input type="checkbox" name="dry_run" value="1" checked> Only report what would happen</label></td></tr>
			</table>
			<?php submit_button( 'Run import' ); ?>
		</form>
	</div>
	<?php
}
