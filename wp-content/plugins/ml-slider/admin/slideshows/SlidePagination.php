<?php

if (!defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Splits the slideshow editor's slide list into pages, so a slideshow with
 * hundreds of slides only builds one page of them on each load.
 *
 * @since 3.115.0
 */
class MetaSlider_Slide_Pagination
{
    /**
     * Slides per page a user can choose. No "all" option, so a page and a bulk action stay quick.
     *
     * @var int[]
     */
    const PER_PAGE_OPTIONS = array(10, 25, 50, 100);

    /**
     * Most slides on one page, and most slides one bulk action can change
     *
     * @var int
     */
    const MAX_PER_PAGE = 100;

    /**
     * @var int
     */
    const DEFAULT_PER_PAGE = 25;

    /**
     * User option that keeps the chosen slides per page
     *
     * @var string
     */
    const PER_PAGE_OPTION = 'metaslider_slides_per_page';

    /**
     * @var int
     */
    private $slideshow_id;

    /**
     * @var int
     */
    private $page = 1;

    /**
     * @var int
     */
    private $per_page;

    /**
     * Slides in the slideshow, across every page
     *
     * @var int
     */
    private $total = 0;

    /**
     * @param int $slideshow_id
     */
    public function __construct($slideshow_id)
    {
        $this->slideshow_id = (int) $slideshow_id;
        $this->per_page = self::get_per_page();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->page = isset($_GET['slides_page']) ? max(1, absint(wp_unslash($_GET['slides_page']))) : 1;
    }

    /**
     * The current user's slides per page
     *
     * @return int
     */
    public static function get_per_page()
    {
        $saved = get_user_option(self::PER_PAGE_OPTION);

        if (false === $saved || '' === $saved || ! in_array((int) $saved, self::PER_PAGE_OPTIONS, true)) {
            return self::DEFAULT_PER_PAGE;
        }

        return (int) $saved;
    }

    /**
     * Build the slider through $build_slider while only one page of slides is queried
     *
     * @param callable $build_slider Builds the slider, e.g. MetaSliderPlugin::set_slider()
     *
     * @return void
     */
    public function build(callable $build_slider)
    {
        $statuses = metaslider_viewing_trashed_slides($this->slideshow_id) ? array('trash') : array('inherit', 'publish');
        $this->total = (int) self::query_all($this->slideshow_id, 'ids', $statuses, true)->found_posts;

        // A page past the end (e.g. after deleting slides) shows the last page instead
        $this->page = min($this->page, $this->total_pages());

        add_filter('metaslider_populate_slides_args', array($this, 'limit_query'), 10, 2);
        $build_slider();
        remove_filter('metaslider_populate_slides_args', array($this, 'limit_query'), 10);
    }

    /**
     * Only query the current page of slides
     *
     * @param array $args         WP_Query arguments
     * @param int   $slideshow_id
     *
     * @return array
     */
    public function limit_query($args, $slideshow_id)
    {
        if ((int) $slideshow_id !== $this->slideshow_id) {
            return $args;
        }

        // ID breaks ties between slides with the same menu_order, so no slide shows on two pages
        $args['orderby'] = array('menu_order' => 'ASC', 'ID' => 'ASC');
        unset($args['order']);

        $args['meta_query'] = self::add_available_types($args); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

        if ($this->per_page) {
            $args['posts_per_page'] = $this->per_page;
            $args['paged'] = $this->page;
        }

        return $args;
    }

    /**
     * Meta query for only the slide types the editor can show, as MetaSlider::populate_slides() skips the rest
     *
     * @param array $args WP_Query arguments
     *
     * @return array The meta query
     */
    private static function add_available_types($args)
    {
        global $wp_filter;

        $types = array();
        foreach (array_keys($wp_filter) as $hook) {
            if (preg_match('/^metaslider_get_(.+)_slide$/', $hook, $matches) && has_filter($hook)) {
                $types[] = $matches[1];
            }
        }

        $available = array(
            'relation' => 'OR',
            array('key' => 'ml-slider_type', 'value' => $types, 'compare' => 'IN')
        );

        // Slides with no type are image slides
        if (in_array('image', $types, true)) {
            $available[] = array('key' => 'ml-slider_type', 'compare' => 'NOT EXISTS');
            $available[] = array('key' => 'ml-slider_type', 'value' => '');
        }

        return empty($args['meta_query']) ? $available : array('relation' => 'AND', $args['meta_query'], $available);
    }

    /**
     * @return int
     */
    public function total_pages()
    {
        return $this->per_page ? max(1, (int) ceil($this->total / $this->per_page)) : 1;
    }

    /**
     * Data the slide list's page controls need, for data-* attributes
     *
     * @return array
     */
    public function to_array()
    {
        return array(
            'page' => $this->page,
            'per-page' => $this->per_page,
            'total' => $this->total,
            'offset' => $this->per_page ? ($this->page - 1) * $this->per_page : 0
        );
    }

    /**
     * Every slide in the slideshow the editor can show, in the order it shows them
     *
     * @param int      $slideshow_id
     * @param string   $fields       'ids' or 'all'
     * @param string[] $statuses     Post statuses to include
     * @param bool     $count_only   Only fetch one slide, read the count from found_posts
     * @param bool     $only_shown   Leave out slides of types the editor can't show right now
     *
     * @return WP_Query
     */
    private static function query_all($slideshow_id, $fields = 'ids', $statuses = array('inherit', 'publish'), $count_only = false, $only_shown = true)
    {
        $args = array(
            'force_no_custom_order' => true,
            'orderby' => array('menu_order' => 'ASC', 'ID' => 'ASC'),
            'post_type' => array('attachment', 'ml-slide'),
            'post_status' => $statuses,
            'lang' => '', // polylang, ignore language filter
            'suppress_filters' => 1, // wpml, ignore language filter
            // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
            'posts_per_page' => $count_only ? 1 : -1,
            'no_found_rows' => ! $count_only,
            'fields' => $fields,
            // Only menu_order is read, so skip loading every slide's meta and terms
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                array(
                    'taxonomy' => 'ml-slider',
                    'field' => 'slug',
                    'terms' => (int) $slideshow_id
                )
            )
        );
        if ($only_shown) {
            $args['meta_query'] = self::add_available_types($args); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        return new WP_Query($args);
    }

    /**
     * Move slides to a position in the slideshow and number every slide 0, 1, 2... in order
     *
     * @param int   $slideshow_id
     * @param int[] $slide_ids    Slides to move, in their new order
     * @param int   $offset       Position of the first of them in the whole slideshow
     * @param int[] $new_ids      Slides just added, moved to the start or end as the newSlideOrder setting says
     *
     * @return int[] Every slide ID in the new order
     */
    public static function reorder($slideshow_id, $slide_ids, $offset, $new_ids = array())
    {
        global $wpdb;

        $slides = self::query_all($slideshow_id, 'all', array('inherit', 'publish'), false, false)->posts;
        $current_order = wp_list_pluck($slides, 'menu_order', 'ID');
        $shown_ids = array_map('intval', self::query_all($slideshow_id)->posts);

        // Ignore anything that isn't a slide the editor shows for this slideshow
        $new_ids = array_values(array_unique(array_intersect(array_map('intval', $new_ids), $shown_ids)));
        $moved = array_values(array_diff(array_unique(array_intersect(array_map('intval', $slide_ids), $shown_ids)), $new_ids));
        $others = array_values(array_diff($shown_ids, $moved, $new_ids));

        array_splice($others, min(max(0, (int) $offset), count($others)), 0, $moved);

        $global_settings = metaslider_global_settings();
        $shown_order = isset($global_settings['newSlideOrder']) && 'first' === $global_settings['newSlideOrder']
            ? array_merge($new_ids, $others)
            : array_merge($others, $new_ids);

        // Slides of types that are off right now (e.g. Pro slides without Pro) keep their place among the rest
        $order = array();
        foreach (array_map('intval', array_keys($current_order)) as $slide_id) {
            $order[] = in_array($slide_id, $shown_ids, true) ? array_shift($shown_order) : $slide_id;
        }

        foreach ($order as $position => $slide_id) {
            if ((int) $current_order[$slide_id] === $position) {
                continue;
            }

            // wp_update_post() would run every save_post hook once per slide, too slow for 1000s of slides
            $wpdb->update($wpdb->posts, array('menu_order' => $position), array('ID' => $slide_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            clean_post_cache($slide_id);
        }

        return $order;
    }
}
