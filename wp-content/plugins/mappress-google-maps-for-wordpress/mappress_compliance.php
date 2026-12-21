<?php
class Mappress_Compliance {

	static $complianz = false;

	// Third-party services contacted by the maps output so far on this page (see services())
	static $services = array('load' => array(), 'search' => array());

	static function register() {
		if (Mappress::is_plugin_active('complianz') || defined('cmplz_premium') ) {
			self::$complianz = true;
			self::complianz();
		}
			
		// For now, RCB un-blocking is disabled
		// self::rcb();
	}

	static function complianz() {
		if (!defined('CMPLZ_GOOGLE_MAPS_INTEGRATION_ACTIVE') )
			define('CMPLZ_GOOGLE_MAPS_INTEGRATION_ACTIVE', true);

		add_filter('cmplz_known_script_tags', array(__CLASS__, 'cmplz_script'));
		add_filter('cmplz_detected_services', array(__CLASS__, 'cmplz_services'));
		add_filter('cmplz_whitelisted_script_tags', array(__CLASS__, 'cmplz_whitelist'));

		// Clear Complianz's blocked-scripts transient whenever MapPress options change,
		// so the new engine/tile-service is picked up immediately without needing ?cmplz_nocache.
		add_action('update_option_mappress_options', array(__CLASS__, 'clear_complianz_cache'));
	}

	static function clear_complianz_cache() {
		// Refresh MapPress options so we have the latest
		Mappress::$options = Mappress_Options::get();   
			 
		// Complianz uses its own cache, not standard WP transients
		if ( function_exists( 'cmplz_delete_transient' ) ) {
			cmplz_delete_transient( 'cmplz_blocked_scripts' );
		}
	}    
	
	static function cmplz_script( $tags ) {
		// OpenFreeMap + Leaflet or MapLibre: OFM does not track users and sets no cookies, so no consent
		// required.  Mapbox GL always uses Mapbox tiles (get_tile_service), and its library comes from
		// Mapbox's CDN and talks to Mapbox (token, telemetry), so it always needs consent.
		if (self::is_self_hosted() && Mappress::get_tile_service() == 'ofm') {
			return $tags;
		}

		// Iframe with google or mapbox
		if (Mappress::$options->iframes) {
			$tags[] = array(
				'name'        => 'mappress',
				//'placeholder' => 'google-maps',   // causes disconcerting flash before iframe loads
				'urls'        => array('mappress=embed'),
				'category'    => 'marketing',
				'iframe'      => 1,
			);
			return $tags;
		}
		
		if (Mappress::$options->engine == 'google' || Mappress::$options->engine == 'mapboxgl') {
			// Google Maps and Mapbox GL — require consent (track users)
			// Their libraries are loaded dynamically by index_mappress.js (not WP-enqueued scripts),
			// so we only block index_mappress.js.  Complianz fires it automatically on consent.
			$tags[] = array(
				'name' => 'mappress',
				'category' => 'marketing',
				'urls' => array(
					'build/index_mappress',
				),
				// Complianz's "accept to show" notice, instead of an empty box (see placeholder())
				'enable_placeholder' => 1,
				'placeholder' => 'google-maps',
				'placeholder_class' => 'mapp-consent',
			);
			return $tags;
		}

		else {
			// Mapbox tiles (Leaflet / MapLibre with Mapbox) -- Mapbox may track.  Block the
			// engine's library and the bundle together, library first.
			$libraries = array('leaflet' => 'leaflet.js', 'maplibre' => 'maplibre-gl.js');
			$library = isset($libraries[Mappress::$options->engine]) ? $libraries[Mappress::$options->engine] : 'leaflet.js';
			$tags[] = array(
				'name' => 'mappress',
				'category' => 'marketing',
				'urls' => array(
					$library,
					'build/index_mappress',
				),
				'enable_dependency' => true,
				'dependency' => [$library => 'index_mappress.js'],
				'enable_placeholder' => 1,
				'placeholder' => 'google-maps',
				'placeholder_class' => 'mapp-consent',
			);
			return $tags;
		}        

		return $tags;
	}

