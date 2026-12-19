<?php
/**
 * Branded PDFs for quotations, invoices, receipts and reports.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

require_once SOKO_DIR . 'lib/fpdf/fpdf.php';

final class Soko_PDF_Doc extends FPDF {
	public $foot = '';
	public $certs = array();
	public $nofoot = false;
	/** A filled circle (for the certificate seal). */
	public function Circle( $x, $y, $r, $style = 'F' ) {
		$k  = $this->k;
		$hp = $this->h;
		$l  = 4 / 3 * ( M_SQRT2 - 1 ) * $r;
		$op = 'F' === $style ? 'f' : ( 'FD' === $style || 'DF' === $style ? 'B' : 'S' );
		$f  = function ( $a, $b ) use ( $k, $hp ) { return sprintf( '%.2F %.2F', $a * $k, ( $hp - $b ) * $k ); };
		$this->_out( $f( $x + $r, $y ) . ' m' );
		$this->_out( $f( $x + $r, $y - $l ) . ' ' . $f( $x + $l, $y - $r ) . ' ' . $f( $x, $y - $r ) . ' c' );
		$this->_out( $f( $x - $l, $y - $r ) . ' ' . $f( $x - $r, $y - $l ) . ' ' . $f( $x - $r, $y ) . ' c' );
		$this->_out( $f( $x - $r, $y + $l ) . ' ' . $f( $x - $l, $y + $r ) . ' ' . $f( $x, $y + $r ) . ' c' );
		$this->_out( $f( $x + $l, $y + $r ) . ' ' . $f( $x + $r, $y + $l ) . ' ' . $f( $x + $r, $y ) . ' c ' . $op );
	}
	public $certline = '';
	/** The certification banner: a navy heading with gold rules, one card per standard, and the closing line. */
	/** A certification seal: scalloped gold rosette, navy centre, "ISO" and the standard number. */
	public function iso_seal( $cx, $cy, $r, $num, $year ) {
		$this->SetFillColor( 214, 175, 74 );
		for ( $i = 0; $i < 18; $i++ ) {
			$a = $i * M_PI * 2 / 18;
			$this->Circle( $cx + cos( $a ) * $r * 0.86, $cy + sin( $a ) * $r * 0.86, $r * 0.2 );
		}
		$this->Circle( $cx, $cy, $r * 0.88 );
		$this->SetFillColor( 15, 37, 84 );
		$this->Circle( $cx, $cy, $r * 0.74 );
		$this->SetDrawColor( 214, 175, 74 );
		$this->SetLineWidth( 0.22 );
		$this->Circle( $cx, $cy, $r * 0.64, 'D' );
		$this->SetTextColor( 255, 255, 255 );
		$top = $cy - $r * ( $year ? 0.5 : 0.36 );
		$this->SetFont( 'Helvetica', 'B', $r * 1.2 );
		$this->SetXY( $cx - $r, $top );
		$this->Cell( $r * 2, $r * 0.36, 'ISO', 0, 2, 'C' );
		$this->SetFont( 'Helvetica', 'B', $r * ( strlen( $num ) > 4 ? 0.86 : 1.0 ) );
		$this->SetTextColor( 238, 207, 128 );
		$this->Cell( $r * 2, $r * 0.36, $num, 0, 2, 'C' );
		if ( $year ) {
			$this->SetFont( 'Helvetica', '', $r * 0.62 );
			$this->SetTextColor( 196, 203, 219 );
			$this->Cell( $r * 2, $r * 0.26, $year, 0, 0, 'C' );
		}
	}

	/** Certification ribbon: navy band with one seal per standard and its scope; her closing line below. */
	public function iso_banner( $y ) {
		$n = count( $this->certs );
		$h = 19;
		$this->SetFillColor( 15, 37, 84 );
		$this->Rect( 15, $y, 180, $h, 'F' );
		$this->SetFillColor( 214, 175, 74 );
		$this->Rect( 15, $y, 180, 0.7, 'F' );
		$w = 180 / max( 1, $n );
		foreach ( $this->certs as $i => $c ) {
			$x = 15 + $i * $w;
			if ( $i ) {
				$this->SetDrawColor( 75, 91, 127 );
				$this->SetLineWidth( 0.2 );
				$this->Line( $x, $y + 4, $x, $y + $h - 4 );
			}
			preg_match( '/(\d{4,5})/', $c[0], $m );
			$this->iso_seal( $x + 12, $y + $h / 2 + 0.3, 6.2, isset( $m[1] ) ? $m[1] : '', '' );
			$tx = $x + 21.5;
			$tw = $w - 24;
			$this->SetXY( $tx, $y + 5.6 );
			$this->SetFont( 'Helvetica', 'B', 8.2 );
			$this->SetTextColor( 255, 255, 255 );
			$this->Cell( $tw, 4, Soko_PDF::t( $c[0] ), 0, 2 );
			$this->SetFont( 'Helvetica', '', 7 );
			$this->SetTextColor( 196, 203, 219 );
			$this->MultiCell( $tw, 3.2, Soko_PDF::t( ucfirst( $c[1] ) ), 0, 'L' );
		}
		$this->SetLineWidth( 0.2 );
		if ( $this->certline ) {
			$this->SetXY( 15, $y + $h + 2 );
			$this->SetFont( 'Helvetica', 'I', 6.8 );
			$this->SetTextColor( 90, 103, 128 );
			$this->Cell( 180, 3.4, Soko_PDF::t( $this->certline ), 0, 0, 'C' );
		}
	}

	public function Footer() {
		if ( $this->nofoot ) {
			return;
		}
		if ( $this->certs ) {
			$this->iso_banner( $this->GetPageHeight() - 46 );
		}
		$this->SetY( -14 );
		$this->SetFont( 'Helvetica', '', 8 );
		$this->SetTextColor( 120, 130, 150 );
		$this->Cell( 0, 5, Soko_PDF::t( $this->foot ), 0, 0, 'L' );
		$this->Cell( 0, 5, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R' );
	}
}

final class Soko_PDF {

	/** Lines a text takes in a column of width $w with the current font (word wrap, as MultiCell does). */
	public static function nb_lines( $pdf, $w, $txt ) {
		$n = 0;
		foreach ( explode( "\n", str_replace( "\r", '', (string) $txt ) ) as $para ) {
			$line = '';
			$n++;
			foreach ( preg_split( '/(\s+)/', $para ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $pdf->GetStringWidth( $try ) > $w - 2 && '' !== $line ) {
					$n++;
					$line = $word;
				} else {
					$line = $try;
				}
				while ( $pdf->GetStringWidth( $line ) > $w - 2 && strlen( $line ) > 1 ) {
					$cut = strlen( $line );
					while ( $cut > 1 && $pdf->GetStringWidth( substr( $line, 0, $cut ) ) > $w - 2 ) {
						$cut--;
					}
					$n++;
					$line = substr( $line, $cut );
				}
			}
		}
		return max( 1, $n );
	}

	const BLUE = array( 15, 37, 84 );
	const INK  = array( 15, 29, 54 );
	const SOFT = array( 90, 103, 128 );
	const SUN  = array( 247, 148, 29 );

