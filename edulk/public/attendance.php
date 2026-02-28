<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

// CLASS_LEADER: được điểm danh lớp mình
// ADMIN: chỉ được XEM danh sách điểm danh (không được tick/chỉnh)
if (!has_role('ADMIN','CLASS_LEADER')) {
  flash_set('danger','Chỉ Lớp trưởng hoặc Admin mới được truy cập điểm danh.');
  redirect('/public/index.php');
}

$is_admin_view = has_role('ADMIN');

$year_id = (int)($_SESSION['year_id'] ?? 0);
if ($year_id <= 0) {
  $y = one("SELECT school_year_id FROM school_years ORDER BY created_at DESC LIMIT 1");
  $year_id = (int)($y['school_year_id'] ?? 0);
  if ($year_id > 0) $_SESSION['year_id'] = $year_id;
}

// resolve class scope
$scoped = user_scoped_class_id();
$class_id = (int)($_GET['class_id'] ?? ($_SESSION['class_id'] ?? 0));
if (has_role('CLASS_LEADER')) {
  $class_id = (int)($scoped ?? 0);
}

if ($class_id <= 0) {
  flash_set('warning','Chưa xác định lớp để điểm danh.');
  redirect('/public/classes.php');
}

$date = trim((string)($_GET['date'] ?? today_ymd()));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = today_ymd();

// map date -> week
$week = one(
  "SELECT week_id, week_number, start_date, end_date, status
   FROM thi_dua_weeks
   WHERE school_year_id=:y AND :d BETWEEN start_date AND end_date
   ORDER BY week_number LIMIT 1",
  [':y'=>$year_id, ':d'=>$date]
);
if (!$week) {
  flash_set('warning','Ngày này không nằm trong tuần thi đua nào. Hãy tạo tuần trước.');
  redirect('/public/weeks.php');
}

$week_locked = week_is_locked($week);

$class = one('SELECT class_id, name, grade FROM classes WHERE class_id=:c', [':c'=>$class_id]);
if (!$class) { flash_set('danger','Không tìm thấy lớp.'); redirect('/public/classes.php'); }

// Load session (lớp trưởng có thể auto tạo buổi nếu chưa có)
$sess = one(
  "SELECT * FROM attendance_sessions
   WHERE class_id=:c AND attendance_date=:d AND school_year_id=:y
   LIMIT 1",
  [':c'=>$class_id, ':d'=>$date, ':y'=>$year_id]
);

if (!$sess && !$is_admin_view) {
  // Lớp trưởng mở trang lần đầu => auto tạo buổi (OPEN)
  $row = one(
    "INSERT INTO attendance_sessions(class_id, school_year_id, attendance_date, status, created_by)
     VALUES (:c,:y,:d,'OPEN',:by)
     RETURNING session_id",
    [':c'=>$class_id, ':y'=>$year_id, ':d'=>$date, ':by'=>current_user()['user_id'] ?? null]
  );
  $sid = (int)($row['session_id'] ?? 0);
  $sess = one('SELECT * FROM attendance_sessions WHERE session_id=:id', [':id'=>$sid]);
}

$session_id = (int)($sess['session_id'] ?? 0);
$session_status = (string)($sess['status'] ?? 'OPEN');
// Admin luôn là view-only
$session_locked = $is_admin_view || $week_locked || ($session_status !== 'OPEN');

$students = all_rows('SELECT student_id, full_name FROM students WHERE class_id=:c ORDER BY full_name', [':c'=>$class_id]);
$entries = all_rows('SELECT student_id, status, reason FROM attendance_entries WHERE session_id=:s', [':s'=>$session_id]);
$entryMap = [];
foreach ($entries as $e) $entryMap[(int)$e['student_id']] = $e;

