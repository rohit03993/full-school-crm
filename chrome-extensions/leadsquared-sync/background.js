const DEFAULT_CONFIG = {
  crmUrl: '',
  apiKey: '',
  autoSync: true,
  intervalMinutes: 5,
  autoClickRefresh: false,
  lastSync: null
};

async function getConfig() {
  const stored = await chrome.storage.local.get(Object.keys(DEFAULT_CONFIG));
  return { ...DEFAULT_CONFIG, ...stored };
}

function normalizeBaseUrl(rawUrl) {
  return String(rawUrl || '').trim().replace(/\/+$/, '');
}

async function pingCrm(crmUrl, apiKey) {
  const baseUrl = normalizeBaseUrl(crmUrl);
  if (!baseUrl || !apiKey) {
    return { success: false, message: 'Enter both CRM URL and Sync API Key first.' };
  }

  try {
    const response = await fetch(`${baseUrl}/api/v1/leadsquared/ping`, {
      method: 'GET',
      headers: {
        'Accept': 'application/json',
        'X-Api-Key': apiKey.trim()
      }
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.success) {
      return {
        success: false,
        message: data.message || `Connection failed (HTTP ${response.status}).`
      };
    }

    return {
      success: true,
      institute: data.institute || 'CRM',
      message: data.message || 'Connected to CRM.'
    };
  } catch (err) {
    return {
      success: false,
      message: `Could not reach CRM (${err?.message || 'network error'}). Check the URL.`
    };
  }
}

async function syncLeadsToCrm(payload) {
  const config = await getConfig();
  const baseUrl = normalizeBaseUrl(config.crmUrl);
  const apiKey = String(config.apiKey || '').trim();

  if (!baseUrl || !apiKey) {
    return {
      success: false,
      needsConfig: true,
      message: 'Set CRM URL & API Key in the extension popup first.'
    };
  }

  const leads = Array.isArray(payload?.leads) ? payload.leads : [];
  if (leads.length === 0) {
    return {
      success: false,
      message: 'No leads with valid phone numbers found on this LeadSquared page.'
    };
  }

  try {
    const response = await fetch(`${baseUrl}/api/v1/leadsquared/sync`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Api-Key': apiKey
      },
      body: JSON.stringify({
        leads,
        source_url: payload.sourceUrl || null,
        synced_by: payload.syncedBy || 'Chrome Extension'
      })
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok || !data.success) {
      return {
        success: false,
        message: data.message || `Sync failed (HTTP ${response.status}).`
      };
    }

    const summary = data.summary || {};
    const lastSync = {
      at: new Date().toISOString(),
      message: data.message || 'Sync complete.',
      received: summary.received || leads.length,
      created: summary.created || 0,
      updated: summary.updated || 0,
      existing_noted: (summary.existing_noted || 0) + (summary.enrolled_noted || 0),
      already_synced: summary.already_synced || 0,
      invalid: summary.invalid || 0
    };

    await chrome.storage.local.set({ lastSync });

    const badgeCount = lastSync.created + lastSync.updated + lastSync.existing_noted;
    if (badgeCount > 0) {
      chrome.action.setBadgeText({ text: `+${badgeCount}` });
      chrome.action.setBadgeBackgroundColor({ color: '#16a34a' });
    } else {
      chrome.action.setBadgeText({ text: 'OK' });
      chrome.action.setBadgeBackgroundColor({ color: '#2563eb' });
    }

    return {
      success: true,
      message: lastSync.message,
      summary: lastSync
    };
  } catch (err) {
    return {
      success: false,
      message: `Network error talking to CRM: ${err?.message || 'unknown error'}`
    };
  }
}

chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
  if (!message || typeof message !== 'object') {
    return false;
  }

  if (message.type === 'LSQ_PING') {
    pingCrm(message.crmUrl, message.apiKey).then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_SYNC_LEADS') {
    syncLeadsToCrm(message.payload).then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_GET_CONFIG') {
    getConfig().then(sendResponse);
    return true;
  }

  return false;
});
