<?php
/**
 * Earlier versions of a trip's days, questions and lists. WordPress keeps revisions of a trip's
 * story; this keeps the rest: each time the days, the questions, the highlights or what's
 * included change, the version before is kept (the last 20), with who changed it and when. Any
 * of them can be put back, and the version replaced is kept too, so nothing is lost.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Trip_History.
 */
final class Trip_History {

	const META = 'jrnl_trip_history';
	const KEEP = 20;

	/**
	 * The parts kept: meta key => label.
	 *
	 * @return array
	 */
	public static function parts() {
		return array(
			'jrnl_itinerary'       => __( 'days', 'journeyline' ),
			'jrnl_itinerary_intro' => __( 'introduction to the days', 'journeyline' ),
			'jrnl_faqs'            => __( 'questions', 'journeyline' ),
			'jrnl_highlights'      => __( 'highlights', 'journeyline' ),
			'jrnl_included'        => __( 'what\'s included', 'journeyline' ),
			'jrnl_excluded'        => __( 'what\'s not included', 'journeyline' ),
		);
	}

	/**
	 * The parts as they were before this save.
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post_' . Content_Types::TRIP, array( __CLASS__, 'remember' ), 9 );
		add_action( 'save_post_' . Content_Types::TRIP, array( __CLASS__, 'record' ), 11 );
		add_action( 'add_meta_boxes_' . Content_Types::TRIP, array( __CLASS__, 'box' ) );
		add_action( 'admin_post_journeyline_trip_restore', array( __CLASS__, 'restore' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * A trip's parts now.
	 *
	 * @param int $trip Trip.
	 * @return array
	 */
	public static function snapshot( $trip ) {
		$out = array();
		foreach ( array_keys( self::parts() ) as $key ) {
			$out[ $key ] = get_post_meta( (int) $trip, $key, true );
		}
		return $out;
	}

	/**
	 * Before the trip editor saves: note the parts as they are.
	 *
	 * @param int $trip Trip.
	 */
	public static function remember( $trip ) {
		if ( wp_is_post_revision( $trip ) || wp_is_post_autosave( $trip ) ) {
			return;
		}
		self::$before[ (int) $trip ] = self::snapshot( $trip );
	}

	/**
	 * After it saves: keep the version before, if anything changed.
	 *
	 * @param int $trip Trip.
	 */
	public static function record( $trip ) {
		$trip = (int) $trip;
		if ( ! isset( self::$before[ $trip ] ) ) {
			return;
		}
		$before = self::$before[ $trip ];
		unset( self::$before[ $trip ] );
		$changed = self::changed( $before, self::snapshot( $trip ) );
		if ( $changed ) {
			self::keep( $trip, $before, $changed );
		}
	}

