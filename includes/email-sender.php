<?php
/**
 * Email Sender Management
 *
 * Handles newsletter email sending with batch system integration
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.3
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Main function to send newsletters to subscribers
 */
function canwbe_send_newsletter_to_subscribers($new_status, $old_status, $post) {
    // Only send when transitioning to publish
    if ($post->post_type === 'newsletter' && $new_status === 'publish' && $old_status !== 'publish') {
        canwbe_process_newsletter_sending($post);
    }
}
add_action('transition_post_status', 'canwbe_send_newsletter_to_subscribers', 10, 3);

/**
 * Process newsletter sending
 */
function canwbe_process_newsletter_sending($post) {
    // Get recipient roles from meta field. Fallback to newsletter_subscriber if empty.
    $recipient_roles = get_post_meta( $post->ID, 'canwbe_recipient_roles', true );
    if ( empty( $recipient_roles ) ) {
        $recipient_roles = array('newsletter_subscriber');
        error_log('CANWBE SEND: recipient_roles empty for post ' . $post->ID . ', using fallback: newsletter_subscriber');
    } else {
        error_log('CANWBE SEND: recipient_roles for post ' . $post->ID . ': ' . print_r($recipient_roles, true));
    }

    // Get subscribers
    $subscribers = canwbe_get_users_by_roles($recipient_roles);

    if (empty($subscribers)) {
        error_log('CANWBE SEND: No subscribers found for post ' . $post->ID . ' with roles: ' . print_r($recipient_roles, true));
        return;
    }

    error_log('CANWBE SEND: Found ' . count($subscribers) . ' subscribers for post ' . $post->ID);

    // Prepare email content
    $email_data = canwbe_prepare_email_content($post);

    // Try batch sending first, fallback to direct sending
    if (class_exists('CANWBE_Batch_Email_Sender')) {
        $batch_id = CANWBE_Batch_Email_Sender::queue_newsletter(
            $post->ID,
            $subscribers,
            $email_data['subject'],
            $email_data['message'],
            $email_data['headers'],
            $email_data['unsubscribe_message'],
            $email_data['from_name']
        );

        // Store batch ID for tracking
        update_post_meta($post->ID, '_newsletter_batch_id', $batch_id);

        error_log('CANWBE SEND: Newsletter queued - post_id=' . $post->ID . ', batch_id=' . $batch_id . ', recipients=' . count($subscribers));

        // Show admin notice
        canwbe_add_batch_admin_notice($post, $batch_id);
    } else {
        // Fallback to direct sending
        canwbe_send_direct_emails($post, $subscribers, $email_data);
    }
}

/**
 * Prepare email content for sending
 */
function canwbe_prepare_email_content($post) {
    $subject = sanitize_text_field($post->post_title);
    $newsletter_excerpt = get_the_excerpt($post->ID);
    $newsletter_content = apply_filters('the_content', $post->post_content);
    $newsletter_link = get_permalink($post->ID);

    // Build message
    $message = '';

    // Web view link always goes first, whether or not there is an intro message.
    $web_view_enabled = get_option('canwbe_web_view_enabled', 'yes');
    if ($web_view_enabled === 'yes') {
        $web_view_text = get_option('canwbe_web_view_text', __('View on the web with graphics and images', 'create-a-newsletter-with-the-block-editor'));
        $web_view_text = apply_filters('canwbe_web_view_text', $web_view_text);

        if (!empty($web_view_text)) {
            $message .= '<p class="canwbe-web-view"><a href="' . esc_url($newsletter_link) . '">' . esc_html($web_view_text) . '</a></p>';
        }
    }

    // Add intro message if provided
    $intro_message = get_post_meta($post->ID, 'canwbe_intro_message', true);
    if (!empty($intro_message)) {
        $message .= wpautop(wp_kses_post($intro_message));
    }

    // Add main content
    $message .= wp_kses_post($newsletter_content);

    // Replace CSS variables
    $variables = canwbe_get_default_css_variables();
    $message = canwbe_replace_css_variables($message, $variables);

    // Resolve the design tokens for this newsletter (theme defaults + overrides).
    $design = canwbe_get_email_design($post->ID);

    // Keep the original Gutenberg output, but adapt layout blocks for email clients.
    $message = canwbe_prepare_gutenberg_email_layout($message, $design);

    // Wrap in a centered, width-constrained document.
    $message = canwbe_render_email_document($message, $design);

    // Prepare headers
    $headers = array('Content-Type: text/html; charset=UTF-8');

    // Get unsubscribe message
    $unsubscribe_message = get_post_meta($post->ID, 'canwbe_unsubscribe_message', true);
    if (empty($unsubscribe_message)) {
        $unsubscribe_message = esc_html__('Unsubscribe from this newsletter', 'create-a-newsletter-with-the-block-editor');
    } else {
        $unsubscribe_message = sanitize_text_field($unsubscribe_message);
    }

    return array(
        'subject' => $subject,
        'message' => $message,
        'headers' => $headers,
        'unsubscribe_message' => $unsubscribe_message,
        'excerpt' => $newsletter_excerpt,
        'from_name' => canwbe_get_newsletter_from_name($post)
    );
}

