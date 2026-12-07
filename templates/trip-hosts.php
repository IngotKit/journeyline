<?php
/**
 * "Your hosts" block: the hosts and guides chosen for the current trip, with photo, role,
 * languages and a short line, each linking to their own page.
 * Variables: $attrs, $trip, $wrapper. Copy to yourtheme/journeyline/trip-hosts.php to change it.
 *
 * @package Journeyline
 */

use Journeyline\Hosts;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside Blocks::render(), so these variables are local to that function.

$ids = $trip ? Hosts::for_trip( $trip ) : array();
if ( ! $ids ) {
	return;
}
echo wp_kses( '<ul ' . $wrapper . ' role="list">', \Journeyline\Blocks::allowed_html() );
foreach ( $ids as $id ) {
	$role  = (string) get_post_meta( $id, 'jrnl_role', true );
	$langs = (string) get_post_meta( $id, 'jrnl_languages', true );
	$line  = has_excerpt( $id ) ? get_the_excerpt( $id ) : wp_trim_words( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ), 30 );
	echo '<li class="jl-host">';
	if ( has_post_thumbnail( $id ) ) {
		echo wp_kses( get_the_post_thumbnail( $id, 'medium', array( 'class' => 'jl-host-photo', 'loading' => 'lazy' ) ), \Journeyline\Blocks::allowed_html() );
	} else {
		// No photo yet: their initials, so the list still lines up.
		$words    = preg_split( '/\s+/u', trim( (string) get_the_title( $id ) ) );
		$initials = mb_substr( (string) $words[0], 0, 1 ) . ( count( $words ) > 1 ? mb_substr( (string) end( $words ), 0, 1 ) : '' );
		echo '<span class="jl-host-photo jl-host-initials" aria-hidden="true">' . esc_html( $initials ) . '</span>';
	}
	echo '<div class="jl-host-body"><h3 class="jl-host-name"><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
	if ( $role ) {
		echo '<p class="jl-host-role">' . esc_html( $role ) . '</p>';
	}
	if ( $line ) {
		echo '<p class="jl-host-line">' . esc_html( $line ) . '</p>';
	}
	if ( $langs ) {
		/* translators: %s: languages */
		echo '<p class="jl-host-langs">' . esc_html( sprintf( __( 'Speaks %s', 'journeyline' ), $langs ) ) . '</p>';
	}
	echo '</div></li>';
}
echo '</ul>';
