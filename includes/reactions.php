<?php
/**
 * Newsletter reactions and sharing.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the fixed actions in template order for the editor and web view.
 *
 * @since 4.1.0
 * @return array
 */
function canwbe_reaction_labels() {
	return array(
		'like'     => __( 'Like', 'create-a-newsletter-with-the-block-editor' ),
		'comment'  => __( 'Comment', 'create-a-newsletter-with-the-block-editor' ),
		'share'    => __( 'Share', 'create-a-newsletter-with-the-block-editor' ),
		'email'    => __( 'Email', 'create-a-newsletter-with-the-block-editor' ),
		'whatsapp' => 'WhatsApp',
		'story'    => __( 'Instagram story', 'create-a-newsletter-with-the-block-editor' ),
		'download' => __( 'Download image', 'create-a-newsletter-with-the-block-editor' ),
	);
}

/**
 * Prioritizes highlight and accent presets while retaining theme palette names.
 *
 * @since 4.2.0
 * @return array
 */
function canwbe_heart_palette() {
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return array();
	}
	$palette = wp_get_global_settings( array( 'color', 'palette' ) );
	$colors  = $palette['theme'] ?? array();
	if ( empty( $colors ) ) {
		$colors = $palette['default'] ?? array();
	}
	$colors = array_merge( $colors, $palette['custom'] ?? array() );
	$groups = array( array(), array(), array() );
	foreach ( $colors as $color ) {
		if ( empty( $color['slug'] ) || empty( $color['color'] ) ) {
			continue;
		}
		$slug  = sanitize_key( $color['slug'] );
		$group = preg_match( '/^highlight/', $slug ) ? 0 : ( preg_match( '/^accent|^vivid-red$/', $slug ) ? 1 : 2 );
		$groups[ $group ][ $slug ] = array(
			'slug'  => $slug,
			'name'  => $color['name'] ?? $slug,
			'color' => $color['color'],
		);
	}
	return $groups[0] + $groups[1] + $groups[2];
}

/**
 * Resolves a reaction preset against the current theme and site settings.
 *
 * @since 4.2.0
 * @param string $field Design setting.
 * @param string $local Optional block override.
 * @return string
 */
function canwbe_reaction_preset( $field, $local = '' ) {
	$palette = canwbe_heart_palette();
	$design  = canwbe_get_global_design_overrides();
	foreach ( array( $local, $design[ $field ] ?? '' ) as $slug ) {
		if ( is_string( $slug ) && isset( $palette[ $slug ] ) ) {
			return $slug;
		}
	}
	return (string) array_key_first( $palette );
}

/**
 * Registers the template block on sites with the Interactivity API.
 *
 * @since 4.0.0
 */
