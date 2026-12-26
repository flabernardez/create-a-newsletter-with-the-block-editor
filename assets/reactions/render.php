<?php
/**
 * Renders actions on a public newsletter's single template.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$canwbe_id = get_queried_object_id();
if ( ! is_singular( 'newsletter' ) || canwbe_email_render_mode() || did_action( 'canwbe_reactions_rendered' )
	|| 'publish' !== get_post_status( $canwbe_id ) || post_password_required( $canwbe_id )
	|| ( empty( $attributes['fallback'] ) && (int) ( $block->context['postId'] ?? $canwbe_id ) !== $canwbe_id ) ) {
	return;
}
/** Signals that the template already includes the reaction controls. @since 4.0.0 */
do_action( 'canwbe_reactions_rendered' );
// Resolve by action, including templates saved before inner blocks existed.
$canwbe_buttons = array();
foreach ( $block->inner_blocks as $canwbe_child ) {
	if ( 'canwbe/reaction-button' === $canwbe_child->name && is_string( $canwbe_child->attributes['action'] ?? null ) ) {
		$canwbe_buttons[ $canwbe_child->attributes['action'] ] = $canwbe_child;
	}
}
foreach ( canwbe_reaction_labels() as $canwbe_action => $canwbe_label ) {
	if ( ! isset( $canwbe_buttons[ $canwbe_action ] ) ) {
		$canwbe_buttons[ $canwbe_action ] = new WP_Block(
			array(
				'blockName'    => 'canwbe/reaction-button',
				'attrs'        => array( 'action' => $canwbe_action ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}
}
$canwbe_url   = get_permalink( $canwbe_id );
$canwbe_accent = canwbe_reaction_preset( 'reaction_hover' );
$canwbe_wrapper = $canwbe_accent ? array( 'style' => sprintf( '--canwbe-hover:var(--wp--preset--color--%s);', $canwbe_accent ) ) : array();
$canwbe_title = wp_specialchars_decode( wp_strip_all_tags( get_the_title( $canwbe_id ) ), ENT_QUOTES );
$canwbe_ctx   = array(
	'newsletter' => $canwbe_id,
	'endpoint'   => admin_url( 'admin-ajax.php' ),
	'url'        => $canwbe_url,
	'title'      => $canwbe_title,
	'site'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
	'cover'      => get_the_post_thumbnail_url( $canwbe_id, 'large' ) ?: '',
	'count'      => canwbe_like_count( $canwbe_id ),
	'liked'      => false,
	'busy'       => true,
	'open'       => false,
	'hidden'     => ! empty( $attributes['fallback'] ),
	'notice'     => '',
	'error'      => __( 'Could not save your reaction. Please try again.', 'create-a-newsletter-with-the-block-editor' ),
	'storyError' => __( 'Could not create the story. Please try again.', 'create-a-newsletter-with-the-block-editor' ),
	'storyHint'  => __( 'Save the image and add it to your Instagram story.', 'create-a-newsletter-with-the-block-editor' ),
	'preparing'  => false,
	'download'   => '',
);
?>
<div <?php echo get_block_wrapper_attributes( $canwbe_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-interactive="canwbe/reactions"
	<?php echo wp_interactivity_data_wp_context( $canwbe_ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-init="callbacks.init" data-wp-on-window--hashchange="callbacks.target"
	data-wp-bind--hidden="context.hidden">
	<div class="canwbe-actions">
		<?php foreach ( array( 'like', 'comment', 'share' ) as $canwbe_action ) : ?>
			<?php echo $canwbe_buttons[ $canwbe_action ]->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endforeach; ?>
	</div>
	<div id="canwbe-share-panel" class="canwbe-actions" hidden data-wp-bind--hidden="!context.open">
		<?php foreach ( array( 'email', 'whatsapp', 'story', 'download' ) as $canwbe_action ) : ?>
			<?php echo $canwbe_buttons[ $canwbe_action ]->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endforeach; ?>
	</div>
	<div role="status" data-wp-text="context.notice"></div>
</div>
