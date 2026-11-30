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
echo '<div ' . $wrapper . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.
foreach ( $faqs as $q ) {
	echo '<details class="jl-faq"><summary class="jl-faq-q">' . esc_html( (string) $q['q'] ) . '</summary><div class="jl-faq-a">' . wpautop( esc_html( (string) $q['a'] ) ) . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wpautop on escaped text.
}
echo '</div>';
