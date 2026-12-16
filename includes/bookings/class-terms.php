<?php
/**
 * A record of what each guest accepted: the booking terms (which page, and which version of it) and
 * the "18 or over" tick, with the date and time. Kept on the booking.
 *
 * The words of the terms are copied the first time a guest accepts each version, so you can show
 * what was agreed even after the page changes. One copy per version, not one per booking.
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * Accepted terms.
 */
final class Terms {

	const TYPE = 'jrnl_terms_copy';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_journeyline_terms_copy', array( __CLASS__, 'show' ) );
	}

	/**
	 * Copies of the terms: private, with no screens of their own.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'label'           => __( 'Accepted booking terms', 'journeyline' ),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'can_export'      => true,
				'supports'        => array( 'title', 'editor' ),
				'capability_type' => 'post',
				'capabilities'    => \Journeyline\Plugin::staff_caps(),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * When the terms page last changed.
	 *
	 * @return int Unix time, or 0 without a terms page.
	 */
	public static function changed() {
		$page = (int) Pricing::get( 'terms_page' );
		return $page && get_post( $page ) ? (int) get_post_modified_time( 'U', true, $page ) : 0;
	}

	/**
	 * The record to keep on a booking.
	 *
	 * @param bool $terms The guest accepted the booking terms.
	 * @param bool $adult The guest confirmed they are 18 or over.
	 * @return array at, terms (page, title, url, modified, copy), adult. Empty when nothing was ticked.
	 */
	public static function record( $terms, $adult = false ) {
		$out  = array( 'at' => time() );
		$page = $terms ? get_post( (int) Pricing::get( 'terms_page' ) ) : null;
		if ( $page ) {
			$out['terms'] = array(
				'page'     => (int) $page->ID,
				'title'    => wp_specialchars_decode( get_the_title( $page ), ENT_QUOTES ),
				'url'      => (string) get_permalink( $page ),
				'modified' => self::changed(),
				'copy'     => self::copy( $page ),
			);
		}
		if ( $adult ) {
			$out['adult'] = 1;
		}
		return count( $out ) > 1 ? $out : array();
	}

	/**
	 * Keep the words of this version of the terms, unless they are kept already.
	 *
	 * @param \WP_Post $page Terms page.
	 * @return int The copy's ID, or 0 if it couldn't be saved.
	 */
	private static function copy( $page ) {
		$raw  = (string) $page->post_content;
		$html = wp_kses_post( do_shortcode( has_blocks( $raw ) ? do_blocks( $raw ) : wpautop( $raw ) ) );
		// The same words are the same version, however the page is laid out or saved again.
		$hash = md5( $page->ID . '|' . $page->post_title . '|' . preg_replace( '/\s+/', ' ', trim( wp_strip_all_tags( $html ) ) ) );
		$have = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'name'           => 'terms-' . $hash,
			)
		);
		if ( $have ) {
			return (int) $have[0];
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::TYPE,
					'post_status'  => 'private',
					'post_name'    => 'terms-' . $hash,
					'post_title'   => $page->post_title,
					'post_content' => $html,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, 'jrnl_terms_page', (int) $page->ID );
		update_post_meta( $id, 'jrnl_terms_modified', self::changed() );
		return (int) $id;
	}

	/**
	 * What a booking's guest accepted, in words.
	 *
	 * @param array $b Booking.
	 * @return array Lines of plain text; empty when nothing was asked or recorded.
	 */
	public static function lines( $b ) {
		if ( empty( $b['accepted'] ) && ( ! empty( $b['manual'] ) || ( ! empty( $b['id'] ) && get_post_meta( (int) $b['id'], 'jrnl_manual', true ) ) ) ) { // The second: entered before 0.24.
			return array( __( 'Not accepted online: this booking was entered by hand.', 'journeyline' ) );
		}
		$a   = (array) ( $b['accepted'] ?? array() );
		$out = array();
		if ( empty( $a['at'] ) ) {
			return $out;
		}
		$at = wp_date( 'j F Y, H:i', (int) $a['at'] );
		if ( ! empty( $a['terms'] ) ) {
			/* translators: 1: date and time, 2: name of the terms page, 3: date the terms were last changed */
			$out[] = sprintf( __( 'Accepted the booking terms on %1$s: "%2$s", version of %3$s.', 'journeyline' ), $at, $a['terms']['title'], wp_date( 'j F Y', (int) $a['terms']['modified'] ) );
		}
		if ( ! empty( $a['adult'] ) ) {
			/* translators: %s: date and time */
			$out[] = sprintf( __( 'Confirmed being 18 or over on %s.', 'journeyline' ), $at );
		}
		return $out;
	}

	/**
	 * The line for a booking's history.
	 *
	 * @param array $a Record from record().
	 * @return string
	 */
	public static function log_text( $a ) {
		$out = array();
		if ( ! empty( $a['terms'] ) ) {
			/* translators: %s: date the terms were last changed */
			$out[] = sprintf( __( 'Accepted the booking terms, version of %s.', 'journeyline' ), wp_date( 'j F Y', (int) $a['terms']['modified'] ) );
		}
		if ( ! empty( $a['adult'] ) ) {
			$out[] = __( 'Confirmed being 18 or over.', 'journeyline' );
		}
		return implode( ' ', $out );
	}

	/**
	 * A link to the kept copy, for the booking's screen.
	 *
	 * @param array $b Booking.
	 * @return string Address, or ''.
	 */
	public static function copy_url( $b ) {
		$id = (int) ( $b['accepted']['terms']['copy'] ?? 0 );
		return $id && get_post( $id ) ? wp_nonce_url( add_query_arg( array( 'action' => 'journeyline_terms_copy', 'copy' => $id ), admin_url( 'admin-post.php' ) ), 'journeyline_terms_copy_' . $id ) : '';
	}

	/**
	 * Show a kept copy on a plain page that prints well, for a payment dispute, say.
	 */
	public static function show() {
		$id = absint( $_GET['copy'] ?? 0 );
		check_admin_referer( 'journeyline_terms_copy_' . $id );
		$p = get_post( $id );
		if ( ! current_user_can( \Journeyline\Plugin::CAP ) || ! $p || self::TYPE !== $p->post_type ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		/* translators: 1: date the terms were last changed, 2: date and time the copy was kept */
		$note = sprintf( __( 'Version of %1$s. This copy was kept on %2$s, when a guest first accepted it.', 'journeyline' ), wp_date( 'j F Y, H:i', (int) get_post_meta( $id, 'jrnl_terms_modified', true ) ), get_the_date( 'j F Y, H:i', $id ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $p->post_title ) . '</title></head><body style="max-width:760px;margin:2rem auto;padding:0 1rem;font:16px/1.6 sans-serif">';
		echo '<p><em>' . esc_html( $note ) . '</em></p><h1>' . esc_html( $p->post_title ) . '</h1>' . wp_kses_post( $p->post_content ) . '</body></html>';
		exit;
	}
}
