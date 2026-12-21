<?php
/**
 * Plugin Name: Divi Parser
 * Description: Parses Divi fields
 * Version: 1.0
 * Author: Andrey Islentiev
 * ModuleID: divi
 * ModuleCategory: parser
 * ModuleClassName: BLC_Divi_Parser
 * ModuleContext: on-demand
 * ModuleLazyInit: true
 * ModuleAlwaysActive: true
 * ModuleHidden: true
 */
class BLC_Divi_Parser extends blcParser {
	/**
	 * List of supported data formats.
	 *
	 * @var array
	 */
	public $supported_formats = array( 'html' );

	/**
	 * List of supported post containers.
	 *
	 * @var array
	 */
	public $supported_containers = array();

	const SUPPORTED_TAGS = array(
		'et_pb_button'     => 'button_url',
		'et_pb_image'      => 'url',
		'et_pb_post_title' => 'link_option_url',
	);

	const SHORTCODE_BRACKETS = array(
		'[' => '&#91;',
		']' => '&#93;',
	);

	/**
	 * Parse links in Divi shortcodes and Image blocks.
	 *
	 * @param string|array $content Divi value(s).
	 * @param string       $base_url Base URL used to resolve relative links.
	 * @param string       $default_link_text Default link text.
	 * @return blcLinkInstance[]
	 */
	public function parse( $content, $base_url = '', $default_link_text = '' ) {
		$instances = array();

		foreach ( (array) $content as $value ) {
			$attributes = array_merge( $this->find_link_attributes( $value ), $this->find_image_blocks( $value ) );
			foreach ( $attributes as $attribute ) {
				$url   = $this->decode_shortcode_brackets( trim( $attribute['url'] ) );
				$url   = $this->normalize_edited_url( $url );
				$parts = wp_parse_url( $url );
				if ( ! $parts ) {
					continue;
				}

				if ( ! isset( $parts['scheme'] ) ) {
					$url = $this->relative2absolute( $url, $base_url );
					if ( ! $url || strlen( $url ) < 6 ) {
						continue;
					}
				}

				$instance = new blcLinkInstance();
				$instance->set_parser( $this );
				$instance->raw_url   = $attribute['url'];
				$instance->link_text = $attribute['tag'];
				$instance->set_link( new blcLink( $url ) );
				$instances[] = $instance;
			}
		}

		return $instances;
	}

