<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->string('category', 30)->default('leave')->after('name');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('day_type');
            $table->time('end_time')->nullable()->after('start_time');
            $table->unsignedInteger('duration_minutes')->nullable()->after('end_time');
            $table->string('destination', 150)->nullable()->after('duration_minutes');
            $table->string('attendance_side', 10)->nullable()->after('destination');
        });

        $now = now();
        $types = [
            [
                'code' => 'LATE',
                'name' => 'Đi muộn / về sớm',
                'category' => 'late_early',
                'color' => '#f97316',
                'description' => 'Đăng ký đi muộn hoặc về sớm trong ngày kèm khung giờ thực tế.',
            ],
            [
                'code' => 'TRIP',
                'name' => 'Đi công tác',
                'category' => 'business_trip',
                'color' => '#0ea5e9',
                'description' => 'Đăng ký đi công tác theo khoảng ngày và địa điểm.',
            ],
            [
                'code' => 'ATT',
                'name' => 'Quên chấm công',
                'category' => 'forgot_attendance',
                'color' => '#8b5cf6',
                'description' => 'Bổ sung giờ chấm công vào/ra bị quên.',
            ],
        ];

        foreach ($types as $type) {
            DB::table('leave_types')->updateOrInsert(
                ['code' => $type['code']],
                $type + [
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
    }

    public function down(): void
    {
        $typeIds = DB::table('leave_types')->whereIn('code', ['LATE', 'TRIP', 'ATT'])->pluck('id');
        $usedIds = DB::table('leave_requests')->whereIn('leave_type_id', $typeIds)->pluck('leave_type_id');

        DB::table('leave_types')->whereIn('id', $typeIds->diff($usedIds))->delete();

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['start_time', 'end_time', 'duration_minutes', 'destination', 'attendance_side']);
        });

        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
