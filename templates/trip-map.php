<?php
/**
 * Trip map block: the current trip's map image, then its interactive map. The interactive map loads
 * only when the visitor presses "Show the map", so nothing reaches the map service before they choose.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-map.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$img = $trip ? absint( get_post_meta( $trip, 'jrnl_map_image', true ) ) : 0;
$src = $trip ? Blocks::map_src( (string) get_post_meta( $trip, 'jrnl_map_url', true ) ) : '';
if ( ( ! $img || ! wp_attachment_is_image( $img ) ) && '' === $src ) {
	return;
}
$title = get_the_title( $trip );
echo '<div ' . $wrapper . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.
if ( $img && wp_attachment_is_image( $img ) ) {
	$cap = wp_get_attachment_caption( $img );
	echo '<figure class="jl-map-image">' . wp_get_attachment_image( $img, 'large', false, array( 'loading' => 'lazy' ) ) . ( $cap ? '<figcaption>' . esc_html( $cap ) . '</figcaption>' : '' ) . '</figure>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
}
if ( '' !== $src ) {
	$service = Blocks::map_service( $src );
	/* translators: %s: trip name */
	$frame_title = sprintf( __( 'Map of %s', 'journeyline' ), $title );
	echo '<div class="jl-map-embed" data-jl-map="' . esc_url( $src ) . '" data-title="' . esc_attr( $frame_title ) . '">';
	echo '<p class="jl-map-note">' . esc_html(
		/* translators: %s: map service, such as Google Maps */
		sprintf( __( 'The interactive map comes from %1$s. It loads when you press the button, and %1$s then receives your visit.', 'journeyline' ), $service )
	) . '</p>';
	echo '<p><button type="button" class="jl-map-show">' . esc_html__( 'Show the map', 'journeyline' ) . '</button> <a class="jl-map-open" href="' . esc_url( $src ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open it in a new tab', 'journeyline' ) . '</a></p>';
	echo '</div>';
}
echo '</div>';
