# Everland Group — Hệ thống Đăng ký Nghỉ phép & Overtime (OT)

Ứng dụng nội bộ cho nhân sự Everland Group: đăng ký nghỉ phép, đăng ký làm thêm giờ, duyệt theo mô hình thác nước nhiều cấp, quản lý quỹ phép, lịch công tác, thông báo, báo cáo và các module quản trị HR.

- **Stack:** PHP 8.2 (Laravel 12) + MySQL/MariaDB (XAMPP) + Blade + CSS thuần (không cần npm/Node).
- **Ngôn ngữ giao diện:** Tiếng Việt.
- **Múi giờ:** Asia/Ho_Chi_Minh.

---

## 1. Yêu cầu môi trường

| Thành phần | Phiên bản |
|---|---|
| XAMPP | PHP 8.2+ (bật `pdo_mysql`, `mbstring`, `fileinfo`) |
| MySQL/MariaDB | 10.4+ (chạy kèm XAMPP) |
| Composer | 2.x |
| Trình duyệt | Chrome/Edge bản mới |

Không cần cài Node.js — toàn bộ CSS/JS nằm trong `public/css` và `public/js`.

---

## 2. Cài đặt nhanh

```bash
# 1. Cài thư viện PHP
composer install

# 2. Tạo file cấu hình (nếu chưa có)
copy .env.example .env

# 3. Tạo khoá ứng dụng
php artisan key:generate

# 4. Bật MySQL trong XAMPP, tạo database trống
#    Tên: leave_ot_system  (utf8mb4_unicode_ci)

# 5. Tạo bảng + nạp dữ liệu mẫu (22 nhân sự, đơn mẫu, quỹ phép, ngày lễ...)
php artisan migrate --seed

# 6. Chạy server
php artisan serve --host=127.0.0.1 --port=8000
```

Mở **http://127.0.0.1:8000** → màn hình đăng nhập dạng tách đôi; đăng nhập bằng email công ty và mật khẩu.

> Nếu chạy qua XAMPP Apache: trỏ document root vào thư mục `public/` hoặc dùng `php artisan serve`.

Cấu hình DB mặc định trong `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=leave_ot_system
DB_USERNAME=root
DB_PASSWORD=
```

Tệp đính kèm của đơn nghỉ phép / OT được lưu tại `public/uploads/attachments` (không cần `storage:link`).

### Chạy bằng Apache của XAMPP (thư mục htdocs)

1. Copy dự án vào `C:\xampp\htdocs\LeaveOTSystem` (đã có sẵn ở máy này).
2. Trong `.env` của bản trong htdocs đặt:
   ```env
   APP_URL=http://localhost/LeaveOTSystem/public
   ```
3. File `.htaccess` ở thư mục gốc dự án chuyển hướng mọi URL vào `public/`:
   ```apache
   <IfModule mod_rewrite.c>
       RewriteEngine On
       RewriteBase /LeaveOTSystem/
       RewriteRule ^(?!public/)(.*)$ public/$1 [R=302,L]
   </IfModule>
   ```
4. Mở **XAMPP Control Panel** → Start **Apache** và **MySQL**.
5. Truy cập **http://localhost/LeaveOTSystem/** (tự chuyển tới `/public/`).

Lưu ý: đây là bản sao độc lập. Khi sửa mã nguồn, cần copy lại thay đổi sang `htdocs` hoặc làm việc trực tiếp trong thư mục htdocs đó.

---

## 3. Tài khoản hệ thống

Dữ liệu demo cũ đã được dọn khỏi hệ thống. Hai tài khoản quản trị hiện dùng:

Mật khẩu mặc định của cả hai tài khoản: `123456789`

| Vai trò | Email | Phạm vi |
|---|---|---|
| Quản trị hệ thống | `hethongnghiphep@everland.vn` | Toàn quyền hệ thống, mọi module quản trị (tài khoản được bảo vệ) |
| HR | `hr@everland.vn` | Quản lý nhân sự, quỹ phép, bước duyệt HR cuối của đơn nghỉ/OT |

Ngoài ra hệ thống đang có các tài khoản nhân sự do quản trị viên tạo hoặc import.

---

## 4. Luồng duyệt thác nước (Waterfall Approval)

Chuỗi duyệt được dựng tự động từ **Quản lý trực tiếp** (`manager_id`) của người gửi đơn:

```
Nhân viên → Trưởng nhóm → Trưởng phòng/Trưởng khối → Giám đốc → HR (bước chốt cuối với cả đơn nghỉ phép và OT)
```

