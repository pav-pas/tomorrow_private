/**
 * Admin-only phrases typed into the key field (then Save).
 * They only show/hide the test/prod switcher — they are NOT account keys.
 */
const CMD_SHOW_TEST = 'ask7::dev:show';
const CMD_HIDE_TEST = 'ask7::dev:hide';

const authKeyEl = document.getElementById('authKey');
const statusEl = document.getElementById('status');
const testPanel = document.getElementById('testPanel');
const modeSelect = document.getElementById('modeSelect');
const balanceWrap = document.getElementById('balanceWrap');
const balanceAmount = document.getElementById('balanceAmount');
const balanceMeta = document.getElementById('balanceMeta');
const historyWrap = document.getElementById('historyWrap');
const hotkeyVal = document.getElementById('hotkeyVal');

function setStatus(text, isErr) {
  statusEl.textContent = text || '';
  statusEl.classList.toggle('err', !!isErr);
}

let statusClearTimer = null;
function setStatusTemp(text, isErr, ms = 4000) {
  if (statusClearTimer) {
    clearTimeout(statusClearTimer);
    statusClearTimer = null;
  }
  setStatus(text, isErr);
  if (text && !isErr) {
    statusClearTimer = setTimeout(() => {
      statusClearTimer = null;
      setStatus('');
    }, ms);
  }
}

/** USD: 2–4 знака, без лишних нулей ($1.20 / $0.0045). */
function formatUsd(n) {
  const v = Number(n);
  if (!Number.isFinite(v)) return '—';
  const fixed = Math.abs(v).toFixed(4);
  const trimmed = fixed.replace(/0+$/, '').replace(/\.$/, '');
  const [intPart, frac = ''] = trimmed.split('.');
  const fracPad = (frac + '00').slice(0, Math.max(2, frac.length));
  const body = fracPad ? `${intPart}.${fracPad}` : intPart;
  return (v < 0 ? '-$' : '$') + body;
}

function renderBalance(d) {
  const bal = Number(d.balance);
  balanceAmount.textContent = formatUsd(bal);
  balanceAmount.classList.toggle('pos', bal > 0);
  balanceAmount.classList.toggle('neg', bal <= 0);
  balanceMeta.textContent = `аккаунт #${d.account_id} · ${d.name || '—'}`;
  balanceWrap.classList.remove('hidden');
}

chrome.storage.sync.get(
  { authKey: '', testMode: false, testUiUnlocked: false },
  (data) => {
    authKeyEl.value = data.authKey || '';
    modeSelect.value = data.testMode ? 'test' : 'api';
    testPanel.classList.toggle('hidden', !data.testUiUnlocked);
  }
);

document.getElementById('save').addEventListener('click', async () => {
  const raw = authKeyEl.value.trim();

  if (raw === CMD_SHOW_TEST) {
    await chrome.storage.sync.set({ testUiUnlocked: true });
    testPanel.classList.remove('hidden');
    authKeyEl.value = '';
    setStatus('Тест-переключатель открыт. Введите рабочий ключ и нажмите «Сохранить».');
    return;
  }

  if (raw === CMD_HIDE_TEST) {
    await chrome.storage.sync.set({ testUiUnlocked: false, testMode: false });
    testPanel.classList.add('hidden');
    modeSelect.value = 'api';
    authKeyEl.value = '';
    setStatus('Тест-переключатель скрыт. Включён боевой режим.');
    return;
  }

  if (!raw) {
    setStatus('Ключ пустой — вставьте key аккаунта из админки', true);
    return;
  }

  await chrome.storage.sync.set({ authKey: raw });
  setStatusTemp('Ключ сохранён в настройках расширения');
});

document.getElementById('toggleKey').addEventListener('click', () => {
  const show = authKeyEl.type === 'password';
  authKeyEl.type = show ? 'text' : 'password';
  document.getElementById('toggleKey').textContent = show ? 'Скрыть' : 'Показать';
});

modeSelect.addEventListener('change', async () => {
  const testMode = modeSelect.value === 'test';
  await chrome.storage.sync.set({ testMode });
  setStatusTemp(
    testMode
      ? 'Режим: тест (ИИ не вызывается, баланс не списывается)'
      : 'Режим: боевой (запросы идут в api.php)'
  );
});

async function ensureAuthKeySaved() {
  const raw = authKeyEl.value.trim();
  if (!raw || raw === CMD_SHOW_TEST || raw === CMD_HIDE_TEST) {
    setStatus('Сначала вставьте key аккаунта и нажмите «Сохранить»', true);
    return false;
  }
  await chrome.storage.sync.set({ authKey: raw });
  return true;
}

document.getElementById('balanceBtn').addEventListener('click', async () => {
  if (!(await ensureAuthKeySaved())) return;
  setStatus('Запрашиваю баланс с сервера…');
  balanceWrap.classList.add('hidden');
  const res = await chrome.runtime.sendMessage({ type: 'ask7.balance' });
  if (!res?.ok) {
    setStatus(res?.error || 'Не удалось получить баланс', true);
    return;
  }
  renderBalance(res.data);
  setStatusTemp('Баланс получен');
});

document.getElementById('historyBtn').addEventListener('click', async () => {
  if (!(await ensureAuthKeySaved())) return;
  setStatus('Загружаю историю запросов…');
  historyWrap.innerHTML = '';
  const res = await chrome.runtime.sendMessage({ type: 'ask7.history' });
  if (!res?.ok) {
    setStatus(res?.error || 'Не удалось загрузить историю', true);
    return;
  }
  const items = res.data?.items || [];
  if (!items.length) {
    historyWrap.innerHTML = '<p class="hint">Записей пока нет</p>';
    setStatusTemp('История пуста — запросов ещё не было');
    return;
  }
  const rows = items
    .map(
      (it) =>
        `<tr><td>${it.id}</td><td>${escapeHtml(it.created_at)}</td><td>$${Number(it.cost_usd).toFixed(6)}</td></tr>`
    )
    .join('');
  historyWrap.innerHTML = `<table><thead><tr><th>ID</th><th>Дата (UTC)</th><th>Стоимость</th></tr></thead><tbody>${rows}</tbody></table>`;
  setStatusTemp(`История загружена: ${items.length} записей`);
});

document.getElementById('hotkeyBtn').addEventListener('click', async () => {
  // У Chrome нет URL «только shortcuts этого расширения».
  // #:~:text=… — Scroll to Text: прокрутка/подсветка блока ask7, если страница это поддерживает.
  const name = chrome.runtime.getManifest().name || 'ask7';
  const url =
    'chrome://extensions/shortcuts#:~:text=' + encodeURIComponent(name);
  try {
    await chrome.tabs.create({ url });
    setStatusTemp(
      `Открыта страница горячих клавиш — найдите блок «${name}» и задайте сочетание`
    );
  } catch {
    setStatus(
      `Не удалось открыть автоматически. Вручную: chrome://extensions/shortcuts → «${name}»`,
      true
    );
  }
});

async function refreshHotkey() {
  try {
    const cmds = await chrome.commands.getAll();
    const cmd = cmds.find((c) => c.name === 'ask7-send');
    hotkeyVal.textContent = cmd?.shortcut || 'не задана';
  } catch {
    hotkeyVal.textContent = 'не задана';
  }
}

function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

refreshHotkey();
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) refreshHotkey();
});
