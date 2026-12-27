<?php
/**
 * Trip facts block. Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-facts.php to change it.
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
$facts = array();
$price = Blocks::from_price( $trip );
if ( $price ) {
	$was     = Blocks::from_was( $trip );
	/* translators: 1: old price, 2: amount saved */
	$facts[] = array( __( 'From', 'journeyline' ), Departures::price( $price ), $was ? sprintf( __( 'per person, was %1$s (save %2$s)', 'journeyline' ), Departures::price( $was ), Departures::price( $was - $price ) ) : __( 'per person', 'journeyline' ) );
} elseif ( Departures::on_request( $trip ) ) {
	$facts[] = array( __( 'Price', 'journeyline' ), __( 'On request', 'journeyline' ), '' );
}
$days   = (int) get_post_meta( $trip, 'jrnl_days', true );
$nights = (int) get_post_meta( $trip, 'jrnl_nights', true );
if ( $days ) {
	/* translators: %d: number of days */
	$length = sprintf( _n( '%d day', '%d days', $days, 'journeyline' ), $days );
	/* translators: %d: number of nights */
	$length_nights = $nights ? sprintf( _n( '%d night', '%d nights', $nights, 'journeyline' ), $nights ) : '';
	$facts[]       = array( __( 'Length', 'journeyline' ), $length, $length_nights );
}
$level = (int) get_post_meta( $trip, 'jrnl_activity', true );
if ( $level ) {
	/* translators: %d: level 1 to 5 */
	$facts[] = array( __( 'Activity level', 'journeyline' ), sprintf( __( '%d of 5', 'journeyline' ), $level ), '', $level );
}
$min = (int) get_post_meta( $trip, 'jrnl_group_min', true );
$max = (int) get_post_meta( $trip, 'jrnl_group_max', true );
$min = $min ? $min : (int) Settings::get( 'min_group' );
$max = $max ? $max : (int) Settings::get( 'max_group' );
/* translators: 1: smallest group, 2: largest group */
$facts[] = array( __( 'Group size', 'journeyline' ), sprintf( __( '%1$d to %2$d', 'journeyline' ), $min, $max ), __( 'guests', 'journeyline' ) );
$next = Departures::upcoming( array( 'visible' => true, 'trip' => $trip, 'limit' => 1 ) );
if ( $next ) {
	$st      = Departures::status( $next[0] );
	$facts[] = array( __( 'Next departure', 'journeyline' ), wp_date( 'j M Y', strtotime( (string) get_post_meta( $next[0], 'jrnl_start', true ) ) ), trim( $st['note'] . ( 'guaranteed' === $st['key'] ? ' · ' . $st['label'] : '' ), ' ·' ) );
}
echo wp_kses( '<dl ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() );
foreach ( $facts as $f ) {
	echo '<div class="jl-fact"><dt>' . esc_html( $f[0] ) . '</dt><dd><span class="jl-fact-value">' . esc_html( $f[1] ) . '</span>';
	if ( ! empty( $f[3] ) ) {
		echo '<span class="jl-meter" aria-hidden="true">';
		for ( $i = 1; $i <= 5; $i++ ) {
			echo '<i' . ( $i <= $f[3] ? ' class="on"' : '' ) . '></i>';
		}
		echo '</span>';
	}
	if ( $f[2] ) {
		echo '<span class="jl-fact-note">' . esc_html( $f[2] ) . '</span>';
	}
	echo '</dd></div>';
}
echo '</dl>';
