<?php
/**
 * Classic WordPress widgets (Appearance > Widgets on classic themes): one per Journeyline block.
 * Settings and output come from Builders.
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

/**
 * A Journeyline block as a classic widget. One class serves every block.
 */
final class Classic_Widget extends \WP_Widget {

	/**
	 * Block name.
	 *
	 * @var string
	 */
	private $block;

	/**
	 * Widget description from Builders.
	 *
	 * @var array
	 */
	private $def;

	/**
	 * Set up for one block.
	 *
	 * @param string $block Block name.
	 * @param array  $def   Description from Builders.
	 */
	public function __construct( $block, $def ) {
		$this->block = $block;
		$this->def   = $def;
		parent::__construct(
			'journeyline_' . strtolower( $def['class'] ),
			/* translators: %s: widget name */
			sprintf( __( 'Journeyline: %s', 'journeyline' ), $def['title'] ),
			array( 'description' => $def['desc'], 'show_instance_in_rest' => true )
		);
	}

	/**
	 * Output: an optional title, then the block itself.
	 *
	 * @param array $args     Sidebar wrappers.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$html = Builders::render( $this->block, (array) $instance );
		if ( '' === trim( $html ) ) {
			return;
		}
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( (string) $instance['title'] ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block output, escaped in its templates.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$fields = array_merge( array( 'title' => array( 'type' => 'text', 'label' => __( 'Title (optional)', 'journeyline' ), 'default' => '' ) ), $this->def['fields'] );
		foreach ( $fields as $key => $f ) {
			$id  = $this->get_field_id( $key );
			$nm  = $this->get_field_name( $key );
			$val = array_key_exists( $key, (array) $instance ) ? $instance[ $key ] : $f['default'];
			echo '<p>';
			if ( 'bool' === $f['type'] ) {
				printf( '<input type="checkbox" class="checkbox" id="%1$s" name="%2$s" value="1"%3$s> <label for="%1$s">%4$s</label>', esc_attr( $id ), esc_attr( $nm ), checked( (bool) $val, true, false ), esc_html( $f['label'] ) );
			} elseif ( 'select' === $f['type'] ) {
				printf( '<label for="%1$s">%2$s</label><select class="widefat" id="%1$s" name="%3$s">', esc_attr( $id ), esc_html( $f['label'] ), esc_attr( $nm ) );
				foreach ( $f['options'] as $v => $label ) {
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $v ), selected( (string) $val, (string) $v, false ), esc_html( $label ) );
				}
				echo '</select>';
			} else {
				printf( '<label for="%1$s">%2$s</label><input class="widefat" type="%3$s" id="%1$s" name="%4$s" value="%5$s"%6$s>', esc_attr( $id ), esc_html( $f['label'] ), 'number' === $f['type'] ? 'number' : 'text', esc_attr( $nm ), esc_attr( (string) $val ), 'number' === $f['type'] ? ' min="0" step="1"' : '' );
			}
			echo '</p>';
		}
		return '';
	}

	/**
	 * Clean settings before saving.
	 *
	 * @param array $new New settings.
	 * @param array $old Old settings.
	 * @return array
	 */
	public function update( $new, $old ) {
		$out = array( 'title' => sanitize_text_field( (string) ( $new['title'] ?? '' ) ) );
		foreach ( $this->def['fields'] as $key => $f ) {
			if ( 'bool' === $f['type'] ) {
				$out[ $key ] = ! empty( $new[ $key ] );
			} elseif ( 'number' === $f['type'] ) {
				$out[ $key ] = absint( $new[ $key ] ?? 0 );
			} else {
				$out[ $key ] = sanitize_text_field( (string) ( $new[ $key ] ?? '' ) );
			}
		}
		return $out;
	}
}
