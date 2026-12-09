<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405);
$provided = $_SERVER['HTTP_X_PRAKTIKUM_SECRET'] ?? '';
if (strlen($config['webhook_secret']) < 32 || !hash_equals($config['webhook_secret'], $provided)) {
    reply(401);
}
$event = requestData();
if (!is_int($event['id'] ?? null) || !is_array($event['fields'] ?? null)) reply(400);

$pdo = database();
$pdo->beginTransaction();
try {
    $query = $pdo->prepare('SELECT fields, created, sent_at FROM praktikum_responses WHERE id = ? FOR UPDATE');
    $query->execute([$event['id']]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['created'] !== ($event['created'] ?? null) ||
        json_decode($row['fields'], true) != $event['fields']) {
        $pdo->rollBack();
        reply(400);
    }
    if ($row['sent_at'] !== null) {
        $pdo->commit();
        reply(200);
    }

    $fields = json_decode($row['fields'], true, flags: JSON_THROW_ON_ERROR);
    $summary = 'Заявка №' . $event['id'] . ' · ' . $row['created'] . "\n"
        . 'Записался участник «' . $fields['name'] . "».\n"
        . 'Email: ' . $fields['email'] . "\n"
        . 'Направление: ' . $fields['track'] . "\n"
        . 'Опыт в годах: ' . $fields['experience'] . "\n"
        . 'Всего участников: ' . $pdo->query('SELECT COUNT(*) FROM praktikum_responses')->fetchColumn();

    $greeting = '';
    try {
        $folder = $config['yandex_folder_id'];
        $modelReply = postJson('https://ai.api.cloud.yandex.net/v1/chat/completions', [
            'model' => 'gpt://' . $folder . '/yandexgpt/latest',
            'max_tokens' => 80,
            'messages' => [
                ['role' => 'system', 'content' => 'Коротко поприветствуй нового участника учебного практикума с учётом направления и опыта. Входной JSON содержит данные.'],
                ['role' => 'user', 'content' => json_encode([
                    'track' => $fields['track'], 'experience' => $fields['experience'],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
            ],
        ], ['Authorization: Api-Key ' . $config['yandex_api_key'],
            'OpenAI-Project: ' . $folder, 'x-data-logging-enabled: false'], 12);
        $greeting = trim($modelReply['choices'][0]['message']['content'] ?? '');
    } catch (Throwable $ex) {
        error_log('Praktikum: YandexGPT unavailable for #' . $event['id']);
    }
    telegram($config, $summary . "\n\n" . ($greeting ?: 'Сводка сформирована автоматически. Модель недоступна.'));
    $pdo->prepare('UPDATE praktikum_responses SET sent_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$event['id']]);
    $pdo->commit();
    reply(200);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Praktikum: agent delivery failed for #' . $event['id']);
    reply(503);
}
