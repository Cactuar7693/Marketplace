<?php
/**
 * RMP_Endpoints
 * Registers three My Account pages:
 *
 *   /my-account/submit-product/   – submission form (create & edit)
 *   /my-account/my-submissions/   – pending submissions list
 *   /my-account/my-products/      – approved & rejected history
 */

defined( 'ABSPATH' ) || exit;

class RMP_Endpoints {

	const EP_SUBMIT  = 'submit-product';
	const EP_PENDING = 'my-submissions';
	const EP_HISTORY = 'my-products';
	const EP_WITHDRAWALS = 'my-withdrawals';

	public static function init() {
		add_action( 'init',                           [ __CLASS__, 'add_rewrite_rules' ] );
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'menu_items'        ] );
		add_action( 'wp_ajax_rmp_upload_file',        [ __CLASS__, 'ajax_upload_file' ]  );
		add_filter( 'woocommerce_get_query_vars',     [ __CLASS__, 'query_vars'        ] );

		// Endpoint titles
		add_filter( 'woocommerce_endpoint_' . self::EP_SUBMIT  . '_title', fn() => __( 'Submit Product', 'rm-plugin' ) );
		add_filter( 'woocommerce_endpoint_' . self::EP_PENDING . '_title', fn() => __( 'My Submissions', 'rm-plugin' ) );
		add_filter( 'woocommerce_endpoint_' . self::EP_HISTORY . '_title', fn() => __( 'My Products',    'rm-plugin' ) );

		// Template rendering
		add_action( 'woocommerce_account_' . self::EP_SUBMIT  . '_endpoint', [ __CLASS__, 'render_submit'  ] );
		add_action( 'woocommerce_account_' . self::EP_PENDING . '_endpoint', [ __CLASS__, 'render_pending' ] );
		add_action( 'woocommerce_account_' . self::EP_HISTORY . '_endpoint', [ __CLASS__, 'render_history' ] );

		// Withdraw
		add_filter( 'woocommerce_endpoint_' . self::EP_WITHDRAWALS . '_title', fn() => __( 'My Withdrawals', 'rm-plugin' ) );
		add_action( 'woocommerce_account_' . self::EP_WITHDRAWALS . '_endpoint', [ __CLASS__, 'render_withdrawals' ] );
		add_action( 'wp_ajax_rmp_get_withdrawals', [ __CLASS__, 'ajax_get_withdrawals' ] );
		add_action( 'wp_ajax_rmp_get_point_history', [ __CLASS__, 'ajax_get_point_history' ] );


		add_action( 'wp_ajax_rmp_upload_image', [ __CLASS__, 'ajax_upload_image' ] );

		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
	}

	public static function add_rewrite_rules() {
		add_rewrite_endpoint( self::EP_SUBMIT,  EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( self::EP_PENDING, EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( self::EP_HISTORY, EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( self::EP_WITHDRAWALS, EP_ROOT | EP_PAGES );
	}

	public static function query_vars( array $vars ) : array {
		$vars[ self::EP_SUBMIT  ] = self::EP_SUBMIT;
		$vars[ self::EP_PENDING ] = self::EP_PENDING;
		$vars[ self::EP_HISTORY ] = self::EP_HISTORY;
		$vars[ self::EP_WITHDRAWALS ] = self::EP_WITHDRAWALS;
		return $vars;
	}

	public static function menu_items( array $items ) : array {
		// Insert before logout
		$logout = $items['customer-logout'] ?? null;
		unset( $items['customer-logout'] );

		$items[ self::EP_SUBMIT  ] = __( 'Submit Product', 'rm-plugin' );
		$items[ self::EP_PENDING ] = __( 'My Submissions', 'rm-plugin' );
		$items[ self::EP_HISTORY ] = __( 'My Products',   'rm-plugin' );
		$items[ self::EP_WITHDRAWALS ] = __( 'My Withdrawals', 'rm-plugin' );

		if ( $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	// Assets

	public static function enqueue_assets() {
		if ( ! is_account_page() ) return;
		

		wp_enqueue_style(
			'rmp-myaccount',
			RM_URL . 'assets/css/rmp-myaccount.css',
			[],
			RM_VERSION
		);
		wp_enqueue_script(
			'rmp-myaccount',
			RM_URL . 'assets/js/rmp-myaccount.js',
			[ 'jquery', 'wp-util', 'media-editor', 'media-views' ],
			RM_VERSION,
			true
		);
		wp_localize_script( 'rmp-myaccount', 'rmpData', [
			'apiBase'    => esc_url( get_rest_url( null, 'wc/v3/rmp/submissions' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'uploadNonce' => wp_create_nonce( 'rmp_upload_image' ),
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'currency'   => get_woocommerce_currency_symbol(),
			'uploadFileNonce' => wp_create_nonce( 'rmp_upload_file' ),
			'filesEnabled'    => (bool) get_option( 'rm_product_files_enabled', false ),
			'withdrawalsNonce' => wp_create_nonce( 'wp_rest' ),
			'withdrawalsAjax'  => admin_url( 'admin-ajax.php' ),
			'ptsLabel'   => rmc_get_pts_label(),
			'categories' => self::get_categories(),
			'pendingUrl' => wc_get_account_endpoint_url( self::EP_PENDING ),
			'i18n'       => [
				'submitting'    => __( 'Submitting…',              'rm-plugin' ),
				'saving'        => __( 'Saving…',                  'rm-plugin' ),
				'confirmDelete' => __( 'Delete this submission?',  'rm-plugin' ),
				'errorGeneric'  => __( 'Something went wrong. Please try again.', 'rm-plugin' ),
				'uploadLabel'   => __( 'Choose Image',             'rm-plugin' ),
				'noItems'       => __( 'Nothing here yet.',        'rm-plugin' ),
				'statusLabels'  => [
					'rmp_pending'  => __( 'Awaiting Review', 'rm-plugin' ),
					'rmp_approved' => __( 'Approved',        'rm-plugin' ),
					'rmp_rejected' => __( 'Rejected',        'rm-plugin' ),
				],
			],
		] );
		wp_enqueue_media( [ 'post' => 0 ] );
	}

	private static function get_categories() : array {
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
		if ( is_wp_error( $terms ) ) return [];
		return array_map( fn( $t ) => [ 'id' => $t->term_id, 'name' => $t->name ], $terms );
	}

	// Renderers

	public static function render_submit() {
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$editing = null;

		if ( $edit_id ) {
			$post = get_post( $edit_id );
			if ( $post
				&& $post->post_type === 'rmp_submission'
				&& (int) $post->post_author === get_current_user_id()
				&& $post->post_status === 'rmp_pending' ) {
				$meta    = RMP_Post_Type::get_meta( $edit_id );
				$editing = array_merge(
					[ 'id' => $edit_id, 'name' => $post->post_title, 'description' => $post->post_content ],
					$meta
				);
			}
		}

		self::load_template( 'submit-product', [ 'editing' => $editing ] );
	}

	public static function render_pending() {
		self::load_template( 'my-submissions', [] );
	}

	public static function render_history() {
		self::load_template( 'my-products', [] );
	}

	private static function load_template( string $name, array $vars ) {
		$theme_file  = get_stylesheet_directory() . "/woocommerce/myaccount/rmp-{$name}.php";
		$plugin_file = RM_PATH . "templates/myaccount/{$name}.php";
		$file        = file_exists( $theme_file ) ? $theme_file : $plugin_file;

		if ( ! file_exists( $file ) ) {
			echo '<p>' . esc_html__( 'Template not found.', 'rm-plugin' ) . '</p>';
			return;
		}
		extract( $vars, EXTR_SKIP );
		include $file;
	}



// New method:
public static function ajax_upload_image() {
    check_ajax_referer( 'rmp_upload_image', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
    }

    if ( empty( $_FILES['file'] ) ) {
        wp_send_json_error( [ 'message' => 'No file received.' ], 400 );
    }

    // SECURITY FIX #5: Validate MIME type and file size before handing off to WordPress.
    $allowed_types = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];
    $max_size_bytes = 5 * 1024 * 1024; // 5 MB

    if ( ! in_array( $_FILES['file']['type'], $allowed_types, true ) ) {
        wp_send_json_error( [ 'message' => 'Invalid file type. Only JPEG, PNG, GIF, and WebP images are allowed.' ], 400 );
    }

    if ( $_FILES['file']['size'] > $max_size_bytes ) {
        wp_send_json_error( [ 'message' => 'File is too large. Maximum size is 5 MB.' ], 400 );
    }

    // SECURITY FIX #7: Rate limiting — max 10 uploads per user per minute.
    $user_id    = get_current_user_id();
    $rate_key   = 'rmp_upload_rate_' . $user_id;
    $rate_count = (int) get_transient( $rate_key );
    if ( $rate_count >= 10 ) {
        wp_send_json_error( [ 'message' => 'Too many requests. Please wait a moment and try again.' ], 429 );
    }
    set_transient( $rate_key, $rate_count + 1, MINUTE_IN_SECONDS );

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $attachment_id = media_handle_upload( 'file', 0 );

    if ( is_wp_error( $attachment_id ) ) {
        wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ], 500 );
    }

    wp_send_json_success( [
        'id'  => $attachment_id,
        'url' => wp_get_attachment_image_url( $attachment_id, 'medium' ),
    ] );
}

public static function ajax_upload_file() {
    check_ajax_referer( 'rmp_upload_file', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
    }

    if ( empty( $_FILES['file'] ) ) {
        wp_send_json_error( [ 'message' => 'No file received.' ], 400 );
    }

    $max_size_bytes = 20 * 1024 * 1024; // 20 MB
    if ( $_FILES['file']['size'] > $max_size_bytes ) {
        wp_send_json_error( [ 'message' => 'File too large. Max 20 MB.' ], 400 );
    }

    // Rate limit: max 20 uploads per user per minute
    $rate_key   = 'rmp_file_rate_' . get_current_user_id();
    $rate_count = (int) get_transient( $rate_key );
    if ( $rate_count >= 20 ) {
        wp_send_json_error( [ 'message' => 'Too many uploads. Please wait.' ], 429 );
    }
    set_transient( $rate_key, $rate_count + 1, MINUTE_IN_SECONDS );

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $attachment_id = media_handle_upload( 'file', 0 );

    if ( is_wp_error( $attachment_id ) ) {
        wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ], 500 );
    }

    $url      = wp_get_attachment_url( $attachment_id );
    $filename = basename( get_attached_file( $attachment_id ) );

    wp_send_json_success( [
        'id'       => $attachment_id,
        'url'      => $url,
        'filename' => $filename,
    ] );
}

public static function render_withdrawals() {
    self::load_template( 'my-withdrawals', [] );
}

public static function ajax_get_withdrawals() {
    check_ajax_referer( 'wp_rest', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Unauthorized.' ], 401 );
    }

    $user_id = get_current_user_id();

    $posts = get_posts( [
        'post_type'      => RMP_Withdraw::POST_TYPE,
        'post_status'    => [ 'rmp_wd_pending', 'rmp_wd_approved', 'rmp_wd_rejected' ],
        'author'         => $user_id,
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ] );

    $items = array_map( function( $post ) {
        $meta = RMP_Withdraw::get_meta( $post->ID );
        return [
            'id'     => $post->ID,
            'amount' => (float) $meta['amount'],
            'status' => $post->post_status,
            'date'   => $post->post_date,
        ];
    }, $posts );

    wp_send_json_success( $items );
}

public static function ajax_get_point_history() {
    check_ajax_referer( 'wp_rest', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Unauthorized.' ], 401 );
    }

    $user_id = get_current_user_id();

    // Read from rmc_balance_log (stored by balance.php on every debit/credit)
    $log = get_user_meta( $user_id, 'rmc_balance_log', true );
    $log = is_array( $log ) ? array_reverse( $log ) : []; // newest first

    $items = [];
    foreach ( $log as $entry ) {
        $delta = (float) ( $entry['delta'] ?? 0 );
        if ( $delta == 0 ) continue;

        $items[] = [
            'type'   => $delta > 0 ? 'credit' : 'debit',
            'points' => abs( $delta ),
            'after'  => (float) ( $entry['after'] ?? 0 ),
            'label'  => (string) ( $entry['note'] ?? '' ),
            'date'   => isset( $entry['time'] ) ? date( 'Y-m-d H:i', (int) $entry['time'] ) : '',
        ];
    }

    wp_send_json_success( $items );
}

}



