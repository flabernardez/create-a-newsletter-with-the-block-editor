<?php
/**
 * Newsletter Subscription Form Block - InnerBlocks Architecture
 *
 * Parent block with movable fields and native layout containers.
 *
 * @package create-a-newsletter-with-the-block-editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─── Block Registration ─────────────────────────────────────────

function canwbe_register_subscription_form_block() {
	// Parent block (from block.json).
	register_block_type_from_metadata(
		CANWBE_PLUGIN_PATH . 'build',
		array(
			'render_callback' => 'canwbe_render_subscription_form_block',
		)
	);

	// Full supports for all child blocks.
	$full_supports = array(
		'color'      => array(
			'text'       => true,
			'background' => true,
			'gradients'  => true,
			'link'       => true,
		),
		'__experimentalBorder' => array(
			'color'  => true,
			'radius' => true,
			'width'  => true,
			'style'  => true,
		),
		'spacing'    => array(
			'padding'  => true,
			'margin'   => true,
			'blockGap' => true,
		),
		'typography' => array(
			'fontSize'       => true,
			'fontFamily'     => true,
			'fontStyle'      => true,
			'fontWeight'     => true,
			'lineHeight'     => true,
			'textDecoration' => true,
			'textTransform'  => true,
			'letterSpacing'  => true,
		),
		'shadow' => true,
	);

	// Child: Form Field (container for label + input).
	register_block_type( 'canwbe/form-field', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_form_field',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'uses_context'    => array( 'canwbe/showNameField' ),
		'attributes'      => array(
			'name' => array( 'type' => 'string', 'default' => '' ),
		),
		'supports'        => $full_supports,
	) );

	// Child: Form Label.
	register_block_type( 'canwbe/form-label', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_form_label',
		'parent'          => array( 'canwbe/form-field' ),
		'attributes'      => array(
			'text'         => array( 'type' => 'string', 'default' => '' ),
			'showRequired' => array( 'type' => 'boolean', 'default' => false ),
		),
		'supports'        => $full_supports,
	) );

	// Child: Form Input.
	register_block_type( 'canwbe/form-input', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_form_input',
		'parent'          => array( 'canwbe/form-field' ),
		'attributes'      => array(
			'fieldType'   => array( 'type' => 'string', 'default' => 'text' ),
			'name'        => array( 'type' => 'string', 'default' => '' ),
			'placeholder' => array( 'type' => 'string', 'default' => '' ),
			'required'    => array( 'type' => 'boolean', 'default' => false ),
			'style'       => array(
				'type'    => 'object',
				'default' => array(
					'border'  => array(
						'width'  => '1px',
						'style'  => 'solid',
						'color'  => '#cccccc',
						'radius' => '4px',
					),
					'spacing' => array(
						'padding' => array(
							'top'    => '0.75rem',
							'right'  => '0.75rem',
							'bottom' => '0.75rem',
							'left'   => '0.75rem',
						),
					),
				),
			),
		),
		'supports'        => $full_supports,
	) );

	// Child: Privacy Checkbox.
	register_block_type( 'canwbe/privacy-checkbox', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_privacy_checkbox',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'attributes'      => array(
			'text'                => array( 'type' => 'string', 'default' => 'I accept the privacy policy' ),
			'checkColor'          => array( 'type' => 'string', 'default' => '#ffffff' ),
			'checkedBackground'   => array( 'type' => 'string', 'default' => '#0073aa' ),
			'uncheckedBackground' => array( 'type' => 'string', 'default' => 'transparent' ),
			'checkSvg'            => array( 'type' => 'string', 'default' => '' ),
			'checkboxSize'        => array( 'type' => 'string', 'default' => '20px' ),
		),
		'supports'        => $full_supports,
	) );

	// Child: GDPR Info.
	register_block_type( 'canwbe/gdpr-info', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_gdpr_info',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'attributes'      => array(
			'text' => array( 'type' => 'string', 'default' => '' ),
		),
		'supports'        => $full_supports,
	) );

	// Child: Submit Button.
	register_block_type( 'canwbe/submit-button', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_submit_button',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'attributes'      => array(
			'text' => array( 'type' => 'string', 'default' => 'Subscribe' ),
		),
		'supports'        => $full_supports,
	) );

	// Child: Success Message.
	register_block_type( 'canwbe/success-message', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_success_message',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'attributes'      => array(
			'text'        => array( 'type' => 'string', 'default' => 'Thank you for subscribing!' ),
			'redirectUrl' => array( 'type' => 'string', 'default' => '' ),
		),
		'supports'        => $full_supports,
	) );

	// Child: Error Message.
	register_block_type( 'canwbe/error-message', array(
		'api_version'     => 3,
		'render_callback' => 'canwbe_render_error_message',
		'ancestor'        => array( 'canwbe/subscription-form' ),
		'attributes'      => array(
			'text' => array( 'type' => 'string', 'default' => 'An error occurred. Please try again.' ),
		),
		'supports'        => $full_supports,
	) );
}
add_action( 'init', 'canwbe_register_subscription_form_block' );

// ─── Child Block Render Callbacks ───────────────────────────────

/**
 * Removes only the saved outer wrapper, since PHP reapplies block supports.
 *
 * @since 2.1.0
 * @param string $content Rendered block content.
 * @param string $class   Expected wrapper class.
 * @return string
 */
