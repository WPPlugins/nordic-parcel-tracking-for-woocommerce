<?php
/**
 * One tracking number on an order.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object (like a Java record). The constructor does NOT validate: an item can
 * come from foreign data (Advanced Shipment Tracking meta), so every renderer must escape it.
 */
final class TrackingItem {

	public const SOURCE_NORDICPT = 'nordicpt';
	public const SOURCE_AST      = 'ast';

	/**
	 * Constructor.
	 *
	 * @param string      $number       Tracking number as it should be shown.
	 * @param Carrier     $carrier      Carrier.
	 * @param bool        $manual       True when the shop owner chose the carrier (not auto-detected).
	 * @param string      $source       SOURCE_NORDICPT (ours, editable) or SOURCE_AST (read-only).
	 * @param string|null $url_override HTTPS tracking link supplied by another plugin, if any.
	 */
	public function __construct(
		public readonly string $number,
		public readonly Carrier $carrier,
		public readonly bool $manual = false,
		public readonly string $source = self::SOURCE_NORDICPT,
		public readonly ?string $url_override = null,
	) {}

	/**
	 * Create an item from user input. Returns null for empty or malformed numbers.
	 *
	 * @param string $raw_number   Raw tracking number.
	 * @param string $carrier_slug Carrier slug, or 'auto' / '' to auto-detect.
	 */
	public static function from_input( string $raw_number, string $carrier_slug = 'auto' ): ?self {
		$number = CarrierDetector::normalize( $raw_number );
		if ( ! CarrierDetector::is_well_formed( $number ) ) {
			return null;
		}
		$chosen = Carrier::from_slug( $carrier_slug );
		if ( Carrier::UNKNOWN === $chosen ) {
			return new self( $number, CarrierDetector::detect( $number ), false );
		}
		return new self( $number, $chosen, true );
	}

	/**
	 * Rebuild from stored order meta (our own format). Re-validates: stored data is not trusted.
	 *
	 * @param mixed $data Array from meta.
	 */
	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! isset( $data['number'] ) || ! is_string( $data['number'] ) ) {
			return null;
		}
		$number = CarrierDetector::normalize( $data['number'] );
		if ( ! CarrierDetector::is_well_formed( $number ) ) {
			return null;
		}
		return new self(
			$number,
			Carrier::from_slug( $data['carrier'] ?? null ),
			! empty( $data['manual'] )
		);
	}

	/**
	 * Storage format.
	 *
	 * @return array{number: string, carrier: string, manual: bool}
	 */
	public function to_array(): array {
		return array(
			'number'  => $this->number,
			'carrier' => $this->carrier->value,
			'manual'  => $this->manual,
		);
	}

	/**
	 * Public tracking URL (HTTPS) or null.
	 */
	public function url(): ?string {
		if ( null !== $this->url_override && Carrier::UNKNOWN === $this->carrier ) {
			return $this->url_override;
		}
		return TrackingUrlBuilder::build( $this->carrier, $this->number );
	}
}
