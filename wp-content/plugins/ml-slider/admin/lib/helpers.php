<?php

if (!defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Will be truthy if the plugin is installed
 *
 * @param  string $name name of the plugin 'ml-slider'
 * @return bool|string - will return path, ex. 'ml-slider/ml-slider.php'
 */
function metaslider_plugin_is_installed($name = 'ml-slider')
{
    // @since 3.101 - Get path from db if available
    $path = metaslider_plugin_data( $name, 'path' );
    if ( $path && file_exists( WP_PLUGIN_DIR . '/' . $path ) ) {
        return $path;
    }

    // Callback for the old way of getting path
    if (!function_exists('get_plugins')) {
        include_once(ABSPATH . 'wp-admin/includes/plugin.php');
    }
    $plugins = get_plugins();
    
    $delete_cache = apply_filters( 'metaslider_plugins_delete_cache', true );
    if ( $delete_cache ) {
        // Don't cache plugins this early
        wp_cache_delete('plugins', 'plugins');
    }

    foreach ($plugins as $plugin => $data) {
        if ($data['TextDomain'] == $name) {
            return $plugin;
        }
    }
    return false;
}

/**
 * Will return the stored plugin data
 *
 * @since 3.101
 * 
 * @param  string $slug name of the plugin 'ml-slider' or 'ml-slider-pro'
 * @param  string $data name of the data to return. e.g. 'path' or 'version'
 * 
 * @return bool|string - will return path or version, e.g. 'ml-slider/ml-slider.php' or '3.101'
 */
function metaslider_plugin_data( $slug = 'ml-slider', $data = 'path' )
{
    $skip       = apply_filters( 'metaslider_skip_get_plugin_data', false );
    $allowed    = array( 'version', 'path' );

    // Short circuit if we want to skip or $data is invalid
    if ( $skip === true || ! in_array( $data, $allowed ) ) {
        return false;
    }

    if ( $slug == 'ml-slider' ) {
        return get_option( 'metaslider_plugin_' . $data );
    } elseif ( $slug == 'ml-slider-pro' ) {
        return get_option( 'metaslider_pro_plugin_' . $data );
    } elseif ( $slug == 'ml-slider-lightbox' ) {
        return get_option( 'metaslider_lightbox_plugin_' . $data );
    }

    return false;
}

/**
 * checks if metaslider pro is installed
 *
 * @return bool
 */
function metaslider_pro_is_installed()
{
    return (bool) metaslider_plugin_is_installed('ml-slider-pro');
}

/**
 * Will be true if the plugin is active
 *
 * @since 3.115.0 Checks the constant Pro defines once loaded, so it also works outside wp-admin
 *
 * @return bool
 */
function metaslider_pro_is_active()
{
    // is_plugin_active() only exists in wp-admin; Pro defines this constant once it has loaded
    return defined('METASLIDERPRO_VERSION');
}

/**
 * File suffix for a script or style that has a minified copy: '.min', or '' when SCRIPT_DEBUG is on
 *
 * @since 3.114.0
 *
 * @return string
 */
function metaslider_asset_suffix()
{
    return defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';
}

/**
 * Translated name of a device key used by the mobile settings ('smartphone', 'tablet', 'laptop', 'desktop')
 *
 * @since 3.114.0
 *
 * @param string $device Device key
 *
 * @return string
 */
function metaslider_device_label($device)
{
    $labels = array(
        'smartphone' => __('Smartphone', 'ml-slider'),
        'tablet'     => __('Tablet', 'ml-slider'),
        'laptop'     => __('Laptop', 'ml-slider'),
        'desktop'    => __('Desktop', 'ml-slider'),
    );

    return isset($labels[$device]) ? $labels[$device] : $device;
}

/**
 * Returns true if the user does not have the pro version installed
 *
 * @return bool
 */
function metaslider_user_sees_upgrade_page()
{
    return (bool) apply_filters('metaslider_show_upgrade_page', !metaslider_pro_is_installed());
}

/**
 * Returns true if the user does not have the pro version installed
 *
 * @return bool
 */
function metaslider_user_has_at_least_one_slideshow()
{
    $posts = get_posts(array('posts_per_page' => 1, 'post_type' => 'ml-slider'));
    return (bool) is_array($posts) && count($posts);
}

/**
 * Returns true if the user does not have the pro version installed
 *
 * @return bool
 */
function metaslider_user_sees_call_to_action()
{
    return (bool) apply_filters('metaslider_show_upgrade_page', !metaslider_pro_is_installed());
}

/**
 * Returns true if the user is ready to see notices. Exceptions include
 * when they have no slideshows (first start) and while on the initial tour.
 *
 * @return boolean
 */
function metaslider_user_is_ready_for_notices()
{
    $args = array(
        'post_type' => 'ml-slider',
        'post_status' => 'publish',
        'suppress_filters' => 1, // wpml, ignore language filter
        'order' => 'ASC',
        'posts_per_page' => 1
    );

    // If no slideshows, don't show a notice
    if (!count(get_posts($args))) {
        return false;
    }

    // If they have slideshows but have yet to finish the tour or cancel it,
    // hold off on showing notices
    return (bool) get_option('metaslider_tour_cancelled_on');
}

/**
 * Returns true if the user is on the specified admin page
 *
 * @param  string $page_name Admin page name
 * @return boolean
 */
function metaslider_user_is_on_admin_page($page_name = 'admin.php')
{
    global $pagenow;
    return ($pagenow == $page_name);
}

/**
 * Returns the upgrade link
 *
 * @return string
 */
function metaslider_get_upgrade_link()
{
    return esc_url(apply_filters('metaslider_hoplink', add_query_arg(array(
        'utm_source' => 'lite',
        'utm_medium' => 'banner',
        'utm_campaign' => 'pro',
    ), 'https://www.metaslider.com/upgrade')));
}

/**
 * Returns the privacy policy link
 *
 * @return string
 */
function metaslider_get_privacy_link()
{
    return esc_url('https://www.metaslider.com/privacy-policy/');
}

/**
 * Returns an array of the trashed slides
 *
 * @param int $slider_id Slider ID
 * @return array
 */
function metaslider_has_trashed_slides($slider_id)
{
    return get_posts(array(
        'force_no_custom_order' => true,
        'orderby' => 'menu_order',
        'order' => 'ASC',
        'post_type' => array('attachment', 'ml-slide'),
        'post_status' => array('trash'),
        'lang' => '',
        // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
        'posts_per_page' => -1,
        'tax_query' => array(
            array(
                'taxonomy' => 'ml-slider',
                'field' => 'slug',
                'terms' => $slider_id
            )
        )
    ));
}

/**
 * Returns whether we are looking at trashed slides
 *
 * @param int $slider_id - the id
 * @return bool
 */
function metaslider_viewing_trashed_slides($slider_id)
{

    // If there are no trashed slides, no need to see this page
    if (!count(metaslider_has_trashed_slides($slider_id))) {
        return false;
    }

    // Checks to see if the parameter is set and if it's boolean
    return isset($_REQUEST['show_trashed']) && filter_input(INPUT_GET, 'show_trashed', FILTER_VALIDATE_BOOLEAN);
}

/**
 * Returns the current pro version registered by WP
 *
 * @return string
 */
function metaslider_pro_version()
{
    // @since 3.101 - Get version from db if available
    if ( $version = metaslider_plugin_data( 'ml-slider-pro', 'version' ) ) {
        return $version;
    }

    // Callback for the old way of getting version
    $file = trailingslashit(WP_PLUGIN_DIR) . metaslider_plugin_is_installed('ml-slider-pro');
    $data = get_file_data($file, array('Version' => 'Version'));
    return $data['Version'];
}

/**
 * Returns the current version registered by WP
 *
 * @return string
 */
function metaslider_version()
{
    // @since 3.101 - Get version from db if available
    if ( $version = metaslider_plugin_data( 'ml-slider', 'version' ) ) {
        return $version;
    }

    // Callback for the old way of getting version
    $file = trailingslashit(WP_PLUGIN_DIR) . metaslider_plugin_is_installed('ml-slider');
    $data = get_file_data($file, array('Version' => 'Version'));
    return $data['Version'];
}

/**
 * Returns whether we are looking at a trashed slide
 *
 * @param object $slide a slide object
 * @return bool
 */
function metaslider_this_is_trash($slide)
{
    return (is_object($slide) && "trash" === $slide->post_status);
}

/**
 * Whether a post is a MetaSlider slide: an ml-slide post, or a legacy attachment slide tagged to a slideshow
 *
 * @since 3.114.0
 *
 * @param int $post_id Post ID
 * @return bool
 */
function metaslider_is_slide($post_id)
{
    $post_type = get_post_type($post_id);

    return 'ml-slide' === $post_type
        || ('attachment' === $post_type && has_term('', 'ml-slider', $post_id));
}

/**
 * Stop an AJAX request with a JSON error unless $slider_id is a slideshow the current user can edit
 *
 * @since 3.114.0
 *
 * @param int $slider_id Slideshow ID sent with the request
 * @return void
 */
function metaslider_verify_slideshow_for_ajax($slider_id)
{
    if ('ml-slider' !== get_post_type($slider_id)) {
        wp_send_json_error(esc_html__('Bad request. This is not a slideshow.', 'ml-slider'), 400);
    }

    if (! current_user_can('edit_post', $slider_id)) {
        wp_send_json_error(esc_html__('Access denied', 'ml-slider'), 403);
    }
}

/**
 * Stop an AJAX request with a JSON error unless $slide_id is a slide the current user can edit
 *
 * @since 3.114.0
 *
 * @param int $slide_id Slide ID sent with the request
 * @return void
 */
function metaslider_verify_slide_for_ajax($slide_id)
{
    if (! metaslider_is_slide($slide_id)) {
        wp_send_json_error(esc_html__('Bad request. This is not a slide.', 'ml-slider'), 400);
    }

    if (! current_user_can('edit_post', $slide_id)) {
        wp_send_json_error(esc_html__('Access denied', 'ml-slider'), 403);
    }
}

/**
 * This will customize a URL with a correct Affiliate link
 *
 * This function can be updated to suit any URL as long as the URL is passed
 *
 * @param string $url   URL to be checked to see if it is an metaslider match.
 * @param string $text  Anchor Text
 * @param string $html  Any specific HTML to be added.
 * @param string $class Specify a class for the anchor tag.
 *
 * @return string Optimized affiliate link
 */
function metaslider_optimize_url($url, $text, $html = null, $class = '')
{

    // Check if the URL is metaslider.
    if (false !== strpos($url, 'metaslider.com')) {
        // Set URL with Affiliate ID.
        $url = metaslider_get_upgrade_link();
    }

    // Return URL - check if there is HTML such as Images.
    if (!empty($html)) {
        return sprintf('<a class="%1$s" href="%2$s">%3$s</a>', esc_attr($class), esc_url($url), $html);
    } else {
        return sprintf('<a class="ml-upgrade-button %1$s" href="%2$s">%3$s</a>', esc_attr($class), esc_url($url), htmlspecialchars($text));
    }
}

/**
 * Check if meta value is enabled
 * 
 * @since 3.100
 * 
 * @param mixed $value
 * 
 * @return bool
 */
function metaslider_option_is_enabled( $value ) 
{
    return $value === 'yes' || $value === 'on' || $value === true || $value == 1;
}

/**
 * Used to filter out empty strings/arrays with array_filter()
 *
 * @since 3.100
 * 
 * @param mixed $item The item being tested
 * 
 * @return bool - Will return whether empty on arrays/strings
 */
function metaslider_remove_empty_vars($item)
{
    // If it's an array and not empty, keep it (return true)
    if (is_array($item)) {
        return ! empty($item);
    }

    // If it's a string and not '', keep it (return true)
    if (is_string($item)) {
        return ('' !== trim($item));
    }

    // Not likely to get this far but just in case, keep everything else
    return true;
}

/**
 * Check if we're using native width/height from slideshow main options
 * or custom image width/height
 * 
 * @since 3.100
 * 
 * @param $side string          'width' or 'height' only
 * @param $settings array|null  Slideshow settings
 * 
 * @return int|bool
 */
function metaslider_image_cropped_size( $side, $settings ) 
{
    if ( ! in_array( $side, array( 'width', 'height' ) ) ) {
        return false;
    }

    $Side = ucfirst( $side ); // e.g 'width' -> 'Width'

    if ( class_exists( 'MetaSliderPro' ) 
        && isset( $settings['smartCropSource'] ) 
        && $settings['smartCropSource'] == 'image' 
    ) {
        // e.g. we look for 'imageWidth' settings
        if ( isset( $settings['image' . $Side] ) && absint( $settings['image' . $Side] ) > 0 ) {
            return absint( $settings['image' . $Side] );
        }
    }

    return isset( $settings[$side] ) ? $settings[$side] : 0; // Slideshow width or height setting
}

/**
 * Get global settings
 *
 * @since 3.101
 * 
 * @return array
 */
function metaslider_global_settings()
{
    if (is_multisite() && $settings = get_site_option('metaslider_global_settings')) {
        return $settings;
    }

    if ($settings = get_option('metaslider_global_settings')) {
        return $settings;
    }

    return array();
}

/**
 * Class for a caption editor's wrapper, so a loading box shows until TinyMCE starts
 *
 * @since 3.115.0
 *
 * @return string 'ms-editor-pending', or '' when TinyMCE is disabled in MetaSlider settings
 */
function metaslider_editor_pending_class()
{
    $global_settings = metaslider_global_settings();

    return ! isset($global_settings['tinyMce']) || true == $global_settings['tinyMce'] ? 'ms-editor-pending' : '';
}

/**
 * Upgrade to pro small yellow button with lock icon
 * 
 * @since 3.101
 * @since 3.106 - Added $tooltip param
 * 
 * @param string $text  Optional tooltip text
 * @param bool $tooltip If no tooltip is required, set as false
 * 
 * @return html
 */
function metaslider_upgrade_pro_small_btn( $text = '', $tooltip = true )
{
    if (empty($text)) {
        $text = __( 'Some of these features are available in MetaSlider Slideshow Pro', 'ml-slider' );
    }

    if ( ! $tooltip ) {
        $text = '';
    }
    
    $link = 'https://www.metaslider.com/upgrade?utm_source=lite&utm_medium=banner&utm_campaign=pro';
    return '<a class="dashicons dashicons-lock is-pro-setting tipsy-tooltip-top" original-title="' . 
        esc_attr( $text ) . '" aria-label="' .
        esc_attr( $text ) . '" href="' .
        esc_url( $link ) . '" target="_blank"></a>';
}

/**
 * Install Lightbox plugin small button
 * 
 * @since 3.104
 * @deprecated 3.105
 * 
 * @param string $text Optional tooltip text
 * 
 * @return html
 */
function metaslider_install_lightbox_small_btn($text = '')
{
    if (empty($text)) {
        $text = __( 'This feature is available with MetaSlider Gallery', 'ml-slider' );
    }
    
    $link = 'https://wordpress.org/plugins/ml-slider-lightbox/';
    return '<a class="dashicons dashicons-external is-free-setting tipsy-tooltip-top" original-title="' . 
        esc_attr( $text ) . '" aria-label="' .
        esc_attr( $text ) . '" href="' .
        esc_url( $link ) . '" target="_blank"></a>';
}

/**
 * Get the closest image based on a width size
 * 
 * @since 3.102
 * 
 * @param int $width            Image width we want to target
 * @param int $attachment_id    Image ID
 * 
 * @return string A valid media image URL or a placeholder URL
 */
function metaslider_intermediate_image_src( $width, $attachment_id )
{
    $image_sizes = wp_get_attachment_image_src( $attachment_id, 'full' );

    if ( is_array( $image_sizes ) && count( $image_sizes ) ) {
        $original_width = $image_sizes[1]; // Image width value from array
        
        // Find the closest image size to $width in width
        $sizes = get_intermediate_image_sizes(); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_intermediate_image_sizes_get_intermediate_image_sizes

        // Default if no smaller size is found
        $closest_size = 'full'; 

        foreach ( $sizes as $size ) {
            $size_info  = image_get_intermediate_size( $attachment_id, $size );

            if ( isset( $size_info['width'] ) 
                && $size_info['width'] >= $width 
                && $size_info['width'] < $original_width 
            ) {
                $closest_size = $size;
                break;
            }
        }

        // Get the URL of the closest image size.
        $closest_image = wp_get_attachment_image_src( $attachment_id, $closest_size );
        
        // $closest_image[0] URL
        // $closest_image[1] width
        // $closest_image[2] height
        // $closest_image[3] boolean for: is the image cropped?

        if ( is_array( $closest_image ) ) {
            $image_ = is_ssl() ? set_url_scheme( $closest_image[0], 'https' ) : set_url_scheme( $closest_image[0], 'http' );
            return $image_;
        }
    }

    return METASLIDER_ASSETS_URL . 'metaslider/placeholder-thumb.jpg';
}

/**
 * Get the folder that holds the HTML Purifier definition cache
 *
 * @since 3.114.0
 *
 * @return string
 */
function metaslider_html_purifier_cache_dir()
{
    return WP_CONTENT_DIR . '/cache/metaslider/htmlpurifier';
}

/**
 * Get a direct filesystem instance, which needs no credentials for files PHP wrote itself
 *
 * @since 3.114.0
 *
 * @return WP_Filesystem_Direct
 */
function metaslider_direct_filesystem()
{
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    // Normally set by WP_Filesystem(), which front-end requests never call
    if ( ! defined( 'FS_CHMOD_DIR' ) ) {
        define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 | 0755 ) );
    }
    if ( ! defined( 'FS_CHMOD_FILE' ) ) {
        define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
    }

    return new WP_Filesystem_Direct( null );
}

