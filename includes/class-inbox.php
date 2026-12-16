<?php
/**
 * The enquiry inbox: a status for each enquiry (new, replied, booked, lost), who is handling it,
 * private notes, where it came from, a count of new enquiries in the menu, and a CSV download.
 * Replying from the dashboard is in class-replies.php.
 *
 * Where an enquiry came from is read in the visitor's browser when they send it: campaign tags
 * in the address (utm_source and so on), the name of the website that sent them (never its full
 * address), and the page. With "Remember where visitors came from" ticked in Settings, the first
 * page and campaign of the visit are kept in the browser's session storage until it is closed.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Inbox.
 */
final class Inbox {

	const NONCE = 'journeyline_inbox';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'source_script' ), 1 );
		add_action( 'add_meta_boxes_' . Enquiries::TYPE, array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . Enquiries::TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'views_edit-' . Enquiries::TYPE, array( __CLASS__, 'views' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_list' ) );
		add_filter( 'bulk_actions-edit-' . Enquiries::TYPE, array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Enquiries::TYPE, array( __CLASS__, 'bulk' ), 10, 3 );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'export_button' ) );
		add_action( 'admin_post_journeyline_enquiries_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_menu', array( __CLASS__, 'bubble' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'no_private_label' ), 10, 2 );
		add_filter( 'post_date_column_status', array( __CLASS__, 'received_label' ), 10, 2 );
	}

	/**
	 * Records that are always private (enquiries, bookings, sign-ups and the like) don't need
	 * "Private" after every name in their lists.
	 *
	 * @param array    $states Labels after the title.
	 * @param \WP_Post $post   Post.
	 * @return array
	 */
	public static function no_private_label( $states, $post ) {
		if ( 0 === strpos( (string) $post->post_type, 'jrnl_' ) && 'private' === $post->post_status ) {
			unset( $states['private'] );
		}
		return $states;
	}

	/**
	 * The date column of an enquiry says when it came in, not "Last Modified". Other private
	 * Journeyline records (bookings, for example) show the date alone.
	 *
	 * @param string   $status Label above the date.
	 * @param \WP_Post $post   Post.
	 * @return string
	 */
	public static function received_label( $status, $post ) {
		if ( Enquiries::TYPE === $post->post_type ) {
			return __( 'Received', 'journeyline' );
		}
		return ( 'private' === $post->post_status && 0 === strpos( $post->post_type, 'jrnl_' ) ) ? '' : $status;
	}

	/**
	 * The statuses, in order.
	 *
	 * @return array
	 */
	public static function statuses() {
		/**
		 * Change the enquiry statuses: key => label. Keep "new", which every enquiry starts with.
		 *
		 * @param array $statuses Statuses.
		 */
		return (array) apply_filters(
			'journeyline_enquiry_statuses',
			array(
				'new'     => __( 'New', 'journeyline' ),
				'replied' => __( 'Replied', 'journeyline' ),
				'booked'  => __( 'Booked', 'journeyline' ),
				'lost'    => __( 'Lost', 'journeyline' ),
			)
		);
	}

	/**
	 * An enquiry's status. Enquiries from before the inbox count as replied.
	 *
	 * @param int $id Enquiry.
	 * @return string
	 */
	public static function status( $id ) {
		$s = (string) get_post_meta( $id, 'jrnl_status', true );
		return isset( self::statuses()[ $s ] ) ? $s : 'replied';
	}

	/**
	 * Set an enquiry's status, noting when it was first answered.
	 *
	 * @param int    $id     Enquiry.
	 * @param string $status New status.
	 */
	public static function set_status( $id, $status ) {
		if ( ! isset( self::statuses()[ $status ] ) ) {
			return;
		}
		$was = (string) get_post_meta( $id, 'jrnl_status', true );
		update_post_meta( $id, 'jrnl_status', $status );
		if ( $was !== $status ) {
			/**
			 * After an enquiry's status changes.
			 *
			 * @param int    $id     Enquiry ID.
			 * @param string $status New status.
			 * @param string $was    Old status.
			 */
			do_action( 'journeyline_enquiry_status', $id, $status, $was );
		}
		if ( 'new' === $was && 'new' !== $status && ! get_post_meta( $id, 'jrnl_answered_at', true ) ) {
			update_post_meta( $id, 'jrnl_answered_at', time() );
		}
	}

	/**
	 * Keep only the known parts of where an enquiry came from, in safe shapes.
	 *
	 * @param mixed $raw What the browser sent.
	 * @return array
	 */
	public static function clean_source( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $k ) {
			if ( isset( $raw[ $k ] ) && '' !== trim( (string) $raw[ $k ] ) ) {
				$out[ $k ] = mb_substr( sanitize_text_field( (string) $raw[ $k ] ), 0, 100 );
			}
		}
		$ref = strtolower( trim( (string) ( $raw['ref'] ?? '' ) ) );
		if ( '' !== $ref && preg_match( '/^[a-z0-9.-]{1,190}$/', $ref ) ) {
			$out['ref'] = $ref;
		}
		$landing = (string) ( $raw['landing'] ?? '' );
		if ( '' !== $landing && '/' === $landing[0] ) {
			$out['landing'] = mb_substr( esc_url_raw( home_url( $landing ) ), 0, 300 );
		}
		$ads = (string) ( $raw['ads'] ?? '' );
		if ( in_array( $ads, array( 'google', 'meta', 'microsoft' ), true ) ) {
			$out['ads'] = $ads;
		}
		return $out;
	}

	/**
	 * Where an enquiry came from, in words: a campaign, an advert, a search engine, a social
	 * network, an AI assistant, another website, or "Direct or unknown".
	 *
	 * @param array $src Cleaned source.
	 * @return string
	 */
	public static function source_label( $src ) {
		$src = (array) $src;
		if ( ! empty( $src['way'] ) ) { // Added by hand: how the person got in touch.
			return (string) ( Add_Enquiry::ways()[ $src['way'] ] ?? __( 'Another way', 'journeyline' ) );
		}
		if ( ! empty( $src['utm_source'] ) ) {
			$parts = array( $src['utm_source'] );
			if ( ! empty( $src['utm_medium'] ) ) {
				$parts[] = $src['utm_medium'];
			}
			$label = implode( ' / ', $parts );
			return ! empty( $src['utm_campaign'] ) ? sprintf( /* translators: 1: source, 2: campaign */ __( '%1$s (%2$s)', 'journeyline' ), $label, $src['utm_campaign'] ) : $label;
		}
		if ( ! empty( $src['ads'] ) ) {
			$ads = array( 'google' => __( 'Google Ads', 'journeyline' ), 'meta' => __( 'Facebook or Instagram ads', 'journeyline' ), 'microsoft' => __( 'Microsoft Ads', 'journeyline' ) );
			return $ads[ $src['ads'] ];
		}
		$host = (string) ( $src['ref'] ?? '' );
		if ( '' === $host ) {
			return __( 'Direct or unknown', 'journeyline' );
		}
		$known = array(
			/* translators: %s: name of an AI assistant */
			'ai'     => array( __( 'AI assistant: %s', 'journeyline' ), array( 'chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT', 'perplexity.ai' => 'Perplexity', 'gemini.google.com' => 'Gemini', 'copilot.microsoft.com' => 'Copilot', 'claude.ai' => 'Claude', 'you.com' => 'You.com' ) ),
			/* translators: %s: name of a search engine */
			'search' => array( __( 'Search: %s', 'journeyline' ), array( 'google.' => 'Google', 'bing.com' => 'Bing', 'duckduckgo.com' => 'DuckDuckGo', 'yahoo.' => 'Yahoo', 'ecosia.org' => 'Ecosia', 'yandex.' => 'Yandex', 'baidu.com' => 'Baidu', 'naver.com' => 'Naver' ) ),
			/* translators: %s: name of a social network */
			'social' => array( __( 'Social: %s', 'journeyline' ), array( 'facebook.com' => 'Facebook', 'instagram.com' => 'Instagram', 't.co' => 'X', 'x.com' => 'X', 'twitter.com' => 'X', 'linkedin.com' => 'LinkedIn', 'pinterest.' => 'Pinterest', 'youtube.com' => 'YouTube', 'tiktok.com' => 'TikTok', 'reddit.com' => 'Reddit', 'whatsapp.com' => 'WhatsApp', 'threads.net' => 'Threads' ) ),
		);
		$plain = preg_replace( '/^(www\.|m\.|l\.|lm\.)/', '', $host );
		foreach ( $known as $group ) {
			foreach ( $group[1] as $match => $name ) {
				$hit = '.' === substr( $match, -1 ) ? 0 === strpos( $plain, $match ) || false !== strpos( $plain, '.' . $match ) : ( $plain === $match || str_ends_with( $plain, '.' . $match ) );
				if ( $hit ) {
					return sprintf( $group[0], $name );
				}
			}
		}
		/* translators: %s: website name */
		return sprintf( __( 'Website: %s', 'journeyline' ), $plain );
	}

	/**
	 * In every page's head: a small helper the forms call to say where the visitor came from.
	 * Nothing is stored unless "Remember where visitors came from" is ticked; then the first page
	 * and campaign of the visit are kept in session storage, which the browser clears when closed.
	 */
	public static function source_script() {
		if ( is_admin() ) {
			return;
		}
		$remember = (bool) Settings::get( 'remember_source' );
		$js       = '(function(){var K="journeyline_source",R=' . ( $remember ? 'true' : 'false' ) . ';function now(){var q=new URLSearchParams(location.search),s={};["utm_source","utm_medium","utm_campaign","utm_term","utm_content"].forEach(function(k){var v=q.get(k);if(v){s[k]=v.slice(0,100);}});if(q.get("gclid")||q.get("gbraid")||q.get("wbraid")){s.ads="google";}else if(q.get("fbclid")){s.ads="meta";}else if(q.get("msclkid")){s.ads="microsoft";}var r="";try{r=document.referrer?new URL(document.referrer).hostname:"";}catch(e){}if(r&&r!==location.hostname){s.ref=r;}s.landing=location.pathname;return s;}var first=null;if(R){try{first=JSON.parse(sessionStorage.getItem(K)||"null");if(!first){first=now();sessionStorage.setItem(K,JSON.stringify(first));}}catch(e){}}window.JourneylineSource=function(){return first||now();};})();';
		wp_print_inline_script_tag( $js, array( 'id' => 'journeyline-source' ) );
	}

	/**
	 * The follow-up box on each enquiry.
	 */
	public static function box() {
		add_meta_box( 'journeyline-inbox', __( 'Follow-up', 'journeyline' ), array( __CLASS__, 'render' ), Enquiries::TYPE, 'side', 'high' );
	}

	/**
	 * Draw the follow-up box: status, who is handling it, where it came from, notes.
	 *
	 * @param \WP_Post $post Enquiry.
	 */
	public static function render( $post ) {
		wp_nonce_field( self::NONCE, 'journeyline_inbox_nonce' );
		$status = self::status( $post->ID );
		echo '<p><label for="jl-status"><b>' . esc_html__( 'Status', 'journeyline' ) . '</b></label><br><select id="jl-status" name="jrnl_status" class="widefat">';
		foreach ( self::statuses() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		$owner = (int) get_post_meta( $post->ID, 'jrnl_owner', true );
		echo '<p><label for="jl-owner"><b>' . esc_html__( 'Handled by', 'journeyline' ) . '</b></label><br>';
		echo wp_kses(
			(string) wp_dropdown_users(
				array(
					'name'             => 'jrnl_owner',
					'id'               => 'jl-owner',
					'class'            => 'widefat',
					'selected'         => $owner,
					'show_option_none' => __( 'Nobody yet', 'journeyline' ),
					'option_none_value' => 0,
					'capability'       => 'edit_others_posts', // Who has journeyline_manage by default; the user query can't see filtered capabilities.
					'echo'             => false,
				)
			),
			Blocks::allowed_html()
		);
		echo '</p>';
		$due = (string) get_post_meta( $post->ID, 'jrnl_follow_up', true );
		echo '<p><label for="jl-follow-up"><b>' . esc_html__( 'Remind me on', 'journeyline' ) . '</b></label><br><input type="date" id="jl-follow-up" name="jrnl_follow_up" class="widefat" value="' . esc_attr( $due ) . '"><small>' . esc_html__( 'On this day the enquiry shows under "Follow up due", and whoever handles it gets an email, unless it is marked booked or lost by then.', 'journeyline' ) . '</small></p>';
		$src = (array) get_post_meta( $post->ID, 'jrnl_source', true );
		echo '<p><b>' . esc_html__( 'Came from', 'journeyline' ) . '</b><br>' . esc_html( self::source_label( $src ) );
		if ( ! empty( $src['landing'] ) ) {
			echo '<br><small>' . esc_html__( 'First page:', 'journeyline' ) . ' <a href="' . esc_url( $src['landing'] ) . '">' . esc_html( wp_parse_url( $src['landing'], PHP_URL_PATH ) ) . '</a></small>';
		}
		echo '</p>';
		$answered = (int) get_post_meta( $post->ID, 'jrnl_answered_at', true );
		if ( $answered ) {
			$mins = max( 0, (int) round( ( $answered - (int) get_post_time( 'U', true, $post ) ) / 60 ) );
			$took = $mins < 120 ? sprintf( /* translators: %d: minutes */ _n( '%d minute', '%d minutes', $mins, 'journeyline' ), $mins ) : sprintf( /* translators: %d: hours */ _n( '%d hour', '%d hours', (int) round( $mins / 60 ), 'journeyline' ), (int) round( $mins / 60 ) );
			/* translators: %s: how long */
			echo '<p><small>' . esc_html( sprintf( __( 'First answered after %s.', 'journeyline' ), $took ) ) . '</small></p>';
		}
		/**
		 * More in the follow-up box, before the notes.
		 *
		 * @param \WP_Post $post Enquiry.
		 */
		do_action( 'journeyline_inbox_box', $post );
		echo '<p><label for="jl-note"><b>' . esc_html__( 'Add a private note', 'journeyline' ) . '</b></label><textarea id="jl-note" name="jrnl_note" rows="3" class="widefat"></textarea><small>' . esc_html__( 'Only your team sees notes. They are saved when you press Update.', 'journeyline' ) . '</small></p>';
		$notes = array_reverse( array_filter( (array) get_post_meta( $post->ID, 'jrnl_notes', true ), 'is_array' ) );
		if ( $notes ) {
			echo '<ul class="jl-notes">';
			foreach ( $notes as $n ) {
				$who = get_userdata( (int) ( $n['user'] ?? 0 ) );
				echo '<li><small>' . esc_html( wp_date( 'j M Y, H:i', (int) ( $n['time'] ?? 0 ) ) . ( $who ? ' · ' . $who->display_name : '' ) ) . '</small><br>' . nl2br( esc_html( (string) ( $n['text'] ?? '' ) ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	/**
	 * Save the follow-up box.
	 *
	 * @param int      $id   Enquiry.
	 * @param \WP_Post $post Enquiry.
	 */
	public static function save( $id, $post ) {
		if ( ! isset( $_POST['journeyline_inbox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['journeyline_inbox_nonce'] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		if ( isset( $_POST['jrnl_status'] ) ) {
			self::set_status( $id, sanitize_key( wp_unslash( $_POST['jrnl_status'] ) ) );
		}
		if ( isset( $_POST['jrnl_owner'] ) ) {
			$owner = absint( $_POST['jrnl_owner'] );
			update_post_meta( $id, 'jrnl_owner', $owner && user_can( $owner, Plugin::CAP ) ? $owner : 0 );
		}
		if ( isset( $_POST['jrnl_follow_up'] ) ) {
			$due = sanitize_text_field( wp_unslash( $_POST['jrnl_follow_up'] ) );
			$due = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ? $due : '';
			if ( get_post_meta( $id, 'jrnl_follow_up', true ) !== $due ) {
				update_post_meta( $id, 'jrnl_follow_up', $due );
				delete_post_meta( $id, 'jrnl_follow_up_sent' ); // A new date gets its own reminder.
			}
		}
		$note = isset( $_POST['jrnl_note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['jrnl_note'] ) ) ) : '';
		if ( '' !== $note ) {
			$notes   = array_filter( (array) get_post_meta( $id, 'jrnl_notes', true ), 'is_array' );
			$notes[] = array( 'time' => time(), 'user' => get_current_user_id(), 'text' => mb_substr( $note, 0, 5000 ) );
			update_post_meta( $id, 'jrnl_notes', $notes );
		}
	}

	/**
	 * Status links above the list, with counts.
	 *
	 * @param array $views WordPress's views.
	 * @return array
	 */
	public static function views( $views ) {
		$base    = admin_url( 'edit.php?post_type=' . Enquiries::TYPE );
		$current = isset( $_GET['journeyline_status'] ) ? sanitize_key( wp_unslash( $_GET['journeyline_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$out     = array( 'all' => $views['all'] ?? '' );
		if ( $current ) {
			$out['all'] = preg_replace( '/ class="current"| aria-current="page"/', '', (string) $out['all'] );
		}
		$due = self::count( 'due' );
		if ( $due ) {
			$out['jl-due'] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( add_query_arg( 'journeyline_status', 'due', $base ) ),
				'due' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'Follow up due', 'journeyline' ),
				esc_html( number_format_i18n( $due ) )
			);
		}
		foreach ( self::statuses() as $k => $label ) {
			$n = self::count( $k );
			if ( ! $n && 'new' !== $k ) {
				continue;
			}
			$out[ 'jl-' . $k ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( add_query_arg( 'journeyline_status', $k, $base ) ),
				$current === $k ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $n ) )
			);
		}
		return $out;
	}

	/**
	 * How many enquiries have a status ("replied" includes enquiries from before the inbox).
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function count( $status ) {
		$q = new \WP_Query( array_merge( array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => false ), self::status_query( $status ) ) );
		return (int) $q->found_posts;
	}

	/**
	 * The query arguments for one status.
	 *
	 * @param string $status Status.
	 * @return array
	 */
	public static function status_query( $status ) {
		if ( 'due' === $status ) { // Reminders due today or earlier, on enquiries still open.
			return array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list.
					'relation' => 'AND',
					array( 'key' => 'jrnl_follow_up', 'value' => wp_date( 'Y-m-d' ), 'compare' => '<=', 'type' => 'DATE' ),
					array( 'key' => 'jrnl_follow_up', 'value' => '', 'compare' => '!=' ),
					array(
						'relation' => 'OR',
						array( 'key' => 'jrnl_status', 'value' => array( 'booked', 'lost' ), 'compare' => 'NOT IN' ),
						array( 'key' => 'jrnl_status', 'compare' => 'NOT EXISTS' ),
					),
				),
			);
		}
		if ( 'stale' === $status ) { // New for more than a day.
			return array(
				'date_query' => array( array( 'before' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), 'column' => 'post_date_gmt' ) ),
				'meta_query' => array( array( 'key' => 'jrnl_status', 'value' => 'new' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list.
			);
		}
		if ( 'replied' === $status ) {
			return array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list.
					'relation' => 'OR',
					array( 'key' => 'jrnl_status', 'value' => 'replied' ),
					array( 'key' => 'jrnl_status', 'compare' => 'NOT EXISTS' ),
				),
			);
		}
		return array( 'meta_query' => array( array( 'key' => 'jrnl_status', 'value' => $status ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list.
	}

	/**
	 * Filter the list by the chosen status.
	 *
	 * @param \WP_Query $q Query.
	 */
	public static function filter_list( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || Enquiries::TYPE !== $q->get( 'post_type' ) || empty( $_GET['journeyline_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
			return;
		}
		$status = sanitize_key( wp_unslash( $_GET['journeyline_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		if ( isset( self::statuses()[ $status ] ) || in_array( $status, array( 'due', 'stale' ), true ) ) {
			foreach ( self::status_query( $status ) as $k => $v ) {
				$q->set( $k, $v );
			}
		}
	}

	/**
	 * "Mark as ..." in the bulk actions menu.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		foreach ( self::statuses() as $k => $label ) {
			/* translators: %s: status */
			$actions[ 'journeyline_mark_' . $k ] = sprintf( __( 'Mark as %s', 'journeyline' ), strtolower( $label ) );
		}
		return $actions;
	}

	/**
	 * Apply a bulk status change.
	 *
	 * @param string $redirect Where to go back to.
	 * @param string $action   Action.
	 * @param array  $ids      Enquiries.
	 * @return string
	 */
	public static function bulk( $redirect, $action, $ids ) {
		if ( 0 !== strpos( $action, 'journeyline_mark_' ) ) {
			return $redirect;
		}
		$status = substr( $action, strlen( 'journeyline_mark_' ) );
		foreach ( (array) $ids as $id ) {
			if ( current_user_can( 'edit_post', (int) $id ) ) {
				self::set_status( (int) $id, $status );
			}
		}
		return $redirect;
	}

	/**
	 * "Download CSV" beside the list's filters.
	 *
	 * @param string $which top or bottom.
	 */
	public static function export_button( $which ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' !== $which || ! $screen || 'edit-' . Enquiries::TYPE !== $screen->id ) {
			return;
		}
		$status = isset( $_GET['journeyline_status'] ) ? sanitize_key( wp_unslash( $_GET['journeyline_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$url    = wp_nonce_url( add_query_arg( array( 'action' => 'journeyline_enquiries_csv', 'journeyline_status' => $status ), admin_url( 'admin-post.php' ) ), 'journeyline_enquiries_csv' );
		echo '<div class="alignleft actions"><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download CSV', 'journeyline' ) . '</a></div>';
	}

	/**
	 * The CSV download: the enquiries shown in the list.
	 */
	public static function csv() {
		check_admin_referer( 'journeyline_enquiries_csv' );
		if ( ! current_user_can( Plugin::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ) );
		}
		$status = isset( $_GET['journeyline_status'] ) ? sanitize_key( wp_unslash( $_GET['journeyline_status'] ) ) : '';
		$args   = array( 'post_type' => Enquiries::TYPE, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' );
		if ( isset( self::statuses()[ $status ] ) ) {
			$args = array_merge( $args, self::status_query( $status ) );
		}
		$fields = Enquiries::fields();
		$head   = array( __( 'Received', 'journeyline' ), __( 'Status', 'journeyline' ), __( 'Handled by', 'journeyline' ), __( 'Came from', 'journeyline' ), __( 'First page', 'journeyline' ), __( 'Form', 'journeyline' ) );
		foreach ( $fields as $f ) {
			$head[] = $f[0];
		}
		$head[] = __( 'Other details', 'journeyline' );
		$rows   = array( $head );
		foreach ( get_posts( $args ) as $id ) {
			$data  = (array) get_post_meta( $id, 'jrnl_data', true );
			$src   = (array) get_post_meta( $id, 'jrnl_source', true );
			$owner = get_userdata( (int) get_post_meta( $id, 'jrnl_owner', true ) );
			$row   = array( get_the_date( 'Y-m-d H:i', $id ), self::statuses()[ self::status( $id ) ], $owner ? $owner->display_name : '', self::source_label( $src ), (string) ( $src['landing'] ?? '' ), (string) get_post_meta( $id, 'jrnl_form', true ) );
			foreach ( array_keys( $fields ) as $k ) {
				$v     = $data[ $k ] ?? '';
				$row[] = in_array( $k, array( 'trip', 'departure' ), true ) && $v ? get_the_title( (int) $v ) : (string) $v;
			}
			$extra = array();
			foreach ( (array) get_post_meta( $id, 'jrnl_details', true ) as $label => $value ) {
				$extra[] = $label . ': ' . ( is_array( $value ) ? implode( ', ', $value ) : $value );
			}
			$row[]  = implode( '; ', $extra );
			$rows[] = $row;
		}
		self::send_csv( 'enquiries-' . wp_date( 'Y-m-d' ) . '.csv', $rows );
	}

	/**
	 * Send rows as a CSV download, safe to open in a spreadsheet.
	 *
	 * @param string $name File name.
	 * @param array  $rows Rows.
	 */
	public static function send_csv( $name, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a byte-order mark, so spreadsheets read UTF-8.
		foreach ( $rows as $row ) {
			// A cell starting with = + - or @ would run as a formula in a spreadsheet.
			fputcsv( $out, array_map( static fn( $c ) => preg_match( '/^[=+\-@\t\r]/', (string) $c ) ? "'" . $c : (string) $c, $row ), ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
		exit;
	}

	/**
	 * The inbox's few styles, on enquiry screens only.
	 */
	public static function styles() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ( 'dashboard' === $screen->id || in_array( $screen->post_type, array( Enquiries::TYPE, Content_Types::DEPARTURE ), true ) ) ) {
			wp_enqueue_style( 'journeyline-admin', URL . 'assets/admin.css', array(), VERSION );
		}
	}

	/**
	 * The number of new enquiries beside "Enquiries" in the menu.
	 */
	public static function bubble() {
		global $submenu;
		$parent = 'edit.php?post_type=' . Content_Types::TRIP;
		if ( empty( $submenu[ $parent ] ) || ! current_user_can( Plugin::CAP ) ) {
			return;
		}
		$n = self::count( 'new' );
		if ( ! $n ) {
			return;
		}
		foreach ( $submenu[ $parent ] as $i => $item ) {
			if ( 'edit.php?post_type=' . Enquiries::TYPE === ( $item[2] ?? '' ) ) {
				$submenu[ $parent ][ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . esc_html( number_format_i18n( $n ) ) . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- adding the count, as WordPress does for comments.
			}
		}
	}
}
