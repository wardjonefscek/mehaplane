<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/common.php';
$pdo = database();
foreach ($pdo->query('SELECT id, created, fields FROM praktikum_responses WHERE sent_at IS NULL ORDER BY id LIMIT 10')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $row['id'] = (int)$row['id'];
    $row['fields'] = json_decode($row['fields'], true, flags: JSON_THROW_ON_ERROR);
    try {
        deliver($config, $row);
    } catch (Throwable $ex) {
        error_log('Praktikum: webhook still pending for #' . $row['id']);
    }
}