/**
 * Create this version's HTML Purifier cache folder, blocked from direct web access
 *
 * @since 3.114.0
 *
 * @return string|false The folder path, or false if it can't be written to
 */
function metaslider_prepare_html_purifier_cache_dir()
{
    $root = metaslider_html_purifier_cache_dir();
    // Versioned so a plugin update never reads a cache built by an older bundled library
    $dir = $root . '/' . METASLIDER_VERSION;
    if ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) ) {
        return false;
    }

    // The cached files get unserialized, so keep them from being listed or fetched over the web
    $silence = "<?php\n// Silence is golden.\n";
    $guards  = array(
        $root . '/index.php' => $silence,
        $dir . '/index.php'  => $silence,
        $root . '/.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
    );
    $filesystem = metaslider_direct_filesystem();
    foreach ( $guards as $file => $contents ) {
        if ( ! $filesystem->exists( $file ) ) {
            $filesystem->put_contents( $file, $contents, FS_CHMOD_FILE );
        }
    }

    return $dir;
}

/**
 * Delete HTML Purifier definition caches left by other plugin versions, e.g. after a plugin update
 *
 * @since 3.114.0
 *
 * @return void
 */
function metaslider_clear_html_purifier_cache()
{
    $dirs = glob( metaslider_html_purifier_cache_dir() . '/*', GLOB_ONLYDIR );
    if ( empty( $dirs ) ) {
        return;
    }

    $filesystem = metaslider_direct_filesystem();
    foreach ( $dirs as $dir ) {
        // Other sites on the network, or other requests, may already be using this version's cache
        if ( basename( $dir ) !== METASLIDER_VERSION ) {
            $filesystem->rmdir( $dir, true );
        }
    }
}

