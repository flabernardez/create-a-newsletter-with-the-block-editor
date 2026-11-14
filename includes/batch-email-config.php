<?php
/**
 * Batch Email Configuration Page
 *
 * Allows admins to configure batch email settings
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class CANWBE_Batch_Config {

    /**
     * Initialize configuration
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_config_menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));

        // AJAX for cron token management
        add_action('wp_ajax_canwbe_regenerate_cron_token', array(__CLASS__, 'ajax_regenerate_cron_token'));
        add_action('wp_ajax_canwbe_generate_cron_token', array(__CLASS__, 'ajax_generate_cron_token'));
    }

    /**
     * AJAX: Regenerate cron token
     */
    public static function ajax_regenerate_cron_token() {
        check_ajax_referer('canwbe_email_settings', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $new_token = canwbe_regenerate_cron_token();
        wp_send_json_success(array('token' => $new_token));
    }

    /**
     * AJAX: Generate cron token (first time)
     */
    public static function ajax_generate_cron_token() {
        check_ajax_referer('canwbe_email_settings', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        canwbe_generate_cron_token();
        wp_send_json_success(array('message' => 'Token generated'));
    }

    /**
     * Get configuration values with defaults
     */
    public static function get_config() {
        return array(
            'batch_size' => get_option('canwbe_batch_size', 10),
            'batch_delay' => get_option('canwbe_batch_delay', 30),
            'max_retries' => get_option('canwbe_max_retries', 3),
            'retry_delay' => get_option('canwbe_retry_delay', 300),
            'admin_notifications' => get_option('canwbe_admin_notifications', 'failures_only'),
            'wp_mail_smtp_logging' => get_option('canwbe_wp_mail_smtp_logging', 'yes'),
            'web_view_enabled' => get_option('canwbe_web_view_enabled', 'yes'),
            'web_view_text' => get_option('canwbe_web_view_text', __('View on the web with graphics and images', 'create-a-newsletter-with-the-block-editor')),
            'catchup_hours' => get_option('canwbe_catchup_hours', 24),
        );
    }

    /**
     * Add configuration menu
     */
    public static function add_config_menu() {
        add_submenu_page(
            'edit.php?post_type=newsletter',
            __('Email Settings', 'create-a-newsletter-with-the-block-editor'),
            __('Email Settings', 'create-a-newsletter-with-the-block-editor'),
            'manage_options',
            'canwbe-email-settings',
            array(__CLASS__, 'settings_page')
        );
    }

    /**
     * Register settings
     */
    public static function register_settings() {
        register_setting('canwbe_email_settings', 'canwbe_batch_size', array(
            'type' => 'integer',
            'default' => 10,
            'sanitize_callback' => array(__CLASS__, 'sanitize_batch_size')
        ));

        register_setting('canwbe_email_settings', 'canwbe_batch_delay', array(
            'type' => 'integer',
            'default' => 30,
            'sanitize_callback' => array(__CLASS__, 'sanitize_batch_delay')
        ));

        register_setting('canwbe_email_settings', 'canwbe_max_retries', array(
            'type' => 'integer',
            'default' => 3,
            'sanitize_callback' => array(__CLASS__, 'sanitize_max_retries')
        ));

        register_setting('canwbe_email_settings', 'canwbe_retry_delay', array(
            'type' => 'integer',
            'default' => 300,
            'sanitize_callback' => array(__CLASS__, 'sanitize_retry_delay')
        ));

        register_setting('canwbe_email_settings', 'canwbe_admin_notifications');
        register_setting('canwbe_email_settings', 'canwbe_wp_mail_smtp_logging');

        // Web view settings
        register_setting('canwbe_email_settings', 'canwbe_web_view_enabled', array(
            'type' => 'string',
            'default' => 'yes',
            'sanitize_callback' => array(__CLASS__, 'sanitize_checkbox')
        ));

        register_setting('canwbe_email_settings', 'canwbe_web_view_text', array(
            'type' => 'string',
            'default' => __('View on the web with graphics and images', 'create-a-newsletter-with-the-block-editor'),
            'sanitize_callback' => 'sanitize_text_field'
        ));

        // Sender address. Empty means "do not override the SMTP plugin".
        register_setting('canwbe_email_settings', 'canwbe_from_email', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => array(__CLASS__, 'sanitize_from_email')
        ));

        // Comment button settings
        register_setting('canwbe_email_settings', 'canwbe_comment_button_enabled', array(
            'type' => 'string',
            'default' => 'yes',
            'sanitize_callback' => array(__CLASS__, 'sanitize_checkbox')
        ));

        register_setting('canwbe_email_settings', 'canwbe_comment_button_text', array(
            'type' => 'string',
            'default' => __('apoya con tu comentario', 'create-a-newsletter-with-the-block-editor'),
            'sanitize_callback' => 'sanitize_text_field'
        ));

        // Main subscription list
        register_setting('canwbe_email_settings', 'canwbe_default_list', array(
            'type' => 'string',
            'default' => 'newsletter_subscriber',
            'sanitize_callback' => array(__CLASS__, 'sanitize_default_list')
        ));

        // New subscribers catch-up
        register_setting('canwbe_email_settings', 'canwbe_catchup_hours', array(
            'type' => 'integer',
            'default' => 24,
            'sanitize_callback' => array(__CLASS__, 'sanitize_catchup_hours')
        ));
    }

    /**
     * Sanitization callbacks
     */
    public static function sanitize_default_list($value) {
        $value = sanitize_key($value);
        return array_key_exists($value, canwbe_get_list_roles()) ? $value : 'newsletter_subscriber';
    }

    public static function sanitize_batch_size($value) {
        $value = intval($value);
        return ($value >= 1 && $value <= 100) ? $value : 10;
    }

    public static function sanitize_batch_delay($value) {
        $value = intval($value);
        return ($value >= 10 && $value <= 600) ? $value : 30;
    }

    public static function sanitize_max_retries($value) {
        $value = intval($value);
        return ($value >= 0 && $value <= 10) ? $value : 3;
    }

    public static function sanitize_retry_delay($value) {
        $value = intval($value);
        return ($value >= 60 && $value <= 3600) ? $value : 300;
    }

    /**
     * Hours a newsletter stays available to newly confirmed subscribers.
     *
     * @since 1.11.0
     */
    public static function sanitize_catchup_hours($value) {
        $value = intval($value);
        return ($value >= 0 && $value <= 168) ? $value : 24;
    }

    /**
     * Sanitize checkbox values
     */
    /**
     * Sanitize the sender address.
     *
     * Anything that is not a valid address becomes empty, which means "leave the
     * SMTP plugin alone" rather than sending from something broken.
     *
     * @since 1.17.0
     *
     * @param string $value Raw value.
     * @return string Valid address, or empty string.
     */
    public static function sanitize_from_email($value) {
        $value = sanitize_email(trim((string) $value));

        return is_email($value) ? $value : '';
    }

    public static function sanitize_checkbox($value) {
        return ($value === 'yes') ? 'yes' : 'no';
    }

    /**
     * Settings page
     */
    public static function settings_page() {
        if (isset($_POST['submit'])) {
            // Handle form submission
            update_option('canwbe_batch_size', self::sanitize_batch_size($_POST['canwbe_batch_size']));
            update_option('canwbe_batch_delay', self::sanitize_batch_delay($_POST['canwbe_batch_delay']));
            update_option('canwbe_max_retries', self::sanitize_max_retries($_POST['canwbe_max_retries']));
            update_option('canwbe_retry_delay', self::sanitize_retry_delay($_POST['canwbe_retry_delay']));
            update_option('canwbe_admin_notifications', sanitize_text_field($_POST['canwbe_admin_notifications']));
            update_option('canwbe_wp_mail_smtp_logging', sanitize_text_field($_POST['canwbe_wp_mail_smtp_logging']));

            // Web view settings
            update_option('canwbe_web_view_enabled', self::sanitize_checkbox($_POST['canwbe_web_view_enabled']));
            update_option('canwbe_web_view_text', sanitize_text_field($_POST['canwbe_web_view_text']));

            update_option('canwbe_from_email', self::sanitize_from_email($_POST['canwbe_from_email'] ?? ''));

            // Comment button settings. An unchecked box is absent from $_POST.
            update_option('canwbe_comment_button_enabled', self::sanitize_checkbox($_POST['canwbe_comment_button_enabled'] ?? ''));
            update_option('canwbe_comment_button_text', sanitize_text_field($_POST['canwbe_comment_button_text'] ?? ''));

            // New subscribers catch-up
            update_option('canwbe_catchup_hours', self::sanitize_catchup_hours($_POST['canwbe_catchup_hours']));

            echo '<div class="notice notice-success"><p>' . __('Settings saved successfully!', 'create-a-newsletter-with-the-block-editor') . '</p></div>';
        }

        $config = self::get_config();
        ?>
        <div class="wrap">
            <h1>
                <?php esc_html_e('Email Settings', 'create-a-newsletter-with-the-block-editor'); ?>
                <a href="<?php echo admin_url('admin.php?page=canwbe-debug-batch'); ?>"
                   class="page-title-action debug-button"
                   title="<?php esc_attr_e('Open advanced debugging tools for batch email system', 'create-a-newsletter-with-the-block-editor'); ?>">
                    🔧 <?php esc_html_e('Debug Tools', 'create-a-newsletter-with-the-block-editor'); ?>
                </a>
            </h1>

            <form method="post" action="">
                <?php wp_nonce_field('canwbe_email_settings'); ?>

                <div class="card">
                    <h2><?php esc_html_e('Batch Sending Configuration', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="canwbe_batch_size"><?php esc_html_e('Emails per Batch', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="number" id="canwbe_batch_size" name="canwbe_batch_size"
                                       value="<?php echo esc_attr($config['batch_size']); ?>"
                                       min="1" max="100" class="small-text" />
                                <p class="description">
                                    <?php esc_html_e('Number of emails to send in each batch (1-100). Lower numbers reduce server load but take longer.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="canwbe_batch_delay"><?php esc_html_e('Delay Between Batches', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="number" id="canwbe_batch_delay" name="canwbe_batch_delay"
                                       value="<?php echo esc_attr($config['batch_delay']); ?>"
                                       min="10" max="600" class="small-text" />
                                <span><?php esc_html_e('seconds', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <p class="description">
                                    <?php esc_html_e('Time to wait between batches (10-600 seconds). Longer delays help avoid rate limits.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="canwbe_max_retries"><?php esc_html_e('Maximum Retries', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="number" id="canwbe_max_retries" name="canwbe_max_retries"
                                       value="<?php echo esc_attr($config['max_retries']); ?>"
                                       min="0" max="10" class="small-text" />
                                <p class="description">
                                    <?php esc_html_e('Number of times to retry failed emails (0-10). Set to 0 to disable retries.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="canwbe_retry_delay"><?php esc_html_e('Retry Delay', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="number" id="canwbe_retry_delay" name="canwbe_retry_delay"
                                       value="<?php echo esc_attr($config['retry_delay']); ?>"
                                       min="60" max="3600" class="small-text" />
                                <span><?php esc_html_e('seconds', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <p class="description">
                                    <?php esc_html_e('Time to wait before retrying failed emails (60-3600 seconds).', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('Web View Settings', 'create-a-newsletter-with-the-block-editor'); ?></h2>
                    <p><?php esc_html_e('Configure the "View on Web" link that appears in newsletter emails.', 'create-a-newsletter-with-the-block-editor'); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Web View Link', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="canwbe_web_view_enabled" value="yes"
                                        <?php checked($config['web_view_enabled'], 'yes'); ?> />
                                    <?php esc_html_e('Show "View on Web" link in newsletter emails', 'create-a-newsletter-with-the-block-editor'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('When enabled, a link to view the newsletter on your website will be included in emails.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="canwbe_web_view_text"><?php esc_html_e('Web View Link Text', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="text"
                                       id="canwbe_web_view_text"
                                       name="canwbe_web_view_text"
                                       value="<?php echo esc_attr($config['web_view_text']); ?>"
                                       class="regular-text" />
                                <p class="description">
                                    <?php esc_html_e('Text for the web view link. Leave empty to use default text.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('Sender Address', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="canwbe_from_email"><?php esc_html_e('Send newsletters from', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="email"
                                       id="canwbe_from_email"
                                       name="canwbe_from_email"
                                       value="<?php echo esc_attr(get_option('canwbe_from_email', '')); ?>"
                                       class="regular-text"
                                       placeholder="<?php esc_attr_e('Leave empty to use your SMTP plugin settings', 'create-a-newsletter-with-the-block-editor'); ?>" />
                                <p class="description">
                                    <?php esc_html_e('Leave this empty and newsletters will be sent from whatever address your SMTP plugin has verified with its provider, which is almost always what you want. Fill it in only to override that address.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Sender avatar', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <p class="description">
                                    <?php esc_html_e('The picture shown next to your name in an inbox cannot be set from here: no email standard carries it, so the recipient\'s mail client decides what to show. The only way to control it is BIMI, which needs DMARC at p=quarantine or p=reject, your logo as an SVG Tiny-PS, a TXT record at default._bimi.yourdomain.com, and a paid VMC or CMC certificate for Gmail and Apple Mail to display it.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('Comment Button', 'create-a-newsletter-with-the-block-editor'); ?></h2>
                    <p><?php esc_html_e('A button at the end of the email that takes readers to the comments on your site.', 'create-a-newsletter-with-the-block-editor'); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Comment Button', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="canwbe_comment_button_enabled" value="yes"
                                        <?php checked(get_option('canwbe_comment_button_enabled', 'yes'), 'yes'); ?> />
                                    <?php esc_html_e('Show the comment button at the end of newsletter emails', 'create-a-newsletter-with-the-block-editor'); ?>
                                </label>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="canwbe_comment_button_text"><?php esc_html_e('Button Text', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="text"
                                       id="canwbe_comment_button_text"
                                       name="canwbe_comment_button_text"
                                       value="<?php echo esc_attr(get_option('canwbe_comment_button_text', __('apoya con tu comentario', 'create-a-newsletter-with-the-block-editor'))); ?>"
                                       class="regular-text" />
                                <p class="description">
                                    <?php esc_html_e('The button links to the comments section of the newsletter on your site.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('New Subscribers', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="canwbe_default_list"><?php esc_html_e('Main Subscription List', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <select id="canwbe_default_list" name="canwbe_default_list">
                                    <?php foreach (canwbe_get_list_roles() as $role => $label) : ?>
                                        <option value="<?php echo esc_attr($role); ?>" <?php selected(canwbe_get_default_list_role(), $role); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    <?php esc_html_e('Role given to people who subscribe through a form that does not choose a list, and to subscribers added or imported from the admin. Newsletters without Recipient Roles are sent to this list.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="canwbe_catchup_hours"><?php esc_html_e('Send the Latest Newsletter', 'create-a-newsletter-with-the-block-editor'); ?></label>
                            </th>
                            <td>
                                <input type="number"
                                       id="canwbe_catchup_hours"
                                       name="canwbe_catchup_hours"
                                       value="<?php echo esc_attr($config['catchup_hours']); ?>"
                                       min="0"
                                       max="168"
                                       class="small-text" />
                                <?php esc_html_e('hours', 'create-a-newsletter-with-the-block-editor'); ?>
                                <p class="description">
                                    <?php esc_html_e('When someone confirms their subscription within this many hours of the latest newsletter being published, that newsletter is sent to them right away — the recipient list is frozen when a newsletter is published, so they would miss it otherwise.', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                                <p class="description">
                                    <?php esc_html_e('Set to 0 to disable. Maximum 168 hours (7 days).', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('Notifications & Logging', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Admin Notifications', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <fieldset>
                                    <label>
                                        <input type="radio" name="canwbe_admin_notifications" value="all"
                                            <?php checked($config['admin_notifications'], 'all'); ?> />
                                        <?php esc_html_e('All batch completions', 'create-a-newsletter-with-the-block-editor'); ?>
                                    </label><br>

                                    <label>
                                        <input type="radio" name="canwbe_admin_notifications" value="failures_only"
                                            <?php checked($config['admin_notifications'], 'failures_only'); ?> />
                                        <?php esc_html_e('Only when there are failures', 'create-a-newsletter-with-the-block-editor'); ?>
                                    </label><br>

                                    <label>
                                        <input type="radio" name="canwbe_admin_notifications" value="none"
                                            <?php checked($config['admin_notifications'], 'none'); ?> />
                                        <?php esc_html_e('No notifications', 'create-a-newsletter-with-the-block-editor'); ?>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('WP Mail SMTP Integration', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="canwbe_wp_mail_smtp_logging" value="yes"
                                        <?php checked($config['wp_mail_smtp_logging'], 'yes'); ?> />
                                    <?php esc_html_e('Enable WP Mail SMTP logging integration', 'create-a-newsletter-with-the-block-editor'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('When enabled, newsletter emails will be logged in WP Mail SMTP logs (if plugin is active).', 'create-a-newsletter-with-the-block-editor'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <h2><?php esc_html_e('Current System Status', 'create-a-newsletter-with-the-block-editor'); ?></h2>

                    <table class="widefat">
                        <tr>
                            <th><?php esc_html_e('WP Cron Status', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <?php if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON): ?>
                                    <span style="color: #00a32a;">&#10003; <?php esc_html_e('Disabled (correct for external cron)', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <?php else: ?>
                                    <span style="color: #dba617;">&#9888; <?php esc_html_e('Active (pseudo-cron, depends on site visits)', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                    <br><em><?php esc_html_e('Recommendation: Set DISABLE_WP_CRON to true in wp-config.php and use a real server cron job. See configuration below.', 'create-a-newsletter-with-the-block-editor'); ?></em>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <tr>
                            <th><?php esc_html_e('External Cron Status', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <?php
                                $last_external = get_option('canwbe_last_external_cron', 0);
                                if ($last_external > 0):
                                    $time_ago = human_time_diff($last_external, time());
                                    $is_recent = (time() - $last_external) < 120;
                                ?>
                                    <?php if ($is_recent): ?>
                                        <span style="color: #00a32a;">&#10003;
                                        <?php printf(
                                            esc_html__('Last hit: %s ago', 'create-a-newsletter-with-the-block-editor'),
                                            esc_html($time_ago)
                                        ); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #dba617;">&#9888;
                                        <?php printf(
                                            esc_html__('Last hit: %s ago', 'create-a-newsletter-with-the-block-editor'),
                                            esc_html($time_ago)
                                        ); ?>
                                        </span>
                                        <p class="description" style="margin: 4px 0 0;">
                                            <?php esc_html_e('The queue is processed only when this endpoint is called, and it is expected every minute. Check the interval of the cron job in cPanel: it should be * * * * *.', 'create-a-newsletter-with-the-block-editor'); ?>
                                        </p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #d63638;">&#10007; <?php esc_html_e('Never triggered. Configure the cron job below.', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <?php endif; ?>

                                <?php
                                // A cron job calling with an outdated token is rejected before
                                // the timestamp above is written, so without this it looks
                                // identical to having no cron job at all.
                                $last_rejected = (int) get_option('canwbe_last_cron_rejected', 0);
                                $rejected_count = (int) get_option('canwbe_cron_rejected_count', 0);

                                if ($last_rejected > $last_external):
                                ?>
                                    <p style="color: #d63638; margin: 8px 0 0;">
                                        <strong><?php esc_html_e('The cron job is reaching the site but the token is wrong.', 'create-a-newsletter-with-the-block-editor'); ?></strong><br>
                                        <?php printf(
                                            esc_html__('Last rejected attempt: %1$s ago (%2$d rejected in a row). Update your cPanel cron job with the URL shown below.', 'create-a-newsletter-with-the-block-editor'),
                                            esc_html(human_time_diff($last_rejected, time())),
                                            $rejected_count
                                        ); ?>
                                    </p>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <tr>
                            <th><?php esc_html_e('WP Mail SMTP', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <?php if (function_exists('wp_mail_smtp')): ?>
                                    <span style="color: #00a32a;">&#10003; <?php esc_html_e('Installed', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <?php else: ?>
                                    <span style="color: #dba617;">&#9888; <?php esc_html_e('Not installed', 'create-a-newsletter-with-the-block-editor'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <tr>
                            <th><?php esc_html_e('Estimated Sending Time', 'create-a-newsletter-with-the-block-editor'); ?></th>
                            <td>
                                <?php
                                $subscriber_count = canwbe_get_subscribers_count();
                                $batches = ceil($subscriber_count / $config['batch_size']);

                                // The cron endpoint drains batches back to back, so the
                                // delay between batches no longer costs anything. What
                                // remains is the per-email pause that paces the SMTP
                                // provider.
                                $email_delay = class_exists('CANWBE_Batch_Email_Sender')
                                    ? CANWBE_Batch_Email_Sender::get_email_delay()
                                    : 1;
                                $total_time = $subscriber_count * $email_delay;

                                // A queue longer than one request has to wait for the
                                // next cron hit to carry on.
                                $budget = function_exists('canwbe_get_cron_budget') ? canwbe_get_cron_budget() : 120;
                                $runs   = $budget > 0 ? (int) ceil($total_time / $budget) : 1;

                                if ($subscriber_count > 0) {
                                    printf(
                                        esc_html__('Approximately %s for %d subscribers (%d batches)', 'create-a-newsletter-with-the-block-editor'),
                                        human_time_diff(0, max(60, $total_time)),
                                        $subscriber_count,
                                        $batches
                                    );

                                    if ($runs > 1) {
                                        echo '<br><span class="description">';
                                        printf(
                                            esc_html(
                                                /* translators: %d: number of cron runs needed */
                                                _n(
                                                    'Spread over %d cron run, so allow for the gap between them.',
                                                    'Spread over %d cron runs, so allow for the gap between them.',
                                                    $runs,
                                                    'create-a-newsletter-with-the-block-editor'
                                                )
                                            ),
                                            $runs
                                        );
                                        echo '</span>';
                                    }
                                } else {
                                    esc_html_e('No subscribers found', 'create-a-newsletter-with-the-block-editor');
                                }
                                ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(__('Save Settings', 'create-a-newsletter-with-the-block-editor')); ?>

                <!-- Server Cron Configuration -->
                <?php $cron_token = get_option('canwbe_cron_token', ''); ?>

                <div class="card" style="border-left-color: #00a32a;">
                    <h2><?php esc_html_e('Server Cron Configuration', 'create-a-newsletter-with-the-block-editor'); ?></h2>
                    <p><?php esc_html_e('For reliable email delivery, configure a real server cron job instead of relying on WP pseudo-cron. This ensures newsletters are sent even if your site has low traffic.', 'create-a-newsletter-with-the-block-editor'); ?></p>

                    <?php if (!empty($cron_token)): ?>
                        <h3><?php esc_html_e('Step 1: Add to wp-config.php', 'create-a-newsletter-with-the-block-editor'); ?></h3>
                        <p><?php esc_html_e('Add this line to your wp-config.php, before the line that says "That\'s all, stop editing!":', 'create-a-newsletter-with-the-block-editor'); ?></p>
                        <div class="canwbe-code-block">
                            <code id="canwbe-wpconfig-code">define('DISABLE_WP_CRON', true);</code>
                            <button type="button" class="button button-small canwbe-copy-btn" data-target="canwbe-wpconfig-code">
                                <?php esc_html_e('Copy', 'create-a-newsletter-with-the-block-editor'); ?>
                            </button>
                        </div>

                        <h3><?php esc_html_e('Step 2: Add cPanel Cron Job (every minute)', 'create-a-newsletter-with-the-block-editor'); ?></h3>
                        <p><?php esc_html_e('In cPanel, go to Cron Jobs and add this command to run every minute:', 'create-a-newsletter-with-the-block-editor'); ?></p>

                        <?php
                        $cron_url = home_url('/?canwbe_cron=1&token=' . $cron_token);
                        $wp_cron_url = site_url('/wp-cron.php');
                        ?>

                        <h4><?php esc_html_e('Option A: Newsletter cron endpoint (recommended)', 'create-a-newsletter-with-the-block-editor'); ?></h4>
                        <p><em><?php esc_html_e('Processes newsletters AND all WP scheduled tasks. Also recovers stalled batches automatically.', 'create-a-newsletter-with-the-block-editor'); ?></em></p>
                        <div class="canwbe-code-block">
                            <code id="canwbe-cron-cmd-a">/usr/bin/curl -s "<?php echo esc_url($cron_url); ?>&amp;_=$(date +\%s)" > /dev/null 2>&1</code>
                            <button type="button" class="button button-small canwbe-copy-btn" data-target="canwbe-cron-cmd-a">
                                <?php esc_html_e('Copy', 'create-a-newsletter-with-the-block-editor'); ?>
                            </button>
                        </div>
                        <p class="description">
                            <?php esc_html_e('The final parameter makes every call a different URL, so no page cache can serve an old response instead of running the job. The endpoint ignores it.', 'create-a-newsletter-with-the-block-editor'); ?>
                            <br>
                            <?php
                            printf(
                                /* translators: 1: percent sign, 2: escaped percent sign */
                                esc_html__('Keep the backslash: in a crontab %1$s is a special character and must be written as %2$s, or the command will be cut short.', 'create-a-newsletter-with-the-block-editor'),
                                '<code>%</code>',
                                '<code>\%</code>'
                            );
                            ?>
                        </p>

                        <h4><?php esc_html_e('Option B: Standard wp-cron.php (alternative)', 'create-a-newsletter-with-the-block-editor'); ?></h4>
                        <p><em><?php esc_html_e('Standard WordPress cron trigger. Use this if Option A is not available.', 'create-a-newsletter-with-the-block-editor'); ?></em></p>
                        <div class="canwbe-code-block">
                            <code id="canwbe-cron-cmd-b">/usr/bin/curl -s "<?php echo esc_url($wp_cron_url); ?>" > /dev/null 2>&1</code>
                            <button type="button" class="button button-small canwbe-copy-btn" data-target="canwbe-cron-cmd-b">
                                <?php esc_html_e('Copy', 'create-a-newsletter-with-the-block-editor'); ?>
                            </button>
                        </div>

                        <h3><?php esc_html_e('Security', 'create-a-newsletter-with-the-block-editor'); ?></h3>
                        <p>
                            <?php esc_html_e('The cron URL includes a secure token. You can regenerate it if needed (you will need to update your cPanel cron job):', 'create-a-newsletter-with-the-block-editor'); ?>
                        </p>
                        <p>
                            <button type="button" class="button button-small" id="canwbe-regenerate-token">
                                <?php esc_html_e('Regenerate Token', 'create-a-newsletter-with-the-block-editor'); ?>
                            </button>
                        </p>
                    <?php else: ?>
                        <p style="color: #d63638;">
                            <?php esc_html_e('Cron token not generated yet. Click below to generate it:', 'create-a-newsletter-with-the-block-editor'); ?>
                        </p>
                        <p>
                            <button type="button" class="button" id="canwbe-generate-token">
                                <?php esc_html_e('Generate Token Now', 'create-a-newsletter-with-the-block-editor'); ?>
                            </button>
                        </p>
                    <?php endif; ?>
                </div>
            </form>

            <!-- Debug Tools Info Card -->
            <div class="card debug-info-card">
                <h2>🔧 <?php esc_html_e('Need Help with Batch Issues?', 'create-a-newsletter-with-the-block-editor'); ?></h2>
                <p><?php esc_html_e('If you\'re experiencing problems with batch email sending, use our advanced debugging tools to diagnose the issue.', 'create-a-newsletter-with-the-block-editor'); ?></p>
                <p>
                    <a href="<?php echo admin_url('admin.php?page=canwbe-debug-batch'); ?>" class="button button-secondary">
                        🔍 <?php esc_html_e('Open Debug Tools', 'create-a-newsletter-with-the-block-editor'); ?>
                    </a>
                    <span class="description" style="margin-left: 10px;">
                        <?php esc_html_e('Access system status, batch data inspection, and manual restart options.', 'create-a-newsletter-with-the-block-editor'); ?>
                    </span>
                </p>
            </div>
        </div>

        <style>
            .card {
                background: white;
                border: 1px solid #c3c4c7;
                border-left: 4px solid #72aee6;
                box-shadow: 0 1px 1px rgba(0,0,0,.04);
                padding: 1em 2em;
                margin: 20px 0;
            }

            .debug-info-card {
                border-left-color: #dba617;
                background-color: #fffbf0;
            }

            .debug-button {
                background: #dba617 !important;
                border-color: #c18a03 !important;
                color: white !important;
                text-decoration: none !important;
                font-size: 13px !important;
                padding: 4px 8px !important;
                border-radius: 3px !important;
                margin-left: 10px !important;
                display: inline-block !important;
            }

            .debug-button:hover {
                background: #c18a03 !important;
                border-color: #a47b02 !important;
                color: white !important;
            }

            .debug-button:focus {
                box-shadow: 0 0 0 1px #fff, 0 0 0 3px #dba617 !important;
            }

            .canwbe-code-block {
                display: flex;
                align-items: center;
                gap: 8px;
                background: #f5f5f5;
                padding: 8px 12px;
                border-radius: 4px;
                margin: 8px 0 16px;
                overflow-x: auto;
            }
            .canwbe-code-block code {
                flex: 1;
                font-size: 12px;
                word-break: break-all;
            }
            .canwbe-copy-btn.copied {
                background: #00a32a !important;
                border-color: #00a32a !important;
                color: white !important;
            }
        </style>

        <script>
        jQuery(document).ready(function($) {
            // Copy to clipboard
            $('.canwbe-copy-btn').on('click', function() {
                var btn = $(this);
                var targetId = btn.data('target');
                var text = document.getElementById(targetId).textContent;

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function() {
                        btn.addClass('copied').text('<?php echo esc_js(__('Copied!', 'create-a-newsletter-with-the-block-editor')); ?>');
                        setTimeout(function() {
                            btn.removeClass('copied').text('<?php echo esc_js(__('Copy', 'create-a-newsletter-with-the-block-editor')); ?>');
                        }, 2000);
                    });
                } else {
                    // Fallback for older browsers
                    var textarea = document.createElement('textarea');
                    textarea.value = text;
                    document.body.appendChild(textarea);
                    textarea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textarea);
                    btn.addClass('copied').text('<?php echo esc_js(__('Copied!', 'create-a-newsletter-with-the-block-editor')); ?>');
                    setTimeout(function() {
                        btn.removeClass('copied').text('<?php echo esc_js(__('Copy', 'create-a-newsletter-with-the-block-editor')); ?>');
                    }, 2000);
                }
            });

            // Regenerate token
            $('#canwbe-regenerate-token').on('click', function() {
                if (!confirm('<?php echo esc_js(__('This will invalidate the current cron URL. You will need to update your cPanel cron job. Continue?', 'create-a-newsletter-with-the-block-editor')); ?>')) {
                    return;
                }
                $.post(ajaxurl, {
                    action: 'canwbe_regenerate_cron_token',
                    nonce: '<?php echo wp_create_nonce('canwbe_email_settings'); ?>'
                }, function(response) {
                    if (response.success) {
                        location.reload();
                    }
                });
            });

            // Generate token (first time)
            $('#canwbe-generate-token').on('click', function() {
                $.post(ajaxurl, {
                    action: 'canwbe_generate_cron_token',
                    nonce: '<?php echo wp_create_nonce('canwbe_email_settings'); ?>'
                }, function(response) {
                    if (response.success) {
                        location.reload();
                    }
                });
            });
        });
        </script>
        <?php
    }
}

// Initialize batch configuration
CANWBE_Batch_Config::init();
