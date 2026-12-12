<?php
/**
 * Bank transfer, or pay later: the guest gets your payment details and their reference, and you
 * record the payment when it arrives. Works in every country.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * Bank transfer connector.
 */
final class Connector_Bank extends Connector {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'bank';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return __( 'Bank transfer or pay later', 'journeyline' );
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'label'        => array( __( 'Choice shown to guests', 'journeyline' ), 'text', __( 'For example: Bank transfer.', 'journeyline' ) ),
			'instructions' => array( __( 'How to pay', 'journeyline' ), 'textarea', __( 'Your bank details, or how else guests can pay. Shown after booking and in the confirmation email, with the amount and the booking reference.', 'journeyline' ) ),
		);
	}

	/**
	 * Ready once there are instructions.
	 *
	 * @return bool
	 */
	public function ready() {
		return '' !== trim( (string) $this->get( 'instructions' ) );
	}

	/**
	 * The instructions, with the amount and reference.
	 *
	 * @param array $b      Booking.
	 * @param float $amount Amount.
	 * @return array
	 */
	public function pay( $b, $amount ) {
		return array(
			'instructions' => sprintf(
				/* translators: 1: amount, 2: booking reference, 3: the company's instructions */
				__( "Please pay %1\$s, quoting your booking reference %2\$s.\n\n%3\$s", 'journeyline' ),
				Connectors::money( $amount ),
				$b['ref'],
				(string) $this->get( 'instructions' )
			),
		);
	}
}
