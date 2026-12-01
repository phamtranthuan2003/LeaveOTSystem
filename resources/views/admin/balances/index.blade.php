@extends('layouts.app')

@section('title', 'Quỹ phép nhân sự')
@section('subtitle', 'Theo dõi, khởi tạo và điều chỉnh số ngày phép của từng nhân sự')

@php
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    $avatarTones = ['blue', 'orange', 'green', 'purple', 'red'];
    $isCycleYear = $selectedType?->isAnnual() ?? false;
    $hasFilter = request()->filled('q') || request()->filled('department_id') || request()->filled('fund_status') || $sort !== 'name';
@endphp

@section('content')
    <form method="GET" action="{{ route('admin.balances.index') }}" class="filter-bar balances-filter">
        <div class="field search">
            <label for="q">Tìm nhân sự</label>
            <div class="input-group">
                <svg class="icon"><use href="#i-search"></use></svg>
                <input id="q" name="q" type="text" class="input" value="{{ request('q') }}" placeholder="Tên hoặc mã nhân viên...">
            </div>
        </div>
        <div class="field">
            <label for="year">Kỳ phép</label>
            <select id="year" name="year" class="select" data-auto-submit>
                @foreach ($years as $option)
                    <option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="leave_type_id">Loại phép</label>
            <select id="leave_type_id" name="leave_type_id" class="select" data-auto-submit data-searchable data-search-placeholder="Tìm loại phép…">
                @foreach ($leaveTypes as $type)
                    <option value="{{ $type->id }}" @selected($selectedType?->id === $type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="department_id">Phòng ban</label>
            <select id="department_id" name="department_id" class="select" data-auto-submit data-searchable data-search-placeholder="Tìm phòng ban…">
                <option value="">Tất cả</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) request('department_id') === (string) $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="fund_status">Trạng thái quỹ</label>
            <select id="fund_status" name="fund_status" class="select" data-auto-submit>
                <option value="all" @selected($fundStatus === 'all')>Tất cả</option>
                <option value="ok" @selected($fundStatus === 'ok')>Còn trong quỹ (&gt; 2 ngày)</option>
                <option value="low" @selected($fundStatus === 'low')>Sắp hết (≤ 2 ngày)</option>
                <option value="out" @selected($fundStatus === 'out')>Đã dùng hết</option>
                <option value="uninit" @selected($fundStatus === 'uninit')>Chưa khởi tạo</option>
            </select>
        </div>
        <div class="field">
            <label for="sort">Sắp xếp</label>
            <select id="sort" name="sort" class="select" data-auto-submit>
                <option value="name" @selected($sort === 'name')>Tên A → Z</option>
                <option value="name_desc" @selected($sort === 'name_desc')>Tên Z → A</option>
                <option value="remaining_asc" @selected($sort === 'remaining_asc')>Còn lại ít nhất</option>
                <option value="used_desc" @selected($sort === 'used_desc')>Dùng nhiều nhất</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm">
                <svg class="icon"><use href="#i-filter"></use></svg>
                Lọc
            </button>
            @if ($hasFilter)
                <a href="{{ route('admin.balances.index', ['year' => $year, 'leave_type_id' => $selectedType?->id]) }}" class="btn btn-outline btn-sm">Xoá lọc</a>
            @endif
        </div>
    </form>

    <div class="info-strip cols-5 mb-20">
        <div class="info-tile">
            <span class="stat-icon info"><svg class="icon"><use href="#i-wallet"></use></svg></span>
            <div>
                <div class="it-value">{{ $fmt($summary['base']) }}</div>
                <div class="it-label">Quỹ phép · {{ $selectedType?->name ?? '—' }}</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon purple"><svg class="icon"><use href="#i-layers"></use></svg></span>
            <div>
                <div class="it-value">{{ $fmt($summary['seniority']) }}</div>
                <div class="it-label">Thâm niên · giữ qua kỳ phép</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon orange"><svg class="icon"><use href="#i-trend"></use></svg></span>
            <div>
                <div class="it-value">{{ $fmt($summary['used']) }}</div>
                <div class="it-label">Đã dùng · {{ $summary['utilization'] }}% tổng quỹ</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon green"><svg class="icon"><use href="#i-check"></use></svg></span>
            <div>
                <div class="it-value">{{ $fmt($summary['remaining']) }}</div>
                <div class="it-label">Còn lại = Quỹ + Thâm niên − Đã dùng</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon {{ $summary['risk'] > 0 ? 'amber' : 'green' }}"><svg class="icon"><use href="#i-alert"></use></svg></span>
            <div>
                <div class="it-value">{{ $summary['risk'] }}</div>
                <div class="it-label">Sắp hết quỹ · còn ≤ 2 ngày</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <div class="card-title">
                    <svg class="icon"><use href="#i-wallet"></use></svg>
                    Quỹ phép {{ $isCycleYear ? 'kỳ 03/'.$year.' – 02/'.($year + 1) : 'năm '.$year }}
                </div>
                <div class="card-sub">
                    {{ $users->total() }} nhân sự · {{ $summary['uninitialized'] }} chưa khởi tạo quỹ ·
                    <b>Còn lại = Quỹ phép + Thâm niên − Đã dùng</b>
                </div>
            </div>
            <div class="flex items-center gap-8">
                @can('balance.view.all')
                    <a href="{{ route('admin.balances.export-csv', request()->only(['year', 'leave_type_id', 'department_id', 'q', 'fund_status', 'sort'])) }}"
                       class="btn btn-outline btn-sm">
                        <svg class="icon"><use href="#i-download"></use></svg>
                        Xuất CSV
                    </a>
                @endcan
                @can('balance.update')
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="#balance-import">
                        <svg class="icon"><use href="#i-file"></use></svg>
                        Import CSV
                    </button>
                @endcan
            </div>
        </div>
        <div class="card-body flush">
            <div class="table-wrap">
                <table class="data-table balances-table">
                    <thead>
                        <tr>
                            <th>Nhân sự</th>
                            <th class="num">Quỹ phép</th>
                            <th class="num">Thâm niên</th>
                            <th class="num">Đã dùng</th>
                            <th class="num">Còn lại</th>
                            <th class="text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $employee)
                            @php
                                $balance = $pageBalances->get($employee->id);
                                $base = (float) ($balance?->entitled_days ?? $defaultEntitled);
                                $carried = (float) ($balance?->carried_over ?? 0);
                                $used = (float) ($balance?->used_days ?? 0);
                                $total = $base + $carried;
                                $remaining = max(0, $total - $used);
                                $usedPct = $total > 0 ? min(100, ($used / $total) * 100) : 0;
                                $isUnset = ! $balance || $total <= 0;
                                $rowTone = $isUnset ? 'is-unset' : ($remaining <= 0 ? 'is-out' : ($remaining <= 2 ? 'is-low' : ''));
                                $remainTone = $isUnset ? 'muted' : ($remaining <= 0 ? 'danger' : ($remaining <= 2 ? 'warning' : 'success'));
                            @endphp
                            <tr class="bal-row {{ $rowTone }}">
                                <td>
                                    <div class="bal-person">
                                        <span class="avatar avatar-sm {{ $avatarTones[$employee->id % count($avatarTones)] }}" style="border-radius: 9px; overflow: hidden">
                                            @if ($employee->avatarUrl())
                                                <img src="{{ $employee->avatarUrl() }}" alt="{{ $employee->name }}">
                                            @else
                                                {{ initials($employee->name) }}
                                            @endif
                                        </span>
                                        <div class="bal-person-text">
                                            <div class="cell-main">
                                                {{ $employee->name }}
                                                @unless ($balance)
                                                    <span class="badge badge-muted no-dot">Chưa khởi tạo</span>
                                                @endunless
                                            </div>
                                            <div class="text-xs muted">
                                                {{ $employee->employee_code ?: $employee->email }}
                                                @if ($employee->department)
                                                    · {{ $employee->department->name }}
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="num">
                                    <div class="bal-num">{{ $fmt($base) }}<span class="bal-unit">ngày</span></div>
                                    <div class="text-xs muted">{{ $balance ? 'Được hưởng' : 'Mặc định' }}</div>
                                </td>
                                <td class="num">
                                    <div class="bal-num {{ $carried > 0 ? '' : 'is-zero' }}">{{ $carried > 0 ? '+'.$fmt($carried) : '—' }}@if ($carried > 0)<span class="bal-unit">ngày</span>@endif</div>
                                    <div class="text-xs muted">{{ $carried > 0 ? 'Giữ qua kỳ' : 'Chưa có' }}</div>
                                </td>
                                <td class="num">
                                    <div class="bal-num">{{ $fmt($used) }}<span class="bal-unit">ngày</span></div>
                                    <div class="bal-mini-bar"><span style="width: {{ $usedPct }}%"></span></div>
                                    <div class="text-xs muted">{{ $total > 0 ? (int) round($usedPct).'% tổng quỹ' : '—' }}</div>
                                </td>
                                <td class="num">
                                    <div class="bal-left-value tone-{{ $remainTone }}">
                                        <b>{{ $fmt($remaining) }}</b><span>ngày</span>
                                    </div>
                                    <div class="text-xs muted">
                                        {{ $isUnset ? 'Chưa có quỹ' : ($remaining <= 0 ? 'Đã dùng hết quỹ' : ($remaining <= 2 ? 'Sắp hết quỹ' : 'Còn trong quỹ')) }}
                                    </div>
                                </td>
                                <td>
                                    <div class="cell-actions">
                                        @can('balance.adjust')
                                            <button type="button" class="btn btn-success btn-sm" data-modal-open="#grant-{{ $employee->id }}">
                                                <svg class="icon"><use href="#i-plus"></use></svg>
                                                Cộng / Trừ
                                            </button>
                                        @endcan
                                        @can('balance.update')
                                            <button type="button" class="btn btn-outline btn-sm" data-modal-open="#adjust-{{ $employee->id }}">Điều chỉnh</button>
                                        @endcan
                                        @if (!auth()->user()->hasPermission('balance.adjust') && !auth()->user()->hasPermission('balance.update'))
                                            <span class="text-xs muted">Chỉ xem</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty" style="padding: 30px">
                                        <strong>Không có nhân sự phù hợp</strong>
                                        <p>Thử thay đổi bộ lọc hoặc từ khoá tìm kiếm.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($users->hasPages())
            {{ $users->links() }}
        @endif
    </div>

    @foreach ($users as $employee)
        @php
            $balance = $pageBalances->get($employee->id);
            $employeeTypeBalances = $pageTypeBalances->get($employee->id, collect())->keyBy('leave_type_id');
        @endphp
        @can('balance.adjust')
        <div class="modal" id="grant-{{ $employee->id }}">
            <div class="modal-card">
                <form method="POST" action="{{ route('admin.balances.adjust', $employee) }}">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <div class="modal-head">
                        <div>
                            <h3>Cộng / Trừ phép · {{ $employee->name }}</h3>
                            <p>Chọn loại phép cần cộng/trừ · năm {{ $year }}</p>
                        </div>
                        <button type="button" class="modal-close" data-modal-close>
                            <svg class="icon"><use href="#i-x"></use></svg>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-grid">
                            <div class="field span-2">
                                <label for="grant-type-{{ $employee->id }}">Loại phép <span class="req">*</span></label>
                                <select id="grant-type-{{ $employee->id }}" name="leave_type_id" class="select" data-grant-type required>
                                    @foreach ($leaveTypes as $type)
                                        @php
                                            $typeBalance = $employeeTypeBalances->get($type->id);
                                            $typeBase = $typeBalance ? (float) $typeBalance->entitled_days : (float) $type->default_days;
                                            $typeSeniority = (float) ($typeBalance?->carried_over ?? 0);
                                            $typeEntitled = $typeBase + $typeSeniority;
                                            $typeUsed = $typeBalance?->used_days ?? 0;
                                            $typeRemaining = $typeBalance ? $typeBalance->remaining() : $typeEntitled;
                                        @endphp
                                        <option value="{{ $type->id }}"
                                                @selected($selectedType?->id === $type->id)
                                                data-base="{{ $typeBase }}"
                                                data-seniority="{{ $typeSeniority }}"
                                                data-entitled="{{ $typeEntitled }}"
                                                data-used="{{ $typeUsed }}"
                                                data-remaining="{{ $typeRemaining }}">
                                            {{ $type->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="text-xs muted">Áp dụng cho bất kỳ loại phép nào đang theo dõi quỹ.</span>
                            </div>
                            <div class="field span-2">
                                <label for="grant-days-{{ $employee->id }}">Số ngày <span class="req">*</span></label>
                                <input id="grant-days-{{ $employee->id }}" name="days" type="number" step="0.5" min="-60" max="60" class="input" required placeholder="VD: 2 hoặc -1.5" data-grant-days>
                                <div class="quick-days">
                                    @foreach ([0.5, 1, 2, 3] as $quick)
                                        <button type="button" class="quick-chip" data-grant-preset="{{ $quick }}">+{{ $fmt($quick) }}</button>
                                    @endforeach
                                    @foreach ([0.5, 1, 2] as $quick)
                                        <button type="button" class="quick-chip minus" data-grant-preset="-{{ $quick }}">−{{ $fmt($quick) }}</button>
                                    @endforeach
                                </div>
                                <span class="text-xs muted">Số dương để cộng, số âm để trừ.</span>
                            </div>
                            <div class="field span-2">
                                <label for="grant-note-{{ $employee->id }}">Lý do <span class="req">*</span></label>
                                <input id="grant-note-{{ $employee->id }}" name="note" type="text" class="input" required minlength="3" maxlength="255" placeholder="VD: Thưởng phép thâm niên">
                            </div>
                        </div>
                        <div class="note-box mt-16" data-grant-current>
                            Hiện tại (<span data-grant-type-name>{{ $selectedType?->name }}</span>):
                            quỹ phép <b data-grant-base>{{ $fmt($balance?->entitled_days ?? $defaultEntitled) }}</b>
                            · thâm niên <b data-grant-seniority>{{ $fmt($balance?->carried_over ?? 0) }}</b>
                            · đã dùng <b data-grant-used>{{ $fmt($balance?->used_days ?? 0) }}</b>
                            · còn lại <b data-grant-remaining>{{ $fmt($balance?->remaining() ?? $defaultEntitled) }}</b> ngày
                            <div class="mt-8">
                                Sau điều chỉnh: <b data-grant-after>—</b> ngày
                                <span class="grant-warning" data-grant-warning></span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-outline" data-modal-close>Đóng</button>
                        <button type="submit" class="btn btn-success">Xác nhận cộng / trừ</button>
                    </div>
                </form>
            </div>
        </div>
        @endcan

        @can('balance.update')
        <div class="modal" id="adjust-{{ $employee->id }}">
            <div class="modal-card">
                <form method="POST" action="{{ route('admin.balances.update', $employee) }}">
                    @csrf
                    <input type="hidden" name="leave_type_id" value="{{ $selectedType?->id }}">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <div class="modal-head">
                        <div>
                            <h3>Điều chỉnh quỹ phép · {{ $employee->name }}</h3>
                            <p>{{ $selectedType?->name }} · năm {{ $year }}</p>
                        </div>
                        <button type="button" class="modal-close" data-modal-close>
                            <svg class="icon"><use href="#i-x"></use></svg>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-grid">
                            <div class="field">
                                <label for="entitled-{{ $employee->id }}">Quỹ phép (được hưởng) <span class="req">*</span></label>
                                <input id="entitled-{{ $employee->id }}" name="entitled_days" type="number" step="0.5" min="0" max="60" class="input" value="{{ old('entitled_days', $balance?->entitled_days ?? $selectedType?->default_days ?? 0) }}" required>
                            </div>
                            <div class="field">
                                <label for="carried-{{ $employee->id }}">Thâm niên <span class="req">*</span></label>
                                <input id="carried-{{ $employee->id }}" name="carried_over" type="number" step="0.5" min="0" max="60" class="input" value="{{ old('carried_over', $balance?->carried_over ?? 0) }}" required>
                            </div>
                            <div class="field">
                                <label for="used-{{ $employee->id }}">Ngày đã dùng <span class="req">*</span></label>
                                <input id="used-{{ $employee->id }}" name="used_days" type="number" step="0.5" min="0" max="120" class="input" value="{{ old('used_days', $balance?->used_days ?? 0) }}" required>
                            </div>
                            <div class="field">
                                <label for="note-{{ $employee->id }}">Ghi chú</label>
                                <input id="note-{{ $employee->id }}" name="note" type="text" class="input" value="{{ old('note', $balance?->note) }}" placeholder="Lý do điều chỉnh...">
                            </div>
                        </div>
                        <div class="note-box mt-16">
                            Hồ sơ hiện tại: <b>{{ $balance ? 'đã khởi tạo' : 'chưa khởi tạo (đang dùng mặc định)' }}</b>.
                            <b>Còn lại = Quỹ phép + Thâm niên − Đã dùng</b> (trường Quỹ phép không gồm thâm niên).
                        </div>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-outline" data-modal-close>Đóng</button>
                        <button type="submit" class="btn btn-primary">Lưu điều chỉnh</button>
                    </div>
                </form>
            </div>
        </div>
        @endcan
    @endforeach

    @can('balance.update')
        @include('admin.partials.import-modal', [
            'modalId' => 'balance-import',
            'action' => route('admin.balances.import'),
            'title' => 'Import quỹ phép từ CSV',
            'subtitle' => 'Cập nhật ngày được hưởng và thâm niên phép năm cho từng nhân sự',
            'hidden' => ['year' => $year],
            'templateUrl' => route('admin.balances.import-template', ['year' => $year]),
            'hint' => '<p>File mẫu liệt kê toàn bộ nhân sự kèm phòng ban, 2 cột cuối để trống: Được hưởng, Thâm niên. Chỉ cần điền <b>Được hưởng</b> (bắt buộc, chưa gồm thâm niên); bỏ trống Thâm niên = giữ nguyên. Dòng để trống Được hưởng sẽ được bỏ qua. Quỹ phép ghi vào năm đang xem (mặc định là kỳ phép tại thời điểm import).</p><p class="mt-8">Import luôn áp dụng cho phép năm; Đã dùng giữ nguyên (0 nếu chưa có). Chưa có tệp? Bấm <b>Tải file mẫu CSV</b>, hoặc <b>Xuất CSV</b> để lấy dữ liệu hiện tại.</p>',
        ])
    @endcan
@endsection
