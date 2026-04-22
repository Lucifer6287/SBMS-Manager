<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireAdmin();

function photoUrl(?string $photo): ?string {
  if (!$photo) return null;
  $p = trim((string)$photo);
  if ($p === '') return null;
  if (preg_match('/^https?:\/\//i', $p)) return $p;
  $p = ltrim(str_replace('\\', '/', $p), '/');
  if (str_starts_with($p, 'uploads/')) {
    return BASE_PATH . '/' . $p;
  }
  return BASE_PATH . '/uploads/employees/' . rawurlencode(basename($p));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $b = body();
  $act = $b['action'] ?? ($_POST['action'] ?? '');
    header('Content-Type: application/json');

  if ($act === 'upload_photo') {
    $empId = (int)($_POST['emp_id'] ?? 0);
    if ($empId <= 0) jsonOut(['ok'=>false,'msg'=>'Invalid employee']);
    if (empty($_FILES['photo']) || !is_uploaded_file($_FILES['photo']['tmp_name'])) {
      jsonOut(['ok'=>false,'msg'=>'Select a valid photo']);
    }

    $file = $_FILES['photo'];
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
      jsonOut(['ok'=>false,'msg'=>'Max size is 2MB']);
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if (!$imgInfo) jsonOut(['ok'=>false,'msg'=>'Only image files are allowed']);

    $mimeToExt = [
      'image/jpeg' => 'jpg',
      'image/png'  => 'png',
      'image/webp' => 'webp',
    ];
    $ext = $mimeToExt[$imgInfo['mime']] ?? null;
    if (!$ext) jsonOut(['ok'=>false,'msg'=>'Allowed: JPG, PNG, WEBP']);

    $dir = __DIR__ . '/../uploads/employees';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $filename = 'emp_' . $empId . '_' . time() . '.' . $ext;
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
      jsonOut(['ok'=>false,'msg'=>'Upload failed']);
    }

    q("UPDATE employees SET photo=? WHERE id=?", [$filename, $empId]);
    logActivity('Upload Employee Photo', 'id_cards', 'emp_id=' . $empId);
    jsonOut(['ok'=>true, 'photo' => BASE_PATH . '/uploads/employees/' . rawurlencode($filename)]);
  }

    if ($act === 'generate') {
        $emp = row("SELECT * FROM employees WHERE id=?", [$b['emp_id']]);
        if (!$emp) jsonOut(['ok'=>false,'msg'=>'Employee not found']);
        $existing = row("SELECT * FROM id_cards WHERE emp_id=?", [$b['emp_id']]);
        $prefix = strtoupper(substr($emp['dept']??'EMP',0,3));
        $cardNo = $prefix.'-'.str_pad($b['emp_id'],4,'0',STR_PAD_LEFT).'-'.date('y');
        if ($existing) {
            q("UPDATE id_cards SET card_no=?,status='Active',issued_date=CURDATE(),expiry_date=DATE_ADD(CURDATE(),INTERVAL 2 YEAR),generated_by=? WHERE emp_id=?",
              [$cardNo,currentUser()['id'],$b['emp_id']]);
        } else {
            q("INSERT INTO id_cards (emp_id,card_no,issued_date,expiry_date,status,generated_by) VALUES (?,?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 2 YEAR),'Active',?)",
              [$b['emp_id'],$cardNo,currentUser()['id']]);
        }
        logActivity('Generate ID Card','admin',$emp['name'].' '.$cardNo);
        jsonOut(['ok'=>true,'card_no'=>$cardNo]);
    }
    if ($act === 'revoke') {
        q("UPDATE id_cards SET status='Revoked' WHERE emp_id=?", [$b['emp_id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'gen_all') {
        $emps = rows("SELECT e.* FROM employees e LEFT JOIN id_cards ic ON ic.emp_id=e.id WHERE ic.id IS NULL OR ic.status!='Active'");
        $count = 0;
        foreach ($emps as $e) {
            $prefix = strtoupper(substr($e['dept']??'EMP',0,3));
            $cardNo = $prefix.'-'.str_pad($e['id'],4,'0',STR_PAD_LEFT).'-'.date('y');
            q("INSERT INTO id_cards (emp_id,card_no,issued_date,expiry_date,status,generated_by) VALUES (?,?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 2 YEAR),'Active',?)
               ON DUPLICATE KEY UPDATE card_no=VALUES(card_no),status='Active',issued_date=VALUES(issued_date),expiry_date=VALUES(expiry_date)",
              [$e['id'],$cardNo,currentUser()['id']]);
            $count++;
        }
        jsonOut(['ok'=>true,'count'=>$count,'msg'=>"Generated $count ID cards"]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown']);
}

$pageTitle    = 'Employee ID Cards';
$pageSubtitle = 'Admin only — Generate professional ID cards';
$curPage      = 'id_cards';

$employees = rows("SELECT e.*, ic.card_no, ic.issued_date, ic.expiry_date, ic.status card_status
                   FROM employees e LEFT JOIN id_cards ic ON ic.emp_id=e.id
                   ORDER BY e.dept, e.name");
$totalCards = count(array_filter($employees, fn($e)=>!empty($e['card_no']) && ($e['card_status']??'')==='Active'));
$roleColors = ['Admin'=>'#ef4444','Manager'=>'#f5a623','HR'=>'#a855f7','Staff'=>'#3b82f6','Technology'=>'#06b6d4','Sales'=>'#22c55e','Finance'=>'#f59e0b','Design'=>'#ec4899','Operations'=>'#8b5cf6'];

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">🪪 Employee ID Cards</div><div class="pd"><?= $totalCards ?> of <?= count($employees) ?> cards active</div></div>
  <div class="ph-r">
    <button class="btn btn-s" onclick="window.print()">🖨️ Print All Active</button>
    <button class="btn btn-p" onclick="genAll()">⚙️ Generate All Missing</button>
  </div>
</div>

<div class="role-bar info mb4">🔒 <strong>Admin-only</strong> module. ID cards use employee data. Department prefix auto-generates card numbers (e.g. TEC-0001-26).</div>

<!-- View toggle -->
<div class="flex gap2 mb4">
  <button class="btn btn-p btn-sm" id="btnGrid" onclick="setView('grid')">⊞ Card View</button>
  <button class="btn btn-s btn-sm" id="btnList" onclick="setView('list')">☰ List View</button>
</div>

<!-- CARD GRID VIEW -->
<div id="viewGrid" class="g3 mb4">
  <?php foreach ($employees as $e):
    $hasCard   = !empty($e['card_no']);
    $isActive  = ($e['card_status']??'')==='Active';
    $roleColor = $roleColors[$e['role']??''] ?? $roleColors[$e['dept']??''] ?? '#9ca3b8';
    $expired   = $hasCard && !empty($e['expiry_date']) && strtotime($e['expiry_date']) < time();
  ?>
  <div class="card" id="empCardWrap<?= $e['id'] ?>">
    <div class="cb" style="padding:14px">
      <?php if ($hasCard && $isActive && !$expired): ?>
      <!-- Professional ID Card Preview -->
      <div class="id-card-pro" id="idcard<?= $e['id'] ?>" style="width:100%;margin-bottom:14px">
        <div class="idc-photo-corner" style="position:absolute;top:42px;right:14px;width:64px;height:64px;border-radius:12px;border:2px solid rgba(255,255,255,.35);background:var(--grd);display:flex;align-items:center;justify-content:center;z-index:3;overflow:hidden;font-size:26px;font-weight:700;color:#000;font-family:'Playfair Display',serif;box-shadow:0 8px 18px rgba(0,0,0,.35)"><?php if (!empty($e['photo'])): ?><img class="idc-photo-img" style="width:100%;height:100%;object-fit:cover;border-radius:10px;display:block" src="<?= htmlspecialchars(photoUrl($e['photo']) ?? '') ?>" alt="<?= htmlspecialchars($e['name']) ?>"><?php else: ?><span><?= htmlspecialchars($e['initials']??'?') ?></span><?php endif; ?></div>
        <!-- Role color stripe -->
        <div class="idc-role-strip" style="background:<?= $roleColor ?>;color:<?= in_array($e['role']??'',$_roles=['Admin','Manager']) ? '#000' : '#fff' ?>">
          <?= strtoupper($e['role']??$e['dept']??'STAFF') ?>
        </div>
        <div class="idc-stripe">
          <div class="logo-ic" style="width:28px;height:28px;font-size:14px;margin:0">📊</div>
          <div>
            <div class="idc-org">SBMS</div>
            <div style="font-size:9px;color:rgba(0,0,0,.6);letter-spacing:1px">Business Manager</div>
          </div>
          <div class="idc-dept-badge"><?= htmlspecialchars(strtoupper(substr($e['dept']??'EMP',0,4))) ?></div>
        </div>
        <div class="idc-body">
          <div class="idc-top">
            <div class="idc-info">
              <div class="idc-name"><?= htmlspecialchars($e['name']) ?></div>
              <div class="idc-role"><?= htmlspecialchars($e['role']??'Staff') ?></div>
              <div class="idc-id"><?= htmlspecialchars($e['card_no']) ?></div>
            </div>
          </div>
          <div class="idc-details">
            <div><div class="idc-detail-label">Department</div><div class="idc-detail-val"><?= htmlspecialchars($e['dept']??'—') ?></div></div>
            <div><div class="idc-detail-label">Blood Group</div><div class="idc-detail-val"><?= htmlspecialchars($e['blood_group']??'N/A') ?></div></div>
            <div><div class="idc-detail-label">Joined</div><div class="idc-detail-val"><?= $e['joined']?date('M Y',strtotime($e['joined'])):'—' ?></div></div>
            <div><div class="idc-detail-label">Status</div><div class="idc-detail-val" style="color:var(--grn)"><?= $e['status'] ?></div></div>
          </div>
        </div>
        <div class="idc-footer">
          <div>
            <div class="idc-valid" style="margin-bottom:2px">Valid: <?= $e['issued_date']?date('d/m/y',strtotime($e['issued_date'])):'—' ?> – <?= $e['expiry_date']?date('d/m/y',strtotime($e['expiry_date'])):'—' ?></div>
            <div style="font-size:9px;color:rgba(255,255,255,.4)"><?= htmlspecialchars($e['email']??'') ?></div>
          </div>
          <div class="idc-barcode">
            <?php for($i=0;$i<12;$i++): ?><span></span><?php endfor; ?>
          </div>
        </div>
      </div>
      <div class="flex gap2">
        <button class="btn btn-bl btn-sm f1" onclick="printCard(<?= $e['id'] ?>)">🖨️ Print</button>
        <button class="btn btn-s btn-sm" onclick="openPhotoModal(<?= $e['id'] ?>)">📷</button>
        <button class="btn btn-d btn-sm" onclick="revokeCard(<?= $e['id'] ?>)">🚫 Revoke</button>
        <button class="btn btn-s btn-sm" onclick="regenCard(<?= $e['id'] ?>)">↻</button>
      </div>
      <?php else: ?>
      <!-- No Card / Revoked / Expired -->
      <div style="text-align:center;padding:20px">
        <div class="av av-lg" style="margin:0 auto 12px"><?= htmlspecialchars($e['initials']??'?') ?></div>
        <div class="fw6"><?= htmlspecialchars($e['name']) ?></div>
        <div class="tsec txs mt1"><?= htmlspecialchars($e['role']??'') ?> · <?= htmlspecialchars($e['dept']??'') ?></div>
        <div class="mt2">
          <?php if ($expired): ?><span class="b am">Expired</span><?php
          elseif (($e['card_status']??'')==='Revoked'): ?><span class="b re">Revoked</span><?php
          else: ?><span class="b gy">No Card</span><?php endif; ?>
        </div>
        <button class="btn btn-s w100 mt2" onclick="openPhotoModal(<?= $e['id'] ?>)">📷 Upload Photo</button>
        <button class="btn btn-p w100 mt3" onclick="genCard(<?= $e['id'] ?>)">⚙️ Generate ID Card</button>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- LIST VIEW -->
<div id="viewList" class="hidden">
  <div class="card">
    <div class="ch"><div class="ct">All Employee Cards</div>
      <input class="fc" placeholder="🔍 Search…" style="width:180px" oninput="globalSearchFn(this.value)">
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Employee</th><th>Dept</th><th>Role</th><th>Card No</th><th>Issued</th><th>Expires</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($employees as $e): ?>
          <tr>
            <td>
              <div class="flex aic gap2">
                <?php if (!empty($e['photo'])): ?>
                <img src="<?= htmlspecialchars(photoUrl($e['photo']) ?? '') ?>" alt="<?= htmlspecialchars($e['name']) ?>" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--bd)">
                <?php else: ?>
                <div class="av av-sm"><?= htmlspecialchars($e['initials']??'?') ?></div>
                <?php endif; ?>
                <div><div class="t-bold"><?= htmlspecialchars($e['name']) ?></div><div class="txs tmut"><?= htmlspecialchars($e['email']??'') ?></div></div>
              </div>
            </td>
            <td><span class="b bl"><?= htmlspecialchars($e['dept']??'') ?></span></td>
            <td class="tsec"><?= htmlspecialchars($e['role']??'') ?></td>
            <td class="t-mono tacc"><?= htmlspecialchars($e['card_no']??'—') ?></td>
            <td class="tsec txs"><?= $e['issued_date']?date('d M Y',strtotime($e['issued_date'])):'—' ?></td>
            <td class="tsec txs"><?= $e['expiry_date']?date('d M Y',strtotime($e['expiry_date'])):'—' ?></td>
            <td>
              <?php $cs = $e['card_status']??'None'; ?>
              <span class="b <?= $cs==='Active'?'gr':($cs==='Revoked'?'re':'gy') ?>"><?= $cs==='None'?'Not Generated':$cs ?></span>
            </td>
            <td class="flex gap1">
              <?php if (!empty($e['card_no']) && ($e['card_status']??'')==='Active'): ?>
              <button class="btn btn-bl btn-sm" onclick="printCard(<?= $e['id'] ?>)">🖨️ Print</button>
              <button class="btn btn-s btn-sm" onclick="openPhotoModal(<?= $e['id'] ?>)">📷</button>
              <button class="btn btn-d btn-sm" onclick="revokeCard(<?= $e['id'] ?>)">🚫</button>
              <?php else: ?>
              <button class="btn btn-s btn-sm" onclick="openPhotoModal(<?= $e['id'] ?>)">📷</button>
              <button class="btn btn-p btn-sm" onclick="genCard(<?= $e['id'] ?>)">⚙️ Generate</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="mo" id="moPhoto">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📷 Upload Employee Photo</div><button class="mo-cl" onclick="closeM('moPhoto')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="photoEmpId" value="0">
      <div class="fg"><label class="fl">Employee</label><input class="fc" id="photoEmpName" disabled></div>
      <div class="fg"><label class="fl">Photo (JPG/PNG/WEBP, max 2MB)</label><input class="fc" id="photoFile" type="file" accept="image/png,image/jpeg,image/webp"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moPhoto')">Cancel</button><button class="btn btn-p" onclick="uploadPhoto()">Upload</button></div>
  </div>
</div>

<script>
const EMPS = <?= json_encode($employees) ?>;

function resolvePhoto(photo) {
  if (!photo) return '';
  const s = String(photo);
  if (/^https?:\/\//i.test(s)) return s;
  const clean = s.replace(/\\/g, '/').replace(/^\/+/, '');
  if (clean.startsWith('uploads/')) return BASE + '/' + clean;
  const parts = clean.split('/');
  return BASE + '/uploads/employees/' + encodeURIComponent(parts[parts.length - 1]);
}

function setView(v) {
  document.getElementById('viewGrid').classList.toggle('hidden', v==='list');
  document.getElementById('viewList').classList.toggle('hidden', v==='grid');
  document.getElementById('btnGrid').className = 'btn btn-sm ' + (v==='grid'?'btn-p':'btn-s');
  document.getElementById('btnList').className = 'btn btn-sm ' + (v==='list'?'btn-p':'btn-s');
}

async function genCard(empId) {
  const btn = event.target; btn.textContent='⏳'; btn.disabled=true;
  const res = await apiPost({action:'generate', emp_id:empId});
  if (res.ok) { toast('ID Card: '+res.card_no+' ✅'); location.reload(); }
  else { toast(res.msg,'e'); btn.textContent='⚙️ Generate'; btn.disabled=false; }
}
async function regenCard(empId) {
  if (!confirm('Regenerate ID card for this employee?')) return;
  await genCard(empId);
}
async function revokeCard(empId) {
  if (!confirm('Revoke this ID card? The employee will lose card access.')) return;
  await apiPost({action:'revoke', emp_id:empId});
  toast('Card revoked','w'); location.reload();
}

function printCard(empId) {
  const emp = EMPS.find(e=>e.id==empId);
  if (!emp) return;
  const rColors = {'Admin':'#ef4444','Manager':'#f5a623','HR':'#a855f7','Staff':'#3b82f6'};
  const rc = rColors[emp.role] || '#3b82f6';
  const photo = resolvePhoto(emp.photo);
  const photoHtml = photo ? `<img src="${photo}" class="idc-photo-img" style="width:100%;height:100%;object-fit:cover;border-radius:10px;display:block" alt="${emp.name||''}">` : `<span>${emp.initials||'?'}</span>`;
  const w = window.open('','_blank','width=420,height=650');
  w.document.write(`<!DOCTYPE html><html><head><title>ID Card - ${emp.name}</title>
  <link rel="stylesheet" href="${BASE}/assets/css/style.css">
  <style>body{margin:0;padding:20px;background:#1a1a2e;display:flex;flex-direction:column;align-items:center;gap:16px}
  .no-print{display:flex;gap:8px}
  @media print{.no-print{display:none!important}body{padding:5mm;background:transparent}}
  </style></head><body>
  <div class="no-print">
    <button onclick="window.print()" style="padding:8px 16px;background:#f5a623;border:none;border-radius:8px;cursor:pointer;font-weight:700">🖨️ Print Card</button>
    <button onclick="window.close()" style="padding:8px 16px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:8px;cursor:pointer;color:#fff">✕ Close</button>
  </div>
  <div class="id-card-pro" style="-webkit-print-color-adjust:exact;print-color-adjust:exact">
    <div class="idc-photo-corner" style="position:absolute;top:42px;right:14px;width:64px;height:64px;border-radius:12px;border:2px solid rgba(255,255,255,.35);background:var(--grd);display:flex;align-items:center;justify-content:center;z-index:3;overflow:hidden;font-size:26px;font-weight:700;color:#000;font-family:'Playfair Display',serif;box-shadow:0 8px 18px rgba(0,0,0,.35)">${photoHtml}</div>
    <div style="background:${rc};padding:6px 18px;font-size:11px;font-weight:700;letter-spacing:2px;text-align:center;color:${['Admin','Manager'].includes(emp.role)?'#000':'#fff'}">${(emp.role||'STAFF').toUpperCase()}</div>
    <div class="idc-stripe">
      <div style="font-size:20px">📊</div>
      <div><div class="idc-org">SBMS</div><div style="font-size:9px;color:rgba(0,0,0,.6);letter-spacing:1px">SMART BUSINESS MANAGEMENT</div></div>
      <div class="idc-dept-badge">${(emp.dept||'EMP').toUpperCase().substring(0,4)}</div>
    </div>
    <div class="idc-body">
      <div class="idc-top">
        <div class="idc-info">
          <div class="idc-name">${emp.name}</div>
          <div class="idc-role">${emp.role||'Staff'}</div>
          <div class="idc-id">${emp.card_no||'—'}</div>
        </div>
      </div>
      <div class="idc-details">
        <div><div class="idc-detail-label">Department</div><div class="idc-detail-val">${emp.dept||'—'}</div></div>
        <div><div class="idc-detail-label">Blood Group</div><div class="idc-detail-val">${emp.blood_group||'N/A'}</div></div>
        <div><div class="idc-detail-label">Joined</div><div class="idc-detail-val">${emp.joined||'—'}</div></div>
        <div><div class="idc-detail-label">Phone</div><div class="idc-detail-val">${emp.phone||'—'}</div></div>
      </div>
    </div>
    <div class="idc-footer">
      <div>
        <div class="idc-valid">Valid: ${emp.issued_date||'—'} to ${emp.expiry_date||'—'}</div>
        <div style="font-size:9px;color:rgba(255,255,255,.4);margin-top:2px">${emp.email||''}</div>
      </div>
      <div class="idc-barcode">${Array(12).fill('<span></span>').join('')}</div>
    </div>
  </div>
  </body></html>`);
  w.document.close();
  setTimeout(()=>w.print(), 800);
}

function openPhotoModal(empId) {
  const emp = EMPS.find(e=>e.id==empId);
  if (!emp) return;
  document.getElementById('photoEmpId').value = empId;
  document.getElementById('photoEmpName').value = emp.name || '';
  document.getElementById('photoFile').value = '';
  openM('moPhoto');
}

async function uploadPhoto() {
  const empId = document.getElementById('photoEmpId').value;
  const file = document.getElementById('photoFile').files[0];
  if (!file) { toast('Select a photo first', 'w'); return; }
  const fd = new FormData();
  fd.append('action', 'upload_photo');
  fd.append('emp_id', empId);
  fd.append('photo', file);
  const r = await fetch('', { method: 'POST', body: fd });
  const d = await r.json();
  if (d.ok) { toast('Photo uploaded successfully'); closeM('moPhoto'); location.reload(); }
  else toast(d.msg || 'Upload failed', 'e');
}

async function genAll() {
  if (!confirm('Generate ID cards for all employees without active cards?')) return;
  const res = await apiPost({action:'gen_all'});
  if (res.ok) { toast(res.msg+' ✅'); location.reload(); }
  else toast(res.msg,'e');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
