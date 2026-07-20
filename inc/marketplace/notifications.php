<?php
/**
 * Email notifications for submission status changes.
 */

defined( 'ABSPATH' ) || exit;

class RMP_Notifications {

	public static function init() {}

	// Public senders

	public static function send_approved( WP_User $user, WP_Post $submission, int $product_id ) {
		$subject = sprintf(
			__( '🎉 Your product "%s" has been approved!', 'rm-plugin' ),
			$submission->post_title
		);
		self::mail(
			$user->user_email,
			$subject,
			self::wrap(
				__( 'Product Approved', 'rm-plugin' ),
				$user->display_name,
				self::approved_body( $submission, get_permalink( $product_id ) )
			)
		);
	}

	public static function send_rejected( WP_User $user, WP_Post $submission, string $reason ) {
		$subject = sprintf(
			__( 'Your product "%s" was not approved', 'rm-plugin' ),
			$submission->post_title
		);
		self::mail(
			$user->user_email,
			$subject,
			self::wrap(
				__( 'Product Submission Update', 'rm-plugin' ),
				$user->display_name,
				self::rejected_body( $submission, $reason )
			)
		);
	}

	public static function send_withdraw_request_to_admin( WP_User $user, int $post_id, float $amount, array $payment ) {
		$admin_url = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
		$subject   = sprintf( __( '💸 New withdrawal request from %s', 'rm-plugin' ), $user->display_name );

		$body = self::info_table( [
			__( 'User',               'rm-plugin' ) => esc_html( $user->display_name ) . ' &lt;' . esc_html( $user->user_email ) . '&gt;',
			__( 'Amount',             'rm-plugin' ) => '<strong>' . esc_html( number_format( $amount, 2 ) ) . ' pts</strong>',
			__( 'Bank',               'rm-plugin' ) => esc_html( $payment['bank_name'] ),
			__( 'Account Name',       'rm-plugin' ) => esc_html( $payment['account_name'] ),
			__( 'Card / Account No.', 'rm-plugin' ) => esc_html( $payment['card_number'] ),
		] );

		if ( ! empty( $payment['extra_info'] ) ) {
			$body .= self::info_table( [ __( 'Notes', 'rm-plugin' ) => esc_html( $payment['extra_info'] ) ] );
		}

		$body .= self::button( __( 'Review in Admin Panel', 'rm-plugin' ), $admin_url );

		self::mail(
			get_option( 'admin_email' ),
			$subject,
			self::wrap( __( 'New Withdrawal Request', 'rm-plugin' ), 'Admin', $body )
		);
	}

	public static function send_withdraw_approved( WP_User $user, WP_Post $post, float $amount ) {
		$subject = __( '✅ Your withdrawal request has been approved', 'rm-plugin' );
		$body    = self::paragraph( sprintf(
			__( 'Great news! Your withdrawal request for <strong>%s points</strong> has been approved.', 'rm-plugin' ),
			esc_html( number_format( $amount, 2 ) )
		) );
		$body .= self::paragraph( __( 'The amount has been deducted from your balance and will be transferred to your bank account shortly.', 'rm-plugin' ) );
		$body .= self::paragraph( __( 'Thank you for using our platform!', 'rm-plugin' ) );

		self::mail(
			$user->user_email,
			$subject,
			self::wrap( __( 'Withdrawal Approved', 'rm-plugin' ), $user->display_name, $body )
		);
	}

	public static function send_withdraw_rejected( WP_User $user, WP_Post $post, float $amount, string $reason ) {
		$subject = __( 'Your withdrawal request was not approved', 'rm-plugin' );
		$body    = self::paragraph( sprintf(
			__( 'We were unable to process your withdrawal request for <strong>%s points</strong>.', 'rm-plugin' ),
			esc_html( number_format( $amount, 2 ) )
		) );
		if ( $reason ) {
			$body .= self::reason_box( $reason );
		}
		$body .= self::paragraph( __( 'Your balance has <strong>not</strong> been changed. If you have questions, please contact support.', 'rm-plugin' ) );

		self::mail(
			$user->user_email,
			$subject,
			self::wrap( __( 'Withdrawal Not Approved', 'rm-plugin' ), $user->display_name, $body )
		);
	}

	public static function send_kyc_approved( WP_User $user, WP_Post $document ) {
		$subject = __( '✅ Your identity document has been approved', 'rm-plugin' );
		$types   = function_exists( 'rmc_kyc_document_types' ) ? rmc_kyc_document_types() : [];
		$type    = get_post_meta( $document->ID, '_document_type', true );
		$label   = $types[ $type ] ?? $type;

		$body  = self::paragraph( __( 'Great news! Your submitted identity document has been reviewed and <strong>approved</strong>. Your account is now verified.', 'rm-plugin' ) );
		if ( $label ) {
			$body .= self::info_table( [
				__( 'Document Type', 'rm-plugin' ) => esc_html( $label ),
			] );
		}
		$body .= self::paragraph( __( 'You can now access all features that require identity verification, including withdrawals.', 'rm-plugin' ) );

		self::mail(
			$user->user_email,
			$subject,
			self::wrap( __( 'Document Approved', 'rm-plugin' ), $user->display_name, $body )
		);
	}

