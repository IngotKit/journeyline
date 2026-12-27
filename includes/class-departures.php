<?php
/**
 * Departures: status rules, queries and the admin list.
 *
 * Status rules, in order:
 * 1. Cancelled: hidden everywhere.
 * 2. Sold out: no seats left. Stays visible with "Join the waitlist".
 * 3. Booking closed: past the book-by date, or closed by hand. Visible until the start date.
 * 4. Guaranteed: at least the "guaranteed at" number have booked. Shows seats left.
 * 5. Booking open: shows seats left only (never "X more needed").
 * Departures disappear from the site once they have started.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Departure helpers.
 */
final class Departures {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'manage_' . Content_Types::DEPARTURE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Content_Types::DEPARTURE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Content_Types::DEPARTURE, array( __CLASS__, 'waitlist_box' ) );
		add_filter( 'views_edit-' . Content_Types::DEPARTURE, array( __CLASS__, 'views' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_list' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'date_jump' ) );
		add_filter( 'manage_edit-' . Content_Types::DEPARTURE . '_sortable_columns', array( __CLASS__, 'sortable' ) );
	}

	/**
	 * "From date" above the departures list: show dates starting on or after it, soonest first.
	 *
	 * @param string $type Post type of the list.
	 */
	public static function date_jump( $type ) {
		if ( Content_Types::DEPARTURE !== $type ) {
			return;
		}
		$from = self::from_date();
		echo '<label for="journeyline-from" class="screen-reader-text">' . esc_html__( 'Starting from', 'journeyline' ) . '</label>';
		echo '<input type="date" id="journeyline-from" name="journeyline_from" value="' . esc_attr( $from ) . '" title="' . esc_attr__( 'Show dates starting on or after this day, soonest first', 'journeyline' ) . '"> ';
		$trip = absint( $_GET['journeyline_trip'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$trips = get_posts( array( 'post_type' => Content_Types::TRIP, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' ) );
		if ( $trips ) {
			echo '<label for="journeyline-trip-filter" class="screen-reader-text">' . esc_html__( 'Trip', 'journeyline' ) . '</label><select id="journeyline-trip-filter" name="journeyline_trip"><option value="0">' . esc_html__( 'All trips', 'journeyline' ) . '</option>';
			foreach ( $trips as $t ) {
				$code = (string) get_post_meta( $t, 'jrnl_code', true );
				echo '<option value="' . esc_attr( (string) $t ) . '"' . selected( $trip, $t, false ) . '>' . esc_html( get_the_title( $t ) . ( '' !== $code ? ' (' . $code . ')' : '' ) ) . '</option>';
			}
			echo '</select> ';
		}
	}

	/**
	 * The "From date" asked for, as Y-m-d, or empty.
	 *
	 * @return string
	 */
	private static function from_date() {
		$from = sanitize_text_field( wp_unslash( $_GET['journeyline_from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '';
	}

	/**
	 * Sort the list by start date.
	 *
	 * @param array $cols Sortable columns.
	 * @return array
	 */
	public static function sortable( $cols ) {
		$cols['jrnl_dates'] = 'jrnl_start';
		return $cols;
	}

	/**
	 * Whether a trip shows "Price on request" instead of prices.
	 *
	 * @param int $trip Trip.
	 * @return bool
	 */
	public static function on_request( $trip ) {
		return (bool) get_post_meta( (int) $trip, 'jrnl_price_on_request', true );
	}

	/**
	 * A departure's price per person to show: 0 when there is none, or its trip is "Price on request".
	 *
	 * @param int $id Departure.
	 * @return float
	 */
	public static function price_of( $id ) {
		$trip = (int) get_post_meta( $id, 'jrnl_trip_id', true );
		return $trip && self::on_request( $trip ) ? 0.0 : (float) get_post_meta( $id, 'jrnl_price', true );
	}

	/**
	 * A departure's "was" price, for an offer: 0 unless it is higher than the price shown.
	 *
	 * @param int $id Departure.
	 * @return float
	 */
	public static function was_of( $id ) {
		$price = self::price_of( $id );
		$was   = (float) get_post_meta( $id, 'jrnl_price_was', true );
		return $price > 0 && $was > $price ? $was : 0.0;
	}

	/**
	 * At risk: an upcoming departure, not cancelled, with fewer confirmed guests than the minimum
	 * to run (see min_of()), whose book-by date (or start, if none) is within the warning period from today.
	 *
	 * @param int $id Departure.
	 * @return bool
	 */
	public static function at_risk( $id ) {
		if ( get_post_meta( $id, 'jrnl_cancelled', true ) ) {
			return false;
		}
		$start = (string) get_post_meta( $id, 'jrnl_start', true );
		$by    = (string) get_post_meta( $id, 'jrnl_book_by', true );
		$due   = $by ? $by : $start;
		$today = self::today();
		if ( ! $start || $start < $today || ! $due ) {
			return false;
		}
		$booked = (int) get_post_meta( $id, 'jrnl_seats_booked', true );
		$limit  = gmdate( 'Y-m-d', strtotime( $today . ' +' . max( 1, (int) Settings::get( 'risk_days' ) ) . ' days' ) );
		return $booked < self::min_of( $id ) && $due <= $limit;
	}

	/**
	 * Fewest guests a departure needs to run: its trip's minimum group size, or the
	 * "Smallest group on a departure" setting if the trip has none.
	 *
	 * @param int $id Departure.
	 * @return int
	 */
	public static function min_of( $id ) {
		$trip = (int) get_post_meta( $id, 'jrnl_trip_id', true );
		$min  = $trip ? (int) get_post_meta( $trip, 'jrnl_group_min', true ) : 0;
		return $min > 0 ? $min : (int) Settings::get( 'min_group' );
	}

	/**
	 * Upcoming departures at risk.
	 *
	 * @return int[]
	 */
	public static function at_risk_ids() {
		return array_values( array_filter( self::upcoming( array( 'limit' => 500 ) ), array( __CLASS__, 'at_risk' ) ) );
	}

	/**
	 * The people travelling on a departure: email => name. From enquiries marked "Booked" for
	 * that date; add-ons add their own (the Bookings add-on adds paid bookings).
	 *
	 * @param int $id Departure.
	 * @return array
	 */
	public static function guests( $id ) {
		$id     = (int) $id;
		$guests = array();
		$ids    = get_posts( array_merge( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => 1000, 'fields' => 'ids' ), Inbox::status_query( 'booked' ) ) );
		foreach ( $ids as $e ) {
			$data  = (array) get_post_meta( $e, 'jrnl_data', true );
			$email = strtolower( (string) ( $data['email'] ?? '' ) );
			if ( (int) ( $data['departure'] ?? 0 ) === $id && is_email( $email ) ) {
				$guests[ $email ] = (string) ( $data['name'] ?? '' );
			}
		}
		/**
		 * Change the people travelling on a departure.
		 *
		 * @param array $guests email => name.
		 * @param int   $id     Departure.
		 */
		return (array) apply_filters( 'journeyline_departure_guests', $guests, $id );
	}

	/**
	 * Enquiries waiting for a place on a departure (not marked booked or lost).
	 *
	 * @param int $id Departure.
	 * @return int[]
	 */
	public static function waitlist( $id ) {
		$ids = get_posts(
			array(
				'post_type'      => Enquiries::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_key'       => 'jrnl_waitlist_dep', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, admin only.
				'meta_value'     => (int) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			)
		);
		return array_values( array_filter( $ids, static fn( $e ) => ! in_array( Inbox::status( $e ), array( 'booked', 'lost' ), true ) ) );
	}

	/**
	 * The waitlist on a departure's screen, with one button to email everyone when places are free.
	 */
	public static function waitlist_box() {
		global $post;
		if ( $post && self::waitlist( $post->ID ) ) {
			add_meta_box( 'journeyline-waitlist', __( 'Waitlist', 'journeyline' ), array( __CLASS__, 'render_waitlist' ), Content_Types::DEPARTURE, 'side', 'high' );
		}
	}

	/**
	 * Draw the waitlist.
	 *
	 * @param \WP_Post $post Departure.
	 */
	public static function render_waitlist( $post ) {
		$ids    = self::waitlist( $post->ID );
		$emails = array();
		echo '<ol class="jl-waitlist">';
		foreach ( $ids as $e ) {
			$data     = (array) get_post_meta( $e, 'jrnl_data', true );
			$emails[] = (string) ( $data['email'] ?? '' );
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $e ) ) . '">' . esc_html( (string) ( $data['name'] ?? '' ) ) . '</a> <small>' . esc_html( get_the_date( 'j M', $e ) ) . '</small></li>';
		}
		echo '</ol>';
		$st = self::status( $post->ID );
		if ( $st['seats_left'] > 0 && 'cancelled' !== $st['key'] ) {
			/* translators: %d: seats free */
			echo '<p><strong>' . esc_html( sprintf( _n( '%d place is free now.', '%d places are free now.', $st['seats_left'], 'journeyline' ), $st['seats_left'] ) ) . '</strong></p>';
			$subject = sprintf( /* translators: 1: trip, 2: date */ __( 'A place on %1$s, %2$s', 'journeyline' ), get_the_title( (int) get_post_meta( $post->ID, 'jrnl_trip_id', true ) ), wp_date( 'j F Y', strtotime( (string) get_post_meta( $post->ID, 'jrnl_start', true ) ) ) );
			$to      = 'mailto:?bcc=' . rawurlencode( implode( ',', array_filter( $emails, 'is_email' ) ) ) . '&subject=' . rawurlencode( $subject );
			echo '<p><a class="button button-primary" href="' . esc_url( $to, array( 'mailto' ) ) . '">' . esc_html__( 'Email everyone waiting', 'journeyline' ) . '</a></p><p class="description">' . esc_html__( 'Opens your email program with the addresses as BCC, so guests don\'t see each other\'s.', 'journeyline' ) . '</p>';
		}
	}

	/**
	 * An "At risk" link above the departures list.
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public static function views( $views ) {
		$n = count( self::at_risk_ids() );
		if ( $n ) {
			$on                = isset( $_GET['journeyline_risk'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
			$views['jl-risk']  = sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>', esc_url( add_query_arg( 'journeyline_risk', 1, admin_url( 'edit.php?post_type=' . Content_Types::DEPARTURE ) ) ), $on ? ' class="current" aria-current="page"' : '', esc_html__( 'At risk', 'journeyline' ), esc_html( number_format_i18n( $n ) ) );
		}
		return $views;
	}

	/**
	 * Show only departures at risk.
	 *
	 * @param \WP_Query $q Query.
	 */
	public static function filter_list( $q ) {
		if ( is_admin() && $q->is_main_query() && Content_Types::DEPARTURE === $q->get( 'post_type' ) && isset( $_GET['journeyline_risk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
			$ids = self::at_risk_ids();
			$q->set( 'post__in', $ids ? $ids : array( 0 ) );
		}
		if ( ! is_admin() || ! $q->is_main_query() || Content_Types::DEPARTURE !== $q->get( 'post_type' ) ) {
			return;
		}
		$meta = array();
		$from = self::from_date();
		if ( '' !== $from ) {
			$meta[] = array( 'key' => 'jrnl_start', 'value' => $from, 'compare' => '>=', 'type' => 'DATE' );
		}
		$trip = absint( $_GET['journeyline_trip'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		if ( $trip ) {
			$meta[] = array( 'key' => 'jrnl_trip_id', 'value' => $trip );
		}
		if ( $meta ) {
			$q->set( 'meta_query', array_merge( (array) $q->get( 'meta_query' ), $meta ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list filter.
		}
		if ( 'jrnl_start' === $q->get( 'orderby' ) || ( '' !== $from && ! $q->get( 'orderby' ) ) ) {
			$q->set( 'meta_key', 'jrnl_start' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorting the admin list.
			$q->set( 'orderby', 'meta_value' );
			if ( ! $q->get( 'order' ) || ! isset( $_GET['order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list sort.
				$q->set( 'order', '' !== $from ? 'ASC' : $q->get( 'order' ) );
			}
		}
	}

	/**
	 * Today in the site's time zone, as Y-m-d.
	 *
	 * @return string
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Work out how a departure should show.
	 *
	 * @param int $id Departure ID.
	 * @return array{key:string,label:string,note:string,seats_left:int,bookable:bool}
	 */
	public static function status( $id ) {
		$total  = (int) get_post_meta( $id, 'jrnl_seats_total', true );
		$total  = $total ? $total : (int) Settings::get( 'max_group' );
		$booked = (int) get_post_meta( $id, 'jrnl_seats_booked', true );
		/**
		 * Seats held for guests who are paying now (the Bookings add-on). They count as taken,
		 * but not towards "Guaranteed", which needs confirmed bookings.
		 *
		 * @param int $held Seats held.
		 * @param int $id   Departure ID.
		 */
		$held   = max( 0, (int) apply_filters( 'journeyline_seats_held', 0, $id ) );
		$left   = max( 0, $total - $booked - $held );
		$by     = (string) get_post_meta( $id, 'jrnl_book_by', true );
		$today  = self::today();

		/* translators: %d: number of seats left */
		$seats = sprintf( _n( '%d seat left', '%d seats left', $left, 'journeyline' ), $left );

		if ( get_post_meta( $id, 'jrnl_cancelled', true ) ) {
			return array( 'key' => 'cancelled', 'label' => __( 'Cancelled', 'journeyline' ), 'note' => '', 'seats_left' => 0, 'bookable' => false );
		}
		if ( 0 === $left ) {
			return array( 'key' => 'sold-out', 'label' => __( 'Sold out', 'journeyline' ), 'note' => __( 'Join the waitlist', 'journeyline' ), 'seats_left' => 0, 'bookable' => false );
		}
		if ( get_post_meta( $id, 'jrnl_closed', true ) || ( $by && $by < $today ) ) {
			return array( 'key' => 'closed', 'label' => __( 'Booking closed', 'journeyline' ), 'note' => __( 'Ask us about last-minute places', 'journeyline' ), 'seats_left' => $left, 'bookable' => false );
		}
		if ( $booked >= (int) Settings::get( 'guarantee_at' ) ) {
			return array( 'key' => 'guaranteed', 'label' => __( 'Guaranteed', 'journeyline' ), 'note' => $seats, 'seats_left' => $left, 'bookable' => true );
		}
		return array( 'key' => 'open', 'label' => __( 'Booking open', 'journeyline' ), 'note' => $seats, 'seats_left' => $left, 'bookable' => true );
	}

	/**
	 * Upcoming departures, soonest first. Cancelled and already-started ones are left out.
	 *
	 * @param array $args Optional: trip (ID), limit (int), seats_only (bool).
	 * @return int[] Departure IDs.
	 */
	public static function upcoming( $args = array() ) {
		$args  = wp_parse_args( $args, array( 'trip' => 0, 'limit' => -1, 'seats_only' => false, 'destination' => '', 'visible' => null ) );
		// On the site's pages, only dates of trips the visitor may see. Team screens, emails and add-ons get them all, unless they ask.
		$only_visible = null === $args['visible'] ? ! is_admin() && ! wp_doing_cron() && ! wp_is_serving_rest_request() && ! ( defined( 'WP_CLI' ) && WP_CLI ) : (bool) $args['visible'];
		$args['trip'] = I18n::original( (int) $args['trip'] ); // Departures belong to the trip in the site's main language.
		$meta  = array(
			'relation' => 'AND',
			array( 'key' => 'jrnl_start', 'value' => self::today(), 'compare' => '>=', 'type' => 'DATE' ),
		);
		if ( $args['trip'] ) {
			$meta[] = array( 'key' => 'jrnl_trip_id', 'value' => (int) $args['trip'], 'compare' => '=', 'type' => 'NUMERIC' );
		}
		if ( ! $args['trip'] && $args['destination'] ) {
			$trips = get_posts(
				array(
					'post_type'      => Content_Types::TRIP,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'tax_query'      => array( array( 'taxonomy' => Content_Types::DESTINATION, 'field' => 'slug', 'terms' => sanitize_title( $args['destination'] ), 'include_children' => true ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			if ( ! $trips ) {
				return array();
			}
			$trips  = array_values( array_unique( array_map( array( I18n::class, 'original' ), $trips ) ) );
			$meta[] = array( 'key' => 'jrnl_trip_id', 'value' => $trips, 'compare' => 'IN', 'type' => 'NUMERIC' );
		}
		$ids = get_posts(
			array(
				'post_type'      => Content_Types::DEPARTURE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => 'jrnl_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorting by date needs it.
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- departures are few.
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$st = self::status( $id );
			if ( 'cancelled' === $st['key'] || ( $args['seats_only'] && ! $st['bookable'] ) || ( $only_visible && ! Access::can_see_date( $id ) ) ) {
				continue;
			}
			$out[] = (int) $id;
			if ( $args['limit'] > 0 && count( $out ) >= $args['limit'] ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Format a price with the site's currency label.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function price( $amount ) {
		$label = (string) Settings::get( 'currency_label' );
		// Letters run into the number ("PKR1,000"), so they get a space; symbols such as US$ or £ don't.
		return $label . ( preg_match( '/[A-Za-z]$/', $label ) ? ' ' : '' ) . number_format_i18n( (float) $amount );
	}

	/**
	 * Admin list columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'           => $cols['cb'] ?? '',
			'title'        => __( 'Departure', 'journeyline' ),
			'jrnl_dates'   => __( 'Dates', 'journeyline' ),
			'jrnl_seats'   => __( 'Seats', 'journeyline' ),
			'jrnl_status'  => __( 'Shows as', 'journeyline' ),
			'jrnl_wait'    => __( 'Waitlist', 'journeyline' ),
		);
	}

	/**
	 * Fill the admin list columns.
	 *
	 * @param string $col Column.
	 * @param int    $id  Departure ID.
	 */
	public static function column( $col, $id ) {
		$fmt = get_option( 'date_format' );
		if ( 'jrnl_dates' === $col ) {
			$a = (string) get_post_meta( $id, 'jrnl_start', true );
			$b = (string) get_post_meta( $id, 'jrnl_end', true );
			echo esc_html( ( $a ? wp_date( $fmt, strtotime( $a ) ) : '' ) . ( $b ? ' ' . __( 'to', 'journeyline' ) . ' ' . wp_date( $fmt, strtotime( $b ) ) : '' ) );
		} elseif ( 'jrnl_seats' === $col ) {
			$st = self::status( $id );
			$t  = (int) get_post_meta( $id, 'jrnl_seats_total', true );
			/* translators: 1: seats booked, 2: seats in total */
			echo esc_html( sprintf( __( '%1$d of %2$d booked', 'journeyline' ), (int) get_post_meta( $id, 'jrnl_seats_booked', true ), $t ? $t : (int) Settings::get( 'max_group' ) ) );
		} elseif ( 'jrnl_status' === $col ) {
			$st = self::status( $id );
			echo esc_html( $st['label'] . ( $st['note'] ? ' · ' . $st['note'] : '' ) );
			if ( self::at_risk( $id ) ) {
				echo ' <span class="jl-status jl-status-new">' . esc_html__( 'At risk', 'journeyline' ) . '</span>';
			}
		} elseif ( 'jrnl_wait' === $col ) {
			$n = count( self::waitlist( $id ) );
			echo $n ? esc_html( number_format_i18n( $n ) ) : '';
		}
	}
}
