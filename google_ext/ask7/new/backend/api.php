<?php
/**
 * =============================================================================
 * api.php — БОЕВОЙ endpoint ask7
 * =============================================================================
 * URL: https://lab7.kz/ask7/api.php
 * Config: /ask7/config.php (БД + OpenAI + множитель стоимости)
 *
 * Один POST, тело: { v, kid, iv, data } — AES-GCM от accounts.auth_key (key).
 * kid — hash для поиска аккаунта, не отдельный пользовательский секрет.
 * Внутри plaintext JSON:
 *   { "op": "ask", "prompt": "..." }     — запрос к ИИ + списание
 *   { "op": "balance" }                 — баланс аккаунта
 *   { "op": "history" }                 — последние запросы (id, date, cost; без текста)
 *
 * Ответ всегда зашифрован тем же ключом аккаунта: { reply|balance|items, ... }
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

    // op = ask (default)
    $prompt = isset($payload['prompt']) ? trim((string)$payload['prompt']) : '';
    if ($prompt === '') {
        ask7_http_error(400, 'Empty prompt');
    }

    if ((float)$account['balance'] <= 0) {
        ask7_http_error(402, 'Не хватает средств на балансе');
    }

    $ai = ask7_openai_chat($prompt);
    $bill = ask7_bill_usage(
        $account,
        'api',
        $ai['prompt_tokens'],
        $ai['completion_tokens'],
        $ai['total_tokens'] ?: ($ai['prompt_tokens'] + $ai['completion_tokens'])
    );

    $out = ask7_encrypt($secret, [
        'reply' => $ai['reply'],
        'cost_usd' => $bill['cost_usd'],
        'balance_after' => $bill['balance_after'],
        'request_id' => $bill['request_id'],
    ]);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    $msg = $e->getMessage();
    if ($msg === 'Insufficient balance' || $msg === 'Не хватает средств на балансе') {
        ask7_http_error(402, 'Не хватает средств на балансе');
    }
    if (strpos($msg, 'OpenAI') === 0 || strpos($msg, 'model') !== false) {
        ask7_http_error(502, $msg);
    }
    ask7_http_error(500, $msg);
}
