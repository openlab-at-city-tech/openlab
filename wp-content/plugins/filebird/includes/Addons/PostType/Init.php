<?php
namespace FileBird\Addons\PostType;

use FileBird\Addons\PostType\Routes as PostTypeRoutes;
use FileBird\Addons\PostType\Classes\MetaBox;
use FileBird\Addons\PostType\Models\Main as MainModel;
use FileBird\Model\Folder as FolderModel;
use FileBird\Addons\PostType\Models\PostTypeSettingModel;
use FileBird\Classes\Helpers;
use FileBird\I18n;
use FileBird\Utils\Singleton;

class Init {
    use Singleton;

    public $enabled_posttype = array( 'post', 'page' );
    private $user_id         = null;
    private $config          = null;
    // The folder clause FileBird added to the main query, kept so the late cleanup can tell it apart from other plugins' clauses.
    private $folder_clause   = null;
    private $folder_taxonomy = null;

    const PREFIX = 'fbv_pt_tax_';

    public function __construct() {
        $enabled_posttype       = get_option( 'fbv_enabled_posttype', '' );
        $this->enabled_posttype = empty( $enabled_posttype ) ? array() : explode( ',', $enabled_posttype );
        $this->enabled_posttype = array_intersect( $this->enabled_posttype, array( 'post', 'page' ) );
        $this->do_hooks();

        new PostTypeRoutes();
        new MetaBox();
    }

    public function isPostTypeAvailable( $post_type ) {
        return in_array( $post_type, $this->enabled_posttype );
    }

