<?php
/**
 * Email Media
 *
 * Swaps blocks that cannot play inside an email (videos, Instagram embeds or
 * any block with an "Email image") for a linked picture.
 *
 * The swap happens in render_block while the email is being rendered, because
 * the block attributes are gone once the content has been turned into HTML.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.21.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Gets or sets whether content is being rendered for an email.
 *
 * @since 1.21.0
 *
 * @param bool|null $set Optional. New state. Default null, read only.
 * @return bool Whether the email render mode is on.
 */
function canwbe_email_render_mode( $set = null ) {
	static $active = false;

	if ( null !== $set ) {
		$active = (bool) $set;
	}

	return $active;
}

/**
 * Builds the anchor id a video gets on the web, so the email can link to it.
 *
 * Based on the attachment, not on the position, so the web and the email agree
 * no matter how many times the content is rendered.
 *
 * @since 1.21.0
 *
 * @param array $block Parsed block.
 * @return string Element id.
 */
function canwbe_get_video_anchor( $block ) {
	if ( ! empty( $block['attrs']['anchor'] ) ) {
		return sanitize_html_class( $block['attrs']['anchor'] );
	}

	if ( ! empty( $block['attrs']['id'] ) ) {
		return 'canwbe-video-' . (int) $block['attrs']['id'];
	}

	$src = '';
	if ( preg_match( '/<video[^>]+src="([^"]+)"/i', $block['innerHTML'], $matches ) ) {
		$src = $matches[1];
	}

	return 'canwbe-video-' . substr( md5( $src ), 0, 8 );
}

/**
 * Extracts the post URL from an Instagram embed.
 *
 * @since 1.21.0
 *
 * @param string $html Block HTML.
 * @return string Clean post URL, or empty string.
 */
function canwbe_get_instagram_permalink( $html ) {
	if ( false === strpos( $html, 'instagram-media' ) ) {
		return '';
	}

	if ( ! preg_match( '/data-instgrm-permalink="([^"]+)"/i', $html, $matches ) ) {
		return '';
	}

	// Drop the tracking parameters Instagram adds to the embed code.
	$url = strtok( html_entity_decode( $matches[1] ), '?' );

	return esc_url_raw( $url );
}

/**
 * Builds a linked image for the email.
 *
 * @since 1.21.0
 *
 * @param string $image Image URL.
 * @param string $link  Destination URL.
 * @param string $alt   Alternative text.
 * @param string $label Optional. Text link shown under the image. Default ''.
 * @return string HTML.
 */
function canwbe_get_email_media_html( $image, $link, $alt, $label = '' ) {
	$html = sprintf(
		'<figure class="wp-block-image canwbe-email-media"><a href="%s"><img src="%s" alt="%s" style="display:block;width:100%%;height:auto;" /></a></figure>',
		esc_url( $link ),
		esc_url( $image ),
		esc_attr( $alt )
	);

	if ( $label ) {
		$html .= sprintf( '<p><a href="%s">%s</a></p>', esc_url( $link ), esc_html( $label ) );
	}

	return $html;
}

/**
 * Loads an image from a URL, reading it from disk when it is a local upload.
 *
 * @since 1.22.0
 *
 * @param string $url Image URL.
 * @return GdImage|resource|false GD image, or false on failure.
 */
function canwbe_load_gd_image( $url ) {
	$uploads = wp_get_upload_dir();
	$data    = false;

	if ( 0 === strpos( $url, $uploads['baseurl'] ) ) {
		$path = $uploads['basedir'] . substr( $url, strlen( $uploads['baseurl'] ) );
		if ( is_readable( $path ) ) {
			$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
	}

	if ( false === $data ) {
		$response = wp_safe_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}
		$data = wp_remote_retrieve_body( $response );
	}

	return $data ? imagecreatefromstring( $data ) : false;
}

/**
 * Builds the picture an email shows in place of a video or an Instagram post.
 *
 * Email clients do not render SVG and Outlook ignores background images, so the
 * play icon is painted onto the picture itself. Results are cached in uploads.
 *
 * @since 1.22.0
 *
 * @param string $source Source image URL, may be empty.
 * @param string $mode   'video' (the poster's own proportion, 16:9 on black
 *                       when there is none), 'reel' (4:5 crop) or 'post' (as
 *                       is, limited width).
 * @param bool   $play   Whether to paint the play icon.
 * @return string Image URL, or the source when GD is not available.
 */
