<?php
/**
 * Plugin Name:       Course Structured Data
 * Plugin URI:        https://github.com/bluantinoo/course-structured-data
 * Description:       Describes courses sold as WooCommerce products with schema.org Course, CourseInstance and Offer, plus the teacher and the venue, inside the Yoast SEO graph.
 * Version:           0.3.1
 * Author:            Diego Vagnoli
 * Author URI:        https://diegovagnoli.it
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       course-structured-data
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, wordpress-seo
 * Update URI:        https://github.com/bluantinoo/course-structured-data
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CSD_VERSION', '0.3.1' );
define( 'CSD_DIR', plugin_dir_path( __FILE__ ) );
define( 'CSD_FILE', __FILE__ );

require_once CSD_DIR . 'includes/interface-csd-adapter.php';
require_once CSD_DIR . 'includes/class-csd-builder.php';
require_once CSD_DIR . 'includes/class-csd-venue.php';
require_once CSD_DIR . 'includes/class-csd-settings.php';
require_once CSD_DIR . 'includes/class-csd-plugin.php';
require_once CSD_DIR . 'includes/adapters/class-csd-adapter-scuolasemplice.php';
require_once CSD_DIR . 'includes/adapters/class-csd-adapter-asp.php';

add_action( 'plugins_loaded', array( 'CSD_Plugin', 'init' ), 20 );
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'course-structured-data', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);
