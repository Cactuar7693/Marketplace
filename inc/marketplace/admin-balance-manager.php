<?php
/**
 * Admin Balance Manager
 *
 * Adds a "Balance Manager" submenu under the Ragnarock Platform menu.
 * Allows admins to search for a user and increase or decrease their
 * rmc_user_balance with an optional note that appears in the balance log.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'rmc_add_balance_manager_menu' );
function rmc_add_balance_manager_menu() : void {
	add_submenu_page(
		'rm-settings',
		__( 'Balance Manager', 'rm-plugin' ),
		__( 'Balance Manager', 'rm-plugin' ),
		'manage_woocommerce',
		'rmc-balance-manager',
		'rmc_render_balance_manager'
	);
}

function rmc_render_balance_manager() : void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( __( 'Insufficient permissions.', 'rm-plugin' ) );
	}

	$label   = rmc_get_pts_label();
	$message = '';
	$type    = '';

	// ── Handle form submission ─────────────────────────────────────────────────
	if ( isset( $_POST['rmc_bm_submit'] ) && check_admin_referer( 'rmc_balance_manager' ) ) {
		$user_id   = absint( $_POST['rmc_bm_user_id'] ?? 0 );
		$action    = sanitize_text_field( $_POST['rmc_bm_action'] ?? '' );
		$amount    = round( (float) ( $_POST['rmc_bm_amount'] ?? 0 ), 2 );
		$note      = sanitize_text_field( $_POST['rmc_bm_note'] ?? '' );

		$user = $user_id ? get_userdata( $user_id ) : false;

		if ( ! $user ) {
			$type = 'error';
			$message = __( 'User not found.', 'rm-plugin' );
		} elseif ( $amount <= 0 ) {
			$type = 'error';
			$message = __( 'Amount must be greater than zero.', 'rm-plugin' );
		} elseif ( ! in_array( $action, [ 'add', 'deduct' ], true ) ) {
			$type = 'error';
			$message = __( 'Invalid action.', 'rm-plugin' );
		} else {
			$log_note = ( $note ?: ( $action === 'add' ? 'Admin credit' : 'Admin deduction' ) )
			            . ' (by ' . wp_get_current_user()->user_login . ')';

			if ( $action === 'add' ) {
				$ok = rmc_add_balance( $user_id, $amount, $log_note );
			} else {
				$ok = rmc_deduct_balance( $user_id, $amount, $log_note );
			}

			if ( $ok ) {
				$new_balance = rmc_get_balance( $user_id );
				$type        = 'success';
				$message     = sprintf(
					$action === 'add'
						? __( 'Added %1$s %2$s to %3$s. New balance: %4$s %2$s.', 'rm-plugin' )
						: __( 'Deducted %1$s %2$s from %3$s. New balance: %4$s %2$s.', 'rm-plugin' ),
					number_format( $amount, 2 ),
					$label,
					esc_html( $user->display_name ),
					number_format( $new_balance, 2 )
				);
			} else {
				$type    = 'error';
				$message = $action === 'add'
					? __( 'Failed to add balance.', 'rm-plugin' )
					: __( 'Failed to deduct balance — user may have insufficient funds.', 'rm-plugin' );
			}
		}
	}

	// ── Pre-selected user (from ?user_id= query param or form) ────────────────
	$selected_user_id = absint( $_GET['user_id'] ?? ( $_POST['rmc_bm_user_id'] ?? 0 ) );
	$selected_user    = $selected_user_id ? get_userdata( $selected_user_id ) : null;
	$selected_balance = $selected_user ? rmc_get_balance( $selected_user_id ) : null;

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Balance Manager', 'rm-plugin' ); ?></h1>

		<?php if ( $message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $type === 'success' ? 'success' : 'error' ); ?> is-dismissible">
				<p><?php echo esc_html( $message ); ?></p>
			</div>
		<?php endif; ?>

		<div style="display:flex;gap:24px;flex-wrap:wrap;margin-top:20px;">

			<!-- ── User search ──────────────────────────────────────────────── -->
			<div style="flex:0 0 340px;">
				<div class="postbox">
					<div class="postbox-header">
						<h2 class="hndle" style="padding:12px 16px;">
							<?php esc_html_e( 'Find User', 'rm-plugin' ); ?>
						</h2>
					</div>
					<div class="inside" style="padding:16px;">
						<input
							type="search"
							id="rmc-user-search"
							placeholder="<?php esc_attr_e( 'Search by name, email or username…', 'rm-plugin' ); ?>"
							style="width:100%;margin-bottom:8px;"
						/>
						<div id="rmc-user-results" style="max-height:260px;overflow-y:auto;border:1px solid #ddd;border-radius:4px;display:none;background:#fff;"></div>
					</div>
				</div>
			</div>

			<!-- ── Adjust balance ───────────────────────────────────────────── -->
			<div style="flex:1;min-width:300px;">
				<div class="postbox">
					<div class="postbox-header">
						<h2 class="hndle" style="padding:12px 16px;">
							<?php esc_html_e( 'Adjust Balance', 'rm-plugin' ); ?>
						</h2>
					</div>
					<div class="inside" style="padding:16px;">

						<?php if ( ! $selected_user ) : ?>
							<p style="color:#888;margin:0;">
								<?php esc_html_e( 'Select a user on the left to adjust their balance.', 'rm-plugin' ); ?>
							</p>
						<?php endif; ?>

						<form method="post" id="rmc-balance-form" <?php if ( ! $selected_user ) echo 'style="display:none;"'; ?>>
							<?php wp_nonce_field( 'rmc_balance_manager' ); ?>
							<input type="hidden" name="rmc_bm_user_id" id="rmc-bm-user-id"
							       value="<?php echo esc_attr( $selected_user_id ); ?>">

							<p id="rmc-selected-user-info" style="margin-bottom:16px;">
								<?php if ( $selected_user ) : ?>
									<strong><?php echo esc_html( $selected_user->display_name ); ?></strong>
									<span style="color:#888;">&lt;<?php echo esc_html( $selected_user->user_email ); ?>&gt;</span>
									<br>
									<?php esc_html_e( 'Current balance:', 'rm-plugin' ); ?>
									<strong id="rmc-current-balance">
										<?php echo esc_html( number_format( $selected_balance, 2 ) . ' ' . $label ); ?>
									</strong>
								<?php endif; ?>
							</p>

							<table class="form-table" style="margin:0;">
								<tr>
									<th style="width:140px;"><?php esc_html_e( 'Action', 'rm-plugin' ); ?></th>
									<td>
										<label style="margin-right:16px;">
											<input type="radio" name="rmc_bm_action" value="add" checked>
											<?php esc_html_e( 'Add', 'rm-plugin' ); ?>
										</label>
										<label>
											<input type="radio" name="rmc_bm_action" value="deduct">
											<?php esc_html_e( 'Deduct', 'rm-plugin' ); ?>
										</label>
									</td>
								</tr>
								<tr>
									<th><?php echo esc_html( sprintf( __( 'Amount (%s)', 'rm-plugin' ), $label ) ); ?></th>
									<td>
										<input type="number" name="rmc_bm_amount" id="rmc-bm-amount"
										       min="0.01" step="0.01" style="width:160px;"
										       placeholder="0.00" required>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Note (optional)', 'rm-plugin' ); ?></th>
									<td>
										<input type="text" name="rmc_bm_note" style="width:100%;max-width:360px;"
										       placeholder="<?php esc_attr_e( 'e.g. Compensation, bonus, correction…', 'rm-plugin' ); ?>">
										<p class="description"><?php esc_html_e( 'Shown in the user\'s balance history.', 'rm-plugin' ); ?></p>
									</td>
								</tr>
							</table>

							<p style="margin-top:16px;">
								<button type="submit" name="rmc_bm_submit" class="button button-primary">
									<?php esc_html_e( 'Apply', 'rm-plugin' ); ?>
								</button>
							</p>
						</form>

					</div>
				</div>
			</div>
		</div>

		<!-- ── Recent adjustments ───────────────────────────────────────────── -->
		<?php if ( $selected_user ) :
			$log = get_user_meta( $selected_user_id, 'rmc_balance_log', true );
			$log = is_array( $log ) ? array_reverse( $log ) : [];
			$log = array_slice( $log, 0, 20 );
		?>
		<div class="postbox" style="margin-top:24px;">
			<div class="postbox-header">
				<h2 class="hndle" style="padding:12px 16px;">
					<?php printf( esc_html__( 'Balance History — %s', 'rm-plugin' ), esc_html( $selected_user->display_name ) ); ?>
				</h2>
			</div>
			<div class="inside" style="padding:0;">
				<?php if ( empty( $log ) ) : ?>
					<p style="padding:16px;color:#888;"><?php esc_html_e( 'No history yet.', 'rm-plugin' ); ?></p>
				<?php else : ?>
				<table class="widefat striped" style="border:0;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'rm-plugin' ); ?></th>
							<th><?php esc_html_e( 'Note', 'rm-plugin' ); ?></th>
							<th style="text-align:right;"><?php esc_html_e( 'Change', 'rm-plugin' ); ?></th>
							<th style="text-align:right;"><?php esc_html_e( 'Balance after', 'rm-plugin' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $log as $entry ) :
						$delta = (float) ( $entry['delta'] ?? 0 );
						$after = (float) ( $entry['after'] ?? 0 );
						$note  = (string) ( $entry['note']  ?? '—' );
						$time  = (int)   ( $entry['time']   ?? 0 );
						$color = $delta >= 0 ? '#27ae60' : '#e74c3c';
						$sign  = $delta >= 0 ? '+' : '';
					?>
						<tr>
							<td style="white-space:nowrap;color:#888;">
								<?php echo esc_html( $time ? date_i18n( 'd M Y H:i', $time ) : '—' ); ?>
							</td>
							<td><?php echo esc_html( $note ); ?></td>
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
		</div>
		<?php endif; ?>

	</div>

	<script>
	( function( $ ) {
		var $search  = $( '#rmc-user-search' );
		var $results = $( '#rmc-user-results' );
		var $form    = $( '#rmc-balance-form' );
		var $userId  = $( '#rmc-bm-user-id' );
		var $info    = $( '#rmc-selected-user-info' );
		var label    = <?php echo wp_json_encode( $label ); ?>;
		var nonce    = <?php echo wp_json_encode( wp_create_nonce( 'rmc_admin_user_search' ) ); ?>;
		var ajaxUrl  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;

		var timer;
		$search.on( 'input', function() {
			clearTimeout( timer );
			var q = $( this ).val().trim();
			if ( q.length < 2 ) { $results.hide().empty(); return; }

			timer = setTimeout( function() {
				$.post( ajaxUrl, {
					action: 'rmc_admin_search_users',
					nonce:  nonce,
					q:      q,
				}, function( res ) {
					$results.empty();
					if ( ! res.success || ! res.data.length ) {
						$results.append( '<p style="padding:8px 12px;margin:0;color:#888;"><?php echo esc_js( __( 'No users found.', 'rm-plugin' ) ); ?></p>' );
					} else {
						res.data.forEach( function( u ) {
							var $row = $( '<div>' ).css( {
								padding: '8px 12px',
								cursor:  'pointer',
								borderBottom: '1px solid #f0f0f0',
							} ).html(
								'<strong>' + u.name + '</strong> <span style="color:#888;font-size:.9em">' + u.email + '</span>'
								+ '<br><small style="color:#aaa">' + u.username + ' · Balance: ' + u.balance + ' ' + label + '</small>'
							).on( 'click', function() {
								selectUser( u );
							} ).on( 'mouseenter', function() {
								$( this ).css( 'background', '#f6f7f7' );
							} ).on( 'mouseleave', function() {
								$( this ).css( 'background', '' );
							} );
							$results.append( $row );
						} );
					}
					$results.show();
				} );
			}, 300 );
		} );

		$( document ).on( 'click', function( e ) {
			if ( ! $( e.target ).closest( '#rmc-user-search, #rmc-user-results' ).length ) {
				$results.hide();
			}
		} );

		function selectUser( u ) {
			$userId.val( u.id );
			$info.html(
				'<strong>' + u.name + '</strong> <span style="color:#888;">&lt;' + u.email + '&gt;</span><br>'
				+ '<?php echo esc_js( __( 'Current balance:', 'rm-plugin' ) ); ?> '
				+ '<strong id="rmc-current-balance">' + u.balance + ' ' + label + '</strong>'
			);
			$search.val( u.name + ' <' + u.email + '>' );
			$results.hide();
			$form.show();
		}

	} )( jQuery );
	</script>
	<?php
}

// ── AJAX: user search ─────────────────────────────────────────────────────────

add_action( 'wp_ajax_rmc_admin_search_users', 'rmc_ajax_admin_search_users' );
function rmc_ajax_admin_search_users() : void {
	check_ajax_referer( 'rmc_admin_user_search', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( [], 403 );
	}

	$q = sanitize_text_field( $_POST['q'] ?? '' );
	if ( strlen( $q ) < 2 ) {
		wp_send_json_success( [] );
	}

	$users = get_users( [
		'search'         => '*' . $q . '*',
		'search_columns' => [ 'user_login', 'user_email', 'display_name', 'user_nicename' ],
		'number'         => 10,
		'orderby'        => 'display_name',
	] );

	$data = array_map( function( $u ) {
		return [
			'id'       => $u->ID,
			'name'     => $u->display_name,
			'email'    => $u->user_email,
			'username' => $u->user_login,
			'balance'  => number_format( rmc_get_balance( $u->ID ), 2 ),
		];
	}, $users );

	wp_send_json_success( $data );
}
