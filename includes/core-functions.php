<?php
/**
 * Core Functions
 *
 * Core functionality and utility functions for the newsletter plugin
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Replace CSS variables in the HTML content
 */
function canwbe_replace_css_variables($html, $variables) {
    foreach ($variables as $var => $value) {
        $html = str_replace('var(' . sanitize_text_field($var) . ')', esc_html($value), $html);
    }

    preg_match_all('/<style(.*?)>(.*?)<\/style>/s', $html, $matches);
    if ($matches && count($matches[2]) > 0) {
        foreach ($matches[2] as $index => $styleContent) {
            $newStyleContent = $styleContent;
            foreach ($variables as $var => $value) {
                $newStyleContent = str_replace('var(' . sanitize_text_field($var) . ')', esc_html($value), $newStyleContent);
            }
            $html = str_replace($styleContent, $newStyleContent, $html);
        }
    }

    return $html;
}

/**
 * Escapes a URL for an href attribute inside an email.
 *
 * esc_url() turns `&` into `&#038;`. Browsers decode that, but link trackers
 * such as WP Mail SMTP copy the attribute verbatim, so the visitor lands on
 * `?a=1&#038;b=2`: everything after the `#` becomes a fragment and never
 * reaches the server. The raw variant keeps a plain `&`.
 *
 * @since 1.18.2
 *
 * @param string $url URL to escape.
 * @return string Escaped URL with plain ampersands.
 */
function canwbe_email_href( $url ) {
	return esc_url_raw( $url );
}

/**
 * Function to generate a secure token for unsubscribe links
 */
function canwbe_generate_unsubscribe_token($user_id) {
    $token = wp_generate_password(20, false);
    update_user_meta($user_id, 'canwbe_unsubscribe_token', $token);
    return $token;
}

/**
 * Get default CSS variables for newsletters
 *
 * The theme palette is read first so any preset colour resolves on any site;
 * the hardcoded list below only fills the gaps.
 */
function canwbe_get_default_css_variables() {
    $presets = array();

    if (function_exists('canwbe_get_theme_palette')) {
        foreach (canwbe_get_theme_palette() as $slug => $hex) {
            $presets['--wp--preset--color--' . $slug] = $hex;
        }
    }

    foreach (canwbe_get_theme_spacing_sizes() as $slug => $size) {
        $presets['--wp--preset--spacing--' . $slug] = $size;
    }

    foreach (canwbe_get_theme_font_sizes() as $slug => $size) {
        $presets['--wp--preset--font-size--' . $slug] = $size . 'px';
    }

    return array_merge(canwbe_get_fallback_css_variables(), $presets);
}

/**
 * Get the theme font size presets, normalized to pixels.
 *
 * theme.json expresses these in rem, and with fluid typography they arrive as
 * clamp(); neither survives in an email client.
 *
 * @return array Font sizes in pixels, keyed by slug, e.g. array('x-large' => 28).
 */
function canwbe_get_theme_font_sizes() {
    if (!function_exists('wp_get_global_settings') || !function_exists('canwbe_css_length_to_px')) {
        return array();
    }

    $sizes = wp_get_global_settings(array('typography', 'fontSizes'));

    // Grouped by origin unless the array is already flat.
    if (isset($sizes['theme']) || isset($sizes['default']) || isset($sizes['custom'])) {
        $merged = array();
        foreach (array('default', 'theme', 'custom') as $origin) {
            if (!empty($sizes[$origin]) && is_array($sizes[$origin])) {
                $merged = array_merge($merged, $sizes[$origin]);
            }
        }
        $sizes = $merged;
    }

    if (!is_array($sizes)) {
        return array();
    }

    $presets = array();

    foreach ($sizes as $size) {
        if (empty($size['slug']) || !isset($size['size'])) {
            continue;
        }

        $pixels = canwbe_css_length_to_px($size['size'], 0);

        if ($pixels > 0) {
            $presets[sanitize_key($size['slug'])] = $pixels;
        }
    }

    return $presets;
}

/**
 * Get the theme spacing presets, normalized to pixels.
 *
 * theme.json often expresses these with clamp() or min(), which no email client
 * understands, so they are resolved to absolute values here.
 *
 * @return array Spacing sizes keyed by slug, e.g. array('20' => '10px').
 */
