jQuery(function ($) {
	// The ngg-album-desc element is only used for compact albums. Its title is cut with shave() to
	// the height the CSS gives it, at the width the title has when shave() runs. A compact album
	// tile floats, so its width comes from its preview image: shave again once that image has
	// loaded, on window load and after a resize, or titles stay cut at the width they had before
	// the images arrived.
	const titleSelector = '.ngg-album-desc';

	const shaveTitles = function (titles) {
		if (typeof shave !== 'function') {
			return;
		}
		$(titles).each(function () {
			// Measure each title on its own, and only once: a title box that follows its text
			// would otherwise shrink to the shaved text on every pass.
			let height = Number(this.dataset.nggShaveHeight);
			if (!height) {
				height = $(this).height();
				if (!height) {
					// Hidden or not laid out yet; a later pass measures it.
					return;
				}
				this.dataset.nggShaveHeight = height;
			}
			shave(this, height);
		});
	};

	const titles = document.querySelectorAll(titleSelector);
	if (titles.length) {
		shaveTitles(titles);

		document.querySelectorAll('.ngg-album-compact img.Thumb').forEach(function (img) {
			if (img.complete) {
				return;
			}
			const tile = img.closest('.ngg-album-compact');
			const onSettled = function () {
				img.removeEventListener('load', onSettled);
				img.removeEventListener('error', onSettled);
				if (tile) {
					shaveTitles(tile.querySelectorAll(titleSelector));
				}
			};
			img.addEventListener('load', onSettled);
			img.addEventListener('error', onSettled);
		});

		if (document.readyState !== 'complete') {
			window.addEventListener('load', function () {
				shaveTitles(document.querySelectorAll(titleSelector));
			});
		}

		let resizeTimer;
		window.addEventListener('resize', function () {
			clearTimeout(resizeTimer);
			resizeTimer = setTimeout(function () {
				shaveTitles(document.querySelectorAll(titleSelector));
			}, 150);
		});
	}

	$('.ngg-albumoverview').each(function () {
		$(this).css('opacity', 1.0);
	});
});
