<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\User;
use App\Services\EnquiryService;
use App\Services\LeadAssignmentService;
use App\Services\LeadBulkColumnMapper;
use App\Services\InstituteVisitsService;
use App\Services\LeadBulkImportService;
use App\Support\LeadBulkImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadBulkImportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate(RoleName::Staff->value);
    }

    public function test_column_guess_finds_school_and_class(): void
    {
        $mapping = app(LeadBulkColumnMapper::class)->guess([
            'Student name',
            'Mobile',
            'School Name',
            'Class',
            'Father name',
        ]);

        $this->assertSame([
            0 => LeadBulkImportFields::NAME,
            1 => LeadBulkImportFields::MOBILE,
            2 => LeadBulkImportFields::SCHOOL,
            3 => LeadBulkImportFields::CLASS_NAME,
            4 => LeadBulkImportFields::FATHER_NAME,
        ], $mapping);
    }

    public function test_class_labels_match_when_the_sheet_says_class_9_or_09(): void
    {
        $service = app(LeadBulkImportService::class);

        $this->assertSame('9', $service->classDisplay('Class 09'));
        $this->assertSame('9', $service->classDisplay('9'));
        $this->assertSame('Army School', $service->schoolDisplay('  Army   School  '));
    }

    public function test_one_sheet_makes_school_and_class_tags_and_stays_out_of_students(): void
    {
        $staff = $this->staff();
        $import = $this->import($staff, [
            $this->row('Rahul', '9811111111', 'Army School', '9'),
            $this->row('Aman', '9822222222', 'Army School', '10'),
            $this->row('Neha', '9833333333', 'army school', 'Class 9'),
            $this->row('Priya', '9844444444', "Saint John's", '9'),
            $this->row('', '9855555555', 'Army School', '9'),
            $this->row('Bad Mobile', '12345', 'Army School', '9'),
        ]);

        $this->assertSame(4, $import->created_count);
        $this->assertSame(2, $import->skipped_invalid);
        $this->assertSame(3, $import->school_counts['Army School']);
        $this->assertSame(1, $import->school_counts["Saint John's"]);
        $this->assertSame(3, $import->class_counts['9']);
        $this->assertSame(1, $import->class_counts['10']);
        $this->assertSame(1, LeadTag::query()->where('kind', LeadTagKind::School)->where('name', 'Army School')->count());
        $this->assertSame(0, Student::query()->inStudentsDirectory()->count());
        $this->assertSame(0, app(InstituteVisitsService::class)->stats(now(), now())['total_visits']);
        $this->assertSame(4, Enquiry::query()->where('lead_source', LeadSource::SchoolList)->count());

        $again = $this->import($staff, [
            $this->row('Karan', '9866666666', 'ARMY SCHOOL', '11'),
        ]);

        $this->assertSame(1, $again->created_count);
        $this->assertSame(1, LeadTag::query()->where('kind', LeadTagKind::School)->where('name_key', 'army school')->count());
    }

    public function test_existing_lead_and_enrolled_student_are_left_as_they_are(): void
    {
        $staff = $this->staff();
        $caller = $this->staff('Caller');

        $lead = app(EnquiryService::class)->create([
            'name' => 'Old Lead',
            'mobile' => '9811111111',
            'discussion_summary' => 'Walk-in enquiry.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($lead, $caller, $staff);

        $enrolled = app(EnquiryService::class)->create([
            'name' => 'Enrolled Child',
            'mobile' => '9822222222',
            'discussion_summary' => 'Already joined.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        $enrolled->student->update(['status' => StudentStatus::Enrolled]);
        $enrolledName = $enrolled->student->name;

        $import = $this->import($staff, [
            $this->row('Old Lead', '9811111111', 'Army School', '9'),
            $this->row('Enrolled Child', '9822222222', 'Army School', '10'),
            $this->row('New Child', '9833333333', 'Army School', '9'),
        ]);

        $this->assertSame(1, $import->created_count);
        $this->assertSame(1, $import->skipped_existing_lead);
        $this->assertSame(1, $import->skipped_enrolled);
        $this->assertSame($caller->id, $lead->fresh()->meeting_with_user_id);
        $this->assertSame(1, Enquiry::query()->where('student_id', $lead->student_id)->count());
        $this->assertSame($enrolledName, $enrolled->student->fresh()->name);
        $this->assertSame(StudentStatus::Enrolled, $enrolled->student->fresh()->status);
        $this->assertSame(1, Enquiry::query()->where('student_id', $enrolled->student_id)->count());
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

    private function staff(string $name = 'Admission'): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'is_active' => true,
        ]);
        $user->assignRole(RoleName::Staff->value);

        return $user;
    }
}
