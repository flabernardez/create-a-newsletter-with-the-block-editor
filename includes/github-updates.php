<?php
/**
 * Provides updates from public GitHub releases.
 *
 * @package Create_A_Newsletter_With_The_Block_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Offers the stable release only when its installable ZIP is available.
 *
 * @since 3.0.0
 *
 * @param array|false $update      Previous update data.
 * @param array       $plugin_data Installed plugin headers.
 * @param string      $plugin_file Relative plugin filename.
 * @return array|false Update data.
 */
function canwbe_github_update( $update, $plugin_data, $plugin_file ) {
	if ( plugin_basename( CANWBE_PLUGIN_FILE ) !== $plugin_file ) {
		return $update;
	}

	$slug = 'create-a-newsletter-with-the-block-editor';
	$repo = 'flabernardez/' . $slug;
	$url  = 'https://github.com/' . $repo . '/releases/';
	$response = wp_safe_remote_get(
		'https://api.github.com/repos/' . $repo . '/releases/latest',
		array( 'timeout' => 5 )
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return $update;
	}

	$release = json_decode( wp_remote_retrieve_body( $response ), true );
	$tag     = $release['tag_name'] ?? '';
	if ( ! is_string( $tag ) || ! preg_match( '/^v(\d+\.\d+\.\d+)$/D', $tag, $matches )
		|| ! empty( $release['draft'] ) || ! empty( $release['prerelease'] )
		|| ! version_compare( $matches[1], $plugin_data['Version'], '>' ) ) {
		return $update;
	}

	$package = $url . 'download/' . $tag . '/' . $slug . '.zip';
	foreach ( $release['assets'] ?? array() as $asset ) {
		if ( $package === ( $asset['browser_download_url'] ?? '' ) ) {
			return array(
				'slug'    => $slug,
				'version' => $matches[1],
				'url'     => $url . 'tag/' . $tag,
				'package' => $package,
			);
		}
	}

	return $update;
}
add_filter( 'update_plugins_github.com', 'canwbe_github_update', 10, 3 );
