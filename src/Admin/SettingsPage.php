<?php
/**
 * WooCommerce > Settings > Nordic Parcel Tracking.
 *
 * @package NordicParcelTracking
 */

namespace NordicParcelTracking\Admin;

use NordicParcelTracking\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab built on WooCommerce's settings API (saving, sanitising and nonces are handled by
 * WC_Admin_Settings). Contains no remote content of any kind.
 */
final class SettingsPage extends \WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'nordicpt';
		$this->label = __( 'Nordic Parcel Tracking', 'nordic-parcel-tracking-for-woocommerce' );
		parent::__construct();
	}

	/**
	 * Fields for the default section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_default_section() {
		return array(
			array(
				'title' => __( 'Customer emails', 'nordic-parcel-tracking-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'nordicpt_emails',
			),
			array(
				'title'    => __( 'Show tracking in', 'nordic-parcel-tracking-for-woocommerce' ),
				'desc'     => __( 'Customer emails that include the tracking block.', 'nordic-parcel-tracking-for-woocommerce' ),
				'id'       => Settings::OPTION_EMAIL_IDS,
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'options'  => self::customer_email_options(),
				'default'  => Settings::DEFAULT_EMAIL_IDS,
				'desc_tip' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'nordicpt_emails',
			),
			array(
				'title' => __( 'Live status from PostNord (optional)', 'nordic-parcel-tracking-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'When enabled, the tracking number of PostNord parcels and your API key are sent to PostNord (api2.postnord.com) when a customer views tracking, to show a short status such as "Ready for pickup". Results are cached for 30 minutes. Off by default.', 'nordic-parcel-tracking-for-woocommerce' ),
				'id'    => 'nordicpt_live',
			),
			array(
				'title'   => __( 'Enable live status', 'nordic-parcel-tracking-for-woocommerce' ),
				'desc'    => __( 'Allow requests to the PostNord API', 'nordic-parcel-tracking-for-woocommerce' ),
				'id'      => Settings::OPTION_LIVE_STATUS,
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'             => __( 'PostNord API key', 'nordic-parcel-tracking-for-woocommerce' ),
				'desc'              => __( 'Create a key at developer.postnord.com.', 'nordic-parcel-tracking-for-woocommerce' ),
				'id'                => Settings::OPTION_API_KEY,
				'type'              => 'password',
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'nordicpt_live',
			),
		);
	}

	/**
	 * Customer-facing WooCommerce emails: id => title.
	 *
	 * @return array<string, string>
	 */
	public static function customer_email_options(): array {
		$options = array();
		if ( ! function_exists( 'WC' ) ) {
			return $options;
		}
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof \WC_Email && $email->is_customer_email() ) {
				$options[ $email->id ] = $email->get_title();
			}
		}
		return $options;
	}
}
