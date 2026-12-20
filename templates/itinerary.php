<?php
/**
 * Itinerary block: days as native open-and-close panels (no script needed).
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/itinerary.php to change it.
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$days = $trip ? (array) get_post_meta( $trip, 'jrnl_itinerary', true ) : array();
if ( ! $days ) {
	return;
}
$intro = trim( (string) get_post_meta( $trip, 'jrnl_itinerary_intro', true ) );
echo wp_kses( '<div ' . $wrapper . '>' . ( '' !== $intro ? '<div class="jl-days-intro">' . wpautop( esc_html( $intro ) ) . '</div>' : '' ) . '<ol class="jl-days" role="list">', \Journeyline\Blocks::allowed_html() );
foreach ( array_values( $days ) as $i => $d ) {
	$open = ( 0 === $i && ! empty( $attrs['openFirst'] ) ) ? ' open' : '';
	echo wp_kses( '<li class="jl-day" data-stop="' . esc_attr( (string) ( $d['stop'] ?? '' ) ) . '"><details' . $open . '><summary>', \Journeyline\Blocks::allowed_html() );
	/* translators: %d: day number */
	echo '<span class="jl-day-no">' . esc_html( sprintf( __( 'Day %d', 'journeyline' ), $i + 1 ) ) . '</span><span class="jl-day-title">' . esc_html( (string) ( $d['title'] ?? '' ) ) . '</span></summary>';
	echo '<div class="jl-day-body">';
	if ( ! empty( $d['body'] ) ) {
		echo wp_kses_post( wpautop( esc_html( (string) $d['body'] ) ) );
	}
	$meta = array();
	if ( ! empty( $d['meals'] ) ) {
		/* translators: %s: meals, e.g. B, L, D */
		$meta[] = sprintf( __( 'Meals: %s', 'journeyline' ), $d['meals'] );
	}
	if ( ! empty( $d['overnight'] ) ) {
		/* translators: %s: place */
		$meta[] = sprintf( __( 'Overnight: %s', 'journeyline' ), $d['overnight'] );
	}
	if ( $meta ) {
		echo '<p class="jl-day-meta">';
		foreach ( $meta as $m ) {
			echo '<span>' . esc_html( $m ) . '</span>';
		}
		echo '</p>';
	}
	echo \Journeyline\Places::day_html( $d ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside, part by part.
	echo '</div></details></li>';
}
echo '</ol></div>';
