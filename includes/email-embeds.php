<?php
/**
 * Email Embeds
 *
 * Email clients strip iframes, so every embed is replaced with a card made of a
 * preview image, a title and a link. This must run before the content is passed
 * through wp_kses_post(), which removes iframes outright.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * How long a resolved embed preview stays cached.
 */
define( 'CANWBE_EMBED_CACHE_TTL', 30 * DAY_IN_SECONDS );

/**
 * Shape of the cached preview data.
 *
 * Bump this whenever the preview array changes, so stale entries are ignored
 * instead of hiding the new rendering for up to a month. It is deliberately not
 * CANWBE_VERSION: a release that does not touch embeds should keep its cache.
 */
define( 'CANWBE_EMBED_SCHEMA', 2 );

/**
 * Replace every embed in a block of HTML with an email-safe card.
 *
 * @since 1.12.0
 *
 * @param string $html Rendered post content.
 * @return string Content with embeds replaced.
 */
function canwbe_convert_embeds_for_email( $html ) {
	if ( ! class_exists( 'DOMDocument' ) || false === strpos( $html, '<iframe' ) && false === strpos( $html, 'wp-block-embed' ) ) {
		return $html;
	}

	$document = new DOMDocument( '1.0', 'UTF-8' );
	libxml_use_internal_errors( true );
	$document->loadHTML(
		'<?xml encoding="UTF-8"><div id="canwbe-embed-root">' . $html . '</div>',
		LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
	);
	libxml_clear_errors();

	$xpath = new DOMXPath( $document );

	foreach ( iterator_to_array( $xpath->query( '//iframe' ) ) as $iframe ) {
		$url = $iframe->getAttribute( 'src' );

		if ( ! $url ) {
			continue;
		}

		$card = canwbe_build_embed_card( $document, $url, $iframe->getAttribute( 'title' ) );

		if ( $card ) {
			// Replace the whole figure when there is one, so its empty wrapper goes too.
			$target = canwbe_get_embed_figure( $iframe );
			$target->parentNode->replaceChild( $card, $target );
		}
	}

	$root = $document->getElementById( 'canwbe-embed-root' );

	return $root ? canwbe_dom_inner_html( $root ) : $html;
}

/**
 * Walk up from an iframe to its wrapping embed figure, if any.
 *
 * @since 1.12.0
 *
 * @param DOMElement $iframe Iframe element.
 * @return DOMElement Element that should be replaced.
 */
function canwbe_get_embed_figure( $iframe ) {
	$node = $iframe;

	while ( $node->parentNode instanceof DOMElement ) {
		$parent = $node->parentNode;
		$class  = ' ' . $parent->getAttribute( 'class' ) . ' ';

		if ( false !== strpos( $class, ' wp-block-embed ' ) ) {
			return $parent;
		}

		if ( false === strpos( $class, ' wp-block-embed__wrapper ' ) ) {
			break;
		}

		$node = $parent;
	}

	return $iframe;
}

/**
 * Build the replacement card for an embed URL.
 *
 * @since 1.12.0
 *
 * @param DOMDocument $document      DOM document.
 * @param string      $url           Embed URL.
 * @param string      $fallback_title Title taken from the iframe, used when the
 *                                    provider does not give one.
 * @return DOMElement|null Card element, or null when the URL is unusable.
 */
