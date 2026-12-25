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
        $recipient_roles = array(canwbe_get_default_list_role());
        error_log('CANWBE SEND: recipient_roles empty for post ' . $post->ID . ', using fallback: ' . canwbe_get_default_list_role());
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

    // render_block() reads the global post to build the postId block context, and
    // dynamic blocks such as core/footnotes return nothing without it. Sending runs
    // from cron, where that global is empty. Assigning through $GLOBALS rather than
    // `global $post` on purpose: this function's own parameter is named $post.
    $previous_post   = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
    $GLOBALS['post'] = $post;

	$newsletter_link = get_permalink( $post );
	$donation_index  = 0;
	/**
	 * Numbers donation links separately for each rendering of the newsletter.
	 *
	 * @since 3.1.0
	 * @return string Web destination for this donation.
	 */
	$donation_url = static function () use ( $newsletter_link, $post, &$donation_index ) {
		return $newsletter_link . '#dst-donate-' . $post->ID . '-' . ++$donation_index;
	};

	$previous_mode = canwbe_email_render_mode();
	canwbe_email_render_mode( true );
	add_filter( 'dst_email_url', $donation_url );
	try {
		$newsletter_content = apply_filters( 'the_content', $post->post_content );
	} finally {
		remove_filter( 'dst_email_url', $donation_url );
		canwbe_email_render_mode( $previous_mode );
		$GLOBALS['post'] = $previous_post;
	}

    // Must happen before wp_kses_post() below, which strips iframes outright.
    $newsletter_content = canwbe_convert_embeds_for_email($newsletter_content);

    // Resolve the design tokens for this newsletter (theme defaults + overrides).
    $design = canwbe_get_email_design($post->ID);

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

    // Featured image above the title, as on the web, when the newsletter asks for it.
    $message .= canwbe_get_email_featured_image_html($post);

    // The subject alone does not show the title inside the email, so repeat it here.
    // Styled later, in a pass that runs after the heading styles, so it keeps its own size.
    if ('hide' !== $design['title_display']) {
        $message .= '<h1 class="canwbe-newsletter-title">' . esc_html($post->post_title) . '</h1>';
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

    // Keep the original Gutenberg output, but adapt layout blocks for email clients.
    $message = canwbe_prepare_gutenberg_email_layout($message, $design);

    // After the layout pass on purpose: the button must not pick up the text link
    // styling, and this lands it just above the footer placeholder.
    $message .= canwbe_get_comment_button_html($newsletter_link, $design);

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
 * Builds the featured image shown above the title in the email.
 *
 * Opt-in per newsletter through the canwbe_show_featured_image meta.
 *
 * @since 1.24.0
 *
 * @param WP_Post $post Newsletter post.
 * @return string Image HTML, empty when disabled or there is no image.
 */
function canwbe_get_email_featured_image_html($post) {
    if (!get_post_meta($post->ID, 'canwbe_show_featured_image', true) || !has_post_thumbnail($post)) {
        return '';
    }

    $image_id = get_post_thumbnail_id($post);
    $image    = wp_get_attachment_image_src($image_id, 'large');

    if (!$image) {
        return '';
    }

    $alt = get_post_meta($image_id, '_wp_attachment_image_alt', true);

    return sprintf(
        '<figure class="wp-block-image canwbe-featured-image" style="margin:0 0 24px;"><a href="%s"><img src="%s" alt="%s" width="%d" style="display:block;width:100%%;max-width:100%%;height:auto;border:0;" /></a></figure>',
        esc_url(get_permalink($post)),
        esc_url($image[0]),
        esc_attr($alt ? $alt : $post->post_title),
        (int) $image[1]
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

	// Embed cards are built before wp_kses_post(), which drops the role attribute.
	foreach ($xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " canwbe-embed-card ")]') as $card) {
		$card->setAttribute('role', 'presentation');
	}

	// Before the text styles run, so the stripped anchors never get link styling.
	canwbe_prepare_email_footnotes($document, $xpath);
	canwbe_convert_background_groups_to_email_tables($document, $xpath);

	// Before the text styles, which need to see the size the block asked for.
	canwbe_apply_block_presentation($document, $xpath);

	canwbe_prepare_email_text_spacing($document, $design);

	// After the text styles, whose declarations these need to override.
	canwbe_apply_block_text_colors($document, $xpath);
	canwbe_fix_background_box_spacing($document, $xpath, $design);
	canwbe_style_content_images($document, $xpath, $design);
	canwbe_style_newsletter_title($document, $xpath, $design);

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
 * Turn group blocks that carry a background colour into email-safe tables.
 *
 * The colour lives in a `has-{slug}-background-color` class, which is useless
 * without the theme stylesheet, and Outlook ignores a background on a div. A
 * single-cell table with `bgcolor` is the combination every client honours.
 *
 * @since 1.12.0
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 */
function canwbe_convert_background_groups_to_email_tables($document, $xpath) {
    $groups = $xpath->query(
        '//div[contains(concat(" ", normalize-space(@class), " "), " wp-block-group ")]'
        . '[contains(concat(" ", normalize-space(@class), " "), " has-background ")]'
    );

    foreach (iterator_to_array($groups) as $group) {
        $color = canwbe_get_background_class_color($group->getAttribute('class'));

        if (!$color) {
            continue;
        }

        $cell = $document->createElement('td');
        $cell->setAttribute('bgcolor', $color);

        // The text colour classes travel with the content, so the colour pass
        // still sees the colour the box asks for.
        $text_classes = canwbe_get_text_color_classes($group->getAttribute('class'));
        if ($text_classes) {
            $cell->setAttribute('class', $text_classes);
        }
        $cell->setAttribute('style', sprintf(
            'background-color:%s;%s',
            $color,
            canwbe_get_element_padding_style($group)
        ));

        // Move the children across before the group is replaced.
        while ($group->firstChild) {
            $cell->appendChild($group->firstChild);
        }

        $row = $document->createElement('tr');
        $row->appendChild($cell);

        $table = $document->createElement('table');
        $table->setAttribute('class', 'canwbe-bg-box');
        $table->setAttribute('role', 'presentation');
        $table->setAttribute('width', '100%');
        $table->setAttribute('cellspacing', '0');
        $table->setAttribute('cellpadding', '0');
        $table->setAttribute('border', '0');
        $table->setAttribute('style', 'width:100%;border-collapse:collapse;');
        $table->appendChild($row);

        $group->parentNode->replaceChild($table, $group);
    }
}

/**
 * Move the trailing paragraph spacing from inside a coloured box onto the box.
 *
 * Otherwise the last paragraph adds its bottom margin on top of the cell
 * padding, leaving more air below the text than above it.
 *
 * Must run after canwbe_prepare_email_text_spacing(): canwbe_append_style()
 * concatenates, so the later declaration is the one that wins.
 *
 * @since 1.13.1
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 * @param array       $design   Resolved design tokens.
 */
function canwbe_fix_background_box_spacing($document, $xpath, $design) {
    $spacing = isset($design['paragraph_spacing']) ? (int) $design['paragraph_spacing'] : 20;

    $boxes = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " canwbe-bg-box ")]');

    foreach ($boxes as $box) {
        canwbe_append_style($box, 'margin:0 0 ' . $spacing . 'px;');

        foreach ($xpath->query('.//td', $box) as $cell) {
            $last = null;

            foreach ($cell->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $last = $child;
                }
            }

            // Any block element carries a bottom margin, not just paragraphs.
            if ($last) {
                canwbe_append_style($last, 'margin-bottom:0;');
            }
        }
    }
}

