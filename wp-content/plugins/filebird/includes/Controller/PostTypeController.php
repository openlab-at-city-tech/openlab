<?php

namespace FileBird\Controller;

use FileBird\Classes\Helpers;
use FileBird\Controller\Import\PostType\ImportPostType;
use FileBird\Addons\PostType\Models\Main as MainModel;

class PostTypeController {
    private $model;

    public function __construct() {
        $this->model = new MainModel();
    }

    public function getFoldersToImport( \WP_REST_Request $request ) {
        $post_types = $request->get_param( 'post_types' );

        $folders = new ImportPostType( $post_types );

        return rest_ensure_response( $folders->get() );
    }

    public function importFolders( $folders, $posts, $post_type, $parent = 0 ) {
        foreach ( $folders as $folder ) {
            $folderId = $this->model->createFolder( $folder['name'], $post_type, $parent );
            $post_ids = isset( $posts[ $folder['term_id'] ] ) ? explode( ',', $posts[ $folder['term_id'] ]['post_ids'] ) : array();

            $this->model->assignFolder( $folderId, $post_type, $post_ids );

            if ( isset( $folder['children'] ) && ! empty( $folder['children'] ) ) {
                $this->importFolders( $folder['children'], $posts, $post_type, $folderId );
            }
        }
    }

    /** Post types FileBird can have folders for once they are turned on. Lite has posts and pages. */
    public static function supportedPostTypes() {
        return array( 'post', 'page' );
    }

    /** Post types only FileBird Pro has folders for: the ones with an admin screen besides media, posts and pages. */
    public static function proOnlyPostTypes() {
        $excluded = array( 'attachment', 'post', 'page', 'wp_navigation', 'wp_block', 'shop_order' );
        return array_values( array_diff( array_keys( get_post_types( array( 'show_ui' => true ) ) ), $excluded ) );
    }

    /** Post types FileBird can put folders on right now: turned on in the settings and registered. */
    public static function importablePostTypes() {
        return array_values(
            array_filter(
                Helpers::enabledPostTypes(),
                function( $post_type ) {
                    return taxonomy_exists( MainModel::getTaxonomyName( $post_type ) );
                }
            )
        );
    }

    /**
     * Import another plugin's folders for the given post types.
     *
     * @param string $plugin_key Same key as the plugin's media importer, e.g. premio.
     * @param array  $post_types Post types FileBird has folders on.
     * @return int Number of folders imported.
     */
    public function importFromPlugin( $plugin_key, array $post_types ) {
        if ( empty( $post_types ) ) {
            return 0;
        }

        $found = ( new ImportPostType( $post_types ) )->get();
        if ( empty( $found[ $plugin_key ] ) ) {
            return 0;
        }

        $imported = 0;
        // Same shape the scan returns to the browser and runImport() receives back.
        foreach ( json_decode( wp_json_encode( $found[ $plugin_key ]['post_types'] ), true ) as $post_type => $value ) {
            $this->importFolders( $value['folders'], $value['posts'] ?? array(), $post_type );
            $imported += (int) $value['count'];
        }
        return $imported;
    }

    public function runImport( \WP_REST_Request $request ) {
        $post_types = $request->get_param( 'post_types' );

        Helpers::backupFileBird( 'before_import', sanitize_text_field( (string) $request->get_param( 'name' ) ) );

        foreach ( $post_types as $post_type => $value ) {
            $this->importFolders( $value['folders'], $value['posts'] ?? array(), $post_type );
        }

        return rest_ensure_response( array( 'success' => true ) );
	}
}
