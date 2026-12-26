<?php
/**
 * Fixed-window rate limiter backed by transients.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Counts attempts per client IP. The IP is stored only as a salted hash.
 */
final class RateLimiter {

	/**
	 * Constructor.
	 *
	 * @param string $name           Limiter name (part of the transient key).
	 * @param int    $max_attempts   Attempts allowed per window.
	 * @param int    $window_seconds Window length.
	 */
	public function __construct(
		private readonly string $name = 'track',
		private readonly int $max_attempts = 5,
		private readonly int $window_seconds = 600,
	) {}

	/**
	 * Register one attempt. Returns false when the client is over the limit.
	 *
	 * @param string $client_id Usually the IP address.
	 */
	public function attempt( string $client_id ): bool {
		$key   = $this->key( $client_id );
		$now   = time();
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state['count'], $state['start'] ) || ( $now - (int) $state['start'] ) >= $this->window_seconds ) {
			$state = array(
				'count' => 0,
				'start' => $now,
			);
		}
		if ( (int) $state['count'] >= $this->max_attempts ) {
			return false;
		}
		$state['count'] = (int) $state['count'] + 1;
		$ttl            = max( 1, $this->window_seconds - ( $now - (int) $state['start'] ) );
		set_transient( $key, $state, $ttl );
		return true;
	}

	/**
	 * Transient key: short, salted hash so raw IPs are never stored.
	 *
	 * @param string $client_id Client identifier.
	 */
	private function key( string $client_id ): string {
		return 'nordicpt_rl_' . $this->name . '_' . substr( hash_hmac( 'sha256', $client_id, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Client IP from REMOTE_ADDR only. X-Forwarded-For is spoofable, so sites behind a trusted
	 * proxy/CDN should supply the real IP with the `nordicpt_client_ip` filter.
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the client IP used for rate limiting.
		 *
		 * @param string $ip IP from REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'nordicpt_client_ip', $ip );
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
	}
}
