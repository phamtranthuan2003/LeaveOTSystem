<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE leave_requests MODIFY day_type ENUM('full','morning','afternoon','quarter','quarter_morning','quarter_afternoon') NOT NULL DEFAULT 'full'");

            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->enum('day_type', ['full', 'morning', 'afternoon', 'quarter', 'quarter_morning', 'quarter_afternoon'])->default('full')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE leave_requests MODIFY day_type ENUM('full','morning','afternoon','quarter') NOT NULL DEFAULT 'full'");

            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->enum('day_type', ['full', 'morning', 'afternoon', 'quarter'])->default('full')->change();
        });
    }
};
