<?php
/**
 * Registers the WooCommerce settings tab without loading it early.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Admin;

use NordicParcelTracking\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * SettingsPage extends WC_Settings_Page, which WooCommerce only loads while building its settings
 * screen. Touching SettingsPage earlier (even a static call) would autoload it and fatal. This
 * class has no parent, so it is safe to use on plugins_loaded.
 */
final class SettingsRegistrar {

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		// WooCommerce stores "password" fields raw: sanitise the key ourselves.
		add_filter(
			'woocommerce_admin_settings_sanitize_option_' . Settings::OPTION_API_KEY,
			array( Settings::class, 'sanitize_api_key' )
		);
		add_filter( 'woocommerce_get_settings_pages', array( self::class, 'add_page' ) );
	}

	/**
	 * Filter callback: WC_Settings_Page is loaded by now.
	 *
	 * @param mixed $pages Settings pages.
	 * @return mixed
	 */
	public static function add_page( mixed $pages ): mixed {
		if ( is_array( $pages ) && class_exists( \WC_Settings_Page::class ) ) {
			$pages[] = new SettingsPage();
		}
		return $pages;
	}
}
