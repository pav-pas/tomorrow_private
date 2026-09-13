# Обфусцированная сборка ask7

Папка для Load unpacked / zip в Chrome Web Store.

Исходники для правок: `../extension/`
Пересборка: `npm run build:obf` (не с UNC — Windows npm ломается).

`options.js` — отдельный файл (MV3 CSP запрещает inline).

Обфускация не защищает по-настоящему — секреты на сервере.
