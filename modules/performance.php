<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add_review') {
        $u = currentUser();
        q("INSERT INTO performance (emp_id,period,rating,kpi_score,goals_met,goals_total,feedback,reviewer_id,status) VALUES (?,?,?,?,?,?,?,?,'Submitted')
           ON DUPLICATE KEY UPDATE rating=VALUES(rating),kpi_score=VALUES(kpi_score),goals_met=VALUES(goals_met),goals_total=VALUES(goals_total),feedback=VALUES(feedback),status='Submitted'",
          [$b['emp_id'],$b['period'],$b['rating'],$b['kpi_score'],$b['goals_met'],$b['goals_total'],$b['feedback'],$u['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') { q("DELETE FROM performance WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    jsonOut(['ok'=>false,'msg'=>'Unknown']);
}

$pageTitle = 'Performance Tracking'; $pageSubtitle = 'Employee KPI and performance reviews'; $curPage = 'performance';
$reviews = rows("SELECT p.*, e.name, e.dept, e.role FROM performance p JOIN employees e ON e.id=p.emp_id ORDER BY p.created_at DESC");
$employees = rows("SELECT id, name, dept, role FROM employees WHERE status='Active' ORDER BY name");
$avgRating = row("SELECT AVG(rating) avg_r, AVG(kpi_score) avg_kpi, COUNT(*) total FROM performance WHERE YEAR(created_at)=YEAR(CURDATE())");;
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Performance Management</div><div class="pd">KPI tracking, ratings & employee reviews</div></div>
  <div class="ph-r"><button class="btn btn-p" onclick="openM('moPR')">+ Add Review</button></div>
</div>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc am"><div class="sc-ic am">⭐</div><div class="sc-v mt2"><?= number_format((float)($avgRating['avg_r']??0),1) ?></div><div class="sc-l">Avg Rating</div></div>
  <div class="sc gr"><div class="sc-ic gr">🎯</div><div class="sc-v mt2"><?= number_format((float)($avgRating['avg_kpi']??0),0) ?>%</div><div class="sc-l">Avg KPI Score</div></div>
  <div class="sc bl"><div class="sc-ic bl">📝</div><div class="sc-v mt2"><?= $avgRating['total']??0 ?></div><div class="sc-l">Reviews Done</div></div>
  <div class="sc pu"><div class="sc-ic pu">👥</div><div class="sc-v mt2"><?= count($employees) ?></div><div class="sc-l">Active Employees</div></div>
</div>

<!-- Performance Cards -->
<div class="g3 mb4">
  <?php foreach (array_slice($reviews, 0, 6) as $r): ?>
  <div class="card">
    <div class="cb">
      <div class="flex aic gap3 mb3">
        <div class="av av-sm"><?= htmlspecialchars(strtoupper(substr($r['name'],0,1))) ?></div>
        <div>
          <div class="fw6 tsm"><?= htmlspecialchars($r['name']) ?></div>
          <div class="txs tmut"><?= htmlspecialchars($r['dept']) ?></div>
        </div>
        <div class="ml-a"><span class="b <?= $r['rating']>=4?'gr':($r['rating']>=3?'am':'re') ?>"><?= $r['period'] ?></span></div>
      </div>
      <div class="flex jcsb aic mb2">
        <span class="txs tmut">Rating</span>
        <div class="stars">
          <?php for($i=1;$i<=5;$i++): ?><span style="font-size:14px;color:<?= $i<=$r['rating']?'var(--acc)':'var(--td)' ?>">★</span><?php endfor; ?>
        </div>
      </div>
      <div class="flex jcsb aic mb3">
        <span class="txs tmut">KPI Score</span>
        <span class="fw6 <?= $r['kpi_score']>=80?'tgrn':($r['kpi_score']>=60?'tacc':'tred') ?>"><?= $r['kpi_score'] ?>%</span>
      </div>
      <div class="pb-w md mb3"><div class="pb-f" style="width:<?= min(100,$r['kpi_score']) ?>%;background:<?= $r['kpi_score']>=80?'var(--grn)':($r['kpi_score']>=60?'var(--acc)':'var(--red)') ?>"></div></div>
      <div class="flex jcsb">
        <span class="txs tmut">Goals: <?= $r['goals_met'] ?>/<?= $r['goals_total'] ?></span>
        <button class="btn btn-d btn-sm" onclick="deleteReview(<?= $r['id'] ?>)">🗑️</button>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- All Reviews Table -->
<div class="card">
  <div class="ch"><div class="ct">All Performance Reviews</div></div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Dept</th><th>Period</th><th>Rating</th><th>KPI</th><th>Goals</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($reviews as $r): ?>
        <tr>
          <td class="t-bold"><?= htmlspecialchars($r['name']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($r['dept']) ?></span></td>
          <td class="tsec"><?= htmlspecialchars($r['period']) ?></td>
          <td>
            <div class="flex aic gap1">
              <?php for($i=1;$i<=5;$i++): ?><span style="color:<?= $i<=$r['rating']?'var(--acc)':'var(--td)' ?>">★</span><?php endfor; ?>
            </div>
          </td>
          <td><span class="fw6 <?= $r['kpi_score']>=80?'tgrn':($r['kpi_score']>=60?'tacc':'tred') ?>"><?= $r['kpi_score'] ?>%</span></td>
          <td class="tsec"><?= $r['goals_met'] ?>/<?= $r['goals_total'] ?></td>
          <td><span class="b <?= $r['status']==='Reviewed'?'gr':($r['status']==='Submitted'?'bl':'gy') ?>"><?= $r['status'] ?></span></td>
          <td><button class="btn btn-d btn-sm" onclick="deleteReview(<?= $r['id'] ?>)">🗑️</button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Review Modal -->
<div class="mo" id="moPR">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t">⭐ Add Performance Review</div><button class="mo-cl" onclick="closeM('moPR')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg"><label class="fl">Employee *</label>
          <select class="fc" id="prEmp">
            <?php foreach ($employees as $e): ?>
            <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['name']) ?> — <?= htmlspecialchars($e['dept']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="fg"><label class="fl">Review Period</label><input class="fc" id="prPeriod" placeholder="e.g. Q1 2026" value="Q1 2026"></div>
        <div class="fg"><label class="fl">Rating (1–5)</label>
          <select class="fc" id="prRating">
            <option value="5">⭐⭐⭐⭐⭐ Excellent (5)</option>
            <option value="4">⭐⭐⭐⭐ Good (4)</option>
            <option value="3" selected>⭐⭐⭐ Average (3)</option>
            <option value="2">⭐⭐ Below Average (2)</option>
            <option value="1">⭐ Poor (1)</option>
          </select>
        </div>
        <div class="fg"><label class="fl">KPI Score (%)</label><input class="fc" id="prKpi" type="number" min="0" max="100" placeholder="75"></div>
        <div class="fg"><label class="fl">Goals Met</label><input class="fc" id="prGmet" type="number" placeholder="7"></div>
        <div class="fg"><label class="fl">Total Goals</label><input class="fc" id="prGtot" type="number" placeholder="10"></div>
      </div>
      <div class="fg"><label class="fl">Feedback / Notes</label><textarea class="fc" id="prFeedback" rows="3" placeholder="Performance feedback and observations…"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moPR')">Cancel</button><button class="btn btn-p" onclick="addReview()">💾 Save Review</button></div>
  </div>
</div>

<script>
async function call(action,data={}){const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,...data})});return r.json();}
async function addReview(){
  const emp=document.getElementById('prEmp').value;
  if(!emp){toast('Select employee','w');return;}
  const res=await call('add_review',{emp_id:emp,period:document.getElementById('prPeriod').value,rating:document.getElementById('prRating').value,kpi_score:document.getElementById('prKpi').value,goals_met:document.getElementById('prGmet').value,goals_total:document.getElementById('prGtot').value,feedback:document.getElementById('prFeedback').value});
  if(res.ok){closeM('moPR');toast('Review saved!');location.reload();}
}
async function deleteReview(id){if(!confirm('Delete?'))return;await call('delete',{id});toast('Deleted','w');location.reload();}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
