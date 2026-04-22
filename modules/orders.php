<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add') {
        $code = 'ORD-'.(1000 + (row("SELECT COUNT(*) c FROM orders")['c'] ?? 0) + 1);
        q("INSERT INTO orders (code,customer,product,amount,date,status,payment,notes) VALUES (?,?,?,?,?,'Pending',?,?)",
          [$code,$b['customer'],$b['product']??'',(float)($b['amount']??0),$b['date']??date('Y-m-d'),$b['payment']??'Unpaid',$b['notes']??'']);
        jsonOut(['ok'=>true,'code'=>$code,'id'=>lastId()]);
    }
    if ($act === 'advance') {
        $flow=['Pending'=>'Processing','Processing'=>'Shipped','Shipped'=>'Delivered'];
        $o = row("SELECT status FROM orders WHERE id=?",[$b['id']]);
        if ($o && isset($flow[$o['status']])) { q("UPDATE orders SET status=? WHERE id=?",[$flow[$o['status']],$b['id']]); jsonOut(['ok'=>true,'next'=>$flow[$o['status']]]); }
        jsonOut(['ok'=>false,'msg'=>'Already delivered']);
    }
    if ($act === 'update_payment') { q("UPDATE orders SET payment=? WHERE id=?",[$b['payment'],$b['id']]); jsonOut(['ok'=>true]); }
    if ($act === 'delete') { q("DELETE FROM orders WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    jsonOut(['ok'=>false]);
}

$pageTitle = 'Orders'; $pageSubtitle = 'Order management & tracking'; $curPage = 'orders';
$orders = rows("SELECT * FROM orders ORDER BY created_at DESC");
$stats = row("SELECT COUNT(*) total, SUM(status='Delivered') delivered, SUM(status='Processing') processing, SUM(status='Pending') pending, SUM(amount) total_rev, SUM(CASE WHEN payment='Paid' THEN amount END) collected FROM orders");
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Orders</div><div class="pd"><?= $stats['total'] ?> orders · <?= fmtINR((float)($stats['total_rev']??0)) ?> total revenue</div></div>
  <div class="ph-r"><button class="btn btn-p" onclick="openM('moOrd')">+ New Order</button></div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc gr"><div class="sc-ic gr">✅</div><div class="sc-v mt2"><?= $stats['delivered'] ?></div><div class="sc-l">Delivered</div></div>
  <div class="sc bl"><div class="sc-ic bl">⚙️</div><div class="sc-v mt2"><?= $stats['processing'] ?></div><div class="sc-l">Processing</div></div>
  <div class="sc am"><div class="sc-ic am">⏳</div><div class="sc-v mt2"><?= $stats['pending'] ?></div><div class="sc-l">Pending</div></div>
  <div class="sc pu"><div class="sc-ic pu">💰</div><div class="sc-v mt2"><?= fmtINR((float)($stats['collected']??0)) ?></div><div class="sc-l">Collected</div></div>
</div>

<div class="g2 mb4">
  <div class="card"><div class="ch"><div class="ct">Revenue by Order</div></div><div class="cb"><div style="height:220px"><canvas id="ordRev"></canvas></div></div></div>
  <div class="card"><div class="ch"><div class="ct">Payment Status</div></div><div class="cb" style="display:flex;justify-content:center"><div style="height:200px;width:200px"><canvas id="payC"></canvas></div></div></div>
</div>

<div class="card">
  <div class="ch"><div class="ct">All Orders</div>
    <div class="flex gap2">
      <input class="fc" id="ordSrch" placeholder="🔍 Search…" style="width:170px" oninput="filterOrds()">
      <select class="fc" id="ordFlt" style="width:150px" onchange="filterOrds()"><option value="">All Status</option><option>Pending</option><option>Processing</option><option>Shipped</option><option>Delivered</option><option>Cancelled</option></select>
      <select class="fc" id="payFlt" style="width:130px" onchange="filterOrds()"><option value="">All Payments</option><option>Unpaid</option><option>Partial</option><option>Paid</option></select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Order ID</th><th>Customer</th><th>Products</th><th>Amount</th><th>Date</th><th>Status</th><th>Payment</th><th>Actions</th></tr></thead>
      <tbody id="ordBody">
        <?php foreach ($orders as $o): ?>
        <tr data-status="<?= $o['status'] ?>" data-pay="<?= $o['payment'] ?>" data-search="<?= strtolower(htmlspecialchars($o['customer'].' '.$o['code'])) ?>">
          <td class="t-bold t-mono tacc"><?= htmlspecialchars($o['code']) ?></td>
          <td class="t-bold"><?= htmlspecialchars($o['customer']) ?></td>
          <td class="tsec tsm" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($o['product']??'') ?></td>
          <td class="tacc fw6"><?= fmtINR((float)$o['amount']) ?></td>
          <td class="tsec"><?= $o['date'] ? date('d M Y',strtotime($o['date'])) : '—' ?></td>
          <td><span class="b <?= $o['status']==='Delivered'?'gr':($o['status']==='Processing'?'bl':($o['status']==='Shipped'?'pu':($o['status']==='Cancelled'?'re':'am'))) ?>"><?= $o['status'] ?></span></td>
          <td>
            <select class="fc" style="width:90px;padding:4px 8px;font-size:11px" onchange="updatePay(<?= $o['id'] ?>,this.value)">
              <?php foreach (['Unpaid','Partial','Paid'] as $p): ?>
              <option <?= $o['payment']===$p?'selected':'' ?>><?= $p ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td class="flex gap1">
            <?php if ($o['status']!=='Delivered' && $o['status']!=='Cancelled'): ?>
            <button class="btn btn-ok btn-sm" onclick="advOrd(<?= $o['id'] ?>)">→ Next</button>
            <?php endif; ?>
            <button class="btn btn-d btn-sm" onclick="delOrd(<?= $o['id'] ?>)">🗑️</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="mo" id="moOrd">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t">🧾 New Order</div><button class="mo-cl" onclick="closeM('moOrd')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg"><label class="fl">Customer / Company *</label><input class="fc" id="oCust" placeholder="Customer name"></div>
        <div class="fg"><label class="fl">Date *</label><input class="fc" id="oDt" type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="fg" style="grid-column:1/-1"><label class="fl">Products / Description *</label><input class="fc" id="oProd" placeholder="e.g. Laptop x2, Chair x5"></div>
        <div class="fg"><label class="fl">Amount (₹) *</label><input class="fc" id="oAmt" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Payment Status</label><select class="fc" id="oPay"><option>Unpaid</option><option>Partial</option><option>Paid</option></select></div>
      </div>
      <div class="fg"><label class="fl">Notes</label><textarea class="fc" id="oNotes" rows="2" placeholder="Special instructions, delivery notes…"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moOrd')">Cancel</button><button class="btn btn-p" onclick="addOrd()">💾 Create Order</button></div>
  </div>
</div>

<script>
(function(){
const cc=getChartColors();
new Chart(document.getElementById('ordRev'),{type:'bar',data:{labels:<?= json_encode(array_column($orders,'code')) ?>,datasets:[{label:'Revenue',data:<?= json_encode(array_column($orders,'amount')) ?>,backgroundColor:<?= json_encode(array_map(fn($o)=>$o['payment']==='Paid'?'#22c55e':($o['payment']==='Partial'?'#f5a623':'#ef4444'),$orders)) ?>,borderRadius:6,borderSkipped:false}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text,maxRotation:45}},y:{grid:{color:cc.grid},ticks:{color:cc.text,callback:v=>fmtINR(v)}}}}});

const paidC=<?= (int)($stats['total']??0)-count(array_filter($orders,fn($o)=>$o['payment']==='Paid'))-count(array_filter($orders,fn($o)=>$o['payment']==='Partial')) ?>;
new Chart(document.getElementById('payC'),{type:'doughnut',data:{labels:['Paid','Partial','Unpaid'],datasets:[{data:[<?= count(array_filter($orders,fn($o)=>$o['payment']==='Paid')) ?>,<?= count(array_filter($orders,fn($o)=>$o['payment']==='Partial')) ?>,<?= count(array_filter($orders,fn($o)=>$o['payment']==='Unpaid')) ?>],backgroundColor:['#22c55e','#f5a623','#ef4444'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11}}}},cutout:'65%'}});
})();

