<?php
/**
 * Trip gallery block: the current trip's photos. Each opens full size; with JavaScript, in a viewer
 * with previous and next, closed with Escape. Captions (where photo credits go) show in the viewer.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-gallery.php to change it.
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$ids = $trip ? array_values( array_filter( array_map( 'absint', (array) get_post_meta( $trip, 'jrnl_gallery', true ) ), 'wp_attachment_is_image' ) ) : array();
if ( ! $ids ) {
	return;
}
$count = count( $ids );
echo '<ul ' . $wrapper . ' data-jl-gallery data-count="' . esc_attr( (string) min( $count, 5 ) ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.
foreach ( $ids as $i => $id ) {
	$full    = wp_get_attachment_image_url( $id, 'full' );
	$caption = wp_get_attachment_caption( $id );
	$alt     = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	/* translators: 1: photo number, 2: number of photos */
	$label = sprintf( __( 'Photo %1$d of %2$d, open full size', 'journeyline' ), $i + 1, $count ) . ( '' !== $alt ? ': ' . $alt : '' );
	printf(
		'<li class="jl-photo"><a href="%1$s" class="jl-photo-link" data-caption="%2$s" aria-label="%3$s">%4$s</a></li>',
		esc_url( (string) $full ),
		esc_attr( (string) $caption ),
		esc_attr( $label ),
		wp_get_attachment_image( $id, 'medium_large', false, array( 'loading' => 'lazy', 'class' => 'jl-photo-img' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
	);
}
echo '</ul>';
