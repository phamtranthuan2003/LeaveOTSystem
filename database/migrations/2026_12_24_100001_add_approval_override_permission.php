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
            ['slug' => 'approval.override'],
            [
                'name' => 'Duyệt thay cho người được phân công (nghỉ phép / OT)',
                'group' => 'Phê duyệt',
            ]
        );

        $roleIds = Role::whereIn('slug', ['admin', 'hr'])->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permission->id,
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('slug', 'approval.override')->delete();
    }
};
