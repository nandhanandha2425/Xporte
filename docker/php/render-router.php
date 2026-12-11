<?php

/*
 * Router for PHP's built-in server on the free Render preview (see render-start.sh).
 *
 * With a router script the built-in server sends every request through it, including /build/*.css and images, which
 * Laravel then answers with HTML. Returning false hands existing static files back to the server, which serves them
 * with the right MIME type. Everything else goes to Laravel.
 */

$root = '/app/public';
// public/storage is a symlink to the published uploads, so a file under it resolves outside public/.
$roots = [$root.'/', '/app/storage/app/public/'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$file = realpath($root.$path);

if ($path !== '/' && $file !== false && is_file($file) && ! str_ends_with($file, '.php')) {
    foreach ($roots as $allowed) {
        if (str_starts_with($file, $allowed)) {
            return false;
        }
    }
}

require $root.'/index.php';
