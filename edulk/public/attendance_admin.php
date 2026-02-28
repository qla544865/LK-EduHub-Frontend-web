<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

if (!has_role('ADMIN')) {
  flash_set('danger','Chỉ Admin mới được truy cập.');
  redirect('/public/index.php');
}

// Update deadline (Admin editable)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_deadline'])) {
  $hm = trim((string)($_POST['deadline'] ?? ''));
  $ok = false;
  if (preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) {
    $hh = (int)$m[1];
    $mm = (int)$m[2];
    $ok = ($hh >= 0 && $hh <= 23 && $mm >= 0 && $mm <= 59);
  }
  if (!$ok) {
    flash_set('warning','Deadline không hợp lệ. Định dạng đúng: HH:MM (vd 07:30).');
  } else {
    app_setting_set('attendance_deadline', $hm);
    flash_set('success','Đã cập nhật deadline điểm danh: ' . $hm);
  }
  $d = trim((string)($_POST['date'] ?? today_ymd()));
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $d = today_ymd();
  redirect('/public/attendance_admin.php?date=' . urlencode($d));
}

$year_id = (int)($_SESSION['year_id'] ?? 0);
if ($year_id <= 0) {
  $y = one("SELECT school_year_id FROM school_years ORDER BY created_at DESC LIMIT 1");
  $year_id = (int)($y['school_year_id'] ?? 0);
  if ($year_id > 0) $_SESSION['year_id'] = $year_id;
}

$date = trim((string)($_GET['date'] ?? today_ymd()));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = today_ymd();

// find week for date
$week = one(
  "SELECT week_id, week_number, start_date, end_date, status
   FROM thi_dua_weeks
   WHERE school_year_id=:y AND :d BETWEEN start_date AND end_date
   ORDER BY week_number LIMIT 1",
  [':y'=>$year_id, ':d'=>$date]
);

$classes = all_rows(
  "SELECT class_id, name, grade FROM classes WHERE school_year_id=:y ORDER BY grade,name",
  [':y'=>$year_id]
);

// After deadline: create missing-attendance penalties (PENDING) for classes without SUBMITTED session
if ($week && attendance_deadline_passed($date)) {
  foreach ($classes as $c) {
    $cid = (int)$c['class_id'];
    $sess = one(
      "SELECT session_id, status FROM attendance_sessions WHERE class_id=:c AND attendance_date=:d AND school_year_id=:y LIMIT 1",
      [':c'=>$cid, ':d'=>$date, ':y'=>$year_id]
    );
    if (!$sess || (string)$sess['status'] !== 'SUBMITTED') {
      ensure_attendance_missing_penalty($cid, (int)$week['week_id'], $date);
    }
  }
}

// overview table
$rows = [];
foreach ($classes as $c) {
  $cid = (int)$c['class_id'];
  $sess = one(
    "SELECT session_id, status, submitted_at
     FROM attendance_sessions
     WHERE class_id=:c AND attendance_date=:d AND school_year_id=:y
     LIMIT 1",
    [':c'=>$cid, ':d'=>$date, ':y'=>$year_id]
  );
  $sid = (int)($sess['session_id'] ?? 0);
  $counts = ['ABSENT'=>0,'PERMITTED'=>0,'LATE'=>0];
  if ($sid) {
    $cs = all_rows(
      "SELECT status, COUNT(*) AS cnt
       FROM attendance_entries
       WHERE session_id=:s AND status IN ('ABSENT','PERMITTED','LATE')
       GROUP BY status",
      [':s'=>$sid]
    );
    foreach ($cs as $x) $counts[strtoupper($x['status'])] = (int)$x['cnt'];
  }

  $pendingPenalty = $week ? one(
    "SELECT COUNT(*) AS c
     FROM thi_dua_records r
     JOIN thi_dua_categories cat ON cat.category_id=r.category_id
     WHERE r.week_id=:w AND r.class_id=:c AND r.status='PENDING'
       AND cat.name IN ('Điểm danh: Không điểm danh','Điểm danh: Vắng có phép','Điểm danh: Vắng không phép','Điểm danh: Đi trễ')",
    [':w'=>(int)$week['week_id'], ':c'=>$cid]
  ) : ['c'=>0];

  $rows[] = [
    'class_id'=>$cid,
    'name'=>$c['name'],
    'grade'=>$c['grade'],
    'session_id'=>$sid,
    'sess_status'=>$sess['status'] ?? null,
    'submitted_at'=>$sess['submitted_at'] ?? null,
    'absent'=>$counts['ABSENT'],
    'permitted'=>$counts['PERMITTED'],
    'late'=>$counts['LATE'],
    'pending'=>(int)($pendingPenalty['c'] ?? 0),
  ];
}

