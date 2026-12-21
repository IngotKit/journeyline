<?php
/**
 * Printable booking: the guest's booking on clean pages, with the site's logo, the dates, who is
 * travelling, the price and payments, what is still to pay and when, and the trip day by day.
 * Opened from "Print your booking" on the booking page; only with the booking's secret link.
 * Search engines are asked not to list it. Copy to yourtheme/journeyline/print-booking.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Bookings\Bookings;
use Journeyline\Bookings\Connectors;
use Journeyline\Bookings\Emails;
use Journeyline\Bookings\Form;

defined( 'ABSPATH' ) || exit;

( static function ( $b ) {

$site   = get_bloginfo( 'name' );
$gift   = 'voucher' === ( $b['kind'] ?? '' );
$trip   = $b['trip'] ? \Journeyline\I18n::here( (int) $b['trip'] ) : 0;
$title  = $gift || '' !== (string) ( $b['title'] ?? '' ) || ! $trip ? Bookings::trip_name( $b ) : get_the_title( $trip );
$labels = Bookings::statuses();
$facts  = array( __( 'Booking reference', 'journeyline' ) => (string) $b['ref'] );
if ( ! $gift ) {
	$facts[ __( 'Dates', 'journeyline' ) ] = Bookings::date_text( $b );
}
$facts[ __( 'Status', 'journeyline' ) ] = (string) ( $labels[ $b['status'] ] ?? $b['status'] );
$facts[ __( 'Booked by', 'journeyline' ) ] = (string) $b['name'];
if ( ! $gift ) {
	$names = array_filter( (array) ( $b['names'] ?? array() ) );
	/* translators: %d: number of travellers */
	$facts[ __( 'Travellers', 'journeyline' ) ] = $names ? implode( ', ', $names ) : sprintf( _n( '%d traveller', '%d travellers', (int) $b['guests'], 'journeyline' ), (int) $b['guests'] );
}
$days     = $trip && ! $gift ? array_values( array_filter( (array) get_post_meta( $trip, 'jrnl_itinerary', true ) ) ) : array();
$included = $trip && ! $gift ? array_filter( (array) get_post_meta( $trip, 'jrnl_included', true ) ) : array();
$start    = (string) ( $b['start'] ?? '' );
$back     = Bookings::view_url( $b );
$contact  = Emails::company( $b );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<?php /* translators: 1: booking reference, 2: site name */ ?>
<title><?php echo esc_html( sprintf( __( 'Booking %1$s · %2$s', 'journeyline' ), $b['ref'], $site ) ); ?></title>
<?php \Journeyline\Brand::print_fonts(); ?>
<?php
wp_enqueue_style( 'journeyline-print', \Journeyline\URL . 'assets/print.css', array(), \Journeyline\VERSION );
\Journeyline\Brand::add_css( 'journeyline-print', \Journeyline\Brand::css() );
wp_print_styles( array( 'journeyline-print' ) );
wp_register_script( 'journeyline-actions', \Journeyline\URL . 'assets/actions.js', array(), \Journeyline\VERSION, true );
?>
</head>
<body>
<div class="jl-p-bar">
	<p><?php esc_html_e( 'To keep a copy, press "Download or print" and choose "Save as PDF" as the printer.', 'journeyline' ); ?></p>
	<button type="button" class="jl-p-btn" data-jl-print><?php esc_html_e( 'Download or print', 'journeyline' ); ?></button>
	<a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to your booking', 'journeyline' ); ?></a>
