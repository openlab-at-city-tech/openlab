<?php

/**
 * Customizations for folders (Folders by Premio).
 */

/**
 * Requires manage_options for the REST routes behind Folders' settings screen.
 *
 * Folders 3.3 moved these actions from admin-ajax to REST routes that check only for a logged-in
 * user and a nonce. Folders 3.1.6 also required manage_options for deleting all folders, removing
 * plugin data, and its messages to the vendor. Folder actions for everyday users are not on this list.
 *
 * @param mixed           $response Response to send instead of calling the route, or null.
 * @param array           $handler  Route handler.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function openlab_folders_require_manage_options( $response, $handler, $request ) {
	$admin_routes = array(
		'/folders-settings/v1/delete-folders-all-data',
		'/folders-settings/v1/remove-folders-data',
		'/folders-settings/v1/import-folders',
		'/folders-settings/v1/export-folders',
		'/folders-settings/v1/import-plugins-data',
		'/folders-settings/v1/delete-plugins-data',
		'/folders-settings/v1/send-email-notifications',
		'/folders-settings/v1/send-message',
		'/folders-settings/v1/folders-feedback-form',
	);

	if ( in_array( $request->get_route(), $admin_routes, true ) && ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	return $response;
}
add_filter( 'rest_request_before_callbacks', 'openlab_folders_require_manage_options', 10, 3 );
