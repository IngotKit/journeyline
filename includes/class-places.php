<?php
/**
 * Hotels and restaurants: each is created once, with a photo, a line about it and where it is,
 * then chosen on any trip's days ("Where you stay", "Where you eat"). The itinerary shows them on
 * each day with their photo; the printable itinerary names them.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Places.
 */
final class Places {

	const TYPE  = 'jrnl_place';
	const NONCE = 'journeyline_place_nonce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	/**
	 * The type, under Trips. No page of its own: places show on the trips that use them.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'               => __( 'Hotels and restaurants', 'journeyline' ),
					'singular_name'      => __( 'Hotel or restaurant', 'journeyline' ),
					'add_new_item'       => __( 'Add a hotel or restaurant', 'journeyline' ),
					'edit_item'          => __( 'Edit hotel or restaurant', 'journeyline' ),
					'all_items'          => __( 'Hotels and restaurants', 'journeyline' ),
					'search_items'       => __( 'Search hotels and restaurants', 'journeyline' ),
					'not_found'          => __( 'None yet. Add the hotels, camps and restaurants your trips use, then choose them on each day of a trip.', 'journeyline' ),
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
	 * The kinds of place.
	 *
	 * @return array
	 */
	public static function kinds() {
		return array(
			'stay' => __( 'A place to stay (hotel, guesthouse, camp)', 'journeyline' ),
			'food' => __( 'A place to eat (restaurant, café, a family\'s table)', 'journeyline' ),
		);
	}

	/**
	 * One place, in the visitor's language: id, name, kind, line, where, url, photo. Empty when it
	 * isn't published.
	 *
	 * @param int $id Place.
	 * @return array
	 */
	public static function get( $id ) {
		$id = (int) $id;
		if ( ! $id || self::TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return array();
		}
		$show = (int) I18n::here( $id, self::TYPE );
		return array(
			'id'    => $id,
			'name'  => (string) get_post_field( 'post_title', $show ),
			'kind'  => 'food' === get_post_meta( $id, 'jrnl_kind', true ) ? 'food' : 'stay',
			'line'  => (string) get_post_meta( $show, 'jrnl_line', true ),
			'where' => (string) get_post_meta( $show, 'jrnl_where', true ),
			'url'   => (string) get_post_meta( $id, 'jrnl_url', true ),
			'photo' => (int) get_post_thumbnail_id( $id ),
			'photos' => More_Details::clean( get_post_meta( $id, 'jrnl_photos', true ) ),
			'more'  => (string) get_post_meta( $show, 'jrnl_more', true ),
		);
	}

