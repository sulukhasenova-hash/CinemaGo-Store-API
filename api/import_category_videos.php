
<?php


// Импорт видео товаров в MySQL BLOB

$config = require dirname(__DIR__) . '/migration.local.php';

$pdo = new PDO(
    'mysql:host=' . $config['host'] .
    ';dbname=' . $config['database'] .
    ';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false
    ]
);

$directory = __DIR__ . '/imports/videos';

$videos = [
    1 => '1080p-10s.mp4',
    2 => '1mb.mp4',
    3 => 'sample-10s-1080p.mp4',
    4 => 'sample-10s-720p.mp4',
    5 => 'sample-5mb.mp4',
    6 => 'sample-h264.mp4',
    7 => 'sample-silent.mp4',
    8 => 'sample.mp4'
];

$maxSize = 10 * 1024 * 1024;

$checkCategory = $pdo->prepare(
    'SELECT id FROM categories WHERE id = ?'
);

$saveVideo = $pdo->prepare(
    'INSERT INTO category_videos
        (category_id, file_name, mime_type, file_size, video_data)
     VALUES (?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
        file_name = VALUES(file_name),
        mime_type = VALUES(mime_type),
        file_size = VALUES(file_size),
        video_data = VALUES(video_data)'
);

$finfo = new finfo(FILEINFO_MIME_TYPE);

try {
    $pdo->beginTransaction();

    foreach ($videos as $categoryId => $fileName) {
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Файл не найден: $fileName");
        }

        $checkCategory->execute([$categoryId]);

        if (!$checkCategory->fetch()) {
            throw new RuntimeException(
                "Категория $categoryId не найдена"
            );
        }

        $size = filesize($path);

        if ($size === false || $size <= 0 || $size > $maxSize) {
            throw new RuntimeException(
                "Недопустимый размер файла: $fileName"
            );
        }

        $mime = $finfo->file($path);

        if ($mime !== 'video/mp4') {
            throw new RuntimeException(
                "Неверный формат файла: $fileName ($mime)"
            );
        }

        $data = file_get_contents($path);

        if ($data === false || strlen($data) !== $size) {
            throw new RuntimeException(
                "Ошибка чтения файла: $fileName"
            );
        }

        $saveVideo->bindValue(1, $categoryId, PDO::PARAM_INT);
        $saveVideo->bindValue(2, $fileName, PDO::PARAM_STR);
        $saveVideo->bindValue(3, $mime, PDO::PARAM_STR);
        $saveVideo->bindValue(4, $size, PDO::PARAM_INT);
        $saveVideo->bindValue(5, $data, PDO::PARAM_LOB);
        $saveVideo->execute();

        echo "Категория $categoryId: $fileName — загружено\n";
    }

    $pdo->commit();

    echo "\nВсе 8 видео успешно сохранены в MySQL BLOB.\n";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\nОШИБКА: " . $e->getMessage() . "\n";
    exit(1);
}
