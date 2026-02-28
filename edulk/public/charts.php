<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

$year_id = (int)($_SESSION['year_id'] ?? 0);
if ($year_id <= 0) {
  $y = one("SELECT school_year_id FROM school_years ORDER BY created_at DESC LIMIT 1");
  $year_id = (int)($y['school_year_id'] ?? 0);
  if ($year_id > 0) $_SESSION['year_id'] = $year_id;
}

$classes = all_rows(
  "SELECT class_id, name, grade FROM classes WHERE school_year_id=:y ORDER BY grade, name",
  [':y'=>$year_id]
);

$weeks = all_rows(
  "SELECT week_id, week_number, start_date, end_date, status
   FROM thi_dua_weeks
   WHERE school_year_id=:y
   ORDER BY week_number",
  [':y'=>$year_id]
);

// pick class + week
$sel_class_id = (int)($_GET['class_id'] ?? ($_SESSION['class_id'] ?? 0));
if ($sel_class_id <= 0 && !empty($classes)) $sel_class_id = (int)$classes[0]['class_id'];

$sel_week_id = (int)($_GET['week_id'] ?? ($_SESSION['week_id'] ?? 0));
if ($sel_week_id <= 0 && !empty($weeks)) $sel_week_id = (int)$weeks[0]['week_id'];

// fetch breakdown for selected WEEK (APPROVED only)
$weekBreak = one(
  "SELECT
      CAST(:base AS BIGINT) AS base_score,
      COALESCE(SUM(CASE WHEN r.status='APPROVED' AND r.score_snapshot > 0 THEN r.score_snapshot ELSE 0 END),0) AS plus_score,
      COALESCE(SUM(CASE WHEN r.status='APPROVED' AND r.score_snapshot < 0 THEN r.score_snapshot ELSE 0 END),0) AS minus_score,
      CAST(:base AS BIGINT) + COALESCE(SUM(CASE WHEN r.status='APPROVED' THEN r.score_snapshot ELSE 0 END),0) AS total_score
   FROM thi_dua_records r
   WHERE r.class_id=:cid AND r.week_id=:wid",
  [':base'=>(int)$THIDUA_BASE_SCORE, ':cid'=>$sel_class_id, ':wid'=>$sel_week_id]
);


$weekInfo = one(
  "SELECT week_number, start_date, end_date FROM thi_dua_weeks WHERE week_id=:id",
  [':id'=>$sel_week_id]
);

// fetch breakdown for TOTAL ALL WEEKS (APPROVED only)
// base nhân theo số tuần trong năm học
$countWeeks = (int)(one("SELECT COUNT(*) AS c FROM thi_dua_weeks WHERE school_year_id=:y", [':y'=>$year_id])['c'] ?? 0);
$totalBase = (int)$THIDUA_BASE_SCORE * max(1, $countWeeks);

$totalBreak = one(
  "SELECT
      CAST(:base AS BIGINT) AS base_score,
      COALESCE(SUM(CASE WHEN r.status='APPROVED' AND r.score_snapshot > 0 THEN r.score_snapshot ELSE 0 END),0) AS plus_score,
      COALESCE(SUM(CASE WHEN r.status='APPROVED' AND r.score_snapshot < 0 THEN r.score_snapshot ELSE 0 END),0) AS minus_score,
      CAST(:base AS BIGINT) + COALESCE(SUM(CASE WHEN r.status='APPROVED' THEN r.score_snapshot ELSE 0 END),0) AS total_score
   FROM thi_dua_records r
   JOIN thi_dua_weeks w ON w.week_id=r.week_id
   WHERE r.class_id=:cid AND w.school_year_id=:y",
  [':base'=>$totalBase, ':cid'=>$sel_class_id, ':y'=>$year_id]
);


page_header('Biểu đồ', ['active'=>'charts']);

$baseW  = (int)($weekBreak['base_score'] ?? (int)$THIDUA_BASE_SCORE);
$plusW  = (int)($weekBreak['plus_score'] ?? 0);
$minusW = (int)($weekBreak['minus_score'] ?? 0); // âm
$totalW = (int)($weekBreak['total_score'] ?? $baseW);

$baseT  = (int)($totalBreak['base_score'] ?? $totalBase);
$plusT  = (int)($totalBreak['plus_score'] ?? 0);
$minusT = (int)($totalBreak['minus_score'] ?? 0); // âm
$totalT = (int)($totalBreak['total_score'] ?? $baseT);
?>

