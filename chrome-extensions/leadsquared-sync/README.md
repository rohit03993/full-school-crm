# LeadSquared to School CRM Chrome Extension

Syncs leads from your logged-in LeadSquared **Manage Contacts** page (`https://in21.leadsquared.com/LeadManagement`) straight into your School CRM **Leads** section.

## Features

- New LeadSquared leads are added as **Unassigned** with Source = `LeadSquared`.
- Leads already in your CRM are **never duplicated** — instead, the existing lead receives one clear note confirming it is present on **both CRM & LeadSquared** (with LeadSquared Stage, Score, Owner, Campaign, Created On, and Prospect ID).
- Auto-syncs whenever the LeadSquared table updates or on a timer, plus a 1-click **Sync to CRM** button right on the LeadSquared page.
- No LeadSquared password is stored in your CRM.

## 1-Time Install

1. In your CRM admin panel, open **Leads → LeadSquared sync** and click **Generate API key**.
2. Open Chrome → go to `chrome://extensions`.
3. Turn on **Developer mode** (top right).
4. Click **Load unpacked** and pick this folder (`chrome-extensions/leadsquared-sync`).
5. Click the extension icon, paste your **CRM URL** and **Sync API Key**, and click **Save & Test**.
6. Open your LeadSquared report tab (`siera-in21.leadsquared.com/...`) — leads will sync automatically or whenever you click **Sync to CRM**.
