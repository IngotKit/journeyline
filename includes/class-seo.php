<?php
/**
 * Search engines and sharing: who the business is (Organisation data), where each page sits
 * (breadcrumbs), and a description and share card for Journeyline's own pages.
 *
 * The description and share cards are added only when no SEO plugin is active, so they never
 * double up with Yoast SEO, Rank Math and the like. With one of those active, Journeyline only
 * offers the trip summary as the description when the SEO plugin has none.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Seo.
 */
final class Seo {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 5 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'fill_description' ) );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'fill_description' ) );
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'fill_description' ) );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
	}

	/**
	 * AI crawlers by what they are for. Training: collecting pages to train AI models. Answers:
	 * reading pages to answer someone's question, or to index them for AI search.
	 *
	 * @return array{training: string[], answers: string[]}
	 */
	public static function ai_crawlers() {
		/**
		 * The AI crawlers robots.txt names, by kind.
		 *
		 * @param array $bots Keys training and answers, each a list of user agents.
		 */
		return (array) apply_filters(
			'journeyline_ai_crawlers',
			array(
				'training' => array( 'GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Meta-ExternalAgent', 'Bytespider', 'cohere-training-data-crawler', 'Amazonbot' ),
				'answers'  => array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Meta-ExternalFetcher', 'DuckAssistBot', 'MistralAI-User' ),
			)
		);
	}

	/**
	 * Add the AI crawler choice to WordPress's robots.txt. A robots.txt file uploaded to the
	 * site's folder replaces WordPress's, and then this has no effect.
	 *
	 * @param string $output Robots.txt so far.
	 * @param bool   $public Whether search engines may index the site.
	 * @return string
	 */
	public static function robots( $output, $public ) {
		$choice = (string) Settings::get( 'ai_crawlers' );
		if ( 'allow' === $choice ) {
			return $output;
		}
		$bots = self::ai_crawlers();
		$list = 'all' === $choice ? array_merge( (array) $bots['training'], (array) $bots['answers'] ) : (array) $bots['training'];
		$out  = "\n# Journeyline: AI crawlers (Trips, Settings)\n";
		foreach ( $list as $bot ) {
			$out .= 'User-agent: ' . sanitize_text_field( (string) $bot ) . "\nDisallow: /\n\n";
		}
		return rtrim( $output ) . "\n" . $out;
	}

	/**
	 * Whether an SEO plugin is active that prints its own descriptions, share cards and
	 * Organisation data.
	 *
	 * @return bool
	 */
	public static function other_plugin() {
		$active = defined( 'WPSEO_VERSION' ) || Seo_Plugins::rank_math() || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SLIM_SEO_VER' ) || defined( 'SQ_VERSION' );
		/**
		 * Whether another plugin looks after descriptions and share cards. Return true to stop
		 * Journeyline adding its own, or false to add them anyway.
		 *
		 * @param bool $active Whether a known SEO plugin is active.
		 */
		return (bool) apply_filters( 'journeyline_other_seo_plugin', $active );
	}

	/**
	 * Plain text from a title: no tags, no HTML entities.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Is this one of Journeyline's own pages?
	 *
	 * @return bool
	 */
	public static function ours() {
		return is_singular( array( Content_Types::TRIP, Hosts::TYPE ) ) || is_post_type_archive( Content_Types::TRIP ) || is_tax( array( Content_Types::DESTINATION, Content_Types::STYLE ) );
	}

	/**
	 * The business, as schema.org data.
	 *
	 * @return array
	 */
	public static function organisation() {
		$s    = Settings::get();
		$data = array(
			'@type' => 'TravelAgency',
			'@id'   => home_url( '/#organization' ),
			'name'  => '' !== (string) $s['company_name'] ? (string) $s['company_name'] : self::plain( get_bloginfo( 'name' ) ),
			'url'   => home_url( '/' ),
		);
		$logo = (int) get_option( 'site_logo' ) ?: (int) get_theme_mod( 'custom_logo' ) ?: (int) get_option( 'site_icon' );
		$src  = $logo ? wp_get_attachment_image_url( $logo, 'full' ) : '';
		if ( $src ) {
			$data['logo'] = $src;
		}
		if ( '' !== (string) $s['company_phone'] ) {
			$data['telephone'] = (string) $s['company_phone'];
		}
		if ( '' !== (string) $s['company_email'] ) {
			$data['email'] = (string) $s['company_email'];
		}
		if ( '' !== trim( (string) $s['company_address'] ) ) {
			$data['address'] = array( '@type' => 'PostalAddress', 'streetAddress' => preg_replace( '/\s*\R\s*/', ', ', trim( (string) $s['company_address'] ) ) );
		}
		$profiles = array_values( array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', (string) $s['company_profiles'] ) ) ) );
		if ( $profiles ) {
			$data['sameAs'] = $profiles;
		}
		/**
		 * Change the business data printed for search engines.
		 *
		 * @param array $data schema.org TravelAgency.
		 */
		return (array) apply_filters( 'journeyline_organisation_schema', $data );
	}

	/**
	 * Where the current page sits: [ [name, url], ... ], from the home page to this page.
	 * Empty on pages that are not Journeyline's.
	 *
	 * @return array
	 */
	public static function trail() {
		if ( ! self::ours() ) {
			return array();
		}
		$trail   = array( array( __( 'Home', 'journeyline' ), home_url( '/' ) ) );
		$archive = get_post_type_archive_link( Content_Types::TRIP );
		$terms   = static function ( $term ) use ( &$trail ) {
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $up ) {
				$t = get_term( $up, $term->taxonomy );
				if ( $t && ! is_wp_error( $t ) ) {
					$trail[] = array( self::plain( $t->name ), get_term_link( $t ) );
				}
			}
		};
		if ( is_singular( Content_Types::TRIP ) ) {
			$id = get_queried_object_id();
			if ( $archive ) {
				$trail[] = array( (string) Settings::get( 'trips_label' ), $archive );
			}
			$places = Access::locked( $id ) ? array() : get_the_terms( $id, Content_Types::DESTINATION );
			if ( $places && ! is_wp_error( $places ) ) {
				// The deepest place, so "Pakistan, then Hunza" rather than just "Pakistan".
				usort( $places, static fn( $a, $b ) => count( get_ancestors( $b->term_id, $b->taxonomy, 'taxonomy' ) ) <=> count( get_ancestors( $a->term_id, $a->taxonomy, 'taxonomy' ) ) );
				$terms( $places[0] );
				$trail[] = array( self::plain( $places[0]->name ), get_term_link( $places[0] ) );
			}
			$trail[] = array( self::plain( get_the_title( $id ) ), get_permalink( $id ) );
		} elseif ( is_singular( Hosts::TYPE ) ) {
			$trail[] = array( self::plain( get_the_title() ), get_permalink() );
		} elseif ( is_post_type_archive( Content_Types::TRIP ) ) {
			$trail[] = array( (string) Settings::get( 'trips_label' ), (string) $archive );
		} else {
			$term = get_queried_object();
			if ( $archive ) {
				$trail[] = array( (string) Settings::get( 'trips_label' ), $archive );
			}
			$terms( $term );
			$trail[] = array( self::plain( $term->name ), get_term_link( $term ) );
		}
		/**
		 * Change the breadcrumbs: [ [name, url], ... ] from the home page to this page.
		 *
		 * @param array $trail Breadcrumbs.
		 */
		return (array) apply_filters( 'journeyline_breadcrumbs', array_values( array_filter( $trail, static fn( $t ) => is_string( $t[1] ) && '' !== $t[1] ) ) );
	}

	/**
	 * A short description of the current page, in plain text.
	 *
	 * @return string
	 */
	public static function description() {
		$text = '';
		if ( is_singular() && Access::locked( get_queried_object_id() ) ) {
			return ''; // Nothing about a page that still needs its password.
		}
		if ( is_singular( Content_Types::TRIP ) ) {
			$id   = get_queried_object_id();
			$text = (string) ( get_post_meta( $id, 'jrnl_summary', true ) ?: get_post_meta( $id, 'jrnl_hook', true ) ?: get_the_excerpt( $id ) );
		} elseif ( is_singular( Hosts::TYPE ) ) {
			$text = get_the_excerpt( get_queried_object_id() );
		} elseif ( is_tax( array( Content_Types::DESTINATION, Content_Types::STYLE ) ) ) {
			$text = term_description() ?: (string) get_term_meta( get_queried_object_id(), Term_Pages::INTRO, true );
		} elseif ( is_post_type_archive( Content_Types::TRIP ) ) {
			$text = get_bloginfo( 'description' );
		}
		$text = trim( preg_replace( '/\s+/', ' ', self::plain( $text ) ) );
		return mb_strlen( $text ) > 160 ? rtrim( mb_substr( $text, 0, 157 ), " ,.;:" ) . '…' : $text;
	}

	/**
	 * The share image for the current page: [url, width, height, alt], or empty.
	 *
	 * @return array
	 */
	private static function image() {
		$img = 0;
		if ( is_singular() && Access::locked( get_queried_object_id() ) ) {
			return array();
		}
		if ( is_singular() ) {
			$img = (int) get_post_thumbnail_id( get_queried_object_id() );
		} elseif ( is_tax() ) {
			$img = Term_Images::get( get_queried_object_id() );
		}
		$src = $img ? wp_get_attachment_image_src( $img, 'large' ) : false;
		return $src ? array( $src[0], (int) $src[1], (int) $src[2], (string) get_post_meta( $img, '_wp_attachment_image_alt', true ) ) : array();
	}

	/**
	 * Organisation data on the home page; breadcrumbs, description and share cards on
	 * Journeyline's pages.
	 */
	public static function head() {
		$other = self::other_plugin();
		$graph = array();
		if ( is_front_page() && ! $other ) {
			$graph[] = self::organisation();
		}
		$trail = self::trail();
		if ( count( $trail ) > 1 && ! $other ) {
			$items = array();
			foreach ( $trail as $i => $t ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $t[0], 'item' => $t[1] );
			}
			$graph[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $items );
		}
		if ( $graph ) {
			// JSON_HEX_TAG and JSON_HEX_AMP keep "<", ">" and "&" out of the markup, so nothing can close the script tag.
			wp_print_inline_script_tag( (string) wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), array( 'type' => 'application/ld+json' ) );
		}
		if ( $other || ! self::ours() || ! Settings::get( 'share_tags' ) ) {
			return;
		}
		$desc  = self::description();
		$title = wp_get_document_title();
		$url   = is_singular() ? get_permalink() : ( is_tax() ? get_term_link( get_queried_object() ) : get_post_type_archive_link( Content_Types::TRIP ) );
		$tags  = array(
			array( 'name', 'description', $desc ),
			array( 'property', 'og:type', is_singular() ? 'article' : 'website' ),
			array( 'property', 'og:site_name', self::plain( get_bloginfo( 'name' ) ) ),
			array( 'property', 'og:title', self::plain( $title ) ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', is_string( $url ) ? $url : '' ),
			array( 'property', 'og:locale', str_replace( '-', '_', get_bloginfo( 'language' ) ) ),
		);
		$img = self::image();
		if ( $img ) {
			$tags[] = array( 'property', 'og:image', $img[0] );
			$tags[] = array( 'property', 'og:image:width', (string) $img[1] );
			$tags[] = array( 'property', 'og:image:height', (string) $img[2] );
			$tags[] = array( 'property', 'og:image:alt', $img[3] );
		}
		$tags[] = array( 'name', 'twitter:card', $img ? 'summary_large_image' : 'summary' );
		/**
		 * Change the description and share card tags: each [attribute, name, content].
		 *
		 * @param array $tags Tags.
		 */
		foreach ( (array) apply_filters( 'journeyline_share_tags', $tags ) as $t ) {
			if ( '' !== (string) $t[2] ) {
				printf( '<meta %1$s="%2$s" content="%3$s">' . "\n", esc_attr( $t[0] ), esc_attr( $t[1] ), esc_attr( $t[2] ) );
			}
		}
	}

	/**
	 * With an SEO plugin active: offer the trip summary when it has no description of its own.
	 *
	 * @param string $desc The SEO plugin's description.
	 * @return string
	 */
	public static function fill_description( $desc ) {
		if ( '' === trim( (string) $desc ) && is_singular( array( Content_Types::TRIP, Hosts::TYPE ) ) ) {
			return self::description();
		}
		return $desc;
	}
}
