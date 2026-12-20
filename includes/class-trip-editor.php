<?php
/**
 * Trip editor: a details box under the main editor, with lists you can add to and reorder.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * The "Trip details" box on the trip edit screen.
 */
final class Trip_Editor {

	const NONCE = 'journeyline_trip_nonce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . Content_Types::TRIP, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . Content_Types::TRIP, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'posts_search', array( __CLASS__, 'search_code' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'code_state' ), 10, 2 );
	}

	/**
	 * Find trips by their trip code too, in the trips list's search.
	 *
	 * @param string    $search The search part of the query.
	 * @param \WP_Query $q      Query.
	 * @return string
	 */
	public static function search_code( $search, $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || ! $q->is_search() || Content_Types::TRIP !== $q->get( 'post_type' ) || '' === $search ) {
			return $search;
		}
		global $wpdb;
		$term = trim( (string) $q->get( 's' ) );
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'jrnl_code' AND meta_value LIKE %s", '%' . $wpdb->esc_like( $term ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the admin search.
		if ( ! $ids ) {
			return $search;
		}
		$in = implode( ',', array_map( 'absint', $ids ) );
		return preg_replace( '/^\s*AND\s*\(/', " AND ( {$wpdb->posts}.ID IN ({$in}) OR (", $search, 1 ) . ')';
	}

	/**
	 * Show the trip code beside the trip's name in the list.
	 *
	 * @param string[] $states Labels after the name.
	 * @param \WP_Post $post   Post.
	 * @return string[]
	 */
	public static function code_state( $states, $post ) {
		if ( Content_Types::TRIP === $post->post_type ) {
			$code = (string) get_post_meta( $post->ID, 'jrnl_code', true );
			if ( '' !== $code ) {
				$states['jrnl_code'] = $code;
			}
		}
		return $states;
	}

	/**
	 * Admin script and styles, on trip screens only.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || Content_Types::TRIP !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION );
		wp_enqueue_script( 'journeyline-admin', URL . 'assets/admin.js', array(), VERSION, true );
		wp_localize_script(
			'journeyline-admin',
			'JOURNEYLINE_ADMIN',
			array_merge( More_Details::strings(), array(
				'photos'    => __( 'Choose photos for this trip', 'journeyline' ),
				'addPhotos' => __( 'Add to the gallery', 'journeyline' ),
				'map'       => __( 'Choose a map image', 'journeyline' ),
				'useMap'    => __( 'Use this map', 'journeyline' ),
				'photo'     => __( 'Choose a photo', 'journeyline' ),
				'usePhoto'  => __( 'Use this photo', 'journeyline' ),
				'remove'    => __( 'Remove', 'journeyline' ),
				'up'        => __( 'Move up', 'journeyline' ),
				'down'      => __( 'Move down', 'journeyline' ),
			) )
		);
	}

	/**
	 * Register the box.
	 */
	public static function box() {
		add_meta_box( 'journeyline-trip', __( 'Trip details', 'journeyline' ), array( __CLASS__, 'render' ), Content_Types::TRIP, 'normal', 'high' );
		add_meta_box( 'journeyline-ready', __( 'Ready to publish?', 'journeyline' ), array( __CLASS__, 'render_ready' ), Content_Types::TRIP, 'side', 'high' );
	}

	/**
	 * What a trip page needs to be complete: [done, label, why].
	 *
	 * @param int $id Trip.
	 * @return array
	 */
	public static function readiness( $id ) {
		$words   = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ) );
		$gallery = array_filter( array_map( 'absint', (array) get_post_meta( $id, 'jrnl_gallery', true ) ) );
		$photos  = array_merge( has_post_thumbnail( $id ) ? array( (int) get_post_thumbnail_id( $id ) ) : array(), $gallery );
		$no_alt  = count( array_filter( $photos, static fn( $p ) => '' === trim( (string) get_post_meta( $p, '_wp_attachment_image_alt', true ) ) ) );
		$checks  = array(
			array( '' !== trim( (string) get_post_meta( $id, 'jrnl_summary', true ) ), __( 'A summary', 'journeyline' ), __( 'Two or three sentences opening the page.', 'journeyline' ) ),
			array( $words >= 150, __( 'A story of 150 words or more', 'journeyline' ), sprintf( /* translators: %d: words */ _n( 'Now %d word.', 'Now %d words.', $words, 'journeyline' ), $words ) ),
			array( has_post_thumbnail( $id ), __( 'A main photo', 'journeyline' ), __( 'Set as the featured image.', 'journeyline' ) ),
			array( $photos && ! $no_alt, __( 'Descriptions on every photo', 'journeyline' ), $no_alt ? sprintf( /* translators: %d: photos */ _n( '%d photo has no description (alternative text).', '%d photos have no description (alternative text).', $no_alt, 'journeyline' ), $no_alt ) : __( 'Alternative text, for screen readers and search engines.', 'journeyline' ) ),
			array( (bool) array_filter( (array) get_post_meta( $id, 'jrnl_itinerary', true ) ), __( 'A day-by-day plan', 'journeyline' ), '' ),
			array( (bool) array_filter( (array) get_post_meta( $id, 'jrnl_included', true ) ), __( 'What\'s included', 'journeyline' ), '' ),
			array( Departures::on_request( $id ) || (bool) Departures::upcoming( array( 'trip' => $id, 'limit' => 1 ) ), __( 'Upcoming dates, or Price on request', 'journeyline' ), __( 'Add departures under Journeyline, then Departures.', 'journeyline' ) ),
			array( (bool) array_filter( (array) get_post_meta( $id, 'jrnl_faqs', true ) ), __( 'At least one question and answer', 'journeyline' ), '' ),
		);
		/**
		 * Change the readiness checks: each [done, label, why].
		 *
		 * @param array $checks Checks.
		 * @param int   $id     Trip.
		 */
		return (array) apply_filters( 'journeyline_trip_readiness', $checks, $id );
	}

	/**
	 * Draw the readiness checklist.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render_ready( $post ) {
		$checks = self::readiness( $post->ID );
		$done   = count( array_filter( $checks, static fn( $c ) => ! empty( $c[0] ) ) );
		/* translators: 1: done, 2: total */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$d of %2$d ready', 'journeyline' ), $done, count( $checks ) ) ) . '</strong></p><ul class="jl-ready">';
		foreach ( $checks as $c ) {
			echo '<li class="' . ( $c[0] ? 'is-done' : 'is-todo' ) . '"><span class="screen-reader-text">' . esc_html( $c[0] ? __( 'Done:', 'journeyline' ) : __( 'To do:', 'journeyline' ) ) . '</span>' . esc_html( $c[1] ) . ( ! $c[0] && $c[2] ? '<small>' . esc_html( $c[2] ) . '</small>' : '' ) . '</li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Checked each time the trip is saved and the page reloads.', 'journeyline' ) . '</p>';
	}

	/**
	 * Simple fields: key => [label, type, help].
	 *
	 * @return array
	 */
	private static function simple() {
		return array(
			'jrnl_hook'       => array( __( 'One-line hook', 'journeyline' ), 'text', __( 'Shown under the trip name.', 'journeyline' ) ),
			'jrnl_summary'    => array( __( 'Summary', 'journeyline' ), 'textarea', __( 'Two or three plain sentences saying what this trip is: where, how long, who it suits, what makes it special. It opens the trip page and is the passage search engines and AI tools are most likely to quote.', 'journeyline' ) ),
			'jrnl_code'       => array( __( 'Trip code (optional)', 'journeyline' ), 'text', __( 'Your own short code for this trip, such as HZ-08. Search for it in the trips list; spreadsheet imports match trips by it.', 'journeyline' ) ),
			'jrnl_notify_email' => array( __( 'Also tell (optional)', 'journeyline' ), 'email', __( 'An email address that also gets this trip\'s new enquiries and bookings, such as its guide or local partner. The main addresses in Settings still get them.', 'journeyline' ) ),
			'jrnl_days'       => array( __( 'Days', 'journeyline' ), 'number', '' ),
			'jrnl_nights'     => array( __( 'Nights', 'journeyline' ), 'number', '' ),
			/* translators: %s: currency label */
			'jrnl_from_price' => array( sprintf( __( 'From price per person (%s)', 'journeyline' ), (string) Settings::get( 'currency_label' ) ), 'number', __( 'Leave empty to use the lowest upcoming departure price.', 'journeyline' ) ),
			'jrnl_price_on_request' => array( __( 'Price on request', 'journeyline' ), 'checkbox', __( 'Hide this trip\'s prices everywhere and show "Price on request" instead. Departures keep their prices for your own records.', 'journeyline' ), __( 'Show "Price on request" instead of prices', 'journeyline' ) ),
			'jrnl_featured'   => array( __( 'Featured', 'journeyline' ), 'checkbox', __( 'Featured trips come first in trip lists and carry a small Featured label.', 'journeyline' ), __( 'Feature this trip', 'journeyline' ) ),
			'jrnl_label'      => array( __( 'Label on the photo', 'journeyline' ), 'text', __( 'A few words of your own, shown on the trip\'s card: New for 2027, Women only, Last places. Leave empty for none.', 'journeyline' ) ),
			'jrnl_activity'   => array( __( 'Activity level (1 gentle to 5 demanding)', 'journeyline' ), 'number', '' ),
			'jrnl_min_age'    => array( __( 'Minimum age', 'journeyline' ), 'number', '' ),
			'jrnl_trip_type'  => array( __( 'Trip type', 'journeyline' ), 'text', __( 'For example: Small group, or private on request.', 'journeyline' ) ),
			'jrnl_good_for'   => array( __( 'Good for', 'journeyline' ), 'text', __( 'For example: solo travellers, couples, families.', 'journeyline' ) ),
			'jrnl_season'     => array( __( 'Best season', 'journeyline' ), 'text', '' ),
			'jrnl_stays'      => array( __( 'Where you stay', 'journeyline' ), 'text', '' ),
			'jrnl_moment'     => array( __( 'The moment guests remember', 'journeyline' ), 'textarea', '' ),
		);
	}

	/**
	 * Draw the box.
	 *
	 * @param \WP_Post $post Trip.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'journeyline_save_trip', self::NONCE );
		echo '<div class="jl-admin">';
		echo '<div class="jl-grid">';
		foreach ( self::simple() as $key => $f ) {
			$val = (string) get_post_meta( $post->ID, $key, true );
			echo '<p class="jl-field' . ( 'textarea' === $f[1] || 'jrnl_hook' === $key ? ' jl-wide' : '' ) . '"><label for="' . esc_attr( $key ) . '">' . esc_html( $f[0] ) . '</label>';
			if ( 'checkbox' === $f[1] ) {
				echo '<label class="jl-check"><input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1"' . checked( $val, '1', false ) . '> ' . esc_html( $f[3] ?? $f[0] ) . '</label>';
			} elseif ( 'textarea' === $f[1] ) {
				echo '<textarea id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="2">' . esc_textarea( $val ) . '</textarea>';
			} else {
				$extra = 'number' === $f[1] ? ' min="' . ( 'jrnl_activity' === $key ? '1' : '0' ) . '"' . ( 'jrnl_activity' === $key ? ' max="5"' : '' ) . ' step="1"' : '';
				echo wp_kses( '<input type="' . esc_attr( $f[1] ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '"' . $extra . '>', \Journeyline\Blocks::allowed_html() );
			}
			if ( $f[2] ) {
				echo '<span class="description">' . esc_html( $f[2] ) . '</span>';
			}
			echo '</p>';
		}
		echo '</div>';

		$lists = array(
			'jrnl_highlights' => __( 'Highlights', 'journeyline' ),
			'jrnl_included'   => __( 'Included', 'journeyline' ),
			'jrnl_excluded'   => __( 'Not included', 'journeyline' ),
		);
		foreach ( $lists as $key => $label ) {
			$items = (array) get_post_meta( $post->ID, $key, true );
			self::list_field( $key, $label, $items );
		}

		$days = (array) get_post_meta( $post->ID, 'jrnl_itinerary', true );
		echo '<fieldset class="jl-list jl-days" data-name="jrnl_itinerary"><legend>' . esc_html__( 'Day by day', 'journeyline' ) . '</legend>';
		echo '<p class="jl-field"><label for="jrnl_itinerary_intro">' . esc_html__( 'Introduction (optional)', 'journeyline' ) . '</label><textarea id="jrnl_itinerary_intro" name="jrnl_itinerary_intro" rows="3">' . esc_textarea( (string) get_post_meta( $post->ID, 'jrnl_itinerary_intro', true ) ) . '</textarea><span class="description">' . esc_html__( 'Shown above the first day, on the trip page and on the printable itinerary.', 'journeyline' ) . '</span></p>';
		echo '<ol class="jl-rows">';
		foreach ( $days as $i => $d ) {
			self::day_row( (int) $i, (array) $d );
		}
		echo '</ol><template>';
		self::day_row( '__i__', array() );
		echo '</template><button type="button" class="button jl-add">' . esc_html__( 'Add a day', 'journeyline' ) . '</button></fieldset>';

		// Questions and answers.
		$faqs = (array) get_post_meta( $post->ID, 'jrnl_faqs', true );
		echo '<fieldset class="jl-list jl-indexed" data-name="jrnl_faqs"><legend>' . esc_html__( 'Questions guests ask', 'journeyline' ) . '</legend><ol class="jl-rows">';
		foreach ( $faqs as $i => $q ) {
			self::faq_row( (int) $i, (array) $q );
		}
		echo '</ol><template>';
		self::faq_row( '__i__', array() );
		echo '</template><button type="button" class="button jl-add">' . esc_html__( 'Add a question', 'journeyline' ) . '</button></fieldset>';

		// Photos.
		$photos = array_filter( array_map( 'absint', (array) get_post_meta( $post->ID, 'jrnl_gallery', true ) ) );
		echo '<fieldset class="jl-list jl-gallery-field" data-name="jrnl_gallery"><legend>' . esc_html__( 'Photos', 'journeyline' ) . '</legend>';
		echo '<p class="description">' . esc_html__( 'Shown as a gallery on the trip page. Give each photo its alt text (what it shows) and, in its caption, the photographer\'s credit.', 'journeyline' ) . '</p>';
		echo '<input type="hidden" name="jrnl_gallery_sent" value="1"><ol class="jl-rows jl-photos">';
		foreach ( $photos as $id ) {
			self::photo_row( $id );
		}
		echo '</ol><button type="button" class="button jl-choose-photos">' . esc_html__( 'Choose photos', 'journeyline' ) . '</button></fieldset>';

		// Map.
		$map_img = absint( get_post_meta( $post->ID, 'jrnl_map_image', true ) );
		$map_url = (string) get_post_meta( $post->ID, 'jrnl_map_url', true );
		echo '<fieldset class="jl-list jl-map-field"><legend>' . esc_html__( 'Map', 'journeyline' ) . '</legend>';
		echo '<div class="jl-map-pick"><input type="hidden" name="jrnl_map_image" value="' . esc_attr( $map_img ? (string) $map_img : '' ) . '"><span class="jl-map-preview">' . ( $map_img ? wp_get_attachment_image( $map_img, 'medium' ) : '' ) . '</span>';
		echo '<button type="button" class="button jl-choose-map">' . esc_html__( 'Choose a map image', 'journeyline' ) . '</button> <button type="button" class="button-link jl-clear-map"' . ( $map_img ? '' : ' hidden' ) . '>' . esc_html__( 'Remove the map image', 'journeyline' ) . '</button></div>';
		echo '<p class="jl-field"><label for="jrnl_map_url">' . esc_html__( 'Interactive map (optional)', 'journeyline' ) . '</label><input type="text" id="jrnl_map_url" name="jrnl_map_url" value="' . esc_attr( $map_url ) . '" spellcheck="false">';
		echo '<span class="description">' . esc_html__( 'Paste the embed code or link from Google Maps (Share, then Embed a map), Google My Maps (Share, then Embed on my site) or OpenStreetMap (Share, then HTML). Visitors press "Show the map" to load it, so nothing is sent to the map service before they choose to.', 'journeyline' ) . '</span>';
		if ( '' !== $map_url && '' === Blocks::map_src( $map_url ) ) {
			echo '<span class="description jl-warn">' . esc_html__( 'This link can\'t be shown as a map. Use an embed link from Google Maps, Google My Maps or OpenStreetMap.', 'journeyline' ) . '</span>';
		}
		echo '</p></fieldset>';
		echo '</div>';
	}

	/**
	 * One question and its answer.
	 *
	 * @param int|string $i Index (or a placeholder in the template).
	 * @param array      $q Question.
	 */
	private static function faq_row( $i, $q ) {
		$n = 'jrnl_faqs[' . $i . ']';
		echo '<li class="jl-row jl-day"><div class="jl-day-fields">';
		printf( '<label class="jl-wide">%1$s<input type="text" name="%2$s[q]" value="%3$s"></label>', esc_html__( 'Question', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $q['q'] ?? '' ) ) );
		printf( '<label class="jl-wide">%1$s<textarea name="%2$s[a]" rows="3">%3$s</textarea></label>', esc_html__( 'Answer', 'journeyline' ), esc_attr( $n ), esc_textarea( (string) ( $q['a'] ?? '' ) ) );
		echo '</div>';
		self::row_tools();
		echo '</li>';
	}

	/**
	 * One photo in the gallery.
	 *
	 * @param int $id Attachment ID.
	 */
	private static function photo_row( $id ) {
		$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		echo '<li class="jl-row jl-photo"><input type="hidden" name="jrnl_gallery[]" value="' . esc_attr( (string) $id ) . '">' . wp_get_attachment_image( $id, 'thumbnail' );
		if ( '' === trim( $alt ) ) {
			echo '<span class="jl-warn">' . esc_html__( 'No alt text yet', 'journeyline' ) . '</span>';
		}
		self::row_tools();
		echo '</li>';
	}

	/**
	 * A list of one-line items.
	 *
	 * @param string $key   Field name.
	 * @param string $label Heading.
	 * @param array  $items Current items.
	 */
	private static function list_field( $key, $label, $items ) {
		echo '<fieldset class="jl-list" data-name="' . esc_attr( $key ) . '"><legend>' . esc_html( $label ) . '</legend><ol class="jl-rows">';
		foreach ( $items as $item ) {
			self::item_row( $key, (string) $item );
		}
		echo '</ol><template>';
		self::item_row( $key, '' );
		echo '</template><button type="button" class="button jl-add">' . esc_html__( 'Add a line', 'journeyline' ) . '</button></fieldset>';
	}

	/**
	 * One row of a one-line list.
	 *
	 * @param string $key  Field name.
	 * @param string $item Value.
	 */
	private static function item_row( $key, $item ) {
		echo '<li class="jl-row"><input type="text" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $item ) . '" aria-label="' . esc_attr__( 'Line', 'journeyline' ) . '">';
		self::row_tools();
		echo '</li>';
	}

	/**
	 * One day of the itinerary.
	 *
	 * @param int|string $i Index (or a placeholder in the template).
	 * @param array      $d Day.
	 */
	private static function day_row( $i, $d ) {
		$n = 'jrnl_itinerary[' . $i . ']';
		echo '<li class="jl-row jl-day"><div class="jl-day-fields">';
		printf( '<label>%1$s<input type="text" name="%2$s[title]" value="%3$s"></label>', esc_html__( 'Day title', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $d['title'] ?? '' ) ) );
		printf( '<label class="jl-wide">%1$s<textarea name="%2$s[body]" rows="3">%3$s</textarea></label>', esc_html__( 'What happens', 'journeyline' ), esc_attr( $n ), esc_textarea( (string) ( $d['body'] ?? '' ) ) );
		printf( '<label>%1$s<input type="text" name="%2$s[meals]" value="%3$s" placeholder="B, L, D"></label>', esc_html__( 'Meals', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $d['meals'] ?? '' ) ) );
		printf( '<label>%1$s<input type="text" name="%2$s[overnight]" value="%3$s"></label>', esc_html__( 'Overnight', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $d['overnight'] ?? '' ) ) );
		printf( '<label>%1$s<input type="number" min="0" step="1" name="%2$s[stop]" value="%3$s"></label>', esc_html__( 'Map stop number', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $d['stop'] ?? '' ) ) );
		Places::day_fields( $n, $d );
		echo '</div>';
		self::row_tools();
		echo '</li>';
	}

	/**
	 * Move up, move down and remove buttons.
	 */
	public static function row_tools() {
		echo '<span class="jl-tools"><button type="button" class="button-link jl-up" aria-label="' . esc_attr__( 'Move up', 'journeyline' ) . '">↑</button><button type="button" class="button-link jl-down" aria-label="' . esc_attr__( 'Move down', 'journeyline' ) . '">↓</button><button type="button" class="button-link jl-remove" aria-label="' . esc_attr__( 'Remove', 'journeyline' ) . '">×</button></span>';
	}

	/**
	 * Save the box.
	 *
	 * @param int      $post_id Trip ID.
	 * @param \WP_Post $post    Trip.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), 'journeyline_save_trip' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		foreach ( self::simple() as $key => $f ) {
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised below by type.
			if ( 'checkbox' === $f[1] ) {
				update_post_meta( $post_id, $key, '' !== $raw ? 1 : 0 );
				continue;
			}
			if ( 'number' === $f[1] ) {
				if ( '' === $raw ) {
					delete_post_meta( $post_id, $key );
					continue;
				}
				$val = 'jrnl_from_price' === $key ? max( 0, (float) $raw ) : absint( $raw );
				if ( 'jrnl_activity' === $key ) {
					$val = min( 5, max( 1, $val ) );
				}
			} else {
				$val = 'textarea' === $f[1] ? sanitize_textarea_field( (string) $raw ) : sanitize_text_field( (string) $raw );
				if ( 'email' === $f[1] ) {
					$val = sanitize_email( $val );
				}
				if ( 'jrnl_code' === $key ) {
					$val = mb_substr( $val, 0, 30 );
				}
				if ( '' === $val ) {
					delete_post_meta( $post_id, $key );
					continue;
				}
			}
			update_post_meta( $post_id, $key, $val );
		}
		foreach ( array( 'jrnl_highlights', 'jrnl_included', 'jrnl_excluded' ) as $key ) {
			$items = isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) ) : array();
			update_post_meta( $post_id, $key, array_values( array_filter( $items, 'strlen' ) ) );
		}
		$days = array();
		if ( isset( $_POST['jrnl_itinerary'] ) && is_array( $_POST['jrnl_itinerary'] ) ) {
			foreach ( wp_unslash( $_POST['jrnl_itinerary'] ) as $d ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part sanitised below.
				$d   = (array) $d;
				$day = array(
					'title'     => sanitize_text_field( (string) ( $d['title'] ?? '' ) ),
					'body'      => sanitize_textarea_field( (string) ( $d['body'] ?? '' ) ),
					'meals'     => sanitize_text_field( (string) ( $d['meals'] ?? '' ) ),
					'overnight' => sanitize_text_field( (string) ( $d['overnight'] ?? '' ) ),
					'stop'      => absint( $d['stop'] ?? 0 ),
				);
				$day += Places::clean_day( $d );
				if ( $day['title'] || $day['body'] ) {
					$days[] = $day;
				}
			}
		}
		update_post_meta( $post_id, 'jrnl_itinerary', $days );
		$intro = isset( $_POST['jrnl_itinerary_intro'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['jrnl_itinerary_intro'] ) ) ) : '';
		if ( '' === $intro ) {
			delete_post_meta( $post_id, 'jrnl_itinerary_intro' );
		} else {
			update_post_meta( $post_id, 'jrnl_itinerary_intro', wp_slash( $intro ) );
		}

		$faqs = array();
		if ( isset( $_POST['jrnl_faqs'] ) && is_array( $_POST['jrnl_faqs'] ) ) {
			foreach ( wp_unslash( $_POST['jrnl_faqs'] ) as $q ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part sanitised below.
				$q   = (array) $q;
				$row = array(
					'q' => sanitize_text_field( (string) ( $q['q'] ?? '' ) ),
					'a' => sanitize_textarea_field( (string) ( $q['a'] ?? '' ) ),
				);
				if ( '' !== $row['q'] && '' !== $row['a'] ) {
					$faqs[] = $row;
				}
			}
		}
		update_post_meta( $post_id, 'jrnl_faqs', $faqs );

		if ( isset( $_POST['jrnl_gallery_sent'] ) ) {
			$ids = isset( $_POST['jrnl_gallery'] ) && is_array( $_POST['jrnl_gallery'] ) ? array_map( 'absint', wp_unslash( $_POST['jrnl_gallery'] ) ) : array();
			$ids = array_values( array_unique( array_filter( $ids, 'wp_attachment_is_image' ) ) );
			update_post_meta( $post_id, 'jrnl_gallery', $ids );
		}
		$map_img = isset( $_POST['jrnl_map_image'] ) ? absint( wp_unslash( $_POST['jrnl_map_image'] ) ) : 0;
		if ( $map_img && wp_attachment_is_image( $map_img ) ) {
			update_post_meta( $post_id, 'jrnl_map_image', $map_img );
		} else {
			delete_post_meta( $post_id, 'jrnl_map_image' );
		}
		$map_url = isset( $_POST['jrnl_map_url'] ) ? trim( (string) wp_unslash( $_POST['jrnl_map_url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to a checked URL below.
		$src     = Blocks::map_src( $map_url );
		if ( '' === $map_url ) {
			delete_post_meta( $post_id, 'jrnl_map_url' );
		} else {
			// A usable link is kept as its clean embed address; anything else is kept as typed, with a warning in the box.
			update_post_meta( $post_id, 'jrnl_map_url', '' !== $src ? $src : sanitize_text_field( $map_url ) );
		}
		// phpcs:enable
	}
}
