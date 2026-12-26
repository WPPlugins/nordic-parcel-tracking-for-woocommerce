<?php
/**
 * Builds public tracking-page URLs.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP. Every template is HTTPS and the tracking number is always rawurlencode()d,
 * so user input can never change the host or path of the link.
 *
 * Status of each URL (checked December 2026):
 * - PostNord:   https://tracking.postnord.com/se/?id=   – responds 200 (JS app); content not machine-verifiable.
 * - Bring:      https://tracking.bring.com/?q=          – host named as the public tracking website in
 *               https://developer.bring.com/api/tracking/ ; the "q" parameter mirrors the documented API.
 *               UNVERIFIED path – check by hand.
 * - DHL (both): https://www.dhl.com/se-en/home/tracking.html?tracking-id= – DHL's unified tracking page.
 *               dhl.com timed out for automated fetches. UNVERIFIED – check by hand.
 * - DB Schenker/DSV: documented at https://www.dsv.com/sv-se/digitala-losningar/dsv-api/api-sverige
 * - Budbee:     https://tracking.budbee.com/<id>        – responds 200 (JS app). UNVERIFIED path.
 * - Instabox:   https://track.instabox.com/<id>         – track.instabox.io 301-redirects here. UNVERIFIED path.
 * - Airmee, Early Bird: no public tracking page found (they send links by SMS) => null.
 *
 * Shop owners can override any URL with the `nordicpt_tracking_url` WordPress filter.
 */
final class TrackingUrlBuilder {

	/**
	 * Carrier slug => sprintf template with exactly one %s for the encoded tracking number.
	 *
	 * @var array<string, string>
	 */
	private const TEMPLATES = array(
		'postnord'    => 'https://tracking.postnord.com/se/?id=%s',
		'bring'       => 'https://tracking.bring.com/?q=%s',
		'dhl_express' => 'https://www.dhl.com/se-en/home/tracking.html?tracking-id=%s&submit=1',
		'dhl_freight' => 'https://www.dhl.com/se-en/home/tracking.html?tracking-id=%s&submit=1',
		'db_schenker' => 'https://www.dsv.com/mydsv/tracking-public/?refNumber=%s&language_region=sv-SE',
		'budbee'      => 'https://tracking.budbee.com/%s',
		'instabox'    => 'https://track.instabox.com/%s',
	);

	/**
	 * Build the public tracking URL, or null when the carrier has no public page or input is empty.
	 *
	 * @param Carrier $carrier         Carrier.
	 * @param string  $tracking_number Raw or normalised tracking number.
	 */
	public static function build( Carrier $carrier, string $tracking_number ): ?string {
		$n = CarrierDetector::normalize( $tracking_number );
		if ( '' === $n || strlen( $n ) > CarrierDetector::MAX_LENGTH ) {
			return null;
		}
		$template = self::TEMPLATES[ $carrier->value ] ?? null;
		if ( null === $template ) {
			return null;
		}
		return sprintf( $template, rawurlencode( $n ) );
	}
}
