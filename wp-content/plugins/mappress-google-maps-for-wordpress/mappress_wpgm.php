<?php
/**
* Import maps from WP Go Maps (wp-google-maps).
*
* Reads their database tables directly, so there is no export/import file.  The tables stay behind when
* their plugin is deactivated, so the import works whether or not it is still active.
*
* The free version imports maps, markers, shapes and KML.  The Mappress::$pro checks mark what only Pro imports:
* categories (as a POI field + map filter), custom marker fields, custom icons and the store locator (search) setting.
*
* Each of their maps becomes one MapPress map.  The MapPress map records where it came from in its own 'source'
* field ('wpgm:' + their map ID), so importing again updates that map instead of creating a duplicate.
*/
class Mappress_Wpgm {
	static $icons = array();			// Icon URL => iconid, so each icon file is copied once
	static $result;

	static function register() {
		add_action('current_screen', array(__CLASS__, 'admin_notice'));
		add_action('admin_post_mapp_wpgm_import', array(__CLASS__, 'admin_post_import'));
	}

	static function table($name = '') {
		global $wpdb;
		return $wpdb->prefix . 'wpgmza' . (($name) ? '_' . $name : '');
	}

	static function table_exists($table) {
		global $wpdb;
		return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) == $table;
	}

	/**
	* Their maps that have not been imported yet.  'active = 0' is how they mark a map that is not deleted.
	*
	* @return array of their map IDs
	*/
	static function pending() {
		global $wpdb;

		if (!self::table_exists(self::table('maps')))
			return array();

		$ids = $wpdb->get_col("SELECT id FROM " . self::table('maps') . " WHERE active = 0");
		return array_values(array_filter((array) $ids, function($id) { return !self::find_map($id); }));
	}

	/**
	* The MapPress map that was imported from one of their maps, including a trashed one.
	* If the map has been copied since, the original (lowest ID) is the one that counts.
	*
	* @return object (mapid, status) or null
	*/
	static function find_map($their_id) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like('"source":"wpgm:' . (int) $their_id . '"') . '%';
		return $wpdb->get_row($wpdb->prepare("SELECT mapid, status FROM {$wpdb->prefix}mapp_maps WHERE obj LIKE %s ORDER BY mapid LIMIT 1", $like));
	}

	/**
	* True if any MapPress map was imported from WP Go Maps, including a trashed one
	*/
	static function imported() {
		global $wpdb;
		$like = '%' . $wpdb->esc_like('"source":"wpgm:') . '%';
		return (bool) $wpdb->get_var($wpdb->prepare("SELECT mapid FROM {$wpdb->prefix}mapp_maps WHERE obj LIKE %s LIMIT 1", $like));
	}

	static function admin_notice() {
		if (!current_user_can('manage_options'))
			return;

		$screen = get_current_screen();
		if (!$screen || (!in_array($screen->base, array('dashboard', 'plugins'), true) && strpos($screen->id, 'mappress') === false))
			return;

		// Result of an import that just ran
		$transient = 'mappress_wpgm_result_' . get_current_user_id();
		$result = get_transient($transient);
		if ($result) {
			delete_transient($transient);
			Mappress::$notices['wpgm_result'] = array('success', sprintf(__('Imported from WP Go Maps: maps: %1$d, markers: %2$d, shapes: %3$d.', 'mappress-google-maps-for-wordpress'), $result->maps, $result->markers, $result->shapes));
			return;
		}

		// The import is offered once.  After any map has been imported the notice is not shown again,
		// because importing again replaces the maps imported before.
		if (!self::table_exists(self::table('maps')))
			return;

		if (self::imported())
			return;

		$pending = self::pending();
		if (!$pending)
			return;

		$url = wp_nonce_url(admin_url('admin-post.php?action=mapp_wpgm_import'), 'mapp_wpgm_import');
		$button = sprintf("<a class='button button-primary' href='%s'>%s</a>", esc_url($url), __('Import maps', 'mappress-google-maps-for-wordpress'));
		$body = "<p><strong>" . __('Import your maps from WP Go Maps', 'mappress-google-maps-for-wordpress') . "</strong></p>"
			. "<p>" . sprintf(__('MapPress found %d map(s) created with WP Go Maps.  Import them, with their markers and shapes, into MapPress.  Your WP Go Maps data is not changed.', 'mappress-google-maps-for-wordpress'), count($pending)) . "</p>"
			. "<p>" . $button . "</p>";
		Mappress::$notices['wpgm_import'] = array('info', $body);
	}

	/**
	* The section on the Import screen.  The import is offered in a notice, which can be dismissed and
	* which a site without WP Go Maps never sees, so this says the import exists and keeps a way to run it.
	*/
	static function page() {
		$pending = (self::imported()) ? array() : self::pending();
		?>
		<div class='mapp-wpgm-page'>
			<h2><?php _e('Import from WP Go Maps', 'mappress-google-maps-for-wordpress'); ?></h2>
			<p><?php _e('Ready for unlimited maps and markers and lots of new features?  MapPress imports your WP Go Maps maps, markers and shapes when it finds them on this site.', 'mappress-google-maps-for-wordpress'); ?></p>
			<?php if ($pending) { ?>
				<p><a class='button button-primary' href='<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=mapp_wpgm_import'), 'mapp_wpgm_import')); ?>'><?php _e('Import maps', 'mappress-google-maps-for-wordpress'); ?></a></p>
			<?php } ?>
		</div>
		<?php
	}

	static function admin_post_import() {
		check_admin_referer('mapp_wpgm_import');
		if (!current_user_can('manage_options'))
			wp_die(__('Not authorized', 'mappress-google-maps-for-wordpress'));

		$result = self::import();

		// The result notice may have been dismissed after an earlier import
		Mappress::admin_notices_dismiss('wpgm_result', false);
		set_transient('mappress_wpgm_result_' . get_current_user_id(), $result, 300);
		wp_safe_redirect(admin_url('admin.php?page=mappress_maps'));
		exit;
	}

	/**
	* Import (or re-import) every map
	*
	* @return object counts: maps, markers, shapes, icons
	*/
	static function import() {
		global $wpdb;

		self::$result = (object) array('maps' => 0, 'markers' => 0, 'shapes' => 0, 'icons' => 0);

		if (!self::table_exists(self::table('maps')))
			return self::$result;

		// Categories and fields become MapPress settings, which must exist before any map is saved:
		// Mappress_Map::save() drops POI data whose field is not in the settings
		$categories = (Mappress::$pro) ? self::import_categories() : array();
		$fields = (Mappress::$pro) ? self::import_fields() : array();
		if ($categories || $fields)
			Mappress::$options->save();

		$rows = $wpdb->get_results("SELECT * FROM " . self::table('maps') . " WHERE active = 0");
		foreach ($rows as $row) {
			$map = self::get_map($row, $categories, $fields);

			// Imported before: update that map, wherever it has since been attached.
			// If it is in the trash in MapPress, leave it there.
			$found = self::find_map($row->id);
			if ($found) {
				$existing = ($found->status == 'trashed') ? null : Mappress_Map::get($found->mapid);
				if (!$existing)
					continue;
				$map->mapid = $existing->mapid;
				$map->otype = $existing->otype;
				$map->oid = $existing->oid;
				$map->status = $existing->status;
			}

			if ($map->save())
				self::$result->maps++;
		}

		return self::$result;
	}

	/**
	* Build a MapPress map from one of their map rows
	*/
	static function get_map($row, $categories, $fields) {
		$settings = self::get_settings($row);

		// Their column is sometimes 0 while the saved setting holds the zoom; their own fallback is 5
		$zoom = (int) $row->map_start_zoom;
		$zoom = ($zoom < 1 && isset($settings['wpgmza_start_zoom'])) ? (int) $settings['wpgmza_start_zoom'] : $zoom;
		$zoom = ($zoom < 1) ? 5 : $zoom;

		$center = array('lat' => (float) $row->map_start_lat, 'lng' => (float) $row->map_start_lng);

		$map = new Mappress_Map(array(
			'center' => $center,
			'height' => self::get_dim($row->map_height, $row->map_height_type),
			'oid' => 0,
			'otype' => 'post',
			'source' => 'wpgm:' . (int) $row->id,
			'status' => 'publish',
			'title' => $row->map_title,
			'width' => self::get_dim($row->map_width, $row->map_width_type),
			'zoom' => $zoom
		));

		$pois = array_merge(
			self::get_markers($row->id, $categories, $fields),
			self::get_polygons($row->id),
			self::get_polylines($row->id),
			self::get_circles($row->id),
			self::get_rectangles($row->id),
			self::get_kmls($row, $center)
		);
		foreach ($pois as $poi)
			$map->pois[] = new Mappress_Poi($poi);

		if (Mappress::$pro) {
			// Store locator = search.  Their per-map radius and units are not copied: MapPress's are site-wide settings
			if (!empty($settings['store_locator_enabled']))
				$map->search = true;

			// Category filter
			if ($categories && (!empty($row->filterbycat) || !empty($settings['filterbycat'])))
				$map->filter = true;
		}

		return $map;
	}

	/**
	* Their per-map settings are PHP-serialized in some versions and JSON in others
	*/
	static function get_settings($row) {
		$raw = (isset($row->other_settings)) ? $row->other_settings : '';
		if (!is_string($raw) || $raw === '')
			return array();

		if (is_serialized($raw))
			$settings = @unserialize($raw, array('allowed_classes' => false));
		else
			$settings = json_decode($raw, true);

		return (is_array($settings)) ? $settings : array();
	}

	static function get_dim($value, $type) {
		$type = (is_string($type) && strpos($type, '%') !== false) ? '%' : 'px';		// Older versions stored '\%'
		return ((float) $value) ? ((float) $value) . $type : null;
	}

	static function get_markers($map_id, $categories, $fields) {
		global $wpdb;
		$pois = array();

		if (!self::table_exists(self::table()))
			return $pois;

		$marker_categories = ($categories) ? self::get_marker_categories() : array();
		$marker_fields = ($fields) ? self::get_marker_fields() : array();

		$rows = $wpdb->get_results($wpdb->prepare("SELECT id, address, description, pic, link, icon, lat, lng, title, category, approved, other_data FROM " . self::table() . " WHERE map_id = %d ORDER BY id", $map_id));
		foreach ($rows as $row) {
			// Unapproved = a visitor submission that was never accepted
			if (isset($row->approved) && $row->approved !== null && !(int) $row->approved)
				continue;

			$body = (string) $row->description;
			$images = null;

			// Pictures from the media library become POI images.  Anything else goes in the popup text,
			// capped at the width of a medium thumbnail: an unsized image would stretch the popup to its full size
			foreach (self::get_pictures($row) as $picture) {
				$attachment_id = ($picture->id && wp_attachment_is_image($picture->id)) ? $picture->id : attachment_url_to_postid($picture->url);
				if ($attachment_id)
					$images[] = array('id' => $attachment_id, 'type' => 'image');
				else if ($picture->url)
					$body .= sprintf("<p><img src='%s' alt='' style='max-width: 300px; height: auto;' /></p>", esc_url($picture->url));
			}

			if ($row->link)
				$body .= sprintf("<p><a href='%s'>%s</a></p>", esc_url($row->link), __('More details', 'mappress-google-maps-for-wordpress'));

			$poi = array(
				'address' => $row->address,
				'body' => $body,
				'images' => $images,
				'point' => array('lat' => (float) $row->lat, 'lng' => (float) $row->lng),
				'title' => ($row->title !== '' && $row->title !== null) ? $row->title : $row->address
			);

			if (Mappress::$pro) {
				// Category IDs: their link table, or the older comma-separated column
				$ids = (isset($marker_categories[$row->id])) ? $marker_categories[$row->id] : array_filter(array_map('intval', explode(',', (string) $row->category)));
				$data = array();
				$category_icon = null;
				foreach ($ids as $id) {
					if (!isset($categories[$id]))
						continue;
					$data['category'][] = $categories[$id]->value;
					$category_icon = ($category_icon) ? $category_icon : $categories[$id]->iconid;
				}

				if (isset($marker_fields[$row->id])) {
					foreach ($marker_fields[$row->id] as $field_id => $value) {
						if (isset($fields[$field_id]) && $value !== '' && $value !== null)
							$data[$fields[$field_id]] = $value;
					}
				}

				if ($data)
					$poi['data'] = (object) $data;

				// The marker's own icon wins, then its category's icon
				$iconid = self::import_icon($row->icon);
				$iconid = ($iconid) ? $iconid : $category_icon;
				if ($iconid)
					$poi['iconid'] = $iconid;
			}

			$pois[] = $poi;
			self::$result->markers++;
		}
		return $pois;
	}

	/**
	* A marker's pictures: their Pro gallery if there is one, otherwise the single 'pic'.
	* The gallery is PHP-serialized objects in 'other_data'.  It is read without creating the objects, which leaves
	* each one as an incomplete class that can only be read by casting it to an array.
	*
	* @return array of objects (id, url)
	*/
	static function get_pictures($row) {
		$pictures = array();

		$raw = (isset($row->other_data)) ? $row->other_data : '';
		$data = null;
		if (is_string($raw) && $raw !== '')
			$data = (is_serialized($raw)) ? @unserialize($raw, array('allowed_classes' => false)) : json_decode($raw, true);

		$gallery = (is_array($data) && isset($data['gallery'])) ? (array) $data['gallery'] : array();
		foreach ($gallery as $key => $value) {
			// The pictures are in the gallery's 'items' property, or the gallery is itself the list
			$items = (is_array($value) && substr((string) $key, -5) === 'items') ? $value : array($value);
			foreach ($items as $item) {
				$item = (is_object($item) || is_array($item)) ? (array) $item : array();
				if (!empty($item['url']) && is_string($item['url']))
					$pictures[] = (object) array('id' => (isset($item['attachment_id'])) ? (int) $item['attachment_id'] : 0, 'url' => $item['url']);
			}
		}

		if (!$pictures && !empty($row->pic))
			$pictures[] = (object) array('id' => 0, 'url' => $row->pic);

		return $pictures;
	}

	static function get_polygons($map_id) {
		global $wpdb;
		$pois = array();

		if (!self::table_exists(self::table('polygon')))
			return $pois;

		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . self::table('polygon') . " WHERE map_id = %d ORDER BY id", $map_id));
		foreach ($rows as $row) {
			$path = self::get_path($row->polydata);
			if (count($path) < 3)
				continue;

			$color = self::get_color($row->fillcolor);
			$pois[] = array(
				'body' => self::get_shape_body($row),
				'point' => self::get_middle($path),
				'poly' => array(
					'paths' => array($path),
					'fillColor' => $color,
					'fillOpacity' => self::get_opacity($row->opacity, 0.5),
					'strokeColor' => self::get_color($row->linecolor, $color),
					'strokeOpacity' => self::get_opacity($row->lineopacity, 1),
					'strokeWeight' => self::get_weight($row->linethickness)
				),
				'title' => ($row->title) ? $row->title : $row->polyname,
				'type' => 'polygon'
			);
			self::$result->shapes++;
		}
		return $pois;
	}

	static function get_polylines($map_id) {
		global $wpdb;
		$pois = array();

		if (!self::table_exists(self::table('polylines')))
			return $pois;

		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . self::table('polylines') . " WHERE map_id = %d ORDER BY id", $map_id));
		foreach ($rows as $row) {
			$path = self::get_path($row->polydata);
			if (count($path) < 2)
				continue;

			$pois[] = array(
				'body' => self::get_shape_body($row),
				'point' => $path[(int) floor(count($path) / 2)],
				'poly' => array(
					'path' => $path,
					'strokeColor' => self::get_color($row->linecolor),
					'strokeOpacity' => self::get_opacity($row->opacity, 1),
					'strokeWeight' => self::get_weight($row->linethickness)
				),
				'title' => ($row->title) ? $row->title : $row->polyname,
				'type' => 'polyline'
			);
			self::$result->shapes++;
		}
		return $pois;
	}

	static function get_circles($map_id) {
		global $wpdb;
		$pois = array();

		if (!self::table_exists(self::table('circles')))
			return $pois;

		// Their POINTs hold latitude in X and longitude in Y
		$rows = $wpdb->get_results($wpdb->prepare("SELECT *, ST_X(center) AS center_lat, ST_Y(center) AS center_lng FROM " . self::table('circles') . " WHERE map_id = %d ORDER BY id", $map_id));
		foreach ($rows as $row) {
			if ($row->center_lat === null || !(float) $row->radius)
				continue;

			$pois[] = array(
				'body' => self::get_shape_body($row),
				'point' => array('lat' => (float) $row->center_lat, 'lng' => (float) $row->center_lng),
				'poly' => array_merge(array('radius' => (float) $row->radius * 1000), self::get_shape_colors($row)),		// Theirs is km, ours meters
				'title' => $row->name,
				'type' => 'circle'
			);
			self::$result->shapes++;
		}
		return $pois;
	}

	static function get_rectangles($map_id) {
		global $wpdb;
		$pois = array();

		if (!self::table_exists(self::table('rectangles')))
			return $pois;

		$sql = "SELECT *, ST_X(cornerA) AS a_lat, ST_Y(cornerA) AS a_lng, ST_X(cornerB) AS b_lat, ST_Y(cornerB) AS b_lng FROM " . self::table('rectangles') . " WHERE map_id = %d ORDER BY id";
		$rows = $wpdb->get_results($wpdb->prepare($sql, $map_id));
		foreach ($rows as $row) {
			if ($row->a_lat === null || $row->b_lat === null)
				continue;

			$sw = array('lat' => min((float) $row->a_lat, (float) $row->b_lat), 'lng' => min((float) $row->a_lng, (float) $row->b_lng));
			$ne = array('lat' => max((float) $row->a_lat, (float) $row->b_lat), 'lng' => max((float) $row->a_lng, (float) $row->b_lng));

			$pois[] = array(
				'body' => self::get_shape_body($row),
				'point' => array('lat' => ($sw['lat'] + $ne['lat']) / 2, 'lng' => ($sw['lng'] + $ne['lng']) / 2),
				'poly' => self::get_shape_colors($row),
				'title' => $row->name,
				'type' => 'rectangle',
				'viewport' => array('sw' => $sw, 'ne' => $ne)
			);
			self::$result->shapes++;
		}
		return $pois;
	}

	/**
	* The map's KML file(s).  The file's own extent isn't known here, so the POI sits at the map center.
	*/
	static function get_kmls($row, $center) {
		$pois = array();
		$urls = (isset($row->kml)) ? array_filter(array_map('trim', explode(',', (string) $row->kml))) : array();
		foreach ($urls as $url) {
			if (!preg_match('#^https?://#i', $url))
				continue;
			$pois[] = array(
				'kml' => array('url' => esc_url_raw($url)),
				'point' => $center,
				'title' => 'KML',
				'type' => 'kml'
			);
		}
		return $pois;
	}

	// Circles and rectangles share their color columns
	static function get_shape_colors($row) {
		$color = self::get_color($row->color);
		$opacity = self::get_opacity($row->opacity, 0.5);
		$has_line = (!empty($row->lineColor) && (float) $row->lineOpacity > 0);
		return array(
			'fillColor' => $color,
			'fillOpacity' => $opacity,
			'strokeColor' => ($has_line) ? self::get_color($row->lineColor, $color) : $color,
			'strokeOpacity' => ($has_line) ? self::get_opacity($row->lineOpacity, 1) : 1,
			'strokeWeight' => self::get_weight(isset($row->linethickness) ? $row->linethickness : null)
		);
	}

	static function get_shape_body($row) {
		$body = (isset($row->description)) ? (string) $row->description : '';
		if (!empty($row->link))
			$body .= sprintf("<p><a href='%s'>%s</a></p>", esc_url($row->link), __('More details', 'mappress-google-maps-for-wordpress'));
		return $body;
	}

	/**
	* Shape coordinates: JSON [{lat, lng}, ...] in current versions, "(lat, lng),(lat, lng)" text in older ones
	*
	* @return array of array('lat' =>, 'lng' =>)
	*/
	static function get_path($polydata) {
		$path = array();
		$json = json_decode((string) $polydata);

		if (is_array($json)) {
			foreach ($json as $point) {
				$point = (object) $point;
				if (isset($point->lat) && isset($point->lng))
					$path[] = array('lat' => (float) $point->lat, 'lng' => (float) $point->lng);
			}
		} else if (preg_match_all('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', (string) $polydata, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $match)
				$path[] = array('lat' => (float) $match[1], 'lng' => (float) $match[2]);
		}
		return $path;
	}

	static function get_middle($path) {
		$lat = array_sum(array_column($path, 'lat')) / count($path);
		$lng = array_sum(array_column($path, 'lng')) / count($path);
		return array('lat' => $lat, 'lng' => $lng);
	}

	// Colors are stored with or without the '#'
	static function get_color($color, $default = '#3388ff') {
		$color = trim((string) $color);
		if (preg_match('/^#?([0-9a-f]{6}|[0-9a-f]{3})$/i', $color, $match))
			return '#' . $match[1];
		return $default;
	}

	static function get_opacity($opacity, $default) {
		return ($opacity === null || $opacity === '' || !is_numeric($opacity)) ? $default : max(0, min(1, (float) $opacity));
	}

	static function get_weight($weight) {
		return ((int) $weight > 0) ? (int) $weight : 2;
	}

	/**
	* Categories become one checkbox POI field, 'category', with a filter on it
	*
	* @return array of their category ID => (object) array('value' => field value, 'iconid' => icon or null)
	*/
	static function import_categories() {
		global $wpdb;
		$categories = array();

		if (!self::table_exists(self::table('categories')))
			return $categories;

		// SELECT * because the parent column only exists in versions with nested categories
		$rows = $wpdb->get_results("SELECT * FROM " . self::table('categories') . " WHERE active = 0 ORDER BY priority, id");
		if (!$rows)
			return $categories;

		$values = array();
		foreach ($rows as $row) {
			$value = sanitize_title($row->category_name);
			$value = ($value && !isset($values[$value])) ? $value : 'category-' . (int) $row->id;
			$values[$value] = array('value' => $value, 'label' => $row->category_name);
			$categories[(int) $row->id] = (object) array('value' => $value, 'iconid' => self::import_icon($row->category_icon));
		}

		// Sub-categories keep their parent.  A parent that wasn't imported is skipped, so the category is top level
		foreach ($rows as $row) {
			$parent_id = (isset($row->parent)) ? (int) $row->parent : 0;
			if ($parent_id && $parent_id != (int) $row->id && isset($categories[$parent_id]))
				$values[$categories[(int) $row->id]->value]['parent'] = $categories[$parent_id]->value;
		}

		self::set_poi_field(array('key' => 'category', 'label' => __('Category', 'mappress-google-maps-for-wordpress'), 'format' => 'checkboxes', 'popup' => false, 'values' => array_values($values)));

		// Filter on the field, for single maps
		$filters = (is_array(Mappress::$options->filters)) ? Mappress::$options->filters : array();
		$filters['poi'] = (isset($filters['poi']) && is_array($filters['poi'])) ? $filters['poi'] : array();
		if (!in_array('category', array_column($filters['poi'], 'key'), true))
			$filters['poi'][] = array('key' => 'category', 'format' => 'checkboxes');
		Mappress::$options->filters = $filters;

		return $categories;
	}

	// Their marker ID => array of their category IDs
	static function get_marker_categories() {
		global $wpdb;
		$result = array();
		$table = self::table('markers_has_categories');

		if (!self::table_exists($table))
			return $result;

		foreach ($wpdb->get_results("SELECT marker_id, category_id FROM $table") as $row)
			$result[(int) $row->marker_id][] = (int) $row->category_id;
		return $result;
	}

	/**
	* Custom marker fields become text POI fields
	*
	* @return array of their field ID => POI field key
	*/
	static function import_fields() {
		global $wpdb;
		$fields = array();

		if (!self::table_exists(self::table('custom_fields')))
			return $fields;

		$rows = $wpdb->get_results("SELECT id, name, display_in_infowindows FROM " . self::table('custom_fields') . " ORDER BY stack_order, id");
		foreach ($rows as $row) {
			$key = sanitize_title($row->name);
			$key = ($key && $key != 'category' && !in_array($key, $fields, true)) ? $key : 'field-' . (int) $row->id;
			$fields[(int) $row->id] = $key;
			self::set_poi_field(array('key' => $key, 'label' => $row->name, 'format' => 'input', 'popup' => (bool) $row->display_in_infowindows, 'values' => array()));
		}
		return $fields;
	}

	// Their marker ID => array of their field ID => value
	static function get_marker_fields() {
		global $wpdb;
		$result = array();
		$table = self::table('markers_has_custom_fields');

		if (!self::table_exists($table))
			return $result;

		foreach ($wpdb->get_results("SELECT field_id, object_id, value FROM $table") as $row)
			$result[(int) $row->object_id][(int) $row->field_id] = $row->value;
		return $result;
	}

	// Add a POI field to the settings, or replace the one with the same key
	static function set_poi_field($field) {
		$poi_fields = (is_array(Mappress::$options->poiFields)) ? Mappress::$options->poiFields : array();
		$index = array_search($field['key'], array_column($poi_fields, 'key'), true);
		if ($index === false)
			$poi_fields[] = $field;
		else
			$poi_fields[$index] = $field;
		Mappress::$options->poiFields = array_values($poi_fields);
	}

	/**
	* Copy one of their icons into the MapPress icons folder.  Their icon is an image URL, or JSON {url, retina}.
	* Only image files that are on this site are copied.
	*
	* @return string iconid (the file name) or null
	*/
	static function import_icon($icon) {
		if (!Mappress::$pro || !class_exists('Mappress_Icons') || !Mappress_Icons::$icons_dir || !is_string($icon) || $icon === '')
			return null;

		$decoded = json_decode($icon);
		$url = (is_object($decoded) && !empty($decoded->url)) ? $decoded->url : $icon;
		if (!is_string($url) || $url === '')
			return null;

		if (array_key_exists($url, self::$icons))
			return self::$icons[$url];
		self::$icons[$url] = null;

		// Map the URL to a file under wp-content, ignoring the scheme
		$content_url = preg_replace('#^(https?:)?//#i', '', content_url());
		$bare_url = preg_replace('#^(https?:)?//#i', '', strtok($url, '?#'));
		if (strpos($bare_url, $content_url . '/') !== 0)
			return null;

		$path = realpath(WP_CONTENT_DIR . substr($bare_url, strlen($content_url)));
		$content_dir = realpath(WP_CONTENT_DIR);
		if (!$path || !$content_dir || strpos($path, $content_dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path))
			return null;

		if (!preg_match('/\.(png|gif|jpe?g|svg)$/i', $path))
			return null;

		$name = sanitize_file_name('wpgm-' . basename($path));
		$dest = Mappress_Icons::$icons_dir . $name;
		if (!file_exists($dest)) {
			if (!@copy($path, $dest))
				return null;
			self::$result->icons++;
		}

		self::$icons[$url] = $name;
		return $name;
	}
}
?>
