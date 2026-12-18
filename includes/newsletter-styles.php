<?php
/**
 * Newsletter Front-end Styles
 *
 * Applies the newsletter design tokens to the web view, so a newsletter looks
 * the same on the site as it does in the inbox.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Build the front-end CSS for a newsletter.
 *
 * Colours arrive as CSS variables here, so the styles keep following the theme
 * if its palette changes.
 *
 * @since 1.11.0
 *
 * @param int $post_id Newsletter ID.
 * @return string CSS rules, empty if there is nothing to style.
 */
function canwbe_get_newsletter_frontend_css( $post_id ) {
	$design     = canwbe_get_email_design( $post_id, array(), 'web' );
	$link_style = canwbe_get_link_style_css( $design );

	if ( '' === $link_style ) {
		return '';
	}

	return sprintf( '.single-newsletter .entry-content a:not(:where(figure a, .wp-block-button__link, .wp-element-button)) { %s }', $link_style );
}

/**
 * Enqueue the newsletter styles on single newsletter views.
 *
 * @since 1.11.0
 */
function canwbe_enqueue_newsletter_styles() {
	if ( ! is_singular( 'newsletter' ) ) {
		return;
	}

	$css = canwbe_get_newsletter_frontend_css( get_the_ID() );

	if ( '' === $css ) {
		return;
	}

	wp_register_style( 'canwbe-newsletter', false, array(), CANWBE_VERSION );
	wp_enqueue_style( 'canwbe-newsletter' );
	wp_add_inline_style( 'canwbe-newsletter', $css );
}
add_action( 'wp_enqueue_scripts', 'canwbe_enqueue_newsletter_styles' );