    public function do_hooks() {
        add_action( 'init', array( $this, 'register_taxonomies' ) );
        add_action( 'restrict_manage_posts', array( $this, 'restrict_manage_posts' ), 10, 2 );
        add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ) );
        add_action( 'pre_get_posts', array( $this, 'cleanup_folder_tax_query' ), 9999 );
        add_action( 'load-edit.php', array( $this, 'scope_view_counts' ) );

        add_filter( 'admin_init', array( $this, 'admin_init' ) );
        add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
        // Make post_modified sortable
		foreach ( $this->enabled_posttype as $post_type ) {
            add_filter( 'manage_edit-' . $post_type . '_sortable_columns', array( $this, 'register_post_modified_sortable' ) );
            add_filter( 'manage_' . $post_type . '_posts_columns', array( $this, 'manager_accounts_columns' ), 10, 1 );
            add_action( 'manage_' . $post_type . '_posts_custom_column', array( $this, 'manager_accounts_show_columns' ), 10, 2 );
            add_action( 'save_post_' . $post_type, array( $this, 'auto_assign_folder' ), 10, 2 );
        }
    }

    public function auto_assign_folder( $post_id, $post ) {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        $post_type = $post->post_type;
        if ( ! $this->isPostTypeAvailable( $post_type ) ) {
            return;
        }

        if ( ! $this->isRefererFromFolderTree( $post_type ) ) {
            return;
        }

        $taxonomy = $this->getTaxonomyName( $post_type );

        // Already in a folder → don't overwrite (e.g. on update or after the user moved it).
        $existing = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
        if ( is_wp_error( $existing ) || ! empty( $existing ) ) {
            return;
        }

        $config = $this->load_config( $post_type, get_current_user_id() );
        $folder = intval( $config->getSetting( 'FOLDER_STARTUP' ) );

        // Only assign when the user is browsing a real folder (skip All Folders / Uncategorized).
        if ( $folder <= 0 || ! MainModel::isFolderExist( $folder, $taxonomy ) ) {
            return;
        }

        wp_set_object_terms( $post_id, array( $folder ), $taxonomy, false );
    }

    private function isRefererFromFolderTree( $post_type ) {
        $referer = wp_get_referer();
        if ( empty( $referer ) ) {
            return false;
        }

        $path = wp_parse_url( $referer, PHP_URL_PATH );
        if ( empty( $path ) || 'edit.php' !== basename( $path ) ) {
            return false;
        }

        parse_str( (string) wp_parse_url( $referer, PHP_URL_QUERY ), $query );
        // edit.php with no post_type defaults to "post".
        $referer_post_type = isset( $query['post_type'] ) ? sanitize_key( $query['post_type'] ) : 'post';

        return $referer_post_type === $post_type;
    }

    // TODO: Get default folder from user meta maybe the folder is deleted or not exist
    public function load_config( $typenow, $user_id ) {
        $this->user_id = $user_id;
        $this->config  = new PostTypeSettingModel(
            array(
                'DEFAULT_FOLDER'       => array(
                    'meta'    => "fbv_folder_{$typenow}_default",
                    'default' => FolderModel::ALL_CATEGORIES,
                ),
                'FOLDER_STARTUP'       => array(
                    'meta'    => "fbv_folder_{$typenow}_startup",
                    'default' => FolderModel::ALL_CATEGORIES,
                ),
                'DEFAULT_SORT_FOLDERS' => array(
                    'meta'    => "fbv_folder_{$typenow}_sort",
                    'default' => null,
                ),
                'DEFAULT_SORT_FILES'   => array(
                    'meta'    => "fbv_files_{$typenow}_sort",
                    'default' => null,
                ),
			),
            $user_id,
            $typenow
        );

        return $this->config;
    }

    public function manager_accounts_columns( $columns ) {
        $columns['fb_folder'] = __( 'FileBird Folder', 'filebird' );
		return $columns;
    }

    public function manager_accounts_show_columns( $column_name, $post_id ) {
        if ( 'fb_folder' === $column_name ) {
			$folder = MainModel::getFolderOfPost( get_post_type( $post_id ), $post_id );
			if ( ! empty( $folder ) ) {
				echo '<a href="javascript:;" data-id="' . esc_attr( $folder->term_id ) . '">' . esc_html( Helpers::translateFolderName( $folder->name ) ) . '</a>';
			} else {
				echo '<a href="javascript:;" data-id="0">' . esc_html__( 'Uncategorized', 'filebird' ) . '</a>';
			}
		}
    }

    public function register_taxonomies() {
        if ( is_array( $this->enabled_posttype ) ) {
            foreach ( $this->enabled_posttype as $post_type ) {
                $labels = array(
                    'name'              => __( 'Folders', 'filebird' ),
                    'singular_name'     => sprintf( __( 'Filebird %s Folder', 'filebird' ), $post_type ),
                    'search_items'      => __( 'Search Folders', 'filebird' ),
                    'all_items'         => __( 'All Folders', 'filebird' ),
                    'parent_item'       => __( 'Parent Folder', 'filebird' ),
                    'parent_item_colon' => __( 'Parent Folder:', 'filebird' ),
                    'edit_item'         => __( 'Edit Folder', 'filebird' ),
                    'update_item'       => __( 'Update Folder', 'filebird' ),
                    'add_new_item'      => __( 'Add New Folder', 'filebird' ),
                    'new_item_name'     => __( 'New Folder Name', 'filebird' ),
                    'menu_name'         => __( 'Folder', 'filebird' ),
                );

                $args = array(
                    'hierarchical'      => true,
                    'show_in_rest'      => false,
                    'show_ui'           => false,
                    'show_admin_column' => false,
                    'query_var'         => false,
                    'labels'            => $labels,
                    'show_tagcloud'     => false,
                    'public'            => false,
                    // 'update_count_callback' => '_update_post_term_count',
                );

                register_taxonomy( $this->getTaxonomyName( $post_type ), $post_type, $args );
            }
        }
    }

    public function restrict_manage_posts( $post_type, $which ) {
		if ( is_array( $this->enabled_posttype ) && in_array( $post_type, $this->enabled_posttype ) && $which == 'top' ) {
            $selected = '-1';
            $taxonomy = sanitize_key( $this->getTaxonomyName( $post_type ) );

            if ( isset( $_GET[ $taxonomy ] ) ) {
                $selected = (int) $_GET[ $taxonomy ];
            }

            $categories = get_terms(
                array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
                    'meta_key'   => MainModel::ORDER_META_KEY,
					'fields'     => 'id=>name',
                    'meta_query' => array(
                        array(
                            'key'     => MainModel::AUTHOR_KEY,
                            'value'   => apply_filters( 'fbv_folder_created_by', 0 ),
                            'compare' => '=',
                        ),
                    ),
				)
            );

            $categories     = array_map( array( Helpers::class, 'translateFolderName' ), $categories );
            $categories[-1] = __( 'All Folders', 'filebird' );
            $categories[0]  = __( 'Uncategorized', 'filebird' );

            echo sprintf( '<select name="%1$s" id="%1$s" class="fbv-filter">', esc_html( $taxonomy ) );
			foreach ( $categories as $k => $category ) {
				echo sprintf( '<option value="%1$d" %3$s>%2$s</option>', esc_html( $k ), esc_html( $category ), selected( $k, $selected, false ) );
			}
			echo '</select>';
		}
    }

    public function getQueryFolder( $config, $taxonomy ) {
        $default_folder = intval( $config->getSetting( 'DEFAULT_FOLDER' ) );
        $startup_folder = intval( $config->getSetting( 'FOLDER_STARTUP' ) );
        $current_folder = null;

        if ( $default_folder == FolderModel::PREVIOUS_FOLDER ) {
            $current_folder = $startup_folder;
        } elseif ( in_array( $default_folder, array( FolderModel::ALL_CATEGORIES, FolderModel::UN_CATEGORIZED ) ) ) {
            return $default_folder;
        } else {
            $current_folder = $default_folder;
        }

        if ( MainModel::isFolderExist( $current_folder, $taxonomy ) ) {
            return $current_folder;
        }

        $config->setSetting( 'FOLDER_STARTUP', FolderModel::ALL_CATEGORIES );
        return FolderModel::ALL_CATEGORIES;
    }

	public function pre_get_posts( $query ) {
        global $wpdb;

        $post_type = $query->get( 'post_type' );

        if ( ! in_array( $post_type, $this->enabled_posttype ) || ! $query->is_main_query() ) {
			return;
		}

        $config         = $this->load_config( $post_type, get_current_user_id() );
        $taxonomy       = $this->getTaxonomyName( $post_type );
        $current_folder = isset( $_GET[ $taxonomy ] ) ? intval( $_GET[ $taxonomy ] ) : null;

        if ( \is_null( $current_folder ) ) {
            $current_folder = $this->getQueryFolder( $config, $taxonomy );
        }

        $config->setSetting( 'FOLDER_STARTUP', $current_folder );

        // Other plugins (e.g. Admin Site Enhancements) may read our folder id from $_GET as a term slug; drop those clauses.
        $this->folder_taxonomy = $taxonomy;
        $old_tax_query         = $this->remove_folder_clauses( $query->get( 'tax_query' ), $taxonomy );

        if ( $current_folder == FolderModel::ALL_CATEGORIES ) {
            $query->set( 'tax_query', $old_tax_query );
            return $query;
        }

        $tax_query = array();

		if ( $current_folder == FolderModel::UN_CATEGORIZED ) {
            $assigned_terms = $wpdb->get_col(
                $wpdb->prepare(
                "SELECT tt.term_id
                    FROM {$wpdb->prefix}term_relationships AS tr
                    INNER JOIN {$wpdb->prefix}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
                    INNER JOIN {$wpdb->prefix}termmeta tm ON tm.term_id = tt.term_id AND meta_key = 'fbv_author' AND meta_value = %d
                    GROUP BY tt.term_id
                ",
                $taxonomy,
                apply_filters( 'fbv_folder_created_by', '0' )
            )
                );

            $tax_query = array(
                array(
					'taxonomy' => $taxonomy,
        			'operator' => 'NOT IN',
                    'terms'    => array_map( 'absint', $assigned_terms ),
				),
                $old_tax_query,
			);
		} else {
			$tax_query = array(
				array(
					'taxonomy'         => $taxonomy,
        			'operator'         => 'IN',
                    'include_children' => false,
                    'terms'            => array( $current_folder ),
				),
                $old_tax_query,
			);
		}

        $this->folder_clause = $tax_query[0];
        $query->set( 'tax_query', $tax_query );
    }

    // Runs after other pre_get_posts callbacks, for plugins that add folder clauses after FileBird.
    public function cleanup_folder_tax_query( $query ) {
        if ( is_null( $this->folder_taxonomy ) || ! $query->is_main_query() ) {
            return;
        }

        $tax_query = $this->remove_folder_clauses( $query->get( 'tax_query' ), $this->folder_taxonomy, $this->folder_clause );
        $query->set( 'tax_query', $tax_query );
    }

    // Recursively removes clauses on the folder taxonomy, except $keep.
    private function remove_folder_clauses( $tax_query, $taxonomy, $keep = null ) {
        if ( ! is_array( $tax_query ) ) {
            return $tax_query;
        }

        foreach ( $tax_query as $key => $clause ) {
            if ( 'relation' === $key || ! is_array( $clause ) ) {
                continue;
            }

            if ( isset( $clause['taxonomy'] ) ) {
                if ( $clause['taxonomy'] === $taxonomy && $clause !== $keep ) {
                    unset( $tax_query[ $key ] );
                }
                continue;
            }

            $clause = $this->remove_folder_clauses( $clause, $taxonomy, $keep );
            if ( empty( array_diff_key( $clause, array( 'relation' => '' ) ) ) ) {
                unset( $tax_query[ $key ] );
            } else {
                $tax_query[ $key ] = $clause;
            }
        }

        return $tax_query;
    }

    /**
     * Inside a folder, core's status views (All, Published, ...) count the whole post type and
     * link without the folder. Count the folder's posts instead and keep the folder in the links.
     */
    public function scope_view_counts() {
        global $typenow;

        if ( ! in_array( $typenow, $this->enabled_posttype, true ) ) {
            return;
        }

        $post_type = $typenow;
        $taxonomy  = $this->getTaxonomyName( $post_type );

        add_filter(
            "views_edit-{$post_type}",
            function ( $views ) use ( $taxonomy ) {
                return $this->keep_folder_in_views( $views, $taxonomy );
            },
            20
        );

        $folder = isset( $_GET[ $taxonomy ] )
            ? intval( $_GET[ $taxonomy ] )
            : $this->getQueryFolder( $this->load_config( $post_type, get_current_user_id() ), $taxonomy );

        if ( FolderModel::ALL_CATEGORIES == $folder ) {
            return;
        }

        $where         = $this->folder_where( $taxonomy, $folder );
        $folder_counts = null;
        $get_counts    = function () use ( &$folder_counts, $post_type, $where ) {
            if ( is_null( $folder_counts ) ) {
                $folder_counts = $this->count_folder_posts( $post_type, $where );
            }
            return $folder_counts;
        };

        // Core builds every status view, and hides the empty ones, from wp_count_posts().
        add_filter(
            'wp_count_posts',
            function ( $counts, $type, $perm ) use ( $post_type, $get_counts ) {
                if ( $type !== $post_type || 'readable' !== $perm ) {
                    return $counts;
                }

                return $get_counts();
            },
            10,
            3
        );

        // Mine and Sticky are counted apart from wp_count_posts().
        add_filter(
            "views_edit-{$post_type}",
            function ( $views ) use ( $post_type, $where, $get_counts ) {
                global $wpdb;

                if ( isset( $views['mine'] ) ) {
                    $exclude_states = get_post_stati( array( 'show_in_admin_all_list' => false ) );
                    $placeholders   = implode( ',', array_fill( 0, count( $exclude_states ), '%s' ) );

                    $mine = (int) $wpdb->get_var(
                        $wpdb->prepare(
                            "SELECT COUNT( 1 ) FROM {$wpdb->posts} p WHERE p.post_type = %s AND {$where} AND p.post_status NOT IN ( $placeholders ) AND p.post_author = %d", // phpcs:ignore WordPress.DB.PreparedSQL
                            array_merge( array( $post_type ), $exclude_states, array( get_current_user_id() ) )
                        )
                    );

                    $counts = $get_counts();
                    $total  = array_sum( (array) $counts );
                    foreach ( $exclude_states as $state ) {
                        $total -= $counts->$state;
                    }

                    // Like core, Mine is left out when it would list the same posts as All.
                    $views = $this->set_view_count( $views, 'mine', $mine === $total ? 0 : $mine );
                }

                $sticky_posts = array_filter( array_map( 'absint', (array) get_option( 'sticky_posts' ) ) );

                if ( isset( $views['sticky'] ) && $sticky_posts ) {
                    $sticky = (int) $wpdb->get_var(
                        $wpdb->prepare(
                            "SELECT COUNT( 1 ) FROM {$wpdb->posts} p WHERE p.post_type = %s AND {$where} AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND p.ID IN ( " . implode( ',', $sticky_posts ) . ' )', // phpcs:ignore WordPress.DB.PreparedSQL
                            $post_type
                        )
                    );
                    $views  = $this->set_view_count( $views, 'sticky', $sticky );
                }

                return $views;
            }
        );
    }

    // Same posts as the folder clause pre_get_posts adds to the list.
    private function folder_where( $taxonomy, $folder ) {
        global $wpdb;

        if ( FolderModel::UN_CATEGORIZED == $folder ) {
            // Not in any folder of the current folder owner (each user's own, in user mode).
            return $wpdb->prepare(
                "p.ID NOT IN (
                    SELECT tr.object_id FROM {$wpdb->term_relationships} tr
                    INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
                    INNER JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = %s AND tm.meta_value = %d
                )",
                $taxonomy,
                MainModel::AUTHOR_KEY,
                apply_filters( 'fbv_folder_created_by', 0 )
            );
        }

        return $wpdb->prepare(
            "p.ID IN (
                SELECT tr.object_id FROM {$wpdb->term_relationships} tr
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
                WHERE tt.term_id = %d
            )",
            $taxonomy,
            $folder
        );
    }

    private function count_folder_posts( $post_type, $where ) {
        global $wpdb;

        $query = "SELECT p.post_status, COUNT( * ) AS num_posts FROM {$wpdb->posts} p WHERE p.post_type = %s AND {$where}";
        $args  = array( $post_type );

        // As wp_count_posts( $type, 'readable' ): others' private posts only for those who can read them.
        if ( is_user_logged_in() && ! current_user_can( get_post_type_object( $post_type )->cap->read_private_posts ) ) {
            $query .= " AND ( p.post_status != 'private' OR p.post_author = %d )";
            $args[] = get_current_user_id();
        }

        $results = $wpdb->get_results( $wpdb->prepare( "$query GROUP BY p.post_status", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
        $counts  = array_fill_keys( get_post_stati(), 0 );

        foreach ( $results as $row ) {
            $counts[ $row['post_status'] ] = (int) $row['num_posts'];
        }

        return (object) $counts;
    }

    private function set_view_count( $views, $key, $count ) {
        if ( ! $count ) {
            unset( $views[ $key ] );
            return $views;
        }

        $views[ $key ] = preg_replace( '/(<span class="count">\()[^)]*(\)<\/span>)/', '${1}' . number_format_i18n( $count ) . '${2}', $views[ $key ], 1 );

        return $views;
    }

    // The links point to edit.php without the folder, which would open the startup folder instead.
    private function keep_folder_in_views( $views, $taxonomy ) {
        if ( ! isset( $_GET[ $taxonomy ] ) ) {
            return $views;
        }

        $folder = intval( $_GET[ $taxonomy ] );

        return array_map(
            function ( $view ) use ( $taxonomy, $folder ) {
                return preg_replace_callback(
                    '/href=([\'"])(.*?)\1/',
                    function ( $matches ) use ( $taxonomy, $folder ) {
                        $url = add_query_arg( $taxonomy, $folder, html_entity_decode( $matches[2] ) );
                        return 'href=' . $matches[1] . esc_url( $url ) . $matches[1];
                    },
                    $view
                );
            },
            $views
        );
    }

    public function register_post_modified_sortable( $columns ) {
        //orderby=post_modified&order=desc
       $columns['post_modified'] = 'post_modified';
       return $columns;
    }

    private function prepareSetting( $setting, $post_type ) {
        $default_folder = intval( $setting['DEFAULT_FOLDER'] );

        if ( $default_folder > 0 && MainModel::isFolderExist( $default_folder, $this->getTaxonomyName( $post_type ) ) === false ) {
            $setting['DEFAULT_FOLDER'] = FolderModel::ALL_CATEGORIES;
        }

        return $setting;
    }

    public function admin_init() {
        add_filter( 'fbv_data', array( $this, 'localize_script' ) );
    }

    public function localize_script( $data ) {
        global $typenow;
        $screen = get_current_screen();

        if ( in_array( $typenow, $this->enabled_posttype ) && 'edit' === $screen->base ) {
            $this->load_config( $typenow, get_current_user_id() );

            $data['tree_mode']     = 'post_type';
            $data['user_settings'] = $this->prepareSetting( array_merge( $data['user_settings'], $this->config->getAllSettings() ), $typenow );

            $translation = I18n::getTranslation();

            if ( $typenow === 'post' ) {
                $data['i18n']['all_files'] = $translation['all_posts'];
            } elseif ( $typenow === 'page' ) {
                $data['i18n']['all_files'] = $translation['all_pages'];
            } else {
                $data['i18n']['all_files'] = $translation['all_items'];
            }
        }

        return $data;
    }

    public function admin_body_class( $classes ) {
        global $typenow;

        $screen = get_current_screen();
        if ( $screen->id === "edit-$typenow" && in_array( $typenow, $this->enabled_posttype ) && in_array( $typenow, array( 'post', 'page' ) ) ) {
            $classes .= ' filebird-post-type ';
        }

        if ( $screen->id === 'upload' ) {
            $classes .= ' filebird-upload-php ';
        }

        return $classes;
    }

    private function getTaxonomyName( $post_type ) {
        return self::PREFIX . $post_type;
    }
}