function canwbe_build_embed_card( $document, $url, $fallback_title = '' ) {
	$preview = canwbe_get_embed_preview( $url );

	if ( empty( $preview['link'] ) ) {
		return null;
	}

	$title = ! empty( $preview['title'] ) ? $preview['title'] : $fallback_title;

	// Providers with their own layout build the whole card themselves.
	if ( ! empty( $preview['card'] ) ) {
		return canwbe_build_player_card( $document, $preview );
	}

	$figure = $document->createElement( 'figure' );
	$figure->setAttribute( 'class', 'canwbe-embed-card' );
	$figure->setAttribute( 'style', 'margin:0 0 20px;text-align:center;' );

	if ( ! empty( $preview['image'] ) ) {
		// With an image the link lives on the image itself: no caption underneath.
		$link = $document->createElement( 'a' );
		$link->setAttribute( 'href', $preview['link'] );

		$image = $document->createElement( 'img' );
		$image->setAttribute( 'src', $preview['image'] );
		$image->setAttribute( 'alt', $title );
		$image->setAttribute( 'style', 'max-width:100%;height:auto;border:0;display:inline-block;' );

		$link->appendChild( $image );
		$figure->appendChild( $link );

		return $figure;
	}

	// No image: keep a title and a text link so the content is never lost.
	$caption = $document->createElement( 'p' );
	$caption->setAttribute( 'style', 'margin:0 0 20px;' );

	if ( $title ) {
		$caption->appendChild( $document->createTextNode( $title . ' — ' ) );
	}

	$caption_link = $document->createElement( 'a' );
	$caption_link->setAttribute( 'href', $preview['link'] );
	$caption_link->appendChild( $document->createTextNode( canwbe_get_embed_link_label( $preview['link'] ) ) );
	$caption->appendChild( $caption_link );

	$figure->appendChild( $caption );

	return $figure;
}

/**
 * Build a card that mimics an audio player.
 *
 * Email clients drop the real widget, so its look is rebuilt with a table and
 * inline styles. The whole card sits inside a single link.
 *
 * @since 1.13.0
 *
 * @param DOMDocument $document DOM document.
 * @param array       $preview  Preview data, including the `card` details.
 * @return DOMElement Card element.
 */
function canwbe_build_player_card( $document, $preview ) {
	$card = $preview['card'];

	// The link goes inside each cell, never around the table: an <a> wrapping a
	// <table> is invalid, and the HTML parser hoists the table out of the anchor,
	// leaving the card unlinked. A block-level anchor per cell covers the same area.
	$anchor = function () use ( $document, $preview ) {
		$link = $document->createElement( 'a' );
		$link->setAttribute( 'href', $preview['link'] );
		$link->setAttribute( 'style', 'text-decoration:none;color:inherit;display:block;' );

		return $link;
	};

	$table = $document->createElement( 'table' );
	$table->setAttribute( 'class', 'canwbe-embed-card' );
	$table->setAttribute( 'width', '100%' );
	$table->setAttribute( 'cellspacing', '0' );
	$table->setAttribute( 'cellpadding', '0' );
	$table->setAttribute( 'border', '0' );
	$table->setAttribute( 'bgcolor', $card['background'] );
	$table->setAttribute(
		'style',
		sprintf(
			'width:100%%;border-collapse:separate;background-color:%s;border-radius:8px;margin:0 0 20px;',
			$card['background']
		)
	);

	$row = $document->createElement( 'tr' );

	if ( ! empty( $preview['image'] ) ) {
		$artwork_cell = $document->createElement( 'td' );
		$artwork_cell->setAttribute( 'width', '112' );
		$artwork_cell->setAttribute( 'valign', 'top' );
		$artwork_cell->setAttribute( 'style', 'width:112px;padding:12px;' );

		$image = $document->createElement( 'img' );
		$image->setAttribute( 'src', $preview['image'] );
		$image->setAttribute( 'alt', $preview['title'] );
		$image->setAttribute( 'width', '96' );
		$image->setAttribute( 'style', 'width:96px;height:auto;border:0;border-radius:4px;display:block;' );

		$artwork_link = $anchor();
		$artwork_link->appendChild( $image );
		$artwork_cell->appendChild( $artwork_link );
		$row->appendChild( $artwork_cell );
	}

	$text_cell = $document->createElement( 'td' );
	$text_cell->setAttribute( 'valign', 'top' );
	$text_cell->setAttribute( 'style', 'padding:12px 12px 12px 0;' );

	$lines = array(
		array( $card['meta'], sprintf( 'margin:0 0 4px;font-size:12px;color:%s;', $card['muted'] ) ),
		array( $preview['title'], sprintf( 'margin:0 0 4px;font-size:16px;font-weight:bold;color:%s;', $card['foreground'] ) ),
		array( $card['subtitle'], sprintf( 'margin:0 0 8px;font-size:13px;color:%s;', $card['muted'] ) ),
		array( '▶ ' . canwbe_get_embed_link_label( $preview['link'] ), sprintf( 'margin:0;font-size:13px;color:%s;', $card['accent'] ) ),
	);

	$text_link = $anchor();

	foreach ( $lines as $line ) {
		if ( '' === trim( (string) $line[0] ) ) {
			continue;
		}

		$paragraph = $document->createElement( 'p' );
		$paragraph->setAttribute( 'style', $line[1] );
		$paragraph->appendChild( $document->createTextNode( $line[0] ) );
		$text_link->appendChild( $paragraph );
	}

	$text_cell->appendChild( $text_link );
	$row->appendChild( $text_cell );
	$table->appendChild( $row );

	return $table;
}

