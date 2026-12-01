<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InternProbationLeavePolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $intern;
    private User $probation;
    private User $employee;
    private LeaveType $annual;
    private LeaveType $unpaid;
    private LeaveType $sick;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0));

        $internRole = $this->makeRole('tts', 'Thực Tập Sinh');
        $probationRole = $this->makeRole('thu-viec-tts', 'Thử việc');
        $employeeRole = $this->makeRole('employee', 'Nhân viên');
        $hrRole = $this->makeRole('hr', 'Nhân sự');

        foreach ([$internRole, $probationRole, $employeeRole] as $role) {
            $this->grant($role, ['leave.create', 'leave.view.own', 'leave.edit', 'leave.cancel.own']);
        }

        $this->intern = $this->makeUser('intern@test.vn', $internRole, 'Thực tập sinh');
        $this->probation = $this->makeUser('probation@test.vn', $probationRole, 'Thử việc');
        $this->employee = $this->makeUser('employee@test.vn', $employeeRole, 'Nhân viên');
        $this->makeUser('hr@test.vn', $hrRole, 'Nhân sự');

        $this->annual = $this->makeType('CL', 'Nghỉ phép năm', 12, true);
        $this->unpaid = $this->makeType('UL', 'Nghỉ không lương', 0, false);
        $this->sick = $this->makeType('SL', 'Nghỉ ốm', 10, false);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_intern_create_form_only_lists_unpaid_late_early_and_business_trip(): void
    {
        $this->actingAs($this->intern)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Nghỉ không lương')
            ->assertSee('Đi muộn / về sớm')
            ->assertSee('Đi công tác')
            ->assertDontSee('Nghỉ phép năm')
            ->assertDontSee('Nghỉ ốm');
    }

    public function test_probation_create_form_lists_all_types_except_annual_leave(): void
    {
        $this->actingAs($this->probation)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Nghỉ không lương')
            ->assertSee('Nghỉ ốm')
            ->assertSee('Đi muộn / về sớm')
            ->assertSee('Đi công tác')
            ->assertDontSee('Nghỉ phép năm');
    }

    public function test_regular_employee_still_sees_annual_leave_on_create_form(): void
    {
        $this->actingAs($this->employee)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Nghỉ phép năm')
            ->assertSee('Nghỉ ốm');
    }

    public function test_intern_cannot_submit_annual_or_sick_leave(): void
    {
        $this->actingAs($this->intern)
            ->post(route('leave.store'), $this->leavePayload($this->annual->id))
            ->assertSessionHasErrors('leave_type_id');

        $this->actingAs($this->intern)
            ->post(route('leave.store'), $this->leavePayload($this->sick->id))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_intern_can_submit_unpaid_leave(): void
    {
        $this->actingAs($this->intern)
            ->post(route('leave.store'), $this->leavePayload($this->unpaid->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $this->intern->id,
            'leave_type_id' => $this->unpaid->id,
        ]);
    }

    public function test_probation_cannot_submit_annual_leave_but_can_submit_sick_leave(): void
    {
        $this->actingAs($this->probation)
            ->post(route('leave.store'), $this->leavePayload($this->annual->id))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertDatabaseCount('leave_requests', 0);

        $this->actingAs($this->probation)
            ->post(route('leave.store'), $this->leavePayload($this->sick->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $this->probation->id,
            'leave_type_id' => $this->sick->id,
        ]);
    }

    public function test_regular_employee_can_submit_annual_leave(): void
    {
        LeaveBalance::create([
            'user_id' => $this->employee->id,
            'year' => LeaveBalance::yearFor($this->annual, now()),
            'leave_type_id' => $this->annual->id,
            'entitled_days' => 5,
            'used_days' => 0,
            'carried_over' => 0,
        ]);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->leavePayload($this->annual->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $this->employee->id,
            'leave_type_id' => $this->annual->id,
        ]);
    }

    public function test_edit_page_and_update_keep_intern_out_of_annual_leave(): void
    {
        $leave = LeaveRequest::create([
            'code' => LeaveRequest::nextCode(),
            'user_id' => $this->intern->id,
            'leave_type_id' => $this->unpaid->id,
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-03',
            'day_type' => 'full',
            'total_days' => 1,
            'reason' => 'Nghỉ không lương để giải quyết việc gia đình.',
            'status' => 'pending',
            'current_step' => 1,
            'total_steps' => 1,
            'balance_deducted' => false,
        ]);

        $this->actingAs($this->intern)
            ->get(route('leave.edit', $leave))
            ->assertOk()
            ->assertSee('Nghỉ không lương')
            ->assertDontSee('Nghỉ phép năm');

        $this->actingAs($this->intern)
            ->put(route('leave.update', $leave), $this->leavePayload($this->annual->id))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'leave_type_id' => $this->unpaid->id,
        ]);
    }

    public function test_monthly_accrual_skips_interns_but_still_accrues_for_probation(): void
    {
        $this->artisan('leave:accrue-personal')->assertSuccessful();

        $this->assertDatabaseMissing('leave_balances', [
            'user_id' => $this->intern->id,
            'leave_type_id' => $this->annual->id,
        ]);

        $probation = $this->annualBalance($this->probation);
        $this->assertNotNull($probation);
        $this->assertSame(1.0, (float) $probation->entitled_days);
        $this->assertSame('2026-12', $probation->last_accrual_month);

        $employee = $this->annualBalance($this->employee);
        $this->assertNotNull($employee);
        $this->assertSame(1.0, (float) $employee->entitled_days);
    }

    private function leavePayload(int $leaveTypeId): array
    {
        return [
            'leave_type_id' => $leaveTypeId,
            'start_date' => '2026-12-02',
            'end_date' => '2026-12-02',
            'day_type' => 'full',
            'reason' => 'Đơn dùng để kiểm tra chính sách nghỉ phép theo vai trò.',
        ];
    }

    private function annualBalance(User $user): ?LeaveBalance
    {
        return LeaveBalance::where('user_id', $user->id)
            ->where('leave_type_id', $this->annual->id)
            ->first();
    }

    private function makeType(string $code, string $name, float $days, bool $deduct): LeaveType
    {
        return LeaveType::create([
            'code' => $code,
            'name' => $name,
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#2f6bff',
            'default_days' => $days,
            'deduct_balance' => $deduct,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
    }

    private function makeRole(string $slug, string $name): Role
    {
        return Role::create(['slug' => $slug, 'name' => $name]);
    }

    private function grant(Role $role, array $slugs): void
    {
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'group' => 'Test']
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    private function makeUser(string $email, Role $role, string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
            'role_id' => $role->id,
            'status' => 'active',
        ]);
    }
}
