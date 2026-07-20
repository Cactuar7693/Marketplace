<?php
/**
 * Applied:
 *  1. Image upload — grants upload_files cap to all logged-in users (frontend + media AJAX)
 *  2. Submission view page — title link + full detail meta box with all fields
 *  3. Approve replaces Publish — submitdiv hidden, custom Review Actions sidebar box
 *  4. No trash — row actions stripped, replaced with our own Delete (via AJAX)
 *  5. Reject modal refresh race — page reload delayed 600ms after modal closes
 */

defined( 'ABSPATH' ) || exit;

class RMP_Admin {

	public static function init() {
		add_filter( 'user_has_cap',        [ __CLASS__, 'grant_upload_cap'     ], 10, 3 );
		add_filter( 'ajax_query_attachments_args', [ __CLASS__, 'filter_media_library' ] );
		add_action( 'admin_menu',          [ __CLASS__, 'add_menu'             ] );
		add_filter( 'manage_rmp_submission_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_rmp_submission_posts_custom_column', [ __CLASS__, 'column_content' ], 10, 2 );
		add_filter( 'manage_edit-rmp_submission_sortable_columns', [ __CLASS__, 'sortable' ] );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filter_ui'          ] );
		add_filter( 'parse_query',           [ __CLASS__, 'apply_filter'       ] );
		add_filter( 'post_row_actions',      [ __CLASS__, 'row_actions'        ], 10, 2 );
		add_action( 'add_meta_boxes',        [ __CLASS__, 'register_meta_boxes'] );
		add_action( 'admin_head',            [ __CLASS__, 'hide_publish_box'   ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue'            ] );
		add_action( 'wp_ajax_rmp_admin_action', [ __CLASS__, 'handle_ajax'     ] );
		add_action( 'admin_footer-post.php', [ __CLASS__, 'status_js_tweak'   ] );
		add_filter( 'wp_insert_post_data',   [ __CLASS__, 'block_direct_publish' ], 10, 2 );
		


	}


	// IMAGE UPLOAD + MEDIA LIBRARY SCOPING

	public static function grant_upload_cap( array $allcaps, array $cap, array $args ) : array {
		if ( ! is_user_logged_in() || ! in_array( 'upload_files', $cap, true ) ) {
			return $allcaps;
		}

		// image-upload AJAX action, not every frontend page request.
		if ( ! is_admin() ) {
			if ( defined( 'DOING_AJAX' ) && DOING_AJAX
				&& in_array( $_REQUEST['action'] ?? '', [ 'rmp_upload_image', 'rmp_upload_file' ], true ) ) {
				$allcaps['upload_files'] = true;
			}
			return $allcaps;
		}

		// Admin-side AJAX — only grant for the exact actions the media picker calls
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			$allowed_ajax = [
				'upload-attachment',   // actual file upload
				'query-attachments',   // browse library
				'get-attachment',      // load single attachment details
				'set-attachment-thumbnail',
				'media-create-image-subsizes',
				'rmp_upload_file',
			];
			if ( in_array( $_REQUEST['action'] ?? '', $allowed_ajax, true ) ) {
				$allcaps['upload_files'] = true;
			}
		}

		return $allcaps;
	}

	// Restrict media library query so non-admins only see their own uploads.
	// Fires on every wp_ajax_query-attachments request.
	public static function filter_media_library( array $query ) : array {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return $query; // admins see everything
		}
		// Force the query to return only the current user's attachments
		$query['author'] = get_current_user_id();
		return $query;
	}

	// MENU 

	public static function add_menu() {
		$pending = (int) ( wp_count_posts( 'rmp_submission' )->rmp_pending ?? 0 );
		$label   = __( 'Submissions', 'rm-plugin' );
		if ( $pending ) {
			$label .= ' <span class="awaiting-mod">' . $pending . '</span>';
		}
		add_submenu_page(
			'woocommerce',
			__( 'Product Submissions', 'rm-plugin' ),
			$label,
			'manage_woocommerce',
			'edit.php?post_type=rmp_submission'
		);
	}

	// LIST TABLE COLUMNS

