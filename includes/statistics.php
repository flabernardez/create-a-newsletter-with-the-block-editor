<?php
/**
 * Collects optional newsletter statistics.
 *
 * @package create-a-newsletter-with-the-block-editor
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers private event metadata.
 *
 * @since 2.0.0
 */
function canwbe_stats_register() {
	foreach ( array( 'sent', 'open', 'click' ) as $event ) {
		register_post_meta(
			'newsletter',
			'_canwbe_stats_' . $event,
			array(
				'type'              => 'string',
				'single'            => false,
				'show_in_rest'      => false,
				'sanitize_callback' => 'sanitize_key',
				'auth_callback'     => 'canwbe_stats_allowed',
			)
		);
	}
}
add_action( 'init', 'canwbe_stats_register' );

/**
 * Checks access to reports.
 *
 * @since 2.0.0
 * @return bool
 */
function canwbe_stats_allowed() {
	return current_user_can( 'manage_options' );
}

/**
 * Personalizes only live mail, keeping the shared batch template intact.
 *
 * @since 2.0.0
 * @param int    $post_id Newsletter ID.
 * @param int    $user_id Recipient ID.
 * @param string $html    Outgoing HTML.
 * @return string Newsletter-specific pseudonym or an empty string.
 */
function canwbe_stats_prepare( $post_id, $user_id, &$html ) {
	static $links = array();
	if ( ! get_option( 'canwbe_stats_enabled' ) || ! $user_id || ! $post_id || 'newsletter' !== get_post_type( $post_id ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return '';
	}

	$token = hash_hmac( 'sha256', "$post_id:$user_id", wp_salt( 'auth' ) );
	$base  = add_query_arg( 'canwbe_stat', "$post_id-$token", home_url( '/' ) );
	$tags  = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'a' ) ) {
		$url = $tags->get_attribute( 'href' );
		if ( ! is_string( $url ) || ! preg_match( '#^https?://#i', $url ) || preg_match( '/canwbe_login|unsubscribe|canwbe_stat|wp-login\.php|[?&](?:token|_wpnonce)=/i', $url ) ) {
			continue;
		}
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! $url || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			continue;
		}
		$key  = hash( 'sha256', $url );
		$meta = '_canwbe_link_' . $key;
		if ( isset( $links[ $post_id ][ $key ] ) || canwbe_stats_link( $post_id, $key ) === $url || add_post_meta( $post_id, $meta, wp_slash( $url ), true ) ) {
			$links[ $post_id ][ $key ] = true;
			$tags->set_attribute( 'href', $base . '-' . $key );
		}
	}
	$html  = $tags->get_updated_html();
	$pixel = '<img src="' . esc_url( $base ) . '" width="1" height="1" alt="" />';
	$end   = strripos( $html, '</body>' );
	$html  = false === $end ? $html . $pixel : substr_replace( $html, $pixel, $end, 0 );
	return $token;
}

/**
 * Fetches one link without priming the entire recipient metadata cache.
 *
 * @since 2.0.0
 * @param int    $post_id Newsletter ID.
 * @param string $key     Link digest.
 * @return string|null
 */
function canwbe_stats_link( $post_id, $key ) {
	global $wpdb;
	return $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s LIMIT 1",
			$post_id,
			'_canwbe_link_' . $key
		)
	);
}

/**
 * Records successful mail handoffs, excluding failed attempts.
 *
 * @since 2.0.0
 * @param int    $post_id Newsletter ID.
 * @param string $token   Recipient pseudonym.
 */
function canwbe_stats_sent( $post_id, $token ) {
	add_post_meta( $post_id, '_canwbe_stats_sent', $token );
}

/**
 * Validates bearer tokens against successful sends and resolves stored links.
 *
 * @since 2.0.0
 * @param string $request Tracking path.
 * @return string|false Empty for pixels, destination for clicks, false on error.
 */
function canwbe_stats_resolve( $request ) {
	global $wpdb;
	if ( ! preg_match( '/^([1-9]\d*)-([a-f0-9]{64})(?:-([a-f0-9]{64}))?$/D', $request, $parts ) ) {
		return false;
	}
	$id    = absint( $parts[1] );
	$token = $parts[2];
	$sent  = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_id FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = '_canwbe_stats_sent' AND meta_value = %s LIMIT 1",
			$id,
			$token
		)
	);
	if ( ! $sent || 'newsletter' !== get_post_type( $id ) ) {
		return false;
	}
	$url = '';
	if ( isset( $parts[3] ) ) {
		$url = canwbe_stats_link( $id, $parts[3] );
		if ( ! $url || hash( 'sha256', $url ) !== $parts[3] || ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}
	}
	if ( get_option( 'canwbe_stats_enabled' ) && isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] ) {
		add_post_meta( $id, $url ? '_canwbe_stats_click' : '_canwbe_stats_open', $token );
	}
	return $url;
}

/**
 * Serves a transparent pixel or redirects to a previously stored destination.
 *
 * @since 2.0.0
 */
