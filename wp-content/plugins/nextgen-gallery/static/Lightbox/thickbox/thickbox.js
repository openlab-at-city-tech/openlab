/*
 * Thickbox 3.1 - One Box To Rule Them All.
 * By Cody Lindley (http://www.codylindley.com)
 * Copyright (c) 2007 cody lindley
 * Licensed under the MIT License: http://www.opensource.org/licenses/mit-license.php
 *
 * Modified 2021-07-14 by Benjamin Owens @ Imagely/LionSher to add WebP to the list of image formats.
 */

if (typeof tb_pathToImage != 'string') {
	var tb_pathToImage = thickboxL10n.loadingAnimation;
}

/*!!!!!!!!!!!!!!!!! edit below this line at your own risk !!!!!!!!!!!!!!!!!!!!!!!*/

//on page load call tb_init
jQuery(document).ready(function () {
	tb_init('a.thickbox, area.thickbox, input.thickbox'); //pass where to apply thickbox
	imgLoader = new Image(); // preload image
	imgLoader.src = tb_pathToImage;
});

/*
 * Add thickbox to href & area elements that have a class of .thickbox.
 * Remove the loading indicator when content in an iframe has loaded.
 */
function tb_init(domChunk) {
	jQuery('body')
		.on('click', domChunk, tb_click)
		.on('thickbox:iframe:loaded', function () {
			jQuery('#TB_window').removeClass('thickbox-loading');
		});
}

// SECURITY (#1312): a link the "apply to all images" context added is a lightbox trigger
// only for an image file. Any other URL (e.g. a same-origin REST URL that echoes visitor
// text) would take the ajax branch of tb_show(), which inserts the response as HTML.
// The extensions are the ones tb_show() itself opens as an image (its urlString below);
// any other URL, ".tiff" included, would go to its ajax branch. Both the parsed path and
// tb_show()'s own test (everything before "?", so "a.jpg#x" fails it) must say image.
function tbIsBlockedContextLink(el, url) {
	if (
		typeof nextgen_lightbox_is_context_link !== 'function' ||
		!nextgen_lightbox_is_context_link(el)
	) {
		return false;
	}
	var image = /\.(jpe?g|png|gif|bmp|webp)$/;
	try {
		var path = new URL(url, document.baseURI).pathname.toLowerCase();
		var beforeQuery = String(url).split('?')[0].toLowerCase();
		return !(image.test(path) && image.test(beforeQuery));
	} catch (e) {
		return true;
	}
}

function tb_click() {
	if (tbIsBlockedContextLink(this, this.href)) {
		// Let the browser follow it as a plain link.
		return true;
	}

	var t = this.title || this.name || null;
	var a = this.href || this.alt;
	var g = this.rel || false;

	// Sanitize the title to allow only safe HTML tags
	if (t) {
		t = sanitizeAllowedHTML(t);
	}

	// Sanitize the href or alt to allow only safe HTML tags
	if (a) {
		a = sanitizeAllowedHTML(a);
	}

	t = this.getAttribute('data-view-title')
		? sanitizeAllowedHTML(this.getAttribute('data-view-title'))
		: t;
	tb_show(t, a, g);
	this.blur();
	return false;
}

// SECURITY (#1089): a caption's own href/src must be parsed, not trusted. new URL()
// normalises tab/space/case, so "java\tscript:" and "JavaScript:" resolve to their real
// scheme; only http/https or mailto is admitted. An image (sameOrigin) must also be
// same-origin, so it cannot trigger a per-viewer off-origin request; a link may point
// anywhere over http/https, as caption links always could.
function tbIsSafeUrl(value, sameOrigin) {
	try {
		var u = new URL(value, document.baseURI);
		var scheme = u.protocol.toLowerCase();
		if (scheme === 'mailto:') {
			return true;
		}
		if (scheme === 'http:' || scheme === 'https:') {
			return !sameOrigin || u.origin === window.location.origin;
		}
		return false;
	} catch (e) {
		return false;
	}
}