	public static function columns( array $cols ) : array {
		return [
			'cb'          => $cols['cb'],
			'title'       => __( 'Product Name', 'rm-plugin' ),
			'rmp_author'  => __( 'Submitted By', 'rm-plugin' ),
			'rmp_price'   => __( 'Price',         'rm-plugin' ),
			'rmp_cat'     => __( 'Category',      'rm-plugin' ),
			'rmp_status'  => __( 'Status',        'rm-plugin' ),
			'rmp_image'   => __( 'Image',         'rm-plugin' ),
			'date'        => __( 'Date',          'rm-plugin' ),
			'rmp_actions' => __( 'Actions',       'rm-plugin' ),
		];
	}

	public static function column_content( string $col, int $id ) {
		$post = get_post( $id );
		$meta = RMP_Post_Type::get_meta( $id );

		switch ( $col ) {
			case 'rmp_author':
				$u = get_userdata( (int) $post->post_author );
				echo $u ? esc_html( $u->display_name ) . '<br><small>' . esc_html( $u->user_email ) . '</small>' : '—';
				break;

			case 'rmp_price':
				echo $meta['price'] ? wc_price( $meta['price'] ) : '—'; // phpcs:ignore
				break;

			case 'rmp_cat':
				if ( $meta['category_id'] ) {
					$t = get_term( (int) $meta['category_id'], 'product_cat' );
					echo ( $t && ! is_wp_error( $t ) ) ? esc_html( $t->name ) : '—';
				} else { echo '—'; }
				break;

			case 'rmp_status':
				$map = [
					'rmp_pending'  => [ __( 'Pending Review', 'rm-plugin' ), '#f0ad4e' ],
					'rmp_approved' => [ __( 'Approved',       'rm-plugin' ), '#5cb85c' ],
					'rmp_rejected' => [ __( 'Rejected',       'rm-plugin' ), '#d9534f' ],
				];
				[ $lbl, $clr ] = $map[ $post->post_status ] ?? [ $post->post_status, '#999' ];
				printf( '<span style="background:%s;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">%s</span>',
					esc_attr( $clr ), esc_html( $lbl ) );
				if ( $post->post_status === 'rmp_rejected' && $meta['reject_reason'] ) {
					echo '<br><small style="color:#888">' . esc_html( $meta['reject_reason'] ) . '</small>';
				}
				break;

			case 'rmp_image':
				echo $meta['image_id'] ? wp_get_attachment_image( (int) $meta['image_id'], [ 60, 60 ] ) : '—'; // phpcs:ignore
				break;

			case 'rmp_actions':
				$s        = $post->post_status;
				$view_url = get_edit_post_link( $post->ID );
				echo '<a href="' . esc_url( $view_url ) . '" class="button small" style="margin-bottom:5px;display:inline-block">'
					. esc_html__( 'View', 'rm-plugin' ) . '</a><br>';
				if ( in_array( $s, [ 'rmp_pending', 'rmp_rejected' ], true ) ) {
					printf( '<button class="button button-primary small rmp-approve-btn" data-id="%d" style="margin-right:4px">%s</button>',
						$id, esc_html__( 'Approve', 'rm-plugin' ) );
				}
				if ( in_array( $s, [ 'rmp_rejected', 'rmp_approved' ], true ) ) {
					printf( '<button type="button" class="button small rmp-row-delete" data-id="%d" style="color:#a00">%s</button>',
						$id, esc_html__( 'Delete', 'rm-plugin' ) );
				}
				if ( $s === 'rmp_pending' ) {
					printf( '<button type="button" class="button small rmp-reject-btn" data-id="%d">%s</button>',
						$id, esc_html__( 'Reject', 'rm-plugin' ) );
				}
				if ( $s === 'rmp_approved' && $meta['wc_product_id'] ) {
					printf( ' <a href="%s" class="button small" target="_blank">%s</a>',
						esc_url( get_edit_post_link( $meta['wc_product_id'] ) ),
						esc_html__( 'Product', 'rm-plugin' ) );
				}
				break;
		}
	}

