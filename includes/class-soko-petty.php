<?php
/**
 * Petty cash on the imprest system.
 *
 * Each person who holds petty cash has a float. Cash given to them (issue or top-up) moves money
 * from the bank, M-Pesa or the till into the Petty cash account. They record each payment as they
 * make it, with its M-Pesa code. At the end of a period they surrender: the payments are listed on a
 * Petty Cash Surrender, someone else approves it, finance receives it, and only then do the payments
 * reach the expense accounts (and the jobs they were for). Topping the float back up by the approved
 * amount restores it. Cash counted at surrender is compared with what should be left; a difference is
 * recorded, never hidden.
 *
 * @package Soko
 */

defined( 'ABSPATH' ) || exit;

class Soko_Petty {

	/* ================================================================ routes */

	public static function routes( $ns ) {
		$r = function ( $path, $methods, $cb, $perm ) use ( $ns ) {
			register_rest_route( $ns, $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm ) );
		};
		$staff   = function () { return soko_is_staff() ? true : new WP_Error( 'soko_forbidden', 'You do not have access to this.', array( 'status' => 403 ) ); };
		$finance = function () { return ( soko_can( 'soko_expenses' ) && ( soko_can( 'soko_reports' ) || soko_can( 'soko_settings' ) || soko_can( 'soko_payments' ) ) ) ? true : new WP_Error( 'soko_forbidden', 'Petty cash is issued and approved by the owner or accounts.', array( 'status' => 403 ) ); };

