<?php
/**
 * Reply to an enquiry from the dashboard: write a reply, or start from a saved one, and send it to
 * the guest by email. Replies are kept on the enquiry, and a new enquiry is marked replied.
 *
 * Saved replies are shared by the whole team. {name}, {trip}, {date} and {site} are filled in
 * when the reply is sent.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Replies.
 */
final class Replies {

	const OPTION = 'journeyline_saved_replies';
	const NONCE  = 'journeyline_reply';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . Enquiries::TYPE, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . Enquiries::TYPE, array( __CLASS__, 'save' ), 20, 2 ); // After the inbox box, so "replied" wins over the status list.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'script' ) );
	}

	/**
	 * The saved replies: [ [ name, subject, text ], ... ].
	 *
	 * @return array
	 */
	public static function saved() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * Fill in {name}, {trip}, {date} and {site}.
	 *
	 * @param string $text Text.
	 * @param int    $id   Enquiry.
	 * @return string
	 */
	public static function fill( $text, $id ) {
		$data = (array) get_post_meta( $id, 'jrnl_data', true );
		$trip = ! empty( $data['trip'] ) ? Seo::plain( get_post_field( 'post_title', (int) $data['trip'] ) ) : '';
		$date = '';
		if ( ! empty( $data['departure'] ) ) {
			$start = (string) get_post_meta( (int) $data['departure'], 'jrnl_start', true );
			$date  = $start ? wp_date( 'j F Y', strtotime( $start ) ) : '';
		}
		$name = trim( (string) ( $data['name'] ?? '' ) );
		$first = $name ? preg_split( '/\s+/', $name )[0] : '';
		/**
		 * The words filled in for {name}, {trip}, {date} and {site} in a reply.
		 *
		 * @param array $words Placeholder => text.
		 * @param int   $id    Enquiry ID.
		 */
		$words = (array) apply_filters(
			'journeyline_reply_placeholders',
			array(
				'{name}' => $first,
				'{trip}' => $trip,
				'{date}' => $date,
				'{site}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			$id
		);
		return strtr( $text, $words );
	}

	/**
	 * The Reply box, under what the guest sent.
	 */
	public static function box() {
		global $post;
		$data = $post ? (array) get_post_meta( $post->ID, 'jrnl_data', true ) : array();
		if ( empty( $data['email'] ) ) {
			return;
		}
		add_meta_box( 'journeyline-reply', __( 'Reply', 'journeyline' ), array( __CLASS__, 'render' ), Enquiries::TYPE, 'normal', 'high' );
	}

	/**
	 * Draw the Reply box.
	 *
	 * @param \WP_Post $post Enquiry.
	 */
	public static function render( $post ) {
		wp_nonce_field( self::NONCE, 'journeyline_reply_nonce' );
		$data   = (array) get_post_meta( $post->ID, 'jrnl_data', true );
		$result = get_transient( 'journeyline_reply_' . get_current_user_id() );
		if ( is_array( $result ) && (int) $result[0] === $post->ID ) {
			delete_transient( 'journeyline_reply_' . get_current_user_id() );
			echo '<div class="notice inline ' . ( 'sent' === $result[1] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( 'sent' === $result[1] ? __( 'Reply sent.', 'journeyline' ) : $result[1] ) . '</p></div>';
		}
		$kept  = is_array( $result ) && (int) $result[0] === $post->ID ? (string) ( $result[2] ?? '' ) : '';
		$saved = self::saved();
		echo '<div class="jl-reply">';
		/* translators: %s: guest's email address */
		echo '<p>' . esc_html( sprintf( __( 'Sent to %s from this website, with your enquiry address to reply to.', 'journeyline' ), $data['email'] ) ) . '</p>';
		if ( $saved ) {
			echo '<p><label for="jl-saved"><b>' . esc_html__( 'Start from a saved reply', 'journeyline' ) . '</b></label><br><select id="jl-saved" name="journeyline_reply_saved"><option value="">' . esc_html__( 'Choose one', 'journeyline' ) . '</option>';
			foreach ( $saved as $i => $r ) {
				echo '<option value="' . esc_attr( (string) $i ) . '" data-subject="' . esc_attr( (string) ( $r[1] ?? '' ) ) . '" data-text="' . esc_attr( (string) ( $r[2] ?? '' ) ) . '">' . esc_html( (string) ( $r[0] ?? '' ) ) . '</option>';
			}
			echo '</select> <button type="submit" name="journeyline_reply_delete" value="1" class="button-link button-link-delete" id="jl-saved-delete">' . esc_html__( 'Delete the chosen saved reply', 'journeyline' ) . '</button></p>';
		}
		$trip = ! empty( $data['trip'] ) ? __( 'Your enquiry about {trip}', 'journeyline' ) : __( 'Your enquiry to {site}', 'journeyline' );
		echo '<p><label for="jl-reply-subject"><b>' . esc_html__( 'Subject', 'journeyline' ) . '</b></label><br><input type="text" id="jl-reply-subject" name="journeyline_reply_subject" class="widefat" value="' . esc_attr( $trip ) . '"></p>';
		echo '<p><label for="jl-reply-text"><b>' . esc_html__( 'Message', 'journeyline' ) . '</b></label><br><textarea id="jl-reply-text" name="journeyline_reply_text" rows="8" class="widefat">' . esc_textarea( $kept ) . '</textarea>';
		echo '<small>' . esc_html__( '{name} (their first name), {trip}, {date} and {site} are filled in when you send.', 'journeyline' ) . '</small></p>';
		echo '<p><label><input type="checkbox" name="journeyline_reply_keep" value="1" id="jl-reply-keep"> ' . esc_html__( 'Also save it as a saved reply, named', 'journeyline' ) . '</label> <input type="text" name="journeyline_reply_name" id="jl-reply-name" aria-label="' . esc_attr__( 'Name of the saved reply', 'journeyline' ) . '"></p>';
		echo '<p><button type="submit" name="journeyline_reply_send" value="1" class="button button-primary" id="jl-reply-send">' . esc_html__( 'Send reply', 'journeyline' ) . '</button> <a class="button" href="' . esc_url( 'mailto:' . $data['email'] ) . '">' . esc_html__( 'Open in my email program', 'journeyline' ) . '</a></p>';
		$sent = array_reverse( array_filter( (array) get_post_meta( $post->ID, 'jrnl_replies', true ), 'is_array' ) );
		if ( $sent ) {
			echo '<h3>' . esc_html__( 'Replies sent', 'journeyline' ) . '</h3><ul class="jl-notes">';
			foreach ( $sent as $r ) {
				$who = get_userdata( (int) ( $r['user'] ?? 0 ) );
				echo '<li><small>' . esc_html( wp_date( 'j M Y, H:i', (int) ( $r['time'] ?? 0 ) ) . ( $who ? ' · ' . $who->display_name : '' ) ) . '</small><br><b>' . esc_html( (string) ( $r['subject'] ?? '' ) ) . '</b><br>' . nl2br( esc_html( (string) ( $r['text'] ?? '' ) ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * Send, save or delete, when the enquiry is saved with one of the box's buttons.
	 *
	 * @param int      $id   Enquiry.
	 * @param \WP_Post $post Enquiry.
	 */
	public static function save( $id, $post ) {
		if ( ! isset( $_POST['journeyline_reply_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['journeyline_reply_nonce'] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$saved = self::saved();
		if ( ! empty( $_POST['journeyline_reply_delete'] ) ) {
			$i = isset( $_POST['journeyline_reply_saved'] ) ? sanitize_text_field( wp_unslash( $_POST['journeyline_reply_saved'] ) ) : '';
			if ( '' !== $i && isset( $saved[ (int) $i ] ) ) {
				unset( $saved[ (int) $i ] );
				update_option( self::OPTION, array_values( $saved ), false );
			}
			return;
		}
		$subject = isset( $_POST['journeyline_reply_subject'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['journeyline_reply_subject'] ) ) ) : '';
		$text    = isset( $_POST['journeyline_reply_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['journeyline_reply_text'] ) ) ) : '';
		if ( '' === $text ) {
			if ( ! empty( $_POST['journeyline_reply_send'] ) ) {
				set_transient( 'journeyline_reply_' . get_current_user_id(), array( $id, __( 'Write a message first.', 'journeyline' ) ), 300 );
			}
			return;
		}
		if ( ! empty( $_POST['journeyline_reply_keep'] ) ) {
			$name    = isset( $_POST['journeyline_reply_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['journeyline_reply_name'] ) ) ) : '';
			$saved[] = array( '' !== $name ? mb_substr( $name, 0, 80 ) : mb_substr( $subject, 0, 80 ), $subject, mb_substr( $text, 0, 10000 ) );
			update_option( self::OPTION, $saved, false );
		}
		if ( empty( $_POST['journeyline_reply_send'] ) ) {
			return;
		}
		$data = (array) get_post_meta( $id, 'jrnl_data', true );
		if ( empty( $data['email'] ) || ! is_email( $data['email'] ) ) {
			return;
		}
		$subject = self::fill( '' !== $subject ? $subject : __( 'Your enquiry to {site}', 'journeyline' ), $id );
		$text    = self::fill( $text, $id );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to      = (string) Settings::get( 'enquiry_email' );
		$to      = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		$ok      = Email::send( (string) $data['email'], $subject, $text, array( 'Reply-To: ' . $site . ' <' . $to . '>' ) );
		if ( ! $ok ) {
			set_transient( 'journeyline_reply_' . get_current_user_id(), array( $id, __( 'WordPress couldn\'t send it. Your host may not send email from websites. Your message is still below.', 'journeyline' ), $text ), 300 );
			return;
		}
		$sent   = array_filter( (array) get_post_meta( $id, 'jrnl_replies', true ), 'is_array' );
		$sent[] = array( 'time' => time(), 'user' => get_current_user_id(), 'subject' => $subject, 'text' => mb_substr( $text, 0, 10000 ) );
		update_post_meta( $id, 'jrnl_replies', $sent );
		if ( 'new' === Inbox::status( $id ) ) {
			Inbox::set_status( $id, 'replied' );
		}
		set_transient( 'journeyline_reply_' . get_current_user_id(), array( $id, 'sent' ), 300 );
		/**
		 * After a reply is sent from the dashboard.
		 *
		 * @param int    $id      Enquiry ID.
		 * @param string $subject Subject.
		 * @param string $text    Message.
		 */
		do_action( 'journeyline_reply_sent', $id, $subject, $text );
	}

	/**
	 * Choosing a saved reply fills in the subject and message.
	 */
	public static function script() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Enquiries::TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		wp_register_script( 'journeyline-replies', false, array(), VERSION, true );
		wp_enqueue_script( 'journeyline-replies' );
		wp_add_inline_script( 'journeyline-replies', '(function(){var s=document.getElementById("jl-saved");if(!s){return;}var t=document.getElementById("jl-reply-text"),j=document.getElementById("jl-reply-subject"),d=document.getElementById("jl-saved-delete");s.addEventListener("change",function(){var o=s.options[s.selectedIndex];if(!o.value){return;}if(t.value.trim()&&!window.confirm(' . wp_json_encode( __( 'Replace what you have written?', 'journeyline' ) ) . ')){s.value="";return;}t.value=o.getAttribute("data-text");if(o.getAttribute("data-subject")){j.value=o.getAttribute("data-subject");}});if(d){d.addEventListener("click",function(e){if(!s.value||!window.confirm(' . wp_json_encode( __( 'Delete this saved reply for everyone?', 'journeyline' ) ) . ')){e.preventDefault();}});}})();' );
	}
}