// handle save/submit (chỉ lớp trưởng)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($is_admin_view) {
    flash_set('warning','Admin chỉ được xem, không được điểm danh.');
    redirect('/public/attendance.php?class_id='.$class_id.'&date='.$date);
  }
  if ($session_locked) {
    flash_set('warning','Buổi điểm danh đã khóa (hoặc tuần đã khóa).');
    redirect('/public/attendance.php?class_id='.$class_id.'&date='.$date);
  }

  $statuses = $_POST['status'] ?? [];
  $reasons  = $_POST['reason'] ?? [];
  if (!is_array($statuses)) $statuses = [];
  if (!is_array($reasons)) $reasons = [];

  // upsert entries
  foreach ($students as $s) {
    $sid = (int)$s['student_id'];
    $st = strtoupper(trim((string)($statuses[$sid] ?? 'PRESENT')));
    if (!in_array($st, ['PRESENT','ABSENT','LATE','PERMITTED'], true)) $st = 'PRESENT';
    $rs = trim((string)($reasons[$sid] ?? ''));

    q(
      "INSERT INTO attendance_entries(session_id, student_id, status, reason)
       VALUES (:sess,:stu,:st,:rs)
       ON CONFLICT (session_id, student_id)
       DO UPDATE SET status=EXCLUDED.status, reason=EXCLUDED.reason, updated_at=NOW()",
      [':sess'=>$session_id, ':stu'=>$sid, ':st'=>$st, ':rs'=>$rs]
    );
  }

  // submit
  if (isset($_POST['submit_attendance'])) {
    q("UPDATE attendance_sessions SET status='SUBMITTED', submitted_at=NOW() WHERE session_id=:id", [':id'=>$session_id]);

    // auto create pending thi_dua_records based on attendance
    // These category names must exist in SQL seed.
    $catLate  = get_category_id_by_name('Điểm danh: Đi trễ');
    $catPerm  = get_category_id_by_name('Điểm danh: Vắng có phép');
    $catAbs   = get_category_id_by_name('Điểm danh: Vắng không phép');

    $rows = all_rows('SELECT student_id, status, reason FROM attendance_entries WHERE session_id=:s', [':s'=>$session_id]);
    foreach ($rows as $r) {
      $st = strtoupper((string)$r['status']);
      $sid = (int)$r['student_id'];
      $cat = null;
      if ($st === 'LATE') $cat = $catLate;
      if ($st === 'PERMITTED') $cat = $catPerm;
      if ($st === 'ABSENT') $cat = $catAbs;
      if (!$cat) continue;

      // avoid duplicate for same student/date/category
      $desc = 'Ngày '.$date;
      $dup = one(
        "SELECT record_id FROM thi_dua_records
         WHERE week_id=:w AND class_id=:c AND student_id=:s AND category_id=:cat AND description=:d
         LIMIT 1",
        [':w'=>(int)$week['week_id'], ':c'=>$class_id, ':s'=>$sid, ':cat'=>$cat, ':d'=>$desc]
      );
      if ($dup) continue;

      $score = (int)(one('SELECT score FROM thi_dua_categories WHERE category_id=:id',[":id"=>$cat])['score'] ?? 0);
      q(
        "INSERT INTO thi_dua_records(student_id, class_id, category_id, score_snapshot, description, status, week_id, created_by)
         VALUES (:sid,:cid,:cat,:score,:desc,'PENDING',:wid,:by)
        ",
        [
          ':sid'=>$sid,
          ':cid'=>$class_id,
          ':cat'=>$cat,
          ':score'=>$score,
          ':desc'=>$desc.($r['reason']?(' • '.$r['reason']):''),
          ':wid'=>(int)$week['week_id'],
          ':by'=>current_user()['user_id'] ?? null,
        ]
      );
    }

    flash_set('success','Đã nộp điểm danh. Các điểm trừ (nếu có) đã gửi PENDING cho Admin duyệt.');
    redirect('/public/attendance.php?class_id='.$class_id.'&date='.$date);
  }

  flash_set('success','Đã lưu điểm danh.');
  redirect('/public/attendance.php?class_id='.$class_id.'&date='.$date);
}

page_header('Điểm danh', ['active'=>'attendance']);
?>

<div class="title">
  <div>
    <h1>Điểm danh — <?= h($class['name']) ?></h1>
    <div class="sub">
      Ngày <b><?= h($date) ?></b> • Thuộc <b>Tuần <?= (int)$week['week_number'] ?></b>
      <?php if ($session_locked): ?>
        • <span class="chip bad">ĐÃ KHÓA</span>
      <?php else: ?>
        • <span class="chip ok">ĐANG MỞ</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="row">
    <?php if (has_role('ADMIN')): ?>
      <a class="btn ghost" href="<?= h(url('/public/attendance_admin.php')) ?>">Admin kiểm soát</a>
    <?php endif; ?>
  </div>
