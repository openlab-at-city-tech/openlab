/**
 * Blog2Social – AI Assistant landing page (blog2social-ai-content-creator)
 * V3.3: interactive previews (text, image, AI templates) + video tutorial.
 *
 * - Loaded only on the AI Assistant page (enqueued from views/b2s/ai.dashboard.php).
 * - Uses the plugin's jQuery dependency for DOM selection, updates and events.
 * - No API requests or credits: previews use prepared text and local example images.
 * - The only external content is the YouTube tutorial (youtube-nocookie.com), loaded on click only.
 * - Progressive enhancement: without this script the page shows the static final state.
 * - Respects prefers-reduced-motion (results are shown immediately, no animations).
 * - Does not touch the activation, license or connection logic (general.js).
 */
(function () {
    'use strict';

    var $page = jQuery('.b2s-ai-page').first();
    if (!$page.length) {
        return;
    }

    var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    function reducedMotion() {
        return !!(motionQuery && motionQuery.matches);
    }

    function wait(ms) {
        return new Promise(function (resolve) {
            window.setTimeout(resolve, ms);
        });
    }

    function setRunLabel($button, again) {
        var $label = $button.find('.b2s-ai-demo-run-label').first();
        if (!$label.length) {
            return;
        }
        if (!$button.is('[data-label-initial]')) {
            $button.attr('data-label-initial', $label.text());
        }
        var label = again ? $button.attr('data-label-again') : $button.attr('data-label-initial');
        if (typeof label === 'string') {
            $label.text(label);
        }
    }

    /** Marks a run button as busy: further clicks are ignored, focus stays on the button. */
    function setBusy($button, busy) {
        $button.attr('aria-busy', busy ? 'true' : 'false');
        if (busy) {
            $button.attr('aria-disabled', 'true');
        } else {
            $button.removeAttr('aria-disabled');
        }
    }

    function announce($demo, suffix) {
        var $region = $demo.find('[data-b2s-ai-announce]').first();
        if (!$region.length) {
            return;
        }
        $region.text('');
        window.setTimeout(function () {
            $region.text(($region.attr('data-message') || '') + (suffix ? ' ' + suffix : ''));
        }, 50);
    }

    /* ------------------------------------------------------------------
     * 1. Text preview: loading state -> typewriter -> hashtags
     * ------------------------------------------------------------------ */
    function initTextDemo($demo) {
        var $button = $demo.find('[data-b2s-ai-run]').first();
        var $full = $demo.find('[data-b2s-ai-full]').first();
        var $live = $demo.find('[data-b2s-ai-live]').first();
        if (!$button.length || !$full.length || !$live.length) {
            return;
        }
        var text = $full.text().replace(/\s+/g, ' ').trim();
        var busy = false;

        function finish() {
            $live.text(text);
            $demo.attr('data-state', 'done').addClass('is-complete');
            setRunLabel($button, true);
            setBusy($button, false);
            busy = false;
            announce($demo);
        }

        function run() {
            if (busy) {
                return;
            }
            busy = true;
            setBusy($button, true);
            $demo.removeClass('is-complete');
            $live.text('');
            if (reducedMotion()) {
                finish();
                return;
            }
            $demo.attr('data-state', 'loading');
            wait(900).then(function () {
                $demo.attr('data-state', 'typing');
                // Whole caption in about 2 seconds, independent of the language.
                var step = Math.max(12, Math.min(32, Math.round(2000 / text.length)));
                var i = 0;
                (function type() {
                    i += 1;
                    $live.text(text.slice(0, i));
                    if (i < text.length) {
                        window.setTimeout(type, step);
                    } else {
                        window.setTimeout(finish, 250);
                    }
                })();
            });
        }

        $demo.attr('data-state', 'idle');
        $button.on('click', run);
    }

    /* ------------------------------------------------------------------
     * 2. Image preview: each run shows another prepared example image
     *    (random order, no repetition until all were shown), with the
     *    existing animation: shimmer -> blurred image -> sharp image (~2.5 s)
     * ------------------------------------------------------------------ */
    function shuffle(list) {
        var a = list.slice();
        for (var i = a.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var t = a[i];
            a[i] = a[j];
            a[j] = t;
        }
        return a;
    }

    var preloadCache = {};
    function preload(src) {
        if (!preloadCache[src]) {
            var $image = jQuery('<img>').attr('decoding', 'async');
            preloadCache[src] = new Promise(function (resolve) {
                $image.one('load', function () {
                    var image = $image.get(0);
                    if (image && typeof image.decode === 'function') {
                        image.decode().then(resolve, resolve);
                    } else {
                        resolve();
                    }
                }).one('error', resolve);
                $image.attr('src', src);
            });
        }
        return preloadCache[src];
    }

    function initImageDemo($demo) {
        var $button = $demo.find('[data-b2s-ai-run]').first();
        var $image = $demo.find('.b2s-ai-demo-img').first();
        var $styleLabel = $demo.find('[data-b2s-ai-style]').first();
        var altTemplate = $demo.attr('data-alt-template') || '';
        var examples = [];
        try {
            examples = JSON.parse($demo.attr('data-examples') || '[]');
        } catch (e) {
            examples = [];
        }
        if (!$button.length || !$image.length) {
            return;
        }
        var queue = [];
        var last = null;
        var busy = false;

        function nextExample() {
            if (!examples.length) {
                return null;
            }
            if (!queue.length) {
                queue = shuffle(examples);
                // A new round never starts with the image that was shown last.
                if (queue.length > 1 && last && queue[0].src === last.src) {
                    queue.push(queue.shift());
                }
            }
            return queue[0];
        }

        function show(example) {
            if (!example) {
                return;
            }
            $image.attr('src', example.src);
            if (altTemplate) {
                $image.attr('alt', altTemplate.replace('%s', example.label));
            }
        }

        function finish(example) {
            $demo.attr('data-state', 'done');
            setRunLabel($button, true);
            setBusy($button, false);
            busy = false;
            announce($demo, example ? '(' + example.label + ')' : '');
            // Prepare the following image in the background.
            var upcoming = nextExample();
            if (upcoming) {
                preload(upcoming.src);
            }
        }

        function run() {
            if (busy) {
                return;
            }
            busy = true;
            setBusy($button, true);
            var example = nextExample();
            if (example) {
                queue.shift();
                last = example;
                if ($styleLabel.length) {
                    $styleLabel.text(example.label);
                }
            }
            var ready = example ? preload(example.src) : Promise.resolve();

            if (reducedMotion()) {
                ready.then(function () {
                    show(example);
                    finish(example);
                });
                return;
            }
            $demo.attr('data-state', 'loading');
            // Run the loading animation while the image is preloaded; reveal when both are ready.
            Promise.all([ready, wait(900)]).then(function () {
                show(example);
                $demo.attr('data-state', 'reveal');
                return wait(1600);
            }).then(function () {
                finish(example);
            });
        }

        $demo.attr('data-state', 'idle');
        $button.on('click', run);

        // Preload the first example after the page has loaded, so the first click starts without delay.
        var first = nextExample();
        if (first) {
            jQuery(window).one('load.b2sAiImageDemo', function () {
                preload(first.src);
            });
        }
    }

    /* ------------------------------------------------------------------
     * 3. AI templates: prepared text variants (tone x length) with matching
     *    hashtags. The settings are applied when "Generate preview" is clicked;
     *    nothing is sent anywhere or saved.
     * ------------------------------------------------------------------ */
    function appendHashtags($target, tags) {
        if (!tags) {
            return;
        }
        var $span = jQuery('<span>').addClass('b2s-ai-tpl-hashtags').text(tags).prepend('<br>');
        $target.append($span);
    }

    function initTemplateDemo($demo) {
        var $button = $demo.find('[data-b2s-ai-run]').first();
        var $full = $demo.find('[data-b2s-ai-full]').first();
        var $live = $demo.find('[data-b2s-ai-live]').first();
        var $sizer = $demo.find('.b2s-ai-tpl-sizer').first();
        var data;
        try {
            data = JSON.parse($demo.attr('data-texts') || '{}');
        } catch (e) {
            return;
        }
        if (!$button.length || !$full.length || !$live.length || !data.texts) {
            return;
        }
        var hashtags = data.hashtags || {};
        var busy = false;

        function checked(name, fallback) {
            var $input = $demo.find('input[name="' + name + '"]:checked').first();
            return $input.length ? $input.val() : fallback;
        }

        function finish(tone, text) {
            $full.text(text);
            appendHashtags($full, hashtags[tone]);
            $live.text(text);
            $demo.attr('data-state', 'done').addClass('is-complete');
            setRunLabel($button, true);
            setBusy($button, false);
            busy = false;
            announce($demo);
        }

        function run() {
            if (busy) {
                return;
            }
            busy = true;
            setBusy($button, true);
            $demo.removeClass('is-complete');
            var tone = checked('b2s-ai-tpl-tone', 'friendly');
            var length = checked('b2s-ai-tpl-length', 'short');
            var text = data.texts[tone] && data.texts[tone][length] ? data.texts[tone][length] : '';
            $live.text('');
            if (reducedMotion()) {
                finish(tone, text);
                return;
            }
            $demo.attr('data-state', 'loading');
            wait(700).then(function () {
                $demo.attr('data-state', 'typing');
                // Each variant in about 1.8 seconds, independent of the chosen length.
                var step = Math.max(8, Math.min(30, Math.round(1800 / Math.max(1, text.length))));
                var i = 0;
                (function type() {
                    i += 1;
                    $live.text(text.slice(0, i));
                    if (i < text.length) {
                        window.setTimeout(type, step);
                    } else {
                        window.setTimeout(function () {
                            finish(tone, text);
                        }, 200);
                    }
                })();
            });
        }

        // Reserve the height of the variant that needs the most lines at the current
        // width (not simply the most characters), so the result never jumps.
        function fitSizer() {
            if (!$sizer.length) {
                return;
            }
            var bestTone = null;
            var bestHeight = -1;
            Object.keys(data.texts).forEach(function (tone) {
                $sizer.text(data.texts[tone].long || '');
                appendHashtags($sizer, hashtags[tone]);
                var height = $sizer.outerHeight();
                if (height > bestHeight) {
                    bestHeight = height;
                    bestTone = tone;
                }
            });
            if (bestTone) {
                $sizer.text(data.texts[bestTone].long || '');
                appendHashtags($sizer, hashtags[bestTone]);
            }
        }
        var resizeTimer = null;
        fitSizer();
        jQuery(window).on('resize.b2sAiTemplate', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(fitSizer, 150);
        });

        $demo.attr('data-state', 'idle');
        $button.on('click', run);
    }

    /* ------------------------------------------------------------------
     * 4. Video tutorial in a Bootstrap modal. The dialog first shows a local
     *    preview image and the privacy note; YouTube (youtube-nocookie.com) is
     *    loaded only after "Play video" and removed again when the dialog closes.
     *    Fallback (no Bootstrap modal, or consent for external media declined via
     *    the WP Consent API): the link opens the video on YouTube in a new tab.
     * ------------------------------------------------------------------ */
    function initTutorial($section) {
        var $modal = $section.find('.b2s-ai-video-modal').first();
        var $frame = $section.find('[data-b2s-ai-video-frame]').first();
        var $start = $section.find('[data-b2s-ai-video-start]').first();
        var embed = $section.attr('data-embed');
        var $triggers = $section.find('[data-b2s-ai-video]');
        if (!$modal.length || !$frame.length || !$start.length || !embed || !$triggers.length) {
            return;
        }
        var $lastTrigger = jQuery();
        var eventsBound = false;

        // Check at click time, independent of the loading order of Bootstrap.
        function modalAvailable() {
            return !!(jQuery.fn && typeof jQuery.fn.modal === 'function');
        }

        function consentDeclined() {
            return typeof window.wp_has_consent === 'function' && !window.wp_has_consent('marketing');
        }

        function stop() {
            $frame.find('iframe').remove();
            $frame.removeClass('is-playing');
        }

        function play() {
            stop();
            var $iframe = jQuery('<iframe>').attr({
                src: embed + '?autoplay=1&rel=0&modestbranding=1&hl=' + encodeURIComponent($section.attr('data-lang') || 'en'),
                title: $section.attr('data-title') || '',
                allow: 'autoplay; encrypted-media; picture-in-picture',
                allowfullscreen: '',
                referrerpolicy: 'strict-origin-when-cross-origin'
            });
            $frame.append($iframe).addClass('is-playing');
            // Keep focus in the dialog (not inside the cross-origin player), so ESC still closes it.
            $modal.trigger('focus');
        }

        function bindModalEvents() {
            if (eventsBound) {
                return;
            }
            eventsBound = true;
            $modal.on('shown.bs.modal', function () {
                $start.trigger('focus');
            });
            $modal.on('hide.bs.modal', stop);
            $modal.on('hidden.bs.modal', function () {
                stop();
                if ($lastTrigger.length) {
                    $lastTrigger.trigger('focus');
                }
            });
        }

        function open(event) {
            if (!modalAvailable() || consentDeclined()) {
                return;
            }
            event.preventDefault();
            bindModalEvents();
            $lastTrigger = jQuery(this);
            stop();
            $modal.modal('show');
        }

        $start.on('click', play);
        $triggers.attr('aria-haspopup', 'dialog').on('click', open);
    }

    /* ------------------------------------------------------------------
     * Init
     * ------------------------------------------------------------------ */
    $page.addClass('b2s-ai-interactive');
    $page.find('[data-b2s-ai-text-demo]').each(function () {
        initTextDemo(jQuery(this));
    });
    $page.find('[data-b2s-ai-image-demo]').each(function () {
        initImageDemo(jQuery(this));
    });
    $page.find('[data-b2s-ai-template-demo]').each(function () {
        initTemplateDemo(jQuery(this));
    });
    $page.find('[data-b2s-ai-tutorial]').each(function () {
        initTutorial(jQuery(this));
    });
})();
