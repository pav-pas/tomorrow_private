const authKeyEl = document.getElementById('authKey');
const statusEl = document.getElementById('status');
const toggleBtn = document.getElementById('toggle');

chrome.storage.sync.get({ authKey: '' }, (data) => {
  authKeyEl.value = data.authKey || '';
});

document.getElementById('save').addEventListener('click', async () => {
  const authKey = authKeyEl.value.trim();
  await chrome.storage.sync.set({ authKey });
  statusEl.textContent = 'Saved';
  setTimeout(() => {
    statusEl.textContent = '';
  }, 2000);
});

toggleBtn.addEventListener('click', () => {
  const show = authKeyEl.type === 'password';
  authKeyEl.type = show ? 'text' : 'password';
  toggleBtn.textContent = show ? 'Hide' : 'Show';
});
