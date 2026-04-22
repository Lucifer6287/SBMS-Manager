<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('sales')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add' && canWrite('sales')) {
        q("INSERT INTO sales (product,customer,qty,unit_price,total,sale_date,channel) VALUES (?,?,?,?,?,?,?)",
          [$b['product'],$b['customer'],(int)($b['qty']??1),(float)($b['unit_price']??0),
           (float)($b['qty']??1)*(float)($b['unit_price']??0),$b['sale_date']??date('Y-m-d'),$b['channel']??'Direct']);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete' && canWrite('sales')) {
        q("DELETE FROM sales WHERE id=?",[$b['id']]);
        jsonOut(['ok'=>true]);
    }
    jsonOut(['ok'=>false,'msg'=>'No permission or unknown action']);
}

$pageTitle    = 'All-Time Sales';
$pageSubtitle = 'Complete sales history & analytics';
$curPage      = 'sales';

$sales   = rows("SELECT * FROM sales ORDER BY sale_date DESC, id DESC");
$stats   = row("SELECT COUNT(*) total, SUM(total) revenue, SUM(qty) units, AVG(total) avg_sale FROM sales");
$monthly = rows("SELECT DATE_FORMAT(sale_date,'%Y-%m') ym, DATE_FORMAT(sale_date,'%b %y') label, SUM(total) rev, COUNT(*) cnt FROM sales GROUP BY DATE_FORMAT(sale_date,'%Y-%m') ORDER BY ym DESC LIMIT 12");
$monthly = array_reverse($monthly);
$byChannel = rows("SELECT channel, COUNT(*) cnt, SUM(total) rev FROM sales GROUP BY channel ORDER BY rev DESC");
$topProducts = rows("SELECT product, COUNT(*) cnt, SUM(total) rev FROM sales GROUP BY product ORDER BY rev DESC LIMIT 10");
$canW = canWrite('sales');
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">All-Time Sales</div><div class="pd"><?= count($sales) ?> records · <?= fmtINR((float)($stats['revenue']??0)) ?> total</div></div>
  <div class="ph-r">
    <?php if ($canW): ?><button class="btn btn-p" onclick="openM('moSale')">+ Add Sale</button><?php endif; ?>
  </div>
</div>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">💰</div><span class="sc-tr up">All-time</span></div><div class="sc-v"><?= fmtINR((float)($stats['revenue']??0)) ?></div><div class="sc-l">Total Revenue</div></div>
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">🧾</div></div><div class="sc-v"><?= $stats['total']??0 ?></div><div class="sc-l">Total Sales</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">📦</div></div><div class="sc-v"><?= $stats['units']??0 ?></div><div class="sc-l">Units Sold</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">📊</div></div><div class="sc-v"><?= fmtINR((float)($stats['avg_sale']??0)) ?></div><div class="sc-l">Avg Sale Value</div></div>
</div>

<div class="g2 mb4">
  <div class="card">
    <div class="ch"><div class="ct">Monthly Revenue Trend</div></div>
    <div class="cb"><div style="height:220px"><canvas id="salesTrend"></canvas></div></div>
  </div>
  <div class="g2" style="gap:14px;display:flex;flex-direction:column">
    <div class="card">
      <div class="ch"><div class="ct">By Channel</div></div>
      <div class="cb" style="display:flex;justify-content:center"><div style="height:180px;width:180px"><canvas id="chanChart"></canvas></div></div>
    </div>
  </div>
</div>

<!-- Top Products -->
<div class="card mb4">
  <div class="ch"><div class="ct">Top Products</div></div>
  <div class="cb">
    <?php foreach ($topProducts as $tp): ?>
    <div class="flex jcsb aic mb3">
      <div class="f1">
        <div class="fw6 tsm text-ellipsis"><?= htmlspecialchars($tp['product']) ?></div>
        <div class="txs tmut"><?= $tp['cnt'] ?> sales</div>
      </div>
      <div class="txt-r ml-a" style="padding-left:12px;flex-shrink:0">
        <div class="tacc fw6"><?= fmtINR((float)$tp['rev']) ?></div>
        <div class="pb-w sm mt1" style="width:100px"><div class="pb-f" style="width:<?= min(100,round($tp['rev']/(max(1,array_column($topProducts,'rev')[0]))*100)) ?>%;background:var(--acc)"></div></div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($topProducts)): ?><div class="tmut txt-c">No sales data</div><?php endif; ?>
  </div>
</div>

