<?php
/**
 * Removes the settings when the plugin is deleted. The plugin stores nothing else.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'csd_settings' );
