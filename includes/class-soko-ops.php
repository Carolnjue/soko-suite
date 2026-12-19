<?php
/**
 * Operations: the job file, materials to jobs, job costing, job cards, installations,
 * tools and equipment, damage and shortage reports, support tickets, supplier prices,
 * reviews and staff expense claims.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Ops {

	/* ================================================================ access */

	private static function perm( $caps ) {
		return function () use ( $caps ) {
			foreach ( (array) $caps as $c ) {
				if ( soko_can( $c ) ) {
					return true;
				}
			}
			return new WP_Error( 'soko_forbidden', 'You do not have access to this.', array( 'status' => 403 ) );
		};
	}

	private static function err( $m, $code = 400 ) {
		return new WP_Error( 'soko', $m, array( 'status' => $code ) );
	}

	/** Office staff, store and accounts see every job; technicians only the jobs they are on. */
	public static function can_see_job( $id ) {
		if ( Soko_API::office() || soko_can( 'soko_crm' ) || soko_can( 'soko_equipment' ) || soko_can( 'soko_stock' ) || soko_can( 'soko_board' ) ) {
			return true;
		}
		return soko_can( 'soko_jobs' ) && isset( Soko_API::my_job_ids()[ (int) $id ] );
	}

	/** The client-facing record of a job (sheet, review, completion, claims): the office and the technicians on it. */
	public static function can_sheet( $id ) {
		if ( soko_can( 'soko_settings' ) || soko_can( 'soko_crm' ) ) {
			return true;
		}
		return soko_can( 'soko_jobs' ) && isset( Soko_API::my_job_ids()[ (int) $id ] );
	}

	/** Who may change a job's materials: the office, the store and the technicians on it. */
	public static function can_work_job( $id ) {
		if ( soko_can( 'soko_settings' ) || soko_can( 'soko_crm' ) || ( soko_can( 'soko_stock' ) && soko_can( 'soko_purchases' ) ) || soko_can( 'soko_equipment' ) ) {
			return true;
		}
		return soko_can( 'soko_jobs' ) && isset( Soko_API::my_job_ids()[ (int) $id ] );
	}

	public static function job( $id ) {
		global $wpdb;
		$j = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'jobs' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( $j ) {
			$j['id']    = (int) $j['id'];
			$j['sheet'] = soko_json( $j['sheet'] );
		}
		return $j;
	}

	public static function log( $job_id, $kind, $text, $ref = '' ) {
		global $wpdb;
		$w = soko_worker();
		if ( $w ) {
			$text = $text . ' (' . $w . ')'; // on the shared technician login, who did it
		}
		$wpdb->insert( soko_t( 'job_log' ), array( 'job_id' => (int) $job_id, 'kind' => substr( $kind, 0, 30 ), 'text' => mb_substr( (string) $text, 0, 250 ), 'ref' => substr( (string) $ref, 0, 60 ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
	}

	/* ================================================================ routes */

	public static function routes( $ns ) {
		$r = function ( $path, $methods, $cb, $perm ) use ( $ns ) {
			register_rest_route( $ns, $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm ) );
		};
		$jobs  = self::perm( array( 'soko_jobs', 'soko_schedule', 'soko_reports', 'soko_crm', 'soko_equipment', 'soko_purchases' ) );
		$store = function () { return soko_can( 'soko_settings' ) || soko_can( 'soko_equipment' ) || ( soko_can( 'soko_stock' ) && soko_can( 'soko_purchases' ) ) ? true : self::err( 'Materials are issued by the store.', 403 ); };

		$r( '/jobs/(?P<id>\d+)/file', 'GET', array( __CLASS__, 'file' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/issue', 'POST', array( __CLASS__, 'issue' ), $store );
		$r( '/jobs/(?P<id>\d+)/return', 'POST', array( __CLASS__, 'return_items' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/complete', 'POST', array( __CLASS__, 'complete' ), self::perm( array( 'soko_jobs', 'soko_crm', 'soko_settings' ) ) );
		$r( '/jobs/(?P<id>\d+)/sheet', 'POST', array( __CLASS__, 'save_sheet' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/note', 'POST', array( __CLASS__, 'note' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/claim', 'POST', array( __CLASS__, 'claim' ), self::perm( array( 'soko_jobs', 'soko_expenses' ) ) );
		$r( '/jobs/(?P<id>\d+)/review', 'POST', array( __CLASS__, 'review' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/labour', 'POST', array( __CLASS__, 'labour' ), self::perm( array( 'soko_crm', 'soko_reports', 'soko_settings' ) ) );
		$r( '/jobs/(?P<id>\d+)/(?P<what>sheet|report)\.pdf', 'GET', array( __CLASS__, 'pdf' ), $jobs );
		$r( '/jobs/(?P<id>\d+)/(?P<what>card|sticker)\.pdf', 'GET', array( __CLASS__, 'pdf' ), self::perm( array( 'soko_jobs', 'soko_crm', 'soko_settings', 'soko_purchases' ) ) );
		$r( '/costing', 'GET', array( __CLASS__, 'costing_list' ), function () { return soko_sees_profit() ? true : new WP_Error( 'soko_forbidden', 'Job profit is for the owner, manager, accountant and board.', array( 'status' => 403 ) ); } );

		$r( '/cost-targets', 'GET', array( __CLASS__, 'targets' ), self::perm( array( 'soko_purchases', 'soko_expenses', 'soko_jobs', 'soko_stock' ) ) );
		$r( '/purchases/(?P<id>\d+)/assign', 'POST', array( __CLASS__, 'assign_purchase' ), self::perm( array( 'soko_purchases' ) ) );

		$r( '/claims', 'GET', array( __CLASS__, 'claims' ), self::perm( array( 'soko_jobs', 'soko_expenses' ) ) );
		$r( '/claims/(?P<id>\d+)/(?P<what>approve|reject|reimburse)', 'POST', array( __CLASS__, 'claim_action' ), self::perm( array( 'soko_expenses' ) ) );

		$r( '/tool-kits', 'GET', function () { $k = get_option( 'soko_tool_kits', array() ); return is_array( $k ) ? array_values( $k ) : array(); }, self::perm( array( 'soko_equipment', 'soko_jobs', 'soko_settings' ) ) );
		$r( '/tool-kits', 'POST', array( __CLASS__, 'save_kit' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );
		$r( '/equipment', 'GET', array( __CLASS__, 'equipment' ), self::perm( array( 'soko_equipment', 'soko_jobs', 'soko_settings' ) ) );
		$r( '/equipment', 'POST', array( __CLASS__, 'save_equipment' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );
		$r( '/equipment/(?P<id>\d+)', 'POST', array( __CLASS__, 'save_equipment' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );
		$r( '/equipment/(?P<id>\d+)/(?P<what>out|in)', 'POST', array( __CLASS__, 'equip_move' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );
		$r( '/equipment/(?P<id>\d+)/log', 'GET', array( __CLASS__, 'equip_log' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );

		$r( '/incidents', 'GET', array( __CLASS__, 'incidents' ), self::perm( array( 'soko_equipment', 'soko_reports', 'soko_jobs', 'soko_purchases', 'soko_board' ) ) );
		$r( '/incidents', 'POST', array( __CLASS__, 'add_incident' ), self::perm( array( 'soko_equipment', 'soko_jobs', 'soko_purchases' ) ) );
		$r( '/incidents/(?P<id>\d+)', 'POST', array( __CLASS__, 'incident_action' ), self::perm( array( 'soko_reports', 'soko_settings', 'soko_purchases' ) ) );
		$r( '/incidents/(?P<id>\d+)/debit-note\.pdf', 'GET', array( __CLASS__, 'debit_note_pdf' ), self::perm( array( 'soko_purchases', 'soko_reports' ) ) );

		$r( '/tickets', 'GET', array( __CLASS__, 'tickets' ), self::perm( array( 'soko_support', 'soko_board' ) ) );
		$r( '/partners', 'GET', array( __CLASS__, 'partners' ), self::perm( array( 'soko_support', 'soko_crm', 'soko_board' ) ) );
		$r( '/partners', 'POST', array( __CLASS__, 'save_partner' ), self::perm( array( 'soko_crm', 'soko_settings' ) ) );
		$r( '/partners/(?P<id>\d+)/installs', 'GET', array( __CLASS__, 'partner_installs' ), self::perm( array( 'soko_support', 'soko_crm' ) ) );
		$r( '/partners/(?P<id>\d+)/installs', 'POST', array( __CLASS__, 'register_install' ), self::perm( array( 'soko_support', 'soko_crm' ) ) );
		$r( '/partners/invoice', 'POST', array( __CLASS__, 'partner_invoices' ), function () { return soko_office_sales() ? true : self::err( 'You do not have access to this.', 403 ); } );
		$r( '/tickets', 'POST', array( __CLASS__, 'save_ticket' ), self::perm( array( 'soko_support' ) ) );
		$r( '/tickets/(?P<id>\d+)', 'POST', array( __CLASS__, 'save_ticket' ), self::perm( array( 'soko_support' ) ) );
		$r( '/tickets/(?P<id>\d+)/report\.pdf', 'GET', array( __CLASS__, 'ticket_pdf' ), self::perm( array( 'soko_support', 'soko_jobs' ) ) );

		$r( '/sprices', 'GET', array( __CLASS__, 'sprices' ), self::perm( array( 'soko_purchases', 'soko_reports', 'soko_board' ) ) );
		$r( '/sprices', 'POST', array( __CLASS__, 'add_sprice' ), self::perm( array( 'soko_purchases' ) ) );
		$r( '/rfq', 'POST', array( __CLASS__, 'rfq' ), self::perm( array( 'soko_purchases' ) ) );
		$r( '/suppliers/(?P<id>\d+)/rate', 'POST', array( __CLASS__, 'rate_supplier' ), self::perm( array( 'soko_purchases', 'soko_jobs', 'soko_equipment' ) ) );
		$r( '/suppliers/scores', 'GET', array( __CLASS__, 'supplier_scores' ), self::perm( array( 'soko_purchases', 'soko_reports', 'soko_board' ) ) );

		$r( '/reviews', 'GET', array( __CLASS__, 'reviews' ), self::perm( array( 'soko_crm', 'soko_reports', 'soko_site', 'soko_board' ) ) );
		$r( '/reviews/(?P<id>\d+)/approve', 'POST', array( __CLASS__, 'approve_review' ), self::perm( array( 'soko_site', 'soko_settings' ) ) );

		$r( '/surveys', 'POST', array( __CLASS__, 'save_survey' ), self::perm( array( 'soko_jobs', 'soko_crm' ) ) );
		$r( '/surveys/(?P<id>\d+)', 'POST', array( __CLASS__, 'save_survey' ), self::perm( array( 'soko_jobs', 'soko_crm' ) ) );
		$r( '/surveys', 'GET', array( __CLASS__, 'surveys' ), self::perm( array( 'soko_jobs', 'soko_crm' ) ) );

		$r( '/claims/(?P<id>\d+)\.pdf', 'GET', array( __CLASS__, 'claim_pdf' ), self::perm( array( 'soko_jobs', 'soko_expenses' ) ) );
		$r( '/equipment/record\.pdf', 'GET', array( __CLASS__, 'equip_pdf' ), self::perm( array( 'soko_equipment', 'soko_settings' ) ) );
		$r( '/purchases/(?P<id>\d+)/po\.pdf', 'GET', array( __CLASS__, 'po_pdf' ), self::perm( array( 'soko_purchases' ) ) );
		$r( '/pack/(?P<id>\d+)/note\.pdf', 'GET', array( __CLASS__, 'delivery_note_pdf' ), self::perm( array( 'soko_sales' ) ) );

		/* public: report a problem from the installation page; customer review */
		$r( '/public/problem', 'POST', array( __CLASS__, 'public_problem' ), '__return_true' );
		$r( '/public/review', 'POST', array( __CLASS__, 'public_review' ), '__return_true' );
	}

	/* ================================================================ materials */

	/**
	 * Link an invoice (and its quotation) to a job. While the invoice's stock has not left yet and its month is open,
	 * the invoice becomes job costed: its items leave stock when issued to the job and their cost is booked on completion.
	 * Invoices whose stock already left keep their cost of goods as booked, so nothing is counted twice.
	 */
	public static function link_invoice( $d, $job_id ) {
		global $wpdb;
		$D   = soko_t( 'docs' );
		$ids = array_filter( array( (int) $d['id'], (int) $d['parent_id'] ) );
		$wpdb->query( "UPDATE $D SET job_id = " . (int) $job_id . ' WHERE job_id = 0 AND id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore
		$has_goods = false;
		foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
			if ( ! empty( $l['product_id'] ) ) {
				$p = Soko_Ledger::product( (int) $l['product_id'] );
				$has_goods = $has_goods || ( $p && 'product' === $p['kind'] );
			}
		}
		if ( 'invoice' === $d['type'] && $has_goods && empty( $d['meta']['stock_done'] ) && ! Soko_Accounts::locked( $d['date'] ) ) {
			$wpdb->update( $D, array( 'job_costed' => 1 ), array( 'id' => (int) $d['id'] ) );
			Soko_Accounts::flush();
		}
	}


	/* ================================================================ projects for costs */

	/**
	 * What a cost can be charged to: a job, or an invoice. Values are "job:ID" or "inv:ID";
	 * a plain number is a job ID (older screens). Returns the job ID, creating the job for an
	 * invoice that has none, so every cost bought for a client's invoice lands on one project.
	 */
	public static function resolve_target( $v ) {
		global $wpdb;
		$v = trim( (string) $v );
		if ( '' === $v || '0' === $v || 'stock' === $v ) {
			return 0;
		}
		if ( ctype_digit( $v ) ) {
			return self::job( (int) $v ) ? (int) $v : 0;
		}
		if ( preg_match( '/^job:(\d+)$/', $v, $m ) ) {
			return self::job( (int) $m[1] ) ? (int) $m[1] : 0;
		}
		if ( ! preg_match( '/^inv:(\d+)$/', $v, $m ) ) {
			return 0;
		}
		$d = Soko_Ledger::doc( (int) $m[1] );
		if ( ! $d || ! in_array( $d['type'], array( 'invoice', 'quote' ), true ) || 'void' === $d['status'] ) {
			return 0;
		}
		if ( (int) $d['job_id'] > 0 && self::job( (int) $d['job_id'] ) ) {
			return (int) $d['job_id'];
		}
		// A deposit or balance invoice shares its project with the quotation it came from.
		if ( (int) $d['parent_id'] > 0 ) {
			$jp = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT job_id FROM ' . soko_t( 'docs' ) . ' WHERE id = %d', (int) $d['parent_id'] ) ); // phpcs:ignore
			if ( $jp > 0 && self::job( $jp ) ) {
				self::link_invoice( $d, $jp );
				return $jp;
			}
		}
		$c     = $d['customer_id'] ? Soko_Ledger::customer( (int) $d['customer_id'] ) : null;
		$loc   = ! empty( $d['meta']['location'] ) ? $d['meta']['location'] : ( $c ? trim( $c['address'] . ' ' . $c['county'] ) : '' );
		$wpdb->insert(
			soko_t( 'jobs' ),
			array(
				'title'       => ( $c ? $c['name'] : 'Client' ) . ' · ' . $d['number'],
				'customer_id' => (int) $d['customer_id'],
				'doc_id'      => (int) $d['id'],
				'stage'       => 'Installing',
				'date'        => soko_today(),
				'location'    => sanitize_text_field( $loc ),
				'checklist'   => '[]',
				'created'     => soko_now(),
				'updated'     => soko_now(),
			)
		);
		$jid = (int) $wpdb->insert_id;
		if ( ! $jid ) {
			return 0;
		}
		self::link_invoice( $d, $jid );
		self::log( $jid, 'created', 'Project opened for ' . $d['number'] . ' to record its costs' );
		return $jid;
	}


	/** Supplier order lines charged to a project: ordered and received. */
	public static function purchase_rows( $job_id ) {
		global $wpdb;
		$rows = array();
		foreach ( $wpdb->get_results( 'SELECT p.number, p.date, p.status, p.received, p.job_id, p.items, s.name AS supplier FROM ' . soko_t( 'purchases' ) . ' p LEFT JOIN ' . soko_t( 'suppliers' ) . " s ON s.id = p.supplier_id WHERE p.items LIKE '%job_id%' OR p.job_id > 0 ORDER BY p.id", ARRAY_A ) as $po ) { // phpcs:ignore
			foreach ( (array) json_decode( (string) $po['items'], true ) as $it ) {
				$ij = isset( $it['job_id'] ) ? (int) $it['job_id'] : (int) $po['job_id'];
				if ( $ij !== (int) $job_id ) {
					continue;
				}
				$rows[] = array( 'number' => $po['number'], 'date' => substr( (string) ( $po['received'] ? $po['received'] : $po['date'] ), 0, 10 ), 'supplier' => (string) $po['supplier'], 'item' => $it['name'], 'qty' => (float) $it['qty'], 'unit' => isset( $it['unit'] ) ? (string) $it['unit'] : '', 'cost' => round( (float) $it['qty'] * (float) $it['cost'], 2 ), 'status' => 'received' === $po['status'] ? 'Received' : 'Ordered' );
			}
		}
		return $rows;
	}

	/** Invoices and jobs to choose from when recording a purchase or an expense. */
	public static function targets( $req ) {
		global $wpdb;
		$D    = soko_t( 'docs' );
		$C    = soko_t( 'customers' );
		$jobs = $wpdb->get_results( 'SELECT j.id, j.title, j.completed, j.location, c.name AS customer FROM ' . soko_t( 'jobs' ) . " j LEFT JOIN $C c ON c.id = j.customer_id ORDER BY j.id DESC LIMIT 400", ARRAY_A ); // phpcs:ignore
		$nums = array();
		foreach ( $wpdb->get_results( "SELECT job_id, number FROM $D WHERE job_id > 0 AND type = 'invoice' AND status <> 'void' ORDER BY id", ARRAY_A ) as $r ) { // phpcs:ignore
			$nums[ (int) $r['job_id'] ][] = $r['number'];
		}
		$out = array();
		foreach ( $jobs as $j ) {
			$n     = isset( $nums[ (int) $j['id'] ] ) ? $nums[ (int) $j['id'] ] : array();
			$label = $j['title'];
			if ( $j['customer'] && false === stripos( $label, $j['customer'] ) ) {
				$label = $j['customer'] . ' · ' . $label;
			}
			foreach ( $n as $num ) {
				if ( false === strpos( $label, $num ) ) {
					$label .= ' · ' . $num;
				}
			}
			$out[] = array( 'value' => 'job:' . $j['id'], 'label' => $label . ( $j['location'] ? ' (' . $j['location'] . ')' : '' ), 'done' => $j['completed'] ? 1 : 0, 'search' => strtolower( $label . ' ' . $j['location'] ) );
		}
		$since = gmdate( 'Y-m-d', strtotime( soko_today() . ' -18 months' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT d.id, d.number, d.meta, d.total, d.paid, c.name FROM $D d LEFT JOIN $C c ON c.id = d.customer_id WHERE d.type = 'invoice' AND d.status <> 'void' AND d.job_id = 0 AND d.source <> 'web' AND d.date >= %s ORDER BY d.id DESC LIMIT 400", $since ), ARRAY_A ) as $d ) { // phpcs:ignore
			$m     = json_decode( (string) $d['meta'], true );
			$loc   = is_array( $m ) && ! empty( $m['location'] ) ? $m['location'] : '';
			$label = ( $d['name'] ? $d['name'] : 'Client' ) . ' · ' . $d['number'];
			$out[] = array( 'value' => 'inv:' . $d['id'], 'label' => $label . ( $loc ? ' (' . $loc . ')' : '' ), 'done' => (float) $d['paid'] >= (float) $d['total'] - 0.5 ? 1 : 0, 'search' => strtolower( $label . ' ' . $loc ) );
		}
		return $out;
	}

	/** Charge items already received on an order to a project: stocked items leave stock for the project. */
	public static function assign_purchase( $req ) {
		global $wpdb;
		$b  = (array) $req->get_json_params();
		$po = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'purchases' ) . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $po ) {
			return self::err( 'Order not found.', 404 );
		}
		if ( 'received' !== $po['status'] ) {
			return self::err( 'Choose the project on the order itself; this order has not been received yet.' );
		}
		$items = soko_json( $po['items'] );
		$share = (float) $po['vat'] > 0 && (float) $po['total'] > 0 ? ( (float) $po['total'] - (float) $po['vat'] ) / (float) $po['total'] : 1;
		$today = soko_today();
		if ( $lk = Soko_Accounts::locked( $today ) ) { // phpcs:ignore
			return $lk;
		}
		$done = array();
		foreach ( (array) ( isset( $b['lines'] ) ? $b['lines'] : array() ) as $k => $ref ) {
			if ( ! isset( $items[ $k ] ) ) {
				continue;
			}
			$l   = $items[ $k ];
			$old = isset( $l['job_id'] ) ? (int) $l['job_id'] : (int) $po['job_id'];
			$jid = self::resolve_target( $ref );
			if ( $jid === $old || $jid <= 0 ) {
				continue;
			}
			if ( $old > 0 ) {
				return self::err( $l['name'] . ' is already charged to a project. Return it from that project first.' );
			}
			if ( ! empty( $l['product_id'] ) ) {
				$p = Soko_Ledger::product( (int) $l['product_id'] );
				if ( ! $p || (float) $p['stock'] < (float) $l['qty'] - 0.0001 ) {
					return self::err( sprintf( 'Only %s of %s are still in stock, so they cannot all be charged to the project. Issue what is left from the project page.', soko_num( $p ? $p['stock'] : 0 ), $l['name'] ) );
				}
				Soko_Ledger::move( (int) $l['product_id'], -1 * (float) $l['qty'], 'Issued to job', $po['number'], true, round( (float) $l['cost'] * $share, 2 ), $today, $jid );
			} elseif ( $lk = Soko_Accounts::locked( substr( (string) $po['received'], 0, 10 ) ) ) { // phpcs:ignore
				return $lk;
			}
			$items[ $k ]['job_id'] = $jid;
			$done[]                = $l['name'];
			self::log( $jid, 'purchase', 'Charged to this project from ' . $po['number'] . ': ' . soko_num( $l['qty'] ) . ' × ' . $l['name'] );
		}
		if ( ! $done ) {
			return self::err( 'Choose a project for at least one item.' );
		}
		$wpdb->update( soko_t( 'purchases' ), array( 'items' => wp_json_encode( $items ) ), array( 'id' => (int) $po['id'] ) );
		Soko_Accounts::flush();
		return array( 'message' => 'Charged to the project: ' . implode( ', ', $done ) . '.' );
	}

	/** Products on this job's invoices that already left stock when invoiced (older invoices): issuing them again would double the cost. */
	private static function already_out( $j ) {
		$out = array();
		foreach ( self::job_docs( $j ) as $d ) {
			if ( 'invoice' === $d['type'] && empty( $d['job_costed'] ) && ! empty( $d['meta']['stock_done'] ) ) {
				foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
					if ( ! empty( $l['product_id'] ) ) {
						$out[ (int) $l['product_id'] ] = $d['number'];
					}
				}
			}
		}
		return $out;
	}

	/** Issue stocked items to a job: they leave stock and are held as work in progress on the job. */
	public static function issue( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		$j  = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		if ( ! empty( $j['completed'] ) ) {
			return self::err( 'This job is completed. Reopen it before issuing more items.' );
		}
		$lk = Soko_Accounts::locked( soko_today() );
		if ( $lk ) {
			return $lk;
		}
		$items = (array) $req->get_param( 'items' );
		$done  = array();
		$gone  = $req->get_param( 'extra' ) ? array() : self::already_out( $j );
		foreach ( $items as $it ) {
			$pid = (int) ( isset( $it['product_id'] ) ? $it['product_id'] : 0 );
			$q   = round( (float) ( isset( $it['qty'] ) ? $it['qty'] : 0 ), 2 );
			$p   = $pid ? Soko_Ledger::product( $pid ) : null;
			if ( ! $p || 'product' !== $p['kind'] || $q <= 0 ) {
				continue;
			}
			if ( isset( $gone[ $pid ] ) ) {
				return self::err( sprintf( '%s already left stock when %s was invoiced. Issue it only if these are extra items beyond the invoice (tick "Extra items").', $p['name'], $gone[ $pid ] ) );
			}
			if ( (float) $p['stock'] + 0.0001 < $q ) {
				return self::err( sprintf( 'Only %s of %s in stock.', soko_num( $p['stock'] ), $p['name'] ) );
			}
			Soko_Ledger::move( $pid, -1 * $q, 'Issued to job', 'JOB-' . $id, true, (float) $p['cost'], null, $id );
			$done[] = soko_num( $q ) . ' × ' . $p['name'];
		}
		if ( ! $done ) {
			return self::err( 'Choose the items and quantities to issue.' );
		}
		self::log( $id, 'issue', 'Issued: ' . implode( ', ', $done ) );
		Soko_Accounts::flush();
		self::check_margin( $id );
		return array( 'message' => 'Issued to the job.' );
	}

	/** Items not used go back to stock at the cost they were issued at. */
	public static function return_items( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		if ( ! self::can_work_job( $id ) ) {
			return self::err( 'You can update only the jobs you are on.', 403 );
		}
		$j = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		if ( ! empty( $j['completed'] ) ) {
			return self::err( 'This job is completed. Reopen it before returning items.' );
		}
		$held = self::held( $id );
		$done = array();
		foreach ( (array) $req->get_param( 'items' ) as $it ) {
			$pid = (int) ( isset( $it['product_id'] ) ? $it['product_id'] : 0 );
			$q   = round( (float) ( isset( $it['qty'] ) ? $it['qty'] : 0 ), 2 );
			if ( $q <= 0 || empty( $held[ $pid ] ) ) {
				continue;
			}
			if ( $q > $held[ $pid ]['qty'] + 0.0001 ) {
				return self::err( sprintf( 'Only %s of %s were issued to this job.', soko_num( $held[ $pid ]['qty'] ), $held[ $pid ]['name'] ) );
			}
			Soko_Ledger::move( $pid, $q, 'Returned from job', 'JOB-' . $id, true, $held[ $pid ]['cost'], null, $id );
			$done[] = soko_num( $q ) . ' × ' . $held[ $pid ]['name'];
		}
		if ( ! $done ) {
			return self::err( 'Choose the items and quantities to return.' );
		}
		self::log( $id, 'return', 'Returned to stock: ' . implode( ', ', $done ) );
		Soko_Accounts::flush();
		return array( 'message' => 'Returned to stock.' );
	}

	/** What is held on a job, per product: quantity and the weighted cost it was issued at. */
	public static function held( $job_id ) {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT m.product_id, m.qty, m.cost, m.reason, p.name, p.cost AS pcost FROM ' . soko_t( 'moves' ) . ' m JOIN ' . soko_t( 'products' ) . " p ON p.id = m.product_id WHERE m.job_id = %d AND m.reason IN ('Issued to job','Returned from job') ORDER BY m.id", $job_id ), ARRAY_A ) as $m ) { // phpcs:ignore
			$pid = (int) $m['product_id'];
			if ( ! isset( $out[ $pid ] ) ) {
				$out[ $pid ] = array( 'product_id' => $pid, 'name' => $m['name'], 'qty' => 0, 'value' => 0, 'cost' => 0, 'issued' => 0, 'returned' => 0 );
			}
			$unit = (float) $m['cost'] > 0 ? (float) $m['cost'] : (float) $m['pcost'];
			$q    = -1 * (float) $m['qty'];
			$out[ $pid ]['qty']   += $q;
			$out[ $pid ]['value'] += $q * $unit;
			if ( $q > 0 ) {
				$out[ $pid ]['issued'] += $q;
			} else {
				$out[ $pid ]['returned'] += -$q;
			}
		}
		foreach ( $out as $pid => &$h ) {
			$h['qty']   = round( $h['qty'], 2 );
			$h['value'] = round( $h['value'], 2 );
			$h['cost']  = $h['qty'] > 0 ? round( $h['value'] / $h['qty'], 2 ) : 0;
		}
		return $out;
	}

	/* ================================================================ documents for a job */

	/** Quotations and invoices for a job: linked by job_id, by the job's document, and that document's quote and children. */
	public static function job_docs( $j ) {
		global $wpdb;
		$D   = soko_t( 'docs' );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $D WHERE job_id = %d AND status <> 'void'", $j['id'] ) ) ); // phpcs:ignore
		if ( ! empty( $j['doc_id'] ) ) {
			$ids[] = (int) $j['doc_id'];
			$par   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT parent_id FROM $D WHERE id = %d", $j['doc_id'] ) ); // phpcs:ignore
			if ( $par ) {
				$ids[] = $par;
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $D WHERE parent_id = %d AND type IN ('invoice','quote') AND status <> 'void'", $j['doc_id'] ) ) as $c ) { // phpcs:ignore
				$ids[] = (int) $c;
			}
		}
		$out = array();
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$d = Soko_Ledger::doc( $id );
			if ( $d && in_array( $d['type'], array( 'quote', 'invoice' ), true ) && 'void' !== $d['status'] ) {
				$out[ $id ] = $d;
			}
		}
		return $out;
	}

	/* ================================================================ costing */

	/** Expected against actual for one job. Money in KES, excluding VAT. */
	public static function costing( $j ) {
		global $wpdb;
		$docs  = self::job_docs( $j );
		$invs  = array_filter( $docs, function ( $d ) { return 'invoice' === $d['type']; } );
		$quote = null;
		foreach ( $docs as $d ) {
			if ( 'quote' === $d['type'] && in_array( $d['status'], array( 'accepted', 'sent', 'draft' ), true ) && ( ! $quote || 'accepted' === $d['status'] ) ) {
				$quote = $d;
			}
		}
		$rate   = soko_setting( 'vat_registered' ) ? (float) soko_setting( 'vat_rate', 16 ) : 0;
		$incl   = (int) soko_setting( 'prices_incl_vat', 1 );
		$net_of = function ( $d ) use ( $rate, $incl ) {
			$t = 0;
			foreach ( (array) $d['lines'] as $l ) {
				$a  = (float) $l['qty'] * (float) $l['price'];
				$v  = ! empty( $l['vatable'] ) ? ( $incl ? $a * $rate / ( 100 + $rate ) : $a * $rate / 100 ) : 0;
				$t += $incl ? $a - $v : $a;
			}
			return $t * Soko_Accounts::rate_of( $d );
		};
		$cost_of = function ( $d ) {
			$t = 0;
			foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
				if ( empty( $l['product_id'] ) ) {
					continue;
				}
				$p = Soko_Ledger::product( (int) $l['product_id'] );
				if ( $p && 'product' === $p['kind'] ) {
					// The cost known when the document was written: a later supplier price must not move the estimate.
					$t += (float) $l['qty'] * (float) $l['cost'];
				}
			}
			return $t;
		};
		$agreed_doc = $invs ? null : $quote;
		$agreed     = 0;
		if ( $invs ) {
			foreach ( $invs as $d ) {
				if ( 'void' !== $d['status'] ) {
					$agreed += $net_of( $d );
				}
			}
		}
		// A deposit invoice carries only the deposit until the balance is invoiced: the agreed price is the quotation's.
		$from_quote = false;
		if ( $quote && 'accepted' === $quote['status'] && $net_of( $quote ) > $agreed + 0.5 ) {
			$agreed     = $net_of( $quote );
			$from_quote = true;
		} elseif ( ! $invs && $quote ) {
			$agreed = $net_of( $quote );
		}
		$basis     = $quote ? $quote : ( $invs ? reset( $invs ) : null );
		$exp_mat   = $basis ? $cost_of( $basis ) : 0;
		$day_rate  = self::day_rate( $j );
		$exp_lab   = round( (float) ( isset( $j['sheet']['plan_days'] ) ? $j['sheet']['plan_days'] : 0 ) * $day_rate, 2 );
		$expected  = round( $exp_mat + $exp_lab, 2 );

		$wip       = Soko_Accounts::job_wip();
		$w         = isset( $wip[ (int) $j['id'] ] ) ? $wip[ (int) $j['id'] ] : array( 'materials' => 0, 'direct' => 0 );
		// Older invoices took their items out of stock when invoiced: that cost belongs to the job too.
		foreach ( $invs as $d ) {
			if ( empty( $d['job_costed'] ) ) {
				$w['materials'] += $cost_of( $d );
			}
		}
		$exp_rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, date, category, description, amount, vat, reference, status, claimant, currency, rate FROM ' . soko_t( 'expenses' ) . " WHERE job_id = %d AND status NOT IN ('Draft','Submitted','Rejected')", $j['id'] ), ARRAY_A ); // phpcs:ignore
		$expenses  = 0;
		foreach ( $exp_rows as $e ) {
			$expenses += ( (float) $e['amount'] - (float) $e['vat'] ) * Soko_Accounts::rate_of( $e );
		}
		$losses    = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(cost),0) FROM ' . soko_t( 'incidents' ) . " WHERE job_id = %d AND status = 'Charged to job' AND kind IN ('equipment_lost','equipment_damaged')", $j['id'] ) ); // phpcs:ignore
		$labour    = round( (float) $j['labour_days'] * $day_rate, 2 );
		$actual    = round( $w['materials'] + $w['direct'] + $expenses + $losses + $labour, 2 );
		$exp_prof  = round( $agreed - $expected, 2 );
		$act_prof  = round( $agreed - $actual, 2 );
		return array(
			'agreed'          => round( $agreed, 2 ),
			'agreed_from'     => $invs && ! $from_quote ? 'invoice' : ( $quote ? 'quotation' : '' ),
			'expected_cost'   => $expected,
			'expected'        => array( 'materials' => round( $exp_mat, 2 ), 'labour' => $exp_lab ),
			'actual_cost'     => $actual,
			'actual'          => array( 'materials' => round( $w['materials'], 2 ), 'direct' => round( $w['direct'], 2 ), 'expenses' => round( $expenses, 2 ), 'losses' => round( $losses, 2 ), 'labour' => $labour ),
			'expected_profit' => $exp_prof,
			'actual_profit'   => $act_prof,
			'margin_pct'      => $agreed > 0 ? round( $act_prof / $agreed * 100, 1 ) : 0,
			'variance'        => round( $act_prof - $exp_prof, 2 ),
			'day_rate'        => $day_rate,
			'expense_rows'    => $exp_rows,
			'purchase_rows'   => self::purchase_rows( (int) $j['id'] ),
			'compare_rows'    => self::compare_rows( (int) $j['id'], $basis ),
		);
	}

	/**
	 * Each item the client was charged for, beside what it really cost: what was issued from the store
	 * or bought for the project. Items bought that are not on the quotation (block board, wall plugs, conduit)
	 * count against the quotation's accessories line when it has one, so an accessories budget that ran over shows.
	 */
	public static function compare_rows( $job_id, $basis ) {
		global $wpdb;
		$rate = soko_setting( 'vat_registered' ) ? (float) soko_setting( 'vat_rate', 16 ) : 0;
		$incl = (int) soko_setting( 'prices_incl_vat', 1 );
		$fx   = $basis ? Soko_Accounts::rate_of( $basis ) : 1;
		$nov  = $basis && ! empty( $basis['meta']['no_vat'] );
		$skip = '/\b(deposit|install|installation|commission|commissioning|labou?r|workmanship|transport|survey|service|delivery)\b/i';
		$norm = function ( $n ) { return trim( preg_replace( '/\s+/', ' ', strtolower( (string) $n ) ) ); };
		$rows = array();
		$acc  = null;
		foreach ( $basis ? Soko_Ledger::parts_lines( $basis['lines'] ) : array() as $l ) {
			$pid = (int) $l['product_id'];
			$p   = $pid ? Soko_Ledger::product( $pid ) : null;
			if ( ( $p && 'service' === $p['kind'] && ! preg_match( '/accessor/i', (string) $l['description'] ) ) || preg_match( $skip, (string) $l['description'] ) ) {
				continue;
			}
			$a   = (float) $l['qty'] * (float) $l['price'];
			$v   = ! $nov && ! empty( $l['vatable'] ) ? ( $incl ? $a * $rate / ( 100 + $rate ) : $a * $rate / 100 ) : 0;
			$net = ( $incl ? $a - $v : $a ) * $fx;
			$k   = $pid ? 'p' . $pid : 'n' . $norm( $l['description'] );
			if ( ! isset( $rows[ $k ] ) ) {
				$rows[ $k ] = array( 'product_id' => $pid, 'unit' => isset( $l['unit'] ) && 'Lot' !== $l['unit'] ? (string) $l['unit'] : '', 'item' => (string) $l['description'], 'quoted_qty' => 0, 'charged' => 0, 'quoted' => 0, 'actual_qty' => 0, 'actual' => 0, 'parts' => array() );
			}
			$rows[ $k ]['quoted_qty'] += (float) $l['qty'];
			$rows[ $k ]['charged']    += $net;
			$rows[ $k ]['quoted']     += (float) $l['qty'] * (float) $l['cost'];
			if ( null === $acc && preg_match( '/accessor|sundr|consumable/i', (string) $l['description'] ) ) {
				$acc = $k;
			}
		}
		// Find the quotation item a cost belongs to: same product, same name, or one name inside the other.
		$match = function ( $pid, $name ) use ( &$rows, $norm ) {
			if ( $pid && isset( $rows[ 'p' . $pid ] ) ) {
				return 'p' . $pid;
			}
			$n = $norm( $name );
			if ( '' === $n ) {
				return null;
			}
			if ( isset( $rows[ 'n' . $n ] ) ) {
				return 'n' . $n;
			}
			foreach ( $rows as $k => $r ) {
				$rn = $norm( $r['item'] );
				if ( strlen( $n ) >= 6 && strlen( $rn ) >= 6 && ( false !== strpos( $rn, $n ) || false !== strpos( $n, $rn ) ) ) {
					return $k;
				}
			}
			return null;
		};
		$extra = array();
		$add   = function ( $pid, $name, $qty, $cost ) use ( &$rows, &$extra, $match ) {
			$k = $match( $pid, $name );
			if ( $k ) {
				$rows[ $k ]['actual_qty'] += $qty;
				$rows[ $k ]['actual']     += $cost;
				return;
			}
			$x = strtolower( trim( (string) $name ) );
			if ( ! isset( $extra[ $x ] ) ) {
				$extra[ $x ] = array( 'name' => (string) $name, 'qty' => 0, 'cost' => 0 );
			}
			$extra[ $x ]['qty']  += $qty;
			$extra[ $x ]['cost'] += $cost;
		};
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT m.product_id, m.qty, m.cost AS mcost, p.cost, p.name FROM ' . soko_t( 'moves' ) . ' m JOIN ' . soko_t( 'products' ) . " p ON p.id = m.product_id WHERE m.job_id = %d AND m.reason IN ('Issued to job','Returned from job')", $job_id ), ARRAY_A ) as $m ) { // phpcs:ignore
			$unit = (float) $m['mcost'] > 0 ? (float) $m['mcost'] : (float) $m['cost'];
			$add( (int) $m['product_id'], $m['name'], -1 * (float) $m['qty'], -1 * (float) $m['qty'] * $unit );
		}
		foreach ( $wpdb->get_results( "SELECT job_id, items, total, vat FROM " . soko_t( 'purchases' ) . " WHERE status = 'received'", ARRAY_A ) as $po ) { // phpcs:ignore
			$items = (array) json_decode( (string) $po['items'], true );
			$gross = 0;
			foreach ( $items as $it ) {
				$gross += (float) ( isset( $it['qty'] ) ? $it['qty'] : 0 ) * (float) ( isset( $it['cost'] ) ? $it['cost'] : 0 );
			}
			$ratio = $gross > 0 ? ( (float) $po['total'] - (float) $po['vat'] ) / $gross : 1;
			foreach ( $items as $it ) {
				$ij = isset( $it['job_id'] ) ? (int) $it['job_id'] : (int) $po['job_id'];
				if ( $ij !== (int) $job_id || ! empty( $it['product_id'] ) ) {
					continue; // stocked items are counted from their issue to the job above
				}
				$add( 0, $it['name'], (float) $it['qty'], (float) $it['qty'] * (float) $it['cost'] * $ratio );
			}
		}
		// Small items paid in cash or M-Pesa (expenses and petty cash charged to the project) are accessories too.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT description, category, amount, vat, currency, rate FROM ' . soko_t( 'expenses' ) . " WHERE job_id = %d AND status NOT IN ('Draft','Submitted','Rejected')", $job_id ), ARRAY_A ) as $e ) { // phpcs:ignore
			if ( preg_match( '/\b(fuel|fare|transport|meal|food|lunch|accommodation|airtime|parking|travel)\b/i', $e['category'] . ' ' . $e['description'] ) ) {
				continue; // running costs of the job, shown under job expenses
			}
			$add( 0, '' !== trim( (string) $e['description'] ) ? $e['description'] : $e['category'], 1, ( (float) $e['amount'] - (float) $e['vat'] ) * Soko_Accounts::rate_of( $e ) );
		}
		foreach ( $extra as $x ) {
			if ( null !== $acc ) {
				$rows[ $acc ]['actual'] += $x['cost'];
				$rows[ $acc ]['parts'][] = $x['name'];
			} else {
				$rows[ 'x' . strtolower( $x['name'] ) ] = array( 'product_id' => 0, 'item' => $x['name'], 'quoted_qty' => 0, 'charged' => 0, 'quoted' => 0, 'actual_qty' => $x['qty'], 'actual' => $x['cost'], 'parts' => array(), 'extra' => 1 );
			}
		}
		foreach ( $rows as $k => $r ) {
			$rows[ $k ]['charged']    = round( $r['charged'], 2 );
			$rows[ $k ]['quoted']     = round( $r['quoted'], 2 );
			$rows[ $k ]['actual']     = round( $r['actual'], 2 );
			$rows[ $k ]['margin']     = round( $r['charged'] - $r['actual'], 2 );
			$rows[ $k ]['difference'] = round( $r['actual'] - $r['quoted'], 2 );
			$rows[ $k ]['accessories'] = $k === $acc ? 1 : 0;
		}
		return array_values( $rows );
	}

	/** Average day rate of the technicians on the job (Team: day rate), for labour cost. */
	public static function day_rate( $j ) {
		$names = array_filter( array_map( 'trim', preg_split( '/\s*(?:,|&|\band\b|\+\s*\d*)\s*/', strtolower( (string) $j['techs'] ) ) ) );
		$rates = array();
		foreach ( get_users( array( 'meta_key' => 'soko_day_rate', 'meta_compare' => '>', 'meta_value' => 0, 'meta_type' => 'NUMERIC' ) ) as $u ) { // phpcs:ignore
			if ( in_array( strtolower( $u->display_name ), $names, true ) || in_array( strtolower( strtok( (string) $u->display_name, ' ' ) ), $names, true ) ) {
				$rates[] = (float) get_user_meta( $u->ID, 'soko_day_rate', true );
			}
		}
		return $rates ? round( array_sum( $rates ), 2 ) : 0; // a day of the crew: the rates of everyone on it
	}

	/** Tell the manager when a job's margin falls below the level in Settings. */
	public static function check_margin( $job_id ) {
		$j = self::job( $job_id );
		if ( ! $j ) {
			return;
		}
		$c   = self::costing( $j );
		$min = (float) soko_setting( 'margin_alert', 15 );
		if ( $c['agreed'] <= 0 || $min <= 0 || $c['margin_pct'] >= $min ) {
			return;
		}
		$key = 'margin_alerted';
		$sh  = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		if ( ! empty( $sh[ $key ] ) && (float) $sh[ $key ] <= $c['margin_pct'] + 2 ) {
			return; // already told at about this level
		}
		$sh[ $key ] = $c['margin_pct'];
		global $wpdb;
		$wpdb->update( soko_t( 'jobs' ), array( 'sheet' => wp_json_encode( $sh ) ), array( 'id' => $job_id ) );
		self::log( $job_id, 'alert', sprintf( 'Margin down to %s%% (alert level %s%%).', $c['margin_pct'], $min ) );
		$to = soko_setting( 'notify_email' );
		if ( $to ) {
			wp_mail( $to, 'Job margin alert: ' . $j['title'], sprintf( "The job \"%s\" is now at a %s%% margin, below the %s%% alert level.\n\nAgreed price (excl. VAT): %s\nCosts so far: %s\nProfit so far: %s\n\nOpen the job in the Desk to see what changed: %s", $j['title'], $c['margin_pct'], $min, soko_money( $c['agreed'] ), soko_money( $c['actual_cost'] ), soko_money( $c['actual_profit'] ), home_url( '/desk/#jobs/' . $job_id ) ) );
		}
	}

	public static function costing_list( $req ) {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . soko_t( 'jobs' ) . ' ORDER BY id DESC LIMIT 300', ARRAY_A ) as $j ) { // phpcs:ignore
			$j['sheet'] = soko_json( $j['sheet'] );
			$c          = self::costing( $j );
			unset( $c['expense_rows'], $c['purchase_rows'], $c['compare_rows'] );
			$cu         = $j['customer_id'] ? Soko_Ledger::customer( (int) $j['customer_id'] ) : null;
			$out[]      = array_merge( array( 'id' => (int) $j['id'], 'title' => $j['title'], 'customer' => $cu ? $cu['name'] : '', 'stage' => $j['stage'], 'completed' => $j['completed'], 'date' => $j['date'] ), $c );
		}
		return $out;
	}

	/* ================================================================ job file */

	public static function file( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		if ( ! self::can_see_job( $id ) ) {
			return self::err( 'You can open only the jobs you are on.', 403 );
		}
		$j = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		$c    = $j['customer_id'] ? Soko_Ledger::customer( (int) $j['customer_id'] ) : null;
		$docs = self::job_docs( $j );
		$out  = array(
			'job'       => $j,
			'customer'  => $c ? array_intersect_key( $c, array_flip( array( 'id', 'name', 'phone', 'email', 'address', 'county' ) ) ) : null,
			'docs'      => array_values( array_map( function ( $d ) { return array( 'id' => $d['id'], 'type' => $d['type'], 'number' => $d['number'], 'date' => $d['date'], 'status' => $d['status'], 'state' => $d['state'], 'total' => $d['total'], 'paid' => $d['paid'], 'currency' => $d['currency'] ); }, $docs ) ),
			'held'      => array_values( self::held( $id ) ),
			'planned'   => array(),
			'purchases' => $wpdb->get_results( $wpdb->prepare( 'SELECT p.id, p.number, p.status, p.date, p.total, s.name AS supplier FROM ' . soko_t( 'purchases' ) . ' p LEFT JOIN ' . soko_t( 'suppliers' ) . ' s ON s.id = p.supplier_id WHERE p.job_id = %d ORDER BY p.id', $id ), ARRAY_A ), // phpcs:ignore
			'incidents' => self::incident_rows( array( 'job_id' => $id ) ),
			'equipment' => $wpdb->get_results( $wpdb->prepare( 'SELECT id, tag, name, holder, out_at, due FROM ' . soko_t( 'equipment' ) . ' WHERE job_id = %d', $id ), ARRAY_A ), // phpcs:ignore
			'tickets'   => $wpdb->get_results( $wpdb->prepare( 'SELECT id, number, status, problem, created FROM ' . soko_t( 'tickets' ) . ' WHERE job_id = %d ORDER BY id DESC', $id ), ARRAY_A ), // phpcs:ignore
			'reviews'   => $wpdb->get_results( $wpdb->prepare( 'SELECT r.*, s.name AS supplier FROM ' . soko_t( 'reviews' ) . ' r LEFT JOIN ' . soko_t( 'suppliers' ) . ' s ON s.id = r.supplier_id WHERE r.job_id = %d ORDER BY r.id', $id ), ARRAY_A ), // phpcs:ignore
			'install'   => $wpdb->get_row( $wpdb->prepare( 'SELECT id, code, optin, next_service FROM ' . soko_t( 'installs' ) . ' WHERE job_id = %d', $id ), ARRAY_A ), // phpcs:ignore
			'timeline'  => self::timeline( $j, $docs ),
			'surveyed'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . soko_t( 'surveys' ) . ' WHERE job_id = %d', $id ) ), // phpcs:ignore
			'can_work'  => self::can_sheet( $id ) ? 1 : 0,
			'can_dss'   => ( soko_can( 'soko_settings' ) || soko_can( 'soko_crm' ) ) ? 1 : 0,
			'warranty_default' => self::warranty_text( $j ),
			'conditions' => self::conditions(),
			'verify_url' => home_url( '/verify/' ),
			'can_return' => self::can_work_job( $id ) ? 1 : 0,
			'can_issue' => ( soko_can( 'soko_stock' ) || soko_can( 'soko_equipment' ) || soko_can( 'soko_settings' ) ) ? 1 : 0,
		);
		// What the quotation planned, so the store knows what to issue.
		$basis = null;
		foreach ( $docs as $d ) {
			if ( 'quote' === $d['type'] && ( ! $basis || 'accepted' === $d['status'] ) ) {
				$basis = $d;
			}
		}
		if ( ! $basis ) {
			foreach ( $docs as $d ) {
				$basis = $d;
				break;
			}
		}
		if ( $basis ) {
			foreach ( Soko_Ledger::parts_lines( $basis['lines'] ) as $l ) {
				$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
				if ( $p && 'product' === $p['kind'] ) {
					$k = (int) $p['id'];
					$out['planned'][ $k ] = array( 'key' => 'p' . $k, 'product_id' => $k, 'name' => $p['name'], 'qty' => ( isset( $out['planned'][ $k ] ) ? $out['planned'][ $k ]['qty'] : 0 ) + (float) $l['qty'], 'stock' => (float) $p['stock'] );
				} elseif ( ! $p && '' !== trim( (string) $l['description'] ) && ! preg_match( '/\b(deposit|install|installation|commission|commissioning|labou?r|workmanship|transport|survey|service|delivery)\b/i', (string) $l['description'] ) ) {
					// Typed on the quotation (cable, mounting structure, accessories): not in the store, but the client expects it on site.
					$k = 'n' . strtolower( trim( (string) $l['description'] ) );
					$out['planned'][ $k ] = array( 'key' => substr( preg_replace( '/[^a-z0-9:_\- ]/', '', $k ), 0, 120 ), 'product_id' => 0, 'typed' => 1, 'name' => (string) $l['description'], 'unit' => isset( $l['unit'] ) ? (string) $l['unit'] : '', 'qty' => ( isset( $out['planned'][ $k ] ) ? $out['planned'][ $k ]['qty'] : 0 ) + (float) $l['qty'], 'stock' => '' );
				}
			}
			$out['planned'] = array_values( $out['planned'] );
		}
		// Items bought for the job that are typed (not stocked): shown with the materials so the team can tick them on site.
		$out['bought'] = array();
		foreach ( $wpdb->get_results( "SELECT number, job_id, items, status FROM " . soko_t( 'purchases' ) . " WHERE status = 'received' AND ( items LIKE '%job_id%' OR job_id > 0 )", ARRAY_A ) as $po ) { // phpcs:ignore
			foreach ( (array) json_decode( (string) $po['items'], true ) as $it ) {
				$ij = isset( $it['job_id'] ) ? (int) $it['job_id'] : (int) $po['job_id'];
				if ( $ij === (int) $id && empty( $it['product_id'] ) ) {
					$k = 'b' . strtolower( trim( (string) $it['name'] ) );
					if ( ! isset( $out['bought'][ $k ] ) ) {
						$out['bought'][ $k ] = array( 'key' => substr( preg_replace( '/[^a-z0-9:_\- ]/', '', $k ), 0, 120 ), 'name' => (string) $it['name'], 'qty' => 0 );
					}
					$out['bought'][ $k ]['qty'] += (float) $it['qty'];
				}
			}
		}
		$out['bought'] = array_values( $out['bought'] );
		if ( soko_sees_profit() ) {
			$out['costing'] = self::costing( $j );
		}
		if ( ! soko_sees_price() ) {
			foreach ( $out['docs'] as &$d ) {
				unset( $d['total'], $d['paid'] );
			}
			unset( $d );
		}
		if ( ! Soko_API::office() && ! soko_can( 'soko_crm' ) && ! isset( Soko_API::my_job_ids()[ $id ] ) && $out['customer'] ) {
			$out['customer'] = array( 'name' => $out['customer']['name'], 'county' => $out['customer']['county'] ); // store and board: no contact details
		}
		return $out;
	}

	/** The job as a story, oldest first: what happened, when and who did it. */
	public static function timeline( $j, $docs ) {
		global $wpdb;
		$t    = array();
		$name = function ( $uid ) {
			$u = $uid ? get_userdata( (int) $uid ) : null;
			return $u ? $u->display_name : '';
		};
		$t[] = array( 'at' => $j['created'], 'kind' => 'created', 'text' => 'Job opened' . ( $j['location'] ? ' for ' . $j['location'] : '' ) );
		foreach ( $docs as $d ) {
			$label = 'quote' === $d['type'] ? 'Quotation ' : 'Invoice ';
			$t[] = array( 'at' => $d['created'] ? $d['created'] : $d['date'], 'kind' => $d['type'], 'text' => $label . $d['number'] . ( 'accepted' === $d['status'] ? ' accepted' : '' ), 'ref' => $d['number'], 'doc' => $d['id'] );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT amount, received, code, method FROM ' . soko_t( 'payments' ) . " WHERE doc_id = %d AND status = 'matched'", $d['id'] ), ARRAY_A ) as $p ) { // phpcs:ignore
				$t[] = array( 'at' => $p['received'], 'kind' => 'payment', 'text' => 'Payment received on ' . $d['number'] . ( soko_sees_price() ? ': ' . soko_money( $p['amount'] ) : '' ), 'ref' => $p['code'] );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT number, created, status, received FROM ' . soko_t( 'purchases' ) . ' WHERE job_id = %d', $j['id'] ), ARRAY_A ) as $p ) { // phpcs:ignore
			$t[] = array( 'at' => $p['created'], 'kind' => 'purchase', 'text' => 'Ordered from supplier: ' . $p['number'], 'ref' => $p['number'] );
			if ( $p['received'] ) {
				$t[] = array( 'at' => $p['received'], 'kind' => 'purchase', 'text' => 'Received from supplier: ' . $p['number'], 'ref' => $p['number'] );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'job_log' ) . ' WHERE job_id = %d ORDER BY id', $j['id'] ), ARRAY_A ) as $l ) { // phpcs:ignore
			$t[] = array( 'at' => $l['created'], 'kind' => $l['kind'], 'text' => $l['text'], 'who' => $name( $l['user_id'] ), 'ref' => $l['ref'] );
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT number, created, status, closed FROM ' . soko_t( 'tickets' ) . ' WHERE job_id = %d', $j['id'] ), ARRAY_A ) as $tk ) { // phpcs:ignore
			$t[] = array( 'at' => $tk['created'], 'kind' => 'ticket', 'text' => 'Support ticket ' . $tk['number'] . ' opened', 'ref' => $tk['number'] );
			if ( $tk['closed'] ) {
				$t[] = array( 'at' => $tk['closed'], 'kind' => 'ticket', 'text' => 'Support ticket ' . $tk['number'] . ' closed', 'ref' => $tk['number'] );
			}
		}
		usort( $t, function ( $a, $b ) { return strcmp( (string) $a['at'], (string) $b['at'] ); } );
		return $t;
	}

	public static function note( $req ) {
		$id = (int) $req['id'];
		if ( ! self::can_work_job( $id ) ) {
			return self::err( 'You can update only the jobs you are on.', 403 );
		}
		$text = sanitize_text_field( (string) $req->get_param( 'text' ) );
		if ( mb_strlen( $text ) < 2 ) {
			return self::err( 'Write the note first.' );
		}
		self::log( $id, 'note', $text );
		return array( 'message' => 'Note added.' );
	}

	public static function labour( $req ) {
		global $wpdb;
		$id   = (int) $req['id'];
		$days = round( (float) $req->get_param( 'days' ), 2 );
		$plan = $req->get_param( 'plan_days' );
		if ( $days < 0 || $days > 1000 ) {
			return self::err( 'Enter the number of days on site.' );
		}
		$j = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		$sh = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		if ( null !== $plan ) {
			$sh['plan_days'] = max( 0, round( (float) $plan, 2 ) );
		}
		$wpdb->update( soko_t( 'jobs' ), array( 'labour_days' => $days, 'sheet' => wp_json_encode( $sh ) ), array( 'id' => $id ) );
		self::log( $id, 'labour', 'Days on site set to ' . soko_num( $days ) . ( null !== $plan ? ' (planned ' . soko_num( $sh['plan_days'] ) . ')' : '' ) );
		self::check_margin( $id );
		return array( 'message' => 'Saved.' );
	}

	/* ================================================================ job card and completion */

	/** The technician's job card: arrival, serial numbers, readings, photos, comment and signatures. */
	public static function save_sheet( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		if ( ! self::can_sheet( $id ) ) {
			return self::err( 'You can update only the jobs you are on.', 403 );
		}
		$j = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		$b  = (array) $req->get_json_params();
		$sh = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		$txt = function ( $v, $len = 500 ) { return sanitize_textarea_field( mb_substr( (string) $v, 0, $len ) ); };
		$locked = ! empty( $sh['signed_at'] ) && ! empty( $sh['dss_at'] );
		// Status can change after handover (a later visit finds it faulty, the warranty runs out); it is kept with its history.
		if ( isset( $b['condition'] ) && in_array( $b['condition'], self::conditions(), true ) && ( empty( $sh['condition'] ) || $sh['condition'] !== $b['condition'] ) ) {
			if ( ! empty( $sh['condition'] ) ) {
				$sh['condition_log']   = isset( $sh['condition_log'] ) ? (array) $sh['condition_log'] : array();
				$sh['condition_log'][] = array( 'from' => $sh['condition'], 'to' => $b['condition'], 'at' => soko_now(), 'by' => wp_get_current_user()->display_name, 'note' => $txt( isset( $b['condition_note'] ) ? $b['condition_note'] : '', 200 ) );
				self::log( $id, 'status', 'Job card status changed to ' . $b['condition'] );
			}
			$sh['condition'] = $b['condition'];
		}
		if ( $locked ) {
			foreach ( array( 'work', 'site_desc', 'solution', 'warranty_note', 'job_label', 'started', 'commissioned', 'completed_on', 'client_name' ) as $k ) {
				unset( $b[ $k ] ); // signed by both sides: the card's content is final
			}
		}
		foreach ( array( 'work' => 3000, 'site_desc' => 2000, 'solution' => 2000, 'warranty_note' => 400, 'job_label' => 160, 'comment' => 1000, 'client_name' => 120, 'tech_name' => 120, 'requested_by' => 120 ) as $k => $len ) {
			if ( isset( $b[ $k ] ) ) {
				$sh[ $k ] = $txt( $b[ $k ], $len );
			}
		}
		foreach ( array( 'started', 'commissioned', 'completed_on' ) as $k ) {
			if ( isset( $b[ $k ] ) ) {
				$sh[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $b[ $k ] ) ? (string) $b[ $k ] : '';
			}
		}
		// Items ticked on site against the quotation: who checked each one, and when.
		if ( isset( $b['site_check'] ) && is_array( $b['site_check'] ) ) {
			$sc = isset( $sh['site_check'] ) && is_array( $sh['site_check'] ) ? $sh['site_check'] : array();
			foreach ( $b['site_check'] as $k => $on ) {
				$k = substr( preg_replace( '/[^a-z0-9:_\- ]/', '', strtolower( (string) $k ) ), 0, 120 );
				if ( '' === $k ) {
					continue;
				}
				if ( $on ) {
					$sc[ $k ] = array( 'by' => wp_get_current_user()->display_name, 'at' => soko_now() );
				} else {
					unset( $sc[ $k ] );
				}
			}
			$sh['site_check'] = $sc;
		}
		if ( empty( $sh['vcode'] ) ) {
			$sh['vcode'] = self::new_vcode();
		}
		foreach ( array( 'serials', 'readings' ) as $k ) {
			if ( isset( $b[ $k ] ) && is_array( $b[ $k ] ) ) {
				$sh[ $k ] = array_slice( array_values( array_filter( array_map( function ( $r ) use ( $txt ) {
					$r = (array) $r;
					$a = $txt( isset( $r['item'] ) ? $r['item'] : '', 160 );
					$v = $txt( isset( $r['value'] ) ? $r['value'] : '', 160 );
					return ( '' === $a && '' === $v ) ? null : array( 'item' => $a, 'value' => $v );
				}, $b[ $k ] ) ) ), 0, 80 );
			}
		}
		foreach ( array( 'before', 'after' ) as $k ) {
			if ( isset( $b[ $k ] ) && is_array( $b[ $k ] ) ) {
				$sh[ $k ] = array_slice( array_values( array_filter( array_map( function ( $u ) {
					$u = is_array( $u ) ? $u : array( 'url' => $u );
					$url = esc_url_raw( isset( $u['url'] ) ? (string) $u['url'] : '' );
					return $url ? array( 'url' => soko_rel( $url ), 'at' => sanitize_text_field( isset( $u['at'] ) ? $u['at'] : soko_now() ), 'geo' => sanitize_text_field( isset( $u['geo'] ) ? $u['geo'] : '' ) ) : null;
				}, $b[ $k ] ) ) ), 0, 30 );
			}
		}
		if ( isset( $b['arrived'] ) && $b['arrived'] && empty( $sh['arrived'] ) ) {
			$sh['arrived'] = soko_now();
			self::log( $id, 'arrived', 'Arrived on site' );
		}
		if ( isset( $b['optin'] ) ) {
			$sh['optin'] = (int) ! empty( $b['optin'] );
		}
		// Signatures are small PNG drawings; they are stored privately, like receipts.
		foreach ( array( 'client_sig', 'tech_sig' ) as $k ) {
			if ( ! empty( $b[ $k ] ) && is_string( $b[ $k ] ) && 0 === strpos( $b[ $k ], 'data:image/png;base64,' ) ) {
				$png = base64_decode( substr( $b[ $k ], 22 ), true );
				if ( $png && strlen( $png ) < 400000 && 0 === strpos( $png, "\x89PNG" ) ) {
					$sh[ $k ] = self::private_file( $png, 'png' );
				}
			}
		}
		if ( ! empty( $b['signed'] ) ) {
			if ( empty( $sh['client_sig'] ) || empty( $sh['client_name'] ) ) {
				return self::err( 'The client signs and writes their name before the sheet is signed off.' );
			}
			if ( empty( $sh['signed_at'] ) ) {
				$sh['signed_at'] = soko_now();
				self::log( $id, 'signed', 'Job card signed by ' . $sh['client_name'] );
			}
		}
		// Sign-off for the company: the authorised signatory's name and signature go on the card.
		if ( ! empty( $b['dss_sign'] ) ) {
			if ( ! ( soko_can( 'soko_settings' ) || soko_can( 'soko_crm' ) ) ) {
				return self::err( 'Only the office signs off job cards for the company.', 403 );
			}
			if ( empty( $sh['dss_at'] ) ) {
				$sh['dss_at']    = soko_now();
				$sh['dss_by']    = get_current_user_id();
				$sh['dss_name']  = (string) soko_setting( 'jc_signatory', '' ) ? (string) soko_setting( 'jc_signatory', '' ) : wp_get_current_user()->display_name;
				$sh['dss_title'] = (string) soko_setting( 'jc_signatory_title', 'Technical Director' );
				$sh['dss_sig']   = (string) soko_setting( 'jc_signature', '' );
				self::log( $id, 'signed', 'Job card signed off for the company by ' . $sh['dss_name'] );
			}
		}
		if ( ! empty( $b['paper'] ) && is_string( $b['paper'] ) ) {
			$sh['paper'] = soko_rel( esc_url_raw( $b['paper'] ) ); // a photo of a signed paper job card
			if ( empty( $sh['signed_at'] ) ) {
				$sh['signed_at'] = soko_now();
				self::log( $id, 'signed', 'Signed paper job card added' );
			}
		}
		if ( ! empty( $sh['signed_at'] ) && ! empty( $sh['dss_at'] ) && empty( $sh['fp'] ) ) {
			$sh['fp'] = self::fingerprint( $j, $sh ); // fixed the moment both sides have signed
		}
		$wpdb->update( soko_t( 'jobs' ), array( 'sheet' => wp_json_encode( $sh ), 'updated' => soko_now() ), array( 'id' => $id ) );
		return array( 'message' => 'Saved.', 'sheet' => $sh );
	}

	/** What a job can be marked as on its job card. */
	public static function conditions() {
		return array( 'Tested working', 'Working', 'Partly working', 'Faulty', 'Under repair', 'Warranty expired' );
	}

	/** A code printed on the card and its QR, to confirm the card is genuine (no 0/O or 1/I to misread). */
	public static function new_vcode() {
		$a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$c = '';
		for ( $i = 0; $i < 12; $i++ ) {
			$c .= $a[ random_int( 0, strlen( $a ) - 1 ) ];
		}
		return $c;
	}

	/** Short fingerprint of what was signed; any later change to the card would not match it. */
	public static function fingerprint( $j, $sh ) {
		$keys = array( 'job_label', 'started', 'commissioned', 'completed_on', 'site_desc', 'work', 'solution', 'warranty_note', 'client_name', 'signed_at', 'dss_name', 'dss_at' );
		$v    = array( (int) $j['id'], (int) $j['customer_id'] );
		foreach ( $keys as $k ) {
			$v[] = isset( $sh[ $k ] ) ? (string) $sh[ $k ] : '';
		}
		return strtoupper( substr( hash_hmac( 'sha256', wp_json_encode( $v ), wp_salt( 'auth' ) ), 0, 8 ) );
	}

	/** Warranty line for the card, built from the products on the job and the agreed workmanship warranty. */
	public static function warranty_text( $j ) {
		$base  = Soko_Ledger::base_warranty();
		$names = array();
		foreach ( (array) get_option( 'soko_categories', array() ) as $c ) {
			if ( isset( $c['id'] ) ) {
				$names[ $c['id'] ] = isset( $c['name'] ) ? $c['name'] : $c['id'];
			}
		}
		$out = array();
		$kva = (float) $j['kva'] > 0 ? (float) $j['kva'] : Soko_Ledger::kva_from( $j['size'] );
		$choice = '';
		$docs = self::job_docs( $j );
		foreach ( $docs as $d ) {
			if ( ! empty( $d['meta']['workmanship'] ) ) {
				$choice = $d['meta']['workmanship'];
			}
			if ( ! $kva && ! empty( $d['meta']['kva'] ) ) {
				$kva = (float) $d['meta']['kva'];
			}
			if ( 'invoice' !== $d['type'] && count( $docs ) > 1 ) {
				continue;
			}
			foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
				$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
				if ( ! $p || 'product' !== $p['kind'] ) {
					continue;
				}
				$w = trim( (string) $p['warranty'] );
				if ( '' === $w && isset( $base[ $p['cat'] ] ) ) {
					$w = $base[ $p['cat'] ];
				}
				if ( '' === $w ) {
					continue;
				}
				$what = isset( $names[ $p['cat'] ] ) ? $names[ $p['cat'] ] : $p['name'];
				$out[ strtolower( $what ) ] = preg_replace( '/\s*warranty\s*$/i', '', $w ) . ' on ' . strtolower( $what );
			}
		}
		$wk = Soko_Ledger::workmanship_for( $kva, $choice );
		if ( $wk ) {
			$out['workmanship'] = preg_replace( '/\s*warranty\s*$/i', '', $wk ) . ' on workmanship';
		}
		return implode( ', ', array_values( $out ) );
	}

	/** Public check of a job card from its QR or code: genuine or not, and whether it still matches what was signed. */
	public static function verify_page( $code ) {
		global $wpdb;
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
		$row  = null;
		if ( strlen( $code ) === 12 ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'jobs' ) . ' WHERE sheet LIKE %s LIMIT 1', '%"vcode":"' . $wpdb->esc_like( $code ) . '"%' ), ARRAY_A ); // phpcs:ignore
		}
		echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Job card check</span>';
		if ( ! $row ) {
			echo '<h1>' . ( $code ? 'No job card has this code' : 'Check a job card' ) . '</h1><p>' . ( $code ? 'This code is not on any job card issued by ' . esc_html( soko_setting( 'business' ) ) . '. Check the code printed under the QR, or call us on ' . esc_html( soko_setting( 'phone' ) ) . '.' : 'Scan the QR code on the job card, or type the code printed under it.' ) . '</p>';
			echo '<form class="nfsearch" method="get"><label class="sr" for="vc">Job card code</label><input id="vc" name="c" placeholder="Code under the QR" value="' . esc_attr( $code ) . '"><button class="btn b-sun">Check</button></form></div></div></section>';
			return;
		}
		$j  = self::job( (int) $row['id'] );
		$sh = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		$c  = $j['customer_id'] ? Soko_Ledger::customer( (int) $j['customer_id'] ) : null;
		$ok = ! empty( $sh['fp'] ) && hash_equals( (string) $sh['fp'], self::fingerprint( $j, $sh ) );
		$dt = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : '—'; };
		$nm = $c ? $c['name'] : ( isset( $sh['client_name'] ) ? $sh['client_name'] : '' );
		echo '<h1>' . ( ! empty( $sh['fp'] ) ? ( $ok ? 'Genuine job card' : 'This job card has been changed' ) : 'Job card not yet signed off' ) . '</h1><p>' . ( ! empty( $sh['fp'] ) ? ( $ok ? 'Issued and signed by ' . esc_html( soko_setting( 'legal_name' ) ) . '. Compare the details below with the printed card.' : 'The details no longer match what was signed. Call ' . esc_html( soko_setting( 'phone' ) ) . '.' ) : 'This card exists but has not been signed by both the client and the company yet.' ) . '</p></div></div></section>';
		echo '<section class="band"><div class="wrap co"><div class="panel"><table class="ins-t"><tbody>';
		$rows = array(
			array( 'Job card', 'JOB-' . $j['id'] ),
			array( 'Client', $nm ),
			array( 'Location', $j['location'] ),
			array( 'Job', ! empty( $sh['job_label'] ) ? $sh['job_label'] : $j['title'] ),
			array( 'Installation started', $dt( ! empty( $sh['started'] ) ? $sh['started'] : '' ) ),
			array( 'Commissioned', $dt( ! empty( $sh['commissioned'] ) ? $sh['commissioned'] : '' ) ),
			array( 'Completed', $dt( ! empty( $sh['completed_on'] ) ? $sh['completed_on'] : $j['completed'] ) ),
			array( 'Status', ! empty( $sh['condition'] ) ? $sh['condition'] : '—' ),
			array( 'Signed by the client', ! empty( $sh['signed_at'] ) ? $sh['client_name'] . ', ' . $dt( $sh['signed_at'] ) : '—' ),
			array( 'Signed for the company', ! empty( $sh['dss_at'] ) ? $sh['dss_name'] . ( ! empty( $sh['dss_title'] ) ? ', ' . $sh['dss_title'] : '' ) . ', ' . $dt( $sh['dss_at'] ) : '—' ),
			array( 'Fingerprint', ! empty( $sh['fp'] ) ? $sh['fp'] : '—' ),
		);
		foreach ( $rows as $r ) {
			echo '<tr><td><b>' . esc_html( $r[0] ) . '</b></td><td>' . esc_html( $r[1] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( ! empty( $sh['condition_log'] ) ) {
			echo '<h3>Status history</h3><ul class="ins-l">';
			foreach ( (array) $sh['condition_log'] as $l ) {
				echo '<li><span>' . esc_html( $l['from'] . ' → ' . $l['to'] . ( $l['note'] ? ': ' . $l['note'] : '' ) ) . '</span><b>' . esc_html( $dt( $l['at'] ) ) . '</b></li>';
			}
			echo '</ul>';
		}
		echo '</div></div></section>';
	}

	/** Store a file under uploads with an unguessable name (signatures, sheets). */
	public static function private_file( $bytes, $ext ) {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'soko-receipts';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/index.php', '<?php // Silence.' ); // phpcs:ignore
			file_put_contents( $dir . '/.htaccess', "Options -Indexes\n" ); // phpcs:ignore
		}
		$name = wp_generate_password( 32, false, false ) . '.' . $ext;
		file_put_contents( $dir . '/' . $name, $bytes ); // phpcs:ignore
		return soko_rel( trailingslashit( $up['baseurl'] ) . 'soko-receipts/' . $name );
	}

	/**
	 * Complete a job: anything the quotation planned that was never issued is issued now, every cost
	 * held on the job becomes cost of goods sold on the completion date, and the installation page is created.
	 */
	public static function complete( $req ) {
		global $wpdb;
		$id   = (int) $req['id'];
		if ( ! self::can_sheet( $id ) ) {
			return self::err( 'You can complete only the jobs you are on.', 403 );
		}
		$j    = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		$date = sanitize_text_field( (string) $req->get_param( 'date' ) );
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : soko_today();
		if ( $date > soko_today() ) {
			return self::err( 'The completion date cannot be in the future.' );
		}
		$lk = Soko_Accounts::locked( $date );
		if ( $lk ) {
			return $lk;
		}
		if ( 'reopen' === $req->get_param( 'action' ) ) {
			if ( ! soko_can( 'soko_reports' ) && ! soko_can( 'soko_settings' ) ) {
				return self::err( 'Ask the manager or accountant to reopen a completed job.', 403 );
			}
			if ( $j['completed'] && ( $lk = Soko_Accounts::locked( $j['completed'] ) ) ) { // phpcs:ignore
				return $lk;
			}
			$wpdb->update( soko_t( 'jobs' ), array( 'completed' => null ), array( 'id' => $id ) );
			self::log( $id, 'reopened', 'Job reopened' );
			Soko_Accounts::flush();
			return array( 'message' => 'Job reopened.' );
		}
		if ( $j['completed'] ) {
			return self::err( 'This job is already completed.' );
		}
		$sh = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		if ( empty( $sh['signed_at'] ) && ! $req->get_param( 'without_sheet' ) ) {
			return self::err( 'Get the job card signed by the client first (or add a photo of the signed paper job card).' );
		}
		// What the quotation or invoice planned but the store never issued is issued on the completion date, so stock stays right.
		$held = self::held( $id );
		$docs = self::job_docs( $j );
		$plan = array();
		foreach ( $docs as $d ) {
			if ( 'invoice' === $d['type'] && ! empty( $d['job_costed'] ) ) {
				foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
					$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
					if ( $p && 'product' === $p['kind'] ) {
						$plan[ (int) $p['id'] ] = ( isset( $plan[ (int) $p['id'] ] ) ? $plan[ (int) $p['id'] ] : 0 ) + (float) $l['qty'];
					}
				}
			}
		}
		$auto = array();
		foreach ( $plan as $pid => $q ) {
			$got  = isset( $held[ $pid ] ) ? $held[ $pid ]['issued'] : 0;
			$need = round( $q - $got, 2 );
			if ( $need > 0.0001 ) {
				$p = Soko_Ledger::product( $pid );
				Soko_Ledger::move( $pid, -1 * $need, 'Issued to job', 'JOB-' . $id, true, (float) $p['cost'], $date, $id );
				$auto[] = soko_num( $need ) . ' × ' . $p['name'];
			}
		}
		if ( $auto ) {
			self::log( $id, 'issue', 'Issued at completion (invoiced but not yet issued): ' . implode( ', ', $auto ) );
		}
		$stages = (array) soko_setting( 'job_stages', array() );
		$upd    = array( 'completed' => $date, 'updated' => soko_now() );
		if ( in_array( 'Commissioned', $stages, true ) ) {
			$upd['stage'] = 'Commissioned';
		}
		$wpdb->update( soko_t( 'jobs' ), $upd, array( 'id' => $id ) );
		self::log( $id, 'completed', 'Job completed on ' . date_i18n( 'j M Y', strtotime( $date ) ) );
		Soko_Accounts::flush();
		$ins = self::make_install( self::job( $id ) );
		return array( 'message' => 'Job completed.' . ( $ins ? ' The installation page is ready.' : '' ), 'install' => $ins );
	}

	/* ================================================================ installations */

	/** Parse "25 years", "2 yrs", "6 months" into months. */
	public static function months_of( $w ) {
		if ( preg_match( '/(\d+(?:\.\d+)?)\s*(years?|yrs?)/i', (string) $w, $m ) ) {
			return (int) round( (float) $m[1] * 12 );
		}
		if ( preg_match( '/(\d+)\s*months?/i', (string) $w, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	public static function make_install( $j ) {
		global $wpdb;
		if ( ! $j ) {
			return null;
		}
		$T   = soko_t( 'installs' );
		$cur = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE job_id = %d", $j['id'] ), ARRAY_A ); // phpcs:ignore
		$sh  = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		$on  = $j['completed'] ? $j['completed'] : soko_today();
		$add = function ( $months ) use ( $on ) {
			return $months > 0 ? gmdate( 'Y-m-d', strtotime( $on . ' +' . (int) $months . ' months' ) ) : '';
		};
		$parts = array();
		$base  = Soko_Ledger::base_warranty();
		$names = array();
		foreach ( (array) get_option( 'soko_categories', array() ) as $c ) {
			if ( isset( $c['id'] ) ) {
				$names[ $c['id'] ] = isset( $c['name'] ) ? $c['name'] : $c['id'];
			}
		}
		$kva = (float) $j['kva'] > 0 ? (float) $j['kva'] : Soko_Ledger::kva_from( $j['size'] );
		foreach ( self::job_docs( $j ) as $d ) {
			if ( ! $kva && ! empty( $d['meta']['kva'] ) ) {
				$kva = (float) $d['meta']['kva'];
			}
			if ( 'invoice' !== $d['type'] && count( self::job_docs( $j ) ) > 1 ) {
				continue;
			}
			foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $l ) {
				$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
				if ( ! $p || 'product' !== $p['kind'] ) {
					continue;
				}
				$w = trim( (string) $p['warranty'] );
				if ( '' === $w && isset( $base[ $p['cat'] ] ) ) {
					$w = $base[ $p['cat'] ];
				}
				$mo = self::months_of( $w );
				$parts[ $p['id'] ] = array( 'item' => $p['name'], 'qty' => ( isset( $parts[ $p['id'] ] ) ? $parts[ $p['id'] ]['qty'] : 0 ) + (float) $l['qty'], 'warranty' => $w, 'until' => $add( $mo ), 'kind' => 'manufacturer' );
			}
		}
		$choice = '';
		foreach ( self::job_docs( $j ) as $d ) {
			if ( ! empty( $d['meta']['workmanship'] ) ) {
				$choice = $d['meta']['workmanship']; // what was agreed on the quotation or invoice
			}
		}
		$wk   = Soko_Ledger::workmanship_for( $kva, $choice );
		$data = array(
			'system'      => trim( preg_replace( '/\s*·\s*(INV|QUO|Q)-?\d+\s*$/u', '', (string) $j['title'] ) ),
			'size'        => $j['size'] ? $j['size'] : ( $kva ? soko_num( $kva ) . ' kVA' : '' ),
			'site'        => $j['location'],
			'installed'   => $on,
			'components'  => array_values( $parts ),
			'workmanship' => $wk ? array( 'warranty' => $wk, 'until' => $add( self::months_of( $wk ) ) ) : null,
			'serials'     => isset( $sh['serials'] ) ? $sh['serials'] : array(),
			'service_months' => (int) soko_setting( 'service_months', 6 ),
		);
		$next = (int) $data['service_months'] > 0 ? $add( (int) $data['service_months'] ) : null;
		$row  = array( 'job_id' => $j['id'], 'customer_id' => (int) $j['customer_id'], 'data' => wp_json_encode( $data ), 'optin' => (int) ! empty( $sh['optin'] ), 'next_service' => $next );
		if ( $cur ) {
			$wpdb->update( $T, $row, array( 'id' => $cur['id'] ) );
			$code = $cur['code'];
		} else {
			$code = strtolower( wp_generate_password( 14, false, false ) );
			$wpdb->insert( $T, array_merge( $row, array( 'code' => $code, 'created' => soko_now() ) ) );
		}
		return array( 'code' => $code, 'url' => home_url( '/installation/?c=' . $code ) );
	}

	/** Public page behind the QR sticker: the system, its warranties, service history and Report a problem. No phone, address or photos. */
	public static function installation_page( $code ) {
		global $wpdb;
		$ins = $code ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'installs' ) . ' WHERE code = %s', $code ), ARRAY_A ) : null; // phpcs:ignore
		$s   = Soko_Settings::all();
		if ( ! $ins ) {
			echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Installation</span><h1>We could not find that installation</h1><p>Scan the code on your system again, or call us on ' . esc_html( $s['phone'] ) . '.</p></div></div></section>';
			return;
		}
		$d    = soko_json( $ins['data'] );
		$j    = self::job( (int) $ins['job_id'] );
		$c    = $ins['customer_id'] ? Soko_Ledger::customer( (int) $ins['customer_id'] ) : null;
		$tk   = $wpdb->get_results( $wpdb->prepare( 'SELECT number, status, created, closed FROM ' . soko_t( 'tickets' ) . ' WHERE ( install_id = %d ) OR ( job_id > 0 AND job_id = %d ) ORDER BY id DESC LIMIT 10', $ins['id'], $ins['job_id'] ), ARRAY_A ); // phpcs:ignore
		$date = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		$first = $c ? strtok( (string) $c['name'], ' ' ) : '';
		echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Your installation</span><h1>' . esc_html( $d['system'] ? $d['system'] : 'Your system' ) . '</h1><p>' . esc_html( trim( ( $first ? 'For ' . $first . ' · ' : '' ) . ( $d['size'] ? $d['size'] . ' · ' : '' ) . 'Installed ' . $date( $d['installed'] ), ' ·' ) ) . '</p></div></div></section>';
		echo '<section class="band"><div class="wrap co"><div class="panel">';
		if ( ! empty( $d['partner'] ) ) {
			echo '<p class="ins-p">Installed by ' . esc_html( $d['partner'] ) . '. Support by Dynamic Smart Systems, 24/7.</p>';
		}
		echo '<h3>Warranty</h3><table class="ins-t"><thead><tr><th>Item</th><th>Warranty</th><th>Until</th></tr></thead><tbody>';
		if ( ! empty( $d['workmanship'] ) ) {
			echo '<tr><td><b>Workmanship warranty</b><br><small>' . esc_html( ! empty( $d['workmanship']['by'] ) ? $d['workmanship']['by'] : 'Dynamic Smart Systems' ) . '</small></td><td>' . esc_html( $d['workmanship']['warranty'] ) . '</td><td>' . esc_html( $date( $d['workmanship']['until'] ) ) . '</td></tr>';
		}
		foreach ( (array) $d['components'] as $p ) {
			echo '<tr><td>' . esc_html( ( $p['qty'] > 1 ? soko_num( $p['qty'] ) . ' × ' : '' ) . $p['item'] ) . '<br><small>Manufacturer warranty</small></td><td>' . esc_html( $p['warranty'] ? $p['warranty'] : '-' ) . '</td><td>' . esc_html( $date( $p['until'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( ! empty( $d['serials'] ) ) {
			echo '<h3>Serial numbers</h3><ul class="ins-l">';
			foreach ( (array) $d['serials'] as $r ) {
				echo '<li><span>' . esc_html( $r['item'] ) . '</span><b>' . esc_html( $r['value'] ) . '</b></li>';
			}
			echo '</ul>';
		}
		echo '<h3>Service history</h3><ul class="ins-l"><li><span>Installed and handed over</span><b>' . esc_html( $date( $d['installed'] ) ) . '</b></li>';
		foreach ( (array) $tk as $t ) {
			echo '<li><span>Support request ' . esc_html( $t['number'] ) . ( $t['closed'] ? ', fixed' : ', ' . strtolower( $t['status'] ) ) . '</span><b>' . esc_html( $date( $t['closed'] ? $t['closed'] : $t['created'] ) ) . '</b></li>';
		}
		if ( $ins['next_service'] ) {
			echo '<li><span>Next service due</span><b>' . esc_html( $date( $ins['next_service'] ) ) . '</b></li>';
		}
		echo '</ul>';
		echo '<h3>How did we do?</h3><form data-review-form novalidate><input type="hidden" name="code" value="' . esc_attr( $ins['code'] ) . '"><div class="f"><label for="rRate">Your rating</label><select id="rRate" name="rating" required><option value="">Choose</option><option value="5">5, excellent</option><option value="4">4, good</option><option value="3">3, fair</option><option value="2">2, poor</option><option value="1">1, very poor</option></select></div><div class="f"><label for="rText">Comment</label><textarea id="rText" name="comment" rows="3"></textarea></div><div class="f"><label for="rName">Your name</label><input id="rName" name="name" autocomplete="name"></div><label class="chk"><input type="checkbox" name="consent" value="1"> You may show my review on your website</label><button class="btn b-line">Send review</button><p class="formmsg" role="status"></p></form>';
		echo '</div><aside class="panel"><h3>Something not working?</h3><p>Tell us here and we will call you back. Our support line is answered 24/7.</p>';
		echo '<form data-problem-form novalidate><input type="hidden" name="code" value="' . esc_attr( $ins['code'] ) . '"><div class="f"><label for="pName">Your name</label><input id="pName" name="name" autocomplete="name" required></div><div class="f"><label for="pPhone">Phone</label><input id="pPhone" name="phone" inputmode="tel" autocomplete="tel" required></div><div class="f"><label for="pText">What is happening?</label><textarea id="pText" name="problem" rows="4" required></textarea></div><button class="btn b-sun">Report a problem</button><p class="formmsg" role="status"></p></form>';
		$wa = preg_replace( '/\D/', '', (string) $s['whatsapp'] );
		echo '<div class="row" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px"><a class="btn b-line" href="tel:' . esc_attr( preg_replace( '/\s/', '', $s['phone'] ) ) . '">Call ' . esc_html( $s['phone'] ) . '</a>' . ( $wa ? '<a class="btn b-line" href="https://wa.me/' . esc_attr( $wa ) . '?text=' . rawurlencode( 'Hello, about my installation ' . $ins['code'] ) . '">WhatsApp us</a>' : '' ) . '</div>';
		echo '</aside></div></section>';
	}

	/** The public "Report a problem" form opens a support ticket on the job. */
	public static function public_problem( $req ) {
		global $wpdb;
		$b    = (array) $req->get_json_params();
		$code = sanitize_text_field( isset( $b['code'] ) ? $b['code'] : '' );
		$ins  = $code ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'installs' ) . ' WHERE code = %s', $code ), ARRAY_A ) : null; // phpcs:ignore
		if ( ! $ins ) {
			return self::err( 'We could not find that installation. Please call us.', 404 );
		}
		$tr = get_transient( 'soko_prob_' . md5( $code ) );
		if ( $tr && (int) $tr >= 5 ) {
			return self::err( 'We have your messages. Please call us if it is urgent.', 429 );
		}
		set_transient( 'soko_prob_' . md5( $code ), (int) $tr + 1, HOUR_IN_SECONDS );
		$name  = sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' );
		$phone = isset( $b['phone'] ) ? (string) $b['phone'] : '';
		$text  = sanitize_textarea_field( isset( $b['problem'] ) ? $b['problem'] : '' );
		if ( mb_strlen( $name ) < 2 || ! soko_phone_valid( $phone ) || mb_strlen( $text ) < 5 ) {
			return self::err( 'Please give your name, a phone number we can call, and what is happening.' );
		}
		$id = self::new_ticket( array( 'customer_id' => (int) $ins['customer_id'], 'job_id' => (int) $ins['job_id'], 'install_id' => (int) $ins['id'], 'partner_id' => (int) $ins['partner_id'], 'name' => $name, 'phone' => soko_phone( $phone ), 'problem' => $text, 'source' => 'Installation page', 'priority' => 'Normal' ) );
		if ( $ins['partner_id'] ) {
			$pp = Soko_Ledger::customer( (int) $ins['partner_id'] );
			if ( $pp && is_email( $pp['email'] ) ) {
				soko_mail( $pp['email'], 'Your customer ' . $name . ' has asked for support', "Hello,\n\n$name reported a problem with the system you installed:\n\n$text\n\nWe are handling it and will keep you informed. Ticket " . sprintf( 'TCK-%04d', $id ) . ".\n\n" . soko_setting( 'business' ) . "\n" . soko_setting( 'phone' ) );
			}
		}
		$to = soko_setting( 'notify_email' );
		if ( $to ) {
			wp_mail( $to, 'New support request from an installation page', "Name: $name\nPhone: $phone\n\n$text\n\n" . home_url( '/desk/#tickets/' . $id ) );
		}
		return array( 'ok' => true, 'message' => 'Thank you. We have your request and will call you back.' );
	}

	/* ================================================================ claims */

	/** A technician's small job cost (transport, fuel, meals): submitted for the accountant to approve. */
	public static function claim( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		if ( ! self::can_sheet( $id ) ) {
			return self::err( 'You can claim only for the jobs you are on.', 403 );
		}
		$b   = (array) $req->get_json_params();
		$amt = round( (float) ( isset( $b['amount'] ) ? $b['amount'] : 0 ), 2 );
		if ( $amt <= 0 || $amt > 1000000 ) {
			return self::err( 'Enter the amount you paid.' );
		}
		$cat = sanitize_text_field( isset( $b['category'] ) ? $b['category'] : 'Transport and fuel' );
		$date = sanitize_text_field( isset( $b['date'] ) ? $b['date'] : soko_today() );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > soko_today() ) {
			$date = soko_today();
		}
		$receipt = ! empty( $b['receipt'] ) ? Soko_API::private_receipt( esc_url_raw( $b['receipt'] ) ) : '';
		$wpdb->insert(
			soko_t( 'expenses' ),
			array(
				'date'        => $date,
				'category'    => $cat,
				'description' => trim( ( soko_worker() ? soko_worker() . ': ' : '' ) . sanitize_text_field( isset( $b['description'] ) ? $b['description'] : '' ), ': ' ),
				'amount'      => $amt,
				'vat'         => 0,
				'method'      => 'Staff claim',
				'reference'   => strtoupper( sanitize_text_field( isset( $b['reference'] ) ? $b['reference'] : '' ) ),
				'receipt'     => $receipt,
				'user_id'     => get_current_user_id(),
				'job_id'      => $id,
				'status'      => 'Submitted',
				'claimant'    => get_current_user_id(),
				'created'     => soko_now(),
			)
		);
		self::log( $id, 'claim', 'Expense claim submitted: ' . $cat . ', ' . soko_money( $amt ) );
		return array( 'message' => 'Claim sent for approval.' );
	}

	public static function claims( $req ) {
		global $wpdb;
		$E     = soko_t( 'expenses' );
		$where = 'claimant > 0';
		if ( ! soko_can( 'soko_expenses' ) ) {
			$where .= $wpdb->prepare( ' AND claimant = %d', get_current_user_id() );
		}
		$rows = $wpdb->get_results( "SELECT e.*, j.title AS job FROM $E e LEFT JOIN " . soko_t( 'jobs' ) . " j ON j.id = e.job_id WHERE $where ORDER BY e.id DESC LIMIT 300", ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$u          = get_userdata( (int) $r['claimant'] );
			$r['who']   = $u ? $u->display_name : '';
			$r['amount'] = (float) $r['amount'];
		}
		return $rows;
	}

	public static function claim_action( $req ) {
		global $wpdb;
		$E  = soko_t( 'expenses' );
		$e  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $E WHERE id = %d AND claimant > 0", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		$w  = (string) $req['what'];
		if ( ! $e ) {
			return self::err( 'Claim not found.', 404 );
		}
		if ( (int) $e['claimant'] === get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return self::err( 'Someone else approves your own claims.', 403 );
		}
		$lk = Soko_Accounts::locked( 'reimburse' === $w ? soko_today() : $e['date'] );
		if ( $lk ) {
			return $lk;
		}
		if ( 'approve' === $w ) {
			if ( 'Submitted' !== $e['status'] ) {
				return self::err( 'Only submitted claims can be approved.' );
			}
			$wpdb->update( $E, array( 'status' => 'Approved' ), array( 'id' => $e['id'] ) );
			if ( $e['job_id'] ) {
				self::log( (int) $e['job_id'], 'claim', 'Expense claim approved: ' . soko_money( $e['amount'] ) );
				self::check_margin( (int) $e['job_id'] );
			}
			$msg = 'Approved. It now shows as owed to the staff member.';
		} elseif ( 'reject' === $w ) {
			if ( 'Submitted' !== $e['status'] ) {
				return self::err( 'Only submitted claims can be rejected.' );
			}
			$wpdb->update( $E, array( 'status' => 'Rejected', 'description' => trim( $e['description'] . ' (Rejected: ' . sanitize_text_field( (string) $req->get_param( 'reason' ) ) . ')' ) ), array( 'id' => $e['id'] ) );
			$msg = 'Rejected.';
		} else {
			if ( 'Approved' !== $e['status'] ) {
				return self::err( 'Approve the claim before paying it back.' );
			}
			$method = (string) $req->get_param( 'method' );
			$acc    = Soko_Accounts::money_account( $method ? $method : 'mpesa' );
			$u      = get_userdata( (int) $e['claimant'] );
			Soko_Accounts::journal( soko_today(), 'Claim paid back to ' . ( $u ? $u->display_name : 'staff' ) . ' (' . $e['category'] . ')', array( array( 'code' => Soko_Accounts::code( 'claims' ), 'debit' => (float) $e['amount'], 'credit' => 0 ), array( 'code' => $acc, 'debit' => 0, 'credit' => (float) $e['amount'] ) ), 'claim_pay', 'CLAIM-' . $e['id'] );
			$wpdb->update( $E, array( 'status' => 'Reimbursed' ), array( 'id' => $e['id'] ) );
			$msg = 'Paid back and recorded.';
		}
		Soko_Accounts::flush();
		soko_log( 'Claim ' . $w, 'expenses', (string) $e['id'] );
		return array( 'message' => $msg );
	}

	/* ================================================================ tools and equipment */

	public static function equipment( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT e.*, j.title AS job FROM ' . soko_t( 'equipment' ) . ' e LEFT JOIN ' . soko_t( 'jobs' ) . ' j ON j.id = e.job_id ORDER BY e.tag, e.name', ARRAY_A ); // phpcs:ignore
		$today = soko_today();
		foreach ( $rows as &$r ) {
			$r['id']      = (int) $r['id'];
			$r['value']   = (float) $r['value'];
			$r['overdue'] = ( $r['holder'] && $r['due'] && $r['due'] < $today ) ? 1 : 0;
			if ( ! soko_can( 'soko_equipment' ) && ! soko_can( 'soko_settings' ) ) {
				unset( $r['value'] );
			}
		}
		return $rows;
	}

	public static function save_equipment( $req ) {
		global $wpdb;
		$T  = soko_t( 'equipment' );
		$b  = (array) $req->get_json_params();
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = array();
		foreach ( array( 'tag' => 40, 'name' => 190, 'kind' => 60, 'notes' => 1000 ) as $k => $len ) {
			if ( isset( $b[ $k ] ) ) {
				$row[ $k ] = mb_substr( sanitize_text_field( $b[ $k ] ), 0, $len );
			}
		}
		if ( isset( $b['value'] ) ) {
			$row['value'] = max( 0, round( (float) $b['value'], 2 ) );
		}
		if ( isset( $b['cond'] ) && in_array( $b['cond'], array( 'OK', 'Needs repair', 'Damaged', 'Lost', 'Retired' ), true ) ) {
			$row['cond'] = $b['cond'];
		}
		if ( ! $id ) {
			if ( empty( $row['name'] ) ) {
				return self::err( 'Give the item a name.' );
			}
			if ( empty( $row['tag'] ) ) {
				$n          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $T" ) + 1; // phpcs:ignore
				$row['tag'] = sprintf( 'EQ-%03d', $n );
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE tag = %s", $row['tag'] ) ) ) { // phpcs:ignore
				return self::err( 'Another item already has the tag ' . $row['tag'] . '.' );
			}
			$row['created'] = soko_now();
			$wpdb->insert( $T, $row );
			$id = (int) $wpdb->insert_id;
			self::equip_note( $id, 'added', '', 0, isset( $row['cond'] ) ? $row['cond'] : 'OK', 'Added to the register' );
		} else {
			if ( ! empty( $row['tag'] ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE tag = %s AND id <> %d", $row['tag'], $id ) ) ) { // phpcs:ignore
				return self::err( 'Another item already has the tag ' . $row['tag'] . '.' );
			}
			$wpdb->update( $T, $row, array( 'id' => $id ) );
		}
		return array( 'message' => 'Saved.', 'id' => $id );
	}

	private static function equip_note( $id, $action, $holder, $job_id, $cond, $note ) {
		global $wpdb;
		$wpdb->insert( soko_t( 'equip_log' ), array( 'equip_id' => $id, 'action' => $action, 'holder' => mb_substr( (string) $holder, 0, 120 ), 'job_id' => (int) $job_id, 'cond' => (string) $cond, 'note' => mb_substr( (string) $note, 0, 250 ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
	}

	/** Sign a tool out to a person (and job) with a return date, or back in with its condition. */
	/** A named set of tools taken to a kind of job (solar installation, welding, CCTV), so they go out in one step. */
	public static function save_kit( $req ) {
		$b    = (array) $req->get_json_params();
		$name = trim( sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' ) );
		$kits = get_option( 'soko_tool_kits', array() );
		$kits = is_array( $kits ) ? $kits : array();
		if ( '' === $name ) {
			return self::err( 'Name the kit, for example "Solar installation" or "Welding".' );
		}
		$key = strtolower( $name );
		if ( ! empty( $b['delete'] ) ) {
			unset( $kits[ $key ] );
			update_option( 'soko_tool_kits', $kits, false );
			return array( 'message' => 'Kit ' . $name . ' removed.' );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( isset( $b['ids'] ) ? $b['ids'] : array() ) ) ) ) );
		if ( ! $ids ) {
			return self::err( 'Tick the tools that belong in this kit.' );
		}
		$kits[ $key ] = array( 'name' => mb_substr( $name, 0, 60 ), 'ids' => $ids );
		update_option( 'soko_tool_kits', $kits, false );
		soko_log( 'Saved tool kit ' . $name, 'equipment', $name );
		return array( 'message' => 'Kit ' . $name . ' saved with ' . count( $ids ) . ' tool' . ( 1 === count( $ids ) ? '' : 's' ) . '.' );
	}

	public static function equip_move( $req ) {
		global $wpdb;
		$T = soko_t( 'equipment' );
		$e = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id = %d", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		$b = (array) $req->get_json_params();
		if ( ! $e ) {
			return self::err( 'Item not found.', 404 );
		}
		if ( 'out' === $req['what'] ) {
			if ( $e['holder'] ) {
				return self::err( $e['name'] . ' is already out with ' . $e['holder'] . '. Sign it back in first.' );
			}
			if ( in_array( $e['cond'], array( 'Lost', 'Retired', 'Damaged' ), true ) ) {
				return self::err( $e['name'] . ' is marked ' . strtolower( $e['cond'] ) . '.' );
			}
			$who = sanitize_text_field( isset( $b['holder'] ) ? $b['holder'] : '' );
			if ( mb_strlen( $who ) < 2 ) {
				return self::err( 'Who is taking it?' );
			}
			$job = isset( $b['job_id'] ) ? (int) $b['job_id'] : 0;
			$due = isset( $b['due'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['due'] ) ? $b['due'] : gmdate( 'Y-m-d', strtotime( soko_today() . ' +1 day' ) );
			$wpdb->update( $T, array( 'holder' => $who, 'job_id' => $job, 'out_at' => soko_now(), 'due' => $due ), array( 'id' => $e['id'] ) );
			self::equip_note( $e['id'], 'out', $who, $job, $e['cond'], 'Due back ' . date_i18n( 'j M Y', strtotime( $due ) ) );
			if ( $job ) {
				self::log( $job, 'equipment', $e['name'] . ' (' . $e['tag'] . ') signed out to ' . $who );
			}
			return array( 'message' => 'Signed out to ' . $who . '.' );
		}
		if ( ! $e['holder'] ) {
			return self::err( 'This item is already in the store.' );
		}
		$cond = isset( $b['cond'] ) && in_array( $b['cond'], array( 'OK', 'Needs repair', 'Damaged', 'Lost' ), true ) ? $b['cond'] : 'OK';
		$note = sanitize_text_field( isset( $b['note'] ) ? $b['note'] : '' );
		$wpdb->update( $T, array( 'holder' => '', 'job_id' => 0, 'out_at' => null, 'due' => null, 'cond' => $cond ), array( 'id' => $e['id'] ) );
		self::equip_note( $e['id'], 'in', $e['holder'], $e['job_id'], $cond, $note );
		if ( $e['job_id'] ) {
			self::log( (int) $e['job_id'], 'equipment', $e['name'] . ' (' . $e['tag'] . ') returned' . ( 'OK' !== $cond ? ', ' . strtolower( $cond ) : '' ) );
		}
		if ( in_array( $cond, array( 'Damaged', 'Lost' ), true ) ) {
			self::new_incident( array( 'kind' => 'Lost' === $cond ? 'equipment_lost' : 'equipment_damaged', 'equip_id' => (int) $e['id'], 'job_id' => (int) $e['job_id'], 'person' => $e['holder'], 'cost' => (float) $e['value'], 'note' => $note, 'photo' => isset( $b['photo'] ) ? $b['photo'] : '' ) );
			return array( 'message' => 'Signed in as ' . strtolower( $cond ) . '. A damage report is open for the manager.' );
		}
		return array( 'message' => 'Signed back in.' );
	}

	public static function equip_log( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT l.*, j.title AS job FROM ' . soko_t( 'equip_log' ) . ' l LEFT JOIN ' . soko_t( 'jobs' ) . ' j ON j.id = l.job_id WHERE l.equip_id = %d ORDER BY l.id DESC LIMIT 200', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$u        = get_userdata( (int) $r['user_id'] );
			$r['by']  = $u ? $u->display_name : '';
		}
		return $rows;
	}

	/* ================================================================ damage, loss and shortage reports */

	const INCIDENTS = array(
		'arrival'           => 'Broken on arrival from supplier',
		'site'              => 'Broken on site',
		'equipment_damaged' => 'Tool or equipment damaged',
		'equipment_lost'    => 'Tool or equipment lost',
		'short'             => 'Short delivery from supplier',
	);

	public static function new_incident( $a ) {
		global $wpdb;
		$photo = ! empty( $a['photo'] ) ? Soko_API::private_receipt( esc_url_raw( $a['photo'] ) ) : '';
		$wpdb->insert(
			soko_t( 'incidents' ),
			array(
				'kind'        => isset( self::INCIDENTS[ $a['kind'] ] ) ? $a['kind'] : 'site',
				'job_id'      => isset( $a['job_id'] ) ? (int) $a['job_id'] : 0,
				'equip_id'    => isset( $a['equip_id'] ) ? (int) $a['equip_id'] : 0,
				'product_id'  => isset( $a['product_id'] ) ? (int) $a['product_id'] : 0,
				'qty'         => isset( $a['qty'] ) ? round( (float) $a['qty'], 2 ) : 0,
				'cost'        => isset( $a['cost'] ) ? round( (float) $a['cost'], 2 ) : 0,
				'supplier_id' => isset( $a['supplier_id'] ) ? (int) $a['supplier_id'] : 0,
				'purchase_id' => isset( $a['purchase_id'] ) ? (int) $a['purchase_id'] : 0,
				'person'      => mb_substr( sanitize_text_field( isset( $a['person'] ) ? $a['person'] : '' ), 0, 120 ),
				'photo'       => $photo,
				'note'        => sanitize_textarea_field( isset( $a['note'] ) ? $a['note'] : '' ),
				'status'      => 'Open',
				'date'        => isset( $a['date'] ) ? $a['date'] : soko_today(),
				'user_id'     => get_current_user_id(),
				'created'     => soko_now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! empty( $a['job_id'] ) ) {
			self::log( (int) $a['job_id'], 'incident', self::INCIDENTS[ isset( self::INCIDENTS[ $a['kind'] ] ) ? $a['kind'] : 'site' ] . ( ! empty( $a['note'] ) ? ': ' . $a['note'] : '' ), 'INC-' . $id );
		}
		return $id;
	}

	public static function incident_rows( $where = array() ) {
		global $wpdb;
		$I   = soko_t( 'incidents' );
		$sql = "SELECT i.*, p.name AS product, e.name AS equipment, e.tag, s.name AS supplier, j.title AS job, po.number AS po FROM $I i LEFT JOIN " . soko_t( 'products' ) . ' p ON p.id = i.product_id LEFT JOIN ' . soko_t( 'equipment' ) . ' e ON e.id = i.equip_id LEFT JOIN ' . soko_t( 'suppliers' ) . ' s ON s.id = i.supplier_id LEFT JOIN ' . soko_t( 'jobs' ) . ' j ON j.id = i.job_id LEFT JOIN ' . soko_t( 'purchases' ) . ' po ON po.id = i.purchase_id WHERE 1=1';
		if ( ! empty( $where['job_id'] ) ) {
			$sql .= $wpdb->prepare( ' AND i.job_id = %d', $where['job_id'] );
		}
		if ( ! empty( $where['mine'] ) ) {
			$ids  = array_keys( Soko_API::my_job_ids() );
			$sql .= $wpdb->prepare( ' AND ( i.user_id = %d', get_current_user_id() ) . ( $ids ? ' OR i.job_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' : '' ) . ' )';
		}
		$rows = $wpdb->get_results( $sql . ' ORDER BY i.id DESC LIMIT 300', ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['label'] = isset( self::INCIDENTS[ $r['kind'] ] ) ? self::INCIDENTS[ $r['kind'] ] : $r['kind'];
			$r['cost']  = (float) $r['cost'];
			$u          = get_userdata( (int) $r['user_id'] );
			$r['by']    = $u ? $u->display_name : '';
			if ( ! Soko_API::sees_cost() ) {
				unset( $r['cost'] );
			}
		}
		return $rows;
	}

	public static function incidents( $req ) {
		$mine = ! Soko_API::office() && ! soko_can( 'soko_equipment' ) && ! soko_can( 'soko_stock' ) && ! soko_can( 'soko_purchases' ) && ! soko_can( 'soko_board' );
		return self::incident_rows( array( 'mine' => $mine, 'job_id' => (int) $req->get_param( 'job_id' ) ) );
	}

	/** A report from site or store: something broke, was lost or arrived short. */
	public static function add_incident( $req ) {
		$b    = (array) $req->get_json_params();
		$kind = isset( $b['kind'] ) ? (string) $b['kind'] : 'site';
		$job  = isset( $b['job_id'] ) ? (int) $b['job_id'] : 0;
		if ( $job && ! self::can_work_job( $job ) ) {
			return self::err( 'You can report only on the jobs you are on.', 403 );
		}
		if ( mb_strlen( trim( isset( $b['note'] ) ? (string) $b['note'] : '' ) ) < 3 ) {
			return self::err( 'Say what happened.' );
		}
		$cost = 0;
		if ( ! empty( $b['product_id'] ) ) {
			$p    = Soko_Ledger::product( (int) $b['product_id'] );
			$cost = $p ? (float) $p['cost'] * (float) ( isset( $b['qty'] ) ? $b['qty'] : 1 ) : 0;
		}
		$id = self::new_incident( array_merge( $b, array( 'kind' => $kind, 'cost' => $cost ) ) );
		$to = soko_setting( 'notify_email' );
		if ( $to ) {
			wp_mail( $to, 'Damage or loss reported', ( isset( self::INCIDENTS[ $kind ] ) ? self::INCIDENTS[ $kind ] : 'Report' ) . "\n\n" . sanitize_textarea_field( $b['note'] ) . "\n\n" . home_url( '/desk/#incidents' ) );
		}
		return array( 'message' => 'Reported. The manager will decide what happens next.', 'id' => $id );
	}

	/**
	 * The manager's decision on a report:
	 * - Charged to job: the cost joins the job's costs (items broken on site are written off from stock against the job).
	 * - Written off: a company loss (stock written off; equipment value recorded as a loss).
	 * - Claim from supplier: a debit note goes to the supplier; nothing is lost while the claim is open.
	 * - Recovered: the supplier replaced or credited it.
	 */
	public static function incident_action( $req ) {
		global $wpdb;
		$I  = soko_t( 'incidents' );
		$i  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $I WHERE id = %d", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		$to = (string) $req->get_param( 'status' );
		if ( ! $i ) {
			return self::err( 'Report not found.', 404 );
		}
		if ( ! in_array( $to, array( 'Charged to job', 'Written off', 'Claim from supplier', 'Recovered', 'Closed' ), true ) ) {
			return self::err( 'Choose what to do with this report.' );
		}
		if ( in_array( $i['status'], array( 'Charged to job', 'Written off', 'Recovered', 'Closed' ), true ) ) {
			return self::err( 'This report is already settled.' );
		}
		if ( 'Charged to job' === $to && ! $i['job_id'] ) {
			return self::err( 'This report is not on a job.' );
		}
		$lk = Soko_Accounts::locked( soko_today() );
		if ( $lk ) {
			return $lk;
		}
		$cost = null !== $req->get_param( 'cost' ) ? max( 0, round( (float) $req->get_param( 'cost' ), 2 ) ) : (float) $i['cost'];
		// Stock broken on site leaves stock now.
		if ( in_array( $to, array( 'Charged to job', 'Written off' ), true ) && $i['product_id'] && (float) $i['qty'] > 0 && 'arrival' !== $i['kind'] ) {
			$p = Soko_Ledger::product( (int) $i['product_id'] );
			$held = $i['job_id'] ? self::held( (int) $i['job_id'] ) : array();
			if ( 'Charged to job' === $to && isset( $held[ (int) $i['product_id'] ] ) && $held[ (int) $i['product_id'] ]['qty'] >= (float) $i['qty'] ) {
				// Already issued to the job: it stays in the job's costs, nothing to move.
			} elseif ( 'Charged to job' === $to ) {
				Soko_Ledger::move( (int) $i['product_id'], -1 * (float) $i['qty'], 'Issued to job', 'INC-' . $i['id'], true, (float) $p['cost'], null, (int) $i['job_id'] );
			} else {
				if ( $i['job_id'] && isset( $held[ (int) $i['product_id'] ] ) ) {
					Soko_Ledger::move( (int) $i['product_id'], (float) $i['qty'], 'Returned from job', 'INC-' . $i['id'], true, $held[ (int) $i['product_id'] ]['cost'], null, (int) $i['job_id'] );
				}
				Soko_Ledger::move( (int) $i['product_id'], -1 * (float) $i['qty'], 'Damaged', 'INC-' . $i['id'], true, (float) $p['cost'] );
			}
		}
		// Equipment carried on the books (1500) is written off only when the accountant says so; small tools bought as expenses are not.
		if ( 'Written off' === $to && $i['equip_id'] && $cost > 0 && $req->get_param( 'on_books' ) && ( soko_can( 'soko_reports' ) || soko_can( 'soko_settings' ) ) ) {
			Soko_Accounts::journal( soko_today(), 'Equipment written off: INC-' . $i['id'], array( array( 'code' => Soko_Accounts::code( 'equip_loss' ), 'debit' => $cost, 'credit' => 0 ), array( 'code' => Soko_Accounts::code( 'fixed' ), 'debit' => 0, 'credit' => $cost ) ), 'equip_loss', 'INC-' . $i['id'] );
		}
		$wpdb->update( $I, array( 'status' => $to, 'cost' => $cost, 'note' => trim( $i['note'] . ( $req->get_param( 'note' ) ? "\n" . sanitize_text_field( $req->get_param( 'note' ) ) : '' ) ) ), array( 'id' => $i['id'] ) );
		if ( $i['job_id'] ) {
			self::log( (int) $i['job_id'], 'incident', 'INC-' . $i['id'] . ': ' . strtolower( $to ) );
			self::check_margin( (int) $i['job_id'] );
		}
		Soko_Accounts::flush();
		soko_log( 'Incident ' . $to, 'incident', 'INC-' . $i['id'] );
		return array( 'message' => 'Saved: ' . $to . '.' );
	}

	/** After goods are received: record each supplier price, and open a report for anything broken on arrival. */
	public static function after_receive( $po, $items, $bad, $note, $photo, $when, $rest_no ) {
		global $wpdb;
		foreach ( (array) $items as $l ) {
			if ( (float) $l['cost'] > 0 ) {
				self::record_price( (int) $po['supplier_id'], (int) $l['product_id'], $l['name'], (float) $l['cost'], $when, 'received', $po['number'] );
			}
		}
		$msg = '';
		foreach ( (array) $bad as $k => $q ) {
			$q = (float) $q;
			if ( $q <= 0 || empty( $items[ $k ] ) ) {
				continue;
			}
			$l  = $items[ $k ];
			$id = self::new_incident( array( 'kind' => 'arrival', 'product_id' => (int) $l['product_id'], 'qty' => $q, 'cost' => round( $q * (float) $l['cost'], 2 ), 'supplier_id' => (int) $po['supplier_id'], 'purchase_id' => (int) $po['id'], 'job_id' => (int) $po['job_id'], 'note' => trim( soko_num( $q ) . ' × ' . $l['name'] . ' broken on arrival. ' . $note ), 'photo' => $photo, 'date' => $when ) );
			$wpdb->update( soko_t( 'incidents' ), array( 'status' => 'Claim from supplier' ), array( 'id' => $id ) );
			$msg = ' Broken items were not added to stock' . ( $rest_no ? ' and stay owed on ' . $rest_no : '' ) . '; a debit note for the supplier is ready under Damage and loss.';
		}
		return $msg;
	}

	public static function debit_note_pdf( $req ) {
		global $wpdb;
		$rows = self::incident_rows();
		$i    = null;
		foreach ( $rows as $r ) {
			if ( (int) $r['id'] === (int) $req['id'] ) {
				$i = $r;
			}
		}
		if ( ! $i || ! $i['supplier_id'] ) {
			return self::err( 'This report is not a supplier claim.', 404 );
		}
		$raw = $wpdb->get_row( $wpdb->prepare( 'SELECT cost, qty FROM ' . soko_t( 'incidents' ) . ' WHERE id = %d', $i['id'] ), ARRAY_A ); // phpcs:ignore
		$i['cost'] = (float) $raw['cost'];
		self::send_pdf( Soko_Ops_PDF::debit_note( $i ), 'Debit note DN-' . $i['id'] );
	}

	/* ================================================================ support tickets */

	public static function new_ticket( $a ) {
		global $wpdb;
		$T = soko_t( 'tickets' );
		$wpdb->insert(
			$T,
			array(
				'customer_id' => (int) ( isset( $a['customer_id'] ) ? $a['customer_id'] : 0 ),
				'job_id'      => (int) ( isset( $a['job_id'] ) ? $a['job_id'] : 0 ),
				'install_id'  => (int) ( isset( $a['install_id'] ) ? $a['install_id'] : 0 ),
				'partner_id'  => (int) ( isset( $a['partner_id'] ) ? $a['partner_id'] : 0 ),
				'name'        => mb_substr( (string) ( isset( $a['name'] ) ? $a['name'] : '' ), 0, 120 ),
				'phone'       => mb_substr( (string) ( isset( $a['phone'] ) ? $a['phone'] : '' ), 0, 30 ),
				'problem'     => (string) ( isset( $a['problem'] ) ? $a['problem'] : '' ),
				'priority'    => in_array( isset( $a['priority'] ) ? $a['priority'] : '', array( 'Urgent', 'High', 'Normal', 'Low' ), true ) ? $a['priority'] : 'Normal',
				'source'      => mb_substr( (string) ( isset( $a['source'] ) ? $a['source'] : 'Phone' ), 0, 30 ),
				'assigned'    => mb_substr( (string) ( isset( $a['assigned'] ) ? $a['assigned'] : '' ), 0, 120 ),
				'status'      => 'Open',
				'log'         => wp_json_encode( array( array( 'at' => soko_now(), 'text' => 'Opened (' . ( isset( $a['source'] ) ? $a['source'] : 'Phone' ) . ')', 'by' => wp_get_current_user()->display_name ) ) ),
				'created'     => soko_now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->update( $T, array( 'number' => sprintf( 'TCK-%04d', $id ) ), array( 'id' => $id ) );
		if ( ! empty( $a['job_id'] ) ) {
			self::log( (int) $a['job_id'], 'ticket', 'Support ticket ' . sprintf( 'TCK-%04d', $id ) . ' opened', sprintf( 'TCK-%04d', $id ) );
		}
		return $id;
	}

	public static function tickets( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT t.*, j.title AS job, c.name AS customer, pc.name AS partner FROM ' . soko_t( 'tickets' ) . ' t LEFT JOIN ' . soko_t( 'jobs' ) . ' j ON j.id = t.job_id LEFT JOIN ' . soko_t( 'customers' ) . ' c ON c.id = t.customer_id LEFT JOIN ' . soko_t( 'customers' ) . ' pc ON pc.id = t.partner_id ORDER BY FIELD(t.status,\'Open\',\'Visit booked\',\'Waiting\',\'Fixed\',\'Closed\'), FIELD(t.priority,\'Urgent\',\'High\',\'Normal\',\'Low\'), t.id DESC LIMIT 400', ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['id']  = (int) $r['id'];
			$r['log'] = soko_json( $r['log'] );
			$r['age'] = max( 0, (int) floor( ( strtotime( $r['closed'] ? $r['closed'] : soko_now() ) - strtotime( $r['created'] ) ) / 3600 ) );
			if ( soko_can( 'soko_board' ) && ! soko_can( 'soko_support' ) ) {
				unset( $r['phone'], $r['log'] );
			}
		}
		return $rows;
	}

	public static function save_ticket( $req ) {
		global $wpdb;
		$T  = soko_t( 'tickets' );
		$b  = (array) $req->get_json_params();
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		if ( ! $id ) {
			$name    = sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' );
			$problem = sanitize_textarea_field( isset( $b['problem'] ) ? $b['problem'] : '' );
			$cid     = (int) ( isset( $b['customer_id'] ) ? $b['customer_id'] : 0 );
			if ( $cid && ! $name ) {
				$c    = Soko_Ledger::customer( $cid );
				$name = $c ? $c['name'] : '';
				if ( empty( $b['phone'] ) && $c ) {
					$b['phone'] = $c['phone'];
				}
			}
			if ( mb_strlen( $name ) < 2 || mb_strlen( $problem ) < 3 ) {
				return self::err( 'Give the caller\'s name and the problem.' );
			}
			$id = self::new_ticket( array( 'customer_id' => $cid, 'job_id' => (int) ( isset( $b['job_id'] ) ? $b['job_id'] : 0 ), 'name' => $name, 'phone' => isset( $b['phone'] ) ? soko_phone( $b['phone'] ) : '', 'problem' => $problem, 'priority' => isset( $b['priority'] ) ? $b['priority'] : 'Normal', 'source' => sanitize_text_field( isset( $b['source'] ) ? $b['source'] : 'Phone' ), 'assigned' => sanitize_text_field( isset( $b['assigned'] ) ? $b['assigned'] : '' ) ) );
			return array( 'message' => 'Ticket ' . sprintf( 'TCK-%04d', $id ) . ' opened.', 'id' => $id );
		}
		$t = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $t ) {
			return self::err( 'Ticket not found.', 404 );
		}
		$log = soko_json( $t['log'] );
		$upd = array();
		$by  = wp_get_current_user()->display_name;
		if ( isset( $b['status'] ) && in_array( $b['status'], array( 'Open', 'Visit booked', 'Waiting', 'Fixed', 'Closed' ), true ) && $b['status'] !== $t['status'] ) {
			$upd['status'] = $b['status'];
			$log[]         = array( 'at' => soko_now(), 'text' => 'Status: ' . $b['status'], 'by' => $by );
			$upd['closed'] = in_array( $b['status'], array( 'Fixed', 'Closed' ), true ) ? ( $t['closed'] ? $t['closed'] : soko_now() ) : null;
			if ( $t['job_id'] && in_array( $b['status'], array( 'Fixed', 'Closed' ), true ) && ! $t['closed'] ) {
				self::log( (int) $t['job_id'], 'ticket', 'Support ticket ' . $t['number'] . ' ' . strtolower( $b['status'] ), $t['number'] );
			}
		}
		foreach ( array( 'priority' => array( 'Urgent', 'High', 'Normal', 'Low' ) ) as $k => $ok ) {
			if ( isset( $b[ $k ] ) && in_array( $b[ $k ], $ok, true ) && $b[ $k ] !== $t[ $k ] ) {
				$upd[ $k ] = $b[ $k ];
				$log[]     = array( 'at' => soko_now(), 'text' => 'Priority: ' . $b[ $k ], 'by' => $by );
			}
		}
		if ( isset( $b['assigned'] ) && $b['assigned'] !== $t['assigned'] ) {
			$upd['assigned'] = sanitize_text_field( $b['assigned'] );
			$log[]           = array( 'at' => soko_now(), 'text' => 'Assigned to ' . ( $upd['assigned'] ? $upd['assigned'] : 'nobody' ), 'by' => $by );
		}
		if ( isset( $b['visit'] ) && $b['visit'] ) {
			$upd['visit'] = sanitize_text_field( str_replace( 'T', ' ', $b['visit'] ) );
			$log[]        = array( 'at' => soko_now(), 'text' => 'Visit booked for ' . date_i18n( 'j M Y H:i', strtotime( $upd['visit'] ) ), 'by' => $by );
			if ( empty( $upd['status'] ) && 'Open' === $t['status'] ) {
				$upd['status'] = 'Visit booked';
			}
		}
		if ( isset( $b['job_id'] ) && (int) $b['job_id'] !== (int) $t['job_id'] ) {
			$upd['job_id'] = (int) $b['job_id'];
		}
		if ( ! empty( $b['note'] ) ) {
			$log[] = array( 'at' => soko_now(), 'text' => sanitize_textarea_field( $b['note'] ), 'by' => $by );
		}
		// The service visit report: what was found, what was done, and how the system was left.
		foreach ( array( 'findings', 'work_done' ) as $k ) {
			if ( isset( $b[ $k ] ) && (string) $b[ $k ] !== (string) $t[ $k ] ) {
				$upd[ $k ] = sanitize_textarea_field( mb_substr( (string) $b[ $k ], 0, 3000 ) );
			}
		}
		if ( isset( $b['outcome'] ) && ( '' === $b['outcome'] || in_array( $b['outcome'], self::conditions(), true ) ) && $b['outcome'] !== $t['outcome'] ) {
			$upd['outcome'] = $b['outcome'];
			if ( $b['outcome'] ) {
				$log[] = array( 'at' => soko_now(), 'text' => 'System left: ' . $b['outcome'], 'by' => $by );
				$jid   = isset( $upd['job_id'] ) ? (int) $upd['job_id'] : (int) $t['job_id'];
				$job   = $jid ? self::job( $jid ) : null;
				if ( $job ) {
					// The job card's status follows the latest visit, with the change kept in its history.
					$sh = is_array( $job['sheet'] ) ? $job['sheet'] : array();
					if ( empty( $sh['condition'] ) || $sh['condition'] !== $b['outcome'] ) {
						if ( ! empty( $sh['condition'] ) ) {
							$sh['condition_log']   = isset( $sh['condition_log'] ) ? (array) $sh['condition_log'] : array();
							$sh['condition_log'][] = array( 'from' => $sh['condition'], 'to' => $b['outcome'], 'at' => soko_now(), 'by' => $by, 'note' => 'Service visit ' . $t['number'] );
						}
						$sh['condition'] = $b['outcome'];
						$wpdb->update( soko_t( 'jobs' ), array( 'sheet' => wp_json_encode( $sh ) ), array( 'id' => $jid ) );
						self::log( $jid, 'status', 'Status after visit ' . $t['number'] . ': ' . $b['outcome'], $t['number'] );
					}
				}
			}
		}
		$upd['log'] = wp_json_encode( $log );
		$wpdb->update( $T, $upd, array( 'id' => $id ) );
		return array( 'message' => 'Saved.' );
	}

	public static function ticket_pdf( $req ) {
		global $wpdb;
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'tickets' ) . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $t ) {
			return self::err( 'Ticket not found.', 404 );
		}
		Soko_API::send_file( Soko_Ops_PDF::service_report( $t ), 'application/pdf', sanitize_file_name( $t['number'] . '-service-report.pdf' ), true );
	}

	/* ================================================================ supplier prices, requests for quotation, ratings */

	public static function record_price( $supplier_id, $product_id, $item, $price, $date, $source, $ref ) {
		global $wpdb;
		if ( ! $supplier_id || $price <= 0 ) {
			return;
		}
		$S = soko_t( 'sprices' );
		if ( $ref && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $S WHERE supplier_id = %d AND product_id = %d AND ref = %s", $supplier_id, $product_id, $ref ) ) ) { // phpcs:ignore
			return;
		}
		$wpdb->insert( $S, array( 'supplier_id' => $supplier_id, 'product_id' => $product_id, 'item' => mb_substr( (string) $item, 0, 190 ), 'price' => round( $price, 2 ), 'date' => $date, 'source' => $source, 'ref' => mb_substr( (string) $ref, 0, 60 ), 'created' => soko_now() ) );
	}

	/** Prices from each supplier: the latest per supplier and item, with the cheapest marked. */
	public static function sprices( $req ) {
		global $wpdb;
		$pid  = (int) $req->get_param( 'product_id' );
		$S    = soko_t( 'sprices' );
		$sql  = "SELECT sp.*, s.name AS supplier, p.name AS product FROM $S sp LEFT JOIN " . soko_t( 'suppliers' ) . ' s ON s.id = sp.supplier_id LEFT JOIN ' . soko_t( 'products' ) . ' p ON p.id = sp.product_id';
		$sql .= $pid ? $wpdb->prepare( ' WHERE sp.product_id = %d', $pid ) : '';
		$rows = $wpdb->get_results( $sql . ' ORDER BY sp.date DESC, sp.id DESC LIMIT 2000', ARRAY_A ); // phpcs:ignore
		$latest = array();
		foreach ( $rows as $r ) {
			$key = ( $r['product_id'] ? 'p' . $r['product_id'] : 'i' . strtolower( $r['item'] ) ) . '|' . $r['supplier_id'];
			if ( ! isset( $latest[ $key ] ) ) {
				$r['price']     = (float) $r['price'];
				$r['history']   = array();
				$latest[ $key ] = $r;
			}
			$latest[ $key ]['history'][] = array( 'date' => $r['date'], 'price' => (float) $r['price'], 'ref' => $r['ref'] );
		}
		$best = array();
		foreach ( $latest as $k => $r ) {
			$item = strtok( $k, '|' );
			if ( ! isset( $best[ $item ] ) || $r['price'] < $best[ $item ] ) {
				$best[ $item ] = $r['price'];
			}
		}
		$scores = self::scores();
		$out    = array();
		foreach ( $latest as $k => $r ) {
			$item         = strtok( $k, '|' );
			$r['name']    = $r['product'] ? $r['product'] : $r['item'];
			$r['cheapest'] = abs( $r['price'] - $best[ $item ] ) < 0.005 ? 1 : 0;
			$r['score']   = isset( $scores[ (int) $r['supplier_id'] ] ) ? $scores[ (int) $r['supplier_id'] ]['overall'] : null;
			$r['history'] = array_slice( $r['history'], 0, 6 );
			$out[]        = $r;
		}
		usort( $out, function ( $a, $b ) { return strcmp( $a['name'], $b['name'] ) ?: ( $a['price'] <=> $b['price'] ); } );
		return $out;
	}

	public static function add_sprice( $req ) {
		$b   = (array) $req->get_json_params();
		$sid = (int) ( isset( $b['supplier_id'] ) ? $b['supplier_id'] : 0 );
		$pid = (int) ( isset( $b['product_id'] ) ? $b['product_id'] : 0 );
		$pr  = round( (float) ( isset( $b['price'] ) ? $b['price'] : 0 ), 2 );
		$p   = $pid ? Soko_Ledger::product( $pid ) : null;
		$item = $p ? $p['name'] : sanitize_text_field( isset( $b['item'] ) ? $b['item'] : '' );
		if ( ! $sid || $pr <= 0 || '' === $item ) {
			return self::err( 'Choose the supplier and the item, and enter the price they quoted.' );
		}
		$date = isset( $b['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['date'] ) ? $b['date'] : soko_today();
		self::record_price( $sid, $pid, $item, $pr, $date, 'quoted', sanitize_text_field( isset( $b['ref'] ) ? $b['ref'] : 'Q-' . gmdate( 'ymdHis' ) ) );
		return array( 'message' => 'Price saved.' );
	}

	/** A request for quotation to several suppliers: the text to send, one per supplier, ready for WhatsApp or email. */
	public static function rfq( $req ) {
		$b     = (array) $req->get_json_params();
		$s     = Soko_Settings::all();
		$lines = array();
		foreach ( (array) ( isset( $b['items'] ) ? $b['items'] : array() ) as $it ) {
			$p    = ! empty( $it['product_id'] ) ? Soko_Ledger::product( (int) $it['product_id'] ) : null;
			$name = $p ? $p['name'] : sanitize_text_field( isset( $it['item'] ) ? $it['item'] : '' );
			$q    = (float) ( isset( $it['qty'] ) ? $it['qty'] : 0 );
			if ( $name && $q > 0 ) {
				$lines[] = '- ' . soko_num( $q ) . ' × ' . $name;
			}
		}
		if ( ! $lines ) {
			return self::err( 'Add the items and quantities you need prices for.' );
		}
		$by  = isset( $b['by'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['by'] ) ? date_i18n( 'l j F', strtotime( $b['by'] ) ) : '';
		$out = array();
		foreach ( (array) ( isset( $b['suppliers'] ) ? $b['suppliers'] : array() ) as $sid ) {
			$sup = Soko_Ledger::supplier( (int) $sid );
			if ( ! $sup ) {
				continue;
			}
			$first = strtok( (string) ( $sup['contact'] ? $sup['contact'] : $sup['name'] ), ' ' );
			$text  = "Hello $first,\n\nPlease send us your best price and availability for:\n" . implode( "\n", $lines ) . "\n\n" . ( $by ? "We need the prices by $by.\n" : '' ) . ( ! empty( $b['note'] ) ? sanitize_textarea_field( $b['note'] ) . "\n" : '' ) . "\nThank you,\n" . wp_get_current_user()->display_name . "\n" . $s['business'] . ', ' . $s['phone'];
			$wa    = preg_replace( '/\D/', '', soko_phone( $sup['phone'] ) );
			$out[] = array( 'supplier_id' => (int) $sid, 'supplier' => $sup['name'], 'text' => $text, 'whatsapp' => $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode( $text ) : '', 'email' => $sup['email'] ? 'mailto:' . rawurlencode( $sup['email'] ) . '?subject=' . rawurlencode( 'Request for quotation, ' . $s['business'] ) . '&body=' . rawurlencode( $text ) : '' );
		}
		if ( ! $out ) {
			return self::err( 'Choose at least one supplier.' );
		}
		return array( 'requests' => $out );
	}

	/** Rate a supplier after a delivery or job: quality, delivery time and price, 1 to 5. */
	public static function rate_supplier( $req ) {
		global $wpdb;
		$b  = (array) $req->get_json_params();
		$sv = function ( $k ) use ( $b ) { return max( 0, min( 5, (int) ( isset( $b[ $k ] ) ? $b[ $k ] : 0 ) ) ); };
		if ( ! $sv( 'quality' ) || ! $sv( 'delivery' ) || ! $sv( 'price' ) ) {
			return self::err( 'Give a score from 1 to 5 for quality, delivery and price.' );
		}
		$wpdb->insert( soko_t( 'reviews' ), array( 'kind' => 'supplier', 'supplier_id' => (int) $req['id'], 'job_id' => (int) ( isset( $b['job_id'] ) ? $b['job_id'] : 0 ), 'quality' => $sv( 'quality' ), 'delivery' => $sv( 'delivery' ), 'price' => $sv( 'price' ), 'rating' => (int) round( ( $sv( 'quality' ) + $sv( 'delivery' ) + $sv( 'price' ) ) / 3 ), 'comment' => sanitize_textarea_field( isset( $b['comment'] ) ? $b['comment'] : '' ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
		return array( 'message' => 'Rating saved.' );
	}

	/** Supplier scores: staff ratings plus facts (on-time deliveries, items broken on arrival). */
	public static function scores() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT id, name FROM ' . soko_t( 'suppliers' ), ARRAY_A ) as $s ) { // phpcs:ignore
			$out[ (int) $s['id'] ] = array( 'supplier_id' => (int) $s['id'], 'name' => $s['name'], 'ratings' => 0, 'quality' => null, 'delivery' => null, 'price' => null, 'orders' => 0, 'on_time' => null, 'broken' => 0, 'spend' => 0, 'overall' => null );
		}
		foreach ( $wpdb->get_results( 'SELECT supplier_id, COUNT(*) n, AVG(quality) q, AVG(delivery) d, AVG(price) p FROM ' . soko_t( 'reviews' ) . " WHERE kind = 'supplier' GROUP BY supplier_id", ARRAY_A ) as $r ) { // phpcs:ignore
			if ( isset( $out[ (int) $r['supplier_id'] ] ) ) {
				$out[ (int) $r['supplier_id'] ] = array_merge( $out[ (int) $r['supplier_id'] ], array( 'ratings' => (int) $r['n'], 'quality' => round( (float) $r['q'], 1 ), 'delivery' => round( (float) $r['d'], 1 ), 'price' => round( (float) $r['p'], 1 ) ) );
			}
		}
		foreach ( $wpdb->get_results( 'SELECT supplier_id, COUNT(*) n, SUM(total) t, SUM(CASE WHEN expected IS NOT NULL AND received IS NOT NULL AND DATE(received) <= expected THEN 1 ELSE 0 END) ok, SUM(CASE WHEN expected IS NOT NULL AND received IS NOT NULL THEN 1 ELSE 0 END) m FROM ' . soko_t( 'purchases' ) . " WHERE status = 'received' GROUP BY supplier_id", ARRAY_A ) as $r ) { // phpcs:ignore
			if ( isset( $out[ (int) $r['supplier_id'] ] ) ) {
				$out[ (int) $r['supplier_id'] ]['orders']  = (int) $r['n'];
				$out[ (int) $r['supplier_id'] ]['spend']   = (float) $r['t'];
				$out[ (int) $r['supplier_id'] ]['on_time'] = (int) $r['m'] ? round( (int) $r['ok'] / (int) $r['m'] * 100 ) : null;
			}
		}
		foreach ( $wpdb->get_results( 'SELECT supplier_id, COUNT(*) n FROM ' . soko_t( 'incidents' ) . " WHERE kind IN ('arrival','short') GROUP BY supplier_id", ARRAY_A ) as $r ) { // phpcs:ignore
			if ( isset( $out[ (int) $r['supplier_id'] ] ) ) {
				$out[ (int) $r['supplier_id'] ]['broken'] = (int) $r['n'];
			}
		}
		foreach ( $out as &$o ) {
			$parts = array();
			if ( null !== $o['quality'] ) {
				$parts[] = ( $o['quality'] + $o['delivery'] + $o['price'] ) / 3;
			}
			if ( null !== $o['on_time'] ) {
				$parts[] = 1 + $o['on_time'] / 25; // 100% on time = 5
			}
			if ( $o['orders'] && $parts ) { // breakages only count alongside ratings or delivery records
				$parts[] = max( 1, 5 - 4 * $o['broken'] / max( 1, $o['orders'] ) );
			}
			$o['overall'] = $parts ? round( array_sum( $parts ) / count( $parts ), 1 ) : null;
		}
		return $out;
	}

	public static function supplier_scores( $req ) {
		$rows = array_values( self::scores() );
		if ( ! Soko_API::sees_cost() ) {
			foreach ( $rows as &$r ) {
				unset( $r['spend'] );
			}
		}
		usort( $rows, function ( $a, $b ) { return ( $b['overall'] ?? -1 ) <=> ( $a['overall'] ?? -1 ); } );
		return $rows;
	}

	/* ================================================================ customer reviews */

	/** The technician records the client's comment and rating from the job card. */
	public static function review( $req ) {
		global $wpdb;
		$id = (int) $req['id'];
		if ( ! self::can_sheet( $id ) ) {
			return self::err( 'You can update only the jobs you are on.', 403 );
		}
		$b = (array) $req->get_json_params();
		$r = max( 1, min( 5, (int) ( isset( $b['rating'] ) ? $b['rating'] : 0 ) ) );
		$j = self::job( $id );
		$c = $j && $j['customer_id'] ? Soko_Ledger::customer( (int) $j['customer_id'] ) : null;
		$wpdb->insert( soko_t( 'reviews' ), array( 'kind' => 'customer', 'job_id' => $id, 'rating' => $r, 'comment' => sanitize_textarea_field( isset( $b['comment'] ) ? $b['comment'] : '' ), 'name' => $c ? $c['name'] : '', 'consent' => (int) ! empty( $b['consent'] ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
		self::log( $id, 'review', 'Client rated the job ' . $r . ' out of 5' );
		return array( 'message' => 'Thank you. Saved.' );
	}

	/** A review sent from the link on the installation page. */
	public static function public_review( $req ) {
		global $wpdb;
		$b    = (array) $req->get_json_params();
		$code = sanitize_text_field( isset( $b['code'] ) ? $b['code'] : '' );
		$ins  = $code ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'installs' ) . ' WHERE code = %s', $code ), ARRAY_A ) : null; // phpcs:ignore
		if ( ! $ins ) {
			return self::err( 'We could not find that installation.', 404 );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . soko_t( 'reviews' ) . " WHERE kind = 'customer' AND job_id = %d AND user_id = 0", $ins['job_id'] ) ) >= 3 ) { // phpcs:ignore
			return self::err( 'Thank you, we already have your review.' );
		}
		$r = max( 1, min( 5, (int) ( isset( $b['rating'] ) ? $b['rating'] : 0 ) ) );
		$wpdb->insert( soko_t( 'reviews' ), array( 'kind' => 'customer', 'job_id' => (int) $ins['job_id'], 'rating' => $r, 'comment' => sanitize_textarea_field( mb_substr( isset( $b['comment'] ) ? $b['comment'] : '', 0, 1000 ) ), 'name' => sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' ), 'consent' => (int) ! empty( $b['consent'] ), 'user_id' => 0, 'created' => soko_now() ) );
		return array( 'ok' => true, 'message' => 'Thank you for your review.' );
	}

	public static function reviews( $req ) {
		global $wpdb;
		return $wpdb->get_results( 'SELECT r.id, r.job_id, r.rating, r.comment, r.name, r.consent, r.approved, r.created, j.title AS job FROM ' . soko_t( 'reviews' ) . ' r LEFT JOIN ' . soko_t( 'jobs' ) . " j ON j.id = r.job_id WHERE r.kind = 'customer' ORDER BY r.id DESC LIMIT 300", ARRAY_A ); // phpcs:ignore
	}

	/** Only reviews the client agreed to share can go on the website. */
	public static function approve_review( $req ) {
		global $wpdb;
		$R = soko_t( 'reviews' );
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $R WHERE id = %d AND kind = 'customer'", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $r ) {
			return self::err( 'Review not found.', 404 );
		}
		$on = (int) ! empty( $req->get_param( 'on' ) );
		if ( $on && ! $r['consent'] ) {
			return self::err( 'The client did not agree to share this review publicly.' );
		}
		$wpdb->update( $R, array( 'approved' => $on ), array( 'id' => $r['id'] ) );
		return array( 'message' => $on ? 'Shown on the website.' : 'Hidden from the website.' );
	}

	/* ================================================================ site surveys */

	public static function surveys( $req ) {
		global $wpdb;
		$lead = (int) $req->get_param( 'lead_id' );
		$job  = (int) $req->get_param( 'job_id' );
		$sql  = 'SELECT * FROM ' . soko_t( 'surveys' ) . ' WHERE 1=1' . ( $lead ? $wpdb->prepare( ' AND lead_id = %d', $lead ) : '' ) . ( $job ? $wpdb->prepare( ' AND job_id = %d', $job ) : '' );
		$rows = $wpdb->get_results( $sql . ' ORDER BY id DESC LIMIT 100', ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['data'] = soko_json( $r['data'] );
		}
		return $rows;
	}

	/** What the technician sees on a site visit before quoting: roof, loads, existing power, distances, photos. */
	public static function save_survey( $req ) {
		global $wpdb;
		$T  = soko_t( 'surveys' );
		$b  = (array) $req->get_json_params();
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$d  = array();
		foreach ( array( 'roof', 'orientation', 'shading', 'supply', 'outages', 'loads', 'bill', 'distance', 'earthing', 'access', 'notes', 'goal', 'roof_space', 'floors', 'db_distance', 'inverter_spot', 'db', 'ladder', 'battery_kwh', 'panels' ) as $k ) {
			if ( isset( $b[ $k ] ) ) {
				$d[ $k ] = sanitize_textarea_field( mb_substr( (string) $b[ $k ], 0, 1000 ) );
			}
		}
		if ( isset( $b['appliances'] ) && is_array( $b['appliances'] ) ) {
			$d['appliances'] = array_slice( array_values( array_filter( array_map( function ( $a ) {
				$a = (array) $a;
				$n = sanitize_text_field( isset( $a['name'] ) ? $a['name'] : '' );
				return '' === $n ? null : array( 'name' => $n, 'watts' => max( 0, (float) ( isset( $a['watts'] ) ? $a['watts'] : 0 ) ), 'qty' => max( 1, (int) ( isset( $a['qty'] ) ? $a['qty'] : 1 ) ), 'hours' => max( 0, min( 24, (float) ( isset( $a['hours'] ) ? $a['hours'] : 0 ) ) ) );
			}, $b['appliances'] ) ) ), 0, 60 );
			$w = 0;
			$e = 0;
			foreach ( $d['appliances'] as $a ) {
				$w += $a['watts'] * $a['qty'];
				$e += $a['watts'] * $a['qty'] * $a['hours'];
			}
			$d['peak_w']  = round( $w );
			$d['daily_wh'] = round( $e );
			$d['suggest_kva'] = $w > 0 ? max( 1, ceil( $w * 1.25 / 800 ) ) : 0; // 25% headroom at 0.8 power factor, rounded up
		}
		if ( isset( $b['shots'] ) && is_array( $b['shots'] ) ) {
			$d['shots'] = array();
			foreach ( array( 'roof', 'db', 'meter', 'spot', 'route' ) as $k ) {
				if ( ! empty( $b['shots'][ $k ] ) ) {
					$d['shots'][ $k ] = soko_rel( esc_url_raw( (string) $b['shots'][ $k ] ) );
				}
			}
		}
		if ( isset( $b['photos'] ) && is_array( $b['photos'] ) ) {
			$d['photos'] = array_slice( array_values( array_filter( array_map( function ( $u ) { return soko_rel( esc_url_raw( (string) $u ) ); }, $b['photos'] ) ) ), 0, 30 );
		}
		if ( $id ) {
			$cur = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
			if ( ! $cur ) {
				return self::err( 'Survey not found.', 404 );
			}
			$wpdb->update( $T, array( 'data' => wp_json_encode( array_merge( soko_json( $cur['data'] ), $d ) ) ), array( 'id' => $id ) );
		} else {
			$wpdb->insert( $T, array( 'lead_id' => (int) ( isset( $b['lead_id'] ) ? $b['lead_id'] : 0 ), 'job_id' => (int) ( isset( $b['job_id'] ) ? $b['job_id'] : 0 ), 'data' => wp_json_encode( $d ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
			$id = (int) $wpdb->insert_id;
			if ( ! empty( $b['job_id'] ) ) {
				self::log( (int) $b['job_id'], 'survey', 'Site survey recorded' );
			}
		}
		return array( 'message' => 'Survey saved.', 'id' => $id, 'data' => $d );
	}

	/* ================================================================ PDFs */

	public static function send_pdf( $bytes, $name ) {
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $name ) . '.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $bytes; // phpcs:ignore
		exit;
	}

	public static function pdf( $req ) {
		$id = (int) $req['id'];
		if ( ! self::can_see_job( $id ) ) {
			return self::err( 'You can open only the jobs you are on.', 403 );
		}
		$j = self::job( $id );
		if ( ! $j ) {
			return self::err( 'Job not found.', 404 );
		}
		$w = (string) $req['what'];
		if ( 'report' === $w && ! soko_sees_profit() ) {
			return self::err( 'The job report shows costs and profit.', 403 );
		}
		if ( in_array( $w, array( 'card', 'sticker' ), true ) ) {
			$ins = self::make_install( $j );
			if ( ! $ins ) {
				return self::err( 'Complete the job first.' );
			}
			self::send_pdf( 'card' === $w ? Soko_Ops_PDF::card( $j, $ins ) : Soko_Ops_PDF::sticker( $j, $ins ), ( 'card' === $w ? 'Warranty card ' : 'System label ' ) . 'JOB-' . $id );
		}
		try {
			$bytes = 'sheet' === $w ? Soko_Ops_PDF::sheet( $j ) : Soko_Ops_PDF::job_report( $j );
		} catch ( Throwable $e ) {
			error_log( 'Soko PDF: ' . $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() ); // phpcs:ignore
			return self::err( 'The PDF could not be made: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')', 500 );
		}
		self::send_pdf( $bytes, ( 'sheet' === $w ? 'Job card ' : 'Job report ' ) . 'JOB-' . $id );
	}

	public static function delivery_note_pdf( $req ) {
		$d = Soko_Ledger::doc( (int) $req['id'] );
		if ( ! $d || 'invoice' !== $d['type'] ) {
			return self::err( 'Order not found.', 404 );
		}
		self::send_pdf( Soko_Ops_PDF::delivery_note( $d ), 'Delivery note ' . $d['number'] );
	}

	public static function claim_pdf( $req ) {
		global $wpdb;
		$e = $wpdb->get_row( $wpdb->prepare( 'SELECT e.*, j.title AS job FROM ' . soko_t( 'expenses' ) . ' e LEFT JOIN ' . soko_t( 'jobs' ) . ' j ON j.id = e.job_id WHERE e.id = %d AND e.claimant > 0', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $e || ( ! soko_can( 'soko_expenses' ) && (int) $e['claimant'] !== get_current_user_id() ) ) {
			return self::err( 'Claim not found.', 404 );
		}
		self::send_pdf( Soko_Ops_PDF::claim( $e ), 'Expense claim CLAIM-' . $e['id'] );
	}

	public static function equip_pdf( $req ) {
		$rows = self::equipment( $req );
		if ( 'out' === $req->get_param( 'which' ) ) {
			$rows = array_values( array_filter( $rows, function ( $r ) { return '' !== $r['holder']; } ) );
		}
		self::send_pdf( Soko_Ops_PDF::equipment_record( $rows, 'out' === $req->get_param( 'which' ) ? 'Tools and equipment out' : 'Equipment register' ), 'Equipment record ' . soko_today() );
	}

	public static function po_pdf( $req ) {
		global $wpdb;
		$po = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'purchases' ) . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $po ) {
			return self::err( 'Order not found.', 404 );
		}
		self::send_pdf( Soko_Ops_PDF::purchase_order( $po ), 'Purchase order ' . $po['number'] );
	}

	/* ================================================================ support line for other solar companies */

	const PARTNER = 'Support partner';

	/** Solar companies whose customers use our support line, with what it has meant this month. */
	public static function partners( $req ) {
		global $wpdb;
		$C    = soko_t( 'customers' );
		$I    = soko_t( 'installs' );
		$T    = soko_t( 'tickets' );
		$m0   = gmdate( 'Y-m-01', strtotime( soko_today() ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, name, phone, email, county, notes FROM $C WHERE type = %s ORDER BY name", self::PARTNER ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$id                = (int) $r['id'];
			$r['installs']     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $I WHERE partner_id = %d", $id ) ); // phpcs:ignore
			$r['open']         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $T WHERE partner_id = %d AND status NOT IN ('Fixed','Closed')", $id ) ); // phpcs:ignore
			$r['month']        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $T WHERE partner_id = %d AND created >= %s", $id, $m0 ) ); // phpcs:ignore
			$fix               = $wpdb->get_results( $wpdb->prepare( "SELECT created, closed FROM $T WHERE partner_id = %d AND closed IS NOT NULL", $id ), ARRAY_A ); // phpcs:ignore
			$r['avg_fix_h']    = $fix ? round( array_sum( array_map( function ( $x ) { return ( strtotime( $x['closed'] ) - strtotime( $x['created'] ) ) / 3600; }, $fix ) ) / count( $fix ) ) : null;
			$r['id']           = $id;
		}
		return array( 'partners' => $rows, 'fee' => (float) soko_setting( 'partner_fee', 0 ) );
	}

	public static function save_partner( $req ) {
		global $wpdb;
		$b    = (array) $req->get_json_params();
		$name = sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' );
		if ( mb_strlen( $name ) < 2 || ! soko_phone_valid( isset( $b['phone'] ) ? $b['phone'] : '' ) ) {
			return self::err( 'Give the company name and a phone number for their support contact.' );
		}
		$id = Soko_Ledger::customer_for( array( 'name' => $name, 'phone' => $b['phone'], 'email' => isset( $b['email'] ) ? $b['email'] : '', 'county' => isset( $b['county'] ) ? $b['county'] : '' ) );
		$wpdb->update( soko_t( 'customers' ), array( 'type' => self::PARTNER, 'notes' => sanitize_textarea_field( isset( $b['notes'] ) ? $b['notes'] : '' ) ), array( 'id' => $id ) );
		return array( 'message' => $name . ' is set up as a support partner.', 'id' => $id );
	}

	public static function partner_installs( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.id, i.code, i.data, i.created, i.next_service, c.name, c.phone FROM ' . soko_t( 'installs' ) . ' i LEFT JOIN ' . soko_t( 'customers' ) . ' c ON c.id = i.customer_id WHERE i.partner_id = %d ORDER BY i.id DESC', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$d          = soko_json( $r['data'] );
			$r['system'] = isset( $d['system'] ) ? $d['system'] : '';
			$r['installed'] = isset( $d['installed'] ) ? $d['installed'] : '';
			$r['url']   = home_url( '/installation/?c=' . $r['code'] );
			unset( $r['data'] );
		}
		return $rows;
	}

	/**
	 * A partner registers a system they installed: the end customer, the system, serial numbers and warranties.
	 * The customer gets an installation page and QR label like our own, and their calls become tickets on the partner.
	 */
	public static function register_install( $req ) {
		global $wpdb;
		$pid = (int) $req['id'];
		$p   = Soko_Ledger::customer( $pid );
		if ( ! $p || self::PARTNER !== $p['type'] ) {
			return self::err( 'Choose the partner company first.' );
		}
		$b = (array) $req->get_json_params();
		if ( mb_strlen( trim( isset( $b['name'] ) ? (string) $b['name'] : '' ) ) < 2 || ! soko_phone_valid( isset( $b['phone'] ) ? $b['phone'] : '' ) ) {
			return self::err( 'Give the customer\'s name and phone number.' );
		}
		$on = isset( $b['installed'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['installed'] ) ? $b['installed'] : soko_today();
		if ( $on > soko_today() ) {
			return self::err( 'The installation date cannot be in the future.' );
		}
		$cid  = Soko_Ledger::customer_for( array( 'name' => sanitize_text_field( $b['name'] ), 'phone' => $b['phone'], 'email' => isset( $b['email'] ) ? $b['email'] : '', 'county' => isset( $b['county'] ) ? $b['county'] : '', 'address' => isset( $b['site'] ) ? $b['site'] : '' ) );
		$add  = function ( $txt ) use ( $on ) { $mo = self::months_of( $txt ); return $mo > 0 ? gmdate( 'Y-m-d', strtotime( $on . ' +' . $mo . ' months' ) ) : ''; };
		$comp = array();
		foreach ( (array) ( isset( $b['components'] ) ? $b['components'] : array() ) as $c ) {
			$item = sanitize_text_field( isset( $c['item'] ) ? $c['item'] : '' );
			if ( '' === $item ) {
				continue;
			}
			$w      = sanitize_text_field( isset( $c['warranty'] ) ? $c['warranty'] : '' );
			$comp[] = array( 'item' => $item, 'qty' => max( 1, (float) ( isset( $c['qty'] ) ? $c['qty'] : 1 ) ), 'warranty' => $w, 'until' => $add( $w ), 'kind' => 'manufacturer' );
		}
		$ser = array();
		foreach ( (array) ( isset( $b['serials'] ) ? $b['serials'] : array() ) as $r ) {
			if ( ! empty( $r['item'] ) || ! empty( $r['value'] ) ) {
				$ser[] = array( 'item' => sanitize_text_field( $r['item'] ), 'value' => sanitize_text_field( $r['value'] ) );
			}
		}
		$wk   = sanitize_text_field( isset( $b['workmanship'] ) ? $b['workmanship'] : '' );
		$mo   = (int) soko_setting( 'service_months', 6 );
		$data = array( 'system' => sanitize_text_field( isset( $b['system'] ) ? $b['system'] : 'Solar system' ), 'size' => sanitize_text_field( isset( $b['size'] ) ? $b['size'] : '' ), 'site' => sanitize_text_field( isset( $b['county'] ) ? $b['county'] : '' ), 'installed' => $on, 'components' => $comp, 'workmanship' => $wk ? array( 'warranty' => $wk, 'until' => $add( $wk ), 'by' => $p['name'] ) : null, 'serials' => $ser, 'service_months' => $mo, 'partner' => $p['name'] );
		$code = strtolower( wp_generate_password( 14, false, false ) );
		$wpdb->insert( soko_t( 'installs' ), array( 'job_id' => 0, 'customer_id' => $cid, 'partner_id' => $pid, 'code' => $code, 'data' => wp_json_encode( $data ), 'optin' => (int) ! empty( $b['optin'] ), 'next_service' => $mo > 0 ? $add( $mo . ' months' ) : null, 'created' => soko_now() ) );
		soko_log( 'Partner installation registered for ' . $p['name'], 'install', $code );
		return array( 'message' => 'Registered. Print the label or send the customer their installation page.', 'id' => (int) $wpdb->insert_id, 'code' => $code, 'url' => home_url( '/installation/?c=' . $code ) );
	}

	/** One invoice per partner for the month, at the monthly fee in Settings. Never twice for the same month. */
	public static function partner_invoices( $req ) {
		global $wpdb;
		$fee = (float) soko_setting( 'partner_fee', 0 );
		if ( $fee <= 0 ) {
			return self::err( 'Set the monthly support line fee in Settings, Jobs and warranty, first.' );
		}
		$month = preg_match( '/^\d{4}-\d{2}$/', (string) $req->get_param( 'month' ) ) ? $req->get_param( 'month' ) : gmdate( 'Y-m', strtotime( soko_today() ) );
		$label = date_i18n( 'F Y', strtotime( $month . '-01' ) );
		$made  = array();
		foreach ( self::partners( $req )['partners'] as $p ) {
			if ( ! $p['installs'] ) {
				continue;
			}
			$done = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'docs' ) . " WHERE customer_id = %d AND type = 'invoice' AND status <> 'void' AND meta LIKE %s", $p['id'], '%"partner_month":"' . $month . '"%' ) ); // phpcs:ignore
			if ( $done ) {
				continue;
			}
			$inv    = Soko_Ledger::save_doc( array( 'type' => 'invoice', 'customer_id' => $p['id'], 'lines' => array( array( 'description' => 'Support line for your customers, ' . $label . ' (' . $p['installs'] . ' installations registered, ' . $p['month'] . ' calls this month)', 'qty' => 1, 'price' => $fee, 'vatable' => 1 ) ), 'meta' => array( 'partner_month' => $month ) ) );
			$made[] = $inv['number'];
		}
		return array( 'message' => $made ? 'Invoices raised: ' . implode( ', ', $made ) . '.' : 'Every partner with installations already has an invoice for ' . $label . '.', 'invoices' => $made );
	}
}
