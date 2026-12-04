<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Services\AuditLogger;
use App\Support\CsvFile;
use App\Support\ExcelFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveTypeController extends Controller
{
    public function index(Request $request): View
    {
        $leaveTypes = LeaveType::withCount('leaveRequests')->orderBy('id')->get();
        $editing = $request->filled('edit') ? LeaveType::find($request->integer('edit')) : null;

        return view('admin.leave-types.index', compact('leaveTypes', 'editing'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $type = LeaveType::create($data);

        AuditLogger::log('leavetype.create', 'leave-types', "Tạo loại nghỉ {$type->name}", $type);

        return redirect()->route('admin.leave-types.index')->with('success', "Đã tạo loại nghỉ {$type->name}.");
    }

    public function update(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $data = $this->validated($request, $leaveType);

        $leaveType->update($data);

        AuditLogger::log('leavetype.update', 'leave-types', "Cập nhật loại nghỉ {$leaveType->name}", $leaveType);

        return redirect()->route('admin.leave-types.index')->with('success', "Đã cập nhật {$leaveType->name}.");
    }

    public function toggle(LeaveType $leaveType): RedirectResponse
    {
        $leaveType->update(['active' => !$leaveType->active]);

        AuditLogger::log('leavetype.toggle', 'leave-types', "Đổi trạng thái loại nghỉ {$leaveType->name}", $leaveType);

        return back()->with('success', 'Đã cập nhật trạng thái loại nghỉ.');
    }

    public function destroy(LeaveType $leaveType): RedirectResponse
    {
        if ($leaveType->leaveRequests()->exists()) {
            return back()->with('error', 'Không thể xoá loại nghỉ đã phát sinh đơn. Hãy ngưng áp dụng thay vì xoá.');
        }

        $name = $leaveType->name;
        $leaveType->delete();

        AuditLogger::log('leavetype.delete', 'leave-types', "Xoá loại nghỉ {$name}");

        return back()->with('success', "Đã xoá loại nghỉ {$name}.");
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = LeaveType::orderBy('id')->get()->map(fn (LeaveType $type) => [
            $type->code,
            $type->name,
            $type->categoryLabel(),
            $type->color,
            round((float) $type->default_days, 1),
            $type->deduct_balance ? 'Có' : 'Không',
            $type->requires_attachment ? 'Có' : 'Không',
            $type->is_paid ? 'Có' : 'Không',
            (string) ($type->description ?? ''),
            $type->active ? 'Đang dùng' : 'Ngưng',
        ]);

        return ExcelFile::export(
            'loai-nghi-'.now()->format('Ymd-His').'.xlsx',
            'DANH MỤC LOẠI NGHỈ PHÉP',
            ['Mã', 'Tên loại nghỉ', 'Nhóm', 'Màu', 'Số ngày tối đa', 'Trừ quỹ', 'Yêu cầu tệp', 'Có lương', 'Mô tả', 'Trạng thái'],
            $rows,
            'Loại nghỉ'
        );
    }

    public function importTemplate(): StreamedResponse
    {
        return ExcelFile::template(
            'mau-loai-nghi.xlsx',
            ['Mã', 'Tên loại nghỉ', 'Nhóm', 'Màu', 'Số ngày tối đa', 'Trừ quỹ', 'Yêu cầu tệp', 'Có lương', 'Mô tả', 'Trạng thái'],
            [[
                'BL', 'Nghỉ bù', 'Nghỉ phép', '#123456', 2, 'Có', 'Không', 'Có', 'Mô tả loại nghỉ', 'Đang dùng',
            ]],
            'Loại nghỉ'
        );
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ], [
            'file.required' => 'Vui lòng chọn tệp Excel loại nghỉ.',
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
            'code' => ['ma', 'ma loai nghi', 'ma loai phep', 'code'],
            'name' => ['ten', 'ten loai nghi', 'ten loai phep', 'name'],
            'category' => ['nhom', 'nhom don', 'category'],
            'color' => ['mau', 'mau nhan dien', 'color'],
            'default_days' => ['mac dinh', 'so ngay mac dinh', 'toi da', 'so ngay toi da', 'gioi han', 'default days', 'max days'],
            'deduct_balance' => ['tru quy', 'tru vao quy phep', 'deduct balance'],
            'requires_attachment' => ['yeu cau tep', 'bat buoc dinh kem', 'requires attachment'],
            'is_paid' => ['co luong', 'nghi co luong', 'is paid'],
            'description' => ['mo ta', 'description'],
            'active' => ['trang thai', 'active'],
        ]);

        if (array_diff(['code', 'name'], array_keys($columns))) {
            return back()->with('error', 'Tệp thiếu cột bắt buộc: Mã, Tên loại nghỉ. Hãy xuất Excel từ hệ thống để lấy đúng mẫu.');
        }

        $has = fn (string $field): bool => array_key_exists($field, $columns);
        $cell = fn (array $row, string $field) => $has($field) ? ($row[$columns[$field]] ?? null) : null;

        $lookup = [];

        foreach (LeaveType::all() as $type) {
            $lookup[CsvFile::normalize($type->code)] = $type;
        }

        $errors = [];
        $created = 0;
        $updated = 0;

        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            if (CsvFile::isEmptyRow($row)) {
                continue;
            }

            $line = $index + 1;
            $code = trim((string) $cell($row, 'code'));
            $name = trim((string) $cell($row, 'name'));

            if (! preg_match('/^[A-Za-z0-9_-]{1,20}$/', $code)) {
                $errors[] = "Dòng {$line}: mã loại nghỉ không hợp lệ (chữ, số, gạch ngang/gạch dưới, tối đa 20 ký tự).";
                continue;
            }

            if ($name === '' || mb_strlen($name) > 255) {
                $errors[] = "Dòng {$line}: tên loại nghỉ không hợp lệ.";
                continue;
            }

            $type = $lookup[CsvFile::normalize($code)] ?? null;

            $category = $has('category') && trim((string) $cell($row, 'category')) !== ''
                ? $this->categoryFromLabel((string) $cell($row, 'category'))
                : ($type?->category ?? LeaveType::CATEGORY_LEAVE);

            if ($category === null) {
                $errors[] = "Dòng {$line}: nhóm đơn \"".$cell($row, 'category').'" không hợp lệ.';
                continue;
            }

            $color = $has('color') && trim((string) $cell($row, 'color')) !== ''
                ? trim((string) $cell($row, 'color'))
                : ($type?->color ?? '#2f6bff');

            if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $errors[] = "Dòng {$line}: màu phải ở định dạng #RRGGBB.";
                continue;
            }

            $defaultDays = $has('default_days')
                ? CsvFile::number($cell($row, 'default_days'))
                : (float) ($type?->default_days ?? 0);

            if ($defaultDays === null || $defaultDays < 0 || $defaultDays > 9999) {
                $errors[] = "Dòng {$line}: số ngày tối đa không hợp lệ.";
                continue;
            }

            $data = [
                'name' => $name,
                'category' => $category,
                'color' => $color,
                'default_days' => round($defaultDays, 1),
                'deduct_balance' => $has('deduct_balance') ? CsvFile::bool($cell($row, 'deduct_balance'), true) : ($type?->deduct_balance ?? true),
                'requires_attachment' => $has('requires_attachment') ? CsvFile::bool($cell($row, 'requires_attachment'), false) : ($type?->requires_attachment ?? false),
                'is_paid' => $has('is_paid') ? CsvFile::bool($cell($row, 'is_paid'), true) : ($type?->is_paid ?? true),
                'description' => $has('description') ? ((string) $cell($row, 'description') ?: null) : $type?->description,
                'active' => $has('active') ? CsvFile::bool($cell($row, 'active'), true) : ($type?->active ?? true),
            ];

            if ($type) {
                $type->update($data);
                $updated++;
            } else {
                LeaveType::create($data + ['code' => $code]);
                $created++;
            }
        }

        AuditLogger::log('leavetype.import', 'leave-types', "Import loại nghỉ CSV: {$created} tạo mới, {$updated} cập nhật", null, [
            'created' => $created,
            'updated' => $updated,
            'errors' => count($errors),
        ]);

        $redirect = back()->with($errors ? 'error' : 'success', "Import loại nghỉ: {$created} dòng tạo mới, {$updated} dòng cập nhật.");

        return $errors ? $redirect->with('import_errors', $errors) : $redirect;
    }

    protected function categoryFromLabel(string $label): ?string
    {
        return match (CsvFile::normalize($label)) {
            'leave', 'nghi phep', 'nghi' => LeaveType::CATEGORY_LEAVE,
            'late early', 'di muon ve som' => LeaveType::CATEGORY_LATE_EARLY,
            'business trip', 'di cong tac' => LeaveType::CATEGORY_BUSINESS_TRIP,
            'forgot attendance', 'quen cham cong' => LeaveType::CATEGORY_FORGOT_ATTENDANCE,
            default => null,
        };
    }

    protected function validated(Request $request, ?LeaveType $leaveType = null): array
    {
        $data = $request->validate([
            'code'                => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('leave_types', 'code')->ignore($leaveType?->id)],
            'name'                => ['required', 'string', 'max:255'],
            'category'            => ['required', 'in:'.implode(',', \App\Models\LeaveType::CATEGORIES)],
            'color'               => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'default_days'        => ['required', 'numeric', 'min:0', 'max:9999'],
            'deduct_balance'      => ['nullable', 'boolean'],
            'requires_attachment' => ['nullable', 'boolean'],
            'is_paid'             => ['nullable', 'boolean'],
            'description'         => ['nullable', 'string', 'max:500'],
        ], [
            'code.unique' => 'Mã loại nghỉ đã tồn tại.',
            'color.regex' => 'Màu sắc phải ở định dạng #RRGGBB.',
        ]);

        return $data + [
            'deduct_balance'      => $request->boolean('deduct_balance'),
            'requires_attachment' => $request->boolean('requires_attachment'),
            'is_paid'             => $request->boolean('is_paid'),
            'active'              => $leaveType?->active ?? true,
        ];
    }
}
