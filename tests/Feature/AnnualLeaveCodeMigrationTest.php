<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnualLeaveCodeMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_defines_cl_as_the_only_paid_annual_leave_type(): void
    {
        app(LeaveTypeSeeder::class)->run();

        $this->assertSame('CL', LeaveType::annual()?->code);
        $this->assertDatabaseMissing('leave_types', ['code' => 'AL']);
        $this->assertDatabaseMissing('leave_types', ['name' => 'Nghỉ việc riêng có lương']);
    }

    public function test_it_merges_legacy_al_and_cl_requests_and_balances_into_cl(): void
    {
        $role = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);
        $user = User::create([
            'name' => 'Nhân viên A',
            'email' => 'employee@test.vn',
            'password' => 'password123',
            'role_id' => $role->id,
            'status' => 'active',
        ]);
        $annual = $this->makeType('AL', 'Phép năm', 12);
        $paidPersonal = $this->makeType('CL', 'Nghỉ việc riêng có lương', 3);

        LeaveRequest::create([
            'code' => 'LR-AL-001',
            'user_id' => $user->id,
            'leave_type_id' => $annual->id,
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-10',
            'day_type' => 'full',
            'total_days' => 1,
            'reason' => 'Phép năm',
            'status' => 'pending',
        ]);
        LeaveRequest::create([
            'code' => 'LR-CL-001',
            'user_id' => $user->id,
            'leave_type_id' => $paidPersonal->id,
            'start_date' => '2026-03-11',
            'end_date' => '2026-03-11',
            'day_type' => 'full',
            'total_days' => 1,
            'reason' => 'Nghỉ việc riêng',
            'status' => 'pending',
        ]);

        LeaveBalance::create([
            'user_id' => $user->id,
            'year' => 2026,
            'leave_type_id' => $annual->id,
            'entitled_days' => 12,
            'used_days' => 2,
            'carried_over' => 1,
            'last_accrual_month' => '2026-03',
            'note' => 'Số dư phép năm',
        ]);
        LeaveBalance::create([
            'user_id' => $user->id,
            'year' => 2026,
            'leave_type_id' => $paidPersonal->id,
            'entitled_days' => 3,
            'used_days' => 1,
            'carried_over' => 2,
            'last_accrual_month' => '2026-06',
            'note' => 'Số dư nghỉ việc riêng',
        ]);

        $migration = require database_path('migrations/2026_12_14_135000_merge_annual_leave_types.php');
        $migration->up();

        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $this->assertSame('Phép năm', $cl->name);
        $this->assertDatabaseMissing('leave_types', ['code' => 'AL']);
        $this->assertDatabaseHas('leave_requests', [
            'code' => 'LR-AL-001',
            'leave_type_id' => $cl->id,
        ]);
        $this->assertDatabaseHas('leave_requests', [
            'code' => 'LR-CL-001',
            'leave_type_id' => $cl->id,
        ]);

        $balance = LeaveBalance::where([
            'user_id' => $user->id,
            'year' => 2026,
            'leave_type_id' => $cl->id,
        ])->firstOrFail();
        $this->assertSame(15.0, $balance->entitled_days);
        $this->assertSame(3.0, $balance->used_days);
        $this->assertSame(3.0, $balance->carried_over);
        $this->assertSame('2026-06', $balance->last_accrual_month);
        $this->assertStringContainsString('Số dư phép năm', $balance->note);
        $this->assertStringContainsString('Số dư nghỉ việc riêng', $balance->note);
        $this->assertSame(1, LeaveBalance::where('user_id', $user->id)->where('year', 2026)->count());
    }

    private function makeType(string $code, string $name, int $defaultDays): LeaveType
    {
        return LeaveType::create([
            'code' => $code,
            'name' => $name,
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#2f6bff',
            'default_days' => $defaultDays,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
    }
}
