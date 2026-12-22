<?php

namespace App\Support;

use Filament\Forms\Components\Placeholder;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class CrmHint
{
    /** @var array<string, string> */
    private const HINTS = [
        'dashboard' => 'Set the session and period once — every number, chart, and batch row below follows those filters. Each role sees its own figures and shortcuts.',
        'special_days' => 'Student birthdays, staff birthdays, and staff anniversaries from today through the next 6 days. A teacher sees only the students in their own classes. Each student shows class and roll number. Each staff member shows their position. Today also shows whether the WhatsApp wish was sent.',
        'setup.wizard' => 'Complete this once when you first log in. Enter your institute name, contact details, and preferred labels — everything saves automatically.',
        'setup.institute' => 'Pick school, coaching, or college. This controls programme types on the website and enquiry forms. Use the checklist below for remaining steps.',
        'setup.guide' => 'Step-by-step reference for Super Admin. Use the table below to find where to change each setting. Every screen also shows hints under the title.',
        'setup.backups' => 'Full disaster-recovery archives: entire database plus all photos, documents, receipts, homework, logos, and WhatsApp media. Connect Google Drive for automatic off-site copies. Restore by uploading a zip here after reinstall — matching APP_KEY required.',
        'setup.terminology' => 'Rename labels to match your institute — e.g. Class instead of Course, Section instead of Batch. Empty fields use sensible defaults for your institute type.',
        'setup.custom_fields' => 'Optional extra fields on student or enquiry forms (e.g. blood group, previous school). Not used for exam marks — use Exams → Upload Excel.',
        'setup.meeting_for' => 'Choose what appears in the Meeting for dropdown on Search Student and enquiry forms — e.g. Enquiry, Admission, Marketing. Reorder, rename, add, or hide options here.',
        'setup.conduct_types' => 'Names in the Type dropdown when staff report a student. Add a name, or hide one the school does not use. Old reports keep the name they were saved with.',
        'students.reports' => 'One student or many students in a class. Saved reports lists what is already stored. A teacher sees only the reports they entered. The parent WhatsApp waits until Super Admin or Academic coordinator approves it, and only if Student report is on under Automations.',
        'setup.site_content' => 'Controls the public website: logo, phone number, homepage text, and gallery. Changes go live immediately after Save.',
        'setup.institute_settings' => 'Receipt and ID card PDF branding. Institute name and phone come from Website → Site Content — set logo here for printed documents.',
        'setup.meta_whatsapp' => 'Each school stores its own Meta WhatsApp credentials in this CRM. When enabled, all sends route through Meta Cloud API.',
        'setup.whatsapp' => 'Student attendance tab = student IN/OUT, WhatsApp to parents. Staff attendance tab = staff punch, WhatsApp to the staff phone. Birthdays tab = student birthday, staff birthday, and staff anniversary. Exam marks tab = default test_marks template (staff click Send on the mark sheet). Live API campaigns are only for external POST / API key.',
        'whatsapp.occasions' => 'Today\'s student birthdays, staff birthdays, and staff anniversaries. The list fills even when sending is off. Messages go out only after you turn Birthdays on under Automations and Meta has approved the templates.',
        'whatsapp.live_campaigns' => 'Live API campaigns — like AiSensy campaignName. Go live to use in automations, bulk sends, and external POST triggers.',
        'whatsapp.live_campaigns.create' => 'Pick an approved template and a unique campaign name. After saving, open the campaign and click Go live.',
        'meta_whatsapp.messages' => 'Each school send shows its WhatsApp category and the message charge saved at send time. A failed send is ₹0. This is not the amount taken from the card.',
        'meta_whatsapp.inbox' => 'WhatsApp inbox — all recent chats (students and unknown numbers). Select a conversation to reply, send templates, or open a student profile.',
        'meta_whatsapp.analytics' => 'The rupee total is the message charge WhatsApp calculated. It is not the amount taken from the card. Homework, attendance, and the other rows are shares of that message charge.',
        'students.profile.messages' => 'Send an approved template from the left panel — only the fields that template needs appear. Student name and roll number are pre-filled when possible.',
        'setup.biometric' => 'EasyTimePro writes punches to punch_logs on the same MySQL server. Match device employee ID to student roll number, then configure parent messages under WhatsApp → Automations.',
        'attendance.display' => 'Reception TV screen — read-only. Shows the latest IN/OUT punch with student photo from their profile. Works for biometric device and manual Live IN/OUT. Does not change attendance logic.',

        'courses.list' => 'Programme fees and details — subjects and teachers are configured separately on each section.',
        'courses.create' => 'Use a short unique code (e.g. SCH-12-SCI). Fee and duration show on the website and flow into admissions. Choose subjects when creating or editing each section.',
        'batches.list' => 'Sections within a programme — managed under Academics → Classes & sections.',
        'class_sections.list' => 'Each section has its own subjects and teachers. Open Edit section to tick subjects and assign staff beside them.',
        'class_section.create' => 'Create programme/class and section/batch together, then choose this section’s subjects and teachers.',
        'batches.create' => 'Link to a programme and academic session, choose subjects for this section, and assign staff beside each subject.',
        'sessions.list' => 'Create the academic year (e.g. 2025–26) and mark one as current. Batches and enrollments use the current session.',
        'enquiries.list' => 'All leads for Admission officers and Super Admin — filter, bulk-assign for calling. Counsellors see their list under Assigned to Call.',
        'leads.bulk_upload' => 'Upload one Excel of marketing names. School and class become filters. Address and other known columns are saved on the lead. A leftover useful column is kept as extra detail. These people stay in Leads.',
        'leads.leadsquared_sync' => 'Sync leads from any open LeadSquared Chrome tab (Manage Contacts, Smart Views, Lists, Reports, or Contact Details) into All leads tagged as Central Team. Existing CRM leads are never duplicated — they get a CRM + Central Team note.',
        'students.search' => 'Fastest way to open a student profile when you know the mobile number. For browsing all institute leads, use All Leads; for your calling list, use Assigned to Call.',
        'staff.list' => 'Create logins with one or more job roles (Counsellor, Admission, Accountant, Fee adjuster, Academic, Teacher, WhatsApp inbox / bulk campaigns / fee notices, or full WhatsApp desk). Permissions combine across selected roles. Only Super Admin creates staff accounts.',
        'staff.create' => 'Set mobile, password, and tick every role this person needs. “Can see student mobile numbers” is separate — calling staff do not see numbers unless you tick it. Super Admin alone creates accounts and changes Setup.',
        'staff.edit' => 'Add or remove job roles anytime. Tick “Can see student mobile numbers” only for people who should see full numbers and Call. Turn Active off to deactivate (history stays). Super Admin always sees numbers.',
        'admissions.list' => 'Admission forms list. Admission officers can approve and create roll numbers; Super Admin also can.',
        'whatsapp.campaigns' => 'Send template messages to a batch or whole course. Student name and roll number fill in automatically per recipient.',
        'import.bulk' => 'For migrating old student data only — not for day-to-day admissions. Creates enrolled students in one step and skips the normal enquiry → call → admission flow. Use Convert to Admission for new students.',
        'reports' => 'Export summaries for management. Filter by date, batch, and course before downloading. Detail reports export at most 5,000 rows — narrow the date range if you need a full export.',
        'attendance' => 'One screen for daily attendance. Live punches from EasyTimePro mark Present automatically and send IN/OUT WhatsApp. Switch to Manual batch to tap IN when students arrive and OUT when they leave — each tap saves immediately and can notify parents.',
        'attendance.batch' => 'Use Academics → Attendance → Manual batch. Tap IN on arrival and OUT on departure. Parent WhatsApp sends on each action when enabled.',
        'attendance.punch' => 'Use Academics → Attendance → Live punches. First punch = IN (Present + IN WhatsApp); next valid punch = OUT (OUT WhatsApp).',
        'homework.create' => 'Attachment optional. Turn on WhatsApp and pick an APPROVED 4-param Meta template (homework_api / homework_update). Parents get a public link — no portal login. Automations → Homework not done is a separate 5-param flow.',
        'homework.list' => 'Published homework history. Use Academics → Homework → Review & send for the daily combined workflow. Portal “Viewed” counts only logged-in opens.',
        'attendance.session' => 'Legacy — workshop attendance is no longer used. Use Academics → Attendance for daily class roll call.',
        'activity.types' => 'Exam category used when entering marks (default: Exam).',
        'followups' => 'Open leads due for a callback or visit follow-up. Enrolled student callbacks are managed separately under Students → Student follow-ups.',
        'call.queue' => 'Your assigned calling list. Log each call from the student profile so history stays in one place.',
        'call.report' => 'Daily and weekly call stats for your team. Filter by staff, date, and purpose before exporting.',
        'assigned.to.call' => 'Leads the admin assigned to you for calling. Open a profile to log the call.',
        'assigned.to.me' => 'Work assigned to you — campus meetings and support cases currently on your name.',
        'work.supervisor.meetings' => 'Campus meetings assigned to you personally. Use the All cases tab for institute-wide case oversight.',
        'cases.my' => 'Support cases assigned to you for enrolled students — fees, academic issues, complaints. Open the student profile to transfer, call, or close.',
        'cases.all' => 'All enrolled-student support cases across the institute. Filter by status, type, or assignee.',
        'certificates.page' => 'Issue TC, bonafide, character, birth, and fee certificates as PDFs. History is kept even if the module is later turned off.',
        'teaching.assignments' => 'Your class assignments and open exams — enter subject marks or submit to admin as class lead.',
        'exam_windows.list' => 'These are exams teachers type marks into. Create one from Exams, or open a row to enter marks, submit, and approve.',
        'exam_windows.create' => 'Pick the class and exam name. One mark sheet is created per subject. Teachers type marks; you publish from Exams → View sheet.',
        'exam_windows.detail' => 'Subject-by-subject typing for this class. Open a subject to edit that paper. View sheet is the full grid and publish.',
        'assigned.meetings' => 'Campus visits assigned to you. Open meetings need to be closed with notes. Closed tab shows your completed meeting history.',
        'campus.visits' => 'Admin only — all campus visits by day or month. Filter prospect vs enrolled, see first-time visitors and repeat visitors. Staff log visits from the student profile.',
        'students.list' => 'All students in the system. Use Add Student for one-by-one enrollment, or Search Student for lookup by mobile or roll number.',
        'students.calls' => 'Service calls logged on enrolled student profiles. Filter by purpose (attendance, fees, etc.), date, or staff.',
        'students.followups' => 'Enrolled students due for a scheduled callback or follow-up. Managed separately from Leads so counselling & student care stay cleanly separated.',
        'students.profile' => 'One place for enquiries, visits, admission, fees, batch, attendance, and documents. Use Edit Details to update the student.',
        'sessions.create' => 'Add the academic year (e.g. 2025–26). Mark exactly one session as current for new batches and enrollments.',
        'sessions.edit' => 'Change dates or rename the session. Set Current only on the active academic year.',
        'courses.subjects' => 'Subjects are configured on each section so Section A and Section B can use different subject lists.',
        'courses.edit' => 'Update programme name, fee, duration, or website visibility. Configure subjects and teachers from Edit section.',
        'batches.edit' => 'Choose subjects for this section, then assign a staff teacher beside each subject. Saving here does not change another section.',
        'activity.types.create' => 'Create an exam category. Enable “Records marks & scores” so it appears when uploading marks.',
        'activity.types.edit' => 'Rename the exam category or adjust custom fields if needed.',
        'activity.sessions.list' => 'View sheet to review the class grid. Use ⋯ to rename, update Excel, or open subject-by-subject typing.',
        'activity.marks.review' => 'Update Excel for a class file, or change one student from their profile. Unlock published results first.',
        'activity.sessions.create' => 'Rare: add one subject by hand. Prefer Exams → Teachers enter marks, or Upload Excel.',
        'activity.attendance' => 'Mark Present or Absent, then enter marks for each student who appeared.',
        'activity.marks.import' => 'New exam: pick a name and date, then upload. Existing exam: only students in the file are overwritten.',
        'whatsapp.templates' => 'Open a template to change the message. Turn on approval before saving new words. WhatsApp must approve them again. Delete removes that one template. Sync refreshes Approved, Pending, and Rejected.',
        'whatsapp.templates.create' => 'Any Meta template: put {{1}}, {{2}}, … in the body. Presets: fee_reminder_*, punch_in, punch_out, manual_in, manual_out, student_absent, homework_not_done, homework_api, homework_combined, staff_punch_in, staff_punch_out, login_otp. For login_otp the CRM submits an Authentication Copy-code OTP template (Meta rejects OTP text as Utility).',
        'whatsapp.campaigns.create' => 'Pick template, audience (batch or course), fill message fields, then send or save as draft.',
        'audit.logs' => 'Read-only history of important changes — fees, admissions, profile edits. For Super Admin oversight.',
        'staff.login_log' => 'CRM sign-in and sign-out only (not biometric punch). One row per login. Kept 180 days. Super Admin / staff managers.',
    ];

    /** @var array<string, string> */
    private const FIELD_HINTS = [
        'record_prefix' => 'Used in enquiry, admission, and roll numbers — e.g. CRM-ENQ-2026-000001. Letters and numbers only.',
        'institute_type' => 'School = classes/sections. Coaching = exam batches. College = degree programmes. You can change this later.',
        'sample_programmes' => 'Adds starter courses you can edit or delete. Turn off if you prefer to create courses yourself.',
        'course_code' => 'Short unique code for reports and enquiries — e.g. SCH-12-COM, COACH-JEE-1Y.',
        'course_fee' => 'Default fee for this programme. Staff can adjust per student at admission.',
        'batch_shift' => 'Morning / Evening / etc. Helps staff pick the right batch on enquiries.',
        'mobile_unique' => 'Brothers and sisters can share this number. Each child stays a separate student. Used for portal login and WhatsApp.',
        'custom_field_key' => 'Optional internal key. Leave blank to auto-generate from the label.',
        'student_photo' => 'JPG or PNG, max 5 MB. Replaces the current photo. Regenerate the ID card after saving if one was already issued.',
        'student_documents' => 'JPG, PNG, or PDF, max 5 MB each. Replaces the existing file for that document type.',
        'regenerate_id_card' => 'When on, a new ID card PDF is created immediately using the updated photo.',
    ];

    public static function get(string $key, ?string $fallback = null): string
    {
        return self::HINTS[$key] ?? $fallback ?? '';
    }

    public static function field(string $key, ?string $fallback = null): string
    {
        return self::FIELD_HINTS[$key] ?? $fallback ?? '';
    }

    public static function text(string $key): string
    {
        return self::get($key);
    }

    public static function box(string $key, ?string $override = null): HtmlString
    {
        $message = $override ?? self::get($key);

        if ($message === '') {
            return new HtmlString('');
        }

        return new HtmlString(view('filament.components.crm-hint', [
            'message' => $message,
        ])->render());
    }

    public static function placeholder(string $key, ?string $override = null): Placeholder
    {
        return Placeholder::make('crm_hint_'.$key)
            ->label('')
            ->content(fn (): HtmlString => self::box($key, $override))
            ->columnSpanFull()
            ->hidden(fn (): bool => ($override ?? self::get($key)) === '');
    }

    public static function navigationTooltip(string $key): ?string
    {
        $text = self::get($key);

        return $text !== '' ? $text : null;
    }
}
