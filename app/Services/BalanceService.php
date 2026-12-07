<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BalanceService
{
    private ?LeaveType $annualType = null;

    private bool $annualTypeLoaded = false;

    protected function annualType(): ?LeaveType
    {
        if (! $this->annualTypeLoaded) {
            $this->annualType = LeaveType::annual();
            $this->annualTypeLoaded = true;
        }

        return $this->annualType;
    }

    public function entitlementFor(LeaveType $type): float
    {
        if ($this->annualType()?->id === $type->id) {
            return 1.0;
        }

        return (float) $type->default_days;
    }

    public function ensureForUser(User $user, int $year): int
    {
        $created = 0;

        $types = LeaveType::where('active', true)->where('deduct_balance', true)->get();

        foreach ($types as $type) {
            $targetYear = $this->annualType()?->id === $type->id ? LeaveBalance::cycleYear() : $year;

            if ($this->firstOrCreateBalance($user, $type, $targetYear, false)->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    public function firstOrCreateBalance(User $user, LeaveType $type, int $year, bool $carryOver = true): LeaveBalance
    {
        $existing = LeaveBalance::where([
            'user_id' => $user->id,
            'year' => $year,
            'leave_type_id' => $type->id,
        ])->first();

        if ($existing) {
            return $existing;
        }

        $carried = 0.0;
        $isAnnual = $this->annualType()?->id === $type->id;

        if ($isAnnual) {
            // Thâm niên giữ nguyên qua kỳ phép mới (tháng 3), chỉ ngày được hưởng reset.
            $previous = LeaveBalance::where([
                'user_id' => $user->id,
                'year' => $year - 1,
                'leave_type_id' => $type->id,
            ])->first();

            $carried = (float) ($previous?->carried_over ?? 0);
        } elseif ($carryOver) {
            $previous = LeaveBalance::where([
                'user_id' => $user->id,
                'year' => $year - 1,
                'leave_type_id' => $type->id,
            ])->first();

            if ($previous) {
                $carried = min((float) setting('max_carry_over', 5), $previous->remaining());
            }
        }

        return LeaveBalance::create([
            'user_id' => $user->id,
            'year' => $year,
            'leave_type_id' => $type->id,
            'entitled_days' => $this->entitlementFor($type),
            'used_days' => 0,
            'carried_over' => $carried,
            'last_accrual_month' => $isAnnual ? now()->format('Y-m') : null,
            'note' => ! $isAnnual && $carried > 0 ? 'Chuyển từ năm '.($year - 1) : null,
        ]);
    }

    /**
     * Cộng 1 ngày cho mỗi nhân sự đang làm việc, mỗi kỳ chỉ cộng một lần.
     */
    public function accrueMonthly(LeaveType $type, CarbonInterface $month): int
    {
        $marker = $month->format('Y-m');
        $year = $this->annualType()?->id === $type->id ? LeaveBalance::cycleYear($month) : (int) $month->year;
        $isAnnual = $this->annualType()?->id === $type->id;
        $accrued = 0;
        $daysAdded = 0.0;

        User::active()
            ->excludingAdminAndHr()
            ->chunkById(200, function ($users) use ($type, $year, $marker, $month, $isAnnual, &$accrued, &$daysAdded) {
            foreach ($users as $user) {
                $added = DB::transaction(function () use ($user, $type, $year, $marker, $month, $isAnnual) {
                    $balance = $this->firstOrCreateBalance($user, $type, $year);
                    $justCreated = $balance->wasRecentlyCreated;

                    $balance = LeaveBalance::whereKey($balance->id)->lockForUpdate()->first();

                    if ($justCreated && $isAnnual) {
                        // Quỹ phép năm mới đã có sẵn 1 ngày (kỳ mới hoặc tài khoản mới), chỉ ghi nhận kỳ cộng.
                        if ($balance->last_accrual_month !== $marker) {
                            $balance->last_accrual_month = $marker;
                            $balance->save();
                        }

                        return 0.0;
                    }

                    if ($balance->last_accrual_month === $marker) {
                        return null;
                    }

                    $days = 1;

                    if ($balance->last_accrual_month) {
                        $last = CarbonImmutable::createFromFormat('!Y-m', $balance->last_accrual_month);

                        if ($last->greaterThanOrEqualTo($month)) {
                            return null;
                        }

                        $days = max(1, (int) round($last->diffInMonths($month)));
                    }

                    $balance->entitled_days = round((float) $balance->entitled_days + $days, 1);
                    $balance->last_accrual_month = $marker;
                    $balance->save();

                    return (float) $days;
                });

                if ($added !== null) {
                    $accrued++;
                    $daysAdded += $added;
                }
            }
        });

        if ($accrued > 0) {
            AuditLogger::log(
                'balance.accrue',
                'balances',
                'Cộng phép tự động kỳ '.$marker.' cho '.$accrued.' nhân sự'.($daysAdded > 0 ? ' (tổng '.days_label($daysAdded).')' : ''),
                null,
                [
                    'leave_type' => $type->name,
                    'period' => $marker,
                    'employees' => $accrued,
                    'days' => $daysAdded,
                ]
            );
        }

        return $accrued;
    }

    /**
     * Cộng/trừ số ngày được hưởng của một nhân sự.
     *
     * @return array{balance: LeaveBalance, before: float, after: float}|null Trả về null nếu trừ vượt quá số ngày hiện có.
     */
    public function adjust(User $user, LeaveType $type, int $year, float $days): ?array
    {
        return DB::transaction(function () use ($user, $type, $year, $days) {
            $balance = $this->firstOrCreateBalance($user, $type, $year);

            $balance = LeaveBalance::whereKey($balance->id)->lockForUpdate()->first();
            $before = (float) $balance->entitled_days;
            $after = round($before + $days, 1);

            if ($after < 0) {
                return null;
            }

            $balance->entitled_days = $after;
            $balance->save();

            return ['balance' => $balance, 'before' => $before, 'after' => $after];
        });
    }
}
