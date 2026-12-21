/**
 * MetaSlider — Import from other plugins.
 *
 * Handles the per-slideshow "Import" buttons on the Import admin screen:
 * posts to the ms_import_from_plugin AJAX action and reports progress inline.
 */
(function ($) {
    'use strict';

    if (typeof window.metaslider_import === 'undefined') {
        return;
    }

    var cfg = window.metaslider_import;

    // One success notice at the top of the list, scrolled into view so it isn't missed
    function congratulate(title, editUrl) {
        var $area = $('.ms-import-notices');
        if (! $area.length || ! cfg.strings.success) {
            return;
        }

        // Same look as Pro's "requires the free plugin" notice: logo, one large line, button
        var $notice = $('<div>').addClass('notice notice-success ms-import-success');
        // Function replacement so "$" patterns in a title are kept as typed
        var message = cfg.strings.success.replace('%s', function () {
            return String(title || '');
        });
        var $text   = $('<p>').text(message + ' ');
        $('<a>')
            .attr('href', editUrl)
            .addClass('ms-import-success__button')
            .text(cfg.strings.edit_new)
            .append($('<span>').attr('aria-hidden', 'true').addClass('ms-import-success__arrow'))
            .appendTo($text);
        $notice.append($text);
        $('<button type="button">')
            .addClass('notice-dismiss')
            .append($('<span>').addClass('screen-reader-text').text(cfg.strings.dismiss))
            .on('click', function () {
                $notice.remove();
            })
            .appendTo($notice);

        $area.empty().append($notice);

        var top = $area.offset().top;
        if (top < $(window).scrollTop() || top > $(window).scrollTop() + $(window).height()) {
            $('html, body').animate({ scrollTop: Math.max(0, top - 60) }, 200);
        }
    }

    $(document).on('click', '.ms-import-btn', function (e) {
        e.preventDefault();

        var $btn    = $(this);
        var $row    = $btn.closest('.ms-import-row');
        var $status = $row.find('.ms-import-status');
        // attr() not data(): jQuery turns titles like "0" or "2.50" into numbers
        var title   = $row.attr('data-title');

        if ($btn.prop('disabled') || $row.hasClass('is-imported')) {
            return;
        }

        if (cfg.strings.confirm && ! window.confirm(cfg.strings.confirm)) {
            return;
        }

        $btn.prop('disabled', true);
        $row.removeClass('is-error').addClass('is-importing');
        $status.removeClass('is-error is-done').text(cfg.strings.importing);

        $.post(cfg.ajaxurl, {
            action: 'ms_import_from_plugin',
            _wpnonce: cfg.nonce,
            source: $row.data('source'),
            source_id: $row.data('id'),
            title: title
        }).done(function (response) {
            if (response && response.success && response.data) {
                imported(response.data.edit_url);
                congratulate(title, response.data.edit_url);

                if (response.data.skipped && cfg.strings.skipped) {
                    $('<span>')
                        .addClass('ms-import-skipped')
                        .text(' ' + cfg.strings.skipped.replace('%d', response.data.skipped))
                        .appendTo($status);
                }
            } else {
                fail(response && response.data ? response.data.message : cfg.strings.failed);
            }
        }).fail(function (xhr) {
            // Already imported (e.g. from another tab): show it as imported instead of an error
            if (xhr && xhr.status === 409 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.edit_url) {
                imported(xhr.responseJSON.data.edit_url);
                return;
            }
            var msg = cfg.strings.failed;
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                msg = xhr.responseJSON.data.message;
            }
            fail(msg);
        });

        function imported(editUrl) {
            $row.removeClass('is-importing is-error').addClass('is-imported');
            $status.removeClass('is-error').addClass('is-done').empty();
            $('<a>')
                .attr('href', editUrl)
                .addClass('ms-import-editlink')
                .text(cfg.strings.edit)
                .appendTo($status);
            $btn.prop('disabled', true).text(cfg.strings.done);
        }

        function fail(message) {
            $row.removeClass('is-importing').addClass('is-error');
            $status.addClass('is-error').text(message);
            $btn.prop('disabled', false);
        }
    });
}(jQuery));
