<?php
/**
 * Date alerts block: "Tell me when new dates are published". Variables: $attrs, $trip, $wrapper.
 * Copy to yourtheme/journeyline/date-alerts.php to change it.
 *
 * On a trip it is for that trip; on a destination page, for that destination; elsewhere, for the
 * destination chosen in the block, or any new dates.
 *
 * @package Journeyline
 */

use Journeyline\Alerts;
use Journeyline\Content_Types;
use Journeyline\Enquiries;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$uid  = wp_unique_id( 'jl-alert-' );
$dest = 0;
if ( ! $trip ) {
	$here = get_queried_object();
	if ( $here instanceof \WP_Term && Content_Types::DESTINATION === $here->taxonomy ) {
		$dest = (int) $here->term_id;
	} elseif ( '' !== (string) ( $attrs['destination'] ?? '' ) ) {
		$t    = get_term_by( 'slug', (string) $attrs['destination'], Content_Types::DESTINATION );
		$dest = $t ? (int) $t->term_id : 0;
	}
}
$heading = '' !== (string) ( $attrs['heading'] ?? '' ) ? (string) $attrs['heading'] : __( 'Hear about new dates first', 'journeyline' );
/* translators: %s: trip or destination */
$intro   = $trip || $dest ? sprintf( __( 'Leave your email and we will tell you when we publish new dates for %s. Nothing else.', 'journeyline' ), Alerts::label( $trip, $dest ) ) : __( 'Leave your email and we will tell you when we publish new dates. Nothing else.', 'journeyline' );
$privacy = get_privacy_policy_url();

echo wp_kses( '<div ' . $wrapper . '>', \Journeyline\Blocks::allowed_html() );
echo '<div class="jl-alerts"><p class="jl-alerts-title">' . esc_html( $heading ) . '</p><p class="jl-alerts-intro">' . esc_html( $intro ) . '</p>';
echo '<form class="jl-form jl-alerts-form" method="post" action="' . esc_url( rest_url( Enquiries::ROUTE . '/alert' ) ) . '" data-jl-enquiry data-jl-own-action data-err-consent="' . esc_attr__( 'Tick the box so we can email you.', 'journeyline' ) . '" novalidate>';
echo '<input type="hidden" name="trip" value="' . esc_attr( (string) $trip ) . '"><input type="hidden" name="destination" value="' . esc_attr( (string) $dest ) . '"><input type="hidden" name="_t" value="' . esc_attr( (string) time() ) . '">';
echo '<p class="jl-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'journeyline' ) . '<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></p>';
echo '<p class="jl-field"><label for="' . esc_attr( $uid ) . '-email">' . esc_html__( 'Email', 'journeyline' ) . '</label><input id="' . esc_attr( $uid ) . '-email" name="email" type="email" required aria-required="true" autocomplete="email"><span class="jl-error" id="' . esc_attr( $uid ) . '-email-e" aria-live="polite"></span></p>';
echo '<p class="jl-field jl-wide jl-consent"><input id="' . esc_attr( $uid ) . '-consent" name="consent" type="checkbox" value="1" required aria-required="true"><label for="' . esc_attr( $uid ) . '-consent">' . esc_html__( 'Email me about new dates. I can stop this at any time.', 'journeyline' );
if ( $privacy ) {
	echo ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy policy', 'journeyline' ) . '</a>';
}
echo '</label><span class="jl-error" id="' . esc_attr( $uid ) . '-consent-e" aria-live="polite"></span></p>';
echo '<p class="jl-actions jl-wide"><button type="submit" class="jl-submit wp-element-button">' . esc_html__( 'Tell me', 'journeyline' ) . '</button><span class="jl-status" role="status" aria-live="polite"></span></p>';
echo '</form><div class="jl-sent" hidden tabindex="-1"><p class="jl-sent-title">' . esc_html__( 'Thank you. We will email you when new dates are out.', 'journeyline' ) . '</p></div></div>';
echo '</div>';
