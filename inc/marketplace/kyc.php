<?php
/**
 * KYC (Know Your Customer) — Document verification system.
 */

defined( 'ABSPATH' ) || exit;

// ─────────────────────────────────────────────────────────────────────────────
// Post type + statuses
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'init', 'rmc_kyc_register_post_type' );
function rmc_kyc_register_post_type() : void {
	register_post_type( 'rmc_document', [
		'labels' => [
			'name'               => __( 'KYC Documents',    'rm-plugin' ),
			'singular_name'      => __( 'KYC Document',     'rm-plugin' ),
			'menu_name'          => __( 'KYC Documents',    'rm-plugin' ),
			'all_items'          => __( 'All Documents',    'rm-plugin' ),
			'add_new_item'       => __( 'Add Document',     'rm-plugin' ),
			'not_found'          => __( 'No documents found.', 'rm-plugin' ),
			'not_found_in_trash' => __( 'No documents in trash.', 'rm-plugin' ),
		],
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => false, // we add it under our own menu
		'capability_type' => 'post',
		'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
		'map_meta_cap'    => true,
		'supports'        => [ 'author' ],
		'has_archive'     => false,
		'rewrite'         => false,
		'show_in_rest'    => false,
	] );

	$statuses = [
		'rmc_doc_pending'  => __( 'Pending',  'rm-plugin' ),
		'rmc_doc_approved' => __( 'Approved', 'rm-plugin' ),
		'rmc_doc_rejected' => __( 'Rejected', 'rm-plugin' ),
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

// ─────────────────────────────────────────────────────────────────────────────
// Admin menu
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'admin_menu', 'rmc_kyc_admin_menu' );
function rmc_kyc_admin_menu() : void {
	$pending = (int) ( wp_count_posts( 'rmc_document' )->rmc_doc_pending ?? 0 );
	$label   = __( 'KYC Documents', 'rm-plugin' );
	if ( $pending ) {
		$label .= ' <span class="awaiting-mod">' . $pending . '</span>';
	}
	add_submenu_page(
		'rm-settings',
		__( 'KYC Documents', 'rm-plugin' ),
		$label,
		'manage_woocommerce',
		'edit.php?post_type=rmc_document'
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Admin columns
// ─────────────────────────────────────────────────────────────────────────────

add_filter( 'manage_rmc_document_posts_columns', 'rmc_kyc_columns' );
function rmc_kyc_columns( array $cols ) : array {
	return [
		'cb'              => $cols['cb'],
		'rmc_doc_user'    => __( 'User',          'rm-plugin' ),
		'rmc_doc_type'    => __( 'Document Type',  'rm-plugin' ),
		'rmc_doc_name'    => __( 'Full Name',      'rm-plugin' ),
		'rmc_doc_status'  => __( 'Status',         'rm-plugin' ),
		'date'            => __( 'Date',            'rm-plugin' ),
		'rmc_doc_actions' => __( 'Actions',         'rm-plugin' ),
	];
}

add_action( 'manage_rmc_document_posts_custom_column', 'rmc_kyc_column_content', 10, 2 );
function rmc_kyc_column_content( string $col, int $id ) : void {
	$post = get_post( $id );
	switch ( $col ) {
		case 'rmc_doc_user':
			$u = get_userdata( (int) $post->post_author );
			echo $u
				? esc_html( $u->display_name ) . '<br><small>' . esc_html( $u->user_email ) . '</small>'
				: '—';
			break;
		case 'rmc_doc_type':
			$types   = rmc_kyc_document_types();
			$type_key = get_post_meta( $id, '_document_type', true );
			echo esc_html( $types[ $type_key ] ?? $type_key );
			break;
		case 'rmc_doc_name':
			$fn = get_post_meta( $id, '_document_firstname', true );
			$ln = get_post_meta( $id, '_document_lastname',  true );
			echo esc_html( trim( $fn . ' ' . $ln ) ?: '—' );
			break;
		case 'rmc_doc_status':
			$map = [
				'rmc_doc_pending'  => [ __( 'Pending',  'rm-plugin' ), '#f0ad4e' ],
				'rmc_doc_approved' => [ __( 'Approved', 'rm-plugin' ), '#5cb85c' ],
				'rmc_doc_rejected' => [ __( 'Rejected', 'rm-plugin' ), '#d9534f' ],
			];
			[ $lbl, $clr ] = $map[ $post->post_status ] ?? [ $post->post_status, '#999' ];
			printf(
				'<span style="background:%s;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">%s</span>',
				esc_attr( $clr ), esc_html( $lbl )
			);
			$reject_reason = get_post_meta( $id, '_doc_reject_reason', true );
			if ( $post->post_status === 'rmc_doc_rejected' && $reject_reason ) {
				echo '<br><small style="color:#888">' . esc_html( $reject_reason ) . '</small>';
			}
			break;

		case 'rmc_doc_actions':
			$s = $post->post_status;
			printf(
				'<a href="%s" class="button button-small" style="margin-bottom:4px;display:inline-block">%s</a><br>',
				esc_url( get_edit_post_link( $id ) ),
				esc_html__( 'View', 'rm-plugin' )
			);
			if ( $s === 'rmc_doc_pending' ) {
				printf(
					'<button class="button button-primary button-small rmc-kyc-approve-btn" data-id="%d" style="margin-right:4px;margin-bottom:4px">%s</button>',
					$id, esc_html__( 'Approve', 'rm-plugin' )
				);
				printf(
					'<button class="button button-small rmc-kyc-reject-btn" data-id="%d" style="margin-bottom:4px">%s</button>',
					$id, esc_html__( 'Reject', 'rm-plugin' )
				);
				printf(
					'<br><button class="button button-small rmc-kyc-delete-btn" data-id="%d" style="color:#a00">%s</button>',
					$id, esc_html__( 'Delete', 'rm-plugin' )
				);
			} elseif ( $s === 'rmc_doc_approved' || $s === 'rmc_doc_rejected' ) {
				printf(
					'<button class="button button-small rmc-kyc-delete-btn" data-id="%d" style="color:#a00">%s</button>',
					$id, esc_html__( 'Delete', 'rm-plugin' )
				);
			}
			break;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Block direct publish; keep status within our set
// ─────────────────────────────────────────────────────────────────────────────

add_filter( 'wp_insert_post_data', 'rmc_kyc_force_status', 20, 2 );
function rmc_kyc_force_status( array $data, array $postarr ) : array {
	if ( $data['post_type'] !== 'rmc_document' ) return $data;
	$valid = [ 'rmc_doc_pending', 'rmc_doc_approved', 'rmc_doc_rejected', 'trash' ];
	$status = $postarr['post_status'] ?? $data['post_status'];
	$data['post_status'] = in_array( $status, $valid, true ) ? $status : 'rmc_doc_pending';
	return $data;
}

// Add our statuses to the admin status dropdown
add_action( 'admin_footer-post.php', 'rmc_kyc_append_statuses' );
function rmc_kyc_append_statuses() : void {
	global $post;
	if ( ! $post || $post->post_type !== 'rmc_document' ) return;
	$current = $post->post_status;
	$statuses = [
		'rmc_doc_pending'  => __( 'Pending',  'rm-plugin' ),
		'rmc_doc_approved' => __( 'Approved', 'rm-plugin' ),
		'rmc_doc_rejected' => __( 'Rejected', 'rm-plugin' ),
	];
	echo '<script>';
	echo 'jQuery("select#post_status option[value=\'publish\'], select#post_status option[value=\'draft\']").remove();';
	foreach ( $statuses as $val => $lbl ) {
		$selected = $current === $val ? 'selected="selected"' : '';
		echo "jQuery('select#post_status').append('<option value=\"{$val}\" {$selected}>" . esc_js( $lbl ) . "</option>');";
	}
	echo "jQuery('#post-status-display').text('" . esc_js( $statuses[ $current ] ?? $current ) . "');";
	echo '</script>';
}

// ─────────────────────────────────────────────────────────────────────────────
// Admin: enqueue KYC admin script
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'admin_enqueue_scripts', 'rmc_kyc_admin_enqueue' );
function rmc_kyc_admin_enqueue() : void {
	$screen = get_current_screen();
	if ( ! $screen || $screen->post_type !== 'rmc_document' ) return;

	wp_enqueue_script( 'rmc-kyc-admin', RM_URL . 'assets/js/rmc-kyc-admin.js', [ 'jquery' ], RM_VERSION, true );
	wp_localize_script( 'rmc-kyc-admin', 'rmcKycAdmin', [
		'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
		'nonce'          => wp_create_nonce( 'rmc_kyc_action' ),
		'listUrl'        => admin_url( 'edit.php?post_type=rmc_document' ),
		'isSingleView'   => ( $screen->base === 'post' ) ? '1' : '0',
		'confirmApprove' => __( 'Approve this document and mark the user as verified?', 'rm-plugin' ),
		'confirmDelete'  => __( 'Permanently delete this document? This cannot be undone.', 'rm-plugin' ),
		'rejectTitle'    => __( 'Reject Document', 'rm-plugin' ),
		'rejectLabel'    => __( 'Reason (optional):', 'rm-plugin' ),
		'rejectBtn'      => __( 'Confirm Reject', 'rm-plugin' ),
		'cancelBtn'      => __( 'Cancel', 'rm-plugin' ),
		'labelApproved'  => __( 'Approved', 'rm-plugin' ),
		'labelRejected'  => __( 'Rejected', 'rm-plugin' ),
	] );
}

// ─────────────────────────────────────────────────────────────────────────────
// AJAX: admin approve / reject / delete document
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_rmc_kyc_action', 'rmc_kyc_ajax_admin_action' );
function rmc_kyc_ajax_admin_action() : void {
	check_ajax_referer( 'rmc_kyc_action', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'rm-plugin' ) ], 403 );
	}

	$action  = sanitize_text_field( $_POST['kyc_action'] ?? '' );
	$post_id = absint( $_POST['document_id'] ?? 0 );

	if ( ! $post_id ) {
		wp_send_json_error( [ 'message' => __( 'Invalid ID.', 'rm-plugin' ) ], 400 );
	}

	$post = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'rmc_document' ) {
		wp_send_json_error( [ 'message' => __( 'Document not found.', 'rm-plugin' ) ], 404 );
	}

	$user = get_userdata( (int) $post->post_author );

	if ( $action === 'approve' ) {
		if ( $post->post_status === 'rmc_doc_approved' ) {
			wp_send_json_error( [ 'message' => __( 'Already approved.', 'rm-plugin' ) ] );
		}
		wp_update_post( [ 'ID' => $post_id, 'post_status' => 'rmc_doc_approved' ] );
		update_user_meta( (int) $post->post_author, 'verified', 1 );
		if ( $user ) {
			RMP_Notifications::send_kyc_approved( $user, $post );
		}
		wp_send_json_success( [ 'status' => 'approved', 'id' => $post_id ] );

	} elseif ( $action === 'reject' ) {
		$reason = sanitize_textarea_field( $_POST['reason'] ?? '' );
		wp_update_post( [ 'ID' => $post_id, 'post_status' => 'rmc_doc_rejected' ] );
		update_post_meta( $post_id, '_doc_reject_reason', $reason );

		// Clear verified meta if no other approved doc for this user
		$other = get_posts( [
			'post_type'      => 'rmc_document',
			'post_status'    => 'rmc_doc_approved',
			'author'         => $post->post_author,
			'posts_per_page' => 1,
			'post__not_in'   => [ $post_id ],
			'fields'         => 'ids',
		] );
		if ( empty( $other ) ) {
			delete_user_meta( (int) $post->post_author, 'verified' );
		}

		if ( $user ) {
			RMP_Notifications::send_kyc_rejected( $user, $post, $reason );
		}
		wp_send_json_success( [ 'status' => 'rejected', 'id' => $post_id, 'reason' => $reason ] );

	} elseif ( $action === 'delete' ) {
		// Delete attached images
		foreach ( [ '_document_front', '_document_back' ] as $key ) {
			$att = get_post_meta( $post_id, $key, true );
			if ( $att ) wp_delete_attachment( $att, true );
		}
		wp_delete_post( $post_id, true );

		// Clear verified meta if no other approved docs
		$other = get_posts( [
			'post_type'      => 'rmc_document',
			'post_status'    => 'rmc_doc_approved',
			'author'         => $post->post_author,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		] );
		if ( empty( $other ) ) {
			delete_user_meta( (int) $post->post_author, 'verified' );
		}

		wp_send_json_success( [ 'status' => 'deleted', 'id' => $post_id ] );

	} else {
		wp_send_json_error( [ 'message' => __( 'Unknown action.', 'rm-plugin' ) ], 400 );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Meta box
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'add_meta_boxes', 'rmc_kyc_meta_boxes' );
function rmc_kyc_meta_boxes() : void {
	add_meta_box( 'rmc_kyc_detail', __( 'Document Details', 'rm-plugin' ),
		'rmc_kyc_render_meta_box', 'rmc_document', 'normal', 'high' );
}

function rmc_kyc_render_meta_box( WP_Post $post ) : void {
	wp_nonce_field( 'rmc_kyc_meta_box', 'rmc_kyc_meta_box_nonce' );

	$fields = [
		'_document_firstname' => get_post_meta( $post->ID, '_document_firstname', true ),
		'_document_lastname'  => get_post_meta( $post->ID, '_document_lastname',  true ),
		'_document_email'     => get_post_meta( $post->ID, '_document_email',     true ),
		'_document_phone'     => get_post_meta( $post->ID, '_document_phone',     true ),
		'_document_number'    => get_post_meta( $post->ID, '_document_number',    true ),
		'_document_country'   => get_post_meta( $post->ID, '_document_country',   true ),
		'_document_type'      => get_post_meta( $post->ID, '_document_type',      true ),
	];
	$front_id  = get_post_meta( $post->ID, '_document_front', true );
	$back_id   = get_post_meta( $post->ID, '_document_back',  true );
	$front_url = $front_id ? wp_get_attachment_url( $front_id ) : '';
	$back_url  = $back_id  ? wp_get_attachment_url( $back_id  ) : '';

	$countries = WC()->countries->get_countries();
	$types     = rmc_kyc_document_types();
	?>
	<style>#rmc_kyc_detail table{width:100%;border-collapse:collapse}
	#rmc_kyc_detail th{width:160px;text-align:left;padding:8px;background:#f9f9f9;font-weight:600;border-bottom:1px solid #eee;vertical-align:top}
	#rmc_kyc_detail td{padding:8px;border-bottom:1px solid #eee}</style>
	<table>
		<?php
		$simple = [
			'_document_firstname' => __( 'First Name', 'rm-plugin' ),
			'_document_lastname'  => __( 'Last Name',  'rm-plugin' ),
			'_document_email'     => __( 'Email',      'rm-plugin' ),
			'_document_phone'     => __( 'Phone',      'rm-plugin' ),
			'_document_number'    => __( 'Document №', 'rm-plugin' ),
		];
		foreach ( $simple as $key => $lbl ) : ?>
		<tr>
			<th><?php echo esc_html( $lbl ); ?></th>
			<td><input type="text" name="<?php echo esc_attr( ltrim( $key, '_' ) ); ?>"
			           value="<?php echo esc_attr( $fields[ $key ] ); ?>" style="width:100%;"></td>
		</tr>
		<?php endforeach; ?>
		<tr>
			<th><?php esc_html_e( 'Country', 'rm-plugin' ); ?></th>
			<td><select name="document_country" style="width:100%;">
				<?php foreach ( $countries as $code => $name ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $fields['_document_country'], $code ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Document Type', 'rm-plugin' ); ?></th>
			<td><select name="document_type" style="width:100%;">
				<?php foreach ( $types as $k => $v ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $fields['_document_type'], $k ); ?>><?php echo esc_html( $v ); ?></option>
				<?php endforeach; ?>
			</select></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Front Image', 'rm-plugin' ); ?></th>
			<td><?php if ( $front_url ) : ?><a href="<?php echo esc_url( $front_url ); ?>" target="_blank"><img src="<?php echo esc_url( $front_url ); ?>" style="max-width:200px;display:block;margin-bottom:6px;"></a><?php endif; ?>
			<small><?php echo $front_id ? esc_html( "Attachment #{$front_id}" ) : '—'; ?></small></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Back Image', 'rm-plugin' ); ?></th>
			<td><?php if ( $back_url ) : ?><a href="<?php echo esc_url( $back_url ); ?>" target="_blank"><img src="<?php echo esc_url( $back_url ); ?>" style="max-width:200px;display:block;margin-bottom:6px;"></a><?php endif; ?>
			<small><?php echo $back_id ? esc_html( "Attachment #{$back_id}" ) : '—'; ?></small></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'User', 'rm-plugin' ); ?></th>
			<td><?php
				$u = get_userdata( (int) $post->post_author );
				if ( $u ) {
					echo esc_html( $u->display_name ) . ' &lt;' . esc_html( $u->user_email ) . '&gt;';
					echo ' <a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $u->ID ) ) . '">' . esc_html__( 'Edit User', 'rm-plugin' ) . '</a>';
				}
			?></td>
		</tr>
	</table>
	<?php
}

add_action( 'save_post_rmc_document', 'rmc_kyc_save_meta' );
function rmc_kyc_save_meta( int $post_id ) : void {
	if ( ! isset( $_POST['rmc_kyc_meta_box_nonce'] )
		|| ! wp_verify_nonce( $_POST['rmc_kyc_meta_box_nonce'], 'rmc_kyc_meta_box' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| ! current_user_can( 'edit_post', $post_id )
	) return;

	$map = [
		'document_firstname' => '_document_firstname',
		'document_lastname'  => '_document_lastname',
		'document_email'     => '_document_email',
		'document_phone'     => '_document_phone',
		'document_number'    => '_document_number',
		'document_country'   => '_document_country',
		'document_type'      => '_document_type',
	];
	foreach ( $map as $post_key => $meta_key ) {
		if ( isset( $_POST[ $post_key ] ) ) {
			update_post_meta( $post_id, $meta_key, sanitize_text_field( $_POST[ $post_key ] ) );
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Approval → set verified user meta; rejection / delete → clear it
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'transition_post_status', 'rmc_kyc_handle_status_transition', 10, 3 );
function rmc_kyc_handle_status_transition( string $new, string $old, WP_Post $post ) : void {
	if ( $post->post_type !== 'rmc_document' ) return;

	if ( $new === 'rmc_doc_approved' && $old !== 'rmc_doc_approved' ) {
		update_user_meta( (int) $post->post_author, 'verified', 1 );
	} elseif ( $new === 'rmc_doc_rejected' && $old !== 'rmc_doc_rejected' ) {
		// Only clear if no other approved doc exists for this user
		$other = get_posts( [
			'post_type'      => 'rmc_document',
			'post_status'    => 'rmc_doc_approved',
			'author'         => $post->post_author,
			'posts_per_page' => 1,
			'post__not_in'   => [ $post->ID ],
			'fields'         => 'ids',
		] );
		if ( empty( $other ) ) {
			delete_user_meta( (int) $post->post_author, 'verified' );
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// AJAX: create document (from frontend shortcode)
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_create_document', 'rmc_kyc_ajax_create_document' );
function rmc_kyc_ajax_create_document() : void {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( [ 'message' => __( 'You must be logged in.', 'rm-plugin' ) ] );
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$type      = sanitize_text_field( $_POST['type']            ?? '' );
	$country   = sanitize_text_field( $_POST['country']         ?? '' );
	$firstname = sanitize_text_field( $_POST['firstname']       ?? '' );
	$lastname  = sanitize_text_field( $_POST['lastname']        ?? '' );
	$email     = sanitize_email(      $_POST['email']           ?? '' );
	$phone     = sanitize_text_field( $_POST['phone']           ?? '' );
	$doc_num   = sanitize_text_field( $_POST['document_number'] ?? '' );
	$front     = absint( $_POST['front'] ?? 0 );
	$back      = absint( $_POST['back']  ?? 0 );

	// Handle file uploads
	if ( ! empty( $_FILES['front_file']['name'] ) ) {
		$front = media_handle_upload( 'front_file', 0 );
		if ( is_wp_error( $front ) ) {
			wp_send_json_error( [ 'message' => __( 'Front image upload failed: ', 'rm-plugin' ) . $front->get_error_message() ] );
		}
	}
	if ( ! empty( $_FILES['back_file']['name'] ) ) {
		$back = media_handle_upload( 'back_file', 0 );
		if ( is_wp_error( $back ) ) {
			wp_send_json_error( [ 'message' => __( 'Back image upload failed: ', 'rm-plugin' ) . $back->get_error_message() ] );
		}
	}

	if ( ! $type || ! $country || ! $front || ! $firstname || ! $lastname || ! $email || ! $phone || ! $doc_num ) {
		wp_send_json_error( [ 'message' => __( 'All fields except back image are required.', 'rm-plugin' ) ] );
	}

	$post_id = wp_insert_post( [
		'post_type'   => 'rmc_document',
		'post_status' => 'rmc_doc_pending',
		'post_title'  => $firstname . ' ' . $lastname,
		'post_author' => get_current_user_id(),
	], true );

	if ( is_wp_error( $post_id ) ) {
		wp_send_json_error( [ 'message' => $post_id->get_error_message() ] );
	}

	update_post_meta( $post_id, '_document_type',      $type );
	update_post_meta( $post_id, '_document_country',   $country );
	update_post_meta( $post_id, '_document_firstname', $firstname );
	update_post_meta( $post_id, '_document_lastname',  $lastname );
	update_post_meta( $post_id, '_document_email',     $email );
	update_post_meta( $post_id, '_document_phone',     $phone );
	update_post_meta( $post_id, '_document_number',    $doc_num );
	update_post_meta( $post_id, '_document_front',     $front );
	if ( $back ) update_post_meta( $post_id, '_document_back', $back );

	wp_send_json_success( [
		'message' => __( 'Your document has been submitted for verification.', 'rm-plugin' ),
		'id'      => $post_id,
	] );
}

// ─────────────────────────────────────────────────────────────────────────────
// AJAX: delete document
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_delete_document', 'rmc_kyc_ajax_delete_document' );
function rmc_kyc_ajax_delete_document() : void {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( [ 'message' => __( 'You must be logged in.', 'rm-plugin' ) ] );
	}

	$post_id = absint( $_POST['id'] ?? 0 );
	$post    = $post_id ? get_post( $post_id ) : null;

	if ( ! $post || $post->post_type !== 'rmc_document' ) {
		wp_send_json_error( [ 'message' => __( 'Document not found.', 'rm-plugin' ) ] );
	}
	if ( ! current_user_can( 'manage_options' ) && (int) $post->post_author !== get_current_user_id() ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'rm-plugin' ) ] );
	}

	// Delete attached images
	foreach ( [ '_document_front', '_document_back' ] as $key ) {
		$att = get_post_meta( $post_id, $key, true );
		if ( $att ) wp_delete_attachment( $att, true );
	}

	wp_delete_post( $post_id, true );

	// Clear verified meta if no other approved docs
	$other = get_posts( [
		'post_type'      => 'rmc_document',
		'post_status'    => 'rmc_doc_approved',
		'author'         => get_current_user_id(),
		'posts_per_page' => 1,
		'fields'         => 'ids',
	] );
	if ( empty( $other ) ) {
		delete_user_meta( get_current_user_id(), 'verified' );
	}

	wp_send_json_success( [ 'message' => __( 'Document deleted.', 'rm-plugin' ) ] );
}

// ─────────────────────────────────────────────────────────────────────────────
// [kyc] shortcode — identical API to the original plugin
// ─────────────────────────────────────────────────────────────────────────────

if ( ! shortcode_exists( 'kyc' ) ) {
	add_shortcode( 'kyc', 'rmc_kyc_shortcode' );
}

function rmc_kyc_shortcode() : string {
	if ( ! is_user_logged_in() ) {
		return '<p>' . esc_html__( 'You must be logged in to view your documents.', 'rm-plugin' ) . '</p>';
	}

	$user_id   = get_current_user_id();
	$documents = new WP_Query( [
		'post_type'      => 'rmc_document',
		'post_status'    => [ 'rmc_doc_pending', 'rmc_doc_approved', 'rmc_doc_rejected' ],
		'author'         => $user_id,
		'posts_per_page' => -1,
	] );

	$countries = WC()->countries->get_countries();
	$types     = rmc_kyc_document_types();

	ob_start();
	?>
	<div id="kyc-section" class="kyc-section">
		<h3><?php esc_html_e( 'KYC Verification', 'rm-plugin' ); ?></h3>
		<div class="kyc-documents-list">
			<?php if ( $documents->have_posts() ) : ?>
				<table class="woocommerce-table kyc-table shop_table">
					<thead><tr>
						<th><?php esc_html_e( 'Type',    'rm-plugin' ); ?></th>
						<th><?php esc_html_e( 'Status',  'rm-plugin' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'rm-plugin' ); ?></th>
					</tr></thead>
					<tbody>
					<?php while ( $documents->have_posts() ) : $documents->the_post();
						$type_key   = get_post_meta( get_the_ID(), '_document_type', true );
						$type_label = $types[ $type_key ] ?? $type_key;
						$status     = get_post_status();
						$status_map = [
							'rmc_doc_pending'  => [ __( 'Pending',  'rm-plugin' ), '#f0ad4e' ],
							'rmc_doc_approved' => [ __( 'Approved', 'rm-plugin' ), '#5cb85c' ],
							'rmc_doc_rejected' => [ __( 'Rejected', 'rm-plugin' ), '#d9534f' ],
						];
						[ $s_lbl, $s_clr ] = $status_map[ $status ] ?? [ ucfirst( $status ), '#999' ];
					?>
						<tr>
							<td><?php echo esc_html( $type_label ); ?></td>
							<td><span class="kyc-status" style="background:<?php echo esc_attr( $s_clr ); ?>;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600;"><?php echo esc_html( $s_lbl ); ?></span></td>
							<td><button class="kyc-delete-btn button" data-id="<?php the_ID(); ?>"><?php esc_html_e( 'Delete', 'rm-plugin' ); ?></button></td>
						</tr>
					<?php endwhile; wp_reset_postdata(); ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'Your identity has not been verified yet. Please submit a document to proceed with withdrawals.', 'rm-plugin' ); ?></p>
			<?php endif; ?>
		</div>

		<button id="kyc-add-btn" class="button kyc-add-btn"><?php esc_html_e( 'Add Document', 'rm-plugin' ); ?></button>

		<!-- Upload modal -->
		<div id="kyc-upload-modal" class="kyc-modal" style="display:none;">
			<div class="kyc-modal-content">
				<span class="kyc-close">&times;</span>
				<h2><?php esc_html_e( 'Upload Document', 'rm-plugin' ); ?></h2>
				<form id="kyc-upload-form" enctype="multipart/form-data">
					<div id="kyc-step-1" class="kyc-form-step">
						<?php foreach ( [
							'firstname'       => [ __( 'First Name',       'rm-plugin' ), 'text' ],
							'lastname'        => [ __( 'Last Name',        'rm-plugin' ), 'text' ],
							'email'           => [ __( 'Email',            'rm-plugin' ), 'email' ],
							'phone'           => [ __( 'Phone',            'rm-plugin' ), 'text' ],
							'document_number' => [ __( 'Document Number',  'rm-plugin' ), 'text' ],
						] as $name => [ $lbl, $itype ] ) : ?>
						<div class="kyc-form-field">
							<label for="kyc-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $lbl ); ?> *</label>
							<input type="<?php echo esc_attr( $itype ); ?>" name="<?php echo esc_attr( $name ); ?>"
							       id="kyc-<?php echo esc_attr( $name ); ?>" required>
						</div>
						<?php endforeach; ?>
						<button type="button" id="kyc-next-btn" class="button"><?php esc_html_e( 'Next', 'rm-plugin' ); ?></button>
					</div>
					<div id="kyc-step-2" class="kyc-form-step" style="display:none;">
						<div class="kyc-form-field">
							<label for="kyc-type"><?php esc_html_e( 'Document Type', 'rm-plugin' ); ?></label>
							<select name="type" id="kyc-type" required>
								<?php foreach ( $types as $k => $v ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="kyc-form-field">
							<label for="kyc-country"><?php esc_html_e( 'Country', 'rm-plugin' ); ?></label>
							<select name="country" id="kyc-country" required>
								<?php foreach ( $countries as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="kyc-form-field">
							<label for="kyc-front"><?php esc_html_e( 'Front Image', 'rm-plugin' ); ?> *</label>
							<input type="file" name="front_file" id="kyc-front" accept="image/*" required>
						</div>
						<div class="kyc-form-field">
							<label for="kyc-back"><?php esc_html_e( 'Back Image (Optional)', 'rm-plugin' ); ?></label>
							<input type="file" name="back_file" id="kyc-back" accept="image/*">
						</div>
						<div class="kyc-form-buttons">
							<button type="button" id="kyc-prev-btn" class="button"><?php esc_html_e( 'Back', 'rm-plugin' ); ?></button>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload', 'rm-plugin' ); ?></button>
						</div>
						<div id="kyc-upload-response"></div>
					</div>
				</form>
			</div>
		</div>

		<!-- Delete confirmation modal -->
		<div id="kyc-delete-modal" class="kyc-modal" style="display:none;">
			<div class="kyc-modal-content">
				<h2><?php esc_html_e( 'Confirm Delete', 'rm-plugin' ); ?></h2>
				<p><?php esc_html_e( 'Are you sure you want to delete this document?', 'rm-plugin' ); ?></p>
				<div class="kyc-modal-actions">
					<button id="kyc-confirm-delete" class="button button-primary"><?php esc_html_e( 'Delete', 'rm-plugin' ); ?></button>
					<button id="kyc-cancel-delete"  class="button"><?php esc_html_e( 'Cancel', 'rm-plugin' ); ?></button>
				</div>
			</div>
		</div>
	</div>

	<style>
	.kyc-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:center;justify-content:center}
	.kyc-modal-content{background:#fff;padding:28px;border-radius:8px;max-width:520px;width:90%;max-height:90vh;overflow-y:auto;position:relative}
	.kyc-close{position:absolute;top:12px;right:16px;font-size:22px;cursor:pointer;line-height:1}
	.kyc-form-field{margin-bottom:14px}
	.kyc-form-field label{display:block;font-weight:600;margin-bottom:4px}
	.kyc-form-field input,.kyc-form-field select{width:100%}
	.kyc-form-buttons{display:flex;gap:10px;margin-top:16px}
	</style>
	<script>
	( function( $ ) {
		var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var deleteId = 0;

		// Modal open/close
		$( '#kyc-add-btn' ).on( 'click', function() { $( '#kyc-upload-modal' ).show(); } );
		$( '.kyc-close, #kyc-cancel-delete' ).on( 'click', function() { $( '.kyc-modal' ).hide(); } );
		$( window ).on( 'click', function( e ) {
			if ( $( e.target ).hasClass( 'kyc-modal' ) ) $( '.kyc-modal' ).hide();
		} );

		// Step navigation
		$( '#kyc-next-btn' ).on( 'click', function() {
			var firstError = null;
			$( '#kyc-step-1 .kyc-field-error' ).remove();
			$( '#kyc-step-1 [required]' ).each( function() {
				var $f = $( this );
				if ( ! $f.val().trim() ) {
					var label = $f.closest( '.kyc-form-field' ).find( 'label' ).text().replace( ' *', '' );
					var $err = $( '<span class="kyc-field-error" style="color:#d9534f;font-size:12px;display:block;margin-top:3px">' ).text(
						label + ' <?php echo esc_js( __( 'is required.', 'rm-plugin' ) ); ?>'
					);
					$f.after( $err );
					$f.css( 'border-color', '#d9534f' );
					if ( ! firstError ) firstError = $f;
				} else {
					$f.css( 'border-color', '' );
				}
			} );
			if ( firstError ) {
				firstError.focus();
			} else {
				$( '#kyc-step-1' ).hide();
				$( '#kyc-step-2' ).show();
			}
		} );
		$( '#kyc-prev-btn' ).on( 'click', function() { $( '#kyc-step-2' ).hide(); $( '#kyc-step-1' ).show(); } );

		// Clear error styling when user starts typing
		$( '#kyc-step-1' ).on( 'input change', '[required]', function() {
			if ( $( this ).val().trim() ) {
				$( this ).css( 'border-color', '' );
				$( this ).next( '.kyc-field-error' ).remove();
			}
		} );

		// Upload
		$( '#kyc-upload-form' ).on( 'submit', function( e ) {
			e.preventDefault();
			// Validate front image
			$( '#kyc-step-2 .kyc-field-error' ).remove();
			var $front = $( '#kyc-front' );
			if ( ! $front.val() ) {
				var $err = $( '<span class="kyc-field-error" style="color:#d9534f;font-size:12px;display:block;margin-top:3px">' ).text(
					'<?php echo esc_js( __( 'Front image is required.', 'rm-plugin' ) ); ?>'
				);
				$front.css( 'border-color', '#d9534f' ).after( $err );
				$front.focus();
				return;
			}
			var $res = $( '#kyc-upload-response' );
			$res.html( '<p><?php echo esc_js( __( 'Uploading…', 'rm-plugin' ) ); ?></p>' );
			var fd = new FormData( this );
			fd.append( 'action', 'create_document' );
			$.ajax( { url: ajaxUrl, type: 'POST', data: fd, processData: false, contentType: false } )
			.done( function( r ) {
				if ( r.success ) { location.reload(); }
				else { $res.html( '<p style="color:red">' + r.data.message + '</p>' ); }
			} )
			.fail( function() { $res.html( '<p style="color:red"><?php echo esc_js( __( 'Upload failed.', 'rm-plugin' ) ); ?></p>' ); } );
		} );

		// Delete
		$( document ).on( 'click', '.kyc-delete-btn', function() {
			deleteId = $( this ).data( 'id' );
			$( '#kyc-delete-modal' ).show();
		} );
		$( '#kyc-confirm-delete' ).on( 'click', function() {
			$.post( ajaxUrl, { action: 'delete_document', id: deleteId } ).done( function( r ) {
				if ( r.success ) location.reload();
			} );
		} );
	} )( jQuery );
	</script>
	<?php
	return ob_get_clean();
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: is user verified?
// ─────────────────────────────────────────────────────────────────────────────

function rmc_user_is_verified( int $user_id = 0 ) : bool {
	if ( ! $user_id ) $user_id = get_current_user_id();
	return (bool) get_user_meta( $user_id, 'verified', true );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: document type list
// ─────────────────────────────────────────────────────────────────────────────

function rmc_kyc_document_types() : array {
	return [
		'utility_bill'      => __( 'Utility bill',       'rm-plugin' ),
		'bank_statement'    => __( 'Bank statement',     'rm-plugin' ),
		'tenancy_agreement' => __( 'Tenancy agreement',  'rm-plugin' ),
		'landlord_letter'   => __( 'Landlord letter',    'rm-plugin' ),
		'council_tax'       => __( 'Council tax',        'rm-plugin' ),
		'driver_licence'    => __( 'Driver\'s licence',  'rm-plugin' ),
		'id_card'           => __( 'ID Card',            'rm-plugin' ),
		'government_letter' => __( 'Government letter',  'rm-plugin' ),
		'internet_bill'     => __( 'Internet bill',      'rm-plugin' ),
		'passport'          => __( 'Passport',           'rm-plugin' ),
		'residence_proof'   => __( 'Proof of residence', 'rm-plugin' ),
	];
}
