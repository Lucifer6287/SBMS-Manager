<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'apply_leave') {
        $from = $b['from_date']; $to = $b['to_date'];
        $days = max(1, (int)((strtotime($to)-strtotime($from))/86400)+1);
        q("INSERT INTO leave_requests (emp_id,type,from_date,to_date,days,reason,status) VALUES (?,?,?,?,?,?,'Pending')",
          [$b['emp_id'],$b['type'],$from,$to,$days,$b['reason']??'']);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'update_status') {
        $u = currentUser();
        q("UPDATE leave_requests SET status=?,approved_by=? WHERE id=?", [$b['status'],$u['id'],$b['id']]);
        // If approved, mark attendance as leave
        if ($b['status'] === 'Approved') {
            $lr = row("SELECT * FROM leave_requests WHERE id=?", [$b['id']]);
            if ($lr) {
                $d = new DateTime($lr['from_date']);
                $end = new DateTime($lr['to_date']);
                while ($d <= $end) {
                    $ds = $d->format('Y-m-d');
                    $dow = (int)$d->format('N');
                    if ($dow < 6) {
                        q("INSERT INTO attendance (emp_id,date,status) VALUES (?,?,'leave') ON DUPLICATE KEY UPDATE status='leave'",
                          [$lr['emp_id'], $ds]);
                    }
                    $d->modify('+1 day');
                }
            }
        }
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') {
        q("DELETE FROM leave_requests WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

$pageTitle = 'Leave Management'; $pageSubtitle = 'Track and approve leave requests'; $curPage = 'leaves';
$leaves = rows("SELECT lr.*, e.name emp_name, e.dept FROM leave_requests lr JOIN employees e ON e.id=lr.emp_id ORDER BY lr.created_at DESC");
$stats = row("SELECT SUM(status='Pending') pending, SUM(status='Approved') approved, SUM(status='Rejected') rejected, SUM(days) total_days FROM leave_requests");
$employees = rows("SELECT id, name, dept FROM employees WHERE status='Active' ORDER BY name");
$leaveBalance = rows("SELECT e.id, e.name, e.dept,
  12 - COALESCE((SELECT SUM(days) FROM leave_requests WHERE emp_id=e.id AND type='Annual' AND status='Approved' AND YEAR(from_date)=YEAR(CURDATE())),0) annual_bal,
  10 - COALESCE((SELECT SUM(days) FROM leave_requests WHERE emp_id=e.id AND type='Sick' AND status='Approved' AND YEAR(from_date)=YEAR(CURDATE())),0) sick_bal
  FROM employees e WHERE e.status='Active'");
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Leave Management</div><div class="pd">Manage employee leave requests and balances</div></div>
  <div class="ph-r">
    <button class="btn btn-p" onclick="openM('moLeave')">+ Apply Leave</button>
  </div>
</div>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc am"><div class="sc-ic am">⏳</div><div class="sc-v mt2"><?= $stats['pending'] ?></div><div class="sc-l">Pending</div></div>
  <div class="sc gr"><div class="sc-ic gr">✅</div><div class="sc-v mt2"><?= $stats['approved'] ?></div><div class="sc-l">Approved</div></div>
  <div class="sc re"><div class="sc-ic re">❌</div><div class="sc-v mt2"><?= $stats['rejected'] ?></div><div class="sc-l">Rejected</div></div>
  <div class="sc bl"><div class="sc-ic bl">📅</div><div class="sc-v mt2"><?= $stats['total_days'] ?? 0 ?></div><div class="sc-l">Total Days</div></div>
</div>

<!-- Leave Requests -->
<div class="card mb4">
  <div class="ch">
    <div class="ct">Leave Requests</div>
    <select class="fc" id="lvFlt" style="width:140px" onchange="filterLeaves()">
      <option value="">All Status</option><option>Pending</option><option>Approved</option><option>Rejected</option>
    </select>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Department</th><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="lvBody">
        <?php foreach ($leaves as $l): ?>
        <tr data-status="<?= $l['status'] ?>">
          <td class="t-bold"><?= htmlspecialchars($l['emp_name']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($l['dept']) ?></span></td>
          <td><span class="b <?= ['Annual'=>'gr','Sick'=>'re','Casual'=>'am','Maternity'=>'pk','Paternity'=>'cy','Unpaid'=>'gy','Other'=>'gy'][$l['type']]??'gy' ?>"><?= $l['type'] ?></span></td>
          <td class="tsec"><?= date('d M Y',strtotime($l['from_date'])) ?></td>
          <td class="tsec"><?= date('d M Y',strtotime($l['to_date'])) ?></td>
          <td class="txt-c fw6"><?= $l['days'] ?></td>
          <td class="tsec tsm" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($l['reason']??'—') ?></td>
          <td><span class="b <?= $l['status']==='Approved'?'gr':($l['status']==='Pending'?'am':'re') ?>"><?= $l['status'] ?></span></td>
          <td class="flex gap1">
            <?php if ($l['status'] === 'Pending'): ?>
            <button class="btn btn-ok btn-sm" onclick="updateLeave(<?= $l['id'] ?>,'Approved')">✅</button>
            <button class="btn btn-d btn-sm" onclick="updateLeave(<?= $l['id'] ?>,'Rejected')">❌</button>
            <?php endif; ?>
            <button class="btn btn-g btn-sm" onclick="deleteLeave(<?= $l['id'] ?>)">🗑️</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Leave Balance -->
<div class="card">
  <div class="ch"><div class="ct">Leave Balance (<?= date('Y') ?>)</div></div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Department</th><th>Annual Remaining</th><th>Sick Remaining</th><th>Annual Used</th><th>Sick Used</th></tr></thead>
      <tbody>
        <?php foreach ($leaveBalance as $lb): ?>
        <tr>
          <td class="t-bold"><?= htmlspecialchars($lb['name']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($lb['dept']) ?></span></td>
          <td>
            <div class="flex aic gap2">
              <span class="fw6 <?= $lb['annual_bal']<3?'tred':($lb['annual_bal']<6?'tacc':'tgrn') ?>"><?= max(0,$lb['annual_bal']) ?> / 12</span>
              <div class="pb-w sm f1"><div class="pb-f" style="width:<?= min(100,max(0,$lb['annual_bal'])/12*100) ?>%;background:var(--grn)"></div></div>
            </div>
          </td>
          <td>
            <div class="flex aic gap2">
              <span class="fw6 <?= $lb['sick_bal']<2?'tred':($lb['sick_bal']<5?'tacc':'tgrn') ?>"><?= max(0,$lb['sick_bal']) ?> / 10</span>
              <div class="pb-w sm f1"><div class="pb-f" style="width:<?= min(100,max(0,$lb['sick_bal'])/10*100) ?>%;background:var(--blu)"></div></div>
            </div>
          </td>
          <td class="tsec"><?= 12-max(0,$lb['annual_bal']) ?></td>
          <td class="tsec"><?= 10-max(0,$lb['sick_bal']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Apply Leave Modal -->
<div class="mo" id="moLeave">
  <div class="mo-box">
    <div class="mo-h"><div class="mo-t">🏖️ Apply Leave</div><button class="mo-cl" onclick="closeM('moLeave')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Employee *</label>
        <select class="fc" id="lEmp">
          <?php foreach ($employees as $e): ?>
          <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['name']) ?> (<?= htmlspecialchars($e['dept']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Leave Type</label>
          <select class="fc" id="lType"><option>Annual</option><option>Sick</option><option>Casual</option><option>Maternity</option><option>Paternity</option><option>Unpaid</option><option>Other</option></select>
        </div>
        <div class="fg"><label class="fl">From Date *</label><input class="fc" id="lFrom" type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="fg"><label class="fl">To Date *</label><input class="fc" id="lTo" type="date" value="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="fg"><label class="fl">Reason</label><textarea class="fc" id="lReason" rows="3" placeholder="Reason for leave…"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moLeave')">Cancel</button><button class="btn btn-p" onclick="applyLeave()">Submit Request</button></div>
  </div>
</div>

<script>
async function call(action,data={}){
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,...data})});
  return r.json();
}
function filterLeaves(){
  const st=document.getElementById('lvFlt').value;
  document.querySelectorAll('#lvBody tr').forEach(r=>{r.style.display=!st||r.dataset.status===st?'':'none';});
}
async function applyLeave(){
  const emp=document.getElementById('lEmp').value;
  const from=document.getElementById('lFrom').value;
  const to=document.getElementById('lTo').value;
  if(!from||!to){toast('Dates required','w');return;}
  const res=await call('apply_leave',{emp_id:emp,type:document.getElementById('lType').value,from_date:from,to_date:to,reason:document.getElementById('lReason').value});
  if(res.ok){closeM('moLeave');toast('Leave applied!');location.reload();}
}
async function updateLeave(id,status){
  if(!confirm(`${status} this leave request?`))return;
  await call('update_status',{id,status});
  toast(`Leave ${status.toLowerCase()}!`);location.reload();
}
async function deleteLeave(id){
  if(!confirm('Delete this leave request?'))return;
  await call('delete',{id});
  toast('Deleted','w');location.reload();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
