<?php

/**
 * What `php artisan serve` runs for every request, in place of Laravel's own
 * copy (vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php).
 *
 * PHP's built-in server sends files with no caching headers, so the browser
 * downloaded the CSS, JavaScript and fonts again on every page. Vite puts a
 * hash of the content in their names: a changed file has a new name, so the
 * browser can keep each one for good.
 */
$publicPath = getcwd();
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

$types = [
    'css' => 'text/css; charset=UTF-8',
    'js' => 'text/javascript; charset=UTF-8',
    'woff' => 'font/woff',
    'woff2' => 'font/woff2',
];

// One file name straight inside the folder: no slashes, so no way out of it.
if (preg_match('#^/build/assets/[\w-][\w.-]*\.(css|js|woff2?)$#D', $uri, $match) && is_file($publicPath.$uri)) {
    $etag = 'W/"'.basename($uri).'"';

    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: '.$etag);
    header('Vary: Accept-Encoding');
    header('X-Content-Type-Options: nosniff');

    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);

        return true;
    }

    $content = file_get_contents($publicPath.$uri);

    // Fonts are compressed already.
    if (! str_starts_with($match[1], 'woff') && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
        $content = gzencode($content, 6);
        header('Content-Encoding: gzip');
    }

    header('Content-Type: '.$types[$match[1]]);
    header('Content-Length: '.strlen($content));

    echo $content;

    return true;
}

// The rest is as Laravel does it: other files as they are, then the app.
if ($uri !== '/' && file_exists($publicPath.$uri)) {
    return false;
}

file_put_contents('php://stdout', sprintf(
    "[%s] %s:%s [%s] URI: %s\n",
    date('D M j H:i:s Y'), $_SERVER['REMOTE_ADDR'], $_SERVER['REMOTE_PORT'], $_SERVER['REQUEST_METHOD'], $uri,
));

require_once $publicPath.'/index.php';
