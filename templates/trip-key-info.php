<?php
/**
 * Key information block: the facts a traveller needs before booking, in one place: dates and
 * nights, group size, price, what is included and not, the booking terms, and (for operators
 * selling package holidays to travellers in the EU) the link to the standard information form.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-key-info.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Departures;
use Journeyline\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

if ( ! $trip ) {
	return;
}
$rows   = array();
$days   = (int) get_post_meta( $trip, 'jrnl_days', true );
$nights = (int) get_post_meta( $trip, 'jrnl_nights', true );
if ( $days ) {
	/* translators: %d: days */
	$len = sprintf( _n( '%d day', '%d days', $days, 'journeyline' ), $days );
	/* translators: %d: nights */
	$rows[ __( 'Length', 'journeyline' ) ] = $nights ? $len . ', ' . sprintf( _n( '%d night', '%d nights', $nights, 'journeyline' ), $nights ) : $len;
}
$deps = Departures::upcoming( array( 'visible' => true, 'trip' => $trip, 'limit' => 3 ) );
if ( $deps ) {
	$rows[ __( 'Next dates', 'journeyline' ) ] = implode( ', ', array_map( static fn( $d ) => wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ), $deps ) );
}
$min = (int) get_post_meta( $trip, 'jrnl_group_min', true );
$max = (int) get_post_meta( $trip, 'jrnl_group_max', true );
$min = $min ? $min : (int) Settings::get( 'min_group' );
$max = $max ? $max : (int) Settings::get( 'max_group' );
if ( $max ) {
	/* translators: 1: smallest group, 2: largest group */
	$rows[ __( 'Group size', 'journeyline' ) ] = $min && $min !== $max ? sprintf( __( '%1$d to %2$d guests', 'journeyline' ), $min, $max ) : sprintf( _n( 'Up to %d guest', 'Up to %d guests', $max, 'journeyline' ), $max );
}
$price = Blocks::from_price( $trip );
if ( $price ) {
	/* translators: %s: price */
	$rows[ __( 'Price', 'journeyline' ) ] = sprintf( __( 'From %s per person', 'journeyline' ), Departures::price( $price ) );
} elseif ( Departures::on_request( $trip ) ) {
	$rows[ __( 'Price', 'journeyline' ) ] = __( 'On request', 'journeyline' );
}
foreach ( array( 'jrnl_included' => __( 'Included', 'journeyline' ), 'jrnl_excluded' => __( 'Not included', 'journeyline' ) ) as $key => $label ) {
	$items = array_filter( (array) get_post_meta( $trip, $key, true ) );
	if ( $items ) {
		$rows[ $label ] = implode( '; ', $items );
	}
}
/**
 * Costs every guest pays on top of the trip's price (a booking fee, a permit paid locally), one
 * line each. The Bookings add-on lists the trip's required extras.
 *
 * @param string[] $fees Lines.
 * @param int      $trip Trip ID.
 */
$fees = (array) apply_filters( 'journeyline_trip_fees', array(), $trip );
if ( $fees ) {
	$rows[ __( 'Also to pay', 'journeyline' ) ] = implode( '; ', $fees );
}
$age = (int) get_post_meta( $trip, 'jrnl_min_age', true );
if ( $age ) {
	/* translators: %d: age */
	$rows[ __( 'Minimum age', 'journeyline' ) ] = sprintf( __( '%d years', 'journeyline' ), $age );
}
$links = array();
$terms = (string) Settings::get( 'terms_url' );
if ( $terms ) {
	$links[] = '<a href="' . esc_url( $terms ) . '">' . esc_html__( 'Booking terms', 'journeyline' ) . '</a>';
}
$pti = (string) Settings::get( 'package_url' );
if ( $pti ) {
	$links[] = '<a href="' . esc_url( $pti ) . '">' . esc_html__( 'Your rights as a package traveller', 'journeyline' ) . '</a>';
}
if ( ! $rows ) {
	return;
}
echo wp_kses( '<div ' . $wrapper . '><dl class="jl-keyinfo">', Blocks::allowed_html() );
foreach ( $rows as $label => $value ) {
	echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
}
echo '</dl>';
if ( $links ) {
	echo wp_kses( '<p class="jl-keyinfo-links">' . implode( ' · ', $links ) . '</p>', Blocks::allowed_html() );
}
echo '</div>';