function canwbe_unwrap_form_content( $content, $class ) {
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag() && 'DIV' === $tags->get_tag() && $tags->has_class( $class )
		&& preg_match( '/^\s*<div\b[^>]*>(.*)<\/div>\s*$/isD', $content, $matches ) ) {
		return $matches[1];
	}
	return $content;
}

function canwbe_render_form_field( $attributes, $content, $block ) {
	$context = $block->context;

	// Hide name field when toggle is off.
	if ( 'subscriber_name' === $attributes['name'] && empty( $context['canwbe/showNameField'] ) ) {
		return '';
	}

	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-form-field',
	) );

	return sprintf( '<div %s>%s</div>', $wrapper_attributes, canwbe_unwrap_form_content( $content, 'canwbe-form-field' ) );
}

function canwbe_render_form_label( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-field-label',
	) );

	$required_html = '';
	if ( ! empty( $attributes['showRequired'] ) ) {
		$required_html = '<span class="canwbe-required"> *</span>';
	}

	return sprintf(
		'<div %s><span>%s</span>%s</div>',
		$wrapper_attributes,
		wp_kses_post( $attributes['text'] ),
		$required_html
	);
}

function canwbe_render_form_input( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-form-input',
	) );

	$required = ! empty( $attributes['required'] ) ? 'required' : '';

	return sprintf(
		'<input %1$s type="%2$s" name="%3$s" placeholder="%4$s" %5$s />',
		$wrapper_attributes,
		esc_attr( $attributes['fieldType'] ),
		esc_attr( $attributes['name'] ),
		esc_attr( $attributes['placeholder'] ),
		$required
	);
}

