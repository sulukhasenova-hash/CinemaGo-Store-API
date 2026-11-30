<?php

require dirname(__DIR__, 2) . '/src/bootstrap.php';

header('X-Content-Type-Options: nosniff');

require_token();
require_method('GET');

$id = int_param('category_id', true);

try {
    $stmt = db()->prepare(
        'SELECT video_data, mime_type, file_size
         FROM category_videos
         WHERE category_id = ?'
    );

    $stmt->execute([$id]);
    $video = $stmt->fetch();

    if (!$video) {
        fail('NOT_FOUND', 'Видео категории не найдено.', 404);
    }

    if ($video['mime_type'] !== 'video/mp4') {
        fail('INVALID_VIDEO', 'Недопустимый формат видео.', 404);
    }

    $bytes = $video['video_data'];

    if (strlen($bytes) !== (int)$video['file_size']) {
        fail('INVALID_VIDEO', 'Ошибка целостности видео.', 503);
    }

    http_response_code(200);
    header('Content-Type: video/mp4');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, max-age=300');

    echo $bytes;
    exit;

} catch (PDOException $e) {
    error_log('Category video database error: ' . $e->getMessage());
    fail('DATABASE_UNAVAILABLE', 'База данных временно недоступна.', 503);
}
