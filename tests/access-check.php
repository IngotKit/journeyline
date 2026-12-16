<?php
/**
 * Who can see the team's private records. Run with: studio wp eval-file wp-content/plugins/journeyline/tests/access-check.php
 * Uses pretend users held in memory only: nothing is saved.
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

use Journeyline\Plugin;

/**
 * Act as a pretend user with this role.
 *
 * @param string $role Role name.
 */
function journeyline_access_check_as( $role ) {
	global $current_user;
	$u        = new WP_User( 0 );
	$u->ID    = 999990;
	$u->roles = array( $role );
	$u->caps  = array( $role => true );
	$u->get_role_caps();
	$current_user = $u; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A throwaway test user.
}

// Every private type the core plugin and any active add-on registers.
$private = array();
foreach ( get_post_types( array( 'public' => false ), 'objects' ) as $o ) {
	if ( 0 === strpos( $o->name, 'jrnl_' ) && ! in_array( $o->name, array( 'jrnl_departure', 'jrnl_experience', 'jrnl_trip_email' ), true ) ) { // Departures and experiences are trip content; trip emails need edit_pages.
		$private[] = $o->name;
	}
}
$fail   = 0;
$expect = array(
	'subscriber'    => false,
	'contributor'   => false,
	'author'        => false,
	'editor'        => true,
	Plugin::ROLE    => true,
	'administrator' => true,
);
foreach ( $expect as $role => $allowed ) {
	journeyline_access_check_as( $role );
	$bad = array();
	if ( current_user_can( Plugin::CAP ) !== $allowed ) {
		$bad[] = Plugin::CAP;
	}
	foreach ( $private as $type ) {
		$o = get_post_type_object( $type );
		foreach ( array( 'edit_posts', 'read_private_posts', 'delete_posts' ) as $cap ) {
			if ( current_user_can( $o->cap->$cap ) !== $allowed ) {
				$bad[] = "$type:$cap";
			}
		}
		$one = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
		if ( $one && current_user_can( 'edit_post', $one[0] ) !== $allowed ) {
			$bad[] = "$type #{$one[0]}";
		}
	}
	$fail += $bad ? 1 : 0;
	printf( "%s %-14s %s%s\n", $bad ? 'FAIL' : 'PASS', $role, $allowed ? 'can see private records' : 'kept out of private records', $bad ? ' (wrong: ' . implode( ', ', $bad ) . ')' : '' );
}
printf( "     types checked: %s\n", implode( ' ', $private ) );

// The guest-facing content stays open to writers.
journeyline_access_check_as( 'contributor' );
$trip = get_post_type_object( 'jrnl_trip' );
$ok   = $trip && current_user_can( $trip->cap->edit_posts );
$fail += $ok ? 0 : 1;
printf( "%s contributor     can still write trips\n", $ok ? 'PASS' : 'FAIL' );

wp_set_current_user( 0 );
echo $fail ? "\n$fail check(s) failed\n" : "\nAll checks passed\n";
