(() => {
  if (window.__lsqCrmSyncLoaded) return;
  window.__lsqCrmSyncLoaded = true;

  const PHONE_REGEX = /(?:\+?91[\s\-]?)?([6-9]\d{9})/;
  const UUID_REGEX = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i;

  let lastFingerprint = '';
  let autoTimer = null;
  let mutationTimer = null;
  let isSyncing = false;
  let cachedConfig = {
    crmUrl: '',
    apiKey: '',
    autoSync: true,
    intervalMinutes: 5,
    autoClickRefresh: false
  };

  function cleanText(value) {
    return String(value || '').replace(/\s+/g, ' ').trim();
  }

  function extractIndianPhone(text) {
    const raw = cleanText(text);
    if (!raw) return '';
    const digitsOnly = raw.replace(/\D/g, '');
    if (digitsOnly.length === 12 && digitsOnly.startsWith('91')) {
      const ten = digitsOnly.slice(2);
      if (/^[6-9]\d{9}$/.test(ten)) return ten;
    }
    if (digitsOnly.length === 10 && /^[6-9]\d{9}$/.test(digitsOnly)) {
      return digitsOnly;
    }
    const match = raw.match(PHONE_REGEX);
    return match ? match[1] : '';
  }

  function mapHeaderToField(headerText) {
    const h = cleanText(headerText).toLowerCase().replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
    if (!h) return null;

    if (h.includes('prospect') || h === 'lead id' || h === 'id') return 'prospect_id';
    if (h.includes('father') || h.includes('parent')) return 'father_name';
    if (h.includes('student name') || h === 'lead name' || h === 'full name' || h === 'name' || h.includes('first name')) {
      return 'student_name';
    }
    if (h.includes('email')) return 'email';
    if (h.includes('phone') || h.includes('mobile') || h.includes('whatsapp') || h.includes('contact num')) {
      return 'phone';
    }
    if (h.includes('stage')) return 'contact_stage';
    if (h.includes('score')) return 'contact_score';
    if (h.includes('owner')) return 'owner';
    if (h.includes('created')) return 'created_on';
    if (h.includes('source') || h.includes('camp')) return 'source_campaign';

    return null;
  }

  function extractCellValue(cell, field) {
    if (!cell) return '';

    if (field === 'prospect_id') {
      const link = cell.querySelector('a[href]');
      if (link) {
        const href = link.getAttribute('href') || '';
        const paramMatch = href.match(/(?:ProspectID|LeadId|prospectId|leadId)=([^&#]+)/i);
        if (paramMatch && paramMatch[1]) {
          return decodeURIComponent(paramMatch[1]).trim();
        }
        const uuidMatch = href.match(UUID_REGEX);
        if (uuidMatch) return uuidMatch[0];
      }
    }

    const titleAttr =
      cell.getAttribute('title') ||
      cell.querySelector('[title]')?.getAttribute('title') ||
      cell.querySelector('a')?.getAttribute('title');

    const text = cleanText(cell.innerText || cell.textContent || '');

    if (titleAttr && cleanText(titleAttr).length > text.length && text.endsWith('...')) {
      return cleanText(titleAttr);
    }

    return text;
  }

  function extractFromHtmlTables() {
    const tables = Array.from(document.querySelectorAll('table'));
    const allLeads = [];

    for (const table of tables) {
      const headerCells = Array.from(table.querySelectorAll('thead th, thead td'));
      const headers = headerCells.length > 0
        ? headerCells
        : Array.from(table.querySelectorAll('tr:first-child th, tr:first-child td'));

      if (headers.length < 2) continue;

      const colFields = headers.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
      if (!colFields.some(Boolean)) continue;

      const bodyRows = Array.from(table.querySelectorAll('tbody tr'));
      const rows = bodyRows.length > 0 ? bodyRows : Array.from(table.querySelectorAll('tr')).slice(1);

      for (const tr of rows) {
        const cells = Array.from(tr.querySelectorAll('td'));
        if (cells.length < 2) continue;

        const lead = buildLeadFromCells(cells, colFields);
        if (lead) allLeads.push(lead);
      }
    }

    return allLeads;
  }

  function extractFromAriaGrids() {
    const leads = [];
    const grids = Array.from(
      document.querySelectorAll('[role="grid"], [role="table"], .ag-root, .ag-root-wrapper, .ant-table, .MuiDataGrid-root')
    );

    const containers = grids.length > 0 ? grids : [document];

    for (const container of containers) {
      const headerEls = Array.from(
        container.querySelectorAll('[role="columnheader"], .ag-header-cell')
      );
      if (headerEls.length < 2) continue;

      const colIdToField = new Map();
      const indexFields = [];

      headerEls.forEach((el, idx) => {
        const field = mapHeaderToField(
          el.getAttribute('aria-label') || el.innerText || el.textContent || ''
        );
        indexFields[idx] = field;
        const colId = el.getAttribute('col-id') || el.getAttribute('data-col-id') || el.getAttribute('data-field');
        if (colId && field) {
          colIdToField.set(colId, field);
        }
      });

      if (!indexFields.some(Boolean) && colIdToField.size === 0) continue;

      const rowEls = Array.from(
        container.querySelectorAll('[role="row"], .ag-row')
      );

      for (const rowEl of rowEls) {
        if (rowEl.querySelector('[role="columnheader"], .ag-header-cell')) continue;

        const cells = Array.from(
          rowEl.querySelectorAll('[role="gridcell"], [role="cell"], .ag-cell')
        );
        if (cells.length < 2) continue;

        let lead = null;
        if (colIdToField.size > 0) {
          const mapped = {};
          const rawCellTexts = [];

          for (const cell of cells) {
            const colId = cell.getAttribute('col-id') || cell.getAttribute('data-col-id') || cell.getAttribute('data-field');
            const field = colId ? colIdToField.get(colId) : null;
            rawCellTexts.push(cleanText(cell.innerText || cell.textContent || ''));
            if (field && !mapped[field]) {
              mapped[field] = extractCellValue(cell, field);
            }
          }

          lead = finalizeLead(mapped, rawCellTexts);
        }

        if (!lead) {
          lead = buildLeadFromCells(cells, indexFields);
        }

        if (lead) leads.push(lead);
      }

      if (leads.length > 0) break;
    }

    return leads;
  }

  function buildLeadFromCells(cells, colFields) {
    const mapped = {};
    const rawCellTexts = [];

    cells.forEach((cell, index) => {
      const field = colFields[index] || null;
      rawCellTexts.push(cleanText(cell.innerText || cell.textContent || ''));
      if (field && !mapped[field]) {
        mapped[field] = extractCellValue(cell, field);
      }
    });

    return finalizeLead(mapped, rawCellTexts);
  }

  function finalizeLead(mapped, rawCellTexts) {
    let phone = extractIndianPhone(mapped.phone || '');

    if (!phone) {
      for (const text of rawCellTexts) {
        const candidate = extractIndianPhone(text);
        if (candidate) {
          phone = candidate;
          break;
        }
      }
    }

    if (!phone) return null;

    let studentName = cleanText(mapped.student_name || '');
    if (!studentName && mapped.prospect_id) {
      const beforeParen = mapped.prospect_id.split('(')[0];
      studentName = cleanText(beforeParen);
    }

    let email = cleanText(mapped.email || '');
    if (!email) {
      const emailCell = rawCellTexts.find((t) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(t));
      if (emailCell) email = emailCell;
    }

    return {
      prospect_id: cleanText(mapped.prospect_id || ''),
      student_name: studentName || 'LeadSquared Lead',
      father_name: cleanText(mapped.father_name || ''),
      email,
      phone,
      contact_stage: cleanText(mapped.contact_stage || ''),
      contact_score: cleanText(mapped.contact_score || ''),
      owner: cleanText(mapped.owner || ''),
      created_on: cleanText(mapped.created_on || ''),
      source_campaign: cleanText(mapped.source_campaign || '')
    };
  }

  function extractVisibleLeads() {
    let leads = extractFromHtmlTables();
    if (leads.length === 0) {
      leads = extractFromAriaGrids();
    }

    // Deduplicate within page by mobile number
    const unique = new Map();
    for (const lead of leads) {
      if (!lead.phone) continue;
      if (!unique.has(lead.phone)) {
        unique.set(lead.phone, lead);
      }
    }

    return Array.from(unique.values());
  }

  function detectLoggedInLabel() {
    const candidates = [
      document.querySelector('[class*="user-name"], [class*="UserName"], [class*="accountName"], .lsq-user-name'),
      document.querySelector('header [title]'),
    ];

    for (const el of candidates) {
      const text = cleanText(el?.innerText || el?.getAttribute?.('title') || '');
      if (text && text.length <= 80) {
        return text;
      }
    }

    return 'LeadSquared Chrome';
  }

  function computeFingerprint(leads) {
    return leads
      .map((l) => `${l.phone}|${l.prospect_id}|${l.contact_stage}|${l.contact_score}`)
      .sort()
      .join(';');
  }

  function maybeClickRefreshButton() {
    const buttons = Array.from(document.querySelectorAll('button, [role="button"]'));
    const refreshBtn = buttons.find((btn) => {
      const label = cleanText(btn.innerText || btn.getAttribute('aria-label') || btn.getAttribute('title') || '').toLowerCase();
      return label === 'data refresh' || label === 'refresh' || label === 'apply';
    });

    if (refreshBtn && !refreshBtn.disabled) {
      refreshBtn.click();
    }
  }

  // ---- Floating status pill UI ----
  let pillEl = null;
  let statusEl = null;
  let syncBtnEl = null;

  function ensurePill() {
    if (pillEl) return;

    pillEl = document.createElement('div');
    pillEl.id = 'lsq-crm-sync-pill';
    Object.assign(pillEl.style, {
      position: 'fixed',
      right: '16px',
      bottom: '16px',
      zIndex: '2147483640',
      display: 'flex',
      alignItems: 'center',
      gap: '10px',
      padding: '8px 12px',
      borderRadius: '999px',
      background: '#0f172a',
      color: '#f8fafc',
      fontFamily: 'system-ui, -apple-system, Segoe UI, Roboto, sans-serif',
      fontSize: '12px',
      boxShadow: '0 8px 24px rgba(15, 23, 42, 0.28)',
      border: '1px solid rgba(255,255,255,0.14)'
    });

    statusEl = document.createElement('span');
    statusEl.textContent = 'CRM Sync ready';
    Object.assign(statusEl.style, {
      maxWidth: '280px',
      overflow: 'hidden',
      textOverflow: 'ellipsis',
      whiteSpace: 'nowrap'
    });

    syncBtnEl = document.createElement('button');
    syncBtnEl.type = 'button';
    syncBtnEl.textContent = 'Sync to CRM';
    Object.assign(syncBtnEl.style, {
      border: 'none',
      borderRadius: '999px',
      padding: '5px 11px',
      background: '#2563eb',
      color: '#ffffff',
      fontWeight: '600',
      fontSize: '12px',
      cursor: 'pointer'
    });

    syncBtnEl.addEventListener('click', () => {
      runSync({ force: true, source: 'manual' });
    });

    pillEl.appendChild(statusEl);
    pillEl.appendChild(syncBtnEl);
    document.body.appendChild(pillEl);
  }

  function setPillStatus(text, tone = 'neutral') {
    ensurePill();
    statusEl.textContent = text;
    if (tone === 'success') {
      pillEl.style.borderColor = '#22c55e';
    } else if (tone === 'error') {
      pillEl.style.borderColor = '#ef4444';
    } else if (tone === 'busy') {
      pillEl.style.borderColor = '#3b82f6';
    } else {
      pillEl.style.borderColor = 'rgba(255,255,255,0.14)';
    }
  }

  async function runSync({ force = false, source = 'auto' } = {}) {
    if (isSyncing) {
      return { success: false, message: 'Sync already in progress.' };
    }

    const leads = extractVisibleLeads();

    if (leads.length === 0) {
      if (force) {
        setPillStatus('No leads table found on this page', 'error');
      }
      return { success: false, message: 'No leads with valid mobile numbers visible on this page.' };
    }

    const fingerprint = computeFingerprint(leads);
    if (!force && fingerprint === lastFingerprint) {
      return { success: true, skipped: true, message: `Up to date (${leads.length} leads on page).` };
    }

    isSyncing = true;
    ensurePill();
    syncBtnEl.disabled = true;
    syncBtnEl.textContent = 'Syncing...';
    setPillStatus(`Syncing ${leads.length} lead(s) to CRM...`, 'busy');

    try {
      const response = await chrome.runtime.sendMessage({
        type: 'LSQ_SYNC_LEADS',
        payload: {
          leads,
          sourceUrl: window.location.href,
          syncedBy: detectLoggedInLabel()
        }
      });

      if (response?.success) {
        lastFingerprint = fingerprint;
        const s = response.summary || {};
        const shortMsg = `CRM Synced: +${s.created || 0} new, ${s.existing_noted || 0} noted`;
        setPillStatus(shortMsg, 'success');
      } else {
        setPillStatus(response?.message || 'CRM sync failed', 'error');
      }

      return response;
    } catch (err) {
      const msg = err?.message || 'Extension communication error';
      setPillStatus(msg, 'error');
      return { success: false, message: msg };
    } finally {
      isSyncing = false;
      syncBtnEl.disabled = false;
      syncBtnEl.textContent = 'Sync to CRM';
    }
  }

  async function refreshConfigAndTimers() {
    try {
      const config = await chrome.runtime.sendMessage({ type: 'LSQ_GET_CONFIG' });
      if (config) {
        cachedConfig = { ...cachedConfig, ...config };
      }
    } catch {
      // ignore if extension context reloading
    }

    if (autoTimer) {
      clearInterval(autoTimer);
      autoTimer = null;
    }

    const leadsOnPage = extractVisibleLeads();
    if (leadsOnPage.length > 0) {
      ensurePill();
      setPillStatus(`${leadsOnPage.length} leads visible${cachedConfig.autoSync ? ' · Auto-sync ON' : ''}`);
    }

    if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
      const minutes = Math.max(1, Number(cachedConfig.intervalMinutes) || 5);
      autoTimer = setInterval(() => {
        if (document.hidden) return;
        if (cachedConfig.autoClickRefresh) {
          maybeClickRefreshButton();
          setTimeout(() => runSync({ force: false, source: 'interval' }), 3500);
        } else {
          runSync({ force: false, source: 'interval' });
        }
      }, minutes * 60 * 1000);

      // Initial auto-sync shortly after page settles
      setTimeout(() => runSync({ force: false, source: 'initial' }), 2500);
    }
  }

  // Watch for dynamic table loads (SIERA / SPA navigation / page 2 clicks)
  const observer = new MutationObserver(() => {
    if (mutationTimer) clearTimeout(mutationTimer);
    mutationTimer = setTimeout(() => {
      const leads = extractVisibleLeads();
      if (leads.length > 0) {
        ensurePill();
        if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
          runSync({ force: false, source: 'dom-change' });
        } else {
          setPillStatus(`${leads.length} leads ready to sync`);
        }
      }
    }, 1800);
  });

  if (document.body) {
    observer.observe(document.body, { childList: true, subtree: true });
  }

  chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
    if (message?.type === 'LSQ_TRIGGER_SYNC') {
      runSync({ force: true, source: 'popup' }).then(sendResponse);
      return true;
    }

    if (message?.type === 'LSQ_PREVIEW_COUNT') {
      const leads = extractVisibleLeads();
      sendResponse({ count: leads.length, url: window.location.href });
      return false;
    }

    if (message?.type === 'LSQ_CONFIG_UPDATED') {
      lastFingerprint = '';
      refreshConfigAndTimers().then(() => sendResponse({ ok: true }));
      return true;
    }

    return false;
  });

  refreshConfigAndTimers();
})();