</div>

<div class="card" style="margin-bottom:14px">
  <div class="hd">
    <div style="font-weight:900">Chọn ngày</div>
    <div class="muted" style="font-size:12px">Mở trang sẽ tự tạo phiên điểm danh nếu chưa có</div>
  </div>
  <div class="bd">
    <form method="get" class="row" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
      <?php if (has_role('ADMIN')): ?>
        <div class="field" style="max-width:260px">
          <label>Lớp</label>
          <select name="class_id">
            <?php
              $classes = all_rows("SELECT class_id,name,grade FROM classes WHERE school_year_id=:y ORDER BY grade,name", [':y'=>$year_id]);
              foreach ($classes as $c):
            ?>
              <option value="<?= (int)$c['class_id'] ?>" <?= ((int)$c['class_id']===$class_id?'selected':'') ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="field" style="max-width:220px">
        <label>Ngày</label>
        <input type="date" name="date" value="<?= h($date) ?>" />
      </div>
      <div class="field" style="max-width:180px">
        <label>&nbsp;</label>
        <button class="btn" type="submit">Xem</button>
      </div>
      <div class="field" style="max-width:360px">
        <label>Deadline</label>
        <div class="muted" style="font-size:12px;line-height:1.5">
          Sau <b><?= h(attendance_deadline_str()) ?></b>, lớp chưa nộp có thể bị trừ <b>-10</b> (PENDING) chờ Admin duyệt.
        </div>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Bảng điểm danh</div>
    <div class="muted" style="font-size:12px">PRESENT / LATE / PERMITTED / ABSENT</div>
  </div>
  <div class="bd">
    <form method="post">
      <table class="table">
        <thead>
          <tr>
            <th>Học sinh</th>
            <th style="width:360px">Trạng thái</th>
            <th>Lý do (tuỳ chọn)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($students as $s):
            $sid = (int)$s['student_id'];
            $st = strtoupper((string)($entryMap[$sid]['status'] ?? 'PRESENT'));
            $rs = (string)($entryMap[$sid]['reason'] ?? '');
          ?>
            <tr>
              <td><b><?= h($s['full_name']) ?></b></td>
              <td>
                <?php
                  // Radio group: 4 trạng thái
                  $disabled = $session_locked ? 'disabled' : '';
                ?>
                <div class="row" style="gap:10px;flex-wrap:wrap">
                  <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
                    <input type="radio" name="status[<?= $sid ?>]" value="PRESENT" <?= $st==='PRESENT'?'checked':'' ?> <?= $disabled ?> />
                    <span>Có mặt</span>
                  </label>
                  <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
                    <input type="radio" name="status[<?= $sid ?>]" value="LATE" <?= $st==='LATE'?'checked':'' ?> <?= $disabled ?> />
                    <span>Trễ</span>
                  </label>
                  <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
                    <input type="radio" name="status[<?= $sid ?>]" value="PERMITTED" <?= $st==='PERMITTED'?'checked':'' ?> <?= $disabled ?> />
                    <span>Vắng có phép</span>
                  </label>
                  <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
                    <input type="radio" name="status[<?= $sid ?>]" value="ABSENT" <?= $st==='ABSENT'?'checked':'' ?> <?= $disabled ?> />
                    <span>Vắng không phép</span>
                  </label>
                </div>
              </td>
              <td>
                <input name="reason[<?= $sid ?>]" value="<?= h($rs) ?>" placeholder="vd: Có giấy phép" <?= $session_locked ? 'disabled' : '' ?> />
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="row" style="justify-content:flex-end;margin-top:12px;gap:10px">
        <button class="btn ghost" type="submit" <?= $session_locked ? 'disabled' : '' ?>>Lưu</button>
        <button class="btn" type="submit" name="submit_attendance" value="1" <?= $session_locked ? 'disabled' : '' ?>>Nộp điểm danh</button>
      </div>
    </form>
  </div>
</div>

<?php page_footer(); ?>
