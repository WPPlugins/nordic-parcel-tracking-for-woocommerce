<?php
/**
 * UPU S10 item identifier parsing and check-digit validation.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * UPU S10 identifier: 2 letters (service indicator) + 8-digit serial + 1 check digit
 * + 2-letter ISO 3166-1 country code of the issuing postal operator, e.g. RR473124829GB.
 *
 * Source: UPU standard S10, section 5.4 (check digit):
 * https://www.upu.int/UPU/media/upu/files/postalSolutions/programmesAndServices/standards/S10-12.pdf
 * Summary with worked example: https://en.wikipedia.org/wiki/S10_(UPU_standard)
 */
final class S10 {

	/**
	 * Weights applied to the 8 serial digits, left to right.
	 */
	private const WEIGHTS = array( 8, 6, 4, 2, 3, 5, 9, 7 );

	/**
	 * Parse a normalised (uppercase, no separators) identifier.
	 *
	 * @param string $id Normalised identifier.
	 * @return array{service: string, serial: string, check: int, country: string}|null Null when not a valid S10.
	 */
	public static function parse( string $id ): ?array {
		if ( 1 !== preg_match( '/^([A-Z]{2})([0-9]{8})([0-9])([A-Z]{2})$/D', $id, $m ) ) {
			return null;
		}
		$check = (int) $m[3];
		if ( self::check_digit( $m[2] ) !== $check ) {
			return null;
		}
		return array(
			'service' => $m[1],
			'serial'  => $m[2],
			'check'   => $check,
			'country' => $m[4],
		);
	}

	/**
	 * Compute the S10 check digit for an 8-digit serial number.
	 *
	 * @param string $serial Exactly 8 digits.
	 * @throws \InvalidArgumentException When $serial is not 8 digits.
	 */
	public static function check_digit( string $serial ): int {
		if ( 1 !== preg_match( '/^[0-9]{8}$/D', $serial ) ) {
			throw new \InvalidArgumentException( 'Serial must be exactly 8 digits.' );
		}
		$sum = 0;
		foreach ( self::WEIGHTS as $i => $weight ) {
			$sum += (int) $serial[ $i ] * $weight;
		}
		$check = 11 - ( $sum % 11 );
		if ( 10 === $check ) {
			return 0;
		}
		if ( 11 === $check ) {
			return 5;
		}
		return $check;
	}
}
