<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Services\CallLogService;
use App\Services\EnquiryService;
use App\Services\LeadBulkImportService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\LeadBulkImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UncalledExcelLeadDeleteServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate(RoleName::Staff->value);
        Role::findOrCreate(RoleName::SuperAdmin->value);
    }

    public function test_super_admin_removes_uncalled_excel_leads_and_keeps_called_ones(): void
    {
        $staff = $this->staff('Admission');
        $admin = $this->admin();
        $import = $this->import($staff, [
            $this->row('Rahul', '9811111111', 'Army School', '9'),
            $this->row('Aman', '9822222222', 'Army School', '10'),
        ]);

        $called = Enquiry::query()->where('lead_import_id', $import->id)->whereHas('student', fn ($query) => $query->where('mobile', '9811111111'))->firstOrFail();
        $waiting = Enquiry::query()->where('lead_import_id', $import->id)->whereHas('student', fn ($query) => $query->where('mobile', '9822222222'))->firstOrFail();

        app(CallLogService::class)->log($called->student, $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Father asked for the fee.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $walkIn = app(EnquiryService::class)->create([
            'name' => 'Walk In Child',
            'mobile' => '9833333333',
            'discussion_summary' => 'Came to the office.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        $result = app(UncalledExcelLeadDeleteService::class)->deleteImport($admin, $import->fresh());

        $this->assertSame(1, $result['removed']);
        $this->assertSame(1, $result['kept']);
        $this->assertNotNull($called->student->fresh());
        $this->assertSame(1, $called->student->fresh()->total_calls);
        $this->assertNull(Student::query()->where('mobile', '9822222222')->first());
        $this->assertNull(Enquiry::withTrashed()->find($waiting->id));
        $this->assertNotNull($walkIn->fresh());

        $again = $this->import($staff, [
            $this->row('Aman', '9822222222', 'City School', '8'),
        ]);

        $this->assertSame(1, $again->created_count);
        $this->assertSame('City School', Enquiry::query()->where('lead_import_id', $again->id)->firstOrFail()->schoolTag->name);
    }

    public function test_super_admin_deletes_leads_from_any_source_and_keeps_a_joined_child(): void
    {
        $staff = $this->staff('Admission');
        $admin = $this->admin();

        $website = app(EnquiryService::class)->create([
            'name' => 'Website Child',
            'mobile' => '9844444444',
            'visit_status' => VisitStatus::Interested->value,
        ], null, LeadSource::Website);

        $called = app(EnquiryService::class)->create([
            'name' => 'Called Child',
            'mobile' => '9855555555',
            'discussion_summary' => 'Father called the office.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        app(CallLogService::class)->log($called->student, $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Father asked for the fee.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $joined = app(EnquiryService::class)->create([
            'name' => 'Joined Child',
            'mobile' => '9866666666',
            'discussion_summary' => 'Child has joined.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);
        $joined->student->update(['status' => StudentStatus::Enrolled]);

        $result = app(UncalledExcelLeadDeleteService::class)->deleteLeadIds($admin, [
            $website->id,
            $called->id,
            $joined->id,
        ], 'All leads list');

        $this->assertSame(2, $result['removed']);
        $this->assertSame(1, $result['kept']);
        $this->assertNull(Enquiry::withTrashed()->find($website->id));
        $this->assertNull(Student::query()->where('mobile', '9844444444')->first());
        $this->assertNull(Student::query()->where('mobile', '9855555555')->first());
        $this->assertNotNull($joined->fresh());
        $this->assertNotNull($joined->student->fresh());
    }

    public function test_a_list_with_no_excel_leads_explains_why_nothing_was_removed(): void
    {
        $notice = app(UncalledExcelLeadDeleteService::class)->leadResultNotice(0, 15);

        $this->assertSame('No leads removed', $notice['title']);
        $this->assertTrue($notice['warning']);
        $this->assertStringContainsString('15 stayed', $notice['body']);
    }

    public function test_a_caller_cannot_remove_excel_leads(): void
    {
        $staff = $this->staff('Caller');
        $import = $this->import($staff, [
            $this->row('Rahul', '9811111111', 'Army School', '9'),
        ]);

        $this->expectException(ValidationException::class);

        app(UncalledExcelLeadDeleteService::class)->deleteImport($staff, $import);
    }

    public function test_a_caller_cannot_delete_every_lead(): void
    {
        $staff = $this->staff('Caller');
        $website = app(EnquiryService::class)->create([
            'name' => 'Website Child',
            'mobile' => '9844444444',
            'visit_status' => VisitStatus::Interested->value,
        ], null, LeadSource::Website);

        $this->expectException(ValidationException::class);

        app(UncalledExcelLeadDeleteService::class)->deleteLeadIds($staff, [$website->id]);
    }

    /**
     * @param  list<array<string, string|null>>  $rows
     */
    private function import(User $staff, array $rows): \App\Models\LeadImport
    {
        $service = app(LeadBulkImportService::class);
        $import = $service->begin($staff, 'schools.xlsx', $rows);

        do {
            $result = $service->processNextChunk($import->fresh(), $staff);
        } while (! $result['done']);

        return $import->fresh();
    }

    /**
     * @return array<string, string|null>
     */
    private function row(string $name, string $mobile, string $school, string $class): array
    {
        return [
            LeadBulkImportFields::NAME => $name,
            LeadBulkImportFields::FATHER_NAME => null,
            LeadBulkImportFields::MOBILE => $mobile,
            LeadBulkImportFields::ALTERNATE_MOBILE => null,
            LeadBulkImportFields::SCHOOL => $school,
            LeadBulkImportFields::CLASS_NAME => $class,
        ];
    }

    private function staff(string $name): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'is_active' => true,
        ]);
        $user->assignRole(RoleName::Staff->value);

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create([
            'name' => 'Super Admin',
            'is_active' => true,
        ]);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }
}
