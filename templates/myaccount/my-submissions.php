<?php
/**
 * Template: My Submissions (pending/awaiting review)
 * Override in theme: woocommerce/myaccount/rmp-my-submissions.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="rmp-wrap">
	<h3><?php esc_html_e( 'My Submissions', 'rm-plugin' ); ?></h3>
	<p class="rmp-desc"><?php esc_html_e( 'Products you have submitted that are currently awaiting admin review.', 'rm-plugin' ); ?></p>
	<p>
		<a href="<?php echo esc_url( wc_get_account_endpoint_url( RMP_Endpoints::EP_SUBMIT ) ); ?>" class="button alt">
			+ <?php esc_html_e( 'Submit New Product', 'rm-plugin' ); ?>
		</a>
	</p>
	<div id="rmp-submissions-list" data-filter="rmp_pending">
		<p class="rmp-loading"><?php esc_html_e( 'Loading…', 'rm-plugin' ); ?></p>
	</div>
</div>
