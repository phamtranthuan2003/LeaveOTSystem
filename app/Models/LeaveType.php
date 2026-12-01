<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    public const CATEGORY_LEAVE = 'leave';
    public const CATEGORY_LATE_EARLY = 'late_early';
    public const CATEGORY_BUSINESS_TRIP = 'business_trip';
    public const CATEGORY_FORGOT_ATTENDANCE = 'forgot_attendance';

    /** Thực tập sinh chỉ được chọn: nghỉ không lương, đi muộn / về sớm, đi công tác. */
    public const INTERN_ALLOWED_CODES = ['UL', 'LATE', 'TRIP'];

    public const CATEGORIES = [
        self::CATEGORY_LEAVE,
        self::CATEGORY_LATE_EARLY,
        self::CATEGORY_BUSINESS_TRIP,
        self::CATEGORY_FORGOT_ATTENDANCE,
    ];

    protected $fillable = [
        'code', 'name', 'category', 'color', 'default_days', 'deduct_balance',
        'requires_attachment', 'is_paid', 'description', 'active',
    ];

    protected $casts = [
        'deduct_balance' => 'boolean',
        'requires_attachment' => 'boolean',
        'is_paid' => 'boolean',
        'active' => 'boolean',
        'default_days' => 'float',
    ];

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public static function annual(): ?self
    {
        return static::query()->where('code', 'AL')->first()
            ?? static::query()->where('code', 'CL')->first()
            ?? static::query()->where('name', 'like', '%phép năm%')->first();
    }

    public function scopeAvailableFor(Builder $query, User $user): Builder
    {
        if ($user->isIntern()) {
            return $query->whereIn('code', self::INTERN_ALLOWED_CODES);
        }

        if ($user->isProbation() && ($annual = static::annual())) {
            $query->where('id', '!=', $annual->id);
        }

        return $query;
    }

    public function isAnnual(): bool
    {
        return static::annual()?->id === $this->id;
    }

    public function categoryLabel(): string
    {
        return match ($this->category ?: self::CATEGORY_LEAVE) {
            self::CATEGORY_LATE_EARLY => 'Đi muộn / về sớm',
            self::CATEGORY_BUSINESS_TRIP => 'Đi công tác',
            self::CATEGORY_FORGOT_ATTENDANCE => 'Quên chấm công',
            default => 'Nghỉ phép',
        };
    }

    public function requestLabel(): string
    {
        return match ($this->category ?: self::CATEGORY_LEAVE) {
            self::CATEGORY_LATE_EARLY => 'đơn đi muộn / về sớm',
            self::CATEGORY_BUSINESS_TRIP => 'đơn đi công tác',
            self::CATEGORY_FORGOT_ATTENDANCE => 'đơn quên chấm công',
            default => 'đơn nghỉ phép',
        };
    }

    public function isLeaveCategory(): bool
    {
        return ($this->category ?: self::CATEGORY_LEAVE) === self::CATEGORY_LEAVE;
    }
}
