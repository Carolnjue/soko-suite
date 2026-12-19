<?php
/**
 * Business settings with defaults.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Settings {

	public static function defaults() {
		return array(
			'business'        => 'Dynamic Smart Systems',
			'tagline'         => 'Solar Solutions & IT Consultancy',
			'email'           => 'support@dynamicsmartsystems.com',
			'phone'           => '0712 936 685',
			'phone2'          => '0790 787 533',
			'whatsapp'        => '254712936685',
			'address'         => 'Genesis House, 1st Floor, Eastern Bypass, Utawala, P.O. Box 51225 – 00100, Nairobi, Kenya',
			'pickup_address'  => '',
			'hours'           => 'Monday to Saturday, 8:00 to 18:00',
			'kra_pin'         => '',
			'currency'        => 'KES',
			'vat_rate'        => 16,
			'vat_registered'  => 1,
			'prices_incl_vat' => 1,
			'prefix_quote'    => 'QUO-',
			'prefix_invoice'  => 'INV-',
			'prefix_receipt'  => 'RCT-',
			'prefix_po'       => 'PO-',
			'prefix_credit'   => 'CN-',
			'next_quote'      => 1001,
			'next_invoice'    => 1001,
			'next_receipt'    => 1001,
			'next_po'         => 101,
			'next_credit'     => 1001,
			'quote_valid'     => 7,
			'invoice_due'     => 3,
			'lock_date'       => '',
			'deposit_percent' => 60,
			'notify_email'    => 'dynamicsmartsystems@gmail.com',
			'invoice_note'    => 'Thank you for your business! Goods remain the property of Dynamic Smart Systems until paid in full.',
			'bank_details'    => '',
			'payment_terms'   => 'COD',
			'legal_name'      => 'Dynamic Smart Systems Ltd',
			'jc_signatory'    => 'James Gichinga',
			'jc_signatory_title' => 'Technical Director',
			'jc_signature'    => '',
			'company_stamp'   => '',
			'doc_address'     => "P.O. Box 51225-00100, Nairobi, Kenya\nGenesis House, 1st Floor, Eastern Bypass, Utawala",
			'website'         => 'dynamicsmartsystems.com',
			'acct_transport'  => '4020',
			'cheques_to'      => 'Dynamic Smart Systems Ltd',
			'crew'            => '',
			'cert_line'       => 'Dynamic Smart Systems Ltd operates under ISO-certified quality, environmental and occupational health & safety management systems.',
			'certifications'  => "ISO 9001:2015|Quality management\nISO 14001:2015|Environmental management\nISO 45001:2018|Occupational health and safety",
			'delivery'        => array(
				array( 'label' => 'Pick up in Nairobi', 'note' => 'Ready in 2 hours', 'fee' => 0 ),
				array( 'label' => 'Nairobi delivery', 'note' => 'Same or next day', 'fee' => 1500 ),
				array( 'label' => 'Countrywide courier', 'note' => '2 to 4 days', 'fee' => 3500 ),
			),
			'install_rate'    => 8,
			'expense_cats'    => array( 'Project materials and accessories', 'Casual labour', 'Accommodation (night out)', 'Equipment hire', 'Transport and fuel', 'Salaries and wages', 'Rent and utilities', 'Marketing', 'Tools and equipment', 'Licences and compliance', 'Subcontractors', 'Bank and M-Pesa charges', 'Office and admin', 'Other' ),
			'lead_stages'     => array( 'New', 'Contacted', 'Survey booked', 'Quoted', 'Won', 'Lost' ),
			'job_stages'      => array( 'Survey', 'Scheduled', 'Installing', 'Commissioned', 'Maintenance' ),
			'checklist'       => array( 'Site survey done', 'Materials picked from store', 'Panels mounted', 'Wiring and protection', 'Inverter and battery set up', 'System tested', 'Customer trained', 'Handover signed' ),
			'bank'            => array( 'name' => '', 'account_name' => '', 'account' => '', 'branch' => '', 'paybill' => '', 'paybill_account' => '', 'bank_code' => '', 'branch_code' => '', 'swift' => '' ),
			'bank_usd'        => array( 'name' => '', 'account_name' => '', 'account' => '', 'branch' => '', 'bank_code' => '', 'branch_code' => '', 'swift' => '' ),
			'usd_rate'        => 0,
			'warranty_tiers'  => array(
				array( 'upto' => 1, 'label' => '1 month' ),
				array( 'upto' => 5, 'label' => '3 months' ),
				array( 'upto' => 10, 'label' => '1 year' ),
				array( 'upto' => 0, 'label' => '2 years' ),
			),
			'training_intake' => array( 'text' => 'Next group starts January', 'until' => '2027-01-31' ),
			// Only these people may be named as "Prepared by" on quotations and invoices.
			'preparers'       => array(
				array( 'name' => 'James Gichinga', 'mobile' => '0720429976' ),
				array( 'name' => 'Ndegwa Jecinter', 'mobile' => '0790787533' ),
			),
			'live_channel'    => '',
			'margin_alert'    => 15,
			'lock_on'         => 0,
			'lock_minutes'    => 10,
			'service_months'  => 6,
			'partner_fee'     => 0,
			'acct_codes'      => array(),
			'mpesa'           => array(
				'env'       => 'sandbox',
				'type'      => 'paybill',
				'shortcode' => '',
				'till'      => '',
				'key'       => '',
				'secret'    => '',
				'passkey'   => '',
				'token'     => wp_generate_password( 24, false ),
				'stk'       => 1,
			),
			'smtp'            => array(
				'host'   => '',
				'port'   => 587,
				'secure' => 'tls',
				'user'   => '',
				'pass'   => '',
			),
			'etims'           => array(
				'mode'   => 'off',
				'env'    => 'sandbox',
				'pin'    => '',
				'branch' => '00',
				'serial' => '',
				'cmc'    => '',
			),
			'reports'         => array(
				'daily'    => array( 'on' => 1, 'to' => '' ),
				'weekly'   => array( 'on' => 1, 'to' => '' ),
				'monthly'  => array( 'on' => 1, 'to' => '' ),
				'lowstock' => array( 'on' => 1, 'to' => '' ),
				'overdue'  => array( 'on' => 0, 'to' => '' ),
				'licences' => array( 'on' => 1, 'to' => '' ),
				'schedule' => array( 'on' => 1, 'to' => '' ),
			),
		);
	}

	public static function all() {
		$s = get_option( 'soko_settings', array() );
		$d = self::defaults();
		$s = is_array( $s ) ? $s : array();
		foreach ( $d as $k => $v ) {
			if ( ! isset( $s[ $k ] ) ) {
				$s[ $k ] = $v;
			} elseif ( is_array( $v ) && is_array( $s[ $k ] ) && ! isset( $v[0] ) ) {
				$s[ $k ] = array_merge( $v, $s[ $k ] );
			}
		}
		return $s;
	}

	public static function ensure_defaults() {
		if ( ! get_option( 'soko_settings' ) ) {
			update_option( 'soko_settings', self::defaults(), false );
		}
	}

	public static function save( $data ) {
		$s = self::all();
		foreach ( (array) $data as $k => $v ) {
			if ( array_key_exists( $k, $s ) ) {
				$s[ $k ] = self::clean( $v );
			}
		}
		update_option( 'soko_settings', $s, false );
		return $s;
	}

	private static function clean( $v ) {
		if ( is_array( $v ) ) {
			return array_map( array( __CLASS__, 'clean' ), $v );
		}
		// Keep account, till and phone numbers exactly as typed (a leading 0 matters); only real amounts become numbers.
		if ( is_numeric( $v ) && ! ( is_string( $v ) && preg_match( '/^0\d|^\d{8,}$/', trim( $v ) ) ) ) {
			return $v + 0;
		}
		return sanitize_textarea_field( (string) $v );
	}

	/** Settings safe to send to staff without secrets. */
	public static function public_view( $full = false ) {
		$s = self::all();
		unset( $s['mpesa']['token'] ); // the callback secret never leaves the server
		if ( isset( $s['etims'] ) && is_array( $s['etims'] ) ) {
			unset( $s['etims']['cmc'] );
		}
		if ( ! $full ) {
			unset( $s['mpesa']['secret'], $s['mpesa']['passkey'], $s['mpesa']['key'], $s['smtp'] );
			// Staff without Settings access get only what their screens use.
			$keep = array( 'crew', 'business', 'kra_pin', 'payment_terms', 'legal_name', 'website', 'cheques_to', 'certifications', 'tagline', 'phone', 'email', 'currency', 'vat_registered', 'vat_rate', 'prices_incl_vat', 'quote_valid', 'invoice_due', 'deposit_percent', 'expense_cats', 'lead_stages', 'job_stages', 'checklist', 'etims', 'mpesa', 'delivery', 'pickup_address', 'stock_note', 'bank', 'bank_usd', 'usd_rate', 'warranty_tiers', 'margin_alert', 'service_months', 'lock_on', 'lock_minutes', 'lock_date', 'notify_email', 'reports', 'prefix_quote', 'prefix_invoice', 'prefix_receipt' );
			$s    = array_intersect_key( $s, array_flip( $keep ) );
			// Payment, tax and report settings only for the office roles that use them.
			if ( ! soko_office_sales() && ! soko_can( 'soko_payments' ) && ! soko_can( 'soko_reports' ) ) {
				unset( $s['bank'], $s['bank_usd'], $s['usd_rate'], $s['etims'], $s['mpesa'], $s['notify_email'], $s['reports'], $s['margin_alert'] );
			}
			if ( isset( $s['mpesa'] ) && is_array( $s['mpesa'] ) ) {
				$s['mpesa'] = array_intersect_key( $s['mpesa'], array_flip( array( 'env', 'type', 'shortcode', 'till', 'stk' ) ) );
			}
		} else {
			foreach ( array( 'secret', 'passkey', 'key' ) as $k ) {
				$s['mpesa'][ $k ] = $s['mpesa'][ $k ] ? '••••••' . substr( $s['mpesa'][ $k ], -4 ) : '';
			}
			$s['smtp']['pass'] = $s['smtp']['pass'] ? '••••••••' : '';
		}
		return $s;
	}

	/** Next document number, incremented atomically enough for a small team. */
	public static function next_number( $type ) {
		$map = array( 'quote' => 'quote', 'invoice' => 'invoice', 'receipt' => 'receipt', 'po' => 'po', 'credit' => 'credit' );
		$k   = $map[ $type ];
		$s   = self::all();
		$n   = (int) $s[ 'next_' . $k ];
		if ( 'po' !== $k ) {
			// Never reissue a number that already exists.
			global $wpdb;
			while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'docs' ) . ' WHERE number = %s', $s[ 'prefix_' . $k ] . $n ) ) ) { // phpcs:ignore
				++$n;
			}
		}
		$s[ 'next_' . $k ] = $n + 1;
		update_option( 'soko_settings', $s, false );
		return $s[ 'prefix_' . $k ] . $n;
	}
}

function soko_setting( $key, $default = null ) {
	$all = Soko_Settings::all();
	return isset( $all[ $key ] ) ? $all[ $key ] : $default;
}

function soko_categories() {
	$c = get_option( 'soko_categories' );
	return soko_abs( is_array( $c ) && $c ? $c : Soko_Install::default_categories() );
}

function soko_category( $id ) {
	foreach ( soko_categories() as $c ) {
		if ( $c['id'] === $id ) {
			return $c;
		}
	}
	return array( 'id' => $id, 'name' => ucfirst( $id ), 'icon' => 'panel', 'group' => 'More' );
}