function canwbe_get_theme_spacing_sizes() {
    if (!function_exists('wp_get_global_settings') || !function_exists('canwbe_css_length_to_px')) {
        return array();
    }

    $sizes = wp_get_global_settings(array('spacing', 'spacingSizes'));

    // The presets are grouped by origin unless the array is already flat.
    if (isset($sizes['theme']) || isset($sizes['default']) || isset($sizes['custom'])) {
        $merged = array();
        foreach (array('default', 'theme', 'custom') as $origin) {
            if (!empty($sizes[$origin]) && is_array($sizes[$origin])) {
                $merged = array_merge($merged, $sizes[$origin]);
            }
        }
        $sizes = $merged;
    }

    if (!is_array($sizes)) {
        return array();
    }

    $presets = array();

    foreach ($sizes as $size) {
        if (empty($size['slug']) || !isset($size['size'])) {
            continue;
        }

        $pixels = canwbe_css_length_to_px($size['size'], 0);

        if ($pixels > 0) {
            $presets[sanitize_key($size['slug'])] = $pixels . 'px';
        }
    }

    return $presets;
}

/**
 * Static fallback variables, used when the theme does not define an equivalent.
 */
function canwbe_get_fallback_css_variables() {
    return array(
        '--wp--style--global--content-size' => '650px',
        '--wp--preset--color--contrast' => '#403e56',
        '--wp--preset--color--base' => '#ffffff',
        '--wp--preset--color--custom-amarillo' => '#fcb900',
        '--wp--preset--color--luminous-vivid-amber' => '#fcb900',
        '--wp--preset--color--secondary' => '#fff1f1',
        '--wp--preset--color--tertiary' => '#F6F6F6',
        '--wp--preset--font-family--ibm-plex-mono' => 'monospace',
        '--wp--preset--font-size--medium' => '20px',
        '--wp--preset--font-size--x-large' => '28px',
        '--wp--preset--spacing--30' => '30px',
        '--wp--preset--spacing--40' => '40px',
    );
}

/**
 * Gets the roles that can act as subscription lists.
 *
 * A form can only hand out roles that grant nothing beyond reading, so a
 * tampered request can never give anyone real permissions. The core
 * `subscriber` role is left out because the form uses it for people who have
 * not confirmed yet.
 *
 * @since 1.19.0
 *
 * @return array Role labels keyed by role slug, newsletter_subscriber first.
 */
function canwbe_get_list_roles() {
	$harmless = array( 'read', 'level_0' );
	$lists    = array();

	foreach ( wp_roles()->roles as $slug => $role ) {
		if ( 'subscriber' === $slug ) {
			continue;
		}

		$granted = array_keys( array_filter( (array) $role['capabilities'] ) );

		if ( ! array_diff( $granted, $harmless ) ) {
			$lists[ $slug ] = translate_user_role( $role['name'] );
		}
	}

	// The plugin's own list always exists, even before the role is created.
	if ( ! isset( $lists['newsletter_subscriber'] ) ) {
		$lists = array( 'newsletter_subscriber' => __( 'Newsletter Subscriber', 'create-a-newsletter-with-the-block-editor' ) ) + $lists;
	}

	/**
	 * Filters the roles a subscription form can assign.
	 *
	 * @since 1.19.0
	 *
	 * @param array $lists Role labels keyed by role slug.
	 */
	return apply_filters( 'canwbe_list_roles', $lists );
}

/**
 * Gets the main subscription list.
 *
 * Used by forms that do not pick a list, by newsletters without recipient
 * roles and by subscribers added from the admin.
 *
 * @since 1.20.0
 *
 * @return string Role slug.
 */
function canwbe_get_default_list_role() {
	$role = get_option( 'canwbe_default_list', 'newsletter_subscriber' );

	return array_key_exists( $role, canwbe_get_list_roles() ) ? $role : 'newsletter_subscriber';
}

/**
 * Validates a list role, falling back to the default list.
 *
 * @since 1.19.0
 *
 * @param string $role Role slug.
 * @return string A valid list role.
 */
function canwbe_sanitize_list_role( $role ) {
	$role = sanitize_key( (string) $role );

	return array_key_exists( $role, canwbe_get_list_roles() ) ? $role : canwbe_get_default_list_role();
}

