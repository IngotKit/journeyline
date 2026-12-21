<?php
/**
 * Visitor events: tells the analytics tool the site already uses (if any) when a visitor sends an
 * enquiry, taps WhatsApp, searches trips, downloads an itinerary, starts a booking or pays for one.
 * Off until the site's owner ticks Visitor events in the settings; until then no script is loaded.
 * Adds no tracking of its own.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Events.
 */
final class Events {

	/**
	 * Booking events waiting for the script (block themes draw the page before the script is added).
	 *
	 * @var array
	 */
	private static $booking_events = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'trip_name' ) );
		add_filter( 'journeyline_booking_view', array( __CLASS__, 'booking' ), 5, 2 );
	}

	/**
	 * The small script, on every page (the WhatsApp button can be on any page).
	 */
	public static function assets() {
		if ( ! Settings::get( 'share_events' ) ) {
			return;
		}
		wp_enqueue_script( 'journeyline-events', URL . 'assets/events.js', array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		self::booking_script();
	}

	/**
	 * Hand the booking events to the script, once.
	 */
	private static function booking_script() {
		if ( ! self::$booking_events ) {
			return;
		}
		wp_add_inline_script( 'journeyline-events', 'window.JOURNEYLINE_BOOKING_EVENTS=' . wp_json_encode( self::$booking_events, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		self::$booking_events = array();
	}

	/**
	 * On trip pages, the trip's name for the events.
	 */
	public static function trip_name() {
		if ( Settings::get( 'share_events' ) && is_singular( Content_Types::TRIP ) ) {
			echo '<span hidden data-jl-trip-name="' . esc_attr( Seo::plain( get_the_title() ) ) . '"></span>';
		}
	}

	/**
	 * On the guest's own booking page: "booking started" (begin_checkout) and, once money is in,
	 * "booking paid" (purchase), each once per booking, in the names Google Analytics expects. Only
	 * for bookings made in the last 30 days, and never when someone from your team opens the page.
	 *
	 * @param string $o The page so far.
	 * @param array  $b Booking.
	 * @return string The page, unchanged.
	 */
	public static function booking( $o, $b ) {
		if ( ! Settings::get( 'share_events' ) || empty( $b['id'] ) || current_user_can( 'edit_posts' ) ) {
			return $o;
		}
		if ( (int) ( $b['created'] ?? 0 ) < time() - 30 * DAY_IN_SECONDS ) {
			return $o;
		}
		$done = array_filter( (array) get_post_meta( (int) $b['id'], 'jrnl_analytics', true ) );
		$due  = array();
		if ( empty( $done['begin_checkout'] ) && 'expired' !== $b['status'] ) {
			$due[] = 'begin_checkout';
		}
		if ( empty( $done['purchase'] ) && (float) $b['paid'] > 0 && in_array( $b['status'], array( 'pending', 'deposit', 'paid' ), true ) ) {
			$due[] = 'purchase';
		}
		/**
		 * Which booking events the guest's browser sends now (begin_checkout, purchase). An add-on that
		 * sends one from the server removes it here, so it isn't counted twice.
		 *
		 * @param string[] $due Events.
		 * @param array    $b   Booking.
		 */
		$due = array_values( (array) apply_filters( 'journeyline_analytics_booking_events', $due, $b ) );
		if ( ! $due ) {
			return $o;
		}
		$events = array();
		foreach ( $due as $name ) {
			$events[]      = array( 'name' => $name, 'props' => self::booking_props( $b, $name ) );
			$done[ $name ] = time();
		}
		update_post_meta( (int) $b['id'], 'jrnl_analytics', $done );
		self::$booking_events = $events;
		if ( wp_script_is( 'journeyline-events', 'enqueued' ) ) {
			self::booking_script();
		}
		return $o;
	}

	/**
	 * A booking in Google Analytics' ecommerce form: value, currency and the trip as the item.
	 *
	 * @param array  $b    Booking.
	 * @param string $name Event.
	 * @return array
	 */
	public static function booking_props( $b, $name ) {
		$trip   = (int) ( $b['trip'] ?? 0 );
		$code   = $trip ? (string) get_post_meta( $trip, 'jrnl_code', true ) : '';
		$label  = \Journeyline\Bookings\Bookings::trip_name( $b );
		$guests = max( 1, (int) ( $b['guests'] ?? 1 ) );
		$total  = round( (float) ( $b['total'] ?? 0 ), 2 );
		$props  = array(
			'currency'  => strtoupper( (string) Settings::get( 'currency' ) ),
			'value'     => $total,
			'trip_name' => $label,
			'label'     => $label,
			'items'     => array(
				array(
					'item_id'   => '' !== $code ? $code : ( $trip ? (string) $trip : (string) ( $b['kind'] ?? 'booking' ) ),
					'item_name' => $label,
					'quantity'  => $guests,
					'price'     => round( $total / $guests, 2 ),
				),
			),
		);
		if ( 'purchase' === $name ) {
			$props['transaction_id'] = (string) $b['ref'];
		}
		return $props;
	}
}
