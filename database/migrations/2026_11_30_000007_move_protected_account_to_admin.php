<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereIn('email', ['thuan.pt@everland.vn', 'duc.vm@everland.vn'])
            ->update(['is_protected' => false]);

        DB::table('users')->where('email', 'dinh.dd@everland.vn')
            ->update(['is_protected' => true]);
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'dinh.dd@everland.vn')
            ->update(['is_protected' => false]);

        DB::table('users')->whereIn('email', ['thuan.pt@everland.vn', 'duc.vm@everland.vn'])
            ->update(['is_protected' => true]);
    }
};
