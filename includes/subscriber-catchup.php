<?php
/**
 * Catch-up Newsletter for New Subscribers
 *
 * The recipient list is frozen when a newsletter is published, so anyone who
 * subscribes right afterwards misses that issue. When a subscription is
 * confirmed and the latest newsletter is still recent, it is sent to that
 * person through the batch sender so delivery remains visible in Email Batches.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Meta key marking the newsletter already sent as a catch-up.
 *
 * @since 1.11.0
 */
define( 'CANWBE_CATCHUP_META', '_canwbe_catchup_newsletter_id' );

/**
 * How long after publishing a newsletter new subscribers still receive it.
 *
 * @since 1.11.0
 *
 * @return int Hours. 0 disables the feature.
 */
function canwbe_get_catchup_window_hours() {
	$hours = (int) get_option( 'canwbe_catchup_hours', 24 );

	return max( 0, min( 168, $hours ) );
}

/**
 * Get the newsletter a freshly confirmed subscriber should receive.
 *
 * @since 1.11.0
 *
 * @param int $user_id Subscriber ID.
 * @return WP_Post|null Newsletter to send, or null when there is nothing to send.
 */
function canwbe_get_catchup_newsletter( $user_id ) {
	$hours = canwbe_get_catchup_window_hours();

	if ( ! $hours ) {
		return null;
	}

	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		return null;
	}

	$latest = get_posts( array(
		'post_type'   => 'newsletter',
		'post_status' => 'publish',
		'numberposts' => 1,
		'orderby'     => 'date',
		'order'       => 'DESC',
	) );

	if ( empty( $latest ) ) {
		return null;
	}

	$post = $latest[0];

	// Compare in GMT so the site timezone never gets in the way.
	$published = get_post_time( 'U', true, $post );
	if ( ! $published || ( time() - $published ) > $hours * HOUR_IN_SECONDS ) {
		canwbe_log( 'Catch-up skipped: newsletter outside the window', array(
			'user_id' => $user_id,
			'post_id' => $post->ID,
			'hours'   => $hours,
		) );
		return null;
	}

	// The newsletter must have targeted a role this person actually has.
	$recipient_roles = get_post_meta( $post->ID, 'canwbe_recipient_roles', true );
	if ( empty( $recipient_roles ) ) {
		$recipient_roles = array( canwbe_get_default_list_role() );
	}

	if ( ! array_intersect( (array) $recipient_roles, (array) $user->roles ) ) {
		canwbe_log( 'Catch-up skipped: recipient roles do not match', array(
			'user_id'         => $user_id,
			'post_id'         => $post->ID,
			'recipient_roles' => $recipient_roles,
			'user_roles'      => $user->roles,
		) );
		return null;
	}

	// Never send the same catch-up twice.
	if ( (int) get_user_meta( $user_id, CANWBE_CATCHUP_META, true ) === (int) $post->ID ) {
		return null;
	}

	return $post;
}

/**
 * Queue the latest newsletter for a subscriber in the batch sender.
 *
 * @since 1.11.0
 *
 * @param int $user_id Subscriber ID.
 * @return bool Whether an email was queued.
 */
function canwbe_send_catchup_newsletter( $user_id ) {
	$post = canwbe_get_catchup_newsletter( $user_id );

	if ( ! $post ) {
		return false;
	}

	$user = get_user_by( 'id', $user_id );

	if ( ! class_exists( 'CANWBE_Batch_Email_Sender' ) ) {
		return false;
	}

	$batch_id = CANWBE_Batch_Email_Sender::queue_catchup_newsletter( $post, $user );

	canwbe_log( 'Catch-up newsletter queued for new subscriber', array(
		'user_id'  => $user_id,
		'email'    => $user->user_email,
		'post_id'  => $post->ID,
		'batch_id' => $batch_id,
	) );

    return ! empty( $batch_id );
}

/**
 * Send the catch-up newsletter when a subscription is confirmed.
 *
 * @since 1.11.0
 *
 * @param int  $user_id        Confirmed user ID.
 * @param bool $was_subscriber Whether the user was already on the list.
 */
function canwbe_maybe_send_catchup_on_confirm( $user_id, $was_subscriber ) {
	if ( $was_subscriber ) {
		// Already on the list: either the batch covered them or they left on purpose.
		return;
	}

	canwbe_send_catchup_newsletter( $user_id );
}
add_action( 'canwbe_subscriber_confirmed', 'canwbe_maybe_send_catchup_on_confirm', 10, 2 );
