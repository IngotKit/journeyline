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
		return array(
			'AED' => array( 'United Arab Emirates dirham', 'AED' ),
			'AFN' => array( 'Afghan afghani', 'AFN' ),
			'ALL' => array( 'Albanian lek', 'ALL' ),
			'AMD' => array( 'Armenian dram', 'AMD' ),
			'ANG' => array( 'Netherlands Antillean guilder', 'ANG' ),
			'AOA' => array( 'Angolan kwanza', 'AOA' ),
			'ARS' => array( 'Argentine peso', 'ARS' ),
			'AUD' => array( 'Australian dollar', 'A$' ),
			'AWG' => array( 'Aruban florin', 'AWG' ),
			'AZN' => array( 'Azerbaijani manat', 'AZN' ),
			'BAM' => array( 'Bosnia-Herzegovina Convertible mark', 'BAM' ),
			'BBD' => array( 'Barbadian dollar', 'BBD' ),
			'BDT' => array( 'Bangladeshi taka', 'BDT' ),
			'BGN' => array( 'Bulgarian lev', 'BGN' ),
			'BHD' => array( 'Bahraini dinar', 'BHD' ),
			'BIF' => array( 'Burundian franc', 'BIF' ),
			'BMD' => array( 'Bermudian dollar', 'BMD' ),
			'BND' => array( 'Brunei dollar', 'BND' ),
			'BOB' => array( 'Bolivian boliviano', 'BOB' ),
			'BRL' => array( 'Brazilian real', 'R$' ),
			'BSD' => array( 'Bahamian dollar', 'BSD' ),
			'BTN' => array( 'Bhutanese ngultrum', 'BTN' ),
			'BWP' => array( 'Botswanan pula', 'BWP' ),
			'BYN' => array( 'Belarusian rouble', 'BYN' ),
			'BZD' => array( 'Belize dollar', 'BZD' ),
			'CAD' => array( 'Canadian dollar', 'CA$' ),
			'CDF' => array( 'Congolese franc', 'CDF' ),
			'CHF' => array( 'Swiss franc', 'CHF' ),
			'CLP' => array( 'Chilean peso', 'CLP' ),
			'CNY' => array( 'Chinese yuan', 'CN¥' ),
			'COP' => array( 'Colombian peso', 'COP' ),
			'CRC' => array( 'Costa Rican colón', 'CRC' ),
			'CUP' => array( 'Cuban peso', 'CUP' ),
			'CVE' => array( 'Cape Verdean escudo', 'CVE' ),
			'CZK' => array( 'Czech koruna', 'CZK' ),
			'DJF' => array( 'Djiboutian franc', 'DJF' ),
			'DKK' => array( 'Danish krone', 'DKK' ),
			'DOP' => array( 'Dominican peso', 'DOP' ),
			'DZD' => array( 'Algerian dinar', 'DZD' ),
			'EGP' => array( 'Egyptian pound', 'EGP' ),
			'ERN' => array( 'Eritrean nakfa', 'ERN' ),
			'ETB' => array( 'Ethiopian birr', 'ETB' ),
			'EUR' => array( 'Euro', '€' ),
			'FJD' => array( 'Fijian dollar', 'FJD' ),
			'FKP' => array( 'Falkland Islands pound', 'FKP' ),
			'GBP' => array( 'British pound', '£' ),
			'GEL' => array( 'Georgian lari', 'GEL' ),
			'GHS' => array( 'Ghanaian cedi', 'GHS' ),
			'GIP' => array( 'Gibraltar pound', 'GIP' ),
			'GMD' => array( 'Gambian dalasi', 'GMD' ),
			'GNF' => array( 'Guinean franc', 'GNF' ),
			'GTQ' => array( 'Guatemalan quetzal', 'GTQ' ),
			'GYD' => array( 'Guyanaese dollar', 'GYD' ),
			'HKD' => array( 'Hong Kong dollar', 'HK$' ),
			'HNL' => array( 'Honduran lempira', 'HNL' ),
			'HRK' => array( 'Croatian kuna', 'HRK' ),
			'HTG' => array( 'Haitian gourde', 'HTG' ),
			'HUF' => array( 'Hungarian forint', 'HUF' ),
			'IDR' => array( 'Indonesian rupiah', 'IDR' ),
			'ILS' => array( 'Israeli New shekel', '₪' ),
			'INR' => array( 'Indian rupee', '₹' ),
			'IQD' => array( 'Iraqi dinar', 'IQD' ),
			'IRR' => array( 'Iranian rial', 'IRR' ),
			'ISK' => array( 'Icelandic króna', 'ISK' ),
			'JMD' => array( 'Jamaican dollar', 'JMD' ),
			'JOD' => array( 'Jordanian dinar', 'JOD' ),
			'JPY' => array( 'Japanese yen', 'JP¥' ),
			'KES' => array( 'Kenyan shilling', 'KES' ),
			'KGS' => array( 'Kyrgyz som', 'KGS' ),
			'KHR' => array( 'Cambodian riel', 'KHR' ),
			'KMF' => array( 'Comorian franc', 'KMF' ),
			'KRW' => array( 'South Korean won', '₩' ),
			'KWD' => array( 'Kuwaiti dinar', 'KWD' ),
			'KYD' => array( 'Cayman Islands dollar', 'KYD' ),
			'KZT' => array( 'Kazakhstani tenge', 'KZT' ),
			'LAK' => array( 'Laotian kip', 'LAK' ),
			'LBP' => array( 'Lebanese pound', 'LBP' ),
			'LKR' => array( 'Sri Lankan rupee', 'LKR' ),
			'LRD' => array( 'Liberian dollar', 'LRD' ),
			'LSL' => array( 'Lesotho loti', 'LSL' ),
			'LYD' => array( 'Libyan dinar', 'LYD' ),
			'MAD' => array( 'Moroccan dirham', 'MAD' ),
			'MDL' => array( 'Moldovan leu', 'MDL' ),
			'MGA' => array( 'Malagasy ariary', 'MGA' ),
			'MKD' => array( 'Macedonian denar', 'MKD' ),
			'MMK' => array( 'Myanmar kyat', 'MMK' ),
			'MNT' => array( 'Mongolian tugrik', 'MNT' ),
			'MOP' => array( 'Macanese pataca', 'MOP' ),
			'MRU' => array( 'Mauritanian ouguiya', 'MRU' ),
			'MUR' => array( 'Mauritian rupee', 'MUR' ),
			'MVR' => array( 'Maldivian rufiyaa', 'MVR' ),
			'MWK' => array( 'Malawian kwacha', 'MWK' ),
			'MXN' => array( 'Mexican peso', 'MX$' ),
			'MYR' => array( 'Malaysian ringgit', 'MYR' ),
			'MZN' => array( 'Mozambican metical', 'MZN' ),
			'NAD' => array( 'Namibian dollar', 'NAD' ),
			'NGN' => array( 'Nigerian naira', 'NGN' ),
			'NIO' => array( 'Nicaraguan córdoba', 'NIO' ),
			'NOK' => array( 'Norwegian krone', 'NOK' ),
			'NPR' => array( 'Nepalese rupee', 'NPR' ),
			'NZD' => array( 'New Zealand dollar', 'NZ$' ),
			'OMR' => array( 'Omani rial', 'OMR' ),
			'PAB' => array( 'Panamanian balboa', 'PAB' ),
			'PEN' => array( 'Peruvian sol', 'PEN' ),
			'PGK' => array( 'Papua New Guinean kina', 'PGK' ),
			'PHP' => array( 'Philippine peso', '₱' ),
			'PKR' => array( 'Pakistani rupee', 'PKR' ),
			'PLN' => array( 'Polish zloty', 'PLN' ),
			'PYG' => array( 'Paraguayan guarani', 'PYG' ),
			'QAR' => array( 'Qatari riyal', 'QAR' ),
			'RON' => array( 'Romanian leu', 'RON' ),
			'RSD' => array( 'Serbian dinar', 'RSD' ),
			'RUB' => array( 'Russian rouble', 'RUB' ),
			'RWF' => array( 'Rwandan franc', 'RWF' ),
			'SAR' => array( 'Saudi riyal', 'SAR' ),
			'SBD' => array( 'Solomon Islands dollar', 'SBD' ),
			'SCR' => array( 'Seychellois rupee', 'SCR' ),
			'SDG' => array( 'Sudanese pound', 'SDG' ),
			'SEK' => array( 'Swedish krona', 'SEK' ),
			'SGD' => array( 'Singapore dollar', 'SGD' ),
			'SHP' => array( 'St Helena pound', 'SHP' ),
			'SLE' => array( 'Sierra Leonean leone', 'SLE' ),
			'SLL' => array( 'Sierra Leonean Leone (1964—2022)', 'SLL' ),
			'SOS' => array( 'Somali shilling', 'SOS' ),
			'SRD' => array( 'Surinamese dollar', 'SRD' ),
			'SSP' => array( 'South Sudanese pound', 'SSP' ),
			'STN' => array( 'São Tomé & Príncipe dobra', 'STN' ),
			'SYP' => array( 'Syrian pound', 'SYP' ),
			'SZL' => array( 'Swazi lilangeni', 'SZL' ),
			'THB' => array( 'Thai baht', 'THB' ),
			'TJS' => array( 'Tajikistani somoni', 'TJS' ),
			'TMT' => array( 'Turkmenistani manat', 'TMT' ),
			'TND' => array( 'Tunisian dinar', 'TND' ),
			'TOP' => array( 'Tongan paʻanga', 'TOP' ),
			'TRY' => array( 'Turkish lira', 'TRY' ),
			'TTD' => array( 'Trinidad & Tobago dollar', 'TTD' ),
			'TWD' => array( 'New Taiwan dollar', 'NT$' ),
			'TZS' => array( 'Tanzanian shilling', 'TZS' ),
			'UAH' => array( 'Ukrainian hryvnia', 'UAH' ),
			'UGX' => array( 'Ugandan shilling', 'UGX' ),
			'USD' => array( 'US dollar', 'US$' ),
			'UYU' => array( 'Uruguayan peso', 'UYU' ),
			'UZS' => array( 'Uzbekistani som', 'UZS' ),
			'VES' => array( 'Venezuelan bolívar', 'VES' ),
			'VND' => array( 'Vietnamese dong', '₫' ),
			'VUV' => array( 'Vanuatu vatu', 'VUV' ),
			'WST' => array( 'Samoan tala', 'WST' ),
			'XAF' => array( 'Central African CFA franc', 'FCFA' ),
			'XCD' => array( 'East Caribbean dollar', 'EC$' ),
			'XCG' => array( 'Caribbean guilder', 'Cg.' ),
			'XDR' => array( 'Special Drawing rights', 'XDR' ),
			'XOF' => array( 'West African CFA franc', 'F CFA' ),
			'XPF' => array( 'CFP franc', 'CFPF' ),
			'YER' => array( 'Yemeni rial', 'YER' ),
			'ZAR' => array( 'South African rand', 'ZAR' ),
			'ZMW' => array( 'Zambian kwacha', 'ZMW' ),
			'ZWG' => array( 'Zimbabwean gold', 'ZWG' ),
			'ZWL' => array( 'Zimbabwean Dollar (2009–2024)', 'ZWL' ),
		);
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
