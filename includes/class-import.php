<?php
/**
 * Journeyline, then Settings, then Import: bring trips in from a spreadsheet, WP Travel Engine or WP Travel. Three steps:
 * choose where from, see what will be made (and what can't be brought across), then import. Trips
 * arrive as drafts to check; their departures go live when the trip is published. Running it again
 * skips trips already imported.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Import.
 */
final class Import {

	const PAGE   = 'journeyline-import';
	const SOURCE = 'jrnl_import_source';
	const MARK   = '_jrnl_imported';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_journeyline_import_template', array( __CLASS__, 'template' ) );
		add_action( 'admin_post_journeyline_import_read', array( __CLASS__, 'read' ) );
		add_action( 'admin_post_journeyline_import_run', array( __CLASS__, 'run' ) );
		add_action( 'admin_post_journeyline_import_cancel', array( __CLASS__, 'cancel' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'published' ), 10, 3 );
	}

	/**
	 * The page, under Trips.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Import trips', 'journeyline' ), __( 'Import', 'journeyline' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Where the page is.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => Content_Types::TRIP, 'page' => self::PAGE ), $args ), admin_url( 'edit.php' ) );
	}

	/**
	 * What was read, waiting to be imported (one person at a time each).
	 *
	 * @return string
	 */
	private static function key() {
		return 'journeyline_import_' . get_current_user_id();
	}

	/**
	 * Stop unless allowed.
	 *
	 * @param string $nonce Action.
	 */
	private static function check( $nonce ) {
		check_admin_referer( $nonce );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
	}

	/**
	 * Download the spreadsheet template.
	 */
	public static function template() {
		self::check( 'journeyline_import_template' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="journeyline-trips-template.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- so Excel reads it as UTF-8.
		foreach ( Import_Sources::template() as $row ) {
			fputcsv( $out, $row, ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
		exit;
	}

	/**
	 * Read a source and show what will be imported.
	 */
	public static function read() {
		self::check( 'journeyline_import_read' );
		$from = isset( $_POST['from'] ) ? sanitize_key( wp_unslash( $_POST['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in self::check() above.
		if ( 'csv' === $from ) {
			$file = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an uploaded file, checked below.
			$tmp  = (string) ( $file['tmp_name'] ?? '' );
			$name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
			if ( '' === $tmp || ! is_uploaded_file( $tmp ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? 1 ) ) {
				self::back( __( 'Choose a file to upload first.', 'journeyline' ) );
			}
			if ( ! preg_match( '/\.(csv|txt)$/i', $name ) ) {
				self::back( __( 'Upload the spreadsheet saved as CSV (in Excel or Numbers: File, then Save As or Export, then CSV; in Google Sheets: File, then Download, then CSV).', 'journeyline' ) );
			}
			if ( (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
				self::back( __( 'That file is larger than 5 MB. Split it into smaller files.', 'journeyline' ) );
			}
			$res = Import_Sources::csv( (string) file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded file, read once.
			if ( is_wp_error( $res ) ) {
				self::back( $res->get_error_message() );
			}
			$label = $name;
		} elseif ( isset( Import_Sources::plugins()[ $from ] ) ) {
			$res   = array( 'trips' => 'wte' === $from ? Import_Sources::wte() : Import_Sources::wpt(), 'problems' => array() );
			$label = Import_Sources::plugins()[ $from ][0];
		} else {
			self::back( __( 'Choose where to import from.', 'journeyline' ) );
		}
		set_transient( self::key(), array( 'from' => $from, 'label' => $label, 'trips' => $res['trips'], 'problems' => $res['problems'] ), HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'step' => 'check' ) ) );
		exit;
	}

	/**
	 * Back to the start with a message.
	 *
	 * @param string $msg Message.
	 */
	private static function back( $msg ) {
		set_transient( self::key() . '_msg', $msg, 300 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Start again.
	 */
	public static function cancel() {
		self::check( 'journeyline_import_cancel' );
		delete_transient( self::key() );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Import what was read.
	 */
	public static function run() {
		self::check( 'journeyline_import_run' );
		$read = get_transient( self::key() );
		if ( ! is_array( $read ) ) {
			self::back( __( 'That took a while, so the file was forgotten. Please start again.', 'journeyline' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- many trips, with photos.
		}
		wp_defer_term_counting( true );
		$made = array();
		$skip = 0;
		foreach ( (array) $read['trips'] as $t ) {
			if ( self::existing( (string) $t['key'] ) ) {
				++$skip;
				continue;
			}
			$id = self::create( $t );
			if ( ! is_wp_error( $id ) ) {
				$made[] = $id;
			}
		}
		wp_defer_term_counting( false );
		delete_transient( self::key() );
		set_transient( self::key() . '_done', array( 'made' => $made, 'skipped' => $skip, 'label' => $read['label'] ), HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'step' => 'done' ) ) );
		exit;
	}

	/**
	 * A trip already imported from this source.
	 *
	 * @param string $key Source key.
	 * @return int Trip, or 0.
	 */
	public static function existing( $key ) {
		if ( str_starts_with( (string) $key, 'csv:code:' ) ) {
			$hit = self::by_code( substr( (string) $key, 9 ) );
			if ( $hit ) {
				return $hit;
			}
		}
		$ids = get_posts(
			array(
				'post_type'      => Content_Types::TRIP,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- on import only.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- on import only.
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * The trip with this trip code, ignoring capitals.
	 *
	 * @param string $code Trip code.
	 * @return int Trip, or 0.
	 */
	public static function by_code( $code ) {
		$code = trim( (string) $code );
		if ( '' === $code ) {
			return 0;
		}
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'jrnl_code' AND LOWER(pm.meta_value) = %s AND p.post_type = %s AND p.post_status <> 'trash' LIMIT 1", strtolower( $code ), Content_Types::TRIP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one small lookup, on import only.
		return (int) $id;
	}

	/**
	 * Make one trip, as a draft, with its departures (drafts too, until the trip is published).
	 *
	 * @param array $t Trip, as Import_Sources gives it.
	 * @return int|\WP_Error Trip ID.
	 */
	public static function create( $t ) {
		$id = wp_insert_post(
			array(
				'post_type'    => Content_Types::TRIP,
				'post_status'  => 'draft',
				'post_title'   => (string) $t['title'],
				'post_content' => wp_kses_post( (string) $t['content'] ),
				'post_excerpt' => (string) $t['hook'],
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, self::SOURCE, (string) $t['key'] );
		if ( '' !== (string) ( $t['code'] ?? '' ) ) {
			update_post_meta( $id, 'jrnl_code', sanitize_text_field( (string) $t['code'] ) );
		}
		foreach ( array( 'hook' => 'jrnl_hook', 'days' => 'jrnl_days', 'nights' => 'jrnl_nights', 'min_age' => 'jrnl_min_age', 'group_min' => 'jrnl_group_min', 'group_max' => 'jrnl_group_max' ) as $k => $meta ) {
			if ( ! empty( $t[ $k ] ) ) {
				update_post_meta( $id, $meta, 'hook' === $k ? (string) $t[ $k ] : absint( $t[ $k ] ) );
			}
		}
		if ( (float) $t['price'] > 0 ) {
			update_post_meta( $id, 'jrnl_from_price', round( (float) $t['price'], 2 ) );
		}
		foreach ( array( 'highlights', 'included', 'excluded' ) as $k ) {
			if ( $t[ $k ] ) {
				update_post_meta( $id, 'jrnl_' . $k, array_values( array_map( 'sanitize_text_field', $t[ $k ] ) ) );
			}
		}
		$days = array();
		foreach ( (array) $t['itinerary'] as $d ) {
			$day = array(
				'title'     => sanitize_text_field( (string) ( $d['title'] ?? '' ) ),
				'body'      => sanitize_textarea_field( (string) ( $d['body'] ?? '' ) ),
				'meals'     => sanitize_text_field( (string) ( $d['meals'] ?? '' ) ),
				'overnight' => sanitize_text_field( (string) ( $d['overnight'] ?? '' ) ),
				'stop'      => 0,
			);
			if ( '' !== $day['title'] || '' !== $day['body'] ) {
				$days[] = $day;
			}
		}
		if ( $days ) {
			update_post_meta( $id, 'jrnl_itinerary', $days );
		}
		$faqs = array();
		foreach ( (array) $t['faqs'] as $f ) {
			if ( '' !== (string) $f['q'] && '' !== (string) $f['a'] ) {
				$faqs[] = array( 'q' => sanitize_text_field( (string) $f['q'] ), 'a' => sanitize_textarea_field( (string) $f['a'] ) );
			}
		}
		if ( $faqs ) {
			update_post_meta( $id, 'jrnl_faqs', $faqs );
		}

		// Photos: those already in the media library are used as they are; a web address is downloaded.
		$image = (int) $t['image'];
		if ( ! $image && '' !== (string) $t['image_url'] ) {
			$image = self::photo( (string) $t['image_url'], $id, (string) $t['title'] );
		}
		if ( $image && wp_attachment_is_image( $image ) ) {
			set_post_thumbnail( $id, $image );
		}
		$gallery = array_values( array_filter( array_map( 'absint', (array) $t['gallery'] ), 'wp_attachment_is_image' ) );
		if ( $gallery ) {
			update_post_meta( $id, 'jrnl_gallery', $gallery );
		}

		// Destinations (with their parents) and trip styles: found by name, or added.
		$dest = array();
		foreach ( (array) $t['destinations'] as $d ) {
			$term = self::term( (string) $d[0], Content_Types::DESTINATION, (string) $d[1] );
			if ( $term ) {
				$dest[] = $term;
			}
		}
		if ( $dest ) {
			wp_set_object_terms( $id, array_values( array_unique( $dest ) ), Content_Types::DESTINATION );
		}
		$styles = array_filter( array_map( fn( $s ) => self::term( (string) $s, Content_Types::STYLE ), (array) $t['styles'] ) );
		if ( $styles ) {
			wp_set_object_terms( $id, array_values( array_unique( $styles ) ), Content_Types::STYLE );
		}

		foreach ( (array) $t['departures'] as $d ) {
			$dep = wp_insert_post(
				array(
					'post_type'   => Content_Types::DEPARTURE,
					'post_status' => 'draft',
					'post_title'  => $t['title'] . ' · ' . $d['start'],
				),
				true
			);
			if ( is_wp_error( $dep ) ) {
				continue;
			}
			update_post_meta( $dep, self::MARK, 1 );
			update_post_meta( $dep, 'jrnl_trip_id', $id );
			update_post_meta( $dep, 'jrnl_start', (string) $d['start'] );
			update_post_meta( $dep, 'jrnl_end', (string) $d['end'] );
			update_post_meta( $dep, 'jrnl_price', round( (float) $d['price'], 2 ) );
			if ( ! empty( $d['seats'] ) ) {
				update_post_meta( $dep, 'jrnl_seats_total', absint( $d['seats'] ) );
			}
			update_post_meta( $dep, 'jrnl_seats_booked', 0 );
		}
		/**
		 * After a trip is imported.
		 *
		 * @param int   $id Trip ID.
		 * @param array $t  What was read.
		 */
		do_action( 'journeyline_trip_imported', $id, $t );
		return $id;
	}

	/**
	 * A term by name (under its parent), added if it isn't there.
	 *
	 * @param string $name   Name.
	 * @param string $tax    Taxonomy.
	 * @param string $parent Parent's name.
	 * @return int Term ID, or 0.
	 */
	private static function term( $name, $tax, $parent = '' ) {
		$name = trim( $name );
		if ( '' === $name ) {
			return 0;
		}
		$pid = '' !== $parent ? self::term( $parent, $tax ) : 0;
		$hit = get_terms( array( 'taxonomy' => $tax, 'name' => $name, 'parent' => $pid, 'hide_empty' => false, 'fields' => 'ids', 'number' => 1 ) );
		if ( is_array( $hit ) && $hit ) {
			return (int) $hit[0];
		}
		$made = wp_insert_term( $name, $tax, array( 'parent' => $pid ) );
		if ( is_wp_error( $made ) ) {
			return (int) $made->get_error_data( 'term_exists' );
		}
		return (int) $made['term_id'];
	}

	/**
	 * A photo from a web address: the one in the media library if it is there already, otherwise
	 * downloaded into it.
	 *
	 * @param string $url    Address.
	 * @param int    $trip   Trip.
	 * @param string $title  Trip name, for the alt text.
	 * @return int Attachment, or 0.
	 */
	private static function photo( $url, $trip, $title ) {
		$have = attachment_url_to_postid( $url );
		if ( $have ) {
			return $have;
		}
		if ( ! wp_http_validate_url( $url ) || ! preg_match( '/\.(jpe?g|png|webp|gif|avif)(\?.*)?$/i', $url ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_sideload_image( $url, $trip, $title, 'id' );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		/* translators: %s: trip name */
		update_post_meta( (int) $id, '_wp_attachment_image_alt', sprintf( __( 'Photo from %s', 'journeyline' ), $title ) );
		return (int) $id;
	}

	/**
	 * An imported trip is published: its imported departures go live with it.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function published( $new, $old, $post ) {
		if ( Content_Types::TRIP !== $post->post_type || 'publish' !== $new || 'publish' === $old || ! get_post_meta( $post->ID, self::SOURCE, true ) ) {
			return;
		}
		$deps = get_posts(
			array(
				'post_type'      => Content_Types::DEPARTURE,
				'post_status'    => 'draft',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once, on publishing.
					array( 'key' => 'jrnl_trip_id', 'value' => $post->ID ),
					array( 'key' => self::MARK, 'value' => 1 ),
				),
			)
		);
		foreach ( $deps as $d ) {
			wp_publish_post( $d );
		}
	}

	/**
	 * The page.
	 */
	public static function page() {
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show.
		echo '<div class="wrap jl-import"><h1>' . esc_html__( 'Import trips', 'journeyline' ) . '</h1>';
		$msg = get_transient( self::key() . '_msg' );
		if ( $msg ) {
			delete_transient( self::key() . '_msg' );
			echo '<div class="notice notice-error jl-import-msg"><p>' . esc_html( (string) $msg ) . '</p></div>';
		}
		$read = get_transient( self::key() );
		if ( 'done' === $step ) {
			self::page_done();
		} elseif ( 'check' === $step && is_array( $read ) ) {
			self::page_check( $read );
		} else {
			self::page_start();
		}
		echo '</div>';
	}

	/**
	 * Step one: where from.
	 */
	private static function page_start() {
		echo '<p>' . esc_html__( 'Bring your trips in from a spreadsheet, or from another travel plugin on this site. You see what will be made before anything is added. Trips arrive as drafts for you to check; their dates go live when you publish each trip. Run it again later and trips already imported are skipped.', 'journeyline' ) . '</p>';

		echo '<h2>' . esc_html__( 'From a spreadsheet', 'journeyline' ) . '</h2><ol>';
		echo '<li><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_import_template' ), 'journeyline_import_template' ) ) . '">' . esc_html__( 'Download the template', 'journeyline' ) . '</a> ' . esc_html__( 'and open it in Excel, Numbers or Google Sheets.', 'journeyline' ) . '</li>';
		echo '<li>' . esc_html__( 'Put one trip on each row. Delete the example row. In a cell with several things (highlights, dates, trip styles), put each on its own line or separate them with |.', 'journeyline' ) . '</li>';
		echo '<li>' . esc_html__( 'Dates: 2027-04-14 or 14/04/2027 (day first). A date with its own price: 2027-04-14 @ 1550. Destinations inside others: Pakistan > Hunza Valley. Photo: a web address of the image.', 'journeyline' ) . '</li>';
		echo '<li>' . esc_html__( 'Save it as CSV and upload it here.', 'journeyline' ) . '</li></ol>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'journeyline_import_read' );
		echo '<input type="hidden" name="action" value="journeyline_import_read"><input type="hidden" name="from" value="csv">';
		echo '<p><label for="jl-import-file">' . esc_html__( 'Spreadsheet (CSV)', 'journeyline' ) . '</label><br><input type="file" id="jl-import-file" name="file" accept=".csv,text/csv" required></p>';
		submit_button( __( 'Upload and check', 'journeyline' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<h2>' . esc_html__( 'From another travel plugin', 'journeyline' ) . '</h2>';
		$any = false;
		foreach ( Import_Sources::plugins() as $k => $p ) {
			if ( ! $p[1] ) {
				continue;
			}
			$any = true;
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jl-import-plugin">';
			wp_nonce_field( 'journeyline_import_read' );
			echo '<input type="hidden" name="action" value="journeyline_import_read"><input type="hidden" name="from" value="' . esc_attr( $k ) . '">';
			/* translators: 1: plugin name, 2: number of trips */
			echo '<p>' . esc_html( sprintf( _n( '%1$s: %2$d trip on this site.', '%1$s: %2$d trips on this site.', $p[1], 'journeyline' ), $p[0], $p[1] ) ) . ' ';
			/* translators: %s: plugin name */
			submit_button( sprintf( __( 'Check what comes from %s', 'journeyline' ), $p[0] ), 'secondary', 'submit', false );
			echo '</p></form>';
		}
		if ( ! $any ) {
			echo '<p>' . esc_html__( 'No trips from WP Travel Engine or WP Travel were found on this site. If you use one of them, its trips are found here whether the plugin is switched on or off.', 'journeyline' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Your old plugin\'s trips aren\'t changed or removed. Bookings, payments and reviews stay in the old plugin.', 'journeyline' ) . '</p>';
		}
	}

	/**
	 * Step two: what will be made.
	 *
	 * @param array $read What was read.
	 */
	private static function page_check( $read ) {
		$trips = (array) $read['trips'];
		$new   = 0;
		/* translators: %s: file or plugin name */
		echo '<p>' . esc_html( sprintf( __( 'From %s:', 'journeyline' ), (string) $read['label'] ) ) . '</p>';
		if ( $read['problems'] ) {
			echo '<div class="notice notice-warning inline jl-import-problems"><p><strong>' . esc_html__( 'Things to know', 'journeyline' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
			foreach ( (array) $read['problems'] as $p ) {
				echo '<li>' . esc_html( (string) $p ) . '</li>';
			}
			echo '</ul></div>';
		}
		if ( $trips ) {
			echo '<table class="widefat striped jl-import-table"><thead><tr><th>' . esc_html__( 'Trip', 'journeyline' ) . '</th><th>' . esc_html__( 'Days', 'journeyline' ) . '</th><th>' . esc_html__( 'From', 'journeyline' ) . '</th><th>' . esc_html__( 'Itinerary', 'journeyline' ) . '</th><th>' . esc_html__( 'Dates', 'journeyline' ) . '</th><th>' . esc_html__( 'Photos', 'journeyline' ) . '</th><th>' . esc_html__( 'Notes', 'journeyline' ) . '</th></tr></thead><tbody>';
			foreach ( $trips as $t ) {
				$have  = self::existing( (string) $t['key'] );
				$new  += $have ? 0 : 1;
				$photo = ( $t['image'] || '' !== (string) $t['image_url'] ? 1 : 0 ) + count( (array) $t['gallery'] );
				$notes = array_values( (array) $t['notes'] );
				if ( $have ) {
					array_unshift( $notes, __( 'Already imported: skipped.', 'journeyline' ) );
				}
				echo '<tr' . ( $have ? ' class="jl-import-skip" style="opacity:.6"' : '' ) . '><td><strong>' . esc_html( (string) $t['title'] ) . '</strong>';
				if ( $have ) {
					echo ' <a href="' . esc_url( (string) get_edit_post_link( $have ) ) . '">' . esc_html__( 'Open', 'journeyline' ) . '</a>';
				}
				echo '</td><td>' . esc_html( $t['days'] ? (string) $t['days'] : '' ) . '</td><td>' . esc_html( $t['price'] > 0 ? wp_strip_all_tags( Departures::price( (float) $t['price'] ) ) : '' ) . '</td>';
				/* translators: %d: number of days */
				echo '<td>' . esc_html( $t['itinerary'] ? sprintf( _n( '%d day', '%d days', count( $t['itinerary'] ), 'journeyline' ), count( $t['itinerary'] ) ) : '' ) . '</td>';
				echo '<td>' . esc_html( (string) count( (array) $t['departures'] ) ) . '</td><td>' . esc_html( (string) $photo ) . '</td><td>' . esc_html( implode( ' ', $notes ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p>';
		if ( $new ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
			wp_nonce_field( 'journeyline_import_run' );
			echo '<input type="hidden" name="action" value="journeyline_import_run">';
			/* translators: %d: number of trips */
			submit_button( sprintf( _n( 'Import %d trip as a draft', 'Import %d trips as drafts', $new, 'journeyline' ), $new ), 'primary', 'submit', false );
			echo '</form> ';
		} else {
			echo '<strong>' . esc_html__( 'Nothing new to import.', 'journeyline' ) . '</strong> ';
		}
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_import_cancel' ), 'journeyline_import_cancel' ) ) . '">' . esc_html__( 'Start again', 'journeyline' ) . '</a></p>';
	}

	/**
	 * Step three: done.
	 */
	private static function page_done() {
		$done = get_transient( self::key() . '_done' );
		if ( ! is_array( $done ) ) {
			self::page_start();
			return;
		}
		$n = count( (array) $done['made'] );
		/* translators: 1: number of trips, 2: file or plugin name */
		echo '<div class="notice notice-success inline jl-import-done"><p>' . esc_html( sprintf( _n( '%1$d trip imported from %2$s, as a draft.', '%1$d trips imported from %2$s, as drafts.', $n, 'journeyline' ), $n, (string) $done['label'] ) );
		if ( $done['skipped'] ) {
			/* translators: %d: number of trips */
			echo ' ' . esc_html( sprintf( _n( '%d was already here and was skipped.', '%d were already here and were skipped.', (int) $done['skipped'], 'journeyline' ), (int) $done['skipped'] ) );
		}
		echo '</p></div>';
		if ( $n ) {
			echo '<p>' . esc_html__( 'Open each trip, check it, add anything missing, and publish it. Its dates go live when you do.', 'journeyline' ) . '</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( (array) $done['made'] as $id ) {
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Import more', 'journeyline' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&post_status=draft' ) ) . '">' . esc_html__( 'See draft trips', 'journeyline' ) . '</a></p>';
	}
}