	/**
	 * Find the click URL and its position in each supported opening shortcode.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private function find_link_attributes( $content ) {
		$links = array();

		$tags = implode( '|', array_keys( self::SUPPORTED_TAGS ) );
		preg_match_all(
			'~(?<!\[)\[(' . $tags . ')(?=[\s/\]])((?:[^\[\]"\']++|"[^"]*"|\'[^\']*\')*)\]~i',
			$content,
			$shortcodes,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $shortcodes as $shortcode ) {
			$tag = strtolower( $shortcode[1][0] );

			list( $attributes, $offset ) = $shortcode[2];
			if ( '/' === substr( $attributes, -1 ) ) {
				$attributes = substr( $attributes, 0, -1 );
			}

			preg_match_all(
				'~(?:^|\s)(?:([\w-]+)\s*=\s*)?("[^"]*"|\'[^\']*\'|[^\s"\']+)(?=\s|$)~',
				$attributes,
				$matches,
				PREG_SET_ORDER | PREG_OFFSET_CAPTURE
			);

			$link = null;
			foreach ( $matches as $match ) {
				if ( strtolower( $match[1][0] ) !== self::SUPPORTED_TAGS[ $tag ] ) {
					continue;
				}

				list( $token, $token_offset ) = $match[2];

				$quote = $token[0];
				$url   = ( '"' === $quote || "'" === $quote ) ? substr( $token, 1, -1 ) : $token;
				// WordPress uses the last value when an attribute appears more than once.
				$link = array(
					'tag'    => $tag,
					'url'    => $url,
					'offset' => $offset + $token_offset,
					'length' => strlen( $token ),
					'quote'  => $quote,
				);
			}

			if ( null !== $link && '' !== trim( $link['url'] ) ) {
				$links[] = $link;
			}
		}

		return $links;
	}

	/**
	 * Locate Divi 5 Image attributes without reserializing the surrounding page.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private function find_image_blocks( $content ) {
		$links = array();
		if ( false === strpos( $content, 'wp:divi/image' ) ) {
			return $links;
		}

		preg_match_all(
			'~<!--\s+wp:divi/image\s+(\{(?:(?!-->).)*?\})\s*/?-->~s',
			$content,
			$blocks,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $blocks as $block ) {
			list( $json, $offset ) = $block[1];

			$attrs = json_decode( $json );
			$url   = $attrs->image->innerContent->desktop->value->linkUrl ?? null;
			if ( ! is_string( $url ) || '' === trim( $url ) || 0 === strpos( $url, '@ET-DC@' ) ) {
				continue;
			}
			if ( 'on' === ( $attrs->image->advanced->lightbox->desktop->value ?? null ) ) {
				continue;
			}

			$links[] = array(
				'tag'    => 'divi/image',
				'url'    => wp_specialchars_decode( $url, ENT_QUOTES ),
				'offset' => $offset,
				'length' => strlen( $json ),
				'attrs'  => $attrs,
			);
		}

		return $links;
	}

	/**
	 * Encode brackets in the URL data while preserving its authority.
	 *
	 * @param string $url Replacement URL.
	 * @return string
	 */
	public function normalize_edited_url( $url ) {
		$url              = str_replace( '"', '%22', $url );
		$authority_length = $this->get_url_authority_length( $url );

		return substr( $url, 0, $authority_length ) . strtr(
			substr( $url, $authority_length ),
			array(
				'[' => '%5B',
				']' => '%5D',
			)
		);
	}

	/**
	 * Get the length of the prefix through the authority, if present.
	 *
	 * @param string $url URL to inspect.
	 * @return int
	 */
	private function get_url_authority_length( $url ) {
		return preg_match( '~^(?:[a-z][a-z0-9+.-]*:)?//[^/?#]*~i', $url, $matches ) ? strlen( $matches[0] ) : 0;
	}

	/**
	 * Decode both spellings of bracket entities used by WordPress.
	 *
	 * @param string $url Shortcode attribute value.
	 * @return string
	 */
	private function decode_shortcode_brackets( $url ) {
		$padded_brackets = array(
			'&#091;' => '[',
			'&#093;' => ']',
		);

		return strtr( $url, array_flip( self::SHORTCODE_BRACKETS ) + $padded_brackets );
	}

	/**
	 * Change matching click URLs in Divi shortcodes and Image blocks.
	 *
	 * @param string $content     Post content.
	 * @param string $new_url     Replacement URL.
	 * @param string $old_url     Normalized URL to replace.
	 * @param string $old_raw_url URL as stored in the shortcode.
	 * @param string $new_text    Unused link text.
	 * @return array The updated content and the stored URL.
	 */
	public function edit( $content, $new_url, $old_url, $old_raw_url, $new_text = null ) {
		$new_url          = $this->normalize_edited_url( $new_url );
		$authority_length = $this->get_url_authority_length( $new_url );
		// Use HTML entities for authority brackets so WordPress can parse the shortcode
		// and browsers receive a literal IPv6 host.
		$stored_url = strtr( substr( $new_url, 0, $authority_length ), self::SHORTCODE_BRACKETS )
			. substr( $new_url, $authority_length );

		return array(
			'content' => $this->replace_urls( $content, $old_url, $old_raw_url, $stored_url ),
			'raw_url' => $stored_url,
		);
	}

	/**
	 * Remove matching click URLs from Divi shortcodes and Image blocks.
	 *
	 * @param string $content Post content.
	 * @param string $url     Normalized URL to remove.
	 * @param string $raw_url URL as stored in the shortcode.
	 * @return string
	 */
	public function unlink( $content, $url, $raw_url ) {
		return $this->replace_urls( $content, $url, $raw_url, '' );
	}

	/**
	 * Replace URL values from right to left so earlier offsets stay valid.
	 *
	 * @param string $content Post content.
	 * @param string $url     Normalized URL to replace.
	 * @param string $raw_url URL as stored in the shortcode.
	 * @param string $new_url Replacement URL.
	 * @return string
	 */
	private function replace_urls( $content, $url, $raw_url, $new_url ) {
		if ( empty( $content ) || empty( $url ) ) {
			return $content;
		}

		$raw_url = $this->decode_shortcode_brackets( (string) $raw_url );
		foreach ( array_reverse( $this->find_link_attributes( $content ) ) as $attribute ) {
			$attribute_url = $this->decode_shortcode_brackets( $attribute['url'] );
			if ( $attribute_url !== $raw_url && $attribute_url !== $url ) {
				continue;
			}

			$quote   = "'" === $attribute['quote'] && false === strpos( $new_url, "'" ) ? "'" : '"';
			$content = substr_replace(
				$content,
				$quote . $new_url . $quote,
				$attribute['offset'],
				$attribute['length']
			);
		}

		foreach ( array_reverse( $this->find_image_blocks( $content ) ) as $block ) {
			$destination = $this->decode_shortcode_brackets( $block['url'] );
			if ( $destination !== $raw_url && $destination !== $url ) {
				continue;
			}

			// JSON stores literal IPv6 brackets. Keep empty objects intact when encoding.
			$attrs = $block['attrs'];
			$attrs->image->innerContent->desktop->value->linkUrl = $this->decode_shortcode_brackets( $new_url );
			// Escape comment delimiters even on WordPress 5.2 without serialize_block_attributes().
			$json = wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT );
			if ( false !== $json ) {
				$json    = str_replace( '--', '\u002d\u002d', $json );
				$content = substr_replace( $content, $json, $block['offset'], $block['length'] );
			}
		}

		return $content;
	}
}