function canwbe_get_email_thumbnail( $source, $mode, $play ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return $source;
	}

	$uploads = wp_get_upload_dir();
	$dir     = trailingslashit( $uploads['basedir'] ) . 'canwbe-email';
	$file    = md5( $source . '|' . $mode . '|' . (int) $play . '|' . CANWBE_VERSION ) . '.jpg';
	$url     = trailingslashit( $uploads['baseurl'] ) . 'canwbe-email/' . $file;

	if ( file_exists( $dir . '/' . $file ) ) {
		return $url;
	}

	$image = $source ? canwbe_load_gd_image( $source ) : false;

	if ( ! $image && 'video' !== $mode ) {
		return $source;
	}

	$src_w = $image ? imagesx( $image ) : 0;
	$src_h = $image ? imagesy( $image ) : 0;

	if ( 'video' === $mode && ! $image ) {
		$width  = 1280;
		$height = 720;
	} elseif ( 'reel' === $mode ) {
		$width  = 1080;
		$height = 1350;
	} else {
		$width  = min( 1080, $src_w );
		$height = (int) round( $src_h * $width / $src_w );
	}

	$canvas = imagecreatetruecolor( $width, $height );
	imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 17, 17, 17 ) );

	if ( $image ) {
		// Cover: fill the frame and crop any overflow from the centre. Only the
		// reel has a fixed frame; the others keep the image's own proportion.
		$scale = max( $width / $src_w, $height / $src_h );

		$dst_w = (int) round( $src_w * $scale );
		$dst_h = (int) round( $src_h * $scale );

		imagecopyresampled( $canvas, $image, (int) ( ( $width - $dst_w ) / 2 ), (int) ( ( $height - $dst_h ) / 2 ), 0, 0, $dst_w, $dst_h, $src_w, $src_h );
		imagedestroy( $image );
	}

	if ( $play ) {
		$icon = imagecreatefrompng( CANWBE_PLUGIN_PATH . 'assets/email/play.png' );
		$size = (int) round( min( $width, $height ) * 0.22 );

		imagealphablending( $canvas, true );
		imagecopyresampled( $canvas, $icon, (int) ( ( $width - $size ) / 2 ), (int) ( ( $height - $size ) / 2 ), 0, 0, $size, $size, imagesx( $icon ), imagesy( $icon ) );
		imagedestroy( $icon );
	}

	wp_mkdir_p( $dir );
	imagejpeg( $canvas, $dir . '/' . $file, 85 );
	imagedestroy( $canvas );

	return $url;
}

/**
 * Builds the email version of a video: its first frame with a play icon.
 *
 * @since 1.22.0
 *
 * @param string $image Poster URL, may be empty.
 * @param string $link  Destination URL.
 * @return string HTML.
 */
