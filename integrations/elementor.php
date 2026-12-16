<?php
/**
 * Elementor widgets: one per Journeyline block, in a "Journeyline" group.
 * Loaded only when Elementor registers its widgets. Settings and output come from Builders.
 *
 * @package Journeyline
 */

namespace Journeyline\Elementor;

use Elementor\Controls_Manager;
use Journeyline\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * A Journeyline block as an Elementor widget. Each subclass names its block.
 */
abstract class Widget extends \Elementor\Widget_Base {

	const BLOCK = '';

	/**
	 * This widget's description from Builders.
	 *
	 * @return array
	 */
	protected function def() {
		$all = Builders::widgets();
		return $all[ static::BLOCK ] ?? array( 'title' => static::BLOCK, 'desc' => '', 'icon' => '', 'fields' => array() );
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'journeyline-' . str_replace( 'journeyline/', '', static::BLOCK );
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->def()['title'];
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-map-pin';
	}

	/**
	 * Group.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'journeyline' );
	}

	/**
	 * Search words.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'journeyline', 'trip', 'travel', 'tour' );
	}

	/**
	 * The block's settings as Elementor controls.
	 */
	protected function register_controls() {
		$def = $this->def();
		$this->start_controls_section( 'journeyline', array( 'label' => __( 'Settings', 'journeyline' ) ) );
		if ( ! $def['fields'] ) {
			$this->add_control(
				'journeyline_note',
				array(
					'type' => Controls_Manager::RAW_HTML,
					'raw'  => esc_html( $def['desc'] ? $def['desc'] : __( 'This widget has no settings.', 'journeyline' ) ),
				)
			);
		}
		foreach ( $def['fields'] as $key => $f ) {
			$c = array( 'label' => $f['label'] );
			if ( 'bool' === $f['type'] ) {
				$c['type']         = Controls_Manager::SWITCHER;
				$c['return_value'] = 'yes';
				$c['default']      = $f['default'] ? 'yes' : '';
			} elseif ( 'select' === $f['type'] ) {
				$c['type']    = Controls_Manager::SELECT;
				$c['options'] = $f['options'];
				$c['default'] = (string) $f['default'];
			} elseif ( 'number' === $f['type'] ) {
				$c['type']    = Controls_Manager::NUMBER;
				$c['min']     = 0;
				$c['default'] = (int) $f['default'];
			} else {
				$c['type']    = Controls_Manager::TEXT;
				$c['default'] = (string) $f['default'];
			}
			$this->add_control( $key, $c );
		}
		$this->end_controls_section();
	}

	/**
	 * Output: the block itself.
	 */
	protected function render() {
		echo wp_kses( Builders::render( static::BLOCK, (array) $this->get_settings_for_display() ), \Journeyline\Blocks::allowed_html() );
	}
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing
final class Trips extends Widget { const BLOCK = 'journeyline/trips'; }
final class Departures extends Widget { const BLOCK = 'journeyline/departures'; }
final class Trip_Search extends Widget { const BLOCK = 'journeyline/trip-search'; }
final class Trip_Details extends Widget { const BLOCK = 'journeyline/trip-details'; }
final class Trip_Facts extends Widget { const BLOCK = 'journeyline/trip-facts'; }
final class Itinerary extends Widget { const BLOCK = 'journeyline/itinerary'; }
final class Trip_List extends Widget { const BLOCK = 'journeyline/trip-list'; }
final class Trip_Download extends Widget { const BLOCK = 'journeyline/trip-download'; }
final class Trip_Gallery extends Widget { const BLOCK = 'journeyline/trip-gallery'; }
final class Trip_Map extends Widget { const BLOCK = 'journeyline/trip-map'; }
final class Trip_Faqs extends Widget { const BLOCK = 'journeyline/trip-faqs'; }
final class Trip_Summary extends Widget { const BLOCK = 'journeyline/trip-summary'; }
final class Breadcrumbs extends Widget { const BLOCK = 'journeyline/breadcrumbs'; }
final class Talk_Bar extends Widget { const BLOCK = 'journeyline/talk-bar'; }
final class Trip_Hosts extends Widget { const BLOCK = 'journeyline/trip-hosts'; }
final class Trip_Experiences extends Widget { const BLOCK = 'journeyline/trip-experiences'; }
final class Trip_Key_Info extends Widget { const BLOCK = 'journeyline/trip-key-info'; }
final class Date_Alerts extends Widget { const BLOCK = 'journeyline/date-alerts'; }
final class Term_Guide extends Widget { const BLOCK = 'journeyline/term-guide'; }
final class Newsletter extends Widget { const BLOCK = 'journeyline/newsletter'; }
final class Departure_Calendar extends Widget { const BLOCK = 'journeyline/departure-calendar'; }
final class Enquiry_Form extends Widget { const BLOCK = 'journeyline/enquiry-form'; }
final class Trip_Designer extends Widget { const BLOCK = 'journeyline/trip-designer'; }
final class Reviews extends Widget { const BLOCK = 'journeyline/reviews'; }
final class Review_Form extends Widget { const BLOCK = 'journeyline/review-form'; }
final class Whatsapp extends Widget { const BLOCK = 'journeyline/whatsapp'; }
final class Booking_Form extends Widget { const BLOCK = 'journeyline/booking-form'; }
final class Gift_Voucher extends Widget { const BLOCK = 'journeyline/gift-voucher'; }
final class Trip_Brochure extends Widget { const BLOCK = 'journeyline/trip-brochure'; }
