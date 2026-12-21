<?php
/**
 * Settings: everything that differs between travel companies lives here, never in code.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and edits Journeyline's settings (one option, an array).
 */
final class Settings {

	const OPTION = 'journeyline_settings';
	const PAGE   = 'journeyline-settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Defaults. A new install works without visiting the settings screen.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'currency'        => 'USD',
			'currency_label'  => 'US$',
			'trip_slug'       => 'trips',
			'style_slug'      => 'trip-styles',
			'min_group'       => 8,
			'max_group'       => 12,
			'guarantee_at'    => 8,
			'enquiry_email'   => '',
			'booking_email'   => '',
			'phone_country'   => '',
			'from_email'      => '',
			'trip_label'      => __( 'Trip', 'journeyline' ),
			'trips_label'     => __( 'Trips', 'journeyline' ),
			'guest_copy'      => 1,
			'delete_on_uninstall' => 0,
			'remember_source' => 0,
			'risk_days'       => 21,
			'hold_seats'      => 0,
			'hold_hours'      => 48,
			'date_alerts'     => 1,
			'term_guides'     => 1,
			'newsletter_confirm'    => 1,
			'newsletter_on_enquiry' => 0,
			'trips_feed'      => 1,
			'calendar_bookings' => 0,
			'ai_crawlers'     => 'allow',
			'terms_url'       => '',
			'package_url'     => '',
			'company_name'    => '',
			'company_phone'   => '',
			'company_email'   => '',
			'company_address' => '',
			'company_profiles' => '',
			'share_tags'      => 1,
			'share_events'    => 0, // Only when the site's owner ticks it.
			'weekly_email'    => 0,
			'guest_message'   => __( 'Thank you for getting in touch. We have your message and will reply as soon as we can. Here is a copy of what you sent.', 'journeyline' ),
		);
	}

	/**
	 * One setting, or all of them.
	 *
	 * @param string|null $key Setting name, or null for every setting.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		if ( null === $key ) {
			return $all;
		}
		return $all[ $key ] ?? null;
	}

	/**
	 * A price conversion waiting for the new currency to be saved: from, to, rate.
	 *
	 * @var array
	 */
	private static $convert = array();

	/**
	 * After the settings are saved: convert prices if that was asked for.
	 */
	public static function after_save() {
		if ( ! self::$convert || ! empty( self::$convert[3] ) ) {
			return;
		}
		self::$convert[3] = true; // Once only, even if WordPress saves twice.
		list( $from, $to, $rate ) = self::$convert;
		$counts = array( 'trips' => 0, 'departures' => 0 );
		$all    = array_keys( get_post_stati() );
		foreach ( array( 'trips' => array( Content_Types::TRIP, 'jrnl_from_price' ), 'departures' => array( Content_Types::DEPARTURE, 'jrnl_price' ) ) as $what => $def ) {
			$ids = get_posts( array( 'post_type' => $def[0], 'post_status' => $all, 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => $def[1] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- runs once, when the currency changes.
			foreach ( $ids as $id ) {
				$p = (float) get_post_meta( $id, $def[1], true );
				if ( $p > 0 ) {
					update_post_meta( $id, $def[1], Rates::convert( $p, $rate ) );
					++$counts[ $what ];
				}
			}
		}
		/**
		 * Prices were converted to a new currency. Add-ons convert their own amounts here.
		 *
		 * @param string $from Old currency code.
		 * @param string $to   New currency code.
		 * @param float  $rate How many of the new currency make one of the old.
		 */
		do_action( 'journeyline_currency_converted', $from, $to, $rate );
		update_option( 'journeyline_last_conversion', array( 'from' => $from, 'to' => $to, 'rate' => $rate, 'at' => time(), 'counts' => $counts ), false );
		add_settings_error(
			self::PAGE,
			'journeyline_converted',
			sprintf(
				/* translators: 1: old currency, 2: new currency, 3: rate, 4: number of trips, 5: number of departures */
				__( 'Prices converted from %1$s to %2$s at today\'s rate (1 %1$s = %3$s %2$s): %4$d trip "from" prices and %5$d departure prices, rounded to whole numbers. Check them, and any prices written in your trips\' text, which aren\'t changed.', 'journeyline' ),
				$from,
				$to,
				number_format_i18n( $rate, $rate < 10 ? 4 : 2 ),
				$counts['trips'],
				$counts['departures']
			),
			'success'
		);
	}

	/**
	 * Admin menu entry under the trips menu.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Content_Types::TRIP,
			__( 'Journeyline settings', 'journeyline' ),
			__( 'Settings', 'journeyline' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register the option with a sanitising callback.
	 */
	public static function register() {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'after_save' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'after_save' ), 10, 0 );
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean every value before it is saved.
	 *
	 * @param mixed $input Raw form values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$out   = array();
		$was                   = self::get();
		$code                  = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $input['currency'] ?? $was['currency'] ) ), 0, 3 ) );
		$out['currency']       = Currencies::exists( $code ) ? $code : $was['currency'];
		$out['currency_label'] = sanitize_text_field( (string) ( $input['currency_label'] ?? $was['currency_label'] ) );
		// A new currency brings its own symbol, unless the label was set by hand for this one.
		if ( '' === $out['currency_label'] || ( $out['currency'] !== $was['currency'] && $out['currency_label'] === (string) $was['currency_label'] ) ) {
			$out['currency_label'] = Currencies::symbol( $out['currency'] );
		}
		// A new currency, with "Convert my prices" ticked: get today's rate now; prices change once the setting is saved.
		if ( $out['currency'] !== $was['currency'] && ! empty( $input['convert_prices'] ) && ! self::$convert ) {
			$rate = Rates::rate( (string) $was['currency'], $out['currency'] );
			if ( is_wp_error( $rate ) ) {
				add_settings_error(
					self::PAGE,
					'journeyline_rate',
					/* translators: %s: why the rate couldn't be fetched */
					sprintf( __( 'Your currency wasn\'t changed. %s Try again in a minute, or untick "Convert my prices" to change the currency without converting.', 'journeyline' ), $rate->get_error_message() ),
					'error'
				);
				$out['currency']       = $was['currency'];
				$out['currency_label'] = $was['currency_label'];
			} else {
				self::$convert = array( (string) $was['currency'], $out['currency'], (float) $rate );
			}
		}
		$out['trip_slug']      = sanitize_title( (string) ( $input['trip_slug'] ?? $d['trip_slug'] ) ) ?: $d['trip_slug'];
		$out['min_group']      = max( 1, absint( $input['min_group'] ?? $d['min_group'] ) );
		$out['max_group']      = max( $out['min_group'], absint( $input['max_group'] ?? $d['max_group'] ) );
		$out['guarantee_at']   = min( $out['max_group'], max( 1, absint( $input['guarantee_at'] ?? $d['guarantee_at'] ) ) );
		$out['enquiry_email']  = sanitize_email( (string) ( $input['enquiry_email'] ?? '' ) );
		$out['booking_email']  = sanitize_email( (string) ( $input['booking_email'] ?? '' ) );
		$cc                    = strtoupper( sanitize_key( (string) ( $input['phone_country'] ?? '' ) ) );
		$out['phone_country']  = isset( Phone::countries()[ $cc ] ) ? $cc : '';
		$out['from_email']     = sanitize_email( (string) ( $input['from_email'] ?? '' ) );
		$out['trip_label']     = sanitize_text_field( (string) ( $input['trip_label'] ?? $d['trip_label'] ) ) ?: $d['trip_label'];
		$out['trips_label']    = sanitize_text_field( (string) ( $input['trips_label'] ?? $d['trips_label'] ) ) ?: $d['trips_label'];
		$out['guest_copy']     = empty( $input['guest_copy'] ) ? 0 : 1; // An unticked box sends nothing.
		$out['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;
		$out['remember_source']     = empty( $input['remember_source'] ) ? 0 : 1;
		$out['terms_url']           = esc_url_raw( (string) ( $input['terms_url'] ?? '' ) );
		$out['package_url']         = esc_url_raw( (string) ( $input['package_url'] ?? '' ) );
		$out['company_name']        = sanitize_text_field( (string) ( $input['company_name'] ?? '' ) );
		$out['company_phone']       = preg_replace( '/[^0-9+()\-. ]/', '', sanitize_text_field( (string) ( $input['company_phone'] ?? '' ) ) );
		$out['company_email']       = sanitize_email( (string) ( $input['company_email'] ?? '' ) );
		$out['company_address']     = sanitize_textarea_field( (string) ( $input['company_address'] ?? '' ) );
		$out['company_profiles']    = implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', (string) ( $input['company_profiles'] ?? '' ) ) ) ) );
		$out['share_tags']          = empty( $input['share_tags'] ) ? 0 : 1;
		$out['share_events']        = empty( $input['share_events'] ) ? 0 : 1;
		$out['weekly_email']        = empty( $input['weekly_email'] ) ? 0 : 1;
		$out['hold_seats']          = empty( $input['hold_seats'] ) ? 0 : 1;
		$out['date_alerts']         = empty( $input['date_alerts'] ) ? 0 : 1;
		$out['term_guides']         = empty( $input['term_guides'] ) ? 0 : 1;
		$out['newsletter_confirm']    = empty( $input['newsletter_confirm'] ) ? 0 : 1;
		$out['newsletter_on_enquiry'] = empty( $input['newsletter_on_enquiry'] ) ? 0 : 1;
		$out['trips_feed']          = empty( $input['trips_feed'] ) ? 0 : 1;
		$out['calendar_bookings']   = empty( $input['calendar_bookings'] ) ? 0 : 1;
		$out['ai_crawlers']         = in_array( $input['ai_crawlers'] ?? '', array( 'allow', 'training', 'all' ), true ) ? $input['ai_crawlers'] : ( $was['ai_crawlers'] ?? 'allow' );
		$out['hold_hours']          = max( 1, min( 168, absint( $input['hold_hours'] ?? $was['hold_hours'] ?? 48 ) ) );
		$out['risk_days']           = max( 1, min( 180, absint( $input['risk_days'] ?? $was['risk_days'] ?? 21 ) ) );
		$out['guest_message']  = sanitize_textarea_field( (string) ( $input['guest_message'] ?? '' ) ) ?: $d['guest_message'];
		$out['style_slug']     = sanitize_title( (string) ( $input['style_slug'] ?? $was['style_slug'] ) ) ?: $d['style_slug'];
		if ( $out['style_slug'] === $out['trip_slug'] ) { // Trips and styles can't share an address.
			$out['style_slug'] = $was['style_slug'] !== $out['trip_slug'] ? $was['style_slug'] : $d['style_slug'];
		}
		if ( self::get( 'trip_slug' ) !== $out['trip_slug'] || self::get( 'style_slug' ) !== $out['style_slug'] ) {
			update_option( 'journeyline_flush_rewrite', 1 );
		}
		return $out;
	}

	/**
	 * The settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = self::get();
		$name = self::OPTION;
		$rows = array(
			'trip_label'     => array( __( 'Name for one trip', 'journeyline' ), 'text', __( 'For example Trip, Tour or Journey. Used in menus and labels.', 'journeyline' ) ),
			'trips_label'    => array( __( 'Name for several trips', 'journeyline' ), 'text', '' ),
			'trip_slug'      => array( __( 'Web address for trips', 'journeyline' ), 'text', __( 'The part of the address before each trip, for example trips or tours.', 'journeyline' ) ),
			'style_slug'     => array( __( 'Web address for trip styles', 'journeyline' ), 'text', __( 'The part of the address before each trip style\'s page, for example trip-styles or ways-to-travel.', 'journeyline' ) ),
			'currency'       => array( __( 'Currency for prices', 'journeyline' ), 'currency', __( 'The currency your prices are entered and shown in.', 'journeyline' ) ),
			'currency_label' => array( __( 'Currency shown on prices', 'journeyline' ), 'text', __( 'Filled in for you when you change the currency, for example US$ or £. Change it if you prefer another way.', 'journeyline' ) ),
			'min_group'      => array( __( 'Smallest group on a departure', 'journeyline' ), 'number', '' ),
			'max_group'      => array( __( 'Largest group on a departure', 'journeyline' ), 'number', '' ),
			'guarantee_at'   => array( __( 'Departure guaranteed once this many have booked', 'journeyline' ), 'number', '' ),
			'risk_days'      => array( __( 'Warn about departures at risk', 'journeyline' ), 'number', __( 'Days before the book-by date (or the start, if there is none) to flag departures that still have fewer guests than their trip\'s minimum group size (or the smallest group above, if the trip has none). They show as "At risk" in Departures and in the dashboard.', 'journeyline' ) ),
			'hold_seats'     => array( __( 'Hold my seat', 'journeyline' ), 'checkbox', __( 'Let guests who ask about an open date ask you to hold their seats for a while, with nothing to pay. Held seats count as taken until the hold ends, you release it, or you mark the enquiry booked or lost.', 'journeyline' ) ),
			'hold_hours'     => array( __( 'Hold seats for', 'journeyline' ), 'number', __( 'Hours, for example 24, 48 or 72.', 'journeyline' ) ),
			'date_alerts'    => array( __( 'Date alerts', 'journeyline' ), 'checkbox', __( 'On a trip with no upcoming dates, invite visitors to leave their email to hear when new dates are published. You can also place the Date alerts block anywhere. Sign-ups are under Journeyline, then Date alerts.', 'journeyline' ) ),
			'term_guides'    => array( __( 'Destination guides', 'journeyline' ), 'checkbox', __( 'On destination and trip style pages, show the introduction, when to go and questions from their edit screens, after the description. If your theme\'s page for them has no description, place the Destination guide block in it instead.', 'journeyline' ) ),
			'newsletter_confirm'    => array( __( 'Newsletter: confirm by email', 'journeyline' ), 'checkbox', __( 'New subscribers get an email with a link to confirm before they join the list (double opt-in). Recommended: it keeps out mistyped and fake addresses, and is expected in the UK and EU.', 'journeyline' ) ),
			'newsletter_on_enquiry' => array( __( 'Newsletter on the enquiry form', 'journeyline' ), 'checkbox', __( 'Add an optional tick box, "Send me the newsletter", to the enquiry form. It is never ticked for the guest.', 'journeyline' ) ),
			'enquiry_email'  => array( __( 'Send enquiries to', 'journeyline' ), 'email', __( 'Leave empty to use the site\'s admin email.', 'journeyline' ) ),
			'booking_email'  => array( __( 'Send bookings to', 'journeyline' ), 'email', __( 'New bookings, payments and refunds, and guests\' replies to booking emails. Leave empty to use the enquiries address above. A trip can also tell one more address: "Also tell" on the trip.', 'journeyline' ) ),
			'from_email'     => array( __( 'Send emails from', 'journeyline' ), 'email', __( 'The address guests see Journeyline\'s emails coming from, for example hello@yourdomain.com. Use an address on this website\'s domain that your host or email service is set up to send from, or emails may land in spam. Leave empty to keep WordPress\'s own (wordpress@ and your domain). Emails carry your business name as the sender either way, and replies always go to the address above. A mail plugin that sets its own sender (for example WP Mail SMTP) takes priority.', 'journeyline' ) ),
			'terms_url'      => array( __( 'Booking terms page', 'journeyline' ), 'url', __( 'The web address of your booking terms. Linked from the Key information block.', 'journeyline' ) ),
			'package_url'    => array( __( 'Package travel information', 'journeyline' ), 'url', __( 'If you sell package holidays to travellers in the EU or UK: the web address of the standard information form about their rights. Linked from the Key information block. Check your own country\'s rules.', 'journeyline' ) ),
			'weekly_email'   => array( __( 'Weekly summary email', 'journeyline' ), 'checkbox', __( 'Every Monday at 8 in the morning, email the address above this week\'s figures: new enquiries, enquiries still waiting for a reply, follow-ups due, departures at risk, book-by dates coming up and the next departures. Reminders you set on enquiries are emailed on their day either way.', 'journeyline' ) ),
			'guest_copy'     => array( __( 'Email guests a copy', 'journeyline' ), 'checkbox', __( 'Send each guest a copy of their enquiry with the message below. When they reply, it comes to the address above. Each email address gets at most two copies a day, so the form can\'t be used to flood someone\'s inbox.', 'journeyline' ) ),
			'guest_message'  => array( __( 'Message to guests', 'journeyline' ), 'textarea', __( 'The start of the copy, after "Hello" and their name.', 'journeyline' ) ),
			'remember_source' => array( __( 'Where visitors came from', 'journeyline' ), 'checkbox', __( 'Remember the first page and campaign of each visit, so enquiries show where the visitor first arrived from even after browsing other pages. This uses the visitor\'s browser session storage, which the browser clears when it is closed. If your site asks visitors for consent to analytics, check that this is covered. When unticked, each enquiry still records the page and any campaign or referring website for the page it was sent from, and nothing is stored.', 'journeyline' ) ),
			'phone_country'  => array(
				__( 'Phone numbers: country first shown', 'journeyline' ),
				'select',
				__( 'Guests choose their country code beside the phone number on your forms, so every number reaches you with + and its code, and WhatsApp links to it work. Choose the country most of your guests call from, or leave it for them to choose.', 'journeyline' ),
				array( '' => __( 'None: guests choose', 'journeyline' ) ) + array_map( static fn( $c ) => $c[0] . ' ' . $c[1], Phone::countries() ),
			),
			'company_name'   => array( __( 'Business name', 'journeyline' ), 'text', __( 'As search engines should show it. Leave empty to use the site title.', 'journeyline' ) ),
			'company_phone'  => array( __( 'Business phone', 'journeyline' ), 'tel', __( 'With the country code, for example +44 20 7946 0000. Leave empty to leave it out.', 'journeyline' ) ),
			'company_email'  => array( __( 'Public email address', 'journeyline' ), 'email', __( 'An address you are happy for anyone to see. Leave empty to leave it out.', 'journeyline' ) ),
			'company_address' => array( __( 'Business address', 'journeyline' ), 'textarea', __( 'Leave empty if you work from home or don\'t want it shown.', 'journeyline' ) ),
			'company_profiles' => array( __( 'Your profiles elsewhere', 'journeyline' ), 'textarea', __( 'The web addresses of your Instagram, Facebook, TripAdvisor or other profiles, one per line. They tell search engines and AI tools these profiles are yours.', 'journeyline' ) ),
			'calendar_bookings' => array( __( 'Bookings in the calendar', 'journeyline' ), 'checkbox', __( 'Also put each booking in your team\'s calendar feed, on its trip\'s dates, with the guest\'s name and how many are travelling. The feed\'s address is at the bottom of this screen.', 'journeyline' ) ),
			'trips_feed'     => array( __( 'Trips feed', 'journeyline' ), 'checkbox', __( 'Publish your trips and upcoming dates as data (JSON) and a spreadsheet (CSV) that partners, agents and AI tools can read. Only what your trip pages already show. The addresses are at the bottom of this screen.', 'journeyline' ) ),
			'ai_crawlers'    => array(
				__( 'AI crawlers', 'journeyline' ),
				'select',
				__( 'What your site\'s robots.txt file tells AI companies\' crawlers. Allowing them helps your trips appear in answers from ChatGPT, Claude, Gemini and Perplexity. "Answers only" keeps your pages out of AI training while still letting AI assistants read them to answer people\'s questions. Ordinary search engines such as Google and Bing are not affected. Crawlers choose whether to follow robots.txt; the well-known ones do.', 'journeyline' ),
				array(
					'allow'    => __( 'Allow all AI crawlers', 'journeyline' ),
					'training' => __( 'Answers only: block AI training', 'journeyline' ),
					'all'      => __( 'Block all AI crawlers', 'journeyline' ),
				),
			),
			'share_tags'     => array( __( 'Descriptions and share cards', 'journeyline' ), 'checkbox', __( 'Give trip, destination, trip style and host pages a description for search results, and a title, summary and photo when shared on WhatsApp, Facebook, LinkedIn and the like. Added only when no SEO plugin (such as Yoast SEO or Rank Math) is active, as those do this themselves.', 'journeyline' ) ),
			'share_events'    => array( __( 'Visitor events', 'journeyline' ), 'checkbox', __( 'Off until you tick it. Tell your analytics tool (Google Analytics, Tag Manager, Plausible, Fathom, Matomo or Umami) when a visitor sends an enquiry, taps WhatsApp, searches trips, downloads an itinerary, starts a booking or pays for one, so you can see which trips, pages and adverts bring enquiries and sales. Journeyline adds no tracking of its own: with no analytics tool on the site, nothing is sent. The events are named generate_lead, whatsapp_click, search, itinerary_download, review_sent, begin_checkout and purchase (with the booking\'s value).', 'journeyline' ) ),
			'delete_on_uninstall' => array( __( 'When the plugin is deleted', 'journeyline' ), 'checkbox', __( 'Delete all Journeyline data too: trips, departures, enquiries, reviews, destinations, trip styles and settings. Leave unticked to keep everything, so you can install it again later. Photos in the media library are always kept. Switching the plugin off never deletes anything.', 'journeyline' ) ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Journeyline settings', 'journeyline' ) . '</h1>';
		settings_errors();
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<table class="form-table" role="presentation">';
		foreach ( $rows as $key => $row ) {
			$id = 'journeyline-' . $key;
			if ( 'currency' === $row[1] ) {
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $row[0] ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '">';
				foreach ( Currencies::all() as $code => $cur ) {
					printf( '<option value="%1$s"%2$s>%1$s · %3$s</option>', esc_attr( $code ), selected( $s[ $key ], $code, false ), esc_html( $cur[0] ) );
				}
				echo '</select><p class="description">' . esc_html( $row[2] ) . '</p>';
				printf(
					'<p><label for="journeyline-convert"><input type="checkbox" id="journeyline-convert" name="%1$s[convert_prices]" value="1"> %2$s</label></p><p class="description">%3$s</p></td></tr>',
					esc_attr( $name ),
					esc_html__( 'Convert my prices at today\'s rate when I change the currency', 'journeyline' ),
					esc_html__( 'Off unless you tick it, and only for the save you tick it on. When ticked, Journeyline asks the free ExchangeRate-API service (open.er-api.com, an outside service) for today\'s rates as you save, then converts every trip\'s "from" price and every departure\'s price and rounds them to whole numbers. Nothing about your site, your team or your guests is sent. Left unticked, no outside service is contacted and your numbers stay as they are.', 'journeyline' )
				);
				continue;
			}
			if ( 'select' === $row[1] ) {
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $row[0] ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '">';
				foreach ( (array) $row[3] as $v => $label ) {
					echo '<option value="' . esc_attr( (string) $v ) . '"' . selected( (string) $s[ $key ], (string) $v, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>' . ( $row[2] ? '<p class="description">' . esc_html( $row[2] ) . '</p>' : '' ) . '</td></tr>';
				continue;
			}
			if ( 'checkbox' === $row[1] ) {
				printf(
					'<tr><th scope="row">%2$s</th><td><input type="hidden" name="%3$s[%4$s]" value="0"><label for="%1$s"><input type="checkbox" id="%1$s" name="%3$s[%4$s]" value="1"%5$s> %6$s</label></td></tr>',
					esc_attr( $id ),
					esc_html( $row[0] ),
					esc_attr( $name ),
					esc_attr( $key ),
					checked( ! empty( $s[ $key ] ), true, false ),
					esc_html( $row[2] )
				);
				continue;
			}
			if ( 'textarea' === $row[1] ) {
				printf(
					'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><textarea id="%1$s" name="%3$s[%4$s]" rows="4" class="large-text">%5$s</textarea><p class="description">%6$s</p></td></tr>',
					esc_attr( $id ),
					esc_html( $row[0] ),
					esc_attr( $name ),
					esc_attr( $key ),
					esc_textarea( (string) $s[ $key ] ),
					esc_html( $row[2] )
				);
				continue;
			}
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" id="%1$s" name="%4$s[%5$s]" value="%6$s" class="regular-text"%7$s>%8$s</td></tr>',
				esc_attr( $id ),
				esc_html( $row[0] ),
				esc_attr( $row[1] ),
				esc_attr( $name ),
				esc_attr( $key ),
				esc_attr( (string) $s[ $key ] ),
				'number' === $row[1] ? ' min="1" step="1"' : '',
				$row[2] ? '<p class="description">' . esc_html( $row[2] ) . '</p>' : ''
			);
		}
		echo '</table>';
		/**
		 * Add-ons add their own settings here, inside the form, before the Save button.
		 */
		do_action( 'journeyline_settings_form' );
		submit_button();
		echo '</form>';
		Enquiries::test_email_box(); // Its own form, after the settings form.
		/**
		 * More parts of the settings screen, each with its own form, after the main settings.
		 */
		do_action( 'journeyline_settings_after' );
		echo '</div>';
	}
}
