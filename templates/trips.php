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
	echo '<div ' . $wrapper . '><p class="jl-empty">' . esc_html__( 'No trips to show yet.', 'journeyline' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.
	return;
}
$filters = array();
echo '<div ' . $wrapper . ' data-jl-filter-scope>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.
ob_start();
echo '<ul class="jl-cards" role="list">';
foreach ( $trips as $t ) {
	$dest   = wp_get_post_terms( $t->ID, Content_Types::DESTINATION, array( 'parent' => 0 ) );
	$styles = wp_get_post_terms( $t->ID, Content_Types::STYLE );
	foreach ( array_merge( $dest, $styles ) as $term ) {
		$filters[ $term->taxonomy ][ $term->slug ] = $term->name;
	}
	echo Blocks::card( $t ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Blocks::card().
}
echo '</ul>';
$cards = (string) ob_get_clean();

if ( ! empty( $attrs['showFilters'] ) && $filters ) {
	echo '<div class="jl-filters" role="group" aria-label="' . esc_attr__( 'Filter trips', 'journeyline' ) . '"><button type="button" class="jl-filter" aria-pressed="true" data-jl-key="">' . esc_html__( 'All', 'journeyline' ) . '</button>';
	foreach ( $filters as $taxonomy => $terms ) {
		asort( $terms );
		foreach ( $terms as $slug => $name ) {
			echo '<button type="button" class="jl-filter" aria-pressed="false" data-jl-key="' . esc_attr( $taxonomy . ':' . $slug ) . '">' . esc_html( $name ) . '</button>';
		}
	}
	echo '</div><p class="jl-count" aria-live="polite"></p>';
}
echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
echo '</div>';
