<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Import source: Depicter.
 *
 * Reads documents from Depicter's table (depicter_documents). Each section is
 * imported as an image slide built from its background image, carrying the
 * section name as a caption. Depicter's layered content and background video
 * have no Free equivalent and are not carried.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import_Depicter extends MetaSlider_Import_Source
{
    public function id()
    {
        return 'depicter';
    }

    public function label()
    {
        return __('Depicter', 'ml-slider');
    }

    protected function plugin_files()
    {
        return array('depicter/depicter.php');
    }

    private function documents_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'depicter_documents';
    }

    public function detect()
    {
        global $wpdb;
        $table = $this->documents_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $found === $table;
    }

    protected function get_slideshow_rows()
    {
        if (! $this->detect()) {
            return array();
        }

        global $wpdb;
        $table = $this->documents_table();
        // Depicter saves "publish"; "published" is kept for older versions
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is $wpdb->prefix plus a fixed string
        $rows = $wpdb->get_results("SELECT id, name FROM {$table} WHERE status IN ('publish', 'published') AND type != 'popup' ORDER BY id ASC");
        if (! is_array($rows)) {
            return array();
        }

        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id'    => (int) $row->id,
                'title' => $this->clean_text($row->name),
            );
        }
        return $out;
    }

    /**
     * Read and decode a document's content.
     *
     * @param int|string $source_id Document ID.
     * @return object|null
     */
    private function get_document($source_id)
    {
        global $wpdb;
        $table   = $this->documents_table();
        $content = $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT content FROM {$table} WHERE id = %d",
                absint($source_id)
            )
        );

        $data = json_decode((string) $content);
        if (! is_object($data)) {
            return null;
        }
        return isset($data->document) ? $data->document : $data;
    }

    public function get_settings($source_id)
    {
        $document = $this->get_document($source_id);
        $settings = array();
        $width    = $this->to_number($this->dig($document, array('options', 'wrapperSize', 'default', 'width')));
        $height   = $this->to_number($this->dig($document, array('options', 'wrapperSize', 'default', 'height')));
        if ($width > 0) {
            $settings['width'] = (int) $width;
        }
        if ($height > 0) {
            $settings['height'] = (int) $height;
        }
        return $settings;
    }

    public function get_slides($source_id)
    {
        $slides   = array();
        $document = $this->get_document($source_id);
        if (! $document) {
            return $slides;
        }

        $canvas   = $this->get_canvas($source_id);
        $elements = isset($document->elements) ? (array) $document->elements : array();
        $sections = isset($document->sections) ? (array) $document->sections : array();
        if (empty($sections)) {
            return $slides;
        }

        // Honour the saved section order when available.
        $order = (isset($document->sectionsList) && is_array($document->sectionsList))
            ? $document->sectionsList
            : array_keys($sections);

        foreach ($order as $section_id) {
            $section = isset($sections[$section_id]) ? $sections[$section_id] : null;
            if (null === $section) {
                continue;
            }

            $asset_id = $this->dig($section, array('background', 'image', 'src', 'default'));
            $image    = ! empty($asset_id) ? $this->resolve_asset_image($asset_id) : null;
            $layers   = $this->section_layers($section_id, $section, $elements, $canvas);
            if (! $image && empty($layers)) {
                continue;
            }

            $color    = $this->dig($section, array('background', 'color', 'default'));
            $slides[] = array(
                'attachment_id'    => $image ? $image['attachment_id'] : 0,
                'image_url'        => $image ? $image['image_url'] : '',
                'caption'          => isset($section->name) ? $this->clean_text($section->name) : '',
                'link'             => '',
                'new_window'       => false,
                'layers'           => $layers,
                'background_color' => is_string($color) ? $color : '',
            );
        }

        return $slides;
    }

    /**
     * Turn a section's text, button and image elements into positioned layers.
     *
     * @param string $section_id Section ID.
     * @param object $section    Section.
     * @param array  $elements   All elements, keyed by ID.
     * @param array  $canvas     Document width and height.
     * @return array
     */
    private function section_layers($section_id, $section, $elements, $canvas)
    {
        $layers = array();
        $ids    = isset($section->elements) && is_array($section->elements) ? $section->elements : array();
        foreach ($ids as $element_id) {
            $element = isset($elements[$element_id]) ? $elements[$element_id] : null;
            // Elements inside groups are positioned relative to the group, so only direct children are read
            if (! is_object($element) || (isset($element->parent) && $element->parent !== $section_id) || false === $this->dig($element, array('visible', 'default'))) {
                continue;
            }

            $type  = isset($element->type) ? $element->type : '';
            $layer = array();
            if ('image' === $type) {
                $image = $this->resolve_asset_image($this->dig($element, array('options', 'source')));
                if (! $image) {
                    continue;
                }
                $layer = array(
                    'type'          => 'image',
                    'attachment_id' => $image['attachment_id'],
                    'image_url'     => $image['image_url'],
                    'alt'           => isset($element->name) ? $element->name : '',
                );
            } elseif ('text' === $type || 'button' === $type) {
                $content = $this->dig($element, array('options', 'content'));
                if (! is_string($content) || '' === trim($content)) {
                    continue;
                }
                $layer = array(
                    'type' => $type,
                    'html' => str_replace("\n", '<br>', $content),
                );
            } else {
                continue;
            }

            $width  = $this->measure($this->dig($element, array('size', 'default', 'width')), $canvas['width']);
            $height = $this->measure($this->dig($element, array('size', 'default', 'height')), $canvas['height']);
            $x      = (float) $this->measure($this->dig($element, array('position', 'default', 'x')), $canvas['width']);
            $y      = (float) $this->measure($this->dig($element, array('position', 'default', 'y')), $canvas['height']);
            $origin = (string) $this->dig($element, array('position', 'default', 'origin'));
            $origin = '' !== $origin ? $origin : 'tl';

            // Offsets are measured from the origin corner or edge, e.g. "br" is from the bottom right
            if (false !== strpos($origin, 'r')) {
                $x = $canvas['width'] - (float) $width - $x;
            } elseif (false !== strpos($origin, 'c')) {
                $x = ($canvas['width'] - (float) $width) / 2 + $x;
            }
            if (0 === strpos($origin, 'b')) {
                $y = $canvas['height'] - (float) $height - $y;
            } elseif (0 === strpos($origin, 'm')) {
                $y = ($canvas['height'] - (float) $height) / 2 + $y;
            }

            $layer['left']          = $x;
            $layer['top']           = $y;
            $layer['width']         = $width;
            $layer['height']        = 'image' === $type ? null : $height;
            $layer['animation_in']  = $this->animation($element, 'in');
            $layer['animation_out'] = $this->animation($element, 'out');
            $layers[]               = $layer;
        }

        return $layers;
    }

    /**
     * Read a size or offset ({value, unit}) in pixels; percentages are of $base.
     *
     * @param mixed $measure Measure object.
     * @param float $base    Pixels that 100% is.
     * @return float|null Null for "auto" or missing.
     */
    private function measure($measure, $base)
    {
        $value = $this->to_number($measure);
        if (null === $value) {
            return null;
        }
        $unit = is_object($measure) && isset($measure->unit) ? $measure->unit : 'px';
        return '%' === $unit ? $base * $value / 100 : $value;
    }

    /**
     * Map an element's Depicter animation (type, direction, delay and duration in ms) to one effect.
     *
     * @param object $element Element.
     * @param string $kind    'in' or 'out'.
     * @return array|null
     */
    private function animation($element, $kind)
    {
        $data = $this->dig($element, array('animation', $kind, 'data', 'default'));
        if (! is_object($data) || empty($data->type)) {
            return null;
        }
        $params    = isset($data->params) && is_object($data->params) ? $data->params : new stdClass();
        $direction = isset($params->direction) ? strtolower((string) $params->direction) : '';
        $dx        = isset($params->x) ? (float) $params->x : (in_array($direction, array('left', 'right'), true) ? ('left' === $direction ? -1 : 1) : 0);
        $dy        = isset($params->y) ? (float) $params->y : (in_array($direction, array('top', 'bottom', 'up', 'down'), true) ? (in_array($direction, array('top', 'up'), true) ? -1 : 1) : 0);
        $type      = strtolower((string) $data->type);
        $scale     = false !== strpos($type, 'zoom') || false !== strpos($type, 'scale') ? 0.5 : 1;
        $rotate    = false !== strpos($type, 'rotat') ? 90 : 0;
        $ms        = function ($value) {
            $value = (float) $value;
            return $value > 20 ? $value / 1000 : $value;
        };

        return array(
            'effect'   => $this->effect_for_motion($kind, $dx, $dy, $scale, $rotate),
            'delay'    => isset($params->delay) ? $ms($params->delay) : 0,
            'duration' => isset($params->duration) ? $ms($params->duration) : 1,
        );
    }

    /**
     * Resolve a Depicter asset reference to a slide image pair.
     *
     * @param mixed $asset_id Numeric attachment ID, URL, or imported-asset name.
     * @return array{attachment_id:int,image_url:string}|null Null when unresolvable.
     */
    private function resolve_asset_image($asset_id)
    {
        if (is_numeric($asset_id)) {
            return $this->attachment_image((int) $asset_id);
        }

        if (is_string($asset_id) && false !== strpos($asset_id, '://')) {
            return $this->image_from_url($asset_id);
        }

        // Imported (non-numeric) asset — resolve via Depicter if the plugin is active.
        if (class_exists('\Depicter')) {
            try {
                return $this->attachment_image((int) \Depicter::media()->getAttachmentId($asset_id));
            } catch (\Throwable $e) {
                return null;
            }
        }

        return null;
    }

    /**
     * Use an existing attachment directly, if it is still in the media library.
     *
     * @param int $attachment_id Attachment ID.
     * @return array{attachment_id:int,image_url:string}|null
     */
    private function attachment_image($attachment_id)
    {
        if (! $attachment_id || ! wp_get_attachment_url($attachment_id)) {
            return null;
        }

        return array('attachment_id' => $attachment_id, 'image_url' => '');
    }

    private function dig($node, $path)
    {
        foreach ($path as $key) {
            if (is_object($node) && isset($node->$key)) {
                $node = $node->$key;
            } elseif (is_array($node) && isset($node[$key])) {
                $node = $node[$key];
            } else {
                return null;
            }
        }
        return $node;
    }
}
