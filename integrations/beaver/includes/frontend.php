<?php
/**
 * Beaver Builder draws every Journeyline module with this file.
 * Available: $module (the module), $settings (its settings).
 *
 * @package Journeyline
 */

defined( 'ABSPATH' ) || exit;

echo $module->journeyline_html( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block output, escaped in its templates.
