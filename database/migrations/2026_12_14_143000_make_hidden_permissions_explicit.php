<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'leave.edit.all' => [
                'name' => 'Chỉnh sửa đơn nghỉ phép của người khác',
                'group' => 'Nghỉ phép',
                'roles' => ['admin', 'hr'],
            ],
            'records.purge' => [
                'name' => 'Xoá bản ghi hoặc toàn bộ nhật ký hoạt động',
                'group' => 'Hệ thống',
                'roles' => ['admin'],
            ],
        ];

        $roleIds = Role::whereIn('slug', ['admin', 'hr'])->pluck('id', 'slug');

        foreach ($definitions as $slug => $definition) {
            $permission = Permission::updateOrCreate(
                ['slug' => $slug],
                ['name' => $definition['name'], 'group' => $definition['group']]
            );

            foreach ($definition['roles'] as $roleSlug) {
                if (! isset($roleIds[$roleSlug])) {
                    continue;
                }

                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleIds[$roleSlug],
                    'permission_id' => $permission->id,
                ]);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('slug', [
            'leave.edit.all',
            'records.purge',
        ])->delete();
    }
};
