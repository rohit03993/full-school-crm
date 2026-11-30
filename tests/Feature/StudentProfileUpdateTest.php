<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentMobileService;
use App\Services\StudentUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_update_student_profile_details(): void
    {
        $staff = $this->createStaffUser();

        $student = Student::query()->create([
            'name' => 'Quick Lead',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enquiry,
            'portal_password' => app(\App\Services\StudentAuthService::class)->hashForNewStudent(),
        ]);

        $updated = app(StudentUpdateService::class)->update($student, [
            'name' => 'Rohit Kumar',
            'mobile' => '9876543210',
            'father_name' => 'Anand Singh',
            'date_of_birth' => '2002-02-02',
            'gender' => Gender::Male->value,
            'email' => 'rohit@example.com',
            'city' => 'Agra',
            'category' => 'general',
        ], $staff);

        $this->assertSame('Rohit Kumar', $updated->name);
        $this->assertSame('Anand Singh', $updated->father_name);
        $this->assertSame('Agra', $updated->city);
        $this->assertNotNull($updated->portal_password);
    }

    public function test_staff_can_update_primary_and_alternate_mobile(): void
    {
        $staff = $this->createStaffUser();

        $student = Student::query()->create([
            'name' => 'Mobile Update',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $updated = app(StudentUpdateService::class)->update($student, [
            'name' => 'Mobile Update',
            'mobile' => '9811000005',
            'alternate_mobile' => '9811000099',
            'category' => 'general',
        ], $staff);

        $this->assertSame('9811000005', $updated->mobile);
        $this->assertSame('9811000099', $updated->alternate_mobile);
    }

    public function test_same_primary_mobile_is_allowed_for_siblings(): void
    {
        $other = Student::query()->create([
            'name' => 'Other Student',
            'mobile' => '9811000008',
            'status' => StudentStatus::Enrolled,
        ]);

        $student = Student::query()->create([
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $phones = app(StudentMobileService::class)->validateForUpdate($student, '9811000008', null);

        $this->assertSame('9811000008', $phones['mobile']);
        $this->assertSame('9811000008', $other->fresh()->mobile);
    }

    public function test_alternate_mobile_may_match_another_students_number(): void
    {
        Student::query()->create([
            'name' => 'Other Student',
            'mobile' => '9811000011',
            'status' => StudentStatus::Enrolled,
        ]);

        $student = Student::query()->create([
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $phones = app(StudentMobileService::class)->validateForUpdate($student, '9811000001', '9811000011');

        $this->assertSame('9811000011', $phones['alternate_mobile']);
    }

    public function test_super_admin_can_reuse_another_students_mobile_as_alternate(): void
    {
        $admin = $this->createSuperAdminUser();

        Student::query()->create([
            'name' => 'Other Student',
            'mobile' => '9811000011',
            'status' => StudentStatus::Enrolled,
        ]);

        $student = Student::query()->create([
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $updated = app(StudentUpdateService::class)->update($student, [
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'alternate_mobile' => '9811000011',
            'category' => 'general',
        ], $admin);

        $this->assertSame('9811000011', $updated->alternate_mobile);
    }

    public function test_super_admin_can_reuse_another_students_primary_mobile(): void
    {
        $admin = $this->createSuperAdminUser();

        $other = Student::query()->create([
            'name' => 'Other Student',
            'mobile' => '9811000022',
            'status' => StudentStatus::Enrolled,
        ]);

        $student = Student::query()->create([
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $updated = app(StudentUpdateService::class)->update($student, [
            'name' => 'Current Student',
            'mobile' => '9811000022',
            'category' => 'general',
        ], $admin);

        $this->assertSame('9811000022', $updated->mobile);
        $this->assertSame('9811000022', $other->fresh()->mobile);
        $this->assertNull($other->fresh()->mobile_import_note);
        $this->assertTrue(app(StudentMobileService::class)->siblingsOf($updated)->contains('id', $other->id));
    }

    public function test_super_admin_can_reuse_soft_deleted_students_primary_mobile(): void
    {
        $admin = $this->createSuperAdminUser();

        $other = Student::query()->create([
            'name' => 'Deleted Student',
            'mobile' => '9811000033',
            'status' => StudentStatus::Enrolled,
        ]);
        $other->delete();

        $student = Student::query()->create([
            'name' => 'Current Student',
            'mobile' => '9811000001',
            'status' => StudentStatus::Enrolled,
        ]);

        $updated = app(StudentUpdateService::class)->update($student, [
            'name' => 'Current Student',
            'mobile' => '9811000033',
            'category' => 'general',
        ], $admin);

        $this->assertSame('9811000033', $updated->mobile);
        $this->assertSame('9811000033', $other->fresh()->mobile);
    }

    protected function createStaffUser(): User
    {
        Role::findOrCreate(RoleName::Staff->value);

        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $user->assignRole(RoleName::Staff->value);

        return $user;
    }

    protected function createSuperAdminUser(): User
    {
        Role::findOrCreate(RoleName::SuperAdmin->value);

        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }
}