/**
 * Filter unsafe HTML from slide content (e.g. caption)
 * 
 * @since 3.103
 * @since 3.113.1 Use the prefixed MSHTMLPurifier classes so another plugin's copy of
 *                the library can no longer answer for ours.
 * @since 3.114.0 Store the definition cache in wp-content/cache instead of the plugin folder.
 *
 * @param string $content    The HTML content to be purified
 * @param array  $slide      The slide data such as id, caption, caption_raw, etc.
 * @param int    $slider_id  The slideshow ID
 * @param array  $settings   The slideshow settings
 * 
 * @return string The purified HTML content
 */
function metaslider_filter_unsafe_html( $content, $slide, $slider_id, $settings )
{
    try {
        if ( ! class_exists( 'MSHTMLPurifier_Config' ) || ! class_exists( 'MSHTMLPurifier' ) ) {
            $autoloader = METASLIDER_PATH . 'lib/htmlpurifier/library/MSHTMLPurifier.auto.php';
            if ( ! file_exists( $autoloader ) ) {
                throw new RuntimeException( 'HTMLPurifier autoloader not found: ' . $autoloader );
            }
            require_once( $autoloader );
        }
        $config = MSHTMLPurifier_Config::createDefault();
        // Keep the definition cache out of the plugin folder, where it fails checksum checks
        static $cache_dir = null;
        if ( null === $cache_dir ) {
            $cache_dir = metaslider_prepare_html_purifier_cache_dir();
        }
        if ( $cache_dir ) {
            $config->set( 'Cache.SerializerPath', $cache_dir );
        } else {
            $config->set( 'Cache.DefinitionImpl', null );
        }
        // How to filter:
        // add_filter('metaslider_html_purifier_config', function($config) {
        //     $config->set('HTML.Allowed', 'a[href|target]');
        //     $config->set('Attr.AllowedFrameTargets', array('_blank'));
        //     return $config;
        // });
        $config   = apply_filters('metaslider_html_purifier_config', $config, $slide, $slider_id, $settings);
        $purifier = new MSHTMLPurifier( $config );
        $content  = $purifier->purify( $content );
    } catch ( Throwable $e ) {
        $content = htmlspecialchars( do_shortcode( $content ), ENT_NOQUOTES, 'UTF-8' );
    }

    return $content;
}

