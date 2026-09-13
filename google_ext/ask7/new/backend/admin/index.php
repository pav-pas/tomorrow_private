<?php
/**
 * =============================================================================
 * admin/ — веб-админка ask7 (shared-friendly)
 * =============================================================================
 * URL: https://lab7.kz/ask7/admin/
 * Логин/пароль: config.php → admin.login / admin.password
 *
 * Команды выполняются напрямую через lib/commands.php (без proc_open / shell).
 * =============================================================================
 */

declare(strict_types=1);

session_start();

require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/commands.php';

$ASK7_ADMIN_COMMANDS = ask7_cli_allowed_commands();
$commandMeta = ask7_cli_command_meta();

$cfg = ask7_config();
$adminLogin = (string)($cfg['admin']['login'] ?? '');
$adminPass = (string)($cfg['admin']['password'] ?? '');
if ($adminLogin === '' || $adminPass === '') {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "admin.login / admin.password not set in config.php\n";
    exit;
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

$error = '';
$output = '';
$selectedCmd = 'accounts:list';
$params = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'login') {
        $login = (string)($_POST['login'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        if (hash_equals($adminLogin, $login) && hash_equals($adminPass, $pass)) {
            $_SESSION['ask7_admin'] = true;
            header('Location: index.php');
            exit;
        }
        $error = 'Неверный логин или пароль';
    }

    if ($action === 'run' && !empty($_SESSION['ask7_admin'])) {
        $selectedCmd = (string)($_POST['command'] ?? '');
        $params = (string)($_POST['params'] ?? '');
        try {
            if (!in_array($selectedCmd, $ASK7_ADMIN_COMMANDS, true)) {
                throw new InvalidArgumentException('Команда не разрешена');
            }
            $meta = $commandMeta[$selectedCmd];
            if (!$meta['needs_params']) {
                $params = '';
            }
            $opts = ask7_cli_parse_params_line($params);
            $opts = ask7_cli_validate_opts($selectedCmd, $opts);
            $output = ask7_cli_run($selectedCmd, $opts);
        } catch (Throwable $e) {
            // Ошибка параметров / валидации — команду не выполняем
            $error = $e->getMessage();
            $output = '';
        }
    }
}

$loggedIn = !empty($_SESSION['ask7_admin']);

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$jsMeta = [];
foreach ($commandMeta as $name => $m) {
    $jsMeta[$name] = [
        'title' => $m['title'],
        'needs_params' => $m['needs_params'],
        'params' => $m['params'],
    ];
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>ask7 admin</title>
  <style>
    :root {
      --bg: #10131a; --card: #1a1f29; --text: #e8eaed; --muted: #9aa0a6;
      --accent: #3d8bfd; --border: #2c3340; --err: #f07178; --help: #151b26;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0; min-height: 100vh; font-family: "Segoe UI", system-ui, sans-serif;
      background: radial-gradient(900px 400px at 0% 0%, #1a2740, transparent), var(--bg);
      color: var(--text);
    }
    main { max-width: 720px; margin: 40px auto; padding: 0 16px 48px; }
    h1 { margin: 0 0 6px; font-size: 24px; letter-spacing: -0.02em; }
    .sub { color: var(--muted); font-size: 13px; margin: 0 0 20px; }
    .card {
      background: var(--card); border: 1px solid var(--border);
      border-radius: 12px; padding: 18px; margin-bottom: 14px;
    }
    label { display: block; font-size: 12px; font-weight: 600; margin: 0 0 6px; color: var(--muted); }
    input, select, textarea {
      width: 100%; padding: 10px 12px; border-radius: 8px;
      border: 1px solid var(--border); background: #12161e; color: var(--text);
      font-size: 14px; font-family: ui-monospace, Consolas, monospace;
    }
    textarea.out {
      min-height: 280px; resize: vertical; white-space: pre; line-height: 1.4;
    }
    .row { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; align-items: center; }
    button {
      appearance: none; border: 0; border-radius: 8px; padding: 10px 16px;
      font-weight: 600; font-size: 13px; cursor: pointer;
      background: var(--accent); color: #fff;
    }
    button.secondary { background: transparent; color: var(--muted); border: 1px solid var(--border); }
    .err { color: var(--err); font-size: 13px; margin: 8px 0 0; }
    .field { margin-bottom: 12px; }
    .help-box {
      margin-top: 12px;
      padding: 14px 16px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--help);
      font-size: 14px;
      line-height: 1.5;
      color: var(--text);
    }
    .help-box .cmd-title { margin: 0 0 10px; }
    .help-box .params-title {
      margin: 12px 0 6px; font-size: 12px; font-weight: 700;
      color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em;
    }
    .help-box ul { margin: 0; padding-left: 18px; }
    .help-box li { margin: 4px 0; }
    .help-box code {
      font-family: ui-monospace, Consolas, monospace;
      background: #0e1218; padding: 1px 6px; border-radius: 4px;
    }
    .hidden { display: none !important; }
  </style>
</head>
<body>
<main>
  <h1>ask7 admin</h1>
  <p class="sub">Те же команды, что у CLI, выполняются в PHP напрямую (без shell). Можно закрыть каталог через auth_basic.</p>

<?php if (!$loggedIn): ?>
  <div class="card">
    <form method="post" autocomplete="off">
      <input type="hidden" name="action" value="login" />
      <div class="field">
        <label for="login">Логин</label>
        <input id="login" name="login" type="text" required />
      </div>
      <div class="field">
        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" required />
      </div>
      <?php if ($error !== ''): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
      <div class="row"><button type="submit">Войти</button></div>
    </form>
  </div>
<?php else: ?>
  <div class="card">
    <form method="post" id="runForm">
      <input type="hidden" name="action" value="run" />
      <div class="field">
        <label for="command">Команда</label>
        <select id="command" name="command">
          <?php foreach ($ASK7_ADMIN_COMMANDS as $c): ?>
            <option value="<?= h($c) ?>" <?= $selectedCmd === $c ? 'selected' : '' ?>><?= h($c) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="help-box" id="helpBox"></div>
      </div>
      <div class="field" id="paramsField">
        <label for="params">Параметры</label>
        <input id="params" name="params" type="text" value="<?= h($params) ?>"
               placeholder="параметры" autocomplete="off" spellcheck="false" />
      </div>
      <?php if ($error !== ''): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
      <div class="row">
        <button type="submit">Выполнить</button>
        <button class="secondary" type="button" onclick="location.href='?logout=1'">Выйти</button>
      </div>
    </form>
  </div>

  <div class="card">
    <label>Вывод</label>
    <textarea class="out" readonly placeholder="результат команды"><?= h($output) ?></textarea>
  </div>
<?php endif; ?>
</main>
<?php if ($loggedIn): ?>
<script>
const meta = <?= json_encode($jsMeta, JSON_UNESCAPED_UNICODE) ?>;
const sel = document.getElementById('command');
const helpBox = document.getElementById('helpBox');
const paramsField = document.getElementById('paramsField');
const paramsInput = document.getElementById('params');

function renderHelp() {
  const m = meta[sel.value];
  if (!m) {
    helpBox.innerHTML = '';
    paramsField.classList.add('hidden');
    return;
  }
  let html = '<p class="cmd-title">' + escapeHtml(m.title) + '</p>';
  if (m.needs_params) {
    html += '<div class="params-title">Параметры</div><ul>';
    for (const [key, desc] of Object.entries(m.params)) {
      html += '<li><code>--' + escapeHtml(key) + '=…</code> — ' + escapeHtml(desc) + '</li>';
    }
    html += '</ul>';
    paramsField.classList.remove('hidden');
  } else {
    paramsField.classList.add('hidden');
    paramsInput.value = '';
  }
  helpBox.innerHTML = html;
}

function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

sel.addEventListener('change', renderHelp);
renderHelp();
</script>
<?php endif; ?>
</body>
</html>
