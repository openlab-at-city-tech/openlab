<?php
/*
Plugin Name: MapPress Google Maps and Leaflet Maps
Plugin URI: https://www.mappresspro.com
Author URI: https://www.mappresspro.com
Pro Update URI: https://www.mappresspro.com
Description: MapPress makes it easy to add Google Maps and OpenStreetMap maps to WordPress
Version: 2.98.5
Author: Chris Richardson
Text Domain: mappress-google-maps-for-wordpress
Thanks to all the translators and to Scott DeJonge for his wonderful icons
*/

/*
	This program is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the license.txt file for details.
*/

require_once dirname( __FILE__ ) . '/mappress_api.php';
require_once dirname( __FILE__ ) . '/mappress_compliance.php';
require_once dirname( __FILE__ ) . '/mappress_db.php';
require_once dirname( __FILE__ ) . '/mappress_obj.php';
require_once dirname( __FILE__ ) . '/mappress_poi.php';
require_once dirname( __FILE__ ) . '/mappress_map.php';
require_once dirname( __FILE__ ) . '/mappress_settings.php';
include_once dirname( __FILE__ ) . '/mappress_template.php';
include_once dirname( __FILE__ ) . '/mappress_wpml.php';
include_once dirname( __FILE__ ) . '/mappress_wpgm.php';
include_once dirname( __FILE__ ) . '/mappress_hours.php';

// define('MAPPRESS_FREE', true) in wp-config.php runs a Pro install as the free version, for testing
if (is_dir(dirname( __FILE__ ) . '/pro') && !(defined('MAPPRESS_FREE') && MAPPRESS_FREE)) {
	include_once dirname( __FILE__ ) . '/pro/mappress_filter.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_acf.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_geocoder.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_icons.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_import.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_copy.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_meta.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_query.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_updater.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_user_location.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_widget.php';
	include_once dirname( __FILE__ ) . '/pro/mappress_widget_map.php';
}

class Mappress {
	const VERSION = '2.98.5';

	static
		$api,
		$baseurl,
		$basename,
		$basedir,
		$block_category = 'text',
		$debug,
		$loaded,
		$options,
		$notices,
		$pages,
		$pro,
		$updater,
		$version
		;

	function __construct()  {
		global $wp_version;
		self::$basedir = dirname(__FILE__);
		self::$basename = plugin_basename(__FILE__);
		self::$baseurl = plugins_url('', __FILE__);
		self::$options = Mappress_Options::get();
		self::$pro = is_dir(dirname( __FILE__ ) . '/pro') && !(defined('MAPPRESS_FREE') && MAPPRESS_FREE);
		self::$version = (self::$pro) ? self::VERSION . "PRO" : self::VERSION;
		self::$version = (defined('MAPPRESS_DEV') && MAPPRESS_DEV) ? self::$version . '-' . rand(0,99999) : self::$version;
		self::$api = new Mappress_Api();

		self::debugging();

		if (self::$pro)
			self::$updater = new Mappress_Updater(self::$basename, 'mappress', self::$options->license, self::$options->betas);        
			
		add_action('admin_menu', array(__CLASS__, 'admin_menu'));
		add_action('init', array(__CLASS__, 'init'), 0);	// Priority 0 required for widgets_init hook
		add_action('plugins_loaded', array(__CLASS__, 'plugins_loaded'));

		add_shortcode('mappress', array(__CLASS__, 'shortcode_map'));
		add_action('admin_notices', array(__CLASS__, 'admin_notices'));

		// Section in Tools > Site Health > Info
		add_filter('debug_information', array(__CLASS__, 'debug_information'));

		// Filter to automatically add maps to post/page content
		add_filter('the_content', array(__CLASS__, 'the_content'), 2);

		// Namespace
		add_action('wp_head', array(__CLASS__, 'wp_head'), 0);
		add_action('admin_head', array(__CLASS__, 'wp_head'), 0);

		// Scripts and stylesheets
		add_action('wp_enqueue_scripts', array(__CLASS__, 'wp_enqueue_scripts'));
		add_action('admin_enqueue_scripts', array(__CLASS__, 'admin_enqueue_scripts'));

		// Plugin action links
		add_filter("plugin_action_links_" . self::$basename, array(__CLASS__, 'plugin_action_links'), 10, 2);

		if (self::$pro)
			add_shortcode('mashup', array(__CLASS__, 'shortcode_mashup'));

		// Adjust google script tag
		add_filter('script_loader_tag', array(__CLASS__, 'script_loader_tag'), PHP_INT_MAX, 3);

		// Prevent Siteground from re-minifying files
		add_filter('sgo_js_minify_exclude', array(__CLASS__, 'sgo_exclude'));
		add_filter('sgo_javascript_combine_exclude', array(__CLASS__, 'sgo_exclude'));        
		
		// Slow heartbeat
		if (self::$debug)
			add_filter( 'heartbeat_settings', array(__CLASS__, 'heartbeat_settings'));

		// Dismissible notices
		add_action('wp_ajax_mapp_dismiss', array(__CLASS__, 'ajax_dismiss' ));
		add_action('wp_ajax_mapp_review_snooze', array(__CLASS__, 'ajax_review_snooze'));        

		// Add block category
		if ( version_compare( $wp_version, '5.8-RC4', '>=' ) )
			add_filter( 'block_categories_all', array(__CLASS__, 'block_categories'), 10, 2);
		else
			add_filter( 'block_categories', array(__CLASS__, 'block_categories'), 10, 2 );

		add_filter('mime_types', array(__CLASS__, 'mime_types'));
		add_action('deactivate_' . self::$basename, array(__CLASS__, 'deactivate'));

		// Multisite: drop the maps table when a site is deleted
		add_filter('wpmu_drop_tables', array(__CLASS__, 'wpmu_drop_tables'), 10, 2);

		// Welcome
		add_action('activate_' . self::$basename, array(__CLASS__, 'activate'), 10, 2);
		add_action('admin_init', array(__CLASS__, 'admin_init'), 10, 2);
		add_action('current_screen', array('Mappress_Settings', 'review_admin_notice'));
		add_action('mappress_map_save', array('Mappress_Settings', 'review_map_save'));
		add_action('current_screen', array('Mappress_Settings', 'translate_admin_notice'));
		add_action('current_screen', array('Mappress_Settings', 'engine_admin_notice'));
		add_action('admin_post_mapp_engine_switch', array('Mappress_Settings', 'admin_post_engine_switch'));
		add_action('admin_post_mapp_engine_revert', array('Mappress_Settings', 'admin_post_engine_revert'));

		// Iframes
		if (isset($_GET['mappress']))
			add_action('template_redirect', array(__CLASS__, 'template_redirect'));

		// Temporary fix for https://core.trac.wordpress.org/ticket/56969
		if (version_compare( $wp_version, '6.1.1', '<' ) )
			add_filter( 'wp_img_tag_add_decoding_attr', array(__CLASS__, 'wp_img_tag_add_decoding_attr'), 10, 3);
	}

	static function wp_img_tag_add_decoding_attr( $value, $filtered_image, $context) {
		return false;
	}

	static function activate($network_wide = false) {
		$current_version = get_option('mappress_version');
		if (!$current_version)
			set_transient('_mappress_activation_redirect', 'wizard', 30);
		else
			set_transient('_mappress_activation_redirect', true, 30);

		// NEW: start the review clock at activation, not at first admin-page visit
		if (!get_option('mappress_review'))
			update_option('mappress_review', time() + (60 * 60 * 24 * 14));
	}

	static function admin_init() {
		$redirect = get_transient('_mappress_activation_redirect');
		if ($redirect) {
			delete_transient('_mappress_activation_redirect');
			if (is_network_admin() || isset( $_GET['activate-multi'])) {
				return;
			} else {
				$args = array('page' => 'mappress_support', 'wizard' => ($redirect == 'wizard') ? 1 : 0);
				wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
				exit;
			}
		}

		// Expired license notice.  Admin page views only: admin_init also fires on admin-ajax.php (including visitors'
		// frontend requests), where no notice can be shown.  The status is stored so the notice shows on every admin page.
		if (self::$pro && self::$options->license && !wp_doing_ajax() && current_user_can('manage_options')) {
			$status = get_option('mappress_license_status');
			$last_check = get_option('mappress_license_check');
			$weekly = (!$last_check || time() > $last_check + (60 * 60 * 24 * 7));

			// Re-check weekly, on first run, and while inactive (the updater caches an inactive answer for 15 minutes), so a renewal clears the notice promptly
			if ($weekly)
				update_option('mappress_license_check', time());		// Stamp before the remote call so concurrent requests don't all call out
			if ($weekly || $status === false || $status == 'inactive') {
				$new_status = Mappress::$updater->get_status();
				if ($new_status == 'active' || $new_status == 'inactive') {
					$status = $new_status;
					update_option('mappress_license_status', $status);
				}
			}

			if ($status == 'inactive') {
				// A dismissed notice comes back once a week
				if ($weekly)
					self::admin_notices_dismiss('expiredlicense', false);
				$renew_link = sprintf("<a target='_blank' href='https://mappresspro.com/account'>%s</a>", __('Renew your license', 'mappress-google-maps-for-wordpress'));
				self::$notices['expiredlicense'] = array('error', sprintf(__('Your MapPress license has expired.  %s to get the latest updates and prevent errors.', 'mappress-google-maps-for-wordpress'), $renew_link));
			}
		}
	}

