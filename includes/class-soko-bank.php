<?php
/**
 * Bank statement import: read the bank's CSV, then match each line to what is already in the books.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Bank {

	/** Read a CSV into rows of cells. Returns array( headers, rows ). */
	public static function read( $file ) {
		$fh = fopen( $file, 'r' ); // phpcs:ignore
		if ( ! $fh ) {
			return new WP_Error( 'soko', 'The file could not be read.' );
		}
		$rows = array();
		while ( false !== ( $r = fgetcsv( $fh ) ) && count( $rows ) < 5000 ) { // phpcs:ignore
			if ( array_filter( array_map( 'trim', (array) $r ), 'strlen' ) ) {
				$rows[] = array_map( function ( $c ) { return trim( (string) $c, " \t\n\r\0\x0B\xEF\xBB\xBF" ); }, $r );
			}
		}
		fclose( $fh ); // phpcs:ignore
		if ( count( $rows ) < 2 ) {
			return new WP_Error( 'soko', 'The file has no statement lines. Export the statement as CSV from internet banking.' );
		}
		// The header row is the first row that names a date column.
		$h = 0;
		foreach ( array_slice( $rows, 0, 15 ) as $i => $r ) {
			if ( preg_grep( '/date/i', $r ) ) {
				$h = $i;
				break;
			}
		}
		return array( $rows[ $h ], array_slice( $rows, $h + 1 ) );
	}

	/** Guess which columns hold the date, description and money in/out. */
	public static function guess( $headers ) {
		$m = array( 'date' => -1, 'desc' => -1, 'amount' => -1, 'in' => -1, 'out' => -1 );
		foreach ( $headers as $i => $h ) {
			$x = strtolower( $h );
			if ( -1 === $m['date'] && preg_match( '/date/', $x ) && ! preg_match( '/value/', $x ) ) {
				$m['date'] = $i;
			} elseif ( -1 === $m['desc'] && preg_match( '/desc|narrat|details|particular|remark/', $x ) ) {
				$m['desc'] = $i;
			} elseif ( -1 === $m['in'] && preg_match( '/credit|deposit|money in|paid in/', $x ) ) {
				$m['in'] = $i;
			} elseif ( -1 === $m['out'] && preg_match( '/debit|withdraw|money out|paid out/', $x ) ) {
				$m['out'] = $i;
			} elseif ( -1 === $m['amount'] && preg_match( '/^amount|transaction amount/', $x ) ) {
				$m['amount'] = $i;
			}
		}
		return $m;
	}

	private static function money( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return 0.0;
		}
		$neg = (bool) preg_match( '/^\(.*\)$|-|dr$/i', $v );
		$n   = (float) preg_replace( '/[^0-9.]/', '', $v );
		return $neg ? -$n : $n;
	}

	private static function date( $v ) {
		$v = trim( (string) $v );
		foreach ( array( 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y', 'd-M-Y', 'd M Y', 'd-M-y', 'j/n/Y' ) as $f ) {
			$d = DateTime::createFromFormat( $f, substr( $v, 0, 11 ) );
			if ( $d && $d->format( 'Y' ) > 2000 ) {
				return $d->format( 'Y-m-d' );
			}
		}
		$t = strtotime( $v );
		return $t ? gmdate( 'Y-m-d', $t ) : '';
	}

	/** Store the statement lines; lines already imported are skipped. */
	public static function import( $file, $map, $account ) {
		global $wpdb;
		$read = self::read( $file );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		list( $headers, $rows ) = $read;
		$map = wp_parse_args( (array) $map, self::guess( $headers ) );
		foreach ( array( 'date', 'desc' ) as $k ) {
			$map[ $k ] = (int) $map[ $k ];
		}
		if ( $map['date'] < 0 || $map['desc'] < 0 || ( (int) $map['amount'] < 0 && (int) $map['in'] < 0 ) ) {
			return array( 'need_map' => true, 'headers' => $headers, 'sample' => array_slice( $rows, 0, 3 ), 'map' => $map );
		}
		update_option( 'soko_bank_map', array_intersect_key( $map, array_flip( array( 'date', 'desc', 'amount', 'in', 'out' ) ) ), false );
		$T     = soko_t( 'bank_lines' );
		$added = 0;
		$skip  = 0;
		$lock  = (string) soko_setting( 'lock_date', '' );
		foreach ( $rows as $r ) {
			$date = self::date( isset( $r[ $map['date'] ] ) ? $r[ $map['date'] ] : '' );
			if ( ! $date ) {
				continue;
			}
			$amt = (int) $map['amount'] >= 0 ? self::money( isset( $r[ $map['amount'] ] ) ? $r[ $map['amount'] ] : '' ) : self::money( isset( $r[ $map['in'] ] ) ? $r[ $map['in'] ] : '' ) - abs( self::money( (int) $map['out'] >= 0 && isset( $r[ $map['out'] ] ) ? $r[ $map['out'] ] : '' ) );
			if ( abs( $amt ) < 0.005 ) {
				continue;
			}
			$desc = sanitize_text_field( isset( $r[ $map['desc'] ] ) ? $r[ $map['desc'] ] : '' );
			$hash = md5( $account . '|' . $date . '|' . round( $amt, 2 ) . '|' . $desc );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE hash = %s", $hash ) ) ) { // phpcs:ignore
				$skip++;
				continue;
			}
			$wpdb->insert( $T, array( 'account' => $account, 'date' => $date, 'description' => mb_substr( $desc, 0, 250 ), 'amount' => round( $amt, 2 ), 'hash' => $hash, 'status' => $lock && $date <= $lock ? 'closed' : 'new', 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
			$added++;
		}
		soko_log( 'Bank statement imported: ' . $added . ' lines', 'bank', $account );
		return array( 'ok' => true, 'message' => $added . ' new lines read' . ( $skip ? ', ' . $skip . ' already imported' : '' ) . '.' );
	}

	/** Open statement lines with the best match for each. */
	public static function lines( $account ) {
		global $wpdb;
		$T    = soko_t( 'bank_lines' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $T WHERE account = %s AND status = 'new' ORDER BY date, id LIMIT 300", $account ), ARRAY_A ); // phpcs:ignore
		$used = array();
		foreach ( $rows as &$r ) {
			$r['amount']  = (float) $r['amount'];
			$r['options'] = self::suggest( $r, $used );
			if ( ! empty( $r['options'][0]['key'] ) ) {
				$used[ $r['options'][0]['key'] ] = 1;
			}
		}
		return $rows;
	}

	private static function words( $s ) {
		return array_filter( preg_split( '/[^a-z0-9]+/', strtolower( (string) $s ) ), function ( $w ) { return strlen( $w ) > 2; } );
	}

	/** Possible matches for one statement line, best first. Pending payments come before anything else. */
	public static function suggest( $l, $used = array() ) {
		global $wpdb;
		$out  = array();
		$amt  = (float) $l['amount'];
		$desc = strtoupper( (string) $l['description'] );
		$dw   = self::words( $desc );
		$near = function ( $a, $b, $days ) { return abs( strtotime( substr( $a, 0, 10 ) ) - strtotime( substr( $b, 0, 10 ) ) ) <= $days * DAY_IN_SECONDS; };
		if ( $amt > 0 ) {
			$P = soko_t( 'payments' );
			$D = soko_t( 'docs' );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.*, d.number FROM $P p LEFT JOIN $D d ON d.id = p.doc_id WHERE p.status = 'pending' AND ABS(p.amount - %f) < 0.5", $amt ), ARRAY_A ) as $p ) { // phpcs:ignore
				$code = strtoupper( (string) $p['code'] );
				$by   = $code && strlen( $code ) > 4 && false !== strpos( $desc, $code ) ? 'code' : ( array_intersect( $dw, self::words( $p['payer'] ) ) ? 'payer' : ( $near( $p['received'], $l['date'], 7 ) ? 'date' : '' ) );
				if ( $by ) {
					$out[] = array( 'type' => 'pending', 'id' => (int) $p['id'], 'key' => 'pending:' . $p['id'], 'score' => 'code' === $by ? 3 : 2, 'label' => 'Waiting for bank: ' . Soko_PDF::method_name( $p['method'] ) . ' ' . $p['code'] . ' from ' . $p['payer'] . ( $p['number'] ? ' for ' . $p['number'] : '' ) );
				}
			}
		}
		// Already in the books on this account and not yet ticked.
		$done = Soko_Accounts::reconciled( (string) $l['account'] );
		$usd  = (string) $l['account'] === Soko_Accounts::code( 'bank_usd' );
		if ( $usd ) {
			// The USD statement is in dollars: compare with the dollar amounts of payments into this account.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT p.id, p.amount, p.received, p.code, p.payer FROM ' . soko_t( 'payments' ) . " p WHERE p.currency = 'USD' AND p.method = %s AND p.status = 'matched'", $l['account'] ), ARRAY_A ) as $p ) { // phpcs:ignore
				$k = 'payment:' . $p['id'] . ':' . $l['account'];
				if ( isset( $done[ $k ] ) || isset( $used[ 'ledger:' . $k ] ) ) {
					continue;
				}
				if ( abs( (float) $p['amount'] - $amt ) < 0.5 && $near( $p['received'], $l['date'], 10 ) ) {
					$out[] = array( 'type' => 'ledger', 'id' => 0, 'key' => 'ledger:' . $k, 'ref' => $k, 'score' => 2, 'label' => 'In the books: USD ' . number_format( (float) $p['amount'], 2 ) . ' from ' . $p['payer'] . ' (' . date_i18n( 'j M', strtotime( $p['received'] ) ) . ')' );
				}
			}
		}
		foreach ( $usd ? array() : Soko_Accounts::postings() as $p ) {
			if ( (string) $p[1] !== (string) $l['account'] ) {
				continue;
			}
			$k = Soko_Accounts::recon_key( $p );
			if ( isset( $done[ $k ] ) || isset( $used[ 'ledger:' . $k ] ) ) {
				continue;
			}
			if ( abs( round( $p[2] - $p[3], 2 ) - $amt ) < 0.5 && $near( $p[0], $l['date'], 10 ) ) {
				$out[] = array( 'type' => 'ledger', 'id' => 0, 'key' => 'ledger:' . $k, 'ref' => $k, 'score' => 2, 'label' => 'In the books: ' . $p[4] . ' (' . date_i18n( 'j M', strtotime( $p[0] ) ) . ')' );
			}
		}
		if ( $amt > 0 ) {
			$D = soko_t( 'docs' );
			$C = soko_t( 'customers' );
			foreach ( (array) $wpdb->get_results( "SELECT d.id, d.number, d.total, d.paid, c.name FROM $D d LEFT JOIN $C c ON c.id = d.customer_id WHERE d.type = 'invoice' AND d.status <> 'void' AND d.currency = '" . ( $usd ? 'USD' : 'KES' ) . "' AND d.paid < d.total - 0.5 ORDER BY d.id DESC LIMIT 500", ARRAY_A ) as $d ) { // phpcs:ignore
				$bal = round( $d['total'] - $d['paid'], 2 );
				$hit = false !== strpos( $desc, strtoupper( $d['number'] ) ) || false !== strpos( $desc, preg_replace( '/\D/', '', $d['number'] ) . ' ' );
				$nm  = (bool) array_intersect( $dw, self::words( $d['name'] ) );
				if ( $amt <= $bal + 0.5 && ( $hit || ( $nm && abs( $amt - $bal ) < 0.5 ) ) ) {
					$out[] = array( 'type' => 'invoice', 'id' => (int) $d['id'], 'key' => 'invoice:' . $d['id'], 'score' => $hit ? 2 : 1, 'label' => 'New payment for ' . $d['number'] . ( $d['name'] ? ', ' . $d['name'] : '' ) . ' (owes ' . soko_money( $bal ) . ')' );
				}
			}
		} elseif ( preg_match( '/CHARGE|FEE|COMMISSION|LEDGER|EXCISE|SMS|LEVY/', $desc ) ) {
			$out[] = array( 'type' => 'charge', 'id' => 0, 'key' => 'charge', 'score' => 1, 'label' => 'Add as a bank charge (expense)' );
		}
		usort( $out, function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
		return array_slice( $out, 0, 5 );
	}

	/** Act on one statement line. */
	public static function act( $line_id, $type, $id, $ref ) {
		global $wpdb;
		$T = soko_t( 'bank_lines' );
		$l = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id = %d", $line_id ), ARRAY_A );
		if ( ! $l || 'new' !== $l['status'] ) {
			return new WP_Error( 'soko', 'This line has already been dealt with.', array( 'status' => 400 ) );
		}
		$lk = Soko_Accounts::locked( $l['date'] );
		if ( $lk && 'ignore' !== $type ) {
			return $lk;
		}
		$acc = (string) $l['account'];
		$msg = '';
		$key = '';
		if ( 'pending' === $type ) {
			$r = Soko_Ledger::confirm_payment( (int) $id, $l['date'] );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$key = 'payment:' . (int) $id . ':' . Soko_Accounts::money_account( $wpdb->get_var( $wpdb->prepare( 'SELECT method FROM ' . soko_t( 'payments' ) . ' WHERE id = %d', (int) $id ) ) ); // phpcs:ignore
			$msg = $r;
		} elseif ( 'ledger' === $type ) {
			$key = (string) $ref;
			$msg = 'Ticked as cleared.';
		} elseif ( 'invoice' === $type ) {
			$doc = Soko_Ledger::doc( (int) $id );
			if ( ! $doc || 'invoice' !== $doc['type'] ) {
				return new WP_Error( 'soko', 'That invoice is not available.', array( 'status' => 400 ) );
			}
			$fx  = 'USD' === $doc['currency'] ? array( 'currency' => 'USD', 'rate' => (float) soko_setting( 'usd_rate', 0 ) > 0 ? (float) soko_setting( 'usd_rate', 0 ) : (float) $doc['rate'] ) : array();
			$p   = Soko_Ledger::record_payment( $fx + array( 'method' => $acc, 'code' => 'BNK-' . $l['id'], 'amount' => (float) $l['amount'], 'payer' => $doc['customer'] ? $doc['customer']['name'] : '', 'account_ref' => $doc['number'], 'doc_id' => $doc['id'], 'received' => $l['date'] . ' 12:00:00' ) );
			$key = 'payment:' . (int) $p['id'] . ':' . $acc;
			$msg = 'Payment recorded on ' . $doc['number'] . ' and receipt issued.';
		} elseif ( 'charge' === $type ) {
			$usdc = $acc === Soko_Accounts::code( 'bank_usd' );
			$wpdb->insert( soko_t( 'expenses' ), array( 'date' => $l['date'], 'category' => 'Bank and M-Pesa charges', 'description' => mb_substr( $l['description'], 0, 250 ), 'amount' => abs( (float) $l['amount'] ), 'vat' => 0, 'method' => $acc, 'reference' => 'BNK-' . $l['id'], 'currency' => $usdc ? 'USD' : 'KES', 'rate' => $usdc ? max( 1, (float) soko_setting( 'usd_rate', 0 ) ) : 1, 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
			$key = 'expense:' . (int) $wpdb->insert_id . ':' . $acc;
			$msg = 'Added as a bank charge.';
		} elseif ( 'ignore' !== $type ) {
			return new WP_Error( 'soko', 'Choose what this line is.', array( 'status' => 400 ) );
		}
		if ( $key ) {
			Soko_Accounts::flush();
			Soko_Accounts::set_reconciled( $acc, array( $key ), true );
		}
		$wpdb->update( $T, array( 'status' => 'ignore' === $type ? 'ignored' : 'done', 'match_type' => $type, 'match_id' => (int) $id, 'user_id' => get_current_user_id() ), array( 'id' => (int) $l['id'] ) );
		return 'ignore' === $type ? 'Left out.' : $msg;
	}
}
