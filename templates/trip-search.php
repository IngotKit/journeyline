<?php
/**
 * Trip search block: where, when, budget and length (and words, if switched on), with the matching trips below.
 * The choices come from the trips and departures that exist, so a search always finds something.
 * Works without JavaScript; the address holds the search, so it can be shared.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-search.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Search;
use Journeyline\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$choices  = Search::choices();
$picked   = Search::picked();
$searched = Search::searched();
$uid      = wp_unique_id( 'jl-search-' );
$plural   = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) Settings::get( 'trips_label' ) ) : strtolower( (string) Settings::get( 'trips_label' ) );
$action   = remove_query_arg( Search::PARAMS );
$path     = strtok( $action, '?' ); // A search form replaces the address's own settings, so they travel as hidden fields.
$keep     = array();
foreach ( $_GET as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only repeats the page's own address.
	if ( ! in_array( $k, Search::PARAMS, true ) && is_scalar( $v ) ) {
		$keep[ sanitize_key( $k ) ] = sanitize_text_field( wp_unslash( (string) $v ) );
	}
}
$fields   = array(
	'where'  => __( 'Where', 'journeyline' ),
	'when'   => __( 'When', 'journeyline' ),
	'budget' => __( 'Budget per person', 'journeyline' ),
	'length' => __( 'Length', 'journeyline' ),
);
$any      = array(
	'where'  => __( 'Anywhere', 'journeyline' ),
	'when'   => __( 'Any time', 'journeyline' ),
	'budget' => __( 'Any budget', 'journeyline' ),
	'length' => __( 'Any length', 'journeyline' ),
);

echo wp_kses( '<div ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() );
/* translators: %s: the site's word for several trips, in lower case */
echo '<form class="jl-search-form" method="get" action="' . esc_url( $path . '#' . $uid . '-results' ) . '" role="search" aria-label="' . esc_attr( sprintf( __( 'Search %s', 'journeyline' ), $plural ) ) . '">';
foreach ( $keep as $k => $v ) {
	echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
}
if ( ! empty( $attrs['showKeyword'] ) ) {
	printf( '<p class="jl-field jl-field-q"><label for="%1$s">%2$s</label><input type="search" id="%1$s" name="journeyline_q" value="%3$s" maxlength="100" placeholder="%4$s"></p>', esc_attr( $uid . '-q' ), esc_html__( 'Search', 'journeyline' ), esc_attr( $picked['q'] ), esc_attr__( 'A name or place', 'journeyline' ) );
}
foreach ( $fields as $key => $label ) {
	if ( ! $choices[ $key ] ) {
		continue;
	}
	printf( '<p class="jl-field"><label for="%1$s">%2$s</label><select id="%1$s" name="journeyline_%3$s"><option value="">%4$s</option>', esc_attr( $uid . '-' . $key ), esc_html( $label ), esc_attr( $key ), esc_html( $any[ $key ] ) );
	foreach ( $choices[ $key ] as $value => $text ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $value ), selected( $picked[ $key ], (string) $value, false ), esc_html( $text ) );
	}
	echo '</select></p>';
}
/* translators: %s: the site's word for several trips, in lower case */
echo '<p class="jl-search-go"><button type="submit" class="jl-submit wp-element-button">' . esc_html( sprintf( __( 'Find %s', 'journeyline' ), $plural ) ) . '</button>';
if ( $searched ) {
	echo ' <a class="jl-search-clear" href="' . esc_url( $action ) . '">' . esc_html__( 'Clear', 'journeyline' ) . '</a>';
}
echo '</p></form>';

if ( $searched || ! empty( $attrs['showAll'] ) ) {
	$ids = $searched ? Search::results( $picked ) : Search::results( array( 'where' => '', 'when' => '', 'budget' => '', 'length' => '', 'q' => '' ) );
	echo '<section class="jl-search-results" id="' . esc_attr( $uid . '-results' ) . '" tabindex="-1" aria-labelledby="' . esc_attr( $uid . '-count' ) . '">';
	if ( $searched ) {
		$n = count( $ids );
		/* translators: %d: number of trips found */
		$count = $n ? sprintf( _n( '%d trip matches your search.', '%d trips match your search.', $n, 'journeyline' ), $n ) : ( '' !== $picked['q'] ? __( 'Nothing matches all of that. Try fewer words, a different month or budget, or clear the search.', 'journeyline' ) : __( 'Nothing matches all of that. Try a different month or budget, or clear the search.', 'journeyline' ) );
		echo '<p class="jl-search-count" id="' . esc_attr( $uid . '-count' ) . '" role="status">' . esc_html( $count ) . '</p>';
	} else {
		/* translators: %s: the site's word for several trips */
		echo '<h2 class="screen-reader-text" id="' . esc_attr( $uid . '-count' ) . '">' . esc_html( sprintf( __( 'All %s', 'journeyline' ), $plural ) ) . '</h2>';
	}
	if ( $ids ) {
		echo wp_kses( Blocks::trip_cards( $ids, $attrs, $uid . '-list', (int) $attrs['limit'] ), \Journeyline\Blocks::allowed_html() );
	}
	echo '</section>';
}
echo '</div>';
