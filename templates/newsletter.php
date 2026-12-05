<?php
/**
 * Newsletter sign-up block. Variables: $attrs, $trip, $wrapper.
 * Copy to yourtheme/journeyline/newsletter.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Enquiries;
use Journeyline\Newsletter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$uid     = wp_unique_id( 'jl-news-' );
$heading = '' !== (string) ( $attrs['heading'] ?? '' ) ? (string) $attrs['heading'] : __( 'Our newsletter', 'journeyline' );
$intro   = (string) ( $attrs['intro'] ?? '' );
$button  = '' !== (string) ( $attrs['button'] ?? '' ) ? (string) $attrs['button'] : __( 'Sign up', 'journeyline' );
$privacy = get_privacy_policy_url();
$thanks  = Newsletter::double_opt_in() ? __( 'Nearly there. Check your inbox and press the link to confirm.', 'journeyline' ) : __( 'Thank you, you are on the list.', 'journeyline' );

echo wp_kses( '<div ' . $wrapper . '>', Blocks::allowed_html() );
echo '<div class="jl-news">';
if ( '' !== $heading ) {
	echo '<p class="jl-news-title">' . esc_html( $heading ) . '</p>';
}
if ( '' !== $intro ) {
	echo '<p class="jl-news-intro">' . esc_html( $intro ) . '</p>';
}
echo '<form class="jl-form jl-news-form" method="post" action="' . esc_url( rest_url( Enquiries::ROUTE . '/subscribe' ) ) . '" data-jl-enquiry data-jl-own-action data-err-consent="' . esc_attr__( 'Tick the box so we can email you.', 'journeyline' ) . '" novalidate>';
echo '<input type="hidden" name="_t" value="' . esc_attr( (string) time() ) . '">';
echo '<p class="jl-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'journeyline' ) . '<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></p>';
if ( ! empty( $attrs['showName'] ) ) {
	echo '<p class="jl-field"><label for="' . esc_attr( $uid ) . '-name">' . esc_html__( 'First name', 'journeyline' ) . ' <span class="jl-optional">' . esc_html__( '(optional)', 'journeyline' ) . '</span></label><input id="' . esc_attr( $uid ) . '-name" name="nl_name" type="text" autocomplete="given-name"></p>';
}
echo '<p class="jl-field"><label for="' . esc_attr( $uid ) . '-email">' . esc_html__( 'Email', 'journeyline' ) . '</label><input id="' . esc_attr( $uid ) . '-email" name="email" type="email" required aria-required="true" autocomplete="email"><span class="jl-error" id="' . esc_attr( $uid ) . '-email-e" aria-live="polite"></span></p>';
echo '<p class="jl-field jl-wide jl-consent"><input id="' . esc_attr( $uid ) . '-consent" name="consent" type="checkbox" value="1" required aria-required="true"><label for="' . esc_attr( $uid ) . '-consent">' . esc_html__( 'Email me the newsletter. I can unsubscribe at any time.', 'journeyline' );
if ( $privacy ) {
	echo ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy policy', 'journeyline' ) . '</a>';
}
echo '</label><span class="jl-error" id="' . esc_attr( $uid ) . '-consent-e" aria-live="polite"></span></p>';
echo '<p class="jl-actions jl-wide"><button type="submit" class="jl-submit wp-element-button">' . esc_html( $button ) . '</button><span class="jl-status" role="status" aria-live="polite"></span></p>';
echo '</form><div class="jl-sent" hidden tabindex="-1"><p class="jl-sent-title">' . esc_html( $thanks ) . '</p></div></div>';
echo '</div>';