	public static function sortable( array $c ) : array {
		$c['rmp_status'] = 'post_status';
		$c['date']       = 'date';
		return $c;
	}

	// STATUS FILTER

	public static function filter_ui( string $post_type ) {
		if ( $post_type !== 'rmp_submission' ) return;
		$cur  = $_GET['rmp_status'] ?? '';
		$opts = [
			''             => __( 'All Statuses',   'rm-plugin' ),
			'rmp_pending'  => __( 'Pending Review', 'rm-plugin' ),
			'rmp_approved' => __( 'Approved',       'rm-plugin' ),
			'rmp_rejected' => __( 'Rejected',       'rm-plugin' ),
		];
		echo '<select name="rmp_status">';
		foreach ( $opts as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $cur, $v, false ), esc_html( $l ) );
		}
		echo '</select>';
	}

	public static function apply_filter( WP_Query $q ) {
		global $pagenow;
		if ( is_admin() && $pagenow === 'edit.php'
			&& ( $_GET['post_type'] ?? '' ) === 'rmp_submission'
			&& ! empty( $_GET['rmp_status'] ) ) {
			$q->set( 'post_status', sanitize_text_field( $_GET['rmp_status'] ) );
		}
	}

	// ROW ACTIONS — strip trash, add our own Delete

	public static function row_actions( array $actions, WP_Post $post ) : array {
		if ( $post->post_type !== 'rmp_submission' ) return $actions;
		$clean = [];
		$clean['rmp_view'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'View', 'rm-plugin' ) . '</a>';
		if ( in_array( $post->post_status, [ 'rmp_rejected', 'rmp_approved' ], true ) ) {
			$clean['rmp_delete'] = '<a href="#" class="rmp-row-delete" data-id="' . (int) $post->ID . '" style="color:#a00">'
				. esc_html__( 'Delete', 'rm-plugin' ) . '</a>';
		}
		return $clean;
	}

	// META BOXES

	public static function register_meta_boxes() {
		add_meta_box( 'rmp_detail', __( 'Submission Details', 'rm-plugin' ),
			[ __CLASS__, 'render_detail_box' ], 'rmp_submission', 'normal', 'high' );
		add_meta_box( 'rmp_review_actions', __( 'Review Actions', 'rm-plugin' ),
			[ __CLASS__, 'render_actions_box' ], 'rmp_submission', 'side', 'high' );
		add_meta_box( 'rmp_submission_info', __( 'Marketplace Submission', 'rm-plugin' ),
			[ __CLASS__, 'render_product_meta_box' ], 'product', 'side' );
	}

	// Hide default Publish box so admin cannot accidentally publish
	public static function hide_publish_box() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'rmp_submission' ) return;
		echo '<style>#submitdiv, .edit-post-status { display:none !important; }</style>';
	}

	// Block direct publish via any other route
	public static function block_direct_publish( array $data, array $postarr ) : array {
		if ( $data['post_type'] === 'rmp_submission' && $data['post_status'] === 'publish' ) {
			$prev = get_post_status( $postarr['ID'] ?? 0 );
			$data['post_status'] = in_array( $prev, [ 'rmp_pending', 'rmp_approved', 'rmp_rejected' ], true )
				? $prev : 'rmp_pending';
		}
		return $data;
	}

	public static function render_detail_box( WP_Post $post ) {
		$meta     = RMP_Post_Type::get_meta( $post->ID );
		$user     = get_userdata( (int) $post->post_author );
		$cat_name = '—';
		if ( $meta['category_id'] ) {
			$t = get_term( (int) $meta['category_id'], 'product_cat' );
			if ( $t && ! is_wp_error( $t ) ) $cat_name = $t->name;
		}
		$img_html = $meta['image_id']
			? wp_get_attachment_image( (int) $meta['image_id'], 'medium' )
			: '<em>' . esc_html__( 'No image provided', 'rm-plugin' ) . '</em>';
		$s_map = [
			'rmp_pending'  => [ __( 'Pending Review', 'rm-plugin' ), '#f0ad4e' ],
			'rmp_approved' => [ __( 'Approved',       'rm-plugin' ), '#5cb85c' ],
			'rmp_rejected' => [ __( 'Rejected',       'rm-plugin' ), '#d9534f' ],
		];
		[ $s_lbl, $s_clr ] = $s_map[ $post->post_status ] ?? [ $post->post_status, '#999' ];
		?>
		<style>
			#rmp_detail table { width:100%; border-collapse:collapse; }
			#rmp_detail th    { width:160px; text-align:left; padding:8px 12px; background:#f9f9f9; font-weight:600; border-bottom:1px solid #eee; vertical-align:top; }
			#rmp_detail td    { padding:8px 12px; border-bottom:1px solid #eee; vertical-align:top; }
		</style>
		<table>
			<tr><th><?php esc_html_e( 'Status', 'rm-plugin' ); ?></th>
				<td>
					<span style="background:<?php echo esc_attr( $s_clr ); ?>;color:#fff;padding:3px 10px;border-radius:3px;font-weight:600">
						<?php echo esc_html( $s_lbl ); ?>
					</span>
					<?php if ( $post->post_status === 'rmp_rejected' && $meta['reject_reason'] ) : ?>
						<br><span style="color:#888;margin-top:4px;display:block"><?php echo esc_html( $meta['reject_reason'] ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr><th><?php esc_html_e( 'Submitted By', 'rm-plugin' ); ?></th>
				<td>
					<?php if ( $user ) : ?>
						<?php echo esc_html( $user->display_name ); ?> &lt;<?php echo esc_html( $user->user_email ); ?>&gt;
						<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user->ID ) ); ?>"
						   style="margin-left:8px"><?php esc_html_e( 'View User', 'rm-plugin' ); ?></a>
					<?php else : ?>—<?php endif; ?>
				</td>
			</tr>
			<tr><th><?php esc_html_e( 'Submitted On', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( get_the_date( 'd M Y  H:i', $post ) ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Product Name', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( $post->post_title ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Price', 'rm-plugin' ); ?></th>
				<td><?php echo $meta['price'] ? wc_price( $meta['price'] ) : '—'; // phpcs:ignore ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Category', 'rm-plugin' ); ?></th>
				<td><?php echo esc_html( $cat_name ); ?></td>
			</tr>
			<tr><th><?php esc_html_e( 'Description', 'rm-plugin' ); ?></th>
				<td><div style="white-space:pre-wrap"><?php echo wp_kses_post( $post->post_content ); ?></div></td>
			</tr>
			<tr><th><?php esc_html_e( 'Image', 'rm-plugin' ); ?></th>
				<td><?php echo $img_html; // phpcs:ignore ?></td>
			</tr>
			<?php if ( get_option( 'rm_product_files_enabled', false ) && ! empty( $meta['file_ids'] ) ) : ?>
			<tr><th><?php esc_html_e( 'Files', 'rm-plugin' ); ?></th>
				<td>
					<?php foreach ( $meta['file_ids'] as $fid ) :
						$fid   = (int) $fid;
						$url   = wp_get_attachment_url( $fid );
						$fname = basename( get_attached_file( $fid ) );
						if ( $url ) : ?>
						<div style="margin-bottom:4px;">
							<a href="<?php echo esc_url( $url ); ?>" target="_blank">
								📎 <?php echo esc_html( $fname ); ?>
							</a>
						</div>
					<?php endif; endforeach; ?>
				</td>
			</tr>
			<?php endif; ?>
			<?php if ( $post->post_status === 'rmp_approved' && $meta['wc_product_id'] ) : ?>
			<tr><th><?php esc_html_e( 'WC Product', 'rm-plugin' ); ?></th>
				<td>
					<a href="<?php echo esc_url( get_edit_post_link( $meta['wc_product_id'] ) ); ?>">
						#<?php echo (int) $meta['wc_product_id']; ?> — <?php echo esc_html( get_the_title( $meta['wc_product_id'] ) ); ?>
					</a>
					&nbsp;
					<a href="<?php echo esc_url( get_permalink( $meta['wc_product_id'] ) ); ?>" target="_blank">
						(<?php esc_html_e( 'View live', 'rm-plugin' ); ?>)
					</a>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	public static function render_actions_box( WP_Post $post ) {
		$status = $post->post_status;
		$meta   = RMP_Post_Type::get_meta( $post->ID );
		?>
		<div id="rmp-action-box">
			<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=rmp_submission' ) ); ?>">
				← <?php esc_html_e( 'All submissions', 'rm-plugin' ); ?>
			</a></p>

			<?php if ( in_array( $status, [ 'rmp_pending', 'rmp_rejected' ], true ) ) : ?>
				<p>
					<button type="button" class="button button-primary rmp-approve-btn"
					        data-id="<?php echo (int) $post->ID; ?>" style="width:100%;margin-bottom:8px">
						✅ <?php esc_html_e( 'Approve & Publish', 'rm-plugin' ); ?>
					</button>
				</p>
			<?php endif; ?>

			<?php if ( $status === 'rmp_pending' ) : ?>
				<p>
					<button type="button" class="button rmp-reject-btn"
					        data-id="<?php echo (int) $post->ID; ?>" style="width:100%;margin-bottom:8px">
						❌ <?php esc_html_e( 'Reject', 'rm-plugin' ); ?>
					</button>
				</p>
			<?php endif; ?>

			<?php if ( $status === 'rmp_approved' ) : ?>
				<p style="color:#5cb85c;font-weight:600">✅ <?php esc_html_e( 'Approved', 'rm-plugin' ); ?></p>
				<?php if ( $meta['wc_product_id'] ) : ?>
					<p>
						<a href="<?php echo esc_url( get_edit_post_link( $meta['wc_product_id'] ) ); ?>" class="button" style="width:100%;text-align:center;box-sizing:border-box">
							<?php esc_html_e( 'Edit WC Product', 'rm-plugin' ); ?>
						</a>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $status === 'rmp_rejected' ) : ?>
				<p style="color:#d9534f;font-weight:600">❌ <?php esc_html_e( 'Rejected', 'rm-plugin' ); ?></p>
				<?php if ( $meta['reject_reason'] ) : ?>
					<p><strong><?php esc_html_e( 'Reason:', 'rm-plugin' ); ?></strong><br>
					<?php echo esc_html( $meta['reject_reason'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function render_product_meta_box( WP_Post $post ) {
		$subs = get_posts( [
			'post_type' => 'rmp_submission', 'post_status' => 'rmp_approved',
			'posts_per_page' => 1, 'meta_key' => 'rmp_wc_product_id', 'meta_value' => $post->ID,
		] );
		if ( empty( $subs ) ) {
			echo '<p>' . esc_html__( 'Not created via a marketplace submission.', 'rm-plugin' ) . '</p>';
			return;
		}
		$sub  = $subs[0];
		$user = get_userdata( (int) $sub->post_author );
		printf( '<p><strong>%s</strong> %s</p><p><strong>%s</strong> %s</p><p><a href="%s">%s</a></p>',
			esc_html__( 'Submitted by:', 'rm-plugin' ),
			esc_html( $user ? $user->display_name . ' (' . $user->user_email . ')' : '—' ),
			esc_html__( 'Submitted on:', 'rm-plugin' ),
			esc_html( get_the_date( '', $sub ) ),
			esc_url( get_edit_post_link( $sub->ID ) ),
			esc_html__( 'View Original Submission', 'rm-plugin' )
		);
	}

	// ASSETS

	public static function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'rmp_submission' ) return;
		wp_enqueue_style(  'rmp-admin', RM_URL . 'assets/css/rmp-admin.css', [], RM_VERSION );
		wp_enqueue_script( 'rmp-admin', RM_URL . 'assets/js/rmp-admin.js', [ 'jquery' ], RM_VERSION, true );
		wp_localize_script( 'rmp-admin', 'rmpAdmin', [
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'rmp_admin_action' ),
			'listUrl'        => admin_url( 'edit.php?post_type=rmp_submission' ),
			'confirmApprove' => __( 'Approve this submission and publish it as a live product?', 'rm-plugin' ),
			'confirmDelete'  => __( 'Permanently delete this submission? This cannot be undone.', 'rm-plugin' ),
			'rejectTitle'    => __( 'Reject Submission',  'rm-plugin' ),
			'rejectLabel'    => __( 'Reason (optional):', 'rm-plugin' ),
			'rejectBtn'      => __( 'Confirm Reject',     'rm-plugin' ),
			'cancelBtn'      => __( 'Cancel',             'rm-plugin' ),
			'isSingleView'   => ( $screen->base === 'post' ) ? '1' : '0',
			// Labels used when rebuilding row cells in-place (no reload)
			'labelView'      => __( 'View',    'rm-plugin' ),
			'labelApprove'   => __( 'Approve', 'rm-plugin' ),
			'labelReject'    => __( 'Reject',  'rm-plugin' ),
			'statusLabels'   => [
				'rmp_pending'  => __( 'Pending Review', 'rm-plugin' ),
				'rmp_approved' => __( 'Approved',       'rm-plugin' ),
				'rmp_rejected' => __( 'Rejected',       'rm-plugin' ),
			],
		] );
	}

	// AJAX 

	public static function handle_ajax() {
		check_ajax_referer( 'rmp_admin_action', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
		}

		$rmp_action = sanitize_text_field( $_POST['rmp_action']    ?? '' );
		$id         = absint( $_POST['submission_id'] ?? 0 );
		if ( ! $id ) wp_send_json_error( [ 'message' => 'Invalid ID.' ], 400 );

		// Direct delete — no REST round-trip
		if ( $rmp_action === 'delete' ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_type !== 'rmp_submission' ) {
				wp_send_json_error( [ 'message' => 'Not found.' ], 404 );
			}
			wp_delete_post( $id, true );
			wp_send_json_success( [ 'deleted' => true ] );
		}

		if ( ! in_array( $rmp_action, [ 'approve', 'reject' ], true ) ) {
			wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
		}

		$body = ( $rmp_action === 'reject' )
			? wp_json_encode( [ 'reason' => sanitize_textarea_field( $_POST['reason'] ?? '' ) ] )
			: null;

		// SECURITY FIX #2: Call the REST handler directly instead of a loopback HTTP request.
		// This eliminates both the sslverify risk and the internal error message leak.
		$request = new WP_REST_Request( 'POST', '/wc/v3/rmp/submissions/' . $id . '/' . $rmp_action );
		if ( $body ) {
			$request->set_body( $body );
			$request->set_header( 'Content-Type', 'application/json' );
		}
		$rest_response = rest_do_request( $request );
		$response_data = rest_get_server()->response_to_data( $rest_response, false );

		if ( $rest_response->is_error() ) {
			// SECURITY FIX #6: Log full error server-side, return generic message to client.
			error_log( 'RMP admin action error: ' . wp_json_encode( $response_data ) );
			wp_send_json_error( [ 'message' => __( 'An error occurred. Please try again.', 'rm-plugin' ) ], 500 );
		}

		wp_send_json_success( $response_data );
	}

	// STATUS DROPDOWN FIX 

	public static function status_js_tweak() {
		global $post;
		if ( ! $post || $post->post_type !== 'rmp_submission' ) return;
		$labels  = [
			'rmp_pending'  => __( 'Pending Review', 'rm-plugin' ),
			'rmp_approved' => __( 'Approved',       'rm-plugin' ),
			'rmp_rejected' => __( 'Rejected',       'rm-plugin' ),
		];
		$current = $post->post_status;
		?>
		<script>
		jQuery(function($){
			var sel = $('#post_status');
			<?php foreach ( $labels as $v => $l ) : ?>
			sel.append('<option value="<?php echo esc_js( $v ); ?>"><?php echo esc_js( $l ); ?></option>');
			<?php endforeach; ?>
			sel.val('<?php echo esc_js( $current ); ?>');
			$('#display-post-status').text(<?php echo wp_json_encode( $labels ); ?>['<?php echo esc_js( $current ); ?>'] || '');
		});
		</script>
		<?php
	}
}