<?php
/**
 * Departures in WordPress's REST API: only those a visitor could see on the site.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Leaves out dates of trips that are unpublished, private or password-protected.
 */
final class Departures_REST extends \WP_REST_Posts_Controller {

	/**
	 * Whether this visitor may read a departure. WordPress leaves the others out of lists, and
	 * refuses them one by one.
	 *
	 * @param \WP_Post $post Departure.
	 * @return bool
	 */
	public function check_read_permission( $post ) {
		return parent::check_read_permission( $post ) && ( current_user_can( 'edit_post', $post->ID ) || Access::can_see_date( $post->ID ) );
	}
}
