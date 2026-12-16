<?php
/**
 * Repeat this departure: adds more dates like the one being edited, every so many weeks, or each
 * month on the same date or the same weekday ("the first Sunday"). Each new date copies the price,
 * the seats and the length, and keeps the same gap to its book-by date. Nothing else is copied, so
 * no new date starts with guests on it.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Repeating departures.
 */
final class Repeat {

	const NONCE = 'journeyline_repeat_nonce';
	const MOST  = 60;

	/**
	 * What the last press did: added, skipped.
	 *
	 * @var array|null
	 */
	private static $done = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . Content_Types::DEPARTURE, array( __CLASS__, 'box' ), 20 );
		add_action( 'save_post_' . Content_Types::DEPARTURE, array( __CLASS__, 'save' ), 20 ); // After the departure's own fields are saved.
		add_action( 'wp_ajax_journeyline_repeat', array( __CLASS__, 'preview' ) );
		add_filter( 'redirect_post_location', array( __CLASS__, 'after_save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Which weekday of the month a date is: 1 to 5.
	 *
	 * @param string $date Y-m-d.
	 * @return int
	 */
	private static function nth( $date ) {
		return (int) ceil( (int) substr( $date, 8, 2 ) / 7 );
	}

	/**
	 * The ways to repeat that make sense for a first day: key => label.
	 *
	 * @param string $start Y-m-d.
	 * @return array
	 */
	public static function patterns( $start ) {
		$time = strtotime( $start . ' 12:00' );
		$day  = wp_date( 'l', $time );
		$nths = array( 1 => __( 'first', 'journeyline' ), 2 => __( 'second', 'journeyline' ), 3 => __( 'third', 'journeyline' ), 4 => __( 'fourth', 'journeyline' ) );
		$out  = array(
			/* translators: %s: weekday */
			'week'  => sprintf( __( 'weeks, on a %s', 'journeyline' ), $day ),
			/* translators: %s: day of the month, such as 14 */
			'month' => sprintf( __( 'months, on day %s', 'journeyline' ), wp_date( 'j', $time ) ),
		);
		$n    = self::nth( $start );
		if ( $n < 5 ) {
			/* translators: 1: first, second, third or fourth, 2: weekday */
			$out['nth'] = sprintf( __( 'months, on the %1$s %2$s', 'journeyline' ), $nths[ $n ], $day );
		}
		if ( (int) substr( $start, 8, 2 ) + 7 > (int) gmdate( 't', $time ) ) {
			/* translators: %s: weekday */
			$out['last'] = sprintf( __( 'months, on the last %s', 'journeyline' ), $day );
		}
		return $out;
	}

	/**
	 * The dates a pattern gives, after the first one.
	 *
	 * @param string $start   First day of the departure being repeated (Y-m-d).
	 * @param string $pattern week, month, nth or last.
	 * @param int    $every   Every so many weeks or months.
	 * @param int    $count   How many dates to add.
	 * @return string[] Y-m-d.
	 */
	public static function dates( $start, $pattern, $every, $count ) {
		$every = max( 1, min( 52, (int) $every ) );
		$count = max( 1, min( self::MOST, (int) $count ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! isset( self::patterns( $start )[ $pattern ] ) ) {
			return array();
		}
		$utc   = new \DateTimeZone( 'UTC' );
		$first = new \DateTimeImmutable( $start, $utc );
		$names = array( 1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth' );
		$out   = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			if ( 'week' === $pattern ) {
				$d = $first->modify( '+' . ( 7 * $every * $i ) . ' days' );
			} else {
				$month = $first->modify( 'first day of this month' )->modify( '+' . ( $every * $i ) . ' months' );
				if ( 'month' === $pattern ) { // Day 31 in a shorter month is its last day.
					$d = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), min( (int) $first->format( 'j' ), (int) $month->format( 't' ) ) );
				} else {
					$d = $month->modify( ( 'last' === $pattern ? 'last' : $names[ self::nth( $start ) ] ) . ' ' . strtolower( $first->format( 'l' ) ) . ' of this month' );
				}
			}
			$out[] = $d->format( 'Y-m-d' );
		}
		return $out;
	}

	/**
	 * First days a trip already has a departure on (cancelled ones too, so they aren't added twice).
	 *
	 * @param int $trip Trip.
	 * @return string[]
	 */
	private static function taken( $trip ) {
		$ids = get_posts(
			array(
				'post_type'      => Content_Types::DEPARTURE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => 'jrnl_trip_id', 'value' => (int) $trip, 'type' => 'NUMERIC' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one trip's dates, when the button is pressed.
			)
		);
		return array_map( static fn( $id ) => (string) get_post_meta( $id, 'jrnl_start', true ), $ids );
	}

	/**
	 * The box, once the departure has been saved with a trip and a first day.
	 *
	 * @param \WP_Post $post Departure.
	 */
	public static function box( $post ) {
		if ( 'auto-draft' !== $post->post_status ) {
			add_meta_box( 'journeyline-repeat', __( 'Repeat this departure', 'journeyline' ), array( __CLASS__, 'render' ), Content_Types::DEPARTURE, 'normal', 'default' );
		}
	}

	/**
	 * Draw the box.
	 *
	 * @param \WP_Post $post Departure.
	 */
	public static function render( $post ) {
		$start = (string) get_post_meta( $post->ID, 'jrnl_start', true );
		if ( '' === $start || ! get_post_meta( $post->ID, 'jrnl_trip_id', true ) ) {
			echo '<p>' . esc_html__( 'Choose the trip and the first day above, save, and you can add more dates like this one here.', 'journeyline' ) . '</p>';
			return;
		}
		wp_nonce_field( 'journeyline_repeat', self::NONCE );
		echo '<p>' . esc_html__( 'Add more dates like this one. Each copies the price, seats, length and the time between the book-by date and the first day. A date this trip already has is left out.', 'journeyline' ) . '</p>';
		echo '<p id="jl-repeat"><label>' . esc_html__( 'Every', 'journeyline' ) . ' <input type="number" name="jl_repeat_every" value="1" min="1" max="52" step="1" class="small-text"></label> ';
		echo '<label><span class="screen-reader-text">' . esc_html__( 'How it repeats', 'journeyline' ) . '</span><select name="jl_repeat_pattern">';
		foreach ( self::patterns( $start ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> ';
		/* translators: %d: the most that can be added at once */
		echo '<label>' . esc_html__( 'How many more dates', 'journeyline' ) . ' <input type="number" name="jl_repeat_count" value="6" min="1" max="' . esc_attr( (string) self::MOST ) . '" step="1" class="small-text"></label></p>';
		echo '<p><label><input type="radio" name="jl_repeat_status" value="publish" checked> ' . esc_html__( 'Show them on the site straight away', 'journeyline' ) . '</label><br><label><input type="radio" name="jl_repeat_status" value="draft"> ' . esc_html__( 'Save them as drafts, to check first', 'journeyline' ) . '</label></p>';
		echo '<div id="jl-repeat-dates" aria-live="polite">' . wp_kses_post( self::list_html( $post->ID, 'week', 1, 6 ) ) . '</div>';
		echo '<p><button type="submit" name="jl_repeat" value="1" class="button button-primary">' . esc_html__( 'Add these dates', 'journeyline' ) . '</button></p>';
		$js = '(function(){var b=document.getElementById("jl-repeat"),o=document.getElementById("jl-repeat-dates"),n=document.getElementById(' . wp_json_encode( self::NONCE ) . '),t;if(!b||!window.ajaxurl){return;}b.addEventListener("input",function(){clearTimeout(t);t=setTimeout(function(){var d=new FormData();d.append("action","journeyline_repeat");d.append("nonce",n.value);d.append("id",' . (int) $post->ID . ');["every","pattern","count"].forEach(function(k){d.append(k,b.querySelector("[name=jl_repeat_"+k+"]").value);});fetch(ajaxurl,{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(r){if(r&&r.success){o.innerHTML=r.data;}});},250);});})();';
		wp_print_inline_script_tag( $js );
	}

	/**
	 * The dates that would be added, as a list.
	 *
	 * @param int    $id      Departure.
	 * @param string $pattern Pattern.
	 * @param int    $every   Every.
	 * @param int    $count   Count.
	 * @return string
	 */
	private static function list_html( $id, $pattern, $every, $count ) {
		$dates = self::dates( (string) get_post_meta( $id, 'jrnl_start', true ), $pattern, $every, $count );
		$taken = self::taken( (int) get_post_meta( $id, 'jrnl_trip_id', true ) );
		$o     = '<ul style="columns:14em;margin:0">';
		foreach ( $dates as $d ) {
			$text = esc_html( wp_date( 'D j M Y', strtotime( $d . ' 12:00' ) ) );
			$o   .= '<li>' . ( in_array( $d, $taken, true ) ? '<s>' . $text . '</s> ' . esc_html__( '(already there)', 'journeyline' ) : $text ) . '</li>';
		}
		return $o . '</ul>';
	}

	/**
	 * The list again, when the choices change.
	 */
	public static function preview() {
		check_ajax_referer( 'journeyline_repeat', 'nonce' );
		$id = absint( $_POST['id'] ?? 0 );
		if ( Content_Types::DEPARTURE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::list_html( $id, sanitize_key( wp_unslash( $_POST['pattern'] ?? '' ) ), absint( $_POST['every'] ?? 1 ), absint( $_POST['count'] ?? 1 ) ) );
	}

	/**
	 * Add the dates.
	 *
	 * @param int    $id      Departure to repeat.
	 * @param string $pattern Pattern.
	 * @param int    $every   Every.
	 * @param int    $count   Count.
	 * @param string $status  publish or draft.
	 * @return array added (departure IDs), skipped (count).
	 */
	public static function add( $id, $pattern, $every, $count, $status = 'publish' ) {
		$get   = static fn( $k ) => get_post_meta( $id, $k, true );
		$start = (string) $get( 'jrnl_start' );
		$trip  = (int) $get( 'jrnl_trip_id' );
		$gap   = static fn( $date ) => $date ? (int) round( ( strtotime( $date . ' UTC' ) - strtotime( $start . ' UTC' ) ) / DAY_IN_SECONDS ) : null;
		$end   = $gap( (string) $get( 'jrnl_end' ) );
		$by    = $gap( (string) $get( 'jrnl_book_by' ) );
		$taken = self::taken( $trip );
		$out   = array( 'added' => array(), 'skipped' => 0 );
		if ( ! Fields::can_use_trip( $trip ) ) { // The new dates carry the trip's name.
			return $out;
		}
		// This press's fields belong to the departure being edited, not to the new ones.
		remove_action( 'save_post_' . Content_Types::DEPARTURE, array( Fields::class, 'save_departure' ), 10 );
		remove_action( 'save_post_' . Content_Types::DEPARTURE, array( __CLASS__, 'save' ), 20 );
		foreach ( self::dates( $start, $pattern, $every, $count ) as $date ) {
			if ( in_array( $date, $taken, true ) ) {
				++$out['skipped'];
				continue;
			}
			$move = static fn( $days ) => null === $days ? '' : gmdate( 'Y-m-d', strtotime( $date . ' ' . sprintf( '%+d', $days ) . ' days UTC' ) );
			$meta = array(
				'jrnl_trip_id'      => $trip,
				'jrnl_start'        => $date,
				'jrnl_end'          => $move( $end ),
				'jrnl_book_by'      => $move( $by ),
				'jrnl_price'        => (float) $get( 'jrnl_price' ),
				'jrnl_seats_total'  => (int) $get( 'jrnl_seats_total' ),
				'jrnl_seats_booked' => 0,
				'jrnl_closed'       => false,
				'jrnl_cancelled'    => false,
			);
			if ( (float) $get( 'jrnl_price_was' ) > 0 ) {
				$meta['jrnl_price_was'] = (float) $get( 'jrnl_price_was' );
			}
			/**
			 * What a repeated departure starts with.
			 *
			 * @param array  $meta Fields.
			 * @param int    $id   The departure being repeated.
			 * @param string $date The new first day.
			 */
			$meta = (array) apply_filters( 'journeyline_repeat_fields', $meta, $id, $date );
			$new  = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => Content_Types::DEPARTURE,
						'post_status' => 'draft' === $status ? 'draft' : 'publish',
						'post_title'  => get_post_field( 'post_title', $trip ) . ' · ' . wp_date( get_option( 'date_format' ), strtotime( $date . ' 12:00' ) ),
						'meta_input'  => $meta,
					)
				),
				true
			);
			if ( ! is_wp_error( $new ) ) {
				$out['added'][] = (int) $new;
			}
		}
		add_action( 'save_post_' . Content_Types::DEPARTURE, array( Fields::class, 'save_departure' ), 10, 2 );
		add_action( 'save_post_' . Content_Types::DEPARTURE, array( __CLASS__, 'save' ), 20 );
		return $out;
	}

	/**
	 * "Add these dates" was pressed.
	 *
	 * @param int $id Departure.
	 */
	public static function save( $id ) {
		// Saving a departure also saves its title, which comes through here a second time.
		if ( null !== self::$done || empty( $_POST['jl_repeat'] ) || ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), 'journeyline_repeat' ) ) {
			return;
		}
		$type = get_post_type_object( Content_Types::DEPARTURE );
		if ( wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( $type->cap->publish_posts ) ) {
			return;
		}
		self::$done = self::add( $id, sanitize_key( wp_unslash( $_POST['jl_repeat_pattern'] ?? '' ) ), absint( $_POST['jl_repeat_every'] ?? 1 ), absint( $_POST['jl_repeat_count'] ?? 1 ), 'draft' === sanitize_key( wp_unslash( $_POST['jl_repeat_status'] ?? '' ) ) ? 'draft' : 'publish' );
	}

	/**
	 * Say what happened, after the page reloads.
	 *
	 * @param string $url Where WordPress goes next.
	 * @return string
	 */
	public static function after_save( $url ) {
		return self::$done ? add_query_arg( array( 'jl_repeated' => count( self::$done['added'] ), 'jl_skipped' => self::$done['skipped'] ), remove_query_arg( 'message', $url ) ) : $url;
	}

	/**
	 * The message.
	 */
	public static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( ! isset( $_GET['jl_repeated'] ) ) {
			return;
		}
		$n    = absint( $_GET['jl_repeated'] );
		$skip = absint( $_GET['jl_skipped'] ?? 0 );
		// phpcs:enable
		/* translators: %d: dates */
		$text = sprintf( _n( '%d date added.', '%d dates added.', $n, 'journeyline' ), $n );
		if ( $skip ) {
			/* translators: %d: dates */
			$text .= ' ' . sprintf( _n( '%d was there already.', '%d were there already.', $skip, 'journeyline' ), $skip );
		}
		echo '<div class="notice notice-' . ( $n ? 'success' : 'warning' ) . ' is-dismissible"><p>' . esc_html( $text ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::DEPARTURE ) ) . '">' . esc_html__( 'See all departures', 'journeyline' ) . '</a></p></div>';
	}
}
