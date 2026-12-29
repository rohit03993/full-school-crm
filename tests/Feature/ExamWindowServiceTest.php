<?php

namespace Tests\Feature;

use App\Enums\BatchStaffRole;
use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\DurationType;
use App\Enums\ExamWindowStatus;
use App\Enums\ProgrammeCategory;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Models\AcademicSession;
use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\Batch;
use App\Models\BatchStaffAssignment;
use App\Models\Course;
use App\Models\CourseSubject;
use App\Models\ExamWindow;
use App\Models\User;
use App\Services\ActivityAttendanceService;
use App\Services\CourseSubjectService;
use App\Services\BatchSubjectService;
use App\Services\CrmPermissionSyncService;
use App\Services\ExamWindowService;
use App\Services\ResultDeclarationService;
use App\Support\ExamMarksPath;
use App\Support\ExamTestGroupMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamWindowServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\ActivityTypeSeeder::class);
        Role::findOrCreate(RoleName::Staff->value);
    }

    public function test_create_provisions_only_subjects_selected_for_section(): void
    {
        [$admin, $batch] = $this->seedBatchWithSubjects();
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();
        $unselected = CourseSubject::query()->create([
            'course_id' => $batch->course_id,
            'name' => 'History',
            'code' => 'HIS',
            'default_max_marks' => 100,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $window = app(ExamWindowService::class)->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Unit Test 1',
            'session_date' => '2026-07-15',
            'open_immediately' => true,
        ], $admin);

        $this->assertSame(ExamWindowStatus::Open, $window->status);
        $this->assertDatabaseCount('exam_window_subjects', 2);
        $this->assertDatabaseCount('activity_sessions', 2);
        $this->assertDatabaseMissing('exam_window_subjects', [
            'course_subject_id' => $unselected->id,
        ]);

        $session = ActivitySession::query()->where('batch_id', $batch->id)->firstOrFail();
        $this->assertSame('Unit Test 1', $session->metadataValue('test_name'));
        $this->assertNotNull($session->metadataValue('course_subject_id'));

        $this->actingAs($admin);
        $path = ExamMarksPath::forGroupKeys([$window->test_key, 'excel-only-exam']);
        $this->assertSame('teachers', $path[$window->test_key]['mode']);
        $this->assertSame($window->id, $path[$window->test_key]['window_id']);
        $this->assertSame('excel', $path['excel-only-exam']['mode']);
        $this->assertSame('Excel upload', $path['excel-only-exam']['label']);
        $this->assertNull($path['excel-only-exam']['url']);
    }

    public function test_workflow_submit_approve_and_publish_gate(): void
    {
        [$admin, $batch, $lead, $subjectTeacher, $student] = $this->seedBatchWithStaffAndStudent();
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();
        $service = app(ExamWindowService::class);

        $window = $service->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Half Yearly',
            'session_date' => '2026-09-01',
            'open_immediately' => true,
        ], $admin);

        $windowSubject = $window->subjects->first();
        $session = ActivitySession::query()->findOrFail($windowSubject->activity_session_id);

        app(ActivityAttendanceService::class)->saveMarks(
            $session,
            [$student->id => true],
            $subjectTeacher,
            [$student->id => ['marks_obtained' => 85]],
        );

        $windowSubject->refresh();
        $this->assertNotNull($windowSubject->marks_entered_at);

        $service->submit($window->fresh(), $lead);
        $this->assertSame(ExamWindowStatus::Submitted, $window->fresh()->status);

        $submitted = $window->fresh()->load('subjects');
        $submittedSubject = $submitted->subjects->first();
        $this->assertTrue($service->canUserEnterSubject($admin, $submitted, $submittedSubject));
        $this->assertFalse($service->canUserEnterSubject($subjectTeacher, $submitted, $submittedSubject));

        try {
            app(ResultDeclarationService::class)->publish($window->test_key, $admin);
            $this->fail('Publish should be blocked before exam approval.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Approve', collect($exception->errors())->flatten()->first() ?? '');
        }

        $service->approve($window->fresh(), $admin);
        $this->assertSame(ExamWindowStatus::Approved, $window->fresh()->status);

        $declaration = app(ResultDeclarationService::class)->publish($window->test_key, $admin);
        $this->assertTrue($declaration->isPublished());

        $published = $window->fresh()->load('subjects');
        $this->assertFalse($service->canUserEnterSubject($admin, $published, $published->subjects->first()));
    }

    public function test_teacher_enters_only_the_assigned_subject(): void
    {
        [$admin, $batch, , $subjectTeacher] = $this->seedBatchWithStaffAndStudent();
        Role::findOrCreate(StaffJobRole::Teacher->value);
        app(CrmPermissionSyncService::class)->sync();
        $subjectTeacher->syncRoles([StaffJobRole::Teacher->value]);

        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();
        $service = app(ExamWindowService::class);
        $window = $service->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Unit Test 1',
            'session_date' => '2026-08-01',
            'open_immediately' => true,
        ], $admin);

        $own = $window->subjects->first();
        $other = $window->subjects->last();

        $this->assertTrue($service->canUserEnterSubject($subjectTeacher, $window, $own));
        $this->assertFalse($service->canUserEnterSubject($subjectTeacher, $window, $other));
        $this->assertTrue($service->canUserEnterSubject($admin, $window, $other));
        $this->assertNull($service->assignedSubjectScope($admin));

        $matrix = ExamTestGroupMatrix::build(null, null, $service->assignedSubjectScope($subjectTeacher));
        $this->assertCount(1, $matrix['rows']);
        $this->assertSame(['Maths'], $matrix['rows'][0]['subject_names']);

        $full = ExamTestGroupMatrix::build();
        $this->assertCount(2, $full['rows'][0]['subject_names']);
        $this->assertContains('Maths', $full['rows'][0]['subject_names']);
    }

    public function test_create_rejects_batch_without_subjects(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $course = Course::query()->create([
            'name' => 'Class 9',
            'code' => 'CLS-9',
            'programme_category' => ProgrammeCategory::School,
            'duration' => 1,
            'duration_type' => DurationType::Years,
            'fee' => 50000,
            'status' => CourseStatus::Active,
        ]);
        $session = $this->createAcademicSession();
        $batch = Batch::query()->create([
            'name' => 'Class 9-A',
            'section' => 'A',
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'status' => BatchStatus::Active,
        ]);
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();

        $this->expectException(ValidationException::class);

        app(ExamWindowService::class)->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Unit Test 1',
            'session_date' => '2026-07-15',
        ], $admin);
    }

    public function test_teacher_cannot_save_marks_when_window_is_not_open_and_admin_can_reopen(): void
    {
        [$admin, $batch, $lead, $subjectTeacher, $student] = $this->seedBatchWithStaffAndStudent();
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();
        $service = app(ExamWindowService::class);

        $window = $service->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Draft Exam',
            'session_date' => '2026-09-10',
            'open_immediately' => false,
        ], $admin);

        $session = ActivitySession::query()->findOrFail($window->subjects->first()->activity_session_id);

        try {
            app(ActivityAttendanceService::class)->saveMarks(
                $session,
                [$student->id => true],
                $subjectTeacher,
                [$student->id => ['marks_obtained' => 70]],
            );
            $this->fail('Teacher should not be able to save marks on a Draft exam.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $service->open($window->fresh(), $admin);

        try {
            $service->submit($window->fresh(), $lead);
            $this->fail('Lead teacher should not be able to submit with zero subjects entered.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        app(ActivityAttendanceService::class)->saveMarks(
            $session,
            [$student->id => true],
            $subjectTeacher,
            [$student->id => ['marks_obtained' => 70]],
        );

        $service->submit($window->fresh(), $lead);
        $this->assertSame(ExamWindowStatus::Submitted, $window->fresh()->status);

        $service->reopen($window->fresh(), $admin);
        $this->assertSame(ExamWindowStatus::Open, $window->fresh()->status);
    }

    /**
     * @return array{0: User, 1: Batch}
     */
    protected function seedBatchWithSubjects(): array
    {
        $admin = User::factory()->create(['is_active' => true]);
        Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin->assignRole(RoleName::SuperAdmin->value);
        $course = Course::query()->create([
            'name' => 'Class 10',
            'code' => 'CLS-10',
            'programme_category' => ProgrammeCategory::School,
            'duration' => 1,
            'duration_type' => DurationType::Years,
            'fee' => 80000,
            'status' => CourseStatus::Active,
        ]);

        app(CourseSubjectService::class)->sync($course, [
            ['name' => 'Mathematics', 'default_max_marks' => 100],
            ['name' => 'Science', 'default_max_marks' => 100],
        ]);

        $session = $this->createAcademicSession();
        $batch = Batch::query()->create([
            'name' => 'Class 10-A',
            'section' => 'A',
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'status' => BatchStatus::Active,
        ]);

        app(BatchSubjectService::class)->sync(
            $batch,
            $course->subjects()->ordered()->get()->map(fn ($subject): array => [
                'course_subject_id' => $subject->id,
                'name' => $subject->name,
                'default_max_marks' => $subject->default_max_marks,
            ])->all(),
        );

        return [$admin, $batch];
    }

    /**
     * @return array{0: User, 1: Batch, 2: User, 3: User, 4: \App\Models\Student}
     */
    protected function seedBatchWithStaffAndStudent(): array
    {
        [$admin, $batch] = $this->seedBatchWithSubjects();
        $course = Course::query()->findOrFail($batch->course_id);
        $subjects = $course->subjects()->ordered()->get();

        $lead = User::factory()->create(['is_active' => true]);
        $lead->assignRole(RoleName::Staff->value);
        $subjectTeacher = User::factory()->create(['is_active' => true]);
        $subjectTeacher->assignRole(RoleName::Staff->value);

        BatchStaffAssignment::query()->create([
            'batch_id' => $batch->id,
            'user_id' => $lead->id,
            'role' => BatchStaffRole::LeadTeacher,
        ]);

        BatchStaffAssignment::query()->create([
            'batch_id' => $batch->id,
            'user_id' => $subjectTeacher->id,
            'role' => BatchStaffRole::SubjectTeacher,
            'course_subject_id' => $subjects->first()->id,
        ]);

        $student = $this->createEnrolledStudentForBatch($batch, $admin);

        return [$admin, $batch, $lead, $subjectTeacher, $student];
    }

    protected function createAcademicSession(): AcademicSession
    {
        return AcademicSession::query()->create([
            'name' => '2025–26',
            'code' => '2025-26',
            'starts_on' => '2025-04-01',
            'ends_on' => '2026-03-31',
            'is_current' => true,
            'is_active' => true,
        ]);
    }

    protected function createEnrolledStudentForBatch(Batch $batch, User $staff): \App\Models\Student
    {
        $student = \App\Models\Student::query()->create([
            'name' => 'Exam Student',
            'father_name' => 'Parent',
            'date_of_birth' => '2010-05-15',
            'gender' => \App\Enums\Gender::Male,
            'mobile' => '9876500101',
            'status' => \App\Enums\StudentStatus::Enrolled,
        ]);

        $enquiry = \App\Models\Enquiry::query()->create([
            'student_id' => $student->id,
            'enquiry_number' => 'ENQ-EXAM-1',
            'course_id' => $batch->course_id,
            'lead_source' => \App\Enums\LeadSource::WalkIn,
            'meeting_for' => 'school',
            'visit_type' => 'first_visit',
            'latest_visit_status' => 'interested',
        ]);

        $admission = \App\Models\Admission::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-EXAM-1',
            'status' => \App\Enums\AdmissionStatus::Approved,
        ]);

        \App\Models\Enrollment::query()->create([
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $batch->course_id,
            'academic_session_id' => $batch->academic_session_id,
            'enrollment_number' => 'ROLL-1001',
            'enrolled_at' => now(),
            'status' => \App\Enums\EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        \App\Models\BatchStudent::query()->create([
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'is_active' => true,
            'assigned_at' => now(),
            'assigned_by_user_id' => $staff->id,
        ]);

        return $student;
    }

    public function test_exam_with_optional_practical_and_theory_marks_saves_and_formats_summaries(): void
    {
        [$admin, $batch] = $this->seedBatchWithSubjects();
        $student = $this->createEnrolledStudentForBatch($batch, $admin);
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();

        $subjects = $batch->subjects()->ordered()->get();
        $math = $subjects->firstWhere('name', 'Mathematics');
        $science = $subjects->firstWhere('name', 'Science');

        $window = app(ExamWindowService::class)->create([
            'batch_id' => $batch->id,
            'activity_type_id' => $examType->id,
            'test_name' => 'Half Yearly Practicals',
            'session_date' => '2026-08-10',
            'subject_configs' => [
                [
                    'course_subject_id' => $math->id,
                    'has_practical' => false,
                    'max_marks' => 100,
                ],
                [
                    'course_subject_id' => $science->id,
                    'has_practical' => true,
                    'theory_max_marks' => 70,
                    'practical_max_marks' => 30,
                ],
            ],
        ], $admin);

        $scienceWindowSubject = $window->subjects->firstWhere('course_subject_id', $science->id);
        $this->assertTrue((bool) $scienceWindowSubject->has_practical);
        $this->assertSame(100, $scienceWindowSubject->max_marks);
        $this->assertSame(70, $scienceWindowSubject->theory_max_marks);
        $this->assertSame(30, $scienceWindowSubject->practical_max_marks);

        app(\App\Services\StudentExamMarksWriter::class)->saveForGroup(
            $window->test_key,
            [
                $student->id => [
                    'Maths' => '95',
                    'Science' => ['theory' => '62', 'practical' => '28'],
                ],
            ],
            $admin,
        );

        $sheet = \App\Support\ExamTestGroupMatrix::markSheetForGroup($window->test_key);
        $this->assertNotNull($sheet);
        $row = $sheet['rows'][0];
        $this->assertSame('95 / 100', $row['cells']['Maths']['display']);
        $this->assertSame('90 / 100 (Th 62 + Pr 28)', $row['cells']['Science']['display']);

        $summaries = app(\App\Services\ActivityMarksWhatsAppService::class)->buildStudentMarksSummaries($window->test_key);
        $this->assertStringContainsString('Science: 90/100 (Th 62/70 + Pr 28/30)', $summaries[$student->id]);
        $this->assertStringContainsString('Maths: 95/100', $summaries[$student->id]);
    }

    public function test_create_exam_window_livewire_page_saves_practical_config(): void
    {
        [$admin, $batch] = $this->seedBatchWithSubjects();
        $examType = ActivityType::query()->where('slug', 'exam')->firstOrFail();

        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $subjects = $batch->subjects()->ordered()->get();
        $math = $subjects->firstWhere('name', 'Mathematics');
        $science = $subjects->firstWhere('name', 'Science');

        \Livewire\Livewire::test(\App\Filament\Pages\CreateExamWindowPage::class)
            ->fillForm([
                'batch_id' => $batch->id,
                'activity_type_id' => $examType->id,
                'test_name' => 'Livewire Practical Exam',
                'session_date' => '2026-09-10',
                'subject_configs' => [
                    [
                        'course_subject_id' => $math->id,
                        'subject_name' => 'Mathematics',
                        'has_practical' => false,
                        'max_marks' => 100,
                    ],
                    [
                        'course_subject_id' => $science->id,
                        'subject_name' => 'Science',
                        'has_practical' => true,
                        'theory_max_marks' => 70,
                        'practical_max_marks' => 30,
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $window = \App\Models\ExamWindow::query()->where('test_name', 'Livewire Practical Exam')->firstOrFail();
        $scienceSub = $window->subjects()->where('course_subject_id', $science->id)->firstOrFail();
        $this->assertTrue((bool) $scienceSub->has_practical);
        $this->assertSame(70, $scienceSub->theory_max_marks);
        $this->assertSame(30, $scienceSub->practical_max_marks);

        $this->createEnrolledStudentForBatch($batch, $admin);

        $sheet = \App\Support\ExamTestGroupMatrix::markSheetForGroup($window->test_key);
        $this->assertTrue((bool) ($sheet['subject_meta']['Science']['has_practical'] ?? false));
        $this->assertFalse((bool) ($sheet['subject_meta']['Maths']['has_practical'] ?? false));

        $cell = \App\Support\StudentExamMarksMatrix::sheetCell($sheet['rows'][0], 'Science');
        $this->assertTrue((bool) ($cell['has_practical'] ?? false));
        $this->assertSame(70.0, $cell['theory_max']);
        $this->assertSame(30.0, $cell['practical_max']);

        // Also verify TestMarksReviewPage renders Th/70 and Pr/30 in bulk edit mode
        \Livewire\Livewire::withQueryParams(['group' => $window->test_key, 'bulk' => '1'])
            ->test(\App\Filament\Pages\TestMarksReviewPage::class)
            ->assertSee('Th/70')
            ->assertSee('Pr/30');
    }
}