page_header('Điểm danh', ['active'=>'attendance']);
?>

<div class="title">
  <div>
    <h1>Kiểm soát điểm danh</h1>
    <div class="sub">Ngày <b><?= h($date) ?></b>
      <?php if ($week): ?> • Tuần <b>#<?= (int)$week['week_number'] ?></b><?php endif; ?>
      <?php if (attendance_deadline_passed($date)): ?> • <span class="chip warn">Đã qua deadline</span><?php endif; ?>
    </div>
  </div>
</div>

<div class="card" style="margin-bottom:14px">
  <div class="hd">
    <div style="font-weight:900">Bộ lọc</div>
    <div class="muted" style="font-size:12px">Sau deadline, lớp chưa nộp sẽ tự sinh record PENDING “Không điểm danh”</div>
  </div>
  <div class="bd">
    <form method="get" class="row" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
      <div class="field" style="max-width:220px">
        <label>Ngày</label>
        <input type="date" name="date" value="<?= h($date) ?>" />
      </div>
      <div class="field" style="max-width:180px">
        <label>&nbsp;</label>
        <button class="btn" type="submit">Xem</button>
      </div>
      <div class="field" style="max-width:220px">
        <label>Deadline</label>
        <div class="muted" style="font-size:13px">Đang đặt: <b><?= h(attendance_deadline_str()) ?></b></div>
      </div>
      <div class="field" style="max-width:260px">
        <label>Đi duyệt điểm trừ</label>
        <a class="btn" href="<?= h(url('/public/approvals.php')) ?>">Mở trang duyệt</a>
      </div>
    </form>

    <form method="post" class="row" style="align-items:flex-end;gap:12px;flex-wrap:wrap;margin-top:12px">
      <input type="hidden" name="set_deadline" value="1"/>
      <input type="hidden" name="date" value="<?= h($date) ?>"/>
      <div class="field" style="max-width:220px">
        <label>Đổi deadline (HH:MM)</label>
        <input name="deadline" value="<?= h(attendance_deadline_str()) ?>" placeholder="07:30" />
      </div>
      <div class="field" style="max-width:180px">
        <label>&nbsp;</label>
        <button class="btn" type="submit">Lưu deadline</button>
      </div>
      <div class="muted" style="font-size:12px;align-self:flex-end;max-width:520px">
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Tình trạng theo lớp</div>
      <div class="muted" style="font-size:12px">Bấm “Xem” để xem danh sách điểm danh (Admin chỉ xem, không được tick)</div>
  </div>
  <div class="bd">
    <table class="table">
      <thead>
        <tr>
          <th>Lớp</th>
          <th>Phiên</th>
          <th>Vắng KP</th>
          <th>Vắng CP</th>
          <th>Trễ</th>
          <th>PENDING (điểm danh)</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <?php
            $st = $r['sess_status'] ?: 'CHƯA TẠO';
            $chip = 'chip warn';
            if ($st === 'SUBMITTED') $chip = 'chip ok';
            if ($st === 'OPEN') $chip = 'chip warn';
            if ($st === 'CHƯA TẠO') $chip = 'chip bad';
          ?>
          <tr>
            <td><b><?= h($r['name']) ?></b></td>
            <td><span class="<?= $chip ?>"><?= h($st) ?></span></td>
            <td><?= (int)$r['absent'] ?></td>
            <td><?= (int)$r['permitted'] ?></td>
            <td><?= (int)$r['late'] ?></td>
            <td><?= (int)$r['pending'] ?></td>
            <td style="text-align:right">
              <a class="btn ghost" href="<?= h(url('/public/attendance.php?class_id='.(int)$r['class_id'].'&date='.$date)) ?>">Xem</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_footer(); ?>
