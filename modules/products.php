<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add') {
        $stock = (int)($b['stock']??0);
        $status = $stock===0 ? 'Out of Stock' : ($stock<=5 ? 'Low Stock' : 'In Stock');
        q("INSERT INTO products (name,sku,category,supplier,price,cost,stock,used_qty,emoji,status,description) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
          [$b['name'],$b['sku'],$b['category']??'',$b['supplier']??'',(float)($b['price']??0),(float)($b['cost']??0),$stock,(int)($b['used_qty']??0),$b['emoji']??'📦',$status,$b['description']??'']);
        jsonOut(['ok'=>true,'id'=>lastId()]);
    }
    if ($act === 'edit') {
        $stock = (int)($b['stock']??0);
        $status = $stock===0 ? 'Out of Stock' : ($stock<=5 ? 'Low Stock' : 'In Stock');
        q("UPDATE products SET name=?,sku=?,category=?,supplier=?,price=?,cost=?,stock=?,used_qty=?,emoji=?,status=?,description=? WHERE id=?",
          [$b['name'],$b['sku'],$b['category']??'',$b['supplier']??'',(float)($b['price']??0),(float)($b['cost']??0),$stock,(int)($b['used_qty']??0),$b['emoji']??'📦',$status,$b['description']??'',$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') { q("DELETE FROM products WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    jsonOut(['ok'=>false,'msg'=>'Unknown']);
}

$pageTitle = 'Products'; $pageSubtitle = 'Inventory management'; $curPage = 'products';
$products = rows("SELECT * FROM products ORDER BY category, name");
$stats = row("SELECT COUNT(*) total, SUM(status='In Stock') in_stock, SUM(status='Low Stock') low, SUM(status='Out of Stock') oos, SUM((price-cost)*stock) inv_val FROM products");
$cats = rows("SELECT category, COUNT(*) cnt, SUM(stock) total_stock FROM products GROUP BY category");
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Product Inventory</div><div class="pd"><?= $stats['total'] ?> products · <?= fmtINR((float)($stats['inv_val']??0)) ?> inventory value</div></div>
  <div class="ph-r">
    <button class="btn btn-s">📤 Export</button>
    <button class="btn btn-p" onclick="openM('moProd')">+ Add Product</button>
  </div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc gr"><div class="sc-ic gr">✅</div><div class="sc-v mt2"><?= $stats['in_stock'] ?></div><div class="sc-l">In Stock</div></div>
  <div class="sc am"><div class="sc-ic am">⚠️</div><div class="sc-v mt2"><?= $stats['low'] ?></div><div class="sc-l">Low Stock</div></div>
  <div class="sc re"><div class="sc-ic re">❌</div><div class="sc-v mt2"><?= $stats['oos'] ?></div><div class="sc-l">Out of Stock</div></div>
  <div class="sc bl"><div class="sc-ic bl">💰</div><div class="sc-v mt2"><?= fmtINR((float)($stats['inv_val']??0)) ?></div><div class="sc-l">Inventory Value</div></div>
</div>

<div class="g2 mb4">
  <div class="card"><div class="ch"><div class="ct">Stock by Category</div></div><div class="cb"><div style="height:200px"><canvas id="catChart"></canvas></div></div></div>
  <div class="card"><div class="ch"><div class="ct">Profit per Product</div></div><div class="cb"><div style="height:200px"><canvas id="profChart"></canvas></div></div></div>
</div>

<div class="card">
  <div class="ch">
    <div class="ct">All Products</div>
    <div class="flex gap2">
      <input class="fc" id="pSrch" placeholder="🔍 Search…" style="width:180px" oninput="filterProds()">
      <select class="fc" id="pCatFlt" style="width:140px" onchange="filterProds()">
        <option value="">All Categories</option>
        <?php foreach ($cats as $c): ?><option><?= htmlspecialchars($c['category']) ?></option><?php endforeach; ?>
      </select>
      <select class="fc" id="pStFlt" style="width:130px" onchange="filterProds()">
        <option value="">All Status</option><option>In Stock</option><option>Low Stock</option><option>Out of Stock</option>
      </select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Icon</th><th>Product</th><th>SKU</th><th>Category</th><th>Price</th><th>Cost</th><th>Margin</th><th>Stock</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="prodBody">
        <?php foreach ($products as $p): $margin = $p['price']>0 ? round(($p['price']-$p['cost'])/$p['price']*100,1) : 0; ?>
        <tr data-name="<?= strtolower(htmlspecialchars($p['name'])) ?>" data-cat="<?= htmlspecialchars($p['category']??'') ?>" data-status="<?= $p['status'] ?>">
          <td style="font-size:22px"><?= htmlspecialchars($p['emoji']) ?></td>
          <td><div class="t-bold"><?= htmlspecialchars($p['name']) ?></div><div class="txs tmut"><?= htmlspecialchars($p['supplier']??'') ?></div></td>
          <td class="t-mono tsec"><?= htmlspecialchars($p['sku']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($p['category']??'') ?></span></td>
          <td class="tacc fw6"><?= fmtINR((float)$p['price']) ?></td>
          <td class="tsec"><?= fmtINR((float)$p['cost']) ?></td>
          <td><span class="fw6 <?= $margin>=30?'tgrn':($margin>=15?'tacc':'tred') ?>"><?= $margin ?>%</span></td>
          <td><span class="fw6 <?= $p['stock']==0?'tred':($p['stock']<=5?'tacc':'tgrn') ?>"><?= $p['stock'] ?></span></td>
          <td><span class="b <?= $p['status']==='In Stock'?'gr':($p['status']==='Low Stock'?'am':'re') ?>"><?= $p['status'] ?></span></td>
          <td class="flex gap1">
            <button class="btn btn-bl btn-sm" onclick='editProd(<?= json_encode($p) ?>)'>✏️</button>
            <button class="btn btn-d btn-sm" onclick="delProd(<?= $p['id'] ?>)">🗑️</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Product Modal -->
<div class="mo" id="moProd">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t" id="prodMoTitle">📦 Add New Product</div><button class="mo-cl" onclick="closeM('moProd');resetProd()">✕</button></div>
    <div class="mo-b">
      <div style="text-align:center;margin-bottom:16px">
        <div style="font-size:48px;margin-bottom:8px" id="pEmojiPrev">📦</div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;justify-content:center">
          <?php foreach (['📦','💻','🪑','☕','📄','📷','🖥️','📱','🎧','🖨️','🔧','🗂️','⌨️','🖱️','📊','🧮','🛋️','🏢'] as $em): ?>
          <span style="font-size:20px;cursor:pointer;padding:5px;border-radius:6px;transition:.2s" onmouseover="this.style.background='var(--bgh)'" onmouseout="this.style.background=''" onclick="setEmoji('<?= $em ?>')"><?= $em ?></span>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Name *</label><input class="fc" id="pName" placeholder="Product name"></div>
        <div class="fg"><label class="fl">SKU *</label><input class="fc" id="pSku" placeholder="e.g. ELE-007"></div>
        <div class="fg"><label class="fl">Category</label><select class="fc" id="pCat"><option>Electronics</option><option>Furniture</option><option>Stationery</option><option>Appliances</option><option>Other</option></select></div>
        <div class="fg"><label class="fl">Supplier</label><input class="fc" id="pSupplier" placeholder="Supplier name"></div>
        <div class="fg"><label class="fl">Selling Price (₹)</label><input class="fc" id="pPrice" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Cost Price (₹)</label><input class="fc" id="pCost" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Stock Qty</label><input class="fc" id="pStock" type="number" placeholder="0"></div>
        <div class="fg"><label class="fl">Units Used</label><input class="fc" id="pUsed" type="number" placeholder="0"></div>
      </div>
      <div class="fg"><label class="fl">Description</label><textarea class="fc" id="pDesc" rows="2" placeholder="Product description…"></textarea></div>
    </div>
    <div class="mo-f">
      <input type="hidden" id="pId" value="0">
      <button class="btn btn-s" onclick="closeM('moProd');resetProd()">Cancel</button>
      <button class="btn btn-p" onclick="saveProd()">💾 Save</button>
    </div>
  </div>
</div>

<script>
let selEmoji = '📦';
function setEmoji(e) { selEmoji=e; document.getElementById('pEmojiPrev').textContent=e; }

const _cc=getChartColors();
new Chart(document.getElementById('catChart'),{type:'bar',data:{labels:<?= json_encode(array_column($cats,'category')) ?>,datasets:[{label:'Stock',data:<?= json_encode(array_column($cats,'total_stock')) ?>,backgroundColor:['#f5a623','#3b82f6','#22c55e','#a855f7','#06b6d4'],borderRadius:7,borderSkipped:false}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:_cc.grid},ticks:{color:_cc.text}},y:{grid:{color:_cc.grid},ticks:{color:_cc.text}}}}});

const prods = <?= json_encode($products) ?>;
new Chart(document.getElementById('profChart'),{type:'bar',data:{labels:prods.map(p=>p.name.split(' ')[0]),datasets:[{label:'Margin ₹',data:prods.map(p=>p.price-p.cost),backgroundColor:'rgba(34,197,94,.75)',borderRadius:6,borderSkipped:false}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:_cc.grid},ticks:{color:_cc.text,maxRotation:45}},y:{grid:{color:_cc.grid},ticks:{color:_cc.text,callback:v=>fmtINR(v)}}}}});

