<?php
/**
 * Updates from GitHub releases.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the "Update URI" header, so updates show on the normal Plugins screen.
 */
final class Updater {

	private const CACHE = 'freesletter_release';

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( self::class, 'details' ), 10, 3 );
	}

	/**
	 * Tell WordPress about the latest release.
	 *
	 * @param array|false $update      Update found so far.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin file.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( FREESLETTER_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::release();
		if ( ! $release ) {
			return $update;
		}
		// WordPress compares the versions itself.
		return array(
			'slug'         => 'freesletter',
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires'     => $plugin_data['RequiresWP'] ?? '',
			'requires_php' => $plugin_data['RequiresPHP'] ?? '',
		);
	}

	/**
	 * Fill the "View details" window.
	 *
	 * @param mixed  $result Result so far.
	 * @param string $action Requested action.
	 * @param object $args   Arguments.
	 * @return mixed
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || 'freesletter' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::release();
		if ( ! $release ) {
			return new \WP_Error( 'freesletter_release', __( 'Could not reach GitHub. Please try again later.', 'freesletter' ) );
		}
		return (object) array(
			'name'          => 'Freesletter',
			'slug'          => 'freesletter',
			'version'       => $release['version'],
			'author'        => '<a href="https://github.com/ShimmyTheDev">ShimmyTheDev</a>',
			'homepage'      => 'https://github.com/' . FREESLETTER_REPO,
			'download_link' => $release['package'],
			'last_updated'  => $release['date'],
			'sections'      => array(
				'changelog' => wpautop( make_clickable( esc_html( $release['notes'] ) ) ),
			),
		);
	}

	/**
	 * Latest release, cached for six hours. Failures are cached for one hour.
	 */
	private static function release(): ?array {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . FREESLETTER_REPO . '/releases/latest',
			array(
				'timeout'    => 10,
				'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
				'user-agent' => 'Freesletter/' . FREESLETTER_VERSION, // The WordPress default would send the site's address.
			)
		);
		$body     = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		$release  = array();
		foreach ( (array) ( $body['assets'] ?? array() ) as $asset ) {
			$package = (string) ( $asset['browser_download_url'] ?? '' );
			// Only accept the packaged zip, and only from this repository.
			if ( 'freesletter.zip' === ( $asset['name'] ?? '' ) && str_starts_with( $package, 'https://github.com/' . FREESLETTER_REPO . '/releases/download/' ) ) {
				$release = array(
					'version' => ltrim( (string) $body['tag_name'], 'v' ),
					'package' => $package,
					'url'     => 'https://github.com/' . FREESLETTER_REPO . '/releases',
					'notes'   => (string) ( $body['body'] ?? '' ),
					'date'    => (string) ( $body['published_at'] ?? '' ),
				);
			}
		}
		set_transient( self::CACHE, $release, $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release ? $release : null;
	}
}
