<?php
/**
 * Parsed, sanitised PostNord shipment status.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\PostNord;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP. Built from a HOSTILE API response: only allow-listed status codes survive, free text
 * is reduced to short plain text, and no URL from the response is ever kept.
 *
 * Response shape (Track & Trace v5, findByIdentifier):
 *   TrackingInformationResponse.shipments[].status                (enum)
 *   TrackingInformationResponse.shipments[].deliveryPoint.name / .displayName
 *   TrackingInformationResponse.shipments[].returnDate             (see COLLECT-BY note)
 *   TrackingInformationResponse.shipments[].items[].status / .returnDate
 *
 * Official API page: https://developer.postnord.com/apis/details?systemName=shipment-v5-trackandtrace-shipmentinformation
 * UNCERTAINTY: that portal is rendered with JavaScript and its schema could not be read
 * automatically (Dec 2026). The field names and status enum above were taken from the
 * unofficial Go client https://pkg.go.dev/github.com/osm/postnord (types.go), which mirrors
 * the v5 schema. Verify them against the official OAS spec before relying on them.
 *
 * COLLECT-BY note: no field is literally called "collect by". `returnDate` (the date an
 * uncollected parcel is returned to the sender) is used as the collect-by date. UNVERIFIED.
 */
final class ShipmentStatus {

	/**
	 * Status codes we understand (shipment- and item-level enums from the v5 schema).
	 */
	public const KNOWN_STATUSES = array(
		'CREATED',
		'INFORMED',
		'EN_ROUTE',
		'AVAILABLE_FOR_DELIVERY',
		'AVAILABLE_FOR_DELIVERY_PAR_LOC',
		'DELAYED',
		'EXPECTED_DELAY',
		'DELIVERED',
		'DELIVERY_IMPOSSIBLE',
		'DELIVERY_REFUSED',
		'RETURNED',
		'STOPPED',
		'OTHER',
		'SPLIT',
	);

	/**
	 * Constructor.
	 *
	 * @param string   $status        One of KNOWN_STATUSES.
	 * @param string   $service_point Plain-text service point name ('' if none).
	 * @param int|null $collect_by    Unix timestamp (UTC midnight) of the collect-by date, or null.
	 */
	public function __construct(
		public readonly string $status,
		public readonly string $service_point = '',
		public readonly ?int $collect_by = null,
	) {}

	/**
	 * Parse a decoded JSON response. Returns null if no usable shipment is present.
	 *
	 * @param mixed $data json_decode( $body, true ) result.
	 */
	public static function from_response( mixed $data ): ?self {
		$shipment = $data['TrackingInformationResponse']['shipments'][0] ?? null;
		if ( ! is_array( $shipment ) ) {
			return null;
		}
		$item = ( isset( $shipment['items'][0] ) && is_array( $shipment['items'][0] ) ) ? $shipment['items'][0] : array();

		$status = self::status_code( $shipment['status'] ?? null );
		if ( null === $status || 'SPLIT' === $status || 'OTHER' === $status ) {
			$status = self::status_code( $item['status'] ?? null ) ?? $status;
		}
		if ( null === $status ) {
			return null;
		}

		$point = '';
		if ( isset( $shipment['deliveryPoint'] ) && is_array( $shipment['deliveryPoint'] ) ) {
			$point = self::plain_text( $shipment['deliveryPoint']['displayName'] ?? null );
			if ( '' === $point ) {
				$point = self::plain_text( $shipment['deliveryPoint']['name'] ?? null );
			}
		}

		$collect_by = self::date( $shipment['returnDate'] ?? null ) ?? self::date( $item['returnDate'] ?? null );

		return new self( $status, $point, $collect_by );
	}

	/**
	 * Whether the parcel is waiting at a pickup point.
	 */
	public function is_ready_for_pickup(): bool {
		return in_array( $this->status, array( 'AVAILABLE_FOR_DELIVERY', 'AVAILABLE_FOR_DELIVERY_PAR_LOC' ), true );
	}

	/**
	 * Allow-listed status code or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function status_code( mixed $value ): ?string {
		return ( is_string( $value ) && in_array( $value, self::KNOWN_STATUSES, true ) ) ? $value : null;
	}

	/**
	 * Hostile string -> short plain text: no tags, no control chars, no URLs-as-links, max 100 chars.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function plain_text( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		// Remove <script>/<style> blocks with their content, then any other tag.
		$text = preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $value ) ?? '';
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure PHP class (no WordPress).
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ?? '';
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? '' );
		if ( 1 !== preg_match( '//u', $text ) ) {
			return '';
			// Invalid UTF-8.
		}
		return mb_substr( $text, 0, 100 );
	}

	/**
	 * Parse "YYYY-MM-DD" or "YYYY-MM-DDThh:mm:ss..." into a UTC-midnight timestamp.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function date( mixed $value ): ?int {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:$|T)/', $value, $m ) ) {
			return null;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
