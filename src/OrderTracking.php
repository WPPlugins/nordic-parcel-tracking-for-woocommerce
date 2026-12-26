<?php
/**
 * Reads and writes tracking numbers on WooCommerce orders.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Repository (Spring Data style) over order meta. Uses only the WooCommerce CRUD API, so it
 * works identically with HPOS (wc_orders_meta table) and legacy post storage (wp_postmeta).
 */
final class OrderTracking {

	public const META_KEY     = '_nordicpt_tracking_items';
	public const AST_META_KEY = '_wc_shipment_tracking_items';
	public const MAX_ITEMS    = 20;

	/**
	 * All tracking for an order: our own items first, then read-only AST items whose number we
	 * do not already have.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<TrackingItem>
	 */
	public static function get_items( \WC_Order $order ): array {
		$items = self::get_own_items( $order );
		$seen  = array();
		foreach ( $items as $item ) {
			$seen[ $item->number ] = true;
		}
		foreach ( self::get_ast_items( $order ) as $item ) {
			$key = CarrierDetector::normalize( $item->number );
			if ( ! isset( $seen[ $key ] ) ) {
				$items[]      = $item;
				$seen[ $key ] = true;
			}
		}
		/**
		 * Filter the tracking items shown for an order.
		 *
		 * @param list<TrackingItem> $items Items.
		 * @param \WC_Order          $order Order.
		 */
		$filtered = apply_filters( 'nordicpt_order_tracking_items', $items, $order );
		return is_array( $filtered )
			? array_values( array_filter( $filtered, static fn ( $i ): bool => $i instanceof TrackingItem ) )
			: $items;
	}

	/**
	 * Items saved by this plugin.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<TrackingItem>
	 */
	public static function get_own_items( \WC_Order $order ): array {
		$raw = $order->get_meta( self::META_KEY, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$items = array();
		foreach ( array_slice( $raw, 0, self::MAX_ITEMS ) as $row ) {
			$item = TrackingItem::from_array( $row );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * Read-only compatibility with the "Advanced Shipment Tracking" plugin family, which stores
	 * a list of arrays with keys tracking_number, tracking_provider, custom_tracking_provider,
	 * custom_tracking_link. That data is foreign: sanitise everything.
	 *
	 * @param \WC_Order $order Order.
	 * @return list<TrackingItem>
	 */
	public static function get_ast_items( \WC_Order $order ): array {
		$raw = $order->get_meta( self::AST_META_KEY, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$items = array();
		foreach ( array_slice( $raw, 0, self::MAX_ITEMS ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['tracking_number'] ) || ! is_scalar( $row['tracking_number'] ) ) {
				continue;
			}
			$number = trim( sanitize_text_field( (string) $row['tracking_number'] ) );
			if ( '' === $number || strlen( $number ) > 100 ) {
				continue;
			}
			$provider = '';
			foreach ( array( 'tracking_provider', 'custom_tracking_provider' ) as $key ) {
				if ( isset( $row[ $key ] ) && is_string( $row[ $key ] ) ) {
					$provider .= ' ' . $row[ $key ];
				}
			}
			$carrier = self::carrier_from_provider_name( $provider );
			if ( Carrier::UNKNOWN === $carrier ) {
				$carrier = CarrierDetector::detect( $number );
			}
			$link = null;
			if ( isset( $row['custom_tracking_link'] ) && is_string( $row['custom_tracking_link'] ) ) {
				$link = self::https_url_or_null( $row['custom_tracking_link'] );
			}
			$items[] = new TrackingItem( $number, $carrier, true, TrackingItem::SOURCE_AST, $link );
		}//end foreach
		return $items;
	}

	/**
	 * Replace this plugin's items on the order (WooCommerce CRUD, then save).
	 *
	 * @param \WC_Order      $order Order.
	 * @param TrackingItem[] $items Items (only SOURCE_NORDICPT items are stored).
	 */
	public static function save_items( \WC_Order $order, array $items ): void {
		$rows = array();
		foreach ( $items as $item ) {
			if ( $item instanceof TrackingItem && TrackingItem::SOURCE_NORDICPT === $item->source ) {
				$rows[ $item->number ] = $item->to_array();
			}
		}
		$rows = array_slice( array_values( $rows ), 0, self::MAX_ITEMS );
		if ( array() === $rows ) {
			$order->delete_meta_data( self::META_KEY );
		} else {
			$order->update_meta_data( self::META_KEY, $rows );
		}
		$order->save();
	}

	/**
	 * Add one tracking number. Returns the stored item, or null if the number is invalid.
	 *
	 * @param \WC_Order $order        Order.
	 * @param string    $raw_number   Tracking number.
	 * @param string    $carrier_slug Carrier slug or 'auto'.
	 */
	public static function add( \WC_Order $order, string $raw_number, string $carrier_slug = 'auto' ): ?TrackingItem {
		$item = TrackingItem::from_input( $raw_number, $carrier_slug );
		if ( null === $item ) {
			return null;
		}
		$items   = array_filter( self::get_own_items( $order ), static fn ( TrackingItem $i ): bool => $i->number !== $item->number );
		$items[] = $item;
		self::save_items( $order, array_values( $items ) );
		return $item;
	}

	/**
	 * Remove one of this plugin's tracking numbers. Returns true when something was removed.
	 *
	 * @param \WC_Order $order      Order.
	 * @param string    $raw_number Tracking number.
	 */
	public static function remove( \WC_Order $order, string $raw_number ): bool {
		$number = CarrierDetector::normalize( $raw_number );
		$before = self::get_own_items( $order );
		$after  = array_values( array_filter( $before, static fn ( TrackingItem $i ): bool => $i->number !== $number ) );
		if ( count( $after ) === count( $before ) ) {
			return false;
		}
		self::save_items( $order, $after );
		return true;
	}

	/**
	 * Map a provider name/slug from another plugin to our carrier (name based).
	 *
	 * @param string $provider Provider slug and/or display name.
	 */
	public static function carrier_from_provider_name( string $provider ): Carrier {
		$p   = preg_replace( '/[^a-z]/', '', strtolower( $provider ) ) ?? '';
		$map = array(
			'postnord'    => Carrier::POSTNORD,
			'budbee'      => Carrier::BUDBEE,
			'instabox'    => Carrier::INSTABOX,
			'bring'       => Carrier::BRING,
			'postennorge' => Carrier::BRING,
			'dhlexpress'  => Carrier::DHL_EXPRESS,
			'dhlfreight'  => Carrier::DHL_FREIGHT,
			'schenker'    => Carrier::DB_SCHENKER,
			'airmee'      => Carrier::AIRMEE,
			'earlybird'   => Carrier::EARLY_BIRD,
		);
		foreach ( $map as $needle => $carrier ) {
			if ( str_contains( $p, $needle ) ) {
				return $carrier;
			}
		}
		return Carrier::UNKNOWN;
	}

	/**
	 * Accept only absolute https:// URLs; everything else (http, javascript:, relative) is dropped.
	 *
	 * @param string $url Untrusted URL.
	 */
	public static function https_url_or_null( string $url ): ?string {
		$url = trim( $url );
		if ( '' === $url || ! str_starts_with( strtolower( $url ), 'https://' ) ) {
			return null;
		}
		$clean = esc_url_raw( $url, array( 'https' ) );
		$host  = '' !== $clean ? wp_parse_url( $clean, PHP_URL_HOST ) : null;
		return ( is_string( $host ) && '' !== $host ) ? $clean : null;
	}
}
