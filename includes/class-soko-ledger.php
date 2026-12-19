<?php
/**
 * Business logic: products, customers, documents, payments and stock.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Ledger {

	/* ------------------------------------------------------------ products */

	/** Storefront mode: stock shown to customers excludes stock held for unpaid web orders. */
	public static $storefront = false;
	private static $held_cache = null;

	/** Units held for unpaid website orders placed in the last 48 hours, by product. */
	public static function held() {
		if ( null !== self::$held_cache ) {
			return self::$held_cache;
		}
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( soko_now() . ' -48 hours' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT l.product_id AS pid, SUM(l.qty) AS q FROM ' . soko_t( 'lines' ) . ' l JOIN ' . soko_t( 'docs' ) . " d ON d.id = l.doc_id WHERE d.type = 'invoice' AND d.source = 'web' AND d.status <> 'void' AND d.paid < d.total AND d.fulfil <> 'delivered' AND COALESCE(d.meta,'') NOT LIKE %s AND d.created >= %s AND l.product_id > 0 GROUP BY l.product_id", '%stock_done%', $since ), ARRAY_A ); // phpcs:ignore
		self::$held_cache = array();
		foreach ( (array) $rows as $x ) {
			self::$held_cache[ (int) $x['pid'] ] = (float) $x['q'];
		}
		return self::$held_cache;
	}

	public static function product_row( $r ) {
		if ( ! $r ) {
			return null;
		}
		$r          = (array) $r;
		// A package (a ready-made system) is made of other products: its cost is theirs, and it can be supplied while every part can.
		$r['min_price'] = isset( $r['min_price'] ) ? (float) $r['min_price'] : 0;
		$raw_parts      = isset( $r['parts'] ) && is_string( $r['parts'] ) ? $r['parts'] : '[]';
		$r['parts']     = array();
		if ( 'package' === ( isset( $r['kind'] ) ? $r['kind'] : '' ) ) {
			$pc = 0;
			$av = null;
			foreach ( (array) json_decode( $raw_parts, true ) as $pt ) {
				$cp = isset( $pt['product_id'] ) ? self::product( (int) $pt['product_id'] ) : null;
				$q  = isset( $pt['qty'] ) ? (float) $pt['qty'] : 0;
				if ( ! $cp || $q <= 0 || 'package' === $cp['kind'] ) {
					continue;
				}
				$r['parts'][] = array( 'product_id' => (int) $cp['id'], 'name' => $cp['name'], 'qty' => $q, 'unit' => $cp['unit'], 'cost' => (float) $cp['cost'], 'stock' => (float) $cp['stock'], 'kind' => $cp['kind'], 'cat' => $cp['cat'] );
				$pc          += $q * (float) $cp['cost'];
				if ( 'product' === $cp['kind'] ) {
					$n  = floor( max( 0, isset( $cp['available'] ) ? $cp['available'] : $cp['stock'] ) / $q );
					$av = null === $av ? $n : min( $av, $n );
				}
			}
			$r['cost']      = round( $pc, 2 );
			$r['parts_cost'] = round( $pc, 2 );
			$r['stock']     = null === $av ? 0 : $av;
			$r['available'] = $r['stock'];
			$r['held']      = 0;
		}
		if ( 'product' === ( isset( $r['kind'] ) ? $r['kind'] : '' ) ) {
			$h           = self::held();
			$r['held']   = isset( $h[ (int) $r['id'] ] ) ? $h[ (int) $r['id'] ] : 0;
			$r['available'] = max( 0, (float) $r['stock'] - $r['held'] );
			if ( self::$storefront ) {
				$r['stock'] = $r['available'];
			}
		}
		$r['specs'] = soko_json( $r['specs'] );
		$r['images'] = soko_abs( soko_json( $r['images'] ) );
		if ( $r['images'] && 1 === count( $r['images'] ) && false !== strpos( $r['images'][0], '/assets/seed/prod-' ) ) {
			$cat0 = soko_category( $r['cat'] );
			if ( ! empty( $cat0['gallery'] ) && count( $cat0['gallery'] ) > 1 ) {
				$r['images'] = array(); // sample photo shared by several products: rotate through the category gallery
			}
		}
		if ( ! $r['images'] ) {
			$cat = soko_category( $r['cat'] );
			if ( ! empty( $cat['gallery'] ) ) {
				$g             = array_values( (array) $cat['gallery'] );
				$r['images']   = array( $g[ (int) $r['id'] % count( $g ) ] );
				$r['cat_image'] = 1;
			} elseif ( ! empty( $cat['image'] ) ) {
				$r['images']   = array( $cat['image'] );
				$r['cat_image'] = 1;
			}
		}
		foreach ( array( 'id', 'featured', 'visible', 'vatable', 'sort' ) as $k ) {
			$r[ $k ] = (int) $r[ $k ];
		}
		foreach ( array( 'price', 'was', 'cost', 'stock', 'reorder', 'watts', 'kwh', 'install_fee' ) as $k ) {
			$r[ $k ] = (float) $r[ $k ];
		}
		// An online offer (a set number of pieces at a special price, website only) is live while pieces are left and the end date has not passed.
		$op = isset( $r['offer_price'] ) ? (float) $r['offer_price'] : 0;
		$ol = isset( $r['offer_left'] ) ? (float) $r['offer_left'] : 0;
		$oe = isset( $r['offer_ends'] ) && $r['offer_ends'] && '0000-00-00' !== $r['offer_ends'] ? (string) $r['offer_ends'] : '';
		$r['offer_price'] = $op;
		$r['offer_qty']   = isset( $r['offer_qty'] ) ? (float) $r['offer_qty'] : 0;
		$r['offer_left']  = $ol;
		$r['offer_ends']  = $oe;
		$r['offer']       = ( $op > 0 && $ol > 0 && ( '' === $oe || $oe >= soko_today() ) ) ? array( 'price' => $op, 'qty' => $r['offer_qty'], 'left' => $ol, 'ends' => $oe ) : null;
		$c           = soko_category( $r['cat'] );
		$r['cat_name'] = $c['name'];
		$r['icon']   = $c['icon'];
		$r['url']    = home_url( '/product/' . $r['slug'] . '/' );
		if ( ! $r['install_fee'] && 'product' === $r['kind'] && $r['price'] >= 9000 ) {
			$r['install_fee'] = max( 2500, round( $r['price'] * (float) soko_setting( 'install_rate', 8 ) / 100 / 500 ) * 500 );
		}
		return $r;
	}

	public static function products( $args = array() ) {
		global $wpdb;
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['visible'] ) ) {
			$where[] = 'visible = 1';
		}
		if ( ! empty( $args['cat'] ) ) {
			$where[] = 'cat = %s';
			$vals[]  = $args['cat'];
		}
		if ( ! empty( $args['ids'] ) ) {
			$ids     = array_map( 'intval', (array) $args['ids'] );
			$where[] = 'id IN (' . implode( ',', $ids ?: array( 0 ) ) . ')';
		}
		if ( ! empty( $args['q'] ) ) {
			// Common local spellings: "invertor", "betri", "panal", "charge controler".
			$args['q'] = preg_replace( array( '/invertor/i', '/\bbet(t)?r(i|y)\b/i', '/panal/i', '/controler/i', '/bateri/i', '/camera?s?\b/i' ), array( 'inverter', 'batter', 'panel', 'controller', 'batter', 'cam' ), trim( $args['q'] ) );
			$syn   = preg_match( '/repair|fault|fix|broken|service|not working/i', $args['q'] );
			$cats  = soko_categories();
			$stop  = array( 'and', 'for', 'the', 'with', 'of', 'a', 'an', 'in', 'to', 'solar' );
			$words = array_values( array_filter( preg_split( '/[\s,\/&+]+/', strtolower( $args['q'] ) ), function ( $w ) { return '' !== $w && preg_match( '/[a-z0-9]/', $w ); } ) );
			if ( count( $words ) > 1 ) {
				$words = array_values( array_diff( $words, $stop ) ) ?: $words; // "solar kit" still finds kits
			}
			$parts = array();
			foreach ( array_slice( $words, 0, 6 ) as $w ) {
				// Plurals: panels, batteries, inverters, heaters, "5kw" and "5 kw".
				$stem = preg_replace( array( '/ies$/', '/(ches|shes|xes|ses)$/', '/s$/' ), array( 'y', '', '' ), $w );
				$stem = preg_replace( '/^(\d+(?:\.\d+)?)\s*(kw|kva|kwh|w|ah|v)$/', '$1 $2', $stem );
				$stem = strlen( $stem ) >= 3 || is_numeric( $stem ) ? $stem : $w;
				if ( 'battery' === $stem ) {
					$stem = 'batter';
				}
				$alts = array_unique( array( $stem, str_replace( ' ', '', $stem ) ) );
				$or   = array();
				foreach ( $alts as $a ) {
					$lk  = '%' . $wpdb->esc_like( $a ) . '%';
					$or[] = 'name LIKE %s OR sku LIKE %s OR brand LIKE %s OR runs LIKE %s OR description LIKE %s OR specs LIKE %s';
					array_push( $vals, $lk, $lk, $lk, $lk, $lk, $lk );
				}
				$cm = array();
				foreach ( $cats as $c ) {
					if ( false !== stripos( $c['name'], $stem ) || false !== stripos( $c['id'], $stem ) || false !== stripos( $c['name'], $w ) || ( strlen( $stem ) > 4 && false !== stripos( $c['name'], substr( $stem, 0, -1 ) ) ) ) {
						$cm[] = $c['id'];
					}
				}
				if ( $cm ) {
					$or[] = 'cat IN (' . implode( ',', array_fill( 0, count( $cm ), '%s' ) ) . ')';
					$vals = array_merge( $vals, $cm );
				}
				if ( $syn ) {
					$or[] = 'name LIKE %s OR name LIKE %s';
					array_push( $vals, '%maintenance%', '%survey%' );
				}
				$parts[] = '(' . implode( ' OR ', $or ) . ')';
			}
			if ( $parts ) {
				$where[] = '(' . implode( ' AND ', $parts ) . ')';
			}
		}
		$order = 'sort ASC, id ASC';
		if ( ! empty( $args['sort'] ) ) {
			$map   = array( 'lo' => 'price ASC', 'hi' => 'price DESC', 'az' => 'name ASC', 'new' => 'id DESC' );
			$order = isset( $map[ $args['sort'] ] ) ? $map[ $args['sort'] ] : $order;
		}
		$sql = 'SELECT * FROM ' . soko_t( 'products' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $order;
		$rows = $vals ? $wpdb->get_results( $wpdb->prepare( $sql, $vals ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
		return array_map( array( __CLASS__, 'product_row' ), $rows );
	}

	public static function product( $id_or_slug ) {
		global $wpdb;
		$t = soko_t( 'products' );
		$r = is_numeric( $id_or_slug )
			? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id_or_slug ) )
			: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE slug = %s", $id_or_slug ) );
		return self::product_row( $r );
	}

	/**
	 * Document lines with each package opened into its parts, for stock, materials and costing.
	 * Each part carries its share of the package price, in proportion to its cost.
	 */
	public static function parts_lines( $lines ) {
		$out = array();
		foreach ( (array) $lines as $l ) {
			$p = ! empty( $l['product_id'] ) ? self::product( (int) $l['product_id'] ) : null;
			if ( ! $p || 'package' !== $p['kind'] || empty( $p['parts'] ) ) {
				$out[] = $l;
				continue;
			}
			$pq    = (float) $l['qty'];
			$total = 0;
			foreach ( $p['parts'] as $pt ) {
				$total += $pt['qty'] * $pt['cost'];
			}
			foreach ( $p['parts'] as $pt ) {
				$share = $total > 0 ? $pt['qty'] * $pt['cost'] / $total : 1 / count( $p['parts'] );
				$q     = $pq * $pt['qty'];
				$out[] = array_merge( $l, array(
					'product_id'  => $pt['product_id'],
					'description' => $pt['name'],
					'qty'         => $q,
					'price'       => $q > 0 ? round( (float) $l['price'] * $pq * $share / $q, 2 ) : 0,
					'cost'        => $pt['cost'],
					'unit'        => $pt['unit'],
					'kind'        => $pt['kind'],
					'package'     => $p['name'],
				) );
			}
		}
		return $out;
	}

	/** The parts of a package, as one line of text for documents: "2 × 550 W panel, 1 × 5 kVA inverter". */
	public static function parts_text( $p ) {
		// The main items by name; cables, connectors, rails and other small parts as one "installation accessories",
		// so a package stays one clear line on the quotation (the full list is on the materials sheet).
		$main = array();
		$acc  = false;
		foreach ( (array) $p['parts'] as $pt ) {
			$cat = isset( $pt['cat'] ) ? (string) $pt['cat'] : '';
			$cn  = $cat ? soko_category( $cat ) : null;
			if ( 'acc' === $cat || ( $cn && preg_match( '/accessor|cable|mount/i', $cn['name'] ) ) ) {
				$acc = true;
				continue;
			}
			$main[] = soko_num( $pt['qty'] ) . ' × ' . $pt['name'];
		}
		if ( ! $main ) {
			return $acc ? 'installation accessories' : '';
		}
		return implode( ', ', $main ) . ( $acc ? ' and installation accessories' : '' );
	}

	public static function product_by_sku( $sku ) {
		global $wpdb;
		$t = soko_t( 'products' );
		return self::product_row( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE sku = %s", $sku ) ) );
	}

	public static function save_product( $d, $id = 0 ) {
		global $wpdb;
		$fields = array( 'sku', 'name', 'cat', 'brand', 'kind', 'price', 'was', 'cost', 'reorder', 'unit', 'runs', 'description', 'warranty', 'tag', 'watts', 'kwh', 'install_fee', 'featured', 'visible', 'vatable', 'sort', 'min_price' );
		if ( isset( $d['parts'] ) && is_array( $d['parts'] ) ) {
			$pts = array();
			foreach ( $d['parts'] as $pt ) {
				$pp = isset( $pt['product_id'] ) ? (int) $pt['product_id'] : 0;
				$pq = isset( $pt['qty'] ) ? (float) $pt['qty'] : 0;
				if ( $pp && $pq > 0 && $pp !== (int) $id ) {
					$pts[] = array( 'product_id' => $pp, 'qty' => $pq );
				}
			}
			$parts_json = wp_json_encode( $pts );
		}
		// Online offer: setting the number of pieces starts the count again; clearing the price ends the offer.
		if ( isset( $d['offer_price'] ) || isset( $d['offer_qty'] ) || isset( $d['offer_ends'] ) ) {
			$cur_o = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT offer_price, offer_qty, offer_left, offer_ends FROM ' . soko_t( 'products' ) . ' WHERE id = %d', $id ), ARRAY_A ) : null; // phpcs:ignore
			$o_p   = max( 0, (float) ( isset( $d['offer_price'] ) ? $d['offer_price'] : ( $cur_o ? $cur_o['offer_price'] : 0 ) ) );
			$o_q   = max( 0, (float) ( isset( $d['offer_qty'] ) ? $d['offer_qty'] : ( $cur_o ? $cur_o['offer_qty'] : 0 ) ) );
			$o_e   = isset( $d['offer_ends'] ) ? ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d['offer_ends'] ) ? $d['offer_ends'] : null ) : ( $cur_o && $cur_o['offer_ends'] && '0000-00-00' !== $cur_o['offer_ends'] ? $cur_o['offer_ends'] : null );
			$extra = array( 'offer_price' => $o_p, 'offer_qty' => $o_q, 'offer_ends' => $o_e );
			if ( ! $cur_o || (float) $cur_o['offer_qty'] !== $o_q || ( (float) $cur_o['offer_price'] <= 0 && $o_p > 0 ) ) {
				$extra['offer_left'] = $o_q;
			}
			if ( $o_p <= 0 ) {
				$extra['offer_left'] = 0;
			}
		}
		$row    = array();
		foreach ( $fields as $f ) {
			if ( isset( $d[ $f ] ) ) {
				$row[ $f ] = is_string( $d[ $f ] ) ? ( 'description' === $f ? wp_kses_post( $d[ $f ] ) : sanitize_text_field( $d[ $f ] ) ) : $d[ $f ];
			}
		}
		if ( isset( $d['specs'] ) ) {
			$specs = array();
			foreach ( (array) $d['specs'] as $k => $v ) {
				if ( is_array( $v ) && isset( $v['k'] ) ) {
					$k = $v['k'];
					$v = $v['v'];
				}
				if ( '' !== trim( (string) $k ) ) {
					$specs[ sanitize_text_field( $k ) ] = sanitize_text_field( $v );
				}
			}
			$row['specs'] = wp_json_encode( $specs );
		}
		if ( isset( $d['images'] ) ) {
			$row['images'] = wp_json_encode( soko_rel( array_values( array_filter( array_map( 'esc_url_raw', soko_abs( (array) $d['images'] ) ) ) ) ) );
		}
		if ( ! empty( $extra ) ) {
			$row = array_merge( $row, $extra );
		}
		if ( isset( $parts_json ) ) {
			$row['parts'] = $parts_json;
		}
		if ( isset( $row['kind'] ) && ! in_array( $row['kind'], array( 'product', 'service', 'package' ), true ) ) {
			$row['kind'] = 'product';
		}
		$row['updated'] = soko_now();
		if ( isset( $d['name'] ) && ( ! $id || ! empty( $d['reslug'] ) ) ) {
			$row['slug'] = self::unique_slug( sanitize_title( $d['name'] ), $id );
		}
		if ( $id ) {
			$wpdb->update( soko_t( 'products' ), $row, array( 'id' => $id ) );
		} else {
			$row['created'] = soko_now();
			$row['stock']   = isset( $d['stock'] ) ? (float) $d['stock'] : 0;
			$wpdb->insert( soko_t( 'products' ), $row );
			$id = (int) $wpdb->insert_id;
			if ( $row['stock'] ) {
				self::move( $id, $row['stock'], 'Opening stock', '' , false );
			}
		}
		if ( $id && isset( $d['stock'] ) && isset( $d['_adjust_reason'] ) ) {
			$cur = self::product( $id );
			$diff = (float) $d['stock'] - $cur['stock'];
			if ( $diff ) {
				self::move( $id, $diff, sanitize_text_field( $d['_adjust_reason'] ), 'Adjustment' );
			}
		}
		soko_log( 'Saved product', 'product', $id );
		return self::product( $id );
	}

	private static function unique_slug( $slug, $id ) {
		global $wpdb;
		$t    = soko_t( 'products' );
		$base = $slug ? $slug : 'product';
		$i    = 2;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE slug = %s AND id <> %d", $slug, $id ) ) ) {
			$slug = $base . '-' . $i++;
		}
		return $slug;
	}

	/** Record a stock movement and update the product. */
	public static function move( $product_id, $qty, $reason, $ref = '', $apply = true, $cost = null, $date = null, $job_id = 0 ) {
		global $wpdb;
		$wpdb->insert(
			soko_t( 'moves' ),
			array(
				'job_id'     => (int) $job_id,
				'product_id' => $product_id,
				'qty'        => $qty,
				'reason'     => $reason,
				'ref'        => $ref,
				'cost'       => null !== $cost ? (float) $cost : (float) $wpdb->get_var( $wpdb->prepare( 'SELECT cost FROM ' . soko_t( 'products' ) . ' WHERE id = %d', $product_id ) ), // phpcs:ignore
				'user_id'    => get_current_user_id(),
				'created'    => $date && substr( $date, 0, 10 ) !== soko_today() ? substr( $date, 0, 10 ) . ' 12:00:00' : soko_now(),
			)
		);
		if ( $apply ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . soko_t( 'products' ) . ' SET stock = stock + %f WHERE id = %d', $qty, $product_id ) ); // phpcs:ignore
		}
	}

	/* ----------------------------------------------------------- customers */

	public static function customer( $id ) {
		global $wpdb;
		$t = soko_t( 'customers' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A );
	}

	public static function supplier( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'suppliers' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
	}

	/** Find a customer by phone or create one. */
	public static function customer_for( $d ) {
		global $wpdb;
		$t     = soko_t( 'customers' );
		$phone = soko_phone( isset( $d['phone'] ) ? $d['phone'] : '' );
		if ( $phone ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE phone = %s", $phone ) );
			if ( $id ) {
				$upd  = array();
				$acct = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
				$same = empty( $d['name'] ) || 0 === strcasecmp( trim( $d['name'] ), trim( (string) $acct['name'] ) );
				foreach ( array( 'email', 'kra', 'county', 'address' ) as $k ) {
					// Someone else on a shared phone: fill gaps only, never replace the account holder's details.
					if ( ! $same && ! empty( $acct[ $k ] ) ) {
						continue;
					}
					if ( ! empty( $d[ $k ] ) && ( 'email' !== $k || is_email( $d[ $k ] ) ) ) {
						$upd[ $k ] = 'kra' === $k ? strtoupper( trim( sanitize_text_field( $d[ $k ] ) ) ) : sanitize_text_field( $d[ $k ] );
					}
				}
				if ( $upd ) {
					$wpdb->update( $t, $upd, array( 'id' => $id ) );
				}
				return (int) $id;
			}
		}
		return self::save_customer( array_merge( $d, array( 'phone' => $phone ) ) );
	}

	public static function save_customer( $d, $id = 0 ) {
		global $wpdb;
		$row = array();
		foreach ( array( 'name', 'type', 'phone', 'email', 'kra', 'county', 'address', 'notes' ) as $k ) {
			if ( isset( $d[ $k ] ) ) {
				$row[ $k ] = 'notes' === $k ? sanitize_textarea_field( $d[ $k ] ) : sanitize_text_field( $d[ $k ] );
			}
		}
		if ( isset( $row['phone'] ) ) {
			$row['phone'] = soko_phone( $row['phone'] );
		}
		if ( isset( $row['kra'] ) ) {
			$row['kra'] = strtoupper( $row['kra'] );
		}
		if ( $id ) {
			$wpdb->update( soko_t( 'customers' ), $row, array( 'id' => $id ) );
			return (int) $id;
		}
		$row['created'] = soko_now();
		if ( empty( $row['name'] ) ) {
			$row['name'] = 'Walk-in customer';
		}
		$wpdb->insert( soko_t( 'customers' ), $row );
		return (int) $wpdb->insert_id;
	}

	/* ----------------------------------------------------------- documents */

	public static function doc( $id_or_number ) {
		global $wpdb;
		$t = soko_t( 'docs' );
		$d = is_numeric( $id_or_number )
			? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id_or_number ), ARRAY_A )
			: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE number = %s", $id_or_number ), ARRAY_A );
		return $d ? self::doc_out( $d ) : null;
	}

	public static function doc_out( $d, $with_lines = true ) {
		global $wpdb;
		foreach ( array( 'subtotal', 'vat', 'total', 'paid' ) as $k ) {
			$d[ $k ] = (float) $d[ $k ];
		}
		$d['id']          = (int) $d['id'];
		$d['customer_id'] = (int) $d['customer_id'];
		$d['currency']    = isset( $d['currency'] ) && $d['currency'] ? strtoupper( $d['currency'] ) : 'KES';
		$d['rate']        = isset( $d['rate'] ) ? (float) $d['rate'] : 1;
		$d['job_costed']  = isset( $d['job_costed'] ) ? (int) $d['job_costed'] : 0;
		$d['job_id']      = isset( $d['job_id'] ) ? (int) $d['job_id'] : 0;
		$d['parent_id']   = (int) $d['parent_id'];
		$d['meta']        = soko_json( $d['meta'] );
		$d['balance']     = 'void' === $d['status'] || 'invoice' !== $d['type'] ? 0 : max( 0, round( $d['total'] - $d['paid'], 2 ) );
		$d['state']       = self::state( $d );
		if ( 'invoice' === $d['type'] ) {
			$d['credited'] = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(total),0) FROM ' . soko_t( 'docs' ) . " WHERE type = 'credit' AND status <> 'void' AND parent_id = %d", $d['id'] ) ); // phpcs:ignore
		}
		if ( $with_lines && 'invoice' === $d['type'] && ! $d['job_id'] ) {
			$d['job_id'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . soko_t( 'jobs' ) . ' WHERE doc_id = %d ORDER BY id LIMIT 1', $d['id'] ) ); // phpcs:ignore
		}
		if ( $with_lines && 'invoice' === $d['type'] && $d['customer_id'] && $d['balance'] > 0 ) {
			$d['customer_credit'] = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(paid - total) FROM ' . soko_t( 'docs' ) . " WHERE type = 'invoice' AND status <> 'void' AND customer_id = %d AND paid > total", $d['customer_id'] ) ); // phpcs:ignore
		}
		if ( $with_lines ) {
			$d['lines'] = $wpdb->get_results( $wpdb->prepare( 'SELECT l.*, p.kind, p.unit AS product_unit FROM ' . soko_t( 'lines' ) . ' l LEFT JOIN ' . soko_t( 'products' ) . ' p ON p.id = l.product_id WHERE l.doc_id = %d ORDER BY l.sort, l.id', $d['id'] ), ARRAY_A ); // phpcs:ignore
			foreach ( $d['lines'] as &$l ) {
				foreach ( array( 'qty', 'price', 'cost' ) as $k ) {
					$l[ $k ] = (float) $l[ $k ];
				}
				$l['product_id'] = (int) $l['product_id'];
				$l['vatable']    = (int) $l['vatable'];
			}
			$d['customer'] = $d['customer_id'] ? self::customer( $d['customer_id'] ) : null;
			if ( ! empty( $d['meta']['contact'] ) && ! empty( $d['customer'] ) ) {
				$d['customer']['account_name'] = $d['customer']['name'];
				$d['customer']['name']         = $d['meta']['contact'];
				if ( array_key_exists( 'contact_email', $d['meta'] ) ) {
					$d['customer']['email'] = $d['meta']['contact_email'];
				}
				if ( array_key_exists( 'contact_kra', $d['meta'] ) ) {
					$d['customer']['kra'] = $d['meta']['contact_kra'];
				}
				if ( array_key_exists( 'contact_address', $d['meta'] ) ) {
					$d['customer']['address'] = $d['meta']['contact_address'];
					$d['customer']['county']  = '';
				}
			}
		}
		$d['pay_url'] = home_url( '/track/?doc=' . rawurlencode( $d['number'] ) . '&t=' . $d['token'] );
		if ( 'quote' === $d['type'] && class_exists( 'Soko_Portal' ) ) {
			$d['quote_url'] = Soko_Portal::quote_url( $d );
		}
		if ( 'invoice' === $d['type'] ) {
			$d['advance'] = self::advance( $d );
			$d['pending'] = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM ' . soko_t( 'payments' ) . " WHERE doc_id = %d AND status = 'pending'", $d['id'] ) ); // phpcs:ignore
		}
		return $d;
	}

	/** Human state used for badges and filters. */
	public static function state( $d ) {
		if ( 'invoice' === $d['type'] ) {
			if ( 'void' === $d['status'] ) {
				return 'void';
			}
			if ( $d['total'] > 0 && $d['paid'] >= $d['total'] - 0.5 ) {
				return 'paid';
			}
			if ( $d['due'] && $d['due'] < soko_today() ) {
				return 'overdue';
			}
			return $d['paid'] > 0 ? 'partial' : 'unpaid';
		}
		if ( 'quote' === $d['type'] && in_array( $d['status'], array( 'draft', 'sent' ), true ) && $d['due'] && $d['due'] < soko_today() ) {
			return 'expired';
		}
		return $d['status'];
	}

	/** Totals from lines. Prices are VAT-inclusive by default. */
	public static function totals( $lines ) {
		$rate  = soko_setting( 'vat_registered' ) ? (float) soko_setting( 'vat_rate', 16 ) : 0;
		$incl  = (int) soko_setting( 'prices_incl_vat', 1 );
		$gross = 0;
		$vat   = 0;
		foreach ( $lines as $l ) {
			$amt = (float) $l['qty'] * (float) $l['price'];
			if ( $incl ) {
				$gross += $amt;
				$vat   += ! empty( $l['vatable'] ) ? $amt * $rate / ( 100 + $rate ) : 0;
			} else {
				$v      = ! empty( $l['vatable'] ) ? $amt * $rate / 100 : 0;
				$gross += $amt + $v;
				$vat   += $v;
			}
		}
		return array( 'total' => round( $gross, 2 ), 'vat' => round( $vat, 2 ), 'subtotal' => round( $gross - $vat, 2 ) );
	}

	/**
	 * Create or update a quote or invoice.
	 * $d: type, customer_id or customer{}, lines[{product_id,description,qty,price}], date, due, notes, source, meta
	 */
	public static function save_doc( $d, $id = 0 ) {
		global $wpdb;
		$type = isset( $d['type'] ) ? $d['type'] : 'invoice';
		if ( empty( $d['customer_id'] ) && ! empty( $d['customer'] ) ) {
			$d['customer_id'] = self::customer_for( $d['customer'] );
			// A shared or family phone: keep the name this order was placed under.
			$typed = trim( sanitize_text_field( isset( $d['customer']['name'] ) ? $d['customer']['name'] : '' ) );
			$known = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . soko_t( 'customers' ) . ' WHERE id = %d', $d['customer_id'] ) ); // phpcs:ignore
			if ( $typed && strcasecmp( $typed, $known ) ) {
				$d['meta'] = array_merge(
					isset( $d['meta'] ) ? (array) $d['meta'] : array(),
					array(
						'contact'         => $typed,
						'contact_email'   => isset( $d['customer']['email'] ) && is_email( $d['customer']['email'] ) ? sanitize_email( $d['customer']['email'] ) : '',
						'contact_kra'     => strtoupper( trim( sanitize_text_field( isset( $d['customer']['kra'] ) ? $d['customer']['kra'] : '' ) ) ),
						'contact_address' => trim( sanitize_text_field( ( isset( $d['customer']['address'] ) ? $d['customer']['address'] : '' ) . ( ! empty( $d['customer']['county'] ) ? ', ' . $d['customer']['county'] : '' ) ), ', ' ),
					)
				);
			}
		}
		// When editing, keep what was not sent, and keep the cost each item was sold at.
		$prev      = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'docs' ) . ' WHERE id = %d', $id ), ARRAY_A ) : null; // phpcs:ignore
		$old_costs = array();
		$old_acct  = array();
		if ( $prev ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, cost, description, income_account FROM ' . soko_t( 'lines' ) . ' WHERE doc_id = %d', $id ), ARRAY_A ) as $ol ) { // phpcs:ignore
				if ( (float) $ol['cost'] > 0 ) {
					$old_costs[ (int) $ol['product_id'] ] = (float) $ol['cost'];
				}
				if ( ! empty( $ol['income_account'] ) ) {
					$old_acct[ (int) $ol['product_id'] . '|' . $ol['description'] ] = $ol['income_account'];
				}
			}
			foreach ( array( 'customer_id', 'date', 'due' ) as $k ) {
				if ( empty( $d[ $k ] ) ) {
					$d[ $k ] = $prev[ $k ];
				}
			}
		}
		$lines = array();
		$i     = 0;
		foreach ( (array) ( isset( $d['lines'] ) ? $d['lines'] : array() ) as $l ) {
			$pid  = isset( $l['product_id'] ) ? (int) $l['product_id'] : 0;
			$prod = $pid ? self::product( $pid ) : null;
			$qty  = isset( $l['qty'] ) ? (float) $l['qty'] : 1;
			if ( $qty <= 0 ) {
				continue;
			}
			$lines[] = array(
				'product_id'  => $pid,
				'description' => mb_substr( sanitize_text_field( $prod && 'package' === $prod['kind'] && ! empty( $prod['parts'] ) && ( empty( $l['description'] ) || $l['description'] === $prod['name'] ) ? $prod['name'] . ' (includes ' . self::parts_text( $prod ) . ')' : ( ! empty( $l['description'] ) ? $l['description'] : ( $prod ? $prod['name'] : 'Item' ) ) ), 0, 255 ),
				'qty'         => $qty,
				'price'       => isset( $l['price'] ) && '' !== $l['price'] ? (float) $l['price'] : ( $prod ? $prod['price'] : 0 ),
				'cost'        => $pid && isset( $old_costs[ $pid ] ) ? $old_costs[ $pid ] : ( $prod ? $prod['cost'] : ( isset( $l['cost'] ) ? (float) $l['cost'] : 0 ) ),
				'vatable'     => $prod ? $prod['vatable'] : ( isset( $l['vatable'] ) ? (int) $l['vatable'] : 1 ),
				'sort'        => $i++,
			);
			$n = count( $lines ) - 1;
			$lines[ $n ]['unit']           = self::line_unit( $l, $prod );
			$lines[ $n ]['income_account'] = self::line_account( $l, $prod, $lines[ $n ]['description'], isset( $old_acct[ $pid . '|' . $lines[ $n ]['description'] ] ) ? $old_acct[ $pid . '|' . $lines[ $n ]['description'] ] : '' );
		}
		// A VAT-exempt sale carries no VAT on any line, whatever each product's setting.
		// Kept when editing and carried to documents made from a no-VAT one (deposit and balance invoices).
		$mv = isset( $d['meta'] ) ? (array) $d['meta'] : ( $prev ? soko_json( $prev['meta'] ) : array() );
		if ( ! isset( $mv['no_vat'] ) ) {
			$pm = $prev ? soko_json( $prev['meta'] ) : array();
			$pa = ! empty( $d['parent_id'] ) ? $wpdb->get_var( $wpdb->prepare( 'SELECT meta FROM ' . soko_t( 'docs' ) . ' WHERE id = %d', (int) $d['parent_id'] ) ) : ''; // phpcs:ignore
			$pa = $pa ? soko_json( $pa ) : array();
			if ( ! empty( $pm['no_vat'] ) || ! empty( $pa['no_vat'] ) ) {
				$mv['no_vat'] = 1;
				$d['meta']    = $mv;
			}
		}
		if ( ! empty( $mv['no_vat'] ) ) {
			foreach ( $lines as $k => $ln ) {
				$lines[ $k ]['vatable'] = 0;
			}
		}
		$tot = self::totals( $lines );
		$row = array(
			'type'        => $type,
			'customer_id' => isset( $d['customer_id'] ) ? (int) $d['customer_id'] : 0,
			'date'        => ! empty( $d['date'] ) ? sanitize_text_field( $d['date'] ) : soko_today(),
			'subtotal'    => $tot['subtotal'],
			'vat'         => $tot['vat'],
			'total'       => $tot['total'],
			'notes'       => isset( $d['notes'] ) ? sanitize_textarea_field( $d['notes'] ) : '',
			'updated'     => soko_now(),
		);
		// Currency: KES, or USD at the rate of the day (KES per USD) used for the books.
		$cur = strtoupper( isset( $d['currency'] ) ? (string) $d['currency'] : ( $prev ? (string) $prev['currency'] : 'KES' ) );
		$cur = in_array( $cur, array( 'KES', 'USD' ), true ) ? $cur : 'KES';
		$row['currency'] = $cur;
		$rate            = isset( $d['rate'] ) ? (float) $d['rate'] : ( $prev && $prev['currency'] === $cur ? (float) $prev['rate'] : 0 );
		$row['rate']     = 'KES' === $cur ? 1 : ( $rate > 0 ? round( $rate, 6 ) : (float) soko_setting( 'usd_rate', 0 ) );
		if ( $row['rate'] <= 0 ) {
			$row['currency'] = 'KES'; // no rate known: the API refuses this before it gets here
			$row['rate']     = 1;
		}
		$days       = 'quote' === $type ? (int) soko_setting( 'quote_valid', 7 ) : (int) soko_setting( 'invoice_due', 3 );
		$row['due'] = ! empty( $d['due'] ) && ( ! $prev || $prev['date'] === $row['date'] || $d['due'] !== $prev['due'] ) ? sanitize_text_field( $d['due'] ) : gmdate( 'Y-m-d', strtotime( $row['date'] . ' +' . $days . ' days' ) );
		$meta = isset( $d['meta'] ) ? (array) $d['meta'] : ( $prev ? soko_json( $prev['meta'] ) : array() );
		$src  = $prev ? $prev['source'] : ( isset( $d['source'] ) ? sanitize_key( $d['source'] ) : 'desk' );
		$uid  = $prev ? (int) $prev['created_by'] : get_current_user_id();
		if ( ! $prev || ! empty( $meta['layout'] ) || in_array( $type, array( 'quote', 'invoice' ), true ) ) {
			$meta['layout']  = 2;
			$meta['printed'] = self::printed( $type, $src, $meta, $lines, $uid );
		}
		if ( in_array( $type, array( 'quote', 'invoice' ), true ) ) {
			// Cash on delivery has no calendar date: it falls due when delivered or the job is finished.
			if ( 'invoice' === $type && self::is_cod( $meta['printed']['terms'] ) ) {
				$row['due'] = $prev && $prev['delivered'] ? $prev['delivered'] : null;
			}
		}
		$row['meta'] = wp_json_encode( $meta );
		if ( $id ) {
			$wpdb->update( soko_t( 'docs' ), $row, array( 'id' => $id ) );
			$wpdb->delete( soko_t( 'lines' ), array( 'doc_id' => $id ) );
		} else {
			$row['number']     = Soko_Settings::next_number( $type );
			$row['status']     = isset( $d['status'] ) ? sanitize_key( $d['status'] ) : ( 'quote' === $type ? 'sent' : 'issued' );
			$row['source']     = isset( $d['source'] ) ? sanitize_key( $d['source'] ) : 'desk';
			$row['parent_id']  = isset( $d['parent_id'] ) ? (int) $d['parent_id'] : 0;
			$row['token']      = wp_generate_password( 20, false );
			$row['created_by'] = get_current_user_id();
			$row['created']    = soko_now();
			$row['demo']       = ! empty( $d['demo'] ) ? 1 : 0;
			if ( ! empty( $d['paid'] ) ) {
				$row['paid'] = (float) $d['paid'];
			}
			$wpdb->insert( soko_t( 'docs' ), $row );
			$id = (int) $wpdb->insert_id;
		}
		foreach ( $lines as $l ) {
			$l['doc_id'] = $id;
			$wpdb->insert( soko_t( 'lines' ), $l );
		}
		$doc = self::doc( $id );
		// A website order is only a request until the team confirms it or it is paid.
		if ( 'invoice' === $type && 'issued' === $doc['status'] && ( 'web' !== $doc['source'] || (float) $doc['paid'] > 0 || in_array( (string) $doc['fulfil'], array( 'to_pack', 'packed', 'dispatched', 'delivered' ), true ) ) ) {
			Soko_Etims::queue( $doc );
		}
		soko_log( ( $id ? 'Saved ' : 'Created ' ) . ( 'quote' === $type ? 'quotation' : $type ) . ' ' . $doc['number'], $type, $doc['number'] );
		return $doc;
	}

	/** A line's unit of measure: what was typed, else the product's own unit, else Lot. */
	public static function line_unit( $l, $prod ) {
		$u = isset( $l['unit'] ) ? trim( sanitize_text_field( (string) $l['unit'] ) ) : '';
		if ( '' === $u && $prod ) {
			$u = (string) $prod['unit'];
		}
		$u = strtolower( $u );
		$map = array( 'pc' => 'Pcs', 'pcs' => 'Pcs', 'piece' => 'Pcs', 'unit' => 'Pcs', '' => 'Lot', 'lot' => 'Lot' );
		return isset( $map[ $u ] ) ? $map[ $u ] : ucfirst( substr( $u, 0, 18 ) );
	}

	/** Income account codes that sales lines may post to. */
	public static function income_accounts() {
		$out = array();
		foreach ( Soko_Accounts::chart() as $code => $a ) {
			if ( 'income' === $a['type'] && (int) $code >= 4000 && (int) $code <= 4899 ) {
				$out[ (string) $code ] = $a['name'];
			}
		}
		return $out;
	}

	/** Where a line's income goes: kept from before, chosen on the line, the category's account, delivery to transport, else Sales. */
	public static function line_account( $l, $prod, $desc, $old = '' ) {
		$ok = self::income_accounts();
		$adv = Soko_Accounts::code( 'advance' );
		if ( ( ! empty( $l['income_account'] ) && (string) $l['income_account'] === $adv ) || $old === $adv ) {
			return $adv; // deposits and "less deposit" lines sit in Income received in advance
		}
		if ( ! empty( $l['income_account'] ) && isset( $ok[ (string) $l['income_account'] ] ) ) {
			return (string) $l['income_account'];
		}
		if ( $old && isset( $ok[ $old ] ) ) {
			return $old;
		}
		if ( $prod ) {
			foreach ( (array) get_option( 'soko_categories', array() ) as $c ) {
				if ( isset( $c['id'] ) && $c['id'] === $prod['cat'] && ! empty( $c['income'] ) && isset( $ok[ (string) $c['income'] ] ) ) {
					return (string) $c['income'];
				}
			}
		}
		if ( ! $prod && preg_match( '/^delivery\b/i', (string) $desc ) && isset( $ok[ (string) soko_setting( 'acct_transport', '4020' ) ] ) ) {
			return (string) soko_setting( 'acct_transport', '4020' );
		}
		return '4000';
	}

	/** A commissioned job starts the clock on its cash-on-delivery invoice. */
	public static function job_finished( $job_id ) {
		global $wpdb;
		$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . soko_t( 'jobs' ) . ' WHERE id = %d', $job_id ), ARRAY_A ); // phpcs:ignore
		if ( ! $job || ! (int) $job['doc_id'] ) {
			return;
		}
		$st  = (array) soko_setting( 'job_stages' );
		$c   = array_search( 'Commissioned', $st, true );
		$now = array_search( $job['stage'], $st, true );
		if ( false === $c || false === $now || $now < $c ) {
			return;
		}
		$D = soko_t( 'docs' );
		$wpdb->query( $wpdb->prepare( "UPDATE $D SET due = %s WHERE id = %d AND type = 'invoice' AND due IS NULL", soko_today(), (int) $job['doc_id'] ) ); // phpcs:ignore
	}

	public static function is_cod( $terms ) {
		return (bool) preg_match( '/^\s*(cod|cash on delivery)\b/i', (string) $terms );
	}

	/** Her warranty figures, used where a product has none of its own. */
	public static function base_warranty() {
		return array( 'panels' => '25 years', 'lithium' => '10 years', 'hybrid' => '2 years', 'gridtie' => '2 years' );
	}

	/** Warranty wording built from the items on a document. */
	/** Workmanship warranty for a system size in kVA, from the tiers in Settings ('' when the size is unknown). */
	public static function workmanship( $kva ) {
		$kva = (float) $kva;
		if ( $kva <= 0 ) {
			return '';
		}
		$tiers = (array) soko_setting( 'warranty_tiers', array() );
		$open  = '';
		usort( $tiers, function ( $a, $b ) { $x = (float) ( isset( $a['upto'] ) ? $a['upto'] : 0 ); $y = (float) ( isset( $b['upto'] ) ? $b['upto'] : 0 ); return ( $x <= 0 ? INF : $x ) <=> ( $y <= 0 ? INF : $y ); } );
		foreach ( $tiers as $t ) {
			$up = (float) ( isset( $t['upto'] ) ? $t['upto'] : 0 );
			$lb = trim( (string) ( isset( $t['label'] ) ? $t['label'] : '' ) );
			if ( $up <= 0 ) {
				$open = $lb;
				continue;
			}
			if ( $kva <= $up ) {
				return $lb;
			}
		}
		return $open;
	}

	/** A kVA figure read from free text such as "5 kW · 10 kWh" or "3kVA" (kWh is storage, not size). */
	public static function kva_from( $text ) {
		if ( preg_match( '/(\d+(?:\.\d+)?)\s*(kva|kw)(?!h)/i', (string) $text, $m ) ) {
			return (float) $m[1];
		}
		return 0;
	}

	public static function warranty_text( $lines, $kva = 0, $choice = '' ) {
		$names = array();
		foreach ( (array) get_option( 'soko_categories', array() ) as $c ) {
			if ( isset( $c['id'] ) ) {
				$names[ $c['id'] ] = isset( $c['name'] ) ? $c['name'] : $c['id'];
			}
		}
		$base    = self::base_warranty();
		$parts   = array();
		$install = false;
		foreach ( (array) $lines as $l ) {
			$p = ! empty( $l['product_id'] ) ? self::product( (int) $l['product_id'] ) : null;
			if ( ! $p ) {
				if ( preg_match( '/install|labour|commission/i', (string) $l['description'] ) ) {
					$install = true;
				}
				continue;
			}
			if ( 'service' === $p['kind'] ) {
				if ( preg_match( '/install|labour|commission/i', $p['name'] ) ) {
					$install = true;
				}
				continue;
			}
			$w = trim( (string) $p['warranty'] );
			if ( '' === $w && isset( $base[ $p['cat'] ] ) ) {
				$w = $base[ $p['cat'] ];
			}
			if ( '' === $w ) {
				continue;
			}
			$cat = isset( $names[ $p['cat'] ] ) ? $names[ $p['cat'] ] : 'other items';
			$parts[ $cat ][ $w ] = 1;
		}
		$out = array();
		foreach ( $parts as $cat => $ws ) {
			$ws = array_keys( $ws );
			$short = count( $ws ) === count( array_filter( $ws, function ( $x ) { return (bool) preg_match( '/^\d+\s*(years?|yrs?|months?)$/i', $x ); } ) );
			$out[] = $short ? implode( ' or ', $ws ) . ' on ' . strtolower( $cat ) : $cat . ': ' . implode( '; ', $ws );
		}
		$wk = $install ? self::workmanship_for( $kva, $choice ) : '';
		if ( $wk ) {
			$out[] = $wk . ' on workmanship';
		}
		return $out ? 'Warranty: ' . implode( ', ', $out ) . '.' : '';
	}

	/** Workmanship warranty for a job: chosen on the quotation, or from the size bands in Settings when left on automatic. */
	public static function workmanship_for( $kva, $choice = '' ) {
		$choice = trim( (string) $choice );
		if ( 'none' === $choice ) {
			return '';
		}
		return ( '' !== $choice && 'auto' !== $choice ) ? $choice : self::workmanship( $kva );
	}

	/** Everything a quotation or invoice prints from settings, saved on the document so it never changes later. */
	public static function printed( $type, $source, $meta, $lines, $uid ) {
		$s     = Soko_Settings::all();
		$web   = 'web' === $source;
		$terms = isset( $meta['terms'] ) && '' !== trim( (string) $meta['terms'] ) ? trim( (string) $meta['terms'] ) : ( $web ? '' : (string) $s['payment_terms'] );
		$war   = isset( $meta['warranty'] ) && '' !== trim( (string) $meta['warranty'] ) ? trim( (string) $meta['warranty'] ) : self::warranty_text( $lines, isset( $meta['kva'] ) ? (float) $meta['kva'] : 0, isset( $meta['workmanship'] ) ? $meta['workmanship'] : '' );
		$prep  = array();
		if ( ! $web ) {
			// Only the people listed in Settings can be named; anyone else leaves the document in the company's name.
			$pid   = ! empty( $meta['prepared_by'] ) ? (int) $meta['prepared_by'] : 0;
			$preps = array_values( (array) soko_setting( 'preparers', array() ) );
			if ( $pid < 0 && ! empty( $preps[ -$pid - 1 ]['name'] ) ) {
				$p    = $preps[ -$pid - 1 ];
				$prep = array( 'id' => $pid, 'name' => (string) $p['name'], 'mobile' => isset( $p['mobile'] ) ? (string) $p['mobile'] : '' );
			}
		}
		return array(
			'terms'    => $terms,
			'warranty' => $war,
			'prepared' => $prep,
			'cheques'  => (string) $s['cheques_to'],
			'certs'    => (string) $s['certifications'],
			'certline' => (string) ( isset( $s['cert_line'] ) ? $s['cert_line'] : '' ),
			'footer'   => (string) $s['invoice_note'],
			'legal'    => (string) ( isset( $s['legal_name'] ) ? $s['legal_name'] : '' ),
			'website'  => (string) ( isset( $s['website'] ) ? $s['website'] : '' ),
		);
	}

	/** The advance asked for on a document, in money. Older invoices used a deposit percentage. */
	public static function advance( $d ) {
		$m = is_array( $d['meta'] ) ? $d['meta'] : array();
		if ( ! empty( $m['advance'] ) && is_array( $m['advance'] ) ) {
			$v = (float) $m['advance']['value'];
			return 'percent' === $m['advance']['type'] ? round( $d['total'] * min( 100, max( 0, $v ) ) / 100 ) : round( min( $v, (float) $d['total'] ), 2 );
		}
		if ( ! empty( $m['deposit'] ) ) {
			return round( $d['total'] * (float) $m['deposit'] / 100 );
		}
		return 0;
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$upd = array( 'status' => sanitize_key( $status ), 'updated' => soko_now() );
		if ( 'void' === $status ) {
			$cur = $wpdb->get_var( $wpdb->prepare( 'SELECT etims_status FROM ' . soko_t( 'docs' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
			if ( 'signed' !== $cur ) {
				$upd['etims_status'] = ''; // a cancelled invoice is not sent to eTIMS
			}
		}
		$wpdb->update( soko_t( 'docs' ), $upd, array( 'id' => $id ) );
		$d = self::doc( $id );
		soko_log( 'Marked ' . $d['number'] . ' ' . $status, $d['type'], $d['number'] );
		return $d;
	}

	/** Turn an accepted quote into an invoice. */
	public static function convert( $quote_id, $deposit = false, $date = '' ) {
		$q = self::doc( $quote_id );
		if ( ! $q || 'quote' !== $q['type'] ) {
			return new WP_Error( 'soko', 'That is not a quotation.' );
		}
		if ( ! empty( $q['meta']['invoice_id'] ) ) {
			return self::doc( $q['meta']['invoice_id'] );
		}
		$less = ! empty( $q['meta']['install'] ) ? Soko_Portal::less_deposit_lines( $q ) : array();
		$qmeta = array_intersect_key( (array) $q['meta'], array_flip( array( 'location', 'project_type', 'requirements', 'site_condition', 'terms', 'warranty', 'advance', 'prepared_by', 'kva', 'install', 'workmanship', 'no_vat' ) ) );
		if ( $less ) {
			unset( $qmeta['advance'], $qmeta['terms'] ); // the deposit is already invoiced: this one is the balance, due now
			$qmeta['terms'] = 'Balance due on completion';
		}
		$inv = self::save_doc(
			array(
				'type'        => 'invoice',
				'customer_id' => $q['customer_id'],
				'date'        => $date ? $date : soko_today(),
				'lines'       => array_merge( $q['lines'], $less ),
				'notes'       => $q['notes'],
				'parent_id'   => $q['id'],
				'currency'    => $q['currency'],
				'rate'        => $q['rate'],
				'meta'        => array_merge( array( 'quote' => $q['number'], 'deposit' => $deposit && ! $less && empty( $q['meta']['advance'] ) ? (int) soko_setting( 'deposit_percent', 60 ) : 0 ), $less ? array( 'kind' => 'balance' ) : array(), self::contact_meta( $q ), $qmeta, array( 'prepared_by' => ! empty( $q['meta']['prepared_by'] ) ? (int) $q['meta']['prepared_by'] : (int) $q['created_by'] ) ),
			)
		);
		global $wpdb;
		// Installation work is job costed from the start: materials leave stock when issued to the job.
		$jc = ! empty( $q['meta']['install'] ) ? 1 : 0;
		if ( $jc || ! empty( $q['job_id'] ) ) {
			$wpdb->update( soko_t( 'docs' ), array( 'job_costed' => $jc, 'job_id' => (int) ( isset( $q['job_id'] ) ? $q['job_id'] : 0 ) ), array( 'id' => $inv['id'] ) );
			$inv = self::doc( $inv['id'] );
		}
		$meta               = $q['meta'];
		$meta['invoice_id'] = $inv['id'];
		$wpdb->update( soko_t( 'docs' ), array( 'status' => 'accepted', 'meta' => wp_json_encode( $meta ) ), array( 'id' => $q['id'] ) );
		return $inv;
	}

	/* ------------------------------------------------------------ payments */

	/** Normalise an account reference for matching: INV 1046, inv1046, 1046 → INV1046. */
	private static function norm( $s ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $s ) );
	}

	/** Find the invoice a payment belongs to. */
	public static function match_invoice( $account_ref, $phone = '', $amount = 0 ) {
		global $wpdb;
		$t   = soko_t( 'docs' );
		$ref = self::norm( $account_ref );
		if ( $ref ) {
			$rows = $wpdb->get_results( "SELECT id, number FROM $t WHERE type = 'invoice' AND status <> 'void' ORDER BY id DESC LIMIT 2000", ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				$n = self::norm( $r['number'] );
				if ( $n === $ref ) {
					return (int) $r['id'];
				}
			}
			// A reference quoting a quotation pays the invoice made from it, never an unrelated invoice with the same digits.
			foreach ( $wpdb->get_results( "SELECT number, meta FROM $t WHERE type = 'quote' ORDER BY id DESC LIMIT 2000", ARRAY_A ) as $q ) { // phpcs:ignore
				if ( self::norm( $q['number'] ) === $ref ) {
					$qm = json_decode( (string) $q['meta'], true );
					return ! empty( $qm['invoice_id'] ) ? (int) $qm['invoice_id'] : 0;
				}
			}
			$digits  = preg_replace( '/\D/', '', $ref );
			$letters = preg_replace( '/[^A-Z]/', '', strtoupper( $ref ) );
			$prefix  = preg_replace( '/[^A-Z]/', '', strtoupper( (string) soko_setting( 'prefix_invoice', 'INV' ) ) );
			if ( strlen( $digits ) >= 3 && ( '' === $letters || $letters === $prefix ) ) {
				foreach ( $rows as $r ) {
					if ( preg_replace( '/\D/', '', $r['number'] ) === $digits ) {
						return (int) $r['id'];
					}
				}
			}
		}
		$phone = soko_phone( $phone );
		if ( $phone && strlen( $phone ) >= 12 ) {
			$c = soko_t( 'customers' );
			$open = $wpdb->get_results( $wpdb->prepare( "SELECT d.id, d.total, d.paid FROM $t d JOIN $c c ON c.id = d.customer_id WHERE d.type = 'invoice' AND d.status <> 'void' AND d.paid < d.total AND c.phone = %s", $phone ), ARRAY_A ); // phpcs:ignore
			if ( 1 === count( $open ) ) {
				return (int) $open[0]['id'];
			}
			foreach ( $open as $o ) {
				if ( abs( ( $o['total'] - $o['paid'] ) - $amount ) < 1 ) {
					return (int) $o['id'];
				}
			}
		}
		return 0;
	}

	/**
	 * Record an incoming payment (M-Pesa confirmation, STK result, bank, cash).
	 * Matches it, applies it, issues a receipt. Idempotent on code.
	 */
	public static function payment_exists( $code ) {
		global $wpdb;
		$t = soko_t( 'payments' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE code = %s AND status <> 'void'", strtoupper( sanitize_text_field( $code ) ) ) );
	}

	public static function record_payment( $p ) {
		global $wpdb;
		$t    = soko_t( 'payments' );
		$code = strtoupper( sanitize_text_field( isset( $p['code'] ) ? $p['code'] : '' ) );
		if ( $code ) {
			$exists = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE code = %s", $code ), ARRAY_A );
			if ( $exists ) {
				return $exists;
			}
		} else {
			$code = strtoupper( substr( $p['method'] ?? 'PAY', 0, 3 ) ) . '-' . strtoupper( wp_generate_password( 8, false ) );
		}
		$row = array(
			'method'      => isset( $p['method'] ) ? sanitize_key( $p['method'] ) : 'mpesa',
			'code'        => $code,
			'currency'    => isset( $p['currency'] ) && 'USD' === $p['currency'] ? 'USD' : 'KES',
			'rate'        => isset( $p['rate'] ) && (float) $p['rate'] > 0 ? (float) $p['rate'] : 1,
			'amount'      => (float) $p['amount'],
			'phone'       => soko_phone( isset( $p['phone'] ) ? $p['phone'] : '' ),
			'payer'       => sanitize_text_field( isset( $p['payer'] ) ? $p['payer'] : '' ),
			'account_ref' => sanitize_text_field( isset( $p['account_ref'] ) ? $p['account_ref'] : '' ),
			'checkout_id' => sanitize_text_field( isset( $p['checkout_id'] ) ? $p['checkout_id'] : '' ),
			'raw'         => isset( $p['raw'] ) ? wp_json_encode( $p['raw'] ) : '',
			'received'    => ! empty( $p['received'] ) ? $p['received'] : soko_now(),
			'status'      => ! empty( $p['pending'] ) ? 'pending' : 'unmatched',
			'demo'        => ! empty( $p['demo'] ) ? 1 : 0,
		);
		if ( ! empty( $p['pending'] ) ) {
			$row['doc_id'] = ! empty( $p['doc_id'] ) ? (int) $p['doc_id'] : 0;
		}
		$wpdb->insert( $t, $row );
		$pid    = (int) $wpdb->insert_id;
		if ( ! empty( $p['pending'] ) ) {
			soko_log( 'Waiting for bank: ' . $code . ' ' . soko_money( $row['amount'] ), 'payment', $code );
			$out = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $pid ), ARRAY_A );
			$out['_mailed'] = self::pending_ack( $out );
			return $out;
		}
		$doc_id = ! empty( $p['doc_id'] ) ? (int) $p['doc_id'] : self::match_invoice( $row['account_ref'], $row['phone'], $row['amount'] );
		$ap = $doc_id ? self::apply_payment( $pid, $doc_id, ! empty( $p['doc_id'] ) ) : null;
		if ( ! $doc_id || is_wp_error( $ap ) ) {
			soko_log( 'Unmatched payment ' . $code . ' ' . soko_money( $row['amount'] ), 'payment', $code );
			Soko_Cron::notify( 'Unmatched payment ' . $code, sprintf( "A payment of %s from %s (%s), reference \"%s\", could not be matched to an invoice.\n\nOpen Dynamic Desk → Payments to match it.", soko_money( $row['amount'] ), $row['payer'], soko_phone_display( $row['phone'] ), $row['account_ref'] ) );
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $pid ), ARRAY_A );
	}

	/** The words a customer sees for money waiting to clear. */
	public static function pending_text( $p ) {
		return 'cheque' === $p['method']
			? sprintf( 'Cheque no. %s for %s received, awaiting clearance.', $p['code'], soko_money( $p['amount'] ) )
			: sprintf( '%s received by %s (%s), being confirmed with our bank.', soko_money( $p['amount'] ), Soko_PDF::method_name( $p['method'] ), $p['code'] );
	}

	/** Tell the customer their payment arrived and is being confirmed. */
	public static function pending_ack( $p ) {
		$d = (int) $p['doc_id'] ? self::doc( (int) $p['doc_id'] ) : null;
		if ( ! $d || empty( $d['customer']['email'] ) || ! empty( $p['demo'] ) ) {
			return false;
		}
		$biz = soko_setting( 'business' );
		return (bool) soko_mail( $d['customer']['email'], 'Payment received · ' . $d['number'], sprintf( "Hello %s,\n\n%s Your receipt follows once it clears.\n\nInvoice %s: %s\n\n%s\n%s", strtok( $d['customer']['name'], ' ' ), self::pending_text( $p ), $d['number'], $d['pay_url'], $biz, soko_setting( 'phone' ) ) );
	}

	/** A WhatsApp link with the same acknowledgement, for staff to send. */
	public static function pending_wa( $p ) {
		$d = (int) $p['doc_id'] ? self::doc( (int) $p['doc_id'] ) : null;
		if ( ! $d || empty( $d['customer']['phone'] ) ) {
			return '';
		}
		return 'https://wa.me/' . soko_phone( $d['customer']['phone'] ) . '?text=' . rawurlencode( 'Hello ' . strtok( $d['customer']['name'], ' ' ) . ', ' . self::pending_text( $p ) . ' Your receipt follows once it clears. Invoice ' . $d['number'] . ': ' . $d['pay_url'] );
	}

	/** Money waiting for the bank is confirmed: it posts on the given date and is applied to its invoice. */
	public static function confirm_payment( $pid, $on ) {
		global $wpdb;
		$P = soko_t( 'payments' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $P WHERE id = %d", $pid ), ARRAY_A );
		if ( ! $p || 'pending' !== $p['status'] ) {
			return new WP_Error( 'soko', 'This payment is not waiting for the bank.', array( 'status' => 400 ) );
		}
		$note = '';
		$lock = (string) soko_setting( 'lock_date', '' );
		if ( $lock && $on <= $lock ) {
			$on   = gmdate( 'Y-m-d', strtotime( $lock . ' +1 day' ) );
			$note = ' The books are closed for that date, so it is dated ' . date_i18n( 'j M Y', strtotime( $on ) ) . '.';
		}
		// M-Pesa to the bank counts from the day it was paid; a cheque from the day it cleared.
		$date = 'cheque' === $p['method'] ? $on : substr( (string) $p['received'], 0, 10 );
		if ( $lock && $date <= $lock ) {
			$date = $on;
		}
		$wpdb->update( $P, array( 'status' => 'unmatched', 'received' => $date . ' ' . substr( (string) $p['received'], 11, 8 ) ), array( 'id' => $pid ) );
		soko_log( 'Confirmed with the bank: ' . $p['code'] . ' ' . soko_money( $p['amount'] ), 'payment', $p['code'] );
		if ( (int) $p['doc_id'] ) {
			$ap = self::apply_payment( $pid, (int) $p['doc_id'], true );
			if ( ! is_wp_error( $ap ) ) {
				return 'Confirmed. Receipt ' . $ap['receipt']['number'] . ' issued for ' . $ap['invoice']['number'] . '.' . $note;
			}
		}
		return 'Confirmed. Match it to an invoice in Payments.' . $note;
	}

	/** Apply a stored payment to an invoice and issue a receipt. */
	public static function apply_payment( $payment_id, $doc_id, $allow_over = false ) {
		global $wpdb;
		$pt  = soko_t( 'payments' );
		$pay = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $pt WHERE id = %d", $payment_id ), ARRAY_A );
		$inv = self::doc( $doc_id );
		if ( $pay && 'pending' === $pay['status'] ) {
			return new WP_Error( 'soko', 'This payment is waiting for the bank. Confirm it from "Waiting for bank" once it shows on the statement.', array( 'status' => 400 ) );
		}
		if ( ! $pay || ! $inv || 'matched' === $pay['status'] || 'void' === $pay['status'] ) {
			return new WP_Error( 'soko', 'Payment already applied or invoice missing.', array( 'status' => 400 ) );
		}
		if ( 'invoice' !== $inv['type'] || 'void' === $inv['status'] ) {
			return new WP_Error( 'soko', 'Payments can only go on an open invoice. Convert the quotation to an invoice first.', array( 'status' => 400 ) );
		}
		$lk = Soko_Accounts::locked( substr( $pay['received'], 0, 10 ) );
		if ( $lk ) {
			return $lk;
		}
		if ( substr( $pay['received'], 0, 10 ) < substr( (string) $inv['date'], 0, 10 ) ) {
			return new WP_Error( 'soko', 'This payment is dated before ' . $inv['number'] . ' was raised. Check the invoice.', array( 'status' => 400 ) );
		}
		$owing = round( (float) $inv['total'] - (float) $inv['paid'], 2 );
		if ( ! $allow_over && (float) $pay['amount'] > $owing + 0.5 ) {
			return new WP_Error( 'soko_over', $owing > 0.005 ? sprintf( '%s only owes %s, and this payment is %s. Match it anyway and keep the extra as the customer\'s credit?', $inv['number'], soko_money_exact( $owing ), soko_money_exact( $pay['amount'] ) ) : sprintf( '%s is already fully paid. Match this payment anyway and keep it as the customer\'s credit?', $inv['number'] ), array( 'status' => 409 ) );
		}
		$was_paid = 'paid' === $inv['state'];
		$paid     = (float) $inv['paid'] + (float) $pay['amount'];
		$wpdb->update( soko_t( 'docs' ), array( 'paid' => $paid, 'updated' => soko_now() ), array( 'id' => $inv['id'] ) );
		$rnum = Soko_Settings::next_number( 'receipt' );
		$wpdb->insert(
			soko_t( 'docs' ),
			array(
				'type'        => 'receipt',
				'number'      => $rnum,
				'customer_id' => $inv['customer_id'],
				'status'      => 'issued',
				'source'      => $pay['method'],
				'date'        => substr( $pay['received'], 0, 10 ),
				'subtotal'    => $pay['amount'],
				'total'       => $pay['amount'],
				'paid'        => $pay['amount'],
				'parent_id'   => $inv['id'],
				'meta'        => wp_json_encode( array_merge( array( 'invoice' => $inv['number'], 'code' => $pay['code'], 'method' => $pay['method'], 'balance' => max( 0, $inv['total'] - $paid ), 'credit' => max( 0, round( $paid - $inv['total'], 2 ) ) ), self::contact_meta( $inv ) ) ),
				'token'       => wp_generate_password( 20, false ),
				'demo'        => $pay['demo'],
				'created'     => soko_now(),
			)
		);
		$rid = (int) $wpdb->insert_id;
		$wpdb->update( $pt, array( 'status' => 'matched', 'doc_id' => $inv['id'], 'receipt_id' => $rid ), array( 'id' => $payment_id ) );
		$inv = self::doc( $inv['id'] );
		if ( 'issued' === $inv['status'] ) {
			Soko_Etims::queue( $inv );
		}
		if ( ! $was_paid && 'paid' === $inv['state'] ) {
			self::fulfil_stock( $inv );
			// Paying in full confirms a waiting order; it never moves a packed or sent order backwards.
			if ( 'web' === $inv['source'] && in_array( (string) $inv['fulfil'], array( '', 'awaiting_payment' ), true ) ) {
				$wpdb->update( soko_t( 'docs' ), array( 'fulfil' => 'to_pack' ), array( 'id' => $inv['id'] ) );
				self::notify_customer( self::doc( $inv['id'] ), 'confirmed' );
			}
		}
		soko_log( 'Payment ' . $pay['code'] . ' matched to ' . $inv['number'], 'payment', $pay['code'] );
		self::send_receipt( $rid );
		return array( 'invoice' => $inv, 'receipt' => self::doc( $rid ) );
	}

	/** The person an order was placed under on a shared phone, to carry onto its receipts, credit notes and jobs. */
	public static function contact_meta( $doc ) {
		$m = isset( $doc['meta'] ) && is_array( $doc['meta'] ) ? $doc['meta'] : array();
		return array_intersect_key( $m, array_flip( array( 'contact', 'contact_email', 'contact_address', 'contact_kra' ) ) );
	}

	/** Take sold items out of stock once, when an invoice is fully paid or delivered. */
	public static function fulfil_stock( $inv, $date = null ) {
		global $wpdb;
		if ( ! empty( $inv['meta']['stock_done'] ) ) {
			return;
		}
		if ( ! empty( $inv['job_costed'] ) ) {
			// Job materials leave stock when they are issued to the job; the job's completion books their cost.
			$meta               = $inv['meta'];
			$meta['stock_done'] = 1;
			$wpdb->update( soko_t( 'docs' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $inv['id'] ) );
			return;
		}
		foreach ( $inv['lines'] as $l ) {
			if ( $l['product_id'] ) {
				$p = self::product( $l['product_id'] );
				if ( $p && 'package' === $p['kind'] ) {
					// A package leaves stock as its parts, each at its own cost.
					foreach ( $p['parts'] as $pt ) {
						if ( 'product' === $pt['kind'] ) {
							self::move( $pt['product_id'], -1 * $l['qty'] * $pt['qty'], 'Sold', $inv['number'], true, $pt['cost'], $date );
						}
					}
					continue;
				}
				if ( $p && 'product' === $p['kind'] ) {
					// Freeze the cost of the sale: a line sold before its cost was known takes today's cost, once.
					$c = (float) $l['cost'] > 0 ? (float) $l['cost'] : (float) $p['cost'];
					if ( (float) $l['cost'] <= 0 && $c > 0 && ! empty( $l['id'] ) ) {
						$wpdb->update( soko_t( 'lines' ), array( 'cost' => $c ), array( 'id' => (int) $l['id'] ) );
					}
					self::move( $l['product_id'], -1 * $l['qty'], 'Sold', $inv['number'], true, $c, $date );
				}
			}
		}
		$meta               = $inv['meta'];
		$meta['stock_done'] = 1;
		$wpdb->update( soko_t( 'docs' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $inv['id'] ) );
	}

	public static function send_receipt( $rid ) {
		$r = self::doc( $rid );
		if ( ! $r || empty( $r['customer']['email'] ) || ! empty( $r['demo'] ) ) {
			return;
		}
		self::email_doc( $r, $r['customer']['email'] );
	}

	/** A short update to the customer when their order moves on. Only for website orders with an email. */
	public static function notify_customer( $doc, $step ) {
		if ( ! $doc || empty( $doc['customer']['email'] ) || ! empty( $doc['demo'] ) || 'web' !== $doc['source'] ) {
			return false;
		}
		$pickup = isset( $doc['meta']['delivery'] ) && (int) $doc['meta']['delivery'] >= 0 && preg_match( '/pick\s?-?up|collect/i', (string) $doc['notes'] );
		$install = ! empty( $doc['meta']['install'] );
		$lines = array(
			'confirmed'  => 'We have confirmed your order and are getting it ready.',
			'to_pack'    => 'We have confirmed your order and are getting it ready.',
			'packed'     => $pickup ? 'Your order is packed and ready to collect' . ( soko_setting( 'pickup_address' ) ? ' at ' . soko_setting( 'pickup_address' ) : '' ) . '.' : 'Your order is packed and will be on its way soon.',
			'dispatched' => $install ? 'Our team is on the way to install your system.' : 'Your order is on its way to you.',
			'delivered'  => $install ? 'Your system has been installed. Thank you for choosing us.' : ( $pickup ? 'Your order has been collected. Thank you for shopping with us.' : 'Your order has been delivered. Thank you for shopping with us.' ),
			'cancelled'  => 'Your order has been cancelled. If you did not ask for this, please call us.',
		);
		if ( ! isset( $lines[ $step ] ) ) {
			return false;
		}
		$name = soko_setting( 'business' );
		$body = sprintf(
			"Hello %s,\n\nOrder %s: %s\n\nTrack your order: %s\n\n%s\n%s",
			$doc['customer']['name'],
			$doc['number'],
			$lines[ $step ],
			$doc['pay_url'],
			$name,
			soko_setting( 'phone' )
		);
		return soko_mail( $doc['customer']['email'], 'Order ' . $doc['number'] . ' update from ' . $name, $body );
	}

	/** Email a document as a PDF attachment. */
	public static function email_doc( $doc, $to, $message = '' ) {
		$file = Soko_PDF::doc_file( $doc );
		$name = soko_setting( 'business' );
		$kind = array( 'quote' => 'Quotation', 'invoice' => 'Invoice', 'receipt' => 'Receipt', 'credit' => 'Credit note' );
		$pend = 'invoice' === $doc['type'] && 'web' === $doc['source'] && (float) $doc['paid'] <= 0 && ! in_array( (string) $doc['fulfil'], array( 'to_pack', 'packed', 'dispatched', 'delivered' ), true );
		$subj = ( $pend ? 'Order confirmation' : $kind[ $doc['type'] ] ) . ' ' . $doc['number'] . ' from ' . $name;
		if ( ! $message ) {
			$parts = array( 'Hello ' . ( $doc['customer'] ? $doc['customer']['name'] : '' ) . ',', 'Please find your ' . strtolower( $kind[ $doc['type'] ] ) . ' ' . $doc['number'] . ' attached.' );
			if ( 'invoice' === $doc['type'] ) {
				if ( $doc['balance'] > 0 ) {
					$parts[] = 'Amount due: ' . soko_money( $doc['balance'] ) . '. Please use ' . $doc['number'] . ' as the payment reference.';
				}
				$parts[] = 'View or pay online: ' . $doc['pay_url'];
			} elseif ( in_array( $doc['type'], array( 'receipt', 'credit' ), true ) && $doc['parent_id'] ) {
				$par = self::doc( (int) $doc['parent_id'] );
				if ( $par ) {
					$parts[] = 'See your order ' . $par['number'] . ' online: ' . $par['pay_url'];
				}
			} elseif ( 'quote' === $doc['type'] ) {
				$parts[] = 'See it and accept it online: ' . Soko_Portal::quote_url( $doc );
			}
			$parts[] = $name . "\n" . soko_setting( 'phone' );
			$message = implode( "\n\n", $parts );
		}
		$body = $message;
		$ok = soko_mail( $to, $subj, $body, array(), $file ? array( $file ) : array() );
		if ( $file ) {
			wp_delete_file( $file );
		}
		return $ok;
	}
}
