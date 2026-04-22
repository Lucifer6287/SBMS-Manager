<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$u = currentUser();
$isSelfAttendanceView = (userRole() === 'Staff');
$canAttendanceWrite = canWriteWithTemp('attendance');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'mark') {
        if (!$canAttendanceWrite) jsonOut(['ok'=>false,'msg'=>'No permission']);
      if ($isSelfAttendanceView) {
        $selfEmp = row("SELECT id FROM employees WHERE email=? AND status != 'Terminated' LIMIT 1", [trim((string)($u['email'] ?? ''))]);
        $selfEmpIdPost = (int)($selfEmp['id'] ?? 0);
        if (!$selfEmpIdPost || (int)($b['emp_id'] ?? 0) !== $selfEmpIdPost) {
          jsonOut(['ok'=>false,'msg'=>'You can only modify your own attendance']);
        }
      }
        q("INSERT INTO attendance (emp_id,date,status,check_in,check_out,notes) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),check_in=VALUES(check_in),check_out=VALUES(check_out)",
          [$b['emp_id'],$b['date'],$b['status'],$b['check_in']??null,$b['check_out']??null,$b['notes']??'']);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'mark_all') {
        if (!$canAttendanceWrite) jsonOut(['ok'=>false,'msg'=>'No permission']);
      if ($isSelfAttendanceView) jsonOut(['ok'=>false,'msg'=>'No permission']);
        $date = $b['date'] ?? date('Y-m-d');
        $emps = rows("SELECT id FROM employees WHERE status='Active'");
        foreach ($emps as $e) {
            q("INSERT INTO attendance (emp_id,date,status) VALUES (?,?,'present') ON DUPLICATE KEY UPDATE status='present'", [$e['id'],$date]);
        }
        jsonOut(['ok'=>true]);
    }
    jsonOut(['ok'=>false]);
}

$pageTitle    = 'Attendance';
$pageSubtitle = 'Daily attendance tracking';
$curPage      = 'attendance';

$date = $_GET['date'] ?? date('Y-m-d');
$employees = [];
$todayStats = ['present'=>0,'absent'=>0,'onleave'=>0,'total'=>0];
$selfEmpId = null;

