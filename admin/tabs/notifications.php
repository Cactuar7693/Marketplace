<?php
/**
 * Admin tab: Email Notification Settings
 */

defined( 'ABSPATH' ) || exit;

function rm_render_notifications_tab() {

	// Retrieve saved values (current hardcoded styles used as defaults)
	$header_bg        = get_option( 'rm_email_header_bg',        '#D9D9D9' );
	$header_color     = get_option( 'rm_email_header_color',     '#000000' );
	$header_weight    = get_option( 'rm_email_header_weight',    '400' );
	$container_border = get_option( 'rm_email_container_border', '#7b7b7b' );
	$accent_color     = get_option( 'rm_email_accent_color',     get_option( 'woocommerce_email_base_color', '#7f54b3' ) );
	$body_text_color  = get_option( 'rm_email_body_text_color',  '#3d3d3d' );
	$body_bg          = get_option( 'rm_email_body_bg',          '#f7f7f7' );
	$reason_border    = get_option( 'rm_email_reason_border',    '#f0ad4e' );
	$reason_bg        = get_option( 'rm_email_reason_bg',        '#fff8e5' );
	?>

	<style>
		#rmp-email-preview-wrap {
			margin-top: 28px;
		}
		#rmp-email-preview-wrap h3 {
			margin-bottom: 12px;
		}
		#rmp-email-preview-iframe {
			width: 100%;
			max-width: 660px;
			height: 520px;
			border: 1px solid #ccc;
			border-radius: 6px;
			background: #fff;
			display: block;
		}
		.rmp-color-row td { vertical-align: middle; }
		.rmp-color-row input[type="color"] {
			width: 44px;
			height: 34px;
			padding: 2px 4px;
			border: 1px solid #ccc;
			border-radius: 4px;
			cursor: pointer;
			vertical-align: middle;
		}
		.rmp-color-row input[type="text"].rmp-hex {
			width: 90px;
			margin-left: 8px;
			vertical-align: middle;
			font-family: monospace;
		}
	</style>

	<table class="form-table" id="rmp-notif-form">

		<tr><th colspan="2"><h3 style="margin:0;"><?php esc_html_e( 'Header', 'rm-plugin' ); ?></h3></th></tr>

		<tr class="rmp-color-row">
			<th><label for="rm_email_header_bg"><?php esc_html_e( 'Background colour', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_header_bg', $header_bg ); ?></td>
		</tr>
		<tr class="rmp-color-row">
			<th><label for="rm_email_header_color"><?php esc_html_e( 'Text colour', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_header_color', $header_color ); ?></td>
		</tr>
		<tr>
			<th><label for="rm_email_header_weight"><?php esc_html_e( 'Title font-weight', 'rm-plugin' ); ?></label></th>
			<td>
				<select name="rm_email_header_weight" id="rm_email_header_weight" class="rmp-preview-trigger">
					<?php foreach ( [ '300' => 'Light (300)', '400' => 'Regular (400)', '600' => 'Semi-bold (600)', '700' => 'Bold (700)' ] as $val => $lbl ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $header_weight, $val ); ?>><?php echo esc_html( $lbl ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>

		<!-- Container  -->
		<tr><th colspan="2"><h3 style="margin:20px 0 0;"><?php esc_html_e( 'Container', 'rm-plugin' ); ?></h3></th></tr>

		<tr class="rmp-color-row">
			<th><label for="rm_email_container_border"><?php esc_html_e( 'Border colour', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_container_border', $container_border ); ?></td>
		</tr>

		<!-- Body -->
		<tr><th colspan="2"><h3 style="margin:20px 0 0;"><?php esc_html_e( 'Body', 'rm-plugin' ); ?></h3></th></tr>

		<tr class="rmp-color-row">
			<th><label for="rm_email_body_text_color"><?php esc_html_e( 'Text colour', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_body_text_color', $body_text_color ); ?></td>
		</tr>
		<tr class="rmp-color-row">
			<th><label for="rm_email_body_bg"><?php esc_html_e( 'Page background', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_body_bg', $body_bg ); ?></td>
		</tr>

		<!-- Buttons / Accent -->
		<tr><th colspan="2"><h3 style="margin:20px 0 0;"><?php esc_html_e( 'Button / Accent colour', 'rm-plugin' ); ?></h3></th></tr>

		<tr class="rmp-color-row">
			<th><label for="rm_email_accent_color"><?php esc_html_e( 'Accent colour', 'rm-plugin' ); ?></label></th>
			<td>
				<?php rm_color_field( 'rm_email_accent_color', $accent_color ); ?>
				<p class="description"><?php esc_html_e( 'Used for the action button and (in the fallback layout) the header background. Defaults to the WooCommerce base colour.', 'rm-plugin' ); ?></p>
			</td>
		</tr>

		<!-- Reason box -->
		<tr><th colspan="2"><h3 style="margin:20px 0 0;"><?php esc_html_e( 'Rejection / Reason box', 'rm-plugin' ); ?></h3></th></tr>

		<tr class="rmp-color-row">
			<th><label for="rm_email_reason_bg"><?php esc_html_e( 'Background', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_reason_bg', $reason_bg ); ?></td>
		</tr>
		<tr class="rmp-color-row">
			<th><label for="rm_email_reason_border"><?php esc_html_e( 'Left border', 'rm-plugin' ); ?></label></th>
			<td><?php rm_color_field( 'rm_email_reason_border', $reason_border ); ?></td>
		</tr>

	</table>

	<!-- Live preview  -->
	<div id="rmp-email-preview-wrap">
		<h3><?php esc_html_e( 'Live Preview', 'rm-plugin' ); ?></h3>
		<iframe id="rmp-email-preview-iframe" title="<?php esc_attr_e( 'Email preview', 'rm-plugin' ); ?>"></iframe>
	</div>

	<script>
	(function () {

		function getVals() {
			function v( id ) {
				var el = document.getElementById( id );
				return el ? el.value : '';
			}
			return {
				headerBg      : v('rm_email_header_bg'),
				headerColor   : v('rm_email_header_color'),
				headerWeight  : v('rm_email_header_weight'),
				containerBorder: v('rm_email_container_border'),
				accentColor   : v('rm_email_accent_color'),
				bodyTextColor : v('rm_email_body_text_color'),
				bodyBg        : v('rm_email_body_bg'),
				reasonBorder  : v('rm_email_reason_border'),
				reasonBg      : v('rm_email_reason_bg'),
			};
		}

		function buildPreview( d ) {
			return '<!DOCTYPE html><html><head><meta charset="UTF-8">' +
				'<style>' +
				'body,table,td,p,a,li,span{font-family:"Helvetica Neue",Helvetica,Arial,sans-serif!important;margin:0;padding:0;}' +
				'</style></head>' +
				'<body style="background:' + d.bodyBg + ';padding:24px 0;">' +

				'<table width="100%" cellpadding="0" cellspacing="0" border="0">' +
				'<tr><td align="center">' +

				'<table width="540" cellpadding="0" cellspacing="0" border="0" ' +
				'style="background:#ffffff;border:1px solid ' + d.containerBorder + ';border-radius:6px;overflow:hidden;max-width:540px;">' +

				/* Header */
				'<tr><td style="background:' + d.headerBg + ';padding:20px 36px;">' +
				'<h1 style="margin:0;color:' + d.headerColor + ';font-size:24px;font-weight:' + d.headerWeight + ';line-height:1.2;">' +
				'Product Approved' +
				'</h1></td></tr>' +

				/* Body */
				'<tr><td style="background:#ffffff;padding:32px 36px;">' +
				'<p style="margin:0 0 14px;color:' + d.bodyTextColor + ';font-size:14px;line-height:1.6;">Hello John Doe,</p>' +
				'<p style="margin:0 0 14px;color:' + d.bodyTextColor + ';font-size:14px;line-height:1.6;">Great news! Your product <strong>Awesome Plugin v2</strong> has been reviewed and approved. Thank you for contributing to our marketplace!</p>' +

				/* Reason box sample */
				'<div style="margin:0 0 18px;padding:12px 16px;background:' + d.reasonBg + ';border-left:4px solid ' + d.reasonBorder + ';border-radius:2px;">' +
				'<p style="margin:0 0 4px;font-weight:700;color:' + d.bodyTextColor + ';font-size:13px;">Reason:</p>' +
				'<p style="margin:0;color:' + d.bodyTextColor + ';font-size:13px;">This is a sample rejection reason box.</p>' +
				'</div>' +

				/* Button */
				'<table cellpadding="0" cellspacing="0" style="margin:18px 0 0;">' +
				'<tr><td style="background:' + d.accentColor + ';border-radius:4px;">' +
				'<a href="#" style="display:block;padding:12px 28px;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;">View My Submissions</a>' +
				'</td></tr></table>' +

				'</td></tr>' +

				/* Footer */
				'<tr><td style="padding:16px 36px;background:' + d.bodyBg + ';text-align:center;font-size:12px;color:#999;">My Store &mdash;</td></tr>' +

				'</table></td></tr></table></body></html>';
		}

		function updatePreview() {
			var iframe = document.getElementById('rmp-email-preview-iframe');
			if ( ! iframe ) return;
			var doc = iframe.contentDocument || iframe.contentWindow.document;
			doc.open();
			doc.write( buildPreview( getVals() ) );
			doc.close();
		}

		document.querySelectorAll('.rmp-color-pair').forEach(function (pair) {
			var swatch = pair.querySelector('input[type="color"]');
			var hex    = pair.querySelector('input.rmp-hex');
			if ( ! swatch || ! hex ) return;

			swatch.addEventListener('input', function () {
				hex.value = swatch.value;
				updatePreview();
			});
			hex.addEventListener('input', function () {
				if ( /^#[0-9a-fA-F]{6}$/.test( hex.value ) ) {
					swatch.value = hex.value;
					updatePreview();
				}
			});
		});

		var weightSel = document.getElementById('rm_email_header_weight');
		if ( weightSel ) {
			weightSel.addEventListener('change', updatePreview);
		}

		updatePreview();

	}());
	</script>
	<?php
}

function rm_color_field( string $name, string $value ) : void {
	$id = esc_attr( $name );
	echo '<span class="rmp-color-pair">';
	echo '<input type="color" id="' . $id . '" name="' . $id . '" value="' . esc_attr( $value ) . '" class="rmp-preview-trigger">';
	echo '<input type="text" class="rmp-hex" value="' . esc_attr( $value ) . '" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#rrggbb">';
	echo '</span>';
}
