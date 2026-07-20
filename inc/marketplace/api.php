<?php
/**
 * Routes:
 *   POST   /wc/v3/rmp/submissions              create submission
 *   GET    /wc/v3/rmp/submissions              list own (or all for admin)
 *   GET    /wc/v3/rmp/submissions/<id>         single
 *   PATCH  /wc/v3/rmp/submissions/<id>         edit (pending only)
 *   DELETE /wc/v3/rmp/submissions/<id>         delete (pending/rejected)
 *   POST   /wc/v3/rmp/submissions/<id>/approve approve → publish WC product
 *   POST   /wc/v3/rmp/submissions/<id>/reject  reject with optional reason
 */

defined( 'ABSPATH' ) || exit;

class RMP_API {

	const NS   = 'wc/v3';
	const BASE = 'rmp/submissions';

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	public static function register_routes() {
		$ns = self::NS;
		$b  = self::BASE;

		register_rest_route( $ns, "/{$b}", [
			[ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [ __CLASS__, 'create' ],      'permission_callback' => [ __CLASS__, 'logged_in' ], 'args' => self::args() ],
			[ 'methods' => WP_REST_Server::READABLE,  'callback' => [ __CLASS__, 'list_items' ],  'permission_callback' => [ __CLASS__, 'logged_in' ] ],
		] );

		register_rest_route( $ns, "/{$b}/(?P<id>\d+)", [
			[ 'methods' => WP_REST_Server::READABLE,  'callback' => [ __CLASS__, 'get_item' ],    'permission_callback' => [ __CLASS__, 'owns_or_admin' ] ],
			[ 'methods' => WP_REST_Server::EDITABLE,  'callback' => [ __CLASS__, 'update' ],      'permission_callback' => [ __CLASS__, 'owns_or_admin' ], 'args' => self::args( false ) ],
			[ 'methods' => WP_REST_Server::DELETABLE, 'callback' => [ __CLASS__, 'delete_item' ], 'permission_callback' => [ __CLASS__, 'owns_or_admin' ] ],
		] );

		register_rest_route( $ns, "/{$b}/(?P<id>\d+)/approve", [
			[ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [ __CLASS__, 'approve' ], 'permission_callback' => [ __CLASS__, 'is_admin' ] ],
		] );

		register_rest_route( $ns, "/{$b}/(?P<id>\d+)/reject", [
			[ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [ __CLASS__, 'reject' ],  'permission_callback' => [ __CLASS__, 'is_admin' ],
			  'args' => [ 'reason' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ] ] ],
		] );
	}

	// Permissions

	public static function logged_in()  { return is_user_logged_in(); }
	public static function is_admin()   { return current_user_can( 'manage_woocommerce' ); }

	public static function owns_or_admin( WP_REST_Request $req ) {
		if ( current_user_can( 'manage_woocommerce' ) ) return true;
		$post = get_post( (int) $req['id'] );
		return $post && (int) $post->post_author === get_current_user_id();
	}

	// Handlers

	public static function create( WP_REST_Request $req ) {
		$err = self::validate_image_and_cat( $req );
		if ( is_wp_error( $err ) ) return $err;

		$post_id = wp_insert_post( [
			'post_title'   => sanitize_text_field( $req['name'] ),
			'post_content' => wp_kses_post( $req['description'] ),
			'post_status'  => 'rmp_pending',
			'post_type'    => 'rmp_submission',
			'post_author'  => get_current_user_id(),
		], true );

		if ( is_wp_error( $post_id ) ) return $post_id;

		$image_id = absint( $req['image_id'] );
		$file_ids = array_map( 'absint', (array) ( $req['file_ids'] ?? [] ) );

		RMP_Post_Type::save_meta( $post_id, [
			'price'       => wc_format_decimal( $req['price'] ),
			'category_id' => absint( $req['category_id'] ),
			'image_id'    => $image_id,
			'file_ids'    => $file_ids, 
		] );
		if ( $image_id ) set_post_thumbnail( $post_id, $image_id );

		return rest_ensure_response( self::prepare( get_post( $post_id ) ) );
	}

	public static function list_items( WP_REST_Request $req ) {
		$args = [
			'post_type'      => 'rmp_submission',
			'post_status'    => [ 'rmp_pending', 'rmp_approved', 'rmp_rejected' ],
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];
		$args['author'] = get_current_user_id();

		return rest_ensure_response( array_map( [ __CLASS__, 'prepare' ], get_posts( $args ) ) );
	}

	public static function get_item( WP_REST_Request $req ) {
		$post = self::get_submission( (int) $req['id'] );
		if ( is_wp_error( $post ) ) return $post;
		return rest_ensure_response( self::prepare( $post ) );
	}

	public static function update( WP_REST_Request $req ) {
		$post = self::get_submission( (int) $req['id'] );
		if ( is_wp_error( $post ) ) return $post;

		if ( ! current_user_can( 'manage_woocommerce' ) && $post->post_status !== 'rmp_pending' ) {
			return new WP_Error( 'not_editable', __( 'Only pending submissions can be edited.', 'rm-plugin' ), [ 'status' => 403 ] );
		}

		$update = [ 'ID' => $post->ID ];
		if ( isset( $req['name'] ) )        $update['post_title']   = sanitize_text_field( $req['name'] );
		if ( isset( $req['description'] ) ) $update['post_content'] = wp_kses_post( $req['description'] );
		wp_update_post( $update );

		$meta = [];
		if ( isset( $req['price'] ) )       $meta['price']       = wc_format_decimal( $req['price'] );
		if ( isset( $req['category_id'] ) ) {
			$cat = absint( $req['category_id'] );
			if ( ! term_exists( $cat, 'product_cat' ) ) {
				return new WP_Error( 'invalid_category', __( 'Invalid product category.', 'rm-plugin' ), [ 'status' => 400 ] );
			}
			$meta['category_id'] = $cat;
		}
		if ( isset( $req['image_id'] ) ) {
			$img = absint( $req['image_id'] );
			if ( $img && ! wp_attachment_is_image( $img ) ) {
				return new WP_Error( 'invalid_image', __( 'Invalid image ID.', 'rm-plugin' ), [ 'status' => 400 ] );
			}
			$meta['image_id'] = $img;
			set_post_thumbnail( $post->ID, $img );
		}
		if ( isset( $req['file_ids'] ) ) {
			$meta['file_ids'] = array_map( 'absint', (array) $req['file_ids'] );
		}
		if ( $meta ) RMP_Post_Type::save_meta( $post->ID, $meta );

		return rest_ensure_response( self::prepare( get_post( $post->ID ) ) );
	}

	public static function delete_item( WP_REST_Request $req ) {
		$post = self::get_submission( (int) $req['id'] );
		if ( is_wp_error( $post ) ) return $post;

		if ( ! current_user_can( 'manage_woocommerce' ) && $post->post_status === 'rmp_approved' ) {
			return new WP_Error( 'not_deletable', __( 'Approved submissions cannot be deleted.', 'rm-plugin' ), [ 'status' => 403 ] );
		}

		wp_delete_post( $post->ID, true );
		return rest_ensure_response( [ 'deleted' => true, 'id' => $post->ID ] );
	}

	public static function approve( WP_REST_Request $req ) {
		$post = self::get_submission( (int) $req['id'] );
		if ( is_wp_error( $post ) ) return $post;

		if ( $post->post_status === 'rmp_approved' ) {
			return new WP_Error( 'already_approved', __( 'Already approved.', 'rm-plugin' ), [ 'status' => 400 ] );
		}

		$meta       = RMP_Post_Type::get_meta( $post->ID );
		$product_id = self::create_wc_product( $post, $meta );
		if ( is_wp_error( $product_id ) ) return $product_id;

		wp_update_post( [ 'ID' => $post->ID, 'post_status' => 'rmp_approved' ] );
		RMP_Post_Type::save_meta( $post->ID, [ 'wc_product_id' => $product_id ] );

		// Credit the submitter's balance with the product price in Points.
		if ( ! empty( $meta['price'] ) ) {
			$points_to_add = (float) $meta['price'];
			$reason        = sprintf(
				/* translators: %s = product name */
				__( 'Product approved: %s', 'rm-plugin' ),
				$post->post_title
			);
			rmc_add_balance( (int) $post->post_author, $points_to_add, $reason );
		}

		$author = get_userdata( (int) $post->post_author );
		if ( $author ) RMP_Notifications::send_approved( $author, $post, $product_id );

		return rest_ensure_response( [ 'approved' => true, 'submission_id' => $post->ID, 'product_id' => $product_id ] );
	}

	public static function reject( WP_REST_Request $req ) {
		$post = self::get_submission( (int) $req['id'] );
		if ( is_wp_error( $post ) ) return $post;

		if ( $post->post_status === 'rmp_rejected' ) {
			return new WP_Error( 'already_rejected', __( 'Already rejected.', 'rm-plugin' ), [ 'status' => 400 ] );
		}

		$reason = sanitize_textarea_field( $req->get_param( 'reason' ) );
		wp_update_post( [ 'ID' => $post->ID, 'post_status' => 'rmp_rejected' ] );
		RMP_Post_Type::save_meta( $post->ID, [ 'reject_reason' => $reason ] );

		$author = get_userdata( (int) $post->post_author );
		if ( $author ) RMP_Notifications::send_rejected( $author, $post, $reason );

		return rest_ensure_response( [ 'rejected' => true, 'submission_id' => $post->ID ] );
	}

	// Helpers

	private static function get_submission( int $id ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'rmp_submission' ) {
			return new WP_Error( 'not_found', __( 'Submission not found.', 'rm-plugin' ), [ 'status' => 404 ] );
		}
		return $post;
	}

	private static function validate_image_and_cat( WP_REST_Request $req ) {
		$img = absint( $req['image_id'] ?? 0 );
		if ( $img && ! wp_attachment_is_image( $img ) ) {
			return new WP_Error( 'invalid_image', __( 'Invalid image attachment ID.', 'rm-plugin' ), [ 'status' => 400 ] );
		}
		$cat = absint( $req['category_id'] ?? 0 );
		if ( ! term_exists( $cat, 'product_cat' ) ) {
			return new WP_Error( 'invalid_category', __( 'Invalid product category.', 'rm-plugin' ), [ 'status' => 400 ] );
		}
		return true;
	}

	/**
	 * Create a published WC product owned by the configured marketplace admin.
	 */
	private static function create_wc_product( WP_Post $sub, array $meta ) {
		$owner_id = (int) get_option( 'rm_marketplace_owner_user_id', get_current_user_id() );

		$product = new WC_Product_Simple();
		$product->set_name( $sub->post_title );
		$product->set_description( $sub->post_content );
		$product->set_regular_price( $meta['price'] );
		$product->set_status( 'draft' );
		$product->set_catalog_visibility( 'visible' );

		if ( ! empty( $meta['image_id'] ) )    $product->set_image_id( (int) $meta['image_id'] );
		if ( ! empty( $meta['category_id'] ) ) $product->set_category_ids( [ (int) $meta['category_id'] ] );

		$product_id = $product->save();

		if ( ! $product_id ) {
			return new WP_Error( 'product_creation_failed', __( 'Could not create product.', 'rm-plugin' ) );
		}

		// Set product post_author to configured owner
		wp_update_post( [ 'ID' => $product_id, 'post_author' => $owner_id ] );

		return $product_id;
	}

	public static function prepare( WP_Post $post ) : array {
		$meta     = RMP_Post_Type::get_meta( $post->ID );
		$img_url  = $meta['image_id'] ? wp_get_attachment_url( (int) $meta['image_id'] ) : '';
		$cat_name = '';
		if ( $meta['category_id'] ) {
			$term     = get_term( (int) $meta['category_id'], 'product_cat' );
			$cat_name = ( $term && ! is_wp_error( $term ) ) ? $term->name : '';
		}
		return [
			'id'            => $post->ID,
			'name'          => $post->post_title,
			'description'   => $post->post_content,
			'status'        => $post->post_status,
			'price'         => $meta['price'],
			'category_id'   => (int) $meta['category_id'],
			'category_name' => $cat_name,
			'image_id'      => (int) $meta['image_id'],
			'image_url'     => $img_url,
			'reject_reason' => $meta['reject_reason'],
			'wc_product_id' => (int) $meta['wc_product_id'],
			'date'          => $post->post_date,
			'author_id'     => (int) $post->post_author,
			'file_ids'      => $meta['file_ids'], 
		];
	}

	private static function args( bool $required = true ) : array {
		return [
			'name'        => [ 'type' => 'string',  'required' => $required, 'sanitize_callback' => 'sanitize_text_field', 'minLength' => 2 ],
			'description' => [ 'type' => 'string',  'required' => $required, 'sanitize_callback' => 'wp_kses_post' ],
			'price'       => [ 'type' => 'number',  'required' => $required, 'minimum' => 0 ],
			'category_id' => [ 'type' => 'integer', 'required' => $required, 'minimum' => 1 ],
			'image_id'    => [ 'type' => 'integer', 'default'  => 0 ],
			'file_ids'    => [ 'type' => 'array',   'default'  => [], 'items' => [ 'type' => 'integer' ] ],
		];
	}
}
