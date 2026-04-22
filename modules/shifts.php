<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add_shift') {
        q("INSERT INTO shifts (name,start_time,end_time,break_mins,color) VALUES (?,?,?,?,?)",
          [$b['name'],$b['start'],$b['end'],$b['break']??30,$b['color']??'#f5a623']);
        jsonOut(['ok'=>true,'id'=>lastId()]);
    }
    if ($act === 'assign') {
        q("INSERT INTO shift_assignments (emp_id,shift_id,date) VALUES (?,?,?) ON DUPLICATE KEY UPDATE shift_id=VALUES(shift_id)",
          [$b['emp_id'],$b['shift_id'],$b['date']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete_shift') { q("DELETE FROM shifts WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    jsonOut(['ok'=>false]);
}

$pageTitle = 'Shift & Roster Management'; $pageSubtitle = 'Manage work shifts and employee schedules'; $curPage = 'shifts';
$shifts = rows("SELECT s.*, (SELECT COUNT(*) FROM shift_assignments WHERE shift_id=s.id AND date=CURDATE()) today_count FROM shifts s ORDER BY s.start_time");
$employees = rows("SELECT e.*, sa.shift_id curr_shift, s.name shift_name, s.color shift_color, s.start_time, s.end_time FROM employees e LEFT JOIN shift_assignments sa ON sa.emp_id=e.id AND sa.date=CURDATE() LEFT JOIN shifts s ON s.id=sa.shift_id WHERE e.status='Active' ORDER BY e.name");
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Shift & Roster Management</div><div class="pd">Today: <?= date('l, d F Y') ?></div></div>
  <div class="ph-r">
    <button class="btn btn-s" onclick="openM('moShift')">⚙️ Add Shift</button>
    <button class="btn btn-p" onclick="openM('moAssign')">📅 Assign Shift</button>
  </div>
</div>

<!-- Shift Types -->
<div class="g4 mb4">
  <?php foreach ($shifts as $s):
    $duration = (strtotime($s['end_time']) - strtotime($s['start_time'])) / 3600;
    $duration = $duration < 0 ? $duration + 24 : $duration;
  ?>
  <div class="card" style="border-top:3px solid <?= htmlspecialchars($s['color']) ?>">
    <div class="cb">
      <div class="flex jcsb aic mb2">
        <div class="fw6"><?= htmlspecialchars($s['name']) ?></div>
        <button class="btn btn-d btn-sm" onclick="deleteShift(<?= $s['id'] ?>)">🗑️</button>
      </div>
      <div class="sc-v tsm" style="font-size:22px;color:<?= htmlspecialchars($s['color']) ?>"><?= date('h:i A', strtotime($s['start_time'])) ?> – <?= date('h:i A', strtotime($s['end_time'])) ?></div>
      <div class="tsec txs mt1"><?= round($duration, 1) ?>h shift · <?= $s['break_mins'] ?>min break</div>
      <div class="div"></div>
      <div class="flex jcsb aic">
        <span class="txs tmut">Today's employees</span>
        <span class="b bl"><?= $s['today_count'] ?></span>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Today's Roster -->
<div class="card">
  <div class="ch"><div class="ct">Today's Roster — <?= date('d M Y') ?></div>
    <div class="flex gap2 aic">
      <span class="b gr"><?= count(array_filter($employees, fn($e)=>!empty($e['shift_name']))) ?> Assigned</span>
      <span class="b am"><?= count(array_filter($employees, fn($e)=>empty($e['shift_name']))) ?> Unassigned</span>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Department</th><th>Current Shift</th><th>Hours</th><th>Assign</th></tr></thead>
      <tbody>
        <?php foreach ($employees as $e): ?>
        <tr>
          <td>
            <div class="flex aic gap2">
              <div class="av av-sm"><?= htmlspecialchars($e['initials']) ?></div>
              <div>
                <div class="t-bold"><?= htmlspecialchars($e['name']) ?></div>
                <div class="txs tmut"><?= htmlspecialchars($e['role']) ?></div>
              </div>
            </div>
          </td>
          <td><span class="b bl"><?= htmlspecialchars($e['dept']) ?></span></td>
          <td>
            <?php if ($e['shift_name']): ?>
            <span class="b" style="background:<?= htmlspecialchars($e['shift_color']) ?>22;color:<?= htmlspecialchars($e['shift_color']) ?>"><?= htmlspecialchars($e['shift_name']) ?></span>
            <?php else: ?>
            <span class="b gy">Unassigned</span>
            <?php endif; ?>
          </td>
          <td class="tsec txs">
            <?php if ($e['start_time']): ?>
            <?= date('h:i A', strtotime($e['start_time'])) ?> – <?= date('h:i A', strtotime($e['end_time'])) ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td>
            <div class="flex gap1">
              <?php foreach ($shifts as $s): ?>
              <button class="btn btn-sm" style="background:<?= htmlspecialchars($s['color']) ?>22;color:<?= htmlspecialchars($s['color']) ?>;border:1px solid <?= htmlspecialchars($s['color']) ?>44;font-size:10px"
                onclick="assignShift(<?= $e['id'] ?>,<?= $s['id'] ?>)"><?= htmlspecialchars($s['name']) ?></button>
              <?php endforeach; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Shift Modal -->
<div class="mo" id="moShift">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">⚙️ Add Shift</div><button class="mo-cl" onclick="closeM('moShift')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Shift Name *</label><input class="fc" id="shName" placeholder="e.g. Morning Shift"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Start Time *</label><input class="fc" id="shStart" type="time" value="09:00"></div>
        <div class="fg"><label class="fl">End Time *</label><input class="fc" id="shEnd" type="time" value="18:00"></div>
        <div class="fg"><label class="fl">Break (mins)</label><input class="fc" id="shBreak" type="number" value="60"></div>
        <div class="fg"><label class="fl">Color</label><input class="fc" id="shColor" type="color" value="#22c55e" style="height:40px;cursor:pointer"></div>
      </div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moShift')">Cancel</button><button class="btn btn-p" onclick="addShift()">💾 Save</button></div>
  </div>
</div>

<!-- Assign Shift Modal -->
<div class="mo" id="moAssign">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📅 Assign Shift</div><button class="mo-cl" onclick="closeM('moAssign')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Employee</label>
        <select class="fc" id="asEmp">
          <?php foreach ($employees as $e): ?>
          <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg"><label class="fl">Shift</label>
        <select class="fc" id="asShift">
          <?php foreach ($shifts as $s): ?>
          <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?> (<?= date('h:i A',strtotime($s['start_time'])) ?> – <?= date('h:i A',strtotime($s['end_time'])) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg"><label class="fl">Date</label><input class="fc" id="asDate" type="date" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moAssign')">Cancel</button><button class="btn btn-p" onclick="assignShiftModal()">Assign</button></div>
  </div>
</div>

<script>
async function call(action,data={}){const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,...data})});return r.json();}
async function addShift(){
  const name=document.getElementById('shName').value.trim();
  if(!name){toast('Shift name required','w');return;}
  const res=await call('add_shift',{name,start:document.getElementById('shStart').value,end:document.getElementById('shEnd').value,break:document.getElementById('shBreak').value,color:document.getElementById('shColor').value});
  if(res.ok){closeM('moShift');toast('Shift added!');location.reload();}
}
async function assignShift(empId,shiftId){
  await call('assign',{emp_id:empId,shift_id:shiftId,date:'<?= date('Y-m-d') ?>'});
  toast('Shift assigned!');location.reload();
}
async function assignShiftModal(){
  const res=await call('assign',{emp_id:document.getElementById('asEmp').value,shift_id:document.getElementById('asShift').value,date:document.getElementById('asDate').value});
  if(res.ok){closeM('moAssign');toast('Shift assigned!');location.reload();}
}
async function deleteShift(id){if(!confirm('Delete shift?'))return;await call('delete_shift',{id});toast('Deleted','w');location.reload();}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