	/**
	 * Every published place of a kind, by name: ID => name.
	 *
	 * @param string $kind stay or food.
	 * @return array
	 */
	public static function choices( $kind ) {
		static $cache = array();
		if ( ! isset( $cache[ $kind ] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => self::TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 500,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'meta_query'     => 'food' === $kind // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen, few places.
						? array( array( 'key' => 'jrnl_kind', 'value' => 'food' ) )
						: array( 'relation' => 'OR', array( 'key' => 'jrnl_kind', 'value' => 'stay' ), array( 'key' => 'jrnl_kind', 'compare' => 'NOT EXISTS' ) ),
				)
			);
			$cache[ $kind ] = array();
			foreach ( $ids as $id ) {
				$where                 = (string) get_post_meta( $id, 'jrnl_where', true );
				$cache[ $kind ][ $id ] = get_the_title( $id ) . ( '' !== $where ? ', ' . $where : '' );
			}
		}
		return $cache[ $kind ];
	}

	/**
	 * A day's places: stay (one place or empty) and food (a list).
	 *
	 * @param array $d Day.
	 * @return array
	 */
	public static function for_day( $d ) {
		$stay = self::get( (int) ( $d['stay'] ?? 0 ) );
		$food = array();
		foreach ( array_map( 'intval', (array) ( $d['eat'] ?? array() ) ) as $id ) {
			$p = self::get( $id );
			if ( $p ) {
				$food[] = $p;
			}
		}
		return array(
			'stay' => $stay,
			'food' => $food,
		);
	}

	/**
	 * A day's places on the trip page: small cards with a photo, the name and a line.
	 *
	 * @param array $d Day.
	 * @return string
	 */
	public static function day_html( $d ) {
		$all = self::for_day( $d );
		$o   = '';
		foreach ( array( 'stay' => $all['stay'] ? array( $all['stay'] ) : array(), 'food' => $all['food'] ) as $kind => $list ) {
			foreach ( $list as $p ) {
				$name = esc_html( $p['name'] );
				if ( '' !== $p['url'] ) {
					$name = '<a href="' . esc_url( $p['url'] ) . '" rel="noopener" target="_blank">' . $name . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'journeyline' ) . '</span></a>';
				}
				$img = $p['photo'] ? wp_get_attachment_image( $p['photo'], 'thumbnail', false, array( 'class' => 'jl-place-photo', 'loading' => 'lazy', 'alt' => '' ) ) : '';
				$o  .= '<div class="jl-place jl-place-' . esc_attr( $kind ) . '">' . $img . '<div class="jl-place-text"><span class="jl-place-kind">' . esc_html( 'stay' === $kind ? __( 'Where you stay', 'journeyline' ) : __( 'Where you eat', 'journeyline' ) ) . '</span><b>' . $name . '</b>' . ( '' !== $p['where'] ? '<span class="jl-place-where">' . esc_html( $p['where'] ) . '</span>' : '' ) . ( '' !== $p['line'] ? '<span class="jl-place-line">' . esc_html( $p['line'] ) . '</span>' : '' ) . More_Details::html( $p['name'], $p['more'], $p['photos'] ) . '</div></div>';
			}
		}
		return '' === $o ? '' : '<div class="jl-places">' . $o . '</div>';
	}

	/**
	 * The fields on each day of the trip editor.
	 *
	 * @param string $n Field name prefix, such as jrnl_itinerary[2].
	 * @param array  $d Day.
	 */
	public static function day_fields( $n, $d ) {
		$stays = self::choices( 'stay' );
		$foods = self::choices( 'food' );
		if ( ! $stays && ! $foods ) {
			return;
		}
		if ( $stays ) {
			echo '<label>' . esc_html__( 'Where you stay', 'journeyline' ) . '<select name="' . esc_attr( $n ) . '[stay]"><option value="0">' . esc_html__( 'None chosen', 'journeyline' ) . '</option>';
			foreach ( $stays as $id => $name ) {
				echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (int) ( $d['stay'] ?? 0 ), $id, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</select></label>';
		}
		if ( $foods ) {
			$eat = array_map( 'intval', (array) ( $d['eat'] ?? array() ) );
			// Tick boxes, so a day can have as many places to eat as it needs.
			echo '<fieldset class="jl-day-eat"><legend>' . esc_html__( 'Where you eat (tick all that apply)', 'journeyline' ) . '</legend><div class="jl-day-eat-list">';
			foreach ( $foods as $id => $name ) {
				echo '<label class="jl-check"><input type="checkbox" name="' . esc_attr( $n ) . '[eat][]" value="' . esc_attr( (string) $id ) . '"' . checked( in_array( (int) $id, $eat, true ), true, false ) . '> ' . esc_html( $name ) . '</label>';
			}
			echo '</div></fieldset>';
		}
	}

	/**
	 * Clean a day's places from the trip editor.
	 *
	 * @param array $d Sent day.
	 * @return array stay, eat.
	 */
	public static function clean_day( $d ) {
		$stay = absint( $d['stay'] ?? 0 );
		$eat  = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $d['eat'] ?? array() ) ) ) ) );
		$out  = array();
		if ( $stay && self::TYPE === get_post_type( $stay ) ) {
			$out['stay'] = $stay;
		}
		$eat = array_values( array_filter( $eat, static fn( $id ) => self::TYPE === get_post_type( $id ) ) );
		if ( $eat ) {
			$out['eat'] = array_slice( $eat, 0, 6 );
		}
		return $out;
	}

	/**
	 * The details box.
	 */
	public static function box() {
		add_meta_box( 'jl-place', __( 'About this place', 'journeyline' ), array( __CLASS__, 'render' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Draw it.
	 *
	 * @param \WP_Post $post Place.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'journeyline_save_place', self::NONCE );
		$kind = 'food' === get_post_meta( $post->ID, 'jrnl_kind', true ) ? 'food' : 'stay';
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'What it is', 'journeyline' ) . '</th><td><fieldset>';
		foreach ( self::kinds() as $k => $label ) {
			echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="jrnl_kind" value="' . esc_attr( $k ) . '"' . checked( $kind, $k, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset></td></tr>';
		$rows = array(
			'jrnl_where' => array( __( 'Where it is', 'journeyline' ), 'text', __( 'The town or valley, for example Karimabad, Hunza.', 'journeyline' ) ),
			'jrnl_line'  => array( __( 'A line about it', 'journeyline' ), 'text', __( 'One sentence guests will read on the day, for example: a stone guesthouse with apricot trees and a view of Rakaposhi.', 'journeyline' ) ),
			'jrnl_url'   => array( __( 'Its website (optional)', 'journeyline' ), 'url', '' ),
		);
		foreach ( $rows as $key => $r ) {
			printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" id="%1$s" name="%1$s" class="large-text" value="%4$s" maxlength="200">%5$s</td></tr>', esc_attr( $key ), esc_html( $r[0] ), esc_attr( $r[1] ), esc_attr( (string) get_post_meta( $post->ID, $key, true ) ), $r[2] ? '<p class="description">' . esc_html( $r[2] ) . '</p>' : '' );
		}
		echo '<tr><th scope="row">' . esc_html__( 'More photos and details', 'journeyline' ) . '</th><td>' . More_Details::fields( 'jrnl', (array) get_post_meta( $post->ID, 'jrnl_photos', true ), (string) get_post_meta( $post->ID, 'jrnl_more', true ), false ) . '<p class="description">' . esc_html__( 'Rooms, the view, the dining room: photos guests would like to see before they arrive.', 'journeyline' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '</table><p class="description">' . esc_html__( 'Choose it on any trip\'s days, under Itinerary. The main photo is set on the right.', 'journeyline' ) . '</p>';
	}

	/**
	 * Save it.
	 *
	 * @param int $id Place.
	 */
	public static function save( $id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), 'journeyline_save_place' ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		update_post_meta( $id, 'jrnl_kind', 'food' === sanitize_key( wp_unslash( $_POST['jrnl_kind'] ?? '' ) ) ? 'food' : 'stay' );
		foreach ( array( 'jrnl_where', 'jrnl_line' ) as $key ) {
			$v = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST[ $key ] ?? '' ) ) ), 0, 200 );
			if ( '' === $v ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, $v );
			}
		}
		More_Details::save_post( $id );
		$url = esc_url_raw( wp_unslash( (string) ( $_POST['jrnl_url'] ?? '' ) ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			delete_post_meta( $id, 'jrnl_url' );
		} else {
			update_post_meta( $id, 'jrnl_url', $url );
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
			'title'      => __( 'Name', 'journeyline' ),
			'jrnl_kind'  => __( 'What it is', 'journeyline' ),
			'jrnl_where' => __( 'Where it is', 'journeyline' ),
		);
	}

	/**
	 * Fill them.
	 *
	 * @param string $col Column.
	 * @param int    $id  Place.
	 */
	public static function column( $col, $id ) {
		if ( 'jrnl_kind' === $col ) {
			echo esc_html( 'food' === get_post_meta( $id, 'jrnl_kind', true ) ? __( 'A place to eat', 'journeyline' ) : __( 'A place to stay', 'journeyline' ) );
		} elseif ( 'jrnl_where' === $col ) {
			echo esc_html( (string) get_post_meta( $id, 'jrnl_where', true ) );
		}
	}
}
