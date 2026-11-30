<?php
/**
 * Beaver Builder draws every Journeyline module with this file.
 * Available: $module (the module), $settings (its settings).
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

echo wp_kses( $module->journeyline_html( $settings ), \Journeyline\Blocks::allowed_html() );