/**
 * Round the corners of the images that belong to the newsletter content.
 *
 * Embed cards keep the radius their own layout sets, so they are left out.
 *
 * @since 1.14.0
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 * @param array       $design   Resolved design tokens.
 */
function canwbe_style_content_images($document, $xpath, $design) {
    $radius = isset($design['image_border_radius']) ? (int) $design['image_border_radius'] : 0;

    if ($radius <= 0) {
        return;
    }

    $images = $xpath->query(
        '//img[not(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " canwbe-embed-card ")])]'
    );

    foreach ($images as $image) {
        canwbe_append_style($image, 'border-radius:' . $radius . 'px;');
    }
}

/**
 * Apply the configured size and colour to the newsletter title.
 *
 * Must run after canwbe_prepare_email_text_spacing(), which styles every heading:
 * canwbe_append_style() concatenates, so the later declaration is the one kept.
 *
 * @since 1.14.0
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 * @param array       $design   Resolved design tokens.
 */
function canwbe_style_newsletter_title($document, $xpath, $design) {
    $titles = $xpath->query(
        '//*[contains(concat(" ", normalize-space(@class), " "), " canwbe-newsletter-title ")]'
    );

    $size  = isset($design['title_size']) ? (int) $design['title_size'] : 32;
    $color = ! empty($design['title_color']) ? $design['title_color'] : $design['text_color'];

	$align = $design['title_align'] ?? '';
	foreach ( $titles as $title ) {
		canwbe_append_style( $title, sprintf( 'font-size:%dpx;color:%s;', $size, $color ) );
		if ( in_array( $align, canwbe_get_email_design_enum_values( 'title_align' ), true ) ) {
			$title->setAttribute( 'align', $align );
			canwbe_append_style( $title, 'text-align:' . $align . ';' );
		}
	}
}

