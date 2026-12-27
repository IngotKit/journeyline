<?php
/**
 * Departure calendar block: upcoming departures month by month. Variables: $attrs, $trip, $wrapper.
 * Copy to yourtheme/journeyline/departure-calendar.php to change it.
 *
 * Each month is a table of days, with the days that have a departure marked, and the month's
 * departures listed underneath. With the page's script, one month shows at a time with buttons to
 * move between them; without it, every month shows in turn.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Departures;
use Journeyline\I18n;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$only = ( 'all' !== $attrs['scope'] && $trip ) ? $trip : 0;
$ids  = Departures::upcoming( array( 'visible' => true, 'trip' => $only, 'destination' => (string) ( $attrs['destination'] ?? '' ) ) );
if ( ! $ids ) {
	echo wp_kses( '<div ' . $wrapper . '><p class="jl-empty">' . esc_html__( 'No upcoming dates at the moment.', 'journeyline' ) . '</p></div>', Blocks::allowed_html() );
	return;
}

$months = array();
foreach ( $ids as $id ) {
	$start = (string) get_post_meta( $id, 'jrnl_start', true );
	$months[ substr( $start, 0, 7 ) ][ (int) substr( $start, 8, 2 ) ][] = $id;
}
$months   = array_slice( $months, 0, max( 1, min( 24, (int) $attrs['months'] ) ), true );
$week     = (int) get_option( 'start_of_week', 1 );
$uid      = wp_unique_id( 'jl-cal-' );
$daynames = array();
for ( $i = 0; $i < 7; $i++ ) {
	$ts         = strtotime( 'Sunday +' . ( ( $week + $i ) % 7 ) . ' days', 0 );
	$daynames[] = array( wp_date( 'D', $ts, new \DateTimeZone( 'UTC' ) ), wp_date( 'l', $ts, new \DateTimeZone( 'UTC' ) ) );
}

echo wp_kses( '<div ' . $wrapper . '>', Blocks::allowed_html() );
echo '<div class="jl-cal" id="' . esc_attr( $uid ) . '" data-jl-cal>';
echo '<div class="jl-cal-nav" hidden><button type="button" class="jl-cal-prev" aria-controls="' . esc_attr( $uid ) . '">' . esc_html__( 'Previous month', 'journeyline' ) . '</button><p class="jl-cal-now" aria-live="polite"></p><button type="button" class="jl-cal-next" aria-controls="' . esc_attr( $uid ) . '">' . esc_html__( 'Next month', 'journeyline' ) . '</button></div>';
foreach ( $months as $ym => $days ) {
	$first = strtotime( $ym . '-01' );
	$title = wp_date( 'F Y', $first );
	$count = (int) gmdate( 't', $first );
	$lead  = ( (int) gmdate( 'w', $first ) - $week + 7 ) % 7;
	echo '<section class="jl-cal-month" data-month="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '">';
	echo '<table class="jl-cal-grid"><caption>' . esc_html( $title ) . '</caption><thead><tr>';
	foreach ( $daynames as $d ) {
		echo '<th scope="col"><abbr title="' . esc_attr( $d[1] ) . '">' . esc_html( $d[0] ) . '</abbr></th>';
	}
	echo '</tr></thead><tbody><tr>';
	for ( $i = 0; $i < $lead; $i++ ) {
		echo '<td class="jl-cal-pad"></td>';
	}
	for ( $day = 1; $day <= $count; $day++ ) {
		if ( $day > 1 && 0 === ( $lead + $day - 1 ) % 7 ) {
			echo '</tr><tr>';
		}
		if ( empty( $days[ $day ] ) ) {
			echo '<td><span class="jl-cal-day">' . esc_html( (string) $day ) . '</span></td>';
			continue;
		}
		$first_dep = (int) $days[ $day ][0];
		$st        = Departures::status( $first_dep );
		$n         = count( $days[ $day ] );
		$date      = wp_date( 'j F Y', strtotime( $ym . '-' . sprintf( '%02d', $day ) ) );
		/* translators: 1: number of departures, 2: date */
		$label = sprintf( _n( '%1$d departure on %2$s', '%1$d departures on %2$s', $n, 'journeyline' ), $n, $date );
		echo '<td class="jl-cal-has jl-cal-' . esc_attr( $st['key'] ) . '"><a class="jl-cal-day" href="#' . esc_attr( $uid . '-d' . $first_dep ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html( (string) $day ) . '</a></td>';
	}
	$tail = ( 7 - ( $lead + $count ) % 7 ) % 7;
	for ( $i = 0; $i < $tail; $i++ ) {
		echo '<td class="jl-cal-pad"></td>';
	}
	echo '</tr></tbody></table><ul class="jl-cal-list">';
	foreach ( $days as $day => $deps ) {
		foreach ( $deps as $id ) {
			$tid   = I18n::here( (int) get_post_meta( $id, 'jrnl_trip_id', true ) );
			$st    = Departures::status( $id );
			$price = Departures::price_of( $id );
			$end   = (string) get_post_meta( $id, 'jrnl_end', true );
			$start = (string) get_post_meta( $id, 'jrnl_start', true );
			$url   = add_query_arg( array( 'trip' => $tid, 'departure' => $id ), get_permalink( $tid ) ) . '#enquire';
			echo '<li id="' . esc_attr( $uid . '-d' . $id ) . '" tabindex="-1"><span class="jl-cal-when">' . esc_html( wp_date( 'j M', strtotime( $start ) ) . ( $end ? ' ' . __( 'to', 'journeyline' ) . ' ' . wp_date( 'j M', strtotime( $end ) ) : '' ) ) . '</span>';
			if ( ! $only ) {
				echo '<a class="jl-cal-trip" href="' . esc_url( get_permalink( $tid ) ) . '">' . esc_html( get_the_title( $tid ) ) . '</a>';
			}
			if ( $price ) {
				/* translators: %s: price */
				echo '<span class="jl-cal-price">' . esc_html( sprintf( __( 'From %s', 'journeyline' ), Departures::price( $price ) ) ) . '</span>';
			} elseif ( Departures::on_request( $tid ) ) {
				echo '<span class="jl-cal-price">' . esc_html__( 'Price on request', 'journeyline' ) . '</span>';
			}
			echo '<span class="jl-badge jl-badge-' . esc_attr( $st['key'] ) . '">' . esc_html( $st['label'] ) . '</span>';
			echo '<a class="jl-cal-ask" href="' . esc_url( $url ) . '">' . esc_html( 'sold-out' === $st['key'] ? __( 'Join the waitlist', 'journeyline' ) : __( 'Ask about this date', 'journeyline' ) ) . '</a></li>';
		}
	}
	echo '</ul></section>';
}
echo '</div></div>';
