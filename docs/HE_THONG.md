# TÀI LIỆU HỆ THỐNG EVERLAND LEAVE & OT

> Đối chiếu tài liệu với mã nguồn và database: 14/12/2026
> Đối tượng: người mới tiếp nhận dự án, lập trình viên quay lại sau thời gian dài, người vận hành hệ thống.
> Mục tiêu: đọc xong có thể biết **một chức năng nằm ở route nào → controller/hàm nào → gọi service hay truy vấn bảng nào → trả về view nào**.

---

## 1. HỆ THỐNG LÀM GÌ?

Ứng dụng nội bộ cho Everland Group, gồm các nhóm chức năng:

1. **Nghỉ phép** và các loại đơn mở rộng: nghỉ phép năm, đi muộn/về sớm, đi công tác, quên chấm công.
2. **Làm thêm giờ (OT)**: đăng ký theo ngày/khung giờ, tự nhận loại ngày và hệ số OT.
3. **Duyệt thác nước nhiều cấp**: quản lý trực tiếp → các cấp quản lý → HR chốt.
4. **Quỹ phép**: cộng phép tự động hằng tháng, chuyển năm, âm/dương thủ công, import/export.
5. **Lịch nghỉ/OT**, **báo cáo**, **thông báo trong ứng dụng**, **email**, **audit log**.
6. **Quản trị**: nhân sự, phòng ban dạng cây, loại nghỉ, ngày lễ, vai trò/quyền, cấu hình hệ thống.

---

## 2. CÔNG NGHỆ & MÔI TRƯỜNG

| Thành phần | Giá trị |
|---|---|
| PHP | `^8.2` |
| Framework | Laravel `^12.0` |
| Database | MySQL/MariaDB, database `leave_ot_system` |
| Excel | `phpoffice/phpspreadsheet` |
| Giao diện | Blade; trang nghiệp vụ dùng CSS/JS tĩnh trong `public/`; Vite/Tailwind chỉ được tham chiếu từ `welcome.blade.php` |
| Múi giờ | `Asia/Ho_Chi_Minh` (`config/app.php`) |
| Ngôn ngữ | Tiếng Việt (`APP_LOCALE=vi`) |
| Lưu tệp đính kèm | `public/uploads/attachments/...` |
| Test | PHPUnit, SQLite in-memory, chạy tuần tự bằng `C:/xampp/php/php.exe artisan test` |

### 2.1. Hai bản chạy

- Bản mã nguồn: `D:\LeaveOTSystem`
- Bản XAMPP Apache phục vụ: `C:\xampp\htdocs\LeaveOTSystem`

Hai bản **dùng chung database**. Khi sửa code ở bản nguồn, cần copy file đã sửa sang bản XAMPP và chạy:

```bash
C:/xampp/php/php.exe artisan optimize:clear
```

Đối chiếu ngày 14/12/2026: hai `.env` có cùng cấu hình `DB_*`; các file nghiệp vụ trọng yếu được so sánh cũng giống nhau. Kết nối của workspace đang là MySQL `leave_ot_system`. `.env.example` của dự án lại mặc định SQLite, nên cần phân biệt cấu hình mẫu này với database đang dùng trên máy.

Snapshot database local tại ngày đối chiếu: 106 user active, 8 role, 35 phòng ban (level sâu nhất hiện là 3), 8 loại nghỉ, chưa có đơn nghỉ/OT. Có 35 migration đã chạy; migration hợp nhất AL/CL và migration bổ sung quyền tường minh hiện Pending và chưa áp dụng lên database này. Dữ liệu thực tế có thể đổi và không phải dữ liệu seed cố định. DB hiện có thêm role tuỳ chỉnh ngoài 6 role được khai báo trong `config/permissions.php`.

---

## 3. KIẾN TRÚC TỔNG THỂ

```
Browser
  │
  ▼
routes/web.php  (middleware: web, auth, can:<permission>, EnsureAccountActive)
  │
  ▼
app/Http/Controllers/*.php
  │  ├── validate dữ liệu
  │  ├── gọi Service khi có nghiệp vụ phức tạp
  │  ├── gọi Eloquent Model (DB) khi truy vấn/CRUD đơn giản
  │  └── ghi AuditLogger
  ▼
app/Services/*.php
  ├── ApprovalService  : dựng chuỗi duyệt, duyệt/từ chối/huỷ, trừ/hoàn quỹ, mail, notification
  ├── BalanceService   : khởi tạo quỹ, cộng phép tháng, cộng/trừ thủ công
  ├── LeaveCalculator  : đếm ngày công, ngày lễ, loại OT, hệ số OT, số giờ OT
  ├── AttachmentStorage: lưu tệp đính kèm
  └── AuditLogger      : ghi audit_logs
  ▼
Eloquent Models  →  MySQL
  │
  ▼
Blade views (resources/views/...)
```

### 3.1. Những file "xương sống"

| File | Vai trò |
|---|---|
| `routes/web.php` | Toàn bộ route + quyền `can:` |
| `bootstrap/app.php` | Đăng ký route console, gắn middleware `EnsureAccountActive` |
| `routes/console.php` | Khai báo 2 job định kỳ |
| `app/Providers/AppServiceProvider.php` | Morph map, Gate từ `config/permissions.php`, view composer layout |
| `config/permissions.php` | Nguồn sự thật của danh sách quyền và quyền mặc định theo vai trò |
| `app/Support/helpers.php` | `setting()`, `home_route_name()`, format ngày/giờ/trạng thái |
| `app/Support/ExcelFile.php` | Xuất Excel dùng chung |
| `app/Support/CsvFile.php` | Đọc CSV, chuẩn hoá tiếng Việt, parse số/ngày/bool |

---

## 4. PHÂN QUYỀN (RBAC)

### 4.1. Cách hoạt động

- Mỗi user có `role_id` → `roles.slug`.
- Quyền nằm ở bảng `permissions.slug`; liên kết nhiều-nhiều qua `permission_role`.
- `config/permissions.php` là danh mục đầy đủ các quyền, chia thành các nhóm và khai báo quyền mặc định cho từng vai trò.
- `AppServiceProvider::boot()` duyệt `permissions.groups` và tạo Gate cho từng slug:

```php
Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
```

- `User::hasPermission()`:
  - Không có role → `false`.
  - Role `admin` → luôn `true`.
  - Còn lại → kiểm tra bảng `permissions` của role.
- Quyền `approval.override` cho phép xem danh sách đơn nghỉ phép toàn công ty và xử lý thay đơn đang chờ ngay trong trang chi tiết; cần có thêm `leave.approve` để xem/duyệt đơn nghỉ phép hoặc `ot.approve` để duyệt OT. Hàng đợi duyệt và dashboard chỉ hiện bước được giao cho user, ngoại trừ admin có thể xem toàn bộ. HR được cấp quyền này mặc định.
- `leave.approve`/`ot.approve` cho phép vai trò thông thường duyệt loại đơn tương ứng khi đến bước được phân công. HR và admin có quyền xem toàn bộ hàng chờ, duyệt thay và duyệt hết chuỗi; không có quyền vượt cấp có thể gán riêng qua ma trận.
- `leave.edit.all` và `records.purge` được khai báo trong ma trận; HR mặc định được sửa đơn của người khác, còn admin có mọi quyền. Ma trận hiển thị toàn bộ quyền admin ở chế độ chỉ xem.
- Kiểm tra 3 lớp:
  1. Middleware route `->middleware('can:...')`.
  2. Blade `@can` để ẩn/hiện nút.
  3. Kiểm tra bổ sung trong controller/service (ví dụ chỉ người tạo được huỷ).

### 4.2. Vai trò mặc định

| Slug | Tên | Quyền chính |
|---|---|---|
| `admin` | Quản trị hệ thống | Toàn quyền, bỏ qua mọi kiểm tra quyền |
| `director` | Ban Giám đốc | Duyệt, xem toàn bộ đơn, báo cáo, audit, xem nhân sự |
| `hr` | Nhân sự | Quản trị nhân sự/phòng ban/danh mục/quỹ phép/báo cáo/audit; sửa đơn nghỉ của người khác; có thể duyệt toàn bộ chuỗi |
| `manager` | Trưởng phòng/khối | Duyệt đơn, báo cáo |
| `leader` | Trưởng nhóm | Duyệt đơn |
| `employee` | Nhân viên | Tạo/huỷ đơn của mình, xem lịch/quỹ phép cá nhân |

`thu-viec-tts` là slug đặc biệt được `User::ROLE_PROBATION` nhận diện để chặn dùng phép năm, nhưng không nằm trong danh sách role mặc định của seeder/config. Database hiện tại có role này và role tuỳ chỉnh `chuyen-vien-nhan-vien`; quyền của chúng phụ thuộc dữ liệu role/permission thực tế.

### 4.3. Quy ước loại trừ tài khoản hệ thống

`User::scopeExcludingAdminAndHr()` loại các tài khoản có role `admin` hoặc `hr` khỏi:

- pool quản lý/người nhận bàn giao, các danh sách đơn toàn phạm vi và các tổng hợp dashboard, báo cáo, lịch, quỹ phép;
- template và file xuất nhân sự có dùng scope này;
- job cộng phép tự động.

Scope chỉ có tác dụng tại query gọi nó, không phải quy tắc lọc toàn cục. Riêng màn hình **Quản trị → Nhân sự** dùng `staffScope()` thay vì scope này: admin có thể thấy mọi role; người không phải admin không thấy tài khoản admin nhưng vẫn có thể thấy HR.

---

## 5. MÔ HÌNH DỮ LIỆU

### 5.1. Nhóm tổ chức & tài khoản