/**
 * Resolve the colour behind a `has-{slug}-background-color` class.
 *
 * @since 1.12.0
 *
 * @param string $class_attribute Class attribute of the element.
 * @return string Hex colour, or empty string when it cannot be resolved.
 */
function canwbe_get_background_class_color($class_attribute) {
    if (!preg_match('/has-([a-z0-9\-]+)-background-color/i', $class_attribute, $matches)) {
        return '';
    }

    $palette = canwbe_get_theme_palette();
    $slug    = sanitize_key($matches[1]);

    return isset($palette[$slug]) ? $palette[$slug] : '';
}

/**
 * Read the padding already present on an element, keeping only absolute values.
 *
 * The CSS variables have been resolved to pixels by this point; anything still
 * unresolved is dropped rather than emitted as invalid CSS.
 *
 * @since 1.12.0
 *
 * @param DOMElement $element Element to inspect.
 * @return string Padding declarations, or a sensible default.
 */
function canwbe_get_element_padding_style($element) {
    $style   = $element->getAttribute('style');
    $padding = '';

    foreach (array('padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'padding') as $property) {
        if (preg_match('/(?:^|;)\s*' . $property . '\s*:\s*([^;]+)/i', $style, $matches)) {
            $value = trim($matches[1]);

            if (false === strpos($value, 'var(')) {
                $padding .= $property . ':' . $value . ';';
            }
        }
    }

    return $padding ? $padding : 'padding:20px;';
}

/**
 * Strip the footnote anchors, which cannot work inside an email.
 *
 * Both anchors the core block emits are in-page jumps. The reference marker is
 * unwrapped so the superscript number survives and still ties the note to its
 * place in the text; the return arrow is dropped entirely, being pure navigation.
 *
 * @since 1.11.2
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 */
function canwbe_prepare_email_footnotes($document, $xpath) {
    // Reference markers in the body: <sup class="fn"><a href="#id">1</a></sup>.
    $references = $xpath->query('//sup[contains(concat(" ", normalize-space(@class), " "), " fn ")]//a');

    foreach (iterator_to_array($references) as $anchor) {
        $anchor->parentNode->replaceChild(
            $document->createTextNode($anchor->textContent),
            $anchor
        );
    }

    // Return arrows inside the footnote list.
    $returns = $xpath->query(
        '//ol[contains(concat(" ", normalize-space(@class), " "), " wp-block-footnotes ")]//a[starts-with(@href, "#")]'
    );

    foreach (iterator_to_array($returns) as $anchor) {
        $anchor->parentNode->removeChild($anchor);
    }
}

/**
 * Whether an element already declares its own font size.
 *
 * @since 1.16.0
 *
 * @param DOMElement $element Element to inspect.
 * @return bool
 */
function canwbe_has_own_font_size($element) {
    return (bool) preg_match('/(?:^|;)\s*font-size\s*:/i', $element->getAttribute('style'));
}

/**
 * Drop the font-size declaration from a style string.
 *
 * @since 1.16.0
 *
 * @param string $style Style declarations.
 * @return string Same declarations without font-size.
 */
function canwbe_style_without_font_size($style) {
    return preg_replace('/font-size\s*:[^;]+;\s*/i', '', $style);
}

/**
 * Turn the block presentation classes into inline styles.
 *
 * Gutenberg expresses alignment and preset font sizes as CSS classes, which mean
 * nothing in an email because the theme stylesheet is not there.
 *
 * @since 1.16.0
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 */
function canwbe_apply_block_presentation($document, $xpath) {
    $font_sizes = function_exists('canwbe_get_theme_font_sizes') ? canwbe_get_theme_font_sizes() : array();

    $elements = $xpath->query('//p[@class] | //h1[@class] | //h2[@class] | //h3[@class] | //h4[@class] | //h5[@class] | //h6[@class]');

    foreach ($elements as $element) {
        if (canwbe_is_inside_embed_card($element)) {
            continue;
        }

        $class = $element->getAttribute('class');

        if (preg_match('/has-text-align-(center|right|left)/', $class, $matches)) {
            canwbe_append_style($element, 'text-align:' . $matches[1] . ';');
            // Outlook's Word engine is unreliable with text-align on a block, but it
            // always honours the align attribute.
            $element->setAttribute('align', $matches[1]);
        }

        if (preg_match('/has-([a-z0-9\-]+)-font-size/', $class, $matches)) {
            $slug = sanitize_key($matches[1]);

            if (isset($font_sizes[$slug])) {
                canwbe_append_style($element, 'font-size:' . (int) $font_sizes[$slug] . 'px;');
            }
        }
    }
}

/**
 * Whether an element belongs to an embed card.
 *
 * Cards ship their own complete styling, so the generic text rules must leave
 * them alone or they would overwrite their sizes and colours.
 *
 * @since 1.14.0
 *
 * @param DOMNode $element Element to inspect.
 * @return bool True when the element sits inside a card.
 */
function canwbe_is_inside_embed_card($element) {
    for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
        if (false !== strpos(' ' . $node->getAttribute('class') . ' ', ' canwbe-embed-card ')) {
            return true;
        }
    }

    return false;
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
		if (canwbe_is_inside_embed_card($paragraph)) {
			continue;
		}

		// Keep the size the block asked for; appending ours would override it.
		$style = canwbe_has_own_font_size($paragraph)
			? canwbe_style_without_font_size($body_style)
			: $body_style;

		canwbe_append_style($paragraph, 'margin:0 0 ' . (int) $design['paragraph_spacing'] . 'px;' . $style);
	}

	foreach (array('li', 'td') as $tag) {
		foreach ($document->getElementsByTagName($tag) as $element) {
			if (canwbe_is_inside_embed_card($element)) {
				continue;
			}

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
			if (canwbe_is_inside_embed_card($heading)) {
				continue;
			}

			$heading_style = sprintf(
				'margin:%dpx 0 %dpx;font-family:%s;font-size:%dpx;line-height:%s;color:%s;',
				(int) $design['heading_spacing'],
				(int) round($design['heading_spacing'] / 3),
				$design['heading_font_family'],
				$size,
				$design['heading_line_height'],
				$design['text_color']
			);

			if (canwbe_has_own_font_size($heading)) {
				$heading_style = canwbe_style_without_font_size($heading_style);
			}

			canwbe_append_style($heading, $heading_style);
		}
	}

	// Captions before links, so a link inside a caption inherits the smaller size.
	$caption_style = canwbe_get_caption_style_css($design);

	foreach ($document->getElementsByTagName('figcaption') as $caption) {
		canwbe_append_style($caption, $caption_style);
	}

	$link_style = canwbe_get_link_style_css($design);

	foreach ($document->getElementsByTagName('a') as $link) {
		$classes = preg_split( '/\s+/', $link->getAttribute( 'class' ) );
		if ( array_intersect( array( 'wp-block-button__link', 'wp-element-button' ), $classes ) ) {
			canwbe_style_email_button( $link );
			continue;
		}
		// An anchor wrapping an image, or one inside a card, is not a text link: the
		// bold, the underline and the background belong to words, not to a picture.
		if ($link->getElementsByTagName('img')->length
			|| $link->getElementsByTagName('table')->length
			|| canwbe_is_inside_embed_card($link)) {
			$classes = trim($link->getAttribute('class') . ' canwbe-media-link');
			$link->setAttribute('class', $classes);
			continue;
		}

		$link->setAttribute( 'class', trim( $link->getAttribute( 'class' ) . ' canwbe-text-link' ) );
		canwbe_append_style($link, $link_style);
	}
}

