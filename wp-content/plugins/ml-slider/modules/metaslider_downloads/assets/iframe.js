/**
 * "MetaSlider Downloads" tab in the "Add Slide" window: creates the slide.
 *
 * @since 3.116.0
 */
(function ($) {
    $(function () {
        $('body').on('click', '.media-button', function (e) {
            e.preventDefault();

            var APP = window.parent.metaslider.app.MetaSlider;
            APP && APP.notifyInfo('metaslider/creating-slides', APP.sprintf(APP.__('Preparing %s slide...', 'ml-slider'), '1'), true);

            $.post(window.ajaxurl, {
                action: 'create_msdownloads_slide',
                slider_id: window.parent.metaslider_slider_id,
                approach: $('.approach').val(),
                nonce: metaslider_msdownloads_iframe.nonce
            }, function (response) {
                $('.approach').val('taxonomies');
                window.parent.metaslider.after_adding_slide_success(response.data);
            }).fail(function (xhr) {
                var error = xhr.responseJSON && xhr.responseJSON.data;
                APP && APP.notifyError(
                    'metaslider/slide-create-failed',
                    (error && error.message) || (typeof error === 'string' && error) || APP.__('Undefined error occurred', 'ml-slider'),
                    true
                );
            });
        });
    });
}(jQuery));