function filterProds(){
  const q=document.getElementById('pSrch').value.toLowerCase();
  const cat=document.getElementById('pCatFlt').value;
  const st=document.getElementById('pStFlt').value;
  document.querySelectorAll('#prodBody tr').forEach(r=>{
    r.style.display=(!q||r.dataset.name.includes(q))&&(!cat||r.dataset.cat===cat)&&(!st||r.dataset.status===st)?'':'none';
  });
}

function resetProd(){ document.getElementById('pId').value=0; document.getElementById('pName').value=''; document.getElementById('pSku').value=''; document.getElementById('pPrice').value=''; document.getElementById('pCost').value=''; document.getElementById('pStock').value=''; document.getElementById('pUsed').value=''; document.getElementById('pDesc').value=''; setEmoji('📦'); document.getElementById('prodMoTitle').textContent='📦 Add New Product'; }

function editProd(p) { document.getElementById('pId').value=p.id; document.getElementById('pName').value=p.name; document.getElementById('pSku').value=p.sku; document.getElementById('pPrice').value=p.price; document.getElementById('pCost').value=p.cost; document.getElementById('pStock').value=p.stock; document.getElementById('pUsed').value=p.used_qty; document.getElementById('pDesc').value=p.description||''; setEmoji(p.emoji||'📦'); document.getElementById('prodMoTitle').textContent='✏️ Edit Product'; openM('moProd'); }

async function saveProd(){
  const name=document.getElementById('pName').value.trim();
  const sku=document.getElementById('pSku').value.trim();
  if(!name||!sku){toast('Name and SKU required','w');return;}
  const id=parseInt(document.getElementById('pId').value)||0;
  const action=id>0?'edit':'add';
  const data={action,name,sku,category:document.getElementById('pCat').value,supplier:document.getElementById('pSupplier').value,price:document.getElementById('pPrice').value,cost:document.getElementById('pCost').value,stock:document.getElementById('pStock').value,used_qty:document.getElementById('pUsed').value,emoji:selEmoji,description:document.getElementById('pDesc').value};
  if(id>0)data.id=id;
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
  const d=await r.json();
  if(d.ok){closeM('moProd');resetProd();toast(id>0?'Product updated!':'Product added!');location.reload();}
  else toast(d.msg,'e');
}
async function delProd(id){ if(!confirm('Delete this product?'))return; await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete',id})}); toast('Deleted','w'); location.reload(); }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