function canwbe_register_reactions() {
	if ( ! function_exists( 'wp_interactivity_data_wp_context' ) ) {
		return;
	}
	$url = CANWBE_PLUGIN_URL . 'assets/reactions/';
	wp_register_script( 'canwbe-reactions-editor', $url . 'editor.js', array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components' ), CANWBE_VERSION, true );
	wp_localize_script(
		'canwbe-reactions-editor',
		'canwbeReactions',
		array(
			'title'   => __( 'Newsletter reactions', 'create-a-newsletter-with-the-block-editor' ),
			'button'  => __( 'Reaction button', 'create-a-newsletter-with-the-block-editor' ),
			'actions' => canwbe_reaction_labels(),
			'heart'   => __( 'Active heart color', 'create-a-newsletter-with-the-block-editor' ),
			'palette' => array_values( canwbe_heart_palette() ),
			'active'  => canwbe_reaction_preset( 'reaction_heart' ),
			'hover'   => canwbe_reaction_preset( 'reaction_hover' ),
		)
	);
	wp_register_script_module( 'canwbe-reactions-view', $url . 'view.js', array( '@wordpress/interactivity' ), CANWBE_VERSION );
	wp_register_style( 'canwbe-reactions', $url . 'style.css', array(), CANWBE_VERSION );
	register_block_type( CANWBE_PLUGIN_PATH . 'assets/reactions/button' );
	register_block_type( CANWBE_PLUGIN_PATH . 'assets/reactions', array( 'skip_inner_blocks' => true ) );
	add_action( 'wp_enqueue_scripts', 'canwbe_enqueue_reactions' );
	add_action( 'wp_footer', 'canwbe_reaction_fallback', 5 );
	register_post_meta(
		'newsletter',
		'_canwbe_like',
		array(
			'type'              => 'string',
			'single'            => false,
			'show_in_rest'      => false,
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
}
add_action( 'init', 'canwbe_register_reactions', 20 );

/**
 * Includes the module in the import map before the footer fallback renders.
 *
 * @since 4.0.0
 */
function canwbe_enqueue_reactions() {
	if ( is_singular( 'newsletter' ) ) {
		wp_enqueue_script_module( 'canwbe-reactions-view' );
		wp_enqueue_style( 'canwbe-reactions' );
	}
}

/**
 * Provides an email destination before the template block has been placed.
 *
 * @since 4.0.0
 */
function canwbe_reaction_fallback() {
	if ( is_singular( 'newsletter' ) && ! did_action( 'canwbe_reactions_rendered' ) ) {
		echo do_blocks( '<!-- wp:canwbe/reactions {"fallback":true} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Adds email-safe buttons after layout processing. Links never record a vote.
 *
 * @since 4.0.0
 * @param string $url    Newsletter permalink.
 * @param array  $design Email design.
 * @return string
 */
function canwbe_get_email_actions_html( $url, $design ) {
	$html = canwbe_get_comment_button_html( $url, $design );
	if ( ! function_exists( 'wp_interactivity_data_wp_context' ) ) {
		return $html;
	}
	$buttons = array(
		'like'  => '♡ ' . __( 'Like', 'create-a-newsletter-with-the-block-editor' ),
		'share' => '↗ ' . __( 'Share', 'create-a-newsletter-with-the-block-editor' ),
	);
	$html .= '<table class="canwbe-button" role="presentation" align="center" cellpadding="0" cellspacing="8" style="margin:8px auto;"><tr>';
	foreach ( $buttons as $action => $label ) {
		$html .= sprintf(
			'<td align="center" style="border:1px solid %1$s;border-radius:20px;"><a href="%2$s" style="display:inline-block;padding:10px 16px;font-family:%3$s;color:%1$s;text-decoration:none;font-weight:600;">%4$s</a></td>',
			esc_attr( $design['link_color'] ),
			esc_url( $url . '#canwbe-' . $action ),
			esc_attr( $design['font_family'] ),
			esc_html( $label )
		);
	}
	return $html . '</tr></table>';
}

/**
 * Counts distinct votes without exposing identities to the block or REST API.
 *
 * @since 4.0.0
 * @param int $post_id Newsletter ID.
 * @return int
 */
function canwbe_like_count( $post_id ) {
	global $wpdb;
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT meta_value) FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s",
			$post_id,
			'_canwbe_like'
		)
	);
}

/**
 * Reads or sets the current reader's vote. Only a deliberate POST can change it.
 *
 * @since 4.0.0
 */
function canwbe_reaction_request() {
	$post_id = isset( $_POST['newsletter'] ) && is_string( $_POST['newsletter'] ) ? absint( $_POST['newsletter'] ) : 0;
	$post    = get_post( $post_id );
	if ( ! $post_id || ! $post || 'newsletter' !== $post->post_type || 'publish' !== $post->post_status || post_password_required( $post ) ) {
		wp_send_json_error( null, 404 );
	}
	$cookie = 'canwbe_reader_' . get_current_blog_id();
	$reader = isset( $_COOKIE[ $cookie ] ) && is_string( $_COOKIE[ $cookie ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) : '';
	$user   = get_current_user_id();
	$action = 'canwbe_like_' . $post_id;
	$change = isset( $_POST['liked'] );
	if ( $change ) {
		check_ajax_referer( $action, 'nonce' );
		if ( ! in_array( $_POST['liked'], array( '0', '1' ), true ) || 'XMLHttpRequest' !== ( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! $user && '1' === $_POST['liked'] && ! wp_is_uuid( $reader, 4 ) ) {
			$reader = wp_generate_uuid4();
			setcookie(
				$cookie,
				$reader,
				array(
					'expires'  => time() + YEAR_IN_SECONDS,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}
	$identity = $user ? 'user:' . $user : 'guest:' . $reader;
	$key      = hash_hmac( 'sha256', $post_id . ':' . $identity, wp_salt( 'auth' ) );
	$liked    = in_array( $key, get_post_meta( $post_id, '_canwbe_like', false ), true );
	if ( $change && $liked !== ( '1' === $_POST['liked'] ) ) {
		$saved = $liked ? delete_post_meta( $post_id, '_canwbe_like', $key ) : add_post_meta( $post_id, '_canwbe_like', $key );
		if ( ! $saved ) {
			wp_send_json_error( null, 409 );
		}
		$liked = ! $liked;
	}
	wp_send_json_success(
		array(
			'liked' => $liked,
			'count' => canwbe_like_count( $post_id ),
			'nonce' => wp_create_nonce( $action ),
		)
	);
}
add_action( 'wp_ajax_canwbe_reaction', 'canwbe_reaction_request' );
add_action( 'wp_ajax_nopriv_canwbe_reaction', 'canwbe_reaction_request' );
