<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405);
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $config['origin']) reply(403);
if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') reply(415);
$data = requestData();
$name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
$email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
$track = $data['track'] ?? null;
$experience = $data['experience'] ?? null;
if ($name === '' || !preg_match('/^.{1,120}$/us', $name) || strlen($email) > 120 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/@example\.(com|org|net)$/iD', $email) ||
    !in_array($track, ['Практика', 'Лекции', 'Обсуждение'], true) ||
    !is_int($experience) || $experience < 0 || $experience > 50) {
    reply(400, ['error' => 'Проверьте имя, тестовый email, направление и опыт.']);
}

$pdo = database();
$fields = compact('name', 'email', 'track', 'experience');
$created = gmdate('Y-m-d\TH:i:s\Z');
$pdo->prepare('INSERT INTO praktikum_responses (fields, created) VALUES (?, ?)')
    ->execute([json_encode($fields, JSON_THROW_ON_ERROR), $created]);
$id = (int)$pdo->lastInsertId();

try {
    deliver($config, compact('id', 'created', 'fields'));
} catch (Throwable $ex) {
    error_log('Praktikum: webhook delivery pending for #' . $id);
}
reply(201, ['id' => $id]);
