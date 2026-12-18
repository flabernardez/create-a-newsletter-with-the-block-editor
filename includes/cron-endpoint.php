<?php
/**
 * External Cron Endpoint
 *
 * Provides a secure URL for external cron services (e.g., cPanel)
 * to trigger newsletter batch processing independently of WP pseudo-cron.
 *
 * URL: https://yoursite.com/?canwbe_cron=1&token=SECURE_TOKEN
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generate a secure cron token on plugin activation
 */
function canwbe_generate_cron_token() {
    if (!get_option('canwbe_cron_token')) {
        $token = wp_generate_password(32, false);
        update_option('canwbe_cron_token', $token);
    }
}

/**
 * Regenerate cron token (for admin panel)
 *
 * @return string New token
 */
function canwbe_regenerate_cron_token() {
    $token = wp_generate_password(32, false);
    update_option('canwbe_cron_token', $token);
    return $token;
}

/**
 * Keep the cron response out of every cache layer.
 *
 * The cron job calls the same URL with the same token over and over. A page
 * cache that stores the first response will serve the rest from cache without
 * running PHP at all, so no batch gets processed and nothing looks broken from
 * the outside. LiteSpeed does exactly this by default.
 *
 * @since 1.11.0
 */
function canwbe_send_cron_nocache_headers() {
    nocache_headers();

    // Official LiteSpeed Cache API; a no-op when the plugin is not installed.
    do_action('litespeed_control_set_nocache', 'CANWBE cron endpoint');

    // Honoured by WP Rocket, W3 Total Cache, WP Super Cache and others.
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
}

/**
 * Handle external cron requests
 * Hooks into 'init' at priority 1 to process early, before template loading
 */
function canwbe_handle_cron_endpoint() {
    if (!isset($_GET['canwbe_cron']) || $_GET['canwbe_cron'] !== '1') {
        return;
    }

    // Before the token check, so rejected requests are not cached either.
    canwbe_send_cron_nocache_headers();

    // Validate token
    $provided_token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
    $stored_token = get_option('canwbe_cron_token', '');

    if (empty($stored_token) || !hash_equals($stored_token, $provided_token)) {
        // Record the rejection. Without this a cron job calling with an outdated
        // token looks exactly like no cron job at all, because the success
        // timestamp below is never reached. The token itself is not stored.
        update_option('canwbe_last_cron_rejected', time(), false);
        update_option('canwbe_cron_rejected_count', (int) get_option('canwbe_cron_rejected_count', 0) + 1, false);

        status_header(403);
        header('Content-Type: application/json');
        echo wp_json_encode(array('error' => 'Invalid token'));
        exit;
    }

    // Record that external cron is running
    update_option('canwbe_last_external_cron', time(), false);
    delete_option('canwbe_cron_rejected_count');

    $budget   = canwbe_get_cron_budget();
    $deadline = time() + $budget;

    $results = array(
        'timestamp'                 => current_time('mysql'),
        'budget_seconds'            => $budget,
        'max_execution_time'        => (int) ini_get('max_execution_time'),
        'cron_events_processed'     => 0,
        'missed_posts_published'    => 0,
        'batches_drained'           => 0,
        'emails_processed'          => 0,
        'stalled_batches_recovered' => 0,
        'pending_batches_found'     => 0,
    );

    // 1. Send newsletters before unrelated overdue WordPress tasks can use the
    // request budget. This also processes a batch just queued by the loopback.
    if (class_exists('CANWBE_Batch_Email_Sender')
        && method_exists('CANWBE_Batch_Email_Sender', 'drain_batches')) {
        $drain = CANWBE_Batch_Email_Sender::drain_batches($deadline);
        $results['batches_drained']  = $drain['batches'];
        $results['emails_processed'] = $drain['emails'];
    }

    // 2. Process overdue WP-Cron events DIRECTLY (bypass spawn_cron loopback).
    $results['cron_events_processed'] = canwbe_process_cron_events_directly($deadline);

    // 3. Publish any missed scheduled posts (safety net).
    $results['missed_posts_published'] = canwbe_publish_missed_posts();

    // 4. A scheduled post may have created a batch above, so drain it now.
    if (class_exists('CANWBE_Batch_Email_Sender')
        && method_exists('CANWBE_Batch_Email_Sender', 'drain_batches')) {
        $drain = CANWBE_Batch_Email_Sender::drain_batches($deadline);
        $results['batches_drained']  += $drain['batches'];
        $results['emails_processed'] += $drain['emails'];
    }

    // 5. Run stalled batch detection and recovery.
    if (class_exists('CANWBE_Batch_Email_Sender')
        && method_exists('CANWBE_Batch_Email_Sender', 'recover_stalled_batches')) {
        $recovery = CANWBE_Batch_Email_Sender::recover_stalled_batches();
        $results['stalled_batches_recovered'] = $recovery['recovered'];
        $results['pending_batches_found']     = $recovery['pending'];
    }

    header('Content-Type: application/json');
    status_header(200);
    echo wp_json_encode($results);
    exit;
}
add_action('init', 'canwbe_handle_cron_endpoint', 1);

