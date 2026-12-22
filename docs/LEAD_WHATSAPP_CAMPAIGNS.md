# Lead WhatsApp campaigns

**Product:** School CRM  
**Screen:** Admin → Leads → Lead campaigns  
**URL:** `/admin/lead-campaigns`  
**Date of this note:** 22 Dec 2026  
**Licenses required:** `enquiries` and `whatsapp`

This note is for a coder. It describes the lead bulk WhatsApp work added to this CRM.

---

## 1. What this feature does

Staff can send one Meta-approved WhatsApp template to many open leads at once.

They can choose:

- all matching open leads (filtered by **Lead source**, **Stream**, **City**, **Lead status**, **School**, and **Class**)
- selected leads
- particular mobile numbers that already belong to an open lead

The send uses the existing WhatsApp campaign engine:

- `App\Services\WhatsAppCampaignService`
- approved templates
- background queue
- Meta daily messaging limit

Student class / course bulk send stays on **WhatsApp → Bulk campaigns**.  
One-lead chat stays on **Leads → WhatsApp inbox**.

---

## 2. Who can open and send

Only these logins can open **Leads → Lead campaigns**:

| Login | Can send? | Which leads |
|-------|-----------|-------------|
| Super Admin | Yes | All open leads |
| Admission officer | Yes | All open leads |
| Counsellor | No | — |
| WhatsApp bulk campaigns | No | They keep student Bulk campaigns |
| WhatsApp desk / inbox / fee notices | No, unless they also have Admission officer | — |
| Accountant, fee adjuster, academic coordinator, teacher | No | — |
| Old staff login with no job role | No | — |

Access check: `LeadWhatsAppCampaignsPage::userCanSendLeadCampaigns()`.

A person with both Counsellor and Admission officer can send, because Admission officer is present.

No new permission was added. `php artisan crm:sync-permissions` is not required for this feature.

---

## 3. Which leads can receive a message

The audience starts from `Enquiry::openPipelineLeads()`.

A lead is included only when:

- the student is not enrolled
- visit status is not Joined
- visit status is not Not Interested or Unreachable
- the student is not call-blocked
- the student has a mobile number
- the student is not Dropped

Then the screen filters apply:

- lead source (`Central Team`, `Website`, `Walk-in`, etc.)
- stream (`JEE`, `NEET`, `Foundation`, etc. from Central Team metadata)
- city (`student.city`)
- open lead status (`Not Called Yet`, `Interested`, `Follow-up Required`, `Visit Scheduled`, `Admission Ready`)
- school tag on the lead
- class tag on the lead, or Central Team `current_class`
- selected enquiry ids (when `Send to = Selected leads`, an empty selection matches `0` leads — never falls back to all leads)
- pasted mobiles that match an allowed open lead (when `Send to = Particular numbers`, no valid/matching numbers matches `0` leads — never falls back to all leads)

A pasted number that is not already an open lead is skipped. The CRM does not create a new lead from that number.

Class 8, VIII, eight, and Class 8 are treated as the same class through `App\Support\LeadClassName`.

---

## 4. School and class lists

School and class dropdowns show only names that still belong to current leads.

Old Excel school or class names stay in `lead_tags` after leads are deleted. Those unused names are hidden from:

- Lead campaigns School / Class
- All Leads filter School / Class

On Lead campaigns:

- School options come from open leads and show a lead count, for example `Allen Convent School (25 leads)`
- Class options come from open leads and show a lead count, for example `Class 4 (25 leads)`
- If a school is chosen, the Class list shows only classes that have open leads in that school
- If a class is chosen, the School list shows only schools that have open leads in that class
- Changing school clears the class choice

Helpers:

- `EnquiryResource::schoolFilterOptions()`
- `EnquiryResource::classFilterOptions()`
- `LeadWhatsAppCampaignsPage::schoolOptionsWithCounts()`
- `LeadWhatsAppCampaignsPage::classOptionsWithCounts()`

The amber Lead count on the form is the final send count after school, class, selected leads, or numbers.

---

## 5. Templates, including image and video

Bulk lead send uses a Meta-approved template only.

When a template is chosen, the CRM reads the template header format from the synced Meta template:

- `WhatsAppTemplateCatalog::headerFormatForName()`

| Template header | What the screen does |
|-----------------|----------------------|
| Text, or no media header | No file box. Same text template goes to every lead. |
| IMAGE | Shows **Image for this send**. Staff must choose one JPG or PNG. |
| VIDEO | Shows **Video for this send**. Staff must choose one MP4. |
| DOCUMENT | Shows **PDF for this send**. Staff must choose one PDF. |

The CRM does **not** silently reuse the sample file that was used when Meta approved the template. Staff must choose the file for this send. That is the same rule as **WhatsApp → Bulk campaigns**.

