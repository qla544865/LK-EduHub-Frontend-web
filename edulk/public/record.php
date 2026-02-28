<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

require_login();
ensure_session();

$record_id = (int)($_GET['record_id'] ?? 0);
if ($record_id <= 0) { flash_set('warning','Thiếu record_id.'); redirect('/public/score.php'); }

$rec = one(
  "SELECT r.record_id, r.status, r.score_snapshot, r.description, r.created_at,
          r.week_id, w.week_number, w.start_date, w.end_date, w.status AS week_status,
          cl.name AS class_name, cl.grade,
          c.name AS category_name, c.type, COALESCE(c.is_severe,false) AS is_severe,
          s.full_name AS student_name,
          u.username AS created_by_name
   FROM thi_dua_records r
   JOIN thi_dua_weeks w ON w.week_id=r.week_id
   JOIN classes cl ON cl.class_id=r.class_id
   JOIN thi_dua_categories c ON c.category_id=r.category_id
   LEFT JOIN students s ON s.student_id=r.student_id
   LEFT JOIN users u ON u.user_id=r.created_by
   WHERE r.record_id=:rid",
  [':rid'=>$record_id]
);

if (!$rec) { flash_set('warning','Không tìm thấy record.'); redirect('/public/score.php'); }

$atts = all_rows('SELECT attachment_id, url, type, source, created_at FROM attachments WHERE record_id=:rid ORDER BY created_at DESC', [':rid'=>$record_id]);
$approvals = all_rows(
  "SELECT a.action, a.note, a.approved_at, u.username AS approved_by
   FROM thi_dua_approvals a
   LEFT JOIN users u ON u.user_id=a.approved_by
   WHERE a.record_id=:rid
   ORDER BY a.approved_at DESC",
  [':rid'=>$record_id]
);

page_header('Chi tiết record', ['active'=>'classes']);
?>

<div class="title">
  <div>
    <h1>Chi tiết record #<?= (int)$rec['record_id'] ?></h1>
    <div class="sub">Lớp <b><?= h($rec['class_name']) ?></b> • Tuần <b>#<?= h($rec['week_number']) ?></b></div>
  </div>
  <div class="row">
    <a class="btn ghost" href="<?= h(url('/public/score.php')) ?>">← Quay lại</a>
    <a class="btn" href="<?= h(url('/public/approvals.php')) ?>">Đi duyệt</a>
  </div>
</div>

<div class="grid">
  <div class="card" style="grid-column:span 12">
    <div class="bd">
      <div class="row" style="align-items:flex-start">
        <div style="flex:2;min-width:260px">
          <div class="muted">Danh mục</div>
          <div style="font-weight:950;font-size:18px;margin-top:4px">
            <?= h($rec['category_name']) ?>
            <?php if ((bool)$rec['is_severe']): ?>
              <span class="chip bad" style="margin-left:8px">Mời PHHS</span>
            <?php endif; ?>
          </div>
          <div class="muted" style="margin-top:6px">
            <?= h($rec['type']) ?> • <?= h($rec['student_name'] ?? 'Lỗi của lớp') ?>
          </div>
          <?php if (!empty($rec['description'])): ?>
            <div style="margin-top:10px"><?= h($rec['description']) ?></div>
          <?php endif; ?>
        </div>

        <div style="min-width:220px">
          <div class="muted">Điểm</div>
          <div style="font-size:26px;font-weight:950;margin-top:4px;color:<?= ((bool)$rec['is_severe'] ? '#b42318' : 'inherit') ?>">
            <?= (bool)$rec['is_severe'] ? 'Mời PHHS' : (int)$rec['score_snapshot'] ?>
          </div>
          <div class="muted" style="margin-top:10px">Status</div>
          <?php
            $st = (string)($rec['status'] ?? 'PENDING');
            $chip = 'chip warn';
            if ($st === 'APPROVED') $chip='chip ok';
            if ($st === 'REJECTED') $chip='chip bad';
          ?>
          <div style="margin-top:6px"><span class="<?= $chip ?>"><?= h($st) ?></span></div>
        </div>
      </div>

      <div class="row" style="margin-top:14px">
        <div class="chip" style="padding:10px 12px;border-radius:14px">
          <b><?= h($rec['created_by_name'] ?? '-') ?></b> • <?= h($rec['created_at']) ?>
        </div>
      </div>
    </div>
  </div>

  <div class="card" style="grid-column:span 12">
    <div class="hd"><div style="font-weight:950">Minh chứng</div><div class="muted" style="font-size:12px"><?= count($atts) ?> file</div></div>
    <div class="bd">
      <?php if (empty($atts)): ?>
        <div class="muted">Chưa có minh chứng.</div>
      <?php else: ?>
        <div class="row">
          <?php foreach ($atts as $a): ?>
            <a class="card" style="box-shadow:none;border:1px solid rgba(15,23,42,.10);border-radius:16px;padding:12px;min-width:240px;grid-column:auto" href="<?= h(url($a['url'])) ?>" target="_blank" rel="noopener">
              <div style="font-weight:900;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h(basename((string)$a['url'])) ?></div>
              <div class="muted" style="font-size:12px;margin-top:6px"><?= h($a['type'] ?? '-') ?> • <?= h($a['created_at']) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card" style="grid-column:span 12">
    <div class="hd"><div style="font-weight:950">Lịch sử duyệt</div></div>
    <div class="bd">
      <?php if (empty($approvals)): ?>
        <div class="muted">Chưa có lịch sử duyệt.</div>
      <?php else: ?>
        <table class="table">
          <thead><tr><th>Thời gian</th><th>Người duyệt</th><th>Hành động</th><th>Ghi chú</th></tr></thead>
          <tbody>
            <?php foreach ($approvals as $a): ?>
              <tr>
                <td><?= h($a['approved_at']) ?></td>
                <td><?= h($a['approved_by'] ?? '-') ?></td>
                <td><b><?= h($a['action']) ?></b></td>
                <td><?= h($a['note'] ?? '') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php page_footer(); ?>
