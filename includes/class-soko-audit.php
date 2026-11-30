<?php
/**
 * Sign-in and access log.
 *
 * Every sign-in, failed sign-in, sign-out, password change and refused request is recorded
 * with the time, the network address and the device. Only the owner can read it, nobody can
 * delete it from the Desk, and entries are kept for two years.
 *
 * @package SokoSuite
 */

defined( 'ABSPATH' ) || exit;

class Soko_Audit {

	const KEEP_MONTHS = 24;

	public static function init() {
		add_action( 'wp_login', array( __CLASS__, 'signed_in' ), 10, 2 );
		add_action( 'wp_login_failed', array( __CLASS__, 'failed' ), 10, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'signed_out' ), 10, 1 );
		add_action( 'after_password_reset', array( __CLASS__, 'reset' ), 10, 1 );
		add_action( 'wp_set_password', array( __CLASS__, 'password_set' ), 10, 2 );
		add_action( 'retrieve_password', array( __CLASS__, 'reset_asked' ), 10, 1 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'refused' ), 20, 3 );
		add_action( 'soko_daily', array( __CLASS__, 'prune' ) );
		add_action( 'set_logged_in_cookie', array( __CLASS__, 'new_token' ), 10, 6 );
		add_action( 'init', array( __CLASS__, 'sid' ), 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_locked' ), 5, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static $token = null;
	private static $sid   = null;

	public static function new_token( $cookie, $expire, $expiration, $user_id, $scheme, $token ) {
		self::$token = $token;
		self::$sid   = null;
	}

	/** A short code for this sign-in session: every sign-in gets a new one, so actions can be traced to the sign-in they came from. */
	public static function sid() {
		if ( null !== self::$sid && '' !== self::$sid ) {
			return self::$sid;
		}
		$t = self::$token ? self::$token : ( function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '' );
		self::$sid = $t ? strtoupper( substr( hash( 'sha256', $t . wp_salt( 'auth' ) ), 0, 8 ) ) : '';
		return self::$sid;
	}

	/* ---------------------------------------------------------------- screen lock */

	private static function lock_key() {
		return 'soko_lock_' . self::sid();
	}

	public static function is_locked() {
		return (int) soko_setting( 'lock_on', 0 ) && self::sid() && is_user_logged_in() && get_transient( self::lock_key() );
	}

	public static function routes() {
		register_rest_route( 'soko/v1', '/me/lock', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'lock' ), 'permission_callback' => 'is_user_logged_in' ) );
		register_rest_route( 'soko/v1', '/me/unlock', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'unlock' ), 'permission_callback' => 'is_user_logged_in' ) );
	}

	public static function lock( $req ) {
		$why = 'idle' === $req['why'] ? 'Locked after no use' : 'Locked by the user';
		if ( ! self::is_locked() ) {
			set_transient( self::lock_key(), 1, 2 * DAY_IN_SECONDS );
			$u = wp_get_current_user();
			self::add( 'locked', $u->ID, $u->user_login, $why );
		}
		return array( 'locked' => true );
	}

	public static function unlock( $req ) {
		$u  = wp_get_current_user();
		$pw = (string) $req['password'];
		if ( ! self::is_locked() ) {
			return array( 'ok' => true );
		}
		if ( '' === $pw || ! wp_check_password( $pw, $u->user_pass, $u->ID ) ) {
			$k = 'soko_unlockfail_' . self::sid();
			$n = (int) get_transient( $k ) + 1;
			set_transient( $k, $n, HOUR_IN_SECONDS );
			self::add( 'unlock_failed', $u->ID, $u->user_login, '' );
			if ( $n >= 5 ) {
				self::add( 'signout', $u->ID, $u->user_login, 'Signed out after 5 wrong passwords at the lock screen' );
				delete_transient( self::lock_key() );
				WP_Session_Tokens::get_instance( $u->ID )->destroy( wp_get_session_token() );
				return new WP_Error( 'soko_locked_out', 'Signed out. Sign in again with your own password.', array( 'status' => 401 ) );
			}
			return new WP_Error( 'soko_unlock', 'That password is not right.', array( 'status' => 400 ) );
		}
		delete_transient( self::lock_key() );
		delete_transient( 'soko_unlockfail_' . self::sid() );
		self::add( 'unlocked', $u->ID, $u->user_login, 'Unlocked with the password' );
		return array( 'ok' => true );
	}

	/** While the Desk is locked, nothing can be read or changed with this sign-in except unlocking it. */
	public static function guard_locked( $result, $server, $req ) {
		$r = $req->get_route();
		if ( null !== $result || 0 !== strpos( $r, '/soko/v1/' ) || in_array( $r, array( '/soko/v1/me/unlock', '/soko/v1/me/lock' ), true ) ) {
			return $result;
		}
		if ( self::is_locked() ) {
			return new WP_Error( 'soko_locked', 'The Desk is locked. Enter your password to continue.', array( 'status' => 423 ) );
		}
		return $result;
	}

	public static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 45 ) : ''; // phpcs:ignore
	}

	public static function agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 190 ) : ''; // phpcs:ignore
	}

	/** "Chrome on Android" from the browser's own description. */
	public static function device( $ua ) {
		$os = 'unknown system';
		foreach ( array( 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux' ) as $k => $v ) {
			if ( false !== stripos( $ua, $k ) ) {
				$os = $v;
				break;
			}
		}
		$br = 'a browser';
		foreach ( array( 'Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari' ) as $k => $v ) {
			if ( false !== stripos( $ua, $k ) ) {
				$br = $v;
				break;
			}
		}
		return $br . ' on ' . $os;
	}

	public static function add( $event, $user_id, $login, $detail = '' ) {
		global $wpdb;
		$wpdb->insert(
			soko_t( 'access' ),
			array(
				'user_id' => (int) $user_id,
				'login'   => substr( (string) $login, 0, 60 ),
				'event'   => $event,
				'ip'      => self::ip(),
				'agent'   => self::agent(),
				'detail'  => mb_substr( (string) $detail, 0, 190 ),
				'sid'     => self::sid(),
				'created' => soko_now(),
			)
		);
	}

	public static function signed_in( $login, $user ) {
		global $wpdb;
		// A device this person has not signed in from before: they are told, so a stranger using their password is noticed.
		$seen = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . soko_t( 'access' ) . " WHERE user_id = %d AND event = 'signin' AND agent = %s", $user->ID, self::agent() ) ); // phpcs:ignore
		$first = ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . soko_t( 'access' ) . " WHERE user_id = %d AND event = 'signin'", $user->ID ) ); // phpcs:ignore
		$new  = ! $seen && ! $first;
		self::add( 'signin', $user->ID, $login, $new ? 'New device' : '' );
		if ( $new && is_email( $user->user_email ) && soko_is_staff( $user ) ) {
			soko_mail(
				$user->user_email,
				'New sign-in to Dynamic Desk',
				sprintf( "Hello %s,\n\nYour Dynamic Desk account was signed in to from a device not used before:\n\n%s\n%s\nNetwork address: %s\n\nIf this was you, there is nothing to do. If not, change your password now and tell the owner.\n\n%s", $user->display_name, self::device( self::agent() ), date_i18n( 'j M Y, H:i' ), self::ip(), home_url( '/desk/' ) )
			);
		}
	}

	public static function failed( $login, $error = null ) {
		global $wpdb;
		$u = get_user_by( 'login', $login );
		if ( ! $u && is_email( $login ) ) {
			$u = get_user_by( 'email', $login );
		}
		$why = $u ? 'Wrong password' : 'No such user';
		if ( $error instanceof WP_Error && 'soko_disabled' === $error->get_error_code() ) {
			$why = 'Account switched off';
		}
		self::add( 'failed', $u ? $u->ID : 0, $login, $why );
		// Five failures on one name within 15 minutes: the owner is told.
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . soko_t( 'access' ) . " WHERE event = 'failed' AND login = %s AND created >= %s", $login, gmdate( 'Y-m-d H:i:s', strtotime( soko_now() ) - 900 ) ) ); // phpcs:ignore
		$to = soko_setting( 'notify_email' );
		if ( 5 === $n && $to ) {
			soko_mail( $to, 'Repeated failed sign-ins to Dynamic Desk', sprintf( "There have been 5 failed sign-ins for \"%s\" in the last 15 minutes.\n\nLatest from: %s, %s\n\nSee Team and access, Sign-in log:\n%s", $login, self::device( self::agent() ), self::ip(), home_url( '/desk/#users/log' ) ) );
		}
	}

	public static function signed_out( $user_id ) {
		$u = get_userdata( $user_id );
		if ( $u ) {
			self::add( 'signout', $user_id, $u->user_login );
		}
	}

	public static function reset( $user ) {
		self::add( 'password', $user->ID, $user->user_login, 'Password reset by email link' );
	}

	public static function reset_asked( $login ) {
		$u = get_user_by( 'login', $login );
		self::add( 'reset_asked', $u ? $u->ID : 0, $login, 'Asked for a password reset link' );
	}

	public static function password_set( $password, $user_id ) {
		$u  = get_userdata( $user_id );
		$by = get_current_user_id();
		if ( $u ) {
			self::add( 'password', $user_id, $u->user_login, $by && $by !== (int) $user_id ? 'Password changed by ' . wp_get_current_user()->display_name : 'Password changed' );
		}
	}

	/** Someone signed in tried to open or change something their role does not allow. */
	public static function refused( $res, $server, $req ) {
		if ( ! ( $res instanceof WP_REST_Response ) || ! in_array( $res->get_status(), array( 403, 423 ), true ) || 0 !== strpos( $req->get_route(), '/soko/v1/' ) || ! is_user_logged_in() ) {
			return $res;
		}
		$ev = 423 === $res->get_status() ? 'while_locked' : 'refused';
		global $wpdb;
		$what = self::what( $req );
		$dup  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'access' ) . " WHERE event = %s AND user_id = %d AND detail = %s AND created >= %s LIMIT 1", $ev, get_current_user_id(), $what, gmdate( 'Y-m-d H:i:s', strtotime( soko_now() ) - 60 ) ) ); // phpcs:ignore
		if ( ! $dup ) {
			self::add( $ev, get_current_user_id(), wp_get_current_user()->user_login, $what );
		}
		return $res;
	}

	/** "Tried to open Expenses" in place of "GET /soko/v1/expenses". */
	public static function what( $req ) {
		$seg = explode( '/', trim( substr( $req->get_route(), 9 ), '/' ) );
		$map = array( 'docs' => 'Sales and invoices', 'customers' => 'Customers', 'leads' => 'Leads', 'payments' => 'Payments', 'bank' => 'Bank', 'expenses' => 'Expenses', 'claims' => 'Staff claims', 'accounts' => 'Accounts', 'journal' => 'Journal', 'reports' => 'Reports', 'users' => 'Team and access', 'team' => 'Team', 'settings' => 'Settings', 'products' => 'Products and stock', 'purchases' => 'Purchases', 'suppliers' => 'Suppliers', 'jobs' => 'Installations', 'equipment' => 'Tools and equipment', 'incidents' => 'Damage and loss', 'tickets' => 'Support', 'partners' => 'Partner companies', 'training' => 'Training', 'site' => 'Site Studio', 'blog' => 'Blog', 'dashboard' => 'Dashboard', 'search' => 'Search', 'costing' => 'Job profit', 'activity' => 'Activity log', 'access-log' => 'Sign-in log', 'licences' => 'Licences', 'events' => 'Schedule', 'sprices' => 'Supplier prices', 'me' => 'Own account' );
		$name = isset( $map[ $seg[0] ] ) ? $map[ $seg[0] ] : ucfirst( str_replace( '-', ' ', $seg[0] ) );
		if ( isset( $seg[1] ) && ctype_digit( $seg[1] ) ) {
			$name .= ' #' . $seg[1];
		}
		return ( 'GET' === $req->get_method() ? 'Tried to open ' : 'Tried to change ' ) . $name;
	}

	public static function prune() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . soko_t( 'access' ) . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::KEEP_MONTHS . ' months' ) ) ) ); // phpcs:ignore
	}

	/** The log for the owner: sign-ins and refusals, with what each person did, newest first. */
	public static function log( $req ) {
		global $wpdb;
		$uid  = (int) $req['user'];
		$kind = sanitize_key( (string) $req['kind'] );
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req['from'] ) ? $req['from'] : gmdate( 'Y-m-d', strtotime( soko_today() . ' -30 days' ) );
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req['to'] ) ? $req['to'] : soko_today();
		$rows = array();
		if ( 'actions' !== $kind ) {
			$w = array( 'a.created BETWEEN %s AND %s' );
			$v = array( $from . ' 00:00:00', $to . ' 23:59:59' );
			if ( $uid ) {
				$w[] = 'a.user_id = %d';
				$v[] = $uid;
			}
			if ( 'problems' === $kind ) {
				$w[] = "a.event IN ('failed','refused','reset_asked','unlock_failed','while_locked')";
			}
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT a.*, u.display_name AS name FROM ' . soko_t( 'access' ) . " a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE " . implode( ' AND ', $w ) . ' ORDER BY a.id DESC LIMIT 1000', $v ), ARRAY_A ) as $r ) { // phpcs:ignore
				$rows[] = array( 'at' => $r['created'], 'who' => $r['name'] ? $r['name'] : $r['login'], 'login' => $r['login'], 'event' => $r['event'], 'detail' => $r['detail'], 'ip' => $r['ip'], 'device' => self::device( $r['agent'] ), 'sid' => $r['sid'] );
			}
		}
		if ( 'actions' === $kind || '' === $kind ) {
			$w = array( 'a.created BETWEEN %s AND %s' );
			$v = array( $from . ' 00:00:00', $to . ' 23:59:59' );
			if ( $uid ) {
				$w[] = 'a.user_id = %d';
				$v[] = $uid;
			}
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT a.*, u.display_name AS name, u.user_login AS login FROM ' . soko_t( 'activity' ) . " a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE " . implode( ' AND ', $w ) . ' ORDER BY a.id DESC LIMIT 1000', $v ), ARRAY_A ) as $r ) { // phpcs:ignore
				$rows[] = array( 'at' => $r['created'], 'who' => $r['name'] ? $r['name'] : 'System', 'login' => (string) $r['login'], 'event' => 'action', 'detail' => trim( $r['action'] . ( $r['ref'] ? ' (' . $r['ref'] . ')' : '' ) ), 'ip' => (string) $r['ip'], 'device' => $r['agent'] ? self::device( $r['agent'] ) : '', 'sid' => (string) $r['sid'] );
			}
		}
		usort( $rows, function ( $a, $b ) { return strcmp( $b['at'], $a['at'] ); } );
		$people = array();
		foreach ( get_users( array( 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			if ( soko_is_staff( get_userdata( $u->ID ) ) ) {
				$people[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name );
			}
		}
		return array( 'rows' => array_slice( $rows, 0, 1500 ), 'people' => $people, 'from' => $from, 'to' => $to );
	}
}
