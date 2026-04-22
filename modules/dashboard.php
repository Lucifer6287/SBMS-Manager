<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$pageTitle    = 'Dashboard';
$pageSubtitle = 'Business overview · '.date('d M Y');
$curPage      = 'dashboard';
$B            = BASE_PATH;

// Fetch all stats
try {
    $totalRev    = row("SELECT COALESCE(SUM(amount),0) v FROM orders WHERE payment='Paid'")['v'];
    $totalExp    = row("SELECT COALESCE(SUM(amount),0) v FROM expenses WHERE status='Paid'")['v'];
    $profit      = $totalRev - $totalExp;
    $orders      = row("SELECT COUNT(*) total, SUM(status IN ('Pending','Processing')) pending, SUM(status='Delivered') delivered FROM orders");
    $employees   = row("SELECT COUNT(*) total, SUM(status='Active') active, SUM(status='On Leave') onleave FROM employees");
    $products    = row("SELECT COUNT(*) total, SUM(stock=0) oos, SUM(stock>0 AND stock<=5) low FROM products");
    $pendingExp  = row("SELECT COALESCE(SUM(amount),0) v FROM expenses WHERE status='Pending'")['v'];
    $payroll     = row("SELECT COALESCE(SUM(salary),0) v FROM employees WHERE status='Active'")['v'];
    $openJobs    = row("SELECT COUNT(*) v FROM job_postings WHERE status='Open'")['v'];
    $pendLeave   = row("SELECT COUNT(*) v FROM leave_requests WHERE status='Pending'")['v'];
    $allTimeSales= row("SELECT COALESCE(SUM(total),0) v, COUNT(*) cnt FROM sales")['v'];
    $recentOrders= rows("SELECT * FROM orders ORDER BY created_at DESC LIMIT 5");
    $upcomingEvs = rows("SELECT * FROM events WHERE start_date >= CURDATE() ORDER BY start_date LIMIT 4");
    $announcements=rows("SELECT * FROM announcements WHERE pinned=1 OR created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY pinned DESC, created_at DESC LIMIT 3");
    $oStats      = row("SELECT SUM(status='Pending') p, SUM(status='Processing') pr, SUM(status='Shipped') sh, SUM(status='Delivered') d FROM orders");
    $expCats     = rows("SELECT category, SUM(amount) v FROM expenses GROUP BY category ORDER BY v DESC LIMIT 6");
} catch (Exception $e) {
    $totalRev=$totalExp=$profit=$pendingExp=$payroll=$allTimeSales=0;
    $orders=['total'=>0,'pending'=>0,'delivered'=>0];
    $employees=['total'=>0,'active'=>0,'onleave'=>0];
    $products=['total'=>0,'oos'=>0,'low'=>0];
    $openJobs=$pendLeave=0;
    $recentOrders=$upcomingEvs=$announcements=[];
    $oStats=['p'=>0,'pr'=>0,'sh'=>0,'d'=>0];
    $expCats=[];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- KPI Stats Grid -->
<div class="sg">
  <div class="sc am" onclick="location.href='<?= $B ?>/modules/orders.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic am">💰</div><span class="sc-tr up">↑ 12.4%</span></div>
    <div class="sc-v"><?= fmtINR((float)$totalRev) ?></div>
    <div class="sc-l">Total Revenue</div>
    <div class="sc-s">Net: <?= fmtINR((float)$profit) ?> · <?= $totalRev>0?round($profit/$totalRev*100,1):0 ?>% margin</div>
  </div>
  <div class="sc re" onclick="location.href='<?= $B ?>/modules/expenses.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic re">📉</div><span class="sc-tr dn">↑ 5.1%</span></div>
    <div class="sc-v"><?= fmtINR((float)$totalExp) ?></div>
    <div class="sc-l">Total Expenses</div>
    <div class="sc-s"><?= fmtINR((float)$pendingExp) ?> pending</div>
  </div>
  <div class="sc gr">
    <div class="sc-hd"><div class="sc-ic gr">📈</div><span class="sc-tr up">↑ 18.3%</span></div>
    <div class="sc-v"><?= fmtINR((float)$profit) ?></div>
    <div class="sc-l">Net Profit</div>
    <div class="sc-s">Margin: <?= $totalRev>0?round($profit/$totalRev*100,1):0 ?>%</div>
  </div>
  <div class="sc bl" onclick="location.href='<?= $B ?>/modules/sales.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic bl">📊</div><span class="sc-tr up">All-time</span></div>
    <div class="sc-v"><?= fmtINR((float)$allTimeSales) ?></div>
    <div class="sc-l">All-Time Sales</div>
    <div class="sc-s">View complete history →</div>
  </div>
  <div class="sc bl" onclick="location.href='<?= $B ?>/modules/orders.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic bl">🧾</div><span class="sc-tr ne"><?= $orders['pending'] ?> active</span></div>
    <div class="sc-v"><?= $orders['total'] ?></div>
    <div class="sc-l">Total Orders</div>
    <div class="sc-s"><?= $orders['delivered'] ?> delivered</div>
  </div>
  <div class="sc pu" onclick="location.href='<?= $B ?>/modules/employees.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic pu">👥</div><span class="sc-tr up"><?= $employees['active'] ?> active</span></div>
    <div class="sc-v"><?= $employees['total'] ?></div>
    <div class="sc-l">Employees</div>
    <div class="sc-s"><?= $employees['onleave'] ?> on leave · <?= fmtINR((float)$payroll) ?>/mo</div>
  </div>
  <div class="sc am" onclick="location.href='<?= $B ?>/modules/products.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic am">📦</div><span class="sc-tr <?= $products['oos']>0?'dn':'up' ?>"><?= $products['low'] ?> low</span></div>
    <div class="sc-v"><?= $products['total'] ?></div>
    <div class="sc-l">Products</div>
    <div class="sc-s"><?= $products['oos'] ?> out of stock</div>
  </div>
  <div class="sc cy" onclick="location.href='<?= $B ?>/modules/recruitment.php'" style="cursor:pointer">
    <div class="sc-hd"><div class="sc-ic cy">🎯</div><span class="sc-tr ne">Hiring</span></div>
    <div class="sc-v"><?= $openJobs ?></div>
    <div class="sc-l">Open Positions</div>
    <div class="sc-s">Active recruitment</div>
  </div>
</div>

<!-- Charts Row -->
<div class="g64 mb4">
  <div class="card">
    <div class="ch">
      <div class="ch-l"><div class="ct">Revenue vs Expenses</div><div class="cs">Last 6 months</div></div>
      <div class="flex gap2"><span class="b am"><span class="b-dot"></span>Revenue</span><span class="b re"><span class="b-dot"></span>Expenses</span></div>
    </div>
    <div class="cb"><div style="height:240px"><canvas id="revChart"></canvas></div></div>
  </div>
  <div class="card">
    <div class="ch"><div class="ch-l"><div class="ct">Expense Breakdown</div><div class="cs">By category</div></div></div>
    <div class="cb"><div style="height:220px"><canvas id="expPie"></canvas></div></div>
  </div>
</div>

<div class="g3 mb4">
  <!-- Announcements -->
  <div class="card">
    <div class="ch"><div class="ct">📢 Announcements</div><a href="<?= $B ?>/modules/announcements.php" class="btn btn-g btn-sm">View All</a></div>
    <div class="cb" style="padding:0">
      <?php if (empty($announcements)): ?>
      <div class="cb tmut txt-c" style="padding:24px">No announcements</div>
      <?php else: foreach ($announcements as $a): ?>
      <div class="ai" style="padding:13px 18px">
        <div class="ai-dot" style="background:<?= $a['type']==='Urgent'?'var(--red)':($a['type']==='Event'?'var(--blu)':'var(--acc)') ?>"></div>
        <div>
          <div class="ai-tx"><strong><?= htmlspecialchars($a['title']) ?></strong><?= $a['pinned']?' 📌':'' ?></div>
          <div class="ai-tm"><?= date('d M',strtotime($a['created_at'])) ?> · <span class="b <?= $a['type']==='Urgent'?'re':($a['type']==='Event'?'bl':'am') ?>"><?= $a['type'] ?></span></div>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- Upcoming Events -->
  <div class="card">
    <div class="ch"><div class="ct">📆 Upcoming Events</div><a href="<?= $B ?>/modules/events.php" class="btn btn-g btn-sm">Calendar</a></div>
    <div class="cb" style="padding:0">
      <?php if (empty($upcomingEvs)): ?>
      <div class="cb tmut txt-c" style="padding:24px">No upcoming events</div>
      <?php else: foreach ($upcomingEvs as $ev):
        $tc = ['Meeting'=>'#3b82f6','Holiday'=>'#22c55e','Training'=>'#f5a623','Conference'=>'#a855f7','Other'=>'#9ca3b8'][$ev['type']]??'#9ca3b8';
      ?>
      <div class="ai" style="padding:13px 18px">
        <div style="width:4px;height:40px;background:<?= $tc ?>;border-radius:99px;flex-shrink:0;margin-top:0"></div>
        <div>
          <div class="fw6 tsm"><?= htmlspecialchars($ev['title']) ?></div>
          <div class="txs tmut"><?= date('d M Y',strtotime($ev['start_date'])) ?><?= $ev['location']?' · 📍'.htmlspecialchars($ev['location']):'' ?></div>
          <span class="b" style="background:<?= $tc ?>22;color:<?= $tc ?>;font-size:10px;margin-top:2px;display:inline-flex"><?= $ev['type'] ?></span>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- Order Pipeline -->
  <div class="card">
    <div class="ch"><div class="ct">Order Pipeline</div></div>
    <div class="cb" style="display:flex;flex-direction:column;align-items:center;gap:12px">
      <div style="height:190px;width:190px"><canvas id="ordDonut"></canvas></div>
      <div class="flex gap3 fw">
        <?php foreach (['Pending'=>['am',$oStats['p']],'Processing'=>['bl',$oStats['pr']],'Shipped'=>['pu',$oStats['sh']],'Delivered'=>['gr',$oStats['d']]] as $k=>[$c,$v]): ?>
        <div class="txt-c"><div class="kpi-v" style="font-size:18px"><?= $v ?></div><div class="txs tmut"><?= $k ?></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Recent Orders + HRMS Quick View -->
<div class="g2 mb4">
  <div class="card">
    <div class="ch"><div class="ct">Recent Orders</div><a href="<?= $B ?>/modules/orders.php" class="btn btn-p btn-sm">+ New Order</a></div>
    <div class="tw">
      <table>
        <thead><tr><th>Order ID</th><th>Customer</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($recentOrders as $o): ?>
          <tr>
            <td class="t-bold t-mono tacc"><?= htmlspecialchars($o['code']) ?></td>
            <td><?= htmlspecialchars($o['customer']) ?></td>
            <td class="tacc fw6"><?= fmtINR((float)$o['amount']) ?></td>
            <td><span class="b <?= $o['status']==='Delivered'?'gr':($o['status']==='Processing'?'bl':($o['status']==='Shipped'?'pu':'am')) ?>"><?= $o['status'] ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="ch"><div class="ct">HRMS Quick View</div><a href="<?= $B ?>/modules/employees.php" class="btn btn-g btn-sm">View Team →</a></div>
    <div class="cb" style="padding:0">
      <?php $emps = rows("SELECT * FROM employees ORDER BY status,name LIMIT 6"); ?>
      <?php foreach ($emps as $e): ?>
      <a href="<?= $B ?>/modules/employees.php?id=<?= $e['id'] ?>" style="display:flex;align-items:center;gap:12px;padding:11px 18px;border-bottom:1px solid var(--bd);text-decoration:none;transition:var(--tr)" onmouseover="this.style.background='var(--bgh)'" onmouseout="this.style.background=''">
        <div class="av av-sm"><?= htmlspecialchars($e['initials']??'?') ?></div>
        <div class="f1"><div class="fw6 tsm"><?= htmlspecialchars($e['name']) ?></div><div class="txs tmut"><?= htmlspecialchars($e['role']??'') ?></div></div>
        <span class="b <?= $e['status']==='Active'?'gr':($e['status']==='On Leave'?'am':'re') ?>"><?= $e['status'] ?></span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script>
(function(){
const cc=getChartColors();
// Revenue chart
new Chart(document.getElementById('revChart'),{type:'bar',data:{labels:['Oct','Nov','Dec','Jan','Feb','Mar'],datasets:[
  {label:'Revenue',data:[280000,320000,410000,295000,330000,<?= (int)$totalRev ?>],backgroundColor:'rgba(245,166,35,.85)',borderRadius:7,borderSkipped:false},
  {label:'Expenses',data:[200000,240000,310000,225000,280000,<?= (int)$totalExp ?>],backgroundColor:'rgba(239,68,68,.65)',borderRadius:7,borderSkipped:false}
]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{color:cc.text,font:{size:11,weight:'500'}}}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text,font:{size:11}}},y:{grid:{color:cc.grid},ticks:{color:cc.text,font:{size:11},callback:v=>fmtINR(v)}}}}});

// Expense pie
const cats=<?= json_encode(array_column($expCats,'category')) ?>;
const cvals=<?= json_encode(array_column($expCats,'v')) ?>;
new Chart(document.getElementById('expPie'),{type:'doughnut',data:{labels:cats.length?cats:['No Data'],datasets:[{data:cvals.length?cvals:[1],backgroundColor:['#a855f7','#3b82f6','#f5a623','#22c55e','#ef4444','#06b6d4'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11,weight:'500'},padding:10}}},cutout:'65%'}});

// Order donut
new Chart(document.getElementById('ordDonut'),{type:'doughnut',data:{labels:['Pending','Processing','Shipped','Delivered'],datasets:[{data:[<?= (int)($oStats['p']??0) ?>,<?= (int)($oStats['pr']??0) ?>,<?= (int)($oStats['sh']??0) ?>,<?= (int)($oStats['d']??0) ?>],backgroundColor:['#f5a623','#3b82f6','#a855f7','#22c55e'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},cutout:'70%'}});
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
