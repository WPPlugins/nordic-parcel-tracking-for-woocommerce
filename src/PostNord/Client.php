<?php
/**
 * PostNord Track & Trace API client.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\PostNord;

use NordicParcelTracking\CarrierDetector;
use NordicParcelTracking\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches shipment status. Never throws, never blocks longer than TIMEOUT seconds, caches
 * results, and refuses anything that is not HTTPS.
 *
 * Endpoint: GET https://api2.postnord.com/rest/shipment/v5/trackandtrace/findByIdentifier.json
 *           ?apikey=<key>&id=<tracking id>&locale=<sv|en>
 * Docs: https://developer.postnord.com/apis/details?systemName=shipment-v5-trackandtrace-shipmentinformation
 * UNCERTAINTY: the portal page could not be read automatically; the path and the apikey/id/locale
 * query parameters were confirmed from the unofficial client
 * https://github.com/osm/postnord/blob/master/postnord.go . Verify before release.
 */
final class Client {

	public const ENDPOINT      = 'https://api2.postnord.com/rest/shipment/v5/trackandtrace/findByIdentifier.json';
	public const TIMEOUT       = 5;
	public const CACHE_TTL     = 30 * MINUTE_IN_SECONDS;
	public const ERROR_TTL     = 5 * MINUTE_IN_SECONDS;
	public const MAX_BODY_SIZE = 512 * KB_IN_BYTES;

	/**
	 * Get the status for a tracking number, or null on any problem.
	 *
	 * Zero HTTP requests unless the shop owner opted in AND set an API key.
	 *
	 * @param string $tracking_number Tracking number.
	 */
	public static function get_status( string $tracking_number ): ?ShipmentStatus {
		if ( ! Settings::live_status_enabled() ) {
			return null;
		}
		$api_key = Settings::api_key();
		$id      = CarrierDetector::normalize( $tracking_number );
		if ( '' === $api_key || ! CarrierDetector::is_well_formed( $id ) ) {
			return null;
		}

		$locale    = str_starts_with( determine_locale(), 'sv' ) ? 'sv' : 'en';
		$cache_key = 'nordicpt_pn_' . md5( $id . '|' . $locale );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return isset( $cached['status'] ) && is_string( $cached['status'] )
				? new ShipmentStatus( $cached['status'], (string) ( $cached['point'] ?? '' ), isset( $cached['collect_by'] ) ? (int) $cached['collect_by'] : null )
				: null;
			// Cached failure.
		}

		$status = self::fetch( $api_key, $id, $locale );
		if ( null === $status ) {
			set_transient( $cache_key, array( 'error' => true ), self::ERROR_TTL );
			return null;
		}
		set_transient(
			$cache_key,
			array(
				'status'     => $status->status,
				'point'      => $status->service_point,
				'collect_by' => $status->collect_by,
			),
			self::CACHE_TTL
		);
		return $status;
	}

	/**
	 * Perform the HTTP request.
	 *
	 * @param string $api_key API key.
	 * @param string $id      Normalised tracking number.
	 * @param string $locale  sv|en.
	 */
	private static function fetch( string $api_key, string $id, string $locale ): ?ShipmentStatus {
		/**
		 * Filter the PostNord endpoint (e.g. for a sandbox). Must be https:// or no request is made.
		 *
		 * @param string $endpoint Endpoint URL.
		 */
		$endpoint = (string) apply_filters( 'nordicpt_postnord_endpoint', self::ENDPOINT );
		if ( 'https' !== strtolower( (string) wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) ) {
			self::log( 'Refused non-HTTPS PostNord endpoint.' );
			return null;
		}

		$url = add_query_arg(
			array(
				'apikey' => rawurlencode( $api_key ),
				'id'     => rawurlencode( $id ),
				'locale' => $locale,
			),
			$endpoint
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				// A redirect could downgrade to http or leave PostNord.
												'reject_unsafe_urls' => true,
				'sslverify'           => true,
				'limit_response_size' => self::MAX_BODY_SIZE,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::log( 'PostNord request failed: ' . $response->get_error_code() );
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			self::log( 401 === $code || 403 === $code ? "PostNord rejected the API key (HTTP {$code})." : "PostNord returned HTTP {$code}." );
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true, 64 );
		if ( ! is_array( $data ) ) {
			self::log( 'PostNord returned malformed JSON.' );
			return null;
		}
		return ShipmentStatus::from_response( $data );
	}

	/**
	 * Log to WooCommerce > Status > Logs (never logs the API key or tracking number).
	 *
	 * @param string $message Message.
	 */
	private static function log( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $message, array( 'source' => 'nordic-parcel-tracking' ) );
		}
	}
}
