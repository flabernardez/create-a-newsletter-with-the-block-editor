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
$canwbe_url   = get_permalink( $canwbe_id );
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
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-interactive="canwbe/reactions"
	<?php echo wp_interactivity_data_wp_context( $canwbe_ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-init="callbacks.init" data-wp-on-window--hashchange="callbacks.target"
	data-wp-bind--hidden="context.hidden">
	<div class="canwbe-actions">
		<button type="button" id="canwbe-like" data-wp-on--click="actions.like" data-wp-bind--aria-pressed="context.liked" data-wp-bind--disabled="context.busy">
			<span aria-hidden="true" data-wp-text="state.heart">♡</span>
			<?php esc_html_e( 'Like', 'create-a-newsletter-with-the-block-editor' ); ?>
			<span aria-live="polite" data-wp-text="context.count"><?php echo (int) $canwbe_ctx['count']; ?></span>
		</button>
		<?php if ( comments_open( $canwbe_id ) && 'yes' === get_option( 'canwbe_comment_button_enabled', 'yes' ) ) : ?>
			<a href="#reply-title"><?php esc_html_e( 'Comment', 'create-a-newsletter-with-the-block-editor' ); ?></a>
		<?php endif; ?>
		<button type="button" id="canwbe-share" aria-controls="canwbe-share-panel" data-wp-bind--aria-expanded="context.open" data-wp-on--click="actions.share">
			<span aria-hidden="true">↗</span> <?php esc_html_e( 'Share', 'create-a-newsletter-with-the-block-editor' ); ?>
		</button>
	</div>
	<div id="canwbe-share-panel" class="canwbe-actions" hidden data-wp-bind--hidden="!context.open">
		<a href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode( $canwbe_title ) . '&body=' . rawurlencode( $canwbe_url ) ); ?>"><?php esc_html_e( 'Email', 'create-a-newsletter-with-the-block-editor' ); ?></a>
		<a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $canwbe_title . ' ' . $canwbe_url ) ); ?>">WhatsApp</a>
		<button type="button" data-wp-on--click="actions.story" data-wp-bind--disabled="context.preparing"><?php esc_html_e( 'Instagram story', 'create-a-newsletter-with-the-block-editor' ); ?></button>
		<a hidden download="newsletter.png" data-wp-bind--hidden="!context.download" data-wp-bind--href="context.download"><?php esc_html_e( 'Download image', 'create-a-newsletter-with-the-block-editor' ); ?></a>
	</div>
	<div role="status" data-wp-text="context.notice"></div>
</div>
