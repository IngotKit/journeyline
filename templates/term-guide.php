<?php
/**
 * Destination guide block: a destination's or trip style's introduction, when to go (a year at a
 * glance and a few sentences) and questions. Variables: $attrs, $trip, $wrapper.
 * Copy to yourtheme/journeyline/term-guide.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Blocks;
use Journeyline\Term_Pages;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$term = Term_Pages::term( (string) ( $attrs['term'] ?? '' ) );
if ( ! $term ) {
	return;
}
$g = Term_Pages::get( $term->term_id );
Term_Pages::shown();

$out = '';
if ( ! empty( $attrs['showIntro'] ) && '' !== trim( wp_strip_all_tags( (string) $g['intro'] ) ) ) {
	$out .= '<div class="jl-guide-intro">' . wpautop( wp_kses_post( (string) $g['intro'] ) ) . '</div>';
}

if ( ! empty( $attrs['showWhen'] ) && ( $g['months'] || '' !== trim( (string) $g['when'] ) ) ) {
	global $wp_locale;
	$out .= '<section class="jl-guide-when"><h2>' . esc_html__( 'When to go', 'journeyline' ) . '</h2>';
	if ( $g['months'] ) {
		$out .= '<ol class="jl-months">';
		for ( $m = 1; $m <= 12; $m++ ) {
			$name  = $wp_locale->get_month( $m );
			$good  = in_array( $m, $g['months'], true );
			$out  .= '<li class="jl-month' . ( $good ? ' jl-month-good' : '' ) . '"><abbr title="' . esc_attr( $name ) . '">' . esc_html( $wp_locale->get_month_abbrev( $name ) ) . '</abbr>'
				. ( $good ? '<span class="screen-reader-text"> ' . esc_html__( '(a good time to go)', 'journeyline' ) . '</span>' : '' ) . '</li>';
		}
		$out .= '</ol><p class="jl-months-key"><span class="jl-month-swatch" aria-hidden="true"></span>' . esc_html__( 'Good months to go', 'journeyline' ) . '</p>';
	}
	if ( '' !== trim( (string) $g['when'] ) ) {
		$out .= wpautop( esc_html( (string) $g['when'] ) );
	}
	$out .= '</section>';
}

if ( ! empty( $attrs['showFaqs'] ) && $g['faqs'] ) {
	$out .= '<section class="jl-guide-faqs"><h2>' . esc_html__( 'Questions travellers ask', 'journeyline' ) . '</h2>';
	$one  = ! empty( $attrs['oneOpen'] ) ? ' name="' . esc_attr( wp_unique_id( 'jl-faqs-' ) ) . '"' : ''; // Panels that share a name close each other.
	foreach ( $g['faqs'] as $q ) {
		$out .= '<details class="jl-faq"' . $one . '><summary class="jl-faq-q">' . esc_html( (string) $q['q'] ) . '</summary><div class="jl-faq-a">' . wpautop( esc_html( (string) $q['a'] ) ) . '</div></details>';
	}
	$out .= '</section>';
}

if ( '' === $out ) {
	return;
}
echo wp_kses( '<div ' . $wrapper . '>' . $out . '</div>', Blocks::allowed_html() );
