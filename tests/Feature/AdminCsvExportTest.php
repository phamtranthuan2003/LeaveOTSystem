<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use Tests\TestCase;

class AdminCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;
    private Department $parentDepartment;
    private Department $department;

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

        $this->parentDepartment = Department::create([
            'code' => 'KHOI-KT',
            'name' => 'Khối Kỹ thuật',
            'level' => 1,
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->department = Department::create([
            'code' => 'TECH-01',
            'name' => 'Phòng Kỹ thuật',
            'parent_id' => $this->parentDepartment->id,
            'manager_id' => $this->admin->id,
            'level' => 2,
            'sort_order' => 2,
            'active' => true,
        ]);

        $this->employee = User::create([
            'name' => 'Nguyễn Văn A',
            'email' => 'nhanvien.a@test.vn',
            'password' => 'password123',
            'employee_code' => 'EVG-100',
            'role_id' => $employeeRole->id,
            'department_id' => $this->department->id,
            'manager_id' => $this->admin->id,
            'position' => 'Kỹ sư phần mềm',
            'phone' => '0901234567',
            'join_date' => '2025-01-15',
            'status' => 'active',
        ]);
    }

    public function test_admin_can_export_staff_excel(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.users.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        $rows = $this->rows($response->streamedContent());
        $this->assertSame('DANH SÁCH NHÂN SỰ', $rows[0][0]);
        $this->assertSame(
            ['Mã nhân viên', 'Họ và tên', 'Email', 'Số điện thoại', 'Vai trò', 'Phòng ban', 'Quản lý trực tiếp', 'Chức danh', 'Ngày vào làm', 'Trạng thái'],
            array_map(fn ($cell) => (string) $cell, array_slice($rows[1], 0, 10))
        );

        $employeeRow = collect(array_slice($rows, 2))->first(fn (array $row) => ($row[0] ?? null) === 'EVG-100');
        $this->assertNotNull($employeeRow);
        $this->assertSame([
            'EVG-100', 'Nguyễn Văn A', 'nhanvien.a@test.vn', '0901234567', 'Nhân viên',
            'Phòng Kỹ thuật', 'Quản trị viên', 'Kỹ sư phần mềm', '15/01/2025', 'Đang hoạt động',
        ], array_map(fn ($cell) => (string) $cell, array_slice($employeeRow, 0, 10)));
    }

    public function test_staff_export_respects_search_and_department_filters(): void
    {
        $otherDepartment = Department::create([
            'code' => 'SALES-01',
            'name' => 'Phòng Kinh doanh',
            'level' => 1,
            'active' => true,
        ]);

        User::create([
            'name' => 'Trần Thị B',
            'email' => 'nhanvien.b@test.vn',
            'password' => 'password123',
            'role_id' => $this->employee->role_id,
            'department_id' => $otherDepartment->id,
            'status' => 'active',
        ]);

        $names = fn (string $raw) => array_column(array_slice($this->rows($raw), 2), 1);

        $byDepartment = $names($this->actingAs($this->admin)
            ->get(route('admin.users.export', ['department_id' => $this->department->id]))
            ->streamedContent());

        $this->assertContains('Nguyễn Văn A', $byDepartment);
        $this->assertNotContains('Trần Thị B', $byDepartment);

        $byKeyword = $names($this->actingAs($this->admin)
            ->get(route('admin.users.export', ['q' => 'nhanvien.b']))
            ->streamedContent());

        $this->assertContains('Trần Thị B', $byKeyword);
        $this->assertNotContains('Nguyễn Văn A', $byKeyword);
    }

    public function test_staff_export_keeps_formula_like_values_as_text(): void
    {
        User::create([
            'name' => '=2+2',
            'email' => 'congthuc@test.vn',
            'password' => 'password123',
            'role_id' => $this->employee->role_id,
            'status' => 'active',
        ]);

        $names = array_column(array_slice($this->rows(
            $this->actingAs($this->admin)->get(route('admin.users.export'))->streamedContent()
        ), 2), 1);

        $this->assertContains('=2+2', $names);
    }

    public function test_admin_can_export_department_structure_excel(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.departments.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $rows = $this->stringRows($response->streamedContent());
        $this->assertSame(
            ['Mã phòng ban', 'Tên phòng ban', 'Cấp', 'Phòng ban cấp trên', 'Quản lý', 'Số nhân sự', 'Thứ tự', 'Trạng thái', 'Mô tả'],
            $rows[1]
        );

        $parentRow = collect(array_slice($rows, 2))->first(fn (array $row) => $row[0] === 'KHOI-KT');
        $this->assertSame(['KHOI-KT', 'Khối Kỹ thuật', '1', '', '', '0', '1', 'Đang hoạt động', ''], $parentRow);

        // Cây tổ chức xuất theo thứ tự cha trước, con sau.
        $this->assertSame('TECH-01', $rows[3][0]);
        $this->assertSame([
            'TECH-01', 'Phòng Kỹ thuật', '2', 'Khối Kỹ thuật', 'Quản trị viên', '1', '2', 'Đang hoạt động', '',
        ], $rows[3]);
    }

    public function test_employee_without_permission_cannot_export(): void
    {
        $this->actingAs($this->employee)
            ->get(route('admin.users.export'))
            ->assertForbidden();

        $this->actingAs($this->employee)
            ->get(route('admin.departments.export'))
            ->assertForbidden();
    }

    public function test_non_admin_staff_export_hides_admin_accounts(): void
    {
        $hrRole = Role::create(['slug' => 'hr', 'name' => 'Nhân sự']);
        $hrRole->permissions()->attach(
            Permission::firstOrCreate(['slug' => 'user.view'], ['name' => 'user.view'])->id
        );

        $hr = User::create([
            'name' => 'HR xem danh sách',
            'email' => 'hr.viewer@test.vn',
            'password' => 'password123',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);

        $names = array_column(array_slice($this->rows(
            $this->actingAs($hr)->get(route('admin.users.export'))->streamedContent()
        ), 2), 1);

        $this->assertContains('Nguyễn Văn A', $names);
        $this->assertNotContains('Quản trị viên', $names);
        $this->assertNotContains('HR xem danh sách', $names);
    }

    private function rows(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
        file_put_contents($path, $content);

        $rows = (new XlsxReader)->load($path)->getSheet(0)->toArray();
        @unlink($path);

        return $rows;
    }

    private function stringRows(string $content): array
    {
        return array_map(
            fn (array $row) => array_map(fn ($cell) => $cell === null ? '' : (string) $cell, $row),
            $this->rows($content)
        );
    }
}
