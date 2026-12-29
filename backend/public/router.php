<?php

declare(strict_types=1);

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicPath = __DIR__;
$file = realpath($publicPath.$uri);

if ($uri !== '/' && $file !== false && str_starts_with($file, $publicPath) && is_file($file)) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mimes = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    if (isset($mimes[$ext])) {
        $etag = '"'.md5($file.'|'.filemtime($file).'|'.filesize($file)).'"';
        header('Content-Type: '.$mimes[$ext]);
        header('ETag: '.$etag);
        header('Vary: Accept-Encoding');
        header(str_starts_with($uri, '/erp/')
            ? 'Cache-Control: public, max-age=31536000, immutable'
            : 'Cache-Control: public, max-age=86400');

        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);

            return true;
        }

        $body = file_get_contents($file);
        if (
            $body !== false
            && in_array($ext, ['css', 'js', 'svg', 'txt'], true)
            && str_contains((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip')
            && function_exists('gzencode')
        ) {
            $gz = gzencode($body, 6);
            if ($gz !== false) {
                @ini_set('zlib.output_compression', 'Off');
                header('Content-Encoding: gzip');
                header('Content-Length: '.strlen($gz));
                echo $gz;

                return true;
            }
        }

        if ($body !== false) {
            header('Content-Length: '.strlen($body));
            echo $body;

            return true;
        }
    }

    return false;
}

require_once __DIR__.'/index.php';
