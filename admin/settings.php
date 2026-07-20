<?php
defined( 'ABSPATH' ) || exit;
//// Tabs
function rm_get_settings_tabs() {
	return [
		'general'       => __( 'General', 'rm-plugin' ),
		'top_up'        => __( 'Top Up', 'rm-plugin' ),
		'marketplace'   => __( 'Marketplace', 'rm-plugin' ),
		'notifications' => __( 'Email Notifications', 'rm-plugin' ),
	];
}

require_once RM_PATH . 'admin/tabs/general.php';
require_once RM_PATH . 'admin/tabs/top-up.php';
require_once RM_PATH . 'admin/tabs/marketplace.php';
require_once RM_PATH . 'admin/tabs/notifications.php';
//// Options
add_action( 'admin_init', 'rm_register_settings' );

function rm_register_settings() {

	// GENERAL TAB
	register_setting( 'rm_general_tab', 'rm_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => true,
	]);

	register_setting( 'rm_general_tab', 'rm_topup_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => true,
	]);

	register_setting( 'rm_general_tab', 'rm_marketplace_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => true,
	]);

	register_setting( 'rm_general_tab', 'rm_currency_symbol', [
		'type'              => 'string',
		'sanitize_callback' => 'sanitize_text_field',
		'default'           => '',
	]);

	register_setting( 'rm_general_tab', 'rmc_vb_order_status', [
		'type'              => 'string',
		'sanitize_callback' => 'sanitize_text_field',
		'default'           => 'completed',
	]);

	// TOP UP TAB
	register_setting( 'rm_top_up_tab', 'rm_min_amount', [
		'type'              => 'integer',
		'sanitize_callback' => 'absint',
		'default'           => 1,
	]);

	register_setting( 'rm_top_up_tab', 'rm_max_amount', [
		'type'              => 'integer',
		'sanitize_callback' => 'absint',
		'default'           => 1000,
	]);

    register_setting( 'rm_top_up_tab', 'rm_top_up_product_id', [
        'type'              => 'integer',
        'sanitize_callback' => 'absint',
        'default'           => 0,
    ]);

	register_setting( 'rm_top_up_tab', 'rm_withdraw_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => false,
	] );

	register_setting( 'rm_top_up_tab', 'rm_withdraw_min', [
		'type'              => 'number',
		'sanitize_callback' => 'floatval',
		'default'           => 10,
	] );

	register_setting( 'rm_top_up_tab', 'rm_kyc_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'boolval',
		'default'           => false,
	]);

	register_setting( 'rm_top_up_tab', 'rmc_topup_currencies', [
		'type'              => 'string',
		'sanitize_callback' => function( $val ) {
			return strtoupper( preg_replace( '/[^A-Za-z,\s]/', '', $val ) );
		},
		'default'           => '',
	] );

	// NOTIFICATIONS TAB
	$notif_color_fields = [
		'rm_email_header_bg'         => '#D9D9D9',
		'rm_email_header_color'      => '#000000',
		'rm_email_container_border'  => '#7b7b7b',
		'rm_email_accent_color'      => get_option( 'woocommerce_email_base_color', '#7f54b3' ),
		'rm_email_body_text_color'   => '#3d3d3d',
		'rm_email_body_bg'           => '#f7f7f7',
		'rm_email_reason_border'     => '#f0ad4e',
		'rm_email_reason_bg'         => '#fff8e5',
	];
	foreach ( $notif_color_fields as $key => $default ) {
		register_setting( 'rm_notifications_tab', $key, [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_hex_color',
			'default'           => $default,
		] );
	}
	register_setting( 'rm_notifications_tab', 'rm_email_header_weight', [
		'type'              => 'string',
		'sanitize_callback' => 'sanitize_text_field',
		'default'           => '400',
	] );

	// Marketplace TAB 
	register_setting( 'rm_marketplace_tab', 'rm_debug', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => false,
	]);

	register_setting( 'rm_marketplace_tab', 'rm_marketplace_owner_user_id', [
		'type'              => 'integer',
		'sanitize_callback' => 'absint',
		'default'           => get_current_user_id(),
	]);

	register_setting( 'rm_marketplace_tab', 'rm_product_files_enabled', [
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => false,
	] );
	
}


///// Main block

function rm_render_settings_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$tabs = rm_get_settings_tabs();
	$current_tab = $_GET['tab'] ?? 'general';
	?>

	<div class="wrap">
		<h1><?php esc_html_e( 'My Plugin Settings', 'rm-plugin' ); ?></h1>

		<h2 class="nav-tab-wrapper">
			<?php foreach ( $tabs as $tab => $label ) : ?>
				<a
					href="<?php echo esc_url( admin_url( 'admin.php?page=rm-settings&tab=' . $tab ) ); ?>"
					class="nav-tab <?php echo $current_tab === $tab ? 'nav-tab-active' : ''; ?>"
				>
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<form method="post" action="options.php">
			<?php
			switch ( $current_tab ) {

				case 'notifications':
					settings_fields( 'rm_notifications_tab' );
					rm_render_notifications_tab();
					break;

				case 'top_up':
					settings_fields( 'rm_top_up_tab' );
					rm_render_top_up_tab();
					break;

				case 'marketplace':
					settings_fields( 'rm_marketplace_tab' );
					rm_render_marketplace_tab();
					break;

				default:
					settings_fields( 'rm_general_tab' );
					rm_render_general_tab();
					break;
			}

			submit_button();
			?>
		</form>
	</div>

	<?php
}
