<?php
/**
 * "Parcel tracking" box on the WooCommerce order edit screen.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use NordicParcelTracking\Carrier;
use NordicParcelTracking\CarrierDetector;
use NordicParcelTracking\OrderTracking;
use NordicParcelTracking\TrackingItem;

defined( 'ABSPATH' ) || exit;

/**
 * Works on both the HPOS order screen and the legacy shop_order post screen.
 */
final class OrderMetabox {

	public const NONCE_ACTION = 'nordicpt_save_tracking';
	public const NONCE_FIELD  = 'nordicpt_tracking_nonce';
	public const FIELD        = 'nordicpt_tracking';
	public const CAPABILITY   = 'edit_shop_orders';

	/**
	 * Dropdown value of the pre-selected "Suggested: … – please confirm" option. Saving it keeps
	 * the number on automatic detection (carrier UNKNOWN): only choosing the real carrier option
	 * confirms. So saving the order for another reason never confirms a suggestion by accident.
	 */
	public const SUGGESTED_VALUE = 'suggested';

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		// Fires on save for both HPOS and legacy storage.
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 50, 1 );
	}

	/**
	 * Screen ID of the order edit screen for the active storage.
	 */
	public static function screen_id(): string {
		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return wc_get_page_screen_id( 'shop-order' );
		}
		return 'shop_order';
	}

	/**
	 * Register the meta box.
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'nordicpt-tracking',
			__( 'Parcel tracking', 'nordic-parcel-tracking-for-woocommerce' ),
			array( self::class, 'render' ),
			self::screen_id(),
			'side',
			'default'
		);
	}

	/**
	 * Render the box.
	 *
	 * @param \WP_Post|\WC_Order|mixed $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function render( mixed $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order
			? $post_or_order
			: wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$own  = OrderTracking::get_own_items( $order );
		$rows = array_merge( $own, array( null ) );
		// Existing rows + one empty row to add a number.
		$field = self::FIELD;

		echo '<table class="nordicpt-tracking-table widefat striped"><tbody>';
		foreach ( $rows as $i => $item ) {
			$number   = $item instanceof TrackingItem ? $item->number : '';
			$selected = ( $item instanceof TrackingItem && $item->manual ) ? $item->carrier->value : 'auto';
			$suggest  = self::suggestion_for( $item );
			if ( Carrier::UNKNOWN !== $suggest ) {
				$selected = self::SUGGESTED_VALUE;
			}
			echo '<tr><td>';
			printf(
				'<label class="screen-reader-text" for="nordicpt-number-%1$d">%2$s</label><input type="text" id="nordicpt-number-%1$d" name="%3$s[%1$d][number]" value="%4$s" placeholder="%5$s" maxlength="60" style="width:100%%" autocomplete="off" />',
				(int) $i,
				esc_html__( 'Tracking number', 'nordic-parcel-tracking-for-woocommerce' ),
				esc_attr( $field ),
				esc_attr( $number ),
				esc_attr__( 'Add tracking number', 'nordic-parcel-tracking-for-woocommerce' )
			);
			printf(
				'<label class="screen-reader-text" for="nordicpt-carrier-%1$d">%2$s</label><select id="nordicpt-carrier-%1$d" name="%3$s[%1$d][carrier]" style="width:100%%"%4$s>',
				(int) $i,
				esc_html__( 'Carrier', 'nordic-parcel-tracking-for-woocommerce' ),
				esc_attr( $field ),
				Carrier::UNKNOWN !== $suggest ? ' aria-describedby="nordicpt-suggestion-' . (int) $i . '"' : ''
			);
			$detected_label = ( $item instanceof TrackingItem && ! $item->manual )
				/* translators: %s: carrier name, or "unknown". */
				? sprintf( __( 'Detect automatically (%s)', 'nordic-parcel-tracking-for-woocommerce' ), self::carrier_label( $item->carrier ) )
				: __( 'Detect automatically', 'nordic-parcel-tracking-for-woocommerce' );
			if ( Carrier::UNKNOWN !== $suggest ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( self::SUGGESTED_VALUE ),
					selected( $selected, self::SUGGESTED_VALUE, false ),
					/* translators: %s: carrier name, e.g. "DHL Express". */
					esc_html( sprintf( __( 'Suggested: %s – please confirm', 'nordic-parcel-tracking-for-woocommerce' ), $suggest->label() ) )
				);
			}
			printf( '<option value="auto"%s>%s</option>', selected( $selected, 'auto', false ), esc_html( $detected_label ) );
			foreach ( Carrier::known() as $carrier ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $carrier->value ),
					selected( $selected, $carrier->value, false ),
					esc_html( $carrier->label() )
				);
			}
			echo '</select>';
			// The side column is narrow and cuts off option labels, so spell the suggestion out.
			if ( Carrier::UNKNOWN !== $suggest ) {
				printf(
					'<p class="description nordicpt-suggestion" id="nordicpt-suggestion-%1$d">%2$s</p>',
					(int) $i,
					/* translators: %s: carrier name, e.g. "DHL Express". */
					esc_html( sprintf( __( 'Suggested carrier: %s – please confirm before customers can see it', 'nordic-parcel-tracking-for-woocommerce' ), $suggest->label() ) )
				);
			}
			if ( $item instanceof TrackingItem ) {
				printf(
					'<label><input type="checkbox" name="%1$s[%2$d][remove]" value="1" /> %3$s</label>',
					esc_attr( $field ),
					(int) $i,
					esc_html__( 'Remove', 'nordic-parcel-tracking-for-woocommerce' )
				);
			}
			echo '</td></tr>';
		}//end foreach
		echo '</tbody></table>';

		$ast = OrderTracking::get_ast_items( $order );
		if ( array() !== $ast ) {
			echo '<p><strong>' . esc_html__( 'From Advanced Shipment Tracking (read-only):', 'nordic-parcel-tracking-for-woocommerce' ) . '</strong></p><ul>';
			foreach ( $ast as $item ) {
				printf( '<li>%s – %s</li>', esc_html( self::carrier_label( $item->carrier ) ), esc_html( $item->number ) );
			}
			echo '</ul>';
		}
		echo '<p class="description">' . esc_html__( 'Saved together with the order. Leave the carrier on "Detect automatically" unless the detected carrier is wrong or unknown.', 'nordic-parcel-tracking-for-woocommerce' ) . '</p>';
	}

	/**
	 * Save handler. Returns true when tracking was saved (useful for tests).
	 *
	 * @param int|mixed $order_id Order ID.
	 */
	public static function save( mixed $order_id ): bool {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return false;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		// Each field is sanitised individually below.
		$rows = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] )
			? wp_unslash( $_POST[ self::FIELD ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: array();

		$items = array();
		foreach ( array_slice( $rows, 0, OrderTracking::MAX_ITEMS + 1 ) as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['remove'] ) ) {
				continue;
			}
			$number  = isset( $row['number'] ) && is_string( $row['number'] ) ? sanitize_text_field( $row['number'] ) : '';
			$carrier = isset( $row['carrier'] ) && is_string( $row['carrier'] ) ? sanitize_key( $row['carrier'] ) : 'auto';
			// An unconfirmed suggestion is never stored as the carrier.
			if ( self::SUGGESTED_VALUE === $carrier ) {
				$carrier = 'auto';
			}
			$item = TrackingItem::from_input( $number, $carrier );
			if ( null !== $item ) {
				$items[ $item->number ] = $item;
			}
		}
		OrderTracking::save_items( $order, array_values( $items ) );
		return true;
	}

	/**
	 * Carrier to suggest for an item that is still on automatic detection with an unknown carrier.
	 * UNKNOWN when there is nothing to suggest (no item, manual choice, or already detected).
	 *
	 * @param TrackingItem|null $item Item, or null for the empty "add" row.
	 */
	public static function suggestion_for( ?TrackingItem $item ): Carrier {
		if ( null === $item || $item->manual || Carrier::UNKNOWN !== $item->carrier ) {
			return Carrier::UNKNOWN;
		}
		return CarrierDetector::suggest( $item->number );
	}

	/**
	 * Translated label for a carrier.
	 *
	 * @param Carrier $carrier Carrier.
	 */
	public static function carrier_label( Carrier $carrier ): string {
		return Carrier::UNKNOWN === $carrier ? __( 'unknown carrier', 'nordic-parcel-tracking-for-woocommerce' ) : $carrier->label();
	}
}
