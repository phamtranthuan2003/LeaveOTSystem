<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagerDepartmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Role $employeeRole;
    private Department $sales;
    private Department $tech;
    private User $salesManager;
    private User $techManager;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $this->employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        $this->admin = User::create([
            'name' => 'Quản trị viên',
            'email' => 'admin@test.vn',
            'password' => 'password123',
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);

        $this->sales = Department::create(['code' => 'SALE', 'name' => 'Phòng Kinh doanh', 'level' => 1, 'active' => true]);
        $this->tech = Department::create(['code' => 'TECH', 'name' => 'Phòng Kỹ thuật', 'level' => 1, 'active' => true]);

        $this->salesManager = $this->makeUser('Manager A', 'manager.a@test.vn', $this->sales->id);
        $this->techManager = $this->makeUser('Manager B', 'manager.b@test.vn', $this->tech->id);
    }

    public function test_create_page_lists_all_active_staff_as_manager_options(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('Tìm quản lý…')
            ->assertSee('Manager A')
            ->assertSee('Manager B')
            ->assertDontSee('cùng phòng ban')
            ->assertDontSee('data-manager-scope', false);
    }

    public function test_store_accepts_manager_from_another_department(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'cross.dept@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->techManager->id,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame(
            $this->techManager->id,
            User::where('email', 'cross.dept@test.vn')->firstOrFail()->manager_id
        );
    }

    public function test_store_accepts_manager_without_department(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'no.dept@test.vn',
                'department_id' => null,
                'manager_id' => $this->salesManager->id,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame(
            $this->salesManager->id,
            User::where('email', 'no.dept@test.vn')->firstOrFail()->manager_id
        );
    }

    public function test_store_rejects_inactive_manager(): void
    {
        $this->techManager->update(['status' => 'inactive']);

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'inactive.manager@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->techManager->id,
            ]))
            ->assertSessionHasErrors('manager_id');

        $this->assertDatabaseMissing('users', ['email' => 'inactive.manager@test.vn']);
    }

    public function test_store_accepts_same_department_manager_and_manager_can_serve_many_people(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'staff.one@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->salesManager->id,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'staff.two@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->salesManager->id,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame(2, $this->salesManager->directReports()->count());
        $this->assertSame(
            $this->salesManager->id,
            User::where('email', 'staff.one@test.vn')->firstOrFail()->manager_id
        );
        $this->assertSame(
            $this->salesManager->id,
            User::where('email', 'staff.two@test.vn')->firstOrFail()->manager_id
        );
    }

    public function test_update_allows_cross_department_manager(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', $this->sales->id, $this->salesManager->id);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $staff), $this->payload([
                'email' => 'staff.one@test.vn',
                'department_id' => $this->tech->id,
                'manager_id' => $this->salesManager->id,
            ], $staff))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame($this->tech->id, $staff->fresh()->department_id);
        $this->assertSame($this->salesManager->id, $staff->fresh()->manager_id);
    }

    public function test_update_allows_fixing_manager_when_department_changes(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', $this->sales->id, $this->salesManager->id);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $staff), $this->payload([
                'email' => 'staff.one@test.vn',
                'department_id' => $this->tech->id,
                'manager_id' => $this->techManager->id,
            ], $staff))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame($this->tech->id, $staff->fresh()->department_id);
        $this->assertSame($this->techManager->id, $staff->fresh()->manager_id);
    }

    public function test_update_keeps_legacy_cross_department_manager_when_manager_and_department_untouched(): void
    {
        $staff = $this->makeUser('Legacy Staff', 'legacy@test.vn', $this->sales->id, $this->techManager->id);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $staff), $this->payload([
                'name' => 'Legacy Staff Renamed',
                'email' => 'legacy@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->techManager->id,
            ], $staff))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertSame('Legacy Staff Renamed', $staff->fresh()->name);
        $this->assertSame($this->techManager->id, $staff->fresh()->manager_id);
    }

    public function test_update_rejects_manager_that_would_create_a_cycle(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', $this->sales->id, $this->salesManager->id);
        $subordinate = $this->makeUser('Subordinate', 'sub@test.vn', $this->sales->id, $staff->id);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $staff), $this->payload([
                'email' => 'staff.one@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $subordinate->id,
            ], $staff))
            ->assertSessionHasErrors('manager_id');

        $this->assertSame($this->salesManager->id, $staff->fresh()->manager_id);
    }

    public function test_edit_page_renders_the_current_manager_as_selected(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', $this->sales->id, $this->salesManager->id);

        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $staff))
            ->assertOk()
            ->assertSee('Manager A')
            ->assertSee('Manager B')
            ->assertSee('value="'.$this->salesManager->id.'" selected', false);
    }

    public function test_filtered_list_keeps_filters_through_edit_and_update(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', $this->sales->id, $this->salesManager->id);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['q' => 'Staff', 'status' => 'active']))
            ->assertOk()
            ->assertSee(route('admin.users.create', ['q' => 'Staff', 'status' => 'active']))
            ->assertSee(route('admin.users.edit', ['user' => $staff->id, 'q' => 'Staff', 'status' => 'active']));

        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', ['user' => $staff->id, 'q' => 'Staff', 'status' => 'active']))
            ->assertOk()
            ->assertSee(route('admin.users.update', ['user' => $staff->id, 'q' => 'Staff', 'status' => 'active']));

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', ['user' => $staff->id, 'q' => 'Staff', 'status' => 'active']), $this->payload([
                'name' => 'Staff One Updated',
                'email' => 'staff.one@test.vn',
                'department_id' => $this->sales->id,
                'manager_id' => $this->salesManager->id,
            ], $staff))
            ->assertRedirect(route('admin.users.index', ['q' => 'Staff', 'status' => 'active']));

        $this->assertSame('Staff One Updated', $staff->fresh()->name);
    }

    private function payload(array $overrides = [], ?User $target = null): array
    {
        return array_merge([
            'name' => $overrides['name'] ?? 'Nhân sự mới',
            'email' => 'nhan.su.moi@test.vn',
            'password' => $target ? null : 'password123',
            'password_confirmation' => $target ? null : 'password123',
            'role_id' => $this->employeeRole->id,
            'department_id' => null,
            'manager_id' => null,
            'position' => 'Nhân viên',
            'phone' => null,
            'join_date' => null,
            'status' => 'active',
        ], $overrides);
    }

    private function makeUser(string $name, string $email, ?int $departmentId, ?int $managerId = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
            'role_id' => $this->employeeRole->id,
            'department_id' => $departmentId,
            'manager_id' => $managerId,
            'status' => 'active',
        ]);
    }
}
