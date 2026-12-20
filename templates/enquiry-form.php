<?php
/**
 * Enquiry form block. Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/enquiry-form.php to change it.
 * The form works without the page's script too (it posts to the same address and shows a plain answer).
 *
 * @package Journeyline
 */

use Journeyline\Departures;
use Journeyline\Enquiries;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$uid      = wp_unique_id( 'jl-enq-' );
$deps     = $trip ? Departures::upcoming( array( 'trip' => $trip ) ) : array();
$pre      = isset( $_GET['departure'] ) ? absint( $_GET['departure'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only preselects an option.
$button   = '' !== (string) $attrs['button'] ? (string) $attrs['button'] : __( 'Send', 'journeyline' );
$privacy  = get_privacy_policy_url();
$holds    = \Journeyline\Holds::on();
$field    = function ( $name, $label, $type = 'text', $req = false, $auto = '' ) use ( $uid ) {
	$id = $uid . '-' . $name;
	printf(
		'<p class="jl-field"><label for="%1$s">%2$s%3$s</label><input id="%1$s" name="%4$s" type="%5$s"%6$s%7$s><span class="jl-error" id="%1$s-e" aria-live="polite"></span></p>',
		esc_attr( $id ),
		esc_html( $label ),
		$req ? '' : ' <span class="jl-optional">' . esc_html__( '(optional)', 'journeyline' ) . '</span>',
		esc_attr( $name ),
		esc_attr( $type ),
		$req ? ' required aria-required="true"' : '',
		$auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : ''
	);
};

echo wp_kses( '<div ' . $wrapper . ' id="enquire">', \Journeyline\Blocks::allowed_html() );
echo '<form class="jl-form" method="post" action="' . esc_url( rest_url( Enquiries::ROUTE . '/enquiry' ) ) . '" data-jl-enquiry novalidate>';
echo '<input type="hidden" name="form" value="' . esc_attr( $trip ? 'trip' : 'enquiry' ) . '"><input type="hidden" name="trip" value="' . esc_attr( (string) $trip ) . '"><input type="hidden" name="_t" value="' . esc_attr( (string) time() ) . '">';
echo '<p class="jl-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'journeyline' ) . '<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></p>';
$field( 'name', __( 'Your name', 'journeyline' ), 'text', true, 'name' );
$field( 'email', __( 'Email', 'journeyline' ), 'email', true, 'email' );
if ( ! empty( $attrs['showTopic'] ) ) {
	$field( 'topic', __( 'What is it about?', 'journeyline' ) );
}
if ( ! isset( $attrs['showPhone'] ) || ! empty( $attrs['showPhone'] ) ) {
	$pid = $uid . '-phone';
	echo '<p class="jl-field"><label for="' . esc_attr( $pid ) . '">' . esc_html__( 'Phone or WhatsApp', 'journeyline' ) . ' <span class="jl-optional">' . esc_html__( '(optional)', 'journeyline' ) . '</span></label>' . \Journeyline\Phone::field( 'phone', $pid ) . '<span class="jl-error" id="' . esc_attr( $pid ) . '-e" aria-live="polite"></span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Phone::field() escapes each part.
}
$field( 'country', __( 'Where you live', 'journeyline' ), 'text', false, 'country-name' );
if ( $deps ) {
	$sid = $uid . '-departure';
	echo '<p class="jl-field"><label for="' . esc_attr( $sid ) . '">' . esc_html__( 'Preferred date', 'journeyline' ) . '</label><select id="' . esc_attr( $sid ) . '" name="departure"><option value="">' . esc_html__( 'Another date, or privately', 'journeyline' ) . '</option>';
	foreach ( $deps as $d ) {
		$st = Departures::status( $d );
		printf( '<option value="%1$d"%2$s%3$s%5$s>%4$s</option>', (int) $d, selected( $pre, $d, false ), 'sold-out' === $st['key'] ? ' data-full="1"' : '', esc_html( wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ) . ' · ' . $st['label'] ), $holds && $st['bookable'] ? ' data-hold="' . (int) $st['seats_left'] . '"' : '' );
	}
	echo '</select></p>';
	if ( $holds ) {
		$hid = $uid . '-hold';
		echo '<p class="jl-field jl-wide jl-hold" hidden><span class="jl-hold-row"><input id="' . esc_attr( $hid ) . '" name="hold" type="checkbox" value="1"><label for="' . esc_attr( $hid ) . '">';
		/* translators: %d: hours */
		echo esc_html( sprintf( __( 'Hold my seats for %d hours while we talk. There is nothing to pay.', 'journeyline' ), \Journeyline\Holds::hours() ) ) . '</label></span>';
		if ( empty( $attrs['showTravellers'] ) ) {
			echo '<label class="jl-hold-seats">' . esc_html__( 'Seats', 'journeyline' ) . ' <input name="hold_seats" type="number" min="1" max="20" step="1" value="1" inputmode="numeric"></label>';
		}
		echo '<span class="jl-error" id="' . esc_attr( $hid ) . '-e" aria-live="polite"></span></p>';
	}
	echo '<p class="jl-wide jl-waitnote" hidden role="status">' . esc_html__( 'This date is full. Send your details and we\'ll add you to its waitlist and let you know if a place comes up.', 'journeyline' ) . '</p>';
}
if ( ! empty( $attrs['showTravellers'] ) ) {
	$tid = $uid . '-travellers';
	echo '<p class="jl-field"><label for="' . esc_attr( $tid ) . '">' . esc_html__( 'Travellers', 'journeyline' ) . '</label><input id="' . esc_attr( $tid ) . '" name="travellers" type="number" min="1" max="50" step="1" value="2" inputmode="numeric"></p>';
}
$mid = $uid . '-message';
echo '<p class="jl-field jl-wide"><label for="' . esc_attr( $mid ) . '">' . esc_html__( 'Your message', 'journeyline' ) . ' <span class="jl-optional">' . esc_html__( '(optional)', 'journeyline' ) . '</span></label><textarea id="' . esc_attr( $mid ) . '" name="message" rows="4"></textarea></p>';
$cid = $uid . '-consent';
echo '<p class="jl-field jl-wide jl-consent"><input id="' . esc_attr( $cid ) . '" name="consent" type="checkbox" value="1" required aria-required="true"><label for="' . esc_attr( $cid ) . '">' . esc_html__( 'I agree that you can use these details to reply to me.', 'journeyline' );
if ( $privacy ) {
	echo ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy policy', 'journeyline' ) . '</a>';
}
echo '</label><span class="jl-error" id="' . esc_attr( $cid ) . '-e" aria-live="polite"></span></p>';
if ( \Journeyline\Settings::get( 'newsletter_on_enquiry' ) ) {
	$nid = $uid . '-newsletter';
	echo '<p class="jl-field jl-wide jl-consent"><input id="' . esc_attr( $nid ) . '" name="newsletter" type="checkbox" value="1"><label for="' . esc_attr( $nid ) . '">' . esc_html__( 'Send me the newsletter too. I can unsubscribe at any time.', 'journeyline' ) . '</label></p>';
}
echo '<p class="jl-actions jl-wide"><button type="submit" class="jl-submit wp-element-button">' . esc_html( $button ) . '</button><span class="jl-status" role="status" aria-live="polite"></span></p>';
echo '</form><div class="jl-sent" hidden tabindex="-1"><p class="jl-sent-title">' . esc_html__( 'Thank you. Your message is on its way.', 'journeyline' ) . '</p><p>' . esc_html__( 'We usually reply within 24 hours.', 'journeyline' ) . '</p></div>';
echo '</div>';
