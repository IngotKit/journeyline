<?php
/**
 * Blocks: trips, departures, itinerary, trip facts, trip lists and the enquiry form.
 *
 * Every block is drawn on the server from a small template. A theme can replace any template
 * by adding a file of the same name in a "journeyline" folder inside the theme.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Block registration and rendering.
 */
final class Blocks {

	/**
	 * Block names => default attributes and their types.
	 *
	 * @return array
	 */
	public static function blocks() {
		return array(
			'trips'        => array(
				'title' => __( 'Trips', 'journeyline' ),
				'desc'  => __( 'Trips as a grid or a list, optionally for one destination or trip style, with filters, sorting and a Show more button.', 'journeyline' ),
				'icon'  => 'palmtree',
				'attrs' => array( 'destination' => array( 'string', '' ), 'style' => array( 'string', '' ), 'featuredOnly' => array( 'boolean', false ), 'offersOnly' => array( 'boolean', false ), 'limit' => array( 'number', 12 ), 'showMore' => array( 'boolean', false ), 'showFilters' => array( 'boolean', false ), 'sort' => array( 'string', 'recommended' ), 'showSort' => array( 'boolean', false ), 'layout' => array( 'string', 'grid' ), 'showGroup' => array( 'boolean', false ), 'allDestinations' => array( 'boolean', false ), 'nextDates' => array( 'number', 1 ), 'showMonths' => array( 'boolean', false ) ),
			),
			'departures'   => array(
				'title' => __( 'Departures', 'journeyline' ),
				'desc'  => __( 'Upcoming departure dates with status, seats and price. On a trip page it shows that trip only.', 'journeyline' ),
				'icon'  => 'calendar-alt',
				'attrs' => array( 'scope' => array( 'string', 'auto' ), 'destination' => array( 'string', '' ), 'limit' => array( 'number', 0 ), 'groupByMonth' => array( 'boolean', false ), 'showFilters' => array( 'boolean', false ) ),
			),
			'itinerary'    => array(
				'title' => __( 'Itinerary', 'journeyline' ),
				'desc'  => __( 'The day-by-day plan of the current trip.', 'journeyline' ),
				'icon'  => 'list-view',
				'attrs' => array( 'openFirst' => array( 'boolean', true ) ),
			),
			'trip-facts'   => array(
				'title' => __( 'Trip facts', 'journeyline' ),
				'desc'  => __( 'Price from, length, activity level, group size and next departure of the current trip.', 'journeyline' ),
				'icon'  => 'info-outline',
				'attrs' => array(),
			),
			'trip-list'    => array(
				'title' => __( 'Trip list', 'journeyline' ),
				'desc'  => __( 'Highlights, what is included, or what is not, for the current trip.', 'journeyline' ),
				'icon'  => 'yes-alt',
				'attrs' => array( 'which' => array( 'string', 'highlights' ) ),
			),
			'enquiry-form' => array(
				'title' => __( 'Enquiry form', 'journeyline' ),
				'desc'  => __( 'A short form that saves enquiries in WordPress and emails you.', 'journeyline' ),
				'icon'  => 'email-alt',
				'attrs' => array( 'showTopic' => array( 'boolean', false ), 'showPhone' => array( 'boolean', true ), 'showTravellers' => array( 'boolean', true ), 'button' => array( 'string', '' ) ),
			),
			'trip-search'  => array(
				'title' => __( 'Trip search', 'journeyline' ),
				'desc'  => __( 'Search by where, when, budget and length, with the matching trips below. The choices come from your trips and departures.', 'journeyline' ),
				'icon'  => 'search',
				'attrs' => array( 'showAll' => array( 'boolean', true ), 'showKeyword' => array( 'boolean', false ), 'showSort' => array( 'boolean', true ), 'sort' => array( 'string', 'recommended' ), 'limit' => array( 'number', 0 ), 'layout' => array( 'string', 'grid' ), 'showGroup' => array( 'boolean', false ), 'allDestinations' => array( 'boolean', false ), 'nextDates' => array( 'number', 1 ), 'showMonths' => array( 'boolean', false ) ),
			),
			'trip-download' => array(
				'title' => __( 'Itinerary download', 'journeyline' ),
				'desc'  => __( 'A link to the current trip\'s printable itinerary, which guests can save as a PDF.', 'journeyline' ),
				'icon'  => 'download',
				'attrs' => array( 'label' => array( 'string', '' ) ),
			),
			'trip-gallery' => array(
				'title' => __( 'Trip gallery', 'journeyline' ),
				'desc'  => __( 'The current trip\'s photos, opening full size.', 'journeyline' ),
				'icon'  => 'format-gallery',
				'attrs' => array(),
			),
			'trip-map'     => array(
				'title' => __( 'Trip map', 'journeyline' ),
				'desc'  => __( 'The current trip\'s map image, and its interactive map, loaded when the visitor asks.', 'journeyline' ),
				'icon'  => 'location',
				'attrs' => array(),
			),
			'trip-faqs'    => array(
				'title' => __( 'Trip questions', 'journeyline' ),
				'desc'  => __( 'The current trip\'s questions and answers.', 'journeyline' ),
				'icon'  => 'editor-help',
				'attrs' => array( 'oneOpen' => array( 'boolean', false ) ),
			),
			'breadcrumbs'  => array(
				'title' => __( 'Breadcrumbs', 'journeyline' ),
				'desc'  => __( 'Where the current trip, destination, trip style or host page sits, from the home page down.', 'journeyline' ),
				'icon'  => 'arrow-right-alt2',
				'attrs' => array(),
			),
			'trip-summary' => array(
				'title' => __( 'Trip summary', 'journeyline' ),
				'desc'  => __( 'Two or three plain sentences saying what the current trip is.', 'journeyline' ),
				'icon'  => 'text-page',
				'attrs' => array(),
			),
			'trip-hosts'   => array(
				'title' => __( 'Your hosts', 'journeyline' ),
				'desc'  => __( 'The hosts and guides chosen for the current trip.', 'journeyline' ),
				'icon'  => 'groups',
				'attrs' => array(),
			),
			'trip-experiences' => array(
				'title' => __( 'Add to your trip', 'journeyline' ),
				'desc'  => __( 'The experiences guests can add to the current trip, as cards with a photo, description and price.', 'journeyline' ),
				'icon'  => 'tickets-alt',
				'attrs' => array( 'showHeading' => array( 'boolean', true ), 'heading' => array( 'string', '' ) ),
			),
			'trip-key-info' => array(
				'title' => __( 'Key information', 'journeyline' ),
				'desc'  => __( 'Length, dates, group size, price, what is included and not, and links to your booking terms and package travel information.', 'journeyline' ),
				'icon'  => 'clipboard',
				'attrs' => array(),
			),
			'departure-calendar' => array(
				'title' => __( 'Departure calendar', 'journeyline' ),
				'desc'  => __( 'Upcoming departures month by month, with their status and price. On a trip page it shows that trip\'s dates; elsewhere, every trip\'s, or one destination\'s.', 'journeyline' ),
				'icon'  => 'calendar-alt',
				'attrs' => array( 'scope' => array( 'string', 'auto' ), 'destination' => array( 'string', '' ), 'months' => array( 'number', 12 ) ),
			),
			'date-alerts'  => array(
				'title' => __( 'Date alerts', 'journeyline' ),
				'desc'  => __( 'A small form: "Tell me when new dates are published", for the current trip or destination, the destination you choose, or any trip.', 'journeyline' ),
				'icon'  => 'bell',
				'attrs' => array( 'heading' => array( 'string', '' ), 'destination' => array( 'string', '' ) ),
			),
			'term-guide'   => array(
				'title' => __( 'Destination guide', 'journeyline' ),
				'desc'  => __( 'A destination\'s or trip style\'s introduction, when to go and questions, from its edit screen. On its own page it shows that one; elsewhere, enter its slug.', 'journeyline' ),
				'icon'  => 'location-alt',
				'attrs' => array( 'term' => array( 'string', '' ), 'showIntro' => array( 'boolean', true ), 'showWhen' => array( 'boolean', true ), 'showFaqs' => array( 'boolean', true ), 'oneOpen' => array( 'boolean', false ) ),
			),
			'newsletter'   => array(
				'title' => __( 'Newsletter sign-up', 'journeyline' ),
				'desc'  => __( 'A short form to join your newsletter, with a consent box. Sign-ups are under Journeyline, then Newsletter.', 'journeyline' ),
				'icon'  => 'email-alt',
				'attrs' => array( 'heading' => array( 'string', '' ), 'intro' => array( 'string', '' ), 'button' => array( 'string', '' ), 'showName' => array( 'boolean', false ) ),
			),
			'talk-bar'     => array(
				'title' => __( 'Talk to us bar', 'journeyline' ),
				'desc'  => __( 'A bar fixed to the bottom of the screen on phones and tablets: the trip\'s price, WhatsApp and a button to the enquiry form. Add it once to the trip page template.', 'journeyline' ),
				'icon'  => 'phone',
				'attrs' => array( 'label' => array( 'string', '' ), 'link' => array( 'string', '' ), 'showPrice' => array( 'boolean', true ), 'showWhatsApp' => array( 'boolean', true ), 'desktop' => array( 'boolean', false ) ),
			),
			'trip-details' => array(
				'title' => __( 'Trip details', 'journeyline' ),
				'desc'  => __( 'Everything about the current trip, each part with its heading: facts, highlights, day by day, included and not, dates and prices, and an enquiry form. Empty parts are left out.', 'journeyline' ),
				'icon'  => 'excerpt-view',
				'attrs' => array( 'showFacts' => array( 'boolean', true ), 'showForm' => array( 'boolean', true ), 'oneOpen' => array( 'boolean', false ) ),
			),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'shortcodes' ) );
		add_action( 'init', array( __CLASS__, 'addon_shortcodes' ), 30 ); // After the add-ons have registered their blocks.
		add_action( 'init', array( __CLASS__, 'trip_page_template' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'classic_trip_details' ), 12 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'template_include', array( __CLASS__, 'print_template' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'print_robots' ) );
		// SEO plugins that print their own robots tag get the same answer.
		add_filter( 'wpseo_robots', array( __CLASS__, 'seo_plugin_robots' ) );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'seo_plugin_robots' ) );
	}

	/**
	 * A shortcode for every block, for page builders and classic themes: [journeyline_trips], [journeyline_trip_details] and so on.
	 * Settings use the block's names in any case, or with underscores: show_filters="yes" or showFilters="1".
	 */
	public static function shortcodes() {
		foreach ( self::blocks() as $slug => $b ) {
			add_shortcode(
				'journeyline_' . str_replace( '-', '_', $slug ),
				function ( $atts ) use ( $slug, $b ) {
					$atts  = (array) $atts;
					$attrs = array();
					foreach ( $b['attrs'] as $k => $a ) {
						$snake = strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $k ) );
						foreach ( array( strtolower( $k ), $snake ) as $try ) {
							if ( array_key_exists( $try, $atts ) ) {
								$v = (string) $atts[ $try ];
								if ( 'boolean' === $a[0] ) {
									$attrs[ $k ] = in_array( strtolower( $v ), array( '1', 'true', 'yes', 'on' ), true );
								} elseif ( 'number' === $a[0] ) {
									$attrs[ $k ] = (int) $v;
								} else {
									$attrs[ $k ] = sanitize_text_field( $v );
								}
								break;
							}
						}
					}
					wp_enqueue_style( 'journeyline' );
					wp_enqueue_script( 'journeyline' );
					return self::render( $slug, $attrs, true );
				}
			);
		}
	}

	/**
	 * Shortcodes for blocks that add-ons (and Journeyline's own WhatsApp button) register, such as
	 * [journeyline_trip_designer], [journeyline_reviews], [journeyline_review_form],
	 * [journeyline_booking_form] and [journeyline_whatsapp]. Settings work as for the other
	 * shortcodes: the block's names in any case, or with underscores.
	 */
	public static function addon_shortcodes() {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array_keys( Builders::known() ) as $name ) {
			$tag  = 'journeyline_' . str_replace( '-', '_', substr( $name, strlen( 'journeyline/' ) ) );
			$type = $registry->get_registered( $name );
			if ( ! $type || shortcode_exists( $tag ) ) {
				continue;
			}
			add_shortcode(
				$tag,
				function ( $atts ) use ( $name ) {
					$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
					if ( ! $type ) {
						return '';
					}
					$atts  = (array) $atts;
					$attrs = array();
					foreach ( (array) $type->attributes as $k => $a ) {
						$snake = strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $k ) );
						foreach ( array( strtolower( $k ), $snake ) as $try ) {
							if ( array_key_exists( $try, $atts ) ) {
								$v    = (string) $atts[ $try ];
								$kind = (string) ( $a['type'] ?? 'string' );
								if ( 'boolean' === $kind ) {
									$attrs[ $k ] = in_array( strtolower( $v ), array( '1', 'true', 'yes', 'on' ), true );
								} elseif ( 'number' === $kind || 'integer' === $kind ) {
									$attrs[ $k ] = (int) $v;
								} elseif ( 'string' === $kind ) {
									$attrs[ $k ] = sanitize_text_field( $v );
								}
								break;
							}
						}
					}
					wp_enqueue_style( 'journeyline' );
					return wp_kses( // The block's HTML, kept to what Journeyline's blocks may print.
						render_block(
							array(
								'blockName'    => $name,
								'attrs'        => $attrs,
								'innerBlocks'  => array(),
								'innerHTML'    => '',
								'innerContent' => array(),
							)
						),
						self::allowed_html()
					);
				}
			);
		}
	}

	/**
	 * Block themes without their own trip page get Journeyline's, which the Site Editor can change.
	 * A theme's single-jrnl_trip.html always comes first.
	 */
	public static function trip_page_template() {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() || ! apply_filters( 'journeyline_trip_page_template', true ) ) {
			return;
		}
		$content = '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
			. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"},"style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}}} --><main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">'
			. '<!-- wp:journeyline/breadcrumbs /-->'
			. '<!-- wp:post-title {"level":1} /-->'
			. '<!-- wp:post-featured-image {"aspectRatio":"16/9","align":"wide"} /-->'
			. '<!-- wp:post-content {"layout":{"type":"constrained"}} /-->'
			. '<!-- wp:journeyline/trip-details /-->'
			. '<!-- wp:journeyline/talk-bar /-->'
			. '</main><!-- /wp:group -->'
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
		register_block_template(
			'journeyline//single-' . Content_Types::TRIP,
			array(
				/* translators: %s: the site's word for a trip, such as "Trip" or "Tour". */
				'title'       => sprintf( __( 'Single %s', 'journeyline' ), (string) Settings::get( 'trip_label' ) ),
				'description' => __( 'Journeyline\'s page for one trip: breadcrumbs, title, photo, story, the Trip details block and the Talk to us bar.', 'journeyline' ),
				'post_types'  => array( Content_Types::TRIP ),
				'content'     => $content,
			)
		);
	}

	/**
	 * Classic themes: the trip's details follow its story, unless the theme has its own trip page
	 * or the story already places Journeyline blocks or shortcodes.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function classic_trip_details( $content ) {
		if ( wp_is_block_theme() || ! is_singular( Content_Types::TRIP ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$raw = (string) get_post_field( 'post_content', get_the_ID() );
		if ( locate_template( 'single-' . Content_Types::TRIP . '.php' ) || false !== strpos( $raw, '<!-- wp:journeyline/' ) || false !== strpos( $raw, '[journeyline_' ) ) {
			return $content;
		}
		/**
		 * Whether to add the Trip details below a trip's story on a classic theme.
		 *
		 * @param bool $add  True to add them.
		 * @param int  $trip Trip ID.
		 */
		if ( ! apply_filters( 'journeyline_add_trip_details', true, get_the_ID() ) ) {
			return $content;
		}
		return $content . self::render( 'trip-details', array(), true );
	}

	/**
	 * Register assets and blocks.
	 */
	public static function register() {
		wp_register_style( 'journeyline', URL . 'assets/front.css', array(), VERSION );
		wp_register_script( 'journeyline', URL . 'assets/front.js', array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'journeyline',
			'JOURNEYLINE',
			array(
				'endpoint' => esc_url_raw( rest_url( Enquiries::ROUTE . '/enquiry' ) ),
				'sending'  => __( 'Sending…', 'journeyline' ),
				'failed'   => __( 'Sorry, that did not send. Please check your connection and try again.', 'journeyline' ),
				'errName'    => __( 'Enter your name so we know who to reply to.', 'journeyline' ),
				'errEmail'   => __( 'Enter an email address like name@example.com.', 'journeyline' ),
				'errConsent' => __( 'Tick the box so we can reply to you.', 'journeyline' ),
				/* translators: 1: number shown, 2: total */
				'showing'    => __( 'Showing %1$s of %2$s', 'journeyline' ),
				'gallery'    => array(
					'title' => __( 'Photo viewer', 'journeyline' ),
					'prev'  => __( 'Previous photo', 'journeyline' ),
					'next'  => __( 'Next photo', 'journeyline' ),
					'close' => __( 'Close', 'journeyline' ),
					/* translators: 1: photo number, 2: number of photos */
					'of'    => __( 'Photo %1$s of %2$s', 'journeyline' ),
				),
			)
		);
		wp_register_script( 'journeyline-editor', URL . 'assets/editor.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), VERSION, true );
		wp_set_script_translations( 'journeyline-editor', 'journeyline', DIR . 'languages' );
		$meta = array();
		foreach ( self::blocks() as $slug => $b ) {
			$attrs = array();
			foreach ( $b['attrs'] as $k => $a ) {
				$attrs[ $k ] = array( 'type' => $a[0], 'default' => $a[1] );
			}
			register_block_type(
				'journeyline/' . $slug,
				array(
					'api_version'     => 3,
					'title'           => $b['title'],
					'description'     => $b['desc'],
					'category'        => 'widgets',
					'icon'            => $b['icon'],
					'attributes'      => $attrs,
					'supports'        => array( 'align' => array( 'wide', 'full' ), 'html' => false, 'anchor' => true ),
					'editor_script'   => 'journeyline-editor',
					'style'           => 'journeyline',
					'view_script'     => 'journeyline',
					'render_callback' => function ( $attributes ) use ( $slug ) {
						return self::render( $slug, (array) $attributes );
					},
				)
			);
			$meta[ $slug ] = array( 'title' => $b['title'], 'attrs' => $b['attrs'] );
		}
		wp_add_inline_script( 'journeyline-editor', 'window.JOURNEYLINE_BLOCKS = Object.assign( window.JOURNEYLINE_BLOCKS || {}, ' . wp_json_encode( $meta ) . ' );', 'before' );
	}

	/**
	 * Styles and script load only where a Journeyline block is used, or on trip pages.
	 */
	public static function front_assets() {
		if ( is_singular( Content_Types::TRIP ) || is_post_type_archive( Content_Types::TRIP ) || is_tax( array( Content_Types::DESTINATION, Content_Types::STYLE ) ) ) {
			wp_enqueue_style( 'journeyline' );
			wp_enqueue_script( 'journeyline' );
		}
	}

	/**
	 * The trip a block refers to: the one being viewed, or 0 while it still needs its password.
	 *
	 * @return int
	 */
	public static function current_trip() {
		$id = get_the_ID();
		return ( $id && Content_Types::TRIP === get_post_type( $id ) && ! Access::locked( $id ) ) ? (int) $id : 0;
	}

	/**
	 * Render one block from its template.
	 *
	 * @param string $slug  Block name.
	 * @param array  $attrs Attributes.
	 * @param bool   $plain True outside a block (shortcodes, parts of Trip details): no block wrapper attributes.
	 * @return string
	 */
	public static function render( $slug, $attrs, $plain = false ) {
		$blocks = self::blocks();
		if ( isset( $blocks[ $slug ] ) ) {
			foreach ( $blocks[ $slug ]['attrs'] as $k => $a ) {
				if ( ! array_key_exists( $k, $attrs ) ) {
					$attrs[ $k ] = $a[1];
				}
			}
		}
		$file = locate_template( 'journeyline/' . $slug . '.php' );
		if ( ! $file ) {
			$file = DIR . 'templates/' . $slug . '.php';
		}
		if ( ! file_exists( $file ) ) {
			return '';
		}
		$trip    = self::current_trip();
		if ( ! $trip && in_array( $slug, array( 'departures', 'departure-calendar' ), true ) && 'all' !== ( $attrs['scope'] ?? '' ) && Content_Types::TRIP === get_post_type() ) {
			return ''; // A password-protected trip's own dates: nothing until the password is given (not every trip's dates instead).
		}
		$wrapper = ( ! $plain && function_exists( 'get_block_wrapper_attributes' ) ) ? get_block_wrapper_attributes( array( 'class' => 'jl jl-' . $slug ) ) : 'class="jl jl-' . esc_attr( $slug ) . '"';
		ob_start();
		include $file;
		return (string) ob_get_clean();
	}

	/**
	 * The HTML Journeyline's blocks may print: everything allowed in post content, plus the forms,
	 * icons and image attributes its templates use. Output is passed through wp_kses() with this
	 * list as it is printed.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $tags = null;
		if ( null !== $tags ) {
			return $tags;
		}
		$common = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'title'       => true,
			'role'        => true,
			'hidden'      => true,
			'tabindex'    => true,
			'lang'        => true,
			'dir'         => true,
			'data-*'      => true,
		);
		foreach ( array( 'atomic', 'busy', 'checked', 'controls', 'current', 'describedby', 'details', 'disabled', 'expanded', 'haspopup', 'hidden', 'invalid', 'label', 'labelledby', 'live', 'modal', 'orientation', 'owns', 'posinset', 'pressed', 'relevant', 'required', 'roledescription', 'selected', 'setsize', 'valuemax', 'valuemin', 'valuenow', 'valuetext' ) as $a ) {
			$common[ 'aria-' . $a ] = true; // wp_kses() keeps aria- attributes only when each is named.
		}
		$svg    = array_merge(
			$common,
			array(
				'xmlns'             => true,
				'viewbox'           => true,
				'width'             => true,
				'height'            => true,
				'fill'              => true,
				'stroke'            => true,
				'stroke-width'      => true,
				'stroke-linecap'    => true,
				'stroke-linejoin'   => true,
				'stroke-dasharray'  => true,
				'stroke-miterlimit' => true,
				'fill-rule'         => true,
				'clip-rule'         => true,
				'focusable'         => true,
				'opacity'           => true,
				'transform'         => true,
				'd'                 => true,
				'cx'                => true,
				'cy'                => true,
				'r'                 => true,
				'rx'                => true,
				'ry'                => true,
				'x'                 => true,
				'y'                 => true,
				'x1'                => true,
				'x2'                => true,
				'y1'                => true,
				'y2'                => true,
				'points'            => true,
				'preserveaspectratio' => true,
			)
		);
		$field  = array_merge(
			$common,
			array(
				'name'         => true,
				'value'        => true,
				'type'         => true,
				'required'     => true,
				'disabled'     => true,
				'readonly'     => true,
				'placeholder'  => true,
				'autocomplete' => true,
				'inputmode'    => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'maxlength'    => true,
				'minlength'    => true,
				'pattern'      => true,
				'size'         => true,
				'checked'      => true,
				'multiple'     => true,
				'rows'         => true,
				'cols'         => true,
				'spellcheck'   => true,
				'form'         => true,
				'accept'       => true,
			)
		);
		$tags   = wp_kses_allowed_html( 'post' );
		foreach ( array( 'input', 'select', 'textarea', 'button' ) as $t ) {
			$tags[ $t ] = array_merge( $tags[ $t ] ?? array(), $field );
		}
		$tags['form']     = array_merge( $common, array( 'action' => true, 'method' => true, 'novalidate' => true, 'autocomplete' => true, 'name' => true, 'enctype' => true, 'target' => true ) );
		$tags['option']   = array_merge( $common, array( 'value' => true, 'selected' => true, 'disabled' => true, 'label' => true ) );
		$tags['optgroup'] = array_merge( $common, array( 'label' => true, 'disabled' => true ) );
		$tags['label']    = array_merge( $tags['label'] ?? array(), $common, array( 'for' => true ) );
		$tags['fieldset'] = array_merge( $tags['fieldset'] ?? array(), $common, array( 'disabled' => true, 'name' => true ) );
		$tags['legend']   = array_merge( $tags['legend'] ?? array(), $common );
		$tags['output']   = array_merge( $common, array( 'for' => true, 'name' => true ) );
		$tags['details']  = array_merge( $tags['details'] ?? array(), $common, array( 'open' => true, 'name' => true ) );
		$tags['summary']  = array_merge( $tags['summary'] ?? array(), $common );
		$tags['time']     = array_merge( $tags['time'] ?? array(), $common, array( 'datetime' => true ) );
		$tags['img']      = array_merge( $tags['img'] ?? array(), $common, array( 'srcset' => true, 'sizes' => true, 'decoding' => true, 'fetchpriority' => true, 'loading' => true, 'width' => true, 'height' => true, 'alt' => true, 'src' => true ) );
		$tags['a']        = array_merge( $tags['a'] ?? array(), $common, array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true, 'hreflang' => true ) );
		foreach ( array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'use', 'defs', 'symbol', 'title' ) as $t ) {
			$tags[ $t ] = array_merge( $tags[ $t ] ?? array(), $svg );
		}
		foreach ( array( 'div', 'span', 'p', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'section', 'nav', 'figure', 'figcaption', 'h2', 'h3', 'h4', 'small', 'strong', 'b', 'em', 'i', 'mark', 'blockquote', 'cite', 'article', 'header', 'footer', 'aside', 'main' ) as $t ) {
			$tags[ $t ] = array_merge( $tags[ $t ] ?? array(), $common );
		}
		/**
		 * Change the HTML Journeyline's blocks may print.
		 *
		 * @param array $tags Allowed tags and attributes, as for wp_kses().
		 */
		$tags = (array) apply_filters( 'journeyline_allowed_html', $tags );
		return $tags;
	}

	/**
	 * The printable itinerary's address: the trip's own, with ?journeyline_print=1.
	 *
	 * @param int $trip Trip ID.
	 * @return string
	 */
	public static function print_url( $trip ) {
		return add_query_arg( 'journeyline_print', '1', get_permalink( $trip ) );
	}

	/**
	 * Let WordPress read journeyline_print from the address.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'journeyline_print';
		return $vars;
	}

	/**
	 * Whether this request is a trip's printable itinerary.
	 *
	 * @return bool
	 */
	public static function is_print() {
		return is_singular( Content_Types::TRIP ) && '1' === (string) get_query_var( 'journeyline_print' );
	}

	/**
	 * Show the printable itinerary instead of the trip page when asked.
	 *
	 * @param string $template Template WordPress chose.
	 * @return string
	 */
	public static function print_template( $template ) {
		if ( ! self::is_print() ) {
			return $template;
		}
		if ( ! Access::can_see( get_queried_object_id() ) ) {
			return $template; // The trip's page, which asks for the password.
		}
		$file = locate_template( 'journeyline/print-itinerary.php' );
		return $file ? $file : DIR . 'templates/print-itinerary.php';
	}

	/**
	 * Whether the page is showing trip search results: its address carries search choices. Such
	 * addresses are kept out of search engines (each combination would be another copy of the
	 * page); WordPress's canonical link already points to the page itself.
	 *
	 * @return bool
	 */
	public static function is_filtered() {
		foreach ( array_merge( Search::PARAMS, array( 'journeyline_sort', 'journeyline_more' ) ) as $p ) {
			if ( isset( $_GET[ $p ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads whether a public search is shown.
				return true;
			}
		}
		return false;
	}

	/**
	 * Yoast SEO (a string) and Rank Math (a list): noindex for search results and the printable itinerary.
	 *
	 * @param string|array $robots The plugin's robots value.
	 * @return string|array
	 */
	public static function seo_plugin_robots( $robots ) {
		if ( ! self::is_print() && ! self::is_filtered() ) {
			return $robots;
		}
		if ( is_array( $robots ) ) {
			$robots['index']  = 'noindex';
			$robots['follow'] = 'follow';
			return $robots;
		}
		return 'noindex, follow';
	}

	/**
	 * Search engines list the trip page, not its printable copy.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function print_robots( $robots ) {
		if ( self::is_print() || self::is_filtered() ) {
			$robots['noindex'] = true;
			if ( empty( $robots['nofollow'] ) ) { // A site that discourages search engines keeps its nofollow.
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	/**
	 * Card options from a block's settings.
	 *
	 * @param array $attrs Block attributes.
	 * @return array
	 */
	public static function card_options( $attrs ) {
		return array(
			'group'  => ! empty( $attrs['showGroup'] ),
			'dests'  => ! empty( $attrs['allDestinations'] ),
			'next'   => max( 0, min( 3, (int) ( $attrs['nextDates'] ?? 1 ) ) ),
			'months' => ! empty( $attrs['showMonths'] ),
		);
	}

	/**
	 * One trip as a card: photo, labels, destination, name, hook, length, price and next dates.
	 * Used by the Trips and Trip search blocks.
	 *
	 * @param \WP_Post|int $t    Trip.
	 * @param array        $opts From card_options(): group, dests, next (0 to 3), months.
	 * @return string
	 */
	public static function card( $t, $opts = array() ) {
		$t = get_post( $t );
		if ( ! $t || ! Access::can_see( $t->ID ) ) {
			return '';
		}
		$opts   = array_merge( array( 'group' => false, 'dests' => false, 'next' => 1, 'months' => false ), (array) $opts );
		$o      = '';
		$dest   = wp_get_post_terms( $t->ID, Content_Types::DESTINATION, array( 'parent' => 0 ) );
		$styles = wp_get_post_terms( $t->ID, Content_Types::STYLE );
		$keys   = array();
		foreach ( array_merge( $dest, $styles ) as $term ) {
			$keys[] = $term->taxonomy . ':' . $term->slug;
		}
		$days  = (int) get_post_meta( $t->ID, 'jrnl_days', true );
		$price = self::from_price( $t->ID );
		$was   = self::from_was( $t->ID );
		$sort  = self::sort_keys( $t->ID );
		$deps  = Departures::upcoming( array( 'trip' => I18n::original( $t->ID ) ) );
		$o .= '<li class="jl-card' . ( $sort['featured'] ? ' is-featured' : '' ) . '" data-jl-keys="' . esc_attr( implode( ' ', $keys ) ) . '" data-jl-price="' . esc_attr( (string) $sort['price'] ) . '" data-jl-days="' . esc_attr( (string) $sort['days'] ) . '" data-jl-next="' . esc_attr( $sort['next'] ) . '" data-jl-rating="' . esc_attr( (string) $sort['rating'] ) . '" data-jl-name="' . esc_attr( $sort['name'] ) . '" data-jl-featured="' . ( $sort['featured'] ? '1' : '0' ) . '"><a class="jl-card-link" href="' . esc_url( get_permalink( $t ) ) . '">';
		$o .= '<span class="jl-card-media">' . ( has_post_thumbnail( $t ) ? get_the_post_thumbnail( $t, 'large', array( 'loading' => 'lazy', 'sizes' => '(max-width: 700px) 100vw, 33vw' ) ) : '' );
		$chips = '';
		if ( self::sold_out( $deps ) ) {
			$chips .= '<span class="jl-chip jl-chip-sold">' . esc_html__( 'Sold out', 'journeyline' ) . '</span>';
		}
		$label = trim( (string) get_post_meta( $t->ID, 'jrnl_label', true ) ); // The operator's own words.
		if ( '' !== $label ) {
			$chips .= '<span class="jl-chip jl-chip-label">' . esc_html( $label ) . '</span>';
		}
		if ( $sort['featured'] ) {
			$chips .= '<span class="jl-chip jl-chip-featured">' . esc_html__( 'Featured', 'journeyline' ) . '</span>';
		}
		if ( $was ) {
			/* translators: %s: amount saved */
			$chips .= '<span class="jl-chip jl-chip-offer">' . esc_html( sprintf( __( 'Save %s', 'journeyline' ), Departures::price( $was - $price ) ) ) . '</span>';
		}
		if ( $styles ) {
			$chips .= '<span class="jl-chip">' . esc_html( $styles[0]->name ) . '</span>';
		}
		$o .= $chips ? '<span class="jl-chips">' . $chips . '</span>' : '';
		$o .= '</span><span class="jl-card-body">';
		if ( $dest ) {
			$o .= '<span class="jl-kicker">' . esc_html( $opts['dests'] ? implode( ', ', wp_list_pluck( $dest, 'name' ) ) : $dest[0]->name ) . '</span>';
		}
		$o .= '<span class="jl-card-title">' . esc_html( get_the_title( $t ) ) . '</span>';
		$hook = (string) get_post_meta( $t->ID, 'jrnl_hook', true );
		if ( $hook ) {
			$o .= '<span class="jl-card-hook">' . esc_html( $hook ) . '</span>';
		}
		$facts = array();
		if ( $opts['group'] ) {
			$min = (int) get_post_meta( $t->ID, 'jrnl_group_min', true );
			$max = (int) get_post_meta( $t->ID, 'jrnl_group_max', true );
			if ( $max ) {
				/* translators: 1: fewest guests, 2: most guests */
				$facts[] = $min && $min < $max ? sprintf( __( '%1$d to %2$d guests', 'journeyline' ), $min, $max ) : sprintf( _n( 'Up to %d guest', 'Up to %d guests', $max, 'journeyline' ), $max );
			}
		}
		if ( $opts['months'] && $deps ) {
			$months = array();
			foreach ( $deps as $d ) {
				$months[] = (int) substr( (string) get_post_meta( $d, 'jrnl_start', true ), 5, 2 );
			}
			$runs = self::month_ranges( $months );
			if ( $runs ) {
				/* translators: %s: months, such as "Feb to Mar, May to Sep" */
				$facts[] = sprintf( __( 'Runs %s', 'journeyline' ), $runs );
			}
		}
		if ( $facts ) {
			$o .= '<span class="jl-card-facts">';
			foreach ( $facts as $f ) {
				$o .= '<span>' . esc_html( $f ) . '</span>';
			}
			$o .= '</span>';
		}
		$o .= '<span class="jl-card-meta">';
		if ( $days ) {
			/* translators: %d: number of days */
			$o .= '<span>' . esc_html( sprintf( _n( '%d day', '%d days', $days, 'journeyline' ), $days ) ) . '</span>';
		}
		if ( $price ) {
			$o .= '<span class="jl-price">';
			if ( $was ) {
				$o .= '<s class="jl-was"><span class="screen-reader-text">' . esc_html__( 'Was', 'journeyline' ) . ' </span>' . esc_html( Departures::price( $was ) ) . '</s> ';
			}
			/* translators: %s: price */
			$o .= esc_html( sprintf( __( 'From %s', 'journeyline' ), Departures::price( $price ) ) ) . '</span>';
		} elseif ( Departures::on_request( $t->ID ) ) {
			$o .= '<span class="jl-price">' . esc_html__( 'Price on request', 'journeyline' ) . '</span>';
		}
		$o .= '</span>';
		$show = array_slice( $deps, 0, $opts['next'] );
		if ( 1 === count( $show ) && 1 === $opts['next'] ) {
			$st = Departures::status( $show[0] );
			/* translators: 1: date, 2: status note */
			$o .= '<span class="jl-card-next">' . esc_html( sprintf( __( 'Next: %1$s · %2$s', 'journeyline' ), wp_date( 'j M Y', strtotime( (string) get_post_meta( $show[0], 'jrnl_start', true ) ) ), 'guaranteed' === $st['key'] ? $st['label'] : ( 'sold-out' === $st['key'] ? $st['label'] . ' · ' . $st['note'] : $st['note'] ) ) ) . '</span>';
		} elseif ( $show ) {
			$o .= '<span class="jl-card-dates"><span class="jl-card-dates-title">' . esc_html( _n( 'Next date', 'Next dates', count( $show ), 'journeyline' ) ) . '</span>';
			foreach ( $show as $d ) {
				$st = Departures::status( $d );
				$o .= '<span class="jl-card-date jl-is-' . esc_attr( $st['key'] ) . '">' . esc_html( wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ) . ' · ' . ( 'open' === $st['key'] && $st['note'] ? $st['note'] : $st['label'] ) ) . '</span>';
			}
			$o .= '</span>';
		}
		/**
		 * Add to a trip card, after its date line (the Reviews add-on adds the rating).
		 * Return HTML; it is checked against Journeyline's allowed HTML when printed.
		 *
		 * @param string $html Extra HTML.
		 * @param int    $trip Trip ID.
		 */
		$o .= (string) apply_filters( 'journeyline_card_extra', '', $t->ID );
		$o .= '</span></a></li>';

		return $o;
	}

	/**
	 * Whether a trip is sold out: it has upcoming dates, at least one of them is full, and none can
	 * be booked.
	 *
	 * @param int[] $deps The trip's upcoming departures.
	 * @return bool
	 */
	public static function sold_out( $deps ) {
		$full = false;
		foreach ( (array) $deps as $d ) {
			$st = Departures::status( $d );
			if ( ! empty( $st['bookable'] ) ) {
				return false;
			}
			$full = $full || 'sold-out' === $st['key'];
		}
		return $full;
	}

	/**
	 * Months as short ranges: [2, 3, 5, 6, 7, 8, 9] => "Feb to Mar, May to Sep". A range running
	 * over the new year joins up ("Dec to Mar").
	 *
	 * @param int[] $months Month numbers, 1 to 12, in any order, repeats allowed.
	 * @return string
	 */
	public static function month_ranges( $months ) {
		$set = array_values( array_unique( array_filter( array_map( 'intval', (array) $months ), static fn( $m ) => $m >= 1 && $m <= 12 ) ) );
		sort( $set );
		if ( ! $set ) {
			return '';
		}
		if ( 12 === count( $set ) ) {
			return __( 'all year', 'journeyline' );
		}
		$runs = array();
		foreach ( $set as $m ) {
			$last = count( $runs ) - 1;
			if ( $last >= 0 && $runs[ $last ][1] === $m - 1 ) {
				$runs[ $last ][1] = $m;
			} else {
				$runs[] = array( $m, $m );
			}
		}
		if ( count( $runs ) > 1 && 1 === $runs[0][0] && 12 === $runs[ count( $runs ) - 1 ][1] ) {
			$first = array_shift( $runs );
			$runs[ count( $runs ) - 1 ][1] = $first[1];
		}
		$name = static fn( $m ) => wp_date( 'M', (int) gmmktime( 12, 0, 0, $m, 15, 2001 ), new \DateTimeZone( 'UTC' ) );
		$out  = array();
		foreach ( $runs as $r ) {
			/* translators: 1: first month, 2: last month, both short, such as Feb and Mar */
			$out[] = $r[0] === $r[1] ? $name( $r[0] ) : sprintf( __( '%1$s to %2$s', 'journeyline' ), $name( $r[0] ), $name( $r[1] ) );
		}
		return implode( ', ', $out );
	}

	/**
	 * What a trip is sorted by: featured, from price, days, next start (Ymd), rating, name.
	 *
	 * @param int $trip Trip ID.
	 * @return array
	 */
	public static function sort_keys( $trip ) {
		static $seen = array();
		if ( isset( $seen[ $trip ] ) ) {
			return $seen[ $trip ];
		}
		$next = Departures::upcoming( array( 'trip' => I18n::original( $trip ), 'limit' => 1 ) );
		$name = (string) get_the_title( $trip );
		/**
		 * A trip's average rating out of 5, for sorting by "Top rated" (the Reviews add-on gives it).
		 *
		 * @param float $rating 0 when there is none.
		 * @param int   $trip   Trip ID.
		 */
		$rating = (float) apply_filters( 'journeyline_trip_rating', 0.0, (int) $trip );
		$seen[ $trip ] = array(
			'featured' => (bool) get_post_meta( $trip, 'jrnl_featured', true ),
			'price'    => (float) self::from_price( $trip ),
			'days'     => (int) get_post_meta( $trip, 'jrnl_days', true ),
			'next'     => $next ? str_replace( '-', '', (string) get_post_meta( $next[0], 'jrnl_start', true ) ) : '99999999',
			'rating'   => round( $rating, 2 ),
			'name'     => function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name ),
		);
		return $seen[ $trip ];
	}

	/**
	 * The ways trips can be sorted: key => label. "Top rated" only when something gives ratings.
	 *
	 * @return array
	 */
	public static function sorts() {
		$out = array(
			'recommended' => __( 'Recommended', 'journeyline' ),
			'soonest'     => __( 'Soonest departure', 'journeyline' ),
			'price'       => __( 'Price, low to high', 'journeyline' ),
			'price-desc'  => __( 'Price, high to low', 'journeyline' ),
			'length'      => __( 'Shortest first', 'journeyline' ),
			'length-desc' => __( 'Longest first', 'journeyline' ),
		);
		if ( has_filter( 'journeyline_trip_rating' ) ) {
			$out['rating'] = __( 'Top rated', 'journeyline' );
		}
		$out['name'] = __( 'Name, A to Z', 'journeyline' );
		return $out;
	}

	/**
	 * The sort in use: the visitor's choice from the address, or the block's.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public static function current_sort( $attrs ) {
		$sorts = self::sorts();
		$asked = ! empty( $attrs['showSort'] ) && isset( $_GET['journeyline_sort'] ) ? sanitize_key( wp_unslash( $_GET['journeyline_sort'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public list order.
		if ( isset( $sorts[ $asked ] ) ) {
			return $asked;
		}
		$own = (string) ( $attrs['sort'] ?? 'recommended' );
		return isset( $sorts[ $own ] ) ? $own : 'recommended';
	}

	/**
	 * Sort trip IDs. "Recommended" keeps the given order with featured trips first. Ties keep the
	 * given order; trips with no price, date or rating go last.
	 *
	 * @param int[]  $ids Trip IDs, in their own order.
	 * @param string $how A key of sorts().
	 * @return int[]
	 */
	public static function sort_trips( $ids, $how ) {
		$rows = array();
		foreach ( array_values( array_map( 'intval', (array) $ids ) ) as $i => $id ) {
			$rows[] = array( $id, $i, self::sort_keys( $id ) );
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $how ) {
				$x = $a[2];
				$y = $b[2];
				switch ( $how ) {
					case 'soonest':
						$c = strcmp( $x['next'], $y['next'] );
						break;
					case 'price':
					case 'price-desc':
						if ( ! $x['price'] || ! $y['price'] ) {
							$c = (int) ! $x['price'] - (int) ! $y['price'];
							break;
						}
						$c = ( $x['price'] <=> $y['price'] ) * ( 'price' === $how ? 1 : -1 );
						break;
					case 'length':
					case 'length-desc':
						if ( ! $x['days'] || ! $y['days'] ) {
							$c = (int) ! $x['days'] - (int) ! $y['days'];
							break;
						}
						$c = ( $x['days'] <=> $y['days'] ) * ( 'length' === $how ? 1 : -1 );
						break;
					case 'rating':
						$c = $y['rating'] <=> $x['rating'];
						break;
					case 'name':
						$c = strnatcasecmp( $x['name'], $y['name'] );
						break;
					default:
						$c = (int) $y['featured'] - (int) $x['featured'];
				}
				return $c ? $c : $a[1] <=> $b[1];
			}
		);
		return array_map( static fn( $r ) => $r[0], $rows );
	}

	/**
	 * Trip cards with the parts the Trips and Trip search blocks share: the sort menu, the grid or
	 * list, and the Show more button. Sorting and Show more work without JavaScript through the
	 * address (journeyline_sort, journeyline_more); with it, they happen on the page.
	 *
	 * @param int[]  $ids   Trip IDs, in their own order.
	 * @param array  $attrs Block attributes.
	 * @param string $uid   ID for the list, unique on the page.
	 * @param int    $per   Cards shown at first, and added by Show more; 0 for all.
	 * @return string
	 */
	public static function trip_cards( $ids, $attrs, $uid, $per = 0 ) {
		$how  = self::current_sort( $attrs );
		$pos  = array_flip( array_values( array_map( 'intval', (array) $ids ) ) ); // Each trip's place in its own order, for sorting on the page.
		$ids  = self::sort_trips( $ids, $how );
		$opts = self::card_options( $attrs );
		$all  = isset( $_GET['journeyline_more'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows every card on a public list.
		$per  = $all ? 0 : max( 0, (int) $per );
		$o    = '';
		if ( ! empty( $attrs['showSort'] ) && count( $ids ) > 1 ) {
			$keep = array();
			foreach ( $_GET as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only repeats the page's own address.
				if ( 'journeyline_sort' !== $k && is_scalar( $v ) ) {
					$keep[ sanitize_key( $k ) ] = sanitize_text_field( wp_unslash( (string) $v ) );
				}
			}
			$o .= '<form class="jl-sort" method="get" action="' . esc_url( strtok( remove_query_arg( 'journeyline_sort' ), '?' ) . '#' . $uid ) . '">';
			foreach ( $keep as $k => $v ) {
				$o .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
			}
			$o .= '<label for="' . esc_attr( $uid . '-sort' ) . '">' . esc_html__( 'Sort by', 'journeyline' ) . '</label><select id="' . esc_attr( $uid . '-sort' ) . '" name="journeyline_sort" data-jl-sort>';
			foreach ( self::sorts() as $k => $label ) {
				$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $how, $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$o .= '</select><button type="submit" class="jl-sort-go">' . esc_html__( 'Sort', 'journeyline' ) . '</button></form>';
		}
		$list = 'list' === ( $attrs['layout'] ?? 'grid' );
		$o   .= '<ul class="jl-cards' . ( $list ? ' is-list' : '' ) . '" id="' . esc_attr( $uid ) . '" role="list" data-jl-per="' . esc_attr( (string) $per ) . '">';
		foreach ( $ids as $i => $id ) {
			$card = preg_replace( '/^<li /', '<li data-jl-pos="' . (int) ( $pos[ $id ] ?? $i ) . '"' . ( $per && $i >= $per ? ' hidden' : '' ) . ' ', self::card( $id, $opts ), 1 );
			$o .= $card;
		}
		$o .= '</ul>';
		if ( $per && count( $ids ) > $per ) {
			/* translators: %s: the site's word for several trips, in lower case */
			$label = sprintf( __( 'Show more %s', 'journeyline' ), function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) Settings::get( 'trips_label' ) ) : strtolower( (string) Settings::get( 'trips_label' ) ) );
			$o    .= '<p class="jl-more-wrap"><a class="jl-more wp-element-button" href="' . esc_url( add_query_arg( 'journeyline_more', '1' ) . '#' . $uid ) . '" data-jl-more="' . esc_attr( $uid ) . '" rel="nofollow">' . esc_html( $label ) . '</a></p>';
		}
		return $o;
	}

	/**
	 * A map link reduced to an address that can be embedded, or '' if it isn't from an allowed map service.
	 * Accepts the embed code (an iframe) or the link itself.
	 *
	 * @param string $raw What was pasted.
	 * @return string
	 */
	public static function map_src( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/<iframe[^>]+src=["\']([^"\']+)["\']/i', $raw, $m ) ) {
			$raw = $m[1];
		}
		$url = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
		$p   = wp_parse_url( $url );
		if ( empty( $p['host'] ) || 'https' !== ( $p['scheme'] ?? '' ) ) {
			return '';
		}
		$host = strtolower( $p['host'] );
		$path = (string) ( $p['path'] ?? '' );
		$ok   = false;
		if ( in_array( $host, array( 'www.google.com', 'google.com', 'maps.google.com' ), true ) ) {
			if ( preg_match( '#^/maps/d/(u/\d+/)?viewer$#', $path ) ) { // A My Maps link: its embed address is next door.
				$url  = str_replace( $path, '/maps/d/embed', $url );
				$path = '/maps/d/embed';
			}
			$ok = (bool) preg_match( '#^/maps/(embed|d/(u/\d+/)?embed)#', $path );
		} elseif ( 'www.openstreetmap.org' === $host ) {
			$ok = '/export/embed.html' === $path;
		} elseif ( 'umap.openstreetmap.fr' === $host ) {
			$ok = false !== strpos( $path, '/map/' );
		}
		return $ok ? esc_url_raw( $url ) : '';
	}

	/**
	 * The name of the service a map comes from, for the "Show the map" note.
	 *
	 * @param string $src Embed address from map_src().
	 * @return string
	 */
	public static function map_service( $src ) {
		return false !== strpos( (string) wp_parse_url( $src, PHP_URL_HOST ), 'google' ) ? 'Google Maps' : 'OpenStreetMap';
	}

	/**
	 * Lowest upcoming departure price for a trip, or its "from" price.
	 *
	 * @param int $trip Trip ID.
	 * @return float
	 */
	public static function from_price( $trip ) {
		if ( Departures::on_request( $trip ) ) {
			return 0.0;
		}
		$set = (float) get_post_meta( $trip, 'jrnl_from_price', true );
		if ( $set > 0 ) {
			return $set;
		}
		$low = 0.0;
		foreach ( Departures::upcoming( array( 'trip' => $trip ) ) as $d ) {
			$p = (float) get_post_meta( $d, 'jrnl_price', true );
			if ( $p > 0 && ( 0.0 === $low || $p < $low ) ) {
				$low = $p;
			}
		}
		return $low;
	}

	/**
	 * The "was" price that goes with a trip's "from" price, for an offer: the cheapest upcoming
	 * departure's, when it is the one the "from" price comes from. 0 when there is no offer.
	 *
	 * @param int $trip Trip ID.
	 * @return float
	 */
	public static function from_was( $trip ) {
		$from = self::from_price( $trip );
		if ( ! $from ) {
			return 0.0;
		}
		$best = 0.0;
		foreach ( Departures::upcoming( array( 'trip' => I18n::original( (int) $trip ) ) ) as $d ) {
			$p   = Departures::price_of( $d );
			$was = Departures::was_of( $d );
			if ( $was && abs( $p - $from ) < 0.005 && $was > $best ) {
				$best = $was;
			}
		}
		return $best;
	}

	/**
	 * Small checkmark, for templates.
	 *
	 * @return string
	 */
	public static function tick() {
		return '<svg class="jl-tick" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="m3 8.5 3.2 3L13 4.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}
