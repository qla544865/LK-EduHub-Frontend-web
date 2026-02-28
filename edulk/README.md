# EDULK • Web chấm điểm thi đua (PHP + PostgreSQL)

Giao diện **trắng – xanh** chạy PHP thuần + PostgreSQL đúng schema `edulk`.

## Cài database bằng pgAdmin
1. Mở **pgAdmin** → **Create Database...** → đặt tên: **edulk**
2. Chọn DB `edulk` → **Query Tool**
3. Mở file `sql/schema.sql` trong project → **Run**

4. (Khuyên dùng) Chạy thêm migration để phân nhóm lỗi + phân loại lỗi cá nhân/lớp + đánh dấu lỗi "Mời PHHS":

   - `sql/migrate_002_sections_scope_severe.sql`

(Tuỳ chọn) đặt mật khẩu admin cho nhanh:

```sql
UPDATE users
SET password_hash = '123456'
WHERE username = 'admin';
```

## Cấu hình DB
Mở `includes/config.php` và chỉnh:

```php
$host   = "localhost";
$port   = 5432;
$dbname = "edulk";
$user   = "postgres";
$pass   = "mật khẩu pgadmin của bản thân";

// Nếu đặt project trong: htdocs/edulk/... thì để /edulk
// Nếu chạy ở root domain (/) thì để ""
$APP_BASE_PATH = "/edulk";
```

## Chạy web
### Cách 1: XAMPP (khuyến nghị)
- Copy cả thư mục `edulk` vào `htdocs/` → `htdocs/edulk/`
- Mở: `http://localhost/edulk/public/login.php`

### Cách 2: PHP built-in server
Chạy ở thư mục cha của `edulk`:

```bash
cd /path/to/parent
php -S localhost:8000
```

Mở: `http://localhost:8000/edulk/public/login.php`

## Luồng sử dụng
1. **Đăng nhập** (bảng `users`)
2. **Tuần** → chọn tuần (`thi_dua_weeks`)
3. **Lớp** → chọn lớp (`classes`)
4. **Chấm điểm** → tạo record (`thi_dua_records`, mặc định `PENDING`)
5. **Duyệt** → Approve/Reject (`thi_dua_approvals` + update status)
6. **Xếp hạng** → tổng điểm theo tuần

## Thư mục
- `public/` : các trang người dùng truy cập
- `includes/` : phần dùng chung
  - `config.php`: cấu hình DB + base path + màu
  - `db.php`: PDO Postgres + helper query
  - `auth.php`: login/logout + session
  - `helpers.php`: escape HTML + url/redirect + flash
  - `layout.php`: header/footer + CSS nhúng trực tiếp
- `sql/schema.sql` : schema database
## Dữ liệu mẫu (lớp / học sinh / tuần / lỗi vi phạm)
Sau khi chạy `sql/schema.sql`, chạy tiếp file:

- `sql/sample_data.sql`

File này sẽ:
- tạo **năm học 2025-2026**
- tạo user `admin` (password `123456` dạng plain để test)
- tạo user `admin` (password `123456` dạng plain để test)
- tạo 2 user BCH để test chấm (password `123456`): `bch1`, `bch2` (records của BCH sẽ là **PENDING** chờ Admin duyệt)
- tạo một vài lớp (10A1, 10A2, 11A1, 12A1) + học sinh mẫu
- tạo 4 tuần mẫu
- thêm danh mục vi phạm theo bảng quy định THPT Long Khánh (điểm trừ được lưu dạng **số âm** trong `thi_dua_categories.score`)
- tạo vài record mẫu đã APPROVED để thấy bảng xếp hạng ngay

> Lưu ý: những mục kiểu “Mời PHHS” (nghiêm trọng) sẽ hiển thị **màu đỏ** và chữ **Mời PHHS** thay vì số điểm.

## Bằng chứng (minh chứng)
- Khi tạo record, m có thể tải 1 hoặc nhiều file (ảnh/PDF).
- File được lưu vào thư mục: `uploads/records/{record_id}/...`
- Link sẽ được lưu vào bảng `attachments`.
