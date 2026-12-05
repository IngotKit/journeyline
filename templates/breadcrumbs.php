<?php
/**
 * Breadcrumbs block: where the current trip, destination, trip style or host page sits, from
 * the home page down. Prints nothing elsewhere.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/breadcrumbs.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Seo;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$trail = Seo::trail();
if ( count( $trail ) < 2 ) {
	return;
}
echo wp_kses( '<nav ' . $wrapper . ' aria-label="' . esc_attr__( 'Breadcrumbs', 'journeyline' ) . '"><ol>', \Journeyline\Blocks::allowed_html() );
$last = count( $trail ) - 1;
foreach ( $trail as $i => $t ) {
	echo '<li>' . ( $i === $last ? '<span aria-current="page">' . esc_html( $t[0] ) . '</span>' : '<a href="' . esc_url( $t[1] ) . '">' . esc_html( $t[0] ) . '</a>' ) . '</li>';
}
echo '</ol></nav>';
