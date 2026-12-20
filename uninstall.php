<?php
/**
 * Runs when Journeyline is deleted (not when it is switched off). Nothing is removed unless
 * "Delete all Journeyline data when the plugin is deleted" is ticked in Journeyline, then Settings.
 * Then trips, departures, enquiries, destinations, trip styles, settings and add-ons' records go.
 * Photos in the media library stay.
 *
 * @package Journeyline
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! function_exists( 'journeyline_uninstall_site' ) ) {
	/**
	 * Remove Journeyline's data from the current site, if its owner asked for that.
	 */
	function journeyline_uninstall_site() {
		global $wpdb;
		$settings = get_option( 'journeyline_settings' );
		if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
			return;
		}
		// Journeyline's own records, and its add-ons': reviews, saved costings and bookings.
		$types = array( 'jrnl_trip', 'jrnl_departure', 'jrnl_enquiry', 'jrnl_review', 'jrnl_costing', 'jrnl_booking', 'jrnl_host', 'jrnl_experience', 'jrnl_place', 'jrnl_alert', 'jrnl_subscriber', 'jrnl_terms_copy' );
		foreach ( $types as $type ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall; post types aren't registered now.
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		}
		// Destinations and trip styles (the taxonomies aren't registered while uninstalling, so by hand).
		foreach ( array( 'jrnl_destination', 'jrnl_style' ) as $tax ) {
			$terms = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, tt.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s", $tax ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
			foreach ( $terms as $t ) {
				$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $t->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $t->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $t->term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				$shared = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", (int) $t->term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				if ( ! $shared ) {
					$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $t->term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				}
			}
		}
		// The Trip manager role; people who had it stay as users, with no role, for an administrator to choose another.
		remove_role( 'journeyline_trip_manager' );
		// Settings, from Journeyline and its add-ons.
		foreach ( array( 'journeyline_settings', 'journeyline_saved_replies', 'journeyline_alert_queue', 'journeyline_calendar_key', 'journeyline_version', 'journeyline_flush_rewrite', 'journeyline_github_token', 'journeyline_last_conversion', 'journeyline_mail_failed', 'journeyline_rates', 'journeyline_designer', 'journeyline_messaging', 'journeyline_costing', 'jlc_rates', 'journeyline_costing_rates', 'journeyline_bookings', 'journeyline_bookings_bank', 'journeyline_bookings_link', 'journeyline_bookings_woocommerce', 'journeyline_bookings_stripe', 'journeyline_bookings_paypal' ) as $option ) {
			delete_option( $option );
		}
		// Short-lived data: spam limits, email copy limits, test email results, release checks.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_jl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_jl\\_%' OR option_name LIKE '\\_transient\\_journeyline\\_%' OR option_name LIKE '\\_transient\\_timeout\\_journeyline\\_%' OR option_name LIKE '\\_site\\_transient\\_jl\\_%' OR option_name LIKE '\\_site\\_transient\\_timeout\\_jl\\_%' OR option_name LIKE '\\_transient\\_jlb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_jlb\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
		flush_rewrite_rules();
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $journeyline_site ) {
		switch_to_blog( (int) $journeyline_site );
		journeyline_uninstall_site();
		restore_current_blog();
	}
} else {
	journeyline_uninstall_site();
}