/**
 * Check if user is newsletter subscriber
 *
 * @since 1.19.0 Accepts the list role to check.
 *
 * @param int    $user_id Optional. User ID. Default current user.
 * @param string $role    Optional. List role. Default the main list.
 * @return bool
 */
function canwbe_is_newsletter_subscriber($user_id = null, $role = null) {
    if (!$user_id) {
        $user_id = get_current_user_id();
    }

    if (null === $role) {
        $role = canwbe_get_default_list_role();
    }

    $user = get_user_by('id', $user_id);
    return $user && in_array($role, $user->roles, true);
}

/**
 * Checks whether a user belongs to any subscription list.
 *
 * @since 1.19.0
 *
 * @param int $user_id Optional. User ID. Default current user.
 * @return bool
 */
function canwbe_is_list_subscriber($user_id = null) {
    if (!$user_id) {
        $user_id = get_current_user_id();
    }

    $user = get_user_by('id', $user_id);
    return $user && (bool) array_intersect(array_keys(canwbe_get_list_roles()), $user->roles);
}

/**
 * Gets the subscription lists a user belongs to.
 *
 * @since 1.19.0
 *
 * @param WP_User $user User.
 * @return array List labels keyed by role slug.
 */
function canwbe_get_user_lists($user) {
    return array_intersect_key(canwbe_get_list_roles(), array_flip((array) $user->roles));
}

/**
 * Get newsletter subscribers count
 */
function canwbe_get_subscribers_count() {
    $subscribers = get_users(array(
        'role' => canwbe_get_default_list_role(),
        'fields' => 'ID',
        'count_total' => true
    ));

    return count($subscribers);
}

// ─── Double Opt-In: Confirmation Token ──────────────────────────

/**
 * Generate a confirmation token for double opt-in
 *
 * @since 1.19.0 Added the `$reset_confirmed` parameter.
 *
 * @param int  $user_id         User ID.
 * @param bool $reset_confirmed Optional. Mark the email as unconfirmed. A user
 *                              who is already confirmed and joins another list
 *                              must keep receiving the lists they are on.
 *                              Default true.
 * @return string Token.
 */
function canwbe_generate_confirmation_token( $user_id, $reset_confirmed = true ) {
	$token   = wp_generate_password( 20, false );
	$expires = time() + ( 48 * HOUR_IN_SECONDS );

	update_user_meta( $user_id, 'canwbe_confirmation_token', $token );
	update_user_meta( $user_id, 'canwbe_confirmation_expires', $expires );

	if ( $reset_confirmed ) {
		update_user_meta( $user_id, 'canwbe_email_confirmed', '0' );
	}

	return $token;
}

/**
 * Send double opt-in confirmation email
 */
function canwbe_send_confirmation_email( $user_id ) {
	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		return false;
	}

	$token = get_user_meta( $user_id, 'canwbe_confirmation_token', true );
	if ( empty( $token ) ) {
		$token = canwbe_generate_confirmation_token( $user_id );
	}

	$confirm_url = add_query_arg( array(
		'canwbe_confirm' => '1',
		'user_id'        => $user_id,
		'token'          => $token,
	), home_url( '/' ) );

	$site_name = get_bloginfo( 'name' );
	$subject   = sprintf(
		/* translators: %s: site name */
		__( 'Confirm your subscription to %s', 'create-a-newsletter-with-the-block-editor' ),
		$site_name
	);

	$display_name = $user->display_name !== $user->user_email ? $user->display_name : '';
	$greeting     = $display_name
		? sprintf( __( 'Hi %s,', 'create-a-newsletter-with-the-block-editor' ), esc_html( $display_name ) )
		: __( 'Hi,', 'create-a-newsletter-with-the-block-editor' );

	$message = sprintf(
		'<!DOCTYPE html><html><body style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#333;">
		<h2 style="margin-bottom:24px;">%1$s</h2>
		<p>%2$s</p>
		<p>%3$s</p>
		<p style="margin:32px 0;"><a href="%4$s" style="display:inline-block;padding:14px 28px;background:#0073aa;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">%5$s</a></p>
		<p style="font-size:13px;color:#666;">%6$s</p>
		<p style="font-size:13px;color:#666;">%7$s</p>
		</body></html>',
		esc_html( $subject ),
		$greeting,
		__( 'Thank you for subscribing to our newsletter. Please confirm your subscription by clicking the button below:', 'create-a-newsletter-with-the-block-editor' ),
		canwbe_email_href( $confirm_url ),
		__( 'Confirm Subscription', 'create-a-newsletter-with-the-block-editor' ),
		__( 'This link will expire in 48 hours.', 'create-a-newsletter-with-the-block-editor' ),
		__( 'If you did not request this subscription, you can safely ignore this email.', 'create-a-newsletter-with-the-block-editor' )
	);

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );

	add_filter( 'wp_mail_from', 'canwbe_set_mail_from' );
	add_filter( 'wp_mail_from_name', 'canwbe_set_mail_from_name' );

	canwbe_log( 'Sending confirmation email', array(
		'user_id' => $user_id,
		'email'   => $user->user_email,
	) );

	$sent = wp_mail( $user->user_email, $subject, $message, $headers );

	remove_filter( 'wp_mail_from', 'canwbe_set_mail_from' );
	remove_filter( 'wp_mail_from_name', 'canwbe_set_mail_from_name' );

	return $sent;
}

