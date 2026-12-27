<?php
/**
 * Setup check: what would stop a guest booking or paying, on one screen (Journeyline, then
 * Settings, then Setup check) and in WordPress's Site Health, each with a link to the fix. Also the
 * reason a date can't be booked online, for the team only: on the date, on its trip, and beside the
 * date on the site when a team member is signed in.
 *
 * @package Journeyline
 */

namespace Journeyline\Bookings;

use Journeyline\Content_Types;
use Journeyline\Departures;
use Journeyline\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Setup.
 */
final class Setup {

	const PAGE = 'journeyline-setup';

	/**
	 * When Stripe last sent a payment message the site could trust.
	 */
	const STRIPE_SEEN = 'journeyline_stripe_webhook_at';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_filter( 'journeyline_settings_tabs', array( __CLASS__, 'tab' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'site_health' ) );
		add_filter( 'journeyline_overview_cards', array( __CLASS__, 'card' ) );
		add_action( 'journeyline_departure_after_action', array( __CLASS__, 'team_note' ), 20, 3 );
		add_action( 'add_meta_boxes_' . Content_Types::TRIP, array( __CLASS__, 'trip_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'departure_style' ) );
	}

	/**
	 * The screen.
	 */
	public static function menu() {
		$hook = add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Setup check', 'journeyline' ), __( 'Setup check', 'journeyline' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		add_action( 'admin_print_styles-' . $hook, array( __CLASS__, 'style' ) );
	}

	/**
	 * The admin styles, on this screen and on a date's screen.
	 */
	public static function style() {
		wp_enqueue_style( 'journeyline-admin', \Journeyline\URL . 'assets/admin.css', array(), \Journeyline\VERSION );
	}

	/**
	 * On a date's screen.
	 *
	 * @param string $hook Admin page.
	 */
	public static function departure_style( $hook ) {
		$screen = get_current_screen();
		if ( $screen && Content_Types::DEPARTURE === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			self::style();
		}
	}

	/**
	 * A tab on Journeyline, then Settings, after Bookings.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$out = array();
		foreach ( $tabs as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'journeyline-booking-settings' === $k ) {
				$out[ self::PAGE ] = __( 'Setup check', 'journeyline' );
			}
		}
		return isset( $out[ self::PAGE ] ) ? $out : $out + array( self::PAGE => __( 'Setup check', 'journeyline' ) );
	}

	/**
	 * Addresses of the screens with the fixes.
	 *
	 * @param string $what settings, booking, departures.
	 * @return string
	 */
	private static function url( $what ) {
		$trips = 'edit.php?post_type=' . Content_Types::TRIP;
		$map   = array(
			'settings'   => $trips . '&page=journeyline-settings',
			'booking'    => $trips . '&page=' . Admin::PAGE,
			'departures' => 'edit.php?post_type=' . Content_Types::DEPARTURE,
		);
		return admin_url( $map[ $what ] ?? $map['booking'] );
	}

	/**
	 * Is the page there, published, and with the given block?
	 *
	 * @param int    $id    Page.
	 * @param string $block Block name, or '' to skip that part.
	 * @return string '' when fine; else missing, unpublished or no-block.
	 */
	private static function page_problem( $id, $block = '' ) {
		$p = $id ? get_post( $id ) : null;
		if ( ! $p || 'trash' === $p->post_status ) {
			return 'missing';
		}
		if ( 'publish' !== $p->post_status ) {
			return 'unpublished';
		}
		if ( $block && ! has_block( $block, $p ) && false === strpos( (string) $p->post_content, '[journeyline_booking' ) ) {
			return 'no-block';
		}
		return '';
	}

	/**
	 * Everything checked. Each: key, level (bad: stops bookings or payments; warn: worth a look;
	 * good), title, text, fix (address), fix_label.
	 *
	 * @return array
	 */
	public static function checks() {
		$s   = Pricing::get();
		$out = array();
		$add = static function ( $key, $level, $title, $text = '', $fix = '', $fix_label = '' ) use ( &$out ) {
			$out[] = compact( 'key', 'level', 'title', 'text', 'fix', 'fix_label' );
		};
		$settings = __( 'Open the booking settings', 'journeyline' );

		// Online booking.
		if ( empty( $s['enabled'] ) ) {
			$add( 'enabled', 'bad', __( 'Online booking is switched off', 'journeyline' ), __( 'No date shows a booking button. Guests can still send enquiries.', 'journeyline' ), self::url( 'booking' ), $settings );
		} else {
			$add( 'enabled', 'good', __( 'Online booking is switched on', 'journeyline' ) );
		}

		// The booking page.
		$why = self::page_problem( (int) $s['page'], 'journeyline/booking-form' );
		$map = array(
			'missing'     => array( __( 'There is no booking page', 'journeyline' ), __( 'Guests book on a page with the Booking form block. Without one, no date shows a booking button.', 'journeyline' ) ),
			'unpublished' => array( __( 'The booking page isn\'t published', 'journeyline' ), __( 'Guests who press the booking button would find nothing there. Publish it, or choose another page.', 'journeyline' ) ),
			'no-block'    => array( __( 'The booking page has no Booking form block', 'journeyline' ), __( 'Guests would arrive at a page with no form. Add the Booking form block to it.', 'journeyline' ) ),
		);
		if ( $why ) {
			$fix = 'no-block' === $why || 'unpublished' === $why ? (string) get_edit_post_link( (int) $s['page'], 'url' ) : self::url( 'booking' );
			$add( 'page', 'bad', $map[ $why ][0], $map[ $why ][1], $fix, 'missing' === $why ? $settings : __( 'Edit the page', 'journeyline' ) );
		} else {
			/* translators: %s: page title */
			$add( 'page', 'good', sprintf( __( 'The booking page is ready: %s', 'journeyline' ), get_the_title( (int) $s['page'] ) ) );
		}

		// Ways to pay.
		$ready = Connectors::enabled();
		$all   = Connectors::all();
		if ( ! $ready ) {
			$add( 'pay', 'bad', __( 'Guests have no way to pay', 'journeyline' ), __( 'Tick at least one payment service and fill in its details, such as your bank details for bank transfer.', 'journeyline' ), self::url( 'booking' ), $settings );
		} else {
			/* translators: %s: payment services, such as Stripe, Bank transfer */
			$add( 'pay', 'good', sprintf( __( 'Guests can pay by: %s', 'journeyline' ), implode( ', ', array_map( static fn( $c ) => $c->name(), $ready ) ) ) );
		}
		foreach ( (array) $s['connectors'] as $id ) {
			if ( isset( $all[ $id ] ) && ! isset( $ready[ $id ] ) ) {
				$c   = $all[ $id ];
				$why = method_exists( $c, 'problem' ) ? (string) $c->problem() : '';
				if ( '' === $why && 'paypal' === $id && '' !== (string) $c->get( 'client' ) && '' !== (string) $c->get( 'secret' ) ) {
					/* translators: %s: currency code */
					$why = sprintf( __( 'PayPal doesn\'t take payments in %s, your site\'s currency.', 'journeyline' ), (string) \Journeyline\Settings::get( 'currency' ) );
				}
				/* translators: %s: payment service */
				$add( 'pay-' . $id, 'warn', sprintf( __( '%s is ticked but not offered to guests', 'journeyline' ), $c->name() ), '' !== $why ? $why : __( 'Its details aren\'t filled in yet.', 'journeyline' ), self::url( 'booking' ), $settings );
			}
		}
		if ( isset( $ready['stripe'] ) ) {
			$stripe = $all['stripe'];
			if ( 0 === strpos( (string) $stripe->get( 'secret' ), 'sk_test_' ) || 0 === strpos( (string) $stripe->get( 'secret' ), 'rk_test_' ) ) {
				$add( 'stripe-test', 'warn', __( 'Stripe is in test mode', 'journeyline' ), __( 'Its secret key starts with sk_test_, so no real money is taken. Paste your live key when you are ready.', 'journeyline' ), self::url( 'booking' ), $settings );
			}
			$seen = (int) get_option( self::STRIPE_SEEN, 0 );
			if ( '' === (string) $stripe->get( 'whsec' ) ) {
				$add( 'stripe-hook', 'warn', __( 'Stripe can\'t tell your site about payments', 'journeyline' ), __( 'Without the webhook signing secret, a guest who pays and closes the window before coming back stays "pending". Add the webhook in Stripe and paste its signing secret.', 'journeyline' ), self::url( 'booking' ), $settings );
			} elseif ( ! $seen ) {
				$add( 'stripe-hook', 'warn', __( 'Your site hasn\'t heard from Stripe yet', 'journeyline' ), __( 'Normal until the first card payment. If a guest has paid by card and their booking still says pending, check the webhook address and the two events in Stripe, and that the signing secret is the one for that webhook.', 'journeyline' ), self::url( 'booking' ), $settings );
			} else {
				/* translators: %s: date and time */
				$add( 'stripe-hook', 'good', sprintf( __( 'Stripe last told your site about a payment on %s', 'journeyline' ), wp_date( 'j M Y, H:i', $seen ) ) );
			}
		}
		if ( isset( $ready['paypal'] ) && $all['paypal']->get( 'sandbox' ) ) {
			$add( 'paypal-test', 'warn', __( 'PayPal is in sandbox (test) mode', 'journeyline' ), __( 'No real money is taken. Untick Sandbox and use your live Client ID and Secret when you are ready.', 'journeyline' ), self::url( 'booking' ), $settings );
		}

		// Booking terms.
		$terms = (int) $s['terms_page'];
		$why   = $terms ? self::page_problem( $terms ) : 'none';
		if ( 'none' === $why ) {
			$add( 'terms', 'warn', __( 'There is no booking terms page', 'journeyline' ), __( 'Guests book without accepting your terms, and bookings keep no record of them. Choose your terms page in the booking settings.', 'journeyline' ), self::url( 'booking' ), $settings );
		} elseif ( $why ) {
			$add( 'terms', 'bad', __( 'The booking terms page isn\'t published', 'journeyline' ), __( 'Guests are asked to accept terms they can\'t open.', 'journeyline' ), (string) get_edit_post_link( $terms, 'url' ), __( 'Edit the page', 'journeyline' ) );
		} else {
			$add( 'terms', 'good', __( 'Guests accept your booking terms when they book', 'journeyline' ) );
		}

		// Dates on sale without a price.
		$free = array();
		foreach ( Departures::upcoming() as $d ) {
			$st = Departures::status( $d );
			if ( ! empty( $st['bookable'] ) && Departures::price_of( $d ) <= 0 && ! Departures::on_request( (int) get_post_meta( $d, 'jrnl_trip_id', true ) ) ) {
				$free[] = $d;
			}
		}
		if ( $free ) {
			$names = array_unique( array_map( static fn( $d ) => get_the_title( (int) get_post_meta( $d, 'jrnl_trip_id', true ) ), $free ) );
			/* translators: %d: number of dates */
			$add( 'price', 'warn', sprintf( _n( '%d date on sale has no price', '%d dates on sale have no price', count( $free ), 'journeyline' ), count( $free ) ), sprintf( /* translators: %s: trip names */ __( 'They can\'t be booked online until they have one: %s. Give each date its price, or mark the trip "Price on request".', 'journeyline' ), implode( ', ', array_slice( $names, 0, 5 ) ) . ( count( $names ) > 5 ? '…' : '' ) ), (string) get_edit_post_link( $free[0], 'url' ), __( 'Open the first one', 'journeyline' ) );
		} else {
			$add( 'price', 'good', __( 'Every date on sale has a price', 'journeyline' ) );
		}

		// Scheduled tasks.
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$next = wp_next_scheduled( 'journeyline_bookings_daily' );
			if ( ! $next || $next < time() - DAY_IN_SECONDS ) {
				$add( 'cron', 'warn', __( 'Daily tasks may not be running', 'journeyline' ), __( 'WordPress\'s scheduled tasks are switched off on this site and the daily booking tasks are late, so unpaid bookings may keep their seats and reminders may not go. Ask your host to run WordPress\'s scheduled tasks (cron).', 'journeyline' ) );
			}
		}

		/**
		 * Add to the setup check. Each: key, level (bad, warn or good), title, text, fix (address), fix_label.
		 *
		 * @param array $out Checks.
		 */
		return array_values( array_filter( (array) apply_filters( 'journeyline_setup_checks', $out ), 'is_array' ) );
	}

