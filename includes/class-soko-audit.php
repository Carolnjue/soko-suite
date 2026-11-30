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
		if ( ! ( $res instanceof WP_REST_Response ) || 403 !== $res->get_status() || 0 !== strpos( $req->get_route(), '/soko/v1/' ) || ! is_user_logged_in() ) {
			return $res;
		}
		global $wpdb;
		$what = $req->get_method() . ' ' . substr( $req->get_route(), 8 );
		$dup  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'access' ) . " WHERE event = 'refused' AND user_id = %d AND detail = %s AND created >= %s LIMIT 1", get_current_user_id(), $what, gmdate( 'Y-m-d H:i:s', strtotime( soko_now() ) - 60 ) ) ); // phpcs:ignore
		if ( ! $dup ) {
			self::add( 'refused', get_current_user_id(), wp_get_current_user()->user_login, $what );
		}
		return $res;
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
				$w[] = "a.event IN ('failed','refused','reset_asked')";
			}
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT a.*, u.display_name AS name FROM ' . soko_t( 'access' ) . " a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE " . implode( ' AND ', $w ) . ' ORDER BY a.id DESC LIMIT 1000', $v ), ARRAY_A ) as $r ) { // phpcs:ignore
				$rows[] = array( 'at' => $r['created'], 'who' => $r['name'] ? $r['name'] : $r['login'], 'login' => $r['login'], 'event' => $r['event'], 'detail' => $r['detail'], 'ip' => $r['ip'], 'device' => self::device( $r['agent'] ) );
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
				$rows[] = array( 'at' => $r['created'], 'who' => $r['name'] ? $r['name'] : 'System', 'login' => (string) $r['login'], 'event' => 'action', 'detail' => trim( $r['action'] . ( $r['ref'] ? ' (' . $r['ref'] . ')' : '' ) ), 'ip' => '', 'device' => '' );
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
