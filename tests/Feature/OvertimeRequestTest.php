<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AttachmentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OvertimeRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);

        $employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);
        $employeeRole->permissions()->attach(
            Permission::firstOrCreate(['slug' => 'ot.create'], ['name' => 'Tạo đơn OT', 'group' => 'Làm thêm giờ (OT)'])->id
        );

        $directorRole = Role::create(['slug' => 'director', 'name' => 'Ban Giám đốc']);

        User::create([
            'name'     => 'Giám đốc',
            'email'    => 'director@test.vn',
            'password' => 'password123',
            'role_id'  => $directorRole->id,
            'status'   => 'active',
        ]);

        $this->employee = User::create([
            'name'     => 'Nhân viên OT',
            'email'    => 'ot@test.vn',
            'password' => 'password123',
            'role_id'  => $employeeRole->id,
            'status'   => 'active',
        ]);
    }

    public function test_overnight_overtime_is_accepted_and_hours_are_calculated(): void
    {
        $date = now()->addDay()->toDateString();

        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => $date,
            'start_time' => '17:30',
            'end_time'   => '01:00',
            'reason'     => 'Chạy tiến độ công trình buổi tối',
            'attachment' => $this->photo(),
        ])->assertSessionHasNoErrors();

        $ot = OvertimeRequest::first();
        $this->assertNotNull($ot);
        $this->assertSame(7.5, $ot->hours);
        $this->assertSame('01:00:00', $ot->end_time);
    }

    public function test_overtime_over_sixteen_hours_is_rejected(): void
    {
        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDay()->toDateString(),
            'start_time' => '17:30',
            'end_time'   => '10:00',
            'reason'     => 'Ca làm việc quá dài để kiểm tra giới hạn',
            'attachment' => $this->photo(),
        ])->assertSessionHasErrors('end_time');

        $this->assertDatabaseCount('overtime_requests', 0);
    }

    public function test_equal_start_and_end_time_is_rejected(): void
    {
        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDay()->toDateString(),
            'start_time' => '18:00',
            'end_time'   => '18:00',
            'reason'     => 'Khung giờ không hợp lệ để kiểm tra',
            'attachment' => $this->photo(),
        ])->assertSessionHasErrors('end_time');

        $this->assertDatabaseCount('overtime_requests', 0);
    }

    public function test_overnight_overtime_overlaps_early_morning_on_next_day(): void
    {
        $date = now()->addDay()->toDateString();

        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => $date,
            'start_time' => '22:00',
            'end_time'   => '02:00',
            'reason'     => 'Ca đêm chạy máy liên tục',
            'attachment' => $this->photo(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDays(2)->toDateString(),
            'start_time' => '01:00',
            'end_time'   => '03:00',
            'reason'     => 'Tiếp tục ca đêm sang hôm sau',
            'attachment' => $this->photo(),
        ])->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('overtime_requests', 1);
    }

    public function test_ot_type_and_multiplier_are_detected_from_the_date(): void
    {
        $monday = now()->startOfWeek()->addWeek();
        $saturday = $monday->copy()->addDays(5);
        $holiday = $monday->copy()->addDays(1);

        Holiday::create(['name' => 'Ngày lễ kiểm thử', 'holiday_date' => $holiday->toDateString()]);

        $post = fn (string $date) => $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => $date,
            'start_time' => '18:00',
            'end_time'   => '20:00',
            'reason'     => 'Kiểm tra loại ngày OT tự động',
            'attachment' => $this->photo(),
        ]);

        $post($monday->toDateString())->assertSessionHasNoErrors();
        $post($saturday->toDateString())->assertSessionHasNoErrors();
        $post($holiday->toDateString())->assertSessionHasNoErrors();

        $byDate = OvertimeRequest::all()->keyBy(fn ($ot) => $ot->ot_date->toDateString());

        $this->assertSame('weekday', $byDate[$monday->toDateString()]->ot_type);
        $this->assertSame(1.5, $byDate[$monday->toDateString()]->multiplier);
        $this->assertSame('weekend', $byDate[$saturday->toDateString()]->ot_type);
        $this->assertSame(2.0, $byDate[$saturday->toDateString()]->multiplier);
        $this->assertSame('holiday', $byDate[$holiday->toDateString()]->ot_type);
        $this->assertSame(3.0, $byDate[$holiday->toDateString()]->multiplier);
    }

    public function test_client_supplied_ot_type_is_ignored(): void
    {
        $monday = now()->startOfWeek()->addWeek();

        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => $monday->toDateString(),
            'start_time' => '18:00',
            'end_time'   => '20:00',
            'ot_type'    => 'holiday',
            'reason'     => 'Thử gửi loại ngày sai lên server',
            'attachment' => $this->photo(),
        ])->assertSessionHasNoErrors();

        $ot = OvertimeRequest::first();
        $this->assertSame('weekday', $ot->ot_type);
        $this->assertSame(1.5, $ot->multiplier);
    }

    public function test_overtime_requires_an_attached_photo(): void
    {
        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDay()->toDateString(),
            'start_time' => '18:00',
            'end_time'   => '20:00',
            'reason'     => 'Đơn OT không kèm ảnh minh chứng để kiểm thử',
        ])->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('overtime_requests', 0);
    }

    public function test_overtime_attachment_must_be_an_image(): void
    {
        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDay()->toDateString(),
            'start_time' => '18:00',
            'end_time'   => '20:00',
            'reason'     => 'Đơn OT đính kèm tệp không phải hình ảnh',
            'attachment' => UploadedFile::fake()->create('chung-tu.pdf', 120, 'application/pdf'),
        ])->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('overtime_requests', 0);
    }

    public function test_overtime_photo_is_stored_and_linked_on_the_detail_page(): void
    {
        $this->actingAs($this->employee)->post(route('overtime.store'), [
            'ot_date'    => now()->addDay()->toDateString(),
            'start_time' => '18:00',
            'end_time'   => '20:00',
            'reason'     => 'Đơn OT có ảnh minh chứng được lưu lại',
            'attachment' => $this->photo(),
        ])->assertSessionHasNoErrors();

        $ot = OvertimeRequest::firstOrFail();
        $this->assertNotNull($ot->attachment);
        $this->assertMatchesRegularExpression(
            '#^uploads/attachments/overtime/OT-\d{4}-\d{4}-nhan-vien-ot/\d{14}_[A-Za-z0-9]+\.jpg$#',
            $ot->attachment
        );
        $this->assertFileExists(AttachmentStorage::path($ot->attachment));

        $this->actingAs($this->employee)
            ->get(route('overtime.show', $ot))
            ->assertOk()
            ->assertSee('Hình ảnh minh chứng')
            ->assertSee(basename($ot->attachment));

        File::deleteDirectory(dirname(AttachmentStorage::path($ot->attachment)));
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('minh-chung.jpg');
    }
}
