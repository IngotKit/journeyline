<?php
/**
 * Experiences: things guests can add to a trip, such as a museum visit, a theatre show or a cooking
 * class. Each is created once, then offered on the trips you choose, with its own price there if
 * you like. Trip pages show them as cards with the "Add to your trip" block; with the Bookings
 * add-on, guests choose them, and for how many people, on the booking form.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Experiences.
 */
final class Experiences {

	const TYPE  = 'jrnl_experience';
	const META  = 'jrnl_experiences'; // On the trip: list of array( id, price ), price '' for the experience's own.
	const NONCE = 'journeyline_experience_nonce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ) );
		add_action( 'add_meta_boxes_' . Content_Types::TRIP, array( __CLASS__, 'trip_box' ) );
		add_action( 'save_post_' . Content_Types::TRIP, array( __CLASS__, 'save_trip' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	/**
	 * The type, under Trips. No page of its own: experiences are sold with a trip.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'               => __( 'Experiences', 'journeyline' ),
					'singular_name'      => __( 'Experience', 'journeyline' ),
					'add_new_item'       => __( 'Add an experience', 'journeyline' ),
					'edit_item'          => __( 'Edit experience', 'journeyline' ),
					'all_items'          => __( 'Experiences', 'journeyline' ),
					'search_items'       => __( 'Search experiences', 'journeyline' ),
					'not_found'          => __( 'No experiences yet. Add one, such as a museum visit or a theatre show, then offer it on your trips.', 'journeyline' ),
					'featured_image'     => __( 'Photo', 'journeyline' ),
					'set_featured_image' => __( 'Choose a photo', 'journeyline' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'edit.php?post_type=' . Content_Types::TRIP,
				'supports'     => array( 'title', 'thumbnail' ),
				'rewrite'      => false,
			)
		);
	}

	/**
	 * One experience's details.
	 *
	 * @param int $id Experience.
	 * @return array id, label, line, duration, price, per (guest|booking), limit (places on a departure, 0 for none), photo.
	 */
	public static function get( $id ) {
		$show = I18n::here( $id, self::TYPE ); // Words in the visitor's language, the rest from the original.
		$line = (string) get_post_meta( $show, 'jrnl_line', true );
		$long = (string) get_post_meta( $show, 'jrnl_duration', true );
		return array(
			'id'       => (int) $id,
			'label'    => (string) get_post_field( 'post_title', $show ),
			'line'     => $line,
			'duration' => $long,
			'price'    => max( 0, (float) get_post_meta( $id, 'jrnl_price', true ) ),
			'per'      => 'booking' === get_post_meta( $id, 'jrnl_per', true ) ? 'booking' : 'guest',
			'limit'    => absint( get_post_meta( $id, 'jrnl_limit', true ) ),
			'photo'    => (int) get_post_thumbnail_id( $id ),
			'photos'   => More_Details::clean( get_post_meta( $id, 'jrnl_photos', true ) ),
			'more'     => (string) get_post_meta( (int) $show, 'jrnl_more', true ),
		);
	}

	/**
	 * The experiences offered on a trip, published only, at that trip's prices.
	 *
	 * @param int $trip Trip.
	 * @return array Of get().
	 */
	public static function for_trip( $trip ) {
		$out = array();
		foreach ( (array) get_post_meta( I18n::original( (int) $trip ), self::META, true ) as $x ) {
			$id = is_array( $x ) ? absint( $x['id'] ?? 0 ) : 0;
			if ( ! $id || self::TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || Access::locked( $id ) ) {
				continue;
			}
			$e = self::get( $id );
			if ( '' !== (string) ( $x['price'] ?? '' ) ) {
				$e['price'] = max( 0, (float) $x['price'] );
			}
			$out[] = $e;
		}
		return $out;
	}

	/**
	 * A price with what it is for.
	 *
	 * @param array $e From get().
	 * @return string
	 */
	public static function price_text( $e ) {
		if ( $e['price'] <= 0 ) {
			return '';
		}
		return 'booking' === $e['per']
			/* translators: %s: price */
			? sprintf( __( '%s per booking', 'journeyline' ), Departures::price( $e['price'] ) )
			/* translators: %s: price */
			: sprintf( __( '%s per person', 'journeyline' ), Departures::price( $e['price'] ) );
	}

	/**
	 * The details box.
	 */
	public static function box() {
		add_meta_box( 'journeyline-experience', __( 'About this experience', 'journeyline' ), array( __CLASS__, 'render' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Draw the details box.
	 *
	 * @param \WP_Post $post Experience.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'journeyline_experience', self::NONCE );
		$get = static fn( $k ) => (string) get_post_meta( $post->ID, $k, true );
		$cur = (string) Settings::get( 'currency_label' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="jrnl_line">' . esc_html__( 'Short description', 'journeyline' ) . '</label></th><td><textarea id="jrnl_line" name="jrnl_line" rows="3" class="large-text" maxlength="300">' . esc_textarea( $get( 'jrnl_line' ) ) . '</textarea><p class="description">' . esc_html__( 'One or two sentences, shown on the trip page and the booking form.', 'journeyline' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="jrnl_duration">' . esc_html__( 'How long it takes (optional)', 'journeyline' ) . '</label></th><td><input type="text" id="jrnl_duration" name="jrnl_duration" class="regular-text" maxlength="60" placeholder="' . esc_attr__( 'For example: 2 hours, or Evening', 'journeyline' ) . '" value="' . esc_attr( $get( 'jrnl_duration' ) ) . '"></td></tr>';
		/* translators: %s: currency */
		echo '<tr><th scope="row"><label for="jrnl_price">' . esc_html( sprintf( __( 'Price (%s)', 'journeyline' ), $cur ) ) . '</label></th><td><input type="number" min="0" step="any" id="jrnl_price" name="jrnl_price" class="small-text" style="width:8em" value="' . esc_attr( $get( 'jrnl_price' ) ) . '"> <label for="jrnl_per" class="screen-reader-text">' . esc_html__( 'Charged', 'journeyline' ) . '</label><select id="jrnl_per" name="jrnl_per"><option value="guest">' . esc_html__( 'per person', 'journeyline' ) . '</option><option value="booking"' . selected( $get( 'jrnl_per' ), 'booking', false ) . '>' . esc_html__( 'per booking', 'journeyline' ) . '</option></select><p class="description">' . esc_html__( 'You can set a different price on any trip. Without a price it still shows on the trip page, but guests can\'t add it when they book.', 'journeyline' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="jrnl_limit">' . esc_html__( 'Places on each departure (optional)', 'journeyline' ) . '</label></th><td><input type="number" min="0" step="1" id="jrnl_limit" name="jrnl_limit" class="small-text" value="' . esc_attr( $get( 'jrnl_limit' ) ? $get( 'jrnl_limit' ) : '' ) . '"><p class="description">' . esc_html__( 'Leave empty for no limit. Once this many people on a date have added it, it shows as full for that date.', 'journeyline' ) . '</p></td></tr>';
		$terms = get_terms( array( 'taxonomy' => Content_Types::DESTINATION, 'hide_empty' => false, 'number' => 500 ) );
		if ( is_array( $terms ) && $terms ) {
			$have = self::destinations( $post->ID );
			echo '<tr><th scope="row">' . esc_html__( 'Destinations', 'journeyline' ) . '</th><td><fieldset style="max-height:14em;overflow:auto"><legend class="screen-reader-text">' . esc_html__( 'Destinations', 'journeyline' ) . '</legend>';
			foreach ( $terms as $t ) {
				$parent = $t->parent ? get_term( $t->parent ) : null;
				echo '<label style="display:block;margin:0 0 4px"><input type="checkbox" name="jrnl_destinations[]" value="' . esc_attr( (string) $t->term_id ) . '"' . checked( in_array( (int) $t->term_id, $have, true ), true, false ) . '> ' . esc_html( $t->name . ( $parent instanceof \WP_Term ? ', ' . $parent->name : '' ) ) . '</label>';
			}
			echo '</fieldset><p class="description">' . esc_html__( 'Trips to these places suggest this experience when you edit them. You still choose which trips offer it.', 'journeyline' ) . '</p></td></tr>';
		}
		echo wp_kses( '<tr><th scope="row">' . esc_html__( 'More photos and details', 'journeyline' ) . '</th><td>' . More_Details::fields( 'jrnl', (array) get_post_meta( $post->ID, 'jrnl_photos', true ), (string) get_post_meta( $post->ID, 'jrnl_more', true ), false ) . '</td></tr>', Blocks::allowed_html() );
		echo '</tbody></table><p class="description">' . esc_html__( 'Add the main photo on the right. Then open a trip and tick this experience in its Experiences box.', 'journeyline' ) . '</p>';
	}

	/**
	 * Save the details box.
	 *
	 * @param int $id Experience.
	 */
	public static function save( $id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), 'journeyline_experience' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		update_post_meta( $id, 'jrnl_line', wp_slash( mb_substr( sanitize_textarea_field( wp_unslash( $_POST['jrnl_line'] ?? '' ) ), 0, 300 ) ) );
		update_post_meta( $id, 'jrnl_duration', wp_slash( mb_substr( sanitize_text_field( wp_unslash( $_POST['jrnl_duration'] ?? '' ) ), 0, 60 ) ) );
		$price = sanitize_text_field( wp_unslash( $_POST['jrnl_price'] ?? '' ) );
		update_post_meta( $id, 'jrnl_price', is_numeric( $price ) ? max( 0, round( (float) $price, 2 ) ) : '' );
		update_post_meta( $id, 'jrnl_per', 'booking' === sanitize_key( wp_unslash( $_POST['jrnl_per'] ?? '' ) ) ? 'booking' : 'guest' );
		update_post_meta( $id, 'jrnl_limit', absint( $_POST['jrnl_limit'] ?? 0 ) );
		More_Details::save_post( $id );
		update_post_meta( $id, 'jrnl_destinations', isset( $_POST['jrnl_destinations'] ) && is_array( $_POST['jrnl_destinations'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['jrnl_destinations'] ) ) ) ) : array() );
	}

	/**
	 * The destinations an experience is in.
	 *
	 * @param int $id Experience.
	 * @return int[] Term IDs.
	 */
	private static function destinations( $id ) {
		return array_values( array_filter( array_map( 'absint', (array) get_post_meta( $id, 'jrnl_destinations', true ) ) ) );
	}

	/**
	 * Columns in the list.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$date = $cols['date'] ?? null;
		unset( $cols['date'] );
		$cols['jrnl_price'] = __( 'Price', 'journeyline' );
		$cols['jrnl_where'] = __( 'Destinations', 'journeyline' );
		$cols['jrnl_limit'] = __( 'Places on each departure', 'journeyline' );
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	/**
	 * A column's contents.
	 *
	 * @param string $col Column.
	 * @param int    $id  Experience.
	 */
	public static function column( $col, $id ) {
		if ( 'jrnl_price' === $col ) {
			$p = self::price_text( self::get( $id ) );
			echo esc_html( $p ? $p : __( 'No price yet', 'journeyline' ) );
		} elseif ( 'jrnl_where' === $col ) {
			$names = array();
			foreach ( self::destinations( $id ) as $t ) {
				$t = get_term( $t, Content_Types::DESTINATION );
				if ( $t instanceof \WP_Term ) {
					$names[] = $t->name;
				}
			}
			echo esc_html( implode( ', ', $names ) );
		} elseif ( 'jrnl_limit' === $col ) {
			$n = absint( get_post_meta( $id, 'jrnl_limit', true ) );
			echo esc_html( $n ? (string) $n : __( 'No limit', 'journeyline' ) );
		}
	}

	/**
	 * Choose a trip's experiences.
	 */
	public static function trip_box() {
		add_meta_box( 'journeyline-trip-experiences', __( 'Experiences', 'journeyline' ), array( __CLASS__, 'render_trip' ), Content_Types::TRIP, 'normal', 'default' );
	}

	/**
	 * Draw the trip's choices: those chosen, then those in its destinations, then the rest.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render_trip( $post ) {
		if ( ! I18n::is_original( $post->ID ) ) {
			echo '<p>' . esc_html__( 'Choose experiences on this trip in the site\'s main language. They are used in every language.', 'journeyline' ) . '</p>';
			return;
		}
		wp_nonce_field( 'journeyline_trip_experiences', 'journeyline_trip_experiences_nonce' );
		$add = '<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::TYPE ) ) . '">' . esc_html__( 'Add an experience', 'journeyline' ) . '</a>';
		// Whole posts, so WordPress reads them and their details in a few queries rather than one each.
		$all = wp_list_pluck( get_posts( array( 'post_type' => self::TYPE, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ), 'ID' );
		$all = array_values( array_filter( $all, static fn( $id ) => I18n::original( $id, self::TYPE ) === (int) $id && current_user_can( 'read_post', $id ) ) );
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'Things guests can add to this trip, such as a museum visit or a theatre show. Create each one once, then offer it on any trip.', 'journeyline' ) . ' ' . wp_kses( $add, array( 'a' => array( 'href' => array() ) ) ) . '</p>';
			return;
		}
		$chosen = array();
		foreach ( (array) get_post_meta( $post->ID, self::META, true ) as $x ) {
			if ( is_array( $x ) ) {
				$chosen[ absint( $x['id'] ?? 0 ) ] = (string) ( $x['price'] ?? '' );
			}
		}
		// The trip's places, the countries they are in, and the regions within them.
		$near = array();
		foreach ( wp_get_object_terms( $post->ID, Content_Types::DESTINATION, array( 'fields' => 'ids' ) ) as $t ) {
			$kids = get_term_children( (int) $t, Content_Types::DESTINATION );
			$near = array_merge( $near, array( (int) $t ), get_ancestors( (int) $t, Content_Types::DESTINATION, 'taxonomy' ), is_array( $kids ) ? $kids : array() );
		}
		$ranks = array();
		foreach ( $all as $id ) {
			$ranks[ $id ] = isset( $chosen[ $id ] ) ? 0 : ( array_intersect( self::destinations( $id ), $near ) ? 1 : 2 );
		}
		$rank = static fn( $id ) => $ranks[ $id ];
		$keys = array_flip( $all );
		usort( $all, static fn( $a, $b ) => array( $ranks[ $a ], $keys[ $a ] ) <=> array( $ranks[ $b ], $keys[ $b ] ) );
		$cur = (string) Settings::get( 'currency_label' );
		echo '<div class="jl-admin"><p class="description">' . esc_html__( 'Tick what guests can add to this trip. The trip page shows each with its photo, description and price.', 'journeyline' ) . ( has_filter( 'journeyline_booking_price' ) ? ' ' . esc_html__( 'Guests choose them, and for how many people, on the booking form.', 'journeyline' ) : '' ) . '</p><ul class="jl-exps">';
		foreach ( $all as $id ) {
			$e = self::get( $id );
			echo '<li class="jl-exp"><label class="jl-check"><input type="checkbox" name="jl_exp[' . esc_attr( (string) $id ) . '][on]" value="1"' . checked( isset( $chosen[ $id ] ), true, false ) . '> <span>' . esc_html( $e['label'] ) . ( $e['price'] > 0 ? ' <span class="description">' . esc_html( self::price_text( $e ) ) . '</span>' : '' ) . ( 'publish' !== get_post_status( $id ) ? ' <span class="description">' . esc_html__( '(not published, so guests don\'t see it)', 'journeyline' ) . '</span>' : '' ) . ( 1 === $rank( $id ) ? ' <span class="jl-exp-tag">' . esc_html__( 'Suggested', 'journeyline' ) . '</span>' : '' ) . '</span></label>';
			/* translators: %s: currency */
			echo '<label class="jl-exp-price">' . esc_html( sprintf( __( 'Price on this trip (%s)', 'journeyline' ), $cur ) ) . ' <input type="number" min="0" step="any" name="jl_exp[' . esc_attr( (string) $id ) . '][price]" value="' . esc_attr( $chosen[ $id ] ?? '' ) . '" placeholder="' . esc_attr( $e['price'] > 0 ? Bookings\Pricing::number( $e['price'] ) : '' ) . '"></label></li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Leave a price empty to use the experience\'s own.', 'journeyline' ) . ' ' . wp_kses( $add, array( 'a' => array( 'href' => array() ) ) ) . '</p></div>';
	}

