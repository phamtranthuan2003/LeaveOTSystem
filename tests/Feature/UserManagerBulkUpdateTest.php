<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagerBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Role $employeeRole;
    private User $managerA;
    private User $managerB;
    private User $staffOne;
    private User $staffTwo;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $this->employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        $this->admin = $this->makeUser('Quản trị viên', 'admin@test.vn', 'EVG-0001', $adminRole->id);
        $this->managerA = $this->makeUser('Manager A', 'manager.a@test.vn', 'EVG-1001');
        $this->managerB = $this->makeUser('Manager B', 'manager.b@test.vn', 'EVG-1002');
        $this->staffOne = $this->makeUser('Staff One', 'staff.one@test.vn', 'EVG-2001');
        $this->staffTwo = $this->makeUser('Staff Two', 'staff.two@test.vn', 'EVG-2002');
    }

    public function test_page_shows_two_columns_with_searchable_manager_pickers(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.managers'))
            ->assertOk()
            ->assertSee('Nhân sự')
            ->assertSee('Quản lý trực tiếp')
            ->assertSee('data-searchable', false)
            ->assertSee('name="managers['.$this->staffOne->id.']"', false)
            ->assertSee('Manager A')
            ->assertSee('Manager B');
    }

    public function test_bulk_update_saves_changed_managers_and_clears_blank_ones(): void
    {
        $this->staffTwo->update(['manager_id' => $this->managerA->id]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.managers.update'), [
                'managers' => [
                    $this->staffOne->id => $this->managerB->id,
                    $this->staffTwo->id => '',
                ],
            ])
            ->assertRedirect(route('admin.users.managers'))
            ->assertSessionHas('success');

        $this->assertSame($this->managerB->id, $this->staffOne->fresh()->manager_id);
        $this->assertNull($this->staffTwo->fresh()->manager_id);
    }

    public function test_bulk_update_reports_invalid_rows_without_saving_anything(): void
    {
        $inactive = $this->makeUser('Inactive Manager', 'inactive@test.vn', 'EVG-1005');
        $inactive->update(['status' => 'inactive']);

        $this->actingAs($this->admin)
            ->post(route('admin.users.managers.update'), [
                'managers' => [
                    $this->staffOne->id => $inactive->id,
                    $this->staffTwo->id => $this->managerA->id,
                    $this->managerA->id => $this->managerA->id,
                ],
            ])
            ->assertSessionHasErrors('managers');

        $this->assertNull($this->staffOne->fresh()->manager_id);
        $this->assertNull($this->staffTwo->fresh()->manager_id);
        $this->assertNull($this->managerA->fresh()->manager_id);

        $messages = implode(' ', session('errors')->get('managers'));
        $this->assertStringContainsString('không còn hoạt động', $messages);
        $this->assertStringContainsString('chính mình', $messages);
    }

    public function test_bulk_update_rejects_subordinate_as_manager(): void
    {
        $subordinate = $this->makeUser('Subordinate', 'sub@test.vn', 'EVG-2003', null, $this->staffOne->id);

        $this->actingAs($this->admin)
            ->post(route('admin.users.managers.update'), [
                'managers' => [
                    $this->staffOne->id => $subordinate->id,
                ],
            ])
            ->assertSessionHasErrors('managers');

        $this->assertNull($this->staffOne->fresh()->manager_id);
    }

    public function test_bulk_update_rejects_cycle_created_across_submitted_rows(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.managers.update'), [
                'managers' => [
                    $this->staffOne->id => $this->staffTwo->id,
                    $this->staffTwo->id => $this->staffOne->id,
                ],
            ])
            ->assertSessionHasErrors('managers');

        $this->assertNull($this->staffOne->fresh()->manager_id);
        $this->assertNull($this->staffTwo->fresh()->manager_id);
    }

    public function test_employee_cannot_open_or_submit_the_bulk_manager_screen(): void
    {
        $employee = $this->makeUser('Nhân viên', 'nhanvien@test.vn', 'EVG-3001');

        $this->actingAs($employee)
            ->get(route('admin.users.managers'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('admin.users.managers.update'), [
                'managers' => [$employee->id => $this->managerA->id],
            ])
            ->assertForbidden();
    }

    private function makeUser(string $name, string $email, string $employeeCode, ?int $roleId = null, ?int $managerId = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'employee_code' => $employeeCode,
            'password' => 'password123',
            'role_id' => $roleId ?? $this->employeeRole->id,
            'manager_id' => $managerId,
            'status' => 'active',
        ]);
    }
}
