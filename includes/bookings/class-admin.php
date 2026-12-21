<?php
/**
 * Bookings in the dashboard: the list, each booking (record a payment or refund, cancel) and
 * the settings (deposits and payment services).
 *
 * @package Journeyline\Bookings
 */

namespace Journeyline\Bookings;

use Journeyline\Content_Types;
use Journeyline\Settings as Core;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard screens.
 */
final class Admin {

	const PAGE = 'journeyline-booking-settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'manage_' . Bookings::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Bookings::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Bookings::TYPE, array( __CLASS__, 'booking_box' ) );
		add_action( 'save_post_' . Bookings::TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'redirect_post_location', array( __CLASS__, 'after_save' ) );
		add_action( 'admin_post_journeyline_booking_page', array( __CLASS__, 'make_page' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action(
			'admin_enqueue_scripts',
			function () {
				$screen = get_current_screen();
				if ( $screen && Bookings::TYPE === $screen->post_type ) {
					wp_enqueue_style( 'journeyline-bookings', \Journeyline\URL . 'assets/bookings.css', array(), \Journeyline\VERSION ); // The price table.
				}
			}
		);
	}

	/**
	 * Settings screen under Trips (a tab of Journeyline, then Settings).
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Booking settings', 'journeyline' ), __( 'Booking settings', 'journeyline' ), 'manage_options', self::PAGE, array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Make the booking page, when the owner presses the button.
	 */
	public static function make_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		check_admin_referer( 'journeyline_booking_page' );
		Bookings::activate();
		wp_safe_redirect( add_query_arg( array( 'post_type' => Content_Types::TRIP, 'page' => self::PAGE, 'jlb_done' => 'page' ), admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * The settings: rules, and one option per payment service.
	 */
	public static function register_settings() {
		register_setting( self::PAGE, Pricing::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
		foreach ( Connectors::all() as $id => $c ) {
			register_setting(
				self::PAGE,
				'journeyline_bookings_' . $id,
				array(
					'type'              => 'array',
					'sanitize_callback' => function ( $input ) use ( $c ) {
						return self::sanitize_connector( $c, $input );
					},
				)
			);
		}
	}

	/**
	 * Clean the settings. The free plugin's screen and the Bookings add-on's screen save the same
	 * option, each its own part (the hidden _form field says which); a change made in code is kept
	 * as it is.
	 *
	 * @param mixed $in Raw.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array();
		if ( ! isset( $in['_form'] ) ) {
			return self::clean_saved( $in ); // Saved by code (an update, an add-on), not by the form.
		}
		$d   = Pricing::defaults();
		$out = array_merge( $d, (array) get_option( Pricing::OPTION, array() ) );
		if ( 'core' === $in['_form'] ) {
			$out = array_merge(
				$out,
				array(
					'enabled'        => empty( $in['enabled'] ) ? 0 : 1,
					'button'         => sanitize_text_field( (string) ( $in['button'] ?? '' ) ) ?: $d['button'],
					'page'           => absint( $in['page'] ?? 0 ),
					'dep_early'      => min( 100, max( 0, (float) ( $in['dep_early'] ?? $d['dep_early'] ) ) ),
					'dep_days'       => absint( $in['dep_days'] ?? $d['dep_days'] ),
					'dep_late'       => min( 100, max( 0, (float) ( $in['dep_late'] ?? $d['dep_late'] ) ) ),
					'bal_days'       => absint( $in['bal_days'] ?? $d['bal_days'] ),
					'hold_hours'     => max( 1, absint( $in['hold_hours'] ?? $d['hold_hours'] ) ),
					'terms_page'     => absint( $in['terms_page'] ?? 0 ),
					'adult'          => empty( $in['adult'] ) ? 0 : 1,
					'connectors'     => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['connectors'] ?? array() ) ), array_keys( Connectors::all() ) ) ),
					'insurance_url'  => esc_url_raw( trim( (string) ( $in['insurance_url'] ?? '' ) ) ),
					'insurance_text' => sanitize_textarea_field( (string) ( $in['insurance_text'] ?? '' ) ),
				)
			);
		}
		/**
		 * Clean an add-on's booking settings (sent with its own _form value).
		 *
		 * @param array $out The settings to save.
		 * @param array $in  What was sent.
		 */
		$out = (array) apply_filters( 'journeyline_bookings_sanitize', $out, $in );
		unset( $out['_form'] );
		return $out;
	}

	/**
	 * Clean booking settings saved by code rather than the form: each known setting keeps the type
	 * of its default; anything else (an add-on's own setting) is cleaned as text.
	 *
	 * @param array $in Settings.
	 * @return array
	 */
	public static function clean_saved( $in ) {
		$d   = Pricing::defaults();
		$out = array();
		foreach ( $in as $k => $v ) {
			$k = sanitize_key( (string) $k );
			if ( '' === $k ) {
				continue;
			}
			$type = isset( $d[ $k ] ) ? gettype( $d[ $k ] ) : '';
			if ( 'integer' === $type && ! ( is_scalar( $v ) && is_numeric( $v ) && str_contains( (string) $v, '.' ) ) ) {
				$out[ $k ] = (int) ( is_scalar( $v ) ? $v : 0 );
			} elseif ( 'integer' === $type || 'double' === $type ) { // A percentage can have decimals.
				$out[ $k ] = (float) ( is_scalar( $v ) ? $v : 0 );
			} elseif ( 'array' === $type || is_array( $v ) ) {
				$out[ $k ] = map_deep( (array) $v, static fn( $x ) => is_scalar( $x ) ? ( is_string( $x ) ? sanitize_text_field( $x ) : $x ) : '' );
			} elseif ( str_ends_with( $k, '_url' ) ) {
				$out[ $k ] = esc_url_raw( (string) $v );
			} elseif ( is_string( $v ) ) {
				$out[ $k ] = sanitize_textarea_field( $v );
			} else {
				$out[ $k ] = is_scalar( $v ) ? $v : '';
			}
		}
		return $out;
	}

	/**
	 * Clean a payment service's settings. Secret boxes left empty keep what was saved.
	 *
	 * @param Connector $c  Connector.
	 * @param mixed     $in Raw.
	 * @return array
	 */
	public static function sanitize_connector( $c, $in ) {
		$in  = is_array( $in ) ? $in : array();
		$was = (array) get_option( 'journeyline_bookings_' . $c->id(), array() );
		$out = array();
		foreach ( $c->fields() as $key => $f ) {
			$v = $in[ $key ] ?? '';
			if ( 'checkbox' === $f[1] ) {
				$out[ $key ] = empty( $v ) ? 0 : 1;
			} elseif ( 'secret' === $f[1] ) {
				$v           = trim( (string) $v );
				$out[ $key ] = '' === $v ? (string) ( $was[ $key ] ?? '' ) : ( 'remove' === strtolower( $v ) ? '' : preg_replace( '/[^A-Za-z0-9_\-]/', '', $v ) );
			} elseif ( 'textarea' === $f[1] ) {
				$out[ $key ] = sanitize_textarea_field( (string) $v );
			} else {
				$out[ $key ] = 'url' === $key ? esc_url_raw( trim( (string) $v ) ) : sanitize_text_field( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * The settings screen.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = Pricing::get();
		$opt = Pricing::OPTION;
		echo '<div class="wrap"><h1>' . esc_html__( 'Booking settings', 'journeyline' ) . '</h1>';
		settings_errors();
		if ( ! (int) $s['page'] || ! get_post( (int) $s['page'] ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Guests book on a page with the Booking form block. Make one now, or add the block to a page of your own and choose it below.', 'journeyline' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="journeyline_booking_page">';
			wp_nonce_field( 'journeyline_booking_page' );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Make the booking page', 'journeyline' ) . '</button></p></form></div>';
		}
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<input type="hidden" name="' . esc_attr( $opt ) . '[_form]" value="core">';
		echo '<table class="form-table" role="presentation"><tbody>';
		printf( '<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[enabled]" value="1"%3$s> %4$s</label></td></tr>', esc_html__( 'Online booking', 'journeyline' ), esc_attr( $opt ), checked( ! empty( $s['enabled'] ), true, false ), esc_html__( 'Show the booking button on departures that can be booked', 'journeyline' ) );
		$text = function ( $key, $label, $help = '', $type = 'text', $extra = '' ) use ( $s, $opt ) {
			echo wp_kses( sprintf( '<tr><th scope="row"><label for="jlb-%1$s">%2$s</label></th><td><input type="%3$s" id="jlb-%1$s" name="%4$s[%1$s]" value="%5$s" class="%6$s"%7$s>%8$s</td></tr>', esc_attr( $key ), esc_html( $label ), esc_attr( $type ), esc_attr( $opt ), esc_attr( (string) $s[ $key ] ), 'number' === $type ? 'small-text' : 'regular-text', $extra, $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ), \Journeyline\Blocks::allowed_html() );
		};
		$text( 'button', __( 'Button text', 'journeyline' ) );
		foreach ( array( 'page' => __( 'Booking page', 'journeyline' ), 'terms_page' => __( 'Booking terms page', 'journeyline' ) ) as $key => $label ) {
			echo '<tr><th scope="row"><label for="jlb-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			echo wp_kses( (string) wp_dropdown_pages( array( 'name' => esc_attr( $opt ) . '[' . esc_attr( $key ) . ']', 'id' => 'jlb-' . esc_attr( $key ), 'selected' => (int) $s[ $key ], 'show_option_none' => esc_html__( 'None', 'journeyline' ), 'option_none_value' => '0', 'echo' => false ) ), \Journeyline\Blocks::allowed_html() );
			echo '<p class="description">' . esc_html( 'page' === $key ? __( 'The page with the Booking form block.', 'journeyline' ) : __( 'If chosen, guests tick a box to accept these terms before booking. Each booking keeps a record of it, with a copy of the terms as they were.', 'journeyline' ) ) . '</p></td></tr>';
		}
		printf( '<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[adult]" value="1"%3$s> %4$s</label></td></tr>', esc_html__( 'Age check', 'journeyline' ), esc_attr( $opt ), checked( ! empty( $s['adult'] ), true, false ), esc_html__( 'The person booking ticks a box to confirm they are 18 or over', 'journeyline' ) );
		$text( 'dep_days', __( 'Booking this many days ahead or more…', 'journeyline' ), '', 'number', ' min="0" step="1"' );
		$text( 'dep_early', __( '…pays this deposit %', 'journeyline' ), '', 'number', ' min="0" max="100" step="1"' );
		$text( 'dep_late', __( 'Booking later pays this deposit %', 'journeyline' ), '', 'number', ' min="0" max="100" step="1"' );
		$text( 'bal_days', __( 'Balance due, days before departure', 'journeyline' ), __( 'Booking closer to departure than this pays in full.', 'journeyline' ), 'number', ' min="0" step="1"' );
		$text( 'hold_hours', __( 'Hold seats while unpaid (hours)', 'journeyline' ), __( 'Unpaid bookings let their seats go after this; you can still record a late payment.', 'journeyline' ), 'number', ' min="1" step="1"' );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Travel insurance', 'journeyline' ) . '</h2><p>' . esc_html__( 'Optional: a link to an insurance provider, shown on the booking form and the booking page. If they pay you for referrals, the link is marked as sponsored.', 'journeyline' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$text( 'insurance_url', __( 'Link', 'journeyline' ), '', 'url' );
		echo '<tr><th scope="row"><label for="jlb-insurance_text">' . esc_html__( 'Text', 'journeyline' ) . '</label></th><td><textarea id="jlb-insurance_text" name="' . esc_attr( $opt ) . '[insurance_text]" rows="3" class="large-text">' . esc_textarea( (string) $s['insurance_text'] ) . '</textarea><p class="description">' . esc_html__( 'For example: We recommend travel insurance. Our partner can give you a quote.', 'journeyline' ) . '</p></td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Payment services', 'journeyline' ) . '</h2><p>' . esc_html__( 'Tick the ones guests can choose from. Card details are only ever entered on the payment service\'s own pages. Secret keys are stored in your database and only sent to that service; leave a key box empty to keep the saved key, or type remove to delete it.', 'journeyline' ) . '</p>';
		foreach ( Connectors::all() as $id => $c ) {
			$vals = (array) get_option( 'journeyline_bookings_' . $id, array() );
			$on   = in_array( $id, (array) $s['connectors'], true );
			echo '<div class="card" style="max-width:none"><h3><label><input type="checkbox" name="' . esc_attr( $opt ) . '[connectors][]" value="' . esc_attr( $id ) . '"' . checked( $on, true, false ) . '> ' . esc_html( $c->name() ) . '</label></h3>';
			if ( $on && ! $c->ready() ) {
				$why = method_exists( $c, 'problem' ) ? $c->problem() : '';
				echo '<p class="description" style="color:#b32d2e">' . esc_html( $why ? $why : __( 'Not offered to guests until its settings below are filled in.', 'journeyline' ) ) . '</p>';
			}
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $c->fields() as $key => $f ) {
				$name = 'journeyline_bookings_' . $id . '[' . $key . ']';
				$fid  = 'jlb-' . $id . '-' . $key;
				echo '<tr><th scope="row"><label for="' . esc_attr( $fid ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
				if ( 'textarea' === $f[1] ) {
					echo '<textarea id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text">' . esc_textarea( (string) ( $vals[ $key ] ?? '' ) ) . '</textarea>';
				} elseif ( 'checkbox' === $f[1] ) {
					echo '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $vals[ $key ] ), true, false ) . '>';
				} elseif ( 'secret' === $f[1] ) {
					echo '<input type="password" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="" class="regular-text" autocomplete="off" spellcheck="false"> <span>' . esc_html( empty( $vals[ $key ] ) ? __( 'Not saved yet.', 'journeyline' ) : __( 'Saved.', 'journeyline' ) ) . '</span>';
				} else {
					echo '<input type="text" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) ( $vals[ $key ] ?? '' ) ) . '" class="regular-text">';
				}
				echo $f[2] ? '<p class="description">' . esc_html( $f[2] ) . '</p>' : '';
				echo '</td></tr>';
			}
			if ( in_array( $id, array( 'stripe' ), true ) ) {
				echo wp_kses( '<tr><th scope="row">' . esc_html__( 'Webhook address', 'journeyline' ) . '</th><td><code>' . esc_html( $c->webhook_url() ) . '</code> ' . \Journeyline\Plugin::copy_button( $c->webhook_url(), __( 'webhook address', 'journeyline' ), true ) . '</td></tr>', \Journeyline\Blocks::allowed_html() );
			}
			echo '</tbody></table></div>';
		}
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Booking list columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'          => $cols['cb'] ?? '',
			'title'       => __( 'Booking', 'journeyline' ),
			'jlb_status'  => __( 'Status', 'journeyline' ),
			'jlb_guests'  => __( 'Travellers', 'journeyline' ),
			'jlb_total'   => __( 'Total', 'journeyline' ),
			'jlb_paid'    => __( 'Paid', 'journeyline' ),
			'date'        => __( 'Booked', 'journeyline' ),
		);
	}

	/**
	 * One cell.
	 *
	 * @param string $col Column.
	 * @param int    $id  Booking ID.
	 */
	public static function column( $col, $id ) {
		$b = Bookings::get( $id );
		if ( ! $b ) {
			return;
		}
		$labels = Bookings::statuses();
		switch ( $col ) {
			case 'jlb_status':
				echo esc_html( $labels[ $b['status'] ] ?? $b['status'] ) . '<br><small>' . esc_html( $b['ref'] ) . '</small>';
				break;
			case 'jlb_guests':
				echo (int) $b['guests'];
				break;
			case 'jlb_total':
				echo esc_html( Connectors::money( $b['total'] ) );
				break;
			case 'jlb_paid':
				echo esc_html( Connectors::money( $b['paid'] - $b['refunded'] ) );
				break;
		}
	}

	/**
	 * No quick edit or bin for bookings: they're cancelled instead, so seats stay right.
	 *
	 * @param array    $actions Row actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( Bookings::TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'], $actions['trash'] );
		}
		return $actions;
	}

	/**
	 * The booking's box.
	 */
	public static function booking_box() {
		remove_meta_box( 'submitdiv', Bookings::TYPE, 'side' );
		add_meta_box( 'jlb-booking', __( 'Booking', 'journeyline' ), array( __CLASS__, 'render_booking' ), Bookings::TYPE, 'normal', 'high' );
		add_meta_box( 'jlb-actions', __( 'Payments and changes', 'journeyline' ), array( __CLASS__, 'render_actions' ), Bookings::TYPE, 'side', 'high' );
	}

	/**
	 * Details, payments and history.
	 *
	 * @param \WP_Post $post Booking.
	 */
	public static function render_booking( $post ) {
		$b = Bookings::get( $post->ID );
		if ( ! $b ) {
			return;
		}
		$labels = Bookings::statuses();
		$conn   = Connectors::find( (string) $b['connector'] );
		echo '<table class="widefat striped"><tbody>';
		$rows = array(
			__( 'Reference', 'journeyline' )  => $b['ref'],
			__( 'Status', 'journeyline' )     => $labels[ $b['status'] ] ?? $b['status'],
			__( 'Trip', 'journeyline' )       => Bookings::trip_name( $b ),
			__( 'Departure', 'journeyline' )  => 'voucher' === ( $b['kind'] ?? '' ) ? '' : Bookings::date_text( $b ),
			__( 'Promo code', 'journeyline' ) => (string) ( $b['promo'] ?? '' ),
			__( 'Came from', 'journeyline' )  => empty( $b['source'] ) ? '' : \Journeyline\Inbox::source_label( (array) $b['source'] ),
			__( 'Guest', 'journeyline' )      => trim( $b['name'] . ' · ' . $b['email'] . ' · ' . ( $b['phone'] ?? '' ), ' ·' ),
			__( 'Travellers', 'journeyline' ) => (int) $b['guests'] . ( $b['names'] ? ': ' . implode( ', ', (array) $b['names'] ) : '' ),
			__( 'Needs', 'journeyline' )      => (string) ( $b['needs'] ?? '' ),
			__( 'Paying by', 'journeyline' )  => $conn ? $conn->name() : (string) $b['connector'],
		);
		foreach ( $rows as $k => $v ) {
			if ( '' !== (string) $v ) {
				echo '<tr><th scope="row" style="width:160px">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
			}
		}
		$agreed = Terms::lines( $b );
		if ( $agreed ) {
			$copy = Terms::copy_url( $b );
			echo '<tr><th scope="row">' . esc_html__( 'Booking terms', 'journeyline' ) . '</th><td>' . implode( '<br>', array_map( 'esc_html', $agreed ) ) . ( $copy ? '<br><a href="' . esc_url( $copy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the terms as they were', 'journeyline' ) . '</a>' : '' ) . '</td></tr>';
		}
		echo wp_kses( '</tbody></table><h3>' . esc_html__( 'Price', 'journeyline' ) . '</h3>' . Form::summary_html( $b ), \Journeyline\Blocks::allowed_html() );
		/* translators: 1: paid, 2: refunded, 3: still owed */
		echo '<p><strong>' . esc_html( sprintf( __( 'Paid %1$s · Refunded %2$s · Still owed %3$s', 'journeyline' ), Connectors::money( $b['paid'] ), Connectors::money( $b['refunded'] ), Connectors::money( $b['owing'] ) ) ) . '</strong></p>';
		if ( $b['payments'] ) {
			echo '<h3>' . esc_html__( 'Payments and refunds', 'journeyline' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'journeyline' ) . '</th><th>' . esc_html__( 'Amount', 'journeyline' ) . '</th><th>' . esc_html__( 'How', 'journeyline' ) . '</th><th>' . esc_html__( 'Reference', 'journeyline' ) . '</th></tr></thead><tbody>';
			foreach ( $b['payments'] as $p ) {
				echo '<tr><td>' . esc_html( wp_date( 'j M Y, H:i', (int) $p['at'] ) ) . '</td><td>' . esc_html( Connectors::money( 'refund' === $p['kind'] ? -$p['amount'] : $p['amount'] ) ) . '</td><td>' . esc_html( trim( $p['method'] . ' ' . $p['note'] ) ) . '</td><td>' . esc_html( (string) $p['reference'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		$log = array_reverse( array_values( array_filter( (array) get_post_meta( $post->ID, 'jrnl_log', true ), 'is_array' ) ) );
		if ( $log ) {
			echo '<h3>' . esc_html__( 'History', 'journeyline' ) . '</h3><ul>';
			foreach ( array_slice( $log, 0, 30 ) as $l ) {
				echo '<li>' . esc_html( wp_date( 'j M Y, H:i', (int) $l['at'] ) . ': ' . $l['text'] ) . '</li>';
			}
			echo '</ul>';
		}
		/**
		 * Add to the booking's screen (traveller details show here).
		 *
		 * @param array $b Booking.
		 */
		do_action( 'journeyline_booking_admin', $b );
		echo '<p><a href="' . esc_url( Bookings::view_url( $b ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'The guest\'s booking page', 'journeyline' ) . '</a></p>';
	}

	/**
	 * Record a payment or refund, or cancel.
	 *
	 * @param \WP_Post $post Booking.
	 */
	public static function render_actions( $post ) {
		$b = Bookings::get( $post->ID );
		if ( ! $b ) {
			return;
		}
		// These fields belong to WordPress's own form for this screen (forms can't sit inside forms);
		// each button says what to do, and save() below does it.
		wp_nonce_field( 'jlb_admin_' . $post->ID, 'jlb_admin_nonce' );
		$part = function ( $what, $label, $button, $amount = true, $class = 'button', $ask = '' ) {
			echo '<div style="margin:0 0 16px"><p><strong>' . esc_html( $label ) . '</strong></p>';
			if ( $amount ) {
				echo '<p><label>' . esc_html__( 'Amount', 'journeyline' ) . ' (' . esc_html( (string) Core::get( 'currency' ) ) . ')<br><input type="number" name="jlb_amount_' . esc_attr( $what ) . '" min="0.01" step="0.01" class="widefat"></label></p>';
				echo '<p><label>' . esc_html__( 'Note or reference (optional)', 'journeyline' ) . '<br><input type="text" name="jlb_note_' . esc_attr( $what ) . '" class="widefat"></label></p>';
			} else {
				echo '<p><label>' . esc_html__( 'Why (optional)', 'journeyline' ) . '<br><input type="text" name="jlb_note_' . esc_attr( $what ) . '" class="widefat"></label></p>';
			}
			if ( $ask ) {
				wp_enqueue_script( 'journeyline-actions', \Journeyline\URL . 'assets/actions.js', array(), \Journeyline\VERSION, true );
			}
			echo '<p><button type="submit" name="jlb_what" value="' . esc_attr( $what ) . '" class="' . esc_attr( $class ) . '"' . ( $ask ? ' data-jl-confirm="' . esc_attr( $ask ) . '"' : '' ) . '>' . esc_html( $button ) . '</button></p></div>';
		};
		if ( 'cancelled' !== $b['status'] ) {
			$part( 'payment', __( 'Payment received', 'journeyline' ), __( 'Record payment', 'journeyline' ), true, 'button button-primary' );
		}
		if ( $b['paid'] > $b['refunded'] ) {
			$part( 'refund', __( 'Refund made', 'journeyline' ), __( 'Record refund', 'journeyline' ) );
			echo '<p class="description">' . esc_html__( 'Make the refund in your payment service first, then record it here. Refunds made in Stripe are recorded by themselves.', 'journeyline' ) . '</p>';
		}
		if ( 'cancelled' !== $b['status'] && is_email( (string) $b['email'] ) ) {
			echo '<div style="margin:0 0 16px"><p><strong>' . esc_html__( 'Booking confirmation', 'journeyline' ) . '</strong></p>';
			/* translators: %s: guest's email address */
			echo '<p class="description">' . esc_html( sprintf( __( 'Sends the guest the confirmation email again, to %s, with today\'s figures. Your team isn\'t emailed. Noted in the booking\'s history.', 'journeyline' ), (string) $b['email'] ) ) . '</p>';
			echo '<p><button type="submit" name="jlb_what" value="resend" class="button">' . esc_html__( 'Send the confirmation again', 'journeyline' ) . '</button></p></div>';
		}
		if ( 'cancelled' !== $b['status'] ) {
			$part( 'cancel', __( 'Cancel the booking', 'journeyline' ), __( 'Cancel booking', 'journeyline' ), false, 'button button-link-delete', __( 'Cancel this booking? The guest is emailed straight away and the seats go back on sale. This can\'t be undone.', 'journeyline' ) );
			echo '<p class="description">' . esc_html__( 'Its seats go back on sale and the guest is emailed. Money already paid isn\'t refunded automatically.', 'journeyline' ) . '</p>';
		}
	}

	/**
	 * What the last button did, for the message after saving.
	 *
	 * @var string
	 */
	private static $done = '';

	/**
	 * Carry out the button pressed on a booking's screen, when WordPress saves it.
	 *
	 * @param int $id Booking ID.
	 */
	public static function save( $id ) {
		if ( ! isset( $_POST['jlb_admin_nonce'], $_POST['jlb_what'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jlb_admin_nonce'] ) ), 'jlb_admin_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$what = sanitize_key( wp_unslash( $_POST['jlb_what'] ) );
		if ( ! in_array( $what, array( 'payment', 'refund', 'cancel', 'resend' ), true ) ) {
			return;
		}
		remove_action( 'save_post_' . Bookings::TYPE, array( __CLASS__, 'save' ) ); // Recording updates the booking; don't run again.
		if ( 'resend' === $what ) {
			self::$done = self::resend( $id ) ? 'resend' : 'error';
			return;
		}
		$note = sanitize_text_field( wp_unslash( $_POST[ 'jlb_note_' . $what ] ?? '' ) );
		if ( 'cancel' === $what ) {
			$res = Bookings::cancel( $id, $note );
		} else {
			$res = Bookings::record( $id, (float) sanitize_text_field( wp_unslash( $_POST[ 'jlb_amount_' . $what ] ?? '0' ) ), 'manual', '', $what, $note );
		}
		if ( is_wp_error( $res ) ) {
			set_transient( 'journeyline_bookings_error_' . get_current_user_id(), $res->get_error_message(), 60 );
		}
		self::$done = is_wp_error( $res ) ? 'error' : $what;
	}

	/**
	 * Send the guest their confirmation email again, and note it in the booking's history.
	 *
	 * @param int $id Booking ID.
	 * @return bool
	 */
	public static function resend( $id ) {
		$b = Bookings::get( (int) $id );
		if ( ! $b || 'cancelled' === $b['status'] || ! is_email( (string) $b['email'] ) ) {
			set_transient( 'journeyline_bookings_error_' . get_current_user_id(), __( 'This booking has no email address to send to, or it is cancelled.', 'journeyline' ), 60 );
			return false;
		}
		$failed = false;
		$catch  = static function () use ( &$failed ) {
			$failed = true;
		};
		add_action( 'wp_mail_failed', $catch );
		Emails::created( $b, false );
		remove_action( 'wp_mail_failed', $catch );
		$user = wp_get_current_user();
		/* translators: 1: email address, 2: team member's name */
		Bookings::log( (int) $id, sprintf( $failed ? __( 'Tried to send the confirmation again to %1$s (%2$s), but the site couldn\'t send it.', 'journeyline' ) : __( 'Confirmation sent again to %1$s by %2$s.', 'journeyline' ), (string) $b['email'], $user && $user->exists() ? $user->display_name : __( 'your team', 'journeyline' ) ) );
		if ( $failed ) {
			set_transient( 'journeyline_bookings_error_' . get_current_user_id(), __( 'The site couldn\'t send the email. Check that your site can send email (WordPress, or your mail plugin\'s test).', 'journeyline' ), 60 );
		}
		return ! $failed;
	}

	/**
	 * Carry the result to the page WordPress shows after saving.
	 *
	 * @param string $location Address.
	 * @return string
	 */
	public static function after_save( $location ) {
		return self::$done ? add_query_arg( 'jlb_done', self::$done, $location ) : $location;
	}

	/**
	 * A line after a dashboard action.
	 */
	public static function notices() {
		$done = isset( $_GET['jlb_done'] ) ? sanitize_key( wp_unslash( $_GET['jlb_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$text = array(
			'payment' => __( 'Payment recorded. The guest has been emailed.', 'journeyline' ),
			'refund'  => __( 'Refund recorded. The guest has been emailed.', 'journeyline' ),
			'resend'  => __( 'The confirmation has been sent to the guest again.', 'journeyline' ),
			'cancel'  => __( 'Booking cancelled. Its seats are back on sale and the guest has been emailed.', 'journeyline' ),
			'page'    => __( 'The booking page is made. Its form shows once a payment service is ready.', 'journeyline' ),
		);
		if ( isset( $text[ $done ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text[ $done ] ) . '</p></div>';
		} elseif ( 'error' === $done ) {
			$err = (string) get_transient( 'journeyline_bookings_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $err ) . '</p></div>';
		}
	}
}
