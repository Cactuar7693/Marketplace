<?php
/**
 * Withdraw admin — list table, approve/reject AJAX, admin menu.
 */

defined( 'ABSPATH' ) || exit;

class RMP_Withdraw_Admin {

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );

		add_filter( 'manage_rmp_withdrawal_posts_columns',       [ __CLASS__, 'columns'        ] );
		add_action( 'manage_rmp_withdrawal_posts_custom_column', [ __CLASS__, 'column_content' ], 10, 2 );
		add_action( 'add_meta_boxes',                            [ __CLASS__, 'register_meta_boxes' ] );
		add_action( 'admin_head',                                [ __CLASS__, 'hide_publish_box'    ] );
		add_filter( 'wp_insert_post_data',                       [ __CLASS__, 'block_direct_publish' ], 10, 2 );

		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'wp_ajax_rmp_withdraw_action', [ __CLASS__, 'handle_ajax' ] );
	}

	// Admin menu

	public static function add_menu() {
		$pending = (int) ( wp_count_posts( RMP_Withdraw::POST_TYPE )->rmp_wd_pending ?? 0 );
		$label   = __( 'Withdrawals', 'rm-plugin' );
		if ( $pending ) {
			$label .= ' <span class="awaiting-mod">' . $pending . '</span>';
		}
		add_submenu_page(
			'woocommerce',
			__( 'Withdrawal Requests', 'rm-plugin' ),
			$label,
			'manage_woocommerce',
			'edit.php?post_type=' . RMP_Withdraw::POST_TYPE
		);
	}

	// List table columns

	public static function columns( array $cols ) : array {
		return [
			'cb'          => $cols['cb'],
			'title'       => __( 'Request',    'rm-plugin' ),
			'rmp_wd_user'   => __( 'User',       'rm-plugin' ),
			'rmp_wd_amount' => __( 'Amount',     'rm-plugin' ),
			'rmp_wd_bank'   => __( 'Bank Info',  'rm-plugin' ),
			'rmp_wd_status' => __( 'Status',     'rm-plugin' ),
			'date'          => __( 'Date',       'rm-plugin' ),
			'rmp_wd_actions'=> __( 'Actions',    'rm-plugin' ),
		];
	}

	public static function column_content( string $col, int $id ) {
		$post = get_post( $id );
		$meta = RMP_Withdraw::get_meta( $id );

		switch ( $col ) {
			case 'rmp_wd_user':
				$u = get_userdata( (int) $post->post_author );
				echo $u
					? esc_html( $u->display_name ) . '<br><small>' . esc_html( $u->user_email ) . '</small>'
					: '—';
				break;

			case 'rmp_wd_amount':
				echo $meta['amount'] ? '<strong>' . esc_html( number_format( (float) $meta['amount'], 2 ) ) . ' pts</strong>' : '—';
				break;

			case 'rmp_wd_bank':
				echo '<small>'
					. esc_html( $meta['bank_name'] ) . '<br>'
					. esc_html( $meta['account_name'] ) . '<br>'
					. esc_html( $meta['card_number'] )
					. '</small>';
				break;

			case 'rmp_wd_status':
				$map = [
					'rmp_wd_pending'  => [ __( 'Pending',  'rm-plugin' ), '#f0ad4e' ],
					'rmp_wd_approved' => [ __( 'Approved', 'rm-plugin' ), '#5cb85c' ],
					'rmp_wd_rejected' => [ __( 'Rejected', 'rm-plugin' ), '#d9534f' ],
				];
				[ $lbl, $clr ] = $map[ $post->post_status ] ?? [ $post->post_status, '#999' ];
				printf(
					'<span style="background:%s;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">%s</span>',
					esc_attr( $clr ), esc_html( $lbl )
				);
				if ( $post->post_status === 'rmp_wd_rejected' && $meta['reject_reason'] ) {
					echo '<br><small style="color:#888">' . esc_html( $meta['reject_reason'] ) . '</small>';
				}
				break;

			case 'rmp_wd_actions':
				$s = $post->post_status;
				echo '<a href="' . esc_url( get_edit_post_link( $id ) ) . '" class="button small" style="margin-bottom:4px;display:inline-block">'
					. esc_html__( 'View', 'rm-plugin' ) . '</a><br>';
				if ( $s === 'rmp_wd_pending' ) {
					printf(
						'<button class="button button-primary small rmp-wd-approve-btn" data-id="%d" style="margin-right:4px">%s</button>',
						$id, esc_html__( 'Approve', 'rm-plugin' )
					);
					printf(
						'<button type="button" class="button small rmp-wd-reject-btn" data-id="%d">%s</button>',
						$id, esc_html__( 'Reject', 'rm-plugin' )
					);
				}
				break;
		}
	}

	// Meta boxes

	public static function register_meta_boxes() {
		add_meta_box(
			'rmp_wd_detail', __( 'Withdrawal Details', 'rm-plugin' ),
			[ __CLASS__, 'render_detail_box' ],
			RMP_Withdraw::POST_TYPE, 'normal', 'high'
		);
		add_meta_box(
			'rmp_wd_actions_box', __( 'Actions', 'rm-plugin' ),
			[ __CLASS__, 'render_actions_box' ],
			RMP_Withdraw::POST_TYPE, 'side', 'high'
		);
	}

	public static function hide_publish_box() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== RMP_Withdraw::POST_TYPE ) return;
		echo '<style>#submitdiv { display:none !important; }</style>';
	}

	public static function block_direct_publish( array $data, array $postarr ) : array {
		if ( $data['post_type'] === RMP_Withdraw::POST_TYPE && $data['post_status'] === 'publish' ) {
			$prev = get_post_status( $postarr['ID'] ?? 0 );
			$data['post_status'] = in_array( $prev, [ 'rmp_wd_pending', 'rmp_wd_approved', 'rmp_wd_rejected' ], true )
				? $prev : 'rmp_wd_pending';
		}
		return $data;
	}

	public static function render_detail_box( WP_Post $post ) {
		$meta = RMP_Withdraw::get_meta( $post->ID );
		$user = get_userdata( (int) $post->post_author );

		$s_map = [
			'rmp_wd_pending'  => [ __( 'Pending',  'rm-plugin' ), '#f0ad4e' ],
			'rmp_wd_approved' => [ __( 'Approved', 'rm-plugin' ), '#5cb85c' ],
			'rmp_wd_rejected' => [ __( 'Rejected', 'rm-plugin' ), '#d9534f' ],
		];
		[ $s_lbl, $s_clr ] = $s_map[ $post->post_status ] ?? [ $post->post_status, '#999' ];
		?>
		<style>
			#rmp_wd_detail table { width:100%; border-collapse:collapse; }
			#rmp_wd_detail th    { width:160px; text-align:left; padding:8px 12px; background:#f9f9f9; font-weight:600; border-bottom:1px solid #eee; vertical-align:top; }
			#rmp_wd_detail td    { padding:8px 12px; border-bottom:1px solid #eee; vertical-align:top; }
		</style>
		<table>
			<tr><th><?php esc_html_e( 'Status', 'rm-plugin' ); ?></th>
				<td>
					<span style="background:<?php echo esc_attr( $s_clr ); ?>;color:#fff;padding:3px 10px;border-radius:3px;font-weight:600">
						<?php echo esc_html( $s_lbl ); ?>
					</span>
					<?php if ( $post->post_status === 'rmp_wd_rejected' && $meta['reject_reason'] ) : ?>
						<br><span style="color:#888;margin-top:4px;display:block"><?php echo esc_html( $meta['reject_reason'] ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr><th><?php esc_html_e( 'User', 'rm-plugin' ); ?></th>
				<td>
					<?php if ( $user ) : ?>
						<?php echo esc_html( $user->display_name ); ?> &lt;<?php echo esc_html( $user->user_email ); ?>&gt;
						<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user->ID ) ); ?>" style="margin-left:8px">
							<?php esc_html_e( 'View User', 'rm-plugin' ); ?>
						</a>
					<?php else : ?>—<?php endif; ?>
				</td>
			</tr>
			<tr><th><?php esc_html_e( 'Current Balance', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( number_format( rmc_get_balance( (int) $post->post_author ), 2 ) ); ?> pts</td>
			</tr>
			<tr><th><?php esc_html_e( 'Requested Amount', 'rm-plugin' ); ?></th>
				<td><strong><?php echo esc_html( number_format( (float) $meta['amount'], 2 ) ); ?> pts</strong></td>
			</tr>
			<tr><th><?php esc_html_e( 'Bank Name', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( $meta['bank_name'] ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Account Name', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( $meta['account_name'] ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Card / Account No.', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( $meta['card_number'] ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Submitted On', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( get_the_date( 'd M Y  H:i', $post ) ); ?></td>
			</tr>
		</table>
		<?php
	}

	public static function render_actions_box( WP_Post $post ) {
		$status = $post->post_status;
		$meta   = RMP_Withdraw::get_meta( $post->ID );
		?>
		<div id="rmp-wd-action-box">
			<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . RMP_Withdraw::POST_TYPE ) ); ?>">
				← <?php esc_html_e( 'All withdrawals', 'rm-plugin' ); ?>
			</a></p>

			<?php if ( $status === 'rmp_wd_pending' ) : ?>
				<p>
					<button type="button" class="button button-primary rmp-wd-approve-btn"
					        data-id="<?php echo (int) $post->ID; ?>" style="width:100%;margin-bottom:8px">
						✅ <?php esc_html_e( 'Approve & Deduct Balance', 'rm-plugin' ); ?>
					</button>
				</p>
				<p>
					<button type="button" class="button rmp-wd-reject-btn"
					        data-id="<?php echo (int) $post->ID; ?>" style="width:100%;margin-bottom:8px">
						❌ <?php esc_html_e( 'Reject', 'rm-plugin' ); ?>
					</button>
				</p>
			<?php elseif ( $status === 'rmp_wd_approved' ) : ?>
				<p style="color:#5cb85c;font-weight:600">✅ <?php esc_html_e( 'Approved — balance deducted', 'rm-plugin' ); ?></p>
			<?php elseif ( $status === 'rmp_wd_rejected' ) : ?>
				<p style="color:#d9534f;font-weight:600">❌ <?php esc_html_e( 'Rejected', 'rm-plugin' ); ?></p>
				<?php if ( $meta['reject_reason'] ) : ?>
					<p><strong><?php esc_html_e( 'Reason:', 'rm-plugin' ); ?></strong><br>
					<?php echo esc_html( $meta['reject_reason'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// Assets

	public static function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== RMP_Withdraw::POST_TYPE ) return;

		// Reuse existing admin CSS + JS — extend with wd-specific strings
		wp_enqueue_style(  'rmp-admin', RM_URL . 'assets/css/rmp-admin.css', [], RM_VERSION );
		wp_enqueue_script( 'rmp-wd-admin', RM_URL . 'assets/js/rmp-wd-admin.js', [ 'jquery' ], RM_VERSION, true );
		wp_localize_script( 'rmp-wd-admin', 'rmpWdAdmin', [
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'rmp_withdraw_action' ),
			'listUrl'        => admin_url( 'edit.php?post_type=' . RMP_Withdraw::POST_TYPE ),
			'isSingleView'   => ( $screen->base === 'post' ) ? '1' : '0',
			'confirmApprove' => __( 'Approve this withdrawal and deduct the balance from the user\'s account?', 'rm-plugin' ),
			'rejectTitle'    => __( 'Reject Withdrawal', 'rm-plugin' ),
			'rejectLabel'    => __( 'Reason (optional):', 'rm-plugin' ),
			'rejectBtn'      => __( 'Confirm Reject',    'rm-plugin' ),
			'cancelBtn'      => __( 'Cancel',            'rm-plugin' ),
		] );
	}

	// AJAX: approve / reject

	public static function handle_ajax() {
		check_ajax_referer( 'rmp_withdraw_action', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
		}

		$action = sanitize_text_field( $_POST['rmp_action'] ?? '' );
		$id     = absint( $_POST['withdrawal_id'] ?? 0 );

		if ( ! $id ) wp_send_json_error( [ 'message' => 'Invalid ID.' ], 400 );

		$post = get_post( $id );
		if ( ! $post || $post->post_type !== RMP_Withdraw::POST_TYPE ) {
			wp_send_json_error( [ 'message' => 'Not found.' ], 404 );
		}
		if ( $post->post_status !== 'rmp_wd_pending' ) {
			wp_send_json_error( [ 'message' => 'Request already processed.' ], 400 );
		}

		$meta = RMP_Withdraw::get_meta( $id );
		$user = get_userdata( (int) $post->post_author );

		if ( $action === 'approve' ) {
			$amount  = floatval( $meta['amount'] );
			$balance = rmc_get_balance( (int) $post->post_author );

			// Re-validate balance at approval time
			if ( $amount > $balance ) {
				wp_send_json_error( [
					'message' => sprintf(
						__( 'Cannot approve: user balance (%s) is lower than requested amount (%s).', 'rm-plugin' ),
						number_format( $balance, 2 ),
						number_format( $amount, 2 )
					),
				] );
			}

			wp_update_post( [ 'ID' => $id, 'post_status' => 'rmp_wd_approved' ] );
			rmc_deduct_balance( (int) $post->post_author, $amount, 'withdrawal #' . $id );

			if ( $user ) {
				RMP_Notifications::send_withdraw_approved( $user, $post, $amount );
			}

			wp_send_json_success( [ 'status' => 'approved', 'id' => $id ] );

		} elseif ( $action === 'reject' ) {
			$reason = sanitize_textarea_field( $_POST['reason'] ?? '' );
			wp_update_post( [ 'ID' => $id, 'post_status' => 'rmp_wd_rejected' ] );
			RMP_Withdraw::save_meta( $id, [ 'reject_reason' => $reason ] );

			if ( $user ) {
				RMP_Notifications::send_withdraw_rejected( $user, $post, floatval( $meta['amount'] ), $reason );
			}

			wp_send_json_success( [ 'status' => 'rejected', 'id' => $id ] );

		} else {
			wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
		}
	}
}