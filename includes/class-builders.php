<?php
/**
 * Page builders: every Journeyline block, including add-ons' blocks, as a widget in Elementor,
 * Beaver Builder and the classic WordPress widget screen. Each widget draws exactly what its block
 * draws, so there is one place to change anything.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * The shared description of each widget, and the builder adapters.
 */
final class Builders {

	/**
	 * Blocks offered as widgets: block name => short name used for builder class and widget names.
	 * Blocks from add-ons appear only while that add-on is active.
	 *
	 * @return array
	 */
	public static function known() {
		return array(
			'journeyline/trips'         => 'Trips',
			'journeyline/departures'    => 'Departures',
			'journeyline/trip-search'   => 'Trip_Search',
			'journeyline/trip-details'  => 'Trip_Details',
			'journeyline/trip-facts'    => 'Trip_Facts',
			'journeyline/itinerary'     => 'Itinerary',
			'journeyline/trip-list'     => 'Trip_List',
			'journeyline/trip-download' => 'Trip_Download',
			'journeyline/trip-gallery'  => 'Trip_Gallery',
			'journeyline/trip-map'      => 'Trip_Map',
			'journeyline/trip-faqs'     => 'Trip_Faqs',
			'journeyline/trip-summary'  => 'Trip_Summary',
			'journeyline/breadcrumbs'   => 'Breadcrumbs',
			'journeyline/talk-bar'      => 'Talk_Bar',
			'journeyline/trip-hosts'    => 'Trip_Hosts',
			'journeyline/trip-experiences' => 'Trip_Experiences',
			'journeyline/trip-key-info' => 'Trip_Key_Info',
			'journeyline/date-alerts'   => 'Date_Alerts',
			'journeyline/departure-calendar' => 'Departure_Calendar',
			'journeyline/term-guide'    => 'Term_Guide',
			'journeyline/newsletter'    => 'Newsletter',
			'journeyline/enquiry-form'  => 'Enquiry_Form',
			'journeyline/trip-designer' => 'Trip_Designer',
			'journeyline/reviews'       => 'Reviews',
			'journeyline/review-form'   => 'Review_Form',
			'journeyline/whatsapp'      => 'Whatsapp',
			'journeyline/booking-form'  => 'Booking_Form',
			'journeyline/gift-voucher'  => 'Gift_Voucher',
			'journeyline/trip-brochure' => 'Trip_Brochure',
		);
	}

	/**
	 * Hooks: each adapter loads only when its builder is active.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'elementor' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'elementor_category' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'all_styles' ) );
		add_filter( 'elementor/widgets/black_list', array( __CLASS__, 'hide_classic_in_elementor' ) );
		add_action( 'init', array( __CLASS__, 'beaver' ), 20 );
		add_action( 'init', array( __CLASS__, 'classic_widgets' ), 20 ); // After blocks are registered; widgets_init runs before them.
	}

	/**
	 * Every widget on offer now: block name => title, description, icon, fields.
	 * A field: type (bool, number, text or select), label, default, and options for a select.
	 *
	 * @return array
	 */
	public static function widgets() {
		$registry = \WP_Block_Type_Registry::get_instance();
		$out      = array();
		foreach ( self::known() as $name => $class ) {
			$type = $registry->get_registered( $name );
			if ( ! $type ) {
				continue;
			}
			$fields = array();
			foreach ( (array) $type->attributes as $key => $a ) {
				// WordPress's own block attributes; "style" is ours (a trip style) unless it holds styling.
				if ( in_array( $key, array( 'lock', 'metadata', 'className', 'align', 'anchor' ), true ) || ( 'style' === $key && 'object' === ( $a['type'] ?? '' ) ) ) {
					continue;
				}
				$fields[ $key ] = self::field( $name, $key, (array) $a );
			}
			$out[ $name ] = array(
				'class'  => $class,
				'title'  => (string) $type->title,
				'desc'   => (string) $type->description,
				'icon'   => is_string( $type->icon ) ? $type->icon : 'admin-generic',
				'fields' => $fields,
			);
		}
		/**
		 * Change the widgets offered to page builders.
		 *
		 * @param array $out Block name => widget description.
		 */
		return (array) apply_filters( 'journeyline_builder_widgets', $out );
	}