/**
 * Get device breakpoints
 * 
 * @since 3.104
 * 
 * @return array
 */
function metaslider_breakpoints()
{
    $slideshow_defaults = '';
    $smartphone = 480;
    $tablet = 768;
    $laptop = 1024;
    $desktop = 1440;

    if (is_multisite() && $settings = get_site_option('metaslider_default_settings')) {
        $slideshow_defaults = $settings;
    }
    if ($settings = get_option('metaslider_default_settings')) {
        $slideshow_defaults = $settings;
    }

    if (! empty( $slideshow_defaults )) {
        if(isset($slideshow_defaults['smartphone'])) {
            $smartphone = $slideshow_defaults['smartphone'];
        }
        if(isset($slideshow_defaults['tablet'])) {
            $tablet = $slideshow_defaults['tablet'];
        }
        if(isset($slideshow_defaults['laptop'])) {
            $laptop = $slideshow_defaults['laptop'];
        }
        if(isset($slideshow_defaults['desktop'])) {
            $desktop = $slideshow_defaults['desktop'];
        }
    }

    $breakpoints = array($smartphone, $tablet, $laptop, $desktop);

    return $breakpoints;
}

/**
 * Lightbox plugin ad to install or activate the plugin
 * 
 * @since 3.105
 * 
 * @return html
 */
