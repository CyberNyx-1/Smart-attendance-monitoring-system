<?php
// Decides what the bundled PHP server may serve. Everything not listed here is a 404,
// so source code, settings and the database cannot be downloaded.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (in_array($path, ['/', '/QR', '/QR/'], true)) {
    header('Location: /QR/index.php');
    return true;
}
if (preg_match('~^/QR/(index|login|logout|setup|account|checkin|api/[a-z_]+)\.php$~D', $path)
    && is_file($_SERVER['DOCUMENT_ROOT'] . $path)) {
    return false; // let PHP run the page
}

$types = ['css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2', 'ico' => 'image/x-icon'];
if (preg_match('~^/QR/assets/(?:fonts/)?[A-Za-z0-9_-]+\.(css|js|woff2|ico)$~D', $path, $match)
    && is_file($_SERVER['DOCUMENT_ROOT'] . $path)) {
    header('Content-Type: ' . $types[$match[1]]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-cache');
    readfile($_SERVER['DOCUMENT_ROOT'] . $path);
    return true;
}

http_response_code(404);
header('Content-Type: text/plain');
echo 'Not found';
return true;
