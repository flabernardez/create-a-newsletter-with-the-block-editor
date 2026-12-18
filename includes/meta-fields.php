<?php
/**
 * Meta Fields Management
 *
 * Handles newsletter meta fields registration and processing
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Gets the newsletter meta keys edited from the plugin's own editor panel.
 *
 * @since 1.20.1
 *
 * @return array Meta keys.
 */
function canwbe_get_panel_meta_keys() {
    return array(
        'canwbe_intro_message',
        'canwbe_unsubscribe_message',
        'canwbe_recipient_roles',
        'canwbe_show_featured_image',
        CANWBE_DESIGN_META,
    );
}

/**
 * Keeps the panel meta out of the classic Custom Fields box.
 *
 * With Custom Fields enabled, the block editor submits that box right after the
 * REST save, carrying the values loaded with the page, so a field cleared in
 * the panel came straight back. Protected meta is neither listed nor saved there.
 *
 * @since 1.20.1
 *
 * @param bool   $protected Whether the key is protected.
 * @param string $meta_key  Meta key.
 * @return bool
 */
function canwbe_protect_panel_meta($protected, $meta_key) {
    return in_array($meta_key, canwbe_get_panel_meta_keys(), true) ? true : $protected;
}
add_filter('is_protected_meta', 'canwbe_protect_panel_meta', 10, 2);

/**
 * Lets editors change the panel meta through the REST API.
 *
 * Needed explicitly: protected meta without an auth callback is read-only.
 *
 * @since 1.20.1
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key Meta key.
 * @param int    $post_id  Post ID.
 * @return bool
 */
function canwbe_can_edit_panel_meta($allowed, $meta_key, $post_id) {
    return current_user_can('edit_post', $post_id);
}

/**
 * Register meta fields for 'newsletter'
 */
function canwbe_register_newsletter_meta() {
    // Field for intro message
    register_post_meta(
        'newsletter',
        'canwbe_intro_message',
        array(
            'type'              => 'string',
            'single'            => true,
            'sanitize_callback' => 'sanitize_textarea_field',
            'auth_callback'     => 'canwbe_can_edit_panel_meta',
            'show_in_rest'      => true,
            'default'           => '',
        )
    );

    // Field for unsubscribe message
    register_post_meta(
        'newsletter',
        'canwbe_unsubscribe_message',
        array(
            'type'              => 'string',
            'single'            => true,
            'sanitize_callback' => 'sanitize_text_field',
            'auth_callback'     => 'canwbe_can_edit_panel_meta',
            'show_in_rest'      => true,
            'default'           => '',
        )
    );

    // Whether the email shows the featured image above the title.
    register_post_meta(
        'newsletter',
        'canwbe_show_featured_image',
        array(
            'type'              => 'boolean',
            'single'            => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
            'auth_callback'     => 'canwbe_can_edit_panel_meta',
            'show_in_rest'      => true,
            'default'           => false,
        )
    );

    // Field for recipient roles
    register_post_meta(
        'newsletter',
        'canwbe_recipient_roles',
        array(
            'type'              => 'array',
            'single'            => true,
            'default'           => array(),
            'sanitize_callback' => 'canwbe_sanitize_roles',
            'auth_callback'     => 'canwbe_can_edit_panel_meta',
            'show_in_rest'      => array(
                'schema' => array(
                    'type'  => 'array',
                    'items' => array(
                        'type' => 'string',
                    ),
                ),
            ),
        )
    );

    // Field for per-newsletter design overrides
    register_post_meta(
        'newsletter',
        CANWBE_DESIGN_META,
        array(
            'type'              => 'object',
            'single'            => true,
            'default'           => array(),
            'sanitize_callback' => 'canwbe_sanitize_email_design_meta',
            'auth_callback'     => 'canwbe_can_edit_panel_meta',
            'show_in_rest'      => array(
                'schema' => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array_fill_keys(
                        array_keys(canwbe_get_email_design_fields()),
                        array('type' => 'string')
                    ),
                ),
            ),
        )
    );

    // Field for batch ID (internal use)
    register_post_meta(
        'newsletter',
        '_newsletter_batch_id',
        array(
            'type'              => 'string',
            'single'            => true,
            'sanitize_callback' => 'sanitize_text_field',
            'show_in_rest'      => false,
        )
    );
}
add_action('init', 'canwbe_register_newsletter_meta');

/**
 * Sanitize roles.
 *
 * Allows an empty array so newsletters imported from other providers
 * can be saved without recipient roles and will not trigger sending.
 *
 * @since 1.5.0
 */