/**
 * Inlines theme button styles while preserving the block's own overrides.
 *
 * @since 2.2.0
 *
 * @param DOMElement $link Button anchor.
 */
function canwbe_style_email_button( $link ) {
	$theme  = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();
	$button = array_replace_recursive(
		$theme['elements']['button'] ?? array(),
		$theme['blocks']['core/button'] ?? array(),
		$theme['blocks']['core/button']['elements']['button'] ?? array()
	);
	$variables = canwbe_get_default_css_variables();
	$colors    = $button['color'] ?? array();
	$text      = canwbe_get_block_text_color( $link );
	$fill      = canwbe_get_background_class_color( $link->getAttribute( 'class' ) );
	$outline   = preg_match( '/\bis-style-outline\b/', $link->parentNode->getAttribute( 'class' ) );
	$fallbacks = array(
		'color'            => $outline ? '#32373c' : '#fff',
		'background-color' => $outline ? 'transparent' : '#32373c',
	);
	$defaults  = array(
		'color'            => $text ?: ( $outline ? ( $theme['color']['text'] ?? '' ) : ( $colors['text'] ?? '' ) ),
		'background-color' => $fill ?: ( $outline ? 'transparent' : ( $colors['background'] ?? '' ) ),
		'border-radius'    => $button['border']['radius'] ?? '9999px',
		'font-weight'      => $button['typography']['fontWeight'] ?? 'inherit',
		'font-size'        => $button['typography']['fontSize'] ?? 'inherit',
		'line-height'      => $button['typography']['lineHeight'] ?? '1.4',
	);
	$padding = $button['spacing']['padding'] ?? array();
	foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
		$defaults[ 'padding-' . $side ] = is_array( $padding ) ? ( $padding[ $side ] ?? '' ) : $padding;
	}
	$css  = 'display:inline-block;text-align:center;text-decoration:none;padding:0.75em 1.5em;';
	$css .= $outline ? 'border:2px solid currentColor;' : 'border:0;';
	foreach ( $defaults as $property => $value ) {
		$value = is_scalar( $value ) ? canwbe_replace_css_variables( (string) $value, $variables ) : '';
		if ( '' === $value || str_contains( $value, 'var(' ) || str_contains( $value, 'calc(' ) ) {
			$value = $fallbacks[ $property ] ?? '';
		}
		if ( '' !== $value ) {
			$css .= $property . ':' . $value . ';';
		}
	}
	$link->setAttribute( 'style', $css . $link->getAttribute( 'style' ) );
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

    $widths = canwbe_get_column_widths($column_nodes);
    $last   = count($column_nodes) - 1;
    $table  = $document->createElement('table');
    $table->setAttribute('role', 'presentation');
    $table->setAttribute('width', '100%');
    $table->setAttribute('cellspacing', '0');
    $table->setAttribute('cellpadding', '0');
    $table->setAttribute('border', '0');
    $table->setAttribute('style', 'width:100%;border-collapse:collapse;');

    $row = $document->createElement('tr');

    foreach ($column_nodes as $index => $column) {
        $width = $widths[$index];

        // The gap goes between columns only, as on the web: the outer edges stay
        // flush with the container, or a coloured box would gain extra padding.
        $padding_left  = 0 === $index ? 0 : 10;
        $padding_right = $last === $index ? 0 : 10;

        $cell = $document->createElement('td');
        $cell->setAttribute('width', $width . '%');
        $cell->setAttribute('valign', 'top');
        $cell->setAttribute('style', sprintf(
            'width:%s%%;vertical-align:top;padding:0 %dpx 0 %dpx;',
            $width,
            $padding_right,
            $padding_left
        ));

        while ($column->firstChild) {
            $cell->appendChild($column->firstChild);
        }

        $row->appendChild($cell);
    }

    $table->appendChild($row);
    $columns->parentNode->replaceChild($table, $columns);
}

