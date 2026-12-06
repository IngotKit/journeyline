<?php
/**
 * The Journeyline menu, tidied: small group labels (Trips, Sales, Guests, Planning), and one
 * Settings item whose screens are tabs. Add-ons' screens find their place by their address, so
 * nothing changes for them; a screen Journeyline doesn't know goes just above Settings.
 *
 * Every screen stays registered where it was, so old links keep working.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Arranges the admin menu.
 */
final class Menu {

	/**
	 * The screen that opens when someone clicks Settings.
	 */
	const SETTINGS = 'journeyline-settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'arrange' ), 999 );
		add_filter( 'submenu_file', array( __CLASS__, 'current' ), 10, 2 );
		add_action( 'admin_head', array( __CLASS__, 'style' ) );
		add_action( 'all_admin_notices', array( __CLASS__, 'tabs' ), 1 );
	}

	/**
	 * The menu's parent.
	 *
	 * @return string
	 */
	public static function parent() {
		return 'edit.php?post_type=' . Content_Types::TRIP;
	}

	/**
	 * The groups and what goes in each, by menu address.
	 *
	 * @return array key => array( label, addresses )
	 */
	public static function groups() {
		$t      = Content_Types::TRIP;
		$groups = array(
			'trips'    => array( __( 'Trips', 'journeyline' ), array( 'edit.php?post_type=' . $t, 'edit.php?post_type=jrnl_departure', 'edit-tags.php?taxonomy=jrnl_destination&amp;post_type=' . $t, 'edit-tags.php?taxonomy=jrnl_style&amp;post_type=' . $t, 'edit.php?post_type=jrnl_host' ) ),
			'sales'    => array( __( 'Sales', 'journeyline' ), array( 'edit.php?post_type=jrnl_enquiry', 'edit.php?post_type=jrnl_booking', 'edit.php?post_type=jrnl_proposal', 'edit.php?post_type=jrnl_promo', 'edit.php?post_type=jrnl_voucher' ) ),
			'guests'   => array( __( 'Guests', 'journeyline' ), array( 'edit.php?post_type=jrnl_subscriber', 'edit.php?post_type=jrnl_alert', 'edit.php?post_type=jrnl_review', 'edit.php?post_type=jrnl_trip_email' ) ),
			'planning' => array( __( 'Planning', 'journeyline' ), array( 'journeyline-costing', 'edit.php?post_type=jrnl_supplier', 'journeyline-reports' ) ),
		);
		/**
		 * The menu's groups. Each: key => array( label, menu addresses in order ).
		 *
		 * @param array $groups Groups.
		 */
		return (array) apply_filters( 'journeyline_menu_groups', $groups );
	}

	/**
	 * The Settings tabs, by screen (page) name, in order.
	 *
	 * @return array page => label
	 */
	public static function settings_tabs() {
		$tabs = array(
			self::SETTINGS            => __( 'General', 'journeyline' ),
			'journeyline-brand'       => __( 'Brand', 'journeyline' ),
			'journeyline-messaging'   => __( 'Messaging', 'journeyline' ),
			'journeyline-bookings'    => __( 'Bookings', 'journeyline' ),
			'journeyline-proposals'   => __( 'Proposals', 'journeyline' ),
			'journeyline-automations' => __( 'Automations', 'journeyline' ),
			'journeyline-designer'    => __( 'Trip Designer', 'journeyline' ),
			'journeyline-import'      => __( 'Import', 'journeyline' ),
		);
		/**
		 * The tabs on Journeyline, then Settings: screen (page) name => tab label. A screen listed
		 * here leaves the menu and becomes a tab.
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters( 'journeyline_settings_tabs', $tabs );
	}

	/**
	 * Screens reached from a button on another screen, so not in the menu: address => the menu item
	 * that stays highlighted.
	 *
	 * @return array
	 */
	public static function hidden() {
		return array(
			'post-new.php?post_type=' . Content_Types::TRIP => 'edit.php?post_type=' . Content_Types::TRIP,
			'journeyline-add-booking'                        => 'edit.php?post_type=jrnl_booking',
		);
	}

	/**
	 * Reorder the menu: group labels, their items, anything else, then Settings.
	 */
	public static function arrange() {
		global $submenu;
		$parent = self::parent();
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		$items = array();
		foreach ( $submenu[ $parent ] as $item ) {
			$items[ (string) $item[2] ] = $item;
		}
		$tabs   = self::settings_tabs();
		$hidden = self::hidden();
		$out    = array();
		$used   = array();
		foreach ( self::groups() as $key => $g ) {
			$in = array();
			foreach ( (array) $g[1] as $slug ) {
				if ( isset( $items[ $slug ] ) && ! isset( $used[ $slug ] ) ) {
					$in[]          = $items[ $slug ];
					$used[ $slug ] = true;
				}
			}
			if ( $in ) {
				// A label, not a link: styled as a small heading, and made into plain text by style() and a line of script.
				$out[] = array( esc_html( (string) $g[0] ), 'read', 'journeyline-group-' . sanitize_key( $key ), '', 'jl-menu-group' );
				$out   = array_merge( $out, $in );
			}
		}
		$rest = array();
		foreach ( $items as $slug => $item ) {
			if ( isset( $used[ $slug ] ) || isset( $tabs[ $slug ] ) || isset( $hidden[ $slug ] ) ) {
				continue;
			}
			$rest[] = $item;
		}
		if ( $rest ) {
			$out[] = array( esc_html__( 'More', 'journeyline' ), 'read', 'journeyline-group-more', '', 'jl-menu-group' );
			$out   = array_merge( $out, $rest );
		}
		// Settings: the first tab the person can open.
		$first = '';
		foreach ( $tabs as $slug => $label ) {
			if ( isset( $items[ $slug ] ) ) {
				$s     = $items[ $slug ];
				$s[0]  = esc_html__( 'Settings', 'journeyline' );
				$s[4]  = 'jl-menu-settings';
				$out[] = $s;
				$first = $slug;
				break;
			}
		}
		// Keep the other screens registered (their addresses still work), out of sight.
		foreach ( $items as $slug => $item ) {
			if ( ( isset( $tabs[ $slug ] ) || isset( $hidden[ $slug ] ) ) && $slug !== $first ) {
				$item[4] = 'jl-menu-hidden';
				$out[]   = $item;
			}
		}
		$submenu[ $parent ] = array_values( $out ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering this plugin's own menu.
	}

	/**
	 * On a tab or a hidden screen, highlight its menu item (Settings, or the list it belongs to).
	 *
	 * @param string|null $file   Highlighted item.
	 * @param string      $parent Parent menu.
	 * @return string|null
	 */
	public static function current( $file, $parent ) {
		if ( self::parent() !== $parent ) {
			return $file;
		}
		$page = self::page();
		$tabs = self::settings_tabs();
		if ( '' !== $page && isset( $tabs[ $page ] ) ) {
			foreach ( $tabs as $slug => $label ) {
				if ( self::can_open( $slug ) ) {
					return $slug;
				}
			}
		}
		$hidden = self::hidden();
		global $pagenow;
		$here = '' !== $page ? $page : $pagenow . ( isset( $_GET['post_type'] ) ? '?post_type=' . sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the highlighted menu item.
		return $hidden[ $here ] ?? $file;
	}

	/**
	 * The screen (page) being shown, if it is one of Journeyline's.
	 *
	 * @return string
	 */
	private static function page() {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen this is.
	}

	/**
	 * Whether a screen is in the menu for this person.
	 *
	 * @param string $slug Page.
	 * @return bool
	 */
	private static function can_open( $slug ) {
		global $submenu;
		foreach ( (array) ( $submenu[ self::parent() ] ?? array() ) as $item ) {
			if ( $item[2] === $slug ) {
				return current_user_can( $item[1] );
			}
		}
		return false;
	}

	/**
	 * Group labels as small headings; hidden screens out of sight.
	 */
	public static function style() {
		echo '<style>#adminmenu li.jl-menu-hidden{display:none}#adminmenu li.jl-menu-group{pointer-events:none}#adminmenu li.jl-menu-group > a,#adminmenu li.jl-menu-group > span{display:block;padding:10px 12px 2px;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#a7aaad;cursor:default}#adminmenu li.jl-menu-group:first-child > a,#adminmenu li.jl-menu-group:first-child > span{padding-top:4px}#adminmenu .wp-submenu li.jl-menu-settings{margin-top:8px;border-top:1px solid rgba(240,246,252,.1);padding-top:4px}.folded #adminmenu li.jl-menu-group{display:none}.jl-settings-tabs{margin:12px 20px 0 2px}.jl-settings-tabs + .wrap{margin-top:0}</style>';
		// The labels as plain text, so they are not links in the keyboard order.
		echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#adminmenu li.jl-menu-group > a").forEach(function(a){var s=document.createElement("span");s.textContent=a.textContent;a.replaceWith(s);});});</script>';
	}

	/**
	 * The tabs along the top of every Settings screen.
	 */
	public static function tabs() {
		$page = self::page();
		$tabs = self::settings_tabs();
		if ( '' === $page || ! isset( $tabs[ $page ] ) ) {
			return;
		}
		echo '<nav class="nav-tab-wrapper jl-settings-tabs" aria-label="' . esc_attr__( 'Journeyline settings', 'journeyline' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			if ( ! self::can_open( $slug ) ) {
				continue;
			}
			$on = $slug === $page;
			echo '<a class="nav-tab' . ( $on ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( array( 'post_type' => Content_Types::TRIP, 'page' => $slug ), admin_url( 'edit.php' ) ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}
}
