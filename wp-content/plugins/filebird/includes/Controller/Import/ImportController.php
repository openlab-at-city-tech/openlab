<?php

namespace FileBird\Controller\Import;

use FileBird\Admin\Settings;
use FileBird\Classes\Helpers;
use FileBird\Controller\Import\Methods\ImportMethod;
use FileBird\Controller\Import\PostType\ImportPostType;
use FileBird\Controller\PostTypeController;

defined( 'ABSPATH' ) || exit;

class ImportController {
    const IMPORT_ENDPOINT = 'import';
    const POST_TYPE_DONE_OPTION = 'njt_fb_pt_updated_from_';

    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

        $this->add(
            'happyfiles',
            array(
				'name'     => 'HappyFiles',
				'author'   => 'Codeer',
				'taxonomy' => 'happyfiles_category',
			)
        );
        $this->add(
            'enhanced',
            array(
				'name'     => 'Enhanced Media Library',
				'author'   => 'wpUXsolutions',
				'taxonomy' => 'media_category',
			)
        );
        $this->add(
            'wpmf',
            array(
				'name'     => 'WP Media folder',
				'author'   => 'Joomunited',
				'taxonomy' => 'wpmf-category',
			)
        );
        $this->add(
            'premio',
            array(
				'name'     => 'Folders',
				'author'   => 'Premio',
				'taxonomy' => 'media_folder',
			)
        );
        $this->add(
            'wf',
            array(
				'name'     => 'Wicked Folders',
				'author'   => 'Wicked Plugins',
				'taxonomy' => 'wf_attachment_folders',
			)
        );
        $this->add(
            'feml',
            array(
				'name'     => 'WP Media Folders',
				'author'   => 'Damien Barrère',
				'taxonomy' => 'feml-folder',
			)
        );
        $this->add(
            'wpmlf',
            array(
                'name'   => 'WordPress Media Library Folders',
                'author' => 'Max Foundry',
            )
        );
        $this->add(
            'mla',
            array(
                'name'     => 'Media Library Assistant',
                'author'   => 'David Lingren',
                'taxonomy' => 'attachment_category',
            )
        );

        $this->add(
            'realmedia',
            array(
				'name'   => 'WP Real Media Library',
				'author' => 'devowl.io GmbH',
			)
        );