| Bảng | Cột chính | Quan hệ / ghi chú |
|---|---|---|
| `users` | `id`, `employee_code`, `name`, `email`, `password`, `role_id`, `department_id`, `manager_id`, `position`, `phone`, `join_date`, `date_of_birth`, `address`, `status`, `is_protected`, `forgot_attendance_credits`, `forgot_attendance_refilled_at` | `role_id` → roles; `department_id` → departments; `manager_id` tự tham chiếu users |
| `roles` | `id`, `slug`, `name`, `description` | Nhiều-nhiều với permissions |
| `permissions` | `id`, `slug`, `name`, `group` | |
| `permission_role` | `role_id`, `permission_id` | Bảng trung gian |
| `departments` | `id`, `code`, `name`, `parent_id`, `level`, `manager_id`, `description`, `sort_order`, `active` | Dự án seed mô hình Tập đoàn → Khối/Ban → Phòng → Nhóm; code tính `level` theo parent và không giới hạn cứng 4 cấp |

Ghi chú:

- `is_protected = true`: tài khoản hệ thống không được sửa/khoá/xoá/reset mật khẩu bởi người khác.
- `forgot_attendance_credits`: số lượt quên chấm công còn lại trong tháng, tối đa 1.

### 5.2. Nhóm danh mục

| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `leave_types` | `code`, `name`, `category`, `color`, `default_days`, `deduct_balance`, `requires_attachment`, `is_paid`, `description`, `active` | `category`: `leave`, `late_early`, `business_trip`, `forgot_attendance` |
| `holidays` | `name`, `holiday_date` (unique), `description` | Dùng để loại ngày lễ khỏi ngày công và nhận loại OT |
| `settings` | `key` (PK), `value` | Đọc qua helper `setting()` và cache `app_settings`; migration cuối đã bỏ `group` và `label` |

### 5.3. Nhóm đơn & duyệt

| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `leave_requests` | `code` (NP-YYYY-####), `user_id`, `leave_type_id`, `start_date`, `end_date`, `day_type`, `start_time`, `end_time`, `duration_minutes`, `destination`, `attendance_side`, `total_days`, `reason`, `handover_to`, `attachment`, `status`, `current_step`, `total_steps`, `balance_deducted`, `decided_at` | `day_type`: `full`, `morning`, `afternoon`, `quarter`, `quarter_morning`, `quarter_afternoon` |
| `overtime_requests` | `code` (OT-YYYY-####), `user_id`, `ot_date`, `start_time`, `end_time`, `hours`, `ot_type`, `multiplier`, `project`, `reason`, `attachment`, `status`, `current_step`, `total_steps`, `decided_at` | `ot_type`: `weekday`, `weekend`, `holiday` |
| `approvals` | `approvable_type`, `approvable_id`, `step`, `approver_id`, `approver_role`, `status`, `note`, `acted_at`, `acted_by` | Đa hình; `approvable_type` là `leave` hoặc `overtime` |
| `leave_balances` | `user_id`, `year`, `leave_type_id`, `entitled_days`, `used_days`, `carried_over`, `last_accrual_month`, `note` | Unique `(user_id, year, leave_type_id)` |

### 5.4. Nhóm thông báo & audit

| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `app_notifications` | `user_id`, `title`, `body`, `link`, `type`, `is_read` | Thông báo trong ứng dụng; schema hiện tại không có `read_at` |
| `audit_logs` | `user_id`, `action`, `module`, `description`, `subject_type`, `subject_id`, `ip`, `user_agent`, `meta` | Màn hình audit ẩn module `auth` |

### 5.5. Quan hệ đa hình của `approvals`

`AppServiceProvider` khai báo:

```php
Relation::morphMap([
    'leave' => LeaveRequest::class,
    'overtime' => OvertimeRequest::class,
]);
```

Vì vậy:

- `approvals.approvable_type = 'leave'` → `LeaveRequest`.
- `approvals.approvable_type = 'overtime'` → `OvertimeRequest`.

Truy cập ngược: `$approval->approvable`.
Truy cập xuôi: `$leave->approvals`, `$ot->approvals` (đã sắp theo `step`).

---

## 6. NGHIỆP VỤ CỐT LÕI

### 6.1. Cách tính ngày công nghỉ phép

Nằm ở `app/Services/LeaveCalculator.php::workingDays()`:

| Ngày | Trọng số |
|---|---|
| Thứ 2 – Thứ 6 | 1 ngày |
| Thứ 7 | 0,5 ngày (chỉ làm buổi sáng) |
| Chủ nhật | 0 |
| Ngày lễ (`holidays`) | 0 |

Quy tắc nửa ngày (chỉ áp dụng khi đơn trong **cùng một ngày**):

| `day_type` | Kết quả |
|---|---|
| `morning` | 0,5 |
| `afternoon` | 0,5; riêng Thứ 7 = 0 vì chỉ làm buổi sáng |
| `quarter`, `quarter_morning` | 0,25 |
| `quarter_afternoon` | 0,25; riêng Thứ 7 = 0 |

Nếu khoảng ngày không có ngày làm việc → controller báo lỗi, không tạo đơn.

### 6.2. Chu kỳ quỹ phép

`LeaveBalance::cycleYear()`:

- Tháng 3 → tháng 2 năm sau.
- Ví dụ 01/2027 vẫn thuộc chu kỳ `2026`.
- Loại phép năm dùng `cycleYear()`; loại khác dùng năm dương lịch.

Công thức hiển thị:

```
remaining = max(0, entitled_days + carried_over - used_days)
totalEntitled = entitled_days + carried_over
```

Trong UI, `carried_over` được gọi là **Thâm niên**.

### 6.3. Cách quỹ phép được tạo và cộng

`BalanceService`:

| Hàm | Việc làm | Bảng |
|---|---|---|
| `entitlementFor()` | Phép năm khởi tạo `1.0`; loại khác lấy `default_days` | `leave_types` |
| `ensureForUser()` | Tạo quỹ cho mọi loại active + `deduct_balance` | `leave_balances` |
| `firstOrCreateBalance()` | Tạo dòng quỹ nếu chưa có; phép năm giữ nguyên `carried_over` năm trước; loại khác chuyển tối đa `max_carry_over` | `leave_balances`, `settings` |
| `accrueMonthly()` | Cộng 1 ngày/tháng cho nhân sự active (trừ admin/HR); chống cộng trùng bằng `last_accrual_month`; nếu bỏ lỡ nhiều tháng thì cộng bù | `users`, `leave_balances`, `audit_logs` |
| `adjust()` | Cộng/trừ `entitled_days`, không cho âm | `leave_balances` |

Quy tắc quan trọng:

- Loại được `LeaveType::annual()` nhận diện bắt đầu từ **1 ngày**; `accrueMonthly()` cộng vào loại được truyền vào hàm, không tự chọn loại phép năm.
- Nếu job bị lỡ nhiều tháng, lần chạy sau cộng bù theo số tháng chênh lệch.
- `last_accrual_month` lưu dạng `Y-m`.
- Job bỏ qua tài khoản admin/HR.
- `carried_over` của phép năm **không reset** khi sang chu kỳ mới; chỉ `entitled_days` được khởi tạo lại.

Phép năm và nghỉ việc có lương dùng chung một loại phép duy nhất: `CL`. `LeaveType::annual()` nhận diện trực tiếp mã này, và job cộng một ngày phép `CL` mỗi tháng cho nhân sự đủ điều kiện. Migration `2026_12_14_135000_merge_annual_leave_types` hợp nhất loại AL/CL cũ: chuyển đơn sang CL và cộng gộp số dư cùng nhân sự/kỳ trước khi bỏ bản ghi AL. Migration này không thể tự rollback vì lịch sử hai loại đã được hợp nhất.

### 6.4. Trừ / hoàn quỹ

Do `ApprovalService` đảm nhiệm:

| Thời điểm | Hàm | Hành động |
|---|---|---|
| Gửi đơn | `submit()` → `deductLeaveBalance($requestable, true)` | Trừ `used_days`, đặt `balance_deducted = true`, bắt buộc đủ quỹ |
| Duyệt hoàn tất | `approve()` / `approveAll()` → `deductLeaveBalance()` | Chỉ trừ bù nếu đơn cũ chưa trừ (`balance_deducted = false`) |
| Từ chối | `reject()` → `refundLeaveBalance()` | Hoàn `used_days`, đặt `balance_deducted = false` |
| Huỷ | `cancel()` → `refundLeaveBalance()` | Hoàn quỹ |
| Sửa đơn | `updateLeaveRequest()` | Hoàn theo dữ liệu cũ, lưu dữ liệu mới, trừ lại |
| Xoá vĩnh viễn | `deleteLeaveRequest()` | Hoàn quỹ rồi xoá đơn + approvals |

Chỉ áp dụng khi:

- Là `LeaveRequest`;
- Loại đơn có `deduct_balance = true`;
- Đơn chưa được đánh dấu trừ quỹ.

Mọi lần trừ/hoàn đều ghi audit `balance.deduct` / `balance.refund` kèm tên nhân sự, số ngày, mã đơn, năm.

### 6.5. Duyệt thác nước

Trung tâm là `ApprovalService::buildChain(User $requester, string $type)`.

Luồng dựng chuỗi:

1. Đi ngược `manager_id` từ người gửi.
2. Bỏ qua quản lý không active, tránh trùng người.
3. Nếu gặp **director**:
   - Chỉ thêm nếu là quản lý trực tiếp đầu tiên và active.
   - Dừng chuỗi.
4. Nếu gặp **manager**: thêm rồi dừng.
5. HR trong chuỗi quản lý được **giữ riêng** cho bước chốt cuối (với đơn leave/OT và người gửi không phải HR).
6. Nếu chuỗi rỗng:
   - Ưu tiên một HR active;
   - Nếu không có, lấy director/admin active.
7. Luôn bảo đảm có bước HR cuối cùng (nếu người gửi không phải HR).

Kết quả là mảng `User`; `submit()` ghi:

- `leave_requests` / `overtime_requests`: `status = pending`, `current_step = 1`, `total_steps = count(chain)`.
- `approvals`: một dòng cho mỗi bước, `status = pending`, `approver_role` lưu slug.

Bước HR là **bước chung**: mọi tài khoản HR active đều thấy, nhận notification/mail và đều có thể duyệt thay nhau (`approvalRecipients()`).

### 6.6. Quy tắc duyệt

`ApprovalService::approve()`:

1. Khoá dòng approval (`lockForUpdate`).
2. Cho phép nếu:
   - Đúng `approver_id`; hoặc
   - Là HR hoặc admin (duyệt thay, lưu `acted_by`).
3. Kiểm tra đơn còn `pending` và đây đúng là bước đang chờ.
4. Đánh dấu bước hiện tại `approved`.
5. Nếu còn bước:
   - Cập nhật `current_step`;
   - Thông báo + mail cho người duyệt kế tiếp;
   - Thông báo người gửi.
6. Nếu là bước cuối:
   - Đơn `approved`, ghi `decided_at`;
   - Trừ bù quỹ nếu cần;
   - Thông báo + mail hoàn tất.

`reject()`:

- Đánh dấu bước hiện tại `rejected`;
- Các bước `pending` còn lại → `skipped`;
- Đơn `rejected`;
- Hoàn quỹ, hoàn lượt quên chấm công nếu có;
- Thông báo + mail kèm lý do.

`approveAll()`:

- **Admin**: duyệt toàn bộ các bước còn lại, kể cả HR, hoàn tất đơn.
- **Quản lý cấp cao nhất** (`isFinalManagementStep()`): duyệt toàn bộ bước quản lý còn lại nhưng **giữ bước HR**; nếu không có HR thì hoàn tất luôn.

`cancel()`:

- Chỉ người tạo;
- Chỉ đơn `pending` hoặc `approved` chưa bắt đầu;
- Hoàn quỹ, hoàn credit quên chấm công, skip các bước chờ;
- Thông báo người duyệt hiện tại.

### 6.7. Quên chấm công

- Mỗi user có `forgot_attendance_credits` (0 hoặc 1).
- Khi tạo đơn quên chấm công: `User::consumeForgotAttendanceCredit()` trừ nguyên tử.
- Khi đơn bị từ chối/huỷ/xoá trước khi duyệt xong: `restoreForgotAttendanceCredit()` đưa về tối đa 1.
- Job `leave:refill-forgot-attendance` đầu tháng đưa mọi người về 1 nếu chưa được refill trong tháng; chốt các giá trị > 1 về 1.

### 6.8. Đơn đi muộn/về sớm, công tác

`LeaveRequestController::prepareRequestData()` xử lý theo `leave_types.category`:

| Category | Trường bắt buộc | `total_days` | Ghi chú |
|---|---|---|---|
| `leave` | `start_date`, `end_date`, `day_type` | Tính theo `workingDays` | Chặn trùng đơn nghỉ |
| `late_early` | `start_date`, `start_time`, `end_time` | `0` | Lưu `duration_minutes`; giới hạn số đơn/tháng theo `default_days` |
| `business_trip` | `start_date`, `end_date`, `destination` | Tính theo `workingDays` | Nửa ngày chỉ trong cùng ngày; chặn trùng với đơn nghỉ/công tác |
| `forgot_attendance` | `start_date` (quá khứ ≤ 30 ngày), `attendance_side` | `0` | Chặn trùng đơn quên chấm công cùng ngày/side; giới hạn số đơn/tháng |

### 6.9. OT

`OvertimeRequestController::store()` + `LeaveCalculator`:

1. Ngày OT không được ở quá khứ.
2. Bắt buộc ảnh minh chứng (jpg/jpeg/png/webp, ≤ 5MB).
3. `detectOtType()`:
   - Có trong `holidays` → `holiday`;
   - Thứ 7/Chủ nhật → `weekend`;
   - Còn lại → `weekday`.
4. `otHours()`:
   - Tính theo phút;
   - Nếu giờ kết thúc nhỏ hơn giờ bắt đầu → coi là qua đêm, cộng 24h;
   - Tối đa 16 giờ/đơn.
5. Chặn trùng khung giờ với đơn OT `pending`/`approved`.
6. `multiplier` lấy từ `setting('ot_rate_*')` (mặc định 1.5 / 2.0 / 3.0).
7. Lưu đơn + gọi `ApprovalService::submit($ot, 'overtime')`.

---

## 7. LUỒNG REQUEST & ROUTE MAP

### 7.1. Middleware

- `web`: session, CSRF, cookie.
- `auth`: bắt buộc đăng nhập (trừ login).
- `EnsureAccountActive` (gắn toàn bộ web): nếu user bị khoá → logout, invalidate session, chuyển login `?locked=1`.
- `can:<permission>`: kiểm tra Gate theo `config/permissions.php`.
- `throttle:10,1`: giới hạn đăng nhập 10 lần/phút.

### 7.2. Bảng route → controller

| URL | Method | Controller@hàm | Quyền |
|---|---|---|---|
| `/` | GET | redirect theo `home_route_name()` | — |
| `/login` | GET | `AuthController@showLogin` | guest |
| `/login` | POST | `AuthController@login` | guest + throttle |
| `/logout` | POST | `AuthController@logout` | auth |
| `/dashboard` | GET | `DashboardController@index` | `dashboard.view` |
| `/leave` | GET | `LeaveRequestController@index` | `leave.view.own` |
| `/leave/create` | GET | `LeaveRequestController@create` | `leave.create` |
| `/leave` | POST | `LeaveRequestController@store` | `leave.create` |
| `/leave/{leave}` | GET | `LeaveRequestController@show` | auth + kiểm tra trong hàm |
| `/leave/{leave}/edit` | GET | `LeaveRequestController@edit` | auth + kiểm tra trong hàm |
| `/leave/{leave}` | PUT | `LeaveRequestController@update` | auth + kiểm tra trong hàm |
| `/leave/{leave}/cancel` | POST | `LeaveRequestController@cancel` | `leave.cancel.own` |
| `/leave/{leave}` | DELETE | `LeaveRequestController@destroy` | `leave.delete` |
| `/overtime` | GET | `OvertimeRequestController@index` | `ot.view.own` |
| `/overtime/create` | GET | `OvertimeRequestController@create` | `ot.create` |
| `/overtime` | POST | `OvertimeRequestController@store` | `ot.create` |
| `/overtime/{overtime}` | GET | `OvertimeRequestController@show` | auth + kiểm tra trong hàm |
| `/overtime/{overtime}/cancel` | POST | `OvertimeRequestController@cancel` | `ot.cancel.own` |
| `/overtime/{overtime}` | DELETE | `OvertimeRequestController@destroy` | `ot.delete` |
| `/approvals` | GET | `ApprovalController@index` | auth + kiểm tra quyền duyệt |
| `/approvals/{approval}/approve` | POST | `ApprovalController@approve` | auth + service kiểm tra |
| `/approvals/{approval}/reject` | POST | `ApprovalController@reject` | auth + service kiểm tra |
| `/approvals/{approval}/approve-all` | POST | `ApprovalController@approveAll` | auth + service kiểm tra |
| `/calendar` | GET | `CalendarController@index` | `calendar.view` |
| `/calendar/export` | GET | `CalendarController@export` | `calendar.view` |
| `/balances` | GET | `BalanceController@index` | `balance.view.own` |
| `/notifications` | GET | `NotificationController@index` | auth |
| `/notifications/{notification}/read` | POST | `NotificationController@markRead` | auth |
| `/notifications/read-all` | POST | `NotificationController@markAllRead` | auth |
| `/profile` | GET | `ProfileController@edit` | auth |
| `/profile` | PUT | `ProfileController@update` | auth |
| `/profile/password` | PUT | `ProfileController@updatePassword` | auth |
| `/reports` | GET | `ReportController@index` | `report.view` |
| `/reports/export` | GET | `ReportController@export` | `report.export` |
| `/reports/export-details` | GET | `ReportController@exportDetails` | `report.export` |

Nhóm `/admin` (name prefix `admin.`):

| URL | Method | Controller@hàm | Quyền |
|---|---|---|---|
| `/admin/users` | GET | `Admin\UserController@index` | `user.view` |
| `/admin/users/export` | GET | `Admin\UserController@exportCsv` | `user.view` |
| `/admin/users/create` | GET | `Admin\UserController@create` | `user.create` |
| `/admin/users` | POST | `Admin\UserController@store` | `user.create` |
| `/admin/users/import/template` | GET | `Admin\UserController@importTemplate` | `user.create` |
| `/admin/users/import` | POST | `Admin\UserController@import` | `user.create` |
| `/admin/users/import-managers/template` | GET | `Admin\UserController@importManagersTemplate` | `user.update` |
| `/admin/users/import-managers` | POST | `Admin\UserController@importManagers` | `user.update` |
| `/admin/users/managers` | GET | `Admin\UserController@managers` | `user.update` |
| `/admin/users/managers` | POST | `Admin\UserController@updateManagers` | `user.update` |
| `/admin/users/{user}/edit` | GET | `Admin\UserController@edit` | `user.update` |
| `/admin/users/{user}` | PUT | `Admin\UserController@update` | `user.update` |
| `/admin/users/{user}/toggle` | POST | `Admin\UserController@toggleStatus` | `user.toggle` |
| `/admin/users/{user}/reset-password` | POST | `Admin\UserController@resetPassword` | `user.reset_password` |
| `/admin/users/{user}` | DELETE | `Admin\UserController@destroy` | `user.delete` |
| `/admin/departments` | GET | `Admin\DepartmentController@index` | `department.view` |
| `/admin/departments/export` | GET | `Admin\DepartmentController@exportCsv` | `department.view` |
| `/admin/departments/create` | GET | `Admin\DepartmentController@create` | `department.create` |
| `/admin/departments` | POST | `Admin\DepartmentController@store` | `department.create` |
| `/admin/departments/{department}/edit` | GET | `Admin\DepartmentController@edit` | `department.update` |
| `/admin/departments/{department}` | PUT | `Admin\DepartmentController@update` | `department.update` |
| `/admin/departments/{department}/toggle` | POST | `Admin\DepartmentController@toggle` | `department.toggle` |
| `/admin/departments/{department}/move` | POST | `Admin\DepartmentController@move` | `department.update` |
| `/admin/departments/{department}` | DELETE | `Admin\DepartmentController@destroy` | `department.delete` |
| `/admin/leave-types` | GET | `Admin\LeaveTypeController@index` | `leavetype.view` |
| `/admin/leave-types/export` | GET | `Admin\LeaveTypeController@exportCsv` | `leavetype.view` |
| `/admin/leave-types/import-template` | GET | `Admin\LeaveTypeController@importTemplate` | `leavetype.create` |
| `/admin/leave-types/import` | POST | `Admin\LeaveTypeController@importCsv` | `leavetype.create` |
| `/admin/leave-types` | POST | `Admin\LeaveTypeController@store` | `leavetype.create` |
| `/admin/leave-types/{leaveType}` | PUT | `Admin\LeaveTypeController@update` | `leavetype.update` |
| `/admin/leave-types/{leaveType}/toggle` | POST | `Admin\LeaveTypeController@toggle` | `leavetype.toggle` |
| `/admin/leave-types/{leaveType}` | DELETE | `Admin\LeaveTypeController@destroy` | `leavetype.delete` |
| `/admin/holidays` | GET | `Admin\HolidayController@index` | `holiday.view` |
| `/admin/holidays/export` | GET | `Admin\HolidayController@exportCsv` | `holiday.view` |
| `/admin/holidays/import-template` | GET | `Admin\HolidayController@importTemplate` | `holiday.create` |
| `/admin/holidays/import` | POST | `Admin\HolidayController@importCsv` | `holiday.create` |
| `/admin/holidays` | POST | `Admin\HolidayController@store` | `holiday.create` |
| `/admin/holidays/{holiday}` | PUT | `Admin\HolidayController@update` | `holiday.update` |
| `/admin/holidays/{holiday}` | DELETE | `Admin\HolidayController@destroy` | `holiday.delete` |
| `/admin/balances` | GET | `Admin\BalanceController@index` | `balance.view.all` |
| `/admin/balances/export-csv` | GET | `Admin\BalanceController@exportCsv` | `balance.view.all` |
| `/admin/balances/import-template` | GET | `Admin\BalanceController@importTemplate` | `balance.update` |
| `/admin/balances/import` | POST | `Admin\BalanceController@importCsv` | `balance.update` |
| `/admin/balances/{user}` | POST | `Admin\BalanceController@update` | `balance.update` |
| `/admin/balances/{user}/adjust` | POST | `Admin\BalanceController@adjust` | `balance.adjust` |
| `/admin/roles` | GET | `Admin\RoleController@index` | `role.view` |
| `/admin/roles/export` | GET | `Admin\RoleController@exportCsv` | `role.view` |
| `/admin/roles/import-template` | GET | `Admin\RoleController@importTemplate` | `role.create` |
| `/admin/roles/import` | POST | `Admin\RoleController@importCsv` | `role.create` |
| `/admin/roles` | POST | `Admin\RoleController@store` | `role.create` |
| `/admin/roles/{role}` | PUT | `Admin\RoleController@update` | `role.update` |
| `/admin/roles/{role}/info` | PUT | `Admin\RoleController@updateInfo` | `role.update` |
| `/admin/roles/{role}` | DELETE | `Admin\RoleController@destroy` | `role.delete` |
| `/admin/settings` | GET | `Admin\SettingController@index` | `setting.view` |
| `/admin/settings` | PUT | `Admin\SettingController@update` | `setting.update` |
| `/admin/audit-logs` | GET | `Admin\AuditLogController@index` | `audit.view` |
| `/admin/audit-logs` | DELETE | `Admin\AuditLogController@clear` | `records.purge` |
| `/admin/audit-logs/{auditLog}` | DELETE | `Admin\AuditLogController@destroy` | `records.purge` |

---

## 8. CHI TIẾT TỪNG MODULE

## 8.1. `AuthController`

| Hàm | Việc làm | Service/DB | Kết quả |
|---|---|---|---|
| `showLogin()` | Nếu đã đăng nhập → về trang chủ theo quyền; ngược lại hiển thị form | `Department`, `Role`, `User` để lấy số liệu public | `auth.login` |
| `publicStats()` | Đếm phòng ban active cấp ≥ 2, số role, cấp sâu nhất, số nhân sự active (trừ admin/HR) | `departments`, `roles`, `users` | Mảng stats hoặc `null` nếu lỗi DB |
| `login()` | Validate email/password; `Auth::attempt` kèm `status = active`; nếu tài khoản bị khoá thì báo riêng; regenerate session; ghi audit; chuyển về `home_route_name()` | `users`, `sessions` | Redirect |
| `logout()` | Ghi audit `logout`; đăng xuất; invalidate session | `audit_logs` | Redirect login |

Ghi chú: audit login/logout có `module = auth`, bị ẩn khỏi màn hình Audit log.

## 8.2. `DashboardController@index`

Không có service riêng; truy vấn trực tiếp nhiều bảng để dựng dashboard.

| Khối dữ liệu | Bảng / hàm |
|---|---|
| Xác định phạm vi | `hasPermission('leave.view.all'/'ot.view.all')`, `User::teamIds()` |
| Đơn chờ duyệt | `leave_requests`, `overtime_requests` |
| Đang nghỉ hôm nay | `leave_requests` + `leave_types` category `leave` |
| Giờ OT tháng | `overtime_requests` status approved |
| Thẻ số liệu | `users`, `departments`, `leave_balances`, `leave_types` |
| Biểu đồ 6 tháng | `overtime_requests`, `leave_requests` |
| Tỷ trọng theo loại | `leave_requests` group by `leave_type_id` |
| Đơn chờ của tôi | `approvals` + `approvable` |
| Đơn gần đây | `leave_requests`, `overtime_requests` |
| Quỹ phép của tôi | `users.leaveBalance()` → `leave_balances` |
| Ngày lễ sắp tới | `holidays` |
| Thông báo | `app_notifications` |

Kết quả trả về `view('dashboard')`.

## 8.3. `LeaveRequestController`

| Hàm | Việc làm | Gọi service/DB | View/Redirect |
|---|---|---|---|
| `index()` | Danh sách đơn theo scope `mine`/`all`; thống kê trạng thái; lọc trạng thái, loại, tháng, phòng ban, từ khoá | `leave_requests`, `leave_types`, `departments` | `leave.index` |
| `create()` | Chuẩn bị form: loại đơn active phù hợp user, quỹ phép, người bàn giao cùng phòng, ngày lễ, chuỗi duyệt, số đơn tháng | `LeaveType::availableFor`, `User::leaveBalance`, `Holiday`, `ApprovalService::buildChain`, `monthlyUsage()` | `leave.create` |
| `edit()` | Như `create` nhưng cho đơn hiện tại; chặn nếu đơn đã xử lý | `authorizeEditScope`, `isLeaveEditable`, `buildChain`, `monthlyUsage` | `leave.create` |
| `update()` | Validate lại dữ liệu; lưu tệp mới nếu có; gọi service cập nhật (hoàn quỹ cũ → trừ quỹ mới); xoá tệp cũ; mail bàn giao nếu đổi người | `prepareRequestData`, `assertRequestWithinTypeLimits`, `AttachmentStorage::store`, `ApprovalService::updateLeaveRequest`, `mailHandover` | Redirect `leave.show` |
| `store()` | Xác định loại, chuẩn hoá dữ liệu, kiểm tra giới hạn, kiểm tra đủ quỹ, tiêu credit quên chấm công, sinh mã, lưu tệp, tạo đơn, gọi submit | `prepareRequestData`, `LeaveCalculator::workingDays`, `LeaveBalance`, `ApprovalService::submit`, `AttachmentStorage` | Redirect `leave.show` |
| `prepareRequestData()` | Hàm lõi chuẩn hoá/validate theo category; tính `total_days`; chặn trùng; validate bàn giao/tệp | `LeaveCalculator`, `LeaveRequest`, `User`, `ValidationException` | Mảng dữ liệu |
| `assertRequestWithinTypeLimits()` | Giới hạn số ngày/đơn theo `leave_types.default_days` | `leave_requests`, `leave_types` | Throw lỗi |
| `monthlyUsage()` | Đếm số đơn late_early/forgot_attendance trong tháng | `leave_requests` | Collection |
| `assertNoOverlap()` | Chặn trùng khoảng ngày với đơn pending/approved cùng nhóm | `leave_requests`, `leave_types` | Throw lỗi |
| `requestValidationMessages()` | Câu thông báo lỗi tiếng Việt | — | Mảng |
| `mailHandover()` | Gửi mail cho người nhận bàn giao nếu có email; lỗi mail chỉ log | `Mail`, `HandoverAssignedMail` | — |
| `show()` | Kiểm tra quyền xem; load quan hệ; tính `canApprove`, `canApproveAll`, `canCancel`, `canEdit` | `authorizeView`, `ApprovalService::canApproveAll` | `leave.show` |
| `cancel()` | Gọi service huỷ | `ApprovalService::cancel` | Back |
| `destroy()` | Xoá vĩnh viễn: hoàn quỹ, xoá approvals + đơn, xoá tệp, audit | `ApprovalService::deleteLeaveRequest`, `AttachmentStorage::path`, `AuditLogger` | Redirect `leave.index` |
| `canEditLeave()` | Điều kiện hiển thị nút sửa: đơn pending chưa duyệt bước nào; `leave.edit.all` sửa được đơn của người khác, còn `leave.edit` chỉ sửa đơn của mình | `isLeaveEditable`, `approvals` | Bool |
| `authorizeEditScope()` | Chặn sửa đơn của người khác nếu thiếu `leave.edit.all` | `hasPermission` | Abort 403 |
| `isLeaveEditable()` | `status = pending` và chưa có approval nào khác `pending` | `approvals` | Bool |
| `authorizeView()` | Chủ đơn, người có `leave.view.all`, người từng là approver, HR của bước HR, hoặc quản lý có nhân viên trong `teamIds()` | `approvals`, `User::teamIds` | Abort 403 |

## 8.4. `OvertimeRequestController`

| Hàm | Việc làm | Gọi service/DB | View/Redirect |
|---|---|---|---|
| `index()` | Danh sách OT theo scope; thống kê trạng thái, tổng giờ approved; lọc | `overtime_requests`, `departments` | `overtime.index` |
| `create()` | Chuẩn bị ngày lễ, hệ số OT từ settings, loại OT mặc định, chuỗi duyệt | `Holiday`, `setting()`, `LeaveCalculator::detectOtType`, `ApprovalService::buildChain` | `overtime.create` |
| `store()` | Validate; tự nhận loại OT; tính giờ; chặn > 16h/trùng giờ; lưu ảnh; tạo đơn; submit | `LeaveCalculator::detectOtType/otHours/otRate`, `AttachmentStorage`, `ApprovalService::submit` | Redirect `overtime.show` |
| `show()` | Kiểm tra quyền xem; tính nút duyệt/huỷ | `authorizeView`, `ApprovalService::canApproveAll` | `overtime.show` |
| `cancel()` | Huỷ qua service | `ApprovalService::cancel` | Back |
| `destroy()` | Xoá đơn + approvals + ảnh; audit | `DB::transaction`, `AttachmentStorage`, `AuditLogger` | Redirect `overtime.index` |
| `authorizeView()` | Chủ đơn, `ot.view.all`, approver, HR bước HR, quản lý của chủ đơn | `approvals`, `User::teamIds` | Abort 403 |

## 8.5. `ApprovalController`

| Hàm | Việc làm | Gọi service/DB | View/Redirect |
|---|---|---|---|
| `index()` | Lấy approval `pending`; HR/admin thấy toàn bộ, vai trò khác chỉ thấy bước hiện tại được phân công; lọc theo đơn còn pending + đúng `current_step`; phân trang thủ công; thống kê hôm nay + lịch sử 8 dòng | `approvals`, `leave_requests`, `overtime_requests` | `approvals.index` |
| `approve()` | Kiểm tra quyền duyệt loại đơn; validate note; gọi service | `ApprovalService::approve` | Back |
| `reject()` | Bắt buộc lý do ≥ 5 ký tự; gọi service | `ApprovalService::reject` | Back |
| `approveAll()` | Kiểm tra `canApproveAll`; gọi service | `ApprovalService::canApproveAll/approveAll` | Back |
| `authorizeAction()` | Kiểm tra `leave.approve` hoặc `ot.approve` theo loại đơn | — | Abort 403 |

## 8.6. `CalendarController`

| Hàm | Việc làm | Gọi service/DB | View/File |
|---|---|---|---|
| `index()` | Dựng lưới tháng từ Thứ 2 đến Chủ nhật; lấy đơn approved (và đơn pending của chính mình), OT approved, ngày lễ; gắn sự kiện vào từng ngày | `leave_requests`, `overtime_requests`, `holidays` | `calendar.index` |
| `export()` | Xuất Excel bảng theo dõi nghỉ phép: nhân sự × ngày, tổng ngày, chi tiết mã, ký hiệu loại phép | `leave_requests`, `holidays`, `users`, `LeaveType`, PhpSpreadsheet | File `.xlsx` |
| `leaveDayAmount()` | Tính số ngày của một đơn trong một ngày cụ thể (T7/CN/lễ/nửa ngày) | — | Float |

## 8.7. `BalanceController` (người dùng)

`index()`:

- Năm mặc định `LeaveBalance::cycleYear()`; giới hạn năm hợp lệ.
- Lấy loại active + `deduct_balance`.
- Với mỗi loại: `$user->leaveBalance($typeId, $year)` → bảng `leave_balances`.
- Tính `base`, `seniority`, `entitled`, `used`, `remaining`.
- Lấy lịch sử đơn approved trong năm + thống kê sử dụng theo loại.
- Trả `view('balances.index')`.

Không gọi service; toàn bộ đọc DB qua model.

## 8.8. `NotificationController`

| Hàm | Việc làm | DB |
|---|---|---|
| `index()` | Danh sách thông báo của user, phân trang 15, đếm chưa đọc | `app_notifications` |
| `markRead()` | Chặn nếu không phải chủ thông báo; đánh dấu đã đọc; chuyển tới `link` nếu có | `app_notifications` |
| `markAllRead()` | Đánh dấu tất cả chưa đọc của user | `app_notifications` |

## 8.9. `ProfileController`

| Hàm | Việc làm | DB/Audit |
|---|---|---|
| `edit()` | Hiển thị hồ sơ | — |
| `update()` | Validate name/email/phone/ngày sinh/địa chỉ; cập nhật; audit | `users`, `audit_logs` |
| `updatePassword()` | Kiểm tra mật khẩu hiện tại; đổi mật khẩu; audit | `users`, `audit_logs` |

## 8.10. `ReportController`

| Hàm | Việc làm | Gọi hàm/DB | Kết quả |
|---|---|---|---|
| `index()` | Áp filter → query đơn → tổng hợp → phân trang | `filters`, `buildQuery`, `summarize`, `monthlyBreakdown`, `departmentBreakdown`, `typeBreakdown`; bảng `leave_requests`, `overtime_requests`, `users`, `departments` | `reports.index` |
| `export()` | Xuất Excel nhiều section + biểu đồ + sheet lịch nghỉ | Các hàm tổng hợp trên + `addBarChart`, `appendLeaveRosterSheet`, PhpSpreadsheet | File `.xlsx` |
| `exportDetails()` | Xuất danh sách chi tiết đơn theo filter | `buildQuery`, `detailHeaders`, `detailValues` | File `.xlsx` |
| `appendLeaveRosterSheet()` | Thêm sheet "Lịch nghỉ năm" theo nhân sự × tháng | `users`, `leave_requests`, `leave_balances` | — |
| `scopedUserIds()` | Giới hạn nhân sự theo quyền của người xuất | `users`, `teamIds` | Mảng/null |
| `addBarChart()` | Tạo bar chart trong Excel | PhpSpreadsheet | — |
| `filters()` | Chuẩn hoá tab/năm/tháng/phòng ban/loại/trạng thái/từ khoá | `Request` | Mảng |
| `buildQuery()` | Query đơn theo tab + filter + phạm vi quyền | `leave_requests` / `overtime_requests` | Builder |
| `summarize()` | Tổng đơn, pending, approved, rejected, tổng ngày/giờ | Collection | Mảng |
| `monthlyBreakdown()` | Nhóm theo 12 tháng | Collection | Mảng labels/values |
| `departmentBreakdown()` | Nhóm theo phòng ban | Collection | Mảng |
| `typeBreakdown()` | Nhóm theo loại nghỉ | Collection | Mảng |

## 8.11. `Admin\UserController`

| Hàm | Việc làm | Service/DB | View/Redirect |
|---|---|---|---|
| `index()` | Danh sách nhân sự theo phạm vi; thống kê; lọc; phân trang | `staffScope`, `applyStaffFilters`, `users`, `roles`, `departments` | `admin.users.index` |
| `exportCsv()` | Xuất Excel danh sách nhân sự (loại admin/HR) | `ExcelFile::export` | File |
| `staffScope()` | Admin thấy tất cả; người khác không thấy role admin | `users` | Builder |
| `applyStaffFilters()` | Lọc q/phòng ban/vai trò/trạng thái | `users` | Builder |
| `create()` | Form tạo; role được phép gán; phòng ban active; pool quản lý; mã kế tiếp | `assignableRoles`, `managerPool`, `nextEmployeeCode` | `admin.users.create` |
| `store()` | Validate; tự sinh mã nếu trống; kiểm tra quản lý active; tạo user; khởi tạo quỹ; audit | `BalanceService::ensureForUser`, `users`, `audit_logs` | Redirect index |
| `import()` | Đọc Excel/CSV; map cột; validate từng dòng; tạo user với email tự sinh, mật khẩu mặc định; khởi tạo quỹ; audit; trả lỗi theo dòng | `users`, `BalanceService::ensureForUser`, `ExcelFile/CsvFile`, `audit_logs` | Redirect index + `import_errors` |
| `importTemplate()` | Tạo file mẫu có dropdown vai trò/phòng ban, định dạng ngày | PhpSpreadsheet | File |
| `importManagersTemplate()` | File mẫu 3 cột Nhân sự / Phòng ban / Quản lý trực tiếp; dropdown, sheet hướng dẫn | `users`, `departments`, PhpSpreadsheet | File |
| `importManagers()` | Import hàng loạt quản lý; tìm user theo label/mã/email/tên; chặn tự quản lý, cấp dưới, admin/HR, inactive; cập nhật `manager_id`; audit | `users`, `teamIds`, `audit_logs` | Redirect index |
| `managers()` | Màn hình gán quản lý hàng loạt | `managerAssignableUsers`, `users` | `admin.users.managers` |
| `updateManagers()` | Validate toàn bộ đề xuất; chặn vòng lặp chuỗi quản lý; cập nhật; audit | `users`, `audit_logs` | Redirect |
| `edit()` | Form sửa; chặn tài khoản protected của người khác | `assignableRoles`, `managerPool` | `admin.users.edit` |
| `update()` | Validate; chặn tự khoá; chặn vòng lặp manager; cập nhật; audit | `users`, `audit_logs` | Redirect index |
| `toggleStatus()` | Chặn protected, tự khoá, khoá admin cuối cùng; đổi `status`; audit | `users`, `audit_logs` | Back |
| `destroy()` | Chặn protected/tự xoá/admin cuối; chặn nếu đã có đơn hoặc từng duyệt; gỡ khỏi manager phòng ban; xoá; audit | `users`, `departments`, `audit_logs` | Back |
| `resetPassword()` | Chặn protected; validate; cập nhật mật khẩu; audit | `users`, `audit_logs` | Back |
| `assignableRoles()` | Admin gán mọi role; người khác không được gán admin | `roles` | Collection |
| `authorizeTarget()` | Chỉ admin thao tác trên tài khoản admin | — | Abort 403 |
| `generateImportEmail()` | Sinh email từ tên, đảm bảo không trùng | `users` | String |
| `nextEmployeeCode()` | Sinh mã nhân viên kế tiếp | `users` | String |

## 8.12. `Admin\DepartmentController`

| Hàm | Việc làm | DB | View/File |
|---|---|---|---|
| `index()` | Lấy toàn bộ phòng ban, đếm user (trừ admin/HR); dựng cây; lọc keyword/trạng thái giữ nguyên cấp trên; tính tổng user cả cây con | `departments`, `users` | `admin.departments.index` |
| `move()` | Đổi `sort_order` với phòng ban liền kề cùng cấp trong transaction; audit | `departments`, `audit_logs` | Back |
| `exportCsv()` | Xuất Excel cây phòng ban | `departments`, `users`, `ExcelFile` | File |
| `create()` | Form tạo; parent active; manager pool | `departments`, `users` | `admin.departments.create` |
| `store()` | Validate; tự tính `level = parent.level + 1`; tạo; audit | `departments`, `audit_logs` | Redirect index |
| `edit()` | Form sửa; loại chính nó và hậu duệ khỏi parent | `departments` | `admin.departments.edit` |
| `update()` | Chặn parent là chính nó/hậu duệ; cập nhật level; tính lại level toàn cây con; audit | `departments`, `audit_logs` | Redirect index |
| `toggle()` | Không cho ngưng nếu còn phòng con active hoặc user active; đổi `active`; audit | `departments`, `users`, `audit_logs` | Back |
| `destroy()` | Chặn nếu còn phòng con hoặc user; xoá; audit | `departments`, `users`, `audit_logs` | Back |
| `validateData()` | Validate code unique, parent tồn tại, manager active và không phải admin/HR | `departments`, `users` | Mảng |
| `recalculateLevels()` | Đệ quy cập nhật level cây con | `departments` | — |
| `buildTree()/buildNestedTree()` | Dựng cây phẳng/lồng nhau cho view/export | — | Mảng |
| `visibleDepartmentIds()` | Khi lọc, giữ toàn bộ tổ tiên để cây không đứt nhánh | — | Mảng/null |
| `collectSubtreeUsers()` | Cộng dồn số user cả cây con | — | Int |

## 8.13. `Admin\LeaveTypeController`

| Hàm | Việc làm | DB | View/File |
|---|---|---|---|
| `index()` | Danh sách loại nghỉ + số đơn; hỗ trợ `?edit=` | `leave_types`, `leave_requests` | `admin.leave-types.index` |
| `store()` | Validate; tạo; audit | `leave_types`, `audit_logs` | Redirect |
| `update()` | Validate; cập nhật; audit | `leave_types`, `audit_logs` | Redirect |
| `toggle()` | Đổi `active`; audit | `leave_types`, `audit_logs` | Back |
| `destroy()` | Chặn nếu đã phát sinh đơn; xoá; audit | `leave_types`, `leave_requests`, `audit_logs` | Back |
| `exportCsv()` | Xuất Excel danh mục | `leave_types`, `ExcelFile` | File |
| `importTemplate()` | File mẫu | PhpSpreadsheet | File |
| `importCsv()` | Đọc file; map cột theo alias; validate mã/tên/category/màu/số ngày/bool; tạo hoặc cập nhật theo `code`; audit; trả lỗi dòng | `leave_types`, `ExcelFile/CsvFile`, `audit_logs` | Redirect |
| `categoryFromLabel()` | Map nhãn tiếng Việt → category | — | String/null |
| `validated()` | Rule dùng chung store/update | — | Mảng |

## 8.14. `Admin\HolidayController`

| Hàm | Việc làm | DB | View/File |
|---|---|---|---|
| `index()` | Ngày lễ theo năm; hỗ trợ `?edit=` | `holidays` | `admin.holidays.index` |
| `store()` | Validate ngày unique; tạo; audit | `holidays`, `audit_logs` | Redirect |
| `update()` | Validate; cập nhật; audit | `holidays`, `audit_logs` | Redirect |
| `destroy()` | Xoá; audit | `holidays`, `audit_logs` | Back |
| `exportCsv()` | Xuất Excel | `holidays`, `ExcelFile` | File |
| `importTemplate()` | File mẫu | PhpSpreadsheet | File |
| `importCsv()` | Đọc file; parse ngày; tạo/cập nhật theo `holiday_date`; audit; trả lỗi dòng | `holidays`, `CsvFile::date`, `audit_logs` | Redirect |

## 8.15. `Admin\BalanceController`

| Hàm | Việc làm | Service/DB | View/File |
|---|---|---|---|
| `index()` | Tổng hợp quỹ theo năm/loại; join `leave_balances`; lọc/sắp xếp; tính summary (base, thâm niên, đã dùng, còn lại, % sử dụng, sắp hết, chưa khởi tạo); lọc trạng thái quỹ; phân trang | `users`, `leave_balances`, `leave_types`, `departments` | `admin.balances.index` |
| `update()` | Sửa trực tiếp `entitled_days`, `carried_over`, `used_days`, `note`; so sánh trước/sau; audit chi tiết | `LeaveBalance::updateOrCreate`, `leave_types`, `audit_logs` | Back |
| `adjust()` | Cộng/trừ nhanh qua service; chặn kết quả âm; audit; tạo thông báo cho nhân sự | `BalanceService::adjust`, `app_notifications`, `audit_logs` | Back |
| `importTemplate()` | File mẫu liệt kê toàn bộ nhân sự active (trừ admin/HR) với cột Được hưởng/Thâm niên trống | `users`, `departments`, PhpSpreadsheet | File |
| `exportCsv()` | Xuất Excel quỹ phép theo năm/loại | `users`, `leave_balances`, `ExcelFile` | File |
| `importCsv()` | Import phép năm: tìm user theo mã/email; đọc Được hưởng/Thâm niên; tạo/cập nhật; bỏ qua dòng trống; audit | `users`, `leave_balances`, `CsvFile`, `audit_logs` | Redirect |
| `resolveYear()` | Chuẩn hoá năm hợp lệ | `LeaveBalance::cycleYear` | Int |
| `resolveSelection()` | Chọn loại phép đang xem | `leave_types` | Mảng |
| `activeUsersQuery()` | Query nhân sự active (trừ admin/HR) + lọc | `users`, `departments` | Builder |

## 8.16. `Admin\RoleController`

| Hàm | Việc làm | DB | View/File |
|---|---|---|---|
| `index()` | Danh sách role + quyền + số user; nhóm quyền từ config; role admin không cho sửa | `roles`, `permissions`, `permission_role`, `users` | `admin.roles.index` |
| `store()` | Validate tên unique; tạo slug duy nhất; sync quyền; audit | `roles`, `permissions`, `audit_logs` | Redirect |
| `update()` | Chặn role admin; sync lại toàn bộ quyền; audit | `roles`, `permissions`, `audit_logs` | Redirect |
| `updateInfo()` | Chặn role admin; đổi tên/mô tả; audit | `roles`, `audit_logs` | Redirect |
| `destroy()` | Chặn role admin hoặc role còn user; xoá; audit | `roles`, `users`, `audit_logs` | Back |
| `exportCsv()` | Xuất Excel role + danh sách quyền | `roles`, `permissions`, `ExcelFile` | File |
| `importTemplate()` | File mẫu | PhpSpreadsheet | File |
| `importCsv()` | Import role: tìm theo slug/tên; bỏ qua admin; validate quyền; tạo/cập nhật; sync quyền; audit | `roles`, `permissions`, `audit_logs` | Redirect |
| `uniqueSlug()` | Sinh slug không trùng, tránh `admin` | `roles` | String |

## 8.17. `Admin\SettingController`

- `$fields` khai báo 3 nhóm cấu hình:
  - Thông tin công ty: tên, địa chỉ, hotline, email.
  - Chính sách nghỉ: giờ làm, phép năm mặc định, số ngày chuyển năm tối đa.
  - Hệ số OT: weekday/weekend/holiday.
- `index()`: đọc toàn bộ `settings`, key theo `key`, trả `admin.settings.index`.
- `update()`:
  1. Sinh rule validate từ `$fields`.
  2. `Setting::updateOrCreate` từng key.
  3. `Cache::forget('app_settings')`.
  4. Audit `settings.update`.
  5. Redirect back.

Helper `setting($key, $default)` đọc cache `app_settings`; nếu lỗi DB trả default.

## 8.18. `Admin\AuditLogController`

| Hàm | Việc làm | DB |
|---|---|---|
| `index()` | Danh sách audit, **loại module `auth`**; lọc module/người thực hiện/từ khoá/khoảng ngày; lấy danh sách module và actor | `audit_logs`, `users` |
| `destroy()` | Xoá một dòng | `audit_logs` |
| `clear()` | Xoá toàn bộ | `audit_logs` |

---

## 9. CÁC SERVICE CHI TIẾT

## 9.1. `ApprovalService`

| Hàm | Public/Protected | Việc làm | Bảng |
|---|---|---|---|
| `buildChain()` | public | Dựng chuỗi duyệt thác nước | `users`, `roles` |
| `submit()` | public | Ghi steps, trừ quỹ, notification, audit, mail | `approvals`, `leave_requests`/`overtime_requests`, `leave_balances`, `app_notifications`, `audit_logs` |
| `approve()` | public | Duyệt một bước hoặc hoàn tất | `approvals`, đơn, `leave_balances`, `app_notifications`, `audit_logs` |
| `reject()` | public | Từ chối, skip bước còn lại, hoàn quỹ/credit | như trên |
| `canApproveAll()` | public | Điều kiện nút duyệt toàn bộ | `approvals` |
| `approveAll()` | public | Duyệt nhiều bước (vai trò có `approval.override`) | `approvals`, đơn, `leave_balances`, `app_notifications`, `audit_logs` |
| `cancel()` | public | Huỷ đơn, hoàn quỹ, skip bước | đơn, `approvals`, `leave_balances`, `app_notifications`, `audit_logs` |
| `deleteLeaveRequest()` | public | Hoàn quỹ + xoá đơn/approvals | `leave_requests`, `approvals`, `leave_balances` |
| `updateLeaveRequest()` | public | Hoàn quỹ cũ, lưu mới, xử lý credit, trừ lại | `leave_requests`, `leave_balances` |
| `deductLeaveBalance()` | protected | Trừ `used_days`, audit | `leave_balances`, `audit_logs` |
| `refundLeaveBalance()` | protected | Hoàn `used_days`, audit | `leave_balances`, `audit_logs` |
| `restoreForgotAttendanceCredit()` | protected | Trả credit quên chấm công | `users` |
| `isForgotAttendanceRequest()` | protected | Kiểm tra category | `leave_types` |
| `approvalRecipients()` | protected | Nếu bước HR → tất cả HR active; ngược lại một người | `users` |
| `sendApprovalPendingEmails()` | protected | Gửi mail cho người duyệt kế tiếp; lỗi chỉ log | Mail |
| `sendStatusEmail()` | protected | Gửi mail trạng thái cho người gửi | Mail |
| `notify()` | protected | Tạo thông báo trong app | `app_notifications` |

## 9.2. `BalanceService`

| Hàm | Việc làm | Bảng |
|---|---|---|
| `entitlementFor()` | Số ngày khởi tạo | `leave_types` |
| `ensureForUser()` | Tạo quỹ cho mọi loại cần theo dõi | `leave_balances`, `leave_types` |
| `firstOrCreateBalance()` | Tạo nếu chưa có + chuyển thâm niên | `leave_balances`, `settings` |
| `accrueMonthly()` | Cộng 1 ngày/tháng, chống trùng, cộng bù, audit | `users`, `leave_balances`, `audit_logs` |
| `adjust()` | Cộng/trừ `entitled_days`, chặn âm | `leave_balances` |

## 9.3. `LeaveCalculator`

| Hàm | Việc làm | Bảng |
|---|---|---|
| `workingDays()` | Đếm ngày công theo lịch + nửa ngày | `holidays` |
| `holidayDates()` | Danh sách ngày lễ trong khoảng | `holidays` |
| `dayWeight()` | Trọng số một ngày | — |
| `isHoliday()` | Ngày có phải lễ | `holidays` |
| `detectOtType()` | Phân loại OT | `holidays` |
| `otRate()` | Hệ số OT từ settings | `settings` |
| `otHours()` | Số giờ, hỗ trợ qua đêm | — |
| `workingDaysInMonth()` | Tổng ngày công trong tháng | `holidays` |

## 9.4. `AttachmentStorage`

- `store(UploadedFile, module, code, owner)`:
  - Thư mục: `uploads/attachments/{module}/{code}-{slug(owner)}/`.
  - Tên file: `YmdHis_{random8}.{ext}`.
  - Trả đường dẫn tương đối bắt đầu bằng `uploads/...`.
- `path(relative)`: đổi đường dẫn tương đối sang tuyệt đối trong `public/uploads`.
- Dùng chung cho đơn nghỉ (`module = leave`) và OT (`module = overtime`).

## 9.5. `AuditLogger`

`AuditLogger::log($action, $module, $description, ?Model $subject, array $meta)`:

- Ghi `user_id` (Auth::id), `action`, `module`, `description`;
- Nếu có subject: `subject_type` (morph class), `subject_id`;
- Ghi IP, user agent (cắt 250 ký tự), `meta`;
- Bọc `try/catch`: lỗi audit **không làm hỏng nghiệp vụ**, chỉ `report($e)`.

---

## 10. JOB ĐỊNH KỲ

Khai báo tại `routes/console.php`:

```php
Schedule::command('leave:accrue-annual')
    ->dailyAt('00:05')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('leave:refill-forgot-attendance')
    ->dailyAt('00:10')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
```

### 10.1. `leave:accrue-annual`

File: `app/Console/Commands/AccrueAnnualLeave.php`

1. Tìm `LeaveType` code `CL`, active, `deduct_balance = true`.
2. Nhận option `--month=Y-m` hoặc tháng hiện tại.
3. Gọi `BalanceService::accrueMonthly($type, $month)`.
4. In số nhân sự đã cộng.

Lệnh cộng đúng loại phép năm duy nhất `CL`; các loại khác không bị cộng dồn bởi job này.

### 10.2. `leave:refill-forgot-attendance`

File: `app/Console/Commands/RefillForgotAttendance.php`

1. Chốt mọi `forgot_attendance_credits > 1` về 1.
2. Với user chưa refill trong tháng hiện tại: đặt credit = 1, cập nhật `forgot_attendance_refilled_at`.
3. In số người đã xử lý.

### 10.3. Lưu ý vận hành quan trọng

Laravel **không tự chạy scheduler**. Trên XAMPP local, nếu không có:

- `php artisan schedule:work` đang chạy, hoặc
- Windows Task Scheduler gọi `php artisan schedule:run` mỗi phút,

thì 2 job trên sẽ **không chạy**, dù đã khai báo. Hệ quả: quỹ phép không tự cộng, credit quên chấm công không tự refill.

Trạng thái trên máy đã đối chiếu ngày 14/12/2026: Windows Task Scheduler có task `LeaveOTSystem-Laravel-Scheduler` nhưng đang Disabled; vì vậy scheduler không tự chạy trên máy này.

Kiểm tra dấu vết job cộng phép:

```sql
SELECT * FROM audit_logs WHERE action = 'balance.accrue' ORDER BY id DESC;
SELECT user_id, year, last_accrual_month FROM leave_balances;
```

Nếu `last_accrual_month` toàn `NULL` và không có audit `balance.accrue` → scheduler chưa từng chạy.

### 10.4. Command khác

`admin:fallback` (`EnsureFallbackAdmin`) tạo/cập nhật admin dự phòng từ biến môi trường `FALLBACK_ADMIN_*`. Command này **không nằm trong schedule**. Lưu ý: mã hiện còn gán trường `active` không thuộc bảng `users` hiện tại; chỉ chạy khi đã rà lại cấu hình.

---

## 11. THÔNG BÁO, EMAIL, AUDIT

### 11.1. Thông báo trong ứng dụng

- Tạo qua `ApprovalService::notify()` → `app_notifications`.
- Chuông trên layout đọc qua view composer `layouts.app`:
  - đếm chưa đọc;
  - 5 thông báo mới nhất;
  - số đơn chờ duyệt (`pendingApprovalCount`).
- `User::pendingApprovalCount()` đếm approval `pending` của user; nếu là HR thì cộng thêm mọi bước HR.

### 11.2. Email

| Mailable | Khi nào | Người nhận |
|---|---|---|
| `ApprovalPendingMail` | Gửi đơn / chuyển bước / duyệt toàn bộ đến HR | Người duyệt kế tiếp; nếu bước HR → mọi HR active |
| `RequestStatusMail` | submitted / progressed / completed / rejected / to_hr | Người gửi đơn |
| `HandoverAssignedMail` | Tạo/sửa đơn có người bàn giao | Người nhận bàn giao |

Tất cả gửi **đồng bộ** trong request (không queue). Lỗi gửi mail được bắt và ghi log warning, không rollback nghiệp vụ.

### 11.3. Audit log

Các action tiêu biểu:

| Action | Module | Khi nào |
|---|---|---|
| `login`, `logout` | `auth` | Đăng nhập/đăng xuất (ẩn UI) |
| `submit` | `leave` / `overtime` | Gửi đơn |
| `approve_step`, `approve_final` | morph class | Duyệt từng bước / bước cuối |
| `approve_all` | morph class | Duyệt toàn bộ |
| `reject` | morph class | Từ chối |
| `cancel` | morph class | Huỷ |
| `leave.delete`, `overtime.delete` | `leave` / `overtime` | Xoá vĩnh viễn |
| `balance.deduct`, `balance.refund`, `balance.accrue`, `balance.update`, `balance.adjust`, `balance.import` | `balances` | Mọi biến động quỹ |
| `user.*`, `department.*`, `leavetype.*`, `holiday.*`, `role.*`, `settings.update` | module tương ứng | CRUD quản trị |

Màn hình audit **luôn loại `module = auth`**, đúng yêu cầu chỉ xem thao tác nghiệp vụ.

---

## 12. CƠ CHẾ IMPORT/EXPORT

### 12.1. Xuất Excel

Dùng chung `ExcelFile::export()`:

- Dòng 1: tiêu đề (merge), nếu có.
- Dòng 2 (hoặc 1 nếu không tiêu đề): header navy, chữ trắng, border.
- Dữ liệu từ dòng tiếp theo, border mảnh, auto filter, freeze pane, khổ ngang.
- Tự tính độ rộng cột (10–48).
- Tên sheet làm sạch ký tự cấm, tối đa 31 ký tự.

`ExcelFile::template()` giống export nhưng **không có dòng tiêu đề**, header ở dòng 1 để importer đọc trực tiếp.

### 12.2. Đọc file import

`ExcelFile::read()`:

- `.xlsx` → `XlsxReader`;
- `.xls` → `XlsReader`;
- còn lại → `CsvFile::read()`.

`CsvFile` hỗ trợ:

- BOM UTF-8, UTF-16LE/BE, Windows-1258/1252;
- Chuẩn hoá tiếng Việt có/không dấu (`normalize`);
- `number()` xử lý dấu phẩy/chấm;
- `bool()` nhận `có/không/1/0/active/inactive...`;
- `date()` nhận `d/m/Y`, `d-m-Y`, `Y-m-d`, `d.m.Y`, `m/d/Y`, `d/m/y` và **chặn ngày tràn** (31/02);
- `cell()` chống CSV injection khi xuất.

### 12.3. Nguyên tắc importer

Các importer (`User`, `Role`, `LeaveType`, `Holiday`, `Balance`) đều:

1. Tìm dòng header đầu tiên không rỗng.
2. Map cột theo alias tiếng Việt/Anh.
3. Kiểm tra cột bắt buộc.
4. Dòng trống → bỏ qua.
5. Lỗi từng dòng → gom vào `import_errors`, vẫn import các dòng hợp lệ.
6. Ghi audit tóm tắt `created/updated/skipped/errors`.
7. Redirect back kèm flash success/error.

---

## 13. HELPER & QUY ƯỚC HIỂN THỊ

`app/Support/helpers.php`:

| Helper | Việc làm |
|---|---|
| `setting($key, $default)` | Đọc settings qua cache `app_settings` |
| `current_filters($keys)` | Giữ query filter khi redirect |
| `home_route_name($user)` | Chọn trang chủ theo quyền đầu tiên |
| `initials($name)` | Tạo chữ viết tắt |
| `vn_date($date, $format)` | Format ngày, lỗi trả `—` |
| `status_meta($status)` | Nhãn + tone trạng thái đơn |
| `ot_type_meta($type)` | Nhãn + tone loại OT |
| `role_tone($slug)` | Tone màu role |
| `working_day_label($dayType)` | Nhãn loại ngày nghỉ |
| `hours_label()`, `days_label()`, `minutes_label()` | Format số |
| `attendance_side_label()` | Nhãn quên chấm công |

Quy ước trạng thái đơn: `pending` → Chờ duyệt; `approved` → Đã duyệt; `rejected` → Từ chối; `cancelled` → Đã huỷ.

---

## 14. KIỂM THỬ & KIỂM TRA NHANH

Chạy test:

```bash
C:/xampp/php/php.exe artisan test
```

Một số nhóm test hiện có:

- `tests/Feature/UserManagerImportTest.php`: import quản lý trực tiếp, gồm cột phòng ban tham khảo.
- Các test feature cho leave/OT/approval/balance/admin.

Kiểm tra route + quyền:

```bash
C:/xampp/php/php.exe artisan route:list
```

Xoá cache sau khi sửa config/view/route:

```bash
C:/xampp/php/php.exe artisan optimize:clear
```

---

## 15. CÁC ĐIỂM CẦN LƯU Ý / LỖI TIỀM ẨN

1. **Scheduler không tự chạy trên XAMPP**: xem mục 10.3. Đây là nguyên nhân phổ biến nhất khiến quỹ phép "không tự cộng".
2. **Duyệt bước HR là bước chung**: bất kỳ HR active nào cũng duyệt được, không cố định `approver_id`. UI và service đều xử lý, nhưng khi viết báo cáo cần hiểu điều này.
3. **Duyệt thay**: HR/admin có thể duyệt ngoài người được phân công; `approvals.approver_id` vẫn giữ người được phân công, người thực tế lưu ở `acted_by`. Vai trò khác chỉ xử lý bước đang đến lượt. Màn hình timeline dùng `actor`.
4. **Trừ quỹ khi gửi đơn**: đơn mới bị trừ ngay lúc submit, không chờ duyệt. Vì vậy từ chối/huỷ phải hoàn quỹ. Đơn cũ trước thay đổi có thể `balance_deducted = false`; service có bước trừ bù khi duyệt xong.
5. **Phép năm bắt đầu từ 1 ngày**: không phải `default_days`; `default_days` của loại phép năm chỉ dùng làm giới hạn/hiển thị tùy chỗ.
6. **Thâm niên (`carried_over`) không reset** với phép năm; chỉ reset ngày được hưởng.
7. **`carried_over` của loại khác** bị giới hạn bởi `max_carry_over` khi tạo quỹ năm mới.
8. **File import ngày**: Carbon `hasFormat` không strict; `CsvFile::date()` đã kiểm tra format trả về để chặn ngày tràn. Nếu viết importer mới, phải dùng `CsvFile::date()`.
9. **Xoá user**: chặn nếu đã có đơn hoặc từng tham gia duyệt. Nên khoá thay vì xoá.
10. **Xoá phòng ban/loại nghỉ**: chặn khi còn dữ liệu liên quan; nên ngưng hoạt động thay vì xoá.
11. **Tài khoản protected**: không sửa/khoá/reset/xoá bởi người khác.
12. **Job `admin:fallback`** còn tham chiếu cột `active` không có trong schema hiện tại; không chạy định kỳ.
13. **Email gửi đồng bộ**: nếu SMTP chậm, thao tác duyệt có thể chậm; lỗi mail không làm hỏng dữ liệu.
14. **Attachment không dùng `storage:link`**: đọc/ghi trực tiếp trong `public/uploads`.

---

## 16. BẢNG TRA NHANH: "MUỐN SỬA X THÌ VÀO ĐÂU?"

| Muốn thay đổi | File/hàm chính |
|---|---|
| Cách tính ngày nghỉ, nửa ngày, Thứ 7, ngày lễ | `app/Services/LeaveCalculator.php::workingDays/dayWeight` |
| Chu kỳ phép tháng 3–2 | `app/Models/LeaveBalance.php::cycleYear` |
| Cộng phép hằng tháng | `app/Services/BalanceService.php::accrueMonthly`, `app/Console/Commands/AccrueAnnualLeave.php` |
| Refill lượt quên chấm công | `app/Console/Commands/RefillForgotAttendance.php` |
| Chuỗi duyệt, bước HR, duyệt toàn bộ | `app/Services/ApprovalService.php` |
| Trừ/hoàn quỹ | `ApprovalService::deductLeaveBalance/refundLeaveBalance` |
| Quy tắc validate đơn nghỉ theo category | `LeaveRequestController::prepareRequestData` |
| Quy tắc OT (16h, qua đêm, trùng giờ, hệ số) | `OvertimeRequestController::store`, `LeaveCalculator::otHours/detectOtType/otRate` |
| Quyền và quyền mặc định | `config/permissions.php`; gán quyền qua Admin → Vai trò |
| Ẩn/hiện menu, nút | Blade `@can` + `resources/views/layouts`, partials |
| Trang chủ theo quyền | `app/Support/helpers.php::home_route_name` |
| Excel xuất chung | `app/Support/ExcelFile.php` |
| Đọc CSV/Excel, chuẩn hoá tiếng Việt | `app/Support/CsvFile.php` |
| Mẫu import nhân sự | `Admin\UserController::importTemplate` |
| Mẫu import quản lý trực tiếp | `Admin\UserController::importManagersTemplate/importManagers` |
| Import/export quỹ phép | `Admin\BalanceController` |
| Báo cáo và biểu đồ | `ReportController::export/addBarChart/appendLeaveRosterSheet` |
| Lịch tháng và export lịch | `CalendarController::index/export` |
| Audit log | `AuditLogger`, `Admin\AuditLogController` |
| Cấu hình công ty/chính sách/hệ số OT | `Admin\SettingController`, helper `setting()` |
| Job định kỳ | `routes/console.php` |

---

## 17. LUỒNG END-TO-END MẪU

### 17.1. Nhân viên gửi đơn nghỉ phép

```
POST /leave
  → route can:leave.create
  → LeaveRequestController@store
      → LeaveType::find + User::canUseLeaveType
      → prepareRequestData
          → LeaveCalculator::workingDays (đọc holidays)
          → assertNoOverlap (đọc leave_requests)
      → assertRequestWithinTypeLimits (đọc leave_requests)
      → kiểm tra quỹ (đọc leave_balances)
      → nếu quên chấm công: User::consumeForgotAttendanceCredit (users)
      → LeaveRequest::nextCode (leave_requests)
      → AttachmentStorage::store (public/uploads)
      → DB::transaction: LeaveRequest::create (leave_requests)
      → ApprovalService::submit
          → buildChain (users, roles)
          → cập nhật đơn (pending, steps)
          → tạo approvals
          → deductLeaveBalance (leave_balances + audit_logs)
          → notify (app_notifications)
          → AuditLogger (audit_logs)
          → gửi ApprovalPendingMail + RequestStatusMail
      → mailHandover (HandoverAssignedMail)
  → redirect /leave/{id}
```

### 17.2. Quản lý duyệt

```
POST /approvals/{approval}/approve
  → ApprovalController@approve
      → authorizeAction (leave.approve / ot.approve)
      → ApprovalService::approve
          → lock approval
          → kiểm tra đúng người/bước/admin/HR
          → cập nhật approval approved
          → nếu còn bước: current_step, notify, mail
          → nếu bước cuối: đơn approved, deduct bù nếu cần, notify, mail
          → audit
  → back
```

### 17.3. HR cộng/trừ quỹ thủ công

```
POST /admin/balances/{user}/adjust
  → can:balance.adjust
  → Admin\BalanceController@adjust
      → validate leave_type_id, year, days, note
      → LeaveType::where(deduct_balance)->findOrFail
      → BalanceService::adjust (lock leave_balances, cộng/trừ entitled_days)
      → AuditLogger('balance.adjust') (audit_logs)
      → AppNotification::create (app_notifications)
  → back
```

### 17.4. Job cộng phép (khi scheduler chạy)

```
schedule:run
      → leave:accrue-annual
      → AccrueAnnualLeave@handle
          → LeaveType code CL active deduct_balance
          → BalanceService::accrueMonthly
              → chunk users active, excludingAdminAndHr
              → firstOrCreateBalance
              → lock leave_balances
              → kiểm tra last_accrual_month
              → cộng entitled_days, cập nhật marker
              → audit balance.accrue
```

---

## 18. KẾT LUẬN

- **Controller** chịu trách nhiệm nhận request, validate, phân quyền theo ngữ cảnh và điều phối.
- **Service** chịu trách nhiệm nghiệp vụ phức tạp: duyệt, quỹ, tính ngày, lưu tệp.
- **Model** là nơi duy nhất ánh xạ bảng; các scope quan trọng: `active`, `excludingAdminAndHr`, `availableFor`, `pendingForApprover`, `approved`.
- **Bảng trung tâm** cần nắm: `users`, `departments`, `leave_types`, `leave_requests`, `overtime_requests`, `approvals`, `leave_balances`.
- Khi có sự cố, kiểm tra theo thứ tự: route/middleware → controller validate → service → dữ liệu bảng → audit log → mail/notification → scheduler (nếu là quỹ phép tự động).

Nếu cần mở rộng hệ thống, hãy bám theo cấu trúc hiện tại: thêm route + quyền → controller mỏng → service chứa nghiệp vụ → model/bảng rõ ràng → audit + notification đầy đủ.
