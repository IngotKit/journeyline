<?php
/**
 * Brand: the business's logo, colours, fonts and corners, set once (Journeyline, then Settings, then Brand) and used by
 * everything Journeyline makes: blocks, the printable itinerary, guest pages and emails.
 *
 * Until something is saved on the Brand screen, Journeyline's own standard design is used (deep
 * teal, terracotta and cream, the device's own font). The screen can copy the theme's colours, fonts
 * and logo in one click (theme.json settings.custom.journeyline first, then the theme's own styles).
 * The `journeyline_brand` filter can change the result.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * Works out the brand and prints it as CSS custom properties.
 */
final class Brand {

	const OPTION = 'journeyline_brand';
	const PAGE   = 'journeyline-brand';

	/**
	 * Journeyline's standard design, used for anything not set on the Brand screen.
	 */
	const STANDARD = array(
		'ink'       => '#1a2b2a',
		'bg'        => '#ffffff',
		'soft'      => '#f6efe4',
		'accent'    => '#123c3a',
		'highlight' => '#a84e2b',
	);

	/**
	 * The worked-out brand for this request.
	 *
	 * @var array|null
	 */
	private static $brand = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front' ), 30 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'forget' ) );
		add_action( 'admin_post_journeyline_brand_theme', array( __CLASS__, 'copy_theme' ) );
	}

	/**
	 * What can be set, with its kind: logo, colour, font, corners or email.
	 *
	 * @return array key => array( label, kind, help )
	 */
	public static function fields() {
		return array(
			'logo'         => array( __( 'Logo', 'journeyline' ), 'logo', __( 'For the printable itinerary, guest pages and emails. A wide logo about 400 pixels across works best.', 'journeyline' ) ),
			'logo_light'   => array( __( 'Logo on dark backgrounds', 'journeyline' ), 'logo', __( 'Optional: a light version, used where the background is dark.', 'journeyline' ) ),
			'ink'          => array( __( 'Text', 'journeyline' ), 'colour', '' ),
			'bg'           => array( __( 'Background', 'journeyline' ), 'colour', '' ),
			'soft'         => array( __( 'Soft background', 'journeyline' ), 'colour', __( 'For panels and highlighted boxes.', 'journeyline' ) ),
			'accent'       => array( __( 'Buttons and links', 'journeyline' ), 'colour', '' ),
			'accent_text'  => array( __( 'Text on buttons', 'journeyline' ), 'colour', __( 'Leave empty and Journeyline picks white or your text colour, whichever reads better.', 'journeyline' ) ),
			'highlight'    => array( __( 'Small touches', 'journeyline' ), 'colour', __( 'Day numbers, rules and small labels. Leave empty to use the button colour.', 'journeyline' ) ),
			'heading_font' => array( __( 'Headings font', 'journeyline' ), 'font', '' ),
			'body_font'    => array( __( 'Text font', 'journeyline' ), 'font', '' ),
			'corners'      => array( __( 'Corners', 'journeyline' ), 'corners', '' ),
			'emails'       => array( __( 'Emails', 'journeyline' ), 'emails', __( 'Designed emails carry your logo and colours, with a plain-text copy inside for mail apps that prefer it.', 'journeyline' ) ),
		);
	}

	/**
	 * Saved choices on the Brand screen.
	 *
	 * @return array
	 */
	public static function saved() {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array( 'logo' => 0, 'logo_light' => 0, 'ink' => '', 'bg' => '', 'soft' => '', 'accent' => '', 'accent_text' => '', 'highlight' => '', 'heading_font' => '', 'body_font' => '', 'corners' => '', 'emails' => 'designed' )
		);
	}

	/**
	 * Corner choices: label and radius in pixels.
	 *
	 * @return array
	 */
	public static function corners() {
		return array(
			'square' => array( __( 'Square', 'journeyline' ), 0 ),
			'soft'   => array( __( 'Softly rounded', 'journeyline' ), 8 ),
			'round'  => array( __( 'Round', 'journeyline' ), 18 ),
		);
	}

	/**
	 * Fonts to choose from: the ones the theme and the Font Library put on the site, then two that
	 * every device has.
	 *
	 * @return array slug => array( name, CSS font-family )
	 */
	public static function fonts() {
		$out  = array();
		$fams = function_exists( 'wp_get_global_settings' ) ? (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) : array();
		foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
			foreach ( (array) ( $fams[ $origin ] ?? array() ) as $f ) {
				$list = self::font_list( $f['fontFamily'] ?? '' );
				if ( ! empty( $f['slug'] ) && '' !== $list && ! isset( $out[ $f['slug'] ] ) ) {
					$out[ (string) $f['slug'] ] = array( (string) ( $f['name'] ?? $f['slug'] ), $list );
				}
			}
		}
		$out['jl-system-sans']  = array( __( 'System sans-serif (the device\'s own)', 'journeyline' ), 'system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif' );
		$out['jl-system-serif'] = array( __( 'Georgia (serif)', 'journeyline' ), 'Georgia, "Iowan Old Style", "Times New Roman", serif' );
		return $out;
	}

	/**
	 * The brand, worked out. Colours are hex, fonts are CSS font-family values, logos are URLs.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$brand ) {
			return self::$brand;
		}
		$saved = self::saved();
		$from  = array();
		$pick  = function ( $key, $fallback ) use ( $saved, &$from ) {
			if ( '' !== (string) ( $saved[ $key ] ?? '' ) && 0 !== $saved[ $key ] ) {
				$from[ $key ] = 'yours';
				return $saved[ $key ];
			}
			$from[ $key ] = 'standard';
			return $fallback;
		};
		$std = self::STANDARD;

		$fonts = self::fonts();
		$font  = function ( $v ) use ( $fonts ) {
			if ( isset( $fonts[ $v ] ) ) {
				return $fonts[ $v ][1];
			}
			return self::resolve_font( (string) $v );
		};

		$ink    = self::hex( $pick( 'ink', $std['ink'] ) ) ?: $std['ink'];
		$bg     = self::hex( $pick( 'bg', $std['bg'] ) ) ?: $std['bg'];
		$accent = self::hex( $pick( 'accent', $std['accent'] ) ) ?: $std['accent'];
		$custom = array_filter( array_intersect_key( $saved, array_flip( array( 'ink', 'bg', 'accent' ) ) ) ); // Own main colours: the soft and small-touch colours follow them.
		$b      = array(
			'name'         => (string) ( Settings::get( 'company_name' ) ?: wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'logo'         => self::logo_url( $pick( 'logo', '' ) ),
			'logo_light'   => self::logo_url( $pick( 'logo_light', '' ) ),
			'ink'          => $ink,
			'bg'           => $bg,
			'soft'         => self::hex( $pick( 'soft', '' ) ) ?: ( $custom ? self::mix( $ink, $bg, .05 ) : $std['soft'] ),
			'line'         => self::mix( $ink, $bg, .16 ),
			'muted'        => self::mix( $ink, $bg, .72 ),
			'accent'       => $accent,
			'accent_text'  => self::hex( $pick( 'accent_text', '' ) ) ?: ( self::contrast( '#ffffff', $accent ) >= 4.5 ? '#ffffff' : $ink ),
			'highlight'    => self::hex( $pick( 'highlight', '' ) ) ?: ( $custom ? $accent : $std['highlight'] ),
			'heading_font' => $font( $pick( 'heading_font', '' ) ) ?: '',
			'body_font'    => $font( $pick( 'body_font', '' ) ) ?: '',
			'radius'       => 8,
			'emails'       => 'plain' === $saved['emails'] ? 'plain' : 'designed',
		);
		$system             = $fonts['jl-system-sans'][1];
		$b['body_font']     = $b['body_font'] ?: $system;
		$b['heading_font']  = $b['heading_font'] ?: $b['body_font'];
		$corners            = self::corners();
		$c                  = (string) $pick( 'corners', 'soft' );
		$b['radius']        = isset( $corners[ $c ] ) ? $corners[ $c ][1] : 8;
		$b['from']          = $from;
		/**
		 * Change the brand Journeyline uses everywhere. Colours are hex values, fonts CSS font-family
		 * values, logos URLs, radius pixels.
		 *
		 * @param array $brand Brand.
		 */
		self::$brand = (array) apply_filters( 'journeyline_brand', $b );
		return self::$brand;
	}

	/**
	 * Forget the worked-out brand (after saving).
	 */
	public static function forget() {
		self::$brand = null;
	}

	/**
	 * What the theme says: its theme.json settings.custom.journeyline first, then its own styles.
	 * Only used when someone presses "Use my theme's colours, fonts and logo" on the Brand screen.
	 *
	 * @return array Same keys as the Brand screen; values not yet resolved.
	 */
	public static function from_theme() {
		$out = array();
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$st             = (array) wp_get_global_styles();
			$out['ink']     = $st['color']['text'] ?? '';
			$out['bg']      = $st['color']['background'] ?? '';
			$out['accent']  = $st['elements']['button']['color']['background'] ?? ( $st['elements']['link']['color']['text'] ?? '' );
			$out['accent_text']  = $st['elements']['button']['color']['text'] ?? '';
			$out['body_font']    = $st['typography']['fontFamily'] ?? '';
			$out['heading_font'] = $st['elements']['heading']['typography']['fontFamily'] ?? ( $st['elements']['h1']['typography']['fontFamily'] ?? '' );
			$custom              = (array) wp_get_global_settings( array( 'custom', 'journeyline' ) );
			foreach ( array( 'logo' => 'logo', 'logoLight' => 'logo_light', 'ink' => 'ink', 'bg' => 'bg', 'soft' => 'soft', 'accent' => 'accent', 'accentText' => 'accent_text', 'highlight' => 'highlight', 'headingFont' => 'heading_font', 'bodyFont' => 'body_font', 'corners' => 'corners' ) as $k => $key ) {
				if ( isset( $custom[ $k ] ) && '' !== (string) $custom[ $k ] ) {
					$out[ $key ] = (string) $custom[ $k ];
				}
			}
		}
		if ( empty( $out['logo'] ) ) {
			$out['logo'] = (int) get_option( 'site_logo' ) ?: (int) get_theme_mod( 'custom_logo' );
		}
		return array_filter(
			$out,
			function ( $v ) {
				return '' !== (string) $v && 0 !== $v && 'currentColor' !== $v && 'inherit' !== $v;
			}
		);
	}

	/**
	 * A colour as hex: from hex, a theme palette reference (var:preset|color|x or var(--wp--preset--color--x)).
	 *
	 * @param mixed $v Value.
	 * @return string Hex, or '' when it can't be worked out.
	 */
	public static function hex( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v ) ) {
			if ( 4 === strlen( $v ) ) {
				$v = '#' . $v[1] . $v[1] . $v[2] . $v[2] . $v[3] . $v[3];
			}
			return strtolower( $v );
		}
		$slug = '';
		if ( preg_match( '/^var:preset\|color\|([a-z0-9-]+)$/i', $v, $m ) || preg_match( '/^var\(--wp--preset--color--([a-z0-9-]+)\)$/i', $v, $m ) ) {
			$slug = $m[1];
		}
		if ( '' === $slug || ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}
		$pal = (array) wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
			foreach ( (array) ( $pal[ $origin ] ?? array() ) as $c ) {
				if ( ( $c['slug'] ?? '' ) === $slug ) {
					return self::hex( $c['color'] ?? '' );
				}
			}
		}
		return '';
	}

	/**
	 * A font as a CSS font-family value: from a theme preset reference, or as given.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function resolve_font( $v ) {
		$v = trim( $v );
		if ( preg_match( '/^var:preset\|font-family\|([a-z0-9-]+)$/i', $v, $m ) || preg_match( '/^var\(--wp--preset--font-family--([a-z0-9-]+)\)$/i', $v, $m ) ) {
			$fonts = self::fonts();
			return isset( $fonts[ $m[1] ] ) ? self::font_list( $fonts[ $m[1] ][1] ) : '';
		}
		return self::font_list( $v );
	}

	/**
	 * A font-family list that is safe in CSS: names, names in quotes, or custom properties, with
	 * commas between. Anything else, from a theme as much as from a person, gives ''.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function font_list( $v ) {
		$v    = is_scalar( $v ) ? trim( (string) preg_replace( '/\s+/', ' ', (string) $v ) ) : '';
		$name = '[\p{L}\p{N}_ .-]+';
		$one  = '(?:"' . $name . '"|\'' . $name . '\'|' . $name . '|var\(--[A-Za-z0-9_-]+\))';
		return preg_match( '/^' . $one . '(?: ?, ?' . $one . ')*$/u', $v ) ? $v : '';
	}

	/**
	 * Add CSS to a stylesheet, without any markup that could close its style element.
	 *
	 * @param string $handle Stylesheet.
	 * @param string $css    CSS, its values already checked.
	 */
	public static function add_css( $handle, $css ) {
		wp_add_inline_style( $handle, wp_strip_all_tags( $css ) );
	}

	/**
	 * A logo's address: an attachment ID, a URL, or a path inside the theme.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function logo_url( $v ) {
		if ( is_numeric( $v ) && (int) $v > 0 ) {
			return (string) wp_get_attachment_image_url( (int) $v, 'medium_large' );
		}
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '#^https?://#', $v ) ) {
			return esc_url_raw( $v );
		}
		return get_theme_file_uri( ltrim( $v, '/' ) );
	}

	/**
	 * Mix two hex colours: $amount of $a over $b.
	 *
	 * @param string $a      Hex.
	 * @param string $b      Hex.
	 * @param float  $amount 0 to 1.
	 * @return string Hex.
	 */
	public static function mix( $a, $b, $amount ) {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		$o = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= sprintf( '%02x', (int) round( $x[ $i ] * $amount + $y[ $i ] * ( 1 - $amount ) ) );
		}
		return $o;
	}

	/**
	 * Hex to red, green, blue.
	 *
	 * @param string $hex Hex.
	 * @return int[]
	 */
	private static function rgb( $hex ) {
		$hex = ltrim( self::hex( $hex ) ?: '#000000', '#' );
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Contrast ratio between two colours (WCAG).
	 *
	 * @param string $a Hex.
	 * @param string $b Hex.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$l = function ( $hex ) {
			$c = array_map(
				function ( $v ) {
					$v /= 255;
					return $v <= .03928 ? $v / 12.92 : pow( ( $v + .055 ) / 1.055, 2.4 );
				},
				self::rgb( $hex )
			);
			return .2126 * $c[0] + .7152 * $c[1] + .0722 * $c[2];
		};
		$x = $l( $a );
		$y = $l( $b );
		return ( max( $x, $y ) + .05 ) / ( min( $x, $y ) + .05 );
	}

	/**
	 * The brand as CSS custom properties, for Journeyline's own pages (printable itinerary, guest
	 * pages) and add-ons. Every value is checked, so the result is safe inside a style element.
	 *
	 * @param string $selector Where the properties go.
	 * @return string CSS.
	 */
	public static function css( $selector = ':root' ) {
		$b    = self::get();
		$vars = array(
			'ink'          => $b['ink'],
			'bg'           => $b['bg'],
			'soft'         => $b['soft'],
			'line'         => $b['line'],
			'muted'        => $b['muted'],
			'accent'       => $b['accent'],
			'accent-text'  => $b['accent_text'],
			'highlight'    => $b['highlight'],
		);
		$css = '';
		foreach ( $vars as $k => $v ) {
			$v = self::hex( $v );
			if ( $v ) {
				$css .= '--jl-brand-' . $k . ':' . $v . ';';
			}
		}
		foreach ( array( 'heading' => $b['heading_font'], 'body' => $b['body_font'] ) as $k => $v ) {
			$v = self::resolve_font( (string) $v );
			if ( $v ) {
				$css .= '--jl-brand-' . $k . '-font:' . $v . ';';
			}
		}
		$css .= '--jl-brand-radius:' . absint( $b['radius'] ) . 'px;';
		return $selector . '{' . $css . '}';
	}

	/**
	 * The theme's font files, for Journeyline's own pages, so they use the same fonts as the site.
	 */
	public static function print_fonts() {
		if ( function_exists( 'wp_print_font_faces' ) ) {
			wp_print_font_faces();
		}
	}

	/**
	 * On the site's pages, the blocks already follow the theme. Only what was changed on the Brand
	 * screen (or by the theme for Journeyline) is applied to them.
	 */
	public static function front() {
		if ( ! wp_style_is( 'journeyline', 'registered' ) ) {
			return;
		}
		$b    = self::get();
		$from = $b['from'];
		$own  = function ( $key ) use ( $from ) {
			return 'yours' === ( $from[ $key ] ?? '' );
		};
		// On .jl too: the blocks' stylesheet sets its own defaults there, which would hide :root.
		$radius = absint( $b['radius'] );
		$css    = ':root,.jl,.jla-dialog{--jl-radius:' . $radius . 'px;--jl-pill:' . ( $radius ? '999px' : '0' ) . ';--jl-accent:' . self::hex( $b['accent'] ) . ';}';
		if ( $own( 'accent' ) || $own( 'accent_text' ) ) {
			$css .= '.jl .wp-element-button,.jl .jl-submit,.jl-bar-talk,.jla-dialog .jl-submit{background-color:' . self::hex( $b['accent'] ) . ';color:' . self::hex( $b['accent_text'] ) . ';}';
		}
		$body = self::resolve_font( (string) $b['body_font'] );
		if ( $own( 'body_font' ) && '' !== $body ) {
			$css .= '.jl,.jl :is(input,select,textarea,button),.jla-dialog{font-family:' . $body . ';}';
		}
		$heading = self::resolve_font( (string) $b['heading_font'] );
		if ( $own( 'heading_font' ) && '' !== $heading ) {
			$css .= '.jl :is(h2,h3,h4,.jl-alerts-title),.jla-dialog .jl-alerts-title{font-family:' . $heading . ';}';
		}
		self::add_css( 'journeyline', $css );
	}

	/**
	 * The logo as an image, or the business name as a word mark.
	 *
	 * @param string $class CSS class.
	 * @param bool   $light The light logo, for dark backgrounds, when there is one.
	 * @return string HTML.
	 */
	public static function logo_html( $class = 'jl-brand-logo', $light = false ) {
		$b   = self::get();
		$src = $light && $b['logo_light'] ? $b['logo_light'] : $b['logo'];
		if ( $src ) {
			return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" alt="' . esc_attr( $b['name'] ) . '">';
		}
		return '<span class="' . esc_attr( $class ) . ' jl-brand-wordmark">' . esc_html( $b['name'] ) . '</span>';
	}

	/* ---------- The Brand screen ---------- */

	/**
	 * Menu entry under Trips.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . Content_Types::TRIP, __( 'Brand', 'journeyline' ), __( 'Brand', 'journeyline' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * The option.
	 */
	public static function register() {
		register_setting( self::PAGE, self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => array() ) );
	}

	/**
	 * Clean what was sent.
	 *
	 * @param mixed $in Raw values.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		$fonts = self::fonts();
		foreach ( self::fields() as $key => $f ) {
			$v = $in[ $key ] ?? '';
			switch ( $f[1] ) {
				case 'logo':
					$out[ $key ] = self::clean_logo( $v );
					break;
				case 'colour':
					$out[ $key ] = (string) sanitize_hex_color( (string) $v );
					break;
				case 'font':
					$out[ $key ] = isset( $fonts[ (string) $v ] ) ? (string) $v : '';
					break;
				case 'corners':
					$out[ $key ] = isset( self::corners()[ (string) $v ] ) ? (string) $v : '';
					break;
				case 'emails':
					$out[ $key ] = 'plain' === $v ? 'plain' : 'designed';
					break;
			}
		}
		return $out;
	}

	/**
	 * A logo value: a Media Library ID, or an image path inside the theme (copied from the theme).
	 *
	 * @param mixed $v Value.
	 * @return int|string
	 */
	private static function clean_logo( $v ) {
		if ( is_numeric( $v ) ) {
			return absint( $v );
		}
		$v = ltrim( (string) $v, '/' );
		return preg_match( '#^[\w./-]+\.(png|jpe?g|gif|webp|svg)$#i', $v ) && false === strpos( $v, '..' ) && file_exists( get_theme_file_path( $v ) ) ? $v : 0;
	}

	/**
	 * "Use my theme's colours, fonts and logo": saves what the theme has, as if chosen on the screen.
	 */
	public static function copy_theme() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'journeyline' ), 403 );
		}
		check_admin_referer( 'journeyline_brand_theme' );
		$theme = self::from_theme();
		$fonts = self::fonts();
		$in    = self::saved();
		foreach ( array( 'ink', 'bg', 'soft', 'accent', 'accent_text', 'highlight' ) as $k ) {
			$in[ $k ] = self::hex( $theme[ $k ] ?? '' );
		}
		foreach ( array( 'heading_font', 'body_font' ) as $k ) {
			$fam      = self::resolve_font( (string) ( $theme[ $k ] ?? '' ) );
			$in[ $k ] = '';
			foreach ( $fonts as $slug => $ff ) {
				if ( '' !== $fam && $ff[1] === $fam ) {
					$in[ $k ] = $slug;
					break;
				}
			}
		}
		foreach ( array( 'logo', 'logo_light', 'corners' ) as $k ) {
			$in[ $k ] = $theme[ $k ] ?? ( 'corners' === $k ? '' : 0 );
		}
		update_option( self::OPTION, self::sanitize( $in ) );
		wp_safe_redirect( add_query_arg( array( 'post_type' => Content_Types::TRIP, 'page' => self::PAGE, 'copied' => 1 ), admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Scripts and font files for the Brand screen.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		// The preview's look: the same custom properties as the real pages.
		wp_register_style( 'journeyline-brand-preview', false, array(), VERSION );
		wp_enqueue_style( 'journeyline-brand-preview' );
		self::add_css( 'journeyline-brand-preview', self::css( '.jl-brand-sample' ) . '.jl-brand-cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,26rem);gap:2rem;align-items:start}@media (max-width:1100px){.jl-brand-cols{grid-template-columns:minmax(0,1fr)}}.jl-brand-theme{display:inline-flex;align-items:center;gap:6px;color:#50575e}.jl-brand-sw{display:inline-block;width:16px;height:16px;border-radius:3px;border:1px solid rgba(0,0,0,.2);vertical-align:-3px}.jl-logo-box img{max-height:56px;width:auto;display:block;margin-bottom:6px;background:#f6f7f7;padding:6px;border-radius:4px}.jl-logo-box[data-for="jl-brand-logo_light"] img{background:#1d2327}.jl-brand-preview{position:sticky;top:46px;border:1px solid #dcdcde;border-radius:6px;overflow:hidden;background:#fff}.jl-brand-preview h2{font-size:13px;margin:0;padding:10px 14px;border-bottom:1px solid #dcdcde;background:#f6f7f7}.jl-brand-sample{background:var(--jl-brand-bg);color:var(--jl-brand-ink);font:15px/1.55 var(--jl-brand-body-font);padding:20px}.jl-brand-sample .jl-brand-logo{max-height:44px;width:auto;display:block;margin-bottom:16px}.jl-brand-sample .jl-brand-wordmark{font:600 20px/1.2 var(--jl-brand-heading-font)}.jl-brand-sample .k{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--jl-brand-highlight);font-weight:600;margin:0 0 4px}.jl-brand-sample h3{font:400 28px/1.1 var(--jl-brand-heading-font);margin:0 0 8px;color:var(--jl-brand-ink)}.jl-brand-sample p{margin:0 0 12px}.jl-brand-sample .m{color:var(--jl-brand-muted);font-size:13px}.jl-brand-sample .box{background:var(--jl-brand-soft);border-radius:var(--jl-brand-radius);padding:12px 14px;margin:14px 0;border:1px solid var(--jl-brand-line)}.jl-brand-sample .day{display:grid;grid-template-columns:56px 1fr;gap:8px;padding:8px 0;border-top:1px solid var(--jl-brand-line)}.jl-brand-sample .day b{color:var(--jl-brand-highlight);font-size:12px;letter-spacing:.08em}.jl-brand-sample .day span{font-family:var(--jl-brand-heading-font);font-size:18px}.jl-brand-sample .btn{display:inline-block;background:var(--jl-brand-accent);color:var(--jl-brand-accent-text);border-radius:var(--jl-brand-radius);padding:10px 18px;font-weight:600;text-decoration:none}.jl-brand-sample a.l{color:var(--jl-brand-accent)}' );
		wp_enqueue_script( 'journeyline-brand', URL . 'assets/brand-admin.js', array( 'jquery', 'wp-color-picker' ), VERSION, true );
		wp_localize_script(
			'journeyline-brand',
			'JOURNEYLINE_BRAND',
			array(
				'choose' => __( 'Choose a logo', 'journeyline' ),
				'use'    => __( 'Use this logo', 'journeyline' ),
				'fonts'  => array_map(
					function ( $f ) {
						return $f[1];
					},
					self::fonts()
				),
			)
		);
		add_action( 'admin_print_styles', array( __CLASS__, 'print_fonts' ) );
	}

	/**
	 * The Brand screen: choices on the left, a preview on the right.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::saved();
		$theme = self::from_theme();
		$b     = self::get();
		$name  = self::OPTION;
		$fonts = self::fonts();
		$trip  = get_posts( array( 'post_type' => Content_Types::TRIP, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids' ) );

		echo '<div class="wrap jl-brand-screen"><h1>' . esc_html__( 'Brand', 'journeyline' ) . '</h1>';
		echo '<p class="description" style="max-width:52rem">' . esc_html__( 'Your logo, colours and fonts, set once for everything Journeyline makes: the printable itinerary, guest pages, emails and add-on screens, and the buttons and fonts of the blocks on your pages. Anything left empty uses Journeyline\'s standard design.', 'journeyline' ) . '</p>';
		settings_errors();
		if ( isset( $_GET['copied'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Your theme\'s colours, fonts and logo are now your brand. Change anything below.', 'journeyline' ) . '</p></div>';
		}
		$swatches = '';
		foreach ( array( 'ink', 'bg', 'soft', 'accent', 'highlight' ) as $k ) {
			$t = self::hex( $theme[ $k ] ?? '' );
			if ( $t ) {
				$swatches .= '<span class="jl-brand-sw" style="background:' . esc_attr( $t ) . '" title="' . esc_attr( $t ) . '"></span> ';
			}
		}
		if ( $swatches || ! empty( $theme['logo'] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jl-brand-copy"><input type="hidden" name="action" value="journeyline_brand_theme">';
			wp_nonce_field( 'journeyline_brand_theme' );
			echo '<p>' . wp_kses_post( $swatches ) . '<button type="submit" class="button">' . esc_html__( 'Use my theme\'s colours, fonts and logo', 'journeyline' ) . '</button> <span class="description">' . esc_html__( 'Fills in the choices below from your theme. You can change them afterwards.', 'journeyline' ) . '</span></p></form>';
		}
		echo '<div class="jl-brand-cols"><form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<table class="form-table" role="presentation">';
		foreach ( self::fields() as $key => $f ) {
			$id = 'jl-brand-' . $key;
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
			switch ( $f[1] ) {
				case 'logo':
					$img = $s[ $key ] ? ( is_numeric( $s[ $key ] ) ? wp_get_attachment_image( (int) $s[ $key ], 'medium', false ) : '<img src="' . esc_url( self::logo_url( $s[ $key ] ) ) . '" alt="">' ) : '';
					echo '<div class="jl-logo-box" data-for="' . esc_attr( $id ) . '">' . wp_kses_post( $img ) . '</div>';
					echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '">';
					echo '<button type="button" class="button jl-logo-pick" data-for="' . esc_attr( $id ) . '">' . esc_html__( 'Choose', 'journeyline' ) . '</button> ';
					echo '<button type="button" class="button-link jl-logo-clear" data-for="' . esc_attr( $id ) . '"' . ( $s[ $key ] ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'journeyline' ) . '</button>';
					break;
				case 'colour':
					echo '<input type="text" class="jl-colour" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '" data-key="' . esc_attr( $key ) . '" data-now="' . esc_attr( (string) $b[ $key ] ) . '">';
					if ( ! $s[ $key ] ) {
						/* translators: %s: colour code */
						echo '<p class="jl-brand-theme"><span class="jl-brand-sw" style="background:' . esc_attr( (string) $b[ $key ] ) . '"></span>' . esc_html( sprintf( __( 'Now: %s', 'journeyline' ), (string) $b[ $key ] ) ) . '</p>';
					}
					break;
				case 'font':
					$t     = $fonts['jl-system-sans'][1];
					$first = __( 'Standard (the device\'s own sans-serif)', 'journeyline' );
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" data-key="' . esc_attr( $key ) . '" data-now="' . esc_attr( $t ) . '"><option value="">' . esc_html( $first ) . '</option>';
					foreach ( $fonts as $slug => $ff ) {
						echo '<option value="' . esc_attr( $slug ) . '"' . selected( $s[ $key ], $slug, false ) . '>' . esc_html( $ff[0] ) . '</option>';
					}
					echo '</select>';
					break;
				case 'corners':
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" data-key="corners"><option value="">' . esc_html__( 'Softly rounded (standard)', 'journeyline' ) . '</option>';
					foreach ( self::corners() as $k => $c ) {
						echo '<option value="' . esc_attr( $k ) . '" data-px="' . esc_attr( (string) $c[1] ) . '"' . selected( $s[ $key ], $k, false ) . '>' . esc_html( $c[0] ) . '</option>';
					}
					echo '</select>';
					break;
				case 'emails':
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '"><option value="designed"' . selected( $s[ $key ], 'designed', false ) . '>' . esc_html__( 'Designed, with your logo and colours (recommended)', 'journeyline' ) . '</option><option value="plain"' . selected( $s[ $key ], 'plain', false ) . '>' . esc_html__( 'Plain text', 'journeyline' ) . '</option></select>';
					break;
			}
			if ( $f[2] ) {
				echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form>';

		// Preview: drawn with the same custom properties as the real pages (styles added in admin_assets), updated as you change things.
		echo '<div class="jl-brand-preview"><h2>' . esc_html__( 'Preview', 'journeyline' ) . '</h2>';
		echo '<div class="jl-brand-sample">' . wp_kses_post( self::logo_html() );
		echo '<p class="k">' . esc_html__( '12 days · Small group', 'journeyline' ) . '</p><h3>' . esc_html__( 'Your trip\'s name', 'journeyline' ) . '</h3>';
		echo '<p>' . esc_html__( 'A short summary of the journey, the way guests see it on the itinerary and in emails.', 'journeyline' ) . ' <a class="l" href="#">' . esc_html__( 'A link', 'journeyline' ) . '</a></p>';
		echo '<div class="day"><b>' . esc_html__( 'DAY 1', 'journeyline' ) . '</b><span>' . esc_html__( 'Arrive', 'journeyline' ) . '</span></div><div class="day"><b>' . esc_html__( 'DAY 2', 'journeyline' ) . '</b><span>' . esc_html__( 'Into the old city', 'journeyline' ) . '</span></div>';
		echo '<div class="box"><p class="m" style="margin:0">' . esc_html__( 'A soft panel, for notes and key details.', 'journeyline' ) . '</p></div>';
		echo '<a class="btn" href="#">' . esc_html__( 'Talk to us', 'journeyline' ) . '</a></div>';
		if ( $trip ) {
			echo '<p style="padding:0 20px 16px;margin:0"><a href="' . esc_url( Blocks::print_url( $trip[0] ) ) . '" target="_blank">' . esc_html__( 'See a printable itinerary (opens in a new tab)', 'journeyline' ) . '</a></p>';
		}
		if ( 'plain' !== $b['emails'] ) {
			$sample = __( 'Hello Sam,', 'journeyline' ) . "\n\n" . __( 'Thank you for asking about the trip. Here is the full itinerary, to read later or print:', 'journeyline' ) . "\n" . home_url( '/' ) . "\n\n" . __( 'Any questions, just reply to this email.', 'journeyline' );
			// The email's own entities are encoded once more, so the srcdoc attribute gives back exactly its HTML.
			echo '<h2>' . esc_html__( 'An email', 'journeyline' ) . '</h2><iframe title="' . esc_attr__( 'An email, as guests see it', 'journeyline' ) . '" srcdoc="' . esc_attr( str_replace( '&', '&amp;', Email::html( __( 'Your itinerary', 'journeyline' ), $sample, array( 'button' => array( __( 'Open the itinerary', 'journeyline' ), home_url( '/' ) ) ) ) ) ) . '" style="display:block;width:100%;height:460px;border:0" sandbox></iframe>';
		}
		echo '</div></div></div>';
	}
}
