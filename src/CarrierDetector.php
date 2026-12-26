<?php
/**
 * Detects the carrier from a tracking number.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP, no WordPress. Conservative by design: a wrong carrier sends the customer to the
 * wrong tracking page, which is worse than asking the shop owner to pick the carrier once.
 * So only formats that are publicly documented AND cannot collide with another supported
 * carrier are detected. Everything else returns Carrier::UNKNOWN (manual override in admin).
 *
 * Research notes (December 2026) – why some carriers have no rule:
 *
 * - DHL Express: DHL documents a 10-digit waybill number and prefixes such as JJD00/JJD01
 *   (https://www.dhl.com/se-en/home/tracking/id-labels.html). But DSV/DB Schenker Sweden also
 *   uses a 10-digit shipment ID (https://www.dsv.com/sv-se/digitala-losningar/dsv-api/api-sverige),
 *   and DHL lists JJD for DHL Parcel too. Overlap => UNKNOWN. A 10-digit number whose mod-7
 *   check digit fits is only offered to the shop owner as a suggestion: see suggest().
 * - DB Schenker (now DSV): 10-digit shipment ID (collides with DHL Express) or 18-digit package ID
 *   (same shape as a GS1 SSCC used by many carriers, incl. Bring and PostNord). Overlap => UNKNOWN.
 * - DHL Freight Sweden: official FAQ could not be retrieved; no format verified => UNKNOWN.
 * - Bring domestic numeric IDs: Bring's API docs only say IDs are "usually all digits"
 *   (https://developer.bring.com/api/tracking/). No published pattern => UNKNOWN.
 * - Budbee, Instabox, Airmee, Early Bird: no public format documentation found => UNKNOWN.
 */
final class CarrierDetector {

	/**
	 * Longest identifier we accept. Real IDs are at most ~35 chars (SSCC with AI prefix is 20).
	 */
	public const MAX_LENGTH = 40;

	/**
	 * Trim, remove whitespace (incl. Unicode spaces) and dashes, uppercase.
	 *
	 * @param string $tracking_number Raw input.
	 */
	public static function normalize( string $tracking_number ): string {
		// \s with /u covers NBSP etc; \x{2010}-\x{2015} are Unicode hyphens/dashes.
		$clean = preg_replace( '/[\s\-\x{2010}-\x{2015}]+/u', '', $tracking_number );
		// preg_replace() returns null on invalid UTF-8: treat as empty.
		if ( null === $clean ) {
			return '';
		}
		return strtoupper( $clean );
	}

	/**
	 * Whether a normalised value is a syntactically acceptable tracking number
	 * (A–Z, 0–9 only, 1..MAX_LENGTH chars).
	 *
	 * @param string $normalized Output of normalize().
	 */
	public static function is_well_formed( string $normalized ): bool {
		return '' !== $normalized
			&& strlen( $normalized ) <= self::MAX_LENGTH
			&& 1 === preg_match( '/^[A-Z0-9]+$/D', $normalized );
	}

	/**
	 * Detect the carrier.
	 *
	 * @param string $tracking_number Raw tracking number.
	 */
	public static function detect( string $tracking_number ): Carrier {
		$n = self::normalize( $tracking_number );
		if ( ! self::is_well_formed( $n ) ) {
			return Carrier::UNKNOWN;
		}

		// Rule 1: UPU S10 international identifier with a valid check digit.
		// The last two letters are the ISO country of the issuing designated postal operator.
		// Source: https://www.upu.int/UPU/media/upu/files/postalSolutions/programmesAndServices/standards/S10-12.pdf
		// SE (Sweden) and DK (Denmark): designated operator is PostNord (PostNord Sverige / PostNord Danmark).
		// NO (Norway): designated operator is Posten Norge, whose parcel brand and tracking is Bring.
		// Any other country (FI = Posti, etc.) is not a supported carrier => UNKNOWN.
		$s10 = S10::parse( $n );
		if ( null !== $s10 ) {
			return match ( $s10['country'] ) {
				'SE', 'DK' => Carrier::POSTNORD,
				'NO'       => Carrier::BRING,
				default    => Carrier::UNKNOWN,
			};
		}

		return Carrier::UNKNOWN;
	}

	/**
	 * Admin-only hint for a number that detect() leaves UNKNOWN. NEVER stored and NEVER shown to
	 * customers: the admin box pre-selects it as "Suggested: … – please confirm", and the stored
	 * carrier stays UNKNOWN until the shop owner explicitly picks the real carrier.
	 *
	 * DHL Express: 10 digits where (first 9 digits as an integer) mod 7 == last digit.
	 * Status of that rule (researched December 2026): DHL's own pages only document "10 digits"
	 * (https://www.dhl.com/se-en/home/tracking/id-labels.html) and give no check digit. The mod-7
	 * rule comes from third-party sources only, e.g. https://parceldetect.com/faq/dhl-tracking-number-format
	 * and https://waybilllookup.com/dhl-waybill-format-validator/ ; it mirrors the IATA air waybill
	 * check (unweighted mod 7 of the serial), see
	 * https://www.abf.gov.au/help-and-support/ics/integrated-cargo-system-(ics)/software-developers/reference-materials/check-digital-algorithms/airway-bill-check-digit-formula
	 *
	 * Why only a suggestion – known collision: DSV / DB Schenker Sweden also uses 10-character
	 * shipment IDs (https://dbschenker.com/resource/blob/1558700/8732b938a5fc66c32a5f83ca22c17162/printcode-api-data.pdf)
	 * with no published check digit. About 1 in 10 random 10-digit numbers pass a mod-7 check by
	 * chance, so some Schenker/DSV numbers WILL look like DHL Express. Detecting automatically would
	 * send those customers to the wrong tracking page.
	 *
	 * @param string $tracking_number Raw tracking number.
	 * @return Carrier Suggested carrier, or UNKNOWN when there is no suggestion.
	 */
	public static function suggest( string $tracking_number ): Carrier {
		// Already detected by a reliable rule: nothing to suggest.
		if ( Carrier::UNKNOWN !== self::detect( $tracking_number ) ) {
			return Carrier::UNKNOWN;
		}
		$n = self::normalize( $tracking_number );
		if ( self::has_dhl_express_check_digit( $n ) ) {
			return Carrier::DHL_EXPRESS;
		}
		return Carrier::UNKNOWN;
	}

	/**
	 * Exactly 10 ASCII digits and (first 9 digits as an integer) mod 7 == last digit.
	 * Last digit 7, 8 or 9 can therefore never pass.
	 *
	 * @param string $normalized Output of normalize().
	 */
	public static function has_dhl_express_check_digit( string $normalized ): bool {
		if ( 1 !== preg_match( '/^[0-9]{10}$/D', $normalized ) ) {
			return false;
		}
		return ( (int) substr( $normalized, 0, 9 ) ) % 7 === (int) $normalized[9];
	}
}
