<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();

$week_id = (int)($_SESSION['week_id'] ?? 0);
$year_id = (int)($_SESSION['year_id'] ?? 0);

if ($year_id <= 0) {
  flash_set('warning','Chưa chọn năm học.');
  redirect('/public/weeks.php');
}

if ($week_id <= 0) {
  flash_set('warning','Chưa chọn tuần.');
  redirect('/public/weeks.php?year_id=' . $year_id);
}

// quick set class
if (isset($_GET['set'])) {
  $_SESSION['class_id'] = (int)$_GET['set'];
  redirect('/public/score.php');
}

$week = one('SELECT week_id, week_number, start_date, end_date FROM thi_dua_weeks WHERE week_id=:w', [':w'=>$week_id]);

// Query tổng điểm theo query mẫu của m
$classes = all_rows(
  'SELECT c.class_id, c.name, c.grade,
          :base + COALESCE(SUM(r.score_snapshot),0) AS total_score
   FROM classes c
   LEFT JOIN thi_dua_records r
     ON r.class_id = c.class_id AND r.week_id = :w
   WHERE c.school_year_id = :y
   GROUP BY c.class_id, c.name, c.grade
   ORDER BY total_score DESC, c.grade, c.name',
  [':w' => $week_id, ':y' => $year_id, ':base' => (int)$THIDUA_BASE_SCORE]
);

page_header('Lớp', ['active'=>'classes']);
?>

<div class="title">
  <div>
    <h1>Chọn lớp</h1>
    <div class="sub">Tuần <b>#<?= h($week['week_number'] ?? '') ?></b> (<?= h($week['start_date'] ?? '') ?> → <?= h($week['end_date'] ?? '') ?>). Base score = <?= (int)$THIDUA_BASE_SCORE ?>.</div>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/weeks.php')) ?>">Đổi tuần</a>
    <a class="btn" href="<?= h(url('/public/leaderboard.php')) ?>">Xếp hạng</a>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Danh sách lớp</div>
    <div class="muted" style="font-size:12px">classes + thi_dua_records (week_id)</div>
  </div>
  <div class="bd">
    <?php if (empty($classes)): ?>
      <div class="muted">Chưa có lớp trong năm học này.</div>
    <?php else: ?>
      <table class="table">
        <thead>
          <tr>
            <th>Hạng</th>
            <th>Lớp</th>
            <th>Khối</th>
            <th>Điểm tuần</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php $rank=0; foreach ($classes as $c): $rank++; ?>
            <tr>
              <td><b>#<?= $rank ?></b></td>
              <td><b><?= h($c['name']) ?></b></td>
              <td><?= (int)$c['grade'] ?></td>
              <td><b><?= (int)$c['total_score'] ?></b></td>
              <td style="text-align:right">
                <a class="btn" href="<?= h(url('/public/classes.php')) ?>?set=<?= (int)$c['class_id'] ?>">Chấm lớp này</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<?php page_footer(); ?>
