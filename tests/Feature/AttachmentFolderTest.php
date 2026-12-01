<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AttachmentStorage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AttachmentFolderTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);
        $employeeRole->permissions()->attach(
            Permission::firstOrCreate(['slug' => 'leave.create'], ['name' => 'Tạo đơn nghỉ'])->id
        );

        $hrRole = Role::create(['slug' => 'hr', 'name' => 'Nhân sự']);
        $hrRole->permissions()->attach(
            Permission::firstOrCreate(['slug' => 'leave.approve'], ['name' => 'Duyệt đơn nghỉ'])->id
        );

        User::create([
            'role_id' => $hrRole->id,
            'name' => 'Nhân sự duyệt',
            'email' => 'hr-approve@test.vn',
            'password' => bcrypt('Password@123'),
            'position' => 'Nhân sự',
            'active' => true,
            'status' => 'active',
        ]);

        $this->employee = User::create([
            'role_id' => $employeeRole->id,
            'name' => 'Nhân Viên Nghỉ',
            'email' => 'employee-attach@test.vn',
            'password' => bcrypt('Password@123'),
            'position' => 'Nhân viên',
            'active' => true,
            'status' => 'active',
        ]);
    }

    public function test_leave_attachment_is_stored_in_a_per_request_folder(): void
    {
        $type = LeaveType::where('code', 'TRIP')->firstOrFail();
        $start = now()->startOfDay()->next(Carbon::MONDAY);

        $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $type->id,
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'destination' => 'Chi nhánh Bình Dương',
            'reason' => 'Đi công tác kiểm tra tiến độ thi công tại chi nhánh.',
            'attachment' => UploadedFile::fake()->image('giay-to.jpg'),
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::latest('id')->firstOrFail();

        $this->assertMatchesRegularExpression(
            '#^uploads/attachments/leave/NP-\d{4}-\d{4}-nhan-vien-nghi/\d{14}_[A-Za-z0-9]+\.jpg$#',
            $leave->attachment
        );
        $this->assertFileExists(AttachmentStorage::path($leave->attachment));

        File::deleteDirectory(dirname(AttachmentStorage::path($leave->attachment)));
    }
}
