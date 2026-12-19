(() => {
  if (window.__lsqCrmSyncLoaded) return;
  window.__lsqCrmSyncLoaded = true;

  const EXT_VERSION = '1.4.1';
  const IS_TOP_FRAME = window.self === window.top;

  // If this is a SAME-ORIGIN child iframe, the top frame's content.js already reads our DOM
  // via getAccessibleDocuments() — exit immediately so the same table is NEVER synced twice!
  if (!IS_TOP_FRAME) {
    try {
      void window.top.document;
      return;
    } catch {
      // Cross-origin iframe — this instance must run and handle its own frame
    }
  }
  const PHONE_REGEX = /(?:\+?91[\s\-]?)?([6-9]\d{9})/;
  const UUID_REGEX = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i;
  const EMAIL_REGEX = /[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/;
  const DATE_LIKE_REGEX = /^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}/;
  const FULL_DATE_TIME_REGEX = /\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}(?:\s+\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AP]M)?)?\b/i;
  const ENRICH_CACHE_PREFIX = 'lsq_crm_enrich_v5:';

  let lastFingerprint = '';
  let lastHref = window.location.href;
  let autoTimer = null;
  let mutationTimer = null;
  let bootstrapTimer = null;
  let bootstrapAttempts = 0;
  let isSyncing = false;
  let isAllPagesSyncing = false;
  let isEnriching = false;
  let stopRequested = false;
  let activeAbortController = null;
  let enrichGeneration = 0;
  let childFrameHasLeads = false;
  let cachedConfig = {
    crmUrl: '',
    apiKey: '',
    autoSync: true,
    intervalMinutes: 5,
    autoClickRefresh: false
  };

  function isDetailsPage() {
    return /\/LeadManagement\/LeadDetails|\/ContactDetails|LeadID=/i.test(window.location.href);
  }

  function isLikelyLeadListingUrl() {
    if (/\/Account\/Login|\/Login|\/Logout|\/ForgotPassword/i.test(window.location.pathname)) {
      return false;
    }
    return /\/LeadManagement|\/SmartViews|\/LeadLists|\/report|\/Contacts|\/Search|\/Opportunity|\/Activity|LeadGrid|SmartView/i.test(
      window.location.href
    );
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
    return (
      !t ||
      t === '-' ||
      t === '--' ||
      t === '—' ||
      t === 'na' ||
      t === 'n/a' ||
      t === 'null' ||
      t === 'none' ||
      t === 'not available'
    );
  }

  function extractIndianPhone(text) {
    const raw = cleanText(text);
    if (!raw) return '';
    // Avoid matching 7-8 digit Contact Numbers like 6279424 or 9551883
    if (/^\d{1,9}$/.test(raw)) return '';
    const digitsOnly = raw.replace(/\D/g, '');
    if (digitsOnly.length === 12 && digitsOnly.startsWith('91')) {
      const ten = digitsOnly.slice(2);
      if (/^[6-9]\d{9}$/.test(ten)) return ten;
    }
    if (digitsOnly.length === 11 && digitsOnly.startsWith('0')) {
      const ten = digitsOnly.slice(1);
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

    const links = Array.from(el.querySelectorAll('a'));
    for (const a of links) {
      const id = extractLeadIdFromString(
        a.getAttribute('href') ||
          a.getAttribute('onclick') ||
          a.getAttribute('data-id') ||
          a.getAttribute('data-leadid') ||
          a.getAttribute('data-prospectid') ||
          ''
      );
      if (id) return id;
    }

    const inputs = Array.from(el.querySelectorAll('input[type="checkbox"], input[type="hidden"]'));
    for (const inp of inputs) {
      const id = extractLeadIdFromString(
        inp.value || inp.getAttribute('data-id') || inp.getAttribute('data-leadid') || inp.id || ''
      );
      if (id) return id;
    }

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

  function isIgnoredHeader(headerText) {
    const h = cleanText(headerText).toLowerCase();
    return (
      !h ||
      h === 'actions' ||
      h === 'action' ||
      h === 'select' ||
      h === 'select all' ||
      h === '#' ||
      h === 'sr no' ||
      h === 's.no' ||
      h === 'sno'
    );
  }

  function mapHeaderToField(headerText) {
    const h = cleanText(headerText)
      .toLowerCase()
      .replace(/[^a-z0-9\s_]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();

    if (!h || isIgnoredHeader(h)) return null;

    if (h === 'contact number' || h === 'lead number' || h === 'prospect auto id') return 'contact_number';
    if (h.includes('prospect') || h === 'lead id' || h === 'contact id') return 'prospect_id';
    if (
      h.includes('alternate phone') ||
      h.includes('alternate mobile') ||
      h.includes('other mobile') ||
      h.includes('other phone') ||
      h.includes('fathers phone') ||
      h.includes('father phone') ||
      h.includes('father mobile') ||
      h.includes('parent phone') ||
      h.includes('parent mobile')
    ) {
      return 'alternate_mobile';
    }
    if (h.includes('father') || h.includes('parent name') || h.includes('guardian')) return 'father_name';
    if (h === 'student name' || h.includes('student name')) return 'student_name';
    if (
      h.includes('contact name') ||
      h === 'lead name' ||
      h === 'full name' ||
      h === 'name' ||
      h.includes('first name')
    ) {
      return 'contact_name';
    }
    if (h.includes('email')) return 'email';
    if (
      h.includes('student phone') ||
      h === 'phone' ||
      h === 'phone number' ||
      h === 'mobile' ||
      h === 'mobile number' ||
      h.includes('whatsapp')
    ) {
      return 'phone';
    }
    if (h === 'stream' || h.includes('stream')) return 'stream';
    if (h.includes('current class') || h === 'class' || h === 'student class' || h === 'grade') return 'current_class';
    if (h === 'school' || h.includes('school name') || h.includes('current school')) return 'school_name';
    if (h.includes('utm_source') || h.includes('utm source')) return 'utm_source';
    if (h === 'course' || h.includes('course')) return 'course';
    if (h === 'address' || h.includes('street address')) return 'address';
    if (h === 'pincode' || h === 'pin code' || h === 'zip' || h === 'postal code') return 'pincode';
    if (h === 'city' || h === 'place' || h.includes('city')) return 'city';
    if (h === 'state' || h.includes('state')) return 'state';
    if (h.includes('contact origin') || h === 'origin') return 'contact_origin';
    if (h.includes('contact source') || h === 'lead source') return 'contact_source';
    if (h.includes('intent justification')) return 'intent_justification';
    if (h.includes('objection') && h.includes('concern')) return 'objection_concern';
    if (h.includes('call quality score')) return 'call_quality_score';
    if (h.includes('intent score')) return 'intent_score';
    if (h === 'intent') return 'intent';
    if (h === 'scholarship' || h.includes('scholarship')) return 'scholarship';
    if (h.includes('stage')) return 'contact_stage';
    if (h.includes('contact score') || h === 'lead score' || h === 'score') return 'contact_score';
    if (h.includes('owner')) return 'owner';
    if (h.includes('modified') || h.includes('last activity date') || h.includes('updated on')) return 'modified_on';
    if (h.includes('created')) return 'created_on';
    if (h.includes('campaign') || h === 'source') return 'source_campaign';

    return null;
  }

  function extractCellValue(cell, field) {
    if (!cell) return '';

    if (field === 'student_name' || field === 'contact_name') {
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

  function getAccessibleDocuments(rootDoc = document, visited = new Set()) {
    const docs = [];
    if (!rootDoc || visited.has(rootDoc)) return docs;
    visited.add(rootDoc);
    docs.push(rootDoc);

    const iframes = Array.from(rootDoc.querySelectorAll('iframe'));
    for (const iframe of iframes) {
      try {
        const subDoc = iframe.contentDocument;
        if (subDoc && subDoc.body) {
          docs.push(...getAccessibleDocuments(subDoc, visited));
        }
      } catch {
        // Cross-origin iframe — handled by its own all_frames content.js instance
      }
    }
    return docs;
  }

  function extractHeaderLabel(el) {
    if (!el) return '';
    // Avoid sort arrow icons / hidden helper text where possible
    const link = el.querySelector('a.t-link, a.k-link, .ag-header-cell-text, .header-text, span[title]');
    const raw =
      (link ? link.getAttribute('title') || link.innerText || link.textContent : '') ||
      el.getAttribute('aria-label') ||
      el.getAttribute('title') ||
      el.innerText ||
      el.textContent ||
      '';
    return cleanText(raw);
  }

  function collectHeadersInDoc(doc) {
    const headerEls = Array.from(
      doc.querySelectorAll(
        'th, [role="columnheader"], .ag-header-cell, .k-header, .t-header, .t-grid-header th, .k-grid-header th, .dataTables_scrollHead th, thead td'
      )
    );

    const seen = new Set();
    const headers = [];
    for (const el of headerEls) {
      if (seen.has(el)) continue;
      seen.add(el);

      const rect = el.getBoundingClientRect();
      if (rect.width < 10 || rect.height < 6) continue;

      const label = extractHeaderLabel(el);
      if (!label || isIgnoredHeader(label)) continue;

      const field = mapHeaderToField(label);
      headers.push({
        field,
        label,
        left: rect.left,
        right: rect.right,
        center: (rect.left + rect.right) / 2,
        top: rect.top
      });
    }
    return headers;
  }

  function matchHeaderByRect(cell, visibleHeaders) {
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
    if (best && bestOverlap >= Math.min(rect.width, best.right - best.left) * 0.25) {
      return best;
    }

    let nearest = null;
    let minDist = 65;
    for (const h of visibleHeaders) {
      const d = Math.abs(center - h.center);
      if (d < minDist) {
        minDist = d;
        nearest = h;
      }
    }
    return nearest;
  }

  function headerMetaListFromCells(thCells) {
    return thCells.map((th) => {
      const label = extractHeaderLabel(th);
      if (!label || isIgnoredHeader(label)) return null;
      return {
        field: mapHeaderToField(label),
        label
      };
    });
  }

  function getTableHeaderMeta(table) {
    if (!table) return [];

    // 1. Direct thead inside the same table
    const ownTh = Array.from(table.querySelectorAll('thead tr:last-child th, thead tr:last-child td'));
    if (ownTh.length >= 2) {
      return headerMetaListFromCells(ownTh);
    }

    const firstRowTh = Array.from(table.querySelectorAll('tr:first-child th'));
    if (firstRowTh.length >= 2) {
      return headerMetaListFromCells(firstRowTh);
    }

    // 2. Sibling header table inside Telerik (.t-grid), Kendo (.k-grid), DataTables, or split-scroll grids!
    const gridWrapper = table.closest(
      '.t-grid, .k-grid, .dataTables_wrapper, .lsq-grid, [id*="LeadGrid" i], [id*="Grid" i], [class*="grid-wrapper" i], [class*="grid-container" i]'
    ) || table.parentElement?.parentElement;

    if (gridWrapper) {
      const headerTables = Array.from(
        gridWrapper.querySelectorAll(
          '.t-grid-header table, .k-grid-header table, .dataTables_scrollHead table, [class*="grid-header" i] table, [class*="table-header" i] table'
        )
      );
      for (const hTable of headerTables) {
        if (hTable === table) continue;
        const ths = Array.from(hTable.querySelectorAll('thead tr:last-child th, tr:first-child th, th'));
        if (ths.length >= 2) {
          return headerMetaListFromCells(ths);
        }
      }
    }

    return [];
  }

  function assignFieldValue(mapped, field, label, val) {
    if (isEmptyDisplay(val)) return;

    if (field === 'phone') {
      if (!extractIndianPhone(mapped.phone || '')) {
        mapped.phone = val;
      }
      return;
    }

    if (field === 'alternate_mobile') {
      if (!extractIndianPhone(mapped.alternate_mobile || '')) {
        mapped.alternate_mobile = val;
      }
      return;
    }

    if (field === 'student_name') {
      if (isEmptyDisplay(mapped.student_name)) {
        mapped.student_name = val;
      }
      return;
    }

    if (field === 'contact_name') {
      if (isEmptyDisplay(mapped.contact_name)) {
        mapped.contact_name = val;
      }
      return;
    }

    if (field) {
      if (isEmptyDisplay(mapped[field])) {
        mapped[field] = val;
      }
      return;
    }

    // Unmapped visible column -> capture into extra_columns so no useful info is lost!
    if (label && !isIgnoredHeader(label) && val.length <= 300) {
      if (!mapped.extra_columns) mapped.extra_columns = {};
      if (!mapped.extra_columns[label]) {
        mapped.extra_columns[label] = val;
      }
    }
  }

  function inferFieldsFromRawRow(mapped, rawTexts) {
    // Fallback heuristics when a page has missing/unrecognized headers
    const dateCandidates = [];
    for (const raw of rawTexts) {
      if (isEmptyDisplay(raw)) continue;

      if (!mapped.stream && /^(jee|neet|foundation|boards?|commerce|arts|science|cuet|nda|iit[\s\-]?jee)$/i.test(raw)) {
        mapped.stream = raw;
        continue;
      }

      if (!mapped.current_class && /^(?:class\s*)?(?:[6-9]|1[0-3])(?:th|st|nd|rd)?(?:\s*pass)?$|^dropper$|^repeater$/i.test(raw)) {
        mapped.current_class = raw;
        continue;
      }

      if (FULL_DATE_TIME_REGEX.test(raw) && raw.length <= 32) {
        dateCandidates.push(raw);
      }
    }

    if (dateCandidates.length === 1 && !mapped.modified_on && !mapped.created_on) {
      mapped.modified_on = dateCandidates[0];
    } else if (dateCandidates.length >= 2) {
      if (!mapped.created_on) mapped.created_on = dateCandidates[0];
      if (!mapped.modified_on) mapped.modified_on = dateCandidates[dateCandidates.length - 1];
    }
  }

  function detectPageViewLabel() {
    if (isDetailsPage()) return 'Contact Details';

    // Check active Smart View tab first
    const activeTabSelectors = [
      '.smartview-tab.active',
      '.sv-tab.active',
      '[role="tab"][aria-selected="true"]',
      '.nav-tabs li.active a',
      '.k-tabstrip-items .k-state-active',
      '[class*="smartview" i] [class*="active" i]'
    ];
    for (const sel of activeTabSelectors) {
      const el = document.querySelector(sel);
      if (el) {
        const txt = cleanText(el.innerText || el.textContent || '')
          .replace(/\b\d{1,3}(?:,\d{3})+\b/g, '')
          .replace(/\bDetails\b/gi, '')
          .trim();
        if (txt && txt.length >= 2 && txt.length <= 60) {
          return /SmartViews/i.test(window.location.href) ? `Smart Views · ${txt}` : txt;
        }
      }
    }

    if (/SmartViews/i.test(window.location.href)) return 'Smart Views';
    if (/LeadLists/i.test(window.location.href)) return 'Lead Lists';
    if (/\/report/i.test(window.location.href)) return 'Reports';
    if (/\/LeadManagement/i.test(window.location.href)) return 'Manage Contacts';

    const h1 = document.querySelector('h1, h2, .page-title, .heading');
    const heading = cleanText(h1?.innerText || h1?.textContent || '');
    if (heading && heading.length <= 60) return heading;

    return 'LeadSquared';
  }

  // ---- Visual Y-Band Row Merger + Sibling-Header Index Mapper + Phone-Row Fallback ----
  function extractLeadsFromDocument(doc) {
    const visibleHeaders = collectHeadersInDoc(doc);
    const pageView = detectPageViewLabel();

    const rowElements = [
      ...Array.from(doc.querySelectorAll('tbody tr, table tr')).filter(
        (tr) => !tr.querySelector('th') && tr.querySelectorAll('td').length > 0
      ),
      ...Array.from(doc.querySelectorAll('[role="row"], .ag-row')).filter(
        (el) => !el.matches('tr') && !el.querySelector('[role="columnheader"], .ag-header-cell')
      )
    ];

    if (rowElements.length === 0) return [];

    // Group rows sitting on the same horizontal band (handles split locked-left + scrollable-right tables & wrapped multi-line rows!)
    const rowGroups = [];
    for (const el of rowElements) {
      const rect = el.getBoundingClientRect();
      if (rect.height < 10 || rect.width < 20) continue;

      let group = rowGroups.find((g) => {
        const overlap = Math.min(rect.bottom, g.bottom) - Math.max(rect.top, g.top);
        return overlap >= 6 || Math.abs(rect.top - g.top) <= 12;
      });
      if (!group) {
        group = { top: rect.top, bottom: rect.bottom, elements: [] };
        rowGroups.push(group);
      } else {
        group.top = Math.min(group.top, rect.top);
        group.bottom = Math.max(group.bottom, rect.bottom);
      }
      if (!group.elements.includes(el)) {
        group.elements.push(el);
      }
    }

    // Sort groups top-to-bottom so page order is preserved accurately
    rowGroups.sort((a, b) => a.top - b.top);

    const leads = [];

    for (const group of rowGroups) {
      const mapped = { page_view: pageView, extra_columns: {} };
      const rawTexts = [];
      let foundLeadId = '';
      let foundDetailHref = '';

      for (const rowEl of group.elements) {
        const table = rowEl.closest('table');
        const tableHeaderMeta = table ? getTableHeaderMeta(table) : [];

        const cells = rowEl.matches('tr')
          ? Array.from(rowEl.querySelectorAll('td'))
          : Array.from(rowEl.querySelectorAll('[role="gridcell"], [role="cell"], .ag-cell'));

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

        const hasHeaderMatch = tableHeaderMeta.length > 0 && tableHeaderMeta.some(Boolean);
        // Handle slight offset if header table omits/includes a leading checkbox column
        let idxOffset = 0;
        if (hasHeaderMatch && tableHeaderMeta.length !== cells.length) {
          const firstCellHasCheckbox = Boolean(cells[0]?.querySelector('input[type="checkbox"]'));
          if (firstCellHasCheckbox && tableHeaderMeta.length === cells.length - 1) {
            idxOffset = -1;
          }
        }
        const useIndexMap =
          hasHeaderMatch &&
          (tableHeaderMeta.length === cells.length || idxOffset === -1);

        cells.forEach((cell, idx) => {
          const raw = cleanText(cell.innerText || cell.textContent || '');
          rawTexts.push(raw);

          let headerMeta = null;
          if (useIndexMap) {
            const mappedIdx = idx + idxOffset;
            if (mappedIdx >= 0 && mappedIdx < tableHeaderMeta.length) {
              headerMeta = tableHeaderMeta[mappedIdx];
            }
          }
          if (!headerMeta && visibleHeaders.length > 0) {
            headerMeta = matchHeaderByRect(cell, visibleHeaders);
          }

          if (!headerMeta) return;

          const val = extractCellValue(cell, headerMeta.field);
          assignFieldValue(mapped, headerMeta.field, headerMeta.label, val);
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

      // Prefer Student Name if present, else Contact Name
      if (isEmptyDisplay(mapped.student_name) && !isEmptyDisplay(mapped.contact_name)) {
        mapped.student_name = mapped.contact_name;
      }

      // If student_name is still blank, scan the leftmost cell(s) of the row group for a contact name link/text
      if (isEmptyDisplay(mapped.student_name)) {
        for (const rowEl of group.elements) {
          const candidate = extractNameFromElement(rowEl);
          if (
            candidate &&
            !/^(agra center|prospect|under counselling|jee|neet|direct|facebook|google|influencer|actions?)$/i.test(
              candidate
            )
          ) {
            mapped.student_name = candidate;
            break;
          }
        }
      }

      // Promote alternate phone if primary phone is blank
      if (!extractIndianPhone(mapped.phone || '') && extractIndianPhone(mapped.alternate_mobile || '')) {
        mapped.phone = mapped.alternate_mobile;
        mapped.alternate_mobile = '';
      }

      // Apply fallback inference if headers were missing on a custom view
      if (visibleHeaders.length === 0 || (!mapped.modified_on && !mapped.created_on)) {
        inferFieldsFromRawRow(mapped, rawTexts);
      }

      const lead = finalizeLead(mapped, rawTexts);
      if (lead) leads.push(lead);
    }

    return leads;
  }

  // ---- Direct parser for Contact Details page (/LeadManagement/LeadDetails?LeadID=...) ----
  function parseDetailsDocument(doc, pageUrl) {
    const mapped = { page_view: 'Contact Details', extra_columns: {} };
    const leadId = extractLeadIdFromString(pageUrl);
    if (leadId) mapped.prospect_id = leadId;

    const rows = Array.from(
      doc.querySelectorAll('tr, .property-row, .lead-property-row, [class*="detail-row"], [class*="field-row"]')
    );
    for (const row of rows) {
      const cells = row.matches('tr')
        ? Array.from(row.querySelectorAll('th, td'))
        : Array.from(row.children);
      if (cells.length < 2) continue;

      const labelText = cleanText(cells[0].innerText || cells[0].textContent || '').replace(/:$/, '');
      const valueText = cleanText(cells[1].innerText || cells[1].textContent || '');
      if (!labelText || labelText.length > 60 || isEmptyDisplay(valueText)) continue;

      const field = mapHeaderToField(labelText);
      assignFieldValue(mapped, field, labelText, valueText);
    }

    if (isEmptyDisplay(mapped.student_name) && !isEmptyDisplay(mapped.contact_name)) {
      mapped.student_name = mapped.contact_name;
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
      const nameEl = doc.querySelector(
        '.lead-name, .contact-name, [class*="vcard"] h1, [class*="vcard"] h2, [class*="vcard"] h3, #leadName, .lsq-lead-name'
      );
      const nameVal = cleanName(nameEl?.innerText || nameEl?.textContent || '');
      if (nameVal) mapped.student_name = nameVal;
    }

    if (!mapped.contact_stage) {
      const stageEl = doc.querySelector(
        '.lead-stage, .contact-stage, [class*="vcard"] em, [class*="vcard"] i, #leadStage'
      );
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
      mapped.alternate_mobile =
        mapped.alternate_mobile || extractIndianPhone(extractJsonStr(['mx_Alternate_Phone_Number', 'Mobile']));
      mapped.father_name = mapped.father_name || extractJsonStr(['mx_Fathers_Name', 'mx_Father_Name']);
      mapped.stream = mapped.stream || extractJsonStr(['mx_Stream']);
      mapped.current_class = mapped.current_class || extractJsonStr(['mx_Current_Class', 'mx_Class']);
      mapped.course = mapped.course || extractJsonStr(['mx_Course', 'mx_Course_Name']);
      mapped.city = mapped.city || extractJsonStr(['mx_City', 'mx_Place', 'City']);
      mapped.state = mapped.state || extractJsonStr(['mx_State', 'State']);
      mapped.contact_stage = mapped.contact_stage || extractJsonStr(['ProspectStage']);
      mapped.contact_score = mapped.contact_score || extractJsonNum(['Score']);
      mapped.contact_origin = mapped.contact_origin || extractJsonStr(['Origin']);
      mapped.contact_source = mapped.contact_source || extractJsonStr(['Source']);
      mapped.utm_source = mapped.utm_source || extractJsonStr(['mx_utm_source', 'SourceMedium']);
      mapped.intent = mapped.intent || extractJsonStr(['mx_Intent']);
      mapped.intent_score =
        mapped.intent_score || extractJsonStr(['mx_Intent_Score_ZipAI']) || extractJsonNum(['mx_Intent_Score_ZipAI']);
      mapped.call_quality_score =
        mapped.call_quality_score ||
        extractJsonStr(['mx_Call_Quality_Score_ZipAI']) ||
        extractJsonNum(['mx_Call_Quality_Score_ZipAI']);
      mapped.intent_justification = mapped.intent_justification || extractJsonStr(['mx_Intent_Justification_ZipAI']);
      mapped.objection_concern = mapped.objection_concern || extractJsonStr(['mx_Objection_Concern_ZipAI']);
      mapped.scholarship = mapped.scholarship || extractJsonStr(['mx_Scholarship']);
      mapped.owner = mapped.owner || extractJsonStr(['OwnerIdName', 'OwnerName']);
      mapped.school_name = mapped.school_name || extractJsonStr(['mx_School_Name', 'mx_School', 'mx_Current_School']);
      mapped.address = mapped.address || extractJsonStr(['mx_Address', 'Address1', 'Address']);
      mapped.pincode = mapped.pincode || extractJsonStr(['mx_Pin_Code', 'mx_Pincode', 'mx_Zip', 'Zip']);
      mapped.source_campaign = mapped.source_campaign || extractJsonStr(['SourceCampaign', 'SourceContent']);
      mapped.created_on = mapped.created_on || extractJsonStr(['CreatedOn']);
      mapped.modified_on =
        mapped.modified_on || extractJsonStr(['ModifiedOn', 'LastModifiedOn', 'ProspectActivityDate_Max']);

      // Automatically capture ANY other non-empty mx_* custom fields from LeadSquared's embedded JSON!
      const handledMxKeys = new Set([
        'mx_student_phone_number',
        'mx_alternate_phone_number',
        'mx_fathers_name',
        'mx_father_name',
        'mx_stream',
        'mx_current_class',
        'mx_class',
        'mx_course',
        'mx_course_name',
        'mx_city',
        'mx_place',
        'mx_state',
        'mx_utm_source',
        'mx_intent',
        'mx_intent_score_zipai',
        'mx_call_quality_score_zipai',
        'mx_intent_justification_zipai',
        'mx_objection_concern_zipai',
        'mx_scholarship',
        'mx_school_name',
        'mx_school',
        'mx_current_school',
        'mx_address',
        'mx_pin_code',
        'mx_pincode',
        'mx_zip'
      ]);
      const mxRegex = /["'](mx_[A-Za-z0-9_]{2,60})["']\s*:\s*["']([^"'\\]{1,280})["']/g;
      let mxMatch;
      let mxCaptured = 0;
      while ((mxMatch = mxRegex.exec(scripts)) !== null && mxCaptured < 60) {
        const rawKey = mxMatch[1];
        const lowerKey = rawKey.toLowerCase();
        if (handledMxKeys.has(lowerKey)) continue;
        if (/(?:id|guid|uuid|token|hash|url|json|html|script|password|secret|flag)$/i.test(lowerKey)) continue;
        const val = cleanText(mxMatch[2].replace(/\\n/g, ' ').replace(/\\u0026/g, '&'));
        if (isEmptyDisplay(val) || UUID_REGEX.test(val) || /^(true|false)$/i.test(val)) continue;
        const prettyLabel = rawKey
          .replace(/^mx_/i, '')
          .replace(/_/g, ' ')
          .replace(/\s+/g, ' ')
          .trim();
        if (prettyLabel && !mapped.extra_columns[prettyLabel]) {
          mapped.extra_columns[prettyLabel] = val;
          mxCaptured++;
        }
      }
    }

    const activityNodes = Array.from(
      doc.querySelectorAll('.activity-item, .timeline-item, [class*="activity-row"], [class*="activity-card"]')
    );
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

  function sanitizeExtraColumns(extra) {
    if (!extra || typeof extra !== 'object') return {};
    const out = {};
    let count = 0;
    for (const [k, v] of Object.entries(extra)) {
      if (count >= 80) break;
      const key = cleanText(k).slice(0, 80);
      const val = cleanText(v).slice(0, 300);
      if (!key || isEmptyDisplay(val) || isIgnoredHeader(key)) continue;
      out[key] = val;
      count++;
    }
    return out;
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

    if (!phone) {
      // If this is clearly a real contact row (has prospect_id or contact_number), report it as invalid-phone
      // so the CRM logs it under "Skipped Contacts (Missing / Invalid Phone)" instead of vanishing silently.
      const hasRealIdentity = Boolean(cleanText(mapped.prospect_id || '') || cleanText(mapped.contact_number || ''));
      const rawName = cleanName(mapped.student_name || mapped.contact_name || '');
      if (hasRealIdentity && rawName) {
        return {
          prospect_id: cleanText(mapped.prospect_id || '') || `lsq_contact:${cleanText(mapped.contact_number || '')}`,
          contact_number: cleanText(mapped.contact_number || ''),
          student_name: rawName,
          phone: cleanText(mapped.phone || ''),
          _invalid_phone: true
        };
      }
      return null;
    }

    let studentName = cleanName(mapped.student_name || mapped.contact_name || '');
    if (
      !studentName &&
      mapped.prospect_id &&
      !UUID_REGEX.test(mapped.prospect_id) &&
      !mapped.prospect_id.startsWith('lsq_contact:')
    ) {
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
      student_name: studentName || 'Central Team Lead',
      father_name: cleanText(mapped.father_name || ''),
      email,
      phone,
      alternate_mobile: extractIndianPhone(mapped.alternate_mobile || ''),
      address: cleanText(mapped.address || ''),
      pincode: cleanText(mapped.pincode || ''),
      city: cleanText(mapped.city || ''),
      state: cleanText(mapped.state || ''),
      school_name: cleanText(mapped.school_name || ''),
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
      page_view: cleanText(mapped.page_view || ''),
      extra_columns: sanitizeExtraColumns(mapped.extra_columns),
      recent_notes: Array.isArray(mapped.recent_notes) ? mapped.recent_notes : [],
      _detail_url: mapped._detail_url || ''
    };
  }

  function mergeEnrichment(baseLead, enriched) {
    if (!enriched) return baseLead;
    const merged = {
      ...baseLead,
      extra_columns: { ...(enriched.extra_columns || {}), ...(baseLead.extra_columns || {}) }
    };
    for (const [k, v] of Object.entries(enriched)) {
      if (k === '_detail_url' || k === 'phone' || k === 'extra_columns' || k === 'page_view') continue;
      if (Array.isArray(v)) {
        if ((!merged[k] || merged[k].length === 0) && v.length > 0) merged[k] = v;
        continue;
      }
      const isPlaceholder =
        k === 'student_name' &&
        (!merged[k] ||
          merged[k] === 'LeadSquared Lead' ||
          merged[k] === 'Central Team Lead' ||
          merged[k].toLowerCase() === 'student');
      if ((isPlaceholder || isEmptyDisplay(merged[k])) && !isEmptyDisplay(v)) {
        merged[k] = v;
      }
    }
    return merged;
  }

  function applyCachedEnrichment(leads) {
    return leads.map((lead) => {
      const cacheKey = `${ENRICH_CACHE_PREFIX}${lead.prospect_id || lead.phone}`;
      try {
        const cachedRaw = sessionStorage.getItem(cacheKey);
        if (cachedRaw) {
          return mergeEnrichment(lead, JSON.parse(cachedRaw));
        }
      } catch {
        // ignore storage errors
      }
      return lead;
    });
  }

  async function sendLeadsInChunks(leads, chunkSize = 100, progressPrefix = 'Sending') {
    const totals = {
      received: 0,
      created: 0,
      updated: 0,
      existing_noted: 0,
      already_synced: 0,
      invalid: 0
    };
    let lastResponse = null;

    for (let i = 0; i < leads.length; i += chunkSize) {
      if (stopRequested) {
        return {
          success: true,
          stopped: true,
          message: `Sync stopped (${totals.received}/${leads.length} sent).`,
          summary: totals
        };
      }

      const chunk = leads.slice(i, i + chunkSize).map(({ _detail_url, _invalid_phone, ...clean }) => clean);
      const sentSoFar = Math.min(i + chunk.length, leads.length);
      if (progressPrefix) {
        setPillStatus(`${progressPrefix} ${sentSoFar}/${leads.length} leads to CRM...`, 'busy');
      }

      const response = await chrome.runtime.sendMessage({
        type: 'LSQ_SYNC_LEADS',
        payload: {
          leads: chunk,
          sourceUrl: window.location.href,
          syncedBy: detectLoggedInLabel()
        }
      });

      if (!response?.success) {
        return response || { success: false, message: 'CRM sync failed.' };
      }

      lastResponse = response;
      const s = response.summary || {};
      totals.received += s.received || chunk.length;
      totals.created += s.created || 0;
      totals.updated += s.updated || 0;
      totals.existing_noted += s.existing_noted || 0;
      totals.already_synced += s.already_synced || 0;
      totals.invalid += s.invalid || 0;
    }

    const parts = [];
    if (totals.created) parts.push(`${totals.created} new`);
    if (totals.updated) parts.push(`${totals.updated} updated`);
    if (totals.existing_noted) parts.push(`${totals.existing_noted} noted`);
    if (totals.already_synced) parts.push(`${totals.already_synced} up to date`);

    return {
      success: true,
      message: parts.length > 0 ? `Synced ${leads.length} leads: ${parts.join(', ')}.` : lastResponse?.message || 'Sync complete.',
      summary: totals
    };
  }

  async function fetchOneDetail(lead, parser) {
    const detailUrl = lead._detail_url;
    if (!detailUrl) return null;

    const cacheKey = `${ENRICH_CACHE_PREFIX}${lead.prospect_id || lead.phone}`;
    try {
      const cachedRaw = sessionStorage.getItem(cacheKey);
      if (cachedRaw) return null; // already cached & sent in phase 1
    } catch {
      // ignore
    }

    try {
      const res = await fetch(detailUrl, {
        credentials: 'same-origin',
        signal: activeAbortController ? activeAbortController.signal : undefined
      });
      if (!res.ok) return null;
      const html = await res.text();
      const doc = parser.parseFromString(html, 'text/html');
      const parsed = parseDetailsDocument(doc, detailUrl);
      if (!parsed) return null;
      delete parsed._detail_url;
      try {
        sessionStorage.setItem(cacheKey, JSON.stringify(parsed));
      } catch {
        // ignore quota
      }
      return mergeEnrichment(lead, parsed);
    } catch {
      return null;
    }
  }

  async function enrichLeadsInBackground(rawLeads, generation) {
    const candidates = rawLeads.filter((l) => {
      if (!l._detail_url) return false;
      const cacheKey = `${ENRICH_CACHE_PREFIX}${l.prospect_id || l.phone}`;
      try {
        return !sessionStorage.getItem(cacheKey);
      } catch {
        return true;
      }
    });

    if (candidates.length === 0) return;

    isEnriching = true;
    activeAbortController = new AbortController();
    updateStopButtonVisibility();

    const parser = new DOMParser();
    const total = candidates.length;
    const concurrency = 4;
    const flushEvery = 25;
    let processed = 0;
    let pendingBatch = [];
    let totalEnriched = 0;

    try {
      for (let i = 0; i < candidates.length; i += concurrency) {
        if (generation !== enrichGeneration || stopRequested) return;

        const slice = candidates.slice(i, i + concurrency);
        const settled = await Promise.all(slice.map((lead) => fetchOneDetail(lead, parser)));

        if (generation !== enrichGeneration || stopRequested) return;

        processed += slice.length;
        for (const item of settled) {
          if (item) {
            pendingBatch.push(item);
            totalEnriched++;
          }
        }

        if (!isSyncing) {
          setPillStatus(
            `v${EXT_VERSION} · ${rawLeads.length} synced · full details ${processed}/${total}...`,
            'busy'
          );
        }

        if (pendingBatch.length >= flushEvery || i + concurrency >= candidates.length) {
          if (pendingBatch.length > 0 && !stopRequested) {
            const toSend = pendingBatch;
            pendingBatch = [];
            await sendLeadsInChunks(toSend, 50, '');
          }
        }

        await new Promise((r) => setTimeout(r, 80));
      }

      if (generation === enrichGeneration && !isSyncing && !stopRequested) {
        setPillStatus(
          `v${EXT_VERSION} · All ${rawLeads.length} leads synced${totalEnriched > 0 ? ` (+${totalEnriched} full details)` : ''}`,
          'success'
        );
      }
    } finally {
      if (generation === enrichGeneration) {
        isEnriching = false;
        activeAbortController = null;
        updateStopButtonVisibility();
      }
    }
  }

  function extractVisibleLeads() {
    if (isDetailsPage()) {
      const detailLead = parseDetailsDocument(document, window.location.href);
      return detailLead ? [detailLead] : [];
    }

    const docs = getAccessibleDocuments(document);
    const unique = new Map();

    for (const doc of docs) {
      const leads = extractLeadsFromDocument(doc);
      for (const lead of leads) {
        if (lead._invalid_phone) {
          const invalidKey = `invalid:${lead.prospect_id || lead.student_name}`;
          if (!unique.has(invalidKey)) {
            unique.set(invalidKey, lead);
          }
          continue;
        }
        if (!lead.phone) continue;
        if (!unique.has(lead.phone)) {
          unique.set(lead.phone, lead);
        } else {
          // Merge extra columns/fields if same phone appeared in split frame/doc
          unique.set(lead.phone, mergeEnrichment(unique.get(lead.phone), lead));
        }
      }
    }

    return Array.from(unique.values());
  }

  function findNextPageButton() {
    const docs = getAccessibleDocuments(document);
    for (const doc of docs) {
      const candidates = [
        ...Array.from(
          doc.querySelectorAll(
            'a[title*="Next" i], button[title*="Next" i], li.next a, .t-arrow-next, .k-pager-nav[title*="next" i], .k-i-arrow-e, .pagination-next a, [aria-label*="Next" i], [class*="pagination" i] [class*="next" i]'
          )
        ),
        ...Array.from(doc.querySelectorAll('.pagination a, .pagination button, .pager button, .pager a, .t-pager a')).filter(
          (el) => {
            const txt = cleanText(el.innerText || el.textContent || '');
            return txt === '>' || txt === '›' || txt.toLowerCase() === 'next';
          }
        )
      ];

      for (const el of candidates) {
        if (!el) continue;
        const clickable = el.closest('a, button, [role="button"]') || el;
        const li = clickable.closest('li');
        const isDisabled =
          clickable.disabled ||
          clickable.getAttribute('aria-disabled') === 'true' ||
          clickable.classList.contains('disabled') ||
          clickable.classList.contains('t-state-disabled') ||
          clickable.classList.contains('k-state-disabled') ||
          li?.classList.contains('disabled');
        const style = window.getComputedStyle(clickable);
        const isVisible = style.display !== 'none' && style.visibility !== 'hidden';
        if (!isDisabled && isVisible) {
          return clickable;
        }
      }
    }
    return null;
  }

  function detectLoggedInLabel() {
    return `Central Team (${detectPageViewLabel()})`;
  }

  function computeFingerprint(leads) {
    return leads
      .map((l) => {
        const extraKeys = Object.keys(l.extra_columns || {}).sort().map((k) => `${k}:${l.extra_columns[k]}`).join(',');
        return `${l.phone}|${l.student_name}|${l.prospect_id}|${l.contact_number}|${l.stream}|${l.current_class}|${l.course}|${l.city}|${l.contact_source}|${l.utm_source}|${l.contact_stage}|${l.contact_score}|${l.modified_on}|${extraKeys}`;
      })
      .join(';');
  }

  function maybeClickRefreshButton() {
    const docs = getAccessibleDocuments(document);
    const selectors = [
      'button[title*="Refresh" i]',
      'a[title*="Refresh" i]',
      '[aria-label*="Refresh" i]',
      '.fa-refresh',
      '.icon-refresh',
      '.t-refresh',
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
  let stopBtnEl = null;

  function updateStopButtonVisibility() {
    if (!stopBtnEl) return;
    const active = isSyncing || isAllPagesSyncing || isEnriching;
    stopBtnEl.style.display = active ? 'inline-flex' : 'none';
  }

  function requestStopSync() {
    stopRequested = true;
    enrichGeneration++;
    isEnriching = false;
    isAllPagesSyncing = false;
    if (activeAbortController) {
      try {
        activeAbortController.abort();
      } catch {
        // ignore
      }
      activeAbortController = null;
    }
    chrome.runtime.sendMessage({
      type: 'LSQ_SET_JOB_STATE',
      patch: { active: false, message: 'Sync stopped by user.' }
    }).catch(() => {});
    updateStopButtonVisibility();
    setPillStatus(`v${EXT_VERSION} · Sync stopped`, 'neutral');
    return { success: true, stopped: true, message: 'Sync stopped.' };
  }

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
    statusEl.textContent = `Central Team Sync v${EXT_VERSION} ready`;
    Object.assign(statusEl.style, {
      maxWidth: '400px',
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
      background: '#d97706',
      color: '#ffffff',
      fontWeight: '600',
      fontSize: '12px',
      cursor: 'pointer'
    });

    syncBtnEl.addEventListener('click', () => {
      runSync({ force: true, source: 'manual' });
    });

    stopBtnEl = document.createElement('button');
    stopBtnEl.type = 'button';
    stopBtnEl.textContent = 'Stop';
    Object.assign(stopBtnEl.style, {
      display: 'none',
      alignItems: 'center',
      border: 'none',
      borderRadius: '999px',
      padding: '5px 10px',
      background: '#dc2626',
      color: '#ffffff',
      fontWeight: '600',
      fontSize: '12px',
      cursor: 'pointer'
    });

    stopBtnEl.addEventListener('click', () => {
      requestStopSync();
    });

    pillEl.appendChild(statusEl);
    pillEl.appendChild(syncBtnEl);
    pillEl.appendChild(stopBtnEl);
    document.body.appendChild(pillEl);
    updateStopButtonVisibility();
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
      pillEl.style.borderColor = '#f59e0b';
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

    stopRequested = false;
    isSyncing = true;
    const myGeneration = ++enrichGeneration;
    ensurePill();
    updateStopButtonVisibility();
    if (syncBtnEl) {
      syncBtnEl.disabled = true;
      syncBtnEl.textContent = 'Syncing...';
    }

    try {
      // Phase 1: Immediately push ALL visible leads (50, 100, 200, 300+) in chunks of 100!
      const preparedLeads = isDetailsPage() ? rawLeads : applyCachedEnrichment(rawLeads);
      const response = await sendLeadsInChunks(preparedLeads, 100, 'Syncing');

      if (response?.stopped) {
        setPillStatus(`v${EXT_VERSION} · ${response.message}`, 'neutral');
      } else if (response?.success) {
        lastFingerprint = preFingerprint;
        const s = response.summary || {};
        const bits = [];
        if (s.created) bits.push(`+${s.created} new`);
        if (s.updated) bits.push(`${s.updated} updated`);
        if (s.existing_noted) bits.push(`${s.existing_noted} noted`);
        if (bits.length === 0) bits.push(`${preparedLeads.length} up to date`);
        setPillStatus(`v${EXT_VERSION} Synced ${preparedLeads.length} leads (${bits.join(', ')})`, 'success');

        // Phase 2: Non-blocking background enrichment for ALL leads (no 30 cap!) on single-page syncs
        if (!isDetailsPage() && source !== 'all-pages' && !stopRequested) {
          setTimeout(() => {
            if (!stopRequested) {
              enrichLeadsInBackground(preparedLeads, myGeneration);
            }
          }, 200);
        }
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
      updateStopButtonVisibility();
      if (syncBtnEl) {
        syncBtnEl.disabled = false;
        syncBtnEl.textContent = isDetailsPage() ? 'Sync Contact to CRM' : 'Sync to CRM';
      }
    }
  }

  async function runSyncAllPages({ resumeFromJob = null } = {}) {
    if (isDetailsPage()) {
      return runSync({ force: true, source: 'all-pages' });
    }

    if (isAllPagesSyncing) {
      return { success: true, message: 'All-pages sync is already running in background.' };
    }

    // If a single-page sync is currently finishing, wait cleanly for up to 15s instead of failing!
    for (let wait = 0; wait < 30 && isSyncing; wait++) {
      await new Promise((r) => setTimeout(r, 500));
    }

    stopRequested = false;
    isAllPagesSyncing = true;
    enrichGeneration++; // pause any background detail enrichment while paging through all pages
    updateStopButtonVisibility();

    const isFreshManualRun = !resumeFromJob;
    let pagesDone = isFreshManualRun ? 0 : (resumeFromJob?.page || 0);
    let totalSynced = isFreshManualRun ? 0 : (resumeFromJob?.totalSynced || 0);
    let totalCreated = isFreshManualRun ? 0 : (resumeFromJob?.created || 0);
    let totalUpdated = isFreshManualRun ? 0 : (resumeFromJob?.updated || 0);
    let totalNoted = isFreshManualRun ? 0 : (resumeFromJob?.existingNoted || 0);
    let totalEnrolled = isFreshManualRun ? 0 : (resumeFromJob?.enrolledNoted || 0);
    let totalAlreadySynced = isFreshManualRun ? 0 : (resumeFromJob?.alreadySynced || 0);
    let totalInvalid = isFreshManualRun ? 0 : (resumeFromJob?.invalid || 0);
    const seenFingerprints = new Set();

    const saveProgress = (active, message) => {
      chrome.runtime.sendMessage({
        type: 'LSQ_SET_JOB_STATE',
        patch: {
          active,
          page: pagesDone,
          totalSynced,
          created: totalCreated,
          updated: totalUpdated,
          existingNoted: totalNoted,
          enrolledNoted: totalEnrolled,
          alreadySynced: totalAlreadySynced,
          invalid: totalInvalid,
          message,
          startedAt: resumeFromJob?.startedAt || new Date().toISOString()
        }
      }).catch(() => {});
    };

    saveProgress(true, 'Starting background all-pages sync...');

    try {
      while (pagesDone < 250) {
        if (stopRequested) break;

        // Wait briefly if page is still loading leads after navigation/tab switch
        let currentLeads = extractVisibleLeads();
        for (let wait = 0; wait < 20 && currentLeads.length === 0 && !stopRequested; wait++) {
          await new Promise((r) => setTimeout(r, 500));
          currentLeads = extractVisibleLeads();
        }

        if (stopRequested || currentLeads.length === 0) break;

        const fp = computeFingerprint(currentLeads);
        if (seenFingerprints.has(fp)) break;
        seenFingerprints.add(fp);

        const pageNum = pagesDone + 1;
        const busyText = `Page ${pageNum}: syncing ${currentLeads.length} leads (${totalSynced} done so far)...`;
        setPillStatus(`v${EXT_VERSION} · ${busyText}`, 'busy');
        saveProgress(true, busyText);

        const res = await runSync({ force: true, source: 'all-pages' });
        if (stopRequested || res?.stopped) break;
        if (!res?.success) {
          // Retry once after 2 seconds on transient network hiccup instead of aborting the whole job!
          await new Promise((r) => setTimeout(r, 2000));
          if (stopRequested) break;
          const retry = await runSync({ force: true, source: 'all-pages' });
          if (stopRequested || retry?.stopped) break;
          if (!retry?.success) {
            saveProgress(false, retry?.message || 'Sync paused due to error.');
            return retry;
          }
          Object.assign(res || {}, retry);
        }

        const s = res.summary || {};
        totalSynced += currentLeads.length;
        totalCreated += s.created || 0;
        totalUpdated += s.updated || 0;
        totalNoted += s.existing_noted || 0;
        totalEnrolled += s.enrolled_noted || 0;
        totalAlreadySynced += s.already_synced || 0;
        totalInvalid += s.invalid || 0;
        pagesDone = pageNum;

        saveProgress(
          true,
          `Page ${pagesDone} done · ${totalSynced} leads processed (+${totalCreated} new, ${totalUpdated} updated, ${totalEnrolled} students)`
        );

        if (stopRequested) break;

        const nextBtn = findNextPageButton();
        if (!nextBtn) break;

        nextBtn.click();
        let changed = false;
        // Patient wait up to 30 seconds (with 1 automatic Next-click retry at 12s if AJAX stalled)
        for (let wait = 0; wait < 60; wait++) {
          if (stopRequested) break;
          await new Promise((r) => setTimeout(r, 500));
          const nextLeads = extractVisibleLeads();
          const nextFp = computeFingerprint(nextLeads);
          if (nextLeads.length > 0 && nextFp && nextFp !== fp) {
            changed = true;
            break;
          }
          if (wait === 24) {
            const retryNext = findNextPageButton();
            if (retryNext) retryNext.click();
          }
        }
        if (!changed || stopRequested) break;
      }

      const summaryParts = [];
      if (totalCreated) summaryParts.push(`+${totalCreated} new`);
      if (totalUpdated) summaryParts.push(`${totalUpdated} updated`);
      if (totalNoted) summaryParts.push(`${totalNoted} in CRM`);
      if (totalEnrolled) summaryParts.push(`${totalEnrolled} already students`);
      if (summaryParts.length === 0) summaryParts.push(`${totalSynced} up to date`);

      const msg = stopRequested
        ? `Stopped after ${pagesDone} page(s) (${totalSynced} leads): ${summaryParts.join(', ')}.`
        : `Completed ${pagesDone} page(s) (${totalSynced} leads): ${summaryParts.join(', ')}.`;

      saveProgress(false, msg);
      setPillStatus(`v${EXT_VERSION} · ${msg}`, stopRequested ? 'neutral' : 'success');
      return { success: true, stopped: stopRequested, message: msg };
    } finally {
      isAllPagesSyncing = false;
      updateStopButtonVisibility();
    }
  }

  function scheduleBootstrapScan() {
    if (bootstrapTimer) {
      clearInterval(bootstrapTimer);
      bootstrapTimer = null;
    }
    bootstrapAttempts = 0;
    bootstrapTimer = setInterval(() => {
      bootstrapAttempts++;
      const leads = extractVisibleLeads();
      if (leads.length > 0) {
        clearInterval(bootstrapTimer);
        bootstrapTimer = null;
        notifyParentThatChildHasLeads();
        ensurePill();
        if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey && !isAllPagesSyncing) {
          runSync({ force: false, source: 'bootstrap' });
        } else if (!isAllPagesSyncing) {
          setPillStatus(formatReadyLabel(leads));
        }
        return;
      }
      if (bootstrapAttempts >= 15) {
        clearInterval(bootstrapTimer);
        bootstrapTimer = null;
      }
    }, 1500);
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
    } else {
      if (IS_TOP_FRAME && isLikelyLeadListingUrl() && !childFrameHasLeads) {
        ensurePill();
        setPillStatus(`v${EXT_VERSION} · Waiting for leads table...`);
      }
      scheduleBootstrapScan();
    }

    if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey) {
      if (!isDetailsPage()) {
        const minutes = Math.max(1, Number(cachedConfig.intervalMinutes) || 5);
        autoTimer = setInterval(() => {
          if (isAllPagesSyncing || isSyncing) return;
          if (extractVisibleLeads().length === 0) return;
          if (cachedConfig.autoClickRefresh) {
            maybeClickRefreshButton();
            setTimeout(() => {
              if (!isAllPagesSyncing) runSync({ force: false, source: 'interval' });
            }, 3500);
          } else {
            runSync({ force: false, source: 'interval' });
          }
        }, minutes * 60 * 1000);
      }

      // Check if an all-pages background job was active recently (< 15 min) before reload and auto-resume!
      try {
        const job = await chrome.runtime.sendMessage({ type: 'LSQ_GET_JOB_STATE' });
        const ageMs = job?.updatedAt ? Date.now() - new Date(job.updatedAt).getTime() : Infinity;
        if (job?.active && ageMs < 15 * 60 * 1000 && !isDetailsPage()) {
          setTimeout(() => runSyncAllPages({ resumeFromJob: job }), 1500);
          return;
        }
      } catch {
        // ignore
      }

      if (leadsOnPage.length > 0 && !isAllPagesSyncing) {
        setTimeout(() => {
          if (!isAllPagesSyncing) runSync({ force: false, source: 'initial' });
        }, 2000);
      }
    }
  }

  function handleNavigationOrDomChange() {
    if (window.location.href !== lastHref) {
      lastHref = window.location.href;
      lastFingerprint = '';
      enrichGeneration++;
      if (syncBtnEl) {
        syncBtnEl.textContent = isDetailsPage() ? 'Sync Contact to CRM' : 'Sync to CRM';
      }
    }

    if (isAllPagesSyncing) return;

    if (mutationTimer) clearTimeout(mutationTimer);
    mutationTimer = setTimeout(() => {
      if (isAllPagesSyncing) return;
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
    }, 1500);
  }

  const observer = new MutationObserver(handleNavigationOrDomChange);
  if (document.body) {
    observer.observe(document.body, { childList: true, subtree: true });
  }

  window.addEventListener('hashchange', handleNavigationOrDomChange);
  window.addEventListener('popstate', handleNavigationOrDomChange);

  chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
    const leads = extractVisibleLeads();

    if (message?.type === 'LSQ_PREVIEW_COUNT') {
      if (leads.length > 0) {
        sendResponse({
          count: leads.length,
          view: detectPageViewLabel(),
          url: window.location.href,
          samples: leads.slice(0, 3).map((l) => ({
            name: l.student_name,
            phone: l.phone,
            stream: l.stream,
            current_class: l.current_class,
            modified_on: l.modified_on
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

    if (message?.type === 'LSQ_ALARM_WAKEUP') {
      // Background heartbeat fired — resume stalled all-pages job or run auto-sync even when minimized!
      if (message.jobActive && !isAllPagesSyncing && !isDetailsPage()) {
        chrome.runtime.sendMessage({ type: 'LSQ_GET_JOB_STATE' }).then((job) => {
          if (job?.active && !isAllPagesSyncing) {
            runSyncAllPages({ resumeFromJob: job });
          }
        }).catch(() => {});
      } else if (cachedConfig.autoSync && cachedConfig.crmUrl && cachedConfig.apiKey && !isAllPagesSyncing && !isSyncing && !isDetailsPage()) {
        if (leads.length > 0) {
          runSync({ force: false, source: 'alarm' });
        }
      }
      sendResponse({ ok: true });
      return false;
    }

    if (message?.type === 'LSQ_STOP_SYNC') {
      sendResponse(requestStopSync());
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