	public static function send_kyc_rejected( WP_User $user, WP_Post $document, string $reason ) {
		$subject = __( 'Your identity document was not approved', 'rm-plugin' );
		$types   = function_exists( 'rmc_kyc_document_types' ) ? rmc_kyc_document_types() : [];
		$type    = get_post_meta( $document->ID, '_document_type', true );
		$label   = $types[ $type ] ?? $type;

		$body  = self::paragraph( __( 'We have reviewed your submitted identity document and were <strong>unable to approve it</strong> at this time.', 'rm-plugin' ) );
		if ( $label ) {
			$body .= self::info_table( [
				__( 'Document Type', 'rm-plugin' ) => esc_html( $label ),
			] );
		}
		if ( $reason ) {
			$body .= self::reason_box( $reason );
		}
		$body .= self::paragraph( __( 'Please address the feedback above and submit a new document. If you have questions, contact support.', 'rm-plugin' ) );

		self::mail(
			$user->user_email,
			$subject,
			self::wrap( __( 'Document Not Approved', 'rm-plugin' ), $user->display_name, $body )
		);
	}

	// Body builders

	private static function approved_body( WP_Post $sub, string $url ) : string {
		$body = self::paragraph( sprintf(
			__( 'Great news! Your product <strong>%s</strong> has been reviewed and approved. Thank you for contributing to our marketplace!', 'rm-plugin' ),
			esc_html( $sub->post_title )
		) );
		return $body;
	}

	private static function rejected_body( WP_Post $sub, string $reason ) : string {
		$url  = wc_get_account_endpoint_url( RMP_Endpoints::EP_PENDING );
		$body = self::paragraph( sprintf(
			__( 'We\'ve reviewed your product <strong>%s</strong> and are unable to approve it at this time.', 'rm-plugin' ),
			esc_html( $sub->post_title )
		) );
		if ( $reason ) {
			$body .= self::reason_box( $reason );
		}
		$body .= self::paragraph( __( 'You are welcome to revise and resubmit after addressing the feedback above.', 'rm-plugin' ) );
		$body .= self::button( __( 'View My Submissions', 'rm-plugin' ), $url );
		return $body;
	}

	//  HTML primitives

	private static function paragraph( string $html ) : string {
		$color = get_option( 'rm_email_body_text_color', '#3d3d3d' );
		return '<p style="margin:0 0 16px;color:' . esc_attr( $color ) . ';font-size:14px;line-height:1.6;">' . $html . '</p>';
	}

	private static function button( string $label, string $url ) : string {
		$color = self::accent_color();
		return '
		<table width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">
			<tr>
				<td align="left">
					<table cellpadding="0" cellspacing="0">
						<tr>
							<td style="background-color:' . esc_attr( $color ) . ';border-radius:4px;text-align:center;">
								<a href="' . esc_url( $url ) . '" target="_blank"
								   style="display:block;padding:12px 28px;color:#ffffff;text-decoration:none;font-weight:600;line-height: 3;font-size:14px;letter-spacing:0.3px;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;">
									' . esc_html( $label ) . '
								</a>
							</td>
						</tr>
					</table>
				</td>
			</tr>
		</table>';
	}

	private static function info_table( array $rows ) : string {
		$html = '
		<table style="border-collapse:collapse;width:100%;margin:0 0 0;" cellpadding="0" cellspacing="0">';
		foreach ( $rows as $key => $value ) {
			$html .= '
			<tr>
				<td style="text-align:left;padding:10px 16px;background:#f9f9f9;border-bottom:1px solid #eeeeee;font-weight:600;white-space:nowrap;width:35%;color:#3d3d3d;font-size:13px;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;">'
					. esc_html( $key ) .
				'</td>
				<td style="padding:10px 16px;border-bottom:1px solid #eeeeee;color:#3d3d3d;font-size:13px;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;">'
					. $value .
				'</td>
			</tr>';
		}
		$html .= '
		</table>';
		return $html;
	}

	private static function reason_box( string $reason ) : string {
		$border = get_option( 'rm_email_reason_border', '#f0ad4e' );
		$bg     = get_option( 'rm_email_reason_bg',     '#fff8e5' );
		$text   = get_option( 'rm_email_body_text_color', '#3d3d3d' );
		return '
		<div style="margin:0 0 20px;padding:14px 18px;background:' . esc_attr( $bg ) . ';border-left:4px solid ' . esc_attr( $border ) . ';border-radius:2px;">
			<p style="margin:0 0 4px;font-weight:700;color:' . esc_attr( $text ) . ';font-size:13px;">' . esc_html__( 'Reason:', 'rm-plugin' ) . '</p>
			<p style="margin:0;color:' . esc_attr( $text ) . ';font-size:13px;">' . esc_html( $reason ) . '</p>
		</div>';
	}