/**
 * Get the widths of a set of columns, as percentages.
 *
 * Uses the flex-basis the editor saved when it is a percentage, and shares
 * whatever is left among the columns that have none.
 *
 * @since 1.18.1
 *
 * @param DOMElement[] $column_nodes Column elements.
 * @return array Widths in percent, in the same order as the columns.
 */
function canwbe_get_column_widths($column_nodes) {
    $widths    = array();
    $assigned  = 0;
    $unsized   = 0;

    foreach ($column_nodes as $index => $column) {
        if (preg_match('/flex-basis\s*:\s*([\d.]+)%/i', $column->getAttribute('style'), $matches)) {
            $widths[$index] = (float) $matches[1];
            $assigned      += $widths[$index];
        } else {
            $widths[$index] = null;
            $unsized++;
        }
    }

    $share = $unsized ? max(0, 100 - $assigned) / $unsized : 0;

    foreach ($widths as $index => $width) {
        $widths[$index] = round(null === $width ? $share : $width, 2);
    }

    return $widths;
}

/**
 * Keep only the text colour classes from a class attribute.
 *
 * @since 1.18.1
 *
 * @param string $class_attribute Class attribute of the element.
 * @return string Text colour classes, or empty string.
 */
function canwbe_get_text_color_classes($class_attribute) {
    $classes = preg_split('/\s+/', trim($class_attribute));

    if (!in_array('has-text-color', $classes, true)) {
        return '';
    }

    $kept = array('has-text-color');

    foreach ($classes as $class) {
        if (canwbe_is_text_color_class($class)) {
            $kept[] = $class;
        }
    }

    return implode(' ', $kept);
}

