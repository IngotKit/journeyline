<?php
/**
 * Trip search: the choices offered (built from the trips and departures that exist), and the
 * trips that match what a visitor picked. The Trip search block shows the form and the results.
 *
 * The form sends its choices in the address (journeyline_where, journeyline_when, journeyline_budget, journeyline_length, journeyline_q), so a search
 * can be shared or bookmarked, and works without JavaScript.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Search choices and matching.
 */
final class Search {

	const PARAMS = array( 'journeyline_where', 'journeyline_when', 'journeyline_budget', 'journeyline_length', 'journeyline_q' );

	/**
	 * Every published trip with what search needs: id, destination ids, days, prices by month.
	 *
	 * @return array
	 */
	private static function trips() {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out = array();
		$ids = get_posts(
			I18n::in_language(
				array(
					'post_type'      => Content_Types::TRIP,
					'post_status'    => 'publish',
					'has_password'   => false, // The search list is public: leave out password-protected trips.
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
				)
			)
		);
		$by_original = array(); // Departures belong to the main-language trip; find the visitor's copy.
		foreach ( $ids as $id ) {
			$words = array( get_the_title( $id ), (string) get_post_meta( $id, 'jrnl_hook', true ), (string) get_post_meta( $id, 'jrnl_summary', true ) );
			foreach ( array( Content_Types::DESTINATION, Content_Types::STYLE ) as $taxonomy ) {
				$words = array_merge( $words, wp_get_post_terms( $id, $taxonomy, array( 'fields' => 'names' ) ) );
			}
			$out[ $id ] = array(
				'text'   => self::fold( implode( ' ', $words ) ),
				'dest'   => wp_get_post_terms( $id, Content_Types::DESTINATION, array( 'fields' => 'ids' ) ),
				'days'   => (int) get_post_meta( $id, 'jrnl_days', true ),
				'price'  => (float) Blocks::from_price( $id ),
				'months' => array(), // YYYY-MM => lowest price that month (0 if none set).
			);
			$by_original[ I18n::original( $id ) ] = $id;
		}
		foreach ( Departures::upcoming( array( 'visible' => true ) ) as $dep ) {
			$trip = $by_original[ (int) get_post_meta( $dep, 'jrnl_trip_id', true ) ] ?? 0;
			if ( ! isset( $out[ $trip ] ) ) {
				continue;
			}
			$month = substr( (string) get_post_meta( $dep, 'jrnl_start', true ), 0, 7 );
			$price = Departures::price_of( $dep );
			$was   = $out[ $trip ]['months'][ $month ] ?? null;
			if ( null === $was || ( $price > 0 && ( 0.0 === (float) $was || $price < $was ) ) ) {
				$out[ $trip ]['months'][ $month ] = $price;
			}
		}
		return $out;
	}

	/**
	 * Text for matching words: lower case and without accents, so "sami" finds "Sámi".
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function fold( $text ) {
		$text = remove_accents( wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/**
	 * Length bands: key => [label, fewest days, most days].
	 *
	 * @return array
	 */
	private static function length_bands() {
		return array(
			'short'  => array( __( 'Up to 5 days', 'journeyline' ), 1, 5 ),
			'week'   => array( __( '6 to 9 days', 'journeyline' ), 6, 9 ),
			'long'   => array( __( '10 to 14 days', 'journeyline' ), 10, 14 ),
			'longer' => array( __( '15 days or more', 'journeyline' ), 15, PHP_INT_MAX ),
		);
	}

	/**
	 * Budget bands built from the prices that exist: key => [label, lowest, highest].
	 * Three or four bands with round edges, so they suit any currency.
	 *
	 * @return array
	 */
	private static function budget_bands() {
		$prices = array_values( array_filter( array_map( function ( $t ) { return $t['price']; }, self::trips() ) ) );
		sort( $prices );
		if ( count( $prices ) < 3 || end( $prices ) <= $prices[0] ) {
			return array();
		}
		$round = function ( $n ) {
			if ( $n < 10 ) {
				return max( 1, round( $n ) );
			}
			$step = 10 ** ( (int) floor( log10( $n ) ) - 1 );
			return round( $n / $step ) * $step;
		};
		$edges = array();
		foreach ( array( 1 / 3, 2 / 3 ) as $q ) {
			$e = $round( $prices[ (int) floor( $q * ( count( $prices ) - 1 ) ) ] );
			if ( ! in_array( $e, $edges, true ) && $e > $prices[0] ) {
				$edges[] = $e;
			}
		}
		if ( ! $edges ) {
			return array();
		}
		$bands = array();
		$lo    = 0;
		foreach ( $edges as $i => $e ) {
			$bands[ 'b' . $i ] = array(
				0 === $i
					/* translators: %s: price */
					? sprintf( __( 'Up to %s', 'journeyline' ), Departures::price( $e ) )
					/* translators: 1: lower price, 2: higher price */
					: sprintf( __( '%1$s to %2$s', 'journeyline' ), Departures::price( $lo ), Departures::price( $e ) ),
				$lo,
				$e,
			);
			$lo = $e;
		}
		/* translators: %s: price */
		$bands[ 'b' . count( $edges ) ] = array( sprintf( __( '%s or more', 'journeyline' ), Departures::price( $lo ) ), $lo, PHP_INT_MAX );
		return $bands;
	}

