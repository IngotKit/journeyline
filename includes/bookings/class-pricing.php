<?php
/**
 * Prices for a booking: per person, the deposit and when the balance is due. Add-ons add their own
 * lines (discounts, supplements, extras) with the journeyline_booking_price filter. Worked out on
 * the server; the booking form shows the same sums as the guest chooses, from the same rules.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Departures;
use Journeyline\Experiences;
use Journeyline\I18n;
use Journeyline\More_Details;

defined( 'ABSPATH' ) || exit;

/**
 * Booking settings and sums.
 */
final class Pricing {

	const OPTION = 'journeyline_bookings';

	/**
	 * Settings with their defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'         => 1,
			'button'          => __( 'Reserve your seat', 'journeyline' ),
			'page'            => 0,
			'disc_from'       => 4,
			'disc_pct'        => 10,
			'dep_early'       => 25,
			'dep_days'        => 60,
			'dep_late'        => 50,
			'bal_days'        => 30,
			'hold_hours'      => 72,
			'instalments'     => 0,
			'terms_page'      => 0,
			'adult'           => 1,
			'connectors'      => array( 'bank' ),
			'hold_pp'         => 0,
			'hold_days'       => 7,
			'unpaid_hours'    => 24,
			'waitlist_offers' => 1,
			'room_share'      => 1,
			'ask_flights'     => 1,
			'insurance_url'   => '',
			'insurance_text'  => '',
			'vouchers'        => 0,
			'voucher_amounts' => '250, 500, 1000',
			'voucher_months'  => 24,
		);
	}

	/**
	 * One setting, or all.
	 *
	 * @param string|null $key Name.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return null === $key ? $all : ( $all[ $key ] ?? null );
	}

	/**
	 * A trip's booking options: single supplement and extras (kept on the main-language trip).
	 *
	 * @param int $trip Trip ID.
	 * @return array single (amount), extras (list of id, label, price, per: guest|booking|night, max nights, desc, photo, must, local, pct, limit), experiences (Experiences::for_trip())
	 */
	public static function trip_options( $trip ) {
		$trip   = I18n::original( (int) $trip );
		$extras = array();
		foreach ( (array) get_post_meta( $trip, 'jrnl_extras', true ) as $i => $x ) {
			$price = is_array( $x ) ? (float) ( $x['price'] ?? 0 ) : 0.0;
			if ( is_array( $x ) && '' !== (string) ( $x['label'] ?? '' ) && 0.0 !== $price ) {
				$pct  = ! empty( $x['pct'] ) && 'night' !== ( $x['per'] ?? '' ); // A percentage of the trip's price, not an amount.
				$must = ! empty( $x['must'] ) && 'night' !== ( $x['per'] ?? '' ) && $price > 0; // Required: on every booking. Never a saving.
				$extras[] = array(
					'id'    => 'x' . ( isset( $x['key'] ) && preg_match( '/^[a-z0-9]{1,12}$/', (string) $x['key'] ) ? $x['key'] : $i ), // Its own key keeps it the same extra when the list is reordered.
					'label' => (string) $x['label'],
					'price' => $pct ? max( -100, min( 100, $price ) ) : $price, // Below 0: "opt out and save".
					'per'   => in_array( $x['per'] ?? '', array( 'booking', 'night' ), true ) ? $x['per'] : 'guest',
					'max'   => 'night' === ( $x['per'] ?? '' ) ? max( 1, min( 14, (int) ( $x['max'] ?? 3 ) ) ) : 1,
					'desc'  => (string) ( $x['desc'] ?? '' ),
					'photo' => (int) ( $x['photo'] ?? 0 ),
					'must'  => $must,
					'local' => $must && ! empty( $x['local'] ) && ! $pct, // Required, but paid locally: shown, not charged here.
					'pct'   => $pct,
					'limit' => max( 0, (int) ( $x['limit'] ?? 0 ) ), // Places on each date; 0 for no limit.
					'seasons' => array_values( array_filter( (array) ( $x['seasons'] ?? array() ), 'is_array' ) ), // Other prices for dates between two days.
					'photos'  => More_Details::clean( $x['photos'] ?? array() ),
					'more'    => (string) ( $x['more'] ?? '' ),
				);
			}
		}
		return array(
			'single' => max( 0, (float) get_post_meta( $trip, 'jrnl_single_supplement', true ) ),
			'extras' => $extras,
			'experiences' => Experiences::for_trip( $trip ),
		);
	}

