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
		register_rest_route( $ns, '/training', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'all' ), 'permission_callback' => $can ) );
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

	private static function out( $r ) {
		$r['id']   = (int) $r['id'];
		$r['jobs'] = array_values( (array) soko_json( $r['jobs'] ) );
		return $r;
	}

	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore
		$jobs = $wpdb->get_results( 'SELECT id, title, date, stage FROM ' . soko_t( 'jobs' ) . ' ORDER BY id DESC LIMIT 200', ARRAY_A ); // phpcs:ignore
		return array( 'trainees' => array_map( array( __CLASS__, 'out' ), $rows ), 'stages' => self::STAGES, 'jobs' => $jobs );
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
		if ( isset( $b['stage'] ) ) {
			if ( ! in_array( $b['stage'], self::STAGES, true ) ) {
				return new WP_Error( 'soko', 'Choose one of the stages.', array( 'status' => 400 ) );
			}
			$row['stage'] = $b['stage'];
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
				$row[ $dk ] = $b[ $dk ];
			}
		}
		$st = isset( $row['started'] ) ? $row['started'] : $cur['started'];
		$fi = isset( $row['finished'] ) ? $row['finished'] : $cur['finished'];
		if ( $st && $fi && $fi < $st ) {
			return new WP_Error( 'soko', 'The finish date cannot be before the start date.', array( 'status' => 400 ) );
		}
		if ( isset( $b['notes'] ) ) {
			$row['notes'] = sanitize_textarea_field( mb_substr( (string) $b['notes'], 0, 4000 ) );
		}
		if ( isset( $b['add_job'] ) ) {
			$jid = (int) $b['add_job'];
			$job = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, date FROM ' . soko_t( 'jobs' ) . ' WHERE id = %d', $jid ), ARRAY_A ); // phpcs:ignore
			if ( ! $job ) {
				return new WP_Error( 'soko', 'Choose a job.', array( 'status' => 400 ) );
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

	public static function remove( $req ) {
		global $wpdb;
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
		$jobs[ 'j' . $jid ]['attended'] = ! empty( $b['attended'] ) ? 1 : 0;
		$jobs[ 'j' . $jid ]['by']       = get_current_user_id();
		$wpdb->update( self::t(), array( 'jobs' => wp_json_encode( $jobs ), 'updated' => soko_now() ), array( 'id' => (int) $r['id'] ) );
		return array( 'ok' => true );
	}

	/** Certificate of completion, numbered once and kept on the record. */
	public static function certificate( $req ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $r || 'Completed' !== $r['stage'] ) {
			return new WP_Error( 'soko', 'Certificates are for trainees who have completed the training.', array( 'status' => 400 ) );
		}
		if ( ! $r['cert_no'] ) {
			$n = (int) get_option( 'soko_cert_next', 1 );
			update_option( 'soko_cert_next', $n + 1, false );
			$r['cert_no'] = 'TR-' . gmdate( 'Y' ) . '-' . str_pad( (string) $n, 3, '0', STR_PAD_LEFT );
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
	public static function tidy() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', strtotime( soko_now() . ' -12 months' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t() . " WHERE stage IN ('Not taken','Applied') AND updated < %s", $cut ) ); // phpcs:ignore
	}
}