/**
 * Whether a class is a `has-{slug}-color` text colour preset.
 *
 * @since 1.18.1
 *
 * @param string $class Single class name.
 * @return bool
 */
function canwbe_is_text_color_class($class) {
    return (bool) preg_match('/^has-[a-z0-9\-]+-color$/', $class)
        && !preg_match('/-background-color$/', $class)
        && !in_array($class, array('has-text-color', 'has-link-color', 'has-border-color'), true);
}

/**
 * Resolve the text colour a block asks for, from its preset class or inline style.
 *
 * @since 1.18.1
 *
 * @param DOMElement $element Element to inspect.
 * @return string Colour value, or empty string.
 */
function canwbe_get_block_text_color($element) {
    $palette = canwbe_get_theme_palette();

    foreach (preg_split('/\s+/', trim($element->getAttribute('class'))) as $class) {
        if (canwbe_is_text_color_class($class)) {
            $slug = sanitize_key(substr($class, 4, -6));

            if (isset($palette[$slug])) {
                return $palette[$slug];
            }
        }
    }

    // Custom colours are saved inline; the variables are resolved by now.
    if (preg_match('/(?:^|;)\s*color\s*:\s*(#[0-9a-f]{3,8}|rgba?\([^)]+\))/i', $element->getAttribute('style'), $matches)) {
        return $matches[1];
    }

    return '';
}

