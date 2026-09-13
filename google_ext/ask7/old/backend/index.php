<?php
/**
 * =============================================================================
 * index.php — БОЕВОЙ бэкенд ask7 (OpenAI)
 * =============================================================================
 *
 * Назначение:
 *   Принимает ОДИН POST от расширения, проверяет ключ по whitelist (config.php),
 *   расшифровывает промпт, шлёт в OpenAI, шифрует ответ обратно.
 *
 * Отдельного запроса «логин / проверка доступа» нет.
 * Расширение → один fetch(API_URL) с envelope { v, kid, iv, data }.
 *
 * Сейчас в API_URL расширения указан stub:
 *   https://lab7.kz/ask7.php  → файл ask7.php (заглушка без OpenAI).
 * Когда stub больше не нужен — залить эту логику как ask7.php на сервер
 * или сменить API_URL на этот скрипт. Поле "key" в JSON, если придёт,
 * здесь ИГНОРИРУЕТСЯ (секрет только из config.php по kid).
 *
 * Нужен config.php (см. config.example.php): openai_api_key + auth_keys.
 * =============================================================================
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// CORS: extension background fetch is extension-origin; still allow preflight safely.
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    http_response_code(204);
    exit;
}

header('Access-Control-Allow-Origin: *');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ask7_error(405, 'Method not allowed');
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    ask7_error(500, 'config.php missing — copy config.example.php');
}

/** @var array $config */
$config = require $configPath;

$openaiKey = trim((string)($config['openai_api_key'] ?? ''));
$model = trim((string)($config['openai_model'] ?? 'gpt-4o-mini'));
$keys = $config['auth_keys'] ?? [];
if (!is_array($keys) || $openaiKey === '') {
    ask7_error(500, 'Invalid config');
}

$raw = file_get_contents('php://input');
$envelope = json_decode($raw ?: '', true);
if (!is_array($envelope)) {
    ask7_error(400, 'Invalid JSON');
}

$kid = (string)($envelope['kid'] ?? '');
$secret = ask7_find_secret_by_kid($keys, $kid);
if ($secret === null) {
    ask7_error(403, 'Unauthorized');
}

try {
    $payload = ask7_decrypt($secret, $envelope);
} catch (Throwable $e) {
    ask7_error(403, 'Unauthorized');
}

$prompt = isset($payload['prompt']) ? trim((string)$payload['prompt']) : '';
if ($prompt === '') {
    ask7_error(400, 'Empty prompt');
}

try {
    $reply = ask7_openai_chat($openaiKey, $model, $prompt);
} catch (Throwable $e) {
    ask7_error(502, 'Upstream AI error: ' . $e->getMessage());
}

try {
    $out = ask7_encrypt($secret, ['reply' => $reply]);
} catch (Throwable $e) {
    ask7_error(500, 'Encrypt failed');
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;

// ---------------------------------------------------------------------------

function ask7_error(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * @param list<string> $keys
 */
function ask7_find_secret_by_kid(array $keys, string $kid): ?string
{
    if ($kid === '' || !preg_match('/^[a-f0-9]{16}$/', $kid)) {
        return null;
    }
    foreach ($keys as $secret) {
        $secret = trim((string)$secret);
        if ($secret === '') {
            continue;
        }
        if (ask7_key_id($secret) === $kid) {
            return $secret;
        }
    }
    return null;
}

function ask7_key_id(string $secret): string
{
    return substr(hash('sha256', $secret, false), 0, 16);
}

function ask7_aes_key(string $secret): string
{
    return hash('sha256', $secret, true); // 32 raw bytes
}

/**
 * @param array<string,mixed> $envelope
 * @return array<string,mixed>
 */
function ask7_decrypt(string $secret, array $envelope): array
{
    if ((int)($envelope['v'] ?? 0) !== 1) {
        throw new RuntimeException('bad version');
    }
    $iv = base64_decode((string)($envelope['iv'] ?? ''), true);
    $data = base64_decode((string)($envelope['data'] ?? ''), true);
    if ($iv === false || $data === false || strlen($iv) !== 12) {
        throw new RuntimeException('bad ciphertext');
    }
    // Web Crypto AES-GCM appends 16-byte tag at the end of ciphertext.
    if (strlen($data) < 17) {
        throw new RuntimeException('short ciphertext');
    }
    $tag = substr($data, -16);
    $cipher = substr($data, 0, -16);
    $plain = openssl_decrypt(
        $cipher,
        'aes-256-gcm',
        ask7_aes_key($secret),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    if ($plain === false) {
        throw new RuntimeException('decrypt failed');
    }
    $json = json_decode($plain, true);
    if (!is_array($json)) {
        throw new RuntimeException('bad payload');
    }
    return $json;
}

/**
 * @param array<string,mixed> $payload
 * @return array{v:int,kid:string,iv:string,data:string}
 */
function ask7_encrypt(string $secret, array $payload): array
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'aes-256-gcm',
        ask7_aes_key($secret),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );
    if ($cipher === false || $tag === '') {
        throw new RuntimeException('encrypt failed');
    }
    return [
        'v' => 1,
        'kid' => ask7_key_id($secret),
        'iv' => base64_encode($iv),
        'data' => base64_encode($cipher . $tag),
    ];
}

function ask7_openai_chat(string $apiKey, string $model, string $prompt): string
{
    $body = [
        'model' => $model,
        'messages' => [
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ],
        'temperature' => 0.3,
    ];

    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    if ($ch === false) {
        throw new RuntimeException('curl init failed');
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 180,
    ]);

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || $response === false) {
        throw new RuntimeException('network error');
    }

    $json = json_decode($response, true);
    if (!is_array($json)) {
        throw new RuntimeException('bad upstream JSON');
    }

    if ($status >= 400) {
        $msg = $json['error']['message'] ?? ('HTTP ' . $status);
        throw new RuntimeException((string)$msg);
    }

    $text = $json['choices'][0]['message']['content'] ?? null;
    if (!is_string($text) || $text === '') {
        throw new RuntimeException('empty model reply');
    }

    return $text;
}
