<?php
/**
 * Trip details block: everything about the current trip in one place, each part with its heading:
 * facts, highlights, day by day, route map, included, not included, experiences to add, photos, dates, questions, enquiry form.
 * Parts with nothing in them are left out. Used by the ready-made trip page and on classic themes.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-details.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

if ( ! $trip ) {
	return;
}

$word  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) Settings::get( 'trip_label' ) ) : strtolower( (string) Settings::get( 'trip_label' ) );
$parts = array();
$parts[] = array( '', 'trip-summary', array() );
if ( ! empty( $attrs['showFacts'] ) ) {
	$parts[] = array( '', 'trip-facts', array() );
}
$parts[] = array( __( 'Highlights', 'journeyline' ), 'trip-list', array( 'which' => 'highlights' ) );
$parts[] = array( __( 'Day by day', 'journeyline' ), 'itinerary', array() );
$parts[] = array( '', 'trip-download', array() );
$parts[] = array( __( 'The route', 'journeyline' ), 'trip-map', array() );
$parts[] = array( __( 'What\'s included', 'journeyline' ), 'trip-list', array( 'which' => 'included' ) );
$parts[] = array( __( 'Not included', 'journeyline' ), 'trip-list', array( 'which' => 'excluded' ) );
$parts[] = array( __( 'Add to your trip', 'journeyline' ), 'trip-experiences', array( 'showHeading' => false ) );
$parts[] = array( __( 'Your hosts', 'journeyline' ), 'trip-hosts', array() );
$parts[] = array( __( 'Photos', 'journeyline' ), 'trip-gallery', array() );
$parts[] = array( __( 'Dates and prices', 'journeyline' ), 'departures', array( 'scope' => 'trip' ) );
$parts[] = array( __( 'Questions', 'journeyline' ), 'trip-faqs', array( 'oneOpen' => ! empty( $attrs['oneOpen'] ) ) );
$parts[] = array( __( 'Key information', 'journeyline' ), 'trip-key-info', array() );
if ( ! empty( $attrs['showForm'] ) ) {
	/* translators: %s: the site's word for a trip, in lower case, such as "trip" or "tour". */
	$parts[] = array( sprintf( __( 'Ask about this %s', 'journeyline' ), $word ), 'enquiry-form', array() );
}

/**
 * Change the parts of the Trip details block: each is array( heading, block name, attributes ).
 * A block name with a slash (an add-on's block, such as journeyline/reviews) is drawn as that block.
 *
 * @param array $parts Parts in order.
 * @param int   $trip  Trip ID.
 */
$parts = (array) apply_filters( 'journeyline_trip_details_parts', $parts, $trip );

$out = '';
foreach ( $parts as $i => $p ) {
	// Journeyline's own parts by short name; add-ons' parts by full block name, such as journeyline/reviews.
	$html = false !== strpos( (string) $p[1], '/' )
		? render_block( array( 'blockName' => (string) $p[1], 'attrs' => (array) $p[2], 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) )
		: Blocks::render( (string) $p[1], (array) $p[2], true );
	if ( '' === trim( $html ) ) {
		continue;
	}
	$hid  = 'jl-td-' . $trip . '-' . $i;
	$out .= '' !== (string) $p[0]
		? '<section class="jl-td-part" aria-labelledby="' . esc_attr( $hid ) . '"><h2 class="jl-td-title" id="' . esc_attr( $hid ) . '">' . esc_html( (string) $p[0] ) . '</h2>' . $html . '</section>'
		: '<div class="jl-td-part">' . $html . '</div>';
}
if ( '' === $out ) {
	return;
}
echo wp_kses( '<div ' . $wrapper . '>' . $out . '</div>', \Journeyline\Blocks::allowed_html() );
