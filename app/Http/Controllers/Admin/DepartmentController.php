<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $departments = Department::with(['manager.role', 'parent'])
            ->withCount(['users' => fn ($query) => $query->excludingAdminAndHr()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $grouped = $departments->groupBy(fn (Department $department) => $department->parent_id ?? 'root');
        $byId = $departments->keyBy('id');

        $keyword = trim((string) $request->input('q', ''));
        $status = in_array($request->input('status'), ['active', 'inactive'], true)
            ? $request->input('status')
            : 'all';

        $matchedIds = $keyword === ''
            ? []
            : $departments
                ->filter(fn (Department $department) => $this->matchesKeyword($department, $keyword))
                ->pluck('id')
                ->all();

        $visibleIds = $this->visibleDepartmentIds(
            $departments,
            $byId,
            $keyword === '' ? null : $matchedIds,
            $status
        );

        $subtreeUsers = [];
        $this->collectSubtreeUsers($grouped, 'root', $subtreeUsers);

        $tree = $this->buildNestedTree($grouped, 'root', 0, $visibleIds, $matchedIds, $subtreeUsers);

        $stats = [
            'total'  => $departments->count(),
            'level2' => $departments->where('level', 2)->count(),
            'level3' => $departments->where('level', '>=', 3)->count(),
            'active' => $departments->where('active', true)->count(),
        ];

        $unassigned = User::active()->excludingAdminAndHr()->whereNull('department_id')->count();
        $showing = $visibleIds === null ? $departments->count() : count($visibleIds);

        return view('admin.departments.index', compact(
            'departments', 'tree', 'stats', 'unassigned', 'keyword', 'status', 'showing'
        ));
    }

    public function move(Request $request, Department $department): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        $siblings = Department::query()
            ->where('parent_id', $department->parent_id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->values();

        $index = $siblings->search(fn (Department $item) => $item->id === $department->id);
        $target = $data['direction'] === 'up' ? $index - 1 : $index + 1;

        if ($index === false || $target < 0 || $target >= $siblings->count()) {
            return back()->with('error', 'Đơn vị đã ở vị trí đầu hoặc cuối trong nhóm.');
        }

        $items = $siblings->all();
        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

        DB::transaction(function () use ($items) {
            foreach ($items as $position => $item) {
                if ((int) $item->sort_order !== $position) {
                    $item->update(['sort_order' => $position]);
                }
            }
        });

        AuditLogger::log(
            'department.move',
            'departments',
            "Di chuyển phòng ban {$department->name} " . ($data['direction'] === 'up' ? 'lên' : 'xuống') . ' trong cấp cha',
            $department
        );

        return back()->with('success', "Đã di chuyển {$department->name}.");
    }

    public function exportCsv(): StreamedResponse
    {
        $departments = Department::with(['parent', 'manager'])
            ->withCount(['users' => fn ($query) => $query->excludingAdminAndHr()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $rows = $this->buildTree(
            $departments->groupBy(fn (Department $department) => $department->parent_id ?? 'root'),
            'root',
            0
        );

        $filename = 'co-cau-phong-ban-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Mã phòng ban', 'Tên phòng ban', 'Cấp', 'Phòng ban cấp trên',
                'Quản lý', 'Số nhân sự', 'Thứ tự', 'Trạng thái', 'Mô tả',
            ]);

            foreach ($rows as $node) {
                $department = $node['department'];

                fputcsv($handle, [
                    $this->csvCell($department->code),
                    $this->csvCell($department->name),
                    (int) $department->level,
                    $this->csvCell($department->parent?->name),
                    $this->csvCell($department->manager?->name),
                    (int) $department->users_count,
                    (int) $department->sort_order,
                    $department->active ? 'Đang hoạt động' : 'Ngưng hoạt động',
                    $this->csvCell($department->description),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function csvCell(?string $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    public function create(Request $request): View
    {
        $parents = Department::where('active', true)->orderBy('level')->orderBy('name')->get();
        $managers = $this->managerOptions();
        $prefilledParent = $request->integer('parent_id') ?: null;

        return view('admin.departments.create', compact('parents', 'managers', 'prefilledParent'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);

        $parent = $data['parent_id'] ? Department::find($data['parent_id']) : null;
        $data['level'] = $parent ? $parent->level + 1 : 1;

        $department = Department::create($data);

        AuditLogger::log('department.create', 'departments', "Tạo phòng ban {$department->name}", $department);

        return redirect()->route('admin.departments.index', current_filters(['q', 'status']))->with('success', "Đã tạo {$department->name}.");
    }

    public function edit(Department $department): View
    {
        $parents = Department::where('active', true)
            ->where('id', '!=', $department->id)
            ->whereNotIn('id', $department->descendantIds())
            ->orderBy('level')
            ->orderBy('name')
            ->get();

        $managers = $this->managerOptions();

        return view('admin.departments.edit', compact('department', 'parents', 'managers'));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->validateData($request, $department);

        if (!empty($data['parent_id'])) {
            if ((int) $data['parent_id'] === $department->id || in_array((int) $data['parent_id'], $department->descendantIds(), true)) {
                return back()->withInput()->withErrors(['parent_id' => 'Không thể chọn phòng ban con hoặc chính nó làm cấp trên.']);
            }
        }

        $parent = $data['parent_id'] ? Department::find($data['parent_id']) : null;
        $data['level'] = $parent ? $parent->level + 1 : 1;

        $department->update($data);
        $this->recalculateLevels($department);

        AuditLogger::log('department.update', 'departments', "Cập nhật phòng ban {$department->name}", $department);

        return redirect()->route('admin.departments.index', current_filters(['q', 'status']))->with('success', "Đã cập nhật {$department->name}.");
    }

    public function toggle(Department $department): RedirectResponse
    {
        if ($department->active) {
            if ($department->children()->where('active', true)->exists()) {
                return back()->with('error', 'Không thể ngưng hoạt động khi còn phòng ban trực thuộc đang hoạt động.');
            }

            if ($department->users()->where('status', 'active')->exists()) {
                return back()->with('error', 'Không thể ngưng hoạt động khi còn nhân sự đang làm việc trong phòng ban.');
            }
        }

        $department->update(['active' => !$department->active]);

        AuditLogger::log('department.toggle', 'departments', "Đổi trạng thái phòng ban {$department->name}", $department);

        return back()->with('success', 'Đã cập nhật trạng thái phòng ban.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->children()->exists()) {
            return back()->with('error', 'Không thể xoá vì còn phòng ban trực thuộc. Hãy chuyển hoặc xoá phòng ban con trước.');
        }

        if ($department->users()->exists()) {
            return back()->with('error', 'Không thể xoá vì vẫn còn nhân sự thuộc phòng ban. Hãy chuyển nhân sự sang phòng ban khác trước.');
        }

        $name = $department->name;
        $department->delete();

        AuditLogger::log('department.delete', 'departments', "Xoá phòng ban {$name}");

        return back()->with('success', "Đã xoá phòng ban {$name}.");
    }

    protected function validateData(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'code'        => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('departments', 'code')->ignore($department?->id)],
            'name'        => ['required', 'string', 'max:255'],
            'parent_id'   => ['nullable', 'exists:departments,id'],
            'manager_id'  => ['nullable', 'exists:users,id', function (string $attribute, mixed $value, $fail) {
                $manager = User::find($value);

                if ($manager && ($manager->isRole('admin', 'hr') || $manager->status !== 'active')) {
                    $fail('Quản lý phòng ban phải là nhân sự đang hoạt động.');
                }
            }],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order'  => ['nullable', 'integer', 'min:0', 'max:9999'],
            'active'      => ['nullable', 'boolean'],
        ], [
            'code.alpha_dash' => 'Mã phòng ban chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.',
            'code.unique'     => 'Mã phòng ban đã tồn tại.',
        ]) + [
            'parent_id'   => null,
            'manager_id'  => null,
            'description' => null,
            'active'      => $request->boolean('active'),
            'sort_order'  => (int) ($request->input('sort_order') ?? 0),
        ];
    }

    protected function recalculateLevels(Department $department): void
    {
        foreach ($department->children as $child) {
            $child->update(['level' => $department->level + 1]);
            $this->recalculateLevels($child);
        }
    }

    protected function managerOptions()
    {
        return User::active()
            ->excludingAdminAndHr()
            ->orderBy('name')
            ->get();
    }

    protected function buildTree($grouped, $parentId, int $depth): array
    {
        $rows = [];

        foreach ($grouped->get($parentId, collect()) as $department) {
            $rows[] = ['department' => $department, 'depth' => $depth];
            $rows = array_merge($rows, $this->buildTree($grouped, $department->id, $depth + 1));
        }

        return $rows;
    }

    protected function buildNestedTree($grouped, $parentId, int $depth, ?array $visibleIds, array $matchedIds, array $subtreeUsers): array
    {
        $siblings = $grouped->get($parentId, collect())->values();
        $count = $siblings->count();
        $nodes = [];

        foreach ($siblings as $index => $department) {
            if ($visibleIds !== null && ! isset($visibleIds[$department->id])) {
                continue;
            }

            $nodes[] = [
                'department'    => $department,
                'depth'         => $depth,
                'matched'       => in_array($department->id, $matchedIds, true),
                'subtree_users' => $subtreeUsers[$department->id] ?? (int) $department->users_count,
                'can_up'        => $index > 0,
                'can_down'      => $index < $count - 1,
                'children'      => $this->buildNestedTree($grouped, $department->id, $depth + 1, $visibleIds, $matchedIds, $subtreeUsers),
            ];
        }

        return $nodes;
    }

    protected function matchesKeyword(Department $department, string $keyword): bool
    {
        $needle = mb_strtolower($keyword);

        foreach ([$department->code, $department->name, $department->manager?->name, $department->description] as $value) {
            if ($value !== null && $value !== '' && str_contains(mb_strtolower($value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bộ lọc chỉ giữ đơn vị khớp từ khoá/trạng thái cùng toàn bộ cấp trên để cây không bị đứt nhánh.
     */
    protected function visibleDepartmentIds($departments, $byId, ?array $matchedIds, string $status): ?array
    {
        $visible = null;

        if ($matchedIds !== null) {
            $visible = [];

            foreach ($matchedIds as $id) {
                $node = $byId->get($id);

                while ($node !== null) {
                    $visible[$node->id] = true;
                    $node = $node->parent_id ? $byId->get($node->parent_id) : null;
                }
            }
        }

        if ($status !== 'all') {
            $statusVisible = [];
            $wantActive = $status === 'active';

            foreach ($departments as $department) {
                if ($department->active !== $wantActive) {
                    continue;
                }

                $node = $department;

                while ($node !== null) {
                    $statusVisible[$node->id] = true;
                    $node = $node->parent_id ? $byId->get($node->parent_id) : null;
                }
            }

            $visible = $visible === null ? $statusVisible : array_intersect_key($visible, $statusVisible);
        }

        return $visible;
    }

    protected function collectSubtreeUsers($grouped, $parentId, array &$totals): int
    {
        $sum = 0;

        foreach ($grouped->get($parentId, collect()) as $department) {
            $subtree = (int) $department->users_count + $this->collectSubtreeUsers($grouped, $department->id, $totals);
            $totals[$department->id] = $subtree;
            $sum += $subtree;
        }

        return $sum;
    }
}
