<?php
/**
 * Bookings: the record, its status, seats, payments and refunds.
 *
 * Statuses: pending (waiting for the first payment; seats held for a set time), deposit (deposit
 * received; seats confirmed), paid (paid in full), cancelled, expired (never paid; seats released).
 * Seats count towards a departure's "booked" number from the first payment. Money itself moves in
 * the payment service; refunds are recorded here and made in that service's own dashboard.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Content_Types;
use Journeyline\Departures;

defined( 'ABSPATH' ) || exit;

/**
 * Booking records.
 */
final class Bookings {

	const TYPE = 'jrnl_booking';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'journeyline_seats_held', array( __CLASS__, 'held' ), 10, 2 );
		add_action( 'journeyline_bookings_daily', array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * The daily job. On init and no sooner: scheduling asks every plugin for its cron schedules,
	 * and some of them (WooCommerce, for example) translate the names, which is too early before init.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'journeyline_bookings_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'journeyline_bookings_daily' );
		}
	}

	/**
	 * Status names.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'pending'   => __( 'Waiting for payment', 'journeyline' ),
			'deposit'   => __( 'Deposit paid', 'journeyline' ),
			'paid'      => __( 'Paid in full', 'journeyline' ),
			'cancelled' => __( 'Cancelled', 'journeyline' ),
			'expired'   => __( 'Not paid in time', 'journeyline' ),
		);
	}

	/**
	 * Private post type: bookings live in the dashboard only.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Bookings', 'journeyline' ),
					'singular_name' => __( 'Booking', 'journeyline' ),
					'edit_item'     => __( 'Booking', 'journeyline' ),
					'search_items'  => __( 'Search bookings', 'journeyline' ),
					'not_found'     => __( 'No bookings yet.', 'journeyline' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=' . Content_Types::TRIP,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => \Journeyline\Plugin::staff_caps(), // Team only (journeyline_manage). Made by guests booking, or from a departure.
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * A page with the booking form, made once when the owner asks for it.
	 */
	public static function activate() {
		$page = (int) Pricing::get( 'page' );
		if ( ! $page || ! get_post( $page ) || 'trash' === get_post_status( $page ) ) {
			$page = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Book your trip', 'journeyline' ),
					'post_content' => '<!-- wp:journeyline/booking-form /-->',
				)
			);
			if ( $page && ! is_wp_error( $page ) ) {
				$all         = Pricing::get();
				$all['page'] = (int) $page;
				update_option( Pricing::OPTION, $all );
			}
		}
		return (int) Pricing::get( 'page' );
	}

	/**
	 * One booking's details.
	 *
	 * @param int $id Booking ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p || self::TYPE !== $p->post_type ) {
			return null;
		}
		$d = (array) get_post_meta( $p->ID, 'jrnl_booking', true );
		$d['id']       = $p->ID;
		$d['status']   = (string) get_post_meta( $p->ID, 'jrnl_status', true );
		$d['payments'] = array_values( array_filter( (array) get_post_meta( $p->ID, 'jrnl_payments', true ), 'is_array' ) );
		$d['paid']     = round( array_sum( array_map( fn( $x ) => 'refund' === ( $x['kind'] ?? '' ) ? 0 : (float) $x['amount'], $d['payments'] ) ), 2 );
		$d['refunded'] = round( array_sum( array_map( fn( $x ) => 'refund' === ( $x['kind'] ?? '' ) ? (float) $x['amount'] : 0, $d['payments'] ) ), 2 );
		$d['owing']    = max( 0, round( (float) ( $d['total'] ?? 0 ) - $d['paid'], 2 ) );
		return $d;
	}

	/**
	 * Find a booking by its reference and secret key (from a guest's link).
	 *
	 * @param string $ref Reference.
	 * @param string $key Key.
	 * @return array|null
	 */
	public static function find( $ref, $key ) {
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => 'jrnl_ref', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one booking.
				'meta_value'     => sanitize_text_field( (string) $ref ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one booking.
			)
		);
		if ( ! $ids ) {
			return null;
		}
		$b = self::get( $ids[0] );
		return ( $b && hash_equals( (string) ( $b['key'] ?? '' ), (string) $key ) ) ? $b : null;
	}

	/**
	 * The guest's own page for a booking: details, what's owed and a way to pay.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function view_url( $b ) {
		$page = (int) Pricing::get( 'page' );
		$base = $page ? get_permalink( $page ) : home_url( '/' );
		return add_query_arg( array( 'booking' => $b['ref'], 'key' => $b['key'] ), $base );
	}

	/**
	 * Seats held for pending bookings on a departure.
	 *
	 * @param int $held Seats held so far.
	 * @param int $dep  Departure ID.
	 * @return int
	 */
	public static function held( $held, $dep ) {
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few bookings per departure.
					array( 'key' => 'jrnl_departure', 'value' => (int) $dep ),
					array( 'key' => 'jrnl_status', 'value' => 'pending' ),
					array( 'key' => 'jrnl_hold_until', 'value' => time(), 'compare' => '>', 'type' => 'NUMERIC' ),
				),
			)
		);
		foreach ( $ids as $id ) {
			$b     = (array) get_post_meta( $id, 'jrnl_booking', true );
			$held += (int) ( $b['guests'] ?? 0 );
		}
		return (int) $held;
	}

	/**
	 * Make a booking from a quote and the guest's details.
	 *
	 * @param array $quote From Pricing::quote().
	 * @param array $guest name, email, phone, names (list), needs, connector, source, accepted (Terms::record()).
	 * @return array|\WP_Error Booking.
	 */
	public static function create( $quote, $guest ) {
		// One booking at a time per date, so two guests can't both take the last seats.
		return self::locked( 'departure_' . (int) $quote['departure'], fn() => self::create_locked( $quote, $guest ) );
	}

	/**
	 * Locks this request holds, so a locked step can call another that takes the same lock.
	 *
	 * @var array
	 */
	private static $held = array();

	/**
	 * Run $fn while holding a lock, so two requests can't change the same record at once (a payment
	 * service's webhook and a team member, say, or two guests taking the last seats). The lock is a
	 * row in the options table: inserting it either works or finds it there, in one step, on any host.
	 * (add_option() can't be used: it updates a row that is already there, so both requests "win".)
	 *
	 * @param string   $name What is locked, e.g. "booking_12".
	 * @param callable $fn   The work.
	 * @param int      $wait Seconds to wait for the lock; 0 gives up at once.
	 * @return mixed What $fn returns, or a WP_Error if the lock stayed busy.
	 */
	public static function locked( $name, $fn, $wait = 0 ) {
		global $wpdb;
		if ( isset( self::$held[ $name ] ) ) {
			return $fn();
		}
		$opt   = 'journeyline_lock_' . $name;
		$tries = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a lock must skip the options cache.
		while ( 1 !== (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $opt, (string) time() ) ) ) {
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $opt ) );
			if ( $since && $since < time() - 30 ) { // Left behind by a request that stopped part-way.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $opt, (string) $since ) );
			} elseif ( ++$tries > $wait * 5 ) {
				return new \WP_Error( 'jlb_busy', __( 'Someone else is changing this booking or date right now. Please try again in a moment.', 'journeyline' ), array( 'status' => 409 ) );
			} else {
				usleep( 200000 );
			}
		}
		self::$held[ $name ] = true;
		try {
			return $fn();
		} finally {
			unset( self::$held[ $name ] );
			$wpdb->delete( $wpdb->options, array( 'option_name' => $opt ) );
		}
		// phpcs:enable
	}

	/**
	 * Make the booking, while holding the date's lock.
	 *
	 * @param array $quote Quote.
	 * @param array $guest Guest.
	 * @return array|\WP_Error
	 */
	private static function create_locked( $quote, $guest ) {
		$st   = Departures::status( (int) $quote['departure'] );
		$over = ! empty( $guest['manual'] ) && ! empty( $guest['overbook'] ); // Entered by hand, with "allow it anyway" ticked.
		if ( 'cancelled' === $st['key'] ) {
			return new \WP_Error( 'jlb_closed', __( 'This date has been cancelled.', 'journeyline' ) );
		}
		if ( empty( $st['bookable'] ) && ! $over ) {
			return new \WP_Error( 'jlb_closed', __( 'This date can\'t be booked online any more. Please ask us about it.', 'journeyline' ) );
		}
		if ( (int) $quote['guests'] > (int) $st['seats_left'] && ! $over ) {
			/* translators: %d: seats left */
			return new \WP_Error( 'jlb_seats', sprintf( _n( 'Only %d seat is left on this date.', 'Only %d seats are left on this date.', (int) $st['seats_left'], 'journeyline' ), (int) $st['seats_left'] ) );
		}
		/**
		 * Last check before a booking is made, while nobody else can book this date (an experience
		 * with few places, for example). Return a WP_Error to refuse it.
		 *
		 * @param null|\WP_Error $no    Null to go ahead.
		 * @param array          $quote The price and choices.
		 */
		$no = $over ? null : apply_filters( 'journeyline_booking_can_create', null, $quote );
		if ( is_wp_error( $no ) ) {
			return $no;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				/* translators: 1: guest name, 2: trip, 3: date */
				'post_title'  => sprintf( __( '%1$s · %2$s · %3$s', 'journeyline' ), $guest['name'], get_post_field( 'post_title', (int) $quote['trip'] ), $quote['start'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$ref  = 'B' . gmdate( 'y' ) . str_pad( (string) $id, 5, '0', STR_PAD_LEFT );
		$data = array_merge(
			$quote,
			array(
				'ref'       => $ref,
				'key'       => wp_generate_password( 32, false ),
				'name'      => $guest['name'],
				'email'     => $guest['email'],
				'phone'     => $guest['phone'] ?? '',
				'names'     => array_values( array_filter( (array) ( $guest['names'] ?? array() ) ) ),
				'needs'     => $guest['needs'] ?? '',
				'connector' => $guest['connector'] ?? 'bank',
				'source'    => (array) ( $guest['source'] ?? array() ),
				'accepted'  => (array) ( $guest['accepted'] ?? array() ), // From Terms::record(): the terms and age tick, with when.
				'manual'    => empty( $guest['manual'] ) ? 0 : 1,
				'created'   => time(),
			)
		);
		update_post_meta( $id, 'jrnl_booking', $data );
		update_post_meta( $id, 'jrnl_ref', $ref );
		update_post_meta( $id, 'jrnl_email', strtolower( (string) $guest['email'] ) );
		update_post_meta( $id, 'jrnl_departure', (int) $quote['departure'] );
		update_post_meta( $id, 'jrnl_trip_id', (int) $quote['trip'] );
		update_post_meta( $id, 'jrnl_status', 'pending' );
		update_post_meta( $id, 'jrnl_hold_until', time() + max( 1, (int) Pricing::get( 'hold_hours' ) ) * HOUR_IN_SECONDS );
		if ( ! empty( $quote['promo'] ) ) {
			update_post_meta( $id, 'jrnl_promo', (string) $quote['promo'] );
		}
		update_post_meta( $id, 'jrnl_payments', array() );
		self::log( $id, __( 'Booking made.', 'journeyline' ) );
		if ( ! empty( $guest['accepted'] ) ) {
			self::log( $id, Terms::log_text( (array) $guest['accepted'] ) );
		}
		return self::get( $id ); // The form announces it (journeyline_booking_created) once the payment has started.
	}

	/**
	 * Make a booking that isn't on a published date: a private trip agreed through a proposal, for
	 * example. It holds no seats; the deposit and balance follow the booking settings unless the
	 * caller gives its own deposit percentage.
	 *
	 * @param array $args kind, trip, start (Y-m-d or ''), guests, title (shown in place of the
	 *                    trip's name), lines (list of [label, amount]), deposit_pct (0 for the
	 *                    settings'), meta (extra fields kept on the booking).
	 * @param array $guest name, email, phone, connector, source, accepted (Terms::record()).
	 * @return array|\WP_Error Booking.
	 */
	public static function create_private( $args, $guest ) {
		$kind  = sanitize_key( $args['kind'] ?? 'private' );
		$lines = array();
		foreach ( (array) ( $args['lines'] ?? array() ) as $l ) {
			if ( is_array( $l ) && isset( $l[0], $l[1] ) ) {
				$lines[] = array( sanitize_text_field( (string) $l[0] ), round( (float) $l[1], 2 ) );
			}
		}
		$total = round( array_sum( array_column( $lines, 1 ) ), 2 );
		if ( ! $lines || $total <= 0 ) {
			return new \WP_Error( 'jlb_amount', __( 'There is nothing to pay on this booking.', 'journeyline' ) );
		}
		if ( ! is_email( $guest['email'] ?? '' ) ) {
			return new \WP_Error( 'jlb_email', __( 'Enter an email address like name@example.com.', 'journeyline' ) );
		}
		$start = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $args['start'] ?? '' ) ) ? (string) $args['start'] : '';
		$trip  = (int) ( $args['trip'] ?? 0 );
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$name  = '' !== $title ? $title : (string) get_post_field( 'post_title', $trip );
		$id    = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				/* translators: 1: guest name, 2: trip, 3: date */
				'post_title'  => sprintf( __( '%1$s · %2$s · %3$s', 'journeyline' ), $guest['name'], $name, $start ? $start : __( 'dates to be agreed', 'journeyline' ) ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$ref  = 'B' . gmdate( 'y' ) . str_pad( (string) $id, 5, '0', STR_PAD_LEFT );
		$data = array_merge(
			(array) ( $args['meta'] ?? array() ),
			array(
				'kind'      => $kind,
				'departure' => 0,
				'trip'      => $trip,
				'title'     => $title,
				'start'     => $start,
				'guests'    => max( 1, (int) ( $args['guests'] ?? 1 ) ),
				'singles'   => 0,
				'extras'    => array(),
				'lines'     => $lines,
				'total'     => $total,
				'promo'     => '',
				'hold'      => 0,
			),
			Pricing::terms( $total, $start, 0, (float) ( $args['deposit_pct'] ?? 0 ) ),
			array(
				'ref'       => $ref,
				'key'       => wp_generate_password( 32, false ),
				'name'      => sanitize_text_field( (string) $guest['name'] ),
				'email'     => sanitize_email( (string) $guest['email'] ),
				'phone'     => sanitize_text_field( (string) ( $guest['phone'] ?? '' ) ),
				'names'     => array(),
				'needs'     => '',
				'connector' => sanitize_key( $guest['connector'] ?? 'bank' ),
				'source'    => (array) ( $guest['source'] ?? array() ),
				'accepted'  => (array) ( $guest['accepted'] ?? array() ), // From Terms::record(): the terms and age tick, with when.
				'manual'    => empty( $guest['manual'] ) ? 0 : 1,
				'created'   => time(),
			)
		);
		update_post_meta( $id, 'jrnl_booking', $data );
		update_post_meta( $id, 'jrnl_ref', $ref );
		update_post_meta( $id, 'jrnl_email', strtolower( (string) $guest['email'] ) );
		update_post_meta( $id, 'jrnl_trip_id', $trip );
		update_post_meta( $id, 'jrnl_kind', $kind );
		update_post_meta( $id, 'jrnl_status', 'pending' );
		update_post_meta( $id, 'jrnl_hold_until', time() + max( 1, (int) Pricing::get( 'hold_hours' ) ) * HOUR_IN_SECONDS );
		update_post_meta( $id, 'jrnl_payments', array() );
		self::log( $id, __( 'Booking made.', 'journeyline' ) );
		if ( ! empty( $guest['accepted'] ) ) {
			self::log( $id, Terms::log_text( (array) $guest['accepted'] ) );
		}
		return self::get( $id );
	}

	/**
	 * The start date on a booking, or "Dates to be agreed" when it has none yet.
	 *
	 * @param array  $b      Booking.
	 * @param string $format Date format.
	 * @return string
	 */
	public static function date_text( $b, $format = 'j F Y' ) {
		$start = (string) ( $b['start'] ?? '' );
		return '' === $start ? __( 'Dates to be agreed', 'journeyline' ) : wp_date( $format, strtotime( $start ) );
	}

	/**
	 * The trip's name on a booking: its own title (a private trip), the trip's, or "Gift voucher".
	 *
	 * @param array $b Booking.
	 * @return string Plain text.
	 */
	public static function trip_name( $b ) {
		if ( 'voucher' === ( $b['kind'] ?? '' ) ) {
			return __( 'Gift voucher', 'journeyline' );
		}
		if ( '' !== (string) ( $b['title'] ?? '' ) ) {
			return (string) $b['title'];
		}
		return wp_specialchars_decode( get_the_title( (int) ( $b['trip'] ?? 0 ) ), ENT_QUOTES );
	}

	/**
	 * Record a payment or a refund. A first payment confirms the seats.
	 *
	 * @param int    $id        Booking ID.
	 * @param float  $amount    Amount, in the site's currency.
	 * @param string $method    Connector ID, or "manual".
	 * @param string $reference The payment service's reference.
	 * @param string $kind      payment or refund.
	 * @param string $note      Note.
	 * @return array|\WP_Error Booking.
	 */
	public static function record( $id, $amount, $method, $reference = '', $kind = 'payment', $note = '' ) {
		// A webhook and a return page (or a team member) can report payments at the same moment:
		// one at a time per booking, so neither is lost. Waits a few seconds rather than failing.
		return self::locked( 'booking_' . (int) $id, fn() => self::record_locked( $id, $amount, $method, $reference, $kind, $note ), 5 );
	}

	/**
	 * Record a payment or refund, while holding the booking's lock.
	 *
	 * @param int    $id        Booking ID.
	 * @param float  $amount    Amount.
	 * @param string $method    Connector ID, or "manual".
	 * @param string $reference The payment service's reference.
	 * @param string $kind      payment or refund.
	 * @param string $note      Note.
	 * @return array|\WP_Error Booking.
	 */
	private static function record_locked( $id, $amount, $method, $reference, $kind, $note ) {
		wp_cache_delete( (int) $id, 'post_meta' ); // Read it as saved, not as this request first saw it.
		$b = self::get( $id );
		if ( ! $b ) {
			return new \WP_Error( 'jlb_missing', __( 'That booking doesn\'t exist.', 'journeyline' ) );
		}
		$amount = round( (float) $amount, 2 );
		if ( $amount <= 0 ) {
			return new \WP_Error( 'jlb_amount', __( 'Enter an amount above zero.', 'journeyline' ) );
		}
		$kind = 'refund' === $kind ? 'refund' : 'payment';
		// The same payment reported twice (a return page and a webhook) is recorded once.
		if ( '' !== $reference ) {
			foreach ( $b['payments'] as $p ) {
				if ( (string) ( $p['reference'] ?? '' ) === (string) $reference && ( $p['kind'] ?? '' ) === $kind ) {
					return $b;
				}
			}
		}
		$payments   = $b['payments'];
		$payments[] = array(
			'kind'      => $kind,
			'amount'    => $amount,
			'method'    => sanitize_key( $method ),
			'reference' => sanitize_text_field( (string) $reference ),
			'note'      => sanitize_text_field( (string) $note ),
			'at'        => time(),
			'by'        => get_current_user_id(),
		);
		update_post_meta( $b['id'], 'jrnl_payments', $payments );
		$was = $b['status'];
		$b   = self::get( $b['id'] );
		// A gift voucher, or a payment to hold the seats, that doesn't yet make up the deposit keeps
		// the booking waiting; a hold payment keeps the seats for the days allowed.
		$short = $b['paid'] + 0.005 < (float) ( $b['deposit'] ?? 0 ) && ( 'voucher' === $method || ! empty( $b['hold'] ) );
		if ( 'payment' === $kind && $short && in_array( $was, array( 'pending', 'expired' ), true ) ) {
			if ( ! empty( $b['hold'] ) && $b['paid'] + 0.005 >= (float) $b['hold'] ) {
				$until = time() + max( 1, (int) Pricing::get( 'hold_days' ) ) * DAY_IN_SECONDS;
				update_post_meta( $b['id'], 'jrnl_hold_until', max( $until, (int) get_post_meta( $b['id'], 'jrnl_hold_until', true ) ) );
				self::set_status( $b['id'], 'pending' );
				/* translators: %s: date */
				self::log( $b['id'], sprintf( __( 'Hold payment received; seats held until %s.', 'journeyline' ), wp_date( 'j M Y', $until ) ) );
			}
		} elseif ( 'payment' === $kind && in_array( $was, array( 'pending', 'deposit', 'expired' ), true ) ) {
			$now = $b['owing'] <= 0.005 ? 'paid' : 'deposit';
			if ( in_array( $was, array( 'pending', 'expired' ), true ) ) {
				self::seats( $b, +1 ); // Seats are confirmed from the first payment.
			}
			self::set_status( $b['id'], $now );
		}
		self::log( $b['id'], 'refund' === $kind ? __( 'Refund recorded.', 'journeyline' ) : __( 'Payment recorded.', 'journeyline' ) );
		$b = self::get( $b['id'] );
		/**
		 * A payment or refund was recorded.
		 *
		 * @param array  $b      Booking.
		 * @param float  $amount Amount.
		 * @param string $kind   payment or refund.
		 */
		do_action( 'journeyline_booking_payment', $b, $amount, $kind );
		return $b;
	}

	/**
	 * Cancel a booking. Confirmed seats go back on sale; money already paid is refunded (or not)
	 * in the payment service, and recorded here.
	 *
	 * @param int    $id   Booking ID.
	 * @param string $note Why.
	 * @return array|\WP_Error
	 */
	public static function cancel( $id, $note = '' ) {
		return self::locked( 'booking_' . (int) $id, fn() => self::cancel_locked( $id, $note ), 5 );
	}

	/**
	 * Cancel, while holding the booking's lock.
	 *
	 * @param int    $id   Booking ID.
	 * @param string $note Why.
	 * @return array|\WP_Error
	 */
	private static function cancel_locked( $id, $note ) {
		wp_cache_delete( (int) $id, 'post_meta' ); // Read it as saved, not as this request first saw it.
		$b = self::get( $id );
		if ( ! $b ) {
			return new \WP_Error( 'jlb_missing', __( 'That booking doesn\'t exist.', 'journeyline' ) );
		}
		if ( in_array( $b['status'], array( 'cancelled' ), true ) ) {
			return $b;
		}
		if ( in_array( $b['status'], array( 'deposit', 'paid' ), true ) ) {
			self::seats( $b, -1 );
		}
		self::set_status( $b['id'], 'cancelled' );
		self::log( $b['id'], trim( __( 'Booking cancelled.', 'journeyline' ) . ' ' . sanitize_text_field( (string) $note ) ) );
		$b = self::get( $b['id'] );
		/**
		 * A booking was cancelled.
		 *
		 * @param array $b Booking.
		 */
		do_action( 'journeyline_booking_cancelled', $b );
		return $b;
	}

	/**
	 * Add or take away the booking's travellers from the departure's booked seats.
	 *
	 * @param array $b    Booking.
	 * @param int   $sign +1 or -1.
	 */
	private static function seats( $b, $sign ) {
		$dep    = (int) ( $b['departure'] ?? 0 );
		if ( ! $dep ) { // A gift voucher sale has no seats.
			return;
		}
		// Other bookings on the same date change this count too: one at a time.
		self::locked(
			'departure_' . $dep,
			function () use ( $dep, $sign, $b ) {
				wp_cache_delete( $dep, 'post_meta' ); // Read the count as saved, not as this request first saw it.
				$booked = (int) get_post_meta( $dep, 'jrnl_seats_booked', true );
				update_post_meta( $dep, 'jrnl_seats_booked', max( 0, $booked + $sign * (int) $b['guests'] ) );
			},
			5
		);
	}

	/**
	 * Change the status.
	 *
	 * @param int    $id     Booking ID.
	 * @param string $status New status.
	 */
	private static function set_status( $id, $status ) {
		update_post_meta( $id, 'jrnl_status', $status );
		if ( 'pending' !== $status ) {
			delete_post_meta( $id, 'jrnl_hold_until' );
		}
	}

	/**
	 * A line in the booking's history.
	 *
	 * @param int    $id   Booking ID.
	 * @param string $text What happened.
	 */
	public static function log( $id, $text ) {
		$log   = array_values( array_filter( (array) get_post_meta( $id, 'jrnl_log', true ), 'is_array' ) ); // An empty value would otherwise become one blank entry.
		$log[] = array( 'at' => time(), 'by' => get_current_user_id(), 'text' => (string) $text );
		update_post_meta( $id, 'jrnl_log', array_slice( $log, -100 ) );
	}

	/**
	 * Once a day: unpaid bookings past their hold expire. (Add-ons send reminders on the same event.)
	 */
	public static function daily() {
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily.
					array( 'key' => 'jrnl_status', 'value' => 'pending' ),
					array( 'key' => 'jrnl_hold_until', 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ),
				),
			)
		);
		foreach ( $ids as $id ) {
			self::set_status( $id, 'expired' );
			self::log( $id, get_post_meta( $id, 'jrnl_departure', true ) ? __( 'Not paid in time; the seats went back on sale.', 'journeyline' ) : __( 'Not paid in time.', 'journeyline' ) );
			/**
			 * A booking expired unpaid (or with only part of its deposit).
			 *
			 * @param array $b Booking.
			 */
			do_action( 'journeyline_booking_expired', self::get( $id ) );
		}
	}
}
