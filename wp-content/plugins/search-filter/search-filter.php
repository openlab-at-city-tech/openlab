<?php
/*
Plugin Name: Search & Filter
Plugin URI: https://free.searchandfilter.com/
Description: Search and Filtering system for Pages, Posts, Categories, Tags and Taxonomies
Author: Code Amp
Author URI: https://codeamp.com
Version: 1.2.19
Requires at least: 6.5
Text Domain: searchandfilter
License: GPLv2
*/

/*
* Set up Plugin Globals
*/
if ( ! defined( 'SEARCHANDFILTER_VERSION_NUM' ) ) {
	define( 'SEARCHANDFILTER_VERSION_NUM', '1.2.19' );
}

if ( ! defined( 'SEARCHANDFILTER_THEME_DIR' ) ) {
	define( 'SEARCHANDFILTER_THEME_DIR', ABSPATH . 'wp-content/themes/' . get_template() );
}

if ( ! defined( 'SEARCHANDFILTER_PLUGIN_NAME' ) ) {
	define( 'SEARCHANDFILTER_PLUGIN_NAME', trim( dirname( plugin_basename( __FILE__ ) ), '/' ) );
}

if ( ! defined( 'SEARCHANDFILTER_PLUGIN_DIR' ) ) {
	define( 'SEARCHANDFILTER_PLUGIN_DIR', WP_PLUGIN_DIR . '/' . SEARCHANDFILTER_PLUGIN_NAME );
}

if ( ! defined( 'SEARCHANDFILTER_PLUGIN_URL' ) ) {
	define( 'SEARCHANDFILTER_PLUGIN_URL', WP_PLUGIN_URL . '/' . SEARCHANDFILTER_PLUGIN_NAME );
}

if ( ! defined( 'SEARCHANDFILTER_BASENAME' ) ) {
	define( 'SEARCHANDFILTER_BASENAME', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'SEARCHANDFILTER_VERSION_KEY' ) ) {
	define( 'SEARCHANDFILTER_VERSION_KEY', 'searchandfilter_version' );
}

// Form prefix for plugin.
if ( ! defined( 'SF_FPRE' ) ) {
	define( 'SF_FPRE', 'of' );
}

add_option( SEARCHANDFILTER_VERSION_KEY, SEARCHANDFILTER_VERSION_NUM );

