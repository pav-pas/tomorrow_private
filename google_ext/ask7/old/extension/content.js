(() => {
  if (window.__ask7ContentLoaded) return;
  window.__ask7ContentLoaded = true;

  chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
    if (msg?.type === 'ask7.ping') {
      sendResponse({ ok: true });
      return false;
    }
    if (msg?.type === 'ask7.run') {
      runAsk7().catch((err) => showToast(err.message || String(err), true));
      sendResponse({ ok: true });
      return false;
    }
    return false;
  });

  async function runAsk7() {
    const captured = captureSelection();
    if (!captured) return;

    const prompt = captured.text.trim();
    if (!prompt) return;

    showToast('ask7…', false, true);

    const response = await chrome.runtime.sendMessage({
      type: 'ask7.request',
      prompt,
    });

    hideToast();

    if (!response?.ok) {
      showToast(response?.error || 'Request failed', true);
      return;
    }

    const ok = replaceSelection(captured, response.reply);
    if (!ok) {
      showToast('Could not replace selection in this field', true);
    }
  }

  function captureSelection() {
    const el = document.activeElement;

    if (el && isTextField(el)) {
      const start = el.selectionStart;
      const end = el.selectionEnd;
      if (typeof start !== 'number' || typeof end !== 'number' || start === end) {
        return null;
      }
      const text = el.value.slice(start, end);
      if (!text.trim()) return null;
      return { kind: 'field', el, start, end, text };
    }

    if (el && el.isContentEditable) {
      const sel = window.getSelection();
      if (!sel || sel.rangeCount === 0 || sel.isCollapsed) return null;
      const text = sel.toString();
      if (!text.trim()) return null;
      const range = sel.getRangeAt(0).cloneRange();
      return { kind: 'editable', el, range, text };
    }

    const sel = window.getSelection();
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) return null;
    const text = sel.toString();
    if (!text.trim()) return null;
    // Readonly page text — cannot replace meaningfully
    return null;
  }

  function isTextField(el) {
    if (el.tagName === 'TEXTAREA') return true;
    if (el.tagName === 'INPUT') {
      const type = (el.type || 'text').toLowerCase();
      return [
        'text',
        'search',
        'url',
        'tel',
        'password',
        'email',
        'number',
      ].includes(type);
    }
    return false;
  }

  function replaceSelection(captured, reply) {
    if (captured.kind === 'field') {
      const { el, start, end } = captured;
      const value = el.value;
      el.value = value.slice(0, start) + reply + value.slice(end);
      const pos = start + reply.length;
      el.focus();
      try {
        el.setSelectionRange(pos, pos);
      } catch (_) {
        /* ignore */
      }
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      return true;
    }

    if (captured.kind === 'editable') {
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(captured.range);
      // execCommand still works for contenteditable replacement in Chromium
      const ok = document.execCommand('insertText', false, reply);
      if (!ok) {
        captured.range.deleteContents();
        captured.range.insertNode(document.createTextNode(reply));
      }
      return true;
    }

    return false;
  }

  let toastEl = null;
  let toastTimer = null;

  function showToast(message, isError, sticky) {
    hideToast();
    toastEl = document.createElement('div');
    toastEl.textContent = message;
    Object.assign(toastEl.style, {
      position: 'fixed',
      zIndex: '2147483647',
      right: '16px',
      bottom: '16px',
      maxWidth: '360px',
      padding: '10px 14px',
      borderRadius: '8px',
      fontFamily: 'system-ui, sans-serif',
      fontSize: '13px',
      lineHeight: '1.35',
      color: '#fff',
      background: isError ? '#b42318' : '#1a1a1a',
      boxShadow: '0 4px 16px rgba(0,0,0,.25)',
      pointerEvents: 'none',
    });
    document.documentElement.appendChild(toastEl);
    if (!sticky) {
      toastTimer = setTimeout(hideToast, isError ? 5000 : 2500);
    }
  }

  function hideToast() {
    if (toastTimer) {
      clearTimeout(toastTimer);
      toastTimer = null;
    }
    if (toastEl) {
      toastEl.remove();
      toastEl = null;
    }
  }
})();
