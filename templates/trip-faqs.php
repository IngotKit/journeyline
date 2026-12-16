<?php
/**
 * Trip questions block: the current trip's questions, each opening to its answer.
 * Works without JavaScript (native details and summary).
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-faqs.php to change it.
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$faqs = $trip ? array_filter( (array) get_post_meta( $trip, 'jrnl_faqs', true ), function ( $q ) {
	return is_array( $q ) && '' !== (string) ( $q['q'] ?? '' ) && '' !== (string) ( $q['a'] ?? '' );
} ) : array();
if ( ! $faqs ) {
	return;
}
$one = ! empty( $attrs['oneOpen'] ) ? ' name="' . esc_attr( wp_unique_id( 'jl-faqs-' ) ) . '"' : ''; // Panels that share a name close each other.
echo wp_kses( '<div ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() );
foreach ( $faqs as $q ) {
	echo wp_kses( '<details class="jl-faq"' . $one . '><summary class="jl-faq-q">' . esc_html( (string) $q['q'] ) . '</summary><div class="jl-faq-a">' . wpautop( esc_html( (string) $q['a'] ) ) . '</div></details>', \Journeyline\Blocks::allowed_html() );
}
echo '</div>';