	public static function t( $s ) {
		$s = str_replace( array( '–', '—', '’', '‘', '“', '”', '•', '×', '²', '³', 'Ω' ), array( '-', '-', "'", "'", '"', '"', '-', 'x', '2', '3', ' ohm' ), (string) $s );
		$c = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'windows-1252//TRANSLIT', $s ) : $s; // phpcs:ignore
		return false === $c ? $s : $c;
	}

	public static function logo() {
		$custom = get_option( 'soko_logo_pdf' );
		if ( $custom && file_exists( $custom ) ) {
			return $custom;
		}
		return SOKO_DIR . 'assets/img/dss-logo.jpg';
	}

	public static function color( $pdf, $c, $what = 'text' ) {
		if ( 'text' === $what ) {
			$pdf->SetTextColor( $c[0], $c[1], $c[2] );
		} elseif ( 'fill' === $what ) {
			$pdf->SetFillColor( $c[0], $c[1], $c[2] );
		} else {
			$pdf->SetDrawColor( $c[0], $c[1], $c[2] );
		}
	}

	public static function head( $pdf, $title, $right, $pr = array() ) {
		$pdf->Image( self::logo(), 15, 12, 52 );
		self::color( $pdf, self::BLUE );
		$pdf->SetFont( 'Helvetica', 'B', 20 );
		$pdf->SetXY( 110, 12 );
		$pdf->Cell( 85, 9, self::t( $title ), 0, 2, 'R' );
		$pdf->SetFont( 'Helvetica', '', 9.5 );
		self::color( $pdf, self::INK );
		foreach ( $right as $line ) {
			$pdf->Cell( 85, 5, self::t( $line ), 0, 2, 'R' );
		}
		$pdf->SetXY( 15, 32 );
		$pdf->SetFont( 'Helvetica', '', 8.5 );
		self::color( $pdf, self::SOFT );
		$s = Soko_Settings::all();
		if ( ! empty( $pr['legal'] ) ) {
			$pdf->SetFont( 'Helvetica', 'B', 9 );
			self::color( $pdf, self::INK );
			$pdf->Cell( 90, 4.6, self::t( $pr['legal'] ), 0, 2 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::color( $pdf, self::SOFT );
		}
		// Her layout: postal and street address on their own lines, then labelled contacts in one column.
		$addr = trim( (string) ( isset( $s['doc_address'] ) && '' !== trim( (string) $s['doc_address'] ) ? $s['doc_address'] : $s['address'] ) );
		foreach ( preg_split( '/\r?\n/', $addr ) as $al ) {
			if ( '' !== trim( $al ) ) {
				$pdf->Cell( 90, 4.2, self::t( trim( $al ) ), 0, 2 );
			}
		}
		$web  = ! empty( $pr['website'] ) ? $pr['website'] : ( isset( $s['website'] ) ? $s['website'] : '' );
		$rows = array_filter(
			array(
				array( 'Tel:', $s['phone'] . ( ! empty( $s['phone2'] ) ? ' / ' . $s['phone2'] : '' ) ),
				array( 'Email:', $s['email'] ),
				array( 'Web:', $web ),
				array( 'KRA PIN:', $s['kra_pin'] ),
			),
			function ( $r ) {
				return '' !== trim( (string) $r[1] );
			}
		);
		foreach ( $rows as $r ) {
			$pdf->SetX( 15 );
			$pdf->Cell( 15, 4.2, self::t( $r[0] ), 0, 0 );
			$pdf->Cell( 75, 4.2, self::t( $r[1] ), 0, 1 );
		}
		$y = max( $pdf->GetY(), 52 ) + 3;
		self::color( $pdf, self::BLUE, 'draw' );
		$pdf->SetLineWidth( 0.8 );
		$pdf->Line( 15, $y, 195, $y );
		$pdf->SetLineWidth( 0.2 );
		$pdf->SetY( $y + 5 );
	}

	/** Build the PDF for a document; returns the binary string. */
	public static function doc( $d ) {
		$GLOBALS['soko_cur'] = ! empty( $d['currency'] ) ? $d['currency'] : '';
		self::$tight = false;
		$out = self::doc_inner( $d );
		if ( self::$pages > 1 ) {
			// One page if it can be done: tighter spacing, same type size.
			self::$tight = true;
			$try = self::doc_inner( $d );
			if ( self::$pages < 2 || strlen( $try ) ) {
				$out = $try;
			}
			// Still two pages: closer item rows. The payment details always keep their full size.
			foreach ( array( 1 ) as $lvl ) {
				if ( self::$pages < 2 ) {
					break;
				}
				self::$paymini = $lvl;
				$try2 = self::doc_inner( $d );
				if ( self::$pages < 2 ) {
					$out = $try2;
				}
			}
			self::$paymini = 0;
			self::$tight = false;
		}
		$GLOBALS['soko_cur'] = '';
		return $out;
	}

	public static $tight = false;
	public static $paymini = 0;
	public static $pages = 1;

	private static function doc_inner( $d ) {
		$s     = Soko_Settings::all();
		$pdf   = new Soko_PDF_Doc( 'P', 'mm', 'A4' );
		$pdf->foot = $s['business'] . ' · ' . $s['tagline'];
		$pdf->AliasNbPages();
		$pdf->SetMargins( 15, 12, 15 );
		$pm    = is_array( $d['meta'] ) ? $d['meta'] : array();
		$pr    = ! empty( $pm['layout'] ) && ! empty( $pm['printed'] ) ? (array) $pm['printed'] : array();
		$certs = array();
		foreach ( preg_split( '/\r?\n/', (string) ( isset( $pr['certs'] ) ? $pr['certs'] : '' ) ) as $cl ) {
			$cp = array_map( 'trim', explode( '|', $cl, 2 ) );
			if ( '' !== $cp[0] ) {
				$certs[] = array( $cp[0], isset( $cp[1] ) ? $cp[1] : '' );
			}
		}
		$pdf->certs = array_slice( $certs, 0, 4 );
		$pdf->certline = $pdf->certs ? (string) ( isset( $pr['certline'] ) ? $pr['certline'] : soko_setting( 'cert_line', '' ) ) : '';
		$pdf->SetAutoPageBreak( true, $pdf->certs ? 47 : 20 );
		$pdf->AddPage();
		$sale  = in_array( $d['type'], array( 'quote', 'invoice' ), true );
		$cod   = 'invoice' === $d['type'] && ! empty( $pr['terms'] ) && Soko_Ledger::is_cod( $pr['terms'] );
		$pending = 'invoice' === $d['type'] && 'web' === $d['source'] && (float) $d['paid'] <= 0 && ! in_array( $d['fulfil'], array( 'to_pack', 'packed', 'dispatched', 'delivered' ), true );
		$titles  = array( 'quote' => 'Quotation', 'invoice' => $pending ? 'Order confirmation' : 'Invoice', 'receipt' => 'Receipt', 'credit' => 'Credit note' );
		$right  = array( $d['number'], 'Date: ' . date_i18n( 'j M Y', strtotime( $d['date'] ) ) );
		if ( 'quote' === $d['type'] && $d['due'] ) {
			$right[] = 'Valid until: ' . date_i18n( 'j M Y', strtotime( $d['due'] ) );
		}
		if ( 'invoice' === $d['type'] && empty( $pending ) ) {
			$adv_hd = Soko_Ledger::advance( $d );
			if ( $cod && $adv_hd > 0 && $adv_hd >= (float) $d['total'] - 0.5 && (float) $d['paid'] < $adv_hd - 0.5 ) {
				$right[] = 'Payment due now, in full';
			} elseif ( $cod && $adv_hd > 0 && (float) $d['paid'] < $adv_hd - 0.5 ) {
				$right[] = ( empty( $d['meta']['advance'] ) ? 'Deposit' : 'Advance' ) . ' due now; balance on ' . ( $d['due'] ? 'delivery (' . date_i18n( 'j M Y', strtotime( $d['due'] ) ) . ')' : 'delivery or completion' );
			} elseif ( $cod ) {
				$right[] = $d['due'] ? 'Due: on delivery (' . date_i18n( 'j M Y', strtotime( $d['due'] ) ) . ')' : 'Due on delivery or completion';
			} elseif ( $d['due'] ) {
				$right[] = 'Due: ' . date_i18n( 'j M Y', strtotime( $d['due'] ) );
			}
		}
		if ( in_array( $d['type'], array( 'receipt', 'credit' ), true ) && ! empty( $d['meta']['invoice'] ) ) {
			$right[] = 'For invoice: ' . $d['meta']['invoice'];
		}
		$terms = $sale && isset( $pr['terms'] ) ? trim( (string) $pr['terms'] ) : '';
		if ( $terms && empty( $pending ) ) {
			$am = isset( $d['meta']['advance'] ) && is_array( $d['meta']['advance'] ) ? $d['meta']['advance'] : array();
			if ( $sale && Soko_Ledger::is_cod( $terms ) && ! empty( $am['value'] ) ) {
				$full  = ( 'percent' === $am['type'] && (float) $am['value'] >= 100 ) || ( 'percent' !== $am['type'] && (float) $am['value'] >= (float) $d['total'] - 0.5 );
				$terms = $full ? 'Full payment in advance' : ( 'percent' === $am['type'] ? rtrim( rtrim( number_format( (float) $am['value'], 1 ), '0' ), '.' ) . '%' : soko_money( $am['value'] ) ) . ' advance, balance COD';
			}
			$terms   = preg_replace( array( '/^\s*COD\s*$/i', '/balance COD$/i' ), array( 'Cash on delivery', 'balance on delivery' ), $terms );
			$right[] = 'Payment terms: ' . $terms;
		}
		self::head( $pdf, ( 'void' === ( isset( $d['state'] ) ? $d['state'] : '' ) ? 'CANCELLED · ' : '' ) . $titles[ $d['type'] ], $right, $pr );
		if ( 'void' === ( isset( $d['state'] ) ? $d['state'] : '' ) ) {
			$pdf->SetFont( 'Helvetica', 'B', 11 );
			$pdf->SetTextColor( 194, 54, 43 );
			$pdf->Cell( 0, 8, self::t( ( $pending ? 'This order' : ( 'credit' === $d['type'] ? 'This credit note' : ( 'receipt' === $d['type'] ? 'This payment' : 'This invoice' ) ) ) . ' has been cancelled.' . ( in_array( $d['type'], array( 'invoice' ), true ) ? ' No payment is due.' : '' ) ), 0, 1 );
			$pdf->SetTextColor( 0, 0, 0 );
		}

		$c  = $d['customer'] ? $d['customer'] : array( 'name' => 'Customer' );
		$by = $pdf->GetY();
		$proj = array();
		if ( $sale ) {
			foreach ( array( 'location' => 'Location', 'project_type' => 'Project type', 'requirements' => 'Requirements', 'site_condition' => 'Site condition' ) as $pk => $pl ) {
				if ( ! empty( $pm[ $pk ] ) ) {
					$pv = (string) $pm[ $pk ];
					if ( 'location' === $pk ) { // "Bungoma, Bungoma" prints once
						$parts = array();
						foreach ( array_map( 'trim', explode( ',', $pv ) ) as $pp ) {
							if ( '' !== $pp && ! in_array( strtolower( $pp ), array_map( 'strtolower', $parts ), true ) ) {
								$parts[] = $pp;
							}
						}
						$pv = implode( ', ', $parts );
					}
					$proj[] = array( $pl, $pv );
				}
			}
		}
		$pdf->SetFont( 'Helvetica', 'B', 9 );
		self::color( $pdf, self::SOFT );
		$pdf->Cell( 90, 5, 'receipt' === $d['type'] ? 'RECEIVED FROM' : ( 'credit' === $d['type'] ? 'CREDIT TO' : 'BILL TO' ), 0, 1 );
		self::color( $pdf, self::INK );
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		$pdf->Cell( 90, 6, self::t( $c['name'] ), 0, 1 );
		$pdf->SetFont( 'Helvetica', '', 9.5 );
		$info = array();
		if ( ! empty( $c['phone'] ) ) {
			$info[] = soko_phone_display( $c['phone'] );
		}
		if ( ! empty( $c['email'] ) ) {
			$info[] = $c['email'];
		}
		if ( ! empty( $c['address'] ) || ! empty( $c['county'] ) ) {
			$ad = isset( $c['address'] ) ? trim( $c['address'] ) : '';
			$co = isset( $c['county'] ) ? trim( $c['county'] ) : '';
			if ( $co && $ad && false !== stripos( $ad, $co ) ) {
				$co = ''; // "Bungoma" is not printed twice
			}
			$info[] = implode( ', ', array_filter( array( $ad, $co ) ) );
		}
		if ( ! empty( $c['kra'] ) ) {
			$info[] = 'KRA PIN ' . $c['kra'];
		}
		foreach ( $info as $i ) {
			$pdf->Cell( 90, 5, self::t( $i ), 0, 1 );
		}
		$ly = $pdf->GetY();
		if ( $proj ) {
			$pdf->SetXY( 110, $by );
			$pdf->SetFont( 'Helvetica', 'B', 9 );
			self::color( $pdf, self::SOFT );
			$pdf->Cell( 85, 5, 'PROJECT', 0, 2 );
			foreach ( $proj as $pj ) {
				$pdf->SetX( 110 );
				$pdf->SetFont( 'Helvetica', 'B', 9 );
				self::color( $pdf, self::SOFT );
				$pdf->Cell( 28, 5, self::t( $pj[0] ), 0, 0 );
				$pdf->SetFont( 'Helvetica', '', 9.5 );
				self::color( $pdf, self::INK );
				$pdf->MultiCell( 57, 5, self::t( $pj[1] ), 0, 'L' );
			}
			$ly = max( $ly, $pdf->GetY() );
		}
		$pdf->SetY( $ly );
		$pdf->Ln( 5 );

		if ( 'receipt' === $d['type'] ) {
			$meta = $d['meta'];
			self::color( $pdf, array( 236, 239, 245 ), 'fill' );
			$pdf->SetFont( 'Helvetica', '', 10 );
			$rows = array(
				array( 'Amount received', soko_money( $d['total'] ) ),
				array( 'Paid by', self::method_name( isset( $meta['method'] ) ? $meta['method'] : '' ) . ( ! empty( $meta['code'] ) ? '  ·  ' . $meta['code'] : '' ) ),
				array( 'Against invoice', isset( $meta['invoice'] ) ? $meta['invoice'] : '' ),
				array( 'Balance remaining', soko_money( isset( $meta['balance'] ) ? $meta['balance'] : 0 ) ),
			);
			if ( ! empty( $meta['credit'] ) && (float) $meta['credit'] > 0 ) {
				$rows[] = array( 'Overpayment held as credit', soko_money( $meta['credit'] ) );
			}
			foreach ( $rows as $i => $r ) {
				$pdf->SetFont( 'Helvetica', 0 === $i ? 'B' : '', 0 === $i ? 13 : 10 );
				$pdf->Cell( 70, 10, self::t( $r[0] ), 'B', 0, 'L', 0 === $i );
				$pdf->Cell( 110, 10, self::t( $r[1] ), 'B', 1, 'R', 0 === $i );
			}
			$pdf->Ln( 8 );
			$part = isset( $meta['balance'] ) && (float) $meta['balance'] > 0.005;
			$pdf->SetFont( 'Helvetica', 'B', $part ? 14 : 22 );
			self::color( $pdf, self::BLUE );
			self::color( $pdf, self::BLUE, 'draw' );
			$pdf->SetLineWidth( 0.9 );
			$pdf->Cell( $part ? 70 : 40, 14, $part ? 'PART PAYMENT' : 'PAID', 1, 1, 'C' );
			$pdf->SetLineWidth( 0.2 );
			self::color( $pdf, self::INK );
		} else {
			self::color( $pdf, self::BLUE, 'fill' );
			$pdf->SetTextColor( 255, 255, 255 );
			$pdf->SetFont( 'Helvetica', 'B', 9 );
			$pdf->Cell( 84, 8, '  Description', 0, 0, 'L', true );
			$pdf->Cell( 16, 8, 'Unit', 0, 0, 'C', true );
			$pdf->Cell( 14, 8, 'Qty', 0, 0, 'R', true );
			$pdf->Cell( 32, 8, 'Unit price', 0, 0, 'R', true );
			$pdf->Cell( 34, 8, 'Amount  ', 0, 1, 'R', true );
			self::color( $pdf, self::INK );
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			self::color( $pdf, array( 226, 229, 235 ), 'draw' );
			$fill = false;
			foreach ( $d['lines'] as $l ) {
				self::color( $pdf, array( 245, 246, 249 ), 'fill' );
				$y0  = $pdf->GetY();
				$txt = self::t( $l['description'] );
				$nl  = self::nb_lines( $pdf, 80, $txt );
				$lh  = self::$paymini ? 4.0 : ( self::$tight ? 4.2 : 4.8 );
				$h   = max( self::$paymini ? 6 : ( self::$tight ? 7 : 8 ), $nl * $lh + ( self::$paymini ? 2 : ( self::$tight ? 2.4 : 3.4 ) ) );
				if ( $y0 + $h > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
					$pdf->AddPage();
					$y0 = $pdf->GetY();
				}
				if ( $fill ) {
					$pdf->Rect( 15, $y0, 180, $h, 'F' );
				}
				$pdf->SetXY( 17, $y0 + ( $h - $nl * $lh ) / 2 );
				$pdf->MultiCell( 80, $lh, $txt, 0, 'L' );
				$pdf->SetXY( 99, $y0 );
				$pdf->Cell( 16, $h, self::t( ! empty( $l['unit'] ) ? $l['unit'] : self::unit_name( isset( $l['product_unit'] ) ? $l['product_unit'] : '', $l['qty'] ) ), 0, 0, 'C', $fill );
				$pdf->Cell( 14, $h, rtrim( rtrim( number_format( $l['qty'], 2 ), '0' ), '.' ), 0, 0, 'R', $fill );
				$pdf->Cell( 32, $h, soko_money_exact( $l['price'], false ), 0, 0, 'R', $fill );
				$pdf->Cell( 34, $h, soko_money_exact( $l['qty'] * $l['price'], false ) . '  ', 0, 1, 'R', $fill );
				$fill = ! $fill;
			}
			$incl = $s['vat_registered'] && (int) soko_setting( 'prices_incl_vat', 1 ) && (float) $d['vat'] > 0;
			if ( $s['vat_registered'] && ! empty( $d['meta']['no_vat'] ) && in_array( $d['type'], array( 'quote', 'invoice' ), true ) ) {
				$pdf->SetFont( 'Helvetica', '', 8 );
				self::color( $pdf, self::SOFT );
				$pdf->Cell( 0, 5, '  This supply is exempt from VAT.', 0, 1 );
				self::color( $pdf, self::INK );
			}
			if ( $incl ) {
				$pdf->SetFont( 'Helvetica', '', 8 );
				self::color( $pdf, self::SOFT );
				$pdf->Cell( 0, 5, '  Prices and amounts include VAT.', 0, 1 );
				self::color( $pdf, self::INK );
			}
			$pdf->Ln( 3 );
			$tot = array();
			if ( $s['vat_registered'] ) {
				$tot[] = array( ! empty( $d['meta']['no_vat'] ) ? 'Subtotal' : ( $incl ? 'Total excl. VAT' : 'Subtotal excl. VAT' ), soko_money( $d['subtotal'] ) );
				$tot[] = ! empty( $d['meta']['no_vat'] ) ? array( 'VAT', 'Exempt' ) : array( 'VAT ' . (float) $s['vat_rate'] . '%', soko_money( $d['vat'] ) );
			}
			$tot[] = array( $incl ? 'Total incl. VAT' : 'Total', soko_money( $d['total'] ) );
			if ( 'invoice' === $d['type'] && $d['paid'] > 0 ) {
				$cn = isset( $d['credited'] ) ? (float) $d['credited'] : 0;
				if ( $cn > 0 ) {
					$tot[] = array( 'Less credit notes', '(' . soko_money( $cn ) . ')' );
				}
				$rf  = 0;
				foreach ( (array) ( isset( $d['meta']['refunds'] ) ? $d['meta']['refunds'] : array() ) as $r ) {
					$rf += (float) ( isset( $r['amount'] ) ? $r['amount'] : 0 );
				}
				$mv  = 0;
				foreach ( (array) ( isset( $d['meta']['credit_moved'] ) ? $d['meta']['credit_moved'] : array() ) as $r ) {
					$mv += (float) ( isset( $r['amount'] ) ? $r['amount'] : 0 );
				}
				$cin = 0;
				foreach ( (array) ( isset( $d['meta']['credits_applied'] ) ? $d['meta']['credits_applied'] : array() ) as $r ) {
					$cin += (float) ( isset( $r['amount'] ) ? $r['amount'] : 0 );
				}
				$cash = round( $d['paid'] - $cn - $cin + $rf + $mv, 2 );
				if ( $cash > 0.005 ) {
					$tot[] = array( 'Paid', '(' . soko_money( $cash ) . ')' );
				}
				if ( $cin > 0.005 ) {
					$tot[] = array( 'Credit used from earlier invoices', '(' . soko_money( $cin ) . ')' );
				}
				if ( $rf > 0.005 ) {
					$tot[] = array( 'Refunded to you', soko_money( $rf ) );
				}
				if ( $mv > 0.005 ) {
					$tot[] = array( 'Credit moved to other invoices', soko_money( $mv ) );
				}
				$over = round( $d['paid'] - $d['total'], 2 );
				$tot[] = $over > 0.5 && empty( $rf ) && empty( $mv ) ? array( 'Credit', soko_money( $over ) ) : array( 'Balance due', soko_money( $d['balance'] ) );
			}
			$adv = $sale ? Soko_Ledger::advance( $d ) : 0;
			if ( $adv > 0 && ( 'quote' === $d['type'] || $d['paid'] < $adv - 0.5 ) && 'void' !== $d['status'] ) {
				if ( $adv >= (float) $d['total'] - 0.5 ) {
					if ( 'quote' === $d['type'] ) {
						$tot[] = array( 'Payable in full on confirmation', soko_money( $d['total'] ) );
					} // an invoice already ends with its balance due
				} elseif ( ! empty( $pm['advance'] ) ) {
					$tot[] = array( 'Balance due on delivery or completion', soko_money( $d['total'] - $adv ) );
					$tot[] = array( 'invoice' === $d['type'] ? 'Deposit due now' : 'Deposit due on confirmation', soko_money( max( 0, $adv - ( 'invoice' === $d['type'] ? $d['paid'] : 0 ) ) ) );
				} else {
					$tot[] = array( 'invoice' === $d['type'] ? 'Deposit due now (' . (int) $pm['deposit'] . '%)' : 'Deposit to start (' . (int) $pm['deposit'] . '%)', soko_money( max( 0, $adv - ( 'invoice' === $d['type'] ? $d['paid'] : 0 ) ) ) );
				}
			}
			$tot_top = $pdf->GetY();
			$tot_lw  = 50;
			foreach ( $tot as $ti => $t ) {
				$pdf->SetFont( 'Helvetica', $ti === count( $tot ) - 1 ? 'B' : '', $ti === count( $tot ) - 1 ? 12 : 9.5 );
				$tot_lw = max( $tot_lw, (int) ceil( $pdf->GetStringWidth( self::t( $t[0] ) ) ) + 3 );
			}
			foreach ( $tot as $i => $t ) {
				$last = $i === count( $tot ) - 1;
				$pdf->SetFont( 'Helvetica', $last ? 'B' : '', $last ? 12 : 9.5 );
				$lw = 50;
				if ( $pdf->GetStringWidth( self::t( $t[0] ) ) > 48 ) {
					$lw = min( 90, (int) ceil( $pdf->GetStringWidth( self::t( $t[0] ) ) ) + 3 ); // a long label gets room to the left
				}
				$pdf->SetX( 160 - $lw );
				$pdf->Cell( $lw, $last ? 9 : 6, self::t( $t[0] ), $last ? 'T' : 0, 0, 'L' );
				$pdf->SetFont( 'Helvetica', $last ? 'B' : '', $last ? 12 : 9.5 );
				$pdf->Cell( 35, $last ? 9 : 6, self::t( $t[1] ), $last ? 'T' : 0, 1, 'R' );
			}
		}

		$pdf->Ln( 3 );
		if ( 'invoice' === $d['type'] && $d['balance'] > 0 && 'void' !== ( isset( $d['state'] ) ? $d['state'] : '' ) ) {
			$pay = self::pay_lines( $d );
			if ( ! $pay ) {
				$pay[] = 'We confirm your order by phone, then share how to pay.';
				$pay[] = 'Questions: ' . $s['phone'];
			}
			// Work out the height first, so the box always holds its text.
			$pdf->SetFont( 'Helvetica', '', 8 );
			$url_lines = max( 1, (int) ceil( $pdf->GetStringWidth( $d['pay_url'] ) / 78 ) );
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			$pl_h = self::$tight ? 4.3 : 5;
			$hl = self::$tight ? 6 : 8;
			foreach ( $pay as $pl ) {
				$hl += $pl_h * max( 1, (int) ceil( ( $pdf->GetStringWidth( self::t( $pl ) ) + 2 ) / 78 ) ); // long lines wrap in the 80 mm column
			}
			$pdf->SetFont( 'Helvetica', '', 8 );
			$hr = 8 + 4 * $url_lines + 6;
			$h  = max( $hl, $hr ) + ( self::$tight ? 2 : 4 );
			if ( $pdf->GetY() + $h > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
				$pdf->AddPage();
			}
			$y = $pdf->GetY();
			self::color( $pdf, array( 236, 239, 245 ), 'fill' );
			$pdf->Rect( 15, $y, 180, $h, 'F' );
			$pdf->SetXY( 20, $y + 3 );
			$pdf->SetFont( 'Helvetica', 'B', 10 );
			self::color( $pdf, self::BLUE );
			$pdf->Cell( 80, 5, 'How to pay', 0, 2 );
			self::color( $pdf, self::INK );
			$pdf->SetFont( 'Helvetica', '', 9.5 );
			foreach ( $pay as $pl ) {
				$pdf->SetX( 20 );
				$pdf->MultiCell( 80, $pl_h, self::t( $pl ), 0, 'L' );
			}
			$pdf->SetXY( 108, $y + 3 );
			$pdf->SetFont( 'Helvetica', 'B', 9.5 );
			$pdf->Cell( 82, 5, self::t( 'web' === $d['source'] ? 'Track this order online' : ( Soko_Mpesa::ready() ? 'View and pay this invoice online' : 'View this invoice and how to pay online' ) ), 0, 2, 'L', false, $d['pay_url'] );
			$pdf->SetFont( 'Helvetica', '', 8 );
			self::color( $pdf, self::BLUE );
			$pdf->SetX( 108 );
			$ly = $pdf->GetY();
			$pdf->MultiCell( 82, 4, self::t( $d['pay_url'] ), 0, 'L' );
			$pdf->Link( 108, $ly, 82, $pdf->GetY() - $ly, $d['pay_url'] );
			self::color( $pdf, self::INK );
			$pdf->SetY( $y + $h + 2 );
		}
		if ( 'quote' === $d['type'] && 'void' !== $d['status'] && ( ! isset( $d['currency'] ) || 'USD' !== $d['currency'] ) ) {
			// Payment details on quotations: M-Pesa and bank side by side, numbers large enough to read off the page.
			$bk  = array_filter( (array) ( isset( $s['bank'] ) ? $s['bank'] : array() ) );
			$ins = Soko_Mpesa::instructions( $d['number'] );
			$mp  = Soko_Mpesa::ready() && $ins['number'] ? array( $ins['kind'], $ins['number'], $ins['account'] ) : ( ! empty( $bk['paybill'] ) ? array( 'Paybill', $bk['paybill'], isset( $bk['paybill_account'] ) ? $bk['paybill_account'] : '' ) : null );
			$bank = ! empty( $bk['account'] ) && ! empty( $bk['account_name'] );
			$room = isset( $tot_top ) ? ( 160 - min( 90, $tot_lw ) ) - 15 - 8 : 0;
			if ( ( $mp || $bank ) && self::$paymini && $room >= 72 ) {
				// Short of space: the payment details go in the empty space beside the totals, same readable sizes.
				$bot = $pdf->GetY();
				$x   = 15;
				$w   = min( 88, $room );
				$y   = $tot_top + 1;
				$h   = 6 + 3 + ( $mp ? 11 : 0 ) + ( $mp && $bank ? 2 : 0 ) + ( $bank ? 3 * 5.2 + 0.8 : 0 ) + 9.5 + 2;
				$pdf->SetDrawColor( 205, 213, 228 );
				$pdf->SetLineWidth( 0.3 );
				$pdf->SetFillColor( 247, 249, 252 );
				$pdf->Rect( $x, $y, $w, $h, 'DF' );
				self::color( $pdf, self::BLUE, 'fill' );
				$pdf->Rect( $x, $y, $w, 6, 'F' );
				self::color( $pdf, self::SUN, 'fill' );
				$pdf->Rect( $x, $y + 6, $w, 0.6, 'F' );
				$pdf->SetXY( $x + 4, $y + 0.8 );
				$pdf->SetFont( 'Helvetica', 'B', 9 );
				$pdf->SetTextColor( 255, 255, 255 );
				$pdf->Cell( $w - 8, 4.6, 'PAYMENT DETAILS', 0, 0 );
				$cy = $y + 9;
				if ( $mp ) {
					$cols = $mp[2] ? array( array( 'Buy Goods' === $mp[0] ? 'M-Pesa Till' : 'M-Pesa Paybill', $mp[1] ), array( 'Account number', $mp[2] ) ) : array( array( 'Buy Goods' === $mp[0] ? 'M-Pesa Till' : 'M-Pesa Paybill', $mp[1] ) );
					$cw   = ( $w - 8 ) / count( $cols );
					foreach ( $cols as $i => $c ) {
						$pdf->SetXY( $x + 4 + $i * $cw, $cy );
						$pdf->SetFont( 'Helvetica', '', 8 );
						self::color( $pdf, self::SOFT );
						$pdf->Cell( $cw, 4, self::t( $c[0] ), 0, 2 );
						$pdf->SetFont( 'Helvetica', 'B', 13 );
						self::color( $pdf, self::INK );
						$pdf->Cell( $cw, 6.5, self::t( $c[1] ), 0, 0 );
					}
					$cy += 11;
				}
				if ( $mp && $bank ) {
					$pdf->SetDrawColor( 220, 226, 238 );
					$pdf->Line( $x + 4, $cy + 0.8, $x + $w - 4, $cy + 0.8 );
					$cy += 2;
				}
				if ( $bank ) {
					foreach ( array( array( 'Bank', trim( ( isset( $bk['name'] ) ? $bk['name'] : '' ) . ( ! empty( $bk['branch'] ) ? ', ' . $bk['branch'] : '' ) ) ), array( 'Account name', $bk['account_name'] ), array( 'Account no.', $bk['account'] ) ) as $r ) {
						$big = 'Account no.' === $r[0];
						$pdf->SetXY( $x + 4, $cy );
						$pdf->SetFont( 'Helvetica', '', 8 );
						self::color( $pdf, self::SOFT );
						$pdf->Cell( 23, 5.2, self::t( $r[0] ), 0, 0 );
						$pdf->SetFont( 'Helvetica', 'B', $big ? 11 : 9 );
						self::color( $pdf, self::INK );
						$pdf->Cell( $w - 31, 5.2, self::t( $r[1] ), 0, 0 );
						$cy += 5.2;
					}
					$cy += 0.8;
				}
				$chq = trim( (string) ( ! empty( $pr['cheques'] ) ? $pr['cheques'] : ( isset( $s['cheques_to'] ) ? $s['cheques_to'] : '' ) ) );
				$pdf->SetXY( $x + 4, $cy + 0.5 );
				$pdf->SetFont( 'Helvetica', '', 8.5 );
				self::color( $pdf, self::INK );
				$pdf->Cell( $w - 8, 4.6, self::t( 'Payment reference: ' . $d['number'] ), 0, 2 );
				if ( $chq ) {
					$pdf->Cell( $w - 8, 4.6, self::t( 'Cheques payable to ' . rtrim( $chq, '. ' ) ), 0, 0 );
				}
				$pdf->SetXY( 15, max( $bot, $y + $h + 2 ) );
				$pay = array( 'shown' );
			} elseif ( $mp || $bank ) {
				// Height from the content, so nothing ever touches the border: header 7.8 mm, 4 mm padding top and bottom.
				$h     = 6.5 + 3.5 + max( $mp ? 13 : 0, $bank ? 16.6 : 0 ) + 3;
				if ( $pdf->GetY() + $h + 14 > $pdf->GetPageHeight() - ( $pdf->certs ? 47 : 20 ) ) {
					$pdf->AddPage();
				}
				$y = $pdf->GetY() + 1;
				$pdf->SetXY( 15, $y );
				$pdf->SetFont( 'Helvetica', 'B', 10.5 );
				self::color( $pdf, self::BLUE );
				$pdf->Cell( 50, 5, 'Payment details', 0, 0 );
				$chq = trim( (string) ( ! empty( $pr['cheques'] ) ? $pr['cheques'] : ( isset( $s['cheques_to'] ) ? $s['cheques_to'] : '' ) ) );
				$pdf->SetFont( 'Helvetica', '', 9 );
				self::color( $pdf, self::INK );
				$pdf->Cell( 130, 5, self::t( 'Reference: ' . $d['number'] . ( $chq ? '   ·   Cheques to ' . rtrim( $chq, '. ' ) : '' ) ), 0, 1, 'R' );
				$y  += 7;
				$both = $mp && $bank;
				$w    = $both ? 87 : 180;
				$panel = function ( $x, $title ) use ( $pdf, $y, $h, $w ) {
					$pdf->SetDrawColor( 205, 213, 228 );
					$pdf->SetLineWidth( 0.3 );
					$pdf->SetFillColor( 247, 249, 252 );
					$pdf->Rect( $x, $y, $w, $h, 'DF' );
					self::color( $pdf, self::BLUE, 'fill' );
					$pdf->Rect( $x, $y, $w, 6, 'F' );
					self::color( $pdf, self::SUN, 'fill' );
					$pdf->Rect( $x, $y + 6, $w, 0.6, 'F' );
					$pdf->SetXY( $x + 4, $y + 0.8 );
					$pdf->SetFont( 'Helvetica', 'B', 9 );
					$pdf->SetTextColor( 255, 255, 255 );
					$pdf->Cell( $w - 8, 4.6, $title, 0, 0 );
				};
				$x = 15;
				if ( $mp ) {
					$panel( $x, 'M-PESA' );
					$cols = $mp[2] ? array( array( 'Business number' === $mp[0] ? 'Business no.' : ( 'Buy Goods' === $mp[0] ? 'Till number' : 'Paybill number' ), $mp[1] ), array( 'Account number', $mp[2] ) ) : array( array( 'Buy Goods' === $mp[0] ? 'Till number' : 'Paybill number', $mp[1] ) );
					$cw   = ( $w - 8 ) / count( $cols );
					foreach ( $cols as $i => $c ) {
						$pdf->SetXY( $x + 4 + $i * $cw, $y + 10 );
						$pdf->SetFont( 'Helvetica', '', 8 );
						self::color( $pdf, self::SOFT );
						$pdf->Cell( $cw, 4, self::t( $c[0] ), 0, 2 );
						$pdf->SetFont( 'Helvetica', 'B', 16 );
						self::color( $pdf, self::INK );
						$pdf->Cell( $cw, 8, self::t( $c[1] ), 0, 0 );
					}
					$x += $w + 6;
				}
				if ( $bank ) {
					$panel( $x, 'BANK TRANSFER' );
					$rows = array(
						array( 'Bank', trim( ( isset( $bk['name'] ) ? $bk['name'] : '' ) . ( ! empty( $bk['branch'] ) ? ', ' . $bk['branch'] . ' branch' : '' ) ) ),
						array( 'Account name', $bk['account_name'] ),
						array( 'Account no.', $bk['account'] ),
					);
					$ry = $y + 10;
					foreach ( $rows as $r ) {
						$pdf->SetXY( $x + 4, $ry );
						$pdf->SetFont( 'Helvetica', '', 8 );
						self::color( $pdf, self::SOFT );
						$big = 'Account no.' === $r[0];
						$pdf->Cell( 24, $big ? 6 : 5.2, self::t( $r[0] ), 0, 0 );
						$pdf->SetFont( 'Helvetica', 'B', $big ? 11.5 : 9 );
						self::color( $pdf, self::INK );
						$pdf->Cell( $w - 32, $big ? 6 : 5.2, self::t( $r[1] ), 0, 0 );
						$ry += $big ? 6 : 5.2;
					}
				}
				$pdf->SetXY( 15, $y + $h + 3 );
				$pay = array( 'shown' );
			}
		}
		if ( 'invoice' === $d['type'] && ! empty( $d['pending'] ) && $d['pending'] > 0 ) {
			$pdf->SetFont( 'Helvetica', 'B', 9.5 );
			self::color( $pdf, self::BLUE );
			$pdf->MultiCell( 0, 5, self::t( soko_money( $d['pending'] ) . ' received and being confirmed with our bank. Your receipt follows once it clears.' ) );
			self::color( $pdf, self::INK );
			$pdf->Ln( 2 );
		}
		if ( $s['bank_details'] && 'receipt' !== $d['type'] && empty( $pr ) ) {
			$pdf->SetFont( 'Helvetica', 'B', 9 );
			$pdf->Cell( 0, 5, 'Bank details', 0, 1 );
			$pdf->SetFont( 'Helvetica', '', 9 );
			$pdf->MultiCell( 0, 4.5, self::t( $s['bank_details'] ) );
			$pdf->Ln( 2 );
		}
		if ( 'invoice' === $d['type'] && 'signed' === $d['etims_status'] ) {
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::color( $pdf, self::SOFT );
			$pdf->Cell( 0, 5, self::t( 'KRA eTIMS invoice: ' . $d['etims_ref'] ), 0, 1 );
		}
		if ( $sale && $pr ) {
			$war = trim( (string) ( isset( $pr['warranty'] ) ? $pr['warranty'] : '' ) );
			$war = $war ? ucfirst( strtolower( preg_replace( '/(\d)\s*(years?|months?|yrs?)\b/i', '$1 $2', $war ) ) ) : '';
			$war = preg_replace( '/\byrs?\b/', 'years', $war );
			$chq = ! empty( $pay ) ? '' : trim( (string) ( isset( $pr['cheques'] ) ? $pr['cheques'] : '' ) ); // already in the How to pay box
			if ( $war || $chq ) {
				$pdf->Ln( 2 );
				$pdf->SetFont( 'Helvetica', '', 9 );
				self::color( $pdf, self::INK );
				if ( $war ) {
					$pdf->MultiCell( 0, 4.6, self::t( $war ) );
				}
				if ( $chq ) {
					$pdf->SetFont( 'Helvetica', 'B', 9 );
					$pdf->MultiCell( 0, 4.6, self::t( 'Make all cheques payable to ' . $chq ) );
					$chq_done = true;
				}
			}
			$prep = ! empty( $pr['prepared'] ) ? (array) $pr['prepared'] : array();
			if ( 'quote' === $d['type'] && 'void' !== $d['status'] ) {
				$who = $prep ? $prep['name'] . ( ! empty( $prep['mobile'] ) ? ' on ' . soko_phone_display( soko_phone( $prep['mobile'] ) ) : '' ) . ' or the office on ' . $s['phone'] : 'us on ' . $s['phone'];
				$pdf->Ln( 2 );
				$pdf->SetFont( 'Helvetica', '', 9 );
				$pdf->MultiCell( 0, 4.6, self::t( 'To accept, use the link in our email or contact ' . $who . ' within the validity period.' ) );
			}
			if ( $prep ) {
				$pdf->Ln( 2 );
				$pdf->SetFont( 'Helvetica', '', 9 );
				self::color( $pdf, self::SOFT );
				$pdf->Cell( 22, 5, 'Prepared by', 0, 0 );
				$pdf->SetFont( 'Helvetica', 'B', 9 );
				self::color( $pdf, self::INK );
				$pdf->Cell( 0, 5, self::t( $prep['name'] . ( ! empty( $prep['mobile'] ) ? '  ·  ' . soko_phone_display( soko_phone( $prep['mobile'] ) ) : '' ) ), 0, 1 );
			}
		}
		$foot = $pr ? (string) ( isset( $pr['footer'] ) ? $pr['footer'] : '' ) : $s['invoice_note'];
		$note = trim( $d['notes'] . ( 'invoice' === $d['type'] ? "\n" . $foot : '' ) );
		// Nothing printed twice: cheque lines already shown above go, and a line contained in another line goes.
		if ( $note ) {
			$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\n+/', $note ) ) ) );
			$keep  = array();
			foreach ( $lines as $i => $ln ) {
				if ( ( ! empty( $chq_done ) || ! empty( $pay ) || in_array( $d['type'], array( 'receipt', 'credit' ), true ) ) && preg_match( '/cheques? (are )?payable/i', $ln ) ) {
					continue;
				}
				$dup = false;
				foreach ( $lines as $j => $other ) {
					if ( $j !== $i && strlen( $other ) > strlen( $ln ) && false !== stripos( $other, $ln ) ) {
						$dup = true;
					}
					if ( $j < $i && 0 === strcasecmp( $other, $ln ) ) {
						$dup = true;
					}
				}
				if ( ! $dup ) {
					$keep[] = $ln;
				}
			}
			$note = implode( "\n", $keep );
		}
		if ( false ) {
			$note = trim( preg_replace( '/^.*make (all )?cheques payable.*$/mi', '', $note ) );
			$note = trim( preg_replace( "/\n{3,}/", "\n\n", $note ) );
		}
		if ( $note ) {
			$pdf->Ln( 1 );
			$pdf->SetFont( 'Helvetica', '', 8.5 );
			self::color( $pdf, self::SOFT );
			$pdf->MultiCell( 0, 4.3, self::t( $note ) );
		}
		self::$pages = $pdf->PageNo();
		return $pdf->Output( 'S' );
	}

	/** Certificate of completion for the hands-on technical training. */
	public static function certificate( $r ) {
		$s   = Soko_Settings::all();
		$pdf = new Soko_PDF_Doc( 'L', 'mm', 'A4' );
		$pdf->nofoot = true;
		$pdf->SetAutoPageBreak( false );
		$pdf->AddPage();
		self::color( $pdf, self::BLUE, 'draw' );
		$pdf->SetLineWidth( 1.6 );
		$pdf->Rect( 10, 10, 277, 190 );
		$pdf->SetLineWidth( 0.4 );
		self::color( $pdf, self::SUN, 'draw' );
		$pdf->Rect( 14, 14, 269, 182 );
		$pdf->Image( self::logo(), 123.5, 22, 50 );
		$pdf->SetY( 56 );
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		self::color( $pdf, self::SUN );
		$pdf->Cell( 0, 8, 'C E R T I F I C A T E   O F   C O M P L E T I O N', 0, 1, 'C' );
		$pdf->SetFont( 'Helvetica', '', 12 );
		self::color( $pdf, self::SOFT );
		$pdf->Cell( 0, 9, 'This is to certify that', 0, 1, 'C' );
		$nfs = 28;
		$pdf->SetFont( 'Helvetica', 'B', $nfs );
		while ( $nfs > 12 && $pdf->GetStringWidth( self::t( $r['name'] ) ) > 245 ) {
			$nfs -= 1;
			$pdf->SetFont( 'Helvetica', 'B', $nfs );
		}
		self::color( $pdf, self::INK );
		$pdf->Cell( 0, 16, self::t( $r['name'] ), 0, 1, 'C' );
		self::color( $pdf, array( 202, 207, 220 ), 'draw' );
		$pdf->SetLineWidth( 0.4 );
		$pdf->Line( 88, $pdf->GetY() + 1, 209, $pdf->GetY() + 1 );
		$pdf->Ln( 5 );
		$pdf->SetFont( 'Helvetica', '', 12 );
		self::color( $pdf, self::SOFT );
		$pdf->Cell( 0, 8, 'has completed three months of', 0, 1, 'C' );
		$pdf->SetFont( 'Helvetica', 'B', 24 );
		self::color( $pdf, self::BLUE );
		$pdf->Cell( 0, 13, 'Hands-on technical training', 0, 1, 'C' );
		$pdf->SetFont( 'Helvetica', '', 11.5 );
		self::color( $pdf, self::INK );
		$when = $r['started'] && $r['finished'] ? ', ' . date_i18n( 'j F Y', strtotime( $r['started'] ) ) . ' to ' . date_i18n( 'j F Y', strtotime( $r['finished'] ) ) : '';
		$area = array( 'Solar' => 'solar', 'IT' => 'IT' );
		$area = isset( $area[ $r['interest'] ] ) ? $area[ $r['interest'] ] : 'solar and IT';
		$pdf->Cell( 0, 7, self::t( 'in ' . $area . ' work with ' . ( ! empty( $s['legal_name'] ) ? $s['legal_name'] : $s['business'] ) . $when . '.' ), 0, 1, 'C' );
		$y = 165;
		self::color( $pdf, self::SOFT, 'draw' );
		$pdf->SetLineWidth( 0.3 );
		$pdf->Line( 45, $y, 120, $y );
		$pdf->Line( 177, $y, 252, $y );
		$pdf->SetFont( 'Helvetica', '', 10 );
		self::color( $pdf, self::SOFT );
		$pdf->SetXY( 45, $y + 2 );
		$pdf->Cell( 75, 6, 'Director', 0, 0, 'C' );
		$pdf->SetXY( 177, $y + 2 );
		$pdf->Cell( 75, 6, self::t( 'Date: ' . date_i18n( 'j F Y', strtotime( $r['finished'] ? $r['finished'] : soko_today() ) ) ), 0, 0, 'C' );
		// Seal.
		self::color( $pdf, array( 217, 122, 8 ), 'fill' );
		$pdf->Circle( 148.5, $y - 2, 13.5 );
		self::color( $pdf, self::SUN, 'fill' );
		$pdf->Circle( 148.5, $y - 2, 12 );
		self::color( $pdf, array( 255, 255, 255 ), 'draw' );
		$pdf->SetLineWidth( 0.5 );
		$pdf->Circle( 148.5, $y - 2, 10, 'D' );
		$words = preg_split( '/\s+/', strtoupper( trim( (string) $s['business'] ) ) );
		$half  = (int) ceil( count( $words ) / 2 );
		$seal  = array_filter( array( implode( ' ', array_slice( $words, 0, $half ) ), implode( ' ', array_slice( $words, $half ) ) ) );
		self::color( $pdf, array( 27, 17, 0 ) );
		$fs = 6.5;
		$pdf->SetFont( 'Helvetica', 'B', $fs );
		while ( $fs > 4.5 && max( array_map( array( $pdf, 'GetStringWidth' ), array_map( array( __CLASS__, 't' ), $seal ) ) ) > 17 ) {
			$fs -= 0.25;
			$pdf->SetFont( 'Helvetica', 'B', $fs );
		}
		$pdf->SetXY( 136.5, $y - 2 - 2 * count( $seal ) );
		foreach ( $seal as $ln ) {
			$pdf->Cell( 24, 4, self::t( $ln ), 0, 2, 'C' );
		}
		self::color( $pdf, self::SOFT );
		$pdf->SetXY( 14, 184 );
		$pdf->SetFont( 'Helvetica', '', 8.5 );
		$pdf->Cell( 269, 5, self::t( 'Certificate no. ' . $r['cert_no'] . '  ·  ' . $s['address'] . '  ·  ' . $s['phone'] ), 0, 0, 'C' );
		return $pdf->Output( 'S' );
	}

	/** How an open invoice can be paid, line by line: the current Paybill, bank and cash. */
	public static function pay_lines( $d ) {
		$s   = Soko_Settings::all();
		$ins = Soko_Mpesa::instructions( $d['number'] );
		$bk  = array_filter( (array) ( isset( $s['bank'] ) ? $s['bank'] : array() ) );
		$pay = array();
		if ( isset( $d['currency'] ) && 'USD' === $d['currency'] ) {
			// US dollar documents are paid into the USD account by bank transfer.
			$u = array_filter( (array) ( isset( $s['bank_usd'] ) ? $s['bank_usd'] : array() ) );
			if ( ! empty( $u['account'] ) ) {
				$pay[] = 'Bank transfer in US dollars: ' . ( isset( $u['name'] ) ? $u['name'] : '' ) . ( ! empty( $u['branch'] ) ? ', ' . $u['branch'] . ' branch' : '' );
				$pay[] = 'Account name: ' . ( isset( $u['account_name'] ) ? $u['account_name'] : '' );
				$pay[] = 'Account number: ' . $u['account'];
				if ( ! empty( $u['swift'] ) ) {
					$pay[] = 'SWIFT: ' . $u['swift'] . ( ! empty( $u['bank_code'] ) ? ' · Bank code ' . $u['bank_code'] : '' ) . ( ! empty( $u['branch_code'] ) ? ' · Branch code ' . $u['branch_code'] : '' );
				}
				$pay[] = 'Reference: ' . $d['number'];
			}
			return $pay;
		}
		$live = Soko_Mpesa::ready();
		if ( $live && $ins['number'] ) {
			$pay[] = 'M-Pesa ' . $ins['kind'] . ': ' . $ins['number'] . ( $ins['account'] ? ' · Account no. ' . $ins['account'] : '' );
		} elseif ( ! empty( $bk['paybill'] ) && ! empty( $bk['paybill_account'] ) ) {
			$pay[] = 'M-Pesa Paybill: ' . $bk['paybill'] . ' · Account no. ' . $bk['paybill_account'];
		}
		if ( ! empty( $bk['account'] ) && ! empty( $bk['account_name'] ) ) {
			$pay[] = 'Bank transfer: ' . ( isset( $bk['name'] ) ? $bk['name'] : '' ) . ( ! empty( $bk['branch'] ) ? ', ' . $bk['branch'] . ' branch' : '' );
			$pay[] = 'Account name: ' . $bk['account_name'];
			$pay[] = 'Account number: ' . $bk['account'];
			$pay[] = 'Reference: ' . $d['number'];
		}
		if ( $pay ) {
			$chq   = trim( (string) ( isset( $s['cheques_to'] ) ? $s['cheques_to'] : '' ) );
			if ( $chq ) {
				$pay[] = 'Cheques payable to: ' . rtrim( $chq, '. ' );
			}
			$pay[] = 'Cash: ask for an official receipt';
		}
		return $pay;
	}

	/** A line's unit as printed: the product's own unit, else Lot. */
	public static function unit_name( $u, $qty = 1 ) {
		$u = strtolower( trim( (string) $u ) );
		$map = array( 'pc' => 'Pcs', 'pcs' => 'Pcs', 'piece' => 'Pcs', 'unit' => 'Pcs', '' => 'Lot' );
		if ( isset( $map[ $u ] ) ) {
			return $map[ $u ];
		}
		return ucfirst( $u ) . ( $qty > 1 && ! preg_match( '/s$/', $u ) && strlen( $u ) > 2 ? 's' : '' );
	}

	/** A payment method as people say it: M-Pesa, Cash, or the bank account's own name. */
	public static function method_name( $m ) {
		$m = trim( (string) $m );
		if ( preg_match( '/^\d{4}$/', $m ) ) {
			$ch = Soko_Accounts::chart();
			return isset( $ch[ $m ] ) ? $ch[ $m ]['name'] : 'Bank';
		}
		$k = strtolower( str_replace( array( '-', ' ' ), '', $m ) );
		$map = array( 'mpesa' => 'M-Pesa', 'cash' => 'Cash', 'bank' => 'Bank transfer', 'banktransfer' => 'Bank transfer', 'card' => 'Card', 'cheque' => 'Cheque' );
		if ( 'mpesa_bank' === $k ) {
			$bk = (array) soko_setting( 'bank', array() );
			return 'M-Pesa to ' . ( ! empty( $bk['name'] ) ? $bk['name'] : 'bank' ) . ' Paybill';
		}
		return isset( $map[ $k ] ) ? $map[ $k ] : ucfirst( $m );
	}

	/** Write a document PDF to a temp file (for email attachments). */
	public static function doc_file( $d ) {
		$dir = get_temp_dir();
		$f   = trailingslashit( $dir ) . sanitize_file_name( $d['number'] ) . '.pdf';
		file_put_contents( $f, self::doc( $d ) ); // phpcs:ignore
		return file_exists( $f ) ? $f : '';
	}

	/**
	 * Report PDF. $sections: array of array( 'title' => '', 'head' => array(), 'rows' => array(), 'align' => array() ).
	 */
	public static function report( $title, $period, $sections, $kpis = array() ) {
		return self::pack( array( array( 'title' => $title, 'period' => $period, 'sections' => $sections, 'kpis' => $kpis ) ) );
	}

	/** Several reports in one PDF, each starting on a new page. */
	public static function pack( $reports, $cover = null ) {
		$s   = Soko_Settings::all();
		$pdf = new Soko_PDF_Doc( 'P', 'mm', 'A4' );
		$pdf->foot = $s['business'] . ' · Generated ' . date_i18n( 'j M Y H:i' );
		$pdf->AliasNbPages();
		$pdf->SetMargins( 15, 12, 15 );
		$pdf->SetAutoPageBreak( true, 20 );
		if ( $cover ) {
			$pdf->AddPage();
			self::head( $pdf, $cover['title'], array( $cover['period'] ) );
			$pdf->SetFont( 'Helvetica', '', 10.5 );
			self::color( $pdf, self::INK );
			foreach ( $cover['lines'] as $ln ) {
				$pdf->Cell( 0, 8, self::t( $ln ), 0, 1 );
			}
		}
		foreach ( $reports as $r ) {
			self::draw( $pdf, $r['title'], $r['period'], $r['sections'], isset( $r['kpis'] ) ? $r['kpis'] : array() );
		}
		return $pdf->Output( 'S' );
	}

	private static function draw( $pdf, $title, $period, $sections, $kpis ) {
		$pdf->AddPage();
		self::head( $pdf, $title, array( $period ) );
		if ( $kpis ) {
			$w = 180 / count( $kpis );
			$y = $pdf->GetY();
			foreach ( $kpis as $i => $k ) {
				self::color( $pdf, array( 236, 239, 245 ), 'fill' );
				$pdf->Rect( 15 + $i * $w + 1, $y, $w - 2, 18, 'F' );
				$pdf->SetXY( 18 + $i * $w, $y + 2 );
				$pdf->SetFont( 'Helvetica', '', 8 );
				self::color( $pdf, self::SOFT );
				$pdf->Cell( $w - 6, 5, self::t( $k[0] ), 0, 2 );
				$pdf->SetFont( 'Helvetica', 'B', 11.5 );
				self::color( $pdf, self::INK );
				$pdf->Cell( $w - 6, 7, self::t( $k[1] ), 0, 2 );
			}
			$pdf->SetY( $y + 24 );
		}
		foreach ( $sections as $sec ) {
			if ( ! empty( $sec['title'] ) ) {
				$pdf->SetFont( 'Helvetica', 'B', 11 );
				self::color( $pdf, self::BLUE );
				$pdf->Cell( 0, 8, self::t( $sec['title'] ), 0, 1 );
				self::color( $pdf, self::INK );
			}
			$n      = count( $sec['head'] );
			if ( isset( $sec['widths'] ) ) {
				$widths = $sec['widths'];
			} elseif ( $n <= 5 ) {
				$widths = array_merge( array( 180 - ( $n - 1 ) * 30 ), array_fill( 0, $n - 1, 30 ) );
			} else {
				// Many columns: share the 180 mm by the longest text in each column.
				$len = array();
				foreach ( $sec['head'] as $i => $h ) {
					$len[ $i ] = max( 6, mb_strlen( (string) $h ) );
				}
				foreach ( $sec['rows'] as $r ) {
					unset( $r['_b'] );
					foreach ( array_values( $r ) as $i => $v ) {
						$t = is_numeric( $v ) ? number_format( (float) $v ) : (string) $v;
						$len[ $i ] = max( isset( $len[ $i ] ) ? $len[ $i ] : 6, min( 30, mb_strlen( $t ) ) );
					}
				}
				$sum    = array_sum( $len );
				$widths = array();
				foreach ( $sec['head'] as $i => $h ) {
					$widths[ $i ] = round( 180 * $len[ $i ] / $sum, 1 );
				}
			}
			$small = $n > 6;
			if ( isset( $sec['align'] ) ) {
				$align = $sec['align'];
			} else {
				// Numbers right, words left.
				$align = array();
				foreach ( $sec['head'] as $i => $h ) {
					$num = true;
					foreach ( $sec['rows'] as $r ) {
						unset( $r['_b'] );
						$v = array_values( $r );
						if ( isset( $v[ $i ] ) && '' !== $v[ $i ] && null !== $v[ $i ] && ! is_numeric( $v[ $i ] ) ) {
							$num = false;
							break;
						}
					}
					$align[ $i ] = 0 === $i ? 'L' : ( $num ? 'R' : 'L' );
				}
			}
			$pdf->SetFont( 'Helvetica', 'B', $n > 6 ? 7.5 : 8.5 );
			self::color( $pdf, self::SOFT );
			self::color( $pdf, array( 212, 216, 226 ), 'draw' );
			foreach ( $sec['head'] as $i => $h ) {
				$pdf->Cell( $widths[ $i ], 7, self::t( $h ), 'B', 0, $align[ $i ] );
			}
			$pdf->Ln();
			self::color( $pdf, self::INK );
			foreach ( $sec['rows'] as $r ) {
				$bold = ! empty( $r['_b'] );
				unset( $r['_b'] );
				$pdf->SetFont( 'Helvetica', $bold ? 'B' : '', $small ? 7.5 : 9 );
				foreach ( array_values( $r ) as $i => $v ) {
					if ( is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $v ) ) {
						$v = date_i18n( 'j M Y', strtotime( substr( $v, 0, 10 ) ) );
					}
					if ( $i > 0 && is_numeric( $v ) && ! preg_match( '/^0\d/', (string) $v ) ) {
						$v = $v < 0 ? '(' . number_format( abs( $v ) ) . ')' : number_format( (float) $v );
					}
					$pdf->Cell( $widths[ $i ], 6.5, self::t( mb_strimwidth( (string) $v, 0, (int) ( $widths[ $i ] * ( $small ? 0.66 : 0.55 ) ), '…' ) ), $bold ? 'T' : 0, 0, $align[ $i ] );
				}
				$pdf->Ln();
			}
			$pdf->Ln( 4 );
		}
	}

}
