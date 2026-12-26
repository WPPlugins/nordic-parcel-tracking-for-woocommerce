<?php
/**
 * Adds PostNord live status to the tracking block.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\PostNord;

use NordicParcelTracking\Carrier;
use NordicParcelTracking\Settings;
use NordicParcelTracking\TrackingItem;

defined( 'ABSPATH' ) || exit;

/**
 * Strategy plugged into the `nordicpt_tracking_status_line` filter. The text shown is OUR translated
 * wording chosen by an allow-listed status code; the only remote values shown are the service
 * point name (plain text, escaped by the renderer) and a date.
 */
final class LiveStatus {

	/**
	 * Max live lookups per page load, so a page never waits on many slow requests.
	 */
	public const MAX_LOOKUPS_PER_REQUEST = 5;

	/**
	 * Lookups done in this request.
	 *
	 * @var int
	 */
	private static int $lookups = 0;

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		add_filter( 'nordicpt_tracking_status_line', array( self::class, 'status_line' ), 10, 2 );
	}

	/**
	 * Filter callback.
	 *
	 * @param string|mixed $line Current line.
	 * @param mixed        $item Tracking item.
	 */
	public static function status_line( mixed $line, mixed $item ): string {
		$line = is_string( $line ) ? $line : '';
		if ( '' !== $line || ! $item instanceof TrackingItem || Carrier::POSTNORD !== $item->carrier ) {
			return $line;
		}
		if ( ! Settings::live_status_enabled() || self::$lookups >= self::MAX_LOOKUPS_PER_REQUEST ) {
			return $line;
		}
		++self::$lookups;
		try {
			$status = Client::get_status( $item->number );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement -- never break the page or the email.
			return $line;
		}
		return null === $status ? $line : self::describe( $status );
	}

	/**
	 * Plain-language description (translatable).
	 *
	 * @param ShipmentStatus $status Status.
	 */
	public static function describe( ShipmentStatus $status ): string {
		if ( $status->is_ready_for_pickup() ) {
			$date = null !== $status->collect_by ? wp_date( get_option( 'date_format', 'Y-m-d' ), $status->collect_by, new \DateTimeZone( 'UTC' ) ) : '';
			if ( '' !== $status->service_point && $date ) {
				/* translators: 1: service point name, 2: last day to collect the parcel. */
				return sprintf( __( 'Ready for pickup at %1$s, collect by %2$s', 'nordic-parcel-tracking-for-woocommerce' ), $status->service_point, $date );
			}
			if ( '' !== $status->service_point ) {
				/* translators: %s: service point name. */
				return sprintf( __( 'Ready for pickup at %s', 'nordic-parcel-tracking-for-woocommerce' ), $status->service_point );
			}
			if ( $date ) {
				/* translators: %s: last day to collect the parcel. */
				return sprintf( __( 'Ready for pickup, collect by %s', 'nordic-parcel-tracking-for-woocommerce' ), $date );
			}
			return __( 'Ready for pickup', 'nordic-parcel-tracking-for-woocommerce' );
		}
		return match ( $status->status ) {
			'CREATED', 'INFORMED'                     => __( 'The sender has registered the parcel', 'nordic-parcel-tracking-for-woocommerce' ),
			'EN_ROUTE'                                => __( 'On its way', 'nordic-parcel-tracking-for-woocommerce' ),
			'DELAYED', 'EXPECTED_DELAY'               => __( 'Delayed', 'nordic-parcel-tracking-for-woocommerce' ),
			'DELIVERED'                               => __( 'Delivered', 'nordic-parcel-tracking-for-woocommerce' ),
			'DELIVERY_IMPOSSIBLE', 'DELIVERY_REFUSED' => __( 'Delivery could not be completed', 'nordic-parcel-tracking-for-woocommerce' ),
			'RETURNED'                                => __( 'Returned to the sender', 'nordic-parcel-tracking-for-woocommerce' ),
			'STOPPED'                                 => __( 'Stopped – please contact the shop', 'nordic-parcel-tracking-for-woocommerce' ),
			default                                   => '',
		};
	}

	/**
	 * Reset the per-request counter (tests, long-running CLI jobs).
	 */
	public static function reset_request_budget(): void {
		self::$lookups = 0;
	}
}
