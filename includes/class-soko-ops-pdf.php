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
	private static function table( $pdf, $head, $rows, $w, $al = array(), $fs = 9 ) {
		$pdf->SetFont( 'Helvetica', 'B', min( 8.5, $fs ) );
		self::rgb( $pdf, self::NAVY, 'fill' );
		$pdf->SetTextColor( 255, 255, 255 );
		$hy = $pdf->GetY();
		foreach ( $head as $i => $c ) {
			$pdf->Cell( $w[ $i ], 7, self::t( $c ), 0, 0, isset( $al[ $i ] ) ? $al[ $i ] : 'L', true );
		}
		$pdf->Ln();
		if ( self::$grid ) {
			$pdf->SetDrawColor( 70, 86, 120 );
			$pdf->SetLineWidth( 0.1 );
			$gx = 15;
			foreach ( array_slice( $w, 0, -1 ) as $cw ) {
				$gx += $cw;
				$pdf->Line( $gx, $hy, $gx, $hy + 7 );
			}
		}
		$pdf->SetFont( 'Helvetica', '', $fs );
		$lh = $fs < 9 ? 4.1 : 4.6;
		self::rgb( $pdf, Soko_PDF::INK );
		self::rgb( $pdf, self::LINE, 'draw' );
		foreach ( $rows as $n => $r ) {
			if ( $pdf->GetY() > $pdf->GetPageHeight() - 58 ) {
				$pdf->AddPage();
			}
			$y = $pdf->GetY();
			$h = self::$tight ? 5.6 : 6.5;
			foreach ( $r as $i => $c ) {
				$lines = max( 1, Soko_PDF::nb_lines( $pdf, $w[ $i ] - 2, self::t( $c ) ) );
				$h     = max( $h, $lines * $lh + ( self::$tight ? 1 : 2 ) );
			}
			if ( $n % 2 ) {
				self::rgb( $pdf, self::TINT, 'fill' );
				$pdf->Rect( 15, $y, 180, $h, 'F' );
			}
			$x = 15;
			foreach ( $r as $i => $c ) {
				$pdf->SetXY( $x + 1, $y + 1 );
				$pdf->MultiCell( $w[ $i ] - 2, $lh, self::t( $c ), 0, isset( $al[ $i ] ) ? $al[ $i ] : 'L' );
				$x += $w[ $i ];
			}
			$pdf->SetY( $y + $h );
			if ( self::$grid ) {
				// Lines dark enough to survive an office printer, so every cell reads on paper.
				$pdf->SetDrawColor( 196, 201, 212 );
				$pdf->SetLineWidth( 0.1 );
				$gx = 15;
				$pdf->Line( $gx, $y, $gx, $y + $h );
				foreach ( $w as $cw ) {
					$gx += $cw;
					$pdf->Line( $gx, $y, $gx, $y + $h );
				}
				$pdf->Line( 15, $y + $h, 195, $y + $h );
				$pdf->SetLineWidth( 0.2 );
				self::rgb( $pdf, self::LINE, 'draw' );
			} else {
				$pdf->Line( 15, $y + $h, 195, $y + $h );
			}
		}
		$pdf->Ln( 2 );
	}

	private static function para( $pdf, $text, $size = 9.5 ) {
		$pdf->SetFont( 'Helvetica', '', self::$tight ? min( $size, 9 ) : $size );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->MultiCell( 180, self::$tight ? 4.4 : 5, self::t( $text ), 0, 'L' );
		$pdf->Ln( self::$tight ? 0.5 : 1 );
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

	private static function img( $pdf, $file, $x, $y, $w, $h, $bg = array( 255, 255, 255 ) ) {
		try {
			$sz = @getimagesize( $file ); // phpcs:ignore
			if ( ! $sz ) {
				return false;
			}
			$file = self::flat( $file, $sz, $bg );
			$r  = min( $w / $sz[0], $h / $sz[1] );
			$iw = $sz[0] * $r;
			$ih = $sz[1] * $r;
			$pdf->Image( $file, $x + ( $w - $iw ) / 2, $y + ( $h - $ih ) / 2, $iw, $ih );
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * The PDF library cannot draw a PNG with a transparent background, and a scanned
	 * signature or stamp usually is one. Lay it on the colour it will sit on and keep
	 * the flattened copy, so the picture prints instead of silently going missing.
	 */
	private static function flat( $file, $sz, $bg ) {
		if ( IMAGETYPE_PNG !== $sz[2] || ! function_exists( 'imagecreatefrompng' ) ) {
			return $file;
		}
		$h = @fopen( $file, 'rb' ); // phpcs:ignore
		if ( ! $h ) {
			return $file;
		}
		$head = fread( $h, 26 ); // phpcs:ignore
		fclose( $h ); // phpcs:ignore
		if ( strlen( $head ) < 26 || ord( $head[25] ) < 4 ) {
			return $file; // no alpha channel: the library reads it as it is
		}
		$out = trailingslashit( get_temp_dir() ) . 'soko-flat-' . md5( $file . filemtime( $file ) . implode( ',', $bg ) ) . '.png';
		if ( file_exists( $out ) ) {
			return $out;
		}
		$src = @imagecreatefrompng( $file ); // phpcs:ignore
		if ( ! $src ) {
			return $file;
		}
		$dst = imagecreatetruecolor( $sz[0], $sz[1] );
		imagefill( $dst, 0, 0, imagecolorallocate( $dst, $bg[0], $bg[1], $bg[2] ) );
		imagecopy( $dst, $src, 0, 0, 0, 0, $sz[0], $sz[1] );
		imagepng( $dst, $out );
		imagedestroy( $src );
		imagedestroy( $dst );
		return file_exists( $out ) ? $out : $file;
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

	private static function signatures( $pdf, $sh, $heading = 'Sign-off', $labels = array( 'Client', 'Technician' ) ) {
		$bh = self::$tight ? 19 : 26;
		if ( $pdf->GetY() > $pdf->GetPageHeight() - 50 - ( $bh + ( self::$tight ? 9 : 15 ) ) ) { // heading and boxes stay together above the certification strip
			$pdf->AddPage();
		}
		self::h( $pdf, $heading );
		$y = $pdf->GetY();
		foreach ( array( array( $labels[0], 'client_sig', 'client_name' ), array( $labels[1], 'tech_sig', 'tech_name' ) ) as $i => $s ) {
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

	/** Full grid (outer border, column and row lines) on tables that are printed and filled in by hand. */
	public static $grid = false;

	/** Kept to one page where it can be: if it runs over, it is laid out again with tighter spacing. */
	public static function sheet( $j ) {
		self::$tight = false;
		self::$grid  = true;
		$out = self::sheet_inner( $j, $pages );
		if ( $pages > 1 ) {
			self::$tight = true;
			$out = self::sheet_inner( $j, $pages );
			self::$tight = false;
		}
		self::$grid = false;
		return $out;
	}

	private static function sheet_inner( $j, &$pages ) {
		$sh    = is_array( $j['sheet'] ) ? $j['sheet'] : array();
		$c     = self::customer( $j );
		$paper = empty( $sh['signed_at'] ) && empty( $sh['work'] ) && empty( $sh['site_desc'] );
		$dt    = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		$start = ! empty( $sh['started'] ) ? $sh['started'] : ( ! empty( $sh['arrived'] ) ? substr( $sh['arrived'], 0, 10 ) : '' );
		$comm  = ! empty( $sh['commissioned'] ) ? $sh['commissioned'] : '';
		$done  = ! empty( $sh['completed_on'] ) ? $sh['completed_on'] : (string) $j['completed'];
		$right = empty( $j['id'] ) // a blank card to fill in by hand
			? array( 'System installation and commissioning', 'Job card no. ____________', 'Date ____________' )
			: array( 'System installation and commissioning', 'Job card no. JOB-' . $j['id'], 'Date ' . $dt( $done ? $done : ( $j['date'] ? $j['date'] : soko_today() ) ) );
		$right[] = 'Installation started: ' . ( $start ? $dt( $start ) : '____________' );
		$right[] = 'Commissioned: ' . ( $comm ? $dt( $comm ) : '____________' );
		$pdf = self::page( 'Job card', $right );

		// Who the work was done for.
		$place = trim( implode( ', ', array_unique( array_filter( array_map( 'trim', explode( ',', (string) $j['location'] . ( $c && ! empty( $c['county'] ) ? ',' . $c['county'] : '' ) ) ) ) ) ) );
		self::pairs( $pdf, array(
			array( 'To', $c ? $c['name'] : ( ! empty( $sh['client_name'] ) ? $sh['client_name'] : ( $paper ? '______________________________' : '' ) ) ),
			array( 'Phone', $c ? soko_phone_display( $c['phone'] ) : ( ! empty( $sh['client_phone'] ) ? $sh['client_phone'] : ( $paper ? '______________________________' : '' ) ) ),
			array( 'Location', $place ? $place : ( $paper ? '______________________________' : '' ) ),
			array( 'Requested by', ! empty( $sh['requested_by'] ) ? $sh['requested_by'] : '' ),
		) );

		// One row a reader takes in at a glance: who, what, when finished, and its state.
		$label = ! empty( $sh['job_label'] ) ? $sh['job_label'] : trim( preg_replace( '/\s*·\s*(INV|QUO|Q)-?\d+\s*$/u', '', (string) $j['title'] ) . ( $j['size'] && false === stripos( $j['title'], trim( $j['size'] ) ) ? ', ' . $j['size'] : '' ) );
		$state = ! empty( $sh['condition'] ) ? $sh['condition'] : ( $paper ? '' : '' );
		$pdf->Ln( 1 );
		self::table( $pdf, array( 'Technicians', 'Job', 'Completed on', 'Status' ), array( array( $j['techs'] ? $j['techs'] : ( $paper ? ' ' : '' ), $label, $done ? $dt( $done ) : '', $state ) ), array( 48, 66, 30, 36 ), array( 'L', 'L', 'L', 'L' ) );

		// What the client was promised on the quotation (not installation or transport), ticked on site by the team.
		$fr = new WP_REST_Request( 'GET' );
		$fr->set_url_params( array( 'id' => (int) $j['id'] ) );
		$fl = Soko_Ops::file( $fr );
		$fl = is_array( $fl ) ? $fl : array();
		$sc = isset( $sh['site_check'] ) && is_array( $sh['site_check'] ) ? $sh['site_check'] : array();
		$it = array();
		foreach ( isset( $fl['planned'] ) ? (array) $fl['planned'] : array() as $pl ) {
			$it[] = array( $pl['name'] . ( ! empty( $pl['unit'] ) && 'Lot' !== $pl['unit'] ? ' (' . $pl['unit'] . ')' : '' ), soko_num( $pl['qty'] ), isset( $sc[ $pl['key'] ] ) ? 'Yes, ' . strtok( (string) $sc[ $pl['key'] ]['by'], ' ' ) : '' );
		}
		if ( $it ) {
			self::h( $pdf, 'Items delivered to site' );
			// Two items to a row, so the card stays on one page.
			$half = (int) ceil( count( $it ) / 2 );
			$two  = array();
			for ( $i = 0; $i < $half; $i++ ) {
				$r2    = isset( $it[ $i + $half ] ) ? $it[ $i + $half ] : array( '', '', '' );
				$two[] = array( $it[ $i ][0], $it[ $i ][1], $it[ $i ][2], $r2[0], $r2[1], $r2[2] );
			}
			self::table( $pdf, array( 'Item (as quoted)', 'Qty', 'On site', 'Item (as quoted)', 'Qty', 'On site' ), $two, array( 58, 10, 22, 58, 10, 22 ), array( 'L', 'R', 'L', 'L', 'R', 'L' ), 8 );
		}

		$block = function ( $title, $text, $lines ) use ( $pdf, $paper ) {
			if ( '' === trim( (string) $text ) && ! $paper ) {
				return;
			}
			self::h( $pdf, $title );
			if ( '' !== trim( (string) $text ) ) {
				self::para( $pdf, $text );
			} else {
				self::rgb( $pdf, self::LINE, 'draw' );
				for ( $i = 0; $i < ( self::$tight ? max( 1, $lines - 2 ) : $lines ); $i++ ) {
					$pdf->Ln( 6.2 );
					$pdf->Line( 15, $pdf->GetY(), 195, $pdf->GetY() );
				}
				$pdf->Ln( 2 );
			}
		};
		$block( 'Site description', isset( $sh['site_desc'] ) ? $sh['site_desc'] : '', 2 );
		$block( 'Job description and remarks', isset( $sh['work'] ) ? $sh['work'] : '', 4 );
		if ( ! ( $it && self::$tight && '' === trim( (string) ( isset( $sh['solution'] ) ? $sh['solution'] : '' ) ) ) ) {
			$block( 'Solution', isset( $sh['solution'] ) ? $sh['solution'] : '', 2 ); // an installation card with its items needs no blank "Solution" lines
		}

		$ser = isset( $sh['serials'] ) ? (array) $sh['serials'] : array();
		$rd  = isset( $sh['readings'] ) ? (array) $sh['readings'] : array();
		if ( $ser || $rd ) {
			// Serial numbers and handover readings side by side, so the card stays on one page.
			self::h( $pdf, 'Serial numbers and test readings' );
			$rows = array();
			for ( $i = 0; $i < max( count( $ser ), count( $rd ) ); $i++ ) {
				$rows[] = array( isset( $ser[ $i ] ) ? $ser[ $i ]['item'] : '', isset( $ser[ $i ] ) ? $ser[ $i ]['value'] : '', isset( $rd[ $i ] ) ? $rd[ $i ]['item'] : '', isset( $rd[ $i ] ) ? $rd[ $i ]['value'] : '' );
			}
			self::table( $pdf, array( 'Item', 'Serial number', 'Check at handover', 'Reading' ), $rows, array( 34, 56, 50, 40 ) );
		} elseif ( $paper ) {
			self::h( $pdf, 'Serial numbers and test readings' );
			self::table( $pdf, array( 'Item', 'Serial number', 'Check at handover', 'Reading' ), array( array( 'Inverter', '', 'Battery state of charge', '' ), array( 'Batteries', '', 'Earthing and protection', '' ), array( 'Panels', '', 'PV voltage / current', '' ) ), array( 34, 56, 50, 40 ) );
		}

		// Warranty, then the statement both sides sign under.
		$war = ! empty( $sh['warranty_note'] ) ? $sh['warranty_note'] : Soko_Ops::warranty_text( $j );
		if ( $war ) {
			$pdf->Ln( 1.5 );
			$pdf->SetFont( 'Helvetica', 'B', 9.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Write( 4.8, self::t( 'Warranty: ' ) );
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			$pdf->Write( 4.8, self::t( ucfirst( $war ) . '.' ) );
			$pdf->Ln( 6 );
		}
		if ( ! empty( $sh['comment'] ) ) {
			$pdf->SetFont( 'Helvetica', 'I', 9 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->MultiCell( 180, 4.6, self::t( 'Client comment: ' . $sh['comment'] ), 0, 'L' );
			$pdf->Ln( 1 );
		}
		self::signoff( $pdf, $j, $sh, $c, $state );
		$pages = $pdf->PageNo();
		return $pdf->Output( 'S' );
	}

	/** The two sign-off blocks (company signatory and client), with the check QR beside them. */
	private static function signoff( $pdf, $j, $sh, $c, $state ) {
		$bh  = self::$tight ? 22 : 27;
		$vq  = ! empty( $sh['vcode'] );
		if ( $pdf->GetY() + ( self::$tight ? 7.5 : 10 ) + $bh + ( $vq ? 5.5 : 2 ) > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
			$pdf->AddPage();
		}
		$line = in_array( $state, array( '', 'Tested working', 'Working' ), true ) ? 'System installation completed, tested and commissioned' : 'Job status at handover: ' . $state;
		self::h( $pdf, $line );
		$y      = $pdf->GetY();
		$s      = Soko_Settings::all();
		$cname  = ! empty( $sh['client_name'] ) ? $sh['client_name'] : ( $c ? $c['name'] : '' );
		$w      = $vq ? 78 : 88;
		$blocks = array(
			array( 'For ' . $s['legal_name'], ! empty( $sh['dss_name'] ) ? $sh['dss_name'] : (string) soko_setting( 'jc_signatory', '' ), ! empty( $sh['dss_title'] ) ? $sh['dss_title'] : (string) soko_setting( 'jc_signatory_title', 'Technical Director' ), ! empty( $sh['dss_at'] ) && ! empty( $sh['dss_sig'] ) ? $sh['dss_sig'] : '', ! empty( $sh['dss_at'] ) ? $sh['dss_at'] : '' ),
			array( 'For the client' . ( $cname ? ', ' . $cname : '' ), ! empty( $sh['signed_at'] ) ? $cname : '', '', ! empty( $sh['client_sig'] ) ? $sh['client_sig'] : '', ! empty( $sh['signed_at'] ) ? $sh['signed_at'] : '' ),
		);
		foreach ( $blocks as $i => $b ) {
			$x = 15 + $i * ( $w + 4 );
			self::rgb( $pdf, self::TINT, 'fill' );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, $w, $bh, 'DF' );
			$pdf->SetXY( $x + 3, $y + 2 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( $w - 6, 4, self::t( strtoupper( $b[0] ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( $w - 6, 4.6, self::t( 'Name: ' . ( $b[1] ? $b[1] . ( $b[2] ? ', ' . $b[2] : '' ) : '' ) ), 0, 2 );
			$sy = $pdf->GetY();
			$pdf->Cell( 12, 4.6, 'Sign:', 0, 0 );
			$f = $b[3] ? self::local( $b[3] ) : '';
			if ( $f ) {
				self::img( $pdf, $f, $x + 15, $sy, $w - 22, $bh - 18, self::TINT );
			}
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Line( $x + 15, $y + $bh - 7, $x + $w - 4, $y + $bh - 7 );
			$pdf->SetXY( $x + 3, $y + $bh - 5.8 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( $w - 6, 4.6, self::t( 'Date: ' . ( $b[4] ? date_i18n( 'j M Y', strtotime( $b[4] ) ) : '' ) ), 0, 0 );
		}
		if ( $vq ) {
			// QR to the public check page, with its code under it.
			$qs = min( 20, $bh - 6 );
			$qx = 195 - $qs;
			Soko_QR::draw( $pdf, home_url( '/verify/?c=' . $sh['vcode'] ), $qx, $y, $qs );
			$pdf->SetXY( $qx - 3, $y + $qs + 0.6 );
			$pdf->SetFont( 'Helvetica', 'B', 6 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 195 - $qx + 3, 3, self::t( implode( '-', str_split( $sh['vcode'], 4 ) ) ), 0, 0, 'R' );
			$pdf->SetXY( 15, $y + $bh + 1 );
			$pdf->SetFont( 'Helvetica', '', 8 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->Cell( 180, 4, self::t( 'To check this job card is genuine, scan the code or enter it at ' . preg_replace( '#^https?://#', '', home_url( '/verify/' ) ) . ( ! empty( $sh['fp'] ) ? '. Fingerprint ' . $sh['fp'] . '.' : '. The fingerprint is added once both sides have signed.' ) ), 0, 1 );
			$pdf->SetY( $y + $bh + 5.5 );
		} else {
			$pdf->SetY( $y + $bh + 2 );
		}
	}

	/* ------------------------------------------------------------ statement of account */

	/** Customer statement: every charge and payment in the period, the balance, its ageing, and the company stamp. */
	public static function statement( $c, $from, $to, $rows, $bal, $age ) {
		self::$grid = true;
		$blank = '' === $from; // a blank form to fill in by hand
		$dt  = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : '____________'; };
		$m   = function ( $n ) { return '' === $n || null === $n ? '' : number_format( (float) $n, 2, '.', ',' ); };
		$w   = function ( $v ) use ( $blank ) { return $blank && '' === (string) $v ? '______________________________' : $v; };
		self::$tight = count( $rows ) > 14;
		$pdf = self::page( 'Statement of account', array( 'Date ' . $dt( $to ), 'Period ' . $dt( $from ) . ' to ' . $dt( $to ), 'Amounts in KES' ) );
		$addr = trim( implode( ', ', array_unique( array_filter( array( isset( $c['address'] ) ? trim( $c['address'] ) : '', isset( $c['county'] ) ? trim( $c['county'] ) : '' ) ) ) ) );
		self::pairs( $pdf, array(
			array( 'Statement for', $w( $c['name'] ) ),
			array( 'Phone', $w( soko_phone_display( $c['phone'] ) ) ),
			array( 'Address', $w( $addr ) ),
			array( 'KRA PIN', $w( isset( $c['kra_pin'] ) ? $c['kra_pin'] : '' ) ),
		) );
		$lines = array();
		foreach ( $rows as $r ) {
			$lines[] = array( $r[0], $r[1], $m( $r[2] ), $m( $r[3] ), $m( $r[4] ) );
		}
		$last = array_pop( $lines );
		$pdf->Ln( 1 );
		self::table( $pdf, array( 'Date', 'Details', 'Charged', 'Paid or credited', 'Balance' ), $lines, array( 26, 74, 26, 28, 26 ), array( 'L', 'L', 'R', 'R', 'R' ) );
		// Balance due, set apart.
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->Cell( 95, 8, '', 0, 0 );
		$pdf->Cell( 40, 8, self::t( '' === $bal || $bal >= 0 ? 'Balance due' : 'In credit' ), 0, 0, 'R' );
		$pdf->Cell( 45, 8, self::t( '' === $bal ? 'KES' : 'KES ' . $m( abs( $bal ) ) ), 0, 1, 'R' );
		self::rgb( $pdf, Soko_PDF::BLUE, 'draw' );
		$pdf->Line( 120, $pdf->GetY(), 195, $pdf->GetY() );
		$pdf->Ln( 2 );

		self::h( $pdf, 'Ageing of the balance' );
		self::table( $pdf, array( '0–30 days', '31–60 days', '61–90 days', '91–120 days', 'Over 120 days' ), array( array( $m( $age['current'] ), $m( $age['d30'] ), $m( $age['d60'] ), $m( $age['d90'] ), $m( $age['d120'] ) ) ), array( 36, 36, 36, 36, 36 ), array( 'R', 'R', 'R', 'R', 'R' ) );

		// How to pay.
		$b  = (array) soko_setting( 'bank', array() );
		$pl = array();
		if ( ! empty( $b['paybill'] ) ) {
			$pl[] = 'M-Pesa Paybill ' . $b['paybill'] . ( ! empty( $b['paybill_account'] ) ? ', account no. ' . $b['paybill_account'] : '' );
		}
		if ( ! empty( $b['account'] ) ) {
			$pl[] = 'Bank: ' . $b['name'] . ( ! empty( $b['branch'] ) ? ', ' . $b['branch'] . ' branch' : '' ) . ', ' . $b['account_name'] . ', account no. ' . $b['account'];
		}
		if ( $pl && $bal > 0.5 ) {
			$pdf->SetFont( 'Helvetica', '', 9 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->MultiCell( 180, 4.8, self::t( 'How to pay: ' . implode( '. ', $pl ) . '.' ), 0, 'L' );
			$pdf->Ln( 1 );
		}
		self::stamp_block( $pdf, 'Thank you for working with us.' );
		self::$tight = false;
		self::$grid = false;
		return $pdf->Output( 'S' );
	}

	/** Company stamp and authorised signature, for statements, vouchers and the like. */
	public static function stamp_block( $pdf, $note = '', $auto = true ) {
		$h = 30;
		if ( $pdf->GetY() + $h > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
			$pdf->AddPage();
		}
		$y  = $pdf->GetY() + 2;
		$s  = Soko_Settings::all();
		// A voucher authorises a payment, so it is signed by hand after approval; only finished
		// statements carry the printed signature and stamp.
		$st = $auto && ! empty( $s['company_stamp'] ) ? self::local( $s['company_stamp'] ) : '';
		$sg = $auto && ! empty( $s['jc_signature'] ) ? self::local( $s['jc_signature'] ) : '';
		if ( $note ) {
			$pdf->SetXY( 15, $y );
			$pdf->SetFont( 'Helvetica', 'B', 9.5 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( 90, 5, self::t( $note ), 0, 0 );
		}
		if ( ! $auto ) {
			$pdf->SetY( $y + 8 ); // the sign-off boxes above already carry the approval
			return;
		}
		$pdf->SetXY( 110, $y );
		$pdf->SetFont( 'Helvetica', 'B', 8.5 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->Cell( 85, 4.5, self::t( 'For ' . $s['legal_name'] ), 0, 2 );
		if ( $sg ) {
			self::img( $pdf, $sg, 110, $y + 5, 40, 14 );
		}
		if ( $st ) {
			self::img( $pdf, $st, 155, $y + 1, 40, 26 );
		}
		self::rgb( $pdf, self::LINE, 'draw' );
		$pdf->Line( 110, $y + 20, 152, $y + 20 );
		$pdf->SetXY( 110, $y + 21 );
		$pdf->SetFont( 'Helvetica', '', 8.5 );
		self::rgb( $pdf, Soko_PDF::SOFT );
		$who = trim( (string) soko_setting( 'jc_signatory', '' ) );
		$pdf->Cell( 45, 4, self::t( $who ? $who . ( soko_setting( 'jc_signatory_title', '' ) ? ', ' . soko_setting( 'jc_signatory_title', '' ) : '' ) : 'Authorised signature' ), 0, 2 );
		$pdf->SetY( $y + $h );
	}

	/* ------------------------------------------------------------ service visit report */

	/** For the client after a support or maintenance visit: what was reported, found and done, and how the system was left. */
	public static function service_report( $t ) {
		global $wpdb;
		$dt  = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		$c   = $t['customer_id'] ? Soko_Ledger::customer( (int) $t['customer_id'] ) : null;
		$j   = $t['job_id'] ? Soko_Ops::job( (int) $t['job_id'] ) : null;
		$ins = null;
		if ( $t['install_id'] ) {
			$ins = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'installs' ) . ' WHERE id = %d', $t['install_id'] ), ARRAY_A ); // phpcs:ignore
		} elseif ( $t['job_id'] ) {
			$ins = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'installs' ) . ' WHERE job_id = %d', $t['job_id'] ), ARRAY_A ); // phpcs:ignore
		}
		$idata = $ins ? soko_json( $ins['data'] ) : array();
		$visit = $t['visit'] ? $t['visit'] : ( $t['closed'] ? $t['closed'] : $t['created'] );
		$pdf   = self::page( 'Service report', array( 'Report no. ' . $t['number'], 'Visit ' . $dt( $visit ), 'Reported ' . $dt( $t['created'] ) ) );
		self::pairs( $pdf, array(
			array( 'Client', $c ? $c['name'] : $t['name'] ),
			array( 'Phone', soko_phone_display( $c ? $c['phone'] : $t['phone'] ) ),
			array( 'System', $j ? trim( preg_replace( '/\s*·\s*(INV|QUO|Q)-?\d+\s*$/u', '', (string) $j['title'] ) ) : ( ! empty( $idata['system'] ) ? $idata['system'] : '' ) ),
			array( 'Location', $j ? $j['location'] : ( ! empty( $idata['site'] ) ? $idata['site'] : '' ) ),
			array( 'Installed', ! empty( $idata['installed'] ) ? $dt( $idata['installed'] ) . ( $j ? ' (JOB-' . $j['id'] . ')' : '' ) : '' ),
			array( 'Technician', $t['assigned'] ),
		) );
		$paper = '' === trim( (string) $t['findings'] ) && '' === trim( (string) $t['work_done'] );
		$blk = function ( $title, $text, $n ) use ( $pdf, $paper ) {
			self::h( $pdf, $title );
			if ( '' !== trim( (string) $text ) ) {
				self::para( $pdf, $text );
			} else {
				self::rgb( $pdf, self::LINE, 'draw' );
				for ( $i = 0; $i < $n; $i++ ) {
					$pdf->Ln( 6.2 );
					$pdf->Line( 15, $pdf->GetY(), 195, $pdf->GetY() );
				}
				$pdf->Ln( 2 );
			}
		};
		$blk( 'Problem reported', $t['problem'], 2 );
		$blk( 'What we found', $t['findings'], 3 );
		$blk( 'Work done', $t['work_done'], 3 );
		self::h( $pdf, 'System status after the visit' );
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->Cell( 180, 6, self::t( $t['outcome'] ? $t['outcome'] : 'Tested working  /  Working  /  Partly working  /  Faulty  /  Under repair' ), 0, 1 );
		if ( $ins && $ins['next_service'] ) {
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			$pdf->Cell( 180, 5.5, self::t( 'Next service due: ' . $dt( $ins['next_service'] ) ), 0, 1 );
		}
		$pdf->Ln( 2 );
		// Sign-off: technician and client.
		$bh = 24;
		if ( $pdf->GetY() + 10 + $bh > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
			$pdf->AddPage();
		}
		self::h( $pdf, 'Sign-off' );
		$y = $pdf->GetY();
		foreach ( array( array( 'For ' . soko_setting( 'legal_name' ), $t['assigned'] ), array( 'For the client', '' ) ) as $i => $b ) {
			$x = 15 + $i * 92;
			self::rgb( $pdf, self::TINT, 'fill' );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, 88, $bh, 'DF' );
			$pdf->SetXY( $x + 3, $y + 2 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( 82, 4, self::t( strtoupper( $b[0] ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 82, 5.5, self::t( 'Name: ' . $b[1] ), 0, 2 );
			$pdf->Cell( 82, 5.5, 'Sign:', 0, 2 );
			$pdf->Cell( 82, 5.5, 'Date:', 0, 2 );
		}
		$pdf->SetY( $y + $bh + 2 );
		if ( $ins && ! empty( $ins['code'] ) ) {
			$yy = $pdf->GetY();
			Soko_QR::draw( $pdf, home_url( '/installation/?c=' . $ins['code'] ), 15, $yy, 16 );
			$pdf->SetXY( 34, $yy + 4 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->MultiCell( 160, 4.4, self::t( 'Scan for your warranty, full service history and to report a problem. Support: ' . soko_setting( 'phone' ) . '.' ), 0, 'L' );
		}
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ payment voucher */

	/** Kenya shillings in words, for vouchers. */
	public static function words( $n ) {
		$n     = round( (float) $n, 2 );
		$whole = (int) floor( $n );
		$cents = (int) round( ( $n - $whole ) * 100 );
		$ones  = array( '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen' );
		$tens  = array( '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety' );
		$three = function ( $x ) use ( $ones, $tens ) {
			$out = array();
			if ( $x >= 100 ) {
				$out[] = $ones[ (int) floor( $x / 100 ) ] . ' hundred';
				$x    %= 100;
				if ( $x ) {
					$out[] = 'and';
				}
			}
			if ( $x >= 20 ) {
				$out[] = $tens[ (int) floor( $x / 10 ) ] . ( $x % 10 ? '-' . $ones[ $x % 10 ] : '' );
			} elseif ( $x ) {
				$out[] = $ones[ $x ];
			}
			return implode( ' ', $out );
		};
		if ( 0 === $whole ) {
			$txt = 'zero';
		} else {
			$parts = array();
			foreach ( array( 1000000000 => 'billion', 1000000 => 'million', 1000 => 'thousand', 1 => '' ) as $div => $word ) {
				if ( $whole >= $div ) {
					$chunk  = (int) floor( $whole / $div );
					$whole %= $div;
					$parts[] = trim( $three( $chunk ) . ' ' . $word );
				}
			}
			$txt = implode( ' ', $parts );
		}
		return ucfirst( 'Kenya shillings ' . $txt . ( $cents ? ', and ' . $three( $cents ) . ' cents' : '' ) . ' only' );
	}

	/** Payment voucher for money paid out: who was paid, how much (also in words), why, and who prepared, approved and received it. */
	public static function voucher( $e ) {
		$dt  = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		$amt = (float) $e['amount'] * Soko_Accounts::rate_of( $e );
		$pdf = self::page( 'Payment voucher', array( 'Voucher no. PV-' . str_pad( (string) $e['id'], 4, '0', STR_PAD_LEFT ), 'Date ' . $dt( $e['date'] ) ) );
		$job = $e['job_id'] ? Soko_Ops::job( (int) $e['job_id'] ) : null;
		self::pairs( $pdf, array(
			array( 'Paid to', $e['supplier'] ? $e['supplier'] : '______________________________' ),
			array( 'Supplier KRA PIN', $e['supplier_pin'] ),
			array( 'Paid by', ( 'Petty cash' === $e['method'] ? 'Petty cash' : $e['method'] ) . ( $e['reference'] ? ', ref. ' . $e['reference'] : '' ) ),
			array( 'For job', $job ? 'JOB-' . $job['id'] . ', ' . $job['title'] : '' ),
		) );
		$pdf->Ln( 1 );
		$m = function ( $n ) { return number_format( (float) $n, 2, '.', ',' ); };
		$rows = array( array( $e['category'] . ( $e['description'] ? ': ' . $e['description'] : '' ), $m( (float) $e['amount'] - (float) $e['vat'] ), $m( $e['vat'] ), $m( $e['amount'] ) ) );
		self::table( $pdf, array( 'Being payment for', 'Net', 'VAT', 'Amount' ), $rows, array( 105, 25, 22, 28 ), array( 'L', 'R', 'R', 'R' ) );
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->Cell( 95, 8, '', 0, 0 );
		$pdf->Cell( 40, 8, 'Total paid', 0, 0, 'R' );
		$pdf->Cell( 45, 8, self::t( ( $e['currency'] && 'KES' !== $e['currency'] ? $e['currency'] . ' ' . $m( $e['amount'] ) . ' (KES ' . $m( $amt ) . ')' : 'KES ' . $m( $amt ) ) ), 0, 1, 'R' );
		$pdf->SetFont( 'Helvetica', 'I', 9.5 );
		$pdf->MultiCell( 180, 5, self::t( 'Amount in words: ' . self::words( $amt ) . '.' ), 0, 'L' );
		$pdf->Ln( 3 );
		$bh = 24;
		self::h( $pdf, 'Sign-off' );
		$y   = $pdf->GetY();
		$by  = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
		foreach ( array( array( 'Prepared by', $by ? $by->display_name : '' ), array( 'Approved by', '' ), array( 'Received by (payee)', '' ) ) as $i => $b ) {
			$x = 15 + $i * 61;
			self::rgb( $pdf, self::TINT, 'fill' );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, 58, $bh, 'DF' );
			$pdf->SetXY( $x + 3, $y + 2 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( 52, 4, self::t( strtoupper( $b[0] ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 52, 5.5, self::t( 'Name: ' . $b[1] ), 0, 2 );
			$pdf->Cell( 52, 5.5, 'Sign:', 0, 2 );
			$pdf->Cell( 52, 5.5, 'Date:', 0, 2 );
		}
		$pdf->SetY( $y + $bh + 2 );
		self::stamp_block( $pdf, $e['receipt'] ? 'Receipt or invoice from the supplier is on file.' : 'Attach the supplier\'s receipt or invoice.', false );
		return $pdf->Output( 'S' );
	}

	/* ------------------------------------------------------------ petty cash surrender */

	/** Petty Cash Surrender: every payment in the period with its M-Pesa code, the cash count, and three sign-offs. */
	public static function petty_surrender( $s, $rows ) {
		self::$grid = true;
		self::$tight = count( $rows ) > 6;
		$name = function ( $uid ) { if ( ! is_numeric( $uid ) ) { return (string) $uid; } $u = $uid ? get_userdata( (int) $uid ) : null; return $u ? $u->display_name : ''; };
		$blank = $rows && '' === reset( $rows )['amount']; // a blank form to fill in by hand
		$dt   = function ( $x ) { return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : ''; };
		$pdf  = self::page( 'Petty cash surrender', $blank ? array( 'No. ____________', 'Date submitted ____________' ) : array( 'No. ' . $s['number'], 'Date submitted ' . $dt( $s['date'] ), 'Status: ' . $s['status'] ) );
		self::pairs( $pdf, $blank ? array(
			array( 'Surrendered by', '______________________________' ),
			array( 'Department', '______________________________' ),
			array( 'Period covered', '____________ to ____________' ),
			array( 'Float received (KES)', '______________________________' ),
		) : array(
			array( 'Surrendered by', $name( $s['holder'] ) ),
			array( 'Department', $s['department'] ? $s['department'] : '—' ),
			array( 'Period covered', $dt( $s['period_from'] ) . ( $s['period_to'] && $s['period_to'] !== $s['period_from'] ? ' to ' . $dt( $s['period_to'] ) : '' ) ),
			array( 'Payments', count( $rows ) . ( count( $rows ) === 1 ? ' payment' : ' payments' ) ),
		) );
		$m     = function ( $n ) { return number_format( (float) $n, 2, '.', ',' ); };
		$lines = array();
		$total = 0;
		foreach ( array_values( $rows ) as $i => $r ) {
			$what  = $r['description'] . ( $r['job_id'] ? ' (JOB-' . $r['job_id'] . ')' : '' );
			$lines[] = array( (string) ( $i + 1 ), $r['date'] ? date_i18n( 'd/m/Y', strtotime( $r['date'] ) ) : '', $r['paid_time'] ? date( 'g:i A', strtotime( '2000-01-01 ' . substr( $r['paid_time'], 0, 5 ) ) ) : '', $r['reference'], $r['supplier'], $what, '' === $r['amount'] ? '' : $m( $r['amount'] ) );
			$total  += (float) $r['amount'];
		}
		$pdf->Ln( 1 );
		self::table( $pdf, array( 'No.', 'Date', 'Time', 'M-Pesa ref', 'Paid to', 'Particulars', 'Amount (KES)' ), $lines, array( 7, 18, 16, 25, 42, 50, 22 ), array( 'C', 'L', 'L', 'L', 'L', 'L', 'R' ), 7.5 );
		// Total, set apart from the lines.
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		self::rgb( $pdf, Soko_PDF::INK );
		$pdf->Cell( 158, 7, self::t( 'Total amount surrendered (KES)' ), 0, 0, 'R' );
		$pdf->Cell( 22, 7, self::t( $rows && '' === reset( $rows )['amount'] ? '' : $m( $total ) ), 0, 1, 'R' );
		self::rgb( $pdf, Soko_PDF::BLUE, 'draw' );
		$pdf->Line( 120, $pdf->GetY(), 195, $pdf->GetY() );
		$pdf->Ln( 2 );

		// The count: what should be left in hand against what was counted, on one line.
		if ( null !== $s['expected'] ) {
			$cnt   = null !== $s['counted'] ? (float) $s['counted'] : null;
			$parts = array( 'Cash that should be in hand: KES ' . $m( $s['expected'] ), 'Counted: ' . ( null !== $cnt ? 'KES ' . $m( $cnt ) : 'not counted' ) );
			if ( null !== $cnt ) {
				$d       = round( $cnt - (float) $s['expected'], 2 );
				$parts[] = abs( $d ) < 0.01 ? 'Difference: none' : ( $d < 0 ? 'Shortage' : 'Surplus' ) . ': KES ' . $m( abs( $d ) );
			}
			self::rgb( $pdf, self::TINT, 'fill' );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 180, 7, self::t( '  Cash count  ·  ' . implode( '   ·   ', $parts ) ), 0, 1, 'L', true );
			$pdf->Ln( 1 );
		}
		if ( $blank ) {
			// On paper: what came in, what went out, and what is handed back.
			self::rgb( $pdf, self::TINT, 'fill' );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 180, 8, self::t( '  Float received  KES ____________   ·   Total spent  KES ____________   ·   Cash returned  KES ____________' ), 0, 1, 'L', true );
			$pdf->Ln( 1 );
		}
		if ( trim( (string) $s['notes'] ) ) {
			self::para( $pdf, 'Notes: ' . trim( $s['notes'] ), 9 );
		}

		// Three sign-offs, as on the office's form.
		$boxes = array(
			array( 'Surrendered by', $name( $s['holder'] ), $s['created'] ),
			array( 'Approved by', 'Approved' === $s['status'] || 'Received' === $s['status'] ? $name( $s['approved_by'] ) : '', 'Approved' === $s['status'] || 'Received' === $s['status'] ? $s['approved_at'] : '' ),
			array( 'Received by finance', 'Received' === $s['status'] ? $name( $s['received_by'] ) : '', 'Received' === $s['status'] ? $s['received_at'] : '' ),
		);
		$bh = 22;
		if ( $pdf->GetY() + 9 + $bh > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
			$pdf->AddPage();
		}
		self::h( $pdf, 'Sign-off' );
		$y     = $pdf->GetY();
		$stamp = (string) soko_setting( 'company_stamp', '' );
		foreach ( $boxes as $i => $b ) {
			$x = 15 + $i * 61;
			self::rgb( $pdf, self::TINT, 'fill' );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Rect( $x, $y, 58, $bh, 'DF' );
			if ( 2 === $i && $b[2] && $stamp ) {
				$f = self::local( $stamp );
				if ( $f ) {
					self::img( $pdf, $f, $x + 36, $y + 8, 20, 7.5, self::TINT );
				}
			}
			$pdf->SetXY( $x + 3, $y + 2 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			self::rgb( $pdf, Soko_PDF::BLUE );
			$pdf->Cell( 52, 4, self::t( strtoupper( $b[0] ) ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->Cell( 52, 5, self::t( 'Name: ' . $b[1] ), 0, 2 );
			$pdf->Cell( 52, 5, 'Sign:', 0, 2 );
			self::rgb( $pdf, self::LINE, 'draw' );
			$pdf->Line( $x + 12, $pdf->GetY() - 1, $x + 55, $pdf->GetY() - 1 );
			$pdf->Cell( 52, 5, self::t( 'Date: ' . ( $b[2] ? date_i18n( 'j M Y', strtotime( $b[2] ) ) . ( 0 === $i ? '' : ' (in the Desk)' ) : '' ) ), 0, 2 );
		}
		$pdf->SetY( $y + $bh + 2 );
		self::$tight = false;
		self::$grid = false;
		return $pdf->Output( 'S' );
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
		if ( ! empty( $cost['compare_rows'] ) ) {
			self::h( $pdf, 'Charged against cost, item by item' );
			$rows = array();
			foreach ( $cost['compare_rows'] as $r ) {
				$rows[] = array( $r['item'] . ( ! empty( $r['parts'] ) ? ' (incl. ' . implode( ', ', array_slice( $r['parts'], 0, 4 ) ) . ( count( $r['parts'] ) > 4 ? '...' : '' ) . ')' : '' ) . ( ! empty( $r['extra'] ) ? ' (not on the quotation)' : '' ), $r['charged'] ? $m( $r['charged'] ) : '-', $r['actual'] ? $m( $r['actual'] ) : 'Not bought', $r['actual'] ? $m( $r['margin'] ) : '-' );
			}
			self::table( $pdf, array( 'Item', 'Charged', 'Actual cost', 'Margin' ), $rows, array( 96, 28, 28, 28 ), array( 'L', 'R', 'R', 'R' ) );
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

	/* ------------------------------------------------------------ showroom stand cards */

	/** A6 stand cards (105 x 148 mm, for 300 gsm card in an acrylic stand): one card a page, each with a QR code. */
	public static function stand_cards( $cards ) {
		$s   = Soko_Settings::all();
		$pdf = new Soko_PDF_Doc( 'P', 'mm', array( 105, 148 ) );
		$pdf->nofoot = true;
		$pdf->SetAutoPageBreak( false );
		$pdf->SetMargins( 8, 8, 8 );
		$site = preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( home_url() ) );
		foreach ( $cards as $c ) {
			$pdf->AddPage();
			$wa = 'whatsapp' === $c['key'];
			// Header: logo on white, sun line.
			self::rgb( $pdf, self::NAVY, 'fill' );
			$pdf->Rect( 0, 0, 105, 24, 'F' );
			self::rgb( $pdf, Soko_PDF::SUN, 'fill' );
			$pdf->Rect( 0, 24, 105, 1.4, 'F' );
			$pdf->SetFillColor( 255, 255, 255 );
			$pdf->Rect( 8, 5, 40, 14, 'F' );
			self::img( $pdf, Soko_PDF::logo(), 9, 5.8, 38, 12.4 );
			$pdf->SetTextColor( 255, 255, 255 );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			$pdf->SetXY( 50, 8.5 );
			$pdf->Cell( 47, 4, $wa ? 'TALK TO AN ENGINEER' : 'SCAN FOR PRICES', 0, 2, 'R' );
			$pdf->SetFont( 'Helvetica', '', 7.2 );
			$pdf->Cell( 47, 4, self::t( $s['tagline'] ? mb_strimwidth( $s['tagline'], 0, 40, '...' ) : $site ), 0, 2, 'R' );
			// Title and one line.
			$pdf->SetXY( 8, 31 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->SetFont( 'Helvetica', 'B', strlen( $c['title'] ) > 22 ? 15 : 18 );
			$pdf->MultiCell( 89, 7.5, self::t( $c['title'] ), 0, 'C' );
			$pdf->SetFont( 'Helvetica', '', 8.6 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$pdf->SetX( 12 );
			$pdf->MultiCell( 81, 4.4, self::t( $c['line'] ), 0, 'C' );
			// QR in a framed square.
			$qs = 58;
			$qx = ( 105 - $qs ) / 2;
			$qy = max( $pdf->GetY() + 5, 56 );
			if ( $wa ) {
				$pdf->SetFillColor( 31, 168, 85 );
			} else {
				self::rgb( $pdf, Soko_PDF::SUN, 'fill' );
			}
			$pdf->Rect( $qx - 4, $qy - 4, $qs + 8, $qs + 8, 'F' );
			$pdf->SetFillColor( 255, 255, 255 );
			$pdf->Rect( $qx - 2, $qy - 2, $qs + 4, $qs + 4, 'F' );
			Soko_QR::draw( $pdf, $c['url'], $qx, $qy, $qs );
			// Instruction under the code.
			$pdf->SetXY( 8, $qy + $qs + 7 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->SetFont( 'Helvetica', 'B', 10 );
			$pdf->Cell( 89, 5, $wa ? 'Point your phone camera here to chat' : 'Point your phone camera here', 0, 2, 'C' );
			$pdf->SetFont( 'Helvetica', '', 7.6 );
			self::rgb( $pdf, Soko_PDF::SOFT );
			$short = $wa ? 'WhatsApp +' . soko_phone( $s['whatsapp'] ) : preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $c['url'] ) );
			$pdf->Cell( 89, 4.2, self::t( $short ), 0, 2, 'C' );
			// Footer band.
			self::rgb( $pdf, self::TINT, 'fill' );
			$pdf->Rect( 0, 134, 105, 14, 'F' );
			$pdf->SetXY( 8, 137.5 );
			self::rgb( $pdf, Soko_PDF::INK );
			$pdf->SetFont( 'Helvetica', 'B', 8 );
			$pdf->Cell( 44, 4, self::t( 'Call ' . ( function_exists( 'soko_phone_display' ) ? soko_phone_display( $s['phone'] ) : $s['phone'] ) ), 0, 0, 'L' );
			$pdf->SetFont( 'Helvetica', '', 8 );
			$pdf->Cell( 45, 4, self::t( $site ), 0, 0, 'R' );
		}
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
		$pdf->MultiCell( 53, 4, self::t( 'The same code is on the label on your inverter. Support is answered 24/7.' ), 0, 'L' );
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
		foreach ( Soko_Ledger::parts_lines( $d['lines'] ) as $n => $l ) {
			$p = ! empty( $l['product_id'] ) ? Soko_Ledger::product( (int) $l['product_id'] ) : null;
			if ( $p && 'product' !== $p['kind'] ) {
				continue;
			}
			$rows[] = array( (string) ( $n + 1 ), ( isset( $l['description'] ) ? $l['description'] : '' ), $p && $p['sku'] ? $p['sku'] : '', soko_num( $l['qty'] ), '' );
		}
		self::table( $pdf, array( '#', 'Item', 'Code', 'Qty', 'Received' ), $rows, array( 10, 100, 30, 20, 20 ), array( 'L', 'L', 'L', 'R', 'C' ) );
		$pdf->Ln( 4 );
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ), 'Goods received in good order', array( 'Received by (customer)', 'Delivered by' ) );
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
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ), 'Sign-off', array( 'Claimed by', 'Approved by' ) );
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
			$rows[]  = array( (string) ( $n + 1 ), $l['name'], soko_num( $l['qty'] ) . ( ! empty( $l['unit'] ) && 'Lot' !== $l['unit'] ? ' ' . $l['unit'] : '' ), soko_money_exact( $l['cost'] ), soko_money_exact( $a ) );
		}
		$rows[] = array( '', 'Total' . ( (float) $po['vat'] > 0 ? ' (including VAT ' . soko_money_exact( $po['vat'] ) . ')' : '' ), '', '', soko_money_exact( $total ) );
		self::table( $pdf, array( '#', 'Item', 'Quantity', 'Price per unit', 'Amount' ), $rows, array( 10, 80, 30, 30, 30 ), array( 'L', 'L', 'R', 'R', 'R' ) );
		if ( ! empty( $po['notes'] ) ) {
			self::h( $pdf, 'Notes' );
			self::para( $pdf, $po['notes'] );
		}
		self::para( $pdf, 'Please quote ' . $po['number'] . ' on your delivery note and invoice. Items that arrive broken or short are recorded at receiving and claimed with a debit note.', 9 );
		$pdf->Ln( 6 );
		self::signatures( $pdf, array( 'client_name' => '', 'tech_name' => '' ), 'Authorised', array( 'Ordered by', 'Approved by' ) );
		return $pdf->Output( 'S' );
	}
}
