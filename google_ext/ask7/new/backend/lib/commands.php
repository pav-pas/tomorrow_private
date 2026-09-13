<?php
/**
 * Общие команды ask7 (CLI и веб-админка).
 * На shared-хостинге без proc_open админка вызывает эти функции напрямую.
 */

declare(strict_types=1);

/** @return list<string> */
function ask7_cli_allowed_commands(): array
{
    return array_keys(ask7_cli_command_meta());
}

/**
 * Описание команд для CLI/админки.
 *
 * @return array<string, array{title:string, needs_params:bool, params:array<string, string>}>
 */
function ask7_cli_command_meta(): array
{
    return [
        'install' => [
            'title' => 'Создаёт таблицы из schema.sql (если нет). Если accounts пуста — демо-аккаунт с балансом $1 и печатает key.',
            'needs_params' => false,
            'params' => [],
        ],
        'accounts:list' => [
            'title' => 'Список аккаунтов: id, имя, key, активность, баланс.',
            'needs_params' => false,
            'params' => [],
        ],
        'accounts:add' => [
            'title' => 'Создаёт новый аккаунт. Если --key не указан — ключ генерируется и выводится в ответе. Этот же key вставляется в расширение.',
            'needs_params' => true,
            'params' => [
                'name' => 'обязательный — имя аккаунта, например Ivan',
                'key' => 'необязательный — свой ключ; иначе сгенерируется',
                'balance' => 'необязательный — стартовый баланс в USD, например 1 или 10.5',
            ],
        ],
        'accounts:topup' => [
            'title' => 'Пополняет баланс аккаунта и пишет транзакцию в историю.',
            'needs_params' => true,
            'params' => [
                'id' => 'обязательный — ID аккаунта',
                'amount' => 'обязательный — сумма пополнения > 0',
                'note' => 'необязательный — комментарий к операции',
            ],
        ],
        'accounts:set-active' => [
            'title' => 'Включает или отключает аккаунт (disabled не может пользоваться API).',
            'needs_params' => true,
            'params' => [
                'id' => 'обязательный — ID аккаунта',
                'active' => 'обязательный — 1 (вкл) или 0 (выкл)',
            ],
        ],
        'accounts:show' => [
            'title' => 'Карточка аккаунта (поле key) и последние транзакции.',
            'needs_params' => true,
            'params' => [
                'id' => 'обязательный — ID аккаунта',
            ],
        ],
        'help' => [
            'title' => 'Краткая справка по доступным командам.',
            'needs_params' => false,
            'params' => [],
        ],
    ];
}

/**
 * Выполнить whitelist-команду, вернуть текстовый вывод (как в терминале).
 *
 * @param array<string, mixed> $opts
 */
