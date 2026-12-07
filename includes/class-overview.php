<?php
/**
 * Journeyline, then Overview: what opens when someone clicks Journeyline in the menu. The week's
 * figures, what needs attention, the next departures, the latest enquiries and quick links. Add-ons
 * add their own figures and panels (filter journeyline_overview_cards, action journeyline_overview).
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * The Overview screen.
 */
final class Overview {

	const PAGE = 'journeyline-overview';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 5 );
	}

	/**
	 * First item under Journeyline.
	 */
	public static function menu() {
		$hook = add_submenu_page( Menu::parent(), __( 'Overview', 'journeyline' ), __( 'Overview', 'journeyline' ), 'edit_posts', self::PAGE, array( __CLASS__, 'render' ), 0 );
		add_action( 'admin_print_styles-' . $hook, static fn() => wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION ) );
	}

	/**
	 * Address of the Overview.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( array( 'post_type' => Content_Types::TRIP, 'page' => self::PAGE ), admin_url( 'edit.php' ) );
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$f     = Reports::figures();
		$trip  = Content_Types::TRIP;
		$dep   = Content_Types::DEPARTURE;
		$enq   = admin_url( 'edit.php?post_type=' . Enquiries::TYPE );
		$deps  = admin_url( 'edit.php?post_type=' . $dep );
		$trips = (int) ( wp_count_posts( $trip )->publish ?? 0 );
		$user  = wp_get_current_user();

		echo '<div class="wrap jl-ov">';
		echo '<style>.jl-ov h1{margin-bottom:4px}.jl-ov-sub{margin:0 0 20px;color:#50575e}.jl-ov-cards{display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(min(100%,180px),1fr));margin:0 0 24px}.jl-ov-card{display:block;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 16px;text-decoration:none;color:#1d2327}.jl-ov-card:hover,.jl-ov-card:focus{border-color:#2271b1}.jl-ov-card b{display:block;font-size:28px;line-height:1.1;font-weight:600;font-variant-numeric:tabular-nums}.jl-ov-card span{display:block;margin-top:4px;color:#50575e}.jl-ov-card.is-attention{border-color:#d63638;box-shadow:inset 4px 0 0 #d63638}.jl-ov-card.is-attention b{color:#b32d2e}.jl-ov-cols{display:grid;gap:20px;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));align-items:start}.jl-ov-box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:4px 16px 14px}.jl-ov-box h2{font-size:14px;margin:12px 0 10px}.jl-ov-box table{border:0;box-shadow:none}.jl-ov-box td{vertical-align:middle}.jl-ov-box .num{text-align:right;white-space:nowrap}.jl-ov-list{margin:0}.jl-ov-list li{margin:0;padding:8px 0;border-top:1px solid #f0f0f1}.jl-ov-list li:first-child{border-top:0}.jl-ov-list li.is-attention a{color:#b32d2e;font-weight:600}.jl-ov-quick{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 4px}.jl-ov-steps li{margin:0 0 8px}.jl-ov-steps .done{color:#50575e;text-decoration:line-through}.jl-ov-more{margin:10px 0 0}</style>';
		echo '<h1>' . esc_html__( 'Overview', 'journeyline' ) . '</h1>';
		/* translators: %s: first name */
		echo '<p class="jl-ov-sub">' . esc_html( sprintf( __( 'Hello %s. Here is how things stand today.', 'journeyline' ), $user->first_name ? $user->first_name : $user->display_name ) ) . '</p>';

		// Getting started, until the first trip is published.
		if ( 0 === $trips ) {
			$brand = (bool) array_filter( (array) get_option( Brand::OPTION, array() ) );
			$steps = array(
				array( __( 'Choose your word for a trip, your currency and where enquiries go', 'journeyline' ), add_query_arg( array( 'post_type' => $trip, 'page' => Menu::SETTINGS ), admin_url( 'edit.php' ) ), false ),
				array( __( 'Set your logo, colours and fonts', 'journeyline' ), add_query_arg( array( 'post_type' => $trip, 'page' => 'journeyline-brand' ), admin_url( 'edit.php' ) ), $brand ),
				array( __( 'Add your first trip', 'journeyline' ), admin_url( 'post-new.php?post_type=' . $trip ), false ),
				array( __( 'Add its dates and prices', 'journeyline' ), admin_url( 'post-new.php?post_type=' . $dep ), false ),
			);
			echo '<div class="jl-ov-box" style="margin-bottom:24px"><h2>' . esc_html__( 'Getting started', 'journeyline' ) . '</h2><ol class="jl-ov-steps">';
			foreach ( $steps as $s ) {
				echo '<li><a' . ( $s[2] ? ' class="done"' : '' ) . ' href="' . esc_url( $s[1] ) . '">' . esc_html( $s[0] ) . '</a></li>';
			}
			echo '</ol></div>';
		}

		// The figures.
		$risk  = count( $f['risk'] );
		$cards = array(
			array( $f['new'], __( 'New enquiries, last 7 days', 'journeyline' ), $enq, false ),
			array( $f['stale'], __( 'Still new after a day', 'journeyline' ), add_query_arg( 'journeyline_status', 'stale', $enq ), $f['stale'] > 0 ),
			array( $f['due'], __( 'Follow-ups due', 'journeyline' ), add_query_arg( 'journeyline_status', 'due', $enq ), $f['due'] > 0 ),
			array( count( Departures::upcoming() ), __( 'Upcoming departures', 'journeyline' ), $deps, false ),
			array( $risk, __( 'Departures at risk', 'journeyline' ), add_query_arg( 'journeyline_risk', 1, $deps ), $risk > 0 ),
		);
		/**
		 * Figures on the Overview. Each: array( number, label, link, needs attention ).
		 *
		 * @param array $cards Cards.
		 */
		$cards = (array) apply_filters( 'journeyline_overview_cards', $cards );
		echo '<div class="jl-ov-cards">';
		foreach ( $cards as $c ) {
			echo '<a class="jl-ov-card' . ( ! empty( $c[3] ) ? ' is-attention' : '' ) . '" href="' . esc_url( (string) $c[2] ) . '"><b>' . esc_html( number_format_i18n( (float) $c[0] ) ) . '</b><span>' . esc_html( (string) $c[1] ) . '</span></a>';
		}
		echo '</div>';

		echo '<div class="jl-ov-cols">';

		// Next departures.
		echo '<div class="jl-ov-box"><h2>' . esc_html__( 'Next departures', 'journeyline' ) . '</h2>';
		if ( $f['next'] ) {
			echo '<table class="widefat striped"><tbody>';
			foreach ( $f['next'] as $d ) {
				$l     = Reports::departure_line( $d );
				$total = (int) get_post_meta( $d, 'jrnl_seats_total', true ) ?: (int) Settings::get( 'max_group' );
				$full  = $total ? (int) round( 100 * (int) get_post_meta( $d, 'jrnl_seats_booked', true ) / $total ) : 0;
				echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $d ) ) . '">' . esc_html( $l[0] ) . '</a><br><small>' . esc_html( $l[1] . ' · ' . $l[3] ) . '</small></td><td class="num">' . esc_html( $l[2] ) . '<br><span class="jl-meter" style="--jl-full:' . esc_attr( (string) min( 100, $full ) ) . '%"></span><span class="jl-meter-pc">' . esc_html( $full . '%' ) . '</span></td></tr>';
			}
			echo '</tbody></table><p class="jl-ov-more"><a href="' . esc_url( $deps ) . '">' . esc_html__( 'All departures', 'journeyline' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'No upcoming departures.', 'journeyline' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . $dep ) ) . '">' . esc_html__( 'Add one', 'journeyline' ) . '</a></p>';
		}
		echo '</div>';

		// Latest enquiries.
		$latest = get_posts( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => 5, 'orderby' => 'date', 'order' => 'DESC' ) );
		echo '<div class="jl-ov-box"><h2>' . esc_html__( 'Latest enquiries', 'journeyline' ) . '</h2>';
		if ( $latest ) {
			$names = Inbox::statuses();
			echo '<table class="widefat striped"><tbody>';
			foreach ( $latest as $p ) {
				$s = Inbox::status( $p->ID );
				/* translators: %s: how long ago */
				$ago = sprintf( __( '%s ago', 'journeyline' ), human_time_diff( (int) get_post_time( 'U', true, $p ), time() ) );
				echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( Seo::plain( get_the_title( $p ) ) ) . '</a><br><small>' . esc_html( $ago ) . '</small></td><td class="num"><span class="jl-status jl-status-' . esc_attr( $s ) . '">' . esc_html( $names[ $s ] ?? $s ) . '</span></td></tr>';
			}
			echo '</tbody></table><p class="jl-ov-more"><a href="' . esc_url( $enq ) . '">' . esc_html__( 'All enquiries', 'journeyline' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'No enquiries yet. They arrive here from the forms on your trip pages.', 'journeyline' ) . '</p>';
		}
		echo '</div>';

		// Needs attention, from the weekly figures, and quick links.
		echo '<div class="jl-ov-box"><h2>' . esc_html__( 'This week', 'journeyline' ) . '</h2><ul class="jl-ov-list">';
		foreach ( Reports::lines( $f ) as $l ) {
			echo '<li' . ( $l[2] ? ' class="is-attention"' : '' ) . '><a href="' . esc_url( $l[1] ) . '">' . esc_html( $l[0] ) . '</a></li>';
		}
		echo '</ul>';
		do_action( 'journeyline_this_week' ); // The Bookings add-on adds payments due.
		echo '<p class="jl-ov-more"><a href="' . esc_url( add_query_arg( array( 'post_type' => $trip, 'page' => Reports::PAGE ), admin_url( 'edit.php' ) ) ) . '">' . esc_html__( 'See the reports', 'journeyline' ) . '</a></p></div>';

		echo '<div class="jl-ov-box"><h2>' . esc_html__( 'Quick links', 'journeyline' ) . '</h2><div class="jl-ov-quick">';
		$quick = array(
			array( __( 'Add a trip', 'journeyline' ), admin_url( 'post-new.php?post_type=' . $trip ), 'button-primary' ),
			array( __( 'Add a departure', 'journeyline' ), admin_url( 'post-new.php?post_type=' . $dep ), '' ),
			array( __( 'All trips', 'journeyline' ), admin_url( 'edit.php?post_type=' . $trip ), '' ),
			array( __( 'Settings', 'journeyline' ), add_query_arg( array( 'post_type' => $trip, 'page' => Menu::SETTINGS ), admin_url( 'edit.php' ) ), '' ),
		);
		/**
		 * Quick links on the Overview. Each: array( label, link, extra button class ).
		 *
		 * @param array $quick Links.
		 */
		foreach ( (array) apply_filters( 'journeyline_overview_links', $quick ) as $q ) {
			echo '<a class="button ' . esc_attr( (string) ( $q[2] ?? '' ) ) . '" href="' . esc_url( (string) $q[1] ) . '">' . esc_html( (string) $q[0] ) . '</a>';
		}
		echo '</div>';

		// Guides, in the same box.
		$docs = (string) apply_filters( 'journeyline_docs_url', 'https://ingotkit.com/journeyline/docs/' );
		echo '<h2 style="margin-top:20px">' . esc_html__( 'Guides and help', 'journeyline' ) . '</h2><p>' . esc_html__( 'Step-by-step guides for setting up trips, dates, enquiries, your brand and every add-on.', 'journeyline' ) . '</p>';
		echo '<p class="jl-ov-quick"><a class="button" href="' . esc_url( $docs ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the guides', 'journeyline' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'journeyline' ) . '</span> <span aria-hidden="true">↗</span></a></p></div>';

		/**
		 * Add panels to the Overview (each inside its own <div class="jl-ov-box">).
		 */
		do_action( 'journeyline_overview' );
		echo '</div></div>';
	}
}
