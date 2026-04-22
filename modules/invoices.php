<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$canW = canWriteWithTemp('invoices');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'add') {
        if (!$canW) jsonOut(['ok'=>false,'msg'=>'No permission']);
        $num = 'INV-'.date('Y').'-'.str_pad((row("SELECT COUNT(*)+1 c FROM invoices")['c']??1),3,'0',STR_PAD_LEFT);
        $items = $b['items'] ?? [];
        $sub  = array_sum(array_map(fn($i)=>($i['qty']??1)*($i['price']??0), $items));
        $tax  = $sub * (($b['tax_rate']??18)/100);
        $disc = (float)($b['discount']??0);
        $total = $sub + $tax - $disc;
        q("INSERT INTO invoices (invoice_no,customer,customer_email,customer_address,items,subtotal,tax_rate,tax_amount,discount,total,status,due_date,notes)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
          [$num,$b['customer'],$b['email']??'',$b['address']??'',json_encode($items),$sub,
           $b['tax_rate']??18,$tax,$disc,$total,'Draft',$b['due_date']??date('Y-m-d',strtotime('+30 days')),$b['notes']??'']);
        logActivity('Create Invoice','invoices',$num.' for '.$b['customer']);
        jsonOut(['ok'=>true,'invoice_no'=>$num,'id'=>lastId()]);
    }

    if ($act === 'update_status') {
        // FIX: Admin can change any status including reverting from Paid
        if (!isAdmin() && $b['status'] === 'Draft') jsonOut(['ok'=>false,'msg'=>'Only Admin can revert to Draft']);
        if (!$canW && $b['status'] !== 'Paid') jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("UPDATE invoices SET status=? WHERE id=?", [$b['status'], $b['id']]);
        logActivity('Update Invoice Status','invoices','#'.$b['id'].' → '.$b['status']);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete') {
        if (!isAdmin()) jsonOut(['ok'=>false,'msg'=>'Only Admin can delete invoices']);
        q("DELETE FROM invoices WHERE id=?", [$b['id']]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'send') {
        q("UPDATE invoices SET status='Sent' WHERE id=? AND status='Draft'", [$b['id']]);
        jsonOut(['ok'=>true,'msg'=>'Invoice marked as Sent']);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

/* ── CSV EXPORT ── */
if (isset($_GET['export']) && $canW) {
    $data = rows("SELECT invoice_no, customer, customer_email, subtotal, tax_amount, discount, total, status, due_date, created_at FROM invoices ORDER BY created_at DESC");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="invoices_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Invoice No','Customer','Email','Subtotal','Tax','Discount','Total','Status','Due Date','Created']);
    foreach ($data as $r) fputcsv($out, array_values($r));
    fclose($out);
    exit;
}

$pageTitle = 'Invoices'; $pageSubtitle = 'Generate and manage invoices'; $curPage = 'invoices';
$invoices = rows("SELECT * FROM invoices ORDER BY created_at DESC");
$stats = row("SELECT COALESCE(SUM(total),0) total_v, SUM(status='Paid') paid_c, COALESCE(SUM(CASE WHEN status='Paid' THEN total END),0) paid_v, SUM(status='Sent') sent_c, SUM(status='Overdue') over_c, SUM(status='Draft') draft_c FROM invoices");

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Invoices</div><div class="pd"><?= count($invoices) ?> invoices total</div></div>
  <div class="ph-r">
    <?php if ($canW): ?>
    <a class="btn btn-s" href="?export=1">📥 Export CSV</a>
    <button class="btn btn-p" onclick="openM('moInv')">+ New Invoice</button>
    <?php endif; ?>
  </div>
</div>

<div class="sg" style="grid-template-columns:repeat(5,1fr)">
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">🧮</div></div><div class="sc-v"><?= fmtINR((float)($stats['total_v']??0)) ?></div><div class="sc-l">Total Invoiced</div></div>
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">✅</div></div><div class="sc-v"><?= fmtINR((float)($stats['paid_v']??0)) ?></div><div class="sc-l">Collected</div></div>
  <div class="sc gy"><div class="sc-hd"><div class="sc-ic gy">📝</div></div><div class="sc-v"><?= $stats['draft_c']??0 ?></div><div class="sc-l">Drafts</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">📤</div></div><div class="sc-v"><?= $stats['sent_c']??0 ?></div><div class="sc-l">Sent</div></div>
  <div class="sc re"><div class="sc-hd"><div class="sc-ic re">⚠️</div></div><div class="sc-v"><?= $stats['over_c']??0 ?></div><div class="sc-l">Overdue</div></div>
</div>

<?php if (isAdmin()): ?>
<div class="role-bar info mb4">🔑 <strong>Admin</strong>: You can change any invoice status including reverting paid invoices using the status dropdown.</div>
<?php endif; ?>

<div class="card">
  <div class="ch"><div class="ct">All Invoices</div>
    <div class="flex gap2">
      <input class="fc" placeholder="🔍 Search…" style="width:170px" oninput="globalSearchFn(this.value)">
      <select class="fc" id="invFlt" style="width:140px" onchange="filterInv()">
        <option value="">All Status</option><option>Draft</option><option>Sent</option><option>Paid</option><option>Overdue</option><option>Cancelled</option>
      </select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Invoice #</th><th>Customer</th><th>Subtotal</th><th>Tax</th><th>Discount</th><th>Total</th><th>Due Date</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="invBody">
        <?php foreach ($invoices as $inv): ?>
        <tr data-status="<?= $inv['status'] ?>">
          <td class="t-bold t-mono tacc"><?= htmlspecialchars($inv['invoice_no']) ?></td>
          <td>
            <div class="fw6"><?= htmlspecialchars($inv['customer']) ?></div>
            <div class="txs tmut"><?= htmlspecialchars($inv['customer_email']??'') ?></div>
          </td>
          <td class="tsec"><?= fmtINR((float)$inv['subtotal']) ?></td>
          <td class="tsec"><?= number_format($inv['tax_rate'],0) ?>% = <?= fmtINR((float)$inv['tax_amount']) ?></td>
          <td class="tsec"><?= $inv['discount']>0?fmtINR((float)$inv['discount']):'—' ?></td>
          <td class="tacc fw6 tlg"><?= fmtINR((float)$inv['total']) ?></td>
          <td class="tsec <?= $inv['due_date'] && strtotime($inv['due_date']) < time() && $inv['status']!=='Paid' ? 'tred fw6' : '' ?>">
            <?= $inv['due_date'] ? date('d M Y',strtotime($inv['due_date'])) : '—' ?>
          </td>
          <td>
            <?php if (isAdmin() || $canW): ?>
            <!-- FIX: Admin gets full dropdown, others get limited -->
            <select class="fc" style="width:110px;padding:4px 8px;font-size:11px" onchange="changeInvStatus(<?= $inv['id'] ?>,this.value,this)">
              <?php
              $statuses = isAdmin()
                ? ['Draft','Sent','Paid','Overdue','Cancelled']
                : ($inv['status']==='Draft' ? ['Draft','Sent'] : ($inv['status']==='Sent' ? ['Sent','Paid','Overdue'] : [$inv['status']]));
              foreach ($statuses as $s):
              ?>
              <option value="<?= $s ?>" <?= $inv['status']===$s?'selected':'' ?>><?= $s ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <span class="b <?= ['Draft'=>'gy','Sent'=>'bl','Paid'=>'gr','Overdue'=>'re','Cancelled'=>'re'][$inv['status']]??'gy' ?>"><?= $inv['status'] ?></span>
            <?php endif; ?>
          </td>
          <td class="flex gap1">
            <button class="btn btn-g btn-sm" onclick="viewInvoice(<?= $inv['id'] ?>)">👁️</button>
            <?php if (isAdmin()): ?>
            <button class="btn btn-d btn-sm" onclick="delInv(<?= $inv['id'] ?>)">🗑️</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<!-- New Invoice Modal -->
<div class="mo mo-xl" id="moInv">
  <div class="mo-box" style="max-width:760px">
    <div class="mo-h"><div class="mo-t">🧮 New Invoice</div><button class="mo-cl" onclick="closeM('moInv')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg"><label class="fl">Customer Name *</label><input class="fc" id="iCust" placeholder="Company or client name"></div>
        <div class="fg"><label class="fl">Customer Email</label><input class="fc" id="iEmail" type="email"></div>
        <div class="fg"><label class="fl">Due Date</label><input class="fc" id="iDue" type="date" value="<?= date('Y-m-d',strtotime('+30 days')) ?>"></div>
        <div class="fg"><label class="fl">GST Rate (%)</label><input class="fc" id="iTax" type="number" value="18" min="0" max="30" oninput="calcInvTotal()"></div>
      </div>
      <div class="fg"><label class="fl">Billing Address</label><textarea class="fc" id="iAddr" rows="2"></textarea></div>
      <div class="fg">
        <div class="flex jcsb aic mb2"><label class="fl" style="margin:0">Line Items *</label><button type="button" class="btn btn-s btn-sm" onclick="addLineItem()">+ Add Row</button></div>
        <div id="lineItems" style="display:flex;flex-direction:column;gap:8px">
          <div class="line-item flex gap2">
            <input class="fc f1" placeholder="Item description" name="desc">
            <input class="fc" style="width:70px" placeholder="Qty" name="qty" type="number" value="1" min="1" oninput="calcInvTotal()">
            <input class="fc" style="width:110px" placeholder="Unit Price ₹" name="price" type="number" oninput="calcInvTotal()">
            <button type="button" class="btn btn-d btn-sm" onclick="this.closest('.line-item').remove();calcInvTotal()">✕</button>
          </div>
        </div>
      </div>
      <div class="fg"><label class="fl">Discount (₹)</label><input class="fc" id="iDisc" type="number" value="0" oninput="calcInvTotal()" style="width:150px"></div>
      <div style="background:var(--bg2);border:1px solid var(--bd);border-radius:9px;padding:14px">
        <div class="flex jcsb mb2"><span class="tsec">Subtotal</span><span id="totSub" class="fw6">₹0</span></div>
        <div class="flex jcsb mb2"><span class="tsec">GST (<span id="taxPct">18</span>%)</span><span id="totTax" class="fw6">₹0</span></div>
        <div class="flex jcsb mb2"><span class="tsec">Discount</span><span id="totDisc" class="fw6 tred">-₹0</span></div>
        <div class="div"></div>
        <div class="flex jcsb"><span class="fw6">Total</span><span id="totFinal" class="fw7 tacc tlg">₹0</span></div>
      </div>
      <div class="fg mt3"><label class="fl">Notes</label><textarea class="fc" id="iNotes" rows="2" placeholder="Payment terms, bank details…"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moInv')">Cancel</button><button class="btn btn-p" onclick="createInvoice()">💾 Create Invoice</button></div>
  </div>
</div>
<?php endif; ?>

<!-- View Invoice Modal -->
<div class="mo mo-lg" id="moViewInv">
  <div class="mo-box" style="max-width:700px">
    <div class="mo-h"><div class="mo-t">🧮 Invoice</div><button class="mo-cl" onclick="closeM('moViewInv')">✕</button></div>
    <div id="invViewBody" class="mo-b"></div>
  </div>
</div>

<script>
const INVOICES = <?= json_encode($invoices) ?>;

function filterInv(){
  const st=document.getElementById('invFlt').value;
  document.querySelectorAll('#invBody tr').forEach(r=>{ r.style.display=!st||r.dataset.status===st?'':'none'; });
}

function addLineItem(){
  const wrap=document.getElementById('lineItems');
  const div=document.createElement('div'); div.className='line-item flex gap2';
  div.innerHTML=`<input class="fc f1" placeholder="Item description" name="desc"><input class="fc" style="width:70px" placeholder="Qty" name="qty" type="number" value="1" min="1" oninput="calcInvTotal()"><input class="fc" style="width:110px" placeholder="Unit Price ₹" name="price" type="number" oninput="calcInvTotal()"><button type="button" class="btn btn-d btn-sm" onclick="this.closest('.line-item').remove();calcInvTotal()">✕</button>`;
  wrap.appendChild(div);
}
function calcInvTotal(){
  const items=document.querySelectorAll('.line-item');
  let sub=0; items.forEach(it=>{const q=parseFloat(it.querySelector('[name=qty]')?.value)||0;const p=parseFloat(it.querySelector('[name=price]')?.value)||0;sub+=q*p;});
  const taxRate=parseFloat(document.getElementById('iTax').value)||18;
  const disc=parseFloat(document.getElementById('iDisc').value)||0;
  const tax=sub*(taxRate/100); const total=sub+tax-disc;
  document.getElementById('totSub').textContent='₹'+sub.toLocaleString('en-IN');
  document.getElementById('taxPct').textContent=taxRate;
  document.getElementById('totTax').textContent='₹'+tax.toLocaleString('en-IN');
  document.getElementById('totDisc').textContent='-₹'+disc.toLocaleString('en-IN');
  document.getElementById('totFinal').textContent='₹'+total.toLocaleString('en-IN');
}
document.getElementById('iTax')?.addEventListener('input',calcInvTotal);

async function createInvoice(){
  const cust=document.getElementById('iCust').value.trim();
  if(!cust){toast('Customer name required','w');return;}
  const items=[];
  document.querySelectorAll('.line-item').forEach(it=>{
    const desc=it.querySelector('[name=desc]').value.trim();
    const qty=parseFloat(it.querySelector('[name=qty]').value)||1;
    const price=parseFloat(it.querySelector('[name=price]').value)||0;
    if(desc) items.push({desc,qty,price});
  });
  if(!items.length){toast('Add at least one item','w');return;}
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'add',customer:cust,email:document.getElementById('iEmail').value,address:document.getElementById('iAddr').value,due_date:document.getElementById('iDue').value,tax_rate:document.getElementById('iTax').value,discount:document.getElementById('iDisc').value,notes:document.getElementById('iNotes').value,items})});
  const d=await r.json();
  if(d.ok){closeM('moInv');toast('Invoice '+d.invoice_no+' created!');location.reload();}
  else toast(d.msg,'e');
}

