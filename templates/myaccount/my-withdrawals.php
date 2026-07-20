<?php
/**
 * Template: My Withdrawals & Point History
 * Override in theme: woocommerce/myaccount/rmp-my-withdrawals.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="rmp-wrap">
	<h3><?php esc_html_e( 'My Withdrawals', 'rm-plugin' ); ?></h3>

	<div class="rmp-tabs">
		<button class="rmp-tab-btn active" data-tab="withdrawals">
			<?php esc_html_e( 'Withdrawals', 'rm-plugin' ); ?>
		</button>
		<button class="rmp-tab-btn" data-tab="history">
			<?php esc_html_e( 'Points History', 'rm-plugin' ); ?>
		</button>
	</div>

	<div id="rmp-tab-withdrawals" class="rmp-tab-panel">
		<p class="rmp-desc"><?php esc_html_e( 'History of your withdrawal requests.', 'rm-plugin' ); ?></p>
		<div id="rmp-withdrawals-list">
			<p class="rmp-loading"><?php esc_html_e( 'Loading…', 'rm-plugin' ); ?></p>
		</div>
	</div>

	<div id="rmp-tab-history" class="rmp-tab-panel" style="display:none;">
		<p class="rmp-desc"><?php esc_html_e( 'All point credits and deductions on your account.', 'rm-plugin' ); ?></p>
		<div id="rmp-history-list">
			<p class="rmp-loading"><?php esc_html_e( 'Loading…', 'rm-plugin' ); ?></p>
		</div>
	</div>
</div>