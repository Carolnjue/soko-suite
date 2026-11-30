<?php
/**
 * A small QR code encoder (byte mode, versions 1-10, error correction M), after Nayuki's reference design.
 * Returns a square matrix of booleans; the PDFs draw it as filled squares.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_QR {

	/* Per version (1-10) for level M: [ec codewords per block, blocks]. */
	private static $ecc = array( 1 => array( 10, 1 ), 2 => array( 16, 1 ), 3 => array( 26, 1 ), 4 => array( 18, 2 ), 5 => array( 24, 2 ), 6 => array( 16, 4 ), 7 => array( 18, 4 ), 8 => array( 22, 4 ), 9 => array( 22, 5 ), 10 => array( 26, 5 ) );

	private $size;
	private $mod = array();
	private $fn  = array();

	/** @return bool[][] */
	public static function matrix( $text ) {
		$data = array_values( unpack( 'C*', (string) $text ) );
		for ( $v = 1; $v <= 10; $v++ ) {
			$cap = self::data_codewords( $v ) * 8;
			$cc  = $v < 10 ? 8 : 16;
			if ( 4 + $cc + count( $data ) * 8 <= $cap ) {
				$q = new self();
				return $q->build( $v, $data );
			}
		}
		return array();
	}

	private static function raw_modules( $v ) {
		$r = ( 16 * $v + 128 ) * $v + 64;
		if ( $v >= 2 ) {
			$n  = intdiv( $v, 7 ) + 2;
			$r -= ( 25 * $n - 10 ) * $n - 55;
			if ( $v >= 7 ) {
				$r -= 36;
			}
		}
		return $r;
	}

	private static function data_codewords( $v ) {
		return intdiv( self::raw_modules( $v ), 8 ) - self::$ecc[ $v ][0] * self::$ecc[ $v ][1];
	}

	private function build( $v, $data ) {
		$this->size = $v * 4 + 17;
		$n          = $this->size;
		for ( $y = 0; $y < $n; $y++ ) {
			$this->mod[ $y ] = array_fill( 0, $n, false );
			$this->fn[ $y ]  = array_fill( 0, $n, false );
		}
		// Bit stream: mode 0100, count, bytes, terminator, padding.
		$bits = array();
		$put  = function ( $val, $len ) use ( &$bits ) {
			for ( $i = $len - 1; $i >= 0; $i-- ) {
				$bits[] = ( $val >> $i ) & 1;
			}
		};
		$put( 4, 4 );
		$put( count( $data ), $v < 10 ? 8 : 16 );
		foreach ( $data as $b ) {
			$put( $b, 8 );
		}
		$cap = self::data_codewords( $v ) * 8;
		$put( 0, min( 4, $cap - count( $bits ) ) );
		$put( 0, ( 8 - count( $bits ) % 8 ) % 8 );
		for ( $p = 0xEC; count( $bits ) < $cap; $p ^= 0xEC ^ 0x11 ) {
			$put( $p, 8 );
		}
		$cw = array();
		for ( $i = 0; $i < count( $bits ); $i += 8 ) {
			$x = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$x = ( $x << 1 ) | $bits[ $i + $j ];
			}
			$cw[] = $x;
		}
		$all = $this->interleave( $v, $cw );

		$this->patterns( $v );
		$this->place( $all );
		$best = 0;
		$min  = PHP_INT_MAX;
		for ( $m = 0; $m < 8; $m++ ) {
			$this->mask( $m );
			$this->format( $m );
			$p = $this->penalty();
			if ( $p < $min ) {
				$min  = $p;
				$best = $m;
			}
			$this->mask( $m );
		}
		$this->mask( $best );
		$this->format( $best );
		return $this->mod;
	}

	/* ---- error correction (Reed-Solomon over GF(256), poly 0x11D) ---- */

	private static function mul( $x, $y ) {
		$z = 0;
		for ( $i = 7; $i >= 0; $i-- ) {
			$z = ( $z << 1 ) ^ ( ( $z >> 7 ) * 0x11D );
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}
		return $z & 0xFF;
	}

	private static function divisor( $deg ) {
		$r = array_fill( 0, $deg, 0 );
		$r[ $deg - 1 ] = 1;
		$root = 1;
		for ( $i = 0; $i < $deg; $i++ ) {
			for ( $j = 0; $j < $deg; $j++ ) {
				$r[ $j ] = self::mul( $r[ $j ], $root );
				if ( $j + 1 < $deg ) {
					$r[ $j ] ^= $r[ $j + 1 ];
				}
			}
			$root = self::mul( $root, 2 );
		}
		return $r;
	}

	private static function remainder( $data, $div ) {
		$r = array_fill( 0, count( $div ), 0 );
		foreach ( $data as $b ) {
			$f = $b ^ array_shift( $r );
			$r[] = 0;
			foreach ( $div as $i => $c ) {
				$r[ $i ] ^= self::mul( $c, $f );
			}
		}
		return $r;
	}

	private function interleave( $v, $data ) {
		list( $ecl, $nb ) = self::$ecc[ $v ];
		$raw    = intdiv( self::raw_modules( $v ), 8 );
		$short  = $nb - $raw % $nb;
		$slen   = intdiv( $raw, $nb );
		$div    = self::divisor( $ecl );
		$blocks = array();
		$k      = 0;
		for ( $i = 0; $i < $nb; $i++ ) {
			$len = $slen - $ecl + ( $i < $short ? 0 : 1 );
			$dat = array_slice( $data, $k, $len );
			$k  += $len;
			$ec  = self::remainder( $dat, $div );
			if ( $i < $short ) {
				$dat[] = null; // keeps short blocks aligned
			}
			$blocks[] = array_merge( $dat, $ec );
		}
		$out = array();
		$bl  = count( $blocks[0] );
		for ( $i = 0; $i < $bl; $i++ ) {
			foreach ( $blocks as $j => $b ) {
				if ( $i !== $slen - $ecl || $j >= $short ) {
					$out[] = $b[ $i ];
				}
			}
		}
		return $out;
	}

	/* ---- function patterns ---- */

	private function set( $x, $y, $dark ) {
		$this->mod[ $y ][ $x ] = (bool) $dark;
		$this->fn[ $y ][ $x ]  = true;
	}

	private function patterns( $v ) {
		$n = $this->size;
		for ( $i = 0; $i < $n; $i++ ) {
			$this->set( 6, $i, 0 === $i % 2 );
			$this->set( $i, 6, 0 === $i % 2 );
		}
		foreach ( array( array( 3, 3 ), array( $n - 4, 3 ), array( 3, $n - 4 ) ) as $c ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $c[0] + $dx;
					$y = $c[1] + $dy;
					if ( $x >= 0 && $x < $n && $y >= 0 && $y < $n ) {
						$d = max( abs( $dx ), abs( $dy ) );
						$this->set( $x, $y, 2 !== $d && 4 !== $d );
					}
				}
			}
		}
		$pos = self::align_pos( $v );
		$np  = count( $pos );
		foreach ( $pos as $i => $a ) {
			foreach ( $pos as $j => $b ) {
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $np - 1 === $j ) || ( $np - 1 === $i && 0 === $j ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$this->set( $a + $dx, $b + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
					}
				}
			}
		}
		$this->format( 0 ); // reserve
		if ( $v >= 7 ) {
			$r = $v;
			for ( $i = 0; $i < 12; $i++ ) {
				$r = ( $r << 1 ) ^ ( ( $r >> 11 ) * 0x1F25 );
			}
			$bits = ( $v << 12 ) | $r;
			for ( $i = 0; $i < 18; $i++ ) {
				$bit = ( $bits >> $i ) & 1;
				$a   = $n - 11 + $i % 3;
				$b   = intdiv( $i, 3 );
				$this->set( $a, $b, $bit );
				$this->set( $b, $a, $bit );
			}
		}
	}

	private static function align_pos( $v ) {
		if ( 1 === $v ) {
			return array();
		}
		$num  = intdiv( $v, 7 ) + 2;
		$step = 32 === $v ? 26 : intdiv( $v * 4 + $num * 2 + 1, $num * 2 - 2 ) * 2;
		$r    = array( 6 );
		for ( $p = $v * 4 + 10; count( $r ) < $num; $p -= $step ) {
			array_splice( $r, 1, 0, array( $p ) );
		}
		return $r;
	}

	private function format( $mask ) {
		$data = ( 0 << 3 ) | $mask; // level M = 00
		$r    = $data;
		for ( $i = 0; $i < 10; $i++ ) {
			$r = ( $r << 1 ) ^ ( ( $r >> 9 ) * 0x537 );
		}
		$bits = ( ( $data << 10 ) | $r ) ^ 0x5412;
		$n    = $this->size;
		$b    = function ( $i ) use ( $bits ) { return ( $bits >> $i ) & 1; };
		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set( 8, $i, $b( $i ) );
		}
		$this->set( 8, 7, $b( 6 ) );
		$this->set( 8, 8, $b( 7 ) );
		$this->set( 7, 8, $b( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set( 14 - $i, 8, $b( $i ) );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->set( $n - 1 - $i, 8, $b( $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set( 8, $n - 15 + $i, $b( $i ) );
		}
		$this->set( 8, $n - 8, 1 );
	}

	private function place( $cw ) {
		$n = $this->size;
		$i = 0;
		$total = count( $cw ) * 8;
		for ( $right = $n - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $n; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x  = $right - $j;
					$up = 0 === ( ( $right + 1 ) & 2 );
					$y  = $up ? $n - 1 - $vert : $vert;
					if ( ! $this->fn[ $y ][ $x ] && $i < $total ) {
						$this->mod[ $y ][ $x ] = (bool) ( ( $cw[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1 );
						$i++;
					}
				}
			}
		}
	}

	private function mask( $m ) {
		$n = $this->size;
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				switch ( $m ) {
					case 0: $inv = 0 === ( $x + $y ) % 2; break;
					case 1: $inv = 0 === $y % 2; break;
					case 2: $inv = 0 === $x % 3; break;
					case 3: $inv = 0 === ( $x + $y ) % 3; break;
					case 4: $inv = 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2; break;
					case 5: $inv = 0 === $x * $y % 2 + $x * $y % 3; break;
					case 6: $inv = 0 === ( $x * $y % 2 + $x * $y % 3 ) % 2; break;
					default: $inv = 0 === ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
				}
				if ( $inv && ! $this->fn[ $y ][ $x ] ) {
					$this->mod[ $y ][ $x ] = ! $this->mod[ $y ][ $x ];
				}
			}
		}
	}

	/** Simplified penalty (runs, 2x2 blocks, finder-like patterns, balance) for choosing a mask. */
	private function penalty() {
		$n = $this->size;
		$p = 0;
		$m = $this->mod;
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $a = 0; $a < $n; $a++ ) {
				$run  = 0;
				$prev = null;
				$line = '';
				for ( $b = 0; $b < $n; $b++ ) {
					$c     = $pass ? $m[ $b ][ $a ] : $m[ $a ][ $b ];
					$line .= $c ? '1' : '0';
					if ( $c === $prev ) {
						$run++;
						if ( 5 === $run ) {
							$p += 3;
						} elseif ( $run > 5 ) {
							$p++;
						}
					} else {
						$run  = 1;
						$prev = $c;
					}
				}
				$p += 40 * ( substr_count( $line, '10111010000' ) + substr_count( $line, '00001011101' ) );
			}
		}
		$dark = 0;
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				$dark += $m[ $y ][ $x ] ? 1 : 0;
				if ( $x < $n - 1 && $y < $n - 1 && $m[ $y ][ $x ] === $m[ $y ][ $x + 1 ] && $m[ $y ][ $x ] === $m[ $y + 1 ][ $x ] && $m[ $y ][ $x ] === $m[ $y + 1 ][ $x + 1 ] ) {
					$p += 3;
				}
			}
		}
		$p += intdiv( abs( $dark * 20 - $n * $n * 10 ), $n * $n ) * 10;
		return $p;
	}

	/** Draw onto an FPDF page: top-left at ($x,$y), width $w mm (includes a 2-module quiet zone). */
	public static function draw( $pdf, $text, $x, $y, $w ) {
		$m = self::matrix( $text );
		$n = count( $m );
		if ( ! $n ) {
			return;
		}
		$u = $w / ( $n + 4 );
		$pdf->SetFillColor( 255, 255, 255 );
		$pdf->Rect( $x, $y, $w, $w, 'F' );
		$pdf->SetFillColor( 0, 0, 0 );
		for ( $r = 0; $r < $n; $r++ ) {
			$c = 0;
			while ( $c < $n ) {
				if ( $m[ $r ][ $c ] ) {
					$s = $c;
					while ( $c < $n && $m[ $r ][ $c ] ) {
						$c++;
					}
					$pdf->Rect( $x + ( $s + 2 ) * $u, $y + ( $r + 2 ) * $u, ( $c - $s ) * $u + 0.01, $u + 0.01, 'F' );
				} else {
					$c++;
				}
			}
		}
	}
}
