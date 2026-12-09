<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="b2s-network-editor-image-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="b2s-network-editor-image" aria-hidden="true" data-backdrop="false" style="display: none;">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="b2s-modal-close close b2s-network-editor-image-btn-close" data-modal-name="#b2s-network-editor-image-modal">&times;</button>
                <h4 class="modal-title"><?php esc_html_e('Edit image for', 'blog2social'); ?>
                    <span id="b2s-network-editor-image-network-account"></span>
                </h4>
            </div>
            <div id="b2s-network-editor-image-area" class="modal-body">
                <div id="b2s-network-editor-error-not-save" class="alert alert-danger">
                    <span class="glyphicon glyphicon-remove"></span> <?php esc_html_e('Image could not save in your library. Please make sure that you have enough permissions to save the image.', 'blog2social'); ?>
                </div>
                <div id="b2s-network-editor-image-div">
                    <img id="b2s-network-editor-image-src" src="" alt="">
                </div>
            </div>
            <div class="modal-footer">
                <cropperoptions id="b2s-network-editor-image-option-area">
                    <button type="button" class="btn btn-primary b2s-network-editor-image-option" id="b2s-rot-left">&#8592;</button>
                    <button type="button" class="btn btn-primary b2s-network-editor-image-option" id="b2s-rot-right">&#8594;</button>
                    <button type="button" class="btn btn-primary b2s-network-editor-image-option" id="b2s-x-mirror">&#8596;</button>
                    <button type="button" class="btn btn-primary b2s-network-editor-image-option" id="b2s-y-mirror">&#8597;</button>
                    <button type="button" class="btn btn-success b2s-network-editor-image-option" id="b2s-network-editor-image-btn-save"><?php esc_html_e('Save', 'blog2social'); ?></button>
                </cropperoptions>
                <input id="b2s-network-editor-image-rest-nonce" value="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>" type="hidden">
                <input id="b2s-network-editor-image-rest-endpoint" value="<?php echo esc_attr(rest_url()); ?>" type="hidden">
                <input id="b2s-network-editor-image-network-auth-id" value="" type="hidden">
                <input id="b2s-network-editor-image-network-id" value="" type="hidden">
                <input id="b2s-network-editor-image-name" value="" type="hidden">
                <input id="b2s-network-editor-image-network-count" value="" type="hidden">
            </div>
        </div>
    </div>
</div>
