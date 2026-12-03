<?php
/**
 * Removes the settings and the state of the update checker when the plugin is
 * deleted. The plugin stores nothing else.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'csd_settings' );
delete_site_option( 'external_updates-course-structured-data' );
wp_clear_scheduled_hook( 'puc_cron_check_updates-course-structured-data' );
