<?php
/**
 * Plugin bootstrap: loads the parts and wires their hooks.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Starts Journeyline.
 */
final class Plugin {

	/**
	 * The permission for the team's private records and screens: enquiries, bookings, subscribers,
	 * reports and the add-ons' own (costings, proposals, vouchers...). Anyone who can edit other
	 * people's posts (Editors and Administrators) has it; a site can give it to another role with
	 * a role editor. Contributors and Authors don't, so they can't see guests' details.
	 */
	const CAP = 'journeyline_manage';

	/**
	 * The ready-made role for people who run trips (see add_role()).
	 */
	const ROLE = 'journeyline_trip_manager';

	/**
	 * Give CAP to everyone who can edit other people's posts.
	 *
	 * @param array $allcaps The user's capabilities.
	 * @return array
	 */
	public static function grant( $allcaps ) {
		if ( ! empty( $allcaps['edit_others_posts'] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * The capabilities for a private team post type: every one of them needs CAP, and nobody makes
	 * one from the "Add new" screen unless $create is true.
	 *
	 * @param bool $create Whether the team adds these by hand.
	 * @return array
	 */
	public static function staff_caps( $create = false ) {
		$caps = array();
		foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' ) as $cap ) {
			$caps[ $cap ] = self::CAP;
		}
		$caps['create_posts'] = $create ? self::CAP : 'do_not_allow';
		return $caps;
	}

	/**
	 * Load every part and hook it up. Runs once, when the plugin file loads.
	 */
	public static function boot() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ) );
		foreach ( array( 'currencies', 'rates', 'i18n', 'settings', 'phone', 'brand', 'menu', 'overview', 'email', 'content-types', 'fields', 'departures', 'access', 'repeat', 'trip-editor', 'trip-history', 'enquiries', 'add-enquiry', 'privacy', 'blocks', 'search', 'sample', 'builders', 'schema', 'term-images', 'term-pages', 'messaging', 'inbox', 'replies', 'holds', 'alerts', 'newsletter', 'feeds', 'hosts', 'experiences', 'places', 'more-details', 'seo', 'seo-plugins', 'events', 'reports', 'import-sources', 'import', 'price-sheet' ) as $part ) {
			require_once DIR . 'includes/class-' . $part . '.php';
		}
		add_action( 'plugins_loaded', array( __CLASS__, 'bookings' ), 1 );
		add_action( 'init', array( __CLASS__, 'upgrade' ), 0 );
		Settings::init();
		Brand::init();
		Menu::init();
		Overview::init();
		Content_Types::init();
		Fields::init();
		Departures::init();
		Access::init();
		Repeat::init();
		Trip_Editor::init();
		Enquiries::init();
		Add_Enquiry::init();
		Privacy::init();
		Sample::init();
		Blocks::init();
		Builders::init();
		Schema::init();
		Term_Images::init();
		Term_Pages::init();
		Newsletter::init();
		Messaging::init();
		Inbox::init();
		Replies::init();
		Holds::init();
		Alerts::init();
		Feeds::init();
		Hosts::init();
		Experiences::init();
		Places::init();
		More_Details::init();
		Trip_History::init();
		Price_Sheet::init();
		Seo::init();
		Seo_Plugins::init();
		Events::init();
		Reports::init();
		Import::init();
		// The GitHub copy updates from GitHub releases; the WordPress.org copy leaves this file out.
		if ( is_readable( DIR . 'includes/ingotkit-updater.php' ) ) {
			require_once DIR . 'includes/ingotkit-updater.php';
			if ( ! class_exists( __NAMESPACE__ . '\\Updater' ) ) {
				class_alias( 'IngotKit\\Updater', __NAMESPACE__ . '\\Updater' ); // Add-ons from before 0.10.0 call it by this name.
			}
			\IngotKit\Updater::register( FILE, 'IngotKit/journeyline', VERSION );
		}
	}

	/**
	 * Bookings: guests reserve seats and pay a deposit or in full, by bank transfer, Stripe or
	 * PayPal. Loaded once every plugin is in, because an older Journeyline Bookings add-on (before
	 * 0.6.0) carries its own copy: while that one is switched on, it keeps doing the bookings.
	 */
	public static function bookings() {
		// Without its licence the old add-on does nothing, so Journeyline takes the bookings then.
		$old = defined( 'Journeyline\\Bookings\\VERSION' ) && version_compare( (string) constant( 'Journeyline\\Bookings\\VERSION' ), '0.6.0', '<' )
			&& ( ! class_exists( 'IngotKit\\Licence' ) || \IngotKit\Licence::ready( 'journeyline-bookings' ) );
		if ( $old ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-warning"><p>' . esc_html__( 'Journeyline now takes bookings itself. Please update Journeyline Bookings to 0.6.0 or newer: until then, the add-on keeps doing the bookings as before.', 'journeyline' ) . '</p></div>';
					}
				}
			);
			return;
		}
		foreach ( array( 'bookings', 'pricing', 'terms', 'connectors', 'emails', 'form', 'admin', 'setup' ) as $part ) {
			require_once DIR . 'includes/bookings/class-' . $part . '.php';
		}
		foreach ( array( 'bank', 'stripe', 'paypal' ) as $connector ) {
			require_once DIR . 'includes/bookings/connectors/class-' . $connector . '.php';
		}
		Bookings\Bookings::init();
		Bookings\Connectors::init();
		Bookings\Emails::init();
		Bookings\Form::init();
		Bookings\Terms::init();
		Bookings\Admin::init();
		Bookings\Setup::init();
	}

	/**
	 * The "Trip manager" role, for someone who runs trips, dates, enquiries and bookings but doesn't
	 * look after the website: no pages, comments, settings, plugins or users. WordPress counts trips
	 * as posts, so they can write blog posts too. A role that is already there is left as it is, so
	 * a site's own changes to it stay.
	 */
	public static function add_role() {
		$caps = array( 'read', 'upload_files', 'manage_categories', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts', self::CAP );
		add_role( self::ROLE, __( 'Trip manager', 'journeyline' ), array_fill_keys( $caps, true ) );
	}

	/**
	 * Load the small script for confirm, print and copy buttons (assets/actions.js).
	 */
	public static function actions_script() {
		wp_enqueue_script( 'journeyline-actions', URL . 'assets/actions.js', array(), VERSION, true );
	}

	/**
	 * A Copy button for a field or element on the page, or for a piece of text. It says "Copied"
	 * for a moment, and tells screen readers too.
	 *
	 * @param string $target The field's or element's id, or the text itself when $is_text is true.
	 * @param string $what   What is copied, for screen readers (for example "calendar link").
	 * @param bool   $is_text Whether $target is the text to copy.
	 * @return string HTML.
	 */
	public static function copy_button( $target, $what = '', $is_text = false ) {
		self::actions_script();
		$attr = $is_text ? 'data-jl-copy-text="' . esc_attr( $target ) . '"' : 'data-jl-copy="' . esc_attr( $target ) . '"';
		$sr   = '' !== $what ? '<span class="screen-reader-text"> ' . esc_html( $what ) . '</span>' : '';
		return '<button type="button" class="button jl-copy" ' . $attr . ' data-jl-done="' . esc_attr__( 'Copied', 'journeyline' ) . '" data-jl-fail="' . esc_attr__( 'Press Ctrl+C or Cmd+C to copy', 'journeyline' ) . '">' . esc_html__( 'Copy', 'journeyline' ) . $sr . '</button><span class="screen-reader-text" aria-live="polite" data-jl-copy-status></span>';
	}

	/**
	 * Once per new version: keep existing sites working as they did.
	 */
	public static function upgrade() {
		$was = (string) get_option( 'journeyline_version', '' );
		if ( VERSION === $was ) {
			return;
		}
		if ( '' === $was ) {
			// Before 0.10.0 trip styles always lived at /ways-to-travel/. Sites that already have
			// Journeyline keep that address; brand-new sites get /trip-styles/.
			global $wpdb;
			$settings = get_option( Settings::OPTION );
			$has_trip = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", Content_Types::TRIP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs once.
			if ( ( is_array( $settings ) || $has_trip ) && ( ! is_array( $settings ) || empty( $settings['style_slug'] ) ) ) {
				$settings               = is_array( $settings ) ? $settings : array();
				$settings['style_slug'] = 'ways-to-travel';
				update_option( Settings::OPTION, $settings );
			}
		}
		self::add_role();
		update_option( 'journeyline_version', VERSION );
		update_option( 'journeyline_flush_rewrite', 1 );
	}

	/**
	 * On activation: register content types, then refresh permalinks so trip pages work at once.
	 */
	public static function activate() {
		require_once DIR . 'includes/class-settings.php';
		require_once DIR . 'includes/class-content-types.php';
		Content_Types::register();
		flush_rewrite_rules();
	}

	/**
	 * On deactivation: tidy permalinks. Content and settings stay until the plugin is deleted.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'journeyline_weekly_summary' );
		wp_clear_scheduled_hook( 'journeyline_follow_up_reminders' );
		wp_clear_scheduled_hook( 'journeyline_send_date_alerts' );
		if ( ! defined( 'Journeyline\\Bookings\\VERSION' ) ) {
			wp_clear_scheduled_hook( 'journeyline_bookings_daily' );
		}
		flush_rewrite_rules();
	}
}
