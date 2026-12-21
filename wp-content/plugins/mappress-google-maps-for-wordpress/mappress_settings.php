<?php
/**
* Options
*/
class Mappress_Options extends Mappress_Obj {
	var $acf,
		$alignment,
		$autoicons,
		$autoupdate,
		$apiKey,
		$apiKeyServer,
		$autodisplay,
		$betas = false,
		$clustering = false,
		$clusteringOptions,
		$columnPostTypes = array('post', 'page'),
		$country,
		$defaultIcon,
		$deregister = true,
		$directions = 'google',
		$directionsList = false,
		$directionsPopup = true,
		//$directionsServer = 'https://maps.google.com',
		$directionsText = '',
		$distanceList = false,				// Show each POI's distance from the last search in the POI list
		$engine = 'maplibre',
		$engineAuto = '',					// 'switched' = an update moved this site from Leaflet to MapLibre GL, 'reverted' = the site went back
		$filter = true,	
		$filterMaps = false,
		$filters = array('poi' => array(), 'post' => array(), 'user' => array()),
		$filtersOpen = false,
		$filtersPos = 'top',
		$footer = true,
		$geocoder = null,
		$geolocate = false,
		$highlight,
		$highlightIcon,
		$iconScale,
		$iframes,
		$initialOpenInfo,
		$language,
		$layout = 'left',
		$license,
		$lines,
		$lineOpts = array('color' => 'blue', 'weight' => 3, 'opacity' => 1.0),
		$liq, 
		$menuControl = true,
		$mapbox,
		$mapboxStyles = array(),	// deprecated
		$mashupBody = 'poi',
		$mashupClick = 'poi',
		$mashupKml,
		$mashupThumbs = 'post',
		$metaKeys = array('post' => array(), 'user' => array()),
		$metaSyncSave = true,
		$mini = 500,
		$poiFields,
		$poiList = true,
		$poiListKml = true,
		$poiListOpen = true,
		$poiListPageSize = 20,
		$poiListViewport = false,
		$poiZoom = 15,
		$postTypes = array('post', 'page'),
		$radius = 15,
		$scrollWheel = true,
		$search = true,
		$searchMaps = false,
		$searchBox,
		$searchParam,
		$searchPlaceholder,
		$size = 0,
		$sizes = array(
			array('width' => '100%', 'height' => '350px'),
			array('width' => '50%', 'height' => '50%'),
			array('width' => '75%', 'height' => '50%'),
			array('width' => '100%', 'height' => '50%'),
			array('width' => '100vw', 'height' => '100vh')
		),
		$sort,
		$spiderfy = true,
		$spiderfyColor,
		$style,
		$styles = array(),		// deprecated
		$stylesGoogle = array(),
		$stylesMapbox = array(),
		$stylesNeutral = array(),		// Test-only styler (MAPP_STYLER): engine-neutral styles, kept apart from the engine lists
		$thumbs = true,			// deprecated
		$thumbSize = 'medium',
		$thumbsPopup = 'left',
		$thumbsList = null,
		$thumbWidth,
		$thumbHeight,
		$tileService = 'ofm',          
		$tooltips = false,
		$units = 'metric',
		$userLocation = false,
		$submissions = array(),				// User-submitted locations: see Mappress_User_Location::options()
		$wpml = true
		;

	function __construct($options = '') {
		$this->update($options);
	}

	// Options are saved as array because WP settings API is fussy about objects
	static function get() {
		$options = get_option('mappress_options');

		// columnPostTypes was split out of postTypes; preserve existing behavior on upgrade
		if (is_array($options) && !array_key_exists('columnPostTypes', $options) && !empty($options['postTypes']))
			$options['columnPostTypes'] = $options['postTypes'];
					
		// Force iframes
		if (Mappress_Settings::iframes_required())
			$options['iframes'] = true;

		return new Mappress_Options($options);
	}

	function save() {
		return update_option('mappress_options', get_object_vars($this));
	}
}


/**
* Options menu display
*/
class Mappress_Settings {

	static function register() {
		add_action('wp_ajax_mapp_license_check', array(__CLASS__, 'ajax_license_check'));
		add_action('wp_ajax_mapp_geocode', array(__CLASS__, 'ajax_geocode'));
		add_action('wp_ajax_mapp_options_reset', array(__CLASS__, 'ajax_reset'));
		add_action('wp_ajax_mapp_option_save', array(__CLASS__, 'ajax_option_save'));
		add_action('wp_ajax_mapp_options_save', array(__CLASS__, 'ajax_options_save'));
		add_action('wp_ajax_mapp_preferences_save', array(__CLASS__, 'ajax_preferences_save'));
		add_action('wp_ajax_mapp_style_delete', array(__CLASS__, 'ajax_style_delete'));
		add_action('wp_ajax_mapp_style_save', array(__CLASS__, 'ajax_style_save'));
	}

