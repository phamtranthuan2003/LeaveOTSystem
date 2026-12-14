<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\BalanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyAnnualLeaveAccrualTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_adds_one_annual_leave_day_and_leaves_other_types_unchanged(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 5));

        [$annual, $other] = $this->seedTypes();
        $employee = $this->makeUser('a@test.vn');
        $inactive = $this->makeUser('b@test.vn', 'inactive');

        $this->balance($employee, $annual, 2026, 3);
        $this->balance($employee, $other, 2026, 10);

        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $annualBalance = $this->balanceOf($employee, $annual, 2026);
        $this->assertSame(4.0, (float) $annualBalance->entitled_days);
        $this->assertSame('2026-12', $annualBalance->last_accrual_month);

        $otherBalance = $this->balanceOf($employee, $other, 2026);
        $this->assertSame(10.0, (float) $otherBalance->entitled_days);
        $this->assertNull($otherBalance->last_accrual_month);

        $this->assertDatabaseMissing('leave_balances', ['user_id' => $inactive->id]);
    }

    public function test_it_does_not_accrue_twice_in_the_same_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 5));

        [$annual] = $this->seedTypes();
        $employee = $this->makeUser('a@test.vn');
        $this->balance($employee, $annual, 2026, 3);

        $this->artisan('leave:accrue-annual')->assertSuccessful();

        Carbon::setTestNow(Carbon::create(2026, 12, 20, 9, 0));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $this->assertSame(4.0, (float) $this->balanceOf($employee, $annual, 2026)->entitled_days);
    }

    public function test_it_keeps_accruing_in_the_same_leave_cycle_across_january(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 5));

        [$annual] = $this->seedTypes();
        $employee = $this->makeUser('a@test.vn');
        $this->balance($employee, $annual, 2026, 3, used: 1);

        Carbon::setTestNow(Carbon::create(2027, 1, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $balance = $this->balanceOf($employee, $annual, 2026);
        $this->assertSame(4.0, (float) $balance->entitled_days);
        $this->assertSame(1.0, (float) $balance->used_days);
        $this->assertSame('2027-01', $balance->last_accrual_month);
        $this->assertDatabaseMissing('leave_balances', [
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'year' => 2027,
        ]);
    }

    public function test_it_fails_when_the_annual_leave_type_is_missing(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 5));

        $this->artisan('leave:accrue-annual')->assertFailed();
    }

    public function test_annual_leave_accrues_monthly_from_march_and_resets_in_march(): void
    {
        $annual = LeaveType::create([
            'code' => 'CL',
            'name' => 'Nghỉ phép năm',
            'color' => '#2f6bff',
            'default_days' => 1,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
        $employee = $this->makeUser('annual@test.vn');

        Carbon::setTestNow(Carbon::create(2026, 3, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $march = $this->balanceOf($employee, $annual, 2026);
        $this->assertSame(1.0, (float) $march->entitled_days);
        $this->assertSame('2026-03', $march->last_accrual_month);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();
        $this->assertSame(10.0, (float) $this->balanceOf($employee, $annual, 2026)->entitled_days);

        Carbon::setTestNow(Carbon::create(2027, 1, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();
        $this->assertSame(11.0, (float) $this->balanceOf($employee, $annual, 2026)->entitled_days);
        $this->assertDatabaseMissing('leave_balances', [
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'year' => 2027,
        ]);

        Carbon::setTestNow(Carbon::create(2027, 2, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $cycle = $this->balanceOf($employee, $annual, 2026);
        $this->assertSame(12.0, (float) $cycle->entitled_days);
        $cycle->used_days = 5;
        $cycle->save();

        Carbon::setTestNow(Carbon::create(2027, 3, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $reset = $this->balanceOf($employee, $annual, 2027);
        $this->assertSame(1.0, (float) $reset->entitled_days);
        $this->assertSame(0.0, (float) $reset->carried_over);
        $this->assertSame(0.0, (float) $reset->used_days);
        $this->assertSame('2027-03', $reset->last_accrual_month);
    }

    public function test_new_account_starts_with_one_day_and_keeps_it_for_the_creation_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 9, 0));

        $annual = LeaveType::create([
            'code' => 'CL',
            'name' => 'Nghỉ phép năm',
            'color' => '#2f6bff',
            'default_days' => 1,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
        $employee = $this->makeUser('newbie@test.vn');

        app(BalanceService::class)->ensureForUser($employee, now()->year);

        $balance = $this->balanceOf($employee, $annual, LeaveBalance::cycleYear());
        $this->assertSame(1.0, (float) $balance->entitled_days);
        $this->assertSame('2026-12', $balance->last_accrual_month);

        $this->artisan('leave:accrue-annual')->assertSuccessful();
        $this->assertSame(1.0, (float) $this->balanceOf($employee, $annual, LeaveBalance::cycleYear())->entitled_days);

        Carbon::setTestNow(Carbon::create(2027, 1, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $this->assertSame(2.0, (float) $this->balanceOf($employee, $annual, LeaveBalance::cycleYear())->entitled_days);
    }

    public function test_annual_seniority_is_kept_when_the_new_cycle_starts_in_march(): void
    {
        $annual = LeaveType::create([
            'code' => 'CL',
            'name' => 'Phép năm',
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);
        $employee = $this->makeUser('seniority@test.vn');

        LeaveBalance::create([
            'user_id' => $employee->id,
            'year' => 2026,
            'leave_type_id' => $annual->id,
            'entitled_days' => 12,
            'used_days' => 5,
            'carried_over' => 3,
        ]);

        Carbon::setTestNow(Carbon::create(2027, 3, 1, 0, 5));
        $this->artisan('leave:accrue-annual')->assertSuccessful();

        $reset = $this->balanceOf($employee, $annual, 2027);
        $this->assertSame(1.0, (float) $reset->entitled_days);
        $this->assertSame(3.0, (float) $reset->carried_over);
        $this->assertSame(0.0, (float) $reset->used_days);
        $this->assertSame(4.0, $reset->totalEntitled());
    }

    /** @return array{0: LeaveType, 1: LeaveType} */
    private function seedTypes(): array
    {
        $annual = LeaveType::create([
            'code' => 'CL',
            'name' => 'Phép năm',
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);

        $other = LeaveType::create([
            'code' => 'SL',
            'name' => 'Nghỉ ốm',
            'color' => '#e5484d',
            'default_days' => 10,
            'deduct_balance' => true,
            'requires_attachment' => true,
            'is_paid' => true,
            'active' => true,
        ]);

        return [$annual, $other];
    }

    private function makeUser(string $email, string $status = 'active'): User
    {
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);

        return User::create([
            'name' => 'Nhân viên '.$email,
            'email' => $email,
            'password' => 'password123',
            'role_id' => $role->id,
            'status' => $status,
        ]);
    }

    private function balance(User $user, LeaveType $type, int $year, float $entitled, float $used = 0): LeaveBalance
    {
        return LeaveBalance::create([
            'user_id' => $user->id,
            'year' => $year,
            'leave_type_id' => $type->id,
            'entitled_days' => $entitled,
            'used_days' => $used,
            'carried_over' => 0,
        ]);
    }

    private function balanceOf(User $user, LeaveType $type, int $year): LeaveBalance
    {
        return LeaveBalance::where([
            'user_id' => $user->id,
            'year' => $year,
            'leave_type_id' => $type->id,
        ])->firstOrFail();
    }
}
