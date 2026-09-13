import { encryptPayload, decryptPayload } from './crypto.js';

/** Base path on server; endpoints are fixed. */
const API_BASE = 'https://lab7.kz/ask7';
const URL_API = `${API_BASE}/api.php`;
const URL_TEST = `${API_BASE}/test.php`;

chrome.action.onClicked.addListener(() => {
  chrome.runtime.openOptionsPage();
});

chrome.runtime.onInstalled.addListener((details) => {
  if (details.reason === 'install') {
    chrome.runtime.openOptionsPage();
  }
});

chrome.commands.onCommand.addListener(async (command) => {
  if (command !== 'ask7-send') return;

  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  if (!tab?.id) return;

  const tabId = tab.id;

  try {
    await chrome.tabs.sendMessage(tabId, { type: 'ask7.ping' });
  } catch {
    // Content script нет (chrome://, Web Store, ещё не загружен)
    await showTabToast(
      tabId,
      'ask7 недоступен на этой странице (откройте обычный http/https сайт и поле ввода)',
      true
    );
    return;
  }

  try {
    await chrome.tabs.sendMessage(tabId, { type: 'ask7.run' });
  } catch (e) {
    await showTabToast(tabId, 'Не удалось запустить ask7: ' + (e.message || String(e)), true);
  }
});

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (msg?.type === 'ask7.request') {
    handleAsk(msg.prompt)
      .then((reply) => sendResponse({ ok: true, reply }))
      .catch((err) =>
        sendResponse({ ok: false, error: humanError(err), code: err?.code || null })
      );
    return true;
  }
  if (msg?.type === 'ask7.balance') {
    apiCall({ op: 'balance' }, URL_API)
      .then((data) => sendResponse({ ok: true, data }))
      .catch((err) =>
        sendResponse({ ok: false, error: humanError(err), code: err?.code || null })
      );
    return true;
  }
  if (msg?.type === 'ask7.history') {
    apiCall({ op: 'history' }, URL_API)
      .then((data) => sendResponse({ ok: true, data }))
      .catch((err) =>
        sendResponse({ ok: false, error: humanError(err), code: err?.code || null })
      );
    return true;
  }
  return false;
});

async function handleAsk(prompt) {
  const { testMode } = await chrome.storage.sync.get({ testMode: false });
  const url = testMode ? URL_TEST : URL_API;
  const data = await apiCall({ op: 'ask', prompt }, url);
  if (typeof data.reply !== 'string' || data.reply === '') {
    throw new Error('Пустой ответ от сервера');
  }
  return data.reply;
}

async function apiCall(payload, url) {
  const { authKey } = await chrome.storage.sync.get({ authKey: '' });
  const secret = (authKey || '').trim();
  if (!secret) {
    throw new Error('Нет ключа — вставьте key в Options ask7 и нажмите «Сохранить»');
  }

  const envelope = await encryptPayload(secret, payload);

  let res;
  try {
    res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(envelope),
    });
  } catch (e) {
    throw new Error(networkErrorMessage(e, url));
  }

  const raw = await res.text();
  let json;
  try {
    json = JSON.parse(raw);
  } catch {
    if (!raw.trim()) {
      throw new Error(`Сервер не ответил (HTTP ${res.status}). Проверьте ${url}`);
    }
    throw new Error(
      `Ответ сервера не JSON (HTTP ${res.status}). Возможно, страница ошибки хостинга.`
    );
  }

  if (!res.ok) {
    const err = json.error || `HTTP ${res.status}`;
    if (res.status === 402) {
      const e = new Error('Не хватает средств на балансе');
      e.code = 'insufficient_balance';
      throw e;
    }
    if (res.status === 403) throw new Error('Доступ запрещён (ключ / аккаунт): ' + err);
    if (res.status === 502) throw new Error('Ошибка AI на сервере: ' + err);
    if (res.status >= 500) throw new Error('Ошибка сервера: ' + err);
    throw new Error(String(err));
  }

  try {
    return await decryptPayload(secret, json);
  } catch {
    throw new Error('Не удалось расшифровать ответ — проверьте ключ в Options');
  }
}

function networkErrorMessage(e, url) {
  const msg = (e && e.message) || String(e);
  if (
    e?.name === 'TypeError' ||
    /Failed to fetch|NetworkError|net::|ERR_/i.test(msg)
  ) {
    return 'Нет соединения с сервером ask7. Проверьте интернет и доступность ' + url;
  }
  return 'Ошибка сети: ' + msg;
}

function humanError(err) {
  if (!err) return 'Неизвестная ошибка';
  if (typeof err === 'string') return err;
  return err.message || String(err);
}

/** Toast на вкладке, если content script недоступен. */
async function showTabToast(tabId, message, isError) {
  try {
    await chrome.scripting.executeScript({
      target: { tabId },
      func: (msg, err) => {
        const el = document.createElement('div');
        el.textContent = msg;
        Object.assign(el.style, {
          position: 'fixed',
          zIndex: '2147483647',
          right: '16px',
          bottom: '16px',
          maxWidth: '420px',
          padding: '10px 14px',
          borderRadius: '8px',
          fontFamily: 'system-ui, sans-serif',
          fontSize: '13px',
          lineHeight: '1.35',
          color: '#fff',
          background: err ? '#b42318' : '#1a1a1a',
          boxShadow: '0 4px 16px rgba(0,0,0,.25)',
        });
        document.documentElement.appendChild(el);
        setTimeout(() => el.remove(), err ? 6000 : 3000);
      },
      args: [message, !!isError],
    });
  } catch {
    // chrome:// и подобные — ничего не показать
  }
}
