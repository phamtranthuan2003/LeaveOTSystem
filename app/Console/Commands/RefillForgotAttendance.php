<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class RefillForgotAttendance extends Command
{
    protected $signature = 'leave:refill-forgot-attendance';

    protected $description = 'Đầu mỗi tháng kiểm tra lượt quên chấm công: giữ 1 nếu đang 1, cộng 1 nếu đang 0 (không bao giờ vượt quá 1)';

    public function handle(): int
    {
        $monthStart = now()->startOfMonth();

        // Chốt > 1 về 1 (bất kể thời điểm) để bảo đảm không bao giờ vượt quá 1 lượt.
        $clamped = User::query()
            ->where('forgot_attendance_credits', '>', 1)
            ->update(['forgot_attendance_credits' => 1]);

        // Mỗi đầu tháng: người có 1 giữ nguyên, người có 0 được cộng thêm 1 (về đúng 1).
        $refilled = User::query()
            ->where(function ($query) use ($monthStart) {
                $query->whereNull('forgot_attendance_refilled_at')
                    ->orWhere('forgot_attendance_refilled_at', '<', $monthStart);
            })
            ->update([
                'forgot_attendance_credits' => 1,
                'forgot_attendance_refilled_at' => now(),
            ]);

        $this->info("Đã kiểm tra lượt quên chấm công cho {$refilled} nhân sự (kỳ {$monthStart->format('Y-m')}), hiệu chỉnh {$clamped} trường hợp vượt 1 lượt.");

        return self::SUCCESS;
    }
}
