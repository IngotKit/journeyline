<?php
/**
 * Hold my seat: when a guest asks about a date that is open, they can ask you to hold their seats
 * for a while, with no payment. Held seats count as taken (not towards "Guaranteed") until the hold
 * ends, you release it, or the enquiry is marked booked or lost. Off until switched on in Settings.
 *
 * The hold lives on the enquiry: jrnl_hold_dep, jrnl_hold_seats and jrnl_hold_until (Unix time).
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Holds.
 */
final class Holds {

	const NONCE = 'journeyline_hold';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'journeyline_seats_held', array( __CLASS__, 'seats_held' ), 10, 2 );
		add_filter( 'journeyline_enquiry_errors', array( __CLASS__, 'check' ), 10, 3 );
		add_action( 'journeyline_enquiry_received', array( __CLASS__, 'create' ), 5, 5 );
		add_filter( 'journeyline_enquiry_response', array( __CLASS__, 'response' ), 10, 2 );
		add_action( 'journeyline_enquiry_status', array( __CLASS__, 'status_changed' ), 10, 2 );
		add_action( 'admin_post_journeyline_hold', array( __CLASS__, 'admin_action' ) );
		add_action( 'add_meta_boxes_' . Content_Types::DEPARTURE, array( __CLASS__, 'departure_box' ) );
		add_action( 'journeyline_inbox_box', array( __CLASS__, 'enquiry_box' ) );
	}

	/**
	 * Whether holds are switched on.
	 *
	 * @return bool
	 */
	public static function on() {
		return (bool) Settings::get( 'hold_seats' );
	}

	/**
	 * How long a hold lasts, in hours.
	 *
	 * @return int
	 */
	public static function hours() {
		return max( 1, min( 168, (int) Settings::get( 'hold_hours' ) ) );
	}

	/**
	 * The enquiries holding seats on a departure now.
	 *
	 * @param int $dep Departure.
	 * @return int[]
	 */
	public static function active( $dep ) {
		return get_posts(
			array(
				'post_type'      => Enquiries::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few enquiries per departure.
					array( 'key' => 'jrnl_hold_dep', 'value' => (int) $dep ),
					array( 'key' => 'jrnl_hold_until', 'value' => time(), 'compare' => '>', 'type' => 'NUMERIC' ),
				),
			)
		);
	}

	/**
	 * Seats held on a departure, added to any the add-ons hold.
	 *
	 * @param int $held Seats held so far.
	 * @param int $dep  Departure.
	 * @return int
	 */
	public static function seats_held( $held, $dep ) {
		static $cache = array();
		if ( ! isset( $cache[ $dep ] ) ) {
			$cache[ $dep ] = 0;
			foreach ( self::active( $dep ) as $id ) {
				$cache[ $dep ] += (int) get_post_meta( $id, 'jrnl_hold_seats', true );
			}
		}
		return (int) $held + $cache[ $dep ];
	}

	/**
	 * How many seats a guest asked to hold, from the form.
	 *
	 * @param array $p    What the form sent.
	 * @param array $data Cleaned main fields.
	 * @return int 0 when no hold was asked for.
	 */
	private static function wanted( $p, $data ) {
		if ( empty( $p['hold'] ) || ! self::on() || empty( $data['departure'] ) ) {
			return 0;
		}
		$n = ! empty( $data['travellers'] ) ? (int) $data['travellers'] : absint( $p['hold_seats'] ?? 1 );
		return max( 1, $n );
	}

	/**
	 * Check a hold can be made before the enquiry is saved.
	 *
	 * @param array $errors Errors so far.
	 * @param array $data   Cleaned main fields.
	 * @param array $p      What the form sent.
	 * @return array
	 */
	public static function check( $errors, $data, $p ) {
		$n = self::wanted( $p, $data );
		if ( ! $n ) {
			return $errors;
		}
		$st = Departures::status( (int) $data['departure'] );
		if ( ! $st['bookable'] ) {
			$errors['hold'] = __( 'Seats can\'t be held on this date. Untick the hold and we\'ll reply about it.', 'journeyline' );
		} elseif ( $n > $st['seats_left'] ) {
			/* translators: %d: seats left */
			$errors['hold'] = sprintf( _n( 'Only %d seat is left on this date. Change the number of travellers, or untick the hold.', 'Only %d seats are left on this date. Change the number of travellers, or untick the hold.', $st['seats_left'], 'journeyline' ), $st['seats_left'] );
		}
		return $errors;
	}

	/**
	 * Make the hold once the enquiry is saved, and tell the guest.
	 *
	 * @param int    $id    Enquiry.
	 * @param array  $data  Main fields.
	 * @param array  $extra Extra details.
	 * @param string $form  Form name.
	 * @param array  $p     What the form sent.
	 */
	public static function create( $id, $data, $extra = array(), $form = '', $p = array() ) {
		$n = self::wanted( (array) $p, (array) $data );
		if ( ! $n ) {
			return;
		}
		$dep   = (int) $data['departure'];
		$until = time() + self::hours() * HOUR_IN_SECONDS;
		update_post_meta( $id, 'jrnl_hold_dep', $dep );
		update_post_meta( $id, 'jrnl_hold_seats', $n );
		update_post_meta( $id, 'jrnl_hold_until', $until );
		$details = (array) get_post_meta( $id, 'jrnl_details', true );
		$details[ __( 'Seats on hold', 'journeyline' ) ] = self::describe( $id );
		update_post_meta( $id, 'jrnl_details', $details );
		self::email_guest( $id );
	}

	/**
	 * "2 seats until 8 December 2026, 14:00".
	 *
	 * @param int $id Enquiry.
	 * @return string
	 */
	public static function describe( $id ) {
		$n = (int) get_post_meta( $id, 'jrnl_hold_seats', true );
		/* translators: 1: number of seats, 2: date and time */
		return sprintf( _n( '%1$d seat until %2$s', '%1$d seats until %2$s', $n, 'journeyline' ), $n, wp_date( 'j F Y, H:i', (int) get_post_meta( $id, 'jrnl_hold_until', true ) ) );
	}

	/**
	 * Whether an enquiry's hold is still on.
	 *
	 * @param int $id Enquiry.
	 * @return bool
	 */
	public static function holding( $id ) {
		return (int) get_post_meta( $id, 'jrnl_hold_until', true ) > time() && (int) get_post_meta( $id, 'jrnl_hold_dep', true );
	}

	/**
	 * Tell the guest their seats are held.
	 *
	 * @param int $id Enquiry.
	 */
	private static function email_guest( $id ) {
		$data = (array) get_post_meta( $id, 'jrnl_data', true );
		if ( empty( $data['email'] ) ) {
			return;
		}
		$dep   = (int) get_post_meta( $id, 'jrnl_hold_dep', true );
		$trip  = Seo::plain( get_post_field( 'post_title', (int) get_post_meta( $dep, 'jrnl_trip_id', true ) ) );
		$date  = wp_date( 'j F Y', strtotime( (string) get_post_meta( $dep, 'jrnl_start', true ) ) );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to    = (string) Settings::get( 'enquiry_email' );
		$to    = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		$lines = array(
			/* translators: %s: guest's first name */
			sprintf( __( 'Hello %s,', 'journeyline' ), strtok( (string) $data['name'], ' ' ) ),
			'',
			/* translators: 1: seats and until when, 2: trip, 3: date */
			sprintf( __( 'We are holding %1$s for you on %2$s, starting %3$s. There is nothing to pay to hold them.', 'journeyline' ), self::describe( $id ), $trip, $date ),
			'',
			__( 'We will be in touch about your questions. To keep your seats after that, just reply to this email. If you change your mind, there is nothing to do: the seats go back on sale when the hold ends.', 'journeyline' ),
			'',
			$site,
			home_url( '/' ),
		);
		/**
		 * Change the hold email before it is sent.
		 *
		 * @param array $mail Keys: subject, lines.
		 * @param int   $id   Enquiry ID.
		 */
		$mail = (array) apply_filters(
			'journeyline_hold_mail',
			array(
				/* translators: %s: trip */
				'subject' => sprintf( __( 'Your seats on %s are held', 'journeyline' ), $trip ),
				'lines'   => $lines,
			),
			$id
		);
		Email::send( (string) $data['email'], (string) $mail['subject'], implode( "\n", (array) $mail['lines'] ), array( 'Reply-To: ' . $site . ' <' . $to . '>' ) );
	}

	/**
	 * Tell the form the seats are held, for the thank-you message.
	 *
	 * @param array $body Response.
	 * @param int   $id   Enquiry.
	 * @return array
	 */
	public static function response( $body, $id ) {
		if ( self::holding( $id ) ) {
			/* translators: %s: seats and until when */
			$body['note'] = sprintf( __( 'We are holding %s for you. We have emailed you the details.', 'journeyline' ), self::describe( $id ) );
		}
		return $body;
	}

	/**
	 * Marking an enquiry booked or lost ends its hold: booked seats are counted by you, lost ones go back on sale.
	 *
	 * @param int    $id     Enquiry.
	 * @param string $status New status.
	 */
	public static function status_changed( $id, $status ) {
		if ( in_array( $status, array( 'booked', 'lost' ), true ) && self::holding( $id ) ) {
			self::release( $id );
		}
	}

	/**
	 * End a hold now.
	 *
	 * @param int $id Enquiry.
	 */
	public static function release( $id ) {
		update_post_meta( $id, 'jrnl_hold_until', time() - 1 );
	}

	/**
	 * Release or extend, from the dashboard.
	 */
	public static function admin_action() {
		$id = isset( $_GET['enquiry'] ) ? absint( $_GET['enquiry'] ) : 0;
		check_admin_referer( self::NONCE . $id );
		if ( ! current_user_can( 'edit_post', $id ) || Enquiries::TYPE !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t change this hold.', 'journeyline' ) );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( 'release' === $do ) {
			self::release( $id );
		} elseif ( 'extend' === $do && (int) get_post_meta( $id, 'jrnl_hold_dep', true ) ) {
			update_post_meta( $id, 'jrnl_hold_until', max( time(), (int) get_post_meta( $id, 'jrnl_hold_until', true ) ) + self::hours() * HOUR_IN_SECONDS );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : get_edit_post_link( $id, 'url' ) );
		exit;
	}

	/**
	 * A link to release or extend a hold.
	 *
	 * @param int    $id    Enquiry.
	 * @param string $do    release or extend.
	 * @param string $label Link text.
	 * @return string
	 */
	private static function link( $id, $do, $label ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_hold&do=' . $do . '&enquiry=' . $id ), self::NONCE . $id );
		return '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * The hold in the enquiry's follow-up box.
	 *
	 * @param \WP_Post $post Enquiry.
	 */
	public static function enquiry_box( $post ) {
		$dep = (int) get_post_meta( $post->ID, 'jrnl_hold_dep', true );
		if ( ! $dep ) {
			return;
		}
		echo '<p class="jl-hold"><b>' . esc_html__( 'Seats on hold', 'journeyline' ) . '</b><br>';
		if ( self::holding( $post->ID ) ) {
			echo esc_html( self::describe( $post->ID ) ) . '<br>';
			/* translators: %d: hours */
			echo wp_kses( self::link( $post->ID, 'extend', sprintf( __( 'Hold %d hours longer', 'journeyline' ), self::hours() ) ) . ' ' . self::link( $post->ID, 'release', __( 'Release now', 'journeyline' ) ), Blocks::allowed_html() );
		} else {
			echo esc_html__( 'The hold has ended.', 'journeyline' );
		}
		echo '</p>';
	}

	/**
	 * Seats on hold, on the departure's screen.
	 */
	public static function departure_box() {
		global $post;
		if ( $post && self::active( $post->ID ) ) {
			add_meta_box( 'journeyline-holds', __( 'Seats on hold', 'journeyline' ), array( __CLASS__, 'render_departure' ), Content_Types::DEPARTURE, 'side', 'high' );
		}
	}

	/**
	 * Draw the departure's holds.
	 *
	 * @param \WP_Post $post Departure.
	 */
	public static function render_departure( $post ) {
		echo '<ul>';
		foreach ( self::active( $post->ID ) as $id ) {
			$data = (array) get_post_meta( $id, 'jrnl_data', true );
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( (string) ( $data['name'] ?? '' ) ) . '</a><br><small>' . esc_html( self::describe( $id ) ) . '</small></li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Held seats count as taken until the hold ends, or the enquiry is marked booked or lost.', 'journeyline' ) . '</p>';
	}
}
