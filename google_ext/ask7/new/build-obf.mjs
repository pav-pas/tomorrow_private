/**
 * Сборка обфусцированного расширения → extension-obf/
 * Запуск: npm install && npm run build:obf
 *
 * Это НЕ настоящая защита: код всё равно можно разобрать.
 * Исходники для разработки — папка extension/.
 */
import * as esbuild from 'esbuild';
import JavaScriptObfuscator from 'javascript-obfuscator';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SRC = path.join(__dirname, 'extension');
const OUT = path.join(__dirname, 'extension-obf');

const obfuscateOpts = {
  compact: true,
  controlFlowFlattening: true,
  controlFlowFlatteningThreshold: 0.6,
  deadCodeInjection: false,
  debugProtection: false,
  disableConsoleOutput: false,
  identifierNamesGenerator: 'hexadecimal',
  renameGlobals: false,
  selfDefending: false,
  stringArray: true,
  stringArrayEncoding: ['base64'],
  stringArrayThreshold: 0.75,
  transformObjectKeys: true,
  unicodeEscapeSequence: false,
  // chrome.* и import.meta нельзя ломать
  reservedNames: ['^chrome$', '^browser$'],
};

function obf(code, filename) {
  return JavaScriptObfuscator.obfuscate(code, {
    ...obfuscateOpts,
    inputFileName: filename,
  }).getObfuscatedCode();
}

function rmrf(dir) {
  fs.rmSync(dir, { recursive: true, force: true });
}

function mkdirp(dir) {
  fs.mkdirSync(dir, { recursive: true });
}

function copyFile(from, to) {
  mkdirp(path.dirname(to));
  fs.copyFileSync(from, to);
}

async function main() {
  rmrf(OUT);
  mkdirp(OUT);
  mkdirp(path.join(OUT, 'icons'));

  // 1) Bundle background (crypto + background) as IIFE — один файл, без type:module
  const bgBundle = await esbuild.build({
    entryPoints: [path.join(SRC, 'background.js')],
    bundle: true,
    write: false,
    format: 'iife',
    platform: 'browser',
    target: ['chrome110'],
    legalComments: 'none',
  });
  const bgCode = bgBundle.outputFiles[0].text;
  fs.writeFileSync(path.join(OUT, 'background.js'), obf(bgCode, 'background.js'));

  // 2) content.js
  const contentSrc = fs.readFileSync(path.join(SRC, 'content.js'), 'utf8');
  fs.writeFileSync(path.join(OUT, 'content.js'), obf(contentSrc, 'content.js'));

  // 3) options: отдельный JS — MV3 CSP запрещает inline <script> (script-src 'self')
  let optionsHtml = fs.readFileSync(path.join(SRC, 'options.html'), 'utf8');
  const optionsJs = fs.readFileSync(path.join(SRC, 'options.js'), 'utf8');
  optionsHtml = optionsHtml.replace(/\s*type="module"/g, '');
  fs.writeFileSync(path.join(OUT, 'options.html'), optionsHtml);
  fs.writeFileSync(path.join(OUT, 'options.js'), obf(optionsJs, 'options.js'));

  // 4) manifest без type:module
  const manifest = JSON.parse(fs.readFileSync(path.join(SRC, 'manifest.json'), 'utf8'));
  manifest.name = 'ask7';
  manifest.version = manifest.version || '1.1.3';
  if (manifest.background) {
    delete manifest.background.type;
    manifest.background.service_worker = 'background.js';
  }
  fs.writeFileSync(path.join(OUT, 'manifest.json'), JSON.stringify(manifest, null, 2));

  // 5) icons
  for (const name of ['icon16.png', 'icon48.png', 'icon128.png']) {
    const from = path.join(SRC, 'icons', name);
    if (fs.existsSync(from)) {
      copyFile(from, path.join(OUT, 'icons', name));
    }
  }

  // 6) zip для загрузки в Store (если есть PowerShell/zip — опционально через esbuild нет)
  // Простой tar не нужен — Chrome принимает папку; для Store нужен zip.
  // Создадим zip через встроенный подход только если доступен `zip` — иначе README.

  const files = fs.readdirSync(OUT, { recursive: true });
  console.log('Built obfuscated extension → extension-obf/');
  console.log('Files:', files);
  console.log('Load unpacked: google_ext/extension-obf');
  console.log('Note: obfuscation is NOT strong protection.');
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
