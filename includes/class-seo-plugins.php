<?php
/**
 * Working with Yoast SEO, Rank Math and SEOPress.
 *
 * - Trip facts as title and description variables: %%jl_price%%, %%jl_days%%, %%jl_destination%%
 *   and %%jl_style%% in Yoast and SEOPress; %jl_price% and so on in Rank Math.
 * - One set of search engine data: with Yoast or Rank Math, the trip's TouristTrip data joins
 *   their graph (linked to their Organisation and web page) instead of being printed apart.
 * - Their breadcrumbs: when theirs are switched on, the Breadcrumbs block shows theirs, and the
 *   trip's destination is added to their trail.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Seo_Plugins.
 */
final class Seo_Plugins {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wpseo_register_extra_replacements', array( __CLASS__, 'yoast_vars' ) );
		add_action( 'rank_math/vars/register_extra_replacements', array( __CLASS__, 'rank_math_vars' ) );
		add_filter( 'seopress_titles_template_variables_array', array( __CLASS__, 'seopress_names' ) );
		add_filter( 'seopress_titles_template_replace_array', array( __CLASS__, 'seopress_values' ) );
		add_filter( 'wpseo_schema_graph', array( __CLASS__, 'yoast_graph' ), 10, 2 );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'rank_math_graph' ), 99, 2 );
		add_filter( 'wpseo_breadcrumb_links', array( __CLASS__, 'yoast_trail' ) );
		add_filter( 'rank_math/frontend/breadcrumb/items', array( __CLASS__, 'rank_math_trail' ) );
		add_action( 'journeyline_settings_after', array( __CLASS__, 'sitemap_hint' ), 5 );
	}

	/**
	 * On the settings screen: say when Rank Math's sitemap leaves out destinations or trip styles.
	 */
	public static function sitemap_hint() {
		if ( ! self::rank_math() ) {
			return;
		}
		$map  = (array) get_option( 'rank-math-options-sitemap', array() );
		$left = array();
		foreach ( array( Content_Types::DESTINATION, Content_Types::STYLE ) as $tax ) {
			if ( 'on' !== ( $map[ 'tax_' . $tax . '_sitemap' ] ?? '' ) ) {
				$obj    = get_taxonomy( $tax );
				$left[] = $obj ? $obj->labels->name : $tax;
			}
		}
		if ( $left ) {
			/* translators: %s: for example "Destinations and Trip styles" */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Rank Math\'s sitemap leaves out your %s pages, so search engines may find them more slowly. To add them: Rank Math, then Sitemap Settings, then each one\'s tab, and switch on "Include in Sitemap".', 'journeyline' ), implode( ' ' . __( 'and', 'journeyline' ) . ' ', $left ) ) ) . '</p></div>';
		}
	}

	/**
	 * The variables: name => [label, callback].
	 *
	 * @return array
	 */
	private static function vars() {
		return array(
			'jl_price'       => array( __( 'Trip price from, for example "from US$1,450"', 'journeyline' ), array( __CLASS__, 'price' ) ),
			'jl_days'        => array( __( 'Trip length, for example "10 days"', 'journeyline' ), array( __CLASS__, 'days' ) ),
			'jl_destination' => array( __( 'Trip\'s main destination', 'journeyline' ), array( __CLASS__, 'destination' ) ),
			'jl_style'       => array( __( 'Trip\'s first trip style', 'journeyline' ), array( __CLASS__, 'style' ) ),
		);
	}

	/**
	 * The trip being shown, or 0 (also while it still needs its password).
	 *
	 * @return int
	 */
	private static function trip() {
		return is_singular( Content_Types::TRIP ) && Access::can_see( get_queried_object_id() ) ? (int) get_queried_object_id() : 0;
	}

	/**
	 * "from US$1,450", or "" when there is no price.
	 *
	 * @return string
	 */
	public static function price() {
		$t = self::trip();
		$p = $t ? Blocks::from_price( $t ) : 0;
		/* translators: %s: price */
		return $p ? sprintf( __( 'from %s', 'journeyline' ), Departures::price( $p ) ) : '';
	}

	/**
	 * "10 days", or "".
	 *
	 * @return string
	 */
	public static function days() {
		$t = self::trip();
		$n = $t ? (int) get_post_meta( $t, 'jrnl_days', true ) : 0;
		/* translators: %d: days */
		return $n ? sprintf( _n( '%d day', '%d days', $n, 'journeyline' ), $n ) : '';
	}

	/**
	 * The trip's main (top-level) destination, or "".
	 *
	 * @return string
	 */
	public static function destination() {
		$t = self::trip();
		if ( ! $t ) {
			return '';
		}
		$terms = wp_get_post_terms( $t, Content_Types::DESTINATION, array( 'parent' => 0 ) );
		$terms = $terms ? $terms : wp_get_post_terms( $t, Content_Types::DESTINATION );
		return $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '';
	}

	/**
	 * The trip's first trip style, or "".
	 *
	 * @return string
	 */
	public static function style() {
		$t     = self::trip();
		$terms = $t ? wp_get_post_terms( $t, Content_Types::STYLE ) : array();
		return $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '';
	}

	/**
	 * Yoast SEO's variables.
	 */
	public static function yoast_vars() {
		if ( ! function_exists( 'wpseo_register_var_replacement' ) ) {
			return;
		}
		foreach ( self::vars() as $name => $v ) {
			wpseo_register_var_replacement( '%%' . $name . '%%', $v[1], 'advanced', $v[0] );
		}
	}

	/**
	 * Rank Math's variables.
	 */
	public static function rank_math_vars() {
		if ( ! function_exists( 'rank_math_register_var_replacement' ) ) {
			return;
		}
		foreach ( self::vars() as $name => $v ) {
			rank_math_register_var_replacement(
				$name,
				array(
					'name'        => $v[0],
					'description' => $v[0],
					'variable'    => $name,
					'example'     => '',
				),
				$v[1]
			);
		}
	}

	/**
	 * SEOPress's variable names.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function seopress_names( $names ) {
		foreach ( array_keys( self::vars() ) as $name ) {
			$names[] = '%%' . $name . '%%';
		}
		return $names;
	}

	/**
	 * SEOPress's values, in the same order as the names.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function seopress_values( $values ) {
		foreach ( self::vars() as $v ) {
			$values[] = (string) call_user_func( $v[1] );
		}
		return $values;
	}

	/**
	 * Whether the trip's data joins an SEO plugin's graph instead of being printed apart.
	 *
	 * @return bool
	 */
	public static function merged() {
		return defined( 'WPSEO_VERSION' ) || self::rank_math();
	}

	/**
	 * Whether Rank Math is running on the site's pages. Until its setup is finished or skipped,
	 * it prints nothing there.
	 *
	 * @return bool
	 */
	public static function rank_math() {
		if ( ! class_exists( 'RankMath' ) ) {
			return false;
		}
		return ! ( class_exists( '\\RankMath\\Helper' ) && method_exists( '\\RankMath\\Helper', 'is_invalid_registration' ) && \RankMath\Helper::is_invalid_registration() );
	}

	/**
	 * The trip's TouristTrip data for a graph.
	 *
	 * @param string $page_id The web page's @id.
	 * @param string $org_id  The SEO plugin's Organisation @id, or "" when it has none.
	 * @return array|null
	 */
	private static function node( $page_id, $org_id = '' ) {
		$t = self::trip();
		if ( ! $t ) {
			return null;
		}
		$data = Schema::data( $t );
		unset( $data['@context'] );
		$data['@id']      = get_permalink( $t ) . '#trip';
		$data['provider'] = '' !== $org_id ? array( '@id' => $org_id ) : Seo::organisation();
		if ( $page_id ) {
			$data['mainEntityOfPage'] = array( '@id' => $page_id );
		}
		return $data;
	}

	/**
	 * Add the trip to Yoast's graph.
	 *
	 * @param array  $graph   Graph pieces.
	 * @param object $context Yoast's page context.
	 * @return array
	 */
	public static function yoast_graph( $graph, $context ) {
		$page = is_object( $context ) && ! empty( $context->main_schema_id ) ? (string) $context->main_schema_id : ( is_object( $context ) && ! empty( $context->canonical ) ? (string) $context->canonical : '' );
		$org = '';
		foreach ( (array) $graph as $piece ) {
			$type = (array) ( $piece['@type'] ?? array() );
			if ( array_intersect( $type, array( 'Organization', 'TravelAgency', 'LocalBusiness' ) ) && ! empty( $piece['@id'] ) ) {
				$org = (string) $piece['@id'];
				break;
			}
		}
		$node = self::node( $page, $org );
		if ( $node ) {
			$graph[] = $node;
		}
		return $graph;
	}

	/**
	 * Add the trip to Rank Math's graph.
	 *
	 * @param array  $data   Graph, keyed by piece.
	 * @param object $jsonld Rank Math's builder.
	 * @return array
	 */
	public static function rank_math_graph( $data, $jsonld ) {
		$page = isset( $data['WebPage']['@id'] ) ? (string) $data['WebPage']['@id'] : '';
		$org  = '';
		foreach ( (array) $data as $piece ) {
			$type = (array) ( is_array( $piece ) ? ( $piece['@type'] ?? array() ) : array() );
			if ( array_intersect( $type, array( 'Organization', 'TravelAgency', 'LocalBusiness', 'Person' ) ) && ! empty( $piece['@id'] ) ) {
				$org = (string) $piece['@id'];
				break;
			}
		}
		$node = self::node( $page, $org );
		if ( $node ) {
			$data['JourneylineTrip'] = $node;
		}
		return $data;
	}

	/**
	 * The trip's destination, as [name, link], to add to an SEO plugin's trail.
	 *
	 * @return array|null
	 */
	private static function destination_link() {
		$t = self::trip();
		if ( ! $t ) {
			return null;
		}
		$terms = wp_get_post_terms( $t, Content_Types::DESTINATION, array( 'parent' => 0 ) );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}
		$link = get_term_link( $terms[0] );
		return is_string( $link ) ? array( $terms[0]->name, $link ) : null;
	}

	/**
	 * Add the destination before the trip in Yoast's trail.
	 *
	 * @param array $links Each has url and text.
	 * @return array
	 */
	public static function yoast_trail( $links ) {
		$d = self::destination_link();
		if ( $d && count( $links ) > 1 && ! in_array( $d[1], wp_list_pluck( $links, 'url' ), true ) ) {
			array_splice( $links, count( $links ) - 1, 0, array( array( 'url' => $d[1], 'text' => $d[0] ) ) );
		}
		return $links;
	}

	/**
	 * Add the destination before the trip in Rank Math's trail.
	 *
	 * @param array $crumbs Each is [text, url].
	 * @return array
	 */
	public static function rank_math_trail( $crumbs ) {
		$d = self::destination_link();
		if ( $d && count( $crumbs ) > 1 && ! in_array( $d[1], array_column( $crumbs, 1 ), true ) ) {
			array_splice( $crumbs, count( $crumbs ) - 1, 0, array( array( $d[0], $d[1] ) ) );
		}
		return $crumbs;
	}

	/**
	 * The SEO plugin's own breadcrumbs, when they are switched on, for the Breadcrumbs block.
	 *
	 * @return string "" when theirs are off or there is no such plugin.
	 */
	public static function their_breadcrumbs() {
		$html = '';
		if ( function_exists( 'yoast_breadcrumb' ) && class_exists( 'WPSEO_Options' ) && \WPSEO_Options::get( 'breadcrumbs-enable' ) ) {
			$html = (string) yoast_breadcrumb( '', '', false );
		} elseif ( function_exists( 'rank_math_get_breadcrumbs' ) && class_exists( '\\RankMath\\Helper' ) && \RankMath\Helper::get_settings( 'general.breadcrumbs' ) ) {
			$html = (string) rank_math_get_breadcrumbs();
		}
		return $html;
	}
}
