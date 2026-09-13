<?php
/**
 * =============================================================================
 * ask7.php — ВРЕМЕННАЯ ЗАГЛУШКА бэкенда (без OpenAI)
 * =============================================================================
 *
 * Куда класть на сервере:
 *   https://lab7.kz/ask7.php
 *   (тот же URL, что прописан в extension/background.js → API_URL)
 *
 * Что делает расширение:
 *   Один POST с зашифрованным промптом. Отдельного запроса «проверка авторизации»
 *   нет — доступ и шифрование завязаны на один пользовательский ключ.
 *
 * Зачем эта заглушка:
 *   Проверить цепочку: выделение → hotkey → POST → ответ подставляется в поле.
 *   Вместо ответа ИИ возвращаем готовый текст («Все ок…»).
 *
 * Про «без проверки ключа»:
 *   Whitelist (config.php) здесь НЕ обязателен.
 *   Расширение временно дописывает поле "key" в JSON (см. background.js),
 *   заглушка берёт его, расшифровывает промпт и этим же ключом шифрует ответ.
 *   На MITM/прокси ключ в этом режиме виден — так и задумано только для stub.
 *
 * Боевой бэкенд (с OpenAI + whitelist, без поля key):
 *   См. index.php в этой же папке. Позже можно переименовать/подменить ask7.php
 *   или сменить API_URL в расширении.
 *
 * Формат (как у боевого):
 *   Запрос:  { v, kid, iv, data [, key] }  data = AES-GCM( JSON{ prompt } )
 *   Ответ:   { v, kid, iv, data }         data = AES-GCM( JSON{ reply } )
 * =============================================================================
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    http_response_code(204);
    exit;
}

header('Access-Control-Allow-Origin: *');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ask7_stub_error(405, 'Method not allowed');
}

$raw = file_get_contents('php://input');
$envelope = json_decode($raw ?: '', true);
if (!is_array($envelope)) {
    ask7_stub_error(400, 'Invalid JSON');
}

/*
 * Ключ для расшифровки:
 * 1) поле "key" из тела (stub-режим расширения) — приоритет, без whitelist;
 * 2) иначе ищем по kid в config.php → auth_keys (если файл есть).
 */
$secret = trim((string)($envelope['key'] ?? ''));
if ($secret === '') {
    $secret = ask7_stub_secret_from_config((string)($envelope['kid'] ?? ''));
}
if ($secret === '') {
    ask7_stub_error(
        403,
        'No key: extension must send "key", or put the same secret in config.php auth_keys'
    );
}

try {
    $payload = ask7_stub_decrypt($secret, $envelope);
} catch (Throwable $e) {
    ask7_stub_error(403, 'Decrypt failed: ' . $e->getMessage());
}

$prompt = isset($payload['prompt']) ? trim((string)$payload['prompt']) : '';
if ($prompt === '') {
    ask7_stub_error(400, 'Empty prompt');
}

// Текст «как от ИИ» — попадёт в поле вместо выделения после расшифровки в расширении.
$reply = "Все ок\n"
    . "Ваш ключ: " . $secret . "\n"
    . "Ваш промпт: " . $prompt;

try {
    $out = ask7_stub_encrypt($secret, ['reply' => $reply]);
} catch (Throwable $e) {
    ask7_stub_error(500, 'Encrypt failed');
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;

// ---------------------------------------------------------------------------
// Helpers (копия протокола из index.php; префикс ask7_stub_, чтобы не конфликтовать
// если когда-нибудь оба файла подключат вместе)
// ---------------------------------------------------------------------------

function ask7_stub_error(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function ask7_stub_secret_from_config(string $kid): string
{
    $configPath = __DIR__ . '/config.php';
    if (!is_file($configPath) || $kid === '') {
        return '';
    }
    /** @var mixed $config */
    $config = require $configPath;
    $keys = is_array($config) ? ($config['auth_keys'] ?? []) : [];
    if (!is_array($keys)) {
        return '';
    }
    foreach ($keys as $candidate) {
        $candidate = trim((string)$candidate);
        if ($candidate !== '' && ask7_stub_key_id($candidate) === $kid) {
            return $candidate;
        }
    }
    return '';
}

function ask7_stub_key_id(string $secret): string
{
    return substr(hash('sha256', $secret, false), 0, 16);
}

function ask7_stub_aes_key(string $secret): string
{
    return hash('sha256', $secret, true);
}

/**
 * @param array<string,mixed> $envelope
 * @return array<string,mixed>
 */
function ask7_stub_decrypt(string $secret, array $envelope): array
{
    if ((int)($envelope['v'] ?? 0) !== 1) {
        throw new RuntimeException('bad version');
    }
    $iv = base64_decode((string)($envelope['iv'] ?? ''), true);
    $data = base64_decode((string)($envelope['data'] ?? ''), true);
    if ($iv === false || $data === false || strlen($iv) !== 12) {
        throw new RuntimeException('bad ciphertext');
    }
    if (strlen($data) < 17) {
        throw new RuntimeException('short ciphertext');
    }
    $tag = substr($data, -16);
    $cipher = substr($data, 0, -16);
    $plain = openssl_decrypt(
        $cipher,
        'aes-256-gcm',
        ask7_stub_aes_key($secret),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    if ($plain === false) {
        throw new RuntimeException('openssl_decrypt failed');
    }
    $json = json_decode($plain, true);
    if (!is_array($json)) {
        throw new RuntimeException('bad payload JSON');
    }
    return $json;
}

/**
 * @param array<string,mixed> $payload
 * @return array{v:int,kid:string,iv:string,data:string}
 */
function ask7_stub_encrypt(string $secret, array $payload): array
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'aes-256-gcm',
        ask7_stub_aes_key($secret),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );
    if ($cipher === false || $tag === '') {
        throw new RuntimeException('openssl_encrypt failed');
    }
    return [
        'v' => 1,
        'kid' => ask7_stub_key_id($secret),
        'iv' => base64_encode($iv),
        'data' => base64_encode($cipher . $tag),
    ];
}