<div class="title">
  <div>
    <h1>Biểu đồ điểm thi đua</h1>
    <div class="sub">Chọn lớp + tuần, rồi chọn loại biểu đồ (Cột / Quạt tròn).</div>
  </div>
</div>

<div class="grid">

  <div class="card" style="grid-column:span 12">
    <div class="hd">
      <div style="font-weight:900">Bộ lọc</div>
      <div class="muted" style="font-size:12px">Đổi lớp / tuần để xem thống kê</div>
    </div>
    <div class="bd">
      <form method="get" class="row" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
        <div class="field" style="max-width:260px">
          <label>Lớp</label>
          <select name="class_id" onchange="this.form.submit()">
            <?php foreach ($classes as $c): ?>
              <option value="<?= (int)$c['class_id'] ?>" <?= ((int)$c['class_id']===$sel_class_id?'selected':'') ?>>
                <?= h($c['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field" style="max-width:260px">
          <label>Tuần</label>
          <select name="week_id" onchange="this.form.submit()">
            <?php foreach ($weeks as $w): ?>
              <option value="<?= (int)$w['week_id'] ?>" <?= ((int)$w['week_id']===$sel_week_id?'selected':'') ?>>
                Tuần <?= (int)$w['week_number'] ?> (<?= h($w['start_date']) ?> → <?= h($w['end_date']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field" style="max-width:220px">
          <label>Chú thích màu</label>
          <div class="muted" style="font-size:13px;line-height:1.8">
            <span style="color:#2563eb;font-weight:900">■</span> Ban đầu
            &nbsp; <span style="color:#16a34a;font-weight:900">■</span> Cộng
            &nbsp; <span style="color:#dc2626;font-weight:900">■</span> Trừ
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- WEEK -->
  <div class="card" style="grid-column:span 12">
    <div class="hd" style="display:flex;justify-content:space-between;align-items:center;gap:10px">
      <div>
        <div style="font-weight:900">Điểm tuần (Tuần <?= (int)($weekInfo['week_number'] ?? 0) ?>)</div>
      </div>
      <div class="row" style="gap:10px;align-items:flex-end">
        <div class="field" style="max-width:190px;margin:0">
          <label>Loại biểu đồ</label>
          <select id="typeWeek">
            <option value="pie">Quạt tròn</option>
            <option value="bar">Cột</option>
          </select>
        </div>
      </div>
    </div>

    <div class="bd">
      <div class="row" style="gap:12px;flex-wrap:wrap;align-items:stretch">
        <div style="flex:1;min-width:240px">
          <div class="row" style="gap:10px;flex-wrap:wrap">
            <div class="chip ok" style="padding:10px 12px;border-radius:12px">Ban đầu: <b style="color:#2563eb"><?= $baseW ?></b></div>
            <div class="chip good" style="padding:10px 12px;border-radius:12px">Cộng: <b style="color:#16a34a">+<?= $plusW ?></b></div>
            <div class="chip bad" style="padding:10px 12px;border-radius:12px">Trừ: <b style="color:#dc2626"><?= $minusW ?></b></div>
            <div class="chip" style="padding:10px 12px;border-radius:12px">Tổng: <b><?= $totalW ?></b></div>
          </div>

          <div class="muted" style="font-size:12px;margin-top:8px">
          </div>
        </div>

        <div style="flex:1;min-width:320px">
          <div style="height:220px">
            <canvas id="chartWeek"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- TOTAL -->
  <div class="card" style="grid-column:span 12">
    <div class="hd" style="display:flex;justify-content:space-between;align-items:center;gap:10px">
      <div>
        <div style="font-weight:900">Điểm tổng (Tất cả tuần trong năm)</div>
      </div>
      <div class="row" style="gap:10px;align-items:flex-end">
        <div class="field" style="max-width:190px;margin:0">
          <label>Loại biểu đồ</label>
          <select id="typeTotal">
            <option value="pie">Quạt tròn</option>
            <option value="bar">Cột</option>
          </select>
        </div>
      </div>
    </div>

    <div class="bd">
      <div class="row" style="gap:12px;flex-wrap:wrap;align-items:stretch">
        <div style="flex:1;min-width:240px">
          <div class="row" style="gap:10px;flex-wrap:wrap">
            <div class="chip ok" style="padding:10px 12px;border-radius:12px">Ban đầu: <b style="color:#2563eb"><?= $baseT ?></b></div>
            <div class="chip good" style="padding:10px 12px;border-radius:12px">Cộng: <b style="color:#16a34a">+<?= $plusT ?></b></div>
            <div class="chip bad" style="padding:10px 12px;border-radius:12px">Trừ: <b style="color:#dc2626"><?= $minusT ?></b></div>
            <div class="chip" style="padding:10px 12px;border-radius:12px">Tổng: <b><?= $totalT ?></b></div>
          </div>
        </div>

        <div style="flex:1;min-width:320px">
          <div style="height:220px">
            <canvas id="chartTotal"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  const COLORS = {
    base:  '#2563eb', // xanh dương
    plus:  '#16a34a', // xanh lá
    minus: '#dc2626'  // đỏ
  };

  const weekData = {
    base:  <?= json_encode($baseW, JSON_UNESCAPED_UNICODE) ?>,
    plus:  <?= json_encode($plusW, JSON_UNESCAPED_UNICODE) ?>,
    minus: <?= json_encode($minusW, JSON_UNESCAPED_UNICODE) ?> // âm
  };

  const totalData = {
    base:  <?= json_encode($baseT, JSON_UNESCAPED_UNICODE) ?>,
    plus:  <?= json_encode($plusT, JSON_UNESCAPED_UNICODE) ?>,
    minus: <?= json_encode($minusT, JSON_UNESCAPED_UNICODE) ?> // âm
  };

  let chartWeek = null;
  let chartTotal = null;

  function makeDatasetFor(type, d){
    // bar: vẽ 3 cột (base, plus, minus âm)
    if (type === 'bar') {
      return {
        labels: ['Ban đầu', 'Cộng', 'Trừ'],
        datasets: [{
          label: 'Điểm',
          data: [d.base, d.plus, d.minus],
          backgroundColor: [COLORS.base, COLORS.plus, COLORS.minus],
          borderRadius: 10,
          barThickness: 26,
          maxBarThickness: 30
        }]
      };
    }

    // pie: phải dùng trị tuyệt đối cho phần Trừ để vẽ,
    // tooltip sẽ hiển thị dạng -...
    return {
      labels: ['Ban đầu', 'Cộng', 'Trừ'],
      datasets: [{
        label: 'Điểm',
        data: [d.base, d.plus, Math.abs(d.minus)],
        backgroundColor: [COLORS.base, COLORS.plus, COLORS.minus],
        borderWidth: 1
      }]
    };
  }

  function makeOptions(type, d){
    const isPie = type === 'pie';
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'right', // ✅ chú thích bên cạnh
          labels: { boxWidth: 12, boxHeight: 12 }
        },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const label = ctx.label || '';
              let v = ctx.raw ?? 0;
              if (isPie && label === 'Trừ') v = -Math.abs(d.minus);
              if (isPie && label === 'Cộng') v = +Math.abs(d.plus);
              if (isPie && label === 'Ban đầu') v = d.base;
              const sign = v > 0 ? '+' : '';
              return `${label}: ${sign}${v}`;
            }
          }
        }
      },
      scales: type === 'bar' ? {
        y: { beginAtZero: true },
        x: { ticks: { maxRotation: 0 } }
      } : {}
    };
  }

  function renderWeek(type){
    const ctx = document.getElementById('chartWeek');
    if (chartWeek) chartWeek.destroy();
    chartWeek = new Chart(ctx, {
      type,
      data: makeDatasetFor(type, weekData),
      options: makeOptions(type, weekData)
    });
  }

  function renderTotal(type){
    const ctx = document.getElementById('chartTotal');
    if (chartTotal) chartTotal.destroy();
    chartTotal = new Chart(ctx, {
      type,
      data: makeDatasetFor(type, totalData),
      options: makeOptions(type, totalData)
    });
  }

  document.getElementById('typeWeek').addEventListener('change', (e)=>renderWeek(e.target.value));
  document.getElementById('typeTotal').addEventListener('change', (e)=>renderTotal(e.target.value));

  // init
  renderWeek(document.getElementById('typeWeek').value);
  renderTotal(document.getElementById('typeTotal').value);
</script>

<?php page_footer(); ?>
