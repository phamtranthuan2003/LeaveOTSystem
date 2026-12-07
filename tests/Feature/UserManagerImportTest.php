<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use Tests\TestCase;

class UserManagerImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Role $employeeRole;
    private User $managerA;
    private User $managerB;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $this->employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        $this->admin = $this->makeUser('Quản trị viên', 'admin@test.vn', null, $adminRole->id);
        $this->managerA = $this->makeUser('Manager A', 'manager.a@test.vn', 'EVG-1001');
        $this->managerB = $this->makeUser('Manager B', 'manager.b@test.vn', 'EVG-1002');
    }

    public function test_template_lists_every_staff_member_with_their_current_manager_and_dropdowns(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', 'EVG-2001', $this->employeeRole->id, $this->managerA->id);
        $department = Department::create(['code' => 'IT', 'name' => 'Phòng Kỹ thuật', 'level' => 3, 'active' => true]);
        $staff->update(['department_id' => $department->id]);
        $hrRole = Role::create(['slug' => 'hr', 'name' => 'Nhân sự']);
        $hr = $this->makeUser('HR Person', 'hr@test.vn', 'EVG-9001', $hrRole->id);

        $response = $this->actingAs($this->admin)->get(route('admin.users.import-managers.template'));

        $response->assertOk();
        $this->assertStringContainsString('mau-import-quan-ly-truc-tiep.xlsx', $response->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'manager-import').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $workbook = (new XlsxReader)->load($path);
        $sheet = $workbook->getSheetByName('Quản lý trực tiếp');

        $this->assertSame(['Nhân sự', 'Phòng ban', 'Quản lý trực tiếp'], $sheet->rangeToArray('A1:C1')[0]);

        $rows = $sheet->rangeToArray('A2:C20', null, true, false);
        $labels = array_column($rows, 0);
        $departments = array_column($rows, 1);
        $managers = array_column($rows, 2);

        $staffLabel = 'Staff One (EVG-2001)';
        $index = array_search($staffLabel, $labels, true);

        $this->assertNotFalse($index, 'Nhân sự phải có mặt trong file mẫu.');
        $this->assertSame('Phòng Kỹ thuật', $departments[$index]);
        $this->assertSame('Manager A (EVG-1001)', $managers[$index]);

        $this->assertContains('Manager A (EVG-1001)', $labels);
        $this->assertContains('Manager B (EVG-1002)', $labels);
        $this->assertNotContains('Quản trị viên (admin@test.vn)', $labels);
        $this->assertNotContains('HR Person (EVG-9001)', $labels);
        $this->assertNotContains('HR Person (EVG-9001)', $managers);

        $this->assertSame(DataValidation::TYPE_LIST, $sheet->getCell('A2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::TYPE_LIST, $sheet->getCell('C2')->getDataValidation()->getType());
        $this->assertTrue($sheet->getCell('C2')->getDataValidation()->getShowDropDown());
        $this->assertStringContainsString("'Danh mục'!".'$B$2:$B$', $sheet->getCell('C2')->getDataValidation()->getFormula1());

        $this->assertNotNull($workbook->getSheetByName('Danh mục'));

        unlink($path);
    }

    public function test_import_updates_changed_managers_and_clears_blank_ones(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', 'EVG-2001', $this->employeeRole->id, $this->managerA->id);
        $cleared = $this->makeUser('Staff Two', 'staff.two@test.vn', 'EVG-2002', $this->employeeRole->id, $this->managerA->id);
        $unchanged = $this->makeUser('Staff Three', 'staff.three@test.vn', 'EVG-2003', $this->employeeRole->id, $this->managerB->id);

        $file = $this->csv([
            ['Staff One (EVG-2001)', 'Manager B (EVG-1002)'],
            ['Staff Two (EVG-2002)', ''],
            ['Staff Three (EVG-2003)', 'Manager B (EVG-1002)'],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.import-managers'), ['file' => $file])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('manager_import_errors');

        $this->assertSame($this->managerB->id, $staff->fresh()->manager_id);
        $this->assertNull($cleared->fresh()->manager_id);
        $this->assertSame($this->managerB->id, $unchanged->fresh()->manager_id);
    }

    public function test_import_skips_admin_and_hr_accounts_and_rejects_them_as_managers(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', 'EVG-2001', $this->employeeRole->id, $this->managerA->id);
        $hrRole = Role::create(['slug' => 'hr', 'name' => 'Nhân sự']);
        $hr = $this->makeUser('HR Person', 'hr@test.vn', 'EVG-9001', $hrRole->id);

        $file = $this->csv([
            ['Quản trị viên (admin@test.vn)', 'Manager B (EVG-1002)'],
            ['HR Person (EVG-9001)', 'Manager B (EVG-1002)'],
            ['Staff One (EVG-2001)', 'HR Person (EVG-9001)'],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.import-managers'), ['file' => $file])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error')
            ->assertSessionHas('manager_import_errors');

        $errors = session('manager_import_errors');

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('tài khoản quản trị/nhân sự', $errors[0]);
        $this->assertSame($this->managerA->id, $staff->fresh()->manager_id);
        $this->assertNull($this->admin->fresh()->manager_id);
        $this->assertNull($hr->fresh()->manager_id);
    }

    public function test_import_reports_invalid_rows_but_applies_valid_ones(): void
    {
        $staff = $this->makeUser('Staff One', 'staff.one@test.vn', 'EVG-2001', $this->employeeRole->id, $this->managerA->id);
        $subordinate = $this->makeUser('Subordinate', 'sub@test.vn', 'EVG-2004', $this->employeeRole->id, $staff->id);
        $inactive = $this->makeUser('Inactive Manager', 'inactive@test.vn', 'EVG-1005');
        $inactive->update(['status' => 'inactive']);

        $file = $this->csv([
            ['Staff One (EVG-2001)', 'Subordinate (EVG-2004)'],
            ['Subordinate (EVG-2004)', 'Subordinate (EVG-2004)'],
            ['Manager A (EVG-1001)', 'Inactive Manager (EVG-1005)'],
            ['Không Tồn Tại (EVG-9999)', 'Manager A (EVG-1001)'],
            ['Manager B (EVG-1002)', 'Manager A (EVG-1001)'],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.import-managers'), ['file' => $file])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('manager_import_errors');

        $errors = session('manager_import_errors');

        $this->assertCount(4, $errors);
        $this->assertStringContainsString('cấp dưới', $errors[0]);
        $this->assertStringContainsString('chính mình', $errors[1]);
        $this->assertStringContainsString('không còn hoạt động', $errors[2]);
        $this->assertStringContainsString('không tìm thấy nhân sự', $errors[3]);

        $this->assertSame($this->managerA->id, $staff->fresh()->manager_id);
        $this->assertSame($staff->id, $subordinate->fresh()->manager_id);
        $this->assertSame($this->managerA->id, $this->managerB->fresh()->manager_id);
    }

    public function test_import_rejects_file_without_required_columns(): void
    {
        $file = $this->csv([
            ['Sai cột', 'x'],
        ], ['Sai', 'Cột']);

        $this->actingAs($this->admin)
            ->post(route('admin.users.import-managers'), ['file' => $file])
            ->assertSessionHas('error');
    }

    public function test_staff_list_screen_exposes_the_manager_import_modal(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Import quản lý trực tiếp')
            ->assertSee('user-manager-import', false)
            ->assertSee(route('admin.users.import-managers'), false)
            ->assertSee(route('admin.users.import-managers.template'), false);
    }

    public function test_employee_cannot_import_managers(): void
    {
        $employee = $this->makeUser('Nhân viên', 'nhanvien@test.vn', 'EVG-3001');

        $this->actingAs($employee)
            ->post(route('admin.users.import-managers'), ['file' => $this->csv([
                ['Manager A (EVG-1001)', 'Manager B (EVG-1002)'],
            ])])
            ->assertForbidden();
    }

    private function csv(array $rows, array $header = ['Nhân sự', 'Quản lý trực tiếp']): UploadedFile
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $header);

        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('quan-ly-truc-tiep.csv', $content);
    }

    private function makeUser(string $name, string $email, ?string $employeeCode, ?int $roleId = null, ?int $managerId = null): User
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
