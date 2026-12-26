<?php
/**
 * Typed access to the plugin's options.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Like a Spring @ConfigurationProperties class: one place that knows option names and defaults.
 */
final class Settings {

	public const OPTION_LIVE_STATUS = 'nordicpt_live_status_enabled';
	public const OPTION_API_KEY     = 'nordicpt_postnord_api_key';
	public const OPTION_EMAIL_IDS   = 'nordicpt_email_ids';

	public const DEFAULT_EMAIL_IDS = array( 'customer_completed_order' );

	/**
	 * Every option this plugin owns (used by uninstall.php).
	 */
	public const ALL_OPTIONS = array(
		self::OPTION_LIVE_STATUS,
		self::OPTION_API_KEY,
		self::OPTION_EMAIL_IDS,
	);

	/**
	 * Whether external requests to PostNord are allowed. OFF unless the shop owner opts in.
	 */
	public static function live_status_enabled(): bool {
		return 'yes' === get_option( self::OPTION_LIVE_STATUS, 'no' );
	}

	/**
	 * PostNord API key ('' if not set).
	 */
	public static function api_key(): string {
		return self::sanitize_api_key( get_option( self::OPTION_API_KEY, '' ) );
	}

	/**
	 * API keys are opaque tokens: keep only URL-safe token characters, max 200.
	 *
	 * @param mixed $key Raw value.
	 */
	public static function sanitize_api_key( mixed $key ): string {
		if ( ! is_string( $key ) ) {
			return '';
		}
		$key = sanitize_text_field( $key );
		return substr( (string) preg_replace( '/[^A-Za-z0-9._~\-]/', '', $key ), 0, 200 );
	}

	/**
	 * WooCommerce email IDs that include the tracking block.
	 *
	 * @return list<string>
	 */
	public static function email_ids(): array {
		$ids = get_option( self::OPTION_EMAIL_IDS, self::DEFAULT_EMAIL_IDS );
		$ids = self::sanitize_email_ids( $ids );
		/**
		 * Filter which WooCommerce email IDs get the tracking block.
		 *
		 * @param list<string> $ids Email IDs, e.g. customer_completed_order.
		 */
		return self::sanitize_email_ids( apply_filters( 'nordicpt_email_ids', $ids ) );
	}

	/**
	 * Keep only plausible email IDs.
	 *
	 * @param mixed $ids Raw value.
	 * @return list<string>
	 */
	public static function sanitize_email_ids( mixed $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$clean = array();
		foreach ( $ids as $id ) {
			if ( is_string( $id ) && 1 === preg_match( '/^[a-z0-9_]{1,64}$/D', $id ) ) {
				$clean[] = $id;
			}
		}
		return array_values( array_unique( $clean ) );
	}
}
