<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('payroll')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

$canW = isAdmin() || userRole() === 'Manager' || canWriteWithTemp('payroll');
$role = userRole();

/* ── POST HANDLER ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if (!$canW && !in_array($act, ['request_permission'])) {
        jsonOut(['ok'=>false,'msg'=>'No permission. Request access from Admin.']);
    }

    if ($act === 'generate_payroll') {
        $month = $b['month'] ?? date('Y-m');
        // FIX: explicitly query active employees
        $emps = rows("SELECT id, name, dept, role, salary FROM employees WHERE status = 'Active'");
        if (empty($emps)) jsonOut(['ok'=>false,'msg'=>'No active employees found. Add employees first.']);
        $count = 0;
        foreach ($emps as $e) {
            $sal   = max(0, (float)($e['salary'] ?? 0));
            if ($sal == 0) continue; // skip zero-salary employees
            $basic = round($sal * 0.60, 2);
            $hra   = round($sal * 0.20, 2);
            $allow = round($sal * 0.10, 2);
            $pf    = round($basic * 0.12, 2);
            $tax   = ($sal * 12 > 500000) ? round($sal * 0.05, 2) : 0;
            $deductions = round($pf + $tax, 2);
            $net   = round($basic + $hra + $allow - $deductions, 2);
            q("INSERT INTO payroll (emp_id, month, basic, hra, allowances, deductions, pf, tax, net_salary, status)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
               ON DUPLICATE KEY UPDATE
               basic=VALUES(basic), hra=VALUES(hra), allowances=VALUES(allowances),
               deductions=VALUES(deductions), pf=VALUES(pf), tax=VALUES(tax),
               net_salary=VALUES(net_salary), status='Pending'",
              [$e['id'], $month, $basic, $hra, $allow, $deductions, $pf, $tax, $net]);
            $count++;
        }
        logActivity('Generate Payroll', 'payroll', "Month: $month, Count: $count");
        jsonOut(['ok'=>true, 'msg'=>"✅ Payroll generated for $count employees", 'count'=>$count]);
    }

    if ($act === 'pay_individual') {
        q("UPDATE payroll SET status='Paid', paid_on=CURDATE() WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'unpay_individual') {
        // FIX: allow admin to revert payment
        if (!isAdmin()) jsonOut(['ok'=>false,'msg'=>'Only Admin can revert payments']);
        q("UPDATE payroll SET status='Pending', paid_on=NULL WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'pay_all') {
        $month = $b['month'] ?? date('Y-m');
        q("UPDATE payroll SET status='Paid', paid_on=CURDATE() WHERE month=? AND status='Pending'", [$month]);
        logActivity('Pay All Payroll', 'payroll', "Month: $month");
        jsonOut(['ok'=>true, 'msg'=>'All pending salaries marked paid']);
    }

    if ($act === 'request_permission') {
        $u = currentUser();
        q("INSERT INTO permission_requests (user_id, module, reason, duration_hrs, status) VALUES (?,?,?,?,'Pending')",
          [$u['id'], 'payroll', $b['reason']??'Payroll access', (int)($b['hours']??4)]);
        jsonOut(['ok'=>true, 'msg'=>'Request submitted to Admin']);
    }

    if ($act === 'export_csv') {
        // CSV export handled via GET below
        jsonOut(['ok'=>false,'msg'=>'Use GET for export']);
    }

    jsonOut(['ok'=>false, 'msg'=>'Unknown action']);
}

/* ── CSV EXPORT ── */
if (isset($_GET['export']) && $canW) {
    $month = $_GET['month'] ?? date('Y-m');
    $data  = rows("SELECT e.name, e.dept, e.role, p.basic, p.hra, p.allowances, p.pf, p.tax, p.deductions, p.net_salary, p.status, p.paid_on
                   FROM payroll p JOIN employees e ON e.id=p.emp_id WHERE p.month=? ORDER BY e.dept,e.name", [$month]);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="payroll_'.$month.'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Employee','Department','Role','Basic','HRA','Allowances','PF','Tax','Total Deductions','Net Salary','Status','Paid On']);
    foreach ($data as $r) fputcsv($out, array_values($r));
    fclose($out);
    exit;
}

/* ── SALARY SLIP (print view) ── */
if (isset($_GET['slip'])) {
    $pid = (int)$_GET['slip'];
    $slip = row("SELECT p.*, e.name, e.dept, e.role, e.email, e.phone, e.joined FROM payroll p JOIN employees e ON e.id=p.emp_id WHERE p.id=?",[$pid]);
    if (!$slip) die('Not found');
    require_once __DIR__ . '/../includes/auth.php';
    ?><!DOCTYPE html><html><head><meta charset="UTF-8"><title>Salary Slip</title>
    <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/style.css">
    <style>body{background:#fff;padding:20px}@media print{.no-print{display:none}}</style>
    </head><body>
    <div class="no-print" style="margin-bottom:20px;display:flex;gap:10px">
      <button onclick="window.print()" class="btn btn-p">🖨️ Print</button>
      <button onclick="window.close()" class="btn btn-s">✕ Close</button>
    </div>
    <div class="salary-slip">
      <div class="slip-header">
        <div>
          <div class="slip-company">📊 SBMS</div>
          <div class="slip-title">Smart Business Management</div>
          <div style="font-size:12px;color:#666;margin-top:4px">Payslip for <?= date('F Y',strtotime($slip['month'].'-01')) ?></div>
        </div>
        <div style="text-align:right">
          <div class="slip-badge">SALARY SLIP</div>
          <div style="font-size:11px;color:#666;margin-top:8px">Generated: <?= date('d M Y') ?></div>
        </div>
      </div>
      <div class="slip-emp">
        <div><div class="slip-label">Employee Name</div><div class="slip-value"><?= htmlspecialchars($slip['name']) ?></div></div>
        <div><div class="slip-label">Department</div><div class="slip-value"><?= htmlspecialchars($slip['dept']??'—') ?></div></div>
        <div><div class="slip-label">Designation</div><div class="slip-value"><?= htmlspecialchars($slip['role']??'—') ?></div></div>
        <div><div class="slip-label">Pay Period</div><div class="slip-value"><?= date('F Y',strtotime($slip['month'].'-01')) ?></div></div>
        <div><div class="slip-label">Email</div><div class="slip-value"><?= htmlspecialchars($slip['email']??'—') ?></div></div>
        <div><div class="slip-label">Payment Status</div><div class="slip-value" style="color:<?= $slip['status']==='Paid'?'#16a34a':'#d97706' ?>"><?= $slip['status'] ?></div></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div>
          <table class="slip-table">
            <tr><th colspan="2">💚 Earnings</th></tr>
            <tr><td>Basic Salary</td><td class="earn">₹<?= number_format((float)$slip['basic'],2) ?></td></tr>
            <tr><td>House Rent Allowance</td><td class="earn">₹<?= number_format((float)$slip['hra'],2) ?></td></tr>
            <tr><td>Other Allowances</td><td class="earn">₹<?= number_format((float)$slip['allowances'],2) ?></td></tr>
            <tr style="background:#f0fdf4"><td><strong>Gross Earnings</strong></td><td><strong class="earn">₹<?= number_format((float)$slip['basic']+(float)$slip['hra']+(float)$slip['allowances'],2) ?></strong></td></tr>
          </table>
        </div>
        <div>
          <table class="slip-table">
            <tr><th colspan="2">❤️ Deductions</th></tr>
            <tr><td>Provident Fund (12%)</td><td class="deduct">₹<?= number_format((float)$slip['pf'],2) ?></td></tr>
            <tr><td>Income Tax</td><td class="deduct">₹<?= number_format((float)$slip['tax'],2) ?></td></tr>
            <tr><td>Other Deductions</td><td class="deduct">₹0.00</td></tr>
            <tr style="background:#fef2f2"><td><strong>Total Deductions</strong></td><td><strong class="deduct">₹<?= number_format((float)$slip['deductions'],2) ?></strong></td></tr>
          </table>
        </div>
      </div>
      <div class="slip-net">
        <div><div class="slip-net-lbl">Net Take-Home Salary</div><div style="font-size:11px;color:rgba(255,255,255,.6)"><?= date('F Y',strtotime($slip['month'].'-01')) ?> · <?= $slip['status'] === 'Paid' ? '✅ Paid on '.date('d M Y',strtotime($slip['paid_on'])) : '⏳ Pending' ?></div></div>
        <div class="slip-net-amt">₹<?= number_format((float)$slip['net_salary'],2) ?></div>
      </div>
      <div class="slip-footer">
        <div>This is a computer-generated payslip and does not require a signature.</div>
          <div>SBMS — <?= date('Y') ?></div>
      </div>
    </div>
    </body></html>
    <?php exit;
}

/* ── PAGE DATA ── */
$pageTitle    = 'Payroll Management';
$pageSubtitle = 'Process and manage employee salaries';
$curPage      = 'payroll';

$allMonths  = rows("SELECT DISTINCT month FROM payroll ORDER BY month DESC LIMIT 24");
$month      = $_GET['month'] ?? ($allMonths[0]['month'] ?? date('Y-m'));
$payroll    = rows("SELECT p.*, e.name, e.dept, e.role, e.initials, e.email FROM payroll p
                    JOIN employees e ON e.id=p.emp_id
                    WHERE p.month=? ORDER BY e.dept, e.name", [$month]);
$stats      = row("SELECT COUNT(*) total, SUM(status='Paid') paid_c, SUM(status='Pending') pending_c,
                   COALESCE(SUM(net_salary),0) total_net,
                   COALESCE(SUM(CASE WHEN status='Paid' THEN net_salary END),0) paid_net,
                   COALESCE(SUM(pf),0) total_pf,
                   COALESCE(SUM(tax),0) total_tax FROM payroll WHERE month=?", [$month]);
$activeEmps = row("SELECT COUNT(*) c FROM employees WHERE status='Active'")['c'] ?? 0;

// Permission request status (HR)
$pendingReq = null;
if ($role === 'HR' && !$canW) {
    $u = currentUser();
    $pendingReq = row("SELECT * FROM permission_requests WHERE user_id=? AND module='payroll' AND status IN ('Pending','Approved') ORDER BY created_at DESC LIMIT 1", [$u['id']]);
}

// Available months for dropdown (last 12 + any existing)
$shownMonths = [];
for ($i = 0; $i < 12; $i++) {
    $m = date('Y-m', strtotime("-{$i} months"));
    $shownMonths[$m] = date('F Y', strtotime($m.'-01'));
}
foreach ($allMonths as $am) $shownMonths[$am['month']] = date('F Y', strtotime($am['month'].'-01'));
arsort($shownMonths);

include __DIR__ . '/../includes/header.php';

if (!$canW):
    if ($pendingReq && $pendingReq['status']==='Pending'): ?>
<div class="role-bar info">⏳ Your payroll access request is <strong>pending admin approval</strong>.</div>
<?php elseif ($pendingReq && $pendingReq['status']==='Approved'): ?>
<div class="role-bar">✅ Temporary edit access active until <?= date('d M H:i',strtotime($pendingReq['expires_at'])) ?></div>
<?php else: ?>
<div class="role-bar warn">⚠️ <strong>Read-only</strong> access.
  <button class="btn btn-p btn-sm" style="margin-left:auto" onclick="openM('moReqPerm')">🔑 Request Access</button>
</div>
<?php endif; endif; ?>

<div class="ph">
  <div class="ph-l">
    <div class="pt">Payroll — <?= date('F Y', strtotime($month.'-01')) ?></div>
    <div class="pd"><?= $activeEmps ?> active employees · <?= fmtINR((float)($stats['total_net']??0)) ?> total</div>
  </div>
  <div class="ph-r">
    <select class="fc" style="width:165px" onchange="window.location='?month='+this.value">
      <?php foreach ($shownMonths as $mv => $ml): ?>
      <option value="<?= $mv ?>" <?= $mv===$month?'selected':'' ?>><?= $ml ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($canW): ?>
    <a class="btn btn-s" href="?month=<?= $month ?>&export=1">📥 Export CSV</a>
    <?php if (!empty($payroll)): ?>
    <button class="btn btn-ok" onclick="payAll()">💸 Pay All Pending</button>
    <?php endif; ?>
    <button class="btn btn-p" onclick="genPayroll()" id="genBtn">⚙️ Generate <?= date('M Y',strtotime($month.'-01')) ?></button>
    <?php endif; ?>
  </div>
</div>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(5,1fr)">
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">💰</div></div><div class="sc-v"><?= fmtINR((float)($stats['total_net']??0)) ?></div><div class="sc-l">Total Payroll</div></div>
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">✅</div></div><div class="sc-v"><?= fmtINR((float)($stats['paid_net']??0)) ?></div><div class="sc-l">Paid Out</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">⏳</div></div><div class="sc-v"><?= (int)($stats['pending_c']??0) ?></div><div class="sc-l">Pending</div></div>
  <div class="sc re"><div class="sc-hd"><div class="sc-ic re">🏛️</div></div><div class="sc-v"><?= fmtINR((float)($stats['total_pf']??0)) ?></div><div class="sc-l">Total PF</div></div>
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">📋</div></div><div class="sc-v"><?= fmtINR((float)($stats['total_tax']??0)) ?></div><div class="sc-l">Tax Deducted</div></div>
</div>

<?php if (empty($payroll)): ?>
<div class="card">
  <div class="cb txt-c" style="padding:60px 20px">
    <div style="font-size:56px;margin-bottom:16px">💰</div>
    <div class="fw6 tlg">No payroll generated for <?= date('F Y',strtotime($month.'-01')) ?></div>
    <div class="tsec txs mt2 mb4"><?= $activeEmps ?> active employee<?= $activeEmps!=1?'s':'' ?> ready for payroll generation.</div>
    <?php if ($canW): ?>
    <button class="btn btn-p btn-xl" onclick="genPayroll()" id="genBtn2">⚙️ Generate Payroll for <?= date('F Y',strtotime($month.'-01')) ?></button>
    <?php else: ?>
    <div class="role-bar warn" style="display:inline-flex">⚠️ Only Admin/Manager can generate payroll.</div>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>

<!-- Payroll Table -->
<div class="card mb4">
  <div class="ch">
    <div class="ct">Payroll Details — <?= date('F Y',strtotime($month.'-01')) ?></div>
    <div class="flex gap2 aic">
      <span class="b gr"><?= $stats['paid_c']??0 ?> Paid</span>
      <span class="b am"><?= $stats['pending_c']??0 ?> Pending</span>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Dept</th><th>Basic</th><th>HRA</th><th>Allow.</th><th>PF</th><th>Tax</th><th>Net Salary</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($payroll as $p): ?>
        <tr>
          <td>
            <div class="flex aic gap2">
              <div class="av av-sm"><?= htmlspecialchars($p['initials']??'?') ?></div>
              <div>
                <div class="t-bold"><?= htmlspecialchars($p['name']) ?></div>
                <div class="txs tmut"><?= htmlspecialchars($p['role']??'') ?></div>
              </div>
            </div>
          </td>
          <td><span class="b bl"><?= htmlspecialchars($p['dept']??'') ?></span></td>
          <td class="tsec"><?= fmtINR((float)$p['basic']) ?></td>
          <td class="tsec"><?= fmtINR((float)$p['hra']) ?></td>
          <td class="tsec"><?= fmtINR((float)$p['allowances']) ?></td>
          <td class="tred"><?= fmtINR((float)$p['pf']) ?></td>
          <td class="tred"><?= fmtINR((float)$p['tax']) ?></td>
          <td class="tacc fw7" style="font-size:15px"><?= fmtINR((float)$p['net_salary']) ?></td>
          <td>
            <span class="b <?= $p['status']==='Paid'?'gr':'am' ?>"><?= $p['status'] ?></span>
            <?php if ($p['paid_on']): ?><div class="txs tmut"><?= date('d M',strtotime($p['paid_on'])) ?></div><?php endif; ?>
          </td>
          <td class="flex gap1 no-wrap">
            <!-- Print salary slip -->
            <a href="?month=<?= $month ?>&slip=<?= $p['id'] ?>" target="_blank" class="btn btn-bl btn-sm" title="Print Slip">🧾 Slip</a>
            <?php if ($canW): ?>
            <?php if ($p['status']==='Pending'): ?>
            <button class="btn btn-ok btn-sm" onclick="payOne(<?= $p['id'] ?>)">💸 Pay</button>
            <?php elseif (isAdmin()): ?>
            <!-- Admin can revert -->
            <button class="btn btn-d btn-sm" onclick="unpayOne(<?= $p['id'] ?>)" title="Revert to Pending">↩️</button>
            <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:var(--bg2)">
          <td colspan="2" style="padding:12px 14px;color:var(--t1);font-weight:700">TOTAL (<?= count($payroll) ?> employees)</td>
          <td style="padding:12px 14px;color:var(--t2)"><?= fmtINR(array_sum(array_column($payroll,'basic'))) ?></td>
          <td style="padding:12px 14px;color:var(--t2)"><?= fmtINR(array_sum(array_column($payroll,'hra'))) ?></td>
          <td style="padding:12px 14px;color:var(--t2)"><?= fmtINR(array_sum(array_column($payroll,'allowances'))) ?></td>
          <td style="padding:12px 14px;color:var(--red)"><?= fmtINR(array_sum(array_column($payroll,'pf'))) ?></td>
          <td style="padding:12px 14px;color:var(--red)"><?= fmtINR(array_sum(array_column($payroll,'tax'))) ?></td>
          <td style="padding:12px 14px;color:var(--acc);font-size:18px;font-weight:700"><?= fmtINR(array_sum(array_column($payroll,'net_salary'))) ?></td>
          <td colspan="2"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Charts -->
<div class="g2">
  <div class="card"><div class="ch"><div class="ct">Net Salary by Department</div></div>
    <div class="cb"><div style="height:240px"><canvas id="payChart"></canvas></div></div>
  </div>
  <div class="card"><div class="ch"><div class="ct">Cost Breakdown</div></div>
    <div class="cb" style="display:flex;justify-content:center"><div style="height:220px;width:220px"><canvas id="breakChart"></canvas></div></div>
  </div>
</div>

<script>
const depts={};
<?php foreach ($payroll as $p): ?>
depts['<?= addslashes($p['dept']??'Other') ?>']=(depts['<?= addslashes($p['dept']??'Other') ?>']||0)+<?= (float)$p['net_salary'] ?>;
<?php endforeach; ?>
const COLORS=['#f5a623','#3b82f6','#22c55e','#a855f7','#ef4444','#06b6d4'];
(function(){
const cc=getChartColors();
new Chart(document.getElementById('payChart'),{type:'bar',data:{labels:Object.keys(depts),datasets:[{label:'Net',data:Object.values(depts),backgroundColor:COLORS,borderRadius:8,borderSkipped:false}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text,callback:v=>fmtINR(v)}}}}});
new Chart(document.getElementById('breakChart'),{type:'doughnut',data:{labels:['Basic','HRA','Allowances','PF','Tax'],datasets:[{data:[<?= array_sum(array_column($payroll,'basic')) ?>,<?= array_sum(array_column($payroll,'hra')) ?>,<?= array_sum(array_column($payroll,'allowances')) ?>,<?= array_sum(array_column($payroll,'pf')) ?>,<?= array_sum(array_column($payroll,'tax')) ?>],backgroundColor:['#22c55e','#3b82f6','#f5a623','#ef4444','#a855f7'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11},padding:10}}},cutout:'60%'}});
})();
</script>
<?php endif; ?>

<?php if (!$canW && $role==='HR'): ?>
<div class="mo" id="moReqPerm">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">🔑 Request Payroll Access</div><button class="mo-cl" onclick="closeM('moReqPerm')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Reason *</label><textarea class="fc" id="reqReason" rows="3" placeholder="Reason for needing payroll access…"></textarea></div>
      <div class="fg"><label class="fl">Duration</label><select class="fc" id="reqHours"><option value="2">2 hours</option><option value="4" selected>4 hours</option><option value="8">Full day (8h)</option></select></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moReqPerm')">Cancel</button><button class="btn btn-p" onclick="submitReq()">📨 Submit</button></div>
  </div>
</div>
<?php endif; ?>

<script>
async function genPayroll() {
  const month = '<?= $month ?>';
  if (!confirm(`Generate payroll for ${month}?\n\nThis will create/update entries for ALL active employees.`)) return;
  const btns = document.querySelectorAll('#genBtn,#genBtn2');
  btns.forEach(b=>{ b.textContent='⏳ Generating…'; b.disabled=true; });
  try {
    const res = await apiPost({action:'generate_payroll', month});
    if (res.ok) { toast(res.msg || 'Payroll generated! ✅', 's'); setTimeout(()=>location.reload(), 900); }
    else { toast(res.msg, 'e'); btns.forEach(b=>{ b.textContent='⚙️ Generate'; b.disabled=false; }); }
  } catch(e) { toast('Network error: '+e.message,'e'); btns.forEach(b=>{ b.textContent='⚙️ Generate'; b.disabled=false; }); }
}
async function payOne(id) {
  if (!confirm('Mark this salary as paid?')) return;
  await apiPost({action:'pay_individual', id});
  toast('Salary paid! 💸'); location.reload();
}
async function unpayOne(id) {
  if (!confirm('Revert this payment to Pending? (Admin action)')) return;
  await apiPost({action:'unpay_individual', id});
  toast('Reverted to Pending','w'); location.reload();
}
async function payAll() {
  if (!confirm('Mark ALL pending salaries as paid?')) return;
  const res = await apiPost({action:'pay_all', month:'<?= $month ?>'});
  if (res.ok) { toast('All paid! ✅'); location.reload(); }
}
async function submitReq() {
  const reason = document.getElementById('reqReason')?.value?.trim();
  if (!reason) { toast('Please give a reason','w'); return; }
  const res = await apiPost({action:'request_permission', reason, hours:document.getElementById('reqHours').value});
  if (res.ok) { closeM('moReqPerm'); toast(res.msg,'i'); }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