/**
 * Get the sender name for a newsletter.
 *
 * The excerpt doubles as the "sender" field in this plugin (see the Number or
 * Sender column in includes/admin-columns.php), so it takes precedence over the
 * site name.
 *
 * @since 1.11.0
 *
 * @param WP_Post $post Newsletter post.
 * @return string Sender name.
 */
function canwbe_get_newsletter_from_name($post) {
    $from_name = '';

    if ($post instanceof WP_Post && !empty($post->post_excerpt)) {
        $from_name = wp_strip_all_tags($post->post_excerpt);
    }

    if (empty($from_name)) {
        $from_name = get_bloginfo('name');
    }

    return sanitize_text_field($from_name);
}

/**
 * Sender name applied while a newsletter email is being sent.
 *
 * Stored in a static so the filter can be a named function — closures cannot be
 * removed with remove_filter().
 *
 * @since 1.11.0
 *
 * @param string|null $set_to New value, or null to read the current one.
 * @return string Current sender name.
 */
function canwbe_current_from_name($set_to = null) {
    static $from_name = '';

    if (null !== $set_to) {
        $from_name = (string) $set_to;
    }

    return $from_name;
}

/**
 * Filter callback returning the newsletter sender name.
 *
 * @since 1.11.0
 *
 * @param string $name Default sender name.
 * @return string Sender name.
 */
function canwbe_filter_mail_from_name($name) {
    $from_name = canwbe_current_from_name();

    return !empty($from_name) ? $from_name : $name;
}

/**
 * Prepare Gutenberg layout markup for email clients.
 *
 * Converts columns to presentation tables and adds minimal inline image styles.
 *
 * @since 1.10.1
 * @since 1.11.0 Applies the resolved design tokens.
 *
 * @param string $html   Email body HTML.
 * @param array  $design Optional resolved design tokens.
 */
function canwbe_prepare_gutenberg_email_layout($html, $design = array()) {
    if (!class_exists('DOMDocument')) {
        return $html;
    }

    if (empty($design)) {
        $design = canwbe_get_email_design();
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8"><div id="canwbe-email-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $xpath = new DOMXPath($document);

	foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-image ")]') as $figure) {
		canwbe_prepare_email_image_block($figure);
	}

	canwbe_prepare_email_text_spacing($document, $design);
	canwbe_convert_image_rows_to_email_tables($document, $xpath);

	foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-columns ")]') as $columns) {
		canwbe_convert_columns_to_email_table($document, $columns);
	}

    $root = $document->getElementById('canwbe-email-root');
    if (!$root) {
        return $html;
    }

    return canwbe_dom_inner_html($root);
}

/**
 * Convert Gutenberg row groups with direct images into email-safe tables.
 *
 * @since 1.10.4
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 */
function canwbe_convert_image_rows_to_email_tables($document, $xpath) {
	foreach ($xpath->query('//div') as $group) {
		$figures = array();
		$has_non_empty_text = false;

		foreach ($group->childNodes as $child) {
			if ($child instanceof DOMText && '' !== trim($child->textContent)) {
				$has_non_empty_text = true;
				break;
			}

			if (!($child instanceof DOMElement)) {
				continue;
			}

			if ('figure' === strtolower($child->tagName)) {
				$figures[] = $child;
				continue;
			}

			$has_non_empty_text = true;
			break;
		}

		if ($has_non_empty_text || count($figures) < 2) {
			continue;
		}

		canwbe_replace_children_with_email_table($document, $group, $figures);
	}
}

