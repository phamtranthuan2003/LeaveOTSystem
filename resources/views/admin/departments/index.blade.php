@extends('layouts.app')

@section('title', 'Cây tổ chức')
@section('subtitle', 'Cơ cấu phòng ban theo cấp: thu gọn từng nhánh, tìm nhanh và thao tác trực tiếp trên cây')

@section('actions')
    <a href="{{ route('admin.departments.export') }}" class="btn btn-outline btn-sm">
        <svg class="icon"><use href="#i-download"></use></svg>
        Xuất Excel
    </a>
    @can('department.create')
        <a href="{{ route('admin.departments.create', current_filters(['q', 'status'])) }}" class="btn btn-primary btn-sm">
            <svg class="icon"><use href="#i-plus"></use></svg>
            Thêm đơn vị
        </a>
    @endcan
@endsection

@section('content')
    <div class="info-strip mb-20">
        <div class="info-tile">
            <span class="stat-icon"><svg class="icon"><use href="#i-branch"></use></svg></span>
            <div>
                <div class="it-value">{{ $stats['total'] }}</div>
                <div class="it-label">Tổng đơn vị · {{ $stats['active'] }} đang hoạt động</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon info"><svg class="icon"><use href="#i-layers"></use></svg></span>
            <div>
                <div class="it-value">{{ $stats['level2'] }}</div>
                <div class="it-label">Khối / Ban trực thuộc</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon purple"><svg class="icon"><use href="#i-grid"></use></svg></span>
            <div>
                <div class="it-value">{{ $stats['level3'] }}</div>
                <div class="it-label">Phòng / Nhóm cấp dưới</div>
            </div>
        </div>
        <div class="info-tile">
            <span class="stat-icon {{ $unassigned > 0 ? 'amber' : 'green' }}"><svg class="icon"><use href="#i-users"></use></svg></span>
            <div>
                <div class="it-value">{{ $unassigned }}</div>
                <div class="it-label">Nhân sự chưa xếp phòng</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <div class="card-title"><svg class="icon"><use href="#i-branch"></use></svg> Cây tổ chức</div>
                <div class="card-sub">
                    {{ $showing }} đơn vị đang hiển thị · mũi tên trên mỗi nhánh để đổi thứ tự, nút <b>+</b> để thêm đơn vị trực thuộc
                </div>
            </div>
            <div class="org-tools">
                <span class="badge badge-{{ $stats['active'] === $stats['total'] ? 'success' : 'warning' }} no-dot">
                    {{ $stats['active'] }}/{{ $stats['total'] }} đang hoạt động
                </span>
                <button type="button" class="btn btn-ghost btn-sm" data-org-expand-all>
                    <svg class="icon icon-sm"><use href="#i-layers"></use></svg>
                    Mở rộng
                </button>
                <button type="button" class="btn btn-ghost btn-sm" data-org-collapse-all>
                    <svg class="icon icon-sm"><use href="#i-chevron-down"></use></svg>
                    Thu gọn
                </button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.departments.index') }}" class="filter-bar org-filter">
                <div class="field search">
                    <label for="q">Tìm kiếm</label>
                    <div class="input-group">
                        <svg class="icon"><use href="#i-search"></use></svg>
                        <input id="q" name="q" type="text" class="input" value="{{ $keyword }}" placeholder="Tên, mã hoặc quản lý đơn vị...">
                    </div>
                </div>
                <div class="field">
                    <label for="status">Trạng thái</label>
                    <select id="status" name="status" class="select" data-auto-submit>
                        <option value="all" @selected($status === 'all')>Tất cả</option>
                        <option value="active" @selected($status === 'active')>Đang hoạt động</option>
                        <option value="inactive" @selected($status === 'inactive')>Ngưng hoạt động</option>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <svg class="icon"><use href="#i-filter"></use></svg>
                        Lọc
                    </button>
                    @if ($keyword !== '' || $status !== 'all')
                        <a href="{{ route('admin.departments.index') }}" class="btn btn-outline btn-sm">Xoá lọc</a>
                    @endif
                </div>
            </form>

            @if (count($tree) > 0)
                <div class="org-tree" data-org-tree>
                    @foreach ($tree as $node)
                        @include('admin.departments._tree-node', ['node' => $node])
                    @endforeach
                </div>
            @else
                <div class="empty" style="padding: 34px">
                    @if ($keyword !== '' || $status !== 'all')
                        <strong>Không tìm thấy đơn vị phù hợp</strong>
                        <p>Thử từ khoá khác hoặc <a href="{{ route('admin.departments.index') }}">xoá bộ lọc</a> để xem toàn bộ cây.</p>
                    @else
                        <strong>Chưa có phòng ban nào</strong>
                        <p>Bắt đầu bằng việc tạo đơn vị cấp Tập đoàn.</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection
