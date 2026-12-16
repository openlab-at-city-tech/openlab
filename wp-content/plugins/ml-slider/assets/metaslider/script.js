jQuery(document).ready(function($){
    if ($('#wp-admin-bar-ms-main-menu').length) {
        var slideshow_ids = $('.ml-slider').map(function() {
            return this.id;
        }).toArray();
        var clean_slideshow_ids = [...new Set(slideshow_ids)];
    
        var ms_clean_base_url = function(url) {
            return url.replace(/\/[a-z]{2}(?=\/|$)/i, '');
        }

        $.each(clean_slideshow_ids, function(index, item) {
            // Page content can set any id, so only accept real slideshow ids and never build HTML from them
            var match = /^metaslider-id-(\d+)$/.exec(item);
            if (!match) {
                return true;
            }
            var id = match[1];
            var link = $('<a class="ab-item" target="_blank"></a>')
                .attr('href', ms_clean_base_url(wpData.baseUrl) + '/wp-admin/admin.php?page=metaslider&id=' + id)
                .text('Edit ' + ($(document.getElementById(item)).attr('aria-label') || ''));
            $('<li id="wp-admin-bar-all-slideshows-list" class="ms_admin_menu_item"></li>')
                .append(link)
                .appendTo('#wp-admin-bar-ms-main-menu-default');
        });
    }

    //Accessibility
    $('.metaslider .flex-next, .metaslider .flex-prev, .metaslider .flex-pauseplay a').attr('role', 'button');
});

// Accessibility for the FlexSlider controls
var metaslider_a11y_setup = (function($) {
    var buttons = '.flex-prev, .flex-next, .flex-pauseplay a';

    // Focus from a mouse click should not pause the slideshow
    var isKeyboardFocus = function(el) {
        try {
            return el.matches(':focus-visible');
        } catch (e) {
            return true;
        }
    };

    var getPauser = function(root, el) {
        if (root.hasClass('metaslider-flex')) {
            var flex = el.data('flexslider');
            // A Play/Pause button already lets people stop the slideshow
            if (!flex || flex.vars.pausePlay) {
                return null;
            }
            return {
                pause: function() {
                    if (!flex.playing) {
                        return false;
                    }
                    flex.pause();
                    return true;
                },
                resume: function(acted) {
                    if (acted && flex.vars.pauseOnAction) {
                        return;
                    }
                    if (flex.vars.slideshow && !flex.manualPause && !flex.stopped) {
                        flex.play();
                    }
                }
            };
        }

        return null;
    };

    var setup = function(root, el) {
        root.find(buttons).each(function() {
            var control = $(this);
            if (!control.attr('role')) {
                control.attr('role', 'button');
            }
        });

        if (!el || !el.length || el.data('ms-a11y')) {
            return;
        }
        el.data('ms-a11y', true);

        // Stop the slides moving while a keyboard user is inside the slideshow
        var pauser = getPauser(root, el);
        if (!pauser) {
            return;
        }
        var pausedByFocus = false;
        var acted = false;
        root.off('.msA11y').on('focusin.msA11y', function(e) {
            if (!pausedByFocus && isKeyboardFocus(e.target)) {
                pausedByFocus = pauser.pause();
                acted = false;
            }
        }).on('click.msA11y', buttons + ', .flex-control-nav a', function() {
            acted = pausedByFocus;
        }).on('keydown.msA11y', function(e) {
            if (/^(ArrowLeft|ArrowRight|Left|Right)$/.test(e.key)) {
                acted = pausedByFocus;
            }
        }).on('focusout.msA11y', function(e) {
            if (!pausedByFocus || (e.relatedTarget && $.contains(root[0], e.relatedTarget))) {
                return;
            }
            pausedByFocus = false;
            pauser.resume(acted);
        });
    };

    // Links used as buttons should also work with the Space key
    $(document).on('keydown', '.metaslider [role="button"]', function(e) {
        if (/^(BUTTON|INPUT|SELECT|TEXTAREA)$/.test(this.tagName)) {
            return;
        }
        var key = e.key || e.keyCode;
        var space = key === ' ' || key === 'Spacebar' || key === 32;
        var enter = key === 'Enter' || key === 13;
        if (space || (enter && !this.hasAttribute('href'))) {
            e.preventDefault();
            this.click();
        }
    });

    $.each(window.jQuery && window.jQuery !== $ ? [$, window.jQuery] : [$], function(i, jq) {
        jq(document).on('metaslider/initialized', function(e, identifier) {
            var el = jq(identifier);
            setup(el.closest('.metaslider'), el);
        });
    });

    return function(root) {
        var el = root.find('[id^="metaslider_"]').filter(function() {
            return /^metaslider_\d+$/.test(this.id);
        }).first();
        // Slideshows that have not started yet are set up by metaslider/initialized
        var started = el.data('flexslider');
        setup(root, started ? el : null);
    };
})(window.metaslider_jQuery || jQuery);

jQuery(document).ready(function($){
    $('.metaslider').each(function() {
        metaslider_a11y_setup($(this));
    });
});