function metaslider_lightbox_ad()
{
    $path = metaslider_plugin_is_installed( 'ml-slider-lightbox' );

    // Is installed but NOT active
    if ( $path && ! class_exists( 'MetaSliderLightboxPlugin' ) ) {
        $content = esc_html__( 'Activate MetaSlider Gallery to show your slides in a lightbox window.', 'ml-slider' );
        $text = esc_html__( 'Activate MetaSlider Gallery', 'ml-slider' );
        $link = wp_nonce_url(
            sprintf(
                self_admin_url( 'plugins.php?action=activate&plugin=%s' ), 
                str_replace( '/', '%2F', $path )
            ),
            'activate-plugin_' . $path
        );
    } else {
        // Is NOT installed
        $content = esc_html__( 'Install MetaSlider Gallery to show your slides in a lightbox window.', 'ml-slider' );
        $text = esc_html__( 'Install MetaSlider Gallery', 'ml-slider' );
        $link = wp_nonce_url(
            self_admin_url(
                'update.php?action=install-plugin&plugin=ml-slider-lightbox&installing_metaslider_lightbox=true'
            ),
            'install-plugin_ml-slider-lightbox'
        );
    }

    return '<div class="ms-ad-notice">' . 
        $content . '<br>' . 
        '<a href="' . esc_url( $link ) . '" target="_blank" class="ms-ad-button">' . 
        $text . ' &rarr;</a></div>';
}

