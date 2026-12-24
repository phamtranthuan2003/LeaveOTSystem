<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\AttachmentStorage;
use App\Services\AuditLogger;
use App\Services\LeaveCalculator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OvertimeRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $scope = $request->input('scope', 'mine');

        if ($scope === 'all' && ! $user->hasPermission('ot.view.all')) {
            $scope = 'mine';
        }

        $year = $request->input('year', (string) now()->year);

        $base = OvertimeRequest::query();
        $base->when($scope === 'mine', fn ($q) => $q->where('user_id', $user->id));
        $base->when($scope === 'all', fn ($q) => $q->whereHas('user', fn ($uq) => $uq->excludingAdminAndHr()));
        $base->when($year !== 'all', fn ($q) => $q->whereYear('ot_date', (int) $year));

        $stats = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $totalHours = (float) (clone $base)->where('status', 'approved')->sum('hours');

        $query = (clone $base)
            ->with(['user.department', 'approvals.approver'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('ot_type'), fn ($q) => $q->where('ot_type', $request->input('ot_type')))
            ->when($request->filled('month'), fn ($q) => $q->whereMonth('ot_date', $request->integer('month')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $q->where(function ($w) use ($request) {
                    $keyword = trim((string) $request->input('q'));
                    $w->where('code', 'like', "%{$keyword}%")
                        ->orWhere('project', 'like', "%{$keyword}%")
                        ->orWhere('reason', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$keyword}%")
                            ->orWhere('employee_code', 'like', "%{$keyword}%"));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $departments = Department::orderBy('name')->get();

        return view('overtime.index', compact('user', 'scope', 'year', 'stats', 'totalHours', 'query', 'departments'));
    }

    public function create(Request $request, LeaveCalculator $calculator): View
    {
        $user = $request->user();
        $holidays = Holiday::whereDate('holiday_date', '>=', now()->startOfYear())
            ->whereDate('holiday_date', '<=', now()->addYear())
            ->orderBy('holiday_date')
            ->get();

        $rates = [
            'weekday' => (float) setting('ot_rate_weekday', 1.5),
            'weekend' => (float) setting('ot_rate_weekend', 2.0),
            'holiday' => (float) setting('ot_rate_holiday', 3.0),
        ];

        $initialType = $calculator->detectOtType(Carbon::parse($request->old('ot_date', now()->toDateString())));
        $initialRate = $rates[$initialType];

        $approvalChain = app(ApprovalService::class)->buildChain($user, 'overtime');

        return view('overtime.create', compact('user', 'holidays', 'rates', 'initialType', 'initialRate', 'approvalChain'));
    }

    public function store(Request $request, LeaveCalculator $calculator, ApprovalService $approvals): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'ot_date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'project' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'attachment' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'ot_date.after_or_equal' => 'Ngày đăng ký OT không được ở quá khứ.',
            'reason.min' => 'Vui lòng mô tả nội dung công việc tối thiểu 10 ký tự.',
            'attachment.required' => 'Vui lòng đính kèm hình ảnh minh chứng cho đơn OT.',
            'attachment.image' => 'Tệp đính kèm phải là hình ảnh (JPG, PNG hoặc WEBP).',
            'attachment.mimes' => 'Hình ảnh đính kèm phải có định dạng JPG, PNG hoặc WEBP.',
            'attachment.max' => 'Hình ảnh đính kèm tối đa 5MB.',
        ]);

        $otType = $calculator->detectOtType(Carbon::parse($data['ot_date']));

        $hours = $calculator->otHours($data['start_time'], $data['end_time']);

        if ($hours <= 0) {
            return back()->withInput()->withErrors(['end_time' => 'Giờ kết thúc phải khác giờ bắt đầu.']);
        }

        if ($hours > 16) {
            return back()->withInput()->withErrors(['end_time' => 'Một đơn OT không được vượt quá 16 giờ.']);
        }

        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');
        $endTime = Carbon::parse($data['end_time'])->format('H:i:s');

        $newStart = Carbon::parse($data['ot_date'].' '.$data['start_time']);
        $newEnd = Carbon::parse($data['ot_date'].' '.$data['end_time']);
        if ($newEnd->lte($newStart)) {
            $newEnd->addDay();
        }

        $overlap = OvertimeRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereBetween('ot_date', [
                $newStart->copy()->subDay()->toDateString(),
                $newEnd->copy()->addDay()->toDateString(),
            ])
            ->get(['ot_date', 'start_time', 'end_time'])
            ->contains(function (OvertimeRequest $existing) use ($newStart, $newEnd) {
                $start = Carbon::parse($existing->ot_date->toDateString().' '.$existing->start_time);
                $end = Carbon::parse($existing->ot_date->toDateString().' '.$existing->end_time);
                if ($end->lte($start)) {
                    $end->addDay();
                }

                return $start->lt($newEnd) && $end->gt($newStart);
            });

        if ($overlap) {
            return back()->withInput()->withErrors(['start_time' => 'Bạn đã có đơn OT trùng khung giờ này.']);
        }

        $code = OvertimeRequest::nextCode();
        $attachmentPath = app(AttachmentStorage::class)
            ->store($request->file('attachment'), 'overtime', $code, $user);

        $ot = DB::transaction(function () use ($data, $user, $hours, $startTime, $endTime, $otType, $calculator, $attachmentPath, $code) {
            return OvertimeRequest::create([
                'code' => $code,
                'user_id' => $user->id,
                'ot_date' => $data['ot_date'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'hours' => $hours,
                'ot_type' => $otType,
                'multiplier' => $calculator->otRate($otType),
                'project' => $data['project'] ?? null,
                'reason' => $data['reason'],
                'attachment' => $attachmentPath,
                'status' => 'pending',
            ]);
        });

        try {
            $steps = $approvals->submit($ot, 'overtime');
        } catch (\RuntimeException $e) {
            $ot->delete();
            @unlink(AttachmentStorage::path($attachmentPath));

            return back()->withInput()->withErrors(['approval' => $e->getMessage()]);
        }

        return redirect()->route('overtime.show', $ot)
            ->with('success', "Đã gửi đơn OT {$ot->code} qua {$steps} bước duyệt.");
    }

    public function show(Request $request, OvertimeRequest $overtime, ApprovalService $approvals): View
    {
        $user = $request->user();
        $this->authorizeView($user, $overtime);

        $overtime->load(['user.department', 'user.manager', 'approvals.approver.role', 'approvals.approver.department', 'approvals.actor']);

        $canOverrideApproval = $user->hasPermission('approval.override');
        $currentApproval = $overtime->approvals->firstWhere('status', 'pending');

        $canApprove = $overtime->status === 'pending'
            && $currentApproval
            && ($canOverrideApproval || $currentApproval->approver_id === $user->id)
            && $user->hasPermission('ot.approve');

        $canApproveAll = $currentApproval !== null && $approvals->canApproveAll($overtime, $user);

        $canCancel = $overtime->user_id === $user->id
            && $user->hasPermission('ot.create')
            && in_array($overtime->status, ['pending', 'approved'], true)
            && ($overtime->status === 'pending' || $overtime->ot_date->gte(today()));

        return view('overtime.show', compact('overtime', 'currentApproval', 'canApprove', 'canApproveAll', 'canCancel'));
    }

    public function cancel(Request $request, OvertimeRequest $overtime, ApprovalService $approvals): RedirectResponse
    {
        $result = $approvals->cancel($overtime, $request->user());

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function destroy(Request $request, OvertimeRequest $overtime): RedirectResponse
    {
        $code = $overtime->code;
        $owner = $overtime->user?->name;
        $attachment = $overtime->attachment;

        DB::transaction(function () use ($overtime) {
            $overtime->approvals()->delete();
            $overtime->delete();
        });

        if ($attachment && file_exists(AttachmentStorage::path($attachment))) {
            @unlink(AttachmentStorage::path($attachment));
        }

        AuditLogger::log('overtime.delete', 'overtime', "Xoá đơn OT {$code} của {$owner}");

        $scope = $request->input('scope') === 'mine' ? 'mine' : 'all';

        return redirect()->route('overtime.index', ['scope' => $scope])
            ->with('success', "Đã xoá đơn OT {$code}.");
    }

    protected function authorizeView(User $user, OvertimeRequest $overtime): void
    {
        if ($user->id === $overtime->user_id
            || $user->hasPermission('ot.view.all')
            || ($user->hasPermission('approval.override') && $user->hasPermission('ot.approve'))) {
            return;
        }

        if ($overtime->status === 'pending' && $overtime->approvals()
            ->where('approver_id', $user->id)
            ->where('status', 'pending')
            ->where('step', $overtime->current_step)
            ->exists()) {
            return;
        }

        if ($overtime->status !== 'pending'
            && $overtime->approvals()->where('approver_id', $user->id)->exists()) {
            return;
        }

        if ($overtime->status !== 'pending'
            && $user->isRole('hr')
            && $overtime->approvals()->where('approver_role', 'hr')->exists()) {
            return;
        }

        if ($overtime->status !== 'pending'
            && $user->hasPermission('ot.approve')
            && in_array($overtime->user_id, $user->teamIds(), true)) {
            return;
        }

        abort(403, 'Bạn không có quyền xem đơn OT này.');
    }
}
