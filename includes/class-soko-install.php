<?php
/**
 * Tables, roles and starting content.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Install {

	public static function activate() {
		self::tables();
		self::roles();
		Soko_Settings::ensure_defaults();
		if ( ! get_option( 'soko_seeded' ) ) {
			self::seed_catalogue();
			update_option( 'soko_seeded', 1 );
		}
		Soko_Blog::seed();
		update_option( 'soko_flush', 1, false );
		if ( ! get_option( 'soko_site' ) ) {
			update_option( 'soko_site', Soko_Sections::default_site(), false );
		}
		update_option( 'soko_db_version', SOKO_DB_VERSION );
		Soko_Cron::schedule();
		if ( ! empty( $GLOBALS['wp_rewrite'] ) ) { // during an upgrade this runs before WordPress sets up links; soko_flush rebuilds them on init
			Soko_Store::rewrites();
			flush_rewrite_rules();
		}
	}

	public static function deactivate() {
		Soko_Cron::unschedule();
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'soko_db_version' ) !== SOKO_DB_VERSION ) {
			if ( in_array( get_option( 'soko_db_version' ), array( '1', '2', '3', '4', '5', '6' ), true ) ) {
				// 1.x staging sites: take the redesigned header, pages and category photos.
				update_option( 'soko_site', Soko_Sections::default_site(), false );
				delete_option( 'soko_categories' );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '16', '<' ) ) {
				// "Book a site survey" goes straight to the bookable survey, not the contact page.
				$site = get_option( 'soko_site' );
				if ( is_array( $site ) ) {
					$json = wp_json_encode( $site );
					$json = str_replace( '"cta_label":"Book a site survey","cta_link":"\/contact\/"', '"cta_label":"Book a site survey","cta_link":"\/product\/site-survey-and-system-design\/"', $json );
					update_option( 'soko_site', json_decode( $json, true ), false );
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '8', '<' ) ) {
				// New private callback address: earlier builds could show it to staff.
				$st = get_option( 'soko_settings' );
				if ( is_array( $st ) && isset( $st['mpesa'] ) ) {
					$st['mpesa']['token'] = wp_generate_password( 24, false );
					update_option( 'soko_settings', $st, false );
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '9', '<' ) ) {
				// Payment wording no longer names a single method across the site.
				$site = get_option( 'soko_site' );
				if ( is_array( $site ) ) {
					$map  = array(
						'online and pay by M-Pesa. Installed'           => 'online with easy payment. Installed',
						'priced with installation. Pay by M-Pesa.'      => 'priced with installation.',
						'"title":"Pay by M-Pesa"'                       => '"title":"Easy payment"',
						'By M-Pesa at checkout or against your invoice number.' => 'By mobile money, bank transfer, card or cash, at checkout or against your invoice number.',
						' Pay by M-Pesa.'                               => '',
						'Pay by M-Pesa'                                 => 'Easy payment',
					);
					$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					$new  = str_replace( array_keys( $map ), array_values( $map ), $json );
					if ( $new !== $json ) {
						$dec = json_decode( $new, true );
						if ( is_array( $dec ) ) {
							update_option( 'soko_site', $dec, false );
						}
					}
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '10', '<' ) ) {
				// Sentence case for menu labels and buttons; surveys are not described as free.
				$site = get_option( 'soko_site' );
				if ( is_array( $site ) ) {
					$map  = array(
						'"label":"Solar Kits"'            => '"label":"Solar kits"',
						'"label":"Solar Panels"'          => '"label":"Solar panels"',
						'"label":"Water Heating & Pumps"' => '"label":"Water heating & pumps"',
						'"label":"About Us"'              => '"label":"About us"',
						'"cta_label":"Request a Quote"'   => '"cta_label":"Request a quote"',
						'Book a free consultation. An engineer visits, assesses your site and gives you a fixed quote with installation.' => 'Talk to an engineer at no cost. If a site visit is needed, the survey fee is deducted from your system when you go ahead, and you get a fixed quote with installation.',
						'Free site survey in Nairobi and Kiambu this month' => 'Free sizing advice by phone or WhatsApp',
					);
					$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					$new  = str_replace( array_keys( $map ), array_values( $map ), $json );
					if ( $new !== $json ) {
						$dec = json_decode( $new, true );
						if ( is_array( $dec ) ) {
							update_option( 'soko_site', $dec, false );
						}
					}
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '11', '<' ) ) {
				// One name per lead source.
				global $wpdb;
				$lt = soko_t( 'leads' );
				$wpdb->query( "UPDATE $lt SET source = 'Website quote form' WHERE source IN ('Quote form', 'Website', 'Quote')" ); // phpcs:ignore
				$wpdb->query( "UPDATE $lt SET source = 'Solar calculator' WHERE source IN ('Power Planner', 'Power planner', 'Planner')" ); // phpcs:ignore
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '14', '<' ) ) {
				// Stock movements keep the cost they had, so later price edits never rewrite past accounts.
				self::activate();
				global $wpdb;
				$mt = soko_t( 'moves' );
				$pt = soko_t( 'products' );
				$wpdb->query( "UPDATE $mt SET cost = (SELECT $pt.cost FROM $pt WHERE $pt.id = $mt.product_id) WHERE cost = 0" ); // phpcs:ignore
				// Business times in Nairobi time unless the site already has a time zone.
				if ( ! get_option( 'timezone_string' ) && ! (float) get_option( 'gmt_offset' ) ) {
					update_option( 'timezone_string', 'Africa/Nairobi' );
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '15', '<' ) ) {
				global $wpdb;
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'products' ) . ' SET runs = %s WHERE runs = %s', 'About 18 hours of lights, TV, fridge and Wi-Fi', 'About 8 hours of lights, TV, fridge and Wi-Fi' ) ); // phpcs:ignore
				// One consistent payment and survey story across the site.
				$site = get_option( 'soko_site' );
				if ( is_array( $site ) ) {
					$map  = array(
						'By mobile money, bank transfer, card or cash, at checkout or against your invoice number. You get a receipt immediately. For larger projects we take a deposit to start and the balance on handover.' => 'Once we confirm your order, pay by mobile money, bank transfer, card or cash, using your order or invoice number as the reference. You get an official receipt as soon as the payment is confirmed. For larger projects we take a deposit to start and the balance on handover.',
						'receipt sent instantly' => 'official receipt for every payment',
						'Book a free consultation. An engineer visits, assesses your site and gives you a fixed quote with installation.' => 'Talk to an engineer at no cost. If a site visit is needed, the survey fee is deducted from your system when you go ahead, and you get a fixed quote with installation.',
						'150 to 350 litres' => '150 to 300 litres',
						'Tell us what you want to power. We advise for free, by phone or on site.' => 'Tell us what you want to power. We advise for free by phone or WhatsApp, and book a site survey when a visit is needed.',
						'see the system you need, what it costs and how soon it pays for itself.' => 'see the system you need and how soon it pays for itself.',
					);
					$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					$new  = str_replace( array_keys( $map ), array_values( $map ), $json );
					if ( $new !== $json ) {
						$dec = json_decode( $new, true );
						if ( is_array( $dec ) ) {
							update_option( 'soko_site', $dec, false );
						}
					}
				}
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '18', '<' ) ) {
				self::upgrade_18();
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '19', '<' ) ) {
				self::upgrade_19();
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '20', '<' ) ) {
				self::upgrade_20();
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '21', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_21' ), 20 ); // after tables exist
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '29', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_27' ), 27 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '31', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_30' ), 28 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '32', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_32' ), 29 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '38', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_38' ), 33 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '37', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_37' ), 32 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '35', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_35' ), 31 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '26', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_26' ), 26 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '23', '<' ) ) {
				add_action( 'init', array( __CLASS__, 'upgrade_23' ), 25 );
			}
			if ( version_compare( (string) get_option( 'soko_db_version' ), '22', '<' ) && get_option( 'soko_demo' ) ) {
				add_action( 'init', array( 'Soko_Demo', 'load_ops' ), 30 ); // sample data for the new screens, removed with the rest
			}
			self::activate();
		}
		if ( get_option( 'soko_flush' ) ) {
			delete_option( 'soko_flush' );
			add_action( 'init', 'flush_rewrite_rules', 99 );
		}
	}

	/**
	 * DB 35 (1.16.1): deposit invoices issued from a quotation whose project was already open were not linked to it,
	 * so their project costs did not show. Link each to its quotation's project, and give the project its invoice.
	 */
	/** DB 38 (1.20.0): the Careers page, kept in Site Studio like every other page. */
	public static function upgrade_38() {
		$site = get_option( 'soko_site' );
		if ( is_array( $site ) && empty( $site['pages']['careers'] ) ) {
			Soko_Sections::remember( $site, 'Before the Careers page was added' );
			$site['pages']['careers'] = Soko_Sections::careers_page();
			update_option( 'soko_site', $site, false );
			update_option( 'soko_flush', 1, false );
		}
		if ( ! get_option( 'soko_careers_roles' ) ) {
			update_option( 'soko_careers_roles', array(), false );
		}
	}

	/** DB 37 (1.18.0): cost categories for jobs that run several days and need extra hands or kit. */
	public static function upgrade_37() {
		$st = get_option( 'soko_settings', array() );
		if ( is_array( $st ) && ! empty( $st['expense_cats'] ) ) {
			foreach ( array( 'Casual labour', 'Accommodation (night out)', 'Equipment hire' ) as $c ) {
				if ( ! in_array( $c, (array) $st['expense_cats'], true ) ) {
					$st['expense_cats'][] = $c;
				}
			}
			update_option( 'soko_settings', $st, false );
		}
	}

	public static function upgrade_35() {
		global $wpdb;
		$D = soko_t( 'docs' );
		$wpdb->query( "UPDATE $D i JOIN $D q ON q.id = i.parent_id SET i.job_id = q.job_id WHERE i.type = 'invoice' AND q.type = 'quote' AND q.job_id > 0 AND i.job_id = 0" ); // phpcs:ignore
		$wpdb->query( 'UPDATE ' . soko_t( 'jobs' ) . " j JOIN $D i ON i.job_id = j.id AND i.type = 'invoice' AND i.status <> 'void' SET j.doc_id = i.id WHERE j.doc_id = 0" ); // phpcs:ignore
		// Small items bought in cash or M-Pesa for a project (nails, screws, wall plugs) need their own expense category.
		$st = get_option( 'soko_settings', array() );
		if ( is_array( $st ) && ! empty( $st['expense_cats'] ) && ! in_array( 'Project materials and accessories', (array) $st['expense_cats'], true ) ) {
			array_unshift( $st['expense_cats'], 'Project materials and accessories' );
			update_option( 'soko_settings', $st, false );
		}
		if ( class_exists( 'Soko_Accounts' ) ) {
			Soko_Accounts::flush();
		}
	}

	/**
	 * 1.9.9: the IT, training and transport sections take the site's picture-led look.
	 * A section is replaced only while it is exactly as 1.9.8 added it, so her edits stay.
	 */
	/**
	 * 1.10 (DB 20): wording from the 29 Nov call, new site sections, bank details and roles.
	 * Only exact old sentences are replaced and sections are added only when missing, so her own edits stay.
	 */
	/**
	 * DB 21: job costing, operations and currency.
	 * - New accounts take their usual codes unless the business already uses that code for something else;
	 *   then the next free code in the same range is used and remembered in acct_codes.
	 * - Existing quotations and invoices are linked to their job (job_id) so both deposit and balance count to it.
	 * - Existing documents and payments are in KES at rate 1. Old invoices are never job costed, so closed months keep their figures.
	 */
	/** DB 23: the support line for other solar companies has its own section on the Services page (added once, after transport). */
	/** Truck offered for lease to logistics companies; the support line for other companies is taken off the site for now. */
	public static function upgrade_26() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages'] ) || get_option( 'soko_up26_done' ) ) {
			return;
		}
		Soko_Sections::remember( $site, 'Before truck wording and support line removal' );
		$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$fix  = str_replace(
			array( '"title":"Logistics for solar products","text":"Delivery to site for our projects. Logistics and moving companies: ask us about partnering.","link":"/contact/","cta":"Ask about partnering"' ),
			array( '"title":"Delivery and logistics","text":"We deliver to site for our own projects. Logistics and moving companies can lease our truck.","link":"/contact/","cta":"Ask about leasing"' ),
			$json
		);
		if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
			$site = json_decode( $fix, true );
		}
		if ( ! empty( $site['pages']['services']['sections'] ) ) {
			$site['pages']['services']['sections'] = array_values( array_filter( $site['pages']['services']['sections'], function ( $x ) { return ! ( isset( $x['id'] ) && 'services-partners' === $x['id'] ); } ) );
		}
		update_option( 'soko_site', $site, false );
		update_option( 'soko_up26_done', 1, false );
	}

	/** Truck card reworded. */
	public static function upgrade_27() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages'] ) ) {
			return;
		}
		$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$new  = '"title":"Logistics and transport","text":"Safe transport of solar equipment and project materials, with loading and offloading handled by our own team.","link":"/contact/","cta":"Learn more"';
		$fix  = str_replace(
			array(
				'"title":"Delivery and logistics","text":"We deliver to site for our own projects. Logistics and moving companies can lease our truck.","link":"/contact/","cta":"Ask about leasing"',
				'"title":"Delivery and truck hire","text":"Our own truck delivers every system we supply to site. Logistics and moving companies can also hire it on long-term contracts.","link":"/contact/","cta":"Enquire about truck hire"',
				'"title":"Logistics","text":"Need help moving equipment or goods? Talk to us about transport and logistics.","link":"/contact/","cta":"Talk to us"',
				'"title":"Logistics for solar products","text":"Delivery to site for our projects. Logistics and moving companies: ask us about partnering.","link":"/contact/","cta":"Ask about partnering"',
			),
			array( $new, $new, $new, $new ),
			$json
		);
		if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
			Soko_Sections::remember( $site, 'Before truck card rewording' );
			update_option( 'soko_site', json_decode( $fix, true ), false );
		}
	}

	/** DB 31: puts back the 24/7 support card that DB 30 reworded by mistake. */
	public static function upgrade_30() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages'] ) ) {
			return;
		}
		$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$fix  = str_replace( '"title":"Support after installation","text":"Call or WhatsApp us and we fix it by phone or with a visit."', '"title":"Calls answered 24/7","text":"Our support line is answered day and night."', $json );
		if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
			Soko_Sections::remember( $site, 'Before 24/7 card restored' );
			update_option( 'soko_site', json_decode( $fix, true ), false );
		}
	}

	/** DB 32: training card gets the intake details from 29 Nov (where, what to bring). */
	public static function upgrade_32() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages'] ) ) {
			return;
		}
		$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$fix  = str_replace( '"text":"Learn hands-on how every job is done, with our solar trainers. Safety gear and a certificate of completion are provided."', '"text":"Three months at our offices, learning hands-on how every job is done. Bring your academic certificates and testimonials when you apply. Safety gear and a certificate of completion are provided."', $json );
		if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
			Soko_Sections::remember( $site, 'Before training card details' );
			update_option( 'soko_site', json_decode( $fix, true ), false );
		}
	}

	public static function upgrade_23() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages']['services']['sections'] ) || get_option( 'soko_up23_done' ) ) {
			return;
		}
		foreach ( $site['pages']['services']['sections'] as $sec ) {
			if ( isset( $sec['id'] ) && 'services-partners' === $sec['id'] ) {
				update_option( 'soko_up23_done', 1, false );
				return;
			}
		}
		Soko_Sections::remember( $site, 'Before the support line section' );
		$list = $site['pages']['services']['sections'];
		$at   = count( $list );
		if ( $at && isset( $list[ $at - 1 ]['type'] ) && 'cta_band' === $list[ $at - 1 ]['type'] ) {
			$at--; // keep the closing call-to-action last
		}
		array_splice( $site['pages']['services']['sections'], $at, 0, array( Soko_Sections::partner_support() ) );
		if ( ! empty( $site['pages']['training']['sections'] ) && ! in_array( 'training-alumni', wp_list_pluck( $site['pages']['training']['sections'], 'id' ), true ) ) {
			$at = count( $site['pages']['training']['sections'] ) - 1;
			foreach ( $site['pages']['training']['sections'] as $i => $sec ) {
				if ( isset( $sec['id'] ) && in_array( $sec['id'], array( 'training-live', 'training-programmes' ), true ) ) {
					$at = $i;
				}
			}
			array_splice( $site['pages']['training']['sections'], $at + 1, 0, array( Soko_Sections::training_alumni() ) );
		}
		update_option( 'soko_site', $site, false );
		update_option( 'soko_up23_done', 1, false );
	}

	public static function upgrade_21() {
		global $wpdb;
		if ( get_option( 'soko_up21_done' ) ) {
			return;
		}
		$custom = array_map( 'strval', array_keys( (array) get_option( 'soko_custom_accounts', array() ) ) );
		$exp    = array_map( 'strval', array_values( (array) get_option( 'soko_expense_accounts', array() ) ) );
		$taken  = array_merge( $custom, $exp );
		$codes  = (array) soko_setting( 'acct_codes', array() );
		$want   = array( 'bank_usd' => array( '1021', 1021, 1099 ), 'wip' => array( '1210', 1210, 1299 ), 'advance' => array( '2250', 2250, 2299 ), 'claims' => array( '2400', 2400, 2499 ), 'fx' => array( '4960', 4960, 4999 ), 'equip_loss' => array( '5150', 5150, 5199 ) );
		$base   = array();
		foreach ( Soko_Accounts::base() as $a ) {
			if ( ! isset( $want[ $a[3] ] ) ) {
				$base[] = (string) $a[0];
			}
		}
		foreach ( $want as $key => $w ) {
			if ( isset( $codes[ $key ] ) ) {
				continue;
			}
			$c = (int) $w[0];
			while ( $c <= $w[2] && ( in_array( (string) $c, $taken, true ) || in_array( (string) $c, $base, true ) ) ) {
				$c++;
			}
			if ( (string) $c !== $w[0] && $c <= $w[2] ) {
				$codes[ $key ] = (string) $c;
			}
			$taken[] = (string) $c;
		}
		Soko_Settings::save( array( 'acct_codes' => $codes ) );

		$D = soko_t( 'docs' );
		$J = soko_t( 'jobs' );
		foreach ( (array) $wpdb->get_results( "SELECT id, doc_id FROM $J WHERE doc_id > 0", ARRAY_A ) as $j ) { // phpcs:ignore
			$did = (int) $j['doc_id'];
			$par = (int) $wpdb->get_var( $wpdb->prepare( "SELECT parent_id FROM $D WHERE id = %d", $did ) ); // phpcs:ignore
			$ids = array_filter( array( $did, $par ) );
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $D WHERE parent_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ') AND type IN (%s,%s)', 'quote', 'invoice' ) ) as $c ) { // phpcs:ignore
				$ids[] = (int) $c;
			}
			$wpdb->query( "UPDATE $D SET job_id = " . (int) $j['id'] . ' WHERE job_id = 0 AND id IN (' . implode( ',', array_map( 'intval', array_unique( $ids ) ) ) . ')' ); // phpcs:ignore
		}
		foreach ( array( 'docs', 'payments', 'expenses' ) as $t ) {
			$wpdb->query( 'UPDATE ' . soko_t( $t ) . " SET currency = 'KES' WHERE currency = '' OR currency IS NULL" ); // phpcs:ignore
			$wpdb->query( 'UPDATE ' . soko_t( $t ) . ' SET rate = 1 WHERE rate = 0 OR rate IS NULL' ); // phpcs:ignore
		}
		// Expenses recorded before claims existed are paid expenses.
		$wpdb->query( 'UPDATE ' . soko_t( 'expenses' ) . " SET status = 'Paid' WHERE status = '' OR status IS NULL" ); // phpcs:ignore
		update_option( 'soko_up21_done', 1, false );
		Soko_Accounts::flush();
	}

	public static function upgrade_20() {
		$site = get_option( 'soko_site' );
		if ( is_array( $site ) && ! empty( $site['pages'] ) ) {
			$orig = $site;
			$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$swap = array(
				'For students and graduates of technical schools and colleges, aged 18 and over.' => 'For technicians from school and technical colleges, aged 18 and over.',
				'For students and graduates of technical schools and colleges.' => 'For technicians from school and technical colleges.',
				'You learn on real solar and IT jobs, alongside the technicians who do them every day.' => 'You learn hands-on how every job is done, with our trainers.',
				'for students and graduates of technical schools and colleges.' => 'for technicians from school and technical colleges.',
				'"title":"Logistics","text":"We transport solar products with our own truck.","link":"/services/#transport","cta":"Request transport"' => '"title":"Logistics for solar products","text":"Delivery to site for our projects. Logistics and moving companies: ask us about partnering.","link":"/contact/","cta":"Ask about partnering"',
			);
			$fix = str_replace( array_keys( $swap ), array_values( $swap ), $json );
			$changed = false;
			if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
				$site    = json_decode( $fix, true );
				$changed = true;
			}
			$has = function ( $id ) use ( &$site ) {
				foreach ( $site['pages'] as $pg ) {
					foreach ( (array) ( isset( $pg['sections'] ) ? $pg['sections'] : array() ) as $x ) {
						if ( isset( $x['id'] ) && $id === $x['id'] ) {
							return true;
						}
					}
				}
				return false;
			};
			// Put a section after the first section with one of these ids (or of this type), or at the end before the last band.
			$add = function ( $slug, $sec, $after_ids, $after_type = '' ) use ( &$site, &$changed, $has ) {
				if ( $has( $sec['id'] ) || ! isset( $site['pages'][ $slug ]['sections'] ) ) {
					return;
				}
				$list = $site['pages'][ $slug ]['sections'];
				$at   = -1;
				foreach ( $list as $i => $x ) {
					if ( ( isset( $x['id'] ) && in_array( $x['id'], (array) $after_ids, true ) ) || ( $after_type && $after_type === ( isset( $x['type'] ) ? $x['type'] : '' ) && $at < 0 ) ) {
						$at = $i;
						if ( isset( $x['id'] ) && in_array( $x['id'], (array) $after_ids, true ) ) {
							break;
						}
					}
				}
				if ( $at < 0 ) {
					$at = max( 0, count( $list ) - 2 );
				}
				array_splice( $site['pages'][ $slug ]['sections'], $at + 1, 0, array( $sec ) );
				$changed = true;
			};
			$add( 'training', Soko_Sections::training_programmes(), array( 'training-hero' ) );
			foreach ( Soko_Sections::training_page()['sections'] as $x ) {
				if ( 'training-live' === $x['id'] ) {
					$add( 'training', $x, array( 'training-programmes' ) );
				}
			}
			$add( 'home', Soko_Sections::support_band( 'home-support' ), array(), 'services' );
			$add( 'home', Soko_Sections::certs_band( 'home-certs' ), array( 'home-training' ) );
			$add( 'about', Soko_Sections::certs_band( 'about-certs' ), array( 'about-training' ) );
			$add( 'contact', Soko_Sections::paycard( 'contact-pay' ), array(), 'contact' );
			// The public transport request form is switched off (not deleted), so Site Studio can bring it back.
			foreach ( $site['pages'] as $slug => $pg ) {
				foreach ( (array) ( isset( $pg['sections'] ) ? $pg['sections'] : array() ) as $i => $x ) {
					if ( isset( $x['id'] ) && 'services-transport' === $x['id'] && ! empty( $x['on'] ) ) {
						$site['pages'][ $slug ]['sections'][ $i ]['on'] = 0;
						$changed = true;
					}
				}
			}
			if ( isset( $site['pages']['training']['desc'] ) && 'Three months of hands-on technical training in solar and IT work for students and graduates of technical schools and colleges.' === $site['pages']['training']['desc'] ) {
				$site['pages']['training']['desc'] = 'Three months of hands-on technical training in solar and IT work for technicians from school and technical colleges.';
				$changed = true;
			}
			if ( $changed ) {
				if ( method_exists( 'Soko_Sections', 'remember' ) ) {
					Soko_Sections::remember( $orig, 'Before the 30 November update' );
				}
				update_option( 'soko_site', $site, false );
				update_option( 'soko_site_ver', (string) microtime( true ), false );
			}
		}
		// Bank details from the account details she sent; only empty fields are filled.
		$st = get_option( 'soko_settings' );
		if ( is_array( $st ) ) {
			$bank = isset( $st['bank'] ) && is_array( $st['bank'] ) ? $st['bank'] : array();
			foreach ( array( 'name' => 'I&M Bank', 'account_name' => 'Dynamic Smart Systems Ltd', 'account' => '00905909586350', 'branch' => 'Panari', 'bank_code' => '57', 'branch_code' => '009', 'swift' => 'IMBLKENA' ) as $k => $v ) {
				if ( empty( $bank[ $k ] ) ) {
					$bank[ $k ] = $v;
				}
			}
			$st['bank'] = $bank;
			$usd = isset( $st['bank_usd'] ) && is_array( $st['bank_usd'] ) ? $st['bank_usd'] : array();
			foreach ( array( 'name' => 'I&M Bank', 'account_name' => 'Dynamic Smart Systems Limited (USD)', 'account' => '00905909581250', 'branch' => 'Panari', 'bank_code' => '57', 'branch_code' => '009', 'swift' => 'IMBLKENA' ) as $k => $v ) {
				if ( empty( $usd[ $k ] ) ) {
					$usd[ $k ] = $v;
				}
			}
			$st['bank_usd'] = $usd;
			update_option( 'soko_settings', $st, false );
		}
	}

	public static function upgrade_19() {
		$site = get_option( 'soko_site' );
		if ( ! is_array( $site ) || empty( $site['pages'] ) ) {
			return;
		}
		$was = array(
			'it-hero' => '9d7d25f20cbbe5f730b8d6dd96bbe35f',
			'it-services' => '946c1205b6d4eecda9a8eb2de1c4aa43',
			'it-steps' => '87bbc36f97745985a9931397d0ba5554',
			'it-brands' => '9e3c19cf8091f09582a98c9b909cb8a2',
			'it-form' => '58884fdecbb3127c74a3497159385408',
			'training-hero' => '32740601596db310d43aea242a217c74',
			'training-who' => 'ba060a9845642f7fcbd6e94e9e700602',
			'training-learn' => '787d30fcf77c892ef433617665cbd766',
			'training-steps' => 'ee95567ca342d5178ebbb522c48ffab9',
			'training-end' => '1cfe244edcc63f1b2ea01e20239c03fd',
			'training-faq' => '35de6b2ff54c64f900e4cb345383d2ab',
			'training-form' => '89d159ad0236a4cd6dd35692e20a6bab',
			'home-training' => 'b8511eec6046cd5216f5d6aa09acb003',
			'about-training' => 'b8511eec6046cd5216f5d6aa09acb003',
			'services-transport' => 'a67ca6ea6d9d0c9c537457f96754aa27',
		);
		$now = array();
		foreach ( array( Soko_Sections::it_page(), Soko_Sections::training_page() ) as $pg ) {
			foreach ( $pg['sections'] as $x ) {
				$now[ $x['id'] ] = $x;
			}
		}
		$now['home-training']      = Soko_Sections::training_band( 'home-training' );
		$now['about-training']     = Soko_Sections::training_band( 'about-training' );
		$now['services-transport'] = Soko_Sections::transport_section();
		// The address as it is printed on the company's own documents, where 1.9.8 filled it in and it hasn't been changed.
		$st = get_option( 'soko_settings' );
		if ( is_array( $st ) && isset( $st['address'] ) && 'Genesis House, 1st Floor, Eastern Bypass, Utawala. P.O. Box 51225 – 00100, Nairobi' === $st['address'] ) {
			$st['address'] = 'Genesis House, 1st Floor, Eastern Bypass, Utawala, P.O. Box 51225 – 00100, Nairobi, Kenya';
			update_option( 'soko_settings', $st, false );
		}
		$cats = get_option( 'soko_categories' );
		if ( is_array( $cats ) ) {
			$ids = wp_list_pluck( $cats, 'id' );
			foreach ( self::it_categories() as $c ) {
				if ( ! in_array( $c['id'], $ids, true ) && ! in_array( strtolower( $c['name'] ), array_map( 'strtolower', wp_list_pluck( $cats, 'name' ) ), true ) ) {
					$cats[] = $c;
				}
			}
			update_option( 'soko_categories', $cats, false );
		}
		$orig    = $site;
		$changed = false;
		// Two drawing-led sections on the IT page, after the service cards, if the page has neither.
		if ( isset( $site['pages']['it-solutions']['sections'] ) ) {
			$ids = wp_list_pluck( $site['pages']['it-solutions']['sections'], 'id' );
			if ( ! in_array( 'it-security', $ids, true ) && ! in_array( 'it-cloud', $ids, true ) ) {
				$at = array_search( 'it-services', $ids, true );
				$add = array();
				foreach ( Soko_Sections::it_page()['sections'] as $x ) {
					if ( in_array( $x['id'], array( 'it-security', 'it-cloud' ), true ) ) {
						$add[] = $x;
					}
				}
				array_splice( $site['pages']['it-solutions']['sections'], false === $at ? count( $ids ) : $at + 1, 0, $add );
				$changed = true;
			}
		}
		// 1.9.8 said deliveries go "with our own truck"; most go by courier, so the strip goes back to what it said before.
		$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$fix  = str_replace( '"title":"Countrywide delivery","text":"and installation, with our own truck"', '"title":"Countrywide delivery","text":"and installation"', $json );
		if ( $fix !== $json && is_array( json_decode( $fix, true ) ) ) {
			$site    = json_decode( $fix, true );
			$changed = true;
		}
		// The logistics card says what it does.
		foreach ( $site['pages'] as $slug => $pg ) {
			foreach ( (array) ( isset( $pg['sections'] ) ? $pg['sections'] : array() ) as $i => $x ) {
				if ( 'services' !== ( isset( $x['type'] ) ? $x['type'] : '' ) || empty( $x['props']['items'] ) ) {
					continue;
				}
				foreach ( $x['props']['items'] as $j => $it ) {
					if ( isset( $it['link'], $it['title'] ) && '/services/#transport' === $it['link'] && 'Logistics' === $it['title'] && empty( $it['cta'] ) ) {
						$site['pages'][ $slug ]['sections'][ $i ]['props']['items'][ $j ]['cta'] = 'Request transport';
						$changed = true;
					}
				}
			}
		}
		foreach ( $site['pages'] as $slug => $pg ) {
			foreach ( (array) ( isset( $pg['sections'] ) ? $pg['sections'] : array() ) as $i => $x ) {
				$id = isset( $x['id'] ) ? $x['id'] : '';
				if ( ! isset( $was[ $id ], $now[ $id ] ) || md5( wp_json_encode( isset( $x['props'] ) ? $x['props'] : array() ) ) !== $was[ $id ] ) {
					continue;
				}
				$new       = $now[ $id ];
				$new['on'] = isset( $x['on'] ) ? $x['on'] : $new['on'];
				$site['pages'][ $slug ]['sections'][ $i ] = $new;
				$changed = true;
			}
		}
		if ( $changed ) {
			if ( method_exists( 'Soko_Sections', 'remember' ) ) {
				Soko_Sections::remember( $orig, 'Before the IT, training and transport design update' );
			}
			update_option( 'soko_site', $site, false );
			update_option( 'soko_site_ver', (string) microtime( true ), false );
		}
	}

	/**
	 * IT, logistics, training and the new quotation and invoice details. Safe to run twice:
	 * it only fills what is empty or still exactly as 1.9.7 shipped it, and only adds what is missing.
	 */
	public static function upgrade_18() {
		global $wpdb;
		self::tables();
		if ( false === get_option( 'soko_snapshot_18', false ) ) {
			add_option( 'soko_snapshot_18', array( 'at' => current_time( 'mysql' ), 'site' => get_option( 'soko_site' ), 'settings' => get_option( 'soko_settings' ) ), '', 'no' );
		}

		// Settings: read what is stored, not merged defaults.
		$st = get_option( 'soko_settings' );
		if ( is_array( $st ) ) {
			$fill = function ( $k, $old, $new ) use ( &$st ) {
				if ( ! array_key_exists( $k, $st ) || '' === $st[ $k ] || in_array( $st[ $k ], (array) $old, true ) ) {
					$st[ $k ] = $new;
				}
			};
			$fill( 'address', array( 'P.O. Box 51225 – 00100, Nairobi' ), 'Genesis House, 1st Floor, Eastern Bypass, Utawala, P.O. Box 51225 – 00100, Nairobi, Kenya' );
			$fill( 'email', array( 'dynamicsmartsystems@gmail.com' ), 'support@dynamicsmartsystems.com' );
			$fill( 'website', array(), 'dynamicsmartsystems.com' );
			$fill( 'legal_name', array(), 'Dynamic Smart Systems Ltd' );
			$fill( 'payment_terms', array(), 'COD' );
			$fill( 'cheques_to', array(), 'Dynamic Smart Systems Ltd' );
			$fill( 'certifications', array(), "ISO 9001:2015|Quality management\nISO 14001:2015|Environmental management\nISO 45001:2018|Occupational health and safety" );
			$fill( 'acct_transport', array(), '4020' );
			$fill( 'invoice_note', array( 'Thank you for choosing Dynamic Smart Systems. Goods remain the property of Dynamic Smart Systems until paid in full.' ), 'Thank you for your business! Goods remain the property of Dynamic Smart Systems until paid in full.' );
			if ( isset( $st['quote_valid'] ) && 14 === (int) $st['quote_valid'] ) {
				$st['quote_valid'] = 3;
			}
			$bk = isset( $st['bank'] ) && is_array( $st['bank'] ) ? $st['bank'] : array();
			if ( empty( $bk['account'] ) ) {
				$bk = array_merge( $bk, array( 'name' => 'I&M Bank', 'branch' => isset( $bk['branch'] ) ? $bk['branch'] : '', 'account_name' => 'Dynamic Smart Systems Ltd', 'account' => '00905909586350' ) );
			}
			if ( empty( $bk['paybill'] ) ) {
				$bk['paybill']         = '542542';
				$bk['paybill_account'] = '112288';
			}
			$st['bank'] = $bk;
			unset( $st['warranty_note'] );
			update_option( 'soko_settings', $st, false );
		}

		// Shop warranties follow her note where they are still as first set up.
		$P   = soko_t( 'products' );
		$war = array(
			array( 'lithium', '6 years', '10 years' ),
			array( 'hybrid', '3 years', '2 years' ),
			array( 'hybrid', '5 years', '2 years' ),
			array( 'gridtie', '5 years', '2 years' ),
			array( 'kits', '5 yr inverter · 6 yr battery', '2 yr inverter · 10 yr battery' ),
		);
		foreach ( $war as $w ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $P SET warranty = %s WHERE cat = %s AND warranty = %s", $w[2], $w[0], $w[1] ) ); // phpcs:ignore
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $P SET warranty = '' WHERE warranty = %s", '1 year' ) ); // phpcs:ignore

		// Delivery charges on website orders count as transport income.
		$cats = get_option( 'soko_categories' );
		if ( is_array( $cats ) ) {
			foreach ( $cats as &$c ) {
				if ( empty( $c['income'] ) ) {
					$c['income'] = '4000';
				}
			}
			unset( $c );
			update_option( 'soko_categories', $cats, false );
		}

		// Website: new pages, menu items and sections, added only if missing.
		$site = get_option( 'soko_site' );
		if ( is_array( $site ) && ! empty( $site['pages'] ) ) {
			$before = wp_json_encode( $site );
			$orig   = $site;
			$has = function ( $secs, $id ) {
				foreach ( (array) $secs as $x ) {
					if ( isset( $x['id'] ) && $x['id'] === $id ) {
						return true;
					}
				}
				return false;
			};
			$insert_after = function ( &$secs, $type, $section ) {
				$at = -1;
				foreach ( (array) $secs as $i => $x ) {
					if ( isset( $x['type'] ) && $x['type'] === $type ) {
						$at = $i;
						break;
					}
				}
				if ( $at < 0 ) {
					foreach ( (array) $secs as $i => $x ) {
						if ( isset( $x['type'] ) && 'cta_band' === $x['type'] ) {
							$at = $i - 1;
						}
					}
				}
				array_splice( $secs, $at < 0 ? count( $secs ) : $at + 1, 0, array( $section ) );
			};
			if ( empty( $site['pages']['it-solutions'] ) ) {
				$site['pages']['it-solutions'] = Soko_Sections::it_page();
			}
			if ( empty( $site['pages']['training'] ) ) {
				$site['pages']['training'] = Soko_Sections::training_page();
			}
			foreach ( array( 'home' => array( 'steps', 'home-training' ), 'about' => array( 'columns', 'about-training' ) ) as $pg => $w ) {
				if ( isset( $site['pages'][ $pg ]['sections'] ) && ! $has( $site['pages'][ $pg ]['sections'], $w[1] ) ) {
					$insert_after( $site['pages'][ $pg ]['sections'], $w[0], Soko_Sections::training_band( $w[1] ) );
				}
			}
			if ( isset( $site['pages']['services']['sections'] ) && ! $has( $site['pages']['services']['sections'], 'services-transport' ) ) {
				$insert_after( $site['pages']['services']['sections'], 'steps', Soko_Sections::transport_section() );
			}
			foreach ( array( 'home', 'services' ) as $pg ) {
				foreach ( (array) ( isset( $site['pages'][ $pg ]['sections'] ) ? $site['pages'][ $pg ]['sections'] : array() ) as $i => $x ) {
					if ( 'services' !== ( isset( $x['type'] ) ? $x['type'] : '' ) || empty( $x['props']['items'] ) ) {
						continue;
					}
					$items = $x['props']['items'];
					$links = wp_list_pluck( $items, 'link' );
					foreach ( $items as $j => $it ) {
						if ( isset( $it['link'], $it['title'] ) && '/shop/cctv/' === $it['link'] && 'IT and security' === $it['title'] && 'Solar CCTV, networking and IT consultancy for offices and remote sites.' === ( isset( $it['text'] ) ? $it['text'] : '' ) ) {
							$items[ $j ]['title'] = 'IT solutions';
							$items[ $j ]['text']  = 'Cybersecurity, cloud backup, Microsoft 365, IT support and CCTV, with Microsoft, Sophos, Acronis and HP.';
							$items[ $j ]['link']  = '/it-solutions/';
						}
					}
					if ( ! in_array( '/services/#transport', $links, true ) ) {
						$items[] = Soko_Sections::logistics_item();
					}
					$site['pages'][ $pg ]['sections'][ $i ]['props']['items'] = $items;
				}
			}
			// Menus.
			$menu = isset( $site['header']['menu'] ) ? (array) $site['header']['menu'] : array();
			if ( ! in_array( '/it-solutions/', wp_list_pluck( $menu, 'link' ), true ) ) {
				$at = count( $menu );
				foreach ( $menu as $i => $m ) {
					if ( isset( $m['link'] ) && '/services/' === $m['link'] ) {
						$at = $i + 1;
					}
				}
				array_splice( $menu, $at, 0, array( array( 'label' => 'IT solutions', 'link' => '/it-solutions/' ) ) );
				$site['header']['menu'] = $menu;
			}
			$util = isset( $site['header']['utility'] ) ? (array) $site['header']['utility'] : array();
			if ( ! in_array( '/training/', wp_list_pluck( $util, 'link' ), true ) ) {
				$at = count( $util );
				foreach ( $util as $i => $m ) {
					if ( isset( $m['link'] ) && '/projects/' === $m['link'] ) {
						$at = $i + 1;
					}
				}
				array_splice( $util, $at, 0, array( array( 'label' => 'Training', 'link' => '/training/' ) ) );
				$site['header']['utility'] = $util;
			}
			// Wording that is still exactly as first written.
			$map  = array(
				'Once we confirm your order, pay by mobile money, bank transfer, card or cash, using your order or invoice number as the reference. You get an official receipt as soon as the payment is confirmed. For larger projects we take a deposit to start and the balance on handover.' => 'Once we confirm your order, pay by M-Pesa, bank transfer, cash or cheque. For bank transfers, use your order or invoice number as the reference. You get an official receipt as soon as the payment is confirmed. For larger projects we ask for an advance to start and the balance on completion.',
			);
			$json = wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$new  = str_replace( array_keys( $map ), array_values( $map ), $json );
			$dec  = json_decode( $new, true );
			if ( is_array( $dec ) ) {
				$site = $dec;
			}
			if ( wp_json_encode( $site ) !== $before ) {
				if ( method_exists( 'Soko_Sections', 'remember' ) ) {
					Soko_Sections::remember( $orig, 'Before adding IT solutions, logistics and training' );
				}
				update_option( 'soko_site', $site, false );
				update_option( 'soko_site_ver', (string) microtime( true ), false );
			}
		}
		update_option( 'soko_flush', 1, false );
	}

	public static function tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = 'soko_t';
		$sql = array();
		$sql[] = 'CREATE TABLE ' . $t( 'products' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sku varchar(60) NOT NULL DEFAULT '',
			slug varchar(160) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			cat varchar(60) NOT NULL DEFAULT '',
			brand varchar(80) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'product',
			price decimal(14,2) NOT NULL DEFAULT 0,
			was decimal(14,2) NOT NULL DEFAULT 0,
			cost decimal(14,2) NOT NULL DEFAULT 0,
			stock decimal(12,2) NOT NULL DEFAULT 0,
			reorder decimal(12,2) NOT NULL DEFAULT 0,
			unit varchar(20) NOT NULL DEFAULT 'pc',
			runs varchar(255) NOT NULL DEFAULT '',
			description longtext NULL,
			specs longtext NULL,
			images longtext NULL,
			warranty varchar(120) NOT NULL DEFAULT '',
			tag varchar(40) NOT NULL DEFAULT '',
			watts decimal(10,2) NOT NULL DEFAULT 0,
			kwh decimal(10,2) NOT NULL DEFAULT 0,
			install_fee decimal(14,2) NOT NULL DEFAULT 0,
			offer_price decimal(14,2) NOT NULL DEFAULT 0,
			offer_qty decimal(12,2) NOT NULL DEFAULT 0,
			offer_left decimal(12,2) NOT NULL DEFAULT 0,
			offer_ends date NULL,
			parts longtext NULL,
			min_price decimal(14,2) NOT NULL DEFAULT 0,
			featured tinyint(1) NOT NULL DEFAULT 0,
			visible tinyint(1) NOT NULL DEFAULT 1,
			vatable tinyint(1) NOT NULL DEFAULT 1,
			sort int(11) NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			KEY slug (slug),
			KEY cat (cat)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'customers' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			type varchar(30) NOT NULL DEFAULT 'Home',
			phone varchar(30) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			kra varchar(30) NOT NULL DEFAULT '',
			county varchar(60) NOT NULL DEFAULT '',
			address varchar(255) NOT NULL DEFAULT '',
			notes text NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY phone (phone)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'docs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			currency varchar(3) NOT NULL DEFAULT 'KES',
			rate decimal(14,6) NOT NULL DEFAULT 1,
			job_costed tinyint(1) NOT NULL DEFAULT 0,
			type varchar(20) NOT NULL DEFAULT 'invoice',
			number varchar(40) NOT NULL DEFAULT '',
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'draft',
			source varchar(20) NOT NULL DEFAULT 'desk',
			date date NULL,
			due date NULL,
			subtotal decimal(14,2) NOT NULL DEFAULT 0,
			vat decimal(14,2) NOT NULL DEFAULT 0,
			total decimal(14,2) NOT NULL DEFAULT 0,
			paid decimal(14,2) NOT NULL DEFAULT 0,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			fulfil varchar(20) NOT NULL DEFAULT '',
			notes text NULL,
			meta longtext NULL,
			token varchar(40) NOT NULL DEFAULT '',
			etims_status varchar(20) NOT NULL DEFAULT '',
			etims_ref varchar(80) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			delivered date NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			KEY number (number),
			KEY type (type),
			KEY customer_id (customer_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'lines' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description varchar(255) NOT NULL DEFAULT '',
			qty decimal(12,2) NOT NULL DEFAULT 1,
			price decimal(14,2) NOT NULL DEFAULT 0,
			cost decimal(14,2) NOT NULL DEFAULT 0,
			vatable tinyint(1) NOT NULL DEFAULT 1,
			sort int(11) NOT NULL DEFAULT 0,
			unit varchar(20) NOT NULL DEFAULT '',
			income_account varchar(10) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY doc_id (doc_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'payments' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			currency varchar(3) NOT NULL DEFAULT 'KES',
			rate decimal(14,6) NOT NULL DEFAULT 1,
			amount_fx decimal(14,2) NOT NULL DEFAULT 0,
			method varchar(20) NOT NULL DEFAULT 'mpesa',
			code varchar(40) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			phone varchar(30) NOT NULL DEFAULT '',
			payer varchar(190) NOT NULL DEFAULT '',
			account_ref varchar(60) NOT NULL DEFAULT '',
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			receipt_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'unmatched',
			checkout_id varchar(80) NOT NULL DEFAULT '',
			raw longtext NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			received datetime NULL,
			PRIMARY KEY  (id),
			KEY code (code),
			KEY checkout_id (checkout_id),
			KEY doc_id (doc_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'stk' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			phone varchar(30) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			checkout_id varchar(80) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'sent',
			message varchar(255) NOT NULL DEFAULT '',
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY checkout_id (checkout_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'moves' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			qty decimal(12,2) NOT NULL DEFAULT 0,
			reason varchar(40) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			cost decimal(14,2) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'suppliers' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			contact varchar(120) NOT NULL DEFAULT '',
			phone varchar(30) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			kra varchar(30) NOT NULL DEFAULT '',
			notes text NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'purchases' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			number varchar(40) NOT NULL DEFAULT '',
			supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'ordered',
			date date NULL,
			expected date NULL,
			items longtext NULL,
			total decimal(14,2) NOT NULL DEFAULT 0,
			vat decimal(14,2) NOT NULL DEFAULT 0,
			paid decimal(14,2) NOT NULL DEFAULT 0,
			notes text NULL,
			received datetime NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			supplier_inv varchar(60) NOT NULL DEFAULT '',
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'expenses' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			cost_centre varchar(60) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			claimant bigint(20) unsigned NOT NULL DEFAULT 0,
			currency varchar(3) NOT NULL DEFAULT 'KES',
			rate decimal(14,6) NOT NULL DEFAULT 1,
			date date NULL,
			category varchar(80) NOT NULL DEFAULT '',
			description varchar(255) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			vat decimal(14,2) NOT NULL DEFAULT 0,
			method varchar(20) NOT NULL DEFAULT 'M-Pesa',
			reference varchar(60) NOT NULL DEFAULT '',
			supplier varchar(120) NOT NULL DEFAULT '',
			supplier_pin varchar(20) NOT NULL DEFAULT '',
			receipt varchar(255) NOT NULL DEFAULT '',
			petty_id bigint(20) unsigned NOT NULL DEFAULT 0,
			holder bigint(20) unsigned NOT NULL DEFAULT 0,
			paid_time varchar(8) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'petty' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			number varchar(20) NOT NULL DEFAULT '',
			kind varchar(12) NOT NULL DEFAULT '',
			holder bigint(20) unsigned NOT NULL DEFAULT 0,
			department varchar(80) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			method varchar(20) NOT NULL DEFAULT '',
			reference varchar(60) NOT NULL DEFAULT '',
			date date NULL,
			period_from date NULL,
			period_to date NULL,
			status varchar(20) NOT NULL DEFAULT '',
			counted decimal(14,2) NULL,
			expected decimal(14,2) NULL,
			approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_at datetime NULL,
			received_by bigint(20) unsigned NOT NULL DEFAULT 0,
			received_at datetime NULL,
			notes text NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY holder (holder)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'leads' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			phone varchar(30) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			source varchar(40) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'Solar',
			stage varchar(30) NOT NULL DEFAULT 'New',
			value decimal(14,2) NOT NULL DEFAULT 0,
			interest varchar(190) NOT NULL DEFAULT '',
			county varchar(60) NOT NULL DEFAULT '',
			notes text NULL,
			data longtext NULL,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			next_action date NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'jobs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kva decimal(10,2) NOT NULL DEFAULT 0,
			completed date NULL,
			sheet longtext NULL,
			labour_days decimal(8,2) NOT NULL DEFAULT 0,
			stage_at datetime NULL,
			title varchar(190) NOT NULL DEFAULT '',
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			stage varchar(30) NOT NULL DEFAULT 'Survey',
			techs varchar(190) NOT NULL DEFAULT '',
			date date NULL,
			location varchar(190) NOT NULL DEFAULT '',
			size varchar(60) NOT NULL DEFAULT '',
			checklist longtext NULL,
			notes text NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'events' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(190) NOT NULL DEFAULT '',
			kind varchar(30) NOT NULL DEFAULT 'Task',
			start datetime NULL,
			who varchar(190) NOT NULL DEFAULT '',
			location varchar(190) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			remind tinyint(1) NOT NULL DEFAULT 1,
			reminded tinyint(1) NOT NULL DEFAULT 0,
			done tinyint(1) NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY start (start)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'opps' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(40) NOT NULL DEFAULT '',
			source_ref varchar(120) NOT NULL DEFAULT '',
			ext_ref varchar(120) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'tender',
			title varchar(255) NOT NULL DEFAULT '',
			buyer varchar(190) NOT NULL DEFAULT '',
			category varchar(80) NOT NULL DEFAULT '',
			county varchar(60) NOT NULL DEFAULT '',
			published datetime NULL,
			closes datetime NULL,
			site_visit datetime NULL,
			est_value decimal(14,2) NOT NULL DEFAULT 0,
			fee decimal(14,2) NOT NULL DEFAULT 0,
			bid_security decimal(14,2) NOT NULL DEFAULT 0,
			validity int NOT NULL DEFAULT 0,
			agpo tinyint(1) NOT NULL DEFAULT 0,
			url varchar(500) NOT NULL DEFAULT '',
			docs text NULL,
			fit int NOT NULL DEFAULT 0,
			fit_why varchar(255) NOT NULL DEFAULT '',
			report text NULL,
			status varchar(20) NOT NULL DEFAULT 'New',
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			checklist text NULL,
			quote_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			result text NULL,
			notes text NULL,
			hash varchar(40) NOT NULL DEFAULT '',
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			KEY src (source,source_ref),
			KEY closes (closes),
			KEY hash (hash)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'odrafts' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			opp_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kind varchar(20) NOT NULL DEFAULT '',
			to_email varchar(255) NOT NULL DEFAULT '',
			subject varchar(255) NOT NULL DEFAULT '',
			body text NULL,
			status varchar(10) NOT NULL DEFAULT 'Draft',
			sent_by bigint(20) unsigned NOT NULL DEFAULT 0,
			sent_at datetime NULL,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'pwatch' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			seller varchar(120) NOT NULL DEFAULT '',
			side varchar(12) NOT NULL DEFAULT 'Competitor',
			status varchar(20) NOT NULL DEFAULT 'Watching',
			url varchar(500) NOT NULL DEFAULT '',
			last_price decimal(14,2) NOT NULL DEFAULT 0,
			last_checked datetime NULL,
			last_status varchar(12) NOT NULL DEFAULT '',
			fails int NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'pprices' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			watch_id bigint(20) unsigned NOT NULL DEFAULT 0,
			price decimal(14,2) NOT NULL DEFAULT 0,
			availability varchar(190) NOT NULL DEFAULT '',
			method varchar(10) NOT NULL DEFAULT 'manual',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			observed datetime NULL,
			PRIMARY KEY  (id),
			KEY watch (watch_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'licences' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			holder varchar(120) NOT NULL DEFAULT '',
			number varchar(80) NOT NULL DEFAULT '',
			expires date NULL,
			notes text NULL,
			reminded tinyint(1) NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'journal' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date date NULL,
			memo varchar(255) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			source varchar(20) NOT NULL DEFAULT 'manual',
			entries longtext NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY source (source)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'access' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			login varchar(60) NOT NULL DEFAULT '',
			event varchar(30) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			agent varchar(190) NOT NULL DEFAULT '',
			detail varchar(190) NOT NULL DEFAULT '',
			sid varchar(12) NOT NULL DEFAULT '',
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY created (created)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'activity' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(190) NOT NULL DEFAULT '',
			object varchar(60) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			agent varchar(190) NOT NULL DEFAULT '',
			sid varchar(12) NOT NULL DEFAULT '',
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'trainees' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			phone varchar(30) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			school varchar(190) NOT NULL DEFAULT '',
			course varchar(190) NOT NULL DEFAULT '',
			interest varchar(20) NOT NULL DEFAULT '',
			start_when varchar(60) NOT NULL DEFAULT '',
			stage varchar(30) NOT NULL DEFAULT 'Applied',
			notes text NULL,
			jobs longtext NULL,
			started date NULL,
			finished date NULL,
			quote text NULL,
			quote_ok tinyint(1) NOT NULL DEFAULT 0,
			cert_no varchar(30) NOT NULL DEFAULT '',
			consent datetime NULL,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'applicants' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			role varchar(160) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			phone varchar(30) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			location varchar(120) NOT NULL DEFAULT '',
			training varchar(190) NOT NULL DEFAULT '',
			experience varchar(60) NOT NULL DEFAULT '',
			licence varchar(80) NOT NULL DEFAULT '',
			about text NULL,
			cv varchar(120) NOT NULL DEFAULT '',
			stage varchar(30) NOT NULL DEFAULT 'New',
			rating tinyint(1) NOT NULL DEFAULT 0,
			interview datetime NULL,
			notes text NULL,
			consent datetime NULL,
			created datetime NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			KEY stage (stage)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'acct_log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			line_id bigint(20) unsigned NOT NULL DEFAULT 0,
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			old_account varchar(10) NOT NULL DEFAULT '',
			new_account varchar(10) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'bank_lines' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			currency varchar(3) NOT NULL DEFAULT 'KES',
			account varchar(10) NOT NULL DEFAULT '1020',
			date date NULL,
			description varchar(255) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			hash varchar(40) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			match_type varchar(20) NOT NULL DEFAULT '',
			match_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY hash (hash)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'equipment' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tag varchar(40) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			kind varchar(60) NOT NULL DEFAULT '',
			cond varchar(20) NOT NULL DEFAULT 'OK',
			value decimal(14,2) NOT NULL DEFAULT 0,
			holder varchar(120) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			out_at datetime NULL,
			due date NULL,
			notes text NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY tag (tag)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'equip_log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			equip_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(20) NOT NULL DEFAULT '',
			holder varchar(120) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			cond varchar(20) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY equip_id (equip_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'incidents' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(30) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			equip_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			qty decimal(12,2) NOT NULL DEFAULT 0,
			cost decimal(14,2) NOT NULL DEFAULT 0,
			supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
			purchase_id bigint(20) unsigned NOT NULL DEFAULT 0,
			person varchar(120) NOT NULL DEFAULT '',
			photo varchar(255) NOT NULL DEFAULT '',
			note text NULL,
			status varchar(30) NOT NULL DEFAULT 'Open',
			date date NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'tickets' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			number varchar(30) NOT NULL DEFAULT '',
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(120) NOT NULL DEFAULT '',
			phone varchar(30) NOT NULL DEFAULT '',
			problem text NULL,
			install_id bigint(20) unsigned NOT NULL DEFAULT 0,
			partner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			priority varchar(20) NOT NULL DEFAULT 'Normal',
			status varchar(20) NOT NULL DEFAULT 'Open',
			assigned varchar(120) NOT NULL DEFAULT '',
			source varchar(30) NOT NULL DEFAULT 'Phone',
			visit datetime NULL,
			findings text NULL,
			work_done text NULL,
			outcome varchar(30) NOT NULL DEFAULT '',
			log longtext NULL,
			closed datetime NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'reviews' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(20) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rating tinyint(1) NOT NULL DEFAULT 0,
			quality tinyint(1) NOT NULL DEFAULT 0,
			delivery tinyint(1) NOT NULL DEFAULT 0,
			price tinyint(1) NOT NULL DEFAULT 0,
			comment text NULL,
			name varchar(120) NOT NULL DEFAULT '',
			consent tinyint(1) NOT NULL DEFAULT 0,
			approved tinyint(1) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'sprices' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			item varchar(190) NOT NULL DEFAULT '',
			price decimal(14,2) NOT NULL DEFAULT 0,
			date date NULL,
			source varchar(20) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'installs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			code varchar(40) NOT NULL DEFAULT '',
			partner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data longtext NULL,
			optin tinyint(1) NOT NULL DEFAULT 0,
			next_service date NULL,
			reminded date NULL,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY code (code)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'surveys' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			lead_id bigint(20) unsigned NOT NULL DEFAULT 0,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data longtext NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			demo tinyint(1) NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id)
		) $c;";
		$sql[] = 'CREATE TABLE ' . $t( 'job_log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kind varchar(30) NOT NULL DEFAULT '',
			text varchar(255) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id)
		) $c;";
		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
	}

	public static function roles() {
		foreach ( soko_roles() as $role => $def ) {
			remove_role( $role );
			// Uploading photos is for roles that add them: website, expenses (receipts) and installations.
			$caps = array( 'read' => true, 'upload_files' => (bool) array_intersect( (array) $def[1], array( 'soko_site', 'soko_expenses', 'soko_jobs', 'soko_equipment', 'soko_support' ) ) );
			foreach ( $def[1] as $cap ) {
				$caps[ $cap ] = true;
			}
			add_role( $role, $def[0], $caps );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( soko_modules() as $m ) {
				$admin->add_cap( $m[1] );
			}
		}
	}

	/** Default categories used by the storefront mega menu and the Desk. */
	public static function default_categories() {
		return array_merge( self::base_categories(), self::it_categories() );
	}

	private static function base_categories() {
		return array(
			array( 'id' => 'kits', 'gallery' => array( 'soko:seed/proj-hoho.jpg', 'soko:seed/proj-bunyore.jpg', 'soko:seed/proj-karen.jpg' ), 'image' => 'soko:seed/proj-hoho.jpg', 'name' => 'Solar kits', 'icon' => 'kit', 'group' => 'Complete systems' ),
			array( 'id' => 'panels', 'gallery' => array( 'soko:stock/cat-panels.jpg', 'soko:stock/panel-2.jpg', 'soko:stock/panel-3.jpg' ), 'image' => 'soko:stock/cat-panels.jpg', 'name' => 'Solar panels', 'icon' => 'panel', 'group' => 'Generate' ),
			array( 'id' => 'hybrid', 'gallery' => array( 'soko:seed/prod-inverters.jpg', 'soko:seed/proj-hoho.jpg' ), 'image' => 'soko:seed/prod-inverters.jpg', 'name' => 'Hybrid inverters', 'icon' => 'inverter', 'group' => 'Convert' ),
			array( 'id' => 'gridtie', 'image' => 'soko:seed/proj-karen.jpg', 'name' => 'Grid-tie inverters', 'icon' => 'inverter', 'group' => 'Convert' ),
			array( 'id' => 'lithium', 'gallery' => array( 'soko:seed/prod-lithium.jpg', 'soko:seed/proj-bunyore.jpg' ), 'image' => 'soko:seed/prod-lithium.jpg', 'name' => 'Lithium batteries', 'icon' => 'battery', 'group' => 'Store energy' ),
			array( 'id' => 'gel', 'image' => 'soko:stock/cat-storage.jpg', 'name' => 'Gel batteries', 'icon' => 'battery', 'group' => 'Store energy' ),
			array( 'id' => 'stations', 'image' => 'soko:seed/prod-station.jpg', 'name' => 'Portable power stations', 'icon' => 'station', 'group' => 'Store energy' ),
			array( 'id' => 'heaters', 'gallery' => array( 'soko:seed/prod-heaters.jpg', 'soko:seed/team-heater.jpg', 'soko:seed/proj-domestic.jpg' ), 'image' => 'soko:seed/prod-heaters.jpg', 'name' => 'Solar water heaters', 'icon' => 'heater', 'group' => 'Water' ),
			array( 'id' => 'pumps', 'gallery' => array( 'soko:seed/prod-pump.jpg', 'soko:seed/proj-baraka.jpg' ), 'image' => 'soko:seed/prod-pump.jpg', 'name' => 'Solar water pumps', 'icon' => 'pump', 'group' => 'Water' ),
			array( 'id' => 'flood', 'gallery' => array( 'soko:stock/cat-flood.jpg', 'soko:seed/prod-streetlight.jpg' ), 'image' => 'soko:stock/cat-flood.jpg', 'name' => 'Solar floodlights', 'icon' => 'bulb', 'group' => 'Light and security' ),
			array( 'id' => 'street', 'gallery' => array( 'soko:stock/cat-street.jpg', 'soko:seed/team-street.jpg', 'soko:seed/prod-streetlight.jpg' ), 'image' => 'soko:stock/cat-street.jpg', 'name' => 'Solar street lights', 'icon' => 'street', 'group' => 'Light and security' ),
			array( 'id' => 'cctv', 'image' => 'soko:stock/cat-cctv.jpg', 'name' => 'Solar CCTV', 'icon' => 'cctv', 'group' => 'Light and security' ),
			array( 'id' => 'car', 'image' => 'soko:stock/cat-car.jpg', 'name' => 'Car batteries', 'icon' => 'carbat', 'group' => 'More' ),
			array( 'id' => 'acc', 'image' => 'soko:seed/prod-accessories.jpg', 'name' => 'Accessories', 'icon' => 'cable', 'group' => 'More' ),
			array( 'id' => 'services', 'gallery' => array( 'soko:seed/team-roof.jpg', 'soko:seed/team-crew.jpg' ), 'image' => 'soko:seed/team-roof.jpg', 'name' => 'Services', 'icon' => 'tools', 'group' => 'More' ),
		);
	}

	/** IT products and licences: sold through the Desk and booked to IT services income. Shown on the site only once they have products. */
	public static function it_categories() {
		return array(
			array( 'id' => 'it-hardware', 'name' => 'IT hardware', 'icon' => 'laptop', 'group' => 'More', 'income' => '4010', 'desk_only' => 1 ),
			array( 'id' => 'software', 'name' => 'Software and licences', 'icon' => 'apps', 'group' => 'More', 'income' => '4010', 'desk_only' => 1 ),
		);
	}

	/** The catalogue from the company profile. Prices are starting values to confirm in the Desk. */
	public static function seed_catalogue() {
		global $wpdb;
		$seed = 'soko:seed/';
		$p    = function ( $sku, $name, $cat, $price, $stock, $specs, $runs, $extra = array() ) use ( $seed ) {
			$row = array_merge(
				array(
					'sku'         => $sku,
					'slug'        => sanitize_title( $name ),
					'name'        => $name,
					'cat'         => $cat,
					'price'       => $price,
					'cost'        => round( $price * 0.64 ),
					'stock'       => $stock,
					'reorder'     => $price > 100000 ? 3 : ( $price > 30000 ? 6 : 15 ),
					'runs'        => $runs,
					'specs'       => wp_json_encode( $specs ),
					'images'      => '[]',
					'warranty'    => '',
					'visible'      => 1,
					'description' => '',
					'created'     => soko_now(),
					'updated'     => soko_now(),
				),
				$extra
			);
			if ( isset( $row['img'] ) ) {
				$row['images'] = wp_json_encode( array( $seed . $row['img'] ) );
				unset( $row['img'] );
			}
			return $row;
		};
		$rows = array(
			$p( 'KIT-3', '3 kW off-grid home kit', 'kits', 185000, 9, array( 'Panels' => '4 × 585 W mono', 'Inverter' => '3 kW off-grid, pure sine', 'Battery' => '5 kWh lithium', 'Includes' => 'Mounting, cables, breakers, surge protection' ), 'Lights, TV, fridge, Wi-Fi and laptops, day and night', array( 'tag' => 'Most popular', 'was' => 205000, 'featured' => 1, 'watts' => 3000, 'kwh' => 5, 'install_fee' => 21000, 'warranty' => '5 yr inverter · 6 yr battery' ) ),
			$p( 'KIT-5', '5 kW hybrid home kit', 'kits', 395000, 6, array( 'Panels' => '8 × 585 W mono', 'Inverter' => '5 kW hybrid', 'Battery' => '10 kWh lithium', 'Includes' => 'Mounting, protection, Wi-Fi monitoring' ), 'A full family home, including a water pump and an iron', array( 'watts' => 5000, 'kwh' => 10, 'install_fee' => 35000, 'warranty' => '5 yr inverter · 6 yr battery' ) ),
			$p( 'KIT-10', '10 kW commercial hybrid kit', 'kits', 890000, 3, array( 'Panels' => '18 × 585 W mono', 'Inverter' => '10 kW three-phase hybrid', 'Battery' => '15 kWh lithium', 'Includes' => 'Mounting, protection, monitoring' ), 'Bakeries, clinics, schools and small hotels', array( 'watts' => 10000, 'kwh' => 15, 'install_fee' => 70000, 'warranty' => '5 yr inverter · 6 yr battery' ) ),
			$p( 'PV-440', 'Mono solar panel 440 W', 'panels', 13800, 64, array( 'Power' => '440 W', 'Cells' => 'Mono PERC, half-cut', 'Efficiency' => '21.0%', 'Size' => '1722 × 1134 mm' ), 'About 1.8 kWh a day in Nairobi sun', array( 'watts' => 440, 'brand' => 'JA Solar', 'warranty' => '12 yr product · 25 yr output' ) ),
			$p( 'PV-585', 'Mono solar panel 585 W', 'panels', 17900, 120, array( 'Power' => '585 W', 'Cells' => 'Mono PERC, half-cut', 'Efficiency' => '22.6%', 'Size' => '2278 × 1134 mm' ), 'About 2.4 kWh a day in Nairobi sun', array( 'watts' => 585, 'brand' => 'JA Solar', 'tag' => 'Best seller', 'featured' => 1, 'warranty' => '12 yr product · 25 yr output' ) ),
			$p( 'PV-700', 'Bifacial solar panel 700 W', 'panels', 23500, 22, array( 'Power' => '700 W', 'Cells' => 'N-type bifacial', 'Efficiency' => '22.5%', 'Size' => '2384 × 1303 mm' ), 'Best for ground mounts and carports', array( 'watts' => 700, 'brand' => 'JA Solar', 'warranty' => '12 yr product · 30 yr output' ) ),
			$p( 'INV-H5', 'Hybrid inverter 5 kW, 48 V', 'hybrid', 78000, 18, array( 'Output' => '5 kW pure sine', 'Solar input' => '6.5 kW, 2 MPPT', 'Battery' => '48 V lithium or lead-acid', 'Monitoring' => 'Wi-Fi app' ), 'Runs a home on solar, battery and KPLC together', array( 'img' => 'prod-inverters.jpg', 'watts' => 5000, 'featured' => 1, 'install_fee' => 9000, 'warranty' => '3 years' ) ),
			$p( 'INV-V5', 'Victron MultiPlus-II 5 kVA', 'hybrid', 265000, 4, array( 'Output' => '4 kW continuous', 'Charger' => '70 A', 'Transfer' => 'Under 20 ms', 'Monitoring' => 'VRM portal' ), 'Premium backup for offices, clinics and data rooms', array( 'brand' => 'Victron Energy', 'watts' => 4000, 'install_fee' => 15000, 'warranty' => '5 years' ) ),
			$p( 'GTI-10', 'Grid-tie inverter 10 kW', 'gridtie', 145000, 7, array( 'Output' => '10 kW three-phase', 'MPPT' => '2 trackers', 'Efficiency' => '98.3%', 'Monitoring' => 'Wi-Fi app' ), 'Cuts daytime KPLC bills for businesses', array( 'watts' => 10000, 'install_fee' => 20000, 'warranty' => '5 years' ) ),
			$p( 'LI-5', 'Lithium battery 5 kWh', 'lithium', 135000, 26, array( 'Capacity' => '5.12 kWh', 'Voltage' => '51.2 V', 'Cycles' => '6,000 at 80% depth', 'Mount' => 'Wall or rack' ), 'About 18 hours of lights, TV, fridge and Wi-Fi', array( 'img' => 'prod-lithium.jpg', 'brand' => 'Lithium Valley', 'kwh' => 5.12, 'tag' => 'In demand', 'featured' => 1, 'install_fee' => 5000, 'warranty' => '6 years' ) ),
			$p( 'LI-10', 'Lithium battery 10 kWh', 'lithium', 245000, 11, array( 'Capacity' => '10.24 kWh', 'Voltage' => '51.2 V', 'Cycles' => '6,000 at 80% depth', 'Mount' => 'Floor stand' ), 'A full night for a family home', array( 'img' => 'prod-lithium.jpg', 'brand' => 'Lithium Valley', 'kwh' => 10.24, 'install_fee' => 7000, 'warranty' => '6 years' ) ),
			$p( 'GEL-200', 'Gel battery 200 Ah, 12 V', 'gel', 32000, 40, array( 'Capacity' => '200 Ah', 'Voltage' => '12 V', 'Cycles' => '1,200 at 50% depth', 'Type' => 'Deep-cycle gel' ), 'Budget backup for small systems', array( 'kwh' => 2.4 ) ),
			$p( 'PS-1', 'Portable power station 1 kWh', 'stations', 89000, 15, array( 'Battery' => '1 kWh built in', 'Inverter' => '200 W AC', 'Charging' => 'Solar, AC or car', 'Uses' => 'Home backup, outdoor work, events' ), 'Router, lights, laptop and POS through a blackout', array( 'img' => 'prod-station.jpg', 'kwh' => 1, 'watts' => 200, 'tag' => 'Entry level', 'featured' => 1, 'warranty' => '2 years' ) ),
			$p( 'SWH-150', 'Solar water heater 150 L', 'heaters', 78000, 9, array( 'Capacity' => '150 L', 'Type' => 'Pressurised, flat plate', 'Tank' => 'Stainless steel', 'Backup' => 'Electric element' ), 'Hot showers for a family of 3', array( 'img' => 'prod-heaters.jpg', 'install_fee' => 9000, 'warranty' => '5 years' ) ),
			$p( 'SWH-200', 'Solar water heater 200 L', 'heaters', 98000, 12, array( 'Capacity' => '200 L', 'Type' => 'Pressurised, flat plate', 'Tank' => 'Stainless steel', 'Backup' => 'Electric element' ), 'Hot showers for a family of 4 to 5', array( 'img' => 'prod-heaters.jpg', 'featured' => 1, 'install_fee' => 9000, 'warranty' => '5 years' ) ),
			$p( 'SWH-300', 'Solar water heater 300 L', 'heaters', 135000, 8, array( 'Capacity' => '300 L', 'Type' => 'Pressurised, flat plate', 'Tank' => 'Stainless steel', 'Backup' => 'Electric element' ), 'Large homes, guest houses and staff quarters', array( 'img' => 'prod-heaters.jpg', 'install_fee' => 12000, 'warranty' => '5 years' ) ),
			$p( 'PMP-DC', 'DC brushless solar pump 1.5 HP', 'pumps', 68000, 10, array( 'Power' => '1.1 kW', 'Head' => 'Up to 60 m', 'Flow' => 'About 4 m³ an hour', 'Panels' => '4 × 585 W' ), 'Irrigation and tank filling without diesel', array( 'img' => 'prod-pump.jpg', 'featured' => 1, 'install_fee' => 12000, 'warranty' => '2 years' ) ),
			$p( 'PMP-HY', 'AC/DC hybrid borehole pump 3 HP', 'pumps', 145000, 5, array( 'Power' => '2.2 kW', 'Head' => 'Up to 120 m', 'Flow' => 'About 6 m³ an hour', 'Input' => 'Solar and KPLC' ), 'Borehole solarisation for farms and institutions', array( 'install_fee' => 25000, 'warranty' => '2 years' ) ),
			$p( 'PMP-INV', 'Solar pumping inverter 4 kW', 'pumps', 62000, 8, array( 'Output' => '4 kW', 'Input' => 'Solar DC or AC', 'Control' => 'Dry-run and tank-full protection' ), 'Runs an existing AC borehole pump on solar', array( 'warranty' => '2 years' ) ),
			$p( 'FL-200', 'Solar floodlight 200 W', 'flood', 9500, 80, array( 'Power' => '200 W', 'Battery' => 'Lithium', 'Runtime' => '10 to 12 hours', 'Control' => 'Remote and dusk sensor' ), 'Compounds, parking and farm gates', array( 'was' => 11000, 'featured' => 1 ) ),
			$p( 'FL-100', 'Solar floodlight 100 W', 'flood', 6500, 60, array( 'Power' => '100 W', 'Battery' => 'Lithium', 'Runtime' => '10 hours', 'Control' => 'Remote and dusk sensor' ), 'Gates, verandas and small compounds' ),
			$p( 'ST-100', 'All-in-one solar street light 100 W', 'street', 14500, 46, array( 'Power' => '100 W', 'Battery' => 'Lithium', 'Pole' => '6 m recommended', 'Sensor' => 'Motion and dusk' ), 'Estate roads, schools and hotels', array( 'img' => 'prod-streetlight.jpg', 'install_fee' => 4500, 'warranty' => '2 years' ) ),
			$p( 'CCTV-4G', 'Solar 4G CCTV camera', 'cctv', 18500, 30, array( 'Video' => '4 MP', 'Link' => '4G SIM or Wi-Fi', 'Power' => 'Built-in panel and battery', 'App' => 'View on your phone' ), 'Gates, farms and sites with no power line', array( 'install_fee' => 3000 ) ),
			$p( 'CAR-N70', 'Chloride Exide N70 car battery', 'car', 14800, 34, array( 'Capacity' => '70 Ah', 'Voltage' => '12 V', 'Fits' => 'Saloons and SUVs', 'Type' => 'Maintenance-free' ), 'Same-day fitting in Nairobi', array( 'brand' => 'Chloride Exide' ) ),
			$p( 'ACC-PRO', 'PV protection kit', 'acc', 12500, 55, array( 'Includes' => 'MC4 set, DC and AC surge protection, breakers', 'Rating' => '1000 V DC', 'Box' => 'IP65 combiner box' ), 'Protects every system against surges', array( 'img' => 'prod-accessories.jpg' ) ),
			$p( 'ACC-CAB', 'Solar cable 6 mm², 100 m', 'acc', 22000, 25, array( 'Size' => '6 mm²', 'Rating' => '1500 V DC', 'Colour' => 'Red and black', 'Length' => '100 m drum' ), 'Panel strings and battery runs', array( 'unit' => 'drum' ) ),
			$p( 'SRV-SURVEY', 'Site survey and system design', 'services', 3500, 0, array( 'Includes' => 'Roof check, load audit, written proposal', 'Area' => 'Nairobi and Kiambu' ), 'Deducted from your system if you go ahead', array( 'kind' => 'service', 'visible' => 1 ) ),
			$p( 'SRV-INSTALL', 'Installation and commissioning', 'services', 21000, 0, array( 'By' => 'EPRA-licensed technicians' ), 'Priced per system after survey', array( 'kind' => 'service', 'visible' => 0 ) ),
			$p( 'SRV-MAINT', 'Annual maintenance visit', 'services', 6500, 0, array( 'Includes' => 'Panel cleaning, connection check, battery health report' ), 'Keeps your system at full output', array( 'kind' => 'service' ) ),
		);
		$i = 0;
		foreach ( $rows as $r ) {
			$r['sort'] = $i++;
			$wpdb->insert( soko_t( 'products' ), $r );
		}
		update_option( 'soko_categories', self::default_categories(), false );
	}
}
