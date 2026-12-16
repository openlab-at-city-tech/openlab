<?php
class Mappress_Api extends WP_REST_Controller {
	public $namespace = 'mapp/v1';

	public function __construct() {
		add_action('rest_api_init', array($this, 'rest_api_init'));
	}

	public function counts($otype = 'post', $oid = null) {
		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';
		$otype = ($otype == 'user') ? 'user' : 'post';

		$counts = (object) array(
			'all' => $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM $maps_table WHERE status != 'trashed' AND otype = %s ", $otype)),
			'trashed' => $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM $maps_table WHERE status = 'trashed' AND otype = %s ", $otype)),
		);

		if ($oid)
			$counts->object = $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM $maps_table WHERE status != 'trashed' AND otype = %s AND oid = %d ", $otype, $oid));
		return $counts;
	}

	public function create_map($request) {
		ob_start();
		$mapdata = $request->get_json_params();

		if (!$mapdata)
			return new WP_Error('create_map', 'Map save data missing', array('status' => 400));

		$map = new Mappress_Map($mapdata);
		$result = $map->save();

		if (!$result)
			return new WP_Error('create_map', 'Internal error, your data has not been saved!');

		return $this->rest_response($map->mapid);
	}

	public function delete_map($request) {
		ob_start();
		$url_params = $request->get_url_params();
		$mapid = isset($url_params['mapid']) ? $url_params['mapid'] : null;        
		
		if (!Mappress_Map::get($mapid))
			return new WP_Error('delete_item', 'Map not found', array('status' => 404));
		
		$result = Mappress_Map::delete($mapid);

		if (!$result)
			return new WP_Error('delete_item', "Internal error when deleting map ID '$mapid'!", array('status' => 500));


		return $this->rest_response($mapid);
	}

	public function duplicate_map($request) {
		ob_start();

		$mapid = $request->get_param('mapid');
		$oid = $request->get_param('oid');

		if (!$mapid)
			return new WP_Error('map_clone', 'Missing map ID');

		$map = Mappress_Map::get($mapid);
		if (!$map)
			return new WP_Error('map_clone', 'Original map not found');

		$map->mapid = null;
		$map->metaKey = null;						// Map is no longer automatic
		$map->oid = ($oid) ? $oid : 0;				// Assign dupe to current post (editor only, library will be null)
		$map->title = sprintf(__('Copy of %s', 'mappress-google-maps-for-wordpress'), (($map->title) ? $map->title : __('Untitled', 'mappress-google-maps-for-wordpress')));

		$result = $map->save();
		if ($result === true)
			return $this->rest_response($map);
		else
			return new WP_Error('map_clone', 'Internal error when copying');
	}

	public function empty_trash($request) {
		ob_start();
		$result = Mappress_Map::empty_trash();
		if (!$result)
			return new WP_Error('empty_trash', 'Internal error when emptying trash, your data was not saved!', array('status' => 500));

		return $this->rest_response('OK');
	}
	
	public function get_counts($request) {
		ob_start();
		$otype = $request->get_param('otype');
		$oid = $request->get_param('oid');
		return $this->rest_response($this->counts($otype, $oid));
	}

	// Note that this is used only for internal reads in the editor
	/**
	* One page of maps, oldest first, without the trash.  Each map comes with what identifies its post or user on
	* another site: a post's slug and type, a user's login.
	*/
	public function export_maps($request) {
		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';

		$page = max(1, (int) $request->get_param('page'));
		$page_size = min(200, max(1, (int) $request->get_param('page_size')));

		$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $maps_table WHERE status != 'trashed'");
		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $maps_table WHERE status != 'trashed' ORDER BY mapid LIMIT %d OFFSET %d", $page_size, ($page - 1) * $page_size));

		$maps = array();
		foreach ($rows as $row) {
			$map = array('mapid' => (int) $row->mapid, 'otype' => $row->otype, 'oid' => (int) $row->oid, 'status' => $row->status, 'title' => $row->title, 'obj' => json_decode($row->obj));

			if ($row->oid && $row->otype == 'user') {
				$user = get_userdata($row->oid);
				// Login names only go to someone who can already list users
				if ($user && current_user_can('list_users'))
					$map['user'] = array('login' => $user->user_login);
			} else if ($row->oid) {
				$post = get_post($row->oid);
				if ($post)
					$map['post'] = array('name' => $post->post_name, 'type' => $post->post_type);
			}
			$maps[] = $map;
		}

		return rest_ensure_response(array(
			'version' => Mappress::VERSION,
			'total' => $total,
			'poiFields' => (Mappress::$options->poiFields) ? array_values((array) Mappress::$options->poiFields) : array(),
			'maps' => $maps,
		));
	}

