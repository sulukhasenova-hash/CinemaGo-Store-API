<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';

$id = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Некорректный ID товара');
}

$url = rtrim($config['api_base'], '/') .
    '/product-image.php?product_id=' . $id;

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $config['api_token'],
    ],
]);

$body = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$mime = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$error = curl_error($ch);

curl_close($ch);

header('X-Content-Type-Options: nosniff');

if ($body !== false && $status === 200 &&
    in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {

    http_response_code(200);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: private, max-age=300');
    echo $body;
    exit;
}

if ($body === false) {
    error_log('Image API connection error: ' . $error);
}

http_response_code($status === 400 ? 400 : 404);
header('Content-Type: image/svg+xml; charset=utf-8');

echo '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="400" viewBox="0 0 300 400"><rect width="300" height="400" fill="#252535"/><text x="150" y="190" fill="#aaa" font-size="18" text-anchor="middle">CinemaGo</text><text x="150" y="220" fill="#888" font-size="13" text-anchor="middle">Изображение недоступно</text></svg>';
