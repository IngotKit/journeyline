<?php
/**
 * Destination and trip style pages: an introduction, when to go and questions for each one,
 * entered on its edit screen and shown by the Destination guide block.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Guide content for destinations and trip styles.
 */
final class Term_Pages {

	const INTRO  = 'jrnl_intro';
	const MONTHS = 'jrnl_best_months';
	const WHEN   = 'jrnl_when';
	const FAQS   = 'jrnl_faqs';

	/**
	 * Whether the guide has been shown on this page already.
	 *
	 * @var bool
	 */
	private static $shown = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		foreach ( self::taxonomies() as $tax ) {
			add_action( $tax . '_edit_form_fields', array( __CLASS__, 'fields' ), 20 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'save' ) );
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'render_block_core/term-description', array( __CLASS__, 'after_description' ) );
		add_filter( 'get_the_archive_description', array( __CLASS__, 'after_description' ) );
	}

	/**
	 * The taxonomies with guides.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		return array( Content_Types::DESTINATION, Content_Types::STYLE );
	}

	/**
	 * Term meta, also readable through the REST API.
	 */
	public static function register() {
		foreach ( self::taxonomies() as $tax ) {
			register_term_meta( $tax, self::INTRO, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'wp_kses_post' ) );
			register_term_meta( $tax, self::WHEN, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_textarea_field' ) );
		}
	}

	/**
	 * The guide for a term: intro (HTML), months (1 to 12), when (text) and faqs (q, a).
	 *
	 * @param int $term Term ID.
	 * @return array
	 */
	public static function get( $term ) {
		$faqs = array_values(
			array_filter(
				(array) get_term_meta( $term, self::FAQS, true ),
				static fn( $q ) => is_array( $q ) && '' !== (string) ( $q['q'] ?? '' ) && '' !== (string) ( $q['a'] ?? '' )
			)
		);
		$data = array(
			'intro'  => (string) get_term_meta( $term, self::INTRO, true ),
			'months' => array_values( array_filter( array_map( 'absint', (array) get_term_meta( $term, self::MONTHS, true ) ), static fn( $m ) => $m >= 1 && $m <= 12 ) ),
			'when'   => (string) get_term_meta( $term, self::WHEN, true ),
			'faqs'   => $faqs,
		);
		/**
		 * The guide content for a destination or trip style.
		 *
		 * @param array $data Intro, months, when and faqs.
		 * @param int   $term Term ID.
		 */
		return (array) apply_filters( 'journeyline_term_guide', $data, $term );
	}

	/**
	 * Whether a term has any guide content.
	 *
	 * @param int $term Term ID.
	 * @return bool
	 */
	public static function has( $term ) {
		$g = self::get( $term );
		return '' !== trim( wp_strip_all_tags( (string) $g['intro'] ) ) || $g['months'] || '' !== trim( (string) $g['when'] ) || $g['faqs'];
	}

	/**
	 * Admin script and styles for the questions list.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( 'term.php' !== $hook || ! $screen || ! in_array( $screen->taxonomy, self::taxonomies(), true ) ) {
			return;
		}
		wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION );
		wp_enqueue_script( 'journeyline-admin', URL . 'assets/admin.js', array(), VERSION, true );
	}

	/**
	 * Fields on the edit screen.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function fields( $term ) {
		$g = self::get( $term->term_id );
		global $wp_locale;
		wp_nonce_field( 'journeyline_term_guide', 'journeyline_term_guide_nonce' );

		echo '<tr class="form-field"><th scope="row"><label for="jrnl_intro">' . esc_html__( 'Introduction', 'journeyline' ) . '</label></th><td>';
		wp_editor(
			(string) $g['intro'],
			'jrnl_intro',
			array(
				'textarea_name' => 'jrnl_intro',
				'textarea_rows' => 8,
				'media_buttons' => false,
				'teeny'         => true,
			)
		);
		echo '<p class="description">' . esc_html__( 'A few paragraphs for the top of its page: what it is like, what travellers come for. The Description field above stays the short summary for search engines and cards.', 'journeyline' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Good months to go', 'journeyline' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Good months to go', 'journeyline' ) . '</legend>';
		for ( $m = 1; $m <= 12; $m++ ) {
			echo '<label style="display:inline-block;min-width:8em;margin:0 0 .4em"><input type="checkbox" name="jrnl_best_months[]" value="' . esc_attr( (string) $m ) . '"' . checked( in_array( $m, $g['months'], true ), true, false ) . '> ' . esc_html( $wp_locale->get_month( $m ) ) . '</label> ';
		}
		echo '<p class="description">' . esc_html__( 'Shown as a year at a glance. Leave them all unticked to hide it.', 'journeyline' ) . '</p></fieldset></td></tr>';

		echo '<tr class="form-field"><th scope="row"><label for="jrnl_when">' . esc_html__( 'When to go', 'journeyline' ) . '</label></th><td><textarea id="jrnl_when" name="jrnl_when" rows="4">' . esc_textarea( (string) $g['when'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Seasons, weather, festivals and busy times, in a few sentences.', 'journeyline' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Questions travellers ask', 'journeyline' ) . '</th><td><div class="jl-admin"><fieldset class="jl-list jl-indexed" data-name="jrnl_faqs"><legend class="screen-reader-text">' . esc_html__( 'Questions travellers ask', 'journeyline' ) . '</legend><ol class="jl-rows">';
		foreach ( $g['faqs'] as $i => $q ) {
			self::faq_row( (int) $i, (array) $q );
		}
		echo '</ol><template>';
		self::faq_row( '__i__', array() );
		echo '</template><button type="button" class="button jl-add">' . esc_html__( 'Add a question', 'journeyline' ) . '</button></fieldset></div>';
		echo '<p class="description">' . esc_html__( 'Shown on its page, each opening to its answer.', 'journeyline' ) . '</p></td></tr>';
	}

	/**
	 * One question and its answer.
	 *
	 * @param int|string $i Index (or a placeholder in the template).
	 * @param array      $q Question.
	 */
	private static function faq_row( $i, $q ) {
		$n = 'jrnl_faqs[' . $i . ']';
		echo '<li class="jl-row jl-day"><div class="jl-day-fields">';
		printf( '<label class="jl-wide">%1$s<input type="text" name="%2$s[q]" value="%3$s"></label>', esc_html__( 'Question', 'journeyline' ), esc_attr( $n ), esc_attr( (string) ( $q['q'] ?? '' ) ) );
		printf( '<label class="jl-wide">%1$s<textarea name="%2$s[a]" rows="3">%3$s</textarea></label>', esc_html__( 'Answer', 'journeyline' ), esc_attr( $n ), esc_textarea( (string) ( $q['a'] ?? '' ) ) );
		echo '</div>';
		Trip_Editor::row_tools();
		echo '</li>';
	}

	/**
	 * Save the fields.
	 *
	 * @param int $term_id Term.
	 */
	public static function save( $term_id ) {
		if ( ! isset( $_POST['journeyline_term_guide_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['journeyline_term_guide_nonce'] ) ), 'journeyline_term_guide' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$intro = isset( $_POST['jrnl_intro'] ) ? trim( wp_kses_post( wp_unslash( $_POST['jrnl_intro'] ) ) ) : '';
		$when  = isset( $_POST['jrnl_when'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['jrnl_when'] ) ) ) : '';
		$months = isset( $_POST['jrnl_best_months'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['jrnl_best_months'] ) ), static fn( $m ) => $m >= 1 && $m <= 12 ) ) ) : array();
		sort( $months );
		$faqs = array();
		if ( isset( $_POST['jrnl_faqs'] ) && is_array( $_POST['jrnl_faqs'] ) ) {
			foreach ( wp_unslash( $_POST['jrnl_faqs'] ) as $k => $q ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part sanitised below.
				if ( '__i__' === $k || ! is_array( $q ) ) {
					continue;
				}
				$row = array(
					'q' => sanitize_text_field( (string) ( $q['q'] ?? '' ) ),
					'a' => sanitize_textarea_field( (string) ( $q['a'] ?? '' ) ),
				);
				if ( '' !== $row['q'] && '' !== $row['a'] ) {
					$faqs[] = $row;
				}
			}
		}
		foreach ( array( self::INTRO => $intro, self::WHEN => $when, self::MONTHS => $months, self::FAQS => $faqs ) as $key => $value ) {
			if ( empty( $value ) ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
	}

	/**
	 * The term whose guide to show: the one named by slug, or the destination or trip style page
	 * being viewed.
	 *
	 * @param string $slug Slug, or empty for the current page.
	 * @return \WP_Term|null
	 */
	public static function term( $slug = '' ) {
		if ( '' !== $slug ) {
			foreach ( self::taxonomies() as $tax ) {
				$t = get_term_by( 'slug', $slug, $tax );
				if ( $t instanceof \WP_Term ) {
					return $t;
				}
			}
			return null;
		}
		$q = get_queried_object();
		return ( $q instanceof \WP_Term && in_array( $q->taxonomy, self::taxonomies(), true ) ) ? $q : null;
	}

	/**
	 * Mark the guide as shown, so it is not added twice on one page.
	 */
	public static function shown() {
		self::$shown = true;
	}

	/**
	 * After the term description on destination and trip style pages, add the guide, unless the
	 * setting is off, the page template places the Destination guide block itself, or it has
	 * been shown already.
	 *
	 * @param string $html Description HTML.
	 * @return string
	 */
	public static function after_description( $html ) {
		if ( self::$shown || is_admin() || ! Settings::get( 'term_guides' ) || ! is_tax( self::taxonomies() ) ) {
			return $html;
		}
		global $_wp_current_template_content;
		if ( is_string( $_wp_current_template_content ) && false !== strpos( $_wp_current_template_content, 'wp:journeyline/term-guide' ) ) {
			return $html;
		}
		$term = self::term();
		if ( ! $term || ! self::has( $term->term_id ) ) {
			return $html;
		}
		wp_enqueue_style( 'journeyline' );
		return $html . Blocks::render( 'term-guide', array(), true );
	}
}
