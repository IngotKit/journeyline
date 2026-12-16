<?php
/**
 * Printable itinerary: one trip on clean pages, with the site's logo, every fact, every day,
 * what's included and not, the map, dates and prices, and questions. "Download or print" opens the
 * browser's print window, where "Save as PDF" keeps a copy. Search engines are asked not to list it.
 * Copy to yourtheme/journeyline/print-itinerary.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Departures;
use Journeyline\Settings;

defined( 'ABSPATH' ) || exit;

// Everything below runs inside this function, so its variables stay out of the global space.
( static function () {

$trip  = get_queried_object_id();
$title = get_the_title( $trip );
$site  = get_bloginfo( 'name' );
$m     = function ( $key ) use ( $trip ) {
	return get_post_meta( $trip, $key, true );
};

// The facts, as on the trip page.
$facts = array();
$price = Blocks::from_price( $trip );
if ( $price ) {
	/* translators: %s: price */
	$facts[ __( 'Price', 'journeyline' ) ] = sprintf( __( 'From %s per person', 'journeyline' ), Departures::price( $price ) );
} elseif ( Departures::on_request( $trip ) ) {
	$facts[ __( 'Price', 'journeyline' ) ] = __( 'On request', 'journeyline' );
}
$days   = (int) $m( 'jrnl_days' );
$nights = (int) $m( 'jrnl_nights' );
if ( $days ) {
	/* translators: %d: number of days */
	$length = sprintf( _n( '%d day', '%d days', $days, 'journeyline' ), $days );
	if ( $nights ) {
		/* translators: %d: number of nights */
		$length .= ', ' . sprintf( _n( '%d night', '%d nights', $nights, 'journeyline' ), $nights );
	}
	$facts[ __( 'Length', 'journeyline' ) ] = $length;
}
$level = (int) $m( 'jrnl_activity' );
if ( $level ) {
	/* translators: %d: level 1 to 5 */
	$facts[ __( 'Activity level', 'journeyline' ) ] = sprintf( __( '%d of 5', 'journeyline' ), $level );
}
$min = (int) $m( 'jrnl_group_min' ) ? (int) $m( 'jrnl_group_min' ) : (int) Settings::get( 'min_group' );
$max = (int) $m( 'jrnl_group_max' ) ? (int) $m( 'jrnl_group_max' ) : (int) Settings::get( 'max_group' );
/* translators: 1: smallest group, 2: largest group */
$facts[ __( 'Group size', 'journeyline' ) ] = sprintf( __( '%1$d to %2$d guests', 'journeyline' ), $min, $max );
foreach ( array(
	'jrnl_min_age'   => __( 'Minimum age', 'journeyline' ),
	'jrnl_trip_type' => __( 'Trip type', 'journeyline' ),
	'jrnl_good_for'  => __( 'Good for', 'journeyline' ),
	'jrnl_season'    => __( 'Best season', 'journeyline' ),
	'jrnl_stays'     => __( 'Where you stay', 'journeyline' ),
) as $key => $label ) {
	if ( '' !== (string) $m( $key ) && '0' !== (string) $m( $key ) ) {
		$facts[ $label ] = (string) $m( $key );
	}
}

