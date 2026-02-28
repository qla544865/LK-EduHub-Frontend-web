<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();
auto_close_expired_weeks();

$week_id  = (int)($_SESSION['week_id'] ?? 0);
$class_id = (int)($_SESSION['class_id'] ?? 0);
$year_id  = (int)($_SESSION['year_id'] ?? 0);

if ($week_id <= 0) { flash_set('warning','Chưa chọn tuần.'); redirect('/public/weeks.php'); }
if ($class_id <= 0) { flash_set('warning','Chưa chọn lớp.'); redirect('/public/classes.php'); }

$class = one('SELECT class_id, name, grade FROM classes WHERE class_id=:id', [':id'=>$class_id]);
$week  = one('SELECT week_id, week_number, start_date, end_date, status FROM thi_dua_weeks WHERE week_id=:id', [':id'=>$week_id]);

if (!$class || !$week) {
  flash_set('danger','Không tìm thấy lớp hoặc tuần.');
  redirect('/public/classes.php');
}

$week_locked = week_is_locked($week);

$categories = all_rows(
  "SELECT c.category_id, c.name, c.type, c.score, c.description,
          COALESCE(c.scope,'CLASS') AS scope,
          COALESCE(c.is_severe,false) AS is_severe,
          s.name AS section_name, COALESCE(s.sort_order,999) AS section_order
   FROM thi_dua_categories c
   LEFT JOIN thi_dua_sections s ON s.section_id = c.section_id
   WHERE c.is_active=true
   ORDER BY COALESCE(s.sort_order,999), s.name NULLS LAST, c.type, c.score ASC, c.name"
);

$students = all_rows(
  'SELECT student_id, full_name FROM students WHERE class_id=:c ORDER BY full_name',
  [':c'=>$class_id]
);

