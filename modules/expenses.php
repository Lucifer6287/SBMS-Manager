<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$canW = canWriteWithTemp('expenses');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'add') {
        if (!$canW) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("INSERT INTO expenses (title,category,amount,date,type,status,notes) VALUES (?,?,?,?,?,'Pending',?)",
          [$b['title'],$b['category']??'',(float)($b['amount']??0),$b['date']??date('Y-m-d'),$b['type']??'One-time',$b['notes']??'']);
        logActivity('Add Expense','expenses',$b['title']);
        jsonOut(['ok'=>true,'id'=>lastId()]);
    }
    if ($act === 'pay') {
        if (!$canW) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("UPDATE expenses SET status='Paid' WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'unpay') {
        // FIX: Admin can revert paid expenses
        if (!isAdmin()) jsonOut(['ok'=>false,'msg'=>'Only Admin can revert paid expenses']);
        q("UPDATE expenses SET status='Pending' WHERE id=?", [$b['id']]);
        logActivity('Revert Expense','expenses','ID: '.$b['id']);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'edit') {
        if (!$canW) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("UPDATE expenses SET title=?,category=?,amount=?,date=?,type=?,notes=? WHERE id=?",
          [$b['title'],$b['category']??'',(float)($b['amount']??0),$b['date']??date('Y-m-d'),$b['type']??'One-time',$b['notes']??'',$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') {
        if (!$canW) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("DELETE FROM expenses WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown']);
}

if (isset($_GET['export']) && $canW) {
    $data = rows("SELECT title,category,amount,date,type,status,notes FROM expenses ORDER BY date DESC");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="expenses_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Title','Category','Amount','Date','Type','Status','Notes']);
    foreach ($data as $r) fputcsv($out, array_values($r));
    fclose($out); exit;
}

$pageTitle = 'Expenses'; $pageSubtitle = 'Track and manage business expenses'; $curPage = 'expenses';
$expenses = rows("SELECT * FROM expenses ORDER BY date DESC, created_at DESC");
$stats = row("SELECT COALESCE(SUM(CASE WHEN status='Paid' THEN amount END),0) paid, COALESCE(SUM(CASE WHEN status='Pending' THEN amount END),0) pending, SUM(type='Recurring') recurring, COUNT(*) total FROM expenses");
$cats = rows("SELECT category, SUM(amount) v FROM expenses GROUP BY category ORDER BY v DESC");
include __DIR__ . '/../includes/header.php';

if (isAdmin()): ?>
<div class="role-bar info mb4">🔑 <strong>Admin</strong>: Welcome </div>
<?php endif; ?>

<div class="ph">
  <div class="ph-l"><div class="pt">Expense Tracker</div><div class="pd"><?= count($expenses) ?> entries</div></div>
  <div class="ph-r">
    <?php if ($canW): ?>
    <a class="btn btn-s" href="?export=1">📥 Export CSV</a>
    <button class="btn btn-p" onclick="openM('moExp')">+ Add Expense</button>
    <?php endif; ?>
  </div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc re"><div class="sc-hd"><div class="sc-ic re">💸</div></div><div class="sc-v"><?= fmtINR((float)($stats['paid']??0)) ?></div><div class="sc-l">Total Paid</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">⏳</div></div><div class="sc-v"><?= fmtINR((float)($stats['pending']??0)) ?></div><div class="sc-l">Pending</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">🔄</div></div><div class="sc-v"><?= (int)($stats['recurring']??0) ?></div><div class="sc-l">Recurring</div></div>
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">📋</div></div><div class="sc-v"><?= (int)($stats['total']??0) ?></div><div class="sc-l">Total Entries</div></div>
</div>

<div class="g2 mb4">
  <div class="card"><div class="ch"><div class="ct">Monthly Trend</div></div><div class="cb"><div style="height:220px"><canvas id="expTrend"></canvas></div></div></div>
  <div class="card"><div class="ch"><div class="ct">By Category</div></div><div class="cb" style="display:flex;justify-content:center"><div style="height:200px;width:200px"><canvas id="expCat"></canvas></div></div></div>
</div>

<div class="card">
  <div class="ch"><div class="ct">All Expenses</div>
    <div class="flex gap2">
      <input class="fc" placeholder="🔍 Search…" style="width:160px" oninput="globalSearchFn(this.value)">
      <select class="fc" id="expFlt" style="width:130px" onchange="filterExp()"><option value="">All Status</option><option>Paid</option><option>Pending</option></select>
      <select class="fc" id="expCatFlt" style="width:140px" onchange="filterExp()"><option value="">All Categories</option><?php foreach ($cats as $c): ?><option><?= htmlspecialchars($c['category']) ?></option><?php endforeach; ?></select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Type</th><th>Amount</th><th>Status</th><th>Notes</th><th>Actions</th></tr></thead>
      <tbody id="expBody">
        <?php foreach ($expenses as $e): ?>
        <tr data-status="<?= $e['status'] ?>" data-cat="<?= htmlspecialchars($e['category']??'') ?>">
          <td class="tsec no-wrap"><?= date('d M Y',strtotime($e['date'])) ?></td>
          <td class="t-bold"><?= htmlspecialchars($e['title']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($e['category']??'') ?></span></td>
          <td><span class="b <?= $e['type']==='Recurring'?'pu':'gy' ?>"><?= $e['type'] ?></span></td>
          <td class="tacc fw6"><?= fmtINR((float)$e['amount']) ?></td>
          <td><span class="b <?= $e['status']==='Paid'?'gr':'am' ?>"><?= $e['status'] ?></span></td>
          <td class="tsec tsm" style="max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($e['notes']??'—') ?></td>
          <td class="flex gap1 no-wrap">
            <?php if ($canW): ?>
            <?php if ($e['status']==='Pending'): ?>
            <button class="btn btn-ok btn-sm" onclick="payExp(<?= $e['id'] ?>)">✅ Pay</button>
            <button class="btn btn-g btn-sm" onclick="editExp(<?= $e['id'] ?>,'<?= htmlspecialchars(addslashes($e['title'])) ?>','<?= $e['category'] ?>',<?= $e['amount'] ?>,'<?= $e['date'] ?>','<?= $e['type'] ?>','<?= htmlspecialchars(addslashes($e['notes']??'')) ?>')">✏️</button>
            <?php elseif (isAdmin()): ?>
            <!-- FIX: Admin can revert paid expenses -->
            <button class="btn btn-d btn-sm" onclick="unpayExp(<?= $e['id'] ?>)" title="Revert to Pending">↩️ Revert</button>
            <?php else: ?>
            <span class="txs tmut">Paid</span>
            <?php endif; ?>
            <button class="btn btn-d btn-sm" onclick="delExp(<?= $e['id'] ?>)">🗑️</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<div class="mo" id="moExp">
  <div class="mo-box">
    <div class="mo-h"><div class="mo-t" id="expMoTitle">💸 Add Expense</div><button class="mo-cl" onclick="closeM('moExp')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Title *</label><input class="fc" id="eTitle" placeholder="e.g. Server Hosting"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Amount (₹) *</label><input class="fc" id="eAmt" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Date *</label><input class="fc" id="eDt" type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="fg"><label class="fl">Category</label><select class="fc" id="eCat"><option>Technology</option><option>Operations</option><option>HR</option><option>Marketing</option><option>Other</option></select></div>
        <div class="fg"><label class="fl">Type</label><select class="fc" id="eTyp"><option>One-time</option><option>Recurring</option></select></div>
      </div>
      <div class="fg"><label class="fl">Notes</label><input class="fc" id="eNt" placeholder="Optional notes"></div>
    </div>
    <div class="mo-f">
      <input type="hidden" id="eId" value="0">
      <button class="btn btn-s" onclick="closeM('moExp')">Cancel</button>
      <button class="btn btn-p" onclick="saveExp()">💾 Save</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function(){
  const cc = getChartColors();

  new Chart(document.getElementById('expTrend'),{type:'line',data:{labels:['Oct','Nov','Dec','Jan','Feb','Mar'],datasets:[
    {label:'Expenses',data:[280000,310000,450000,290000,320000,<?= (float)($stats['paid']??0)+(float)($stats['pending']??0) ?>],borderColor:cc.red,backgroundColor:'rgba(239,68,68,.1)',fill:true,tension:.4},
    {label:'Budget',data:[350000,350000,400000,350000,350000,550000],borderColor:cc.accent,borderDash:[6,3],backgroundColor:'transparent',tension:.4}
  ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{color:cc.text}}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text,callback:v=>fmtINR(v)}}}}});

  new Chart(document.getElementById('expCat'),{type:'doughnut',data:{labels:<?= json_encode(array_column($cats,'category')) ?>,datasets:[{data:<?= json_encode(array_column($cats,'v')) ?>,backgroundColor:['#a855f7','#3b82f6','#f5a623','#22c55e','#ef4444','#06b6d4'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11},padding:8}}},cutout:'60%'}});
})();

