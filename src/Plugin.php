<?php
/**
 * Plugin bootstrap: wires all hooks.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Composition root. Think of it as the Spring @Configuration class: it creates the
 * services once and registers them with WordPress hooks (the "event bus").
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Register every hook. Runs on plugins_loaded.
	 */
	public static function boot(): void {
		if ( self::$booted || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		self::$booted = true;

		// Translations are not loaded manually: since WordPress 4.6 the text domain is
		// loaded just in time from WordPress.org language packs.

		Admin\OrderMetabox::register_hooks();
		Frontend\CustomerDisplay::register_hooks();
		Frontend\TrackShortcode::register_hooks();
		PostNord\LiveStatus::register_hooks();
		if ( is_admin() ) {
			Admin\SettingsRegistrar::register_hooks();
		}
	}
}
