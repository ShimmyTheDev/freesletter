<?php
// Settings for the automated tests. They use their own database, which is emptied on every run.
define( 'ABSPATH', getenv( 'WP_ROOT' ) ? getenv( 'WP_ROOT' ) : '/var/www/html/' );
define( 'DB_NAME', 'wordpress_test' );
define( 'DB_USER', getenv( 'WORDPRESS_DB_USER' ) );
define( 'DB_PASSWORD', getenv( 'WORDPRESS_DB_PASSWORD' ) );
define( 'DB_HOST', getenv( 'WORDPRESS_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Site' );
define( 'WP_PHP_BINARY', 'php' );
$table_prefix = 'wptests_';