	// WC wrapper

	private static function wrap( string $heading, string $name, string $inner ) : string {
		$greeting = '<p style="margin:0 0 16px;color:#3d3d3d;font-size:14px;">'
			. esc_html( sprintf( __( 'Hello %s,', 'rm-plugin' ), $name ) )
			. '</p>';
		$content = $greeting . $inner;

		if ( function_exists( 'wc' ) && wc()->mailer() ) {
			ob_start();
			echo wc()->mailer()->wrap_message( $heading, $content );
			$html = ob_get_clean();

			$header_bg        = get_option( 'rm_email_header_bg',        '#D9D9D9' );
			$header_color     = get_option( 'rm_email_header_color',     '#000000' );
			$header_weight    = get_option( 'rm_email_header_weight',    '400' );
			$container_border = get_option( 'rm_email_container_border', '#7b7b7b' );

			return str_replace(
				'</head>',
				'<style>body,table,td,p,a,li,span{font-family:"Helvetica Neue",Helvetica,Arial,sans-serif !important;}
				#template_header {
				padding: 20px;
				background-color: ' . esc_attr( $header_bg ) . ';
				color: ' . esc_attr( $header_color ) . ';
				}
				#template_container {
				border: 1px solid ' . esc_attr( $container_border ) . ';
				border-radius: 6px;
				}
				#template_header h1 {
				font-weight: ' . esc_attr( $header_weight ) . ';
				}
				#credit {
				text-align: center;
				}
				a br {
				display: none;
				}
				</style></head>',
				$html
			);
		}

		// Fallback wrapper matching the WooCommerce email layout
		$color      = self::accent_color();
		$body_bg    = get_option( 'rm_email_body_bg', '#f7f7f7' );
		$text_color = get_option( 'rm_email_body_text_color', '#3d3d3d' );
		$header_bg  = get_option( 'rm_email_header_bg', '#D9D9D9' );
		$header_clr = get_option( 'rm_email_header_color', '#000000' );
		$hdr_weight = get_option( 'rm_email_header_weight', '400' );
		$cont_border= get_option( 'rm_email_container_border', '#7b7b7b' );
		$site_name  = esc_html( get_bloginfo( 'name' ) );

		return '<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width,initial-scale=1">
	<style>
		body, table, td, p, a, li, span {
			font-family: "Helvetica Neue", Helvetica, Roboto, Arial, sans-serif !important;
		}
	</style>
</head>
<body style="margin:0;padding:0;background:' . esc_attr( $body_bg ) . ';color:' . esc_attr( $text_color ) . ';">

<!-- Outer wrapper -->
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . esc_attr( $body_bg ) . ';padding:40px 0;">
<tr><td align="center">

	<!-- Email card -->
	<table width="600" cellpadding="0" cellspacing="0" border="0"
	       style="background:#ffffff;border:1px solid ' . esc_attr( $cont_border ) . ';border-radius:6px;overflow:hidden;max-width:600px;">

		<!-- ① Header / title block -->
		<tr>
			<td style="background:' . esc_attr( $header_bg ) . ';padding:36px 48px;">
				<h1 style="margin:0;color:' . esc_attr( $header_clr ) . ';font-size:30px;font-weight:' . esc_attr( $hdr_weight ) . ';line-height:1.2;">
					' . esc_html( $heading ) . '
				</h1>
			</td>
		</tr>

		<!-- ② Main content block (white, same horizontal padding as header) -->
		<tr>
			<td style="background:#ffffff;padding:40px 48px;">
				' . wp_kses_post( $content ) . '
			</td>
		</tr>

		<!-- ③ Footer -->
		<tr>
			<td style="padding:20px 48px;background:' . esc_attr( $body_bg ) . ';text-align:center;font-size:12px;color:#999999;">
				' . $site_name . ' &mdash;
			</td>
		</tr>

	</table>
	<!-- /Email card -->

</td></tr>
</table>
<!-- /Outer wrapper -->

</body>
</html>';
	}

	// Helpers

	/**
	 * Returns the accent color — uses WC's email base color if available,
	 * otherwise falls back to a CSS custom property friendly default.
	 * To override: filter 'rmp_notification_accent_color'.
	 */
	private static function accent_color() : string {
		$color = get_option( 'rm_email_accent_color', get_option( 'woocommerce_email_base_color', '#7f54b3' ) );
		return apply_filters( 'rmp_notification_accent_color', $color );
	}

	private static function mail( string $to, string $subject, string $html ) : void {
		add_filter( 'wp_mail_content_type', fn() => 'text/html' );
		$from_name  = get_bloginfo( 'name' );
		$from_email = get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) );
		wp_mail( $to, $subject, $html, [
			"From: {$from_name} <{$from_email}>",
			'Content-Type: text/html; charset=UTF-8',
		] );
		remove_filter( 'wp_mail_content_type', fn() => 'text/html' );
	}
}