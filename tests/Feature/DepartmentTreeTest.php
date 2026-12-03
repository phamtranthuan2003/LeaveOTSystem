<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTreeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;
    private Department $root;
    private Department $branchA;
    private Department $branchB;
    private Department $childA;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        $this->admin = User::create([
            'name' => 'Quản trị viên',
            'email' => 'admin@test.vn',
            'password' => 'password123',
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);

        $this->employee = User::create([
            'name' => 'Nhân viên thường',
            'email' => 'nhanvien@test.vn',
            'password' => 'password123',
            'role_id' => $employeeRole->id,
            'status' => 'active',
        ]);

        $this->root = Department::create(['code' => 'EVL', 'name' => 'Tập đoàn Everland', 'level' => 1]);

        $this->branchA = Department::create([
            'code' => 'BAN-A',
            'name' => 'Ban Nhân sự',
            'parent_id' => $this->root->id,
            'level' => 2,
            'sort_order' => 0,
            'active' => true,
        ]);

        $this->branchB = Department::create([
            'code' => 'BAN-B',
            'name' => 'Ban Tài chính',
            'parent_id' => $this->root->id,
            'level' => 2,
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->childA = Department::create([
            'code' => 'TUYEN-DUNG',
            'name' => 'Bộ phận Tuyển dụng',
            'parent_id' => $this->branchA->id,
            'level' => 3,
            'sort_order' => 0,
            'active' => true,
        ]);
    }

    public function test_tree_renders_departments_nested_by_parent(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.departments.index'))
            ->assertOk()
            ->assertSee('class="org-children"', false)
            ->assertSeeInOrder(['Tập đoàn Everland', 'Ban Nhân sự', 'Bộ phận Tuyển dụng', 'Ban Tài chính']);
    }

    public function test_search_keeps_ancestors_so_the_branch_is_not_broken(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.departments.index', ['q' => 'tuyển dụng']))
            ->assertOk()
            ->assertSee('Bộ phận Tuyển dụng')
            ->assertSee('Ban Nhân sự')
            ->assertSee('Tập đoàn Everland')
            ->assertDontSee('Ban Tài chính')
            ->assertSee('Khớp tìm kiếm');
    }

    public function test_status_filter_shows_matching_units_with_their_parents(): void
    {
        $this->childA->update(['active' => false]);

        $this->actingAs($this->admin)
            ->get(route('admin.departments.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Bộ phận Tuyển dụng')
            ->assertSee('Ban Nhân sự')
            ->assertSee('Tập đoàn Everland')
            ->assertDontSee('Ban Tài chính');
    }

    public function test_move_swaps_order_between_siblings(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.departments.move', $this->branchB), ['direction' => 'up'])
            ->assertSessionHas('success');

        $this->assertSame(0, (int) $this->branchB->fresh()->sort_order);
        $this->assertSame(1, (int) $this->branchA->fresh()->sort_order);

        $this->actingAs($this->admin)
            ->get(route('admin.departments.index'))
            ->assertSeeInOrder(['Ban Tài chính', 'Ban Nhân sự']);
    }

    public function test_move_at_the_edge_keeps_order(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.departments.move', $this->branchA), ['direction' => 'up'])
            ->assertSessionHas('error');

        $this->assertSame(0, (int) $this->branchA->fresh()->sort_order);
        $this->assertSame(1, (int) $this->branchB->fresh()->sort_order);
    }

    public function test_create_page_prefills_parent_from_query(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.departments.create', ['parent_id' => $this->branchA->id]))
            ->assertOk()
            ->assertViewHas('prefilledParent', $this->branchA->id)
            ->assertSee('Đang thêm đơn vị trực thuộc');
    }

    public function test_filtered_list_keeps_filters_through_edit_and_update(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.departments.index', ['q' => 'Ban', 'status' => 'active']))
            ->assertOk()
            ->assertSee(route('admin.departments.create', ['q' => 'Ban', 'status' => 'active']))
            ->assertSee(route('admin.departments.edit', ['department' => $this->branchA->id, 'q' => 'Ban', 'status' => 'active']));

        $this->actingAs($this->admin)
            ->get(route('admin.departments.edit', ['department' => $this->branchA->id, 'q' => 'Ban', 'status' => 'active']))
            ->assertOk()
            ->assertSee(route('admin.departments.update', ['department' => $this->branchA->id, 'q' => 'Ban', 'status' => 'active']));

        $this->actingAs($this->admin)
            ->put(route('admin.departments.update', ['department' => $this->branchA->id, 'q' => 'Ban', 'status' => 'active']), [
                'code' => $this->branchA->code,
                'name' => $this->branchA->name,
                'parent_id' => $this->root->id,
                'sort_order' => 0,
                'active' => 1,
            ])
            ->assertRedirect(route('admin.departments.index', ['q' => 'Ban', 'status' => 'active']));
    }

    public function test_employee_cannot_move_departments(): void
    {
        $this->actingAs($this->employee)
            ->post(route('admin.departments.move', $this->branchB), ['direction' => 'up'])
            ->assertForbidden();
    }
}