function canwbe_render_privacy_checkbox( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-privacy-field',
	) );

	$privacy_url = canwbe_get_privacy_policy_url();
	$text        = $attributes['text'];

	// Auto-link "privacy policy" if URL exists.
	if ( $privacy_url && false !== strpos( $text, __( 'privacy policy', 'create-a-newsletter-with-the-block-editor' ) ) ) {
		$text = str_replace(
			__( 'privacy policy', 'create-a-newsletter-with-the-block-editor' ),
			'<a href="' . esc_url( $privacy_url ) . '" target="_blank">' . __( 'privacy policy', 'create-a-newsletter-with-the-block-editor' ) . '</a>',
			$text
		);
	}

	$default_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';
	$svg         = ! empty( $attributes['checkSvg'] ) ? $attributes['checkSvg'] : $default_svg;

	$checkbox_size = ! empty( $attributes['checkboxSize'] ) ? $attributes['checkboxSize'] : '20px';
	$check_color   = ! empty( $attributes['checkColor'] ) ? $attributes['checkColor'] : '#ffffff';
	$checked_bg    = ! empty( $attributes['checkedBackground'] ) ? $attributes['checkedBackground'] : '#0073aa';
	$unchecked_bg  = ! empty( $attributes['uncheckedBackground'] ) ? $attributes['uncheckedBackground'] : 'transparent';

	$style = sprintf(
		'--checkbox-size:%s;--check-color:%s;--checked-bg:%s;--unchecked-bg:%s;',
		esc_attr( $checkbox_size ),
		esc_attr( $check_color ),
		esc_attr( $checked_bg ),
		esc_attr( $unchecked_bg )
	);

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; ?>>
		<label class="canwbe-privacy-label" style="<?php echo esc_attr( $style ); ?>">
			<span class="canwbe-checkbox-wrap">
				<input type="checkbox" name="privacy_accepted" class="canwbe-checkbox-native" required />
				<span class="canwbe-checkbox-visual">
					<?php echo $svg; ?>
				</span>
			</span>
			<span class="canwbe-privacy-text"><?php echo wp_kses_post( $text ); ?></span>
		</label>
	</div>
	<?php
	return ob_get_clean();
}

function canwbe_render_gdpr_info( $attributes, $content, $block ) {
	if ( empty( $attributes['text'] ) ) {
		return '';
	}

	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-gdpr-field',
	) );

	return sprintf(
		'<div %s><p class="canwbe-gdpr-text">%s</p></div>',
		$wrapper_attributes,
		wp_kses_post( $attributes['text'] )
	);
}

function canwbe_render_submit_button( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'wp-block-button__link wp-element-button canwbe-form-button',
	) );

	return sprintf(
		'<button %s type="submit">%s</button>',
		$wrapper_attributes,
		esc_html( $attributes['text'] )
	);
}

function canwbe_render_success_message( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-success-message canwbe-message-hidden',
	) );

	$redirect_url = ! empty( $attributes['redirectUrl'] ) ? esc_url( $attributes['redirectUrl'] ) : '';

	return sprintf(
		'<div %s data-redirect-url="%s"><p>%s</p></div>',
		$wrapper_attributes,
		esc_attr( $redirect_url ),
		wp_kses_post( $attributes['text'] )
	);
}

function canwbe_render_error_message( $attributes, $content, $block ) {
	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-error-message canwbe-message-hidden',
	) );

	return sprintf(
		'<div %s data-default-text="%s"><p>%s</p></div>',
		$wrapper_attributes,
		esc_attr( $attributes['text'] ),
		wp_kses_post( $attributes['text'] )
	);
}

// ─── Parent Block Render Callback ───────────────────────────────

