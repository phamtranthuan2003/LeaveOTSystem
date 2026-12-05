@extends('layouts.app')

@php
    $isEdit = isset($leave);
    $formCategory = $isEdit ? ($leave->leaveType?->category ?: 'leave') : 'leave';
    $formLabel = match ($formCategory) {
        'late_early' => 'đơn đi muộn / về sớm',
        'business_trip' => 'đơn đi công tác',
        'forgot_attendance' => 'đơn quên chấm công',
        default => 'đơn nghỉ phép',
    };
@endphp

@section('title', $isEdit ? 'Chỉnh sửa ' . $formLabel : 'Tạo đơn mới')
@section('subtitle', $isEdit
    ? 'Cập nhật thông tin đơn ' . $leave->code . ' (đơn chưa được duyệt bước nào)'
    : 'Chọn loại đơn để điền thông tin và gửi qua quy trình duyệt thác nước')

@section('actions')
    <a href="{{ $isEdit ? route('leave.show', $leave) : route('leave.index') }}" class="btn btn-outline btn-sm" data-back>
        <svg class="icon"><use href="#i-arrow-left"></use></svg>
        {{ $isEdit ? 'Chi tiết đơn' : 'Danh sách đơn' }}
    </a>
@endsection

@php
    $holidayDates = $holidays->pluck('holiday_date')->map(fn ($date) => $date->format('Y-m-d'))->values();
@endphp

