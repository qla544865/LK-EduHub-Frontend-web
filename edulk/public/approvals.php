<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

$role = strtoupper((string)(current_user()['role'] ?? ''));
$is_admin = ($role === 'ADMIN');

$week_id = (int)($_SESSION['week_id'] ?? 0);
$year_id = (int)($_SESSION['year_id'] ?? 0);
if ($week_id <= 0) { flash_set('warning','Chưa chọn tuần.'); redirect('/public/weeks.php'); }

$week = one('SELECT week_id, week_number, start_date, end_date, status FROM thi_dua_weeks WHERE week_id=:id', [':id'=>$week_id]);
if (!$week) { flash_set('danger','Không tìm thấy tuần.'); redirect('/public/weeks.php'); }
$week_locked = week_is_locked($week);

$classes = all_rows('SELECT class_id, name, grade FROM classes WHERE school_year_id=:y ORDER BY grade, name', [':y'=>$year_id]);
$class_id = (int)($_GET['class_id'] ?? 0);

// Handle approve/reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['record_id'])) {
  if (!$is_admin) { flash_set('warning','Chỉ Admin mới được duyệt.'); redirect('/public/approvals.php'); }
  if ($week_locked) { flash_set('warning','Tuần đã khóa, không thể duyệt/từ chối record.'); redirect('/public/approvals.php'); }

  $action = $_POST['action'];
  $record_id = (int)$_POST['record_id'];
  $note = trim($_POST['note'] ?? '');
  if (!in_array($action, ['APPROVE','REJECT'], true)) {
    flash_set('warning','Action không hợp lệ.');
    redirect('/public/approvals.php');
  }
  $rec = one('SELECT record_id, status FROM thi_dua_records WHERE record_id=:id', [':id'=>$record_id]);
  if (!$rec) {
    flash_set('warning','Không tìm thấy record.');
    redirect('/public/approvals.php');
  }
  try {
    db()->beginTransaction();
    q('INSERT INTO thi_dua_approvals(record_id, approved_by, action, note) VALUES (:rid,:by,:ac,:nt)', [
      ':rid'=>$record_id,
      ':by'=>current_user()['user_id'] ?? null,
      ':ac'=>$action,
      ':nt'=>$note,
    ]);
    $newStatus = ($action==='APPROVE') ? 'APPROVED' : 'REJECTED';
    q('UPDATE thi_dua_records SET status=:st WHERE record_id=:rid', [':st'=>$newStatus, ':rid'=>$record_id]);
    db()->commit();
    flash_set('success', $action==='APPROVE' ? 'Đã duyệt record.' : 'Đã từ chối record.');
  } catch (Throwable $e) {
    db()->rollBack();
    flash_set('danger','Lỗi duyệt: ' . $e->getMessage());
  }
  $q = $class_id ? ('/public/approvals.php?class_id=' . $class_id) : '/public/approvals.php';
  redirect($q);
}

$where = 'WHERE r.week_id=:w AND r.status=\'PENDING\'';
$params = [':w'=>$week_id];
if ($class_id) { $where .= ' AND r.class_id=:c'; $params[':c']=$class_id; }

$pending = all_rows(
  "SELECT r.record_id, r.created_at, r.score_snapshot, r.description, r.class_id,
          c.name AS category_name, c.type, COALESCE(c.is_severe,false) AS is_severe,
          cl.name AS class_name, cl.grade,
          s.full_name AS student_name,
          u.username AS created_by_name
          ,(SELECT COUNT(*) FROM attachments a WHERE a.record_id=r.record_id) AS att_count
   FROM thi_dua_records r
   JOIN thi_dua_categories c ON c.category_id=r.category_id
   JOIN classes cl ON cl.class_id=r.class_id
   LEFT JOIN students s ON s.student_id=r.student_id
   LEFT JOIN users u ON u.user_id=r.created_by
   {$where}
   ORDER BY r.created_at DESC
   LIMIT 200",
  $params
);

page_header('Duyệt', ['active'=>'approvals']);
?>

