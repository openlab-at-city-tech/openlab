<?php

/**
 * Preserve the provenance of button handlers before dynamic blocks render.
 */
class Shortcodes_Ultimate_Button_Context {

	private static $handlers = array();

	/**
	 * Replace trusted post handlers with opaque, request-local references.
	 * Checking the_content during shortcode expansion is too late: its output
	 * already includes comments and other content not written by the author.
	 */
	public static function prepare( $content ) {

		$post = get_post();

		if (
			! $post instanceof WP_Post ||
			$content !== $post->post_content ||
			! su_is_unsafe_features_enabled()
		) {
			return $content;
		}

		$tag = su_get_shortcode_prefix() . 'button';

		return preg_replace_callback(
			'/' . get_shortcode_regex( array( $tag ) ) . '/s',
			function ( $match ) use ( $post ) {
				if ( '[' === $match[1] && ']' === $match[6] ) {
					return $match[0];
				}

				$atts = shortcode_parse_atts( $match[3] );

				if ( empty( $atts['onclick'] ) ) {
					return $match[0];
				}

				$token = bin2hex( random_bytes( 16 ) );
				self::$handlers[ $token ] = array( $post->post_author, $atts['onclick'] );

				$attributes = preg_replace_callback(
					get_shortcode_atts_regex(),
					function ( $attribute ) use ( $token ) {
						$parsed = shortcode_parse_atts( $attribute[0] );

						return isset( $parsed['onclick'] )
							? 'onclick=' . $token . ' '
							: $attribute[0];
					},
					$match[3]
				);

				return substr_replace( $match[0], $attributes, 1 + strlen( $match[1] . $match[2] ), strlen( $match[3] ) );
			},
			$content
		);

	}

	/**
	 * Raw JavaScript from comments, widgets or direct shortcode calls is denied.
	 */
	public static function resolve( $token ) {

		if ( ! isset( self::$handlers[ $token ] ) || 'on' !== get_option( 'su_option_unsafe_features' ) ) {
			return '';
		}

		$handler = self::$handlers[ $token ];

		return user_can( $handler[0], 'unfiltered_html' ) ? $handler[1] : '';

	}

}
