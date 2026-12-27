<?php
/**
 * Search engine data: TouristTrip details on every trip page, so search results can show more.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Prints structured data for trip pages.
 */
final class Schema {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'trip' ) );
	}

	/**
	 * TouristTrip with its days and upcoming departures as offers.
	 */
	public static function trip() {
		if ( ! is_singular( Content_Types::TRIP ) || ! Access::can_see( get_queried_object_id() ) || Seo_Plugins::merged() ) {
			return; // With Yoast SEO or Rank Math, the trip joins their data instead.
		}
		// JSON_HEX_TAG and JSON_HEX_AMP keep "<", ">" and "&" from trip text out of the markup, so nothing can close the script tag.
		wp_print_inline_script_tag(
			(string) wp_json_encode( self::data( get_queried_object_id() ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
			array( 'type' => 'application/ld+json' )
		);
	}

	/**
	 * A trip's search engine data (schema.org TouristTrip).
	 *
	 * @param int $id Trip.
	 * @return array
	 */
	public static function data( $id ) {
		$data = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'TouristTrip',
			'name'        => get_the_title( $id ),
			'url'         => get_permalink( $id ),
			'description' => wp_strip_all_tags( (string) ( get_post_meta( $id, 'jrnl_summary', true ) ?: get_post_meta( $id, 'jrnl_hook', true ) ?: get_the_excerpt( $id ) ) ),
			'provider'    => Seo::organisation(),
		);
		$img = get_the_post_thumbnail_url( $id, 'full' );
		if ( $img ) {
			$data['image'] = $img;
		}
		$styles = wp_get_post_terms( $id, Content_Types::STYLE, array( 'fields' => 'names' ) );
		if ( $styles && ! is_wp_error( $styles ) ) {
			$data['touristType'] = $styles;
		}
		$days = (array) get_post_meta( $id, 'jrnl_itinerary', true );
		if ( $days ) {
			$items = array();
			foreach ( array_values( $days ) as $i => $d ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'item'     => array( '@type' => 'TouristAttraction', 'name' => (string) ( $d['title'] ?? '' ), 'description' => (string) ( $d['body'] ?? '' ) ),
				);
			}
			$data['itinerary'] = array( '@type' => 'ItemList', 'numberOfItems' => count( $items ), 'itemListElement' => $items );
		}
		$offers = array();
		foreach ( Departures::upcoming( array( 'visible' => true, 'trip' => $id ) ) as $d ) {
			$price = Departures::price_of( $d );
			if ( ! $price ) {
				continue;
			}
			$st       = Departures::status( $d );
			$offers[] = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => (string) Settings::get( 'currency' ),
				'availability'  => 'sold-out' === $st['key'] ? 'https://schema.org/SoldOut' : ( $st['bookable'] ? 'https://schema.org/InStock' : 'https://schema.org/LimitedAvailability' ),
				'validThrough'  => (string) get_post_meta( $d, 'jrnl_book_by', true ),
				'url'           => get_permalink( $id ),
				'availabilityStarts' => (string) get_post_meta( $d, 'jrnl_start', true ),
			);
		}
		if ( $offers ) {
			$data['offers'] = $offers;
		}
		/**
		 * Change a trip's search engine data.
		 *
		 * @param array $data TouristTrip.
		 * @param int   $id   Trip ID.
		 */
		return (array) apply_filters( 'journeyline_trip_schema', $data, $id );
	}
}
