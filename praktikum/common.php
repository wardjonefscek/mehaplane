<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
function database(): PDO {
    $site = require __DIR__ . '/../api/config.php';
    $db = $site['db'];
    $pdo = new PDO(
        'mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=utf8mb4',
        $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("CREATE TABLE IF NOT EXISTS praktikum_responses (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        fields JSON NOT NULL,
        created CHAR(20) NOT NULL,
        sent_at DATETIME NULL,
        KEY pending (sent_at, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return $pdo;
}

function reply(int $status, array $data = []): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode((object)$data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function requestData(): array {
    $data = json_decode(file_get_contents('php://input', false, null, 0, 8193), true);
    return is_array($data) ? $data : [];
}

function telegram(array $config, string $text): void {
    $result = postJson('https://api.telegram.org/bot' . $config['telegram_token'] . '/sendMessage', [
        'chat_id' => $config['telegram_chat_id'], 'text' => $text,
    ], [], 7);
    if (($result['ok'] ?? false) !== true) throw new RuntimeException('Telegram rejected message');
}

function postJson(string $url, array $data, array $headers, int $timeout): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $result = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if (!is_string($result) || $status < 200 || $status >= 300) {
        throw new RuntimeException('Delivery HTTP ' . $status);
    }
    $decoded = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) throw new RuntimeException('Unexpected JSON response');
    return $decoded;
}

function deliver(array $config, array $event): void {
    postJson($config['webhook_url'], $event, [
        'X-Praktikum-Secret: ' . $config['webhook_secret'],
    ], 30);
}
