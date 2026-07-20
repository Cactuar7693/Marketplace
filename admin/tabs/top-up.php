<?php 
function rm_render_top_up_tab() {

	$min        = get_option( 'rm_min_amount', 1 );
	$max        = get_option( 'rm_max_amount', 1000 );

	?>

	<table class="form-table">


		<!-- Minimum amount -->
		<tr>
			<th>
				<label for="rm_min_amount">
					<?php esc_html_e( 'Minimum amount', 'my-plugin' ); ?>
				</label>
			</th>
			<td>
				<input
					type="number"
					id="rm_min_amount"
					name="rm_min_amount"
					value="<?php echo esc_attr( $min ); ?>"
				/>
			</td>
		</tr>

		<!-- Maximum amount -->
		<tr>
			<th>
				<label for="rm_max_amount">
					<?php esc_html_e( 'Maximum amount', 'my-plugin' ); ?>
				</label>
			</th>
			<td>
				<input
					type="number"
					id="rm_max_amount"
					name="rm_max_amount"
					value="<?php echo esc_attr( $max ); ?>"
				/>
			</td>
		</tr>

		<!-- Withdraw toggle -->
		<tr>
			<th>
				<label for="rm_withdraw_enabled">
					<?php esc_html_e( 'Enable Withdrawals', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<label>
					<input type="checkbox" name="rm_withdraw_enabled" id="rm_withdraw_enabled"
						value="1" <?php checked( get_option( 'rm_withdraw_enabled', false ) ); ?>>
					<?php esc_html_e( 'Show withdrawal block on the balance page', 'rm-plugin' ); ?>
				</label>
			</td>
		</tr>

		<!-- Minimum withdrawal -->
		<tr>
			<th>
				<label for="rm_withdraw_min">
					<?php esc_html_e( 'Minimum Withdrawal', 'rm-plugin' ); ?>
				</label>
			</th>
			<td>
				<input type="number" id="rm_withdraw_min" name="rm_withdraw_min" min="0" step="0.01"
					value="<?php echo esc_attr( get_option( 'rm_withdraw_min', 10 ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Minimum points a user can withdraw.', 'rm-plugin' ); ?></p>
			</td>
		</tr>

		<!-- ── KYC Requirement ─────────────────────────────────────────────── -->
		<tr>
			<th><label for="rm_kyc_enabled"><?php esc_html_e( 'Require KYC for Withdrawal', 'rm-plugin' ); ?></label></th>
			<td>
				<input type="checkbox" id="rm_kyc_enabled" name="rm_kyc_enabled" value="1"
					<?php checked( get_option( 'rm_kyc_enabled', false ) ); ?> />
				<p class="description"><?php esc_html_e( 'When enabled, users must have an approved KYC document before they can submit a withdrawal request.', 'rm-plugin' ); ?></p>
			</td>
		</tr>

		<!-- ── Currency Switcher ─────────────────────────────────────────── -->
		<tr>
			<th colspan="2">
				<h3 style="margin:0;"><?php esc_html_e( 'Currency Switcher', 'rm-plugin' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Rates from European Central Bank via Frankfurter, refreshed every 6 hours.', 'rm-plugin' ); ?></p>
			</th>
		</tr>
		<tr>
			<th><label for="rmc_topup_currencies"><?php esc_html_e( 'Offered currencies', 'rm-plugin' ); ?></label></th>
			<td>
				<input type="text" id="rmc_topup_currencies" name="rmc_topup_currencies"
					value="<?php echo esc_attr( get_option( 'rmc_topup_currencies', rmc_get_base_currency() ) ); ?>"
					class="regular-text" />
				<p class="description"><?php esc_html_e( 'Comma-separated ISO codes, e.g. EUR,USD,UAH,PLN. Base currency always included.', 'rm-plugin' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Exchange rates', 'rm-plugin' ); ?></th>
			<td>
				<?php
				$updated = get_option( 'rmc_exchange_rates_updated' );
				if ( $updated ) :
					echo '<p>' . sprintf( esc_html__( 'Last fetched: %s', 'rm-plugin' ), esc_html( date_i18n( get_option('date_format').' '.get_option('time_format'), $updated ) ) ) . '</p>';
					$currencies = rmc_get_available_currencies();
					if ( count( $currencies ) > 1 ) :
						echo '<ul style="margin:.5em 0;">';
						foreach ( $currencies as $code => $name ) :
							$rate = rmc_get_exchange_rate( $code );
							echo '<li>' . esc_html( '1 ' . rmc_get_base_currency() . ' = ' . number_format( $rate, 4 ) . ' ' . $code ) . '</li>';
						endforeach;
						echo '</ul>';
					endif;
				endif;
				?>
				<?php
				// Standalone refresh link — NOT a nested form (nested forms break the parent save)
				$refresh_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=rmc_refresh_rates' ),
					'rmc_refresh_rates'
				);
				?>
				<p style="margin-top:8px;">
					<a href="<?php echo esc_url( $refresh_url ); ?>" class="button">
						<?php esc_html_e( 'Refresh rates now', 'rm-plugin' ); ?>
					</a>
				</p>
			</td>
		</tr>

	</table>

	<?php
}
