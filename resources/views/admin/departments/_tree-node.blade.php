@php
    $department = $node['department'];
    $hasChildren = count($node['children']) > 0;
    $canManage = auth()->user()->hasPermission('department.create')
        || auth()->user()->hasPermission('department.update')
        || auth()->user()->hasPermission('department.toggle')
        || auth()->user()->hasPermission('department.delete');
    $level = min((int) $department->level, 4);
    $levelTone = [1 => 'navy', 2 => 'blue', 3 => 'purple'][$level] ?? 'orange';
    $levelIcon = [1 => 'i-branch', 2 => 'i-layers', 3 => 'i-grid'][$level] ?? 'i-users';
    $extraStaff = (int) $node['subtree_users'] - (int) $department->users_count;
@endphp
<div class="org-node {{ $department->active ? '' : 'is-inactive' }}{{ $node['matched'] ? ' is-match' : '' }}" data-org-node>
    <div class="org-row">
        @if ($hasChildren)
            <button type="button" class="org-toggle" data-org-toggle aria-expanded="true" title="Thu gọn / mở rộng nhánh">
                <svg class="icon"><use href="#i-chevron-down"></use></svg>
            </button>
        @else
            <span class="org-toggle is-leaf" aria-hidden="true"></span>
        @endif

        <span class="org-level tone-{{ $levelTone }}" title="{{ $department->levelLabel() }}">
            <svg class="icon"><use href="#{{ $levelIcon }}"></use></svg>
        </span>

        <div class="org-title">
            <div class="org-name">
                <span class="org-name-text">{{ $department->name }}</span>
                <span class="chip">{{ $department->code }}</span>
                <span class="org-level-label">{{ $department->levelLabel() }}</span>
                @if ($node['matched'])
                    <span class="badge badge-info no-dot">Khớp tìm kiếm</span>
                @endif
                @unless ($department->active)
                    <span class="badge badge-muted no-dot">Ngưng hoạt động</span>
                @endunless
            </div>
            <div class="org-sub">
                @if ($department->manager)
                    <span class="org-manager">
                        <span class="avatar avatar-sm {{ role_tone($department->manager->role?->slug) }}">{{ initials($department->manager->name) }}</span>
                        <span>{{ $department->manager->name }}</span>
                        <span class="org-manager-role">{{ $department->manager->position ?: 'Quản lý đơn vị' }}</span>
                    </span>
                @else
                    <span class="org-manager is-empty">
                        <svg class="icon icon-sm"><use href="#i-user"></use></svg>
                        Chưa chỉ định quản lý
                    </span>
                @endif
                @if ($department->description)
                    <span class="org-desc" title="{{ $department->description }}">
                        {{ \Illuminate\Support\Str::limit($department->description, 70) }}
                    </span>
                @endif
            </div>
        </div>

        <div class="org-side">
            <span class="org-staff" title="{{ $node['subtree_users'] }} nhân sự nếu tính cả cấp dưới">
                <svg class="icon icon-sm"><use href="#i-users"></use></svg>
                <b>{{ (int) $department->users_count }}</b>
                @if ($extraStaff > 0)
                    <span class="org-staff-sub">+{{ $extraStaff }}</span>
                @endif
            </span>

            <div class="org-actions">
                @can('department.create')
                    <a href="{{ route('admin.departments.create', ['parent_id' => $department->id] + current_filters(['q', 'status'])) }}"
                       class="btn btn-outline btn-sm btn-icon" title="Thêm đơn vị trực thuộc" aria-label="Thêm đơn vị trực thuộc">
                        <svg class="icon"><use href="#i-plus"></use></svg>
                    </a>
                @endcan

                @can('department.update')
                    <form method="POST" action="{{ route('admin.departments.move', $department) }}">
                        @csrf
                        <input type="hidden" name="direction" value="up">
                        <button type="submit" class="btn btn-ghost btn-sm btn-icon" title="Đưa lên trước" aria-label="Đưa lên trước" @disabled(! $node['can_up'])>
                            <svg class="icon" style="transform: rotate(180deg)"><use href="#i-chevron-down"></use></svg>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.departments.move', $department) }}">
                        @csrf
                        <input type="hidden" name="direction" value="down">
                        <button type="submit" class="btn btn-ghost btn-sm btn-icon" title="Đưa xuống sau" aria-label="Đưa xuống sau" @disabled(! $node['can_down'])>
                            <svg class="icon"><use href="#i-chevron-down"></use></svg>
                        </button>
                    </form>
                    <a href="{{ route('admin.departments.edit', ['department' => $department->id] + current_filters(['q', 'status'])) }}" class="btn btn-outline btn-sm">Sửa</a>
                @endcan

                @can('department.toggle')
                    <form method="POST" action="{{ route('admin.departments.toggle', $department) }}"
                          data-confirm="{{ $department->active ? 'Ngưng hoạt động ' . $department->name . '?' : 'Kích hoạt lại ' . $department->name . '?' }}">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $department->active ? 'btn-warning-soft' : 'btn-success' }}">
                            {{ $department->active ? 'Ngưng' : 'Kích hoạt' }}
                        </button>
                    </form>
                @endcan

                @can('department.delete')
                    <form method="POST" action="{{ route('admin.departments.destroy', $department) }}"
                          data-confirm="Xoá phòng ban {{ $department->name }}? Chỉ xoá được khi không còn nhân sự và phòng ban trực thuộc.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm btn-icon" title="Xoá phòng ban" aria-label="Xoá phòng ban">
                            <svg class="icon"><use href="#i-trash"></use></svg>
                        </button>
                    </form>
                @endcan

                @unless ($canManage)
                    <span class="text-xs muted">Chỉ xem</span>
                @endunless
            </div>
        </div>
    </div>

    @if ($hasChildren)
        <div class="org-children">
            @foreach ($node['children'] as $child)
                @include('admin.departments._tree-node', ['node' => $child])
            @endforeach
        </div>
    @endif
</div>
