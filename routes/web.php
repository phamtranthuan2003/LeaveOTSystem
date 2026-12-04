<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BalanceController as AdminBalanceController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\LeaveTypeController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BalanceController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OvertimeRequestController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => Auth::check() ? redirect()->route(home_route_name()) : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('can:dashboard.view')->name('dashboard');

    // Nghỉ phép
    Route::get('/leave', [LeaveRequestController::class, 'index'])
        ->middleware('can:leave.view.own')->name('leave.index');
    Route::get('/leave/create', [LeaveRequestController::class, 'create'])
        ->middleware('can:leave.create')->name('leave.create');
    Route::post('/leave', [LeaveRequestController::class, 'store'])
        ->middleware('can:leave.create')->name('leave.store');
    Route::get('/leave/{leave}', [LeaveRequestController::class, 'show'])
        ->name('leave.show');
    Route::get('/leave/{leave}/edit', [LeaveRequestController::class, 'edit'])
        ->name('leave.edit');
    Route::put('/leave/{leave}', [LeaveRequestController::class, 'update'])
        ->name('leave.update');
    Route::post('/leave/{leave}/cancel', [LeaveRequestController::class, 'cancel'])
        ->middleware('can:leave.cancel.own')->name('leave.cancel');
    Route::delete('/leave/{leave}', [LeaveRequestController::class, 'destroy'])
        ->middleware('can:leave.delete')->name('leave.destroy');

    // Làm thêm giờ
    Route::get('/overtime', [OvertimeRequestController::class, 'index'])
        ->middleware('can:ot.view.own')->name('overtime.index');
    Route::get('/overtime/create', [OvertimeRequestController::class, 'create'])
        ->middleware('can:ot.create')->name('overtime.create');
    Route::post('/overtime', [OvertimeRequestController::class, 'store'])
        ->middleware('can:ot.create')->name('overtime.store');
    Route::get('/overtime/{overtime}', [OvertimeRequestController::class, 'show'])
        ->name('overtime.show');
    Route::post('/overtime/{overtime}/cancel', [OvertimeRequestController::class, 'cancel'])
        ->middleware('can:ot.cancel.own')->name('overtime.cancel');
    Route::delete('/overtime/{overtime}', [OvertimeRequestController::class, 'destroy'])
        ->middleware('can:ot.delete')->name('overtime.destroy');

    // Duyệt thác nước
    Route::get('/approvals', [ApprovalController::class, 'index'])
        ->name('approvals.index');
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])
        ->name('approvals.approve');
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])
        ->name('approvals.reject');
    Route::post('/approvals/{approval}/approve-all', [ApprovalController::class, 'approveAll'])
        ->name('approvals.approve-all');

    // Lịch, đội nhóm, quỹ phép
    Route::get('/calendar', [CalendarController::class, 'index'])
        ->middleware('can:calendar.view')->name('calendar.index');
    Route::get('/calendar/export', [CalendarController::class, 'exportCsv'])
        ->middleware('can:calendar.view')->name('calendar.export');
    Route::get('/balances', [BalanceController::class, 'index'])
        ->middleware('can:balance.view.own')->name('balances.index');

    // Thông báo
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // Hồ sơ cá nhân
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Báo cáo
    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('can:report.view')->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])
        ->middleware('can:report.export')->name('reports.export');
    Route::get('/reports/export-details', [ReportController::class, 'exportDetails'])
        ->middleware('can:report.export')->name('reports.export.details');

    // Quản trị
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('can:user.view')->name('users.index');
        Route::get('/users/export', [UserController::class, 'exportCsv'])
            ->middleware('can:user.view')->name('users.export');
        Route::get('/users/create', [UserController::class, 'create'])
            ->middleware('can:user.create')->name('users.create');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('can:user.create')->name('users.store');
        Route::get('/users/import/template', [UserController::class, 'importTemplate'])
            ->middleware('can:user.create')->name('users.import.template');
        Route::post('/users/import', [UserController::class, 'import'])
            ->middleware('can:user.create')->name('users.import');
        Route::get('/users/import-managers/template', [UserController::class, 'importManagersTemplate'])
            ->middleware('can:user.update')->name('users.import-managers.template');
        Route::post('/users/import-managers', [UserController::class, 'importManagers'])
            ->middleware('can:user.update')->name('users.import-managers');
        Route::get('/users/managers', [UserController::class, 'managers'])
            ->middleware('can:user.update')->name('users.managers');
        Route::post('/users/managers', [UserController::class, 'updateManagers'])
            ->middleware('can:user.update')->name('users.managers.update');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->middleware('can:user.update')->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('can:user.update')->name('users.update');
        Route::post('/users/{user}/toggle', [UserController::class, 'toggleStatus'])
            ->middleware('can:user.toggle')->name('users.toggle');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->middleware('can:user.reset_password')->name('users.reset-password');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('can:user.delete')->name('users.destroy');

        Route::get('/departments', [DepartmentController::class, 'index'])
            ->middleware('can:department.view')->name('departments.index');
        Route::get('/departments/export', [DepartmentController::class, 'exportCsv'])
            ->middleware('can:department.view')->name('departments.export');
        Route::get('/departments/create', [DepartmentController::class, 'create'])
            ->middleware('can:department.create')->name('departments.create');
        Route::post('/departments', [DepartmentController::class, 'store'])
            ->middleware('can:department.create')->name('departments.store');
        Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])
            ->middleware('can:department.update')->name('departments.edit');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])
            ->middleware('can:department.update')->name('departments.update');
        Route::post('/departments/{department}/toggle', [DepartmentController::class, 'toggle'])
            ->middleware('can:department.toggle')->name('departments.toggle');
        Route::post('/departments/{department}/move', [DepartmentController::class, 'move'])
            ->middleware('can:department.update')->name('departments.move');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])
            ->middleware('can:department.delete')->name('departments.destroy');

        Route::get('/leave-types', [LeaveTypeController::class, 'index'])
            ->middleware('can:leavetype.view')->name('leave-types.index');
        Route::get('/leave-types/export', [LeaveTypeController::class, 'exportCsv'])
            ->middleware('can:leavetype.view')->name('leave-types.export');
        Route::get('/leave-types/import-template', [LeaveTypeController::class, 'importTemplate'])
            ->middleware('can:leavetype.create')->name('leave-types.import-template');
        Route::post('/leave-types/import', [LeaveTypeController::class, 'importCsv'])
            ->middleware('can:leavetype.create')->name('leave-types.import');
        Route::post('/leave-types', [LeaveTypeController::class, 'store'])
            ->middleware('can:leavetype.create')->name('leave-types.store');
        Route::put('/leave-types/{leaveType}', [LeaveTypeController::class, 'update'])
            ->middleware('can:leavetype.update')->name('leave-types.update');
        Route::post('/leave-types/{leaveType}/toggle', [LeaveTypeController::class, 'toggle'])
            ->middleware('can:leavetype.toggle')->name('leave-types.toggle');
        Route::delete('/leave-types/{leaveType}', [LeaveTypeController::class, 'destroy'])
            ->middleware('can:leavetype.delete')->name('leave-types.destroy');

        Route::get('/holidays', [HolidayController::class, 'index'])
            ->middleware('can:holiday.view')->name('holidays.index');
        Route::get('/holidays/export', [HolidayController::class, 'exportCsv'])
            ->middleware('can:holiday.view')->name('holidays.export');
        Route::get('/holidays/import-template', [HolidayController::class, 'importTemplate'])
            ->middleware('can:holiday.create')->name('holidays.import-template');
        Route::post('/holidays/import', [HolidayController::class, 'importCsv'])
            ->middleware('can:holiday.create')->name('holidays.import');
        Route::post('/holidays', [HolidayController::class, 'store'])
            ->middleware('can:holiday.create')->name('holidays.store');
        Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])
            ->middleware('can:holiday.update')->name('holidays.update');
        Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])
            ->middleware('can:holiday.delete')->name('holidays.destroy');

        Route::get('/balances', [AdminBalanceController::class, 'index'])
            ->middleware('can:balance.view.all')->name('balances.index');
        Route::get('/balances/export-csv', [AdminBalanceController::class, 'exportCsv'])
            ->middleware('can:balance.view.all')->name('balances.export-csv');
        Route::get('/balances/import-template', [AdminBalanceController::class, 'importTemplate'])
            ->middleware('can:balance.update')->name('balances.import-template');
        Route::post('/balances/import', [AdminBalanceController::class, 'importCsv'])
            ->middleware('can:balance.update')->name('balances.import');
        Route::post('/balances/{user}', [AdminBalanceController::class, 'update'])
            ->middleware('can:balance.update')->name('balances.update');
        Route::post('/balances/{user}/adjust', [AdminBalanceController::class, 'adjust'])
            ->middleware('can:balance.adjust')->name('balances.adjust');

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('can:role.view')->name('roles.index');
        Route::get('/roles/export', [RoleController::class, 'exportCsv'])
            ->middleware('can:role.view')->name('roles.export');
        Route::get('/roles/import-template', [RoleController::class, 'importTemplate'])
            ->middleware('can:role.create')->name('roles.import-template');
        Route::post('/roles/import', [RoleController::class, 'importCsv'])
            ->middleware('can:role.create')->name('roles.import');
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('can:role.create')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('can:role.update')->name('roles.update');
        Route::put('/roles/{role}/info', [RoleController::class, 'updateInfo'])
            ->middleware('can:role.update')->name('roles.update-info');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('can:role.delete')->name('roles.destroy');

        Route::get('/settings', [SettingController::class, 'index'])
            ->middleware('can:setting.view')->name('settings.index');
        Route::put('/settings', [SettingController::class, 'update'])
            ->middleware('can:setting.update')->name('settings.update');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('can:audit.view')->name('audit.index');
        Route::delete('/audit-logs', [AuditLogController::class, 'clear'])
            ->middleware('can:records.purge')->name('audit.clear');
        Route::delete('/audit-logs/{auditLog}', [AuditLogController::class, 'destroy'])
            ->middleware('can:records.purge')->name('audit.destroy');
    });
});
