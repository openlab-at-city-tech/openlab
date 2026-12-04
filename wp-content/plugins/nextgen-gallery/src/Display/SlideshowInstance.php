<?php
/**
 * Per-request instance tokens for basic slideshow markup.
 *
 * @package NextGEN Gallery
 */

namespace Imagely\NGG\Display;

/**
 * Marks the slideshow markup NextGEN printed in this request, so ngg_basic_slideshow.js turns it into a
 * slider and nothing else (#1299).
 *
 * The script used to call .slick() on every `.ngg-galleryoverview.ngg-slideshow[data-gallery-id="<id>"]`
 * element in the document. The displayed gallery ID is printed in the page for every visitor, and post or
 * comment content keeps `class` and `data-*` attributes through wp_kses_post(), so injected markup became a
 * slider too. Each rendered slideshow now carries a random token that NextGEN also registers from a script
 * printed after the markup; the slideshow script skips any element whose token it does not know.
 *
 * The token is added after the rendering cache is read (Renderer::render()), to NextGEN's own rendered
 * HTML only, so cached markup stays token-free and every request gets new tokens.
 */
class SlideshowInstance {

	/**
	 * Attribute that carries the token.
	 *
	 * @var string
	 */
	const ATTR = 'data-ngg-instance';

	/**
	 * Name of the script global that holds the registered tokens.
	 *
	 * @var string
	 */
	const JS_GLOBAL = 'ngg_slideshow_instances';

	/**
	 * Opening tag of a basic slideshow container (templates/Slideshow/index.php, or a theme override of it).
	 *
	 * @var string
	 */
	const CONTAINER_PATTERN = '/<div\b(?=[^>]*\sclass=(["\'])(?:(?!\1)[^>])*(?<![\w-])ngg-slideshow(?![\w-]))(?![^>]*\sdata-ngg-instance=)/i';

	/**
	 * Returns a new random token.
	 *
	 * @return string
	 */
	public static function generate() {
		return 'n' . bin2hex( random_bytes( 8 ) );
	}

	/**
	 * Whether a value has the token format.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_token( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^n[0-9a-f]{16}$/', $value );
	}

	/**
	 * Adds a new token to every slideshow container in a rendered display, and appends the script that
	 * registers it. Markup without a slideshow container is returned unchanged.
	 *
	 * The script is printed next to the markup rather than through wp_add_inline_script(): a display can
	 * render after the footer scripts were printed, or in a page builder's AJAX preview, which inserts
	 * the markup with jQuery and so runs this script (see PreviewAssets).
	 *
	 * @param string $html Rendered display HTML.
	 * @return string
	 */
	public static function apply( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, 'ngg-slideshow' ) ) {
			return $html;
		}

		$token  = self::generate();
		$count  = 0;
		$tagged = preg_replace( self::CONTAINER_PATTERN, '<div ' . self::ATTR . '="' . $token . '"', $html, -1, $count );

		// preg_replace() returns null on a PCRE error (backtrack limit): keep the original markup
		// rather than printing nothing. That slideshow then stays a static list, as with no match.
		if ( ! is_string( $tagged ) || ! $count ) {
			return $html;
		}

		return $tagged . self::script_tag( self::script( [ $token ] ) );
	}

	/**
	 * Wraps a script in a tag through wp_get_inline_script_tag() where available, so a Content Security
	 * Policy plugin can add its nonce (wp_inline_script_attributes filter).
	 *
	 * @param string $js Script.
	 * @return string
	 */
	public static function script_tag( $js ) {
		return function_exists( 'wp_get_inline_script_tag' ) ? wp_get_inline_script_tag( $js ) : '<script>' . $js . '</script>';
	}

	/**
	 * Returns the script that adds tokens to the registered list.
	 *
	 * The list is only ever created here, as a real array: an element injected with
	 * id="ngg_slideshow_instances" can make the global an element, never an array.
	 *
	 * @param string[] $tokens Tokens.
	 * @return string
	 */
	public static function script( $tokens ) {
		$tokens = array_values( array_filter( (array) $tokens, [ __CLASS__, 'is_token' ] ) );

		return sprintf(
			'window.%1$s = Array.isArray( window.%1$s ) ? window.%1$s : []; window.%1$s.push.apply( window.%1$s, %2$s );',
			self::JS_GLOBAL,
			wp_json_encode( $tokens )
		);
	}
}