/**
 * Confirm a subscriber via token verification
 *
 * @return true|WP_Error
 */
function canwbe_confirm_subscriber( $user_id, $token ) {
	$stored_token = get_user_meta( $user_id, 'canwbe_confirmation_token', true );
	$expires      = get_user_meta( $user_id, 'canwbe_confirmation_expires', true );

	// The token is deleted on success, so opening the link again (double click,
	// a mail scanner that visited it first, a tracker redirect) must not look
	// like a failure to someone who is already subscribed.
	if ( empty( $stored_token )
		&& '1' === get_user_meta( $user_id, 'canwbe_email_confirmed', true )
		&& canwbe_is_list_subscriber( $user_id ) ) {
		return true;
	}

	if ( empty( $stored_token ) || ! hash_equals( $stored_token, (string) $token ) ) {
		return new WP_Error( 'invalid_token', __( 'Invalid confirmation link.', 'create-a-newsletter-with-the-block-editor' ) );
	}

	if ( $expires && time() > (int) $expires ) {
		return new WP_Error( 'expired_token', __( 'This confirmation link has expired. Please subscribe again.', 'create-a-newsletter-with-the-block-editor' ) );
	}

	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		return new WP_Error( 'invalid_user', __( 'User not found.', 'create-a-newsletter-with-the-block-editor' ) );
	}

	// Activate subscription without overwriting existing roles.
	// The list chosen by the form the user signed up with.
	$list_role      = canwbe_sanitize_list_role( get_user_meta( $user_id, 'canwbe_pending_list', true ) );
	$was_subscriber = canwbe_is_newsletter_subscriber( $user_id, $list_role );
	if ( ! $was_subscriber ) {
		$user->add_role( $list_role );
	}
	update_user_meta( $user_id, 'canwbe_email_confirmed', '1' );

	// Clean up confirmation meta.
	delete_user_meta( $user_id, 'canwbe_confirmation_token' );
	delete_user_meta( $user_id, 'canwbe_confirmation_expires' );
	delete_user_meta( $user_id, 'canwbe_pending_list' );

	// Generate unsubscribe token for future newsletters.
	canwbe_generate_unsubscribe_token( $user_id );

	canwbe_log( 'Subscriber confirmed', array(
		'user_id' => $user_id,
		'email'   => $user->user_email,
		'roles'   => $user->roles,
	) );

	/**
	 * Fires once a subscriber has confirmed their subscription.
	 *
	 * @since 1.11.0
	 *
	 * @param int  $user_id        Confirmed user ID.
	 * @param bool $was_subscriber Whether the user already had the subscriber role.
	 */
	do_action( 'canwbe_subscriber_confirmed', $user_id, $was_subscriber );

	return true;
}

/**
 * Log plugin events (always logs, not dependent on WP_DEBUG)
 */
function canwbe_log($message, $data = array()) {
    $log_message = 'CANWBE: ' . $message;
    if (!empty($data)) {
        $log_message .= ' - Data: ' . print_r($data, true);
    }
    error_log($log_message);
}
