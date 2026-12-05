<?php
/**
 * Privacy: guests' enquiries in WordPress's "Export personal data" and "Erase personal data" tools
 * (Tools menu), and a suggested paragraph for the site's privacy policy (Settings > Privacy).
 * Add-ons that keep guests' details use the same helpers for their own records.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data tools.
 */
final class Privacy {

	const PER_PAGE = 50;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Register the enquiries exporter.
	 *
	 * @param array $list Exporters.
	 * @return array
	 */
	public static function exporters( $list ) {
		$list['journeyline-enquiries'] = array(
			'exporter_friendly_name' => __( 'Journeyline enquiries', 'journeyline' ),
			'callback'               => array( __CLASS__, 'export_enquiries' ),
		);
		return $list;
	}

	/**
	 * Register the enquiries eraser.
	 *
	 * @param array $list Erasers.
	 * @return array
	 */
	public static function erasers( $list ) {
		$list['journeyline-enquiries'] = array(
			'eraser_friendly_name' => __( 'Journeyline enquiries', 'journeyline' ),
			'callback'             => array( __CLASS__, 'erase_enquiries' ),
		);
		return $list;
	}

	/**
	 * Records of one type that belong to an email address, one page at a time.
	 * Add-ons call this for their own records.
	 *
	 * @param string   $type     Post type.
	 * @param string   $meta_key Meta key holding the email address on its own.
	 * @param string   $email    Email address.
	 * @param int      $page     Page, from 1.
	 * @param callable $extra    Optional: more IDs to consider (for records that keep the address elsewhere).
	 * @return int[]
	 */
	public static function find( $type, $meta_key, $email, $page = 1, $extra = null ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! is_email( $email ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => $meta_key, 'value' => $email, 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only when a privacy request runs.
			)
		);
		// LIKE ignores capitals; keep only exact matches (an address typed as Anna@Example.com is the same person).
		$ids = array_filter(
			$ids,
			function ( $id ) use ( $meta_key, $email ) {
				return strtolower( trim( (string) get_post_meta( $id, $meta_key, true ) ) ) === $email;
			}
		);
		if ( is_callable( $extra ) ) {
			$ids = array_merge( $ids, (array) call_user_func( $extra, $email ) );
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		return array_slice( $ids, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
	}

	/**
	 * Enquiries sent before 0.10.0 keep the address only inside their saved fields.
	 *
	 * @param string $email Lower-case address.
	 * @return int[]
	 */
	public static function older_enquiries( $email ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $email ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = 'jrnl_data' AND LOWER(m.meta_value) LIKE %s", Enquiries::TYPE, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- only when a privacy request runs.
		return array_filter(
			array_map( 'intval', $ids ),
			function ( $id ) use ( $email ) {
				$data = (array) get_post_meta( $id, 'jrnl_data', true );
				return strtolower( (string) ( $data['email'] ?? '' ) ) === $email;
			}
		);
	}

	/**
	 * Export: every enquiry sent with this address.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export_enquiries( $email, $page = 1 ) {
		$ids   = self::find( Enquiries::TYPE, 'jrnl_email', $email, $page, array( __CLASS__, 'older_enquiries' ) );
		$items = array();
		foreach ( $ids as $id ) {
			$data  = (array) get_post_meta( $id, 'jrnl_data', true );
			$extra = (array) get_post_meta( $id, 'jrnl_details', true );
			$rows  = array(
				array( 'name' => __( 'Sent', 'journeyline' ), 'value' => get_the_date( 'j F Y, H:i', $id ) ),
			);
			foreach ( Enquiries::fields() as $k => $f ) {
				if ( isset( $data[ $k ] ) && '' !== (string) $data[ $k ] ) {
					$v      = in_array( $k, array( 'trip', 'departure' ), true ) ? get_the_title( (int) $data[ $k ] ) : $data[ $k ];
					$rows[] = array( 'name' => $f[0], 'value' => (string) $v );
				}
			}
			foreach ( $extra as $label => $value ) {
				$rows[] = array( 'name' => (string) $label, 'value' => (string) $value );
			}
			$src = (array) get_post_meta( $id, 'jrnl_source', true );
			if ( $src ) {
				$rows[] = array( 'name' => __( 'Came from', 'journeyline' ), 'value' => Inbox::source_label( $src ) );
			}
			foreach ( array_filter( (array) get_post_meta( $id, 'jrnl_notes', true ), 'is_array' ) as $n ) {
				$rows[] = array( 'name' => __( 'Note', 'journeyline' ), 'value' => wp_date( 'j F Y, H:i', (int) ( $n['time'] ?? 0 ) ) . ': ' . (string) ( $n['text'] ?? '' ) );
			}
			foreach ( array_filter( (array) get_post_meta( $id, 'jrnl_replies', true ), 'is_array' ) as $r ) {
				$rows[] = array( 'name' => __( 'Our reply', 'journeyline' ), 'value' => wp_date( 'j F Y, H:i', (int) ( $r['time'] ?? 0 ) ) . ': ' . (string) ( $r['subject'] ?? '' ) . "\n" . (string) ( $r['text'] ?? '' ) );
			}
			$page_url = (string) get_post_meta( $id, 'jrnl_page', true );
			if ( $page_url ) {
				$rows[] = array( 'name' => __( 'Sent from', 'journeyline' ), 'value' => $page_url );
			}
			$items[] = array(
				'group_id'    => 'journeyline-enquiries',
				'group_label' => __( 'Enquiries', 'journeyline' ),
				'item_id'     => 'enquiry-' . $id,
				'data'        => $rows,
			);
		}
		return array( 'data' => $items, 'done' => count( $ids ) < self::PER_PAGE );
	}

	/**
	 * Erase: delete every enquiry sent with this address.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page (always the first, since each pass deletes what it found).
	 * @return array
	 */
	public static function erase_enquiries( $email, $page = 1 ) {
		$ids     = self::find( Enquiries::TYPE, 'jrnl_email', $email, 1, array( __CLASS__, 'older_enquiries' ) );
		$removed = false;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * A suggested paragraph for the site's privacy policy (Settings > Privacy > Policy guide).
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Journeyline suggests the text below. Change it to match how you work, for example how long you keep enquiries.', 'journeyline' ) . '</p>';
		$text .= '<h3>' . esc_html__( 'Enquiries', 'journeyline' ) . '</h3>';
		$text .= '<p>' . esc_html__( 'When you send us an enquiry, we keep what you write in the form (your name, email address and any other details you give) so we can reply and plan your trip. It is stored privately on this website and emailed to our team.', 'journeyline' ) . ( Settings::get( 'guest_copy' ) ? ' ' . esc_html__( 'We also email you a copy of what you sent.', 'journeyline' ) : '' ) . ' ' . esc_html__( 'We keep enquiries until you ask us to delete them, or until we no longer need them.', 'journeyline' ) . '</p>';
		$text .= '<h3>' . esc_html__( 'Maps', 'journeyline' ) . '</h3>';
		$text .= '<p>' . esc_html__( 'Some trip pages offer an interactive map from Google Maps or OpenStreetMap. It only loads when you press "Show the map"; that service then receives your visit, under its own privacy policy.', 'journeyline' ) . '</p>';
		/**
		 * Change Journeyline's suggested privacy policy text. Add-ons add their own paragraphs.
		 *
		 * @param string $text HTML.
		 */
		$text  = (string) apply_filters( 'journeyline_privacy_policy', $text );
		$text .= '<h3>' . esc_html__( 'Your rights', 'journeyline' ) . '</h3>';
		$text .= '<p>' . esc_html__( 'You can ask for a copy of the details we hold about you, or for them to be deleted, by contacting us.', 'journeyline' ) . '</p>';
		wp_add_privacy_policy_content( 'Journeyline', wp_kses_post( $text ) );
	}
}
