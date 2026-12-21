// SECURITY (#1312): "Try to apply to all images" turns links NextGEN never rendered into
// lightbox triggers, visitor comment links included. Thickbox and Fancybox load a
// non-image href over ajax and insert the response as HTML, so a same-origin URL that
// echoes visitor text (e.g. /wp-json/wp/v2/comments/<id>) ran that text as script. Each
// link this filter adds is marked; the lightboxes open a marked link only when its URL
// path is an image file, and leave any other marked link to behave as a plain link.
var nextgen_lightbox_context_attr = 'data-ngg-lightbox-context';

// True when the URL's path (not its query string or fragment) ends in an image extension,
// so "comments/3?v=.jpg" is not an image.
function nextgen_lightbox_is_image_url(href) {
	try {
		var path = new URL(href, document.baseURI).pathname.toLowerCase();
		return /\.(jpe?g|png|gif|bmp|webp|tiff)$/.test(path);
	} catch (e) {
		return false;
	}
}

// True when the element was added by the context filter below.
function nextgen_lightbox_is_context_link(el) {
	return !!(el && el.getAttribute && el.getAttribute(nextgen_lightbox_context_attr));
}

function nextgen_lightbox_filter_selector($, selector) {
	if (nextgen_lightbox_settings && nextgen_lightbox_settings.context) {
		var context = nextgen_lightbox_settings.context;
		var base = selector;

		// SECURITY (#1246): WordPress renders text smilies (":)") and emoji as <img> inside
		// whatever link wraps them, so a visitor comment link would match "a > img" and
		// become a lightbox trigger for the commenter's URL. They are never gallery images.
		// SECURITY (#1312): nor are comment avatars, which an unclosed comment link can wrap.
		var notGalleryImage = '.wp-smiley, img.emoji, img.avatar';

		if (context == 'all_images') {
			selector = selector.add($('a > img').not(notGalleryImage).parent());
		} else if (context == 'all_images_direct') {
			selector = selector.add(
				$('a[href] > img')
					.not(notGalleryImage)
					.parent()
					.filter(function () {
						return nextgen_lightbox_is_image_url($(this).attr('href'));
					})
			);
		} else if (context == 'nextgen_and_wp_images') {
			selector = selector.add($('a > img[class*="wp-image-"]').not(notGalleryImage).parent());
		}

		selector = selector.not('.gallery_link');
		selector = selector.not('.use_imagebrowser_effect');

		selector.not(base).attr(nextgen_lightbox_context_attr, '1');
	}

	return selector;
}
