<?php

defined( 'ABSPATH' ) || exit;

// Bump version on every init.php behavior change. Newest wins across consumers.
\YayRecommendedModules\Registry::register(
    'yaymail-wc-settings-banner',
    '1.3.0',
    __DIR__ . '/init.php'
);