/**
 * Replace a group of nodes with a single-row email table.
 *
 * @since 1.10.4
 *
 * @param DOMDocument $document DOM document.
 * @param DOMElement  $parent   Parent element.
 * @param array       $nodes    Nodes to move into table cells.
 */
function canwbe_replace_children_with_email_table($document, $parent, $nodes) {
	$width = floor(100 / count($nodes));
	$table = $document->createElement('table');
	$table->setAttribute('role', 'presentation');
	$table->setAttribute('width', '100%');
	$table->setAttribute('cellspacing', '0');
	$table->setAttribute('cellpadding', '0');
	$table->setAttribute('border', '0');
	$table->setAttribute('style', 'width:100%;border-collapse:collapse;');

	$row = $document->createElement('tr');

	foreach ($nodes as $node) {
		$cell = $document->createElement('td');
		$cell->setAttribute('width', $width . '%');
		$cell->setAttribute('valign', 'top');
		$cell->setAttribute('style', 'width:' . $width . '%;vertical-align:top;padding:0 8px;');
		$cell->appendChild($node);
		$row->appendChild($cell);
	}

	$table->appendChild($row);

	while ($parent->firstChild) {
		$parent->removeChild($parent->firstChild);
	}

	$parent->appendChild($table);
}

/**
 * Apply the design tokens to text elements.
 *
 * Email clients ignore most stylesheet rules, so typography, spacing and colors
 * are written inline on every element.
 *
 * @since 1.10.2
 * @since 1.11.0 Uses the resolved design tokens instead of fixed compact values.
 *
 * @param DOMDocument $document DOM document.
 * @param array       $design   Resolved design tokens.
 */
function canwbe_prepare_email_text_spacing($document, $design) {
	$body_style = sprintf(
		'font-family:%s;font-size:%dpx;line-height:%s;color:%s;',
		$design['font_family'],
		(int) $design['font_size'],
		$design['line_height'],
		$design['text_color']
	);

	foreach ($document->getElementsByTagName('p') as $paragraph) {
		canwbe_append_style($paragraph, 'margin:0 0 ' . (int) $design['paragraph_spacing'] . 'px;' . $body_style);
	}

	foreach (array('li', 'td') as $tag) {
		foreach ($document->getElementsByTagName($tag) as $element) {
			canwbe_append_style($element, $body_style);
		}
	}

	$heading_sizes = array(
		'h1' => (int) $design['h1_size'],
		'h2' => (int) $design['h2_size'],
		'h3' => (int) $design['h3_size'],
		'h4' => (int) $design['h4_size'],
		'h5' => (int) $design['font_size'],
		'h6' => (int) $design['font_size'],
	);

	foreach ($heading_sizes as $tag => $size) {
		foreach ($document->getElementsByTagName($tag) as $heading) {
			canwbe_append_style(
				$heading,
				sprintf(
					'margin:%dpx 0 %dpx;font-family:%s;font-size:%dpx;line-height:%s;color:%s;',
					(int) $design['heading_spacing'],
					(int) round($design['heading_spacing'] / 3),
					$design['heading_font_family'],
					$size,
					$design['heading_line_height'],
					$design['text_color']
				)
			);
		}
	}

	foreach ($document->getElementsByTagName('a') as $link) {
		canwbe_append_style($link, 'color:' . $design['link_color'] . ';');
	}
}

/**
 * Prepare image block styles for email output.
 *
 * @since 1.10.1
 *
 * @param DOMElement $figure Figure element.
 */
function canwbe_prepare_email_image_block($figure) {
    $class = $figure->getAttribute('class');

    if (false !== strpos($class, 'aligncenter')) {
        canwbe_append_style($figure, 'text-align:center;margin-left:auto;margin-right:auto;');
    } elseif (false !== strpos($class, 'alignright')) {
        canwbe_append_style($figure, 'text-align:right;');
    } elseif (false !== strpos($class, 'alignleft')) {
        canwbe_append_style($figure, 'text-align:left;');
    }

    foreach ($figure->getElementsByTagName('img') as $image) {
        canwbe_append_style($image, 'max-width:100%;height:auto;border:0;display:inline-block;');
    }
}

/**
 * Convert a Gutenberg columns block into an email-safe table.
 *
 * @since 1.10.1
 *
 * @param DOMDocument $document DOM document.
 * @param DOMElement  $columns  Columns element.
 */
