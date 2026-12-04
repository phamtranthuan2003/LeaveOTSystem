<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDirectoryExclusionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $hr;

    private User $employee;

    private LeaveType $leaveType;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = $this->makeRole('admin', []);
        $hrRole = $this->makeRole('hr', ['leave.view.own', 'leave.view.all', 'ot.view.own', 'ot.view.all']);
        $employeeRole = $this->makeRole('employee', ['leave.view.own', 'leave.create', 'ot.view.own']);

        $this->department = Department::create(['code' => 'KT', 'name' => 'Phòng Kỹ thuật', 'level' => 1, 'active' => true]);

        $this->admin = $this->makeUser('Quản trị viên', 'admin@test.vn', 'ADM001', $adminRole->id);
        $this->hr = $this->makeUser('Nhân sự Hoa', 'hr@test.vn', 'HR001', $hrRole->id);
        $this->employee = $this->makeUser('Nhân viên Nam', 'employee@test.vn', 'NV001', $employeeRole->id);

        $this->leaveType = LeaveType::create([
            'code' => 'AL',
            'name' => 'Phép năm',
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
    }

    public function test_all_leave_list_hides_requests_from_admin_and_hr_accounts(): void
    {
        $this->makeLeave($this->admin);
        $this->makeLeave($this->hr);
        $this->makeLeave($this->employee);

        $this->actingAs($this->admin)
            ->get(route('leave.index', ['scope' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('Nhân viên Nam')
            ->assertDontSee('Nhân sự Hoa');

        $this->actingAs($this->hr)
            ->get(route('leave.index', ['scope' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('Nhân viên Nam')
            ->assertDontSee('Quản trị viên');
    }

    public function test_all_overtime_list_hides_requests_from_admin_and_hr_accounts(): void
    {
        $this->makeOvertime($this->admin);
        $this->makeOvertime($this->hr);
        $this->makeOvertime($this->employee);

        $this->actingAs($this->admin)
            ->get(route('overtime.index', ['scope' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('Nhân viên Nam')
            ->assertDontSee('Nhân sự Hoa');

        $this->actingAs($this->hr)
            ->get(route('overtime.index', ['scope' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('Nhân viên Nam')
            ->assertDontSee('Quản trị viên');
    }

    public function test_handover_picker_and_manager_pools_exclude_admin_and_hr_accounts(): void
    {
        $this->hr->update(['department_id' => $this->department->id]);
        $this->employee->update(['department_id' => $this->department->id]);

        $this->actingAs($this->employee)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertDontSee('Nhân sự Hoa');

        $this->actingAs($this->admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertDontSee('Nhân sự Hoa');

        $this->actingAs($this->admin)
            ->get(route('admin.departments.create'))
            ->assertOk()
            ->assertDontSee('Nhân sự Hoa');
    }

    private function makeLeave(User $user): LeaveRequest
    {
        return LeaveRequest::create([
            'code' => LeaveRequest::nextCode(),
            'user_id' => $user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-10',
            'day_type' => 'full',
            'total_days' => 1,
            'reason' => 'Đơn nghỉ phép dùng để kiểm tra phạm vi danh sách.',
            'status' => 'approved',
            'current_step' => 1,
            'total_steps' => 1,
            'balance_deducted' => false,
            'decided_at' => now(),
        ]);
    }

    private function makeOvertime(User $user): OvertimeRequest
    {
        return OvertimeRequest::create([
            'code' => OvertimeRequest::nextCode(),
            'user_id' => $user->id,
            'ot_date' => '2026-03-10',
            'start_time' => '17:30:00',
            'end_time' => '19:30:00',
            'hours' => 2,
            'ot_type' => 'weekday',
            'multiplier' => 1.5,
            'reason' => 'Đơn OT dùng để kiểm tra phạm vi danh sách.',
            'status' => 'approved',
            'current_step' => 1,
            'total_steps' => 1,
            'decided_at' => now(),
        ]);
    }

    private function makeRole(string $slug, array $permissionSlugs): Role
    {
        $role = Role::create(['slug' => $slug, 'name' => ucfirst($slug)]);

        foreach ($permissionSlugs as $permissionSlug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $permissionSlug],
                ['name' => $permissionSlug, 'group' => 'Test']
            );

            $role->permissions()->attach($permission->id);
        }

        return $role;
    }

    private function makeUser(string $name, string $email, string $employeeCode, int $roleId): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'employee_code' => $employeeCode,
            'password' => 'password123',
            'role_id' => $roleId,
            'status' => 'active',
        ]);
    }
}