function canwbe_sanitize_roles( $roles ) {
	global $wp_roles;

	$roles = (array) $roles;

	// Allow explicitly empty — no recipients, no sending.
	if ( empty( $roles ) ) {
		return array();
	}

	$all_roles_keys = array_keys( $wp_roles->roles );
	$roles          = array_intersect( $roles, $all_roles_keys );

	return $roles;
}

/**
 * Sanitize the per-newsletter design overrides.
 *
 * Values are kept as strings so they always match the REST schema; the
 * rendering side casts them when it resolves the design tokens.
 *
 * @since 1.11.0
 *
 * @param mixed $design Raw meta value.
 * @return array Sanitized overrides.
 */
function canwbe_sanitize_email_design_meta( $design ) {
	return array_map( 'strval', canwbe_sanitize_email_design( $design ) );
}

/**
 * Enqueue editor assets and pass roles to JavaScript
 */
function canwbe_enqueue_editor_assets() {
    // Only enqueue on newsletter edit screen
    $screen = get_current_screen();
    if (!$screen || $screen->post_type !== 'newsletter') {
        return;
    }

    // build/index.js is already registered as the block editor script; reuse
    // that handle so the bundle is not loaded (and its blocks registered) twice.
    $handle = generate_block_asset_handle('canwbe/subscription-form', 'editorScript');

    if (!wp_script_is($handle, 'registered')) {
        $handle = 'canwbe-editor-script';

        wp_register_script(
            $handle,
            CANWBE_PLUGIN_URL . 'build/index.js',
            array(
                'wp-plugins',
                'wp-edit-post',
                'wp-element',
                'wp-components',
                'wp-data',
                'wp-i18n',
                'wp-core-data',
            ),
            CANWBE_VERSION,
            true
        );
    }

    wp_enqueue_script($handle);

    // Get all user roles for the editor
    global $wp_roles;
    $all_roles = $wp_roles->roles;
    $roles = array();

    foreach ($all_roles as $role_key => $role_data) {
        $roles[] = array(
            'value' => $role_key,
            'label' => translate_user_role($role_data['name']),
        );
    }

    // Localize script with roles data
    wp_localize_script(
        $handle,
        'canwbeRoles',
        $roles
    );

    // Also add some config data
    wp_localize_script(
        $handle,
        'canwbeConfig',
        array(
            'pluginUrl' => CANWBE_PLUGIN_URL,
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('canwbe_editor_nonce'),
            // Add translatable strings for JavaScript
            'i18n'     => array(
                'helpTextRoles' => __('Separate with commas or Enter key.', 'create-a-newsletter-with-the-block-editor'),
            ),
            // Design options: font list and the values inherited from the theme
            'design'   => array(
                'fonts'    => array_map(
                    function ($key, $stack) {
                        return array('value' => $key, 'label' => $stack['label']);
                    },
                    array_keys(canwbe_get_email_font_stacks()),
                    canwbe_get_email_font_stacks()
                ),
                'defaults' => canwbe_get_theme_design_defaults(),
                'settingsUrl' => admin_url('edit.php?post_type=newsletter&page=canwbe-email-design'),
                // Theme palette, shown as swatches in the colour controls.
                'palette'  => array_map(
                    function ($slug, $hex) {
                        return array('name' => $slug, 'slug' => $slug, 'color' => $hex);
                    },
                    array_keys(canwbe_get_theme_palette()),
                    canwbe_get_theme_palette()
                ),
            ),
        )
    );
}
add_action('enqueue_block_editor_assets', 'canwbe_enqueue_editor_assets');

/**
 * Passes the subscription lists to the form block, on any editor screen.
 *
 * @since 1.19.0
 */
function canwbe_add_list_roles_to_editor() {
    $handle = generate_block_asset_handle('canwbe/subscription-form', 'editorScript');
    $lists  = array();

    foreach (canwbe_get_list_roles() as $value => $label) {
        $lists[] = array(
            'value' => $value,
            'label' => $label,
        );
    }

    wp_add_inline_script($handle, 'window.canwbeListRoles = ' . wp_json_encode($lists) . ';', 'before');
}
add_action('enqueue_block_editor_assets', 'canwbe_add_list_roles_to_editor');

/**
 * Save additional newsletter data when post is saved
 */
function canwbe_save_newsletter_post($post_id, $post, $update) {
    // Only process newsletter posts
    if ($post->post_type !== 'newsletter') {
        return;
    }

    // Skip autosaves and revisions
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if ($post->post_status === 'auto-draft') {
        return;
    }

    // Log newsletter save
    canwbe_log('Newsletter saved', array(
        'post_id' => $post_id,
        'post_status' => $post->post_status,
        'is_update' => $update
    ));
}
add_action('save_post', 'canwbe_save_newsletter_post', 10, 3);
