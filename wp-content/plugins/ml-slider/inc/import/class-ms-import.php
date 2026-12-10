<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * "Import from another plugin" feature.
 *
 * Discovers slideshows created by third-party plugins (Smart Slider 3, Slider
 * Revolution, Master Slider, WP Carousel, Depicter) and imports them into
 * MetaSlider by feeding MetaSlider_Slideshows::import(). Registers its own admin
 * page assets and an AJAX handler.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import
{
    /**
     * The admin page slug this feature renders on.
     */
    const PAGE_SLUG = 'metaslider-import';

    /**
     * Slideshow meta that records which source slideshow it was imported from, as "source:id".
     */
    const IMPORTED_FROM_META = '_metaslider_imported_from';

    /**
     * Cached source instances.
     *
     * @var MetaSlider_Import_Source[]|null
     */
    private $sources = null;

    /**
     * Singleton instance.
     *
     * @var MetaSlider_Import|null
     */
    private static $instance = null;

    /**
     * Get (and lazily create) the shared instance.
     *
     * @return MetaSlider_Import
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Hook the AJAX handler and admin assets.
     */
    public function __construct()
    {
        add_action('wp_ajax_ms_import_from_plugin', array($this, 'ajax_import'));
        // Fired only on MetaSlider's own admin screens, same as Pro modules use
        add_action('metaslider_register_admin_styles', array($this, 'register_style'));
        add_action('metaslider_register_admin_scripts', array($this, 'register_script'));
    }

    /**
     * All known import sources.
     *
     * @return MetaSlider_Import_Source[]
     */
    public function sources()
    {
        if (null === $this->sources) {
            $sources = array(
                new MetaSlider_Import_SmartSlider3(),
                new MetaSlider_Import_Slider_Revolution(),
                new MetaSlider_Import_Master_Slider(),
                new MetaSlider_Import_WP_Carousel(),
                new MetaSlider_Import_Depicter(),
            );

            /**
             * Filter the registered import sources.
             *
             * @param MetaSlider_Import_Source[] $sources
             */
            $this->sources = apply_filters('metaslider_import_sources', $sources);
        }

        return $this->sources;
    }

    /**
     * Whether a source's plugin is installed, active or not, and has slideshows.
     *
     * The file check runs first, so sites without these plugins never query the database.
     *
     * @param mixed $source Source instance.
     * @return bool
     */
    private function is_listed($source)
    {
        return $source instanceof MetaSlider_Import_Source
            && $source->is_installed()
            && $source->detect()
            && $source->has_slideshows();
    }

    /**
     * Only the sources with slideshows to import.
     *
     * @return MetaSlider_Import_Source[]
     */
    public function detected_sources()
    {
        return array_values(array_filter($this->sources(), array($this, 'is_listed')));
    }

    /**
     * Whether at least one source has slideshows to import.
     *
     * @return bool
     */
    public function has_detected_sources()
    {
        foreach ($this->sources() as $source) {
            if ($this->is_listed($source)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Look up a source by its id.
     *
     * @param string $id Source id.
     * @return MetaSlider_Import_Source|null
     */
    public function get_source($id)
    {
        foreach ($this->sources() as $source) {
            if ($source->id() === $id) {
                return $source;
            }
        }
        return null;
    }

    /**
     * The capability required to use the importer.
     *
     * @return string
     */
    private function capability()
    {
        return apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
    }

    /**
     * Whether the current admin request is the Import page.
     *
     * @return bool
     */
    private function is_import_page()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return self::PAGE_SLUG === $page;
    }

    /**
     * Enqueue the import screen stylesheet (on metaslider_register_admin_styles).
     *
     * @return void
     */
    public function register_style()
    {
        if (! $this->is_import_page()) {
            return;
        }
        wp_enqueue_style(
            'metaslider-import',
            METASLIDER_ADMIN_URL . 'assets/css/import' . metaslider_asset_suffix() . '.css',
            array(),
            METASLIDER_ASSETS_VERSION
        );
    }

    /**
     * Enqueue the import screen script (on metaslider_register_admin_scripts).
     *
     * @return void
     */
    public function register_script()
    {
        if (! $this->is_import_page()) {
            return;
        }
        wp_enqueue_script(
            'metaslider-import',
            METASLIDER_ADMIN_URL . 'assets/js/import' . metaslider_asset_suffix() . '.js',
            array('jquery'),
            METASLIDER_ASSETS_VERSION,
            true
        );
        wp_localize_script('metaslider-import', 'metaslider_import', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('metaslider_import'),
            'editurl' => admin_url('admin.php?page=metaslider&id='),
            'strings' => array(
                'importing' => __('Importing…', 'ml-slider'),
                'done'      => __('Imported', 'ml-slider'),
                'failed'    => __('Import failed', 'ml-slider'),
                /* translators: %d: number of slides that could not be imported */
                'skipped'   => __('%d slides could not be imported.', 'ml-slider'),
                'edit'      => __('Edit', 'ml-slider'),
                /* translators: %s: slideshow title */
                'success'   => __('Congratulations! Your import is finished. "%s" is now a MetaSlider Slideshow.', 'ml-slider'),
                'edit_new'  => __('Edit your new slideshow', 'ml-slider'),
                'dismiss'   => __('Dismiss this notice.', 'ml-slider'),
                'confirm'   => __('Import this slideshow into MetaSlider Slideshow?', 'ml-slider'),
            ),
        ));
    }

    /**
     * AJAX: import one source slideshow into MetaSlider.
     *
     * @return void
     */
    public function ajax_import()
    {
        if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(sanitize_key(wp_unslash($_REQUEST['_wpnonce'])), 'metaslider_import')) {
            wp_send_json_error(array('message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')), 401);
        }

        if (! current_user_can($this->capability())) {
            wp_send_json_error(array('message' => __('You do not have permission to import slideshows.', 'ml-slider')), 403);
        }

        $source_key = isset($_REQUEST['source']) ? sanitize_key(wp_unslash($_REQUEST['source'])) : '';
        $source_id  = isset($_REQUEST['source_id']) ? sanitize_text_field(wp_unslash($_REQUEST['source_id'])) : '';
        $title      = isset($_REQUEST['title']) ? sanitize_text_field(wp_unslash($_REQUEST['title'])) : '';

        $source = $this->get_source($source_key);
        if (! $source || ! $source->is_installed() || ! $source->detect()) {
            wp_send_json_error(array('message' => __('Unknown import source.', 'ml-slider')), 400);
        }

        if (! $source->is_active()) {
            wp_send_json_error(array('message' => $source->inactive_message()), 400);
        }

        $existing = $this->imported_slideshows();
        if (isset($existing[$source->id() . ':' . $source_id])) {
            wp_send_json_error(array(
                'message'  => __('This slideshow is already imported.', 'ml-slider'),
                'edit_url' => admin_url('admin.php?page=metaslider&id=' . $existing[$source->id() . ':' . $source_id]),
            ), 409);
        }

        if (! MetaSlider_Import_Source::layers_supported() && $source->has_layers($source_id)) {
            wp_send_json_error(array('message' => MetaSlider_Import_Source::layers_message()), 400);
        }

        if ('' === $title) {
            $title = $source->label();
        }

        $import = $source->build($source_id, $title);
        if (is_wp_error($import)) {
            wp_send_json_error(array('message' => $import->get_error_message()), 400);
        }

        $slideshows = new MetaSlider_Slideshows();

        // Download images first, so a failed download can't leave a half-built slideshow
        $skipped = $this->sideload_images($import, $slideshows);
        if (empty($import['slides'])) {
            wp_send_json_error(array('message' => __('None of the images in this slideshow could be imported.', 'ml-slider')), 400);
        }

        $new_id  = 0;
        $catcher = function ($id) use (&$new_id) {
            $new_id = absint($id);
        };
        add_action('metaslider_slideshow_imported', $catcher);
        $result = $slideshows->import(array($import), 'id');
        remove_action('metaslider_slideshow_imported', $catcher);

        if (is_wp_error($result)) {
            // Remove the partly imported slideshow so a retry doesn't create a duplicate
            if ($new_id) {
                $slideshows->delete_all_slides($new_id);
                wp_trash_post($new_id);
            }
            wp_send_json_error(array('message' => $result->get_error_message()), 400);
        }

        $new_id = absint($result);
        update_post_meta($new_id, self::IMPORTED_FROM_META, $source->id() . ':' . $source_id);

        wp_send_json_success(array(
            'slideshow_id' => $new_id,
            'edit_url'     => admin_url('admin.php?page=metaslider&id=' . $new_id),
            'slides'       => count($import['slides']),
            'skipped'      => $skipped,
        ), 200);
    }

    /**
     * Slideshows already imported and not trashed, keyed by "source:id".
     *
     * @return array<string,int> Map of "source:id" to MetaSlider Slideshow ID.
     */
    private function imported_slideshows()
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_value, pm.post_id FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = %s AND p.post_type = 'ml-slider' AND p.post_status = 'publish'",
                self::IMPORTED_FROM_META
            )
        );

        $map = array();
        foreach ((array) $rows as $row) {
            $map[(string) $row->meta_value] = (int) $row->post_id;
        }
        return $map;
    }

    /**
     * Download each slide's remote image into the media library, and pass slides with layers to Pro.
     *
     * A slide is removed from $import when it ends up as an image slide without an image.
     *
     * @param array                 $import     Import array from MetaSlider_Import_Source::build().
     * @param MetaSlider_Slideshows $slideshows Slideshows instance that does the download.
     * @return int Number of slides removed.
     */
    private function sideload_images(&$import, $slideshows)
    {
        $kept    = array();
        $skipped = 0;

        foreach ($import['slides'] as $slide) {
            if (! empty($slide['image_url'])) {
                $attachment_id = $slideshows->import_file_to_media_library($slide['image_url']);
                if (! is_wp_error($attachment_id)) {
                    $slide['meta']['_thumbnail_id'] = $attachment_id;
                }
                unset($slide['image_url']);
            }

            if (! empty($slide['layers'])) {
                $slide['layers'] = $this->sideload_layer_images($slide['layers'], $slideshows);
                $slide           = $this->apply_slide_filter($slide);
            }

            // A slide that is still a plain image slide needs its image
            $is_image_slide = isset($slide['meta']['ml-slider_type']) && 'image' === $slide['meta']['ml-slider_type'];
            if ($is_image_slide && empty($slide['meta']['_thumbnail_id'])) {
                $skipped++;
                continue;
            }

            $slide['order'] = count($kept);
            $kept[]         = $slide;
        }

        $import['slides'] = $kept;

        return $skipped;
    }

    /**
     * Download each image layer's remote image into the media library. Layers whose image fails are dropped.
     *
     * @param array                 $layers     Layers from MetaSlider_Import_Source::normalize_layer().
     * @param MetaSlider_Slideshows $slideshows Slideshows instance that does the download.
     * @return array
     */
    private function sideload_layer_images($layers, $slideshows)
    {
        $kept = array();
        foreach ($layers as $layer) {
            if ('image' === $layer['type'] && ! $layer['attachment_id']) {
                $attachment_id = $slideshows->import_file_to_media_library($layer['image_url']);
                if (is_wp_error($attachment_id)) {
                    continue;
                }
                $layer['attachment_id'] = $attachment_id;
            }
            if ('image' === $layer['type']) {
                $layer['image_url'] = (string) wp_get_attachment_url($layer['attachment_id']);
            }
            $kept[] = $layer;
        }
        return $kept;
    }

    /**
     * Let MetaSlider Slideshow Pro turn a slide's layers into a layer slide.
     *
     * @param array $slide Import slide with "layers", "canvas" and "background_color".
     * @return array Slide ready for MetaSlider_Slideshows::import(), without those keys.
     */
    private function apply_slide_filter($slide)
    {
        /**
         * Filter one imported slide that has layers.
         *
         * Change $slide['meta'] (e.g. set "ml-slider_type" to "html_overlay" and "ml-slider_html")
         * to keep the layers. Unchanged, the slide imports as an image slide and the layers are lost.
         *
         * @since 3.115.0
         *
         * @param array $slide  Slide in MetaSlider_Slideshows::import() format.
         * @param array $layers Layers, see MetaSlider_Import_Source::normalize_layer(). Image layers have an attachment_id.
         * @param array $canvas Width and height in pixels that layer positions are relative to.
         * @param string $background_color CSS color for slides without a background image, or ''.
         */
        $filtered = apply_filters(
            'metaslider_import_slide',
            $slide,
            $slide['layers'],
            isset($slide['canvas']) ? $slide['canvas'] : array(),
            isset($slide['background_color']) ? $slide['background_color'] : ''
        );

        $slide = is_array($filtered) && isset($filtered['meta']) && is_array($filtered['meta']) ? $filtered : $slide;
        unset($slide['layers'], $slide['canvas'], $slide['background_color']);

        return $slide;
    }

    /**
     * Render the detected sources and their importable slideshows.
     *
     * Called from admin/views/pages/import.php.
     *
     * @return void
     */
    public function render_sources()
    {
        $detected = $this->detected_sources();

        if (empty($detected)) {
            echo '<div class="ms-import-empty"><p>';
            esc_html_e('No slideshows from Smart Slider 3, Slider Revolution, Master Slider, WP Carousel or Depicter were found on this site.', 'ml-slider');
            echo '</p></div>';
            return;
        }

        $imported = $this->imported_slideshows();

        foreach ($detected as $source) {
            $active     = $source->is_active();
            $slideshows = $active ? $source->get_slideshows() : array();
            ?>
            <div class="ms-import-source" data-source="<?php echo esc_attr($source->id()); ?>">
                <h2 class="ms-import-source__title"><?php echo esc_html($source->label()); ?></h2>
                <?php if (! $active) : ?>
                    <p class="ms-import-source__inactive"><?php echo esc_html($source->inactive_message()); ?></p>
                <?php elseif (empty($slideshows)) : ?>
                    <p class="ms-import-source__empty"><?php esc_html_e('No slideshows found.', 'ml-slider'); ?></p>
                <?php else : ?>
                    <table class="widefat striped ms-import-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Slideshow', 'ml-slider'); ?></th>
                                <th scope="col" class="ms-import-col-count"><?php esc_html_e('Slides', 'ml-slider'); ?></th>
                                <th scope="col" class="ms-import-col-action"><span class="screen-reader-text"><?php esc_html_e('Action', 'ml-slider'); ?></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($slideshows as $item) : ?>
                                <?php
                                $item_title  = '' !== $item['title'] ? $item['title'] : __('(untitled)', 'ml-slider');
                                $imported_id = isset($imported[$source->id() . ':' . $item['id']]) ? $imported[$source->id() . ':' . $item['id']] : 0;
                                ?>
                                <tr class="ms-import-row<?php echo $imported_id ? ' is-imported' : ''; ?>"
                                    data-source="<?php echo esc_attr($source->id()); ?>"
                                    data-id="<?php echo esc_attr($item['id']); ?>"
                                    data-title="<?php echo esc_attr($item_title); ?>">
                                    <td class="ms-import-cell-title">
                                        <?php echo esc_html($item_title); ?>
                                        <?php if (! empty($item['layers']) && MetaSlider_Import_Source::layers_supported()) : ?>
                                            <span class="ms-import-layers"><?php esc_html_e('Has layers: imported as Layer slides', 'ml-slider'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="ms-import-col-count"><?php echo esc_html(number_format_i18n($item['count'])); ?></td>
                                    <td class="ms-import-col-action">
                                        <div class="ms-import-actions">
                                            <?php if (! $imported_id && ! empty($item['layers']) && ! MetaSlider_Import_Source::layers_supported()) : ?>
                                                <button type="button" class="button button-primary ms-import-btn" disabled>
                                                    <?php esc_html_e('Import', 'ml-slider'); ?>
                                                </button>
                                                <span class="ms-import-status ms-import-needs-pro">
                                                    <?php echo esc_html(metaslider_pro_is_active() ? __('Needs a newer MetaSlider Slideshow Pro', 'ml-slider') : __('Needs MetaSlider Slideshow Pro', 'ml-slider')); ?>
                                                    <?php if (metaslider_user_sees_call_to_action()) : ?>
                                                        <a href="<?php echo metaslider_get_upgrade_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_url()'d ?>" target="_blank" rel="noopener"><?php esc_html_e('Upgrade', 'ml-slider'); ?></a>
                                                    <?php endif; ?>
                                                </span>
                                            <?php elseif ($imported_id) : ?>
                                                <button type="button" class="button button-primary ms-import-btn" disabled>
                                                    <?php esc_html_e('Imported', 'ml-slider'); ?>
                                                </button>
                                                <span class="ms-import-status is-done" aria-live="polite">
                                                    <a class="ms-import-editlink" href="<?php echo esc_url(admin_url('admin.php?page=metaslider&id=' . $imported_id)); ?>"><?php esc_html_e('Edit', 'ml-slider'); ?></a>
                                                </span>
                                            <?php else : ?>
                                                <button type="button" class="button button-primary ms-import-btn" <?php disabled(0, $item['count']); ?>>
                                                    <?php esc_html_e('Import', 'ml-slider'); ?>
                                                </button>
                                                <span class="ms-import-status" aria-live="polite"></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <?php
        }
    }
}