	/**
	 * The sums for a booking.
	 *
	 * @param int   $departure Departure ID.
	 * @param int   $guests    Travellers.
	 * @param int   $singles   Travellers who want their own room.
	 * @param array $extras    Chosen extra IDs.
	 * @param int   $today     Unix time to count from (for tests).
	 * @param array $args      code (a promo code), qty (extra ID => nights), people (extra ID => how many it is for), hold (true to hold the seats with a small deposit).
	 * @return array|\WP_Error
	 */
	public static function quote( $departure, $guests, $singles = 0, $extras = array(), $today = 0, $args = array() ) {
		$departure = (int) $departure;
		$guests    = (int) $guests;
		$open = \Journeyline\Content_Types::DEPARTURE === get_post_type( $departure ) && 'publish' === get_post_status( $departure ); // Only dates on the site,
		if ( ! $open || ( ! \Journeyline\Access::on_sale( $departure ) && ! current_user_can( \Journeyline\Plugin::CAP ) ) ) { // and for guests, only trips they may see. The team can price any.
			return new \WP_Error( 'jlb_no_price', __( 'This date can\'t be booked online yet. Please ask us about it.', 'journeyline' ) );
		}
		// The price the site shows: the departure's own, or the trip's "from" price when it has none.
		$price     = method_exists( '\\Journeyline\\Departures', 'price_of' ) ? (float) Departures::price_of( $departure ) : (float) get_post_meta( $departure, 'jrnl_price', true );
		$trip      = (int) get_post_meta( $departure, 'jrnl_trip_id', true );
		$start     = (string) get_post_meta( $departure, 'jrnl_start', true );
		if ( ! $trip || $price <= 0 || '' === $start ) {
			return new \WP_Error( 'jlb_no_price', __( 'This date can\'t be booked online yet. Please ask us about it.', 'journeyline' ) );
		}
		if ( $guests < 1 ) {
			return new \WP_Error( 'jlb_guests', __( 'Choose how many are travelling.', 'journeyline' ) );
		}
		$lines   = array();
		/* translators: 1: number of travellers, 2: price per person */
		$lines[] = array( sprintf( _n( '%1$d traveller × %2$s', '%1$d travellers × %2$s', $guests, 'journeyline' ), $guests, Departures::price( $price ) ), $price * $guests );
		$now     = $today ? $today : current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local dates, like departures.
		$days    = (int) floor( ( strtotime( $start ) - strtotime( gmdate( 'Y-m-d', $now ) ) ) / DAY_IN_SECONDS );
		$q       = array(
			'lines'   => $lines,
			'singles' => 0,
			'extras'  => array(),
			'qty'     => array(),
			'picked'  => array(),
			'local'   => array(),
			'promo'   => '',
		);
		/**
		 * Add to a booking's price before the deposit is worked out: discounts, supplements, extras,
		 * codes. Return a WP_Error to refuse the price (with the code jlb_promo for a promo code
		 * that doesn't apply: the form then shows the price without it, and why).
		 *
		 * @param array|\WP_Error $q   lines (list of [label, amount]), singles, extras, qty, promo, picked
		 *                             (list of id, label, people, nights), local (list of [label, amount]
		 *                             paid locally, outside the total).
		 * @param array           $ctx departure, trip, start, guests, price, base, days, now, singles
		 *                             (asked for), extras (asked for), args (the form's choices).
		 */
		$q = apply_filters(
			'journeyline_booking_price',
			$q,
			array(
				'departure' => $departure,
				'trip'      => $trip,
				'start'     => $start,
				'guests'    => $guests,
				'price'     => $price,
				'base'      => $price * $guests,
				'days'      => $days,
				'now'       => $now,
				'singles'   => (int) $singles,
				'extras'    => (array) $extras,
				'args'      => (array) $args,
			)
		);
		if ( is_wp_error( $q ) ) {
			return $q;
		}
		$lines   = (array) $q['lines'];
		$singles = (int) ( $q['singles'] ?? 0 );
		$chosen  = (array) ( $q['extras'] ?? array() );
		$qty     = (array) ( $q['qty'] ?? array() );
		$promo   = (string) ( $q['promo'] ?? '' );
		$picked  = (array) ( $q['picked'] ?? array() );
		$local   = (array) ( $q['local'] ?? array() );
		$total   = round( max( 0, array_sum( array_column( $lines, 1 ) ) ), 2 );
		$t        = self::terms( $total, $start, $now );
		$in_full  = $t['in_full'];
		$deposit  = $t['deposit'];
		$pct_dep  = $t['deposit_pct'];
		$due      = $t['due'];
		// Holding the seats with a small deposit, paying the rest of the deposit within a few days.
		$hold = 0.0;
		if ( ! empty( $args['hold'] ) && self::hold_offered( $guests, $deposit, $in_full, $days ) ) {
			$hold = round( (float) self::get( 'hold_pp' ) * $guests, 2 );
		}
		return array(
			'departure' => $departure,
			'trip'      => $trip,
			'start'     => $start,
			'guests'    => $guests,
			'singles'   => $singles,
			'extras'    => $chosen,
			'lines'     => $lines,
			'total'     => $total,
			'deposit'   => $deposit,
			'in_full'   => $in_full,
			'deposit_pct' => $pct_dep,
			'balance'   => round( $total - $deposit, 2 ),
			'due'       => $due,
			'qty'       => $qty,
			'promo'     => $promo,
			'picked'    => $picked,
			'local'     => $local,
			'hold'      => $hold,
		);
	}

