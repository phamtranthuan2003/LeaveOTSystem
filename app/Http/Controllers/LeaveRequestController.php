<?php

namespace App\Http\Controllers;

use App\Mail\HandoverAssignedMail;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\AttachmentStorage;
use App\Services\AuditLogger;
use App\Services\LeaveCalculator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LeaveRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $scope = $request->input('scope', 'mine');
        $canViewAll = $user->hasPermission('leave.view.all')
            || ($user->hasPermission('approval.override') && $user->hasPermission('leave.approve'));

        if ($scope === 'all' && ! $canViewAll) {
            $scope = 'mine';
        }

        $year = $request->input('year', (string) now()->year);

        $base = LeaveRequest::query();
        $base->when($scope === 'mine', fn ($q) => $q->where('user_id', $user->id));
        $base->when($scope === 'all', fn ($q) => $q->whereHas('user', fn ($uq) => $uq->excludingAdminAndHr()));
        $base->when($year !== 'all', fn ($q) => $q->whereYear('start_date', (int) $year));

        $stats = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $query = (clone $base)
            ->with(['user.department', 'leaveType', 'approvals.approver'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('leave_type_id'), fn ($q) => $q->where('leave_type_id', $request->integer('leave_type_id')))
            ->when($request->filled('month'), fn ($q) => $q->whereMonth('start_date', $request->integer('month')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $q->where(function ($w) use ($request) {
                    $keyword = trim((string) $request->input('q'));
                    $w->where('code', 'like', "%{$keyword}%")
                        ->orWhere('reason', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$keyword}%")
                            ->orWhere('employee_code', 'like', "%{$keyword}%"));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $leaveTypes = LeaveType::orderBy('name')->get();
        $departments = Department::orderBy('name')->get();

        return view('leave.index', compact('user', 'scope', 'year', 'stats', 'query', 'leaveTypes', 'departments', 'canViewAll'));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $year = now()->year;

        $leaveTypes = LeaveType::where('active', true)->availableFor($user)->orderBy('id')->get();
        $balances = $leaveTypes->mapWithKeys(fn (LeaveType $type) => [
            $type->id => $user->leaveBalance($type->id, LeaveBalance::yearFor($type, now())),
        ]);

        $handovers = $user->department_id
            ? User::active()
                ->excludingAdminAndHr()
                ->where('id', '!=', $user->id)
                ->where('department_id', $user->department_id)
                ->orderBy('name')
                ->get()
            : collect();

        $holidays = Holiday::whereYear('holiday_date', $year)->orderBy('holiday_date')->get();
        $approvalChain = app(ApprovalService::class)->buildChain($user, 'leave');

        $countMonth = now();
        $monthlyUsage = $this->monthlyUsage($user, $leaveTypes, $countMonth);

        return view('leave.create', compact('user', 'leaveTypes', 'balances', 'handovers', 'holidays', 'year', 'approvalChain', 'monthlyUsage', 'countMonth'));
    }

    public function edit(Request $request, LeaveRequest $leave): View
    {
        $this->authorizeEditScope($request->user(), $leave);
        abort_unless($this->isLeaveEditable($leave), 403, 'Chỉ có thể chỉnh sửa đơn đang chờ duyệt và chưa được duyệt bước nào.');

        $user = $leave->user;
        $year = (int) $leave->start_date->year;

        $leaveTypes = LeaveType::query()
            ->where(fn ($q) => $q->where('active', true)->orWhere('id', $leave->leave_type_id))
            ->availableFor($user)
            ->orderBy('id')
            ->get();

        $balances = $leaveTypes->mapWithKeys(fn (LeaveType $type) => [
            $type->id => $user->leaveBalance($type->id, LeaveBalance::yearFor($type, $leave->start_date)),
        ]);

        $handovers = $user->department_id
            ? User::active()
                ->excludingAdminAndHr()
                ->where('id', '!=', $user->id)
                ->where('department_id', $user->department_id)
                ->orderBy('name')
                ->get()
            : collect();

        $holidays = Holiday::whereYear('holiday_date', $year)->orderBy('holiday_date')->get();
        $approvalChain = app(ApprovalService::class)->buildChain($user, 'leave');

        $countMonth = $leave->start_date->copy();
        $monthlyUsage = $this->monthlyUsage($user, $leaveTypes, $countMonth, $leave);

        return view('leave.create', compact('user', 'leaveTypes', 'balances', 'handovers', 'holidays', 'year', 'approvalChain', 'leave', 'monthlyUsage', 'countMonth'));
    }

    public function update(Request $request, LeaveRequest $leave, LeaveCalculator $calculator, ApprovalService $approvals): RedirectResponse
    {
        $this->authorizeEditScope($request->user(), $leave);

        $owner = $leave->user;
        $oldAttachment = $leave->attachment;
        $oldHandover = (int) $leave->handover_to;

        if (! $this->isLeaveEditable($leave)) {
            return redirect()->route('leave.show', $leave)
                ->with('error', 'Đơn đã được xử lý, không thể chỉnh sửa.');
        }

        $leaveType = LeaveType::find($request->input('leave_type_id'));

        if (! $leaveType || (! $leaveType->active && (int) $leaveType->id !== (int) $leave->leave_type_id)) {
            return back()->withInput()->withErrors(['leave_type_id' => 'Loại đơn không còn hiệu lực.']);
        }

        if (! $owner->canUseLeaveType($leaveType)) {
            return back()->withInput()->withErrors(['leave_type_id' => $this->leaveTypeNotAllowedMessage()]);
        }

        $data = $this->prepareRequestData($request, $owner, $leaveType, $calculator, $leave);

        $this->assertRequestWithinTypeLimits($owner, $leaveType, $data, $leave);

        $newAttachmentPath = null;

        if ($request->hasFile('attachment')) {
            $newAttachmentPath = app(AttachmentStorage::class)
                ->store($request->file('attachment'), 'leave', $leave->code, $owner);
        }

        try {
            $approvals->updateLeaveRequest($leave, $data + ['attachment' => $newAttachmentPath ?? $oldAttachment], (float) $data['total_days']);
        } catch (\RuntimeException $e) {
            if ($newAttachmentPath && file_exists(AttachmentStorage::path($newAttachmentPath))) {
                @unlink(AttachmentStorage::path($newAttachmentPath));
            }

            return back()->withInput()->withErrors(['leave_type_id' => $e->getMessage()]);
        }

        if ($newAttachmentPath && $oldAttachment && file_exists(AttachmentStorage::path($oldAttachment))) {
            @unlink(AttachmentStorage::path($oldAttachment));
        }

        $leave->refresh();

        if ((int) ($data['handover_to'] ?? 0) !== 0 && (int) $leave->handover_to !== $oldHandover) {
            $this->mailHandover($leave);
        }

        return redirect()->route('leave.show', $leave)
            ->with('success', "Đã cập nhật {$leaveType->requestLabel()} {$leave->code}.");
    }

    public function store(Request $request, LeaveCalculator $calculator, ApprovalService $approvals): RedirectResponse
    {
        $user = $request->user();

        $leaveType = LeaveType::find($request->input('leave_type_id'));

        if (! $leaveType || ! $leaveType->active) {
            return back()->withInput()->withErrors(['leave_type_id' => 'Loại đơn không còn hiệu lực.']);
        }

        if (! $user->canUseLeaveType($leaveType)) {
            return back()->withInput()->withErrors(['leave_type_id' => $this->leaveTypeNotAllowedMessage()]);
        }

        $data = $this->prepareRequestData($request, $user, $leaveType, $calculator, null);

        $this->assertRequestWithinTypeLimits($user, $leaveType, $data);

        if ($leaveType->isLeaveCategory() && $leaveType->deduct_balance) {
            $start = Carbon::parse($data['start_date']);
            $balance = $user->leaveBalance($leaveType->id, LeaveBalance::yearFor($leaveType, $start));
            $remaining = $balance
                ? $balance->remaining()
                : ($leaveType->isAnnual() ? 0.0 : (float) $leaveType->default_days);

            if ((float) $data['total_days'] > $remaining) {
                return back()->withInput()->withErrors([
                    'leave_type_id' => "Quỹ phép không đủ: còn {$remaining} ngày, đơn cần {$data['total_days']} ngày.",
                ]);
            }
        }

        $isForgot = $leaveType->category === LeaveType::CATEGORY_FORGOT_ATTENDANCE;

        if ($isForgot && ! $user->consumeForgotAttendanceCredit()) {
            return back()->withInput()->withErrors([
                'leave_type_id' => 'Bạn đã dùng hết đơn quên chấm công của tháng này. Mỗi tháng mỗi nhân sự được 1 đơn.',
            ]);
        }

        $code = LeaveRequest::nextCode();
        $attachmentPath = null;

        if ($request->hasFile('attachment')) {
            $attachmentPath = app(AttachmentStorage::class)
                ->store($request->file('attachment'), 'leave', $code, $user);
        }

        try {
            $leave = DB::transaction(function () use ($data, $user, $attachmentPath, $code) {
                return LeaveRequest::create($data + [
                    'code' => $code,
                    'user_id' => $user->id,
                    'attachment' => $attachmentPath,
                    'status' => 'pending',
                ]);
            });
        } catch (\Throwable $e) {
            report($e);

            if ($isForgot) {
                $user->restoreForgotAttendanceCredit();
            }

            return back()->withInput()->withErrors(['leave_type_id' => 'Không thể tạo đơn. Vui lòng thử lại.']);
        }

        try {
            $steps = $approvals->submit($leave, 'leave');
        } catch (\RuntimeException $e) {
            if ($attachmentPath && file_exists(AttachmentStorage::path($attachmentPath))) {
                @unlink(AttachmentStorage::path($attachmentPath));
            }
            $leave->delete();

            if ($isForgot) {
                $user->restoreForgotAttendanceCredit();
            }

            return back()->withInput()->withErrors(['approval' => $e->getMessage()]);
        }

        $this->mailHandover($leave);

        return redirect()->route('leave.show', $leave)
            ->with('success', "Đã gửi {$leaveType->requestLabel()} {$leave->code} qua {$steps} bước duyệt.");
    }

    /**
     * Chuẩn hoá & kiểm tra dữ liệu theo nhóm đơn (nghỉ phép, đi muộn/về sớm, công tác, quên chấm công).
     *
     * @return array<string, mixed>
     */
    protected function prepareRequestData(Request $request, User $owner, LeaveType $type, LeaveCalculator $calculator, ?LeaveRequest $existing): array
    {
        $category = in_array($type->category, LeaveType::CATEGORIES, true)
            ? $type->category
            : LeaveType::CATEGORY_LEAVE;
        $isUpdate = $existing !== null;

        $rules = [
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'handover_to' => ['nullable', 'exists:users,id'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ];

        $startRules = ['required', 'date'];
        if (! $isUpdate) {
            $startRules[] = 'after_or_equal:today';
        }

        if ($category === LeaveType::CATEGORY_LATE_EARLY) {
            $rules['start_date'] = $startRules;
            $rules['start_time'] = ['required', 'date_format:H:i'];
            $rules['end_time'] = ['required', 'date_format:H:i', 'after:start_time'];
        } elseif ($category === LeaveType::CATEGORY_BUSINESS_TRIP) {
            $rules['start_date'] = $startRules;
            $rules['end_date'] = ['required', 'date', 'after_or_equal:start_date'];
            $rules['destination'] = ['required', 'string', 'max:150'];
            $rules['day_type'] = ['nullable', 'in:full,morning,afternoon,quarter,quarter_morning,quarter_afternoon'];
        } elseif ($category === LeaveType::CATEGORY_FORGOT_ATTENDANCE) {
            $forgotStart = ['required', 'date', 'before_or_equal:today'];
            if (! $isUpdate) {
                $forgotStart[] = 'after_or_equal:'.today()->subDays(30)->toDateString();
            }
            $rules['start_date'] = $forgotStart;
            $rules['attendance_side'] = ['required', 'in:in,out,both'];
            $rules['start_time'] = ['nullable', 'date_format:H:i'];
            $rules['end_time'] = ['nullable', 'date_format:H:i'];
        } else {
            $rules['start_date'] = $startRules;
            $rules['end_date'] = ['required', 'date', 'after_or_equal:start_date'];
            $rules['day_type'] = ['required', 'in:full,morning,afternoon,quarter,quarter_morning,quarter_afternoon'];
        }

        $data = $request->validate($rules, $this->requestValidationMessages());

        if ((int) ($data['handover_to'] ?? 0) === (int) $owner->id) {
            throw ValidationException::withMessages(['handover_to' => 'Không thể chọn chính người tạo đơn làm người bàn giao.']);
        }

        if (! empty($data['handover_to'])) {
            $handover = User::find($data['handover_to']);

            if (! $handover || $handover->isRole('admin', 'hr') || $handover->status !== 'active') {
                throw ValidationException::withMessages(['handover_to' => 'Người nhận bàn giao không hợp lệ.']);
            }

            if (! $owner->department_id || (int) $handover->department_id !== (int) $owner->department_id) {
                throw ValidationException::withMessages(['handover_to' => 'Người nhận bàn giao phải cùng phòng ban.']);
            }
        }

        if ($type->requires_attachment && ! $request->hasFile('attachment') && ! $existing?->attachment) {
            throw ValidationException::withMessages(['attachment' => 'Loại đơn này yêu cầu tệp đính kèm (ví dụ giấy xác nhận).']);
        }

        $base = [
            'leave_type_id' => $type->id,
            'reason' => $data['reason'],
            'handover_to' => $data['handover_to'] ?? null,
            'start_time' => null,
            'end_time' => null,
            'duration_minutes' => null,
            'destination' => null,
            'attendance_side' => null,
        ];

        if ($category === LeaveType::CATEGORY_LATE_EARLY) {
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $minutes = (int) Carbon::createFromFormat('H:i', $data['start_time'])
                ->diffInMinutes(Carbon::createFromFormat('H:i', $data['end_time']));

            return array_merge($base, [
                'start_date' => $start->toDateString(),
                'end_date' => $start->toDateString(),
                'day_type' => 'full',
                'total_days' => 0,
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'duration_minutes' => $minutes,
            ]);
        }

        if ($category === LeaveType::CATEGORY_BUSINESS_TRIP) {
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->startOfDay();
            $dayType = $data['day_type'] ?? 'full';

            if ($dayType !== 'full' && $start->toDateString() !== $end->toDateString()) {
                throw ValidationException::withMessages(['day_type' => 'Công tác nửa ngày hoặc nửa buổi chỉ áp dụng cho đơn trong cùng một ngày.']);
            }

            $totalDays = $calculator->workingDays($start, $end, $dayType);

            if ($totalDays <= 0) {
                throw ValidationException::withMessages(['start_date' => 'Khoảng thời gian đã chọn không có ngày làm việc.']);
            }

            $this->assertNoOverlap(
                $owner, $start, $end, $existing,
                [LeaveType::CATEGORY_LEAVE, LeaveType::CATEGORY_BUSINESS_TRIP],
                'Người tạo đơn đã có đơn nghỉ hoặc công tác trùng khoảng thời gian này.'
            );

            return array_merge($base, [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'day_type' => $dayType,
                'total_days' => $totalDays,
                'destination' => $data['destination'],
            ]);
        }

        if ($category === LeaveType::CATEGORY_FORGOT_ATTENDANCE) {
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $side = $data['attendance_side'];
            $startTime = $data['start_time'] ?? null;
            $endTime = $data['end_time'] ?? null;

            if (in_array($side, ['in', 'both'], true) && ! $startTime) {
                throw ValidationException::withMessages(['start_time' => 'Vui lòng nhập giờ vào thực tế.']);
            }

            if (in_array($side, ['out', 'both'], true) && ! $endTime) {
                throw ValidationException::withMessages(['end_time' => 'Vui lòng nhập giờ ra thực tế.']);
            }

            if ($side === 'both' && $startTime && $endTime && $endTime <= $startTime) {
                throw ValidationException::withMessages(['end_time' => 'Giờ ra phải sau giờ vào.']);
            }

            $duplicate = LeaveRequest::where('user_id', $owner->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', $start)
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->whereHas('leaveType', fn ($q) => $q->where('category', LeaveType::CATEGORY_FORGOT_ATTENDANCE))
                ->where(function ($q) use ($side) {
                    $q->whereIn('attendance_side', $side === 'both' ? ['in', 'out', 'both'] : [$side, 'both']);
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['start_date' => 'Người tạo đơn đã có đơn quên chấm công cho ngày này.']);
            }

            return array_merge($base, [
                'start_date' => $start->toDateString(),
                'end_date' => $start->toDateString(),
                'day_type' => 'full',
                'total_days' => 0,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'attendance_side' => $side,
            ]);
        }

        if ($data['day_type'] !== 'full' && $data['start_date'] !== $data['end_date']) {
            throw ValidationException::withMessages(['day_type' => 'Nghỉ nửa ngày hoặc nửa buổi chỉ áp dụng cho đơn trong cùng một ngày.']);
        }

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();
        $totalDays = $calculator->workingDays($start, $end, $data['day_type']);

        if ($totalDays <= 0) {
            throw ValidationException::withMessages(['start_date' => 'Khoảng thời gian đã chọn không có ngày làm việc (Chủ nhật, ngày lễ hoặc buổi chiều Thứ 7).']);
        }

        $this->assertNoOverlap(
            $owner, $start, $end, $existing,
            [LeaveType::CATEGORY_LEAVE],
            'Người tạo đơn đã có đơn nghỉ trùng khoảng thời gian này.'
        );

        return array_merge($base, [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'day_type' => $data['day_type'],
            'total_days' => $totalDays,
        ]);
    }

    /**
     * Giới hạn theo cột "Số ngày tối đa" của loại đơn.
     *
     * @param  array<string, mixed>  $data
     */
    protected function assertRequestWithinTypeLimits(User $owner, LeaveType $type, array $data, ?LeaveRequest $existing = null): void
    {
        $start = Carbon::parse($data['start_date']);
        $max = (float) $type->default_days;

        if ($max > 0 && $type->isLeaveCategory() && (float) $data['total_days'] > $max) {
            throw ValidationException::withMessages([
                'leave_type_id' => "Loại đơn {$type->name} tối đa {$max} ngày mỗi đơn; đơn này cần {$data['total_days']} ngày.",
            ]);
        }

        if ($max <= 0) {
            return;
        }

        if (! in_array($type->category, [LeaveType::CATEGORY_LATE_EARLY, LeaveType::CATEGORY_FORGOT_ATTENDANCE], true)) {
            return;
        }

        $used = LeaveRequest::where('user_id', $owner->id)
            ->where('leave_type_id', $type->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereYear('start_date', $start->year)
            ->whereMonth('start_date', $start->month)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
            ->count();

        if ($used >= $max) {
            throw ValidationException::withMessages([
                'leave_type_id' => "Loại đơn {$type->name} tối đa {$max} đơn mỗi tháng; bạn đã đăng ký {$used} đơn trong tháng {$start->format('m/Y')}.",
            ]);
        }
    }

    /**
     * Số đơn đi muộn / về sớm và quên chấm công của nhân sự trong tháng.
     */
    protected function monthlyUsage(User $user, $types, Carbon $month, ?LeaveRequest $exclude = null)
    {
        $typeIds = $types
            ->filter(fn (LeaveType $type) => in_array($type->category, [LeaveType::CATEGORY_LATE_EARLY, LeaveType::CATEGORY_FORGOT_ATTENDANCE], true))
            ->pluck('id');

        if ($typeIds->isEmpty()) {
            return collect();
        }

        return LeaveRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('leave_type_id', $typeIds)
            ->whereIn('status', ['pending', 'approved'])
            ->whereYear('start_date', $month->year)
            ->whereMonth('start_date', $month->month)
            ->when($exclude, fn ($q) => $q->whereKeyNot($exclude->id))
            ->selectRaw('leave_type_id, COUNT(*) as total')
            ->groupBy('leave_type_id')
            ->pluck('total', 'leave_type_id');
    }

    /**
     * @param  array<int, string>  $categories
     */
    protected function assertNoOverlap(User $owner, Carbon $start, Carbon $end, ?LeaveRequest $existing, array $categories, string $message): void
    {
        $query = LeaveRequest::where('user_id', $owner->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->whereHas('leaveType', fn ($q) => $q->whereIn('category', $categories));

        if ($existing) {
            $query->where('id', '!=', $existing->id);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['start_date' => $message]);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function requestValidationMessages(): array
    {
        return [
            'start_date.after_or_equal' => 'Ngày không nằm trong khoảng thời gian được phép gửi đơn.',
            'start_date.before_or_equal' => 'Ngày không được ở tương lai.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
            'start_time.required' => 'Vui lòng nhập giờ bắt đầu.',
            'start_time.date_format' => 'Giờ phải có định dạng HH:MM.',
            'end_time.required' => 'Vui lòng nhập giờ kết thúc.',
            'end_time.date_format' => 'Giờ phải có định dạng HH:MM.',
            'end_time.after' => 'Giờ kết thúc phải sau giờ bắt đầu.',
            'destination.required' => 'Vui lòng nhập nơi công tác.',
            'attendance_side.required' => 'Vui lòng chọn nội dung quên chấm công.',
            'attendance_side.in' => 'Nội dung quên chấm công không hợp lệ.',
            'reason.min' => 'Vui lòng nhập lý do tối thiểu 10 ký tự.',
            'attachment.mimes' => 'Tệp đính kèm phải là PDF, JPG, PNG, DOC hoặc DOCX.',
            'attachment.max' => 'Tệp đính kèm tối đa 5MB.',
        ];
    }

    protected function mailHandover(LeaveRequest $leave): void
    {
        $handover = $leave->handover;

        if (! $handover?->email) {
            return;
        }

        try {
            Mail::to($handover->email)->send(new HandoverAssignedMail($leave, $handover));
        } catch (\Throwable $e) {
            Log::warning('Không gửi được email bàn giao công việc: '.$e->getMessage());
        }
    }

    public function show(Request $request, LeaveRequest $leave, ApprovalService $approvals): View
    {
        $user = $request->user();
        $this->authorizeView($user, $leave);

        $leave->load(['user.department', 'user.manager', 'leaveType', 'handover', 'approvals.approver.role', 'approvals.approver.department', 'approvals.actor']);

        $canOverrideApproval = $user->hasPermission('approval.override');
        $currentApproval = $leave->approvals->firstWhere('status', 'pending');

        $canApprove = $leave->status === 'pending'
            && $currentApproval
            && ($canOverrideApproval || $currentApproval->approver_id === $user->id)
            && $user->hasPermission('leave.approve');

        $canApproveAll = $currentApproval !== null && $approvals->canApproveAll($leave, $user);

        $canCancel = $leave->user_id === $user->id
            && $user->hasPermission('leave.cancel.own')
            && in_array($leave->status, ['pending', 'approved'], true)
            && ($leave->status === 'pending' || $leave->start_date->gte(today()));

        $canEdit = $this->canEditLeave($user, $leave);

        return view('leave.show', compact('leave', 'currentApproval', 'canApprove', 'canApproveAll', 'canCancel', 'canEdit'));
    }

    public function cancel(Request $request, LeaveRequest $leave, ApprovalService $approvals): RedirectResponse
    {
        $result = $approvals->cancel($leave, $request->user());

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function destroy(Request $request, LeaveRequest $leave, ApprovalService $approvals): RedirectResponse
    {
        $code = $leave->code;
        $owner = $leave->user?->name;
        $attachment = $leave->attachment;

        $approvals->deleteLeaveRequest($leave);

        if ($attachment && file_exists(AttachmentStorage::path($attachment))) {
            @unlink(AttachmentStorage::path($attachment));
        }

        AuditLogger::log('leave.delete', 'leave', "Xoá đơn nghỉ {$code} của {$owner}");

        $scope = $request->input('scope') === 'mine' ? 'mine' : 'all';

        return redirect()->route('leave.index', ['scope' => $scope])
            ->with('success', "Đã xoá đơn nghỉ {$code}.");
    }

    protected function leaveTypeNotAllowedMessage(): string
    {
        return 'Thử việc không được chọn đơn nghỉ phép năm.';
    }

    protected function canEditLeave(User $user, LeaveRequest $leave): bool
    {
        if (! $this->isLeaveEditable($leave)) {
            return false;
        }

        if ($user->hasPermission('leave.edit.all')) {
            return true;
        }

        return $leave->user_id === $user->id && $user->hasPermission('leave.edit');
    }

    protected function authorizeEditScope(User $user, LeaveRequest $leave): void
    {
        if ($user->hasPermission('leave.edit.all')) {
            return;
        }

        if (! $user->hasPermission('leave.edit')) {
            abort(403, 'Bạn không có quyền chỉnh sửa đơn nghỉ phép.');
        }

        if ($leave->user_id !== $user->id) {
            abort(403, 'Bạn chỉ có thể chỉnh sửa đơn nghỉ phép của mình.');
        }
    }

    protected function isLeaveEditable(LeaveRequest $leave): bool
    {
        return $leave->status === 'pending'
            && ! $leave->approvals()->where('status', '!=', 'pending')->exists();
    }

    protected function authorizeView(User $user, LeaveRequest $leave): void
    {
        if ($user->id === $leave->user_id
            || $user->hasPermission('leave.view.all')
            || ($user->hasPermission('approval.override') && $user->hasPermission('leave.approve'))) {
            return;
        }

        if ($leave->status === 'pending' && $leave->approvals()
            ->where('approver_id', $user->id)
            ->where('status', 'pending')
            ->where('step', $leave->current_step)
            ->exists()) {
            return;
        }

        if ($leave->status !== 'pending'
            && $leave->approvals()->where('approver_id', $user->id)->exists()) {
            return;
        }

        if ($leave->status !== 'pending'
            && $user->isRole('hr')
            && $leave->approvals()->where('approver_role', 'hr')->exists()) {
            return;
        }

        if ($leave->status !== 'pending'
            && $user->hasPermission('leave.approve')
            && in_array($leave->user_id, $user->teamIds(), true)) {
            return;
        }

        abort(403, 'Bạn không có quyền xem đơn nghỉ phép này.');
    }
}
