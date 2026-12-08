<?php
/**
 * Opportunity Radar: tenders and projects found for the business, a fit score and short report on each,
 * drafts held until a person sends them, a bid checklist, won bids into customers and jobs,
 * repeat work from existing customers, and a price watch that protects open quotations.
 */
defined( 'ABSPATH' ) || exit;

final class Soko_Radar {

	const STATUSES = array( 'New', 'Reviewing', 'Bidding', 'Submitted', 'Won', 'Lost', 'Dropped' );

	public static function init() {
		add_action( 'soko_radar_fetch', array( __CLASS__, 'fetch_next' ) );
		add_action( 'soko_radar_daily', array( __CLASS__, 'daily' ) );
		if ( ! wp_next_scheduled( 'soko_radar_fetch' ) ) {
			wp_schedule_event( time() + 120, 'hourly', 'soko_radar_fetch' );
		}
		if ( ! wp_next_scheduled( 'soko_radar_daily' ) ) {
			$first = new DateTime( 'tomorrow 06:30', wp_timezone() );
			wp_schedule_event( $first->getTimestamp(), 'daily', 'soko_radar_daily' );
		}
	}

	/* ================================================================ settings */

	public static function defaults() {
		return array(
			'keywords' => array( 'solar', 'photovoltaic', 'inverter', 'battery', 'batteries', 'street light', 'street lights', 'high mast', 'highmast', 'floodlight', 'flood lighting', 'mini grid', 'mini-grid', 'solarization', 'solarisation', 'solar water', 'water heater', 'water pump', 'borehole', 'cctv', 'surveillance', 'access control', 'networking', 'ict', 'computer', 'ups', 'generator', 'power backup', 'electrical installation', 'haulage', 'transport', 'clean cooking' ),
			'counties' => array(),
			'agpo'     => 0,
			'alert_pct' => 5,
		);
	}

	public static function cfg() {
		$c = get_option( 'soko_radar_cfg' );
		return wp_parse_args( is_array( $c ) ? $c : array(), self::defaults() );
	}

	private static function err( $m, $code = 400 ) {
		return new WP_Error( 'soko', $m, array( 'status' => $code ) );
	}

	private static function perm( $manage = false ) {
		return function () use ( $manage ) {
			if ( $manage ? ( soko_sets_price() || soko_can( 'soko_settings' ) ) : soko_can( 'soko_radar' ) ) {
				return true;
			}
			return new WP_Error( 'soko_forbidden', $manage ? 'Only the owner or manager can change this.' : 'You do not have access to the Radar.', array( 'status' => 403 ) );
		};
	}

	/* ================================================================ routes */