	/**
	 * The choices for each field, only those that would find something.
	 *
	 * @return array where, when, budget, length: value => label.
	 */
	public static function choices() {
		$trips = self::trips();
		$where = array();
		$used  = array();
		foreach ( $trips as $t ) {
			foreach ( $t['dest'] as $d ) {
				$used[ $d ] = true;
				foreach ( get_ancestors( $d, Content_Types::DESTINATION, 'taxonomy' ) as $a ) {
					$used[ $a ] = true;
				}
			}
		}
		$terms = $used ? get_terms( array( 'taxonomy' => Content_Types::DESTINATION, 'include' => array_keys( $used ), 'hide_empty' => false, 'orderby' => 'name' ) ) : array();
		$top   = array();
		$kids  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term->parent && isset( $used[ $term->parent ] ) ) {
				$kids[ $term->parent ][] = $term;
			} else {
				$top[] = $term;
			}
		}
		foreach ( $top as $term ) {
			$where[ $term->slug ] = $term->name;
			foreach ( $kids[ $term->term_id ] ?? array() as $kid ) {
				$where[ $kid->slug ] = '· ' . $kid->name;
			}
		}
		$when = array();
		foreach ( $trips as $t ) {
			foreach ( array_keys( $t['months'] ) as $m ) {
				$when[ $m ] = wp_date( 'F Y', strtotime( $m . '-01' ) );
			}
		}
		ksort( $when );
		$budget = array();
		foreach ( self::budget_bands() as $k => $b ) {
			$budget[ $k ] = $b[0];
		}
		$length = array();
		foreach ( self::length_bands() as $k => $b ) {
			foreach ( $trips as $t ) {
				if ( $t['days'] >= $b[1] && $t['days'] <= $b[2] ) {
					$length[ $k ] = $b[0];
					break;
				}
			}
		}
		return array( 'where' => $where, 'when' => $when, 'budget' => $budget, 'length' => $length );
	}

	/**
	 * What the visitor picked, checked against the choices on offer.
	 *
	 * @return array where, when, budget, length, q (empty strings for "any").
	 */
	public static function picked() {
		$choices = self::choices();
		$out     = array();
		foreach ( array( 'where', 'when', 'budget', 'length' ) as $k ) {
			$v         = isset( $_GET[ 'journeyline_' . $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'journeyline_' . $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public search.
			$out[ $k ] = isset( $choices[ $k ][ $v ] ) ? $v : '';
		}
		$q        = isset( $_GET['journeyline_q'] ) ? sanitize_text_field( wp_unslash( $_GET['journeyline_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public search.
		$out['q'] = function_exists( 'mb_substr' ) ? mb_substr( $q, 0, 100 ) : substr( $q, 0, 100 );
		return $out;
	}

	/**
	 * Whether a search was sent.
	 *
	 * @return bool
	 */
	public static function searched() {
		foreach ( self::PARAMS as $p ) {
			if ( isset( $_GET[ $p ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public search.
				return true;
			}
		}
		return false;
	}

	/**
	 * Trips that match.
	 *
	 * @param array $picked From picked().
	 * @return int[]
	 */
	public static function results( $picked ) {
		$out    = array();
		$where  = '' !== $picked['where'] ? get_term_by( 'slug', $picked['where'], Content_Types::DESTINATION ) : null;
		$within = $where ? array_merge( array( (int) $where->term_id ), array_map( 'intval', get_term_children( $where->term_id, Content_Types::DESTINATION ) ) ) : array();
		$budget = self::budget_bands()[ $picked['budget'] ] ?? null;
		$length = self::length_bands()[ $picked['length'] ] ?? null;
		$words  = array_filter( preg_split( '/\s+/u', self::fold( (string) ( $picked['q'] ?? '' ) ) ), static fn( $w ) => '' !== $w );
		foreach ( self::trips() as $id => $t ) {
			foreach ( $words as $w ) {
				if ( false === strpos( $t['text'], $w ) ) {
					continue 2;
				}
			}
			if ( $within && ! array_intersect( $within, array_map( 'intval', $t['dest'] ) ) ) {
				continue;
			}
			if ( '' !== $picked['when'] && ! array_key_exists( $picked['when'], $t['months'] ) ) {
				continue;
			}
			if ( $length && ( $t['days'] < $length[1] || $t['days'] > $length[2] ) ) {
				continue;
			}
			if ( $budget ) {
				// The price that month if a month was picked, otherwise the trip's "from" price.
				$price = '' !== $picked['when'] && ! empty( $t['months'][ $picked['when'] ] ) ? (float) $t['months'][ $picked['when'] ] : $t['price'];
				if ( $price <= 0 || ( $budget[1] > 0 && $price <= $budget[1] ) || $price > $budget[2] ) {
					continue;
				}
			}
			$out[] = (int) $id;
		}
		return $out;
	}
}