function canwbe_render_subscription_form_block( $attributes, $content, $block ) {
	// Fallback for old blocks that haven't been re-saved (no inner blocks content).
	if ( empty( $block->inner_blocks ) ) {
		return canwbe_render_subscription_form_block_legacy( $attributes );
	}

	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-subscription-form-wrapper',
	) );

	$form_id = 'canwbe-form-' . wp_unique_id();

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; ?>>
		<form id="<?php echo esc_attr( $form_id ); ?>" class="canwbe-subscription-form" method="post">
			<?php wp_nonce_field( 'canwbe_subscription_form', 'canwbe_nonce' ); ?>
			<?php canwbe_render_list_fields( $attributes ); ?>
			<input type="hidden" name="action" value="canwbe_subscribe">

			<?php echo canwbe_unwrap_form_content( $content, 'canwbe-subscription-form-wrapper' ); ?>
		</form>
	</div>

	<script>
	(function() {
		var form = document.getElementById('<?php echo esc_js( $form_id ); ?>');
		if (!form) return;

		var successEl = form.querySelector('.canwbe-success-message');
		var errorEl = form.querySelector('.canwbe-error-message');
		var redirectUrl = successEl ? successEl.getAttribute('data-redirect-url') : '';

		form.addEventListener('submit', function(e) {
			e.preventDefault();
			var button = form.querySelector('.canwbe-form-button');
			var originalButtonText = button.textContent;

			if (successEl) successEl.classList.add('canwbe-message-hidden');
			if (errorEl) errorEl.classList.add('canwbe-message-hidden');

			var privacyCheckbox = form.querySelector('.canwbe-checkbox-native');
			if (privacyCheckbox && !privacyCheckbox.checked) {
				if (errorEl) {
					errorEl.classList.remove('canwbe-message-hidden');
					errorEl.querySelector('p').textContent = <?php echo wp_json_encode( esc_html__( 'You must accept the privacy policy to subscribe.', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
				}
				return;
			}

			button.textContent = <?php echo wp_json_encode( esc_html__( 'Subscribing...', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
			button.disabled = true;

			var formData = new FormData(form);
			formData.append('action', 'canwbe_ajax_subscribe');

			fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
				method: 'POST',
				body: formData
			})
				.then(function(response) { return response.json(); })
				.then(function(data) {
					if (data.success) {
						if (redirectUrl) {
							window.location.href = redirectUrl;
							return;
						}
						form.reset();
						if (successEl) successEl.classList.remove('canwbe-message-hidden');
					} else {
						if (errorEl) {
							errorEl.classList.remove('canwbe-message-hidden');
							if (data.data && data.data.message) {
								errorEl.querySelector('p').textContent = data.data.message;
							}
						}
					}
				})
				.catch(function() {
					if (errorEl) {
						errorEl.classList.remove('canwbe-message-hidden');
					}
				})
				.finally(function() {
					button.textContent = originalButtonText;
					button.disabled = false;
				});
		});
	})();
	</script>
	<?php
	return ob_get_clean();
}

// ─── Legacy Render (for old blocks not yet re-saved) ────────────

function canwbe_render_subscription_form_block_legacy( $attributes ) {
	$title             = isset( $attributes['title'] ) ? esc_html( $attributes['title'] ) : '';
	$description       = isset( $attributes['description'] ) ? esc_html( $attributes['description'] ) : '';
	$button_text       = isset( $attributes['buttonText'] ) ? esc_html( $attributes['buttonText'] ) : esc_html__( 'Subscribe', 'create-a-newsletter-with-the-block-editor' );
	$success_message   = isset( $attributes['successMessage'] ) ? esc_html( $attributes['successMessage'] ) : esc_html__( 'Thank you for subscribing!', 'create-a-newsletter-with-the-block-editor' );
	$placeholder_email = isset( $attributes['placeholderEmail'] ) ? esc_attr( $attributes['placeholderEmail'] ) : esc_attr__( 'Your email address', 'create-a-newsletter-with-the-block-editor' );
	$placeholder_name  = isset( $attributes['placeholderName'] ) ? esc_attr( $attributes['placeholderName'] ) : esc_attr__( 'Your name (optional)', 'create-a-newsletter-with-the-block-editor' );
	$show_name_field   = isset( $attributes['showNameField'] ) ? $attributes['showNameField'] : true;
	$layout            = isset( $attributes['layout'] ) ? esc_attr( $attributes['layout'] ) : 'vertical';
	$privacy_text      = isset( $attributes['privacyText'] ) ? $attributes['privacyText'] : esc_html__( 'I accept the privacy policy', 'create-a-newsletter-with-the-block-editor' );
	$gdpr_text         = isset( $attributes['gdprText'] ) ? $attributes['gdprText'] : '';

	$form_id     = 'canwbe-subscription-form-' . wp_rand( 1000, 9999 );
	$privacy_url = canwbe_get_privacy_policy_url();

	$wrapper_attributes = get_block_wrapper_attributes( array(
		'class' => 'canwbe-subscription-form-wrapper canwbe-layout-' . $layout,
	) );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; ?>>
		<?php if ( ! empty( $title ) ) : ?>
			<h3 class="canwbe-subscription-form-title"><?php echo $title; ?></h3>
		<?php endif; ?>

		<?php if ( ! empty( $description ) ) : ?>
			<p class="canwbe-subscription-form-description"><?php echo $description; ?></p>
		<?php endif; ?>

		<form id="<?php echo esc_attr( $form_id ); ?>" class="canwbe-subscription-form" method="post">
			<?php wp_nonce_field( 'canwbe_subscription_form', 'canwbe_nonce' ); ?>
			<?php canwbe_render_list_fields( $attributes ); ?>
			<input type="hidden" name="action" value="canwbe_subscribe">

			<?php if ( $show_name_field ) : ?>
				<div class="canwbe-form-field">
					<label class="canwbe-field-label"><?php esc_html_e( 'Name', 'create-a-newsletter-with-the-block-editor' ); ?></label>
					<input type="text" name="subscriber_name" placeholder="<?php echo esc_attr( $placeholder_name ); ?>" class="canwbe-form-input" required>
				</div>
			<?php endif; ?>

			<div class="canwbe-form-field">
				<label class="canwbe-field-label"><?php esc_html_e( 'Email', 'create-a-newsletter-with-the-block-editor' ); ?></label>
				<input type="email" name="subscriber_email" placeholder="<?php echo esc_attr( $placeholder_email ); ?>" class="canwbe-form-input" required>
			</div>

			<div class="canwbe-form-field canwbe-privacy-field">
				<label class="canwbe-privacy-label">
					<input type="checkbox" name="privacy_accepted" class="canwbe-checkbox-native" required>
					<span class="canwbe-privacy-text">
						<?php
						if ( $privacy_url ) {
							echo str_replace(
								esc_html__( 'privacy policy', 'create-a-newsletter-with-the-block-editor' ),
								'<a href="' . esc_url( $privacy_url ) . '" target="_blank">' . esc_html__( 'privacy policy', 'create-a-newsletter-with-the-block-editor' ) . '</a>',
								esc_html( $privacy_text )
							);
						} else {
							echo esc_html( $privacy_text );
						}
						?>
					</span>
				</label>
			</div>

			<?php if ( ! empty( $gdpr_text ) ) : ?>
				<div class="canwbe-form-field canwbe-gdpr-field">
					<p class="canwbe-gdpr-text"><?php echo wp_kses_post( $gdpr_text ); ?></p>
				</div>
			<?php endif; ?>

			<div class="canwbe-form-field canwbe-button-field">
				<button type="submit" class="wp-block-button__link wp-element-button canwbe-form-button">
					<?php echo esc_html( $button_text ); ?>
				</button>
			</div>

			<div class="canwbe-form-messages">
				<div class="canwbe-success-message" style="display: none;"><?php echo esc_html( $success_message ); ?></div>
				<div class="canwbe-error-message" style="display: none;"></div>
			</div>
		</form>
	</div>

	<script>
	(function() {
		var form = document.getElementById('<?php echo esc_js( $form_id ); ?>');
		if (!form) return;
		var customSuccessMessage = <?php echo wp_json_encode( $success_message ); ?>;

		form.addEventListener('submit', function(e) {
			e.preventDefault();
			var button = form.querySelector('.canwbe-form-button');
			var successMessage = form.querySelector('.canwbe-success-message');
			var errorMessage = form.querySelector('.canwbe-error-message');
			var originalButtonText = button.textContent;

			successMessage.style.display = 'none';
			errorMessage.style.display = 'none';

			var privacyCheckbox = form.querySelector('.canwbe-checkbox-native');
			if (privacyCheckbox && !privacyCheckbox.checked) {
				errorMessage.style.display = 'block';
				errorMessage.textContent = <?php echo wp_json_encode( esc_html__( 'You must accept the privacy policy to subscribe.', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
				return;
			}

			button.textContent = <?php echo wp_json_encode( esc_html__( 'Subscribing...', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
			button.disabled = true;

			var formData = new FormData(form);
			formData.append('action', 'canwbe_ajax_subscribe');

			fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
				method: 'POST',
				body: formData
			})
				.then(function(response) { return response.json(); })
				.then(function(data) {
					if (data.success) {
						form.reset();
						successMessage.style.display = 'block';
						successMessage.textContent = data.data.message || customSuccessMessage;
					} else {
						errorMessage.style.display = 'block';
						errorMessage.textContent = data.data.message || <?php echo wp_json_encode( esc_html__( 'An error occurred. Please try again.', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
					}
				})
				.catch(function() {
					errorMessage.style.display = 'block';
					errorMessage.textContent = <?php echo wp_json_encode( esc_html__( 'An error occurred. Please try again.', 'create-a-newsletter-with-the-block-editor' ) ); ?>;
				})
				.finally(function() {
					button.textContent = originalButtonText;
					button.disabled = false;
				});
		});
	})();
	</script>
	<?php
	return ob_get_clean();
}

// ─── Utilities ──────────────────────────────────────────────────

function canwbe_get_privacy_policy_url() {
	$privacy_url = get_option( 'canwbe_privacy_policy_url' );
	if ( empty( $privacy_url ) ) {
		$privacy_policy_page_id = get_option( 'wp_page_for_privacy_policy' );
		if ( $privacy_policy_page_id ) {
			$privacy_url = get_permalink( $privacy_policy_page_id );
		}
	}
	return $privacy_url;
}

// ─── Subscription List ──────────────────────────────────────────

/**
 * Signs a list role, so the form cannot be tampered to join another list.
 *
 * @since 1.19.0
 *
 * @param string $role Role slug.
 * @return string Signature.
 */
function canwbe_sign_list_role( $role ) {
	return wp_hash( 'canwbe_list|' . $role );
}

/**
 * Prints the hidden fields that tell the handler which list the form feeds.
 *
 * @since 1.19.0
 *
 * @param array $attributes Block attributes.
 */
function canwbe_render_list_fields( $attributes ) {
	$role = canwbe_sanitize_list_role( isset( $attributes['listRole'] ) ? $attributes['listRole'] : '' );

	printf(
		'<input type="hidden" name="canwbe_list" value="%s"><input type="hidden" name="canwbe_list_sig" value="%s">',
		esc_attr( $role ),
		esc_attr( canwbe_sign_list_role( $role ) )
	);
}

/**
 * Reads the list role from the submitted form.
 *
 * Anything missing, unsigned or no longer a valid list falls back to the
 * main list.
 *
 * @since 1.19.0
 *
 * @return string Role slug.
 */
function canwbe_get_submitted_list_role() {
	$role = isset( $_POST['canwbe_list'] ) ? sanitize_key( wp_unslash( $_POST['canwbe_list'] ) ) : '';
	$sig  = isset( $_POST['canwbe_list_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['canwbe_list_sig'] ) ) : '';

	if ( '' === $role || ! hash_equals( canwbe_sign_list_role( $role ), $sig ) ) {
		return canwbe_get_default_list_role();
	}

	return canwbe_sanitize_list_role( $role );
}

// ─── AJAX Handler ───────────────────────────────────────────────

function canwbe_handle_ajax_subscription() {
	if ( ! isset( $_POST['canwbe_nonce'] ) || ! wp_verify_nonce( $_POST['canwbe_nonce'], 'canwbe_subscription_form' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	$email            = isset( $_POST['subscriber_email'] ) ? sanitize_email( $_POST['subscriber_email'] ) : '';
	$name             = isset( $_POST['subscriber_name'] ) ? sanitize_text_field( $_POST['subscriber_name'] ) : '';
	$privacy_accepted = isset( $_POST['privacy_accepted'] ) && $_POST['privacy_accepted'];

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	if ( ! $privacy_accepted ) {
		wp_send_json_error( array( 'message' => __( 'You must accept the privacy policy to subscribe.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	$confirmation_message = __( 'Please check your email to confirm your subscription.', 'create-a-newsletter-with-the-block-editor' );
	$list_role            = canwbe_get_submitted_list_role();

	// Existing user: check status and resend if needed.
	if ( email_exists( $email ) ) {
		$existing_user = get_user_by( 'email', $email );

		// Already confirmed on this list.
		if ( $existing_user && canwbe_is_newsletter_subscriber( $existing_user->ID, $list_role ) ) {
			$confirmed = get_user_meta( $existing_user->ID, 'canwbe_email_confirmed', true );
			if ( '1' === $confirmed ) {
				wp_send_json_error( array( 'message' => __( 'You are already subscribed to our newsletter.', 'create-a-newsletter-with-the-block-editor' ) ) );
			}
		}

		// Pending confirmation: resend email.
		if ( $existing_user ) {
			$confirmed = get_user_meta( $existing_user->ID, 'canwbe_email_confirmed', true );
			if ( '0' === $confirmed || '' === $confirmed ) {
				// Keep a still valid token, so the email sent earlier keeps working,
				// unless this form feeds a different list than the pending one.
				$expires      = (int) get_user_meta( $existing_user->ID, 'canwbe_confirmation_expires', true );
				$pending_list = get_user_meta( $existing_user->ID, 'canwbe_pending_list', true );
				if ( ! get_user_meta( $existing_user->ID, 'canwbe_confirmation_token', true ) || time() > $expires || $pending_list !== $list_role ) {
					canwbe_generate_confirmation_token( $existing_user->ID );
				}
				update_user_meta( $existing_user->ID, 'canwbe_pending_list', $list_role );
				canwbe_send_confirmation_email( $existing_user->ID );
				wp_send_json_success( array( 'message' => $confirmation_message ) );
			}

			// Existing WP user, or confirmed on another list: start opt-in for this
			// one without pausing the lists they already receive.
			canwbe_generate_confirmation_token( $existing_user->ID, '1' !== $confirmed );
			update_user_meta( $existing_user->ID, 'canwbe_pending_list', $list_role );
			update_user_meta( $existing_user->ID, 'canwbe_privacy_accepted', current_time( 'mysql' ) );
			canwbe_send_confirmation_email( $existing_user->ID );
			wp_send_json_success( array( 'message' => $confirmation_message ) );
		}
	}

	// New user: create with basic subscriber role (not newsletter_subscriber yet).
	$user_data = array(
		'user_login'   => $email,
		'user_email'   => $email,
		'user_pass'    => wp_generate_password( 32, true, true ),
		'display_name' => ! empty( $name ) ? $name : $email,
		'role'         => 'subscriber',
	);

	$user_id = wp_insert_user( $user_data );

	if ( is_wp_error( $user_id ) ) {
		wp_send_json_error( array( 'message' => __( 'An error occurred while subscribing. Please try again.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	update_user_meta( $user_id, 'canwbe_privacy_accepted', current_time( 'mysql' ) );
	update_user_meta( $user_id, 'canwbe_pending_list', $list_role );
	canwbe_generate_confirmation_token( $user_id );
	canwbe_send_confirmation_email( $user_id );

	canwbe_log( 'New subscription pending confirmation', array(
		'user_id' => $user_id,
		'email'   => $email,
		'name'    => $name,
		'list'    => $list_role,
	) );

	wp_send_json_success( array( 'message' => $confirmation_message ) );
}
add_action( 'wp_ajax_canwbe_ajax_subscribe', 'canwbe_handle_ajax_subscription' );
add_action( 'wp_ajax_nopriv_canwbe_ajax_subscribe', 'canwbe_handle_ajax_subscription' );