<!-- Sales Table -->
<div class="card">
  <div class="ch"><div class="ct">Sales History</div>
    <div class="flex gap2">
      <input class="fc" placeholder="🔍 Search…" style="width:170px" oninput="globalSearchFn(this.value)">
      <select class="fc" id="chanFlt" style="width:130px" onchange="filterSales()">
        <option value="">All Channels</option>
        <option>Direct</option><option>Online</option><option>Referral</option><option>Partner</option><option>Other</option>
      </select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>#</th><th>Product</th><th>Customer</th><th>Qty</th><th>Unit Price</th><th>Total</th><th>Channel</th><th>Date</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
      <tbody id="sBody">
        <?php foreach ($sales as $s): ?>
        <tr data-ch="<?= $s['channel'] ?>">
          <td class="tmut txs"><?= $s['id'] ?></td>
          <td class="t-bold"><?= htmlspecialchars($s['product']??'—') ?></td>
          <td class="tsec"><?= htmlspecialchars($s['customer']??'—') ?></td>
          <td class="txt-c"><?= $s['qty'] ?></td>
          <td class="tsec"><?= fmtINR((float)$s['unit_price']) ?></td>
          <td class="tacc fw6"><?= fmtINR((float)$s['total']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($s['channel']) ?></span></td>
          <td class="tsec"><?= $s['sale_date'] ? date('d M Y',strtotime($s['sale_date'])) : '—' ?></td>
          <?php if ($canW): ?>
          <td><button class="btn btn-d btn-sm" onclick="delSale(<?= $s['id'] ?>)">🗑️</button></td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($sales)): ?>
        <tr><td colspan="9" class="txt-c tmut" style="padding:30px">No sales recorded yet</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<div class="mo" id="moSale">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📈 Add Sale Record</div><button class="mo-cl" onclick="closeM('moSale')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Product *</label><input class="fc" id="sProduct" placeholder="Product/service name"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Customer</label><input class="fc" id="sCust" placeholder="Customer name"></div>
        <div class="fg"><label class="fl">Channel</label><select class="fc" id="sChan"><option>Direct</option><option>Online</option><option>Referral</option><option>Partner</option><option>Other</option></select></div>
        <div class="fg"><label class="fl">Quantity</label><input class="fc" id="sQty" type="number" value="1" min="1"></div>
        <div class="fg"><label class="fl">Unit Price (₹)</label><input class="fc" id="sPrice" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Sale Date</label><input class="fc" id="sDate" type="date" value="<?= date('Y-m-d') ?>"></div>
      </div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moSale')">Cancel</button><button class="btn btn-p" onclick="addSale()">💾 Save</button></div>
  </div>
</div>
<?php endif; ?>

<script>
// Charts
(function(){
const cc=getChartColors();
new Chart(document.getElementById('salesTrend'),{type:'bar',data:{
  labels:<?= json_encode(array_column($monthly,'label')) ?: '[]' ?>,
  datasets:[{label:'Revenue',data:<?= json_encode(array_column($monthly,'rev')) ?: '[]' ?>,backgroundColor:'rgba(34,197,94,.8)',borderRadius:6,borderSkipped:false}]
},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text,callback:v=>fmtINR(v)}}}}});

const chanLabels=<?= json_encode(array_column($byChannel,'channel')) ?: '["Direct"]' ?>;
const chanVals=<?= json_encode(array_column($byChannel,'rev')) ?: '[0]' ?>;
new Chart(document.getElementById('chanChart'),{type:'doughnut',data:{labels:chanLabels,datasets:[{data:chanVals,backgroundColor:['#22c55e','#3b82f6','#f5a623','#a855f7','#9ca3b8'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11},padding:8}}},cutout:'60%'}});
})();

function filterSales(){
  const ch=document.getElementById('chanFlt').value;
  document.querySelectorAll('#sBody tr').forEach(r=>{ r.style.display=!ch||r.dataset.ch===ch?'':'none'; });
}
async function addSale(){
  const p=document.getElementById('sProduct').value.trim();
  if(!p){toast('Product required','w');return;}
  const res=await apiPost({action:'add',product:p,customer:document.getElementById('sCust').value,channel:document.getElementById('sChan').value,qty:document.getElementById('sQty').value,unit_price:document.getElementById('sPrice').value,sale_date:document.getElementById('sDate').value});
  if(res.ok){closeM('moSale');toast('Sale recorded!');location.reload();}
}
async function delSale(id){if(!confirm('Delete?'))return;await apiPost({action:'delete',id});toast('Deleted','w');location.reload();}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
