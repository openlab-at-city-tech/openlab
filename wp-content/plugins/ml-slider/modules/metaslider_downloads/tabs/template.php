<?php
if (! defined('ABSPATH')) {
    die('No direct access.');
}

$custom_template = isset($this->slide_settings['custom_template']) && strlen($this->slide_settings['custom_template'])
    ? $this->slide_settings['custom_template']
    : $this->get_default_caption_template();
$slide_count = $this->get_slides_count();
?>
<div class="thumb-col-settings">
    <div class="metaslider-ui-inner metaslider-slide-thumb">
        <div class="thumb msdownloads"></div>
    </div>
    <div>
        <div class="updated ms-slideshow-warning msdownloads-count-text">
            <p><?php
            printf(
                /* translators: %d: number of slides */
                esc_html(_n(
                    'The current options will generate %d file slide. Adjust the options in the File Filters and Display Settings tabs to get a different display.',
                    'The current options will generate %d file slides. Adjust the options in the File Filters and Display Settings tabs to get a different display.',
                    (int) $slide_count,
                    'ml-slider'
                )),
                (int) $slide_count
            );
            ?></p>
            <p style="display: none;"><?php esc_html_e('Please refresh this page to see how many file slides this slide will generate', 'ml-slider'); ?></p>
        </div>
        <div style="position: relative;">
            <?php echo $this->get_template_tags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_template_tags() ?>
        </div>
        <div class="row last <?php echo esc_attr(metaslider_editor_pending_class()); ?>">
            <textarea class="wysiwyg-msdownloads" id="editor<?php echo esc_attr($this->slide->ID); ?>" name="attachment[<?php echo esc_attr($this->slide->ID); ?>][settings][custom_template]" data-type="msdownloads"><?php echo esc_textarea($custom_template); ?></textarea>
        </div>
    </div>
</div>
