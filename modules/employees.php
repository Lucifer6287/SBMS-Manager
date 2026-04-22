<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('employees')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

$canW  = canWriteWithTemp('employees');
$B     = BASE_PATH;

/* ── POST HANDLER ─────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJson = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
    $b      = $isJson ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;
    $act    = $b['action'] ?? '';
    header('Content-Type: application/json');

    if (!$canW && !in_array($act, ['get_docs'])) {
        jsonOut(['ok' => false, 'msg' => 'Read-only access']);
    }

    if ($act === 'add') {
      $name = trim((string)($b['name'] ?? ''));
      $role = trim((string)($b['role'] ?? ''));
      if ($name === '' || $role === '') {
        jsonOut(['ok' => false, 'msg' => 'Name and role are required']);
      }

      $toSlug = static function(string $v): string {
        $v = strtolower(trim($v));
        $v = preg_replace('/[^a-z0-9]+/', '.', $v) ?? '';
        $v = trim($v, '.');
        return $v !== '' ? $v : 'employee';
      };

      $pickRole = static function(string $inputRole, string $dept): string {
        $r = strtolower($inputRole);
        $d = strtolower($dept);
        if (str_contains($r, 'manager')) return 'Manager';
        if (str_contains($r, 'hr') || $d === 'hr') return 'HR';
        return 'Staff';
      };

      $randomPassword = static function(int $len = 10): string {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789@#$%';
        $max = strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < $len; $i++) {
          $out .= $chars[random_int(0, $max)];
        }
        return $out;
      };

      $inputEmail = trim((string)($b['email'] ?? ''));
      if ($inputEmail !== '' && !filter_var($inputEmail, FILTER_VALIDATE_EMAIL)) {
        jsonOut(['ok' => false, 'msg' => 'Invalid email format']);
      }

      // Generate a unique login email when empty or already used.
      $baseEmail = $inputEmail !== ''
        ? strtolower($inputEmail)
        : $toSlug($name) . '@sbms.in';
      [$localPart, $domainPart] = array_pad(explode('@', $baseEmail, 2), 2, '');
      if ($domainPart === '') $domainPart = 'sbms.in';
      if ($localPart === '') $localPart = $toSlug($name);
      $finalEmail = $localPart . '@' . $domainPart;
      $n = 1;
      while (row("SELECT id FROM users WHERE email=?", [$finalEmail])) {
        $finalEmail = $localPart . $n . '@' . $domainPart;
        $n++;
      }

        $words    = explode(' ', trim($b['name'] ?? ''));
        $initials = strtoupper(substr($words[0],0,1).(isset($words[1])?substr($words[1],0,1):''));
        q("INSERT INTO employees (name,role,dept,email,phone,salary,joined,address,initials,status,
            emergency_contact,emergency_phone,blood_group,dob,gender)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        [$name,$role,$b['dept']??'',$finalEmail,$b['phone']??'',
           (float)($b['salary']??0),$b['joined']??date('Y-m-d'),$b['address']??'',$initials,'Active',
           $b['emergency_contact']??'',$b['emergency_phone']??'',$b['blood_group']??'',$b['dob']??null,$b['gender']??'']);

      $loginPassword = $randomPassword(10);
      q("INSERT INTO users (name, email, password, role, status) VALUES (?,?,?,?, 'Active')", [
        $name,
        $finalEmail,
        password_hash($loginPassword, PASSWORD_DEFAULT),
        $pickRole($role, (string)($b['dept'] ?? '')),
      ]);

      logActivity('Add Employee','employees',$name);
      jsonOut([
        'ok'=>true,
        'id'=>lastId(),
        'credentials'=>[
          'email'=>$finalEmail,
          'password'=>$loginPassword,
        ],
      ]);
    }

    if ($act === 'edit') {
        $words    = explode(' ', trim($b['name'] ?? ''));
        $initials = strtoupper(substr($words[0],0,1).(isset($words[1])?substr($words[1],0,1):''));
        q("UPDATE employees SET name=?,role=?,dept=?,email=?,phone=?,salary=?,joined=?,address=?,
            status=?,emergency_contact=?,emergency_phone=?,blood_group=?,dob=?,gender=?,initials=?
           WHERE id=?",
          [$b['name'],$b['role']??'',$b['dept']??'',$b['email']??'',$b['phone']??'',
           (float)($b['salary']??0),$b['joined']??date('Y-m-d'),$b['address']??'',
           $b['status']??'Active',$b['emergency_contact']??'',$b['emergency_phone']??'',
           $b['blood_group']??'',$b['dob']??null,$b['gender']??'',$initials,$b['id']]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete') {
        q("DELETE FROM employees WHERE id=?",[$b['id']]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'upload_document') {
        $empId = (int)($_POST['emp_id'] ?? 0);
        $type  = $_POST['doc_type'] ?? 'Resume';
        $emp   = row("SELECT id FROM employees WHERE id=?",[$empId]);
        if (!$emp) jsonOut(['ok'=>false,'msg'=>'Employee not found']);

        $file = $_FILES['document'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK)
            jsonOut(['ok'=>false,'msg'=>'Upload error: '.$file['error']]);

        $allowed = ['pdf','doc','docx','jpg','jpeg','png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext,$allowed)) jsonOut(['ok'=>false,'msg'=>'Invalid file type']);
        if ($file['size'] > 5*1024*1024) jsonOut(['ok'=>false,'msg'=>'Max 5MB']);

        $dir = __DIR__.'/../uploads/documents/';
        if (!is_dir($dir)) mkdir($dir,0755,true);
        $fname = 'doc_'.$empId.'_'.time().'.'.$ext;
        move_uploaded_file($file['tmp_name'], $dir.$fname);

        q("INSERT INTO employee_documents (emp_id,type,filename,original_name,file_size,uploaded_by)
           VALUES (?,?,?,?,?,?)",
          [$empId,$type,$fname,$file['name'],$file['size'],currentUser()['id']]);
        jsonOut(['ok'=>true,'filename'=>$fname]);
    }

    if ($act === 'get_docs') {
        $empId = (int)($b['emp_id'] ?? 0);
        $docs  = rows("SELECT d.*,u.name uploader FROM employee_documents d
                       LEFT JOIN users u ON u.id=d.uploaded_by
                       WHERE d.emp_id=? ORDER BY d.created_at DESC",[$empId]);
        jsonOut(['ok'=>true,'data'=>$docs]);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

/* ── DETAIL VIEW ──────────────────────────────────────── */
$viewId = (int)($_GET['id'] ?? 0);
if ($viewId) {
    $emp = row("SELECT e.*, ic.card_no, ic.status card_status FROM employees e
                LEFT JOIN id_cards ic ON ic.emp_id=e.id
                WHERE e.id=?", [$viewId]);
    if (!$emp) { header('Location: '.$B.'/modules/employees.php'); exit; }

    $att = rows("SELECT * FROM attendance WHERE emp_id=?
                 AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY date", [$viewId]);
    $present  = count(array_filter($att, fn($a)=>$a['status']==='present'));
    $absent   = count(array_filter($att, fn($a)=>$a['status']==='absent'));
    $leave    = count(array_filter($att, fn($a)=>$a['status']==='leave'));
    $work     = $present+$absent+$leave;
    $attRate  = $work > 0 ? round($present/$work*100) : 0;

    $payslips = rows("SELECT * FROM payroll WHERE emp_id=? ORDER BY month DESC LIMIT 6", [$viewId]);
    $perf     = rows("SELECT * FROM performance WHERE emp_id=? ORDER BY created_at DESC LIMIT 4", [$viewId]);
    $leaveReqs= rows("SELECT * FROM leave_requests WHERE emp_id=? ORDER BY created_at DESC LIMIT 5", [$viewId]);
    $docs     = rows("SELECT * FROM employee_documents WHERE emp_id=? ORDER BY created_at DESC", [$viewId]);

    $pageTitle    = $emp['name'];
    $pageSubtitle = ($emp['role']??'').' · '.($emp['dept']??'');
    $curPage      = 'employees';
    include __DIR__ . '/../includes/header.php';
    ?>

    <div class="ph">
      <div class="ph-l flex aic gap3">
        <a href="<?= $B ?>/modules/employees.php" class="btn btn-g btn-sm">← Back</a>
        <div>
          <div class="pt"><?= htmlspecialchars($emp['name']) ?></div>
          <div class="pd"><?= htmlspecialchars($emp['role']??'') ?> · <?= htmlspecialchars($emp['dept']??'') ?></div>
        </div>
      </div>
      <div class="ph-r">
        <?php if ($canW): ?>
        <button class="btn btn-s" onclick="openM('moEditEmp')">✏️ Edit</button>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
        <a href="<?= $B ?>/modules/id_cards.php" class="btn btn-pu btn-sm">🪪 ID Cards</a>
        <?php endif; ?>
        <span class="b <?= $emp['status']==='Active'?'gr':($emp['status']==='On Leave'?'am':'re') ?>"><?= $emp['status'] ?></span>
      </div>
    </div>

    <!-- Banner + Profile -->
    <div class="card mb4">
      <div class="ed-banner"></div>
      <div class="ed-profile mb4">
        <div class="ed-ph"><?= htmlspecialchars($emp['initials']??'?') ?></div>
        <div class="ed-inf">
          <h2><?= htmlspecialchars($emp['name']) ?></h2>
          <div class="ed-role"><?= htmlspecialchars($emp['role']??'') ?></div>
          <?php if (!empty($emp['card_no'])): ?>
          <div class="txs tmut mt1">🪪 <?= htmlspecialchars($emp['card_no']) ?> &nbsp;
            <span class="b <?= $emp['card_status']==='Active'?'gr':'re' ?>"><?= $emp['card_status'] ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="cb" style="padding-top:0">
        <div class="g4 mb4">
          <div class="kpi-box"><div class="kpi-v tgrn"><?= $present ?></div><div class="kpi-l">Days Present</div></div>
          <div class="kpi-box"><div class="kpi-v tred"><?= $absent ?></div><div class="kpi-l">Days Absent</div></div>
          <div class="kpi-box"><div class="kpi-v tacc"><?= $leave ?></div><div class="kpi-l">Days Leave</div></div>
          <div class="kpi-box"><div class="kpi-v"><?= $attRate ?>%</div><div class="kpi-l">Attendance Rate</div></div>
        </div>
        <div class="info-grid mb4">
          <div class="info-item"><div class="info-label">Email</div><div class="info-value"><?= htmlspecialchars($emp['email']??'—') ?></div></div>
          <div class="info-item"><div class="info-label">Phone</div><div class="info-value"><?= htmlspecialchars($emp['phone']??'—') ?></div></div>
          <div class="info-item"><div class="info-label">Department</div><div class="info-value"><span class="b bl"><?= htmlspecialchars($emp['dept']??'—') ?></span></div></div>
          <div class="info-item"><div class="info-label">Salary/month</div><div class="info-value tacc fw6"><?= fmtINR((float)($emp['salary']??0)) ?></div></div>
          <div class="info-item"><div class="info-label">Joining Date</div><div class="info-value"><?= $emp['joined']?date('d M Y',strtotime($emp['joined'])):'—' ?></div></div>
          <div class="info-item"><div class="info-label">Date of Birth</div><div class="info-value"><?= $emp['dob']?date('d M Y',strtotime($emp['dob'])):'—' ?></div></div>
          <div class="info-item"><div class="info-label">Gender</div><div class="info-value"><?= htmlspecialchars($emp['gender']??'—') ?></div></div>
          <div class="info-item"><div class="info-label">Blood Group</div><div class="info-value"><?= htmlspecialchars($emp['blood_group']??'—') ?></div></div>
          <div class="info-item"><div class="info-label">Address</div><div class="info-value"><?= htmlspecialchars($emp['address']??'—') ?></div></div>
          <div class="info-item"><div class="info-label">Emergency Contact</div><div class="info-value"><?= htmlspecialchars($emp['emergency_contact']??'—') ?><?= $emp['emergency_phone']?' ('.$emp['emergency_phone'].')':'' ?></div></div>
        </div>
      </div>
    </div>

    <div class="g2 mb4">
      <!-- Attendance Calendar -->
      <div class="card">
        <div class="ch"><div class="ct">Attendance — <?= date('F Y') ?></div></div>
        <div class="cb">
          <div class="cal">
            <?php foreach (['S','M','T','W','T','F','S'] as $d): ?>
            <div class="cal-dl"><?= $d ?></div>
            <?php endforeach; ?>
            <?php
            $startDt  = new DateTime(date('Y-m-01'));
            $startDay = (int)$startDt->format('w');
            for ($i=0;$i<$startDay;$i++) echo '<div class="cd em"></div>';
            $dim = (int)date('t');
            for ($d=1;$d<=$dim;$d++) {
                $ds  = date('Y-m-').str_pad($d,2,'0',STR_PAD_LEFT);
                $rec = current(array_filter($att, fn($a)=>$a['date']===$ds)) ?: null;
                $s   = $rec ? $rec['status'] : null;
                $td  = $d==(int)date('j') ? ' td' : '';
                if ($s==='present')      echo "<div class='cd pr{$td}' title='Present'>P</div>";
                elseif ($s==='absent')   echo "<div class='cd ab{$td}' title='Absent'>A</div>";
                elseif ($s==='leave')    echo "<div class='cd lv{$td}' title='Leave'>L</div>";
                elseif ($s==='weekend')  echo "<div class='cd wk{$td}'>{$d}</div>";
                else                     echo "<div class='cd{$td}' style='opacity:.25'>{$d}</div>";
            }
            ?>
          </div>
          <div class="flex gap3 mt3 fw">
            <span class="txs"><span class="b gr">P</span> Present</span>
            <span class="txs"><span class="b re">A</span> Absent</span>
            <span class="txs"><span class="b am">L</span> Leave</span>
          </div>
        </div>
      </div>

      <!-- Recent Payslips -->
      <div class="card">
        <div class="ch"><div class="ct">Recent Payslips</div><a href="<?= $B ?>/modules/payroll.php" class="btn btn-g btn-sm">View All</a></div>
        <div class="cb" style="padding:0">
          <?php if (empty($payslips)): ?>
          <div class="cb txt-c tmut" style="padding:30px">No payroll records</div>
          <?php else: foreach ($payslips as $ps): ?>
          <div style="padding:13px 18px;border-bottom:1px solid var(--bd)" class="flex jcsb aic">
            <div>
              <div class="fw6 tsm"><?= date('F Y',strtotime($ps['month'].'-01')) ?></div>
              <div class="txs tmut">Basic <?= fmtINR((float)$ps['basic']) ?> · PF <?= fmtINR((float)$ps['pf']) ?></div>
            </div>
            <div class="txt-r">
              <div class="tacc fw6"><?= fmtINR((float)$ps['net_salary']) ?></div>
              <span class="b <?= $ps['status']==='Paid'?'gr':'am' ?>"><?= $ps['status'] ?></span>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

    <!-- Performance + Leave -->
    <div class="g2 mb4">
      <?php if (!empty($perf)): ?>
      <div class="card">
        <div class="ch"><div class="ct">Performance Reviews</div><a href="<?= $B ?>/modules/performance.php" class="btn btn-g btn-sm">All</a></div>
        <div class="tw">
          <table><thead><tr><th>Period</th><th>Rating</th><th>KPI</th><th>Goals</th></tr></thead>
          <tbody><?php foreach ($perf as $pf): ?>
            <tr>
              <td class="t-bold"><?= htmlspecialchars($pf['period']) ?></td>
              <td><?php for($i=1;$i<=5;$i++): ?><span style="color:<?= $i<=$pf['rating']?'var(--acc)':'var(--td)' ?>">★</span><?php endfor; ?></td>
              <td><span class="fw6 <?= $pf['kpi_score']>=80?'tgrn':($pf['kpi_score']>=60?'tacc':'tred') ?>"><?= $pf['kpi_score'] ?>%</span></td>
              <td class="tsec"><?= $pf['goals_met'] ?>/<?= $pf['goals_total'] ?></td>
            </tr>
          <?php endforeach; ?></tbody></table>
        </div>
      </div>
      <?php endif; ?>

      <div class="card">
        <div class="ch"><div class="ct">Leave Requests</div><a href="<?= $B ?>/modules/leaves.php" class="btn btn-g btn-sm">All</a></div>
        <div class="cb" style="padding:0">
          <?php if (empty($leaveReqs)): ?>
          <div class="cb tmut txt-c" style="padding:24px">No leave requests</div>
          <?php else: foreach ($leaveReqs as $lr): ?>
          <div style="padding:12px 18px;border-bottom:1px solid var(--bd)" class="flex jcsb aic">
            <div>
              <div class="fw6 tsm"><?= htmlspecialchars($lr['type']) ?></div>
              <div class="txs tmut"><?= date('d M',strtotime($lr['from_date'])) ?> – <?= date('d M Y',strtotime($lr['to_date'])) ?> · <?= $lr['days'] ?> days</div>
            </div>
            <span class="b <?= $lr['status']==='Approved'?'gr':($lr['status']==='Pending'?'am':'re') ?>"><?= $lr['status'] ?></span>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

    <!-- Documents -->
    <div class="card mb4">
      <div class="ch">
        <div class="ct">📄 Documents & Resumes</div>
        <?php if ($canW): ?>
        <button class="btn btn-p btn-sm" onclick="openM('moDoc')">+ Upload Document</button>
        <?php endif; ?>
      </div>
      <div id="docList" class="cb">
        <?php if (empty($docs)): ?>
        <div class="txt-c tmut" style="padding:20px">No documents uploaded yet</div>
        <?php else: foreach ($docs as $doc): ?>
        <div class="flex aic gap3" style="padding:10px 0;border-bottom:1px solid var(--bd)">
          <div style="font-size:24px"><?= $doc['type']==='Resume'?'📄':($doc['type']==='ID Card'?'🪪':'📋') ?></div>
          <div class="f1">
            <div class="fw6 tsm"><?= htmlspecialchars($doc['original_name']??$doc['filename']) ?></div>
            <div class="txs tmut"><?= $doc['type'] ?> · <?= round(($doc['file_size']??0)/1024,1) ?> KB · <?= date('d M Y',strtotime($doc['created_at'])) ?></div>
          </div>
          <span class="b bl"><?= $doc['type'] ?></span>
          <a href="<?= $B ?>/uploads/documents/<?= htmlspecialchars($doc['filename']) ?>" target="_blank" class="btn btn-g btn-sm">📥 Download</a>
        </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <?php if ($canW): ?>
    <!-- Upload Document Modal -->
    <div class="mo" id="moDoc">
      <div class="mo-box mo-md">
        <div class="mo-h"><div class="mo-t">📄 Upload Document</div><button class="mo-cl" onclick="closeM('moDoc')">✕</button></div>
        <div class="mo-b">
          <div class="fg"><label class="fl">Document Type</label>
            <select class="fc" id="docType"><option>Resume</option><option>Certificate</option><option>Contract</option><option>ID Card</option><option>Other</option></select>
          </div>
          <div class="file-drop" onclick="document.getElementById('docFile').click()" id="docDrop">
            <div class="file-drop-ic">📄</div>
            <div class="file-drop-txt">Click to upload or drag & drop</div>
            <div class="file-drop-sub">PDF, DOC, DOCX, JPG, PNG — Max 5MB</div>
          </div>
          <input type="file" id="docFile" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" onchange="previewDoc(this)">
          <div id="docPreview"></div>
        </div>
        <div class="mo-f"><button class="btn btn-s" onclick="closeM('moDoc')">Cancel</button><button class="btn btn-p" onclick="uploadDoc()">📤 Upload</button></div>
      </div>
    </div>

    <!-- Edit Employee Modal -->
    <div class="mo" id="moEditEmp">
      <div class="mo-box mo-lg">
        <div class="mo-h"><div class="mo-t">✏️ Edit Employee</div><button class="mo-cl" onclick="closeM('moEditEmp')">✕</button></div>
        <div class="mo-b">
          <div class="fgrid">
            <div class="fg"><label class="fl">Name *</label><input class="fc" id="eeName" value="<?= htmlspecialchars($emp['name']) ?>"></div>
            <div class="fg"><label class="fl">Role *</label><input class="fc" id="eeRole" value="<?= htmlspecialchars($emp['role']??'') ?>"></div>
            <div class="fg"><label class="fl">Department</label><select class="fc" id="eeDept"><?php foreach (['Technology','Management','Sales','Design','Finance','HR','Operations'] as $d): ?><option <?= ($emp['dept']??'')===$d?'selected':'' ?>><?= $d ?></option><?php endforeach; ?></select></div>
            <div class="fg"><label class="fl">Status</label><select class="fc" id="eeStatus"><?php foreach (['Active','On Leave','Resigned','Terminated'] as $s): ?><option <?= ($emp['status']??'')===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
            <div class="fg"><label class="fl">Email</label><input class="fc" id="eeEmail" type="email" value="<?= htmlspecialchars($emp['email']??'') ?>"></div>
            <div class="fg"><label class="fl">Phone</label><input class="fc" id="eePhone" value="<?= htmlspecialchars($emp['phone']??'') ?>"></div>
            <div class="fg"><label class="fl">Salary (₹/mo)</label><input class="fc" id="eeSalary" type="number" value="<?= $emp['salary']??0 ?>"></div>
            <div class="fg"><label class="fl">Joining Date</label><input class="fc" id="eeJoined" type="date" value="<?= $emp['joined']??'' ?>"></div>
            <div class="fg"><label class="fl">DOB</label><input class="fc" id="eeDob" type="date" value="<?= $emp['dob']??'' ?>"></div>
            <div class="fg"><label class="fl">Gender</label><select class="fc" id="eeGender"><?php foreach (['Male','Female','Other'] as $g): ?><option <?= ($emp['gender']??'')===$g?'selected':'' ?>><?= $g ?></option><?php endforeach; ?></select></div>
            <div class="fg"><label class="fl">Blood Group</label><input class="fc" id="eeBlood" value="<?= htmlspecialchars($emp['blood_group']??'') ?>"></div>
            <div class="fg"><label class="fl">Emergency Phone</label><input class="fc" id="eeEmerPh" value="<?= htmlspecialchars($emp['emergency_phone']??'') ?>"></div>
          </div>
          <div class="fgrid">
            <div class="fg"><label class="fl">Emergency Contact Name</label><input class="fc" id="eeEmer" value="<?= htmlspecialchars($emp['emergency_contact']??'') ?>"></div>
            <div class="fg"><label class="fl">Address</label><input class="fc" id="eeAddr" value="<?= htmlspecialchars($emp['address']??'') ?>"></div>
          </div>
        </div>
        <div class="mo-f">
          <button class="btn btn-s" onclick="closeM('moEditEmp')">Cancel</button>
          <button class="btn btn-p" onclick="saveEdit(<?= $emp['id'] ?>)">💾 Save Changes</button>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <script>
    <?php if ($canW): ?>
    async function saveEdit(id) {
      const res = await apiPost({action:'edit', id,
        name: document.getElementById('eeName').value,
        role: document.getElementById('eeRole').value,
        dept: document.getElementById('eeDept').value,
        status: document.getElementById('eeStatus').value,
        email: document.getElementById('eeEmail').value,
        phone: document.getElementById('eePhone').value,
        salary: document.getElementById('eeSalary').value,
        joined: document.getElementById('eeJoined').value,
        dob: document.getElementById('eeDob').value,
        gender: document.getElementById('eeGender').value,
        blood_group: document.getElementById('eeBlood').value,
        emergency_contact: document.getElementById('eeEmer').value,
        emergency_phone: document.getElementById('eeEmerPh').value,
        address: document.getElementById('eeAddr').value
      });
      if (res.ok) { toast('Saved! ✅'); closeM('moEditEmp'); setTimeout(()=>location.reload(),700); }
      else toast(res.msg,'e');
    }
    function previewDoc(input) {
      const f = input.files[0]; if (!f) return;
      document.getElementById('docPreview').innerHTML =
        `<div class="file-preview mt2"><span class="file-preview-ic">📄</span><span class="file-preview-nm">${f.name}</span><span class="file-preview-sz">${(f.size/1024/1024).toFixed(2)} MB</span></div>`;
    }
    async function uploadDoc() {
      const fileInput = document.getElementById('docFile');
      if (!fileInput.files[0]) { toast('Select a file','w'); return; }
      const fd = new FormData();
      fd.append('document', fileInput.files[0]);
      fd.append('emp_id', '<?= $viewId ?>');
      fd.append('doc_type', document.getElementById('docType').value);
      fd.append('action', 'upload_document');
      const r = await fetch('', {method:'POST', body:fd});
      const d = await r.json();
      if (d.ok) { closeM('moDoc'); toast('Document uploaded! ✅'); location.reload(); }
      else toast(d.msg,'e');
    }
    <?php endif; ?>
    </script>

    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

/* ── LIST VIEW ────────────────────────────────────────── */
$pageTitle    = 'Employees';
$pageSubtitle = 'Team directory & HR management';
$curPage      = 'employees';
$employees    = rows("SELECT e.*, ic.card_no, ic.status card_status FROM employees e LEFT JOIN id_cards ic ON ic.emp_id=e.id ORDER BY status, dept, name");
$stats        = row("SELECT COUNT(*) total, SUM(status='Active') active, SUM(status='On Leave') onleave, SUM(salary) payroll FROM employees");
$depts        = rows("SELECT dept, COUNT(*) cnt, SUM(salary) total_sal FROM employees GROUP BY dept ORDER BY total_sal DESC");
include __DIR__ . '/../includes/header.php';
?>

<?php if (!$canW): ?>
<div class="role-bar warn">👀 You have <strong>read-only</strong> access. Contact Admin for edit permission.</div>
<?php endif; ?>

<div class="ph">
  <div class="ph-l"><div class="pt">Employees</div><div class="pd"><?= $stats['total'] ?> team members · <?= fmtINR((float)($stats['payroll']??0)) ?>/mo payroll</div></div>
  <div class="ph-r">
    <?php if (isAdmin()): ?>
    <a href="<?= $B ?>/modules/id_cards.php" class="btn btn-pu">🪪 ID Cards</a>
    <?php endif; ?>
    <?php if ($canW): ?>
    <button class="btn btn-s">📤 Export</button>
    <button class="btn btn-p" onclick="openM('moAddEmp')">+ Add Employee</button>
    <?php endif; ?>
  </div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">✅</div></div><div class="sc-v"><?= $stats['active'] ?></div><div class="sc-l">Active</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">🏖️</div></div><div class="sc-v"><?= $stats['onleave'] ?></div><div class="sc-l">On Leave</div></div>
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">🏢</div></div><div class="sc-v"><?= count($depts) ?></div><div class="sc-l">Departments</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">💰</div></div><div class="sc-v"><?= fmtINR((float)($stats['payroll']??0)) ?></div><div class="sc-l">Monthly Payroll</div></div>
</div>

<div class="g2 mb4">
  <div class="card"><div class="ch"><div class="ct">Salary by Department</div></div><div class="cb"><div style="height:200px"><canvas id="salChart"></canvas></div></div></div>
  <div class="card"><div class="ch"><div class="ct">Headcount by Dept</div></div><div class="cb" style="display:flex;justify-content:center"><div style="height:200px;width:200px"><canvas id="deptPie"></canvas></div></div></div>
</div>

<div class="card">
  <div class="ch"><div class="ct">Team Directory</div>
    <div class="flex gap2">
      <input class="fc" id="empQ" placeholder="🔍 Search…" style="width:170px" oninput="filterEmps()">
      <select class="fc" id="empDFlt" style="width:135px" onchange="filterEmps()"><option value="">All Depts</option><?php foreach ($depts as $d): ?><option><?= htmlspecialchars($d['dept']) ?></option><?php endforeach; ?></select>
      <select class="fc" id="empSFlt" style="width:125px" onchange="filterEmps()"><option value="">All Status</option><option>Active</option><option>On Leave</option><option>Resigned</option></select>
    </div>
  </div>
  <div class="tw">
    <table>
      <thead><tr><th>Employee</th><th>Role</th><th>Dept</th><th>Salary</th><th>Phone</th><th>Joined</th><th>ID Card</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="empBody">
        <?php foreach ($employees as $e): ?>
        <tr data-name="<?= strtolower(htmlspecialchars($e['name'])) ?>" data-dept="<?= htmlspecialchars($e['dept']??'') ?>" data-status="<?= $e['status'] ?>">
          <td>
            <div class="flex aic gap2">
              <div class="av av-sm"><?= htmlspecialchars($e['initials']??'?') ?></div>
              <div><div class="t-bold"><?= htmlspecialchars($e['name']) ?></div><div class="txs tmut"><?= htmlspecialchars($e['email']??'') ?></div></div>
            </div>
          </td>
          <td class="tsec"><?= htmlspecialchars($e['role']??'') ?></td>
          <td><span class="b bl"><?= htmlspecialchars($e['dept']??'') ?></span></td>
          <td class="tacc fw6"><?= fmtINR((float)($e['salary']??0)) ?></td>
          <td class="tsec txs"><?= htmlspecialchars($e['phone']??'—') ?></td>
          <td class="tsec txs"><?= $e['joined']?date('d M Y',strtotime($e['joined'])):'—' ?></td>
          <td>
            <?php if (!empty($e['card_no'])): ?>
            <span class="t-mono txs" style="color:var(--acc)"><?= htmlspecialchars($e['card_no']) ?></span>
            <?php else: ?>
            <span class="tmut txs">No card</span>
            <?php endif; ?>
          </td>
          <td><span class="b <?= $e['status']==='Active'?'gr':($e['status']==='On Leave'?'am':'re') ?>"><?= $e['status'] ?></span></td>
          <td class="flex gap1">
            <a class="btn btn-g btn-sm" href="<?= $B ?>/modules/employees.php?id=<?= $e['id'] ?>">👁️ View</a>
            <?php if ($canW): ?>
            <button class="btn btn-d btn-sm" onclick="delEmp(<?= $e['id'] ?>, '<?= htmlspecialchars(addslashes($e['name'])) ?>')">🗑️</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<!-- Add Employee Modal -->
<div class="mo" id="moAddEmp">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t">👤 Add New Employee</div><button class="mo-cl" onclick="closeM('moAddEmp')">✕</button></div>
    <div class="mo-b">
      <div class="fgrid">
        <div class="fg"><label class="fl">Full Name *</label><input class="fc" id="anName" placeholder="Full name"></div>
        <div class="fg"><label class="fl">Role / Job Title *</label><input class="fc" id="anRole" placeholder="e.g. Developer"></div>
        <div class="fg"><label class="fl">Department</label><select class="fc" id="anDept"><option>Technology</option><option>Management</option><option>Sales</option><option>Design</option><option>Finance</option><option>HR</option><option>Operations</option></select></div>
        <div class="fg"><label class="fl">Salary (₹/mo)</label><input class="fc" id="anSal" type="number" placeholder="50000"></div>
        <div class="fg"><label class="fl">Email</label><input class="fc" id="anEmail" type="email"></div>
        <div class="fg"><label class="fl">Phone</label><input class="fc" id="anPhone"></div>
        <div class="fg"><label class="fl">Joining Date</label><input class="fc" id="anJoined" type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="fg"><label class="fl">Date of Birth</label><input class="fc" id="anDob" type="date"></div>
        <div class="fg"><label class="fl">Gender</label><select class="fc" id="anGender"><option>Male</option><option>Female</option><option>Other</option></select></div>
        <div class="fg"><label class="fl">Blood Group</label><input class="fc" id="anBlood" placeholder="e.g. O+"></div>
        <div class="fg"><label class="fl">Emergency Contact</label><input class="fc" id="anEmer"></div>
        <div class="fg"><label class="fl">Emergency Phone</label><input class="fc" id="anEmerPh"></div>
      </div>
      <div class="fg"><label class="fl">Address</label><input class="fc" id="anAddr"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moAddEmp')">Cancel</button><button class="btn btn-p" onclick="addEmp()">💾 Add Employee</button></div>
  </div>
</div>

<div class="mo" id="moEmpCreds">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">🔐 Employee Login Created</div><button class="mo-cl" onclick="closeCredsModal()">✕</button></div>
    <div class="mo-b">
      <div class="alert suc">Employee account generated successfully. Save these credentials now.</div>
      <div class="fg"><label class="fl">Login Email</label><input class="fc" id="newEmpLoginEmail" readonly></div>
      <div class="fg"><label class="fl">Temporary Password</label><input class="fc" id="newEmpLoginPassword" readonly></div>
    </div>
    <div class="mo-f">
      <button class="btn btn-s" onclick="copyEmpCreds()">📋 Copy Credentials</button>
      <button class="btn btn-p" onclick="closeCredsModal()">Done</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const COLORS = ['#f5a623','#3b82f6','#22c55e','#a855f7','#ef4444','#06b6d4','#ec4899'];
(function(){
const cc=getChartColors();
new Chart(document.getElementById('salChart'),{type:'bar',data:{labels:<?= json_encode(array_column($depts,'dept')) ?>,datasets:[{label:'Salary',data:<?= json_encode(array_column($depts,'total_sal')) ?>,backgroundColor:COLORS,borderRadius:8,borderSkipped:false}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:cc.grid},ticks:{color:cc.text}},y:{grid:{color:cc.grid},ticks:{color:cc.text,callback:v=>fmtINR(v)}}}}});
new Chart(document.getElementById('deptPie'),{type:'doughnut',data:{labels:<?= json_encode(array_column($depts,'dept')) ?>,datasets:[{data:<?= json_encode(array_column($depts,'cnt')) ?>,backgroundColor:COLORS,borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11},padding:8}}},cutout:'60%'}});
})();