// SECURITY (#1246): the ajax branch of tb_show() inserts the fetched response as HTML,
// so its inline handlers and scripts run in this page's origin. The "Try to apply to all
// images" context turns any a > img into a trigger, visitor comment links included, so
// only same-origin http/https URLs may be loaded that way.
function tbIsSameOriginHttpUrl(value) {
	try {
		var u = new URL(value, document.baseURI);
		var scheme = u.protocol.toLowerCase();
		return (scheme === 'http:' || scheme === 'https:') && u.origin === window.location.origin;
	} catch (e) {
		return false;
	}
}

// SECURITY (#1089): URLs are concatenated into single-quoted attributes below, and a
// link's .href keeps a literal "'" (URL serialisation does not percent-encode it), so
// "x.png?'onload='…" broke out of src='…'. Entity-encode before concatenating; the
// browser decodes it, so the URL that loads is unchanged. "&" is deliberately left
// alone: on first open tb_click() has already run the href through
// sanitizeAllowedHTML(), which serialises "&" as "&amp;", and encoding it again would
// load a literal "&amp;" in the query string.
function tbEscAttr(value) {
	return String(value == null ? '' : value)
		.replace(/'/g, '&#39;')
		.replace(/"/g, '&quot;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;');
}

function sanitizeAllowedHTML(value) {
	// Define allowed HTML tags and attributes similar to wp_kses
	const allowedTags = {
		a: ['href', 'title', 'target', 'rel'],
		b: [],
		i: [],
		u: [],
		em: [],
		strong: [],
		p: [],
		br: [],
		// SECURITY (#1089): no 'style' — an unfiltered style let a caption overlay the page.
		span: ['class', 'id'],
		img: ['src', 'alt', 'title'],
		h1: [],
		h2: [],
		h3: [],
		h4: [],
		h5: [],
		h6: [],
		ul: [],
		ol: [],
		li: [],
		blockquote: []
	};

	if (value == null || value === '') {
		return '';
	}

	// SECURITY (#1089): parse inertly. Assigning innerHTML on an element of the live
	// document starts image loads (and their onerror handlers) before anything is
	// removed; a DOMParser document runs no scripts or handlers and loads nothing.
	const doc = new DOMParser().parseFromString(String(value), 'text/html');

	// Recursively sanitize child nodes
	function sanitizeNode(node) {
		if (node.nodeType === Node.ELEMENT_NODE) {
			const tag = node.tagName.toLowerCase();
			if (!allowedTags[tag]) {
				node.remove();
				return;
			}

			// Remove disallowed attributes, and any href/src that is not a safe URL.
			[...node.attributes].forEach(attr => {
				if (!allowedTags[tag].includes(attr.name)) {
					node.removeAttribute(attr.name);
				} else if (
					(attr.name === 'href' || attr.name === 'src') &&
					!tbIsSafeUrl(attr.value, attr.name === 'src')
				) {
					node.removeAttribute(attr.name);
				}
			});
		} else if (node.nodeType === Node.TEXT_NODE) {
			// Allow text nodes
			return;
		} else {
			// Remove other node types
			node.remove();
			return;
		}

		// Recursively sanitize child nodes
		[...node.childNodes].forEach(sanitizeNode);
	}

	[...doc.body.childNodes].forEach(sanitizeNode);

	return doc.body.innerHTML;
}

function sanitizeToPlainText(value) {
	// Decode HTML entities and remove HTML tags. SECURITY (#1089): parse inertly, as
	// sanitizeAllowedHTML() does; a detached jQuery('<div>').html() still starts image loads
	// and fires their onerror handlers.
	const doc = new DOMParser().parseFromString(String(value == null ? '' : value), 'text/html');
	let plainText = doc.body.textContent;

	// Remove special characters, including quotes and backticks.
	plainText = plainText.replace(/['"`~!@#$%^&*()_+=\[\]{}|;:,.<>?/\\-]/g, '');

	// Trim any extra spaces.
	return plainText.trim();
}

function tb_show(caption, url, imageGroup) {
	//function called when the user clicks on a thickbox link

	var $closeBtn;

	try {
		if (typeof document.body.style.maxHeight === 'undefined') {
			//if IE 6
			jQuery('body', 'html').css({height: '100%', width: '100%'});
			jQuery('html').css('overflow', 'hidden');
			if (document.getElementById('TB_HideSelect') === null) {
				//iframe to hide select elements in ie6
				jQuery('body').append(
					"<iframe id='TB_HideSelect'>" +
						thickboxL10n.noiframes +
						"</iframe><div id='TB_overlay'></div><div id='TB_window' class='thickbox-loading'></div>"
				);
				jQuery('#TB_overlay').on('click', tb_remove);
			}
		} else {
			//all others
			if (document.getElementById('TB_overlay') === null) {
				jQuery('body').append(
					"<div id='TB_overlay'></div><div id='TB_window' class='thickbox-loading'></div>"
				);
				jQuery('#TB_overlay').on('click', tb_remove);
				jQuery('body').addClass('modal-open');
			}
		}

		if (tb_detectMacXFF()) {
			jQuery('#TB_overlay').addClass('TB_overlayMacFFBGHack'); //use png overlay so hide flash
		} else {
			jQuery('#TB_overlay').addClass('TB_overlayBG'); //use background and opacity
		}

		if (caption === null) {
			caption = '';
		}
		// SECURITY (#1089): sanitize here, not only in tb_click(). Next/Prev re-enter
		// tb_show() with the raw, entity-decoded title of the neighbouring link, which
		// reached the caption HTML below unfiltered.
		caption = sanitizeAllowedHTML(caption);
		jQuery('body').append(
			"<div id='TB_load'><img src='" + imgLoader.src + "' width='208' /></div>"
		); //add loader to the page
		jQuery('#TB_load').show(); //show loader

		var baseURL;
		if (url.indexOf('?') !== -1) {
			//ff there is a query string involved
			baseURL = url.substr(0, url.indexOf('?'));
		} else {
			baseURL = url;
		}

		var urlString = /\.jpg$|\.jpeg$|\.png$|\.gif$|\.bmp$|\.webp$/;
		var urlType = baseURL.toLowerCase().match(urlString);

		if (
			urlType == '.jpg' ||
			urlType == '.jpeg' ||
			urlType == '.png' ||
			urlType == '.gif' ||
			urlType == '.bmp' ||
			urlType == '.webp'
		) {
			//code to show images

			TB_PrevCaption = '';
			TB_PrevURL = '';
			TB_PrevHTML = '';
			TB_NextCaption = '';
			TB_NextURL = '';
			TB_NextHTML = '';
			TB_imageCount = '';
			TB_FoundURL = false;
			if (imageGroup) {
				// SECURITY (#1312): Next/Prev call tb_show() with the neighbour's href, so a
				// context-added non-image link in the same rel group would reach the ajax
				// branch without a click on it. Leave such links out of the group.
				TB_TempArray = jQuery('a[rel=' + imageGroup + ']')
					.get()
					.filter(function (el) {
						return !tbIsBlockedContextLink(el, el.href);
					});
				for (TB_Counter = 0; TB_Counter < TB_TempArray.length && TB_NextHTML === ''; TB_Counter++) {
					var urlTypeTemp = TB_TempArray[TB_Counter].href.toLowerCase().match(urlString);
					if (!(TB_TempArray[TB_Counter].href == url)) {
						if (TB_FoundURL) {
							TB_NextCaption = TB_TempArray[TB_Counter].title;
							TB_NextURL = TB_TempArray[TB_Counter].href;
							TB_NextHTML =
								"<span id='TB_next'>&nbsp;&nbsp;<a href='#'>" + thickboxL10n.next + '</a></span>';
						} else {
							TB_PrevCaption = TB_TempArray[TB_Counter].title;
							TB_PrevURL = TB_TempArray[TB_Counter].href;
							TB_PrevHTML =
								"<span id='TB_prev'>&nbsp;&nbsp;<a href='#'>" + thickboxL10n.prev + '</a></span>';
						}
					} else {
						TB_FoundURL = true;
						TB_imageCount =
							thickboxL10n.image +
							' ' +
							(TB_Counter + 1) +
							' ' +
							thickboxL10n.of +
							' ' +
							TB_TempArray.length;
					}
				}
			}

			imgPreloader = new Image();
			imgPreloader.onload = function () {
				imgPreloader.onload = null;

				// Resizing large images - original by Christian Montoya edited by me.
				var pagesize = tb_getPageSize();
				var x = pagesize[0] - 150;
				var y = pagesize[1] - 150;
				var imageWidth = imgPreloader.width;
				var imageHeight = imgPreloader.height;
				if (imageWidth > x) {
					imageHeight = imageHeight * (x / imageWidth);
					imageWidth = x;
					if (imageHeight > y) {
						imageWidth = imageWidth * (y / imageHeight);
						imageHeight = y;
					}
				} else if (imageHeight > y) {
					imageWidth = imageWidth * (y / imageHeight);
					imageHeight = y;
					if (imageWidth > x) {
						imageHeight = imageHeight * (x / imageWidth);
						imageWidth = x;
					}
				}
				// End Resizing

				TB_WIDTH = imageWidth + 30;
				TB_HEIGHT = imageHeight + 60;
				jQuery('#TB_window').append(
					"<a href='' id='TB_ImageOff'><span class='screen-reader-text'>" +
						thickboxL10n.close +
						"</span><img id='TB_Image' src='" +
						tbEscAttr(url) +
						"' width='" +
						imageWidth +
						"' height='" +
						imageHeight +
						"' alt='" +
						sanitizeToPlainText(caption) +
						"'/></a>" +
						"<div id='TB_caption'>" +
						caption +
						"<div id='TB_secondLine'>" +
						TB_imageCount +
						TB_PrevHTML +
						TB_NextHTML +
						"</div></div><div id='TB_closeWindow'><button type='button' id='TB_closeWindowButton'><span class='screen-reader-text'>" +
						thickboxL10n.close +
						"</span><span class='tb-close-icon'></span></button></div>"
				);

				jQuery('#TB_closeWindowButton').on('click', tb_remove);

				if (!(TB_PrevHTML === '')) {
					function goPrev() {
						if (jQuery(document).off('click', goPrev)) {
							jQuery(document).off('click', goPrev);
						}
						jQuery('#TB_window').remove();
						jQuery('body').append("<div id='TB_window'></div>");
						tb_show(TB_PrevCaption, TB_PrevURL, imageGroup);
						return false;
					}
					jQuery('#TB_prev').on('click', goPrev);
				}

				if (!(TB_NextHTML === '')) {
					function goNext() {
						jQuery('#TB_window').remove();
						jQuery('body').append("<div id='TB_window'></div>");
						tb_show(TB_NextCaption, TB_NextURL, imageGroup);
						return false;
					}
					jQuery('#TB_next').on('click', goNext);
				}

				jQuery(document).on('keydown.thickbox', function (e) {
					if (e.which == 27) {
						// close
						tb_remove();
					} else if (e.which == 190) {
						// display previous image
						if (!(TB_NextHTML == '')) {
							jQuery(document).off('thickbox');
							goNext();
						}
					} else if (e.which == 188) {
						// display next image
						if (!(TB_PrevHTML == '')) {
							jQuery(document).off('thickbox');
							goPrev();
						}
					}
					return false;
				});

				tb_position();
				jQuery('#TB_load').remove();
				jQuery('#TB_ImageOff').on('click', tb_remove);
				jQuery('#TB_window').css({visibility: 'visible'}); //for safari using css instead of show
			};

			imgPreloader.src = url;
		} else {
			//code to show html

			var queryString = url.replace(/^[^\?]+\??/, '');
			var params = tb_parseQuery(queryString);

			TB_WIDTH = params['width'] * 1 + 30 || 630; //defaults to 630 if no parameters were added to URL
			TB_HEIGHT = params['height'] * 1 + 40 || 440; //defaults to 440 if no parameters were added to URL
			ajaxContentW = TB_WIDTH - 30;
			ajaxContentH = TB_HEIGHT - 45;

			if (url.indexOf('TB_iframe') != -1) {
				// either iframe or ajax window
				urlNoQuery = url.split('TB_');
				// SECURITY (#1246): the iframe src had no scheme check, so a
				// "javascript:…?TB_iframe=true" link ran in this page. Only http/https.
				if (!tbIsSafeUrl(urlNoQuery[0], false) || /^mailto:/i.test(urlNoQuery[0])) {
					tb_remove();
					return false;
				}
				jQuery('#TB_iframeContent').remove();
				if (params['modal'] != 'true') {
					//iframe no modal
					jQuery('#TB_window').append(
						"<div id='TB_title'><div id='TB_ajaxWindowTitle'>" +
							caption +
							"</div><div id='TB_closeAjaxWindow'><button type='button' id='TB_closeWindowButton'><span class='screen-reader-text'>" +
							thickboxL10n.close +
							"</span><span class='tb-close-icon'></span></button></div></div><iframe frameborder='0' hspace='0' allowtransparency='true' src='" +
							tbEscAttr(urlNoQuery[0]) +
							"' id='TB_iframeContent' name='TB_iframeContent" +
							Math.round(Math.random() * 1000) +
							"' onload='tb_showIframe()' style='width:" +
							(ajaxContentW + 29) +
							'px;height:' +
							(ajaxContentH + 17) +
							"px;' >" +
							thickboxL10n.noiframes +
							'</iframe>'
					);
				} else {
					//iframe modal
					jQuery('#TB_overlay').off();
					jQuery('#TB_window').append(
						"<iframe frameborder='0' hspace='0' allowtransparency='true' src='" +
							tbEscAttr(urlNoQuery[0]) +
							"' id='TB_iframeContent' name='TB_iframeContent" +
							Math.round(Math.random() * 1000) +
							"' onload='tb_showIframe()' style='width:" +
							(ajaxContentW + 29) +
							'px;height:' +
							(ajaxContentH + 17) +
							"px;'>" +
							thickboxL10n.noiframes +
							'</iframe>'
					);
				}
			} else {
				// not an iframe, ajax
				if (jQuery('#TB_window').css('visibility') != 'visible') {
					if (params['modal'] != 'true') {
						//ajax no modal
						jQuery('#TB_window').append(
							"<div id='TB_title'><div id='TB_ajaxWindowTitle'>" +
								caption +
								"</div><div id='TB_closeAjaxWindow'><button type='button' id='TB_closeWindowButton'><span class='screen-reader-text'>" +
								thickboxL10n.close +
								"</span><span class='tb-close-icon'></span></button></div></div><div id='TB_ajaxContent' style='width:" +
								ajaxContentW +
								'px;height:' +
								ajaxContentH +
								"px'></div>"
						);
					} else {
						//ajax modal
						jQuery('#TB_overlay').off();
						jQuery('#TB_window').append(
							"<div id='TB_ajaxContent' class='TB_modal' style='width:" +
								ajaxContentW +
								'px;height:' +
								ajaxContentH +
								"px;'></div>"
						);
					}
				} else {
					//this means the window is already up, we are just loading new content via ajax
					jQuery('#TB_ajaxContent')[0].style.width = ajaxContentW + 'px';
					jQuery('#TB_ajaxContent')[0].style.height = ajaxContentH + 'px';
					jQuery('#TB_ajaxContent')[0].scrollTop = 0;
					jQuery('#TB_ajaxWindowTitle').html(caption);
				}
			}

			jQuery('#TB_closeWindowButton').on('click', tb_remove);

			if (url.indexOf('TB_inline') != -1) {
				jQuery('#TB_ajaxContent').append(jQuery('#' + params['inlineId']).children());
				jQuery('#TB_window').on('tb_unload', function () {
					jQuery('#' + params['inlineId']).append(jQuery('#TB_ajaxContent').children()); // move elements back when you're finished
				});
				tb_position();
				jQuery('#TB_load').remove();
				jQuery('#TB_window').css({visibility: 'visible'});
			} else if (url.indexOf('TB_iframe') != -1) {
				tb_position();
				jQuery('#TB_load').remove();
				jQuery('#TB_window').css({visibility: 'visible'});
			} else if (!tbIsSameOriginHttpUrl(url)) {
				// SECURITY (#1246): never inject another origin's HTML. Close the window and
				// let the link behave as a plain link (http/https/mailto only).
				// tb_click() ran the href through sanitizeAllowedHTML(), which serialises "&" as
				// "&amp;"; decode it inertly (DOMParser runs no script) before navigating, or
				// "?a=1&b=2" would open as "?a=1&amp;b=2".
				tb_remove();
				var parsed = new DOMParser().parseFromString(url, 'text/html');
				var plainUrl = parsed.documentElement.textContent;
				if (tbIsSafeUrl(plainUrl, false)) {
					window.location.assign(plainUrl);
				}
				return false;
			} else {
				var load_url = url;
				load_url += -1 === url.indexOf('?') ? '?' : '&';
				jQuery('#TB_ajaxContent').load((load_url += 'random=' + new Date().getTime()), function () {
					//to do a post change this load method
					tb_position();
					jQuery('#TB_load').remove();
					tb_init('#TB_ajaxContent a.thickbox');
					jQuery('#TB_window').css({visibility: 'visible'});
				});
			}
		}

		if (!params['modal']) {
			jQuery(document).on('keydown.thickbox', function (e) {
				if (e.which == 27) {
					// close
					tb_remove();
					return false;
				}
			});
		}

		$closeBtn = jQuery('#TB_closeWindowButton');
		/*
		 * If the native Close button icon is visible, move focus on the button
		 * (e.g. in the Network Admin Themes screen).
		 * In other admin screens is hidden and replaced by a different icon.
		 */
		if ($closeBtn.find('.tb-close-icon').is(':visible')) {
			$closeBtn.trigger('focus');
		}
	} catch (e) {
		//nothing here
	}
}

//helper functions below
function tb_showIframe() {
	jQuery('#TB_load').remove();
	jQuery('#TB_window').css({visibility: 'visible'}).trigger('thickbox:iframe:loaded');
}

function tb_remove() {
	jQuery('#TB_imageOff').off('click');
	jQuery('#TB_closeWindowButton').off('click');
	jQuery('#TB_window').fadeOut('fast', function () {
		jQuery('#TB_window, #TB_overlay, #TB_HideSelect').trigger('tb_unload').off().remove();
		jQuery('body').trigger('thickbox:removed');
	});
	jQuery('body').removeClass('modal-open');
	jQuery('#TB_load').remove();
	if (typeof document.body.style.maxHeight == 'undefined') {
		//if IE 6
		jQuery('body', 'html').css({height: 'auto', width: 'auto'});
		jQuery('html').css('overflow', '');
	}
	jQuery(document).off('.thickbox');
	return false;
}

function tb_position() {
	var isIE6 = typeof document.body.style.maxHeight === 'undefined';
	jQuery('#TB_window').css({
		marginLeft: '-' + parseInt(TB_WIDTH / 2, 10) + 'px',
		width: TB_WIDTH + 'px'
	});
	if (!isIE6) {
		// take away IE6
		jQuery('#TB_window').css({marginTop: '-' + parseInt(TB_HEIGHT / 2, 10) + 'px'});
	}
}

function tb_parseQuery(query) {
	var Params = {};
	if (!query) {
		return Params;
	} // return empty object
	var Pairs = query.split(/[;&]/);
	for (var i = 0; i < Pairs.length; i++) {
		var KeyVal = Pairs[i].split('=');
		if (!KeyVal || KeyVal.length != 2) {
			continue;
		}
		var key = unescape(KeyVal[0]);
		var val = unescape(KeyVal[1]);
		val = val.replace(/\+/g, ' ');
		Params[key] = val;
	}
	return Params;
}

function tb_getPageSize() {
	var de = document.documentElement;
	var w =
		window.innerWidth || self.innerWidth || (de && de.clientWidth) || document.body.clientWidth;
	var h =
		window.innerHeight || self.innerHeight || (de && de.clientHeight) || document.body.clientHeight;
	arrayPageSize = [w, h];
	return arrayPageSize;
}

function tb_detectMacXFF() {
	var userAgent = navigator.userAgent.toLowerCase();
	if (userAgent.indexOf('mac') != -1 && userAgent.indexOf('firefox') != -1) {
		return true;
	}
}
