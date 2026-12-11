<?php

/*
 * Router for PHP's built-in server on the free Render preview (see render-start.sh).
 *
 * With a router script the built-in server sends every request through it, including /build/*.css and images, which
 * Laravel then answers with HTML. Returning false hands existing static files back to the server, which serves them
 * with the right MIME type. Everything else goes to Laravel.
 */

/** Answers a single `bytes=a-b` range with 206. Returns false when the header is not a satisfiable single range. */
function serveByteRange(string $file, string $header): bool
{
    $size = (int) filesize($file);
    if ($size === 0 || preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $match) !== 1 || ($match[1] === '' && $match[2] === '')) {
        return false;
    }

    if ($match[1] === '') {
        $start = max(0, $size - (int) $match[2]);
        $end = $size - 1;
    } else {
        $start = (int) $match[1];
        $end = $match[2] === '' ? $size - 1 : min((int) $match[2], $size - 1);
    }

    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */'.$size);

        return true;
    }

    // Browsers ask for the next piece as they need it. Capping each answer keeps one slow reader from holding a worker
    // for a whole file.
    $end = min($end, $start + 2 * 1024 * 1024 - 1);

    http_response_code(206);
    header('Content-Type: '.(str_ends_with(strtolower($file), '.webm') ? 'video/webm' : 'video/mp4'));
    header('Accept-Ranges: bytes');
    header('Content-Range: bytes '.$start.'-'.$end.'/'.$size);
    header('Content-Length: '.($end - $start + 1));

    $handle = fopen($file, 'rb');
    if ($handle === false) {
        return false;
    }
    fseek($handle, $start);
    for ($remaining = $end - $start + 1; $remaining > 0 && ! feof($handle); $remaining -= $length) {
        $length = min(1048576, $remaining);
        echo fread($handle, $length);
    }
    fclose($handle);

    return true;
}

$root = '/app/public';
// public/storage is a symlink to the published uploads, so a file under it resolves outside public/.
$roots = [$root.'/', '/app/storage/app/public/'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$file = realpath($root.$path);

if ($path !== '/' && $file !== false && is_file($file) && ! str_ends_with($file, '.php')) {
    foreach ($roots as $allowed) {
        if (str_starts_with($file, $allowed)) {
            // PHP's built-in server ignores Range headers, but Safari and iOS refuse to play a video that cannot be
            // read in byte ranges (and every browser needs them to seek), so video files are served here.
            if (isset($_SERVER['HTTP_RANGE']) && preg_match('/\.(mp4|webm)$/i', $file) === 1 && serveByteRange($file, (string) $_SERVER['HTTP_RANGE'])) {
                return true;
            }

            return false;
        }
    }
}

require $root.'/index.php';
