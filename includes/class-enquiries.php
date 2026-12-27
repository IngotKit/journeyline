<?php
/**
 * Enquiries: a public form endpoint, private storage in WordPress, and an email to the company.
 *
 * Spam protection without paid services or puzzles: a hidden honeypot field, a minimum time
 * on the page, and a limit of five enquiries an hour from one address. Works with page caching
 * (no nonce on the public form).
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Enquiry storage and handling.
 */
final class Enquiries {

	const TYPE  = 'jrnl_enquiry';
	const ROUTE = 'journeyline/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'box' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
		add_action( 'admin_notices', array( __CLASS__, 'mail_notice' ) );
		add_action( 'admin_post_journeyline_test_email', array( __CLASS__, 'test_email' ) );
	}

	/**
	 * Why the last email failed, as WordPress reported it.
	 *
	 * @var string
	 */
	private static $mail_error = '';

	/**
	 * Cloudflare's published address ranges (https://www.cloudflare.com/ips/). Only a request that
	 * arrives from one of these may name the real visitor in Cloudflare's header.
	 *
	 * @return array
	 */
	public static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		/**
		 * Change the address ranges whose requests may name the real visitor in the
		 * CF-Connecting-IP header. Return an empty list to never use that header.
		 *
		 * @param array $ranges Ranges in CIDR form.
		 */
		return (array) apply_filters( 'journeyline_cloudflare_ranges', $ranges );
	}

	/**
	 * Whether an address falls within a range written in CIDR form (IPv4 or IPv6).
	 *
	 * @param string $ip    Address.
	 * @param string $range Range, such as 162.158.0.0/15.
	 * @return bool
	 */
	public static function ip_in_range( $ip, $range ) {
		$parts = explode( '/', (string) $range, 2 );
		$addr  = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address simply doesn't match.
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
		if ( false === $addr || false === $net || strlen( $addr ) !== strlen( $net ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		$full = intdiv( $bits, 8 );
		if ( substr( $addr, 0, $full ) !== substr( $net, 0, $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( ! $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $addr[ $full ] & $mask ) === ( $net[ $full ] & $mask );
	}

	/**
	 * The visitor's internet address. This is the address the request came from, except when it
	 * came through Cloudflare (checked against Cloudflare's published ranges): then Cloudflare's
	 * header naming the real visitor is used. A visitor can't fake their way past the limits by
	 * sending that header themselves.
	 *
	 * @return string
	 */
	public static function visitor_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$remote = false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
		$ip     = $remote;
		if ( '' !== $remote && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			foreach ( self::cloudflare_ranges() as $range ) {
				if ( self::ip_in_range( $remote, $range ) ) {
					$cf = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
					$ip = false !== filter_var( $cf, FILTER_VALIDATE_IP ) ? $cf : $remote;
					break;
				}
			}
		}
		/**
		 * Change the address used for the hourly limits on forms, for example behind another
		 * proxy that you trust.
		 *
		 * @param string $ip     Address Journeyline will use.
		 * @param string $remote Address the request came from.
		 */
		return (string) apply_filters( 'journeyline_visitor_ip', $ip, $remote );
	}

	/**
	 * Who is sending, for the hourly limits on forms: their internet address, as a one-way code.
	 *
	 * @return string
	 */
	public static function visitor_key() {
		return md5( self::visitor_ip() );
	}

	/**
	 * Remember why WordPress couldn't send an email.
	 *
	 * @param \WP_Error $error Error.
	 */
	public static function mail_failed( $error ) {
		self::$mail_error = is_wp_error( $error ) ? sanitize_text_field( $error->get_error_message() ) : '';
	}

	/**
	 * Send one email and say whether WordPress could hand it over for delivery.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $body    Text.
	 * @param array  $headers Headers.
	 * @return true|string True, or the reason it failed.
	 */
	private static function send( $to, $subject, $body, $headers = array() ) {
		self::$mail_error = '';
		$ok = Email::send( $to, $subject, $body, $headers );
		if ( $ok ) {
			return true;
		}
		return '' !== self::$mail_error ? self::$mail_error : __( 'WordPress couldn\'t send it. Your host may not send email from websites.', 'journeyline' );
	}

	/**
	 * On the Enquiries screens: warn when the latest enquiry's email couldn't be sent.
	 */
	public static function mail_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::TYPE !== $screen->post_type || ! current_user_can( Plugin::CAP ) ) {
			return;
		}
		$last = get_option( 'journeyline_mail_failed' );
		if ( ! is_array( $last ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p>%3$s <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'Enquiry emails aren\'t being sent.', 'journeyline' ),
			/* translators: %s: the reason WordPress gave */
			esc_html( sprintf( __( 'Every enquiry is still saved here. The last email failed: %s', 'journeyline' ), (string) $last['error'] ) ),
			esc_html__( 'Your website needs a way to send email, usually an email-sending (SMTP) plugin set up with your email provider.', 'journeyline' ),
			esc_url( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . Settings::PAGE . '#journeyline-email' ) ),
			esc_html__( 'Send a test email', 'journeyline' )
		);
	}

	/**
	 * Settings: "Send a test email" to the enquiry address.
	 */
	public static function test_email() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'journeyline_test_email' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'journeyline' ) );
		}
		$to   = self::company_email();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$res = self::send( $to, sprintf( __( '[%s] Test email from Journeyline', 'journeyline' ), $site ), __( 'This is a test. If you can read it, your website can send enquiry emails.', 'journeyline' ) );
		if ( true === $res ) {
			delete_option( 'journeyline_mail_failed' );
		} else {
			update_option( 'journeyline_mail_failed', array( 'error' => $res, 'at' => time() ), false );
		}
		set_transient( 'journeyline_test_email_' . get_current_user_id(), array( 'to' => $to, 'result' => $res ), 300 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . Settings::PAGE . '#journeyline-email' ) );
		exit;
	}

	/**
	 * The test email part of the settings screen.
	 */
	public static function test_email_box() {
		$to = self::company_email();
		echo '<h2 id="journeyline-email">' . esc_html__( 'Email', 'journeyline' ) . '</h2>';
		$done = get_transient( 'journeyline_test_email_' . get_current_user_id() );
		if ( is_array( $done ) ) {
			delete_transient( 'journeyline_test_email_' . get_current_user_id() );
			if ( true === $done['result'] ) {
				/* translators: %s: email address */
				echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'WordPress handed a test email to your host for %s. If it hasn\'t arrived within five minutes, and isn\'t in spam, your host isn\'t delivering your website\'s email: set up an email-sending (SMTP) plugin with your email provider.', 'journeyline' ), (string) $done['to'] ) ) . '</p></div>';
			} else {
				/* translators: %s: the reason WordPress gave */
				echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( __( 'The test email couldn\'t be sent: %s', 'journeyline' ), (string) $done['result'] ) ) . '</p></div>';
			}
		}
		/* translators: %s: email address */
		echo '<p>' . esc_html( sprintf( __( 'Check that your website can send email. A test goes to %s.', 'journeyline' ), $to ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_test_email">';
		wp_nonce_field( 'journeyline_test_email' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Send a test email', 'journeyline' ) . '</button></p></form>';
	}

	/**
	 * Private post type: visible in the admin only.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Enquiries', 'journeyline' ),
					'singular_name' => __( 'Enquiry', 'journeyline' ),
					'edit_item'     => __( 'Enquiry', 'journeyline' ),
					'all_items'     => __( 'Enquiries', 'journeyline' ),
					'not_found'     => __( 'No enquiries yet.', 'journeyline' ),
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
			self::ROUTE,
			'/enquiry',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Fields every enquiry may carry: key => [label, sanitiser]. Add-ons can add more.
	 *
	 * @return array
	 */
	public static function fields() {
		$fields = array(
			'name'      => array( __( 'Name', 'journeyline' ), 'sanitize_text_field' ),
			'email'     => array( __( 'Email', 'journeyline' ), 'sanitize_email' ),
			'phone'     => array( __( 'Phone or WhatsApp', 'journeyline' ), 'sanitize_text_field' ),
			'country'   => array( __( 'Lives in', 'journeyline' ), 'sanitize_text_field' ),
			'topic'     => array( __( 'About', 'journeyline' ), 'sanitize_text_field' ),
			'trip'      => array( __( 'Trip', 'journeyline' ), 'absint' ),
			'departure' => array( __( 'Departure', 'journeyline' ), 'absint' ),
			'travellers' => array( __( 'Travellers', 'journeyline' ), 'absint' ),
			'reply_by'  => array( __( 'Reply by', 'journeyline' ), 'sanitize_text_field' ),
			'message'   => array( __( 'Message', 'journeyline' ), 'sanitize_textarea_field' ),
		);
		return apply_filters( 'journeyline_enquiry_fields', $fields );
	}

	/**
	 * Receive one enquiry.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive( $req ) {
		$p = (array) $req->get_json_params();
		if ( ! $p ) {
			$p = (array) $req->get_body_params();
		}

		// Spam checks. Bots that fill the hidden field, or post within three seconds, get a quiet "thank you".
		$started = isset( $p['_t'] ) ? (int) $p['_t'] : 0;
		if ( ! empty( $p['_hp'] ) || ( $started && ( time() - $started ) < 3 ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$key = 'journeyline_enq_' . self::visitor_key();
		$n   = (int) get_transient( $key );
		/**
		 * How many enquiries one visitor may send in an hour.
		 *
		 * @param int $limit Default 5.
		 */
		if ( $n >= (int) apply_filters( 'journeyline_enquiry_limit', 5 ) ) {
			return new \WP_Error( 'journeyline_busy', __( 'We have had several messages from you in the last hour. Please try again a little later, or message us on WhatsApp.', 'journeyline' ), array( 'status' => 429 ) );
		}

		if ( isset( $p['phone'] ) && is_scalar( $p['phone'] ) && '' !== trim( (string) $p['phone'] ) ) { // The number with the code chosen beside it.
			$p['phone'] = Phone::join( (string) $p['phone'], is_scalar( $p['phone_cc'] ?? '' ) ? (string) ( $p['phone_cc'] ?? '' ) : '' );
		}
		$data = array();
		foreach ( self::fields() as $k => $f ) {
			if ( isset( $p[ $k ] ) && '' !== $p[ $k ] ) {
				$raw        = is_array( $p[ $k ] ) ? implode( ', ', array_map( 'strval', array_filter( $p[ $k ], 'is_scalar' ) ) ) : ( is_scalar( $p[ $k ] ) ? (string) $p[ $k ] : '' );
				$raw        = mb_substr( $raw, 0, 'message' === $k ? 5000 : 200 ); // Long enough for anyone; stops floods of text.
				$data[ $k ] = is_callable( $f[1] ) ? call_user_func( $f[1], $raw ) : '';
			}
		}
		// A trip or date must be one that's on the site, and that this visitor may see.
		if ( ! empty( $data['trip'] ) && ( Content_Types::TRIP !== get_post_type( (int) $data['trip'] ) || 'publish' !== get_post_status( (int) $data['trip'] ) || Access::locked( (int) $data['trip'] ) ) ) {
			unset( $data['trip'] );
		}
		if ( ! empty( $data['departure'] ) && ! Access::on_sale( (int) $data['departure'] ) ) {
			unset( $data['departure'] );
		}
		$extra = isset( $p['details'] ) && is_array( $p['details'] ) ? self::clean_details( $p['details'] ) : array();

		$errors = array();
		if ( empty( $data['name'] ) ) {
			$errors['name'] = __( 'Enter your name so we know who to reply to.', 'journeyline' );
		}
		if ( empty( $data['email'] ) || ! is_email( $data['email'] ) ) {
			$errors['email'] = __( 'Enter an email address like name@example.com.', 'journeyline' );
		}
		if ( empty( $p['consent'] ) ) {
			$errors['consent'] = __( 'Tick the box so we can reply to you.', 'journeyline' );
		}
		/**
		 * Check an enquiry before it is saved. Return field => message for anything that needs another look.
		 *
		 * @param array $errors Errors so far.
		 * @param array $data   Cleaned main fields.
		 * @param array $p      Everything the form sent.
		 */
		$errors = (array) apply_filters( 'journeyline_enquiry_errors', $errors, $data, $p );
		if ( $errors ) {
			return new \WP_Error( 'journeyline_invalid', __( 'Some details need another look.', 'journeyline' ), array( 'status' => 400, 'fields' => $errors ) );
		}

		$form  = isset( $p['form'] ) ? sanitize_key( (string) $p['form'] ) : 'enquiry';
		$about = ! empty( $data['trip'] ) ? get_the_title( (int) $data['trip'] ) : ( $data['topic'] ?? '' );
		$id    = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				/* translators: 1: person's name, 2: what it is about */
				'post_title'  => trim( sprintf( __( '%1$s · %2$s', 'journeyline' ), $data['name'], $about ? $about : __( 'General enquiry', 'journeyline' ) ), ' ·' ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'journeyline_save', __( 'Sorry, your message could not be saved. Please try again or email us.', 'journeyline' ), array( 'status' => 500 ) );
		}
		$dep = (int) ( $data['departure'] ?? 0 );
		if ( $dep && 'sold-out' === Departures::status( $dep )['key'] ) {
			// A full date: the guest joins its waitlist.
			update_post_meta( $id, 'jrnl_waitlist_dep', $dep );
			$extra[ __( 'Waitlist', 'journeyline' ) ] = __( 'Yes: this date is full, so they joined its waitlist.', 'journeyline' );
		}
		update_post_meta( $id, 'jrnl_form', $form );
		update_post_meta( $id, 'jrnl_data', $data );
		update_post_meta( $id, 'jrnl_email', strtolower( (string) $data['email'] ) ); // On its own, for the privacy tools.
		update_post_meta( $id, 'jrnl_details', $extra );
		update_post_meta( $id, 'jrnl_page', isset( $p['page'] ) ? esc_url_raw( (string) $p['page'] ) : '' );
		update_post_meta( $id, 'jrnl_status', 'new' );
		update_post_meta( $id, 'jrnl_source', Inbox::clean_source( $p['source'] ?? array() ) );
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		self::notify( $id, $data, $extra, $form );
		if ( self::guest_copy( $id, $data, $extra, $form ) ) {
			update_post_meta( $id, 'jrnl_copy_sent', 1 );
		}
		do_action( 'journeyline_enquiry_received', $id, $data, $extra, $form, $p );

		/**
		 * The answer the form gets. A "note" is shown under the thank-you message.
		 *
		 * @param array $body Response.
		 * @param int   $id   Enquiry ID.
		 */
		return new \WP_REST_Response( (array) apply_filters( 'journeyline_enquiry_response', array( 'ok' => true, 'id' => $id ), $id ), 201 );
	}

	/**
	 * Clean extra details sent by add-ons (label => value pairs, values may be lists).
	 *
	 * @param array $details Raw details.
	 * @return array
	 */
	private static function clean_details( $details ) {
		$out = array();
		foreach ( array_slice( $details, 0, 60, true ) as $label => $value ) {
			$label = mb_substr( sanitize_text_field( (string) $label ), 0, 120 );
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'sanitize_text_field', array_map( 'strval', array_slice( $value, 0, 50 ) ) ) );
			} else {
				$value = sanitize_textarea_field( (string) $value );
			}
			$value = mb_substr( $value, 0, 2000 );
			if ( '' !== $label && '' !== $value ) {
				$out[ $label ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Email the company. Reply-To is the guest, so pressing Reply answers them.
	 *
	 * @param int    $id    Enquiry ID.
	 * @param array  $data  Main fields.
	 * @param array  $extra Extra details.
	 * @param string $form  Form name.
	 */
	private static function notify( $id, $data, $extra, $form ) {
		$to      = self::also_tell( self::company_email(), (int) ( $data['trip'] ?? 0 ) );
		$lines   = self::summary( $data, $extra );
		$lines[] = '';
		$lines[] = __( 'Open in WordPress:', 'journeyline' ) . ' ' . admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
		/* translators: 1: site name, 2: enquiry title */
		$subject = sprintf( __( '[%1$s] New enquiry: %2$s', 'journeyline' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), html_entity_decode( (string) get_post_field( 'post_title', $id ), ENT_QUOTES, 'UTF-8' ) ); // Not get_the_title(): it adds "Private:".
		$headers = array( 'Reply-To: ' . sanitize_text_field( $data['name'] ) . ' <' . $data['email'] . '>' );
		$res = self::send( $to, $subject, implode( "\n", $lines ), $headers );
		update_post_meta( $id, 'jrnl_mail', true === $res ? 'sent' : $res );
		if ( true === $res ) {
			delete_option( 'journeyline_mail_failed' );
		} else {
			update_option( 'journeyline_mail_failed', array( 'error' => $res, 'at' => time() ), false );
		}
	}

	/**
	 * Where enquiries go: the address in settings, or the site's admin email.
	 *
	 * @return string
	 */
	private static function company_email() {
		$to = (string) Settings::get( 'enquiry_email' );
		return is_email( $to ) ? $to : (string) get_option( 'admin_email' );
	}

	/**
	 * Add a trip's own "Also tell" address to the team's address.
	 *
	 * @param string $to   The team's address.
	 * @param int    $trip Trip ID (0 for none).
	 * @return string One address, or two separated by a comma.
	 */
	public static function also_tell( $to, $trip ) {
		$more = $trip ? sanitize_email( (string) get_post_meta( I18n::original( (int) $trip ), 'jrnl_notify_email', true ) ) : '';
		return is_email( $more ) && strtolower( $more ) !== strtolower( $to ) ? $to . ', ' . $more : $to;
	}

	/**
	 * What the guest sent, one "Label: value" line each.
	 *
	 * @param array $data  Main fields.
	 * @param array $extra Extra details.
	 * @return array
	 */
	private static function summary( $data, $extra ) {
		$lines = array();
		foreach ( self::fields() as $k => $f ) {
			if ( isset( $data[ $k ] ) && '' !== (string) $data[ $k ] ) {
				$v       = in_array( $k, array( 'trip', 'departure' ), true ) ? get_the_title( (int) $data[ $k ] ) : $data[ $k ];
				$lines[] = $f[0] . ': ' . html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' );
			}
		}
		foreach ( $extra as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return $lines;
	}

	/**
	 * Email the guest a copy of what they sent. Replies go to the company.
	 * Each address gets at most two copies a day, so the form can't be used to flood someone's inbox.
	 *
	 * @param int    $id    Enquiry ID.
	 * @param array  $data  Main fields.
	 * @param array  $extra Extra details.
	 * @param string $form  Form name.
	 * @return bool Whether a copy was sent.
	 */
	private static function guest_copy( $id, $data, $extra, $form ) {
		/**
		 * Whether to email the guest a copy of this enquiry.
		 *
		 * @param bool   $send Setting "Email guests a copy".
		 * @param int    $id   Enquiry ID.
		 * @param string $form Form name.
		 */
		if ( ! apply_filters( 'journeyline_guest_copy', (bool) Settings::get( 'guest_copy' ), $id, $form ) || empty( $data['email'] ) ) {
			return false;
		}
		$key = 'journeyline_copy_' . md5( strtolower( (string) $data['email'] ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 2 ) {
			return false;
		}
		set_transient( $key, $n + 1, DAY_IN_SECONDS );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array(
			/* translators: %s: guest's name */
			sprintf( __( 'Hello %s,', 'journeyline' ), $data['name'] ),
			'',
			(string) Settings::get( 'guest_message' ),
			'',
		);
		$lines   = array_merge( $lines, self::summary( $data, $extra ) );
		$lines[] = '';
		$lines[] = $site;
		$lines[] = home_url( '/' );
		/* translators: %s: site name */
		$subject = sprintf( __( 'Your message to %s', 'journeyline' ), $site );
		$headers = array( 'Reply-To: ' . $site . ' <' . self::company_email() . '>' );
		/**
		 * Change the guest's copy before it is sent.
		 *
		 * @param array $mail Keys: subject, lines, headers.
		 * @param int   $id   Enquiry ID.
		 */
		$mail = (array) apply_filters( 'journeyline_guest_copy_mail', compact( 'subject', 'lines', 'headers' ), $id );
		return true === self::send( (string) $data['email'], (string) $mail['subject'], implode( "\n", (array) $mail['lines'] ), (array) $mail['headers'] );
	}

	/**
	 * Read-only view of one enquiry.
	 */
	public static function box() {
		add_meta_box( 'journeyline-enquiry', __( 'What they sent', 'journeyline' ), array( __CLASS__, 'render' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Draw the enquiry.
	 *
	 * @param \WP_Post $post Enquiry.
	 */
	public static function render( $post ) {
		$data  = (array) get_post_meta( $post->ID, 'jrnl_data', true );
		$extra = (array) get_post_meta( $post->ID, 'jrnl_details', true );
		echo '<table class="widefat striped"><tbody>';
		foreach ( self::fields() as $k => $f ) {
			if ( isset( $data[ $k ] ) && '' !== (string) $data[ $k ] ) {
				$v = in_array( $k, array( 'trip', 'departure' ), true ) ? get_the_title( (int) $data[ $k ] ) : $data[ $k ];
				echo '<tr><th scope="row" style="width:180px">' . esc_html( $f[0] ) . '</th><td>' . nl2br( esc_html( (string) $v ) ) . '</td></tr>';
			}
		}
		foreach ( $extra as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . nl2br( esc_html( (string) $value ) ) . '</td></tr>';
		}
		$page = (string) get_post_meta( $post->ID, 'jrnl_page', true );
		if ( $page ) {
			echo '<tr><th scope="row">' . esc_html__( 'Sent from', 'journeyline' ) . '</th><td><a href="' . esc_url( $page ) . '">' . esc_html( $page ) . '</a></td></tr>';
		}
		$mail = (string) get_post_meta( $post->ID, 'jrnl_mail', true );
		if ( '' !== $mail ) {
			echo '<tr><th scope="row">' . esc_html__( 'Email to you', 'journeyline' ) . '</th><td>' . ( 'sent' === $mail ? esc_html__( 'Sent', 'journeyline' ) : esc_html( __( 'Couldn\'t be sent:', 'journeyline' ) . ' ' . $mail ) ) . '</td></tr>';
		}
		if ( get_post_meta( $post->ID, 'jrnl_copy_sent', true ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Copy to guest', 'journeyline' ) . '</th><td>' . esc_html__( 'Sent', 'journeyline' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * List columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'        => $cols['cb'] ?? '',
			'title'     => __( 'Enquiry', 'journeyline' ),
			'jrnl_status' => __( 'Status', 'journeyline' ),
			'jrnl_from'   => __( 'Email', 'journeyline' ),
			'jrnl_src'    => __( 'Came from', 'journeyline' ),
			'jrnl_owner'  => __( 'Handled by', 'journeyline' ),
			'jrnl_form'   => __( 'Form', 'journeyline' ),
			'date'      => __( 'Received', 'journeyline' ),
		);
	}

	/**
	 * Fill list columns.
	 *
	 * @param string $col Column.
	 * @param int    $id  Enquiry ID.
	 */
	public static function column( $col, $id ) {
		$data = (array) get_post_meta( $id, 'jrnl_data', true );
		if ( 'jrnl_from' === $col ) {
			echo esc_html( (string) ( $data['email'] ?? $data['phone'] ?? '' ) );
		} elseif ( 'jrnl_status' === $col ) {
			$s = Inbox::status( $id );
			echo '<span class="jl-status jl-status-' . esc_attr( $s ) . '">' . esc_html( Inbox::statuses()[ $s ] ) . '</span>';
			$due = (string) get_post_meta( $id, 'jrnl_follow_up', true );
			if ( $due && ! in_array( $s, array( 'booked', 'lost' ), true ) ) {
				/* translators: %s: date */
				echo '<br><small class="jl-due' . ( $due <= wp_date( 'Y-m-d' ) ? ' is-due' : '' ) . '">' . esc_html( sprintf( __( 'Follow up %s', 'journeyline' ), wp_date( 'j M', strtotime( $due ) ) ) ) . '</small>';
			}
		} elseif ( 'jrnl_src' === $col ) {
			echo esc_html( Inbox::source_label( (array) get_post_meta( $id, 'jrnl_source', true ) ) );
		} elseif ( 'jrnl_owner' === $col ) {
			$u = get_userdata( (int) get_post_meta( $id, 'jrnl_owner', true ) );
			echo $u ? esc_html( $u->display_name ) : '';
		} elseif ( 'jrnl_form' === $col ) {
			$form = (string) get_post_meta( $id, 'jrnl_form', true );
			echo esc_html( 'by-hand' === $form ? __( 'Added by hand', 'journeyline' ) : $form );
		}
	}
}
