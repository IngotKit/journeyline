<?php
/**
 * Newsletter sign-ups: the Newsletter sign-up block, and optionally a tick box on the enquiry
 * form. Each person confirms by email first (unless switched off), and every email has a link to
 * unsubscribe. The team sees the list under Journeyline, then Newsletter, and can download it for their
 * email service; the Automations add-on can keep Sender, Mailchimp or Brevo up to date instead.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Newsletter.
 */
final class Newsletter {

	const TYPE = 'jrnl_subscriber';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'links' ) );
		add_action( 'journeyline_enquiry_received', array( __CLASS__, 'from_enquiry' ), 20, 5 );
		add_action( 'admin_post_journeyline_newsletter_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_notices', array( __CLASS__, 'list_intro' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * The private list of subscribers.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Newsletter', 'journeyline' ),
					'singular_name' => __( 'Subscriber', 'journeyline' ),
					'all_items'     => __( 'Newsletter', 'journeyline' ),
					'search_items'  => __( 'Search subscribers', 'journeyline' ),
					'not_found'     => __( 'Nobody has signed up yet.', 'journeyline' ),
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
			Enquiries::ROUTE,
			'/subscribe',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Whether people confirm by email before they are added.
	 *
	 * @return bool
	 */
	public static function double_opt_in() {
		return (bool) Settings::get( 'newsletter_confirm' );
	}

	/**
	 * Receive a sign-up from the block.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive( $req ) {
		$p = (array) $req->get_json_params();
		if ( ! $p ) {
			$p = (array) $req->get_body_params();
		}
		$started = isset( $p['_t'] ) ? (int) $p['_t'] : 0;
		if ( ! empty( $p['_hp'] ) || ( $started && ( time() - $started ) < 3 ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$key = 'journeyline_nl_' . Enquiries::visitor_key();
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			return new \WP_Error( 'journeyline_busy', __( 'We have had several sign-ups from you in the last hour. Please try again a little later.', 'journeyline' ), array( 'status' => 429 ) );
		}
		$email  = sanitize_email( (string) ( $p['email'] ?? '' ) );
		$errors = array();
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter an email address like name@example.com.', 'journeyline' );
		}
		if ( empty( $p['consent'] ) ) {
			$errors['consent'] = __( 'Tick the box so we can email you.', 'journeyline' );
		}
		if ( $errors ) {
			return new \WP_Error( 'journeyline_invalid', __( 'Some details need another look.', 'journeyline' ), array( 'status' => 400, 'fields' => $errors ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$id = self::add( $email, sanitize_text_field( (string) ( $p['nl_name'] ?? '' ) ), __( 'Sign-up form', 'journeyline' ), Inbox::clean_source( $p['source'] ?? array() ) );
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'journeyline_save', __( 'Sorry, that could not be saved. Please try again.', 'journeyline' ), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Someone ticked "Send me news" on the enquiry form.
	 *
	 * @param int   $id    Enquiry.
	 * @param array $data  Main fields.
	 * @param array $extra Extra details.
	 * @param array $form  Form settings.
	 * @param array $p     Everything the form sent.
	 */
	public static function from_enquiry( $id, $data, $extra = array(), $form = array(), $p = array() ) {
		if ( empty( $p['newsletter'] ) || ! Settings::get( 'newsletter_on_enquiry' ) || empty( $data['email'] ) ) {
			return;
		}
		self::add( (string) $data['email'], (string) ( $data['name'] ?? '' ), __( 'Enquiry form', 'journeyline' ), (array) get_post_meta( $id, 'jrnl_source', true ) );
	}

	/**
	 * The subscriber with this email address, if any.
	 *
	 * @param string $email Address.
	 * @return int
	 */
	public static function find( $email ) {
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => 'jrnl_email', 'value' => strtolower( (string) $email ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one address.
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Add someone, or send their confirmation again if they have not confirmed yet.
	 *
	 * @param string $email  Address.
	 * @param string $name   Name, may be empty.
	 * @param string $via    Where they signed up, for the team.
	 * @param array  $source Page and campaign they came from.
	 * @return int|\WP_Error Subscriber ID.
	 */
	public static function add( $email, $name, $via, $source = array() ) {
		$email = strtolower( sanitize_email( $email ) );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'journeyline_email', 'Invalid email.' );
		}
		$id = self::find( $email );
		if ( $id ) {
			if ( 'pending' === get_post_meta( $id, 'jrnl_nl_status', true ) && (int) get_post_meta( $id, 'jrnl_nl_asked', true ) < time() - 10 * MINUTE_IN_SECONDS ) {
				self::confirm_mail( $id );
			}
			return $id;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => '' !== $name ? $name . ' · ' . $email : $email,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, 'jrnl_email', $email );
		update_post_meta( $id, 'jrnl_name', $name );
		update_post_meta( $id, 'jrnl_nl_via', $via );
		update_post_meta( $id, 'jrnl_source', $source );
		update_post_meta( $id, 'jrnl_nl_token', wp_generate_password( 20, false ) );
		update_post_meta( $id, 'jrnl_nl_consent', time() );
		if ( self::double_opt_in() ) {
			update_post_meta( $id, 'jrnl_nl_status', 'pending' );
			self::confirm_mail( $id );
		} else {
			self::confirmed( $id );
		}
		return $id;
	}

	/**
	 * Mark someone as confirmed and tell anything that syncs the list.
	 *
	 * @param int $id Subscriber.
	 */
	private static function confirmed( $id ) {
		update_post_meta( $id, 'jrnl_nl_status', 'confirmed' );
		update_post_meta( $id, 'jrnl_nl_confirmed', time() );
		/**
		 * After someone joins the newsletter (confirmed, if confirmation is on). The Automations
		 * add-on uses this to add them to Sender, Mailchimp or Brevo.
		 *
		 * @param int    $id    Subscriber ID.
		 * @param string $email Email address.
		 * @param string $name  Name, may be empty.
		 */
		do_action( 'journeyline_newsletter_subscribed', $id, (string) get_post_meta( $id, 'jrnl_email', true ), (string) get_post_meta( $id, 'jrnl_name', true ) );
	}

	/**
	 * A subscriber's link: confirm or unsubscribe.
	 *
	 * @param int    $id Subscriber.
	 * @param string $do confirm or stop.
	 * @return string
	 */
	public static function link( $id, $do ) {
		return add_query_arg( array( 'journeyline_newsletter' => $do, 'id' => $id, 'key' => (string) get_post_meta( $id, 'jrnl_nl_token', true ) ), home_url( '/' ) );
	}

	/**
	 * Send the email that asks someone to confirm.
	 *
	 * @param int $id Subscriber.
	 */
	private static function confirm_mail( $id ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name  = (string) get_post_meta( $id, 'jrnl_name', true );
		$lines = array(
			/* translators: %s: name */
			'' !== $name ? sprintf( __( 'Hello %s,', 'journeyline' ), $name ) : __( 'Hello,', 'journeyline' ),
			'',
			/* translators: %s: site name */
			sprintf( __( 'Please confirm that you would like the %s newsletter:', 'journeyline' ), $site ),
			self::link( $id, 'confirm' ),
			'',
			__( 'If you did not ask for this, ignore this email and you will not hear from us.', 'journeyline' ),
			'',
			$site,
			home_url( '/' ),
		);
		/**
		 * Change the newsletter confirmation email before it is sent.
		 *
		 * @param array $mail Keys: subject, lines.
		 * @param int   $id   Subscriber ID.
		 */
		$mail = (array) apply_filters(
			'journeyline_newsletter_confirm_mail',
			array(
				/* translators: %s: site name */
				'subject' => sprintf( __( 'Please confirm: %s newsletter', 'journeyline' ), $site ),
				'lines'   => $lines,
			),
			$id
		);
		Email::send( (string) get_post_meta( $id, 'jrnl_email', true ), (string) $mail['subject'], implode( "\n", (array) $mail['lines'] ), array(), array(), array( 'button' => array( __( 'Yes, sign me up', 'journeyline' ), self::link( $id, 'confirm' ) ) ) );
		update_post_meta( $id, 'jrnl_nl_asked', time() );
	}

	/**
	 * Confirm or unsubscribe from a link in an email.
	 */
	public static function links() {
		if ( empty( $_GET['journeyline_newsletter'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked against the subscriber's own key.
			return;
		}
		$do  = sanitize_key( wp_unslash( $_GET['journeyline_newsletter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ok  = in_array( $do, array( 'confirm', 'stop' ), true ) && self::TYPE === get_post_type( $id ) && '' !== $key && hash_equals( (string) get_post_meta( $id, 'jrnl_nl_token', true ), $key );
		if ( $ok && 'confirm' === $do ) {
			if ( 'confirmed' !== get_post_meta( $id, 'jrnl_nl_status', true ) ) {
				self::confirmed( $id );
			}
			$msg = __( 'Thank you, you are on the list. Every newsletter has a link to unsubscribe.', 'journeyline' );
		} elseif ( $ok ) {
			self::remove( $id );
			$msg = __( 'Done. You won\'t get the newsletter any more.', 'journeyline' );
		} else {
			$msg = __( 'This link doesn\'t work any more. If you want to unsubscribe, reply to any newsletter and we will take you off the list.', 'journeyline' );
		}
		wp_die( '<p>' . esc_html( $msg ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</a></p>', esc_html__( 'Newsletter', 'journeyline' ), array( 'response' => 200 ) );
	}

	/**
	 * Take someone off the list.
	 *
	 * @param int $id Subscriber.
	 */
	public static function remove( $id ) {
		$email = (string) get_post_meta( $id, 'jrnl_email', true );
		wp_delete_post( $id, true );
		/**
		 * After someone leaves the newsletter. The Automations add-on uses this to unsubscribe
		 * them in Sender, Mailchimp or Brevo too.
		 *
		 * @param string $email Email address.
		 */
		do_action( 'journeyline_newsletter_unsubscribed', $email );
	}

	/**
	 * Above the list: what it is and the download button.
	 */
	public static function list_intro() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . self::TYPE !== $screen->id ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=journeyline_newsletter_csv' ), 'journeyline_newsletter_csv' );
		echo '<div class="notice notice-info"><p>' . esc_html__( 'People who signed up for your newsletter. Download the list to import it into your email service (Sender, Mailchimp, Brevo and others take a spreadsheet), or let the Automations add-on keep it up to date for you.', 'journeyline' ) . '</p><p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download confirmed subscribers (CSV)', 'journeyline' ) . '</a></p></div>';
	}

	/**
	 * Download the confirmed subscribers.
	 */
	public static function csv() {
		if ( ! current_user_can( Plugin::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		check_admin_referer( 'journeyline_newsletter_csv' );
		$rows = array( array( 'email', 'name', 'signed_up', 'confirmed', 'via' ) );
		foreach ( get_posts( array( 'post_type' => self::TYPE, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) ) as $id ) {
			if ( 'confirmed' !== get_post_meta( $id, 'jrnl_nl_status', true ) ) {
				continue;
			}
			$c      = (int) get_post_meta( $id, 'jrnl_nl_confirmed', true );
			$rows[] = array( (string) get_post_meta( $id, 'jrnl_email', true ), (string) get_post_meta( $id, 'jrnl_name', true ), get_the_date( 'Y-m-d', $id ), $c ? wp_date( 'Y-m-d', $c ) : '', (string) get_post_meta( $id, 'jrnl_nl_via', true ) );
		}
		Inbox::send_csv( 'newsletter-subscribers.csv', $rows );
	}

	/**
	 * List columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'          => $cols['cb'] ?? '',
			'title'       => __( 'Subscriber', 'journeyline' ),
			'jrnl_status' => __( 'Status', 'journeyline' ),
			'jrnl_via'    => __( 'Signed up through', 'journeyline' ),
			'date'        => __( 'Signed up', 'journeyline' ),
		);
	}

	/**
	 * Fill a column.
	 *
	 * @param string $col Column.
	 * @param int    $id  Subscriber.
	 */
	public static function column( $col, $id ) {
		if ( 'jrnl_status' === $col ) {
			echo esc_html( 'confirmed' === get_post_meta( $id, 'jrnl_nl_status', true ) ? __( 'Confirmed', 'journeyline' ) : __( 'Waiting for them to confirm', 'journeyline' ) );
		} elseif ( 'jrnl_via' === $col ) {
			$via = (string) get_post_meta( $id, 'jrnl_nl_via', true );
			$src = Inbox::source_label( (array) get_post_meta( $id, 'jrnl_source', true ) );
			echo esc_html( $via . ( '' !== $src ? ' · ' . $src : '' ) );
		}
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $list Exporters.
	 * @return array
	 */
	public static function exporters( $list ) {
		$list['journeyline-newsletter'] = array(
			'exporter_friendly_name' => __( 'Journeyline newsletter', 'journeyline' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $list;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $list Erasers.
	 * @return array
	 */
	public static function erasers( $list ) {
		$list['journeyline-newsletter'] = array(
			'eraser_friendly_name' => __( 'Journeyline newsletter', 'journeyline' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $list;
	}

	/**
	 * Export.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		$id    = self::find( $email );
		if ( $id ) {
			$c       = (int) get_post_meta( $id, 'jrnl_nl_confirmed', true );
			$items[] = array(
				'group_id'    => 'journeyline-newsletter',
				'group_label' => __( 'Newsletter', 'journeyline' ),
				'item_id'     => 'subscriber-' . $id,
				'data'        => array(
					array( 'name' => __( 'Email', 'journeyline' ), 'value' => (string) get_post_meta( $id, 'jrnl_email', true ) ),
					array( 'name' => __( 'Name', 'journeyline' ), 'value' => (string) get_post_meta( $id, 'jrnl_name', true ) ),
					array( 'name' => __( 'Signed up', 'journeyline' ), 'value' => get_the_date( 'j F Y', $id ) ),
					array( 'name' => __( 'Confirmed', 'journeyline' ), 'value' => $c ? wp_date( 'j F Y', $c ) : __( 'No', 'journeyline' ) ),
				),
			);
		}
		return array( 'data' => $items, 'done' => true );
	}

	/**
	 * Erase.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$id = self::find( $email );
		if ( $id ) {
			self::remove( $id );
		}
		return array( 'items_removed' => $id ? 1 : 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
