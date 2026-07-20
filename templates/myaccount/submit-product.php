<?php
/**
 * Template: Submit Product (create & edit)
 * Override in theme: woocommerce/myaccount/rmp-submit-product.php
 *
 * @var array|null $editing  Pre-filled data when editing a pending submission
 */
defined( 'ABSPATH' ) || exit;

$is_edit = ! empty( $editing );
?>

<div class="rmp-wrap">
	<h3><?php echo $is_edit ? esc_html__( 'Edit Submission', 'rm-plugin' ) : esc_html__( 'Submit a Product', 'rm-plugin' ); ?></h3>
	<?php if ( ! $is_edit ) : ?>
	<p class="rmp-desc"><?php esc_html_e( 'Fill in the details below.', 'rm-plugin' ); ?></p>
	<?php endif; ?>

	<div id="rmp-form-messages" style="display:none;"></div>

	<form id="rmp-submit-form" data-edit-id="<?php echo $is_edit ? (int) $editing['id'] : ''; ?>">

		<p class="form-row form-row-wide">
			<label for="rmp-name"><?php esc_html_e( 'Product Name', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
			<input type="text" id="rmp-name" class="input-text" required
				   value="<?php echo $is_edit ? esc_attr( $editing['name'] ) : ''; ?>">
		</p>

		<p class="form-row form-row-wide">
			<label for="rmp-description"><?php esc_html_e( 'Description', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
			<textarea id="rmp-description" class="input-text" rows="6" required><?php echo $is_edit ? esc_textarea( $editing['description'] ) : ''; ?></textarea>
		</p>

		<p class="form-row form-row-first">
			<label for="rmp-category"><?php esc_html_e( 'Product Category', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
			<select id="rmp-category" required>
				<option value=""><?php esc_html_e( '— Select category —', 'rm-plugin' ); ?></option>
				<?php
				$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
				if ( ! is_wp_error( $terms ) ) {
					foreach ( $terms as $t ) {
						printf(
							'<option value="%d"%s>%s</option>',
							$t->term_id,
							( $is_edit && (int) $editing['category_id'] === $t->term_id ) ? ' selected' : '',
							esc_html( $t->name )
						);
					}
				}
				?>
			</select>
		</p>

		<p class="form-row form-row-last form-price">
			<label for="rmp-price"><?php esc_html_e( 'Price', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
			<span class="rmp-price-wrap">
				<input type="number" id="rmp-price" class="input-text" min="0" step="0.01" required
					   value="<?php echo $is_edit ? esc_attr( $editing['price'] ) : ''; ?>">
			</span>
		</p>

		<p class="form-row form-row-wide">
			<label><?php esc_html_e( 'Product Image', 'rm-plugin' ); ?></label>
			<div class="rmp-image-picker">
				<div id="rmp-image-preview">
					<?php if ( $is_edit && ! empty( $editing['image_id'] ) ) {
						echo wp_get_attachment_image( (int) $editing['image_id'], [ 120, 120 ] ); // phpcs:ignore
					} ?>
				</div>
				<input type="hidden" id="rmp-image-id" value="<?php echo $is_edit ? (int) $editing['image_id'] : 0; ?>">
				<input type="file" id="rmp-file-input" accept="image/*" style="display:none">
				<div class="choose-wrapper">
					<span>Cover (JPEG, PNG, or WEBP format)</span>
					<button type="button" id="rmp-upload-btn" class="button"><?php esc_html_e( 'Choose Image', 'rm-plugin' ); ?></button>
				</div>
				<button type="button" id="rmp-remove-image-btn" class="button"
						<?php echo ( $is_edit && ! empty( $editing['image_id'] ) ) ? '' : 'style="display:none"'; ?>>
					<?php esc_html_e( 'Remove', 'rm-plugin' ); ?>
				</button>
			</div>
		</p>

		<?php if ( get_option( 'rm_product_files_enabled', false ) ) : ?>
		<p class="form-row form-row-wide">
			<label><?php esc_html_e( 'Product Files', 'rm-plugin' ); ?></label>
			<div class="rmp-file-uploader">
				<div id="rmp-file-list">
					<?php if ( $is_edit && ! empty( $editing['file_ids'] ) ) :
						foreach ( $editing['file_ids'] as $fid ) :
							$fid  = (int) $fid;
							$url  = wp_get_attachment_url( $fid );
							$fname = basename( get_attached_file( $fid ) );
							if ( $url ) : ?>
							<div class="rmp-file-item" data-id="<?php echo $fid; ?>">
								<span class="rmp-file-name"><?php echo esc_html( $fname ); ?></span>
								<button type="button" class="rmp-remove-file" data-id="<?php echo $fid; ?>">✕</button>
							</div>
						<?php endif; endforeach;
					endif; ?>
				</div>
				<input type="hidden" id="rmp-file-ids" value="<?php echo $is_edit && ! empty( $editing['file_ids'] ) ? esc_attr( implode( ',', array_map( 'intval', $editing['file_ids'] ) ) ) : ''; ?>">
				<input type="file" id="rmp-product-file-input" style="display:none" multiple>
				<div class="upload wrapper">
					<button type="button" id="rmp-add-file-btn" class="button">
						<?php esc_html_e( 'Add Files', 'rm-plugin' ); ?>
					</button>
					<span id="rmp-file-upload-status" style="margin-left:8px;font-size:13px;color:#666;"></span>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'You can attach multiple files (PDF, ZIP, etc.) to your product. Max 20 MB each.', 'rm-plugin' ); ?></p>
		</p>
		<?php endif; ?>

		<p class="form-row">
			<button type="submit" class="button alt" id="rmp-submit-btn">
				<?php echo $is_edit ? esc_html__( 'Save Changes', 'rm-plugin' ) : esc_html__( 'Submit Product', 'rm-plugin' ); ?>
			</button>
			<?php if ( $is_edit ) : ?>
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( RMP_Endpoints::EP_PENDING ) ); ?>" class="button" style="margin-left:8px;">
					<?php esc_html_e( 'Cancel', 'rm-plugin' ); ?>
				</a>
			<?php endif; ?>
		</p>

	</form>
</div>
