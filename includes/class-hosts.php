<?php
/**
 * Hosts and guides: a profile for each person (photo, role, languages, their story), chosen on
 * each trip and shown with the "Your hosts" block. Profiles have their own pages, so search
 * engines and AI tools can see the real people behind a trip.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Hosts.
 */
final class Hosts {

	const TYPE  = 'jrnl_host';
	const NONCE = 'journeyline_host_nonce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Content_Types::TRIP, array( __CLASS__, 'trip_box' ) );
		add_action( 'save_post_' . Content_Types::TRIP, array( __CLASS__, 'save_trip' ), 10, 2 );
	}

	/**
	 * The host type, under Trips.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Hosts and guides', 'journeyline' ),
					'singular_name' => __( 'Host or guide', 'journeyline' ),
					'add_new_item'  => __( 'Add a host or guide', 'journeyline' ),
					'edit_item'     => __( 'Edit host or guide', 'journeyline' ),
					'all_items'     => __( 'Hosts and guides', 'journeyline' ),
					'not_found'     => __( 'No hosts or guides yet.', 'journeyline' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'show_in_menu' => 'edit.php?post_type=' . Content_Types::TRIP,
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
				'has_archive'  => false,
				'rewrite'      => array(
					/**
					 * The web address part before each host's page.
					 *
					 * @param string $slug Default "hosts".
					 */
					'slug'       => (string) apply_filters( 'journeyline_host_slug', 'hosts' ),
					'with_front' => false,
				),
				'template'     => array(
					array( 'core/paragraph', array( 'placeholder' => __( 'Who they are, where they are from, what they love sharing with guests.', 'journeyline' ) ) ),
				),
			)
		);
		foreach ( array( 'jrnl_role', 'jrnl_languages' ) as $key ) {
			register_post_meta( self::TYPE, $key, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => static fn() => current_user_can( 'edit_posts' ) ) );
		}
		register_post_meta(
			Content_Types::TRIP,
			'jrnl_hosts',
			array(
				'type'          => 'array',
				'single'        => true,
				'show_in_rest'  => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ),
				'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Role and languages on each profile.
	 */
	public static function box() {
		add_meta_box( 'journeyline-host', __( 'About them', 'journeyline' ), array( __CLASS__, 'render' ), self::TYPE, 'side', 'high' );
	}

	/**
	 * Draw the profile box.
	 *
	 * @param \WP_Post $post Host.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'journeyline_host', self::NONCE );
		foreach ( array( 'jrnl_role' => array( __( 'Role', 'journeyline' ), __( 'For example: Guide in Hunza, or Your host in Skardu.', 'journeyline' ) ), 'jrnl_languages' => array( __( 'Languages', 'journeyline' ), __( 'For example: English, Urdu, Wakhi.', 'journeyline' ) ) ) as $key => $f ) {
			echo '<p><label for="' . esc_attr( $key ) . '"><b>' . esc_html( $f[0] ) . '</b></label><input type="text" class="widefat" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) get_post_meta( $post->ID, $key, true ) ) . '"><small>' . esc_html( $f[1] ) . '</small></p>';
		}
		echo '<p class="description">' . esc_html__( 'Add their photo as the featured image, and a short line about them as the excerpt: it shows on trip pages.', 'journeyline' ) . '</p>';
	}

	/**
	 * Save the profile box.
	 *
	 * @param int      $id   Host.
	 * @param \WP_Post $post Host.
	 */
	public static function save( $id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), 'journeyline_host' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		foreach ( array( 'jrnl_role', 'jrnl_languages' ) as $key ) {
			update_post_meta( $id, $key, isset( $_POST[ $key ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ), 0, 200 ) : '' );
		}
	}

	/**
	 * All published hosts, by name.
	 *
	 * @return int[]
	 */
	public static function all() {
		return get_posts( array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' ) );
	}

	/**
	 * The hosts chosen for a trip, published only, in the order chosen.
	 *
	 * @param int $trip Trip.
	 * @return int[]
	 */
	public static function for_trip( $trip ) {
		$ids = array_filter( array_map( 'absint', (array) get_post_meta( (int) $trip, 'jrnl_hosts', true ) ) );
		if ( ! $ids ) { // A translation without its own choice uses the main language's.
			$ids = array_filter( array_map( 'absint', (array) get_post_meta( (int) I18n::original( $trip ), 'jrnl_hosts', true ) ) );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) I18n::here( $id, self::TYPE );
			if ( $id && 'publish' === get_post_status( $id ) && ! Access::locked( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Choose a trip's hosts.
	 */
	public static function trip_box() {
		add_meta_box( 'journeyline-trip-hosts', __( 'Hosts and guides', 'journeyline' ), array( __CLASS__, 'render_trip' ), Content_Types::TRIP, 'side', 'default' );
	}

	/**
	 * Draw the trip's host choices.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render_trip( $post ) {
		wp_nonce_field( 'journeyline_trip_hosts', 'journeyline_trip_hosts_nonce' );
		$all = self::all();
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'No hosts or guides yet.', 'journeyline' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::TYPE ) ) . '">' . esc_html__( 'Add the first one', 'journeyline' ) . '</a></p>';
			return;
		}
		$chosen = array_map( 'absint', (array) get_post_meta( $post->ID, 'jrnl_hosts', true ) );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Hosts and guides on this trip', 'journeyline' ) . '</legend>';
		foreach ( $all as $id ) {
			echo '<label class="jl-check"><input type="checkbox" name="jrnl_hosts[]" value="' . esc_attr( (string) $id ) . '"' . checked( in_array( $id, $chosen, true ), true, false ) . '> ' . esc_html( get_the_title( $id ) ) . '</label>';
		}
		echo '</fieldset>';
	}

	/**
	 * Save the trip's host choices.
	 *
	 * @param int      $id   Trip.
	 * @param \WP_Post $post Trip.
	 */
	public static function save_trip( $id, $post ) {
		if ( ! isset( $_POST['journeyline_trip_hosts_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['journeyline_trip_hosts_nonce'] ) ), 'journeyline_trip_hosts' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$ids = isset( $_POST['jrnl_hosts'] ) && is_array( $_POST['jrnl_hosts'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['jrnl_hosts'] ) ) ) ) : array();
		update_post_meta( $id, 'jrnl_hosts', array_values( array_filter( $ids, static fn( $h ) => self::TYPE === get_post_type( $h ) ) ) );
	}
}
