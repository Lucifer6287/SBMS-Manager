<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('analytics')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'add_report') {
        if (!canWriteWithTemp('analytics')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("INSERT INTO analytics_reports (title,report_type,period_from,period_to,notes,created_by,updated_by) VALUES (?,?,?,?,?,?,?)", [
            trim($b['title'] ?? ''),
            $b['report_type'] ?? 'Custom',
            !empty($b['period_from']) ? $b['period_from'] : null,
            !empty($b['period_to']) ? $b['period_to'] : null,
            trim($b['notes'] ?? ''),
            currentUser()['id'] ?? null,
            currentUser()['id'] ?? null,
        ]);
        logActivity('Create Analytics Report', 'analytics', $b['title'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'edit_report') {
        if (!canWriteWithTemp('analytics')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("UPDATE analytics_reports SET title=?, report_type=?, period_from=?, period_to=?, notes=?, updated_by=? WHERE id=?", [
            trim($b['title'] ?? ''),
            $b['report_type'] ?? 'Custom',
            !empty($b['period_from']) ? $b['period_from'] : null,
            !empty($b['period_to']) ? $b['period_to'] : null,
            trim($b['notes'] ?? ''),
            currentUser()['id'] ?? null,
            (int)($b['id'] ?? 0),
        ]);
        logActivity('Edit Analytics Report', 'analytics', $b['title'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete_report') {
        if (!canWriteWithTemp('analytics')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("DELETE FROM analytics_reports WHERE id=?", [(int)($b['id'] ?? 0)]);
        logActivity('Delete Analytics Report', 'analytics', (string)($b['id'] ?? ''));
        jsonOut(['ok'=>true]);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

$pageTitle    = 'Analytics & Reporting';
$pageSubtitle = 'Business intelligence, project tracking and report center';
$curPage      = 'analytics';
$canW         = canWriteWithTemp('analytics');

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');

$salesStats = ['cnt'=>0,'total'=>0];
$orderStats = ['cnt'=>0,'total'=>0];
$expenseStats = ['total'=>0];
$projectStats = ['total'=>0,'active'=>0,'completed'=>0,'avg_progress'=>0];
$monthlySales = [];
$statusBreakdown = [];
$reports = [];

try {
    $salesStats = row("SELECT COUNT(*) cnt, COALESCE(SUM(total),0) total FROM sales WHERE sale_date BETWEEN ? AND ?", [$from, $to]) ?: $salesStats;
} catch (Exception $e) {}

try {
    $orderStats = row("SELECT COUNT(*) cnt, COALESCE(SUM(amount),0) total FROM orders WHERE date BETWEEN ? AND ?", [$from, $to]) ?: $orderStats;
} catch (Exception $e) {}

try {
    $expenseStats = row("SELECT COALESCE(SUM(amount),0) total FROM expenses WHERE date BETWEEN ? AND ?", [$from, $to]) ?: $expenseStats;
} catch (Exception $e) {}

try {
    $projectStats = row("SELECT COUNT(*) total, SUM(CASE WHEN status IN ('In Progress','Review') THEN 1 ELSE 0 END) active, SUM(CASE WHEN status='Completed' THEN 1 ELSE 0 END) completed, AVG(progress_pct) avg_progress FROM project_management") ?: $projectStats;
    $statusBreakdown = rows("SELECT status, COUNT(*) cnt FROM project_management GROUP BY status ORDER BY cnt DESC");
} catch (Exception $e) {}

try {
    $monthlySales = rows("SELECT DATE_FORMAT(sale_date,'%Y-%m') ym, DATE_FORMAT(sale_date,'%b %y') label, COALESCE(SUM(total),0) total FROM sales WHERE sale_date BETWEEN ? AND ? GROUP BY DATE_FORMAT(sale_date,'%Y-%m') ORDER BY ym", [$from, $to]);
} catch (Exception $e) {}

try {
    $reports = rows("SELECT ar.*, u.name created_user FROM analytics_reports ar LEFT JOIN users u ON u.id=ar.created_by ORDER BY ar.updated_at DESC, ar.id DESC LIMIT 50");
} catch (Exception $e) {}

$profit = (float)($salesStats['total'] ?? 0) - (float)($expenseStats['total'] ?? 0);
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l">
    <div class="pt">Analytics Dashboard</div>
    <div class="pd">Track sales, finance, and project movement in one place</div>
  </div>
  <div class="ph-r">
    <input class="fc" type="date" id="fltFrom" value="<?= htmlspecialchars($from) ?>" style="width:150px">
    <input class="fc" type="date" id="fltTo" value="<?= htmlspecialchars($to) ?>" style="width:150px">
    <button class="btn btn-s" onclick="applyFilter()">Apply</button>
    <?php if ($canW): ?><button class="btn btn-p" onclick="openReportModal()">+ Save Report</button><?php endif; ?>
  </div>
</div>

<div class="sg" style="grid-template-columns:repeat(5,1fr)">
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">💰</div></div><div class="sc-v"><?= fmtINR((float)($salesStats['total'] ?? 0)) ?></div><div class="sc-l">Sales Revenue</div></div>
  <div class="sc re"><div class="sc-hd"><div class="sc-ic re">💸</div></div><div class="sc-v"><?= fmtINR((float)($expenseStats['total'] ?? 0)) ?></div><div class="sc-l">Expenses</div></div>
  <div class="sc <?= $profit >= 0 ? 'bl' : 're' ?>"><div class="sc-hd"><div class="sc-ic <?= $profit >= 0 ? 'bl' : 're' ?>">📉</div></div><div class="sc-v"><?= fmtINR($profit) ?></div><div class="sc-l">Net Position</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">🗂️</div></div><div class="sc-v"><?= (int)($projectStats['active'] ?? 0) ?></div><div class="sc-l">Active Projects</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">✅</div></div><div class="sc-v"><?= (int)($projectStats['completed'] ?? 0) ?></div><div class="sc-l">Completed Projects</div></div>
</div>

<div class="g2 mb4">
  <div class="card">
    <div class="ch"><div class="ct">Revenue Trend</div></div>
    <div class="cb"><div style="height:240px"><canvas id="revTrend"></canvas></div></div>
  </div>
  <div class="card">
    <div class="ch"><div class="ct">Project Status Mix</div></div>
    <div class="cb" style="display:flex;justify-content:center"><div style="height:220px;width:220px"><canvas id="prjStatus"></canvas></div></div>
  </div>
</div>

<div class="card mb4">
  <div class="ch"><div class="ct">Key Numbers</div></div>
  <div class="cb">
    <div class="fgrid">
      <div class="fg"><label class="fl">Sales Records</label><div class="fc" style="display:flex;align-items:center"><?= (int)($salesStats['cnt'] ?? 0) ?></div></div>
      <div class="fg"><label class="fl">Order Value</label><div class="fc" style="display:flex;align-items:center"><?= fmtINR((float)($orderStats['total'] ?? 0)) ?></div></div>
      <div class="fg"><label class="fl">Orders Count</label><div class="fc" style="display:flex;align-items:center"><?= (int)($orderStats['cnt'] ?? 0) ?></div></div>
      <div class="fg"><label class="fl">Avg Project Progress</label><div class="fc" style="display:flex;align-items:center"><?= (int)round((float)($projectStats['avg_progress'] ?? 0)) ?>%</div></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="ch">
    <div class="ct">Saved Reports</div>
    <div class="txs tmut"><?= count($reports) ?> saved entries</div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>#</th><th>Title</th><th>Type</th><th>Period</th><th>Notes</th><th>Created By</th><th>Updated</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
      <tbody>
        <?php foreach ($reports as $r): ?>
        <tr>
          <td class="tmut txs"><?= (int)$r['id'] ?></td>
          <td class="t-bold"><?= htmlspecialchars($r['title']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($r['report_type']) ?></span></td>
          <td class="tsec"><?= $r['period_from'] ?: 'N/A' ?> → <?= $r['period_to'] ?: 'N/A' ?></td>
          <td class="tsec"><?= htmlspecialchars(mb_substr((string)($r['notes'] ?? ''), 0, 80)) ?><?= mb_strlen((string)($r['notes'] ?? '')) > 80 ? '...' : '' ?></td>
          <td class="tsec"><?= htmlspecialchars($r['created_user'] ?? 'System') ?></td>
          <td class="tsec"><?= date('d M Y', strtotime($r['updated_at'])) ?></td>
          <?php if ($canW): ?>
          <td>
            <button class="btn btn-g btn-sm" onclick='editReport(<?= json_encode($r, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>✏️</button>
            <button class="btn btn-d btn-sm" onclick="deleteReport(<?= (int)$r['id'] ?>)">🗑️</button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($reports)): ?><tr><td colspan="8" class="txt-c tmut" style="padding:26px">No reports saved yet</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<div class="mo" id="moReport">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t" id="rTitle">📊 Save Report</div><button class="mo-cl" onclick="closeM('moReport')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="reportId" value="0">
      <div class="fg"><label class="fl">Report Title *</label><input class="fc" id="reportTitle" placeholder="Monthly business report"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Type</label><select class="fc" id="reportType"><option>Overview</option><option>Sales</option><option>Finance</option><option>HR</option><option>Projects</option><option>Custom</option></select></div>
        <div class="fg"><label class="fl">From</label><input class="fc" type="date" id="reportFrom"></div>
        <div class="fg"><label class="fl">To</label><input class="fc" type="date" id="reportTo"></div>
      </div>
      <div class="fg"><label class="fl">Notes</label><textarea class="fc" id="reportNotes" rows="4" placeholder="Summary, KPI notes, action points..."></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moReport')">Cancel</button><button class="btn btn-p" onclick="saveReport()">💾 Save</button></div>
  </div>
</div>
<?php endif; ?>

<script>
(function(){
  const cc = getChartColors();
  new Chart(document.getElementById('revTrend'), {
    type:'line',
    data:{
      labels: <?= json_encode(array_column($monthlySales, 'label')) ?: '[]' ?>,
      datasets:[{label:'Revenue', data: <?= json_encode(array_map('floatval', array_column($monthlySales, 'total'))) ?: '[]' ?>, borderColor:cc.accent, backgroundColor:'rgba(245,166,35,0.2)', tension:.35, fill:true, pointRadius:3}]
    },
    options:{responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text, callback:v=>fmtINR(v)}}}}
  });

  const stLabels = <?= json_encode(array_column($statusBreakdown, 'status')) ?: '["No Data"]' ?>;
  const stVals = <?= json_encode(array_map('intval', array_column($statusBreakdown, 'cnt'))) ?: '[1]' ?>;
  new Chart(document.getElementById('prjStatus'), {
    type:'doughnut',
    data:{labels:stLabels, datasets:[{data:stVals, backgroundColor:['#3b82f6','#22c55e','#f5a623','#ef4444','#a855f7','#9ca3af'], borderWidth:0}]},
    options:{responsive:true, maintainAspectRatio:false, plugins:{legend:{position:'bottom', labels:{color:cc.text}}}, cutout:'60%'}
  });
})();

function applyFilter(){
  const from = document.getElementById('fltFrom').value;
  const to = document.getElementById('fltTo').value;
  location.href = '?from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
}

<?php if ($canW): ?>
function openReportModal(){
  document.getElementById('reportId').value = '0';
  document.getElementById('rTitle').textContent = '📊 Save Report';
  document.getElementById('reportTitle').value = '';
  document.getElementById('reportType').value = 'Overview';
  document.getElementById('reportFrom').value = document.getElementById('fltFrom').value;
  document.getElementById('reportTo').value = document.getElementById('fltTo').value;
  document.getElementById('reportNotes').value = '';
  openM('moReport');
}

function editReport(rep){
  document.getElementById('reportId').value = rep.id || 0;
  document.getElementById('rTitle').textContent = '✏️ Edit Report';
  document.getElementById('reportTitle').value = rep.title || '';
  document.getElementById('reportType').value = rep.report_type || 'Custom';
  document.getElementById('reportFrom').value = rep.period_from || '';
  document.getElementById('reportTo').value = rep.period_to || '';
  document.getElementById('reportNotes').value = rep.notes || '';
  openM('moReport');
}

async function saveReport(){
  const title = document.getElementById('reportTitle').value.trim();
  if (!title) { toast('Report title is required', 'w'); return; }
  const id = parseInt(document.getElementById('reportId').value || '0', 10);
  const payload = {
    action: id ? 'edit_report' : 'add_report',
    id,
    title,
    report_type: document.getElementById('reportType').value,
    period_from: document.getElementById('reportFrom').value,
    period_to: document.getElementById('reportTo').value,
    notes: document.getElementById('reportNotes').value
  };
  const r = await apiPost(payload);
  if (r.ok) { toast(id ? 'Report updated' : 'Report saved'); closeM('moReport'); location.reload(); }
  else toast(r.msg || 'Failed to save', 'e');
}

async function deleteReport(id){
  if (!confirm('Delete this report?')) return;
  const r = await apiPost({action:'delete_report', id});
  if (r.ok) { toast('Report deleted','w'); location.reload(); }
  else toast(r.msg || 'Delete failed','e');
}
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
