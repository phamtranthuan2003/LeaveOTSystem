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
use Tests\TestCase;

class LeaveRequestEditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $editor;
    private User $hrUser;
    private User $admin;
    private User $outsider;
    private LeaveType $leaveType;
    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();

        $employeeRole = $this->makeRole('employee', ['leave.create', 'leave.view.own']);
        $staffRole = $this->makeRole('staff', ['leave.create', 'leave.view.own', 'leave.edit']);
        $hrRole = $this->makeRole('hr', ['leave.view.all', 'leave.edit.all']);
        $adminRole = $this->makeRole('admin', []);

        $this->outsider = $this->makeUser('employee@test.vn', $employeeRole, 'Nhân viên');
        $this->owner = $this->makeUser('owner@test.vn', $employeeRole, 'Người nghỉ phép');
        $this->editor = $this->makeUser('staff@test.vn', $staffRole, 'Nhân viên có quyền sửa');
        $this->hrUser = $this->makeUser('hr@test.vn', $hrRole, 'Nhân sự');
        $this->admin = $this->makeUser('admin@test.vn', $adminRole, 'Quản trị viên');

        $this->leaveType = LeaveType::create([
            'code' => 'CL',
            'name' => 'Phép năm',
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);

        $this->start = now()->startOfDay()->next(Carbon::MONDAY);

        foreach ([$this->owner, $this->editor] as $user) {
            LeaveBalance::create([
                'user_id' => $user->id,
                'year' => $this->start->year,
                'leave_type_id' => $this->leaveType->id,
                'entitled_days' => 10,
                'used_days' => 2,
                'carried_over' => 0,
            ]);
        }
    }

    public function test_permission_holder_can_edit_their_own_pending_leave_and_balance_is_reconciled(): void
    {
        $leave = $this->makeLeave($this->editor);

        $this->actingAs($this->editor)
            ->get(route('leave.edit', $leave))
            ->assertOk()
            ->assertSee('Chỉnh sửa đơn nghỉ phép')
            ->assertSee($leave->code);

        $this->actingAs($this->editor)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('success');

        $this->assertSame(3.0, $leave->fresh()->total_days);
        $this->assertSame(3.0, $this->balanceOf($this->editor));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->editor->id,
            'action' => 'update',
            'module' => 'leave',
        ]);
    }

    public function test_permission_holder_cannot_edit_another_users_leave(): void
    {
        $leave = $this->makeLeave($this->owner);

        $this->actingAs($this->editor)
            ->get(route('leave.edit', $leave))
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertForbidden();

        $this->assertSame(2.0, $leave->fresh()->total_days);
        $this->assertSame(2.0, $this->balanceOf($this->owner));
    }

    public function test_hr_role_can_edit_any_leave_with_the_explicit_permission(): void
    {
        $this->assertTrue($this->hrUser->hasPermission('leave.edit.all'));
        $leave = $this->makeLeave($this->owner);

        $this->actingAs($this->hrUser)
            ->get(route('leave.edit', $leave))
            ->assertOk();

        $this->actingAs($this->hrUser)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('success');

        $this->assertSame(3.0, $leave->fresh()->total_days);
        $this->assertSame(3.0, $this->balanceOf($this->owner));
    }

    public function test_admin_role_can_edit_any_leave(): void
    {
        $leave = $this->makeLeave($this->owner);

        $this->actingAs($this->admin)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('success');

        $this->assertSame(3.0, $leave->fresh()->total_days);
    }

    public function test_edit_is_blocked_without_permission(): void
    {
        $leave = $this->makeLeave($this->owner);

        $this->actingAs($this->outsider)
            ->get(route('leave.edit', $leave))
            ->assertForbidden();

        $this->actingAs($this->outsider)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertForbidden();

        $this->assertSame(2.0, $leave->fresh()->total_days);
    }

    public function test_edit_is_blocked_once_an_approval_step_was_processed(): void
    {
        $leave = $this->makeLeave($this->owner);
        $leave->approvals()->create([
            'step' => 1,
            'approver_id' => $this->hrUser->id,
            'approver_role' => 'hr',
            'status' => 'approved',
            'acted_at' => now(),
        ]);

        $this->actingAs($this->hrUser)
            ->get(route('leave.edit', $leave))
            ->assertForbidden();

        $this->actingAs($this->hrUser)
            ->put(route('leave.update', $leave), $this->payload(3))
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('error');

        $this->assertSame(2.0, $leave->fresh()->total_days);
    }

    public function test_edit_fails_when_balance_is_not_enough_and_rolls_back(): void
    {
        $leave = $this->makeLeave($this->owner);
        LeaveBalance::where('user_id', $this->owner->id)->update(['entitled_days' => 2, 'used_days' => 2]);

        $this->actingAs($this->hrUser)
            ->put(route('leave.update', $leave), $this->payload(4))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertSame(2.0, $leave->fresh()->total_days);
        $this->assertSame(2.0, $this->balanceOf($this->owner));
    }

    public function test_edit_permission_appears_in_the_permission_matrix(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Chỉnh sửa đơn nghỉ phép')
            ->assertSee('Chỉnh sửa đơn nghỉ phép của người khác');
    }

    private function payload(int $days): array
    {
        return [
            'leave_type_id' => $this->leaveType->id,
            'start_date' => $this->start->toDateString(),
            'end_date' => $this->start->copy()->addDays($days - 1)->toDateString(),
            'day_type' => 'full',
            'reason' => 'Cập nhật lại lịch nghỉ theo kế hoạch mới.',
        ];
    }

    private function balanceOf(User $user): float
    {
        return (float) LeaveBalance::where('user_id', $user->id)
            ->where('leave_type_id', $this->leaveType->id)
            ->value('used_days');
    }

    private function makeLeave(User $owner): LeaveRequest
    {
        return LeaveRequest::create([
            'code' => LeaveRequest::nextCode(),
            'user_id' => $owner->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => $this->start->toDateString(),
            'end_date' => $this->start->copy()->addDay()->toDateString(),
            'day_type' => 'full',
            'total_days' => 2,
            'reason' => 'Nghỉ phép cá nhân cần xử lý việc gia đình.',
            'status' => 'pending',
            'current_step' => 1,
            'total_steps' => 1,
            'balance_deducted' => true,
        ]);
    }

    private function makeRole(string $slug, array $permissions): Role
    {
        $role = Role::create(['slug' => $slug, 'name' => ucfirst($slug)]);

        $role->permissions()->attach(
            collect($permissions)->map(fn (string $slug) => Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug]
            )->id)
        );

        return $role;
    }

    private function makeUser(string $email, Role $role, string $name): User
    {
        return User::create([
            'role_id' => $role->id,
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('Password@123'),
            'position' => 'Nhân viên',
            'active' => true,
            'status' => 'active',
        ]);
    }
}