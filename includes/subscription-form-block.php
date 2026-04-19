<?php
/**
 * Newsletter Subscription Form Block - FIXED VERSION
 *
 * Solución: Usar !important en los estilos inline para sobrescribir el CSS del tema
 */

if (!defined('ABSPATH')) {
    exit;
}

function canwbe_register_subscription_form_block() {
    register_block_type_from_metadata(
        CANWBE_PLUGIN_PATH . 'build',
        array(
            'render_callback' => 'canwbe_render_subscription_form_block'
        )
    );
}
add_action('init', 'canwbe_register_subscription_form_block');

function canwbe_render_subscription_form_block( $attributes, $content = null ) {
	$title            = isset( $attributes['title'] ) ? esc_html( $attributes['title'] ) : '';
	$description      = isset( $attributes['description'] ) ? esc_html( $attributes['description'] ) : '';
	$button_text      = isset( $attributes['buttonText'] ) ? esc_html( $attributes['buttonText'] ) : esc_html__( 'Subscribe', 'create-a-newsletter-with-the-block-editor' );
	$success_message  = isset( $attributes['successMessage'] ) ? esc_html( $attributes['successMessage'] ) : esc_html__( 'Thank you for subscribing!', 'create-a-newsletter-with-the-block-editor' );
	$placeholder_email = isset( $attributes['placeholderEmail'] ) ? esc_attr( $attributes['placeholderEmail'] ) : esc_attr__( 'Your email address', 'create-a-newsletter-with-the-block-editor' );
	$placeholder_name  = isset( $attributes['placeholderName'] ) ? esc_attr( $attributes['placeholderName'] ) : esc_attr__( 'Your name (optional)', 'create-a-newsletter-with-the-block-editor' );
	$show_name_field   = isset( $attributes['showNameField'] ) ? $attributes['showNameField'] : true;
	$layout            = isset( $attributes['layout'] ) ? esc_attr( $attributes['layout'] ) : 'vertical';
	$privacy_text      = isset( $attributes['privacyText'] ) ? $attributes['privacyText'] : esc_html__( 'I accept the privacy policy', 'create-a-newsletter-with-the-block-editor' );
	$gdpr_text         = isset( $attributes['gdprText'] ) ? $attributes['gdprText'] : '';

	$form_id    = 'canwbe-subscription-form-' . wp_rand( 1000, 9999 );
	$privacy_url = canwbe_get_privacy_policy_url();

	ob_start();
	?>
	<div class="canwbe-subscription-form-wrapper">
		<div class="canwbe-subscription-form-container">
			<?php if ( ! empty( $title ) ) : ?>
				<h3 class="canwbe-subscription-form-title"><?php echo $title; ?></h3>
			<?php endif; ?>

			<?php if ( ! empty( $description ) ) : ?>
				<p class="canwbe-subscription-form-description"><?php echo $description; ?></p>
			<?php endif; ?>

			<form id="<?php echo esc_attr( $form_id ); ?>" class="canwbe-subscription-form" method="post">
				<?php wp_nonce_field( 'canwbe_subscription_form', 'canwbe_nonce' ); ?>
				<input type="hidden" name="action" value="canwbe_subscribe">

				<div class="canwbe-form-fields canwbe-layout-<?php echo esc_attr( $layout ); ?>">
					<?php if ( $show_name_field ) : ?>
						<div class="canwbe-form-field">
							<label class="canwbe-field-label" for="canwbe-name-<?php echo esc_attr( $form_id ); ?>"><?php esc_html_e( 'Name', 'create-a-newsletter-with-the-block-editor' ); ?></label>
							<input type="text" id="canwbe-name-<?php echo esc_attr( $form_id ); ?>" name="subscriber_name" placeholder="<?php echo esc_attr( $placeholder_name ); ?>" class="canwbe-form-input canwbe-name-input" required>
						</div>
					<?php endif; ?>

					<div class="canwbe-form-field">
						<label class="canwbe-field-label" for="canwbe-email-<?php echo esc_attr( $form_id ); ?>"><?php esc_html_e( 'Email', 'create-a-newsletter-with-the-block-editor' ); ?></label>
						<input type="email" id="canwbe-email-<?php echo esc_attr( $form_id ); ?>" name="subscriber_email" placeholder="<?php echo esc_attr( $placeholder_email ); ?>" class="canwbe-form-input canwbe-email-input" required>
					</div>

					<div class="canwbe-form-field canwbe-privacy-field">
						<label class="canwbe-privacy-label">
							<input type="checkbox" name="privacy_accepted" class="canwbe-privacy-checkbox" required>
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
				</div>

				<div class="canwbe-form-messages">
					<div class="canwbe-success-message" style="display: none;"><?php echo esc_html( $success_message ); ?></div>
					<div class="canwbe-error-message" style="display: none;"></div>
				</div>
			</form>
		</div>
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

				var privacyCheckbox = form.querySelector('.canwbe-privacy-checkbox');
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
					.catch(function(error) {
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

function canwbe_get_privacy_policy_url() {
    $privacy_url = get_option('canwbe_privacy_policy_url');
    if (empty($privacy_url)) {
        $privacy_policy_page_id = get_option('wp_page_for_privacy_policy');
        if ($privacy_policy_page_id) {
            $privacy_url = get_permalink($privacy_policy_page_id);
        }
    }
    return $privacy_url;
}

function canwbe_handle_ajax_subscription() {
    if (!isset($_POST['canwbe_nonce']) || !wp_verify_nonce($_POST['canwbe_nonce'], 'canwbe_subscription_form')) {
        wp_send_json_error(array('message' => __('Security check failed.', 'create-a-newsletter-with-the-block-editor')));
    }

    $email = isset($_POST['subscriber_email']) ? sanitize_email($_POST['subscriber_email']) : '';
    $name = isset($_POST['subscriber_name']) ? sanitize_text_field($_POST['subscriber_name']) : '';
    $privacy_accepted = isset($_POST['privacy_accepted']) && $_POST['privacy_accepted'];

    if (!is_email($email)) {
        wp_send_json_error(array('message' => __('Please enter a valid email address.', 'create-a-newsletter-with-the-block-editor')));
    }

    if (!$privacy_accepted) {
        wp_send_json_error(array('message' => __('You must accept the privacy policy to subscribe.', 'create-a-newsletter-with-the-block-editor')));
    }

    if (email_exists($email)) {
        $existing_user = get_user_by('email', $email);
        if ($existing_user && canwbe_is_newsletter_subscriber($existing_user->ID)) {
            wp_send_json_error(array('message' => __('You are already subscribed to our newsletter.', 'create-a-newsletter-with-the-block-editor')));
        } else if ($existing_user) {
            $existing_user->add_role('newsletter_subscriber');
            canwbe_generate_unsubscribe_token($existing_user->ID);
            update_user_meta($existing_user->ID, 'canwbe_privacy_accepted', current_time('mysql'));
            wp_send_json_success(array('message' => __('Thank you! You have been subscribed to our newsletter.', 'create-a-newsletter-with-the-block-editor')));
        }
    }

    $user_data = array(
        'user_login' => $email,
        'user_email' => $email,
        'display_name' => !empty($name) ? $name : $email,
        'role' => 'newsletter_subscriber'
    );

    $user_id = wp_insert_user($user_data);

    if (is_wp_error($user_id)) {
        wp_send_json_error(array('message' => __('An error occurred while subscribing. Please try again.', 'create-a-newsletter-with-the-block-editor')));
    }

    canwbe_generate_unsubscribe_token($user_id);
    update_user_meta($user_id, 'canwbe_privacy_accepted', current_time('mysql'));
    canwbe_log('New subscription via form block', array('user_id' => $user_id, 'email' => $email, 'name' => $name, 'privacy_accepted' => true));

    wp_send_json_success(array('message' => __('Thank you! You have been subscribed to our newsletter.', 'create-a-newsletter-with-the-block-editor')));
}
add_action('wp_ajax_canwbe_ajax_subscribe', 'canwbe_handle_ajax_subscription');
add_action('wp_ajax_nopriv_canwbe_ajax_subscribe', 'canwbe_handle_ajax_subscription');

function canwbe_enqueue_subscription_form_assets() {
    if (has_block('canwbe/subscription-form')) {
        wp_enqueue_style('canwbe-subscription-form-frontend', CANWBE_PLUGIN_URL . 'assets/css/subscription-form-block.css', array(), CANWBE_VERSION);
    }
}
add_action('wp_enqueue_scripts', 'canwbe_enqueue_subscription_form_assets');

/**
 * Enqueue block editor assets.
 */
function canwbe_enqueue_block_editor_assets() {
    // Styles are handled via block.json editorStyle
}

/**
 * Add inline styles for the subscription form block.
 */
function canwbe_inline_styles() {
    $css = '
    /* Layout Styles */
    .canwbe-form-fields {
        width: 100%;
    }

    /* Vertical Layout - default */
    .canwbe-layout-vertical .canwbe-form-field {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        width: 100%;
    }
    .canwbe-layout-vertical .canwbe-form-field.canwbe-button-field {
        width: 100%;
    }

    /* Horizontal Layout - name and email side by side */
    .canwbe-layout-horizontal .canwbe-form-fields {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
    }
    .canwbe-layout-horizontal .canwbe-form-field {
        flex: 1 1 calc(50% - 0.5rem);
        min-width: 200px;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }
    .canwbe-layout-horizontal .canwbe-privacy-field,
    .canwbe-layout-horizontal .canwbe-gdpr-field {
        flex: 1 1 100%;
    }
    .canwbe-layout-horizontal .canwbe-button-field {
        flex: 0 0 auto;
        width: auto;
    }

    /* Field Labels */
    .canwbe-field-label {
        font-size: 0.875rem;
        font-weight: 500;
        color: inherit;
    }

    /* Form Inputs */
    .canwbe-form-input {
        padding: 0.75rem 1rem;
        border: 1px solid currentColor;
        border-radius: 0;
        width: 100%;
        box-sizing: border-box;
    }

    /* Privacy Field */
    .canwbe-privacy-label {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        font-size: 0.875rem;
    }
    .canwbe-privacy-checkbox {
        margin-top: 0.25rem;
    }

    /* Button - no border-radius */
    .canwbe-form-button {
        border-radius: 0 !important;
    }
    ';
    wp_register_style('canwbe-inline-styles', false);
    wp_enqueue_style('canwbe-inline-styles');
    wp_add_inline_style('canwbe-inline-styles', $css);
}
add_action('wp_enqueue_scripts', 'canwbe_inline_styles');
