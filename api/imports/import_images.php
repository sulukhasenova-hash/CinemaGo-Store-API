<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Этот скрипт можно запускать только через PHP CLI.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$imagesDir = __DIR__ . '/images';
$mapFile = __DIR__ . '/images_map.csv';
$maxSize = 1024 * 1024;

$pdo = null;

try {
    if (!is_dir($imagesDir)) {
        throw new RuntimeException('Папка images не найдена.');
    }

    $files = glob($imagesDir . DIRECTORY_SEPARATOR . '*');
    $files = array_values(array_filter($files ?: [], 'is_file'));

    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    if (count($files) === 0) {
        throw new RuntimeException('В папке images нет изображений.');
    }

    $pdo = db();

    $products = $pdo
        ->query('SELECT id FROM products ORDER BY id')
        ->fetchAll(PDO::FETCH_COLUMN);

    if (count($products) !== 200) {
        throw new RuntimeException(
            'Ожидалось 200 товаров. Найдено: ' . count($products)
        );
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $validated = [];

    // Проверяем все исходные изображения.
    foreach ($files as $path) {
        $name = basename($path);
        $mime = $finfo->file($path);
        $size = filesize($path);
        $info = @getimagesize($path);

        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException("Недопустимый формат: $name");
        }

        if ($info === false || ($info['mime'] ?? '') !== $mime) {
            throw new RuntimeException("Файл не является корректным изображением: $name");
        }

        if ($size === false || $size <= 0 || $size > $maxSize) {
            throw new RuntimeException("Недопустимый размер файла: $name");
        }

        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new RuntimeException("Не удалось вычислить SHA-256: $name");
        }

        $validated[$name] = [
            'mime' => $mime,
            'size' => $size,
            'sha256' => $hash,
        ];
    }

    // Создаём CSV: 200 товаров и повторяющиеся изображения по кругу.
    $csv = fopen($mapFile, 'wb');

    if ($csv === false) {
        throw new RuntimeException('Не удалось создать CSV-файл.');
    }

    fputcsv($csv, ['product_id', 'filename']);

    $fileNames = array_keys($validated);
    $fileCount = count($fileNames);

    foreach ($products as $index => $productId) {
        $filename = $fileNames[$index % $fileCount];
        fputcsv($csv, [$productId, $filename]);
    }

    fclose($csv);

    // Загружаем BLOB в MySQL.
    $csv = fopen($mapFile, 'rb');

    if ($csv === false) {
        throw new RuntimeException('Не удалось прочитать CSV-файл.');
    }

    fgetcsv($csv); // Пропускаем заголовок.

    $sql = '
        INSERT INTO product_images
            (product_id, image_data, mime_type, file_size, sha256)
        VALUES
            (:product_id, :image_data, :mime_type, :file_size, :sha256)
        ON DUPLICATE KEY UPDATE
            image_data = VALUES(image_data),
            mime_type = VALUES(mime_type),
            file_size = VALUES(file_size),
            sha256 = VALUES(sha256)
    ';

    $stmt = $pdo->prepare($sql);

    $pdo->beginTransaction();

    $loaded = 0;

    while (($row = fgetcsv($csv)) !== false) {
        if (count($row) !== 2) {
            throw new RuntimeException('Ошибка строки в CSV.');
        }

        [$productId, $filename] = $row;

        $path = $imagesDir . DIRECTORY_SEPARATOR . $filename;

        if (!isset($validated[$filename]) || !is_file($path)) {
            throw new RuntimeException("Не найден файл: $filename");
        }

        $data = $validated[$filename];
        $bytes = file_get_contents($path);

        if ($bytes === false || strlen($bytes) !== $data['size']) {
            throw new RuntimeException("Не удалось прочитать файл: $filename");
        }

        $stmt->bindValue(':product_id', (int)$productId, PDO::PARAM_INT);
        $stmt->bindValue(':image_data', $bytes, PDO::PARAM_LOB);
        $stmt->bindValue(':mime_type', $data['mime'], PDO::PARAM_STR);
        $stmt->bindValue(':file_size', $data['size'], PDO::PARAM_INT);
        $stmt->bindValue(':sha256', $data['sha256'], PDO::PARAM_STR);

        $stmt->execute();

        $loaded++;
    }

    fclose($csv);

    $pdo->commit();

    $count = $pdo
        ->query('SELECT COUNT(*) FROM product_images')
        ->fetchColumn();

    $distinct = $pdo
        ->query('SELECT COUNT(DISTINCT product_id) FROM product_images')
        ->fetchColumn();

    echo "Исходных изображений: $fileCount\n";
    echo "Обработано товаров: $loaded\n";
    echo "Записей в product_images: $count\n";
    echo "Товаров с изображениями: $distinct\n";
    echo "CSV создан: $mapFile\n";

} catch (Throwable $e) {
    if (is_resource($csv ?? null)) {
        fclose($csv);
    }

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "ОШИБКА: " . $e->getMessage() . "\n");
    exit(1);
}