	/**
	 * One setting as a builder field.
	 *
	 * @param string $block Block name.
	 * @param string $key   Attribute name.
	 * @param array  $a     Attribute definition.
	 * @return array
	 */
	private static function field( $block, $key, $a ) {
		$type    = $a['type'] ?? 'string';
		$default = $a['default'] ?? ( 'boolean' === $type ? false : ( 'number' === $type ? 0 : '' ) );
		$labels  = array(
			'destination'    => __( 'Only this destination', 'journeyline' ),
			'style'          => __( 'Only this trip style', 'journeyline' ),
			'limit'          => __( 'How many (0 for all)', 'journeyline' ),
			'showFilters'    => __( 'Show filters', 'journeyline' ),
			'scope'          => 'journeyline/reviews' === $block ? __( 'Which reviews', 'journeyline' ) : __( 'Which departures', 'journeyline' ),
			'groupByMonth'   => __( 'Group by month', 'journeyline' ),
			'openFirst'      => __( 'Open the first day', 'journeyline' ),
			'offersOnly'     => __( 'Only trips on offer', 'journeyline' ),
			'oneOpen'        => __( 'Only one question open at a time', 'journeyline' ),
			'which'          => __( 'Which list', 'journeyline' ),
			'showTopic'      => __( 'Ask what it is about', 'journeyline' ),
			'showTravellers' => __( 'Ask how many are travelling', 'journeyline' ),
			'button'         => __( 'Button text', 'journeyline' ),
			'showFacts'      => __( 'Show the trip facts at the top', 'journeyline' ),
			'showForm'       => __( 'Show the enquiry form at the end', 'journeyline' ),
			'showAll'        => __( 'Show every trip before a search', 'journeyline' ),
			'showRating'     => __( 'Show star ratings', 'journeyline' ),
			'heading'        => __( 'Heading (optional)', 'journeyline' ),
			'showHeading'    => __( 'Show a heading', 'journeyline' ),
			'label'          => 'journeyline/trip-download' === $block ? __( 'Link text (optional)', 'journeyline' ) : __( 'Button text (empty uses the one in Settings)', 'journeyline' ),
			'message'        => __( 'Message (empty names the trip on trip pages)', 'journeyline' ),
		);
		$f = array(
			'type'    => 'boolean' === $type ? 'bool' : ( 'number' === $type || 'integer' === $type ? 'number' : 'text' ),
			'label'   => $labels[ $key ] ?? ucfirst( strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1 $2', $key ) ) ),
			'default' => $default,
		);
		$options = null;
		if ( 'scope' === $key ) {
			$options = array(
				'auto' => __( 'This trip on trip pages, otherwise all', 'journeyline' ),
				'all'  => __( 'All trips', 'journeyline' ),
			);
		} elseif ( 'which' === $key ) {
			$options = array(
				'highlights' => __( 'Highlights', 'journeyline' ),
				'included'   => __( 'Included', 'journeyline' ),
				'excluded'   => __( 'Not included', 'journeyline' ),
			);
		} elseif ( 'destination' === $key || 'style' === $key ) {
			$options = array( '' => __( 'All', 'journeyline' ) );
			$terms   = get_terms( array( 'taxonomy' => 'destination' === $key ? Content_Types::DESTINATION : Content_Types::STYLE, 'hide_empty' => false ) );
			foreach ( is_array( $terms ) ? $terms : array() as $t ) {
				$options[ $t->slug ] = ( $t->parent ? '· ' : '' ) . $t->name;
			}
		}
		if ( $options ) {
			$f['type']    = 'select';
			$f['options'] = $options;
		}
		return $f;
	}

	/**
	 * Draw a widget: the block itself, with the builder's settings as its attributes.
	 *
	 * @param string $block    Block name.
	 * @param array  $settings Settings from the builder.
	 * @return string
	 */
	public static function render( $block, $settings ) {
		$widgets = self::widgets();
		if ( empty( $widgets[ $block ] ) ) {
			return '';
		}
		$attrs = array();
		foreach ( $widgets[ $block ]['fields'] as $key => $f ) {
			if ( ! array_key_exists( $key, (array) $settings ) ) {
				continue;
			}
			$v = $settings[ $key ];
			if ( 'bool' === $f['type'] ) {
				$attrs[ $key ] = in_array( $v, array( true, 1, '1', 'yes', 'true', 'on' ), true );
			} elseif ( 'number' === $f['type'] ) {
				$attrs[ $key ] = (int) ( is_array( $v ) ? ( $v['size'] ?? 0 ) : $v );
			} else {
				$attrs[ $key ] = sanitize_text_field( (string) $v );
			}
		}
		return render_block(
			array(
				'blockName'    => $block,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * Every Journeyline stylesheet, for builder previews that add widgets after the page has loaded.
	 */
	public static function all_styles() {
		foreach ( array( 'journeyline', 'journeyline-designer', 'journeyline-reviews', 'journeyline-messaging' ) as $h ) {
			if ( wp_style_is( $h, 'registered' ) ) {
				wp_enqueue_style( $h );
			}
		}
	}

	/**
	 * Elementor: a "Journeyline" group in the widget panel.
	 *
	 * @param object $manager Elementor elements manager.
	 */
	public static function elementor_category( $manager ) {
		$manager->add_category( 'journeyline', array( 'title' => __( 'Journeyline', 'journeyline' ), 'icon' => 'eicon-map-pin' ) );
	}

	/**
	 * Elementor: register a widget for each block on offer.
	 *
	 * @param object $manager Elementor widgets manager.
	 */
	public static function elementor( $manager ) {
		require_once DIR . 'integrations/elementor.php';
		foreach ( self::widgets() as $block => $w ) {
			$class = '\\Journeyline\\Elementor\\' . $w['class'];
			if ( class_exists( $class ) ) {
				$manager->register( new $class() );
			}
		}
	}

	/**
	 * Elementor also lists classic WordPress widgets; ours would appear twice, so hide those.
	 *
	 * @param array $list Classic widget keys Elementor leaves out.
	 * @return array
	 */
	public static function hide_classic_in_elementor( $list ) {
		foreach ( self::known() as $class ) {
			$list[] = 'journeyline_' . $class;
		}
		return $list;
	}

	/**
	 * Beaver Builder: register a module for each block on offer.
	 */
	public static function beaver() {
		if ( ! class_exists( 'FLBuilder' ) || ! class_exists( 'FLBuilderModule' ) ) {
			return;
		}
		require_once DIR . 'integrations/beaver/modules.php';
		foreach ( self::widgets() as $block => $w ) {
			$class = '\\Journeyline\\Beaver\\' . $w['class'];
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$fields = array();
			foreach ( $w['fields'] as $key => $f ) {
				$field = array( 'label' => $f['label'], 'default' => $f['default'] );
				if ( 'bool' === $f['type'] ) {
					$field['type']    = 'select';
					$field['options'] = array( '1' => __( 'Yes', 'journeyline' ), '0' => __( 'No', 'journeyline' ) );
					$field['default'] = $f['default'] ? '1' : '0';
				} elseif ( 'select' === $f['type'] ) {
					$field['type']    = 'select';
					$field['options'] = $f['options'];
				} else {
					$field['type'] = 'text';
					if ( 'number' === $f['type'] ) {
						$field['size'] = 5;
					}
				}
				$fields[ $key ] = $field;
			}
			\FLBuilder::register_module(
				ltrim( $class, '\\' ),
				array(
					'general' => array(
						'title'    => __( 'Settings', 'journeyline' ),
						'sections' => array(
							'general' => array(
								'title'  => $fields ? '' : __( 'This widget has no settings.', 'journeyline' ),
								'fields' => $fields,
							),
						),
					),
				)
			);
		}
	}

	/**
	 * Classic WordPress widgets (Appearance > Widgets on classic themes): one per block on offer.
	 */
	public static function classic_widgets() {
		global $wp_widget_factory;
		require_once DIR . 'integrations/classic-widget.php';
		foreach ( self::widgets() as $block => $w ) {
			$widget = new Classic_Widget( $block, $w );
			if ( $wp_widget_factory instanceof \WP_Widget_Factory ) {
				$wp_widget_factory->widgets[ 'journeyline_' . $w['class'] ] = $widget;
				$widget->_register(); // What WordPress does at widgets_init, which has already run.
			}
		}
	}
}
