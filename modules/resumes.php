<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJson = strpos($_SERVER['CONTENT_TYPE']??'','application/json') !== false;
    $b      = $isJson ? (json_decode(file_get_contents('php://input'),true)??[]) : $_POST;
    $act    = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'delete_doc') {
        if (!isAdmin() && !isHR()) jsonOut(['ok'=>false,'msg'=>'No permission']);
        $doc = row("SELECT * FROM employee_documents WHERE id=?",[$b['id']]);
        if ($doc) {
            $f = __DIR__.'/../uploads/documents/'.$doc['filename'];
            if (file_exists($f)) unlink($f);
            q("DELETE FROM employee_documents WHERE id=?",[$b['id']]);
        }
        jsonOut(['ok'=>true]);
    }

    // Handle file upload
    if (isset($_FILES['resume']) || isset($_FILES['document'])) {
        if (!isAdmin() && !isHR()) jsonOut(['ok'=>false,'msg'=>'No permission to upload']);
        $empId   = (int)($_POST['emp_id'] ?? 0);
        $appId   = (int)($_POST['app_id'] ?? 0);
        $type    = $_POST['doc_type'] ?? 'Resume';
        $fileKey = isset($_FILES['resume']) ? 'resume' : 'document';
        $file    = $_FILES[$fileKey];

        if ($file['error'] !== UPLOAD_ERR_OK)
            jsonOut(['ok'=>false,'msg'=>'Upload error']);

        $allowed = ['pdf','doc','docx','jpg','jpeg','png'];
        $ext = strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
        if (!in_array($ext,$allowed)) jsonOut(['ok'=>false,'msg'=>'Only PDF/DOC/DOCX/JPG/PNG allowed']);
        if ($file['size'] > 5*1024*1024) jsonOut(['ok'=>false,'msg'=>'Max 5MB']);

        $dir = __DIR__.'/../uploads/documents/';
        if (!is_dir($dir)) mkdir($dir,0755,true);
        $fname = 'doc_'.($empId?:'app').'_'.time().'.'.$ext;
        if (!move_uploaded_file($file['tmp_name'], $dir.$fname))
            jsonOut(['ok'=>false,'msg'=>'Failed to save file']);

        if ($empId) {
            q("INSERT INTO employee_documents (emp_id,type,filename,original_name,file_size,uploaded_by) VALUES (?,?,?,?,?,?)",
              [$empId,$type,$fname,$file['name'],$file['size'],currentUser()['id']]);
        }
        // Also link to applicant if provided
        if ($appId) {
            q("UPDATE applicants SET notes=CONCAT(IFNULL(notes,''),' [Doc: $fname] ') WHERE id=?",[$appId]);
        }
        jsonOut(['ok'=>true,'filename'=>$fname]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

/* ── CSV EXPORT ── */
if (isset($_GET['export'])) {
    $data = rows("SELECT e.name emp_name, e.dept, d.type, d.original_name, d.file_size, d.created_at
                  FROM employee_documents d JOIN employees e ON e.id=d.emp_id
                  ORDER BY e.dept, e.name, d.created_at DESC");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="resumes_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Employee','Department','Document Type','Filename','Size (KB)','Uploaded']);
    foreach ($data as $r) { $r['file_size'] = round($r['file_size']/1024,1); fputcsv($out,array_values($r)); }
    fclose($out); exit;
}

$pageTitle    = 'Resumes & Documents';
$pageSubtitle = 'Employee documents and applicant resumes';
$curPage      = 'resumes';

$employees = rows("SELECT e.id, e.name, e.dept, e.role, e.initials, e.status,
                   (SELECT COUNT(*) FROM employee_documents d WHERE d.emp_id=e.id) doc_count
                   FROM employees e ORDER BY e.dept, e.name");

$recentDocs = rows("SELECT d.*, e.name emp_name, e.dept, u.name uploader
                    FROM employee_documents d
                    JOIN employees e ON e.id=d.emp_id
                    LEFT JOIN users u ON u.id=d.uploaded_by
                    ORDER BY d.created_at DESC LIMIT 20");

$applicantsWithDocs = rows("SELECT a.*, j.title job_title FROM applicants a LEFT JOIN job_postings j ON j.id=a.job_id WHERE a.notes LIKE '%[Doc:%' OR a.notes LIKE '%[Resume:%' ORDER BY a.applied_at DESC LIMIT 20");

$filterEmp = (int)($_GET['emp'] ?? 0);
$empDocs = [];
if ($filterEmp) {
    $empDocs = rows("SELECT d.*, u.name uploader FROM employee_documents d LEFT JOIN users u ON u.id=d.uploaded_by WHERE d.emp_id=? ORDER BY d.created_at DESC", [$filterEmp]);
    $selEmp  = row("SELECT * FROM employees WHERE id=?", [$filterEmp]);
}

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">📄 Resumes & Documents</div><div class="pd">Employee & applicant documents</div></div>
  <div class="ph-r">
    <a class="btn btn-s" href="?export=1">📥 Export List</a>
    <?php if (isAdmin() || isHR()): ?>
    <button class="btn btn-p" onclick="openM('moUpDoc')">+ Upload Document</button>
    <?php endif; ?>
  </div>
</div>

<div class="tabs" id="resumeTabs">
  <button class="tab active" onclick="rTab('employees',this)">👥 Employee Docs</button>
  <button class="tab" onclick="rTab('recent',this)">🕐 Recent Uploads</button>
  <button class="tab" onclick="rTab('applicants',this)">🎯 Applicant Resumes</button>
</div>

<!-- EMPLOYEE DOCS TAB -->
<div id="rtab-employees">
  <?php if ($filterEmp && $selEmp): ?>
  <!-- Filtered view for one employee -->
  <div class="ph" style="margin-bottom:16px">
    <div class="flex aic gap3">
      <a href="?#" onclick="location.href='<?= BASE_PATH ?>/modules/resumes.php'" class="btn btn-g btn-sm">← All Employees</a>
      <div>
        <div class="fw6"><?= htmlspecialchars($selEmp['name']) ?> — Documents</div>
        <div class="txs tmut"><?= htmlspecialchars($selEmp['role']??'') ?> · <?= htmlspecialchars($selEmp['dept']??'') ?></div>
      </div>
    </div>
  </div>
  <div class="card">
    <div class="ch"><div class="ct">Documents (<?= count($empDocs) ?>)</div>
      <?php if (isAdmin()||isHR()): ?>
      <button class="btn btn-p btn-sm" onclick="document.getElementById('upEmpId').value=<?= $filterEmp ?>;openM('moUpDoc')">+ Upload</button>
      <?php endif; ?>
    </div>
    <?php if (empty($empDocs)): ?>
    <div class="cb txt-c tmut">No documents uploaded for this employee.</div>
    <?php else: ?>
    <div class="cb" style="padding:0">
      <?php foreach ($empDocs as $doc):
        $ext = strtolower(pathinfo($doc['filename'],PATHINFO_EXTENSION));
        $icon = in_array($ext,['jpg','jpeg','png']) ? '🖼️' : ($ext==='pdf' ? '📕' : '📄');
      ?>
      <div class="flex aic gap3" style="padding:12px 18px;border-bottom:1px solid var(--bd)">
        <div style="font-size:28px"><?= $icon ?></div>
        <div class="f1">
          <div class="fw6 tsm"><?= htmlspecialchars($doc['original_name']??$doc['filename']) ?></div>
          <div class="txs tmut mt1"><?= $doc['type'] ?> · <?= round(($doc['file_size']??0)/1024,1) ?> KB · Uploaded by <?= htmlspecialchars($doc['uploader']??'System') ?> on <?= date('d M Y',strtotime($doc['created_at'])) ?></div>
        </div>
        <span class="b bl"><?= $doc['type'] ?></span>
        <a href="<?= BASE_PATH ?>/uploads/documents/<?= htmlspecialchars($doc['filename']) ?>" target="_blank" class="btn btn-g btn-sm">📥 Download</a>
        <?php if (isAdmin()): ?>
        <button class="btn btn-d btn-sm" onclick="deleteDoc(<?= $doc['id'] ?>)">🗑️</button>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <!-- All employees list -->
  <div class="card">
    <div class="ch"><div class="ct">Employee Directory</div>
      <input class="fc" placeholder="🔍 Search…" style="width:170px" oninput="filterEmpList(this.value)">
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Employee</th><th>Department</th><th>Role</th><th>Status</th><th>Documents</th><th>Actions</th></tr></thead>
        <tbody id="empDocBody">
          <?php foreach ($employees as $e): ?>
          <tr data-search="<?= strtolower(htmlspecialchars($e['name'].' '.$e['dept'])) ?>">
            <td>
              <div class="flex aic gap2">
                <div class="av av-sm"><?= htmlspecialchars($e['initials']??'?') ?></div>
                <div class="t-bold"><?= htmlspecialchars($e['name']) ?></div>
              </div>
            </td>
            <td><span class="b bl"><?= htmlspecialchars($e['dept']??'') ?></span></td>
            <td class="tsec"><?= htmlspecialchars($e['role']??'') ?></td>
            <td><span class="b <?= $e['status']==='Active'?'gr':($e['status']==='On Leave'?'am':'re') ?>"><?= $e['status'] ?></span></td>
            <td>
              <span class="b <?= $e['doc_count']>0?'bl':'gy' ?>"><?= $e['doc_count'] ?> doc<?= $e['doc_count']!=1?'s':'' ?></span>
            </td>
            <td class="flex gap1">
              <a class="btn btn-g btn-sm" href="?emp=<?= $e['id'] ?>">📁 View Docs</a>
              <?php if (isAdmin()||isHR()): ?>
              <button class="btn btn-p btn-sm" onclick="document.getElementById('upEmpId').value=<?= $e['id'] ?>;openM('moUpDoc')">+ Upload</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- RECENT UPLOADS TAB -->
<div id="rtab-recent" class="hidden">
  <div class="card">
    <div class="ch"><div class="ct">Recently Uploaded Documents</div><span class="b bl"><?= count($recentDocs) ?> docs</span></div>
    <?php if (empty($recentDocs)): ?>
    <div class="cb txt-c tmut">No documents uploaded yet</div>
    <?php else: ?>
    <div class="cb" style="padding:0">
      <?php foreach ($recentDocs as $doc):
        $ext = strtolower(pathinfo($doc['filename'],PATHINFO_EXTENSION));
        $icon = in_array($ext,['jpg','jpeg','png']) ? '🖼️' : ($ext==='pdf' ? '📕' : '📄');
      ?>
      <div class="flex aic gap3" style="padding:12px 18px;border-bottom:1px solid var(--bd)">
        <div style="font-size:24px"><?= $icon ?></div>
        <div class="f1">
          <div class="fw6 tsm"><?= htmlspecialchars($doc['original_name']??$doc['filename']) ?></div>
          <div class="txs tmut"><?= htmlspecialchars($doc['emp_name']) ?> · <?= htmlspecialchars($doc['dept']) ?> · <?= date('d M Y H:i',strtotime($doc['created_at'])) ?></div>
        </div>
        <span class="b bl"><?= $doc['type'] ?></span>
        <span class="txs tmut"><?= round(($doc['file_size']??0)/1024,1) ?> KB</span>
        <a href="<?= BASE_PATH ?>/uploads/documents/<?= htmlspecialchars($doc['filename']) ?>" target="_blank" class="btn btn-g btn-sm">📥</a>
        <?php if (isAdmin()): ?>
        <button class="btn btn-d btn-sm" onclick="deleteDoc(<?= $doc['id'] ?>)">🗑️</button>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- APPLICANT RESUMES TAB -->
<div id="rtab-applicants" class="hidden">
  <div class="role-bar info mb4">
    📋 Upload resumes for applicants from this section. Applicants with resumes are shown below.
  </div>
  <div class="g2">
    <div class="card">
      <div class="ch"><div class="ct">Upload Applicant Resume</div></div>
      <div class="cb">
        <?php $openJobs = rows("SELECT id,title FROM job_postings WHERE status='Open' ORDER BY title"); ?>
        <div class="fg"><label class="fl">Applicant Name *</label><input class="fc" id="appName" placeholder="Full name"></div>
        <div class="fgrid">
          <div class="fg"><label class="fl">Email</label><input class="fc" id="appEmail" type="email" placeholder="applicant@email.com"></div>
          <div class="fg"><label class="fl">Phone</label><input class="fc" id="appPhone" placeholder="+91 98765 43210"></div>
          <div class="fg"><label class="fl">Applied For</label>
            <select class="fc" id="appJob">
              <option value="0">-- General --</option>
              <?php foreach ($openJobs as $j): ?><option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['title']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label class="fl">Source</label><select class="fc" id="appSrc"><option>LinkedIn</option><option>Naukri</option><option>Indeed</option><option>Referral</option><option>Direct</option></select></div>
        </div>
        <div class="file-drop" onclick="document.getElementById('appResFile').click()" id="appResDrop">
          <div style="font-size:32px;margin-bottom:8px">📄</div>
          <div class="tsm">Click to upload or drag & drop resume</div>
          <div class="txs tmut mt1">PDF, DOC, DOCX — Max 5MB</div>
        </div>
        <input type="file" id="appResFile" accept=".pdf,.doc,.docx" onchange="previewAppFile(this)">
        <div id="appResPreview"></div>
        <button class="btn btn-p w100 mt3" onclick="uploadAppResume()">📤 Upload & Add Applicant</button>
      </div>
    </div>

    <div class="card">
      <div class="ch"><div class="ct">Applicants with Documents</div></div>
      <?php if (empty($applicantsWithDocs)): ?>
      <div class="cb txt-c tmut">No applicant documents yet</div>
      <?php else: ?>
      <div class="cb" style="padding:0">
        <?php foreach ($applicantsWithDocs as $a): ?>
        <div class="flex aic gap3" style="padding:12px 18px;border-bottom:1px solid var(--bd)">
          <div class="av av-sm"><?= strtoupper(substr($a['name'],0,1)) ?></div>
          <div class="f1">
            <div class="fw6 tsm"><?= htmlspecialchars($a['name']) ?></div>
            <div class="txs tmut"><?= htmlspecialchars($a['job_title']??'General') ?></div>
          </div>
          <span class="b <?= ['Applied'=>'am','Screening'=>'cy','Interview'=>'bl','Offer'=>'pu','Hired'=>'gr','Rejected'=>'re'][$a['status']]??'gy' ?>"><?= $a['status'] ?></span>
          <a href="<?= BASE_PATH ?>/modules/recruitment.php" class="btn btn-g btn-sm">View</a>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (isAdmin() || isHR()): ?>
<!-- Upload Document Modal -->
<div class="mo" id="moUpDoc">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📤 Upload Document</div><button class="mo-cl" onclick="closeM('moUpDoc')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Employee</label>
        <select class="fc" id="upEmpId">
          <option value="0">-- Select Employee --</option>
          <?php foreach ($employees as $e): ?>
          <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['name']) ?> (<?= htmlspecialchars($e['dept']??'') ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg"><label class="fl">Document Type</label>
        <select class="fc" id="upDocType"><option>Resume</option><option>Certificate</option><option>Contract</option><option>ID Card</option><option>Other</option></select>
      </div>
      <div class="file-drop" onclick="document.getElementById('upDocFile').click()" id="upDocDrop">
        <div style="font-size:32px;margin-bottom:8px">📄</div>
        <div class="tsm">Click to upload or drag & drop</div>
        <div class="txs tmut mt1">PDF, DOC, DOCX, JPG, PNG — Max 5MB</div>
      </div>
      <input type="file" id="upDocFile" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" onchange="previewUpDoc(this)">
      <div id="upDocPreview"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moUpDoc')">Cancel</button><button class="btn btn-p" onclick="uploadDoc()">📤 Upload</button></div>
  </div>
</div>
<?php endif; ?>

<script>
function rTab(name, btn) {
  document.querySelectorAll('[id^="rtab-"]').forEach(t=>t.classList.add('hidden'));
  document.querySelectorAll('#resumeTabs .tab').forEach(t=>t.classList.remove('active'));
  document.getElementById('rtab-'+name)?.classList.remove('hidden');
  if(btn) btn.classList.add('active');
}

function filterEmpList(q) {
  q = q.toLowerCase();
  document.querySelectorAll('#empDocBody tr').forEach(r=>{
    r.style.display = !q || r.dataset.search.includes(q) ? '' : 'none';
  });
}

function previewUpDoc(input) {
  const f=input.files[0]; if(!f)return;
  document.getElementById('upDocPreview').innerHTML=`<div class="file-preview mt2"><span style="font-size:22px">📄</span><span class="f1 tsm">${f.name}</span><span class="txs tmut">${(f.size/1024/1024).toFixed(2)} MB</span></div>`;
}

function previewAppFile(input) {
  const f=input.files[0]; if(!f)return;
  document.getElementById('appResPreview').innerHTML=`<div class="file-preview mt2"><span style="font-size:22px">📄</span><span class="f1 tsm">${f.name}</span><span class="txs tmut">${(f.size/1024/1024).toFixed(2)} MB</span></div>`;
}

// Drag & drop for upload doc
const dd1 = document.getElementById('upDocDrop');
if(dd1){ dd1.addEventListener('dragover',e=>{e.preventDefault();dd1.classList.add('drag-over');}); dd1.addEventListener('dragleave',()=>dd1.classList.remove('drag-over')); dd1.addEventListener('drop',e=>{e.preventDefault();dd1.classList.remove('drag-over');document.getElementById('upDocFile').files=e.dataTransfer.files;previewUpDoc(document.getElementById('upDocFile'));}); }

const dd2 = document.getElementById('appResDrop');
if(dd2){ dd2.addEventListener('dragover',e=>{e.preventDefault();dd2.classList.add('drag-over');}); dd2.addEventListener('dragleave',()=>dd2.classList.remove('drag-over')); dd2.addEventListener('drop',e=>{e.preventDefault();dd2.classList.remove('drag-over');document.getElementById('appResFile').files=e.dataTransfer.files;previewAppFile(document.getElementById('appResFile'));}); }

async function uploadDoc() {
  const empId = document.getElementById('upEmpId').value;
  const fileInput = document.getElementById('upDocFile');
  if (!empId || empId=='0') { toast('Select an employee','w'); return; }
  if (!fileInput.files[0]) { toast('Select a file','w'); return; }
  const fd = new FormData();
  fd.append('document', fileInput.files[0]);
  fd.append('emp_id', empId);
  fd.append('doc_type', document.getElementById('upDocType').value);
  fd.append('action', 'upload_document');
  const r = await fetch('', {method:'POST', body:fd});
  const d = await r.json();
  if (d.ok) { closeM('moUpDoc'); toast('Document uploaded! ✅'); location.reload(); }
  else toast(d.msg,'e');
}

async function uploadAppResume() {
  const name = document.getElementById('appName').value.trim();
  const fileInput = document.getElementById('appResFile');
  if (!name) { toast('Applicant name required','w'); return; }
  if (!fileInput.files[0]) { toast('Select a resume file','w'); return; }
  // First add applicant
  const ar = await fetch(BASE+'/modules/recruitment.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'add_applicant',name,email:document.getElementById('appEmail').value,phone:document.getElementById('appPhone').value,source:document.getElementById('appSrc').value,job_id:document.getElementById('appJob').value,rating:3,notes:''})});
  const ad = await ar.json();
  if (!ad.ok) { toast('Failed to add applicant: '+ad.msg,'e'); return; }
  // Then upload resume
  const fd = new FormData();
  fd.append('resume', fileInput.files[0]);
  fd.append('app_id', ad.id);
  fd.append('action', 'upload_resume');
  const r = await fetch(BASE+'/modules/recruitment.php', {method:'POST', body:fd});
  const d = await r.json();
  if (d.ok) { toast('Applicant added with resume! ✅'); location.reload(); }
  else toast('Applicant added but resume failed: '+d.msg,'w');
}

async function deleteDoc(id) {
  if (!confirm('Delete this document permanently?')) return;
  const r = await fetch('', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete_doc',id})});
  const d = await r.json();
  if (d.ok) { toast('Deleted','w'); location.reload(); }
  else toast(d.msg,'e');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
