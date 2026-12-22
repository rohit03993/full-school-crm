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
use App\Services\StudentImportFileReader;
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

    public function test_column_guess_keeps_address_and_extra_detail(): void
    {
        $mapping = app(LeadBulkColumnMapper::class)->guess([
            'Serial Number',
            'Student Name',
            "Father's Name",
            'Class',
            'Phone Number',
            'School Name',
            'Address',
            'Board',
        ]);

        $this->assertSame([
            0 => LeadBulkImportFields::SKIP,
            1 => LeadBulkImportFields::NAME,
            2 => LeadBulkImportFields::FATHER_NAME,
            3 => LeadBulkImportFields::CLASS_NAME,
            4 => LeadBulkImportFields::MOBILE,
            5 => LeadBulkImportFields::SCHOOL,
            6 => LeadBulkImportFields::ADDRESS,
            7 => LeadBulkImportFields::EXTRA,
        ], $mapping);
    }

    public function test_address_and_extra_detail_are_saved_on_the_lead(): void
    {
        $staff = $this->staff();
        $service = app(LeadBulkImportService::class);
        $mapped = $service->mapRows(
            [[
                '1',
                'Virat Saxena',
                'Mr. Jitendra Singh',
                'IV',
                '8827228103',
                'Allen Convent School',
                'H.N. KHERA AGRA',
                'CBSE',
            ]],
            [
                0 => LeadBulkImportFields::SKIP,
                1 => LeadBulkImportFields::NAME,
                2 => LeadBulkImportFields::FATHER_NAME,
                3 => LeadBulkImportFields::CLASS_NAME,
                4 => LeadBulkImportFields::MOBILE,
                5 => LeadBulkImportFields::SCHOOL,
                6 => LeadBulkImportFields::ADDRESS,
                7 => LeadBulkImportFields::EXTRA,
            ],
            [
                'Serial Number',
                'Student Name',
                "Father's Name",
                'Class',
                'Phone Number',
                'School Name',
                'Address',
                'Board',
            ],
        );

        $import = $this->import($staff, $mapped);

        $this->assertSame(1, $import->created_count);

        $student = Student::query()->where('mobile', '8827228103')->first();
        $this->assertNotNull($student);
        $this->assertSame('H.N. KHERA AGRA', $student->address);
        $this->assertSame('Mr. Jitendra Singh', $student->father_name);

        $enquiry = Enquiry::query()->where('student_id', $student->id)->first();
        $this->assertNotNull($enquiry);
        $this->assertTrue(
            $enquiry->visits()->where('discussion_summary', 'like', '%Board: CBSE%')->exists(),
        );
    }

    public function test_roman_class_and_excel_source_name_are_saved(): void
    {
        $staff = $this->staff();
        $service = app(LeadBulkImportService::class);
        $import = $service->begin($staff, 'wisdom.xlsx', [
            $this->row('Naitik Yadav', '9720393271', 'WISDOM', 'VIII'),
        ], 'Wisdom School List');

        do {
            $result = $service->processNextChunk($import->fresh(), $staff);
        } while (! $result['done']);

        $enquiry = Enquiry::query()->where('lead_source', LeadSource::SchoolList)->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('8', $enquiry->classTag?->name);
        $this->assertSame('Wisdom School List', $enquiry->excel_source_name);
        $this->assertSame('Wisdom School List', $import->fresh()->source_name);
    }

    public function test_class_filter_finds_roman_class_from_the_lead(): void
    {
        $staff = $this->staff();
        $service = app(LeadBulkImportService::class);
        $import = $service->begin($staff, 'class-eleven.xlsx', [
            $this->row('Class Eleven Child', '9811100011', 'WISDOM', 'XI'),
        ], 'Class Eleven List');

        do {
            $result = $service->processNextChunk($import->fresh(), $staff);
        } while (! $result['done']);

        $matched = \App\Filament\Resources\Enquiries\EnquiryResource::constrainToClass(
            Enquiry::query()->activeLeads(),
            '11',
        )->count();

        $this->assertSame(1, $matched);
        $this->assertSame('Class 11', \App\Filament\Resources\Enquiries\EnquiryResource::classFilterOptions()['11'] ?? null);
    }

    public function test_class_labels_match_when_the_sheet_says_class_9_or_09(): void
    {
        $service = app(LeadBulkImportService::class);

        $this->assertSame('9', $service->classDisplay('Class 09'));
        $this->assertSame('9', $service->classDisplay('9'));
        $this->assertSame('8', $service->classDisplay('VIII'));
        $this->assertSame('8', $service->classDisplay('Class VIII'));
        $this->assertSame('8', $service->classDisplay('eight'));
        $this->assertSame('4', $service->classDisplay('IV'));
        $this->assertSame('11', $service->classDisplay('Class 11'));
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
        $this->assertSame('9811111111', $import->skipped_samples[0]['mobile'] ?? null);
        $this->assertSame('duplicate', $import->skipped_samples[0]['kind'] ?? null);
    }

    public function test_a_lead_without_a_school_name_is_saved(): void
    {
        $staff = $this->staff();

        $import = $this->import($staff, [
            $this->row('No School Child', '9844444444', '', '8'),
        ]);

        $enquiry = Enquiry::query()->where('lead_source', LeadSource::SchoolList)->first();

        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->skipped_invalid);
        $this->assertNotNull($enquiry);
        $this->assertNull($enquiry->lead_school_tag_id);
        $this->assertSame('8', $enquiry->classTag?->name);
    }

    public function test_a_repeated_mobile_in_the_file_is_skipped_and_listed(): void
    {
        $staff = $this->staff();

        $import = $this->import($staff, [
            $this->row('Anant Gupta', '9997997708', 'Delhi Public School', '11'),
            $this->row('Anant Copy', '9997997708', '', '11'),
        ]);

        $this->assertSame(1, $import->created_count);
        $this->assertSame(1, $import->skipped_existing_lead);
        $this->assertSame('9997997708', $import->skipped_samples[0]['mobile'] ?? null);
        $this->assertSame('Duplicate number in this file', $import->skipped_samples[0]['reason'] ?? null);
        $this->assertSame(1, Enquiry::query()->count());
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

    public function test_a_school_list_past_ten_thousand_rows_is_read(): void
    {
        $this->assertSame(50000, LeadBulkImportService::MAX_ROWS);

        $path = storage_path('framework/lead-row-ceiling-test.csv');
        $handle = fopen($path, 'wb');
        $this->assertNotFalse($handle);

        try {
            fputcsv($handle, ['Name', 'Mobile']);

            for ($number = 1; $number <= 10002; $number++) {
                fputcsv($handle, ['Student '.$number, '9000000000']);
            }
        } finally {
            fclose($handle);
        }

        try {
            $parsed = app(StudentImportFileReader::class)->parse($path, false, LeadBulkImportService::MAX_ROWS);

            $this->assertCount(10002, $parsed['rows']);
            $this->assertSame('Student 10002', $parsed['rows'][10001][0]);
        } finally {
            @unlink($path);
        }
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