	// Scripts & styles for admin
	// CSS is always loaded from the plugin directory
	static function admin_enqueue_scripts($hook) {
		// Some plugins call this without setting $hook
		if (empty($hook))
			return;

		$pages = (self::$pages) ? self::$pages : array();
		$admin_pages = array(
			'appearance_page_gutenberg-widgets',
			'appearance_page_gutenberg-edit-site',
			'customize.php',
			'edit.php',
			'plugins.php',
			'post.php',
			'post-new.php',
			'site-editor.php',
			'widgets.php'
		);

		if ($hook) {
			self::styles_enqueue('backend');
			if (isset($pages['main']) && $hook == $pages['main']) {
				self::scripts_enqueue('settings');
			} else if ( (in_array($hook, $pages) || in_array($hook, $admin_pages)) &&  current_user_can(Mappress::cap()) ) {
				self::scripts_enqueue('backend');
			}
		}
	}

	static function admin_menu() {
		$upgrade = Mappress_Db::upgrade_check();
		$parent = ($upgrade) ? null : 'mappress';

		self::$pages['main'] = add_menu_page('MapPress', 'MapPress', 'manage_options', 'mappress', array('Mappress_Settings', 'options_page'), 'dashicons-location');
		self::$pages['settings'] = add_submenu_page($parent, __('Settings', 'mappress-google-maps-for-wordpress'), __('Settings', 'mappress-google-maps-for-wordpress'), 'manage_options', 'mappress', array('Mappress_Settings', 'options_page'));
		self::$pages['maps'] = add_submenu_page($parent, __('Maps', 'mappress-google-maps-for-wordpress'), __('Maps', 'mappress-google-maps-for-wordpress'), Mappress::cap(), 'mappress_maps', array(__CLASS__, 'map_library'));

		// In the free version the page shows what Pro's imports do
		self::$pages['import'] = add_submenu_page($parent, __('Import', 'mappress-google-maps-for-wordpress'), __('Import', 'mappress-google-maps-for-wordpress'), 'manage_options', 'mappress_import', array(__CLASS__, 'import_page'));
		self::$pages['support'] = add_submenu_page($parent, __('Support', 'mappress-google-maps-for-wordpress'), __('Support', 'mappress-google-maps-for-wordpress'), 'manage_options', 'mappress_support', array('Mappress_Settings', 'support_page'));
		
		if ($upgrade)
			self::$pages['upgrade'] = add_submenu_page('mappress', __('Upgrade', 'mappress-google-maps-for-wordpress'), __('Upgrade', 'mappress-google-maps-for-wordpress'), 'manage_options', 'mappress_db', array('Mappress_Db', 'upgrade_page'));
	}

	/**
	* Import page.  Pro: import from CSV / Google Sheets, and copy maps from another site.  Free: the same two, shown but not usable
	*/
	static function import_page() {
		if (self::$pro) {
			Mappress_Import::import_page();
			Mappress_Copy::page();
			Mappress_Wpgm::page();
			return;
		}

		$url = 'https://mappresspro.com/purchase/?utm_source=mappress&utm_medium=plugin&utm_content=import';
		$badge = sprintf("<a class='mapp-import-pro' href='%s' target='_blank' rel='noopener'>PRO</a>", esc_url($url));
		?>
		<div class='mapp-import-page mapp-import-teaser'>
			<h1><?php _e('Import Maps', 'mappress-google-maps-for-wordpress'); ?></h1>

			<h2><?php _e('Import from a File or Google Sheets', 'mappress-google-maps-for-wordpress'); ?><?php echo $badge; ?></h2>
			<p><?php _e('Create maps and locations in bulk from a CSV file or a Google Sheet.', 'mappress-google-maps-for-wordpress'); ?></p>

			<h2><?php _e('Copy Maps from Another Site', 'mappress-google-maps-for-wordpress'); ?><?php echo $badge; ?></h2>
			<p><?php _e('Moving to a new site?  Copy all your maps from another WordPress site that runs MapPress, and attach each one to its post.', 'mappress-google-maps-for-wordpress'); ?></p>
			<table class='form-table' role='presentation'>
				<tr><th scope='row'><?php _e('Site address', 'mappress-google-maps-for-wordpress'); ?></th><td><input type='text' class='regular-text' placeholder='https://example.com' disabled /></td></tr>
				<tr><th scope='row'><?php _e('Username', 'mappress-google-maps-for-wordpress'); ?></th><td><input type='text' class='regular-text' disabled /></td></tr>
				<tr><th scope='row'><?php _e('Application password', 'mappress-google-maps-for-wordpress'); ?></th><td><input type='text' class='regular-text' disabled /></td></tr>
			</table>
			<p><button type='button' class='button' disabled><?php _e('Copy maps', 'mappress-google-maps-for-wordpress'); ?></button></p>

			<p><a class='button button-primary' href='<?php echo esc_url($url); ?>' target='_blank' rel='noopener'><?php _e('Upgrade to MapPress Pro', 'mappress-google-maps-for-wordpress'); ?></a></p>

			<?php Mappress_Wpgm::page(); ?>
		</div>
		<?php
	}