/**
 * Wording for the link under an embed card.
 *
 * @since 1.12.0
 *
 * @param string $url Destination URL.
 * @return string Link text.
 */
function canwbe_get_embed_link_label( $url ) {
	if ( false !== stripos( $url, 'youtube.com' ) || false !== stripos( $url, 'youtu.be' ) ) {
		return __( 'Ver el vídeo en YouTube', 'create-a-newsletter-with-the-block-editor' );
	}

	if ( false !== stripos( $url, 'pca.st' ) || false !== stripos( $url, 'pocketcasts.com' ) ) {
		return __( 'Escuchar el episodio', 'create-a-newsletter-with-the-block-editor' );
	}

	return __( 'Verlo en su web', 'create-a-newsletter-with-the-block-editor' );
}

/**
 * Resolve the preview image, title and destination for an embed URL.
 *
 * Cached because sending happens in batches: without this the lookups and image
 * downloads would repeat for every single subscriber.
 *
 * @since 1.12.0
 *
 * @param string $url Embed URL.
 * @return array {
 *     @type string $link  Destination URL.
 *     @type string $image Preview image URL, may be empty.
 *     @type string $title Title, may be empty.
 * }
 */
function canwbe_get_embed_preview( $url ) {
	$key    = 'canwbe_embed_' . CANWBE_EMBED_SCHEMA . '_' . md5( $url );
	$cached = get_transient( $key );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$youtube_id = canwbe_get_youtube_id( $url );

	if ( $youtube_id ) {
		$preview = canwbe_get_youtube_preview( $youtube_id );
	} elseif ( preg_match( '#pca\.st/#i', $url ) ) {
		$preview = canwbe_get_pocketcasts_preview( $url );
	} else {
		$preview = canwbe_get_opengraph_preview( $url );
	}

	set_transient( $key, $preview, CANWBE_EMBED_CACHE_TTL );

	return $preview;
}

/**
 * Delete every cached embed preview.
 *
 * Useful when an episode or video changes its artwork or title and the stored
 * copy should be read again before the cache expires on its own.
 *
 * @since 1.15.0
 *
 * @return int Number of cached previews removed.
 */
function canwbe_clear_embed_cache() {
	global $wpdb;

	$rows = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '_transient_canwbe_embed_%'"
	);

	$removed = 0;

	foreach ( $rows as $option_name ) {
		$transient = substr( $option_name, strlen( '_transient_' ) );

		if ( delete_transient( $transient ) ) {
			$removed++;
		}
	}

	return $removed;
}

/**
 * Extract a YouTube video ID from any of its URL shapes.
 *
 * @since 1.12.0
 *
 * @param string $url Candidate URL.
 * @return string Video ID, or empty string.
 */
function canwbe_get_youtube_id( $url ) {
	$patterns = array(
		'#youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,})#i',
		'#youtube\.com/shorts/([A-Za-z0-9_-]{6,})#i',
		'#youtube\.com/watch\?(?:.*&)?v=([A-Za-z0-9_-]{6,})#i',
		'#youtu\.be/([A-Za-z0-9_-]{6,})#i',
	);

	foreach ( $patterns as $pattern ) {
		if ( preg_match( $pattern, $url, $matches ) ) {
			return $matches[1];
		}
	}

	return '';
}

/**
 * Build the preview for a YouTube video.
 *
 * Its thumbnails are JPEG and predictable, so no image has to be downloaded.
 *
 * @since 1.12.0
 *
 * @param string $video_id YouTube video ID.
 * @return array Preview data.
 */