		$r( '/petty', 'GET', array( __CLASS__, 'overview' ), $staff );
		$r( '/petty/issue', 'POST', array( __CLASS__, 'issue' ), $finance );
		$r( '/petty/spend', 'POST', array( __CLASS__, 'spend' ), $staff );
		$r( '/petty/spend/(?P<id>\d+)/delete', 'POST', array( __CLASS__, 'spend_delete' ), $staff );
		$r( '/petty/surrender', 'POST', array( __CLASS__, 'surrender' ), $staff );
		$r( '/petty/surrender/(?P<id>\d+)/(?P<what>approve|reject|receive)', 'POST', array( __CLASS__, 'action' ), $finance );
		$r( '/petty/surrender/(?P<id>\d+)\.pdf', 'GET', array( __CLASS__, 'pdf' ), $staff );
		$r( '/expenses/(?P<id>\d+)/voucher\.pdf', 'GET', array( __CLASS__, 'voucher' ), function () { return soko_can( 'soko_expenses' ) ? true : new WP_Error( 'soko_forbidden', 'You do not have access to this.', array( 'status' => 403 ) ); } );
	}

	private static function err( $msg, $code = 400 ) {
		return new WP_Error( 'soko', $msg, array( 'status' => $code ) );
	}

	/** Owner, accounts and managers see every holder; everyone else sees only their own petty cash. */
	public static function is_finance() {
		return soko_can( 'soko_expenses' ) && ( soko_can( 'soko_reports' ) || soko_can( 'soko_settings' ) || soko_can( 'soko_payments' ) );
	}

	private static function name( $uid ) {
		$u = $uid ? get_userdata( (int) $uid ) : null;
		return $u ? $u->display_name : '';
	}

	/** Cash a holder should have in hand: everything given to them, less returns and every payment they have recorded. */
	public static function balance( $holder ) {
		global $wpdb;
		$P   = soko_t( 'petty' );
		$in  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $P WHERE holder = %d AND kind IN ('issue','topup','adjust')", $holder ) ); // phpcs:ignore
		$out = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $P WHERE holder = %d AND kind = 'return'", $holder ) ); // phpcs:ignore
		// Every payment recorded (shortages found at a count are recorded as a payment too), unless sent back.
		$sp  = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM ' . soko_t( 'expenses' ) . " WHERE holder = %d AND method = 'Petty cash' AND status <> 'Rejected'", $holder ) ); // phpcs:ignore
		return round( $in - $out - $sp, 2 );
	}

	private static function next_number() {
		global $wpdb;
		$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . soko_t( 'petty' ) . " WHERE kind = 'surrender'" ); // phpcs:ignore
		return 'PCS-' . str_pad( (string) ( $n + 1 ), 3, '0', STR_PAD_LEFT );
	}

	private static function spends( $where, $args = array() ) {
		global $wpdb;
		$E   = soko_t( 'expenses' );
		$sql = "SELECT e.id, e.date, e.paid_time, e.reference, e.supplier, e.description, e.category, e.amount, e.vat, e.job_id, e.receipt, e.status, e.petty_id, e.holder, j.title AS job FROM $E e LEFT JOIN " . soko_t( 'jobs' ) . " j ON j.id = e.job_id WHERE e.method = 'Petty cash' AND $where ORDER BY e.date, e.paid_time, e.id";
		return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A ); // phpcs:ignore
	}

	/* ================================================================ screens */

	public static function overview( $req ) {
		global $wpdb;
		$P   = soko_t( 'petty' );
		$me  = get_current_user_id();
		$fin = self::is_finance();
		$ids = $fin ? array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT holder FROM $P" ) ) : array(); // phpcs:ignore
		if ( ! in_array( $me, $ids, true ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $P WHERE holder = %d LIMIT 1", $me ) ) ) { // phpcs:ignore
			$ids[] = $me;
		}
		$holders = array();
		foreach ( $ids as $h ) {
			$open = self::spends( 'e.holder = %d AND e.petty_id = 0 AND e.status = %s', array( $h, 'Draft' ) );
			$holders[] = array(
				'id'      => $h,
				'name'    => self::name( $h ),
				'float'   => (float) get_user_meta( $h, 'soko_petty_float', true ),
				'balance' => self::balance( $h ),
				'open'    => count( $open ),
				'open_total' => round( array_sum( wp_list_pluck( $open, 'amount' ) ), 2 ),
			);
		}
		$mine  = self::spends( 'e.holder = %d AND e.petty_id = 0 AND e.status = %s', array( $me, 'Draft' ) );
		$where = $fin ? "kind = 'surrender'" : $wpdb->prepare( "kind = 'surrender' AND holder = %d", $me );
		$surr  = $wpdb->get_results( "SELECT * FROM $P WHERE $where ORDER BY id DESC LIMIT 60", ARRAY_A ); // phpcs:ignore
		foreach ( $surr as &$s ) {
			$s['holder_name']   = self::name( $s['holder'] );
			$s['approved_name'] = self::name( $s['approved_by'] );
			$s['received_name'] = self::name( $s['received_by'] );
			$s['can_approve']   = $fin && (int) $s['holder'] !== $me && 'Submitted' === $s['status'] ? 1 : 0;
			// Finance receives it; a different person from the approver where the team has more than one.
			$s['can_receive']   = $fin && 'Approved' === $s['status'] && ( (int) $s['approved_by'] !== $me || count( self::finance_people() ) < 2 ) ? 1 : 0;
		}
		unset( $s );
		$moves = $fin ? $wpdb->get_results( "SELECT * FROM $P WHERE kind IN ('issue','topup','return') ORDER BY date DESC, id DESC LIMIT 40", ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $P WHERE kind IN ('issue','topup','return') AND holder = %d ORDER BY date DESC, id DESC LIMIT 20", $me ), ARRAY_A ); // phpcs:ignore
		foreach ( $moves as &$m ) {
			$m['holder_name'] = self::name( $m['holder'] );
		}
		unset( $m );
		$staff = array();
		if ( $fin ) {
			foreach ( get_users( array( 'role__in' => array_keys( (array) soko_roles() ), 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
				if ( ! get_user_meta( $u->ID, 'soko_disabled', true ) ) {
					$staff[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name );
				}
			}
		}
		return array(
			'finance'   => $fin ? 1 : 0,
			'me'        => array( 'id' => $me, 'balance' => self::balance( $me ), 'float' => (float) get_user_meta( $me, 'soko_petty_float', true ), 'holds' => (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $P WHERE holder = %d LIMIT 1", $me ) ) ), // phpcs:ignore
			'holders'   => $holders,
			'mine'      => $mine,
			'surrenders' => $surr,
			'moves'     => $moves,
			'staff'     => $staff,
			'cats'      => array_values( (array) soko_setting( 'expense_cats', array() ) ),
		);
	}

	private static function finance_people() {
		$out = array();
		foreach ( get_users( array( 'role__in' => array_keys( (array) soko_roles() ), 'fields' => array( 'ID' ) ) ) as $u ) {
			$x = new WP_User( $u->ID );
			if ( ( $x->has_cap( 'soko_expenses' ) || $x->has_cap( 'manage_options' ) ) && ! get_user_meta( $u->ID, 'soko_disabled', true ) ) {
				$out[] = (int) $u->ID;
			}
		}
		return $out;
	}

	/* ================================================================ money in and out of the float */

	/** Give cash to a holder (issue or top-up), or take unused cash back (return). */
	public static function issue( $req ) {
		global $wpdb;
		$b      = (array) $req->get_json_params();
		$holder = (int) ( isset( $b['holder'] ) ? $b['holder'] : 0 );
		$kind   = isset( $b['kind'] ) && in_array( $b['kind'], array( 'issue', 'topup', 'return' ), true ) ? $b['kind'] : 'issue';
		$amt    = round( (float) ( isset( $b['amount'] ) ? $b['amount'] : 0 ), 2 );
		$method = isset( $b['method'] ) && in_array( $b['method'], array( 'M-Pesa', 'Bank', 'Cash' ), true ) ? $b['method'] : 'M-Pesa';
		$date   = isset( $b['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['date'] ) ? $b['date'] : soko_today();
		$ref    = sanitize_text_field( isset( $b['reference'] ) ? $b['reference'] : '' );
		if ( ! $holder || ! get_userdata( $holder ) ) {
			return self::err( 'Choose who holds the petty cash.' );
		}
		if ( $amt <= 0 ) {
			return self::err( 'Enter the amount.' );
		}
		if ( 'return' === $kind && $amt > self::balance( $holder ) + 0.005 ) {
			return self::err( 'That is more than ' . self::name( $holder ) . ' should be holding (' . soko_money( self::balance( $holder ) ) . ').' );
		}
		if ( 'M-Pesa' === $method && 'return' !== $kind && '' === $ref ) {
			return self::err( 'Add the M-Pesa code of the transfer, so it can be traced.' );
		}
		$petty = Soko_Accounts::kc( 'petty', '1030' );
		$src   = Soko_Accounts::money_account( $method );
		$label = array( 'issue' => 'Petty cash issued to ', 'topup' => 'Petty cash top-up for ', 'return' => 'Petty cash returned by ' );
		$memo  = $label[ $kind ] . self::name( $holder );
		$lines = 'return' === $kind ? array( array( $src, $amt, 0 ), array( $petty, 0, $amt ) ) : array( array( $petty, $amt, 0 ), array( $src, 0, $amt ) );
		$jid   = Soko_Accounts::journal( $date, $memo, $lines, 'petty', $ref );
		if ( is_wp_error( $jid ) ) {
			return $jid;
		}
		$wpdb->insert( soko_t( 'petty' ), array( 'kind' => $kind, 'holder' => $holder, 'amount' => $amt, 'method' => $method, 'reference' => $ref, 'date' => $date, 'notes' => sanitize_textarea_field( isset( $b['notes'] ) ? $b['notes'] : '' ), 'user_id' => get_current_user_id(), 'created' => soko_now() ) );
		if ( isset( $b['float'] ) && (float) $b['float'] > 0 ) {
			update_user_meta( $holder, 'soko_petty_float', round( (float) $b['float'], 2 ) );
		} elseif ( 'issue' === $kind && ! get_user_meta( $holder, 'soko_petty_float', true ) ) {
			update_user_meta( $holder, 'soko_petty_float', $amt );
		}
		soko_log( $memo . ' ' . soko_money( $amt ), 'petty', $holder );
		return array( 'message' => 'return' === $kind ? 'Cash returned. ' . self::name( $holder ) . ' now holds ' . soko_money( self::balance( $holder ) ) . '.' : 'Recorded. ' . self::name( $holder ) . ' now holds ' . soko_money( self::balance( $holder ) ) . '.' );
	}

	/** A payment made from petty cash, recorded by the person holding it. */
	public static function spend( $req ) {
		global $wpdb;
		$b    = (array) $req->get_json_params();
		$me   = get_current_user_id();
		$hold = self::is_finance() && ! empty( $b['holder'] ) ? (int) $b['holder'] : $me;
		$amt  = round( (float) ( isset( $b['amount'] ) ? $b['amount'] : 0 ), 2 );
		$date = isset( $b['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b['date'] ) ? $b['date'] : soko_today();
		$time = isset( $b['time'] ) && preg_match( '/^\d{1,2}:\d{2}$/', $b['time'] ) ? $b['time'] : '';
		$to   = sanitize_text_field( isset( $b['paid_to'] ) ? $b['paid_to'] : '' );
		$what = sanitize_text_field( isset( $b['particulars'] ) ? $b['particulars'] : '' );
		$cat  = sanitize_text_field( isset( $b['category'] ) ? $b['category'] : '' );
		if ( $amt <= 0 || '' === $to || '' === $what ) {
			return self::err( 'Enter who was paid, what for, and the amount.' );
		}
		if ( $date > soko_today() ) {
			return self::err( 'The date cannot be in the future.' );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'petty' ) . ' WHERE holder = %d LIMIT 1', $hold ) ) ) { // phpcs:ignore
			return self::err( 'No petty cash has been issued to ' . ( $hold === $me ? 'you' : self::name( $hold ) ) . ' yet. Ask the office to issue a float first.' );
		}
		$ref = strtoupper( sanitize_text_field( isset( $b['reference'] ) ? $b['reference'] : '' ) );
		if ( $ref && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'expenses' ) . " WHERE method = 'Petty cash' AND reference = %s LIMIT 1", $ref ) ) ) { // phpcs:ignore
			return self::err( 'A petty cash payment with M-Pesa code ' . $ref . ' is already recorded.' );
		}
		$wpdb->insert(
			soko_t( 'expenses' ),
			array(
				'date'        => $date,
				'paid_time'   => $time,
				'category'    => $cat ? $cat : 'Office and admin',
				'description' => $what,
				'supplier'    => mb_substr( $to, 0, 120 ),
				'amount'      => $amt,
				'method'      => 'Petty cash',
				'reference'   => mb_substr( $ref, 0, 60 ),
				'job_id'      => class_exists( 'Soko_Ops' ) ? Soko_Ops::resolve_target( isset( $b['job_id'] ) ? $b['job_id'] : '' ) : 0,
				'receipt'     => ! empty( $b['receipt'] ) ? Soko_API::private_receipt( esc_url_raw( $b['receipt'] ) ) : '',
				'status'      => 'Draft',
				'holder'      => $hold,
				'user_id'     => $me,
				'created'     => soko_now(),
			)
		);
		$bal = self::balance( $hold );
		return array( 'message' => 'Recorded. Cash left: ' . soko_money( $bal ) . ( $bal < 0 ? '. That is more than the float; the office will see it on the surrender.' : '.' ), 'balance' => $bal );
	}

	public static function spend_delete( $req ) {
		global $wpdb;
		$E = soko_t( 'expenses' );
		$e = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $E WHERE id = %d AND method = 'Petty cash'", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $e ) {
			return self::err( 'Payment not found.', 404 );
		}
		if ( 'Draft' !== $e['status'] || (int) $e['petty_id'] ) {
			return self::err( 'This payment is on a surrender already and can no longer be removed.' );
		}
		if ( (int) $e['holder'] !== get_current_user_id() && ! self::is_finance() ) {
			return self::err( 'You can remove only your own payments.', 403 );
		}
		$wpdb->delete( $E, array( 'id' => $e['id'] ) );
		soko_log( 'Removed petty cash payment ' . soko_money( $e['amount'] ) . ' to ' . $e['supplier'], 'petty', $e['holder'] );
		return array( 'message' => 'Removed.' );
	}

	/* ================================================================ surrender */

	public static function surrender( $req ) {
		global $wpdb;
		$b    = (array) $req->get_json_params();
		$me   = get_current_user_id();
		$hold = self::is_finance() && ! empty( $b['holder'] ) ? (int) $b['holder'] : $me;
		$open = self::spends( 'e.holder = %d AND e.petty_id = 0 AND e.status = %s', array( $hold, 'Draft' ) );
		if ( ! empty( $b['ids'] ) && is_array( $b['ids'] ) ) {
			$pick = array_map( 'intval', $b['ids'] );
			$open = array_values( array_filter( $open, function ( $e ) use ( $pick ) { return in_array( (int) $e['id'], $pick, true ); } ) );
		}
		if ( ! $open ) {
			return self::err( 'There are no payments to surrender.' );
		}
		$total    = round( array_sum( wp_list_pluck( $open, 'amount' ) ), 2 );
		$counted  = isset( $b['counted'] ) && '' !== $b['counted'] && null !== $b['counted'] ? round( (float) $b['counted'], 2 ) : null;
		// What should be in hand once these payments are accounted for.
		$expected = self::balance( $hold );
		$num      = self::next_number();
		$wpdb->insert(
			soko_t( 'petty' ),
			array(
				'number'      => $num,
				'kind'        => 'surrender',
				'holder'      => $hold,
				'department'  => sanitize_text_field( isset( $b['department'] ) ? $b['department'] : '' ),
				'amount'      => $total,
				'date'        => soko_today(),
				'period_from' => $open[0]['date'],
				'period_to'   => $open[ count( $open ) - 1 ]['date'],
				'status'      => 'Submitted',
				'counted'     => $counted,
				'expected'    => $expected,
				'notes'       => sanitize_textarea_field( isset( $b['notes'] ) ? $b['notes'] : '' ),
				'user_id'     => $me,
				'created'     => soko_now(),
			)
		);
		$sid = (int) $wpdb->insert_id;
		$E   = soko_t( 'expenses' );
		foreach ( $open as $e ) {
			$wpdb->update( $E, array( 'petty_id' => $sid, 'status' => 'Submitted' ), array( 'id' => $e['id'] ) );
		}
		soko_log( 'Surrendered petty cash ' . $num . ', ' . soko_money( $total ), 'petty', $hold );
		Soko_Accounts::flush();
		return array( 'message' => $num . ' sent for approval: ' . count( $open ) . ' payments, ' . soko_money( $total ) . '.', 'id' => $sid );
	}

	public static function action( $req ) {
		global $wpdb;
		$P  = soko_t( 'petty' );
		$E  = soko_t( 'expenses' );
		$s  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $P WHERE id = %d AND kind = 'surrender'", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		$me = get_current_user_id();
		$b  = (array) $req->get_json_params();
		if ( ! $s ) {
			return self::err( 'Surrender not found.', 404 );
		}
		$what = $req['what'];
		if ( 'approve' === $what || 'reject' === $what ) {
			if ( 'Submitted' !== $s['status'] ) {
				return self::err( 'This surrender has already been ' . strtolower( $s['status'] ) . '.' );
			}
			if ( (int) $s['holder'] === $me ) {
				return self::err( 'Someone other than the person who spent the cash approves the surrender.' );
			}
		}
		if ( 'approve' === $what ) {
			$counted = isset( $b['counted'] ) && '' !== $b['counted'] && null !== $b['counted'] ? round( (float) $b['counted'], 2 ) : ( null !== $s['counted'] ? (float) $s['counted'] : null );
			$wpdb->update( $E, array( 'status' => 'Approved' ), array( 'petty_id' => $s['id'] ) );
			$row = array( 'status' => 'Approved', 'approved_by' => $me, 'approved_at' => soko_now(), 'counted' => $counted );
			$wpdb->update( $P, $row, array( 'id' => $s['id'] ) );
			// A difference between the cash counted and what should be left is put through the books now, never hidden.
			if ( null !== $counted && null !== $s['expected'] && abs( $counted - (float) $s['expected'] ) > 0.009 ) {
				$diff = round( $counted - (float) $s['expected'], 2 );
				if ( $diff < 0 ) {
					$wpdb->insert( $E, array( 'date' => soko_today(), 'category' => 'Petty cash shortages', 'description' => 'Shortage found at count, ' . $s['number'], 'supplier' => self::name( $s['holder'] ), 'amount' => -$diff, 'method' => 'Petty cash', 'status' => 'Approved', 'holder' => (int) $s['holder'], 'petty_id' => (int) $s['id'], 'reference' => $s['number'] . '-COUNT', 'user_id' => $me, 'created' => soko_now() ) );
				} else {
					Soko_Accounts::journal( soko_today(), 'Petty cash surplus at count, ' . $s['number'], array( array( Soko_Accounts::kc( 'petty', '1030' ), $diff, 0 ), array( '4950', 0, $diff ) ), 'petty', $s['number'] );
					$wpdb->insert( $P, array( 'kind' => 'adjust', 'holder' => (int) $s['holder'], 'amount' => $diff, 'method' => 'Count', 'reference' => $s['number'], 'date' => soko_today(), 'notes' => 'Surplus found at count', 'user_id' => $me, 'created' => soko_now() ) );
				}
			}
			soko_log( 'Approved petty cash ' . $s['number'], 'petty', $s['holder'] );
			Soko_Accounts::flush();
			return array( 'message' => $s['number'] . ' approved. The payments are now in the books.' );
		}
		if ( 'reject' === $what ) {
			$why = sanitize_text_field( isset( $b['reason'] ) ? $b['reason'] : '' );
			if ( '' === $why ) {
				return self::err( 'Say why it is sent back, so it can be corrected.' );
			}
			$wpdb->update( $E, array( 'status' => 'Draft', 'petty_id' => 0 ), array( 'petty_id' => $s['id'] ) );
			$wpdb->update( $P, array( 'status' => 'Rejected', 'approved_by' => $me, 'approved_at' => soko_now(), 'notes' => trim( $s['notes'] . "\nSent back: " . $why ) ), array( 'id' => $s['id'] ) );
			soko_log( 'Sent back petty cash ' . $s['number'] . ': ' . $why, 'petty', $s['holder'] );
			return array( 'message' => $s['number'] . ' sent back. The payments are open again for correction.' );
		}
		// receive
		if ( 'Approved' !== $s['status'] ) {
			return self::err( 'Finance receives a surrender once it is approved.' );
		}
		$wpdb->update( $P, array( 'status' => 'Received', 'received_by' => $me, 'received_at' => soko_now() ), array( 'id' => $s['id'] ) );
		soko_log( 'Received petty cash ' . $s['number'] . ' in finance', 'petty', $s['holder'] );
		return array( 'message' => $s['number'] . ' received by finance. Top up the float by ' . soko_money( $s['amount'] ) . ' to restore it.' );
	}

	/* ================================================================ document */

	public static function pdf( $req ) {
		global $wpdb;
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'petty' ) . " WHERE id = %d AND kind = 'surrender'", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $s ) {
			return self::err( 'Surrender not found.', 404 );
		}
		if ( (int) $s['holder'] !== get_current_user_id() && ! self::is_finance() ) {
			return self::err( 'You can open only your own surrenders.', 403 );
		}
		$rows = self::spends( 'e.petty_id = %d', array( (int) $s['id'] ) );
		Soko_API::send_file( Soko_Ops_PDF::petty_surrender( $s, $rows ), 'application/pdf', sanitize_file_name( $s['number'] . '-petty-cash-surrender.pdf' ), true );
	}

	public static function voucher( $req ) {
		global $wpdb;
		$e = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'expenses' ) . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $e ) {
			return self::err( 'Expense not found.', 404 );
		}
		Soko_API::send_file( Soko_Ops_PDF::voucher( $e ), 'application/pdf', 'PV-' . str_pad( (string) $e['id'], 4, '0', STR_PAD_LEFT ) . '.pdf', true );
	}
}
