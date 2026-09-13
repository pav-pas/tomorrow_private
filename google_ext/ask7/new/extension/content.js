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
    if (!captured) {
      showToast('Выделите текст в поле ввода (input / textarea)', true);
      return;
    }

    const prompt = captured.text.trim();
    if (!prompt) {
      showToast('Выделение пустое — укажите текст запроса', true);
      return;
    }

    showToast('ask7…', false, true);

    let response;
    try {
      response = await chrome.runtime.sendMessage({
        type: 'ask7.request',
        prompt,
      });
    } catch (e) {
      hideToast();
      showToast(
        'Сбой расширения: ' + (e.message || String(e)) + '. Перезагрузите ask7 на chrome://extensions',
        true
      );
      return;
    }

    hideToast();

    if (!response) {
      showToast('Нет ответа от фона расширения — перезагрузите ask7', true);
      return;
    }

    if (!response.ok) {
      const msg = response.error || 'Ошибка запроса';
      if (response.code === 'insufficient_balance' || /не\s*хватает|недостаточно.*баланс/i.test(msg)) {
        showToast(msg, true, false, {
          durationMs: 10000,
          action: { label: 'Пополнить', url: 'https://t.me/pavpas' },
        });
      } else {
        showToast(msg, true);
      }
      return;
    }

    const ok = replaceSelection(captured, response.reply);
    if (!ok) {
      showToast('Не удалось подставить ответ в это поле', true);
      return;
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

    return null;
  }

  function isTextField(el) {
    if (el.tagName === 'TEXTAREA') return true;
    if (el.tagName === 'INPUT') {
      const type = (el.type || 'text').toLowerCase();
      return ['text', 'search', 'url', 'tel', 'password', 'email', 'number'].includes(type);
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

  /**
   * @param {string} message
   * @param {boolean} [isError]
   * @param {boolean} [sticky]
   * @param {{ durationMs?: number, action?: { label: string, url: string } }} [opts]
   */
  function showToast(message, isError, sticky, opts) {
    hideToast();
    const action = opts && opts.action;
    toastEl = document.createElement('div');
    Object.assign(toastEl.style, {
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
      background: isError ? '#b42318' : '#1a1a1a',
      boxShadow: '0 4px 16px rgba(0,0,0,.25)',
      pointerEvents: action ? 'auto' : 'none',
      whiteSpace: 'pre-wrap',
      display: 'flex',
      flexDirection: 'column',
      gap: '10px',
    });

    const textEl = document.createElement('div');
    textEl.textContent = message;
    toastEl.appendChild(textEl);

    if (action && action.label && action.url) {
      const btn = document.createElement('a');
      btn.textContent = action.label;
      btn.href = action.url;
      btn.target = '_blank';
      btn.rel = 'noopener noreferrer';
      Object.assign(btn.style, {
        alignSelf: 'flex-start',
        display: 'inline-block',
        padding: '6px 12px',
        borderRadius: '6px',
        background: '#fff',
        color: isError ? '#b42318' : '#1a1a1a',
        fontWeight: '700',
        fontSize: '12px',
        textDecoration: 'none',
        cursor: 'pointer',
      });
      toastEl.appendChild(btn);
    }

    document.documentElement.appendChild(toastEl);
    if (!sticky) {
      const ms =
        typeof opts?.durationMs === 'number'
          ? opts.durationMs
          : isError
            ? 6500
            : 2500;
      toastTimer = setTimeout(hideToast, ms);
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
