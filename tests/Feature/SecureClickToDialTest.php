<?php

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Filament\Pages\CallQueuePage;
use App\Filament\Pages\StudentProfilePage;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\User;
use App\Services\CrmPermissionSyncService;
use App\Services\EnquiryService;
use App\Services\LeadAssignmentService;
use App\Services\SecureDialService;
use App\Support\CrmAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecureClickToDialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmPermissionSyncService::class)->sync();
    }

    public function test_masked_telecaller_never_sees_phone_digits_in_html_but_can_secure_dial_assigned_lead(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createMaskedCounsellor('Masked Priya');
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Secret Phone Lead',
            'mobile' => '9876549999',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->assignForCalling($enquiry, $caller, $admin);

        $this->assertFalse(CrmAccess::canViewStudentMobile($caller));
        $this->assertTrue(CrmAccess::canDialStudent($caller, $enquiry->student));

        $this->actingAs($caller);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Call Queue hides the real digits completely in HTML & Livewire payload, while showing Call Now (Protected)
        $queueComponent = Livewire::test(CallQueuePage::class)
            ->assertOk()
            ->assertSee('Secret Phone Lead')
            ->assertSee('Hidden')
            ->assertSee('Protected')
            ->assertDontSee('9876549999');

        $this->assertNull($queueComponent->get('currentLead.mobile_raw'));
        $this->assertTrue((bool) $queueComponent->get('currentLead.can_dial'));

        // Clicking Call Now (Protected) dispatches transient tel: launch + logs audit entry
        $queueComponent
            ->call('initiateSecureDial', $enquiry->student_id)
            ->assertDispatched('crm-secure-dial-launch', function (string $name, array $params) use ($enquiry): bool {
                return ($params['student_id'] ?? null) === $enquiry->student_id
                    && ($params['tel_url'] ?? null) === 'tel:+919876549999'
                    && ($params['phone_label'] ?? null) === 'Hidden';
            });

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Secure Masked Dial Initiated',
            'auditable_id' => $enquiry->student_id,
            'user_id' => $caller->id,
        ]);

        // Student Profile also hides digits completely from HTML while enabling protected click-to-dial
        Livewire::test(StudentProfilePage::class, ['record' => $enquiry->student])
            ->assertOk()
            ->assertSee('Hidden')
            ->assertSee('Call (Protected)')
            ->assertDontSee('9876549999')
            ->call('initiateSecureDial', $enquiry->student_id)
            ->assertDispatched('crm-secure-dial-launch');
    }

    public function test_masked_telecaller_cannot_dial_unassigned_or_other_callers_lead(): void
    {
        $admin = $this->createAdmin();
        $callerA = $this->createMaskedCounsellor('Caller A');
        $callerB = $this->createMaskedCounsellor('Caller B');
        $course = $this->createCourse();

        $otherLead = app(EnquiryService::class)->create([
            'name' => 'Other Caller Lead',
            'mobile' => '9876548888',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->assignForCalling($otherLead, $callerB, $admin);

        $this->assertFalse(CrmAccess::canDialStudent($callerA, $otherLead->student));

        $this->expectException(ValidationException::class);

        app(SecureDialService::class)->authorizeAndBuildDialPayload($callerA, $otherLead->student);
    }

    public function test_masked_dial_enforces_hourly_anti_harvest_limit_with_redial_grace(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createMaskedCounsellor('Rate Limited Caller');
        $course = $this->createCourse();
        $dialService = app(SecureDialService::class);

        $students = [];
        for ($i = 1; $i <= SecureDialService::MAX_MASKED_DIALS_PER_HOUR + 1; $i++) {
            $mobile = '98765'.str_pad((string) (10000 + $i), 5, '0', STR_PAD_LEFT);
            $enquiry = app(EnquiryService::class)->create([
                'name' => 'Batch Lead '.$i,
                'mobile' => $mobile,
                'course_id' => $course->id,
            ], null, LeadSource::Website);
            app(LeadAssignmentService::class)->assignForCalling($enquiry, $caller, $admin);
            $students[] = $enquiry->student->fresh();
        }

        // First 30 distinct leads succeed
        for ($i = 0; $i < SecureDialService::MAX_MASKED_DIALS_PER_HOUR; $i++) {
            $payload = $dialService->authorizeAndBuildDialPayload($caller, $students[$i]);
            $this->assertTrue($payload['masked_mode']);
        }

        // Re-dialing the same lead within 5-minute grace still succeeds (does not burn quota)
        $redialPayload = $dialService->authorizeAndBuildDialPayload($caller, $students[0]);
        $this->assertSame($students[0]->id, $redialPayload['student_id']);

        // 31st distinct lead in the same hour is blocked and audited
        $blocked = false;
        try {
            $dialService->authorizeAndBuildDialPayload($caller, $students[SecureDialService::MAX_MASKED_DIALS_PER_HOUR]);
        } catch (ValidationException $e) {
            $blocked = true;
            $this->assertArrayHasKey('dial_limit', $e->errors());
        }

        $this->assertTrue($blocked, 'Expected 31st distinct masked dial in 1 hour to be blocked');
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'Secure Dial Limit Blocked')
                ->where('user_id', $caller->id)
                ->exists(),
        );
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Super Admin']);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    protected function createMaskedCounsellor(string $name): User
    {
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => StaffJobRole::Counsellor->value, 'guard_name' => 'web']);

        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->assignRole(RoleName::Staff->value);
        $user->givePermissionTo(CrmPermission::LeadsCall->value);
        CrmAccess::setStudentMobileVisibility($user, false);

        return $user->fresh();
    }

    protected function createCourse(): Course
    {
        return Course::query()->create([
            'name' => 'Foundation '.uniqid(),
            'code' => 'FND-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 75000,
            'status' => CourseStatus::Active,
        ]);
    }
}
