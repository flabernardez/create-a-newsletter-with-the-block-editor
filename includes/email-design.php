<?php
/**
 * Email Design Tokens
 *
 * Resolves the visual settings used to render newsletter emails. Values are
 * inherited from the active theme (theme.json) and can be overridden globally
 * from the Email Design settings page or per newsletter from the editor.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 * @since 1.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Option name storing the global email design overrides.
 *
 * @since 1.11.0
 */
define( 'CANWBE_DESIGN_OPTION', 'canwbe_email_design' );

/**
 * Meta key storing per-newsletter email design overrides.
 *
 * @since 1.11.0
 */
define( 'CANWBE_DESIGN_META', 'canwbe_email_design' );

/**
 * Marker replaced by the per-recipient footer (unsubscribe link).
 *
 * Keeps the footer inside the styled container instead of appending it after
 * the closing tags of the document.
 *
 * @since 1.11.0
 */
define( 'CANWBE_FOOTER_PLACEHOLDER', '<!--canwbe-footer-->' );

/**
 * Get the font stacks offered in the design settings.
 *
 * Web fonts are unreliable in email clients, so every option maps to a stack
 * that is safe across Gmail, Outlook and Apple Mail. The same families Gmail
 * exposes in its composer are used here.
 *
 * @since 1.11.0
 *
 * @return array Font stacks keyed by option value.
 */