async function changeInvStatus(id, status, sel) {
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'update_status',id,status})});
  const d=await r.json();
  if(d.ok){toast('Status updated to '+status);}
  else{toast(d.msg,'e'); location.reload();}
}

function viewInvoice(id){
  const inv = INVOICES.find(i=>i.id==id);
  if(!inv)return;
  let itemsHtml='';
  try {
    const items = JSON.parse(inv.items||'[]');
    items.forEach(it=>{ itemsHtml+=`<tr><td>${it.desc||'—'}</td><td class="txt-c">${it.qty}</td><td>₹${it.price?.toLocaleString('en-IN')}</td><td class="fw6">₹${((it.qty||1)*(it.price||0)).toLocaleString('en-IN')}</td></tr>`; });
  }catch(e){ itemsHtml='<tr><td colspan="4" class="txt-c tmut">No items</td></tr>'; }
  document.getElementById('invViewBody').innerHTML=`
    <div class="flex jcsb aic mb3">
      <div><div class="fw7 tlg tacc">${inv.invoice_no}</div><div class="tsec tsm">Created ${new Date(inv.created_at).toLocaleDateString('en-IN')}</div></div>
      <span class="b ${{'Draft':'gy','Sent':'bl','Paid':'gr','Overdue':'re','Cancelled':'re'}[inv.status]||'gy'}">${inv.status}</span>
    </div>
    <div class="info-grid mb3">
      <div><div class="info-label">Customer</div><div class="info-value">${inv.customer}</div></div>
      <div><div class="info-label">Email</div><div class="info-value">${inv.customer_email||'—'}</div></div>
      <div><div class="info-label">Due Date</div><div class="info-value">${inv.due_date||'—'}</div></div>
      <div><div class="info-label">GST Rate</div><div class="info-value">${inv.tax_rate}%</div></div>
    </div>
    <div class="tw mb3"><table><thead><tr><th>Description</th><th>Qty</th><th>Unit Price</th><th>Total</th></tr></thead><tbody>${itemsHtml}</tbody></table></div>
    <div style="background:var(--bg2);border-radius:9px;padding:14px">
      <div class="flex jcsb mb1"><span class="tsec">Subtotal</span><span>${fmtINR(inv.subtotal)}</span></div>
      <div class="flex jcsb mb1"><span class="tsec">GST ${inv.tax_rate}%</span><span>${fmtINR(inv.tax_amount)}</span></div>
      ${inv.discount>0?`<div class="flex jcsb mb1"><span class="tsec">Discount</span><span class="tred">-${fmtINR(inv.discount)}</span></div>`:''}
      <div class="flex jcsb" style="border-top:1px solid var(--bd);padding-top:10px;margin-top:6px"><span class="fw7">Total</span><span class="fw7 tacc tlg">${fmtINR(inv.total)}</span></div>
    </div>
    ${inv.notes?`<div class="mt3 tsec tsm">${inv.notes}</div>`:''}
  `;
  openM('moViewInv');
}

async function delInv(id){
  if(!confirm('Delete this invoice permanently?'))return;
  const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete',id})});
  const d=await r.json();
  if(d.ok){toast('Deleted','w');location.reload();}
  else toast(d.msg,'e');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