/**
 * Add record
 * - M chỉ chọn 1: điểm trừ HOẶC điểm cộng
 * - Tick HS => tạo 1 record / 1 HS, qty forced = 1
 * - Không tick HS => record của lớp, qty = 1 (vì m muốn qty là số HS auto, readonly)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_record'])) {
  if ($week_locked) { flash_set('warning','Tuần đã khóa, không thể tạo/sửa record.'); redirect('/public/score.php'); }

  $catV = (int)($_POST['category_violation'] ?? 0);
  $catA = (int)($_POST['category_achievement'] ?? 0);

  if ($catV > 0 && $catA > 0) {
    flash_set('warning','Chỉ chọn 1 trong 2: Điểm trừ hoặc Điểm cộng.');
    redirect('/public/score.php');
  }
  $category_id = $catV > 0 ? $catV : $catA;
  if ($category_id <= 0) {
    flash_set('warning','Vui lòng chọn danh mục điểm trừ hoặc điểm cộng.');
    redirect('/public/score.php');
  }

  // tickbox -> student_ids[] always array
  $student_ids = $_POST['student_ids'] ?? [];
  if (!is_array($student_ids)) $student_ids = [$student_ids];
  $student_ids = array_values(array_filter(array_map(function($v){
    $v = trim((string)$v);
    if ($v === '') return null;
    $iv = (int)$v;
    return $iv > 0 ? $iv : null;
  }, $student_ids)));

  // qty là số HS (readonly), backend vẫn normalize:
  $qty_input = max(1, (int)($_POST['qty'] ?? 1));
  $desc = trim($_POST['description'] ?? '');

  $cat = one(
    "SELECT category_id, type, score,
            COALESCE(is_severe,false) AS is_severe,
            COALESCE(scope,'CLASS') AS scope
     FROM thi_dua_categories
     WHERE category_id=:id",
    [':id'=>$category_id]
  );

  if (!$cat) {
    flash_set('warning','Danh mục không tồn tại.');
    redirect('/public/score.php');
  }

  $scope = strtoupper((string)($cat['scope'] ?? 'CLASS'));
  $has_students = !empty($student_ids);

  // Scope validation (giữ để tránh chấm sai)
  if ($has_students && !in_array($scope, ['STUDENT','BOTH'], true)) {
    flash_set('warning','Danh mục này là lỗi của lớp. Hãy bỏ tick học sinh.');
    redirect('/public/score.php');
  }
  if (!$has_students && !in_array($scope, ['CLASS','BOTH'], true)) {
    flash_set('warning','Danh mục này là lỗi cá nhân. Hãy tick học sinh.');
    redirect('/public/score.php');
  }

  try {
    $is_severe = (bool)($cat['is_severe'] ?? false);
    $baseScore = (int)($cat['score'] ?? 0);

    $role = (string)(current_user()['role'] ?? '');
    $status = (strtoupper($role) === 'ADMIN') ? 'APPROVED' : 'PENDING';

    $createdIds = [];

    if ($has_students) {
      foreach ($student_ids as $sid) {
        // 1 record / 1 HS
        $snap = $is_severe ? 0 : ($baseScore * 1);

        $row = one(
          "INSERT INTO thi_dua_records(student_id, class_id, category_id, score_snapshot, description, status, week_id, created_by)
           VALUES (:sid, :cid, :cat, :score, :desc, :st, :wid, :by)
           RETURNING record_id",
          [
            ':sid' => $sid,
            ':cid' => $class_id,
            ':cat' => $category_id,
            ':score' => $snap,
            ':desc' => $desc,
            ':st' => $status,
            ':wid' => $week_id,
            ':by' => current_user()['user_id'] ?? null,
          ]
        );

        $rid = (int)($row['record_id'] ?? 0);
        if ($rid) $createdIds[] = $rid;

        // evidence attach cho từng record
        if ($rid && !empty($_FILES['evidence'])) {
          $saved = save_record_attachments($rid, $_FILES['evidence'], 'web');
          foreach ($saved as $a) {
            q('INSERT INTO attachments(record_id, type, url, source) VALUES (:rid,:tp,:url,:src)', [
              ':rid' => $rid,
              ':tp'  => $a['type'] ?? null,
              ':url' => $a['url'],
              ':src' => $a['source'] ?? 'web',
            ]);
          }
        }
      }
    } else {
      // record lớp (qty = 1 theo yêu cầu "Số học sinh auto")
      $snap = $is_severe ? 0 : ($baseScore * 1);

      $row = one(
        "INSERT INTO thi_dua_records(student_id, class_id, category_id, score_snapshot, description, status, week_id, created_by)
         VALUES (NULL, :cid, :cat, :score, :desc, :st, :wid, :by)
         RETURNING record_id",
        [
          ':cid' => $class_id,
          ':cat' => $category_id,
          ':score' => $snap,
          ':desc' => $desc,
          ':st' => $status,
          ':wid' => $week_id,
          ':by' => current_user()['user_id'] ?? null,
        ]
      );

      $rid = (int)($row['record_id'] ?? 0);
      if ($rid) $createdIds[] = $rid;

      if ($rid && !empty($_FILES['evidence'])) {
        $saved = save_record_attachments($rid, $_FILES['evidence'], 'web');
        foreach ($saved as $a) {
          q('INSERT INTO attachments(record_id, type, url, source) VALUES (:rid,:tp,:url,:src)', [
            ':rid' => $rid,
            ':tp'  => $a['type'] ?? null,
            ':url' => $a['url'],
            ':src' => $a['source'] ?? 'web',
          ]);
        }
      }
    }

    $cnt = count($createdIds);
    if ($cnt <= 0) flash_set('danger','Không tạo được record.');
    else if ($status === 'APPROVED') flash_set('success', $cnt>1 ? "Đã ghi $cnt record (APPROVED)." : 'Đã ghi record (APPROVED).');
    else flash_set('success', $cnt>1 ? "Đã gửi $cnt record (PENDING) chờ Admin duyệt." : 'Đã gửi record (PENDING) chờ Admin duyệt.');

  } catch (Throwable $e) {
    flash_set('danger','Lỗi ghi record: ' . $e->getMessage());
  }

  redirect('/public/score.php');
}

// KPI tuần: tách base / cộng / trừ (chỉ APPROVED để số “đúng thực tế”)
// Nếu m muốn tính cả PENDING thì đổi r.status='APPROVED' -> TRUE
$kpi = one(
  "SELECT
      CAST(:base AS INT) + COALESCE(SUM(r.score_snapshot),0) AS total_score,
      COALESCE(SUM(CASE WHEN r.score_snapshot > 0 THEN r.score_snapshot ELSE 0 END),0) AS plus_score,
      COALESCE(SUM(CASE WHEN r.score_snapshot < 0 THEN r.score_snapshot ELSE 0 END),0) AS minus_score,
      COALESCE(SUM(CASE WHEN c.type='VIOLATION' THEN 1 ELSE 0 END),0) AS total_violations,
      COALESCE(SUM(CASE WHEN c.type='ACHIEVEMENT' THEN 1 ELSE 0 END),0) AS total_achievements
   FROM thi_dua_records r
   JOIN thi_dua_categories c ON c.category_id=r.category_id
   WHERE r.class_id=:cid AND r.week_id=:wid",
  [':cid'=>$class_id, ':wid'=>$week_id, ':base'=>(int)$THIDUA_BASE_SCORE]
);


$records = all_rows(
  "SELECT r.record_id, r.status, r.score_snapshot, r.description, r.created_at,
          c.name AS category_name, c.type, COALESCE(c.is_severe,false) AS is_severe,
          s.full_name AS student_name,
          u.username AS created_by_name,
          (SELECT COUNT(*) FROM attachments a WHERE a.record_id=r.record_id) AS att_count
   FROM thi_dua_records r
   JOIN thi_dua_categories c ON c.category_id=r.category_id
   LEFT JOIN students s ON s.student_id=r.student_id
   LEFT JOIN users u ON u.user_id=r.created_by
   WHERE r.class_id=:cid AND r.week_id=:wid
   ORDER BY r.created_at DESC
   LIMIT 80",
  [':cid'=>$class_id, ':wid'=>$week_id]
);
$plus  = (int)($kpi['plus_score'] ?? 0);
$minus = (int)($kpi['minus_score'] ?? 0); // âm
$total = (int)($kpi['total_score'] ?? $THIDUA_BASE_SCORE);
page_header('Chấm', ['active'=>'classes']);
?>

<div class="title">
  <div>
    <h1>Chấm thi đua — <?= h($class['name']) ?></h1>
    <div class="sub">
      Tuần <b>#<?= h($week['week_number']) ?></b> (<?= h($week['start_date']) ?> → <?= h($week['end_date']) ?>).
    </div>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/classes.php')) ?>">Đổi lớp</a>
    <a class="btn" href="<?= h(url('/public/approvals.php')) ?>">Đi duyệt</a>
    <a class="btn ghost" href="<?= h(url('/public/charts.php')) ?>">Biểu đồ</a>
  </div>
</div>

<!-- KPI rõ ràng: Base / Cộng / Trừ / Tổng -->
<div class="kpi" style="margin-bottom:14px">
  <div class="k">
    <div class="t">Điểm ban đầu</div>
    <div class="n" style="color:#2563eb"><b><?= (int)($kpi['base_score'] ?? $THIDUA_BASE_SCORE) ?></b></div>
  </div>
  <div>Điểm cộng</div>
  <div style="color:#16a34a;font-weight:900">+<?= $plus ?></div>
  <div>Điểm trừ</div>
  <div style="color:#dc2626;font-weight:900"><?= $minus ?></div>
  <div>Tổng điểm tuần</div>
  <div style="font-weight:900"><?= $total ?></div>
</div>

<div class="grid">
  <div class="card" style="grid-column:span 12">
    <div class="hd">
      <div style="font-weight:900">Tạo record</div>
      <div class="muted" style="font-size:12px">BCH chấm sẽ <b>PENDING</b> — Admin duyệt sau</div>
    </div>

    <div class="bd">
      <form method="post" id="recordForm" enctype="multipart/form-data">
        <input type="hidden" name="add_record" value="1"/>

        <!-- 2 dropdown rõ ràng -->
        <div class="row">
          <div class="field" style="flex:1">
            <label>Điểm trừ (VIOLATION)</label>
            <select name="category_violation" id="catViolation" <?= $week_locked ? "disabled" : "" ?>>
              <option value="">-- chọn điểm trừ --</option>
              <?php foreach ($categories as $c):
                if (strtoupper((string)$c['type']) !== 'VIOLATION') continue;
                $isSev = (bool)($c['is_severe'] ?? false);
                $sc = (int)($c['score'] ?? 0);
                $scope = strtoupper((string)($c['scope'] ?? 'CLASS'));
                $labelPoints = $isSev ? 'Mời PHHS' : (($sc>=0?'+':'') . $sc . 'đ');
              ?>
                <option value="<?= (int)$c['category_id'] ?>"
                        data-score="<?= $sc ?>"
                        data-type="VIOLATION"
                        data-scope="<?= h($scope) ?>"
                        data-severe="<?= $isSev ? '1' : '0' ?>">
                  <?= h($c['name']) ?> (<?= h($labelPoints) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field" style="flex:1">
            <label>Điểm cộng (ACHIEVEMENT)</label>
            <select name="category_achievement" id="catAchievement" <?= $week_locked ? "disabled" : "" ?>>
              <option value="">-- chọn điểm cộng --</option>
              <?php foreach ($categories as $c):
                if (strtoupper((string)$c['type']) !== 'ACHIEVEMENT') continue;
                $isSev = (bool)($c['is_severe'] ?? false);
                $sc = (int)($c['score'] ?? 0);
                $scope = strtoupper((string)($c['scope'] ?? 'CLASS'));
                $labelPoints = $isSev ? 'Mời PHHS' : (($sc>=0?'+':'') . $sc . 'đ');
              ?>
                <option value="<?= (int)$c['category_id'] ?>"
                        data-score="<?= $sc ?>"
                        data-type="ACHIEVEMENT"
                        data-scope="<?= h($scope) ?>"
                        data-severe="<?= $isSev ? '1' : '0' ?>">
                  <?= h($c['name']) ?> (<?= h($labelPoints) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- Tick học sinh -->
        <div class="row" style="margin-top:10px">
          <div class="field" style="flex:2">
            <label style="display:flex;justify-content:space-between;align-items:center;gap:10px">
              <span>Học sinh (tick nếu lỗi cá nhân)</span>
              <span class="chip ok" style="padding:6px 10px;border-radius:999px">Đã chọn: <b id="studentCount">0</b></span>
            </label>

            <div id="studentBox" style="border:1px solid rgba(0,0,0,.08);background:#f7fbff;border-radius:14px;padding:10px">
              <input type="text" id="studentSearch" placeholder="Tìm học sinh..." <?= $week_locked ? "disabled" : "" ?>
                     style="width:100%;padding:10px 12px;border-radius:12px;border:1px solid rgba(0,0,0,.10);outline:none"/>

              <div id="studentList" style="margin-top:10px;max-height:220px;overflow:auto;border-radius:12px">
                <?php foreach ($students as $s): ?>
                  <label class="student-item" style="display:flex;gap:10px;align-items:center;padding:8px 10px;border-radius:10px;cursor:pointer">
                    <input type="checkbox" class="studentCheck" name="student_ids[]" value="<?= (int)$s['student_id'] ?>" <?= $week_locked ? "disabled" : "" ?>/>
                    <span><?= h($s['full_name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>

              <div class="row" style="justify-content:space-between;align-items:center;margin-top:8px">
                <div class="muted" style="font-size:12px">Tip: tick nhiều học sinh nếu lỗi ảnh hưởng nhiều bạn.</div>
                <button type="button" class="btn ghost" id="clearStudents" style="padding:8px 10px" <?= $week_locked ? "disabled" : "" ?>>Bỏ chọn HS</button>
              </div>
            </div>
          </div>
        </div>

        <!-- mô tả + số HS + preview -->
        <div class="row" style="margin-top:12px;align-items:flex-end">
          <div class="field" style="flex:2">
            <label>Mô tả (lý do)</label>
            <input name="description" placeholder="vd: Đi học trễ 5 phút / Lý do điểm cộng..." <?= $week_locked ? "disabled" : "" ?>/>
          </div>

          <div class="field" style="max-width:170px">
            <label id="qtyLabel">Số học sinh</label>
            <input type="number" id="qtyInp" name="qty" min="1" value="1" readonly <?= $week_locked ? "disabled" : "" ?>/>
          </div>
          <div class="field" style="max-width:260px">
            <label id="previewLabel"
                  style="display:flex;align-items:center;justify-content:space-between;gap:10px">
              <span>Tạm tính</span>

              <span class="muted" style="font-size:12px;display:flex;align-items:center;gap:10px;white-space:nowrap">
                <span><span style="color:#2563eb;font-weight:700">■</span> Ban đầu</span>
                <span><span style="color:#16a34a;font-weight:700">■</span> Cộng</span>
                <span><span style="color:#dc2626;font-weight:700">■</span> Trừ</span>
              </span>
            </label>
            <div id="preview" class="chip neutral"
                style="height:48px;display:flex;align-items:center;padding:0 14px;border-radius:14px">
              0 điểm
            </div>
          </div>
          <div class="field" style="max-width:220px;justify-content:flex-end">
            <label>&nbsp;</label>
            <button class="btn" type="submit"
                    style="height:48px;width:100%"
                    <?= $week_locked ? "disabled" : "" ?>>
              Ghi record
            </button>
          </div>
        </div>

        <div class="row" style="margin-top:12px;align-items:flex-end">
          <div class="field" style="flex:2">
            <label>Bằng chứng (tuỳ chọn)</label>
            <input type="file" name="evidence[]" multiple accept="image/*,application/pdf" <?= $week_locked ? "disabled" : "" ?>/>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- LOG -->
  <div class="card" style="grid-column:span 12">
    <div class="hd">
      <div style="font-weight:900">Log record tuần này</div>
      <div class="muted" style="font-size:12px"><?= count($records) ?> mục gần nhất</div>
    </div>
    <div class="bd">
      <?php if (empty($records)): ?>
        <div class="muted">Chưa có record nào cho lớp này trong tuần này.</div>
      <?php else: ?>
        <table class="table">
          <thead>
            <tr>
              <th>Thời gian</th>
              <th>Danh mục</th>
              <th>Học sinh</th>
              <th>Điểm</th>
              <th>Status</th>
              <th>Minh chứng</th>
              <th>Người tạo</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($records as $r): ?>
              <?php
                $st = (string)($r['status'] ?? 'PENDING');
                $chip = 'chip warn';
                if ($st === 'APPROVED') $chip = 'chip ok';
                if ($st === 'REJECTED') $chip = 'chip bad';
              ?>
              <tr>
                <td><?= h($r['created_at']) ?></td>
                <td>
                  <?php if ((bool)($r['is_severe'] ?? false)): ?>
                    <span class="chip danger">Mời PHHS</span>
                  <?php endif; ?>
                  <b><?= h($r['category_name']) ?></b>
                  <?php if (!empty($r['description'])): ?>
                    <div class="muted" style="font-size:12px"><?= h($r['description']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= h($r['student_name'] ?? '-') ?></td>
                <td>
                  <?php if ((bool)($r['is_severe'] ?? false)): ?>
                    <b style="color:#b42318">Mời PHHS</b>
                  <?php else: ?>
                    <?php $val = (int)$r['score_snapshot']; ?>
                    <b style="color:<?= $val>0?'#16a34a':($val<0?'#dc2626':'#2563eb') ?>">
                      <?= ($val>0?'+':'') . $val ?>
                    </b>
                  <?php endif; ?>
                </td>
                <td><span class="<?= $chip ?>"><?= h($st) ?></span></td>
                <td>
                  <?php $cnt = (int)($r['att_count'] ?? 0); ?>
                  <?php if ($cnt > 0): ?>
                    <a href="<?= h(url('/public/record.php?record_id=' . (int)$r['record_id'])) ?>"><b><?= $cnt ?></b> file</a>
                  <?php else: ?>
                    <span class="muted">-</span>
                  <?php endif; ?>
                </td>
                <td><?= h($r['created_by_name'] ?? '-') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
(function(){
  const vSel = document.getElementById('catViolation');
  const aSel = document.getElementById('catAchievement');

  const qtyInp = document.getElementById('qtyInp');
  const prev = document.getElementById('preview');
  const prevLabel = document.getElementById('previewLabel');

  const studentSearch = document.getElementById('studentSearch');
  const studentCountEl = document.getElementById('studentCount');
  const clearBtn = document.getElementById('clearStudents');

  const allChecks = () => Array.from(document.querySelectorAll('.studentCheck'));

  function selectedCount(){
    return allChecks().filter(x => x.checked).length;
  }

  function syncQty(){
    const c = selectedCount();
    if (studentCountEl) studentCountEl.textContent = String(c);
    if (qtyInp) qtyInp.value = String(Math.max(1, c));
  }

  function clearStudents(){
    allChecks().forEach(x => x.checked = false);
    syncQty();
  }

  function selectedOpt(){
    const ov = vSel?.selectedOptions?.[0];
    const oa = aSel?.selectedOptions?.[0];
    if (ov && vSel.value) return ov;
    if (oa && aSel.value) return oa;
    return null;
  }

  // Lọc option theo scope dựa vào việc có tick HS hay không
  function applyScopeFilter(){
    const hasStudents = selectedCount() > 0;
    const need = hasStudents ? 'STUDENT' : 'CLASS';

    [vSel, aSel].forEach(sel => {
      if (!sel) return;
      Array.from(sel.options).forEach(o => {
        if (!o.value) return;
        const scope = String(o.dataset.scope || 'CLASS').toUpperCase();
        const show = (scope === 'BOTH') || (scope === need);
        o.hidden = !show;
      });

      const opt = sel.selectedOptions?.[0];
      if (opt && opt.hidden) sel.value = '';
    });
  }

  function updPreview(){
    const opt = selectedOpt();
    if (!opt) {
      prevLabel.textContent = 'Tạm tính';
      prev.textContent = '0 điểm';
      prev.className = 'chip neutral';
      return;
    }

    const isSevere = String(opt.dataset.severe || '0') === '1';
    const base = Number(opt.dataset.score || 0);

    const qty = Math.max(1, selectedCount());

    if (isSevere) {
      prevLabel.textContent = 'Cảnh báo';
      prev.textContent = 'Mời PHHS';
      prev.className = 'chip bad';
      return;
    }

    const total = base * qty;
    prevLabel.textContent = 'Tạm tính';
    prev.textContent = (total>=0?'+':'') + total + ' điểm';

    // màu chip theo cộng/trừ
    if (total > 0) prev.className = 'chip good';
    else if (total < 0) prev.className = 'chip bad';
    else prev.className = 'chip neutral';
  }

  // Khi chọn điểm trừ => clear điểm cộng (và ngược lại)
  vSel?.addEventListener('change', () => {
    if (vSel.value) aSel.value = '';
    updPreview();
  });
  aSel?.addEventListener('change', () => {
    if (aSel.value) vSel.value = '';
    updPreview();
  });

  // tick HS
  document.addEventListener('change', (e) => {
    if (!e.target.classList || !e.target.classList.contains('studentCheck')) return;
    syncQty();
    applyScopeFilter();
    updPreview();
  });

  clearBtn?.addEventListener('click', () => {
    clearStudents();
    applyScopeFilter();
    updPreview();
  });

  // search HS
  studentSearch?.addEventListener('input', () => {
    const q = studentSearch.value.trim().toLowerCase();
    document.querySelectorAll('.student-item').forEach(item => {
      const name = item.innerText.toLowerCase();
      item.style.display = name.includes(q) ? '' : 'none';
    });
  });

  // init
  syncQty();
  applyScopeFilter();
  updPreview();
})();
</script>

<?php page_footer(); ?>
