<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\CsvFile;
use App\Support\ExcelFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::with('permissions')->withCount('users')->orderBy('id')->get();
        $groups = config('permissions.groups');
        $editableRoles = $roles->where('slug', '!=', 'admin')->values();

        $counts = [
            'roles' => $roles->count(),
            'permissions' => collect($groups)->flatten()->count(),
            'nonAdmin' => $editableRoles->count(),
        ];

        return view('admin.roles.index', compact('roles', 'groups', 'editableRoles', 'counts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ], [
            'name.unique' => 'Tên vai trò này đã tồn tại.',
        ]);

        $role = Role::create([
            'slug' => $this->uniqueSlug($data['name']),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        $role->permissions()->sync(
            Permission::whereIn('slug', $data['permissions'] ?? [])->pluck('id')
        );

        AuditLogger::log('role.create', 'roles', "Tạo vai trò {$role->name}", $role, [
            'permissions' => $data['permissions'] ?? [],
        ]);

        return redirect()->route('admin.roles.index')
            ->with('success', "Đã tạo vai trò {$role->name}. Có thể chỉnh thêm quyền bằng nút Sửa quyền.");
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->slug === 'admin', 403, 'Vai trò Quản trị hệ thống luôn có toàn quyền, không thể chỉnh sửa.');

        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ]);

        $permissions = Permission::whereIn('slug', $data['permissions'] ?? [])->pluck('id');
        $role->permissions()->sync($permissions);

        AuditLogger::log('role.update', 'roles', "Cập nhật quyền cho vai trò {$role->name}", $role, [
            'permissions' => $data['permissions'] ?? [],
        ]);

        return redirect()->route('admin.roles.index')
            ->with('success', "Đã cập nhật quyền cho vai trò {$role->name}.");
    }

    public function updateInfo(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->slug === 'admin', 403, 'Vai trò Quản trị hệ thống luôn có toàn quyền, không thể chỉnh sửa.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => 'Tên vai trò này đã tồn tại.',
        ]);

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        AuditLogger::log('role.update', 'roles', "Cập nhật thông tin vai trò {$role->name}", $role, [
            'name' => $role->name,
            'description' => $role->description,
        ]);

        return redirect()->route('admin.roles.index')
            ->with('success', "Đã cập nhật vai trò {$role->name}.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if($role->slug === 'admin', 403, 'Không thể xoá vai trò Quản trị hệ thống.');

        if ($role->users()->exists()) {
            return back()->with('error', 'Không thể xoá vai trò đang có tài khoản sử dụng. Hãy chuyển các tài khoản sang vai trò khác trước.');
        }

        $name = $role->name;
        $role->delete();

        AuditLogger::log('role.delete', 'roles', "Xoá vai trò {$name}");

        return back()->with('success', "Đã xoá vai trò {$name}.");
    }

    public function exportCsv(): StreamedResponse
    {
        $roles = Role::with('permissions')->withCount('users')->orderBy('id')->get();

        $adminPermissions = collect(config('permissions.groups'))
            ->flatMap(fn (array $permissions) => array_keys($permissions))
            ->sort()
            ->implode(';');

        $rows = $roles->map(fn (Role $role) => [
            $role->name,
            $role->slug,
            (string) ($role->description ?? ''),
            $role->users_count,
            $role->slug === 'admin' ? $adminPermissions : $role->permissions->pluck('slug')->sort()->implode(';'),
        ]);

        return ExcelFile::export(
            'vai-tro-quyen-'.now()->format('Ymd-His').'.xlsx',
            'DANH SÁCH VAI TRÒ & PHÂN QUYỀN',
            ['Vai trò', 'Mã vai trò', 'Mô tả', 'Số tài khoản', 'Quyền (phân tách bằng dấu ;)'],
            $rows,
            'Vai trò'
        );
    }

    public function importTemplate(): StreamedResponse
    {
        return ExcelFile::template(
            'mau-vai-tro-quyen.xlsx',
            ['Vai trò', 'Mã vai trò', 'Mô tả', 'Quyền (phân tách bằng dấu ;)'],
            [['Trưởng ca', 'truong-ca', 'Điều hành ca làm việc', 'leave.view.own;balance.view.own']],
            'Vai trò'
        );
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ], [
            'file.required' => 'Vui lòng chọn tệp Excel vai trò.',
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

        $columns = CsvFile::columns($rows[$headerIndex], [
            'role' => ['vai tro', 'ten vai tro', 'role', 'name'],
            'slug' => ['ma', 'ma vai tro', 'slug'],
            'description' => ['mo ta', 'description'],
            'permissions' => ['quyen', 'ma quyen', 'permissions', 'quyen phan tach bang dau'],
        ]);

        if (! array_key_exists('role', $columns) && ! array_key_exists('slug', $columns)) {
            return back()->with('error', 'Tệp thiếu cột bắt buộc: Vai trò hoặc Mã vai trò. Hãy xuất Excel từ hệ thống để lấy đúng mẫu.');
        }

        $has = fn (string $field): bool => array_key_exists($field, $columns);
        $cell = fn (array $row, string $field) => $has($field) ? ($row[$columns[$field]] ?? null) : null;

        $roles = Role::with('permissions')->orderBy('id')->get();
        $roleBySlug = [];

        foreach ($roles as $role) {
            $roleBySlug[strtolower($role->slug)] = $role;
        }

        $roleByName = [];

        foreach ($roles as $role) {
            $roleByName[CsvFile::normalize($role->name)] = $role;
        }

        $permissionLookup = Permission::pluck('slug')->mapWithKeys(fn ($slug) => [strtolower($slug) => $slug])->all();

        $errors = [];
        $created = 0;
        $updated = 0;

        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            if (CsvFile::isEmptyRow($row)) {
                continue;
            }

            $line = $index + 1;
            $name = trim((string) $cell($row, 'role'));
            $slug = strtolower(trim((string) $cell($row, 'slug')));

            if ($name === '' && $slug === '') {
                $errors[] = "Dòng {$line}: thiếu tên vai trò.";
                continue;
            }

            $role = $slug !== '' ? ($roleBySlug[$slug] ?? null) : null;
            $role ??= $name !== '' ? ($roleByName[CsvFile::normalize($name)] ?? null) : null;

            if (($role && $role->slug === 'admin') || $slug === 'admin') {
                continue;
            }

            $syncPermissions = null;

            if ($has('permissions')) {
                $tokens = array_filter(array_map(
                    fn ($token) => strtolower(trim($token)),
                    preg_split('/[;|]/', (string) $cell($row, 'permissions')) ?: []
                ), fn ($token) => $token !== '' && CsvFile::normalize($token) !== 'toan quyen');

                $unknown = array_values(array_diff($tokens, array_keys($permissionLookup)));

                if ($unknown) {
                    $errors[] = "Dòng {$line}: quyền không tồn tại: ".implode(', ', $unknown).'.';
                    continue;
                }

                $syncPermissions = array_values(array_unique(array_map(fn ($token) => $permissionLookup[$token], $tokens)));
            }

            if ($role) {
                if ($has('description')) {
                    $role->description = (string) $cell($row, 'description') ?: null;
                }

                $role->save();

                if ($syncPermissions !== null) {
                    $role->permissions()->sync(Permission::whereIn('slug', $syncPermissions)->pluck('id'));
                }

                $updated++;
                continue;
            }

            if ($name === '') {
                $errors[] = "Dòng {$line}: vai trò có mã \"{$slug}\" chưa tồn tại nên cần có tên vai trò.";
                continue;
            }

            if ($slug === '') {
                $slug = $this->uniqueSlug($name);
            } elseif (! preg_match('/^[A-Za-z0-9_-]{1,80}$/', $slug)) {
                $errors[] = "Dòng {$line}: mã vai trò không hợp lệ.";
                continue;
            } elseif (isset($roleBySlug[$slug])) {
                $errors[] = "Dòng {$line}: mã vai trò \"{$slug}\" đã tồn tại.";
                continue;
            }

            $role = Role::create([
                'slug' => $slug,
                'name' => $name,
                'description' => $has('description') ? ((string) $cell($row, 'description') ?: null) : null,
            ]);

            if ($syncPermissions !== null) {
                $role->permissions()->sync(Permission::whereIn('slug', $syncPermissions)->pluck('id'));
            }

            $roleBySlug[strtolower($role->slug)] = $role;
            $roleByName[CsvFile::normalize($role->name)] = $role;
            $created++;
        }

        AuditLogger::log('role.import', 'roles', "Import vai trò CSV: {$created} tạo mới, {$updated} cập nhật", null, [
            'created' => $created,
            'updated' => $updated,
            'errors' => count($errors),
        ]);

        $redirect = back()->with($errors ? 'error' : 'success', "Import vai trò: {$created} dòng tạo mới, {$updated} dòng cập nhật.");

        return $errors ? $redirect->with('import_errors', $errors) : $redirect;
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';

        if ($base === 'admin') {
            $base = 'admin-role';
        }

        $slug = $base;
        $suffix = 2;

        while (Role::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