- **Đơn nghỉ phép:** duyệt qua chuỗi quản lý + thêm bước cuối **HR**; HR luôn là bước chốt cuối kể cả khi HR nằm trong chuỗi quản lý trực tiếp.
- **Đơn OT:** duyệt qua chuỗi quản lý + thêm bước cuối **HR**; HR luôn là bước chốt cuối giống đơn nghỉ phép.
- **Lịch làm việc:** Thứ 2 – Thứ 6 (8:00–17:30) tính 1 ngày công; Thứ 7 làm buổi sáng (8:00–12:00) tính 0,5 ngày; Chủ nhật và ngày lễ nghỉ.
- Từ chối ở bất kỳ bước nào → dừng toàn bộ chuỗi, người gửi nhận thông báo kèm lý do.
- Duyệt đến bước cuối → tự động **trừ quỹ phép** (với loại nghỉ có cấu hình trừ quỹ).
- Mọi thao tác tạo/duyệt/từ chối/huỷ đều ghi **Audit log** và gửi **thông báo trong ứng dụng**.
- **Email theo từng bước (nghỉ phép và OT):** khi gửi đơn, quản lý trực tiếp và người gửi nhận mail; mỗi lần duyệt, người duyệt kế tiếp và người gửi nhận mail ghi rõ ai đã duyệt và ai đang chờ duyệt. Khi hoàn tất hoặc bị từ chối, người gửi nhận mail kết quả.
- **Quản lý cấp cao nhất** (bước quản lý cuối trước HR) có nút **Duyệt toàn bộ các cấp**: duyệt hết các bước quản lý còn lại nhưng bước **HR vẫn bắt buộc chờ duyệt** và HR nhận mail khi đến lượt.
- **Quản trị viên (admin)**: thấy toàn bộ đơn đang chờ duyệt trong công ty, có thể phê duyệt/từ chối thay ở bước hiện tại của bất kỳ đơn nào, hoặc bấm **Duyệt toàn bộ chuỗi** để duyệt hết các bước còn lại kể cả HR. Người thực hiện duyệt thay được lưu ở cột `acted_by` và hiển thị trên timeline.

Bước hiện tại được xác định bằng `current_step` của đơn so với `step` của bản ghi `approvals`; chỉ người duyệt đúng bước mới thấy nút Phê duyệt/Từ chối.

---

## 5. Vai trò & phân quyền

Ma trận quyền được định nghĩa tại `config/permissions.php` và Gate trong `AppServiceProvider`, quản lý trực tiếp trên giao diện **Admin → Vai trò & ma trận quyền**.

| Vai trò | Cấp | Quyền chính |
|---|---|---|
| Admin | 100 | Toàn bộ (bypass mọi kiểm tra quyền); duyệt thay mọi bước, duyệt toàn bộ chuỗi |
| Giám đốc (director) | 80 | Duyệt, xem team, báo cáo, xuất báo cáo |
| HR | 60 | Quản lý nhân sự, phòng ban, loại phép, ngày lễ, quỹ phép, báo cáo, audit |
| Trưởng phòng/Khối (manager) | 50 | Duyệt đơn, xem team, báo cáo |
| Trưởng nhóm (leader) | 40 | Duyệt đơn, xem team |
| Nhân viên | 10 | Tạo/huỷ đơn của mình, xem lịch, quỹ phép, thông báo, hồ sơ cá nhân |

Quyền được kiểm tra 3 lớp: middleware `can:` trên route, `@can` trong Blade (ẩn nút), và check trong controller.

---

## 6. Chức năng chính

**Nhân viên**
- Dashboard tổng quan: quỹ phép, đơn gần đây, đơn chờ duyệt, thông báo.
- Đăng ký nghỉ phép: chọn loại nghỉ, khoảng ngày, nửa ngày, lý do, đính kèm; tính số ngày công tự động theo lịch làm việc + ngày lễ.
- Đăng ký OT: chọn ngày, khung giờ, loại OT (ngày thường/cuối tuần/ngày lễ), tính số giờ và hệ số.
- Theo dõi trạng thái đơn, timeline duyệt, huỷ đơn khi còn chờ.
- Lịch tháng: nghỉ phép đã duyệt + OT trên lưới lịch; quỹ phép theo năm; thông báo; hồ sơ cá nhân (đổi ảnh, mật khẩu).

