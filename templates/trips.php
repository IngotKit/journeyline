<?php
/**
 * Trips block. Variables: $attrs, $wrapper. Copy to yourtheme/journeyline/trips.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Content_Types;
use Journeyline\Departures;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$tax = array();
foreach ( array( 'destination' => Content_Types::DESTINATION, 'style' => Content_Types::STYLE ) as $key => $taxonomy ) {
	if ( ! empty( $attrs[ $key ] ) ) {
		$tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => array_map( 'sanitize_title', explode( ',', (string) $attrs[ $key ] ) ) );
	}
}
$limit = max( 1, (int) $attrs['limit'] );
$more  = ! empty( $attrs['showMore'] );
$query = array(
	'post_type'      => Content_Types::TRIP,
	'post_status'    => 'publish',
	'has_password'   => false, // The list is public: leave out password-protected trips.
	'posts_per_page' => $more ? -1 : 200, // Sorting needs every trip; the block then keeps the first few.
	'fields'         => 'ids',
	'orderby'        => 'menu_order title',
	'order'          => 'ASC',
	'tax_query'      => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small lists.
);
if ( ! empty( $attrs['featuredOnly'] ) ) {
	$query['meta_query'] = array( array( 'key' => 'jrnl_featured', 'value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small lists.
}
$ids = array_map( 'intval', get_posts( \Journeyline\I18n::in_language( $query ) ) );
if ( ! empty( $attrs['offersOnly'] ) ) { // Those whose card shows an old price and a saving.
	$ids = array_values( array_filter( $ids, static fn( $id ) => Blocks::from_was( $id ) > 0 ) );
}
if ( ! $ids ) {
	echo wp_kses( '<div ' . $wrapper . '><p class="jl-empty">' . ( empty( $attrs['offersOnly'] ) ? esc_html__( 'No trips to show yet.', 'journeyline' ) : esc_html__( 'No offers at the moment.', 'journeyline' ) ) . '</p></div>', \Journeyline\Blocks::allowed_html() );
	return;
}
if ( ! $more ) {
	$ids = array_slice( Blocks::sort_trips( $ids, Blocks::current_sort( $attrs ) ), 0, $limit );
}
$uid = wp_unique_id( 'jl-trips-' );

echo wp_kses( '<div ' . $wrapper . ' data-jl-filter-scope>', \Journeyline\Blocks::allowed_html() );
if ( ! empty( $attrs['showFilters'] ) ) {
	$names   = array( Content_Types::DESTINATION => __( 'Destination', 'journeyline' ), Content_Types::STYLE => __( 'Trip style', 'journeyline' ) );
	$filters = array();
	foreach ( $ids as $id ) {
		foreach ( array_keys( $names ) as $taxonomy ) {
			$args = Content_Types::DESTINATION === $taxonomy ? array( 'parent' => 0 ) : array();
			foreach ( wp_get_post_terms( $id, $taxonomy, $args ) as $term ) {
				$filters[ $taxonomy ][ $term->slug ] = $term->name;
			}
		}
	}
	$groups = '';
	foreach ( $filters as $taxonomy => $terms ) {
		// No choices for what the block is already limited to, nor for a group with one choice.
		$fixed = ( Content_Types::DESTINATION === $taxonomy && ! empty( $attrs['destination'] ) ) || ( Content_Types::STYLE === $taxonomy && ! empty( $attrs['style'] ) );
		if ( $fixed || count( $terms ) < 2 ) {
			continue;
		}
		asort( $terms );
		$groups .= ( $groups ? '<span class="jl-filter-sep" aria-hidden="true"></span>' : '' ) . '<span class="jl-filter-group" role="group" aria-label="' . esc_attr( $names[ $taxonomy ] ) . '">';
		foreach ( $terms as $slug => $name ) {
			$groups .= '<button type="button" class="jl-filter" aria-pressed="false" data-jl-group="' . esc_attr( $taxonomy ) . '" data-jl-key="' . esc_attr( $taxonomy . ':' . $slug ) . '">' . esc_html( $name ) . '</button>';
		}
		$groups .= '</span>';
	}
	if ( $groups ) {
		echo wp_kses( '<div class="jl-filters" role="group" aria-label="' . esc_attr__( 'Filter trips', 'journeyline' ) . '" hidden><button type="button" class="jl-filter" aria-pressed="true" data-jl-key="">' . esc_html__( 'All', 'journeyline' ) . '</button>' . $groups . '</div><p class="jl-count" aria-live="polite"></p>', \Journeyline\Blocks::allowed_html() );
	}
}
echo wp_kses( Blocks::trip_cards( $ids, $attrs, $uid, $more ? $limit : 0 ), \Journeyline\Blocks::allowed_html() );
echo '</div>';
