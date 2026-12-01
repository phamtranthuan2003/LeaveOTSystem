<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $late = DB::table('leave_types')->where('code', 'LATE')->first();
        $early = DB::table('leave_types')->where('code', 'EARLY')->first();

        if (! $late && $early) {
            DB::table('leave_types')->where('id', $early->id)->update(['code' => 'LATE']);
            $late = DB::table('leave_types')->where('id', $early->id)->first();
        }

        if ($late) {
            DB::table('leave_types')->where('id', $late->id)->update([
                'name' => 'Đi muộn / về sớm',
                'category' => 'late_early',
                'color' => '#f97316',
                'description' => 'Đăng ký đi muộn hoặc về sớm trong ngày kèm khung giờ thực tế.',
                'updated_at' => now(),
            ]);
        }

        if ($early && $late) {
            DB::table('leave_requests')
                ->where('leave_type_id', $early->id)
                ->update(['leave_type_id' => $late->id, 'updated_at' => now()]);

            DB::table('leave_types')->where('id', $early->id)->delete();
        }
    }

    public function down(): void
    {
        $now = now();

        DB::table('leave_types')->updateOrInsert(
            ['code' => 'EARLY'],
            [
                'name' => 'Về sớm',
                'category' => 'late_early',
                'color' => '#eab308',
                'description' => 'Đăng ký về sớm trong ngày kèm khung giờ thực tế.',
                'default_days' => 0,
                'deduct_balance' => false,
                'requires_attachment' => false,
                'is_paid' => true,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }
};
