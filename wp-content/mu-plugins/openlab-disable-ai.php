<?php
/**
 * Disables WordPress core AI features network-wide.
 *
 * Core does not register its AI provider connectors, and the AI client
 * refuses prompts.
 */

add_filter( 'wp_supports_ai', '__return_false' );

// WP Document Revisions checks only that the AI client exists. Without this, every
// revision upload makes a prompt that core refuses, and the plugin logs the error.
add_filter( 'wpdr_ai_summary_available', '__return_false' );
