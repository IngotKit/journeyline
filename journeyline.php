<?php
/**
 * Plugin Name:       Journeyline
 * Plugin URI:        https://ingotkit.com/journeyline/
 * Description:       Trips, departures, enquiries and bookings for small travel companies, with deposits by bank transfer, Stripe or PayPal. Works with any modern WordPress theme.
 * Version:           0.22.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * Author:            IngotKit
 * Author URI:        https://ingotkit.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       journeyline
 * Domain Path:       /languages
 * Update URI:        https://github.com/IngotKit/journeyline
 *
 * @package Journeyline
 */

namespace Journeyline;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.22.0';
const FILE    = __FILE__;
define( __NAMESPACE__ . '\DIR', plugin_dir_path( __FILE__ ) );
define( __NAMESPACE__ . '\URL', plugin_dir_url( __FILE__ ) );

require_once DIR . 'includes/class-plugin.php';

Plugin::boot();

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( __NAMESPACE__ . '\Plugin', 'deactivate' ) );
