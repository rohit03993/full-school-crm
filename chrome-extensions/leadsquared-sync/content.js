(() => {
  if (window.__lsqCrmSyncLoaded) return;
  window.__lsqCrmSyncLoaded = true;

  const EXT_VERSION = '1.2';
  const IS_TOP_FRAME = window.self === window.top;
  const PHONE_REGEX = /(?:\+?91[\s\-]?)?([6-9]\d{9})/;
  const UUID_REGEX = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i;
  const EMAIL_REGEX = /[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/;
  const DATE_LIKE_REGEX = /^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}/;
  const ENRICH_CACHE_PREFIX = 'lsq_crm_enrich_v4:';

  let lastFingerprint = '';
  let autoTimer = null;
  let mutationTimer = null;
  let isSyncing = false;
  let childFrameHasLeads = false;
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

  function isLeadManagementFrame() {
    return /\/LeadManagement|\/SmartViews|LeadGrid|SmartView/i.test(window.location.href);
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
    // Avoid matching 7-8 digit Contact Numbers like 9551883 or 10078387
    if (/^\d{1,9}$/.test(raw)) return '';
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

  function extractLeadIdFromString(str) {
    if (!str) return '';
    const paramMatch = String(str).match(/(?:ProspectID|LeadId|LeadID|prospectId|leadId)=([^&#'"]+)/i);
    if (paramMatch && paramMatch[1]) {
      return decodeURIComponent(paramMatch[1]).trim();
    }
    const uuidMatch = String(str).match(UUID_REGEX);
    return uuidMatch ? uuidMatch[0] : '';
  }

  function extractLeadIdFromRow(el) {
    if (!el) return '';

    // 1. Check links (href / onclick)
    const links = Array.from(el.querySelectorAll('a'));
    for (const a of links) {
      const id = extractLeadIdFromString(a.getAttribute('href') || a.getAttribute('onclick') || a.getAttribute('data-id') || a.getAttribute('data-leadid') || '');
      if (id) return id;
    }

    // 2. Check checkbox value or data-* attributes (LeadSquared puts ProspectID UUID on row checkboxes!)
    const inputs = Array.from(el.querySelectorAll('input[type="checkbox"]'));
    for (const inp of inputs) {
      const id = extractLeadIdFromString(inp.value || inp.getAttribute('data-id') || inp.getAttribute('data-leadid') || inp.id || '');
      if (id) return id;
    }

    // 3. Check row attributes
    const rowAttrs = [
      el.getAttribute('data-leadid'),
      el.getAttribute('data-prospectid'),
      el.getAttribute('data-id'),
      el.getAttribute('data-uid'),
      el.id
    ];
    for (const attr of rowAttrs) {
      const id = extractLeadIdFromString(attr || '');
      if (id) return id;
    }

    return '';
  }

  function extractNameFromElement(el) {
    if (!el) return '';

    // Prefer clickable contact name links (even if href="javascript:void(0)")
    const anchors = Array.from(el.querySelectorAll('a'));
    for (const a of anchors) {
      const txt = cleanName(a.getAttribute('title') || a.innerText || a.textContent || '');
      if (!txt || txt.length < 2 || txt.length > 100) continue;
      if (extractIndianPhone(txt) || /^\d+$/.test(txt) || DATE_LIKE_REGEX.test(txt)) continue;
      return txt;
    }

    const txt = cleanName(el.getAttribute('title') || el.innerText || el.textContent || '');
    if (!txt || txt.length < 2 || extractIndianPhone(txt) || /^\d+$/.test(txt) || DATE_LIKE_REGEX.test(txt)) {
      return '';
    }
    return txt;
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
    if (h.includes('alternate phone') || h.includes('alternate mobile') || h.includes('other mobile') || h.includes('fathers phone')) {
      return 'alternate_mobile';
    }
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
    if (h.includes('student phone') || h === 'phone' || h === 'phone number' || h === 'mobile' || h === 'mobile number' || h.includes('whatsapp')) {
      return 'phone';
    }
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
      return extractNameFromElement(cell);
    }

    if (field === 'prospect_id') {
      const id = extractLeadIdFromRow(cell);
      if (id) return id;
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

  function getAccessibleDocuments() {
    const docs = [document];
    const iframes = Array.from(document.querySelectorAll('iframe'));
    for (const iframe of iframes) {
      try {
        const subDoc = iframe.contentDocument;
        if (subDoc && subDoc.body) {
          docs.push(subDoc);
        }
      } catch {
        // Cross-origin iframe — handled by its own all_frames content.js instance!
      }
    }
    return docs;
  }

  function collectHeadersInDoc(doc) {
    const headerEls = Array.from(
      doc.querySelectorAll('th, [role="columnheader"], .ag-header-cell, .k-header')
    );

    const headers = [];
    for (const el of headerEls) {
      const rect = el.getBoundingClientRect();
      if (rect.width < 12 || rect.height < 8) continue;
      const text = cleanText(el.getAttribute('aria-label') || el.innerText || el.textContent || '');
      const field = mapHeaderToField(text);
      if (!field) continue;
      headers.push({
        field,
        left: rect.left,
        right: rect.right,
        center: (rect.left + rect.right) / 2,
        top: rect.top
      });
    }
    return headers;
  }

  function matchFieldByRect(cell, visibleHeaders) {
    if (!visibleHeaders || visibleHeaders.length === 0) return null;
    const rect = cell.getBoundingClientRect();
    if (rect.width < 4 || rect.height < 4) return null;
    const center = (rect.left + rect.right) / 2;

    let best = null;
    let bestOverlap = 0;
    for (const h of visibleHeaders) {
      const overlap = Math.min(rect.right, h.right) - Math.max(rect.left, h.left);
      if (overlap > bestOverlap) {
        bestOverlap = overlap;
        best = h;
      }
    }
    if (best && bestOverlap >= Math.min(rect.width, best.right - best.left) * 0.3) {
      return best.field;
    }

    let nearest = null;
    let minDist = 60;
    for (const h of visibleHeaders) {
      const d = Math.abs(center - h.center);
      if (d < minDist) {
        minDist = d;
        nearest = h;
      }
    }
    return nearest ? nearest.field : null;
  }

  function getTableHeaderFields(table) {
    const ownTh = Array.from(table.querySelectorAll('thead th, thead td'));
    if (ownTh.length >= 2) {
      return ownTh.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
    }
    const firstRowTh = Array.from(table.querySelectorAll('tr:first-child th'));
    if (firstRowTh.length >= 2) {
      return firstRowTh.map((th) => mapHeaderToField(th.innerText || th.textContent || ''));
    }
    return [];
  }

  // ---- Visual Y-Band Row Merger: seamlessly unifies single tables, locked+unlocked split tables, Smart Views, and ARIA grids ----
  function extractLeadsFromDocument(doc) {
    const visibleHeaders = collectHeadersInDoc(doc);
    if (visibleHeaders.length === 0) return [];

    // Collect all candidate data rows (both <tr> and [role="row"])
    const rowElements = [
      ...Array.from(doc.querySelectorAll('tbody tr, table tr')).filter(
        (tr) => !tr.querySelector('th') && tr.querySelectorAll('td').length > 0
      ),
      ...Array.from(doc.querySelectorAll('[role="row"], .ag-row')).filter(
        (el) => !el.matches('tr') && !el.querySelector('[role="columnheader"], .ag-header-cell')
      )
    ];

    if (rowElements.length === 0) return [];

    // Group rows that sit on the exact same vertical Y line (merges left locked Contact Name row + right scrollable data row!)
    const rowGroups = [];
    for (const el of rowElements) {
      const rect = el.getBoundingClientRect();
      if (rect.height < 12 || rect.width < 20) continue;

      const yCenter = (rect.top + rect.bottom) / 2;
      let group = rowGroups.find((g) => Math.abs(g.yCenter - yCenter) <= 12);
      if (!group) {
        group = { yCenter, elements: [] };
        rowGroups.push(group);
      }
      if (!group.elements.includes(el)) {
        group.elements.push(el);
      }
    }

    const leads = [];

    for (const group of rowGroups) {
      const mapped = {};
      const rawTexts = [];
      let foundLeadId = '';
      let foundDetailHref = '';

      for (const rowEl of group.elements) {
        const table = rowEl.closest('table');
        const tableHeaderFields = table ? getTableHeaderFields(table) : [];

        const cells = rowEl.matches('tr')
          ? Array.from(rowEl.querySelectorAll('td'))
          : Array.from(rowEl.querySelectorAll('[role="gridcell"], [role="cell"], .ag-cell'));

        // Try direct LeadID / detail URL on the row
        if (!foundLeadId) {
          foundLeadId = extractLeadIdFromRow(rowEl);
        }
        if (!foundDetailHref) {
          const detailLink = rowEl.querySelector('a[href*="LeadDetails" i], a[href*="LeadID=" i]');
          if (detailLink) {
            const href = detailLink.getAttribute('href') || '';
            if (href && !href.startsWith('javascript:')) {
              foundDetailHref = href;
            }
          }
        }

        const useIndexMap = tableHeaderFields.length === cells.length && tableHeaderFields.some(Boolean);

        cells.forEach((cell, idx) => {
          const raw = cleanText(cell.innerText || cell.textContent || '');
          rawTexts.push(raw);

          const field = (useIndexMap ? tableHeaderFields[idx] : null) || matchFieldByRect(cell, visibleHeaders);
          if (!field) return;

          const val = extractCellValue(cell, field);
          if (isEmptyDisplay(val)) return;

          if (field === 'phone') {
            if (!extractIndianPhone(mapped.phone || '')) {
              mapped.phone = val;
            }
          } else if (field === 'alternate_mobile') {
            if (!extractIndianPhone(mapped.alternate_mobile || '')) {
              mapped.alternate_mobile = val;
            }
          } else if (isEmptyDisplay(mapped[field])) {
            mapped[field] = val;
          }
        });
      }

      if (foundLeadId && isEmptyDisplay(mapped.prospect_id)) {
        mapped.prospect_id = foundLeadId;
      }

      if (foundDetailHref) {
        try {
          mapped._detail_url = new URL(foundDetailHref, doc.location?.origin || window.location.origin).toString();
        } catch {
          // ignore
        }
      } else if (foundLeadId && UUID_REGEX.test(foundLeadId)) {
        mapped._detail_url = `${window.location.origin}/LeadManagement/LeadDetails?LeadID=${encodeURIComponent(foundLeadId)}`;
      }

      // If student_name is still blank, scan the leftmost cell(s) of the row group for a contact name link/text
      if (isEmptyDisplay(mapped.student_name)) {
        for (const rowEl of group.elements) {
          const candidate = extractNameFromElement(rowEl);
          if (candidate && !/^(agra center|prospect|under counselling|jee|neet|direct|facebook|google|influencer)$/i.test(candidate)) {
            mapped.student_name = candidate;
            break;
          }
        }
      }

      // If primary phone is blank but alternate/other phone has a valid Indian mobile (common in Smart Views!), promote it!
      if (!extractIndianPhone(mapped.phone || '') && extractIndianPhone(mapped.alternate_mobile || '')) {
        mapped.phone = mapped.alternate_mobile;
        mapped.alternate_mobile = '';
      }

      const lead = finalizeLead(mapped, rawTexts);
      if (lead) leads.push(lead);
    }

    return leads;
  }

  // ---- Direct parser for Contact Details page (/LeadManagement/LeadDetails?LeadID=...) ----
  function parseDetailsDocument(doc, pageUrl) {
    const mapped = {};
    const leadId = extractLeadIdFromString(pageUrl);
    if (leadId) mapped.prospect_id = leadId;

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

    const bodyText = cleanText(doc.body?.innerText || '');

    const docTitle = cleanText(doc.title || '');
    if (docTitle && docTitle.includes(' - ')) {
      const candidateName = cleanName(docTitle.split(' - ')[0]);
      if (candidateName && !/contact details|leadsquared|manage contacts|smart views/i.test(candidateName)) {
        mapped.student_name = mapped.student_name || candidateName;
      }
    }

    if (!mapped.student_name) {
      const nameEl = doc.querySelector('.lead-name, .contact-name, [class*="vcard"] h1, [class*="vcard"] h2, [class*="vcard"] h3, #leadName, .lsq-lead-name');
      const nameVal = cleanName(nameEl?.innerText || nameEl?.textContent || '');
      if (nameVal) mapped.student_name = nameVal;
    }

    if (!mapped.contact_stage) {
      const stageEl = doc.querySelector('.lead-stage, .contact-stage, [class*="vcard"] em, [class*="vcard"] i, #leadStage');
      const stageVal = cleanText(stageEl?.innerText || stageEl?.textContent || '');
      if (stageVal && stageVal.length <= 50) mapped.contact_stage = stageVal;
    }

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

    if (!mapped.phone) {
      const phoneLink = doc.querySelector('a[href^="tel:"]');
      if (phoneLink) {
        mapped.phone = extractIndianPhone(phoneLink.textContent || phoneLink.getAttribute('href'));
      } else {
        mapped.phone = extractIndianPhone(bodyText);
      }
    }

    if (!mapped.contact_score) {
      const scoreMatch = bodyText.match(/\b(-?\d{1,4})\s+Contact Score\b/i);
      if (scoreMatch) mapped.contact_score = scoreMatch[1];
    }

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

      if (fetchedCount >= 30) {
        results.push(lead);
        continue;
      }

      try {
        setPillStatus(`Fetching details (${fetchedCount + 1}/${Math.min(leads.length, 30)}): ${lead.student_name}...`, 'busy');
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

    const docs = getAccessibleDocuments();
    const unique = new Map();

    for (const doc of docs) {
      const leads = extractLeadsFromDocument(doc);
      for (const lead of leads) {
        if (!lead.phone) continue;
        if (!unique.has(lead.phone)) {
          unique.set(lead.phone, lead);
        }
      }
    }

    return Array.from(unique.values());
  }

  function findNextPageButton() {
    const docs = getAccessibleDocuments();
    for (const doc of docs) {
      const candidates = [
        ...Array.from(doc.querySelectorAll('a[title*="Next" i], button[title*="Next" i], li.next a, .k-pager-nav[title*="next" i], .pagination-next a, [aria-label*="Next" i]')),
        ...Array.from(doc.querySelectorAll('.pagination a, .pagination button, .pager button, .pager a')).filter((el) => {
          const txt = cleanText(el.innerText || el.textContent || '');
          return txt === '>' || txt === '›' || txt.toLowerCase() === 'next';
        })
      ];

      for (const el of candidates) {
        if (!el) continue;
        const li = el.closest('li');
        const isDisabled =
          el.disabled ||
          el.getAttribute('aria-disabled') === 'true' ||
          el.classList.contains('disabled') ||
          el.classList.contains('k-state-disabled') ||
          li?.classList.contains('disabled');
        if (!isDisabled && el.offsetParent !== null) {
          return el;
        }
      }
    }
    return null;
  }

  function detectLoggedInLabel() {
    if (isDetailsPage()) return 'LeadSquared Contact Details';
    if (/SmartViews/i.test(window.location.href)) return 'LeadSquared Smart Views';
    return 'LeadSquared Manage Contacts';
  }

  function computeFingerprint(leads) {
    return leads
      .map((l) => `${l.phone}|${l.student_name}|${l.prospect_id}|${l.contact_number}|${l.stream}|${l.current_class}|${l.email}|${l.intent}|${l.modified_on}`)
      .sort()
      .join(';');
  }

  function maybeClickRefreshButton() {
    const docs = getAccessibleDocuments();
    const selectors = [
      'button[title*="Refresh" i]',
      'a[title*="Refresh" i]',
      '[aria-label*="Refresh" i]',
      '.fa-refresh',
      '.icon-refresh',
      '#btnRefresh'
    ];
    for (const doc of docs) {
      for (const sel of selectors) {
        const el = doc.querySelector(sel);
        const btn = el?.closest('button, a, [role="button"]') || el;
        if (btn && !btn.disabled) {
          btn.click();
          return;
        }
      }
    }
  }

  // ---- Floating status pill UI (shown only in the frame that holds the leads!) ----
  let pillEl = null;
  let statusEl = null;
  let syncBtnEl = null;

  function hidePill() {
    if (pillEl) {
      pillEl.style.display = 'none';
    }
  }

  function ensurePill() {
    if (IS_TOP_FRAME && childFrameHasLeads) {
      hidePill();
      return;
    }

    if (pillEl) {
      pillEl.style.display = 'flex';
      return;
    }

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
    statusEl.textContent = `CRM Sync v${EXT_VERSION} ready`;
    Object.assign(statusEl.style, {
      maxWidth: '380px',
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
    if (!statusEl) return;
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

  function notifyParentThatChildHasLeads() {
    if (!IS_TOP_FRAME) {
      try {
        window.top.postMessage({ type: 'LSQ_CRM_CHILD_HAS_LEADS' }, '*');
      } catch {
        // ignore
      }
    }
  }

  if (IS_TOP_FRAME) {
    window.addEventListener('message', (event) => {
      if (event?.data?.type === 'LSQ_CRM_CHILD_HAS_LEADS') {
        childFrameHasLeads = true;
        hidePill();
      }
    });
  }

  function formatReadyLabel(leads) {
    if (isDetailsPage()) {
      return `v${EXT_VERSION} · Contact: ${leads[0].student_name}`;
    }
    const sampleNames = leads
      .slice(0, 2)
      .map((l) => l.student_name)
      .filter(Boolean)
      .join(', ');
    return `v${EXT_VERSION} · ${leads.length} leads (${sampleNames}${leads.length > 2 ? '…' : ''})`;
  }

  async function runSync({ force = false, source = 'auto' } = {}) {
    if (isSyncing) {
      return { success: false, message: 'Sync already in progress.' };
    }

    const rawLeads = extractVisibleLeads();

    if (rawLeads.length === 0) {
      if (force) {
        setPillStatus(`v${EXT_VERSION} · No contacts with phone found on this view`, 'error');
      }
      return { success: false, message: 'No contacts with valid phone numbers found on this page.' };
    }

    notifyParentThatChildHasLeads();

    const preFingerprint = computeFingerprint(rawLeads);
    if (!force && preFingerprint === lastFingerprint) {
      return { success: true, skipped: true, message: `Up to date (${rawLeads.length} contact(s)).` };
    }

    isSyncing = true;
    ensurePill();
    if (syncBtnEl) {
      syncBtnEl.disabled = true;
      syncBtnEl.textContent = 'Syncing...';
    }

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
        if (bits.length === 0) bits.push(`${leads.length} up to date`);
        setPillStatus(`v${EXT_VERSION} Synced: ${bits.join(', ')}`, 'success');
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
      if (syncBtnEl) {
        syncBtnEl.disabled = false;
        syncBtnEl.textContent = isDetailsPage() ? 'Sync Contact to CRM' : 'Sync to CRM';
      }
    }
  }

  async function runSyncAllPages() {
    if (isDetailsPage()) {
      return runSync({ force: true, source: 'all-pages' });
    }

    let pagesDone = 0;
    let totalCreated = 0;
    let totalUpdated = 0;
    let totalNoted = 0;
    const seenFingerprints = new Set();

    while (pagesDone < 20) {
      const currentLeads = extractVisibleLeads();
      const fp = computeFingerprint(currentLeads);
      if (currentLeads.length === 0 || seenFingerprints.has(fp)) break;
      seenFingerprints.add(fp);

      setPillStatus(`Syncing page ${pagesDone + 1} (${currentLeads.length} leads)...`, 'busy');
      const res = await runSync({ force: true, source: 'all-pages' });
      if (!res?.success) return res;

      const s = res.summary || {};
      totalCreated += s.created || 0;
      totalUpdated += s.updated || 0;
      totalNoted += s.existing_noted || 0;
      pagesDone++;

      const nextBtn = findNextPageButton();
      if (!nextBtn) break;

      nextBtn.click();
      let changed = false;
      for (let wait = 0; wait < 20; wait++) {
        await new Promise((r) => setTimeout(r, 400));
        const nextFp = computeFingerprint(extractVisibleLeads());
        if (nextFp && nextFp !== fp) {
          changed = true;
          break;
        }
      }
      if (!changed) break;
    }

    const msg = `Synced ${pagesDone} page(s): +${totalCreated} new, ${totalUpdated} updated, ${totalNoted} noted.`;
    setPillStatus(`v${EXT_VERSION} ${msg}`, 'success');
    return { success: true, message: msg };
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
      notifyParentThatChildHasLeads();
      ensurePill();
      setPillStatus(`${formatReadyLabel(leadsOnPage)}${cachedConfig.autoSync ? ' · Auto' : ''}`);
    } else if (IS_TOP_FRAME && isLeadManagementFrame() && !childFrameHasLeads) {
      ensurePill();
      setPillStatus(`v${EXT_VERSION} · Waiting for leads table...`);
    }

    if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
      if (!isDetailsPage()) {
        const minutes = Math.max(1, Number(cachedConfig.intervalMinutes) || 5);
        autoTimer = setInterval(() => {
          if (document.hidden) return;
          if (extractVisibleLeads().length === 0) return;
          if (cachedConfig.autoClickRefresh) {
            maybeClickRefreshButton();
            setTimeout(() => runSync({ force: false, source: 'interval' }), 3500);
          } else {
            runSync({ force: false, source: 'interval' });
          }
        }, minutes * 60 * 1000);
      }

      if (leadsOnPage.length > 0) {
        setTimeout(() => runSync({ force: false, source: 'initial' }), 2500);
      }
    }
  }

  const observer = new MutationObserver(() => {
    if (mutationTimer) clearTimeout(mutationTimer);
    mutationTimer = setTimeout(() => {
      const leads = extractVisibleLeads();
      if (leads.length > 0) {
        notifyParentThatChildHasLeads();
        ensurePill();
        if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
          runSync({ force: false, source: 'dom-change' });
        } else {
          setPillStatus(formatReadyLabel(leads));
        }
      }
    }, 1800);
  });

  if (document.body) {
    observer.observe(document.body, { childList: true, subtree: true });
  }

  chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
    const leads = extractVisibleLeads();

    if (message?.type === 'LSQ_PREVIEW_COUNT') {
      // Only respond from a frame that actually found leads (or top frame as fallback if no child found any)
      if (leads.length > 0) {
        sendResponse({
          count: leads.length,
          url: window.location.href,
          samples: leads.slice(0, 3).map((l) => ({
            name: l.student_name,
            phone: l.phone,
            stream: l.stream,
            current_class: l.current_class
          }))
        });
        return false;
      }
      return false;
    }

    if (message?.type === 'LSQ_TRIGGER_SYNC') {
      if (leads.length === 0 && !IS_TOP_FRAME) return false;
      if (leads.length === 0 && childFrameHasLeads) return false;
      runSync({ force: true, source: 'popup' }).then(sendResponse);
      return true;
    }

    if (message?.type === 'LSQ_TRIGGER_SYNC_ALL_PAGES') {
      if (leads.length === 0 && !IS_TOP_FRAME) return false;
      if (leads.length === 0 && childFrameHasLeads) return false;
      runSyncAllPages().then(sendResponse);
      return true;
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
