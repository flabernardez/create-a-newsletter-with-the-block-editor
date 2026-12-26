<?php
/**
 * Applies native block supports directly to the interactive element.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$canwbe_action = $attributes['action'] ?? '';
$canwbe_labels = canwbe_reaction_labels();
if ( ! is_string( $canwbe_action ) || ! isset( $canwbe_labels[ $canwbe_action ] ) || ! is_singular( 'newsletter' ) || canwbe_email_render_mode() ) {
	return;
}
$canwbe_id    = get_queried_object_id();
$canwbe_label = $canwbe_labels[ $canwbe_action ];
$canwbe_extra = array( 'class' => 'wp-block-canwbe-reaction-button' );
if ( 'like' === $canwbe_action ) {
	$canwbe_slug = canwbe_reaction_preset( 'reaction_heart', $attributes['heartColor'] ?? '' );
	if ( $canwbe_slug ) {
		$canwbe_extra['style'] = sprintf( '--canwbe-heart-color:var(--wp--preset--color--%s);', $canwbe_slug );
	}
}
$canwbe_attrs = get_block_wrapper_attributes( $canwbe_extra );
if ( in_array( $canwbe_action, array( 'email', 'whatsapp' ), true ) ) {
	$canwbe_title = wp_specialchars_decode( wp_strip_all_tags( get_the_title( $canwbe_id ) ), ENT_QUOTES );
	$canwbe_url   = get_permalink( $canwbe_id );
}
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes get_block_wrapper_attributes().
?>
<?php if ( 'like' === $canwbe_action ) : ?>
	<button <?php echo $canwbe_attrs; ?> type="button" id="canwbe-like" data-wp-on--click="actions.like" data-wp-bind--aria-pressed="context.liked" data-wp-bind--disabled="context.busy">
		<span aria-hidden="true" data-wp-text="state.heart">♡</span>
		<?php echo esc_html( $canwbe_label ); ?>
		<span aria-live="polite" data-wp-text="context.count"></span>
	</button>
<?php elseif ( 'comment' === $canwbe_action && comments_open( $canwbe_id ) && 'yes' === get_option( 'canwbe_comment_button_enabled', 'yes' ) ) : ?>
	<a <?php echo $canwbe_attrs; ?> href="#reply-title"><?php echo esc_html( $canwbe_label ); ?></a>
<?php elseif ( 'share' === $canwbe_action ) : ?>
	<button <?php echo $canwbe_attrs; ?> type="button" id="canwbe-share" aria-controls="canwbe-share-panel" data-wp-bind--aria-expanded="context.open" data-wp-on--click="actions.share">
		<span aria-hidden="true">↗</span> <?php echo esc_html( $canwbe_label ); ?>
	</button>
<?php elseif ( 'email' === $canwbe_action ) : ?>
	<a <?php echo $canwbe_attrs; ?> href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode( $canwbe_title ) . '&body=' . rawurlencode( $canwbe_url ) ); ?>"><?php echo esc_html( $canwbe_label ); ?></a>
<?php elseif ( 'whatsapp' === $canwbe_action ) : ?>
	<a <?php echo $canwbe_attrs; ?> target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $canwbe_title . ' ' . $canwbe_url ) ); ?>"><?php echo esc_html( $canwbe_label ); ?></a>
<?php elseif ( 'story' === $canwbe_action ) : ?>
	<button <?php echo $canwbe_attrs; ?> type="button" data-wp-on--click="actions.story" data-wp-bind--disabled="context.preparing"><?php echo esc_html( $canwbe_label ); ?></button>
<?php elseif ( 'download' === $canwbe_action ) : ?>
	<a <?php echo $canwbe_attrs; ?> hidden download="newsletter.png" data-wp-bind--hidden="!context.download" data-wp-bind--href="context.download"><?php echo esc_html( $canwbe_label ); ?></a>
<?php endif; ?>
