<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use Tests\TestCase;

class AdminCsvExportImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $employee;

    private LeaveType $annual;

    private Department $accounting;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        Permission::firstOrCreate(['slug' => 'leave.view.own'], ['name' => 'Xem đơn nghỉ của mình', 'group' => 'Nghỉ phép']);
        Permission::firstOrCreate(['slug' => 'balance.view.own'], ['name' => 'Xem quỹ phép của mình', 'group' => 'Quỹ phép']);

        $this->accounting = Department::create(['code' => 'KT', 'name' => 'Phòng Kế toán']);

        $this->admin = User::create([
            'name' => 'Quản trị viên',
            'email' => 'admin@test.vn',
            'employee_code' => 'EVG-ADMIN',
            'password' => 'password123',
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);

        $this->employee = User::create([
            'name' => 'Nguyễn Văn A',
            'email' => 'a@test.vn',
            'employee_code' => 'EVG-0001',
            'password' => 'password123',
            'role_id' => $employeeRole->id,
            'department_id' => $this->accounting->id,
            'status' => 'active',
        ]);

        $this->annual = LeaveType::create([
            'code' => 'CL',
            'name' => 'Phép năm',
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
    }

    public function test_balances_csv_export_uses_the_seniority_column(): void
    {
        $year = LeaveBalance::cycleYear();

        LeaveBalance::create([
            'user_id' => $this->employee->id,
            'year' => $year,
            'leave_type_id' => $this->annual->id,
            'entitled_days' => 5,
            'carried_over' => 3,
            'used_days' => 1,
            'note' => 'Nhập tay',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.balances.export-csv', [
            'year' => $year,
            'leave_type_id' => $this->annual->id,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));

        $rows = $this->sheetRows($response->streamedContent());

        $this->assertSame(
            ['Mã nhân viên', 'Họ tên', 'Phòng ban', 'Được hưởng', 'Thâm niên'],
            $rows[1]
        );

        $employeeRow = $this->findRow($rows, 'EVG-0001');
        $this->assertSame(['EVG-0001', 'Nguyễn Văn A', 'Phòng Kế toán', '5', '3'], $employeeRow);
    }

    public function test_balances_csv_export_excludes_admin_and_hr_accounts(): void
    {
        $year = LeaveBalance::cycleYear();
        $hrRole = Role::create(['slug' => 'hr', 'name' => 'Nhân sự']);

        $hr = User::create([
            'name' => 'Nhân sự Hoa',
            'email' => 'hr.balance@test.vn',
            'employee_code' => 'EVG-HR1',
            'password' => 'password123',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);

        foreach ([$this->employee, $hr] as $user) {
            LeaveBalance::create([
                'user_id' => $user->id,
                'year' => $year,
                'leave_type_id' => $this->annual->id,
                'entitled_days' => 5,
                'carried_over' => 0,
                'used_days' => 0,
            ]);
        }

        $rows = $this->sheetRows($this->actingAs($this->admin)
            ->get(route('admin.balances.export-csv', [
                'year' => $year,
                'leave_type_id' => $this->annual->id,
            ]))
            ->streamedContent());

        $codes = array_column(array_slice($rows, 2), 0);

        $this->assertContains('EVG-0001', $codes);
        $this->assertNotContains('EVG-HR1', $codes);
        $this->assertNotContains('EVG-ADMIN', $codes);
    }

    public function test_balances_csv_import_defaults_to_annual_leave_and_zero_used_days(): void
    {
        $csv = implode("\n", [
            'Mã nhân viên,Được hưởng,Thâm niên',
            'EVG-0001,4,3',
            'EVG-9999,4,0',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.balances.import'), [
            'year' => 2026,
            'file' => $this->upload($csv),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('import_errors');
        $this->assertCount(1, session('import_errors'));

        $this->assertDatabaseHas('leave_balances', [
            'user_id' => $this->employee->id,
            'year' => 2026,
            'leave_type_id' => $this->annual->id,
            'entitled_days' => 4,
            'carried_over' => 3,
            'used_days' => 0,
        ]);

        $this->assertDatabaseMissing('leave_balances', ['year' => 2026, 'leave_type_id' => $this->annual->id, 'entitled_days' => 4, 'user_id' => $this->admin->id]);
    }

    public function test_leave_types_csv_export_and_import_create_and_update_by_code(): void
    {
        $export = $this->actingAs($this->admin)->get(route('admin.leave-types.export'));
        $export->assertOk();

        $rows = $this->sheetRows($export->streamedContent());
        $this->assertSame(
            ['Mã', 'Tên loại nghỉ', 'Nhóm', 'Màu', 'Số ngày tối đa', 'Trừ quỹ', 'Yêu cầu tệp', 'Có lương', 'Mô tả', 'Trạng thái'],
            $rows[1]
        );
        $this->assertSame(['CL', 'Phép năm', 'Nghỉ phép', '#2f6bff', '12', 'Có', 'Không', 'Có', '', 'Đang dùng'], $this->findRow($rows, 'CL'));

        $csv = implode("\n", [
            'Mã,Tên loại nghỉ,Nhóm,Màu,Số ngày mặc định,Trừ quỹ,Yêu cầu tệp,Có lương,Mô tả,Trạng thái',
            'BL,Nghỉ bù,Nghỉ phép,#123456,2,Có,Không,Có,,Đang dùng',
            'CL,Phép năm cập nhật,Nghỉ phép,#2f6bff,15,Có,Không,Có,,Đang dùng',
            'XX,Sai nhóm,Không tồn tại,#ffffff,1,Có,Không,Có,,Đang dùng',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.leave-types.import'), [
            'file' => $this->upload($csv),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('import_errors');
        $this->assertCount(1, session('import_errors'));

        $this->assertDatabaseHas('leave_types', [
            'code' => 'BL',
            'name' => 'Nghỉ bù',
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#123456',
            'default_days' => 2,
            'deduct_balance' => true,
            'is_paid' => true,
            'active' => true,
        ]);

        $this->assertDatabaseHas('leave_types', [
            'code' => 'CL',
            'name' => 'Phép năm cập nhật',
            'default_days' => 15,
        ]);
    }

    public function test_holidays_csv_export_and_import_upsert_by_date(): void
    {
        Holiday::create(['name' => 'Quốc khánh', 'holiday_date' => '2026-09-02', 'description' => 'Cũ']);

        $export = $this->actingAs($this->admin)->get(route('admin.holidays.export'));
        $export->assertOk();

        $rows = $this->sheetRows($export->streamedContent());
        $this->assertSame(['Ngày', 'Tên ngày lễ', 'Ghi chú'], $rows[1]);
        $this->assertSame(['02/09/2026', 'Quốc khánh', 'Cũ'], $rows[2]);

        $csv = implode("\n", [
            'Ngày,Tên ngày lễ,Ghi chú',
            '02/09/2026,Quốc khánh cập nhật,Ghi chú mới',
            '01/05/2026,Ngày Lao động,',
            '31/02/2026,Ngày sai,',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.holidays.import'), [
            'file' => $this->upload($csv),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('import_errors');
        $this->assertCount(1, session('import_errors'));

        $this->assertSame(2, Holiday::count());

        $updated = Holiday::whereDate('holiday_date', '2026-09-02')->firstOrFail();
        $this->assertSame('Quốc khánh cập nhật', $updated->name);
        $this->assertSame('Ghi chú mới', $updated->description);

        $labourDay = Holiday::whereDate('holiday_date', '2026-05-01')->firstOrFail();
        $this->assertSame('Ngày Lao động', $labourDay->name);
    }

    public function test_roles_csv_export_and_import_sync_permissions_and_skip_admin(): void
    {
        $hr = Role::create(['slug' => 'hr', 'name' => 'Nhân sự', 'description' => 'Hồ sơ nhân sự']);
        $hr->permissions()->attach(Permission::where('slug', 'balance.view.own')->first()->id);

        $export = $this->actingAs($this->admin)->get(route('admin.roles.export'));
        $export->assertOk();

        $rows = $this->sheetRows($export->streamedContent());
        $this->assertSame(['Vai trò', 'Mã vai trò', 'Mô tả', 'Số tài khoản', 'Quyền (phân tách bằng dấu ;)'], $rows[1]);
        $hrRow = $this->findRow($rows, 'Nhân sự');
        $this->assertSame('balance.view.own', $hrRow[4]);
        $adminPermissions = collect(config('permissions.groups'))
            ->flatMap(fn (array $permissions) => array_keys($permissions))
            ->sort()
            ->implode(';');
        $this->assertSame($adminPermissions, $this->findRow($rows, 'Quản trị hệ thống')[4]);

        $invalid = implode("\n", [
            'Vai trò,Mã vai trò,Mô tả,Quyền (phân tách bằng dấu ;)',
            'Trưởng ca,truong-ca,Điều hành ca,leave.view.own;quyen.khong.ton.tai',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.roles.import'), [
            'file' => $this->upload($invalid),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('import_errors');
        $this->assertDatabaseMissing('roles', ['slug' => 'truong-ca']);

        $valid = implode("\n", [
            'Vai trò,Mã vai trò,Mô tả,Quyền (phân tách bằng dấu ;)',
            'Trưởng ca,truong-ca,Điều hành ca,leave.view.own;balance.view.own',
            'Quản trị hệ thống,admin,Quản trị,toàn quyền',
        ]);

        $this->actingAs($this->admin)->post(route('admin.roles.import'), [
            'file' => $this->upload($valid),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $created = Role::where('slug', 'truong-ca')->firstOrFail();
        $this->assertSame('Điều hành ca', $created->description);
        $this->assertEqualsCanonicalizing(
            ['balance.view.own', 'leave.view.own'],
            $created->permissions()->pluck('slug')->all()
        );

        $this->assertSame(0, Role::where('slug', 'admin')->first()->permissions()->count());
    }

    public function test_balances_import_template_lists_staff_without_admin_or_hr(): void
    {
        $year = LeaveBalance::cycleYear();

        $response = $this->actingAs($this->admin)->get(route('admin.balances.import-template', ['year' => $year]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('mau-import-quy-phep-'.$year, $response->headers->get('Content-Disposition'));

        $rows = $this->sheetRows($response->streamedContent());
        $this->assertSame(
            ['Mã nhân viên', 'Họ tên', 'Phòng ban', 'Được hưởng', 'Thâm niên'],
            $rows[0]
        );
        $this->assertCount(2, $rows);

        $this->assertSame(['EVG-0001', 'Nguyễn Văn A', 'Phòng Kế toán', '', ''], $this->findRow($rows, 'EVG-0001'));
        $this->assertNotContains('EVG-ADMIN', array_column(array_slice($rows, 1), 0));
    }

    public function test_balances_import_from_template_skips_blank_rows_and_keeps_existing_values(): void
    {
        $year = LeaveBalance::cycleYear();

        LeaveBalance::create([
            'user_id' => $this->employee->id,
            'year' => $year,
            'leave_type_id' => $this->annual->id,
            'entitled_days' => 5,
            'carried_over' => 3,
            'used_days' => 1,
            'note' => 'Nhập tay',
        ]);

        $template = $this->actingAs($this->admin)->get(route('admin.balances.import-template', ['year' => $year]))->streamedContent();

        $this->actingAs($this->admin)->post(route('admin.balances.import'), [
            'year' => $year,
            'file' => $this->upload($template, 'mau-quy-phep.xlsx'),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $this->assertSame(1, LeaveBalance::count());

        $filled = implode("\n", [
            'Mã nhân viên,Họ tên,Phòng ban,Được hưởng,Thâm niên',
            'EVG-0001,Nguyễn Văn A,Phòng Kế toán,6,',
        ]);

        $this->actingAs($this->admin)->post(route('admin.balances.import'), [
            'year' => $year,
            'file' => $this->upload($filled),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $this->assertDatabaseHas('leave_balances', [
            'user_id' => $this->employee->id,
            'year' => $year,
            'leave_type_id' => $this->annual->id,
            'entitled_days' => 6,
            'carried_over' => 3,
            'used_days' => 1,
            'note' => 'Nhập tay',
        ]);
    }

    public function test_leave_type_holiday_and_role_templates_download_and_import_cleanly(): void
    {
        $leaveTypes = $this->actingAs($this->admin)->get(route('admin.leave-types.import-template'))->streamedContent();
        $rows = $this->sheetRows($leaveTypes);
        $this->assertSame(
            ['Mã', 'Tên loại nghỉ', 'Nhóm', 'Màu', 'Số ngày tối đa', 'Trừ quỹ', 'Yêu cầu tệp', 'Có lương', 'Mô tả', 'Trạng thái'],
            $rows[0]
        );
        $this->assertSame('BL', $rows[1][0]);

        $this->actingAs($this->admin)->post(route('admin.leave-types.import'), [
            'file' => $this->upload($leaveTypes, 'mau-loai-nghi.xlsx'),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $this->assertDatabaseHas('leave_types', ['code' => 'BL', 'name' => 'Nghỉ bù', 'default_days' => 2]);

        $holidays = $this->actingAs($this->admin)->get(route('admin.holidays.import-template'))->streamedContent();
        $rows = $this->sheetRows($holidays);
        $this->assertSame(['Ngày', 'Tên ngày lễ', 'Ghi chú'], $rows[0]);
        $this->assertSame('02/09/'.now()->year, $rows[1][0]);

        $this->actingAs($this->admin)->post(route('admin.holidays.import'), [
            'file' => $this->upload($holidays, 'mau-ngay-le.xlsx'),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $this->assertSame(1, Holiday::count());

        $roles = $this->actingAs($this->admin)->get(route('admin.roles.import-template'))->streamedContent();
        $rows = $this->sheetRows($roles);
        $this->assertSame(['Vai trò', 'Mã vai trò', 'Mô tả', 'Quyền (phân tách bằng dấu ;)'], $rows[0]);
        $this->assertSame('truong-ca', $rows[1][1]);

        $this->actingAs($this->admin)->post(route('admin.roles.import'), [
            'file' => $this->upload($roles, 'mau-vai-tro.xlsx'),
        ])->assertRedirect()->assertSessionMissing('import_errors');

        $created = Role::where('slug', 'truong-ca')->firstOrFail();
        $this->assertEqualsCanonicalizing(['balance.view.own', 'leave.view.own'], $created->permissions()->pluck('slug')->all());
    }

    public function test_employee_without_permissions_cannot_export_or_import(): void
    {
        $this->actingAs($this->employee)->get(route('admin.balances.export-csv'))->assertForbidden();
        $this->actingAs($this->employee)->get(route('admin.balances.import-template'))->assertForbidden();
        $this->actingAs($this->employee)->get(route('admin.leave-types.import-template'))->assertForbidden();

        $this->actingAs($this->employee)->post(route('admin.leave-types.import'), [
            'file' => $this->upload("Mã,Tên loại nghỉ\nBL,Nghỉ bù\n"),
        ])->assertForbidden();
    }

    private function upload(string $content, string $name = 'du-lieu.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function sheetRows(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
        file_put_contents($path, $content);

        $rows = (new XlsxReader)->load($path)->getSheet(0)->toArray();
        @unlink($path);

        return array_values(array_map(
            fn (array $row) => array_map(fn ($cell) => $cell === null ? '' : (string) $cell, $row),
            $rows
        ));
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array<int, string>
     */
    private function findRow(array $rows, string $needle): array
    {
        foreach ($rows as $row) {
            if (in_array($needle, $row, true)) {
                return $row;
            }
        }

        $this->fail("Không tìm thấy dòng chứa \"{$needle}\" trong tệp Excel.");
    }
}