	public function get_map($request) {
		ob_start();
		$mapid = $request->get_param('mapid');
		$map = ($mapid) ? Mappress_Map::get($mapid) : null;

		if (!$map)
			return new WP_Error('get_map', 'Map not found', array('status' => 404));

		return $this->rest_response($map);
	}
	
	public function get_map_schema() {
		$schema = array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title' => 'map',
			'type' => 'object',
			'properties' => array(
				'mapid' => array(
					'description' => esc_html('Unique identifier for the map.'),
					'type' => 'integer',
					'context' => array('view', 'edit'),
					'readonly' => true,
				),
				'center' => array(
					'description' => esc_html("Map center.  May be null for automatic center, or a string of lat,lng to force the center."),
					'type' => 'string',
				),
				'mapTypeId' => array(
					'description' => esc_html('Map type.  May be null, a default type (roadmap, satellite or hybrid) or the name of a custom style.'),
					'type' => 'string',
				),
				'oid' => array(
					'description' => esc_html('Object the map is linked to.  May be null, a post ID, or a user ID.'),
					'type' => 'string',
				),
				'otype' => array(
					'description' => esc_html('Object type the map is linked to, may be post or user.'),
					'type' => 'string',
					'enum' => array('post', 'user')
				),
				'pois' => array(
					'description' => esc_html('Array of map markers (POIs) to display on the map.'),
					'type' => 'array',
					'items' => array(
						'type' => 'object',
						'properties' => array(
							'address' => array(
								'description' => esc_html('POI street address.'),
								'type' => 'string',
							),
							'body' => array(
								'description' => esc_html('POI body.'),
								'type' => 'string',
							),
							'iconid' => array(
								'description' => esc_html('POI iconid, use short names like yellow for standard icons.  Custom icons must be defined in MapPress settings and include an extension like myicon.png.'),
								'type' => 'string',
							),
							'point' => array(
								'description' => esc_html('POI location.'),
								'type' => 'object',
								'properties' => array(
									'lat' => array(
										'description' => esc_html('Latitude.'),
										'type' => 'number',
									),
									'lng' => array(
										'description' => esc_html('Longitude.'),
										'type' => 'number',
									),
								),
							),
							'title' => array(
								'description' => esc_html('POI title.'),
								'type' => 'string',
							)
						)
					)
				),
				'title' => array(
					'description'  => esc_html('Title for the map in the map editor.'),
					'type'         => 'string',
				),
				'zoom' => array(
					'description'  => esc_html('Map zoom.  May be null for automatic zoom, or a number from 1-18.' ),
					'type'         => 'integer',
				),
			),
		);

