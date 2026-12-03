@extends('layouts.app')

@section('title', 'Gán quản lý trực tiếp')
@section('subtitle', 'Chọn quản lý trực tiếp cho từng nhân sự — có tìm kiếm trong danh sách')

@section('actions')
    <a href="{{ route('admin.users.import-managers.template') }}" class="btn btn-outline btn-sm">
        <svg class="icon"><use href="#i-download"></use></svg>
        Tải file mẫu Excel
    </a>
    <a href="{{ route('admin.users.index') }}" class="btn btn-outline btn-sm" data-back>
        <svg class="icon"><use href="#i-arrow-left"></use></svg>
        Danh sách nhân sự
    </a>
@endsection

@section('content')
    @php
        $poolIds = collect($managerOptions)->pluck('id')->all();
    @endphp

    <div class="card" style="overflow: visible">
        <div class="card-head">
            <div>
                <div class="card-title"><svg class="icon"><use href="#i-users"></use></svg> Nhân sự & quản lý trực tiếp</div>
                <div class="card-sub">{{ $users->count() }} nhân sự</div>
            </div>
        </div>
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-error" style="margin-bottom: 14px">
                    <svg class="icon"><use href="#i-alert"></use></svg>
                    <div>
                        <strong>Chưa lưu được, vui lòng sửa các dòng sau:</strong>
                        <ul style="margin: 6px 0 0 18px; max-height: 220px; overflow-y: auto">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <div class="flex items-center justify-between gap-12 flex-wrap mb-16">
                <div class="field search" style="max-width: 420px; width: 100%">
                    <label for="manager-row-search">Tìm nhân sự</label>
                    <div class="input-group">
                        <svg class="icon"><use href="#i-search"></use></svg>
                        <input id="manager-row-search" type="search" class="input" placeholder="Tên, mã NV, email, quản lý…">
                    </div>
                </div>
                <div class="text-xs muted" id="manager-row-count"></div>
            </div>

            <div class="note-box mb-16">
                Ô <b>Quản lý trực tiếp</b> có sẵn ô tìm kiếm — chọn quản lý từ danh sách nhân sự đang hoạt động. Để trống nghĩa là không có quản lý.
                Hệ thống chặn chọn chính mình, cấp dưới hoặc người đã khoá. Thay đổi chỉ được lưu khi bấm <b>Lưu thay đổi</b>.
            </div>

            <form method="POST" action="{{ route('admin.users.managers.update') }}">
                @csrf

                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 45%">Nhân sự</th>
                            <th>Quản lý trực tiếp</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $employee)
                            @php
                                $selected = old('managers.'.$employee->id, $employee->manager_id);
                                $selectedInPool = $selected && in_array((int) $selected, $poolIds, true);
                            @endphp
                            <tr data-manager-row data-search="{{ mb_strtolower($employee->name.' '.$employee->employee_code.' '.$employee->email.' '.($employee->manager?->name ?? '')) }}">
                                <td>
                                    <div class="cell-main">{{ $employee->name }}</div>
                                    <div class="text-xs muted">
                                        {{ $employee->employee_code ?: $employee->email }}
                                        @if ($employee->position)
                                            · {{ $employee->position }}
                                        @endif
                                        @if ($employee->status !== 'active')
                                            · <span style="color: #d14343; font-weight: 700">Đã khoá</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <select name="managers[{{ $employee->id }}]" class="select"
                                            data-searchable data-search-placeholder="Tìm quản lý…">
                                        <option value="">— Không chọn —</option>
                                        @foreach ($managerOptions as $manager)
                                            <option value="{{ $manager['id'] }}" @selected((string) $selected === (string) $manager['id'])>{{ $manager['label'] }}</option>
                                        @endforeach
                                        @if ($selected && ! $selectedInPool)
                                            <option value="{{ $selected }}" selected>{{ $employee->manager?->name ?? 'Quản lý đã chọn' }}</option>
                                        @endif
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="form-actions">
                    <a href="{{ route('admin.users.index') }}" class="btn btn-outline" data-back>Huỷ</a>
                    <button type="submit" class="btn btn-primary">
                        <svg class="icon"><use href="#i-check"></use></svg>
                        Lưu thay đổi
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
