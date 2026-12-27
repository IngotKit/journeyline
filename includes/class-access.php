<?php
/**
 * Who may see a trip or a date: one place for every public part of the plugin to ask.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps unpublished, private and password-protected trips and dates out of everything visitors get.
 */
final class Access {

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( Content_Types::TRIP, Hosts::TYPE ) as $type ) {
			add_filter( 'rest_prepare_' . $type, array( __CLASS__, 'rest_fields' ), 10, 3 );
		}
	}

	/**
	 * Whether a post still needs its password from this visitor. The team's own screens and the
	 * editor's previews don't ask people who can edit the post.
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	public static function locked( $id ) {
		$post = $id ? get_post( (int) $id ) : null;
		if ( ! $post || ! post_password_required( $post ) ) {
			return false;
		}
		return ! ( ( is_admin() || wp_is_serving_rest_request() ) && current_user_can( 'edit_post', $post->ID ) );
	}

	/**
	 * Whether this visitor may see a trip or host: it is on the site (or they may read it as it
	 * is), and any password has been given.
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	public static function can_see( $id ) {
		$post = $id ? get_post( (int) $id ) : null;
		if ( ! $post ) {
			return false;
		}
		return ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) ) && ! self::locked( $post->ID );
	}

	/**
	 * Whether this visitor may see a departure: it is published, any password of its own has been
	 * given, and they may see its trip.
	 *
	 * @param int $dep Departure.
	 * @return bool
	 */
	public static function can_see_date( $dep ) {
		$dep = (int) $dep;
		return $dep && Content_Types::DEPARTURE === get_post_type( $dep ) && 'publish' === get_post_status( $dep ) && ! self::locked( $dep )
			&& self::can_see( (int) get_post_meta( $dep, 'jrnl_trip_id', true ) );
	}

	/**
	 * Whether a departure can be priced and booked by guests: as can_see_date(), and its trip is
	 * published for everyone, whoever is asking.
	 *
	 * @param int $dep Departure.
	 * @return bool
	 */
	public static function on_sale( $dep ) {
		return self::can_see_date( $dep ) && is_post_publicly_viewable( (int) get_post_meta( (int) $dep, 'jrnl_trip_id', true ) );
	}

	/**
	 * WordPress's REST API hides the text of a password-protected post, but not its fields: hide
	 * Journeyline's too, until the password is given.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Trip or host.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_fields( $response, $post, $request ) {
		if ( '' === (string) $post->post_password || current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}
		$given = $request['password'];
		if ( is_string( $given ) && hash_equals( (string) $post->post_password, $given ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['meta'] ) ) {
			$data['meta'] = array();
			$response->set_data( $data );
		}
		return $response;
	}
}
