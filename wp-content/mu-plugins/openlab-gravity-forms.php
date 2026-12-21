<?php
/**
 * Customizations for Gravity Forms.
 */

/**
 * Keeps a loaded form submittable for 14 days.
 *
 * Gravity Forms 3 rejects a form whose page loaded more than 2 days earlier. A honeypot form then
 * sends the entry to Spam with no notification, and choice fields fail with "Invalid selection".
 */
add_filter( 'gform_state_lifespan', fn() => 14 * DAY_IN_SECONDS );

/**
 * Restores the RGForms class that Gravity Forms 3 removed.
 *
 * Gravity Forms Directory & Addons calls RGForms on init and fatals every wp-admin request
 * without it. Gravity Perks uses it to find Gravity Forms admin pages.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( 'GFForms' ) && ! class_exists( 'RGForms', false ) ) {
			class_alias( 'GFForms', 'RGForms' );
		}
	},
	0
);

// Any site admin can turn on the MCP settings tab. A non-false value short-circuits the option.
add_filter( 'pre_option_gform_mcp_enabled', '__return_zero' );
