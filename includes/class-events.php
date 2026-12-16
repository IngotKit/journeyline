<?php
/**
 * Visitor events: tells the analytics tool the site already uses (if any) when a visitor sends an
 * enquiry, taps WhatsApp, searches trips or downloads an itinerary. Off until the site's owner ticks
 * Visitor events in the settings; until then no script is loaded. Adds no tracking of its own.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Events.
 */
final class Events {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'trip_name' ) );
	}

	/**
	 * The small script, on every page (the WhatsApp button can be on any page).
	 */
	public static function assets() {
		if ( ! Settings::get( 'share_events' ) ) {
			return;
		}
		wp_enqueue_script( 'journeyline-events', URL . 'assets/events.js', array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	/**
	 * On trip pages, the trip's name for the events.
	 */
	public static function trip_name() {
		if ( Settings::get( 'share_events' ) && is_singular( Content_Types::TRIP ) ) {
			echo '<span hidden data-jl-trip-name="' . esc_attr( Seo::plain( get_the_title() ) ) . '"></span>';
		}
	}
}
