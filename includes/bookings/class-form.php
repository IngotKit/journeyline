<?php
/**
 * The booking form and the guest's booking page, both drawn by the Booking form block.
 *
 * - With ?departure=ID: the form for that date (travellers, rooms, extras, how to pay, details).
 * - With ?booking=REF&key=KEY: the guest's booking: what's paid, what's owed, and a way to pay.
 * - Otherwise: the dates that can be booked.
 *
 * The form is an ordinary form sent to the same page, so it works without JavaScript; with it, the
 * price summary updates as the guest chooses. A "Reserve your seat" button joins each bookable
 * departure.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Blocks;
use Journeyline\Departures;
use Journeyline\Enquiries;

defined( 'ABSPATH' ) || exit;

/**
 * Booking form, booking page and the reserve button.
 */
final class Form {

	/**
	 * Problems with the form just sent, to show beside it.
	 *
	 * @var array
	 */
	private static $errors = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_action( 'template_redirect', array( __CLASS__, 'print_page' ), 1 );
		add_filter( 'request', array( __CLASS__, 'request' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'journeyline_departure_after_action', array( __CLASS__, 'reserve_button' ), 10, 3 );
	}

	/**
	 * The block, its styles and script.
	 */
	public static function register() {
		wp_register_style( 'journeyline-bookings', \Journeyline\URL . 'assets/bookings.css', array(), \Journeyline\VERSION );
		wp_register_script( 'journeyline-bookings', \Journeyline\URL . 'assets/bookings.js', array(), \Journeyline\VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'journeyline-bookings',
			'JOURNEYLINE_BOOKINGS',
			array(
				'quote'   => esc_url_raw( rest_url( 'journeyline-bookings/v1/quote' ) ),
				'working' => __( 'Working out the price…', 'journeyline' ),
			)
		);
		register_block_type(
			'journeyline/booking-form',
			array(
				'api_version'     => 3,
				'title'           => __( 'Booking form', 'journeyline' ),
				'description'     => __( 'Guests book a date and pay their deposit. Shows their booking afterwards.', 'journeyline' ),
				'category'        => 'widgets',
				'icon'            => 'tickets-alt',
				'supports'        => array( 'html' => false, 'align' => array( 'wide' ), 'multiple' => false ),
				'editor_script'   => 'journeyline-editor',
				'style'           => 'journeyline-bookings',
				'view_script'     => 'journeyline-bookings',
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
		wp_add_inline_script( 'journeyline-editor', 'window.JOURNEYLINE_BLOCKS = Object.assign( window.JOURNEYLINE_BLOCKS || {}, ' . wp_json_encode( array( 'booking-form' => array( 'title' => __( 'Booking form', 'journeyline' ), 'attrs' => (object) array() ) ) ) . ' );', 'before' );
	}

	/**
	 * The booking page's address for a departure.
	 *
	 * @param int $dep Departure ID.
	 * @return string
	 */
	public static function url( $dep ) {
		$page = (int) Pricing::get( 'page' );
		return $page ? add_query_arg( 'departure', (int) $dep, get_permalink( $page ) ) : '';
	}

	/**
	 * The quote options from a form or request: promo code, nights for per-night extras, how many people each extra is for, hold.
	 *
	 * @param array $p Sent values (unslashed).
	 * @return array
	 */
	public static function args( $p ) {
		$numbers = static function ( $list ) {
			$out = array();
			foreach ( (array) $list as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$out[ sanitize_key( (string) $k ) ] = absint( $v );
				}
			}
			return $out;
		};
		/**
		 * The booking form's choices that change the price (a promo code, for example).
		 *
		 * @param array $args code, qty (extra ID => nights), people (extra ID => how many it is for), hold.
		 * @param array $p    Sent values (unslashed).
		 */
		return (array) apply_filters(
			'journeyline_booking_args',
			array(
				'code' => '',
				'qty'  => $numbers( $p['qty'] ?? array() ),
				'people' => $numbers( $p['people'] ?? array() ),
				'hold' => 'hold' === ( $p['pay'] ?? '' ),
			),
			$p
		);
	}

	/**
	 * Days from today until a date.
	 *
	 * @param string $start Y-m-d.
	 * @return int
	 */
	public static function days( $start ) {
		return (int) floor( ( strtotime( $start ) - strtotime( gmdate( 'Y-m-d', current_time( 'timestamp' ) ) ) ) / DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local dates.
	}

	/**
	 * Whether a departure can be booked online. Never for a date or trip that is unpublished,
	 * private, or still needs its password from this visitor.
	 *
	 * @param int $dep Departure ID.
	 * @return bool
	 */
	public static function bookable( $dep ) {
		if ( ! \Journeyline\Access::on_sale( (int) $dep ) ) {
			return false;
		}
		$st = Departures::status( (int) $dep );
		return Pricing::get( 'enabled' ) && ! empty( $st['bookable'] ) && ( method_exists( '\\Journeyline\\Departures', 'price_of' ) ? Departures::price_of( (int) $dep ) : (float) get_post_meta( (int) $dep, 'jrnl_price', true ) ) > 0 && Connectors::enabled( (int) get_post_meta( (int) $dep, 'jrnl_trip_id', true ) ) && '' !== self::url( $dep );
	}

	/**
	 * The ways a booking can be paid: those its trip offers, or every way for a private trip,
	 * an accepted proposal or a gift voucher.
	 *
	 * @param array $b Booking.
	 * @return Connector[]
	 */
	public static function ways( $b ) {
		return Connectors::enabled( empty( $b['kind'] ) ? (int) ( $b['trip'] ?? 0 ) : 0 );
	}

	/**
	 * "Reserve your seat" beside each bookable departure.
	 *
	 * @param int   $dep  Departure ID.
	 * @param int   $trip Trip ID.
	 * @param array $st   Status.
	 */
	public static function reserve_button( $dep, $trip, $st ) {
		if ( self::bookable( $dep ) ) {
			wp_enqueue_style( 'journeyline-bookings' );
			echo '<a class="jlb-reserve wp-element-button" href="' . esc_url( self::url( $dep ) ) . '">' . esc_html( (string) Pricing::get( 'button' ) ) . '</a>';
		}
	}

	/**
	 * The quote route, for the live price summary.
	 */
	public static function routes() {
		register_rest_route(
			'journeyline-bookings/v1',
			'/quote',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_price' ),
				'callback'            => function ( $req ) {
					$dep = absint( $req['departure'] );
					if ( ! self::bookable( $dep ) ) { // Sold out, closed or not for sale online: no price to show.
						return new \WP_Error( 'jlb_closed', __( 'This date can\'t be booked online. Please ask us about it.', 'journeyline' ), array( 'status' => 409 ) );
					}
					$sent  = self::clean( (array) $req->get_params() );
					$args  = self::args( $sent );
					$extra = array_map( 'sanitize_key', array_filter( (array) ( $sent['extras'] ?? array() ), 'is_scalar' ) );
					$promo = '';
					if ( '' !== (string) ( $args['code'] ?? '' ) && ! self::promo_try() ) { // Too many codes tried: price it without one.
						$promo        = __( 'Too many codes tried. Please wait a few minutes, then try again.', 'journeyline' );
						$args['code'] = '';
					}
					$q = Pricing::quote( $dep, absint( $req['guests'] ), absint( $req['singles'] ), $extra, 0, $args );
					if ( is_wp_error( $q ) && 'jlb_promo' === $q->get_error_code() ) { // Show the price without the code, and why.
						$promo = $q->get_error_message();
						$q     = Pricing::quote( $dep, absint( $req['guests'] ), absint( $req['singles'] ), $extra, 0, array_merge( $args, array( 'code' => '' ) ) );
					}
					if ( is_wp_error( $q ) ) {
						if ( ! $q->get_error_data() ) {
							$q->add_data( array( 'status' => 400 ) ); // The guest's choice can't be priced: not a fault on the site.
						}
						return $q;
					}
					return new \WP_REST_Response( array( 'html' => self::summary_html( $q ), 'promo' => $promo, 'hold' => Pricing::hold_offered( (int) $q['guests'], (float) $q['deposit'], (bool) $q['in_full'], self::days( (string) $q['start'] ) ) ), 200 );
				},
			)
		);
	}

	/**
	 * Who may ask for a price: anyone, for a date on sale to them. Dates and trips that are
	 * unpublished, private or still need their password get the same answer as ones that don't exist.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return true|\WP_Error
	 */
	public static function can_price( $req ) {
		return \Journeyline\Access::on_sale( absint( $req['departure'] ) ) ? true
			: new \WP_Error( 'jlb_closed', __( 'This date can\'t be booked online. Please ask us about it.', 'journeyline' ), array( 'status' => 404 ) );
	}

	/**
	 * Count a promo code tried from this visitor's address: up to 15 in 10 minutes, so codes can't
	 * be found by guessing.
	 *
	 * @return bool Whether this try is allowed.
	 */
	private static function promo_try() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'journeyline_promo_tries_' . md5( $ip . wp_salt( 'nonce' ) ); // Not the address itself.
		$n   = (int) get_transient( $key );
		if ( $n >= 15 ) {
			return false;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * The price summary for a quote.
	 *
	 * @param array $q Quote.
	 * @return string
	 */
	public static function summary_html( $q ) {
		$o = '<table class="jlb-sum"><tbody>';
		foreach ( $q['lines'] as $l ) {
			$o .= '<tr><th scope="row">' . esc_html( $l[0] ) . '</th><td>' . esc_html( Connectors::money( $l[1] ) ) . '</td></tr>';
		}
		$o .= '<tr class="jlb-total"><th scope="row">' . esc_html__( 'Total', 'journeyline' ) . '</th><td>' . esc_html( Connectors::money( $q['total'] ) ) . '</td></tr>';
		$booked = isset( $q['status'] ) && ! in_array( $q['status'], array( 'pending', 'expired' ), true ); // A booking whose deposit is in.
		if ( $q['in_full'] ) {
			$o .= '<tr class="jlb-now"><th scope="row">' . esc_html( empty( $q['departure'] ) && isset( $q['status'] ) ? ( $booked ? __( 'Paid in full on booking', 'journeyline' ) : __( 'To pay now (in full)', 'journeyline' ) ) : ( $booked ? __( 'Paid in full on booking, as the trip was soon', 'journeyline' ) : __( 'To pay now (in full, as the trip is soon)', 'journeyline' ) ) ) . '</th><td>' . esc_html( Connectors::money( $q['deposit'] ) ) . '</td></tr>';
		} elseif ( ! $booked && ! isset( $q['status'] ) && (float) ( $q['hold'] ?? 0 ) > 0 ) {
			$o .= '<tr class="jlb-now"><th scope="row">' . esc_html__( 'To pay now, to hold your seats', 'journeyline' ) . '</th><td>' . esc_html( Connectors::money( $q['hold'] ) ) . '</td></tr>';
			/* translators: 1: deposit percentage, 2: days */
			$o .= '<tr><th scope="row">' . esc_html( sprintf( _n( 'Rest of the deposit (%1$s%%), within %2$d day', 'Rest of the deposit (%1$s%%), within %2$d days', (int) Pricing::get( 'hold_days' ), 'journeyline' ), Pricing::number( $q['deposit_pct'] ), (int) Pricing::get( 'hold_days' ) ) ) . '</th><td>' . esc_html( Connectors::money( $q['deposit'] - $q['hold'] ) ) . '</td></tr>';
			/* translators: %s: date */
			$o .= '<tr><th scope="row">' . esc_html( sprintf( __( 'Balance, due by %s', 'journeyline' ), wp_date( 'j F Y', strtotime( $q['due'] ) ) ) ) . '</th><td>' . esc_html( Connectors::money( $q['balance'] ) ) . '</td></tr>';
		} else {
			$o .= '<tr class="jlb-now"><th scope="row">' . esc_html(
				$booked
					/* translators: %s: deposit percentage */
					? sprintf( __( 'Deposit (%s%%)', 'journeyline' ), Pricing::number( $q['deposit_pct'] ) )
					/* translators: %s: deposit percentage */
					: sprintf( __( 'Deposit to pay now (%s%%)', 'journeyline' ), Pricing::number( $q['deposit_pct'] ) )
			) . '</th><td>' . esc_html( Connectors::money( $q['deposit'] ) ) . '</td></tr>';
			/* translators: %s: date */
			$o .= '<tr><th scope="row">' . esc_html( empty( $q['due'] ) ? __( 'Balance', 'journeyline' ) : sprintf( __( 'Balance, due by %s', 'journeyline' ), wp_date( 'j F Y', strtotime( $q['due'] ) ) ) ) . '</th><td>' . esc_html( Connectors::money( $q['balance'] ) ) . '</td></tr>';
		}
		$o .= '</tbody></table>';
		if ( ! empty( $q['local'] ) ) { // Required, but not paid through the site.
			$o .= '<table class="jlb-sum jlb-local"><caption>' . esc_html__( 'To pay locally, not in the total above', 'journeyline' ) . '</caption><tbody>';
			foreach ( (array) $q['local'] as $l ) {
				$o .= '<tr><th scope="row">' . esc_html( $l[0] ) . '</th><td>' . esc_html( Connectors::money( $l[1] ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		return $o;
	}

	/**
	 * The printable booking, from the guest's own link with jlb_print=1.
	 */
	public static function print_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the booking's secret key is the check, as on the booking page.
		if ( empty( $_GET['jlb_print'] ) || empty( $_GET['booking'] ) || ! is_page( (int) Pricing::get( 'page' ) ) ) {
			return;
		}
		$b = Bookings::find( sanitize_text_field( wp_unslash( $_GET['booking'] ) ), sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) ) );
		// phpcs:enable
		if ( ! $b ) {
			return; // The booking page then says it can't find the booking.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		$GLOBALS['journeyline_print_booking'] = $b; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- read once by the template.
		$file = locate_template( 'journeyline/print-booking.php' );
		include $file ? $file : \Journeyline\DIR . 'templates/print-booking.php';
		unset( $GLOBALS['journeyline_print_booking'] );
		exit;
	}

	/**
	 * The printable booking's address.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function print_url( $b ) {
		return add_query_arg( 'jlb_print', '1', Bookings::view_url( $b ) );
	}

	/**
	 * What the booking form sent, cleaned as a whole before anything (this form or an add-on's
	 * filter) reads it: every value as plain text, keeping line breaks for notes. Fields with a
	 * stricter kind (email, numbers, keys) are cleaned again where they're used.
	 *
	 * @return array
	 */
	public static function posted() {
		// Read only after handle() has checked the nonce, or to refill the form it showed. Cleaned just below.
		$raw = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return self::clean( $raw );
	}

	/**
	 * Clean a set of sent values (the form's, or the live price check's).
	 *
	 * @param array $raw Values, unslashed.
	 * @return array
	 */
	public static function clean( $raw ) {
		$out = array();
		foreach ( $raw as $k => $v ) {
			$k = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k );
			if ( '' === $k || 'jlb_nonce' === $k ) {
				continue;
			}
			$out[ $k ] = self::clean_value( $v, 3 );
		}
		return $out;
	}

	/**
	 * Clean one sent value, and any values inside it (a few levels deep at most).
	 *
	 * @param mixed $v     Value.
	 * @param int   $depth Levels left.
	 * @return mixed
	 */
	private static function clean_value( $v, $depth ) {
		if ( is_array( $v ) ) {
			if ( $depth < 1 ) {
				return array();
			}
			$out = array();
			foreach ( array_slice( $v, 0, 100, true ) as $k => $x ) {
				$out[ is_int( $k ) ? $k : preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k ) ] = self::clean_value( $x, $depth - 1 );
			}
			return $out;
		}
		return is_scalar( $v ) ? sanitize_textarea_field( mb_substr( (string) $v, 0, 5000 ) ) : '';
	}

	/**
	 * Where the guest came from (sent by the page's script as JSON), as cleaned values.
	 *
	 * @param mixed $json JSON text.
	 * @return array
	 */
	private static function source( $json ) {
		$data = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $data, 0, 20, true ) as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$out[ sanitize_key( (string) $k ) ] = sanitize_text_field( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Forms sent to the booking page: a new booking, or a payment on an existing one.
	 */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked below for each action.
		$action = isset( $_POST['jlb_action'] ) ? sanitize_key( wp_unslash( $_POST['jlb_action'] ) ) : '';
		if ( '' === $action ) {
			return;
		}
		if ( ! isset( $_POST['jlb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jlb_nonce'] ) ), 'jlb_' . $action ) ) {
			self::$errors['form'] = __( 'This page was open for a long time. Please check your choices and send it again.', 'journeyline' );
			return;
		}
		if ( 'book' === $action ) {
			self::book();
		} elseif ( 'pay' === $action ) {
			$b = Bookings::find( sanitize_text_field( wp_unslash( $_POST['booking'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) );
			if ( $b ) {
				self::start_payment( $b, sanitize_key( wp_unslash( $_POST['connector'] ?? '' ) ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * WordPress reads some posted fields as page addresses: a guest's "name" would otherwise turn
	 * the booking page into "not found" whenever the form comes back with something to fix.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function request( $vars ) {
		if ( isset( $_POST['jlb_action'], $vars['name'] ) && isset( $_POST['name'] ) && $vars['name'] === $_POST['name'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- only compared, to undo WordPress reading it.
			unset( $vars['name'] );
		}
		return $vars;
	}

	/**
	 * A new booking from the form.
	 */
	private static function book() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$p = self::posted();
		// Spam: bots fill the hidden field or send within three seconds; they get a quiet stop.
		$started = (int) ( $p['_t'] ?? 0 );
		if ( ! empty( $p['_hp'] ) || ( $started && time() - $started < 3 ) ) {
			self::$errors['form'] = __( 'Please try again.', 'journeyline' );
			return;
		}
		$lock = 'journeyline_bookings_book_' . \Journeyline\Enquiries::visitor_key();
		if ( (int) get_transient( $lock ) >= 5 ) {
			self::$errors['form'] = __( 'We have had several bookings from you in the last hour. Please message us instead.', 'journeyline' );
			return;
		}
		$dep    = absint( $p['departure'] ?? 0 );
		$guests = absint( $p['guests'] ?? 0 );
		$quote  = Pricing::quote( $dep, $guests, absint( $p['singles'] ?? 0 ), array_map( 'sanitize_key', array_filter( (array) ( $p['extras'] ?? array() ), 'is_scalar' ) ), 0, self::args( $p ) );
		$guest  = array(
			'name'      => mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 100 ),
			'email'     => sanitize_email( mb_substr( (string) ( $p['email'] ?? '' ), 0, 200 ) ),
			'phone'     => \Journeyline\Phone::join( is_scalar( $p['phone'] ?? '' ) ? (string) ( $p['phone'] ?? '' ) : '', is_scalar( $p['phone_cc'] ?? '' ) ? (string) ( $p['phone_cc'] ?? '' ) : '' ),
			'names'     => array_map( fn( $n ) => mb_substr( sanitize_text_field( (string) $n ), 0, 100 ), array_slice( array_filter( (array) ( $p['names'] ?? array() ), 'is_scalar' ), 0, 20 ) ),
			'needs'     => mb_substr( sanitize_textarea_field( (string) ( $p['needs'] ?? '' ) ), 0, 2000 ),
			'connector' => sanitize_key( (string) ( $p['connector'] ?? '' ) ),
			'source'    => \Journeyline\Inbox::clean_source( self::source( $p['source'] ?? '' ) ),
		);
		// phpcs:enable
		if ( is_wp_error( $quote ) ) {
			self::$errors[ 'jlb_promo' === $quote->get_error_code() ? 'promo' : 'guests' ] = $quote->get_error_message();
		}
		/**
		 * Check the booking form's own fields: return problems as field => message.
		 *
		 * @param array           $errors Problems so far.
		 * @param array|\WP_Error $quote  The price.
		 * @param array           $p      Sent values (unslashed).
		 */
		self::$errors = (array) apply_filters( 'journeyline_booking_check', self::$errors, $quote, $p );
		/**
		 * Whether the guest needs a payment service: false when something else (a gift voucher, for
		 * example) pays the whole deposit.
		 *
		 * @param bool            $needs Needs one.
		 * @param array|\WP_Error $quote The price.
		 * @param array           $p     Sent values (unslashed).
		 */
		$covered = ! apply_filters( 'journeyline_booking_needs_payment', true, $quote, $p );
		if ( '' === $guest['name'] ) {
			self::$errors['name'] = __( 'Enter your name.', 'journeyline' );
		}
		if ( ! is_email( $guest['email'] ) ) {
			self::$errors['email'] = __( 'Enter an email address like name@example.com.', 'journeyline' );
		}
		if ( ! isset( Connectors::enabled( (int) ( is_array( $quote ) ? $quote['trip'] : 0 ) )[ $guest['connector'] ] ) && ! $covered ) {
			self::$errors['connector'] = __( 'Choose how you would like to pay.', 'journeyline' );
		}
		if ( (int) Pricing::get( 'terms_page' ) && empty( $p['terms'] ) ) {
			self::$errors['terms'] = __( 'Tick the box to accept the booking terms.', 'journeyline' );
		} elseif ( (int) Pricing::get( 'terms_page' ) && $started && Terms::changed() > $started ) { // So the version recorded is the one they could read.
			self::$errors['terms'] = __( 'The booking terms changed while this page was open. Please read them again, then tick the box.', 'journeyline' );
		}
		if ( Pricing::get( 'adult' ) && empty( $p['adult'] ) ) {
			self::$errors['adult'] = __( 'Tick the box to confirm you are 18 or over. If you are younger, please ask a parent or guardian to book.', 'journeyline' );
		}
		if ( self::$errors ) {
			return;
		}
		/**
		 * Change the booking's price details just before it is made (a payment plan, for example).
		 *
		 * @param array $quote The price.
		 * @param array $p     Sent values (unslashed).
		 */
		$quote = (array) apply_filters( 'journeyline_booking_before_create', $quote, $p );
		$guest['accepted'] = Terms::record( (int) Pricing::get( 'terms_page' ) > 0, (bool) Pricing::get( 'adult' ) ); // Both were checked above.
		$b     = Bookings::create( $quote, $guest );
		if ( is_wp_error( $b ) ) {
			self::$errors['form'] = $b->get_error_message();
			return;
		}
		/**
		 * The booking has been made, before any payment starts (a gift voucher is used here).
		 *
		 * @param array $b Booking.
		 * @param array $p Sent values (unslashed).
		 */
		$b = (array) apply_filters( 'journeyline_booking_after_create', $b, $p );
		set_transient( $lock, (int) get_transient( $lock ) + 1, HOUR_IN_SECONDS );
		self::start_payment( $b, $guest['connector'], true );
	}

	/**
	 * What the guest should pay now: the deposit until it's in, then the balance.
	 *
	 * @param array $b Booking.
	 * @return float
	 */
	public static function due_now( $b ) {
		if ( in_array( $b['status'], array( 'pending', 'expired' ), true ) ) {
			if ( ! empty( $b['hold'] ) && $b['paid'] + 0.005 < (float) $b['hold'] ) { // Holding the seats first.
				return max( 0, round( (float) $b['hold'] - $b['paid'], 2 ) );
			}
			return max( 0, round( (float) $b['deposit'] - $b['paid'], 2 ) );
		}
		/**
		 * What a guest whose deposit is in pays now: the balance, or less (the next payment on a
		 * payment plan, for example).
		 *
		 * @param float $amount Amount.
		 * @param array $b      Booking.
		 */
		return 'deposit' === $b['status'] ? (float) apply_filters( 'journeyline_booking_due_now', (float) $b['owing'], $b ) : 0.0;
	}

	/**
	 * Start paying with a connector: off to the payment service, or to the booking page with instructions.
	 *
	 * @param array  $b         Booking.
	 * @param string $connector Connector ID.
	 * @param bool   $is_new    Just booked (sends the booking emails).
	 */
	public static function start_payment( $b, $connector, $is_new = false ) {
		$c      = self::ways( $b )[ $connector ] ?? null;
		$amount = self::due_now( $b );
		if ( ! $c || $amount <= 0 || ( $is_new && 'pending' !== $b['status'] ) ) { // A gift voucher may already have paid the deposit.
			if ( $is_new ) {
				do_action( 'journeyline_booking_created', $b ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- documented in Bookings.
			}
			wp_safe_redirect( Bookings::view_url( $b ) );
			exit;
		}
		if ( (string) $b['connector'] !== $connector ) { // Remember the way they are paying now.
			$data              = (array) get_post_meta( (int) $b['id'], 'jrnl_booking', true );
			$data['connector'] = $connector;
			update_post_meta( (int) $b['id'], 'jrnl_booking', $data );
			$b['connector'] = $connector;
		}
		$res = $c->pay( $b, $amount );
		if ( is_wp_error( $res ) ) {
			update_post_meta( (int) $b['id'], 'jrnl_pay_now', array( 'error' => $res->get_error_message(), 'connector' => $connector ) );
			Bookings::log( (int) $b['id'], 'Payment could not start: ' . $res->get_error_message() );
		} else {
			update_post_meta( (int) $b['id'], 'jrnl_pay_now', array_merge( $res, array( 'connector' => $connector, 'amount' => $amount ) ) );
		}
		if ( $is_new ) {
			/**
			 * A booking was made; the payment has been started.
			 *
			 * @param array $b Booking.
			 */
			do_action( 'journeyline_booking_created', Bookings::get( (int) $b['id'] ) );
		}
		if ( ! $is_new && ! is_wp_error( $res ) && ! empty( $res['instructions'] ) ) { // Paying a balance or an instalment by bank transfer: the details, to keep.
			Emails::how_to_pay( Bookings::get( (int) $b['id'] ), (string) $res['instructions'], $amount );
		}
		if ( ! is_wp_error( $res ) && ! empty( $res['redirect'] ) && empty( $res['note'] ) ) {
			$to   = esc_url_raw( (string) $res['redirect'], array( 'https' ) ); // The payment service's own page, over https only.
			$host = (string) wp_parse_url( $to, PHP_URL_HOST );
			if ( '' !== $host ) {
				add_filter( 'allowed_redirect_hosts', static fn( $hosts ) => array_merge( (array) $hosts, array( $host ) ) );
				wp_safe_redirect( $to );
				exit;
			}
		}
		wp_safe_redirect( Bookings::view_url( $b ) );
		exit;
	}

	/**
	 * The block.
	 *
	 * @return string
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- reading which page to show; a form sent with problems is redrawn (it was checked in handle()).
		$ref = isset( $_GET['booking'] ) ? sanitize_text_field( wp_unslash( $_GET['booking'] ) ) : '';
		$dep = isset( $_GET['departure'] ) ? absint( $_GET['departure'] ) : 0;
		if ( isset( $_POST['departure'] ) ) {
			$dep = absint( $_POST['departure'] );
		}
		wp_enqueue_style( 'journeyline-bookings' );
		wp_enqueue_script( 'journeyline-bookings' );
		if ( '' !== $ref ) {
			$b = Bookings::find( $ref, sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) ) );
			if ( ! $b ) {
				return '<div class="jl jlb"><p class="jlb-error">' . esc_html__( 'We couldn\'t find that booking. Please use the link in your booking email.', 'journeyline' ) . '</p></div>';
			}
			$back = sanitize_key( wp_unslash( $_GET['jlb_return'] ?? '' ) );
			$c    = '' !== $back ? Connectors::find( $back ) : null;
			if ( $c ) {
				$c->returned( $b, array_map( 'sanitize_text_field', wp_unslash( $_GET ) ) );
				$b = Bookings::get( (int) $b['id'] );
			}
			return self::view( $b, '' !== $back );
		}
		// phpcs:enable
		if ( $dep ) {
			return self::form( $dep );
		}
		return '<div class="jl jlb"><p>' . esc_html__( 'Choose a date to book:', 'journeyline' ) . '</p>' . Blocks::render( 'departures', array( 'scope' => 'all' ), true ) . '</div>';
	}

	/**
	 * The problem with a field in the form just sent, if any.
	 *
	 * @param string $key Field.
	 * @return string
	 */
	public static function error( $key ) {
		return (string) ( self::$errors[ $key ] ?? '' );
	}

	/**
	 * A field's problem, if any, as a paragraph tied to the field.
	 *
	 * @param string $key Field.
	 * @param string $id  Element ID.
	 * @return string
	 */
	public static function err( $key, $id ) {
		return isset( self::$errors[ $key ] ) ? '<p class="jlb-err" id="' . esc_attr( $id ) . '-e">' . esc_html( self::$errors[ $key ] ) . '</p>' : '';
	}

	/**
	 * Attributes that tie a field to its problem.
	 *
	 * @param string $key Field.
	 * @param string $id  Element ID.
	 * @return string
	 */
	public static function invalid( $key, $id ) {
		return isset( self::$errors[ $key ] ) ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-e"' : '';
	}

	/**
	 * The booking form for one departure.
	 *
	 * @param int $dep Departure ID.
	 * @return string
	 */
	private static function form( $dep ) {
		$trip = \Journeyline\I18n::here( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) );
		if ( ! $trip || ! self::bookable( $dep ) ) {
			return '<div class="jl jlb"><p class="jlb-error">' . esc_html__( 'This date can\'t be booked online. Please ask us about it.', 'journeyline' ) . '</p></div>';
		}
		$st     = Departures::status( $dep );
		$max    = max( 1, min( 12, (int) $st['seats_left'] ) );
		$post   = self::posted(); // Refilling the form after a problem.
		$val    = fn( $k, $d = '' ) => isset( $post[ $k ] ) && is_scalar( $post[ $k ] ) ? (string) $post[ $k ] : $d;
		$guests = max( 1, min( $max, (int) $val( 'guests', '2' ) ) );
		$args   = self::args( $post );
		$quote  = Pricing::quote( $dep, $guests, (int) $val( 'singles', '0' ), (array) ( $post['extras'] ?? array() ), 0, $args );
		if ( is_wp_error( $quote ) && 'jlb_promo' === $quote->get_error_code() ) {
			$quote = Pricing::quote( $dep, $guests, (int) $val( 'singles', '0' ), (array) ( $post['extras'] ?? array() ), 0, array_merge( $args, array( 'code' => '' ) ) );
		}
		$start  = (string) get_post_meta( $dep, 'jrnl_start', true );
		$end    = (string) get_post_meta( $dep, 'jrnl_end', true );
		$terms  = (int) Pricing::get( 'terms_page' );
		$conns  = Connectors::enabled( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) );
		$chosen = $val( 'connector', (string) array_key_first( $conns ) );
		$ctx    = array(
			'departure' => $dep,
			'trip'      => $trip,
			'start'     => $start,
			'guests'    => $guests,
			'max'       => $max,
			'quote'     => $quote,
			'args'      => $args,
			'post'      => $post,
		);
		$o      = '<div class="jl jlb" data-jlb>';
		$o     .= '<header class="jlb-head"><p class="jlb-kicker">' . esc_html( wp_date( 'j F Y', strtotime( $start ) ) . ( $end ? ' ' . __( 'to', 'journeyline' ) . ' ' . wp_date( 'j F Y', strtotime( $end ) ) : '' ) ) . '</p><h2 class="jlb-title"><a href="' . esc_url( get_permalink( $trip ) ) . '">' . esc_html( get_the_title( $trip ) ) . '</a></h2>';
		/* translators: 1: price per person, 2: seats left note */
		$o .= '<p class="jlb-meta">' . esc_html( sprintf( __( '%1$s per person · %2$s', 'journeyline' ), Connectors::money( (float) ( method_exists( '\\Journeyline\\Departures', 'price_of' ) ? Departures::price_of( $dep ) : get_post_meta( $dep, 'jrnl_price', true ) ) ), $st['note'] ) ) . '</p></header>';
		if ( isset( self::$errors['form'] ) ) {
			$o .= '<p class="jlb-error" role="alert">' . esc_html( self::$errors['form'] ) . '</p>';
		} elseif ( self::$errors ) {
			$o .= '<p class="jlb-error" role="alert">' . esc_html__( 'Some details need another look.', 'journeyline' ) . '</p>';
		}
		$o .= '<form class="jlb-form" method="post" action="' . esc_url( add_query_arg( 'departure', $dep, (string) get_permalink() ) ) . '" novalidate>';
		$o .= wp_nonce_field( 'jlb_book', 'jlb_nonce', true, false );
		$o .= '<input type="hidden" name="jlb_action" value="book"><input type="hidden" name="departure" value="' . esc_attr( (string) $dep ) . '"><input type="hidden" name="_t" value="' . esc_attr( (string) time() ) . '"><input type="hidden" name="source" value="" data-jlb-source>';
		$o .= '<p class="jlb-hp" aria-hidden="true"><label>Leave empty<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></p>';

		// Who's going.
		$o .= '<fieldset class="jlb-part"><legend>' . esc_html__( 'Who\'s going', 'journeyline' ) . '</legend>';
		$o .= '<p class="jlb-field"><label for="jlb-guests">' . esc_html__( 'Travellers', 'journeyline' ) . '</label><select id="jlb-guests" name="guests"' . self::invalid( 'guests', 'jlb-guests' ) . '>';
		for ( $i = 1; $i <= $max; $i++ ) {
			$o .= '<option value="' . $i . '"' . selected( $guests, $i, false ) . '>' . $i . '</option>';
		}
		$o .= '</select>' . self::err( 'guests', 'jlb-guests' ) . '</p>';
		$o .= self::part( 'guests', $ctx );
		$o .= '<div class="jlb-field"><p class="jlb-label" id="jlb-names-l">' . esc_html__( 'Travellers\' names (optional)', 'journeyline' ) . '</p><div class="jlb-names" role="group" aria-labelledby="jlb-names-l">';
		$names = (array) ( $post['names'] ?? array() );
		for ( $i = 0; $i < $max; $i++ ) {
			/* translators: %d: traveller number */
			$o .= '<input type="text" name="names[]" value="' . esc_attr( (string) ( $names[ $i ] ?? '' ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Traveller %d', 'journeyline' ), $i + 1 ) ) . '" data-jlb-name="' . ( $i + 1 ) . '"' . ( $i >= $guests ? ' hidden' : '' ) . ' autocomplete="off">';
		}
		$o .= '</div></div></fieldset>';

		$o .= self::part( 'extras', $ctx );
		$o .= self::insurance();

		$o .= self::part( 'promo', $ctx );

		// Price.
		$o .= '<section class="jlb-part jlb-price" aria-labelledby="jlb-price-h"><h3 id="jlb-price-h">' . esc_html__( 'Your price', 'journeyline' ) . '</h3><div class="jlb-sum-box" aria-live="polite">' . ( is_wp_error( $quote ) ? '' : self::summary_html( $quote ) ) . '</div></section>';

		$o .= self::part( 'paying', $ctx );

		// Details and payment.
		$o .= '<fieldset class="jlb-part"><legend>' . esc_html__( 'Your details', 'journeyline' ) . '</legend>';
		foreach ( array( 'name' => array( __( 'Your name', 'journeyline' ), 'text', 'name' ), 'email' => array( __( 'Email', 'journeyline' ), 'email', 'email' ) ) as $k => $f ) {
			$o .= '<p class="jlb-field"><label for="jlb-' . $k . '">' . esc_html( $f[0] ) . '</label><input id="jlb-' . $k . '" name="' . $k . '" type="' . $f[1] . '" autocomplete="' . $f[2] . '" value="' . esc_attr( $val( $k ) ) . '" required aria-required="true"' . self::invalid( $k, 'jlb-' . $k ) . '>' . self::err( $k, 'jlb-' . $k ) . '</p>';
		}
		$o .= '<p class="jlb-field"><label for="jlb-phone">' . esc_html__( 'Phone or WhatsApp (optional)', 'journeyline' ) . '</label>' . \Journeyline\Phone::field( 'phone', 'jlb-phone', $val( 'phone' ), $val( 'phone_cc' ) ) . '</p>';
		$o .= '<p class="jlb-field"><label for="jlb-needs">' . esc_html__( 'Diet, health or anything else we should know (optional)', 'journeyline' ) . '</label><textarea id="jlb-needs" name="needs" rows="3">' . esc_textarea( $val( 'needs' ) ) . '</textarea></p></fieldset>';

		$o .= '<fieldset class="jlb-part"' . self::invalid( 'connector', 'jlb-conn' ) . '><legend>' . esc_html__( 'How would you like to pay?', 'journeyline' ) . '</legend>';
		foreach ( $conns as $id => $c ) {
			$o .= '<p class="jlb-check"><label><input type="radio" name="connector" value="' . esc_attr( $id ) . '"' . checked( $chosen, $id, false ) . '> ' . esc_html( $c->label() ) . '</label></p>';
		}
		$o .= self::err( 'connector', 'jlb-conn' );
		$o .= self::part( 'payment', $ctx );
		$o .= '</fieldset>';
		if ( Pricing::get( 'adult' ) ) {
			$o .= '<p class="jlb-check"><label><input type="checkbox" name="adult" value="1"' . checked( '' !== $val( 'adult' ), true, false ) . self::invalid( 'adult', 'jlb-adult' ) . '> ' . esc_html__( 'I am 18 or over.', 'journeyline' ) . '</label></p>' . self::err( 'adult', 'jlb-adult' );
		}
		if ( $terms ) {
			/* translators: %s: link to the booking terms */
			$o .= '<p class="jlb-check"><label><input type="checkbox" name="terms" value="1"' . checked( '' !== $val( 'terms' ) && ! isset( self::$errors['terms'] ), true, false ) . self::invalid( 'terms', 'jlb-terms' ) . '> ' . sprintf( esc_html__( 'I have read and accept the %s.', 'journeyline' ), '<a href="' . esc_url( get_permalink( $terms ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'booking terms', 'journeyline' ) . '</a>' ) . '</label></p>' . self::err( 'terms', 'jlb-terms' );
		}
		$labels = array( 'deposit' => __( 'Book and pay the deposit', 'journeyline' ), 'hold' => __( 'Book and hold my seats', 'journeyline' ) );
		$o     .= '<p class="jlb-go"><button type="submit" class="wp-element-button jlb-submit" data-deposit="' . esc_attr( $labels['deposit'] ) . '" data-hold="' . esc_attr( $labels['hold'] ) . '">' . esc_html( $args['hold'] ? $labels['hold'] : $labels['deposit'] ) . '</button></p>';
		$o .= '<p class="jlb-hint">' . esc_html__( 'Your seats are held while you pay, and confirmed when your first payment arrives. We email you the details.', 'journeyline' ) . '</p>';
		return $o . '</form></div>';
	}

	/**
	 * A place in the booking form where add-ons add their fields.
	 *
	 * @param string $where guests (after the number of travellers), extras (after the travellers),
	 *                      promo (before the price), paying (after the price), payment (after the
	 *                      ways to pay).
	 * @param array  $ctx   departure, trip, start, guests, max (most travellers), quote, args, post
	 *                      (the form as sent, to fill it in again).
	 * @return string Escaped HTML.
	 */
	private static function part( $where, $ctx ) {
		/**
		 * Add fields to the booking form. Name problems with Form::err() and Form::invalid(); the
		 * fields come back in the journeyline_booking_check filter.
		 *
		 * @param string $html  Escaped HTML.
		 * @param string $where Where in the form.
		 * @param array  $ctx   The form's details.
		 */
		return (string) apply_filters( 'journeyline_booking_form_part', '', $where, $ctx );
	}

	/**
	 * The travel insurance note, if set.
	 *
	 * @return string
	 */
	public static function insurance() {
		$url  = (string) Pricing::get( 'insurance_url' );
		$text = (string) Pricing::get( 'insurance_text' );
		if ( '' === $url && '' === $text ) {
			return '';
		}
		$o = '<aside class="jlb-part jlb-insurance"><p><strong>' . esc_html__( 'Travel insurance', 'journeyline' ) . '</strong></p>';
		if ( '' !== $text ) {
			$o .= wpautop( esc_html( $text ) );
		}
		if ( '' !== $url ) {
			$o .= '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener sponsored">' . esc_html__( 'Get a quote', 'journeyline' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'journeyline' ) . '</span></a></p>';
		}
		return $o . '</aside>';
	}

	/**
	 * The guest's booking page.
	 *
	 * @param array $b        Booking.
	 * @param bool  $returned Just back from a payment service.
	 * @return string
	 */
	private static function view( $b, $returned ) {
		$labels = Bookings::statuses();
		$pay    = (array) get_post_meta( (int) $b['id'], 'jrnl_pay_now', true );
		$o      = '<div class="jl jlb jlb-view">';
		/* translators: %s: reference */
		$gift = 'voucher' === ( $b['kind'] ?? '' );
		$o   .= '<header class="jlb-head"><p class="jlb-kicker">' . esc_html( sprintf( /* translators: %s: booking reference */ __( 'Booking %s', 'journeyline' ), $b['ref'] ) ) . '</p><h2 class="jlb-title">' . esc_html( $gift || '' !== (string) ( $b['title'] ?? '' ) || ! $b['trip'] ? Bookings::trip_name( $b ) : get_the_title( \Journeyline\I18n::here( (int) $b['trip'] ) ) ) . '</h2>';
		$o   .= '<p class="jlb-meta">' . ( $gift ? '' : esc_html( Bookings::date_text( $b ) ) . ' · ' ) . '<span class="jlb-status jlb-status-' . esc_attr( $b['status'] ) . '">' . esc_html( $labels[ $b['status'] ] ?? $b['status'] ) . '</span>';
		if ( ! in_array( $b['status'], array( 'expired' ), true ) ) {
			$o .= ' · <a class="jlb-print" href="' . esc_url( self::print_url( $b ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Print your booking', 'journeyline' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'journeyline' ) . '</span></a>';
		}
		$o   .= '</p></header>';
		if ( $gift && 'paid' === $b['status'] ) {
			$o .= '<p class="jlb-ok" role="status">' . esc_html__( 'Thank you: the voucher is paid, and we have emailed it to you.', 'journeyline' ) . '</p>';
		}
		$held = (int) get_post_meta( (int) $b['id'], 'jrnl_hold_until', true );
		if ( 'pending' === $b['status'] && ! empty( $b['hold'] ) && $b['paid'] + 0.005 < (float) $b['hold'] && $held > time() ) {
			$days = (int) Pricing::get( 'hold_days' );
			/* translators: 1: amount, 2: amount, 3: days */
			$o .= '<p class="jlb-note" role="status">' . esc_html( sprintf( _n( 'To hold your seats, please pay %1$s now. The rest of the deposit, %2$s, is then due within %3$d day.', 'To hold your seats, please pay %1$s now. The rest of the deposit, %2$s, is then due within %3$d days.', $days, 'journeyline' ), Connectors::money( self::due_now( $b ) ), Connectors::money( max( 0, (float) $b['deposit'] - (float) $b['hold'] ) ), $days ) ) . '</p>';
		} elseif ( 'pending' === $b['status'] && $b['paid'] > 0 && $held > time() ) {
			/* translators: 1: date, 2: amount */
			$o .= '<p class="jlb-note" role="status">' . esc_html( sprintf( __( 'Your seats are held until %1$s. Please pay the rest of the deposit, %2$s, by then.', 'journeyline' ), wp_date( 'j F Y', $held ), Connectors::money( self::due_now( $b ) ) ) ) . '</p>';
		}
		if ( $returned && in_array( $b['status'], array( 'deposit', 'paid' ), true ) ) {
			$o .= '<p class="jlb-ok" role="status">' . esc_html__( 'Thank you: your payment is in, and your seats are confirmed.', 'journeyline' ) . '</p>';
		} elseif ( $returned ) {
			$o .= '<p class="jlb-note" role="status">' . esc_html__( 'Thank you. We\'ll confirm your booking as soon as the payment service tells us the payment is through, usually within minutes.', 'journeyline' ) . '</p>';
		}
		if ( ! empty( $pay['error'] ) && 'pending' === $b['status'] ) {
			$o .= '<p class="jlb-error" role="alert">' . esc_html__( 'The payment couldn\'t start. Please try again below, or choose another way to pay.', 'journeyline' ) . '</p>';
		}
		if ( ! empty( $pay['redirect'] ) && 'pending' === $b['status'] && ! $returned ) {
			$o .= '<section class="jlb-part jlb-howto"><h3>' . esc_html__( 'How to pay', 'journeyline' ) . '</h3>' . ( ! empty( $pay['note'] ) ? wpautop( esc_html( (string) $pay['note'] ) ) : '' );
			/* translators: %s: amount */
			$o .= '<p><a class="wp-element-button jlb-submit" href="' . esc_url( (string) $pay['redirect'] ) . '">' . esc_html( sprintf( __( 'Go to the payment page to pay %s', 'journeyline' ), Connectors::money( (float) ( $pay['amount'] ?? 0 ) ) ) ) . '</a></p></section>';
		}
		if ( ! empty( $pay['instructions'] ) && in_array( $b['status'], array( 'pending', 'deposit' ), true ) ) {
			$o .= '<section class="jlb-part jlb-howto"><h3>' . esc_html__( 'How to pay', 'journeyline' ) . '</h3>' . wpautop( esc_html( (string) $pay['instructions'] ) ) . '</section>';
		}
		$o .= '<section class="jlb-part"><h3>' . esc_html__( 'Your booking', 'journeyline' ) . '</h3>' . self::summary_html( $b );
		$o .= '<p>' . esc_html( implode( ' · ', array_filter( array( $b['name'], $b['email'], implode( ', ', (array) $b['names'] ) ) ) ) ) . '</p>';
		if ( ! $gift && in_array( $b['status'], array( 'pending', 'deposit' ), true ) ) {
			$o .= self::insurance();
		}
		if ( $b['payments'] ) {
			$o .= '<table class="jlb-sum"><caption>' . esc_html__( 'Payments', 'journeyline' ) . '</caption><tbody>';
			foreach ( $b['payments'] as $p ) {
				$o .= '<tr><th scope="row">' . esc_html( wp_date( 'j M Y', (int) $p['at'] ) . ( 'refund' === $p['kind'] ? ' · ' . __( 'Refund', 'journeyline' ) : '' ) ) . '</th><td>' . esc_html( Connectors::money( 'refund' === $p['kind'] ? -$p['amount'] : $p['amount'] ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		$o .= '</section>';
		$now = self::due_now( $b );
		$ways = self::ways( $b );
		if ( $now > 0 && $ways ) {
			$o .= '<form class="jlb-part jlb-form" method="post" action="' . esc_url( remove_query_arg( array( 'jlb_return', 'session_id', 'token', 'PayerID' ) ) ) . '">';
			$o .= wp_nonce_field( 'jlb_pay', 'jlb_nonce', true, false ) . '<input type="hidden" name="jlb_action" value="pay"><input type="hidden" name="booking" value="' . esc_attr( $b['ref'] ) . '"><input type="hidden" name="key" value="' . esc_attr( $b['key'] ) . '">';
			/* translators: %s: amount */
			$o .= '<fieldset><legend>' . esc_html( sprintf( __( 'Pay %s now', 'journeyline' ), Connectors::money( $now ) ) ) . '</legend>';
			foreach ( $ways as $id => $c ) {
				$o .= '<p class="jlb-check"><label><input type="radio" name="connector" value="' . esc_attr( $id ) . '"' . checked( (string) $b['connector'], $id, false ) . '> ' . esc_html( $c->label() ) . '</label></p>';
			}
			$o .= '</fieldset><p class="jlb-go"><button type="submit" class="wp-element-button jlb-submit">' . esc_html__( 'Continue to pay', 'journeyline' ) . '</button></p></form>';
		}
		/**
		 * Add to the guest's booking page (traveller details add their form here).
		 *
		 * @param string $o The page so far (escaped HTML).
		 * @param array  $b Booking.
		 */
		$o = (string) apply_filters( 'journeyline_booking_view', $o, $b );
		return wp_kses( $o . '</div>', \Journeyline\Blocks::allowed_html() ); // Add-ons add to the page: keep only allowed HTML.
	}
}
