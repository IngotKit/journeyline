<?php
/**
 * New-dates alerts: "Tell me when new dates are published", for one trip, a destination, or any
 * trip. When departures are published, everyone who asked gets one email listing the new dates
 * (sent a few minutes later, so adding several dates at once sends one email, not several).
 * Every email has a link to stop the alerts.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Alerts.
 */
final class Alerts {

	const TYPE  = 'jrnl_alert';
	const QUEUE = 'journeyline_alert_queue';
	const EVENT = 'journeyline_send_date_alerts';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'published' ), 10, 3 );
		add_action( self::EVENT, array( __CLASS__, 'send' ) );
		add_action( 'template_redirect', array( __CLASS__, 'stop' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * The private list of people waiting for dates.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Date alerts', 'journeyline' ),
					'singular_name' => __( 'Date alert', 'journeyline' ),
					'all_items'     => __( 'Date alerts', 'journeyline' ),
					'not_found'     => __( 'Nobody has asked for date alerts yet.', 'journeyline' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=' . Content_Types::TRIP,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => \Journeyline\Plugin::staff_caps(), // Team only: needs journeyline_manage.
				'map_meta_cap'    => true,
				'rewrite'         => false,
			)
		);
	}

	/**
	 * The form posts here.
	 */
	public static function routes() {
		register_rest_route(
			Enquiries::ROUTE,
			'/alert',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * What an alert is for: [trip ID, destination term ID]. Both 0 means any new dates.
	 *
	 * @param int $id Alert.
	 * @return int[]
	 */
	private static function target( $id ) {
		return array( (int) get_post_meta( $id, 'jrnl_alert_trip', true ), (int) get_post_meta( $id, 'jrnl_alert_dest', true ) );
	}

	/**
	 * The name of what an alert is for.
	 *
	 * @param int $trip Trip.
	 * @param int $dest Destination term.
	 * @return string
	 */
	public static function label( $trip, $dest ) {
		if ( $trip ) {
			return Seo::plain( get_post_field( 'post_title', $trip ) );
		}
		if ( $dest ) {
			$t = get_term( $dest, Content_Types::DESTINATION );
			return $t && ! is_wp_error( $t ) ? $t->name : '';
		}
		return __( 'Any new dates', 'journeyline' );
	}

	/**
	 * Receive a sign-up.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive( $req ) {
		$p = (array) $req->get_json_params();
		if ( ! $p ) {
			$p = (array) $req->get_body_params();
		}
		$started = isset( $p['_t'] ) ? (int) $p['_t'] : 0;
		if ( ! empty( $p['_hp'] ) || ( $started && ( time() - $started ) < 3 ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$key = 'journeyline_alert_' . Enquiries::visitor_key();
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			return new \WP_Error( 'journeyline_busy', __( 'We have had several sign-ups from you in the last hour. Please try again a little later.', 'journeyline' ), array( 'status' => 429 ) );
		}
		$email  = sanitize_email( (string) ( $p['email'] ?? '' ) );
		$errors = array();
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter an email address like name@example.com.', 'journeyline' );
		}
		if ( empty( $p['consent'] ) ) {
			$errors['consent'] = __( 'Tick the box so we can email you.', 'journeyline' );
		}
		if ( $errors ) {
			return new \WP_Error( 'journeyline_invalid', __( 'Some details need another look.', 'journeyline' ), array( 'status' => 400, 'fields' => $errors ) );
		}
		$trip = absint( $p['trip'] ?? 0 );
		$trip = $trip && Content_Types::TRIP === get_post_type( $trip ) && 'publish' === get_post_status( $trip ) && ! Access::locked( $trip ) ? I18n::original( $trip ) : 0;
		$dest = $trip ? 0 : absint( $p['destination'] ?? 0 );
		$dest = $dest && term_exists( $dest, Content_Types::DESTINATION ) ? $dest : 0;
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$email = strtolower( $email );
		$have  = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one sign-up.
					array( 'key' => 'jrnl_email', 'value' => $email ),
					array( 'key' => 'jrnl_alert_trip', 'value' => $trip ),
					array( 'key' => 'jrnl_alert_dest', 'value' => $dest ),
				),
			)
		);
		if ( $have ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 ); // Already signed up: nothing more to do.
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				/* translators: 1: email address, 2: trip or destination */
				'post_title'  => sprintf( __( '%1$s · %2$s', 'journeyline' ), $email, self::label( $trip, $dest ) ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'journeyline_save', __( 'Sorry, that could not be saved. Please try again.', 'journeyline' ), array( 'status' => 500 ) );
		}
		update_post_meta( $id, 'jrnl_email', $email );
		update_post_meta( $id, 'jrnl_alert_trip', $trip );
		update_post_meta( $id, 'jrnl_alert_dest', $dest );
		update_post_meta( $id, 'jrnl_alert_token', wp_generate_password( 20, false ) );

		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array(
			__( 'Hello,', 'journeyline' ),
			'',
			/* translators: %s: trip or destination */
			sprintf( __( 'Thank you. We will email you when we publish new dates for: %s.', 'journeyline' ), self::label( $trip, $dest ) ),
			'',
			$site,
			home_url( '/' ),
			'',
			/* translators: %s: link */
			sprintf( __( 'To stop these emails: %s', 'journeyline' ), self::stop_url( $id ) ),
		);
		/* translators: %s: site name */
		Email::send( $email, sprintf( __( 'Date alerts from %s', 'journeyline' ), $site ), implode( "\n", $lines ) );
		/**
		 * After someone asks for date alerts.
		 *
		 * @param int $id Alert ID.
		 */
		do_action( 'journeyline_date_alert_added', $id );
		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * The link that stops an alert.
	 *
	 * @param int $id Alert.
	 * @return string
	 */
	public static function stop_url( $id ) {
		return add_query_arg( array( 'journeyline_alert_stop' => $id, 'key' => (string) get_post_meta( $id, 'jrnl_alert_token', true ) ), home_url( '/' ) );
	}

	/**
	 * Stop an alert from the link in its email.
	 */
	public static function stop() {
		if ( empty( $_GET['journeyline_alert_stop'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked against the alert's own key.
			return;
		}
		$id  = absint( $_GET['journeyline_alert_stop'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ok  = self::TYPE === get_post_type( $id ) && '' !== $key && hash_equals( (string) get_post_meta( $id, 'jrnl_alert_token', true ), $key );
		if ( $ok ) {
			wp_delete_post( $id, true );
		}
		$msg = $ok ? __( 'Done. You won\'t get these date alerts any more.', 'journeyline' ) : __( 'This link doesn\'t work any more. The alerts may already be stopped; if not, reply to any alert email and we will stop them.', 'journeyline' );
		wp_die( '<p>' . esc_html( $msg ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</a></p>', esc_html__( 'Date alerts', 'journeyline' ), array( 'response' => 200 ) );
	}

	/**
	 * A departure was published: queue it, and send in a few minutes.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function published( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || Content_Types::DEPARTURE !== $post->post_type ) {
			return;
		}
		$queue   = (array) get_option( self::QUEUE, array() );
		$queue[] = (int) $post->ID;
		update_option( self::QUEUE, array_values( array_unique( array_map( 'intval', $queue ) ) ), false );
		if ( ! wp_next_scheduled( self::EVENT ) ) {
			/**
			 * How long to wait after a departure is published before sending date alerts, in seconds.
			 *
			 * @param int $wait Default 15 minutes.
			 */
			wp_schedule_single_event( time() + (int) apply_filters( 'journeyline_date_alerts_wait', 15 * MINUTE_IN_SECONDS ), self::EVENT );
		}
	}

	/**
	 * Every alert, with what it is for.
	 *
	 * @return array ID => [trip, destination].
	 */
	private static function all() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::TYPE, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			$out[ $id ] = self::target( $id );
		}
		return $out;
	}

	/**
	 * Send the alerts for the departures published since last time.
	 */
	public static function send() {
		$queue = array_map( 'intval', (array) get_option( self::QUEUE, array() ) );
		delete_option( self::QUEUE );
		$today = Departures::today();
		$new   = array();
		foreach ( $queue as $dep ) {
			if ( 'publish' !== get_post_status( $dep ) || get_post_meta( $dep, 'jrnl_announced', true ) || get_post_meta( $dep, 'jrnl_cancelled', true ) ) {
				continue;
			}
			$start = (string) get_post_meta( $dep, 'jrnl_start', true );
			$trip  = (int) get_post_meta( $dep, 'jrnl_trip_id', true );
			if ( ! $trip || $start < $today || 'publish' !== get_post_status( $trip ) || '' !== (string) get_post_field( 'post_password', $trip ) || '' !== (string) get_post_field( 'post_password', $dep ) ) { // Password-protected trips and dates aren't announced.
				continue;
			}
			update_post_meta( $dep, 'jrnl_announced', time() );
			$dests = array();
			foreach ( wp_get_post_terms( $trip, Content_Types::DESTINATION, array( 'fields' => 'ids' ) ) as $t ) {
				$dests = array_merge( $dests, array( (int) $t ), array_map( 'intval', get_ancestors( (int) $t, Content_Types::DESTINATION, 'taxonomy' ) ) );
			}
			$new[ $dep ] = array( $trip, $dests, $start );
		}
		if ( ! $new ) {
			return;
		}
		uasort( $new, static fn( $a, $b ) => strcmp( $a[2], $b[2] ) );
		foreach ( self::all() as $id => $target ) {
			$mine = array();
			foreach ( $new as $dep => $d ) {
				if ( ( ! $target[0] && ! $target[1] ) || $target[0] === $d[0] || ( $target[1] && in_array( $target[1], $d[1], true ) ) ) {
					$mine[] = $dep;
				}
			}
			if ( $mine ) {
				self::email( $id, $mine );
			}
		}
	}

	/**
	 * Email one person their new dates.
	 *
	 * @param int   $id   Alert.
	 * @param int[] $deps Departures.
	 */
	private static function email( $id, $deps ) {
		list( $trip, $dest ) = self::target( $id );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array( __( 'Hello,', 'journeyline' ), '', __( 'New dates are published:', 'journeyline' ), '' );
		foreach ( $deps as $dep ) {
			$t     = (int) get_post_meta( $dep, 'jrnl_trip_id', true );
			$price = Departures::price_of( $dep );
			$line  = Seo::plain( get_post_field( 'post_title', $t ) ) . ': ' . wp_date( 'j F Y', strtotime( (string) get_post_meta( $dep, 'jrnl_start', true ) ) );
			if ( $price ) {
				/* translators: %s: price */
				$line .= ', ' . sprintf( __( 'from %s per person', 'journeyline' ), Departures::price( $price ) );
			}
			$lines[] = $line;
			$lines[] = get_permalink( $t );
			$lines[] = '';
		}
		$lines[] = $site;
		$lines[] = '';
		/* translators: %s: link */
		$lines[] = sprintf( __( 'To stop these emails: %s', 'journeyline' ), self::stop_url( $id ) );
		/**
		 * Change a date alert email before it is sent.
		 *
		 * @param array $mail Keys: subject, lines.
		 * @param int   $id   Alert ID.
		 * @param int[] $deps Departure IDs.
		 */
		$mail = (array) apply_filters(
			'journeyline_date_alert_mail',
			array(
				/* translators: %s: trip, destination, or "Any new dates" */
				'subject' => $trip || $dest ? sprintf( __( 'New dates: %s', 'journeyline' ), self::label( $trip, $dest ) ) : sprintf( /* translators: %s: site name */ __( 'New dates from %s', 'journeyline' ), $site ),
				'lines'   => $lines,
			),
			$id,
			$deps
		);
		if ( Email::send( (string) get_post_meta( $id, 'jrnl_email', true ), (string) $mail['subject'], implode( "\n", (array) $mail['lines'] ), array( 'List-Unsubscribe: <' . self::stop_url( $id ) . '>' ) ) ) {
			update_post_meta( $id, 'jrnl_alert_last', time() );
		}
	}

	/**
	 * List columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'         => $cols['cb'] ?? '',
			'title'      => __( 'Who and what for', 'journeyline' ),
			'jrnl_last'  => __( 'Last emailed', 'journeyline' ),
			'date'       => __( 'Signed up', 'journeyline' ),
		);
	}

	/**
	 * Fill a column.
	 *
	 * @param string $col Column.
	 * @param int    $id  Alert.
	 */
	public static function column( $col, $id ) {
		if ( 'jrnl_last' === $col ) {
			$t = (int) get_post_meta( $id, 'jrnl_alert_last', true );
			echo esc_html( $t ? wp_date( 'j M Y', $t ) : __( 'Not yet', 'journeyline' ) );
		}
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $list Exporters.
	 * @return array
	 */
	public static function exporters( $list ) {
		$list['journeyline-date-alerts'] = array(
			'exporter_friendly_name' => __( 'Journeyline date alerts', 'journeyline' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $list;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $list Erasers.
	 * @return array
	 */
	public static function erasers( $list ) {
		$list['journeyline-date-alerts'] = array(
			'eraser_friendly_name' => __( 'Journeyline date alerts', 'journeyline' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $list;
	}

	/**
	 * Alerts for an email address.
	 *
	 * @param string $email Address.
	 * @return int[]
	 */
	private static function find( $email ) {
		return get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => 'jrnl_email', 'value' => strtolower( (string) $email ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- privacy requests only.
			)
		);
	}

	/**
	 * Export.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		foreach ( self::find( $email ) as $id ) {
			list( $trip, $dest ) = self::target( $id );
			$items[] = array(
				'group_id'    => 'journeyline-date-alerts',
				'group_label' => __( 'Date alerts', 'journeyline' ),
				'item_id'     => 'alert-' . $id,
				'data'        => array(
					array( 'name' => __( 'Email', 'journeyline' ), 'value' => (string) get_post_meta( $id, 'jrnl_email', true ) ),
					array( 'name' => __( 'For', 'journeyline' ), 'value' => self::label( $trip, $dest ) ),
					array( 'name' => __( 'Signed up', 'journeyline' ), 'value' => get_the_date( 'j F Y', $id ) ),
				),
			);
		}
		return array( 'data' => $items, 'done' => true );
	}

	/**
	 * Erase.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$n = 0;
		foreach ( self::find( $email ) as $id ) {
			$n += wp_delete_post( $id, true ) ? 1 : 0;
		}
		return array( 'items_removed' => $n, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