	public static function routes( $ns ) {
		$r = function ( $path, $methods, $cb, $perm ) use ( $ns ) {
			register_rest_route( $ns, $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm ) );
		};
		$r( '/radar', 'GET', array( __CLASS__, 'list_opps' ), self::perm() );
		$r( '/radar', 'POST', array( __CLASS__, 'save' ), self::perm() );
		$r( '/radar/(?P<id>\d+)', 'GET', array( __CLASS__, 'one' ), self::perm() );
		$r( '/radar/(?P<id>\d+)', 'POST', array( __CLASS__, 'save' ), self::perm() );
		$r( '/radar/(?P<id>\d+)/won', 'POST', array( __CLASS__, 'won' ), self::perm() );
		$r( '/radar/(?P<id>\d+)/draft', 'POST', array( __CLASS__, 'make_draft' ), self::perm() );
		$r( '/radar/drafts', 'GET', array( __CLASS__, 'drafts' ), self::perm() );
		$r( '/radar/drafts/(?P<id>\d+)', 'POST', array( __CLASS__, 'save_draft' ), self::perm() );
		$r( '/radar/drafts/(?P<id>\d+)/send', 'POST', array( __CLASS__, 'send_draft' ), self::perm() );
		$r( '/radar/link', 'POST', array( __CLASS__, 'from_link' ), self::perm() );
		$r( '/radar/repeat', 'GET', array( __CLASS__, 'repeat' ), self::perm() );
		$r( '/radar/check', 'POST', array( __CLASS__, 'check_now' ), self::perm( true ) );
		$r( '/radar/settings', 'GET', array( __CLASS__, 'get_cfg' ), self::perm() );
		$r( '/radar/settings', 'POST', array( __CLASS__, 'set_cfg' ), self::perm( true ) );
		$r( '/radar/documents', 'GET', array( __CLASS__, 'documents' ), self::perm() );
		$r( '/radar/prices', 'GET', array( __CLASS__, 'prices' ), self::perm() );
		$r( '/radar/prices', 'POST', array( __CLASS__, 'save_watch' ), self::perm() );
		$r( '/radar/prices/(?P<id>\d+)', 'POST', array( __CLASS__, 'save_watch' ), self::perm() );
		$r( '/radar/prices/(?P<id>\d+)/price', 'POST', array( __CLASS__, 'add_price' ), self::perm() );
		$r( '/radar/prices/(?P<id>\d+)/history', 'GET', array( __CLASS__, 'history' ), self::perm() );
		$r( '/radar/prices/(?P<id>\d+)/apply', 'POST', array( __CLASS__, 'apply_price' ), self::perm( true ) );
	}

	/* ================================================================ opportunities */

	private static function row_out( $o ) {
		foreach ( array( 'docs', 'checklist', 'result' ) as $k ) {
			$o[ $k ] = $o[ $k ] ? json_decode( $o[ $k ], true ) : array();
		}
		$o['days'] = $o['closes'] ? (int) floor( ( strtotime( $o['closes'] ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS ) : null;
		$o['owner'] = $o['owner_id'] ? get_the_author_meta( 'display_name', $o['owner_id'] ) : '';
		if ( ! soko_sees_profit() ) {
			unset( $o['result']['price'] );
		}
		return $o;
	}

	public static function list_opps( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . soko_t( 'opps' ) . " WHERE status <> 'Archived' ORDER BY FIELD(status,'Bidding','Reviewing','New','Submitted','Won','Lost','Dropped'), fit DESC, closes ASC LIMIT 600", ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'row_out' ), $rows );
	}

	public static function one( $req ) {
		global $wpdb;
		$o = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'opps' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $o ) {
			return self::err( 'Not found.', 404 );
		}
		$o           = self::row_out( $o );
		$o['drafts'] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'odrafts' ) . ' WHERE opp_id = %d ORDER BY id DESC', $o['id'] ), ARRAY_A ); // phpcs:ignore
		return $o;
	}

	public static function save( $req ) {
		global $wpdb;
		$b   = (array) $req->get_json_params();
		$id  = (int) $req['id'];
		$row = array();
		foreach ( array( 'title', 'buyer', 'category', 'county', 'url', 'kind', 'notes', 'source', 'ext_ref' ) as $f ) {
			if ( isset( $b[ $f ] ) ) {
				$row[ $f ] = 'notes' === $f ? sanitize_textarea_field( $b[ $f ] ) : ( 'url' === $f ? esc_url_raw( $b[ $f ] ) : sanitize_text_field( $b[ $f ] ) );
			}
		}
		foreach ( array( 'est_value', 'fee', 'bid_security' ) as $f ) {
			if ( isset( $b[ $f ] ) ) {
				$row[ $f ] = (float) $b[ $f ];
			}
		}
		foreach ( array( 'closes', 'site_visit' ) as $f ) {
			if ( isset( $b[ $f ] ) ) {
				$row[ $f ] = $b[ $f ] ? gmdate( 'Y-m-d H:i:s', strtotime( $b[ $f ] ) ) : null;
			}
		}
		if ( isset( $b['status'] ) && in_array( $b['status'], self::STATUSES, true ) ) {
			$row['status'] = $b['status'];
		}
		if ( isset( $b['owner_id'] ) ) {
			$row['owner_id'] = (int) $b['owner_id'];
		}
		if ( isset( $b['quote_id'] ) ) {
			$row['quote_id'] = (int) $b['quote_id'];
		}
		if ( isset( $b['checklist'] ) ) {
			$row['checklist'] = wp_json_encode( array_map( 'intval', (array) $b['checklist'] ) );
		}
		if ( isset( $b['result'] ) ) {
			$res           = (array) $b['result'];
			$row['result'] = wp_json_encode( array( 'winner' => sanitize_text_field( isset( $res['winner'] ) ? $res['winner'] : '' ), 'price' => (float) ( isset( $res['price'] ) ? $res['price'] : 0 ), 'reason' => sanitize_text_field( isset( $res['reason'] ) ? $res['reason'] : '' ) ) );
		}
		$row['updated'] = soko_now();
		if ( $id ) {
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'opps' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
			if ( ! $old ) {
				return self::err( 'Not found.', 404 );
			}
			$wpdb->update( soko_t( 'opps' ), $row, array( 'id' => $id ) );
			if ( ! empty( $row['owner_id'] ) && (int) $row['owner_id'] !== (int) $old['owner_id'] ) {
				$u = get_userdata( $row['owner_id'] );
				if ( $u ) {
					soko_mail( $u->user_email, 'Opportunity for you: ' . $old['title'], "You have been asked to handle this opportunity on the Radar:\n\n" . $old['title'] . "\nBuyer: " . $old['buyer'] . "\nCloses: " . ( $old['closes'] ? date_i18n( 'j M Y, H:i', strtotime( $old['closes'] ) ) : 'not set' ) . "\n\nOpen the Desk to see it." );
				}
			}
		} else {
			if ( mb_strlen( isset( $row['title'] ) ? $row['title'] : '' ) < 4 ) {
				return self::err( 'Give the opportunity a title.' );
			}
			$row = wp_parse_args( $row, array( 'source' => 'Added by hand', 'kind' => 'tender', 'status' => 'New' ) );
			$row['source_ref'] = 'manual-' . wp_generate_password( 8, false );
			$row['created']    = soko_now();
			$row               = self::score( $row );
			$wpdb->insert( soko_t( 'opps' ), $row );
			$id = $wpdb->insert_id;
		}
		if ( isset( $b['rescore'] ) ) {
			$o = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'opps' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
			$s = self::score( $o );
			$wpdb->update( soko_t( 'opps' ), array( 'fit' => $s['fit'], 'fit_why' => $s['fit_why'], 'report' => $s['report'] ), array( 'id' => $id ) );
		}
		return array( 'id' => $id, 'message' => 'Saved.' );
	}

	/** A won bid: the buyer becomes a customer, the bid quotation becomes an invoice, and a job is opened. */
	public static function won( $req ) {
		global $wpdb;
		$o = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'opps' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $o ) {
			return self::err( 'Not found.', 404 );
		}
		$b   = (array) $req->get_json_params();
		$cid = (int) $o['customer_id'];
		if ( ! $cid ) {
			$cid = Soko_Ledger::customer_for( array( 'name' => $o['buyer'] ? $o['buyer'] : $o['title'], 'phone' => isset( $b['phone'] ) ? $b['phone'] : '', 'email' => isset( $b['email'] ) ? $b['email'] : '', 'county' => $o['county'] ) );
		}
		$inv = 0;
		if ( $o['quote_id'] ) {
			$d = Soko_Ledger::convert( (int) $o['quote_id'] );
			if ( ! is_wp_error( $d ) && $d ) {
				$inv = (int) $d['id'];
			}
		}
		$job = (int) $o['job_id'];
		if ( ! $job && 'training' !== strtolower( $o['category'] ) ) {
			$wpdb->insert(
				soko_t( 'jobs' ),
				array( 'title' => mb_substr( $o['title'], 0, 180 ), 'customer_id' => $cid, 'doc_id' => $inv, 'stage' => 'Survey', 'location' => $o['county'], 'notes' => 'Won tender ' . $o['source_ref'] . ' (' . $o['buyer'] . ').', 'created' => soko_now(), 'updated' => soko_now(), 'stage_at' => soko_now() )
			);
			$job = $wpdb->insert_id;
		}
		$res = wp_json_encode( array( 'winner' => soko_setting( 'business' ), 'price' => (float) ( isset( $b['value'] ) ? $b['value'] : 0 ), 'reason' => '' ) );
		$wpdb->update( soko_t( 'opps' ), array( 'status' => 'Won', 'customer_id' => $cid, 'job_id' => $job, 'result' => $res, 'updated' => soko_now() ), array( 'id' => $o['id'] ) );
		return array( 'message' => 'Marked as won. ' . ( $inv ? 'The bid quotation is now an invoice. ' : '' ) . ( $job ? 'Job opened in Installations.' : '' ), 'job_id' => $job, 'customer_id' => $cid );
	}

	/* ================================================================ fit score and report */

	/** Source titles come in capitals: sentence case, keeping acronyms. */
	public static function nice( $t ) {
		$t = ucfirst( strtolower( trim( preg_replace( '/\s+/', ' ', $t ) ) ) );
		$t = preg_replace_callback( '/\b(pv|cctv|ict|ups|kplc|kengen|rerec|led|kva|kw|kwh|ac|dc|ngo|undp|epra|nca|lpg|ii|iii|iv)\b/', function ( $m ) { return 'kengen' === $m[1] ? 'KenGen' : strtoupper( $m[1] ); }, $t );
		$t = preg_replace_callback( '/\b(' . self::COUNTIES . '|kenya|county|counties)\b/i', function ( $m ) { return ucwords( strtolower( $m[1] ) ); }, $t );
		return ucfirst( $t );
	}

	const COUNTIES = 'Mombasa|Kwale|Kilifi|Tana River|Lamu|Taita Taveta|Garissa|Wajir|Mandera|Marsabit|Isiolo|Meru|Tharaka Nithi|Embu|Kitui|Machakos|Makueni|Nyandarua|Nyeri|Kirinyaga|Murang\'a|Kiambu|Turkana|West Pokot|Samburu|Trans Nzoia|Uasin Gishu|Elgeyo Marakwet|Nandi|Baringo|Laikipia|Nakuru|Narok|Kajiado|Kericho|Bomet|Kakamega|Vihiga|Bungoma|Busia|Siaya|Kisumu|Homa Bay|Migori|Kisii|Nyamira|Nairobi';

	/** The first Kenyan county named in a text, in its proper spelling. */
	public static function county( $t ) {
		return preg_match( '/\b(' . self::COUNTIES . ')\b/i', $t, $m ) ? ucwords( strtolower( $m[1] ) ) : '';
	}

	private static function words( $s ) {
		return ' ' . strtolower( preg_replace( '/[^a-z0-9 ]+/i', ' ', $s ) ) . ' ';
	}

	public static function score( $o ) {
		$c     = self::cfg();
		$text  = self::words( $o['title'] . ' ' . ( isset( $o['category'] ) ? $o['category'] : '' ) );
		$hits  = array();
		foreach ( $c['keywords'] as $k ) {
			if ( $k && false !== strpos( $text, ' ' . strtolower( $k ) ) ) {
				$hits[] = $k;
			}
		}
		$hits = array_values( array_filter( $hits, function ( $h ) use ( $hits ) { foreach ( $hits as $x ) { if ( $x !== $h && false !== strpos( $x, $h ) ) { return false; } } return true; } ) );
		$fit = 0;
		$why = array();
		if ( $hits ) {
			$fit  += min( 50, 30 + 10 * ( count( $hits ) - 1 ) );
			$why[] = 'matches ' . implode( ', ', array_slice( $hits, 0, 3 ) );
		} elseif ( 'repeat' === ( isset( $o['kind'] ) ? $o['kind'] : '' ) ) {
			$fit  += 45;
			$why[] = 'existing customer';
		} else {
			$why[] = 'no DSS keyword in the title';
		}
		$cat = strtolower( $o['title'] ) . ( isset( $o['category'] ) && preg_match( '/^consultancy/i', $o['category'] ) ? ' consultancy' : '' );
		if ( preg_match( '/consultan|training|mrv|feasibility|study|audit|survey|design of the|evaluation|recruitment|capacity|business development/', $cat ) && ! preg_match( '/supply|install/', $cat ) ) {
			$fit  -= 25;
			$why[] = 'consultancy work, not supply or installation';
		}
		$days = ! empty( $o['closes'] ) ? floor( ( strtotime( $o['closes'] ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS ) : null;
		if ( null === $days ) {
			$fit += 10;
		} elseif ( $days >= 7 ) {
			$fit  += 20;
			$why[] = $days . ' days to prepare';
		} elseif ( $days >= 3 ) {
			$fit  += 10;
			$why[] = 'only ' . $days . ' days left';
		} elseif ( $days >= 0 ) {
			$why[] = 0 >= $days ? 'closes today' : 'closes in ' . $days . ( 1 == $days ? ' day' : ' days' );
		} else {
			$why[] = 'already closed';
		}
		if ( $c['counties'] ) {
			$in = false;
			foreach ( $c['counties'] as $cn ) {
				if ( $cn && false !== stripos( ( isset( $o['county'] ) ? $o['county'] : '' ) . ' ' . ( isset( $o['buyer'] ) ? $o['buyer'] : '' ), $cn ) ) {
					$in = true;
				}
			}
			$fit  += $in ? 15 : 0;
			$why[] = $in ? 'in your area' : 'outside your usual area';
		} else {
			$fit += 10;
		}
		$fit += 15;
		$expired = self::expired_docs();
		if ( $expired ) {
			$fit  -= 15;
			$why[] = 'renew ' . implode( ', ', array_slice( $expired, 0, 2 ) );
		}
		if ( ! empty( $o['agpo'] ) && empty( $c['agpo'] ) ) {
			$fit   = 0;
			$why   = array( 'reserved for AGPO groups' );
		}
		if ( null !== $days && $days < 0 ) {
			$fit = min( $fit, 5 );
		}
		$o['fit']     = max( 0, min( 100, $fit ) );
		$o['fit_why'] = ucfirst( implode( '; ', $why ) ) . '.';
		$o['report']  = self::report( $o, $hits, $days );
		return $o;
	}

	private static function expired_docs() {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SELECT name FROM ' . soko_t( 'licences' ) . ' WHERE expires IS NOT NULL AND expires < %s', soko_today() ) ); // phpcs:ignore
	}

	/** Admin's short report on one opportunity. Plain lines staff can act on. */
	private static function report( $o, $hits, $days ) {
		$l   = array();
		$cat = strtolower( $o['title'] . ' ' . ( isset( $o['category'] ) ? $o['category'] : '' ) );
		$l[] = 'Why it fits: ' . ( $hits ? 'it asks for ' . implode( ', ', array_slice( $hits, 0, 4 ) ) . ', which Dynamic Smart Systems supplies and installs.' : ( 'repeat' === ( isset( $o['kind'] ) ? $o['kind'] : '' ) ? 'an existing customer is due for this work.' : 'check the tender document; the title does not name DSS work.' ) );
		if ( ! empty( $o['buyer'] ) ) {
			$l[] = 'Buyer: ' . $o['buyer'] . '.';
		}
		if ( null === $days ) {
			$l[] = 'Closing date: see the tender document, then set it here so reminders work.';
		} else {
			$l[] = 'Closes ' . date_i18n( 'l j F Y, H:i', strtotime( $o['closes'] ) ) . ( $days >= 0 ? ' (' . $days . ' days).' : ' (closed).' );
		}
		$money = array();
		if ( ! empty( $o['fee'] ) ) {
			$money[] = 'tender fee KES ' . number_format( $o['fee'] );
		}
		if ( ! empty( $o['bid_security'] ) ) {
			$money[] = 'bid security KES ' . number_format( $o['bid_security'] );
		}
		if ( ! empty( $o['validity'] ) ) {
			$money[] = 'bids valid ' . (int) $o['validity'] . ' days';
		}
		if ( $money ) {
			$l[] = ucfirst( implode( ', ', $money ) ) . '.';
		}
		$docs = array( 'tax compliance certificate', 'CR12', 'business permit' );
		if ( preg_match( '/solar|photovoltaic|pv |street light|high mast|electric|inverter|battery/', $cat ) ) {
			$docs[] = 'EPRA licence (solar PV class) and technician licences';
		}
		if ( preg_match( '/works|install|construction|borehole/', $cat ) ) {
			$docs[] = 'NCA registration';
		}
		if ( preg_match( '/cctv|ict|computer|network|software|licen/', $cat ) ) {
			$docs[] = 'manufacturer authorisation letters';
		}
		if ( preg_match( '/haulage|transport|deliver/', $cat ) ) {
			$docs[] = 'vehicle logbook, insurance and goods-carriage permit';
		}
		$l[] = 'Usually required: ' . implode( ', ', $docs ) . ', plus past contracts and reference letters.';
		if ( ! empty( $o['agpo'] ) ) {
			$l[] = 'Reserved for AGPO groups (youth, women or persons with disabilities).';
		}
		if ( null !== $days && $days >= 3 ) {
			$l[] = 'Next step: read the tender document and decide bid or no bid by ' . date_i18n( 'l j F', strtotime( $o['closes'] ) - 3 * DAY_IN_SECONDS ) . '.';
		}
		return implode( "\n", $l );
	}

	/* ================================================================ fetching */

	private static function sources() {
		$out = array( 'rerec', 'undp' );
		foreach ( array_slice( self::cfg()['keywords'], 0, 30 ) as $k ) {
			$out[] = 'ppip:' . $k;
		}
		return $out;
	}

	/** One source per run, so shared hosting never times out and the tender site is not hammered. */
	public static function fetch_next() {
		$list = self::sources();
		$i    = (int) get_option( 'soko_radar_ptr', 0 ) % max( 1, count( $list ) );
		$per  = max( 1, (int) ceil( count( $list ) / 20 ) );
		for ( $n = 0; $n < $per; $n++ ) {
			self::fetch_source( $list[ ( $i + $n ) % count( $list ) ] );
			if ( $n < $per - 1 ) {
				sleep( 2 );
			}
		}
		update_option( 'soko_radar_ptr', $i + $per, false );
	}

	public static function check_now( $req ) {
		$added = 0;
		$t     = time();
		foreach ( self::sources() as $s ) {
			$added += (int) self::fetch_source( $s );
			if ( time() - $t > 20 ) {
				break;
			}
			usleep( 800000 );
		}
		return array( 'message' => $added ? $added . ' new ' . _n( 'opportunity', 'opportunities', $added ) . ' added.' : 'Checked. Nothing new since the last check.', 'added' => $added );
	}

	private static function health( $src, $ok, $err = '' ) {
		$h = get_option( 'soko_radar_health', array() );
		$k = 0 === strpos( $src, 'ppip:' ) ? 'ppip' : $src;
		$h[ $k ] = array( 'last' => soko_now(), 'ok' => $ok ? soko_now() : ( isset( $h[ $k ]['ok'] ) ? $h[ $k ]['ok'] : '' ), 'error' => $ok ? '' : $err, 'fails' => $ok ? 0 : ( isset( $h[ $k ]['fails'] ) ? $h[ $k ]['fails'] + 1 : 1 ) );
		update_option( 'soko_radar_health', $h, false );
	}

	private static function get( $url ) {
		$r = wp_safe_remote_get( $url, array( 'timeout' => 15, 'limit_response_size' => 2500000, 'user-agent' => 'Mozilla/5.0 (compatible; DynamicDesk/1.0)' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'http', 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
		}
		return wp_remote_retrieve_body( $r );
	}

	public static function fetch_source( $src ) {
		if ( 0 === strpos( $src, 'ppip:' ) ) {
			$body = self::get( 'https://tenders.go.ke/api/active-tenders?title=' . rawurlencode( substr( $src, 5 ) ) . '&page=1' );
			if ( is_wp_error( $body ) ) {
				self::health( $src, false, $body->get_error_message() );
				return 0;
			}
			$j = json_decode( $body, true );
			self::health( $src, is_array( $j ) );
			$n = 0;
			foreach ( isset( $j['data'] ) ? $j['data'] : array() as $t ) {
				$pdf = '';
				foreach ( isset( $t['documents'] ) ? (array) $t['documents'] : array() as $d ) {
					if ( ! empty( $d['url'] ) ) {
						$pdf = 0 === strpos( $d['url'], 'http' ) ? $d['url'] : 'https://tenders.go.ke' . $d['url'];
						break;
					}
				}
				$n += self::add(
					array(
						'source'       => 'tenders.go.ke',
						'source_ref'   => (string) $t['id'],
						'ext_ref'      => isset( $t['tender_ref'] ) ? $t['tender_ref'] : '',
						'title'        => self::nice( $t['title'] ),
						'buyer'        => isset( $t['pe']['name'] ) ? $t['pe']['name'] : '',
						'category'     => isset( $t['procurement_category']['title'] ) ? $t['procurement_category']['title'] : '',
						'county'       => self::county( ( isset( $t['pe']['name'] ) ? $t['pe']['name'] : '' ) . ' ' . $t['title'] ),
						'published'    => isset( $t['published_at'] ) ? $t['published_at'] : null,
						'closes'       => isset( $t['close_at'] ) ? $t['close_at'] : null,
						'fee'          => (float) ( isset( $t['tender_fee'] ) ? $t['tender_fee'] : 0 ),
						'bid_security' => (float) ( isset( $t['bid_security_value'] ) ? $t['bid_security_value'] : 0 ),
						'validity'     => (int) ( isset( $t['validity_in_days'] ) ? $t['validity_in_days'] : 0 ),
						'agpo'         => ! empty( $t['is_agpo'] ) || ! empty( $t['is_reservation'] ) ? 1 : 0,
						'url'          => $pdf ? $pdf : 'https://tenders.go.ke/',
						'kind'         => 'tender',
					)
				);
			}
			return $n;
		}
		if ( 'rerec' === $src ) {
			$h = self::get( 'https://rerec.co.ke/tenders/' );
			if ( is_wp_error( $h ) ) {
				self::health( $src, false, $h->get_error_message() );
				return 0;
			}
			self::health( $src, true );
			$n = 0;
			preg_match_all( '#<tr>(.*?)</tr>#s', $h, $rows );
			foreach ( $rows[1] as $tr ) {
				if ( false === strpos( $tr, 'data-label="Title"' ) ) {
					continue;
				}
				$cell = function ( $label ) use ( $tr ) {
					return preg_match( '#data-label="' . $label . '">(.*?)</td>#s', $tr, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
				};
				$title = $cell( 'Title' );
				if ( preg_match( '/termination|cancel|award|land|disposal|addendum|notification|site visit form|clarification/i', $title ) || false === stripos( $cell( 'Status' ), 'open' ) ) {
					continue;
				}
				$ref    = preg_match( '/(REREC[\/\w.-]*\d{4}[\w\/.-]*)/i', $title . ' ' . $cell( 'Reference' ), $m ) ? strtoupper( rtrim( $m[1], '.-' ) ) : '';
				$clean  = trim( preg_replace( array( '/^(invitation to tender|tender notice|tender document|itt|tender|for proposed tender for|for proposed)\s*[-–:]?\s*(for\s+)?/i', '/[-–\s]*REREC[\/\w.-]*\d{4}[\w\/.-]*/i', '/[\s_-]*(updated|rerec website)\s*$/i', '/\s*\(\d\)\s*$/', '/[\s_–-]+\d?\s*$/', '/\.+$/' ), '', $title ) );
				$pub    = strtotime( $cell( 'Date' ) );
				if ( $pub && $pub < strtotime( '-45 days', current_time( 'timestamp' ) ) ) {
					continue;
				}
				$pdf    = preg_match( '#href="([^"]+\.pdf)"#i', $tr, $m ) ? $m[1] : 'https://rerec.co.ke/tenders/';
				$closes = $cell( 'Closing Date' );
				$cl     = ( $closes && preg_match( '/\d/', $closes ) ) ? strtotime( $closes ) : 0;
				$n     += self::add(
					array(
						'source'     => 'REREC',
						'source_ref' => md5( $title ),
						'ext_ref'    => $ref,
						'title'      => self::nice( $clean ? $clean : $title ),
						'buyer'      => 'Rural Electrification and Renewable Energy Corporation (REREC)',
						'category'   => 'Energy',
						'county'     => self::county( $title ),
						'published'  => ( $p = strtotime( $cell( 'Date' ) ) ) ? gmdate( 'Y-m-d H:i:s', $p ) : null,
						'closes'     => $cl ? gmdate( 'Y-m-d H:i:s', $cl ) : null,
						'url'        => $pdf,
						'kind'       => 'tender',
					)
				);
			}
			return $n;
		}
		if ( 'undp' === $src ) {
			$h = self::get( 'https://procurement-notices.undp.org/' );
			if ( is_wp_error( $h ) ) {
				self::health( $src, false, $h->get_error_message() );
				return 0;
			}
			self::health( $src, true );
			$n = 0;
			preg_match_all( '#<a href="view_negotiation\.cfm\?nego_id=(\d+)"(.*?)</a>#s', $h, $rows, PREG_SET_ORDER );
			foreach ( $rows as $r ) {
				preg_match_all( '#<span>(.*?)</span>#s', $r[2], $sp );
				$v = array_map( function ( $x ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<br>', ' ', $x ) ) ) ) ); }, $sp[1] );
				if ( count( $v ) < 5 || false === stripos( $v[2], 'KENYA' ) ) {
					continue;
				}
				$dl = preg_replace( '/\(.*$/', '', $v[4] );
				$n += self::add(
					array(
						'source'     => 'UNDP',
						'source_ref' => $r[1],
						'ext_ref'    => $v[1],
						'title'      => $v[0],
						'buyer'      => 'UNDP Kenya',
						'category'   => $v[3],
						'closes'     => ( $t = strtotime( $dl ) ) ? gmdate( 'Y-m-d H:i:s', $t ) : null,
						'url'        => 'https://procurement-notices.undp.org/view_negotiation.cfm?nego_id=' . $r[1],
						'kind'       => 'ngo',
					)
				);
			}
			return $n;
		}
		return 0;
	}

	/** Add one opportunity unless we already have it (same source, or same reference or title on another site). */
	public static function add( $o ) {
		global $wpdb;
		$T = soko_t( 'opps' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE source = %s AND source_ref = %s", $o['source'], $o['source_ref'] ) ) ) { // phpcs:ignore
			return 0;
		}
		$hash = md5( strtolower( preg_replace( '/[^a-z0-9]/i', '', $o['title'] ) ) );
		if ( ( ! empty( $o['ext_ref'] ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE ext_ref = %s", $o['ext_ref'] ) ) ) || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $T WHERE hash = %s", $hash ) ) ) { // phpcs:ignore
			return 0;
		}
		if ( ! empty( $o['closes'] ) && strtotime( $o['closes'] ) < current_time( 'timestamp' ) ) {
			return 0;
		}
		$o           = self::score( $o );
		$o['hash']   = $hash;
		$o['status'] = 'New';
		$o['created'] = soko_now();
		$o['updated'] = soko_now();
		$o['docs']   = wp_json_encode( array() );
		$cols        = array( 'source', 'source_ref', 'ext_ref', 'title', 'buyer', 'category', 'county', 'published', 'closes', 'fee', 'bid_security', 'validity', 'agpo', 'url', 'kind', 'fit', 'fit_why', 'report', 'hash', 'status', 'created', 'updated', 'docs' );
		$wpdb->insert( $T, array_intersect_key( $o, array_flip( $cols ) ) );
		return $wpdb->insert_id ? 1 : 0;
	}

	/** Paste a link: tenders.go.ke links are read through its own data; other pages give their title and any PDF. */
	public static function from_link( $req ) {
		$url = esc_url_raw( trim( (string) $req->get_param( 'url' ) ) );
		if ( ! $url ) {
			return self::err( 'Paste the link to the tender.' );
		}
		if ( preg_match( '#tenders\.go\.ke/.*?(\d{5,})#', $url, $m ) ) {
			$j = json_decode( (string) self::get( 'https://tenders.go.ke/api/tender/' . $m[1] ), true );
			if ( is_array( $j ) && ! empty( $j['title'] ) ) {
				$t = isset( $j['data'] ) ? $j['data'] : $j;
				return array( 'title' => self::nice( $t['title'] ), 'buyer' => isset( $t['pe']['name'] ) ? $t['pe']['name'] : '', 'closes' => isset( $t['close_at'] ) ? $t['close_at'] : '', 'ext_ref' => isset( $t['tender_ref'] ) ? $t['tender_ref'] : '', 'url' => $url );
			}
		}
		$h = self::get( $url );
		if ( is_wp_error( $h ) ) {
			return array( 'title' => '', 'url' => $url, 'note' => 'The page could not be read. Fill in the details yourself.' );
		}
		$title = preg_match( '#<title[^>]*>(.*?)</title>#si', $h, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
		$date  = preg_match( '/(?:closing|deadline|close)[^0-9]{0,40}(\d{1,2}(?:st|nd|rd|th)?\s+\w+,?\s+20\d\d|\d{1,2}[\/.-]\d{1,2}[\/.-]20\d\d)/i', wp_strip_all_tags( $h ), $m ) ? $m[1] : '';
		$t     = $date ? strtotime( preg_replace( '/(st|nd|rd|th)/', '', $date ) ) : 0;
		return array( 'title' => mb_substr( $title, 0, 180 ), 'closes' => $t ? gmdate( 'Y-m-d H:i', $t ) : '', 'url' => $url, 'note' => 'Check the details before saving.' );
	}

	/* ================================================================ drafts (held until a person sends) */

	private static function sign() {
		return "\n\nKind regards,\n" . soko_setting( 'business' ) . "\n" . soko_setting( 'phone' ) . "\n" . soko_setting( 'email' );
	}

	public static function make_draft( $req ) {
		global $wpdb;
		$o = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'opps' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $o ) {
			return self::err( 'Not found.', 404 );
		}
		$kind = sanitize_key( $req->get_param( 'kind' ) );
		$biz  = soko_setting( 'business' );
		$ref  = $o['ext_ref'] ? ' (' . $o['ext_ref'] . ')' : '';
		switch ( $kind ) {
			case 'supplier':
				$sub  = 'Request for prices: ' . $o['title'];
				$body = "Dear Sir or Madam,\n\nWe are preparing a bid for " . $o['title'] . $ref . ' for ' . $o['buyer'] . ".\n\nKindly send us your best prices, availability and delivery time for the items in the attached list, with the warranty on each, by " . ( $o['closes'] ? date_i18n( 'l j F', strtotime( $o['closes'] ) - 4 * DAY_IN_SECONDS ) : 'the end of this week' ) . '.';
				break;
			case 'intro':
				$sub  = $biz . ': solar, power backup and security for your projects';
				$body = "Dear Sir or Madam,\n\nWe have seen your work on " . $o['title'] . '. ' . $biz . " designs, supplies and installs solar power, power backup, solar water heating and pumping, CCTV and IT systems, and offers 24/7 support after installation.\n\nWe would welcome the chance to support this project as a supplier or installation partner. Could we arrange a short call this week to understand your needs?";
				break;
			case 'repeat':
				$sub  = 'Your system: ' . $o['title'];
				$body = "Dear customer,\n\nThis is a reminder that your system is due for " . strtolower( $o['title'] ) . ". A check now keeps it running well and protects your warranty.\n\nReply to this email or call us to book a convenient day.";
				break;
			default:
				$kind = 'cover';
				$sub  = 'Tender ' . ( $o['ext_ref'] ? $o['ext_ref'] : '' ) . ': ' . $o['title'];
				$body = "The Procurement Officer\n" . $o['buyer'] . "\n\nDear Sir or Madam,\n\nRE: " . strtoupper( $o['title'] ) . $ref . "\n\nWe are pleased to submit our bid for the above tender. " . $biz . ' designs, supplies, installs and maintains solar power, power backup, solar water heating and pumping, CCTV and IT systems, with trained technicians and 24/7 after-sales support.' . "\n\nOur bid includes the documents required, our price schedule and our past experience on similar work. The bid is valid for " . ( $o['validity'] ? (int) $o['validity'] : 120 ) . " days from the closing date.\n\nWe look forward to working with you.";
		}
		$wpdb->insert( soko_t( 'odrafts' ), array( 'opp_id' => $o['id'], 'kind' => $kind, 'subject' => $sub, 'body' => $body . self::sign(), 'status' => 'Draft', 'created' => soko_now() ) );
		return array( 'id' => $wpdb->insert_id, 'message' => 'Admin drafted it. It stays here until someone sends it.' );
	}

	public static function drafts( $req ) {
		global $wpdb;
		return $wpdb->get_results( 'SELECT d.*, o.title AS opp FROM ' . soko_t( 'odrafts' ) . ' d LEFT JOIN ' . soko_t( 'opps' ) . ' o ON o.id = d.opp_id ORDER BY d.status = \'Sent\', d.id DESC LIMIT 200', ARRAY_A ); // phpcs:ignore
	}

	public static function save_draft( $req ) {
		global $wpdb;
		$b = (array) $req->get_json_params();
		if ( ! empty( $b['delete'] ) ) {
			$wpdb->delete( soko_t( 'odrafts' ), array( 'id' => (int) $req['id'], 'status' => 'Draft' ) );
			return array( 'message' => 'Draft removed.' );
		}
		$wpdb->update( soko_t( 'odrafts' ), array( 'to_email' => sanitize_text_field( isset( $b['to_email'] ) ? $b['to_email'] : '' ), 'subject' => sanitize_text_field( isset( $b['subject'] ) ? $b['subject'] : '' ), 'body' => sanitize_textarea_field( isset( $b['body'] ) ? $b['body'] : '' ) ), array( 'id' => (int) $req['id'], 'status' => 'Draft' ) );
		return array( 'message' => 'Draft saved.' );
	}

	public static function send_draft( $req ) {
		global $wpdb;
		$self = self::save_draft( $req );
		$d    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'odrafts' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $d || 'Draft' !== $d['status'] ) {
			return self::err( 'That draft was already sent.' );
		}
		$to = array_filter( array_map( 'trim', explode( ',', $d['to_email'] ) ), 'is_email' );
		if ( ! $to ) {
			return self::err( 'Enter the email address to send it to.' );
		}
		if ( ! soko_mail( $to, $d['subject'], $d['body'] ) ) {
			return self::err( 'The email could not be sent. Try again, or copy the text into your email.' );
		}
		$wpdb->update( soko_t( 'odrafts' ), array( 'status' => 'Sent', 'sent_by' => get_current_user_id(), 'sent_at' => soko_now() ), array( 'id' => $d['id'] ) );
		return array( 'message' => 'Sent to ' . implode( ', ', $to ) . '.' );
	}

	/* ================================================================ documents for bids */

	public static function documents( $req ) {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, name, number, expires FROM ' . soko_t( 'licences' ) . ' ORDER BY expires IS NULL, expires', ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['state'] = ! $r['expires'] ? 'ok' : ( $r['expires'] < soko_today() ? 'expired' : ( $r['expires'] < gmdate( 'Y-m-d', strtotime( '+30 days', current_time( 'timestamp' ) ) ) ? 'soon' : 'ok' ) );
		}
		return $rows;
	}

	/* ================================================================ repeat work from existing customers */

	public static function repeat( $req ) {
		global $wpdb;
		$months = max( 6, (int) soko_setting( 'service_months' ) ? (int) soko_setting( 'service_months' ) : 12 );
		$jobs   = $wpdb->get_results( 'SELECT j.id, j.title, j.completed, j.kva, j.size, j.customer_id, c.name, c.phone, c.email FROM ' . soko_t( 'jobs' ) . ' j LEFT JOIN ' . soko_t( 'customers' ) . ' c ON c.id = j.customer_id WHERE j.completed IS NOT NULL ORDER BY j.completed', ARRAY_A ); // phpcs:ignore
		$now    = current_time( 'timestamp' );
		$out    = array();
		foreach ( $jobs as $j ) {
			$done = strtotime( $j['completed'] );
			$age  = ( $now - $done ) / ( 365.25 * DAY_IN_SECONDS );
			$next = $done;
			while ( $next < $now - 30 * DAY_IN_SECONDS ) {
				$next = strtotime( '+' . $months . ' months', $next );
			}
			if ( $next - $now < 45 * DAY_IN_SECONDS && $next > $done ) {
				$out[] = array( 'job_id' => $j['id'], 'customer_id' => $j['customer_id'], 'name' => $j['name'], 'phone' => $j['phone'], 'email' => $j['email'], 'what' => 'Routine service', 'system' => $j['title'], 'due' => gmdate( 'Y-m-d', $next ), 'why' => 'Installed ' . date_i18n( 'M Y', $done ) . '; service every ' . $months . ' months' );
			}
			if ( $age >= 3 && preg_match( '/solar|battery|inverter|backup|ups/i', $j['title'] . ' ' . $j['size'] ) ) {
				$out[] = array( 'job_id' => $j['id'], 'customer_id' => $j['customer_id'], 'name' => $j['name'], 'phone' => $j['phone'], 'email' => $j['email'], 'what' => 'Battery health check', 'system' => $j['title'], 'due' => soko_today(), 'why' => 'Batteries are ' . floor( $age ) . ' years old; capacity usually drops by now' );
			}
		}
		$have = $wpdb->get_col( 'SELECT source_ref FROM ' . soko_t( 'opps' ) . " WHERE kind = 'repeat'" ); // phpcs:ignore
		foreach ( $out as &$o ) {
			$o['key']   = 'r' . $o['job_id'] . '-' . sanitize_title( $o['what'] ) . '-' . substr( $o['due'], 0, 7 );
			$o['added'] = in_array( $o['key'], $have, true );
		}
		usort( $out, function ( $a, $b ) { return strcmp( $a['due'], $b['due'] ); } );
		return $out;
	}

	/* ================================================================ settings */

	public static function get_cfg( $req ) {
		$c           = self::cfg();
		$c['health'] = get_option( 'soko_radar_health', array() );
		$c['can']    = soko_sets_price() || soko_can( 'soko_settings' );
		return $c;
	}

	public static function set_cfg( $req ) {
		$b = (array) $req->get_json_params();
		$c = self::cfg();
		$list = function ( $v ) {
			return array_values( array_unique( array_filter( array_map( function ( $x ) { return strtolower( trim( sanitize_text_field( $x ) ) ); }, is_array( $v ) ? $v : explode( ',', (string) $v ) ) ) ) );
		};
		if ( isset( $b['keywords'] ) ) {
			$c['keywords'] = array_slice( $list( $b['keywords'] ), 0, 40 );
		}
		if ( isset( $b['counties'] ) ) {
			$c['counties'] = $list( $b['counties'] );
		}
		foreach ( array( 'agpo', 'alert_pct' ) as $k ) {
			if ( isset( $b[ $k ] ) ) {
				$c[ $k ] = 'alert_pct' === $k ? max( 1, min( 50, (float) $b[ $k ] ) ) : (int) $b[ $k ];
			}
		}
		unset( $c['health'], $c['can'] );
		update_option( 'soko_radar_cfg', $c, false );
		return array( 'message' => 'Radar settings saved. New finds use them from the next check.' );
	}

	/* ================================================================ prices */

	private static function sees_cost() {
		return soko_sees_profit() || soko_sets_price();
	}

	public static function prices( $req ) {
		global $wpdb;
		$W    = soko_t( 'pwatch' );
		$rows = $wpdb->get_results( "SELECT w.*, p.name AS product, p.price AS our_price, p.cost AS our_cost FROM $W w LEFT JOIN " . soko_t( 'products' ) . ' p ON p.id = w.product_id ORDER BY w.name', ARRAY_A ); // phpcs:ignore
		$cost = self::sees_cost();
		$out  = array();
		foreach ( $rows as $r ) {
			if ( 'Supplier' === $r['side'] && ! $cost ) {
				continue;
			}
			if ( ! $cost ) {
				unset( $r['our_cost'] );
			}
			$r['prev']    = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT price FROM ' . soko_t( 'pprices' ) . ' WHERE watch_id = %d ORDER BY observed DESC, id DESC LIMIT 1,1', $r['id'] ) ); // phpcs:ignore
			$r['change']  = $r['prev'] > 0 && $r['last_price'] > 0 ? round( ( $r['last_price'] - $r['prev'] ) / $r['prev'] * 100, 1 ) : 0;
			$r['at_risk'] = 'Supplier' === $r['side'] && $r['product_id'] && $r['change'] > 0 ? self::open_quotes( (int) $r['product_id'] ) : array();
			if ( $cost && 'Supplier' === $r['side'] && $r['our_cost'] > 0 && $r['our_price'] > 0 && $r['last_price'] > 0 ) {
				$r['suggested'] = round( $r['last_price'] * ( $r['our_price'] / $r['our_cost'] ) / 50 ) * 50;
			}
			$out[] = $r;
		}
		return $out;
	}

	/** Quotations still open (not accepted, not expired) that include this product. */
	public static function open_quotes( $product_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT d.id, d.number, d.due, c.name AS customer, l.price FROM ' . soko_t( 'docs' ) . ' d JOIN ' . soko_t( 'lines' ) . ' l ON l.doc_id = d.id LEFT JOIN ' . soko_t( 'customers' ) . " c ON c.id = d.customer_id WHERE d.type = 'quote' AND d.status IN ('draft','sent') AND ( d.due IS NULL OR d.due >= %s ) AND l.product_id = %d ORDER BY d.due", soko_today(), $product_id ), ARRAY_A ); // phpcs:ignore
	}

	public static function save_watch( $req ) {
		global $wpdb;
		$b   = (array) $req->get_json_params();
		$id  = (int) $req['id'];
		if ( ! empty( $b['delete'] ) && $id ) {
			$wpdb->delete( soko_t( 'pwatch' ), array( 'id' => $id ) );
			$wpdb->delete( soko_t( 'pprices' ), array( 'watch_id' => $id ) );
			return array( 'message' => 'Removed from the price watch.' );
		}
		$side = isset( $b['side'] ) && 'Supplier' === $b['side'] ? 'Supplier' : 'Competitor';
		if ( 'Supplier' === $side && ! self::sees_cost() ) {
			return self::err( 'Supplier prices are entered by the owner, manager or accountant.', 403 );
		}
		$row = array( 'name' => sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' ), 'seller' => sanitize_text_field( isset( $b['seller'] ) ? $b['seller'] : '' ), 'side' => $side, 'url' => esc_url_raw( isset( $b['url'] ) ? $b['url'] : '' ), 'product_id' => (int) ( isset( $b['product_id'] ) ? $b['product_id'] : 0 ), 'status' => in_array( isset( $b['status'] ) ? $b['status'] : '', array( 'Selling', 'Watching', 'Test one unit', 'Dropped' ), true ) ? $b['status'] : 'Watching' );
		if ( mb_strlen( $row['name'] ) < 2 ) {
			return self::err( 'Name the product, e.g. EcoFlow Delta 2 Max.' );
		}
		if ( $id ) {
			$wpdb->update( soko_t( 'pwatch' ), $row, array( 'id' => $id ) );
		} else {
			$row['created'] = soko_now();
			$wpdb->insert( soko_t( 'pwatch' ), $row );
			$id = $wpdb->insert_id;
		}
		if ( ! empty( $b['price'] ) ) {
			self::record( $id, (float) $b['price'], 'manual', isset( $b['availability'] ) ? $b['availability'] : '' );
		} elseif ( $row['url'] ) {
			self::auto_check( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'pwatch' ) . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore
		}
		return array( 'id' => $id, 'message' => 'Saved to the price watch.' );
	}

	public static function add_price( $req ) {
		global $wpdb;
		$w = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'pwatch' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $w || ( 'Supplier' === $w['side'] && ! self::sees_cost() ) ) {
			return self::err( 'Not found.', 404 );
		}
		$p = (float) $req->get_param( 'price' );
		if ( $p <= 0 ) {
			return self::err( 'Enter the price in KES.' );
		}
		self::record( $w['id'], $p, 'manual', (string) $req->get_param( 'availability' ) );
		return array( 'message' => 'Price recorded.' );
	}

	public static function history( $req ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT price, availability, method, observed FROM ' . soko_t( 'pprices' ) . ' WHERE watch_id = %d ORDER BY observed DESC LIMIT 60', $req['id'] ), ARRAY_A ); // phpcs:ignore
	}

	private static function record( $watch_id, $price, $method, $avail = '' ) {
		global $wpdb;
		$w = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'pwatch' ) . ' WHERE id = %d', $watch_id ), ARRAY_A ); // phpcs:ignore
		$wpdb->insert( soko_t( 'pprices' ), array( 'watch_id' => $watch_id, 'price' => $price, 'availability' => sanitize_text_field( $avail ), 'method' => $method, 'user_id' => get_current_user_id(), 'observed' => soko_now() ) );
		$wpdb->update( soko_t( 'pwatch' ), array( 'last_price' => $price, 'last_checked' => soko_now(), 'last_status' => 'ok', 'fails' => 0 ), array( 'id' => $watch_id ) );
		$old = (float) $w['last_price'];
		$pct = (float) self::cfg()['alert_pct'];
		if ( $old > 0 && abs( $price - $old ) / $old * 100 >= $pct ) {
			$chg  = round( ( $price - $old ) / $old * 100, 1 );
			$msg  = $w['name'] . ' (' . ( $w['seller'] ? $w['seller'] : $w['side'] ) . ') moved ' . ( $chg > 0 ? 'up ' : 'down ' ) . abs( $chg ) . '%: KES ' . number_format( $old ) . ' to KES ' . number_format( $price ) . '.';
			$risk = 'Supplier' === $w['side'] && $chg > 0 && $w['product_id'] ? self::open_quotes( (int) $w['product_id'] ) : array();
			if ( $risk ) {
				$msg .= "\n\nOpen quotations at the old price:\n" . implode( "\n", array_map( function ( $q ) { return '- ' . $q['number'] . ' for ' . $q['customer'] . ' (valid to ' . $q['due'] . ')'; }, $risk ) ) . "\n\nRe-quote these before the customers accept.";
			}
			Soko_Cron::notify( 'Price move: ' . $w['name'], $msg . "\n\nSee the Radar, Prices tab, in the Desk." );
		}
	}

	/** Read a shop page's published price (schema.org Offer). Shops that block checks stay manual. */
	public static function auto_check( $w ) {
		global $wpdb;
		if ( ! $w || ! $w['url'] || (int) $w['fails'] >= 3 ) {
			return false;
		}
		$h     = self::get( $w['url'] );
		$price = 0;
		$avail = '';
		if ( ! is_wp_error( $h ) && preg_match_all( '#<script[^>]+ld\+json[^>]*>(.*?)</script>#si', $h, $m ) ) {
			foreach ( $m[1] as $js ) {
				$j = json_decode( trim( $js ), true );
				$stack = array( $j );
				while ( $stack && ! $price ) {
					$x = array_pop( $stack );
					if ( ! is_array( $x ) ) {
						continue;
					}
					if ( isset( $x['@type'] ) && in_array( $x['@type'], array( 'Offer', 'AggregateOffer' ), true ) && ( isset( $x['price'] ) || isset( $x['lowPrice'] ) ) ) {
						$cur = isset( $x['priceCurrency'] ) ? $x['priceCurrency'] : 'KES';
						if ( 'KES' === strtoupper( $cur ) ) {
							$price = (float) ( isset( $x['price'] ) ? $x['price'] : $x['lowPrice'] );
							$avail = isset( $x['availability'] ) ? preg_replace( '#.*/#', '', $x['availability'] ) : '';
						}
					}
					foreach ( $x as $v ) {
						if ( is_array( $v ) ) {
							$stack[] = $v;
						}
					}
				}
			}
		}
		if ( $price > 0 ) {
			if ( abs( $price - (float) $w['last_price'] ) > 0.5 ) {
				self::record( $w['id'], $price, 'auto', $avail );
			} else {
				$wpdb->update( soko_t( 'pwatch' ), array( 'last_checked' => soko_now(), 'last_status' => 'ok', 'fails' => 0 ), array( 'id' => $w['id'] ) );
			}
			return true;
		}
		$wpdb->update( soko_t( 'pwatch' ), array( 'last_checked' => soko_now(), 'last_status' => 'manual', 'fails' => (int) $w['fails'] + 1 ), array( 'id' => $w['id'] ) );
		return false;
	}

	/** Owner or manager accepts a suggested selling price. The website shop shows it at once. */
	public static function apply_price( $req ) {
		global $wpdb;
		$w     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'pwatch' ) . ' WHERE id = %d', $req['id'] ), ARRAY_A ); // phpcs:ignore
		$price = (float) $req->get_param( 'price' );
		if ( ! $w || ! $w['product_id'] || $price <= 0 ) {
			return self::err( 'Link this item to one of your products first.' );
		}
		$old = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT price FROM ' . soko_t( 'products' ) . ' WHERE id = %d', $w['product_id'] ) ); // phpcs:ignore
		$row = array( 'price' => $price );
		if ( 'Supplier' === $w['side'] && $w['last_price'] > 0 ) {
			$row['cost'] = (float) $w['last_price'];
		}
		Soko_Ledger::save_product( $row, (int) $w['product_id'] );
		$wpdb->insert( soko_t( 'pprices' ), array( 'watch_id' => $w['id'], 'price' => $price, 'availability' => 'Our selling price changed from KES ' . number_format( $old ) . ' by ' . wp_get_current_user()->display_name, 'method' => 'applied', 'user_id' => get_current_user_id(), 'observed' => soko_now() ) );
		return array( 'message' => 'Selling price updated to KES ' . number_format( $price ) . '. The website shop shows it now.' );
	}

	/* ================================================================ daily: price checks, reminders, Monday summary */

	public static function daily() {
		global $wpdb;
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . soko_t( 'pwatch' ) . " WHERE url <> '' AND fails < 3", ARRAY_A ) as $w ) { // phpcs:ignore
			self::auto_check( $w );
			sleep( 1 );
		}
		$T = soko_t( 'opps' );
		$wpdb->query( $wpdb->prepare( "UPDATE $T SET status = 'Archived' WHERE status = 'New' AND closes IS NOT NULL AND closes < %s", gmdate( 'Y-m-d H:i:s', strtotime( '-3 days', current_time( 'timestamp' ) ) ) ) ); // phpcs:ignore
		foreach ( array( 7, 2 ) as $d ) {
			$day  = gmdate( 'Y-m-d', strtotime( '+' . $d . ' days', current_time( 'timestamp' ) ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $T WHERE status IN ('Reviewing','Bidding') AND DATE(closes) = %s", $day ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $o ) {
				$to = array();
				if ( $o['owner_id'] && ( $u = get_userdata( $o['owner_id'] ) ) ) {
					$to[] = $u->user_email;
				}
				$to[] = soko_setting( 'notify_email' );
				soko_mail( array_filter( $to ), 'Closes in ' . $d . ' days: ' . $o['title'], $o['title'] . "\nBuyer: " . $o['buyer'] . "\nCloses: " . date_i18n( 'l j F Y, H:i', strtotime( $o['closes'] ) ) . "\n\nOpen the Radar in the Desk to finish the bid." );
			}
		}
		if ( '1' === current_time( 'N' ) ) {
			$new  = $wpdb->get_results( $wpdb->prepare( "SELECT title, buyer, fit, closes FROM $T WHERE created >= %s AND fit >= 50 ORDER BY fit DESC LIMIT 10", gmdate( 'Y-m-d', strtotime( '-7 days', current_time( 'timestamp' ) ) ) ), ARRAY_A ); // phpcs:ignore
			$soon = $wpdb->get_results( $wpdb->prepare( "SELECT title, closes FROM $T WHERE status IN ('Reviewing','Bidding') AND closes BETWEEN %s AND %s ORDER BY closes", soko_now(), gmdate( 'Y-m-d H:i:s', strtotime( '+7 days', current_time( 'timestamp' ) ) ) ), ARRAY_A ); // phpcs:ignore
			$exp  = $wpdb->get_col( $wpdb->prepare( 'SELECT name FROM ' . soko_t( 'licences' ) . ' WHERE expires IS NOT NULL AND expires < %s', gmdate( 'Y-m-d', strtotime( '+30 days', current_time( 'timestamp' ) ) ) ) ); // phpcs:ignore
			$txt  = "Radar this week\n\nGood matches found in the last 7 days:\n" . ( $new ? implode( "\n", array_map( function ( $o ) { return '- ' . $o['title'] . ' (' . $o['buyer'] . ', fit ' . $o['fit'] . ')'; }, $new ) ) : '- none' );
			$txt .= "\n\nBids closing this week:\n" . ( $soon ? implode( "\n", array_map( function ( $o ) { return '- ' . $o['title'] . ', ' . date_i18n( 'D j M', strtotime( $o['closes'] ) ); }, $soon ) ) : '- none' );
			$txt .= "\n\nDocuments expiring within 30 days:\n" . ( $exp ? '- ' . implode( "\n- ", $exp ) : '- none' );
			Soko_Cron::notify( 'Radar: this week', $txt );
		}
	}
}