		return $schema;
	}

	public function get_maps($request) {
		global $wpdb;
		$maps_table = $wpdb->prefix . 'mapp_maps';

		ob_start();

		// Allowed args are already limited and sanitized in rest_api_init
		foreach(array('filter', 'oid', 'otype', 'page', 'page_size', 'search_text', 'sort_by', 'sort_asc') as $arg)
			$$arg = $request->get_param($arg);
			
		// An unspecified otype means "post".  The widgets editor and customizer have no post context, so don't send it
		$otype = ($otype) ? $otype : 'post';            

		$where = " WHERE 1=1 ";

		if ($otype == 'post') {
			$fields = "SELECT $maps_table.mapid, $maps_table.otype, $maps_table.oid, $maps_table.status, $maps_table.title, $wpdb->posts.post_title as otitle ";
			$from = " FROM $maps_table ";
			$join = " LEFT OUTER JOIN $wpdb->posts ON ( $wpdb->posts.ID = $maps_table.oid "
				. " AND $wpdb->posts.post_status != 'auto-draft' AND $wpdb->posts.post_status != 'inherit' )";
			$where .= " AND $maps_table.otype = 'post' ";
		} else {
			// User maps, not currently displayed in picker
			$fields = "SELECT $maps_table.mapid, $maps_table.otype, $maps_table.oid, $maps_table.status, $maps_table.title, $wpdb->users.user_nicename as otitle ";            
			$from = " FROM $maps_table ";
			$join = " LEFT OUTER JOIN $wpdb->users ON ($wpdb->users.ID = $maps_table.oid) ";
			$where .= " AND $maps_table.otype = 'user' ";
		}
  
		$where .= ($filter == 'trashed') ? " AND $maps_table.status = 'trashed' " : " AND $maps_table.status != 'trashed' ";
		if ($filter == 'object' && $oid)
			$where .= $wpdb->prepare(" AND $maps_table.oid = %d ", $oid);

		if ($search_text) {
			// Can't use column alias in where
			$otitle = ($otype == 'post') ? "$wpdb->posts.post_title" : "$wpdb->users.user_nicename";            
			$where .= $wpdb->prepare(" AND ($maps_table.mapid = %s OR $maps_table.title like '%%%s%%' OR $otitle like '%%%s%%') ", $search_text, $search_text, $search_text);
		}

		$orderby = '';

		// Only "mapid" is supported; if more sort columns are added, whitelist them explicitly.
		if ($sort_by == 'mapid') 
			$orderby = " ORDER BY mapid " . (($sort_asc == 'true') ? "ASC" : "DESC");

		$page = max(1, (int)$page);
		$page_size = max(1, (int)$page_size);            
		$limit = $wpdb->prepare(" LIMIT %d, %d", ($page-1) * $page_size, $page_size);

		// Run query, then check if more results exist
		$results = $wpdb->get_results($fields . $from . $join . $where . $orderby . $limit);
		$more = $wpdb->get_var("SELECT count(*)" . $from . $join . $where . " GROUP BY $maps_table.mapid " . sprintf(" LIMIT %d, %d", $page * $page_size, 1));
		$more = ($more > 0) ? true : false;

		$maps = array();

		// Return map stubs, full map is only read when it is edited individually
		foreach($results as $result) {
			$maps[] = array(
				'mapid' => $result->mapid,
				'title' => $result->title,
				'oid' => $result->oid,
				'otype' => $result->otype,
				'otitle' => $result->otitle,
				'status' => $result->status,
				'stub' => true,
			);
		}
		return $this->rest_response(array('counts' => $this->counts($otype, $oid), 'more' => $more, 'maps' => $maps));
	}

	public function mutate_map($request) {
		ob_start();
		$url_params = $request->get_url_params();
		$mapid = isset($url_params['mapid']) ? $url_params['mapid'] : null;
		$mapdata = $request->get_param('changes');        

		if (!$mapid || !$mapdata)
			return new WP_Error('mutate_map', 'Missing parameter while mutating', array('status' => 400));

		if (!Mappress_Map::get($mapid))
			return new WP_Error('mutate_map', 'Map not found', array('status' => 404));

		$result = Mappress_Map::mutate($mapid, $mapdata);
		if (!$result)
			return new WP_Error('mutate_map', 'Internal error when mutating, your data was not saved!');

		return $this->rest_response('OK');
	}

	public function update_map($request) {
		ob_start();
		$url_params = $request->get_url_params();
		$mapid = isset($url_params['mapid']) ? $url_params['mapid'] : null;
		$mapdata = (object) $request->get_json_params();

		if (!$mapdata)
			return new WP_Error('update_map', 'Map save data missing', array('status' => 400));
		if (!$mapid || !isset($mapdata->mapid) || $mapid != $mapdata->mapid)
			return new WP_Error('update_map', 'Map ID missing', array('status' => 400));

		$map = new Mappress_Map($mapdata);
		$result = $map->save();

		if (!$result)
			return new WP_Error('update_map', 'Internal error, your data has not been saved!');

		return $this->rest_response($map->mapid);
	}    
	
	public function rest_api_init() {
		register_rest_route(
			$this->namespace,
			'/maps',
			array(
				array(               
					'methods' => 'GET',
					'callback' => array($this, 'get_maps'),
					'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
					'args' => array(                    
						'filter' => array('sanitize_callback' => 'sanitize_key', 'default' => 'all'),
						'oid' => array('sanitize_callback' => 'absint', 'default' => null),   
						'otype' => array('sanitize_callback' => 'sanitize_key', 'default' => 'post'),
						'page' => array('sanitize_callback' => 'absint', 'default' => 1),
						'page_size' => array('sanitize_callback' => 'absint', 'default' => 10),
						'search_text' => array('sanitize_callback' => 'sanitize_text_field', 'default' => ''),                        
						'sort_by' => array('sanitize_callback' => 'sanitize_key', 'default' => 'mapid'),
						'sort_asc' => array('sanitize_callback' => 'rest_sanitize_boolean', 'default' => true),
					),
				),    
				array(
					'methods' => 'POST',
					'callback' => array($this, 'create_map'),
					'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
				),
				'schema' => array($this, 'get_map_schema')
			)
		);

		// Map editing
		register_rest_route(
			$this->namespace,
			'/maps/(?P<mapid>\d+)',
			array(         
				array(
					'methods' => 'GET',
					'callback' => array($this, 'get_map'),
					'permission_callback' => function() { return current_user_can(Mappress::cap()); },
				),       
				
				array(
					'methods' => 'DELETE',
					'callback' => array($this, 'delete_map'),
					'permission_callback' => function() { return current_user_can(Mappress::cap('delete_map')); },                    
				),

				array(
					'methods' => 'POST',
					'callback' => array($this, 'update_map'),
					'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
				),

				array(
					'methods' => 'PATCH',
					'callback' => array($this, 'mutate_map'),
					'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
				),
				'schema' => array($this, 'get_map_schema'),
			)
		);
		
		// Clone 
		register_rest_route(
			$this->namespace,
			'/maps/clone/(?P<mapid>\d+)',
			array (
				'methods' => 'POST',
				'callback' => array($this, 'duplicate_map'),
				'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
				'args' => array(
					'oid' => array('sanitize_callback' => 'absint', 'default' => 0),
				),                
				'schema' => array($this, 'get_map_schema'),
			)
		);

		// Get counts	 
		register_rest_route(
			$this->namespace,
			'/maps/counts/',
			array(
				'methods' => 'GET',
				'callback' => array($this, 'get_counts'),
				'permission_callback' => function() { return current_user_can(Mappress::cap()); },                    
				'args' => array(
					'otype' => array('sanitize_callback' => 'sanitize_key'),
					'oid' => array('sanitize_callback' => 'absint'),
				)

			)
		);

		// Empty trash
		register_rest_route(
			$this->namespace,
			'/trash/empty',
			array(
				'methods' => 'POST',
				'callback' => array($this, 'empty_trash'),
				'permission_callback' => function() { return current_user_can(Mappress::cap('empty_trash')); },                    
			)
		);
		
		// Hand the maps to another site's "Copy maps from another site" (Pro, see pro/mappress_copy.php).  This side is in
		// the free plugin too, so maps can be copied from a free site
		register_rest_route(
			$this->namespace,
			'/maps/export',
			array(
				'methods' => 'GET',
				'callback' => array($this, 'export_maps'),
				'permission_callback' => function() { return current_user_can(Mappress::cap()); },
				'args' => array(
					'page' => array('sanitize_callback' => 'absint', 'default' => 1),
					'page_size' => array('sanitize_callback' => 'absint', 'default' => 50),
				),
			)
		);

		// Import
		register_rest_route(
			$this->namespace,
			'/maps/import/',
			array(
				'methods' => 'POST',
				'callback' => array('Mappress_Import', 'import'),
				'permission_callback' => function() {
					return current_user_can('manage_options');
				},
			)
		);

	}

	public function rest_response($response = null) {
		$output = trim(ob_get_clean());		// Ignore whitespace, any other output is an error

		// WP bug: when zlib active, warning messages are generated, which corrupt JSON output
		// Ticket has been open for 9 years.  Workaround is to disable flush when providing json response - may cause other conflicts!
		// https://core.trac.wordpress.org/ticket/22430, https://core.trac.wordpress.org/ticket/18525
		if (ini_get('zlib.output_compression'))
			remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

		if ($output)
			return new WP_Error('mapp', "Invalid output from fetch:\r\n$output");
		else
			return rest_ensure_response($response);
	}
}
?>