<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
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

class LeaveRequestTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $hr;
    private LeaveType $lateType;
    private LeaveType $tripType;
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
        $this->tripType = LeaveType::where('code', 'TRIP')->firstOrFail();
        $this->forgotType = LeaveType::where('code', 'ATT')->firstOrFail();
    }

    public function test_seeded_types_have_the_expected_categories_and_do_not_deduct_balance(): void
    {
        $this->assertSame(LeaveType::CATEGORY_LATE_EARLY, $this->lateType->category);
        $this->assertSame('Đi muộn / về sớm', $this->lateType->name);
        $this->assertSame(0, LeaveType::where('code', 'EARLY')->count());
        $this->assertSame(LeaveType::CATEGORY_BUSINESS_TRIP, $this->tripType->category);
        $this->assertSame(LeaveType::CATEGORY_FORGOT_ATTENDANCE, $this->forgotType->category);
        $this->assertFalse($this->lateType->deduct_balance);
        $this->assertFalse($this->tripType->deduct_balance);
        $this->assertFalse($this->forgotType->deduct_balance);
    }

    public function test_create_form_and_detail_screens_render_for_the_new_request_types(): void
    {
        $this->actingAs($this->employee)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Loại đơn')
            ->assertSee('Đi công tác');

        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->tripType->id,
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'destination' => 'Văn phòng đối tác quận 1',
            'reason' => 'Đi công tác làm việc trực tiếp với đối tác trong ngày.',
        ]);

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->actingAs($this->employee)
            ->get(route('leave.show', $leave))
            ->assertOk()
            ->assertSee('Nơi công tác')
            ->assertSee('Văn phòng đối tác quận 1');

        $this->actingAs($this->employee)
            ->get(route('leave.edit', $leave))
            ->assertOk()
            ->assertSee('Chỉnh sửa đơn đi công tác');
    }

    public function test_late_early_request_is_created_with_duration_and_without_balance_deduction(): void
    {
        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->lateType->id,
                'start_date' => $start->toDateString(),
                'start_time' => '08:30',
                'end_time' => '09:30',
                'reason' => 'Xe bị hỏng dọc đường nên đến muộn mất một tiếng.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame($start->toDateString(), $leave->start_date->toDateString());
        $this->assertSame($start->toDateString(), $leave->end_date->toDateString());
        $this->assertSame(60, $leave->duration_minutes);
        $this->assertSame(0.0, $leave->total_days);
        $this->assertFalse($leave->balance_deducted);
        $this->assertSame(1, $leave->approvals()->count());
        $this->assertDatabaseCount('leave_balances', 0);

        $this->actingAs($this->employee)
            ->get(route('leave.show', $leave))
            ->assertOk()
            ->assertSee('Khung giờ')
            ->assertSee('1 giờ');
    }

    public function test_business_trip_requires_destination_and_counts_working_days(): void
    {
        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->tripType->id,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addDay()->toDateString(),
                'reason' => 'Đi công tác làm việc với đối tác tại chi nhánh.',
            ])
            ->assertSessionHasErrors('destination');

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->tripType->id,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addDay()->toDateString(),
                'destination' => 'Chi nhánh Hà Nội',
                'reason' => 'Đi công tác làm việc với đối tác tại chi nhánh.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame('Chi nhánh Hà Nội', $leave->destination);
        $this->assertSame(2.0, $leave->total_days);
        $this->assertFalse($leave->balance_deducted);
        $this->assertDatabaseCount('leave_balances', 0);
    }

    public function test_business_trip_supports_half_and_quarter_day_within_one_day(): void
    {
        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)
            ->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Nửa buổi sáng (0,25 ngày)')
            ->assertSee('Nửa buổi chiều (0,25 ngày)');

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->tripType->id,
                'start_date' => $monday->toDateString(),
                'end_date' => $monday->toDateString(),
                'day_type' => 'morning',
                'start_time' => '08:00',
                'end_time' => '12:00',
                'destination' => 'Văn phòng đối tác quận 1',
                'reason' => 'Đi công tác buổi sáng tại văn phòng đối tác.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $morningTrip = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame('morning', $morningTrip->day_type);
        $this->assertSame(0.5, (float) $morningTrip->total_days);
        $this->assertNull($morningTrip->start_time);
        $this->assertNull($morningTrip->end_time);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->tripType->id,
                'start_date' => $monday->copy()->addDay()->toDateString(),
                'end_date' => $monday->copy()->addDay()->toDateString(),
                'day_type' => 'quarter_afternoon',
                'destination' => 'Chi nhánh Bình Dương',
                'reason' => 'Ghé chi nhánh Bình Dương kiểm tra tiến độ trong buổi.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $quarterTrip = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame('quarter_afternoon', $quarterTrip->day_type);
        $this->assertSame(0.25, (float) $quarterTrip->total_days);
    }

    public function test_business_trip_half_day_is_limited_to_a_single_day(): void
    {
        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->tripType->id,
                'start_date' => $monday->toDateString(),
                'end_date' => $monday->copy()->addDay()->toDateString(),
                'day_type' => 'quarter_morning',
                'destination' => 'Chi nhánh Đồng Nai',
                'reason' => 'Đi công tác nhiều ngày kiểm tra hoạt động chi nhánh.',
            ])
            ->assertSessionHasErrors('day_type');

        $this->assertSame(0, LeaveRequest::where('leave_type_id', $this->tripType->id)->count());
    }

    public function test_regular_leave_requests_support_quarter_day(): void
    {
        $type = LeaveType::create([
            'code' => 'QRT',
            'name' => 'Nghỉ việc riêng',
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#2f6bff',
            'default_days' => 0,
            'deduct_balance' => false,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);

        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $type->id,
                'start_date' => $monday->toDateString(),
                'end_date' => $monday->toDateString(),
                'day_type' => 'quarter_morning',
                'reason' => 'Xin về sớm một phần tư ngày để giải quyết việc gia đình.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame('quarter_morning', $leave->day_type);
        $this->assertSame(0.25, (float) $leave->total_days);
        $this->assertFalse($leave->balance_deducted);

        $this->actingAs($this->employee)
            ->get(route('leave.show', $leave))
            ->assertOk()
            ->assertSee('Nửa buổi sáng');
    }

    public function test_forgot_attendance_requires_the_time_that_matches_the_reported_side(): void
    {
        $date = today()->subDays(3);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->forgotType->id,
                'start_date' => $date->toDateString(),
                'attendance_side' => 'in',
                'reason' => 'Quên chấm công vào do vào gấp cuộc họp đầu giờ.',
            ])
            ->assertSessionHasErrors('start_time');

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->forgotType->id,
                'start_date' => $date->toDateString(),
                'attendance_side' => 'in',
                'start_time' => '08:05',
                'reason' => 'Quên chấm công vào do vào gấp cuộc họp đầu giờ.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->assertSame('in', $leave->attendance_side);
        $this->assertSame(0.0, $leave->total_days);
        $this->assertFalse($leave->balance_deducted);

        $this->actingAs($this->employee)
            ->get(route('leave.show', $leave))
            ->assertOk()
            ->assertSee('Quên chấm công vào');
    }

    public function test_forgot_attendance_rejects_dates_older_than_thirty_days_and_duplicates(): void
    {
        $older = today()->subDays(31);

        $this->actingAs($this->employee)
            ->post(route('leave.store'), [
                'leave_type_id' => $this->forgotType->id,
                'start_date' => $older->toDateString(),
                'attendance_side' => 'in',
                'start_time' => '08:05',
                'reason' => 'Quên chấm công vào của ngày làm việc trước đó.',
            ])
            ->assertSessionHasErrors('start_date');

        $date = today()->subDays(2);

        $payload = [
            'leave_type_id' => $this->forgotType->id,
            'start_date' => $date->toDateString(),
            'attendance_side' => 'in',
            'start_time' => '08:05',
            'reason' => 'Quên chấm công vào của ngày làm việc trước đó.',
        ];

        $this->actingAs($this->employee)->post(route('leave.store'), $payload)->assertSessionHas('success');

        $this->actingAs($this->employee)
            ->post(route('leave.store'), $payload)
            ->assertSessionHasErrors('start_date');

        $this->assertSame(1, LeaveRequest::whereDate('start_date', $date->toDateString())->count());
    }

    public function test_late_early_request_can_be_edited_and_recomputes_duration(): void
    {
        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->lateType->id,
            'start_date' => $start->toDateString(),
            'start_time' => '08:30',
            'end_time' => '09:30',
            'reason' => 'Xe bị hỏng dọc đường nên đến muộn mất một tiếng.',
        ]);

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->actingAs($this->employee)
            ->put(route('leave.update', $leave), [
                'leave_type_id' => $this->lateType->id,
                'start_date' => $start->toDateString(),
                'start_time' => '07:30',
                'end_time' => '08:15',
                'reason' => 'Cập nhật lại khung giờ đi muộn theo xác nhận của quản lý.',
            ])
            ->assertRedirect(route('leave.show', $leave))
            ->assertSessionHas('success');

        $leave->refresh();

        $this->assertSame(45, $leave->duration_minutes);
        $this->assertSame(0.0, $leave->total_days);
        $this->assertFalse($leave->balance_deducted);
    }

    public function test_approving_a_new_request_type_never_deducts_leave_balance(): void
    {
        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->tripType->id,
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'destination' => 'Nhà máy Bình Dương',
            'reason' => 'Đi công tác kiểm tra dây chuyền sản xuất tại nhà máy.',
        ]);

        $leave = LeaveRequest::latest('id')->firstOrFail();
        $approval = $leave->currentApproval();

        $result = app(ApprovalService::class)->approve($approval, $this->hr, 'Đồng ý');

        $this->assertTrue($result['ok']);
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertFalse($leave->fresh()->balance_deducted);
        $this->assertDatabaseCount('leave_balances', 0);
    }

    public function test_leave_request_days_cannot_exceed_the_type_maximum(): void
    {
        $limited = LeaveType::create([
            'code' => 'LIM',
            'name' => 'Nghỉ giới hạn',
            'category' => LeaveType::CATEGORY_LEAVE,
            'color' => '#123456',
            'default_days' => 2,
            'deduct_balance' => false,
            'requires_attachment' => false,
            'is_paid' => true,
            'active' => true,
        ]);

        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $payload = [
            'leave_type_id' => $limited->id,
            'start_date' => $monday->toDateString(),
            'end_date' => $monday->copy()->addDays(2)->toDateString(),
            'day_type' => 'full',
            'reason' => 'Nghỉ việc riêng dài ngày theo kế hoạch đã báo trước.',
        ];

        $this->actingAs($this->employee)
            ->post(route('leave.store'), $payload)
            ->assertSessionHasErrors('leave_type_id');

        $this->assertSame(0, LeaveRequest::where('leave_type_id', $limited->id)->count());

        $payload['end_date'] = $monday->copy()->addDay()->toDateString();

        $this->actingAs($this->employee)
            ->post(route('leave.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2.0, LeaveRequest::latest('id')->firstOrFail()->total_days);
    }

    public function test_late_early_requests_are_capped_per_month(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $this->lateType->update(['default_days' => 2]);

        $send = fn (string $date) => $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->lateType->id,
            'start_date' => $date,
            'start_time' => '08:30',
            'end_time' => '09:30',
            'reason' => 'Xe bị hỏng dọc đường nên đến muộn mất một tiếng.',
        ]);

        $send('2026-12-07')->assertRedirect()->assertSessionHas('success');
        $send('2026-12-08')->assertRedirect()->assertSessionHas('success');

        $send('2026-12-09')->assertSessionHasErrors('leave_type_id');

        $this->assertSame(2, LeaveRequest::where('leave_type_id', $this->lateType->id)->count());
    }

    public function test_late_early_cap_is_counted_per_month_and_ignores_other_months(): void
    {
        $this->travelTo(Carbon::parse('2026-12-30 09:00:00'));
        $this->lateType->update(['default_days' => 1]);

        $send = fn (string $date) => $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->lateType->id,
            'start_date' => $date,
            'start_time' => '08:30',
            'end_time' => '09:30',
            'reason' => 'Xe bị hỏng dọc đường nên đến muộn mất một tiếng.',
        ]);

        $send('2026-12-30')->assertRedirect()->assertSessionHas('success');
        $send('2026-12-31')->assertSessionHasErrors('leave_type_id');

        $this->travelTo(Carbon::parse('2027-01-04 09:00:00'));
        $send('2027-01-04')->assertRedirect()->assertSessionHas('success');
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
        ]);
    }
}
