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
	 * Load every part and hook it up. Runs once, when the plugin file loads.
	 */
	public static function boot() {
		foreach ( array( 'currencies', 'rates', 'i18n', 'settings', 'brand', 'menu', 'overview', 'email', 'content-types', 'fields', 'departures', 'trip-editor', 'enquiries', 'privacy', 'blocks', 'search', 'sample', 'builders', 'schema', 'term-images', 'term-pages', 'messaging', 'inbox', 'replies', 'holds', 'alerts', 'newsletter', 'feeds', 'hosts', 'seo', 'seo-plugins', 'events', 'reports', 'import-sources', 'import' ) as $part ) {
			require_once DIR . 'includes/class-' . $part . '.php';
		}
		add_action( 'init', array( __CLASS__, 'upgrade' ), 0 );
		Settings::init();
		Brand::init();
		Menu::init();
		Overview::init();
		Content_Types::init();
		Fields::init();
		Departures::init();
		Trip_Editor::init();
		Enquiries::init();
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
			\IngotKit\Updater::register( FILE, 'cosmicmarkhor/journeyline', VERSION );
		}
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
		flush_rewrite_rules();
	}
}