/**
 * Apply the text colours chosen in the editor, which live in CSS classes.
 *
 * The text styles write the global colour inline on every element, so without
 * this pass a light text inside a dark box would come out dark. The query
 * returns elements in document order, so an inner block that sets its own
 * colour is processed after its container and wins.
 *
 * Links are left out: they keep the link colour from the email design.
 *
 * @since 1.18.1
 *
 * @param DOMDocument $document DOM document.
 * @param DOMXPath    $xpath    DOM xpath.
 */
function canwbe_apply_block_text_colors($document, $xpath) {
    $text_tags = array('p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'td', 'figcaption', 'blockquote');

    $colored = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " has-text-color ")]');

    foreach ($colored as $element) {
        if (canwbe_is_inside_embed_card($element)) {
            continue;
        }

        $color = canwbe_get_block_text_color($element);

        if (!$color) {
            continue;
        }

        $targets = array($element);

        foreach ($xpath->query('.//p | .//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//li | .//td | .//figcaption', $element) as $descendant) {
            $targets[] = $descendant;
        }

        foreach ($targets as $target) {
            if (in_array(strtolower($target->tagName), $text_tags, true) && !canwbe_is_inside_embed_card($target)) {
                canwbe_append_style($target, 'color:' . $color . ';');
            }
        }
    }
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
 * Build the button that invites the reader to comment on the web.
 *
 * Rendered as a table with bgcolor, which is the combination every mail client
 * honours for buttons.
 *
 * @since 1.15.0
 *
 * @param string $permalink Newsletter permalink.
 * @param array  $design    Resolved design tokens.
 * @return string Button HTML, empty when the option is off.
 */
function canwbe_get_comment_button_html($permalink, $design) {
    if ('yes' !== get_option('canwbe_comment_button_enabled', 'yes')) {
        return '';
    }

    $label = get_option(
        'canwbe_comment_button_text',
        __('apoya con tu comentario', 'create-a-newsletter-with-the-block-editor')
    );

    if ('' === trim($label)) {
        return '';
    }

    $background = ! empty($design['link_underline_color'])
        ? $design['link_underline_color']
        : $design['link_color'];

    return sprintf(
        '<table class="canwbe-button" role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="width:100%%;border-collapse:collapse;margin:%dpx 0 0;">'
        . '<tr><td align="center" style="padding:0;">'
        . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse:separate;">'
        . '<tr><td bgcolor="%s" align="center" style="background-color:%s;border-radius:6px;padding:14px 28px;">'
        . '<a href="%s" style="display:inline-block;font-family:%s;font-size:%dpx;font-weight:bold;color:#ffffff;text-decoration:none;">%s</a>'
        . '</td></tr></table>'
        . '</td></tr></table>',
        (int) $design['heading_spacing'],
        esc_attr($background),
        esc_attr($background),
        esc_url($permalink . '#reply-title'),
        esc_attr($design['font_family']),
        (int) $design['font_size'],
        esc_html($label)
    );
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
        $login_url = canwbe_email_href(home_url('/?canwbe_login=1&user_id=' . $subscriber->ID . '&token=' . $token));
        $final_message = canwbe_append_email_footer_content(
            $email_data['message'],
            '<p><a href="' . $login_url . '">' . esc_html($email_data['unsubscribe_message']) . '</a></p>'
        );

        $tracking = canwbe_stats_prepare($post->ID, $subscriber->ID, $final_message);
        $mail_sent = wp_mail(
            sanitize_email($subscriber->user_email),
            $email_data['subject'],
            $final_message,
            $email_data['headers']
        );

        if ($mail_sent) {
            if ($tracking) {
                canwbe_stats_sent($post->ID, $tracking);
            }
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