	static function admin_notices() {
		global $wpdb;
		$current_screen = get_current_screen();

		$error =  "<div class='notice notice-error'><p>%s</p></div>";
		$maps_table = $wpdb->prefix . "mapp_maps";
		$exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $maps_table));        

		// Non-dismissible notices
		if (!$exists) {
			printf($error, __("MapPress database tables are missing.  Please deactivate the plugin and activate it again to fix this.", 'mappress-google-maps-for-wordpress'));
			return;
		}

		if (self::$options->engine == 'google' && !self::get_api_keys()->browser)
			printf($error, sprintf("%s. %s <a href='%s'>%s</a>.", __("A Google Maps API key is required", 'mappress-google-maps-for-wordpress'), __("Please update your", 'mappress-google-maps-for-wordpress'), admin_url('admin.php?page=mappress'), __('MapPress Settings', 'mappress-google-maps-for-wordpress')));

		if (self::$options->engine == 'mapboxgl' && !self::get_api_keys()->mapbox)
			printf($error, sprintf("%s. %s <a href='%s'>%s</a>.", __("A Mapbox access token is required", 'mappress-google-maps-for-wordpress'), __("Please update your", 'mappress-google-maps-for-wordpress'), admin_url('admin.php?page=mappress'), __('MapPress Settings', 'mappress-google-maps-for-wordpress')));

		// Notice to upgrade DB
		if (Mappress_Db::upgrade_check() && (!$current_screen || $current_screen->id != self::$pages['upgrade'])) {
			$url = admin_url('admin.php?page=mappress_db');
			$link = sprintf('<a href="%s">%s</a>', $url, __("Upgrade Now", 'mappress-google-maps-for-wordpress'));
			printf($error, sprintf('<strong>' . __('Your MapPress data must be upgraded!  Please %s.' . '</strong>', 'mappress-google-maps-for-wordpress'), $link));
		}

		// Dismissibles
		if (current_user_can('manage_options')) {
			$content =  "<div class='notice notice-%s is-dismissible' data-mapp-dismiss='%s'><p>%s</p></div>";
			$dismissed = array_filter( explode( ',', (string) get_user_meta( get_current_user_id(), 'mappress_dismissed', true ) ) );
			$notices = (self::$notices) ? array_diff_key(self::$notices, array_flip($dismissed)) : array();

			foreach($notices as $key => $notice)
				printf($content, $notice[0], $key, $notice[1]);

			// Handlers are printed in the footer, not here: anything that buffers and sanitizes the
			// admin_notices hook would strip the script tag and leave its source visible as text
			if ($notices)
				add_action('admin_print_footer_scripts', array(__CLASS__, 'admin_notices_script'));
		}
	}

	static function admin_notices_script() {
		$nonce = wp_create_nonce('mappress');

		// Delegated from document so the handlers survive a notice being relocated in the DOM
		echo Mappress::script("
			document.addEventListener('click', function(e) {
				if (!e.target || !e.target.closest)
					return;

				var el = e.target.closest('[data-mapp-dismiss] .notice-dismiss, [data-mapp-dismiss] .mapp-dismiss, [data-mapp-dismiss] .mapp-snooze');
				if (!el)
					return;

				var notice = el.closest('[data-mapp-dismiss]'),
					snooze = el.classList.contains('mapp-snooze');

				if (snooze)
					e.preventDefault();

				fetch(ajaxurl, {
					method : 'POST',
					credentials : 'same-origin',
					headers : { 'Content-Type' : 'application/x-www-form-urlencoded' },
					body : new URLSearchParams({
						action : snooze ? 'mapp_review_snooze' : 'mapp_dismiss',
						key : notice.getAttribute('data-mapp-dismiss'),
						nonce : '$nonce'
					})
				});

				notice.remove();
			});
		");
	}

	/**
	* Dismiss/undismiss admin notices
	*
	* @param mixed $key - notice to dismiss/undismiss
	* @param mixed $dismiss - true to dismiss, false to undismiss
	* @return mixed
	*/
	static function admin_notices_dismiss($key, $dismiss) {
		if (!$key)
			return;

		// Note: $dismissed is a list of notice names, so removal is by value, not by key.  array_unique() cleans
		// lists written by 2.97.10 and earlier, which appended the key again on every dismiss.
		$dismissed = array_unique( array_filter( explode( ',', (string) get_user_meta( get_current_user_id(), 'mappress_dismissed', true ) ) ) );
		if ($dismiss) {
			if (!in_array($key, $dismissed, true))
				$dismissed[] = $key;
		} else {
			$dismissed = array_diff($dismissed, array($key));
		}
		update_user_meta( get_current_user_id(), 'mappress_dismissed', implode( ',', $dismissed ));
	}

	static function ajax_dismiss() {    
		check_ajax_referer('mappress', 'nonce');            

		// Form-encoded POST from the notice handler in admin_notices_script()
		$key = isset($_POST['key']) ? sanitize_key(wp_unslash($_POST['key'])) : null;
			if (!$key) wp_die(0);        
			
		self::admin_notices_dismiss($key, true);
		self::ajax_response('OK');
	}

	static function ajax_response($status, $data=null) {
		$output = trim(ob_get_clean());		// Ignore whitespace, any other output is an error
		header( "Content-Type: application/json" );

		// WP bug: when zlib active, warning messages are generated, which corrupt JSON output
		// Ticket has been open for 9 years.  Workaround is to disable flush when providing json response - may cause other conflicts!
		// https://core.trac.wordpress.org/ticket/22430, https://core.trac.wordpress.org/ticket/18525
		if (ini_get('zlib.output_compression'))
			remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

		$response = json_encode(array('status' => $status, 'output' => $output, 'data' => $data));
		die ($response);
	}
	
	static function ajax_review_snooze() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			wp_die(-1);
		update_option('mappress_review', time() + (60 * 60 * 24 * 45)); // ask again in 45 days
		wp_die();
	}    

	// 5.8 version of block_categories hook
	// Older GT versions send ($categories, $post) instead of ($categories, $context)
	static function block_categories($categories, $context) {
		self::$block_category = 'mappress';
		return array_merge(
			$categories,
			array(
				array(
					'slug' => 'mappress',
					'title' => 'MapPress'
				),
			)
		);
	}
	
	/**
	* Can the current visitor read a post?  Public posts can be read by everyone, others need the capability.
	* Password-protected posts also need the password.
	*/
	static function can_read_post($postid) {
		$status_obj = get_post_status_object(get_post_status($postid));
		$can_read = ($status_obj && $status_obj->public) || current_user_can('read_post', $postid);
		return $can_read && !post_password_required($postid);
	}

	static function cap($action = null) {
		if ($action == 'empty_trash')
			return 'manage_options';
		else if ($action == 'delete_map')
			return 'delete_others_posts';
		else
			return 'edit_others_posts';
	}        

	static function deactivate() {
		$reason = isset($_REQUEST['mapp_reason']) ? sanitize_key($_REQUEST['mapp_reason']) : null;
		$reason_text = isset($_REQUEST['mapp_reason_text']) ? sanitize_textarea_field(wp_unslash($_REQUEST['mapp_reason_text'])) : null;        

		if (!$reason || $reason == 'private' || $reason == 'temporary')
			return;

		// Don't bother if there's no reason text
		if (empty($reason_text))
			return;

		// Call API (static functions can't use api_call())
		$args = array(
			'api_action' => 'feedback',
			'network_url' => (is_multisite()) ? trim(network_home_url()) : trim(home_url()),
			'plugin' => 'mappress',
			'reason' => $reason,
			'reason_text' => $reason_text,
			'url' => trim(home_url()),
		);
		$response = wp_remote_post('https://mappresspro.com', array('timeout' => 15, 'body' => (array) $args));
	}

	static function debugging() {
		global $wpdb;

		// Can be used to force otype when upgrading from ancient versions
		//if (isset($_REQUEST['mp_upgrade']) && is_admin()) {
		//	$maps_table = $wpdb->prefix . 'mapp_maps';
		//	$mapids = $wpdb->get_col("SELECT mapid FROM $maps_table WHERE otype IS NULL OR otype = ''");
		//	foreach($mapids as $mapid) {
		//		$map = Mappress_Map::get($mapid);
		//		$map->otype = 'post';
		//		$map->save();
		//	}
		//}

		if (defined('MAPPRESS_DEBUG') && MAPPRESS_DEBUG)
			self::$debug = true;

		if (self::$debug) {
			error_reporting(E_ALL);
			ini_set('error_reporting', E_ALL);
			ini_set('display_errors','On');
			$wpdb->show_errors();
		}
	}

	/**
	* MapPress section in Tools > Site Health > Info, which a site owner can copy into a support request.
	* API keys and the license are reported only as set / not set.
	*/
	static function debug_information($info) {
		global $wpdb;

		$options = self::$options;
		$keys = self::get_api_keys();
		$set = function($value) { return ($value) ? 'set' : 'not set'; };
		$yesno = function($value) { return ($value) ? 'yes' : 'no'; };
		$count = function($value) { return (is_array($value)) ? count($value) : 0; };
		$maps_table = $wpdb->prefix . 'mapp_maps';
		$filters = (is_array($options->filters)) ? $options->filters : array();

		// A few published pages that show a map: a shortcode or block in the content, or an attached map when maps are displayed automatically
		$attached = ($options->autodisplay) ? " OR ID IN (SELECT oid FROM $maps_table WHERE otype = 'post' AND status != 'trashed')" : '';
		// At least one of them is a page with a mashup, if there is one
		$is_mashup = "(post_content LIKE '%[mashup%' OR post_content LIKE '%wp:mappress/mashup%')";
		$where = "post_status = 'publish' AND post_type != 'revision'";
		$pages = $wpdb->get_results("SELECT ID, $is_mashup AS mashup FROM $wpdb->posts WHERE $where"
			. " AND (post_content LIKE '%[mappress%' OR post_content LIKE '%wp:mappress/%' OR $is_mashup $attached)"
			. " ORDER BY post_modified DESC LIMIT 5");

		if (!array_filter(array_column($pages, 'mashup'))) {
			$mashup = $wpdb->get_row("SELECT ID, 1 AS mashup FROM $wpdb->posts WHERE $where AND $is_mashup ORDER BY post_modified DESC LIMIT 1");
			if ($mashup) {
				$pages = array_slice($pages, 0, 4);
				$pages[] = $mashup;
			}
		}

		$urls = array();
		foreach($pages as $page) {
			$url = get_permalink($page->ID);
			if ($url)
				$urls[] = ($page->mashup) ? "$url (mashup)" : $url;
		}

		$fields = array(
			'version' => array('label' => 'Version', 'value' => self::$version),
			'engine' => array('label' => 'Mapping API', 'value' => $options->engine),
			'tiles' => array('label' => 'Map tiles', 'value' => self::get_tile_service()),
			'geocoder' => array('label' => 'Geocoder', 'value' => $options->geocoder),
			'directions' => array('label' => 'Directions', 'value' => $options->directions),
			'key_google' => array('label' => 'Google API key', 'value' => $set($keys->browser)),
			'key_google_server' => array('label' => 'Google server API key', 'value' => $set($keys->server)),
			'key_mapbox' => array('label' => 'Mapbox access token', 'value' => $set($keys->mapbox)),
			'key_liq' => array('label' => 'LocationIQ key', 'value' => $set($keys->liq)),
			'maps' => array('label' => 'Maps', 'value' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $maps_table WHERE status != 'trashed'")),
			'pages' => array('label' => 'Pages with maps (latest 5)', 'value' => ($urls) ? join(', ', $urls) : 'none found'),
			'iframes' => array('label' => 'Compatibility mode (iframes)', 'value' => $yesno($options->iframes)),
			'footer' => array('label' => 'Scripts in footer', 'value' => $yesno($options->footer)),
			'clustering' => array('label' => 'Marker clustering', 'value' => $yesno($options->clustering)),
			'autodisplay' => array('label' => 'Automatic map display', 'value' => ($options->autodisplay) ? $options->autodisplay : 'none'),
			'post_types' => array('label' => 'Post types', 'value' => join(', ', (array) $options->postTypes)),
			'language' => array('label' => 'Language', 'value' => ($options->language) ? $options->language : 'default'),
			'poi_fields' => array('label' => 'POI data fields', 'value' => $count($options->poiFields)),
			'filters' => array('label' => 'Filters', 'value' => sprintf('maps: %d, posts: %d, users: %d', $count($filters['poi'] ?? null), $count($filters['post'] ?? null), $count($filters['user'] ?? null))),
		);

		if (self::$pro)
			$fields['license'] = array('label' => 'License', 'value' => $set($options->license));

		$info['mappress'] = array('label' => 'MapPress', 'fields' => $fields);
		return $info;
	}

	static function get_api_keys() {
		$results = (object) array(
			'browser' => self::$options->apiKey, 
			'server' => self::$options->apiKeyServer, 
			'liq' => self::$options->liq,
			'mapbox' => self::$options->mapbox
		);
		if (empty($results->browser) && defined('MAPPRESS_APIKEY'))
			$results->browser = MAPPRESS_APIKEY;
		if (empty($results->server) && defined('MAPPRESS_APIKEY_SERVER'))
			$results->server = MAPPRESS_APIKEY_SERVER;
		if (empty($results->mapbox) && defined('MAPPRESS_APIKEY_MAPBOX'))
			$results->mapbox = MAPPRESS_APIKEY_MAPBOX;
		return $results;
	}    

	static function get_iframe($map, $sign = false) {
		$styles = new WP_Styles();
		$scripts = new WP_Scripts();
		self::scripts_register($scripts);
		self::scripts_enqueue('frontend', $scripts);
		self::styles_register($styles);
		self::styles_enqueue('frontend', $styles);

		$content = $map->display(null, true, $sign);

		ob_start();
		?>
		<!doctype html>
		<html class='mapp-iframe-html' <?php language_attributes(); ?>>
		<head>
			<base target='_top'>
			<title>MapPress</title>
			<?php Mappress::wp_head(); ?>
			<?php $styles->do_items(array('mappress', 'mappress-custom')); ?>
		</head>
		<body class='mapp-iframe-body'>
			<?php echo $content; ?>
			<?php $scripts->do_items('mappress'); ?>
			<?php Mappress_Template::print_footer_templates(); ?>
		</body>
		</html>
		<?php
		$html = ob_get_clean();
		return $html;
	}

	/**
	* Get language using settings/WPML/qTrans
	*
	*/
	static function get_language() {
		// WPML
		if (defined('ICL_LANGUAGE_CODE'))
			$lang = ICL_LANGUAGE_CODE;

		// qTranslate
		else if (function_exists('qtrans_getLanguage'))
			$lang = qtrans_getLanguage();

		else
			$lang = self::$options->language;

		// WPML sets ICL_LANGUAGE_CODE to 'all' in the admin when the language filter is "All languages", which is invalid
		return ($lang && $lang != 'all') ? $lang : null;        
	}

	/**
	* Get a mashup - used by shortcode and widget
	*
	* @param mixed $atts
	*/
	static function get_mashup($atts) {
		$mashup = new Mappress_Map($atts);
		$mashup->otype = (isset($atts['otype']) && $atts['otype'] == 'user') ? 'user' : 'post';
		$mashup->query = Mappress_Query::parse_query($atts);

		// The query is trusted, and signed, if the author of the current post could edit maps anyway (or there is no post:
		// widgets, templates).  Otherwise it gets the same rules as a visitor's query, like any query that isn't signed
		$post = get_post();
		$sign = !$post || user_can($post->post_author, self::cap());

		// If 'hideEmpty' is set, try to suppress the map if there are no POIs
		if ($mashup->hideEmpty) {
			$query = ($sign) ? Mappress_Query::trusted_query($mashup->query, $mashup->otype) : Mappress_Query::public_query($mashup->query, $mashup->otype);
			if (Mappress_Query::is_empty($query))
				return "";
		}

		return $mashup->display(null, false, $sign);
	}
	
	static function get_sample_oids($limit = 2) {
		$cache_key = 'mappress_sample_oids';
		$cached = get_transient($cache_key);
		if ($cached !== false)
			return $cached;

		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';
		$oids = $wpdb->get_col($wpdb->prepare(
			"SELECT DISTINCT m.oid FROM $maps_table m JOIN $wpdb->posts p ON p.ID = m.oid
			  WHERE m.otype = 'post' AND m.status != 'trashed' AND p.post_status = 'publish' AND m.oid > 0
			  ORDER BY m.mapid ASC LIMIT %d", $limit
		));
		$oids = $oids ? array_map('intval', $oids) : array();
		set_transient($cache_key, $oids, 300);
		return $oids;
	}    

	// Custom styles for the current engine.  With MAPP_STYLER defined (test-only), the engine-neutral
	// styler styles are added wherever the engine can draw them -- Mapbox GL so far.  Without it they are
	// never sent, so nothing about them reaches the page.
	static function get_user_styles() {
		$styles = (self::$options->engine == 'google') ? self::$options->stylesGoogle : self::$options->stylesMapbox;
		if (defined('MAPP_STYLER') && self::$options->engine == 'mapboxgl')
			$styles = array_merge((array) $styles, (array) self::$options->stylesNeutral);
		return $styles;
	}

	static function get_tile_service() {
		// Google and Mapbox GL each draw only their own tiles, and MapLibre draws only OpenFreeMap.
		// Leaflet has the choice below.
		if (self::$options->engine == 'google')
			return 'google';
		if (self::$options->engine == 'mapboxgl')
			return 'mapbox';
		if (self::$options->engine == 'maplibre')
			return 'ofm';

		$service = self::$options->tileService;

		// Mapbox needs a key — fall back to keyless OFM if none entered
		if ($service == 'mapbox' && !Mappress::get_api_keys()->mapbox)
			return 'ofm';

		// Any empty/unknown Leaflet service resolves to keyless OFM
		if (!in_array($service, array('ofm', 'mapbox'), true))
			return 'ofm';

		return $service;
	}

	static function heartbeat_settings( $settings ) {
		$settings['minimalInterval'] = 600;
		return $settings;
	}

	/**
	* There are several WP bugs that prevent correct activation in multisitie:
	*   http://core.trac.wordpress.org/ticket/14170
	*   http://core.trac.wordpress.org/ticket/14718)
	*
	*/
	static function init() {
		// Check minimum version
		if (version_compare(get_bloginfo('version'), '6.3', '<')) {
			self::$notices['min_wp'] = array('error', __('MapPress requires WordPress 6.3 or later. Please update WordPress.', 'mappress-google-maps-for-wordpress'));
			return;
		}
				
		Mappress_Compliance::register();
		Mappress_Db::register();
		Mappress_Map::register();
		Mappress_Settings::register();
		Mappress_Template::register();
		Mappress_WPML::register();
		Mappress_Wpgm::register();
		Mappress_Hours::register();

		if (self::$pro) {
			Mappress_ACF::register();
			Mappress_Icons::register();
			Mappress_Import::register();
			Mappress_Copy::register();
			Mappress_Meta::register();
			Mappress_Query::register();
			Mappress_User_Location::register();
			Mappress_Widget::register();
			Mappress_Widget_Map::register();
		}

		self::styles_register();
		self::scripts_register();

		// Register Gutenberg block types and load GT scripts
		if (function_exists('register_block_type')) {
			register_block_type('mappress/map', array(
				'api_version' => 3,
				'render_callback' => array(__CLASS__, 'shortcode_map'),
				'editor_script' => array('mappress_admin'),
				'style' => 'mappress',
				'editor_style' => 'mappress-admin'
			));
			if (self::$pro) {
				register_block_type('mappress/mashup', array(
					'api_version' => 3,
					'render_callback' => array(__CLASS__, 'shortcode_mashup'),
					'editor_script' => array('mappress_admin'),
					'style' => 'mappress',
					'editor_style' => 'mappress-admin'
				));
			}
		}

		// Check if upgrade is needed
		$current_version = get_option('mappress_version');

		if (empty($current_version)) {
			$args = array(
				'api_action' => 'feedback',
				'network_url' => (is_multisite()) ? trim(network_home_url()) : trim(home_url()),
				'plugin' => 'mappress',
				'reason' => 'new',
				'reason_text' => '',
				'url' => trim(home_url()),
			);
			$response = wp_remote_post('https://mappresspro.com', array('timeout' => 15, 'body' => (array) $args));
		}

		// Default geocoder if it's missing or using discontinued Algolia geocoder 
		if (empty(self::$options->geocoder) || self::$options->geocoder == 'algolia') {
			self::$options->geocoder = (self::$options->engine == 'google') ? 'google' : 'nominatim';
			self::$options->save();
		}
		
		// Expired license check moved to admin_init(): on this hook it ran on frontend requests too,
		// where the notice is never displayed, and the weekly stamp then suppressed it for another week

		// Missing license
		if (self::$pro && empty(self::$options->license) && (!is_multisite() || (is_super_admin() && is_main_site())))
			self::$notices['nolicense'] = array('warning', __('Please enter your MapPress license key to enable plugin updates', 'mappress-google-maps-for-wordpress'));

		// What's-new notices disabled until the /whats-new page is current
		// if ($current_version && $current_version < '2.55' && self::VERSION >= '2.55')
		// 	self::$notices['255_whats_new'] = array('info', sprintf(__('MapPress has many new features!  %s.'), '<a target="_blank" href="https://mappresspro.com/whats-new">' . __("Learn more") . '</a>'));

		// if ($current_version && $current_version < '2.60' && self::VERSION >= '2.60')
		// 	self::$notices['260_whats_new'] = array('warning', sprintf(__('MapPress templates have changed!  Please update custom templates to the new format. %s.'), '<a target="_blank" href="https://mappresspro.com/whats-new">' . __("Learn more") . '</a>'));

		// Upgrades
		if ($current_version) {
			if (version_compare($current_version, '2.63', '<')) {
				// New list templates
				// What's-new notice disabled until the /whats-new page is current
				// self::$notices['263_whats_new'] = array('warning', sprintf(__('MapPress templates and filters have changed.  Please update custom templates and filters. %s.'), '<a target="_blank" href="https://mappresspro.com/whats-new">' . __("Learn more") . '</a>'));

				// Convert filters to array
				if (self::$options->filter) {
					self::$options->filters = array(array('key' => self::$options->filter));
					self::$options->save();
				}

				// Convert styles to indexed arrays
				if (self::$options->styles && is_array(self::$options->styles)) {
					self::$options->stylesGoogle = array();
					self::$options->stylesMapbox = array();
					foreach(self::$options->styles as $name => $json)
						self::$options->stylesGoogle[] = array('id' => $name, 'name' => $name, 'url' => null, 'json' => $json, 'imageUrl' => self::$baseurl . '/images/roadmap.png');
					foreach(self::$options->mapboxStyles as $name => $url) {
						$parts = explode('?', strtolower($url));
						$short_url = str_ireplace(array('.html', 'https://api.mapbox.com/styles/v1/', 'mapbox://styles/'), '', $parts[0]);
						$parts = explode('/', $short_url);
						if (count($parts) == 2)
							self::$options->stylesMapbox[] = array('url' => $url, 'provider' => 'mapbox', 'user' => $parts[0], 'id' => $name, 'mapboxid' => $parts[1], 'name' => $name);
					}
					self::$options->save();
				}
			}

			// 2.73 Add a type to all filters
			if (version_compare($current_version, '2.73', '<')) {
				foreach(self::$options->filters as &$filter) {
					if (empty($filter['type']))
						$filter['type'] = 'tax';
				}
				self::$options->save();
			}

			// 2.76 New templates
			// What's-new notice disabled until the /whats-new page is current
			// if (version_compare($current_version, '2.76', '<'))
			// 	self::$notices['276_whats_new'] = array('warning', sprintf(__('MapPress templates have changed!  Please update custom templates to the new format. %s.'), '<a target="_blank" href="https://mappresspro.com/whats-new">' . __("Learn more") . '</a>'));

			// 2.80 - DB upgrade, filters and meta
			if (version_compare($current_version, '2.80', '<')) {
				// Convert filters and meta to include users
				self::$options->filters = array('post' => self::$options->filters, 'user' => array());
				self::$options->metaKeys = array('post' => self::$options->metaKeys, 'user' => array());
				self::$options->save();

				// trigger DB ugprade by setting db_version lower than current version
				update_option('mappress_db_version', '2.79');
				Mappress_Db::upgrade();
			}

			// 2.84 - copy mashupbody setting => mashupthumbs (poi | post)
			if (version_compare($current_version, '2.84', '<'))
				self::$options->mashupThumbs = self::$options->mashupBody;

			// 2.85 - rename filters type checkbox=>checkboxes and radio=>radios
			if (version_compare($current_version, '2.85', '<')) {
				foreach(['post', 'user'] as $type) {
					$filters = self::$options->filters[$type] ?? [];
					foreach($filters as &$filter) {
						if ($filter['format'] == 'radio')
							$filter['format'] = 'radios';
						else if ($filter['format'] == 'checkbox')
							$filter['format'] = 'checkboxes';
					}
					self::$options->filters[$type] = $filters;
				}
				self::$options->save();
			}			
			
			// 2.96 migrate from osm to ofm 
			if (version_compare($current_version, '2.96', '<')) {
				// Switch osm to ofm by default, and make tileservice/geocoder settings explicit
				if (self::$options->engine == 'google')
					self::$options->tileService = 'google';
				else if (self::$options->engine == 'leaflet' && self::$options->tileService != 'mapbox')
					self::$options->tileService = 'ofm';

				if (empty(self::$options->geocoder))
					self::$options->geocoder = (self::$options->engine == 'google') ? 'google' : 'nominatim';

				self::$options->save();
			}		
			
			// 2.97.2: fix Google engine users stuck with nominatim geocoder
			if (version_compare($current_version, '2.97.2', '<')) {
				if (self::$options->engine == 'google' && self::$options->geocoder != 'google')
					self::$options->geocoder = 'google';

				self::$options->save();
			}            		

			// 2.98.3: sites drawing OpenFreeMap with Leaflet move to MapLibre GL, once.  An admin notice says so and
			// offers the way back (Mappress_Settings::engine_admin_notice).  Sites on Mapbox tiles are only invited,
			// because Mapbox bills Mapbox GL differently; sites on Google are left alone.
			if (version_compare($current_version, '2.98.3', '<') && empty(self::$options->engineAuto)
			&& self::$options->engine == 'leaflet' && self::get_tile_service() == 'ofm') {
				self::$options->engine = 'maplibre';
				self::$options->tileService = 'ofm';
				self::$options->engineAuto = 'switched';
				self::$options->save();
			}
		}

		// After an update, clear caching plugins that can keep serving old MapPress scripts and styles
		if ($current_version && $current_version != self::VERSION)
			self::clear_caches();

		update_option('mappress_version', self::VERSION);
	}

	/**
	* Clear the cache of whichever of the most used caching plugins is active.  None of them clears itself when
	* another plugin updates, so cached pages can keep running an old MapPress script or style
	*/
	static function clear_caches() {
		// LiteSpeed Cache: doesn't purge on plugin updates by default
		if (has_action('litespeed_purge_all'))
			do_action('litespeed_purge_all', 'MapPress update');

		// WP Rocket: cached pages, then its minified CSS and JS
		if (function_exists('rocket_clean_domain')) {
			rocket_clean_domain();
			if (function_exists('rocket_clean_minify'))
				rocket_clean_minify();
		}

		// WP Fastest Cache: pages and minified files (true)
		if (has_action('wpfc_clear_all_cache'))
			do_action('wpfc_clear_all_cache', true);

		// W3 Total Cache: all of its caches
		if (function_exists('w3tc_flush_all'))
			w3tc_flush_all();

		// WP Super Cache
		if (function_exists('wp_cache_clear_cache'))
			wp_cache_clear_cache();
	}

	// Prevent shortcodes on admin screens
	static function is_admin() {
		$ajax = defined('DOING_AJAX') && DOING_AJAX;
		$rest = defined('REST_REQUEST') && REST_REQUEST;
		return (is_admin() && !$ajax) || $rest;
	}

	// Mapbox GL JS is proprietary and large, so it loads from Mapbox's CDN like the Google API does
	const MAPBOXGL_VERSION = '3.32.0';

	static function is_dev() {
		if (isset($_REQUEST['mp_dev']) && current_user_can('manage_options')) {
			$val = $_REQUEST['mp_dev'];
			if (in_array($val, array('dev', 'dev2'), true))
				return $val;
		}
		return false;
	}
		
	static function is_footer() {
		if (defined('DOING_AJAX') && DOING_AJAX)
			return false;
		return true;
	}

	static function is_localhost() {
		return !filter_var($_SERVER['SERVER_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
	}

	static function is_plugin_active($plugin) {
		$plugins = array('complianz' => 'complianz-gdpr/complianz-gpdr.php');
		if (array_key_exists($plugin, $plugins))
			$plugin = $plugins[$plugin];

		// Can't use WP's is_plugin_active on frontend w/o including WP files
		if (in_array($plugin, (array) get_option('active_plugins', array()), true))
			return true;
		// Network-activated plugins are stored as keys (basename => activation time), not values
		if (is_multisite() && array_key_exists($plugin, (array) get_site_option('active_sitewide_plugins', array())))
			return true;
		return false;
	}

	static function is_ssl() {
		return (is_ssl() || !filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
	}

	static function l10n() {
		global $post, $is_IE;

		$screen = is_admin() ? get_current_screen() : null;
		$l10n = array('delete_prompt' => __('Are you sure you want to delete?', 'mappress-google-maps-for-wordpress'));

		// Globals
		$l10n['options'] = array(
			'admin' => current_user_can('administrator'),
			'adminurl' => admin_url(),
			'ajaxurl' => admin_url('admin-ajax.php'),
			'apikey' => self::get_api_keys()->browser,
			'baseurl' => self::$baseurl,
			'blockCategory' => self::$block_category,
			'debug' => self::$debug,
			'dev' => self::is_dev(),
			'editurl' => admin_url('post.php'),
			'iconsUrl' => (self::$pro) ? Mappress_Icons::$icons_url : null,    
			//'isEditor' => ($post && $post->ID) || ($screen && $screen->base == 'site-editor'),
			'isEditor' => $screen && (        
				(method_exists($screen, 'is_block_editor') && $screen->is_block_editor())       // Gutenberg
				|| in_array($screen->base, ['post', 'post-new'], true)                          // Classic
			),
			'isIE' => $is_IE,
			'labelLanguage' => (self::get_language()) ? self::get_language() : substr(get_locale(), 0, 2),		// Place names on MapLibre GL and Mapbox GL
			'language' => self::get_language(),
			'liq' => self::get_api_keys()->liq,
			'mapbox' => self::get_api_keys()->mapbox,
			'mapboxglVersion' => self::MAPBOXGL_VERSION,
			'nonce' => wp_create_nonce('mappress'),
			'oid' => ($post) ? $post->ID : null,	// Note: GT => numeric, classic => string
			'otype' => ($post) ? 'post' : null,		// Not for users yet
			'pro' => self::$pro,
			'ssl' => self::is_ssl(),                // SSL is needed for 'your location' in directions
			'standardIcons' => (self::$pro) ? Mappress_Icons::$standard_icons : null,
			'standardIconsUrl' => (self::$pro) ? Mappress_Icons::$standard_icons_url : null,
			'tileService' => self::get_tile_service(),
			'userStyles' => self::get_user_styles(),
			'styler' => defined('MAPP_STYLER'),
			'userIcons' => (self::$pro) ? Mappress_Icons::get_user_icons() : null,
			'version' => self::$version
		);

		// Tile providers.  Parameter fresh=true was removed with 2.94.8.
		$l10n['options']['tileProviders'] = array(
			'ofm' => array('attribution' => '<a href="https://openfreemap.org" target="_blank">OpenFreeMap</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a>'),                
			'mapbox' => array(
				'attribution' => ['<a href="https://www.mapbox.com/about/maps" target="_blank">&copy; Mapbox</a>', '<a href="https://www.openstreetmap.org/about/" target="_blank">&copy; OpenStreetMap</a>' ],
				'url' => '{url}/tiles/256/{z}/{x}/{y}{r}?access_token={token}',
				'zoomOffset' => 0
			),
		);
		
		// Mapbox's classic styles.  Leaflet draws them as raster tiles and Mapbox GL draws them natively, with the same ids,
		// so a site's default style and its maps' styles look the same when it moves from Leaflet to Mapbox GL
		$mapbox_classic = array(
			array('id' => 'streets', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Streets', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/streets-v11'),
			array('id' => 'outdoors', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Outdoors', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/outdoors-v11'),
			array('id' => 'light', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Light', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/light-v10'),
			array('id' => 'dark', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Dark', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/dark-v10'),
			array('id' => 'satellite', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Satellite', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/satellite-v9'),
			array('id' => 'satellite-streets', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Satellite Streets', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/satellite-streets-v11')
		);

		// Default styles
		if (Mappress::$options->engine == 'mapboxgl') {
			// Shipped thumbnails: the Static Images API cannot render Standard ("Unsupported rasterarray
			// tileset format: mapbox.mapbox-landmark-icons-v1"), and could not show theme / lightPreset anyway.
			$images = Mappress::$baseurl . '/images/';

			// Mapbox GL's own: all but Satellite are Mapbox Standard with a runtime 'config' (theme /
			// lightPreset), applied by mapp-maplibre.js after the style loads.  Their ids are their own:
			// light / dark / satellite belong to the classic styles, which follow.
			$styles = array(
				array('id' => 'standard', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Standard', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/standard', 'imageUrl' => $images . 'mapboxgl-standard.png'),
				array('id' => 'muted', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Standard Muted', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/standard', 'imageUrl' => $images . 'mapboxgl-muted.png', 'config' => array('theme' => 'faded')),
				array('id' => 'standard-light', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Standard Light', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/standard', 'imageUrl' => $images . 'mapboxgl-light.png', 'config' => array('theme' => 'monochrome')),
				array('id' => 'standard-dark', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Standard Dark', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/standard', 'imageUrl' => $images . 'mapboxgl-dark.png', 'config' => array('theme' => 'monochrome', 'lightPreset' => 'night')),
				array('id' => 'standard-satellite', 'type' => 'standard', 'provider' => 'mapbox', 'name' => __('Standard Satellite', 'mappress-google-maps-for-wordpress'), 'url' => 'mapbox://styles/mapbox/standard-satellite', 'imageUrl' => $images . 'mapboxgl-satellite.png'),
			);

			// Classic styles first: the first style is the fallback (mappLib.getStyle), and it must be Streets as it is for Leaflet
			$styles = array_merge($mapbox_classic, $styles);
		} else if (Mappress::$options->engine != 'google') {
			$tile_service = self::get_tile_service();
			switch ($tile_service) { 
				case 'mapbox' :
					$styles = $mapbox_classic;
					break;
				case 'ofm' :
				default:
					$styles = array(
							array('id' => 'liberty', 'type' => 'standard', 'provider' => 'ofm', 'name' => __('Liberty', 'mappress-google-maps-for-wordpress'), 'url' => 'https://tiles.openfreemap.org/styles/liberty', 'imageUrl' => Mappress::$baseurl . '/images/ofm-liberty.png'),
							array('id' => 'bright', 'type' => 'standard', 'provider' => 'ofm', 'name' => __('Bright', 'mappress-google-maps-for-wordpress'), 'url' => 'https://tiles.openfreemap.org/styles/bright', 'imageUrl' => Mappress::$baseurl . '/images/ofm-bright.png'),
							array('id' => 'positron', 'type' => 'standard', 'provider' => 'ofm', 'name' => __('Positron', 'mappress-google-maps-for-wordpress'), 'url' => 'https://tiles.openfreemap.org/styles/positron', 'imageUrl' => Mappress::$baseurl . '/images/ofm-positron.png'),
							array('id' => 'dark', 'type' => 'standard', 'provider' => 'ofm', 'name' => __('Dark', 'mappress-google-maps-for-wordpress'), 'url' => Mappress::$baseurl . '/lib/maplibre/ofm-dark-legible.json', 'imageUrl' => Mappress::$baseurl . '/images/ofm-dark.png'),					
					);
					break;                  
			}
		} else {
			// Google styles
			$styles = array(
				array( 'id' => 'roadmap', 'type' => 'standard', 'provider' => 'google', 'name' => __('Roadmap', 'mappress-google-maps-for-wordpress'), 'imageUrl' => Mappress::$baseurl . '/images/roadmap.png'),
				array( 'id' => 'terrain', 'type' => 'standard', 'provider' => 'google', 'name' => __('Terrain', 'mappress-google-maps-for-wordpress'), 'imageUrl' => Mappress::$baseurl . '/images/terrain.png'),
				array( 'id' => 'satellite', 'type' => 'standard', 'provider' => 'google', 'name' => __('Satellite', 'mappress-google-maps-for-wordpress'), 'imageUrl' => Mappress::$baseurl . '/images/satellite.png'),
				array( 'id' => 'hybrid', 'type' => 'standard', 'provider' => 'google', 'name' => __('Hybrid', 'mappress-google-maps-for-wordpress'), 'imageUrl' => Mappress::$baseurl . '/images/hybrid.png'),
			);
		}
		$l10n['options']['standardStyles'] = $styles;

		// Send filters with labels (but no values)
		if (self::$pro) {
			foreach(self::$options->filters as $type => $filters) {
				foreach($filters as $atts) {
					$filter = new Mappress_Filter($atts);
					$l10n['options']['filters'][$type][] = $filter;
				}
			}
		}
		
		// Escape poi fields
		if (isset(self::$options->poiFields)) 
			$l10n['options']['poiFields'] = Mappress_Settings::sanitize_poi_fields(self::$options->poiFields);		

		// Global settings
		$options = array('alignment', 'clustering', 'clusteringOptions', 'country', 'defaultIcon', 'directions', 'directionsList', 'distanceList',
		'directionsPopup', 'directionsServer', 'directionsText', 'engine', 'filter', 'filterMaps', 'filtersOpen', 'filtersPos', 'geocoder', 'geolocate',
		'highlight', 'highlightIcon', 'iconScale', 'initialOpenInfo', 'layout', 'lines', 'lineOpts',
		'mashupClick', 'menuControl', 'mini', 'poiList', 'poiListKml', 'poiListOpen', 'poiListPageSize', 'poiListViewport', 'poiZoom', 'radius', 'scrollWheel', 'search', 'searchMaps',
		'searchBox', 'searchParam', 'searchPlaceholder', 'size', 'sizes', 'sort', 'spiderfy', 'spiderfyColor', 'streetViewControl', 'style', 'thumbHeight', 'thumbWidth', 'thumbs', 'thumbsList', 'thumbsPopup', 
		'tooltips', 'units', 'userLocation');

		foreach($options as $option) {
			if (isset(self::$options->$option)) {
				$l10n['options'][$option] = self::$options->$option;
			}
		}

		return apply_filters('mappress_options', $l10n);
	}

	static function map_library() {
		self::scripts_enqueue('backend');
		echo '<div id="mapp-library" class="mapp-library"></div>';
		wp_editor('', 'mapp-library-tinymce');
	}

	/**
	* Add KML/KMZ as valid mime types
	*
	* @param mixed $mimes
	*/
	static function mime_types($mimes) {
		// Additional entries must match WP, which use finfo_file(), e.g. KML => text/xml
		$mimes['kml'] = 'text/xml';			// Real type: 'application/vnd.google-earth.kml+xml';
		$mimes['kmz'] = 'application/zip';	// Real type: 'application/vnd.google-earth.kmz';
		$mimes['gpx'] = 'text/xml';			// Real type: 'application/gpx+xml';
		return $mimes;
	}

	static function plugin_action_links($links, $file) {
		$settings_link = "<a href='" . admin_url("admin.php?page=mappress") . "'>" . __('Settings', 'mappress-google-maps-for-wordpress') . "</a>";
		$support_link = "<a href='" . admin_url("admin.php?page=mappress_support") . "'>" . __('Support', 'mappress-google-maps-for-wordpress') . "</a>";
		array_unshift($links, $settings_link, $support_link);
		return $links;
	}

	static function plugins_loaded() {
		load_plugin_textdomain('mappress-google-maps-for-wordpress', false, dirname(self::$basename) . '/languages');
	}

	static function script($script) {
		return "\r\n<script type='text/javascript'>\r\n$script\r\n</script>";
	}

	static function script_loader_tag($tag, $handle, $src) {
		// Deregister
		if (self::$options->engine == 'google' && self::$options->deregister && self::$loaded && (stripos($src, 'maps.googleapis.com') !== false || stripos($src, 'maps.google.com')))
			return '';

		// Shield scripts from JS optimizers (SiteGround Speed Optimizer, WP Rocket, LiteSpeed, Cloudflare Rocket Loader, etc.).  
		// Autoptimize ignores these attributes (it excludes by script path).  It is deliberately NOT excluded there: it defers
		// MapPress together with React and the other scripts MapPress needs, which works.  Excluding only MapPress would run
		// it before them ('React is not defined')
		// Re-minifying maplibre-gl bundle corrupts its style parser, producing a silent blank map and the "Cannot read properties of undefined (reading 'kind')" console error.
		if (strpos($handle, 'mappress') === 0) {
			$skip = ' data-no-optimize="1" data-no-minify="1" data-no-defer="1" data-cfasync="false" data-wpr-no-optimize="1" ';
			$tag = preg_replace('/<script\s/', '<script' . $skip, $tag, 1);
		}

		return $tag;
	}

	static function scripts_enqueue($type = 'frontend', $scripts = null) {
		if (self::$loaded)
			return;
		else
			self::$loaded = true;

		// Don't output frontend scripts if using iframes
		if (!$scripts && $type == 'frontend' && self::$options->iframes)
			return;

		if ($scripts) {
			// Some plugins add 'defer' using script_loader_tag, which interferes with script loading, so remove it
			$nodefer = function ($tag, $handle) { return str_ireplace('defer="defer"', '', $tag); };
			add_filter('script_loader_tag', $nodefer, 999);
			$scripts->enqueue('mappress');
			$scripts->localize('mappress', 'mappl10n', self::l10n());
			remove_filter('script_loader_tag', $nodefer, 999);
		} else {
			wp_enqueue_script('mappress');
			wp_localize_script('mappress', 'mappl10n', self::l10n());

			if ($type == 'backend' || $type == 'settings')
				wp_enqueue_script('mappress_admin');

			// The map editor opens the media library (POI images, KML / GPX upload) on screens that don't load it themselves, e.g. post lists
			if ($type == 'backend' && is_admin() && current_user_can('upload_files'))
				wp_enqueue_media();

			if ($type == 'settings') {
				if (function_exists('wp_enqueue_code_editor'))
					wp_enqueue_code_editor(array( 'type' => 'php' ));
			}
		}

		// Templates (iframes always queue in footer)
		$footer = ($scripts) ? true : self::is_footer();
		$templates = array('map-item', 'map-popup', 'mashup-popup', 'mashup-item', 'user-mashup-item', 'user-mashup-popup');
		foreach($templates as $template_name)
			Mappress_Template::enqueue_template($template_name, $footer);
	}

	static function scripts_register($scripts = null) {
		$dev = self::is_dev();
		$footer = ($scripts) ? false : self::is_footer();

		// Directories
		$lib = ($dev) ? "https://localhost/$dev/wp-content/plugins/mappress-google-maps-for-wordpress/lib" : self::$baseurl . '/lib';
		$js = ($dev) ? "https://localhost/$dev/wp-content/plugins/mappress-google-maps-for-wordpress/build" : self::$baseurl . '/build';

		// Dependencies
		$deps = array('react', 'react-dom', 'wp-i18n');
		$engine = self::$options->engine;
		if ($engine == 'maplibre') {
			$deps[] = 'mappress-maplibre';
		} else if ($engine == 'leaflet') {
			$deps[] = 'mappress-leaflet';

			// Maplibre dependencies for ofm (on top of leaflet)
			$tile_service = self::get_tile_service();            
			if ($tile_service == 'ofm') {
				$deps[] = 'mappress-maplibre';
				$deps[] = 'mappress-leaflet-maplibre';
			}                 
		}
						
		$admin_deps = array('mappress', 'wp-blocks', 'wp-components', 'wp-compose', 'wp-core-data', 'wp-element', 'wp-media-utils', 'wp-i18n', 'wp-notices', 'wp-url');

		$register = array(
			array("mappress-leaflet", $lib . '/leaflet/leaflet.js', null, null, $footer),
			array("mappress-maplibre", $lib . '/maplibre/maplibre-gl.js', null, '5.24.1', $footer),
			array("mappress-leaflet-maplibre", $lib . '/maplibre/leaflet-maplibre-gl.js', null, '0.0.22', $footer),
			array('mappress', $js . "/index_mappress.js", $deps, self::$version, $footer),
			array('mappress_admin', $js . "/index_mappress_admin.js", $admin_deps, self::$version, $footer)
		);
														
		foreach($register as $script) {
			if ($scripts)
				$scripts->add($script[0], $script[1], $script[2], $script[3], $script[4]);
			else
				wp_register_script($script[0], $script[1], $script[2], $script[3], $script[4]);
		}

		// I18N
		if (function_exists('wp_set_script_translations')) {
			if ($scripts) {
				$scripts->set_translations('mappress', 'mappress-google-maps-for-wordpress', self::$basedir . '/languages');
				$scripts->set_translations('mappress_admin', 'mappress-google-maps-for-wordpress', self::$basedir . '/languages');
			} else {
				wp_set_script_translations('mappress', 'mappress-google-maps-for-wordpress', self::$basedir . '/languages');
				wp_set_script_translations('mappress_admin', 'mappress-google-maps-for-wordpress', self::$basedir . '/languages');
			}
		}
	}

	/**
	* Scrub attributes
	* The WordPress shortcode API passes shortcode attributes in lowercase and with boolean values as strings (e.g. "true")
	* Converts atts to lowercase, replaces boolean strings with booleans, and creates arrays from comma-separated attributes
	*
	* Returns empty array if $atts is empty or not an array
	*/
	static function scrub_atts($atts=null) {
		if (!$atts || !is_array($atts))
			return array();
			
		// Sanitize, single quotes could be used for xss JS
		foreach($atts as $key => $value) {
			if (is_string($value))
				$atts[$key] = esc_attr($value);
		}

		$atts = self::string_to_boolean($atts);

		// Shortcode attributes are lowercase so convert everything to lowercase
		$atts = array_change_key_case($atts);

		// Gutenberg classes
		if (isset($atts['classname'])) {
			$atts['class'] = trim((isset($atts['class']) ? $atts['class'] . ' ' : '') . $atts['classname']);
			unset($atts['classname']);
		}        
		
		// Map options - includes both leaflet and Google
		foreach(array('disableDefaultUI', 'disableDoubleClickZoom', 'draggable', 'dragging', 'fullscreenControl', 'geolocate', 'keyboard',
			'keyboardShortcuts', 'mapTypeControl', 'maxZoom', 'minZoom', 'panControl', 'rotateControl', 'scaleControl',
			'scrollwheel', 'scrollWheelZoom', 'streetViewControl', 'zoomControl') as $opt) {
			$lcopt = strtolower($opt);
			if (isset($atts[$lcopt])) {
				$atts['mapopts'][$opt] = $atts[$lcopt];
				unset($atts[$lcopt]);
			}
		}

		// For center = 'post', use location of first poi in first map
		if (isset($atts['center']) && $atts['center'] == 'post') {
			global $post;
			$maps = Mappress_Map::get_list('post', $post->ID, 'ids');
			$map = ($maps) ? Mappress_Map::get($maps[0]) : null;
			$atts['center'] = ($map && $map->pois) ? $map->pois[0]->point['lat'] . ',' . $map->pois[0]->point['lng'] : null;
		}

		// Convert GT 'align' to 'alignment'
		if (isset($atts['align']))
			$atts['alignment'] = $atts['align'];

		// Change legacy center='user' to geolocation='true'
		if (isset($atts['center']) && strtolower($atts['center']) == 'user') {
			$atts['center'] = null;
			$atts['geolocate'] = true;
		}
							 
		return $atts;
	}

	// Prevent SGO optimizer minification
	static function sgo_exclude($exclude_list) {
		return array_merge((array) $exclude_list, array(
			'mappress-leaflet', 'mappress-maplibre', 'mappress-leaflet-maplibre', 'mappress', 'mappress_admin'
		));        
	}    
	
	/**
	* Map shortcode
	*
	*/
	static function shortcode_map($atts='') {
		global $post;

		if (self::is_admin() || is_feed())
			return;

		$atts = self::scrub_atts($atts);

		// Determine what to show
		$mapid = (isset($atts['mapid'])) ? $atts['mapid'] : null;

		// On archive pages, $post isn't set
		if (!$mapid && !$post)
			return;

		if ($mapid) {
			// Show map by mapid
			$map = Mappress_Map::get($mapid);
		} else {
			// Get the first map attached to the post
			$maps = Mappress_Map::get_list('post', $post->ID);
			$map = (isset ($maps[0]) ? $maps[0] : false);
		}

		if (!$map)
			return;

		// A map in the trash isn't shown.  Editors get a note explaining why
		if ($map->status == 'trashed') {
			if (!current_user_can(self::cap()))
				return;
			$link = sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=mappress_maps')), __('map library', 'mappress-google-maps-for-wordpress'));
			return "<div class='mapp-help-warning'>" . sprintf(__('Map %1$d is in the trash, so it is not displayed.  Restore it from the %2$s.', 'mappress-google-maps-for-wordpress'), $map->mapid, $link) . "</div>";
		}

		// A map attached to a post is only shown to visitors who can read that post (template_redirect has the same rule for iframes).
		// That includes the post's own map, because widgets and theme templates run this outside the post content.
		// When the map is placed on another post, editors get a note explaining why visitors can't see it
		$note = '';
		if ($map->otype == 'post' && $map->oid) {
			$status_obj = get_post_status_object(get_post_status($map->oid));
			$public = $status_obj && $status_obj->public && !get_post_field('post_password', $map->oid);
			if (!$public && current_user_can(self::cap()) && (!$post || $post->ID != $map->oid)) {
				$link = sprintf('<a href="%s">%s</a>', esc_url(get_edit_post_link($map->oid)), esc_html(get_the_title($map->oid)));
				$note = "<div class='mapp-help-warning'>" . sprintf(__('Visitors cannot see this map because it is attached to a post that is not public: %s.  Make the post public, or detach the map from it.', 'mappress-google-maps-for-wordpress'), $link) . "</div>";
			}
			if (!self::can_read_post($map->oid))
				return $note;
		}

		return $map->display($atts) . $note;
	}

	/**
	* Mashup shortcode
	*
	*/
	static function shortcode_mashup($atts='') {
		if (self::is_admin() || is_feed())
			return;

		$atts = self::scrub_atts($atts);
		return self::get_mashup($atts);
	}

	static function string_to_boolean($data) {
		if ($data === 'false')
			return false;

		if ($data === 'true')
			return true;

		if (is_array($data)) {
			foreach($data as &$datum)
				$datum = self::string_to_boolean($datum);
		}
		return $data;
	}

	static function styles_enqueue($type, $styles = null) {
		global $wp_styles;
		$styles = ($styles) ? $styles : $wp_styles;

		$styles->enqueue('mappress-leaflet');
		$styles->enqueue('mappress');

		if ($type == 'frontend')
			$styles->enqueue('mappress-custom');
		else if ($type == 'backend' || $type == 'settings')
			$styles->enqueue('mappress-admin');
	}

	static function styles_register($styles = null) {
		$styles = ($styles) ? $styles : wp_styles();

		$deps = array();

		// MapLibre CSS.  Mapbox GL's library and stylesheet come from Mapbox's CDN, so they aren't enqueued: a tag in
		// the page would reach Mapbox before consent.  The engine loads them instead (mappMapboxgl.load in mapp-maplibre.js).
		if (self::$options->engine == 'maplibre') {
			$styles->add('mappress-maplibre', self::$baseurl . '/lib/maplibre/maplibre-gl.css', null, '5.24.1');
			$deps[] = 'mappress-maplibre';
		}

		// Leaflet CSS
		else if (self::$options->engine == 'leaflet') {
			$styles->add('mappress-leaflet', self::$baseurl . '/lib/leaflet/leaflet.css', null, '1.9.4');
			$deps[] = 'mappress-leaflet';
			
			// Openfreemap / maplibre
			$tile_service = self::get_tile_service();
			if ($tile_service == 'ofm') {
				$styles->add('mappress-maplibre', self::$baseurl . '/lib/maplibre/maplibre-gl.css', null, '5.24.1');
				$deps[] = 'mappress-maplibre';
			}
		}

		// Frontend
		$styles->add('mappress', self::$baseurl . '/css/mappress.css', $deps, self::$version);

		// Admin CSS
		$styles->add('mappress-admin', self::$baseurl . '/css/mappress_admin.css', array('mappress', 'wp-edit-blocks'), self::$version);

		 // Mappress CSS from theme directory
		if ( is_readable( get_stylesheet_directory() . '/mappress.css' ) )
			$file = get_stylesheet_directory_uri() . '/mappress.css';
		elseif ( is_readable( get_template_directory() . '/mappress.css' ) )
			$file = get_template_directory_uri() . '/mappress.css';         
		if (isset($file)) {
			$styles->add('mappress-custom', $file, array('mappress'), self::$version);
		}
	}

	static function template_redirect() {
		header("HTTP/1.1 200 OK");

		// Convert strings to booleans
		$args = array_map(function($arg) { if ($arg  == 'true') return true; if ($arg == 'false') return false; return $arg; }, $_GET);

		if (isset($args['mapid'])) {
			$map = Mappress_Map::get($args['mapid']);
			if (!$map || $map->status == 'trashed')
				die("<html><body><!-- Bad mapid --></body></html>");

			// A map attached to a post is only shown to visitors who can read that post
			if ($map->otype == 'post' && $map->oid && !self::can_read_post($map->oid))
				die("<html><body><!-- Bad mapid --></body></html>");
		} elseif (isset($args['transient'])) {
			// Only transients created for iframes (see Mappress_Map::display_web_component) may be read
			$is_iframe_transient = is_string($args['transient']) && strpos($args['transient'], 'mapp-iframe-') === 0;
			$mapdata = ($is_iframe_transient) ? get_transient($args['transient']) : null;
			if (!$mapdata)
				die("<html><body><!-- Bad map transient --></body></html>");
			$map = new Mappress_Map($mapdata);
		} else {
			$map = new Mappress_Map();
		}

		// The request may not change which object a map belongs to.  A signed query is read below.
		$token = (isset($args['queryToken'])) ? $args['queryToken'] : null;
		unset($args['oid'], $args['pois'], $args['queryToken'], $args['querytoken']);
		if (isset($args['mapid']) || isset($args['transient']))
			unset($args['otype']);
		elseif (isset($args['otype']))
			$args['otype'] = ($args['otype'] == 'user') ? 'user' : 'post';

		$map->update($args);
		$map->layout = 'left';

		// Mashups: a signed query is the author's and replaces any query in the request.  A query that isn't signed comes
		// from the request (pages cached before signing), so it is limited by the rules for visitors.
		$otype = ($map->otype == 'user') ? 'user' : 'post';
		$base = (class_exists('Mappress_Query')) ? Mappress_Query::verify($token, $otype) : null;
		$map->queryToken = null;
		if ($base !== null)
			$map->query = $base;

		// Hydrate POIs for mashups.  POIs are prepared here, once: the query prepares its own, other maps are prepared directly
		if ($map->query && class_exists('Mappress_Query')) {
			$query = ($base !== null) ? Mappress_Query::trusted_query($map->query, $otype) : Mappress_Query::request_query($map->query, $otype);
			$result = Mappress_Query::query(array('query' => $query, 'otype' => $otype));
			$map->pois = $result->pois;
		} else {
			$map->prepare();
		}

		echo self::get_iframe($map, $base !== null);
		die();
	}

	/**
	* Automatic map display.
	* If set, the [mappress] shortcode will be prepended/appended to the post body, once for each map
	* The shortcode is used so it can be filtered - for example WordPress will remove it in excerpts by default.
	*
	* @param mixed $content
	*/
	static function the_content($content="") {
		global $post;
		global $wp_current_filter;

		$autodisplay = self::$options->autodisplay;

		// No auto display
		if (!$autodisplay || $autodisplay == 'none')
			return $content;

		// Check if in the loop, to prevent conflicts with JetPack - see http://wordpress.org/support/topic/easy-adsense-lite-and-jetpack
		if (!in_the_loop())
			return $content;

		// Don't add the shortcode for feeds or admin screens
		if (is_feed() || self::is_admin())
			return $content;

		// No shortcode if post is password protected
		if (post_password_required())
			return $content;

		// If this is an excerpt don't attempt to add the map to it
		if (in_array('get_the_excerpt', $wp_current_filter))
			return $content;

		// Don't auto display if the post already contains a MapPress shortcode
		if (stristr($content, '[mappress') !== false || stristr($content, '[mashup') !== false)
			return $content;

		// Don't auto display if the post already contains GT block
		if (stristr($content, 'wp:mappress/map') !== false)
			return $content;

		// Get maps associated with post
		$mapids = Mappress_Map::get_list('post', $post->ID, 'ids');
		if (empty($mapids))
			return $content;

		// Add the shortcode once for each map
		$shortcodes = "";
		foreach($mapids as $mapid)
			$shortcodes .= '<p>[mappress mapid="' . $mapid . '"]</p>';

		if ($autodisplay == 'top')
			return $shortcodes . $content;
		else
			return $content . $shortcodes;
	}

	static function to_atts($vars) {
		$vars = is_object($vars) ? $vars : (object) $vars;
		$results = array();
		foreach($vars as $name => $value) {
			if ($value === null || $value === '')
				continue;

			$lcname = strtolower($name);        // Only lowercase is allowed

			if (is_object($value) || is_array($value))
				$result = sprintf("%s='%s'", $lcname, json_encode($value, JSON_HEX_APOS));
			else if (is_bool($value))
				$result = sprintf("%s='%s'", $lcname, ($value) ? 'true' : 'false');
			else
				$result = "$lcname='" . str_replace(array("'", '"', '<', '>'), array('&apos;', '&quot;', '&lt;', '&gt;'), $value) . "'";

			$results[] = $result;
		}
		return join(' ', $results);
	}

	/**
	* Scripts & styles for frontend
	* CSS is loaded from: child theme, theme, or plugin directory
	*/
	static function wp_enqueue_scripts() {
		self::styles_enqueue('frontend');

		// Load scripts in header if needed
		if (!self::is_footer())
			self::scripts_enqueue();
	}

	static function wp_head() {
		echo "\r\n<!-- MapPress Easy Google Maps " . esc_html__('Version', 'mappress-google-maps-for-wordpress') . ':' . esc_html(self::$version) . " (https://www.mappresspro.com) -->\r\n";        
	}

	static function wpmu_drop_tables($tables, $blog_id) {
		global $wpdb;
		$tables[] = $wpdb->get_blog_prefix($blog_id) . 'mapp_maps';
		return $tables;
	}
}

$mappress = new Mappress();
?>