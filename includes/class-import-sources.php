<?php
/**
 * Where imported trips come from: a spreadsheet (CSV), WP Travel Engine or WP Travel. Each source
 * turns its trips into one plain shape that Import::create() understands. The other plugins don't
 * need to be active: their trips are read straight from the database.
 *
 * A trip: key, title, content (HTML), hook, days, nights, min_age, group_min, group_max, price,
 * highlights, included, excluded (lists of text), itinerary (list of title, body, meals, overnight),
 * faqs (list of q, a), image (attachment ID), image_url, gallery (attachment IDs), destinations
 * (list of [name, parent name]), styles (names), departures (list of start, end, price, seats),
 * notes (what couldn't be brought across).
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Import sources.
 */
final class Import_Sources {

	const LIMIT = 300; // Trips read in one go; run the import again for the rest.

	/**
	 * The plugins we can import from, with how many trips each has here.
	 *
	 * @return array key => [name, count]
	 */
	public static function plugins() {
		return array(
			'wte' => array( 'WP Travel Engine', self::count( 'trip', 'wp_travel_engine_setting' ) ),
			'wpt' => array( 'WP Travel', self::count( 'itineraries', 'wp_travel_trip_duration' ) ),
		);
	}

	/**
	 * How many trips of another plugin are in the database.
	 *
	 * @param string $type Post type.
	 * @param string $meta A meta key only that plugin's trips have.
	 * @return int
	 */
	private static function count( $type, $meta ) {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the other plugin may be switched off, so its post type isn't registered; counted on the import page only.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status IN ('publish','draft','pending','private','future')",
				$meta,
				$type
			)
		);
	}

	/**
	 * Another plugin's trips, oldest first.
	 *
	 * @param string $type Post type.
	 * @return \WP_Post[]
	 */
	private static function posts( $type ) {
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'   => self::LIMIT,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);
		// With WPML, each translation is a post of its own: take the originals only.
		if ( I18n::active() ) {
			$posts = array_values( array_filter( $posts, fn( $p ) => I18n::original( $p->ID, $type ) === (int) $p->ID ) );
		}
		return $posts;
	}

	// ------------------------------------------------------------------------------------------
	// WP Travel Engine.
	// ------------------------------------------------------------------------------------------

	/**
	 * WP Travel Engine's trips.
	 *
	 * @return array Trips.
	 */
	public static function wte() {
		$out = array();
		foreach ( self::posts( 'trip' ) as $p ) {
			$s = get_post_meta( $p->ID, 'wp_travel_engine_setting', true );
			if ( ! is_array( $s ) ) {
				continue;
			}
			$t          = self::blank( 'wte:' . $p->ID, $p );
			$hours      = 'hours' === ( $s['trip_duration_unit'] ?? 'days' );
			$t['days']  = $hours ? 1 : absint( $s['trip_duration'] ?? 0 );
			$t['nights'] = $hours ? 0 : absint( $s['trip_duration_nights'] ?? 0 );
			if ( '' === trim( wp_strip_all_tags( $t['content'] ) ) ) {
				$t['content'] = (string) ( $s['tab_content']['1_wpeditor'] ?? '' );
			}
			if ( 'true' === (string) ( $s['min_max_age_enable'] ?? '' ) ) {
				$t['min_age'] = absint( get_post_meta( $p->ID, 'wp_travel_engine_trip_min_age', true ) );
			}
			$t['group_min'] = absint( get_post_meta( $p->ID, '_s_min_pax', true ) ?: ( $s['trip_minimum_pax'] ?? 0 ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- either place.
			$t['group_max'] = absint( get_post_meta( $p->ID, '_s_max_pax', true ) );
			$t['highlights'] = array_values( array_filter( array_map( fn( $h ) => self::line( is_array( $h ) ? ( $h['highlight_text'] ?? '' ) : $h ), (array) ( $s['trip_highlights'] ?? array() ) ) ) );
			$t['included']   = self::items( (string) ( $s['cost']['cost_includes'] ?? '' ) );
			$t['excluded']   = self::items( (string) ( $s['cost']['cost_excludes'] ?? '' ) );

			$it   = (array) ( $s['itinerary'] ?? array() );
			$adv  = (array) ( get_post_meta( $p->ID, 'wte_advanced_itinerary', true )['advanced_itinerary'] ?? array() );
			foreach ( (array) ( $it['itinerary_title'] ?? array() ) as $k => $title ) {
				$meals = (array) ( $adv['meals_included'][ $k ] ?? array() );
				$t['itinerary'][] = array(
					'title'     => self::line( (string) $title ),
					'body'      => self::text( (string) ( $it['itinerary_content'][ $k ] ?? '' ) ),
					'meals'     => self::line( implode( ', ', array_map( 'ucfirst', array_map( 'strval', $meals ) ) ) ),
					'overnight' => self::line( (string) ( $adv['overnight'][ $k ]['at'] ?? '' ) ),
				);
			}
			$faq = (array) ( $s['faq'] ?? array() );
			foreach ( (array) ( $faq['faq_title'] ?? array() ) as $k => $q ) {
				$t['faqs'][] = array( 'q' => self::line( (string) $q ), 'a' => self::text( (string) ( $faq['faq_content'][ $k ] ?? '' ) ) );
			}
			$gallery      = (array) get_post_meta( $p->ID, 'wpte_gallery_id', true );
			unset( $gallery['enable'] );
			$t['gallery'] = array_values( array_filter( array_map( 'absint', $gallery ) ) );

			$t['destinations'] = self::terms( $p->ID, 'destination' );
			$t['styles']       = array_merge( self::names( $p->ID, 'activities' ), self::names( $p->ID, 'trip_types' ) );

			// Prices and dates are in packages: the lowest adult (main) price, and each package's dates.
			$prices = array();
			foreach ( array_filter( array_map( 'absint', (array) get_post_meta( $p->ID, 'packages_ids', true ) ) ) as $pkg ) {
				$cats  = (array) get_post_meta( $pkg, 'package-categories', true );
				$main  = (string) get_post_meta( $pkg, '_primary_category_id', true );
				$main  = '' !== $main ? $main : (string) array_key_first( (array) ( $cats['prices'] ?? array() ) );
				$price = (float) ( $cats['prices'][ $main ] ?? 0 );
				if ( ! empty( $cats['enabled_sale'][ $main ] ) && (float) ( $cats['sale_prices'][ $main ] ?? 0 ) > 0 ) {
					$price = (float) $cats['sale_prices'][ $main ];
				}
				if ( $price > 0 ) {
					$prices[] = $price;
				}
				$repeating = false;
				foreach ( (array) get_post_meta( $pkg, 'package-dates', true ) as $d ) {
					if ( ! is_array( $d ) || empty( $d['dtstart'] ) ) {
						continue;
					}
					if ( ! empty( $d['is_recurring'] ) ) {
						$repeating = true;
						continue;
					}
					$t['departures'][] = array( 'start' => (string) $d['dtstart'], 'end' => '', 'price' => $price, 'seats' => absint( $d['seats'] ?? 0 ) );
				}
				if ( $repeating ) {
					$t['notes']['repeat'] = __( 'Repeating dates (such as every day) aren\'t brought across: add your departures in Journeyline.', 'journeyline' );
				}
			}
			if ( ! $prices ) {
				$old = (float) get_post_meta( $p->ID, 'wp_travel_engine_setting_trip_price', true );
				$old = $old > 0 ? $old : (float) ( $s['trip_price'] ?? 0 );
				if ( $old > 0 ) {
					$prices[] = $old;
				}
			}
			$t['price'] = $prices ? min( $prices ) : 0;
			$out[]      = self::finish( $t );
		}
		return $out;
	}

	// ------------------------------------------------------------------------------------------
	// WP Travel.
	// ------------------------------------------------------------------------------------------

	/**
	 * WP Travel's trips.
	 *
	 * @return array Trips.
	 */
	public static function wpt() {
		global $wpdb;
		$tables = self::wpt_tables();
		$out    = array();
		foreach ( self::posts( 'itineraries' ) as $p ) {
			$t = self::blank( 'wpt:' . $p->ID, $p );
			if ( '' === trim( wp_strip_all_tags( $t['content'] ) ) ) {
				$t['content'] = (string) get_post_meta( $p->ID, 'wp_travel_overview', true );
			}
			$fmt          = get_post_meta( $p->ID, 'wp_travel_trip_duration_formating', true );
			$t['days']    = absint( is_array( $fmt ) && isset( $fmt['days'] ) ? $fmt['days'] : get_post_meta( $p->ID, 'wp_travel_trip_duration', true ) );
			$t['nights']  = absint( is_array( $fmt ) && isset( $fmt['nights'] ) ? $fmt['nights'] : get_post_meta( $p->ID, 'wp_travel_trip_duration_night', true ) );
			if ( ! $t['days'] && is_array( $fmt ) && ! empty( $fmt['hours'] ) ) {
				$t['days'] = 1;
			}
			$t['group_min'] = absint( get_post_meta( $p->ID, 'wp_travel_group_min_size', true ) );
			$t['group_max'] = absint( get_post_meta( $p->ID, 'wp_travel_group_size', true ) );
			$t['included']  = self::items( (string) get_post_meta( $p->ID, 'wp_travel_trip_include', true ) );
			$t['excluded']  = self::items( (string) get_post_meta( $p->ID, 'wp_travel_trip_exclude', true ) );
			foreach ( (array) get_post_meta( $p->ID, 'wp_travel_trip_itinerary_data', true ) as $d ) {
				if ( is_array( $d ) ) {
					$title            = self::line( (string) ( $d['title'] ?? '' ) );
					$t['itinerary'][] = array( 'title' => '' !== $title ? $title : self::line( (string) ( $d['label'] ?? '' ) ), 'body' => self::text( (string) ( $d['desc'] ?? '' ) ), 'meals' => '', 'overnight' => '' );
				}
			}
			$qs = (array) get_post_meta( $p->ID, 'wp_travel_faq_question', true );
			$as = (array) get_post_meta( $p->ID, 'wp_travel_faq_answer', true );
			foreach ( $qs as $k => $q ) {
				$t['faqs'][] = array( 'q' => self::line( (string) $q ), 'a' => self::text( (string) ( $as[ $k ] ?? '' ) ) );
			}
			$t['gallery']      = array_values( array_filter( array_map( 'absint', (array) get_post_meta( $p->ID, 'wp_travel_itinerary_gallery_ids', true ) ) ) );
			$t['destinations'] = self::terms( $p->ID, 'travel_locations' );
			$t['styles']       = array_merge( self::names( $p->ID, 'itinerary_types' ), self::names( $p->ID, 'activity' ) );

			// Prices: each pricing's lowest category price (the sale price when on sale).
			$by_pricing = array();
			if ( $tables ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.id AS pid, p.max_pax, c.regular_price, c.is_sale, c.sale_price FROM {$wpdb->prefix}wt_pricings p LEFT JOIN {$wpdb->prefix}wt_price_category_relation c ON c.pricing_id = p.id WHERE p.trip_id = %d", $p->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WP Travel's own tables, read once on import.
				foreach ( (array) $rows as $r ) {
					$price = ! empty( $r['is_sale'] ) && (float) $r['sale_price'] > 0 ? (float) $r['sale_price'] : (float) $r['regular_price'];
					if ( $price > 0 ) {
						$by_pricing[ (int) $r['pid'] ] = isset( $by_pricing[ (int) $r['pid'] ] ) ? min( $by_pricing[ (int) $r['pid'] ], $price ) : $price;
					}
				}
			}
			$t['price'] = $by_pricing ? min( $by_pricing ) : (float) get_post_meta( $p->ID, 'wp_travel_trip_price', true );
			if ( $tables ) {
				$dates = $wpdb->get_results( $wpdb->prepare( "SELECT start_date, end_date, recurring, pricing_ids FROM {$wpdb->prefix}wt_dates WHERE trip_id = %d ORDER BY start_date", $p->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
				foreach ( (array) $dates as $d ) {
					if ( ! empty( $d['recurring'] ) ) {
						$t['notes']['repeat'] = __( 'Repeating dates (such as every day) aren\'t brought across: add your departures in Journeyline.', 'journeyline' );
						continue;
					}
					$ids    = array_filter( array_map( 'absint', explode( ',', (string) $d['pricing_ids'] ) ) );
					$prices = $ids ? array_intersect_key( $by_pricing, array_flip( $ids ) ) : $by_pricing;
					$t['departures'][] = array( 'start' => (string) $d['start_date'], 'end' => (string) $d['end_date'], 'price' => $prices ? min( $prices ) : $t['price'], 'seats' => $t['group_max'] );
				}
			}
			$out[] = self::finish( $t );
		}
		return $out;
	}

	/**
	 * Whether WP Travel's price and date tables are here (WP Travel 4 and later).
	 *
	 * @return bool
	 */
	private static function wpt_tables() {
		global $wpdb;
		$name = $wpdb->prefix . 'wt_dates';
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a check, once.
	}

	// ------------------------------------------------------------------------------------------
	// A spreadsheet.
	// ------------------------------------------------------------------------------------------

	/**
	 * The spreadsheet's columns: what each heading means. Headings are matched without spaces,
	 * capitals or punctuation, so "From price", "from-price" and "FROM PRICE" are the same.
	 *
	 * @return array
	 */
	private static function columns() {
		return array(
			'title'        => array( 'tripname', 'trip', 'name', 'title' ),
			'code'         => array( 'tripcode', 'code', 'reference', 'ref', 'sku' ),
			'hook'         => array( 'shortline', 'hook', 'tagline', 'summary', 'excerpt' ),
			'content'      => array( 'description', 'about', 'overview', 'story' ),
			'days'         => array( 'days', 'duration', 'lengthindays' ),
			'nights'       => array( 'nights' ),
			'price'        => array( 'fromprice', 'price', 'pricefrom', 'priceperperson' ),
			'destinations' => array( 'destination', 'destinations', 'country', 'countries', 'region' ),
			'styles'       => array( 'tripstyle', 'tripstyles', 'style', 'styles', 'theme', 'themes', 'activity', 'activities' ),
			'min_age'      => array( 'minimumage', 'minage' ),
			'group_min'    => array( 'groupmin', 'mingroup', 'minimumgroup', 'groupminimum' ),
			'group_max'    => array( 'groupmax', 'maxgroup', 'maximumgroup', 'groupmaximum', 'groupsize' ),
			'highlights'   => array( 'highlights' ),
			'included'     => array( 'included', 'includes', 'whatsincluded' ),
			'excluded'     => array( 'notincluded', 'excluded', 'excludes', 'whatsnotincluded' ),
			'departures'   => array( 'departures', 'dates', 'departuredates' ),
			'image_url'    => array( 'photo', 'image', 'featuredimage', 'mainphoto' ),
		);
	}

	/**
	 * Read a spreadsheet saved as CSV.
	 *
	 * @param string $raw The file's contents.
	 * @return array{trips:array,problems:array}|\WP_Error
	 */
	public static function csv( $raw ) {
		$raw = (string) $raw;
		if ( str_starts_with( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 ); // Excel's marker at the start of a UTF-8 file.
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = (string) mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' ); // Older Excel saves this way.
		}
		$first = strtok( $raw, "\n" );
		$delim = ',';
		foreach ( array( ';', "\t" ) as $d ) {
			if ( substr_count( (string) $first, $d ) > substr_count( (string) $first, $delim ) ) {
				$delim = $d; // Excel in many countries uses semicolons.
			}
		}
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in memory, to read quoted cells that run over several lines.
		fwrite( $fh, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- as above.
		rewind( $fh );
		$head = fgetcsv( $fh, 0, $delim, '"', '' );
		if ( ! is_array( $head ) || count( array_filter( $head ) ) < 1 ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
			return new \WP_Error( 'journeyline_import_empty', __( 'The file is empty, or its first row has no headings.', 'journeyline' ) );
		}
		$map      = array();
		$problems = array();
		$lookup   = array();
		foreach ( self::columns() as $field => $names ) {
			foreach ( $names as $n ) {
				$lookup[ $n ] = $field;
			}
		}
		foreach ( $head as $i => $h ) {
			$k = strtolower( (string) preg_replace( '/[^a-z0-9]/i', '', (string) $h ) );
			if ( '' === $k ) {
				continue;
			}
			if ( isset( $lookup[ $k ] ) ) {
				$map[ $i ] = array( $lookup[ $k ] );
			} elseif ( preg_match( '/^day(\d+)(title|name|heading)$/', $k, $m ) ) {
				$map[ $i ] = array( 'day', (int) $m[1], 'title' );
			} elseif ( preg_match( '/^day(\d+)(text|body|description|details|)$/', $k, $m ) ) {
				$map[ $i ] = array( 'day', (int) $m[1], 'body' );
			} elseif ( preg_match( '/^day(\d+)(meals)$/', $k, $m ) ) {
				$map[ $i ] = array( 'day', (int) $m[1], 'meals' );
			} elseif ( preg_match( '/^day(\d+)(overnight|stay|accommodation)$/', $k, $m ) ) {
				$map[ $i ] = array( 'day', (int) $m[1], 'overnight' );
			} elseif ( preg_match( '/^(question|q)(\d+)$/', $k, $m ) ) {
				$map[ $i ] = array( 'faq', (int) $m[2], 'q' );
			} elseif ( preg_match( '/^(answer|a)(\d+)$/', $k, $m ) ) {
				$map[ $i ] = array( 'faq', (int) $m[2], 'a' );
			} else {
				/* translators: %s: column heading */
				$problems[] = sprintf( __( 'The column "%s" isn\'t one Journeyline knows, so it was left out.', 'journeyline' ), self::line( (string) $h ) );
			}
		}
		if ( ! in_array( array( 'title' ), $map, true ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
			return new \WP_Error( 'journeyline_import_title', __( 'There is no "Trip name" column. Start from the template, or name the column with your trip names "Trip name".', 'journeyline' ) );
		}
		$trips   = array();
		$row     = 1;
		$seen    = array();
		$example = false;
		while ( ( $cells = fgetcsv( $fh, 0, $delim, '"', '' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- reading rows.
			++$row;
			if ( count( $trips ) >= self::LIMIT ) {
				/* translators: %d: number of trips */
				$problems[] = sprintf( __( 'Only the first %d trips are read at a time. Import these, then upload the file again for the rest.', 'journeyline' ), self::LIMIT );
				break;
			}
			if ( ! is_array( $cells ) || ! array_filter( array_map( 'trim', array_map( 'strval', $cells ) ) ) ) {
				continue; // An empty row.
			}
			$t    = self::blank( '' );
			$days = array();
			$faqs = array();
			foreach ( $map as $i => $m ) {
				$v = trim( (string) ( $cells[ $i ] ?? '' ) );
				if ( '' === $v ) {
					continue;
				}
				switch ( $m[0] ) {
					case 'title':
					case 'hook':
						$t[ $m[0] ] = self::line( $v );
						break;
					case 'code':
						$t['code'] = mb_substr( self::line( $v ), 0, 30 );
						break;
					case 'content':
						$t['content'] = $v;
						break;
					case 'days':
					case 'nights':
					case 'min_age':
					case 'group_min':
					case 'group_max':
						$n = self::number( $v );
						if ( null === $n ) {
							/* translators: 1: row number, 2: the value */
							$problems[] = sprintf( __( 'Row %1$d: "%2$s" isn\'t a number, so it was left out.', 'journeyline' ), $row, self::line( $v ) );
						} else {
							$t[ $m[0] ] = (int) $n;
						}
						break;
					case 'price':
						$n = self::number( $v );
						if ( null === $n ) {
							/* translators: 1: row number, 2: the value */
							$problems[] = sprintf( __( 'Row %1$d: the price "%2$s" isn\'t a number, so it was left out.', 'journeyline' ), $row, self::line( $v ) );
						} else {
							$t['price'] = $n;
						}
						break;
					case 'highlights':
					case 'included':
					case 'excluded':
						$t[ $m[0] ] = self::items( $v );
						break;
					case 'destinations':
						foreach ( self::split( $v ) as $d ) {
							$parts = array_values( array_filter( array_map( array( __CLASS__, 'line' ), explode( '>', $d ) ) ) );
							$prev  = '';
							foreach ( $parts as $part ) {
								$t['destinations'][] = array( $part, $prev );
								$prev                = $part;
							}
						}
						break;
					case 'styles':
						$t['styles'] = array_merge( $t['styles'], array_map( array( __CLASS__, 'line' ), self::split( $v ) ) );
						break;
					case 'departures':
						foreach ( self::split( $v ) as $item ) {
							$bits  = array_map( 'trim', explode( '@', $item, 2 ) );
							$start = self::date( $bits[0] );
							$price = isset( $bits[1] ) ? self::number( $bits[1] ) : 0;
							if ( '' === $start ) {
								/* translators: 1: row number, 2: the date as written */
								$problems[] = sprintf( __( 'Row %1$d: the date "%2$s" wasn\'t understood. Write dates like 2027-04-14 or 14/04/2027.', 'journeyline' ), $row, self::line( $item ) );
								continue;
							}
							$t['departures'][] = array( 'start' => $start, 'end' => '', 'price' => (float) $price, 'seats' => 0 );
						}
						break;
					case 'image_url':
						$t['image_url'] = esc_url_raw( $v );
						break;
					case 'day':
						$days[ $m[1] ][ $m[2] ] = 'body' === $m[2] ? $v : self::line( $v );
						break;
					case 'faq':
						$faqs[ $m[1] ][ $m[2] ] = $v;
						break;
				}
			}
			if ( '' === $t['title'] ) {
				/* translators: %d: row number */
				$problems[] = sprintf( __( 'Row %d has no trip name, so it was left out.', 'journeyline' ), $row );
				continue;
			}
			if ( str_starts_with( strtolower( $t['title'] ), 'example trip (delete' ) || strtolower( $t['title'] ) === strtolower( __( 'Example trip (delete this row)', 'journeyline' ) ) ) {
				$example = true;
				continue; // The template's example row.
			}
			ksort( $days );
			foreach ( $days as $d ) {
				$t['itinerary'][] = array( 'title' => (string) ( $d['title'] ?? '' ), 'body' => (string) ( $d['body'] ?? '' ), 'meals' => (string) ( $d['meals'] ?? '' ), 'overnight' => (string) ( $d['overnight'] ?? '' ) );
			}
			ksort( $faqs );
			foreach ( $faqs as $f ) {
				if ( '' !== (string) ( $f['q'] ?? '' ) && '' !== (string) ( $f['a'] ?? '' ) ) {
					$t['faqs'][] = array( 'q' => self::line( (string) $f['q'] ), 'a' => (string) $f['a'] );
				}
			}
			$key = '' !== $t['code'] ? 'code:' . strtolower( $t['code'] ) : sanitize_title( $t['title'] ); // A trip code, when there is one, is what tells trips apart.
			if ( isset( $seen[ $key ] ) ) {
				/* translators: 1: row number, 2: trip name, 3: earlier row number */
				$problems[] = sprintf( __( 'Row %1$d: "%2$s" is already on row %3$d, so it was left out.', 'journeyline' ), $row, $t['title'], $seen[ $key ] );
				continue;
			}
			$seen[ $key ] = $row;
			$t['key']     = 'csv:' . $key;
			$trips[]      = self::finish( $t );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
		if ( ! $trips ) {
			$problems[] = $example ? __( 'Only the example row was found. Add your trips on the rows below it, delete the example row, and upload the file again.', 'journeyline' ) : __( 'No trips were found under the headings.', 'journeyline' );
		}
		return array( 'trips' => $trips, 'problems' => $problems );
	}

	/**
	 * The template: the headings, and one example row to show the format.
	 *
	 * @return array Rows.
	 */
	public static function template() {
		return array(
			array( 'Trip name', 'Trip code', 'Short line', 'Description', 'Days', 'Nights', 'From price', 'Destination', 'Trip style', 'Minimum age', 'Group min', 'Group max', 'Highlights', 'Included', 'Not included', 'Departures', 'Photo', 'Day 1 title', 'Day 1', 'Day 1 meals', 'Day 1 overnight', 'Day 2 title', 'Day 2', 'Day 3 title', 'Day 3', 'Question 1', 'Answer 1', 'Question 2', 'Answer 2' ),
			array(
				__( 'Example trip (delete this row)', 'journeyline' ),
				'HZ-08',
				__( 'One line that sells the trip', 'journeyline' ),
				__( 'A few paragraphs about the trip. Press Alt+Enter (Option+Enter on a Mac) for a new line inside a cell.', 'journeyline' ),
				'8',
				'7',
				'1450',
				__( 'Pakistan > Hunza Valley', 'journeyline' ),
				__( 'Walking | Culture', 'journeyline' ),
				'12',
				'4',
				'12',
				__( 'First highlight | Second highlight', 'journeyline' ),
				__( 'Every night\'s stay | Airport transfers', 'journeyline' ),
				__( 'International flights | Travel insurance', 'journeyline' ),
				'2027-04-14 | 2027-09-08 @ 1550',
				'',
				__( 'Arrive in Islamabad', 'journeyline' ),
				__( 'What happens on the first day.', 'journeyline' ),
				__( 'Dinner', 'journeyline' ),
				__( 'Hotel in Islamabad', 'journeyline' ),
				__( 'Fly to Gilgit', 'journeyline' ),
				__( 'What happens on the second day.', 'journeyline' ),
				__( 'Into the valley', 'journeyline' ),
				__( 'What happens on the third day.', 'journeyline' ),
				__( 'Can I travel on my own?', 'journeyline' ),
				__( 'Yes. Say so when you book.', 'journeyline' ),
				'',
				'',
			),
		);
	}

	// ------------------------------------------------------------------------------------------
	// Shared helpers.
	// ------------------------------------------------------------------------------------------

	/**
	 * An empty trip.
	 *
	 * @param string        $key Source key.
	 * @param \WP_Post|null $p   Source post.
	 * @return array
	 */
	private static function blank( $key, $p = null ) {
		return array(
			'key'          => $key,
			'title'        => $p ? self::line( $p->post_title ) : '',
			'code'         => '',
			'content'      => $p ? (string) $p->post_content : '',
			'hook'         => $p ? self::line( $p->post_excerpt ) : '',
			'status'       => $p ? $p->post_status : '',
			'days'         => 0,
			'nights'       => 0,
			'min_age'      => 0,
			'group_min'    => 0,
			'group_max'    => 0,
			'price'        => 0,
			'highlights'   => array(),
			'included'     => array(),
			'excluded'     => array(),
			'itinerary'    => array(),
			'faqs'         => array(),
			'image'        => $p ? (int) get_post_thumbnail_id( $p ) : 0,
			'image_url'    => '',
			'gallery'      => array(),
			'destinations' => array(),
			'styles'       => array(),
			'departures'   => array(),
			'notes'        => array(),
		);
	}

	/**
	 * Tidy a trip: content without the old plugin's shortcodes, end dates, past dates dropped.
	 *
	 * @param array $t Trip.
	 * @return array
	 */
	private static function finish( $t ) {
		$before       = $t['content'];
		$t['content'] = trim( (string) preg_replace( '/\[\/?(wte|wp_travel|wptravel|WP_TRAVEL|wpte|WPTE)[^\]]*\]/i', '', $before ) );
		if ( $t['content'] !== trim( $before ) ) {
			$t['notes']['shortcodes'] = __( 'Shortcodes from the old plugin were taken out of the description.', 'journeyline' );
		}
		if ( mb_strlen( $t['hook'] ) > 200 ) {
			$t['hook'] = '';
		}
		$t['styles'] = array_values( array_unique( array_filter( $t['styles'] ) ) );
		$today       = Departures::today();
		$deps        = array();
		$past        = 0;
		foreach ( $t['departures'] as $d ) {
			if ( $d['start'] < $today ) {
				++$past;
				continue;
			}
			if ( '' === $d['end'] && $t['days'] > 0 ) {
				$d['end'] = gmdate( 'Y-m-d', strtotime( $d['start'] . ' +' . ( $t['days'] - 1 ) . ' days' ) );
			}
			if ( $d['price'] <= 0 ) {
				$d['price'] = $t['price'];
			}
			$deps[ $d['start'] ] = $d; // The same date twice (two packages) becomes one departure.
		}
		ksort( $deps );
		$t['departures'] = array_values( $deps );
		if ( $past ) {
			/* translators: %d: number of dates */
			$t['notes']['past'] = sprintf( _n( '%d date in the past was left out.', '%d dates in the past were left out.', $past, 'journeyline' ), $past );
		}
		if ( $t['departures'] && $t['price'] <= 0 ) {
			$t['price'] = min( array_column( $t['departures'], 'price' ) );
		}
		return $t;
	}

	/**
	 * A term list with parents: [name, parent name].
	 *
	 * @param int    $id  Post.
	 * @param string $tax Taxonomy.
	 * @return array
	 */
	private static function terms( $id, $tax ) {
		$out = array();
		foreach ( self::raw_terms( $id, $tax ) as $term ) {
			$chain = array();
			$t     = $term;
			$guard = 0;
			while ( $t && $guard++ < 5 ) {
				array_unshift( $chain, $t );
				$t = $t->parent ? get_term( $t->parent ) : null;
				$t = $t instanceof \WP_Term ? $t : null;
			}
			$prev = '';
			foreach ( $chain as $c ) {
				$out[] = array( self::line( $c->name ), $prev );
				$prev  = self::line( $c->name );
			}
		}
		return $out;
	}

	/**
	 * Term names.
	 *
	 * @param int    $id  Post.
	 * @param string $tax Taxonomy.
	 * @return string[]
	 */
	private static function names( $id, $tax ) {
		return array_map( fn( $t ) => self::line( $t->name ), self::raw_terms( $id, $tax ) );
	}

	/**
	 * A post's terms, read directly: the other plugin's taxonomies may not be registered.
	 *
	 * @param int    $id  Post.
	 * @param string $tax Taxonomy.
	 * @return \WP_Term[]
	 */
	private static function raw_terms( $id, $tax ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s", $id, $tax ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
		return array_values( array_filter( array_map( fn( $t ) => get_term( (int) $t ), $ids ), fn( $t ) => $t instanceof \WP_Term ) );
	}

	/**
	 * HTML to plain text with paragraphs, as Journeyline keeps day and answer text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function text( $html ) {
		$s = (string) preg_replace( '#<br\s*/?>#i', "\n", (string) $html );
		$s = (string) preg_replace( '#<li[^>]*>#i', "\n- ", $s );
		$s = (string) preg_replace( '#</(p|div|h[1-6]|ul|ol|li|blockquote)>#i', "\n\n", $s );
		$s = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $s ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$s = (string) preg_replace( "/[ \t]+\n/", "\n", $s );
		$s = (string) preg_replace( "/\n{3,}/", "\n\n", $s );
		return sanitize_textarea_field( trim( $s ) );
	}

	/**
	 * One line of plain text.
	 *
	 * @param string $s Text or HTML.
	 * @return string
	 */
	public static function line( $s ) {
		return sanitize_text_field( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * A list from a list in HTML, lines of text, or items separated by "|".
	 *
	 * @param string $s Text.
	 * @return string[]
	 */
	public static function items( $s ) {
		$s = (string) $s;
		if ( preg_match_all( '#<li[^>]*>(.*?)</li>#is', $s, $m ) ) {
			$list = $m[1];
		} else {
			$list = self::split( (string) preg_replace( '#<br\s*/?>|</p>#i', "\n", $s ) );
		}
		return array_values( array_filter( array_map( fn( $x ) => trim( (string) preg_replace( '/^[\-\*\x{2022}\x{2013}]\s*/u', '', self::line( $x ) ) ), $list ) ) );
	}

	/**
	 * Split a cell on new lines, "|" or ";".
	 *
	 * @param string $s Text.
	 * @return string[]
	 */
	private static function split( $s ) {
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/\r\n|\r|\n|\||;/', (string) $s ) ) ) );
	}

	/**
	 * A number as written in a spreadsheet: "US$1,450", "1450.00", "8 days".
	 *
	 * @param string $s Text.
	 * @return float|null
	 */
	private static function number( $s ) {
		$s = str_replace( array( ',', ' ' ), '', (string) $s );
		return preg_match( '/-?\d+(\.\d+)?/', $s, $m ) ? max( 0, (float) $m[0] ) : null;
	}

	/**
	 * A date as written in a spreadsheet: 2027-04-14, 14/04/2027 (day first), 14.04.2027 or
	 * 14 April 2027.
	 *
	 * @param string $s Text.
	 * @return string Y-m-d, or '' if it isn't a date.
	 */
	private static function date( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
		}
		if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $s, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		if ( preg_match( '/[a-z]/i', $s ) && preg_match( '/\d{4}/', $s ) ) {
			$ts = strtotime( $s );
			return $ts ? gmdate( 'Y-m-d', $ts ) : '';
		}
		return '';
	}
}
