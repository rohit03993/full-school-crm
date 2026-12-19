const DEFAULT_CONFIG = {
  crmUrl: '',
  apiKey: '',
  autoSync: true,
  intervalMinutes: 5,
  autoClickRefresh: false,
  lastSync: null
};

const DEFAULT_JOB = {
  active: false,
  tabId: null,
  page: 0,
  totalSynced: 0,
  created: 0,
  updated: 0,
  existingNoted: 0,
  enrolledNoted: 0,
  alreadySynced: 0,
  invalid: 0,
  message: '',
  startedAt: null,
  updatedAt: null
};

const HEARTBEAT_ALARM = 'lsq_sync_heartbeat';

// Serialize all sync POSTs strictly one at a time across every tab/frame so two requests
// can NEVER race on the server and create duplicate leads.
let syncQueue = Promise.resolve();
let lastSyncedHash = '';
let lastSyncedAt = 0;
let lastSyncedResponse = null;

async function getConfig() {
  const stored = await chrome.storage.local.get(Object.keys(DEFAULT_CONFIG));
  return { ...DEFAULT_CONFIG, ...stored };
}

async function getJobState() {
  const stored = await chrome.storage.local.get(['syncJob']);
  return { ...DEFAULT_JOB, ...(stored.syncJob || {}) };
}

async function setJobState(patch) {
  const current = await getJobState();
  const next = {
    ...current,
    ...patch,
    updatedAt: new Date().toISOString()
  };
  await chrome.storage.local.set({ syncJob: next });
  return next;
}

function ensureHeartbeatAlarm() {
  try {
    chrome.alarms.create(HEARTBEAT_ALARM, { periodInMinutes: 1 });
  } catch {
    // ignore if alarms unavailable
  }
}

chrome.runtime.onInstalled.addListener(() => {
  ensureHeartbeatAlarm();
});

chrome.runtime.onStartup.addListener(() => {
  ensureHeartbeatAlarm();
});

ensureHeartbeatAlarm();

// Wake up open/minimized LeadSquared tabs every minute so Sync All Pages & Auto-Sync
// keep running smoothly even when Chrome is minimized or on another tab!
chrome.alarms.onAlarm.addListener(async (alarm) => {
  if (alarm?.name !== HEARTBEAT_ALARM) return;

  try {
    const [config, job] = await Promise.all([getConfig(), getJobState()]);
    if (!config.crmUrl || !config.apiKey) return;

    const tabs = await chrome.tabs.query({ url: 'https://*.leadsquared.com/*' });
    for (const tab of tabs) {
      if (!tab.id) continue;
      chrome.tabs.sendMessage(tab.id, {
        type: 'LSQ_ALARM_WAKEUP',
        jobActive: Boolean(job.active),
        targetTabId: job.tabId,
        currentTabId: tab.id
      }).catch(() => {});
    }
  } catch {
    // ignore wakeup errors
  }
});

function normalizeBaseUrl(rawUrl) {
  return String(rawUrl || '').trim().replace(/\/+$/, '');
}

function computeLeadsHash(leads) {
  return leads
    .map((l) => `${l.phone || ''}|${l.prospect_id || ''}|${l.modified_on || ''}|${l.student_name || ''}`)
    .sort()
    .join(';');
}

function dedupeLeadsByPhone(leads) {
  const byPhone = new Map();
  const invalidRows = [];
  for (const lead of leads) {
    if (!lead || typeof lead !== 'object') continue;
    const digits = String(lead.phone || '').replace(/\D/g, '');
    const phone = digits.length >= 10 ? digits.slice(-10) : '';
    if (!phone) {
      if (lead.student_name && (lead.prospect_id || lead.contact_number)) {
        invalidRows.push(lead);
      }
      continue;
    }

    if (!byPhone.has(phone)) {
      byPhone.set(phone, { ...lead, phone });
    } else {
      const existing = byPhone.get(phone);
      const merged = { ...existing };
      for (const [k, v] of Object.entries(lead)) {
        if (k === 'extra_columns' && v && typeof v === 'object') {
          merged.extra_columns = { ...(existing.extra_columns || {}), ...v };
        } else if ((!merged[k] || merged[k] === 'Central Team Lead' || merged[k] === 'LeadSquared Lead') && v) {
          merged[k] = v;
        }
      }
      // Preserve duplicate count metadata if the same phone appeared twice on the LeadSquared page
      merged.duplicate_in_page = (existing.duplicate_in_page || 1) + 1;
      byPhone.set(phone, merged);
    }
  }
  return [...Array.from(byPhone.values()), ...invalidRows.slice(0, 50)];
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

async function performSyncLeadsToCrm(payload) {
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

  const rawLeads = Array.isArray(payload?.leads) ? payload.leads : [];
  const leads = dedupeLeadsByPhone(rawLeads);
  if (leads.length === 0) {
    return {
      success: false,
      message: 'No leads with valid phone numbers found on this LeadSquared page.'
    };
  }

  const hash = computeLeadsHash(leads);
  const now = Date.now();
  if (hash && hash === lastSyncedHash && now - lastSyncedAt < 8000 && lastSyncedResponse?.success) {
    return {
      ...lastSyncedResponse,
      deduped: true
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
      existing_noted: summary.existing_noted || 0,
      enrolled_noted: summary.enrolled_noted || 0,
      already_synced: summary.already_synced || 0,
      invalid: summary.invalid || 0
    };

    await chrome.storage.local.set({ lastSync });

    const badgeCount = lastSync.created + lastSync.updated + lastSync.existing_noted + lastSync.enrolled_noted;
    if (badgeCount > 0) {
      chrome.action.setBadgeText({ text: `+${badgeCount}` });
      chrome.action.setBadgeBackgroundColor({ color: '#16a34a' });
    } else {
      chrome.action.setBadgeText({ text: 'OK' });
      chrome.action.setBadgeBackgroundColor({ color: '#2563eb' });
    }

    const result = {
      success: true,
      message: lastSync.message,
      summary: lastSync
    };

    lastSyncedHash = hash;
    lastSyncedAt = Date.now();
    lastSyncedResponse = result;

    return result;
  } catch (err) {
    return {
      success: false,
      message: `Network error talking to CRM: ${err?.message || 'unknown error'}`
    };
  }
}

function syncLeadsToCrm(payload) {
  const next = syncQueue.then(() => performSyncLeadsToCrm(payload));
  syncQueue = next.catch(() => {});
  return next;
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  if (!message || typeof message !== 'object') {
    return false;
  }

  if (message.type === 'LSQ_PING') {
    pingCrm(message.crmUrl, message.apiKey).then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_SYNC_LEADS') {
    ensureHeartbeatAlarm();
    syncLeadsToCrm(message.payload).then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_GET_CONFIG') {
    getConfig().then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_GET_JOB_STATE') {
    getJobState().then(sendResponse);
    return true;
  }

  if (message.type === 'LSQ_SET_JOB_STATE') {
    const patch = { ...(message.patch || {}) };
    if (patch.active && !patch.tabId && sender?.tab?.id) {
      patch.tabId = sender.tab.id;
    }
    if (patch.active) {
      ensureHeartbeatAlarm();
    }
    setJobState(patch).then(sendResponse);
    return true;
  }

  return false;
});
