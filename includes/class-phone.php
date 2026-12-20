<?php
/**
 * Phone numbers with a country code: a country picker beside the number, so every number your
 * team gets starts with + and its code, and WhatsApp links to it work. The codes come from
 * includes/data/calling-codes.php.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Phone.
 */
final class Phone {

	/**
	 * Countries: code => [name, calling code], by name.
	 *
	 * @return array
	 */
	public static function countries() {
		static $list = null;
		if ( null === $list ) {
			$list = (array) require DIR . 'includes/data/calling-codes.php';
			uasort( $list, static fn( $a, $b ) => strcasecmp( remove_accents( $a[0] ), remove_accents( $b[0] ) ) );
			/**
			 * The countries offered in the phone field's picker.
			 *
			 * @param array $list Two-letter country code => [name, calling code such as +44].
			 */
			$list = (array) apply_filters( 'journeyline_phone_countries', $list );
		}
		return $list;
	}

	/**
	 * The country chosen first: the one set in Settings, if any.
	 *
	 * @return string Two-letter code, or empty.
	 */
	public static function default_country() {
		$c = strtoupper( (string) Settings::get( 'phone_country' ) );
		return isset( self::countries()[ $c ] ) ? $c : '';
	}

	/**
	 * The picker and the number.
	 *
	 * @param string $name  Field name; the picker is sent as {name}_cc.
	 * @param string $id    The number box's ID (its label points at it).
	 * @param string $value Number as typed, or saved with its code.
	 * @param string $cc    Country chosen (two letters), or empty for the default.
	 * @param string $attrs More attributes for the number box (already escaped).
	 * @return string
	 */
	public static function field( $name, $id, $value = '', $cc = '', $attrs = '' ) {
		$cc   = strtoupper( (string) $cc );
		$cc   = isset( self::countries()[ $cc ] ) ? $cc : self::default_country();
		$o    = '<span class="jl-phone"><select name="' . esc_attr( $name ) . '_cc" id="' . esc_attr( $id ) . '-cc" aria-label="' . esc_attr__( 'Country code', 'journeyline' ) . '" autocomplete="tel-country-code">';
		$o   .= '<option value="">' . esc_html__( 'Code', 'journeyline' ) . '</option>';
		foreach ( self::countries() as $k => $c ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $cc, $k, false ) . '>' . esc_html( $c[1] . ' ' . $c[0] ) . '</option>';
		}
		$o .= '</select><input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="tel" autocomplete="tel-national" inputmode="tel" value="' . esc_attr( (string) $value ) . '"' . $attrs . '></span>';
		return $o;
	}

	/**
	 * The number with its country code: "+92 300 1234567". A number already starting with + (or 00)
	 * keeps its own code; without a country, the number is kept as typed.
	 *
	 * @param string $number As typed.
	 * @param string $cc     Country chosen (two letters).
	 * @return string
	 */
	public static function join( $number, $cc ) {
		$number = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $number ) ) );
		if ( '' === $number ) {
			return '';
		}
		if ( str_starts_with( $number, '00' ) ) {
			$number = '+' . substr( $number, 2 );
		}
		if ( str_starts_with( $number, '+' ) ) {
			return mb_substr( $number, 0, 40 );
		}
		$c = self::countries()[ strtoupper( (string) $cc ) ] ?? null;
		if ( ! $c ) {
			return mb_substr( $number, 0, 40 );
		}
		// Drop the trunk 0 dialled inside the country, as in 0300 for Pakistan. Italy, San Marino and
		// Vatican City keep it in international numbers.
		$local = in_array( strtoupper( (string) $cc ), array( 'IT', 'SM', 'VA' ), true ) ? $number : ltrim( $number, '0 ' );
		return mb_substr( $c[1] . ' ' . $local, 0, 40 );
	}
}
