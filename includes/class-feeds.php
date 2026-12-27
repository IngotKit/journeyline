<?php
/**
 * Feeds.
 *
 * Calendar feed: every departure as an all-day event, for the team's Google Calendar, Outlook or
 * Apple Calendar. Its address carries a secret key, shown under Journeyline, then Settings; making a new
 * address stops the old one.
 *
 * Trips feed: the public trips and dates as JSON or CSV, for partners, agents and AI tools, at
 * /wp-json/journeyline/v1/trips (add ?format=csv for a spreadsheet). Only what the trip pages
 * already show. On unless switched off in Settings.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Feeds.
 */
final class Feeds {

	const KEY = 'journeyline_calendar_key';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'calendar' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'journeyline_settings_after', array( __CLASS__, 'settings_box' ) );
		add_action( 'admin_post_journeyline_calendar_key', array( __CLASS__, 'new_key' ) );
	}

	/**
	 * The calendar feed's secret key, made the first time it is needed.
	 *
	 * @return string
	 */
	private static function key() {
		$key = (string) get_option( self::KEY, '' );
		if ( '' === $key ) {
			$key = wp_generate_password( 32, false );
			update_option( self::KEY, $key, false );
		}
		return $key;
	}

	/**
	 * The calendar feed's address.
	 *
	 * @return string
	 */
	public static function calendar_url() {
		return add_query_arg( array( 'journeyline_calendar' => self::key() ), home_url( '/' ) );
	}

	/**
	 * Text for one line of an iCalendar file: escaped, and folded at 75 bytes.
	 *
	 * @param string $name  Property.
	 * @param string $value Value.
	 * @param bool   $raw   Leave the value as it is (dates).
	 * @return string
	 */
	private static function line( $name, $value, $raw = false ) {
		if ( ! $raw ) {
			$value = str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n' ), $value );
		}
		$line = $name . ':' . $value;
		$out  = '';
		while ( strlen( $line ) > 75 ) {
			$cut  = 75;
			while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) { // Don't split a character.
				--$cut;
			}
			$out .= substr( $line, 0, $cut ) . "\r\n ";
			$line = substr( $line, $cut );
		}
		return $out . $line . "\r\n";
	}

	/**
	 * Serve the calendar feed.
	 */
	public static function calendar() {
		if ( ! isset( $_GET['journeyline_calendar'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a secret key, checked below.
			return;
		}
		$given = sanitize_text_field( wp_unslash( $_GET['journeyline_calendar'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $given || ! hash_equals( self::key(), $given ) ) {
			status_header( 404 );
			exit;
		}
		$from = gmdate( 'Y-m-d', strtotime( '-90 days' ) ); // Recent trips stay visible for a while.
		$ids  = get_posts(
			array(
				'post_type'      => Content_Types::DEPARTURE,
				'post_status'    => 'publish',
				'posts_per_page' => 1000,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => 'jrnl_start', 'value' => $from, 'compare' => '>=', 'type' => 'DATE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- departures are few.
			)
		);
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//IngotKit//Journeyline//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n";
		/* translators: %s: site name */
		$out .= self::line( 'X-WR-CALNAME', sprintf( __( '%s departures', 'journeyline' ), $site ) );
		$out .= "X-PUBLISHED-TTL:PT1H\r\nREFRESH-INTERVAL;VALUE=DURATION:PT1H\r\n";
		foreach ( $ids as $id ) {
			$start = (string) get_post_meta( $id, 'jrnl_start', true );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
				continue;
			}
			$end   = (string) get_post_meta( $id, 'jrnl_end', true );
			$end   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) && $end >= $start ? $end : $start;
			$trip  = (int) get_post_meta( $id, 'jrnl_trip_id', true );
			$st    = Departures::status( $id );
			$total = (int) get_post_meta( $id, 'jrnl_seats_total', true );
			$total = $total ? $total : (int) Settings::get( 'max_group' );
			$booked = (int) get_post_meta( $id, 'jrnl_seats_booked', true );
			/* translators: 1: trip, 2: status, 3: seats booked, 4: seats in all */
			$summary = sprintf( __( '%1$s (%2$s, %3$d of %4$d booked)', 'journeyline' ), Seo::plain( get_post_field( 'post_title', $trip ) ), $st['label'], $booked, $total );
			$notes   = array();
			$by      = (string) get_post_meta( $id, 'jrnl_book_by', true );
			if ( $by ) {
				/* translators: %s: date */
				$notes[] = sprintf( __( 'Book by %s', 'journeyline' ), wp_date( 'j F Y', strtotime( $by ) ) );
			}
			$notes[] = admin_url( 'post.php?post=' . $id . '&action=edit' );
			$out    .= "BEGIN:VEVENT\r\n";
			$out    .= self::line( 'UID', 'departure-' . $id . '@' . $host );
			$out    .= self::line( 'DTSTAMP', gmdate( 'Ymd\THis\Z', (int) get_post_modified_time( 'U', true, $id ) ), true );
			$out    .= self::line( 'DTSTART;VALUE=DATE', str_replace( '-', '', $start ), true );
			$out    .= self::line( 'DTEND;VALUE=DATE', gmdate( 'Ymd', strtotime( $end . ' +1 day' ) ), true );
			$out    .= self::line( 'SUMMARY', $summary );
			$out    .= self::line( 'DESCRIPTION', implode( "\n", $notes ) );
			$out    .= self::line( 'URL', get_permalink( $trip ), true );
			$out    .= self::line( 'STATUS', 'cancelled' === $st['key'] ? 'CANCELLED' : 'CONFIRMED', true );
			$out    .= "TRANSP:TRANSPARENT\r\nEND:VEVENT\r\n";
		}
		foreach ( self::booking_events( $from ) as $e ) {
			$out .= "BEGIN:VEVENT\r\n";
			$out .= self::line( 'UID', $e['uid'] . '@' . $host );
			$out .= self::line( 'DTSTAMP', gmdate( 'Ymd\THis\Z', (int) $e['changed'] ), true );
			$out .= self::line( 'DTSTART;VALUE=DATE', str_replace( '-', '', $e['start'] ), true );
			$out .= self::line( 'DTEND;VALUE=DATE', gmdate( 'Ymd', strtotime( $e['end'] . ' +1 day' ) ), true );
			$out .= self::line( 'SUMMARY', $e['summary'] );
			$out .= self::line( 'DESCRIPTION', $e['notes'] );
			$out .= self::line( 'STATUS', $e['sure'] ? 'CONFIRMED' : 'TENTATIVE', true );
			$out .= "TRANSP:TRANSPARENT\r\nEND:VEVENT\r\n";
		}
		$out .= "END:VCALENDAR\r\n";
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="departures.ics"' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an iCalendar file, not HTML; every text value is escaped for iCalendar above.
		exit;
	}

	/**
	 * Bookings for the calendar: one event each, on the trip's dates, with who booked and how many.
	 * Off until switched on, as it puts guests' names in the calendar.
	 *
	 * @param string $from Earliest first day (Y-m-d).
	 * @return array Events: uid, start, end, summary, notes, changed, sure.
	 */
	private static function booking_events( $from ) {
		if ( ! Settings::get( 'calendar_bookings' ) || ! class_exists( Bookings\Bookings::class ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => Bookings\Bookings::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 2000,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => 'jrnl_status', 'value' => array( 'pending', 'deposit', 'paid' ), 'compare' => 'IN' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- calendars ask about once an hour.
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$b     = Bookings\Bookings::get( $id );
			$start = (string) ( $b['start'] ?? '' );
			if ( ! $b || 'voucher' === ( $b['kind'] ?? '' ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || $start < $from ) {
				continue;
			}
			if ( 'pending' === $b['status'] && (int) get_post_meta( $id, 'jrnl_hold_until', true ) < time() ) { // Its seats have been let go.
				continue;
			}
			$end = (string) get_post_meta( (int) ( $b['departure'] ?? 0 ), 'jrnl_end', true );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) { // A private trip has no date of its own: use the trip's length.
				$days = max( 1, (int) get_post_meta( (int) ( $b['trip'] ?? 0 ), 'jrnl_days', true ) );
				$end  = gmdate( 'Y-m-d', strtotime( $start . ' +' . ( $days - 1 ) . ' days' ) );
			}
			$guests = (int) ( $b['guests'] ?? 1 );
			$out[]  = array(
				'uid'     => 'booking-' . $id,
				'start'   => $start,
				'end'     => max( $start, $end ),
				/* translators: 1: guest, 2: number of travellers, 3: trip */
				'summary' => sprintf( _n( '%1$s, %2$d traveller: %3$s', '%1$s, %2$d travellers: %3$s', $guests, 'journeyline' ), (string) $b['name'], $guests, Bookings\Bookings::trip_name( $b ) ),
				'notes'   => (string) $b['ref'] . ' · ' . ( Bookings\Bookings::statuses()[ $b['status'] ] ?? '' ) . "\n" . admin_url( 'post.php?post=' . $id . '&action=edit' ),
				'changed' => (int) get_post_modified_time( 'U', true, $id ),
				'sure'    => 'pending' !== $b['status'],
			);
		}
		return $out;
	}

	/**
	 * Make a new calendar address, so the old one stops working.
	 */
	public static function new_key() {
		check_admin_referer( 'journeyline_calendar_key' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		delete_option( self::KEY );
		self::key();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . Settings::PAGE . '&journeyline_new_key=1#jl-feeds' ) );
		exit;
	}

	/**
	 * The feeds' addresses on the settings screen.
	 */
	public static function settings_box() {
		echo '<h2 id="jl-feeds">' . esc_html__( 'Calendar and trips feeds', 'journeyline' ) . '</h2>';
		if ( ! empty( $_GET['journeyline_new_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'New address made. The old one no longer works: give your team the new one.', 'journeyline' ) . '</p></div>';
		}
		echo wp_kses( '<p><label for="jl-cal-url"><b>' . esc_html__( 'Departures calendar for your team', 'journeyline' ) . '</b></label><br><span class="jl-copy-row" style="display:flex;gap:6px;align-items:center;max-width:56rem"><input type="text" readonly id="jl-cal-url" class="large-text code" style="flex:1;min-width:0" value="' . esc_attr( self::calendar_url() ) . '" data-jl-select> ' . Plugin::copy_button( 'jl-cal-url', __( 'calendar link', 'journeyline' ) ) . '</span></p>', Blocks::allowed_html() );
		echo '<p class="description">' . esc_html__( 'Add this address to Google Calendar (Other calendars, then From URL), Outlook (Add calendar, then Subscribe from web) or Apple Calendar (File, then New Calendar Subscription). Every departure shows as an all-day event with its status and seats booked. Keep the address private: anyone who has it can see your departures.', 'journeyline' ) . '</p>';
		echo '<p class="description">' . esc_html( Settings::get( 'calendar_bookings' ) ? __( 'Bookings are in it too, with guests\' names, so share the address only with your team. You can switch them off above ("Bookings in the calendar").', 'journeyline' ) : __( 'Want each booking in it as well? Tick "Bookings in the calendar" above and save.', 'journeyline' ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_calendar_key">';
		wp_nonce_field( 'journeyline_calendar_key' );
		submit_button( __( 'Make a new address', 'journeyline' ), 'secondary', 'jl_new_key', false, array( 'data-jl-confirm' => __( 'The current address will stop working. Continue?', 'journeyline' ) ) );
		echo '</form>';
		if ( Settings::get( 'trips_feed' ) ) {
			$json = rest_url( Enquiries::ROUTE . '/trips' );
			$csv = add_query_arg( 'format', 'csv', $json );
			echo wp_kses( '<p><b>' . esc_html__( 'Trips feed for partners and AI tools', 'journeyline' ) . '</b><span style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:6px 0"><a href="' . esc_url( $json ) . '">' . esc_html( $json ) . '</a> ' . Plugin::copy_button( $json, __( 'trips feed address (JSON)', 'journeyline' ), true ) . '</span><span style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:6px 0"><a href="' . esc_url( $csv ) . '">' . esc_html( $csv ) . '</a> ' . Plugin::copy_button( $csv, __( 'trips feed address (CSV)', 'journeyline' ), true ) . '</span></p>', Blocks::allowed_html() );
			echo '<p class="description">' . esc_html__( 'Your published trips and upcoming dates, with prices and status, as data (JSON) or a spreadsheet (CSV). Only what your trip pages already show. Switch it off with "Trips feed" above.', 'journeyline' ) . '</p>';
		}
	}

	/**
	 * The trips feed's address.
	 */
	public static function routes() {
		register_rest_route(
			Enquiries::ROUTE,
			'/trips',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'trips' ),
				'permission_callback' => static fn() => (bool) Settings::get( 'trips_feed' ),
				'args'                => array( 'format' => array( 'type' => 'string', 'enum' => array( 'json', 'csv' ), 'default' => 'json' ) ),
			)
		);
	}

	/**
	 * Every published trip with its upcoming dates.
	 *
	 * @return array
	 */
	public static function data() {
		// Password-protected trips are left out: the feed is public.
		$cur   = (string) Settings::get( 'currency' );
		$trips = array();
		foreach ( get_posts( array( 'post_type' => Content_Types::TRIP, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC' ) ) as $t ) {
			$on_request = Departures::on_request( $t->ID );
			$dates      = array();
			foreach ( Departures::upcoming( array( 'visible' => true, 'trip' => $t->ID ) ) as $d ) {
				$st      = Departures::status( $d );
				$price   = $on_request ? 0 : Departures::price_of( $d );
				$dates[] = array(
					'start'    => (string) get_post_meta( $d, 'jrnl_start', true ),
					'end'      => (string) get_post_meta( $d, 'jrnl_end', true ),
					'price'    => $price ? $price : null,
					'status'   => $st['key'],
					'bookable' => (bool) $st['bookable'],
					'book_by'  => (string) get_post_meta( $d, 'jrnl_book_by', true ),
				);
			}
			$from    = Blocks::from_price( $t->ID );
			$trips[] = array(
				'id'           => $t->ID,
				'title'        => Seo::plain( $t->post_title ),
				'url'          => get_permalink( $t ),
				'summary'      => Seo::plain( (string) ( get_post_meta( $t->ID, 'jrnl_summary', true ) ?: get_post_meta( $t->ID, 'jrnl_hook', true ) ) ),
				'days'         => (int) get_post_meta( $t->ID, 'jrnl_days', true ) ?: null,
				'nights'       => (int) get_post_meta( $t->ID, 'jrnl_nights', true ) ?: null,
				'price_from'   => $from ? $from : null,
				'price_on_request' => $on_request,
				'currency'     => $cur,
				'destinations' => wp_get_post_terms( $t->ID, Content_Types::DESTINATION, array( 'fields' => 'names' ) ),
				'styles'       => wp_get_post_terms( $t->ID, Content_Types::STYLE, array( 'fields' => 'names' ) ),
				'image'        => (string) get_the_post_thumbnail_url( $t, 'large' ),
				'dates'        => $dates,
			);
		}
		/**
		 * Change the trips feed.
		 *
		 * @param array $trips Trips.
		 */
		return (array) apply_filters( 'journeyline_trips_feed', $trips );
	}

	/**
	 * Serve the trips feed.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|void
	 */
	public static function trips( $req ) {
		$trips = self::data();
		if ( 'csv' !== $req->get_param( 'format' ) ) {
			return new \WP_REST_Response(
				array(
					'site'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'url'       => home_url( '/' ),
					'generated' => gmdate( 'c' ),
					'currency'  => (string) Settings::get( 'currency' ),
					'trips'     => $trips,
				),
				200
			);
		}
		$rows = array( array( 'trip', 'url', 'days', 'destinations', 'styles', 'start', 'end', 'price', 'currency', 'status', 'book_by' ) );
		foreach ( $trips as $t ) {
			$base = array( $t['title'], $t['url'], (string) $t['days'], implode( ', ', (array) $t['destinations'] ), implode( ', ', (array) $t['styles'] ) );
			if ( ! $t['dates'] ) {
				$rows[] = array_merge( $base, array( '', '', $t['price_on_request'] ? 'on request' : (string) $t['price_from'], $t['currency'], '', '' ) );
			}
			foreach ( $t['dates'] as $d ) {
				$rows[] = array_merge( $base, array( $d['start'], $d['end'], $t['price_on_request'] ? 'on request' : (string) $d['price'], $t['currency'], $d['status'], $d['book_by'] ) );
			}
		}
		Inbox::send_csv( 'trips.csv', $rows );
	}
}
