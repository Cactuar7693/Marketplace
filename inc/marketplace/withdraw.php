<?php
/**
 * Withdraw system — frontend form submission + CPT registration.
 *
 * Custom post type: rmp_withdrawal
 * Statuses:  rmp_wd_pending | rmp_wd_approved | rmp_wd_rejected
 * Balance:   rmc_user_balance (via rmc_* functions, no SUMO dependency)
 */

defined( 'ABSPATH' ) || exit;

class RMP_Withdraw {

	const POST_TYPE = 'rmp_withdrawal';

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_post_type'     ] );
		add_action( 'init', [ __CLASS__, 'register_post_statuses' ] );
		add_action( 'wp_ajax_rmp_submit_withdraw', [ __CLASS__, 'ajax_submit' ] );
	}

	// ── Registration ──────────────────────────────────────────────────────────

	public static function register_post_type() {
		register_post_type( self::POST_TYPE, [
			'labels'          => [
				'name'          => __( 'Withdrawal Requests', 'rm-plugin' ),
				'singular_name' => __( 'Withdrawal Request',  'rm-plugin' ),
				'menu_name'     => __( 'Withdrawals',         'rm-plugin' ),
				'all_items'     => __( 'All Withdrawals',     'rm-plugin' ),
			],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => false,
			'capability_type' => 'post',
			'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
			'map_meta_cap'    => true,
			'supports'        => [ 'title', 'author' ],
			'has_archive'     => false,
			'rewrite'         => false,
			'show_in_rest'    => false,
		] );
	}

	public static function register_post_statuses() {
		$statuses = [
			'rmp_wd_pending'  => __( 'Pending',  'rm-plugin' ),
			'rmp_wd_approved' => __( 'Approved', 'rm-plugin' ),
			'rmp_wd_rejected' => __( 'Rejected', 'rm-plugin' ),
		];
		foreach ( $statuses as $status => $label ) {
			register_post_status( $status, [
				'label'                     => $label,
				'public'                    => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop(
					$label . ' <span class="count">(%s)</span>',
					$label . ' <span class="count">(%s)</span>',
					'rm-plugin'
				),
			] );
		}
	}

	// ── Meta helpers ──────────────────────────────────────────────────────────

	public static function save_meta( int $post_id, array $data ) {
		$map = [
			'amount'        => 'rmp_wd_amount',
			'card_number'   => 'rmp_wd_card_number',
			'bank_name'     => 'rmp_wd_bank_name',
			'account_name'  => 'rmp_wd_account_name',
			'extra_info'    => 'rmp_wd_extra_info',
			'reject_reason' => 'rmp_wd_reject_reason',
		];
		foreach ( $map as $key => $meta_key ) {
			if ( array_key_exists( $key, $data ) ) {
				update_post_meta( $post_id, $meta_key, $data[ $key ] );
			}
		}
	}

	public static function get_meta( int $post_id ) : array {
		return [
			'amount'        => get_post_meta( $post_id, 'rmp_wd_amount',        true ),
			'card_number'   => get_post_meta( $post_id, 'rmp_wd_card_number',   true ),
			'bank_name'     => get_post_meta( $post_id, 'rmp_wd_bank_name',     true ),
			'account_name'  => get_post_meta( $post_id, 'rmp_wd_account_name',  true ),
			'extra_info'    => get_post_meta( $post_id, 'rmp_wd_extra_info',    true ),
			'reject_reason' => get_post_meta( $post_id, 'rmp_wd_reject_reason', true ),
		];
	}

	// ── AJAX: submit a withdrawal request ─────────────────────────────────────

	public static function ajax_submit() {
		check_ajax_referer( 'rmp_withdraw_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'You must be logged in.', 'rm-plugin' ) ] );
		}
		if ( ! get_option( 'rm_withdraw_enabled', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Withdrawals are currently disabled.', 'rm-plugin' ) ] );
		}

		// KYC check
		if ( get_option( 'rm_kyc_enabled', false ) && ! rmc_user_is_verified( get_current_user_id() ) ) {
			wp_send_json_error( [ 'message' => __( 'Identity verification required before withdrawal.', 'rm-plugin' ) ] );
		}

		$amount       = floatval( $_POST['amount']       ?? 0 );
		$card_number  = sanitize_text_field( $_POST['card_number']  ?? '' );
		$bank_name    = sanitize_text_field( $_POST['bank_name']    ?? '' );
		$account_name = sanitize_text_field( $_POST['account_name'] ?? '' );
		$extra_info   = sanitize_textarea_field( $_POST['extra_info'] ?? '' );

		if ( $amount <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid amount.', 'rm-plugin' ) ] );
		}
		if ( ! $card_number || ! $bank_name || ! $account_name ) {
			wp_send_json_error( [ 'message' => __( 'Please fill in all required payment details.', 'rm-plugin' ) ] );
		}

		$user_id = get_current_user_id();
		$balance = rmc_get_balance( $user_id );
		$min     = floatval( get_option( 'rm_withdraw_min', 10 ) );

		if ( $amount < $min ) {
			wp_send_json_error( [
				'message' => sprintf( __( 'Minimum withdrawal amount is %s.', 'rm-plugin' ), number_format( $min, 2 ) ),
			] );
		}
		if ( $amount > $balance ) {
			wp_send_json_error( [
				'message' => sprintf(
					__( 'Insufficient balance. Your current balance is %s.', 'rm-plugin' ),
					number_format( $balance, 2 )
				),
			] );
		}

		$user    = get_userdata( $user_id );
		$post_id = wp_insert_post( [
			'post_title'  => sprintf( 'Withdrawal #%s — %s', $user->user_login, $amount ),
			'post_status' => 'rmp_wd_pending',
			'post_type'   => self::POST_TYPE,
			'post_author' => $user_id,
		], true );

		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Could not create request. Please try again.', 'rm-plugin' ) ] );
		}

		self::save_meta( $post_id, [
			'amount'       => $amount,
			'card_number'  => $card_number,
			'bank_name'    => $bank_name,
			'account_name' => $account_name,
			'extra_info'   => $extra_info,
		] );

		RMP_Notifications::send_withdraw_request_to_admin( $user, $post_id, $amount, [
			'card_number'  => $card_number,
			'bank_name'    => $bank_name,
			'account_name' => $account_name,
			'extra_info'   => $extra_info,
		] );

		wp_send_json_success( [ 'message' => __( 'Your withdrawal request has been submitted. We will process it shortly.', 'rm-plugin' ) ] );
	}
}
