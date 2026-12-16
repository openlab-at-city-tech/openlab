<?php

/*
* Set up Admin menus & pages
*/

add_action( 'admin_menu', 'searchandfilter_menu_pages' );

function searchandfilter_menu_pages() {
	// Add the top-level admin menu.
	$page_title = 'Search &amp; Filter Settings';
	$menu_title = 'Search &amp; Filter';
	$capability = 'manage_options';
	$menu_slug  = 'searchandfilter-settings';
	$function   = 'searchandfilter_settings';
	$icon_url   = SEARCHANDFILTER_PLUGIN_URL . '/admin/icon.png';
	$icon       = 'data:image/svg+xml;base64,' . base64_encode(
		'<svg
		xmlns="http://www.w3.org/2000/svg"
		viewBox="0 0 20 20"
	 >
	   <path
		  style="fill-opacity:1;fill-rule:nonzero;stroke:none;stroke-width:0.31579"
		  d="M 9.9999995,0.9473685 C 2,5.4736845 2,5.4736845 2,5.4736845 2,14.526315 2,14.526315 2,14.526315 9.9999995,19.052631 9.9999995,19.052631 9.9999995,19.052631 18,14.526315 18,14.526315 18,14.526315 18,5.4736845 18,5.4736845 18,5.4736845 Z m 0,15.0526305 c -3.3684207,0 -5.9999989,-2.631578 -5.9999989,-5.9999995 0,-3.368421 2.6315782,-6 5.9999989,-6 3.3684205,0 6.0000005,2.631579 6.0000005,6 0,3.3684215 -2.63158,5.9999995 -6.0000005,5.9999995 z"
		  id="path17" />
	   <path
		  style="fill-opacity:1;fill-rule:nonzero;stroke:none;stroke-width:0.350878"
		  d="m 13.62573,10.052631 c 0,1.988305 -1.637426,3.62573 -3.6257305,3.62573 -1.9883036,0 -3.6257309,-1.637425 -3.6257309,-3.62573 0,-1.988304 1.6374273,-3.625731 3.6257309,-3.625731 1.9883045,0 3.6257305,1.637427 3.6257305,3.625731 z"
		  id="path19" />
	 </svg>'
	);

	add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $function, $icon );
}

/*
* The post types visitors can search
*/

add_action( 'admin_init', 'searchandfilter_save_post_types' );
add_action( 'admin_notices', 'searchandfilter_post_types_notice' );

/**
 * Save the post types an admin ticked, or dismiss the post types notice.
 *
 * @since 1.2.19
 */
