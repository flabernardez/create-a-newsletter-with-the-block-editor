<?php
/**
 * Sending Health Notices
 *
 * Newsletter delivery depends on WP-Cron, which is not configured correctly on
 * every host. When it is not, a batch sits at "Queued for Sending" and nobody
 * finds out until someone opens Email Settings. These notices surface the two
 * situations that actually break delivery, right on the dashboard.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.11.0
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * How long a batch may go without progress before we warn about it.
 *
 * Longer than the recovery thresholds on purpose: recovery gets its chance
 * first, and the notice only fires when recovery is not working either.
 */
define('CANWBE_HEALTH_STALL_NOTICE', 15 * MINUTE_IN_SECONDS);

/**
 * How long the external cron may stay silent before we warn about it.
 */
define('CANWBE_HEALTH_CRON_SILENCE', 30 * MINUTE_IN_SECONDS);

/**
 * Find a batch that is stuck, if any.
 *
 * @since 1.11.0
 *
 * @return array|null Batch info with 'batch_id', 'status' and 'pending', or null.
 */
function canwbe_get_stuck_batch() {
    global $wpdb;

    if (!class_exists('CANWBE_Batch_Email_Sender')) {
        return null;
    }

    // Same cheap gate the recovery uses: no active batch, no query.
    if (!get_option(CANWBE_Batch_Email_Sender::ACTIVE_FLAG_OPTION)) {
        return null;
    }

    $batch_options = $wpdb->get_results(
        "SELECT option_name, option_value
        FROM {$wpdb->options}
        WHERE option_name LIKE 'canwbe_batch_%'
        AND option_name NOT LIKE 'canwbe_batch_logs'
        ORDER BY option_id DESC
        LIMIT 20"
    );

    foreach ($batch_options as $option) {
        $batch_data = maybe_unserialize($option->option_value);

        if (!is_array($batch_data) || empty($batch_data['status'])) {
            continue;
        }

        if (!in_array($batch_data['status'], array('queued', 'processing'), true)) {
            continue;
        }

        $pending = 0;
        if (!empty($batch_data['email_queue']) && is_array($batch_data['email_queue'])) {
            foreach ($batch_data['email_queue'] as $email) {
                if (isset($email['status']) && in_array($email['status'], array('pending', 'retry'), true)) {
                    $pending++;
                }
            }
        }

        if (!$pending) {
            continue;
        }

        $last_activity = CANWBE_Batch_Email_Sender::get_batch_last_activity($batch_data);
        if ((time() - $last_activity) < CANWBE_HEALTH_STALL_NOTICE) {
            continue;
        }

        return array(
            'batch_id' => str_replace('canwbe_batch_', '', $option->option_name),
            'status'   => $batch_data['status'],
            'pending'  => $pending,
        );
    }

    return null;
}

/**
 * Whether the site relies on an external cron that is not running.
 *
 * @since 1.11.0
 *
 * @return bool
 */
function canwbe_external_cron_is_silent() {
    if (!defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON) {
        // Pseudo-cron is still active, so page visits keep events moving.
        return false;
    }

    $last = (int) get_option('canwbe_last_external_cron', 0);

    return (0 === $last) || ((time() - $last) > CANWBE_HEALTH_CRON_SILENCE);
}

/**
 * Show the health notices in the admin.
 *
 * Each notice is throttled to once an hour so it does not nag on every screen.
 *
 * @since 1.11.0
 */
function canwbe_render_health_notices() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings_url = admin_url('admin.php?page=canwbe-email-settings');
    $debug_url    = admin_url('admin.php?page=canwbe-debug-batch');

    $stuck = canwbe_get_stuck_batch();
    if ($stuck && !get_transient('canwbe_health_notice_stalled')) {
        set_transient('canwbe_health_notice_stalled', 1, HOUR_IN_SECONDS);
        ?>
        <div class="notice notice-error is-dismissible">
            <p>
                <strong><?php esc_html_e('Newsletter stuck', 'create-a-newsletter-with-the-block-editor'); ?></strong>
                &mdash;
                <?php
                printf(
                    esc_html(
                        /* translators: %d: number of emails still waiting */
                        _n(
                            'A newsletter has %d email still waiting and has made no progress for a while.',
                            'A newsletter has %d emails still waiting and has made no progress for a while.',
                            $stuck['pending'],
                            'create-a-newsletter-with-the-block-editor'
                        )
                    ),
                    (int) $stuck['pending']
                );
                ?>
            </p>
            <p>
                <a href="<?php echo esc_url($debug_url); ?>" class="button button-primary"><?php esc_html_e('Open Debug Tools', 'create-a-newsletter-with-the-block-editor'); ?></a>
                <a href="<?php echo esc_url($settings_url); ?>" class="button"><?php esc_html_e('Check cron configuration', 'create-a-newsletter-with-the-block-editor'); ?></a>
            </p>
        </div>
        <?php
    }

    if (canwbe_external_cron_is_silent() && !get_transient('canwbe_health_notice_cron')) {
        set_transient('canwbe_health_notice_cron', 1, HOUR_IN_SECONDS);
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <strong><?php esc_html_e('Scheduled sending is not running', 'create-a-newsletter-with-the-block-editor'); ?></strong>
                &mdash;
                <?php esc_html_e('WP-Cron is disabled on this site and the external cron endpoint has not been called recently. Scheduled newsletters will not be sent on time.', 'create-a-newsletter-with-the-block-editor'); ?>
            </p>
            <p>
                <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary"><?php esc_html_e('Set up the cron job', 'create-a-newsletter-with-the-block-editor'); ?></a>
            </p>
        </div>
        <?php
    }
}
add_action('admin_notices', 'canwbe_render_health_notices');
