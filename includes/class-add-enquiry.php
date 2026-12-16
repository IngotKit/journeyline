<?php
/**
 * Enquiries added by hand: someone rang, sent a WhatsApp message or stopped by. They join the same
 * inbox as those from the website, with the same status, reminder, notes and reports. No email goes
 * to anyone.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * The "Add an enquiry" screen.
 */
final class Add_Enquiry {

	const PAGE = 'journeyline-add-enquiry';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_post_journeyline_add_enquiry', array( __CLASS__, 'save' ) );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'button' ), 5 );
	}

	/**
	 * How the person got in touch: key => label.
	 *
	 * @return array
	 */
	public static function ways() {
		/**
		 * The ways someone can get in touch, for enquiries added by hand.
		 *
		 * @param array $ways Key => label.
		 */
		return (array) apply_filters(
			'journeyline_enquiry_ways',
			array(
				'phone'     => __( 'Phone call', 'journeyline' ),
				'whatsapp'  => __( 'WhatsApp', 'journeyline' ),
				'email'     => __( 'Email', 'journeyline' ),
				'social'    => __( 'Social media message', 'journeyline' ),
				'in-person' => __( 'In person', 'journeyline' ),
				'other'     => __( 'Another way', 'journeyline' ),
			)
		);
	}

	/**
	 * The screen's address.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'edit.php?post_type=' . Content_Types::TRIP . '&page=' . self::PAGE );
	}

	/**
	 * Register the screen (kept out of the menu; opened from the list's button).
	 */
	public static function menu() {
		add_submenu_page( Menu::parent(), __( 'Add an enquiry', 'journeyline' ), __( 'Add an enquiry', 'journeyline' ), Plugin::CAP, self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * "Add an enquiry" above the list.
	 *
	 * @param string $which top or bottom.
	 */
	public static function button( $which ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' === $which && $screen && 'edit-' . Enquiries::TYPE === $screen->id && current_user_can( Plugin::CAP ) ) {
			echo '<div class="alignleft actions"><a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Add an enquiry', 'journeyline' ) . '</a></div>';
		}
	}

	/**
	 * The form.
	 */
	public static function page() {
		$key  = 'journeyline_add_enquiry_' . get_current_user_id();
		$back = get_transient( $key );
		delete_transient( $key );
		$v    = is_array( $back ) ? $back : array();
		$get  = static fn( $k ) => (string) ( $v[ $k ] ?? '' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Add an enquiry', 'journeyline' ) . '</h1><p>' . esc_html__( 'For someone who rang, sent a message or stopped by. It joins your inbox with the others. Nobody is emailed.', 'journeyline' ) . '</p>';
		if ( ! empty( $v['error'] ) ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $get( 'error' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_add_enquiry">';
		wp_nonce_field( 'journeyline_add_enquiry' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$text = static function ( $k, $label, $type = 'text', $help = '', $extra = '' ) use ( $get ) {
			echo '<tr><th scope="row"><label for="jl-ae-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" id="jl-ae-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $get( $k ) ) . '" class="' . ( 'text' === $type || 'email' === $type || 'tel' === $type ? 'regular-text' : 'small-text' ) . '"' . ( 'name' === $k ? ' required' : '' ) . ( 'number' === $type ? ' min="0" step="1"' : '' ) . ( 'date' === $type ? ' style="width:auto"' : '' ) . '>' . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>';
		};
		$text( 'name', __( 'Name', 'journeyline' ) );
		$text( 'email', __( 'Email', 'journeyline' ), 'email', __( 'An email address or a phone number: at least one, so you can reply.', 'journeyline' ) );
		$text( 'phone', __( 'Phone or WhatsApp', 'journeyline' ), 'tel' );
		echo '<tr><th scope="row"><label for="jl-ae-way">' . esc_html__( 'How they got in touch', 'journeyline' ) . '</label></th><td><select id="jl-ae-way" name="way">';
		foreach ( self::ways() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $get( 'way' ), $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		$trips = array_filter( get_posts( array( 'post_type' => Content_Types::TRIP, 'post_status' => 'publish', 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' ) ), array( I18n::class, 'is_original' ) );
		$deps  = Departures::upcoming( array( 'limit' => 500 ) );
		echo '<tr><th scope="row"><label for="jl-ae-about">' . esc_html( (string) Settings::get( 'trip_label' ) ) . '</label></th><td><select id="jl-ae-about" name="about"><option value="">' . esc_html__( 'Not about one in particular', 'journeyline' ) . '</option>';
		foreach ( $trips as $t ) {
			$name = Seo::plain( get_post_field( 'post_title', $t ) );
			/* translators: %s: trip */
			echo '<optgroup label="' . esc_attr( $name ) . '"><option value="t' . (int) $t . '"' . selected( $get( 'about' ), 't' . $t, false ) . '>' . esc_html( sprintf( __( '%s, no date yet', 'journeyline' ), $name ) ) . '</option>';
			foreach ( $deps as $d ) {
				if ( (int) get_post_meta( $d, 'jrnl_trip_id', true ) === (int) $t ) {
					$st = Departures::status( $d );
					echo '<option value="d' . (int) $d . '"' . selected( $get( 'about' ), 'd' . $d, false ) . '>' . esc_html( $name . ', ' . wp_date( 'j M Y', strtotime( (string) get_post_meta( $d, 'jrnl_start', true ) ) ) . ' (' . $st['label'] . ')' ) . '</option>';
				}
			}
			echo '</optgroup>';
		}
		echo '</select><p class="description">' . esc_html__( 'If the date you choose is sold out, they join its waitlist.', 'journeyline' ) . '</p></td></tr>';
		$text( 'travellers', __( 'Travellers', 'journeyline' ), 'number' );
		echo '<tr><th scope="row"><label for="jl-ae-message">' . esc_html__( 'What they asked', 'journeyline' ) . '</label></th><td><textarea id="jl-ae-message" name="message" rows="5" class="large-text">' . esc_textarea( $get( 'message' ) ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="jl-ae-status">' . esc_html__( 'Status', 'journeyline' ) . '</label></th><td><select id="jl-ae-status" name="status">';
		foreach ( Inbox::statuses() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $get( 'status' ) ? $get( 'status' ) : 'new', $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		$text( 'follow_up', __( 'Remind me on', 'journeyline' ), 'date', __( 'Optional. You get an email that day, unless it is booked or lost by then.', 'journeyline' ) );
		echo '</tbody></table>';
		submit_button( __( 'Add the enquiry', 'journeyline' ) );
		echo '</form></div>';
	}

	/**
	 * Save it.
	 */
	public static function save() {
		check_admin_referer( 'journeyline_add_enquiry' );
		if ( ! current_user_can( Plugin::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		$p = array();
		foreach ( array( 'name', 'email', 'phone', 'way', 'about', 'travellers', 'status', 'follow_up' ) as $k ) {
			$p[ $k ] = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ), 0, 200 ) : '';
		}
		$p['message'] = isset( $_POST['message'] ) ? mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) ), 0, 5000 ) : '';
		$id           = self::add( $p );
		if ( is_wp_error( $id ) ) {
			set_transient( 'journeyline_add_enquiry_' . get_current_user_id(), $p + array( 'error' => $id->get_error_message() ), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url() );
			exit;
		}
		wp_safe_redirect( (string) get_edit_post_link( $id, 'url' ) );
		exit;
	}

	/**
	 * Add one enquiry.
	 *
	 * @param array $p Cleaned: name, email, phone, way, about (t + trip ID or d + departure ID),
	 *                 travellers, message, status, follow_up.
	 * @return int|\WP_Error Enquiry ID.
	 */
	public static function add( $p ) {
		$p = wp_parse_args( $p, array( 'name' => '', 'email' => '', 'phone' => '', 'way' => 'other', 'about' => '', 'travellers' => '', 'message' => '', 'status' => 'new', 'follow_up' => '' ) );
		if ( '' === $p['name'] ) {
			return new \WP_Error( 'journeyline_name', __( 'Enter the person\'s name.', 'journeyline' ) );
		}
		if ( '' !== $p['email'] && ! is_email( $p['email'] ) ) {
			return new \WP_Error( 'journeyline_email', __( 'That email address doesn\'t look right. Correct it, or leave it empty and give a phone number.', 'journeyline' ) );
		}
		if ( '' === $p['email'] && '' === $p['phone'] ) {
			return new \WP_Error( 'journeyline_contact', __( 'Enter an email address or a phone number, so you can reply.', 'journeyline' ) );
		}
		$trip = 't' === substr( $p['about'], 0, 1 ) ? absint( substr( $p['about'], 1 ) ) : 0;
		$dep  = 'd' === substr( $p['about'], 0, 1 ) ? absint( substr( $p['about'], 1 ) ) : 0;
		if ( $dep && Content_Types::DEPARTURE === get_post_type( $dep ) ) {
			$trip = (int) get_post_meta( $dep, 'jrnl_trip_id', true );
		} else {
			$dep = 0;
		}
		if ( ! Fields::can_use_trip( $trip ) ) { // Not a trip, or one this person can't see.
			$trip = 0;
			$dep  = 0;
		}
		$data = array_filter(
			array(
				'name'       => $p['name'],
				'email'      => $p['email'],
				'phone'      => $p['phone'],
				'trip'       => $trip,
				'departure'  => $dep,
				'travellers' => absint( $p['travellers'] ),
				'message'    => $p['message'],
			)
		);
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => Enquiries::TYPE,
					'post_status' => 'private',
					/* translators: 1: person's name, 2: what it is about */
					'post_title'  => sprintf( __( '%1$s · %2$s', 'journeyline' ), $p['name'], $trip ? get_post_field( 'post_title', $trip ) : __( 'General enquiry', 'journeyline' ) ),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$ways  = self::ways();
		$way   = isset( $ways[ $p['way'] ] ) ? $p['way'] : 'other';
		$extra = array();
		$user  = wp_get_current_user();
		$extra[ __( 'Got in touch by', 'journeyline' ) ] = $ways[ $way ] ?? $way;
		if ( $user->exists() ) {
			$extra[ __( 'Added by', 'journeyline' ) ] = $user->display_name;
		}
		if ( $dep && 'sold-out' === Departures::status( $dep )['key'] ) {
			update_post_meta( $id, 'jrnl_waitlist_dep', $dep );
			$extra[ __( 'Waitlist', 'journeyline' ) ] = __( 'Yes: this date is full, so they joined its waitlist.', 'journeyline' );
		}
		update_post_meta( $id, 'jrnl_form', 'by-hand' );
		update_post_meta( $id, 'jrnl_data', wp_slash( $data ) );
		update_post_meta( $id, 'jrnl_email', strtolower( $p['email'] ) );
		update_post_meta( $id, 'jrnl_details', wp_slash( $extra ) );
		update_post_meta( $id, 'jrnl_page', '' );
		update_post_meta( $id, 'jrnl_source', array( 'way' => $way ) );
		update_post_meta( $id, 'jrnl_owner', get_current_user_id() );
		update_post_meta( $id, 'jrnl_status', 'new' );
		if ( 'new' !== $p['status'] ) {
			Inbox::set_status( $id, sanitize_key( $p['status'] ) );
			delete_post_meta( $id, 'jrnl_answered_at' ); // Answered before it was typed in: it says nothing about how fast you reply.
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $p['follow_up'] ) ) {
			update_post_meta( $id, 'jrnl_follow_up', $p['follow_up'] );
		}
		/**
		 * An enquiry was added by hand. (Those from the website's forms have their own:
		 * journeyline_enquiry_received.)
		 *
		 * @param int    $id   Enquiry ID.
		 * @param array  $data Main fields.
		 * @param string $way  How they got in touch.
		 */
		do_action( 'journeyline_enquiry_added', $id, $data, $way );
		return $id;
	}
}