	/**
	 * Which parts differ.
	 *
	 * @param array $a One version.
	 * @param array $b Another.
	 * @return string[] Meta keys.
	 */
	public static function changed( $a, $b ) {
		$out = array();
		foreach ( array_keys( self::parts() ) as $key ) {
			if ( self::norm( $a[ $key ] ?? '' ) !== self::norm( $b[ $key ] ?? '' ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * A value in a form that compares fairly: empty is empty, whatever its type.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function norm( $v ) {
		if ( '' === $v || null === $v || array() === $v || false === $v ) {
			return '';
		}
		return str_replace( '\\r\\n', '\\n', (string) wp_json_encode( $v ) ); // Line endings differ between browsers and saved text.
	}

	/**
	 * Keep a version.
	 *
	 * @param int      $trip    Trip.
	 * @param array    $parts   The parts in that version.
	 * @param string[] $changed What was changed after it.
	 */
	private static function keep( $trip, $parts, $changed ) {
		$list   = self::all( $trip );
		$list[] = array(
			'at'      => time(),
			'by'      => wp_get_current_user()->display_name,
			'parts'   => $parts,
			'changed' => $changed,
		);
		update_post_meta( $trip, self::META, wp_slash( array_slice( $list, -self::KEEP ) ) );
	}

	/**
	 * The versions kept, oldest first.
	 *
	 * @param int $trip Trip.
	 * @return array
	 */
	public static function all( $trip ) {
		$list = get_post_meta( (int) $trip, self::META, true );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * The box on the trip.
	 */
	public static function box() {
		add_meta_box( 'jl-trip-history', __( 'Earlier versions of the days and questions', 'journeyline' ), array( __CLASS__, 'render' ), Content_Types::TRIP, 'normal', 'low' );
	}

	/**
	 * Draw it: newest first, what changed after each, and a button to put it back.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render( $post ) {
		$list = array_reverse( self::all( $post->ID ), true );
		if ( ! $list ) {
			echo '<p class="description">' . esc_html__( 'When you change the days, questions, highlights or what\'s included and save, the version before is kept here, so you can put it back. The trip\'s story has WordPress\'s own revisions.', 'journeyline' ) . '</p>';
			return;
		}
		$labels = self::parts();
		echo '<p class="description">' . esc_html__( 'The last 20 versions are kept. Putting one back keeps the version you have now here too.', 'journeyline' ) . '</p><ul class="jl-history">';
		foreach ( $list as $i => $v ) {
			$what = array_map( static fn( $k ) => $labels[ $k ] ?? $k, (array) ( $v['changed'] ?? array() ) );
			$days = array_values( array_filter( (array) ( $v['parts']['jrnl_itinerary'] ?? array() ) ) );
			echo '<li><details><summary>';
			/* translators: 1: date and time, 2: person, 3: what changed after it */
			echo esc_html( sprintf( __( 'Before %1$s, when %2$s changed the %3$s', 'journeyline' ), wp_date( 'j M Y, H:i', (int) $v['at'] ), '' !== (string) $v['by'] ? (string) $v['by'] : __( 'someone', 'journeyline' ), wp_sprintf( '%l', $what ) ) );
			echo '</summary><div class="jl-history-body">';
			if ( $days ) {
				echo '<ol>';
				foreach ( $days as $d ) {
					echo '<li>' . esc_html( (string) ( $d['title'] ?? '' ) ) . '</li>';
				}
				echo '</ol>';
			}
			$faqs = array_values( array_filter( (array) ( $v['parts']['jrnl_faqs'] ?? array() ) ) );
			if ( $faqs ) {
				/* translators: %d: number of questions */
				echo '<p>' . esc_html( sprintf( _n( '%d question', '%d questions', count( $faqs ), 'journeyline' ), count( $faqs ) ) ) . '</p>';
			}
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_trip_restore&trip=' . (int) $post->ID . '&v=' . (int) $i ), 'journeyline_trip_restore_' . (int) $post->ID );
			wp_enqueue_script( 'journeyline-actions', URL . 'assets/actions.js', array(), VERSION, true );
			echo '<p><a class="button" href="' . esc_url( $url ) . '" data-jl-confirm="' . esc_attr__( 'Put this version of the days, questions and lists back? Unsaved changes on this screen will be lost. The version you have now is kept here.', 'journeyline' ) . '">' . esc_html__( 'Put this version back', 'journeyline' ) . '</a></p>';
			echo '</div></details></li>';
		}
		echo '</ul>';
	}

	/**
	 * Put a version back, keeping the one it replaces.
	 */
	public static function restore() {
		$trip = absint( $_GET['trip'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		if ( ! $trip || ! current_user_can( 'edit_post', $trip ) || ! check_admin_referer( 'journeyline_trip_restore_' . $trip ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		$i    = absint( $_GET['v'] ?? -1 );
		$list = self::all( $trip );
		if ( isset( $list[ $i ] ) ) {
			$now     = self::snapshot( $trip );
			$changed = self::changed( $now, (array) $list[ $i ]['parts'] );
			if ( $changed ) {
				self::keep( $trip, $now, $changed );
				foreach ( (array) $list[ $i ]['parts'] as $key => $value ) {
					if ( ! isset( self::parts()[ $key ] ) ) {
						continue;
					}
					if ( '' === $value || null === $value || array() === $value ) {
						delete_post_meta( $trip, $key );
					} else {
						update_post_meta( $trip, $key, wp_slash( $value ) );
					}
				}
			}
		}
		wp_safe_redirect( add_query_arg( 'jl_restored', 1, admin_url( 'post.php?post=' . $trip . '&action=edit' ) ) );
		exit;
	}

	/**
	 * Say it was put back.
	 */
	public static function notice() {
		if ( empty( $_GET['jl_restored'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message only.
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'That version of the days, questions and lists is back. The one it replaced is kept under "Earlier versions".', 'journeyline' ) . '</p></div>';
	}
}
