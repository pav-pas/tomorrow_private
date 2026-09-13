import { encryptPayload, decryptPayload } from './crypto.js';

/** Full backend URL. */
const API_URL = 'https://lab7.kz/ask7.php';

chrome.action.onClicked.addListener(() => {
  chrome.runtime.openOptionsPage();
});

chrome.commands.onCommand.addListener(async (command) => {
  if (command !== 'ask7-send') return;

  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  if (!tab?.id) return;

  try {
    await chrome.tabs.sendMessage(tab.id, { type: 'ask7.ping' });
  } catch {
    // Content script may be missing (chrome://, Web Store, etc.)
    return;
  }

  chrome.tabs.sendMessage(tab.id, { type: 'ask7.run' });
});

chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  if (msg?.type !== 'ask7.request') return false;

  handleRequest(msg.prompt)
    .then((reply) => sendResponse({ ok: true, reply }))
    .catch((err) => sendResponse({ ok: false, error: err.message || String(err) }));

  return true; // async
});

async function handleRequest(prompt) {
  const { authKey } = await chrome.storage.sync.get({ authKey: '' });
  const secret = (authKey || '').trim();
  if (!secret) {
    throw new Error('Set auth key in ask7 options');
  }

  const envelope = await encryptPayload(secret, { prompt });
  // TEMP STUB: ask7.php decrypts without server whitelist. Remove before real backend.
  // On a monitored network this makes the auth key visible in the JSON body.
  envelope.key = secret;

  const res = await fetch(API_URL, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify(envelope),
  });

  const raw = await res.text();
  let json;
  try {
    json = JSON.parse(raw);
  } catch {
    throw new Error(`Server returned non-JSON (${res.status})`);
  }

  if (!res.ok) {
    throw new Error(json.error || `HTTP ${res.status}`);
  }

  const decrypted = await decryptPayload(secret, json);
  if (typeof decrypted.reply !== 'string') {
    throw new Error('Empty reply from server');
  }
  return decrypted.reply;
}