	static function ajax_geocode() {
		global $wpdb;

		check_ajax_referer('mappress', 'nonce');

		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
			if (!$args) Mappress::ajax_response('Missing data');

		$batch_size = $args->batch_size;
		$otype = $args->otype;
		$start = $args->start;

		// Check that at least one post type is checked
		if (empty(Mappress::$options->postTypes))
			Mappress::ajax_response(__('Select at least one post type', 'mappress-google-maps-for-wordpress'));
		
		// Get keys for the object type.  If no keys, nothing to do
		$keys = (Mappress::$options->metaKeys[$otype]) ? Mappress::$options->metaKeys[$otype] : array();
		if (empty($keys))
			Mappress::ajax_response('OK', array('logs' => array(), 'errors' => array()));

		// Get all meta keys for otype, as a quoted, comma-separated list to be used in sql
		$keys = array_map(function($k) { return "'" . esc_sql($k) . "'"; }, $keys);
		$string_keys = join(',', $keys);

		$meta_table = ($otype == 'post') ? $wpdb->postmeta : $wpdb->usermeta;
		
		// Read all objects with at least ONE of the mapped keys
		$where = " WHERE meta_key IN ($string_keys)"; 
		$limit = sprintf(" LIMIT %d, %d", $start, $batch_size);        
		
		if ($otype == 'post') {
			$post_types = Mappress::$options->postTypes;
			$placeholders = implode(',', array_fill(0, count($post_types), '%s'));
			$where .= $wpdb->prepare(" AND $wpdb->posts.post_type IN ($placeholders) ", $post_types);
			$sql = "SELECT DISTINCT post_id AS oid, post_title AS title FROM $wpdb->postmeta INNER JOIN $wpdb->posts ON $wpdb->postmeta.post_id = $wpdb->posts.ID $where $limit";
		} else {
			$sql = "SELECT DISTINCT user_id AS oid, user_nicename AS title FROM $wpdb->usermeta INNER JOIN $wpdb->users ON $wpdb->usermeta.user_id = $wpdb->users.ID $where $limit";
		}

		$results = $wpdb->get_results($sql);
		$logs = array();

		// Geocode each object
		foreach($results as $result) {
			$msg = Mappress_Meta::create_meta_map($otype, $result->oid);
			$logs[] = array('otype' => $otype, 'oid' => $result->oid, 'title' => $result->title, 'msg' => $msg);
		}

		// Get errors only when finished
		$errors = (count($logs) < $batch_size) ? self::get_geocoding_errors($otype) : array();

		// For testing - mp_geocode=10 will stop after 10 rows processed
		$mp_geocode_limit = isset($_REQUEST['mp_geocode']) ? absint($_REQUEST['mp_geocode']) : 0;
		if ($mp_geocode_limit && $start > $mp_geocode_limit)
			Mappress::ajax_response('OK', array('logs' => array(), 'errors' => $errors));      
			  
		Mappress::ajax_response('OK', array('logs' => $logs, 'errors' => $errors));
	}

	static function ajax_license_check() {
		check_ajax_referer('mappress', 'nonce');

		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');
															  
		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
		if (!$args || !isset($args->license)) 
			Mappress::ajax_response('Missing data');
			
		ob_start();
		$status = Mappress::$updater->check($args->license);
		Mappress::ajax_response('OK', $status);
	}
	
	static function ajax_style_delete() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
		if (!$args || !isset($args->id))
			Mappress::ajax_response('Missing style ID');

		$options = Mappress_Options::get();
		$setting = ($options->engine == 'google') ? 'stylesGoogle' : 'stylesMapbox';
		$i = array_search($args->id, array_column($options->$setting, 'id'));

		// A styler style lives in its own list
		if ($i === false && defined('MAPP_STYLER')) {
			$setting = 'stylesNeutral';
			$i = array_search($args->id, array_column($options->$setting, 'id'));
		}

		// Not found: array_splice() would read false as index 0 and delete the FIRST style
		if ($i === false)
			Mappress::ajax_response('Style not found');