/**
 * Whether the MetaSlider Gallery plugin is active
 * @since 3.111
 * 
 * @return bool
 */
function metaslider_gallery_plugin_active()
{
    return function_exists('is_plugin_active') && is_plugin_active(metaslider_plugin_is_installed('ml-slider-lightbox'));
}

/**
 * Returns the installed MetaSlider Gallery (ml-slider-lightbox) version.
 *
 * @since 3.111
 *
 * @return string
 */
function metaslider_lightbox_version()
{
    // Get version from db if available
    if ( $version = metaslider_plugin_data( 'ml-slider-lightbox', 'version' ) ) {
        return $version;
    }

    // Callback for the old way of getting version
    $file = trailingslashit(WP_PLUGIN_DIR) . metaslider_plugin_is_installed('ml-slider-lightbox');
    $data = get_file_data($file, array('Version' => 'Version'));
    return $data['Version'];
}

/**
 * Build the nonce-protected admin-post.php URL that converts a slideshow
 * into a new MetaSlider Gallery. Handled on the MetaSlider Gallery side by
 * `admin_post_ml_convert_slideshow` (class-ml-gallery-slideshow-convert.php
 * in the ml-slider-lightbox plugin).
 *
 * @since 3.111
 * 
 * @param int $slider_id The slideshow (ml-slider) post ID.
 * @return string
 */