function ask7_cli_run(string $command, array $opts = []): string
{
    if (!in_array($command, ask7_cli_allowed_commands(), true)
        && !in_array($command, ['--help', '-h', ''], true)
    ) {
        throw new InvalidArgumentException('Unknown or disallowed command: ' . $command);
    }

    ob_start();
    try {
        switch ($command) {
            case 'install':
                ask7_cli_install();
                break;
            case 'accounts:list':
                ask7_cli_accounts_list();
                break;
            case 'accounts:add':
                ask7_cli_accounts_add($opts);
                break;
            case 'accounts:topup':
                ask7_cli_accounts_topup($opts);
                break;
            case 'accounts:set-active':
                ask7_cli_accounts_set_active($opts);
                break;
            case 'accounts:show':
                ask7_cli_accounts_show($opts);
                break;
            case 'help':
            case '--help':
            case '-h':
            case '':
                ask7_cli_help();
                break;
        }
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    return (string)ob_get_clean();
}

function ask7_cli_help(): void
{
    echo <<<TXT
ask7 commands

  install
  accounts:list
  accounts:add --name="Name" [--key=SECRET] [--balance=0]
  accounts:topup --id=ID --amount=10.5 [--note="..."]
  accounts:set-active --id=ID --active=0|1
  accounts:show --id=ID

install — создаёт таблицы (если нет). Если accounts пуста — демо-аккаунт.

TXT;
}

/** @param list<string> $args */
function ask7_cli_parse_opts(array $args): array
{
    $opts = [];
    foreach ($args as $arg) {
        if (strpos($arg, '--') !== 0) {
            continue;
        }
        $arg = substr($arg, 2);
        if (strpos($arg, '=') !== false) {
            [$k, $v] = explode('=', $arg, 2);
            $opts[$k] = $v;
        } else {
            $opts[$arg] = true;
        }
    }
    return $opts;
}

/** Разбор строки параметров админки: --key=value ... */
function ask7_cli_parse_params_line(string $paramsLine): array
{
    $paramsLine = trim($paramsLine);
    if ($paramsLine === '') {
        return [];
    }
    if (!preg_match_all('/(?:[^\s"]+|"[^"]*")+/', $paramsLine, $m)) {
        throw new InvalidArgumentException('Некорректная строка параметров');
    }
    $args = [];
    foreach ($m[0] as $token) {
        $token = trim($token, '"');
        if (strpos($token, '--') !== 0) {
            throw new InvalidArgumentException('Допустимы только параметры вида --имя=значение, лишнее: ' . $token);
        }
        $body = substr($token, 2);
        if ($body === '' || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*($|=)/', $body)) {
            throw new InvalidArgumentException('Некорректный параметр: ' . $token);
        }
        // Флаг без = (типа --foo) запрещаем в админке — только --key=value
        if (strpos($body, '=') === false) {
            throw new InvalidArgumentException('Нужен вид --имя=значение, получено: ' . $token);
        }
        $args[] = $token;
    }
    return ask7_cli_parse_opts($args);
}

/**
 * Проверка параметров команды: неизвестные/лишние — ошибка, команда не выполняется.
 *
 * @param array<string, mixed> $opts
 * @return array<string, mixed>
 */
function ask7_cli_validate_opts(string $command, array $opts): array
{
    $meta = ask7_cli_command_meta()[$command] ?? null;
    if ($meta === null) {
        throw new InvalidArgumentException('Неизвестная команда');
    }

    if (!$meta['needs_params']) {
        if ($opts !== []) {
            throw new InvalidArgumentException('Команда «' . $command . '» не принимает параметры');
        }
        return [];
    }

    $allowed = array_keys($meta['params']);
    foreach (array_keys($opts) as $key) {
        if (!in_array($key, $allowed, true)) {
            throw new InvalidArgumentException(
                'Неизвестный параметр --' . $key . '. Допустимы: --' . implode(', --', $allowed)
            );
        }
    }

    // Обязательные (по тексту «обязательный» в описании)
    foreach ($meta['params'] as $key => $desc) {
        if (stripos($desc, 'обязательный') === 0 && !array_key_exists($key, $opts)) {
            throw new InvalidArgumentException('Не указан обязательный параметр --' . $key);
        }
    }

    return $opts;
}

function ask7_cli_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function ask7_cli_install(): void
{
    $pdo = ask7_pdo();
    $hadAccounts = ask7_cli_table_exists($pdo, 'accounts');

    $schemaFile = trim((string)(ask7_config()['schema_sql'] ?? ''));
    if ($schemaFile === '') {
        throw new RuntimeException('schema_sql is empty — set path in config.php (e.g. __DIR__ . \'/schema.sql\')');
    }
    // Нормализуем .. и симлинки, если файл уже есть
    $resolved = realpath($schemaFile);
    if ($resolved !== false) {
        $schemaFile = $resolved;
    }
    if (!is_file($schemaFile)) {
        throw new RuntimeException('schema.sql not found: ' . $schemaFile);
    }
    $sql = file_get_contents($schemaFile);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('schema.sql empty: ' . $schemaFile);
    }

    $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
    $buf = '';
    foreach ($lines as $line) {
        $trim = ltrim($line);
        if ($trim === '' || strpos($trim, '--') === 0) {
            continue;
        }
        $buf .= $line . "\n";
    }
    $parts = preg_split('/;\s*\n/', $buf) ?: [];
    $executed = 0;
    foreach ($parts as $part) {
        $stmt = trim($part);
        if ($stmt === '') {
            continue;
        }
        $pdo->exec($stmt);
        $executed++;
    }

    echo "Schema applied ({$executed} statements).\n";
    echo 'accounts table existed before: ' . ($hadAccounts ? 'yes' : 'no') . "\n";

    ask7_cli_migrate_accounts_schema($pdo);

    $count = (int)$pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
    if ($count > 0) {
        echo "Accounts already present ({$count}) — demo user not created.\n";
        echo "Install OK.\n";
        return;
    }

    echo "No accounts — creating demo user...\n";
    ask7_cli_accounts_add([
        'name' => 'demo',
        'balance' => '1',
    ]);
    echo "Install OK. Put the key above into the Chrome extension options.\n";
}

/** Старая схема access_key+key_id → одно поле auth_key. */
function ask7_cli_migrate_accounts_schema(PDO $pdo): void
{
    if (!ask7_cli_table_exists($pdo, 'accounts')) {
        return;
    }
    $cols = $pdo->query('SHOW COLUMNS FROM accounts')->fetchAll(PDO::FETCH_COLUMN, 0);
    $cols = array_map('strval', $cols);

    if (in_array('access_key', $cols, true) && !in_array('auth_key', $cols, true)) {
        $pdo->exec('ALTER TABLE accounts CHANGE access_key auth_key VARCHAR(128) NOT NULL');
        echo "Migrated: access_key → auth_key\n";
        $cols = $pdo->query('SHOW COLUMNS FROM accounts')->fetchAll(PDO::FETCH_COLUMN, 0);
        $cols = array_map('strval', $cols);
    }

    if (in_array('key_id', $cols, true)) {
        try {
            $pdo->exec('ALTER TABLE accounts DROP INDEX uq_key_id');
        } catch (Throwable $e) {
            // index may already be gone / named differently
        }
        $pdo->exec('ALTER TABLE accounts DROP COLUMN key_id');
        echo "Migrated: dropped key_id (lookup by SHA2(auth_key))\n";
    }

    // ensure unique on auth_key
    if (in_array('auth_key', $cols, true) || in_array('auth_key', $pdo->query('SHOW COLUMNS FROM accounts')->fetchAll(PDO::FETCH_COLUMN, 0), true)) {
        try {
            $pdo->exec('ALTER TABLE accounts ADD UNIQUE KEY uq_auth_key (auth_key)');
        } catch (Throwable $e) {
            // already exists
        }
    }
}

