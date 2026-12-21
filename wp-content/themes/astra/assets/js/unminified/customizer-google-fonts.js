/**
 * Customizer Google Fonts AJAX Loader
 *
 * @package Astra
 * @since 4.11.13
 */

(function ($) {
	'use strict';

	/**
	 * Re-initialize font weights for all typography controls
	 */
	function reinitializeFontWeights() {
		if (typeof wp === 'undefined' || typeof wp.customize === 'undefined' || typeof AstTypography === 'undefined') {
			return;
		}

		$('.customize-control-ast-font-family select').each(function () {
			var link = $(this).data('customize-setting-link');
			var weight = $(this).data('connected-control');

			if (weight && link && wp.customize(link)) {
				AstTypography._setFontWeightOptions.apply(wp.customize(link), [true]);
			}
		});
	}

	/**
	 * Warn when the font list never arrives: the dropdowns are built from it since the
	 * PHP payload only carries the default and system fonts, so Google fonts stay missing.
	 *
	 * @param {string} reason Short description of what failed.
	 */
	function warnFontsUnavailable( reason ) {
		if ( typeof console !== 'undefined' && console.warn ) {
			console.warn( 'Astra Customizer: Google font list could not be loaded (' + reason + '). Font dropdowns will show system fonts only until the Customizer is reloaded.' );
		}
	}

	/**
	 * Load Google Fonts via AJAX
	 */
	function loadGoogleFonts() {
		$.ajax({
			type: 'POST',
			url: ajaxurl,
			data: {
				action: 'astra_load_google_fonts',
				nonce: astraCustomizer.customizer_nonce
			},
			success: function (response) {
				if (response.success && response.data) {
					var fontData = response.data.data || response.data;

					AstFontFamilies.google = fontData.google || {};
					AstFontFamilies.custom = fontData.custom || AstFontFamilies.custom || {};
					AstFontFamilies.googleLoaded = true;

					// Update React component's font data
					if (typeof window.AstraBuilderCustomizerData !== 'undefined') {
						window.AstraBuilderCustomizerData.googleFonts = fontData.google || {};
					}

					$(document).trigger('astraGoogleFontsLoaded', [AstFontFamilies]);
					reinitializeFontWeights();
				} else {
					warnFontsUnavailable( 'unexpected response' );
				}
			},
			error: function () {
				// Fallback: try once more with $.post
				$.post(ajaxurl, {
					action: 'astra_load_google_fonts',
					nonce: astraCustomizer.customizer_nonce
				}, function (response) {
					if (response.success && response.data) {
						var fontData = response.data.data || response.data;

						AstFontFamilies.google = fontData.google || {};
						AstFontFamilies.custom = fontData.custom || AstFontFamilies.custom || {};
						AstFontFamilies.googleLoaded = true;

						// Update React component's font data
						if (typeof window.AstraBuilderCustomizerData !== 'undefined') {
							window.AstraBuilderCustomizerData.googleFonts = fontData.google || {};
						}

						$(document).trigger('astraGoogleFontsLoaded', [AstFontFamilies]);
						reinitializeFontWeights();
					} else {
						warnFontsUnavailable( 'unexpected response on retry' );
					}
				}).fail(function (xhr) {
					warnFontsUnavailable( 'request failed twice, status ' + ( xhr && xhr.status ? xhr.status : 'unknown' ) );
				});
			}
		});
	}

	// Initialize when customizer is ready
	wp.customize.bind('ready', function () {
		if (typeof AstFontFamilies !== 'undefined' && AstFontFamilies.googleLoaded === false) {
			setTimeout(loadGoogleFonts, 100);
		}
	});

})(jQuery);