function canwbe_convert_columns_to_email_table($document, $columns) {
    $column_nodes = array();

    foreach ($columns->childNodes as $child) {
        if ($child instanceof DOMElement && false !== strpos(' ' . $child->getAttribute('class') . ' ', ' wp-block-column ')) {
            $column_nodes[] = $child;
        }
    }

    if (empty($column_nodes)) {
        return;
    }

    $width = floor(100 / count($column_nodes));
    $table = $document->createElement('table');
    $table->setAttribute('role', 'presentation');
    $table->setAttribute('width', '100%');
    $table->setAttribute('cellspacing', '0');
    $table->setAttribute('cellpadding', '0');
    $table->setAttribute('border', '0');
    $table->setAttribute('style', 'width:100%;border-collapse:collapse;');

    $row = $document->createElement('tr');

    foreach ($column_nodes as $column) {
        $cell = $document->createElement('td');
        $cell->setAttribute('width', $width . '%');
        $cell->setAttribute('valign', 'top');
        $cell->setAttribute('style', 'width:' . $width . '%;vertical-align:top;padding:0 10px;');

        while ($column->firstChild) {
            $cell->appendChild($column->firstChild);
        }

        $row->appendChild($cell);
    }

    $table->appendChild($row);
    $columns->parentNode->replaceChild($table, $columns);
}

/**
 * Append inline CSS to a DOM element.
 *
 * @since 1.10.1
 *
 * @param DOMElement $element Element to update.
 * @param string     $style   CSS declarations.
 */
function canwbe_append_style($element, $style) {
    $current_style = $element->getAttribute('style');
    $element->setAttribute('style', rtrim($current_style, ';') . ';' . $style);
}

/**
 * Get a DOM element's inner HTML.
 *
 * @since 1.10.1
 *
 * @param DOMElement $element Element to read.
 * @return string Inner HTML.
 */
function canwbe_dom_inner_html($element) {
    $html = '';

    foreach ($element->childNodes as $child) {
        $html .= $element->ownerDocument->saveHTML($child);
    }

    return $html;
}

/**
 * Append per-recipient footer content to email content.
 *
 * @since 1.10.0
 * @since 1.11.0 Inserts the footer inside the styled container.
 *
 * @param string $html        Email HTML.
 * @param string $footer_html Footer HTML to append.
 * @return string Email HTML with footer content.
 */
function canwbe_append_email_footer_content($html, $footer_html) {
    $design = canwbe_get_email_design();
    $footer = sprintf(
        '<div style="margin-top:%dpx;padding-top:%dpx;border-top:1px solid #e0e0e0;font-family:%s;font-size:%dpx;line-height:%s;color:%s;">%s</div>',
        (int) $design['heading_spacing'],
        (int) $design['paragraph_spacing'],
        $design['font_family'],
        max(13, (int) $design['font_size'] - 3),
        $design['line_height'],
        $design['text_color'],
        $footer_html
    );

    if (false !== strpos($html, CANWBE_FOOTER_PLACEHOLDER)) {
        return str_replace(CANWBE_FOOTER_PLACEHOLDER, $footer, $html);
    }

    return $html . '<br><br>' . $footer;
}

/**
 * Send emails directly (fallback method)
 */
function canwbe_send_direct_emails($post, $subscribers, $email_data) {
    canwbe_log('Using direct email sending (batch system not available)', array(
        'post_id' => $post->ID,
        'subscriber_count' => count($subscribers)
    ));

    // Set sender name filter
    canwbe_current_from_name($email_data['from_name']);
    add_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');

    $success_count = 0;
    $failed_count = 0;

    foreach ($subscribers as $subscriber) {
        $token = canwbe_generate_unsubscribe_token($subscriber->ID);
        $login_url = esc_url(home_url('/?canwbe_login=1&user_id=' . $subscriber->ID . '&token=' . $token));
        $final_message = canwbe_append_email_footer_content(
            $email_data['message'],
            '<p><a href="' . $login_url . '">' . esc_html($email_data['unsubscribe_message']) . '</a></p>'
        );

        $mail_sent = wp_mail(
            sanitize_email($subscriber->user_email),
            $email_data['subject'],
            $final_message,
            $email_data['headers']
        );

        if ($mail_sent) {
            $success_count++;

            // Track newsletter statistics
            if (function_exists('canwbe_track_newsletter_sent')) {
                canwbe_track_newsletter_sent($subscriber->ID, $post->ID);
            }
        } else {
            $failed_count++;
            canwbe_log('Direct email failed', array(
                'email' => $subscriber->user_email,
                'post_id' => $post->ID
            ));
        }
    }

    // Remove sender name filter
    remove_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');
    canwbe_current_from_name('');

    canwbe_log('Direct sending completed', array(
        'post_id' => $post->ID,
        'success' => $success_count,
        'failed' => $failed_count
    ));
}

