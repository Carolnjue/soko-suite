<?php
/**
 * Hands-on technical training: applications, the trainee board, jobs attended and certificates.
 * Kept apart from sales leads: only roles with Training see applicants' details.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Training {

	const STAGES = array( 'Applied', 'Accepted', 'In training', 'Completed', 'Not taken' );

	public static function routes( $ns ) {
		$can = function () {
			return soko_can( 'soko_training' );
		};
		register_rest_route( $ns, '/training', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'all' ), 'permission_callback' => $can ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'add' ), 'permission_callback' => $can ),
		) );
		register_rest_route( $ns, '/training/(?P<id>\d+)', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => $can ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'remove' ), 'permission_callback' => $can ),
		) );
		register_rest_route( $ns, '/training/(?P<id>\d+)/certificate', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'certificate' ), 'permission_callback' => $can ) );
		// Technicians see who is with them on their own jobs (names only) and tick attendance.
		register_rest_route( $ns, '/jobs/(?P<id>\d+)/trainees', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'on_job' ), 'permission_callback' => array( __CLASS__, 'job_ok' ) ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'attend' ), 'permission_callback' => array( __CLASS__, 'job_ok' ) ),
		) );
	}

	private static function t() {
		return soko_t( 'trainees' );
	}

	/** Jobs on a trainee's record with their current title and date (jobs can be renamed or rescheduled). */
	private static function live( $jobs ) {
		global $wpdb;
		$jobs = (array) $jobs;
		$ids  = array_filter( array_map( function ( $j ) { return (int) ( isset( $j['job_id'] ) ? $j['job_id'] : 0 ); }, $jobs ) );
		if ( ! $ids ) {
			return $jobs;
		}
		$now = $wpdb->get_results( 'SELECT id, title, date FROM ' . soko_t( 'jobs' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')', OBJECT_K ); // phpcs:ignore
		foreach ( $jobs as $k => $j ) {
			$id = (int) $j['job_id'];
			if ( isset( $now[ $id ] ) ) {
				$jobs[ $k ]['title'] = $now[ $id ]->title;
				$jobs[ $k ]['date']  = $now[ $id ]->date;
			}
		}
		return $jobs;
	}

	private static function out( $r ) {
		$r['id']   = (int) $r['id'];
		$r['jobs'] = array_values( self::live( soko_json( $r['jobs'] ) ) );
		$r['cert_ready'] = 'Completed' === $r['stage'] ? self::short( $r ) : '';
		return $r;
	}

	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore
		$jobs = $wpdb->get_results( 'SELECT id, title, date, stage FROM ' . soko_t( 'jobs' ) . ' ORDER BY id DESC LIMIT 200', ARRAY_A ); // phpcs:ignore
		return array( 'trainees' => array_map( array( __CLASS__, 'out' ), $rows ), 'stages' => self::STAGES, 'jobs' => $jobs );
	}

	/**
	 * One application: from the website form ($public) or typed in by the office for someone who phoned or walked in.
	 */
	public static function create( $b, $public = false ) {
		global $wpdb;
		$who = $public ? 'your' : 'their';
		if ( ! preg_match( '/\p{L}.*\p{L}/u', (string) ( isset( $b['name'] ) ? $b['name'] : '' ) ) || strlen( soko_phone( isset( $b['phone'] ) ? $b['phone'] : '' ) ) !== 12 ) {
			return new WP_Error( 'soko', $public ? 'Please enter your name and a valid phone number.' : 'Enter their name and a valid phone number.', array( 'status' => 400 ) );
		}
		if ( ! empty( $b['email'] ) && ! is_email( $b['email'] ) ) {
			return new WP_Error( 'soko', 'Please check the email address, for example name@gmail.com.', array( 'status' => 400 ) );
		}
		if ( empty( $b['adult'] ) ) {
			return new WP_Error( 'soko', $public ? 'The training is for people aged 18 and over. Please confirm your age.' : 'The training is for people aged 18 and over. Confirm they are 18 or over.', array( 'status' => 400 ) );
		}
		if ( empty( $b['consent'] ) ) {
			return new WP_Error( 'soko', $public ? 'Please tick the box to let us keep your details for this application.' : 'Confirm they agreed to us keeping their details for this application.', array( 'status' => 400 ) );
		}
		if ( '' === trim( (string) ( isset( $b['school'] ) ? $b['school'] : '' ) ) ) {
			return new WP_Error( 'soko', 'Please enter ' . $who . ' school or college.', array( 'status' => 400 ) );
		}
		if ( ! isset( $b['interest'] ) || ! in_array( $b['interest'], array( 'Solar', 'IT', 'Both' ), true ) ) {
			return new WP_Error( 'soko', $public ? 'Please choose solar, IT or both.' : 'Choose what they are interested in: solar, IT or both.', array( 'status' => 400 ) );
		}
		$int = $b['interest'];
		$dup = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, stage FROM ' . self::t() . " WHERE phone = %s AND stage IN ('Applied','Accepted','In training') LIMIT 1", soko_phone( $b['phone'] ) ), ARRAY_A ); // phpcs:ignore
		if ( $dup ) {
			if ( $public ) {
				return (int) $dup['id']; // already applied: the office has them; no second record
			}
			return new WP_Error( 'soko', $dup['name'] . ' already has an open application on this phone number (' . $dup['stage'] . '). Open their record instead.', array( 'status' => 409 ) );
		}
		$wpdb->insert(
			self::t(),
			array(
				'name'       => sanitize_text_field( mb_substr( $b['name'], 0, 120 ) ),
				'phone'      => soko_phone( $b['phone'] ),
				'email'      => sanitize_email( isset( $b['email'] ) ? $b['email'] : '' ),
				'school'     => sanitize_text_field( mb_substr( (string) $b['school'], 0, 160 ) ),
				'course'     => sanitize_text_field( mb_substr( (string) ( isset( $b['course'] ) ? $b['course'] : '' ), 0, 160 ) ),
				'interest'   => $int,
				'start_when' => sanitize_text_field( mb_substr( (string) ( isset( $b['start'] ) ? $b['start'] : '' ), 0, 60 ) ),
				'stage'      => 'Applied',
				'consent'    => soko_now(),
				'created'    => ! $public && ! empty( $b['applied'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $b['applied'] ) && $b['applied'] <= soko_today() ? $b['applied'] . ' 09:00:00' : soko_now(),
				'updated'    => soko_now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $public ) {
			Soko_Cron::notify( 'New training application from ' . sanitize_text_field( $b['name'] ), sprintf( "%s (%s) applied for the hands-on technical training.\nSchool or college: %s\nCourse: %s\nInterest: %s\n\nOpen Dynamic Desk → Training.", sanitize_text_field( $b['name'] ), soko_phone_display( soko_phone( $b['phone'] ) ), sanitize_text_field( $b['school'] ), sanitize_text_field( isset( $b['course'] ) ? $b['course'] : '' ), $int ) );
		} else {
			soko_log( 'Training: added ' . sanitize_text_field( $b['name'] ), 'training', $id );
		}
		if ( ! empty( $b['email'] ) && is_email( $b['email'] ) ) {
			soko_mail( sanitize_email( $b['email'] ), 'Your training application · ' . soko_setting( 'business' ), sprintf( "Hello %s,\n\nThank you for applying for our hands-on technical training. We will contact you on %s about the next intake.\n\n%s\n%s", sanitize_text_field( strtok( $b['name'], ' ' ) ), soko_phone_display( soko_phone( $b['phone'] ) ), soko_setting( 'business' ), soko_setting( 'phone' ) ) );
		}
		return $id;
	}

	/** The office adds someone who applied by phone or in person. */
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
		$cur = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $cur ) {
			return new WP_Error( 'soko', 'Not found.', array( 'status' => 404 ) );
		}
		$b   = $req->get_json_params();
		$row = array( 'updated' => soko_now() );
		if ( $cur['cert_no'] && ( ( isset( $b['stage'] ) && 'Completed' !== $b['stage'] ) || ( isset( $b['started'] ) && $b['started'] !== $cur['started'] ) || ( isset( $b['finished'] ) && $b['finished'] !== $cur['finished'] ) ) ) {
			return new WP_Error( 'soko', 'Certificate ' . $cur['cert_no'] . ' has been issued, so the stage and dates are fixed. You can still add notes.', array( 'status' => 400 ) );
		}
		if ( isset( $b['stage'] ) ) {
			if ( ! in_array( $b['stage'], self::STAGES, true ) ) {
				return new WP_Error( 'soko', 'Choose one of the stages.', array( 'status' => 400 ) );
			}
			if ( in_array( $b['stage'], array( 'Applied', 'Accepted', 'In training' ), true ) && ! in_array( $cur['stage'], array( 'Applied', 'Accepted', 'In training' ), true ) ) {
				$dp = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . self::t() . " WHERE phone = %s AND id <> %d AND stage IN ('Applied','Accepted','In training') LIMIT 1", $cur['phone'], $id ) ); // phpcs:ignore
				if ( $dp ) {
					return new WP_Error( 'soko', 'There is already an open application on this phone number (' . $dp . '). Use that record.', array( 'status' => 409 ) );
				}
			}
			$row['stage'] = $b['stage'];
			if ( 'Completed' === $b['stage'] && ! $cur['started'] && empty( $b['started'] ) ) {
				return new WP_Error( 'soko', 'Move them to In training first, or enter the date they started.', array( 'status' => 400 ) );
			}
			if ( 'In training' === $b['stage'] && ! $cur['started'] ) {
				$row['started'] = soko_today();
			}
			if ( 'Completed' === $b['stage'] && ! $cur['finished'] ) {
				$row['finished'] = soko_today();
			}
		}
		foreach ( array( 'started', 'finished' ) as $dk ) {
			if ( isset( $b[ $dk ] ) && '' !== $b[ $dk ] ) {
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $b[ $dk ] ) ) {
					return new WP_Error( 'soko', 'Pick a valid date.', array( 'status' => 400 ) );
				}
				if ( $b[ $dk ] > soko_today() ) {
					return new WP_Error( 'soko', 'started' === $dk ? 'The start date cannot be in the future. Move them to In training on the day they start.' : 'The finish date cannot be in the future.', array( 'status' => 400 ) );
				}
				$row[ $dk ] = $b[ $dk ];
			}
		}
		$st = isset( $row['started'] ) ? $row['started'] : $cur['started'];
		$fi = isset( $row['finished'] ) ? $row['finished'] : $cur['finished'];
		if ( isset( $row['started'] ) || isset( $row['finished'] ) ) {
			foreach ( self::live( soko_json( $cur['jobs'] ) ) as $j ) {
				$jd = substr( (string) ( isset( $j['date'] ) ? $j['date'] : '' ), 0, 10 );
				if ( $jd && ( ( $st && $jd < $st ) || ( $fi && $jd > $fi ) ) ) {
					return new WP_Error( 'soko', '"' . $j['title'] . '" (' . $jd . ') would fall outside these dates. Remove it from their jobs first, or check the dates.', array( 'status' => 400 ) );
				}
			}
		}
		if ( $st && $fi && $fi < $st ) {
			return new WP_Error( 'soko', 'The finish date cannot be before the start date.', array( 'status' => 400 ) );
		}
		$det = array_intersect( array( 'name', 'phone', 'email', 'school', 'course', 'interest', 'start_when' ), array_keys( (array) $b ) );
		if ( $det && $cur['cert_no'] ) {
			foreach ( $det as $k ) {
				if ( (string) $b[ $k ] !== (string) $cur[ $k ] && ! ( 'phone' === $k && soko_phone( $b[ $k ] ) === $cur['phone'] ) ) {
					return new WP_Error( 'soko', 'Certificate ' . $cur['cert_no'] . ' has been issued in this name, so the details are fixed.', array( 'status' => 400 ) );
				}
			}
			$det = array();
		}
		foreach ( $det as $k ) {
			$v = trim( (string) $b[ $k ] );
			if ( 'name' === $k && ! preg_match( '/\p{L}.*\p{L}/u', $v ) ) {
				return new WP_Error( 'soko', 'Enter their full name.', array( 'status' => 400 ) );
			}
			if ( 'phone' === $k ) {
				if ( strlen( soko_phone( $v ) ) !== 12 ) {
					return new WP_Error( 'soko', 'Enter a valid phone number.', array( 'status' => 400 ) );
				}
				$v = soko_phone( $v );
				if ( $v !== $cur['phone'] ) {
					$dp = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . self::t() . " WHERE phone = %s AND id <> %d AND stage IN ('Applied','Accepted','In training') LIMIT 1", $v, $id ) ); // phpcs:ignore
					if ( $dp ) {
						return new WP_Error( 'soko', $dp . ' already has an open application on this phone number.', array( 'status' => 409 ) );
					}
				}
			} elseif ( 'email' === $k ) {
				if ( '' !== $v && ! is_email( $v ) ) {
					return new WP_Error( 'soko', 'Check the email address.', array( 'status' => 400 ) );
				}
				$v = sanitize_email( $v );
			} elseif ( 'interest' === $k ) {
				if ( ! in_array( $v, array( 'Solar', 'IT', 'Both' ), true ) ) {
					return new WP_Error( 'soko', 'Choose solar, IT or both.', array( 'status' => 400 ) );
				}
			} elseif ( 'school' === $k && '' === $v ) {
				return new WP_Error( 'soko', 'Enter their school or college.', array( 'status' => 400 ) );
			} else {
				$v = sanitize_text_field( mb_substr( $v, 0, 'name' === $k ? 120 : 160 ) );
			}
			$row[ $k ] = $v;
		}
		if ( isset( $b['notes'] ) ) {
			$row['notes'] = sanitize_textarea_field( mb_substr( (string) $b['notes'], 0, 4000 ) );
		}
		if ( isset( $b['quote'] ) ) {
			$row['quote'] = sanitize_textarea_field( mb_substr( (string) $b['quote'], 0, 400 ) );
		}
		if ( isset( $b['quote_ok'] ) ) {
			$row['quote_ok'] = (int) ! empty( $b['quote_ok'] ); // only with the trainee's agreement
		}
		if ( $cur['cert_no'] && ( isset( $b['add_job'] ) || isset( $b['remove_job'] ) ) ) {
			return new WP_Error( 'soko', 'Certificate ' . $cur['cert_no'] . ' has been issued, so the jobs attended are fixed.', array( 'status' => 400 ) );
		}
		if ( isset( $b['add_job'] ) ) {
			$jid = (int) $b['add_job'];
			$job = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, date FROM ' . soko_t( 'jobs' ) . ' WHERE id = %d', $jid ), ARRAY_A ); // phpcs:ignore
			if ( ! $job ) {
				return new WP_Error( 'soko', 'Choose a job.', array( 'status' => 400 ) );
			}
			$jd = substr( (string) $job['date'], 0, 10 );
			if ( $jd && ( ( $cur['started'] && $jd < $cur['started'] ) || ( $cur['finished'] && $jd > $cur['finished'] ) ) ) {
				return new WP_Error( 'soko', 'That job is outside their training dates.', array( 'status' => 400 ) );
			}
			$jobs = (array) soko_json( $cur['jobs'] );
			if ( ! isset( $jobs[ 'j' . $jid ] ) ) {
				$jobs[ 'j' . $jid ] = array( 'job_id' => $jid, 'title' => $job['title'], 'date' => $job['date'], 'attended' => 0 );
			}
			$row['jobs'] = wp_json_encode( $jobs );
		}
		if ( isset( $b['remove_job'] ) ) {
			$jobs = (array) soko_json( isset( $row['jobs'] ) ? $row['jobs'] : $cur['jobs'] );
			unset( $jobs[ 'j' . (int) $b['remove_job'] ] );
			$row['jobs'] = wp_json_encode( $jobs );
		}
		$wpdb->update( self::t(), $row, array( 'id' => $id ) );
		soko_log( 'Training: updated ' . $cur['name'], 'training', $id );
		return self::out( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore
	}

	/** Why a certificate cannot be issued yet, or '' when it can: the record must show the full three months. */
	public static function short( $r ) {
		if ( empty( $r['started'] ) || empty( $r['finished'] ) ) {
			return 'Enter the start and finish dates before issuing the certificate.';
		}
		if ( $r['finished'] > soko_today() ) {
			return 'The certificate can be issued on or after the finish date.';
		}
		$days = ( strtotime( $r['finished'] ) - strtotime( $r['started'] ) ) / DAY_IN_SECONDS;
		if ( $days < 84 ) {
			return sprintf( 'The dates show %d weeks of training. The certificate is for the full three months, so check the start and finish dates.', max( 0, (int) floor( $days / 7 ) ) );
		}
		return '';
	}

	public static function remove( $req ) {
		global $wpdb;
		$cn = $wpdb->get_var( $wpdb->prepare( 'SELECT cert_no FROM ' . self::t() . ' WHERE id = %d', (int) $req['id'] ) ); // phpcs:ignore
		if ( $cn ) {
			return new WP_Error( 'soko', 'Certificate ' . $cn . ' was issued to this trainee, so the record is kept.', array( 'status' => 400 ) );
		}
		$wpdb->delete( self::t(), array( 'id' => (int) $req['id'] ) );
		soko_log( 'Training: deleted an application', 'training', (int) $req['id'] );
		return array( 'ok' => true );
	}

	public static function job_ok( $req ) {
		if ( soko_can( 'soko_training' ) ) {
			return true;
		}
		return soko_can( 'soko_jobs' ) && isset( Soko_API::my_job_ids()[ (int) $req['id'] ] );
	}

	/** Names only: no phone, email or school for technicians. */
	public static function on_job( $req ) {
		global $wpdb;
		$jid = (int) $req['id'];
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT id, name, jobs FROM ' . self::t() . " WHERE stage = 'In training'", ARRAY_A ) as $r ) { // phpcs:ignore
			$jobs = (array) soko_json( $r['jobs'] );
			if ( isset( $jobs[ 'j' . $jid ] ) ) {
				$out[] = array( 'id' => (int) $r['id'], 'name' => $r['name'], 'attended' => (int) $jobs[ 'j' . $jid ]['attended'] );
			}
		}
		return $out;
	}

	public static function attend( $req ) {
		global $wpdb;
		$jid = (int) $req['id'];
		$b   = $req->get_json_params();
		$r   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . " WHERE id = %d AND stage = 'In training'", (int) ( isset( $b['trainee'] ) ? $b['trainee'] : 0 ) ), ARRAY_A ); // phpcs:ignore
		$jobs = $r ? (array) soko_json( $r['jobs'] ) : array();
		if ( ! $r || ! isset( $jobs[ 'j' . $jid ] ) ) {
			return new WP_Error( 'soko', 'This trainee is not on this job.', array( 'status' => 400 ) );
		}
		$jd = $wpdb->get_var( $wpdb->prepare( 'SELECT date FROM ' . soko_t( 'jobs' ) . ' WHERE id = %d', $jid ) ); // phpcs:ignore
		if ( ! empty( $b['attended'] ) && $jd && $r['finished'] && substr( $jd, 0, 10 ) > $r['finished'] ) {
			return new WP_Error( 'soko', 'This job was after their training finished.', array( 'status' => 400 ) );
		}
		if ( ! empty( $b['attended'] ) && $jd && $r['started'] && substr( $jd, 0, 10 ) < $r['started'] ) {
			return new WP_Error( 'soko', 'This job was before their training started.', array( 'status' => 400 ) );
		}
		if ( ! empty( $b['attended'] ) && $jd && substr( $jd, 0, 10 ) > soko_today() ) {
			return new WP_Error( 'soko', 'Attendance can be ticked on or after the job date.', array( 'status' => 400 ) );
		}
		$jobs[ 'j' . $jid ]['attended'] = ! empty( $b['attended'] ) ? 1 : 0;
		$jobs[ 'j' . $jid ]['by']       = get_current_user_id();
		$wpdb->update( self::t(), array( 'jobs' => wp_json_encode( $jobs ), 'updated' => soko_now() ), array( 'id' => (int) $r['id'] ) );
		soko_log( 'Training: ' . $r['name'] . ( ! empty( $b['attended'] ) ? ' attended ' : ' not ticked for ' ) . ( isset( $jobs[ 'j' . $jid ]['title'] ) ? $jobs[ 'j' . $jid ]['title'] : 'job ' . $jid ), 'training', (int) $r['id'] );
		return array( 'ok' => true );
	}

	/** Certificate of completion, numbered once and kept on the record. */
	public static function certificate( $req ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $r || 'Completed' !== $r['stage'] ) {
			return new WP_Error( 'soko', 'Certificates are for trainees who have completed the training.', array( 'status' => 400 ) );
		}
		$short = self::short( $r );
		if ( $short ) {
			return new WP_Error( 'soko', $short, array( 'status' => 400 ) );
		}
		if ( ! $r['cert_no'] ) {
			$yr = current_time( 'Y' ); // numbering restarts each year, by the business's own calendar
			$n  = (int) get_option( 'soko_cert_next_' . $yr, 1 );
			// Never reuse a number already issued (1.9.8 kept one running counter).
			$hi = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(CAST(SUBSTR(cert_no, 9) AS UNSIGNED)) FROM ' . self::t() . ' WHERE cert_no LIKE %s', 'TR-' . $yr . '-%' ) ); // phpcs:ignore
			$n  = max( $n, $hi + 1 );
			update_option( 'soko_cert_next_' . $yr, $n + 1, false );
			$r['cert_no'] = 'TR-' . $yr . '-' . str_pad( (string) $n, 3, '0', STR_PAD_LEFT );
			$wpdb->update( self::t(), array( 'cert_no' => $r['cert_no'] ), array( 'id' => (int) $r['id'] ) );
			soko_log( 'Training certificate ' . $r['cert_no'] . ' issued to ' . $r['name'], 'training', $r['id'] );
		}
		$bin = Soko_PDF::certificate( $r );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="Certificate-' . sanitize_file_name( $r['cert_no'] ) . '.pdf"' );
		echo $bin; // phpcs:ignore
		exit;
	}

	/** Applications that never went ahead are not kept for more than 12 months. */
	/** Testimonials for the training page: completed trainees who agreed to be quoted. */
	public static function quotes() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT name, school, course, quote FROM ' . self::t() . " WHERE quote_ok = 1 AND quote <> '' AND stage = 'Completed' ORDER BY finished DESC LIMIT 6", ARRAY_A ) as $r ) { // phpcs:ignore
			$out[] = array( 'quote' => $r['quote'], 'name' => strtok( (string) $r['name'], ' ' ) . ( strpos( $r['name'], ' ' ) ? ' ' . mb_substr( trim( strstr( $r['name'], ' ' ) ), 0, 1 ) . '.' : '' ), 'role' => trim( ( $r['course'] ? $r['course'] . ', ' : '' ) . $r['school'], ', ' ) );
		}
		return $out;
	}

	public static function tidy() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', strtotime( soko_now() . ' -12 months' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t() . " WHERE stage IN ('Not taken','Applied') AND updated < %s", $cut ) ); // phpcs:ignore
	}
}
