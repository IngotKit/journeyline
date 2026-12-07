<?php
/**
 * Emails in the business's brand: logo, colours and fonts from Journeyline, then Settings, then Brand, with the plain text
 * inside too, for mail apps that prefer it. Journeyline and its add-ons send every guest and team
 * email through here. "Plain text" on the Brand screen sends them as before.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an email, designed or plain.
 */
final class Email {

	/**
	 * The plain-text copy for the email being sent.
	 *
	 * @var string
	 */
	private static $alt = '';

	/**
	 * Send an email. Same as wp_mail(), with a few extras.
	 *
	 * @param string|string[] $to      Recipient(s).
	 * @param string          $subject Subject.
	 * @param string          $text    The message as plain text: paragraphs between blank lines.
	 * @param string|string[] $headers Headers, as for wp_mail().
	 * @param string[]        $files   Attachments.
	 * @param array           $args    Optional: 'button' => array( label, url ) turns a line holding
	 *                                 just that address into a button with the label; 'plain' =>
	 *                                 true sends this one as plain text.
	 * @return bool Whether WordPress handed it to the mail server.
	 */
	public static function send( $to, $subject, $text, $headers = array(), $files = array(), $args = array() ) {
		self::sender( true );
		$ok = self::deliver( $to, $subject, $text, $headers, $files, $args );
		self::sender( false );
		return $ok;
	}

	/**
	 * While Journeyline sends, use the business name as the sender's name (in place of WordPress's
	 * "WordPress") and the "Send emails from" address, if set. Low priority, so a mail plugin that
	 * sets its own sender still wins.
	 *
	 * @param bool $on Add (true) or remove (false) the filters.
	 */
	public static function sender( $on ) {
		$fn = $on ? 'add_filter' : 'remove_filter';
		$fn( 'wp_mail_from_name', array( __CLASS__, 'from_name' ), 5 );
		$fn( 'wp_mail_from', array( __CLASS__, 'from_address' ), 5 );
	}

	/**
	 * The sender's name: the business name, or the site title, unless something else has set one.
	 *
	 * @param string $name Name so far.
	 * @return string
	 */
	public static function from_name( $name ) {
		if ( 'WordPress' !== $name ) {
			return $name;
		}
		$own = trim( (string) Settings::get( 'company_name' ) );
		$own = '' !== $own ? $own : Seo::plain( get_bloginfo( 'name' ) );
		return '' !== $own ? $own : $name;
	}

	/**
	 * The sender's address: "Send emails from", when set.
	 *
	 * @param string $address Address so far.
	 * @return string
	 */
	public static function from_address( $address ) {
		$own = (string) Settings::get( 'from_email' );
		return is_email( $own ) ? $own : $address;
	}