if ($isSelfAttendanceView) {
    $selfEmp = row("SELECT id FROM employees WHERE email=? AND status != 'Terminated' LIMIT 1", [trim((string)($u['email'] ?? ''))]);
    $selfEmpId = (int)($selfEmp['id'] ?? 0);

    if ($selfEmpId > 0) {
        $employees = rows("SELECT e.*, a.status att_status, a.check_in, a.check_out, a.notes att_notes
          FROM employees e
          LEFT JOIN attendance a ON a.emp_id=e.id AND a.date=?
          WHERE e.id=?
          ORDER BY e.name", [$date, $selfEmpId]);

        $todayStats = row("SELECT
          SUM(a.status='present') present,
          SUM(a.status='absent') absent,
          SUM(a.status='leave') onleave,
          COUNT(e.id) total
          FROM employees e
          LEFT JOIN attendance a ON a.emp_id=e.id AND a.date=?
          WHERE e.id=?", [$date, $selfEmpId]) ?: $todayStats;
    }
} else {
    $employees = rows("SELECT e.*, a.status att_status, a.check_in, a.check_out, a.notes att_notes
      FROM employees e
      LEFT JOIN attendance a ON a.emp_id=e.id AND a.date=?
      WHERE e.status != 'Terminated'
      ORDER BY e.dept, e.name", [$date]);

    $todayStats = row("SELECT
      SUM(a.status='present') present,
      SUM(a.status='absent') absent,
      SUM(a.status='leave') onleave,
      COUNT(e.id) total
      FROM employees e
      LEFT JOIN attendance a ON a.emp_id=e.id AND a.date=?
      WHERE e.status='Active'", [$date]) ?: $todayStats;
}

// Monthly chart data
$monthData = [];
for ($d = 1; $d <= (int)date('d'); $d++) {
    $ds = date('Y-m-').str_pad($d,2,'0',STR_PAD_LEFT);
    if ($isSelfAttendanceView && $selfEmpId) {
        $r = row("SELECT SUM(status='present') p, SUM(status='absent') a, SUM(status='leave') l FROM attendance WHERE date=? AND emp_id=?", [$ds, $selfEmpId]);
    } else {
        $r = row("SELECT SUM(status='present') p, SUM(status='absent') a, SUM(status='leave') l FROM attendance WHERE date=?", [$ds]);
    }
    $monthData[] = ['day'=>$d,'p'=>(int)($r['p']??0),'a'=>(int)($r['a']??0),'l'=>(int)($r['l']??0)];
}

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l">
    <div class="pt">Attendance</div>
    <div class="pd"><?= date('l, d F Y', strtotime($date)) ?></div>
  </div>
  <div class="ph-r">
    <input class="fc" type="date" value="<?= $date ?>" onchange="window.location='?date='+this.value" style="width:170px">
    <?php if ($canAttendanceWrite): ?>
    <button class="btn btn-ok" onclick="markAllPresent()">✅ All Present</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($isSelfAttendanceView && !$selfEmpId): ?>
<div class="alert err">❌ Your employee profile is not linked with this login email. Contact Admin/HR.</div>
<?php endif; ?>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc gr"><div class="sc-ic gr">✅</div><div class="sc-v mt2"><?= $todayStats['present']??0 ?></div><div class="sc-l">Present</div></div>
  <div class="sc re"><div class="sc-ic re">❌</div><div class="sc-v mt2"><?= $todayStats['absent']??0 ?></div><div class="sc-l">Absent</div></div>
  <div class="sc am"><div class="sc-ic am">🏖️</div><div class="sc-v mt2"><?= $todayStats['onleave']??0 ?></div><div class="sc-l">On Leave</div></div>
  <div class="sc bl"><div class="sc-ic bl">📊</div>
    <div class="sc-v mt2"><?= $todayStats['total']>0 ? round(($todayStats['present']??0)/$todayStats['total']*100) : 0 ?>%</div>
    <div class="sc-l">Attendance Rate</div>
  </div>
</div>

<div class="g73 mb4">
  <!-- Attendance Table -->
  <div class="card">
    <div class="ch">
      <div class="ct">Today's Attendance</div>
      <?php if (!$isSelfAttendanceView): ?>
      <div class="flex gap2 aic">
        <input class="fc" placeholder="🔍 Search…" style="width:160px" oninput="filterAtt(this.value)">
        <select class="fc" id="attDeptFlt" style="width:130px" onchange="filterAttDept()">
          <option value="">All Depts</option>
          <?php $depts = array_unique(array_column($employees,'dept')); sort($depts); foreach ($depts as $d): ?><option><?= htmlspecialchars($d) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Employee</th><th>Dept</th><th>Check In</th><th>Check Out</th><th>Status</th><?php if ($canAttendanceWrite): ?><th>Mark</th><?php endif; ?></tr></thead>
        <tbody id="attBody">
          <?php foreach ($employees as $e): ?>
          <tr data-name="<?= strtolower(htmlspecialchars($e['name'])) ?>" data-dept="<?= htmlspecialchars($e['dept']??'') ?>">
            <td>
              <div class="flex aic gap2">
                <div class="av av-sm"><?= htmlspecialchars($e['initials']) ?></div>
                <div>
                  <div class="t-bold"><?= htmlspecialchars($e['name']) ?></div>
                  <div class="txs tmut"><?= htmlspecialchars($e['role']??'') ?></div>
                </div>
              </div>
            </td>
            <td><span class="b bl"><?= htmlspecialchars($e['dept']??'') ?></span></td>
            <td class="tsec txs" id="ci-<?= $e['id'] ?>"><?= $e['check_in'] ? date('h:i A',strtotime($e['check_in'])) : '—' ?></td>
            <td class="tsec txs" id="co-<?= $e['id'] ?>"><?= $e['check_out'] ? date('h:i A',strtotime($e['check_out'])) : '—' ?></td>
            <td>
              <span class="b <?= $e['att_status']==='present'?'gr':($e['att_status']==='absent'?'re':($e['att_status']==='leave'?'am':'gy')) ?>" id="as-<?= $e['id'] ?>">
                <?= $e['att_status'] ?? 'Not marked' ?>
              </span>
            </td>
            <td>
              <div class="flex gap1">
                <button class="btn btn-ok btn-sm" onclick="markAtt(<?= $e['id'] ?>,'present')">✅</button>
                <button class="btn btn-d btn-sm" onclick="markAtt(<?= $e['id'] ?>,'absent')">❌</button>
                <button class="btn btn-g btn-sm" onclick="markAtt(<?= $e['id'] ?>,'leave')">🏖️</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
            <?php if ($canAttendanceWrite): ?>
            <td>
      </table>
    </div>
  </div>

  <!-- Monthly Chart -->
  <div class="card">
            <?php endif; ?>
    <div class="ch"><div class="ct">Monthly Trend</div><div class="cs"><?= date('F Y',strtotime($date)) ?></div></div>
    <div class="cb"><div style="height:260px"><canvas id="attChart"></canvas></div></div>
          <?php if (empty($employees)): ?><tr><td colspan="<?= $canAttendanceWrite ? 6 : 5 ?>" class="txt-c tmut" style="padding:26px">No attendance records found</td></tr><?php endif; ?>
      <div class="div"></div>
      <?php
      $empCount = count($employees);
      $pDays = array_sum(array_column($monthData,'p'));
      $aDays = array_sum(array_column($monthData,'a'));
      $lDays = array_sum(array_column($monthData,'l'));
      $total  = $pDays+$aDays+$lDays;
      ?>
      <div class="flex jcsb mb2 tsm"><span class="tgrn fw6">Present</span><span><?= $pDays ?> days (<?= $total>0?round($pDays/$total*100):0 ?>%)</span></div>
      <div class="pb-w md mb3"><div class="pb-f" style="width:<?= $total>0?round($pDays/$total*100):0 ?>%;background:var(--grn)"></div></div>
      <div class="flex jcsb mb2 tsm"><span class="tred fw6">Absent</span><span><?= $aDays ?> days</span></div>
      <div class="pb-w md mb3"><div class="pb-f" style="width:<?= $total>0?round($aDays/$total*100):0 ?>%;background:var(--red)"></div></div>
      <div class="flex jcsb mb2 tsm"><span class="tacc fw6">Leave</span><span><?= $lDays ?> days</span></div>
      <div class="pb-w md"><div class="pb-f" style="width:<?= $total>0?round($lDays/$total*100):0 ?>%;background:var(--acc)"></div></div>
    </div>
  </div>
</div>

<script>
const days  = [<?= implode(',', array_column($monthData,'day')) ?>];
const pData = [<?= implode(',', array_column($monthData,'p')) ?>];
const aData = [<?= implode(',', array_column($monthData,'a')) ?>];
const lData = [<?= implode(',', array_column($monthData,'l')) ?>];

(function(){
const cc=getChartColors();
new Chart(document.getElementById('attChart'),{type:'line',data:{labels:days,datasets:[
  {label:'Present',data:pData,borderColor:'#22c55e',backgroundColor:'rgba(34,197,94,.12)',fill:true,tension:.4,pointRadius:2},
  {label:'Absent', data:aData,borderColor:'#ef4444',backgroundColor:'transparent',tension:.4,pointRadius:2},
  {label:'Leave',  data:lData,borderColor:'#f5a623',backgroundColor:'transparent',tension:.4,pointRadius:2},
]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{color:cc.text,font:{size:11}}}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text},max:<?= count($employees) ?>,min:0}}}});
})();

