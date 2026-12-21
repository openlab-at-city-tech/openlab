<?php
/*
 * MetaSlider. Slideshow plugin for WordPress.
 *
 * Plugin Name: MetaSlider Slideshow
 * Plugin URI:  https://www.metaslider.com
 * Description: MetaSlider gives you the power to create a beautiful slideshow, carousel, or gallery on your WordPress site.
 * Version:     3.116.0
 * Author:      MetaSlider
 * Author URI:  https://www.metaslider.com
 * License:     GPL-2.0+
 * Copyright:   2026 - MetaSlider LLC
 *
 * Text Domain: ml-slider
 * Domain Path: /languages
 * Requires at least: 5.9
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    die('No direct access.');
}

// Keep equal to "Requires PHP" above, in readme.txt, composer.json and PP_MIN_PHP_VERSION in .env.example
define('METASLIDER_MIN_PHP_VERSION', '7.4');

// Stop before loading anything on older PHP; this block must itself run on old PHP
if (version_compare(PHP_VERSION, METASLIDER_MIN_PHP_VERSION, '<')) {
    add_action('admin_notices', function () {
        if (! current_user_can('update_php')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(sprintf(
                /* translators: 1: the PHP version MetaSlider needs, 2: the site's PHP version */
                __('MetaSlider Slideshow needs PHP %1$s or higher, but this site runs PHP %2$s. MetaSlider Slideshow is turned off until PHP is updated.', 'ml-slider'),
                METASLIDER_MIN_PHP_VERSION,
                PHP_VERSION
            ))
        );
    });

    return;
}