function canwbe_stats_endpoint() {
	// Public email requests use a recipient token instead of a session nonce.
	if ( ! isset( $_GET['canwbe_stat'] ) || ! is_string( $_GET['canwbe_stat'] ) ) {
		return;
	}
	$url = canwbe_stats_resolve( sanitize_text_field( wp_unslash( $_GET['canwbe_stat'] ) ) );
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( false === $url ) {
		status_header( 404 );
	} elseif ( $url ) {
		// External destinations come exclusively from the newsletter's link map.
		wp_redirect( $url, 302 );
	} else {
		header( 'Content-Type: image/gif' );
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
	}
	exit;
}
add_action( 'template_redirect', 'canwbe_stats_endpoint', 0 );

/**
 * Registers the administrator report.
 *
 * @since 2.0.0
 */
function canwbe_stats_menu() {
	$title = __( 'Statistics', 'create-a-newsletter-with-the-block-editor' );
	add_submenu_page( 'edit.php?post_type=newsletter', $title, $title, 'manage_options', 'canwbe-statistics', 'canwbe_stats_page' );
}
add_action( 'admin_menu', 'canwbe_stats_menu' );

/**
 * Saves the global tracking preference.
 *
 * @since 2.0.0
 */
function canwbe_stats_save() {
	if ( ! canwbe_stats_allowed() ) {
		wp_die( esc_html__( 'Access denied.', 'create-a-newsletter-with-the-block-editor' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'canwbe_stats_save' );
	update_option( 'canwbe_stats_enabled', isset( $_POST['enabled'] ) ? 1 : 0 );
	wp_safe_redirect( admin_url( 'edit.php?post_type=newsletter&page=canwbe-statistics&updated=1' ) );
	exit;
}
add_action( 'admin_post_canwbe_stats_save', 'canwbe_stats_save' );

/**
 * Aggregates event counts without loading individual recipients into the report.
 *
 * @since 2.0.0
 * @param int $id Newsletter ID.
 * @return array
 */
function canwbe_stats_counts( $id ) {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT meta_key, COUNT(*) AS hits, COUNT(DISTINCT meta_value) AS recipients
			FROM $wpdb->postmeta WHERE post_id = %d AND meta_key IN
			('_canwbe_stats_sent','_canwbe_stats_open','_canwbe_stats_click') GROUP BY meta_key",
			$id
		),
		OBJECT_K
	);
}

/**
 * Displays tracking preferences and paginated newsletter reports.
 *
 * @since 2.0.0
 */
function canwbe_stats_page() {
	if ( ! canwbe_stats_allowed() ) {
		return;
	}
	$page  = max( 1, absint( $_GET['paged'] ?? 1 ) );
	$query = new WP_Query(
		array(
			'post_type'              => 'newsletter',
			'post_status'            => array( 'publish', 'private' ),
			'posts_per_page'         => 20,
			'paged'                  => $page,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Newsletter statistics', 'create-a-newsletter-with-the-block-editor' ); ?></h1>
		<?php if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'Tracking requires WordPress 6.2 or newer.', 'create-a-newsletter-with-the-block-editor' ); ?></p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'create-a-newsletter-with-the-block-editor' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="canwbe_stats_save">
			<?php wp_nonce_field( 'canwbe_stats_save' ); ?>
			<label><input type="checkbox" name="enabled" value="1" <?php checked( get_option( 'canwbe_stats_enabled' ), 1 ); ?>>
			<?php esc_html_e( 'Track newsletter opens and clicks', 'create-a-newsletter-with-the-block-editor' ); ?></label>
			<p class="description"><?php esc_html_e( 'Uses a remote image and personalized links. Turning tracking off stops collection and keeps previous reports and links working. Test emails are excluded.', 'create-a-newsletter-with-the-block-editor' ); ?></p>
			<?php submit_button(); ?>
		</form>
		<p><?php esc_html_e( 'Rates use unique recipients accepted by the mailer, not confirmed deliveries. Image blocking, preloading and automated link checks can affect these estimates. A dash means no tracked sends.', 'create-a-newsletter-with-the-block-editor' ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Newsletter', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Sent', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Recipients', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Opens', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unique opens (%)', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Clicks', 'create-a-newsletter-with-the-block-editor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unique clickers (CTR)', 'create-a-newsletter-with-the-block-editor' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $query->posts as $newsletter ) : ?>
				<?php
				$counts = canwbe_stats_counts( $newsletter->ID );
				$sent   = $counts['_canwbe_stats_sent'] ?? null;
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $newsletter->post_title ); ?><br><?php echo esc_html( get_the_date( '', $newsletter ) ); ?></th>
					<?php if ( ! $sent ) : ?>
						<td colspan="6">—</td>
					<?php else : ?>
						<td><?php echo esc_html( number_format_i18n( $sent->hits ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $sent->recipients ) ); ?></td>
						<?php foreach ( array( '_canwbe_stats_open', '_canwbe_stats_click' ) as $key ) : ?>
							<?php $unique = (int) ( $counts[ $key ]->recipients ?? 0 ); ?>
							<td><?php echo esc_html( number_format_i18n( $counts[ $key ]->hits ?? 0 ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $unique ) . ' (' . number_format_i18n( 100 * $unique / $sent->recipients, 1 ) . '%)' ); ?></td>
						<?php endforeach; ?>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php echo wp_kses_post( paginate_links( array( 'total' => $query->max_num_pages, 'current' => $page, 'base' => add_query_arg( 'paged', '%#%' ) ) ) ); ?>
	</div>
	<?php
}
