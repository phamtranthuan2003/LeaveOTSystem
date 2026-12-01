<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['is_protected' => false]);

        DB::table('users')->where('email', 'admin@everland.vn')
            ->update(['is_protected' => true]);
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'admin@everland.vn')
            ->update(['is_protected' => false]);

        DB::table('users')->where('email', 'dinh.dd@everland.vn')
            ->update(['is_protected' => true]);
    }
};