$lists = array(
	__( 'Highlights', 'journeyline' )      => array_filter( (array) $m( 'jrnl_highlights' ) ),
	__( 'What\'s included', 'journeyline' ) => array_filter( (array) $m( 'jrnl_included' ) ),
	__( 'Not included', 'journeyline' )    => array_filter( (array) $m( 'jrnl_excluded' ) ),
);
$days_list = array_values( array_filter( (array) $m( 'jrnl_itinerary' ) ) );
$faqs      = array_values( array_filter( (array) $m( 'jrnl_faqs' ) ) );
$deps      = Departures::upcoming( array( 'trip' => $trip ) );
$map_img   = absint( $m( 'jrnl_map_image' ) );
$back      = get_permalink( $trip );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, follow">
<?php /* translators: 1: trip name, 2: site name */ ?>
<title><?php echo esc_html( sprintf( __( '%1$s: itinerary · %2$s', 'journeyline' ), $title, $site ) ); ?></title>
<?php \Journeyline\Brand::print_fonts(); ?>
<style>
	<?php echo \Journeyline\Brand::css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value checked in Brand::css(): hex colours, font names, a number. ?>
	:root { color-scheme: light; }
	* { box-sizing: border-box; }
	body { margin: 0; font: 15px/1.6 var(--jl-brand-body-font); color: var(--jl-brand-ink); background: var(--jl-brand-bg); }
	.jl-p { max-width: 780px; margin: 0 auto; padding: 28px 22px 56px; }
	.jl-p-bar { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; padding: 12px 20px; background: var(--jl-brand-soft); border-bottom: 1px solid var(--jl-brand-line); }
	.jl-p-bar p { margin: 0; font-size: 14px; color: var(--jl-brand-muted); flex: 1 1 260px; }
	.jl-p-btn { min-height: 44px; padding: 10px 20px; border: 0; border-radius: var(--jl-brand-radius); background: var(--jl-brand-accent); color: var(--jl-brand-accent-text); font: inherit; font-weight: 600; cursor: pointer; }
	.jl-p-btn:focus-visible, .jl-p-bar a:focus-visible { outline: 3px solid var(--jl-brand-accent); outline-offset: 2px; }
	.jl-p-bar a { color: inherit; }
	header.jl-p-head { display: flex; gap: 16px; align-items: center; justify-content: space-between; border-bottom: 2px solid var(--jl-brand-highlight); padding-bottom: 14px; margin-bottom: 26px; }
	.jl-p-brand { display: flex; gap: 12px; align-items: center; }
	.jl-p-brand img { max-height: 56px; max-width: 240px; width: auto; height: auto; display: block; }
	.jl-p-brand .jl-brand-wordmark { font: 400 24px/1.1 var(--jl-brand-heading-font); }
	.jl-p-site { font-size: 13px; color: var(--jl-brand-muted); text-align: right; }
	h1, h2, h3 { font-family: var(--jl-brand-heading-font); color: var(--jl-brand-ink); }
	h1 { font-size: 40px; line-height: 1.08; font-weight: 400; margin: 0 0 8px; letter-spacing: -.01em; }
	.jl-p-hook { font-size: 18px; color: var(--jl-brand-muted); margin: 0 0 18px; }
	h2 { font-size: 24px; font-weight: 400; line-height: 1.2; margin: 34px 0 12px; padding-bottom: 6px; border-bottom: 1px solid var(--jl-brand-line); break-after: avoid; }
	.jl-p-photo { width: 100%; height: auto; max-height: 340px; object-fit: cover; border-radius: var(--jl-brand-radius); margin: 4px 0 14px; }
	dl.jl-p-facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 10px 20px; margin: 0; padding: 14px 16px; background: var(--jl-brand-soft); border-radius: var(--jl-brand-radius); }
	.jl-p-facts div { break-inside: avoid; }
	.jl-p-facts dt { font-size: 11px; text-transform: uppercase; letter-spacing: .1em; color: var(--jl-brand-highlight); font-weight: 600; }
	.jl-p-facts dd { margin: 0; font-weight: 600; }
	ul.jl-p-list { margin: 0; padding-left: 20px; }
	ul.jl-p-list li { margin: 3px 0; }
	ul.jl-p-list li::marker { color: var(--jl-brand-highlight); }
	ol.jl-p-days { list-style: none; margin: 0; padding: 0; }
	.jl-p-day { padding: 12px 0; border-bottom: 1px solid var(--jl-brand-line); break-inside: avoid; }
	.jl-p-day h3 { font-size: 19px; font-weight: 400; margin: 0 0 4px; }
	.jl-p-day h3 span { display: inline-block; min-width: 64px; font: 600 11px/1 var(--jl-brand-body-font); letter-spacing: .1em; text-transform: uppercase; color: var(--jl-brand-highlight); margin-right: 8px; vertical-align: 3px; }
	.jl-p-day p { margin: 0 0 6px; }
	.jl-p-meta { font-size: 13px; color: var(--jl-brand-muted); }
	.jl-p-map { width: 100%; height: auto; border-radius: var(--jl-brand-radius); }
	table.jl-p-deps { width: 100%; border-collapse: collapse; font-size: 14px; }
	.jl-p-deps th, .jl-p-deps td { text-align: left; padding: 7px 8px 7px 0; border-bottom: 1px solid var(--jl-brand-line); vertical-align: top; }
	.jl-p-deps th { font-size: 11px; text-transform: uppercase; letter-spacing: .1em; color: var(--jl-brand-highlight); }
	.jl-p-faq { break-inside: avoid; margin: 0 0 12px; }
	.jl-p-faq h3 { font-size: 17px; font-weight: 400; margin: 0 0 2px; }
	.jl-p-faq p { margin: 0 0 4px; }
	footer.jl-p-foot { margin-top: 36px; padding-top: 12px; border-top: 2px solid var(--jl-brand-highlight); font-size: 13px; color: var(--jl-brand-muted); }
	@media print {
		@page { margin: 16mm 14mm; }
		body { font-size: 11pt; background: #fff; }
		.jl-p-bar { display: none; }
		.jl-p { max-width: none; padding: 0; }
		a { color: inherit; text-decoration: none; }
		* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
	}
</style>
</head>
<body>
<div class="jl-p-bar">
	<p><?php esc_html_e( 'To keep a copy, press "Download or print" and choose "Save as PDF" as the printer.', 'journeyline' ); ?></p>
	<button type="button" class="jl-p-btn" onclick="window.print()"><?php esc_html_e( 'Download or print', 'journeyline' ); ?></button>
	<?php /* translators: %s: trip name */ ?>
	<a href="<?php echo esc_url( $back ); ?>"><?php echo esc_html( sprintf( __( 'Back to %s', 'journeyline' ), $title ) ); ?></a>
</div>
<main class="jl-p">
	<header class="jl-p-head">
		<div class="jl-p-brand"><?php echo wp_kses( \Journeyline\Brand::logo_html(), \Journeyline\Blocks::allowed_html() ); ?></div>
		<div class="jl-p-site"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></div>
	</header>

	<h1><?php echo esc_html( $title ); ?></h1>
	<?php if ( $m( 'jrnl_hook' ) ) : ?>
		<p class="jl-p-hook"><?php echo esc_html( (string) $m( 'jrnl_hook' ) ); ?></p>
	<?php endif; ?>
	<?php
	if ( has_post_thumbnail( $trip ) ) {
		echo wp_kses( get_the_post_thumbnail( $trip, 'large', array( 'class' => 'jl-p-photo' ) ), \Journeyline\Blocks::allowed_html() );
	}
	?>

	<dl class="jl-p-facts">
		<?php foreach ( $facts as $label => $value ) : ?>
			<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
		<?php endforeach; ?>
	</dl>

	<?php $story = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( preg_replace( '#</(p|h[1-6]|li|blockquote|figcaption|pre)>#i', "$0\n\n", (string) get_post_field( 'post_content', $trip ) ) ) ) ); // Paragraphs saved without line breaks between them stay apart. ?>
	<?php if ( '' !== $story ) : ?>
		<h2><?php esc_html_e( 'About the trip', 'journeyline' ); ?></h2>
		<?php echo wp_kses_post( wpautop( esc_html( $story ) ) ); ?>
	<?php endif; ?>

	<?php if ( $lists[ __( 'Highlights', 'journeyline' ) ] ) : ?>
		<h2><?php esc_html_e( 'Highlights', 'journeyline' ); ?></h2>
		<ul class="jl-p-list"><?php foreach ( $lists[ __( 'Highlights', 'journeyline' ) ] as $item ) : ?><li><?php echo esc_html( (string) $item ); ?></li><?php endforeach; ?></ul>
	<?php endif; ?>

	<?php if ( $days_list ) : ?>
		<h2><?php esc_html_e( 'Day by day', 'journeyline' ); ?></h2>
		<?php echo $m( 'jrnl_itinerary_intro' ) ? wp_kses_post( wpautop( esc_html( (string) $m( 'jrnl_itinerary_intro' ) ) ) ) : ''; ?>
		<ol class="jl-p-days">
			<?php foreach ( $days_list as $i => $d ) : ?>
				<li class="jl-p-day">
					<?php /* translators: %d: day number */ ?>
					<h3><span><?php echo esc_html( sprintf( __( 'Day %d', 'journeyline' ), $i + 1 ) ); ?></span><?php echo esc_html( (string) ( $d['title'] ?? '' ) ); ?></h3>
					<?php echo ! empty( $d['body'] ) ? wp_kses_post( wpautop( esc_html( (string) $d['body'] ) ) ) : ''; ?>
					<?php
					$bits = array();
					if ( ! empty( $d['meals'] ) ) {
						/* translators: %s: meals, e.g. B, L, D */
						$bits[] = sprintf( __( 'Meals: %s', 'journeyline' ), $d['meals'] );
					}
					if ( ! empty( $d['overnight'] ) ) {
						/* translators: %s: place */
						$bits[] = sprintf( __( 'Overnight: %s', 'journeyline' ), $d['overnight'] );
					}
					if ( $bits ) {
						echo '<p class="jl-p-meta">' . esc_html( implode( ' · ', $bits ) ) . '</p>';
					}
					?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<?php if ( $map_img && wp_attachment_is_image( $map_img ) ) : ?>
		<h2><?php esc_html_e( 'The route', 'journeyline' ); ?></h2>
		<?php echo wp_kses( wp_get_attachment_image( $map_img, 'large', false, array( 'class' => 'jl-p-map' ) ), \Journeyline\Blocks::allowed_html() ); ?>
	<?php endif; ?>

	<?php foreach ( array( __( 'What\'s included', 'journeyline' ), __( 'Not included', 'journeyline' ) ) as $heading ) : ?>
		<?php if ( $lists[ $heading ] ) : ?>
			<h2><?php echo esc_html( $heading ); ?></h2>
			<ul class="jl-p-list"><?php foreach ( $lists[ $heading ] as $item ) : ?><li><?php echo esc_html( (string) $item ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( $deps ) : ?>
		<h2><?php esc_html_e( 'Dates and prices', 'journeyline' ); ?></h2>
		<table class="jl-p-deps">
			<thead><tr><th scope="col"><?php esc_html_e( 'Dates', 'journeyline' ); ?></th><th scope="col"><?php esc_html_e( 'Price per person', 'journeyline' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'journeyline' ); ?></th></tr></thead>
			<tbody>
			<?php
			foreach ( $deps as $dep ) {
				$start = strtotime( (string) get_post_meta( $dep, 'jrnl_start', true ) );
				$end   = strtotime( (string) get_post_meta( $dep, 'jrnl_end', true ) );
				$p     = Departures::price_of( $dep );
				$st    = Departures::status( $dep );
				/* translators: 1: start date, 2: end date */
				$range = $end ? sprintf( __( '%1$s to %2$s', 'journeyline' ), wp_date( 'j M', $start ), wp_date( 'j M Y', $end ) ) : wp_date( 'j M Y', $start );
				echo '<tr><td>' . esc_html( $range ) . '</td><td>' . esc_html( $p ? Departures::price( $p ) : ( Departures::on_request( $trip ) ? __( 'On request', 'journeyline' ) : '' ) ) . '</td><td>' . esc_html( $st['label'] ) . '</td></tr>';
			}
			?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( $faqs ) : ?>
		<h2><?php esc_html_e( 'Questions', 'journeyline' ); ?></h2>
		<?php foreach ( $faqs as $q ) : ?>
			<?php if ( empty( $q['q'] ) || empty( $q['a'] ) ) { continue; } ?>
			<div class="jl-p-faq"><h3><?php echo esc_html( (string) $q['q'] ); ?></h3><?php echo wp_kses_post( wpautop( esc_html( (string) $q['a'] ) ) ); ?></div>
		<?php endforeach; ?>
	<?php endif; ?>

	<footer class="jl-p-foot">
		<?php
		/* translators: 1: date, 2: web address of the trip */
		echo esc_html( sprintf( __( 'Dates, prices and places as of %1$s. For the latest, and to ask or book: %2$s', 'journeyline' ), wp_date( 'j F Y' ), $back ) );
		?>
	</footer>
</main>
</body>
</html>
<?php
} )();