function filterEmps(){
  const q=document.getElementById('empQ').value.toLowerCase();
  const dept=document.getElementById('empDFlt').value;
  const st=document.getElementById('empSFlt').value;
  document.querySelectorAll('#empBody tr').forEach(r=>{
    r.style.display=(!q||r.dataset.name.includes(q))&&(!dept||r.dataset.dept===dept)&&(!st||r.dataset.status===st)?'':'none';
  });
}
<?php if ($canW): ?>
let shouldReloadAfterCreds = false;

async function addEmp(){
  const name=document.getElementById('anName').value.trim();
  const role=document.getElementById('anRole').value.trim();
  if(!name||!role){toast('Name and role required','w');return;}
  const res=await apiPost({action:'add',name,role,dept:document.getElementById('anDept').value,salary:document.getElementById('anSal').value,email:document.getElementById('anEmail').value,phone:document.getElementById('anPhone').value,joined:document.getElementById('anJoined').value,dob:document.getElementById('anDob').value,gender:document.getElementById('anGender').value,blood_group:document.getElementById('anBlood').value,emergency_contact:document.getElementById('anEmer').value,emergency_phone:document.getElementById('anEmerPh').value,address:document.getElementById('anAddr').value});
  if(res.ok){
    closeM('moAddEmp');
    toast('Employee added! ✅');
    if(res.credentials){
      document.getElementById('newEmpLoginEmail').value = res.credentials.email || '';
      document.getElementById('newEmpLoginPassword').value = res.credentials.password || '';
      shouldReloadAfterCreds = true;
      openM('moEmpCreds');
      return;
    }
    location.reload();
  }
  else toast(res.msg,'e');
}

function closeCredsModal(){
  closeM('moEmpCreds');
  if(shouldReloadAfterCreds){
    shouldReloadAfterCreds = false;
    location.reload();
  }
}

async function copyEmpCreds(){
  const email = document.getElementById('newEmpLoginEmail').value;
  const pass = document.getElementById('newEmpLoginPassword').value;
  const txt = `Email: ${email}\nPassword: ${pass}`;
  try {
    await navigator.clipboard.writeText(txt);
    toast('Credentials copied','s');
  } catch (e) {
    toast('Copy failed. Please copy manually.','w');
  }
}

async function delEmp(id,name){
  if(!confirm(`Delete ${name}? This cannot be undone.`))return;
  const res=await apiPost({action:'delete',id});
  if(res.ok){toast('Employee removed','w');location.reload();}
}
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
