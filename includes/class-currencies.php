<?php
/**
 * Currencies: every currency with a live exchange rate, with its English name and usual symbol.
 * Generated from the exchange rate service's list and the Unicode currency data; regenerate rather
 * than edit by hand.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * The list of currencies a site can price in.
 */
final class Currencies {

	/**
	 * Code => [name, symbol].
	 *
	 * @return array
	 */
	public static function all() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$list = array(
			'AED' => array( __( 'United Arab Emirates dirham', 'journeyline' ), 'AED' ),
			'AFN' => array( __( 'Afghan afghani', 'journeyline' ), 'AFN' ),
			'ALL' => array( __( 'Albanian lek', 'journeyline' ), 'ALL' ),
			'AMD' => array( __( 'Armenian dram', 'journeyline' ), 'AMD' ),
			'ANG' => array( __( 'Netherlands Antillean guilder', 'journeyline' ), 'ANG' ),
			'AOA' => array( __( 'Angolan kwanza', 'journeyline' ), 'AOA' ),
			'ARS' => array( __( 'Argentine peso', 'journeyline' ), 'ARS' ),
			'AUD' => array( __( 'Australian dollar', 'journeyline' ), 'A$' ),
			'AWG' => array( __( 'Aruban florin', 'journeyline' ), 'AWG' ),
			'AZN' => array( __( 'Azerbaijani manat', 'journeyline' ), 'AZN' ),
			'BAM' => array( __( 'Bosnia-Herzegovina Convertible mark', 'journeyline' ), 'BAM' ),
			'BBD' => array( __( 'Barbadian dollar', 'journeyline' ), 'BBD' ),
			'BDT' => array( __( 'Bangladeshi taka', 'journeyline' ), 'BDT' ),
			'BGN' => array( __( 'Bulgarian lev', 'journeyline' ), 'BGN' ),
			'BHD' => array( __( 'Bahraini dinar', 'journeyline' ), 'BHD' ),
			'BIF' => array( __( 'Burundian franc', 'journeyline' ), 'BIF' ),
			'BMD' => array( __( 'Bermudian dollar', 'journeyline' ), 'BMD' ),
			'BND' => array( __( 'Brunei dollar', 'journeyline' ), 'BND' ),
			'BOB' => array( __( 'Bolivian boliviano', 'journeyline' ), 'BOB' ),
			'BRL' => array( __( 'Brazilian real', 'journeyline' ), 'R$' ),
			'BSD' => array( __( 'Bahamian dollar', 'journeyline' ), 'BSD' ),
			'BTN' => array( __( 'Bhutanese ngultrum', 'journeyline' ), 'BTN' ),
			'BWP' => array( __( 'Botswanan pula', 'journeyline' ), 'BWP' ),
			'BYN' => array( __( 'Belarusian rouble', 'journeyline' ), 'BYN' ),
			'BZD' => array( __( 'Belize dollar', 'journeyline' ), 'BZD' ),
			'CAD' => array( __( 'Canadian dollar', 'journeyline' ), 'CA$' ),
			'CDF' => array( __( 'Congolese franc', 'journeyline' ), 'CDF' ),
			'CHF' => array( __( 'Swiss franc', 'journeyline' ), 'CHF' ),
			'CLP' => array( __( 'Chilean peso', 'journeyline' ), 'CLP' ),
			'CNY' => array( __( 'Chinese yuan', 'journeyline' ), 'CN¥' ),
			'COP' => array( __( 'Colombian peso', 'journeyline' ), 'COP' ),
			'CRC' => array( __( 'Costa Rican colón', 'journeyline' ), 'CRC' ),
			'CUP' => array( __( 'Cuban peso', 'journeyline' ), 'CUP' ),
			'CVE' => array( __( 'Cape Verdean escudo', 'journeyline' ), 'CVE' ),
			'CZK' => array( __( 'Czech koruna', 'journeyline' ), 'CZK' ),
			'DJF' => array( __( 'Djiboutian franc', 'journeyline' ), 'DJF' ),
			'DKK' => array( __( 'Danish krone', 'journeyline' ), 'DKK' ),
			'DOP' => array( __( 'Dominican peso', 'journeyline' ), 'DOP' ),
			'DZD' => array( __( 'Algerian dinar', 'journeyline' ), 'DZD' ),
			'EGP' => array( __( 'Egyptian pound', 'journeyline' ), 'EGP' ),
			'ERN' => array( __( 'Eritrean nakfa', 'journeyline' ), 'ERN' ),
			'ETB' => array( __( 'Ethiopian birr', 'journeyline' ), 'ETB' ),
			'EUR' => array( __( 'Euro', 'journeyline' ), '€' ),
			'FJD' => array( __( 'Fijian dollar', 'journeyline' ), 'FJD' ),
			'FKP' => array( __( 'Falkland Islands pound', 'journeyline' ), 'FKP' ),
			'GBP' => array( __( 'British pound', 'journeyline' ), '£' ),
			'GEL' => array( __( 'Georgian lari', 'journeyline' ), 'GEL' ),
			'GHS' => array( __( 'Ghanaian cedi', 'journeyline' ), 'GHS' ),
			'GIP' => array( __( 'Gibraltar pound', 'journeyline' ), 'GIP' ),
			'GMD' => array( __( 'Gambian dalasi', 'journeyline' ), 'GMD' ),
			'GNF' => array( __( 'Guinean franc', 'journeyline' ), 'GNF' ),
			'GTQ' => array( __( 'Guatemalan quetzal', 'journeyline' ), 'GTQ' ),
			'GYD' => array( __( 'Guyanaese dollar', 'journeyline' ), 'GYD' ),
			'HKD' => array( __( 'Hong Kong dollar', 'journeyline' ), 'HK$' ),
			'HNL' => array( __( 'Honduran lempira', 'journeyline' ), 'HNL' ),
			'HRK' => array( __( 'Croatian kuna', 'journeyline' ), 'HRK' ),
			'HTG' => array( __( 'Haitian gourde', 'journeyline' ), 'HTG' ),
			'HUF' => array( __( 'Hungarian forint', 'journeyline' ), 'HUF' ),
			'IDR' => array( __( 'Indonesian rupiah', 'journeyline' ), 'IDR' ),
			'ILS' => array( __( 'Israeli New shekel', 'journeyline' ), '₪' ),
			'INR' => array( __( 'Indian rupee', 'journeyline' ), '₹' ),
			'IQD' => array( __( 'Iraqi dinar', 'journeyline' ), 'IQD' ),
			'IRR' => array( __( 'Iranian rial', 'journeyline' ), 'IRR' ),
			'ISK' => array( __( 'Icelandic króna', 'journeyline' ), 'ISK' ),
			'JMD' => array( __( 'Jamaican dollar', 'journeyline' ), 'JMD' ),
			'JOD' => array( __( 'Jordanian dinar', 'journeyline' ), 'JOD' ),
			'JPY' => array( __( 'Japanese yen', 'journeyline' ), 'JP¥' ),
			'KES' => array( __( 'Kenyan shilling', 'journeyline' ), 'KES' ),
			'KGS' => array( __( 'Kyrgyz som', 'journeyline' ), 'KGS' ),
			'KHR' => array( __( 'Cambodian riel', 'journeyline' ), 'KHR' ),
			'KMF' => array( __( 'Comorian franc', 'journeyline' ), 'KMF' ),
			'KRW' => array( __( 'South Korean won', 'journeyline' ), '₩' ),
			'KWD' => array( __( 'Kuwaiti dinar', 'journeyline' ), 'KWD' ),
			'KYD' => array( __( 'Cayman Islands dollar', 'journeyline' ), 'KYD' ),
			'KZT' => array( __( 'Kazakhstani tenge', 'journeyline' ), 'KZT' ),
			'LAK' => array( __( 'Laotian kip', 'journeyline' ), 'LAK' ),
			'LBP' => array( __( 'Lebanese pound', 'journeyline' ), 'LBP' ),
			'LKR' => array( __( 'Sri Lankan rupee', 'journeyline' ), 'LKR' ),
			'LRD' => array( __( 'Liberian dollar', 'journeyline' ), 'LRD' ),
			'LSL' => array( __( 'Lesotho loti', 'journeyline' ), 'LSL' ),
			'LYD' => array( __( 'Libyan dinar', 'journeyline' ), 'LYD' ),
			'MAD' => array( __( 'Moroccan dirham', 'journeyline' ), 'MAD' ),
			'MDL' => array( __( 'Moldovan leu', 'journeyline' ), 'MDL' ),
			'MGA' => array( __( 'Malagasy ariary', 'journeyline' ), 'MGA' ),
			'MKD' => array( __( 'Macedonian denar', 'journeyline' ), 'MKD' ),
			'MMK' => array( __( 'Myanmar kyat', 'journeyline' ), 'MMK' ),
			'MNT' => array( __( 'Mongolian tugrik', 'journeyline' ), 'MNT' ),
			'MOP' => array( __( 'Macanese pataca', 'journeyline' ), 'MOP' ),
			'MRU' => array( __( 'Mauritanian ouguiya', 'journeyline' ), 'MRU' ),
			'MUR' => array( __( 'Mauritian rupee', 'journeyline' ), 'MUR' ),
			'MVR' => array( __( 'Maldivian rufiyaa', 'journeyline' ), 'MVR' ),
			'MWK' => array( __( 'Malawian kwacha', 'journeyline' ), 'MWK' ),
			'MXN' => array( __( 'Mexican peso', 'journeyline' ), 'MX$' ),
			'MYR' => array( __( 'Malaysian ringgit', 'journeyline' ), 'MYR' ),
			'MZN' => array( __( 'Mozambican metical', 'journeyline' ), 'MZN' ),
			'NAD' => array( __( 'Namibian dollar', 'journeyline' ), 'NAD' ),
			'NGN' => array( __( 'Nigerian naira', 'journeyline' ), 'NGN' ),
			'NIO' => array( __( 'Nicaraguan córdoba', 'journeyline' ), 'NIO' ),
			'NOK' => array( __( 'Norwegian krone', 'journeyline' ), 'NOK' ),
			'NPR' => array( __( 'Nepalese rupee', 'journeyline' ), 'NPR' ),
			'NZD' => array( __( 'New Zealand dollar', 'journeyline' ), 'NZ$' ),
			'OMR' => array( __( 'Omani rial', 'journeyline' ), 'OMR' ),
			'PAB' => array( __( 'Panamanian balboa', 'journeyline' ), 'PAB' ),
			'PEN' => array( __( 'Peruvian sol', 'journeyline' ), 'PEN' ),
			'PGK' => array( __( 'Papua New Guinean kina', 'journeyline' ), 'PGK' ),
			'PHP' => array( __( 'Philippine peso', 'journeyline' ), '₱' ),
			'PKR' => array( __( 'Pakistani rupee', 'journeyline' ), 'PKR' ),
			'PLN' => array( __( 'Polish zloty', 'journeyline' ), 'PLN' ),
			'PYG' => array( __( 'Paraguayan guarani', 'journeyline' ), 'PYG' ),
			'QAR' => array( __( 'Qatari riyal', 'journeyline' ), 'QAR' ),
			'RON' => array( __( 'Romanian leu', 'journeyline' ), 'RON' ),
			'RSD' => array( __( 'Serbian dinar', 'journeyline' ), 'RSD' ),
			'RUB' => array( __( 'Russian rouble', 'journeyline' ), 'RUB' ),
			'RWF' => array( __( 'Rwandan franc', 'journeyline' ), 'RWF' ),
			'SAR' => array( __( 'Saudi riyal', 'journeyline' ), 'SAR' ),
			'SBD' => array( __( 'Solomon Islands dollar', 'journeyline' ), 'SBD' ),
			'SCR' => array( __( 'Seychellois rupee', 'journeyline' ), 'SCR' ),
			'SDG' => array( __( 'Sudanese pound', 'journeyline' ), 'SDG' ),
			'SEK' => array( __( 'Swedish krona', 'journeyline' ), 'SEK' ),
			'SGD' => array( __( 'Singapore dollar', 'journeyline' ), 'SGD' ),
			'SHP' => array( __( 'St Helena pound', 'journeyline' ), 'SHP' ),
			'SLE' => array( __( 'Sierra Leonean leone', 'journeyline' ), 'SLE' ),
			'SLL' => array( __( 'Sierra Leonean Leone (1964 to 2022)', 'journeyline' ), 'SLL' ),
			'SOS' => array( __( 'Somali shilling', 'journeyline' ), 'SOS' ),
			'SRD' => array( __( 'Surinamese dollar', 'journeyline' ), 'SRD' ),
			'SSP' => array( __( 'South Sudanese pound', 'journeyline' ), 'SSP' ),
			'STN' => array( __( 'São Tomé & Príncipe dobra', 'journeyline' ), 'STN' ),
			'SYP' => array( __( 'Syrian pound', 'journeyline' ), 'SYP' ),
			'SZL' => array( __( 'Swazi lilangeni', 'journeyline' ), 'SZL' ),
			'THB' => array( __( 'Thai baht', 'journeyline' ), 'THB' ),
			'TJS' => array( __( 'Tajikistani somoni', 'journeyline' ), 'TJS' ),
			'TMT' => array( __( 'Turkmenistani manat', 'journeyline' ), 'TMT' ),
			'TND' => array( __( 'Tunisian dinar', 'journeyline' ), 'TND' ),
			'TOP' => array( __( 'Tongan paʻanga', 'journeyline' ), 'TOP' ),
			'TRY' => array( __( 'Turkish lira', 'journeyline' ), 'TRY' ),
			'TTD' => array( __( 'Trinidad & Tobago dollar', 'journeyline' ), 'TTD' ),
			'TWD' => array( __( 'New Taiwan dollar', 'journeyline' ), 'NT$' ),
			'TZS' => array( __( 'Tanzanian shilling', 'journeyline' ), 'TZS' ),
			'UAH' => array( __( 'Ukrainian hryvnia', 'journeyline' ), 'UAH' ),
			'UGX' => array( __( 'Ugandan shilling', 'journeyline' ), 'UGX' ),
			'USD' => array( __( 'US dollar', 'journeyline' ), 'US$' ),
			'UYU' => array( __( 'Uruguayan peso', 'journeyline' ), 'UYU' ),
			'UZS' => array( __( 'Uzbekistani som', 'journeyline' ), 'UZS' ),
			'VES' => array( __( 'Venezuelan bolívar', 'journeyline' ), 'VES' ),
			'VND' => array( __( 'Vietnamese dong', 'journeyline' ), '₫' ),
			'VUV' => array( __( 'Vanuatu vatu', 'journeyline' ), 'VUV' ),
			'WST' => array( __( 'Samoan tala', 'journeyline' ), 'WST' ),
			'XAF' => array( __( 'Central African CFA franc', 'journeyline' ), 'FCFA' ),
			'XCD' => array( __( 'East Caribbean dollar', 'journeyline' ), 'EC$' ),
			'XCG' => array( __( 'Caribbean guilder', 'journeyline' ), 'Cg.' ),
			'XDR' => array( __( 'Special Drawing rights', 'journeyline' ), 'XDR' ),
			'XOF' => array( __( 'West African CFA franc', 'journeyline' ), 'F CFA' ),
			'XPF' => array( __( 'CFP franc', 'journeyline' ), 'CFPF' ),
			'YER' => array( __( 'Yemeni rial', 'journeyline' ), 'YER' ),
			'ZAR' => array( __( 'South African rand', 'journeyline' ), 'ZAR' ),
			'ZMW' => array( __( 'Zambian kwacha', 'journeyline' ), 'ZMW' ),
			'ZWG' => array( __( 'Zimbabwean gold', 'journeyline' ), 'ZWG' ),
			'ZWL' => array( __( 'Zimbabwean Dollar (2009 to 2024)', 'journeyline' ), 'ZWL' ),
		);
		if ( did_action( 'init' ) ) { // Translations are loaded by now, so the names can be kept.
			$cache = $list;
		}
		return $list;
	}

	/**
	 * Whether a code is one of ours.
	 *
	 * @param string $code Three letters.
	 * @return bool
	 */
	public static function exists( $code ) {
		return isset( self::all()[ strtoupper( (string) $code ) ] );
	}

	/**
	 * The usual way to show this currency before a price, for example US$ or £.
	 *
	 * @param string $code Three letters.
	 * @return string
	 */
	public static function symbol( $code ) {
		$all = self::all();
		return $all[ strtoupper( (string) $code ) ][1] ?? strtoupper( (string) $code );
	}
}