	/**
	 * The deposit and balance for a total: a smaller share when booking well ahead, all of it once
	 * the balance would already be due.
	 *
	 * @param float  $total Total.
	 * @param string $start Start date (Y-m-d).
	 * @param int    $today Today's timestamp, for tests.
	 * @param float  $pct   A deposit percentage to use in place of the settings' (0 for the settings').
	 * @return array deposit, in_full, deposit_pct, balance, due.
	 */
	public static function terms( $total, $start, $today = 0, $pct = 0 ) {
		$now      = $today ? $today : current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local dates, like departures.
		$days     = (int) floor( ( strtotime( (string) $start ) - strtotime( gmdate( 'Y-m-d', $now ) ) ) / DAY_IN_SECONDS );
		$bal_days = (int) self::get( 'bal_days' );
		$no_date  = '' === (string) $start; // A private trip with dates still to agree: the usual deposit for booking well ahead, the balance once the dates are set.
		$pct_dep  = $pct > 0 ? min( 100, (float) $pct ) : ( $no_date || $days >= (int) self::get( 'dep_days' ) ? (float) self::get( 'dep_early' ) : (float) self::get( 'dep_late' ) );
		$in_full  = ( ! $no_date && $days <= $bal_days ) || $pct_dep >= 100;
		$deposit  = $in_full ? round( (float) $total, 2 ) : round( $total * $pct_dep / 100, 2 );
		return array(
			'deposit'     => $deposit,
			'in_full'     => $in_full,
			'deposit_pct' => $in_full ? 100 : $pct_dep,
			'balance'     => round( $total - $deposit, 2 ),
			'due'         => $in_full || $no_date ? '' : gmdate( 'Y-m-d', strtotime( $start . ' -' . $bal_days . ' days' ) ),
		);
	}

	/**
	 * Whether holding seats with a small deposit is offered.
	 *
	 * @param int   $guests  Travellers.
	 * @param float $deposit Deposit.
	 * @param bool  $in_full Paying in full.
	 * @param int   $days    Days until the start.
	 * @return bool
	 */
	public static function hold_offered( $guests, $deposit, $in_full, $days ) {
		$pp = (float) self::get( 'hold_pp' );
		return $pp > 0 && ! $in_full && $pp * $guests < $deposit && $days > (int) self::get( 'bal_days' ) + (int) self::get( 'hold_days' );
	}

	/**
	 * A percentage without needless decimals.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	public static function number( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	}
}
