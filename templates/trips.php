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
$trips = get_posts(
	\Journeyline\I18n::in_language(
	array(
		'post_type'      => Content_Types::TRIP,
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $attrs['limit'] ),
		'orderby'        => 'menu_order title',
		'order'          => 'ASC',
		'tax_query'      => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small lists.
	)
	)
);
if ( ! $trips ) {
	echo wp_kses( '<div ' . $wrapper . '><p class="jl-empty">' . esc_html__( 'No trips to show yet.', 'journeyline' ) . '</p></div>', \Journeyline\Blocks::allowed_html() );
	return;
}
$filters = array();
echo wp_kses( '<div ' . $wrapper . ' data-jl-filter-scope>', \Journeyline\Blocks::allowed_html() );
ob_start();
echo '<ul class="jl-cards" role="list">';
foreach ( $trips as $t ) {
	$dest   = wp_get_post_terms( $t->ID, Content_Types::DESTINATION, array( 'parent' => 0 ) );
	$styles = wp_get_post_terms( $t->ID, Content_Types::STYLE );
	foreach ( array_merge( $dest, $styles ) as $term ) {
		$filters[ $term->taxonomy ][ $term->slug ] = $term->name;
	}
	echo wp_kses( Blocks::card( $t ), \Journeyline\Blocks::allowed_html() );
}
echo '</ul>';
$cards = (string) ob_get_clean();

if ( ! empty( $attrs['showFilters'] ) && $filters ) {
	$groups  = 0;
	$buttons = '';
	foreach ( $filters as $taxonomy => $terms ) {
		// No choices for what the block is already limited to, nor for a group with one choice.
		$fixed = ( Content_Types::DESTINATION === $taxonomy && ! empty( $attrs['destination'] ) ) || ( Content_Types::STYLE === $taxonomy && ! empty( $attrs['style'] ) );
		if ( $fixed || count( $terms ) < 2 ) {
			continue;
		}
		if ( $groups++ ) {
			$buttons .= '<span class="jl-filter-sep" aria-hidden="true"></span>';
		}
		asort( $terms );
		foreach ( $terms as $slug => $name ) {
			$buttons .= '<button type="button" class="jl-filter" aria-pressed="false" data-jl-key="' . esc_attr( $taxonomy . ':' . $slug ) . '">' . esc_html( $name ) . '</button>';
		}
	}
	if ( $groups ) {
		echo '<div class="jl-filters" role="group" aria-label="' . esc_attr__( 'Filter trips', 'journeyline' ) . '"><button type="button" class="jl-filter" aria-pressed="true" data-jl-key="">' . esc_html__( 'All', 'journeyline' ) . '</button>' . $buttons . '</div><p class="jl-count" aria-live="polite"></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
	}
}
echo wp_kses( $cards, \Journeyline\Blocks::allowed_html() );
echo '</div>';
