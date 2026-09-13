<?php
/**
 * Скопировать в config.php на сервере и заполнить.
 * Не коммитить config.php с живыми секретами.
 *
 * - ask7.php (заглушка): config.php НЕ обязателен, если расширение шлёт поле "key".
 * - index.php (боевой): config.php обязателен (openai_api_key + auth_keys).
 */
return [
    // Только для боевого index.php
    'openai_api_key' => 'sk-REPLACE_ME',
    'openai_model' => 'gpt-4o-mini',

    // Те же строки, что в Options расширения. Нужны боевому бэкенду;
    // заглушке — только как запасной путь, если поля "key" нет.
    'auth_keys' => [
        'REPLACE_WITH_LONG_RANDOM_SECRET_FOR_USER_1',
        // 'another-user-secret',
    ],
];