/**
 * Add admin notice for batch queuing
 */
function canwbe_add_batch_admin_notice($post, $batch_id) {
    add_action('admin_notices', function() use ($post, $batch_id) {
        if (is_admin() && isset($_GET['post']) && $_GET['post'] == $post->ID) {
            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <?php
                    printf(
                        __('Newsletter "%s" has been queued for batch sending (Batch ID: %s). <a href="%s">Monitor progress here</a>.', 'create-a-newsletter-with-the-block-editor'),
                        esc_html($post->post_title),
                        esc_html($batch_id),
                        esc_url(admin_url('edit.php?post_type=newsletter&page=canwbe-email-batches'))
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    });
}

/**
 * Adds a test email box to the newsletter editor.
 *
 * @since 1.9.0
 */
function canwbe_add_test_email_meta_box() {
    add_meta_box(
        'canwbe_test_email',
        __('Send Test Email', 'create-a-newsletter-with-the-block-editor'),
        'canwbe_render_test_email_meta_box',
        'newsletter',
        'side',
        'high'
    );
}
add_action('add_meta_boxes_newsletter', 'canwbe_add_test_email_meta_box');

/**
 * Renders the test email meta box.
 *
 * @since 1.9.0
 *
 * @param WP_Post $post Newsletter post.
 */
function canwbe_render_test_email_meta_box($post) {
    $nonce = wp_create_nonce('canwbe_send_test_email_' . $post->ID);
    ?>
    <div id="canwbe_test_email_box" data-post-id="<?php echo esc_attr($post->ID); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
    <p><?php esc_html_e('Send the current newsletter content to a test email address.', 'create-a-newsletter-with-the-block-editor'); ?></p>
    <p>
        <label for="canwbe_test_email_address" class="screen-reader-text">
            <?php esc_html_e('Test email address', 'create-a-newsletter-with-the-block-editor'); ?>
        </label>
        <input
            type="email"
            id="canwbe_test_email_address"
            class="widefat"
            placeholder="<?php esc_attr_e('email@example.com', 'create-a-newsletter-with-the-block-editor'); ?>"
        >
    </p>
    <p>
        <button type="button" class="button button-secondary" id="canwbe_send_test_email_button">
            <?php esc_html_e('Send Test', 'create-a-newsletter-with-the-block-editor'); ?>
        </button>
    </p>
    <p id="canwbe_test_email_result" class="description" aria-live="polite"></p>
    <p class="description">
        <?php esc_html_e('Save the newsletter first if you want recent editor changes included.', 'create-a-newsletter-with-the-block-editor'); ?>
    </p>
    </div>
    <?php
}

/**
 * Enqueues the test email admin handler.
 *
 * @since 1.9.2
 *
 * @param string $hook_suffix Current admin page hook.
 */
function canwbe_enqueue_test_email_admin_script($hook_suffix) {
    if (!in_array($hook_suffix, array('post.php', 'post-new.php'), true)) {
        return;
    }

    $screen = get_current_screen();
    if (!$screen || 'newsletter' !== $screen->post_type) {
        return;
    }

    wp_register_script('canwbe-test-email-admin', false, array(), CANWBE_VERSION, true);
    wp_enqueue_script('canwbe-test-email-admin');

    wp_add_inline_script(
        'canwbe-test-email-admin',
        "(function() {
            document.addEventListener('click', function(event) {
                var button = event.target.closest('#canwbe_send_test_email_button');
                if (!button) {
                    return;
                }

                event.preventDefault();

                var box = document.getElementById('canwbe_test_email_box');
                var input = document.getElementById('canwbe_test_email_address');
                var result = document.getElementById('canwbe_test_email_result');

                if (!box || !input || !result) {
                    return;
                }

                var email = input.value.trim();
                if (!email) {
                    result.textContent = '" . esc_js(__('Please enter a test email address.', 'create-a-newsletter-with-the-block-editor')) . "';
                    return;
                }

                button.disabled = true;
                result.textContent = '" . esc_js(__('Sending test email...', 'create-a-newsletter-with-the-block-editor')) . "';

                var formData = new FormData();
                formData.append('action', 'canwbe_send_test_email');
                formData.append('post_id', box.getAttribute('data-post-id'));
                formData.append('test_email', email);
                formData.append('nonce', box.getAttribute('data-nonce'));

                fetch(ajaxurl, {
                    method: 'POST',
                    body: formData
                })
                    .then(function(response) { return response.json(); })
                    .then(function(data) {
                        result.textContent = data.data && data.data.message
                            ? data.data.message
                            : '" . esc_js(__('Unexpected response.', 'create-a-newsletter-with-the-block-editor')) . "';
                    })
                    .catch(function() {
                        result.textContent = '" . esc_js(__('Test email could not be sent. Please try again.', 'create-a-newsletter-with-the-block-editor')) . "';
                    })
                    .finally(function() {
                        button.disabled = false;
                    });
            });
        })();"
    );
}
add_action('admin_enqueue_scripts', 'canwbe_enqueue_test_email_admin_script');

