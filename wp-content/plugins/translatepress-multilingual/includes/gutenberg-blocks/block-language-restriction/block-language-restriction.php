<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function trp_render_blocks( $block_content, $block ) {
    $block_attrs = $block['attrs']['TrpContentRestriction'] ?? null;

    // Abort if the block does not have the content restriction settings attribute
    if ( !isset( $block_attrs ) || empty( $block_attrs['selected_languages'] ) )
        return $block_content;

    global $TRP_LANGUAGE;

    $selected_language_codes = trp_block_restriction_get_language_codes( $block_attrs['selected_languages'] );
    $restriction_type        = $block_attrs['restriction_type'] ?? 'exclude';

    $should_exclude_block = $restriction_type === 'include' && !in_array( $TRP_LANGUAGE, $selected_language_codes, true )
                            || $restriction_type === 'exclude' && in_array( $TRP_LANGUAGE, $selected_language_codes, true );

    if ( $should_exclude_block ) return '';

    return $block_content;
}
add_filter( 'render_block', 'trp_render_blocks', 10, 2 );

/**
 * Map every name a published language can be saved under in a block restriction to its language code.
 *
 * Block restrictions used to store language display names, which change when a language is renamed
 * through Custom languages or when switching between English and native names. Both the default names
 * (without Custom languages overrides) and the current ones are mapped, the current ones taking precedence.
 *
 * @return array name => language code
 */
function trp_block_restriction_get_language_name_map() {
    $trp             = TRP_Translate_Press::get_trp_instance();
    $languagesObject = $trp->get_component( 'languages' );
    $settings        = ( $trp->get_component( 'settings' ) )->get_settings();
    $published_codes = $settings['publish-languages'];

    $name_map = array();

    // Default names, as saved before the language was renamed through Custom languages
    $had_custom_languages_filter = remove_filter( 'trp_wp_languages', 'trpc_add_custom_language', 10 );
    $default_wp_languages        = $languagesObject->get_wp_languages();
    if ( $had_custom_languages_filter )
        add_filter( 'trp_wp_languages', 'trpc_add_custom_language', 10, 2 );

    foreach ( $published_codes as $code ) {
        foreach ( array( 'english_name', 'native_name' ) as $name_type ) {
            if ( empty( $default_wp_languages[ $code ][ $name_type ] ) )
                continue;

            $name = $default_wp_languages[ $code ][ $name_type ];

            $name_map[ $name ] = $code;
            // Names are displayed without the region when only one variant of the language is published
            $name_map[ $languagesObject->string_trim_after_character( $name, ' (' ) ] = $code;
        }
    }

    // Current names
    foreach ( array( 'english_name', 'native_name' ) as $name_type ) {
        foreach ( $languagesObject->get_language_names( $published_codes, $name_type ) as $code => $name ) {
            $name_map[ $name ] = $code;
        }
    }

    return $name_map;
}

/**
 * Convert the languages saved in a block restriction to published language codes.
 *
 * New restrictions are saved as language codes. Older ones were saved as language names, which are resolved here.
 *
 * @param array $selected_languages Language codes or names saved in the block attribute
 * @return array Language codes
 */
function trp_block_restriction_get_language_codes( $selected_languages ) {
    static $name_map = null;

    $trp             = TRP_Translate_Press::get_trp_instance();
    $settings        = ( $trp->get_component( 'settings' ) )->get_settings();
    $published_codes = $settings['publish-languages'];

    $language_codes = array();

    foreach ( (array) $selected_languages as $selected_language ) {
        if ( !is_string( $selected_language ) )
            continue;

        if ( in_array( $selected_language, $published_codes, true ) ) {
            $language_codes[] = $selected_language;
            continue;
        }

        if ( $name_map === null )
            $name_map = trp_block_restriction_get_language_name_map();

        if ( isset( $name_map[ $selected_language ] ) )
            $language_codes[] = $name_map[ $selected_language ];
    }

    return array_values( array_unique( $language_codes ) );
}


function trp_get_content_restriction_attribute() {
	return [
		'type'       => 'object',
		'properties' => [
			'restriction_type'   => [
				'type' => 'string',
			],
			'selected_languages' => [
				'type' => 'array',
			],
			'panel_open'         => [
				'type' => 'boolean',
			],
		],
		'default'    => [
			'restriction_type'   => 'exclude',
			'selected_languages' => [],
			'panel_open'         => true,
		],
	];
}


function trp_add_content_restriction_attribute_to_block_args( $args ) {
	if ( empty( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
		$args['attributes'] = [];
	}

	$args['attributes']['TrpContentRestriction'] = trp_get_content_restriction_attribute();

	return $args;
}
add_filter( 'register_block_type_args', 'trp_add_content_restriction_attribute_to_block_args' );


/**
 * Adds the `trpContentRestriction` attribute to all blocks
 */
add_action( 'wp_loaded', 'trp_add_custom_attributes_to_blocks', 199 );
function trp_add_custom_attributes_to_blocks() {
	$registered_blocks = WP_Block_Type_Registry::get_instance()->get_all_registered();

	foreach( $registered_blocks as $name => $block ) {
		$block->attributes['TrpContentRestriction'] = trp_get_content_restriction_attribute();
	}

}