@section('content')
    <script type="application/json" id="holiday-data">@json($holidayDates)</script>

    <form method="POST" action="{{ $isEdit ? route('leave.update', $leave) : route('leave.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($isEdit) @method('PUT') @endif
        <div class="grid grid-2-1" style="align-items: start">
            <div class="card">
                <div class="card-head">
                    <div>
                        <div class="card-title"><svg class="icon"><use href="#i-sun"></use></svg> <span id="request-section-title">Thông tin đơn</span></div>
                        <div class="card-sub">Các trường có dấu <span class="req">*</span> là bắt buộc</div>
                    </div>
                    <span class="badge badge-primary no-dot">Năm {{ $year }}</span>
                </div>
                <div class="card-body form-card-body">
                    <div class="form-grid">
                        <div class="field span-2">
                            <label for="leave_type_id">Loại đơn <span class="req">*</span></label>
                            <select id="leave_type_id" name="leave_type_id" class="select @error('leave_type_id') is-invalid @enderror" data-searchable data-search-placeholder="Tìm loại đơn…" required>
                                <option value="">— Chọn loại đơn —</option>
                                @foreach ($leaveTypes as $type)
                                    @php
                                        $balance = $balances->get($type->id);
                                        $entitled = $balance ? $balance->totalEntitled() : (float) $type->default_days;
                                        $remaining = $balance ? $balance->remaining() : (float) $type->default_days;
                                    @endphp
                                    <option value="{{ $type->id }}"
                                            data-name="{{ $type->name }}"
                                            data-category="{{ $type->category ?: 'leave' }}"
                                            data-color="{{ $type->color }}"
                                            data-deduct="{{ $type->deduct_balance ? '1' : '0' }}"
                                            data-requires="{{ $type->requires_attachment ? '1' : '0' }}"
                                            data-remaining="{{ $remaining }}"
                                            data-entitled="{{ $entitled }}"
                                            data-used="{{ $balance?->used_days ?? 0 }}"
                                            data-max="{{ (float) $type->default_days }}"
                                            data-month-limit="{{ (float) $type->default_days }}"
                                            data-month-used="{{ (int) ($monthlyUsage[$type->id] ?? 0) }}"
                                            data-forgot-credits="{{ (int) $user->forgot_attendance_credits }}"
                                            @selected((string) old('leave_type_id', $leave->leave_type_id ?? '') === (string) $type->id)>
                                        {{ $type->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('leave_type_id')<span class="error-text">{{ $message }}</span>@enderror
                            <span class="help" id="type-help">Chọn loại đơn để xem quy tắc và quỹ phép khả dụng.</span>
                        </div>

                        <div class="field">
                            <label for="start_date" id="start-date-label">Từ ngày <span class="req">*</span></label>
                            <input id="leave-start" type="date" name="start_date" class="input @error('start_date') is-invalid @enderror"
                                   value="{{ old('start_date', $isEdit ? $leave->start_date->toDateString() : now()->toDateString()) }}"
                                   @unless ($isEdit) min="{{ now()->toDateString() }}" @endunless required>
                            @error('start_date')<span class="error-text">{{ $message }}</span>@enderror
                            <span class="help" id="start-date-help" style="display:none">Chỉ chọn được ngày đã qua trong vòng 30 ngày gần nhất.</span>
                        </div>

                        <div class="field" id="field-end-date">
                            <label for="end_date">Đến ngày <span class="req">*</span></label>
                            <input id="leave-end" type="date" name="end_date" class="input @error('end_date') is-invalid @enderror"
                                   value="{{ old('end_date', $isEdit ? $leave->end_date->toDateString() : now()->toDateString()) }}"
                                   @unless ($isEdit) min="{{ now()->toDateString() }}" @endunless required>
                            @error('end_date')<span class="error-text">{{ $message }}</span>@enderror
                        </div>

                        <div class="field" id="field-attendance-side" style="display:none">
                            <label for="attendance_side">Nội dung quên chấm công <span class="req">*</span></label>
                            <select id="attendance_side" name="attendance_side" class="select @error('attendance_side') is-invalid @enderror">
                                <option value="in" @selected(old('attendance_side', $leave->attendance_side ?? 'in') === 'in')>Quên chấm công vào</option>
                                <option value="out" @selected(old('attendance_side', $leave->attendance_side ?? '') === 'out')>Quên chấm công ra</option>
                                <option value="both" @selected(old('attendance_side', $leave->attendance_side ?? '') === 'both')>Quên cả vào và ra</option>
                            </select>
                            @error('attendance_side')<span class="error-text">{{ $message }}</span>@enderror
                            <span class="help">
                                @if ($isEdit && $leave->leaveType?->category === 'forgot_attendance')
                                    Đơn quên chấm công này đã dùng 1 đơn của tháng {{ now()->format('m/Y') }}.
                                @elseif ($user->forgot_attendance_credits >= 1)
                                    Bạn còn 1 đơn quên chấm công trong tháng {{ now()->format('m/Y') }}. Đầu tháng hệ thống giữ nguyên 1 đơn, hoặc cộng thêm 1 nếu đang 0 (không bao giờ quá 1).
                                @else
                                    <span style="color: var(--danger, #dc2626)">Bạn đã dùng hết đơn quên chấm công của tháng {{ now()->format('m/Y') }}.</span>
                                @endif
                            </span>
                        </div>

                        <div class="field" id="field-destination" style="display:none">
                            <label for="destination">Nơi công tác <span class="req">*</span></label>
                            <input id="destination" type="text" name="destination" maxlength="150" class="input @error('destination') is-invalid @enderror"
                                   value="{{ old('destination', $leave->destination ?? '') }}" placeholder="VD: Chi nhánh Hà Nội">
                            @error('destination')<span class="error-text">{{ $message }}</span>@enderror
                        </div>

                        <div class="field" id="field-start-time" style="display:none">
                            <label for="request-start-time"><span id="start-time-label">Từ giờ</span> <span class="req">*</span></label>
                            <input id="request-start-time" type="time" name="start_time" class="input @error('start_time') is-invalid @enderror"
                                   value="{{ old('start_time', $isEdit && $leave->start_time ? substr($leave->start_time, 0, 5) : '') }}">
                            @error('start_time')<span class="error-text">{{ $message }}</span>@enderror
                        </div>

                        <div class="field" id="field-end-time" style="display:none">
                            <label for="request-end-time"><span id="end-time-label">Đến giờ</span> <span class="req">*</span></label>
                            <input id="request-end-time" type="time" name="end_time" class="input @error('end_time') is-invalid @enderror"
                                   value="{{ old('end_time', $isEdit && $leave->end_time ? substr($leave->end_time, 0, 5) : '') }}">
                            @error('end_time')<span class="error-text">{{ $message }}</span>@enderror
                        </div>

                        <div class="field" id="field-duration" style="display:none">
                            <label for="duration-preview">Thời lượng</label>
                            <div class="input-group">
                                <svg class="icon"><use href="#i-clock"></use></svg>
                                <input id="duration-preview" type="text" class="input" readonly tabindex="-1" placeholder="Tự động tính">
                            </div>
                            <span class="help">Tính từ khung giờ đã chọn, không trừ quỹ phép.</span>
                        </div>

                        <div class="field span-2" id="field-day-type">
                            <label><span id="day-type-label">Hình thức nghỉ</span> <span class="req">*</span></label>
                            <div class="inline-options">
                                <label class="checkbox-row">
                                    <input type="radio" name="day_type" value="full" id="leave-day-type" @checked(old('day_type', $leave->day_type ?? 'full') === 'full')>
                                    Cả ngày
                                </label>
                                <label class="checkbox-row">
                                    <input type="radio" name="day_type" value="morning" @checked(old('day_type', $leave->day_type ?? null) === 'morning')>
                                    Buổi sáng (0,5 ngày)
                                </label>
                                <label class="checkbox-row">
                                    <input type="radio" name="day_type" value="afternoon" @checked(old('day_type', $leave->day_type ?? null) === 'afternoon')>
                                    Buổi chiều (0,5 ngày)
                                </label>
                                <label class="checkbox-row">
                                    <input type="radio" name="day_type" value="quarter_morning" @checked(old('day_type', $leave->day_type ?? null) === 'quarter_morning')>
                                    Nửa buổi sáng (0,25 ngày)
                                </label>
                                <label class="checkbox-row">
                                    <input type="radio" name="day_type" value="quarter_afternoon" @checked(old('day_type', $leave->day_type ?? null) === 'quarter_afternoon')>
                                    Nửa buổi chiều (0,25 ngày)
                                </label>
                            </div>
                            <span class="help" id="leave-day-hint">Chọn ngày để tính thời lượng</span>
                            @error('day_type')<span class="error-text">{{ $message }}</span>@enderror
                        </div>

                        <div class="field" id="field-total-days">
                            <label for="total_days_preview"><span id="total-days-label">Số ngày nghỉ (dự kiến)</span></label>
                            <div class="input-group">
                                <svg class="icon"><use href="#i-calendar"></use></svg>
                                <input id="leave-total-days" type="text" class="input" value="" readonly tabindex="-1" placeholder="Tự động tính">
                            </div>
                            <span class="help">Tính theo ngày làm việc: T2–T6 cả ngày, T7 buổi sáng (0,5 ngày), trừ Chủ nhật và ngày lễ.</span>
                        </div>

                        <div class="field" id="field-handover">
                            <label for="handover_to">Người bàn giao công việc</label>
                            <select id="handover_to" name="handover_to" class="select" data-searchable data-search-placeholder="Tìm đồng nghiệp…">
                                <option value="">— Không chọn —</option>
                                @foreach ($handovers as $colleague)
                                    <option value="{{ $colleague->id }}" @selected((string) old('handover_to', $leave->handover_to ?? '') === (string) $colleague->id)>
                                        {{ $colleague->name }} · {{ $colleague->position ?: $colleague->department?->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('handover_to')<span class="error-text">{{ $message }}</span>@enderror
                            <span class="help">
                                @if ($handovers->isEmpty())
                                    Chưa có đồng nghiệp cùng phòng ban để chọn bàn giao.
                                @else
                                    Chỉ chọn được đồng nghiệp cùng phòng ban với bạn.
                                @endif
                            </span>
                        </div>

                        <div class="field span-2">
                            <label for="reason"><span id="reason-label">Lý do / Nội dung</span> <span class="req">*</span></label>
                            <textarea id="reason" name="reason" class="textarea @error('reason') is-invalid @enderror" required
                                      placeholder="Mô tả lý do, kế hoạch bàn giao công việc...">{{ old('reason', $leave->reason ?? '') }}</textarea>
                            @error('reason')<span class="error-text">{{ $message }}</span>@enderror
                            <span class="help">Tối thiểu 10 ký tự, tối đa 1.000 ký tự.</span>
                        </div>

                        <div class="field span-2">
                            <label for="attachment">Tài liệu đính kèm</label>
                            <div class="upload-zone">
                                <svg class="icon icon-lg"><use href="#i-clip"></use></svg>
                                <div style="flex:1; min-width:0">
                                    <input id="attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="w-full">
                                    <div class="help" style="margin-top:4px">PDF, JPG, PNG, DOC, DOCX · tối đa 5MB.</div>
                                </div>
                            </div>
                            <span class="help" id="attachment-hint" style="display:none; color: var(--red-600); font-weight:600">
                                Loại đơn này yêu cầu đính kèm giấy tờ chứng minh.
                            </span>
                            @if ($isEdit && $leave->attachment)
                                <span class="help">
                                    Tệp hiện tại: <a href="{{ asset($leave->attachment) }}" target="_blank" rel="noopener">xem tệp đã tải lên</a>. Tải tệp mới để thay thế.
                                </span>
                            @endif
                            @error('attachment')<span class="error-text">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="{{ $isEdit ? route('leave.show', $leave) : route('leave.index') }}" class="btn btn-outline" data-back>Huỷ bỏ</a>
                        <button type="submit" class="btn btn-primary">
                            <svg class="icon"><use href="{{ $isEdit ? '#i-check' : '#i-send' }}"></use></svg>
                            {{ $isEdit ? 'Lưu thay đổi' : 'Gửi đơn duyệt' }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid" style="align-content: start">
                <div class="card">
                    <div class="card-head">
                        <div>
                            <div class="card-title"><svg class="icon"><use href="#i-wallet"></use></svg> <span id="balance-card-title">Quỹ phép khả dụng</span></div>
                            <div class="card-sub" id="balance-type-label">Chọn loại đơn</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="highlight-box">
                            <div class="flex items-end justify-between">
                                <div>
                                    <div class="text-xs muted strong" style="text-transform: uppercase; letter-spacing: .07em">Còn lại</div>
                                    <div style="font-size: 28px; font-weight: 800; color: var(--navy-900); line-height: 1.2" id="bp-remaining">—</div>
                                </div>
                                <div class="text-right text-sm muted">
                                    <div>Quỹ + thâm niên</div>
                                    <div class="strong" style="color: var(--ink)" id="bp-entitled">—</div>
                                </div>
                            </div>
                            <div class="progress mt-12"><span id="bp-bar" style="width: 0%"></span></div>
                            <div class="flex justify-between mt-8 text-xs muted">
                                <span>Đã dùng <b id="bp-used" style="color: var(--ink)">0</b> <span id="bp-used-unit">ngày</span></span>
                                <span id="bp-note">—</span>
                            </div>
                        </div>
                        <div class="note-box mt-16">
                            <svg class="icon icon-sm" style="color: var(--blue-600)"><use href="#i-info"></use></svg>
                            <span id="balance-note">Quỹ phép được trừ ngay khi gửi đơn. Đơn bị từ chối hoặc huỷ sẽ được hoàn lại số ngày đã trừ.</span>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <div>
                            <div class="card-title"><svg class="icon"><use href="#i-layers"></use></svg> Quy trình duyệt dự kiến</div>
                            <div class="card-sub">Theo cấu trúc quản lý thác nước</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <ol class="timeline">
                            <li class="timeline-item done">
                                <span class="timeline-dot"><svg class="icon"><use href="#i-user"></use></svg></span>
                                <div class="timeline-title">{{ $user->name }}</div>
                                <div class="timeline-meta">Người tạo đơn · {{ $user->position ?: 'Nhân viên' }}</div>
                            </li>
                            @forelse ($approvalChain as $index => $approver)
                                <li class="timeline-item current">
                                    <span class="timeline-dot">{{ $index + 1 }}</span>
                                    <div class="timeline-title">
                                        {{ $approver->isRole('hr') ? 'Bộ phận HR' : $approver->name }}
                                        @if ($approver->isRole('hr'))
                                            <span class="badge badge-info no-dot" style="margin-left: 4px">HR chốt</span>
                                        @endif
                                    </div>
                                    <div class="timeline-meta">{{ $approver->role?->name }} · Bước {{ $index + 1 }}</div>
                                </li>
                            @empty
                                <li class="timeline-item rejected">
                                    <span class="timeline-dot"><svg class="icon"><use href="#i-alert"></use></svg></span>
                                    <div class="timeline-title">Chưa tìm thấy người duyệt</div>
                                    <div class="timeline-meta">Liên hệ HR trước khi gửi đơn.</div>
                                </li>
                            @endforelse
                        </ol>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <div>
                            <div class="card-title"><svg class="icon"><use href="#i-info"></use></svg> Ngày lễ trong năm {{ $year }}</div>
                        </div>
                    </div>
                    <div class="card-body">
                        @forelse ($holidays->take(5) as $holiday)
                            <div class="flex items-center gap-10" style="padding: 7px 0; border-bottom: 1px dashed var(--line-soft)">
                                <span class="legend-dot" style="background: var(--orange-500)"></span>
                                <span class="text-sm strong">{{ $holiday->name }}</span>
                                <span class="text-xs muted ml-auto">{{ vn_date($holiday->holiday_date, 'd/m/Y') }}</span>
                            </div>
                        @empty
                            <p class="text-sm muted mb-0">Chưa cập nhật ngày lễ cho năm nay.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (function () {
        function initLeaveCreate() {
            var typeSelect = document.getElementById('leave_type_id');
            if (!typeSelect) return;

            var typeLabel = document.getElementById('balance-type-label');
            var remainingEl = document.getElementById('bp-remaining');
            var entitledEl = document.getElementById('bp-entitled');
            var usedEl = document.getElementById('bp-used');
            var usedUnitEl = document.getElementById('bp-used-unit');
            var barEl = document.getElementById('bp-bar');
            var noteEl = document.getElementById('bp-note');
            var balanceNote = document.getElementById('balance-note');
            var balanceTitle = document.getElementById('balance-card-title');
            var attachmentHint = document.getElementById('attachment-hint');
            var typeHelp = document.getElementById('type-help');
            var sectionTitle = document.getElementById('request-section-title');
            var totalLabel = document.getElementById('total-days-label');
            var startDateLabel = document.getElementById('start-date-label');
            var startTimeLabel = document.getElementById('start-time-label');
            var endTimeLabel = document.getElementById('end-time-label');
            var reasonLabel = document.getElementById('reason-label');
            var startDateHelp = document.getElementById('start-date-help');
            var dayTypeLabel = document.getElementById('day-type-label');

            var fields = {
                endDate: document.getElementById('field-end-date'),
                attendanceSide: document.getElementById('field-attendance-side'),
                destination: document.getElementById('field-destination'),
                startTime: document.getElementById('field-start-time'),
                endTime: document.getElementById('field-end-time'),
                duration: document.getElementById('field-duration'),
                dayType: document.getElementById('field-day-type'),
                totalDays: document.getElementById('field-total-days'),
                handover: document.getElementById('field-handover')
            };

            var inputs = {
                start: document.getElementById('leave-start'),
                end: document.getElementById('leave-end'),
                destination: document.getElementById('destination'),
                attendanceSide: document.getElementById('attendance_side'),
                startTime: document.getElementById('request-start-time'),
                endTime: document.getElementById('request-end-time'),
                duration: document.getElementById('duration-preview'),
                handover: document.getElementById('handover_to'),
                reason: document.getElementById('reason')
            };

            var isEdit = {{ $isEdit ? 'true' : 'false' }};
            var today = '{{ now()->toDateString() }}';
            var forgotMin = '{{ now()->subDays(30)->toDateString() }}';

            function show(el, visible) {
                if (!el) return;
                el.style.display = visible ? '' : 'none';
            }

            function setRequired(el, required) {
                if (!el) return;
                if (required) {
                    el.setAttribute('required', 'required');
                } else {
                    el.removeAttribute('required');
                }
            }

            function currentCategory() {
                var option = typeSelect.options[typeSelect.selectedIndex];
                return option && option.value ? (option.dataset.category || 'leave') : 'leave';
            }

            function fmt(value) {
                return (Math.round(parseFloat(value || 0) * 100) / 100).toString().replace('.', ',');
            }

            function formatMinutes(minutes) {
                if (minutes <= 0) return '';
                var h = Math.floor(minutes / 60);
                var m = minutes % 60;
                if (h === 0) return m + ' phút';
                return m === 0 ? h + ' giờ' : h + ' giờ ' + m + ' phút';
            }

            function updateDuration() {
                if (!inputs.startTime || !inputs.endTime || !inputs.duration) return;
                var s = inputs.startTime.value;
                var e = inputs.endTime.value;
                if (!s || !e) {
                    inputs.duration.value = '';
                    return;
                }
                var sm = parseInt(s.slice(0, 2), 10) * 60 + parseInt(s.slice(3, 5), 10);
                var em = parseInt(e.slice(0, 2), 10) * 60 + parseInt(e.slice(3, 5), 10);
                inputs.duration.value = em > sm ? formatMinutes(em - sm) : 'Giờ kết thúc phải sau giờ bắt đầu';
            }

            function applyCategory() {
                var category = currentCategory();
                var option = typeSelect.options[typeSelect.selectedIndex];
                var maxDays = option && option.value ? parseFloat(option.dataset.max || 0) : 0;
                var isLeave = category === 'leave';
                var isLateEarly = category === 'late_early';
                var isTrip = category === 'business_trip';
                var isForgot = category === 'forgot_attendance';
                var isSingleDay = isLateEarly || isForgot;
                var side = inputs.attendanceSide ? inputs.attendanceSide.value : 'in';

                show(fields.endDate, !isSingleDay);
                show(fields.dayType, isLeave || isTrip);
                show(fields.totalDays, isLeave || isTrip);
                show(fields.destination, isTrip);
                show(fields.attendanceSide, isForgot);
                show(fields.duration, isLateEarly);
                show(fields.startTime, isLateEarly || (isForgot && side !== 'out'));
                show(fields.endTime, isLateEarly || (isForgot && side !== 'in'));
                show(fields.handover, isLeave || isTrip);

                if (dayTypeLabel) {
                    dayTypeLabel.textContent = isTrip ? 'Hình thức công tác' : 'Hình thức nghỉ';
                }

                if (fields.handover && !isLeave && !isTrip && inputs.handover) {
                    if (inputs.handover.value) {
                        inputs.handover.value = '';
                        inputs.handover.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }

                if (startDateHelp) {
                    startDateHelp.style.display = isForgot ? '' : 'none';
                }

                setRequired(inputs.end, !isSingleDay);
                setRequired(inputs.destination, isTrip);
                setRequired(inputs.attendanceSide, isForgot);
                setRequired(inputs.startTime, isLateEarly || (isForgot && side !== 'out'));
                setRequired(inputs.endTime, isLateEarly || (isForgot && side !== 'in'));

                if (inputs.start) {
                    if (isForgot) {
                        inputs.start.max = today;
                        inputs.start.min = isEdit ? '' : forgotMin;
                    } else {
                        inputs.start.max = '';
                        inputs.start.min = isEdit ? '' : today;
                    }
                }

                if (isSingleDay && inputs.start && inputs.end) {
                    inputs.end.value = inputs.start.value;
                }

                if (startDateLabel) {
                    startDateLabel.innerHTML = (isSingleDay ? 'Ngày' : 'Từ ngày') + ' <span class="req">*</span>';
                }

                if (startTimeLabel && endTimeLabel) {
                    if (isForgot) {
                        startTimeLabel.textContent = 'Giờ vào thực tế';
                        endTimeLabel.textContent = 'Giờ ra thực tế';
                    } else {
                        startTimeLabel.textContent = 'Từ giờ';
                        endTimeLabel.textContent = 'Đến giờ';
                    }
                }

                if (reasonLabel) {
                    reasonLabel.textContent = isLateEarly
                        ? 'Lý do đi muộn / về sớm'
                        : (isTrip ? 'Mục đích công tác' : (isForgot ? 'Lý do quên chấm công' : 'Lý do nghỉ'));
                }

                if (inputs.reason) {
                    inputs.reason.placeholder = isLateEarly
                        ? 'VD: xe hỏng dọc đường nên đến muộn 45 phút, đã báo quản lý...'
                        : (isTrip
                            ? 'Mô tả mục đích, nội dung công việc và kế hoạch bàn giao...'
                            : (isForgot
                                ? 'VD: vào họp gấp nên quên chấm công vào buổi sáng...'
                                : 'Mô tả lý do nghỉ, kế hoạch bàn giao công việc...'));
                }

                if (sectionTitle) {
                    sectionTitle.textContent = isLateEarly
                        ? 'Thông tin đơn đi muộn / về sớm'
                        : (isTrip ? 'Thông tin đơn đi công tác' : (isForgot ? 'Thông tin đơn quên chấm công' : 'Thông tin đơn nghỉ phép'));
                }

                if (totalLabel) {
                    totalLabel.textContent = isTrip ? 'Số ngày công tác (dự kiến)' : 'Số ngày nghỉ (dự kiến)';
                }

                if (balanceTitle) {
                    balanceTitle.textContent = isForgot
                        ? 'Đơn quên chấm công'
                        : (isLeave ? 'Quỹ phép khả dụng' : 'Ảnh hưởng quỹ phép');
                }

                if (balanceNote) {
                    balanceNote.textContent = isForgot
                        ? 'Mỗi nhân sự được 1 đơn quên chấm công mỗi tháng. Đầu tháng hệ thống giữ nguyên nếu đang có 1 đơn hoặc cộng thêm 1 nếu đang 0 — không bao giờ vượt quá 1 đơn.'
                        : (isLateEarly
                            ? (maxDays > 0
                                ? 'Mỗi tháng tối đa ' + fmt(maxDays) + ' đơn đi muộn / về sớm, không trừ quỹ phép.'
                                : 'Nhóm đơn này không trừ quỹ phép. Quy trình duyệt vẫn giữ nguyên như đơn nghỉ phép.')
                            : (isLeave
                                ? 'Quỹ phép được trừ ngay khi gửi đơn. Đơn bị từ chối hoặc huỷ sẽ được hoàn lại số ngày đã trừ.'
                                : 'Nhóm đơn này không trừ quỹ phép. Quy trình duyệt vẫn giữ nguyên như đơn nghỉ phép.'));
                }

                if (typeHelp && typeSelect.value) {
                    typeHelp.textContent = isLateEarly
                        ? 'Khai báo khung giờ đi muộn / về sớm trong một ngày. ' + (maxDays > 0 ? 'Tối đa ' + fmt(maxDays) + ' đơn mỗi tháng, không trừ quỹ phép.' : 'Không giới hạn số đơn mỗi tháng.')
                        : (isTrip
                            ? 'Chọn khoảng ngày công tác và nơi đến. Công tác trong một ngày có thể chọn cả ngày, nửa ngày hoặc nửa buổi. Đơn không trừ quỹ phép.'
                            : (isForgot
                                ? 'Chọn ngày bị quên chấm công (trong 30 ngày gần nhất) và giờ thực tế.'
                                : 'Đơn sẽ được tính theo ngày làm việc: T2–T6 cả ngày, T7 buổi sáng (0,5 ngày), trừ Chủ nhật và ngày lễ.'));
                }

                updateDuration();
            }

            function updateBalance() {
                var option = typeSelect.options[typeSelect.selectedIndex];
                if (!option || !option.value) {
                    remainingEl.textContent = '—';
                    entitledEl.textContent = '—';
                    usedEl.textContent = '0';
                    usedUnitEl.textContent = 'ngày';
                    barEl.style.width = '0%';
                    noteEl.textContent = '—';
                    typeLabel.textContent = 'Chọn loại đơn';
                    attachmentHint.style.display = 'none';
                    return;
                }

                var deduct = option.dataset.deduct === '1';
                var category = option.dataset.category || 'leave';
                var remaining = parseFloat(option.dataset.remaining || 0);
                var entitled = parseFloat(option.dataset.entitled || 0);
                var used = parseFloat(option.dataset.used || 0);
                var maxDays = parseFloat(option.dataset.max || 0);
                var color = option.dataset.color || '#2f6bff';

                typeLabel.textContent = option.dataset.name;
                usedEl.textContent = fmt(used);
                barEl.style.background = color;

                if (category === 'forgot_attendance') {
                    var credits = parseInt(option.dataset.forgotCredits || '0', 10);
                    var hasCredit = credits >= 1;
                    remainingEl.textContent = (hasCredit ? 1 : 0) + ' đơn';
                    entitledEl.textContent = '1 đơn / tháng';
                    usedEl.textContent = hasCredit ? '0' : '1';
                    usedUnitEl.textContent = 'đơn';
                    noteEl.textContent = 'Tháng {{ $countMonth->format('m/Y') }}';
                    barEl.style.width = hasCredit ? '0%' : '100%';
                } else if (category === 'late_early') {
                    var monthLimit = parseFloat(option.dataset.monthLimit || 0);
                    var monthUsed = parseFloat(option.dataset.monthUsed || 0);
                    usedUnitEl.textContent = 'đơn';
                    remainingEl.textContent = monthLimit > 0 ? fmt(Math.max(0, monthLimit - monthUsed)) + ' đơn' : 'Không giới hạn';
                    entitledEl.textContent = monthLimit > 0 ? fmt(monthLimit) + ' đơn / tháng' : '—';
                    usedEl.textContent = fmt(monthUsed);
                    noteEl.textContent = 'Tháng {{ $countMonth->format('m/Y') }}';
                    barEl.style.width = monthLimit > 0 ? Math.min(100, (monthUsed / monthLimit) * 100) + '%' : '0%';
                } else if (deduct) {
                    usedUnitEl.textContent = 'ngày';
                    remainingEl.textContent = fmt(remaining) + ' ngày';
                    entitledEl.textContent = fmt(entitled) + ' ngày';
                    noteEl.textContent = 'Quỹ phép năm {{ $year }}' + (maxDays > 0 ? ' · tối đa ' + fmt(maxDays) + ' ngày/đơn' : '');
                    barEl.style.width = (entitled > 0 ? Math.min(100, (used / entitled) * 100) : 0) + '%';
                } else {
                    var dayMax = category === 'leave' ? maxDays : 0;
                    usedUnitEl.textContent = 'ngày';
                    remainingEl.textContent = dayMax > 0 ? 'Tối đa ' + fmt(dayMax) + ' ngày' : 'Không trừ quỹ';
                    entitledEl.textContent = dayMax > 0 ? fmt(dayMax) + ' ngày / đơn' : 'Không giới hạn';
                    noteEl.textContent = 'Loại đơn không trừ quỹ phép';
                    barEl.style.width = '0%';
                    usedEl.textContent = '0';
                }

                attachmentHint.style.display = option.dataset.requires === '1' ? 'inline-flex' : 'none';
            }

            function refresh() {
                updateBalance();
                applyCategory();
            }

            typeSelect.addEventListener('change', refresh);

            if (inputs.attendanceSide) {
                inputs.attendanceSide.addEventListener('change', applyCategory);
            }

            if (inputs.startTime) {
                inputs.startTime.addEventListener('input', updateDuration);
                inputs.startTime.addEventListener('change', updateDuration);
            }

            if (inputs.endTime) {
                inputs.endTime.addEventListener('input', updateDuration);
                inputs.endTime.addEventListener('change', updateDuration);
            }

            if (inputs.start && inputs.end) {
                inputs.start.addEventListener('change', function () {
                    inputs.end.min = inputs.start.value || '';
                    var category = currentCategory();
                    if (category === 'late_early' || category === 'forgot_attendance') {
                        inputs.end.value = inputs.start.value;
                    } else if (inputs.end.value && inputs.end.value < inputs.start.value) {
                        inputs.end.value = inputs.start.value;
                    }
                });
            }

            refresh();
        }

        document.addEventListener('DOMContentLoaded', initLeaveCreate);
        document.addEventListener('app:page-updated', initLeaveCreate);
    })();
</script>
@endpush
