<?php
/**
 * Careers: open roles shown on the website's Careers page, and the applications that come in,
 * handled in the Desk (Careers) instead of an email inbox. CVs are stored outside the media library
 * and only open for people with Careers access.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Careers {

	const STAGES = array( 'New', 'Shortlisted', 'Interview', 'Offered', 'Hired', 'Not selected' );
	const TYPES  = array( 'Full time', 'Part time', 'Contract', 'Internship', 'Casual' );

	public static function routes( $ns ) {
		$can = function () {
			return soko_can( 'soko_careers' );
		};
		register_rest_route( $ns, '/careers', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'all' ), 'permission_callback' => $can ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'add' ), 'permission_callback' => $can ),
		) );
		register_rest_route( $ns, '/careers/roles', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_roles' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/careers/(?P<id>\d+)', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => $can ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'remove' ), 'permission_callback' => $can ),
		) );
		register_rest_route( $ns, '/careers/(?P<id>\d+)/cv', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'cv' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/store/careers', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apply' ), 'permission_callback' => '__return_true' ) );
	}

	private static function t() {
		return soko_t( 'applicants' );
	}

	/** Open roles as the office saved them. */
	public static function roles( $open_only = false ) {
		$r = get_option( 'soko_careers_roles', array() );
		$r = is_array( $r ) ? array_values( $r ) : array();
		if ( $open_only ) {
			$r = array_values( array_filter( $r, function ( $x ) {
				return ! empty( $x['open'] ) && ( empty( $x['closes'] ) || $x['closes'] >= soko_today() );
			} ) );
		}
		return $r;
	}

	private static function out( $r ) {
		$r['id']     = (int) $r['id'];
		$r['has_cv'] = '' !== (string) $r['cv'];
		unset( $r['cv'] );
		return $r;
	}

	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY id DESC LIMIT 1000', ARRAY_A ); // phpcs:ignore
		return array( 'applicants' => array_map( array( __CLASS__, 'out' ), $rows ), 'stages' => self::STAGES, 'types' => self::TYPES, 'roles' => self::roles() );
	}

	public static function save_roles( $req ) {
		$b   = (array) $req->get_json_params();
		$out = array();
		foreach ( (array) ( isset( $b['roles'] ) ? $b['roles'] : array() ) as $x ) {
			$title = sanitize_text_field( mb_substr( (string) ( isset( $x['title'] ) ? $x['title'] : '' ), 0, 120 ) );
			if ( '' === $title ) {
				continue;
			}
			$closes = isset( $x['closes'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $x['closes'] ) ? $x['closes'] : '';
			$out[]  = array(
				'id'       => ! empty( $x['id'] ) ? sanitize_key( $x['id'] ) : substr( md5( $title . microtime() ), 0, 8 ),
				'title'    => $title,
				'type'     => in_array( isset( $x['type'] ) ? $x['type'] : '', self::TYPES, true ) ? $x['type'] : 'Full time',
				'location' => sanitize_text_field( mb_substr( (string) ( isset( $x['location'] ) ? $x['location'] : '' ), 0, 120 ) ),
				'summary'  => sanitize_textarea_field( mb_substr( (string) ( isset( $x['summary'] ) ? $x['summary'] : '' ), 0, 600 ) ),
				'needs'    => sanitize_textarea_field( mb_substr( (string) ( isset( $x['needs'] ) ? $x['needs'] : '' ), 0, 1200 ) ),
				'closes'   => $closes,
				'open'     => empty( $x['open'] ) ? 0 : 1,
			);
		}
		update_option( 'soko_careers_roles', $out, false );
		soko_log( 'Careers: updated open roles', 'careers', '' );
		return array( 'roles' => $out, 'message' => 'Saved. Open roles show on the Careers page.' );
	}

	/**
	 * One application. $public: from the website form. $file: the uploaded CV ($_FILES entry) or null.
	 */
	public static function create( $b, $public, $file = null ) {
		global $wpdb;
		$who = $public ? 'your' : 'their';
		if ( ! preg_match( '/\p{L}.*\p{L}/u', (string) ( isset( $b['name'] ) ? $b['name'] : '' ) ) || strlen( soko_phone( isset( $b['phone'] ) ? $b['phone'] : '' ) ) !== 12 ) {
			return new WP_Error( 'soko', $public ? 'Please enter your name and a valid phone number.' : 'Enter their name and a valid phone number.', array( 'status' => 400 ) );
		}
		if ( ! empty( $b['email'] ) && ! is_email( $b['email'] ) ) {
			return new WP_Error( 'soko', 'Please check the email address, for example name@gmail.com.', array( 'status' => 400 ) );
		}
		if ( '' === trim( (string) ( isset( $b['role'] ) ? $b['role'] : '' ) ) ) {
			return new WP_Error( 'soko', $public ? 'Please choose the role you are applying for.' : 'Choose the role.', array( 'status' => 400 ) );
		}
		if ( empty( $b['adult'] ) ) {
			return new WP_Error( 'soko', $public ? 'Applicants must be 18 or over. Please confirm your age.' : 'Applicants must be 18 or over. Confirm they are.', array( 'status' => 400 ) );
		}
		if ( empty( $b['consent'] ) ) {
			return new WP_Error( 'soko', $public ? 'Please tick the box to let us keep your details for this application.' : 'Confirm they agreed to us keeping their details for this application.', array( 'status' => 400 ) );
		}
		$cv = '';
		if ( $file && ! empty( $file['tmp_name'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
			$cv = self::store_cv( $file );
			if ( is_wp_error( $cv ) ) {
				return $cv;
			}
		}
		$phone = soko_phone( $b['phone'] );
		$role  = sanitize_text_field( mb_substr( (string) $b['role'], 0, 160 ) );
		$dup   = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, stage FROM ' . self::t() . " WHERE phone = %s AND role = %s AND stage IN ('New','Shortlisted','Interview','Offered') LIMIT 1", $phone, $role ), ARRAY_A ); // phpcs:ignore
		if ( $dup ) {
			if ( $public ) {
				if ( $cv ) {
					$wpdb->update( self::t(), array( 'cv' => $cv, 'updated' => soko_now() ), array( 'id' => (int) $dup['id'] ) );
				}
				return (int) $dup['id'];
			}
			return new WP_Error( 'soko', $dup['name'] . ' already has an open application for this role (' . $dup['stage'] . '). Open their record instead.', array( 'status' => 409 ) );
		}
		$wpdb->insert(
			self::t(),
			array(
				'role'       => $role,
				'name'       => sanitize_text_field( mb_substr( $b['name'], 0, 120 ) ),
				'phone'      => $phone,
				'email'      => sanitize_email( isset( $b['email'] ) ? $b['email'] : '' ),
				'location'   => sanitize_text_field( mb_substr( (string) ( isset( $b['location'] ) ? $b['location'] : '' ), 0, 120 ) ),
				'training'   => sanitize_text_field( mb_substr( (string) ( isset( $b['training'] ) ? $b['training'] : '' ), 0, 190 ) ),
				'experience' => sanitize_text_field( mb_substr( (string) ( isset( $b['experience'] ) ? $b['experience'] : '' ), 0, 60 ) ),
				'licence'    => sanitize_text_field( mb_substr( (string) ( isset( $b['licence'] ) ? $b['licence'] : '' ), 0, 80 ) ),
				'about'      => sanitize_textarea_field( mb_substr( (string) ( isset( $b['about'] ) ? $b['about'] : '' ), 0, 1500 ) ),
				'cv'         => $cv,
				'stage'      => 'New',
				'consent'    => soko_now(),
				'created'    => soko_now(),
				'updated'    => soko_now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $public ) {
			Soko_Cron::notify( 'New job application: ' . $role, sprintf( "%s (%s) applied for %s.\nTraining: %s\nExperience: %s\nEPRA licence: %s\nCV attached: %s\n\nOpen Dynamic Desk → Careers to read it and move it along.", sanitize_text_field( $b['name'] ), soko_phone_display( $phone ), $role, sanitize_text_field( isset( $b['training'] ) ? $b['training'] : '' ), sanitize_text_field( isset( $b['experience'] ) ? $b['experience'] : '' ), sanitize_text_field( isset( $b['licence'] ) ? $b['licence'] : '' ), $cv ? 'yes, in the Desk' : 'no' ) );
			if ( ! empty( $b['email'] ) && is_email( $b['email'] ) ) {
				soko_mail( sanitize_email( $b['email'] ), 'Your application · ' . soko_setting( 'business' ), sprintf( "Hello %s,\n\nThank you for applying for the %s role. We have your application and will call you on %s if you are shortlisted.\n\n%s\n%s", sanitize_text_field( strtok( $b['name'], ' ' ) ), $role, soko_phone_display( $phone ), soko_setting( 'business' ), soko_setting( 'phone' ) ) );
			}
		} else {
			soko_log( 'Careers: added ' . sanitize_text_field( $b['name'] ) . ' for ' . $role, 'careers', $id );
		}
		return $id;
	}

	/** Keep a CV out of the media library, under a name nobody can guess, behind a folder that refuses direct access. */
	private static function store_cv( $file ) {
		$ok = array( 'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' );
		if ( (int) $file['error'] !== UPLOAD_ERR_OK ) {
			return new WP_Error( 'soko', 'The CV did not upload. Please try again, or send the application without it.', array( 'status' => 400 ) );
		}
		if ( (int) $file['size'] > 5 * MB_IN_BYTES ) {
			return new WP_Error( 'soko', 'The CV is larger than 5 MB. Please send a smaller file (a PDF or a photo of each page).', array( 'status' => 400 ) );
		}
		$chk = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $ok );
		if ( empty( $chk['ext'] ) || ! isset( $ok[ $chk['ext'] ] ) ) {
			return new WP_Error( 'soko', 'Please send the CV as a PDF, Word document or photo (JPG or PNG).', array( 'status' => 400 ) );
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'soko-careers';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore
		}
		$name = wp_generate_password( 32, false ) . '.' . $chk['ext'];
		if ( ! @move_uploaded_file( $file['tmp_name'], $dir . '/' . $name ) && ! @rename( $file['tmp_name'], $dir . '/' . $name ) ) { // phpcs:ignore
			return new WP_Error( 'soko', 'The CV could not be saved. Please try again.', array( 'status' => 500 ) );
		}
		return $name;
	}

	/** Website form: fields plus an optional CV, sent as multipart. */
	public static function apply( $req ) {
		$t = Soko_API::throttle( 'careers', 8 );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$b = $req->get_body_params();
		if ( ! $b ) {
			$b = (array) $req->get_json_params();
		}
		if ( ! empty( $b['website'] ) ) {
			return array( 'ok' => true );
		}
		$files = $req->get_file_params();
		$r     = self::create( $b, true, isset( $files['cv'] ) ? $files['cv'] : null );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'ok' => true );
	}

	/** The office adds someone who applied in person or by phone. */
	public static function add( $req ) {
		global $wpdb;
		$id = self::create( (array) $req->get_json_params(), false );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return self::out( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore
	}

	public static function save( $req ) {
		global $wpdb;
		$id  = (int) $req['id'];
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return new WP_Error( 'soko', 'Application not found.', array( 'status' => 404 ) );
		}
		$b  = (array) $req->get_json_params();
		$up = array( 'updated' => soko_now() );
		if ( isset( $b['stage'] ) ) {
			if ( ! in_array( $b['stage'], self::STAGES, true ) ) {
				return new WP_Error( 'soko', 'Choose a stage from the list.', array( 'status' => 400 ) );
			}
			$up['stage'] = $b['stage'];
		}
		if ( isset( $b['interview'] ) ) {
			$up['interview'] = preg_match( '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', (string) $b['interview'] ) ? str_replace( 'T', ' ', $b['interview'] ) . ( strlen( $b['interview'] ) === 10 ? ' 09:00' : '' ) . ':00' : null;
		}
		foreach ( array( 'notes' => 3000, 'role' => 160, 'location' => 120, 'training' => 190, 'experience' => 60, 'licence' => 80 ) as $k => $len ) {
			if ( isset( $b[ $k ] ) ) {
				$up[ $k ] = 'notes' === $k ? sanitize_textarea_field( mb_substr( (string) $b[ $k ], 0, $len ) ) : sanitize_text_field( mb_substr( (string) $b[ $k ], 0, $len ) );
			}
		}
		if ( isset( $b['rating'] ) ) {
			$up['rating'] = max( 0, min( 5, (int) $b['rating'] ) );
		}
		$wpdb->update( self::t(), $up, array( 'id' => $id ) );
		if ( isset( $up['stage'] ) && $up['stage'] !== $row['stage'] ) {
			soko_log( 'Careers: ' . $row['name'] . ' moved to ' . $up['stage'], 'careers', $id );
		}
		return self::out( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore
	}

	private static function cv_path( $name ) {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . 'soko-careers/' . basename( (string) $name );
	}

	public static function remove( $req ) {
		global $wpdb;
		$id  = (int) $req['id'];
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT name, cv FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( $row && $row['cv'] && file_exists( self::cv_path( $row['cv'] ) ) ) {
			wp_delete_file( self::cv_path( $row['cv'] ) );
		}
		$wpdb->delete( self::t(), array( 'id' => $id ) );
		if ( $row ) {
			soko_log( 'Careers: deleted the application of ' . $row['name'], 'careers', $id );
		}
		return array( 'ok' => true );
	}

	/** Stream a CV to someone with Careers access. */
	public static function cv( $req ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT name, cv FROM ' . self::t() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $row || ! $row['cv'] || ! file_exists( self::cv_path( $row['cv'] ) ) ) {
			return new WP_Error( 'soko', 'No CV on this application.', array( 'status' => 404 ) );
		}
		$f    = self::cv_path( $row['cv'] );
		$ext  = strtolower( pathinfo( $f, PATHINFO_EXTENSION ) );
		$mime = array( 'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' );
		nocache_headers();
		header( 'Content-Type: ' . ( isset( $mime[ $ext ] ) ? $mime[ $ext ] : 'application/octet-stream' ) );
		header( 'Content-Disposition: inline; filename="CV - ' . sanitize_file_name( $row['name'] ) . '.' . $ext . '"' );
		header( 'Content-Length: ' . filesize( $f ) );
		readfile( $f ); // phpcs:ignore
		exit;
	}

	/** Applications that did not go ahead are removed after 12 months, with their CVs (as the form promises). */
	public static function tidy() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', strtotime( soko_now() . ' -12 months' ) );
		$old = $wpdb->get_results( $wpdb->prepare( 'SELECT id, cv FROM ' . self::t() . " WHERE stage IN ('Not selected','New') AND updated < %s", $cut ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $old as $r ) {
			if ( $r['cv'] && file_exists( self::cv_path( $r['cv'] ) ) ) {
				wp_delete_file( self::cv_path( $r['cv'] ) );
			}
			$wpdb->delete( self::t(), array( 'id' => (int) $r['id'] ) );
		}
	}
}
