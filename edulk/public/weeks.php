<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

// Handle select week
if (isset($_GET['set'])) {
  $_SESSION['week_id'] = (int)$_GET['set'];
  flash_set('success','Đã chọn tuần.');
  redirect('/public/classes.php');
}

// Pick school year
$years = all_rows('SELECT school_year_id, code, status, start_date, end_date FROM school_years ORDER BY start_date DESC');
if (empty($years)) {
  page_header('Tuần', ['active' => 'weeks']);
  echo "<div class='card'><div class='bd'>Chưa có năm học. Vui lòng import schema vào PostgreSQL trước.</div></div>";
  page_footer();
  exit;
}

$year_id = (int)($_GET['year_id'] ?? ($_SESSION['year_id'] ?? 0));
if ($year_id <= 0) {
  // ưu tiên ACTIVE
  foreach ($years as $y) {
    if (($y['status'] ?? '') === 'ACTIVE') { $year_id = (int)$y['school_year_id']; break; }
  }
  if ($year_id <= 0) $year_id = (int)$years[0]['school_year_id'];
}
$_SESSION['year_id'] = $year_id;

// Create week (admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_week'])) {
  // Nếu form có gửi year_id thì ưu tiên
  $post_year_id = (int)($_POST['year_id'] ?? 0);
  if ($post_year_id > 0) {
    $year_id = $post_year_id;
    $_SESSION['year_id'] = $year_id;
  }

  $week_number = (int)($_POST['week_number'] ?? 0);
  $start_date = $_POST['start_date'] ?? '';
  $end_date = $_POST['end_date'] ?? '';
  if ($week_number <= 0 || !$start_date || !$end_date) {
    flash_set('warning','Vui lòng nhập đầy đủ thông tin tuần.');
  } else {
    try {
      q('INSERT INTO thi_dua_weeks(school_year_id, week_number, start_date, end_date, status, created_by) VALUES (:y,:w,:s,:e,:st,:cb)', [
        ':y' => $year_id,
        ':w' => $week_number,
        ':s' => $start_date,
        ':e' => $end_date,
        ':st' => 'OPEN',
        ':cb' => current_user()['user_id'] ?? null,
      ]);
      // auto chọn tuần vừa tạo
      $new = one('SELECT week_id FROM thi_dua_weeks WHERE school_year_id=:y AND week_number=:w LIMIT 1', [':y'=>$year_id, ':w'=>$week_number]);
      if ($new && !empty($new['week_id'])) {
        $_SESSION['week_id'] = (int)$new['week_id'];
      }
      flash_set('success','Đã tạo tuần và tự động chọn tuần mới.');
    } catch (Throwable $e) {
      flash_set('danger','Tạo tuần thất bại. Tuần có thể bị trùng hoặc ngày chưa hợp lệ.');
    }
  }
  redirect('/public/weeks.php?year_id=' . $year_id);
}

$weeks = all_rows('SELECT week_id, week_number, start_date, end_date, status FROM thi_dua_weeks WHERE school_year_id = :y ORDER BY week_number', [':y' => $year_id]);
$selected_week = (int)($_SESSION['week_id'] ?? 0);

page_header('Tuần', ['active' => 'weeks']);
?>

<div class="h1">
  <div>
    <h1>Chọn tuần thi đua</h1>
    <div class="sub">Chọn tuần để chấm và xem xếp hạng.</div>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/leaderboard.php')) ?>">Xem xếp hạng</a>
    <a class="btn" href="<?= h(url('/public/classes.php')) ?>">Chọn lớp</a>
  </div>
</div>

<div class="card">
  <div class="hd">
    <div style="font-weight:900">Năm học</div>
  </div>
  <div class="bd">
    <div class="row">
      <form method="get" class="row" style="align-items:end;flex:1">
        <div class="field">
          <label>Chọn năm học</label>
          <select name="year_id" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
              <option value="<?= (int)$y['school_year_id'] ?>" <?= ((int)$y['school_year_id']===$year_id?'selected':'') ?>>
                <?= h($y['code']) ?> (<?= h($y['status']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>
      <div class="field" style="max-width:260px">
        <label>Đang chọn</label>
        <div class="chip <?= $selected_week? 'ok':'' ?>" style="padding:12px 14px;border-radius:14px">
          <?= $selected_week ? ('Week ID: ' . $selected_week) : 'Chưa chọn tuần' ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="grid" style="margin-top:14px">
  <div class="card" style="grid-column:span 12">
    <div class="hd">
      <div style="font-weight:900">Danh sách tuần</div>
    </div>
    <div class="bd">
      <?php if (empty($weeks)): ?>
        <div class="muted">Chưa có tuần. Tạo một tuần mới ở khung bên dưới.</div>
      <?php else: ?>
        <table class="table">
          <thead>
            <tr>
              <th>Tuần</th>
              <th>Thời gian</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($weeks as $w): ?>
              <?php $is = ((int)$w['week_id'] === $selected_week); ?>
              <tr>
                <td><b>#<?= (int)$w['week_number'] ?></b></td>
                <td><?= h($w['start_date']) ?> → <?= h($w['end_date']) ?></td>
                <td>
                  <?php if (($w['status'] ?? '') === 'OPEN'): ?>
                    <span class="chip ok">OPEN</span>
                  <?php else: ?>
                    <span class="chip warn"><?= h($w['status']) ?></span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right">
                  <a class="btn <?= $is ? 'ghost':'' ?>" href="<?= h(url('/public/weeks.php')) ?>?year_id=<?= $year_id ?>&set=<?= (int)$w['week_id'] ?>">
                    <?= $is ? 'Đang chọn' : 'Chọn tuần' ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="card" style="grid-column:span 12">
    <div class="hd">
      <div style="font-weight:900">Tạo tuần</div>
    </div>
    <div class="bd">
      <form method="post">
        <input type="hidden" name="create_week" value="1"/>
        <input type="hidden" name="year_id" value="<?= (int)$year_id ?>"/>
        <div class="row">
          <div class="field">
            <label>Week number</label>
            <input type="number" name="week_number" min="1" placeholder="1"/>
          </div>
          <div class="field">
            <label>Start date</label>
            <input type="date" name="start_date"/>
          </div>
          <div class="field">
            <label>End date</label>
            <input type="date" name="end_date"/>
          </div>
          <div class="field" style="max-width:220px;justify-content:flex-end">
            <label>&nbsp;</label>
            <button class="btn" type="submit">Tạo tuần</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<?php page_footer(); ?>
