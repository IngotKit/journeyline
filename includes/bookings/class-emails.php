<?php
/**
 * Booking emails: to the guest when they book (with how to pay), when a payment arrives and if
 * the booking is cancelled; to you for each booking and payment. (Reminders come with the Bookings
 * add-on.)
 * Plain text, replies go to your enquiry address.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Settings as Core;

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
final class Emails {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'journeyline_booking_created', array( __CLASS__, 'created' ) );
		add_action( 'journeyline_booking_payment', array( __CLASS__, 'payment' ), 10, 3 );
		add_action( 'journeyline_booking_cancelled', array( __CLASS__, 'cancelled' ) );
	}

	/**
	 * Your bookings address: the one in settings, else the enquiries address, else the site's admin email.
	 *
	 * @return string
	 */
	public static function company() {
		foreach ( array( 'booking_email', 'enquiry_email' ) as $key ) {
			$to = (string) Core::get( $key );
			if ( is_email( $to ) ) {
				return $to;
			}
		}
		return (string) get_option( 'admin_email' );
	}

	/**
	 * Where the team's emails about a booking go: the bookings address, and its trip's "Also tell" address.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function team( $b ) {
		return \Journeyline\Enquiries::also_tell( self::company(), (int) ( $b['trip'] ?? 0 ) );
	}

	/**
	 * The booking's summary lines.
	 *
	 * @param array $b Booking.
	 * @return array
	 */
	public static function summary( $b ) {
		if ( 'voucher' === ( $b['kind'] ?? '' ) ) {
			return array(
				/* translators: %s: reference */
				sprintf( __( 'Order reference: %s', 'journeyline' ), $b['ref'] ),
				(string) ( $b['lines'][0][0] ?? '' ),
				/* translators: %s: amount */
				sprintf( __( 'Paid so far: %s', 'journeyline' ), Connectors::money( $b['paid'] ) ),
			);
		}
		$lines = array(
			/* translators: %s: booking reference */
			sprintf( __( 'Booking reference: %s', 'journeyline' ), $b['ref'] ),
			/* translators: %s: trip */
			sprintf( __( 'Trip: %s', 'journeyline' ), Bookings::trip_name( $b ) ),
			/* translators: %s: date */
			sprintf( __( 'Departure: %s', 'journeyline' ), Bookings::date_text( $b ) ),
			'',
		);
		foreach ( (array) $b['lines'] as $l ) {
			$lines[] = $l[0] . ': ' . Connectors::money( $l[1] );
		}
		/* translators: %s: amount */
		$lines[] = sprintf( __( 'Total: %s', 'journeyline' ), Connectors::money( $b['total'] ) );
		/* translators: %s: amount */
		$lines[] = sprintf( __( 'Paid so far: %s', 'journeyline' ), Connectors::money( $b['paid'] ) );
		/**
		 * The payment schedule in booking emails, in place of the balance line (a payment plan's
		 * dates, for example). Empty for the usual balance line.
		 *
		 * @param array $plan Lines.
		 * @param array $b    Booking.
		 */
		$plan = in_array( $b['status'], array( 'paid', 'cancelled' ), true ) ? array() : (array) apply_filters( 'journeyline_booking_schedule', array(), $b );
		if ( $plan ) {
			if ( in_array( $b['status'], array( 'pending', 'expired' ), true ) ) {
				/* translators: %s: amount */
				$lines[] = sprintf( __( 'Deposit to pay now: %s', 'journeyline' ), Connectors::money( Form::due_now( $b ) ) );
			}
			$lines[] = '';
			$lines   = array_merge( $lines, $plan );
		} elseif ( in_array( $b['status'], array( 'pending', 'expired' ), true ) && empty( $b['in_full'] ) ) {
			/* translators: %s: amount */
			$lines[] = sprintf( __( 'Deposit to pay now: %s', 'journeyline' ), Connectors::money( Form::due_now( $b ) ) );
			$lines[] = empty( $b['due'] )
				/* translators: %s: amount */
				? sprintf( __( 'Then the balance: %s', 'journeyline' ), Connectors::money( (float) $b['balance'] ) )
				/* translators: 1: amount, 2: date */
				: sprintf( __( 'Then the balance: %1$s, due by %2$s', 'journeyline' ), Connectors::money( (float) $b['balance'] ), wp_date( 'j F Y', strtotime( (string) $b['due'] ) ) );
		} elseif ( $b['owing'] > 0 ) {
			$lines[] = ! empty( $b['due'] ) && 'pending' !== $b['status']
				/* translators: 1: amount, 2: date */
				? sprintf( __( 'Balance: %1$s, due by %2$s', 'journeyline' ), Connectors::money( $b['owing'] ), wp_date( 'j F Y', strtotime( (string) $b['due'] ) ) )
				/* translators: %s: amount */
				: sprintf( __( 'Still to pay: %s', 'journeyline' ), Connectors::money( $b['owing'] ) );
		}
		if ( ! empty( $b['local'] ) && 'cancelled' !== $b['status'] ) {
			$lines[] = '';
			$lines[] = __( 'To pay locally, not in the total above:', 'journeyline' );
			foreach ( (array) $b['local'] as $l ) {
				$lines[] = $l[0] . ': ' . Connectors::money( $l[1] );
			}
		}
		return $lines;
	}

	/**
	 * Send one email.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param array  $lines   Lines.
	 * @param bool   $guest   To the guest (replies come to you) or to you (replies go to the guest).
	 * @param array  $b       Booking.
	 */
	public static function send( $to, $subject, $lines, $guest, $b ) {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$headers = $guest ? array( 'Reply-To: ' . $site . ' <' . self::company() . '>' ) : array( 'Reply-To: ' . sanitize_text_field( (string) $b['name'] ) . ' <' . $b['email'] . '>' );
		if ( $guest ) {
			$lines[] = '';
			$lines[] = $site;
			$lines[] = home_url( '/' );
		}
		$args = array();
		if ( $guest && ! empty( $b['ref'] ) ) {
			$args['button'] = array( __( 'See your booking', 'journeyline' ), Bookings::view_url( $b ) ); // Where the booking page's address has a line of its own.
		}
		\Journeyline\Email::send( $to, '[' . $site . '] ' . $subject, implode( "\n", $lines ), $headers, array(), $args );
	}

	/**
	 * A new booking: how to pay for the guest, the details for you.
	 *
	 * @param array $b         Booking.
	 * @param bool  $team_too  Also tell your team (false when the team sends it again by hand).
	 */
	public static function created( $b, $team_too = true ) {
		$pay   = (array) get_post_meta( (int) $b['id'], 'jrnl_pay_now', true );
		$lines = array(
			/* translators: %s: guest name */
			sprintf( __( 'Hello %s,', 'journeyline' ), $b['name'] ),
			'',
			'voucher' === ( $b['kind'] ?? '' ) ? __( 'Thank you for your order. We email the voucher code as soon as your payment is through.', 'journeyline' ) : ( 'pending' !== $b['status'] ? __( 'Thank you for booking. Your gift voucher has paid the deposit, so your seats are confirmed.', 'journeyline' ) : __( 'Thank you for booking. Your seats are held while you pay; they are confirmed when your first payment arrives.', 'journeyline' ) ),
			'',
		);
		if ( ! empty( $pay['instructions'] ) ) {
			$lines[] = (string) $pay['instructions'];
			$lines[] = '';
		}
		$lines   = array_merge( $lines, self::summary( $b ) );
		$lines[] = '';
		/* translators: %s: link */
		$lines[] = sprintf( __( 'Your booking, and a way to pay: %s', 'journeyline' ), Bookings::view_url( $b ) );
		$agreed  = empty( $b['accepted'] ) ? array() : Terms::lines( $b );
		if ( $agreed ) {
			$lines = array_merge( $lines, array( '' ), $agreed );
			if ( ! empty( $b['accepted']['terms']['url'] ) ) {
				/* translators: %s: link to the booking terms */
				$lines[] = sprintf( __( 'The booking terms: %s', 'journeyline' ), $b['accepted']['terms']['url'] );
			}
		}
		/* translators: %s: booking reference */
		self::send( (string) $b['email'], sprintf( __( 'Your booking %s', 'journeyline' ), $b['ref'] ), $lines, true, $b );
		if ( ! $team_too ) {
			return;
		}

		$mine   = self::summary( $b );
		if ( ! empty( $b['source'] ) ) {
			/* translators: %s: where the guest came from */
			$mine[] = sprintf( __( 'Came from: %s', 'journeyline' ), \Journeyline\Inbox::source_label( (array) $b['source'] ) );
		}
		$mine[] = '';
		/* translators: 1: name, 2: email, 3: phone */
		$mine[] = sprintf( __( 'Guest: %1$s, %2$s %3$s', 'journeyline' ), $b['name'], $b['email'], (string) ( $b['phone'] ?? '' ) );
		if ( ! empty( $b['names'] ) ) {
			/* translators: %s: names */
			$mine[] = sprintf( __( 'Travellers: %s', 'journeyline' ), implode( ', ', (array) $b['names'] ) );
		}
		if ( ! empty( $b['needs'] ) ) {
			/* translators: %s: text */
			$mine[] = sprintf( __( 'Needs: %s', 'journeyline' ), (string) $b['needs'] );
		}
		$conn   = Connectors::find( (string) $b['connector'] );
		/* translators: %s: payment method */
		$mine[] = sprintf( __( 'Paying by: %s', 'journeyline' ), $conn ? $conn->name() : (string) $b['connector'] );
		$mine[] = '';
		$mine[] = admin_url( 'post.php?post=' . (int) $b['id'] . '&action=edit' );
		/* translators: 1: reference, 2: name */
		self::send( self::team( $b ), sprintf( __( 'New booking %1$s: %2$s', 'journeyline' ), $b['ref'], $b['name'] ), $mine, false, $b );
	}

	/**
	 * How to pay a balance or an instalment, when the guest chooses a way to pay with instructions
	 * (a bank transfer) on their booking page. The same details go out once an hour at most, so
	 * pressing the button again doesn't send them twice.
	 *
	 * @param array  $b            Booking.
	 * @param string $instructions The payment instructions.
	 * @param float  $amount       Amount to pay.
	 */
	public static function how_to_pay( $b, $instructions, $amount ) {
		$key = 'journeyline_howto_' . (int) $b['id'];
		if ( get_transient( $key ) === md5( $instructions ) ) {
			return;
		}
		set_transient( $key, md5( $instructions ), HOUR_IN_SECONDS );
		$lines   = array(
			/* translators: %s: guest name */
			sprintf( __( 'Hello %s,', 'journeyline' ), $b['name'] ),
			'',
			/* translators: %s: amount */
			sprintf( __( 'Here are the details for your payment of %s.', 'journeyline' ), Connectors::money( $amount ) ),
			'',
			$instructions,
			'',
		);
		$lines   = array_merge( $lines, self::summary( $b ) );
		$lines[] = '';
		$lines[] = Bookings::view_url( $b );
		/* translators: %s: booking reference */
		self::send( (string) $b['email'], sprintf( __( 'How to pay for booking %s', 'journeyline' ), $b['ref'] ), $lines, true, $b );
		/* translators: %s: amount */
		Bookings::log( (int) $b['id'], sprintf( __( 'Payment details for %s emailed to the guest.', 'journeyline' ), Connectors::money( $amount ) ) );
	}

	/**
	 * A payment or refund recorded.
	 *
	 * @param array  $b      Booking.
	 * @param float  $amount Amount.
	 * @param string $kind   payment or refund.
	 */
	public static function payment( $b, $amount, $kind ) {
		if ( 'voucher' === ( $b['kind'] ?? '' ) && 'payment' === $kind ) { // The voucher email follows.
			self::send( self::team( $b ), sprintf( /* translators: 1: amount, 2: reference */ __( 'Gift voucher paid: %1$s, %2$s', 'journeyline' ), Connectors::money( $amount ), $b['ref'] ), self::summary( $b ), false, $b );
			return;
		}
		if ( 'voucher' === ( $b['payments'][ count( $b['payments'] ) - 1 ]['method'] ?? '' ) && 'payment' === $kind ) { // A voucher used on the booking: the booking email says so.
			return;
		}
		$held = (int) get_post_meta( (int) $b['id'], 'jrnl_hold_until', true );
		$what = 'paid' === $b['status'] ? ' ' . __( 'Your trip is paid in full.', 'journeyline' ) : ( 'pending' === $b['status'] && $held > time()
			/* translators: 1: date, 2: amount */
			? ' ' . sprintf( __( 'Your seats are held until %1$s. Please pay the rest of the deposit, %2$s, by then.', 'journeyline' ), wp_date( 'j F Y', $held ), Connectors::money( Form::due_now( $b ) ) )
			: ' ' . __( 'Your seats are confirmed.', 'journeyline' ) );
		$lines = array(
			/* translators: %s: guest name */
			sprintf( __( 'Hello %s,', 'journeyline' ), $b['name'] ),
			'',
			'refund' === $kind
				/* translators: %s: amount */
				? sprintf( __( 'We have refunded %s to you. It can take a few days to reach your account.', 'journeyline' ), Connectors::money( $amount ) )
				/* translators: %s: amount */
				: sprintf( __( 'Thank you: we have received %s.', 'journeyline' ), Connectors::money( $amount ) ) . $what,
			'',
		);
		$lines   = array_merge( $lines, self::summary( $b ) );
		$lines[] = '';
		$lines[] = Bookings::view_url( $b );
		/* translators: %s: reference */
		self::send( (string) $b['email'], 'refund' === $kind ? sprintf( __( 'Refund for booking %s', 'journeyline' ), $b['ref'] ) : sprintf( __( 'Payment received for booking %s', 'journeyline' ), $b['ref'] ), $lines, true, $b );
		/* translators: 1: payment or refund, 2: amount, 3: reference */
		self::send( self::team( $b ), sprintf( __( '%1$s of %2$s on booking %3$s', 'journeyline' ), 'refund' === $kind ? __( 'Refund', 'journeyline' ) : __( 'Payment', 'journeyline' ), Connectors::money( $amount ), $b['ref'] ), self::summary( $b ), false, $b );
	}

	/**
	 * A cancelled booking.
	 *
	 * @param array $b Booking.
	 */
	public static function cancelled( $b ) {
		$lines = array(
			/* translators: %s: guest name */
			sprintf( __( 'Hello %s,', 'journeyline' ), $b['name'] ),
			'',
			/* translators: %s: reference */
			sprintf( __( 'Your booking %s has been cancelled. If you have paid anything, we will be in touch about it.', 'journeyline' ), $b['ref'] ),
		);
		/* translators: %s: reference */
		self::send( (string) $b['email'], sprintf( __( 'Booking %s cancelled', 'journeyline' ), $b['ref'] ), $lines, true, $b );
	}
}
