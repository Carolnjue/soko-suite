<?php
/**
 * Companion apps: installs and switches on the separate tools that run alongside the Desk
 * (Opportunity Radar, Design, Forge, Code), each from its own GitHub repository.
 * Each tool then keeps itself up to date.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Companions {

	const OWNER = 'Carolnjue';
	const APPS  = array( 'dss-radar', 'pentarch-design', 'pentarch-forge', 'pentarch-code' );
	const HOOK  = 'soko_companions_install';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'maybe' ), 30 );
		add_action( 'init', array( __CLASS__, 'canonical_host' ), 0 );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'wp_sitemaps_add_provider', function ( $p, $name ) { return 'users' === $name ? false : $p; }, 10, 2 );
		add_action( 'template_redirect', function () {
			if ( is_author() || isset( $_GET['author'] ) ) {
				wp_safe_redirect( home_url( '/' ), 301 );
				exit;
			}
		}, 1 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source' ), 9, 4 );
	}

	/** Send www. visitors to the site's main address (one address for search engines and links). */
	public static function canonical_host() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || empty( $_SERVER['HTTP_HOST'] ) ) {
			return;
		}
		$host = strtolower( (string) $_SERVER['HTTP_HOST'] );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		/* The preview copy of the site now forwards visitors to the live address (admin stays reachable). */
		if ( 'dss.pentarchcommunications.com' === $host && ! preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-cron\.php)#', $uri ) && ! is_user_logged_in() ) {
			wp_redirect( 'https://dynamicsmartsystems.com' . $uri, 301 );
			exit;
		}
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( 0 === strpos( $host, 'www.' ) && substr( $host, 4 ) === $home ) {
			wp_redirect( 'https://' . $home . $uri, 301 );
			exit;
		}
	}

	private static function file( $slug ) {
		return $slug . '/' . $slug . '.php';
	}

	private static function missing() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( self::APPS as $slug ) {
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . self::file( $slug ) ) || ! is_plugin_active( self::file( $slug ) ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/** Check at most every 10 minutes; hand the work to a background event so no visitor waits. */
	public static function maybe() {
		if ( get_transient( 'soko_companions_checked' ) ) {
			return;
		}
		set_transient( 'soko_companions_checked', 1, 10 * MINUTE_IN_SECONDS );
		if ( self::missing() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	public static function run() {
		$todo = self::missing();
		if ( ! $todo ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		foreach ( $todo as $slug ) {
			$file = self::file( $slug );
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				$head = Soko_Updater::token() ? wp_remote_get( 'https://api.github.com/repos/' . self::OWNER . '/' . $slug, array( 'timeout' => 12 ) ) : wp_remote_get( 'https://raw.githubusercontent.com/' . self::OWNER . '/' . $slug . '/main/' . $slug . '.php', array( 'timeout' => 12 ) );
				if ( is_wp_error( $head ) || 200 !== wp_remote_retrieve_response_code( $head ) ) {
					continue; // repository not published yet; try again later
				}
				$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
				$upgrader->install( Soko_Updater::zip( self::OWNER . '/' . $slug ), array( 'overwrite_package' => true ) );
			}
			if ( file_exists( WP_PLUGIN_DIR . '/' . $file ) && ! is_plugin_active( $file ) ) {
				activate_plugin( $file );
			}
		}
	}

	/** Pull the latest of every installed companion right now (used by "Update now" in the Desk). */
	public static function refresh() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$done = array();
		foreach ( self::APPS as $slug ) {
			$file = self::file( $slug );
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				continue;
			}
			$active   = is_plugin_active( $file );
			$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
			$upgrader->install( Soko_Updater::zip( self::OWNER . '/' . $slug ), array( 'overwrite_package' => true ) );
			if ( $active && ! is_plugin_active( $file ) ) {
				activate_plugin( $file );
			}
			$data   = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
			$done[] = $slug . ' ' . $data['Version'];
		}
		return $done;
	}

	/** GitHub zips unpack to "<repo>-main"; rename to the plugin's own folder. */
	public static function fix_source( $source, $remote_source, $upgrader, $extra = array() ) {
		global $wp_filesystem;
		$base = basename( untrailingslashit( $source ) );
		foreach ( self::APPS as $slug ) {
			if ( $wp_filesystem && preg_match( '/^(' . preg_quote( self::OWNER, '/' ) . '-)?' . preg_quote( $slug, '/' ) . '-(main|[0-9a-f]{7,40})$/i', $base ) ) { // public zip, or API zipball when the repository is private
				$target = trailingslashit( $remote_source ) . $slug . '/';
				if ( $wp_filesystem->move( $source, $target, true ) ) {
					return $target;
				}
				return new WP_Error( 'soko_companion_rename', 'Could not prepare ' . $slug . '.' );
			}
		}
		return $source;
	}
}
