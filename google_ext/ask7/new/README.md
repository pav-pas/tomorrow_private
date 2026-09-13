# ask7

Расширение Chrome + PHP-бэкенд с аккаунтами, балансом и шифрованием запросов.

## Ключ (одно поле)

В БД колонка `accounts.auth_key`. В админке/CLI выводится как **`key`**.

Этот же `key`:
- вставляется в Options расширения;
- шифрует запрос (AES-GCM);
- ищет аккаунт на сервере (по hash, в протоколе поле `kid` — служебное, не второй ключ).

## Структура на сервере

Выложить содержимое `backend/` в `https://lab7.kz/ask7/`:

```
/ask7/
  api.php
  test.php
  cli.php
  config.php          ← из config.example.php
  schema.sql          ← лучше вынести вне www, путь в config → schema_sql
  admin/
  lib/
  .htaccess
```

Расширение:
- `https://lab7.kz/ask7/api.php` — боевой
- `https://lab7.kz/ask7/test.php` — заглушка

## БД (чистая установка)

1. Создать пустую MySQL-базу (имя как в `config.php` → `db.name`).
2. Заполнить `config.php` (DB, OpenAI, admin, `schema_sql`).
3. В админке или CLI: команда **`install`** — создаст таблицы и demo-аккаунт, если `accounts` пуста.

```bash
# или вручную:
mysql -u ... -p ask7 < schema.sql
```

Таблица `accounts`: `id`, `name`, `auth_key`, `active`, `balance`, даты. Отдельного `key_id` нет.

## CLI / админка

```bash
php cli.php install
php cli.php accounts:list
php cli.php accounts:add --name="Ivan"              # сгенерирует key
php cli.php accounts:add --name="Ivan" --key=SECRET --balance=5
php cli.php accounts:topup --id=1 --amount=10
php cli.php accounts:set-active --id=1 --active=0
php cli.php accounts:show --id=1
```

Веб: `https://lab7.kz/ask7/admin/` — те же команды в PHP напрямую (без shell).  
Логин: `admin.login` / `admin.password` в config.

`schema_sql` в config: `'schema_sql' => __DIR__ . '/…'` (`__DIR__` = каталог `config.php`).

System-инструкции к каждому боевому запросу — файл `prequest.txt` рядом с config (`system_instructions_file`). Пустой/нет файла = без инструкций.

## Расширение

1. Load unpacked → `google_ext/extension`
2. Options: вставить **key** из `accounts:list` / `accounts:show` → Сохранить
3. Hotkey по умолчанию Alt+1; баланс/история в Options

Скрытый тест: в поле ключа сохранить `ask7::dev:show` / `ask7::dev:hide` (не ключи аккаунта).

## Протокол

`{ v, kid, iv, data }` — AES-256-GCM от SHA-256(key).  
`kid` = первые 16 hex SHA-256(key) только для поиска строки в БД; секрет в JSON не едет.

Ops: `ask` / `balance` / `history`.


test key 3f5f91cf78480a33