	// Add services to the list of detected items so they appear in the Complianz wizard
	// and cookie policy. Only register tracking services — OpenFreeMap is omitted because
	// it sets no cookies and does not track.
	static function cmplz_services( $services ) {
		if (Mappress::$options->engine == 'google') {
		if ( ! in_array( 'google-maps', $services ) )
			$services[] = 'google-maps';
		}

		else if (self::is_self_hosted() && Mappress::get_tile_service() == 'ofm') {
			// OpenFreeMap — no tracking, no service to register
		}

		else {
			// Mapbox tiles (Leaflet / MapLibre with Mapbox, or Mapbox GL) -- Mapbox tracks
			if ( ! in_array( 'mapbox', $services ) )
				$services[] = 'mapbox';
		}

		return $services;
	}

	// True when Complianz will hold the map until consent, so to_html() adds an empty element for its placeholder.
	// The placeholder can't go on <mappress-map> itself: Complianz replaces that element's classes, so the map
	// renders without 'mapp-layout' after consent.  The empty element is thrown away when the map renders.
	//
	// Other consent plugins can turn the element on with the 'mappress_consent_placeholder' filter, e.g.
	// add_filter('mappress_consent_placeholder', '__return_true'), and attach their own notice to .mapp-consent
	static function placeholder() {
		$default = self::$complianz && !Mappress::$options->iframes && !(self::is_self_hosted() && Mappress::get_tile_service() == 'ofm');
		return apply_filters('mappress_consent_placeholder', $default);
	}

	/**
	* For consent plugins: the third-party services contacted by the maps on the current page.
	*
	* Returns array('load' => array(...), 'search' => array(...)):
	*   load   - contacted as soon as a map loads: its tiles, plus the geocoder if a map is centered on an address
	*   search - contacted only when a visitor searches for an address (or the page is opened with the search URL parameter)
	*
	* Services are 'google', 'mapbox', 'ofm' (OpenFreeMap), 'nominatim' and 'liq' (LocationIQ).
	*
	* Maps are counted as they are output, so call this after the page content, e.g. from an output buffer or wp_footer.
	* It reports who is contacted, not whether consent is needed.
	*/
	static function services() {
		return self::$services;
	}

	// Count one map's services towards the page.  Called by Mappress_Map as each map is output.
	static function add_map($map) {
		foreach(self::map_services($map) as $when => $services)
			self::$services[$when] = array_values(array_unique(array_merge(self::$services[$when], $services)));
	}

	// Services contacted by a single map.  This mirrors what the map does in the browser: see mapp-map.js
	// (centering, hasSearch) and mapp-geocoding.js (parse).
	static function map_services($map) {
		$options = Mappress::$options;
		$load = array(Mappress::get_tile_service());
		$search = array();

		// The Google engine always uses the Google geocoder
		$geocoder = ($options->engine == 'google') ? 'google' : $options->geocoder;
		$geocoder = (empty($geocoder)) ? 'nominatim' : $geocoder;

		// A center that is an address is geocoded when the map loads, unless the map centers on the visitor instead
		$geolocate = $options->geolocate || !empty($map->geolocate) || $map->center === 'user';
		if (!$geolocate && self::is_address($map->center))
			$load[] = $geocoder;

		// Address search is a Pro feature.  The search URL parameter is geocoded whenever it is present.
		$has_search = is_bool($map->search) ? $map->search : (($map->query) ? $options->search : $options->searchMaps);
		if ((Mappress::$pro && $has_search) || !empty($options->searchParam))
			$search[] = $geocoder;

		return array('load' => array_values(array_unique($load)), 'search' => $search);
	}

