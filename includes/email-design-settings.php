<?php
/**
 * Email Design Settings Page
 *
 * Global display options for newsletter emails, with a live preview and a
 * test email filled with placeholder text.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Register the Email Design submenu.
 *
 * @since 1.11.0
 */
function canwbe_add_email_design_menu() {
	add_submenu_page(
		'edit.php?post_type=newsletter',
		__( 'Email Design', 'create-a-newsletter-with-the-block-editor' ),
		__( 'Email Design', 'create-a-newsletter-with-the-block-editor' ),
		'manage_options',
		'canwbe-email-design',
		'canwbe_render_email_design_page'
	);
}
add_action( 'admin_menu', 'canwbe_add_email_design_menu' );

/**
 * Load the WordPress colour picker on the design page.
 *
 * Iris is fed the theme palette so the swatches match the site, while still
 * allowing any custom colour.
 *
 * @since 1.11.0
 *
 * @param string $hook_suffix Current admin page.
 */
function canwbe_enqueue_email_design_assets( $hook_suffix ) {
	if ( 'newsletter_page_canwbe-email-design' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );

	wp_add_inline_script(
		'wp-color-picker',
		'jQuery( function( $ ) {
			$( ".canwbe-color-field" ).each( function() {
				var field = $( this );
				var palettes = field.data( "palettes" );

				field.wpColorPicker( {
					palettes: ( palettes && palettes.length ) ? palettes : true,
					change: function() {
						// Iris writes the value after this handler, and the live preview
						// listens for a native bubbling event on the form.
						setTimeout( function() {
							field[ 0 ].dispatchEvent( new Event( "input", { bubbles: true } ) );
						}, 0 );
					}
				} );
			} );
		} );'
	);
}
add_action( 'admin_enqueue_scripts', 'canwbe_enqueue_email_design_assets' );

/**
 * Describe the design controls shown on the settings page.
 *
 * @since 1.11.0
 *
 * @return array Sections with their fields.
 */
