<?php
/**
 * Printable forms: the job card, petty cash surrender and statement of account,
 * each as a blank form to fill in by hand and as a worked example. The examples are
 * the office's own Steve Njumbi job card, July petty cash sheet and Tiwi Lounge
 * statement, built straight into the documents, so nothing is added to the books.
 */

defined( 'ABSPATH' ) || exit;

class Soko_Forms {

	const KINDS = array( 'job-card', 'petty-cash', 'statement' );

	public static function routes( $ns ) {
		register_rest_route(
			$ns,
			'/forms/(?P<kind>job-card|petty-cash|statement)-(?P<mode>blank|example)\.pdf',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'pdf' ),
				'permission_callback' => function () { return soko_is_staff() ? true : new WP_Error( 'soko_forbidden', 'You do not have access to this.', array( 'status' => 403 ) ); },
			)
		);
	}

	public static function pdf( $req ) {
		$kind  = $req['kind'];
		$blank = 'blank' === $req['mode'];
		try {
			if ( 'job-card' === $kind ) {
				$body = Soko_Ops_PDF::sheet( $blank ? self::blank_job() : self::example_job() );
				$name = 'Job card';
			} elseif ( 'petty-cash' === $kind ) {
				list( $s, $rows ) = $blank ? self::blank_petty() : self::example_petty();
				$body = Soko_Ops_PDF::petty_surrender( $s, $rows );
				$name = 'Petty cash surrender';
			} else {
				$body = $blank ? self::blank_statement() : self::example_statement();
				$name = 'Statement of account';
			}
		} catch ( Throwable $e ) {
			return new WP_Error( 'soko', 'Could not make the form: ' . $e->getMessage(), array( 'status' => 500 ) );
		}
		Soko_API::send_file( $body, 'application/pdf', $name . ( $blank ? ' (blank)' : ' (filled)' ) . '.pdf', true );
	}

	/* ---------------------------------------------------------------- job card */

	private static function blank_job() {
		return array( 'id' => 0, 'title' => '', 'size' => '', 'date' => '', 'completed' => '', 'location' => '', 'techs' => '', 'customer_id' => 0, 'sheet' => array( 'warranty_note' => '__________________________________________________________________' ), 'kva' => 0 );
	}

	private static function example_job() {
		$sh = array(
			'started'       => '2026-07-28',
			'commissioned'  => '2026-07-30',
			'completed_on'  => '2026-07-30',
			'condition'     => 'Tested working',
			'job_label'     => '8kW solar power system with 16.1kWh lithium battery and 7kWp PV',
			'client_name'   => 'Steve Njumbi',
			'client_phone'  => '0714 639243',
			'site_desc'     => 'Supply and installation of an 8kW solar PV system with a 16.1kWh lithium battery and 7kWp of panels, testing and commissioning.',
			'work'          => "Supplied and installed an 8kW hybrid inverter, one Dyness 16.1kWh lithium battery, 12 JINKO 620W panels on aluminium mounting rails, AC and DC combiner boxes, consumer unit, automatic changeover switch, lightning arrestor, AC cabling and all electrical components.\nAC cabling run to the main house from the powerhouse (SQ). The system is installed on a bracket in a well-ventilated room for cooling and air circulation, protected by a digital AVS and an ATS switch. Lightning arrestor and earth rod installed with earthing compound applied.",
			'solution'      => 'The solar system is configured as the priority power source, with KPLC mains as backup. A remote monitoring device is installed on the home Wi-Fi so both parties can monitor system performance continuously.',
			'warranty_note' => '25 years on solar panels, 10 years on lithium batteries, 5 years on inverters, 3 months on workmanship.',
			'dss_at'        => '2026-07-30 17:00:00',
			'dss_name'      => 'James Gichinga',
			'dss_title'     => 'Technical Director',
		);
		return array( 'id' => 260730, 'title' => '8kW solar system', 'size' => '', 'date' => '2026-07-28', 'completed' => '2026-07-30', 'location' => 'Karen, Nairobi', 'techs' => 'Joseph, Andrew, Milka', 'customer_id' => 0, 'sheet' => $sh, 'kva' => 8 );
	}

	/* -------------------------------------------------------------- petty cash */

	private static function blank_petty() {
		$rows = array();
		for ( $i = 0; $i < 15; $i++ ) {
			$rows[] = array( 'date' => '', 'paid_time' => '', 'reference' => '', 'supplier' => '', 'description' => '', 'amount' => '', 'job_id' => 0 );
		}
		$s = array( 'number' => '', 'date' => '', 'holder' => '', 'department' => '', 'period_from' => '', 'period_to' => '', 'status' => '', 'expected' => null, 'counted' => null, 'notes' => '', 'created' => '', 'approved_by' => '', 'approved_at' => '', 'received_by' => '', 'received_at' => '' );
		return array( $s, $rows );
	}

	private static function example_petty() {
		$d = array(
			array( '2026-07-14', '14:31', 'UGE6RARS8W', 'JAZA - Utawala (Acc 4311602)', 'Office supplies', 1624 ),
			array( '2026-07-15', '09:24', 'UGF6RAUQKL', 'Milka Wainaina, 079***897', 'Lt&t facilitation', 700 ),
			array( '2026-07-15', '11:07', 'UGF6RAUTCY', 'JAZA - Utawala', 'Detergent payment', 85 ),
			array( '2026-07-15', '15:04', 'UGF6RAVRKK', 'Milka Wainaina, 079***897', 'Lunch allowance, 2 technicians', 200 ),
			array( '2026-07-15', '17:48', 'UGF6RAWJ8G', 'Milka Wainaina, 079***897', 'Additional Lt&t from site', 350 ),
			array( '2026-07-15', '22:01', 'UGF6RAXMVU', 'Alex Anunda, 072***269', 'Rider payment', 3200 ),
			array( '2026-07-16', '08:30', 'UGG6RAY78Y', 'Milka Wainaina, 079***897', 'Lt&t Kantafu site', 1100 ),
			array( '2026-07-16', '13:36', 'UGG6RAZB47', 'Milka Wainaina, 079***897', 'Lunch allowance, 2 technicians', 300 ),
			array( '2026-07-17', '09:23', 'UGH6RB2JVG', 'KPLC Prepaid (Acc 14282740134)', 'Office token purchase', 1000 ),
			array( '2026-07-17', '11:39', 'UGH6RB2XQA', 'Amani Anncon Electrical Traders', 'Malaa site material purchases', 3400 ),
			array( '2026-07-17', '11:40', 'UGH6RB2SF5', 'Joseph Kiratu, 070***340', '2 days casual payment, Kantafu', 3000 ),
			array( '2026-07-19', '21:26', 'UGJ6RBD577', 'Andrew Echenje, 0748091752', 'Lt&t to Malaa', 900 ),
		);
		$rows = array();
		foreach ( $d as $r ) {
			$rows[] = array( 'date' => $r[0], 'paid_time' => $r[1], 'reference' => $r[2], 'supplier' => $r[3], 'description' => $r[4], 'amount' => $r[5], 'job_id' => 0 );
		}
		$s = array( 'number' => 'PCS-001', 'date' => '2026-07-19', 'holder' => 'Milka Wainaina', 'department' => 'Operations', 'period_from' => '2026-07-14', 'period_to' => '2026-07-19', 'status' => 'Submitted', 'expected' => null, 'counted' => null, 'notes' => '', 'created' => '2026-07-19 18:00:00', 'approved_by' => '', 'approved_at' => '', 'received_by' => '', 'received_at' => '' );
		return array( $s, $rows );
	}

	/* --------------------------------------------------------------- statement */

	private static function blank_statement() {
		$r = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$r[] = array( '', '', '', '', '' );
		}
		return Soko_Ops_PDF::statement( array( 'name' => '', 'phone' => '', 'address' => '', 'county' => '' ), '', '', $r, '', array( 'current' => '', 'd30' => '', 'd60' => '', 'd90' => '', 'd120' => '' ) );
	}

	private static function example_statement() {
		$rows = array(
			array( '1 Jan 2026', 'Balance brought forward', '', '', 0, '_b' => 1 ),
			array( '26 Feb 2026', 'Invoice · Solar DC pump', 33000, '', 33000 ),
			array( '27 Feb 2026', 'Invoice · Solar PV system 8kW, 28.6kWh', 1145300, '', 1178300 ),
			array( '28 Feb 2026', 'Payment received (cheque)', '', 200000, 978300 ),
			array( '1 Mar 2026', 'Payment received (cheque)', '', 100000, 878300 ),
			array( '2 Oct 2026', 'Payment received (cheque)', '', 200000, 678300 ),
			array( '24 Oct 2026', 'Payment received (cheque)', '', 100000, 578300 ),
			array( '', 'Balance due', '', '', 578300, '_b' => 1 ),
		);
		return Soko_Ops_PDF::statement( array( 'name' => 'Tiwi Lounge', 'phone' => '', 'address' => 'Karen', 'county' => 'Nairobi' ), '2026-01-01', '2026-11-21', $rows, 578300, array( 'current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd120' => 578300 ) );
	}
}
