<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ForgotAttendanceCreditsTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $hr;
    private LeaveType $lateType;
    private LeaveType $forgotType;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $employeeRole = $this->makeRole('employee', ['leave.create', 'leave.view.own', 'leave.edit', 'leave.cancel.own']);
        $hrRole = $this->makeRole('hr', ['leave.view.all', 'leave.approve']);

        $this->employee = $this->makeUser('employee@test.vn', $employeeRole, 'Nhân viên');
        $this->hr = $this->makeUser('hr@test.vn', $hrRole, 'Nhân sự');

        $this->lateType = LeaveType::where('code', 'LATE')->firstOrFail();
        $this->forgotType = LeaveType::where('code', 'ATT')->firstOrFail();
    }

    public function test_new_users_start_with_one_forgot_attendance_credit(): void
    {
        $this->assertSame(1, (int) $this->employee->forgot_attendance_credits);
        $this->assertTrue($this->employee->hasForgotAttendanceCredit());

        $this->actingAs($this->employee)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('lượt quên chấm công trong tháng', false);
    }

    public function test_creating_a_forgot_attendance_request_consumes_the_monthly_credit(): void
    {
        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->forgotPayload(today()->subDays(2)))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, (int) $this->employee->fresh()->forgot_attendance_credits);
        $this->assertSame(1, LeaveRequest::where('leave_type_id', $this->forgotType->id)->count());
    }

    public function test_second_forgot_attendance_request_in_the_same_month_is_rejected(): void
    {
        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->forgotPayload(today()->subDays(2)))
            ->assertSessionHas('success');

        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->forgotPayload(today()->subDays(4)))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertSame(1, LeaveRequest::where('leave_type_id', $this->forgotType->id)->count());
        $this->assertSame(0, (int) $this->employee->fresh()->forgot_attendance_credits);
    }

    public function test_rejecting_a_forgot_attendance_request_returns_the_credit(): void
    {
        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->forgotPayload(today()->subDays(2)))
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();
        $this->assertSame(0, (int) $this->employee->fresh()->forgot_attendance_credits);

        $result = app(ApprovalService::class)->reject($leave->currentApproval(), $this->hr, 'Thiếu ảnh chấm công');

        $this->assertTrue($result['ok']);
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);
    }

    public function test_cancelling_a_forgot_attendance_request_returns_the_credit(): void
    {
        $this->actingAs($this->employee)
            ->post(route('leave.store'), $this->forgotPayload(today()->subDays(2)))
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->actingAs($this->employee)
            ->post(route('leave.cancel', $leave))
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);
    }

    public function test_switching_a_pending_request_to_forgot_attendance_consumes_and_restores_the_credit(): void
    {
        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->lateType->id,
            'start_date' => $monday->toDateString(),
            'start_time' => '08:30',
            'end_time' => '09:30',
            'reason' => 'Xe hỏng dọc đường nên đến muộn mất một tiếng.',
        ])->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();
        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);

        $this->actingAs($this->employee)
            ->put(route('leave.update', $leave), $this->forgotPayload(today()->subDay()))
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('success');

        $this->assertSame($this->forgotType->id, $leave->fresh()->leave_type_id);
        $this->assertSame(0, (int) $this->employee->fresh()->forgot_attendance_credits);

        $this->actingAs($this->employee)
            ->put(route('leave.update', $leave), [
                'leave_type_id' => $this->lateType->id,
                'start_date' => $monday->toDateString(),
                'start_time' => '08:30',
                'end_time' => '09:30',
                'reason' => 'Xe hỏng dọc đường nên đến muộn mất một tiếng.',
            ])
            ->assertSessionHas('success');

        $this->assertSame($this->lateType->id, $leave->fresh()->leave_type_id);
        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);
    }

    public function test_monthly_refill_runs_once_per_month_and_never_exceeds_one(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00'));

        User::whereKey($this->employee->id)->update([
            'forgot_attendance_credits' => 0,
            'forgot_attendance_refilled_at' => now(),
        ]);
        User::whereKey($this->hr->id)->update(['forgot_attendance_credits' => 3]);

        $this->artisan('leave:refill-forgot-attendance')->assertSuccessful();

        // Trong cùng tháng: người đã dùng 0 không được cộng lại, người bị vượt 1 bị chốt về 1.
        $this->assertSame(0, (int) $this->employee->fresh()->forgot_attendance_credits);
        $this->assertSame(1, (int) $this->hr->fresh()->forgot_attendance_credits);

        $this->travelTo(Carbon::parse('2027-01-02 00:10:00'));
        $this->artisan('leave:refill-forgot-attendance')->assertSuccessful();

        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);
        $this->assertSame(1, (int) $this->hr->fresh()->forgot_attendance_credits);

        // Chạy lại trong cùng tháng không cộng dồn.
        $this->artisan('leave:refill-forgot-attendance')->assertSuccessful();
        $this->assertSame(1, (int) $this->employee->fresh()->forgot_attendance_credits);
    }

    private function forgotPayload(Carbon $date): array
    {
        return [
            'leave_type_id' => $this->forgotType->id,
            'start_date' => $date->toDateString(),
            'attendance_side' => 'in',
            'start_time' => '08:05',
            'reason' => 'Quên chấm công vào do vào gấp cuộc họp đầu giờ.',
        ];
    }

    private function makeRole(string $slug, array $permissions): Role
    {
        $role = Role::create(['slug' => $slug, 'name' => ucfirst($slug)]);

        $role->permissions()->attach(
            collect($permissions)->map(fn (string $slug) => Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug]
            )->id)
        );

        return $role;
    }

    private function makeUser(string $email, Role $role, string $name): User
    {
        return User::create([
            'role_id' => $role->id,
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('Password@123'),
            'position' => 'Nhân viên',
            'active' => true,
            'status' => 'active',
        ])->refresh();
    }
}
