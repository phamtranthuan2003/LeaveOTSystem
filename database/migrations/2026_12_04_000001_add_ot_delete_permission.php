<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::updateOrCreate(
            ['slug' => 'ot.delete'],
            ['name' => 'Xoá vĩnh viễn đơn OT', 'group' => 'Làm thêm giờ (OT)']
        );

        foreach (Role::whereIn('slug', ['admin', 'hr'])->pluck('id') as $roleId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permission->id,
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('slug', 'ot.delete')->delete();
    }
};
