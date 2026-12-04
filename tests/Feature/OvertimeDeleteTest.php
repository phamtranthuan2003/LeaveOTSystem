<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AttachmentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OvertimeDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $hr;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = $this->makeRole('admin', []);
        $hrRole = $this->makeRole('hr', ['ot.view.own', 'ot.view.all', 'ot.delete']);
        $employeeRole = $this->makeRole('employee', ['ot.view.own', 'ot.create']);

        $this->admin = $this->makeUser('Quản trị viên', 'admin@test.vn', $adminRole->id);
        $this->hr = $this->makeUser('Nhân sự Hoa', 'hr@test.vn', $hrRole->id);
        $this->employee = $this->makeUser('Nhân viên Nam', 'employee@test.vn', $employeeRole->id);
    }

    public function test_admin_can_delete_approved_overtime_with_its_approvals(): void
    {
        $overtime = $this->makeOvertime('approved');
        $approval = Approval::create([
            'approvable_type' => 'overtime',
            'approvable_id' => $overtime->id,
            'step' => 1,
            'approver_id' => $this->admin->id,
            'approver_role' => 'manager',
            'status' => 'approved',
            'acted_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('overtime.destroy', $overtime), ['scope' => 'all'])
            ->assertRedirect(route('overtime.index', ['scope' => 'all']))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('overtime_requests', ['id' => $overtime->id]);
        $this->assertDatabaseMissing('approvals', ['id' => $approval->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'overtime.delete']);
    }

    public function test_hr_with_permission_can_delete_approved_overtime(): void
    {
        $overtime = $this->makeOvertime('approved');

        $this->actingAs($this->hr)
            ->delete(route('overtime.destroy', $overtime))
            ->assertRedirect(route('overtime.index', ['scope' => 'all']))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('overtime_requests', ['id' => $overtime->id]);
    }

    public function test_employee_without_permission_cannot_delete_overtime(): void
    {
        $overtime = $this->makeOvertime('approved');

        $this->actingAs($this->employee)
            ->delete(route('overtime.destroy', $overtime))
            ->assertForbidden();

        $this->assertDatabaseHas('overtime_requests', ['id' => $overtime->id]);
    }

    public function test_delete_buttons_are_visible_only_with_permission(): void
    {
        $overtime = $this->makeOvertime('approved');
        $confirm = 'Xoá vĩnh viễn đơn OT '.$overtime->code;

        $this->actingAs($this->admin)
            ->get(route('overtime.index', ['scope' => 'all']))
            ->assertOk()
            ->assertSee($confirm);

        $this->actingAs($this->admin)
            ->get(route('overtime.show', $overtime))
            ->assertOk()
            ->assertSee($confirm);

        $this->actingAs($this->employee)
            ->get(route('overtime.index'))
            ->assertOk()
            ->assertDontSee($confirm);

        $this->actingAs($this->employee)
            ->get(route('overtime.show', $overtime))
            ->assertOk()
            ->assertDontSee($confirm);
    }

    public function test_deleting_overtime_removes_its_attachment_file(): void
    {
        $root = storage_path('framework/testing/uploads');
        config(['filesystems.uploads_root' => $root]);

        $overtime = $this->makeOvertime('pending');
        $relative = 'uploads/attachments/overtime/'.$overtime->code.'-test/evidence.webp';
        $absolute = AttachmentStorage::path($relative);

        File::ensureDirectoryExists(dirname($absolute));
        file_put_contents($absolute, 'evidence');
        $overtime->update(['attachment' => $relative]);

        $this->actingAs($this->admin)
            ->delete(route('overtime.destroy', $overtime))
            ->assertSessionHas('success');

        $this->assertFileDoesNotExist($absolute);

        File::deleteDirectory($root);
    }

    private function makeOvertime(string $status): OvertimeRequest
    {
        return OvertimeRequest::create([
            'code' => OvertimeRequest::nextCode(),
            'user_id' => $this->employee->id,
            'ot_date' => '2026-03-10',
            'start_time' => '17:30:00',
            'end_time' => '19:30:00',
            'hours' => 2,
            'ot_type' => 'weekday',
            'multiplier' => 1.5,
            'reason' => 'Đơn OT dùng để kiểm tra chức năng xoá.',
            'status' => $status,
            'current_step' => 1,
            'total_steps' => 1,
            'decided_at' => $status === 'approved' ? now() : null,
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

    private function makeUser(string $name, string $email, int $roleId): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
            'role_id' => $roleId,
            'status' => 'active',
        ]);
    }
}
