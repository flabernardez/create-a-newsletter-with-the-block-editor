<?php
/**
 * Batch Email Sender System
 *
 * Sends newsletter emails in batches to prevent server overload
 * Compatible with WP Mail SMTP logging
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class CANWBE_Batch_Email_Sender {

    /**
     * Configuration constants
     */
    const BATCH_SIZE = 10;          // Number of emails per batch
    const BATCH_DELAY = 30;         // Seconds between batches, cron fallback only
    const EMAIL_DELAY = 1;          // Seconds between individual emails
    const MAX_RETRIES = 3;          // Maximum retry attempts per email
    const RETRY_DELAY = 300;        // Seconds before retry (5 minutes)

    // The external cron runs once per minute. A processing batch gets one full
    // cron budget plus a one-minute margin before recovery takes over.
    const STALL_THRESHOLD_QUEUED = 120;      // Seconds
    const STALL_THRESHOLD_PROCESSING = 180;  // Seconds

    // Autoloaded flag telling recovery whether it is worth querying wp_options.
    const ACTIVE_FLAG_OPTION = 'canwbe_has_active_batches';

    // Guards against two overlapping cron hits mailing the same batch twice.
    const DRAIN_LOCK_OPTION = 'canwbe_drain_lock';
    const DRAIN_LOCK_TTL    = 180; // Seconds before a lock counts as abandoned.

    /**
     * Initialize the batch email system
     */
    public static function init() {
        // Hook for processing batches
        add_action('canwbe_process_email_batch', array(__CLASS__, 'process_email_batch'));

        // Hook for retrying failed emails
        add_action('canwbe_retry_failed_emails', array(__CLASS__, 'retry_failed_emails'));

        // Admin page hooks
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));

        // Stalled batch recovery on any page load, admin or front end (throttled).
        // Cron is not always configured, so recovery cannot depend on someone
        // opening the dashboard.
        add_action('init', array(__CLASS__, 'maybe_recover_stalled_batches'), 20);

        // AJAX hooks for admin interface - UPDATED
        add_action('wp_ajax_canwbe_cancel_batch', array(__CLASS__, 'ajax_cancel_batch'));
        add_action('wp_ajax_canwbe_cancel_and_restart_batch', array(__CLASS__, 'ajax_cancel_and_restart_batch')); // NEW
        add_action('wp_ajax_canwbe_resume_batch', array(__CLASS__, 'ajax_resume_batch'));
        add_action('wp_ajax_canwbe_get_batch_status', array(__CLASS__, 'ajax_get_batch_status'));

        // Hook to clean old batch data
        add_action('canwbe_cleanup_old_batches', array(__CLASS__, 'cleanup_old_batches'));
        if (!wp_next_scheduled('canwbe_cleanup_old_batches')) {
            wp_schedule_event(time(), 'daily', 'canwbe_cleanup_old_batches');
        }
    }

    /**
     * Safely initialize batch data with all required keys (ADD THIS TO CANWBE_Batch_Email_Sender class)
     */
    private static function initialize_batch_data($batch_data = array()) {
        $defaults = array(
            'post_id' => 0,
            'batch_id' => '',
            'total_emails' => 0,
            'sent_emails' => 0,
            'failed_emails' => 0,
            'status' => 'queued',
            'created_at' => current_time('mysql'),
            'started_at' => null,
            'completed_at' => null,
            'current_batch' => 0,
            'email_queue' => array(),
            // Shared body, stored once; each queued email only keeps its footer.
            'message' => '',
            'last_sent_email' => null,
            'last_sent_user_id' => null,
            'last_recovery' => null
        );

        return wp_parse_args($batch_data, $defaults);
    }

    /**
     * UPDATED: Queue newsletter for batch sending (with safe initialization)
     */
    public static function queue_newsletter($post_id, $subscribers, $subject, $message, $headers, $unsubscribe_message, $from_name = '', $metadata = array()) {
        $batch_id_prefix = !empty($metadata['batch_id_prefix']) ? sanitize_key($metadata['batch_id_prefix']) : 'newsletter';
        $batch_id = $batch_id_prefix . '_' . $post_id . '_' . time();

        // Sending happens later from cron, so the sender name travels with the batch.
        if (empty($from_name)) {
            $from_name = canwbe_get_newsletter_from_name(get_post($post_id));
        }

        // Prepare email queue
        $email_queue = array();
        foreach ($subscribers as $subscriber) {
            $email_queue[] = array(
                'to' => sanitize_email($subscriber->user_email),
                'user_id' => $subscriber->ID,
                'subject' => $subject,
                'footer' => self::get_unsubscribe_footer($subscriber->ID, $unsubscribe_message),
                'headers' => $headers,
                'from_name' => $from_name,
                'status' => 'pending',
                'attempts' => 0,
                'last_attempt' => null,
                'error_message' => null
            );

            if (!empty($metadata['catchup_newsletter_id'])) {
                $email_queue[count($email_queue) - 1]['catchup_newsletter_id'] = (int) $metadata['catchup_newsletter_id'];
            }
        }

        // Store batch data with safe initialization - FIXED
        $batch_data = self::initialize_batch_data(array(
            'post_id' => $post_id,
            'batch_id' => $batch_id,
            'total_emails' => count($email_queue),
            'email_queue' => $email_queue,
            'message' => $message,
            'delivery_type' => !empty($metadata['delivery_type']) ? sanitize_key($metadata['delivery_type']) : 'newsletter',
            'subscriber_email' => !empty($metadata['subscriber_email']) ? sanitize_email($metadata['subscriber_email']) : ''
        ));

        update_option('canwbe_batch_' . $batch_id, $batch_data);

        // Let recovery know there is something worth looking at.
        update_option(self::ACTIVE_FLAG_OPTION, 1);

        // Schedule first batch
        wp_schedule_single_event(time() + 5, 'canwbe_process_email_batch', array($batch_id));

        // Log batch creation
        self::log_batch_event($batch_id, 'Batch created', array(
            'total_emails' => count($email_queue),
            'post_id' => $post_id
        ));

        // Small sends should not wait for the next WP-Cron or external cron hit.
        // They still use the same batch pipeline, so their delivery status remains
        // visible in Email Batches.
        if (count($email_queue) <= self::get_batch_size()) {
            self::process_email_batch($batch_id);
            wp_clear_scheduled_hook('canwbe_process_email_batch', array($batch_id));
        }

        return $batch_id;
    }

    /**
     * Queue the latest newsletter for a newly confirmed subscriber.
     *
     * @since 1.10.5
     *
     * @param WP_Post $post       Newsletter post.
     * @param WP_User $subscriber Confirmed subscriber.
     * @return string Batch ID.
     */
    public static function queue_catchup_newsletter($post, $subscriber) {
        $email_data = canwbe_prepare_email_content($post);

        return self::queue_newsletter(
            $post->ID,
            array($subscriber),
            $email_data['subject'],
            $email_data['message'],
            $email_data['headers'],
            $email_data['unsubscribe_message'],
            $email_data['from_name'],
            array(
                'delivery_type' => 'subscriber_catchup',
                'batch_id_prefix' => 'catchup',
                'subscriber_email' => $subscriber->user_email,
                'catchup_newsletter_id' => $post->ID
            )
        );
    }

    /**
     * UPDATED: Process a batch of emails (ensure proper status updates)
     *
     * @param string $batch_id Batch identifier.
     * @param bool   $chained  True when called from drain_batches(), which runs
     *                         the next batch itself instead of waiting for cron.
     *                         Suppresses scheduling so the two do not collide.
     * @return string One of 'more', 'done', 'retry', 'cancelled' or 'missing'.
     */
    public static function process_email_batch($batch_id, $chained = false) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if (!$batch_data || !is_array($batch_data)) {
            return 'missing';
        }

        // Initialize batch data safely
        $batch_data = self::initialize_batch_data($batch_data);

        if ($batch_data['status'] === 'cancelled') {
            return 'cancelled';
        }

        // Update status if first batch - ENSURE THIS HAPPENS
        if ($batch_data['status'] === 'queued' || $batch_data['status'] === 'unknown' || empty($batch_data['status'])) {
            $batch_data['status'] = 'processing';
            $batch_data['started_at'] = current_time('mysql');

            // Save immediately to ensure status is updated
            update_option('canwbe_batch_' . $batch_id, $batch_data);

            self::log_batch_event($batch_id, 'Status updated to processing');
        }

        // Rest of the function remains the same...
        $emails_to_process = array_slice(
            array_filter($batch_data['email_queue'], function($email) {
                return isset($email['status']) && $email['status'] === 'pending';
            }),
            0,
            self::get_batch_size()
        );

        if (empty($emails_to_process)) {
            self::complete_batch($batch_id, $batch_data);
            return 'done';
        }

        self::log_batch_event($batch_id, 'Processing batch', array(
            'emails_in_batch' => count($emails_to_process),
            'current_status' => $batch_data['status']
        ));

        // Process each email in the batch
        foreach ($emails_to_process as $index => $email_data) {
            $email_data['message'] = self::build_email_message($batch_data, $email_data);
            $tracking = canwbe_stats_prepare($batch_data['post_id'], $email_data['user_id'], $email_data['message']);
            $success = self::send_single_email($email_data);
            if ($success && $tracking) {
                canwbe_stats_sent($batch_data['post_id'], $tracking);
            }

            // Update email status in queue
            foreach ($batch_data['email_queue'] as &$queue_email) {
                if (isset($queue_email['to']) && isset($queue_email['user_id']) &&
                    $queue_email['to'] === $email_data['to'] &&
                    $queue_email['user_id'] === $email_data['user_id']) {

                    $queue_email['attempts'] = isset($queue_email['attempts']) ? $queue_email['attempts'] + 1 : 1;
                    $queue_email['last_attempt'] = current_time('mysql');

                    if ($success) {
                        $queue_email['status'] = 'sent';
                        $batch_data['sent_emails']++;

                        if (!empty($queue_email['catchup_newsletter_id'])) {
                            update_user_meta($queue_email['user_id'], CANWBE_CATCHUP_META, (int) $queue_email['catchup_newsletter_id']);
                            if (function_exists('canwbe_track_newsletter_sent')) {
                                canwbe_track_newsletter_sent($queue_email['user_id'], (int) $queue_email['catchup_newsletter_id']);
                            }
                        }

                        // Track last sent email for restart functionality
                        $batch_data['last_sent_email'] = $email_data['to'];
                        $batch_data['last_sent_user_id'] = $email_data['user_id'];

                        self::log_email_success($batch_id, $email_data);
                    } else {
                        $max_retries = self::get_max_retries();
                        if ($queue_email['attempts'] >= $max_retries) {
                            $queue_email['status'] = 'failed';
                            $batch_data['failed_emails']++;

                            self::log_email_failure($batch_id, $email_data, 'Max retries reached');
                        } else {
                            $queue_email['status'] = 'retry';
                            $queue_email['error_message'] = 'Failed to send, will retry';

                            self::log_email_failure($batch_id, $email_data, 'Will retry');
                        }
                    }
                    break;
                }
            }
            unset($queue_email);

            // Persist every result so the admin progress stays accurate and a
            // terminated request cannot lose an entire partially sent batch.
            $batch_data['status'] = 'processing';
            update_option('canwbe_batch_' . $batch_id, $batch_data);

            // Small delay between individual emails, so a large newsletter does
            // not look like a burst to the SMTP provider.
            $email_delay = self::get_email_delay();
            if ($email_delay > 0 && $index < count($emails_to_process) - 1) {
                sleep($email_delay);
            }
        }

        // Update batch data with confirmed processing status
        $batch_data['current_batch']++;
        $batch_data['status'] = 'processing'; // Ensure status remains processing
        update_option('canwbe_batch_' . $batch_id, $batch_data);

        // Schedule next batch if needed
        $pending_emails = array_filter($batch_data['email_queue'], function($email) {
            return isset($email['status']) && $email['status'] === 'pending';
        });

        if (!empty($pending_emails)) {
            // When chained, the caller runs the next batch straight away and
            // schedules a fallback event only if it runs out of time.
            if (!$chained) {
                wp_schedule_single_event(time() + self::get_batch_delay(), 'canwbe_process_email_batch', array($batch_id));

                self::log_batch_event($batch_id, 'Next batch scheduled', array(
                    'pending_emails' => count($pending_emails),
                    'delay' => self::get_batch_delay()
                ));
            }

            return 'more';
        }

        // Schedule retry for failed emails
        $retry_emails = array_filter($batch_data['email_queue'], function($email) {
            return isset($email['status']) && $email['status'] === 'retry';
        });

        if (!empty($retry_emails)) {
            wp_schedule_single_event(time() + self::RETRY_DELAY, 'canwbe_retry_failed_emails', array($batch_id));

            self::log_batch_event($batch_id, 'Retry scheduled', array(
                'retry_emails' => count($retry_emails)
            ));

            return 'retry';
        }

        self::complete_batch($batch_id, $batch_data);

        return 'done';
    }

    /**
     * Send every pending batch back to back until the deadline.
     *
     * One cron hit used to move one batch, because the next one was scheduled
     * for time() + BATCH_DELAY and was not due yet. With a cron every 30 minutes
     * that turned a nine minute job into seven hours. Waiting on the clock is
     * pointless while we already hold a live request: this drains the queue in
     * place and only hands the remainder back to cron when time runs out.
     *
     * The per-email delay stays, so the SMTP provider still sees a steady rate
     * rather than a burst.
     *
     * @since 1.11.0
     *
     * @param int $deadline Unix timestamp to stop at.
     * @return array {
     *     @type int $batches Batches processed.
     *     @type int $emails  Emails sent or definitively failed.
     * }
     */
    public static function drain_batches($deadline) {
        global $wpdb;

        $results = array('batches' => 0, 'emails' => 0);

        // Same cheap gate recovery uses: nothing active, no query.
        if (!get_option(self::ACTIVE_FLAG_OPTION)) {
            return $results;
        }

        // A drain can outlive the gap between two cron hits, and two of them on
        // the same batch would mail some subscribers twice. Duplicates are the
        // one failure worth locking against.
        if (!self::acquire_drain_lock()) {
            return $results;
        }

        $rows = $wpdb->get_results(
            "SELECT option_name
            FROM {$wpdb->options}
            WHERE option_name LIKE 'canwbe_batch_%'
            AND option_name NOT LIKE 'canwbe_batch_logs'
            ORDER BY option_id ASC
            LIMIT 50"
        );

        foreach ($rows as $row) {
            $batch_id     = str_replace('canwbe_batch_', '', $row->option_name);
            $last_outcome = null;

            while (time() < $deadline) {
                $batch_data = get_option($row->option_name);

                if (!is_array($batch_data)) {
                    break;
                }

                $batch_data = self::initialize_batch_data($batch_data);

                if (!in_array($batch_data['status'], array('queued', 'processing'), true)) {
                    break;
                }

                $has_pending = false;
                foreach ($batch_data['email_queue'] as $email) {
                    if (isset($email['status']) && 'pending' === $email['status']) {
                        $has_pending = true;
                        break;
                    }
                }

                if (!$has_pending) {
                    break;
                }

                // Any event still queued for this batch would only repeat the
                // work we are about to do here.
                wp_clear_scheduled_hook('canwbe_process_email_batch', array($batch_id));

                $before = (int) $batch_data['sent_emails'] + (int) $batch_data['failed_emails'];

                $last_outcome = self::process_email_batch($batch_id, true);
                $results['batches']++;

                $after = get_option($row->option_name);
                if (is_array($after) && isset($after['sent_emails'], $after['failed_emails'])) {
                    $results['emails'] += max(0, ((int) $after['sent_emails'] + (int) $after['failed_emails']) - $before);
                }

                if ('more' !== $last_outcome) {
                    break;
                }
            }

            // Out of time with work left: cron picks it up from here.
            if ('more' === $last_outcome) {
                wp_schedule_single_event(
                    time() + self::get_batch_delay(),
                    'canwbe_process_email_batch',
                    array($batch_id)
                );

                self::log_batch_event($batch_id, 'Drain paused, next batch scheduled', array(
                    'batches_this_run' => $results['batches'],
                ));
            }
        }

        self::release_drain_lock();

        return $results;
    }

    /**
     * Take the drain lock, or report that someone else holds it.
     *
     * add_option() is atomic here because option_name carries a unique index,
     * so two simultaneous requests cannot both succeed. A lock left behind by a
     * request the server killed expires on its own.
     *
     * @since 1.11.0
     *
     * @return bool True when the lock was acquired.
     */
    private static function acquire_drain_lock() {
        if (add_option(self::DRAIN_LOCK_OPTION, time(), '', 'no')) {
            return true;
        }

        $held_since = (int) get_option(self::DRAIN_LOCK_OPTION);

        if ((time() - $held_since) < self::DRAIN_LOCK_TTL) {
            return false;
        }

        // Stale: the holder died without releasing it.
        update_option(self::DRAIN_LOCK_OPTION, time(), false);

        return true;
    }

    /**
     * Release the drain lock.
     *
     * @since 1.11.0
     */
    private static function release_drain_lock() {
        delete_option(self::DRAIN_LOCK_OPTION);
    }

    /**
     * Builds the footer with the personal unsubscribe link.
     *
     * @since 1.20.3
     *
     * @param int    $user_id             Subscriber ID.
     * @param string $unsubscribe_message Link text.
     * @return string Footer HTML.
     */
    private static function get_unsubscribe_footer($user_id, $unsubscribe_message) {
        $token     = canwbe_generate_unsubscribe_token($user_id);
        $login_url = canwbe_email_href(home_url('/?canwbe_login=1&user_id=' . $user_id . '&token=' . $token));

        return '<p><a href="' . $login_url . '">' . esc_html($unsubscribe_message) . '</a></p>';
    }

    /**
     * Assembles the final HTML for one queued email.
     *
     * The body used to be copied into every queued email, so a batch of 850
     * subscribers became a 15 MB option that overflowed the object cache. It is
     * now stored once per batch. Batches queued before 1.20.3 still carry the
     * full message per email and are sent as they are.
     *
     * @since 1.20.3
     *
     * @param array $batch_data Batch data.
     * @param array $email_data Queued email.
     * @return string Email HTML.
     */
    private static function build_email_message($batch_data, $email_data) {
        if (!empty($email_data['message'])) {
            return $email_data['message'];
        }

        return canwbe_append_email_footer_content(
            $batch_data['message'],
            isset($email_data['footer']) ? $email_data['footer'] : ''
        );
    }

    /**
     * Send a single email
     */
    private static function send_single_email($email_data) {
        try {
            // Cron runs outside the publish request, so the sender name is
            // re-applied here from the queued data.
            $has_from_name = !empty($email_data['from_name']);
            add_filter('wp_mail_from', 'canwbe_set_mail_from');
            if ($has_from_name) {
                canwbe_current_from_name($email_data['from_name']);
                add_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');
            }

            $success = wp_mail(
                $email_data['to'],
                $email_data['subject'],
                $email_data['message'],
                $email_data['headers']
            );

            if ($has_from_name) {
                remove_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');
                canwbe_current_from_name('');
            }
            remove_filter('wp_mail_from', 'canwbe_set_mail_from');

            // Check if WP Mail SMTP is active and get detailed results
            if (function_exists('wp_mail_smtp')) {
                $wp_mail_smtp = wp_mail_smtp();
                if ($wp_mail_smtp && method_exists($wp_mail_smtp, 'get_processor')) {
                    $processor = $wp_mail_smtp->get_processor();
                    if ($processor && method_exists($processor, 'get_response')) {
                        // Additional logging for WP Mail SMTP compatibility
                        $response = $processor->get_response();
                        if (!empty($response)) {
                            error_log('CANWBE WP Mail SMTP Response: ' . print_r($response, true));
                        }
                    }
                }
            }

            return $success;

        } catch (Exception $e) {
            remove_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');
            remove_filter('wp_mail_from', 'canwbe_set_mail_from');
            canwbe_current_from_name('');

            error_log('CANWBE Email sending exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retry failed emails
     */
    public static function retry_failed_emails($batch_id) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if (!$batch_data || $batch_data['status'] === 'cancelled') {
            return;
        }

        // Reset retry emails to pending
        foreach ($batch_data['email_queue'] as &$email) {
            if ($email['status'] === 'retry') {
                $email['status'] = 'pending';
            }
        }

        update_option('canwbe_batch_' . $batch_id, $batch_data);

        // Schedule processing
        wp_schedule_single_event(time() + 5, 'canwbe_process_email_batch', array($batch_id));

        self::log_batch_event($batch_id, 'Retrying failed emails');
    }

    /**
     * Complete batch processing
     */
    private static function complete_batch($batch_id, $batch_data) {
        $batch_data['status'] = 'completed';
        $batch_data['completed_at'] = current_time('mysql');

        update_option('canwbe_batch_' . $batch_id, $batch_data);

        self::log_batch_event($batch_id, 'Batch completed', array(
            'sent' => $batch_data['sent_emails'],
            'failed' => $batch_data['failed_emails'],
            'total' => $batch_data['total_emails']
        ));

        // Send admin notification if there were failures
        if ($batch_data['failed_emails'] > 0) {
            self::send_admin_notification($batch_id, $batch_data);
        }
    }

    /**
     * Cancel a batch
     */
    public static function cancel_batch($batch_id) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if ($batch_data) {
            $batch_data['status'] = 'cancelled';
            $batch_data['completed_at'] = current_time('mysql');

            update_option('canwbe_batch_' . $batch_id, $batch_data);

            // Clear scheduled events
            wp_clear_scheduled_hook('canwbe_process_email_batch', array($batch_id));
            wp_clear_scheduled_hook('canwbe_retry_failed_emails', array($batch_id));

            self::log_batch_event($batch_id, 'Batch cancelled by admin');

            return true;
        }

        return false;
    }

    /**
     * Resume a cancelled batch without recreating its recipient queue.
     *
     * @since 1.17.4
     *
     * @param string $batch_id Batch ID.
     * @return bool Whether the batch was resumed.
     */
    public static function resume_batch($batch_id) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if (!$batch_data || !is_array($batch_data) || 'cancelled' !== $batch_data['status']) {
            return false;
        }

        $has_pending = false;
        foreach ($batch_data['email_queue'] as &$email) {
            if ('retry' === $email['status']) {
                $email['status'] = 'pending';
            }

            if ('pending' === $email['status']) {
                $has_pending = true;
            }
        }
        unset($email);

        if (!$has_pending) {
            return false;
        }

        $batch_data['status'] = 'queued';
        $batch_data['started_at'] = null;
        $batch_data['completed_at'] = null;

        update_option('canwbe_batch_' . $batch_id, $batch_data);
        update_option(self::ACTIVE_FLAG_OPTION, 1);
        wp_schedule_single_event(time() + 5, 'canwbe_process_email_batch', array($batch_id));

        self::log_batch_event($batch_id, 'Batch resumed', array(
            'pending_emails' => count(array_filter($batch_data['email_queue'], function($email) {
                return 'pending' === $email['status'];
            })),
        ));

        return true;
    }

    /**
     * Cancel batch and restart from last sent email (FIXED VERSION)
     */
    public static function cancel_and_restart_batch($batch_id) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if (!$batch_data) {
            return false;
        }

        // Cancel current batch
        self::cancel_batch($batch_id);

        // Get post data to recreate the newsletter
        $post_id = $batch_data['post_id'];
        $post = get_post($post_id);

        if (!$post) {
            return false;
        }

        // FIXED: Use the original email queue from the batch instead of getting fresh subscribers
        if (!isset($batch_data['email_queue']) || !is_array($batch_data['email_queue'])) {
            self::log_batch_event($batch_id, 'No email queue found for restart');
            return false;
        }

        $email_data = canwbe_prepare_email_content($post);

        // Filter to get only emails that were NOT sent successfully
        $remaining_emails = array();
        $sent_user_ids = array();

        foreach ($batch_data['email_queue'] as $email) {
            if (isset($email['status']) && $email['status'] === 'sent') {
                // Track which users already received the email
                $sent_user_ids[] = $email['user_id'];
            } else {
                // This email was not sent successfully, include it in restart
                // with freshly rendered content from the updated newsletter post.
                $remaining_emails[] = array(
                    'to' => sanitize_email($email['to']),
                    'user_id' => $email['user_id'],
                    'subject' => $email_data['subject'],
                    'footer' => self::get_unsubscribe_footer($email['user_id'], $email_data['unsubscribe_message']),
                    'from_name' => $email_data['from_name'],
                    'headers' => $email_data['headers'],
                    'status' => 'pending',
                    'attempts' => 0,
                    'last_attempt' => null,
                    'error_message' => null
                );
            }
        }

        if (empty($remaining_emails)) {
            self::log_batch_event($batch_id, 'No remaining emails for restart - all were sent successfully');
            return false;
        }

        // Create new batch ID
        $new_batch_id = 'newsletter_' . $post_id . '_' . time();

        // Store batch data with safe initialization - FIXED LOGIC
        $new_batch_data = self::initialize_batch_data(array(
            'post_id' => $post_id,
            'batch_id' => $new_batch_id,
            'total_emails' => count($remaining_emails),
            'email_queue' => $remaining_emails,
            'message' => $email_data['message']
        ));

        update_option('canwbe_batch_' . $new_batch_id, $new_batch_data);

        // Let recovery know there is something worth looking at.
        update_option(self::ACTIVE_FLAG_OPTION, 1);

        // Update post meta with new batch ID
        update_post_meta($post_id, '_newsletter_batch_id', $new_batch_id);

        // Schedule first batch of the restart
        wp_schedule_single_event(time() + 5, 'canwbe_process_email_batch', array($new_batch_id));

        // Get the email of the last successfully sent email for logging
        $last_sent_email = null;
        foreach (array_reverse($batch_data['email_queue']) as $email) {
            if (isset($email['status']) && $email['status'] === 'sent') {
                $last_sent_email = $email['to'];
                break;
            }
        }

        self::log_batch_event($new_batch_id, 'Batch restarted from previous batch', array(
            'original_batch_id' => $batch_id,
            'remaining_emails' => count($remaining_emails),
            'emails_already_sent' => count($sent_user_ids),
            'last_sent_email' => $last_sent_email,
            'total_original_emails' => count($batch_data['email_queue']),
            'content_source' => 'updated_newsletter_post'
        ));

        return $new_batch_id;
    }
    /**
     * UPDATED: Get batch status (fixed status detection)
     */
    public static function get_batch_status($batch_id) {
        $batch_data = get_option('canwbe_batch_' . $batch_id);

        if (!$batch_data || !is_array($batch_data)) {
            return false;
        }

        // Initialize with safe defaults
        $batch_data = self::initialize_batch_data($batch_data);

        // Get actual values with proper fallbacks
        $status = isset($batch_data['status']) && !empty($batch_data['status']) ? $batch_data['status'] : 'queued';
        $total_emails = (int)$batch_data['total_emails'];
        $sent_emails = (int)$batch_data['sent_emails'];
        $failed_emails = (int)$batch_data['failed_emails'];

        // Smart status detection - FIXED
        if ($status === 'unknown' || $status === '') {
            if ($sent_emails > 0 || $failed_emails > 0) {
                if ($sent_emails + $failed_emails >= $total_emails) {
                    $status = 'completed';
                } else {
                    $status = 'processing';
                }
            } else {
                $status = 'queued';
            }

            // Update the status in the database
            $batch_data['status'] = $status;
            update_option('canwbe_batch_' . $batch_id, $batch_data);
        }

        return array(
            'batch_id' => $batch_id,
            'delivery_type' => isset($batch_data['delivery_type']) ? sanitize_key($batch_data['delivery_type']) : 'newsletter',
            'subscriber_email' => isset($batch_data['subscriber_email']) ? sanitize_email($batch_data['subscriber_email']) : '',
            'status' => $status,
            'total_emails' => $total_emails,
            'sent_emails' => $sent_emails,
            'failed_emails' => $failed_emails,
            'progress_percentage' => $total_emails > 0
                ? round(($sent_emails + $failed_emails) / $total_emails * 100, 2)
                : 0,
            'created_at' => sanitize_text_field($batch_data['created_at']),
            'started_at' => $batch_data['started_at'] ? sanitize_text_field($batch_data['started_at']) : null,
            'completed_at' => $batch_data['completed_at'] ? sanitize_text_field($batch_data['completed_at']) : null,
            'last_sent_email' => isset($batch_data['last_sent_email']) ? sanitize_email($batch_data['last_sent_email']) : null,
            'can_restart' => in_array($status, ['cancelled', 'failed', 'processing']) && $sent_emails > 0
        );
    }


    /**
     * Run stalled batch recovery on page loads, throttled to once every 5 minutes
     */
    public static function maybe_recover_stalled_batches() {
        // Cron runs the scheduled events itself; nothing to rescue from there.
        if (wp_doing_cron()) {
            return;
        }

        // The external cron endpoint calls recover_stalled_batches() directly.
        if (isset($_GET['canwbe_cron'])) {
            return;
        }

        // Nothing has ever been queued, or the last sweep found no active batch:
        // bail out before touching wp_options.
        if (!get_option(self::ACTIVE_FLAG_OPTION)) {
            return;
        }

        $last_check = get_transient('canwbe_last_stall_check');
        if ($last_check) {
            return;
        }

        set_transient('canwbe_last_stall_check', time(), 5 * MINUTE_IN_SECONDS);

        self::recover_stalled_batches();
    }

    /**
     * Detect and recover stalled batches
     *
     * A batch is considered stalled if:
     * - Status is 'processing' or 'queued'
     * - No progress for longer than the threshold for that status
     * - No scheduled WP-Cron event exists for it (or event is overdue)
     *
     * @return array Recovery results with 'recovered' and 'pending' counts
     */
    public static function recover_stalled_batches() {
        global $wpdb;

        $results = array('recovered' => 0, 'pending' => 0);

        $batch_options = $wpdb->get_results(
            "SELECT option_name, option_value
            FROM {$wpdb->options}
            WHERE option_name LIKE 'canwbe_batch_%'
            AND option_name NOT LIKE 'canwbe_batch_logs'
            ORDER BY option_id DESC
            LIMIT 50"
        );

        foreach ($batch_options as $option) {
            $batch_data = maybe_unserialize($option->option_value);

            if (!is_array($batch_data)) {
                continue;
            }

            $batch_data = self::initialize_batch_data($batch_data);
            $status = $batch_data['status'];

            if (!in_array($status, array('processing', 'queued'), true)) {
                continue;
            }

            $results['pending']++;

            $batch_id = str_replace('canwbe_batch_', '', $option->option_name);

            // Check if there are pending emails left
            $pending_emails = array_filter($batch_data['email_queue'], function ($email) {
                return isset($email['status'])
                    && in_array($email['status'], array('pending', 'retry'), true);
            });

            if (empty($pending_emails)) {
                self::complete_batch($batch_id, $batch_data);
                $results['recovered']++;
                continue;
            }

            // Determine last activity time
            $last_activity = self::get_batch_last_activity($batch_data);
            $time_since_activity = time() - $last_activity;

            if ($time_since_activity < self::get_stall_threshold($status)) {
                continue;
            }

            // Clear any existing scheduled event and re-schedule
            wp_clear_scheduled_hook('canwbe_process_email_batch', array($batch_id));

            wp_schedule_single_event(
                time() + 5,
                'canwbe_process_email_batch',
                array($batch_id)
            );

            $batch_data['last_recovery'] = current_time('mysql');
            update_option('canwbe_batch_' . $batch_id, $batch_data);

            self::log_batch_event($batch_id, 'Stalled batch recovered', array(
                'time_since_activity' => $time_since_activity,
                'pending_emails'      => count($pending_emails),
            ));

            $results['recovered']++;
        }

        // Nothing pending: stop sweeping wp_options on every page load until a
        // new newsletter is queued. Self-healing, so the flag cannot drift.
        if (0 === $results['pending']) {
            update_option(self::ACTIVE_FLAG_OPTION, 0);
        }

        return $results;
    }

    /**
     * How long a batch may sit without progress before it is considered stalled
     *
     * @param string $status Batch status ('queued' or 'processing').
     * @return int Seconds.
     */
    public static function get_stall_threshold($status) {
        $threshold = ('queued' === $status)
            ? self::STALL_THRESHOLD_QUEUED
            : self::STALL_THRESHOLD_PROCESSING;

        return (int) apply_filters('canwbe_stall_threshold', $threshold, $status);
    }

    /**
     * Get the most recent activity timestamp for a batch
     *
     * @param array $batch_data
     * @return int Unix timestamp
     */
    public static function get_batch_last_activity($batch_data) {
        $timestamps = array();

        if (!empty($batch_data['created_at'])) {
            $timestamps[] = strtotime($batch_data['created_at']);
        }
        if (!empty($batch_data['started_at'])) {
            $timestamps[] = strtotime($batch_data['started_at']);
        }
        if (!empty($batch_data['last_recovery'])) {
            $timestamps[] = strtotime($batch_data['last_recovery']);
        }

        if (!empty($batch_data['email_queue']) && is_array($batch_data['email_queue'])) {
            foreach ($batch_data['email_queue'] as $email) {
                if (!empty($email['last_attempt'])) {
                    $timestamps[] = strtotime($email['last_attempt']);
                }
            }
        }

        return !empty($timestamps) ? max($timestamps) : 0;
    }

    /**
     * Get all active batches
     */
    public static function get_active_batches() {
        global $wpdb;

        $batches = array();
        $results = $wpdb->get_results("
            SELECT option_name, option_value 
            FROM {$wpdb->options} 
            WHERE option_name LIKE 'canwbe_batch_%'
            ORDER BY option_id DESC
            LIMIT 20
        ");

        foreach ($results as $result) {
            $batch_data = maybe_unserialize($result->option_value);
            if ($batch_data && is_array($batch_data)) {
                $batch_id = str_replace('canwbe_batch_', '', $result->option_name);
                $batches[] = self::get_batch_status($batch_id);
            }
        }

        return array_filter($batches);
    }

    /**
     * Log batch events
     */
    private static function log_batch_event($batch_id, $message, $data = array()) {
        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'batch_id' => $batch_id,
            'message' => $message,
            'data' => $data
        );

        error_log('CANWBE Batch Log: ' . json_encode($log_entry));

        // Store in database for admin interface
        $logs = get_option('canwbe_batch_logs', array());
        array_unshift($logs, $log_entry);

        // Keep only last 1000 log entries
        $logs = array_slice($logs, 0, 1000);

        update_option('canwbe_batch_logs', $logs);
    }

    /**
     * Log email success (compatible with WP Mail SMTP)
     */
    private static function log_email_success($batch_id, $email_data) {
        $log_message = sprintf(
            'Email sent successfully to %s (User ID: %d, Batch: %s)',
            $email_data['to'],
            $email_data['user_id'],
            $batch_id
        );

        error_log('CANWBE Email Success: ' . $log_message);

        // Try to integrate with WP Mail SMTP logs if available
        if (function_exists('wp_mail_smtp') && class_exists('WPMailSMTP\Logs\Logs')) {
            // This creates a log entry compatible with WP Mail SMTP format
            do_action('wp_mail_smtp_mailcatcher_smtp_pre_send_before');
        }
    }

    /**
     * Log email failure
     */
    private static function log_email_failure($batch_id, $email_data, $reason) {
        $log_message = sprintf(
            'Email failed to %s (User ID: %d, Batch: %s) - Reason: %s',
            $email_data['to'],
            $email_data['user_id'],
            $batch_id,
            $reason
        );

        error_log('CANWBE Email Failure: ' . $log_message);
    }

    /**
     * Send admin notification for failed emails
     */
    private static function send_admin_notification($batch_id, $batch_data) {
        $admin_email = get_option('admin_email');
        $post_title = get_the_title($batch_data['post_id']);

        $subject = sprintf(
            __('Newsletter sending completed with errors - %s', 'create-a-newsletter-with-the-block-editor'),
            $post_title
        );

        $message = sprintf(
            __('The newsletter "%s" has finished sending, but some emails failed:

Successfully sent: %d
Failed emails: %d
Total emails: %d

Please check the batch email logs in your WordPress admin for more details.

Batch ID: %s', 'create-a-newsletter-with-the-block-editor'),
            $post_title,
            $batch_data['sent_emails'],
            $batch_data['failed_emails'],
            $batch_data['total_emails'],
            $batch_id
        );

        wp_mail($admin_email, $subject, $message);
    }

    /**
     * Clean up old batch data
     */
    public static function cleanup_old_batches() {
        global $wpdb;

        // Get batches older than 30 days
        $old_batches = $wpdb->get_results("
            SELECT option_name 
            FROM {$wpdb->options} 
            WHERE option_name LIKE 'canwbe_batch_%'
        ");

        $deleted_count = 0;
        foreach ($old_batches as $batch) {
            $batch_data = get_option($batch->option_name);
            if ($batch_data && isset($batch_data['created_at'])) {
                $created_time = strtotime($batch_data['created_at']);
                if ($created_time < strtotime('-30 days')) {
                    delete_option($batch->option_name);
                    $deleted_count++;
                }
            }
        }

        if ($deleted_count > 0) {
            error_log("CANWBE: Cleaned up $deleted_count old batch records");
        }
    }

    /**
     * AJAX handler for canceling batches
     */
    public static function ajax_cancel_batch() {
        check_ajax_referer('canwbe_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $batch_id = sanitize_text_field($_POST['batch_id']);
        $result = self::cancel_batch($batch_id);

        wp_send_json_success(array('cancelled' => $result));
    }

    /**
     * AJAX handler for canceling and restarting batches
     */
    public static function ajax_cancel_and_restart_batch() {
        check_ajax_referer('canwbe_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $batch_id = sanitize_text_field($_POST['batch_id']);
        $new_batch_id = self::cancel_and_restart_batch($batch_id);

        if ($new_batch_id) {
            wp_send_json_success(array(
                'restarted' => true,
                'new_batch_id' => $new_batch_id,
                'message' => __('Batch cancelled and restarted successfully!', 'create-a-newsletter-with-the-block-editor')
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Failed to restart batch. Please check the logs.', 'create-a-newsletter-with-the-block-editor')
            ));
        }
    }

    /**
     * AJAX handler for resuming cancelled batches.
     *
     * @since 1.17.4
     *
     * @return void
     */
    public static function ajax_resume_batch() {
        check_ajax_referer('canwbe_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $batch_id = sanitize_text_field($_POST['batch_id']);

        if (self::resume_batch($batch_id)) {
            wp_send_json_success(array(
                'message' => __('Batch resumed successfully!', 'create-a-newsletter-with-the-block-editor')
            ));
        }

        wp_send_json_error(array(
            'message' => __('This batch cannot be resumed because it has no pending emails.', 'create-a-newsletter-with-the-block-editor')
        ));
    }

    /**
     * AJAX handler for getting batch status
     */
    public static function ajax_get_batch_status() {
        check_ajax_referer('canwbe_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $batch_id = sanitize_text_field($_POST['batch_id']);
        $status = self::get_batch_status($batch_id);

        wp_send_json_success($status);
    }

    /**
     * Get batch size setting
     */
    public static function get_batch_size() {
        return (int) apply_filters('canwbe_batch_size', get_option('canwbe_batch_size', self::BATCH_SIZE));
    }

    /**
     * Get batch delay setting
     */
    public static function get_batch_delay() {
        return (int) apply_filters('canwbe_batch_delay', get_option('canwbe_batch_delay', self::BATCH_DELAY));
    }

    /**
     * Get the pause between individual emails, in seconds.
     *
     * This is the real throttle now that batches no longer wait on the clock:
     * one second per email is a rate every SMTP provider tolerates. Set the
     * option to 0 on a provider that does not need it.
     *
     * @since 1.11.0
     *
     * @return int Seconds, never negative.
     */
    public static function get_email_delay() {
        $delay = apply_filters('canwbe_email_delay', get_option('canwbe_email_delay', self::EMAIL_DELAY));

        return max(0, (int) $delay);
    }

    /**
     * Get max retries setting
     */
    public static function get_max_retries() {
        return (int) apply_filters('canwbe_max_retries', get_option('canwbe_max_retries', self::MAX_RETRIES));
    }

    /**
     * Add admin menu
     */
    public static function add_admin_menu() {
        add_submenu_page(
            'edit.php?post_type=newsletter',
            __('Email Batches', 'create-a-newsletter-with-the-block-editor'),
            __('Email Batches', 'create-a-newsletter-with-the-block-editor'),
            'manage_options',
            'canwbe-email-batches',
            array(__CLASS__, 'admin_page')
        );
    }

    /**
     * Admin page content
     */
    public static function admin_page() {
        $batches = self::get_active_batches();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Email Batches', 'create-a-newsletter-with-the-block-editor'); ?></h1>

            <div class="card">
                <h2><?php esc_html_e('Batch Settings', 'create-a-newsletter-with-the-block-editor'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Emails per batch', 'create-a-newsletter-with-the-block-editor'); ?></th>
                        <td><?php echo self::get_batch_size(); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Delay between batches', 'create-a-newsletter-with-the-block-editor'); ?></th>
                        <td><?php echo self::get_batch_delay(); ?> <?php esc_html_e('seconds', 'create-a-newsletter-with-the-block-editor'); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Maximum retries', 'create-a-newsletter-with-the-block-editor'); ?></th>
                        <td><?php echo self::get_max_retries(); ?></td>
                    </tr>
                </table>
            </div>

            <div class="card">
                <h2><?php esc_html_e('Active Batches', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                <?php if (empty($batches)): ?>
                    <p><?php esc_html_e('No active batches found.', 'create-a-newsletter-with-the-block-editor'); ?></p>
                <?php else: ?>
                    <table class="widefat">
                        <thead>
                        <tr>
                            <th><?php esc_html_e('Batch ID', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Type', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Recipient', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Status', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Progress', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Emails', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Last Sent', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Created', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <th><?php esc_html_e('Actions', 'create-a-newsletter-with-the-block-editor'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($batches as $batch): ?>
                            <tr id="batch-<?php echo esc_attr($batch['batch_id']); ?>">
                                <td><code><?php echo esc_html($batch['batch_id']); ?></code></td>
                                <td>
                                    <?php
                                    if ('subscriber_catchup' === $batch['delivery_type']) {
                                        esc_html_e('New subscriber catch-up', 'create-a-newsletter-with-the-block-editor');
                                    } else {
                                        esc_html_e('Newsletter', 'create-a-newsletter-with-the-block-editor');
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($batch['subscriber_email']): ?>
                                        <small><?php echo esc_html($batch['subscriber_email']); ?></small>
                                    <?php else: ?>
                                        <span style="color: #666;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                <span class="status-<?php echo esc_attr($batch['status']); ?>">
                    <?php echo esc_html(ucfirst($batch['status'])); ?>
                </span>
                                </td>
                                <td>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $batch['progress_percentage']; ?>%"></div>
                                    </div>
                                    <?php echo $batch['progress_percentage']; ?>%
                                </td>
                                <td>
                                    <?php printf(
                                        '%d / %d (%d failed)',
                                        $batch['sent_emails'],
                                        $batch['total_emails'],
                                        $batch['failed_emails']
                                    ); ?>
                                </td>
                                <td>
                                    <?php if ($batch['last_sent_email']): ?>
                                        <small><?php echo esc_html($batch['last_sent_email']); ?></small>
                                    <?php else: ?>
                                        <span style="color: #666;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($batch['created_at']); ?></td>
                                <td>
                                    <?php if (in_array($batch['status'], ['queued', 'processing'])): ?>
                                        <button class="button cancel-batch" data-batch-id="<?php echo esc_attr($batch['batch_id']); ?>">
                                            <?php esc_html_e('Cancel', 'create-a-newsletter-with-the-block-editor'); ?>
                                        </button>

                                        <?php if ($batch['sent_emails'] > 0): ?>
                                            <br><br>
                                            <button class="button button-primary cancel-restart-batch" data-batch-id="<?php echo esc_attr($batch['batch_id']); ?>">
                                                <?php esc_html_e('Cancel & Restart at Last Sent', 'create-a-newsletter-with-the-block-editor'); ?>
                                            </button>
                                        <?php endif; ?>

                                    <?php elseif ('cancelled' === $batch['status']): ?>
                                        <button class="button button-primary resume-batch" data-batch-id="<?php echo esc_attr($batch['batch_id']); ?>">
                                            <?php esc_html_e('Resume', 'create-a-newsletter-with-the-block-editor'); ?>
                                        </button>
                                    <?php elseif ($batch['can_restart'] && $batch['status'] !== 'completed'): ?>
                                        <button class="button button-primary restart-batch" data-batch-id="<?php echo esc_attr($batch['batch_id']); ?>">
                                            <?php esc_html_e('Restart from Last Sent', 'create-a-newsletter-with-the-block-editor'); ?>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <style>
            .progress-bar {
                width: 100%;
                height: 20px;
                background-color: #f0f0f0;
                border-radius: 10px;
                overflow: hidden;
                margin-bottom: 5px;
            }
            .progress-fill {
                height: 100%;
                background-color: #4CAF50;
                transition: width 0.3s ease;
            }
            .status-completed { color: #4CAF50; font-weight: bold; }
            .status-processing { color: #FF9800; font-weight: bold; }
            .status-queued { color: #2196F3; font-weight: bold; }
            .status-cancelled { color: #f44336; font-weight: bold; }
            .status-failed { color: #f44336; font-weight: bold; }

            /* NEW: Styles for restart buttons */
            .button.cancel-restart-batch {
                background: #d63638;
                border-color: #d63638;
                color: white;
                margin-left: 5px;
            }
            .button.restart-batch {
                background: #00a32a;
                border-color: #00a32a;
                color: white;
            }
            .button.cancel-batch {
                margin-right: 5px;
            }

            /* Better spacing in action cells */
            td .button + .button {
                margin-top: 5px;
            }
        </style>

        <script>
            jQuery(document).ready(function($) {
                // Regular cancel batch
                $('.cancel-batch').on('click', function() {
                    const batchId = $(this).data('batch-id');
                    if (!confirm('<?php esc_html_e('Are you sure you want to cancel this batch?', 'create-a-newsletter-with-the-block-editor'); ?>')) {
                        return;
                    }
                    $.post(ajaxurl, {
                        action: 'canwbe_cancel_batch',
                        batch_id: batchId,
                        nonce: '<?php echo wp_create_nonce('canwbe_admin'); ?>'
                    }, function(response) {
                        if (response.success) {
                            location.reload();
                        }
                    });
                });

                // Resume a cancelled batch from its existing pending queue.
                $('.resume-batch').on('click', function() {
                    const batchId = $(this).data('batch-id');
                    if (!confirm('<?php esc_html_e('Resume this batch from its pending emails?', 'create-a-newsletter-with-the-block-editor'); ?>')) {
                        return;
                    }

                    $(this).prop('disabled', true).text('<?php esc_html_e('Resuming...', 'create-a-newsletter-with-the-block-editor'); ?>');

                    $.post(ajaxurl, {
                        action: 'canwbe_resume_batch',
                        batch_id: batchId,
                        nonce: '<?php echo wp_create_nonce('canwbe_admin'); ?>'
                    }, function(response) {
                        if (response.success) {
                            location.reload();
                            return;
                        }

                        alert(response.data.message || '<?php esc_html_e('Failed to resume batch. Please check the logs.', 'create-a-newsletter-with-the-block-editor'); ?>');
                        location.reload();
                    }).fail(function() {
                        alert('<?php esc_html_e('Error communicating with server. Please try again.', 'create-a-newsletter-with-the-block-editor'); ?>');
                        location.reload();
                    });
                });

                // Cancel and restart batch
                $('.cancel-restart-batch, .restart-batch').on('click', function() {
                    const batchId = $(this).data('batch-id');
                    const isRestart = $(this).hasClass('restart-batch');
                    const confirmMessage = isRestart ?
                        '<?php esc_html_e('Are you sure you want to restart this batch from the last sent email?', 'create-a-newsletter-with-the-block-editor'); ?>' :
                        '<?php esc_html_e('Are you sure you want to cancel this batch and restart from the last sent email?', 'create-a-newsletter-with-the-block-editor'); ?>';

                    if (!confirm(confirmMessage)) {
                        return;
                    }

                    // Show loading state
                    $(this).prop('disabled', true).text('<?php esc_html_e('Processing...', 'create-a-newsletter-with-the-block-editor'); ?>');

                    $.post(ajaxurl, {
                        action: 'canwbe_cancel_and_restart_batch',
                        batch_id: batchId,
                        nonce: '<?php echo wp_create_nonce('canwbe_admin'); ?>'
                    }, function(response) {
                        if (response.success) {
                            // Show success message
                            $('<div class="notice notice-success is-dismissible"><p>' + response.data.message + '</p></div>')
                                .insertAfter('h1').delay(3000).fadeOut();

                            // Reload page after a short delay to show the new batch
                            setTimeout(function() {
                                location.reload();
                            }, 1500);
                        } else {
                            alert(response.data.message || '<?php esc_html_e('Failed to restart batch. Please check the logs.', 'create-a-newsletter-with-the-block-editor'); ?>');
                            location.reload();
                        }
                    }).fail(function() {
                        alert('<?php esc_html_e('Error communicating with server. Please try again.', 'create-a-newsletter-with-the-block-editor'); ?>');
                        location.reload();
                    });
                });

                // Auto-refresh every 10 seconds for active batches
                setInterval(function() {
                    location.reload();
                }, 10000);
            });
        </script>
        <?php
    }
}

// Initialize the batch email system
CANWBE_Batch_Email_Sender::init();
