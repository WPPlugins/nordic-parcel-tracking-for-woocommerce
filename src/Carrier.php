<?php
/**
 * Supported carriers.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Carrier enum. The backing value is what gets stored in order meta, so never rename a value.
 */
enum Carrier: string {

	case POSTNORD    = 'postnord';
	case BUDBEE      = 'budbee';
	case INSTABOX    = 'instabox';
	case BRING       = 'bring';
	case DHL_EXPRESS = 'dhl_express';
	case DHL_FREIGHT = 'dhl_freight';
	case DB_SCHENKER = 'db_schenker';
	case AIRMEE      = 'airmee';
	case EARLY_BIRD  = 'early_bird';
	case UNKNOWN     = 'unknown';

	/**
	 * Brand name shown to customers. Brand names are not translated.
	 * UNKNOWN returns an empty string: the UI layer supplies a translated label.
	 */
	public function label(): string {
		// phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- false positive: enum method.
		return match ( $this ) {
			self::POSTNORD    => 'PostNord',
			self::BUDBEE      => 'Budbee',
			self::INSTABOX    => 'Instabox',
			self::BRING       => 'Bring',
			self::DHL_EXPRESS => 'DHL Express',
			self::DHL_FREIGHT => 'DHL Freight',
			self::DB_SCHENKER => 'DB Schenker (DSV)',
			self::AIRMEE      => 'Airmee',
			self::EARLY_BIRD  => 'Early Bird',
			self::UNKNOWN     => '',
		};
	}

	/**
	 * Safe lookup from a stored or submitted slug. Anything unrecognised becomes UNKNOWN.
	 *
	 * @param mixed $slug Raw value (may come from request or meta).
	 */
	public static function from_slug( mixed $slug ): self {
		if ( ! is_string( $slug ) ) {
			return self::UNKNOWN;
		}
		return self::tryFrom( $slug ) ?? self::UNKNOWN;
	}

	/**
	 * All real carriers (without UNKNOWN), e.g. for a select box.
	 *
	 * @return list<self>
	 */
	public static function known(): array {
		return array_values(
			array_filter( self::cases(), static fn ( self $c ): bool => self::UNKNOWN !== $c )
		);
	}
}
