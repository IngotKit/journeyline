<?php
/**
 * Sample content: three clearly marked example trips, with departures, destinations, trip styles,
 * questions and plain placeholder images, so a new site shows what Journeyline does straight away.
 * Every item is tagged, so "Remove sample content" removes exactly what was added and nothing else.
 * The places are made up, so nothing on a sample trip can be mistaken for a real fact.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Add and remove sample content.
 */
final class Sample {

	const MARK = '_jrnl_sample';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_journeyline_sample_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_journeyline_sample_remove', array( __CLASS__, 'handle_remove' ) );
		add_action( 'journeyline_settings_after', array( __CLASS__, 'box' ) );
	}

	/**
	 * Whether sample content is on the site now.
	 *
	 * @return int Number of sample trips.
	 */
	public static function count() {
		return count( self::posts( Content_Types::TRIP ) );
	}

	/**
	 * Tagged posts of one type.
	 *
	 * @param string $type Post type.
	 * @return int[]
	 */
	private static function posts( $type ) {
		return get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only when adding or removing samples.
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * The sample trips. Text is neutral, so it suits any travel company.
	 *
	 * @return array
	 */
	private static function trips() {
		return array(
			array(
				'title'   => __( 'Sample trip: Highland villages on foot', 'journeyline' ),
				'hook'    => __( 'A week of gentle walks between hill villages, with nights in family guesthouses.', 'journeyline' ),
				'story'   => __( 'This is a sample trip, added by Journeyline so you can see how a trip looks. Replace it with your own, or remove all sample content in Journeyline, then Settings.', 'journeyline' ),
				'dest'    => 'highlands',
				'style'   => 'walking',
				'days'    => 8,
				'level'   => 2,
				'price'   => 1450,
				'colour'  => array( 92, 122, 84 ),
				'days_in' => array(
					array( __( 'Arrival', 'journeyline' ), __( 'Someone meets you at the airport and takes you to your first stay.', 'journeyline' ), 'D', __( 'Town guesthouse', 'journeyline' ) ),
					array( __( 'Into the hills', 'journeyline' ), __( 'A morning drive, then an easy afternoon walk to the first village.', 'journeyline' ), 'B, L, D', __( 'Village guesthouse', 'journeyline' ) ),
					array( __( 'Village to village', 'journeyline' ), __( 'Four hours on old paths, with lunch at a farmhouse on the way.', 'journeyline' ), 'B, L, D', __( 'Village guesthouse', 'journeyline' ) ),
					array( __( 'A day to rest', 'journeyline' ), __( 'Stay put, join a cooking lesson, or walk to the viewpoint above the village.', 'journeyline' ), 'B, D', __( 'Village guesthouse', 'journeyline' ) ),
					array( __( 'Departure', 'journeyline' ), __( 'Back to the airport for your flight home.', 'journeyline' ), 'B', '' ),
				),
			),
			array(
				'title'   => __( 'Sample trip: Coastal food and markets', 'journeyline' ),
				'hook'    => __( 'Markets at dawn, kitchens by the sea, and long lunches with the people who cook them.', 'journeyline' ),
				'story'   => __( 'This is a sample trip, added by Journeyline so you can see how a trip looks. Replace it with your own, or remove all sample content in Journeyline, then Settings.', 'journeyline' ),
				'dest'    => 'coast',
				'style'   => 'food',
				'days'    => 6,
				'level'   => 1,
				'price'   => 1150,
				'colour'  => array( 52, 104, 140 ),
				'days_in' => array(
					array( __( 'Arrival', 'journeyline' ), __( 'Settle in, then dinner together near the harbour.', 'journeyline' ), 'D', __( 'Harbour hotel', 'journeyline' ) ),
					array( __( 'The morning market', 'journeyline' ), __( 'Shop with a local cook, then make lunch from what you bought.', 'journeyline' ), 'B, L', __( 'Harbour hotel', 'journeyline' ) ),
					array( __( 'Along the coast', 'journeyline' ), __( 'Visit a family that has made salt the same way for generations.', 'journeyline' ), 'B, L, D', __( 'Seaside inn', 'journeyline' ) ),
					array( __( 'Departure', 'journeyline' ), __( 'A last breakfast, then off to the airport.', 'journeyline' ), 'B', '' ),
				),
			),
			array(
				'title'   => __( 'Sample trip: Old towns and craft workshops', 'journeyline' ),
				'hook'    => __( 'Two weeks through old towns, meeting the makers who keep their crafts alive.', 'journeyline' ),
				'story'   => __( 'This is a sample trip, added by Journeyline so you can see how a trip looks. Replace it with your own, or remove all sample content in Journeyline, then Settings.', 'journeyline' ),
				'dest'    => 'highlands',
				'style'   => 'culture',
				'days'    => 12,
				'level'   => 3,
				'price'   => 2650,
				'colour'  => array( 150, 92, 60 ),
				'days_in' => array(
					array( __( 'Arrival', 'journeyline' ), __( 'Welcome dinner and a short walk through the old town.', 'journeyline' ), 'D', __( 'Town house hotel', 'journeyline' ) ),
					array( __( 'The weavers', 'journeyline' ), __( 'A morning at a weaving workshop, and a try at the loom.', 'journeyline' ), 'B, L', __( 'Town house hotel', 'journeyline' ) ),
					array( __( 'The potters', 'journeyline' ), __( 'Drive to the potters\' quarter and spend the day with a family workshop.', 'journeyline' ), 'B, L, D', __( 'Guesthouse', 'journeyline' ) ),
					array( __( 'Departure', 'journeyline' ), __( 'Back to the airport for your flight home.', 'journeyline' ), 'B', '' ),
				),
			),
		);
	}

	/**
	 * Add the sample content (once).
	 *
	 * @return int Number of trips added.
	 */
	public static function add() {
		if ( self::count() ) {
			return 0;
		}
		$terms = array();
		foreach ( array(
			array( Content_Types::DESTINATION, 'highlands', __( 'Sample: the Highlands', 'journeyline' ) ),
			array( Content_Types::DESTINATION, 'coast', __( 'Sample: the Coast', 'journeyline' ) ),
			array( Content_Types::STYLE, 'walking', __( 'Sample: Walking', 'journeyline' ) ),
			array( Content_Types::STYLE, 'food', __( 'Sample: Food', 'journeyline' ) ),
			array( Content_Types::STYLE, 'culture', __( 'Sample: Culture', 'journeyline' ) ),
		) as $t ) {
			$made = wp_insert_term( $t[2], $t[0], array( 'slug' => 'sample-' . $t[1] ) );
			if ( is_wp_error( $made ) ) {
				$id = (int) $made->get_error_data( 'term_exists' );
			} else {
				$id = (int) $made['term_id'];
				update_term_meta( $id, self::MARK, 1 );
			}
			$terms[ $t[1] ] = $id;
		}
		$added = 0;
		foreach ( self::trips() as $i => $t ) {
			$id = wp_insert_post(
				array(
					'post_type'    => Content_Types::TRIP,
					'post_status'  => 'publish',
					'post_title'   => $t['title'],
					'post_content' => '<!-- wp:paragraph --><p>' . esc_html( $t['story'] ) . '</p><!-- /wp:paragraph -->',
					'post_excerpt' => $t['hook'],
					'menu_order'   => $i,
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			++$added;
			update_post_meta( $id, self::MARK, 1 );
			update_post_meta( $id, 'jrnl_hook', $t['hook'] );
			update_post_meta( $id, 'jrnl_days', $t['days'] );
			update_post_meta( $id, 'jrnl_nights', $t['days'] - 1 );
			update_post_meta( $id, 'jrnl_activity', $t['level'] );
			update_post_meta( $id, 'jrnl_trip_type', __( 'Small group, or private on request', 'journeyline' ) );
			update_post_meta( $id, 'jrnl_highlights', array( __( 'Small groups, never more than twelve', 'journeyline' ), __( 'Stays run by local families', 'journeyline' ), __( 'Time with the people who live there', 'journeyline' ) ) );
			update_post_meta( $id, 'jrnl_included', array( __( 'Every night\'s stay', 'journeyline' ), __( 'The meals listed in the itinerary', 'journeyline' ), __( 'Airport transfers', 'journeyline' ), __( 'A guide throughout', 'journeyline' ) ) );
			update_post_meta( $id, 'jrnl_excluded', array( __( 'International flights', 'journeyline' ), __( 'Travel insurance', 'journeyline' ), __( 'Visas', 'journeyline' ) ) );
			update_post_meta(
				$id,
				'jrnl_itinerary',
				array_map(
					function ( $d ) {
						return array( 'title' => $d[0], 'body' => $d[1], 'meals' => $d[2], 'overnight' => $d[3], 'stop' => 0 );
					},
					$t['days_in']
				)
			);
			update_post_meta(
				$id,
				'jrnl_faqs',
				array(
					array( 'q' => __( 'Is this a real trip?', 'journeyline' ), 'a' => __( 'No. It is sample content from Journeyline. Remove it in Journeyline, then Settings when your own trips are in.', 'journeyline' ) ),
					array( 'q' => __( 'Can I travel on my own?', 'journeyline' ), 'a' => __( 'Yes. Questions like this are added in the Trip details box, under "Questions guests ask".', 'journeyline' ) ),
				)
			);
			wp_set_object_terms( $id, array( $terms[ $t['dest'] ] ), Content_Types::DESTINATION );
			wp_set_object_terms( $id, array( $terms[ $t['style'] ] ), Content_Types::STYLE );
			$img = self::image( $t['title'], $t['colour'], $id );
			if ( $img ) {
				set_post_thumbnail( $id, $img );
			}
			// Three departures: two, four and six months ahead; the first nearly full, the second guaranteed.
			foreach ( array( array( 2, 10, 1 ), array( 4, 4, 8 ), array( 6, 0, 0 ) ) as $j => $dep ) {
				$start = gmdate( 'Y-m-d', strtotime( '+' . $dep[0] . ' months', strtotime( gmdate( 'Y-m-15' ) ) ) );
				$d     = wp_insert_post(
					array(
						'post_type'   => Content_Types::DEPARTURE,
						'post_status' => 'publish',
						'post_title'  => $t['title'] . ' · ' . $start,
					),
					true
				);
				if ( is_wp_error( $d ) ) {
					continue;
				}
				update_post_meta( $d, self::MARK, 1 );
				update_post_meta( $d, 'jrnl_trip_id', $id );
				update_post_meta( $d, 'jrnl_start', $start );
				update_post_meta( $d, 'jrnl_end', gmdate( 'Y-m-d', strtotime( $start . ' +' . ( $t['days'] - 1 ) . ' days' ) ) );
				update_post_meta( $d, 'jrnl_price', $t['price'] + 100 * $j );
				update_post_meta( $d, 'jrnl_seats_total', 12 );
				update_post_meta( $d, 'jrnl_seats_booked', 0 === $j ? 11 : ( 1 === $j ? 8 : 0 ) );
				update_post_meta( $d, 'jrnl_book_by', gmdate( 'Y-m-d', strtotime( $start . ' -30 days' ) ) );
			}
		}
		return $added;
	}

	/**
	 * A plain placeholder image: a soft shade of one colour. Needs the GD image library;
	 * without it, sample trips simply have no photo.
	 *
	 * @param string $title  Trip name.
	 * @param int[]  $colour Red, green, blue.
	 * @param int    $parent Trip ID.
	 * @return int Attachment ID, or 0.
	 */
	private static function image( $title, $colour, $parent ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagejpeg' ) ) {
			return 0;
		}
		$w   = 1200;
		$h   = 900;
		$img = imagecreatetruecolor( $w, $h );
		for ( $y = 0; $y < $h; $y++ ) { // A soft top-to-bottom shade of the colour.
			$k = 0.75 + 0.35 * ( $y / $h );
			$c = imagecolorallocate( $img, (int) min( 255, $colour[0] * $k ), (int) min( 255, $colour[1] * $k ), (int) min( 255, $colour[2] * $k ) );
			imageline( $img, 0, $y, $w, $y, $c );
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return 0;
		}
		$file = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], sanitize_title( $title ) . '.jpg' );
		imagejpeg( $img, $file, 82 ); // No imagedestroy(): it has done nothing since PHP 8.0, and PHP 8.5 warns about it.
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $title,
				'post_status'    => 'inherit',
			),
			$file,
			$parent
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		// Image sizes are made when WordPress's image tools are loaded, as they are in the dashboard.
		if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', __( 'Placeholder image for a sample trip', 'journeyline' ) );
		update_post_meta( $id, self::MARK, 1 );
		return (int) $id;
	}

	/**
	 * Remove everything the samples added: trips, departures, placeholder images, destinations and
	 * trip styles. Anything you made yourself stays, even if you used a sample destination for it.
	 *
	 * @return int Number of trips removed.
	 */
	public static function remove() {
		$trips = self::posts( Content_Types::TRIP );
		foreach ( array_merge( self::posts( Content_Types::DEPARTURE ), $trips ) as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( self::posts( 'attachment' ) as $id ) {
			wp_delete_attachment( $id, true );
		}
		foreach ( array( Content_Types::DESTINATION, Content_Types::STYLE ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'meta_key' => self::MARK ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only when removing samples.
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( 0 === (int) $term->count ) { // Kept if one of your own trips uses it.
					wp_delete_term( $term->term_id, $tax );
				}
			}
		}
		return count( $trips );
	}

	/**
	 * Settings: "Add sample trips".
	 */
	public static function handle_add() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'journeyline_sample_add' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		$n = self::add();
		wp_safe_redirect( add_query_arg( 'journeyline_sample', $n ? 'added' : 'already', admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . Settings::PAGE ) ) . '#journeyline-sample' );
		exit;
	}

	/**
	 * Settings: "Remove sample content".
	 */
	public static function handle_remove() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'journeyline_sample_remove' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		self::remove();
		wp_safe_redirect( add_query_arg( 'journeyline_sample', 'removed', admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . Settings::PAGE ) ) . '#journeyline-sample' );
		exit;
	}

	/**
	 * The sample content part of the settings screen.
	 */
	public static function box() {
		$n    = self::count();
		$done = isset( $_GET['journeyline_sample'] ) ? sanitize_key( wp_unslash( $_GET['journeyline_sample'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		echo '<h2 id="journeyline-sample">' . esc_html__( 'Sample content', 'journeyline' ) . '</h2>';
		$messages = array(
			'added'   => __( 'Sample trips added. Have a look at them on your site; they are marked "Sample".', 'journeyline' ),
			'already' => __( 'The sample trips are already here.', 'journeyline' ),
			'removed' => __( 'Sample content removed.', 'journeyline' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
		if ( $n ) {
			/* translators: %d: number of sample trips */
			echo '<p>' . esc_html( sprintf( _n( '%d sample trip is on your site, with its departures, destinations, trip styles and placeholder images.', '%d sample trips are on your site, with their departures, destinations, trip styles and placeholder images.', $n, 'journeyline' ), $n ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_sample_remove">';
			wp_nonce_field( 'journeyline_sample_remove' );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Remove sample content', 'journeyline' ) . '</button></p></form>';
		} else {
			echo '<p>' . esc_html__( 'See Journeyline working before your own trips are in: add three example trips, each with departures, questions and a placeholder image. You can remove them all with one click.', 'journeyline' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_sample_add">';
			wp_nonce_field( 'journeyline_sample_add' );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Add sample trips', 'journeyline' ) . '</button></p></form>';
		}
	}
}