function filterOrds(){const q=document.getElementById('ordSrch').value.toLowerCase();const st=document.getElementById('ordFlt').value;const py=document.getElementById('payFlt').value;document.querySelectorAll('#ordBody tr').forEach(r=>{r.style.display=(!q||r.dataset.search.includes(q))&&(!st||r.dataset.status===st)&&(!py||r.dataset.pay===py)?'':'none';});}

async function addOrd(){
  const cust=document.getElementById('oCust').value.trim(),amt=document.getElementById('oAmt').value;
  if(!cust||!amt){toast('Customer and amount required','w');return;}
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'add',customer:cust,product:document.getElementById('oProd').value,amount:amt,date:document.getElementById('oDt').value,payment:document.getElementById('oPay').value,notes:document.getElementById('oNotes').value})});
  const d=await r.json();if(d.ok){closeM('moOrd');toast('Order '+d.code+' created!');location.reload();}
}
async function advOrd(id){const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'advance',id})});const d=await r.json();if(d.ok){toast('Moved to '+d.next+'!');location.reload();}else toast(d.msg,'w');}
async function updatePay(id,payment){await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'update_payment',id,payment})});toast('Payment updated!');}
async function delOrd(id){if(!confirm('Delete order?'))return;await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete',id})});toast('Deleted','w');location.reload();}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
