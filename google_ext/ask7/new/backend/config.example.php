<?php
/**
 * ask7 — пример конфига.
 * Скопировать в config.php (сейчас bootstrap ищет его рядом с api.php: /ask7/config.php).
 *
 * Важно: __DIR__ ниже — это всегда каталог ЭТОГО файла (config.php),
 * а не document root и не тот скрипт, который сделал require.
 * От него и задавайте пути к файлам вне www.
 */
return [
    // MySQL
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'ask7',
        'user' => 'ask7',
        'pass' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    // Путь к schema.sql относительно каталога config.php (__DIR__).
    // Пример: конфиг в /ask7/, схема вне www → __DIR__ . '/../../private/ask7/schema.sql'
    // Пример: конфиг и schema лежат рядом → __DIR__ . '/schema.sql'
    'schema_sql' => __DIR__ . '/schema.sql',

    // OpenAI (только api.php)
    'openai_api_key' => 'sk-REPLACE_ME',
    'openai_model' => 'gpt-4o-mini',

    // System-инструкции к каждому запросу — из файла рядом с config.php.
    // Пустой файл или отсутствие файла = без инструкций.
    'system_instructions_file' => __DIR__ . '/prequest.txt',

    // Цены модели USD за 1M токенов (до множителя) — подставьте актуальные
    'price_input_per_1m' => 0.15,
    'price_output_per_1m' => 0.60,

    // Наценка: итоговая стоимость = openai_cost * cost_multiplier
    'cost_multiplier' => 2.0,

    // Сколько записей истории отдавать в расширение
    'history_limit' => 50,

    // Веб-админка /ask7/admin/ (логин формы; сверху можно auth_basic)
    'admin' => [
        'login' => 'admin',
        'password' => 'CHANGE_ME_ADMIN_PASSWORD',
    ],
];
