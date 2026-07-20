<?php
/**
 * Balance History — My Account endpoint.
 *
 * Shows the rmc_balance_log stored in user meta by balance.php.
 * Each entry: { time, delta, before, after, note }
 */

defined( 'ABSPATH' ) || exit;

// ── Register endpoint ─────────────────────────────────────────────────────────

add_action( 'init', 'rmc_register_balance_history_endpoint' );
function rmc_register_balance_history_endpoint() : void {
	add_rewrite_endpoint( 'balance-history', EP_PAGES );
}

// ── Menu item ─────────────────────────────────────────────────────────────────

add_filter( 'woocommerce_account_menu_items', 'rmc_add_balance_history_menu_item' );
function rmc_add_balance_history_menu_item( array $items ) : array {
	// Insert after 'add_balance' if it exists, otherwise before 'orders'
	$new = [];
	$inserted = false;
	foreach ( $items as $key => $label ) {
		$new[ $key ] = $label;
		if ( $key === 'add_balance' && ! $inserted ) {
			$new['balance-history'] = __( 'Balance History', 'rm-plugin' );
			$inserted = true;
		}
	}
	if ( ! $inserted ) {
		// Fallback: insert before 'orders'
		$result = [];
		foreach ( $new as $key => $label ) {
			if ( $key === 'orders' && ! $inserted ) {
				$result['balance-history'] = __( 'Balance History', 'rm-plugin' );
				$inserted = true;
			}
			$result[ $key ] = $label;
		}
		$new = $result;
	}
	return $new;
}

// ── Render ────────────────────────────────────────────────────────────────────

add_action( 'woocommerce_account_balance-history_endpoint', 'rmc_render_balance_history' );
function rmc_render_balance_history() : void {
	$user_id = get_current_user_id();
	$label   = rmc_get_pts_label();
	$balance = rmc_get_balance( $user_id );

	// Get log — stored newest-last, we display newest-first
	$log = get_user_meta( $user_id, 'rmc_balance_log', true );
	$log = is_array( $log ) ? array_reverse( $log ) : [];
	?>

	<div class="rmc-balance-history">

		<h2><?php esc_html_e( 'Balance History', 'rm-plugin' ); ?></h2>

		<p class="rmc-current-balance">
			<?php esc_html_e( 'Current balance:', 'rm-plugin' ); ?>
			<strong><?php echo esc_html( number_format( $balance, 2 ) . ' ' . $label ); ?></strong>
		</p>

		<?php if ( empty( $log ) ) : ?>
			<p><?php esc_html_e( 'No balance history yet.', 'rm-plugin' ); ?></p>
		<?php else : ?>

		<table class="woocommerce-table woocommerce-table--balance-history shop_table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'rm-plugin' ); ?></th>
					<th><?php esc_html_e( 'Description', 'rm-plugin' ); ?></th>
					<th style="text-align:right;"><?php esc_html_e( 'Change', 'rm-plugin' ); ?></th>
					<th style="text-align:right;"><?php esc_html_e( 'Balance', 'rm-plugin' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $log as $entry ) :
				$delta    = (float) ( $entry['delta'] ?? 0 );
				$after    = (float) ( $entry['after'] ?? 0 );
				$note     = (string) ( $entry['note']  ?? '' );
				$time     = (int)   ( $entry['time']   ?? 0 );
				$positive = $delta >= 0;
				$color    = $positive ? '#5cb85c' : '#d9534f';
				$sign     = $positive ? '+' : '';
			?>
				<tr>
					<td style="white-space:nowrap;color:#888;font-size:.9em;">
						<?php echo esc_html( $time ? date_i18n( get_option( 'date_format' ) . ' H:i', $time ) : '—' ); ?>
					</td>
					<td><?php echo esc_html( $note ?: '—' ); ?></td>
					<td style="text-align:right;color:<?php echo esc_attr( $color ); ?>;font-weight:600;">
						<?php echo esc_html( $sign . number_format( $delta, 2 ) . ' ' . $label ); ?>
					</td>
					<td style="text-align:right;">
						<?php echo esc_html( number_format( $after, 2 ) . ' ' . $label ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php endif; ?>
	</div>

	<?php
}