/*
* Set up Plugin Globals
*/
if ( ! class_exists( 'SearchAndFilter' ) ) {
	class SearchAndFilter {

		private $has_form_posted = false;
		private $hasqmark        = false;
		private $hassearchquery  = false;
		private $urlparams       = '/';
		private $searchterm      = '';
		private $tagid           = 0;
		private $catid           = 0;
		private $defaults        = array();
		private $frmreserved     = array();
		private $frmqreserved    = array();
		private $taxonomylist    = array();

		/**
		 * The option with the hidden post types an admin ticked, unticked and dismissed the notice for.
		 *
		 * @since 1.2.19
		 * @var string
		 */
		const POST_TYPES_OPTION = 'searchandfilter_post_types';

		/**
		 * The option with when the plugin first ran, and the hidden post types forms named since.
		 *
		 * @since 1.2.19
		 * @var string
		 */
		const SEEN_POST_TYPES_OPTION = 'searchandfilter_post_types_seen';

		/**
		 * The meta that marks a post as changed since the plugin first ran.
		 *
		 * @since 1.2.19
		 * @var string
		 */
		const CHANGED_META_KEY = '_searchandfilter_changed';

		/**
		 * How many days after the plugin first ran a form rendered from PHP counts as an existing one.
		 *
		 * @since 1.2.19
		 * @var int
		 */
		const LEARNING_DAYS = 30;

		/**
		 * The filters WordPress runs on a widget's text.
		 *
		 * @since 1.2.19
		 * @var string[]
		 */
		private static $widget_filters = array( 'widget_text', 'widget_text_content', 'widget_custom_html_content', 'widget_block_content' );

		/**
		 * The stored text of the widgets being rendered, innermost last. Null for text that isn't a widget's.
		 *
		 * @since 1.2.19
		 * @var array
		 */
		private $widget_texts = array();

		public function __construct() {
			// Set up reserved fields.
			$this->frmreserved  = array( SF_FPRE . 'category', SF_FPRE . 'search', SF_FPRE . 'post_tag', SF_FPRE . 'submitted', SF_FPRE . 'post_date', SF_FPRE . 'post_types' );
			$this->frmqreserved = array( SF_FPRE . 'category_name', SF_FPRE . 's', SF_FPRE . 'tag', SF_FPRE . 'submitted', SF_FPRE . 'post_date', SF_FPRE . 'post_types' ); // same as reserved

			// Add query vars.
			add_filter( 'query_vars', array( $this, 'add_queryvars' ) );

			// Filter post type & date if it is set.
			add_filter( 'pre_get_posts', array( $this, 'filter_query_post_types' ) );
			add_filter( 'pre_get_posts', array( $this, 'filter_query_post_date' ) );

			// Add shortcode support for widgets.
			add_shortcode( 'searchandfilter', array( $this, 'shortcode' ) );
			add_filter( 'widget_text', 'do_shortcode' );

			// Visitors can search the hidden post types an admin ticked, and those that shortcodes named before the plugin
			// first ran with this list. A hidden post type a new or changed shortcode names needs an admin's tick.
			$this->get_seen_post_types();
			add_action( 'pre_post_update', array( $this, 'learn_before_post_change' ) );
			add_action( 'add_post_meta', array( $this, 'learn_before_meta_add' ), 10, 3 );
			add_action( 'update_post_meta', array( $this, 'learn_before_meta_update' ), 10, 4 );
			foreach ( self::$widget_filters as $widget_filter ) {
				add_filter( $widget_filter, array( $this, 'open_widget_text' ), 0, 3 );
				add_filter( $widget_filter, array( $this, 'close_widget_text' ), PHP_INT_MAX );
			}

			// Check the header to see if the form has been submitted.
			add_action( 'template_redirect', array( $this, 'check_posts' ) );

			// Add styles.
			add_action( 'wp_enqueue_scripts', array( $this, 'of_enqueue_styles' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'of_enqueue_admin_ss' ) );

		}

		public function of_enqueue_styles() {
			wp_enqueue_style( 'searchandfilter', SEARCHANDFILTER_PLUGIN_URL . '/style.css', false, '1.1', 'all' );
		}
		public function of_enqueue_admin_ss( $hook ) {
			if ( 'toplevel_page_searchandfilter-settings' == $hook ) {
				wp_enqueue_style( 'of_syntax_style', SEARCHANDFILTER_PLUGIN_URL . '/admin/github.css', false, 1.0, 'all' );
				wp_enqueue_style( 'of_style', SEARCHANDFILTER_PLUGIN_URL . '/admin/style.css', false, 1.0, 'all' );
			}
		}

		public function shortcode( $atts, $content = null ) {
			// Extract the attributes into variables.
			extract(
				shortcode_atts(
					array(

						'fields'             => null,
						'taxonomies'         => null, // Will be deprecated - use `fields` instead.
						'submit_label'       => null,
						'submitlabel'        => null, // Will be deprecated - use `submit_label` instead.
						'search_placeholder' => 'Search &hellip;',
						'types'              => '',
						'type'               => '', // Will be deprecated - use `types` instead.
						'headings'           => '',
						'all_items_labels'   => '',
						'class'              => '',
						'post_types'         => '',
						'hierarchical'       => '',
						'hide_empty'         => '',
						'order_by'           => '',
						'show_count'         => '',
						'order_dir'          => '',
						'operators'          => '',
						'add_search_param'   => '0',
						'empty_search_url'   => '',

					),
					$atts
				)
			);

			// Init `fields`.
			if ( $fields != null ) {
				$fields = explode( ',', $fields );
			} else {
				$fields = explode( ',', $taxonomies );
			}

			$this->taxonomylist = $fields;
			$nofields           = count( $fields );

			$add_search_param = (int) $add_search_param;

			// Init `submitlabel`.
			if ( $submitlabel !== null ) {
				// Then the old "submitlabel" has been supplied.
				if ( $submit_label === null ) {
					// Then the new label has not been supplied so do nothing/
					$submit_label = $submitlabel;
				}
			} elseif ( $submitlabel === null ) {
				if ( $submit_label === null ) {
					$submit_label = 'Submit';
				}
			}

			// Init `post_types`.
			if ( $post_types !== '' ) {
				$post_types = explode( ',', $post_types );
				if ( in_array( 'post_types', $fields, true ) ) {
					$post_types = $this->get_form_post_types( $post_types );
				}
			} else {
				if ( in_array( 'post_types', $fields, true ) ) {
					$post_types = array( 'all' );
				}
			}

			// Init `hierarchical`.
			if ( $hierarchical != '' ) {
				$hierarchical = explode( ',', $hierarchical );
			} else {
				$hierarchical = array( '' );
			}

			// Init `hide_empty`.
			if ( $hide_empty != '' ) {
				$hide_empty = explode( ',', $hide_empty );
			} else {
				$hide_empty = array( '' );
			}

			// Init `show_count`.
			if ( $show_count !== '' ) {
				$show_count = explode( ',', $show_count );
			} else {
				$show_count = array();
			}

			// Init `order_by`.
			if ( $order_by !== '' ) {
				$order_by = explode( ',', $order_by );
			} else {
				$order_by = array( '' );
			}

			// Init `order_dir`.
			if ( $order_dir !== '' ) {
				$order_dir = explode( ',', $order_dir );
			} else {
				$order_dir = array( '' );
			}

			// Init `operators`.
			if ( $operators !== '' ) {
				$operators = explode( ',', $operators );
			} else {
				$operators = array( '' );
			}

			// Init `labels`.
			$labels = explode( ',', $headings );

			if ( ! is_array( $labels ) ) {
				$labels = array();
			}

			// Init `all_items_labels`.
			$all_items_labels = explode( ',', $all_items_labels );

			if ( ! is_array( $all_items_labels ) ) {
				$all_items_labels = array();
			}

			// Init `types`.
			if ( $types != null ) {
				$types = explode( ',', $types );
			} else {
				$types = explode( ',', $type );
			}

			if ( ! is_array( $types ) ) {
				$types = array();
			}

			// Loop through Fields and set up default vars.
			for ( $i = 0; $i < $nofields; $i++ ) {
				// Set up types.
				if ( isset( $types[ $i ] ) ) {
					// Check for post date field.
					if ( $fields[ $i ] == 'post_date' ) {
						if ( ( $types[ $i ] != 'date' ) && ( $types[ $i ] != 'daterange' ) ) {
							// If not expected value use default.
							$types[ $i ] = 'date';
						}
					} else {
						// Everything else can use a standard form input - checkbox/radio/dropdown/list/multiselect.
						if ( ( $types[ $i ] !== 'select' ) && ( $types[ $i ] !== 'checkbox' ) && ( $types[ $i ] !== 'radio' ) && ( $types[ $i ] !== 'list' ) && ( $types[ $i ] !== 'multiselect' ) ) {
							$types[ $i ] = 'select'; // Use default.
						}
					}
				} else {
					// Omitted, so set default.
					if ( $fields[ $i ] === 'post_date' ) {
						$types[ $i ] = 'date';
					} else {
						$types[ $i ] = 'select';
					}
				}

				// Setup labels.
				if ( ! isset( $labels[ $i ] ) ) {
					$labels[ $i ] = '';
				}

				// Setup all_items_labels.
				if ( ! isset( $all_items_labels[ $i ] ) ) {
					$all_items_labels[ $i ] = '';
				}

				if ( isset( $order_by[ $i ] ) ) {
					if ( ( $order_by[ $i ] !== 'id' ) && ( $order_by[ $i ] !== 'name' ) && ( $order_by[ $i ] !== 'slug' ) && ( $order_by[ $i ] !== 'count' ) && ( $order_by[ $i ] !== 'term_group' ) ) {
						$order_by[ $i ] = 'name'; // Use default - possible typo or use of unknown value.
					}
				} else {
					$order_by[ $i ] = 'name'; // Use default.
				}

				if ( isset( $order_dir[ $i ] ) ) {
					if ( ( $order_dir[ $i ] !== 'asc' ) && ( $order_dir[ $i ] !== 'desc' ) ) {
						// Then order_dir is not a wanted value, set to default.
						$order_dir[ $i ] = 'asc';
					}
				} else {
					$order_dir[ $i ] = 'asc'; // Use default value.
				}

				if ( isset( $operators[ $i ] ) ) {
					$operators[ $i ] = strtolower( $operators[ $i ] );

					if ( ( $operators[ $i ] !== 'and' ) && ( $operators[ $i ] !== 'or' ) ) {
						$operators[ $i ] = 'and'; // Else use default - possible typo or use of unknown value.
					}
				} else {
					$operators[ $i ] = 'and'; // Use default value.
				}
			}

			// Set all form defaults / dropdowns etc.
			$this->set_defaults();

			return $this->get_search_filter_form( $submit_label, $search_placeholder, $fields, $types, $labels, $hierarchical, $hide_empty, $show_count, $post_types, $order_by, $order_dir, $operators, $all_items_labels, $empty_search_url, $add_search_param, $class );
		}


		public function add_queryvars( $qvars ) {
			$qvars[] = 'post_types';
			$qvars[] = 'post_date';
			return $qvars;
		}

		public function filter_query_post_types( $query ) {
			global $wp_query;

			if ( ( $query->is_main_query() ) && ( ! is_admin() ) ) {
				if ( isset( $wp_query->query['post_types'] ) && is_string( $wp_query->query['post_types'] ) ) {
					$search_all = false;

					$post_types = explode( ',', esc_attr( $wp_query->query['post_types'] ) );
					if ( isset( $post_types[0] ) ) {
						if ( count( $post_types ) == 1 ) {
							if ( $post_types[0] == 'all' ) {
								$search_all = true;
							}
						}
					}
					$listable_post_types = $this->get_listable_post_types();
					if ( $search_all ) {
						$post_types = $listable_post_types;
						$query->set( 'post_type', $post_types ); // Set the post types that we want WP to search.
					} else {
						// Registered post type names are lowercase, and the `post_type` column compares case-insensitively.
						$post_types = $this->normalize_post_types( $post_types );
						// Hidden post types have to be on the site's list.
						$allowed_post_types = array_merge( $listable_post_types, $this->get_searchable_hidden_post_types() );
						$this->record_post_types( 'requested', array_diff( $post_types, $allowed_post_types ), $this->get_request_url(), 'link' );
						$post_types = array_values( array_intersect( $post_types, $allowed_post_types ) );
						if ( ! empty( $post_types ) ) {
							$query->set( 'post_type', $post_types );
						}
					}
				}
			}

			return $query;
		}

		public function limit_date_range_query( $where ) {
			global $wp_query;

			// Get post dates into array.
			$post_date = explode( '+', esc_attr( str_replace( ' ', '+', $wp_query->query['post_date'] ) ) );

			if ( count( $post_date ) > 1 && $post_date[0] !== $post_date[1] ) {
				$date_query = array();
				$from_date  = DateTime::createFromFormat( 'Y-m-d', $post_date[0] );
				$to_date    = DateTime::createFromFormat( 'Y-m-d', $post_date[1] );

				// Non date values bail early.
				if ( ! $from_date || ! $to_date ) {
					return $where;
				}

				if ( ! empty( $post_date[0] ) ) {
					$date_query['after'] = $from_date->format( 'Y-m-d 00:00:00' );
				}

				if ( ! empty( $post_date[1] ) ) {
					$date_query['before'] = $to_date->format( 'Y-m-d 23:59:59' );
				}

				$where .= " AND post_date >='" . $date_query['after'] . "' AND post_date <='" . $date_query['before'] . "'";
			}

			return $where;
		}

		/**
		 * Remove the filter after it runs so that it doesn't affect any other
		 * queries that might be performed on the same page (eg. Recent Posts
		 * widget).
		 */
		public function remove_limit_date_range_query() {
			remove_filter( 'posts_where', 'limit_date_range_query' );
		}

		public function filter_query_post_date( $query ) {
			global $wp_query;
			if ( ( $query->is_main_query() ) && ( ! is_admin() ) ) {
				if ( isset( $wp_query->query['post_date'] ) && is_string( $wp_query->query['post_date'] ) ) {
					// Get post dates into array
					$post_date = explode( '+', esc_attr( str_replace( ' ', '+', $wp_query->query['post_date'] ) ) );

					if ( ! empty( $post_date ) ) {
						// If there is more than 1 post date and the dates are not the same.
						if ( count( $post_date ) > 1 && $post_date[0] !== $post_date[1] ) {
							// Skip the range filter for non date values.
							if ( DateTime::createFromFormat( 'Y-m-d', $post_date[0] ) && DateTime::createFromFormat( 'Y-m-d', $post_date[1] ) ) {
								// Attach hook to filter WHERE clause.
								add_filter( 'posts_where', array( $this, 'limit_date_range_query' ) );
								// Remove the filter after it is executed.
								add_action( 'posts_selection', array( $this, 'remove_limit_date_range_query' ) );
							}
						} else {
							// Else we are dealing with one date or both dates are the same (so need to find posts for a single day).
							if ( ! empty( $post_date[0] ) ) {
								$post_time = DateTime::createFromFormat( 'Y-m-d', $post_date[0] );
								// Skip non date values.
								if ( $post_time ) {
									$query->set( 'year', $post_time->format( 'Y' ) );
									$query->set( 'monthnum', $post_time->format( 'm' ) );
									$query->set( 'day', $post_time->format( 'd' ) );
								}
							}
						}
					}
				}
			}
			return $query;
		}

		/*
		 * check to set defaults - to be called after the shortcodes have been init so we can grab the wanted list of fields
		*/
		public function set_defaults() {
			global $wp_query;

			$categories = array();

			if ( isset( $wp_query->query['category_name'] ) ) {
				$category_params = ( preg_split( '/[,\+ ]/', esc_attr( $wp_query->query['category_name'] ) ) ); // explode with 2 delims

				foreach ( $category_params as $category_param ) {
					$category = get_category_by_slug( $category_param );
					if ( isset( $category->cat_ID ) ) {
						$categories[] = $category->cat_ID;
					}
				}
			}

			$this->defaults[ SF_FPRE . 'category' ] = $categories;

			// Grab search term for prefilling search input.
			if ( isset( $wp_query->query['s'] ) ) {
				$this->searchterm = trim( get_search_query() );
			}

			// Check to see if tag is set.
			$tags = array();

			if ( isset( $wp_query->query['tag'] ) ) {
				$tag_params = ( preg_split( '/[,\+ ]/', esc_attr( $wp_query->query['tag'] ) ) ); // Explode with 2 delims.

				foreach ( $tag_params as $tag_param ) {
					$tag = get_term_by( 'slug', $tag_param, 'post_tag' );
					if ( isset( $tag->term_id ) ) {
						$tags[] = $tag->term_id;
					}
				}
			}

			$this->defaults[ SF_FPRE . 'post_tag' ] = $tags;

			if ( isset( $wp_query->query ) && is_array( $wp_query->query ) ) {
				// Loop through all the query vars.
				foreach ( $wp_query->query as $key => $val ) {
					// Make sure the get is not a reserved get as they have already been handled above.
					if ( ! in_array( SF_FPRE . $key, $this->frmqreserved, true ) ) {
						// Now check it is a desired key.
						if ( in_array( $key, $this->taxonomylist, true ) ) {
							$taxslug    = $val;
							$tax_params = ( preg_split( '/[,\+ ]/', esc_attr( $taxslug ) ) );

							$taxs = array();
							foreach ( $tax_params as $tax_param ) {
								$tax = get_term_by( 'slug', $tax_param, $key );

								if ( isset( $tax->term_id ) ) {
									$taxs[] = $tax->term_id;
								}
							}
							$this->defaults[ SF_FPRE . $key ] = $taxs;
						}
					}
				}
			}
			$post_date = array( '', '' );
			if ( isset( $wp_query->query['post_date'] ) && is_string( $wp_query->query['post_date'] ) ) {
				$post_date = explode( '+', esc_attr( str_replace( ' ', '+', $wp_query->query['post_date'] ) ) );
				if ( count( $post_date ) === 1 ) {
					$post_date[1] = '';
				}
			}
			$this->defaults[ SF_FPRE . 'post_date' ] = $post_date;

			$post_types = array();
			if ( isset( $wp_query->query['post_types'] ) && is_string( $wp_query->query['post_types'] ) ) {
				$post_types = explode( ',', esc_attr( $wp_query->query['post_types'] ) );
			}
			$this->defaults[ SF_FPRE . 'post_types' ] = $post_types;

		}

		/*
		 * check to see if form has been submitted and handle vars
		*/
		public function check_posts() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- The form only redirects to a search URL, and page caches keep its HTML longer than a nonce is valid.
			if ( isset( $_POST[ SF_FPRE . 'submitted' ] ) ) {
				if ( $_POST[ SF_FPRE . 'submitted' ] === '1' ) {
					// Set var to confirm the form was posted.
					$this->has_form_posted = true;
				}
			}

			$taxcount = 0;

			/* Categories */
			if ( ( isset( $_POST[ SF_FPRE . 'category' ] ) ) && ( $this->has_form_posted ) ) {

				$the_post_cat = wp_unslash( $_POST[ SF_FPRE . 'category' ] );

				// Make the cat an array consistency.
				if ( ! is_array( $the_post_cat ) ) {
					$post_cat[] = $the_post_cat;
				} else {
					$post_cat = $the_post_cat;
				}
				$catarr = array();

				foreach ( $post_cat as $cat ) {
					$cat    = sanitize_text_field( $cat );
					$catobj = get_category( $cat );

					if ( isset( $catobj->slug ) ) {
						$catarr[] = $catobj->slug;
					}
				}

				if ( count( $catarr ) > 0 ) {
					$operator = '+'; // Default behaviour.

					// check to see if an operator has been specified - only applies with fields that use multiple selects such as checkboxes or multi selects
					if ( isset( $_POST[ SF_FPRE . 'category_operator' ] ) && is_string( $_POST[ SF_FPRE . 'category_operator' ] ) ) {
						$post_cat_operator = wp_unslash( $_POST[ SF_FPRE . 'category_operator' ] );
						if ( strtolower( $post_cat_operator ) === 'and' ) {
							$operator = '+';
						} elseif ( strtolower( $post_cat_operator ) === 'or' ) {
							$operator = ',';
						} else {
							$operator = '+';
						}
					}

					$categories = implode( $operator, $catarr );

					if ( get_option( 'permalink_structure' ) && ( $taxcount == 0 ) ) {
						$category_base    = ( get_option( 'category_base' ) === '' ) ? 'category' : get_option( 'category_base' );
						$category_path    = $category_base . '/' . $categories . '/';
						$this->urlparams .= $category_path;
					} else {
						if ( ! $this->hasqmark ) {
							$this->urlparams .= '?';
							$this->hasqmark   = true;
						} else {
							$this->urlparams .= '&';
						}

						$this->urlparams .= 'category_name=' . $categories;
					}

					$taxcount++;
				}
			}

			/* Tags */
			if ( ( isset( $_POST[ SF_FPRE . 'post_tag' ] ) ) && ( $this->has_form_posted ) ) {
				$the_post_tag = wp_unslash( $_POST[ SF_FPRE . 'post_tag' ] );

				// Make the tag an array consistency.
				if ( ! is_array( $the_post_tag ) ) {
					$post_tag[] = $the_post_tag;
				} else {
					$post_tag = $the_post_tag;
				}

				$tagarr = array();

				foreach ( $post_tag as $tag ) {
					$tag    = sanitize_text_field( $tag );
					$tagobj = get_tag( $tag );

					if ( isset( $tagobj->slug ) ) {
						$tagarr[] = $tagobj->slug;
					}
				}

				if ( count( $tagarr ) > 0 ) {
					$operator = '+'; // Default behaviour.

					// Check to see if an operator has been specified - only applies with fields that use multiple selects such as checkboxes or multi selects
					if ( isset( $_POST[ SF_FPRE . 'post_tag_operator' ] ) && is_string( $_POST[ SF_FPRE . 'post_tag_operator' ] ) ) {
						$post_tag_operator = wp_unslash( $_POST[ SF_FPRE . 'post_tag_operator' ] );
						if ( strtolower( $post_tag_operator ) === 'and' ) {
							$operator = '+';
						} elseif ( strtolower( $post_tag_operator ) === 'or' ) {
							$operator = ',';
						} else {
							$operator = '+';
						}
					}

					$tags = implode( $operator, $tagarr );

					if ( get_option( 'permalink_structure' ) && ( $taxcount === 0 ) ) {
						$tag_path         = 'tag/' . $tags . '/';
						$this->urlparams .= $tag_path;
					} else {
						if ( ! $this->hasqmark ) {
							$this->urlparams .= '?';
							$this->hasqmark   = true;
						} else {
							$this->urlparams .= '&';
						}
						$this->urlparams .= 'tag=' . $tags;
					}

					$taxcount++;
				}
			}

			// Now we have dealt with the all the special case fields - search, tags, categories, post_types, post_date.

			// Loop through the posted data - double check that it is the search form that has been posted, otherwise we
			// could be looping through the posts submitted from an entirely unrelated form.
			if ( $this->has_form_posted ) {
				foreach ( $_POST as $key => $val ) {

					if ( ! in_array( $key, $this->frmreserved, true ) ) {
						// if the key is not in the reserved array (ie, on a custom taxonomy - not tags, categories, search term, post type & post date)

						// Strip off all prefixes for custom fields - we just want to do a redirect - no processing.
						if ( strpos( $key, SF_FPRE ) === 0 ) {
							$key = substr( $key, strlen( SF_FPRE ) );
						}
						$prepped_val = wp_unslash( $val );
						$val_arr     = array();
						if ( ! is_array( $prepped_val ) ) {
							$val_arr[] = $prepped_val;
						} else {
							$val_arr = $prepped_val;
						}

						$taxarr = array();

						foreach ( $val_arr as $tax ) {
							$tax    = sanitize_text_field( $tax );
							$taxobj = get_term_by( 'id', $tax, $key );

							if ( isset( $taxobj->slug ) ) {
								$taxarr[] = $taxobj->slug;
							}
						}

						if ( count( $taxarr ) > 0 ) {
							$operator = '+'; // Default behaviour.

							// Check to see if an operator has been specified - only applies with fields that use multiple
							// selects such as checkboxes or multi selects.
							if ( isset( $_POST[ SF_FPRE . $key . '_operator' ] ) && is_string( $_POST[ SF_FPRE . $key . '_operator' ] ) ) {
								if ( strtolower( $_POST[ SF_FPRE . $key . '_operator' ] ) === 'and' ) {
									$operator = '+';
								} elseif ( strtolower( $_POST[ SF_FPRE . $key . '_operator' ] ) === 'or' ) {
									$operator = ',';
								} else {
									$operator = '+';
								}
							}

							$taxs = implode( $operator, $taxarr );

							// *Due to some new wierd rewrite in WordPress, the first taxonomy which get rewritten
							// to /taxonomyname/taxonomyvalue only uses the first value of an array - so do it manually.
							if ( get_option( 'permalink_structure' ) && ( $taxcount === 0 ) ) {
								$key_taxonomy = get_taxonomy( $key );

								$tax_path = $key . '/' . $taxs . '/';
								if ( ( isset( $key_taxonomy->rewrite ) ) && ( isset( $key_taxonomy->rewrite['slug'] ) ) ) {
									$tax_path = $key_taxonomy->rewrite['slug'] . '/' . $taxs . '/';
								}

								$this->urlparams .= $tax_path;
							} else {
								if ( ! $this->hasqmark ) {
									$this->urlparams .= '?';
									$this->hasqmark   = true;
								} else {
									$this->urlparams .= '&';
								}
								$this->urlparams .= $key . '=' . $taxs;
							}
							$taxcount++;
						}
					}
				}
			}

			/* Search input */
			if ( ( isset( $_POST[ SF_FPRE . 'search' ] ) ) && ( $this->has_form_posted ) ) {
				$this->searchterm = trim( sanitize_text_field( wp_unslash( $_POST[ SF_FPRE . 'search' ] ) ) );
				if ( $this->searchterm !== '' ) {
					if ( ! $this->hasqmark ) {
						$this->urlparams .= '?';
						$this->hasqmark   = true;
					} else {
						$this->urlparams .= '&';
					}

					$this->urlparams     .= 's=' . rawurlencode( $this->searchterm );
					$this->hassearchquery = true;
				}
			}
			if ( ! $this->hassearchquery ) {
				if ( ( isset( $_POST[ SF_FPRE . 'add_search_param' ] ) ) && ( $this->has_form_posted ) ) {
					// This is only set when a search box is displayed - it tells S&F to append a blank search to the URL to indicate
					// a search has been submitted with no terms, however, still load the search template.
					if ( ! $this->hasqmark ) {
						$this->urlparams .= '?';
						$this->hasqmark   = true;
					} else {
						$this->urlparams .= '&';
					}
					$this->urlparams .= 's=';
				}
			}

			/* Post types */
			if ( ( isset( $_POST[ SF_FPRE . 'post_types' ] ) ) && ( $this->has_form_posted ) ) {
				$the_post_types = wp_unslash( $_POST[ SF_FPRE . 'post_types' ] );

				// Make the post an array consistency.
				if ( ! is_array( $the_post_types ) ) {
					$post_types_arr[] = $the_post_types;
				} else {
					$post_types_arr = $the_post_types;
				}

				$num_post_types = count( $post_types_arr );

				for ( $i = 0; $i < $num_post_types; $i++ ) {
					if ( $post_types_arr[ $i ] === '0' ) {
						$post_types_arr[ $i ] = 'all';
					} else {
						$post_types_arr[ $i ] = sanitize_text_field( $post_types_arr[ $i ] );
					}
				}

				if ( count( $post_types_arr ) > 0 ) {
					$operator   = ','; // Default behaviour.
					$post_types = implode( $operator, $post_types_arr );

					if ( ! $this->hasqmark ) {
						$this->urlparams .= '?';
						$this->hasqmark   = true;
					} else {
						$this->urlparams .= '&';
					}
					$this->urlparams .= 'post_types=' . $post_types;
				}
			}

			/* Post date */
			if ( ( isset( $_POST[ SF_FPRE . 'post_date' ] ) ) && ( $this->has_form_posted ) ) {
				$the_post_date = wp_unslash( $_POST[ SF_FPRE . 'post_date' ] );

				// Make the post an array consistency.
				if ( ! is_array( $the_post_date ) ) {
					$post_date_arr[] = $the_post_date;
				} else {
					$post_date_arr = $the_post_date;
				}

				$num_post_date = count( $post_date_arr );

				for ( $i = 0; $i < $num_post_date; $i++ ) {
					if ( $post_date_arr[ $i ] == '0' ) {
						$post_date_arr[ $i ] = 'all';
					} else {
						$post_date_arr[ $i ] = sanitize_text_field( $post_date_arr[ $i ] );
					}
				}

				if ( count( $post_date_arr ) > 0 ) {
					$post_date_count = count( $post_date_arr );

					if ( $post_date_count == 2 ) {
						// See if there are 2 elements in arr (second date range selector).
						if ( ( $post_date_arr[0] !== '' ) && ( $post_date_arr[1] === '' ) ) {
							$post_date = $post_date_arr[0];
						} elseif ( $post_date_arr[1] === '' ) {
							// If second date range is blank then remove the array element - this removes the addition of a '+' by implode below and only use first element.
							unset( $post_date_arr[1] );
						} elseif ( $post_date_arr[0] === '' ) {
							$post_date = '+' . $post_date_arr[1];
						} else {
							$post_date = implode( '+', array_filter( $post_date_arr ) );
						}
					} else {
						$post_date = $post_date_arr[0];
					}

					if ( isset( $post_date ) ) {
						if ( $post_date != '' ) {
							if ( ! $this->hasqmark ) {
								$this->urlparams .= '?';
								$this->hasqmark   = true;
							} else {
								$this->urlparams .= '&';
							}
							$this->urlparams .= 'post_date=' . $post_date;
						}
					}
				}
			}

			if ( $this->has_form_posted ) {
				// If the search has been posted, redirect to the newly formed url with all the right params.
				if ( $this->urlparams === '/' ) {
					// Check to see if url params are set, if not ("/") then add "?s=" to force load search results,
					// without this it would redirect to the homepage, which may be a custom page with no blog items/results.
					$this->urlparams .= '?s=';
				}

				if ( $this->urlparams == '/?s=' ) {
					// If a blank search was submitted - need to check for this string here in case `add_search_param`
					// has already added a "?s=" to the url.
					$empty_search_url = isset( $_POST[ SF_FPRE . 'empty_search_url' ] ) && is_string( $_POST[ SF_FPRE . 'empty_search_url' ] ) ? esc_url_raw( wp_unslash( $_POST[ SF_FPRE . 'empty_search_url' ] ) ) : '';
					if ( $empty_search_url !== '' ) {
						$signature = isset( $_POST[ SF_FPRE . 'empty_search_url_signature' ] ) && is_string( $_POST[ SF_FPRE . 'empty_search_url_signature' ] ) ? sanitize_text_field( wp_unslash( $_POST[ SF_FPRE . 'empty_search_url_signature' ] ) ) : '';
						if ( hash_equals( $this->sign_empty_search_url( $empty_search_url ), $signature ) ) {
							// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The form signed this URL from its shortcode's attribute, so it may be off-site.
							wp_redirect( $empty_search_url );
							exit;
						}
						// Unsigned URLs go through `wp_validate_redirect()`, which allows this site and `allowed_redirect_hosts`.
						wp_safe_redirect( wp_validate_redirect( $empty_search_url, home_url() . $this->urlparams ) );
						exit;
					}
				}
				wp_safe_redirect( home_url() . $this->urlparams );
				exit;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}

		/**
		 * Sign empty search URLs to prevent redirects to arbitrary URLs.
		 *
		 * Hashes the URL and blog ID with no user or time data, to stay valid in cached pages.
		 *
		 * @since 1.2.19
		 *
		 * @param string $url The URL, through `esc_url_raw()`.
		 * @return string The signature.
		 */
		private function sign_empty_search_url( $url ) {
			return $this->sign( 'searchandfilter_empty_search_url|' . get_current_blog_id() . '|' . $url );
		}

		/**
		 * Get the SHA-256 HMAC of a value, keyed with the site's nonce salt.
		 *
		 * The same as `wp_hash( $data, 'nonce', 'sha256' )`, whose `$algo` parameter needs WordPress 6.8.
		 *
		 * @since 1.2.19
		 *
		 * @param string $data The value.
		 * @return string The signature: 64 hexadecimal characters.
		 */
		private function sign( $data ) {
			return hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) );
		}

		/**
		 * Get public, publicly queryable and searchable post types.
		 *
		 * @since 1.2.19
		 *
		 * @return string[] The post type names.
		 */
		private function get_listable_post_types() {
			return get_post_types(
				array(
					'public'              => true,
					'publicly_queryable'  => true,
					'exclude_from_search' => false,
				),
				'names',
				'or'
			);
		}

		/**
		 * Trim and lowercase post type names.
		 *
		 * @since 1.2.19
		 *
		 * @param string[] $post_types The post type names.
		 * @return string[] The normalized names.
		 */
		private function normalize_post_types( $post_types ) {
			return array_map( 'strtolower', array_map( 'trim', $post_types ) );
		}

		/**
		 * Get the hidden post types an admin can allow: the registered post types outside `get_listable_post_types()`,
		 * except WordPress's own, such as revisions, patterns and templates, which are never searchable.
		 *
		 * @since 1.2.19
		 *
		 * @return string[] The post type names.
		 */
		public function get_hidden_post_types() {
			return array_values( array_diff( get_post_types( array( '_builtin' => false ), 'names' ), $this->get_listable_post_types() ) );
		}

		/**
		 * Get the post type settings an admin saved.
		 *
		 * @since 1.2.19
		 *
		 * @return array {
		 *     @type string[] $allowed   The hidden post types an admin ticked.
		 *     @type string[] $denied    The hidden post types an admin unticked, which are never learned.
		 *     @type string[] $dismissed The requested post types the notice has mentioned.
		 * }
		 */
		public function get_post_types_settings() {
			$settings = get_option( self::POST_TYPES_OPTION );
			$settings = is_array( $settings ) ? $settings : array();
			foreach ( array( 'allowed', 'denied', 'dismissed' ) as $key ) {
				$settings[ $key ] = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? array_values( array_filter( $settings[ $key ], 'is_string' ) ) : array();
			}
			return $settings;
		}

		/**
		 * Get what the plugin recorded about post types: when it first ran, and the hidden post types forms named.
		 *
		 * The first request of any kind creates the option. Posts above `max_id`, and posts modified from `since`,
		 * have changed since then.
		 *
		 * @since 1.2.19
		 *
		 * @return array {
		 *     @type int   $since     The GMT timestamp of the first request.
		 *     @type int   $max_id    The highest post ID at that time.
		 *     @type array $learned   The hidden post types found in existing shortcodes, as type => array( url, time ).
		 *     @type array $requested The hidden post types forms and search links named that aren't searchable,
		 *                            as type => array( url, time, source ).
		 * }
		 */
		public function get_seen_post_types() {
			$seen = get_option( self::SEEN_POST_TYPES_OPTION );
			if ( ! is_array( $seen ) || ! isset( $seen['since'], $seen['max_id'] ) ) {
				global $wpdb;
				$seen = array(
					'since'     => time(),
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A single read, when the option is created.
					'max_id'    => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
					'learned'   => array(),
					'requested' => array(),
				);
				add_option( self::SEEN_POST_TYPES_OPTION, $seen );
				// Another request may have created it first.
				$stored = get_option( self::SEEN_POST_TYPES_OPTION );
				$seen   = is_array( $stored ) && isset( $stored['since'], $stored['max_id'] ) ? $stored : $seen;
			}
			foreach ( array( 'learned', 'requested' ) as $key ) {
				$seen[ $key ] = isset( $seen[ $key ] ) && is_array( $seen[ $key ] ) ? $seen[ $key ] : array();
			}
			return $seen;
		}

		/**
		 * Get the hidden post types visitors can search: those an admin ticked and those found in existing shortcodes,
		 * except those an admin unticked.
		 *
		 * @since 1.2.19
		 *
		 * @return string[] The post type names.
		 */
		public function get_searchable_hidden_post_types() {
			$settings = $this->get_post_types_settings();
			$seen     = $this->get_seen_post_types();
			$types    = array_diff( array_merge( $settings['allowed'], array_map( 'strval', array_keys( $seen['learned'] ) ) ), $settings['denied'] );
			return array_values( array_intersect( array_unique( $types ), $this->get_hidden_post_types() ) );
		}

		/**
		 * Check whether a post has changed since the plugin first ran with the allowed post types.
		 *
		 * A new post's dates can be set by its author, so its ID decides. A missing post counts as changed.
		 *
		 * @since 1.2.19
		 *
		 * @param WP_Post|null $post The post.
		 * @return bool
		 */
		private function is_post_changed( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return true;
			}
			$seen = $this->get_seen_post_types();
			if ( $post->ID > (int) $seen['max_id'] || (int) strtotime( $post->post_modified_gmt . ' GMT' ) >= (int) $seen['since'] ) {
				return true;
			}
			return metadata_exists( 'post', $post->ID, self::CHANGED_META_KEY );
		}

		/**
		 * Get the post types named by the `[searchandfilter]` shortcodes in a value.
		 *
		 * Reads strings, and the strings in arrays, objects and JSON. Escaped shortcodes (`[[searchandfilter]]`) don't count.
		 *
		 * @since 1.2.19
		 *
		 * @param mixed $content The value.
		 * @return string[] The post type names, through `normalize_post_types()`.
		 */
		private function get_shortcode_post_types( $content ) {
			$post_types = array();
			if ( is_object( $content ) ) {
				$content = get_object_vars( $content );
			}
			if ( is_array( $content ) ) {
				foreach ( $content as $item ) {
					$post_types = array_merge( $post_types, $this->get_shortcode_post_types( $item ) );
				}
				return array_values( array_unique( $post_types ) );
			}
			if ( ! is_string( $content ) || strpos( $content, '[searchandfilter' ) === false ) {
				return $post_types;
			}
			$decoded = json_decode( $content, true );
			if ( is_array( $decoded ) ) {
				return $this->get_shortcode_post_types( $decoded );
			}
			preg_match_all( '/' . get_shortcode_regex( array( 'searchandfilter' ) ) . '/', $content, $shortcodes, PREG_SET_ORDER );
			foreach ( $shortcodes as $shortcode ) {
				if ( $shortcode[1] === '[' && $shortcode[6] === ']' ) {
					continue;
				}
				$atts = shortcode_parse_atts( $shortcode[3] );
				if ( is_array( $atts ) && isset( $atts['post_types'] ) && is_string( $atts['post_types'] ) ) {
					$post_types = array_merge( $post_types, $this->normalize_post_types( explode( ',', $atts['post_types'] ) ) );
				}
			}
			return array_values( array_unique( $post_types ) );
		}

		/**
		 * Get the post types named by the shortcodes a post has stored: in its content, excerpt and meta, and in the
		 * unchanged, published synced patterns it shows.
		 *
		 * @since 1.2.19
		 *
		 * @param WP_Post $post  The post.
		 * @param int     $depth How many synced patterns deep this post is.
		 * @return string[] The post type names.
		 */
		private function get_stored_post_types( $post, $depth = 0 ) {
			$post_types = $this->get_shortcode_post_types( array( $post->post_content, $post->post_excerpt ) );
			foreach ( (array) get_post_meta( $post->ID ) as $meta_key => $meta_values ) {
				// oEmbed caches hold other sites' HTML.
				if ( self::CHANGED_META_KEY === (string) $meta_key || strpos( (string) $meta_key, '_oembed_' ) === 0 ) {
					continue;
				}
				foreach ( (array) $meta_values as $meta_value ) {
					if ( is_string( $meta_value ) && strpos( $meta_value, '[searchandfilter' ) !== false ) {
						$post_types = array_merge( $post_types, $this->get_shortcode_post_types( maybe_unserialize( $meta_value ) ) );
					}
				}
			}
			if ( $depth < 3 && preg_match_all( '/<!--\s+wp:block\s+(\{.*?\})\s+\/?-->/s', $post->post_content, $blocks ) ) {
				foreach ( $blocks[1] as $attributes ) {
					$attributes = json_decode( $attributes, true );
					$pattern    = is_array( $attributes ) && isset( $attributes['ref'] ) && is_numeric( $attributes['ref'] ) ? get_post( (int) $attributes['ref'] ) : null;
					if ( $pattern instanceof WP_Post && $pattern->post_type === 'wp_block' && $pattern->post_status === 'publish' && ! $this->is_post_changed( $pattern ) ) {
						$post_types = array_merge( $post_types, $this->get_stored_post_types( $pattern, $depth + 1 ) );
					}
				}
			}
			return array_values( array_unique( $post_types ) );
		}

		/**
		 * Check whether a widget is rendering the form: one of the widget text filters is running on a widget's text.
		 *
		 * @since 1.2.19
		 *
		 * @return bool
		 */
		private function is_widget_form() {
			return ! empty( $this->widget_texts ) && is_string( end( $this->widget_texts ) ) && in_array( current_filter(), self::$widget_filters, true );
		}

		/**
		 * Get the URL to show an admin for a form that named a post type: the post's permalink when the form is in a
		 * post's content, or when the request isn't a page view (the editor renders a post as it saves it). Otherwise
		 * the URL of the page being viewed.
		 *
		 * @since 1.2.19
		 *
		 * @return string The URL, or an empty string.
		 */
		private function get_form_url() {
			$post         = get_post();
			$is_page_view = ! ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) );
			if ( $post instanceof WP_Post && ( doing_filter( 'the_content' ) || ! $is_page_view ) ) {
				return (string) get_permalink( $post );
			}
			return $is_page_view ? $this->get_request_url() : '';
		}

		/**
		 * Get the URL of the current request, to show an admin where a form named a post type.
		 *
		 * @since 1.2.19
		 *
		 * @return string The URL, or an empty string.
		 */
		private function get_request_url() {
			if ( ! isset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['HTTP_HOST'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
				return '';
			}
			return substr( esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . wp_unslash( $_SERVER['HTTP_HOST'] ) . wp_unslash( $_SERVER['REQUEST_URI'] ) ), 0, 300 );
		}

		/**
		 * Record hidden post types as learned (found in existing shortcodes, so searchable) or requested (named by a
		 * form or a search link, and not searchable until an admin ticks them).
		 *
		 * Writes the option only for a post type it doesn't hold yet. Skips post types an admin unticked.
		 *
		 * @since 1.2.19
		 *
		 * @param string   $group       `learned` or `requested`.
		 * @param string[] $post_types The post type names.
		 * @param string   $url        Where they were seen.
		 * @param string   $source     For requested post types: `form` or `link`.
		 * @param string   $place      `widget` when a widget's form named them, or an empty string.
		 */
		private function record_post_types( $group, $post_types, $url, $source = 'form', $place = '' ) {
			$settings   = $this->get_post_types_settings();
			$seen       = $this->get_seen_post_types();
			$post_types = array_diff( array_intersect( $post_types, $this->get_hidden_post_types() ), $settings['denied'], array_map( 'strval', array_keys( $seen['learned'] ) ) );
			if ( 'requested' === $group ) {
				$post_types = array_diff( $post_types, $settings['allowed'], array_map( 'strval', array_keys( $seen['requested'] ) ) );
			}
			if ( empty( $post_types ) ) {
				return;
			}
			foreach ( $post_types as $post_type ) {
				$seen[ $group ][ $post_type ] = array(
					'url'  => $url,
					'time' => time(),
				);
				if ( '' !== $place ) {
					$seen[ $group ][ $post_type ]['place'] = $place;
				}
				if ( 'requested' === $group ) {
					$seen['requested'][ $post_type ]['source'] = $source;
				} else {
					unset( $seen['requested'][ $post_type ] );
				}
			}
			update_option( self::SEEN_POST_TYPES_OPTION, $seen );
		}

		/**
		 * Check whether the form being rendered is an existing one, so the hidden post type it names can be learned.
		 *
		 * The form's text has to come from somewhere a user who can't manage the site couldn't have written since the
		 * plugin first ran: the stored content of an unchanged, published post, a widget's stored text, or PHP.
		 * A block, a comment or another post can put a shortcode into a page as it renders: none of those count.
		 *
		 * @since 1.2.19
		 *
		 * @param string $post_type The hidden post type name.
		 * @return bool
		 */
		private function is_existing_form( $post_type ) {
			global $wp_current_filter, $wp_query;

			// A preview shows an autosave as the post's content.
			if ( is_preview() || is_customize_preview() ) {
				return false;
			}

			$post = get_post();

			// In post content: the post has stored the post type, and hasn't changed.
			if ( doing_filter( 'the_content' ) ) {
				return $post instanceof WP_Post && $post->post_status === 'publish' && ! $this->is_post_changed( $post ) && in_array( $post_type, $this->get_stored_post_types( $post ), true );
			}

			$block = class_exists( 'WP_Block_Supports' ) ? WP_Block_Supports::$block_to_render : null;

			// In a widget: the widget's stored text names the post type. A block in the widget may print other text.
			if ( ! empty( $this->widget_texts ) ) {
				$widget_text = end( $this->widget_texts );
				return null === $block && in_array( current_filter(), self::$widget_filters, true ) && is_string( $widget_text ) && in_array( $post_type, $this->get_shortcode_post_types( $widget_text ), true );
			}

			// From PHP, such as a theme template: for a time after the plugin first ran, on a page view.
			$seen = $this->get_seen_post_types();
			if ( time() > (int) $seen['since'] + self::LEARNING_DAYS * DAY_IN_SECONDS ) {
				return false;
			}
			if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
				return false;
			}
			// A filter is running on some text, such as a custom field's or an excerpt's.
			if ( ! function_exists( 'did_filter' ) ) {
				return false;
			}
			foreach ( (array) $wp_current_filter as $hook ) {
				if ( did_filter( $hook ) > 0 ) {
					return false;
				}
			}
			// A block is printing text, such as Latest Posts printing other posts' content. A template part runs the
			// shortcodes in its own stored content before its blocks render.
			if ( null !== $block && ( ! isset( $block['blockName'] ) || 'core/template-part' !== $block['blockName'] ) ) {
				return false;
			}
			// The post on screen, or in a loop, may hold the text. Before the loop of an archive, the global post is only the first result.
			$first = $wp_query instanceof WP_Query && $wp_query->post instanceof WP_Post ? $wp_query->post->ID : 0;
			if ( $post instanceof WP_Post && ( is_singular() || in_the_loop() || $post->ID !== $first ) && $this->is_post_changed( $post ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Remove the hidden post types visitors can't search from the post types a form names.
		 *
		 * Learns the hidden post types of an existing form first. Records the others for an admin to review.
		 *
		 * @since 1.2.19
		 *
		 * @param string[] $post_types The post types the shortcode names.
		 * @return string[] The post types the form shows.
		 */
		private function get_form_post_types( $post_types ) {
			// Every post type outside the listable ones is removed unless it is searchable: WordPress's own never are.
			$hidden = array_intersect( array_unique( $this->normalize_post_types( $post_types ) ), array_diff( get_post_types( array(), 'names' ), $this->get_listable_post_types() ) );
			$hidden = array_diff( $hidden, $this->get_searchable_hidden_post_types() );
			if ( empty( $hidden ) ) {
				return $post_types;
			}
			$settings = $this->get_post_types_settings();
			$learned  = array();
			foreach ( array_intersect( array_diff( $hidden, $settings['denied'] ), $this->get_hidden_post_types() ) as $post_type ) {
				if ( $this->is_existing_form( $post_type ) ) {
					$learned[] = $post_type;
				}
			}
			$place = $this->is_widget_form() ? 'widget' : '';
			$url   = 'widget' === $place ? '' : $this->get_form_url();
			$this->record_post_types( 'learned', $learned, $url, 'form', $place );
			$hidden = array_diff( $hidden, $learned );
			$this->record_post_types( 'requested', $hidden, $url, 'form', $place );

			$shown = array();
			foreach ( $post_types as $post_type ) {
				if ( ! in_array( strtolower( trim( $post_type ) ), $hidden, true ) ) {
					$shown[] = $post_type;
				}
			}
			return empty( $shown ) ? array( 'all' ) : $shown;
		}

		/**
		 * Learn the hidden post types an unchanged post's shortcodes name, then mark the post as changed.
		 *
		 * Runs before the post's first change since the plugin first ran, while it still holds its existing content.
		 *
		 * @since 1.2.19
		 *
		 * @param int $post_id The post ID.
		 */
		public function learn_before_post_change( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post || $post->post_type === 'revision' || $this->is_post_changed( $post ) ) {
				return;
			}
			if ( $post->post_status === 'publish' ) {
				$this->record_post_types( 'learned', $this->get_stored_post_types( $post ), (string) get_permalink( $post ) );
			}
			add_post_meta( $post->ID, self::CHANGED_META_KEY, time(), true );
		}

		/**
		 * Before meta is added to a post: learn the post's existing post types if the meta could hold a shortcode.
		 *
		 * @since 1.2.19
		 *
		 * @param int    $post_id    The post ID.
		 * @param string $meta_key   The meta key.
		 * @param mixed  $meta_value The meta value.
		 */
		public function learn_before_meta_add( $post_id, $meta_key, $meta_value ) {
			if ( self::CHANGED_META_KEY === $meta_key || ! is_string( $meta_key ) ) {
				return;
			}
			try {
				$text = is_string( $meta_value ) ? $meta_value : serialize( $meta_value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Only searched for text.
			} catch ( Exception $e ) {
				$text = 'searchandfilter';
			}
			if ( stripos( $text, 'searchandfilter' ) !== false ) {
				$this->learn_before_post_change( $post_id );
			}
		}

		/**
		 * Before a post's meta is updated: learn the post's existing post types if the meta could hold a shortcode.
		 *
		 * @since 1.2.19
		 *
		 * @param int    $meta_id    The meta ID.
		 * @param int    $post_id    The post ID.
		 * @param string $meta_key   The meta key.
		 * @param mixed  $meta_value The meta value.
		 */
		public function learn_before_meta_update( $meta_id, $post_id, $meta_key, $meta_value ) {
			$this->learn_before_meta_add( $post_id, $meta_key, $meta_value );
		}

		/**
		 * Keep a widget's stored text while its filters run, to check the shortcodes it renders against.
		 *
		 * @since 1.2.19
		 *
		 * @param mixed $text     The widget's text, before blocks and shortcodes render.
		 * @param mixed $instance The widget's settings.
		 * @param mixed $widget   The widget.
		 * @return mixed The text.
		 */
		public function open_widget_text( $text, $instance = null, $widget = null ) {
			$this->widget_texts[] = $widget instanceof WP_Widget && is_string( $text ) ? $text : null;
			return $text;
		}

		/**
		 * Drop a widget's stored text after its filters ran.
		 *
		 * @since 1.2.19
		 *
		 * @param mixed $text The widget's text.
		 * @return mixed The text.
		 */
		public function close_widget_text( $text ) {
			array_pop( $this->widget_texts );
			return $text;
		}

		/**
		 * Save the hidden post types an admin ticked.
		 *
		 * The unticked ones that forms named are never learned again. Clears the requested post types.
		 *
		 * @since 1.2.19
		 *
		 * @param string[] $ticked The ticked post type names.
		 */
		public function save_post_types_settings( $ticked ) {
			$hidden   = $this->get_hidden_post_types();
			$settings = $this->get_post_types_settings();
			$seen     = $this->get_seen_post_types();
			$allowed  = array_values( array_intersect( $hidden, array_filter( (array) $ticked, 'is_string' ) ) );
			$named    = array_merge( $settings['allowed'], $settings['denied'], array_map( 'strval', array_keys( $seen['learned'] ) ), array_map( 'strval', array_keys( $seen['requested'] ) ) );
			update_option(
				self::POST_TYPES_OPTION,
				array(
					'allowed'   => $allowed,
					'denied'    => array_values( array_diff( array_unique( $named ), $allowed ) ),
					'dismissed' => array(),
				)
			);
			$seen['requested'] = array();
			update_option( self::SEEN_POST_TYPES_OPTION, $seen );
		}

		/**
		 * Get the post types the admin notice mentions: those a form named that aren't searchable, and that the notice
		 * hasn't mentioned before it was dismissed.
		 *
		 * @since 1.2.19
		 *
		 * @return string[] The post type names.
		 */
		public function get_notice_post_types() {
			$settings   = $this->get_post_types_settings();
			$seen       = $this->get_seen_post_types();
			$post_types = array();
			foreach ( $seen['requested'] as $post_type => $request ) {
				if ( ! isset( $request['source'] ) || 'form' === $request['source'] ) {
					$post_types[] = (string) $post_type;
				}
			}
			return array_values( array_intersect( array_diff( $post_types, $settings['dismissed'], $settings['denied'], $settings['allowed'] ), $this->get_hidden_post_types() ) );
		}

		/**
		 * Dismiss the admin notice for the post types it mentions now.
		 *
		 * @since 1.2.19
		 */
		public function dismiss_post_types_notice() {
			$settings              = $this->get_post_types_settings();
			$settings['dismissed'] = array_values( array_unique( array_merge( $settings['dismissed'], $this->get_notice_post_types() ) ) );
			update_option( self::POST_TYPES_OPTION, $settings );
		}

		public function get_search_filter_form( $submitlabel, $search_placeholder, $fields, $types, $labels, $hierarchical, $hide_empty, $show_count, $post_types, $order_by, $order_dir, $operators, $all_items_labels, $empty_search_url, $add_search_param, $class ) {
			$returnvar = '';

			$addclass = '';
			if ( $class != '' ) {
				$addclass = ' ' . $class;
			}

			$returnvar .= '
				<form action="" method="post" class="searchandfilter' . esc_attr( $addclass ) . '">
					<div>';

			if ( ! in_array( 'post_types', $fields, true ) ) {
				// Then the user has not added it to the fields list so the user does not want a post types
				// drop down... so add (if any) the post types to a hidden attribute.
				if ( ( $post_types !== '' ) && ( is_array( $post_types ) ) ) {
					foreach ( $post_types as $post_type ) {
						$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE ) . 'post_types[]" value="' . esc_attr( $post_type ) . '" />';
					}
				}
			}
			$returnvar .= '<ul>';
			$i          = 0;

			foreach ( $fields as $field ) {
				// Special cases - post_types & post_date, all others assumed regular wp taxonomy.
				if ( $field === 'search' ) {
					$returnvar .= '<li>';
					if ( $labels[ $i ] !== '' ) {
						$returnvar .= '<h4>' . wp_kses_post( $labels[ $i ] ) . '</h4>';
					}
					$clean_searchterm = esc_attr( $this->searchterm );
					$returnvar       .= '<input type="text" name="' . esc_attr( SF_FPRE ) . 'search" placeholder="' . esc_attr( $search_placeholder ) . '" value="' . esc_attr( $clean_searchterm ) . '">';
					$returnvar       .= '</li>';
				} elseif ( $field === 'post_types' ) {
					// Build field array.
					$returnvar .= $this->build_post_type_element( $types, $labels, $post_types, $field, $all_items_labels, $i );
				} elseif ( $field === 'post_date' ) {
					$returnvar .= $this->build_post_date_element( $labels, $i, $types, $field );
				} else {
					$returnvar .= $this->build_taxonomy_element( $types, $labels, $field, $hierarchical, $hide_empty, $show_count, $order_by, $order_dir, $operators, $all_items_labels, $i );
				}
				$i++;

			}

			$returnvar .= '<li>';

			if ( $add_search_param === 1 ) {
				$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE ) . 'add_search_param" value="1" />';
			}

			if ( $empty_search_url !== '' ) {
				$empty_search_url_attribute = esc_url( html_entity_decode( $empty_search_url ) );

				$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE ) . 'empty_search_url" value="' . $empty_search_url_attribute . '" />';
				// Sign the attribute as decoded by a browser and passed through `esc_url_raw()` by the form handler.
				$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE ) . 'empty_search_url_signature" value="' . esc_attr( $this->sign_empty_search_url( esc_url_raw( html_entity_decode( $empty_search_url_attribute, ENT_QUOTES ) ) ) ) . '" />';
			}

			$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE ) . 'submitted" value="1"><input type="submit" value="' . esc_attr( $submitlabel ) . '"></li>';
			$returnvar .= '</ul>';
			$returnvar .= '</div></form>';

			return $returnvar;
		}

		public function build_post_date_element( $labels, $i, $types, $field ) {
			$returnvar = '';

			$taxonomychildren = array();

			$taxonomychildren = (object) $taxonomychildren;

			$returnvar .= '<li>';

			if ( $labels[ $i ] !== '' ) {
				$returnvar .= '<h4>' . wp_kses_post( $labels[ $i ] ) . '</h4>';
			}

			if ( $types[ $i ] === 'date' ) {
				$returnvar .= $this->generate_date( $taxonomychildren, $field, $this->tagid );
			}
			if ( $types[ $i ] === 'daterange' ) {
				$returnvar .= $this->generate_date( $taxonomychildren, $field, 0 );
				$returnvar .= '</li><li>';
				$returnvar .= $this->generate_date( $taxonomychildren, $field, 1 );
			}
			$returnvar .= '</li>';

			return $returnvar;
		}


		public function build_post_type_element( $types, $labels, $post_types, $field, $all_items_labels, $i ) {
			$returnvar        = '';
			$taxonomychildren = array();
			$post_type_count  = count( $post_types );

			// Then check the post types array.
			if ( is_array( $post_types ) ) {
				if ( ( $post_type_count === 1 ) && ( $post_types[0] === 'all' ) ) {
					$args     = array( 'public' => true );
					$output   = 'object';
					$operator = 'and';

					$post_types_objs = get_post_types( $args, $output, $operator );

					$post_types = array();

					foreach ( $post_types_objs  as $post_type ) {
						if ( $post_type->name !== 'attachment' ) {
							$tempobject             = array();
							$tempobject['term_id']  = $post_type->name;
							$tempobject['cat_name'] = $post_type->labels->name;

							$taxonomychildren[] = (object) $tempobject;

							$post_types[] = $post_type->name;

						}
					}
					$post_type_count = count( $post_types_objs );

				} else {
					foreach ( $post_types as $post_type ) {
						$post_type_data = get_post_type_object( $post_type );

						if ( $post_type_data ) {
							$tempobject             = array();
							$tempobject['term_id']  = $post_type;
							$tempobject['cat_name'] = $post_type_data->labels->name;

							$taxonomychildren[] = (object) $tempobject;
						}
					}
				}
			}
			$taxonomychildren = (object) $taxonomychildren;

			$returnvar .= '<li>';

			$post_type_labels                  = array();
			$post_type_labels['name']          = 'Post Types';
			$post_type_labels['singular_name'] = 'Post Type';
			$post_type_labels['search_items']  = 'Search Post Types';

			if ( $all_items_labels[ $i ] !== '' ) {
				$post_type_labels['all_items'] = $all_items_labels[ $i ];
			} else {
				$post_type_labels['all_items'] = 'All Post Types';
			}

			$post_type_labels = (object) $post_type_labels;

			if ( $labels[ $i ] != '' ) {
				$returnvar .= '<h4>' . wp_kses_post( $labels[ $i ] ) . '</h4>';
			}

			if ( $post_type_count > 0 ) {
				$defaultval = implode( ',', $post_types );
			} else {
				$defaultval = 'all';
			}

			if ( $types[ $i ] === 'select' ) {
				$returnvar .= $this->generate_select( $taxonomychildren, $field, $this->tagid, $post_type_labels, $defaultval );
			} elseif ( $types[ $i ] === 'checkbox' ) {
				$returnvar .= $this->generate_checkbox( $taxonomychildren, $field, $this->tagid );
			} elseif ( $types[ $i ] === 'radio' ) {
				$returnvar .= $this->generate_radio( $taxonomychildren, $field, $this->tagid, $post_type_labels, $defaultval );
			}
			$returnvar .= '</li>';

			return $returnvar;
		}

		// Gets all the data for the taxonomy then display as form element.
		public function build_taxonomy_element( $types, $labels, $taxonomy, $hierarchical, $hide_empty, $show_count, $order_by, $order_dir, $operators, $all_items_labels, $i ) {
			$returnvar = '';

			$taxonomydata = get_taxonomy( $taxonomy );

			if ( $taxonomydata ) {
				$returnvar .= '<li>';

				if ( $labels[ $i ] !== '' ) {
					$returnvar .= '<h4>' . wp_kses_post( $labels[ $i ] ) . '</h4>';
				}

				$args = array(
					'sf_name'            => SF_FPRE . $taxonomy,
					'taxonomy'           => $taxonomy,
					'hierarchical'       => false,
					'child_of'           => 0,
					'echo'               => false,
					'hide_if_empty'      => false,
					'hide_empty'         => true,
					'order'              => $order_dir[ $i ],
					'orderby'            => $order_by[ $i ],
					'show_option_none'   => '',
					'show_count'         => '0',
					'show_option_all'    => '',
					'show_option_all_sf' => '',
				);

				if ( isset( $hierarchical[ $i ] ) ) {
					if ( $hierarchical[ $i ] == 1 ) {
						$args['hierarchical'] = true;
					}
				}

				if ( isset( $hide_empty[ $i ] ) ) {
					if ( $hide_empty[ $i ] == 0 ) {
						$args['hide_empty'] = false;
					}
				}

				if ( isset( $show_count[ $i ] ) ) {
					if ( (int) $show_count[ $i ] === 1 ) {
						$args['show_count'] = true;
					}
				}

				if ( $all_items_labels[ $i ] !== '' ) {
					$args['show_option_all_sf'] = $all_items_labels[ $i ];
				}

				if ( $types[ $i ] === 'select' ) {
					$returnvar .= $this->generate_wp_dropdown( $args, $taxonomy, $this->tagid, $taxonomydata->labels );
				} elseif ( $types[ $i ] === 'checkbox' ) {
					$args['title_li'] = '';
					$args['defaults'] = '';
					if ( isset( $this->defaults[ $args['sf_name'] ] ) ) {
						$args['defaults'] = $this->defaults[ $args['sf_name'] ];
					}
					$returnvar .= $this->generate_wp_checkbox( $args, $taxonomy, $this->tagid, $taxonomydata->labels );
				} elseif ( $types[ $i ] === 'radio' ) {
					$args['title_li'] = '';
					$args['defaults'] = '';

					if ( isset( $this->defaults[ $args['sf_name'] ] ) ) {
						$args['defaults'] = $this->defaults[ $args['sf_name'] ];
					}
					$returnvar .= $this->generate_wp_radio( $args, $taxonomy, $this->tagid, $taxonomydata->labels );

				} elseif ( $types[ $i ] === 'multiselect' ) {
					$args['title_li'] = '';
					$args['defaults'] = '';

					if ( isset( $this->defaults[ $args['sf_name'] ] ) ) {
						$args['defaults'] = $this->defaults[ $args['sf_name'] ];
					}

					$returnvar .= $this->generate_wp_multiselect( $args, $taxonomy, $this->tagid, $taxonomydata->labels );
				}

				// Check to see if operator is set for this field.
				if ( isset( $operators[ $i ] ) ) {
					$operators[ $i ] = strtolower( $operators[ $i ] );
					if ( ( $operators[ $i ] === 'and' ) || ( $operators[ $i ] === 'or' ) ) {
						$returnvar .= '<input type="hidden" name="' . esc_attr( SF_FPRE . $taxonomy ) . '_operator" value="' . esc_attr( $operators[ $i ] ) . '" />';
					}
				}
				$returnvar .= '</li>';
			}
			return $returnvar;
		}


		/*
		 * Display various forms
		*/

		// Use wp array walker to enable hierarchical display.
		public function generate_wp_dropdown( $args, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$args['name'] = $args['sf_name'];

			$returnvar = '';

			if ( $args['show_option_all_sf'] == '' ) {
				$args['show_option_all'] = $labels->all_items !== '' ? $labels->all_items : 'All ' . $labels->name;
			} else {
				$args['show_option_all'] = wp_kses_post( $args['show_option_all_sf'] );
			}

			if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
				$defaults = $this->defaults[ SF_FPRE . $name ];
				if ( is_array( $defaults ) ) {
					if ( count( $defaults ) === 1 ) {
						$args['selected'] = $defaults[0];
					}
				} else {
					$args['selected'] = $defaultval;
				}
			}

			$returnvar .= wp_dropdown_categories( $args );

			return $returnvar;
		}

		// use wp array walker to enable hierarchical display
		public function generate_wp_multiselect( $args, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$returnvar  = '<select multiple="multiple" name="' . esc_attr( $args['sf_name'] ) . '[]" class="postform">';
			$returnvar .= searchandfilter_walk_taxonomy( 'multiselect', $args );
			$returnvar .= '</select>';

			return $returnvar;
		}

		// use wp array walker to enable hierarchical display
		public function generate_wp_checkbox( $args, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$returnvar  = '<ul>';
			$returnvar .= searchandfilter_walk_taxonomy( 'checkbox', $args );
			$returnvar .= '</ul>';

			return $returnvar;
		}

		// use wp array walker to enable hierarchical display
		public function generate_wp_radio( $args, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			if ( $args['show_option_all_sf'] === '' ) {
				$show_option_all = $labels->all_items !== '' ? $labels->all_items : 'All ' . $labels->name;
			} else {
				$show_option_all = $args['show_option_all_sf'];
			}

			$checked    = ( $defaultval === '0' ) ? " checked='checked'" : '';
			$returnvar  = '<ul>';
			$returnvar .= '<li>' . "<label><input type='radio' name='" . esc_attr( $args['sf_name'] ) . "[]' value='0'$checked /> " . wp_kses_post( $show_option_all ) . '</label></li>';
			$returnvar .= searchandfilter_walk_taxonomy( 'radio', $args );
			$returnvar .= '</ul>';

			return $returnvar;
		}

		// Generate generic form inputs for use elsewhere, such as post types and non taxonomy fields.
		public function generate_select( $dropdata, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$returnvar  = '';
			$returnvar .= '<select class="postform" name="' . esc_attr( SF_FPRE . $name ) . '">';
			if ( isset( $labels ) ) {
				if ( $labels->all_items !== '' ) {
					// Check to see if all items has been registered in field then use this label.
					$returnvar .= '<option class="level-0" value="' . esc_attr( $defaultval ) . '">' . esc_html( $labels->all_items ) . '</option>';
				} else {
					// Check to see if all items has been registered in field then use this label with prefix of "All".
					$returnvar .= '<option class="level-0" value="' . esc_attr( $defaultval ) . '">All ' . esc_html( $labels->name ) . '</option>';
				}
			}

			foreach ( $dropdata as $dropdown ) {
				$selected = '';

				if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
					$defaults = $this->defaults[ SF_FPRE . $name ];

					$noselected = count( $defaults );

					if ( ( $noselected === 1 ) && ( is_array( $defaults ) ) ) {
						foreach ( $defaults as $defaultid ) {
							// TODO - check to see if we can use strict comparison here.
							if ( $defaultid == $dropdown->term_id ) {
								$selected = ' selected="selected"';
							}
						}
					}
				}
				$returnvar .= '<option class="level-0" value="' . esc_attr( $dropdown->term_id ) . '"' . $selected . '>' . esc_html( $dropdown->cat_name ) . '</option>';
			}
			$returnvar .= '</select>';
			return $returnvar;
		}

		public function generate_checkbox( $dropdata, $name, $currentid = 0, $labels = null, $defaultval = '' ) {
			$returnvar = '<ul>';

			foreach ( $dropdata as $dropdown ) {
				$checked = '';

				// Check a default has been set.
				if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
					$defaults   = $this->defaults[ SF_FPRE . $name ];
					$noselected = count( $defaults );
					if ( ( $noselected > 0 ) && ( is_array( $defaults ) ) ) {
						foreach ( $defaults as $defaultid ) {
							// TODO - test changing this to strict equals.
							if ( $defaultid == $dropdown->term_id ) {
								$checked = ' checked="checked"';
							}
						}
					}
				}
				$returnvar .= '<li class="cat-item"><label><input class="postform cat-item" type="checkbox" name="' . esc_attr( SF_FPRE . $name ) . '[]" value="' . esc_attr( $dropdown->term_id ) . '"' . $checked . '> ' . esc_html( $dropdown->cat_name ) . '</label></li>';
			}
			$returnvar .= '</ul>';
			return $returnvar;
		}

		public function generate_radio( $dropdata, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$returnvar = '<ul>';

			if ( isset( $labels ) ) {
				$checked = '';
				if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
					$defaults   = $this->defaults[ SF_FPRE . $name ];
					$noselected = count( $defaults );

					if ( $noselected === 0 ) {
						$checked = ' checked="checked"';
					} elseif ( $noselected === 1 ) {
						// TODO - test changing this to strict equals.
						if ( $this->defaults[ SF_FPRE . $name ][0] == $defaultval ) {
							$checked = ' checked="checked"';
						}
					}
				} else {
					$checked = ' checked="checked"';
				}

				if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
					$defaults = $this->defaults[ SF_FPRE . $name ];
					if ( count( $defaults ) > 1 ) {// then we are dealing with multiple defaults - this means mutliple radios are selected, this is only possible with "ALL" so set as default.
						$checked = ' checked="checked"';
					}
				}

				$all_items_name = '';
				// Check to see if all items has been registered in field then use this label.
				if ( $labels->all_items !== '' ) {
					$all_items_name = $labels->all_items;
				} else { // check to see if all items has been registered in field then use this label with prefix of "All"
					$all_items_name = 'All ' . $labels->name;
				}
				$returnvar .= '<li class="cat-item"><label><input class="postform" type="radio" name="' . esc_attr( SF_FPRE . $name ) . '[]" value="' . esc_attr( $defaultval ) . '"' . $checked . '> ' . esc_html( $all_items_name ) . '</label></li>';
			}

			foreach ( $dropdata as $dropdown ) {
				$checked = '';

				// Check a default has been set.
				if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
					$defaults   = $this->defaults[ SF_FPRE . $name ];
					$noselected = count( $defaults );

					if ( ( $noselected === 1 ) && ( is_array( $defaults ) ) ) {
						foreach ( $defaults as $defaultid ) {
							// TODO - test changing this to strict equals.
							if ( $defaultid == $dropdown->term_id ) {
								$checked = ' checked="checked"';
							}
						}
					}
				}
				$returnvar .= '<li class="cat-item"><label><input class="postform" type="radio" name="' . esc_attr( SF_FPRE . $name ) . '[]" value="' . esc_attr( $dropdown->term_id ) . '"' . $checked . '> ' . esc_html( $dropdown->cat_name ) . '</label></li>';

			}
			$returnvar .= '</ul>';
			return $returnvar;
		}

		public function generate_date( $dropdata, $name, $currentid = 0, $labels = null, $defaultval = '0' ) {
			$returnvar    = '';
			$current_date = '';

			// Check a default has been set - upto two possible vars for array.
			if ( isset( $this->defaults[ SF_FPRE . $name ] ) ) {
				$defaults = $this->defaults[ SF_FPRE . $name ];

				$noselected = count( $defaults );

				if ( ( $noselected > 0 ) && ( is_array( $defaults ) ) ) {
					$current_date = $defaults[ $currentid ];
				}
			}

			$returnvar .= '<input class="postform" type="date" name="' . esc_attr( SF_FPRE . $name ) . '[]" value="' . esc_attr( $current_date ) . '" />';

			return $returnvar;
		}
	}
}

function searchandfilter_walk_taxonomy( $type = 'checkbox', $args = array() ) {
	$args['walker'] = new SF_Taxonomy_Walker( $type, $args['sf_name'] );
	$output         = wp_list_categories( $args );
	if ( $output ) {
		return $output;
	}
}

if ( class_exists( 'SearchAndFilter' ) ) {
	// This plugin reads its own instance from `$searchandfilterorg`. `$SearchAndFilter` is kept for code written for
	// earlier versions, unless something else set it first: Search & Filter Pro 2 uses the same name.
	global $SearchAndFilter, $searchandfilterorg;
	$searchandfilterorg = new SearchAndFilter();
	if ( ! isset( $SearchAndFilter ) ) {
		$SearchAndFilter = $searchandfilterorg;
	}
}

// Classes.
require_once SEARCHANDFILTER_PLUGIN_DIR . '/of-list-table.php';
require_once SEARCHANDFILTER_PLUGIN_DIR . '/of-taxonomy-walker.php';

// Admin screens & plugin mods.
require_once SEARCHANDFILTER_PLUGIN_DIR . '/of-admin.php';
