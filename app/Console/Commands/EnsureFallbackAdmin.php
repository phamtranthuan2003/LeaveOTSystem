<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

class EnsureFallbackAdmin extends Command
{
    protected $signature = 'admin:fallback';

    protected $description = 'Tạo hoặc cập nhật tài khoản admin dự phòng từ biến môi trường FALLBACK_ADMIN_*';

    public function handle(): int
    {
        $email = config('app.fallback_admin.email');
        $password = config('app.fallback_admin.password');

        if (blank($email) || blank($password)) {
            $this->error('Thiếu FALLBACK_ADMIN_EMAIL hoặc FALLBACK_ADMIN_PASSWORD trong .env.');

            return self::FAILURE;
        }

        $adminRole = Role::where('slug', 'admin')->first();

        if (! $adminRole) {
            $this->error('Chưa có vai trò admin trong hệ thống.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => config('app.fallback_admin.name') ?: 'Quản trị dự phòng',
                'password' => $password,
                'role_id' => $adminRole->id,
                'position' => 'Quản trị hệ thống',
                'active' => true,
                'status' => 'active',
            ]
        );

        $this->info(($user->wasRecentlyCreated ? 'Đã tạo' : 'Đã cập nhật')." tài khoản admin dự phòng: {$user->email}");

        return self::SUCCESS;
    }
}
