<?php
/**
 * Plugin Name: OpenLab Site Verification
 * Description: Adds search engine verification tags to the main site.
 */

namespace OpenLab\SiteVerification;

/**
 * Prints the Bing Webmaster Tools verification tag on the main site.
 *
 * Google Search Console uses the google839b46aa292abf97.html file in the web root.
 */
function print_tags() {
	if ( ! is_main_site() ) {
		return;
	}

	echo '<meta name="msvalidate.01" content="D2DDC37C53474864009F5908537862D3" />' . "\n";
}
add_action( 'wp_head', __NAMESPACE__ . '\\print_tags', 1 );