function searchandfilter_save_post_types() {
	global $searchandfilterorg;
	if ( ! $searchandfilterorg instanceof SearchAndFilter || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['searchandfilter_post_types_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['searchandfilter_post_types_nonce'] ), 'searchandfilter_post_types' ) ) {
		$ticked = isset( $_POST['searchandfilter_post_types'] ) && is_array( $_POST['searchandfilter_post_types'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['searchandfilter_post_types'] ) ) : array();
		$searchandfilterorg->save_post_types_settings( $ticked );
		wp_safe_redirect( admin_url( 'admin.php?page=searchandfilter-settings&searchandfilter_saved=1' ) );
		exit;
	}
	if ( isset( $_GET['searchandfilter_dismiss'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'searchandfilter_dismiss' ) ) {
		$searchandfilterorg->dismiss_post_types_notice();
		wp_safe_redirect( remove_query_arg( array( 'searchandfilter_dismiss', '_wpnonce' ), wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}
}

/**
 * Get a post type's label and name, for the list and the notice.
 *
 * @since 1.2.19
 *
 * @param string $post_type The post type name.
 * @return string The label, with the name when it differs.
 */
function searchandfilter_post_type_label( $post_type ) {
	$object = get_post_type_object( $post_type );
	$label  = $object && isset( $object->labels->name ) && is_string( $object->labels->name ) && $object->labels->name !== '' ? $object->labels->name : $post_type;
	return $label === $post_type ? $post_type : $label . ' (' . $post_type . ')';
}

/**
 * Tell admins when a search form names a post type that visitors can't search yet.
 *
 * @since 1.2.19
 */
function searchandfilter_post_types_notice() {
	global $searchandfilterorg;
	if ( ! $searchandfilterorg instanceof SearchAndFilter || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// The list itself shows them.
	if ( isset( $_GET['page'] ) && 'searchandfilter-settings' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the page.
		return;
	}
	$post_types = $searchandfilterorg->get_notice_post_types();
	if ( empty( $post_types ) ) {
		return;
	}
	$labels  = implode( ', ', array_map( 'searchandfilter_post_type_label', $post_types ) );
	$message = sprintf(
		/* translators: %s: A list of post type names. */
		_n( 'Search & Filter: a search form uses the post type %s, which isn\'t included in searches yet.', 'Search & Filter: a search form uses the post types %s, which aren\'t included in searches yet.', count( $post_types ), 'search-filter' ),
		$labels
	);
	echo '<div class="notice notice-info"><p>' . esc_html( $message ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=searchandfilter-settings#searchandfilter-post-types' ) ) . '">' . esc_html__( 'Review', 'search-filter' ) . '</a> | <a href="' . esc_url( wp_nonce_url( add_query_arg( 'searchandfilter_dismiss', '1' ), 'searchandfilter_dismiss' ) ) . '">' . esc_html__( 'Dismiss', 'search-filter' ) . '</a></p></div>';
}

/**
 * Get a link to the Widgets screen, for a user who can open it.
 *
 * @since 1.2.19
 *
 * @return string The escaped HTML, or an empty string.
 */
function searchandfilter_widgets_link() {
	if ( ! current_theme_supports( 'widgets' ) || ! current_user_can( 'edit_theme_options' ) ) {
		return '';
	}
	return ' <a href="' . esc_url( admin_url( 'widgets.php' ) ) . '">' . esc_html__( 'Open Widgets', 'search-filter' ) . '</a>';
}

/**
 * Show the list of post types visitors can search.
 *
 * @since 1.2.19
 */
function searchandfilter_post_types_section() {
	global $searchandfilterorg;
	if ( ! $searchandfilterorg instanceof SearchAndFilter ) {
		return;
	}
	$hidden     = $searchandfilterorg->get_hidden_post_types();
	$searchable = $searchandfilterorg->get_searchable_hidden_post_types();
	$seen       = $searchandfilterorg->get_seen_post_types();
	$post_types = array();
	foreach ( get_post_types( array(), 'objects' ) as $post_type_object ) {
		// WordPress's own hidden post types, such as revisions and patterns, are never searchable.
		if ( in_array( $post_type_object->name, $hidden, true ) || $post_type_object->public || $post_type_object->publicly_queryable || ! $post_type_object->exclude_from_search ) {
			$post_types[] = $post_type_object->name;
		}
	}
	sort( $post_types );

	echo '<h3 id="searchandfilter-post-types">' . esc_html__( 'Post types in searches', 'search-filter' ) . '</h3>';
	if ( isset( $_GET['searchandfilter_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Post types saved.', 'search-filter' ) . '</p></div>';
	}
	echo '<div class="of-caption">' . esc_html__( 'Search forms can search the ticked post types. Public post types are always included. Tick another post type only if you want visitors to find its posts.', 'search-filter' ) . '</div>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=searchandfilter-settings' ) ) . '">';
	wp_nonce_field( 'searchandfilter_post_types', 'searchandfilter_post_types_nonce' );
	echo '<table class="widefat striped" style="max-width:900px;margin:1em 0"><thead><tr><th style="width:2em"></th><th>' . esc_html__( 'Post type', 'search-filter' ) . '</th><th>' . esc_html__( 'Notes', 'search-filter' ) . '</th></tr></thead><tbody>';
	foreach ( $post_types as $post_type ) {
		$is_hidden = in_array( $post_type, $hidden, true );
		$note      = '';
		if ( ! $is_hidden ) {
			$note = esc_html__( 'Public', 'search-filter' );
		} elseif ( isset( $seen['learned'][ $post_type ] ) && in_array( $post_type, $searchable, true ) ) {
			$note = esc_html__( 'Included automatically: a search form already used it.', 'search-filter' );
			if ( isset( $seen['learned'][ $post_type ]['place'] ) && 'widget' === $seen['learned'][ $post_type ]['place'] ) {
				$note = esc_html__( 'Included automatically: a search form in a widget already used it.', 'search-filter' ) . searchandfilter_widgets_link();
			} elseif ( ! empty( $seen['learned'][ $post_type ]['url'] ) ) {
				$note .= ' <a href="' . esc_url( $seen['learned'][ $post_type ]['url'] ) . '">' . esc_html__( 'First seen here', 'search-filter' ) . '</a>';
			}
		} elseif ( isset( $seen['requested'][ $post_type ] ) ) {
			$note = isset( $seen['requested'][ $post_type ]['source'] ) && 'link' === $seen['requested'][ $post_type ]['source'] ? esc_html__( 'A search link names this post type.', 'search-filter' ) : esc_html__( 'A search form names this post type.', 'search-filter' );
			if ( isset( $seen['requested'][ $post_type ]['place'] ) && 'widget' === $seen['requested'][ $post_type ]['place'] ) {
				$note = esc_html__( 'A search form in a widget names this post type.', 'search-filter' ) . searchandfilter_widgets_link();
			} elseif ( ! empty( $seen['requested'][ $post_type ]['url'] ) ) {
				$note .= ' <a href="' . esc_url( $seen['requested'][ $post_type ]['url'] ) . '">' . esc_html__( 'Seen here', 'search-filter' ) . '</a>';
			}
		}
		echo '<tr><td><input type="checkbox" name="searchandfilter_post_types[]" id="searchandfilter-post-type-' . esc_attr( $post_type ) . '" value="' . esc_attr( $post_type ) . '"' . checked( ! $is_hidden || in_array( $post_type, $searchable, true ), true, false ) . disabled( ! $is_hidden, true, false ) . ' /></td>';
		echo '<td><label for="searchandfilter-post-type-' . esc_attr( $post_type ) . '">' . esc_html( searchandfilter_post_type_label( $post_type ) ) . '</label></td><td>' . $note . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}
	echo '</tbody></table>';
	submit_button( __( 'Save post types', 'search-filter' ), 'primary', 'submit', false );
	echo '</form>';
}

function searchandfilter_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have sufficient permissions to access this page.' );
	}
	?>
		<div class="notice">
			<h3><?php echo esc_html__( 'Big changes are coming - Search & Filter 3.0 is around the corner. ', 'search-filter' ); ?></h3>
			<p><?php echo sprintf( esc_html__( 'Hi! We need to tell you, %s.', 'search-filter' ), '<strong>' . esc_html__( 'a new version is coming with some big changes', 'textdomain' ) ) . '</strong>'; ?></p>
			<p><?php echo esc_html__( 'We\'ve been hard at work over the past few years working on the pro edition of Search & Filter, and now the time has come to share some of the features we\'ve built.', 'search-filter' ); ?></p>
			<p><?php echo sprintf( esc_html__( 'This means %1$s, and %2$s.', 'search-filter' ), '<strong>' . esc_html__( 'significant changes to how you build search forms', 'search-filter' ) . '</strong>', '<strong>' . esc_html__( 'more features, filters, flexibility and integration options', 'search-filter' ) . '</strong>' ); ?></p>
			<p><?php echo esc_html__( 'This is all part of a huge undertaking, bringing more features to Search & Filter free and pro, while also bringing a new interface and architecture to both editions.', 'search-filter' ); ?></p>
			<p><span class="dashicons dashicons-megaphone"></span> <a href="https://searchandfilter.com/search-filter-3-0-free/" target="_blank"><?php echo esc_html__( 'Read the blog post', 'search-filter' ); ?></a></p>
			<p><strong><span class="dashicons dashicons-hammer"></span> <a class="" href="https://searchandfilter.com/version-3/" target="_blank"><?php echo esc_html__( 'Test version 3', 'search-filter' ); ?></a></strong></p>
			<p></p>
		</div>
		<?php
		echo '<div class="wrap"><div id="icon-plugins" class="icon32"></div>';
		echo '<h2>Search &amp; Filter</h2>';
		searchandfilter_post_types_section();
		echo '<h3>About</h3>';
		echo '<div class="of-caption">
                Search &amp; Filter is a simple search and filtering plugin for WordPress brought to you by <a href="https://codeamp.com" target="_blank">Code Amp</a> (formerly known as Designs &amp; Code).<br /><br />
				It is an advancement of the WordPress search box, adding taxonomy and post type filters to really refine your searches.<br /><br />
				You can search by Category, Tag, Custom Taxonomy, Post Type or any combination of these easily - you can even remove the search box and simply use it as a filtering system for your posts and pages.  Taxonomies and Post Types can be displayed as dropdown selects, checkboxes, radio buttons or multiselects.
			</div>';
		echo '<h3>Documentation</h3>';
		echo '<div class="of-caption">
				Advanced documentation and examples has now moved - find it on our <a href="https://free.searchandfilter.com/" target="_blank">Search &amp; Filter Plugin Documentation</a>.<br /><br />
				Please find below limited documentation to get you started.
			</div>';

		echo '<h3>How To Use</h3>';
		echo '<div class="of-caption">
				To display Search &amp; Filter all you need to do is a use a shortcode:<br />
				
				<pre><code class="string">[searchandfilter fields="search,category,post_tag"]</code></pre>
				
				This will display a search box, a category dropdown and a tag dropdown.  You can use the shortcode within posts/pages and widget areas.<br /><br />
				
				To use this within a theme file you simple need to call the `do_shortcode` function with the shortcode above within the theme file:<br />
				
				<pre><code class="php">&lt;?php echo do_shortcode( \'[searchandfilter fields="search,category,post_tag"]\' ); ?&gt;</code></pre>
			</div>';

		echo '<h3>Arguments</h3>';
		echo '<div class="of-caption">Examples for most of the arguments below can be found over on the <a href="https://free.searchandfilter.com/#examples" target="_blank">Search &amp; Filter Plugin Documentation</a>.</div>';

		// Display table.
		$of_var_list_table = new OF_Variable_List_Table();
		$of_var_list_table->prepare_items();
		$of_var_list_table->display();

		echo '<h3>Your Public Taxonomies</h3>';

		// Prepare Taxonomy elements.
		$of_tax_list_table = new OF_Taxonomy_List_Table();
		$of_tax_list_table->prepare_items();
		$of_tax_list_table->display();

		echo '<h3>Your Public Post Types</h3>';
		echo '<div class="of-caption"><strong>Note:</strong> the <code>attachment</code> post type is not available in this list.</div>';
		// Prepare Taxonomy elements
		$of_post_list_table = new OF_Post_Type_Table();
		$of_post_list_table->prepare_items();
		$of_post_list_table->display();
		echo '<h3>Styling</h3>';
		echo '<div class="of-caption">
				Search &amp; Filter uses standard inputs and selects, form elements are contained in an unordered list - styling should be easy.  <a href="' . SEARCHANDFILTER_PLUGIN_URL . '/style.css' . '" target="_blank">Please see CSS file for base styles used.</a>
			</div>';

		echo '<h3>Search &amp; Filter URLs</h3>';
		echo '<div class="of-caption">
				If any fields are submitted that have blank values they do not get added to the URL, for example, if the search box is empty when submitting, you will not find a `?s=` in the URL.<br /><br />
				
				In addition to this, if permalinks are enabled, when you submit a search, Search &amp; Filter will try to remove `category_name` from the url and instead rewrites the URL to first obey a clean category URL with the rest of the query string following.<br /><br />
				
				This url:<br />
				<pre><code class="of-url">www.yourdomain.com/?s=searchterm&amp;category_name=uncategorized&amp;tag=shoes&ampcustomtaxonomy=customvalue</code></pre><br />
				
				Becomes:<br />
				<pre><code class="of-url">www.yourdomain.com/category/uncategorized/?s=searchterm&amp;tag=shoes&amp;customtaxonomy=customvalue</code></pre><br />
				
			</div>';

		echo '<h3>Links</h3>';
		echo '<div class="of-caption">
				<ul>
					<li><a href="https://free.searchandfilter.com/" target="_blank">Plugin Documentation</a></li>
					<li><a href="http://wordpress.org/plugins/search-filter" target="_blank">Plugin on WordPress.org</a></li>
					<li><a href="https://github.com/rmorse/search-filter" target="_blank">Plugin on Github</a></li>
					<li><a href="https://twitter.com/SearchAndFilter" target="_blank">Follow us on Twitter for updates and news</a></li>
				</ul>
			</div>';

		echo '</div>';
}

function searchandfilter_help() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have sufficient permissions to access this page.' );
	}

	// Render the HTML for the Help page or include a file that does
}

/*
* Add `settings` link on plugin page next to `activate`
*/
add_filter( 'plugin_action_links_' . SEARCHANDFILTER_BASENAME, 'searchandfilter_plugin_action_links', 10, 2 );

function searchandfilter_plugin_action_links( $links, $file ) {

	$settings_link = '<a href="' . esc_url( get_admin_url() . 'admin.php?page=searchandfilter-settings' ) . '">Settings</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

function searchandfilter_plugin_admin_notice() {

	global $current_user;

	$user_id = $current_user->ID;

	if ( ! get_user_meta( $user_id, 'search_filter_v3_coming_soon_ignore' ) ) {

		?>
			<div class="notice notice-warning is-dismissible search-filter-notice-v3-coming-soon">
				<p>
					<strong>
					<?php echo esc_html__( 'Search & Filter 3.0 is almost here - make sure you\'re ready for the update', 'search-filter' ); ?>
						- <a href="<?php echo esc_url( admin_url( 'admin.php?page=searchandfilter-settings' ) ); ?>"><?php echo esc_html__( 'continue reading...', 'search-filter' ); ?></a>
					</strong>
				</p>
			</div>
			<?php
	}
}

	add_action( 'admin_notices', 'searchandfilter_plugin_admin_notice' );

	add_action( 'wp_ajax_dismiss_search_filter_v3_coming_soon', 'search_filter_dismiss_notice_search_filter_v3' );

function search_filter_dismiss_notice_search_filter_v3() {
	update_user_meta( get_current_user_id(), 'search_filter_v3_coming_soon_ignore', 1 );
}


	add_action( 'admin_print_footer_scripts', 'search_filter_admin_notice_script' );

function search_filter_admin_notice_script() {
	?>
			<script>
				// shorthand no-conflict safe document-ready function
				jQuery(function($) {
					// Hook into the "notice-my-class" class we added to the notice, so
					// Only listen to YOUR notices being dismissed
					$( document ).on( 'click', '.search-filter-notice-v3-coming-soon .notice-dismiss', function () {
						$.ajax( ajaxurl,
						{
							type: 'GET',
							data: {
								action: 'dismiss_search_filter_v3_coming_soon'
							}
						} );
					} );
				});
			</script>
	<?php
}
