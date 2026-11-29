<?php
/**
 * Exchange rates, used only when you change your currency and ask for your prices to be converted.
 * Today's rates come from the free ExchangeRate-API service (no key needed), asked by your site's
 * server. Nothing about your site, your team or your guests is sent.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Today's rates (units of each currency per US dollar), kept for a few hours.
 */
final class Rates {

	const URL   = 'https://open.er-api.com/v6/latest/USD';
	const CACHE = 'journeyline_rates';
	const KEEP  = 6 * HOUR_IN_SECONDS;

	/**
	 * Today's rates, from the kept copy if it is recent.
	 *
	 * @return array|\WP_Error Keys: rates (code => per US$), at (text), fetched (time).
	 */
	public static function today() {
		$kept = get_option( self::CACHE );
		if ( is_array( $kept ) && ! empty( $kept['rates'] ) && ( time() - (int) $kept['fetched'] ) < self::KEEP ) {
			return $kept;
		}
		$res = wp_remote_get( self::URL, array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new \WP_Error( 'journeyline_rates', __( 'The exchange rate service didn\'t answer.', 'journeyline' ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || 'success' !== ( $data['result'] ?? '' ) || empty( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
			return new \WP_Error( 'journeyline_rates', __( 'The exchange rate service sent something unexpected.', 'journeyline' ) );
		}
		$rates = array( 'USD' => 1.0 );
		foreach ( Currencies::all() as $code => $cur ) {
			$r = $data['rates'][ $code ] ?? null;
			if ( is_numeric( $r ) && (float) $r > 0 && (float) $r < 1e7 ) {
				$rates[ $code ] = (float) $r;
			}
		}
		if ( count( $rates ) < 20 ) {
			return new \WP_Error( 'journeyline_rates', __( 'The exchange rate service sent too few rates.', 'journeyline' ) );
		}
		$out = array(
			'rates'   => $rates,
			'at'      => preg_replace( '/:\d\d \+0000$/', ' UTC', sanitize_text_field( (string) ( $data['time_last_update_utc'] ?? '' ) ) ),
			'fetched' => time(),
		);
		update_option( self::CACHE, $out, false );
		return $out;
	}

	/**
	 * How many of one currency make one of another, today.
	 *
	 * @param string $from Currency code.
	 * @param string $to   Currency code.
	 * @return float|\WP_Error
	 */
	public static function rate( $from, $to ) {
		if ( $from === $to ) {
			return 1.0;
		}
		$today = self::today();
		if ( is_wp_error( $today ) ) {
			return $today;
		}
		if ( empty( $today['rates'][ $from ] ) || empty( $today['rates'][ $to ] ) ) {
			return new \WP_Error( 'journeyline_rates', __( 'There is no rate for that currency today.', 'journeyline' ) );
		}
		return $today['rates'][ $to ] / $today['rates'][ $from ];
	}

	/**
	 * A converted amount, rounded to whole units.
	 *
	 * @param float $amount Amount.
	 * @param float $rate   Rate.
	 * @return int
	 */
	public static function convert( $amount, $rate ) {
		return (int) round( (float) $amount * (float) $rate );
	}
}