	/**
	 * How many need attention: bad, warn.
	 *
	 * @param array $checks From checks().
	 * @return int[]
	 */
	private static function count( $checks ) {
		$levels = array_column( $checks, 'level' );
		return array( count( array_keys( $levels, 'bad', true ) ), count( array_keys( $levels, 'warn', true ) ) );
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$checks       = self::checks();
		list( $b, $w ) = self::count( $checks );
		echo '<div class="wrap jl-setup"><h1>' . esc_html__( 'Setup check', 'journeyline' ) . '</h1>';
		echo '<p>' . esc_html__( 'What would stop a guest booking or paying, checked each time you open this page. Each line links to where you fix it.', 'journeyline' ) . '</p>';
		if ( $b ) {
			/* translators: %d: number of problems */
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( _n( '%d thing stops guests booking or paying.', '%d things stop guests booking or paying.', $b, 'journeyline' ), $b ) ) . '</p></div>';
		} elseif ( $w ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Guests can book and pay. A few things are worth a look.', 'journeyline' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'All set: guests can book and pay.', 'journeyline' ) . '</p></div>';
		}
		$labels = array(
			'bad'  => __( 'Needs fixing', 'journeyline' ),
			'warn' => __( 'Worth a look', 'journeyline' ),
			'good' => __( 'Fine', 'journeyline' ),
		);
		usort( $checks, static fn( $x, $y ) => array_search( $x['level'], array( 'bad', 'warn', 'good' ), true ) <=> array_search( $y['level'], array( 'bad', 'warn', 'good' ), true ) );
		echo '<ul class="jl-checks">';
		foreach ( $checks as $c ) {
			$level = isset( $labels[ $c['level'] ] ) ? $c['level'] : 'warn';
			echo '<li class="jl-check is-' . esc_attr( $level ) . '"><span class="jl-check-level">' . esc_html( $labels[ $level ] ) . '</span><div><strong>' . esc_html( (string) $c['title'] ) . '</strong>';
			if ( '' !== (string) $c['text'] ) {
				echo '<p>' . esc_html( (string) $c['text'] ) . '</p>';
			}
			if ( '' !== (string) $c['fix'] ) {
				echo '<p><a href="' . esc_url( (string) $c['fix'] ) . '">' . esc_html( '' !== (string) $c['fix_label'] ? (string) $c['fix_label'] : __( 'Fix this', 'journeyline' ) ) . '</a></p>';
			}
			echo '</div></li>';
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'The same check is in Tools, then Site Health. Things it can\'t see from here: whether emails arrive (send yourself a test booking), and whether your payment service has approved your account.', 'journeyline' ) . '</p></div>';
	}

	/**
	 * In Tools, then Site Health.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function site_health( $tests ) {
		$tests['direct']['journeyline_setup'] = array(
			'label' => __( 'Journeyline bookings and payments', 'journeyline' ),
			'test'  => array( __CLASS__, 'health_result' ),
		);
		return $tests;
	}

	/**
	 * The Site Health result.
	 *
	 * @return array
	 */
	public static function health_result() {
		$checks        = self::checks();
		list( $b, $w ) = self::count( $checks );
		$list          = '';
		foreach ( $checks as $c ) {
			if ( 'good' !== $c['level'] ) {
				$list .= '<li>' . esc_html( $c['title'] ) . ( '' !== (string) $c['text'] ? ': ' . esc_html( $c['text'] ) : '' ) . '</li>';
			}
		}
		return array(
			'label'       => $b ? __( 'Something stops guests booking or paying', 'journeyline' ) : ( $w ? __( 'Journeyline bookings work, with a few things worth a look', 'journeyline' ) : __( 'Guests can book and pay', 'journeyline' ) ),
			'status'      => $b ? 'critical' : ( $w ? 'recommended' : 'good' ),
			'badge'       => array( 'label' => 'Journeyline', 'color' => $b ? 'red' : 'blue' ),
			'description' => '<p>' . esc_html__( 'Journeyline checks what would stop a guest booking a date or paying for it.', 'journeyline' ) . '</p>' . ( $list ? '<ul>' . $list . '</ul>' : '' ),
			'actions'     => '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ) ) . '">' . esc_html__( 'Open the Setup check', 'journeyline' ) . '</a></p>',
			'test'        => 'journeyline_setup',
		);
	}

	/**
	 * A card on the Overview while something stops bookings.
	 *
	 * @param array $cards Cards.
	 * @return array
	 */
	public static function card( $cards ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $cards;
		}
		list( $b ) = self::count( self::checks() );
		if ( $b ) {
			$cards[] = array( $b, _n( 'Setup problem stopping bookings', 'Setup problems stopping bookings', $b, 'journeyline' ), admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ), true );
		}
		return $cards;
	}

	/**
	 * Why guests can't book a date online, or '' when they can.
	 *
	 * @param int $dep Departure.
	 * @return string
	 */
	public static function why_not( $dep ) {
		$dep = (int) $dep;
		if ( Content_Types::DEPARTURE !== get_post_type( $dep ) ) {
			return '';
		}
		if ( 'publish' !== get_post_status( $dep ) ) {
			return __( 'This date isn\'t published.', 'journeyline' );
		}
		if ( ! is_post_publicly_viewable( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) ) ) {
			return __( 'Its trip isn\'t published.', 'journeyline' );
		}
		$start = (string) get_post_meta( $dep, 'jrnl_start', true );
		if ( '' === $start ) {
			return __( 'This date has no first day.', 'journeyline' );
		}
		if ( $start < Departures::today() ) {
			return __( 'This date has already started.', 'journeyline' );
		}
		$st = Departures::status( $dep );
		if ( 'cancelled' === $st['key'] ) {
			return __( 'This date is marked Cancelled.', 'journeyline' );
		}
		if ( 'sold-out' === $st['key'] ) {
			$total = (int) get_post_meta( $dep, 'jrnl_seats_total', true );
			$total = $total ? $total : (int) \Journeyline\Settings::get( 'max_group' );
			$held  = max( 0, (int) apply_filters( 'journeyline_seats_held', 0, $dep ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Journeyline's own hook, documented in Departures::status().
			return $held
				/* translators: 1: seats in total, 2: seats booked, 3: seats held */
				? sprintf( __( 'It is full: %1$d seats in total, %2$d booked, and %3$d held for guests who are paying now. Held seats come back if they don\'t pay in time.', 'journeyline' ), $total, (int) get_post_meta( $dep, 'jrnl_seats_booked', true ), $held )
				/* translators: 1: seats in total, 2: seats booked */
				: sprintf( __( 'It is full: %1$d seats in total, %2$d booked. To sell more, raise "Seats in total".', 'journeyline' ), $total, (int) get_post_meta( $dep, 'jrnl_seats_booked', true ) );
		}
		if ( 'closed' === $st['key'] ) {
			return get_post_meta( $dep, 'jrnl_closed', true )
				? __( '"Close booking now" is ticked on this date.', 'journeyline' )
				/* translators: %s: date */
				: sprintf( __( 'Its book-by date, %s, has passed.', 'journeyline' ), wp_date( 'j F Y', strtotime( (string) get_post_meta( $dep, 'jrnl_book_by', true ) ) ) );
		}
		if ( ! Pricing::get( 'enabled' ) ) {
			return __( 'Online booking is switched off in the booking settings.', 'journeyline' );
		}
		if ( Departures::price_of( $dep ) <= 0 ) {
			return Departures::on_request( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) )
				? __( 'Its trip is marked "Price on request", so guests ask instead of booking.', 'journeyline' )
				: __( 'This date has no price.', 'journeyline' );
		}
		if ( ! Connectors::enabled() ) {
			return __( 'No way to pay is ready in the booking settings.', 'journeyline' );
		}
		if ( ! Connectors::enabled( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) ) ) {
			return __( 'None of the ways to pay chosen for its trip is ready. Choose others on the trip, or fill in their details in the booking settings.', 'journeyline' );
		}
		$page = self::page_problem( (int) Pricing::get( 'page' ), 'journeyline/booking-form' );
		if ( $page ) {
			return 'missing' === $page ? __( 'No booking page is chosen in the booking settings.', 'journeyline' ) : ( 'unpublished' === $page ? __( 'The booking page isn\'t published.', 'journeyline' ) : __( 'The booking page has no Booking form block.', 'journeyline' ) );
		}
		/**
		 * Another reason a date can't be booked online, for the team (an add-on's own rule).
		 *
		 * @param string $why '' when it can be booked.
		 * @param int    $dep Departure.
		 */
		return (string) apply_filters( 'journeyline_booking_why_not', '', $dep );
	}

	/**
	 * On the site, beside a date that says it is open but has no booking button: why, for a signed-in team member only.
	 *
	 * @param int   $dep  Departure.
	 * @param int   $trip Trip.
	 * @param array $st   Status.
	 */
	public static function team_note( $dep, $trip, $st ) {
		if ( empty( $st['bookable'] ) || ! is_user_logged_in() || ! current_user_can( Plugin::CAP ) || Form::bookable( $dep ) ) {
			return;
		}
		$why = self::why_not( $dep );
		if ( '' !== $why ) {
			echo '<p class="jl-team-note"><strong>' . esc_html__( 'Only your team sees this:', 'journeyline' ) . '</strong> ' . esc_html__( 'no booking button, because', 'journeyline' ) . ' ' . esc_html( lcfirst( $why ) ) . ( current_user_can( 'manage_options' ) ? ' <a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ) ) . '">' . esc_html__( 'Setup check', 'journeyline' ) . '</a>' : '' ) . '</p>';
		}
	}

	/**
	 * The line for a date's own screen.
	 *
	 * @param int $dep Departure.
	 * @return string HTML.
	 */
	public static function departure_line( $dep ) {
		$why = Form::bookable( $dep ) ? '' : self::why_not( $dep );
		if ( '' === $why && ! Form::bookable( $dep ) ) {
			$why = __( 'Save it to check again.', 'journeyline' );
		}
		return '' === $why
			? '<p class="jl-why is-ok">' . esc_html__( 'Guests can book this date online.', 'journeyline' ) . '</p>'
			: '<p class="jl-why"><strong>' . esc_html__( 'Why guests can\'t book this online:', 'journeyline' ) . '</strong> ' . esc_html( $why ) . '</p>';
	}

	/**
	 * On the trip's screen: its upcoming dates, and why any can't be booked.
	 */
	public static function trip_box() {
		add_meta_box( 'jl-trip-booking', __( 'Booking online', 'journeyline' ), array( __CLASS__, 'render_trip' ), Content_Types::TRIP, 'side', 'default' );
	}

	/**
	 * Draw it.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render_trip( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the trip, then add its dates under Departures.', 'journeyline' ) . '</p>';
			return;
		}
		$deps = Departures::upcoming( array( 'trip' => $post->ID ) );
		if ( ! $deps ) {
			echo '<p>' . esc_html__( 'No upcoming dates, so there is nothing to book.', 'journeyline' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . Content_Types::DEPARTURE ) ) . '">' . esc_html__( 'Add a date', 'journeyline' ) . '</a></p>';
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			echo '<p><strong>' . esc_html__( 'This trip isn\'t published, so guests can\'t see it or its dates.', 'journeyline' ) . '</strong></p>';
		}
		$yes = array_filter( $deps, array( Form::class, 'bookable' ) );
		/* translators: 1: dates that can be booked, 2: upcoming dates */
		echo '<p>' . esc_html( sprintf( _n( '%1$d of %2$d upcoming date can be booked online.', '%1$d of %2$d upcoming dates can be booked online.', count( $deps ), 'journeyline' ), count( $yes ), count( $deps ) ) ) . '</p>';
		$no = array_slice( array_diff( $deps, $yes ), 0, 8 );
		if ( $no ) {
			echo '<ul class="jl-why-list">';
			foreach ( $no as $d ) {
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $d ) ) . '">' . esc_html( wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ) ) . '</a>: ' . esc_html( self::why_not( $d ) ) . '</li>';
			}
			echo '</ul>';
		}
	}
}
