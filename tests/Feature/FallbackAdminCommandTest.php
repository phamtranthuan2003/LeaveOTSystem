<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FallbackAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_an_active_admin_from_env_config(): void
    {
        $adminRole = Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);

        config([
            'app.fallback_admin.name' => 'Quản trị dự phòng',
            'app.fallback_admin.email' => 'admin.dp@test.vn',
            'app.fallback_admin.password' => 'Secret@12345',
        ]);

        $this->artisan('admin:fallback')->assertSuccessful();

        $user = User::where('email', 'admin.dp@test.vn')->firstOrFail();

        $this->assertSame($adminRole->id, $user->role_id);
        $this->assertSame('Quản trị dự phòng', $user->name);
        $this->assertSame('active', $user->status);
        $this->assertTrue(Hash::check('Secret@12345', $user->password));
    }

    public function test_command_is_idempotent_and_syncs_the_password(): void
    {
        Role::create(['slug' => 'admin', 'name' => 'Quản trị hệ thống']);

        config([
            'app.fallback_admin.email' => 'admin.dp@test.vn',
            'app.fallback_admin.password' => 'Secret@12345',
        ]);

        $this->artisan('admin:fallback')->assertSuccessful();
        config(['app.fallback_admin.password' => 'Rotated@67890']);
        $this->artisan('admin:fallback')->assertSuccessful();

        $this->assertSame(1, User::where('email', 'admin.dp@test.vn')->count());
        $this->assertTrue(Hash::check('Rotated@67890', User::where('email', 'admin.dp@test.vn')->firstOrFail()->password));
    }

    public function test_command_fails_when_env_credentials_are_missing(): void
    {
        config([
            'app.fallback_admin.email' => null,
            'app.fallback_admin.password' => null,
        ]);

        $this->artisan('admin:fallback')->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
