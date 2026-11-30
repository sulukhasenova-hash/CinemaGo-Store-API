<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

header('X-Content-Type-Options: nosniff');

require_token();
require_method('GET');

$id = int_param('product_id', true);

try {
    $stmt = db()->prepare(
        'SELECT image_data, mime_type, file_size
         FROM product_images
         WHERE product_id = ?'
    );
    $stmt->execute([$id]);
    $image = $stmt->fetch();

    if (!$image) {
        fail('NOT_FOUND', 'Изображение не найдено.', 404);
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($image['mime_type'], $allowed, true)) {
        fail('INVALID_IMAGE', 'Недопустимый формат изображения.', 404);
    }

    $bytes = $image['image_data'];

    if (strlen($bytes) !== (int)$image['file_size']) {
        fail('INVALID_IMAGE', 'Ошибка целостности изображения.', 503);
    }

    http_response_code(200);
    header('Content-Type: ' . $image['mime_type']);
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, max-age=300');
    echo $bytes;
    exit;

} catch (PDOException $e) {
    error_log('Product image database error: ' . $e->getMessage());
    fail('DATABASE_UNAVAILABLE', 'База данных временно недоступна.', 503);
}
