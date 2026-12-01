<?php
// Router for `php -S`: serve real files as-is, send everything else to WordPress (pretty permalinks, /wp-json/).
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = __DIR__ . '/.wp' . $path;
if ( '/' !== $path && is_file( $file ) ) {
	return false;
}
if ( is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) && '/' !== $path ) {
	return false;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/.wp/index.php';
chdir( __DIR__ . '/.wp' );
require __DIR__ . '/.wp/index.php';