	// True if a map center needs geocoding: not empty, not a lat/lng, and not a URL
	static function is_address($center) {
		if (empty($center) || !is_string($center))
			return false;

		$center = trim($center);
		if ($center === '' || substr($center, 0, 4) == 'http')
			return false;

		// "lat,lng" - the browser reads each part with parseFloat(), so only the start of each part has to be numeric
		$parts = explode(',', $center);
		if (count($parts) == 2 && preg_match('/^\s*[-+]?(\d|\.\d)/', $parts[0]) && preg_match('/^\s*[-+]?(\d|\.\d)/', $parts[1]))
			return false;

		return true;
	}

	// Leaflet and MapLibre are served from this site.  Google and Mapbox GL load from their vendors' CDNs.
	static function is_self_hosted() {
		return in_array(Mappress::$options->engine, array('leaflet', 'maplibre'), true);
	}

	// Whitelist the l10n script
	static function cmplz_whitelist($tags){
		$tags[] = 'var mappl10n';
		return $tags;      
	}
	
	/**
	* Real Cookie Banner ships a preset "Leaflet" / "OpenStreetMap" content blocker.  
	* It changes only the leaflet tag to type="application/consent".  This breaks
	* the wp_register_script() dependency chain: leaflet-maplibre-gl.js runs with L undefined and the map is blank.
	* Granting consent doesn't fix it -- RCB re-injects leaflet.js after the dependents have already run.
	*
	* MapPress serves Leaflet and MapLibre from the site's own domain, and with OpenFreeMap tiles it makes
	* no third-party request and sets no cookie, so there is nothing to consent to.  Unblock our own files.    
	**/
	static function rcb() {
		add_filter('RCB/Blocker/IsBlocked', array(__CLASS__, 'rcb_is_blocked'), 10, 3);
	}
 
	static function rcb_is_blocked($result, $link_attribute = null, $link = null) {
		if (!self::is_self_hosted())
			return $result;

		// $link is the URL.  $link_attribute is the attribute NAME ("src", "href"), so test both
		// rather than relying on either one -- the filter is undocumented and has changed shape before.
		$url = null;
		foreach (array($link, $link_attribute) as $candidate) {
			if (is_string($candidate) && $candidate !== '' && self::rcb_is_mappress_url($candidate)) {
				$url = $candidate;
				break;
			}
		}

		if ($url === null)
			return $result;

		// The library files (leaflet, maplibre) are self-hosted and make no network
		// request when they load, so blocking them only breaks the map -- always allow them.
		// index_mappress.js is the consent boundary: it's what fetches tiles.  With a third-party
		// tile service that request needs consent, so leave it (and the iframe) blocked.
		if (Mappress::get_tile_service() != 'ofm'
			&& (strpos($url, 'index_mappress') !== false || strpos($url, 'mappress=embed') !== false))
			return $result;
		// RCB >= 3.0 passes a BlockedResult object; earlier versions passed a boolean
		if (is_object($result)) {
			if (method_exists($result, 'disableBlocking'))
				$result->disableBlocking();
			else if (method_exists($result, 'setBlocked'))
				$result->setBlocked(array());
			return $result;
		}
 
		return false;
	}    
	
	/**
	* True only for assets served by this plugin from this site.  A third-party CDN copy of leaflet.js
	* is somebody else's problem and stays blocked.
	*/
	static function rcb_is_mappress_url($url) {
		$path = wp_parse_url($url, PHP_URL_PATH);
		$base = wp_parse_url(Mappress::$baseurl, PHP_URL_PATH);
		if (!$path || !$base)
			return false;
 
		// Reject cross-host URLs.  A protocol-relative or root-relative URL has no host, which is fine.
		$host = wp_parse_url($url, PHP_URL_HOST);
		if ($host && strcasecmp($host, (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0)
			return false;
 
		// Our own iframe (Settings > Misc > iframe compatibility mode)
		if (Mappress::$options->iframes && strpos($url, 'mappress=embed') !== false)
			return true;
 
		return (strpos($path, trailingslashit($base)) === 0);
	}
}