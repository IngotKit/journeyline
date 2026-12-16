<?php
/**
 * How the business is doing: the "This week" panel on the dashboard, the Reports page
 * (departures and enquiries, each with a CSV download), the weekly summary email and
 * follow-up reminder emails. Every figure comes from the site's own records; nothing is sent
 * anywhere except the emails, to the site's own team.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Reports.
 */
final class Reports {

	const WEEKLY = 'journeyline_weekly_summary';
	const DAILY  = 'journeyline_follow_up_reminders';
	const PAGE   = 'journeyline-reports';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_journeyline_report_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_journeyline_send_summary', array( __CLASS__, 'send_now' ) );
		add_action( self::WEEKLY, array( __CLASS__, 'weekly' ) );
		add_action( self::DAILY, array( __CLASS__, 'reminders' ) );
	}

	/**
	 * Who may see reports: people who can edit trips.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return current_user_can( Plugin::CAP );
	}

	/* ---------------------------------------------------------------- This week */

	/**
	 * The week's figures.
	 *
	 * @return array
	 */
	public static function figures() {
		$today   = wp_date( 'Y-m-d' );
		$soon    = wp_date( 'Y-m-d', time() + 14 * DAY_IN_SECONDS );
		$new     = new \WP_Query( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids', 'date_query' => array( array( 'after' => gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ), 'column' => 'post_date_gmt' ) ) ) );
		$book_by = array_values(
			array_filter(
				Departures::upcoming( array( 'limit' => 500 ) ),
				static function ( $d ) use ( $today, $soon ) {
					$by = (string) get_post_meta( $d, 'jrnl_book_by', true );
					return $by && $by >= $today && $by <= $soon && Departures::status( $d )['bookable'];
				}
			)
		);
		return array(
			'new'     => (int) $new->found_posts,
			'stale'   => Inbox::count( 'stale' ),
			'due'     => Inbox::count( 'due' ),
			'book_by' => $book_by,
			'risk'    => Departures::at_risk_ids(),
			'next'    => Departures::upcoming( array( 'limit' => 5 ) ),
		);
	}

	/**
	 * The figures as lines: [text, link, needs attention].
	 *
	 * @param array $f Figures.
	 * @return array
	 */
	public static function lines( $f ) {
		$list = admin_url( 'edit.php?post_type=' . Enquiries::TYPE );
		$deps = admin_url( 'edit.php?post_type=' . Content_Types::DEPARTURE );
		return array(
			/* translators: %s: number */
			array( sprintf( _n( '%s new enquiry in the last 7 days', '%s new enquiries in the last 7 days', $f['new'], 'journeyline' ), number_format_i18n( $f['new'] ) ), $list, false ),
			/* translators: %s: number */
			array( sprintf( _n( '%s enquiry still new after a day', '%s enquiries still new after a day', $f['stale'], 'journeyline' ), number_format_i18n( $f['stale'] ) ), add_query_arg( 'journeyline_status', 'stale', $list ), $f['stale'] > 0 ),
			/* translators: %s: number */
			array( sprintf( _n( '%s follow-up due', '%s follow-ups due', $f['due'], 'journeyline' ), number_format_i18n( $f['due'] ) ), add_query_arg( 'journeyline_status', 'due', $list ), $f['due'] > 0 ),
			/* translators: %s: number */
			array( sprintf( _n( '%s departure at risk (below the minimum)', '%s departures at risk (below the minimum)', count( $f['risk'] ), 'journeyline' ), number_format_i18n( count( $f['risk'] ) ) ), add_query_arg( 'journeyline_risk', 1, $deps ), count( $f['risk'] ) > 0 ),
			/* translators: %s: number */
			array( sprintf( _n( '%s book-by date in the next 14 days', '%s book-by dates in the next 14 days', count( $f['book_by'] ), 'journeyline' ), number_format_i18n( count( $f['book_by'] ) ) ), admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ), false ),
		);
	}

	/**
	 * One departure in a line: trip, date, seats.
	 *
	 * @param int $d Departure.
	 * @return array [trip, date, seats text, status label]
	 */
	public static function departure_line( $d ) {
		$total  = (int) get_post_meta( $d, 'jrnl_seats_total', true ) ?: (int) Settings::get( 'max_group' );
		$booked = (int) get_post_meta( $d, 'jrnl_seats_booked', true );
		$st     = Departures::status( $d );
		return array(
			Seo::plain( get_the_title( (int) get_post_meta( $d, 'jrnl_trip_id', true ) ) ),
			wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ),
			/* translators: 1: seats sold, 2: seats in all */
			sprintf( __( '%1$d of %2$d sold', 'journeyline' ), $booked, $total ),
			Departures::at_risk( $d ) ? __( 'At risk', 'journeyline' ) : $st['label'],
		);
	}

	/**
	 * Add the panel.
	 */
	public static function dashboard() {
		if ( self::allowed() ) {
			wp_add_dashboard_widget( 'journeyline_this_week', __( 'This week', 'journeyline' ), array( __CLASS__, 'panel' ) );
		}
	}

	/**
	 * Draw the panel.
	 */
	public static function panel() {
		$f = self::figures();
		echo '<ul class="jl-week">';
		foreach ( self::lines( $f ) as $l ) {
			echo '<li' . ( $l[2] ? ' class="is-attention"' : '' ) . '><a href="' . esc_url( $l[1] ) . '">' . esc_html( $l[0] ) . '</a></li>';
		}
		echo '</ul>';
		if ( $f['next'] ) {
			echo '<h3>' . esc_html__( 'Next departures', 'journeyline' ) . '</h3><table class="widefat striped jl-week-deps"><tbody>';
			foreach ( $f['next'] as $d ) {
				$l = self::departure_line( $d );
				echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $d ) ) . '">' . esc_html( $l[0] ) . '</a><br><small>' . esc_html( $l[1] ) . '</small></td><td>' . esc_html( $l[2] ) . '<br><small>' . esc_html( $l[3] ) . '</small></td></tr>';
			}
			echo '</tbody></table>';
		}
		/**
		 * Add to the "This week" panel (the Bookings add-on adds payments due).
		 */
		do_action( 'journeyline_this_week' );
		echo '<p class="jl-week-more"><a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ) ) . '">' . esc_html__( 'See the reports', 'journeyline' ) . '</a></p>';
	}

	/* ---------------------------------------------------------------- Reports page */

	/**
	 * Journeyline, then Reports.
	 */
	public static function menu() {
		$hook = add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Reports', 'journeyline' ), __( 'Reports', 'journeyline' ), Plugin::CAP, self::PAGE, array( __CLASS__, 'page' ) );
		add_action( 'admin_print_styles-' . $hook, static fn() => wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION ) );
	}

	/**
	 * The report tabs: Journeyline's two, and any an add-on adds.
	 *
	 * @return array key => label
	 */
	public static function tabs() {
		/**
		 * Add report tabs. An add-on draws its tab on the action journeyline_report_page_{key} and can
		 * give its CSV rows with the filter journeyline_report_csv_rows. Its tab gets the period filter.
		 *
		 * @param array $tabs key => label.
		 */
		return (array) apply_filters( 'journeyline_report_tabs', array( 'departures' => __( 'Departures', 'journeyline' ), 'enquiries' => __( 'Enquiries', 'journeyline' ) ) );
	}

	/**
	 * The chosen filters, from the address.
	 *
	 * @return array
	 */
	private static function args() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- report filters, which change nothing.
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'departures';
		$tab    = isset( self::tabs()[ $tab ] ) ? $tab : 'departures';
		$when   = isset( $_GET['when'] ) ? sanitize_key( wp_unslash( $_GET['when'] ) ) : 'upcoming';
		$trip   = isset( $_GET['trip'] ) ? absint( $_GET['trip'] ) : 0;
		$months = isset( $_GET['months'] ) ? absint( $_GET['months'] ) : 12;
		$date   = static function ( $k ) {
			$raw = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) && wp_checkdate( (int) substr( $raw, 5, 2 ), (int) substr( $raw, 8, 2 ), (int) substr( $raw, 0, 4 ), $raw ) ? $raw : '';
		};
		$from   = $date( 'from' );
		$to     = $date( 'to' );
		// phpcs:enable
		return array(
			'tab'    => $tab,
			'when'   => in_array( $when, array( 'upcoming', 'past', 'all' ), true ) ? $when : 'upcoming',
			'trip'   => $trip,
			'months' => in_array( $months, array( 3, 6, 12, 24 ), true ) ? $months : 12,
			'from'   => $from,
			'to'     => $to,
		);
	}

	/**
	 * The report's first and last day: the exact dates if given, or whole months up to today. With
	 * only a last day, the year before it.
	 *
	 * @param array $a Filters.
	 * @return string[] Two dates, Y-m-d.
	 */
	public static function period( $a ) {
		$from = (string) ( $a['from'] ?? '' );
		$to   = (string) ( $a['to'] ?? '' );
		if ( '' === $from && '' === $to ) {
			$from = gmdate( 'Y-m-01', strtotime( '-' . ( max( 1, (int) ( $a['months'] ?? 12 ) ) - 1 ) . ' months', strtotime( wp_date( 'Y-m-15' ) ) ) );
		}
		$to   = '' === $to ? max( $from, wp_date( 'Y-m-d' ) ) : $to;
		$from = '' === $from ? gmdate( 'Y-m-d', strtotime( $to . ' -1 year +1 day' ) ) : $from;
		return $from <= $to ? array( $from, $to ) : array( $to, $from );
	}

	/**
	 * The period as a date query for records made in it.
	 *
	 * @param array $a Filters.
	 * @return array
	 */
	public static function date_query( $a ) {
		list( $from, $to ) = self::period( $a );
		return array( array( 'after' => $from . ' 00:00:00', 'before' => $to . ' 23:59:59', 'inclusive' => true ) );
	}

	/**
	 * Every month in the period, oldest first, each starting empty, so months with nothing show too.
	 *
	 * @param array $a     Filters.
	 * @param mixed $empty What each starts with.
	 * @return array "M Y" => $empty
	 */
	public static function months( $a, $empty ) {
		list( $from, $to ) = self::period( $a );
		$out = array();
		$m   = strtotime( substr( $from, 0, 7 ) . '-15' );
		$end = substr( $to, 0, 7 );
		for ( $i = 0; $i < 240 && gmdate( 'Y-m', $m ) <= $end; $i++ ) {
			$out[ wp_date( 'M Y', $m ) ] = $empty;
			$m                           = strtotime( '+1 month', $m );
		}
		return $out;
	}

	/**
	 * Departures for the report.
	 *
	 * @param string $when upcoming, past or all.
	 * @param int    $trip Trip, or 0 for all.
	 * @return int[]
	 */
	private static function departure_ids( $when, $trip ) {
		$meta = array( array( 'key' => 'jrnl_start', 'compare' => 'EXISTS' ) );
		if ( 'all' !== $when ) {
			$meta[] = array( 'key' => 'jrnl_start', 'value' => wp_date( 'Y-m-d' ), 'compare' => 'upcoming' === $when ? '>=' : '<', 'type' => 'DATE' );
		}
		if ( $trip ) {
			$meta[] = array( 'key' => 'jrnl_trip_id', 'value' => $trip );
		}
		return get_posts(
			array(
				'post_type'      => Content_Types::DEPARTURE,
				'post_status'    => 'publish',
				'posts_per_page' => 1000,
				'fields'         => 'ids',
				'meta_key'       => 'jrnl_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a report.
				'orderby'        => 'meta_value',
				'order'          => 'past' === $when ? 'DESC' : 'ASC',
				'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a report.
			)
		);
	}

	/**
	 * The departures report: a header row, then one row per departure, then totals.
	 *
	 * @param array $a Filters.
	 * @return array [ head, rows, totals ]
	 */
	public static function departures( $a ) {
		$head = array( __( 'Trip', 'journeyline' ), __( 'Starts', 'journeyline' ), __( 'Status', 'journeyline' ), __( 'Seats sold', 'journeyline' ), __( 'Seats in all', 'journeyline' ), __( 'How full', 'journeyline' ), __( 'Minimum reached', 'journeyline' ), __( 'Book by', 'journeyline' ), __( 'Price per person', 'journeyline' ), __( 'Seats sold at that price', 'journeyline' ) );
		$rows = array();
		$sold = 0;
		$all  = 0;
		$sum  = 0.0;
		$min  = (int) Settings::get( 'min_group' );
		foreach ( self::departure_ids( $a['when'], $a['trip'] ) as $d ) {
			$total  = (int) get_post_meta( $d, 'jrnl_seats_total', true ) ?: (int) Settings::get( 'max_group' );
			$booked = (int) get_post_meta( $d, 'jrnl_seats_booked', true );
			$price  = (float) Departures::price_of( $d );
			$trip   = (int) get_post_meta( $d, 'jrnl_trip_id', true );
			$tmin   = (int) get_post_meta( $trip, 'jrnl_group_min', true ) ?: $min;
			$label  = Departures::status( $d )['label'];
			if ( Departures::at_risk( $d ) ) {
				$label = __( 'At risk', 'journeyline' );
			}
			$rows[] = array(
				'id'     => $d,
				'trip'   => Seo::plain( get_the_title( $trip ) ),
				'start'  => (string) get_post_meta( $d, 'jrnl_start', true ),
				'status' => $label,
				'sold'   => $booked,
				'total'  => $total,
				'full'   => $total ? (int) round( 100 * $booked / $total ) : 0,
				'min'    => $booked >= $tmin,
				'by'     => (string) get_post_meta( $d, 'jrnl_book_by', true ),
				'price'  => $price,
				'value'  => $price * $booked,
			);
			$sold += $booked;
			$all  += $total;
			$sum  += $price * $booked;
		}
		return array( $head, $rows, array( 'sold' => $sold, 'total' => $all, 'full' => $all ? (int) round( 100 * $sold / $all ) : 0, 'value' => $sum ) );
	}

	/**
	 * The enquiries report: counts and bookings by month, trip, form, where they came from and
	 * outcome.
	 *
	 * @param array $a Filters.
	 * @return array section => [ label => [ enquiries, booked ] ]
	 */
	public static function enquiries( $a ) {
		$ids   = get_posts( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC', 'date_query' => self::date_query( $a ) ) );
		$out   = array( 'month' => self::months( $a, array( 0, 0 ) ), 'trip' => array(), 'form' => array(), 'source' => array(), 'status' => array() );
		$statuses = Inbox::statuses();
		$forms    = array( 'trip' => __( 'Form on a trip page', 'journeyline' ), 'enquiry' => __( 'General enquiry form', 'journeyline' ), 'designer' => __( 'Trip Designer', 'journeyline' ), 'by-hand' => __( 'Added by hand', 'journeyline' ) );
		foreach ( $ids as $id ) {
			$data   = (array) get_post_meta( $id, 'jrnl_data', true );
			$status = Inbox::status( $id );
			$booked = 'booked' === $status ? 1 : 0;
			$form   = (string) get_post_meta( $id, 'jrnl_form', true ) ?: 'enquiry';
			$title  = ! empty( $data['trip'] ) ? Seo::plain( get_the_title( (int) $data['trip'] ) ) : '';
			$keys   = array(
				'month'  => get_the_date( 'M Y', $id ),
				'trip'   => empty( $data['trip'] ) ? __( 'No particular trip', 'journeyline' ) : ( '' !== $title ? $title : __( 'A trip no longer on the site', 'journeyline' ) ),
				'form'   => $forms[ $form ] ?? ucfirst( $form ),
				'source' => preg_replace( '/ \(.*\)$/', '', Inbox::source_label( (array) get_post_meta( $id, 'jrnl_source', true ) ) ),
				'status' => $statuses[ $status ] ?? $status,
			);
			foreach ( $keys as $section => $label ) {
				$out[ $section ][ $label ] = array( ( $out[ $section ][ $label ][0] ?? 0 ) + 1, ( $out[ $section ][ $label ][1] ?? 0 ) + $booked );
			}
		}
		foreach ( array( 'trip', 'form', 'source', 'status' ) as $section ) {
			uasort( $out[ $section ], static fn( $x, $y ) => $y[0] <=> $x[0] );
		}
		return $out;
	}

	/**
	 * Section names for the enquiries report.
	 *
	 * @return array
	 */
	private static function sections() {
		return array(
			'month'  => __( 'By month', 'journeyline' ),
			'trip'   => __( 'By trip', 'journeyline' ),
			'source' => __( 'By where they came from', 'journeyline' ),
			'form'   => __( 'By form', 'journeyline' ),
			'status' => __( 'By outcome', 'journeyline' ),
		);
	}

	/**
	 * The Reports page.
	 */
	public static function page() {
		if ( ! self::allowed() ) {
			return;
		}
		$a    = self::args();
		$base = admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE );
		echo '<div class="wrap jl-reports"><h1>' . esc_html__( 'Reports', 'journeyline' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Reports', 'journeyline' ) . '">';
		foreach ( self::tabs() as $k => $label ) {
			echo '<a class="nav-tab' . ( $a['tab'] === $k ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $k, $base ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( isset( $_GET['journeyline_sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice after sending.
			$ok = '1' === $_GET['journeyline_sent']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %s: email address */
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '"><p>' . esc_html( $ok ? sprintf( __( 'This week\'s summary is on its way to %s.', 'journeyline' ), self::team_email() ) : __( 'The summary could not be sent. Check that your site can send email.', 'journeyline' ) ) . '</p></div>';
		}
		$csv = wp_nonce_url( add_query_arg( array_merge( $a, array( 'action' => 'journeyline_report_csv' ) ), admin_url( 'admin-post.php' ) ), 'journeyline_report_csv' );
		/**
		 * Report tabs that look ahead or cover everything, so have no period to choose.
		 *
		 * @param array $tabs Tab keys.
		 */
		$no_period = (array) apply_filters( 'journeyline_report_no_period', array() );
		echo '<form method="get" class="jl-report-filters"><input type="hidden" name="post_type" value="' . esc_attr( Content_Types::TRIP ) . '"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="' . esc_attr( $a['tab'] ) . '">';
		if ( 'departures' === $a['tab'] ) {
			echo '<label for="jl-when">' . esc_html__( 'Show', 'journeyline' ) . '</label> <select id="jl-when" name="when">';
			foreach ( array( 'upcoming' => __( 'Upcoming departures', 'journeyline' ), 'past' => __( 'Past departures', 'journeyline' ), 'all' => __( 'All departures', 'journeyline' ) ) as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $a['when'], $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select> <label for="jl-trip">' . esc_html( (string) Settings::get( 'trip_label' ) ) . '</label> <select id="jl-trip" name="trip"><option value="0">' . esc_html__( 'All', 'journeyline' ) . '</option>';
			foreach ( get_posts( array( 'post_type' => Content_Types::TRIP, 'post_status' => 'any', 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'suppress_filters' => false ) ) as $t ) {
				echo '<option value="' . esc_attr( (string) $t ) . '"' . selected( $a['trip'], $t, false ) . '>' . esc_html( get_the_title( $t ) ) . '</option>';
			}
			echo '</select>';
		} elseif ( ! in_array( $a['tab'], $no_period, true ) ) {
			echo '<label for="jl-months">' . esc_html__( 'Period', 'journeyline' ) . '</label> <select id="jl-months" name="months">';
			foreach ( array( 3, 6, 12, 24 ) as $m ) {
				/* translators: %d: months */
				echo '<option value="' . esc_attr( (string) $m ) . '"' . selected( $a['months'], $m, false ) . '>' . esc_html( sprintf( __( 'Last %d months', 'journeyline' ), $m ) ) . '</option>';
			}
			echo '</select> <label for="jl-from">' . esc_html__( 'or exact dates, from', 'journeyline' ) . '</label> <input type="date" id="jl-from" name="from" value="' . esc_attr( $a['from'] ) . '"> <label for="jl-to">' . esc_html__( 'to', 'journeyline' ) . '</label> <input type="date" id="jl-to" name="to" value="' . esc_attr( $a['to'] ) . '">';
		}
		echo ' <button class="button">' . esc_html__( 'Show', 'journeyline' ) . '</button> <a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV', 'journeyline' ) . '</a> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_send_summary' ), 'journeyline_send_summary' ) ) . '">' . esc_html__( 'Email me this week\'s summary now', 'journeyline' ) . '</a></form>';

		if ( 'departures' !== $a['tab'] && ! in_array( $a['tab'], $no_period, true ) ) {
			list( $from, $to ) = self::period( $a );
			/* translators: 1: first day, 2: last day */
			echo '<p>' . esc_html( sprintf( __( 'From %1$s to %2$s.', 'journeyline' ), wp_date( 'j F Y', strtotime( $from . ' 12:00' ) ), wp_date( 'j F Y', strtotime( $to . ' 12:00' ) ) ) ) . ( '' !== $a['from'] || '' !== $a['to'] ? ' <a href="' . esc_url( add_query_arg( 'tab', $a['tab'], $base ) ) . '">' . esc_html__( 'Clear the dates', 'journeyline' ) . '</a>' : '' ) . '</p>';
		}

		if ( ! in_array( $a['tab'], array( 'departures', 'enquiries' ), true ) ) {
			/**
			 * Draw an add-on's report tab.
			 *
			 * @param array $a Filters: tab, when, trip, months, from, to (see period()).
			 */
			do_action( 'journeyline_report_page_' . $a['tab'], $a );
			echo '</div>';
			return;
		}
		if ( 'departures' === $a['tab'] ) {
			list( $head, $rows, $tot ) = self::departures( $a );
			if ( ! $rows ) {
				echo '<p>' . esc_html__( 'No departures to show.', 'journeyline' ) . '</p></div>';
				return;
			}
			echo '<div class="jl-report-scroll"><table class="widefat striped jl-report"><thead><tr>';
			foreach ( $head as $h ) {
				echo '<th scope="col">' . esc_html( $h ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><th scope="row"><a href="' . esc_url( (string) get_edit_post_link( $r['id'] ) ) . '">' . esc_html( $r['trip'] ) . '</a></th><td>' . esc_html( $r['start'] ? wp_date( 'j M Y', strtotime( $r['start'] ) ) : '' ) . '</td><td>' . esc_html( $r['status'] ) . '</td><td class="num">' . esc_html( number_format_i18n( $r['sold'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $r['total'] ) ) . '</td><td class="num"><span class="jl-meter" style="--jl-full:' . esc_attr( (string) min( 100, $r['full'] ) ) . '%"></span><span class="jl-meter-pc">' . esc_html( $r['full'] . '%' ) . '</span></td><td>' . esc_html( $r['min'] ? __( 'Yes', 'journeyline' ) : __( 'Not yet', 'journeyline' ) ) . '</td><td>' . esc_html( $r['by'] ? wp_date( 'j M Y', strtotime( $r['by'] ) ) : '' ) . '</td><td class="num">' . esc_html( $r['price'] ? Departures::price( $r['price'] ) : __( 'On request', 'journeyline' ) ) . '</td><td class="num">' . esc_html( Departures::price( $r['value'] ) ) . '</td></tr>';
			}
			echo '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'Total', 'journeyline' ) . '</th><td></td><td></td><td class="num">' . esc_html( number_format_i18n( $tot['sold'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $tot['total'] ) ) . '</td><td class="num">' . esc_html( $tot['full'] . '%' ) . '</td><td></td><td></td><td></td><td class="num">' . esc_html( Departures::price( $tot['value'] ) ) . '</td></tr></tfoot></table></div>';
			echo '<p class="description">' . esc_html__( 'Seats sold at that price is the number of seats sold times the price per person: a guide, before group discounts, supplements and refunds. The Bookings add-on records what was actually paid.', 'journeyline' ) . '</p></div>';
			return;
		}

		$stats = self::enquiries( $a );
		echo '<div class="jl-report-grid">';
		foreach ( self::sections() as $section => $title ) {
			echo '<section><h2>' . esc_html( $title ) . '</h2><table class="widefat striped jl-report"><thead><tr><th scope="col">' . esc_html( $title ) . '</th><th scope="col" class="num">' . esc_html__( 'Enquiries', 'journeyline' ) . '</th><th scope="col" class="num">' . esc_html__( 'Booked', 'journeyline' ) . '</th><th scope="col" class="num">' . esc_html__( 'Booked %', 'journeyline' ) . '</th></tr></thead><tbody>';
			if ( ! $stats[ $section ] ) {
				echo '<tr><td colspan="4">' . esc_html__( 'No enquiries in this period.', 'journeyline' ) . '</td></tr>';
			}
			foreach ( $stats[ $section ] as $label => $n ) {
				echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td class="num">' . esc_html( number_format_i18n( $n[0] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $n[1] ) ) . '</td><td class="num">' . esc_html( $n[0] ? round( 100 * $n[1] / $n[0] ) . '%' : '' ) . '</td></tr>';
			}
			echo '</tbody></table></section>';
		}
		echo '</div><p class="description">' . esc_html__( 'Booked counts enquiries marked "Booked" in the inbox. Where they came from is the first page and campaign of each visit, as recorded with each enquiry.', 'journeyline' ) . '</p></div>';
	}

	/**
	 * The report as a CSV download.
	 */
	public static function csv() {
		check_admin_referer( 'journeyline_report_csv' );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		$a = self::args();
		if ( ! in_array( $a['tab'], array( 'departures', 'enquiries' ), true ) ) {
			/**
			 * An add-on tab's CSV: a list of rows, the first being the headings.
			 *
			 * @param array $rows Rows.
			 * @param array $a    Filters.
			 */
			$rows = (array) apply_filters( 'journeyline_report_csv_rows', array(), $a );
			Inbox::send_csv( $a['tab'] . '-' . wp_date( 'Y-m-d' ) . '.csv', $rows );
			return;
		}
		if ( 'departures' === $a['tab'] ) {
			list( $head, $rows ) = self::departures( $a );
			$out = array( $head );
			foreach ( $rows as $r ) {
				$out[] = array( $r['trip'], $r['start'], $r['status'], $r['sold'], $r['total'], $r['full'], $r['min'] ? __( 'Yes', 'journeyline' ) : __( 'Not yet', 'journeyline' ), $r['by'], $r['price'] ? $r['price'] : '', $r['value'] );
			}
			Inbox::send_csv( 'departures-' . wp_date( 'Y-m-d' ) . '.csv', $out );
			return;
		}
		$out = array( array( __( 'Report', 'journeyline' ), __( 'Label', 'journeyline' ), __( 'Enquiries', 'journeyline' ), __( 'Booked', 'journeyline' ) ) );
		$sec = self::sections();
		foreach ( self::enquiries( $a ) as $section => $list ) {
			foreach ( $list as $label => $n ) {
				$out[] = array( $sec[ $section ], (string) $label, $n[0], $n[1] );
			}
		}
		Inbox::send_csv( 'enquiries-report-' . wp_date( 'Y-m-d' ) . '.csv', $out );
	}

	/* ---------------------------------------------------------------- Emails */

	/**
	 * Keep the two scheduled jobs in step with the settings: the summary on Monday mornings,
	 * reminders every morning, at 8 in the site's time zone.
	 */
	public static function schedule() {
		$monday = new \DateTime( 'monday 08:00', wp_timezone() );
		if ( $monday->getTimestamp() < time() ) {
			$monday->modify( '+1 week' );
		}
		$weekly = wp_next_scheduled( self::WEEKLY );
		if ( Settings::get( 'weekly_email' ) && ! $weekly ) {
			wp_schedule_event( $monday->getTimestamp(), 'weekly', self::WEEKLY );
		} elseif ( ! Settings::get( 'weekly_email' ) && $weekly ) {
			wp_clear_scheduled_hook( self::WEEKLY );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			$morning = new \DateTime( 'today 08:00', wp_timezone() );
			if ( $morning->getTimestamp() < time() ) {
				$morning->modify( '+1 day' );
			}
			wp_schedule_event( $morning->getTimestamp(), 'daily', self::DAILY );
		}
	}

	/**
	 * Where the team's emails go.
	 *
	 * @return string
	 */
	private static function team_email() {
		return (string) Settings::get( 'enquiry_email' ) ?: (string) get_option( 'admin_email' );
	}

	/**
	 * A plain, readable HTML email.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $body    HTML, already escaped.
	 * @return bool
	 */
	private static function mail( $to, $subject, $body ) {
		$html = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1e1e1e;max-width:600px">' . $body
			/* translators: %s: site name */
			. '<p style="color:#646970;font-size:13px;margin-top:24px">' . esc_html( sprintf( __( 'Sent by Journeyline on %s.', 'journeyline' ), Seo::plain( get_bloginfo( 'name' ) ) ) ) . '</p></div>';
		Email::sender( true );
		$ok = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
		Email::sender( false );
		return $ok;
	}

	/**
	 * The weekly summary.
	 *
	 * @param bool $force Send even when switched off (the "Send one now" button).
	 * @return bool
	 */
	public static function weekly( $force = false ) {
		if ( ! $force && ! Settings::get( 'weekly_email' ) ) {
			return false;
		}
		$f    = self::figures();
		$body = '<h2 style="font-size:20px;margin:0 0 12px">' . esc_html__( 'This week', 'journeyline' ) . '</h2><ul style="padding-left:20px">';
		foreach ( self::lines( $f ) as $l ) {
			$body .= '<li style="margin-bottom:6px' . ( $l[2] ? ';font-weight:600' : '' ) . '"><a href="' . esc_url( $l[1] ) . '" style="color:inherit">' . esc_html( $l[0] ) . '</a></li>';
		}
		$body .= '</ul>';
		if ( $f['next'] ) {
			$body .= '<h3 style="font-size:16px;margin:20px 0 8px">' . esc_html__( 'Next departures', 'journeyline' ) . '</h3><table style="border-collapse:collapse;width:100%">';
			foreach ( $f['next'] as $d ) {
				$l     = self::departure_line( $d );
				$body .= '<tr><td style="padding:6px 8px 6px 0;border-bottom:1px solid #ddd">' . esc_html( $l[0] ) . '<br><span style="color:#646970">' . esc_html( $l[1] ) . '</span></td><td style="padding:6px 0;border-bottom:1px solid #ddd">' . esc_html( $l[2] ) . '<br><span style="color:#646970">' . esc_html( $l[3] ) . '</span></td></tr>';
			}
			$body .= '</table>';
		}
		/**
		 * Add to the weekly summary email (HTML, escaped).
		 *
		 * @param string $html  Extra HTML.
		 * @param array  $f     Figures.
		 */
		$body .= (string) apply_filters( 'journeyline_weekly_summary_extra', '', $f );
		$body .= '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ) ) . '">' . esc_html__( 'See the reports', 'journeyline' ) . '</a></p>';
		/* translators: %s: site name */
		return self::mail( self::team_email(), sprintf( __( 'Your week at %s', 'journeyline' ), Seo::plain( get_bloginfo( 'name' ) ) ), $body );
	}

	/**
	 * "Email me this week's summary now", from the Reports page.
	 */
	public static function send_now() {
		check_admin_referer( 'journeyline_send_summary' );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		$ok = self::weekly( true );
		wp_safe_redirect( add_query_arg( 'journeyline_sent', $ok ? 1 : 0, admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Morning reminders: one email to each person with follow-ups due, listing them. Each
	 * reminder date is emailed once.
	 *
	 * @return int Emails sent.
	 */
	public static function reminders() {
		$ids = get_posts( array_merge( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => 200, 'fields' => 'ids' ), Inbox::status_query( 'due' ) ) );
		$by  = array();
		foreach ( $ids as $id ) {
			$due = (string) get_post_meta( $id, 'jrnl_follow_up', true );
			if ( get_post_meta( $id, 'jrnl_follow_up_sent', true ) === $due ) {
				continue;
			}
			$owner = get_userdata( (int) get_post_meta( $id, 'jrnl_owner', true ) );
			$to    = $owner ? $owner->user_email : self::team_email();
			$by[ $to ][] = $id;
		}
		$sent = 0;
		foreach ( $by as $to => $list ) {
			$body = '<p>' . esc_html( _n( 'This enquiry is due a follow-up:', 'These enquiries are due a follow-up:', count( $list ), 'journeyline' ) ) . '</p><ul style="padding-left:20px">';
			foreach ( $list as $id ) {
				$notes = array_filter( (array) get_post_meta( $id, 'jrnl_notes', true ), 'is_array' );
				$last  = $notes ? end( $notes ) : null;
				$body .= '<li style="margin-bottom:8px"><a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">' . esc_html( Seo::plain( (string) get_post_field( 'post_title', $id ) ) ) . '</a>' . ( $last ? '<br><span style="color:#646970">' . esc_html( wp_trim_words( (string) ( $last['text'] ?? '' ), 30 ) ) . '</span>' : '' ) . '</li>';
			}
			$body .= '</ul>';
			/* translators: %d: number of enquiries */
			if ( self::mail( $to, sprintf( _n( '%d enquiry to follow up today', '%d enquiries to follow up today', count( $list ), 'journeyline' ), count( $list ) ), $body ) ) {
				++$sent;
				foreach ( $list as $id ) {
					update_post_meta( $id, 'jrnl_follow_up_sent', (string) get_post_meta( $id, 'jrnl_follow_up', true ) );
				}
			}
		}
		return $sent;
	}
}
