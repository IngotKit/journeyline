<?php
/**
 * Stripe: cards, Apple Pay and Google Pay on Stripe's own Checkout page. The payment is confirmed
 * with Stripe when the guest comes back, and again by Stripe's signed message to this site (the
 * webhook), so a guest who closes the window before coming back is still recorded. Refunds made
 * in Stripe's dashboard are recorded on the booking too (charge.refunded).
 *
 * Built from Stripe's API reference (Checkout Sessions, webhooks); test with your own Stripe test keys.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * Stripe connector.
 */
final class Connector_Stripe extends Connector {

	const API = 'https://api.stripe.com/v1/';

	/**
	 * Currencies Stripe counts in whole units (no cents).
	 */
	const WHOLE = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'stripe';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Stripe';
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'label'  => array( __( 'Choice shown to guests', 'journeyline' ), 'text', __( 'For example: Pay by card.', 'journeyline' ) ),
			'secret' => array( __( 'Secret key', 'journeyline' ), 'secret', __( 'From Stripe\'s dashboard: Developers, then API keys. It starts with sk_test_ (for trying it out) or sk_live_.', 'journeyline' ) ),
			'whsec'  => array( __( 'Webhook signing secret', 'journeyline' ), 'secret', __( 'In Stripe: Developers, then Webhooks, then add an endpoint with the address below and the events checkout.session.completed and charge.refunded (so refunds made in Stripe show on the booking). Then paste its signing secret (whsec_...) here.', 'journeyline' ) ),
		);
	}

	/**
	 * Ready with a secret key.
	 *
	 * @return bool
	 */
	public function ready() {
		return (bool) preg_match( '/^(sk|rk)_(test|live)_/', (string) $this->get( 'secret' ) );
	}

	/**
	 * Amount in Stripe's smallest unit.
	 *
	 * @param float $amount Amount.
	 * @return int
	 */
	private function minor( $amount ) {
		return in_array( strtoupper( $this->currency() ), self::WHOLE, true ) ? (int) round( $amount ) : (int) round( $amount * 100 );
	}

	/**
	 * Back from Stripe's smallest unit.
	 *
	 * @param int $minor Amount.
	 * @return float
	 */
	private function major( $minor ) {
		return in_array( strtoupper( $this->currency() ), self::WHOLE, true ) ? (float) $minor : round( $minor / 100, 2 );
	}

	/**
	 * Call Stripe.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after /v1/.
	 * @param array  $body   Form fields.
	 * @return array|\WP_Error
	 */
	private function call( $method, $path, $body = array() ) {
		$res = wp_remote_request(
			self::API . $path,
			array(
				'method'  => $method,
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $this->get( 'secret' ) ),
				'body'    => 'POST' === $method ? $body : null,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 || ! is_array( $data ) ) {
			$msg = is_array( $data ) ? sanitize_text_field( (string) ( $data['error']['message'] ?? '' ) ) : '';
			return new \WP_Error( 'jlb_stripe', $msg ? $msg : __( 'Stripe didn\'t accept the payment request.', 'journeyline' ) );
		}
		return $data;
	}

	/**
	 * Make a Checkout Session and send the guest to it.
	 *
	 * @param array $b      Booking.
	 * @param float $amount Amount.
	 * @return array|\WP_Error
	 */
	public function pay( $b, $amount ) {
		$back    = Bookings::view_url( $b );
		$session = $this->call(
			'POST',
			'checkout/sessions',
			array(
				'mode'                                       => 'payment',
				'customer_email'                             => (string) $b['email'],
				'client_reference_id'                        => (string) $b['id'],
				'metadata[booking]'                          => (string) $b['id'],
				'metadata[reference]'                        => (string) $b['ref'],
				'line_items[0][quantity]'                    => 1,
				'line_items[0][price_data][currency]'        => strtolower( $this->currency() ),
				'line_items[0][price_data][unit_amount]'     => $this->minor( $amount ),
				'line_items[0][price_data][product_data][name]' => $this->description( $b, $amount ),
				'success_url'                                => add_query_arg( 'jlb_return', 'stripe', $back ) . '&session_id={CHECKOUT_SESSION_ID}',
				'cancel_url'                                 => $back,
			)
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		return empty( $session['url'] ) ? new \WP_Error( 'jlb_stripe', __( 'Stripe didn\'t return a payment page.', 'journeyline' ) ) : array( 'redirect' => esc_url_raw( (string) $session['url'], array( 'https' ) ) );
	}

	/**
	 * Record a paid Checkout Session for its booking.
	 *
	 * @param array $session Checkout Session.
	 * @return mixed The booking, a WP_Error, or null when there was nothing to record.
	 */
	private function settle( $session ) {
		$id = (int) ( $session['metadata']['booking'] ?? $session['client_reference_id'] ?? 0 );
		if ( $id && 'paid' === ( $session['payment_status'] ?? '' ) && strtoupper( (string) ( $session['currency'] ?? '' ) ) === strtoupper( $this->currency() ) ) {
			return Bookings::record( $id, $this->major( (int) ( $session['amount_total'] ?? 0 ) ), $this->id(), (string) preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $session['payment_intent'] ?? $session['id'] ?? '' ) ), 'payment', 'Stripe' );
		}
		return null;
	}

	/**
	 * A refund made in Stripe's dashboard: recorded on the booking that the payment belongs to.
	 * Stripe sends the charge's total refunded so far, so only the part not yet recorded is added,
	 * and each total is recorded once however often Stripe sends it.
	 *
	 * @param array $charge Charge.
	 * @return mixed The booking, a WP_Error, or null when there was nothing to record.
	 */
	private function refunded( $charge ) {
		global $wpdb;
		$intent = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $charge['payment_intent'] ?? '' ) );
		if ( '' === $intent || strtoupper( (string) ( $charge['currency'] ?? '' ) ) !== strtoupper( $this->currency() ) ) {
			return null;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'jrnl_payments' AND meta_value LIKE %s", '%' . $wpdb->esc_like( '"' . $intent . '"' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- only when Stripe reports a refund.
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$b = Bookings::get( $id );
			if ( ! $b || ! in_array( $intent, array_column( $b['payments'], 'reference' ), true ) ) {
				continue;
			}
			$done = 0.0;
			foreach ( $b['payments'] as $p ) {
				if ( 'refund' === ( $p['kind'] ?? '' ) && 0 === strpos( (string) ( $p['reference'] ?? '' ), 'refund-' . $intent . '-' ) ) {
					$done += (float) $p['amount'];
				}
			}
			$total = $this->major( (int) ( $charge['amount_refunded'] ?? 0 ) );
			$new   = round( $total - $done, 2 );
			if ( $new <= 0 ) {
				return null;
			}
			return Bookings::record( $id, $new, $this->id(), 'refund-' . $intent . '-' . (int) ( $charge['amount_refunded'] ?? 0 ), 'refund', __( 'Refunded in Stripe', 'journeyline' ) );
		}
		return null;
	}

	/**
	 * The guest is back: ask Stripe about the session, never trusting the address alone.
	 *
	 * @param array $b    Booking.
	 * @param array $args Query values.
	 */
	public function returned( $b, $args ) {
		$sid = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $args['session_id'] ?? '' ) );
		if ( '' === $sid ) {
			return;
		}
		$session = $this->call( 'GET', 'checkout/sessions/' . $sid );
		if ( ! is_wp_error( $session ) && (int) ( $session['metadata']['booking'] ?? 0 ) === (int) $b['id'] ) {
			$this->settle( $session );
		}
	}

	/**
	 * Stripe's signed message about a finished Checkout.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook( $req ) {
		$payload = (string) $req->get_body();
		$header  = (string) $req->get_header( 'stripe_signature' );
		if ( ! $this->signed( $payload, $header, (string) $this->get( 'whsec' ) ) ) {
			return new \WP_Error( 'jlb_signature', 'Bad signature.', array( 'status' => 400 ) );
		}
		update_option( Setup::STRIPE_SEEN, time(), false ); // For the Setup check: Stripe can reach the site.
		$event = json_decode( $payload, true );
		if ( is_array( $event ) && in_array( $event['type'] ?? '', array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			$res = $this->settle( (array) ( $event['data']['object'] ?? array() ) );
			if ( is_wp_error( $res ) && 'jlb_busy' === $res->get_error_code() ) {
				return $res; // 409: Stripe tries again shortly, so the payment isn't lost.
			}
		} elseif ( is_array( $event ) && 'charge.refunded' === ( $event['type'] ?? '' ) ) {
			$res = $this->refunded( (array) ( $event['data']['object'] ?? array() ) );
			if ( is_wp_error( $res ) && 'jlb_busy' === $res->get_error_code() ) {
				return $res;
			}
		}
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Check Stripe's signature: an HMAC of "time.payload" with the signing secret, made in the last five minutes.
	 *
	 * @param string $payload Raw body.
	 * @param string $header  Stripe-Signature header.
	 * @param string $secret  Signing secret.
	 * @param int    $now     Time now (for tests).
	 * @return bool
	 */
	public function signed( $payload, $header, $secret, $now = 0 ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$t    = 0;
		$sigs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 === count( $kv ) ) {
				if ( 't' === $kv[0] ) {
					$t = (int) $kv[1];
				} elseif ( 'v1' === $kv[0] ) {
					$sigs[] = $kv[1];
				}
			}
		}
		$now = $now ? $now : time();
		if ( ! $t || abs( $now - $t ) > 300 ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}
}
