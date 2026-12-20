<?php
/**
 * Prices in a spreadsheet: download a trip's dates with their prices and seats, change them in
 * Excel, Numbers or Google Sheets, and upload the file again. Journeyline shows what will change
 * before anything is saved, and changes only the dates in the file (matched by their ID column).
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Price_Sheet.
 */
final class Price_Sheet {

	const PAGE = 'journeyline-prices';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_journeyline_prices_export', array( __CLASS__, 'export' ) );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'button' ) );
	}

	/**
	 * The columns: key => [ heading, meta key ]. ID and trip are read only.
	 *
	 * @return array
	 */
	public static function columns() {
		return array(
			'id'          => array( 'ID (leave as it is)', '' ),
			'trip'        => array( 'Trip', '' ),
			'code'        => array( 'Trip code', '' ),
			'start'       => array( 'First day (YYYY-MM-DD)', 'jrnl_start' ),
			'end'         => array( 'Last day (YYYY-MM-DD)', 'jrnl_end' ),
			'book_by'     => array( 'Book by (YYYY-MM-DD)', 'jrnl_book_by' ),
			'price'       => array( 'Price per person', 'jrnl_price' ),
			'price_was'   => array( 'Was price per person', 'jrnl_price_was' ),
			'seats_total' => array( 'Seats in total', 'jrnl_seats_total' ),
		);
	}

	/**
	 * The page (reached from the Dates list).
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Prices in a spreadsheet', 'journeyline' ), __( 'Prices in a spreadsheet', 'journeyline' ), 'edit_others_posts', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * A button above the Dates list.
	 *
	 * @param string $which top or bottom.
	 */
	public static function button( $which ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' !== $which || ! $screen || 'edit-' . Content_Types::DEPARTURE !== $screen->id || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		echo '<div class="alignleft actions"><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Prices in a spreadsheet', 'journeyline' ) . '</a></div>';
	}

	/**
	 * Where the page is.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => Content_Types::TRIP, 'page' => self::PAGE ), $args ), admin_url( 'edit.php' ) );
	}

	/**
	 * The dates to put in the file: upcoming ones (or all), of one trip or every trip.
	 *
	 * @param int  $trip Trip (0 for all).
	 * @param bool $past Include past dates.
	 * @return int[]
	 */
	public static function departures( $trip = 0, $past = false ) {
		$meta = array();
		if ( $trip ) {
			$meta[] = array( 'key' => 'jrnl_trip_id', 'value' => (int) $trip );
		}
		if ( ! $past ) {
			$meta[] = array( 'key' => 'jrnl_start', 'value' => wp_date( 'Y-m-d' ), 'compare' => '>=', 'type' => 'DATE' );
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Content_Types::DEPARTURE,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page' => 2000,
					'fields'         => 'ids',
					'meta_key'       => 'jrnl_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin export.
					'orderby'        => 'meta_value',
					'order'          => 'ASC',
					'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin export.
				)
			)
		);
	}

	/**
	 * One date as a row.
	 *
	 * @param int $id Departure.
	 * @return array
	 */
	public static function row( $id ) {
		$trip = (int) get_post_meta( $id, 'jrnl_trip_id', true );
		$out  = array();
		foreach ( self::columns() as $key => $c ) {
			if ( 'id' === $key ) {
				$out[ $key ] = (string) $id;
			} elseif ( 'trip' === $key ) {
				$out[ $key ] = $trip ? get_the_title( $trip ) : '';
			} elseif ( 'code' === $key ) {
				$out[ $key ] = $trip ? (string) get_post_meta( $trip, 'jrnl_code', true ) : '';
			} else {
				$v           = get_post_meta( $id, $c[1], true );
				$out[ $key ] = is_numeric( $v ) ? (string) ( 0 + $v ) : (string) $v;
			}
		}
		return $out;
	}

	/**
	 * A cell safe to open in a spreadsheet: text that starts like a formula is kept as text.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function cell( $v ) {
		$v = (string) $v;
		return '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ? "'" . $v : $v;
	}

	/**
	 * Download the file.
	 */
	public static function export() {
		if ( ! current_user_can( 'edit_others_posts' ) || ! check_admin_referer( 'journeyline_prices_export' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		$trip = absint( $_GET['trip'] ?? 0 );
		$past = ! empty( $_GET['past'] );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="prices-' . ( $trip ? sanitize_file_name( (string) get_post_field( 'post_name', $trip ) ) . '-' : '' ) . wp_date( 'Y-m-d' ) . '.csv"' );
		$fh = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- so Excel reads it as UTF-8.
		fputcsv( $fh, wp_list_pluck( self::columns(), 0 ), ',', '"', '' );
		foreach ( self::departures( $trip, $past ) as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				fputcsv( $fh, array_map( array( __CLASS__, 'cell' ), array_values( self::row( $id ) ) ), ',', '"', '' );
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/**
	 * A date as it may come back from a spreadsheet: 2027-04-14 or 14/04/2027.
	 *
	 * @param string $v Cell.
	 * @return string|false Y-m-d, '' for empty, false when it can't be read.
	 */
	public static function date( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m ) ) {
			list( , $y, $mo, $d ) = $m;
		} elseif ( preg_match( '#^(\d{1,2})[/.](\d{1,2})[/.](\d{4})$#', $v, $m ) ) {
			list( , $d, $mo, $y ) = $m;
		} else {
			return false;
		}
		return checkdate( (int) $mo, (int) $d, (int) $y ) ? sprintf( '%04d-%02d-%02d', $y, $mo, $d ) : false;
	}

	/**
	 * Read an uploaded file into changes.
	 *
	 * @param string $file Path.
	 * @return array changes (list of id, label, fields => [ old, new ]), problems (list of words), same (count).
	 */
	public static function read( $file ) {
		$out = array(
			'changes'  => array(),
			'problems' => array(),
			'same'     => 0,
		);
		$fh  = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading the upload.
		if ( ! $fh ) {
			$out['problems'][] = __( 'The file couldn\'t be read.', 'journeyline' );
			return $out;
		}
		$first = (string) fgets( $fh );
		$first = preg_replace( '/^\xEF\xBB\xBF/', '', $first );
		$delim = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ( substr_count( $first, "\t" ) > substr_count( $first, ',' ) ? "\t" : ',' );
		$head  = array_map( 'trim', str_getcsv( trim( $first ), $delim, '"', '' ) );
		$map   = array();
		foreach ( self::columns() as $key => $c ) {
			$i = array_search( $c[0], $head, true );
			if ( false !== $i ) {
				$map[ $key ] = $i;
			}
		}
		if ( ! isset( $map['id'] ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reading the upload.
			$out['problems'][] = __( 'This file has no "ID (leave as it is)" column. Start from a file downloaded on this screen.', 'journeyline' );
			return $out;
		}
		$line = 1;
		while ( ( $cells = fgetcsv( $fh, 0, $delim, '"', '' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- reading rows.
			++$line;
			if ( ! array_filter( array_map( 'trim', array_map( 'strval', $cells ) ) ) ) {
				continue;
			}
			$id = absint( $cells[ $map['id'] ] ?? 0 );
			if ( ! $id || Content_Types::DEPARTURE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				/* translators: %d: line number */
				$out['problems'][] = sprintf( __( 'Line %d: no date with this ID that you can change, so it was skipped.', 'journeyline' ), $line );
				continue;
			}
			$now    = self::row( $id );
			$fields = array();
			$bad    = false;
			foreach ( $map as $key => $i ) {
				if ( in_array( $key, array( 'id', 'trip', 'code' ), true ) ) {
					continue;
				}
				$raw = trim( ltrim( (string) ( $cells[ $i ] ?? '' ), "'" ) );
				if ( in_array( $key, array( 'start', 'end', 'book_by' ), true ) ) {
					$new = self::date( $raw );
					if ( false === $new || ( '' === $new && 'book_by' !== $key ) ) {
						/* translators: 1: line number, 2: column heading */
						$out['problems'][] = sprintf( __( 'Line %1$d: "%2$s" isn\'t a date Journeyline can read (use 2027-04-14), so this line was skipped.', 'journeyline' ), $line, self::columns()[ $key ][0] );
						$bad = true;
						break;
					}
				} else {
					$raw = str_replace( array( ',', ' ', '$', 'US' ), '', $raw );
					if ( '' !== $raw && ( ! is_numeric( $raw ) || (float) $raw < 0 ) ) {
						/* translators: 1: line number, 2: column heading */
						$out['problems'][] = sprintf( __( 'Line %1$d: "%2$s" isn\'t a number, so this line was skipped.', 'journeyline' ), $line, self::columns()[ $key ][0] );
						$bad = true;
						break;
					}
					$new = '' === $raw ? '' : (string) ( 'seats_total' === $key ? absint( $raw ) : 0 + round( (float) $raw, 2 ) );
					if ( 'price_was' === $key && '0' === $new ) {
						$new = '';
					}
				}
				if ( $new !== $now[ $key ] ) {
					$fields[ $key ] = array( $now[ $key ], $new );
				}
			}
			if ( $bad ) {
				continue;
			}
			$start = $fields['start'][1] ?? $now['start'];
			$end   = $fields['end'][1] ?? $now['end'];
			if ( $end && $start && $end < $start ) {
				/* translators: %d: line number */
				$out['problems'][] = sprintf( __( 'Line %d: the last day is before the first, so this line was skipped.', 'journeyline' ), $line );
				continue;
			}
			if ( $fields ) {
				$out['changes'][] = array(
					'id'     => $id,
					'label'  => $now['trip'] . ', ' . ( $now['start'] ? wp_date( 'j M Y', strtotime( $now['start'] ) ) : '' ),
					'fields' => $fields,
				);
			} else {
				++$out['same'];
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reading the upload.
		return $out;
	}

	/**
	 * Save the changes read.
	 *
	 * @param array $changes From read().
	 * @return int Dates changed.
	 */
	public static function apply( $changes ) {
		$cols = self::columns();
		$n    = 0;
		foreach ( (array) $changes as $c ) {
			$id = (int) ( $c['id'] ?? 0 );
			if ( ! $id || Content_Types::DEPARTURE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			foreach ( (array) $c['fields'] as $key => $pair ) {
				if ( empty( $cols[ $key ][1] ) ) {
					continue;
				}
				if ( '' === $pair[1] && in_array( $key, array( 'price_was', 'book_by' ), true ) ) {
					delete_post_meta( $id, $cols[ $key ][1] );
				} else {
					update_post_meta( $id, $cols[ $key ][1], in_array( $key, array( 'start', 'end', 'book_by' ), true ) ? $pair[1] : ( 'seats_total' === $key ? absint( $pair[1] ) : (float) $pair[1] ) );
				}
			}
			if ( isset( $c['fields']['start'] ) ) { // Keep the readable title in step with the date.
				$trip = (int) get_post_meta( $id, 'jrnl_trip_id', true );
				wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => trim( ( $trip ? get_the_title( $trip ) : '' ) . ' · ' . wp_date( get_option( 'date_format' ), strtotime( (string) $c['fields']['start'][1] ) ) ),
					)
				);
			}
			clean_post_cache( $id );
			/**
			 * A date's prices or details were changed from a spreadsheet.
			 *
			 * @param int   $id     Departure.
			 * @param array $fields key => [ old, new ].
			 */
			do_action( 'journeyline_price_sheet_changed', $id, (array) $c['fields'] );
			++$n;
		}
		return $n;
	}

	/**
	 * Where the changes wait while being checked.
	 *
	 * @return string
	 */
	private static function key() {
		return 'journeyline_prices_' . get_current_user_id();
	}

	/**
	 * The screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Prices in a spreadsheet', 'journeyline' ) . '</h1>';
		$step = '';
		if ( isset( $_POST['jl_prices_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jl_prices_nonce'] ) ), 'journeyline_prices' ) ) {
			$step = sanitize_key( wp_unslash( $_POST['jl_step'] ?? '' ) );
		}
		if ( 'upload' === $step && ! empty( $_FILES['jl_prices_file']['tmp_name'] ) && is_uploaded_file( $_FILES['jl_prices_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary path from PHP.
			$read = self::read( $_FILES['jl_prices_file']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary path from PHP.
			set_transient( self::key(), $read['changes'], HOUR_IN_SECONDS );
			self::preview( $read );
			echo '</div>';
			return;
		}
		if ( 'apply' === $step ) {
			$changes = get_transient( self::key() );
			delete_transient( self::key() );
			$n = is_array( $changes ) ? self::apply( $changes ) : 0;
			/* translators: %d: number of dates */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d date changed.', '%d dates changed.', $n, 'journeyline' ), $n ) ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=' . Content_Types::DEPARTURE ) ) . '">' . esc_html__( 'See the dates', 'journeyline' ) . '</a></p></div>';
		}
		$trips = get_posts(
			array(
				'post_type'      => Content_Types::TRIP,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$trips = array_values( array_filter( $trips, array( I18n::class, 'is_original' ) ) );
		echo '<h2>' . esc_html__( '1. Download', 'journeyline' ) . '</h2><p>' . esc_html__( 'A file of your dates with their prices and seats. Open it in Excel, Numbers or Google Sheets.', 'journeyline' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_prices_export">';
		wp_nonce_field( 'journeyline_prices_export', '_wpnonce', false );
		echo '<p><label for="jl-prices-trip">' . esc_html__( 'Trip', 'journeyline' ) . '</label> <select id="jl-prices-trip" name="trip"><option value="0">' . esc_html__( 'Every trip', 'journeyline' ) . '</option>';
		foreach ( $trips as $t ) {
			$code = (string) get_post_meta( $t, 'jrnl_code', true );
			echo '<option value="' . esc_attr( (string) $t ) . '">' . esc_html( get_the_title( $t ) . ( '' !== $code ? ' (' . $code . ')' : '' ) ) . '</option>';
		}
		echo '</select> <label><input type="checkbox" name="past" value="1"> ' . esc_html__( 'Include past dates', 'journeyline' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Download the file', 'journeyline' ) . '</button></p></form>';
		echo '<h2>' . esc_html__( '2. Change it', 'journeyline' ) . '</h2><p>' . esc_html__( 'Change the prices, seats, book-by dates or the dates themselves. Leave the ID column as it is, and don\'t add rows: new dates are added on the Dates screen. To remove a "was" price, empty its cell. Save it as CSV.', 'journeyline' ) . '</p>';
		echo '<h2>' . esc_html__( '3. Upload it', 'journeyline' ) . '</h2><p>' . esc_html__( 'You\'ll see every change before anything is saved.', 'journeyline' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'journeyline_prices', 'jl_prices_nonce' );
		echo '<input type="hidden" name="jl_step" value="upload"><p><label for="jl-prices-file" class="screen-reader-text">' . esc_html__( 'Your file', 'journeyline' ) . '</label><input type="file" id="jl-prices-file" name="jl_prices_file" accept=".csv,text/csv" required></p>';
		echo '<p><button class="button">' . esc_html__( 'Check the changes', 'journeyline' ) . '</button></p></form></div>';
	}

	/**
	 * What will change, with a button to save it.
	 *
	 * @param array $read From read().
	 */
	private static function preview( $read ) {
		$cols = self::columns();
		if ( $read['problems'] ) {
			echo '<div class="notice notice-warning"><ul>';
			foreach ( $read['problems'] as $p ) {
				echo '<li>' . esc_html( $p ) . '</li>';
			}
			echo '</ul></div>';
		}
		if ( ! $read['changes'] ) {
			echo '<p>' . esc_html__( 'Nothing in the file is different from what\'s saved, so there\'s nothing to change.', 'journeyline' ) . '</p><p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back', 'journeyline' ) . '</a></p>';
			return;
		}
		$n = count( $read['changes'] );
		/* translators: %d: dates to change */
		$words = sprintf( _n( '%d date will change.', '%d dates will change.', $n, 'journeyline' ), $n );
		if ( $read['same'] ) {
			/* translators: %d: dates with no change */
			$words .= ' ' . sprintf( _n( '%d is the same as now.', '%d are the same as now.', (int) $read['same'], 'journeyline' ), (int) $read['same'] );
		}
		echo '<p>' . esc_html( $words ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Date', 'journeyline' ) . '</th><th scope="col">' . esc_html__( 'What changes', 'journeyline' ) . '</th><th scope="col">' . esc_html__( 'Now', 'journeyline' ) . '</th><th scope="col">' . esc_html__( 'Will be', 'journeyline' ) . '</th></tr></thead><tbody>';
		foreach ( $read['changes'] as $c ) {
			$first = true;
			foreach ( $c['fields'] as $key => $pair ) {
				echo '<tr><td>' . ( $first ? esc_html( $c['label'] ) : '' ) . '</td><td>' . esc_html( $cols[ $key ][0] ) . '</td><td>' . esc_html( '' !== $pair[0] ? $pair[0] : '(empty)' ) . '</td><td><strong>' . esc_html( '' !== $pair[1] ? $pair[1] : '(empty)' ) . '</strong></td></tr>';
				$first = false;
			}
		}
		echo '</tbody></table><form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'journeyline_prices', 'jl_prices_nonce' );
		echo '<input type="hidden" name="jl_step" value="apply"><p><button class="button button-primary">' . esc_html__( 'Save these changes', 'journeyline' ) . '</button> <a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'journeyline' ) . '</a></p></form>';
	}
}