function metaslider_convert_to_gallery_url($slider_id)
{
    return wp_nonce_url(
        admin_url('admin-post.php?action=ml_convert_slideshow&slideshow_id=' . (int) $slider_id),
        'ml_convert_slideshow_' . (int) $slider_id
    );
}

/**
 * Ad shown (in a popup) when "Convert to Gallery" is clicked but MetaSlider
 * Gallery isn't installed/active yet. Same install-vs-activate branching as
 * metaslider_lightbox_ad() in admin/lib/helpers.php, with copy specific to
 * converting a slideshow into a gallery rather than the lightbox feature.
 *
 * @since 3.111
 * 
 * @return string HTML.
 */
function metaslider_gallery_convert_ad()
{
    $path = metaslider_plugin_is_installed('ml-slider-lightbox');

    // Is installed but NOT active
    if ($path && !metaslider_gallery_plugin_active()) {
        $content = esc_html__('Activate MetaSlider Gallery to convert this slideshow into a gallery.', 'ml-slider');
        $text = esc_html__('Activate MetaSlider Gallery', 'ml-slider');
        $link = wp_nonce_url(
            sprintf(
                self_admin_url('plugins.php?action=activate&plugin=%s'),
                str_replace('/', '%2F', $path)
            ),
            'activate-plugin_' . $path
        );
    } else {
        // Is NOT installed
        $content = esc_html__('Install MetaSlider Gallery to convert this slideshow into a gallery.', 'ml-slider');
        $text = esc_html__('Install MetaSlider Gallery', 'ml-slider');
        $link = wp_nonce_url(
            self_admin_url(
                'update.php?action=install-plugin&plugin=ml-slider-lightbox&installing_metaslider_lightbox=true'
            ),
            'install-plugin_ml-slider-lightbox'
        );
    }

return '<div class="ms-gallery-ad-toolbar"><div class="mb-2">' .
        $content . '</div>' .
        '<a href="' . esc_url($link) . '" target="_blank" class="ms-ad-button">' .
        $text . ' &rarr;</a></div>';
}

