/**
 * Basic Thumbnails: keep the "Number of columns" row breaks from splitting rows on narrow screens.
 *
 * The legacy view and the legacy templates end every Nth thumbnail with a <br style="clear: both" />.
 * While the gallery is wide enough for N thumbnails that gives rows of exactly N. When it is not, the
 * floats already wrap before the <br/>, and the <br/> then forces an extra, short line: 6 columns in a
 * container that fits 4 gave rows of 4, 2, 4, 2. Whenever a run of N thumbnails no longer fits on one
 * line, the breaks are hidden and the thumbnails flow the way they do with no column count (4, 4, 4);
 * once the gallery is wide enough again the breaks come back.
 */
(function () {
	'use strict';

	var CONTAINER = '.ngg-galleryoverview';
	var ITEM_CLASS = 'ngg-gallery-thumbnail-box';
	var WRAPPED_CLASS = 'ngg-columns-wrapped';

	var pending = false;
	var observer = null;

	/**
	 * Whether any run of thumbnails between two column breaks spans more than one line.
	 *
	 * Layout offsets are compared rather than getBoundingClientRect() so a CSS transform (NextGEN
	 * Pro's "Animate images" option) cannot fake a line change. A thumbnail starts a new line when its
	 * top is at or below the bottom of the one before it; thumbnails on one line overlap vertically
	 * whatever their heights.
	 *
	 * @param {HTMLElement} container The gallery element.
	 * @return {boolean} True when the column breaks split a line the browser had already wrapped.
	 */
	function runsWrap(container) {
		var children = container.children;
		var previous = null;

		for (var i = 0; i < children.length; i++) {
			var child = children[i];

			if (child.tagName === 'BR') {
				previous = null;
				continue;
			}

			// Hidden thumbnails ("Add hidden images") take no room on any line.
			if (!child.classList.contains(ITEM_CLASS) || child.offsetParent === null) {
				continue;
			}

			if (previous && child.offsetTop >= previous.offsetTop + previous.offsetHeight - 1) {
				return true;
			}

			previous = child;
		}

		return false;
	}

	/**
	 * Shows the column breaks, measures, and hides them again when a run of thumbnails wrapped.
	 *
	 * Measuring and deciding happen in the same task, so nothing is painted in between.
	 *
	 * @param {HTMLElement} container The gallery element.
	 */
	function update(container) {
		if (!container.querySelector(':scope > br')) {
			return;
		}

		container.classList.remove(WRAPPED_CLASS);

		if (runsWrap(container)) {
			container.classList.add(WRAPPED_CLASS);
		}
	}

	function updateAll() {
		pending = false;
		var containers = document.querySelectorAll(CONTAINER);
		for (var i = 0; i < containers.length; i++) {
			watch(containers[i]);
			update(containers[i]);
		}
	}

	function schedule() {
		if (pending) {
			return;
		}
		pending = true;
		if (window.requestAnimationFrame) {
			window.requestAnimationFrame(updateAll);
		} else {
			window.setTimeout(updateAll, 16);
		}
	}

	/**
	 * Re-measures a gallery when its width changes or one of its images finishes loading.
	 *
	 * Only width changes count: hiding or showing the breaks changes the gallery's height, and
	 * reacting to that would measure again for nothing.
	 *
	 * @param {HTMLElement} container The gallery element.
	 */
	function watch(container) {
		if (container.nggColumnBreaksWatched) {
			return;
		}
		container.nggColumnBreaksWatched = true;
		container.nggColumnBreaksWidth = container.clientWidth;

		// "load" does not bubble; listening in the capture phase sees every image inside the gallery.
		container.addEventListener('load', schedule, true);

		if (observer) {
			observer.observe(container);
		}
	}

	if (window.ResizeObserver) {
		observer = new window.ResizeObserver(function (entries) {
			for (var i = 0; i < entries.length; i++) {
				var container = entries[i].target;
				if (container.clientWidth !== container.nggColumnBreaksWidth) {
					container.nggColumnBreaksWidth = container.clientWidth;
					schedule();
				}
			}
		});
	} else {
		window.addEventListener('resize', schedule);
	}

	window.addEventListener('load', schedule);

	// AJAX pagination swaps in a new gallery element.
	document.addEventListener('nextgen_page_refreshed', schedule);

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', updateAll);
	} else {
		updateAll();
	}
})();
