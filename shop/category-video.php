<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';

$id = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT);

if (!$id || $id < 1 || $id > 8) {
    http_response_code(400);
    exit('Некорректный ID категории');
}

$url = rtrim($config['api_base'], '/') .
    '/category-video.php?category_id=' . $id;

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 40,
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

if ($body === false) {
    error_log('Video API connection error: ' . $error);
    http_response_code(502);
    exit('Не удалось получить видео');
}

if ($status !== 200 || $mime !== 'video/mp4') {
    http_response_code($status === 404 ? 404 : 502);
    exit('Видео недоступно');
}

$size = strlen($body);

if ($size === 0) {
    http_response_code(404);
    exit('Видео пустое');
}

header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=300');

$range = $_SERVER['HTTP_RANGE'] ?? '';

if ($range !== '') {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches)) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }

    if ($matches[1] === '' && $matches[2] === '') {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }

    if ($matches[1] === '') {
        $suffix = (int)$matches[2];

        if ($suffix < 1) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }

        $start = max(0, $size - $suffix);
        $end = $size - 1;
    } else {
        $start = (int)$matches[1];
        $end = $matches[2] === ''
            ? $size - 1
            : (int)$matches[2];
    }

    if ($start >= $size || $end < $start) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }

    $end = min($end, $size - 1);
    $length = $end - $start + 1;

    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
    header('Content-Length: ' . $length);

    echo substr($body, $start, $length);
    exit;
}

http_response_code(200);
header('Content-Length: ' . $size);
echo $body;