/**
 * Returns the URL that turns a slideshow into a MetaSlider Downloads zip, or '' when
 * MetaSlider Downloads isn't active, is too old to convert (it needs 1.2.0), or the server can't make zip files.
 *
 * @since 3.116.0
 *
 * @param int $slider_id The slideshow (ml-slider) post ID.
 * @return string
 */
function metaslider_convert_to_downloads_url($slider_id)
{
    if (!class_exists('MetaSlider_Downloads_Convert') || !method_exists('MetaSlider_Downloads_Convert', 'url')) {
        return '';
    }

    // Without zip support the popup explains why instead of offering to convert
    if (method_exists('MetaSlider_Downloads_Convert', 'can_zip') && !MetaSlider_Downloads_Convert::can_zip()) {
        return '';
    }

    return (string) MetaSlider_Downloads_Convert::url('slideshow', (int) $slider_id);
}

/**
 * Ad shown (in a popup) when "Convert to File Download" is clicked but MetaSlider Downloads
 * can't convert: it isn't installed, isn't active, needs an update, or the server can't make zip files.
 *
 * @since 3.116.0
 *
 * @return string HTML.
 */
function metaslider_downloads_convert_ad()
{
    if (class_exists('MetaSlider_Downloads_Convert') && method_exists('MetaSlider_Downloads_Convert', 'can_zip') && !MetaSlider_Downloads_Convert::can_zip()) {
        return '<div class="ms-gallery-ad-toolbar"><div class="mb-2">' .
            esc_html__('Your server does not support zip files, so this slideshow can\'t be turned into a file download. Ask your host to turn on the PHP Zip extension.', 'ml-slider') .
            '</div></div>';
    }

    // Runs on every MetaSlider admin page, so check the standard path instead of scanning every plugin's header
    $file = 'metaslider-downloads/metaslider-downloads.php';
    $path = file_exists(trailingslashit(WP_PLUGIN_DIR) . $file) ? $file : '';
    $active = $path && function_exists('is_plugin_active') && is_plugin_active($path);

    if ($active) {
        $content = esc_html__('Update MetaSlider Downloads to turn this slideshow into a file download.', 'ml-slider');
        $text = esc_html__('Update MetaSlider Downloads', 'ml-slider');
        $link = self_admin_url('plugins.php?plugin_status=upgrade');
    } elseif ($path) {
        $content = esc_html__('Activate MetaSlider Downloads to turn this slideshow into a file download.', 'ml-slider');
        $text = esc_html__('Activate MetaSlider Downloads', 'ml-slider');
        $link = wp_nonce_url(
            sprintf(
                self_admin_url('plugins.php?action=activate&plugin=%s'),
                str_replace('/', '%2F', $path)
            ),
            'activate-plugin_' . $path
        );
    } else {
        $content = esc_html__('Install MetaSlider Downloads to turn this slideshow into a file download.', 'ml-slider');
        $text = esc_html__('Install MetaSlider Downloads', 'ml-slider');
        $link = wp_nonce_url(
            self_admin_url('update.php?action=install-plugin&plugin=metaslider-downloads'),
            'install-plugin_metaslider-downloads'
        );
    }

    return '<div class="ms-gallery-ad-toolbar"><div class="mb-2">' .
        $content . '</div>' .
        '<a href="' . esc_url($link) . '" target="_blank" class="ms-ad-button">' .
        $text . ' &rarr;</a></div>';
}