function canwbe_get_email_font_stacks() {
	return array(
		'theme'       => array(
			'label' => __( 'Inherit from theme', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => '',
		),
		'sans_serif'  => array(
			'label' => __( 'Sans Serif', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "Arial, Helvetica, sans-serif",
		),
		'serif'       => array(
			'label' => __( 'Serif', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "Georgia, 'Times New Roman', Times, serif",
		),
		'fixed_width' => array(
			'label' => __( 'Fixed Width', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "'Courier New', Courier, monospace",
		),
		'wide'        => array(
			'label' => __( 'Wide', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "Verdana, Tahoma, Geneva, sans-serif",
		),
		'narrow'      => array(
			'label' => __( 'Narrow', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "'Trebuchet MS', 'Lucida Grande', Tahoma, sans-serif",
		),
		'garamond'    => array(
			'label' => __( 'Garamond', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "Garamond, 'Palatino Linotype', Palatino, serif",
		),
		'comic_sans'  => array(
			'label' => __( 'Comic Sans MS', 'create-a-newsletter-with-the-block-editor' ),
			'stack' => "'Comic Sans MS', 'Comic Sans', cursive",
		),
	);
}

/**
 * Resolve a font family option value into a CSS font stack.
 *
 * @since 1.11.0
 *
 * @param string $value         Option value.
 * @param string $theme_default Stack to use when inheriting from the theme.
 * @return string CSS font-family value.
 */
function canwbe_resolve_font_stack( $value, $theme_default ) {
	$stacks = canwbe_get_email_font_stacks();

	if ( isset( $stacks[ $value ] ) && ! empty( $stacks[ $value ]['stack'] ) ) {
		return $stacks[ $value ]['stack'];
	}

	return $theme_default;
}

/**
 * Turn a theme font-family declaration into an email-safe stack.
 *
 * Keeps the theme font as the first choice — clients that have it installed
 * will use it — and appends a generic fallback for the rest.
 *
 * @since 1.11.0
 *
 * @param string $font_family Theme font-family declaration.
 * @return string Email-safe font stack.
 */
function canwbe_make_font_stack_email_safe( $font_family ) {
	$font_family = trim( (string) $font_family );

	if ( '' === $font_family ) {
		return "Arial, Helvetica, sans-serif";
	}

	$has_serif      = false !== stripos( $font_family, 'serif' ) && false === stripos( $font_family, 'sans-serif' );
	$has_monospace  = false !== stripos( $font_family, 'mono' );
	$generic_suffix = "Arial, Helvetica, sans-serif";

	if ( $has_monospace ) {
		$generic_suffix = "'Courier New', Courier, monospace";
	} elseif ( $has_serif ) {
		$generic_suffix = "Georgia, 'Times New Roman', Times, serif";
	}

	// Avoid duplicating the fallback when the theme already declares it.
	if ( false !== stripos( $font_family, 'Arial' ) || false !== stripos( $font_family, 'Georgia' ) ) {
		return $font_family;
	}

	return rtrim( $font_family, ', ' ) . ', ' . $generic_suffix;
}

/**
 * Normalize a CSS length into pixels.
 *
 * theme.json values often use rem, em or clamp(); email clients need absolute
 * units, so anything that cannot be converted falls back to the given default.
 *
 * @since 1.11.0
 *
 * @param mixed $value   Raw CSS value.
 * @param int   $default Fallback in pixels.
 * @return int Size in pixels.
 */
function canwbe_css_length_to_px( $value, $default ) {
	if ( is_numeric( $value ) ) {
		return (int) round( (float) $value );
	}

	$value = trim( (string) $value );

	if ( '' === $value ) {
		return $default;
	}

	// clamp(min, preferred, max) — use the preferred value when it is absolute.
	if ( 0 === stripos( $value, 'clamp(' ) ) {
		$inner = substr( $value, 6, -1 );
		$parts = array_map( 'trim', explode( ',', $inner ) );
		if ( isset( $parts[2] ) ) {
			return canwbe_css_length_to_px( $parts[2], $default );
		}
		return $default;
	}

	// min()/max() — take the first argument that carries an absolute unit, since
	// the viewport-relative ones cannot be resolved outside a browser.
	if ( 0 === stripos( $value, 'min(' ) || 0 === stripos( $value, 'max(' ) ) {
		$inner = substr( $value, strpos( $value, '(' ) + 1, -1 );

		foreach ( array_map( 'trim', explode( ',', $inner ) ) as $part ) {
			if ( preg_match( '/^-?[\d.]+\s*(px|rem|em|pt)?$/i', $part ) ) {
				return canwbe_css_length_to_px( $part, $default );
			}
		}

		return $default;
	}

	if ( ! preg_match( '/^(-?[\d.]+)\s*(px|rem|em|pt)?$/i', $value, $matches ) ) {
		return $default;
	}

	$number = (float) $matches[1];
	$unit   = isset( $matches[2] ) ? strtolower( $matches[2] ) : 'px';

	switch ( $unit ) {
		case 'rem':
		case 'em':
			return (int) round( $number * 16 );
		case 'pt':
			return (int) round( $number * 1.333 );
		default:
			return (int) round( $number );
	}
}

/**
 * Read the design defaults from the active theme.
 *
 * @since 1.11.0
 *
 * @return array Design tokens taken from theme.json.
 */
function canwbe_get_theme_design_defaults() {
	$defaults = array(
		'content_width'       => 650,
		'font_family'         => "Arial, Helvetica, sans-serif",
		'font_size'           => 17,
		'line_height'         => 1.7,
		'paragraph_spacing'   => 20,
		'heading_font_family' => '',
		'h1_size'             => 32,
		'h2_size'             => 26,
		'h3_size'             => 21,
		'h4_size'             => 18,
		'heading_line_height' => 1.3,
		'heading_spacing'     => 32,
		'text_color'          => '#333333',
		'background_color'    => '#ffffff',
		'link_color'          => '#0073aa',
		'link_font_weight'     => 'bold',
		'link_text_decoration' => 'none',
		'link_underline_width' => 3,
		'link_underline_color' => '',
		'link_background_color' => '',
		'image_border_radius'  => 8,
		'title_display'        => 'show',
		'title_align'          => '',
		'reaction_hover'       => '',
		'reaction_heart'       => '',
		'title_size'           => 32,
		'title_color'          => '',
	);

	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $defaults;
	}

	$variables = canwbe_get_default_css_variables();

	// Layout: content width.
	$content_size = wp_get_global_settings( array( 'layout', 'contentSize' ) );
	if ( ! empty( $content_size ) && is_string( $content_size ) ) {
		$defaults['content_width'] = canwbe_css_length_to_px(
			canwbe_replace_css_variables( $content_size, $variables ),
			$defaults['content_width']
		);
	}

	$styles = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();

	// Typography.
	if ( ! empty( $styles['typography']['fontFamily'] ) ) {
		$font_family = canwbe_replace_css_variables( $styles['typography']['fontFamily'], $variables );
		if ( false === strpos( $font_family, 'var(' ) ) {
			$defaults['font_family'] = canwbe_make_font_stack_email_safe( $font_family );
		}
	}

	if ( ! empty( $styles['typography']['fontSize'] ) ) {
		$font_size = canwbe_replace_css_variables( $styles['typography']['fontSize'], $variables );
		// Bump the theme size slightly: email is read further from the eye than a web page.
		$defaults['font_size'] = max( 16, canwbe_css_length_to_px( $font_size, $defaults['font_size'] ) );
	}

	if ( ! empty( $styles['typography']['lineHeight'] ) ) {
		$line_height = (float) $styles['typography']['lineHeight'];
		if ( $line_height > 0 ) {
			$defaults['line_height'] = max( 1.5, $line_height );
		}
	}

	// Colors.
	if ( ! empty( $styles['color']['text'] ) ) {
		$text_color = canwbe_replace_css_variables( $styles['color']['text'], $variables );
		if ( false === strpos( $text_color, 'var(' ) ) {
			$defaults['text_color'] = $text_color;
		}
	}

	if ( ! empty( $styles['color']['background'] ) ) {
		$background = canwbe_replace_css_variables( $styles['color']['background'], $variables );
		if ( false === strpos( $background, 'var(' ) ) {
			$defaults['background_color'] = $background;
		}
	}

	if ( ! empty( $styles['elements']['link']['color']['text'] ) ) {
		$link_color = canwbe_replace_css_variables( $styles['elements']['link']['color']['text'], $variables );
		if ( false === strpos( $link_color, 'var(' ) ) {
			$defaults['link_color'] = $link_color;
		}
	}

	// Link accents follow the theme palette when it offers the usual slugs, so the
	// same defaults look right on any theme instead of being pinned to one hex.
	$palette = canwbe_get_theme_palette();

	if ( isset( $palette['accent-3'] ) ) {
		$defaults['link_underline_color'] = 'accent-3';
	} else {
		$defaults['link_underline_color'] = $defaults['link_color'];
	}

	if ( isset( $palette['base-2'] ) ) {
		$defaults['link_background_color'] = 'base-2';
	}

	// The newsletter title reads as the page heading unless it is overridden.
	$defaults['title_size']  = $defaults['h1_size'];
	$defaults['title_color'] = $defaults['text_color'];

	// Derived spacing: paragraphs breathe relative to their own size.
	$defaults['paragraph_spacing'] = (int) round( $defaults['font_size'] * 1.15 );
	$defaults['heading_spacing']   = (int) round( $defaults['font_size'] * 1.9 );

	return $defaults;
}

/**
 * Get the list of design fields with their types.
 *
 * Used by the settings page and the sanitization routine so both stay in sync.
 *
 * @since 1.11.0
 *
 * @return array Field name => type ('int', 'float', 'color', 'font').
 */
function canwbe_get_email_design_fields() {
	return array(
		'content_width'         => 'int',
		'font_family'           => 'font',
		'font_size'             => 'int',
		'line_height'           => 'float',
		'paragraph_spacing'     => 'int',
		'heading_font_family'   => 'font',
		'h1_size'               => 'int',
		'h2_size'               => 'int',
		'h3_size'               => 'int',
		'h4_size'               => 'int',
		'heading_line_height'   => 'float',
		'heading_spacing'       => 'int',
		'text_color'            => 'color',
		'background_color'      => 'color',
		'link_color'            => 'color',
		'link_font_weight'      => 'enum',
		'link_text_decoration'  => 'enum',
		'link_underline_width'  => 'zeroint',
		'link_underline_color'  => 'color',
		'link_background_color' => 'color',
		'image_border_radius'   => 'zeroint',
		'title_display'         => 'enum',
		'title_align'           => 'enum',
		'reaction_hover'        => 'enum',
		'reaction_heart'        => 'enum',
		'title_size'            => 'int',
		'title_color'           => 'color',
	);
}

/**
 * Allowed values for the enum design fields.
 *
 * Kept apart from canwbe_get_email_design_fields() so that function keeps
 * returning a flat field => type map for its three consumers.
 *
 * @since 1.11.0
 *
 * @param string $field Field name.
 * @return array Allowed values, empty if the field is not an enum.
 */
function canwbe_get_email_design_enum_values( $field ) {
	if ( in_array( $field, array( 'reaction_hover', 'reaction_heart' ), true ) ) {
		return array_keys( canwbe_heart_palette() );
	}
	$values = array(
		'link_font_weight'     => array( 'normal', 'bold' ),
		'link_text_decoration' => array( 'none', 'underline' ),
		'title_display'        => array( 'show', 'hide' ),
		'title_align'          => array( 'left', 'center', 'right' ),
	);

	return isset( $values[ $field ] ) ? $values[ $field ] : array();
}

/**
 * Get the theme colour palette as slug => hex.
 *
 * @since 1.11.0
 *
 * @return array Palette colours keyed by slug.
 */
function canwbe_get_theme_palette() {
	static $palette = null;

	if ( null !== $palette ) {
		return $palette;
	}

	$palette = array();

	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $palette;
	}

	$colors = wp_get_global_settings( array( 'color', 'palette' ) );

	// The palette is split by origin (default/theme/custom) unless it is already flat.
	if ( isset( $colors['theme'] ) || isset( $colors['default'] ) || isset( $colors['custom'] ) ) {
		$merged = array();
		foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
			if ( ! empty( $colors[ $origin ] ) && is_array( $colors[ $origin ] ) ) {
				$merged = array_merge( $merged, $colors[ $origin ] );
			}
		}
		$colors = $merged;
	}

	if ( ! is_array( $colors ) ) {
		return $palette;
	}

	foreach ( $colors as $color ) {
		if ( empty( $color['slug'] ) || empty( $color['color'] ) ) {
			continue;
		}

		$hex = sanitize_hex_color( $color['color'] );
		if ( $hex ) {
			$palette[ sanitize_key( $color['slug'] ) ] = $hex;
		}
	}

	return $palette;
}

/**
 * Sanitize a colour that may be a palette slug or a raw hex value.
 *
 * A hex that matches a palette colour is stored as its slug instead, so the
 * value keeps following the theme no matter which control produced it.
 *
 * @since 1.11.0
 *
 * @param string $value Raw colour value.
 * @return string Palette slug, hex colour, or empty string.
 */
function canwbe_sanitize_color_token( $value ) {
	$value   = is_string( $value ) ? trim( $value ) : '';
	$palette = canwbe_get_theme_palette();

	if ( '' === $value ) {
		return '';
	}

	$slug = sanitize_key( $value );
	if ( isset( $palette[ $slug ] ) ) {
		return $slug;
	}

	$hex = sanitize_hex_color( $value );
	if ( ! $hex ) {
		return '';
	}

	foreach ( $palette as $palette_slug => $palette_hex ) {
		if ( strtolower( $palette_hex ) === strtolower( $hex ) ) {
			return $palette_slug;
		}
	}

	return $hex;
}

/**
 * Resolve a stored colour token for a given output context.
 *
 * The web keeps the CSS variable so it tracks the theme live; email needs a
 * literal hex because mail clients do not resolve custom properties.
 *
 * @since 1.11.0
 *
 * @param string $value   Palette slug or hex colour.
 * @param string $context 'web' or 'email'.
 * @return string CSS colour value, or empty string.
 */
function canwbe_resolve_color_token( $value, $context = 'email' ) {
	$value = is_string( $value ) ? trim( $value ) : '';

	if ( '' === $value ) {
		return '';
	}

	$palette = canwbe_get_theme_palette();
	$slug    = sanitize_key( $value );

	if ( isset( $palette[ $slug ] ) ) {
		return 'web' === $context
			? sprintf( 'var(--wp--preset--color--%s)', $slug )
			: $palette[ $slug ];
	}

	$hex = sanitize_hex_color( $value );

	if ( ! $hex ) {
		return '';
	}

	// Theme defaults reach this point already turned into hex. On the web a
	// palette colour must stay a variable, or a dark mode that redefines the
	// palette cannot reach it.
	if ( 'web' === $context ) {
		foreach ( $palette as $palette_slug => $palette_hex ) {
			if ( strtolower( $palette_hex ) === strtolower( $hex ) ) {
				return sprintf( 'var(--wp--preset--color--%s)', $palette_slug );
			}
		}
	}

	return $hex;
}

/**
 * Sanitize a stored design array.
 *
 * Empty values mean "inherit", so they are dropped instead of being coerced
 * to zero.
 *
 * @since 1.11.0
 *
 * @param array $design Raw design values.
 * @return array Sanitized design values.
 */
function canwbe_sanitize_email_design( $design ) {
	$design = (array) $design;
	$fields = canwbe_get_email_design_fields();
	$clean  = array();

	foreach ( $fields as $field => $type ) {
		if ( ! isset( $design[ $field ] ) || '' === $design[ $field ] ) {
			continue;
		}

		$value = $design[ $field ];

		switch ( $type ) {
			case 'int':
				$value = (int) $value;
				if ( $value > 0 ) {
					$clean[ $field ] = $value;
				}
				break;

			// Same as int, but zero is meaningful (an underline of 0px means none).
			case 'zeroint':
				$value = (int) $value;
				if ( $value >= 0 ) {
					$clean[ $field ] = $value;
				}
				break;

			case 'float':
				$value = (float) $value;
				if ( $value > 0 ) {
					$clean[ $field ] = $value;
				}
				break;

			case 'color':
				$color = canwbe_sanitize_color_token( $value );
				if ( $color ) {
					$clean[ $field ] = $color;
				}
				break;

			case 'enum':
				$allowed = canwbe_get_email_design_enum_values( $field );
				if ( in_array( $value, $allowed, true ) ) {
					$clean[ $field ] = $value;
				}
				break;

			case 'font':
				$stacks = canwbe_get_email_font_stacks();
				$key    = sanitize_key( $value );
				if ( isset( $stacks[ $key ] ) && 'theme' !== $key ) {
					$clean[ $field ] = $key;
				}
				break;
		}
	}

	return $clean;
}

/**
 * Get the raw global design overrides.
 *
 * @since 1.11.0
 *
 * @return array Stored overrides.
 */
function canwbe_get_global_design_overrides() {
	return (array) get_option( CANWBE_DESIGN_OPTION, array() );
}

/**
 * Resolve the design tokens used to render an email.
 *
 * Cascade: theme.json defaults -> global overrides -> per-newsletter overrides.
 *
 * @since 1.11.0
 *
 * @param int    $post_id Optional newsletter ID for per-post overrides.
 * @param array  $preview Optional unsaved values, used by the live preview.
 * @param string $context 'email' resolves colours to hex, 'web' to CSS variables.
 * @return array Resolved design tokens.
 */
function canwbe_get_email_design( $post_id = 0, $preview = array(), $context = 'email' ) {
	$design = canwbe_get_theme_design_defaults();
	$theme  = $design;

	$overrides = canwbe_sanitize_email_design( canwbe_get_global_design_overrides() );

	if ( $post_id ) {
		$post_overrides = get_post_meta( $post_id, CANWBE_DESIGN_META, true );
		if ( ! empty( $post_overrides ) && is_array( $post_overrides ) ) {
			$overrides = array_merge( $overrides, canwbe_sanitize_email_design( $post_overrides ) );
		}
	}

	if ( ! empty( $preview ) ) {
		$overrides = array_merge( $overrides, canwbe_sanitize_email_design( $preview ) );
	}

	$design = array_merge( $design, $overrides );

	// Font fields are stored as keys; resolve them into real CSS stacks.
	$design['font_family'] = isset( $overrides['font_family'] )
		? canwbe_resolve_font_stack( $overrides['font_family'], $theme['font_family'] )
		: $theme['font_family'];

	$design['heading_font_family'] = isset( $overrides['heading_font_family'] )
		? canwbe_resolve_font_stack( $overrides['heading_font_family'], $design['font_family'] )
		: $design['font_family'];

	// Colours are stored as palette slugs or hex; resolve them once here so every
	// consumer downstream receives a value it can drop straight into CSS.
	foreach ( canwbe_get_email_design_fields() as $field => $type ) {
		if ( 'color' === $type && isset( $design[ $field ] ) ) {
			$design[ $field ] = canwbe_resolve_color_token( $design[ $field ], $context );
		}
	}

	/**
	 * Filters the resolved email design tokens.
	 *
	 * @since 1.11.0
	 *
	 * @param array  $design  Resolved tokens.
	 * @param int    $post_id Newsletter ID, or 0.
	 * @param string $context Output context, 'email' or 'web'.
	 */
	return apply_filters( 'canwbe_email_design', $design, $post_id, $context );
}

/**
 * Blend two hex colours together.
 *
 * @since 1.11.1
 *
 * @param string $from   Starting hex colour.
 * @param string $to     Hex colour to blend towards.
 * @param float  $weight How much of $to to apply, 0 to 1.
 * @return string Resulting hex colour, or $from if either input is unusable.
 */
function canwbe_mix_hex_colors( $from, $to, $weight = 0.5 ) {
	$from_hex = sanitize_hex_color( $from );
	$to_hex   = sanitize_hex_color( $to );

	if ( ! $from_hex || ! $to_hex ) {
		return $from;
	}

	$expand = function ( $hex ) {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	};

	$from_rgb = $expand( $from_hex );
	$to_rgb   = $expand( $to_hex );
	$weight   = min( 1, max( 0, (float) $weight ) );
	$mixed    = '#';

	foreach ( array( 0, 1, 2 ) as $channel ) {
		$value  = (int) round( $from_rgb[ $channel ] + ( ( $to_rgb[ $channel ] - $from_rgb[ $channel ] ) * $weight ) );
		$mixed .= str_pad( dechex( max( 0, min( 255, $value ) ) ), 2, '0', STR_PAD_LEFT );
	}

	return $mixed;
}

/**
 * Build the CSS declarations for image captions from the design tokens.
 *
 * Captions are derived from the body typography rather than configurable: they
 * only need to read as a footnote next to the image.
 *
 * @since 1.11.1
 *
 * @param array $design Resolved design tokens.
 * @return string CSS declarations.
 */
function canwbe_get_caption_style_css( $design ) {
	$font_size = isset( $design['font_size'] ) ? (int) $design['font_size'] : 17;
	$size      = max( 12, (int) round( $font_size * 0.85 ) );

	// Fading the text towards the background keeps captions readable on a dark
	// newsletter, which a fixed grey would not.
	$color = canwbe_mix_hex_colors(
		isset( $design['text_color'] ) ? $design['text_color'] : '#333333',
		isset( $design['background_color'] ) ? $design['background_color'] : '#ffffff',
		0.35
	);

	return sprintf(
		'margin:8px 0 %dpx;font-family:%s;font-size:%dpx;line-height:1.4;color:%s;',
		isset( $design['paragraph_spacing'] ) ? (int) $design['paragraph_spacing'] : 20,
		isset( $design['font_family'] ) ? $design['font_family'] : 'Arial, Helvetica, sans-serif',
		$size,
		$color
	);
}

/**
 * Build the CSS declarations for links from the design tokens.
 *
 * Shared by the web view, the email stylesheet and the inline email styles so
 * the three can never drift apart. Expects colours already resolved by
 * canwbe_get_email_design().
 *
 * @since 1.11.0
 *
 * @param array $design Resolved design tokens.
 * @return string CSS declarations, e.g. "color:#000;font-weight:bold;".
 */
function canwbe_get_link_style_css( $design ) {
	$css = '';

	if ( ! empty( $design['link_color'] ) ) {
		$css .= 'color:' . $design['link_color'] . ';';
	}

	if ( ! empty( $design['link_font_weight'] ) ) {
		$css .= 'font-weight:' . $design['link_font_weight'] . ';';
	}

	if ( ! empty( $design['link_text_decoration'] ) ) {
		$css .= 'text-decoration:' . $design['link_text_decoration'] . ';';
	}

	$width = isset( $design['link_underline_width'] ) ? (int) $design['link_underline_width'] : 0;
	if ( $width > 0 ) {
		// Fall back to the link colour so the underline never disappears silently.
		$underline = ! empty( $design['link_underline_color'] )
			? $design['link_underline_color']
			: ( isset( $design['link_color'] ) ? $design['link_color'] : '' );

		if ( $underline ) {
			$css .= sprintf( 'border-bottom:%dpx solid %s;', $width, $underline );
		}
	}

	if ( ! empty( $design['link_background_color'] ) ) {
		$css .= 'background-color:' . $design['link_background_color'] . ';';
	}

	return $css;
}

/**
 * Wrap email content in a centered, width-constrained document.
 *
 * Uses the table-based structure email clients render reliably, with a
 * max-width so it never stretches on desktop and shrinks on narrow screens.
 *
 * @since 1.11.0
 *
 * @param string $content_html Email body HTML.
 * @param array  $design       Resolved design tokens.
 * @return string Full email document.
 */
function canwbe_render_email_document( $content_html, $design ) {
	$width      = (int) $design['content_width'];
	$body_style = sprintf(
		'margin:0;padding:0;width:100%%;background-color:%s;color:%s;font-family:%s;font-size:%dpx;line-height:%s;-webkit-text-size-adjust:100%%;',
		esc_attr( $design['background_color'] ),
		esc_attr( $design['text_color'] ),
		esc_attr( $design['font_family'] ),
		(int) $design['font_size'],
		esc_attr( $design['line_height'] )
	);

	$container_style = sprintf(
		'width:100%%;max-width:%dpx;margin:0 auto;padding:24px 20px;text-align:left;',
		$width
	);

	ob_start();
	?>
<!DOCTYPE html>
<html <?php echo is_rtl() ? 'dir="rtl"' : ''; ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<style>
	body { <?php echo $body_style; ?> }
	img { max-width: 100%; height: auto; border: 0; }
	a.canwbe-text-link { <?php echo esc_html( canwbe_get_link_style_css( $design ) ); ?> }
	/* Cards and buttons are not text links. Their inline styles do not set these
	   two properties, so the rule above would otherwise bleed into them. */
	.canwbe-embed-card a, .canwbe-button a, a.canwbe-media-link {
		border-bottom: 0 !important;
		background-color: transparent !important;
	}
	blockquote {
		margin: <?php echo (int) $design['paragraph_spacing']; ?>px 0;
		padding-left: 16px;
		border-left: 3px solid <?php echo esc_attr( $design['link_color'] ); ?>;
	}
	figcaption { <?php echo esc_html( canwbe_get_caption_style_css( $design ) ); ?> }
	ul, ol { margin: 0 0 <?php echo (int) $design['paragraph_spacing']; ?>px; padding-left: 24px; }
	li { margin-bottom: <?php echo (int) round( $design['paragraph_spacing'] / 2 ); ?>px; }
	.canwbe-email-container { <?php echo $container_style; ?> }
	@media only screen and (max-width: 600px) {
		.canwbe-email-container { padding: 16px 14px !important; }
	}
</style>
</head>
<body style="<?php echo esc_attr( $body_style ); ?>">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;border-collapse:collapse;background-color:<?php echo esc_attr( $design['background_color'] ); ?>;">
	<tr>
		<td align="center" style="padding:0;">
			<div class="canwbe-email-container" style="<?php echo esc_attr( $container_style ); ?>">
				<?php echo $content_html; ?>
				<?php echo CANWBE_FOOTER_PLACEHOLDER; ?>
			</div>
		</td>
	</tr>
</table>
</body>
</html>
	<?php
	return ob_get_clean();
}

/**
 * Sample newsletter content used by the preview and the dummy test email.
 *
 * @since 1.11.0
 *
 * @param array $design Resolved email design.
 * @return string Placeholder HTML content.
 */
function canwbe_get_email_preview_content( $design = array() ) {
	$paragraph = __( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua, ut enim ad minim veniam quis nostrud exercitation.', 'create-a-newsletter-with-the-block-editor' );

	ob_start();
	?>
	<p><a href="#"><?php esc_html_e( 'This newsletter looks better on the web', 'create-a-newsletter-with-the-block-editor' ); ?></a></p>
	<?php if ( 'hide' !== ( $design['title_display'] ?? 'show' ) ) : ?>
		<h1 class="canwbe-newsletter-title"><?php esc_html_e( 'Newsletter title', 'create-a-newsletter-with-the-block-editor' ); ?></h1>
	<?php endif; ?>
	<h1><?php esc_html_e( 'Heading level 1', 'create-a-newsletter-with-the-block-editor' ); ?></h1>
	<p><?php echo esc_html( $paragraph ); ?></p>
	<p><?php echo esc_html( $paragraph ); ?> <a href="#"><?php esc_html_e( 'This is a link', 'create-a-newsletter-with-the-block-editor' ); ?></a>.</p>
	<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#"><?php esc_html_e( 'Button', 'create-a-newsletter-with-the-block-editor' ); ?></a></div>
	<h2><?php esc_html_e( 'Heading level 2', 'create-a-newsletter-with-the-block-editor' ); ?></h2>
	<p><?php echo esc_html( $paragraph ); ?></p>
	<ul>
		<li><?php esc_html_e( 'First list item', 'create-a-newsletter-with-the-block-editor' ); ?></li>
		<li><?php esc_html_e( 'Second list item', 'create-a-newsletter-with-the-block-editor' ); ?></li>
	</ul>
	<h3><?php esc_html_e( 'Heading level 3', 'create-a-newsletter-with-the-block-editor' ); ?></h3>
	<p><?php echo esc_html( $paragraph ); ?></p>
	<blockquote><p><?php esc_html_e( 'A short quotation, to check how quotes are displayed in the email.', 'create-a-newsletter-with-the-block-editor' ); ?></p></blockquote>
	<h4><?php esc_html_e( 'Heading level 4', 'create-a-newsletter-with-the-block-editor' ); ?></h4>
	<p><?php echo esc_html( $paragraph ); ?></p>
	<?php
	return ob_get_clean();
}

/**
 * Render the sample content as a complete email document.
 *
 * @since 1.11.0
 *
 * @param array $preview Optional unsaved design values.
 * @return string Preview document HTML.
 */
function canwbe_render_email_preview( $preview = array() ) {
	$design  = canwbe_get_email_design( 0, $preview );
	$content = canwbe_prepare_gutenberg_email_layout( canwbe_get_email_preview_content( $design ), $design );
	$content .= canwbe_get_email_actions_html( '', $design );

	return canwbe_render_email_document( $content, $design );
}
