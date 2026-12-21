<?php if (!defined('ABSPATH')) {
    die('No direct access.');
} ?>
<div id="metaslider-ui" class="metaslider">
<div class="metaslider-start mt-16" id="import-screen">
    <div class="pb-5 pl-5 pr-5 pt-0">
        <div class="wrap">
            <h1 class="wp-heading-inline pt-0">
                <?php esc_html_e('Import from other slider plugins', 'ml-slider'); ?>
                <span class="ms-import-beta"><?php esc_html_e('(Beta)', 'ml-slider'); ?></span>
            </h1>
        </div>
        <?php // v-pre: the notice is added by import.js, keep Vue from re-rendering it away ?>
        <div class="ms-import-notices" aria-live="polite" v-pre></div>
        <?php // v-pre: titles from other plugins must not be read as Vue template code ?>
        <div class="section-content-wrapper tabs-content-wrapper bg-white tabs-content-adjust" v-pre>
            <h2 class="ms-heading"><?php esc_html_e('Slideshows found on this site', 'ml-slider'); ?></h2>
            <p>
                <?php esc_html_e('Bring slideshows from other slider plugins into MetaSlider Slideshow. Click Import to copy a slideshow and its images into MetaSlider Slideshow. The original stays untouched.', 'ml-slider'); ?>
            </p>
            <?php
            $ms_import_labels = array();
            foreach (MetaSlider_Import::get_instance()->sources() as $ms_import_source) {
                if ($ms_import_source instanceof MetaSlider_Import_Source) {
                    $ms_import_labels[] = $ms_import_source->label();
                }
            }
            ?>
            <?php if (!empty($ms_import_labels)) : ?>
                <p class="ms-import-supported">
                    <?php
                    // %l joins the names as a localized list, "A, B, and C"
                    echo esc_html(wp_sprintf(
                        /* translators: %l is a list of plugin names */
                        __('Supported plugins: %l.', 'ml-slider'),
                        $ms_import_labels
                    ));
                    ?>
                </p>
            <?php endif; ?>
            <p class="ms-import-note">
                <?php if (MetaSlider_Import_Source::layers_supported()) : ?>
                    <?php esc_html_e('Slides with layers are imported as Layer slides. Text, buttons and images keep their place, and their animations are matched as closely as possible. Background videos are not imported.', 'ml-slider'); ?>
                <?php else : ?>
                    <?php esc_html_e('Slides are imported as image slides. Slideshows with layers need MetaSlider Slideshow Pro. Background videos are not imported.', 'ml-slider'); ?>
                <?php endif; ?>
            </p>
            <?php if (metaslider_user_sees_call_to_action()) : ?>
                <div class="ms-import-upgrade">
                    <p>
                        <?php esc_html_e('MetaSlider Slideshow Pro imports layers too. Text, buttons and images keep their place and their animations, and you can edit them in the layer editor.', 'ml-slider'); ?>
                    </p>
                    <a class="inline-flex items-center justify-center px-5 py-2 border border-transparent rounded-md text-white bg-orange hover:bg-orange-darker active:bg-orange-darkest transition ease-in-out duration-150 md:w-auto text-base" href="<?php echo metaslider_get_upgrade_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_url()'d ?>" target="_blank" aria-label="<?php esc_attr_e('Upgrade now', 'ml-slider'); ?>">
                        <?php esc_html_e('Upgrade now', 'ml-slider'); ?>
                        <span class="dashicons dashicons-external border-0"></span>
                    </a>
                </div>
            <?php endif; ?>

            <?php MetaSlider_Import::get_instance()->render_sources(); ?>

            <p class="ms-import-support">
                <?php esc_html_e('Problem with an import?', 'ml-slider'); ?>
                <a class="ms-import-support__link" href="https://www.metaslider.com/support/" target="_blank" rel="noopener">
                    <?php esc_html_e('Contact support', 'ml-slider'); ?>
                    <span class="dashicons dashicons-external" aria-hidden="true"></span>
                </a>
            </p>
        </div>
    </div>
</div>
</div>