function canwbe_get_youtube_preview( $video_id ) {
	$watch_url = 'https://www.youtube.com/watch?v=' . $video_id;

	// maxresdefault gives a much better image but is missing on some videos.
	$maxres   = sprintf( 'https://img.youtube.com/vi/%s/maxresdefault.jpg', $video_id );
	$response = wp_remote_head( $maxres, array( 'timeout' => 10 ) );
	$image    = ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) )
		? $maxres
		: sprintf( 'https://img.youtube.com/vi/%s/hqdefault.jpg', $video_id );

	$title    = '';
	$oembed   = wp_remote_get(
		'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $watch_url ),
		array( 'timeout' => 10 )
	);

	if ( ! is_wp_error( $oembed ) && 200 === (int) wp_remote_retrieve_response_code( $oembed ) ) {
		$data = json_decode( wp_remote_retrieve_body( $oembed ), true );

		if ( ! empty( $data['title'] ) ) {
			$title = $data['title'];
		}
	}

	return array(
		'link'  => $watch_url,
		'image' => $image,
		'title' => $title,
	);
}

/**
 * Build the preview for a Pocket Casts episode.
 *
 * Everything needed sits in the embed page itself, including a JPEG artwork, so
 * nothing has to be downloaded or converted.
 *
 * @since 1.13.0
 *
 * @param string $url Embed URL.
 * @return array Preview data with the details for a player card.
 */
function canwbe_get_pocketcasts_preview( $url ) {
	$preview = array(
		'link'  => preg_replace( '#/embed/#i', '/', $url, 1 ),
		'image' => '',
		'title' => '',
	);

	$response = wp_remote_get( $url, array(
		'timeout'     => 15,
		'redirection' => 5,
		'user-agent'  => 'CANWBE/' . CANWBE_VERSION . ' (+' . home_url() . ')',
	) );

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return $preview;
	}

	$body = wp_remote_retrieve_body( $response );

	if ( preg_match( '#class="artwork".*?<img[^>]*src="([^"]+)"#is', $body, $matches ) ) {
		$preview['image'] = $matches[1];
	}

	// The page title carries "episode - podcast".
	$episode = '';
	$podcast = '';

	if ( preg_match( '#<title>(.*?)</title>#is', $body, $matches ) ) {
		$full     = html_entity_decode( trim( wp_strip_all_tags( $matches[1] ) ), ENT_QUOTES, 'UTF-8' );
		$position = strrpos( $full, ' - ' );

		if ( false !== $position ) {
			$episode = substr( $full, 0, $position );
			$podcast = substr( $full, $position + 3 );
		} else {
			$episode = $full;
		}
	}

	$meta = array();

	if ( preg_match( "#class='episode-type'>([^<]+)#i", $body, $matches ) ) {
		$meta[] = trim( $matches[1] );
	}

	if ( preg_match( '#data-duration="(\d+)#i', $body, $matches ) ) {
		$meta[] = canwbe_format_duration( (int) $matches[1] );
	}

	$preview['title'] = $episode;
	$preview['card']  = array(
		'meta'       => implode( ' · ', $meta ),
		'subtitle'   => $podcast,
		'background' => '#1e1e1e',
		'foreground' => '#ffffff',
		'muted'      => '#b0b0b0',
		'accent'     => '#f43e37',
	);

	return $preview;
}

/**
 * Format a duration in seconds as a short, readable string.
 *
 * @since 1.13.0
 *
 * @param int $seconds Duration in seconds.
 * @return string Formatted duration, e.g. "1 h 34 min".
 */
function canwbe_format_duration( $seconds ) {
	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = (int) floor( $seconds / 3600 );
	$minutes = (int) round( ( $seconds % 3600 ) / 60 );

	if ( 60 === $minutes ) {
		$hours++;
		$minutes = 0;
	}

	if ( $hours > 0 ) {
		return $minutes > 0
			? sprintf( '%d h %d min', $hours, $minutes )
			: sprintf( '%d h', $hours );
	}

	return sprintf( '%d min', $minutes );
}

/**
 * Build the preview for any other provider from its Open Graph tags.
 *
 * @since 1.12.0
 *
 * @param string $url Embed URL.
 * @return array Preview data.
 */
