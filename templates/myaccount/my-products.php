<?php
/**
 * Template: My Products (approved & rejected history)
 * Override in theme: woocommerce/myaccount/rmp-my-products.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="rmp-wrap">
	<h3><?php esc_html_e( 'My Products', 'rm-plugin' ); ?></h3>
	<p class="rmp-desc"><?php esc_html_e( 'Submissions that have been approved or declined by our team.', 'rm-plugin' ); ?></p>

	<div class="rmp-tabs">
		<button class="rmp-tab-btn active" data-tab="approved"><?php esc_html_e( 'Approved', 'rm-plugin' ); ?></button>
		<button class="rmp-tab-btn" data-tab="rejected"><?php esc_html_e( 'Rejected',  'rm-plugin' ); ?></button>
	</div>

	<div id="rmp-products-list-approved" class="rmp-tab-panel" data-filter="rmp_approved">
		<p class="rmp-loading"><?php esc_html_e( 'Loading…', 'rm-plugin' ); ?></p>
	</div>

	<div id="rmp-products-list-rejected" class="rmp-tab-panel" data-filter="rmp_rejected" style="display:none;">
		<p class="rmp-loading"><?php esc_html_e( 'Loading…', 'rm-plugin' ); ?></p>
	</div>
</div>
