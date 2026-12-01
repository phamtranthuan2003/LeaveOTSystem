<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('forgot_attendance_credits')->default(1)->after('status');
            $table->timestamp('forgot_attendance_refilled_at')->nullable()->useCurrent()->after('forgot_attendance_credits');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['forgot_attendance_credits', 'forgot_attendance_refilled_at']);
        });
    }
};
