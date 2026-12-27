<?php
/**
 * PayPal: the guest approves the payment on PayPal's pages (PayPal account or card), comes back,
 * and the site asks PayPal to complete ("capture") it, then records it. Refunds are made in
 * PayPal and recorded on the booking.
 *
 * Built from PayPal's Orders API v2 reference; test with your own PayPal sandbox app.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * PayPal connector.
 */
final class Connector_PayPal extends Connector {

	/**
	 * Currencies PayPal accepts, and those it counts in whole units.
	 */
	const CURRENCIES = array( 'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD' );
	const WHOLE      = array( 'HUF', 'JPY', 'TWD' );

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'paypal';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'PayPal';
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'label'   => array( __( 'Choice shown to guests', 'journeyline' ), 'text', __( 'For example: PayPal or card.', 'journeyline' ) ),
			'client'  => array( __( 'Client ID', 'journeyline' ), 'text', __( 'From PayPal Developer: Apps and Credentials, then your app.', 'journeyline' ) ),
			'secret'  => array( __( 'Secret', 'journeyline' ), 'secret', __( 'From the same app.', 'journeyline' ) ),
			'sandbox' => array( __( 'Sandbox (testing)', 'journeyline' ), 'checkbox', __( 'Tick while trying it out with PayPal sandbox accounts; untick to take real payments.', 'journeyline' ) ),
		);
	}

	/**
	 * Ready with keys and a currency PayPal accepts.
	 *
	 * @return bool
	 */
	public function ready() {
		return '' !== (string) $this->get( 'client' ) && '' !== (string) $this->get( 'secret' ) && in_array( strtoupper( $this->currency() ), self::CURRENCIES, true );
	}

	/**
	 * PayPal's address: sandbox or live.
	 *
	 * @return string
	 */
	private function base() {
		return $this->get( 'sandbox' ) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
	}

	/**
	 * An access token, kept until shortly before it expires.
	 *
	 * @return string|\WP_Error
	 */
	private function token() {
		$key   = 'journeyline_bookings_pp_' . md5( $this->base() . $this->get( 'client' ) );
		$token = get_transient( $key );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		$res  = wp_remote_post(
			$this->base() . '/v1/oauth2/token',
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $this->get( 'client' ) . ':' . $this->get( 'secret' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PayPal's sign-in format.
				'body'    => array( 'grant_type' => 'client_credentials' ),
			)
		);
		$data  = is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$token = self::clean_token( is_array( $data ) ? ( $data['access_token'] ?? '' ) : '' );
		if ( '' === $token ) {
			return new \WP_Error( 'jlb_paypal', __( 'PayPal didn\'t accept the Client ID and Secret.', 'journeyline' ) );
		}
		$seconds = is_numeric( $data['expires_in'] ?? null ) ? absint( $data['expires_in'] ) : HOUR_IN_SECONDS;
		set_transient( $key, $token, min( DAY_IN_SECONDS, max( MINUTE_IN_SECONDS, $seconds - 2 * MINUTE_IN_SECONDS ) ) );
		return $token;
	}

	/**
	 * An access token as PayPal sends it, or '' for anything else. Only the characters a bearer
	 * token can have (RFC 6750) are accepted.
	 *
	 * @param mixed $raw From PayPal's answer.
	 * @return string
	 */
	private static function clean_token( $raw ) {
		$token = is_string( $raw ) ? sanitize_text_field( $raw ) : '';
		return preg_match( '#^[A-Za-z0-9._~+/-]{1,4096}=*$#D', $token ) ? $token : '';
	}

	/**
	 * Call PayPal.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   Path.
	 * @param array|null $body   JSON body.
	 * @return array|\WP_Error Response, with its status code as _code.
	 */
	private function call( $method, $path, $body = null ) {
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = wp_remote_request(
			$this->base() . $path,
			array(
				'method'  => $method,
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => null === $body ? null : wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data          = (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data['_code'] = (int) wp_remote_retrieve_response_code( $res );
		return $data;
	}

	/**
	 * Amount as PayPal writes it.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function value( $amount ) {
		return in_array( strtoupper( $this->currency() ), self::WHOLE, true ) ? (string) (int) round( $amount ) : number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * Make a PayPal order and send the guest to approve it.
	 *
	 * @param array $b      Booking.
	 * @param float $amount Amount.
	 * @return array|\WP_Error
	 */
	public function pay( $b, $amount ) {
		$back  = Bookings::view_url( $b );
		$order = $this->call(
			'POST',
			'/v2/checkout/orders',
			array(
				'intent'              => 'CAPTURE',
				'purchase_units'      => array(
					array(
						'reference_id' => (string) $b['ref'],
						'custom_id'    => (string) $b['id'],
						'description'  => mb_substr( $this->description( $b, $amount ), 0, 127 ),
						'amount'       => array( 'currency_code' => strtoupper( $this->currency() ), 'value' => $this->value( $amount ) ),
					),
				),
				'application_context' => array(
					'brand_name'  => mb_substr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 0, 127 ),
					'user_action' => 'PAY_NOW',
					'return_url'  => add_query_arg( 'jlb_return', 'paypal', $back ),
					'cancel_url'  => $back,
				),
			)
		);
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		foreach ( (array) ( $order['links'] ?? array() ) as $link ) {
			if ( in_array( $link['rel'] ?? '', array( 'approve', 'payer-action' ), true ) ) {
				return array( 'redirect' => esc_url_raw( (string) ( $link['href'] ?? '' ), array( 'https' ) ) );
			}
		}
		return new \WP_Error( 'jlb_paypal', __( 'PayPal didn\'t return a payment page.', 'journeyline' ) );
	}

	/**
	 * The guest approved and came back: complete the payment with PayPal and record it.
	 *
	 * @param array $b    Booking.
	 * @param array $args Query values (PayPal adds token, the order ID).
	 */
	public function returned( $b, $args ) {
		$oid = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $args['token'] ?? '' ) );
		if ( '' === $oid ) {
			return;
		}
		$order = $this->call( 'POST', '/v2/checkout/orders/' . $oid . '/capture', new \stdClass() );
		if ( is_wp_error( $order ) ) {
			return;
		}
		if ( 'COMPLETED' !== ( $order['status'] ?? '' ) ) { // Already completed earlier, for example on a reload.
			$order = $this->call( 'GET', '/v2/checkout/orders/' . $oid );
			if ( is_wp_error( $order ) || 'COMPLETED' !== ( $order['status'] ?? '' ) ) {
				return;
			}
		}
		foreach ( (array) ( $order['purchase_units'] ?? array() ) as $unit ) {
			if ( (int) ( $unit['custom_id'] ?? $unit['payments']['captures'][0]['custom_id'] ?? 0 ) !== (int) $b['id'] ) {
				continue;
			}
			foreach ( (array) ( $unit['payments']['captures'] ?? array() ) as $cap ) {
				if ( 'COMPLETED' === ( $cap['status'] ?? '' ) && strtoupper( (string) ( $cap['amount']['currency_code'] ?? '' ) ) === strtoupper( $this->currency() ) ) {
					Bookings::record( (int) $b['id'], (float) ( $cap['amount']['value'] ?? 0 ), $this->id(), (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $cap['id'] ?? '' ) ), 'payment', 'PayPal' );
				}
			}
		}
	}
}