        $this->add(
            'mediamatic',
            array(
                'name'     => 'Mediamatic',
                'author'   => 'Plugincraft',
                'taxonomy' => 'mediamatic_wpfolder',
            )
        );
    }

    public function add( $prefix, $attributes ) {
        new DataImport( $prefix, $attributes );
    }

    public function get_all() {
        return DataImport::get();
    }

    public static function sources() {
        $sources = apply_filters( 'filebird_import_sources', DataImport::get() );
        return is_array( $sources ) ? $sources : array();
    }

    public static function get_all_plugins_import() {
        $data_import         = self::sources();
        $total_folder_import = 0;
        $importable          = PostTypeController::importablePostTypes();
        $turned_off          = array_diff( PostTypeController::supportedPostTypes(), $importable );
		foreach ( $data_import as $prefix => $data ) {
			$data_import[ $prefix ]->counter     = self::get_counters( $prefix );
            $data_import[ $prefix ]->completed   = get_option( 'njt_fb_updated_from_' . $data->prefix ) === '1';
            $data_import[ $prefix ]->noThanks    = get_option( "njt_fb_{$data->prefix}_no_thanks" ) === '1';

            $data_import[ $prefix ]->post_type_counter   = self::count_post_type_folders( $prefix, self::pending_post_types( $prefix, $importable ) );
            $data_import[ $prefix ]->post_type_completed = 0 === $data_import[ $prefix ]->post_type_counter;

            if ( $data_import[ $prefix ]->post_type_counter > 0 ) {
                $data_import[ $prefix ]->description = sprintf(
                    /* translators: 1: e.g. "(2) media folders", 2: e.g. "(4) post type folders", 3: plugin name, 4: FileBird */
                    esc_html__( 'We found you have %1$s and %2$s you created from %3$s plugin. Would you like to import them to %4$s?', 'filebird' ),
                    sprintf(
                        /* translators: %s: number of folders */
                        esc_html( _n( '%s media folder', '%s media folders', $data_import[ $prefix ]->counter, 'filebird' ) ),
                        self::count_html( $data_import[ $prefix ]->counter )
                    ),
                    sprintf(
                        /* translators: %s: number of folders */
                        esc_html( _n( '%s post type folder', '%s post type folders', $data_import[ $prefix ]->post_type_counter, 'filebird' ) ),
                        self::count_html( $data_import[ $prefix ]->post_type_counter )
                    ),
                    '<strong>' . esc_html( $data->name ) . '</strong>',
                    '<strong>FileBird</strong>'
                );
            } else {
                $data_import[ $prefix ]->description = sprintf( esc_html__( 'We found you have %1$s categories you created from %2$s plugin. Would you like to import it to %3$s?', 'filebird' ), '<strong>(' . esc_html( $data_import[ $prefix ]->counter ) . ')</strong>', '<strong>' . esc_html( $data->name ) . '</strong>', '<strong>FileBird</strong>' );
            }

            // Folders FileBird can't take yet, because its folders aren't turned on for that post type.
            $turned_off_labels = array();
            $turned_off_count  = 0;
            foreach ( $turned_off as $post_type ) {
                $count = self::count_post_type_folders( $prefix, array( $post_type ) );
                if ( $count > 0 && post_type_exists( $post_type ) ) {
                    $turned_off_labels[] = get_post_type_object( $post_type )->labels->name;
                    $turned_off_count   += $count;
                }
            }
            if ( $turned_off_count > 0 ) {
                $data_import[ $prefix ]->description .= ' ' . sprintf(
                    /* translators: 1: number of folders, 2: post type names such as "Posts and Pages", 3: link to the settings */
                    _n(
                        'It also has %1$s folder for %2$s. To import it, turn on folders for %2$s in %3$s first.',
                        'It also has %1$s folders for %2$s. To import them, turn on folders for %2$s in %3$s first.',
                        $turned_off_count,
                        'filebird'
                    ),
                    self::count_html( $turned_off_count ),
                    esc_html( wp_sprintf( '%l', $turned_off_labels ) ),
                    '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::SETTING_PAGE_SLUG . '#/settings' ) ) . '">' . esc_html__( 'Settings', 'filebird' ) . '</a>'
                );
            }

            // Folders for custom post types, which Lite has no folders for.
            $pro_labels = array();
            $pro_count  = 0;
            foreach ( PostTypeController::proOnlyPostTypes() as $post_type ) {
                $count = self::count_post_type_folders( $prefix, array( $post_type ) );
                if ( $count > 0 ) {
                    $pro_labels[] = get_post_type_object( $post_type )->labels->name;
                    $pro_count   += $count;
                }
            }
            if ( $pro_count > 0 ) {
                $data_import[ $prefix ]->description .= ' ' . sprintf(
                    /* translators: 1: number of folders, 2: post type names such as "Products and Projects", 3: link to FileBird Pro */
                    _n(
                        'It also has %1$s folder for %2$s, which %3$s can import.',
                        'It also has %1$s folders for %2$s, which %3$s can import.',
                        $pro_count,
                        'filebird'
                    ),
                    self::count_html( $pro_count ),
                    esc_html( wp_sprintf( '%l', $pro_labels ) ),
                    '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::SETTING_PAGE_SLUG . '#/go-pro' ) ) . '">' . esc_html__( 'FileBird Pro', 'filebird' ) . '</a>'
                );
            }

            $total_folder_import += $data_import[ $prefix ]->counter;
		}
        return (object) array(
			'plugins'             => array_filter(
                $data_import,
                function( $data ) {
                    return $data->counter !== 0 || $data->post_type_counter !== 0;
				}
            ),
			'total_folder_import' => $total_folder_import,
		);
    }

    /** A folder count the way the Import card shows it, e.g. <strong>(2)</strong>. */
    private static function count_html( $count ) {
        return '<strong>(' . esc_html( $count ) . ')</strong>';
    }

    /** Turned-on post types whose folders from this plugin haven't been imported yet. */
    private static function pending_post_types( $prefix, array $importable ) {
        return array_values( array_diff( $importable, (array) get_option( self::POST_TYPE_DONE_OPTION . $prefix, array() ) ) );
    }

    private static function count_post_type_folders( $prefix, array $post_types ) {
        if ( empty( $post_types ) ) {
            return 0;
        }
        $importer = ( new ImportPostType( $post_types ) )->importer( $prefix );
        return $importer ? $importer->count_folders() : 0;
    }

    public static function get_notice_import( $screen ) {
        if ( $screen !== 'upload.php' && $screen !== Settings::getInstance()->getSettingHookSuffix() ) {
            return (object) array( 'plugins' => new \stdClass() );
        }

        return self::get_all_plugins_import();
    }

    public function register_rest_routes() {
        register_rest_route(
			NJFB_REST_URL,
			self::IMPORT_ENDPOINT . '/get-folders/(?P<prefix>[a-zA-Z]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_folders' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

        register_rest_route(
			NJFB_REST_URL,
			self::IMPORT_ENDPOINT . '/get-attachments/(?P<prefix>[a-zA-Z]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_attachments' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

        register_rest_route(
            NJFB_REST_URL,
            'get-backup-files',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_backup_files' ),
                'permission_callback' => array( $this, 'backup_permission_callback' ),
            )
        );

        register_rest_route(
            NJFB_REST_URL,
            'download-backup',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'download_backup' ),
                'permission_callback' => array( $this, 'backup_permission_callback' ),
            )
        );

        register_rest_route(
            NJFB_REST_URL,
            'backup-now',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'backup_now' ),
                'permission_callback' => array( $this, 'backup_permission_callback' ),
            )
        );

        register_rest_route(
			NJFB_REST_URL,
			self::IMPORT_ENDPOINT . '/run/(?P<prefix>[a-zA-Z]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'run_import' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
    }

    public function permission_callback() {
		return current_user_can( 'upload_files' );
    }

    /**
     * A backup holds the whole folder structure and is only reachable from the
     * settings page, so keep it to the same capability that page requires.
     */
    public function backup_permission_callback() {
        return current_user_can( 'manage_options' );
    }

    public static function get_counters( $prefix ) {
        $import_method = ImportFactory::getImportMethod( $prefix );
        $data          = DataImport::get( $prefix );

        return $import_method->get_counters( $data );
    }

    public function get_folders( $request ) {
		$prefix = sanitize_key( $request->get_param( 'prefix' ) );

        $import_method = ImportFactory::getImportMethod( $prefix );
        $data          = DataImport::get( $prefix );

        return $import_method->get_folders( $data );
    }

    public function get_attachments( $request ) {
        $prefix = sanitize_key( $request->get_param( 'prefix' ) );

        $import_method = ImportFactory::getImportMethod( $prefix );
        $data          = DataImport::get( $prefix );

        return $import_method->get_attachments( $data );
    }

    public function get_backup_files( $request ) {
        global $wpdb;
        $backup_files = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC", Helpers::backupOptionLike() ) );

        $meta    = Helpers::getBackupsMeta();
        $changed = false;

        $formatted_backup_files = array();
        foreach ( $backup_files as $option_name ) {
            $id = substr( $option_name, strlen( 'filebird_backup_' ) );

            // Backups made before FileBird stored meta: count them once and remember it.
            if ( ! isset( $meta[ $id ] ) ) {
                $meta[ $id ] = array_merge(
                    array(
                        'type' => '',
                        'note' => '',
                    ),
                    Helpers::countBackupRows( get_option( $option_name, array() ) )
                );
                $changed     = true;
            }

            $formatted_backup_files[] = array_merge(
                $meta[ $id ],
                array(
                    'id'   => $id,
                    'name' => Helpers::backupName( $id ),
                )
            );
        }

        if ( $changed ) {
            update_option( Helpers::BACKUP_META_OPTION, $meta, false );
        }

        wp_send_json_success( array( 'backup_files' => $formatted_backup_files ) );
    }

    public function download_backup( $request ) {
        $id      = sanitize_key( $request->get_param( 'id' ) );
        $folders = get_option( 'filebird_backup_' . $id, array() );

        if ( is_array( $folders ) && empty( $folders ) ) {
            wp_send_json_error( array( 'message' => esc_html__( 'There are no folders in this backup file.', 'filebird' ) ) );
        }
        if ( ! $folders ) {
            wp_send_json_error( array( 'message' => esc_html__( 'Backup file not found', 'filebird' ) ) );
        }

        wp_send_json_success(
            array(
                'filename' => 'filebird_' . $id . '.csv',
                'folders'  => $folders,
            )
        );
    }

    public function backup_now( $request ) {
        wp_send_json_success( array( Helpers::backupFileBird( 'manual' ) ) );
    }

    public function run_import( $request ) {
        $prefix = sanitize_key( $request->get_param( 'prefix' ) );

        if ( ! array_key_exists( $prefix, self::sources() ) ) {
            return new \WP_Error( 'filebird_import_unknown_source', __( 'This plugin is not available to import from.', 'filebird' ), array( 'status' => 404 ) );
        }

        $import_method = ImportFactory::getImportMethod( $prefix );
        $data          = DataImport::get( $prefix );

        Helpers::backupFileBird( 'before_import', $data->name );

        $messages = array();

        // Importing the media folders again would pull files back out of wherever they were
        // moved since, so once done they are left alone and only post type folders go in.
        if ( get_option( 'njt_fb_updated_from_' . $prefix ) === '1' ) {
            delete_option( ImportMethod::TMP_OPTION_FOLDER . $prefix );
            delete_option( ImportMethod::TMP_OPTION_ATTACHMENT . $prefix );
        } else {
            $messages[] = $import_method->run( $data )->get_data()['mess'];
        }

        $pending           = self::pending_post_types( $prefix, PostTypeController::importablePostTypes() );
        $post_type_folders = ( new PostTypeController() )->importFromPlugin( $prefix, $pending );
        update_option( self::POST_TYPE_DONE_OPTION . $prefix, array_values( array_unique( array_merge( (array) get_option( self::POST_TYPE_DONE_OPTION . $prefix, array() ), $pending ) ) ), false );
        if ( $post_type_folders > 0 ) {
            /* translators: %d: number of folders */
            $messages[] = sprintf( __( 'Imported %d post type folders.', 'filebird' ), $post_type_folders );
        }

        return new \WP_REST_Response( array( 'mess' => implode( ' ', $messages ) ) );
    }
}