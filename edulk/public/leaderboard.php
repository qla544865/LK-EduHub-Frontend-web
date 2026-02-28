<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();

$week_id = (int)($_SESSION['week_id'] ?? 0);
$year_id = (int)($_SESSION['year_id'] ?? 0);
if ($week_id <= 0) { flash_set('warning','Chưa chọn tuần.'); redirect('/public/weeks.php'); }

$grade = (int)($_GET['grade'] ?? 0);

$params = [':w'=>$week_id, ':y'=>$year_id, ':base'=>(int)$THIDUA_BASE_SCORE];
$gradeWhere = '';
if ($grade) { $gradeWhere = ' AND c.grade = :g '; $params[':g'] = $grade; }

$week = one('SELECT week_number, start_date, end_date FROM thi_dua_weeks WHERE week_id=:w', [':w'=>$week_id]);

$rows = all_rows(
  "SELECT c.class_id, c.name, c.grade,
          CAST(:base AS INT) + COALESCE(SUM(CASE WHEN r.status='APPROVED' THEN r.score_snapshot ELSE 0 END),0) AS total_score,
          COALESCE(SUM(CASE WHEN r.status='APPROVED' AND cat.type='VIOLATION' THEN 1 ELSE 0 END),0) AS total_violations,
          COALESCE(SUM(CASE WHEN r.status='APPROVED' AND cat.type='ACHIEVEMENT' THEN 1 ELSE 0 END),0) AS total_achievements,
          COALESCE(SUM(CASE WHEN r.status='APPROVED' AND cat.type='VIOLATION' THEN r.score_snapshot ELSE 0 END),0) AS sum_violation,
          COALESCE(SUM(CASE WHEN r.status='APPROVED' AND cat.type='ACHIEVEMENT' THEN r.score_snapshot ELSE 0 END),0) AS sum_achievement
   FROM classes c
   LEFT JOIN thi_dua_records r ON r.class_id=c.class_id AND r.week_id=:w
   LEFT JOIN thi_dua_categories cat ON cat.category_id=r.category_id
   WHERE c.school_year_id=:y {$gradeWhere}
   GROUP BY c.class_id, c.name, c.grade
   ORDER BY total_score DESC, c.grade, c.name",
  $params
);

page_header('Xếp hạng', ['active'=>'leaderboard']);
?>

<div class="title">
  <div>
    <h1>Bảng xếp hạng tuần</h1>
    <div class="sub">Tuần <b>#<?= h($week['week_number'] ?? '') ?></b> (<?= h($week['start_date'] ?? '') ?> → <?= h($week['end_date'] ?? '') ?>). Base score <?= (int)$THIDUA_BASE_SCORE ?>.</div>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/weeks.php')) ?>">Đổi tuần</a>
    <a class="btn" href="<?= h(url('/public/classes.php')) ?>">Chọn lớp</a>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Filter</div>
    <div class="muted" style="font-size:12px">Theo khối</div>
  </div>
  <div class="bd">
    <div class="row" style="align-items:end">
      <div class="field" style="max-width:280px">
        <label>Khối</label>
        <select onchange="location.href=(window.APP_BASE||'') + '/public/leaderboard.php?grade='+this.value">
          <option value="0" <?= $grade===0?'selected':'' ?>>Tất cả</option>
          <option value="10" <?= $grade===10?'selected':'' ?>>Khối 10</option>
          <option value="11" <?= $grade===11?'selected':'' ?>>Khối 11</option>
          <option value="12" <?= $grade===12?'selected':'' ?>>Khối 12</option>
        </select>
      </div>
      <div class="field" style="min-width:220px">
        <label>Tip</label>
        <div class="chip ok" style="padding:12px 14px;border-radius:14px">Click lớp để đi chấm</div>
      </div>
    </div>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <div class="hd">
    <div style="font-weight:900">Ranking</div>
    <div class="muted" style="font-size:12px">SUM(score_snapshot) theo week</div>
  </div>
  <div class="bd">
    <?php if (empty($rows)): ?>
      <div class="muted">Không có dữ liệu.</div>
    <?php else: ?>
      <table class="table">
        <thead>
          <tr>
            <th>Hạng</th>
            <th>Lớp</th>
            <th>Khối</th>
            <th>Tổng điểm</th>
            <th>Vi phạm</th>
            <th>Thành tích</th>
          </tr>
        </thead>
        <tbody>
          <?php $rank=0; foreach ($rows as $r): $rank++; ?>
            <tr>
              <td><b>#<?= $rank ?></b></td>
              <td>
                <a href="<?= h(url('/public/classes.php')) ?>?set=<?= (int)$r['class_id'] ?>" style="font-weight:900">
                  <?= h($r['name']) ?>
                </a>
                <div class="muted" style="font-size:12px">id <?= (int)$r['class_id'] ?></div>
              </td>
              <td><?= (int)$r['grade'] ?></td>
              <td><b><?= (int)$r['total_score'] ?></b></td>
              <td>
                <span class="chip bad"><?= (int)$r['total_violations'] ?></span>
                <span class="muted">(<?= (int)$r['sum_violation'] ?>đ)</span>
              </td>
              <td>
                <span class="chip ok"><?= (int)$r['total_achievements'] ?></span>
                <span class="muted">(<?= (int)$r['sum_achievement'] ?>đ)</span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<?php page_footer(); ?>
