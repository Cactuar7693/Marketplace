<?php
defined( 'ABSPATH' ) || exit;

function rm_render_marketplace_tab() {

	$debug    = get_option( 'rm_debug', false );
	$owner_id = (int) get_option( 'rm_marketplace_owner_user_id', get_current_user_id() );

	$admins = get_users( [
		'role__in' => [ 'administrator' ],
	] );

	// Submission stats
	$pending_count  = wp_count_posts( 'rmp_submission' )->rmp_pending  ?? 0;
	$approved_count = wp_count_posts( 'rmp_submission' )->rmp_approved ?? 0;
	$rejected_count = wp_count_posts( 'rmp_submission' )->rmp_rejected ?? 0;
	?>

	<table class="form-table">

		<!-- Owner user -->
		<tr>
			<th>
				<label for="rm_marketplace_owner_user_id">
					<?php esc_html_e( 'Marketplace owner (Admin)', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<select name="rm_marketplace_owner_user_id" id="rm_marketplace_owner_user_id">
					<?php foreach ( $admins as $admin ) : ?>
						<option
							value="<?php echo esc_attr( $admin->ID ); ?>"
							<?php selected( $owner_id, $admin->ID ); ?>
						>
							<?php echo esc_html( $admin->display_name . ' (ID: ' . $admin->ID . ')' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description">
					<?php esc_html_e( 'This user will be set as product owner when submissions are approved.', 'rm-plugin' ); ?>
				</p>
			</td>
		</tr>

		<!-- Debug mode -->
		<tr>
			<th><?php esc_html_e( 'Debug mode', 'rm-plugin' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="rm_debug" value="1" <?php checked( $debug ); ?>>
					<?php esc_html_e( 'Enable debug', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

		<!-- Product files toggle -->
		<tr>
			<th>
				<label for="rm_product_files_enabled">
					<?php esc_html_e( 'Product Files Upload', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<label>
					<input type="checkbox" name="rm_product_files_enabled" id="rm_product_files_enabled"
						value="1" <?php checked( get_option( 'rm_product_files_enabled', false ) ); ?>>
					<?php esc_html_e( 'Allow users to attach files to their product submissions', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

	</table>

	<hr>

	<h3><?php esc_html_e( 'Product Submissions Overview', 'rm-plugin' ); ?></h3>
	<p>
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=rmp_submission&rmp_status=rmp_pending' ) ); ?>"
		   style="margin-right:12px;">
			⏳ <?php printf( esc_html__( 'Pending: %d', 'rm-plugin' ), (int) $pending_count ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=rmp_submission&rmp_status=rmp_approved' ) ); ?>"
		   style="margin-right:12px;color:green;">
			✅ <?php printf( esc_html__( 'Approved: %d', 'rm-plugin' ), (int) $approved_count ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=rmp_submission&rmp_status=rmp_rejected' ) ); ?>"
		   style="color:red;">
			❌ <?php printf( esc_html__( 'Rejected: %d', 'rm-plugin' ), (int) $rejected_count ); ?>
		</a>
	</p>

	<?php
}