/**
 * Handles test email submission.
 *
 * @since 1.9.0
 */
function canwbe_handle_send_test_email() {
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;

    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error(array('message' => __('You do not have permission to send this test email.', 'create-a-newsletter-with-the-block-editor')));
    }

    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'canwbe_send_test_email_' . $post_id)) {
        wp_send_json_error(array('message' => __('Security check failed.', 'create-a-newsletter-with-the-block-editor')));
    }

    $test_email = isset($_POST['test_email']) ? sanitize_email($_POST['test_email']) : '';

    if (!is_email($test_email)) {
        wp_send_json_error(array('message' => __('Please enter a valid test email address.', 'create-a-newsletter-with-the-block-editor')));
    }

    $post = get_post($post_id);
    if (!$post || 'newsletter' !== $post->post_type) {
        wp_send_json_error(array('message' => __('Invalid newsletter.', 'create-a-newsletter-with-the-block-editor')));
    }

    $email_data = canwbe_prepare_email_content($post);
    $subject    = sprintf(
        /* translators: %s: newsletter subject */
        __('[Test] %s', 'create-a-newsletter-with-the-block-editor'),
        $email_data['subject']
    );

    $message = canwbe_append_email_footer_content(
        $email_data['message'],
        '<p>' . esc_html__('This is a test email. No subscribers received this message.', 'create-a-newsletter-with-the-block-editor') . '</p>'
    );

    canwbe_current_from_name($email_data['from_name']);
    add_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');

    $sent = wp_mail($test_email, $subject, $message, $email_data['headers']);

    remove_filter('wp_mail_from_name', 'canwbe_filter_mail_from_name');
    canwbe_current_from_name('');

    canwbe_log('Test newsletter email sent', array(
        'post_id' => $post_id,
        'email'   => $test_email,
        'sent'    => $sent,
    ));

    if ($sent) {
        wp_send_json_success(array('message' => __('Test email sent successfully.', 'create-a-newsletter-with-the-block-editor')));
    }

    wp_send_json_error(array('message' => __('Test email could not be sent. Check your mail configuration.', 'create-a-newsletter-with-the-block-editor')));
}
add_action('wp_ajax_canwbe_send_test_email', 'canwbe_handle_send_test_email');

/**
 * Shows admin notices for test email results.
 *
 * @since 1.9.0
 */
function canwbe_show_test_email_notice() {
    if (empty($_GET['canwbe_test_email'])) {
        return;
    }

    $status = sanitize_key($_GET['canwbe_test_email']);
    $messages = array(
        'sent'         => array('success', __('Test email sent successfully.', 'create-a-newsletter-with-the-block-editor')),
        'failed'       => array('error', __('Test email could not be sent. Check your mail configuration.', 'create-a-newsletter-with-the-block-editor')),
        'invalid'      => array('error', __('Please enter a valid test email address.', 'create-a-newsletter-with-the-block-editor')),
        'invalid_post' => array('error', __('Invalid newsletter.', 'create-a-newsletter-with-the-block-editor')),
    );

    if (!isset($messages[$status])) {
        return;
    }

    echo '<div class="notice notice-' . esc_attr($messages[$status][0]) . ' is-dismissible"><p>' . esc_html($messages[$status][1]) . '</p></div>';
}
add_action('admin_notices', 'canwbe_show_test_email_notice');
