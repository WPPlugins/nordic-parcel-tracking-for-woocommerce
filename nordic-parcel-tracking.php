<?php
/**
 * Plugin Name:       Nordic Parcel Tracking for WooCommerce
 * Description:       Carrier-aware parcel tracking for Nordic WooCommerce shops: PostNord, Bring, DHL, Budbee, Instabox and more.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Author:            Nordic Parcel Tracking contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nordic-parcel-tracking-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package NordicParcelTracking
 */

defined( 'ABSPATH' ) || exit;

define( 'NORDICPT_VERSION', '1.0.0' );
define( 'NORDICPT_PLUGIN_FILE', __FILE__ );
define( 'NORDICPT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/*
 * Minimal PSR-4 autoloader so the distributed plugin does not need Composer's vendor/ directory.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'NordicParcelTracking\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = NORDICPT_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NORDICPT_PLUGIN_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( \NordicParcelTracking\Plugin::class, 'boot' ) );