		array_splice($options->$setting, $i, 1);
		$options->save();
		Mappress::$options = $options;
		Mappress::ajax_response('OK', Mappress::get_user_styles());
	}

	// ID for a new style: the slug of its name, unique among preset and custom styles.
	// The ID is set once, so renaming a style doesn't change it.
	static function get_style_id($name) {
		$options = Mappress_Options::get();
		$used = array('streets', 'outdoors', 'light', 'dark', 'satellite', 'satellite-streets', 'standard', 'muted',
			'standard-light', 'standard-dark', 'standard-satellite', 'liberty', 'bright', 'positron',
			'roadmap', 'terrain', 'hybrid');
		foreach(array('stylesGoogle', 'stylesMapbox', 'stylesNeutral') as $setting)
			$used = array_merge($used, array_column((array) $options->$setting, 'id'));

		// No usable slug: a blank name, or one in a script that sanitize_title() can only percent-encode
		$slug = sanitize_title((string) $name);
		if (!$slug || strpos($slug, '%') !== false)
			return uniqid();

		$id = $slug;
		for ($n = 2; in_array($id, $used); $n++)
			$id = "$slug-$n";
		return $id;
	}

	// Save map style, for JSON styles will assign an ID if none exists
	static function ajax_style_save() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
		if (!$args || !isset($args->style))
			Mappress::ajax_response('Missing style');
		$style = $args->style;
		if (!is_object($style))
			Mappress::ajax_response('Missing style');            
			
		$options = Mappress_Options::get();
		$setting = ($options->engine == 'google') ? 'stylesGoogle' : 'stylesMapbox';

		// Test-only styler styles go to their own list, so they never mix with the engine's
		if (isset($style->provider) && $style->provider == 'neutral') {
			if (!defined('MAPP_STYLER'))
				Mappress::ajax_response('Styler is not enabled');
			$setting = 'stylesNeutral';
		}

		// Update if style has an ID, otherwise treat it as new and assign an ID from its name
		$id = (isset($style->id) && $style->id) ? $style->id : null;        
		$i = ($id) ? array_search($id, array_column($options->$setting, 'id')) : false;

		if ($i === false) {
			$style->id = ($id) ? $id : self::get_style_id(isset($style->name) ? $style->name : '');
			$options->{$setting}[] = $style;
		} else {
			$options->{$setting}[$i] = $style;
		}
		$options->save();
		Mappress::$options = $options;
		Mappress::ajax_response('OK', Mappress::get_user_styles());
	}

	// Save one or more options
	static function ajax_option_save() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
		if (!$args || !isset($args->settings) || !is_object($args->settings))
			Mappress::ajax_response('Missing settings');

		$options = Mappress_Options::get();
		foreach($args->settings as $setting => $value)
			$options->$setting = $value;
		$options->save();
		Mappress::ajax_response('OK');
	}    

	// Save all the options
	static function ajax_options_save() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		ob_start();

		// Receive arrays, not objects     
		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data']), true) : null;
		if (!$args) 
			Mappress::ajax_response('Internal error, missing data!');
		
		$settings = (object) $args['settings'];
		if (!$settings)
			Mappress::ajax_response('Internal error, missing settings!');

		// Convert JS object arrays to PHP associative arrays
		if (isset($settings->autoicons['values']))
			self::assoc($settings->autoicons['values'], true);
		if (isset($settings->metaKeys['post']))
			self::assoc($settings->metaKeys['post'], true);
		if (isset($settings->metaKeys['user']))
			self::assoc($settings->metaKeys['user'], true);

		// If license changed, clear cache so it re-checks on next load
		if (isset($settings->license) && $settings->license && $settings->license != Mappress::$options->license)
			Mappress::$updater->clear_cache();        

		// If all sizes were deleted, add one back in
		if (!isset($settings->sizes) || empty($settings->sizes))
		$settings->sizes = array( array('width' => '100%', 'height' => '350px') );

		// Sanitize POI fields
		if (isset($settings->poiFields)) 
			$settings->poiFields = self::sanitize_poi_fields($settings->poiFields);

		// User-submitted locations
		if (isset($settings->submissions) && class_exists('Mappress_User_Location'))
			$settings->submissions = Mappress_User_Location::sanitize_options($settings->submissions);
			
		// Sanitize dimensions
		if (isset($settings->sizes)) {
			foreach($settings->sizes as $key => &$size) {
				$size['width'] = self::sanitize_dims($size['width']);
				$size['height'] = self::sanitize_dims($size['height']);
			}
		}
			
		// Merge in old values so they're not lost, e.g. stylesMapbox and stylesGoogle
		$options = Mappress_Options::get();
		$options->update($settings);

		// A site that was moved to MapLibre GL by an update and picks another engine has gone back by choice
		if ($options->engineAuto == 'switched' && $options->engine != 'maplibre')
			$options->engineAuto = 'reverted';
				
		// Default icon may be null, in which case update will have skipped it
		if (isset($settings->defaultIcon))
			$options->defaultIcon = $settings->defaultIcon;        
		
		$options->save();
		Mappress::ajax_response('OK');
	}

	// Save one or more options
	static function ajax_preferences_save() {
		check_ajax_referer('mappress', 'nonce');
		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		$user_id = get_current_user_id();
		if (!$user_id)
			Mappress::ajax_response('No user ID');

		$args = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data'])) : null;
		if (!$args || !isset($args->preferences))
			Mappress::ajax_response('Missing data');

		$user_prefs = get_user_meta($user_id, 'mappress_preferences', true);
		$user_prefs = ($user_prefs) ? $user_prefs : (object) array();
		foreach($args->preferences as $pref => $value)
			$user_prefs->$pref = $value;
						
		update_user_meta($user_id, 'mappress_preferences', $user_prefs);
		Mappress::ajax_response('OK');
	}

	static function ajax_reset() {
		check_ajax_referer('mappress', 'nonce');

		if (!current_user_can('manage_options'))
			Mappress::ajax_response('Not authorized');

		ob_start();
		$options = new Mappress_Options();
		$options->save();
		Mappress::ajax_response('OK');
	}

	static function assoc(&$a, $to_assoc) {
		$result = [];

		if (!is_array($a) || empty($a)) {
			$a = array();
			return;
		}

		// Convert to associative
		if ($to_assoc) {
			foreach($a as $i => $row) {
				$key = $row['key'];
				$value = $row['value'];
				$result[$key] = $value;
			}
		} else {
			// Convert from associative
			foreach($a as $key => $value)
				$result[] = array('key' => $key, 'value' => $value);
		}
		$a = $result;
	}

	static function get_geocoding_errors($otype = null) {
		$geocoding_errors = array();

		if ($otype == 'post' || $otype == null) {
			$query = new WP_Query(array('meta_key' => 'mappress_error', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC'));
			foreach($query->posts as $post) {
				$geocoding_errors[] = array(
					'otype' => 'post',
					'oid' => $post->ID,
					'title' => $post->post_title,
					'msg' => get_metadata('post', $post->ID, 'mappress_error', true)
				);
			}
		}

		if ($otype == 'user' || $otype == null) {
			$query = new WP_User_Query(array('meta_key' => 'mappress_error'));
			foreach($query->results as $result) {
				$geocoding_errors[] = array(
					'otype' => 'user',
					'oid' => $result->ID,
					'title' => $result->user_nicename,
					'msg' => get_metadata('user', $result->ID, 'mappress_error', true)
				);
			}
		}

		return $geocoding_errors;
	}

	static function get_initial_state() {
		$state = array();

		// Settings
		$state = Mappress::$options;

		// User-submitted locations: send the settings with their defaults filled in
		if (class_exists('Mappress_User_Location'))
			$state->submissions = (array) Mappress_User_Location::options();

		// Don't send over styles, they're saved via ajax
		unset($state->stylesMapbox);
		unset($state->stylesGoogle);
		unset($state->stylesNeutral);

		// Convert PHP associative arrays to object arrays for JS
		self::assoc($state->autoicons['values'], false);
		self::assoc($state->metaKeys['post'], false);
		self::assoc($state->metaKeys['user'], false);

		// Setup helpers
		$helpers = array(
			'complianz' => Mappress::is_plugin_active('complianz'),
			'geocoding_errors' => self::get_geocoding_errors(),
			'icon_directory' => (class_exists('Mappress_Icons')) ? Mappress_Icons::$icons_dir : null,
			'iframes_required' => self::iframes_required(),
			'is_multisite' => is_multisite(),
			'is_super_admin' => is_super_admin(),
			'is_main_site' => is_main_site(),
			'languages' => array('' => __('Default', 'mappress-google-maps-for-wordpress'), 'ab' => 'Abkhazian', 'aa' => 'Afar', 'af' => 'Afrikaans', 'ak' => 'Akan', 'sq' => 'Albanian', 'am' => 'Amharic', 'ar' => 'Arabic', 'an' => 'Aragonese', 'hy' => 'Armenian', 'as' => 'Assamese', 'av' => 'Avaric', 'ae' => 'Avestan', 'ay' => 'Aymara', 'az' => 'Azerbaijani', 'bm' => 'Bambara', 'ba' => 'Bashkir', 'eu' => 'Basque', 'be' => 'Belarusian', 'bn' => 'Bengali', 'bh' => 'Bihari languages', 'bi' => 'Bislama', 'bs' => 'Bosnian', 'br' => 'Breton', 'bg' => 'Bulgarian', 'my' => 'Burmese', 'ca' => 'Catalan, Valencian', 'km' => 'Central Khmer', 'ch' => 'Chamorro', 'ce' => 'Chechen', 'ny' => 'Chichewa, Chewa, Nyanja', 'zh' => 'Chinese', 'cv' => 'Chuvash', 'kw' => 'Cornish', 'co' => 'Corsican', 'cr' => 'Cree', 'hr' => 'Croatian', 'cs' => 'Czech', 'da' => 'Danish', 'dv' => 'Divehi, Dhivehi, Maldivian', 'nl' => 'Dutch, Flemish', 'dz' => 'Dzongkha', 'en' => 'English', 'eo' => 'Esperanto', 'et' => 'Estonian', 'ee' => 'Ewe', 'fo' => 'Faroese', 'fj' => 'Fijian', 'fi' => 'Finnish', 'fr' => 'French', 'ff' => 'Fulah', 'gd' => 'Gaelic, Scottish Gaelic', 'gl' => 'Galician', 'lg' => 'Ganda', 'ka' => 'Georgian', 'de' => 'German', 'ki' => 'Gikuyu, Kikuyu', 'el' => 'Greek (Modern)', 'kl' => 'Greenlandic, Kalaallisut', 'gn' => 'Guarani', 'gu' => 'Gujarati', 'ht' => 'Haitian, Haitian Creole', 'ha' => 'Hausa', 'he' => 'Hebrew', 'hz' => 'Herero', 'hi' => 'Hindi', 'ho' => 'Hiri Motu', 'hu' => 'Hungarian', 'is' => 'Icelandic', 'io' => 'Ido', 'ig' => 'Igbo', 'id' => 'Indonesian', 'iu' => 'Inuktitut', 'ik' => 'Inupiaq', 'ga' => 'Irish', 'it' => 'Italian', 'ja' => 'Japanese', 'jv' => 'Javanese', 'kn' => 'Kannada', 'kr' => 'Kanuri', 'ks' => 'Kashmiri', 'kk' => 'Kazakh', 'rw' => 'Kinyarwanda', 'kv' => 'Komi', 'kg' => 'Kongo', 'ko' => 'Korean', 'kj' => 'Kwanyama, Kuanyama', 'ku' => 'Kurdish', 'ky' => 'Kyrgyz', 'lo' => 'Lao', 'la' => 'Latin', 'lv' => 'Latvian', 'lb' => 'Letzeburgesch, Luxembourgish', 'li' => 'Limburgish, Limburgan, Limburger', 'ln' => 'Lingala', 'lt' => 'Lithuanian', 'lu' => 'Luba-Katanga', 'mk' => 'Macedonian', 'mg' => 'Malagasy', 'ms' => 'Malay', 'ml' => 'Malayalam', 'mt' => 'Maltese', 'gv' => 'Manx', 'mi' => 'Maori', 'mr' => 'Marathi', 'mh' => 'Marshallese', 'ro' => 'Moldovan, Moldavian, Romanian', 'mn' => 'Mongolian', 'na' => 'Nauru', 'nv' => 'Navajo, Navaho', 'nd' => 'Northern Ndebele', 'ng' => 'Ndonga', 'ne' => 'Nepali', 'se' => 'Northern Sami', 'no' => 'Norwegian', 'nb' => 'Norwegian Bokmål', 'nn' => 'Norwegian Nynorsk', 'ii' => 'Nuosu, Sichuan Yi', 'oc' => 'Occitan (post 1500)', 'oj' => 'Ojibwa', 'or' => 'Oriya', 'om' => 'Oromo', 'os' => 'Ossetian, Ossetic', 'pi' => 'Pali', 'pa' => 'Panjabi, Punjabi', 'ps' => 'Pashto, Pushto', 'fa' => 'Persian', 'pl' => 'Polish', 'pt' => 'Portuguese', 'qu' => 'Quechua', 'rm' => 'Romansh', 'rn' => 'Rundi', 'ru' => 'Russian', 'sm' => 'Samoan', 'sg' => 'Sango', 'sa' => 'Sanskrit', 'sc' => 'Sardinian', 'sr' => 'Serbian', 'sn' => 'Shona', 'sd' => 'Sindhi', 'si' => 'Sinhala, Sinhalese', 'sk' => 'Slovak', 'sl' => 'Slovenian', 'so' => 'Somali', 'st' => 'Sotho, Southern', 'nr' => 'South Ndebele', 'es' => 'Spanish, Castilian', 'su' => 'Sundanese', 'sw' => 'Swahili', 'ss' => 'Swati', 'sv' => 'Swedish', 'tl' => 'Tagalog', 'ty' => 'Tahitian', 'tg' => 'Tajik', 'ta' => 'Tamil', 'tt' => 'Tatar', 'te' => 'Telugu', 'th' => 'Thai', 'bo' => 'Tibetan', 'ti' => 'Tigrinya', 'to' => 'Tonga (Tonga Islands)', 'ts' => 'Tsonga', 'tn' => 'Tswana', 'tr' => 'Turkish', 'tk' => 'Turkmen', 'tw' => 'Twi', 'ug' => 'Uighur, Uyghur', 'uk' => 'Ukrainian', 'ur' => 'Urdu', 'uz' => 'Uzbek', 've' => 'Venda', 'vi' => 'Vietnamese', 'vo' => 'Volap_k', 'wa' => 'Walloon', 'cy' => 'Welsh', 'fy' => 'Western Frisian', 'wo' => 'Wolof', 'xh' => 'Xhosa', 'yi' => 'Yiddish', 'yo' => 'Yoruba', 'za' => 'Zhuang, Chuang', 'zu' => 'Zulu'),
			'license_status' => (Mappress::$pro && Mappress::$options->license) ? Mappress::$updater->get_status() : null,
			'meta_fields' => self::get_meta_fields(),
			'meta_keys' => self::get_meta_keys(),
			'meta_keys_user' => self::get_meta_keys_user(),
			'post_edit' => admin_url('post.php'),
			'post_types' => self::get_post_types(),
			'preferences' => get_user_meta(get_current_user_id(), 'mappress_preferences', true),
			'taxonomies' => self::get_taxonomies(),
			'thumbnail_sizes' => self::get_thumbnail_sizes(),
			'map_stats' => (Mappress::$pro) ? null : self::get_map_stats(),
			'user_edit' => admin_url('user-edit.php')
		);
		// Php 8.2 doesn't like dynamic properties, so no $state->helpers = ...
		$state = (array) $state;
		$state['helpers'] = $helpers;

		// JSON_HEX_TAG: this is echoed into an inline <script>, so '<' and '>' must be escaped - otherwise a '</script>' in a value (e.g. a license error message) ends the block         
		return json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);        
	}

	// Free version: how many maps are attached to posts, used to make the Mashups preview specific to this site
	static function get_map_stats() {
		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';
		return $wpdb->get_row("SELECT COUNT(*) AS maps, COUNT(DISTINCT oid) AS posts FROM $maps_table WHERE otype = 'post' AND oid > 0 AND status != 'trashed'");
	}

	static function get_meta_fields() {
		for ($i = 1; $i < 7; $i++)
			$fields['address' . $i] = __('Address line ', 'mappress-google-maps-for-wordpress') . ' ' . $i;
		$fields = array_merge($fields, array('lat' => __('Latitude', 'mappress-google-maps-for-wordpress'), 'lng' => __('Longitude', 'mappress-google-maps-for-wordpress'), 'title' => __('Title', 'mappress-google-maps-for-wordpress'), 'body' => __('Body', 'mappress-google-maps-for-wordpress'), 'iconid' => __('Icon', 'mappress-google-maps-for-wordpress'), 'zoom' => __('Zoom', 'mappress-google-maps-for-wordpress')));
		return $fields;
	}

	static function get_meta_keys() {
		global $wpdb;
		$keys = $wpdb->get_col( "
			SELECT DISTINCT meta_key
			FROM $wpdb->postmeta
			WHERE meta_key NOT in ('_edit_last', '_edit_lock', '_encloseme', '_pingme', '_thumbnail_id')
			AND meta_key NOT LIKE '\_wp%'
			AND meta_key NOT LIKE '\_oembed%'
		");
		$results = (is_array($keys) && !empty($keys)) ? array_combine($keys, $keys) : array();
		return $results;
	}

	static function get_meta_keys_user() {
		global $wpdb;
		$keys = $wpdb->get_col( "
			SELECT DISTINCT meta_key
			FROM $wpdb->usermeta
			WHERE meta_key NOT IN ('first_name', 'last_name', 'nickname', 'description', 'rich_editing', 'comment_shortcuts', 'admin_color', 'jabber', 'aim',
				'yim', 'default_password_nag', 'use_ssl', 'show_admin_bar_front', 'show_welcome_panel', 'dismissed_wp_pointers', 'nav_menu_recently_edited',
				'managenav-menuscolumnshidden', 'wp_capabilities', 'wp_user_level', 'wp_dashboard_quick_press_last_post_id', 'wp_user-settings', 'wp_user-settings-time',
				'locale', 'session_tokens', 'syntax_highlighting', 'enable_custom_fields', 'mappress_dismissed', 'wp_media_library_mode', 'edit_post_per_page'
			)
			AND meta_key NOT LIKE 'closedpostboxes%'
			AND meta_key NOT LIKE 'metaboxhidden%'
			AND meta_key NOT LIKE 'meta-box-order%'
			AND meta_key NOT LIKE 'screen_layout%'
		");

		$results = (is_array($keys) && !empty($keys)) ? array_combine($keys, $keys) : array();
		return $results;
	}

	static function get_meta_values($meta_key) {
		global $wpdb;
		$sql = "SELECT DISTINCT meta_value FROM $wpdb->postmeta WHERE meta_key = %s AND meta_value != '' ORDER BY meta_value";
		$meta_values = $wpdb->get_col($wpdb->prepare($sql, $meta_key));
		$results = ($meta_values) ? array_combine($meta_values, $meta_values) : array();
		return $results;
	}

	static function get_post_types() {
		$results = array();
		$post_types = get_post_types(array('show_ui' => true, 'public' => true), 'objects');
		unset($post_types['mappress_map'], $post_types['attachment']);
		foreach($post_types as $type => $obj)
			$results[$type] = $obj->label;
		return $results;
	}


	static function get_taxonomies() {
		$results = array();
		$tax_objs = get_taxonomies(array('public' => true), 'objects');
		unset($tax_objs['post_format'], $tax_objs['wp_pattern_category']);
		foreach($tax_objs as $tax_obj)
			$results[$tax_obj->name] = $tax_obj->label;
		return $results;
	}

	static function get_thumbnail_sizes() {
		// Note: WP doesn't return dimensions http://core.trac.wordpress.org/ticket/18947
		$sizes = get_intermediate_image_sizes();
		$sizes = array_combine(array_values($sizes), array_values($sizes));
		return $sizes;
	}

	static function get_usage() {
		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';

		$usage = new stdClass();
		foreach(array('alignment', 'autodisplay', 'betas', 'engine', 'footer', 'geocoder', 'highlight', 'iframes', 'layout', 'language', 'poiList') as $key) {
			if (isset(Mappress::$options->$key))
				$usage->$key = Mappress::$options->$key;
		}
		$usage->mp_version = Mappress::VERSION;
		$usage->engineAuto = (string) Mappress::$options->engineAuto;		// '' | switched | reverted: the automatic move from Leaflet to MapLibre GL
		$usage->wp_version = get_bloginfo('version');
		$usage->gutenberg = version_compare( $GLOBALS['wp_version'], '5.0-beta', '>' ) && function_exists('is_plugin_active') && !is_plugin_active( 'classic-editor/classic-editor.php' );
		$usage->license = (Mappress::$options->license) ? true : false;
		$usage->filters = (bool) array_filter((array) Mappress::$options->filters);
		$usage->mapbox = (Mappress::$options->mapbox) ? true : false;
		$usage->tileService = Mappress::get_tile_service();			// Tiles actually shown (google, ofm or mapbox), not the raw setting
		$usage->stylesMapbox = count((array) Mappress::$options->stylesMapbox);
		$usage->style = (string) Mappress::$options->style;			// Default map style
		$usage->mapsSatellite = (int) $wpdb->get_var("SELECT count(*) FROM $maps_table WHERE obj LIKE '%\"mapTypeId\":\"satellite%'");		// Maps saved with satellite or satellite-streets
		$usage->autoicons = Mappress::$options->autoicons && isset(Mappress::$options->autoicons['key']);
		$usage->multisite = is_multisite();
		$usage->count1 = $wpdb->get_var("SELECT count(*) from $maps_table");
		$usage->complianz = Mappress::is_plugin_active('complianz');
		$usage->wpml = class_exists('SitePress');			// Same check as Mappress_WPML::register()
		$wpgm_table = $wpdb->prefix . 'wpgmza_maps';			// WP Go Maps: their maps, and maps imported from them
		$usage->wpgm = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($wpgm_table))) == $wpgm_table) ? (int) $wpdb->get_var("SELECT count(*) FROM $wpgm_table WHERE active = 0") : 0;
		$usage->wpgmImported = (int) $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM $maps_table WHERE obj LIKE %s", '%' . $wpdb->esc_like('"source":"wpgm:') . '%'));

		// Pro features in use, as one value so the report counts each combination, e.g. "mashup,search" = mashups with search and nothing else
		$usage->mashups = (int) $wpdb->get_var("SELECT count(*) FROM $wpdb->posts WHERE post_status = 'publish' AND (post_content LIKE '%[mashup%' OR post_content LIKE '%wp:mappress/mashup%')");
		$features = array();
		if ($usage->mashups)
			$features[] = 'mashup';
		if ($usage->mashups && Mappress::$options->search)
			$features[] = 'search';
		if (array_filter((array) Mappress::$options->filters))
			$features[] = 'filters';
		if (array_filter((array) Mappress::$options->metaKeys))
			$features[] = 'fields';
		if ($usage->autoicons)
			$features[] = 'icons';
		$usage->proFeatures = ($features) ? implode(',', $features) : 'none';
		return $usage;
	}

	/**
	* Bring the review request forward, once, when the site saves a second map with markers (imported
	* maps count).  It is asked the next day, not straight after the save.  Snoozes are left alone.
	*/
	static function review_map_save($map) {
		if (get_option('mappress_review_success') || empty($map->pois) || $map->status == 'trashed')
			return;
		if (count(Mappress_Map::get_list('post', null, 'ids')) < 2)
			return;
		update_option('mappress_review_success', 1, false);

		// Only the first wait (14 days from installation) is shortened.  A later date is a snooze ('maybe later'),
		// and an earlier one means the request is already due
		$next = (int) get_option('mappress_review');
		if (!$next || ($next > time() + DAY_IN_SECONDS && $next <= time() + 14 * DAY_IN_SECONDS))
			update_option('mappress_review', time() + DAY_IN_SECONDS);
	}

	static function review_admin_notice() {
		$next = get_option('mappress_review');

		// First run: schedule the initial prompt 14 days out (screen-independent)
		if (!$next) {
			update_option('mappress_review', time() + (60 * 60 * 24 * 14));
			return;
		}

		// Not yet time (covers both the initial delay and any snooze)
		if (time() <= $next)
			return;

		// Only on screens users actually visit.
		// 'post' is excluded: the block editor suppresses admin_notices.
		$screen = get_current_screen();
		if (!$screen)
			return;
		if (!in_array($screen->base, array('dashboard', 'edit', 'plugins'), true)
			&& strpos($screen->id, 'mappress') === false)
			return;

		if (count(Mappress_Map::get_list('post', null, 'ids')) < 2)
			return;

		$review_link = sprintf("<a class='button button-primary mapp-dismiss' href='https://wordpress.org/support/plugin/mappress-google-maps-for-wordpress/reviews/?rate=5#new-post' target='_blank'>%s</a>", __("Sure, I'll leave a review", 'mappress-google-maps-for-wordpress'));
		$no_link = sprintf("<a class='button mapp-snooze' href='#'>%s</a>", __('Nope, maybe later', 'mappress-google-maps-for-wordpress'));
		$help_link = sprintf("<a class='mapp-dismiss' href='https://mappresspro.com/contact' target='_blank'>%s</a>", __('I need help using the plugin', 'mappress-google-maps-for-wordpress'));
		$body = "<div class='mapp-review'>";
		$body .= "<h3>" . __("A quick favor?", 'mappress-google-maps-for-wordpress') . "</h3>";
		$body .= "<p>" . __("Hi, I hope you're enjoying MapPress.  Would you mind taking a moment to write a brief review?  It would mean a lot to me!", 'mappress-google-maps-for-wordpress') . "</p>";
		$body .= "<p>" . "~ Chris Richardson" . "</p>";
		$body .= "<div class='mapp-review-options'>" . $review_link . $no_link . $help_link . "</div>";
		$body .= "</div>";
		Mappress::$notices['review'] = array('review', $body);
	}

	// Ask admins of some languages for a translation reviewer.  Text is English on purpose (volunteers must work in English) and not in the POT
	static function translate_admin_notice() {
		// Locale prefix => language name.  German was removed once a volunteer started reviewing it
		$languages = array('it' => 'Italian', 'ja' => 'Japanese');

		$prefix = substr(get_user_locale(), 0, 2);
		if (!isset($languages[$prefix]))
			return;

		$screen = get_current_screen();
		if (!$screen || (!in_array($screen->base, array('dashboard', 'plugins'), true) && strpos($screen->id, 'mappress') === false))
			return;

		$name = $languages[$prefix];
		$link = "<a class='button button-primary mapp-dismiss' href='https://mappresspro.com/contact' target='_blank'>I can help</a>";
		$body = "<p><strong>Help translate MapPress into $name</strong></p>"
			. "<p>Are you fluent in $name and English? I'm looking for someone to review and maintain the $name translation of MapPress on translate.wordpress.org. "
			. "In return, you'll get a free MapPress Pro license for as long as you keep the translation up to date.</p>"
			. "<p>$link</p><p>~ Chris Richardson</p>";
		Mappress::$notices['translate_' . $prefix] = array('info', $body);
	}

	/**
	* The engine that replaces Leaflet for this site, or null if it doesn't use Leaflet:
	* OpenFreeMap tiles -> MapLibre GL (same tiles, no key), Mapbox tiles -> Mapbox GL (same styles, same token)
	*/
	static function engine_switch_target() {
		if (Mappress::$options->engine != 'leaflet')
			return null;
		return (Mappress::get_tile_service() == 'mapbox') ? 'mapboxgl' : 'maplibre';
	}

	/**
	* Offer sites that use Leaflet a switch to the engine that replaces it.  Sites on Google are not asked.
	*/
	static function engine_admin_notice() {
		if (!current_user_can('manage_options'))
			return;

		$screen = get_current_screen();
		if (!$screen || (!in_array($screen->base, array('dashboard', 'plugins'), true) && strpos($screen->id, 'mappress') === false))
			return;

		// Result of a switch that was just made
		$transient = 'mappress_engine_result_' . get_current_user_id();
		$result = get_transient($transient);
		if ($result) {
			delete_transient($transient);
			if ($result === 'leaflet') {
				Mappress::$notices['engine_result'] = array('success', __('MapPress is using Leaflet again.  Leaflet will be retired soon; you can change the engine at any time in the MapPress settings, under Mapping API.', 'mappress-google-maps-for-wordpress'));
				return;
			}
			$name = ($result === 'mapboxgl') ? 'Mapbox GL' : 'MapLibre GL';
			Mappress::$notices['engine_result'] = array('success', sprintf(__('MapPress is now using %s.  You can change this at any time in the MapPress settings, under Mapping API.', 'mappress-google-maps-for-wordpress'), $name));
			return;
		}

		// An update moved this site from Leaflet to MapLibre GL: say so, and offer the way back
		if (Mappress::$options->engineAuto == 'switched' && Mappress::$options->engine == 'maplibre') {
			$url = wp_nonce_url(admin_url('admin-post.php?action=mapp_engine_revert'), 'mapp_engine_revert');
			$button = sprintf("<a class='button' href='%s'>%s</a>", esc_url($url), __('Switch back to Leaflet', 'mappress-google-maps-for-wordpress'));
			$report = sprintf("<a href='%s' target='_blank'>%s</a>", 'https://mappresspro.com/contact', __('tell us what went wrong', 'mappress-google-maps-for-wordpress'));
			$body = "<p><strong>" . __('Your maps now use MapLibre GL', 'mappress-google-maps-for-wordpress') . "</strong></p>"
				. "<p>" . __('This update switched MapPress from Leaflet to MapLibre GL, a newer way of drawing maps with smooth zooming and maps that stay sharp at every zoom level.  Your maps, markers and settings are unchanged, and no API key is needed.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . sprintf(__('Leaflet will be retired soon.  If something does not look right you can switch back for now - and please %s.', 'mappress-google-maps-for-wordpress'), $report) . "</p>"
				. "<p>" . $button . "</p>";
			Mappress::$notices['engine_auto'] = array('info', $body);
			return;
		}

		$target = self::engine_switch_target();
		if (!$target)
			return;

		// A site that chose to go back to Leaflet after the automatic switch isn't asked again
		if ($target == 'maplibre' && Mappress::$options->engineAuto == 'reverted')
			return;

		$url = wp_nonce_url(admin_url('admin-post.php?action=mapp_engine_switch'), 'mapp_engine_switch');

		if ($target == 'mapboxgl') {
			$button = sprintf("<a class='button button-primary' href='%s'>%s</a>", esc_url($url), __('Switch to Mapbox GL', 'mappress-google-maps-for-wordpress'));
			$button_free = sprintf("<a class='button' href='%s'>%s</a>", esc_url(add_query_arg('target', 'maplibre', $url)), __('Switch to MapLibre GL', 'mappress-google-maps-for-wordpress'));
			$body = "<p><strong>" . __('Switch your maps to Mapbox GL', 'mappress-google-maps-for-wordpress') . "</strong></p>"
				. "<p>" . __('MapPress can now draw your Mapbox maps with Mapbox GL, with smooth zooming and maps that stay sharp at every zoom level.  Your maps, markers, map styles and settings stay as they are, your Mapbox access token is used as before, and you can switch back at any time in the MapPress settings.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . __('Leaflet, and Mapbox maps drawn with Leaflet, will be retired soon.', 'mappress-google-maps-for-wordpress') . ' ' . __('Mapbox counts usage for Mapbox GL by map loads instead of by map tiles, so please check the usage in your Mapbox account after switching.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . __('Or switch to MapLibre GL, which is free and needs no access token.  It uses OpenFreeMap maps, so maps that use a Mapbox style, including satellite and custom styles, will show the default OpenFreeMap style.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . $button . " " . $button_free . "</p>";
			Mappress::$notices['engine_switch_mapbox'] = array('info', $body);
		} else {
			$button = sprintf("<a class='button button-primary' href='%s'>%s</a>", esc_url($url), __('Switch to MapLibre GL', 'mappress-google-maps-for-wordpress'));
			$body = "<p><strong>" . __('Switch your maps to MapLibre GL', 'mappress-google-maps-for-wordpress') . "</strong></p>"
				. "<p>" . __('MapPress now includes MapLibre GL, a newer way of drawing maps with smooth zooming and maps that stay sharp at every zoom level.  Your maps, markers and settings stay as they are, no API key is needed, and you can switch back at any time in the MapPress settings.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . __('MapLibre GL is replacing Leaflet, which will be retired soon.', 'mappress-google-maps-for-wordpress') . "</p>"
				. "<p>" . $button . "</p>";
			Mappress::$notices['engine_switch'] = array('info', $body);
		}
	}

	static function admin_post_engine_switch() {
		check_admin_referer('mapp_engine_switch');
		if (!current_user_can('manage_options'))
			wp_die(__('Not authorized', 'mappress-google-maps-for-wordpress'));

		// Same change as picking the engine in the settings: MapLibre GL draws only OpenFreeMap tiles, Mapbox GL only Mapbox tiles
		$target = self::engine_switch_target();

		// A site with Mapbox tiles can choose MapLibre GL instead of Mapbox GL
		if ($target == 'mapboxgl' && isset($_GET['target']) && $_GET['target'] == 'maplibre')
			$target = 'maplibre';

		if ($target) {
			Mappress::$options->engine = $target;
			Mappress::$options->tileService = ($target == 'mapboxgl') ? 'mapbox' : 'ofm';
			Mappress::$options->save();

			// The result notice may have been dismissed after an earlier switch
			Mappress::admin_notices_dismiss('engine_result', false);
			set_transient('mappress_engine_result_' . get_current_user_id(), $target, 300);
		}

		wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=mappress'));
		exit;
	}

	/**
	* Undo the automatic switch to MapLibre GL (the 2.98.3 upgrade step in mappress.php)
	*/
	static function admin_post_engine_revert() {
		check_admin_referer('mapp_engine_revert');
		if (!current_user_can('manage_options'))
			wp_die(__('Not authorized', 'mappress-google-maps-for-wordpress'));

		if (Mappress::$options->engineAuto == 'switched' && Mappress::$options->engine == 'maplibre') {
			Mappress::$options->engine = 'leaflet';
			Mappress::$options->tileService = 'ofm';
			Mappress::$options->engineAuto = 'reverted';
			Mappress::$options->save();

			Mappress::admin_notices_dismiss('engine_result', false);
			set_transient('mappress_engine_result_' . get_current_user_id(), 'leaflet', 300);
		}

		wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=mappress'));
		exit;
	}

	static function iframes_required() {
		if (class_exists('Jetpack') && Jetpack::is_module_active( 'infinite-scroll' ))
			return 'Jetpack infinite scroll';
	}

	static function options_page() {
		?>
			<script>var mappress_options_state=<?php echo self::get_initial_state();?>;</script>
			<div id="mapp-options-page"></div>
		<?php
	}
	
	static function sanitize_dims($dim) {
		if (!$dim)
			return $dim;
			
		$suffix = 'px';
		foreach(array('%', 'vh', 'vw') as $s)
			$suffix = (is_string($dim) && stristr($dim, $s)) ? $s : $suffix;
		return floatval($dim) . $suffix;
	}
		
	static function sanitize_poi_fields($poi_fields) {
		if (isset($poi_fields) && is_array($poi_fields)) {
			$allowed_html = wp_kses_allowed_html('post');            
			foreach($poi_fields as &$field) {
				if (isset($field['key']))
					$field['key'] = wp_kses(html_entity_decode($field['key'], ENT_QUOTES, 'UTF-8'), $allowed_html);
				
				if (isset($field['label']))
					$field['label'] = wp_kses(html_entity_decode($field['label'], ENT_QUOTES, 'UTF-8'), $allowed_html);
			}
		}
		return $poi_fields;
	}
		

	static function support_page() {
		$options = Mappress::$options;
		$initial_state = array(
			'apiKey' => $options->apiKey,
			'engine' => $options->engine,
			'isOpen' => (current_user_can('manage_options') && !empty($_REQUEST['wizard'])) ? true : false,
			'mapbox' => $options->mapbox,
		);
		?>
		<script>var mappress_support_state=<?php echo json_encode($initial_state); ?>;</script>
		<div id="mapp-support-page"></div>
		<?php
	}
}
?>