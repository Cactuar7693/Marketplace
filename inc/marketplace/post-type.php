<?php
/**
 * RMP_Post_Type
 *
 * Statuses:
 *   rmp_pending  – awaiting admin review
 *   rmp_approved – approved, WC product created
 *   rmp_rejected – declined by admin
 */

defined( 'ABSPATH' ) || exit;

class RMP_Post_Type {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_post_type' ] );
		add_action( 'init', [ __CLASS__, 'register_post_statuses' ] );
	}

	public static function register_post_type() {
		register_post_type( 'rmp_submission', [
			'labels' => [
				'name'          => __( 'Product Submissions', 'rm-plugin' ),
				'singular_name' => __( 'Product Submission',  'rm-plugin' ),
				'menu_name'     => __( 'Submissions',         'rm-plugin' ),
				'all_items'     => __( 'All Submissions',     'rm-plugin' ),
				'edit_item'     => __( 'Edit Submission',     'rm-plugin' ),
				'search_items'  => __( 'Search Submissions',  'rm-plugin' ),
				'not_found'     => __( 'No submissions found.', 'rm-plugin' ),
			],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => false,
			'capability_type' => 'post',
			'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
			'map_meta_cap'    => true,
			'supports'        => [ 'title', 'editor', 'thumbnail', 'author' ],
			'has_archive'     => false,
			'rewrite'         => false,
			'show_in_rest'    => false,
		] );
	}

	public static function register_post_statuses() {
		$statuses = [
			'rmp_pending'  => __( 'Pending Review', 'rm-plugin' ),
			'rmp_approved' => __( 'Approved',       'rm-plugin' ),
			'rmp_rejected' => __( 'Rejected',       'rm-plugin' ),
		];

		foreach ( $statuses as $status => $label ) {
			register_post_status( $status, [
				'label'                     => $label,
				'public'                    => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( $label . ' <span class="count">(%s)</span>', $label . ' <span class="count">(%s)</span>', 'rm-plugin' ),
			] );
		}
	}

	// Meta helpers

	public static function save_meta( int $post_id, array $data ) {
		$map = [
			'price'         => 'rmp_price',
			'category_id'   => 'rmp_category_id',
			'image_id'      => 'rmp_image_id',
			'reject_reason' => 'rmp_reject_reason',
			'wc_product_id' => 'rmp_wc_product_id',
			'file_ids'      => 'rmp_file_ids',   
		];
		foreach ( $map as $key => $meta_key ) {
			if ( array_key_exists( $key, $data ) ) {
				update_post_meta( $post_id, $meta_key, $data[ $key ] );
			}
		}
	}

	public static function get_meta( int $post_id ) : array {
		$file_ids_raw = get_post_meta( $post_id, 'rmp_file_ids', true );
		return [
			'price'         => get_post_meta( $post_id, 'rmp_price',         true ),
			'category_id'   => get_post_meta( $post_id, 'rmp_category_id',   true ),
			'image_id'      => get_post_meta( $post_id, 'rmp_image_id',      true ),
			'reject_reason' => get_post_meta( $post_id, 'rmp_reject_reason', true ),
			'wc_product_id' => get_post_meta( $post_id, 'rmp_wc_product_id', true ),
			'file_ids'      => is_array( $file_ids_raw ) ? $file_ids_raw : [], 
		];
	}
}