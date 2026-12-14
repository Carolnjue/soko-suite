<?php
/**
 * PDFs for operations: job sheet, job report, installation card and label, supplier debit note,
 * delivery note, expense claim and equipment sign-out record.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Ops_PDF {

	const NAVY = array( 15, 37, 84 );
	const LINE = array( 207, 211, 221 );
	const TINT = array( 243, 244, 247 );

	private static function t( $s ) {
		return Soko_PDF::t( $s );
	}

	private static function rgb( $pdf, $c, $w = 'text' ) {
		Soko_PDF::color( $pdf, $c, $w );
	}

	/** A4 page with the letterhead and the certification strip. */
	private static function page( $title, $right ) {
		$s   = Soko_Settings::all();
		$pdf = new Soko_PDF_Doc( 'P', 'mm', 'A4' );
		$pdf->foot = $s['business'] . ' · ' . $s['tagline'];
		$pdf->AliasNbPages();
		$pdf->SetMargins( 15, 12, 15 );
		$certs = array();
		foreach ( preg_split( '/\r?\n/', (string) soko_setting( 'certifications', '' ) ) as $cl ) {
			$cp = array_map( 'trim', explode( '|', $cl, 2 ) );
			if ( '' !== $cp[0] ) {
				$certs[] = array( $cp[0], isset( $cp[1] ) ? $cp[1] : '' );
			}
		}
		$pdf->certs    = array_slice( $certs, 0, 4 );
		$pdf->certline = $pdf->certs ? (string) soko_setting( 'cert_line', '' ) : '';
		$pdf->SetAutoPageBreak( true, $pdf->certs ? 47 : 20 );
		$pdf->AddPage();
		Soko_PDF::head( $pdf, $title, $right, array( 'legal' => $s['legal_name'], 'website' => $s['website'] ) );
		return $pdf;
	}

	private static function h( $pdf, $text ) {
		if ( $pdf->GetY() > $pdf->GetPageHeight() - ( self::$tight ? 60 : 70 ) ) {
			$pdf->AddPage();
		}
		$pdf->Ln( self::$tight ? 1 : 2 );
		$pdf->SetFont( 'Helvetica', 'B', 10.5 );
		self::rgb( $pdf, Soko_PDF::BLUE );
		$pdf->Cell( 0, self::$tight ? 5.5 : 6, self::t( $text ), 0, 1 );
		self::rgb( $pdf, self::LINE, 'draw' );
		$pdf->Line( 15, $pdf->GetY(), 195, $pdf->GetY() );
		$pdf->Ln( self::$tight ? 1 : 2 );
		self::rgb( $pdf, Soko_PDF::INK );
	}

	/** Label/value pairs in two columns. */
	private static function pairs( $pdf, $pairs ) {
		$pairs = array_values( array_filter( $pairs, function ( $p ) { return '' !== trim( (string) $p[1] ); } ) );
		$col   = 0;
		$y0    = $pdf->GetY();
		$rowh  = 0;
		foreach ( $pairs as $i => $p ) {
			$x = 15 + $col * 92;
			$pdf->SetXY( $x, $y0 );
			$pdf->SetFont( 'Helvetica', '', 7.5 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->Cell( 88, 4, self::t( strtoupper( $p[0] ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->MultiCell( 88, 4.6, self::t( $p[1] ), 0, 'L' );
			$rowh = max( $rowh, $pdf->GetY() - $y0 );
			if ( 1 === $col || $i === count( $pairs ) - 1 ) {
				$y0   += $rowh + 2;
				$rowh = 0;
				$col  = 0;
			} else {
				$col = 1;
			}
		}
		$pdf->SetY( $y0 );
	}

	/** A simple table. $w column widths in mm (sum 180), $al alignments. */
	private static function table( $pdf, $head, $rows, $w, $al = array() ) {
		$pdf->SetFont( 'Helvetica', 'B', 8.5 );
		self::rgb( $pdf, self::NAVY, 'fill' );
		$pdf->SetTextColor( 255, 255, 255 );
		foreach ( $head as $i => $c ) {
			$pdf->Cell( $w[ $i ], 7, self::t( $c ), 0, 0, isset( $al[ $i ] ) ? $al[ $i ] : 'L', true );
		}
		$pdf->Ln();
		$pdf->SetFont( 'Helvetica', '', 9 );
		self::rgb( $pdf, Soko_PDF::INK );
		self::rgb( $pdf, self::LINE, 'draw' );
		foreach ( $rows as $n => $r ) {
			if ( $pdf->GetY() > $pdf->GetPageHeight() - 58 ) {
				$pdf->AddPage();
			}
			$y = $pdf->GetY();
			$h = self::$tight ? 5.6 : 6.5;
			foreach ( $r as $i => $c ) {
				$lines = max( 1, (int) ceil( $pdf->GetStringWidth( self::t( $c ) ) / max( 1, $w[ $i ] - 3 ) ) );
				$h     = max( $h, $lines * 4.6 + ( self::$tight ? 1 : 2 ) );
			}
			if ( $n % 2 ) {
				self::rgb( $pdf, self::TINT, 'fill' );
				$pdf->Rect( 15, $y, 180, $h, 'F' );
			}
			$x = 15;
			foreach ( $r as $i => $c ) {
				$pdf->SetXY( $x + 1, $y + 1 );
				$pdf->MultiCell( $w[ $i ] - 2, 4.6, self::t( $c ), 0, isset( $al[ $i ] ) ? $al[ $i ] : 'L' );
				$x += $w[ $i ];
			}
			$pdf->SetY( $y + $h );
			$pdf->Line( 15, $y + $h, 195, $y + $h );
		}
		$pdf->Ln( 2 );
	}

	private static function para( $pdf, $text, $size = 9.5 ) {
		$pdf->SetFont( 'Helvetica', '', $size );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->MultiCell( 180, 5, self::t( $text ), 0, 'L' );
		$pdf->Ln( 1 );
	}

	/** Local path for an uploads URL (photos, signatures), or '' if it is not a JPEG/PNG we can read. */
	private static function local( $url ) {
		$url = soko_abs( (string) $url );
		$up  = wp_upload_dir();
		if ( 0 !== strpos( $url, $up['baseurl'] ) ) {
			return '';
		}
		$f = $up['basedir'] . substr( $url, strlen( $up['baseurl'] ) );
		return ( file_exists( $f ) && preg_match( '/\.(jpe?g|png)$/i', $f ) ) ? $f : '';
	}

	private static function img( $pdf, $file, $x, $y, $w, $h ) {
		try {
			$sz = @getimagesize( $file ); // phpcs:ignore
			if ( ! $sz ) {
				return false;
			}
			$r  = min( $w / $sz[0], $h / $sz[1] );
			$iw = $sz[0] * $r;
			$ih = $sz[1] * $r;
			$pdf->Image( $file, $x + ( $w - $iw ) / 2, $y + ( $h - $ih ) / 2, $iw, $ih );
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	private static function photos( $pdf, $list, $label ) {
		$files = array();
		foreach ( (array) $list as $p ) {
			$f = self::local( is_array( $p ) ? $p['url'] : $p );
			if ( $f ) {
				$files[] = array( $f, is_array( $p ) && ! empty( $p['at'] ) ? date_i18n( 'j M Y H:i', strtotime( $p['at'] ) ) : '' );
			}
		}
		if ( ! $files ) {
			return;
		}
		self::h( $pdf, $label );
		$x = 15;
		$y = $pdf->GetY();
		if ( $y > $pdf->GetPageHeight() - 90 ) {
			$pdf->AddPage();
			$y = $pdf->GetY();
		}
		foreach ( array_slice( $files, 0, 8 ) as $i => $f ) {
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, 43, 33 );
			self::img( $pdf, $f[0], $x + 0.5, $y + 0.5, 42, 32 );
			if ( $f[1] ) {
				$pdf->SetXY( $x, $y + 33.5 );
				$pdf->SetFont( 'Helvetica', '', 6.5 );
				self::rgb( $pdf, Soko_PDF::SOFT );
				$pdf->Cell( 43, 3, self::t( $f[1] ), 0, 0, 'C' );
			}
			$x += 45.6;
			if ( 3 === $i % 4 ) {
				$x  = 15;
				$y += 39;
			}
		}
		$pdf->SetY( $y + ( 0 === count( $files ) % 4 ? 0 : 39 ) );
	}

	private static function signatures( $pdf, $sh ) {
		$bh = self::$tight ? 19 : 26;
		if ( $pdf->GetY() > $pdf->GetPageHeight() - 50 - ( $bh + ( self::$tight ? 9 : 15 ) ) ) { // heading and boxes stay together above the certification strip
			$pdf->AddPage();
		}
		self::h( $pdf, 'The above has been installed and completed successfully' );
		$y = $pdf->GetY();
		foreach ( array( array( 'Client', 'client_sig', 'client_name' ), array( 'Technician', 'tech_sig', 'tech_name' ) ) as $i => $s ) {
			$x = 15 + $i * 92;
			self::rgb( $pdf, self::TINT, 'fill' );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, 88, $bh, 'DF' );
			$sl = $bh - 10.5;
			$f = ! empty( $sh[ $s[1] ] ) ? self::local( $sh[ $s[1] ] ) : '';
			if ( $f ) {
				self::img( $pdf, $f, $x + 4, $y + 1.5, 80, $sl - 2.5 );
			}
			$pdf->Line( $x + 4, $y + $sl, $x + 84, $y + $sl );
			$pdf->SetXY( $x + 4, $y + $sl + 1 );
			$pdf->SetFont( 'Helvetica', 'B', 9 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 80, 4.5, self::t( $s[0] . ( ! empty( $sh[ $s[2] ] ) ? ': ' . $sh[ $s[2] ] : '' ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->Cell( 80, 4, self::t( 0 === $i && ! empty( $sh['signed_at'] ) ? 'Signed ' . date_i18n( 'j M Y H:i', strtotime( $sh['signed_at'] ) ) : 'Name, signature and date' ), 0, 2 );
		}
		$pdf->SetY( $y + $bh + 2 );
	}

	private static function customer( $j ) {
		return $j['customer_id'] ? Soko_Ledger::customer( (int) $j['customer_id'] ) : null;
	}

	/* ------------------------------------------------------------ job sheet */

	/** The signed job sheet. With an empty sheet it is the printable paper version for sites with no phone. */
	public static $tight = false;

	/** Kept to one page where it can be: if it runs over, it is laid out again with tighter spacing. */
	public static function sheet( $j ) {
		self::$tight = false;
		$out = self::sheet_inner( $j, $pages );
		if ( $pages > 1 ) {
			self::$tight = true;
			$out = self::sheet_inner( $j, $pages );
			self::$tight = false;
		}
		return $out;
	}

	private static function sheet_inner( $j, &$pages ) {
		$sh  = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		$c   = self::customer( $j );
		$pdf = self::page( 'Job card', array( 'Job card no. JOB-' . $j['id'], 'Date ' . date_i18n( 'j M Y', strtotime( $j['date'] ? $j['date'] : soko_today() ) ) ) );
		self::pairs( $pdf, array(
			array( 'Client', $c ? $c['name'] : '' ),
			array( 'Phone', $c ? soko_phone_display( $c['phone'] ) : '' ),
			array( 'Site', $j['location'] ),
			array( 'System', trim( $j['title'] . ( $j['size'] && false === stripos( $j['title'], trim( $j['size'] ) ) ? ', ' . $j['size'] : '' ) ) ),
			array( 'Technicians', $j['techs'] ),
			array( 'Requested by', ! empty( $sh['requested_by'] ) ? $sh['requested_by'] : ( empty( $sh['signed_at'] ) ? '______________________________' : '' ) ),
			array( 'Arrived on site', ! empty( $sh['arrived'] ) ? date_i18n( 'j M Y H:i', strtotime( $sh['arrived'] ) ) : '' ),
		) );
		self::h( $pdf, 'Work description' );
		if ( ! empty( $sh['work'] ) ) {
			self::para( $pdf, $sh['work'] );
		} else {
			self::rgb( $pdf, self::LINE, 'draw' );
			for ( $i = 0; $i < ( self::$tight ? 2 : 4 ); $i++ ) {
				$pdf->Ln( self::$tight ? 6 : 6.5 );
				$pdf->Line( 15, $pdf->GetY(), 195, $pdf->GetY() );
			}
			$pdf->Ln( 3 );
		}
		$done  = array_map( 'strval', (array) soko_json( $j['checklist'] ) );
		$items = (array) soko_setting( 'checklist', array() );
		if ( $done ) {
			// Two items per row, so the card stays on one page.
			$rows  = array();
			$items = array_values( $items );
			for ( $k = 0; $k < count( $items ); $k += 2 ) {
				$a = $items[ $k ];
				$b = isset( $items[ $k + 1 ] ) ? $items[ $k + 1 ] : '';
				$rows[] = array( $a, in_array( (string) $a, $done, true ) ? 'Done' : '', $b, '' !== $b && in_array( (string) $b, $done, true ) ? 'Done' : '' );
			}
			if ( $rows ) {
				self::h( $pdf, 'Checklist' );
				self::table( $pdf, array( 'Item', 'Done', 'Item', 'Done' ), $rows, array( 70, 20, 70, 20 ), array( 'L', 'C', 'L', 'C' ) );
			}
		}
		$ser = isset( $sh['serials'] ) ? (array) $sh['serials'] : array();
		$rd  = isset( $sh['readings'] ) ? (array) $sh['readings'] : array();
		if ( ! $ser && ! $rd ) {
			// Paper version: both lists side by side, to be filled in by hand.
			self::h( $pdf, 'Serial numbers and test readings' );
			self::table( $pdf, array( 'Item', 'Serial number', 'Check at handover', 'Reading' ), array( array( 'Inverter', '', 'Battery state of charge', '' ), array( 'Batteries', '', 'Inverter settings, earthing', '' ), array( 'Panels', '', 'PV voltage / current', '' ) ), array( 26, 64, 50, 40 ) );
		} else {
			self::h( $pdf, 'Serial numbers' );
			self::table( $pdf, array( 'Item', 'Serial number' ), array_map( function ( $r ) { return array( $r['item'], $r['value'] ); }, $ser ), array( 80, 100 ) );
			if ( $rd ) {
				self::h( $pdf, 'Test readings at handover' );
				self::table( $pdf, array( 'Check', 'Reading' ), array_map( function ( $r ) { return array( $r['item'], $r['value'] ); }, $rd ), array( 80, 100 ) );
			}
		}
		$held = Soko_Ops::held( (int) $j['id'] );
		if ( $held ) {
			self::h( $pdf, 'Materials used' );
			$rows = array();
			foreach ( $held as $h ) {
				$rows[] = array( $h['name'], soko_num( $h['issued'] ), soko_num( $h['returned'] ), soko_num( $h['qty'] ) );
			}
			self::table( $pdf, array( 'Item', 'Issued', 'Returned', 'Used' ), $rows, array( 105, 25, 25, 25 ), array( 'L', 'R', 'R', 'R' ) );
		}
		self::photos( $pdf, isset( $sh['before'] ) ? $sh['before'] : array(), 'Before' );
		self::photos( $pdf, isset( $sh['after'] ) ? $sh['after'] : array(), 'After' );
		$paper = empty( $sh['signed_at'] );
		if ( ! empty( $sh['comment'] ) || $paper ) {
			self::h( $pdf, 'Client comment' );
		}
		if ( ! empty( $sh['comment'] ) ) {
			self::para( $pdf, $sh['comment'] );
		} elseif ( $paper ) {
			self::rgb( $pdf, self::LINE, 'draw' );
			for ( $i = 0; $i < ( self::$tight ? 1 : 2 ); $i++ ) {
				$pdf->Ln( self::$tight ? 6 : 6.5 );
				$pdf->Line( 15, $pdf->GetY(), 195, $pdf->GetY() );
			}
			$pdf->Ln( 3 );
		}
		self::signatures( $pdf, $sh );
		self::paylines( $pdf );
		$pages = $pdf->PageNo();
		return $pdf->Output( 'S' );
	}

	/** Bank and paybill, as on the office's own job card. */
	private static function paylines( $pdf ) {
		$b  = (array) soko_setting( 'bank', array() );
		$ln = array();
		if ( ! empty( $b['account'] ) ) {
			$ln[] = 'Bank: ' . $b['name'] . '  ·  Account name: ' . $b['account_name'] . '  ·  Account no. ' . $b['account'];
		}
		if ( ! empty( $b['paybill'] ) ) {
			$ln[] = 'M-Pesa Paybill: ' . $b['paybill'] . ( ! empty( $b['paybill_account'] ) ? '  ·  Account no. ' . $b['paybill_account'] : '' );
		}
		if ( ! $ln ) {
			return;
		}
		// Sits just above the certification strip, as on the paper card, without starting a new page.
		$top = $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) - 4.6 * count( $ln ) - 1;
		if ( $pdf->GetY() > $top ) {
			// Tight on space: close up under the signatures if the lines still clear the strip.
			if ( $pdf->GetY() + 4.2 * count( $ln ) <= $pdf->GetPageHeight() - ( $pdf->certs ? 46 : 19 ) ) {
				$top = $pdf->GetY();
			} else {
				$pdf->AddPage();
			}
		}
		$pdf->SetAutoPageBreak( false );
		$pdf->SetY( $top );
		$pdf->SetFont( 'Helvetica', 'B', 8.5 );
		self::rgb( $pdf, Soko_PDF::INK );
		foreach ( $ln as $l ) {
			$pdf->Cell( 180, 4.6, self::t( $l ), 0, 1, 'C' );
		}
		$pdf->SetAutoPageBreak( true, $pdf->certs ? 47 : 20 );
	}

	/* ------------------------------------------------------------ job report */

	/** The whole job as one report: timeline, documents, materials, costing, incidents, reviews. Internal. */
	public static function job_report( $j ) {
		$c    = self::customer( $j );
		$docs = Soko_Ops::job_docs( $j );
		$cost = Soko_Ops::costing( $j );
		$pdf  = self::page( 'Job report', array( 'JOB-' . $j['id'], $j['completed'] ? 'Completed ' . date_i18n( 'j M Y', strtotime( $j['completed'] ) ) : 'Stage: ' . $j['stage'], 'Internal' ) );
		self::pairs( $pdf, array(
			array( 'Job', $j['title'] ),
			array( 'Client', $c ? $c['name'] : '' ),
			array( 'Site', $j['location'] ),
			array( 'System size', $j['size'] ? $j['size'] : ( (float) $j['kva'] > 0 ? soko_num( $j['kva'] ) . ' kVA' : '' ) ),
			array( 'Technicians', $j['techs'] ),
			array( 'Scheduled', $j['date'] ? date_i18n( 'j M Y', strtotime( $j['date'] ) ) : '' ),
		) );
		self::h( $pdf, 'Expected against actual (KES, excluding VAT)' );
		$m = function ( $n ) { return number_format( (float) $n, 0, '.', ',' ); };
		self::table( $pdf, array( '', 'Expected', 'Actual', 'Difference' ), array(
			array( 'Agreed price', $m( $cost['agreed'] ), $m( $cost['agreed'] ), '' ),
			array( 'Materials', $m( $cost['expected']['materials'] ), $m( $cost['actual']['materials'] + $cost['actual']['direct'] ), $m( $cost['actual']['materials'] + $cost['actual']['direct'] - $cost['expected']['materials'] ) ),
			array( 'Labour', $m( $cost['expected']['labour'] ), $m( $cost['actual']['labour'] ), $m( $cost['actual']['labour'] - $cost['expected']['labour'] ) ),
			array( 'Transport and other job expenses', '', $m( $cost['actual']['expenses'] ), '' ),
			array( 'Damage and losses', '', $m( $cost['actual']['losses'] ), '' ),
			array( 'Profit', $m( $cost['expected_profit'] ), $m( $cost['actual_profit'] ), $m( $cost['variance'] ) ),
			array( 'Margin', $cost['agreed'] > 0 ? round( $cost['expected_profit'] / $cost['agreed'] * 100, 1 ) . '%' : '', $cost['margin_pct'] . '%', '' ),
		), array( 75, 35, 35, 35 ), array( 'L', 'R', 'R', 'R' ) );
		if ( $docs ) {
			self::h( $pdf, 'Quotations and invoices' );
			$rows = array();
			foreach ( $docs as $d ) {
				$rows[] = array( $d['number'], 'quote' === $d['type'] ? 'Quotation' : 'Invoice', date_i18n( 'j M Y', strtotime( $d['date'] ) ), ucfirst( $d['status'] ), ( $d['currency'] && 'KES' !== $d['currency'] ? $d['currency'] . ' ' : '' ) . $m( $d['total'] ), 'invoice' === $d['type'] ? $m( $d['paid'] ) : '' );
			}
			self::table( $pdf, array( 'Number', 'Type', 'Date', 'Status', 'Total', 'Paid' ), $rows, array( 34, 26, 28, 30, 32, 30 ), array( 'L', 'L', 'L', 'L', 'R', 'R' ) );
		}
		$held = Soko_Ops::held( (int) $j['id'] );
		if ( $held ) {
			self::h( $pdf, 'Materials' );
			$rows = array();
			foreach ( $held as $h ) {
				$rows[] = array( $h['name'], soko_num( $h['issued'] ), soko_num( $h['returned'] ), soko_num( $h['qty'] ), $m( $h['value'] ) );
			}
			self::table( $pdf, array( 'Item', 'Issued', 'Returned', 'Used', 'Cost' ), $rows, array( 90, 22, 22, 22, 24 ), array( 'L', 'R', 'R', 'R', 'R' ) );
		}
		if ( $cost['expense_rows'] ) {
			self::h( $pdf, 'Job expenses' );
			$rows = array();
			foreach ( $cost['expense_rows'] as $e ) {
				$rows[] = array( date_i18n( 'j M', strtotime( $e['date'] ) ), $e['category'], $e['description'], $e['reference'], $m( $e['amount'] ) );
			}
			self::table( $pdf, array( 'Date', 'Category', 'Details', 'Code', 'Amount' ), $rows, array( 20, 38, 64, 32, 26 ), array( 'L', 'L', 'L', 'L', 'R' ) );
		}
		$inc = Soko_Ops::incident_rows( array( 'job_id' => (int) $j['id'] ) );
		if ( $inc ) {
			self::h( $pdf, 'Damage and loss' );
			self::table( $pdf, array( 'Date', 'What', 'Details', 'Outcome' ), array_map( function ( $i ) { return array( date_i18n( 'j M', strtotime( $i['date'] ) ), $i['label'], $i['note'], $i['status'] ); }, $inc ), array( 20, 50, 75, 35 ) );
		}
		self::h( $pdf, 'Timeline' );
		$rows = array();
		foreach ( Soko_Ops::timeline( $j, $docs ) as $t ) {
			$rows[] = array( $t['at'] ? date_i18n( 'j M Y H:i', strtotime( $t['at'] ) ) : '', $t['text'], isset( $t['who'] ) ? $t['who'] : '' );
		}
		self::table( $pdf, array( 'When', 'What happened', 'By' ), $rows, array( 36, 112, 32 ) );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ installation card and label */

	/** A6 handover card (105 x 148 mm, for 300 gsm card): system, warranties and the QR to the installation page. */
	public static function card( $j, $ins ) {
		global $wpdb;
		$s   = Soko_Settings::all();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT data FROM ' . soko_t( 'installs' ) . ' WHERE code = %s', $ins['code'] ), ARRAY_A ); // phpcs:ignore
		$d   = soko_json( $row ? $row['data'] : '' );
		$pdf = new Soko_PDF_Doc( 'P', 'mm', array( 105, 148 ) );
		$pdf->nofoot = true;
		$pdf->SetAutoPageBreak( false );
		$pdf->SetMargins( 8, 8, 8 );
		$pdf->AddPage();
		self::rgb( $pdf, self::NAVY, 'fill' );
		$pdf->Rect( 0, 0, 105, 30, 'F' );
		self::rgb( $pdf, Soko_PDF::SUN, 'fill' );
		$pdf->Rect( 0, 30, 105, 1.4, 'F' );
		$pdf->SetFillColor( 255, 255, 255 );
		$pdf->Rect( 8, 7, 40, 16, 'F' );
		self::img( $pdf, Soko_PDF::logo(), 9, 8, 38, 14 );
		$pdf->SetTextColor( 255, 255, 255 );
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		$pdf->SetXY( 50, 9 );
		$pdf->Cell( 47, 5, 'Your installation', 0, 2, 'R' );
		$pdf->SetFont( 'Helvetica', '', 7.5 );
		$pdf->Cell( 47, 4, self::t( 'Installed ' . date_i18n( 'j M Y', strtotime( $d['installed'] ) ) ), 0, 2, 'R' );
		$pdf->Cell( 47, 4, 'JOB-' . $j['id'], 0, 2, 'R' );
		$pdf->SetXY( 8, 36 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->SetFont( 'Helvetica', 'B', 12 );
		$pdf->MultiCell( 89, 5.5, self::t( $d['system'] ), 0, 'L' );
		$pdf->SetFont( 'Helvetica', '', 8.5 );
		self::rgb( $pdf, Soko_PDF::SOFT );
		$size = $d['size'] && false === stripos( (string) $d['system'], trim( (string) $d['size'] ) ) ? $d['size'] : '';
		$pdf->Cell( 89, 4.5, self::t( trim( $size . ( $d['site'] ? ' · ' . strtok( $d['site'], ',' ) : '' ), ' ·' ) ), 0, 1 );
		$pdf->Ln( 2 );
		$pdf->SetFont( 'Helvetica', 'B', 8 );
		self::rgb( $pdf, Soko_PDF::BLUE );
		$pdf->Cell( 89, 5, 'WARRANTY', 0, 1 );
		$rows = array();
		if ( ! empty( $d['workmanship'] ) ) {
			$rows[] = array( 'Workmanship warranty (Dynamic Smart Systems)', $d['workmanship']['warranty'], $d['workmanship']['until'] );
		}
		foreach ( array_slice( array_values( array_filter( (array) $d['components'], function ( $p ) { return '' !== trim( (string) $p['warranty'] ); } ) ), 0, 5 ) as $p ) {
			$rows[] = array( $p['item'] . ' (manufacturer)', $p['warranty'], $p['until'] );
		}
		foreach ( $rows as $i => $r ) {
			$y = $pdf->GetY();
			if ( $i % 2 ) {
				self::rgb( $pdf, self::TINT, 'fill' );
				$pdf->Rect( 8, $y, 89, 8.6, 'F' );
			}
			$pdf->SetXY( 9, $y + 0.8 );
			$pdf->SetFont( 'Helvetica', '', 7.4 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 60, 3.6, self::t( mb_strimwidth( $r[0], 0, 52, '...' ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', 'B', 7.4 );
			$pdf->Cell( 60, 3.6, self::t( $r[1] ? $r[1] : '-' ), 0, 0 );
			$pdf->SetXY( 69, $y + 2.4 );
			$pdf->SetFont( 'Helvetica', '', 7.2 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->Cell( 27, 3.6, self::t( $r[2] ? 'until ' . date_i18n( 'M Y', strtotime( $r[2] ) ) : '' ), 0, 0, 'R' );
			$pdf->SetY( $y + 8.6 );
		}
		$ser = array_slice( (array) ( isset( $d['serials'] ) ? $d['serials'] : array() ), 0, 3 );
		if ( $ser && $pdf->GetY() < 92 ) {
			$pdf->Ln( 2 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( 89, 5, 'SERIAL NUMBERS', 0, 1 );
			foreach ( $ser as $r ) {
				$pdf->SetFont( 'Helvetica', '', 7.4 );
				self::rgb( $pdf, Soko_PDF::INK );
				$pdf->Cell( 40, 4.2, self::t( $r['item'] ), 0, 0 );
				$pdf->SetFont( 'Helvetica', 'B', 7.4 );
				$pdf->Cell( 49, 4.2, self::t( $r['value'] ), 0, 1, 'R' );
			}
		}
		// QR and instructions
		$qy = 108;
		Soko_QR::draw( $pdf, $ins['url'], 8, $qy, 32 );
		$pdf->SetXY( 44, $qy + 2 );
		$pdf->SetFont( 'Helvetica', 'B', 9.5 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->MultiCell( 53, 4.6, 'Scan for your warranty, service history and to report a problem.', 0, 'L' );
		$pdf->SetX( 44 );
		$pdf->SetFont( 'Helvetica', '', 8 );
		self::rgb( $pdf, Soko_PDF::SOFT );
		$pdf->MultiCell( 53, 4, self::t( 'The same code is on the label on your inverter. Or call us on ' . $s['phone'] . '.' ), 0, 'L' );
		self::rgb( $pdf, self::NAVY, 'fill' );
		$pdf->Rect( 0, 141, 105, 7, 'F' );
		$pdf->SetXY( 0, 142.3 );
		$pdf->SetTextColor( 255, 255, 255 );
		$pdf->SetFont( 'Helvetica', 'B', 8 );
		$pdf->Cell( 105, 4.4, self::t( $s['phone'] . '   ·   ' . $s['website'] ), 0, 0, 'C' );
		return $pdf->Output( 'S' );
	}

	/** System label for the inverter or distribution board: 50 x 30 mm, printed on weatherproof vinyl. */
	public static function sticker( $j, $ins ) {
		$s   = Soko_Settings::all();
		$pdf = new Soko_PDF_Doc( 'L', 'mm', array( 30, 50 ) );
		$pdf->nofoot = true;
		$pdf->SetAutoPageBreak( false );
		$pdf->SetMargins( 0, 0, 0 );
		$pdf->AddPage();
		self::rgb( $pdf, self::NAVY, 'fill' );
		$pdf->Rect( 0, 0, 50, 30, 'F' );
		$pdf->SetFillColor( 255, 255, 255 );
		$pdf->Rect( 1.5, 1.5, 24, 24, 'F' );
		Soko_QR::draw( $pdf, $ins['url'], 2, 2, 23 );
		$pdf->SetTextColor( 255, 255, 255 );
		$pdf->SetXY( 27, 2.6 );
		$pdf->SetFont( 'Helvetica', 'B', 6.6 );
		$pdf->MultiCell( 21.5, 2.9, 'Scan for warranty and support', 0, 'L' );
		$pdf->SetX( 27 );
		$pdf->SetFont( 'Helvetica', '', 5.4 );
		$pdf->Cell( 21.5, 3, 'JOB-' . $j['id'], 0, 2 );
		$pdf->SetFont( 'Helvetica', 'B', 5.6 );
		$pdf->SetXY( 27, 17.5 );
		$pdf->MultiCell( 21.5, 2.7, self::t( 'Support 24/7' . "\n" . $s['phone'] ), 0, 'L' );
		self::rgb( $pdf, Soko_PDF::SUN, 'fill' );
		$pdf->Rect( 0, 27, 50, 3, 'F' );
		self::rgb( $pdf, self::NAVY );
		$pdf->SetFont( 'Helvetica', 'B', 5 );
		$pdf->SetXY( 0, 27.4 );
		$pdf->Cell( 50, 2.2, self::t( strtoupper( $s['business'] ) ), 0, 0, 'C' );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ supplier debit note */

	public static function debit_note( $i ) {
		$s   = Soko_Settings::all();
		$sup = Soko_Ledger::supplier( (int) $i['supplier_id'] );
		$pdf = self::page( 'Debit note', array( 'DN-' . str_pad( $i['id'], 4, '0', STR_PAD_LEFT ), 'Date ' . date_i18n( 'j M Y', strtotime( $i['date'] ) ), $i['po'] ? 'Your delivery against ' . $i['po'] : '' ) );
		self::pairs( $pdf, array(
			array( 'To', $sup ? $sup['name'] : '' ),
			array( 'Contact', $sup ? trim( $sup['contact'] . ' ' . soko_phone_display( $sup['phone'] ) ) : '' ),
			array( 'Our order', $i['po'] ),
			array( 'Reason', $i['label'] ),
		) );
		self::h( $pdf, 'Items' );
		$unit = (float) $i['qty'] > 0 ? (float) $i['cost'] / (float) $i['qty'] : (float) $i['cost'];
		self::table( $pdf, array( 'Item', 'Quantity', 'Unit cost', 'Amount' ), array( array( $i['product'] ? $i['product'] : $i['equipment'], soko_num( $i['qty'] ), soko_money_exact( $unit ), soko_money_exact( $i['cost'] ) ) ), array( 90, 25, 32, 33 ), array( 'L', 'R', 'R', 'R' ) );
		self::h( $pdf, 'What happened' );
		self::para( $pdf, $i['note'] );
		$f = $i['photo'] ? self::local( $i['photo'] ) : '';
		if ( $f ) {
			self::img( $pdf, $f, 15, $pdf->GetY() + 2, 70, 50 );
			$pdf->SetY( $pdf->GetY() + 56 );
		}
		self::h( $pdf, 'What we ask' );
		self::para( $pdf, 'Please replace the items or send us a credit note for ' . soko_money_exact( $i['cost'] ) . ' against ' . ( $i['po'] ? $i['po'] : 'this delivery' ) . '. The items are kept for you to collect or inspect.' );
		$pdf->Ln( 6 );
		$pdf->SetFont( 'Helvetica', '', 9 );
		$pdf->Cell( 0, 5, self::t( wp_get_current_user()->display_name . ', ' . $s['business'] ), 0, 1 );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ delivery note */

	/** Delivery note for an order: items and quantities, no prices; the receiver signs. */
	public static function delivery_note( $d ) {
		$c   = $d['customer_id'] ? Soko_Ledger::customer( (int) $d['customer_id'] ) : null;
		$pdf = self::page( 'Delivery note', array( 'For ' . $d['number'], 'Date ' . date_i18n( 'j M Y' ) ) );
		self::pairs( $pdf, array(
			array( 'Deliver to', $c ? $c['name'] : ( isset( $d['meta']['name'] ) ? $d['meta']['name'] : '' ) ),
			array( 'Phone', $c ? soko_phone_display( $c['phone'] ) : '' ),
			array( 'Address', isset( $d['meta']['address'] ) ? $d['meta']['address'] : ( $c ? $c['address'] : '' ) ),
			array( 'Order', $d['number'] ),
		) );
		self::h( $pdf, 'Items' );
		$rows = array();
		foreach ( (array) $d['lines'] as $n => $l ) {
			$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
			if ( $p && 'product' !== $p['kind'] ) {
				continue;
			}
			$rows[] = array( (string) ( $n + 1 ), ( isset( $l['description'] ) ? $l['description'] : '' ), $p && $p['sku'] ? $p['sku'] : '', soko_num( $l['qty'] ), '' );
		}
		self::table( $pdf, array( '#', 'Item', 'Code', 'Qty', 'Received' ), $rows, array( 10, 100, 30, 20, 20 ), array( 'L', 'L', 'L', 'R', 'C' ) );
		$pdf->Ln( 4 );
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ) );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ expense claim */

	public static function claim( $e ) {
		$u   = get_userdata( (int) $e['claimant'] );
		$pdf = self::page( 'Expense claim', array( 'CLAIM-' . $e['id'], 'Date ' . date_i18n( 'j M Y', strtotime( $e['date'] ) ), $e['status'] ) );
		self::pairs( $pdf, array(
			array( 'Claimed by', $u ? $u->display_name : '' ),
			array( 'Job', isset( $e['job'] ) ? $e['job'] : '' ),
			array( 'Category', $e['category'] ),
			array( 'M-Pesa or receipt code', $e['reference'] ),
			array( 'Details', $e['description'] ),
			array( 'Amount', soko_money_exact( $e['amount'] ) ),
		) );
		$f = $e['receipt'] ? self::local( $e['receipt'] ) : '';
		if ( $f ) {
			self::h( $pdf, 'Receipt' );
			self::img( $pdf, $f, 15, $pdf->GetY(), 90, 80 );
			$pdf->SetY( $pdf->GetY() + 84 );
		}
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ) );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ equipment sign-out record */

	public static function equipment_record( $rows, $title = 'Tools and equipment out' ) {
		$pdf = self::page( 'Equipment record', array( $title, date_i18n( 'j M Y H:i' ) ) );
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array( $r['tag'], $r['name'], $r['holder'] ? $r['holder'] : 'In store', isset( $r['job'] ) ? (string) $r['job'] : '', $r['due'] ? date_i18n( 'j M', strtotime( $r['due'] ) ) . ( ! empty( $r['overdue'] ) ? ' (overdue)' : '' ) : '', $r['cond'] );
		}
		self::table( $pdf, array( 'Tag', 'Item', 'With', 'Job', 'Due back', 'Condition' ), $out, array( 20, 46, 32, 40, 24, 18 ) );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ purchase order */

	public static function purchase_order( $po ) {
		$sup   = Soko_Ledger::supplier( (int) $po['supplier_id'] );
		$items = soko_json( $po['items'] );
		$pdf   = self::page( 'Purchase order', array( $po['number'], 'Date ' . date_i18n( 'j M Y', strtotime( $po['date'] ) ), $po['expected'] ? 'Needed by ' . date_i18n( 'j M Y', strtotime( $po['expected'] ) ) : '' ) );
		self::pairs( $pdf, array(
			array( 'Supplier', $sup ? $sup['name'] : '' ),
			array( 'Contact', $sup ? trim( $sup['contact'] . ' ' . soko_phone_display( $sup['phone'] ) . ' ' . $sup['email'] ) : '' ),
			array( 'Deliver to', soko_setting( 'pickup_address' ) ? soko_setting( 'pickup_address' ) : soko_setting( 'address' ) ),
			array( 'Our reference', $po['number'] ),
		) );
		self::h( $pdf, 'Items' );
		$rows  = array();
		$total = 0;
		foreach ( $items as $n => $l ) {
			$a       = (float) $l['qty'] * (float) $l['cost'];
			$total  += $a;
			$rows[]  = array( (string) ( $n + 1 ), $l['name'], soko_num( $l['qty'] ), soko_money_exact( $l['cost'] ), soko_money_exact( $a ) );
		}
		$rows[] = array( '', 'Total' . ( (float) $po['vat'] > 0 ? ' (including VAT ' . soko_money_exact( $po['vat'] ) . ')' : '' ), '', '', soko_money_exact( $total ) );
		self::table( $pdf, array( '#', 'Item', 'Qty', 'Unit price', 'Amount' ), $rows, array( 10, 90, 20, 30, 30 ), array( 'L', 'L', 'R', 'R', 'R' ) );
		if ( ! empty( $po['notes'] ) ) {
			self::h( $pdf, 'Notes' );
			self::para( $pdf, $po['notes'] );
		}
		self::para( $pdf, 'Please quote ' . $po['number'] . ' on your delivery note and invoice. Items that arrive broken or short are recorded at receiving and claimed with a debit note.', 9 );
		$pdf->Ln( 6 );
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ) );
		return $pdf->Output( 'S' );
	}
}
