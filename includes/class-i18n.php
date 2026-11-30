<?php
/**
 * Multilingual sites (WPML or Polylang). Trips, destinations and trip styles are translated:
 * one copy per language. Departures, enquiries and reviews are not: they belong to the trip in the
 * site's main language, and every translation of that trip shows them. So dates and prices are
 * entered once. On a site with one language every function here simply returns what it was given.
 *
 * Both plugins answer WPML's standard filters (wpml_object_id, wpml_default_language,
 * wpml_current_language), so one set of calls serves both. Which fields are translated and which
 * are copied is in wpml-config.xml, which both plugins read.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own documented filters, answered by WPML and Polylang; they can't carry Journeyline's prefix.

/**
 * Translation helpers.
 */
final class I18n {

	/**
	 * Whether a translation plugin is running.
	 *
	 * @return bool
	 */
	public static function active() {
		return has_filter( 'wpml_object_id' ) || function_exists( 'pll_get_post' );
	}

	/**
	 * The site's main language, or null.
	 *
	 * @return string|null
	 */
	public static function main_language() {
		return self::active() ? apply_filters( 'wpml_default_language', null ) : null;
	}

	/**
	 * The trip in the site's main language: the one departures and reviews are attached to.
	 *
	 * @param int    $id   Post or term ID.
	 * @param string $type Post type or taxonomy.
	 * @return int
	 */
	public static function original( $id, $type = Content_Types::TRIP ) {
		$id = (int) $id;
		if ( ! $id || ! self::active() ) {
			return $id;
		}
		$main = self::main_language();
		return $main ? (int) apply_filters( 'wpml_object_id', $id, $type, true, $main ) : $id;
	}

	/**
	 * The trip in the visitor's language (or the one asked for), falling back to the original.
	 *
	 * @param int         $id   Post or term ID.
	 * @param string      $type Post type or taxonomy.
	 * @param string|null $lang Language code, or null for the current one.
	 * @return int
	 */
	public static function here( $id, $type = Content_Types::TRIP, $lang = null ) {
		$id = (int) $id;
		if ( ! $id || ! self::active() ) {
			return $id;
		}
		return (int) apply_filters( 'wpml_object_id', $id, $type, true, $lang );
	}

	/**
	 * Whether a trip is the main-language original (always true on one-language sites).
	 *
	 * @param int $id Trip ID.
	 * @return bool
	 */
	public static function is_original( $id ) {
		return self::original( $id ) === (int) $id;
	}

	/**
	 * The visitor's language code, or null.
	 *
	 * @return string|null
	 */
	public static function current_language() {
		return self::active() ? apply_filters( 'wpml_current_language', null ) : null;
	}

	/**
	 * A trip's language code, or null.
	 *
	 * @param int $id Trip ID.
	 * @return string|null
	 */
	public static function language_of( $id ) {
		if ( ! self::active() ) {
			return null;
		}
		if ( function_exists( 'pll_get_post_language' ) ) {
			return pll_get_post_language( (int) $id ) ?: null;
		}
		return apply_filters( 'wpml_element_language_code', null, array( 'element_id' => (int) $id, 'element_type' => 'post_' . Content_Types::TRIP ) );
	}

	/**
	 * Query arguments that let WPML or Polylang keep a list to the visitor's language.
	 *
	 * @param array $args get_posts() arguments.
	 * @return array
	 */
	public static function in_language( $args ) {
		$args['suppress_filters'] = false;
		return $args;
	}
}
