<?php
/**
 * Site hardening for a live business system.
 *
 * Sign-in attempts are limited, staff names are not published, old remote-publishing
 * entry points are closed, code cannot be edited from the dashboard, and every page
 * carries standard browser security headers.
 *
 * @package SokoSuite
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

final class Soko_Security {

	const MAX_TRIES = 5;
	const WINDOW    = 900; // 15 minutes

	public static function init() {
		add_filter( 'authenticate', array( __CLASS__, 'check_lock' ), 30, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'count_fail' ), 5, 1 );
		add_action( 'wp_login', array( __CLASS__, 'clear' ), 5, 1 );
		add_filter( 'login_errors', array( __CLASS__, 'vague_error' ) );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		add_filter( 'rest_endpoints', array( __CLASS__, 'hide_users' ) );
		add_action( 'send_headers', array( __CLASS__, 'headers' ) );
		add_action( 'admin_init', array( __CLASS__, 'drop_readme' ) );
		add_filter( 'the_generator', '__return_empty_string' );
		add_filter( 'rest_index', array( __CLASS__, 'quiet_index' ) );
		add_filter( 'rest_namespace_index', array( __CLASS__, 'quiet_index' ) );
		add_action( 'admin_init', array( __CLASS__, 'lock_uploads' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_attachment_pages' ), 1 );
		remove_action( 'wp_head', 'wp_generator' );
	}

	private static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return preg_replace( '/[^0-9a-f:.]/i', '', $ip );
	}

	private static function key( $login = '' ) {
		return 'soko_lf_' . md5( self::ip() . '|' . strtolower( (string) $login ) );
	}

	/** Counted for the name from any network too, so changing address does not reset the count. */
	private static function name_key( $login ) {
		return 'soko_lfn_' . md5( strtolower( (string) $login ) );
	}

	private static function ip_key() {
		return 'soko_lfip_' . md5( self::ip() );
	}

	/** Five wrong passwords for a name from one network, or twenty in all, and sign-in pauses for 15 minutes. */
	public static function check_lock( $user, $login, $password ) {
		if ( '' === (string) $login ) {
			return $user;
		}
		if ( (int) get_transient( self::key( $login ) ) >= self::MAX_TRIES || (int) get_transient( self::ip_key() ) >= 4 * self::MAX_TRIES || (int) get_transient( self::name_key( $login ) ) >= 2 * self::MAX_TRIES ) {
			return new WP_Error( 'soko_locked_out', 'Too many wrong attempts. Sign-in is paused for 15 minutes. If you have forgotten your password, ask the owner to reset it.' );
		}
		return $user;
	}

	public static function count_fail( $login ) {
		$k = self::key( $login );
		set_transient( $k, (int) get_transient( $k ) + 1, self::WINDOW );
		$i = self::ip_key();
		set_transient( $i, (int) get_transient( $i ) + 1, self::WINDOW );
		$n = self::name_key( $login );
		set_transient( $n, (int) get_transient( $n ) + 1, self::WINDOW );
	}

	/** A wrong sign-in never says whether the name exists. */
	public static function vague_error( $error ) {
		global $errors;
		if ( is_wp_error( $errors ) && array_intersect( $errors->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return '<strong>Error:</strong> The username or password is not correct.';
		}
		return $error;
	}

	public static function clear( $login ) {
		delete_transient( self::key( $login ) );
		delete_transient( self::name_key( $login ) );
	}

	/** Staff user names are not listed to the public. */
	public static function hide_users( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) || 0 === strpos( $route, '/wp/v2/media' ) ) { // staff names and the file library stay private
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	public static function headers() {
		if ( headers_sent() ) {
			return;
		}
		header_remove( 'X-Powered-By' ); // the PHP version is not advertised
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( "Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'" );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: camera=(self), microphone=(), geolocation=(self)' );
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000' );
		}
	}

	/** WordPress core restores readme.html on each update; it shows the version, so remove it again. */
	public static function drop_readme() {
		foreach ( array( 'readme.html', 'license.txt' ) as $n ) {
			$f = ABSPATH . $n;
			if ( file_exists( $f ) && is_writable( $f ) ) {
				@unlink( $f ); // phpcs:ignore
			}
		}
	}

	/** The public API list (every route the system has) is shown to signed-in staff only. */
	public static function quiet_index( $response ) {
		if ( is_user_logged_in() || ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			unset( $data['routes'], $data['endpoints'] );
			$response->set_data( $data );
		}
		return $response;
	}

	/** Files people upload can never run as code: scripts are refused in the uploads folder. */
	public static function lock_uploads() {
		if ( get_option( 'soko_uploads_locked' ) ) {
			return;
		}
		$up = wp_upload_dir();
		foreach ( array( $up['basedir'], trailingslashit( $up['basedir'] ) . 'soko-receipts' ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$f   = trailingslashit( $dir ) . '.htaccess';
			$cur = file_exists( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore
			if ( false === strpos( $cur, 'soko-noexec' ) ) {
				$rule = "\n# soko-noexec\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|pl|py|cgi|sh)$\">\nRequire all denied\n</FilesMatch>\n";
				file_put_contents( $f, $cur . $rule ); // phpcs:ignore
			}
		}
		update_option( 'soko_uploads_locked', 1, false );
	}

	/** Staff passwords: at least 10 characters, mixing letters with numbers or symbols. */
	public static function weak_password( $pw ) {
		$pw = (string) $pw;
		if ( strlen( $pw ) < 10 ) {
			return 'Use at least 10 characters for the password.';
		}
		if ( ! preg_match( '/[A-Za-z]/', $pw ) || ! preg_match( '/[^A-Za-z]/', $pw ) ) {
			return 'Mix letters with numbers or symbols in the password.';
		}
		if ( preg_match( '/^(password|dynamic|dss|admin|qwerty|12345)/i', $pw ) ) {
			return 'Choose a password that is harder to guess.';
		}
		return '';
	}

	/** Uploaded documents (licences, certificates) are not reachable by guessing ?attachment_id= numbers. */
	public static function no_attachment_pages() {
		if ( is_user_logged_in() || ! ( is_attachment() || ! empty( $_GET['attachment_id'] ) ) ) { // phpcs:ignore
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		$t = get_404_template();
		if ( $t ) {
			include $t;
		} else {
			echo 'Not found.';
		}
		exit;
	}
}
