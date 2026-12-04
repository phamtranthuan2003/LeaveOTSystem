<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class CalendarExportTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $hr;

    private LeaveType $leaveType;

    protected function setUp(): void
    {
        parent::setUp();

        $employeeRole = $this->makeRole('employee', ['calendar.view', 'leave.view.own']);
        $managerRole = $this->makeRole('manager', ['calendar.view', 'leave.view.own']);
        $hrRole = $this->makeRole('hr', ['calendar.view', 'leave.view.all']);

        $department = Department::create(['code' => 'KT', 'name' => 'Phòng Kỹ thuật', 'level' => 2]);

        $this->manager = $this->makeUser('manager@test.vn', $managerRole, 'Trưởng nhóm Bình');
        $this->hr = $this->makeUser('hr@test.vn', $hrRole, 'Nhân sự Hoa');
        $this->employee = $this->makeUser('employee@test.vn', $employeeRole, 'Nhân viên Nam', $this->manager->id);
        $this->employee->update(['employee_code' => 'NV001', 'department_id' => $department->id]);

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

    public function test_export_has_one_column_per_day_with_leave_code_on_the_right_day(): void
    {
        $this->makeLeave($this->employee, '2026-03-10', '2026-03-11');

        $response = $this->actingAs($this->hr)->get(route('calendar.export', ['month' => '2026-03']));
        $response->assertOk();
        $this->assertStringContainsString('lich-nghi-2026-03.xlsx', (string) $response->headers->get('content-disposition'));

        $sheet = $this->sheet($response);
        $rows = $sheet->toArray();

        $this->assertSame('BẢNG THEO DÕI NGHỈ PHÉP THÁNG 3/2026', $rows[0][0]);
        $this->assertArrayHasKey('A1:AK1', $sheet->getMergeCells());
        $this->assertArrayHasKey('A2:A3', $sheet->getMergeCells());
        $this->assertArrayHasKey('E2:AI2', $sheet->getMergeCells());

        $this->assertSame(['STT', 'MNV', 'Họ và tên', 'Bộ phận'], array_slice($rows[1], 0, 4));
        $this->assertSame('THÁNG 3/2026', $rows[1][4]);
        $this->assertSame('Tổng ngày', $rows[1][35]);
        $this->assertSame('Chi tiết mã', $rows[1][36]);
        $this->assertSame('1', (string) $rows[2][4]);
        $this->assertSame('31', (string) $rows[2][34]);

        $employeeRow = $this->rowFor($rows, 'NV001');

        $this->assertSame('Nhân viên Nam', $employeeRow[2]);
        $this->assertSame('Phòng Kỹ thuật', $employeeRow[3]);
        $this->assertSame('1 (AL)', $employeeRow[4 + 9]);
        $this->assertSame('1 (AL)', $employeeRow[4 + 10]);
        $this->assertSame('', (string) $employeeRow[4 + 8]);
        $this->assertSame('', (string) $employeeRow[4 + 11]);
        $this->assertSame(2.0, (float) $employeeRow[35]);
        $this->assertSame('2 (AL)', $employeeRow[36]);
    }

    public function test_export_uses_borders_and_dark_header_fill(): void
    {
        $this->makeLeave($this->employee, '2026-03-10', '2026-03-10');

        $sheet = $this->sheet(
            $this->actingAs($this->hr)->get(route('calendar.export', ['month' => '2026-03']))
        );

        $header = $sheet->getStyle('A2');
        $this->assertSame(Fill::FILL_SOLID, $header->getFill()->getFillType());
        $this->assertSame('FF1F3864', $header->getFill()->getStartColor()->getARGB());
        $this->assertSame('FFFFFFFF', $header->getFont()->getColor()->getARGB());
        $this->assertSame(Border::BORDER_THIN, $header->getBorders()->getTop()->getBorderStyle());

        $this->assertSame('FF1F3864', $sheet->getStyle('A1')->getFont()->getColor()->getARGB());
        $this->assertSame(Border::BORDER_THIN, $sheet->getStyle('A4')->getBorders()->getTop()->getBorderStyle());
        $this->assertSame('FFB8C4D9', $sheet->getStyle('A4')->getBorders()->getTop()->getColor()->getARGB());
    }

    public function test_export_shows_leave_days_with_code_and_skips_holidays(): void
    {
        Holiday::create(['name' => 'Ngày lễ', 'holiday_date' => '2026-03-12']);

        $this->makeLeave($this->employee, '2026-03-12', '2026-03-14');

        LeaveRequest::create([
            'code' => LeaveRequest::nextCode(),
            'user_id' => $this->employee->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => '2026-03-17',
            'end_date' => '2026-03-17',
            'day_type' => 'afternoon',
            'total_days' => 0.5,
            'reason' => 'Nghỉ buổi chiều để giải quyết việc riêng.',
            'status' => 'approved',
            'current_step' => 1,
            'total_steps' => 1,
            'balance_deducted' => false,
            'decided_at' => now(),
        ]);

        $rows = $this->sheet(
            $this->actingAs($this->hr)->get(route('calendar.export', ['month' => '2026-03']))
        )->toArray();

        $employeeRow = $this->rowFor($rows, 'NV001');

        $this->assertSame('', (string) $employeeRow[4 + 11]);
        $this->assertSame('1 (AL)', $employeeRow[4 + 12]);
        $this->assertSame('0.5 (AL)', $employeeRow[4 + 13]);
        $this->assertSame('0.5 (AL)', $employeeRow[4 + 16]);
        $this->assertSame(2.0, (float) $employeeRow[35]);
        $this->assertSame('2 (AL)', $employeeRow[36]);
    }

    public function test_export_respects_scope_for_users_without_view_all(): void
    {
        $this->makeLeave($this->employee, '2026-03-10', '2026-03-10');
        $this->makeLeave($this->manager, '2026-03-10', '2026-03-10');

        $rows = $this->sheet(
            $this->actingAs($this->employee)->get(route('calendar.export', ['month' => '2026-03']))
        )->toArray();

        $names = array_column(array_slice($rows, 3), 2);

        $this->assertContains('Nhân viên Nam', $names);
        $this->assertNotContains('Trưởng nhóm Bình', $names);
        $this->assertNotContains('Nhân sự Hoa', $names);
    }

    public function test_export_hides_admin_and_hr_leave_entries(): void
    {
        $this->makeLeave($this->employee, '2026-03-10', '2026-03-10');
        $this->hr->update(['employee_code' => 'HR001']);
        $this->makeLeave($this->hr, '2026-03-10', '2026-03-10');

        $rows = $this->sheet(
            $this->actingAs($this->hr)->get(route('calendar.export', ['month' => '2026-03']))
        )->toArray();

        $codes = array_column(array_slice($rows, 3), 1);

        $this->assertContains('NV001', $codes);
        $this->assertNotContains('HR001', $codes);
    }

    public function test_user_without_calendar_permission_cannot_export(): void
    {
        $role = $this->makeRole('no-calendar', ['leave.view.own']);
        $outsider = $this->makeUser('outsider@test.vn', $role, 'Người ngoài lịch');

        $this->actingAs($outsider)
            ->get(route('calendar.export', ['month' => '2026-03']))
            ->assertForbidden();
    }

    private function rowFor(array $rows, string $employeeCode): array
    {
        foreach ($rows as $row) {
            if (($row[1] ?? null) === $employeeCode) {
                return $row;
            }
        }

        $this->fail("Không tìm thấy dòng nhân sự {$employeeCode} trong file xuất.");
    }

    private function sheet(TestResponse $response): Worksheet
    {
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'calendar-export').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        return (new XlsxReader)->load($path)->getSheet(0);
    }

    private function makeLeave(User $user, string $start, string $end): LeaveRequest
    {
        return LeaveRequest::create([
            'code' => LeaveRequest::nextCode(),
            'user_id' => $user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => $start,
            'end_date' => $end,
            'day_type' => 'full',
            'total_days' => 2,
            'reason' => 'Đơn nghỉ phép dùng để kiểm tra xuất lịch',
            'status' => 'approved',
            'current_step' => 1,
            'total_steps' => 1,
            'balance_deducted' => false,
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

    private function makeUser(string $email, Role $role, string $name, ?int $managerId = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
            'role_id' => $role->id,
            'manager_id' => $managerId,
            'status' => 'active',
        ]);
    }
}
