<?php

function rm_render_general_tab() {

	$enabled             = get_option( 'rm_enabled', true );
	$topup_enabled       = get_option( 'rm_topup_enabled', true );
	$marketplace_enabled = get_option( 'rm_marketplace_enabled', true );
	$currency_symbol     = get_option( 'rm_currency_symbol', '' );
	?>

	<table class="form-table">

		<!-- Enable plugin -->
		<tr>
			<th><?php esc_html_e( 'Enable plugin', 'rm-plugin' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="rm_enabled" value="1" <?php checked( $enabled ); ?>>
					<?php esc_html_e( 'Enabled', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

		<!-- Enable Top-Up -->
		<tr>
			<th>
				<label for="rm_topup_enabled">
					<?php esc_html_e( 'Enable Top-Up', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<label>
					<input type="checkbox" name="rm_topup_enabled" id="rm_topup_enabled"
						value="1" <?php checked( $topup_enabled ); ?>>
					<?php esc_html_e( 'Show the "Add Balance" page and menu item for users', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

		<!-- Enable Marketplace -->
		<tr>
			<th>
				<label for="rm_marketplace_enabled">
					<?php esc_html_e( 'Enable Marketplace', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<label>
					<input type="checkbox" name="rm_marketplace_enabled" id="rm_marketplace_enabled"
						value="1" <?php checked( $marketplace_enabled ); ?>>
					<?php esc_html_e( 'Enable product submission, my-products, my-submissions, and vendor endpoints', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

		<!-- Frontend Currency Symbol -->
		<tr>
			<th>
				<label for="rm_currency_symbol">
					<?php esc_html_e( 'Frontend Currency Symbol', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<input
					type="text"
					id="rm_currency_symbol"
					name="rm_currency_symbol"
					value="<?php echo esc_attr( $currency_symbol ); ?>"
					placeholder="<?php esc_attr_e( 'e.g. pts or Credits', 'rm-plugin' ); ?>"
					style="width:160px;"
				/>
				<p class="description">
					<?php esc_html_e( 'Leave empty to use the default WooCommerce currency symbol. When set, all prices on the frontend (except the checkout popup and payment areas) will display this label instead of the currency symbol. This never affects payment processing.', 'rm-plugin' ); ?>
				</p>
			</td>
		</tr>


		<!-- Virtual Balance: order status after payment -->
		<tr>
			<th>
				<label for="rmc_vb_order_status">
					<?php esc_html_e( 'Order status after payment', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<select id="rmc_vb_order_status" name="rmc_vb_order_status">
					<option value="processing" <?php selected( get_option( 'rmc_vb_order_status', 'processing' ), 'processing' ); ?>>
						<?php esc_html_e( 'Processing', 'rm-plugin' ); ?>
					</option>
					<option value="completed" <?php selected( get_option( 'rmc_vb_order_status', 'processing' ), 'completed' ); ?>>
						<?php esc_html_e( 'Completed', 'rm-plugin' ); ?>
					</option>
				</select>
				<p class="description">
					<?php esc_html_e( 'Status the order is set to immediately after Virtual Balance payment. Balance is deducted when this status is reached. Processing = requires fulfilment; Completed = instant.', 'rm-plugin' ); ?>
				</p>
			</td>
		</tr>

	</table>

	<?php
}