</div>
<main class="jl-p">
	<header class="jl-p-head">
		<div class="jl-p-brand"><?php echo wp_kses( \Journeyline\Brand::logo_html(), \Journeyline\Blocks::allowed_html() ); ?></div>
		<div class="jl-p-site"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?><br><?php echo esc_html( $contact ); ?></div>
	</header>

	<?php /* translators: %s: booking reference */ ?>
	<p class="jl-p-hook"><?php echo esc_html( sprintf( __( 'Booking %s', 'journeyline' ), $b['ref'] ) ); ?></p>
	<h1><?php echo esc_html( $title ); ?></h1>

	<dl class="jl-p-facts">
		<?php foreach ( $facts as $label => $value ) : ?>
			<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
		<?php endforeach; ?>
	</dl>

	<h2><?php esc_html_e( 'Price', 'journeyline' ); ?></h2>
	<div class="jl-p-sum"><?php echo wp_kses_post( Form::summary_html( $b ) ); ?></div>

	<?php if ( $b['payments'] ) : ?>
		<h2><?php esc_html_e( 'Payments', 'journeyline' ); ?></h2>
		<div class="jl-p-sum"><table><tbody>
			<?php foreach ( $b['payments'] as $p ) : ?>
				<tr><th scope="row"><?php echo esc_html( wp_date( 'j F Y', (int) $p['at'] ) . ( 'refund' === ( $p['kind'] ?? '' ) ? ' · ' . __( 'Refund', 'journeyline' ) : '' ) ); ?></th><td><?php echo esc_html( Connectors::money( 'refund' === ( $p['kind'] ?? '' ) ? -$p['amount'] : $p['amount'] ) ); ?></td></tr>
			<?php endforeach; ?>
			<tr class="jlb-total"><th scope="row"><?php esc_html_e( 'Still to pay', 'journeyline' ); ?></th><td><?php echo esc_html( Connectors::money( (float) $b['owing'] ) ); ?></td></tr>
		</tbody></table></div>
	<?php endif; ?>

	<?php if ( $days ) : ?>
		<h2><?php esc_html_e( 'Day by day', 'journeyline' ); ?></h2>
		<ol class="jl-p-days">
			<?php foreach ( $days as $i => $d ) : ?>
				<li class="jl-p-day">
					<?php
					/* translators: %d: day number */
					$label = sprintf( __( 'Day %d', 'journeyline' ), $i + 1 );
					$on    = '' !== $start ? wp_date( 'D j M', strtotime( $start . ' +' . $i . ' days' ) ) : '';
					?>
					<h3><span><?php echo esc_html( $label ); ?></span><?php echo esc_html( (string) ( $d['title'] ?? '' ) ); ?></h3>
					<?php
					$places = \Journeyline\Places::for_day( $d );
					$bits   = array_filter( array( $on, $places['stay'] ? sprintf( /* translators: %s: hotel or camp */ __( 'Where you stay: %s', 'journeyline' ), $places['stay']['name'] ) : ( ! empty( $d['overnight'] ) ? sprintf( /* translators: %s: place */ __( 'Overnight: %s', 'journeyline' ), $d['overnight'] ) : '' ) ) );
					?>
					<?php if ( $bits ) : ?>
						<p class="jl-p-meta"><?php echo esc_html( implode( ' · ', $bits ) ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<?php if ( $included ) : ?>
		<h2><?php esc_html_e( 'What\'s included', 'journeyline' ); ?></h2>
		<ul class="jl-p-list"><?php foreach ( $included as $item ) : ?><li><?php echo esc_html( (string) $item ); ?></li><?php endforeach; ?></ul>
	<?php endif; ?>

	<?php
	/**
	 * Add to the printable booking, before its footer.
	 *
	 * @param array $b Booking.
	 */
	do_action( 'journeyline_print_booking', $b );
	?>

	<?php /* translators: 1: date and time, 2: email address */ ?>
	<p class="jl-p-meta jl-p-foot"><?php echo esc_html( sprintf( __( 'Printed %1$s. Questions about your booking: %2$s', 'journeyline' ), wp_date( 'j F Y, H:i' ), $contact ) ); ?></p>
</main>
<?php wp_print_scripts( array( 'journeyline-actions' ) ); ?>
</body>
</html>
<?php
} )( $GLOBALS['journeyline_print_booking'] ?? array() );
