<?php
/**
 * "Add to your trip" block: the experiences offered on the current trip, as cards with a photo, a
 * short description, how long it takes and the price.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-experiences.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Experiences;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$list = $trip ? Experiences::for_trip( $trip ) : array();
if ( ! $list ) {
	return;
}
/**
 * Whether guests choose these on the booking form (the Bookings add-on says so when online booking is on).
 *
 * @param bool $book True when they do.
 * @param int  $trip Trip ID.
 */
$book = (bool) apply_filters( 'journeyline_experiences_bookable', false, $trip );
echo wp_kses( '<div ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() );
if ( ! empty( $attrs['showHeading'] ) ) { // With the block, so a trip with nothing to add shows no empty heading.
	echo '<h2 class="jl-exp-title">' . esc_html( '' !== (string) ( $attrs['heading'] ?? '' ) ? (string) $attrs['heading'] : __( 'Add to your trip', 'journeyline' ) ) . '</h2>';
}
echo '<p class="jl-exp-intro">' . esc_html( $book ? __( 'Optional, and not included in the price. Choose them when you book.', 'journeyline' ) : __( 'Optional, and not included in the price. Ask us to add them.', 'journeyline' ) ) . '</p>';
echo '<ul class="jl-exp-list" role="list">';
foreach ( $list as $e ) {
	$meta = array_filter( array( $e['duration'], Experiences::price_text( $e ) ) );
	echo '<li class="jl-exp-card">';
	if ( $e['photo'] ) {
		echo wp_kses( wp_get_attachment_image( $e['photo'], 'medium_large', false, array( 'class' => 'jl-exp-photo', 'loading' => 'lazy' ) ), \Journeyline\Blocks::allowed_html() );
	}
	echo '<div class="jl-exp-body"><h3 class="jl-exp-name">' . esc_html( $e['label'] ) . '</h3>';
	if ( '' !== $e['line'] ) {
		echo '<p class="jl-exp-line">' . esc_html( $e['line'] ) . '</p>';
	}
	if ( $meta ) {
		echo '<p class="jl-exp-meta">' . esc_html( implode( ' · ', $meta ) ) . '</p>';
	}
	echo \Journeyline\More_Details::html( $e['label'], $e['more'] ?? '', $e['photos'] ?? array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '</div></li>';
}
echo '</ul></div>';