	/**
	 * Send, as HTML with a plain-text copy unless asked for plain text.
	 *
	 * @param string|string[] $to      Recipient(s).
	 * @param string          $subject Subject.
	 * @param string          $text    The message as plain text.
	 * @param string|string[] $headers Headers.
	 * @param string[]        $files   Attachments.
	 * @param array           $args    See send().
	 * @return bool
	 */
	private static function deliver( $to, $subject, $text, $headers, $files, $args ) {
		$text    = (string) $text;
		$headers = is_array( $headers ) ? $headers : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) ) );
		if ( ! empty( $args['plain'] ) || 'plain' === ( Brand::get()['emails'] ?? 'designed' ) || self::is_html( $headers ) ) {
			return wp_mail( $to, $subject, $text, $headers, $files );
		}
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		self::$alt = $text;
		add_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ) );
		$ok = wp_mail( $to, $subject, self::html( $subject, $text, $args ), $headers, $files );
		remove_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ) );
		self::$alt = '';
		global $phpmailer;
		if ( is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
			$phpmailer->AltBody = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property. WordPress reuses the mailer, so the next email doesn't carry this text.
		}
		return $ok;
	}

	/**
	 * Put the plain text in as the alternative body.
	 *
	 * @param object $mailer PHPMailer.
	 */
	public static function alt_body( $mailer ) {
		if ( '' !== self::$alt && property_exists( $mailer, 'AltBody' ) ) {
			$mailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
		}
	}

	/**
	 * Whether the headers already make it an HTML email (the caller built its own).
	 *
	 * @param string[] $headers Headers.
	 * @return bool
	 */
	private static function is_html( $headers ) {
		foreach ( $headers as $h ) {
			if ( preg_match( '#^content-type:\s*text/html#i', trim( (string) $h ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The designed email: a table layout that mail apps (Gmail, Outlook, Apple Mail) all show well.
	 *
	 * @param string $subject Subject, used as the page title and hidden preview text.
	 * @param string $text    Plain text.
	 * @param array  $args    See send().
	 * @return string HTML.
	 */
	public static function html( $subject, $text, $args = array() ) {
		$b      = Brand::get();
		$ink    = Brand::hex( $b['ink'] ) ?: '#1d1d1b';
		$bg     = Brand::hex( $b['bg'] ) ?: '#ffffff';
		$soft   = Brand::hex( $b['soft'] ) ?: '#f4f4f2';
		$line   = Brand::hex( $b['line'] ) ?: '#dddddd';
		$muted  = Brand::hex( $b['muted'] ) ?: '#666666';
		$accent = Brand::hex( $b['accent'] ) ?: $ink;
		$on     = Brand::hex( $b['accent_text'] ) ?: '#ffffff';
		$hi     = Brand::hex( $b['highlight'] ) ?: $accent;
		$body   = Brand::resolve_font( (string) $b['body_font'] ) ?: 'Arial, sans-serif';
		$head   = Brand::resolve_font( (string) $b['heading_font'] ) ?: $body;
		$radius = absint( $b['radius'] );
		$button = isset( $args['button'][0], $args['button'][1] ) && '' !== (string) $args['button'][1] ? array( (string) $args['button'][0], (string) $args['button'][1] ) : null;

		// The text: paragraphs between blank lines, line breaks kept, web addresses made into links.
		$text  = str_replace( "\r\n", "\n", (string) $text );
		$paras = preg_split( "/\n{2,}/", trim( $text ) );
		$html  = '';
		$used  = false;
		foreach ( $paras as $p ) {
			$p = trim( $p );
			if ( '' === $p ) {
				continue;
			}
			if ( $button && ! $used && $p === $button[1] ) {
				$html .= self::button( $button, $accent, $on, $radius, $body );
				$used  = true;
				continue;
			}
			$lines = explode( "\n", $p );
			if ( $button && ! $used ) {
				// A paragraph ending in the button's address: the words stay, the address becomes the button.
				$last = trim( (string) end( $lines ) );
				if ( $last === $button[1] && count( $lines ) > 1 ) {
					array_pop( $lines );
					$html .= self::para( implode( "\n", $lines ), $ink, $accent ) . self::button( $button, $accent, $on, $radius, $body );
					$used  = true;
					continue;
				}
			}
			$html .= self::para( $p, $ink, $accent );
		}

		$logo = $b['logo'] ? '<img src="' . esc_url( $b['logo'] ) . '" alt="' . esc_attr( $b['name'] ) . '" height="44" style="display:block;height:44px;width:auto;max-width:240px;border:0">' : '<span style="font-family:' . esc_attr( $head ) . ';font-size:22px;color:' . esc_attr( $ink ) . '">' . esc_html( $b['name'] ) . '</span>';
		$foot = array( esc_html( $b['name'] ) );
		$addr = trim( (string) Settings::get( 'company_address' ) );
		if ( '' !== $addr ) {
			$foot[] = esc_html( preg_replace( '/\s*\n\s*/', ', ', $addr ) );
		}
		$foot[] = '<a href="' . esc_url( home_url( '/' ) ) . '" style="color:' . esc_attr( $muted ) . '">' . esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a>';
		$pre    = wp_html_excerpt( preg_replace( '/\s+/', ' ', $text ), 110, '…' );

		$out  = '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>' . esc_html( $subject ) . '</title></head>';
		$out .= '<body style="margin:0;padding:0;background:' . esc_attr( $soft ) . ';">';
		$out .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . esc_html( $pre ) . '</div>';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . esc_attr( $soft ) . ';"><tr><td align="center" style="padding:28px 12px;">';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:' . esc_attr( $bg ) . ';border-radius:' . $radius . 'px;border:1px solid ' . esc_attr( $line ) . ';">';
		$out .= '<tr><td style="padding:26px 32px 18px;border-bottom:2px solid ' . esc_attr( $hi ) . ';">' . $logo . '</td></tr>';
		$out .= '<tr><td style="padding:26px 32px 30px;font-family:' . esc_attr( $body ) . ';font-size:16px;line-height:1.6;color:' . esc_attr( $ink ) . ';">' . $html . '</td></tr>';
		$out .= '</table>';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;"><tr><td style="padding:16px 32px;font-family:' . esc_attr( $body ) . ';font-size:13px;line-height:1.5;color:' . esc_attr( $muted ) . ';text-align:center;">' . implode( ' · ', $foot ) . '</td></tr></table>';
		$out .= '</td></tr></table></body></html>';
		/**
		 * Change a designed email before it is sent.
		 *
		 * @param string $out  HTML.
		 * @param string $text The plain text it was made from.
		 * @param array  $args Extras (button).
		 */
		return (string) apply_filters( 'journeyline_email_html', $out, $text, $args );
	}

	/**
	 * One paragraph: escaped, line breaks kept, web and email addresses linked.
	 *
	 * @param string $p      Text.
	 * @param string $ink    Text colour.
	 * @param string $accent Link colour.
	 * @return string HTML.
	 */
	private static function para( $p, $ink, $accent ) {
		$h = make_clickable( esc_html( $p ) );
		$h = str_replace( '<a href=', '<a style="color:' . esc_attr( $accent ) . ';word-break:break-all" href=', $h );
		return '<p style="margin:0 0 16px;color:' . esc_attr( $ink ) . ';">' . nl2br( $h, false ) . '</p>';
	}

	/**
	 * A button that works in every mail app (a padded link inside a table cell).
	 *
	 * @param array  $button Label, address.
	 * @param string $accent Background.
	 * @param string $on     Text colour.
	 * @param int    $radius Corners.
	 * @param string $font   Font.
	 * @return string HTML.
	 */
	private static function button( $button, $accent, $on, $radius, $font ) {
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 20px;"><tr><td style="background:' . esc_attr( $accent ) . ';border-radius:' . absint( $radius ) . 'px;">'
			. '<a href="' . esc_url( $button[1] ) . '" style="display:inline-block;padding:13px 24px;font-family:' . esc_attr( $font ) . ';font-size:16px;font-weight:600;line-height:1.2;color:' . esc_attr( $on ) . ';text-decoration:none;border-radius:' . absint( $radius ) . 'px;">' . esc_html( $button[0] ) . '</a></td></tr></table>';
	}
}
