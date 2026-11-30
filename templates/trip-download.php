<?php
/**
 * Itinerary download block: a link to the current trip's printable itinerary, which guests can
 * save as a PDF from their browser.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-download.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

if ( ! $trip ) {
	return;
}
$label = '' !== (string) ( $attrs['label'] ?? '' ) ? (string) $attrs['label'] : __( 'Download the itinerary', 'journeyline' );
echo wp_kses( '<p ' . $wrapper . '><a class="jl-download-link" href="' . esc_url( Blocks::print_url( $trip ) ) . '" rel="nofollow">', \Journeyline\Blocks::allowed_html() );
echo '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12 3v12m0 0-5-5m5 5 5-5M5 21h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
echo '<span>' . esc_html( $label ) . '</span> <span class="jl-download-note">' . esc_html__( '(PDF or print)', 'journeyline' ) . '</span></a></p>';
