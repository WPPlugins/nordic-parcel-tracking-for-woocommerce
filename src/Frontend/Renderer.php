<?php
/**
 * Renders the customer-facing tracking block (HTML and plain text).
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Frontend;

use NordicParcelTracking\Carrier;
use NordicParcelTracking\OrderTracking;
use NordicParcelTracking\TrackingItem;

defined( 'ABSPATH' ) || exit;

/**
 * The single place where tracking data becomes output. Every value is escaped here, at output,
 * no matter where it came from (our meta, other plugins' meta, the PostNord API).
 */
final class Renderer {

	/**
	 * HTML block for emails, My Account and the shortcode.
	 *
	 * @param TrackingItem[] $items Items.
	 */
	public static function html( array $items ): string {
		$items = array_filter( $items, static fn ( $i ): bool => $i instanceof TrackingItem );
		if ( array() === $items ) {
			return '';
		}
		$out  = '<section class="nordicpt-tracking">';
		$out .= '<h2 class="nordicpt-tracking-title">' . esc_html( self::title( count( $items ) ) ) . '</h2>';
		$out .= '<ul class="nordicpt-tracking-list">';
		foreach ( $items as $item ) {
			$url  = self::url( $item );
			$out .= '<li class="nordicpt-tracking-item">';
			$out .= '<span class="nordicpt-carrier">' . esc_html( self::carrier_label( $item->carrier ) ) . '</span>: ';
			if ( null !== $url ) {
				$out .= '<a class="nordicpt-tracking-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item->number ) . '</a>';
			} else {
				$out .= '<span class="nordicpt-tracking-number">' . esc_html( $item->number ) . '</span>';
			}
			$status = self::status_line( $item );
			if ( '' !== $status ) {
				$out .= '<br /><span class="nordicpt-status">' . esc_html( $status ) . '</span>';
			}
			$out .= '</li>';
		}
		$out .= '</ul></section>';
		return $out;
	}

	/**
	 * Plain-text block for plain-text emails.
	 *
	 * @param TrackingItem[] $items Items.
	 */
	public static function plain( array $items ): string {
		$items = array_filter( $items, static fn ( $i ): bool => $i instanceof TrackingItem );
		if ( array() === $items ) {
			return '';
		}
		$lines = array( self::plain_clean( self::title( count( $items ) ) ) );
		foreach ( $items as $item ) {
			$line = self::plain_clean( self::carrier_label( $item->carrier ) ) . ': ' . self::plain_clean( $item->number );
			$url  = self::url( $item );
			if ( null !== $url ) {
				// URL on its own line: mailers wrap long lines, which would split "label - URL".
				$line .= "\n" . esc_url_raw( $url );
			}
			$status = self::status_line( $item );
			if ( '' !== $status ) {
				$line .= "\n  " . self::plain_clean( $status );
			}
			$lines[] = $line;
		}
		return "\n" . implode( "\n", $lines ) . "\n\n";
	}

	/**
	 * Final, validated HTTPS URL for an item (filterable), or null.
	 *
	 * @param TrackingItem $item Item.
	 */
	public static function url( TrackingItem $item ): ?string {
		/**
		 * Filter the public tracking URL of an item. Only absolute https:// URLs are accepted.
		 *
		 * @param string|null  $url  URL built by the plugin.
		 * @param TrackingItem $item Item.
		 */
		$url = apply_filters( 'nordicpt_tracking_url', $item->url(), $item );
		return is_string( $url ) ? OrderTracking::https_url_or_null( $url ) : null;
	}

	/**
	 * Optional live status (e.g. from PostNord) supplied via the `nordicpt_tracking_status_line` filter.
	 * Returned unescaped; callers escape.
	 *
	 * @param TrackingItem $item Item.
	 */
	public static function status_line( TrackingItem $item ): string {
		/**
		 * Filter a one-line status for a tracking item. Treated as plain text (never HTML).
		 *
		 * @param string       $line Status ('' for none).
		 * @param TrackingItem $item Item.
		 */
		$line = apply_filters( 'nordicpt_tracking_status_line', '', $item );
		return is_string( $line ) ? $line : '';
	}

	/**
	 * Translated carrier label.
	 *
	 * @param Carrier $carrier Carrier.
	 */
	public static function carrier_label( Carrier $carrier ): string {
		return Carrier::UNKNOWN === $carrier ? __( 'Tracking number', 'nordic-parcel-tracking-for-woocommerce' ) : $carrier->label();
	}

	/**
	 * Heading.
	 *
	 * @param int $count Number of parcels.
	 */
	private static function title( int $count ): string {
		return _n( 'Track your parcel', 'Track your parcels', $count, 'nordic-parcel-tracking-for-woocommerce' );
	}

	/**
	 * Plain text must not carry markup or control characters either.
	 *
	 * @param string $text Text.
	 */
	private static function plain_clean( string $text ): string {
		return sanitize_text_field( wp_strip_all_tags( $text ) );
	}
}
