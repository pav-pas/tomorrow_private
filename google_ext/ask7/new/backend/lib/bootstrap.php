<?php
/**
 * Shared helpers: config, DB, crypto, accounts, billing, OpenAI.
 */

declare(strict_types=1);

function ask7_config(): array
{
    static $config;
    if ($config !== null) {
        return $config;
    }
    $path = dirname(__DIR__) . '/config.php';
    if (!is_file($path)) {
        throw new RuntimeException('config.php missing — copy config.example.php');
    }
    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('Invalid config.php');
    }
    return $config;
}

function ask7_pdo(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $db = ask7_config()['db'] ?? [];
    $host = $db['host'] ?? '127.0.0.1';
    $port = (int)($db['port'] ?? 3306);
    $name = $db['name'] ?? '';
    $user = $db['user'] ?? '';
    $pass = $db['pass'] ?? '';
    $charset = $db['charset'] ?? 'utf8mb4';
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

function ask7_key_id(string $secret): string
{
    return substr(hash('sha256', $secret, false), 0, 16);
}

function ask7_aes_key(string $secret): string
{
    return hash('sha256', $secret, true);
}

function ask7_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** @return array<string,mixed> */
function ask7_decrypt(string $secret, array $envelope): array
{
    if ((int)($envelope['v'] ?? 0) !== 1) {
        throw new RuntimeException('bad version');
    }
    $iv = base64_decode((string)($envelope['iv'] ?? ''), true);
    $data = base64_decode((string)($envelope['data'] ?? ''), true);
    if ($iv === false || $data === false || strlen($iv) !== 12 || strlen($data) < 17) {
        throw new RuntimeException('bad ciphertext');
    }
    $tag = substr($data, -16);
    $cipher = substr($data, 0, -16);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', ask7_aes_key($secret), OPENSSL_RAW_DATA, $iv, $tag);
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

function ask7_http_error(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function ask7_cors(): void
{
    header('Access-Control-Allow-Origin: *');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept');
        http_response_code(204);
        exit;
    }
}

/**
 * Resolve account by kid from encrypted envelope.
 * kid = первые 16 hex SHA-256(auth_key); в БД одно поле auth_key (уникальный индекс).
 * @return array{id:int,name:string,auth_key:string,active:int,balance:string}
 */
function ask7_account_by_kid(string $kid): array
{
    if ($kid === '' || !preg_match('/^[a-f0-9]{16}$/', $kid)) {
        throw new RuntimeException('Unauthorized');
    }
    // Одно поле auth_key; lookup без отдельной колонки key_id
    $stmt = ask7_pdo()->prepare(
        'SELECT id, name, auth_key, active, balance
         FROM accounts
         WHERE LEFT(SHA2(auth_key, 256), 16) = ?
         LIMIT 1'
    );
    $stmt->execute([$kid]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Unauthorized');
    }
    if (!(int)$row['active']) {
        throw new RuntimeException('Account disabled');
    }
    return $row;
}

function ask7_generate_key(): string
{
    // 8 bytes → 16 hex. Хватает с запасом на ≤10k аккаунтов.
    return bin2hex(random_bytes(8));
}

/** @deprecated alias */
function ask7_generate_access_key(): string
{
    return ask7_generate_key();
}

/**
 * Текст system-инструкций из файла (обычно prequest.txt рядом с config.php).
 * @param array<string,mixed> $cfg
 */
function ask7_load_system_instructions(array $cfg): string
{
    $file = trim((string)($cfg['system_instructions_file'] ?? ''));
    if ($file === '') {
        // fallback: рядом с config.php
        $file = dirname(__DIR__) . '/prequest.txt';
    }
    if (!is_file($file) || !is_readable($file)) {
        return '';
    }
    $text = file_get_contents($file);
    if ($text === false) {
        return '';
    }
    return trim($text);
}

/**
 * @return array{prompt_tokens:int,completion_tokens:int,total_tokens:int,reply:string}
 */
function ask7_openai_chat(string $prompt): array
{
    $cfg = ask7_config();
    $apiKey = trim((string)($cfg['openai_api_key'] ?? ''));
    $model = trim((string)($cfg['openai_model'] ?? 'gpt-4o-mini'));
    if ($apiKey === '') {
        throw new RuntimeException('openai_api_key not set');
    }

    $messages = [];
    $instructions = ask7_load_system_instructions($cfg);
    if ($instructions !== '') {
        $messages[] = ['role' => 'system', 'content' => $instructions];
    }
    $messages[] = ['role' => 'user', 'content' => $prompt];

    $body = [
        'model' => $model,
        'messages' => $messages,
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
        throw new RuntimeException('OpenAI network error');
    }
    $json = json_decode($response, true);
    if (!is_array($json)) {
        throw new RuntimeException('OpenAI bad JSON');
    }
    if ($status >= 400) {
        throw new RuntimeException((string)($json['error']['message'] ?? ('HTTP ' . $status)));
    }
    $text = $json['choices'][0]['message']['content'] ?? null;
    if (!is_string($text) || $text === '') {
        throw new RuntimeException('Empty model reply');
    }
    $text = ask7_strip_reply_wrappers($text);
    if ($text === '') {
        throw new RuntimeException('Empty model reply');
    }
    $usage = $json['usage'] ?? [];
    return [
        'reply' => $text,
        'prompt_tokens' => (int)($usage['prompt_tokens'] ?? 0),
        'completion_tokens' => (int)($usage['completion_tokens'] ?? 0),
        'total_tokens' => (int)($usage['total_tokens'] ?? 0),
    ];
}

/**
 * Убирает markdown-ограждения ``` / ```go и типичный хвост «### Объяснение…».
 */
function ask7_strip_reply_wrappers(string $text): string
{
    $text = trim($text);

    // Весь ответ в одном fence
    if (preg_match('/^```(?:[a-zA-Z0-9_+-]*)?\s*\r?\n([\s\S]*?)\r?\n```\s*$/', $text, $m)) {
        $text = trim($m[1]);
    } else {
        // Открывающий fence в начале
        $text = preg_replace('/^```(?:[a-zA-Z0-9_+-]*)?\s*\r?\n/', '', $text) ?? $text;
        // Закрывающий fence в конце
        $text = preg_replace('/\r?\n```\s*$/', '', $text) ?? $text;
        $text = trim($text);
    }

    // Обрезать markdown-хвост после кода (объяснения и т.п.)
    if (preg_match('/\n###\s+/', $text, $m, PREG_OFFSET_CAPTURE)) {
        $pos = (int)$m[0][1];
        $before = trim(substr($text, 0, $pos));
        if ($before !== '') {
            $text = $before;
        }
    }

    return trim($text);
}

function ask7_calc_cost_usd(int $promptTokens, int $completionTokens): float
{
    $cfg = ask7_config();
    $in = (float)($cfg['price_input_per_1m'] ?? 0);
    $out = (float)($cfg['price_output_per_1m'] ?? 0);
    $mult = (float)($cfg['cost_multiplier'] ?? 1);
    if ($mult < 0) {
        $mult = 0;
    }
    $raw = ($promptTokens / 1_000_000) * $in + ($completionTokens / 1_000_000) * $out;
    return round($raw * $mult, 6);
}

/**
 * Charge usage and log request (no prompt text).
 * @param array{id:int} $account
 * @return array{cost_usd:float,balance_after:float,request_id:int}
 */
function ask7_bill_usage(array $account, string $mode, int $promptTokens, int $completionTokens, int $totalTokens): array
{
    $cost = ask7_calc_cost_usd($promptTokens, $completionTokens);
    $pdo = ask7_pdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT balance FROM accounts WHERE id = ? FOR UPDATE');
        $stmt->execute([(int)$account['id']]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Account missing');
        }
        $balance = (float)$row['balance'];
        if ($balance < $cost) {
            throw new RuntimeException('Не хватает средств на балансе');
        }
        $after = round($balance - $cost, 6);
        $now = ask7_now();
        $pdo->prepare('UPDATE accounts SET balance = ?, updated_at = ? WHERE id = ?')
            ->execute([$after, $now, (int)$account['id']]);

        $meta = json_encode([
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'mode' => $mode,
            'multiplier' => (float)(ask7_config()['cost_multiplier'] ?? 1),
        ], JSON_UNESCAPED_UNICODE);

        $pdo->prepare(
            'INSERT INTO transactions (account_id, type, amount, balance_after, note, meta_json, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int)$account['id'],
            'usage',
            -$cost,
            $after,
            'AI request',
            $meta,
            $now,
        ]);

        $pdo->prepare(
            'INSERT INTO requests (account_id, mode, prompt_tokens, completion_tokens, total_tokens, cost_usd, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int)$account['id'],
            $mode,
            $promptTokens,
            $completionTokens,
            $totalTokens,
            $cost,
            $now,
        ]);
        $requestId = (int)$pdo->lastInsertId();
        $pdo->commit();
        return ['cost_usd' => $cost, 'balance_after' => $after, 'request_id' => $requestId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function ask7_topup(int $accountId, float $amount, string $note = 'CLI topup'): array
{
    if ($amount <= 0) {
        throw new InvalidArgumentException('Amount must be > 0');
    }
    $pdo = ask7_pdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, balance FROM accounts WHERE id = ? FOR UPDATE');
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Account not found');
        }
        $after = round((float)$row['balance'] + $amount, 6);
        $now = ask7_now();
        $pdo->prepare('UPDATE accounts SET balance = ?, updated_at = ? WHERE id = ?')
            ->execute([$after, $now, $accountId]);
        $pdo->prepare(
            'INSERT INTO transactions (account_id, type, amount, balance_after, note, meta_json, created_at)
             VALUES (?, ?, ?, ?, ?, NULL, ?)'
        )->execute([$accountId, 'topup', $amount, $after, $note, $now]);
        $txId = (int)$pdo->lastInsertId();
        $pdo->commit();
        return ['transaction_id' => $txId, 'balance_after' => $after];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return list<array{id:int,created_at:string,cost_usd:string}>
 */
function ask7_history(int $accountId, int $limit): array
{
    $limit = max(1, min(200, $limit));
    $stmt = ask7_pdo()->prepare(
        'SELECT id, created_at, cost_usd FROM requests WHERE account_id = ? ORDER BY id DESC LIMIT ' . (int)$limit
    );
    $stmt->execute([$accountId]);
    return $stmt->fetchAll();
}

/**
 * Read POST envelope, auth account, decrypt payload.
 * @return array{account:array,secret:string,payload:array}
 */
function ask7_auth_decrypt_request(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        ask7_http_error(405, 'Method not allowed');
    }
    $raw = file_get_contents('php://input');
    $envelope = json_decode($raw ?: '', true);
    if (!is_array($envelope)) {
        ask7_http_error(400, 'Invalid JSON');
    }
    // Ignore cleartext key if present — auth via DB auth_key + kid hash
    unset($envelope['key']);

    try {
        $account = ask7_account_by_kid((string)($envelope['kid'] ?? ''));
        $secret = (string)$account['auth_key'];
        $payload = ask7_decrypt($secret, $envelope);
    } catch (Throwable $e) {
        ask7_http_error(403, $e->getMessage() === 'Account disabled' ? 'Account disabled' : 'Unauthorized');
    }

    return ['account' => $account, 'secret' => $secret, 'payload' => $payload];
}
