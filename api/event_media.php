<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';

try {
    $mediaId = (int) ($_GET['media_id'] ?? 0);
    if ($mediaId < 1) throw new RuntimeException('Image not found.');
    $q = db()->prepare('SELECT stored_name,mime_type,original_name FROM operations_event_media WHERE media_id=?');
    $q->execute([$mediaId]); $media = $q->fetch();
    if (!$media || $media['mime_type'] !== 'image/jpeg') throw new RuntimeException('Image not found.');
    $name = basename((string) $media['stored_name']);
    $path = __DIR__ . '/../storage/event-media/' . $name;
    if (!is_file($path)) throw new RuntimeException('Image file is unavailable.');
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: inline; filename="' . rawurlencode((string) $media['original_name']) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    readfile($path);
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Event image not found.';
}
