<?php
/**
 * Tracking in customer emails and on My Account > View order.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Frontend;

use NordicParcelTracking\OrderTracking;
use NordicParcelTracking\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into WooCommerce templates.
 */
final class CustomerDisplay {

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		add_action( 'woocommerce_email_order_meta', array( self::class, 'email' ), 15, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ), 10, 1 );
	}

	/**
	 * Email block (HTML or plain text). Only for the configured customer email IDs.
	 *
	 * @param \WC_Order|mixed $order         Order.
	 * @param bool|mixed      $sent_to_admin Whether the email goes to the shop admin.
	 * @param bool|mixed      $plain_text    Plain-text email.
	 * @param \WC_Email|mixed $email         Email object.
	 */
	public static function email( mixed $order, mixed $sent_to_admin = false, mixed $plain_text = false, mixed $email = null ): void {
		if ( ! $order instanceof \WC_Order || ! $email instanceof \WC_Email ) {
			return;
		}
		if ( ! in_array( $email->id, Settings::email_ids(), true ) ) {
			return;
		}
		$items = OrderTracking::get_items( $order );
		if ( $plain_text ) {
			echo Renderer::plain( $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, every part cleaned in Renderer::plain().
		} else {
			echo Renderer::html( $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped in Renderer::html().
		}
	}

	/**
	 * My Account > View order (WooCommerce already restricts this page to the order owner).
	 *
	 * @param \WC_Order|mixed $order Order.
	 */
	public static function order_details( mixed $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		echo Renderer::html( OrderTracking::get_items( $order ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped in Renderer::html().
	}
}