if (! class_exists('MetaSliderPlugin')) {
    if (! defined('METASLIDER_COMPOSER_AUTOLOAD_LOADED')) {
        if (is_readable(__DIR__ . '/vendor/autoload.php')) {
            require_once __DIR__ . '/vendor/autoload.php';
        }

        define('METASLIDER_COMPOSER_AUTOLOAD_LOADED', true);
    }

    /**
     * Register the plugin.
     *
     * Display the administration panel, insert JavaScript etc.
     */
    class MetaSliderPlugin
    {
        const DEFAULT_CAPABILITY_EDIT_SLIDES = 'edit_others_posts';

        /**
         * MetaSlider version number
         *
         * @var string
         */
        public $version = '3.116.0';

        /**
         * Pro installed version number
         *
         * @var string
         */
        public $installed_pro_version = '';

        /**
         * Specific Slider
         *
         * @var MetaSlider
         */
        public $slider = null;

        /**
         * Instance object
         *
         * @var object
         * @see get_instance()
         */
        protected static $instance = null;

        /**
         * @var MetaSlider_Admin_Pages
         */
        public $admin = null;

        /**
         * @var \MetaSlider_Themes|object|null
         */
        public $themes;

        /**
         * @var \MetaSlider_Api|object|null
         */
        public $api;

        /**
         * @var \MetaSlider_Gutenberg
         */
        public $gutenberg;

        /**
         * Constructor
         */
        public function __construct()
        {
        }

        /**
         * Used to access the instance
         *
         * @return object - class instance
         */
        public static function get_instance()
        {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Setup
         */
        public function setup()
        {
            define('METASLIDER_PATH', plugin_dir_path(__FILE__));

            if (! class_exists('MetaSlider_Settings')) {
                require_once METASLIDER_PATH . 'admin/support/Settings.php';
            }

            require_once(METASLIDER_PATH . 'admin/lib/helpers.php');

            $this->define_constants();
            spl_autoload_register(array($this, 'autoload'));
            $this->setup_actions();
            $this->setup_filters();
            $this->setup_shortcode();
            $this->check_dependencies();

            // Load in slideshow admin relates classes.
            $this->register_slide_types();
            if (is_admin()) {
                $this->admin = new MetaSlider_Admin_Pages($this);
                // Import from other slider plugins (registers its own AJAX + assets).
                MetaSlider_Import::get_instance();
                MetaSlider_Convert_Gallery::get_instance();
            }

            // Load in slideshow related classes
            require_once(METASLIDER_PATH . 'admin/slideshows/bootstrap.php');
            $this->themes = MetaSlider_Themes::get_instance();

            // Default to WP (4.4) REST API but backup with admin ajax
            require_once(METASLIDER_PATH . 'admin/routes/api.php');
            $this->api = MetaSlider_Api::get_instance();
            $this->api->setup();
            $this->api->register_admin_ajax_hooks();
            if (class_exists('WP_REST_Controller')) {
                new MetaSlider_REST_Controller();
            }

            // Lets AI tools manage slideshows on WordPress 6.9+
            $abilities = new MetaSlider_Abilities();
            $abilities->setup();

            if (function_exists('register_block_type')) {
                $this->gutenberg = new MetaSlider_Gutenberg($this);
            }

            // require_once(METASLIDER_PATH . 'admin/lib/temporary.php');
        }

        /**
         * Remove admin notices in MetaSlider screens
         * The notices now are displayed through 'metaslider_admin_notices' hook
         * 
         * @since 3.90
         */
        public function filter_admin_notices() {
            $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
            if (strpos($page, 'metaslider') !== false) {
                remove_all_actions('admin_notices');
            }
        }

        /**
         * Define MetaSlider constants
         */
        private function define_constants()
        {
            if (! defined('METASLIDER_VERSION')) {
                $assets_version = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? uniqid() : $this->version;

                define('METASLIDER_VERSION', '3.116.0'); // We need it defined as string due `composer build` doesn't detect $this->version
                define('METASLIDER_ASSETS_VERSION', $assets_version);
                define('METASLIDER_BASE_URL', plugin_dir_url(metaslider_plugin_is_installed('ml-slider')));
                define('METASLIDER_ASSETS_URL', METASLIDER_BASE_URL . 'assets/');
                define('METASLIDER_ADMIN_URL', METASLIDER_BASE_URL . 'admin/');
                define('METASLIDER_ADMIN_ASSETS_URL', METASLIDER_ADMIN_URL . 'assets/');

                define('METASLIDER_THEMES_PATH', METASLIDER_PATH . 'themes/');
                define('METASLIDER_THEMES_URL', METASLIDER_BASE_URL . 'themes/');
            }
        }

        /**
         * All MetaSlider classes
         */
        private function plugin_classes()
        {
            $classes = array(
                'metaslider' => METASLIDER_PATH . 'inc/slider/metaslider.class.php',
                'metacoinslider' => METASLIDER_PATH . 'inc/slider/metaslider.coin.class.php',
                'metaflexslider' => METASLIDER_PATH . 'inc/slider/metaslider.flex.class.php',
                'metanivoslider' => METASLIDER_PATH . 'inc/slider/metaslider.nivo.class.php',
                'metaresponsiveslider' => METASLIDER_PATH . 'inc/slider/metaslider.responsive.class.php',
                'metaslide' => METASLIDER_PATH . 'inc/slide/metaslide.class.php',
                'metaimageslide' => METASLIDER_PATH . 'inc/slide/metaslide.image.class.php',
                'metalividslide' => METASLIDER_PATH . 'inc/slide/metaslide.livid.class.php',
                'metaslider_image_styles' => METASLIDER_PATH . 'inc/metaslider.imagestyles.class.php',
                'metasliderimagehelper' => METASLIDER_PATH . 'inc/metaslider.imagehelper.class.php',
                'metaslidersystemcheck' => METASLIDER_PATH . 'inc/metaslider.systemcheck.class.php',
                'metaslider_widget' => METASLIDER_PATH . 'inc/metaslider.widget.class.php',
                'simple_html_dom' => METASLIDER_PATH . 'inc/simple_html_dom.php',
                'metaslider_notices' => METASLIDER_PATH . 'admin/Notices.php',
                'metaslider_admin_pages' => METASLIDER_PATH . 'admin/Pages.php',
                'metaslider_admin_table' => METASLIDER_PATH . 'admin/Table.php',
                'metaslider_slideshows' => METASLIDER_PATH . 'admin/Slideshows/Slideshows.php',
                'metaslider_slide_pagination' => METASLIDER_PATH . 'admin/slideshows/SlidePagination.php',
                'metaslider_settings' => METASLIDER_PATH . 'admin/Slideshows/Settings.php',
                'metaslider_slide' => METASLIDER_PATH . 'admin/Slideshows/slides/Slide.php',
                'metaslider_themes' => METASLIDER_PATH . 'admin/Slideshows/Themes.php',
                'metaslider_image' => METASLIDER_PATH . 'admin/Slideshows/Image.php',
                'metaslider_gutenberg' => METASLIDER_PATH . 'admin/Gutenberg.php',
                'metaslider_email_collection' => METASLIDER_PATH . 'admin/support/EmailCollection.php',
                'metaslider_campaigns' => METASLIDER_PATH . 'admin/support/Campaigns.php',
                'metasliderquickstart' => METASLIDER_PATH . 'inc/metaslider.quickstart.class.php',
                'metappcarthelper' => METASLIDER_PATH . 'modules/publishpress_cart/helper.php',
                'metappcartslide' => METASLIDER_PATH . 'modules/publishpress_cart/slide.php',
                'metamsdownloadshelper' => METASLIDER_PATH . 'modules/metaslider_downloads/helper.php',
                'metamsdownloadsslide' => METASLIDER_PATH . 'modules/metaslider_downloads/slide.php',
                'metaslider_abilities' => METASLIDER_PATH . 'admin/abilities/Abilities.php',
                'metaslider_abilities_slideshows' => METASLIDER_PATH . 'admin/abilities/Slideshows.php',
                'metaslider_abilities_slides' => METASLIDER_PATH . 'admin/abilities/Slides.php',
                'metaslider_abilities_settings' => METASLIDER_PATH . 'admin/abilities/Settings.php',
                'metaslider_import' => METASLIDER_PATH . 'inc/import/class-ms-import.php',
                'metaslider_import_source' => METASLIDER_PATH . 'inc/import/class-ms-import-source.php',
                'metaslider_import_smartslider3' => METASLIDER_PATH . 'inc/import/sources/class-ms-import-smartslider3.php',
                'metaslider_import_slider_revolution' => METASLIDER_PATH . 'inc/import/sources/class-ms-import-slider-revolution.php',
                'metaslider_import_master_slider' => METASLIDER_PATH . 'inc/import/sources/class-ms-import-master-slider.php',
                'metaslider_import_wp_carousel' => METASLIDER_PATH . 'inc/import/sources/class-ms-import-wp-carousel.php',
                'metaslider_import_depicter' => METASLIDER_PATH . 'inc/import/sources/class-ms-import-depicter.php',
                'metaslider_convert_gallery' => METASLIDER_PATH . 'inc/convert/class-ms-convert-gallery.php',
            );

            // Let an older Pro keep serving its own copy of these - see pro_owns_local_video_slide()
            if (! $this->pro_owns_local_video_slide()) {
                $classes['metavideohelper'] = METASLIDER_PATH . 'modules/local_video/helper.php';
                $classes['metalocalvideoslide'] = METASLIDER_PATH . 'modules/local_video/slide.php';
            }

            return $classes;
        }

        /**
         * Whether the active Pro plugin still ships its own Local Video slide type.
         *
         * Pro 2.60.0 and older bundle MetaLocalVideoSlide themselves, and their
         * External Video slide type subclasses it. Registering our copy first makes
         * that subclass inherit from this plugin instead of from Pro's own class,
         * which is fatal on every Pro below 2.46.0 - create_slide() only took two
         * parameters before 2.40.0, and get_admin_slide() was protected before
         * 2.46.0, so neither matches what ours declares. Stand down on those
         * installs and let Pro own the class, as it did before 3.113.0.
         *
         * @since 3.114.0
         *
         * @return bool
         */
        private function pro_owns_local_video_slide()
        {
            static $pro_owns = null;

            if (null === $pro_owns) {
                $pro_file = 'ml-slider-pro/ml-slider-pro.php';
                $pro_owns = (
                    in_array($pro_file, (array) get_option('active_plugins', array()), true)
                    // Network-activated Pro is listed in the site option instead, as keys
                    || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', array()))[$pro_file]))
                ) && file_exists(
                    trailingslashit(WP_PLUGIN_DIR) . 'ml-slider-pro/modules/local_video/slide.php'
                );
            }

            return $pro_owns;
        }

        /**
         * Display a warning on the plugins page if a dependancy
         * is missing or a conflict might exist.
         *
         * @return void
         */
        public function check_dependencies()
        {
            // MetaSlider pro is active but pre 2.13.0 (2.13.0 includes its own notice system)
            $slug = metaslider_plugin_is_installed('ml-slider-pro');
            if (function_exists('is_plugin_active') && is_plugin_active($slug)) {

                // @since 3.101 - Get version from db if available
                $pro_data = metaslider_plugin_data( 'ml-slider-pro', 'version' );

                // Callback for the old way of getting version
                $pro_data = $pro_data !== false && ! empty( $pro_data ) ? $pro_data : get_file_data(trailingslashit(WP_PLUGIN_DIR) . $slug, array('Version' => 'Version'));

                // New or old way of getting version?
                $this->installed_pro_version = is_array( $pro_data ) && ! empty( $pro_data['Version'] ) ? $pro_data['Version'] : $pro_data;
                if ($this->installed_pro_version && version_compare($this->installed_pro_version, '2.13.0', '<')) {
                    // Notices in admin pages except in MetaSlider admin pages - See MetaSliderPlugin->filter_admin_notices()
                    add_action('admin_notices', array($this, 'show_pro_is_outdated'), 10, 3);
                    // @since 3.90.1 - Notices in MetaSlider admin pages
                    add_action('metaslider_admin_notices', array($this, 'show_pro_is_outdated'), 10, 3);
                }
            }
        }

        /**
         * The warning message that is displayed
         *
         * @return void
         */
        public function show_pro_is_outdated()
        {
            global $pagenow;
            $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
            if ('update-core.php' !== $pagenow && 'plugins.php' !== $pagenow && 'metaslider' !== $page) {
                return;
            } ?>
            <div class='notice notice-error metaslider-pro-outdated-notice'>
                <p>
                    <?php
                    printf(
                        /* translators: %1$s: opening update link tag, %2$s: closing link tag, %3$s: opening help link tag, %4$s: closing link tag */
                        esc_html__(
                            'MetaSlider Slideshow Pro is installed but is out of date. You may update it %1$shere%2$s. Learn more about this notice %3$shere%4$s',
                            'ml-slider'
                        ),
                        '<a href="' . esc_url(self_admin_url('plugins.php')) . '">',
                        '</a>',
                        '<a target="_blank" href="https://www.metaslider.com/pro-is-installed-but-out-of-date">',
                        '</a>'
                    );
                    ?>
                </p>
            </div>
            <?php
        }

        /**
         * Autoload MetaSlider classes to reduce memory consumption
         *
         * @param string $class Class name
         */
        public function autoload($class)
        {
            $classes = $this->plugin_classes();

            $class_name = strtolower($class);

            if (isset($classes[$class_name]) && is_readable($classes[$class_name])) {
                require_once($classes[$class_name]);
            }
        }


        /**
         * Register the [metaslider] shortcode.
         */
        private function setup_shortcode()
        {
            add_shortcode('metaslider', array($this, 'register_shortcode'));
            add_shortcode('ml-slider', array($this, 'register_shortcode')); // backwards compatibility
            add_shortcode('metaslider_hide', array($this, 'metaslider_hide_shortcode'));
        }


        /**
         * Hook MetaSlider into WordPress
         */
        private function setup_actions()
        {
            // Per-slide image styles (filter, corners, border, shadow, opacity, transform).
            new MetaSlider_Image_Styles();

            add_action('admin_head', array($this, 'filter_admin_notices'));
            add_action('admin_head', array($this, 'upgrade_menu_page_css'));
            add_action('admin_menu', array($this, 'register_admin_pages'), 9553);
            // After Pro's own menu items (Theme Editor uses 9556), so Import is listed last
            add_action('admin_menu', array($this, 'register_import_page'), 9600);
            add_action('admin_menu', array($this, 'upgrade_menu_page_class'), 9554);
            add_action('admin_bar_menu', array($this, 'add_edit_links'), 100);
            add_action('init', array($this, 'register_post_types'));
            add_action('init', array($this, 'register_taxonomy'));
            add_filter('is_protected_meta', array($this, 'protect_slide_meta'), 10, 2);
            add_action('init', array($this, 'load_plugin_textdomain'));
            add_action('init', array($this, 'store_plugin_data'));
            add_action('wp_enqueue_scripts', array($this, 'remember_core_jquery'), 100);
            add_action('admin_init', array($this, 'redirect_on_activate'));
            add_action('admin_footer', array($this, 'admin_footer'), 11);
            add_action('admin_footer', array($this, 'quickstart_params'), 11);
            
            //add_action('admin_post_metaslider_switch_view', array($this, 'switch_view'));
            add_action('admin_post_metaslider_delete_slide', array($this, 'delete_slide'));
            add_action('admin_post_metaslider_delete_slider', array($this, 'delete_slider'));
            add_action('admin_post_metaslider_create_slider', array($this, 'create_slider'));

            add_action('media_upload_vimeo', array($this, 'upgrade_to_pro_tab_vimeo'));
            add_action('media_upload_youtube', array($this, 'upgrade_to_pro_tab_youtube'));
            add_action('media_upload_post_feed', array($this, 'upgrade_to_pro_tab_post_feed'));
            add_action('media_upload_layer', array($this, 'upgrade_to_pro_tab_layer'));
            add_action('media_upload_external_url', array($this, 'upgrade_to_pro_tab_external_url'));
            add_action('media_upload_external_video', array($this, 'upgrade_to_pro_tab_external_video'));
            add_action('media_upload_custom_html', array($this, 'upgrade_to_pro_tab_custom_html'));
            add_action('media_upload_tiktok', array($this, 'upgrade_to_pro_tab_tiktok'));
            add_action('media_upload_folder', array($this, 'upgrade_to_pro_tab_folder'));
            add_action('media_upload_post_images', array($this, 'upgrade_to_pro_tab_post_images'));
            add_action('media_upload_woocommerce', array($this, 'upgrade_to_pro_tab_woocommerce'));
            add_action('media_upload_background_color', array($this, 'upgrade_to_pro_tab_background_color'));

            // TODO: Refactor to Slide class object
            add_action('wp_ajax_delete_slide', array($this, 'ajax_delete_slide'));
            add_action('wp_ajax_bulk_slides', array($this, 'ajax_bulk_slides'));
            add_action('wp_ajax_undelete_slide', array($this, 'ajax_undelete_slide'));
            add_action('wp_ajax_permanent_delete_slide', array($this, 'ajax_permanent_delete_slide'));
            add_action('wp_ajax_quickstart_upload', array($this, 'ajax_quickstart_upload'));
            add_action('wp_ajax_quickstart_slideshow', array($this, 'ajax_quickstart_slideshow'));
            add_action('wp_ajax_quickstart_slideshow_v2', array($this, 'ajax_quickstart_slideshow_v2'));

            add_action( 'load-toplevel_page_metaslider', array($this, 'valid_slideshow_or_die') );

            // Set date showing the first activation and redirect
            if (! get_option('ms_was_installed_on')) {
                update_option('ms_was_installed_on', time());
            }

            // New install (for legacy library/widget)
            // disable widget on new installs
            if (get_option('metaslider_new_user') == false) {
                add_option('metaslider_new_user', 'new');
            } else {
                $global_settings = metaslider_global_settings();
                if (!isset($global_settings['legacyWidget']) 
                || ( isset($global_settings['legacyWidget'] ) && false == $global_settings['legacyWidget'])) {
                    add_action('widgets_init', array($this, 'register_metaslider_widget'));
                }
            }
        }

        /**
         * Store WordPress's own jQuery as soon as it loads, so a theme that later loads another copy can't replace it for slideshows
         *
         * @since 3.114.0
         */
        public function remember_core_jquery()
        {
            wp_add_inline_script('jquery-core', 'window.metaslider_jQuery = window.jQuery;');
        }

        public function redirect_on_activate()
        {
          if (get_option('metaslider_activate')) {
              delete_option('metaslider_activate');
              if(!isset($_GET['activate-multi'])) {
                  wp_safe_redirect(admin_url("admin.php?page=metaslider-start"));
                  exit;
              }
          }
        }

        /**
         * Store MetaSlider version and path in the database
         * 
         * @since 3.101
         * @since 3.114.0 Clear the HTML Purifier cache when the version changes.
         *
         * @return void
         */
        public function store_plugin_data()
        {
            if ( apply_filters( 'metaslider_skip_store_plugin_data', false ) === true ) {
                return false;
            }

            $stored_version = get_option( 'metaslider_plugin_version' );
            $stored_path    = get_option( 'metaslider_plugin_path' );
            $current_path   = basename( dirname( __FILE__ ) ) . '/ml-slider.php';

            if ( $stored_version !== $this->version || $stored_path != $current_path ) {
                // Plugin updates used to wipe old caches along with the plugin folder
                if ( $stored_version !== $this->version ) {
                    metaslider_clear_html_purifier_cache();
                }
                update_option( 'metaslider_plugin_version', $this->version );
                update_option( 'metaslider_plugin_path', $current_path );
            }
        }

        /**
         * Hook MetaSlider into WordPress
         */
        private function setup_filters()
        {
            add_filter('media_upload_tabs', array($this, 'custom_media_upload_tab_name'), 998);
            add_filter('media_view_strings', array($this, 'custom_media_uploader_tabs'), 5);
            add_action('media_buttons', array($this, 'insert_metaslider_button'));
            add_filter("plugin_row_meta", array($this, 'get_extra_meta_links'), 10, 4);
            add_action('admin_head', array($this, 'add_star_styles'));

            // html5 compatibility for stylesheets enqueued within <body>
            add_filter('style_loader_tag', array($this, 'add_property_attribute_to_stylesheet_links'), 11, 2);
        
            //add body class for mobile settings to prevent other plugins from overwriting
            add_filter('body_class', array($this, 'metaslider_add_body_class'));
        }

        /**
         * Register MetaSlider widget
         */
        public function register_metaslider_widget()
        {
            register_widget('MetaSlider_Widget');
        }


        /**
         * Register ML Slider post type
         */
        public function register_post_types()
        {
            $show_ui = false;

            $capability = apply_filters('metaslider_capability', self::DEFAULT_CAPABILITY_EDIT_SLIDES);

            if (is_admin() && current_user_can($capability) && (isset($_GET['show_ui']) || defined(
                        "METASLIDER_DEBUG"
                    ) && METASLIDER_DEBUG)) {
                $show_ui = true;
            }

            $capabilities = array(
                'edit_posts' => $capability,
                'edit_others_posts' => $capability,
                'edit_private_posts' => $capability,
                'edit_published_posts' => $capability,
                'publish_posts' => $capability,
                'read_private_posts' => $capability,
                'delete_posts' => $capability,
                'delete_private_posts' => $capability,
                'delete_published_posts' => $capability,
                'delete_others_posts' => $capability,
                'create_posts' => $capability,
            );

            register_post_type(
                'ml-slider',
                array(
                    'query_var' => false,
                    'rewrite' => false,
                    'public' => false,
                    'exclude_from_search' => true,
                    'publicly_queryable' => false,
                    'show_in_nav_menus' => false,
                    'show_ui' => $show_ui,
                    'capability_type' => 'ml-slider',
                    'map_meta_cap' => true,
                    'capabilities' => $capabilities,
                    'labels' => array(
                        'name' => 'MetaSlider'
                    )
                )
            );

            register_post_type(
                'ml-slide',
                array(
                    'query_var' => false,
                    'rewrite' => false,
                    'public' => false,
                    'exclude_from_search' => true,
                    'publicly_queryable' => false,
                    'show_in_nav_menus' => false,
                    'show_ui' => $show_ui,
                    'supports' => array('title', 'editor', 'author', 'thumbnail', 'excerpt'),
                    'capability_type' => 'ml-slide',
                    'map_meta_cap' => true,
                    'capabilities' => $capabilities,
                    'labels' => array(
                        'name' => 'Meta Slides'
                    )
                )
            );

            // @since 3.111.1 - Defense in depth: even if a lower-privileged user somehow owns an
            // ml-slider post, restrict edit settings to users with the correct capability
            register_post_meta(
                'ml-slider',
                'ml-slider_settings',
                array(
                    'single' => true,
                    'type' => 'array',
                    'show_in_rest' => false,
                    'auth_callback' => function ($allowed, $meta_key, $post_id) {
                        return current_user_can('edit_post', $post_id);
                    },
                )
            );
        }


        /**
         * Register taxonomy to store slider => slides relationship
         */
        public function register_taxonomy()
        {
            $show_ui = false;

            $capability = apply_filters('metaslider_capability', self::DEFAULT_CAPABILITY_EDIT_SLIDES);

            if (is_admin() && current_user_can($capability) && (isset($_GET['show_ui']) || defined(
                        "METASLIDER_DEBUG"
                    ) && METASLIDER_DEBUG)) {
                $show_ui = true;
            }

            register_taxonomy(
                'ml-slider',
                array('attachment', 'ml-slide'),
                array(
                    'hierarchical' => true,
                    'public' => false,
                    'query_var' => false,
                    'rewrite' => false,
                    'show_ui' => $show_ui,
                    'label' => "Slider",
                    // Without this, assign_terms falls back to edit_posts and Authors could add slides to any slideshow.
                    'capabilities' => array(
                        'manage_terms' => $capability,
                        'edit_terms' => $capability,
                        'delete_terms' => $capability,
                        'assign_terms' => $capability,
                    ),
                )
            );
        }


        /**
         * Hide slide meta from the Custom Fields box and its AJAX/XML-RPC routes, so it can only be set through MetaSlider
         *
         * @since 3.115.0
         *
         * @param bool   $protected Whether the key is protected
         * @param string $meta_key  Meta key
         * @return bool
         */
        public function protect_slide_meta($protected, $meta_key)
        {
            if (is_string($meta_key) && 0 === strpos($meta_key, 'ml-slider_')) {
                return true;
            }

            return $protected;
        }


        /**
         * Register our slide types
         */
        private function register_slide_types()
        {
            $image = new MetaImageSlide();
            $livid = new MetaLividSlide();

            if (! $this->pro_owns_local_video_slide()) {
                $local_video = new MetaLocalVideoSlide();
            }

            $ppcart = new MetaPPCartSlide();
            $msdownloads = new MetaMSDownloadsSlide();
        }

        /**
         * Add the menu pages
         */
        public function register_admin_pages()
        {
            if ( ! $this->admin ) {
                return;
            }

            $title = metaslider_pro_is_active() ? 'Slideshow Pro' : 'Slideshow';

            $this->admin->add_page($title, 'metaslider');
            $this->admin->add_page(__('Slideshows', 'ml-slider'), 'metaslider', 'metaslider');
            $this->admin->add_page(__('Quick Start', 'ml-slider'), 'metaslider-start', 'metaslider');
            $this->admin->add_page(__('Settings & Help', 'ml-slider'), 'metaslider-settings', 'metaslider');

            if (metaslider_user_sees_upgrade_page()) {
                $this->admin->add_page(__('Theme Editor', 'ml-slider'), 'upgrade-metaslider-theme-editor', 'metaslider');
                $this->admin->add_page(__('Upgrade to Pro', 'ml-slider'), 'upgrade-metaslider', 'metaslider');
            }
        }

        /**
         * Add the "Import from Other Plugins" page when a supported slider plugin is installed.
         *
         * @since 3.115.0
         */
        public function register_import_page()
        {
            if (! $this->admin || ! MetaSlider_Import::get_instance()->has_detected_sources()) {
                return;
            }

            $menu_title = esc_html__('Import', 'ml-slider')
                . ' <span class="ms-menu-new" style="display: inline-block; margin-left: 4px; padding: 0 6px; border-radius: 9px; background: #d63638; color: #fff; font-size: 9px; line-height: 17px; font-weight: 600; vertical-align: top;">'
                . esc_html__('New', 'ml-slider') . '</span>';

            $this->admin->add_page(__('Import from Other Plugins', 'ml-slider'), 'metaslider-import', 'metaslider', $menu_title);
        }

        /**
         * Add edit slideshow links to admin toolbar
         * 
         * @since 3.40
         */
        public function add_edit_links($admin_bar){
            if ( ! current_user_can( 'manage_options' ) ) {
                return;
            }

            $global_settings = get_option( 'metaslider_global_settings' );
            if (isset($global_settings['adminBar']) && false === $global_settings['adminBar']) {
                return;
            }

            $target = '_blank';
            if (is_admin()) {
                $target = '_self';
            }

            // @since 3.112
            $menu_icon_data_uri = 'data:image/svg+xml;base64,' . base64_encode(file_get_contents(METASLIDER_PATH . 'admin/assets/metaslider-white.svg'));
            $logo = '<div id="metaslider-main-menu-icon" class="ab-item svg" style="background-image: url(' . esc_url($menu_icon_data_uri, array( 'data' )) . ');"></div>';

            $admin_bar->add_menu( array(
                'id'    => 'ms-main-menu',
                'title' => $logo . __('Slideshow', 'ml-slider'),
                'href'  => '#',
                'meta'  => array(
                    'title' => __('Slideshow', 'ml-slider'),            
                ),
            ));
            $admin_bar->add_menu( array(
                'id'    => 'all-slideshows-list',
                'parent' => 'ms-main-menu',
                'title' => __( 'All Slideshows', 'ml-slider' ),
                'href'  => admin_url('admin.php?page=metaslider'),
                'meta'  => array(
                    'title' => __( 'All Slideshows', 'ml-slider' ),
                    'target' => $target,
                    'class' => 'ms_admin_menu_item'
                ),
            ));
            $admin_bar->add_menu( array(
                'id'    => 'create-slideshow-link',
                'parent' => 'ms-main-menu',
                'title' => __( 'Create Slideshow', 'ml-slider' ),
                'href'  => esc_url(wp_nonce_url(admin_url("admin-post.php?action=metaslider_create_slider"), "metaslider_create_slider")),
                'meta'  => array(
                    'title' => __( 'Create Slideshow', 'ml-slider' ),
                    'target' => $target,
                    'class' => 'ms_admin_menu_item'
                ),
            ));
        }

        /**
         * Shortcode used to display slideshow
         *
         * @param array $atts attributes for short code
         * @return string HTML output of the shortcode
         */
        public function register_shortcode($atts)
        {
            $atts = shortcode_atts(
                [
                    'id' => false,
                    'title' => false,
                    'restrict_to' => false,
                    'theme' => null,
                    'hide_on' => '', // Accepts desktop, laptop, tablet, smartphone
                ],
                $atts,
                'metaslider'
            );

            // Sanitize id attribute
            foreach ( $atts as $key => $value ) {
                if ( $key == 'id' ) {
                    // Make sure id is a number
                    $atts[$key] = (int) $value;
                }
            }

            // If no id and no title, exit here
            if (! $atts['id'] && ! $atts['title']) {
                return false;
            }

            // If there is a title, get the id from the title
            $id = $atts['id'];
            if ($atts['title']) {
                global $wpdb;

                // Run a custom query because get_page_by_title() includes "trash" posts
                // Also, be sure just to get 1 post, in case they have multiple
                $id = $wpdb->get_var(
                    $wpdb->prepare(
                        "
                            SELECT ID
                            FROM $wpdb->posts
                            WHERE post_title = %s
                            AND post_type = 'ml-slider'
                            AND post_status = 'publish'
                            LIMIT 1
                        ",
                        $atts['title']
                    )
                );

                // If no posts were returned, $id will be NULL
                if (is_null($id) || ! (bool)$atts['title']) {
                    return false;
                }
            }

            // handle [metaslider id=123 restrict_to=home]
            if ('home' === $atts['restrict_to'] && ! is_front_page()) {
                return false;
            }
            if ($atts['restrict_to'] && 'home' !== $atts['restrict_to'] && ! is_page($atts['restrict_to'])) {
                return false;
            }

            // Attempt to get the ml-slider post object
            $slider = get_post($id);
            // check the slideshow is published and the ID is correct
            if (! $slider || 'publish' !== $slider->post_status || 'ml-slider' !== $slider->post_type) {
                return "<!-- MetaSlider {$atts['id']} not found -->";
            }

            /* @since 3.94 - Check if we're using a custom theme with v2 version
             * in order to load it's base theme (aka core theme).
             * Resolve against the theme actually being requested for this render (an explicit
             * 'theme' attribute, e.g. from a preview override) rather than always the slideshow's
             * saved theme, or previewing a different theme than the one assigned would be ignored. */
            $requested_theme_id = $atts['theme'];

            if (is_null($requested_theme_id)) {
                $saved_theme = get_post_meta($id, 'metaslider_slideshow_theme', true);
                $requested_theme_id = isset($saved_theme['folder']) ? $saved_theme['folder'] : null;
            }

            if ($requested_theme_id && '_theme' === substr($requested_theme_id, 0, 6)) {
                $custom_themes = get_option('metaslider-themes');

                if (isset($custom_themes[$requested_theme_id]['version'])
                    && $custom_themes[$requested_theme_id]['version'] == 'v2') {
                    $atts['theme'] = $custom_themes[$requested_theme_id]['base'];
                }
            }

            // Set up the slideshow and load the slideshow theme
            $this->set_slider($id, $atts);
            MetaSlider_Themes::get_instance()->load_theme($id, $atts['theme']);

            $this->slider->enqueue_scripts();
            $slides_html = $this->slider->render_public_slides();

            // Run one page-wide force-print pass on wp_footer instead of per-call (see #2333, metaslider-pro#1448).
            static $registered = false;
            if (!$registered) {
                $registered = true;
                if (did_action('wp_footer')) {
                    // Already mid/post wp_footer - a hook added now could be skipped or never fire, so print now.
                    $this->force_print_pending_metaslider_assets();
                } else {
                    add_action('wp_footer', array($this, 'force_print_pending_metaslider_assets'), -9999);
                }
            }

            return $slides_html;
        }

        /**
         * Force-print any still-pending metaslider-family style/script handle.
         *
         * Runs once, as early into `wp_footer` as possible (see the shortcode
         * registration above), so it has the best chance of landing before
         * anything else can interfere with that later print pass.
         *
         * @since 3.113.0
         */
        public function force_print_pending_metaslider_assets()
        {
            $is_metaslider_handle = function ($handle) {
                return 0 === strpos($handle, 'metaslider');
            };

            $pending_styles = array_values(array_filter(wp_styles()->queue, $is_metaslider_handle));
            $pending_scripts = array_values(array_filter(wp_scripts()->queue, $is_metaslider_handle));

            // Engine handles carry an inline init script that can call into a slide-type library (e.g. video.js) - print those last.
            usort($pending_scripts, function ($a, $b) {
                return preg_match('/-slider$/', $a) - preg_match('/-slider$/', $b);
            });

            // do_items() directly, not wp_print_scripts(), to avoid re-firing the 'wp_print_scripts' action on every page.
            if ($pending_styles) {
                wp_styles()->do_items($pending_styles);
            }
            if ($pending_scripts) {
                wp_scripts()->do_items($pending_scripts);
            }
        }

        /**
         * Shortcode used to hide elements on devices
         * @since 3.97
        */
        public function metaslider_hide_shortcode($atts, $content = null) {
            $atts = shortcode_atts(['devices' => ''], $atts);
            
            if (empty($content)) {
                return '';
            }

            $devices = preg_replace('/\s*,\s*/', ',', $atts['devices']);
            $device_classes = !empty($devices) ? 'hide-' . str_replace(',', ' hide-', $devices) : '';
        
            return '<div class="metaslider-hidden-content ' . esc_attr($device_classes) . '">' . $content . '</div>';
        }
        
        /**
         * Initialise translations
         */
        public function load_plugin_textdomain()
        {
            // First, unload textdomain - Based on https://core.trac.wordpress.org/ticket/34213#comment:26
            unload_textdomain('ml-slider');

            // Call the core translations from plugins languages/ folder
            if (file_exists(METASLIDER_PATH . 'languages/' . 'ml-slider' . '-' . get_locale() . '.mo')) {
                load_textdomain(
                    'ml-slider',
                    METASLIDER_PATH . 'languages/' . 'ml-slider' . '-' . get_locale() . '.mo'
                );
            }
        }

        /**
         * Check our WordPress installation is compatible with MetaSlider
         *
         * @param int $slideshow_id The current slideshow ID
         */
        public function do_system_check($slideshow_id)
        {
            $systemCheck = new MetaSliderSystemCheck($slideshow_id);
            $systemCheck->check();
        }

        /**
         * Update the tab options in the media manager
         *
         * @param array $strings Array of settings for custom media tabs
         * @return array
         */
        public function custom_media_uploader_tabs($strings)
        {
            // update strings
            if ((isset($_GET['page']) && $_GET['page'] == 'metaslider')) {
                $strings['insertMediaTitle'] = __("Image", "ml-slider");
                $strings['insertIntoPost'] = __("Add to slideshow", "ml-slider");

                // remove options
                $strings_to_remove = array(
                    'createVideoPlaylistTitle',
                    'createGalleryTitle',
                    'insertFromUrlTitle',
                    'createPlaylistTitle'
                );

                foreach ($strings_to_remove as $string) {
                    if (isset($strings[$string])) {
                        unset($strings[$string]);
                    }
                }
            }

            return $strings;
        }


        /**
         * Add extra tabs to the default wordpress Media Manager iframe
         *
         * @param array $tabs existing media manager tabs]
         * @return array
         */
        public function custom_media_upload_tab_name($tabs)
        {
            $metaslider_tabs = array('post_feed', 'layer', 'youtube', 'vimeo', 'external_url', 'local_video', 'external_video', 'custom_html', 'tiktok', 'folder', 'post_images', 'woocommerce', 'background_color');

            // restrict our tab changes to the MetaSlider plugin page
            if ((isset($_GET['page']) && $_GET['page'] == 'metaslider') || (isset($_GET['tab']) && in_array(
                        $_GET['tab'],
                        $metaslider_tabs
                    ))) {
                $newtabs = array();

                if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                    $newtabs = array(
                        'woocommerce' => __("WooCommerce", "ml-slider"),
                        'vimeo' => __("Vimeo", "ml-slider"),
                        'youtube' => __("YouTube", "ml-slider"),
                        'tiktok' => __("TikTok", "ml-slider"),
                        'external_url' => __("External Image", "ml-slider"),
                        'external_video' => __("External Video", "ml-slider"),
                        'custom_html' => __("Custom HTML", "ml-slider"),
                        'background_color' => __("Background Color", "ml-slider"),
                        'folder' => __("Image Folder", "ml-slider"),
                        'post_images' => __("Post Images", "ml-slider"),
                        'post_feed' => __("Post Feed", "ml-slider"),
                        'layer' => __("Layer Slide", "ml-slider"),
                    );
                }

                if (isset($tabs['nextgen'])) {
                    unset($tabs['nextgen']);
                }


                if (is_array($tabs)) {
                    return array_merge($tabs, $newtabs);
                } else {
                    return $newtabs;
                }
            }

            return $tabs;
        }

        /**
         * Set the current slider
         *
         * @param int $id ID for slider
         * @param array $shortcode_settings Settings for slider
         */
        public function set_slider($id, $shortcode_settings = array())
        {
            $type = 'flex';

            if (isset($shortcode_settings['type'])) {
                $type = $shortcode_settings['type'];
            } elseif ($settings = get_post_meta($id, 'ml-slider_settings', true)) {
                if (is_array($settings) && isset($settings['type'])) {
                    $type = $settings['type'];
                }
            }

            if (! in_array($type, array('flex', 'coin', 'nivo', 'responsive'))) {
                $type = 'flex';
            }

            $this->slider = $this->load_slider($type, $id, $shortcode_settings);
        }


        /**
         * Create a new slider based on the sliders type setting
         *
         * @param string $type Type of slide
         * @param int $id ID of slide
         * @param string $shortcode_settings Shortcode settings
         * @return array
         */
        private function load_slider($type, $id, $shortcode_settings)
        {
            switch ($type) {
                case ('coin'):
                    return new MetaCoinSlider($id, $shortcode_settings);
                case ('flex'):
                    return new MetaFlexSlider($id, $shortcode_settings);
                case ('nivo'):
                    return new MetaNivoSlider($id, $shortcode_settings);
                case ('responsive'):
                    return new MetaResponsiveSlider($id, $shortcode_settings);
                default:
                    return new MetaFlexSlider($id, $shortcode_settings);
            }
        }

        /**
         * Update the slider
         *
         * @return string a JSON string with success or failure (and errors)
         * @deprecated 3.13.0 use the API
         *
         */
        public function update_slider()
        {
            return $this->api->save_slideshow(stripslashes_deep($_REQUEST));
        }

        /**
         * Delete a slide via ajax.
         *
         * @since 3.114.0 Only restores a slide the user can edit, in a slideshow they can edit
         *
         * @return string Returns the status of the request
         */
        public function ajax_undelete_slide()
        {
            if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                    sanitize_key($_REQUEST['_wpnonce']),
                    'metaslider_undelete_slide'
                )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }

            if (! isset($_POST['slide_id']) || ! isset($_POST['slider_id'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }

            $slide_id  = absint($_POST['slide_id']);
            $slider_id = absint($_POST['slider_id']);
            metaslider_verify_slideshow_for_ajax($slider_id);

            // A deleted legacy attachment slide has lost its slideshow term, so metaslider_is_slide() can't match it
            if ('attachment' === get_post_type($slide_id)) {
                if (! current_user_can('edit_post', $slide_id)) {
                    wp_send_json_error(esc_html__('Access denied', 'ml-slider'), 403);
                }
            } else {
                metaslider_verify_slide_for_ajax($slide_id);
            }

            $result = $this->undelete_slide($slide_id, $slider_id);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ), 409);
            }

            wp_send_json_success(array(
                'message' => __('The slide was successfully restored', 'ml-slider'),
            ), 200);
        }

        /**
         * Undeletes a slide.
         *
         * @since 3.115.0 Added $touch_slideshow
         *
         * @param int  $slide_id The ID of the slide
         * @param int  $slideshow_id The ID of the slideshow
         * @param bool $touch_slideshow Update the slideshow's modified date, a bulk action does it once instead
         * @return mixed
         */
        public function undelete_slide($slide_id, $slideshow_id, $touch_slideshow = true)
        {
            if ('ml-slide' === get_post_type($slide_id)) {
                // Touch the slideshow post type to update the modified date
                $touch_slideshow && wp_update_post(array('ID' => $slideshow_id));

                return wp_update_post(array(
                    'ID' => $slide_id,
                    'post_status' => 'publish'
                ),
                    new WP_Error(
                        'update_failed',
                        __('The attempt to restore the slide failed.', 'ml-slider'),
                        array('status' => 409)
                    ));
            }

            /*
            * Legacy: This removes the relationship between the slider and slide
            * This restores the relationship between a slide and slider.
            * If using a newer version, this relationship is never lost on delete.
            * NB: this covers when a 'ml-slide' was an attachment with meta
            */

            // Get the slider's term and apply it to the slide.
            $term = get_term_by('name', $slideshow_id, 'ml-slider');
            return wp_set_object_terms($slide_id, $term->term_id, 'ml-slider');
        }

        /**
         * Delete a slide via ajax.
         *
         * @since 3.114.0 Only deletes a slide the user can edit, in a slideshow they can edit
         */
        public function ajax_delete_slide()
        {
            if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                    sanitize_key($_REQUEST['_wpnonce']),
                    'metaslider_delete_slide'
                )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }

            if (! isset($_POST['slide_id']) || ! isset($_POST['slider_id'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }

            $slide_id  = absint($_POST['slide_id']);
            $slider_id = absint($_POST['slider_id']);
            metaslider_verify_slide_for_ajax($slide_id);
            metaslider_verify_slideshow_for_ajax($slider_id);

            $result = $this->delete_slide($slide_id, $slider_id);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ), 409);
            }

            wp_send_json_success(array(
                'message' => __('The slide was successfully trashed', 'ml-slider'),
            ), 200);
        }

        /**
         * Trash, restore or permanently delete several slides of one slideshow via ajax
         *
         * @since 3.115.0
         */
        public function ajax_bulk_slides()
        {
            $actions = array(
                'trash'   => 'metaslider_delete_slide',
                'restore' => 'metaslider_undelete_slide',
                'delete'  => 'metaslider_permanent_delete_slide',
            );
            $bulk_action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';

            if (! isset($actions[$bulk_action]) || ! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                    sanitize_key($_REQUEST['_wpnonce']),
                    $actions[$bulk_action]
                )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }

            if (! isset($_POST['slide_ids']) || ! isset($_POST['slider_id'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }

            $slider_id = absint($_POST['slider_id']);
            // A comma separated list, as 100s of separate fields can go over max_input_vars
            $slide_ids = array_unique(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['slide_ids']))))));
            metaslider_verify_slideshow_for_ajax($slider_id);

            // One page of slides at most, so the request can't run out of time
            if (count($slide_ids) > MetaSlider_Slide_Pagination::MAX_PER_PAGE) {
                wp_send_json_error(array(
                    /* translators: %s: most slides one bulk action can change */
                    'message' => sprintf(__('You can change up to %s slides at once.', 'ml-slider'), MetaSlider_Slide_Pagination::MAX_PER_PAGE),
                ), 400);
            }

            // Check every slide first, so a bad one doesn't leave the rest half done
            foreach ($slide_ids as $slide_id) {
                // A deleted legacy attachment slide has lost its slideshow term, so metaslider_is_slide() can't match it
                if ('restore' === $bulk_action && 'attachment' === get_post_type($slide_id)) {
                    if (! current_user_can('edit_post', $slide_id)) {
                        wp_send_json_error(esc_html__('Access denied', 'ml-slider'), 403);
                    }
                } else {
                    metaslider_verify_slide_for_ajax($slide_id);

                    if (! has_term((string) $slider_id, 'ml-slider', $slide_id)) {
                        wp_send_json_error(esc_html__('Bad request. This slide is not in this slideshow.', 'ml-slider'), 400);
                    }
                }

                // Only slides already in the trash can be deleted for good
                if ('delete' === $bulk_action && 'trash' !== get_post_status($slide_id)) {
                    wp_send_json_error(esc_html__('Bad request. This slide is not in the trash.', 'ml-slider'), 400);
                }
            }

            $done = array();
            foreach ($slide_ids as $slide_id) {
                if ('trash' === $bulk_action) {
                    $result = $this->delete_slide($slide_id, $slider_id, false);
                } elseif ('restore' === $bulk_action) {
                    $result = $this->undelete_slide($slide_id, $slider_id, false);
                } else {
                    // Only ml-slide posts get deleted, and wp_delete_post() returns false or null when it fails
                    $result = 'ml-slide' === get_post_type($slide_id) ? $this->permanent_delete_slide($slide_id) : false;
                    $result = $result ? $result : false;
                }

                if (! is_wp_error($result) && false !== $result) {
                    $done[] = $slide_id;
                }
            }

            if ($done && 'delete' !== $bulk_action) {
                wp_update_post(array('ID' => $slider_id));
            }

            if (count($done) !== count($slide_ids)) {
                wp_send_json_error(array(
                    'message' => __('Some slides could not be changed.', 'ml-slider'),
                    'done'    => $done,
                ), 409);
            }

            wp_send_json_success(array(
                'message' => __('The slides were changed', 'ml-slider'),
                'done'    => $done,
            ), 200);
        }

        /**
         * Delete a slide by either trashing it or for
         * legacy reasons removing the taxonomy relationship.
         *
         * @since 3.115.0 Added $touch_slideshow
         *
         * @param int  $slide_id The ID of the slide
         * @param int  $slideshow_id The ID of the slideshow
         * @param bool $touch_slideshow Update the slideshow's modified date, a bulk action does it once instead
         * @return mixed Will return the terms or WP_Error
         */
        public function delete_slide($slide_id, $slideshow_id, $touch_slideshow = true)
        {
            if ('ml-slide' === get_post_type($slide_id)) {
                // Touch the slideshow post type to update the modified date
                $touch_slideshow && wp_update_post(array('ID' => $slideshow_id));

                return wp_update_post(array(
                    'ID' => $slide_id,
                    'post_status' => 'trash'
                ), new WP_Error('update_failed', 'The attempt to delete the slide failed.', array('status' => 409)));
            }

            /*
            * Legacy: This removes the relationship between the slider and slide
            * A slider with ID 216 might have a term_id of 7
            * A slide with ID 217 could have a term_taxonomy_id of 7
            * Multiple slides would have this term_taxonomy_id of 7
            * NB: this covers when a 'ml-slide' was an attachment with meta
            */

            // This returns the term_taxonomy_id (7 from example)
            $current_terms = wp_get_object_terms($slide_id, 'ml-slider', array('fields' => 'ids'));

            // This returns the term object, named after the slider ID
            // The $term->term_id would be 7 in the example above
            // It also includes the count of slides attached to the slider
            $term = get_term_by('name', $slideshow_id, 'ml-slider');

            // I'm not sure why this is here. It seems this is only useful if
            // a slide was attached to multiple sliders. A slide should only
            // have one $current_terms (7 above)
            $new_terms = array();
            foreach ($current_terms as $current_term) {
                if ($current_term != $term->term_id) {
                    $new_terms[] = absint($current_term);
                }
            }

            // This only works becasue $new_terms is an empty array,
            // which deletes the relationship. I'm leaving the loop above
            // in case it's here for some legacy reason I'm unaware of.
            return wp_set_object_terms($slide_id, $new_terms, 'ml-slider');
        }


        /**
         * Delete a slider (send it to trash)
         *
         * @return string - the json response from the API
         * @deprecated 3.11.0 use the API
         *
         */
        public function delete_slider()
        {
            return $this->api->delete_slideshow($_REQUEST);
        }


        /**
         * Permanently delete a slide via ajax.
         *
         * @since 3.114.0 Only deletes a slide the user can edit
         */
        public function ajax_permanent_delete_slide()
        {
            if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                    sanitize_key($_REQUEST['_wpnonce']),
                    'metaslider_permanent_delete_slide'
                )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }

            if (! isset($_POST['slide_id'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }

            $slide_id = absint($_POST['slide_id']);
            metaslider_verify_slide_for_ajax($slide_id);

            $result = $this->permanent_delete_slide($slide_id);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ), 409);
            }

            wp_send_json_success(array(
                'message' => __('The slide was permanently deleted', 'ml-slider'),
            ), 200);
        }

        /**
         * Delete a slide by either trashing it or for
         * legacy reasons removing the taxonomy relationship.
         *
         * @param int $slide_id The ID of the slide
         * @param int $slideshow_id The ID of the slideshow
         * @return mixed Will return the terms or WP_Error
         */
        public function permanent_delete_slide($slide_id)
        {
            if ('ml-slide' === get_post_type($slide_id)) {
                return wp_delete_post($slide_id, true);
            }
        }

        /**
         * Switch view
         *
         * @deprecated 3.110 - No longer used. The view switcher UI was removed.
         * @return null
         */
        public function switch_view()
        {
            global $user_ID;

            if (! isset($_GET['view'])) {
                return;
            }

            $view = sanitize_key($_GET['view']);

            $allowed_views = array('tabs', 'dropdown');

            if (! in_array($view, $allowed_views)) {
                return;
            }

            delete_user_meta($user_ID, "metaslider_view");

            if ($view == 'dropdown') {
                add_user_meta($user_ID, "metaslider_view", "dropdown");
            }

            wp_safe_redirect(admin_url("admin.php?page=metaslider"));
            exit;
        }

        /**
         * Create a new slider
         */
        public function create_slider()
        {
            check_admin_referer('metaslider_create_slider');
            $capability = apply_filters('metaslider_capability', self::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                return;
            }

            $id = MetaSlider_Slideshows::create();

            wp_safe_redirect(esc_url_raw(admin_url("admin.php?page=metaslider&id={$id}")));
            exit;
        }

        /**
         * Find a single slider ID. For example, last edited, or first published.
         *
         * @param string $orderby field to order.
         * @param string $order direction (ASC or DESC).
         * @return int slider ID.
         */
        private function find_slider($orderby, $order)
        {
            $args = array(
                'force_no_custom_order' => true,
                'post_type' => 'ml-slider',
                'num_posts' => 1,
                'post_status' => 'publish',
                'suppress_filters' => 1, // wpml, ignore language filter
                'orderby' => $orderby,
                'order' => $order
            );

            $the_query = new WP_Query($args);

            while ($the_query->have_posts()) {
                $the_query->the_post();
                return $the_query->post->ID;
            }

            wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query

            return false;
        }


        /**
         * Get sliders. Returns a nicely formatted array of currently
         * published sliders.
         *
         * @param string $sort_key Specified sort key
         * @return array all published sliders
         */
        public function all_meta_sliders($sort_key = 'date')
        {
            $sliders = array();

            // list the tabs
            $args = array(
                'post_type' => 'ml-slider',
                'post_status' => 'publish',
                'orderby' => $sort_key,
                'suppress_filters' => 1, // wpml, ignore language filter
                'order' => 'ASC',
                // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
                'posts_per_page' => -1
            );

            $args = apply_filters('metaslider_all_meta_sliders_args', $args);

            // WP_Query causes issues with other plugins using admin_footer to insert scripts
            // use get_posts instead
            $all_sliders = get_posts($args);

            foreach ($all_sliders as $slideshow) {
                $active = $this->slider && ($this->slider->id == $slideshow->ID) ? true : false;

                $sliders[] = array(
                    'active' => $active,
                    'title' => $slideshow->post_title,
                    'id' => $slideshow->ID
                );
            }

            return $sliders;
        }

        /**
         * Compare array values
         *
         * @param array $elem1 The first element to comapre
         * @param array $elem2 The second element to comapr
         * @return int
         */
        private function compare_elems($elem1, $elem2)
        {
            if ($elem1['priority'] == $elem2['priority']) {
                return 0;
            }
            return $elem1['priority'] > $elem2['priority'] ? 1 : -1;
        }


        /**
         * Building setting rows
         *
         * @since 3.114.0 Escapes extra attribute names and values
         *
         * @param array $settings array of fields to render
         * @return string
         */
        public function build_settings_rows($settings)
        {
            // order the fields by priority
            uasort($settings, array($this, "compare_elems"));
            $output = "";

            /*
                Hide legacy settings if:
                - $global_settings['legacy'] doesn't exist
                - $global_settings['legacy'] = true
                - all slides use FlexSlider

                Show legacy settings if:
                - $global_settings['legacy'] = false
                - one or more doesn't use flexslider
            */

            $global_settings = metaslider_global_settings();
            $slideshow = new MetaSlider_Slideshows();
            $count_sliders = $slideshow->get_legacy_slideshows();
            $new_install = get_option('metaslider_new_user');

            if ((isset($global_settings['legacy']) && $global_settings['legacy'] === false) || $count_sliders !== 0) {
                $is_legacy_disabled = false;
            } else {
                $is_legacy_disabled = (
                    !isset($global_settings['legacy']) ||
                    $global_settings['legacy'] === true ||
                    $count_sliders === 0 ||
                    (isset($new_install)  && 'new' == $new_install)
                );
            }

            // loop through the array and build the settings HTML
            foreach ($settings as $id => $row) {
                $helptext       = isset($row['helptext']) ? htmlentities2($row['helptext']) : '';
                $dependencies   = '';
                
                if ( isset( $row['dependencies'] ) ) {
                    $json = json_encode( $row['dependencies'] );
                    $dependencies = htmlspecialchars( $json, ENT_QUOTES, 'UTF-8' );
                    $dependencies = ' data-dependencies="' . $dependencies . '"';
                }

                $extra_attrs = '';
                if (isset($row['extra_attrs']) && is_array($row['extra_attrs'])) {
                    foreach ($row['extra_attrs'] as $x_attr => $x_value) {
                        $extra_attrs .= ' ' . esc_attr($x_attr) . '="' . esc_attr($x_value) . '"';
                    }
                }

                $after = '';
                if (isset($row['after'])) {
                    $after = '<span class="">' . $row['after'] . '</span>';
                }

                // Help text is only a hover tooltip, so also give it to screen readers
                $describedby = '';
                if ('' !== $helptext) {
                    $help_id = 'ms-help-' . $id;
                    $describedby = ' aria-describedby="' . esc_attr($help_id) . '"';
                    $after .= '<span class="screen-reader-text" id="' . esc_attr($help_id) . '">' . esc_html(wp_strip_all_tags(html_entity_decode($helptext, ENT_QUOTES, 'UTF-8'))) . '</span>';
                }
                
                $hide_legacy_row = isset( $row['is_legacy'] ) && $row['is_legacy'] ? true : false;
                $hide_legacy = $is_legacy_disabled && $hide_legacy_row;

                switch ($row['type']) {
                    // checkbox input type
                    case 'checkbox':
                        if (!$hide_legacy) {
                            $disabled = isset( $row['addon_required'] ) && $row['addon_required'] 
                                ? ' disabled="disabled"' : ''; // @TODO - Check why this attribute is removed on client
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td>';
                            $output .= '<div class="ms-switch-button">
                                <label>
                                    <input type="checkbox" name="settings[' . esc_attr($id) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' ' . esc_attr(
                                        $row["checked"]
                                    ) . ' class="' . esc_attr($row["class"]) . '"' . 
                                    $dependencies . 
                                    $disabled . '/>
                                    <span></span>
                                </label>
                            </div>';
                            $output .= $after;
                            $output .= '</td></tr>';
                        }
                        break;

                    // navigation row
                    case 'radio':
                        if (!$hide_legacy) {
                            $navigation_row = '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td><ul role="radiogroup" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . '>';
                            foreach ($row['options'] as $option_name => $option_value) {
                                $checked = checked($option_name, $row['value'], false);
                                $class = isset($option_value['class']) ? $option_value['class'] : "";
                                $navigation_row .= '<li><label><input type="radio" name="settings[' . esc_attr(
                                        $id
                                    ) . ']" value="' . esc_attr(
                                        $option_name
                                    ) . '" ' . $checked . ' class="radio ' . esc_attr($class) . '"/>' . esc_html(
                                        $option_value["label"]
                                    ) . '</label></li>';
                            }
                            $navigation_row .= '</ul>';
                            $navigation_row .= $after;
                            $navigation_row .= '</td></tr>';
                            $output .= apply_filters('metaslider_navigation_options', $navigation_row, $this->slider);
                        }
                        break;

                    // header row - @deprecated since 3.101
                    case 'highlight':

                        $output .= '<tr class="' . esc_attr(
                            $row["type"]
                        ) . ' ' . esc_attr($id) . '"><td colspan="2">' . esc_html(
                                $row["value"]
                            ) . $after . '</td></tr>';
                        break;

                    // slideshow select row
                    case 'slider-lib':
                        if ($count_sliders != 0) {
                            $link = esc_url('https://www.metaslider.com/docs/legacy-slideshow-options/');
                            $output .= '<div class="notice notice-success ml-legacy-notice ml-move-notice"><p>' . 
                                wp_kses_post(
                                    sprintf(
                                        /* translators: %s: help page URL */
                                        __('Please consider moving your slides to <b>FlexSlider</b>. We\'re adding all new MetaSlider Slideshow features to this option. <a href="%s">Find out more</a>.', 'ml-slider'),
                                        $link
                                    )
                                ) . 
                            '</p></div>';
                        }
                        $output .= '<div class="ms-slider-libraries ' . esc_attr($row['type']) . '" style="' . ($hide_legacy ? esc_attr('display: none;') : '') . '">';
                        $output .= '<div class="slider-lib-row">';
                            foreach ($row['options'] as $option_name => $option_value) {
                                $checked = checked($option_name, $row['value'], false);
                                $output .= '<input class="select-slider" id="' . esc_attr(
                                        $option_name
                                    ) . '" rel="' . esc_attr(
                                        $option_name
                                    ) . '" type="radio" name="settings[type]" value="' . esc_attr(
                                        $option_name
                                    ) . '" ' . $checked . '  />'
                                    . '<label for="' . esc_attr($option_name) . '">' . esc_html(
                                        $option_value['label']
                                    ) . '</label>';
                            }
                        $output .= $after;
                        $output .= '</div></div>';
                        break;

                    // number input type
                    case 'number':
                        if (!$hide_legacy) {
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td class="flex items-center justify-start"><input class="option ' . esc_attr(
                                    $row["class"]
                                ) . ' ' . esc_attr($id) . ' w-20" type="number" min="' . esc_attr(
                                    $row["min"]
                                ) . '" max="' . esc_attr($row["max"]) . '" step="' . esc_attr(
                                    $row["step"]
                                ) . '" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' name="settings[' . esc_attr($id) . ']" value="' . esc_attr(
                                    $row["value"]
                                ) . '" /><span class="text-base ml-1 rtl:ml-0 rtl:mr-1">' . '</span>';
                            $output .= $after;
                            $output .= '</td></tr>';
                        }
                        break;

                    // select drop down
                    case 'select':
                    case 'navigation':
                        $output .= '<tr class="' . esc_attr(
                                $row["type"]
                            ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                $row["label"]
                            ) . '</td><td><select class="option ' . esc_attr($row["class"]) . ' ' . esc_attr(
                                $id
                            ) . ' width w-40" name="settings[' . esc_attr($id) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby .
                                $dependencies . $extra_attrs . '>';
                        foreach ($row['options'] as $option_name => $option_value) {
                            $selected = selected($option_name, $row['value'], false);
                            $disabled = isset( $option_value['addon_required'] ) && $option_value['addon_required'] 
                                        ? ' disabled="disabled"' : '';
                            $legacy_option_value = isset( $option_value['is_legacy'] ) && $option_value['is_legacy'] ? true : false;
                            $hide_legacy_option_value = $is_legacy_disabled && $legacy_option_value;

                            if (!$hide_legacy_option_value) {
                                $output .= sprintf(
                                    '<option class="%s" value="%s" %s %s>%s</option>',
                                    isset($option_value['class']) ? esc_attr($option_value['class']) : '',
                                    esc_attr($option_name),
                                    $selected,
                                    $disabled,
                                    esc_html($option_value['label'])
                                );
                            }
                        }
                        $output .= '</select>';
                        $output .= $after;
                        $output .= '</td></tr>';
                        break;

                    // theme drop down
                    case 'theme':
                        $output .= '<tr class="' . esc_attr(
                                $row["type"]
                            ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                $row["label"]
                            ) . '</td><td><select class="option ' . esc_attr($row["class"]) . ' ' . esc_attr(
                                $id
                            ) . '" name="settings[' . esc_attr($id) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . '>';
                        $themes = "";
                        foreach ($row['options'] as $option_name => $option_value) {
                            $selected = selected($option_name, $row['value'], false);
                            $themes .= '<option class="' . esc_attr($option_value["class"]) . '" value="' . esc_attr(
                                    $option_name
                                ) . '" ' . $selected . '>' . esc_html($option_value["label"]) . '</option>';
                        }
                        $output .= apply_filters(
                            'metaslider_get_available_themes',
                            $themes,
                            $this->slider->get_setting('theme')
                        );
                        $output .= '</select>';
                        $output .= $after;
                        $output .= '</td></tr>';
                        break;

                    // text input type
                    case 'text':
                        if (!$hide_legacy) {
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td class="flex items-center justify-start"><input class="option ' . esc_attr(
                                    $row["class"]
                                ) . ' ' . esc_attr(
                                    $id
                                ) . ' width w-40" type="text" autocomplete="off" data-lpignore="true" name="settings[' . esc_attr(
                                    $id
                                ) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' value="' . esc_attr($row["value"]) . '" />';
                            $output .= $after;
                            $output .= '</td></tr>';
                        }
                        break;

                    // text input type
                    case 'textarea':
                        if (!$hide_legacy) {
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr(
                                    $helptext
                                ) . '" colspan="2">' . esc_html(
                                    $row["label"]
                                ) . '</td></tr><tr><td colspan="2"><textarea class="option ' . esc_attr(
                                    $row["class"]
                                ) . ' ' . esc_attr($id) . '" name="settings[' . esc_attr($id) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' />' . esc_html(
                                    $row["value"]
                                ) . '</textarea>';
                            $output .= $after;
                            $output .= '</td></tr>';
                        }
                        break;

                    // text input type
                    case 'title':
                        $output .= '<tr class="' . esc_attr(
                                $row["type"]
                            ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                $row["label"]
                            ) . '</td><td><input class="option ' . esc_attr($row["class"]) . ' ' . esc_attr(
                                $id
                            ) . '" type="text" autocomplete="off" data-lpignore="true" name="' . esc_attr(
                                $id
                            ) . '" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' value="' . esc_attr($row["value"]) . '" />';
                        $output .= $after;
                        $output .= '</td></tr>';
                        break;

                    //mobile settings icons
                    case 'mobile':
                        $output .= '<tr class="' . esc_attr($row["type"]) .'">
                            <td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html( $row["label"]) . '</td>
                            <td>';
                        foreach ($row['options'] as $option_name => $option_value) {
                            $output .= '<span class="mobile-checkbox-wrap">';
                            $output .= '<input type="checkbox" name="settings[' . esc_attr($id) . '_' . esc_attr($option_name) . ']" ' . esc_attr($option_value["checked"]) . ' class="mobile-checkbox tipsy-tooltip-top" title="' . esc_attr($option_value["helptext"]) . '" aria-label="' . esc_attr($row["label"] . ' ' . metaslider_device_label($option_name)) . '"' . $describedby . ' />';
                            $output .= '<span class="dashicons ' . esc_attr( 'dashicons-' . $option_name ) . '"></span>';
                            $output .= '</span>';
                        }
                        $output .= $after;
                        $output .= '</td></tr>';
                        break;

                    //mobile settings icons, number input instead of checkbox
                    case 'mobile_number':
                        $output .= '<tr class="' . esc_attr($row["type"]) .'">
                            <td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html( $row["label"]) . '</td>
                            <td>';
                        foreach ($row['options'] as $option_name => $option_value) {
                            $output .= '<span class="mobile-number-wrap">';
                            $output .= '<span class="dashicons ' . esc_attr( 'dashicons-' . $option_name ) . ' tipsy-tooltip-top" title="' . esc_attr($option_value["helptext"]) . '"></span>';
                            $output .= '<input type="number" min="0" step="1" name="settings[' . esc_attr($id) . '_' . esc_attr($option_name) . ']" value="' . esc_attr($option_value["value"]) . '" class="mobile-number tipsy-tooltip-top" title="' . esc_attr($option_value["helptext"]) . '" aria-label="' . esc_attr($row["label"] . ' ' . metaslider_device_label($option_name)) . '"' . $describedby . ' />';
                            $output .= '</span>';
                        }
                        $output .= $after;
                        $output .= '</td></tr>';
                        break;
                    case 'cssprops':
                        if (!$hide_legacy) {
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td class="flex items-center justify-start">';

                            foreach ($row['options'] as $option_name => $option_value) {
                                $output .= '<span class="css-prop-wrap">';
                                $output .= '<span>' . esc_html($option_value["label"]) . '</span>';
                                $output .= '<input type="number" min="0" step="1" name="settings[' . 
                                    esc_attr($id) . '_' . esc_attr($option_name) . ']" value="' . 
                                    esc_attr($option_value["value"]) . '" class="mr-1" aria-label="' .
                                    esc_attr($row["label"] . ' ' . $option_value["label"]) . '"' . $describedby . ' />';
                                $output .= '</span>';
                            }
                            
                            $output .= '<span class="mt-4">' . $after . '</span>';
                            $output .= '</td></tr>';
                        }
                        break;
                    case 'color':
                        if (!$hide_legacy) {
                            $output .= '<tr class="' . esc_attr(
                                    $row["type"]
                                ) . '"><td class="tipsy-tooltip" title="' . esc_attr($helptext) . '">' . esc_html(
                                    $row["label"]
                                ) . '</td><td class="flex items-center justify-start"><div class="ms-color-tooltip-wrapper"><input class="option ' . esc_attr(
                                    $row["class"]
                                ) . ' ' . esc_attr(
                                    $id
                                ) . ' colorpicker" type="text" data-alpha-enabled="true" name="settings[' . esc_attr(
                                    $id
                                ) . ']" aria-label="' . esc_attr($row["label"]) . '"' . $describedby . ' value="' . esc_attr($row["value"]) . '" /></div>';
                            $output .= $after;
                            $output .= '</td></tr>';
                        }
                        break;
                    case 'html':
                        $output .= '<tr class="' . esc_attr(
                                $row["type"]
                            ) . ( ! $row["visible"] ? ' ms-hidden-by-default' : '' ) . '" id="' . esc_attr(
                                $row["id"]
                            ) . '" style="' . (
                                ! $row["visible"] ? 'display:none' : ''
                            ) . '"><td colspan="2">' .
                            $row["content"] . '</td></tr>';
                        break;
                }
            }
            return $output;
        }


        /**
         * Return an indexed array of all easing options
         *
         * @return array
         */
        private function get_easing_options()
        {
            $options = array(
                'linear',
                'swing',
                'jswing',
                'easeInQuad',
                'easeOutQuad',
                'easeInOutQuad',
                'easeInCubic',
                'easeOutCubic',
                'easeInOutCubic',
                'easeInQuart',
                'easeOutQuart',
                'easeInOutQuart',
                'easeInQuint',
                'easeOutQuint',
                'easeInOutQuint',
                'easeInSine',
                'easeOutSine',
                'easeInOutSine',
                'easeInExpo',
                'easeOutExpo',
                'easeInOutExpo',
                'easeInCirc',
                'easeOutCirc',
                'easeInOutCirc',
                'easeInElastic',
                'easeOutElastic',
                'easeInOutElastic',
                'easeInBack',
                'easeOutBack',
                'easeInOutBack',
                'easeInBounce',
                'easeOutBounce',
                'easeInOutBounce'
            );
            $output = array();

            foreach ($options as $option) {
                $output[$option] = array(
                    'label' => ucfirst(preg_replace('/(\w+)([A-Z])/U', '\\1 \\2', $option)),
                    'class' => ''
                );
            }

            return $output;
        }

        /**
         * Return the users saved view preference.
         */
        public function get_view()
        {
            global $user_ID;

            if (get_user_meta($user_ID, "metaslider_view", true)) {
                return get_user_meta($user_ID, "metaslider_view", true);
            }

            return 'tabs';
        }

        public function get_global_settings() {
            return metaslider_global_settings();
        }

        /**
         * Render the admin page (tabs, slides, settings)
         *
         * @since 3.115.0 Only builds the current page of slides
         * @since 3.115.0 Shows the bulk actions bar for slides
         */
        public function render_admin_page()
        {
            // Default to the most recently modified slider
            // @TODO - Maybe we don't need this anymore?
            $slider_id = $this->find_slider('modified', 'DESC');

            // If the id parameter exists, post is ml-slider and is published, verify and use that.
            if (isset($_REQUEST['id']) && $id = (int)$_REQUEST['id']) {
                if (in_array(get_post_status( $id ), array('publish', 'inherit'))) {
                    $slider_id = $id;
                }
            }

            // "Set the slider"
            // TODO figure out what this does and if it can be better stated
            // Perhaps maybe "apply_settings()" or something.
            // Only build one page of slides, so slideshows with 100s of slides load fast (beta, off by default)
            $slide_pagination = null;
            $global_settings  = metaslider_global_settings();
            if ($slider_id && ! empty($global_settings['slidePagination'])) {
                $slide_pagination = new MetaSlider_Slide_Pagination($slider_id);
                $slide_pagination->build(function () use ($slider_id) {
                    $this->set_slider($slider_id);
                });
            } elseif ($slider_id) {
                $this->set_slider($slider_id);
            }

            $slider_id = $this->slider ? $this->slider->id : 0;

            $this->do_system_check($slider_id);

            if (metaslider_user_is_ready_for_notices()) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $this->notices->do_notice(false, 'header', true);
            }

            // Get the current theme if set
            $theme = metaslider_themes::get_instance()->get_current_theme($slider_id);
            if (is_wp_error($theme)) {
                $theme = false;
            }
            if (is_array($theme)) {
                unset($theme['images']);
            }
            $theme_id = isset($theme['folder']) ? $theme['folder'] : false; ?>
            <div id="metaslider-ui" class="metaslider metaslider-ui block min-h-screen p-0 pb-24 bg-gray-lightest">
                <?php
                $slider_settings = get_post_meta($slider_id, 'ml-slider_settings', true);
                $tour_position = get_option('metaslider_tour_cancelled_on');
                // Off by default. Force it on to re-test the opt-in popup regardless of dismissal/opt-in state, e.g.
                // from wp-config.php: add_filter('metaslider_always_show_optin_notice', '__return_true');
                $show_optin = apply_filters('metaslider_always_show_optin_notice', false) || (
                    // A new flag, so users who answered the old opt-in prompt are asked once more
                    ! MetaSlider_Email_Collection::site_is_optin() && ! get_user_option('metaslider_email_signup_status')
                );
                $campaign = MetaSlider_Campaigns::for_editor_page($slider_id, $show_optin);
                ?>

                <metaslider
                        :id='<?php
                        echo esc_attr($slider_id); ?>'
                        v-bind:settings='<?php
                        echo esc_attr(json_encode($slider_settings)); ?>'
                        tour-status="<?php
                        echo $tour_position ? esc_attr($tour_position) : false ?>"
                        show-opt-in="<?php
                        echo $show_optin ? 1 : ''; ?>"
                        v-bind:campaign='<?php
                        // HEX flags so entities in the campaign can't decode back into markup inside this attribute
                        echo esc_attr(wp_json_encode($campaign, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>'
                        inline-template>
                <span>
                <form @submit.prevent="" @keydown.enter.prevent="" autocomplete="off" id="ms-form-settings"
                      accept-charset="UTF-8" action="<?php
                echo esc_url(admin_url('admin-post.php')); ?>" method="post" :class="{ 'respect-ie11': isIE11 }">

                    <?php
                    include METASLIDER_PATH . "admin/views/pages/parts/toolbar.php"; ?>

                    <div class="container px-6">
                    <?php

                    // If there is no slideshow, show the start page and close out
                    if (! $this->slider) {
                        include METASLIDER_PATH . "admin/views/pages/start.php";
                        echo '</form><metaslider-utility-modal></metaslider-utility-modal></span></metaslider>';
                        return;
                    } ?>
                    <div v-if="current && current.hasOwnProperty('id')" id='poststuff'
                         class="metaslider-inner wp-clearfix">
                         <?php
                            if (isset($_REQUEST['action']) && $_REQUEST['action'] == 'permanent') {
                                echo '<div class="updated below-h2" id="message"><p>' . esc_html__( 'Slide permanently deleted.', 'ml-slider'). '</p></div>';
                            }
                            if (isset($_REQUEST['action']) && $_REQUEST['action'] == 'restore') {
                                echo '<div class="updated below-h2" id="message"><p>' . esc_html__( 'Slide restored.', 'ml-slider'). '</p></div>';
                            }
                         ?>
                        <div class="my-6">
                            <?php
                            if (metaslider_viewing_trashed_slides($this->slider->id)) {
                                // If they are on the trash page, show them
                                ?>
                                <h1 class="-ml-4 h-16 pl-4 pr-12 text-2xl font-light rounded-none shadow-none bg-transparent border-0 border-l-4 border-transparent hover:border-gray-light hover:bg-white focus:bg-white focus:shadow-sm focus:border-gray-light rtl:border-l-0 rtl:border-r-0 rtl:ml-0 rtl:-mr-4 rtl:pl-12 rtl:pr-4"
                                    style="line-height: 2.7em;">
                                    <?php 
                                    printf(
                                        '%s (%s)',
                                        esc_html( get_the_title( $this->slider->id ) ),
                                        esc_html__( 'Trashed Slides', 'ml-slider' )
                                    ); 
                                    ?>
                                </h1>
                                <?php
                            } else { ?>
                                <metaslider-title></metaslider-title>
                            <?php
                            } ?>
                        </div>

                        <div id='post-body' class='ms-edit-slideshow -mx-4 metabox-holder<?php
                        echo $this->slider && metaslider_viewing_trashed_slides( $this->slider->id )
                            ? ' ms-edit-slideshow--trashed-slides' : '';
                        ?>'>

                            <?php if ( ! metaslider_viewing_trashed_slides( $this->slider->id ) ) : ?>
                            <div id="ms-slide-sidebar" class="ms-slide-sidebar">
                                <button type="button" id="ms-slide-reorder-toggle" class="ms-sidebar-toggle-tab" title="<?php esc_attr_e( 'Toggle slide reorder panel', 'ml-slider' ); ?>" aria-label="<?php esc_attr_e( 'Toggle slide reorder panel', 'ml-slider' ); ?>" aria-expanded="false" aria-controls="ms-slide-sidebar-list">
                                    <span class="dashicons dashicons-menu-alt3" aria-hidden="true"></span>
                                </button>
                                <ul id="ms-slide-sidebar-list"></ul>
                            </div>
                            <?php endif; ?>

                            <metaslider-slide-viewer inline-template>

                                <div class="left mx-4 mb-4">

                                    <?php
                                    do_action("metaslider_admin_table_before", $this->slider->id); ?>

                                    <?php if ( ! empty( $global_settings['bulkTrashSlides'] ) ) : ?>
                                    <metaslider-bulk-trash :trash-view="<?php echo metaslider_viewing_trashed_slides( $this->slider->id ) ? 'true' : 'false'; ?>" :max="<?php echo (int) MetaSlider_Slide_Pagination::MAX_PER_PAGE; ?>"></metaslider-bulk-trash>
                                    <?php endif; ?>

                                    <metaslider-slide-pagination position="top"></metaslider-slide-pagination>

                                    <table id="metaslider-slides-list"
                                           class="widefat sortable metaslider-slides-container table-fixed"<?php
                                           foreach ( $slide_pagination ? $slide_pagination->to_array() : array() as $key => $value ) {
                                               echo ' data-' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
                                           } ?>>
                                        <tbody>
                                            <?php
                                            $this->slider->render_admin_slides(); ?>
                                        </tbody>
                                    </table>

                                    <metaslider-slide-pagination position="bottom"></metaslider-slide-pagination>

                                    <?php
                                    do_action("metaslider_admin_table_after", $this->slider->id); ?>

                                </div>

                            </metaslider-slide-viewer>

                                <div class='right mx-4'>
                                <?php
                                if (metaslider_viewing_trashed_slides($this->slider->id)) {
                                    // Show a notice explaining the trash?>
                                    <div class="ms-postbox trashed-notice">
                                        <div class="notice-info">
                                            <p><?php
                                            printf(
                                                /* translators: %s: number of days */
                                                esc_html__(
                                                    'You are viewing slides that have been trashed, which will be automatically deleted in %s days.',
                                                    'ml-slider'
                                                ),
                                                esc_html(EMPTY_TRASH_DAYS)
                                            ); ?></p>
                                            <p class="mb-0">
                                                <a href="<?php echo esc_url(
                                                        admin_url( "admin.php?page=metaslider&id={$this->slider->id}" )
                                                    ) ?>" class="button button-secondary">
                                                    <?php esc_html_e( 'Return to Published Slides', 'ml-slider' ) ?>
                                                </a>
                                            </p>
                                            <?php
                                            // TODO this is a temp fix to avoid a compatability check in pro
                                            echo "<input type='checkbox' style='display:none;' checked class='select-slider' rel='flex'></inpu>"; ?>
                                        </div>
                                    </div>
                                    <?php
                                } else {
                            ?>
                                    <metaslider-settings-viewer inline-template>
                                        <div>
                                            <div id="metaslider_configuration">
                                                <?php
                                                include METASLIDER_PATH . "admin/views/pages/parts/slider-settings.php";
                                                ?>
                                            </div>
                                        </div>
                                    </metaslider-settings-viewer>
                                    <div class="ms-delete-save">
                                        <a @click.prevent="deleteSlideshow($event)" data-nonce="<?php 
                                            echo esc_attr(wp_create_nonce('metaslider_delete_slider')) ?>" class='ms-delete-slideshow' href='#'><?php
                                            esc_html_e('Move slideshow to trash', 'ml-slider'); ?>
                                        </a>
                                    </div>
                                    </div>
                                <?php
                                } ?>
                        </div>
                    </div>
                </div>
            </form>
            <metaslider-preview
                    slideshow-id="<?php
                    echo esc_attr($this->slider->id); ?>"
                    theme-identifier="<?php
                    echo esc_attr($theme_id); ?>"
                    :showButton="false"></metaslider-preview>
            <metaslider-import-module></metaslider-import-module>
            <metaslider-utility-modal></metaslider-utility-modal>
            <?php
            do_action('metaslider_add_external_components'); ?>
            </span>
                </metaslider>
            </div>
            <?php
        }

        /**
         * Append the 'Add Slideshow' button to selected admin pages (classic editor)
         * Uses the media_buttons filter
         */
        public function insert_metaslider_button()
        {
            $capability = apply_filters('metaslider_capability', self::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                return;
            }

            global $pagenow;
            if (! in_array($pagenow, array('post.php', 'page.php', 'post-new.php', 'post-edit.php'))) {
                return;
            }

            if (
                (defined('ELEMENTOR_VERSION') && \Elementor\Plugin::$instance->editor->is_edit_mode()) ||
                (isset($_GET['action']) && $_GET['action'] === 'elementor')
            ) {
                return;
            }

            printf(
                '
                <a href="#TB_inline?&width=783&inlineId=choose-meta-slider" class="thickbox button">
                    <span class="wp-media-buttons-icon"
                        style="background:url(%simages/metaslider_logo.png);background-repeat:no-repeat;background-position:left -2px;background-size: 20px;position: relative;margin-left:0;"></span>%s</a>',
                esc_url(METASLIDER_ADMIN_URL),
                esc_html__("Add slideshow", "ml-slider")
            );
        }

        /**
         * Append the 'Choose MetaSlider' thickbox content to the bottom of selected admin pages
         */
        public function admin_footer()
        {
            global $pagenow;

            // Only run in post/page creation and edit screens
            if (in_array($pagenow, array('post.php', 'page.php', 'post-new.php', 'post-edit.php'))) {
                $sliders = $this->all_meta_sliders('title'); ?>

                <script>
                    jQuery(document).ready(function () {
                        jQuery('#insertMetaSlider').on('click', function () {
                            var id = jQuery('#metaslider-select option:selected').val();
                            window.send_to_editor('[metaslider id=' + id + ']');
                            tb_remove();
                        })
                    });
                </script>

                <div id="choose-meta-slider" style="display: none;">
                    <div class="wrap">
                        <?php
                        if (count($sliders)) {
                            echo "<img src='" . esc_url(METASLIDER_ADMIN_URL .'images/metaslider_logo3.png' ) . "' style='width: 200px;display: block;margin: 0 auto;' alt='MetaSlider Slideshow'>";
                            echo "<p style='color:#29375b; font-size: 16px;text-align: center;'>" . esc_html_x(
                                    "Select slideshow to insert into post",
                                    'Keep the plugin name "MetaSlider Slideshow" when possible',
                                    "ml-slider"
                                ) . "</p>";
                            echo "<div style='margin:0 15%;width:70%;'><select id='metaslider-select' style='width:70%; height: 35px;'>";
                            echo "<option disabled=disabled>" . esc_html__(
                                    "Choose slideshow",
                                    "ml-slider"
                                ) . "</option>";
                            foreach ($sliders as $slider) {
                                echo '<option value="' . esc_attr($slider['id']) . '">' . esc_html(
                                        $slider['title']
                                    ) . '</option>';
                            }
                            echo "</select>";
                            echo '<button class="button button-primary button-large" id="insertMetaSlider" style="height: 35px;">' . esc_html__(
                                    "Insert slideshow",
                                    "ml-slider"
                                ) . '</button></div>';
                        } else {
                            esc_html_e("No slideshows found", "ml-slider");
                        } ?>
                    </div>
                </div>

                <?php
            }
        }


        /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_layer()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_layer'));
            }
        }

        /**
         * Media Manager iframe HTML - vimeo
         */
        public function upgrade_to_pro_iframe_layer()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-layer&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/layers.png') . '" alt="" /></div>',
                    "<div><h2>" . esc_html__(
                        'Create slides by adding text, videos and more to your images',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With Layer slides, you can create beautiful, stylish layers of different elements.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'You start with an image and then can add text, video, colors, animations, more images, and even shortcodes.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        'Find out more about MetaSlider Slideshow Pro',
                        'ml-slider'
                    ) . "<span class='dashicons dashicons-external'></span></a>",
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade iFrame for Vimeo
         */
        public function upgrade_to_pro_tab_vimeo()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_vimeo'));
            }
        }

        /**
         * Media Manager iframe HTML - vimeo
         */
        public function upgrade_to_pro_iframe_vimeo()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-vimeo&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/vimeo.png') . '" alt="" /></div>',
                    "<div><h2>" . esc_html__(
                        'Create slideshows with your Vimeo videos',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With Vimeo slides, you can build beautiful slideshows with your Vimeo videos.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'Vimeo slides will display your videos with auto play, mute, the ability to hide controls, and much more.',
                        'ml-slider'
                    ) . "</p>",
                    "<a class='probutton button button-primary button-hero' href='{$link}' target='_blank'>" . esc_html__(
                        'Find out more about MetaSlider Slideshow Pro',
                        'ml-slider'
                    ) . "<span class='dashicons dashicons-external'></span></a>",
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_youtube()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_youtube'));
            }
        }

        /**
         * Media Manager iframe HTML - youtube
         */
        public function upgrade_to_pro_iframe_youtube()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-youtube&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/youtube.png') . '" alt="" /></div>',
                    "<div><h2>" . esc_html__(
                        'Create slideshows with your YouTube videos',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With YouTube slides, you can build beautiful slideshows with your YouTube videos.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'YouTube slides will display your videos with auto play, mute, lazy load, the ability to hide controls, and much more.',
                        'ml-slider'
                    ) . "</p>",
                    "<a class='probutton button button-primary button-hero' href='{$link}' target='_blank'>" . esc_html__(
                        'Find out more about MetaSlider Slideshow Pro',
                        'ml-slider'
                    ) . "<span class='dashicons dashicons-external'></span></a>",
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_post_feed()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_post_feed'));
            }
        }

        /**
         * Media Manager iframe HTML - post_feed
         */
        public function upgrade_to_pro_iframe_post_feed()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-feed&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/post-feed.png') . '" alt="" /></div>',
                    "<div><h2>" . esc_html__(
                        'Create slideshows with your posts',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With Post Feed slides, you can build slideshows with your latest posts, events, or WooCommerce products.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'Post Feed slides will automatically display your posts with images, text, custom fields, and much more.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_external_url()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_external_url'));
            }
        }

        /**
         * Media Manager iframe HTML - External URL
         */
        public function upgrade_to_pro_iframe_external_url()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-external&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/external-url.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with images stored outside of WordPress',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With External URL slides, you can load images directly from non-WordPress sources such as CDNs or image hosts.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'External URL slides give you all the power of MetaSlider Slideshow, using images stored anywhere you want.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

         /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_external_video()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_external_video'));
            }
        }

        /**
         * Media Manager iframe HTML - External video
         */
        public function upgrade_to_pro_iframe_external_video()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-external-video&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/external-video.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with videos stored outside of WordPress',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With External Video slides, you can add videos directly from non-WordPress sources.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'External Video Slides will display your MP4, WebM, and MOV videos. Features include text captions, cover images, auto play, mute, lazy load, the ability to hide controls, and much more.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade HTML
         */
        public function upgrade_to_pro_tab_custom_html()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_custom_html'));
            }
        }

        /**
         * Media Manager iframe HTML - HTML
         */
        public function upgrade_to_pro_iframe_custom_html()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-custom-html&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/custom-html.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with custom HTML',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With Custom HTML slides, you can design slides using images, HTML and CSS. This gives you complete control over the layout and styling.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade Background color
         * 
         * @since 3.111
         */
        public function upgrade_to_pro_tab_background_color()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_background_color'));
            }
        }

        /**
         * Media Manager iframe HTML - Background Color
         * 
         * @since 3.111
         */
        public function upgrade_to_pro_iframe_background_color()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-background-color&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/background-color.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slides with background colors and text',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With Background Color slides, you can create slides using a solid or gradient background color. Perfect for text-only slides, calls to action or quick banners.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

         /**
         * Return the MetaSlider pro upgrade iFrame
         */
        public function upgrade_to_pro_tab_tiktok()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_tiktok'));
            }
        }

        /**
         * Media Manager iframe HTML - Tiktok
         */
        public function upgrade_to_pro_iframe_tiktok()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-tiktok&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/tiktok.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with Tiktok Videos',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'A TikTok Slide will display a video in your slideshow directly from TikTok.com.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Return the MetaSlider pro upgrade iFrame for Image Folder
         * 
         * @since 3.105
         */
        public function upgrade_to_pro_tab_folder()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_folder'));
            }
        }

        /**
         * Return the MetaSlider pro upgrade iFrame for Post Images
         * 
         * @since 3.101
         */
        public function upgrade_to_pro_tab_post_images()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_post_images'));
            }
        }

        /**
         * Return the MetaSlider pro upgrade iFrame for WooCommerce
         * 
         * @since 3.102
         */
        public function upgrade_to_pro_tab_woocommerce()
        {
            if (function_exists('is_plugin_active') && ! is_plugin_active('ml-slider-pro/ml-slider-pro.php')) {
                return wp_iframe(array($this, 'upgrade_to_pro_iframe_woocommerce'));
            }
        }

        /**
         * Media Manager iframe HTML - Image Folder
         * 
         * @since 3.105
         */
        public function upgrade_to_pro_iframe_folder()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-folder&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/folder.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with images from a folder',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'The Image Folder slide type extracts images from a specified folder and displays them as slides.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'This slide type displays images from folders in your WordPress Media Library.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Media Manager iframe HTML - Post Images
         * 
         * @since 3.101
         */
        public function upgrade_to_pro_iframe_post_images()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-post-images&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/post-images.png') . '" alt="" /></div>',
                    "<div ><h2>" . esc_html__(
                        'Create slideshows with Post Images',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'The Post Images slide type extracts images from the current post and displays them as slides.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'This slide type supports featured images, post content images, WooCommerce galleries, Advanced Custom Fields images and galleries.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Media Manager iframe HTML - WooCommerce
         * 
         * @since 3.102
         */
        public function upgrade_to_pro_iframe_woocommerce()
        {
            $link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
            $link .= '?utm_source=lite&amp;utm_medium=more-slide-types-woocommerce&amp;utm_campaign=pro';
            $this->upgrade_to_pro_iframe(
                array(
                    '<div class="left"><img src="' . esc_url(METASLIDER_ADMIN_URL . 'images/upgrade/woocommerce.png') . '" alt="" /></div>',
                    "<div><h2>" . esc_html__(
                        'Create slideshows with your WooCommerce products',
                        'ml-slider'
                    ) . "</h2>",
                    "<p>" . esc_html__(
                        'With WooCommerce slides, you can build slideshows with your WooCommerce products.',
                        'ml-slider'
                    ) . "</p>",
                    "<p>" . esc_html__(
                        'WooCommerce slides will automatically display your products with images, text, custom fields, and much more.',
                        'ml-slider'
                    ) . "</p>",
                    '<a class="probutton button button-primary button-hero" href="' . esc_url(
                        $link
                    ) . '" target="_blank">' . esc_html__(
                        "Find out more about MetaSlider Slideshow Pro",
                        "ml-slider"
                    ) . '<span class="dashicons dashicons-external"></span></a>',
                    "</div>"
                )
            );
        }

        /**
         * Upgrade to pro Iframe - Render
         *
         * @param array $content The HTML to render
         */
        public function upgrade_to_pro_iframe($content)
        {
            echo "<div class='ms-panel-container-ad'>";
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo implode("", $content);
            echo "</div>";
        }


        /**
         * Adds extra links to the plugin activation page
         *
         * @param array $meta Extra meta links
         * @param string $file Specific file to compare against the base plugin
         * @param string $data Data for the meat links
         * @param string $status Staus of the meta links
         * @return array          Return the meta links array
         */
        public function get_extra_meta_links($meta, $file, $data, $status)
        {
            if (plugin_basename(__FILE__) == $file) {
                $plugin_page = admin_url('admin.php?page=metaslider');
                $nonce = wp_create_nonce('metaslider_request');
                if (metaslider_pro_is_installed()) {
                    $meta[] = "<a href='https://www.metaslider.com/support/' target='_blank'>" . esc_html__(
                            'Premium Support',
                            'ml-slider'
                        ) . "</a>";
                } else {
                    $upgrade_link = apply_filters('metaslider_hoplink', 'https://www.metaslider.com/upgrade/');
                    $meta[] = '<a href="' . esc_url($upgrade_link) . '" target="_blank">' . esc_html__(
                            'MetaSlider Slideshow Pro',
                            'ml-slider'
                        ) . "</a>";
                    $meta[] = "<a href='https://www.metaslider.com/support/' target='_blank'>" . esc_html__(
                            'Support',
                            'ml-slider'
                        ) . "</a>";
                }
                $meta[] = "<a href='https://www.metaslider.com/docs/' target='_blank'>" . esc_html__(
                        'Documentation',
                        'ml-slider'
                    ) . "</a>";
                $meta[] = "<a href='https://wordpress.org/support/plugin/ml-slider/reviews#new-post' target='_blank' aria-label='" . esc_attr__(
                        'Leave a review',
                        'ml-slider'
                    ) . "' title='" . esc_attr__(
                        'Leave a review',
                        'ml-slider'
                    ) . "'><i class='ml-stars'><svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' class='feather feather-star'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg><svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' class='feather feather-star'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg><svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' class='feather feather-star'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg><svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' class='feather feather-star'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg><svg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' class='feather feather-star'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg></i></a>";
            }
            return $meta;
        }

        /**
         * Adds styles to admin head to allow for stars animation and coloring
         */
        public function add_star_styles()
        {
            if (metaslider_user_is_on_admin_page('plugins.php')) { ?>
                <style>
                    .ml-stars {
                        display: inline-block;
                        color: #ffb900;
                        position: relative;
                        top: 3px
                    }

                    .ml-stars svg {
                        fill: #ffb900
                    }

                    .ml-stars svg:hover {
                        fill: #ffb900
                    }

                    .ml-stars svg:hover ~ svg {
                        fill: none
                    }
                </style>
            <?php
            }
        }

        /**
         * Add a 'property=stylesheet' attribute to the MetaSlider CSS links for HTML5 validation
         *
         * @param string $tag Specifies tag
         * @param string $handle Checks for the handle to add property to
         * @return string
         * @since 3.3.4
         */
        public function add_property_attribute_to_stylesheet_links($tag, $handle)
        {
            if (strpos($handle, 'metaslider') !== false && strpos($tag, "property='") === false) {
                // we're only filtering tags with metaslider in the handle, and links which don't already have a property attribute
                $tag = str_replace("/>", "property='stylesheet' />", $tag);
            }

            return $tag;
        }

        public function metaslider_add_body_class($classes) {
            $classes[] = 'metaslider-plugin';
            return $classes;
        }

        public function quickstart_params(){ 
            if (isset($_REQUEST['page']) && 'metaslider-start' == $_REQUEST['page']) {
                $plupload_init = array(
                  'runtimes'            => 'html5,silverlight,flash,html4',
                  'browse_button'       => 'plupload-browse-button',
                  'container'           => 'plupload-upload-ui',
                  'drop_element'        => 'drag-drop-area',
                  'file_data_name'      => 'async-upload',            
                  'multiple_queues'     => true,
                  'max_file_size'       => wp_max_upload_size().'b',
                  'url'                 => admin_url('admin-ajax.php'),
                  'flash_swf_url'       => includes_url('js/plupload/plupload.flash.swf'),
                  'silverlight_xap_url' => includes_url('js/plupload/plupload.silverlight.xap'),
                  'filters'             => array(array('title' => __('Allowed Files', 'ml-slider'), 'extensions' => '*')),
                  'multipart'           => true,
                  'urlstream_upload'    => true,
                  'multipart_params'    => array(
                    '_wpnonce' =>  wp_create_nonce('metaslider_quickstart_upload'),
                    'action'      => 'quickstart_upload'
                  ),
                );
          ?>  
           <script type="text/javascript">
            jQuery(document).ready(function($){
                var uploader = new plupload.Uploader(<?php echo json_encode($plupload_init); ?>);
                uploader.bind('Init', function(up){
                  var uploaddiv = $('#plupload-upload-ui');
                  if(up.features.dragdrop){
                    uploaddiv.addClass('drag-drop');
                      $('#drag-drop-area')
                        .bind('dragover.wp-uploader', function(){ uploaddiv.addClass('drag-over'); })
                        .bind('dragleave.wp-uploader, drop.wp-uploader', function(){ uploaddiv.removeClass('drag-over'); });
                  }else{
                    uploaddiv.removeClass('drag-drop');
                    $('#drag-drop-area').unbind('.wp-uploader');
                  }
                });
                uploader.init();
                uploader.bind('FilesAdded', function(up, files){
                  $('#drag-drop-area').css({
                    'opacity': '0'
                  });
                  $('#sampleslider-options, #sampleslider-btn').css({
                    'pointer-events': 'none',
                    'user-select': 'none',
                    'opacity': '0.5'
                  });
                  $('#loading-add-sample-slides-notice').css({
                    'padding-top': '90px',
                    'position': 'absolute'
                  }).show();

                  var hundredmb = 100 * 1024 * 1024, max = parseInt(up.settings.max_file_size, 10);
                  plupload.each(files, function(file){
                    if (max > hundredmb && file.size > hundredmb && up.runtime != 'html5'){
                     $("#quickstart-status").html("Error");
                    }else{
                        $("#media-items").append('<div class="media-item child-of-0 open"><div class="media-item-wrapper"><div class="attachment-details"><div class="filename new"><span class="media-list-title"><strong>'+file.name+'</strong></span><span class="media-list-subtitle"></span></div></div><div class="attachment-tools"><span class="media-item-copy-container copy-to-clipboard-container edit-attachment"></span><b id="'+file.id+'"><div class="progress-dis"><div class="percent-dis"><span style="font-weight: 400; font-style: italic;"><?php 
                            esc_html_e( 'Uploading...', 'ml-slider' ) ?></span></div><!--div class="bar" style="width: 200px;"></div--></div></b></div></div></div>');
                    }
                  })
                  up.refresh();
                  up.start();
                });
                uploader.bind('FileUploaded', function(up, file, response) {
                    $("#"+file.id).html("<?php esc_html_e( 'Upload Complete', 'ml-slider' ) ?> <span class=\"dashicons dashicons-saved\" style=\"color:green;\"></span>");
                    $("#"+file.id).attr("data-slide", response.response);
                });
                uploader.bind("UploadComplete", function (up, files, response) {
                    $('#loading-add-sample-slides-notice span span').html(metaslider.creating_slideshow_language);
                    var file_details = [];
                    $.each(files, function(key, value) {
                        file_details.push($("#"+value.id).data("slide"));
                    });
                    var data = {
                        action: 'quickstart_slideshow',
                        images: file_details,
                        _wpnonce: metaslider.quickstart_slideshow_nonce
                    };
                    $.ajax({
                        url: metaslider.ajaxurl,
                        data: data,
                        type: 'POST',
                        success: function (response) {
                            window.location.href = '<?php echo esc_url_raw(admin_url("admin.php?page=metaslider&id=")); ?>' + response
                        }
                    })
                });
                
             });   
           </script>
           <?php
            }
        }

        public function ajax_quickstart_slideshow() {
            if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                sanitize_key($_REQUEST['_wpnonce']),
                'metaslider_quickstart_slideshow'
            )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }

            if (!isset($_POST['images'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each element is (int) cast below.
            $images = $_POST['images'];
            $slideshow_id = MetaSlider_Slideshows::create();
            $slide = new MetaImageSlide();
            foreach ($images as $image) {
                $data = array('id' => (int)$image, 'type' => 'image');
                $slide->add_slide($slideshow_id, $data);
            }

            wp_send_json($slideshow_id);
            wp_die();
        }

        /**
         * New quickstart approach
         */
        public function ajax_quickstart_slideshow_v2() {
            if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce(
                sanitize_key( $_REQUEST['_wpnonce'] ),
                'metaslider_quickstart_slideshow'
            ) ) {
                wp_send_json_error( array(
                    'message' => __( 'The security check failed. Please refresh the page and try again.', 'ml-slider' )
                ), 401 );
            }

            $capability = apply_filters( 'metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES );
            if ( ! current_user_can( $capability ) ) {
                wp_send_json_error(
                    [
                        'message' => __( 'Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider' )
                    ],
                    403
                );
            }

            if ( ! isset( $_GET['slug'] ) ) {
                wp_send_json_error( array(
                    'message' => __('Bad request', 'ml-slider'),
                ), 400 );
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only used after an exact-match lookup against quickstart_options()'s own known slugs below.
            $slug = $_GET['slug'];
            $price = null;
            $file = null;

            if ( $slug ) {
                $msQuickstart = new MetaSliderQuickstart();

                foreach ( $msQuickstart->quickstart_options() as $option ) {
                    if ( isset( $option['slug'] ) && $option['slug'] === $slug ) {
                        $price = isset( $option['price'] ) ? $option['price'] : null;
                        break;
                    }
                }
            }

            if ( $price === 'free' ) {
                $file = file_exists( METASLIDER_PATH . 'admin/quickstart/' . $slug . '.json' ) 
				    ? METASLIDER_PATH . 'admin/quickstart/' . $slug . '.json' : null; 
            } elseif ( $price === 'pro' && class_exists( 'MetaSliderPro' ) ) {
                $file = file_exists( METASLIDERPRO_PATH . 'modules/quickstart/import/' . $slug . '.json' ) 
				    ? METASLIDERPRO_PATH . 'modules/quickstart/import/' . $slug . '.json' : null; 
            }
            
            if ( $file === null ) {
                wp_send_json_error( array(
                    'message' => __( 'Import file is missing', 'ml-slider' ),
                ), 400 );
            }

            $data = wp_json_file_decode( $file, array( 'associative' => true ) );

            $msSlideshows = new MetaSlider_Slideshows();

            $slideshow_id = $msSlideshows->import( array( $data[0] ), 'last_id' ); // We only need the first slideshow

            if ( is_wp_error( $slideshow_id ) ) {
                wp_send_json_error( array(
                    'message' => $slideshow_id->get_error_message()
                ), 409 );
            }

            wp_send_json( array(
                'slideshow_id' => $slideshow_id,
                'data' => array( $data[0] ) 
            ) );
            wp_die();
        }

        public function ajax_quickstart_upload(){
            if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(
                sanitize_key($_REQUEST['_wpnonce']),
                'metaslider_quickstart_upload'
            )) {
                wp_send_json_error(array(
                    'message' => __('The security check failed. Please refresh the page and try again.', 'ml-slider')
                ), 401);
            }

            $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
            if (! current_user_can($capability)) {
                wp_send_json_error(
                    [
                        'message' => __('Access denied. Sorry, you do not have permission to complete this task.', 'ml-slider')
                    ],
                    403
                );
            }
            
            if (!isset($_FILES['async-upload'])) {
                wp_send_json_error(
                    [
                        'message' => __('Bad request', 'ml-slider'),
                    ],
                    400
                );
            }
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by wp_handle_upload() below.
            $file = $_FILES['async-upload'];
            $wp_upload_dir = wp_upload_dir();
            $uploaded = wp_handle_upload($file, array('test_form'=> false, 'action' => 'quickstart_upload'));
            
            // @since 3.103 - If there is an error, stop the process
            if ( isset( $uploaded['error'] ) ) {
                wp_send_json_error( array(
                    'message' => $uploaded['error']
                ), 409 );
            }
            $filename = $uploaded['file']; // Use path, not URL - $uploaded['url']

            $filetype = wp_check_filetype(basename($filename), null);
            $attachment = array(
                'guid'           => $wp_upload_dir['url'] . '/' . basename($filename),
                'post_mime_type' => $filetype['type'],
                'post_title'     => preg_replace('/\.[^.]+$/', '', basename($filename)),
                'post_content'   => '',
                'post_excerpt'   => '',
                'post_status'    => 'publish'
            );
            $attach_id = wp_insert_attachment($attachment, $filename);
            $attach_data = wp_generate_attachment_metadata($attach_id, $filename);
            $update_data = wp_update_attachment_metadata($attach_id, $attach_data);

            $settings = MetaSlider_Slideshow_Settings::defaults();
            $image_cropper = new MetaSliderImageHelper(
                $attach_id,
                $settings['width'],
                $settings['height'],
                isset($settings['smartCrop']) ? $settings['smartCrop'] : 'false',
                true,
                null,
                isset($settings['cropMultiply']) ? absint($settings['cropMultiply']) : 1
            );
            $newurl = $image_cropper->get_image_url();
    
            if (is_wp_error($attach_id)) {
                wp_send_json_error(array(
                    'message' => $attach_id->get_error_message()
                ), 409);
            }

            if (is_wp_error($attach_data)) {
                wp_send_json_error(array(
                    'message' => $attach_data->get_error_message()
                ), 409);
            }

            if (is_wp_error($update_data)) {
                wp_send_json_error(array(
                    'message' => $update_data->get_error_message()
                ), 409);
            }

            wp_send_json($attach_id);
            wp_die(); 
        }

        /**
         * Extract 'slug' values on each array from 'metaslider_quickstart_options' filter
         * We use this to allow t create demo sldieshows through Quick start screen
         * 
         * @since 3.70
         * @deprecated 3.106 - Use MetaSliderQuickstart::quickstart_slugs() instead
         * 
         * @return array
         */
        public function quickstart_slugs()
        {
            $slugs          = array();
            $demo_options   = apply_filters( 'metaslider_quickstart_options', array() );

            if ( count( $demo_options ) > 0 ) {
                foreach ( $demo_options as $item ) {
                    $slugs[] = $item['slug'];
                }
            }

            return $slugs;
        }

        /**
         * Shortcircuit admin screen if the slideshow ID is invalid
         * 
         * @since 3.105
         */
        public function valid_slideshow_or_die() {
            if ( ! isset( $_REQUEST['id'] ) || empty( $_REQUEST['id'] ) ) {
                return;
            }

            $id = absint( $_REQUEST['id'] );

            if ( ! $id 
                || ! in_array( get_post_status( $id ), array( 'publish', 'inherit' ) ) 
                || get_post_type( $id ) !== 'ml-slider' 
            ) {
                wp_die(
                    esc_html__( 
                        'You attempted to edit a slideshow that does not exist. Perhaps it was moved to trash?', 
                        'ml-slider' 
                    )
                );
            }
        }

        /**
         * Add CSS class to upgrade menu page link
         * 
         * @since 3.105
         */
        public function upgrade_menu_page_class()
        {
            if ( ! $this->admin || metaslider_pro_is_active() ) {
                return;
            }

            global $submenu;
            
            $parent_slug = 'metaslider';
            $page_slug   = 'upgrade-metaslider';
            $css_class   = 'ms-metaslider-upgrade-link';

            if ( empty( $submenu[ $parent_slug ] ) ) {
                return;
            }

            foreach ( $submenu[$parent_slug] as &$item ) {
                if ( isset( $item[2] ) && $item[2] === $page_slug ) {
                    $item[4] = $css_class;
                    break;
                }
            }      
        }

        /**
         * Load CSS to style upgrade menu page link
         * 
         * @since 3.105
         */
        public function upgrade_menu_page_css() {
            ?>
            <style>
            a.ms-metaslider-upgrade-link {
                font-weight: bold !important;
                color: #FEB123 !important;
            }
            </style>
            <?php
        }
    }

    if (! class_exists('MetaSlider_Settings')) {
        require_once __DIR__ . '/admin/support/Settings.php';
    }
}

add_action('plugins_loaded', array(MetaSliderPlugin::get_instance(), 'setup'), 10);

function metaslider_activate() {
    add_option( 'metaslider_activate', true, '', 'no' );
}
register_activation_hook( __FILE__, 'metaslider_activate' );
