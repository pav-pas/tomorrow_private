# ask7

Private Chrome extension + PHP backend: select text in an input/textarea/contenteditable → hotkey → encrypted POST to your domain → OpenAI → reply replaces the selection.

## Layout

```
google_ext/
  extension/     ← load this folder as unpacked extension
  backend/       ← deploy to https://ask7.lab7.kz/ document root
  README.md
```

Optional icons: `python3 extension/icons/gen_icons.py` then add `icons/icon{16,48,128}.png` back into `manifest.json` if you want a custom toolbar icon. Without them Chrome shows the default puzzle piece (fine for local use).

## Extension (local / developer mode)

1. Open `chrome://extensions`
2. Enable **Developer mode**
3. **Load unpacked** → choose `google_ext/extension`
4. Open extension **Options**, paste your auth key, Save
5. Hotkey: `chrome://extensions/shortcuts` → «Send selected text to ask7»
   - Default suggestion: `Ctrl+Shift+.` / `⌘+Shift+.`

Hardcoded API URL: `https://lab7.kz/ask7.php` (`API_URL` in `extension/background.js`).

## Backend (server)

Сейчас расширение бьёт в `https://lab7.kz/ask7.php`.

### Заглушка (тест «ответ в поле»)

1. Залить `backend/ask7.php` на сервер как `/ask7.php`.
2. `config.php` для заглушки не обязателен (расширение временно шлёт `key` в JSON).
3. В Options расширения вписать любой непустой ключ → Save → Reload extension.
4. Выделить текст в textarea → hotkey → в поле должно появиться что-то вроде:
   `Все ок` / `Ваш ключ: …` / `Ваш промпт: …`.

### Боевой (`index.php`)

1. `cp config.example.php config.php` — `openai_api_key` + `auth_keys`.
2. Убрать в `background.js` строку `envelope.key = secret`.
3. Заменить stub на боевой скрипт (или сменить `API_URL`).
4. PHP: `openssl` + `curl`, HTTPS.

Generate a user key:

```bash
openssl rand -hex 32
```

## Protocol

Request / response body (outer JSON, visible if TLS is inspected):

```json
{ "v": 1, "kid": "<16 hex>", "iv": "<b64>", "data": "<b64 AES-GCM>" }
```

- `kid` = first 16 hex chars of `SHA-256(secret)` (lookup only, not a secret)
- AES-256-GCM key = raw `SHA-256(secret)`
- Request plaintext: `{ "prompt": "..." }`
- Response plaintext: `{ "reply": "..." }`

Empty / whitespace-only selection is ignored (no request).

## Notes

- Works best in normal `<input>`, `<textarea>`, and many `contenteditable` fields. Google Docs / complex editors may not replace selection.
- Changing the PHP implementation later does not require an extension update as long as the origin and envelope format stay the same.
- Clicking the toolbar icon opens Options.