function canwbe_get_opengraph_preview( $url ) {
	$preview = array(
		'link'  => $url,
		'image' => '',
		'title' => '',
	);

	$response = wp_remote_get( canwbe_get_embed_page_url( $url ), array(
		'timeout'     => 15,
		'redirection' => 5,
		'user-agent'  => 'CANWBE/' . CANWBE_VERSION . ' (+' . home_url() . ')',
	) );

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return $preview;
	}

	$body = wp_remote_retrieve_body( $response );

	// Follow the canonical URL when the short link redirects to a nicer page.
	$final = canwbe_get_meta_content( $body, 'og:url' );
	if ( $final ) {
		$preview['link'] = $final;
	}

	$preview['title'] = canwbe_get_meta_content( $body, 'og:title' );
	$image            = canwbe_get_meta_content( $body, 'og:image' );

	if ( $image ) {
		$preview['image'] = canwbe_get_email_safe_image( $image );
	}

	return $preview;
}

/**
 * Turn a player URL into the public page that carries the Open Graph tags.
 *
 * Embed URLs are bare players: pca.st/embed/ID serves no meta tags at all,
 * while pca.st/ID does. Providers follow the same `/embed/` convention.
 *
 * @since 1.12.0
 *
 * @param string $url Embed URL.
 * @return string URL of the public page.
 */
function canwbe_get_embed_page_url( $url ) {
	// Vimeo moves the player to its own host rather than an /embed/ path.
	if ( preg_match( '#player\.vimeo\.com/video/(\d+)#i', $url, $matches ) ) {
		return 'https://vimeo.com/' . $matches[1];
	}

	return preg_replace( '#/embed/#i', '/', $url, 1 );
}

/**
 * Read the content of an Open Graph meta tag.
 *
 * @since 1.12.0
 *
 * @param string $html     Page HTML.
 * @param string $property Property name, e.g. 'og:image'.
 * @return string Content, or empty string.
 */
function canwbe_get_meta_content( $html, $property ) {
	$quoted = preg_quote( $property, '#' );

	// The attribute order varies between sites, so try both arrangements.
	$patterns = array(
		'#<meta[^>]+(?:property|name)=["\']' . $quoted . '["\'][^>]*content=["\']([^"\']+)#i',
		'#<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']' . $quoted . '["\']#i',
	);

	foreach ( $patterns as $pattern ) {
		if ( preg_match( $pattern, $html, $matches ) ) {
			return html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' );
		}
	}

	return '';
}

/**
 * Make sure a preview image is in a format email clients can display.
 *
 * Pocket Casts, for one, only serves WEBP, which Outlook cannot render. Those
 * are downloaded once, converted to JPEG and then served from this site.
 *
 * @since 1.12.0
 *
 * @param string $image_url Original image URL.
 * @return string URL to use in the email, or empty string if it cannot be used.
 */
function canwbe_get_email_safe_image( $image_url ) {
	$extension = strtolower( pathinfo( wp_parse_url( $image_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );

	if ( in_array( $extension, array( 'jpg', 'jpeg', 'png', 'gif' ), true ) ) {
		return $image_url;
	}

	$uploads = wp_upload_dir();

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$directory = trailingslashit( $uploads['basedir'] ) . 'canwbe-embeds';
	$filename  = md5( $image_url ) . '.jpg';
	$path      = $directory . '/' . $filename;
	$url       = trailingslashit( $uploads['baseurl'] ) . 'canwbe-embeds/' . $filename;

	if ( file_exists( $path ) ) {
		return $url;
	}

	if ( ! wp_mkdir_p( $directory ) ) {
		return '';
	}

	$response = wp_remote_get( $image_url, array( 'timeout' => 20 ) );

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return '';
	}

	$temporary = wp_tempnam( $filename );

	if ( ! $temporary || false === file_put_contents( $temporary, wp_remote_retrieve_body( $response ) ) ) {
		return '';
	}

	$editor = wp_get_image_editor( $temporary );

	if ( is_wp_error( $editor ) ) {
		// No WEBP support on this server: drop the image rather than send a broken one.
		@unlink( $temporary );
		return '';
	}

	$saved = $editor->save( $path, 'image/jpeg' );
	@unlink( $temporary );

	return is_wp_error( $saved ) ? '' : $url;
}
