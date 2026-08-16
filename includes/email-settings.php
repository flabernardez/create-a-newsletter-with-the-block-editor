<?php
/**
 * Email Settings Management
 *
 * Handles email sender configuration and settings
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Sender address for newsletter emails.
 *
 * Returns the incoming address untouched unless one is configured, so whatever
 * the site's SMTP plugin has verified with its provider keeps working. This used
 * to force info@{domain}, which silently overrode a verified sender and put
 * delivery at risk.
 *
 * @since 1.17.0 Only overrides when canwbe_from_email is set.
 *
 * @param string $email Address WordPress or the SMTP plugin resolved.
 * @return string Address to send from.
 */
function canwbe_set_mail_from($email) {
    $configured = get_option('canwbe_from_email', '');

    if (!empty($configured) && is_email($configured)) {
        return $configured;
    }

    return $email;
}

/**
 * Sender name for newsletter emails.
 *
 * Uses the newsletter excerpt, which this plugin treats as the sender field,
 * falling back to the site name.
 *
 * @since 1.11.0
 */
function canwbe_set_mail_from_name($name) {
    $from_name = canwbe_current_from_name();

    return !empty($from_name) ? $from_name : get_bloginfo('name');
}

/**
 * Apply custom email and name only when sending newsletters
 */
function canwbe_set_sender_for_newsletter($new_status, $old_status, $post) {
    if ($post->post_type === 'newsletter' && $new_status === 'publish' && $old_status !== 'publish') {
        canwbe_current_from_name(canwbe_get_newsletter_from_name($post));

        add_filter('wp_mail_from', 'canwbe_set_mail_from');
        add_filter('wp_mail_from_name', 'canwbe_set_mail_from_name');
    }
}

// Hook into the newsletter sending function to apply filters
add_action('transition_post_status', 'canwbe_set_sender_for_newsletter', 5, 3);

/**
 * Remove filters after sending email to prevent affecting other emails
 */
function canwbe_remove_sender_filters() {
    remove_filter('wp_mail_from', 'canwbe_set_mail_from');
    remove_filter('wp_mail_from_name', 'canwbe_set_mail_from_name');
}
add_action('wp_mail_succeeded', 'canwbe_remove_sender_filters');
add_action('wp_mail_failed', 'canwbe_remove_sender_filters');
