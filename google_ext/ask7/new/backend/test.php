<?php
/**
 * =============================================================================
 * test.php — ЗАГЛУШКА (без OpenAI, без списания)
 * =============================================================================
 * URL: https://lab7.kz/ask7/test.php
 * Config / БД: те же, что у api.php (/ask7/config.php).
 *
 * Ключ проверяется так же: kid (hash) → accounts.auth_key, AES-GCM тем же key.
 * Отличие от api.php: не вызывает ИИ, не пишет usage/requests, не трогает баланс.
 * Ответ: фиксированный текст «Все ок…» + echo промпта (для проверки цепочки).
 *
 * Поддерживает op=ask | balance | history (balance/history читают реальные данные БД).
 * =============================================================================
 */

declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
ask7_cors();

try {
    $auth = ask7_auth_decrypt_request();
} catch (Throwable $e) {
    ask7_http_error(500, $e->getMessage());
}

$account = $auth['account'];
$secret = $auth['secret'];
$payload = $auth['payload'];
$op = (string)($payload['op'] ?? 'ask');

try {
    if ($op === 'balance') {
        $out = ask7_encrypt($secret, [
            'balance' => (float)$account['balance'],
            'account_id' => (int)$account['id'],
            'name' => (string)$account['name'],
            'active' => (bool)(int)$account['active'],
        ]);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($op === 'history') {
        $limit = (int)(ask7_config()['history_limit'] ?? 50);
        $items = ask7_history((int)$account['id'], $limit);
        $out = ask7_encrypt($secret, ['items' => $items]);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $prompt = isset($payload['prompt']) ? trim((string)$payload['prompt']) : '';
    if ($prompt === '') {
        ask7_http_error(400, 'Empty prompt');
    }

    $reply = "Все ок (test mode)\n"
        . 'Account #' . (int)$account['id'] . ' (' . $account['name'] . ")\n"
        . 'Промпт: ' . $prompt;

    $out = ask7_encrypt($secret, [
        'reply' => $reply,
        'cost_usd' => 0,
        'balance_after' => (float)$account['balance'],
        'request_id' => 0,
    ]);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    ask7_http_error(500, $e->getMessage());
}
