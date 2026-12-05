<?php
/**
 * Trip summary block: two or three plain sentences that say what the current trip is. Written
 * for guests in a hurry, and the passage search engines and AI tools are most likely to quote.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-summary.php to change it.
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$summary = $trip ? trim( (string) get_post_meta( $trip, 'jrnl_summary', true ) ) : '';
if ( '' === $summary ) {
	return;
}
echo wp_kses( '<p ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() ) . esc_html( $summary ) . '</p>';
