<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_wrong_email_shows_credentials_error(): void
    {
        $this->post(route('login.attempt'), [
            'email'    => 'khong.ton.tai@everland.vn',
            'password' => 'matkhau123',
        ])->assertSessionHasErrors(['email' => 'Email hoặc mật khẩu không đúng.']);

        $this->assertGuest();
    }

    public function test_wrong_password_shows_credentials_error(): void
    {
        $this->makeUser('thuan.pt@everland.vn', 'active');

        $this->post(route('login.attempt'), [
            'email'    => 'thuan.pt@everland.vn',
            'password' => 'sai-mat-khau',
        ])->assertSessionHasErrors(['email' => 'Email hoặc mật khẩu không đúng.']);

        $this->assertGuest();
    }

    public function test_locked_account_shows_locked_error(): void
    {
        $this->makeUser('nhan.vien@everland.vn', 'inactive');

        $this->post(route('login.attempt'), [
            'email'    => 'nhan.vien@everland.vn',
            'password' => 'matkhau123',
        ])->assertSessionHasErrors(['email' => 'Tài khoản đã bị khoá.']);

        $this->assertGuest();
    }

    public function test_active_account_with_correct_password_logs_in(): void
    {
        $user = $this->makeUser('thuan.pt@everland.vn', 'active');

        $this->post(route('login.attempt'), [
            'email'    => 'thuan.pt@everland.vn',
            'password' => 'matkhau123',
        ])->assertRedirect(route(home_route_name($user)));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_page_shows_live_organisation_stats(): void
    {
        $root = Department::create(['code' => 'EVL', 'name' => 'Tập đoàn Everland', 'level' => 1]);
        Department::create(['code' => 'BAN-A', 'name' => 'Ban Nhân sự', 'parent_id' => $root->id, 'level' => 2, 'active' => true]);
        Department::create(['code' => 'PH-OLD', 'name' => 'Phòng cũ', 'parent_id' => $root->id, 'level' => 2, 'active' => false]);

        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);
        $employeeRole = Role::create(['slug' => 'employee', 'name' => 'Nhân viên']);

        User::create(['name' => 'Quản trị 1', 'email' => 'a@everland.vn', 'password' => 'matkhau123', 'role_id' => $adminRole->id, 'status' => 'active']);
        User::create(['name' => 'Nhân viên 1', 'email' => 'nhanvien@everland.vn', 'password' => 'matkhau123', 'role_id' => $employeeRole->id, 'status' => 'active']);
        User::create(['name' => 'Nhân sự 2', 'email' => 'b@everland.vn', 'password' => 'matkhau123', 'role_id' => $adminRole->id, 'status' => 'inactive']);

        $this->get(route('login'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats === [
                'departments' => 1,
                'roles'       => 2,
                'levels'      => 2,
                'staff'       => 1,
            ])
            ->assertSee('Phòng ban &amp; khối', false)
            ->assertSee('Cấp quản lý')
            ->assertSee('Nhân sự đang làm việc');
    }

    private function makeUser(string $email, string $status): User
    {
        $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Quản trị hệ thống']);

        return User::create([
            'name'     => 'Người dùng ' . $email,
            'email'    => $email,
            'password' => 'matkhau123',
            'role_id'  => $role->id,
            'status'   => $status,
        ]);
    }
}