The chosen file is uploaded to Meta, stored on the campaign as `campaign_variables._header`, and attached to every lead message in that campaign.

If the template needs a file and no file is chosen, send stops and asks for the file.

If Meta WhatsApp is not configured, the campaign can be saved and the screen says it was not sent.

---

## 6. Send flow

1. Staff open **Leads → Lead campaigns**.
2. They choose a template. If the template has parameters, section **3. Template details** appears.
3. They choose school, class, and send scope.
4. They check the lead count.
5. **Send immediately** is on by default.
6. They click **Send to leads**.
7. The CRM saves a `whatsapp_campaigns` row with `audience_type = leads`.
8. Lead filters are stored in `campaign_variables`:
   - `audience_source = leads`
   - `_lead_scope`
   - `_lead_source`
   - `_lead_stream`
   - `_lead_city`
   - `_lead_visit_status`
   - `_lead_school_tag_id`
   - `_lead_class`
   - `_enquiry_ids`
   - `_lead_mobiles`
   - `_assigned_staff_id`
9. One recipient row is created for each matching lead.
10. If send immediately is on, `queueCampaign()` starts the existing campaign job.
11. Staff land on `/admin/lead-campaigns/{id}` and can watch Sent / Failed / Pending.

Lead campaigns are hidden from **WhatsApp → Bulk campaigns**.  
`WhatsAppCampaignResource::getEloquentQuery()` excludes `audience_type = leads`.  
`CreateWhatsAppCampaign` rejects a leads audience and tells staff to use Lead campaigns.

---

## 7. History and view page

The Lead campaigns page lists the latest 20 lead campaigns.

The view page shows:

- lead count
- sent
- failed
- pending
- template text
- each lead name, mobile (masked if viewer lacks mobile visibility), and status (plus Meta error message if failed)

**Pause** is available for Queued or Running campaigns, and **Send / resume** is available for Draft or Paused campaigns.

Only Super Admin and Admission officer can open these pages.

---

## 8. Files

| File | Role |
|------|------|
| `app/Filament/Pages/LeadWhatsAppCampaignsPage.php` | Lead campaigns form, counts, send |
| `app/Filament/Pages/LeadWhatsAppCampaignViewPage.php` | One lead campaign progress page |
| `resources/views/filament/pages/partials/lead-whatsapp-campaigns.blade.php` | Recent lead campaigns list |
| `resources/views/filament/pages/partials/lead-whatsapp-campaign-view.blade.php` | Progress tiles and recipient table |
| `app/Services/WhatsAppCampaignService.php` | Lead audience, saved filters, refresh before send |
| `app/Filament/Resources/Enquiries/EnquiryResource.php` | School / class options from current leads |
| `app/Filament/Resources/WhatsAppCampaigns/WhatsAppCampaignResource.php` | Hide lead campaigns from student campaign list |
| `app/Filament/Resources/WhatsAppCampaigns/Pages/CreateWhatsAppCampaign.php` | Block leads audience on the student campaign form |
| `app/Support/CrmMenuLabels.php` | Menu label `Lead campaigns` |
| `tests/Feature/LeadWhatsAppCampaignTest.php` | Access, audience, unused names, counts |

Pages in `app/Filament/Pages` are auto-discovered by `AdminPanelProvider`. No extra route file is required.

---

## 9. Database

No new table was added.

Uses existing tables:

- `enquiries`
- `students`
- `lead_tags`
- `whatsapp_campaigns`
- `whatsapp_campaign_recipients`
- `whatsapp_templates`
- Meta template tables used by the existing campaign engine

`enquiries.course_id` is still required by the database. Real lead create fills **Course Not Decided** when no course is chosen. Lead campaigns filter by school and class, not by course.

---

## 10. What this work did not change

- WhatsApp student Bulk campaigns for class / course
- Lead WhatsApp inbox one-chat send
- Marketing Excel number list
- Counsellor calling screens
- All Leads 50-per-page list
- Unused `lead_tags` rows are hidden, not deleted

---

## 11. Tests

```powershell
cd "F:\Rohit Development\Full school soft\school-crm"
php artisan test --filter=LeadWhatsAppCampaignTest
```

The tests check:

- school, class, selected leads, and number filters
- counsellor assigned-lead engine scope
- only Super Admin and Admission officer can open the page
- lead campaigns stay off the WhatsApp campaign list
- unused old school / class names stay hidden
- class list follows the chosen school and shows lead counts

---

## 12. Deploy

```powershell
git pull origin main
php artisan crm:deploy
```

No new migration is required for this feature.  
No `crm:sync-permissions` is required.  
No `npm run build` is required unless theme CSS was changed. This feature did not change theme CSS.
