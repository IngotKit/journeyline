<?php
/**
 * Messaging: a WhatsApp button that opens with the trip and date already written.
 *
 * Uses WhatsApp's public click-to-chat links (wa.me). No account connection, no tracking,
 * and nothing loads from WhatsApp until the visitor clicks.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Messaging: part of Journeyline since 0.16.0 (it was the Journeyline Messaging add-on).
 */
final class Messaging {

	const OPTION = 'journeyline_messaging';
	const PAGE   = 'journeyline-messaging';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'start' ), 5 );
	}

	/**
	 * Wire the hooks, unless the old Journeyline Messaging add-on is still switched on: then it
	 * keeps working as before, and a notice explains it can go (settings carry over).
	 */
	public static function start() {
		if ( defined( 'Journeyline\\Messaging\\VERSION' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'old_addon_notice' ) );
			return;
		}
		// Themes and code written for the add-on call it by its old name.
		if ( ! class_exists( 'Journeyline\\Messaging\\Messaging', false ) ) {
			class_alias( __CLASS__, 'Journeyline\\Messaging\\Messaging' );
		}
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_footer', array( __CLASS__, 'floating' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'journeyline_departure_after_action', array( __CLASS__, 'departure_link' ), 10, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
	}

	/**
	 * The old add-on is still active.
	 */
	public static function old_addon_notice() {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'The WhatsApp button is now part of Journeyline. You can deactivate and delete the Journeyline Messaging add-on: your settings stay as they are.', 'journeyline' ) . '</p></div>';
		}
	}

	/**
	 * Defaults. Messages may use {trip}, {date}, {page} and {site}.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'number'        => '',
			'label'         => __( 'Chat on WhatsApp', 'journeyline' ),
			'msg_general'   => __( 'Hello! I’d like to ask about a trip.', 'journeyline' ),
			'msg_trip'      => __( 'Hello! I’m interested in {trip}.', 'journeyline' ),
			'msg_departure' => __( 'Hello! I’m interested in {trip}, departing {date}.', 'journeyline' ),
			'float'         => 1,
			'side'          => 'right',
			'departures'    => 1,
			'hide_on'       => '',
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key Name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return $all[ $key ] ?? null;
	}

	/**
	 * The chat link, or '' when no number is set.
	 *
	 * @param string $text Message, already filled in.
	 * @return string
	 */
	public static function link( $text = '' ) {
		$number = (string) self::get( 'number' );
		if ( ! $number ) {
			return '';
		}
		return 'https://wa.me/' . $number . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
	}

	/**
	 * Fill a message template.
	 *
	 * @param string $which general, trip or departure.
	 * @param int    $trip  Trip ID.
	 * @param int    $dep   Departure ID.
	 * @return string
	 */
	public static function message( $which, $trip = 0, $dep = 0 ) {
		$tpl = (string) self::get( 'msg_' . $which );
		$out = strtr(
			$tpl,
			array(
				'{trip}' => $trip ? wp_specialchars_decode( get_the_title( $trip ), ENT_QUOTES ) : '',
				'{date}' => $dep ? self::date( $dep ) : '',
				'{page}' => wp_specialchars_decode( (string) wp_get_document_title(), ENT_QUOTES ),
				'{site}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
		return (string) apply_filters( 'journeyline_whatsapp_message', $out, $which, $trip, $dep );
	}

	/**
	 * A departure's start date for messages.
	 *
	 * @param int $dep Departure.
	 * @return string
	 */
	public static function date( $dep ) {
		$start = (string) get_post_meta( $dep, 'jrnl_start', true );
		return $start ? wp_date( 'j F Y', strtotime( $start ) ) : '';
	}

	/**
	 * The right message for the page being viewed.
	 *
	 * @return array [which, trip]
	 */
	private static function context() {
		$trip = Blocks::current_trip();
		return $trip ? array( 'trip', $trip ) : array( 'general', 0 );
	}

	/**
	 * WhatsApp's speech bubble, drawn simply.
	 *
	 * @return string
	 */
	public static function icon() {
		return '<svg class="jlm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.2A9.7 9.7 0 0 0 3.6 16.8L2.3 21.7l5-1.3A9.7 9.7 0 1 0 12 2.2Zm0 17.7a8 8 0 0 1-4.1-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8 8 0 1 1 12 19.9Zm4.4-6c-.2-.1-1.4-.7-1.7-.8-.2-.1-.4-.1-.5.1l-.8.9c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.7.3 2.8 2.8 0 0 0-.9 2.1 4.9 4.9 0 0 0 1 2.6 11.2 11.2 0 0 0 4.3 3.8c1.6.7 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .2-1.2c-.1-.2-.2-.2-.5-.4Z"/></svg>';
	}

	/**
	 * Register assets and the button block.
	 */
	public static function register() {
		wp_register_style( 'journeyline-messaging', URL . 'assets/messaging.css', array(), VERSION );
		wp_register_script( 'journeyline-messaging', URL . 'assets/messaging.js', array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		register_block_type(
			'journeyline/whatsapp',
			array(
				'api_version'     => 3,
				'title'           => __( 'WhatsApp button', 'journeyline' ),
				'category'        => 'widgets',
				'icon'            => 'format-chat',
				'attributes'      => array(
					'label'   => array( 'type' => 'string', 'default' => '' ),
					'message' => array( 'type' => 'string', 'default' => '' ),
				),
				'supports'        => array( 'html' => false, 'align' => array( 'left', 'center', 'right' ) ),
				'editor_script'   => 'journeyline-editor',
				'style'           => 'journeyline-messaging',
				'view_script'     => 'journeyline-messaging',
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
		$meta = array(
			'whatsapp' => array(
				'title'  => __( 'WhatsApp button', 'journeyline' ),
				'attrs'  => array( 'label' => array( 'string', '' ), 'message' => array( 'string', '' ) ),
				'labels' => array(
					'label'   => __( 'Button text (empty uses the one in Settings)', 'journeyline' ),
					'message' => __( 'Message (empty fills in the trip on trip pages)', 'journeyline' ),
				),
			),
		);
		wp_add_inline_script( 'journeyline-editor', 'window.JOURNEYLINE_BLOCKS = Object.assign( window.JOURNEYLINE_BLOCKS || {}, ' . wp_json_encode( $meta ) . ' );', 'before' );
	}

	/**
	 * Whether the floating button shows on this page.
	 *
	 * @return bool
	 */
	private static function float_here() {
		if ( is_admin() || ! self::get( 'float' ) || ! self::get( 'number' ) ) {
			return false;
		}
		$hide = array_filter( array_map( 'trim', explode( ',', (string) self::get( 'hide_on' ) ) ) );
		if ( $hide && is_singular() ) {
			$post = get_post();
			if ( $post && ( in_array( (string) $post->ID, $hide, true ) || in_array( $post->post_name, $hide, true ) ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'journeyline_whatsapp_float', true );
	}

	/**
	 * Front assets, plus what the script needs to keep the message up to date.
	 */
	public static function assets() {
		if ( ! self::float_here() && ! self::get( 'departures' ) ) {
			return;
		}
		wp_enqueue_style( 'journeyline' );
		wp_enqueue_script( 'journeyline' );
		list( $which, $trip ) = self::context();
		$deps = array();
		if ( $trip ) {
			foreach ( Departures::upcoming( array( 'trip' => $trip ) ) as $id ) {
				$deps[ $id ] = self::message( 'departure', $trip, $id );
			}
		}
		wp_localize_script(
			'journeyline-messaging',
			'JOURNEYLINE_MESSAGING',
			array(
				'base'    => self::link(),
				'default' => self::message( $which, $trip ),
				'deps'    => (object) $deps,
			)
		);
	}

	/**
	 * The floating button.
	 */
	public static function floating() {
		if ( ! self::float_here() ) {
			return;
		}
		list( $which, $trip ) = self::context();
		$label = (string) self::get( 'label' );
		printf(
			'<a class="jlm-float jlm-%1$s" href="%2$s" target="_blank" rel="noopener" data-jlm="float" aria-label="%3$s">%4$s<span class="jlm-label">%5$s</span></a>',
			esc_attr( 'left' === self::get( 'side' ) ? 'left' : 'right' ),
			esc_url( self::link( self::message( $which, $trip ) ) ),
			/* translators: %s: button text */
			esc_attr( sprintf( __( '%s (opens WhatsApp)', 'journeyline' ), $label ) ),
			self::icon(), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG.
			esc_html( $label )
		);
	}

	/**
	 * The button block.
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	public static function render_block( $attrs ) {
		if ( ! self::get( 'number' ) ) {
			return current_user_can( 'manage_options' ) && wp_is_serving_rest_request() ? '<p>' . esc_html__( 'Add your WhatsApp number under Trips > Messaging to show this button.', 'journeyline' ) . '</p>' : '';
		}
		list( $which, $trip ) = self::context();
		$label   = trim( (string) ( $attrs['label'] ?? '' ) );
		$label   = $label ? $label : (string) self::get( 'label' );
		$msg     = trim( (string) ( $attrs['message'] ?? '' ) );
		$msg     = $msg ? $msg : self::message( $which, $trip );
		$wrapper = get_block_wrapper_attributes( array( 'class' => 'jl jlm-block' ) );
		return sprintf(
			'<div %1$s><a class="jlm-button" href="%2$s" target="_blank" rel="noopener" data-jlm="%3$s" aria-label="%4$s">%5$s<span>%6$s</span></a></div>',
			$wrapper,
			esc_url( self::link( $msg ) ),
			esc_attr( empty( $attrs['message'] ) ? 'follow' : 'fixed' ),
			/* translators: %s: button text */
			esc_attr( sprintf( __( '%s (opens WhatsApp)', 'journeyline' ), $label ) ),
			self::icon(), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG.
			esc_html( $label )
		);
	}

	/**
	 * A WhatsApp link beside each departure.
	 *
	 * @param int   $dep    Departure.
	 * @param int   $trip   Trip.
	 * @param array $status Status.
	 */
	public static function departure_link( $dep, $trip, $status ) {
		if ( ! self::get( 'departures' ) || ! self::get( 'number' ) ) {
			return;
		}
		$which = 'departure';
		printf(
			'<a class="jlm-dep" href="%1$s" target="_blank" rel="noopener" data-jlm="departure" aria-label="%2$s">%3$s<span>%4$s</span></a>',
			esc_url( self::link( self::message( $which, $trip, $dep ) ) ),
			/* translators: 1: trip, 2: date */
			esc_attr( sprintf( __( 'WhatsApp us about %1$s, %2$s (opens WhatsApp)', 'journeyline' ), wp_specialchars_decode( get_the_title( $trip ), ENT_QUOTES ), self::date( $dep ) ) ),
			self::icon(), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG.
			esc_html__( 'WhatsApp', 'journeyline' )
		);
	}

	/**
	 * Settings screen under Trips.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Messaging', 'journeyline' ), __( 'Messaging', 'journeyline' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register_setting() {
		register_setting( self::PAGE, self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) );
	}

	/**
	 * Clean the settings.
	 *
	 * @param mixed $in Raw.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in     = is_array( $in ) ? $in : array();
		$def    = self::defaults();
		$raw    = str_replace( '(0)', '', (string) ( $in['number'] ?? '' ) );
		$digits = (string) preg_replace( '/\D+/', '', $raw );
		$intl   = 0 === strpos( ltrim( $raw ), '+' ) || 0 === strpos( $digits, '00' );
		$digits = (string) preg_replace( '/^00/', '', $digits );
		if ( '' !== $digits && ( ! $intl && 0 === strpos( $digits, '0' ) || strlen( $digits ) < 8 || strlen( $digits ) > 15 ) ) {
			add_settings_error( self::OPTION, 'number', __( 'That WhatsApp number does not look complete. Use the full international number, starting with the country code, for example +92 300 1234567.', 'journeyline' ) );
			$digits = (string) self::get( 'number' );
		}
		$out = array( 'number' => $digits );
		foreach ( array( 'label', 'msg_general', 'msg_trip', 'msg_departure' ) as $k ) {
			$v         = sanitize_text_field( (string) ( $in[ $k ] ?? '' ) );
			$out[ $k ] = '' !== $v ? $v : $def[ $k ];
		}
		$out['float']      = empty( $in['float'] ) ? 0 : 1;
		$out['departures'] = empty( $in['departures'] ) ? 0 : 1;
		$out['side']       = ( $in['side'] ?? '' ) === 'left' ? 'left' : 'right';
		$out['hide_on']    = sanitize_text_field( (string) ( $in['hide_on'] ?? '' ) );
		return $out;
	}

	/**
	 * Draw the settings screen.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o    = self::OPTION;
		$v    = function ( $k ) {
			return (string) self::get( $k );
		};
		$text = function ( $k, $label, $hint = '', $type = 'text', $extra = '' ) use ( $o, $v ) {
			printf( '<tr><th scope="row"><label for="jlm-%1$s">%2$s</label></th><td><input type="%3$s" id="jlm-%1$s" name="%4$s[%1$s]" value="%5$s" class="large-text"%6$s>%7$s</td></tr>', esc_attr( $k ), esc_html( $label ), esc_attr( $type ), esc_attr( $o ), esc_attr( $v( $k ) ), $extra, $hint ? '<p class="description">' . esc_html( $hint ) . '</p>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- $extra is fixed markup.
		};
		$box  = function ( $k, $label ) use ( $o, $v ) {
			printf( '<label><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s> %4$s</label><br>', esc_attr( $o ), esc_attr( $k ), checked( $v( $k ), '1', false ), esc_html( $label ) );
		};
		echo '<div class="wrap"><h1>' . esc_html__( 'Messaging', 'journeyline' ) . '</h1>';
		settings_errors( self::OPTION );
		echo '<p>' . esc_html__( 'Visitors tap the button and WhatsApp opens with a message already written, naming the trip and date they were looking at. They can change it before sending.', 'journeyline' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<table class="form-table" role="presentation">';
		$text( 'number', __( 'WhatsApp number', 'journeyline' ), __( 'Your full international number, starting with the country code, for example +92 300 1234567. Nothing shows on the site until this is filled in.', 'journeyline' ), 'tel', ' autocomplete="off"' );
		$text( 'label', __( 'Button text', 'journeyline' ) );
		$text( 'msg_general', __( 'Message on other pages', 'journeyline' ), __( 'You can use {page} for the page name and {site} for your site name.', 'journeyline' ) );
		$text( 'msg_trip', __( 'Message on trip pages', 'journeyline' ), __( '{trip} becomes the trip name.', 'journeyline' ) );
		$text( 'msg_departure', __( 'Message about a date', 'journeyline' ), __( '{trip} becomes the trip name and {date} the start date. Used beside each departure, and on trip pages once a date is chosen in the enquiry form.', 'journeyline' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Where it shows', 'journeyline' ) . '</th><td>';
		$box( 'float', __( 'A floating button in the corner of every page', 'journeyline' ) );
		$box( 'departures', __( 'A WhatsApp link beside every departure', 'journeyline' ) );
		echo '<p><label for="jlm-side">' . esc_html__( 'Floating button side', 'journeyline' ) . '</label> <select id="jlm-side" name="' . esc_attr( $o ) . '[side]"><option value="right"' . selected( $v( 'side' ), 'right', false ) . '>' . esc_html__( 'Right', 'journeyline' ) . '</option><option value="left"' . selected( $v( 'side' ), 'left', false ) . '>' . esc_html__( 'Left', 'journeyline' ) . '</option></select></p></td></tr>';
		$text( 'hide_on', __( 'Hide the floating button on', 'journeyline' ), __( 'Page web names or ID numbers, separated by commas, for example contact, design-your-journey.', 'journeyline' ) );
		echo '</table>';
		submit_button();
		echo '</form>';
		$link = self::link( self::message( 'general' ) );
		if ( $link ) {
			echo '<p>' . esc_html__( 'Try it:', 'journeyline' ) . ' <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'open the chat link', 'journeyline' ) . '</a></p>';
		}
		echo '</div>';
	}
}
