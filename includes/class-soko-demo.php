<?php
/**
 * Sample data so the Desk can be shown working before real records exist.
 * Every sample row is flagged and can be removed in one click.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Demo {

	public static function load() {
		global $wpdb;
		$GLOBALS['soko_no_mail'] = true;
		self::remove();
		update_option( 'soko_demo_numbers', array_intersect_key( Soko_Settings::all(), array_flip( array( 'next_quote', 'next_invoice', 'next_receipt', 'next_po' ) ) ), false );
		$now = strtotime( soko_today() );
		$day = function ( $n ) use ( $now ) {
			return gmdate( 'Y-m-d', $now - $n * DAY_IN_SECONDS );
		};
		$cust = array(
			array( 'Hoho Farm', 'Business', '0722410118', 'Kisumu', 'P051234567X' ),
			array( 'Lukundo Bakery', 'Business', '0733902441', 'Taita Taveta', 'P052119034K' ),
			array( 'Grace Wanjiru', 'Home', '0712555019', 'Kiambu', '' ),
			array( 'Peter Otieno', 'Home', '0701555284', 'Nairobi', '' ),
			array( 'Bunyore Girls High School', 'Institution', '0720555731', 'Vihiga', 'P051998271A' ),
			array( 'Faith Mutua', 'Home', '0791555640', 'Machakos', '' ),
			array( 'Kilimani Dental Clinic', 'Business', '0722555102', 'Nairobi', 'P000611432M' ),
			array( 'Ahmed Hassan', 'Home', '0710555377', 'Mombasa', '' ),
			array( 'Baraka Farm', 'Business', '0724555916', 'Machakos', 'P051776510Q' ),
			array( 'Brian Kiprop', 'Home', '0745555208', 'Uasin Gishu', '' ),
		);
		$cid = array();
		foreach ( $cust as $c ) {
			$wpdb->insert( soko_t( 'customers' ), array( 'name' => $c[0], 'type' => $c[1], 'phone' => soko_phone( $c[2] ), 'county' => $c[3], 'kra' => $c[4], 'demo' => 1, 'created' => soko_now() ) );
			$cid[] = (int) $wpdb->insert_id;
		}
		$P = function ( $sku ) {
			$p = Soko_Ledger::product_by_sku( $sku );
			return $p ? $p['id'] : 0;
		};
		$inv = array(
			array( 0, 2, array( array( 'KIT-10', 1 ), array( 'Installation and commissioning', 1, 70000 ) ), 0 ),
			array( 2, 3, array( array( 'KIT-3', 1 ), array( 'Installation', 1, 21000 ) ), 0 ),
			array( 6, 5, array( array( 'INV-V5', 1 ), array( 'LI-10', 1 ), array( 'Installation', 1, 35000 ) ), 1 ),
			array( 4, 9, array( array( 'PV-585', 12 ), array( 'LI-10', 1 ), array( 'Phase 2 installation', 1, 60000 ) ), 200000 ),
			array( 3, 18, array( array( 'SWH-200', 1 ), array( 'Installation', 1, 9000 ) ), 0 ),
			array( 8, 13, array( array( 'PMP-HY', 1 ), array( 'PV-585', 8 ), array( 'Borehole solarisation works', 1, 48000 ) ), 1 ),
			array( 1, 20, array( array( 'INV-H5', 1 ), array( 'LI-5', 1 ), array( 'PV-585', 6 ) ), 0 ),
			array( 5, 22, array( array( 'PS-1', 1 ) ), 1 ),
			array( 7, 26, array( array( 'FL-200', 4 ), array( 'CCTV-4G', 2 ) ), 1 ),
			array( 9, 33, array( array( 'KIT-5', 1 ), array( 'Installation', 1, 35000 ) ), 1 ),
			array( 2, 41, array( array( 'GEL-200', 2 ), array( 'FL-100', 2 ) ), 1 ),
			array( 6, 47, array( array( 'GTI-10', 1 ), array( 'PV-585', 16 ), array( 'Installation', 1, 40000 ) ), 1 ),
		);
		$names = array( 'TKR4H2LQ9P', 'TKQ8C1MV3B', 'TKP2ZX0NDE', 'TKM3K9PJ5S', 'TKL7D2QW8E', 'TKJ5N1BC4R', 'TKH8V6XM2T', 'TKG3Y9ZA1U' );
		$ni    = 0;
		foreach ( $inv as $i ) {
			$lines = array();
			foreach ( $i[2] as $l ) {
				$lines[] = isset( $l[2] ) ? array( 'description' => $l[0], 'qty' => $l[1], 'price' => $l[2], 'cost' => $l[2] * 0.35 ) : array( 'product_id' => $P( $l[0] ), 'qty' => $l[1] );
			}
			$d = Soko_Ledger::save_doc( array( 'type' => 'invoice', 'customer_id' => $cid[ $i[0] ], 'lines' => $lines, 'date' => $day( $i[1] ), 'demo' => 1 ) );
			$wpdb->update( soko_t( 'docs' ), array( 'etims_status' => 'signed', 'etims_ref' => 'KRACU03000' . substr( $d['number'], -4 ) ), array( 'id' => $d['id'] ) );
			if ( $i[3] ) {
				$amt = 1 === $i[3] ? $d['total'] : $i[3];
				$c   = Soko_Ledger::customer( $cid[ $i[0] ] );
				Soko_Ledger::record_payment( array( 'method' => 'mpesa', 'code' => $names[ $ni++ % 8 ] . $ni, 'amount' => $amt, 'phone' => $c['phone'], 'payer' => strtoupper( $c['name'] ), 'account_ref' => $d['number'], 'received' => $day( max( 0, $i[1] - 2 ) ) . ' 10:' . str_pad( (string) ( 10 + $ni ), 2, '0' ) . ':00', 'demo' => 1 ) );
			}
		}
		Soko_Ledger::record_payment( array( 'method' => 'mpesa', 'code' => 'TKN6T7RW1A', 'amount' => 12000, 'phone' => '0716555904', 'payer' => 'JOHN KAMAU', 'account_ref' => 'SOLAR', 'received' => $day( 1 ) . ' 18:30:00', 'demo' => 1 ) );
		$wpdb->query( 'UPDATE ' . soko_t( 'docs' ) . ' SET demo = 1 WHERE demo = 0 AND id IN (SELECT doc_id FROM ' . soko_t( 'payments' ) . ' WHERE demo = 1)' ); // phpcs:ignore
		$wpdb->query( 'UPDATE ' . soko_t( 'docs' ) . " SET demo = 1 WHERE type = 'receipt' AND parent_id IN (SELECT id FROM (SELECT id FROM " . soko_t( 'docs' ) . ' WHERE demo = 1) x)' ); // phpcs:ignore

		foreach ( array( array( 5, array( array( 'KIT-5', 1 ), array( 'Installation', 1, 35000 ) ), 'sent' ), array( 3, array( array( 'LI-5', 1 ), array( 'INV-H5', 1 ) ), 'draft' ), array( 7, array( array( 'SWH-300', 1 ), array( 'Installation', 1, 12000 ) ), 'sent' ), array( 4, array( array( 'ST-100', 10 ), array( 'Pole supply and fixing', 10, 9500 ) ), 'sent' ) ) as $k => $q ) {
			$lines = array();
			foreach ( $q[1] as $l ) {
				$lines[] = isset( $l[2] ) ? array( 'description' => $l[0], 'qty' => $l[1], 'price' => $l[2] ) : array( 'product_id' => $P( $l[0] ), 'qty' => $l[1] );
			}
			Soko_Ledger::save_doc( array( 'type' => 'quote', 'customer_id' => $cid[ $q[0] ], 'lines' => $lines, 'date' => $day( 1 + $k * 3 ), 'status' => $q[2], 'demo' => 1 ) );
		}

		$leads = array(
			array( 'Mercy Achieng', 'New', 'Solar calculator', 185000, '7.2 kWh a day, 5 kW inverter suggested', '0722555411' ),
			array( 'Kilimani Dental Clinic', 'Contacted', 'Website quote form', 420000, 'Backup for X-ray and vaccine fridge', '0722555102' ),
			array( 'Samuel Njoroge', 'New', 'WhatsApp', 98000, '200 L water heater', '0733555876' ),
			array( 'Greenleaf Academy', 'Survey booked', 'Referral', 960000, '16 kW hybrid for three blocks', '0711555320' ),
			array( 'Faith Mutua', 'Quoted', 'Website quote form', 430000, '5 kW hybrid home kit', '0791555640' ),
			array( 'Ahmed Hassan', 'Quoted', 'Walk-in', 147000, '300 L water heater', '0710555377' ),
			array( 'Grace Wanjiru', 'Won', 'Solar calculator', 206000, '3 kW home kit', '0712555019' ),
		);
		foreach ( $leads as $l ) {
			$wpdb->insert( soko_t( 'leads' ), array( 'name' => $l[0], 'stage' => $l[1], 'source' => $l[2], 'value' => $l[3], 'interest' => $l[4], 'phone' => soko_phone( $l[5] ), 'demo' => 1, 'created' => soko_now(), 'updated' => soko_now() ) );
		}
		$jobs = array(
			array( 0, '10 kW commercial hybrid', 'Installing', 'Kevin O. + 2', 1, 'Kisumu' ),
			array( 2, '3 kW home kit', 'Scheduled', 'Dennis M.', -5, 'Ruiru, Kiambu' ),
			array( 6, 'Load audit and site survey', 'Survey', 'Eng. Wairimu', -2, 'Kilimani, Nairobi' ),
			array( 3, '200 L water heater', 'Scheduled', 'Dennis M.', -4, 'Lavington, Nairobi' ),
			array( 4, 'Phase 2, 12 panels', 'Commissioned', 'Kevin O. + 3', 7, 'Vihiga' ),
			array( 8, 'Borehole pump service', 'Maintenance', 'Brian K.', -7, 'Kangundo' ),
		);
		foreach ( $jobs as $j ) {
			$wpdb->insert( soko_t( 'jobs' ), array( 'customer_id' => $cid[ $j[0] ], 'title' => $j[1], 'stage' => $j[2], 'techs' => $j[3], 'date' => $day( $j[4] ), 'location' => $j[5], 'checklist' => 'Commissioned' === $j[2] ? wp_json_encode( soko_setting( 'checklist' ) ) : '[]', 'demo' => 1, 'created' => soko_now(), 'updated' => soko_now() ) );
		}
		$events = array(
			array( 0, '08:30', 'Hoho Farm: inverter and battery install', 'Install', 'Kevin O.', 'Kisumu' ),
			array( 0, '14:00', 'Call Kilimani Dental Clinic about the load audit', 'Call', 'Eng. Wairimu', '' ),
			array( -1, '09:00', 'Hoho Farm: commissioning and handover', 'Install', 'Kevin O.', 'Kisumu' ),
			array( -2, '10:00', 'Greenleaf Academy site survey', 'Survey', 'Eng. Wairimu', 'Ruiru' ),
			array( -4, '09:30', 'Peter Otieno: water heater install', 'Install', 'Dennis M.', 'Lavington' ),
			array( -5, '09:00', 'Grace Wanjiru: 3 kW home kit', 'Install', 'Dennis M.', 'Ruiru' ),
			array( -7, '08:00', 'Baraka Farm: pump service', 'Maintenance', 'Brian K.', 'Kangundo' ),
		);
		foreach ( $events as $e ) {
			$wpdb->insert( soko_t( 'events' ), array( 'title' => $e[2], 'start' => $day( $e[0] ) . ' ' . $e[1] . ':00', 'kind' => $e[3], 'who' => $e[4], 'location' => $e[5], 'demo' => 1, 'created' => soko_now() ) );
		}
		$exp = array(
			array( 1, 'Transport and fuel', 'Fuel, Kisumu trip', 18500 ),
			array( 2, 'Salaries and wages', 'Casual installers, week 47', 42000 ),
			array( 4, 'Rent and utilities', 'Office and store rent', 85000 ),
			array( 6, 'Marketing', 'Facebook and Google ads', 15000 ),
			array( 8, 'Tools and equipment', 'Crimping tools and multimeter', 12600 ),
			array( 9, 'Salaries and wages', 'Staff salaries', 310000 ),
			array( 11, 'Licences and compliance', 'County business permit', 25000 ),
			array( 15, 'Transport and fuel', 'Pickup service', 23400 ),
			array( 30, 'Rent and utilities', 'Office and store rent', 85000 ),
			array( 39, 'Salaries and wages', 'Staff salaries', 310000 ),
		);
		foreach ( $exp as $x ) {
			$wpdb->insert( soko_t( 'expenses' ), array( 'date' => $day( $x[0] ), 'category' => $x[1], 'description' => $x[2], 'amount' => $x[3], 'vat' => in_array( $x[1], array( 'Tools and equipment', 'Marketing' ), true ) ? round( $x[3] * 16 / 116 ) : 0, 'method' => $x[3] > 50000 ? 'Bank' : 'M-Pesa', 'demo' => 1, 'created' => soko_now() ) );
		}
		$sup = array();
		foreach ( array( array( 'Lithium Valley (export desk)', 'sales@lithiumvalley.example' ), array( 'Solar Distributors Nairobi', '' ), array( 'Victron dealer, Nairobi', '' ), array( 'Cable and accessories supplier', '' ) ) as $s ) {
			$wpdb->insert( soko_t( 'suppliers' ), array( 'name' => $s[0], 'email' => $s[1], 'demo' => 1, 'created' => soko_now() ) );
			$sup[] = (int) $wpdb->insert_id;
		}
		$po = array(
			array( 0, array( array( 'LI-5', 20, 97200 ), array( 'LI-10', 6, 176400 ) ), 'ordered', 3 ),
			array( 1, array( array( 'PV-585', 120, 12900 ) ), 'received', 12 ),
			array( 3, array( array( 'ACC-CAB', 10, 15800 ), array( 'ACC-PRO', 30, 9000 ) ), 'ordered', 1 ),
		);
		foreach ( $po as $o ) {
			$lines = array();
			$total = 0;
			foreach ( $o[1] as $l ) {
				$p       = Soko_Ledger::product_by_sku( $l[0] );
				$lines[] = array( 'product_id' => $p['id'], 'name' => $p['name'], 'qty' => $l[1], 'cost' => $l[2] );
				$total  += $l[1] * $l[2];
			}
			$wpdb->insert( soko_t( 'purchases' ), array( 'number' => Soko_Settings::next_number( 'po' ), 'supplier_id' => $sup[ $o[0] ], 'status' => $o[2], 'date' => $day( $o[3] ), 'items' => wp_json_encode( $lines ), 'total' => $total, 'vat' => round( $total * 16 / 116 ), 'paid' => 'received' === $o[2] ? $total : 0, 'received' => 'received' === $o[2] ? $day( $o[3] - 2 ) . ' 12:00:00' : null, 'demo' => 1, 'created' => soko_now() ) );
		}
		$lic = array(
			array( 'EPRA solar PV licence (T2)', 'Kevin O.', 45 ),
			array( 'EPRA solar PV licence (T1)', 'Dennis M.', 270 ),
			array( 'EPRA solar PV licence (T3)', 'Eng. Wairimu', 95 ),
			array( 'Nairobi County single business permit', 'Dynamic Smart Systems', 34 ),
			array( 'NCA contractor registration', 'Dynamic Smart Systems', 215 ),
		);
		foreach ( $lic as $l ) {
			$wpdb->insert( soko_t( 'licences' ), array( 'name' => $l[0], 'holder' => $l[1], 'expires' => $day( -1 * $l[2] ), 'demo' => 1, 'created' => soko_now() ) );
		}
		update_option( 'soko_demo', 1 );
		self::load_ops();
	}

	/**
	 * Sample data for operations: one installation followed from quotation to warranty (deposit, materials,
	 * job sheet, completion, claim, review), tools and equipment, support tickets, damage reports and supplier prices.
	 */
	public static function load_ops() {
		global $wpdb;
		if ( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . soko_t( 'equipment' ) ) ) { // phpcs:ignore
			return;
		}
		$day  = function ( $n ) { return gmdate( 'Y-m-d', strtotime( soko_today() . ' -' . (int) $n . ' days' ) ); };
		$sku  = function ( $s ) { return Soko_Ledger::product_by_sku( $s ); };
		$own  = get_users( array( 'role__in' => array( 'administrator', 'soko_owner' ), 'number' => 1 ) );
		$uid  = $own ? (int) $own[0]->ID : 1;
		$cust = $wpdb->get_results( 'SELECT id, name FROM ' . soko_t( 'customers' ) . ' WHERE demo = 1 ORDER BY id', ARRAY_A ); // phpcs:ignore
		$sup  = $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'suppliers' ) . ' WHERE demo = 1 ORDER BY id' ); // phpcs:ignore
		if ( count( $cust ) < 3 || count( $sup ) < 3 || ! $sku( 'PV-585' ) || ! $sku( 'INV-H5' ) || ! $sku( 'LI-5' ) ) {
			return;
		}
		$c = $cust[1];

		// 1. An installation from quotation to warranty.
		$panel = $sku( 'PV-585' );
		$inv   = $sku( 'INV-H5' );
		$bat   = $sku( 'LI-5' );
		$prot  = $sku( 'ACC-PRO' );
		$q = Soko_Ledger::save_doc( array( 'type' => 'quote', 'customer_id' => $c['id'], 'date' => $day( 24 ), 'status' => 'sent', 'demo' => 1, 'lines' => array_filter( array( array( 'product_id' => $panel['id'], 'qty' => 8 ), array( 'product_id' => $inv['id'], 'qty' => 1 ), array( 'product_id' => $bat['id'], 'qty' => 2 ), $prot ? array( 'product_id' => $prot['id'], 'qty' => 1 ) : null, array( 'description' => 'Installation and commissioning', 'qty' => 1, 'price' => 45000, 'vatable' => 1 ) ) ), 'meta' => array( 'project_type' => '5 kVA hybrid solar system', 'kva' => 5, 'install' => 1, 'advance' => array( 'type' => 'percent', 'value' => 60 ) ) ) );
		$wpdb->insert( soko_t( 'jobs' ), array( 'customer_id' => $c['id'], 'title' => '5 kVA hybrid system, ' . $c['name'], 'stage' => 'Commissioned', 'techs' => 'Kevin O., Dennis M.', 'date' => $day( 6 ), 'location' => 'Runda, Nairobi', 'size' => '5 kVA', 'kva' => 5, 'checklist' => wp_json_encode( soko_setting( 'checklist' ) ), 'labour_days' => 2, 'demo' => 1, 'created' => $day( 24 ) . ' 10:00:00', 'updated' => soko_now() ) );
		$jid = (int) $wpdb->insert_id;
		$meta = $q['meta'];
		$meta['accepted'] = array( 'name' => $c['name'], 'at' => $day( 22 ) . ' 19:40:00', 'ip' => '' );
		$wpdb->update( soko_t( 'docs' ), array( 'job_id' => $jid, 'status' => 'accepted', 'meta' => wp_json_encode( $meta ) ), array( 'id' => $q['id'] ) );
		$q   = Soko_Ledger::doc( $q['id'] );
		$dep = Soko_Portal::deposit_invoice( $q, Soko_Ledger::advance( $q ), $day( 20 ) );
		if ( ! is_wp_error( $dep ) ) {
			$wpdb->update( soko_t( 'docs' ), array( 'demo' => 1 ), array( 'id' => $dep['id'] ) );
			Soko_Ledger::record_payment( array( 'method' => 'mpesa', 'code' => 'TLD' . strtoupper( wp_generate_password( 7, false, false ) ), 'amount' => $dep['total'], 'payer' => strtoupper( $c['name'] ), 'account_ref' => $dep['number'], 'doc_id' => $dep['id'], 'received' => $day( 20 ) . ' 09:12:00', 'demo' => 1 ) );
		}
		$sh = array( 'plan_days' => 2, 'arrived' => $day( 7 ) . ' 08:40:00', 'work' => 'Mounted 8 × 585 W panels on the iron-sheet roof (north facing), installed the 5 kW hybrid inverter and two 5 kWh lithium batteries in the store room, protection and earthing, set up the inverter for grid priority with battery backup, and showed the client the app.', 'serials' => array( array( 'item' => 'Inverter', 'value' => 'H5K-2411-08821' ), array( 'item' => 'Battery 1', 'value' => 'LB5-2410-11402' ), array( 'item' => 'Battery 2', 'value' => 'LB5-2410-11417' ) ), 'readings' => array( array( 'item' => 'Battery state of charge', 'value' => '96%' ), array( 'item' => 'PV array voltage', 'value' => '402 V' ), array( 'item' => 'Earth resistance', 'value' => '3.1 Ω' ) ), 'comment' => 'Neat work and the team explained everything. Happy with the system.', 'client_name' => $c['name'], 'tech_name' => 'Kevin O.', 'signed_at' => $day( 6 ) . ' 16:20:00', 'optin' => 1 );
		$wpdb->update( soko_t( 'jobs' ), array( 'sheet' => wp_json_encode( $sh ) ), array( 'id' => $jid ) );
		foreach ( array( array( $panel, 8 ), array( $inv, 1 ), array( $bat, 2 ) ) as $m ) {
			Soko_Ledger::move( $m[0]['id'], -1 * $m[1], 'Issued to job', 'JOB-' . $jid, true, (float) $m[0]['cost'], $day( 8 ), $jid );
		}
		if ( $prot ) {
			Soko_Ledger::move( $prot['id'], -2, 'Issued to job', 'JOB-' . $jid, true, (float) $prot['cost'], $day( 8 ), $jid );
			Soko_Ledger::move( $prot['id'], 1, 'Returned from job', 'JOB-' . $jid, true, (float) $prot['cost'], $day( 6 ), $jid );
		}
		$bal = Soko_Ledger::convert( $q['id'], false, $day( 6 ) );
		if ( ! is_wp_error( $bal ) ) {
			$wpdb->update( soko_t( 'docs' ), array( 'demo' => 1, 'job_id' => $jid, 'job_costed' => 1 ), array( 'id' => $bal['id'] ) );
			$wpdb->update( soko_t( 'jobs' ), array( 'doc_id' => $bal['id'] ), array( 'id' => $jid ) );
		}
		$wpdb->insert( soko_t( 'expenses' ), array( 'date' => $day( 7 ), 'category' => 'Transport and fuel', 'description' => 'Fuel, Utawala to Runda and back (two days)', 'amount' => 3800, 'vat' => 0, 'method' => 'Staff claim', 'reference' => 'TLA' . strtoupper( wp_generate_password( 7, false, false ) ), 'job_id' => $jid, 'status' => 'Approved', 'claimant' => $uid, 'user_id' => $uid, 'demo' => 1, 'created' => soko_now() ) );
		$wpdb->insert( soko_t( 'expenses' ), array( 'date' => $day( 6 ), 'category' => 'Meals', 'description' => 'Lunch for the team on site', 'amount' => 1200, 'vat' => 0, 'method' => 'Staff claim', 'reference' => 'TLB' . strtoupper( wp_generate_password( 7, false, false ) ), 'job_id' => $jid, 'status' => 'Submitted', 'claimant' => $uid, 'user_id' => $uid, 'demo' => 1, 'created' => soko_now() ) );
		$wpdb->update( soko_t( 'jobs' ), array( 'completed' => $day( 6 ) ), array( 'id' => $jid ) );
		$ins = Soko_Ops::make_install( Soko_Ops::job( $jid ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'installs' ) . ' SET demo = 1 WHERE job_id = %d', $jid ) ); // phpcs:ignore
		$wpdb->insert( soko_t( 'reviews' ), array( 'kind' => 'customer', 'job_id' => $jid, 'rating' => 5, 'comment' => 'Neat work and the team explained everything.', 'name' => $c['name'], 'consent' => 1, 'approved' => 1, 'user_id' => $uid, 'demo' => 1, 'created' => $day( 6 ) . ' 16:30:00' ) );
		foreach ( array( array( 'Quotation accepted online by ' . $c['name'], 22, 'accepted' ), array( 'Materials issued from the store', 8, 'issue' ), array( 'Arrived on site', 7, 'arrived' ), array( 'Job sheet signed by ' . $c['name'], 6, 'signed' ), array( 'Job completed', 6, 'completed' ) ) as $l ) {
			$wpdb->insert( soko_t( 'job_log' ), array( 'job_id' => $jid, 'kind' => $l[2], 'text' => $l[0], 'user_id' => $uid, 'created' => $day( $l[1] ) . ' 12:00:00' ) );
		}

		// Sample money in the bank at the start, so the sample balance sheet reads like a real one.
		$wpdb->insert( soko_t( 'journal' ), array( 'date' => $day( 90 ), 'memo' => 'Sample opening bank balance', 'ref' => 'DEMO', 'source' => 'demo', 'entries' => wp_json_encode( array( array( 'code' => '1020', 'debit' => 3500000, 'credit' => 0 ), array( 'code' => '3000', 'debit' => 0, 'credit' => 3500000 ) ) ), 'user_id' => $uid, 'created' => soko_now() ) );

		// Two shop orders waiting at the store, so Orders to pack has something to show.
		foreach ( array_slice( (array) $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'docs' ) . " WHERE demo = 1 AND type = 'invoice' AND job_id = 0 AND currency = 'KES' AND ( meta IS NULL OR meta NOT LIKE '%kind%' ) ORDER BY id DESC LIMIT 2" ), 0, 2 ) as $k => $pid ) { // phpcs:ignore
			$wpdb->update( soko_t( 'docs' ), array( 'fulfil' => $k ? 'packed' : 'to_pack' ), array( 'id' => (int) $pid ) );
		}

		// 2. A survey on the job still at the survey stage.
		$sj = (int) $wpdb->get_var( 'SELECT id FROM ' . soko_t( 'jobs' ) . " WHERE demo = 1 AND stage = 'Survey' ORDER BY id LIMIT 1" ); // phpcs:ignore
		if ( $sj ) {
			$wpdb->insert( soko_t( 'surveys' ), array( 'job_id' => $sj, 'data' => wp_json_encode( array( 'roof' => 'Concrete slab', 'orientation' => 'North, flat with frames', 'shading' => 'Water tank shades the east corner before 9 am', 'supply' => 'KPLC, frequent outages', 'bill' => '38,000', 'distance' => '22', 'earthing' => 'Existing earth, needs testing', 'access' => 'Ladder from the back stairs', 'appliances' => array( array( 'name' => 'Dental chairs', 'watts' => 600, 'qty' => 2, 'hours' => 6 ), array( 'name' => 'Compressor', 'watts' => 750, 'qty' => 1, 'hours' => 3 ), array( 'name' => 'Lights', 'watts' => 18, 'qty' => 20, 'hours' => 9 ), array( 'name' => 'Computers', 'watts' => 120, 'qty' => 3, 'hours' => 9 ) ), 'peak_w' => 2670, 'daily_wh' => 15690, 'suggest_kva' => 5 ) ), 'user_id' => $uid, 'demo' => 1, 'created' => $day( 2 ) . ' 11:00:00' ) );
		}

		// 3. Tools and equipment.
		$open = $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'jobs' ) . " WHERE demo = 1 AND completed IS NULL AND stage IN ('Installing','Scheduled') ORDER BY id" ); // phpcs:ignore
		$eq = array(
			array( 'EQ-001', 'Makita cordless drill 18 V', 'Power tool', 24000, 'Kevin O.', 1, -1 ),
			array( 'EQ-002', 'Fluke multimeter 117', 'Meter or tester', 38000, 'Kevin O.', 1, -1 ),
			array( 'EQ-003', 'Aluminium ladder 6 m', 'Ladder or access', 21000, 'Dennis M.', 0, 2 ),
			array( 'EQ-004', 'Earth resistance tester', 'Meter or tester', 46000, '', 0, 0 ),
			array( 'EQ-005', 'Safety harness set', 'PPE', 9500, '', 0, 0 ),
			array( 'EQ-006', 'MC4 crimping tool kit', 'Hand tool', 7800, '', 0, 0 ),
			array( 'EQ-007', 'Angle grinder 115 mm', 'Power tool', 8500, '', 0, 0 ),
			array( 'EQ-008', 'Hard hats and gloves (set of 4)', 'PPE', 6000, '', 0, 0 ),
		);
		foreach ( $eq as $e ) {
			$jobx = $e[4] && $open ? (int) $open[ $e[5] % count( $open ) ] : 0;
			$wpdb->insert( soko_t( 'equipment' ), array( 'tag' => $e[0], 'name' => $e[1], 'kind' => $e[2], 'value' => $e[3], 'cond' => 'OK', 'holder' => $e[4], 'job_id' => $jobx, 'out_at' => $e[4] ? $day( 3 ) . ' 07:30:00' : null, 'due' => $e[4] ? $day( $e[6] ) : null, 'demo' => 1, 'created' => soko_now() ) );
			if ( $e[4] ) {
				$wpdb->insert( soko_t( 'equip_log' ), array( 'equip_id' => (int) $wpdb->insert_id, 'action' => 'out', 'holder' => $e[4], 'job_id' => $jobx, 'cond' => 'OK', 'note' => 'Due back ' . date_i18n( 'j M', strtotime( $day( $e[6] ) ) ), 'user_id' => $uid, 'created' => $day( 3 ) . ' 07:30:00' ) );
			}
		}

		// 4. Damage and loss: panels broken on arrival from a supplier, a cable damaged on site.
		$po = $wpdb->get_row( 'SELECT id, supplier_id FROM ' . soko_t( 'purchases' ) . " WHERE demo = 1 AND status = 'received' LIMIT 1", ARRAY_A ); // phpcs:ignore
		if ( $po ) {
			$wpdb->insert( soko_t( 'incidents' ), array( 'kind' => 'arrival', 'product_id' => $panel['id'], 'qty' => 2, 'cost' => 25800, 'supplier_id' => (int) $po['supplier_id'], 'purchase_id' => (int) $po['id'], 'note' => '2 panels with cracked glass in the delivery.', 'status' => 'Claim from supplier', 'date' => $day( 12 ), 'user_id' => $uid, 'demo' => 1, 'created' => soko_now() ) );
		}
		if ( $open ) {
			$wpdb->insert( soko_t( 'incidents' ), array( 'kind' => 'site', 'job_id' => (int) $open[0], 'product_id' => $prot ? $prot['id'] : 0, 'qty' => 1, 'cost' => $prot ? (float) $prot['cost'] : 0, 'person' => 'Kevin O.', 'note' => 'Protection box cracked when the ladder slipped.', 'status' => 'Open', 'date' => $day( 1 ), 'user_id' => $uid, 'demo' => 1, 'created' => soko_now() ) );
		}

		// 5. Support tickets.
		$tk = array(
			array( $cust[4]['id'], 0, 'Inverter beeping and no power to the sockets since this morning.', 'Urgent', 'Open', 'Phone', 0, '' ),
			array( $cust[2]['id'], 0, 'Battery runs down by 3 am; it used to last the night.', 'High', 'Visit booked', 'WhatsApp', 1, 'Dennis M.' ),
			array( $c['id'], $jid, 'How do I see the battery level on the app?', 'Low', 'Fixed', 'Installation page', 3, 'Kevin O.' ),
		);
		foreach ( $tk as $t ) {
			$cu = Soko_Ledger::customer( (int) $t[0] );
			$id = Soko_Ops::new_ticket( array( 'customer_id' => $t[0], 'job_id' => $t[1], 'name' => $cu ? $cu['name'] : '', 'phone' => $cu ? $cu['phone'] : '', 'problem' => $t[2], 'priority' => $t[3], 'source' => $t[5], 'assigned' => $t[7] ) );
			$upd = array( 'status' => $t[4], 'demo' => 1, 'created' => $day( $t[6] ) . ' 08:15:00' );
			if ( 'Fixed' === $t[4] ) {
				$upd['closed'] = $day( $t[6] ) . ' 10:05:00';
			}
			if ( 'Visit booked' === $t[4] ) {
				$upd['visit'] = $day( -1 ) . ' 10:00:00';
			}
			$wpdb->update( soko_t( 'tickets' ), $upd, array( 'id' => $id ) );
		}

		// 6. Supplier prices and ratings.
		$prices = array( array( $panel, array( 12900, 13400, 12600 ) ), array( $inv, array( 51000, 49500, 0 ) ), array( $bat, array( 86000, 0, 88500 ) ) );
		foreach ( $prices as $pp ) {
			foreach ( $pp[1] as $i => $pr ) {
				if ( $pr ) {
					$wpdb->insert( soko_t( 'sprices' ), array( 'supplier_id' => (int) $sup[ $i ], 'product_id' => $pp[0]['id'], 'item' => $pp[0]['name'], 'price' => $pr, 'date' => $day( 10 + $i * 6 ), 'source' => $i ? 'quoted' : 'received', 'ref' => 'DEMO-' . $i, 'demo' => 1, 'created' => soko_now() ) );
				}
			}
		}
		foreach ( array( array( 0, 4, 3, 4 ), array( 1, 5, 5, 3 ), array( 2, 3, 4, 5 ) ) as $r ) {
			$wpdb->insert( soko_t( 'reviews' ), array( 'kind' => 'supplier', 'supplier_id' => (int) $sup[ $r[0] ], 'job_id' => $jid, 'quality' => $r[1], 'delivery' => $r[2], 'price' => $r[3], 'rating' => (int) round( ( $r[1] + $r[2] + $r[3] ) / 3 ), 'user_id' => $uid, 'demo' => 1, 'created' => soko_now() ) );
		}
		Soko_Accounts::flush();
	}

	/** Stock that only came with the starter catalogue (no receipt, sale or count behind it) goes to zero. */
	public static function clear_seed_stock() {
		global $wpdb;
		$P = soko_t( 'products' );
		$M = soko_t( 'moves' );
		$wpdb->query( "UPDATE $P p LEFT JOIN (SELECT product_id, SUM(qty) q FROM $M GROUP BY product_id) m ON m.product_id = p.id SET p.stock = GREATEST(0, COALESCE(m.q, 0))" ); // phpcs:ignore
	}

	public static function remove() {
		global $wpdb;
		// Test orders placed while checking the shop go with the sample data.
		$cust = $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'customers' ) . " WHERE name LIKE 'Test %' OR name LIKE 'QA %' OR name LIKE 'Tie %' OR name LIKE 'Run3 %' OR email LIKE '%@example.com' OR phone IN ('254711000555','254711000777')" ); // phpcs:ignore
		if ( $cust ) {
			$cin = implode( ',', array_map( 'intval', $cust ) );
			$wpdb->query( 'UPDATE ' . soko_t( 'customers' ) . " SET demo = 1 WHERE id IN ($cin)" ); // phpcs:ignore
			$wpdb->query( 'UPDATE ' . soko_t( 'docs' ) . " SET demo = 1 WHERE customer_id IN ($cin)" ); // phpcs:ignore
			$wpdb->query( 'UPDATE ' . soko_t( 'jobs' ) . " SET demo = 1 WHERE customer_id IN ($cin)" ); // phpcs:ignore
		}
		// Real records made on a sample customer or job keep that customer and job: they stop being sample data.
		$C = soko_t( 'customers' ); $D = soko_t( 'docs' ); $J = soko_t( 'jobs' ); $Y = soko_t( 'payments' );
		$wpdb->query( "UPDATE $C SET demo = 0 WHERE demo = 1 AND ( id IN (SELECT customer_id FROM $D WHERE demo = 0) OR id IN (SELECT customer_id FROM $J WHERE demo = 0) )" ); // phpcs:ignore
		$wpdb->query( "UPDATE $J SET demo = 0 WHERE demo = 1 AND id IN (SELECT job_id FROM $D WHERE demo = 0)" ); // phpcs:ignore
		$wpdb->query( "UPDATE $D SET demo = 0 WHERE demo = 1 AND id IN (SELECT parent_id FROM (SELECT parent_id FROM $D WHERE demo = 0) x)" ); // phpcs:ignore
		$wpdb->query( "UPDATE $Y SET demo = 0 WHERE demo = 1 AND doc_id IN (SELECT id FROM $D WHERE demo = 0)" ); // phpcs:ignore
		$wpdb->query( 'UPDATE ' . soko_t( 'payments' ) . " SET demo = 1 WHERE code LIKE 'TST%' OR doc_id IN (SELECT id FROM " . soko_t( 'docs' ) . ' WHERE demo = 1)' ); // phpcs:ignore
		$ids = $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'docs' ) . ' WHERE demo = 1' ); // phpcs:ignore
		$nums = $wpdb->get_col( 'SELECT number FROM ' . soko_t( 'docs' ) . ' WHERE demo = 1' ); // phpcs:ignore
		if ( $nums ) {
			$in = implode( ',', array_map( function ( $n ) use ( $wpdb ) { return $wpdb->prepare( '%s', $n ); }, $nums ) );
			foreach ( $wpdb->get_results( 'SELECT product_id, SUM(qty) q FROM ' . soko_t( 'moves' ) . " WHERE ref IN ($in) GROUP BY product_id", ARRAY_A ) as $m ) { // phpcs:ignore
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'products' ) . ' SET stock = stock - %f WHERE id = %d', $m['q'], $m['product_id'] ) ); // phpcs:ignore
			}
			$wpdb->query( 'DELETE FROM ' . soko_t( 'moves' ) . " WHERE ref IN ($in)" ); // phpcs:ignore
		}

		if ( $ids ) {
			$wpdb->query( 'DELETE FROM ' . soko_t( 'lines' ) . ' WHERE doc_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore
		}
		// Operations sample data: stock issued to sample jobs goes back, then the rows go.
		$jobs = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'jobs' ) . ' WHERE demo = 1' ) ); // phpcs:ignore
		if ( $jobs ) {
			$jin = implode( ',', $jobs );
			foreach ( $wpdb->get_results( 'SELECT product_id, SUM(qty) q FROM ' . soko_t( 'moves' ) . " WHERE job_id IN ($jin) GROUP BY product_id", ARRAY_A ) as $m ) { // phpcs:ignore
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'products' ) . ' SET stock = stock - %f WHERE id = %d', $m['q'], $m['product_id'] ) ); // phpcs:ignore
			}
			$wpdb->query( 'DELETE FROM ' . soko_t( 'moves' ) . " WHERE job_id IN ($jin)" ); // phpcs:ignore
			$wpdb->query( 'DELETE FROM ' . soko_t( 'job_log' ) . " WHERE job_id IN ($jin)" ); // phpcs:ignore
		}
		$eqs = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . soko_t( 'equipment' ) . ' WHERE demo = 1' ) ); // phpcs:ignore
		if ( $eqs ) {
			$wpdb->query( 'DELETE FROM ' . soko_t( 'equip_log' ) . ' WHERE equip_id IN (' . implode( ',', $eqs ) . ')' ); // phpcs:ignore
		}
		$wpdb->query( 'DELETE FROM ' . soko_t( 'journal' ) . " WHERE source = 'demo'" ); // phpcs:ignore
		foreach ( array( 'equipment', 'incidents', 'tickets', 'reviews', 'sprices', 'installs', 'surveys' ) as $t ) {
			$wpdb->query( 'DELETE FROM ' . soko_t( $t ) . ' WHERE demo = 1' ); // phpcs:ignore
		}
		foreach ( array( 'docs', 'customers', 'payments', 'leads', 'jobs', 'events', 'expenses', 'suppliers', 'purchases', 'licences' ) as $t ) {
			$wpdb->query( 'DELETE FROM ' . soko_t( $t ) . ' WHERE demo = 1' ); // phpcs:ignore
		}
		// Supplier payments recorded against purchase orders that no longer exist.
		$wpdb->query( 'DELETE FROM ' . soko_t( 'journal' ) . " WHERE source = 'supplier_pay' AND ref LIKE 'PO-%' AND ref NOT IN (SELECT number FROM " . soko_t( 'purchases' ) . ')' ); // phpcs:ignore
		delete_option( 'soko_demo' );
		$numbers = get_option( 'soko_demo_numbers' );
		if ( is_array( $numbers ) && ! $wpdb->get_var( 'SELECT COUNT(*) FROM ' . soko_t( 'docs' ) ) ) { // phpcs:ignore
			Soko_Settings::save( $numbers );
		}
		delete_option( 'soko_demo_numbers' );
	}
}