function ask7_cli_accounts_list(): void
{
    $rows = ask7_pdo()->query(
        'SELECT id, name, auth_key, active, balance FROM accounts ORDER BY id'
    )->fetchAll();
    if (!$rows) {
        echo "(no accounts)\n";
        return;
    }
    printf("%-5s %-20s %-32s %-6s %12s\n", 'ID', 'NAME', 'KEY', 'ACTIVE', 'BALANCE');
    foreach ($rows as $r) {
        printf(
            "%-5d %-20s %-32s %-6s %12.6f\n",
            (int)$r['id'],
            mb_substr((string)$r['name'], 0, 20),
            (string)$r['auth_key'],
            (int)$r['active'] ? 'yes' : 'no',
            (float)$r['balance']
        );
    }
}

function ask7_cli_accounts_add(array $opts): void
{
    $name = trim((string)($opts['name'] ?? ''));
    if ($name === '') {
        throw new InvalidArgumentException('--name is required');
    }
    $key = trim((string)($opts['key'] ?? ''));
    if ($key === '') {
        $key = ask7_generate_key();
    }
    $balance = (float)($opts['balance'] ?? 0);
    if ($balance < 0) {
        throw new InvalidArgumentException('--balance must be >= 0');
    }
    $now = ask7_now();
    $pdo = ask7_pdo();
    $pdo->prepare(
        'INSERT INTO accounts (name, auth_key, active, balance, created_at, updated_at)
         VALUES (?, ?, 1, 0, ?, ?)'
    )->execute([$name, $key, $now, $now]);
    $id = (int)$pdo->lastInsertId();

    $balanceAfter = 0.0;
    if ($balance > 0) {
        $res = ask7_topup($id, $balance, 'Initial balance on create');
        $balanceAfter = (float)$res['balance_after'];
    }

    echo "Account created:\n";
    echo "  id:      {$id}\n";
    echo "  name:    {$name}\n";
    echo "  key:     {$key}\n";
    echo "  balance: " . number_format($balanceAfter, 6, '.', '') . "\n";
    echo "  active:  yes\n";
}

function ask7_cli_accounts_topup(array $opts): void
{
    $id = (int)($opts['id'] ?? 0);
    $amount = (float)($opts['amount'] ?? 0);
    $note = (string)($opts['note'] ?? 'topup');
    if ($id <= 0) {
        throw new InvalidArgumentException('--id is required');
    }
    $res = ask7_topup($id, $amount, $note);
    echo "Topup OK\n";
    echo "  account_id:     {$id}\n";
    echo "  amount:         " . number_format($amount, 6, '.', '') . "\n";
    echo "  transaction_id: {$res['transaction_id']}\n";
    echo "  balance_after:  " . number_format($res['balance_after'], 6, '.', '') . "\n";
}

function ask7_cli_accounts_set_active(array $opts): void
{
    $id = (int)($opts['id'] ?? 0);
    if ($id <= 0 || !isset($opts['active'])) {
        throw new InvalidArgumentException('--id and --active=0|1 required');
    }
    $active = (int)$opts['active'] ? 1 : 0;
    $stmt = ask7_pdo()->prepare('UPDATE accounts SET active = ?, updated_at = ? WHERE id = ?');
    $stmt->execute([$active, ask7_now(), $id]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Account not found');
    }
    echo "Account #{$id} active=" . ($active ? 'yes' : 'no') . "\n";
}

function ask7_cli_accounts_show(array $opts): void
{
    $id = (int)($opts['id'] ?? 0);
    if ($id <= 0) {
        throw new InvalidArgumentException('--id is required');
    }
    $stmt = ask7_pdo()->prepare(
        'SELECT id, name, auth_key AS `key`, active, balance, created_at, updated_at FROM accounts WHERE id = ?'
    );
    $stmt->execute([$id]);
    $r = $stmt->fetch();
    if (!$r) {
        throw new RuntimeException('Account not found');
    }
    echo "Account:\n";
    foreach ($r as $k => $v) {
        echo "  {$k}: {$v}\n";
    }
    echo "\nLast transactions:\n";
    $tx = ask7_pdo()->prepare(
        'SELECT id, type, amount, balance_after, note, created_at FROM transactions WHERE account_id = ? ORDER BY id DESC LIMIT 20'
    );
    $tx->execute([$id]);
    foreach ($tx->fetchAll() as $t) {
        printf(
            "  #%d %s %+0.6f → %0.6f  %s  %s\n",
            (int)$t['id'],
            $t['type'],
            (float)$t['amount'],
            (float)$t['balance_after'],
            $t['created_at'],
            (string)$t['note']
        );
    }
}