	/**
	 * Save the trip's choices.
	 *
	 * @param int $id Trip.
	 */
	public static function save_trip( $id ) {
		if ( ! isset( $_POST['journeyline_trip_experiences_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['journeyline_trip_experiences_nonce'] ) ), 'journeyline_trip_experiences' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$out = array();
		foreach ( (array) get_post_meta( $id, self::META, true ) as $x ) { // Choices this person can't see stay as they were.
			if ( is_array( $x ) && self::TYPE === get_post_type( absint( $x['id'] ?? 0 ) ) && ! current_user_can( 'read_post', absint( $x['id'] ) ) ) {
				$out[] = $x;
			}
		}
		$raw = isset( $_POST['jl_exp'] ) && is_array( $_POST['jl_exp'] ) ? map_deep( wp_unslash( $_POST['jl_exp'] ), 'sanitize_text_field' ) : array();
		foreach ( $raw as $exp => $x ) {
			if ( ! is_array( $x ) || empty( $x['on'] ) || self::TYPE !== get_post_type( absint( $exp ) ) || ! current_user_can( 'read_post', absint( $exp ) ) ) {
				continue;
			}
			$price = is_scalar( $x['price'] ?? '' ) ? trim( (string) ( $x['price'] ?? '' ) ) : '';
			$out[] = array(
				'id'    => absint( $exp ),
				'price' => is_numeric( $price ) ? max( 0, round( (float) $price, 2 ) ) : '',
			);
		}
		update_post_meta( $id, self::META, $out );
	}
}
