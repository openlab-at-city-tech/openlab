<?php
/**
* Opening hours for posts.
*
* A data field with the 'Opening hours' format can also be kept on a post, as a custom field with the field's name.
* The field's settings list the post types that get an editor for it (a meta box in the post editor).
* Templates print the post's hours with {{{poi.props.name}}}.  See src/mapp-hours.js for the text format.
*/
class Mappress_Hours {
	static function register() {
		add_action('add_meta_boxes', array(__CLASS__, 'add_meta_boxes'));
		add_action('save_post', array(__CLASS__, 'save_post'));
	}

	/**
	* The hours fields that are edited on a post type
	*
	* @return array of fields (key, label, ...)
	*/
	static function get_fields($post_type) {
		$fields = array();
		foreach ((array) Mappress::$options->poiFields as $field) {
			$field = (array) $field;
			if (empty($field['key']) || empty($field['format']) || $field['format'] != 'hours')
				continue;
			if (!empty($field['postTypes']) && in_array($post_type, (array) $field['postTypes'], true))
				$fields[] = $field;
		}
		return $fields;
	}

	static function add_meta_boxes($post_type) {
		// The control is part of the editor scripts, which are only loaded for users who can edit maps
		if (!current_user_can(Mappress::cap()))
			return;

		foreach (self::get_fields($post_type) as $field) {
			$label = (!empty($field['label'])) ? $field['label'] : $field['key'];
			add_meta_box('mapp_hours_' . sanitize_key($field['key']), esc_html(wp_strip_all_tags($label)), array(__CLASS__, 'meta_box'), $post_type, 'normal', 'default', array('key' => $field['key']));
		}
	}

	/**
	* The hours are kept in a hidden input.  The script draws the rows over it (src/mapp-gt-hours.js)
	*/
	static function meta_box($post, $box) {
		static $nonce = false;

		$key = $box['args']['key'];
		$value = get_post_meta($post->ID, $key, true);

		if (!$nonce) {
			wp_nonce_field('mapp_hours', 'mapp_hours_nonce', false);
			$nonce = true;
		}
		printf('<div class="mapp-hours-metabox"><input type="hidden" name="mapp_hours[%s]" value="%s" /></div>', esc_attr($key), esc_attr(is_string($value) ? $value : ''));
	}

	static function save_post($post_id) {
		if (!isset($_POST['mapp_hours'], $_POST['mapp_hours_nonce']) || !is_array($_POST['mapp_hours']))
			return;

		if (!wp_verify_nonce(sanitize_key($_POST['mapp_hours_nonce']), 'mapp_hours'))
			return;

		if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id))
			return;

		foreach (self::get_fields(get_post_type($post_id)) as $field) {
			$key = $field['key'];
			if (!isset($_POST['mapp_hours'][$key]) || !is_string($_POST['mapp_hours'][$key]))
				continue;

			$value = sanitize_text_field(wp_unslash($_POST['mapp_hours'][$key]));
			if ($value === '')
				delete_post_meta($post_id, $key);
			else
				update_post_meta($post_id, $key, $value);
		}
	}
}
?>