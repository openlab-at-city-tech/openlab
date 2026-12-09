<?php
if (! defined('ABSPATH')) {
    die('No direct access.');
}

echo $this->get_filter_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_filter_options()
