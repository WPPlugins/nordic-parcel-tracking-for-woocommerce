<?php
/**
 * [nordicpt_track] – public "track my order" form.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Frontend;

use NordicParcelTracking\OrderTracking;
use NordicParcelTracking\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * PRIVACY RULES (most important part of the plugin):
 * - Tracking is shown only when order number AND billing email both match
 *   (email trimmed and case-insensitive).
 * - "Order not found" and "wrong email" produce byte-identical HTML: the response never
 *   echoes the submitted values back and never reveals that an order exists.
 * - Max 5 attempts per IP per 10 minutes.
 * - Nonce-protected form; all output escaped.
 */
final class TrackShortcode {

	public const TAG          = 'nordicpt_track';
	public const NONCE_ACTION = 'nordicpt_track_lookup';
	public const NONCE_FIELD  = 'nordicpt_track_nonce';
	public const FIELD_ORDER  = 'nordicpt_order_number';
	public const FIELD_EMAIL  = 'nordicpt_email';
	public const FIELD_SUBMIT = 'nordicpt_track_submit';

	/**
	 * Hook registration.
	 */
	public static function register_hooks(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Unused.
	 */
	public static function render( mixed $atts = array() ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- shortcode signature.
		if ( ! isset( $_POST[ self::FIELD_SUBMIT ] ) ) {
			return self::form();
		}

		// 1. Rate limit first: every submission counts, valid or not.
		$limiter = new RateLimiter( 'track', 5, 10 * MINUTE_IN_SECONDS );
		if ( ! $limiter->attempt( RateLimiter::client_ip() ) ) {
			return self::form( self::notice( __( 'Too many attempts. Please wait a few minutes and try again.', 'nordic-parcel-tracking-for-woocommerce' ) ) );
		}

		// 2. Nonce.
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return self::form( self::notice( __( 'Your session has expired. Please reload the page and try again.', 'nordic-parcel-tracking-for-woocommerce' ) ) );
		}

		// 3. Lookup.
		$order_number = isset( $_POST[ self::FIELD_ORDER ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_ORDER ] ) ) : '';
		$email        = isset( $_POST[ self::FIELD_EMAIL ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_EMAIL ] ) ) : '';
		$order        = self::find_order( $order_number, $email );

		if ( null === $order ) {
			// Same message, same markup, no echoed input – whether the order is missing or the email is wrong.
			return self::form( self::notice( self::generic_failure_message() ) );
		}

		$items = OrderTracking::get_items( $order );
		$body  = '<div class="nordicpt-track-result">';
		/* translators: %s: order number. */
		$body .= '<p>' . esc_html( sprintf( __( 'Order %s', 'nordic-parcel-tracking-for-woocommerce' ), $order->get_order_number() ) ) . '</p>';
		$body .= array() === $items
			? '<p>' . esc_html__( 'Your order has no tracking number yet. You will receive an email when it ships.', 'nordic-parcel-tracking-for-woocommerce' ) . '</p>'
			: Renderer::html( $items );
		$body .= '</div>';
		return self::form() . $body;
	}

	/**
	 * The one message for every failed lookup.
	 */
	public static function generic_failure_message(): string {
		return __( 'We could not find an order matching those details. Please check the order number and email address.', 'nordic-parcel-tracking-for-woocommerce' );
	}

	/**
	 * Find an order only if BOTH order number and billing email match.
	 *
	 * @param string $order_number Order number as typed (may start with #).
	 * @param string $email        Billing email as typed.
	 */
	public static function find_order( string $order_number, string $email ): ?\WC_Order {
		$order_number = ltrim( trim( $order_number ), '#' );
		$email        = strtolower( trim( $email ) );
		if ( '' === $order_number || '' === $email || strlen( $order_number ) > 40 || strlen( $email ) > 254 ) {
			return null;
		}

		$order = ctype_digit( $order_number ) ? wc_get_order( (int) $order_number ) : false;

		/**
		 * Resolve a customer-facing order number to an order (for sequential-order-number plugins).
		 * Return a WC_Order or null. The billing email is still checked afterwards.
		 *
		 * @param \WC_Order|null $order        Order found by ID, or null.
		 * @param string         $order_number Submitted order number.
		 */
		$order = apply_filters( 'nordicpt_lookup_order', $order instanceof \WC_Order ? $order : null, $order_number );

		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return null;
		}
		// Custom order numbers: the number shown to the customer must match too.
		if ( (string) $order->get_order_number() !== $order_number && (string) $order->get_id() !== $order_number ) {
			return null;
		}
		$billing = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( '' === $billing || ! hash_equals( $billing, $email ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * The form. Never pre-filled, so failure responses cannot differ by input.
	 *
	 * @param string $notice Already-escaped notice HTML.
	 */
	private static function form( string $notice = '' ): string {
		$html  = '<div class="nordicpt-track">';
		$html .= $notice;
		$html .= '<form method="post" class="nordicpt-track-form">';
		$html .= wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false, false );
		$html .= '<p><label for="nordicpt-order-number">' . esc_html__( 'Order number', 'nordic-parcel-tracking-for-woocommerce' ) . '</label><br />';
		$html .= '<input type="text" id="nordicpt-order-number" name="' . esc_attr( self::FIELD_ORDER ) . '" required maxlength="40" inputmode="numeric" autocomplete="off" /></p>';
		$html .= '<p><label for="nordicpt-email">' . esc_html__( 'Billing email', 'nordic-parcel-tracking-for-woocommerce' ) . '</label><br />';
		$html .= '<input type="email" id="nordicpt-email" name="' . esc_attr( self::FIELD_EMAIL ) . '" required maxlength="254" autocomplete="email" /></p>';
		$html .= '<p><button type="submit" name="' . esc_attr( self::FIELD_SUBMIT ) . '" value="1">' . esc_html__( 'Track order', 'nordic-parcel-tracking-for-woocommerce' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * Notice markup.
	 *
	 * @param string $message Plain-text message.
	 */
	private static function notice( string $message ): string {
		return '<p class="nordicpt-track-notice" role="alert">' . esc_html( $message ) . '</p>';
	}
}
