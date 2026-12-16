<?php
/**
 * Beaver Builder modules: one per Journeyline block, in a "Journeyline" group.
 * Loaded only when Beaver Builder is active. Settings and output come from Builders;
 * includes/frontend.php draws every module.
 *
 * @package Journeyline
 */

namespace Journeyline\Beaver;

use Journeyline\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * A Journeyline block as a Beaver Builder module. Each subclass names its block.
 */
abstract class Module extends \FLBuilderModule {

	const BLOCK = '';

	/**
	 * Set up from the block's description.
	 */
	public function __construct() {
		$all = Builders::widgets();
		$def = $all[ static::BLOCK ] ?? array( 'title' => static::BLOCK, 'desc' => '' );
		parent::__construct(
			array(
				'name'            => $def['title'],
				'description'     => $def['desc'],
				'category'        => __( 'Journeyline', 'journeyline' ),
				'group'           => __( 'Journeyline', 'journeyline' ),
				'slug'            => 'journeyline-' . str_replace( 'journeyline/', '', static::BLOCK ),
				'dir'             => __DIR__ . '/',
				'url'             => \Journeyline\URL . 'integrations/beaver/',
				'partial_refresh' => true,
			)
		);
	}

	/**
	 * Output: the block itself.
	 *
	 * @param object $settings Module settings.
	 * @return string
	 */
	public function journeyline_html( $settings ) {
		return Builders::render( static::BLOCK, (array) $settings );
	}

	/**
	 * Load the block's styles and scripts with the page.
	 */
	public function enqueue_scripts() {
		Builders::all_styles();
	}
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing
final class Trips extends Module { const BLOCK = 'journeyline/trips'; }
final class Departures extends Module { const BLOCK = 'journeyline/departures'; }
final class Trip_Search extends Module { const BLOCK = 'journeyline/trip-search'; }
final class Trip_Details extends Module { const BLOCK = 'journeyline/trip-details'; }
final class Trip_Facts extends Module { const BLOCK = 'journeyline/trip-facts'; }
final class Itinerary extends Module { const BLOCK = 'journeyline/itinerary'; }
final class Trip_List extends Module { const BLOCK = 'journeyline/trip-list'; }
final class Trip_Download extends Module { const BLOCK = 'journeyline/trip-download'; }
final class Trip_Gallery extends Module { const BLOCK = 'journeyline/trip-gallery'; }
final class Trip_Map extends Module { const BLOCK = 'journeyline/trip-map'; }
final class Trip_Faqs extends Module { const BLOCK = 'journeyline/trip-faqs'; }
final class Trip_Summary extends Module { const BLOCK = 'journeyline/trip-summary'; }
final class Breadcrumbs extends Module { const BLOCK = 'journeyline/breadcrumbs'; }
final class Talk_Bar extends Module { const BLOCK = 'journeyline/talk-bar'; }
final class Trip_Hosts extends Module { const BLOCK = 'journeyline/trip-hosts'; }
final class Trip_Experiences extends Module { const BLOCK = 'journeyline/trip-experiences'; }
final class Trip_Key_Info extends Module { const BLOCK = 'journeyline/trip-key-info'; }
final class Date_Alerts extends Module { const BLOCK = 'journeyline/date-alerts'; }
final class Term_Guide extends Module { const BLOCK = 'journeyline/term-guide'; }
final class Newsletter extends Module { const BLOCK = 'journeyline/newsletter'; }
final class Departure_Calendar extends Module { const BLOCK = 'journeyline/departure-calendar'; }
final class Enquiry_Form extends Module { const BLOCK = 'journeyline/enquiry-form'; }
final class Trip_Designer extends Module { const BLOCK = 'journeyline/trip-designer'; }
final class Reviews extends Module { const BLOCK = 'journeyline/reviews'; }
final class Review_Form extends Module { const BLOCK = 'journeyline/review-form'; }
final class Whatsapp extends Module { const BLOCK = 'journeyline/whatsapp'; }
final class Booking_Form extends Module { const BLOCK = 'journeyline/booking-form'; }
final class Gift_Voucher extends Module { const BLOCK = 'journeyline/gift-voucher'; }
final class Trip_Brochure extends Module { const BLOCK = 'journeyline/trip-brochure'; }
