<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\CsvFile;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CalendarController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        try {
            $month = $request->filled('month')
                ? Carbon::createFromFormat('Y-m', $request->input('month'))->startOfMonth()
                : now()->startOfMonth();
        } catch (\Throwable $e) {
            $month = now()->startOfMonth();
        }

        $gridStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $seesAll = $user->hasPermission('leave.view.all');
        $scopeIds = $seesAll ? [] : [$user->id];

        $leaves = LeaveRequest::with(['user.department', 'leaveType'])
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $gridEnd)
            ->whereDate('end_date', '>=', $gridStart)
            ->when(! $seesAll, fn ($q) => $q->whereIn('user_id', $scopeIds))
            ->when($seesAll, fn ($q) => $q->whereHas('user', fn ($u) => $u->excludingAdminAndHr()))
            ->get();

        $pendingOwn = LeaveRequest::with(['user', 'leaveType'])
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->whereDate('start_date', '<=', $gridEnd)
            ->whereDate('end_date', '>=', $gridStart)
            ->get();

        $overtimes = OvertimeRequest::with('user')
            ->where('status', 'approved')
            ->whereBetween('ot_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->when(! $seesAll, fn ($q) => $q->whereIn('user_id', $scopeIds))
            ->when($seesAll, fn ($q) => $q->whereHas('user', fn ($u) => $u->excludingAdminAndHr()))
            ->get();

        $holidays = Holiday::whereBetween('holiday_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->get()
            ->keyBy(fn (Holiday $holiday) => $holiday->holiday_date->toDateString());

        $days = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $days[$cursor->toDateString()] = [
                'date' => $cursor->copy(),
                'in_month' => $cursor->month === $month->month,
                'is_today' => $cursor->isToday(),
                'is_weekend' => $cursor->isSunday(),
                'is_saturday' => $cursor->isSaturday(),
                'holiday' => $holidays->get($cursor->toDateString()),
                'leaves' => [],
                'ots' => [],
            ];
            $cursor->addDay();
        }

        foreach ($leaves->concat($pendingOwn) as $leave) {
            $category = $leave->leaveType?->category ?: 'leave';
            $title = $leave->leaveType?->name ?? 'Nghỉ phép';

            if ($category === 'late_early' && $leave->start_time && $leave->end_time) {
                $title .= ' '.substr($leave->start_time, 0, 5).'–'.substr($leave->end_time, 0, 5);
            } elseif ($category === 'business_trip' && $leave->destination) {
                $title .= ': '.$leave->destination;
            }

            $event = [
                'type' => 'leave',
                'status' => $leave->status,
                'name' => $leave->user->name,
                'initials' => initials($leave->user->name),
                'color' => $leave->leaveType?->color ?? '#2f6bff',
                'title' => $title,
                'meta' => $leave->code,
                'url' => route('leave.show', $leave),
            ];

            $day = $leave->start_date->copy();

            while ($day->lte($leave->end_date)) {
                $key = $day->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['leaves'][] = $event;
                }
                $day->addDay();
            }
        }

        foreach ($overtimes as $overtime) {
            $key = $overtime->ot_date->toDateString();
            if (! isset($days[$key])) {
                continue;
            }
            $days[$key]['ots'][] = [
                'type' => 'overtime',
                'status' => $overtime->status,
                'name' => $overtime->user->name,
                'initials' => initials($overtime->user->name),
                'color' => '#f7941d',
                'title' => substr($overtime->start_time, 0, 5).'–'.substr($overtime->end_time, 0, 5),
                'meta' => $overtime->code,
                'url' => route('overtime.show', $overtime),
            ];
        }

        $weeks = array_chunk($days, 7, true);

        $monthLabel = 'Tháng '.$month->month.' / '.$month->year;
        $prevMonth = $month->copy()->subMonth()->format('Y-m');
        $nextMonth = $month->copy()->addMonth()->format('Y-m');

        $approvedLeaveCount = $leaves->count();
        $otCount = $overtimes->count();

        return view('calendar.index', compact(
            'user', 'month', 'monthLabel', 'prevMonth', 'nextMonth', 'weeks',
            'approvedLeaveCount', 'otCount', 'seesAll'
        ));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();

        try {
            $month = $request->filled('month')
                ? Carbon::createFromFormat('Y-m', $request->input('month'))->startOfMonth()
                : now()->startOfMonth();
        } catch (\Throwable $e) {
            $month = now()->startOfMonth();
        }

        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $seesAll = $user->hasPermission('leave.view.all');

        $leaves = LeaveRequest::with('leaveType')
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->when(! $seesAll, fn ($q) => $q->where('user_id', $user->id))
            ->when($seesAll, fn ($q) => $q->whereHas('user', fn ($u) => $u->excludingAdminAndHr()))
            ->get();

        $marks = [];
        $legend = [];
        $holidays = Holiday::whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('holiday_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        foreach ($leaves as $leave) {
            $code = $leave->leaveType?->code ?: 'NP';
            $legend[$code] = $leave->leaveType?->name ?? 'Nghỉ phép';

            $day = $leave->start_date->copy()->max($start);
            $last = $leave->end_date->copy()->min($end);

            while ($day->lte($last)) {
                $days = $this->leaveDayAmount($day, $leave, $holidays);

                if ($days > 0) {
                    $marks[$leave->user_id][$day->day][] = ['code' => $code, 'days' => $days];
                }

                $day->addDay();
            }
        }

        $staff = User::with('department')
            ->where('status', 'active')
            ->when(! $seesAll, fn ($q) => $q->where('id', $user->id))
            ->when($seesAll, fn ($q) => $q->excludingAdminAndHr())
            ->get()
            ->sortBy(fn (User $employee) => mb_strtolower(($employee->department?->name ?? '~').'|'.$employee->name))
            ->values();

        $days = range(1, $end->day);

        $headers = array_merge(
            ['STT', 'MNV', 'Họ và tên', 'Bộ phận'],
            array_map('strval', $days),
            ['Tổng ngày', 'Chi tiết mã']
        );

        $rows = [];

        foreach ($staff as $index => $employee) {
            $row = [
                $index + 1,
                (string) $employee->employee_code,
                $employee->name,
                $employee->department?->name ?? '',
            ];

            $totalDays = 0.0;
            $byCode = [];

            foreach ($days as $day) {
                $entries = $marks[$employee->id][$day] ?? [];

                foreach ($entries as $entry) {
                    $totalDays += $entry['days'];
                    $byCode[$entry['code']] = ($byCode[$entry['code']] ?? 0) + $entry['days'];
                }

                $row[] = implode(' / ', array_map(
                    fn (array $entry) => $this->formatDays($entry['days']).' ('.$entry['code'].')',
                    $entries
                ));
            }

            ksort($byCode);

            $row[] = $totalDays > 0 ? $this->formatDays($totalDays) : '';
            $row[] = implode(' / ', array_map(
                fn (string $code, float $days) => $this->formatDays($days).' ('.$code.')',
                array_keys($byCode),
                $byCode
            ));

            $rows[] = $row;
        }

        if ($legend !== []) {
            ksort($legend);
            $rows[] = [];
            $rows[] = ['Ký hiệu loại phép'];

            foreach ($legend as $code => $name) {
                $rows[] = [$code, $name];
            }
        }

        return CsvFile::download('lich-nghi-'.$month->format('Y-m').'.csv', $headers, $rows);
    }

    /**
     * Số ngày nghỉ thực tế của đơn trong một ngày: T2–T6 = 1, T7 = 0,5, CN/ngày lễ = 0;
     * nghỉ nửa ngày (sáng/chiều) = 0,5, riêng chiều Thứ 7 không trừ ngày phép.
     */
    protected function leaveDayAmount(Carbon $day, LeaveRequest $leave, array $holidays): float
    {
        if ($day->isSunday() || in_array($day->toDateString(), $holidays, true)) {
            return 0.0;
        }

        $halfDay = in_array($leave->day_type, ['morning', 'afternoon'], true);

        if ($day->isSaturday()) {
            return $halfDay && $leave->day_type === 'afternoon' ? 0.0 : 0.5;
        }

        return $halfDay ? 0.5 : 1.0;
    }

    protected function formatDays(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }
}
