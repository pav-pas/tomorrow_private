<?php
/**
 * =============================================================================
 * cli.php — управление через командную строку (если на сервере есть SSH/cron)
 * =============================================================================
 * На shared без shell используйте веб-админку /ask7/admin/ — те же команды
 * вызываются напрямую в PHP (без proc_open).
 *
 *   php cli.php install
 *   php cli.php accounts:list
 *   ...
 * =============================================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/commands.php';

$argv = $_SERVER['argv'] ?? [];
array_shift($argv);
$cmd = $argv[0] ?? 'help';
$opts = ask7_cli_parse_opts(array_slice($argv, 1));

try {
    echo ask7_cli_run($cmd, $opts);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
