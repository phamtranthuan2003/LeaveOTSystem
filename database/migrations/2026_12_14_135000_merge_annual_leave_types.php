<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_types')) {
            return;
        }

        DB::transaction(function () {
            $legacyAnnual = DB::table('leave_types')->where('code', 'AL')->first();
            $clType = DB::table('leave_types')->where('code', 'CL')->first();

            if ($legacyAnnual && $clType) {
                $this->mergeBalances((int) $legacyAnnual->id, (int) $clType->id);

                if (Schema::hasTable('leave_requests')) {
                    DB::table('leave_requests')
                        ->where('leave_type_id', $legacyAnnual->id)
                        ->update(['leave_type_id' => $clType->id]);
                }

                DB::table('leave_types')
                    ->where('id', $clType->id)
                    ->update($this->annualTypeAttributes());

                DB::table('leave_types')->where('id', $legacyAnnual->id)->delete();

                return;
            }

            if ($legacyAnnual) {
                DB::table('leave_types')
                    ->where('id', $legacyAnnual->id)
                    ->update($this->annualTypeAttributes() + ['code' => 'CL']);

                return;
            }

            if ($clType) {
                DB::table('leave_types')
                    ->where('id', $clType->id)
                    ->update($this->annualTypeAttributes());
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('AL and CL history was merged; restore a database backup to reverse this migration.');
    }

    private function annualTypeAttributes(): array
    {
        return [
            'name' => 'Phép năm',
            'category' => 'leave',
            'color' => '#2f6bff',
            'default_days' => 12,
            'deduct_balance' => true,
            'requires_attachment' => false,
            'is_paid' => true,
            'description' => 'Nghỉ phép hưởng lương theo hợp đồng lao động.',
            'active' => true,
            'updated_at' => now(),
        ];
    }

    private function mergeBalances(int $sourceTypeId, int $targetTypeId): void
    {
        if (! Schema::hasTable('leave_balances')) {
            return;
        }

        $sourceBalances = DB::table('leave_balances')
            ->where('leave_type_id', $sourceTypeId)
            ->orderBy('id')
            ->get();

        foreach ($sourceBalances as $source) {
            $target = DB::table('leave_balances')
                ->where('user_id', $source->user_id)
                ->where('year', $source->year)
                ->where('leave_type_id', $targetTypeId)
                ->first();

            if (! $target) {
                DB::table('leave_balances')
                    ->where('id', $source->id)
                    ->update(['leave_type_id' => $targetTypeId]);

                continue;
            }

            $months = array_filter([$source->last_accrual_month, $target->last_accrual_month]);
            $notes = array_values(array_unique(array_filter([$target->note, $source->note])));

            DB::table('leave_balances')
                ->where('id', $target->id)
                ->update([
                    'entitled_days' => round((float) $target->entitled_days + (float) $source->entitled_days, 1),
                    'used_days' => round((float) $target->used_days + (float) $source->used_days, 1),
                    'carried_over' => round((float) $target->carried_over + (float) $source->carried_over, 1),
                    'last_accrual_month' => $months ? max($months) : null,
                    'note' => $notes ? Str::limit(implode(' | ', $notes), 255, '') : null,
                    'updated_at' => now(),
                ]);

            DB::table('leave_balances')->where('id', $source->id)->delete();
        }
    }
};
