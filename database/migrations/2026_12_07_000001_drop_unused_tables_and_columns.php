<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_verified_at'));
        }

        if (Schema::hasColumn('app_notifications', 'read_at')) {
            Schema::table('app_notifications', fn (Blueprint $table) => $table->dropColumn('read_at'));
        }

        $settingColumns = array_values(array_filter(
            ['group', 'label'],
            fn (string $column) => Schema::hasColumn('settings', $column)
        ));

        if ($settingColumns !== []) {
            Schema::table('settings', fn (Blueprint $table) => $table->dropColumn($settingColumns));
        }

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->timestamp('email_verified_at')->nullable()->after('email'));
        }

        if (! Schema::hasColumn('app_notifications', 'read_at')) {
            Schema::table('app_notifications', fn (Blueprint $table) => $table->timestamp('read_at')->nullable());
        }

        if (! Schema::hasColumn('settings', 'group')) {
            Schema::table('settings', fn (Blueprint $table) => $table->string('group')->nullable()->after('value'));
        }

        if (! Schema::hasColumn('settings', 'label')) {
            Schema::table('settings', fn (Blueprint $table) => $table->string('label')->nullable()->after('group'));
        }

        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! Schema::hasTable('job_batches')) {
            Schema::create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (! Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
    }
};
