<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('recruitment')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

$canW = canWriteWithTemp('recruitment');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJson = strpos($_SERVER['CONTENT_TYPE']??'','application/json') !== false;
    $b = $isJson ? (json_decode(file_get_contents('php://input'),true)??[]) : $_POST;
    $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if (!$canW && !in_array($act,['get_applicant'])) {
        jsonOut(['ok'=>false,'msg'=>'Read-only access. Contact Admin for edit permission.']);
    }

    if ($act === 'add_job') {
        q("INSERT INTO job_postings (title,dept,type,location,salary_min,salary_max,description,requirements,status,posted_date,deadline)
           VALUES (?,?,?,?,?,?,?,?,?,CURDATE(),?)",
          [$b['title'],$b['dept']??'',$b['type']??'Full-time',$b['location']??'',
           (float)($b['salary_min']??0),(float)($b['salary_max']??0),
           $b['description']??'',$b['requirements']??'',$b['deadline']??null]);
        logActivity('Add Job','recruitment',$b['title']);
        jsonOut(['ok'=>true,'id'=>lastId()]);
    }
    if ($act === 'edit_job') {
        q("UPDATE job_postings SET title=?,dept=?,type=?,location=?,salary_min=?,salary_max=?,description=?,requirements=?,deadline=? WHERE id=?",
          [$b['title'],$b['dept']??'',$b['type']??'Full-time',$b['location']??'',
           (float)($b['salary_min']??0),(float)($b['salary_max']??0),
           $b['description']??'',$b['requirements']??'',$b['deadline']??null,$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'toggle_job_status') {
        // FIX: can reopen or close
        $j = row("SELECT status FROM job_postings WHERE id=?",[$b['id']]);
        $newStatus = ($j['status']==='Open') ? 'Closed' : 'Open';
        q("UPDATE job_postings SET status=? WHERE id=?",[$newStatus,$b['id']]);
        jsonOut(['ok'=>true,'status'=>$newStatus]);
    }
    if ($act === 'delete_job') {
        q("DELETE FROM job_postings WHERE id=?",[$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'add_applicant') {
        q("INSERT INTO applicants (job_id,name,email,phone,status,source,rating,notes) VALUES (?,?,?,?,'Applied',?,?,?)",
          [(int)($b['job_id']??0),$b['name'],$b['email']??'',$b['phone']??'',
           $b['source']??'Direct',(int)($b['rating']??3),$b['notes']??'']);
        $id = lastId();
        logActivity('Add Applicant','recruitment',$b['name']);
        jsonOut(['ok'=>true,'id'=>$id]);
    }
    // Handle resume upload (multipart)
    if ($act === 'upload_resume' || isset($_FILES['resume'])) {
        $appId = (int)($b['app_id'] ?? $_POST['app_id'] ?? 0);
        $app = row("SELECT * FROM applicants WHERE id=?",[$appId]);
        if (!$app) jsonOut(['ok'=>false,'msg'=>'Applicant not found']);

        $file = $_FILES['resume'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            jsonOut(['ok'=>false,'msg'=>'No file uploaded or upload error']);
        }
        $allowed = ['pdf','doc','docx'];
        $ext = strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
        if (!in_array($ext,$allowed)) jsonOut(['ok'=>false,'msg'=>'Only PDF, DOC, DOCX allowed']);
        if ($file['size'] > 5*1024*1024) jsonOut(['ok'=>false,'msg'=>'Max 5MB']);

        $uploadDir = __DIR__ . '/../uploads/resumes/';
        if (!is_dir($uploadDir)) mkdir($uploadDir,0755,true);
        $fname = 'resume_'.$appId.'_'.time().'.'.$ext;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir.$fname)) {
            jsonOut(['ok'=>false,'msg'=>'Failed to save file']);
        }
        // Save to employee_documents if employee exists for this applicant
        $emp = row("SELECT id FROM employees WHERE email=?",[$app['email']??'']);
        if ($emp) {
            q("INSERT INTO employee_documents (emp_id,type,filename,original_name,file_size,uploaded_by) VALUES (?,?,?,?,?,?)",
              [$emp['id'],'Resume',$fname,$file['name'],$file['size'],currentUser()['id']]);
        }
        q("UPDATE applicants SET notes=CONCAT(IFNULL(notes,''),' [Resume: ".$fname."'] ') WHERE id=?",[$appId]);
        jsonOut(['ok'=>true,'filename'=>$fname]);
    }
    if ($act === 'update_stage') {
        // FIX: properly advance through ALL stages including Hired
        $validStages = ['Applied','Screening','Interview','Offer','Hired','Rejected'];
        $newStage = $b['stage'] ?? '';
        if (!in_array($newStage,$validStages)) jsonOut(['ok'=>false,'msg'=>'Invalid stage']);
        q("UPDATE applicants SET status=?,notes=? WHERE id=?",
          [$newStage, $b['notes']??'', $b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'hire_applicant') {
        // FIX: complete hire flow
        $app = row("SELECT a.*, j.dept, j.salary_min FROM applicants a LEFT JOIN job_postings j ON j.id=a.job_id WHERE a.id=?", [$b['id']]);
        if (!$app) jsonOut(['ok'=>false,'msg'=>'Not found']);
        // Check if employee already exists
        $existing = row("SELECT id FROM employees WHERE email=?",[$app['email']??'']);
        if ($existing) {
            q("UPDATE applicants SET status='Hired' WHERE id=?",[$b['id']]);
            jsonOut(['ok'=>true,'msg'=>'Employee already exists — status updated to Hired']);
        }
        $words = explode(' ', trim($app['name']));
        $initials = strtoupper(substr($words[0],0,1).(isset($words[1])?substr($words[1],0,1):''));
        q("INSERT INTO employees (name,email,phone,dept,role,initials,salary,joined,status,gender)
           VALUES (?,?,?,?,?,?,?,CURDATE(),'Active','Other')",
          [$app['name'],$app['email']??'',$app['phone']??'',
           $app['dept']??'General', 'Staff', $initials,
           (float)($app['salary_min']??30000)]);
        $empId = lastId();
        q("UPDATE applicants SET status='Hired' WHERE id=?",[$b['id']]);
        // Close this job position if filled
        if (!empty($app['job_id'])) {
            $remaining = row("SELECT COUNT(*) c FROM applicants WHERE job_id=? AND status NOT IN ('Hired','Rejected')",[$app['job_id']]);
        }
        logActivity('Hire Applicant','recruitment',$app['name'].' -> Employee #'.$empId);
        jsonOut(['ok'=>true,'emp_id'=>$empId,'msg'=>$app['name'].' hired and added as employee!']);
    }
    if ($act === 'get_applicant') {
        $a = row("SELECT a.*, j.title job_title FROM applicants a LEFT JOIN job_postings j ON j.id=a.job_id WHERE a.id=?",[$b['id']]);
        jsonOut(['ok'=>true,'data'=>$a]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

$pageTitle    = 'Recruitment';
$pageSubtitle = 'Applicant tracking & hiring pipeline';
$curPage      = 'recruitment';

$jobs = rows("SELECT j.*, (SELECT COUNT(*) FROM applicants WHERE job_id=j.id) app_count FROM job_postings j ORDER BY j.created_at DESC");
$applicants = rows("SELECT a.*, j.title job_title FROM applicants a LEFT JOIN job_postings j ON j.id=a.job_id ORDER BY a.applied_at DESC");
$appStats = row("SELECT COUNT(*) total, SUM(status='Applied') applied, SUM(status='Screening') screening, SUM(status='Interview') interview, SUM(status='Offer') offer, SUM(status='Hired') hired, SUM(status='Rejected') rejected FROM applicants");
$openJobs = count(array_filter($jobs, fn($j)=>$j['status']==='Open'));
$depts = rows("SELECT DISTINCT dept FROM employees WHERE dept IS NOT NULL ORDER BY dept");

include __DIR__ . '/../includes/header.php';

if (!$canW): ?>
<div class="role-bar warn">⚠️ You have <strong>read-only</strong> access to Recruitment.
  <a href="<?= BASE_PATH ?>/modules/admin.php#permissions" class="btn btn-s btn-sm" style="margin-left:auto">Request Edit Access</a>
</div>
<?php endif; ?>

<div class="ph">
  <div class="ph-l"><div class="pt">Recruitment</div><div class="pd">Applicant tracking & hiring pipeline</div></div>
  <div class="ph-r">
    <?php if ($canW): ?>
    <button class="btn btn-s" onclick="openM('moJob')">📋 Post Job</button>
    <button class="btn btn-p" onclick="openM('moApp')">+ Add Applicant</button>
    <?php endif; ?>
  </div>
</div>

<!-- Stats -->
<div class="sg" style="grid-template-columns:repeat(7,1fr)">
  <?php
  $stageMap = [['Open Jobs',$openJobs,'cy'],['Applied',$appStats['applied'],'am'],
    ['Screening',$appStats['screening'],'bl'],['Interview',$appStats['interview'],'pu'],
    ['Offer',$appStats['offer'],'gr'],['Hired',$appStats['hired'],'gr'],['Rejected',$appStats['rejected'],'re']];
  foreach ($stageMap as [$label,$val,$c]): ?>
  <div class="sc <?= $c ?>" style="padding:14px">
    <div class="sc-v" style="font-size:22px"><?= (int)$val ?></div>
    <div class="sc-l"><?= $label ?></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- KANBAN Pipeline -->
<div class="card mb4">
  <div class="ch"><div class="ct">Applicant Pipeline</div><div class="cs">Click a card to view details</div></div>
  <div class="cb" style="overflow-x:auto;-webkit-overflow-scrolling:touch">
    <div class="kb-wrap" style="min-width:max-content">
      <?php
      $stages = [
        'Applied'   => ['am','var(--acc)'],
        'Screening' => ['cy','var(--cya)'],
        'Interview' => ['bl','var(--blu)'],
        'Offer'     => ['pu','var(--pur)'],
        'Hired'     => ['gr','var(--grn)'],
        'Rejected'  => ['re','var(--red)'],
      ];
      foreach ($stages as $stage => [$bClass,$color]):
        $stageApps = array_filter($applicants, fn($a)=>$a['status']===$stage);
      ?>
      <div class="kb-col">
        <div class="kb-hd" style="color:<?= $color ?>">
          <span><?= strtoupper($stage) ?></span>
          <span class="b <?= $bClass ?>"><?= count($stageApps) ?></span>
        </div>
        <div class="kb-body">
          <?php foreach ($stageApps as $app): ?>
          <div class="kb-card" onclick="openApplicantModal(<?= $app['id'] ?>)">
            <div class="kb-card-t"><?= htmlspecialchars($app['name']) ?></div>
            <div class="kb-card-s"><?= htmlspecialchars($app['job_title']??'General') ?></div>
            <div class="kb-card-meta">
              <div class="stars" style="font-size:12px">
                <?php for($i=1;$i<=5;$i++): ?>
                <span style="color:<?= $i<=$app['rating']?'var(--acc)':'var(--td)' ?>">★</span>
                <?php endfor; ?>
              </div>
              <span class="txs tmut"><?= date('d M',strtotime($app['applied_at'])) ?></span>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if (empty($stageApps)): ?>
          <div style="text-align:center;padding:16px;font-size:11px;color:var(--tm)">Empty</div>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Job Postings -->
<div class="card mb4">
  <div class="ch"><div class="ct">Job Postings</div>
    <div class="flex gap2 aic">
      <span class="b gr"><?= $openJobs ?> Open</span>
      <span class="b re"><?= count(array_filter($jobs,fn($j)=>$j['status']==='Closed')) ?> Closed</span>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Title</th><th>Dept</th><th>Type</th><th>Location</th><th>Salary Range</th><th>Applicants</th><th>Deadline</th><th>Status</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
      <tbody>
        <?php foreach ($jobs as $j): ?>
        <tr>
          <td class="t-bold"><?= htmlspecialchars($j['title']) ?></td>
          <td><span class="b bl"><?= htmlspecialchars($j['dept']??'—') ?></span></td>
          <td><span class="b gy"><?= $j['type'] ?></span></td>
          <td class="tsec"><?= htmlspecialchars($j['location']??'—') ?></td>
          <td class="tacc">₹<?= number_format(($j['salary_min']??0)/1000,0) ?>K – ₹<?= number_format(($j['salary_max']??0)/1000,0) ?>K</td>
          <td class="txt-c"><span class="b <?= ($j['app_count']??0)>0?'bl':'gy' ?>"><?= $j['app_count']??0 ?></span></td>
          <td class="tsec txs"><?= $j['deadline'] ? date('d M Y',strtotime($j['deadline'])) : '—' ?></td>
          <td><span class="b <?= $j['status']==='Open'?'gr':'re' ?>"><?= $j['status'] ?></span></td>
          <?php if ($canW): ?>
          <td class="flex gap1">
            <button class="btn btn-g btn-sm" onclick='editJob(<?= json_encode($j) ?>)'>✏️</button>
            <!-- FIX: Toggle open/close properly -->
            <button class="btn btn-sm <?= $j['status']==='Open'?'btn-d':'btn-ok' ?>"
              onclick="toggleJob(<?= $j['id'] ?>,this)" title="<?= $j['status']==='Open'?'Close':'Reopen' ?>">
              <?= $j['status']==='Open'?'🔒 Close':'🔓 Reopen' ?>
            </button>
            <button class="btn btn-d btn-sm" onclick="delJob(<?= $j['id'] ?>)">🗑️</button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- All Applicants Table -->
<div class="card">
  <div class="ch"><div class="ct">All Applicants</div>
    <div class="flex gap2">
      <input class="fc" placeholder="🔍 Search…" style="width:160px" oninput="globalSearchFn(this.value)">
      <select class="fc" id="appStFlt" style="width:130px" onchange="filterApps()">
        <option value="">All Status</option>
        <option>Applied</option><option>Screening</option><option>Interview</option>
        <option>Offer</option><option>Hired</option><option>Rejected</option>
      </select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Name</th><th>Position</th><th>Email</th><th>Source</th><th>Rating</th><th>Applied</th><th>Status</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
      <tbody id="appBody">
        <?php foreach ($applicants as $a): ?>
        <tr data-status="<?= $a['status'] ?>">
          <td class="t-bold cursor-p" onclick="openApplicantModal(<?= $a['id'] ?>)"><?= htmlspecialchars($a['name']) ?></td>
          <td class="tsec tsm"><?= htmlspecialchars($a['job_title']??'General') ?></td>
          <td class="tsec txs"><?= htmlspecialchars($a['email']??'') ?></td>
          <td><span class="b gy"><?= htmlspecialchars($a['source']??'') ?></span></td>
          <td><div class="stars" style="font-size:13px"><?php for($i=1;$i<=5;$i++): ?><span style="color:<?= $i<=$a['rating']?'var(--acc)':'var(--td)' ?>">★</span><?php endfor; ?></div></td>
          <td class="tsec txs"><?= date('d M Y',strtotime($a['applied_at'])) ?></td>
          <td>
            <span class="b <?= ['Applied'=>'am','Screening'=>'cy','Interview'=>'bl','Offer'=>'pu','Hired'=>'gr','Rejected'=>'re'][$a['status']]??'gy' ?>">
              <?= $a['status'] ?>
            </span>
          </td>
          <?php if ($canW): ?>
          <td class="flex gap1">
            <button class="btn btn-bl btn-sm" onclick="openApplicantModal(<?= $a['id'] ?>)">👁️ View</button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<!-- Post Job Modal -->
<div class="mo" id="moJob">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t" id="jobMoTxt">📋 Post New Job</div><button class="mo-cl" onclick="closeM('moJob')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg" style="grid-column:1/-1"><label class="fl">Job Title *</label><input class="fc" id="jTitle" placeholder="e.g. Senior Developer"></div>
        <div class="fg"><label class="fl">Department</label><select class="fc" id="jDept"><option>Technology</option><option>Management</option><option>Sales</option><option>Design</option><option>Finance</option><option>HR</option><option>Operations</option></select></div>
        <div class="fg"><label class="fl">Type</label><select class="fc" id="jType"><option>Full-time</option><option>Part-time</option><option>Contract</option><option>Internship</option></select></div>
        <div class="fg"><label class="fl">Location</label><input class="fc" id="jLoc" placeholder="City or Remote"></div>
        <div class="fg"><label class="fl">Deadline</label><input class="fc" id="jDead" type="date"></div>
        <div class="fg"><label class="fl">Min Salary (₹/mo)</label><input class="fc" id="jSmin" type="number" placeholder="30000"></div>
        <div class="fg"><label class="fl">Max Salary (₹/mo)</label><input class="fc" id="jSmax" type="number" placeholder="80000"></div>
      </div>
      <div class="fg"><label class="fl">Description</label><textarea class="fc" id="jDesc" rows="3"></textarea></div>
      <div class="fg"><label class="fl">Requirements</label><textarea class="fc" id="jReq" rows="3"></textarea></div>
    </div>
    <div class="mo-f">
      <input type="hidden" id="jId" value="0">
      <button class="btn btn-s" onclick="closeM('moJob')">Cancel</button>
      <button class="btn btn-p" onclick="saveJob()">Post Job</button>
    </div>
  </div>
</div>

<!-- Add Applicant Modal -->
<div class="mo" id="moApp">
  <div class="mo-box">
    <div class="mo-h"><div class="mo-t">👤 Add Applicant</div><button class="mo-cl" onclick="closeM('moApp')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg"><label class="fl">Full Name *</label><input class="fc" id="aName" placeholder="Applicant name"></div>
        <div class="fg"><label class="fl">Email</label><input class="fc" id="aEmail" type="email"></div>
        <div class="fg"><label class="fl">Phone</label><input class="fc" id="aPhone"></div>
        <div class="fg"><label class="fl">Source</label><select class="fc" id="aSrc"><option>LinkedIn</option><option>Naukri</option><option>Indeed</option><option>Referral</option><option>Direct</option><option>Other</option></select></div>
        <div class="fg"><label class="fl">Apply For</label>
          <select class="fc" id="aJob">
            <option value="0">-- General --</option>
            <?php foreach (array_filter($jobs,fn($j)=>$j['status']==='Open') as $j): ?>
            <option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="fg"><label class="fl">Rating</label>
          <select class="fc" id="aRating"><option value="3">⭐⭐⭐ (3)</option><option value="4">⭐⭐⭐⭐ (4)</option><option value="5">⭐⭐⭐⭐⭐ (5)</option><option value="2">⭐⭐ (2)</option><option value="1">⭐ (1)</option></select>
        </div>
      </div>
      <div class="fg"><label class="fl">Notes</label><textarea class="fc" id="aNotes" rows="2"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moApp')">Cancel</button><button class="btn btn-p" onclick="addApplicant()">💾 Save</button></div>
  </div>
</div>
<?php endif; ?>

<!-- Applicant Detail Modal (works for all users - read, for admins - edit) -->
<div class="mo mo-lg" id="moAppDetail">
  <div class="mo-box">
    <div class="mo-h"><div class="mo-t" id="adTitle">👤 Applicant</div><button class="mo-cl" onclick="closeM('moAppDetail')">✕</button></div>
    <div class="mo-b" id="adBody">Loading…</div>
    <div class="mo-f" id="adFoot"></div>
  </div>
</div>

<!-- Resume Upload Modal -->
<?php if ($canW): ?>
<div class="mo" id="moResume">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📄 Upload Resume</div><button class="mo-cl" onclick="closeM('moResume')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="resumeAppId">
      <div class="file-drop" onclick="document.getElementById('resumeFile').click()" id="fileDrop">
        <div class="file-drop-ic">📄</div>
        <div class="file-drop-txt">Click to upload or drag & drop</div>
        <div class="file-drop-sub">PDF, DOC, DOCX — Max 5MB</div>
      </div>
      <input type="file" id="resumeFile" accept=".pdf,.doc,.docx" onchange="previewFile(this)">
      <div id="filePreview" class="hidden"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moResume')">Cancel</button><button class="btn btn-p" onclick="uploadResume()">📤 Upload</button></div>
  </div>
</div>
<?php endif; ?>

<script>
const STAGES = ['Applied','Screening','Interview','Offer','Hired','Rejected'];
const STAGES_FLOW = {'Applied':'Screening','Screening':'Interview','Interview':'Offer','Offer':'Hired'};

function filterApps(){
  const st=document.getElementById('appStFlt').value;
  document.querySelectorAll('#appBody tr').forEach(r=>{ r.style.display=!st||r.dataset.status===st?'':'none'; });
}

async function openApplicantModal(id) {
  document.getElementById('adTitle').textContent = '⏳ Loading…';
  document.getElementById('adBody').textContent = 'Loading…';
  document.getElementById('adFoot').innerHTML = '';
  openM('moAppDetail');
  const res = await apiPost({action:'get_applicant',id});
  if (!res.ok) { document.getElementById('adBody').innerHTML='<div class="alert err">Failed to load</div>'; return; }
  const a = res.data;
  const stColor = {Applied:'am',Screening:'cy',Interview:'bl',Offer:'pu',Hired:'gr',Rejected:'re'}[a.status]||'gy';
  document.getElementById('adTitle').textContent = '👤 ' + a.name;
  document.getElementById('adBody').innerHTML = `
    <div class="flex aic gap3 mb4">
      <div class="av av-lg" style="font-size:22px">${a.name.charAt(0).toUpperCase()}</div>
      <div>
        <div class="fw7 tlg">${a.name}</div>
        <div class="tsec tsm">${a.job_title||'General Application'}</div>
        <div class="mt1"><span class="b ${stColor}">${a.status}</span> <span class="b gy">${a.source||''}</span></div>
      </div>
    </div>
    <div class="info-grid mb3">
      <div><div class="info-label">Email</div><div class="info-value">${a.email||'—'}</div></div>
      <div><div class="info-label">Phone</div><div class="info-value">${a.phone||'—'}</div></div>
      <div><div class="info-label">Rating</div><div class="info-value">${'★'.repeat(a.rating||0)}${'☆'.repeat(5-(a.rating||0))}</div></div>
      <div><div class="info-label">Applied</div><div class="info-value">${new Date(a.applied_at).toLocaleDateString('en-IN')}</div></div>
    </div>
    ${a.notes?`<div class="fg"><div class="info-label mb1">Notes / Resume</div><div class="fc" style="min-height:60px;pointer-events:none;opacity:.8">${a.notes}</div></div>`:''}
    ${IS_ADMIN||IS_HR ? `
    <div class="fg">
      <label class="fl">Move to Stage</label>
      <select class="fc" id="adStage" onchange="moveStage(${a.id},this.value)">
        ${STAGES.map(s=>`<option value="${s}" ${s===a.status?'selected':''}>${s}</option>`).join('')}
      </select>
    </div>` : ''}
  `;
  // Footer buttons
  let foot = '';
  if (IS_ADMIN || IS_HR) {
    if (a.status !== 'Hired' && a.status !== 'Rejected') {
      const next = STAGES_FLOW[a.status];
      if (next) foot += `<button class="btn btn-bl" onclick="advanceApplicant(${a.id},'${a.status}')">→ Move to ${next}</button>`;
    }
    if (a.status === 'Offer') {
      foot += `<button class="btn btn-ok" onclick="hireApplicant(${a.id})">✅ Hire → Employee</button>`;
    }
    foot += `<button class="btn btn-s" onclick="openResumeUpload(${a.id})">📄 Resume</button>`;
    if (a.status !== 'Rejected') {
      foot += `<button class="btn btn-d" onclick="rejectApplicant(${a.id})">❌ Reject</button>`;
    }
  }
  document.getElementById('adFoot').innerHTML = foot;
}

async function moveStage(id, stage) {
  const res = await apiPost({action:'update_stage', id, stage, notes:''});
  if (res.ok) { toast('Moved to '+stage+'!'); location.reload(); }
  else toast(res.msg,'e');
}

async function advanceApplicant(id, current) {
  const next = STAGES_FLOW[current];
  if (!next) { toast('Already at final stage','w'); return; }
  if (!confirm(`Move to: ${next}?`)) return;
  const res = await apiPost({action:'update_stage', id, stage:next, notes:''});
  if (res.ok) { toast('Moved to '+next+'!'); closeM('moAppDetail'); location.reload(); }
  else toast(res.msg,'e');
}

async function hireApplicant(id) {
  if (!confirm('Hire this applicant and create employee record?')) return;
  const res = await apiPost({action:'hire_applicant', id});
  if (res.ok) { toast(res.msg||'Hired! ✅'); closeM('moAppDetail'); setTimeout(()=>location.reload(),1200); }
  else toast(res.msg,'e');
}

async function rejectApplicant(id) {
  if (!confirm('Reject this applicant?')) return;
  const res = await apiPost({action:'update_stage', id, stage:'Rejected', notes:'Rejected by recruiter'});
  if (res.ok) { toast('Applicant rejected','w'); closeM('moAppDetail'); location.reload(); }
}

// Job CRUD
function editJob(j) {
  document.getElementById('jId').value = j.id;
  document.getElementById('jTitle').value = j.title;
  document.getElementById('jDept').value  = j.dept||'Technology';
  document.getElementById('jType').value  = j.type||'Full-time';
  document.getElementById('jLoc').value   = j.location||'';
  document.getElementById('jDead').value  = j.deadline||'';
  document.getElementById('jSmin').value  = j.salary_min||'';
  document.getElementById('jSmax').value  = j.salary_max||'';
  document.getElementById('jDesc').value  = j.description||'';
  document.getElementById('jReq').value   = j.requirements||'';
  document.getElementById('jobMoTxt').textContent = '✏️ Edit Job';
  openM('moJob');
}

async function saveJob() {
  const title = document.getElementById('jTitle').value.trim();
  if (!title) { toast('Title required','w'); return; }
  const id = parseInt(document.getElementById('jId').value)||0;
  const res = await apiPost({action: id?'edit_job':'add_job', id, title,
    dept:document.getElementById('jDept').value, type:document.getElementById('jType').value,
    location:document.getElementById('jLoc').value, deadline:document.getElementById('jDead').value,
    salary_min:document.getElementById('jSmin').value, salary_max:document.getElementById('jSmax').value,
    description:document.getElementById('jDesc').value, requirements:document.getElementById('jReq').value
  });
  if (res.ok) { closeM('moJob'); toast(id?'Job updated!':'Job posted!'); location.reload(); }
  else toast(res.msg,'e');
}

async function toggleJob(id, btn) {
  const res = await apiPost({action:'toggle_job_status', id});
  if (res.ok) {
    toast(res.status==='Open' ? 'Job reopened! 🔓' : 'Job closed 🔒');
    location.reload();
  }
}

async function delJob(id) {
  if (!confirm('Delete this job posting?')) return;
  await apiPost({action:'delete_job', id});
  toast('Deleted','w'); location.reload();
}

async function addApplicant() {
  const name = document.getElementById('aName').value.trim();
  if (!name) { toast('Name required','w'); return; }
  const res = await apiPost({action:'add_applicant', name,
    email:document.getElementById('aEmail').value,
    phone:document.getElementById('aPhone').value,
    source:document.getElementById('aSrc').value,
    job_id:document.getElementById('aJob').value,
    rating:document.getElementById('aRating').value,
    notes:document.getElementById('aNotes').value
  });
  if (res.ok) { closeM('moApp'); toast('Applicant added!'); location.reload(); }
  else toast(res.msg,'e');
}

// Resume upload
function openResumeUpload(appId) {
  document.getElementById('resumeAppId').value = appId;
  document.getElementById('filePreview').classList.add('hidden');
  document.getElementById('filePreview').innerHTML = '';
  openM('moResume');
}
function previewFile(input) {
  const file = input.files[0];
  if (!file) return;
  const pv = document.getElementById('filePreview');
  pv.classList.remove('hidden');
  pv.innerHTML = `<div class="file-preview"><span class="file-preview-ic">📄</span><span class="file-preview-nm">${file.name}</span><span class="file-preview-sz">${(file.size/1024/1024).toFixed(2)} MB</span></div>`;
}
// Drag & drop
const fd = document.getElementById('fileDrop');
if (fd) {
  fd.addEventListener('dragover', e => { e.preventDefault(); fd.classList.add('drag-over'); });
  fd.addEventListener('dragleave', () => fd.classList.remove('drag-over'));
  fd.addEventListener('drop', e => {
    e.preventDefault(); fd.classList.remove('drag-over');
    const file = e.dataTransfer.files[0];
    if (file) { document.getElementById('resumeFile').files = e.dataTransfer.files; previewFile(document.getElementById('resumeFile')); }
  });
}
async function uploadResume() {
  const fileInput = document.getElementById('resumeFile');
  const appId = document.getElementById('resumeAppId').value;
  if (!fileInput.files[0]) { toast('Select a file first','w'); return; }
  const fd = new FormData();
  fd.append('resume', fileInput.files[0]);
  fd.append('app_id', appId);
  fd.append('action', 'upload_resume');
  const r = await fetch('', { method:'POST', body: fd });
  const d = await r.json();
  if (d.ok) { closeM('moResume'); toast('Resume uploaded! ✅'); }
  else toast(d.msg,'e');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