/**
 * How many seconds the endpoint may spend chaining batches.
 *
 * Sending several batches in one request means staying alive for a while, and
 * how long that is allowed to be is the host's call. Reading the real limit
 * keeps PHP from killing the request halfway through a batch, which would leave
 * some emails sent and the batch state unsaved.
 *
 * @since 1.11.0
 *
 * @return int Seconds.
 */
function canwbe_get_cron_budget() {
    // Many hosts allow raising this at runtime; harmless where they do not.
    @set_time_limit(180);

    $limit = (int) ini_get('max_execution_time');

    // No limit at all (CLI, or the host lets it run): keep the original budget.
    if ($limit <= 0) {
        $budget = 120;
    } else {
        // Leave room for bootstrapping WordPress, for the last batch to finish
        // its wp_mail() calls, and for the response itself.
        $budget = min(120, (int) floor($limit * 0.7));
    }

    return (int) apply_filters('canwbe_cron_budget', $budget, $limit);
}

/**
 * Process overdue WP-Cron events directly, without spawn_cron() loopback.
 *
 * wp_cron() relies on spawn_cron() which sends an HTTP request back to
 * wp-cron.php. This fails on many hosts when DISABLE_WP_CRON is true.
 * This function processes events inline instead.
 *
 * @param int|null $deadline Unix timestamp to stop at. Defaults to the budget.
 * @return int Number of events processed
 */
function canwbe_process_cron_events_directly($deadline = null) {
    if (null === $deadline) {
        $deadline = time() + canwbe_get_cron_budget();
    }

    $processed = 0;

    // Loop: re-read cron array each iteration to catch newly scheduled events
    while (time() < $deadline) {
        $crons = _get_cron_array();
        if (empty($crons) || !is_array($crons)) {
            break;
        }

        $gmt_time = microtime(true);
        $found_overdue = false;

        foreach ($crons as $timestamp => $cronhooks) {
            if ($timestamp > $gmt_time) {
                break;
            }

            foreach ($cronhooks as $hook => $args) {
                foreach ($args as $sig => $data) {
                    $found_overdue = true;
                    $schedule = $data['schedule'];

                    if ($schedule) {
                        $new_args = array($timestamp, $schedule, $hook, $data['args']);
                        call_user_func_array('wp_reschedule_event', $new_args);
                    }

                    wp_unschedule_event($timestamp, $hook, $data['args']);
                    do_action_ref_array($hook, $data['args']);
                    $processed++;
                }
            }
        }

        // Nothing else is due. Pending batches are not worth sleeping for:
        // drain_batches() runs them directly instead of waiting out
        // their 30 second delay.
        if (!$found_overdue) {
            break;
        }
    }

    return $processed;
}

/**
 * Publish any posts with missed schedules.
 *
 * Finds posts with post_status = 'future' and post_date <= now,
 * and publishes them. This covers newsletters and any other post type.
 *
 * @return int Number of posts published
 */
function canwbe_publish_missed_posts() {
    global $wpdb;

    $missed = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
            WHERE post_status = 'future'
            AND post_date_gmt <= %s
            LIMIT 20",
            current_time('mysql', true)
        )
    );

    if (empty($missed)) {
        return 0;
    }

    $published = 0;
    foreach ($missed as $post) {
        wp_publish_post($post->ID);
        $published++;
        error_log('CANWBE CRON: Published missed schedule post ID ' . $post->ID);
    }

    return $published;
}

/**
 * Ensure cron token exists on upgrade (for existing installations)
 */
function canwbe_maybe_upgrade_cron_token() {
    $current_version = get_option('canwbe_db_version', '0');
    if (version_compare($current_version, '1.8.0', '<')) {
        canwbe_generate_cron_token();
        update_option('canwbe_db_version', '1.8.0');
    }
}
add_action('admin_init', 'canwbe_maybe_upgrade_cron_token');