const TODAY_DATE = '<?= $date ?>';

function filterAtt(q){
  document.querySelectorAll('#attBody tr').forEach(r=>{
    r.style.display=r.dataset.name.includes(q.toLowerCase())?'':'none';
  });
}
function filterAttDept(){
  const d=document.getElementById('attDeptFlt').value;
  document.querySelectorAll('#attBody tr').forEach(r=>{
    r.style.display=!d||r.dataset.dept===d?'':'none';
  });
}

async function markAtt(empId, status) {
  const now = new Date();
  const timeStr = now.getHours().toString().padStart(2,'0')+':'+now.getMinutes().toString().padStart(2,'0');
  const r = await fetch('', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'mark',emp_id:empId,date:TODAY_DATE,status,check_in:status==='present'?timeStr:null})});
  const d = await r.json();
  if (d.ok) {
    const badge = document.getElementById('as-'+empId);
    const ci = document.getElementById('ci-'+empId);
    if (badge) { badge.textContent=status; badge.className='b '+(status==='present'?'gr':status==='absent'?'re':'am'); }
    if (ci && status==='present') ci.textContent = now.toLocaleTimeString('en-US',{hour:'2-digit',minute:'2-digit'});
    toast('Marked '+status+'!');
  }
}

async function markAllPresent(){
  if(!confirm('Mark all employees present for today?'))return;
  await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'mark_all',date:TODAY_DATE})});
  toast('All marked present!');
  setTimeout(()=>location.reload(),800);
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
