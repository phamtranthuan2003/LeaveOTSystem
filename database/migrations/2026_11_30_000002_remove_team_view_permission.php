<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Permission::where('slug', 'team.view')->delete();

        DB::table('permissions')
            ->where('slug', 'calendar.view')
            ->update(['group' => 'Lịch']);
    }

    public function down(): void
    {
        Permission::updateOrCreate(
            ['slug' => 'team.view'],
            ['name' => 'Xem đội nhóm & quỹ phép thành viên', 'group' => 'Lịch']
        );
    }
};