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
	 * The Licences tab: every add-on's licence (Account) screen in one place.
	 */
	const LICENCES = 'journeyline-licences';

	/**
	 * Add-ons' licence screens found in the menu: page => add-on name.
	 *
	 * @var array
	 */
	private static $accounts = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'licences_page' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'arrange' ), 999 );
		add_action( 'admin_menu', array( __CLASS__, 'accounts' ), PHP_INT_MAX ); // After the licence library adds its Account items.
		add_filter( 'submenu_file', array( __CLASS__, 'current' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'style' ) );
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
			'trips'    => array( __( 'Trips', 'journeyline' ), array( 'edit.php?post_type=' . $t, 'edit.php?post_type=jrnl_departure', 'edit-tags.php?taxonomy=jrnl_destination&amp;post_type=' . $t, 'edit-tags.php?taxonomy=jrnl_style&amp;post_type=' . $t, 'edit.php?post_type=jrnl_host', 'edit.php?post_type=jrnl_experience', 'edit.php?post_type=jrnl_place' ) ),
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
			'journeyline-booking-settings' => __( 'Bookings', 'journeyline' ),
			// The Bookings add-on's screen: its extras from 0.6.0, all of bookings before that.
			'journeyline-bookings'    => ( defined( 'Journeyline\\Bookings\\VERSION' ) && version_compare( (string) constant( 'Journeyline\\Bookings\\VERSION' ), '0.6.0', '>=' ) ) ? __( 'Booking extras', 'journeyline' ) : __( 'Bookings', 'journeyline' ),
			'journeyline-proposals'   => __( 'Proposals', 'journeyline' ),
			'journeyline-automations' => __( 'Automations', 'journeyline' ),
			'journeyline-designer'    => __( 'Trip Designer', 'journeyline' ),
			'journeyline-import'      => __( 'Import', 'journeyline' ),
			self::LICENCES            => __( 'Licences', 'journeyline' ),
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
			Add_Enquiry::PAGE                                => 'edit.php?post_type=' . Enquiries::TYPE,
			Price_Sheet::PAGE                                => 'edit.php?post_type=' . Content_Types::DEPARTURE,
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
		if ( isset( $items[ Overview::PAGE ] ) ) {
			$out[]                    = $items[ Overview::PAGE ]; // First, so clicking Journeyline opens it.
			$used[ Overview::PAGE ] = true;
		}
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
	 * The Licences screen, registered under the menu (shown as a tab).
	 */
	public static function licences_page() {
		add_submenu_page( self::parent(), __( 'Licences', 'journeyline' ), __( 'Licences', 'journeyline' ), 'manage_options', self::LICENCES, array( __CLASS__, 'licences' ) );
	}

	/**
	 * The add-ons' Account items (one per add-on, from the licence library): out of the menu, listed
	 * on the Licences tab instead.
	 */
	public static function accounts() {
		global $submenu;
		$parent = self::parent();
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		$names = array();
		foreach ( $submenu[ $parent ] as $item ) {
			$names[ (string) $item[2] ] = trim( wp_strip_all_tags( (string) $item[0] ) );
		}
		$known = array(
			'journeyline-costing'     => 'Journeyline Costing',
			'journeyline-bookings'    => 'Journeyline Bookings',
			'journeyline-proposals'   => 'Journeyline Proposals',
			'journeyline-automations' => 'Journeyline Automations',
			'journeyline-hub'         => 'Journeyline Traveller Hub',
			'journeyline-designer'    => 'Journeyline Trip Designer',
			'journeyline-reviews'     => 'Journeyline Reviews',
			'journeyline-connect'     => 'Journeyline Connect',
		);
		foreach ( $submenu[ $parent ] as $k => $item ) {
			$slug = (string) $item[2];
			if ( ! preg_match( '/^(journeyline[a-z0-9-]*)-account$/', $slug, $m ) ) {
				continue;
			}
			self::$accounts[ $slug ]  = $known[ $m[1] ] ?? ( $names[ $m[1] ] ?? $m[1] );
			$submenu[ $parent ][ $k ][4] = trim( ( $item[4] ?? '' ) . ' jl-menu-hidden' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This plugin's own menu.
		}
		if ( ! self::$accounts ) {
			foreach ( $submenu[ $parent ] as $k => $item ) {
				if ( self::LICENCES === $item[2] ) {
					unset( $submenu[ $parent ][ $k ] ); // Nothing to manage: no tab, no screen in the menu.
				}
			}
		}
	}

	/**
	 * The Licences tab: one row per add-on, with a link to its licence screen.
	 */
	public static function licences() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Licences', 'journeyline' ) . '</h1>';
		if ( ! self::$accounts ) {
			echo '<p>' . esc_html__( 'No add-ons with a licence are switched on.', 'journeyline' ) . '</p></div>';
			return;
		}
		echo '<p class="description" style="max-width:52rem">' . esc_html__( 'Each paid add-on has its own licence screen, where you can see your plan, change the key or download invoices. A Journeyline Pro key entered in one add-on switches on the others.', 'journeyline' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:40rem;margin-top:16px"><tbody>';
		foreach ( self::$accounts as $slug => $name ) {
			echo '<tr><th scope="row" style="vertical-align:middle">' . esc_html( $name ) . '</th><td style="text-align:right"><a class="button" href="' . esc_url( add_query_arg( array( 'post_type' => Content_Types::TRIP, 'page' => $slug ), admin_url( 'edit.php' ) ) ) . '">' . esc_html__( 'Manage licence', 'journeyline' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a></td></tr>';
		}
		echo '</tbody></table></div>';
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
		if ( Overview::PAGE === $page ) {
			return Overview::PAGE;
		}
		$tabs = self::settings_tabs();
		if ( '' !== $page && ( isset( $tabs[ $page ] ) || isset( self::$accounts[ $page ] ) ) ) {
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
		wp_register_style( 'journeyline-menu', false, array(), VERSION );
		wp_enqueue_style( 'journeyline-menu' );
		wp_add_inline_style( 'journeyline-menu', '#adminmenu li.jl-menu-hidden{display:none}#adminmenu li.jl-menu-group{pointer-events:none}#adminmenu li.jl-menu-group > a,#adminmenu li.jl-menu-group > span{display:block;padding:10px 12px 2px;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#a7aaad;cursor:default}#adminmenu li.jl-menu-group:first-child > a,#adminmenu li.jl-menu-group:first-child > span{padding-top:4px}#adminmenu .wp-submenu li.jl-menu-settings{margin-top:8px;border-top:1px solid rgba(240,246,252,.1);padding-top:4px}.folded #adminmenu li.jl-menu-group{display:none}.jl-settings-tabs{margin:12px 20px 0 2px}.jl-settings-tabs + .wrap{margin-top:0}' );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ( false !== strpos( (string) $screen->id, 'jrnl_' ) || false !== strpos( (string) $screen->id, 'journeyline' ) ) ) {
			// Dropdowns on Journeyline's screens: the arrow sits inside the field, clear of its border.
			wp_add_inline_style( 'journeyline-menu', '#wpbody-content select:not([multiple]){padding-right:32px;background-position:right 10px top 55%}' );
		}
		// The labels as plain text, so they are not links in the keyboard order.
		wp_register_script( 'journeyline-menu', false, array(), VERSION, true );
		wp_enqueue_script( 'journeyline-menu' );
		wp_add_inline_script( 'journeyline-menu', 'document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#adminmenu li.jl-menu-group > a").forEach(function(a){var s=document.createElement("span");s.textContent=a.textContent;a.replaceWith(s);});});' );
	}

	/**
	 * The tabs along the top of every Settings screen.
	 */
	public static function tabs() {
		$page = self::page();
		$tabs = self::settings_tabs();
		if ( isset( self::$accounts[ $page ] ) ) {
			$page = self::LICENCES;
		}
		if ( '' === $page || ! isset( $tabs[ $page ] ) ) {
			return;
		}
		if ( ! self::$accounts ) {
			unset( $tabs[ self::LICENCES ] );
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
