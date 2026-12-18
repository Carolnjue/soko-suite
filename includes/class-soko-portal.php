<?php
/**
 * What customers see: the online quotation (accept it online), the customer page (quotations, invoices,
 * statement, installations, support) and the deposit flow for installation work.
 *
 * Deposits (IFRS 15 / IFRIC 22): when a deposit arrives a tax invoice is issued for that amount; its income is held in
 * Income received in advance (2250) at the rate of the day. The balance invoice at completion carries the full system,
 * less the deposit already invoiced (by VAT class), which releases the advance to sales on that date.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Portal {

	/* ---------------------------------------------------------------- links */

	/** The customer page link: id plus a keyed hash, so it cannot be guessed and needs no stored secret. */
	public static function cust_key( $id ) {
		return (int) $id . '-' . substr( hash_hmac( 'sha256', 'soko-customer-' . (int) $id, wp_salt( 'auth' ) ), 0, 24 );
	}

	public static function cust_from_key( $key ) {
		if ( ! preg_match( '/^(\d+)-([a-f0-9]{24})$/', (string) $key, $m ) ) {
			return null;
		}
		return hash_equals( self::cust_key( (int) $m[1] ), $key ) ? Soko_Ledger::customer( (int) $m[1] ) : null;
	}

	public static function cust_url( $id ) {
		return home_url( '/account/?c=' . self::cust_key( $id ) );
	}

	public static function quote_url( $d ) {
		return home_url( '/quote/?doc=' . rawurlencode( $d['number'] ) . '&t=' . $d['token'] );
	}

	public static function routes( $ns ) {
		register_rest_route( $ns, '/public/quote-accept', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'accept' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, '/public/statement', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'statement_pdf' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, '/docs/(?P<id>\d+)/deposit', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'deposit_route' ), 'permission_callback' => function () { return soko_can( 'soko_payments' ) || soko_can( 'soko_sales' ) && soko_can( 'soko_crm' ) ? true : new WP_Error( 'soko_forbidden', 'Deposits are recorded by sales or accounts.', array( 'status' => 403 ) ); } ) );
		register_rest_route( $ns, '/customers/(?P<id>\d+)/link', array( 'methods' => 'GET', 'callback' => function ( $req ) { return array( 'url' => self::cust_url( (int) $req['id'] ) ); }, 'permission_callback' => function () { return soko_can( 'soko_crm' ) || soko_office_sales(); } ) );
	}

	private static function quote_doc( $num, $tok ) {
		$d = $num ? Soko_Ledger::doc( sanitize_text_field( $num ) ) : null;
		return ( $d && 'quote' === $d['type'] && $tok && hash_equals( (string) $d['token'], (string) $tok ) ) ? $d : null;
	}

	/* ---------------------------------------------------------------- deposits */

	/** Split a document's total by VAT class, so a deposit keeps the same mix. */
	private static function by_vat( $d ) {
		$v = 0;
		$z = 0;
		foreach ( (array) $d['lines'] as $l ) {
			$a = (float) $l['qty'] * (float) $l['price'];
			if ( ! empty( $l['vatable'] ) ) {
				$v += $a;
			} else {
				$z += $a;
			}
		}
		return array( $v, $z );
	}

	/** Deposit invoices already raised for a quotation. */
	public static function deposits( $q ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'docs' ) . " WHERE parent_id = %d AND type = 'invoice' AND status <> 'void'", $q['id'] ) ) as $id ) { // phpcs:ignore
			$d = Soko_Ledger::doc( (int) $id );
			if ( $d && ! empty( $d['meta']['kind'] ) && 'deposit' === $d['meta']['kind'] ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/** A tax invoice for a deposit received on an installation quotation; its income waits in 2250 until completion. */
	public static function deposit_invoice( $q, $amount, $date ) {
		global $wpdb;
		$amount = round( (float) $amount, 2 );
		list( $v, $z ) = self::by_vat( $q );
		$tot = $v + $z;
		if ( $tot <= 0 || $amount <= 0 ) {
			return new WP_Error( 'soko', 'Enter the deposit received.', array( 'status' => 400 ) );
		}
		$already = array_sum( wp_list_pluck( self::deposits( $q ), 'total' ) );
		if ( $amount + $already > (float) $q['total'] + 0.5 ) {
			return new WP_Error( 'soko', 'Deposits would come to more than the quotation.', array( 'status' => 400 ) );
		}
		$adv   = Soko_Accounts::code( 'advance' );
		$lines = array();
		$pct   = round( ( $amount + $already ) / (float) $q['total'] * 100 );
		foreach ( array( array( $v, 1 ), array( $z, 0 ) ) as $part ) {
			if ( $part[0] > 0 ) {
				$lines[] = array( 'description' => 'Deposit for ' . $q['number'] . ( $z > 0 && $v > 0 ? ( $part[1] ? ' (standard-rated part)' : ' (zero-rated part)' ) : '' ), 'qty' => 1, 'price' => round( $amount * $part[0] / $tot, 2 ), 'vatable' => $part[1], 'income_account' => $adv );
			}
		}
		$inv = Soko_Ledger::save_doc(
			array(
				'type'        => 'invoice',
				'customer_id' => $q['customer_id'],
				'date'        => $date,
				'currency'    => $q['currency'],
				'rate'        => $q['rate'],
				'lines'       => $lines,
				'notes'       => 'Deposit towards ' . $q['number'] . '. The balance is invoiced when the installation is completed.',
				'parent_id'   => $q['id'],
				'due'         => $date,
				'meta'        => array( 'kind' => 'deposit', 'quote' => $q['number'], 'percent' => $pct, 'terms' => 'Deposit, due on receipt', 'project_type' => isset( $q['meta']['project_type'] ) ? $q['meta']['project_type'] : '', 'prepared_by' => isset( $q['meta']['prepared_by'] ) ? $q['meta']['prepared_by'] : 0 ),
			)
		);
		$wpdb->update( soko_t( 'docs' ), array( 'job_id' => (int) $q['job_id'] ), array( 'id' => $inv['id'] ) );
		if ( 'accepted' !== $q['status'] ) {
			Soko_Ledger::set_status( $q['id'], 'accepted' );
		}
		if ( $q['job_id'] ) {
			Soko_Ops::log( (int) $q['job_id'], 'invoice', 'Deposit invoice ' . $inv['number'] . ' issued', $inv['number'] );
		}
		Soko_Accounts::flush();
		return Soko_Ledger::doc( $inv['id'] );
	}

	/** "Less deposit" lines for the balance invoice: the same amounts, per VAT class, back out of the advance. */
	public static function less_deposit_lines( $q ) {
		$out = array();
		foreach ( self::deposits( $q ) as $d ) {
			foreach ( (array) $d['lines'] as $l ) {
				$out[] = array( 'description' => 'Less deposit invoiced on ' . $d['number'], 'qty' => 1, 'price' => -1 * (float) $l['price'], 'vatable' => (int) $l['vatable'], 'income_account' => Soko_Accounts::code( 'advance' ) );
			}
		}
		return $out;
	}

	/** Desk: deposit received on a quotation → deposit invoice and the payment matched to it. */
	public static function deposit_route( $req ) {
		$q = Soko_Ledger::doc( (int) $req['id'] );
		if ( ! $q || 'quote' !== $q['type'] ) {
			return new WP_Error( 'soko', 'Choose the quotation the deposit is for.', array( 'status' => 400 ) );
		}
		$b    = (array) $req->get_json_params();
		$date = isset( $b['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['date'] ) ? $b['date'] : soko_today();
		$lk   = Soko_Accounts::locked( $date );
		if ( $lk ) {
			return $lk;
		}
		if ( ! empty( $b['rate'] ) && 'USD' === $q['currency'] ) {
			$q['rate'] = (float) $b['rate'];
		}
		$inv = self::deposit_invoice( $q, isset( $b['amount'] ) ? $b['amount'] : 0, $date );
		if ( is_wp_error( $inv ) ) {
			return $inv;
		}
		$msg = 'Deposit invoice ' . $inv['number'] . ' issued.';
		global $wpdb;
		if ( (int) $q['job_id'] ) {
			// The project already exists: the deposit invoice belongs to it, so its costs and profit show on the invoice.
			$wpdb->update( soko_t( 'docs' ), array( 'job_id' => (int) $q['job_id'] ), array( 'id' => $inv['id'] ) );
		}
		if ( ! empty( $q['meta']['install'] ) && ! (int) $q['job_id'] ) {
			$jid = self::job_for( $q );
			$wpdb->update( soko_t( 'docs' ), array( 'job_id' => $jid ), array( 'id' => $inv['id'] ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'jobs' ) . ' SET doc_id = %d WHERE id = %d AND doc_id = 0', $inv['id'], $jid ) ); // phpcs:ignore
			if ( empty( $q['meta']['accepted'] ) ) {
				$wpdb->update( soko_t( 'docs' ), array( 'status' => 'accepted', 'updated' => soko_now() ), array( 'id' => $q['id'] ) );
			}
			Soko_Ops::log( $jid, 'accepted', 'Deposit received on quotation ' . $q['number'], $q['number'] );
			$msg .= ' The installation job is open in Installations to book.';
		}
		if ( ! empty( $b['method'] ) ) {
			$r = new WP_REST_Request( 'POST', '/soko/v1/payments' );
			$r->set_header( 'content-type', 'application/json' );
			$r->set_body( wp_json_encode( array( 'doc_id' => $inv['id'], 'amount' => $inv['total'], 'method' => $b['method'], 'code' => isset( $b['code'] ) ? $b['code'] : '', 'date' => $date, 'rate' => isset( $b['rate'] ) ? $b['rate'] : 0 ) ) );
			$res = rest_do_request( $r );
			$msg .= $res->is_error() ? ' The payment could not be recorded: ' . $res->as_error()->get_error_message() : ' Payment recorded against it.';
		}
		return array( 'doc' => $inv, 'message' => $msg );
	}

	/** The installation job for an accepted quotation: opened once, whether accepted online or in the office. */
	public static function job_for( $q ) {
		global $wpdb;
		$jid = (int) $q['job_id'];
		if ( $jid ) {
			return $jid;
		}
		$meta = $q['meta'];
		$c    = isset( $q['customer'] ) ? $q['customer'] : Soko_Ledger::customer( (int) $q['customer_id'] );
		$wpdb->insert( soko_t( 'jobs' ), array( 'title' => 'Installation for ' . ( $c ? $c['name'] : 'customer' ), 'customer_id' => (int) $q['customer_id'], 'stage' => 'Survey', 'location' => ! empty( $meta['location'] ) ? $meta['location'] : ( $c ? trim( $c['address'] . ' ' . $c['county'] ) : '' ), 'kva' => ! empty( $meta['kva'] ) ? (float) $meta['kva'] : 0, 'size' => ! empty( $meta['kva'] ) ? soko_num( $meta['kva'] ) . ' kVA' : '', 'checklist' => '[]', 'created' => soko_now(), 'updated' => soko_now() ) );
		$jid = (int) $wpdb->insert_id;
		$wpdb->update( soko_t( 'docs' ), array( 'job_id' => $jid ), array( 'id' => $q['id'] ) );
		return $jid;
	}

	/* ---------------------------------------------------------------- accepting a quotation online */

	public static function accept( $req ) {
		global $wpdb;
		$b = (array) $req->get_json_params();
		$q = self::quote_doc( isset( $b['doc'] ) ? $b['doc'] : '', isset( $b['t'] ) ? $b['t'] : '' );
		if ( ! $q ) {
			return new WP_Error( 'soko', 'We could not open that quotation. Please call us.', array( 'status' => 404 ) );
		}
		if ( in_array( $q['status'], array( 'declined', 'void' ), true ) ) {
			return new WP_Error( 'soko', 'This quotation is no longer open. Please ask us for a new one.', array( 'status' => 400 ) );
		}
		if ( $q['due'] && $q['due'] < soko_today() ) {
			return new WP_Error( 'soko', 'This quotation expired on ' . date_i18n( 'j M Y', strtotime( $q['due'] ) ) . '. Please ask us to refresh it.', array( 'status' => 400 ) );
		}
		$name = sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' );
		if ( mb_strlen( $name ) < 3 || empty( $b['agree'] ) ) {
			return new WP_Error( 'soko', 'Write your name and tick that you accept the quotation and its terms.', array( 'status' => 400 ) );
		}
		$meta             = $q['meta'];
		if ( empty( $meta['accepted'] ) ) {
			$meta['accepted'] = array( 'name' => $name, 'at' => soko_now(), 'ip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ); // phpcs:ignore
			$wpdb->update( soko_t( 'docs' ), array( 'status' => 'accepted', 'meta' => wp_json_encode( $meta ), 'updated' => soko_now() ), array( 'id' => $q['id'] ) );
		}
		$install = ! empty( $meta['install'] );
		$out     = array( 'ok' => true, 'install' => $install ? 1 : 0, 'advance' => Soko_Ledger::advance( $q ) );
		if ( $install ) {
			// Installation: a job for the office to book, and a deposit request (this quotation) until the deposit arrives.
			$jid = self::job_for( $q );
			Soko_Ops::log( $jid, 'accepted', 'Quotation ' . $q['number'] . ' accepted online by ' . $name, $q['number'] );
			$out['message'] = 'Thank you, ' . strtok( $name, ' ' ) . '. Your quotation is accepted. Our office will call you to book the installation date.';
		} else {
			// Goods or licences only: the tax invoice is issued now and the customer pays it.
			$inv = Soko_Ledger::convert( $q['id'], false, soko_today() );
			if ( ! is_wp_error( $inv ) ) {
				$out['invoice'] = $inv['number'];
				$out['pay_url'] = $inv['pay_url'];
				$out['message'] = 'Thank you. Invoice ' . $inv['number'] . ' is ready. We will confirm delivery or activation once it is paid.';
			}
		}
		$to = soko_setting( 'notify_email' );
		if ( $to ) {
			wp_mail( $to, 'Quotation ' . $q['number'] . ' accepted online', $name . ' accepted ' . $q['number'] . ' (' . soko_money( $q['total'] ) . ').' . ( $install ? ' A job is open for you to book the installation.' : '' ) . "\n\n" . home_url( '/desk/#sales' ) );
		}
		return $out;
	}

	/* ---------------------------------------------------------------- pages */

	private static function money( $d, $n ) {
		return ( 'USD' === $d['currency'] ? 'USD ' . number_format( (float) $n, 2 ) : soko_money( $n ) );
	}

	/** The online quotation: what is included, warranty, terms, deposit and Accept. */
	public static function quote_page() {
		$q = self::quote_doc( isset( $_GET['doc'] ) ? sanitize_text_field( wp_unslash( $_GET['doc'] ) ) : '', isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '' ); // phpcs:ignore
		if ( ! $q ) {
			echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Quotation</span><h1>We could not open that quotation</h1><p>The link may be old or incomplete. Please call us on ' . esc_html( soko_setting( 'phone' ) ) . '.</p></div></div></section>';
			return;
		}
		$m    = $q['meta'];
		$pr   = isset( $m['printed'] ) ? (array) $m['printed'] : array();
		$adv  = Soko_Ledger::advance( $q );
		$done = ! empty( $m['accepted'] );
		$exp  = $q['due'] && $q['due'] < soko_today() && ! $done;
		echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Quotation ' . esc_html( $q['number'] ) . '</span><h1>' . esc_html( ! empty( $m['project_type'] ) ? $m['project_type'] : 'Your quotation' ) . '</h1><p>' . esc_html( ( $q['customer'] ? 'For ' . $q['customer']['name'] . ' · ' : '' ) . date_i18n( 'j M Y', strtotime( $q['date'] ) ) . ( $q['due'] ? ' · valid until ' . date_i18n( 'j M Y', strtotime( $q['due'] ) ) : '' ) ) . '</p></div></div></section>';
		echo '<section class="band"><div class="wrap co"><div class="panel"><h3>What is included</h3><table class="ins-t"><thead><tr><th>Item</th><th>Qty</th><th style="text-align:right">Amount</th></tr></thead><tbody>';
		foreach ( (array) $q['lines'] as $l ) {
			echo '<tr><td>' . esc_html( $l['description'] ) . '</td><td>' . esc_html( soko_num( $l['qty'] ) ) . '</td><td style="text-align:right">' . esc_html( self::money( $q, (float) $l['qty'] * (float) $l['price'] ) ) . '</td></tr>';
		}
		echo '</tbody></table><ul class="ins-l">' . ( (float) $q['vat'] > 0 ? '<li><span>VAT included</span><b>' . esc_html( self::money( $q, $q['vat'] ) ) . '</b></li>' : '' ) . '<li><span><b>Total</b></span><b>' . esc_html( self::money( $q, $q['total'] ) ) . '</b></li>' . ( $adv > 0 ? '<li><span>Deposit to start</span><b>' . esc_html( self::money( $q, $adv ) ) . '</b></li>' : '' ) . '</ul>';
		if ( ! empty( $pr['warranty'] ) ) {
			echo '<h3>Warranty</h3><p>' . nl2br( esc_html( preg_replace( '/^\s*warranty\s*:\s*/i', '', $pr['warranty'] ) ) ) . '</p>';
		}
		if ( ! empty( $pr['terms'] ) ) {
			echo '<h3>Terms</h3><p>' . nl2br( esc_html( preg_replace( '/^\s*terms\s*:\s*/i', '', $pr['terms'] ) ) ) . '</p>';
		}
		echo '<p><a class="btn b-line" target="_blank" rel="noopener" href="' . esc_url( rest_url( 'soko/v1/doc-pdf?doc=' . rawurlencode( $q['number'] ) . '&t=' . $q['token'] ) ) . '">Download the quotation (PDF)</a></p></div><aside class="panel">';
		if ( $done ) {
			echo '<h3>Accepted</h3><p>Accepted by ' . esc_html( $m['accepted']['name'] ) . ' on ' . esc_html( date_i18n( 'j M Y, H:i', strtotime( $m['accepted']['at'] ) ) ) . '.</p>' . ( ! empty( $m['install'] ) ? '<p>Our office will call you to book the installation date.</p>' : '' );
		} elseif ( $exp || in_array( $q['status'], array( 'declined', 'void' ), true ) ) {
			echo '<h3>No longer open</h3><p>Please ask us for an updated quotation: ' . esc_html( soko_setting( 'phone' ) ) . '.</p>';
		} else {
			echo '<h3>Go ahead</h3><p>Accept online and we take it from there.' . ( ! empty( $m['install'] ) ? ' Our office calls you to book the installation; the deposit starts the work.' : '' ) . '</p><form data-accept-form novalidate><input type="hidden" name="doc" value="' . esc_attr( $q['number'] ) . '"><input type="hidden" name="t" value="' . esc_attr( $q['token'] ) . '"><div class="f"><label for="aName">Your full name</label><input id="aName" name="name" autocomplete="name" required></div><label class="chk"><input type="checkbox" name="agree" value="1" required> I accept this quotation and its terms</label><button class="btn b-sun">Accept quotation</button><p class="formmsg" role="status"></p></form>';
		}
		$pay = Soko_PDF::pay_lines( array_merge( $q, array( 'number' => $q['number'] ) ) );
		if ( $pay && ! empty( $m['install'] ) && ! self::deposits( $q ) && empty( $m['invoice_id'] ) ) {
			echo '<h3 style="margin-top:20px">How to pay the deposit</h3><ul class="ins-l">' . implode( '', array_map( function ( $p ) { $x = explode( ': ', $p, 2 ); return '<li><span>' . esc_html( $x[0] ) . '</span><b>' . esc_html( isset( $x[1] ) ? $x[1] : '' ) . '</b></li>'; }, $pay ) ) . '</ul>';
		}
		echo '</aside></div></section>';
	}

	/** Everything for one customer behind one private link: quotations, invoices, statement, installations, support. */
	public static function account_page() {
		global $wpdb;
		$c = self::cust_from_key( isset( $_GET['c'] ) ? sanitize_text_field( wp_unslash( $_GET['c'] ) ) : '' ); // phpcs:ignore
		if ( ! $c ) {
			echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Your account</span><h1>We could not open that page</h1><p>Use the link in your email, or call us on ' . esc_html( soko_setting( 'phone' ) ) . '.</p></div></div></section>';
			return;
		}
		$D    = soko_t( 'docs' );
		$docs = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $D WHERE customer_id = %d AND type IN ('quote','invoice') AND status <> 'void' ORDER BY date DESC, id DESC LIMIT 100", $c['id'] ) ) as $id ) { // phpcs:ignore
			$docs[] = Soko_Ledger::doc( (int) $id );
		}
		$quotes = array_filter( $docs, function ( $d ) { return 'quote' === $d['type']; } );
		$invs   = array_filter( $docs, function ( $d ) { return 'invoice' === $d['type']; } );
		$owed   = 0;
		foreach ( $invs as $d ) {
			$owed += 'KES' === $d['currency'] ? max( 0, (float) $d['balance'] ) : 0;
		}
		$ins = $wpdb->get_results( $wpdb->prepare( 'SELECT code, data, next_service FROM ' . soko_t( 'installs' ) . ' WHERE customer_id = %d ORDER BY id DESC', $c['id'] ), ARRAY_A ); // phpcs:ignore
		$tk  = $wpdb->get_results( $wpdb->prepare( 'SELECT number, status, problem, created, closed FROM ' . soko_t( 'tickets' ) . ' WHERE customer_id = %d ORDER BY id DESC LIMIT 20', $c['id'] ), ARRAY_A ); // phpcs:ignore
		$day = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		echo '<section class="phero sky slim"><div class="wrap"><div class="pcopy"><span class="kick">Your account</span><h1>' . esc_html( $c['name'] ) . '</h1><p>' . esc_html( $owed > 0 ? 'Balance due: ' . soko_money( $owed ) : 'Nothing is owed. Thank you.' ) . '</p></div></div></section><section class="band"><div class="wrap acct">';
		echo '<nav class="acct-tabs" aria-label="Sections"><a href="#quotes">Quotations</a><a href="#invoices">Invoices</a><a href="#statement">Statement</a>' . ( $ins ? '<a href="#installs">Installations</a>' : '' ) . '<a href="#support">Support</a></nav>';
		echo '<div class="panel" id="quotes"><h3>Quotations</h3>' . ( $quotes ? '<ul class="ins-l">' . implode( '', array_map( function ( $q ) use ( $day ) { return '<li><span><a href="' . esc_url( self::quote_url( $q ) ) . '">' . esc_html( $q['number'] ) . '</a> · ' . esc_html( $day( $q['date'] ) ) . ' · ' . esc_html( ucfirst( $q['status'] ) ) . '</span><b>' . esc_html( self::money( $q, $q['total'] ) ) . '</b></li>'; }, $quotes ) ) . '</ul>' : '<p>No quotations yet.</p>' ) . '</div>';
		echo '<div class="panel" id="invoices"><h3>Invoices</h3>' . ( $invs ? '<ul class="ins-l">' . implode( '', array_map( function ( $d ) use ( $day ) { return '<li><span><a href="' . esc_url( $d['pay_url'] ) . '">' . esc_html( $d['number'] ) . '</a> · ' . esc_html( $day( $d['date'] ) ) . '</span><b>' . esc_html( (float) $d['balance'] > 0.5 ? self::money( $d, $d['balance'] ) . ' due' : 'Paid' ) . '</b></li>'; }, $invs ) ) . '</ul>' : '<p>No invoices yet.</p>' ) . '</div>';
		echo '<div class="panel" id="statement"><h3>Statement</h3><p>Every invoice and payment with the running balance.</p><a class="btn b-line" target="_blank" rel="noopener" href="' . esc_url( rest_url( 'soko/v1/public/statement?c=' . self::cust_key( $c['id'] ) ) ) . '">Download statement (PDF)</a></div>';
		if ( $ins ) {
			echo '<div class="panel" id="installs"><h3>Installations and warranties</h3><ul class="ins-l">' . implode( '', array_map( function ( $i ) use ( $day ) { $d = soko_json( $i['data'] ); return '<li><span><a href="' . esc_url( home_url( '/installation/?c=' . $i['code'] ) ) . '">' . esc_html( $d['system'] ? $d['system'] : 'Installation' ) . '</a> · installed ' . esc_html( $day( $d['installed'] ) ) . '</span><b>' . esc_html( $i['next_service'] ? 'Service ' . $day( $i['next_service'] ) : '' ) . '</b></li>'; }, $ins ) ) . '</ul></div>';
		}
		echo '<div class="panel" id="support"><h3>Support</h3>' . ( $tk ? '<ul class="ins-l">' . implode( '', array_map( function ( $t ) use ( $day ) { return '<li><span>' . esc_html( $t['number'] . ': ' . wp_trim_words( $t['problem'], 10 ) ) . '</span><b>' . esc_html( $t['closed'] ? 'Fixed ' . $day( $t['closed'] ) : $t['status'] ) . '</b></li>'; }, $tk ) ) . '</ul>' : '' ) . '<p>Something not working? Call ' . esc_html( soko_setting( 'phone' ) ) . ', answered 24/7' . ( $ins ? ', or use Report a problem on your installation page' : '' ) . '.</p></div>';
		echo '</div></section>';
	}

	/** Statement PDF behind the customer link. */
	public static function statement_pdf( $req ) {
		$c = self::cust_from_key( (string) $req->get_param( 'c' ) );
		if ( ! $c ) {
			return new WP_Error( 'soko', 'Not found', array( 'status' => 404 ) );
		}
		$r = new WP_REST_Request( 'GET', '/x' );
		$r->set_url_params( array( 'id' => (int) $c['id'] ) );
		$r->set_param( 'from', '2000-01-01' );
		$r->set_param( 'to', soko_today() );
		$st = Soko_API::statement( $r );
		if ( is_wp_error( $st ) ) {
			return $st;
		}
		Soko_Ops::send_pdf( Soko_PDF::report( $st['title'], $st['period'], $st['sections'], $st['kpis'] ), 'Statement ' . $c['name'] );
	}
}
