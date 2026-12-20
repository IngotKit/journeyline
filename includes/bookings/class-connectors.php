<?php
/**
 * Payment connectors: each one takes the guest to a payment service, or tells them how to pay,
 * and reports back when money has arrived. Card details are only ever entered on the payment
 * service's own pages, never on this site.
 *
 * Adding a payment service: extend Connector, then add it with the journeyline_bookings_connectors
 * filter. For example:
 *
 *     add_filter( 'journeyline_bookings_connectors', function ( $list ) {
 *         $list['safepay'] = new My_Safepay_Connector();
 *         return $list;
 *     } );
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Settings as Core;

defined( 'ABSPATH' ) || exit;

/**
 * The base every connector extends.
 */
abstract class Connector {

	/**
	 * Short ID, such as "stripe".
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Name in the dashboard, such as "Stripe".
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * What the guest sees as the choice, such as "Pay by card".
	 *
	 * @return string
	 */
	public function label() {
		return $this->get( 'label', $this->name() );
	}

	/**
	 * Its settings: key => [label, type (text, textarea, secret, checkbox), help].
	 *
	 * @return array
	 */
	public function fields() {
		return array();
	}

	/**
	 * One of its settings.
	 *
	 * @param string $key     Name.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function get( $key, $default = '' ) {
		$all = (array) get_option( 'journeyline_bookings_' . $this->id(), array() );
		return ( isset( $all[ $key ] ) && '' !== $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Whether it is set up well enough to offer to guests.
	 *
	 * @return bool
	 */
	public function ready() {
		return true;
	}

	/**
	 * Start a payment.
	 *
	 * @param array $b      Booking.
	 * @param float $amount Amount to pay now.
	 * @return array|\WP_Error Either 'redirect' => address, or 'instructions' => text.
	 */
	abstract public function pay( $b, $amount );

	/**
	 * The guest has come back from the payment service (on the booking page). Confirm the payment
	 * with the service and record it. Optional.
	 *
	 * @param array $b    Booking.
	 * @param array $args The address's query values.
	 */
	public function returned( $b, $args ) {}

	/**
	 * The payment service is telling the site about a payment (a "webhook"). Optional.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook( $req ) {
		return new \WP_Error( 'jlb_no_webhook', 'No webhook.', array( 'status' => 404 ) );
	}

	/**
	 * The address the payment service should send webhooks to.
	 *
	 * @return string
	 */
	public function webhook_url() {
		return rest_url( 'journeyline-bookings/v1/webhook/' . $this->id() );
	}

	/**
	 * The site's currency code.
	 *
	 * @return string
	 */
	protected function currency() {
		return (string) Core::get( 'currency' );
	}

	/**
	 * What the payment is for, as the guest will see it.
	 *
	 * @param array $b      Booking.
	 * @param float $amount Amount.
	 * @return string
	 */
	protected function description( $b, $amount ) {
		if ( 'voucher' === ( $b['kind'] ?? '' ) ) {
			/* translators: %s: reference */
			return sprintf( __( 'Gift voucher %s', 'journeyline' ), $b['ref'] );
		}
		/* translators: 1: booking reference, 2: trip, 3: date */
		return sprintf( __( 'Booking %1$s: %2$s, %3$s', 'journeyline' ), $b['ref'], Bookings::trip_name( $b ), Bookings::date_text( $b, 'j M Y' ) );
	}
}

/**
 * The connectors on offer.
 */
final class Connectors {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'init', array( __CLASS__, 'all' ), 0 ); // Connectors that listen for payment services' news set up their hooks now.
	}

	/**
	 * Every connector, set up or not.
	 *
	 * @return Connector[]
	 */
	public static function all() {
		static $list = null;
		if ( null === $list ) {
			$list = array(
				'bank'   => new Connector_Bank(),
				'stripe' => new Connector_Stripe(),
				'paypal' => new Connector_PayPal(),
			);
			/**
			 * Add or remove payment connectors (the Bookings add-on adds a payment link and
			 * WooCommerce, including WooPayments).
			 *
			 * @param Connector[] $list ID => connector.
			 */
			$list = array_filter( (array) apply_filters( 'journeyline_bookings_connectors', $list ), fn( $c ) => $c instanceof Connector );
		}
		return $list;
	}

	/**
	 * The ones switched on in settings and ready to use, in the order chosen.
	 *
	 * @param int $trip Trip, for the ways to pay offered on it (0 for every way the site offers).
	 * @return Connector[]
	 */
	public static function enabled( $trip = 0 ) {
		$all = self::all();
		$out = array();
		foreach ( (array) Pricing::get( 'connectors' ) as $id ) {
			if ( isset( $all[ $id ] ) && $all[ $id ]->ready() ) {
				$out[ $id ] = $all[ $id ];
			}
		}
		if ( $trip ) {
			/**
			 * The ways to pay offered on one trip (the Bookings add-on lets a trip offer only some).
			 *
			 * @param Connector[] $out  ID => connector, ready to use.
			 * @param int         $trip Trip ID, in the site's main language.
			 */
			$out = array_filter( (array) apply_filters( 'journeyline_trip_connectors', $out, \Journeyline\I18n::original( (int) $trip ) ), fn( $c ) => $c instanceof Connector );
		}
		return $out;
	}

	/**
	 * One connector.
	 *
	 * @param string $id ID.
	 * @return Connector|null
	 */
	public static function find( $id ) {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * The webhook address for every connector.
	 */
	public static function routes() {
		register_rest_route(
			'journeyline-bookings/v1',
			'/webhook/(?P<connector>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => function ( $req ) {
					$c = self::find( (string) $req['connector'] );
					return $c ? $c->webhook( $req ) : new \WP_Error( 'jlb_unknown', 'Unknown connector.', array( 'status' => 404 ) );
				},
				'permission_callback' => '__return_true', // Each connector checks the payment service's signature itself.
			)
		);
	}

	/**
	 * Money with the site's currency, as on the rest of the site.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$amount = round( (float) $amount, 2 );
		$label  = (string) Core::get( 'currency_label' );
		$digits = abs( $amount - round( $amount ) ) > 0.004 ? 2 : 0; // Pennies only when there are some.
		return ( $amount < 0 ? '−' : '' ) . $label . ( preg_match( '/[A-Za-z]$/', $label ) ? ' ' : '' ) . number_format_i18n( abs( $amount ), $digits );
	}
}