function canwbe_get_video_email_html( $image, $link ) {
	$thumbnail = canwbe_get_email_thumbnail( $image, 'video', true );

	// Never full width: at most 420px wide and about 480px tall, so a vertical
	// video does not take over the whole screen.
	$width   = 420;
	$uploads = wp_get_upload_dir();
	if ( 0 === strpos( $thumbnail, $uploads['baseurl'] ) ) {
		$size = @getimagesize( $uploads['basedir'] . substr( $thumbnail, strlen( $uploads['baseurl'] ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $size && $size[1] > 0 ) {
			$width = (int) min( 420, round( 480 * $size[0] / $size[1] ) );
		}
	}

	return sprintf(
		'<table class="canwbe-embed-card" width="100%%" cellspacing="0" cellpadding="0" border="0" style="width:100%%;border-collapse:collapse;margin:0 0 20px;"><tr><td align="center" style="padding:0;text-align:center;"><a href="%1$s" style="display:inline-block;border:0;"><img src="%2$s" alt="%3$s" width="%4$d" style="display:block;width:%4$dpx;max-width:100%%;height:auto;border:0;border-radius:8px;margin:0 auto;" /></a></td></tr></table>',
		esc_url( $link ),
		esc_url( $thumbnail ),
		esc_attr__( 'Play the video', 'create-a-newsletter-with-the-block-editor' ),
		$width
	);
}

/**
 * Reads the account name and handle from an Instagram embed code.
 *
 * The embed ends with "A post shared by Name (@handle)", in the language the
 * code was copied in.
 *
 * @since 1.22.0
 *
 * @param string $html Embed HTML.
 * @return array { @type string $name, @type string $handle }
 */
function canwbe_get_instagram_account( $html ) {
	$account = array( 'name' => '', 'handle' => '' );

	if ( preg_match( '/<p[^>]*>\s*<a[^>]*>([^<]*)\(@([A-Za-z0-9._]+)\)\s*<\/a>/u', $html, $matches ) ) {
		$account['handle'] = $matches[2];
		// Keep only what follows the last "by"/"de"/"par"... words: the name is the
		// text right before the parenthesis, after the shared-by phrase.
		$text = trim( html_entity_decode( $matches[1] ) );
		if ( preg_match( '/(?:\bde|\bby|\bpar|\bvon|\bdi)\s+(.+)$/iu', $text, $name ) ) {
			$account['name'] = trim( $name[1] );
		}
	}

	return $account;
}

/**
 * Builds an email card that looks like the Instagram embed, without the caption.
 *
 * @since 1.22.0
 *
 * @param string $permalink Post URL.
 * @param string $html      Embed HTML.
 * @param string $image     Picture chosen in the editor, may be empty.
 * @return string HTML.
 */
function canwbe_get_instagram_email_html( $permalink, $html, $image ) {
	$account  = canwbe_get_instagram_account( $html );
	$is_reel  = (bool) preg_match( '#instagram\.com/(?:reel|tv)/#', $permalink );
	$profile  = $account['handle'] ? 'https://www.instagram.com/' . rawurlencode( $account['handle'] ) . '/' : $permalink;
	$icons    = CANWBE_PLUGIN_URL . 'assets/email/';
	$font     = '-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif';
	$blue     = '#0095f6';
	$link_css = 'text-decoration:none;border:0;background:none;';

	$media = '';
	if ( $image ) {
		$media = sprintf(
			'<tr><td colspan="2" style="padding:0;"><a href="%s" style="display:block;%s"><img src="%s" alt="%s" width="540" style="display:block;width:100%%;max-width:100%%;height:auto;border:0;" /></a></td></tr>',
			esc_url( $permalink ),
			$link_css,
			esc_url( canwbe_get_email_thumbnail( $image, $is_reel ? 'reel' : 'post', $is_reel ) ),
			esc_attr( $account['name'] ? $account['name'] : 'Instagram' )
		);
	}

	$icon = function ( $name, $alt ) use ( $icons ) {
		return sprintf( '<img src="%s" alt="%s" width="24" height="24" style="display:inline-block;width:24px;height:24px;border:0;vertical-align:middle;" />', esc_url( $icons . $name . '.png' ), esc_attr( $alt ) );
	};

	return sprintf(
		'<table class="canwbe-embed-card" width="100%%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%%;max-width:540px;border-collapse:separate;background-color:#ffffff;border:1px solid #dbdbdb;border-radius:8px;margin:0 0 20px;font-family:%1$s;">'
		// Header: logo, account and the profile button.
		. '<tr><td style="padding:12px;"><table cellspacing="0" cellpadding="0" border="0"><tr>'
		. '<td width="40" style="width:40px;padding:0 10px 0 0;"><a href="%2$s" style="%3$s"><img src="%4$s" alt="Instagram" width="32" height="32" style="display:block;width:32px;height:32px;border:0;" /></a></td>'
		. '<td style="padding:0;"><a href="%2$s" style="%3$s"><span style="display:block;font-size:14px;font-weight:600;line-height:1.3;color:#262626;">%5$s</span><span style="display:block;font-size:12px;line-height:1.3;color:#737373;">%6$s</span></a></td>'
		. '</tr></table></td>'
		. '<td align="right" style="padding:12px;"><a href="%2$s" style="%3$sdisplay:inline-block;padding:6px 12px;border-radius:6px;background-color:%7$s;color:#ffffff;font-size:13px;font-weight:600;white-space:nowrap;">%8$s</a></td></tr>'
		. '%9$s'
		// "View more" and the action icons.
		. '<tr><td colspan="2" style="padding:12px 12px 0;"><a href="%10$s" style="%3$sfont-size:14px;font-weight:600;color:%7$s;">%11$s</a></td></tr>'
		. '<tr><td colspan="2" style="padding:12px;"><table width="100%%" cellspacing="0" cellpadding="0" border="0" style="border-top:1px solid #efefef;"><tr>'
		. '<td style="padding:12px 0 0;"><a href="%10$s" style="%3$s">%12$s&nbsp;&nbsp;&nbsp;%13$s&nbsp;&nbsp;&nbsp;%14$s</a></td>'
		. '<td align="right" style="padding:12px 0 0;"><a href="%10$s" style="%3$s">%15$s</a></td>'
		. '</tr></table></td></tr>'
		. '</table>',
		$font,
		esc_url( $profile ),
		$link_css,
		esc_url( $icons . 'instagram.png' ),
		esc_html( $account['handle'] ? $account['handle'] : 'Instagram' ),
		esc_html( $account['name'] ),
		$blue,
		esc_html__( 'View profile', 'create-a-newsletter-with-the-block-editor' ),
		$media,
		esc_url( $permalink ),
		esc_html__( 'View more on Instagram', 'create-a-newsletter-with-the-block-editor' ),
		$icon( 'heart', __( 'Like', 'create-a-newsletter-with-the-block-editor' ) ),
		$icon( 'comment', __( 'Comment', 'create-a-newsletter-with-the-block-editor' ) ),
		$icon( 'share', __( 'Share', 'create-a-newsletter-with-the-block-editor' ) ),
		$icon( 'bookmark', __( 'Save', 'create-a-newsletter-with-the-block-editor' ) )
	);
}

/**
 * Replaces media blocks while rendering an email, and anchors videos on the web.
 *
 * @since 1.21.0
 * @since 1.22.0 Videos and Instagram posts become cards instead of plain links.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Block HTML.
 */
function canwbe_render_email_media( $content, $block ) {
	$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

	if ( ! canwbe_email_render_mode() ) {
		// Give videos on newsletters a stable target for the email link.
		if ( 'core/video' === $name && 'newsletter' === get_post_type() && false === strpos( $content, ' id="' ) ) {
			$content = preg_replace( '/<figure\b/', '<figure id="' . esc_attr( canwbe_get_video_anchor( $block ) ) . '"', $content, 1 );
		}

		return $content;
	}

	$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();
	$image = ! empty( $attrs['canwbeEmailImage']['url'] ) ? $attrs['canwbeEmailImage']['url'] : '';
	$link  = ! empty( $attrs['canwbeEmailLink'] ) ? $attrs['canwbeEmailLink'] : '';
	// Containers receive their children already rendered; only a leaf block is
	// the embed itself.
	$instagram = empty( $block['innerBlocks'] ) ? canwbe_get_instagram_permalink( $content ) : '';

	if ( 'core/video' === $name ) {
		if ( ! $image && ! empty( $attrs['poster'] ) ) {
			$image = $attrs['poster'];
		}

		return canwbe_get_video_email_html( $image, $link ? $link : get_permalink() . '#' . canwbe_get_video_anchor( $block ) );
	}

	if ( $instagram ) {
		return canwbe_get_instagram_email_html( $link ? $link : $instagram, $content, $image );
	}

	// Any other block with an email image chosen in the editor.
	if ( $image ) {
		return canwbe_get_email_media_html( $image, $link ? $link : get_permalink(), '' );
	}

	// A heavy GIF never loads in the inbox: Gmail's image proxy gives up on it
	// and leaves an empty box. Show its first frame instead, linked to the web.
	if ( 'core/image' === $name ) {
		$gif = canwbe_get_heavy_gif( $content );

		if ( $gif ) {
			return sprintf(
				'<figure class="wp-block-image canwbe-email-media"><a href="%s"><img src="%s" alt="%s" style="display:block;width:100%%;height:auto;" /></a></figure>',
				esc_url( $link ? $link : get_permalink() ),
				esc_url( canwbe_get_email_thumbnail( $gif, 'post', true ) ),
				esc_attr__( 'Animation, view it on the web', 'create-a-newsletter-with-the-block-editor' )
			);
		}
	}

	return $content;
}

/**
 * Finds a GIF in an image block that is too heavy for email clients.
 *
 * @since 1.23.1
 *
 * @param string $html Rendered image block.
 * @return string GIF URL, or empty string when there is none or it is light.
 */
function canwbe_get_heavy_gif( $html ) {
	if ( ! preg_match( '/<img[^>]+src="([^"]+\.gif)"/i', $html, $matches ) ) {
		return '';
	}

	$url     = $matches[1];
	$uploads = wp_get_upload_dir();

	if ( 0 !== strpos( $url, $uploads['baseurl'] ) ) {
		return '';
	}

	$path = $uploads['basedir'] . substr( $url, strlen( $uploads['baseurl'] ) );

	/**
	 * Filters the size above which a GIF is replaced by its first frame.
	 *
	 * @since 1.23.1
	 *
	 * @param int $limit Size in bytes. Default 5 MB.
	 */
	$limit = (int) apply_filters( 'canwbe_email_gif_size_limit', 5 * MB_IN_BYTES );

	return ( is_readable( $path ) && filesize( $path ) > $limit ) ? $url : '';
}
add_filter( 'render_block', 'canwbe_render_email_media', 10, 2 );
