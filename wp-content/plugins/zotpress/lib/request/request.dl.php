<?php 

if ( ! defined( 'ABSPATH' ) )
	exit; // Exit if accessed directly 


function Zotpress_get_dl_AJAX()
{
	check_ajax_referer( 'zpDL_nonce_val', 'zpDL_nonce' );
	
	// Include WordPress
	require(dirname(__FILE__) . '/../../../../../wp-load.php');
	define('WP_USE_THEMES', false);

	// Include Request Functionality
	require(__DIR__ . '/request.class.php');
	require(__DIR__ . '/request.functions.php');

	// Content prep
	$zp_data_xml = false;

	// Download Key
	if ( isset($_GET['dlkey']) 
			&& preg_match("/^[a-zA-Z0-9]{3,40}$/", sanitize_text_field(wp_unslash($_GET['dlkey']))) )
		$zp_item_key = trim(urldecode(sanitize_text_field(wp_unslash($_GET['dlkey']))));
	else
		$zp_data_xml = "No key provided, or format incorrect.";

	// Api User ID
	if ( isset($_GET['api_user_id']) 
			&& preg_match("/^[a-zA-Z0-9]{3,15}$/", sanitize_text_field(wp_unslash($_GET['api_user_id']))) )
		$zp_api_user_id = trim(urldecode(sanitize_text_field(wp_unslash($_GET['api_user_id']))));
	else
		$zp_data_xml = "No API User ID provided, or format incorrect.";

	// Content type
	if ( isset($_GET['content_type']) 
			&& preg_match("/^[a-zA-Z0-9\/]{3,40}$/", sanitize_text_field(wp_unslash($_GET['content_type']))) )
		$zp_content_type = trim(urldecode(sanitize_text_field(wp_unslash($_GET['content_type']))));
	else
		$zp_data_xml = "No content type provided, or format incorrect.";


	if ( $zp_data_xml === false )
	{
		// Access WordPress db and filesystem
		// global $wpdb, $wp_filesystem;
		global $wpdb;

		// if ( ! function_exists( 'WP_Filesystem' ) )
		// 	require_once __DIR__ . '/wp-admin/includes/file.php';

		// WP_Filesystem();

		// Get account
		$zp_account = zotpress_get_account ($wpdb, $zp_api_user_id);

		// Build API URLs
		$zp_import_baseurl = "https://api.zotero.org/".$zp_account[0]->account_type."/".$zp_api_user_id."/items/".$zp_item_key;

		// 7.4.7: Now the Zotero API requires Zotero-API-Key in the header
		$zp_import_data_url = $zp_import_baseurl."/file/view";

		// 7.4.7: Now the Zotero API requires Zotero-API-Key in the header
		$response = wp_safe_remote_get($zp_import_data_url, array(
			'headers' => array(
				'Authorization' => 'Bearer '.$zp_account[0]->public_key,
				'Accept' => $zp_content_type,
				'User-Agent' => 'Zotpress',
				'Zotero-API-Version' => 3,
				'Zotero-API-Key' => $zp_account[0]->public_key,
			),
			'timeout' => 30
		));

		if ( is_wp_error( $response ) ) return;

		$status_code = wp_remote_retrieve_response_code( $response );
		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		$content = wp_remote_retrieve_body( $response );

		if ( 200 !== $status_code 
				|| $zp_content_type !== $content_type
				||  "%PDF-" !== substr( $content, 0, 5 ) ) return;

		// 7.4 Update: Totally new approach
		// 7.4.7: Updated based on Zotero API updates
		header("Content-Type: ".$zp_content_type);
		header("Content-Disposition: inline; filename=download.".explode('/', $zp_content_type)[1]);
		header( 'Content-Length: ' . strlen( $content ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $content; exit;

		// @readfile($zp_import_data_url);
		// $content = $wp_filesystem->get_contents( $zp_import_data_url );

		// if ( ! is_wp_error( $response ) )
		// 	echo wp_remote_retrieve_body( $response );
		// 	// var_dump( $content );
		// else
		// 	echo 'Could not read the file';
	}

	else {
		
		// 7.4: The xml elements are a guess
		echo wp_kses(
			$zp_data_xml,
			array(
				'result' => array(
					'success' => array(),
					'item_key' => array(),
					'reset' => array(),
					'cpt' => array(),
					'api_user_id' => array(),
					'public_key' => array(),
					'total_accounts' => array(),
					'cache_cleared' => array(),
					'citation_id' => array(),
					'account' => array(),
					'accounts' => array(),
					'style' => array(),
				),
				'citation' => array(
					'id' => array(),
					'class' => array(),
					'style' => array(),
					'name' => array(),
				),
				'account' => array(
					'id' => array(),
					'type' => array(),
				),
				'errors' => array(),
			)
		);
	}
	
	// $wpdb->flush();

	exit();
}

add_action( 'wp_ajax_zpDLViaAJAX', 'Zotpress_get_dl_AJAX' );
add_action( 'wp_ajax_nopriv_zpDLViaAJAX', 'Zotpress_get_dl_AJAX' );

?>