<?php
/**
 * More photos and details for the things operators describe in a line and a photo: extras,
 * experiences, and hotels and restaurants. Each can have up to 12 more photos and a longer
 * description; guests see them under "More about ..." where the thing is shown.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * More_Details.
 */
final class More_Details {

	const MAX_PHOTOS = 12;
	const MAX_TEXT   = 3000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The photo picker on the experience and place screens (the trip screen loads it already).
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, array( Experiences::TYPE, Places::TYPE ), true ) || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION );
		wp_enqueue_script( 'journeyline-admin', URL . 'assets/admin.js', array(), VERSION, true );
		wp_localize_script( 'journeyline-admin', 'JOURNEYLINE_ADMIN', self::strings() );
	}

	/**
	 * Words for the picker.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'morePhotos' => __( 'Choose more photos', 'journeyline' ),
			'addMore'    => __( 'Add these photos', 'journeyline' ),
			/* translators: %d: most photos */
			'tooMany'    => sprintf( __( 'Up to %d photos. The first ones were kept.', 'journeyline' ), self::MAX_PHOTOS ),
			'removePhoto' => __( 'Remove this photo', 'journeyline' ),
			'photo'      => __( 'Choose a photo', 'journeyline' ),
			'usePhoto'   => __( 'Use this photo', 'journeyline' ),
		);
	}

	/**
	 * The fields: more photos and more details.
	 *
	 * @param string $base   Field name, such as jrnl_extras[2] or jrnl (for jrnl_photos and jrnl_more).
	 * @param array  $photos Image IDs.
	 * @param string $text   Details.
	 * @param bool   $nested Whether $base is a row of a list (fields inside it) or a prefix.
	 * @return string
	 */
	public static function fields( $base, $photos, $text, $nested = true ) {
		$photos_name = $nested ? $base . '[photos]' : $base . '_photos';
		$sent_name   = $nested ? $base . '[photos_sent]' : $base . '_photos_sent';
		$more_name   = $nested ? $base . '[more]' : $base . '_more';
		$o           = '<div class="jl-more-fields jl-wide">';
		$o          .= '<label>' . esc_html__( 'More details (optional)', 'journeyline' ) . '<textarea name="' . esc_attr( $more_name ) . '" rows="4" maxlength="' . self::MAX_TEXT . '">' . esc_textarea( $text ) . '</textarea></label>';
		$o          .= '<p class="description">' . esc_html__( 'What guests would like to know before choosing it: what is included, how long it takes, what to bring. Shown when they open "More about it".', 'journeyline' ) . '</p>';
		/* translators: %d: most photos */
		$o .= '<div class="jl-more-photos"><p class="jl-more-photos-label">' . esc_html( sprintf( __( 'More photos (optional, up to %d)', 'journeyline' ), self::MAX_PHOTOS ) ) . '</p>';
		$o .= '<input type="hidden" class="jl-mp-sent" name="' . esc_attr( $sent_name ) . '" value="1"><ul class="jl-mp-list">';
		foreach ( self::clean( $photos ) as $id ) {
			$o .= '<li class="jl-mp"><input type="hidden" name="' . esc_attr( $photos_name ) . '[]" value="' . esc_attr( (string) $id ) . '">' . wp_get_attachment_image( $id, 'thumbnail' ) . '<button type="button" class="button-link jl-mp-remove" aria-label="' . esc_attr__( 'Remove this photo', 'journeyline' ) . '">×</button></li>';
		}
		$o .= '</ul><button type="button" class="button jl-mp-add">' . esc_html__( 'Add photos', 'journeyline' ) . '</button></div></div>';
		return $o;
	}

	/**
	 * Image IDs, each once, at most 12.
	 *
	 * @param mixed $raw Sent or saved.
	 * @return int[]
	 */
	public static function clean( $raw ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $raw ) ) ) );
		$ids = array_values( array_filter( $ids, 'wp_attachment_is_image' ) );
		return array_slice( $ids, 0, self::MAX_PHOTOS );
	}

	/**
	 * The details, cleaned: plain text with paragraphs.
	 *
	 * @param mixed $raw Sent.
	 * @return string
	 */
	public static function clean_text( $raw ) {
		return trim( mb_substr( sanitize_textarea_field( is_scalar( $raw ) ? (string) $raw : '' ), 0, self::MAX_TEXT ) );
	}

	/**
	 * Read them from a list row that was sent: photos (when the picker was there) and details.
	 *
	 * @param array $row  Sent row.
	 * @param array $keep The saved row, kept when the picker wasn't sent.
	 * @return array photos, more (only those with something in them).
	 */
	public static function from_row( $row, $keep = array() ) {
		$out    = array();
		$photos = isset( $row['photos_sent'] ) ? self::clean( $row['photos'] ?? array() ) : self::clean( $keep['photos'] ?? array() );
		if ( $photos ) {
			$out['photos'] = $photos;
		}
		$more = isset( $row['more'] ) ? self::clean_text( $row['more'] ) : (string) ( $keep['more'] ?? '' );
		if ( '' !== $more ) {
			$out['more'] = $more;
		}
		return $out;
	}

	/**
	 * Save them on a post (experience or place), from jrnl_photos and jrnl_more.
	 *
	 * @param int $id Post.
	 */
	public static function save_post( $id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the caller checked its nonce.
		if ( isset( $_POST['jrnl_photos_sent'] ) ) {
			$photos = self::clean( isset( $_POST['jrnl_photos'] ) ? wp_unslash( (array) $_POST['jrnl_photos'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to IDs.
			if ( $photos ) {
				update_post_meta( $id, 'jrnl_photos', $photos );
			} else {
				delete_post_meta( $id, 'jrnl_photos' );
			}
		}
		if ( isset( $_POST['jrnl_more'] ) ) {
			$more = self::clean_text( wp_unslash( $_POST['jrnl_more'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in clean_text().
			if ( '' !== $more ) {
				update_post_meta( $id, 'jrnl_more', $more );
			} else {
				delete_post_meta( $id, 'jrnl_more' );
			}
		}
		// phpcs:enable
	}

	/**
	 * What guests see: "More about {name}", opening to the details and the photos.
	 *
	 * @param string $name   What it is.
	 * @param string $text   Details.
	 * @param int[]  $photos Image IDs.
	 * @return string
	 */
	public static function html( $name, $text, $photos ) {
		$photos = self::clean( $photos );
		$text   = trim( (string) $text );
		if ( '' === $text && ! $photos ) {
			return '';
		}
		/* translators: %s: extra, experience, hotel or restaurant */
		$o = '<details class="jl-more-about"><summary>' . esc_html( sprintf( __( 'More about %s', 'journeyline' ), $name ) ) . '</summary><div class="jl-more-body">';
		if ( '' !== $text ) {
			$o .= wp_kses_post( wpautop( esc_html( $text ) ) );
		}
		if ( $photos ) {
			// The trip gallery's viewer opens each photo full screen (front.js); without it a photo opens on its own.
			wp_enqueue_style( 'journeyline' );
			wp_enqueue_script( 'journeyline' );
			$o .= '<ul class="jl-more-photos-view" data-jl-gallery>';
			foreach ( $photos as $id ) {
				$big = wp_get_attachment_image_url( $id, 'large' );
				$cap = (string) wp_get_attachment_caption( $id );
				$o  .= '<li><a class="jl-photo-link" href="' . esc_url( (string) $big ) . '"' . ( '' !== $cap ? ' data-caption="' . esc_attr( $cap ) . '"' : '' ) . '>' . wp_get_attachment_image( $id, 'medium_large', false, array( 'loading' => 'lazy', 'sizes' => '(min-width: 700px) 320px, 90vw' ) ) . '</a></li>';
			}
			$o .= '</ul>';
		}
		return $o . '</div></details>';
	}
}