**Quản lý / Trưởng nhóm**
- Hộp duyệt: danh sách đơn chờ, xem chi tiết chuỗi duyệt, phê duyệt hoặc từ chối kèm lý do.
- Trang Team: nhân sự trực thuộc, đơn chờ, giờ OT trong tháng.

**HR / Admin**
- Nhân sự (tạo/sửa/khoá tài khoản, reset mật khẩu, gán vai trò–phòng ban–quản lý).
- Phòng ban dạng cây (4 cấp: Tập đoàn → Khối/Ban → Phòng → Nhóm): thu gọn/mở rộng từng nhánh, tìm kiếm giữ nguyên cấp trên, lọc trạng thái, đổi thứ tự bằng nút mũi tên và thêm đơn vị trực thuộc ngay trên nhánh.
- Danh mục loại nghỉ phép (màu, ngày mặc định, trừ quỹ, bắt buộc tệp, có lương).
- Ngày lễ theo năm.
- Quỹ phép: tổng hợp toàn công ty (quỹ phép, thâm niên, đã dùng %, còn lại = quỹ phép + thâm niên − đã dùng, số người sắp hết quỹ, chưa khởi tạo), khởi tạo theo năm, thâm niên (không reset vào tháng 3) tách riêng khỏi quỹ phép, lọc theo trạng thái quỹ (còn/sắp hết/đã hết/chưa khởi tạo) và sắp xếp theo mức còn lại hoặc mức sử dụng, **cộng/trừ nhanh ngày phép cho bất kỳ nhân sự** với nút chọn nhanh và xem trước số ngày sau điều chỉnh (có lý do, ghi audit log và gửi thông báo), điều chỉnh thủ công từng chỉ số.
- Import / xuất CSV cho nhân sự, cơ cấu phòng ban, quỹ phép, loại nghỉ, ngày lễ, vai trò & quyền. Quỹ phép có thêm nút **Tải file mẫu CSV** ngay trong hộp import.
- Ma trận phân quyền theo vai trò.
- Cấu hình hệ thống (thông tin công ty, chính sách nghỉ, hệ số OT).
- Audit log: lọc theo từ khoá, phân hệ, khoảng ngày.

**Báo cáo**
- Tab Nghỉ phép / OT, lọc theo năm–tháng–phòng ban–trạng thái–loại nghỉ.
- Biểu đồ theo tháng, phân bổ theo phòng ban, theo loại nghỉ; xuất CSV (quyền `report.export`).

---

## 7. Cấu trúc chính

```
app/
├─ Http/Controllers/            # Auth, Dashboard, Leave, Overtime, Approval, Calendar,
│                               # Team, Balance, Notification, Profile, Report, Admin/*
├─ Models/                      # User, Role, Permission, Department, LeaveType, LeaveRequest,
│                               # LeaveBalance, OvertimeRequest, Approval, Holiday, Setting,
│                               # AppNotification, AuditLog
├─ Services/                    # ApprovalService (buildChain, approve/reject), AuditLogger
config/permissions.php          # Định nghĩa quyền + ma trận mặc định theo vai trò
database/migrations|seeders/    # Schema + dữ liệu demo (22 nhân sự, 13 đơn vị, đơn mẫu)
resources/views/                # layouts, partials (icons), auth, dashboard, leave, overtime,
│                               # approvals, calendar, team, balances, notifications,
│                               # profile, reports, admin/*
public/css/app.css              # Design system (Everland navy/blue)
public/js/app.js                # Sidebar, modal, dropdown, confirm, tính ngày/giờ, sort, filter
routes/web.php                  # Toàn bộ route có middleware auth + can:
```

---

## 8. Lệnh hữu ích

```bash
php artisan migrate:fresh --seed   # Reset sạch DB và nạp lại dữ liệu demo (tài khoản demo dùng mật khẩu Everland@123)
php artisan test                   # Chạy test (nếu có)
php artisan route:list             # Xem toàn bộ route + middleware quyền
php artisan optimize:clear         # Xoá cache config/route/view
```

---

## 9. Lưu ý khi triển khai

- Đổi `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false` trong `.env`.
- Đặt mật khẩu MySQL thay vì `root` trống; đổi mật khẩu hai tài khoản quản trị (`hethongnghiphep@everland.vn`, `hr@everland.vn`).
- Ứng dụng ghi file vào `storage/logs` và `public/uploads/attachments` → cần quyền ghi.
- Không commit file `.env` lên kho mã nguồn.
