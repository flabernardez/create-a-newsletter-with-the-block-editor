<?php
/**
 * Pages Management
 *
 * Handles creation and management of newsletter-related pages
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Create necessary pages on plugin activation
 */
function canwbe_create_pages() {
    canwbe_create_unsubscribe_page();
    canwbe_create_subscriber_dashboard_page();
}

/**
 * Create unsubscribe confirmation page
 */
function canwbe_create_unsubscribe_page() {
    $unsubscribe_page = get_page_by_path('unsubscribe');

    if (!$unsubscribe_page) {
        $unsubscribe_page = array(
            'post_title'    => esc_html__('Unsubscribe', 'create-a-newsletter-with-the-block-editor'),
            'post_name'     => 'unsubscribe',
            'post_content'  => esc_html__('You have successfully unsubscribed from this newsletter.', 'create-a-newsletter-with-the-block-editor'),
            'post_status'   => 'publish',
            'post_type'     => 'page',
        );
        $unsubscribe_page_id = wp_insert_post($unsubscribe_page);
    } else {
        $unsubscribe_page_id = $unsubscribe_page->ID;
    }

    // Store the ID of the unsubscribe page
    update_option('canwbe_unsubscribe_page_id', $unsubscribe_page_id);
}

/**
 * Create subscriber dashboard page
 */
function canwbe_create_subscriber_dashboard_page() {
    $dashboard_page = get_page_by_path('subscriber-dashboard');

    if (!$dashboard_page) {
        // Content with blocks for the dashboard page
        $dashboard_content = '
            <!-- wp:paragraph -->
            <p>' . esc_html__('To unsubscribe from the newsletter, click the button below:', 'create-a-newsletter-with-the-block-editor') . '</p>
            <!-- /wp:paragraph -->

            <!-- wp:button -->
            <div class="wp-block-button">
                <a class="wp-block-button__link" href="{{unsubscribe_link}}">' . esc_html__('Unsubscribe', 'create-a-newsletter-with-the-block-editor') . '</a>
            </div>
            <!-- /wp:button -->
        ';

        $dashboard_page = array(
            'post_title'    => esc_html__('Subscriber Dashboard', 'create-a-newsletter-with-the-block-editor'),
            'post_name'     => 'subscriber-dashboard',
            'post_content'  => $dashboard_content,
            'post_status'   => 'publish',
            'post_type'     => 'page',
        );
        $dashboard_page_id = wp_insert_post($dashboard_page);
    } else {
        $dashboard_page_id = $dashboard_page->ID;
    }

    // Store the ID of the subscriber dashboard page
    update_option('canwbe_dashboard_page_id', $dashboard_page_id);
}

/**
 * Replace the placeholder with the actual unsubscribe link
 */
function canwbe_replace_unsubscribe_link($content) {
    if (is_page() && is_user_logged_in()) {
        $user_id = get_current_user_id();
        $unsubscribe_url = wp_nonce_url( home_url( '/unsubscribe/?user_id=' . $user_id ), 'canwbe_unsubscribe_' . $user_id );
        $content = str_replace('{{unsubscribe_link}}', $unsubscribe_url, $content);
    }
    return $content;
}
add_filter('the_content', 'canwbe_replace_unsubscribe_link');

/**
 * Handle unsubscribe requests
 */
function canwbe_handle_unsubscribe_request() {
    if (is_page('unsubscribe') && isset($_GET['user_id'])) {
        $user_id = intval($_GET['user_id']);
        $current_user_id = get_current_user_id();

        if ( $user_id && $user_id === $current_user_id && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'canwbe_unsubscribe_' . $user_id ) ) {
            $user = get_user_by('id', $user_id);

            if ( $user && canwbe_is_list_subscriber( $user_id ) ) {
                // Unsubscribing must never delete a WordPress or customer account.
                $roles = canwbe_is_newsletter_subscriber( $user_id ) ? array( canwbe_get_default_list_role() ) : array_keys( canwbe_get_user_lists( $user ) );
                foreach ( $roles as $role ) {
                    $user->remove_role( $role );
                }
                delete_user_meta( $user_id, 'canwbe_unsubscribe_token' );
                delete_user_meta( $user_id, 'cnfw_unsubscribe_token' );

                // Redirect to unsubscribe confirmation page
                wp_redirect(home_url('/unsubscribe/'));
                exit;
            } else {
                echo '<p>' . esc_html__('Invalid request or user not found.', 'create-a-newsletter-with-the-block-editor') . '</p>';
            }
        } else {
            echo '<p>' . esc_html__('You do not have permission to perform this action.', 'create-a-newsletter-with-the-block-editor') . '</p>';
        }

        exit;
    }
}
add_action('template_redirect', 'canwbe_handle_unsubscribe_request');

/**
 * Handle email login and redirect to subscriber dashboard
 */
