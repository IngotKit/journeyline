<?php
/**
 * "Talk to us" bar: on phones and tablets, a bar fixed to the bottom of the screen with the
 * current trip's price, a WhatsApp button (when Messaging has a number) and a button to the
 * enquiry form. It appears once the visitor has scrolled a little, and steps aside while the
 * enquiry form is on screen. Optionally shown on large screens too.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/talk-bar.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Departures;
use Journeyline\Messaging;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$label = '' !== trim( (string) $attrs['label'] ) ? (string) $attrs['label'] : __( 'Talk to us', 'journeyline' );
$link  = '' !== trim( (string) $attrs['link'] ) ? (string) $attrs['link'] : '#enquire';
$price = '';
if ( $trip && ! empty( $attrs['showPrice'] ) ) {
	$from = Blocks::from_price( $trip );
	if ( $from ) {
		$price = '<small>' . esc_html__( 'From, per person', 'journeyline' ) . '</small><b>' . esc_html( Departures::price( $from ) ) . '</b>';
	} elseif ( Departures::on_request( $trip ) ) {
		$price = '<b>' . esc_html__( 'Price on request', 'journeyline' ) . '</b>';
	}
}
$wa = '';
if ( ! empty( $attrs['showWhatsApp'] ) && class_exists( '\Journeyline\Messaging' ) ) {
	$wa = Messaging::link( Messaging::message( $trip ? 'trip' : 'general', $trip ) );
}
/**
 * More buttons for the bar, printed before the main one (for example "Reserve your seat").
 *
 * @param string $html Buttons.
 * @param int    $trip Current trip, or 0.
 */
$more = (string) apply_filters( 'journeyline_talk_bar_buttons', '', $trip );

$html  = '<div ' . $wrapper . ' data-jl-bar' . ( ! empty( $attrs['desktop'] ) ? ' data-desktop' : '' ) . ' role="region" aria-label="' . esc_attr__( 'Quick actions', 'journeyline' ) . '"><div class="jl-bar-price">' . $price . '</div>';
$html .= $more;
if ( $wa ) {
	$html .= '<a class="jl-bar-wa" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener" data-jlm="bar" aria-label="' . esc_attr__( 'Chat on WhatsApp (opens WhatsApp)', 'journeyline' ) . '">' . Messaging::icon() . '</a>';
}
$html .= '<a class="jl-bar-talk" href="' . esc_url( $link ) . '" data-jl-event="talk_click" data-jl-label="bar">' . esc_html( $label ) . '</a></div>';
echo wp_kses( $html, Blocks::allowed_html() );