function canwbe_get_email_design_controls() {
	return array(
		'layout'   => array(
			'title'  => __( 'Layout', 'create-a-newsletter-with-the-block-editor' ),
			'fields' => array(
				'content_width' => array(
					'label'       => __( 'Maximum content width', 'create-a-newsletter-with-the-block-editor' ),
					'type'        => 'number',
					'unit'        => 'px',
					'min'         => 320,
					'max'         => 1200,
					'description' => __( 'The email never grows past this width and shrinks on narrow screens.', 'create-a-newsletter-with-the-block-editor' ),
				),
				'background_color' => array(
					'label' => __( 'Background color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
			),
		),
		'text'     => array(
			'title'  => __( 'Text', 'create-a-newsletter-with-the-block-editor' ),
			'fields' => array(
				'font_family'       => array(
					'label' => __( 'Font family', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'font',
				),
				'font_size'         => array(
					'label' => __( 'Paragraph size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 10,
					'max'   => 40,
				),
				'line_height'       => array(
					'label' => __( 'Line height', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'step'  => '0.05',
					'min'   => 1,
					'max'   => 3,
				),
				'paragraph_spacing' => array(
					'label' => __( 'Space between paragraphs', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 0,
					'max'   => 80,
				),
				'text_color'        => array(
					'label' => __( 'Text color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
			),
		),
		'reactions' => array(
			'title'       => __( 'Web reactions', 'create-a-newsletter-with-the-block-editor' ),
			'description' => __( 'These colors apply to the website only. The hover background uses 10% opacity. The Like block can override the heart color.', 'create-a-newsletter-with-the-block-editor' ),
			'fields'      => array(
				'reaction_hover' => array(
					'label'   => __( 'Button hover background', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => wp_list_pluck( canwbe_heart_palette(), 'name', 'slug' ),
				),
				'reaction_heart' => array(
					'label'   => __( 'Active heart color', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => wp_list_pluck( canwbe_heart_palette(), 'name', 'slug' ),
				),
			),
		),
		'title'    => array(
			'title'       => __( 'Newsletter title', 'create-a-newsletter-with-the-block-editor' ),
			'description' => __( 'The title shown inside the email, right below the link to the web version.', 'create-a-newsletter-with-the-block-editor' ),
			'fields'      => array(
				'title_display' => array(
					'label'   => __( 'Show the title', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => array(
						'show' => __( 'Show it', 'create-a-newsletter-with-the-block-editor' ),
						'hide' => __( 'Hide it', 'create-a-newsletter-with-the-block-editor' ),
					),
				),
				'title_align'   => array(
					'label'   => __( 'Title alignment', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => array(
						'left'   => __( 'Left', 'create-a-newsletter-with-the-block-editor' ),
						'center' => __( 'Center', 'create-a-newsletter-with-the-block-editor' ),
						'right'  => __( 'Right', 'create-a-newsletter-with-the-block-editor' ),
					),
				),
				'title_size'    => array(
					'label' => __( 'Title size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 12,
					'max'   => 72,
				),
				'title_color'   => array(
					'label' => __( 'Title color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
			),
		),
		'images'   => array(
			'title'  => __( 'Images', 'create-a-newsletter-with-the-block-editor' ),
			'fields' => array(
				'image_border_radius' => array(
					'label'       => __( 'Rounded corners', 'create-a-newsletter-with-the-block-editor' ),
					'type'        => 'number',
					'unit'        => 'px',
					'min'         => 0,
					'max'         => 40,
					'description' => __( 'Applies to the images in your content. Set it to 0 for square corners.', 'create-a-newsletter-with-the-block-editor' ),
				),
			),
		),
		'links'    => array(
			'title'       => __( 'Links', 'create-a-newsletter-with-the-block-editor' ),
			'description' => __( 'These styles apply both to the web view of the newsletter and to the email that is sent.', 'create-a-newsletter-with-the-block-editor' ),
			'fields'      => array(
				'link_color'            => array(
					'label' => __( 'Link color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
				'link_font_weight'      => array(
					'label'   => __( 'Font weight', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => array(
						'normal' => __( 'Normal', 'create-a-newsletter-with-the-block-editor' ),
						'bold'   => __( 'Bold', 'create-a-newsletter-with-the-block-editor' ),
					),
				),
				'link_text_decoration'  => array(
					'label'   => __( 'Underline', 'create-a-newsletter-with-the-block-editor' ),
					'type'    => 'select',
					'options' => array(
						'none'      => __( 'No underline', 'create-a-newsletter-with-the-block-editor' ),
						'underline' => __( 'Standard underline', 'create-a-newsletter-with-the-block-editor' ),
					),
				),
				'link_underline_width'  => array(
					'label'       => __( 'Bottom line thickness', 'create-a-newsletter-with-the-block-editor' ),
					'type'        => 'number',
					'unit'        => 'px',
					'min'         => 0,
					'max'         => 10,
					'description' => __( 'A thicker line drawn under the link. Set it to 0 to remove it.', 'create-a-newsletter-with-the-block-editor' ),
				),
				'link_underline_color'  => array(
					'label' => __( 'Bottom line color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
				'link_background_color' => array(
					'label' => __( 'Background color', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'color',
				),
			),
		),
		'headings' => array(
			'title'  => __( 'Headings', 'create-a-newsletter-with-the-block-editor' ),
			'fields' => array(
				'heading_font_family' => array(
					'label' => __( 'Heading font family', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'font',
				),
				'h1_size'             => array(
					'label' => __( 'Heading 1 size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 12,
					'max'   => 72,
				),
				'h2_size'             => array(
					'label' => __( 'Heading 2 size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 12,
					'max'   => 72,
				),
				'h3_size'             => array(
					'label' => __( 'Heading 3 size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 12,
					'max'   => 72,
				),
				'h4_size'             => array(
					'label' => __( 'Heading 4 size', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 12,
					'max'   => 72,
				),
				'heading_line_height' => array(
					'label' => __( 'Heading line height', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'step'  => '0.05',
					'min'   => 1,
					'max'   => 3,
				),
				'heading_spacing'     => array(
					'label' => __( 'Space above headings', 'create-a-newsletter-with-the-block-editor' ),
					'type'  => 'number',
					'unit'  => 'px',
					'min'   => 0,
					'max'   => 120,
				),
			),
		),
	);
}

/**
 * Read design values submitted from the settings form.
 *
 * Fields marked as inherited are left out so the theme value keeps applying.
 *
 * @since 1.11.0
 *
 * @param array $source Raw request data.
 * @return array Sanitized overrides.
 */
function canwbe_collect_email_design_from_request( $source ) {
	$values = array();

	foreach ( canwbe_get_email_design_fields() as $field => $type ) {
		if ( ! empty( $source[ $field . '_inherit' ] ) ) {
			continue;
		}

		if ( isset( $source[ $field ] ) ) {
			$values[ $field ] = wp_unslash( $source[ $field ] );
		}
	}

	return canwbe_sanitize_email_design( $values );
}

/**
 * Render a single design control.
 *
 * @since 1.11.0
 *
 * @param string $field    Field name.
 * @param array  $args     Control definition.
 * @param array  $stored   Saved overrides.
 * @param array  $defaults Theme defaults, shown as placeholders.
 */
function canwbe_render_email_design_control( $field, $args, $stored, $defaults ) {
	$inherits    = ! isset( $stored[ $field ] );
	$value       = $inherits ? '' : $stored[ $field ];
	$theme_value = isset( $defaults[ $field ] ) ? $defaults[ $field ] : '';
	?>
	<tr>
		<th scope="row"><label for="canwbe-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $args['label'] ); ?></label></th>
		<td>
			<?php if ( 'font' === $args['type'] ) : ?>
				<select id="canwbe-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" class="canwbe-design-input">
					<?php foreach ( canwbe_get_email_font_stacks() as $key => $stack ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $inherits ? 'theme' : $value, $key ); ?>>
							<?php echo esc_html( $stack['label'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>

			<?php elseif ( 'color' === $args['type'] ) : ?>
				<?php
				// Colours may be stored as a palette slug, so resolve them for the picker.
				$color_value = canwbe_resolve_color_token( $inherits ? $theme_value : $value, 'email' );
				?>
				<input type="text"
				       id="canwbe-<?php echo esc_attr( $field ); ?>"
				       name="<?php echo esc_attr( $field ); ?>"
				       class="canwbe-design-input canwbe-color-field"
				       data-palettes="<?php echo esc_attr( wp_json_encode( array_values( canwbe_get_theme_palette() ) ) ); ?>"
				       value="<?php echo esc_attr( $color_value ); ?>"
				       <?php disabled( $inherits ); ?>>
				<label class="canwbe-inherit-label">
					<input type="checkbox" class="canwbe-design-inherit" name="<?php echo esc_attr( $field ); ?>_inherit" value="1" <?php checked( $inherits ); ?>>
					<?php esc_html_e( 'Inherit from theme', 'create-a-newsletter-with-the-block-editor' ); ?>
				</label>

			<?php elseif ( 'select' === $args['type'] ) : ?>
				<select id="canwbe-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" class="canwbe-design-input">
					<option value=""><?php esc_html_e( 'Inherit from theme', 'create-a-newsletter-with-the-block-editor' ); ?></option>
					<?php foreach ( $args['options'] as $option_value => $option_label ) : ?>
						<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>>
							<?php echo esc_html( $option_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>

			<?php else : ?>
				<input type="number"
				       id="canwbe-<?php echo esc_attr( $field ); ?>"
				       name="<?php echo esc_attr( $field ); ?>"
				       class="canwbe-design-input small-text"
				       value="<?php echo esc_attr( $value ); ?>"
				       placeholder="<?php echo esc_attr( $theme_value ); ?>"
				       step="<?php echo esc_attr( isset( $args['step'] ) ? $args['step'] : '1' ); ?>"
				       <?php echo isset( $args['min'] ) ? 'min="' . esc_attr( $args['min'] ) . '"' : ''; ?>
				       <?php echo isset( $args['max'] ) ? 'max="' . esc_attr( $args['max'] ) . '"' : ''; ?>>
				<?php if ( ! empty( $args['unit'] ) ) : ?>
					<span class="canwbe-unit"><?php echo esc_html( $args['unit'] ); ?></span>
				<?php endif; ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: value inherited from the theme */
						esc_html__( 'Leave empty to inherit from the theme (%s).', 'create-a-newsletter-with-the-block-editor' ),
						esc_html( $theme_value )
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( ! empty( $args['description'] ) ) : ?>
				<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/**
 * Render the Email Design settings page.
 *
 * @since 1.11.0
 */
function canwbe_render_email_design_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'create-a-newsletter-with-the-block-editor' ) );
	}

	$saved   = false;
	$cleared = null;

	if ( isset( $_POST['canwbe_clear_embed_cache'] ) ) {
		check_admin_referer( 'canwbe_save_email_design' );
		$cleared = canwbe_clear_embed_cache();
	}

	if ( isset( $_POST['canwbe_design_submit'] ) || isset( $_POST['canwbe_design_reset'] ) ) {
		check_admin_referer( 'canwbe_save_email_design' );

		if ( isset( $_POST['canwbe_design_reset'] ) ) {
			delete_option( CANWBE_DESIGN_OPTION );
		} else {
			update_option( CANWBE_DESIGN_OPTION, canwbe_collect_email_design_from_request( $_POST ) );
		}

		$saved = true;
	}

	$stored   = canwbe_sanitize_email_design( canwbe_get_global_design_overrides() );
	$defaults = canwbe_get_theme_design_defaults();
	$controls = canwbe_get_email_design_controls();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Email Design', 'create-a-newsletter-with-the-block-editor' ); ?></h1>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Design settings saved.', 'create-a-newsletter-with-the-block-editor' ); ?></p></div>
		<?php endif; ?>

		<?php if ( null !== $cleared ) : ?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						/* translators: %d: number of cached previews removed. */
						esc_html( _n( '%d cached embed removed.', '%d cached embeds removed.', $cleared, 'create-a-newsletter-with-the-block-editor' ) ),
						(int) $cleared
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<p class="description">
			<?php esc_html_e( 'Every setting starts inherited from your theme. Change only what you want the newsletter emails to do differently; individual newsletters can still override these values.', 'create-a-newsletter-with-the-block-editor' ); ?>
		</p>

		<div id="canwbe-design-layout">
			<div id="canwbe-design-form">
				<form method="post" id="canwbe-design-settings-form">
					<?php wp_nonce_field( 'canwbe_save_email_design' ); ?>

					<?php foreach ( $controls as $section ) : ?>
						<div class="card">
							<h2><?php echo esc_html( $section['title'] ); ?></h2>
							<?php if ( ! empty( $section['description'] ) ) : ?>
								<p class="description"><?php echo esc_html( $section['description'] ); ?></p>
							<?php endif; ?>
							<table class="form-table" role="presentation">
								<tbody>
								<?php foreach ( $section['fields'] as $field => $args ) : ?>
									<?php canwbe_render_email_design_control( $field, $args, $stored, $defaults ); ?>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endforeach; ?>

					<p class="submit">
						<button type="submit" name="canwbe_design_submit" value="1" class="button button-primary">
							<?php esc_html_e( 'Save Design', 'create-a-newsletter-with-the-block-editor' ); ?>
						</button>
						<button type="submit" name="canwbe_design_reset" value="1" class="button">
							<?php esc_html_e( 'Reset to theme defaults', 'create-a-newsletter-with-the-block-editor' ); ?>
						</button>
						<button type="submit" name="canwbe_clear_embed_cache" value="1" class="button">
							<?php esc_html_e( 'Clear the embed cache', 'create-a-newsletter-with-the-block-editor' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( 'Clearing the embed cache forces videos and podcast episodes to be read again, in case their artwork or title changed.', 'create-a-newsletter-with-the-block-editor' ); ?>
					</p>
				</form>

				<div class="card">
					<h2><?php esc_html_e( 'Send a test with placeholder text', 'create-a-newsletter-with-the-block-editor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Sends the sample content shown in the preview, using the settings currently on screen — no need to save first.', 'create-a-newsletter-with-the-block-editor' ); ?></p>
					<p>
						<input type="email" id="canwbe-design-test-email" class="regular-text"
						       value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"
						       placeholder="<?php esc_attr_e( 'you@example.com', 'create-a-newsletter-with-the-block-editor' ); ?>">
						<button type="button" class="button" id="canwbe-design-test-button">
							<?php esc_html_e( 'Send test', 'create-a-newsletter-with-the-block-editor' ); ?>
						</button>
					</p>
					<p id="canwbe-design-test-result" class="description"></p>
				</div>
			</div>

			<div id="canwbe-design-preview-wrap">
				<h2><?php esc_html_e( 'Preview', 'create-a-newsletter-with-the-block-editor' ); ?></h2>
				<p class="description" id="canwbe-design-preview-status"></p>
				<iframe id="canwbe-design-preview" title="<?php esc_attr_e( 'Email preview', 'create-a-newsletter-with-the-block-editor' ); ?>"></iframe>
			</div>
		</div>
	</div>

	<style>
		#canwbe-design-layout { display: flex; gap: 24px; align-items: flex-start; flex-wrap: wrap; }
		#canwbe-design-form { flex: 1 1 480px; min-width: 380px; }
		#canwbe-design-form .card { max-width: none; }
		#canwbe-design-preview-wrap { flex: 1 1 420px; position: sticky; top: 60px; }
		#canwbe-design-preview { width: 100%; height: 70vh; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; }
		.canwbe-unit { margin-left: 4px; color: #646970; }
		.canwbe-inherit-label { margin-left: 12px; }
	</style>

	<script>
		(function () {
			var form = document.getElementById('canwbe-design-settings-form');
			var frame = document.getElementById('canwbe-design-preview');
			var status = document.getElementById('canwbe-design-preview-status');
			var previewNonce = '<?php echo esc_js( wp_create_nonce( 'canwbe_preview_email_design' ) ); ?>';
			var testNonce = '<?php echo esc_js( wp_create_nonce( 'canwbe_design_test_email' ) ); ?>';
			var timer = null;

			function currentDesign() {
				var data = new FormData(form);
				data.delete('_wpnonce');
				data.delete('_wp_http_referer');
				return data;
			}

			function refreshPreview() {
				var data = currentDesign();
				data.append('action', 'canwbe_preview_email_design');
				data.append('nonce', previewNonce);
				status.textContent = '<?php echo esc_js( __( 'Updating preview…', 'create-a-newsletter-with-the-block-editor' ) ); ?>';

				fetch(ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
					.then(function (response) { return response.json(); })
					.then(function (result) {
						if (result.success && result.data && result.data.html) {
							frame.srcdoc = result.data.html;
							status.textContent = '';
						} else {
							status.textContent = '<?php echo esc_js( __( 'The preview could not be generated.', 'create-a-newsletter-with-the-block-editor' ) ); ?>';
						}
					})
					.catch(function () {
						status.textContent = '<?php echo esc_js( __( 'The preview could not be generated.', 'create-a-newsletter-with-the-block-editor' ) ); ?>';
					});
			}

			function scheduleRefresh() {
				window.clearTimeout(timer);
				timer = window.setTimeout(refreshPreview, 350);
			}

			// Inherit checkboxes disable their color input so nothing is submitted for them.
			Array.prototype.forEach.call(form.querySelectorAll('.canwbe-design-inherit'), function (checkbox) {
				checkbox.addEventListener('change', function () {
					var field = checkbox.name.replace(/_inherit$/, '');
					var input = document.getElementById('canwbe-' + field);
					if (input) {
						input.disabled = checkbox.checked;
					}
				});
			});

			form.addEventListener('input', scheduleRefresh);
			form.addEventListener('change', scheduleRefresh);
			refreshPreview();

			document.getElementById('canwbe-design-test-button').addEventListener('click', function () {
				var button = this;
				var result = document.getElementById('canwbe-design-test-result');
				var email = document.getElementById('canwbe-design-test-email').value.trim();

				if (!email) {
					result.textContent = '<?php echo esc_js( __( 'Please enter a test email address.', 'create-a-newsletter-with-the-block-editor' ) ); ?>';
					return;
				}

				var data = currentDesign();
				data.append('action', 'canwbe_send_design_test_email');
				data.append('nonce', testNonce);
				data.append('test_email', email);

				button.disabled = true;
				result.textContent = '<?php echo esc_js( __( 'Sending test email…', 'create-a-newsletter-with-the-block-editor' ) ); ?>';

				fetch(ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
					.then(function (response) { return response.json(); })
					.then(function (response) {
						result.textContent = response.data && response.data.message
							? response.data.message
							: '<?php echo esc_js( __( 'Unexpected response.', 'create-a-newsletter-with-the-block-editor' ) ); ?>';
					})
					.catch(function () {
						result.textContent = '<?php echo esc_js( __( 'Test email could not be sent. Please try again.', 'create-a-newsletter-with-the-block-editor' ) ); ?>';
					})
					.finally(function () {
						button.disabled = false;
					});
			});
		})();
	</script>
	<?php
}

/**
 * AJAX: render the preview with the values currently on screen.
 *
 * @since 1.11.0
 */
function canwbe_ajax_preview_email_design() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	check_ajax_referer( 'canwbe_preview_email_design', 'nonce' );

	$preview = canwbe_collect_email_design_from_request( $_POST );
	$html    = canwbe_render_email_preview( $preview );

	wp_send_json_success( array( 'html' => $html ) );
}
add_action( 'wp_ajax_canwbe_preview_email_design', 'canwbe_ajax_preview_email_design' );

/**
 * AJAX: send the sample content as a real email.
 *
 * @since 1.11.0
 */
function canwbe_ajax_send_design_test_email() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to send this test email.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	check_ajax_referer( 'canwbe_design_test_email', 'nonce' );

	$test_email = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( $_POST['test_email'] ) ) : '';

	if ( ! is_email( $test_email ) ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid test email address.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	$preview = canwbe_collect_email_design_from_request( $_POST );
	$message = canwbe_append_email_footer_content(
		canwbe_render_email_preview( $preview ),
		'<p>' . esc_html__( 'This is a design test with placeholder text. No subscribers received this message.', 'create-a-newsletter-with-the-block-editor' ) . '</p>'
	);

	$subject = sprintf(
		/* translators: %s: site name */
		__( '[Design test] Newsletter preview from %s', 'create-a-newsletter-with-the-block-editor' ),
		get_bloginfo( 'name' )
	);

	canwbe_current_from_name( get_bloginfo( 'name' ) );
	add_filter( 'wp_mail_from_name', 'canwbe_filter_mail_from_name' );

	$sent = wp_mail( $test_email, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );

	remove_filter( 'wp_mail_from_name', 'canwbe_filter_mail_from_name' );
	canwbe_current_from_name( '' );

	canwbe_log( 'Email design test sent', array(
		'email' => $test_email,
		'sent'  => $sent,
	) );

	if ( $sent ) {
		wp_send_json_success( array( 'message' => __( 'Test email sent successfully.', 'create-a-newsletter-with-the-block-editor' ) ) );
	}

	wp_send_json_error( array( 'message' => __( 'Test email could not be sent. Check your mail configuration.', 'create-a-newsletter-with-the-block-editor' ) ) );
}
add_action( 'wp_ajax_canwbe_send_design_test_email', 'canwbe_ajax_send_design_test_email' );