function canwbe_handle_email_login() {
    $legacy = isset( $_GET['cnfw_login'] );
    $flag   = $legacy ? 'cnfw_login' : 'canwbe_login';
    canwbe_maybe_recover_fragment_params( $flag );

    if ( isset( $_GET[ $flag ], $_GET['user_id'], $_GET['token'] ) && is_string( $_GET['token'] ) ) {
        $user_id = absint( $_GET['user_id'] );
        $token   = sanitize_text_field( wp_unslash( $_GET['token'] ) );

        $stored_token = get_user_meta( $user_id, $legacy ? 'cnfw_unsubscribe_token' : 'canwbe_unsubscribe_token', true );
        $user         = get_userdata( $user_id );

        if ( $user && $token && is_string( $stored_token ) && hash_equals( $stored_token, $token )
            && canwbe_is_list_subscriber( $user_id )
            && ! array_diff( $user->roles, array_keys( canwbe_get_list_roles() ), array( 'subscriber' ) )
            && ! array_diff( array_keys( array_filter( $user->allcaps ) ), $user->roles, array( 'read', 'level_0' ) )
            && ! is_super_admin( $user_id ) ) {
            // Temporarily log in the user
            wp_set_current_user($user_id);
            wp_set_auth_cookie($user_id);

            // Redirect to subscriber dashboard
            wp_redirect(home_url('/subscriber-dashboard/'));
            exit;
        } else {
            wp_redirect(home_url('/invalid-token/')); // Redirect to error page or handle invalid token
            exit;
        }
    }
}
add_action('template_redirect', 'canwbe_handle_email_login');

/**
 * Handle email confirmation for double opt-in
 */
function canwbe_handle_email_confirmation() {
	canwbe_maybe_recover_fragment_params( 'canwbe_confirm' );

	if ( ! isset( $_GET['canwbe_confirm'], $_GET['user_id'], $_GET['token'] ) ) {
		return;
	}

	$user_id = intval( $_GET['user_id'] );
	$token   = sanitize_text_field( $_GET['token'] );

	$result = canwbe_confirm_subscriber( $user_id, $token );

	if ( is_wp_error( $result ) ) {
		$error_code = $result->get_error_code();

		if ( 'expired_token' === $error_code ) {
			wp_die(
				'<h1>' . esc_html__( 'Link Expired', 'create-a-newsletter-with-the-block-editor' ) . '</h1>' .
				'<p>' . esc_html( $result->get_error_message() ) . '</p>',
				esc_html__( 'Confirmation Failed', 'create-a-newsletter-with-the-block-editor' ),
				array( 'response' => 410 )
			);
		}

		wp_die(
			'<h1>' . esc_html__( 'Confirmation Failed', 'create-a-newsletter-with-the-block-editor' ) . '</h1>' .
			'<p>' . esc_html( $result->get_error_message() ) . '</p>',
			esc_html__( 'Confirmation Failed', 'create-a-newsletter-with-the-block-editor' ),
			array( 'response' => 400 )
		);
	}

	$site_name = get_bloginfo( 'name' );

	wp_die(
		'<h1>' . esc_html__( 'Subscription Confirmed!', 'create-a-newsletter-with-the-block-editor' ) . '</h1>' .
		'<p>' . sprintf(
			/* translators: %s: site name */
			esc_html__( 'Thank you! Your subscription to %s has been confirmed. You will now receive our newsletters.', 'create-a-newsletter-with-the-block-editor' ),
			'<strong>' . esc_html( $site_name ) . '</strong>'
		) . '</p>' .
		'<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Go to homepage', 'create-a-newsletter-with-the-block-editor' ) . '</a></p>',
		esc_html__( 'Subscription Confirmed', 'create-a-newsletter-with-the-block-editor' ),
		array( 'response' => 200 )
	);
}
add_action( 'template_redirect', 'canwbe_handle_email_confirmation' );

/**
 * Rescues email links whose ampersands arrived as `&#038;`.
 *
 * Emails sent before 1.18.2 escaped their links with esc_url(), and link
 * trackers pass that through verbatim, so `user_id` and `token` end up in the
 * URL fragment, which the browser never sends. Only the browser can read the
 * fragment, so a minimal page moves those values back into the query string.
 *
 * @since 1.18.2
 *
 * @param string $flag Query parameter that identifies the link type.
 */
function canwbe_maybe_recover_fragment_params( $flag ) {
	if ( ! isset( $_GET[ $flag ] ) || isset( $_GET['user_id'] ) ) {
		return;
	}

	nocache_headers();
	?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<script>
( function () {
	var hash = window.location.hash;
	if ( hash.indexOf( 'user_id=' ) === -1 ) {
		return;
	}
	var params = hash.replace( /^#/, '&' ).replace( /&?#038;|&amp;/g, '&' ).replace( /^&?038;/, '&' );
	window.location.replace( window.location.pathname + window.location.search + params );
} )();
</script>
</head>
<body>
<p><?php esc_html_e( 'Invalid link.', 'create-a-newsletter-with-the-block-editor' ); ?></p>
</body>
</html>
	<?php
	exit;
}
