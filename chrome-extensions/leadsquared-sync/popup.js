const crmUrlEl = document.getElementById('crmUrl');
const apiKeyEl = document.getElementById('apiKey');
const autoSyncEl = document.getElementById('autoSync');
const intervalEl = document.getElementById('intervalMinutes');
const autoRefreshEl = document.getElementById('autoClickRefresh');
const saveBtn = document.getElementById('saveBtn');
const syncBtn = document.getElementById('syncBtn');
const syncAllBtn = document.getElementById('syncAllBtn');
const stopBtn = document.getElementById('stopBtn');
const statusBox = document.getElementById('statusBox');
const previewBox = document.getElementById('previewBox');
const lastSyncCard = document.getElementById('lastSyncCard');
const lastSyncMessage = document.getElementById('lastSyncMessage');
const lastSyncMeta = document.getElementById('lastSyncMeta');

function showStatus(text, kind = 'info') {
  statusBox.textContent = text;
  statusBox.className = `status ${kind}`;
}

function renderLastSync(lastSync) {
  if (!lastSync || !lastSync.at) {
    lastSyncCard.classList.add('hidden');
    return;
  }

  lastSyncCard.classList.remove('hidden');
  lastSyncMessage.textContent = lastSync.message || 'Sync complete.';
  const when = new Date(lastSync.at).toLocaleString();
  lastSyncMeta.textContent = `${when} · New: ${lastSync.created || 0} · Updated: ${lastSync.updated || 0} · Noted: ${lastSync.existing_noted || 0} · Already synced: ${lastSync.already_synced || 0}`;
}

async function notifyLeadSquaredTabs() {
  const tabs = await chrome.tabs.query({ url: 'https://*.leadsquared.com/*' });
  for (const tab of tabs) {
    if (!tab.id) continue;
    chrome.tabs.sendMessage(tab.id, { type: 'LSQ_CONFIG_UPDATED' }).catch(() => {});
  }
}

async function saveSettings() {
  const crmUrl = crmUrlEl.value.trim().replace(/\/+$/, '');
  const apiKey = apiKeyEl.value.trim();
  const autoSync = autoSyncEl.checked;
  const intervalMinutes = Number(intervalEl.value) || 5;
  const autoClickRefresh = autoRefreshEl.checked;

  await chrome.storage.local.set({
    crmUrl,
    apiKey,
    autoSync,
    intervalMinutes,
    autoClickRefresh
  });

  await notifyLeadSquaredTabs();

  return { crmUrl, apiKey };
}

saveBtn.addEventListener('click', async () => {
  saveBtn.disabled = true;
  showStatus('Testing connection to CRM...', 'info');

  try {
    const { crmUrl, apiKey } = await saveSettings();
    const res = await chrome.runtime.sendMessage({
      type: 'LSQ_PING',
      crmUrl,
      apiKey
    });

    if (res?.success) {
      showStatus(`Connected to ${res.institute || 'CRM'}! Ready to sync.`, 'ok');
    } else {
      showStatus(res?.message || 'Connection failed.', 'err');
    }
  } finally {
    saveBtn.disabled = false;
  }
});

syncBtn.addEventListener('click', async () => {
  syncBtn.disabled = true;
  showStatus('Reading leads from the open LeadSquared tab...', 'info');

  try {
    await saveSettings();
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });

    if (!tab?.id || !tab.url || !/leadsquared\.com/i.test(tab.url)) {
      showStatus('Open any LeadSquared contacts page first, then click Sync.', 'err');
      return;
    }

    const res = await chrome.tabs.sendMessage(tab.id, { type: 'LSQ_TRIGGER_SYNC' });

    if (res?.success) {
      showStatus(res.message || 'Leads synced to CRM.', 'ok');
      const stored = await chrome.storage.local.get(['lastSync']);
      renderLastSync(stored.lastSync);
    } else {
      showStatus(res?.message || 'Sync did not complete.', 'err');
    }
  } catch (err) {
    showStatus('Refresh your LeadSquared tab once and try again.', 'err');
  } finally {
    syncBtn.disabled = false;
  }
});

syncAllBtn.addEventListener('click', async () => {
  syncAllBtn.disabled = true;
  syncBtn.disabled = true;
  showStatus('Syncing all pages from Manage Contacts...', 'info');

  try {
    await saveSettings();
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });

    if (!tab?.id || !tab.url || !/leadsquared\.com/i.test(tab.url)) {
      showStatus('Open any LeadSquared contacts page first, then click Sync All Pages.', 'err');
      return;
    }

    const res = await chrome.tabs.sendMessage(tab.id, { type: 'LSQ_TRIGGER_SYNC_ALL_PAGES' });

    if (res?.success) {
      showStatus(res.message || 'All pages synced to CRM.', 'ok');
      const stored = await chrome.storage.local.get(['lastSync']);
      renderLastSync(stored.lastSync);
    } else {
      showStatus(res?.message || 'Sync did not complete.', 'err');
    }
  } catch (err) {
    showStatus('Refresh your LeadSquared tab once and try again.', 'err');
  } finally {
    syncAllBtn.disabled = false;
    syncBtn.disabled = false;
  }
});

stopBtn.addEventListener('click', async () => {
  try {
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
    if (!tab?.id || !tab.url || !/leadsquared\.com/i.test(tab.url)) {
      showStatus('Open your LeadSquared tab to stop an active sync.', 'info');
      return;
    }

    const res = await chrome.tabs.sendMessage(tab.id, { type: 'LSQ_STOP_SYNC' });
    showStatus(res?.message || 'Sync stopped.', 'info');
  } catch {
    showStatus('Sync stop signal sent.', 'info');
  } finally {
    syncBtn.disabled = false;
    syncAllBtn.disabled = false;
  }
});

(async () => {
  const config = await chrome.runtime.sendMessage({ type: 'LSQ_GET_CONFIG' });
  if (config) {
    crmUrlEl.value = config.crmUrl || '';
    apiKeyEl.value = config.apiKey || '';
    autoSyncEl.checked = config.autoSync !== false;
    intervalEl.value = String(config.intervalMinutes || 5);
    autoRefreshEl.checked = Boolean(config.autoClickRefresh);
    renderLastSync(config.lastSync);
  }

  try {
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
    if (tab?.id && tab.url && /leadsquared\.com/i.test(tab.url)) {
      const preview = await chrome.tabs.sendMessage(tab.id, { type: 'LSQ_PREVIEW_COUNT' });
      if (preview && preview.count > 0) {
        const sampleText = (preview.samples || [])
          .map((s) => `${s.name} (${s.phone})`)
          .join(', ');
        const viewLabel = preview.view ? `[${preview.view}] ` : '';
        previewBox.textContent = `${viewLabel}Detected ${preview.count} leads: ${sampleText}`;
        previewBox.className = 'status info';
      }
    }
  } catch {
    // tab may not have loaded content script yet
  }
})();