<div class="title">
  <div>
    <h1>Duyệt record (PENDING)</h1>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/score.php')) ?>">Đi chấm</a>
    <a class="btn" href="<?= h(url('/public/leaderboard.php')) ?>">Xếp hạng</a>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Filter</div>
    <div class="muted" style="font-size:12px">Theo lớp</div>
  </div>
  <div class="bd">
    <div class="row" style="align-items:end">
      <div class="field" style="max-width:380px">
        <label>Lớp</label>
        <select onchange="location.href=(window.APP_BASE||'') + '/public/approvals.php?class_id='+this.value">
          <option value="0">Tất cả lớp</option>
          <?php foreach ($classes as $cl): ?>
            <option value="<?= (int)$cl['class_id'] ?>" <?= ((int)$cl['class_id']===$class_id?'selected':'') ?>>
              <?= h($cl['name']) ?> (<?= (int)$cl['grade'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="min-width:240px">
        <label>Tip</label>
        <div class="chip warn" style="padding:12px 14px;border-radius:14px">PENDING càng nhiều càng nên duyệt theo lớp</div>
      </div>
    </div>
  </div>
</div>

<?php if ($week_locked): ?>
  <div class="card" style="border:1px solid rgba(255,0,0,.18);background:rgba(255,0,0,.04);margin:14px 0">
    <div class="bd">
      <b>Tuần #<?= h($week['week_number']) ?> đã khóa</b>. Bạn vẫn xem được danh sách PENDING, nhưng không thể bấm Approve/Reject.
    </div>
  </div>
<?php endif; ?>

<?php if (!$is_admin): ?>
  <div class="card" style="border:1px solid rgba(22,100,255,.18);background:rgba(22,100,255,.05);margin:14px 0">
    <div class="bd">
      <b>Tài khoản của bạn là <?= h($role ?: '-') ?></b> — chỉ Admin mới bấm Approve/Reject. Bạn vẫn xem được danh sách PENDING để kiểm tra.
    </div>
  </div>
<?php endif; ?>

<div class="card" style="margin-top:14px">
  <div class="hd">
    <div style="font-weight:900">Danh sách PENDING</div>
    <div class="muted" style="font-size:12px"><?= count($pending) ?> record</div>
  </div>
  <div class="bd">
    <?php if (empty($pending)): ?>
      <div class="muted">Không có record PENDING.</div>
    <?php else: ?>
      <table class="table">
        <thead>
          <tr>
            <th>Thời gian</th>
            <th>Lớp</th>
            <th>Danh mục</th>
            <th>Học sinh</th>
            <th>Điểm</th>
            <th>Người tạo</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pending as $p): ?>
            <tr>
              <td><?= h($p['created_at']) ?></td>
              <td><b><?= h($p['class_name']) ?></b> <span class="muted">(<?= (int)$p['grade'] ?>)</span></td>
              <td>
                <a href="<?= h(url('/public/record.php?record_id=' . (int)$p['record_id'])) ?>"><b><?= h($p['category_name']) ?></b></a>
                <?php if ((bool)($p['is_severe'] ?? false)): ?>
                  <span class="chip bad" style="margin-left:8px">Mời PHHS</span>
                <?php endif; ?>
                <?php if (!empty($p['description'])): ?>
                  <div class="muted" style="font-size:12px"><?= h($p['description']) ?></div>
                <?php endif; ?>
                <?php $cnt = (int)($p['att_count'] ?? 0); ?>
                <?php if ($cnt > 0): ?>
                  <div style="margin-top:6px"><a href="<?= h(url('/public/record.php?record_id=' . (int)$p['record_id'])) ?>"><b><?= $cnt ?></b> minh chứng</a></div>
                <?php endif; ?>
              </td>
              <td><?= h($p['student_name'] ?? '-') ?></td>
              <td>
                <?php if ((bool)($p['is_severe'] ?? false)): ?>
                  <b style="color:#b42318">Mời PHHS</b>
                <?php else: ?>
                  <b><?= (int)$p['score_snapshot'] ?></b>
                <?php endif; ?>
              </td>
              <td><?= h($p['created_by_name'] ?? '-') ?></td>
              <td style="text-align:right;min-width:300px">
                <form method="post" style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
                  <input type="hidden" name="record_id" value="<?= (int)$p['record_id'] ?>"/>
                  <?php $disable = ($week_locked || !$is_admin) ? 'disabled' : ''; ?>
                  <input type="text" name="note" placeholder="Ghi chú (tuỳ)" style="min-width:160px" <?= $disable ?>/>
                  <button class="btn" name="action" value="APPROVE" type="submit" <?= $disable ?>>Approve</button>
                  <button class="btn danger" name="action" value="REJECT" type="submit" <?= $disable ?>>Reject</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<?php page_footer(); ?>
