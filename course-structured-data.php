<?php
/**
 * Plugin Name:       Course Structured Data
 * Plugin URI:        https://github.com/bluantinoo/course-structured-data
 * Description:       Describes courses sold as WooCommerce products with schema.org Course, CourseInstance and Offer, plus the teacher and the venue, inside the Yoast SEO graph.
 * Version:           0.4.0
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

define( 'CSD_VERSION', '0.4.0' );
define( 'CSD_DIR', plugin_dir_path( __FILE__ ) );
define( 'CSD_FILE', __FILE__ );

require_once CSD_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';

/*
 * Updates come from the GitHub releases of the plugin, not from wordpress.org
 * (the Update URI header keeps WordPress from looking there). Only the zip
 * attached to a release is installed, never the source archive of the tag.
 */
( static function () {
	$checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/bluantinoo/course-structured-data/',
		__FILE__,
		'course-structured-data'
	);
	$checker->getVcsApi()->enableReleaseAssets(
		'/^course-structured-data\.zip$/',
		\YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::REQUIRE_RELEASE_ASSETS
	);

	// Releases only: without this the library falls back to the latest tag and
	// then to the main branch, whose code was never built or released.
	add_filter(
		'puc_vcs_update_detection_strategies-course-structured-data',
		static function ( $strategies ) {
			return array_intersect_key( $strategies, array( 'latest_release' => true ) );
		}
	);
} )();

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