function filterExp(){
  const st=document.getElementById('expFlt').value;
  const cat=document.getElementById('expCatFlt').value;
  document.querySelectorAll('#expBody tr').forEach(r=>{ r.style.display=(!st||r.dataset.status===st)&&(!cat||r.dataset.cat===cat)?'':'none'; });
}

function editExp(id,title,cat,amt,date,type,notes){
  document.getElementById('eId').value=id;
  document.getElementById('eTitle').value=title;
  document.getElementById('eCat').value=cat||'Technology';
  document.getElementById('eAmt').value=amt;
  document.getElementById('eDt').value=date;
  document.getElementById('eTyp').value=type||'One-time';
  document.getElementById('eNt').value=notes;
  document.getElementById('expMoTitle').textContent='✏️ Edit Expense';
  openM('moExp');
}

async function saveExp(){
  const title=document.getElementById('eTitle').value.trim();
  const amt=document.getElementById('eAmt').value;
  if(!title||!amt){toast('Title and amount required','w');return;}
  const id=parseInt(document.getElementById('eId').value)||0;
  const data={action:id?'edit':'add',title,amount:amt,date:document.getElementById('eDt').value,category:document.getElementById('eCat').value,type:document.getElementById('eTyp').value,notes:document.getElementById('eNt').value};
  if(id)data.id=id;
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
  const d=await r.json();
  if(d.ok){closeM('moExp');toast(id?'Updated!':'Expense added!');location.reload();}
  else toast(d.msg,'e');
}

async function payExp(id){
  if(!confirm('Mark this expense as Paid?'))return;
  await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'pay',id})});
  toast('Marked as paid!'); location.reload();
}
async function unpayExp(id){
  if(!confirm('Revert this paid expense back to Pending? (Admin action)'))return;
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'unpay',id})});
  const d=await r.json();
  if(d.ok){toast('Reverted to Pending ↩️','w');location.reload();}
  else toast(d.msg,'e');
}
async function delExp(id){
  if(!confirm('Delete this expense?'))return;
  await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete',id})});
  toast('Deleted','w'); location.reload();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
