(function ($) {
	// Only markup NextGEN printed in this request becomes a slider (#1299). The renderer gives each slideshow
	// a random data-ngg-instance token and registers it in window.ngg_slideshow_instances from a script
	// printed after the markup. Post or comment content can copy the classes and data-gallery-id, but it
	// cannot run a script, so it cannot register a token. The list is trusted only as a real array: an
	// element injected with that id turns the global into an element, never into an array.
	var isRegistered = function (element) {
		var list = window.ngg_slideshow_instances;
		var token = element.getAttribute('data-ngg-instance');

		return !!token && Array.isArray(list) && list.indexOf(token) !== -1;
	};

	var init = function () {
		$.each(window.galleries, function (index, gallery) {
			if (gallery.display_type === 'photocrati-nextgen_basic_slideshow') {
				var settings = gallery.display_settings;
				var fadeValue = settings.transition_style == 'fade' ? true : false;
				// Markup added after page load (AJAX pagination, a page builder preview) arrives with 'refreshed';
				// slideshows that are already running are left alone.
				var $slideshow = $(
					'.ngg-galleryoverview.ngg-slideshow[data-gallery-id="' + gallery.ID + '"]'
				)
					.not('.slick-initialized')
					.filter(function () {
						return isRegistered(this);
					});
				if (!$slideshow.length) {
					return;
				}
				$slideshow.slick({
					autoplay: Number(settings.autoplay) ? true : false,
					arrows: Number(settings.arrows) ? true : false,
					draggable: false,
					dots: false,
					fade: fadeValue,
					autoplaySpeed: settings.interval,
					speed: settings.transition_speed,
					pauseOnHover: Number(settings.pauseonhover) ? true : false
				});
				$slideshow.css({
					visibility: 'visible'
				});
			}
		});
	};

	$(init);
	$(document).on('refreshed', init);
})(jQuery);
