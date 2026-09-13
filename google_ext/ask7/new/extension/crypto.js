/**
 * ask7 crypto helpers (Web Crypto API).
 * Один пользовательский key → AES-256-GCM.
 * В envelope поле kid = первые 16 hex SHA-256(key) — только lookup на сервере, не второй секрет.
 */

const textEncoder = new TextEncoder();
const textDecoder = new TextDecoder();

function bytesToBase64(bytes) {
  let binary = '';
  const arr = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
  for (let i = 0; i < arr.length; i++) binary += String.fromCharCode(arr[i]);
  return btoa(binary);
}

function base64ToBytes(b64) {
  const binary = atob(b64);
  const out = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) out[i] = binary.charCodeAt(i);
  return out;
}

function bytesToHex(bytes) {
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

export async function digestSha256(secret) {
  return new Uint8Array(await crypto.subtle.digest('SHA-256', textEncoder.encode(secret)));
}

/** First 16 hex chars of SHA-256(secret) — not secret, only a lookup id. */
export async function keyId(secret) {
  const hash = await digestSha256(secret);
  return bytesToHex(hash).slice(0, 16);
}

async function importAesKey(secret) {
  const raw = await digestSha256(secret);
  return crypto.subtle.importKey('raw', raw, { name: 'AES-GCM' }, false, ['encrypt', 'decrypt']);
}

/**
 * Encrypt an object. Outer envelope (visible over TLS inspection):
 * { v: 1, kid, iv, data } — prompt and auth material are only inside data.
 */
export async function encryptPayload(secret, payload) {
  const kid = await keyId(secret);
  const key = await importAesKey(secret);
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const plain = textEncoder.encode(JSON.stringify(payload));
  const cipherBuf = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, key, plain);
  return {
    v: 1,
    kid,
    iv: bytesToBase64(iv),
    data: bytesToBase64(new Uint8Array(cipherBuf)),
  };
}

export async function decryptPayload(secret, envelope) {
  if (!envelope || envelope.v !== 1 || !envelope.iv || !envelope.data) {
    throw new Error('Bad envelope');
  }
  const key = await importAesKey(secret);
  const iv = base64ToBytes(envelope.iv);
  const data = base64ToBytes(envelope.data);
  const plainBuf = await crypto.subtle.decrypt({ name: 'AES-GCM', iv }, key, data);
  return JSON.parse(textDecoder.decode(plainBuf));
}
