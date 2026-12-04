<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Services\AuditLogger;
use App\Support\CsvFile;
use App\Support\ExcelFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->input('year', now()->year);

        $holidays = Holiday::whereYear('holiday_date', $year)
            ->orderBy('holiday_date')
            ->get();

        $editing = $request->filled('edit') ? Holiday::find($request->integer('edit')) : null;
        $years = range(now()->year + 1, now()->year - 2);

        return view('admin.holidays.index', compact('holidays', 'year', 'editing', 'years'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $holiday = Holiday::create($data);

        AuditLogger::log('holiday.create', 'holidays', "Thêm ngày lễ {$holiday->name}", $holiday);

        return redirect()->route('admin.holidays.index', ['year' => $holiday->holiday_date->year])
            ->with('success', "Đã thêm ngày lễ {$holiday->name}.");
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($this->validated($request, $holiday));

        AuditLogger::log('holiday.update', 'holidays', "Cập nhật ngày lễ {$holiday->name}", $holiday);

        return redirect()->route('admin.holidays.index', ['year' => $holiday->holiday_date->year])
            ->with('success', 'Đã cập nhật ngày lễ.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $name = $holiday->name;
        $holiday->delete();

        AuditLogger::log('holiday.delete', 'holidays', "Xoá ngày lễ {$name}");

        return back()->with('success', "Đã xoá ngày lễ {$name}.");
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = Holiday::orderBy('holiday_date')->get()->map(fn (Holiday $holiday) => [
            $holiday->holiday_date->format('d/m/Y'),
            $holiday->name,
            (string) ($holiday->description ?? ''),
        ]);

        return ExcelFile::export(
            'ngay-le-'.now()->format('Ymd-His').'.xlsx',
            'DANH SÁCH NGÀY LỄ',
            ['Ngày', 'Tên ngày lễ', 'Ghi chú'],
            $rows,
            'Ngày lễ'
        );
    }

    public function importTemplate(): StreamedResponse
    {
        return ExcelFile::template(
            'mau-ngay-le.xlsx',
            ['Ngày', 'Tên ngày lễ', 'Ghi chú'],
            [['02/09/'.now()->year, 'Quốc khánh', 'Ghi chú ngày lễ']],
            'Ngày lễ'
        );
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ], [
            'file.required' => 'Vui lòng chọn tệp Excel ngày lễ.',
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
            'date' => ['ngay', 'ngay le', 'holiday date', 'date'],
            'name' => ['ten ngay le', 'ten', 'holiday', 'name'],
            'description' => ['ghi chu', 'mo ta', 'description'],
        ]);

        if (array_diff(['date', 'name'], array_keys($columns))) {
            return back()->with('error', 'Tệp thiếu cột bắt buộc: Ngày, Tên ngày lễ. Hãy xuất Excel từ hệ thống để lấy đúng mẫu.');
        }

        $hasDescription = array_key_exists('description', $columns);
        $errors = [];
        $created = 0;
        $updated = 0;

        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            if (CsvFile::isEmptyRow($row)) {
                continue;
            }

            $line = $index + 1;
            $date = CsvFile::date($row[$columns['date']] ?? null);
            $name = trim((string) ($row[$columns['name']] ?? ''));

            if ($date === null) {
                $errors[] = "Dòng {$line}: ngày không hợp lệ (dd/mm/yyyy).";
                continue;
            }

            if ($name === '' || mb_strlen($name) > 255) {
                $errors[] = "Dòng {$line}: tên ngày lễ không hợp lệ.";
                continue;
            }

            $description = $hasDescription ? ((string) ($row[$columns['description']] ?? '') ?: null) : null;

            $holiday = Holiday::whereDate('holiday_date', $date->toDateString())->first()
                ?? new Holiday(['holiday_date' => $date->toDateString()]);
            $wasNew = ! $holiday->exists;

            $holiday->fill([
                'name' => $name,
                'description' => $hasDescription ? $description : $holiday->description,
            ])->save();

            $wasNew ? $created++ : $updated++;
        }

        AuditLogger::log('holiday.import', 'holidays', "Import ngày lễ CSV: {$created} tạo mới, {$updated} cập nhật", null, [
            'created' => $created,
            'updated' => $updated,
            'errors' => count($errors),
        ]);

        $redirect = back()->with($errors ? 'error' : 'success', "Import ngày lễ: {$created} dòng tạo mới, {$updated} dòng cập nhật.");

        return $errors ? $redirect->with('import_errors', $errors) : $redirect;
    }

    protected function validated(Request $request, ?Holiday $holiday = null): array
    {
        return $request->validate([
            'name'         => ['required', 'string', 'max:255'],
            'holiday_date' => ['required', 'date', Rule::unique('holidays', 'holiday_date')->ignore($holiday?->id)],
            'description'  => ['nullable', 'string', 'max:255'],
        ], [
            'holiday_date.unique' => 'Ngày này đã được khai báo là ngày lễ.',
        ]);
    }
}
