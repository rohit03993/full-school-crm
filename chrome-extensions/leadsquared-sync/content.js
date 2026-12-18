(() => {
  if (window.__lsqCrmSyncLoaded) return;
  window.__lsqCrmSyncLoaded = true;

  const PHONE_REGEX = /(?:\+?91[\s\-]?)?([6-9]\d{9})/;
  const UUID_REGEX = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i;
  const EMAIL_REGEX = /[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/;
  const ENRICH_CACHE_PREFIX = 'lsq_crm_enrich_v2:';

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

  function isDetailsPage() {
    return /\/LeadManagement\/LeadDetails/i.test(window.location.pathname);
  }

  function cleanText(value) {
    return String(value || '')
      .replace(/[\u2605\u2606\u200B-\u200D\uFEFF]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function cleanName(value) {
    return cleanText(value).replace(/^[@•·\-–—*]+\s*/, '').trim();
  }

  function isEmptyDisplay(value) {
    const t = cleanText(value).toLowerCase();
    return !t || t === '-' || t === '--' || t === '—' || t === 'na' || t === 'n/a' || t === 'null' || t === 'none';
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

  function extractLeadIdFromUrl(url) {
    if (!url) return '';
    const paramMatch = String(url).match(/(?:ProspectID|LeadId|LeadID|prospectId|leadId)=([^&#]+)/i);
    if (paramMatch && paramMatch[1]) {
      return decodeURIComponent(paramMatch[1]).trim();
    }
    const uuidMatch = String(url).match(UUID_REGEX);
    return uuidMatch ? uuidMatch[0] : '';
  }

  function extractDetailAnchor(el) {
    if (!el) return null;
    return el.querySelector('a[href*="LeadDetails" i], a[href*="LeadID=" i], a[href*="ProspectID=" i]');
  }

  function mapHeaderToField(headerText) {
    const h = cleanText(headerText)
      .toLowerCase()
      .replace(/[^a-z0-9\s_]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();

    if (!h) return null;

    if (h === 'contact number' || h === 'lead number' || h === 'prospect auto id') return 'contact_number';
    if (h.includes('prospect') || h === 'lead id' || h === 'contact id') return 'prospect_id';
    if (h.includes('alternate phone') || h.includes('alternate mobile')) return 'alternate_mobile';
    if (h.includes('father') || h.includes('parent')) return 'father_name';
    if (
      h.includes('contact name') ||
      h.includes('student name') ||
      h === 'lead name' ||
      h === 'full name' ||
      h === 'name' ||
      h.includes('first name')
    ) return 'student_name';
    if (h.includes('email')) return 'email';
    if (h.includes('phone') || h.includes('mobile') || h.includes('whatsapp')) return 'phone';
    if (h === 'stream' || h.includes('stream')) return 'stream';
    if (h.includes('current class') || h === 'class') return 'current_class';
    if (h.includes('utm_source') || h.includes('utm source')) return 'utm_source';
    if (h === 'course' || h.includes('course')) return 'course';
    if (h === 'city' || h === 'place') return 'city';
    if (h === 'state') return 'state';
    if (h.includes('contact origin')) return 'contact_origin';
    if (h.includes('contact source')) return 'contact_source';
    if (h.includes('intent justification')) return 'intent_justification';
    if (h.includes('objection') && h.includes('concern')) return 'objection_concern';
    if (h.includes('call quality score')) return 'call_quality_score';
    if (h.includes('intent score')) return 'intent_score';
    if (h === 'intent') return 'intent';
    if (h === 'scholarship') return 'scholarship';
    if (h.includes('stage')) return 'contact_stage';
    if (h.includes('contact score') || h === 'score') return 'contact_score';
    if (h.includes('owner')) return 'owner';
    if (h.includes('modified')) return 'modified_on';
    if (h.includes('created')) return 'created_on';
    if (h.includes('source') || h.includes('camp')) return 'source_campaign';

    return null;
  }

  function extractCellValue(cell, field) {
    if (!cell) return '';

    if (field === 'student_name') {
      const anchor = extractDetailAnchor(cell) || cell.querySelector('a');
      if (anchor) {
        const anchorText = cleanName(anchor.getAttribute('title') || anchor.innerText || anchor.textContent || '');
        if (anchorText) return anchorText;
      }
      return cleanName(cell.innerText || cell.textContent || '');
    }

    if (field === 'prospect_id') {
      const anchor = extractDetailAnchor(cell);
      if (anchor) {
        const id = extractLeadIdFromUrl(anchor.getAttribute('href') || '');
        if (id) return id;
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

  function findHeaderFieldsForTable(table) {
    // 1. Standard thead inside same table
    const ownHeaders = Array.from(table.querySelectorAll('thead th, thead td'));
    if (ownHeaders.length >= 2) {
      return ownHeaders.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
    }

    // 2. First row th inside same table
    const firstRowHeaders = Array.from(table.querySelectorAll('tr:first-child th'));
    if (firstRowHeaders.length >= 2) {
      return firstRowHeaders.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
    }

    // 3. LeadSquared / Kendo / DataTables split-header layout (header table sibling above body table)
    const bodyColCount = table.querySelector('tbody tr, tr')?.querySelectorAll('td').length || 0;
    let ancestor = table.parentElement;
    for (let depth = 0; depth < 4 && ancestor; depth++) {
      const headerTables = Array.from(ancestor.querySelectorAll('table')).filter((t) => t !== table && t.querySelector('th'));
      for (const ht of headerTables) {
        const ths = Array.from(ht.querySelectorAll('thead th, tr:last-child th'));
        if (ths.length >= 2 && (bodyColCount === 0 || Math.abs(ths.length - bodyColCount) <= 1)) {
          const fields = ths.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
          if (fields.some(Boolean)) return fields;
        }
      }
      ancestor = ancestor.parentElement;
    }

    return [];
  }

  function getBodyRows(table) {
    const tbodyRows = Array.from(table.querySelectorAll('tbody tr')).filter((tr) => tr.querySelectorAll('td').length > 0);
    if (tbodyRows.length > 0) return tbodyRows;
    return Array.from(table.querySelectorAll('tr')).filter((tr) => !tr.querySelector('th') && tr.querySelectorAll('td').length > 0);
  }

  // Handles BOTH single-table AND locked-column split-table (LeadSquared Manage Contacts!)
  function extractFromManageContactsTables() {
    const tables = Array.from(document.querySelectorAll('table'));
    const bodyTables = tables
      .map((table) => ({
        table,
        rows: getBodyRows(table),
        fields: findHeaderFieldsForTable(table)
      }))
      .filter((t) => t.rows.length > 0);

    // Find table with LeadDetails links (often the left locked column) and table with phones (often the main scrollable table)
    const linkTable = bodyTables.find((t) =>
      t.rows.some((tr) => Boolean(extractDetailAnchor(tr)))
    );
    const phoneTable = bodyTables.find((t) =>
      t.rows.some((tr) => extractIndianPhone(tr.innerText || tr.textContent || ''))
    );

    // Case 1: Split locked-left table (Contact Name) + scrollable main table (Created On, Owner, Phone, Stream, Class...)
    if (linkTable && phoneTable && linkTable.table !== phoneTable.table && linkTable.rows.length === phoneTable.rows.length) {
      const mergedLeads = [];

      for (let i = 0; i < phoneTable.rows.length; i++) {
        const leftRow = linkTable.rows[i];
        const rightRow = phoneTable.rows[i];
        const rightCells = Array.from(rightRow.querySelectorAll('td'));
        const leftCells = Array.from(leftRow.querySelectorAll('td'));

        const mapped = {};
        const rawTexts = [];

        rightCells.forEach((cell, idx) => {
          const field = phoneTable.fields[idx] || null;
          rawTexts.push(cleanText(cell.innerText || cell.textContent || ''));
          if (field && !mapped[field]) {
            mapped[field] = extractCellValue(cell, field);
          }
        });

        leftCells.forEach((cell, idx) => {
          const field = linkTable.fields[idx] || null;
          rawTexts.push(cleanText(cell.innerText || cell.textContent || ''));
          if (field && !mapped[field]) {
            mapped[field] = extractCellValue(cell, field);
          }
        });

        const anchor = extractDetailAnchor(leftRow) || extractDetailAnchor(rightRow);
        if (anchor) {
          const href = anchor.getAttribute('href') || '';
          const linkName = cleanName(anchor.getAttribute('title') || anchor.innerText || anchor.textContent || '');
          const linkLeadId = extractLeadIdFromUrl(href);
          if (linkName) mapped.student_name = linkName;
          if (linkLeadId) mapped.prospect_id = linkLeadId;
          if (href) mapped._detail_url = new URL(href, window.location.origin).toString();
        }

        const lead = finalizeLead(mapped, rawTexts);
        if (lead) mergedLeads.push(lead);
      }

      if (mergedLeads.length > 0) return mergedLeads;
    }

    // Case 2: Single combined table (or generic table)
    const leads = [];
    for (const entry of bodyTables) {
      for (const tr of entry.rows) {
        const cells = Array.from(tr.querySelectorAll('td'));
        if (cells.length < 2) continue;

        const mapped = {};
        const rawTexts = [];

        cells.forEach((cell, idx) => {
          const field = entry.fields[idx] || null;
          rawTexts.push(cleanText(cell.innerText || cell.textContent || ''));
          if (field && !mapped[field]) {
            mapped[field] = extractCellValue(cell, field);
          }
        });

        // Always prefer the LeadDetails anchor for name + LeadID (immune to checkbox column offset!)
        const anchor = extractDetailAnchor(tr);
        if (anchor) {
          const href = anchor.getAttribute('href') || '';
          const linkName = cleanName(anchor.getAttribute('title') || anchor.innerText || anchor.textContent || '');
          const linkLeadId = extractLeadIdFromUrl(href);
          if (linkName) mapped.student_name = linkName;
          if (linkLeadId) mapped.prospect_id = linkLeadId;
          if (href) mapped._detail_url = new URL(href, window.location.origin).toString();
        }

        const lead = finalizeLead(mapped, rawTexts);
        if (lead) leads.push(lead);
      }
      if (leads.length > 0) break;
    }

    return leads;
  }

  // ---- Direct parser for Contact Details page (/LeadManagement/LeadDetails?LeadID=...) ----
  function parseDetailsDocument(doc, pageUrl) {
    const mapped = {};
    const leadId = extractLeadIdFromUrl(pageUrl);
    if (leadId) mapped.prospect_id = leadId;

    // 1. Parse all 2-column label/value rows (Contact Properties left panel + Contact Details right tab)
    const rows = Array.from(doc.querySelectorAll('tr, .property-row, .lead-property-row, [class*="detail-row"], [class*="field-row"]'));
    for (const row of rows) {
      const cells = row.matches('tr')
        ? Array.from(row.querySelectorAll('th, td'))
        : Array.from(row.children);
      if (cells.length < 2) continue;

      const labelText = cleanText(cells[0].innerText || cells[0].textContent || '');
      const valueText = cleanText(cells[1].innerText || cells[1].textContent || '');
      if (!labelText || isEmptyDisplay(valueText)) continue;

      const field = mapHeaderToField(labelText);
      if (field && !mapped[field]) {
        mapped[field] = valueText;
      }
    }

    // 2. Parse LeadSquared dark header card (Name, Stage, Email, Phone, State, Contact Score)
    const bodyText = cleanText(doc.body?.innerText || '');

    // Page title on Contact Details is "priyanshu - Contact..." (seen right in Chrome tab!)
    const docTitle = cleanText(doc.title || '');
    if (docTitle && docTitle.includes(' - ')) {
      const candidateName = cleanName(docTitle.split(' - ')[0]);
      if (candidateName && !/contact details|leadsquared|manage contacts/i.test(candidateName)) {
        mapped.student_name = mapped.student_name || candidateName;
      }
    }

    // Header name element fallback
    if (!mapped.student_name) {
      const nameEl = doc.querySelector('.lead-name, .contact-name, [class*="vcard"] h1, [class*="vcard"] h2, [class*="vcard"] h3, #leadName, .lsq-lead-name');
      const nameVal = cleanName(nameEl?.innerText || nameEl?.textContent || '');
      if (nameVal) mapped.student_name = nameVal;
    }

    // Stage under name (e.g. Prospect, Under Counselling)
    if (!mapped.contact_stage) {
      const stageEl = doc.querySelector('.lead-stage, .contact-stage, [class*="vcard"] em, [class*="vcard"] i, #leadStage');
      const stageVal = cleanText(stageEl?.innerText || stageEl?.textContent || '');
      if (stageVal && stageVal.length <= 50) mapped.contact_stage = stageVal;
    }

    // Email in header/page
    if (!mapped.email) {
      const emailLink = doc.querySelector('a[href^="mailto:"]');
      if (emailLink) {
        mapped.email = cleanText(emailLink.textContent || emailLink.getAttribute('href').replace(/^mailto:/i, ''));
      } else {
        const emailMatch = bodyText.match(EMAIL_REGEX);
        if (emailMatch && !/leadsquared\.com$/i.test(emailMatch[0])) {
          mapped.email = emailMatch[0];
        }
      }
    }

    // Phone in header/page
    if (!mapped.phone) {
      const phoneLink = doc.querySelector('a[href^="tel:"]');
      if (phoneLink) {
        mapped.phone = extractIndianPhone(phoneLink.textContent || phoneLink.getAttribute('href'));
      } else {
        mapped.phone = extractIndianPhone(bodyText);
      }
    }

    // Contact Score from score card ("19 Contact Score")
    if (!mapped.contact_score) {
      const scoreMatch = bodyText.match(/\b(-?\d{1,4})\s+Contact Score\b/i);
      if (scoreMatch) mapped.contact_score = scoreMatch[1];
    }

    // 3. Parse embedded JSON in <script> tags (captures server-rendered LeadSquared properties even before tab clicks!)
    const scripts = Array.from(doc.querySelectorAll('script')).map((s) => s.textContent || '').join('\n');
    if (scripts) {
      const extractJsonStr = (keys) => {
        for (const key of keys) {
          const re = new RegExp(`["']${key}["']\\s*:\\s*["']([^"'\\\\]{1,800})["']`, 'i');
          const m = scripts.match(re);
          if (m && !isEmptyDisplay(m[1])) {
            return cleanText(m[1].replace(/\\n/g, ' ').replace(/\\u0026/g, '&'));
          }
        }
        return '';
      };
      const extractJsonNum = (keys) => {
        for (const key of keys) {
          const re = new RegExp(`["']${key}["']\\s*:\\s*(-?\\d+(?:\\.\\d+)?)`, 'i');
          const m = scripts.match(re);
          if (m) return m[1];
        }
        return '';
      };

      const firstName = extractJsonStr(['FirstName']);
      const lastName = extractJsonStr(['LastName']);
      const fullName = cleanName(`${firstName} ${lastName}`);
      if (fullName && (!mapped.student_name || mapped.student_name.toLowerCase() === 'student')) {
        mapped.student_name = fullName;
      }

      mapped.email = mapped.email || extractJsonStr(['EmailAddress']);
      mapped.phone = mapped.phone || extractIndianPhone(extractJsonStr(['Phone', 'Mobile', 'mx_Student_Phone_Number']));
      mapped.alternate_mobile = mapped.alternate_mobile || extractIndianPhone(extractJsonStr(['mx_Alternate_Phone_Number', 'Mobile']));
      mapped.father_name = mapped.father_name || extractJsonStr(['mx_Fathers_Name', 'mx_Father_Name']);
      mapped.stream = mapped.stream || extractJsonStr(['mx_Stream']);
      mapped.current_class = mapped.current_class || extractJsonStr(['mx_Current_Class', 'mx_Class']);
      mapped.city = mapped.city || extractJsonStr(['mx_City', 'mx_Place', 'City']);
      mapped.state = mapped.state || extractJsonStr(['mx_State', 'State']);
      mapped.contact_stage = mapped.contact_stage || extractJsonStr(['ProspectStage']);
      mapped.contact_score = mapped.contact_score || extractJsonNum(['Score']);
      mapped.contact_origin = mapped.contact_origin || extractJsonStr(['Origin']);
      mapped.contact_source = mapped.contact_source || extractJsonStr(['Source']);
      mapped.utm_source = mapped.utm_source || extractJsonStr(['mx_utm_source', 'SourceMedium']);
      mapped.intent = mapped.intent || extractJsonStr(['mx_Intent']);
      mapped.intent_score = mapped.intent_score || extractJsonStr(['mx_Intent_Score_ZipAI']) || extractJsonNum(['mx_Intent_Score_ZipAI']);
      mapped.call_quality_score = mapped.call_quality_score || extractJsonStr(['mx_Call_Quality_Score_ZipAI']) || extractJsonNum(['mx_Call_Quality_Score_ZipAI']);
      mapped.intent_justification = mapped.intent_justification || extractJsonStr(['mx_Intent_Justification_ZipAI']);
      mapped.objection_concern = mapped.objection_concern || extractJsonStr(['mx_Objection_Concern_ZipAI']);
      mapped.scholarship = mapped.scholarship || extractJsonStr(['mx_Scholarship']);
      mapped.owner = mapped.owner || extractJsonStr(['OwnerIdName', 'OwnerName']);
      mapped.created_on = mapped.created_on || extractJsonStr(['CreatedOn']);
    }

    // 4. Activity History highlights (if rendered on current live page)
    const activityNodes = Array.from(doc.querySelectorAll('.activity-item, .timeline-item, [class*="activity-row"], [class*="activity-card"]'));
    const notes = [];
    for (const node of activityNodes) {
      const txt = cleanText(node.innerText || node.textContent || '');
      if (txt && txt.length >= 10 && txt.length <= 240 && !notes.includes(txt)) {
        notes.push(txt);
      }
      if (notes.length >= 5) break;
    }
    if (notes.length > 0) {
      mapped.recent_notes = notes;
    }

    return finalizeLead(mapped, []);
  }

  function finalizeLead(mapped, rawCellTexts) {
    let phone = extractIndianPhone(mapped.phone || '');

    if (!phone) {
      for (const text of rawCellTexts) {
        if (/^\d{1,9}$/.test(text)) continue;
        const candidate = extractIndianPhone(text);
        if (candidate) {
          phone = candidate;
          break;
        }
      }
    }

    if (!phone) return null;

    let studentName = cleanName(mapped.student_name || '');
    if (!studentName && mapped.prospect_id && !UUID_REGEX.test(mapped.prospect_id) && !mapped.prospect_id.startsWith('lsq_contact:')) {
      studentName = cleanName(mapped.prospect_id.split('(')[0]);
    }

    let email = cleanText(mapped.email || '');
    if (!email) {
      const emailCell = rawCellTexts.find((t) => EMAIL_REGEX.test(t));
      if (emailCell) email = emailCell.match(EMAIL_REGEX)?.[0] || '';
    }

    const contactNumber = cleanText(mapped.contact_number || '');
    const prospectId = cleanText(mapped.prospect_id || '') || (contactNumber ? `lsq_contact:${contactNumber}` : '');

    return {
      prospect_id: prospectId,
      contact_number: contactNumber,
      student_name: studentName || 'LeadSquared Lead',
      father_name: cleanText(mapped.father_name || ''),
      email,
      phone,
      alternate_mobile: extractIndianPhone(mapped.alternate_mobile || ''),
      city: cleanText(mapped.city || ''),
      state: cleanText(mapped.state || ''),
      stream: cleanText(mapped.stream || ''),
      current_class: cleanText(mapped.current_class || ''),
      utm_source: cleanText(mapped.utm_source || ''),
      course: cleanText(mapped.course || ''),
      contact_stage: cleanText(mapped.contact_stage || ''),
      contact_score: cleanText(mapped.contact_score || ''),
      contact_origin: cleanText(mapped.contact_origin || ''),
      contact_source: cleanText(mapped.contact_source || ''),
      intent: cleanText(mapped.intent || ''),
      intent_score: cleanText(mapped.intent_score || ''),
      call_quality_score: cleanText(mapped.call_quality_score || ''),
      intent_justification: cleanText(mapped.intent_justification || ''),
      objection_concern: cleanText(mapped.objection_concern || ''),
      scholarship: cleanText(mapped.scholarship || ''),
      owner: cleanText(mapped.owner || ''),
      created_on: cleanText(mapped.created_on || ''),
      modified_on: cleanText(mapped.modified_on || ''),
      source_campaign: cleanText(mapped.source_campaign || ''),
      recent_notes: Array.isArray(mapped.recent_notes) ? mapped.recent_notes : [],
      _detail_url: mapped._detail_url || ''
    };
  }

  function mergeEnrichment(baseLead, enriched) {
    if (!enriched) return baseLead;
    const merged = { ...baseLead };
    for (const [k, v] of Object.entries(enriched)) {
      if (k === '_detail_url' || k === 'phone') continue;
      if (Array.isArray(v)) {
        if ((!merged[k] || merged[k].length === 0) && v.length > 0) merged[k] = v;
        continue;
      }
      const isPlaceholder = k === 'student_name' && (!merged[k] || merged[k] === 'LeadSquared Lead' || merged[k].toLowerCase() === 'student');
      if ((isPlaceholder || isEmptyDisplay(merged[k])) && !isEmptyDisplay(v)) {
        merged[k] = v;
      }
    }
    return merged;
  }

  async function enrichLeadsFromDetails(leads) {
    const parser = new DOMParser();
    const results = [];
    let fetchedCount = 0;

    for (const lead of leads) {
      const detailUrl = lead._detail_url;
      if (!detailUrl) {
        results.push(lead);
        continue;
      }

      const cacheKey = `${ENRICH_CACHE_PREFIX}${lead.prospect_id || lead.phone}`;
      try {
        const cachedRaw = sessionStorage.getItem(cacheKey);
        if (cachedRaw) {
          results.push(mergeEnrichment(lead, JSON.parse(cachedRaw)));
          continue;
        }
      } catch {
        // ignore storage errors
      }

      if (fetchedCount >= 25) {
        results.push(lead);
        continue;
      }

      try {
        setPillStatus(`Fetching details (${fetchedCount + 1}/${Math.min(leads.length, 25)}): ${lead.student_name}...`, 'busy');
        const res = await fetch(detailUrl, { credentials: 'same-origin' });
        if (res.ok) {
          const html = await res.text();
          const doc = parser.parseFromString(html, 'text/html');
          const parsed = parseDetailsDocument(doc, detailUrl);
          if (parsed) {
            delete parsed._detail_url;
            try {
              sessionStorage.setItem(cacheKey, JSON.stringify(parsed));
            } catch {
              // ignore quota
            }
            results.push(mergeEnrichment(lead, parsed));
          } else {
            results.push(lead);
          }
        } else {
          results.push(lead);
        }
      } catch {
        results.push(lead);
      }

      fetchedCount++;
      await new Promise((r) => setTimeout(r, 150));
    }

    return results.map(({ _detail_url, ...clean }) => clean);
  }

  function extractVisibleLeads() {
    if (isDetailsPage()) {
      const detailLead = parseDetailsDocument(document, window.location.href);
      return detailLead ? [detailLead] : [];
    }

    const leads = extractFromManageContactsTables();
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
    if (isDetailsPage()) {
      return 'LeadSquared Contact Details';
    }
    return 'LeadSquared Manage Contacts';
  }

  function computeFingerprint(leads) {
    return leads
      .map((l) => `${l.phone}|${l.student_name}|${l.prospect_id}|${l.contact_number}|${l.stream}|${l.current_class}|${l.email}|${l.intent}|${l.modified_on}`)
      .sort()
      .join(';');
  }

  function maybeClickRefreshButton() {
    const selectors = [
      'button[title*="Refresh" i]',
      'a[title*="Refresh" i]',
      '[aria-label*="Refresh" i]',
      '.fa-refresh',
      '.icon-refresh',
      '#btnRefresh'
    ];
    for (const sel of selectors) {
      const el = document.querySelector(sel);
      const btn = el?.closest('button, a, [role="button"]') || el;
      if (btn && !btn.disabled) {
        btn.click();
        return;
      }
    }
  }

  // ---- Floating status pill UI (bottom-left so it never overlaps Converse Chat) ----
  let pillEl = null;
  let statusEl = null;
  let syncBtnEl = null;

  function ensurePill() {
    if (pillEl) return;

    pillEl = document.createElement('div');
    pillEl.id = 'lsq-crm-sync-pill';
    Object.assign(pillEl.style, {
      position: 'fixed',
      left: '16px',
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
      border: '1px solid rgba(255,255,255,0.16)'
    });

    statusEl = document.createElement('span');
    statusEl.textContent = 'CRM Sync ready';
    Object.assign(statusEl.style, {
      maxWidth: '320px',
      overflow: 'hidden',
      textOverflow: 'ellipsis',
      whiteSpace: 'nowrap'
    });

    syncBtnEl = document.createElement('button');
    syncBtnEl.type = 'button';
    syncBtnEl.textContent = isDetailsPage() ? 'Sync Contact to CRM' : 'Sync to CRM';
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
      pillEl.style.borderColor = 'rgba(255,255,255,0.16)';
    }
  }

  async function runSync({ force = false, source = 'auto' } = {}) {
    if (isSyncing) {
      return { success: false, message: 'Sync already in progress.' };
    }

    const rawLeads = extractVisibleLeads();

    if (rawLeads.length === 0) {
      if (force) {
        setPillStatus('No contacts found on this page yet', 'error');
      }
      return { success: false, message: 'No contacts with valid phone numbers found on this page.' };
    }

    const preFingerprint = computeFingerprint(rawLeads);
    if (!force && preFingerprint === lastFingerprint) {
      return { success: true, skipped: true, message: `Up to date (${rawLeads.length} contact(s)).` };
    }

    isSyncing = true;
    ensurePill();
    syncBtnEl.disabled = true;
    syncBtnEl.textContent = 'Syncing...';

    try {
      const leads = isDetailsPage()
        ? rawLeads.map(({ _detail_url, ...clean }) => clean)
        : await enrichLeadsFromDetails(rawLeads);

      setPillStatus(`Sending ${leads.length} contact(s) to CRM...`, 'busy');

      const response = await chrome.runtime.sendMessage({
        type: 'LSQ_SYNC_LEADS',
        payload: {
          leads,
          sourceUrl: window.location.href,
          syncedBy: detectLoggedInLabel()
        }
      });

      if (response?.success) {
        lastFingerprint = preFingerprint;
        const s = response.summary || {};
        const bits = [];
        if (s.created) bits.push(`+${s.created} new`);
        if (s.updated) bits.push(`${s.updated} updated`);
        if (s.existing_noted) bits.push(`${s.existing_noted} noted`);
        if (bits.length === 0) bits.push(`${leads.length} synced`);
        setPillStatus(`CRM Synced: ${bits.join(', ')}`, 'success');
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
      syncBtnEl.textContent = isDetailsPage() ? 'Sync Contact to CRM' : 'Sync to CRM';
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

    ensurePill();
    const leadsOnPage = extractVisibleLeads();
    if (leadsOnPage.length > 0) {
      const label = isDetailsPage()
        ? `Contact: ${leadsOnPage[0].student_name}`
        : `${leadsOnPage.length} contacts visible`;
      setPillStatus(`${label}${cachedConfig.autoSync ? ' · Auto-sync ON' : ''}`);
    } else {
      setPillStatus(isDetailsPage() ? 'Reading contact details...' : 'Waiting for Manage Contacts table...');
    }

    if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
      if (!isDetailsPage()) {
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
      }

      setTimeout(() => runSync({ force: false, source: 'initial' }), 2500);
    }
  }

  const observer = new MutationObserver(() => {
    if (mutationTimer) clearTimeout(mutationTimer);
    mutationTimer = setTimeout(() => {
      const leads = extractVisibleLeads();
      if (leads.length > 0) {
        ensurePill();
        if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
          runSync({ force: false, source: 'dom-change' });
        } else {
          const label = isDetailsPage()
            ? `Contact: ${leads[0].student_name}`
            : `${leads.length} contacts ready to sync`;
          setPillStatus(label);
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
