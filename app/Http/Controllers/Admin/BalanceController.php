<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Department;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BalanceService;
use App\Support\CsvFile;
use App\Support\ExcelFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BalanceController extends Controller
{
    public function index(Request $request): View
    {
        $currentYear = LeaveBalance::cycleYear();
        $year = (int) $request->input('year', $currentYear);
        if ($year < $currentYear - 3 || $year > $currentYear + 1) {
            $year = $currentYear;
        }

        $leaveTypes = LeaveType::where('deduct_balance', true)->orderBy('id')->get();
        $annual = $leaveTypes->firstWhere('id', LeaveType::annual()?->id) ?? $leaveTypes->first();
        $leaveTypeId = (int) $request->input('leave_type_id', $annual?->id);
        $selectedType = $leaveTypes->firstWhere('id', $leaveTypeId) ?? $annual;

        $sort = in_array($request->input('sort'), ['name', 'name_desc', 'remaining_asc', 'used_desc'], true)
            ? (string) $request->input('sort')
            : 'name';
        $fundStatus = in_array($request->input('fund_status'), ['out', 'low', 'ok', 'uninit'], true)
            ? (string) $request->input('fund_status')
            : 'all';

        $userQuery = User::query()
            ->where('status', 'active')
            ->excludingAdminAndHr()
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $keyword = trim((string) $request->input('q'));
                $q->where(fn ($w) => $w->where('name', 'like', "%{$keyword}%")
                    ->orWhere('employee_code', 'like', "%{$keyword}%"));
            });

        $defaultEntitled = (float) ($selectedType?->default_days ?? 0);
        $entitledExpr = null;
        $remainingExpr = null;

        if ($selectedType) {
            $userQuery->leftJoin('leave_balances as lb', function ($join) use ($year, $selectedType) {
                $join->on('lb.user_id', '=', 'users.id')
                    ->where('lb.year', '=', $year)
                    ->where('lb.leave_type_id', '=', $selectedType->id);
            })->select('users.*');

            $entitledExpr = 'COALESCE(lb.entitled_days, '.$defaultEntitled.') + COALESCE(lb.carried_over, 0)';
            $remainingExpr = '('.$entitledExpr.' - COALESCE(lb.used_days, 0))';
        }

        match ($sort) {
            'name_desc' => $userQuery->orderByDesc('users.name'),
            'remaining_asc' => $remainingExpr
                ? $userQuery->orderByRaw($remainingExpr.' asc')->orderBy('users.name')
                : $userQuery->orderBy('users.name'),
            'used_desc' => $remainingExpr
                ? $userQuery->orderByRaw('COALESCE(lb.used_days, 0) desc')->orderBy('users.name')
                : $userQuery->orderBy('users.name'),
            default => $userQuery->orderBy('users.name'),
        };

        $allIds = (clone $userQuery)->pluck('users.id');

        $allBalances = $selectedType
            ? LeaveBalance::where('year', $year)
                ->where('leave_type_id', $selectedType->id)
                ->whereIn('user_id', $allIds)
                ->get()
                ->keyBy('user_id')
            : collect();

        $riskCount = 0;
        $uninitializedCount = 0;

        foreach ($allIds as $userId) {
            $balance = $allBalances->get($userId);
            $entitled = $balance ? $balance->totalEntitled() : $defaultEntitled;
            $remaining = $balance ? $balance->remaining() : $entitled;

            if (! $balance) {
                $uninitializedCount++;
            }

            if ($entitled > 0 && $remaining <= 2) {
                $riskCount++;
            }
        }

        $summary = [
            'base' => (float) $allBalances->sum('entitled_days'),
            'seniority' => (float) $allBalances->sum('carried_over'),
            'used' => (float) $allBalances->sum('used_days'),
            'remaining' => (float) $allBalances->sum(fn ($b) => $b->remaining()),
            'utilization' => 0,
            'risk' => $riskCount,
            'uninitialized' => $uninitializedCount,
        ];

        $totalQuota = $summary['base'] + $summary['seniority'];
        $summary['utilization'] = $totalQuota > 0
            ? (int) round($summary['used'] / $totalQuota * 100)
            : 0;

        $listQuery = clone $userQuery;

        if ($selectedType && $fundStatus !== 'all') {
            match ($fundStatus) {
                'out' => $listQuery->whereRaw($remainingExpr.' <= 0')->whereRaw($entitledExpr.' > 0'),
                'low' => $listQuery
                    ->whereRaw($remainingExpr.' > 0')
                    ->whereRaw($remainingExpr.' <= 2')
                    ->whereRaw($entitledExpr.' > 0'),
                'ok' => $listQuery->whereRaw($remainingExpr.' > 2'),
                'uninit' => $listQuery->whereNull('lb.id'),
            };
        }

        $users = $listQuery->with(['department', 'role'])->paginate(15)->withQueryString();

        $pageBalances = $selectedType
            ? LeaveBalance::where('year', $year)
                ->where('leave_type_id', $selectedType->id)
                ->whereIn('user_id', $users->pluck('id'))
                ->get()
                ->keyBy('user_id')
            : collect();

        $pageTypeBalances = LeaveBalance::where('year', $year)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $departments = Department::orderBy('name')->get();
        $years = range($currentYear + 1, $currentYear - 3);

        return view('admin.balances.index', compact(
            'year', 'years', 'leaveTypes', 'selectedType', 'users', 'pageBalances',
            'pageTypeBalances', 'summary', 'departments', 'sort', 'fundStatus', 'defaultEntitled'
        ));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'entitled_days' => ['required', 'numeric', 'min:0', 'max:60'],
            'carried_over' => ['required', 'numeric', 'min:0', 'max:60'],
            'used_days' => ['required', 'numeric', 'min:0', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'entitled_days.required' => 'Vui lòng nhập số ngày được hưởng.',
        ]);

        $before = LeaveBalance::where([
            'user_id' => $user->id,
            'year' => $data['year'],
            'leave_type_id' => $data['leave_type_id'],
        ])->first();

        $balance = LeaveBalance::updateOrCreate(
            [
                'user_id' => $user->id,
                'year' => $data['year'],
                'leave_type_id' => $data['leave_type_id'],
            ],
            [
                'entitled_days' => $data['entitled_days'],
                'carried_over' => $data['carried_over'],
                'used_days' => $data['used_days'],
                'note' => $data['note'] ?? null,
            ]
        );

        $typeName = LeaveType::find($data['leave_type_id'])?->name ?? 'loại phép';
        $changes = [];

        if ($before) {
            foreach (['entitled_days' => 'Được hưởng', 'carried_over' => 'Thâm niên', 'used_days' => 'Đã dùng'] as $column => $label) {
                if ((float) $before->{$column} !== (float) $balance->{$column}) {
                    $changes[] = $label.' '.days_label($before->{$column}).' → '.days_label($balance->{$column});
                }
            }
        }

        AuditLogger::log(
            'balance.update',
            'balances',
            'Cập nhật quỹ '.$typeName.' của '.$user->name.' năm '.$data['year'].($changes ? ': '.implode(', ', $changes) : ''),
            $balance,
            [
                'employee' => $user->name,
                'user_id' => $user->id,
                'leave_type' => $typeName,
                'entitled_days' => $balance->entitled_days,
                'used_days' => $balance->used_days,
                'carried_over' => $balance->carried_over,
            ]
        );

        return back()->with('success', "Đã cập nhật quỹ phép cho {$user->name}.");
    }

    public function adjust(Request $request, User $user, BalanceService $service): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'days' => ['required', 'numeric', 'min:-60', 'max:60'],
            'note' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'days.required' => 'Vui lòng nhập số ngày cần cộng hoặc trừ.',
            'days.min' => 'Mỗi lần chỉ được trừ tối đa 60 ngày.',
            'days.max' => 'Mỗi lần chỉ được cộng tối đa 60 ngày.',
            'note.required' => 'Vui lòng nhập lý do điều chỉnh.',
            'note.min' => 'Lý do điều chỉnh cần tối thiểu 3 ký tự.',
        ]);

        $days = round((float) $data['days'], 1);

        if ($days === 0.0) {
            return back()->with('error', 'Số ngày điều chỉnh phải khác 0.');
        }

        $leaveType = LeaveType::where('deduct_balance', true)->findOrFail($data['leave_type_id']);

        $result = $service->adjust($user, $leaveType, (int) $data['year'], $days);

        if ($result === null) {
            return back()->with('error', "Không thể trừ {$this->daysText(abs($days))}: quỹ {$leaveType->name} của {$user->name} không đủ ngày.");
        }

        $balance = $result['balance'];
        $verb = $days > 0 ? 'cộng' : 'trừ';
        $amount = $this->daysText(abs($days));

        AuditLogger::log('balance.adjust', 'balances', "{$verb} {$amount} {$leaveType->name} cho {$user->name} năm {$data['year']}", $balance, [
            'before' => $result['before'],
            'after' => $result['after'],
            'reason' => $data['note'],
        ]);

        AppNotification::create([
            'user_id' => $user->id,
            'title' => 'Quỹ phép đã được cập nhật',
            'body' => "{$request->user()->name} đã {$verb} {$amount} {$leaveType->name} năm {$data['year']}. Quỹ còn lại: {$this->daysText($balance->remaining())}.",
            'link' => route('balances.index'),
            'type' => $days > 0 ? 'success' : 'info',
        ]);

        return back()->with('success', "Đã {$verb} {$amount} {$leaveType->name} cho {$user->name}.");
    }

    public function importTemplate(Request $request): StreamedResponse
    {
        $year = $this->resolveYear($request);

        $rows = User::query()
            ->where('status', 'active')
            ->excludingAdminAndHr()
            ->with('department')
            ->orderBy('name')
            ->get()
            ->map(fn (User $employee) => [
                $employee->employee_code ?: $employee->email,
                $employee->name,
                $employee->department?->name ?? '—',
                '',
                '',
            ]);

        return ExcelFile::template(
            'mau-import-quy-phep-'.$year.'.xlsx',
            ['Mã nhân viên', 'Họ tên', 'Phòng ban', 'Được hưởng', 'Thâm niên'],
            $rows,
            'Quỹ phép'
        );
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $year = $this->resolveYear($request);
        [, $selectedType] = $this->resolveSelection($request);
        $users = $this->activeUsersQuery($request)->get();

        $balances = $selectedType
            ? LeaveBalance::where('year', $year)
                ->where('leave_type_id', $selectedType->id)
                ->whereIn('user_id', $users->pluck('id'))
                ->get()
                ->keyBy('user_id')
            : collect();

        $defaultEntitled = $selectedType
            ? ($selectedType->isAnnual() ? 0.0 : (float) $selectedType->default_days)
            : 0.0;

        $rows = $users->map(function (User $employee) use ($balances, $defaultEntitled) {
            $balance = $balances->get($employee->id);

            return [
                $employee->employee_code ?: $employee->email,
                $employee->name,
                $employee->department?->name ?? '—',
                round((float) ($balance?->entitled_days ?? $defaultEntitled), 1),
                round((float) ($balance?->carried_over ?? 0), 1),
            ];
        });

        return ExcelFile::export(
            'quy-phep-'.$year.'-'.Str::slug($selectedType?->name ?? 'tat-ca').'.xlsx',
            'QUỸ PHÉP NĂM '.$year,
            ['Mã nhân viên', 'Họ tên', 'Phòng ban', 'Được hưởng', 'Thâm niên'],
            $rows,
            'Quỹ phép'
        );
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ], [
            'file.required' => 'Vui lòng chọn tệp Excel quỹ phép.',
            'file.mimes' => 'Tệp phải ở định dạng Excel (.xlsx, .xls) hoặc CSV.',
            'file.max' => 'Tệp tối đa 10MB.',
        ]);

        try {
            $rows = ExcelFile::read($request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Không đọc được tệp. Vui lòng dùng tệp Excel (.xlsx) hoặc CSV UTF-8 và thử lại.');
        }

        $headerIndex = null;

        foreach ($rows as $index => $row) {
            if (! CsvFile::isEmptyRow($row)) {
                $headerIndex = $index;
                break;
            }
        }

        if ($headerIndex === null) {
            return back()->with('error', 'Tệp không có dữ liệu.');
        }

        $leaveType = LeaveType::annual();

        if (! $leaveType || ! $leaveType->deduct_balance) {
            return back()->with('error', 'Chưa cấu hình loại phép năm đang theo dõi quỹ phép.');
        }

        $columns = CsvFile::columns($rows[$headerIndex], [
            'employee' => ['ma nhan vien', 'ma nv', 'ma so nhan vien', 'email', 'employee code', 'employee'],
            'entitled' => ['duoc huong', 'ngay duoc huong', 'entitled'],
            'seniority' => ['tham nien', 'ngay tham nien', 'chuyen nam', 'seniority'],
        ]);

        if (array_diff(['employee', 'entitled'], array_keys($columns))) {
            return back()->with('error', 'Tệp thiếu cột bắt buộc: Mã nhân viên, Được hưởng. Hãy tải file mẫu để lấy đúng cấu trúc.');
        }

        $defaultYear = $this->resolveYear($request);
        $has = fn (string $field): bool => array_key_exists($field, $columns);
        $cell = fn (array $row, string $field) => $has($field) ? ($row[$columns[$field]] ?? null) : null;

        $userLookup = [];

        foreach (User::query()->excludingAdminAndHr()->get(['id', 'employee_code', 'email']) as $employee) {
            foreach (array_filter([$employee->employee_code, $employee->email]) as $handle) {
                $key = CsvFile::normalize($handle);

                if ($key !== '') {
                    $userLookup[$key] = $employee;
                }
            }
        }

        $errors = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            if (CsvFile::isEmptyRow($row)) {
                continue;
            }

            $line = $index + 1;
            $employeeKey = CsvFile::normalize((string) ($cell($row, 'employee') ?? ''));

            if ($employeeKey === '' || ! isset($userLookup[$employeeKey])) {
                $errors[] = "Dòng {$line}: không tìm thấy nhân sự \"".($cell($row, 'employee') ?? '').'".';
                continue;
            }

            $entitledText = trim((string) ($cell($row, 'entitled') ?? ''));

            // File mẫu liệt kê sẵn mọi nhân sự; dòng chưa điền số ngày được hưởng thì bỏ qua.
            if ($entitledText === '') {
                $skipped++;
                continue;
            }

            $entitled = CsvFile::number($entitledText);
            $year = $defaultYear;

            if ($entitled === null || $entitled < 0 || $entitled > 60) {
                $errors[] = "Dòng {$line}: số ngày được hưởng không hợp lệ (0–60).";
                continue;
            }

            $balance = LeaveBalance::firstOrNew([
                'user_id' => $userLookup[$employeeKey]->id,
                'year' => $year,
                'leave_type_id' => $leaveType->id,
            ]);

            $seniorityText = trim((string) ($cell($row, 'seniority') ?? ''));
            $seniority = $seniorityText === '' ? (float) ($balance->carried_over ?? 0) : CsvFile::number($seniorityText);

            if ($seniority === null || $seniority < 0 || $seniority > 60) {
                $errors[] = "Dòng {$line}: số ngày thâm niên không hợp lệ (0–60).";
                continue;
            }

            $wasNew = ! $balance->exists;

            $balance->fill([
                'entitled_days' => round($entitled, 1),
                'carried_over' => round($seniority, 1),
            ])->save();

            $wasNew ? $created++ : $updated++;
        }

        AuditLogger::log('balance.import', 'balances', "Import quỹ phép CSV: {$created} tạo mới, {$updated} cập nhật, {$skipped} bỏ qua", null, [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => count($errors),
        ]);

        $message = "Import quỹ phép: {$created} dòng tạo mới, {$updated} dòng cập nhật.";

        if ($skipped > 0) {
            $message .= " Bỏ qua {$skipped} dòng chưa điền Được hưởng.";
        }

        $redirect = back()->with($errors ? 'error' : 'success', $message);

        return $errors ? $redirect->with('import_errors', $errors) : $redirect;
    }

    protected function resolveYear(Request $request): int
    {
        $currentYear = LeaveBalance::cycleYear();
        $year = (int) $request->input('year', $currentYear);

        return ($year < $currentYear - 3 || $year > $currentYear + 1) ? $currentYear : $year;
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, LeaveType>, 1: LeaveType|null}
     */
    protected function resolveSelection(Request $request): array
    {
        $leaveTypes = LeaveType::where('deduct_balance', true)->orderBy('id')->get();
        $annual = $leaveTypes->firstWhere('id', LeaveType::annual()?->id) ?? $leaveTypes->first();
        $leaveTypeId = (int) $request->input('leave_type_id', $annual?->id);

        return [$leaveTypes, $leaveTypes->firstWhere('id', $leaveTypeId) ?? $annual];
    }

    protected function activeUsersQuery(Request $request)
    {
        return User::query()
            ->where('status', 'active')
            ->excludingAdminAndHr()
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $keyword = trim((string) $request->input('q'));
                $q->where(fn ($w) => $w->where('name', 'like', "%{$keyword}%")
                    ->orWhere('employee_code', 'like', "%{$keyword}%"));
            })
            ->with('department')
            ->orderBy('name');
    }

    protected function daysText(float $days): string
    {
        return rtrim(rtrim(number_format($days, 1, ',', '.'), '0'), ',').' ngày';
    }
}
