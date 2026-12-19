<?php
/**
 * PHPUnit bootstrap：以最小的 WordPress 函式替身載入 trait 與 PUC，不需要完整 WordPress
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fixtures/');
define('WP_PLUGIN_DIR', __DIR__ . '/fixtures/plugins');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

require __DIR__ . '/stubs/wp-functions.php';
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/fixtures/plugins/fake-plugin/plugin.php';
