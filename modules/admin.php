<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$canAdmin = isAdmin();
$B = BASE_PATH;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if ($act === 'create_user') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $name  = trim($b['name']??'');
        $email = trim($b['email']??'');
        $pass  = $b['password']??'';
        $role  = $b['role']??'Staff';
        if (!$name||!$email||!$pass) jsonOut(['ok'=>false,'msg'=>'All fields required']);
        if (!in_array($role,['Admin','Manager','HR','Staff'])) jsonOut(['ok'=>false,'msg'=>'Invalid role']);
        $exists = row("SELECT id FROM users WHERE email=?",[$email]);
        if ($exists) jsonOut(['ok'=>false,'msg'=>'Email already registered']);
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        q("INSERT INTO users (name,email,password,role,status) VALUES (?,?,?,?,'Active')",
          [$name,$email,$hash,$role]);
        logActivity('Create User','admin',$name.' ('.$role.')');
        jsonOut(['ok'=>true,'id'=>lastId(),'msg'=>$role.' account created for '.$name]);
    }

    if ($act === 'update_user_role') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $uid = (int)($b['id']??0);
        if ($uid===1 && (currentUser()['id']??0)!==1) jsonOut(['ok'=>false,'msg'=>'Cannot modify primary admin']);
        q("UPDATE users SET role=? WHERE id=?",[$b['role'],$uid]);
        logActivity('Change Role','admin','User #'.$uid.' → '.$b['role']);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'reset_password') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $newPass = $b['password']??'';
        if (strlen($newPass)<6) jsonOut(['ok'=>false,'msg'=>'Password must be 6+ characters']);
        q("UPDATE users SET password=? WHERE id=?",
          [password_hash($newPass,PASSWORD_DEFAULT),$b['id']]);
        logActivity('Reset Password','admin','User #'.$b['id']);
        jsonOut(['ok'=>true,'msg'=>'Password reset successfully']);
    }

    if ($act === 'toggle_user') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $uid = (int)($b['id']??0);
        if ($uid===(currentUser()['id']??0)) jsonOut(['ok'=>false,'msg'=>'Cannot disable your own account']);
        q("UPDATE users SET status=IF(status='Active','Inactive','Active') WHERE id!=1 AND id=?",[$uid]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete_user') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $uid=(int)($b['id']??0);
        if ($uid===(currentUser()['id']??0)) jsonOut(['ok'=>false,'msg'=>'Cannot delete your own account']);
        if ($uid===1) jsonOut(['ok'=>false,'msg'=>'Cannot delete primary admin']);
        q("DELETE FROM users WHERE id=?",[$uid]);
        jsonOut(['ok'=>true]);
    }

    if ($act === 'approve_permission') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        $hours=(int)($b['hours']??4);
        q("UPDATE permission_requests SET status='Approved',approved_by=?,expires_at=DATE_ADD(NOW(),INTERVAL ? HOUR) WHERE id=?",
          [currentUser()['id'],$hours,$b['id']]);
        jsonOut(['ok'=>true,'msg'=>"Access granted for $hours hours"]);
    }

    if ($act === 'reject_permission') {
        if (!$canAdmin) jsonOut(['ok'=>false,'msg'=>'Admin only']);
        q("UPDATE permission_requests SET status='Rejected',approved_by=? WHERE id=?",
          [currentUser()['id'],$b['id']]);
        jsonOut(['ok'=>true]);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

/* ── EXPORTS ── */
if (isset($_GET['export']) && $canAdmin) {
    $type = $_GET['export'];
    header('Content-Type: text/csv');
    if ($type==='users') {
        $data=rows("SELECT name,email,role,status,created_at FROM users ORDER BY role,name");
        header('Content-Disposition: attachment; filename="users_'.date('Y-m-d').'.csv"');
        $out=fopen('php://output','w'); fputcsv($out,['Name','Email','Role','Status','Created']);
        foreach($data as $r) fputcsv($out,array_values($r)); fclose($out);
    } elseif ($type==='activity') {
        $data=rows("SELECT al.created_at,u.name,al.action,al.module,al.details,al.ip FROM activity_log al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.created_at DESC LIMIT 500");
        header('Content-Disposition: attachment; filename="activity_'.date('Y-m-d').'.csv"');
        $out=fopen('php://output','w'); fputcsv($out,['Time','User','Action','Module','Details','IP']);
        foreach($data as $r) fputcsv($out,array_values($r)); fclose($out);
    }
    exit;
}

$pageTitle    = 'Admin Panel';
$pageSubtitle = 'System management, users & access control';
$curPage      = 'admin';

$users        = rows("SELECT id,name,email,role,status,created_at FROM users ORDER BY FIELD(role,'Admin','Manager','HR','Staff'),name");
$permRequests = rows("SELECT pr.*,u.name req_name,u.email req_email,u2.name approver FROM permission_requests pr JOIN users u ON u.id=pr.user_id LEFT JOIN users u2 ON u2.id=pr.approved_by ORDER BY pr.created_at DESC LIMIT 50");
$pendingPerms = count(array_filter($permRequests,fn($r)=>$r['status']==='Pending'));
$actLog       = rows("SELECT al.*,u.name uname FROM activity_log al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.created_at DESC LIMIT 50");
$dbStats      = row("SELECT (SELECT COUNT(*) FROM employees) emps,(SELECT COUNT(*) FROM products) prods,(SELECT COUNT(*) FROM orders) ords,(SELECT COUNT(*) FROM expenses) exps,(SELECT COUNT(*) FROM attendance) att,(SELECT COUNT(*) FROM leave_requests) leaves,(SELECT COUNT(*) FROM payroll) payrolls,(SELECT COUNT(*) FROM announcements) anns,(SELECT COUNT(*) FROM applicants) apps,(SELECT COUNT(*) FROM invoices) invs,(SELECT COUNT(*) FROM events) evts,(SELECT COUNT(*) FROM sales) sales_cnt,(SELECT COUNT(*) FROM id_cards WHERE status='Active') id_cards,(SELECT COUNT(*) FROM employee_documents) docs");

$roleCountMap = [];
foreach ($users as $u) $roleCountMap[$u['role']] = ($roleCountMap[$u['role']]??0)+1;

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Admin Panel</div><div class="pd">Full system control & access management</div></div>
  <div class="ph-r">
    <a href="<?= $B ?>/modules/id_cards.php" class="btn btn-pu">🪪 ID Cards</a>
    <?php if ($canAdmin): ?>
    <button class="btn btn-p" onclick="openM('moCreateUser')">👤 Create User</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($pendingPerms > 0): ?>
<div class="role-bar warn mb4">
  🔔 <strong><?= $pendingPerms ?> permission request<?= $pendingPerms>1?'s':'' ?></strong> awaiting your approval.
  <button class="btn btn-p btn-sm" style="margin-left:auto" onclick="switchAdminTab('permissions',null)">Review Now →</button>
</div>
<?php endif; ?>

<!-- Main Tabs -->
<div class="tabs" id="adminTabs">
  <button class="tab active" onclick="switchAdminTab('overview',this)">📊 Overview</button>
  <button class="tab" onclick="switchAdminTab('users',this)" id="tabUsers">👥 Users & Roles</button>
  <button class="tab" onclick="switchAdminTab('permissions',this)" id="tabPerms">
    🔑 Permissions <?= $pendingPerms>0?"<span class='nav-badge red'>$pendingPerms</span>":'' ?>
  </button>
  <button class="tab" onclick="switchAdminTab('activity',this)">📋 Activity Log</button>
  <button class="tab" onclick="switchAdminTab('settings',this)">⚙️ Settings</button>
</div>

<!-- ═══ OVERVIEW TAB ═══ -->
<div id="adminTab-overview">
  <div class="sg">
    <?php foreach ([
      ['Employees',$dbStats['emps'],'👥','pu','employees'],
      ['Products',$dbStats['prods'],'📦','am','products'],
      ['Orders',$dbStats['ords'],'🧾','bl','orders'],
      ['Expenses',$dbStats['exps'],'💸','re','expenses'],
      ['Applicants',$dbStats['apps'],'🎯','cy','recruitment'],
      ['Payroll',$dbStats['payrolls'],'💰','gr','payroll'],
      ['Invoices',$dbStats['invs'],'🧮','bl','invoices'],
      ['Events',$dbStats['evts'],'📆','pu','events'],
      ['Sales',$dbStats['sales_cnt'],'📈','gr','sales'],
      ['Announcements',$dbStats['anns'],'📢','am','announcements'],
      ['Leave Requests',$dbStats['leaves'],'🏖️','am','leaves'],
      ['ID Cards Active',$dbStats['id_cards'],'🪪','bl','id_cards'],
    ] as [$label,$val,$ic,$c,$pg]): ?>
    <div class="sc <?= $c ?>" style="cursor:pointer" onclick="location.href='<?= $B ?>/modules/<?= $pg ?>.php'">
      <div class="sc-ic <?= $c ?>"><?= $ic ?></div>
      <div class="sc-v mt2"><?= (int)$val ?></div>
      <div class="sc-l"><?= $label ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Role Distribution -->
  <div class="g2">
    <div class="card">
      <div class="ch"><div class="ct">User Distribution by Role</div></div>
      <div class="cb">
        <?php
        $roleInfo = [
          'Admin'   => ['re','Full system access — all read/write'],
          'Manager' => ['am','Operations access — orders, products, expenses'],
          'HR'      => ['pu','HRMS access — employees, recruitment, payroll (read)'],
          'Staff'   => ['bl','Read-only — dashboard, announcements, leave apply'],
        ];
        foreach ($roleInfo as $role=>[$color,$desc]):
          $cnt = $roleCountMap[$role]??0;
          $total = count($users);
          $pct = $total>0 ? round($cnt/$total*100) : 0;
        ?>
        <div class="flex aic gap3 mb3">
          <span class="b <?= $color ?>" style="min-width:72px;justify-content:center"><?= $role ?></span>
          <div class="f1">
            <div class="flex jcsb mb1 tsm"><span><?= $desc ?></span><span class="fw6"><?= $cnt ?> user<?= $cnt!=1?'s':'' ?></span></div>
            <div class="pb-w sm"><div class="pb-f" style="width:<?= $pct ?>%;background:var(--<?= ['re'=>'red','am'=>'acc','pu'=>'pur','bl'=>'blu'][$color]??'blu' ?>)"></div></div>
          </div>
          <?php if ($canAdmin): ?>
          <button class="btn btn-p btn-sm" onclick="prefillRole('<?= $role ?>')">+ Create</button>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card">
      <div class="ch"><div class="ct">🖥️ System Info</div></div>
      <div class="cb">
        <div class="info-grid">
          <div><div class="info-label">App Version</div><div class="info-value">SBMS v4.0</div></div>
          <div><div class="info-label">PHP Version</div><div class="info-value"><?= phpversion() ?></div></div>
          <div><div class="info-label">Database</div><div class="info-value">MySQL / MariaDB</div></div>
          <div><div class="info-label">Total Users</div><div class="info-value"><?= count($users) ?></div></div>
          <div><div class="info-label">Base Path</div><div class="info-value t-mono"><?= BASE_PATH ?: '/' ?></div></div>
          <div><div class="info-label">Server Time</div><div class="info-value"><?= date('d M Y H:i') ?></div></div>
          <div><div class="info-label">Total Documents</div><div class="info-value"><?= $dbStats['docs'] ?></div></div>
          <div><div class="info-label">Active ID Cards</div><div class="info-value"><?= $dbStats['id_cards'] ?></div></div>
        </div>
        <div class="div"></div>
        <div class="flex gap2 fw">
          <a class="btn btn-s btn-sm" href="?export=users">📥 Export Users CSV</a>
          <a class="btn btn-s btn-sm" href="?export=activity">📥 Export Activity CSV</a>
          <a class="btn btn-s btn-sm" href="<?= $B ?>/schema.sql" download>🗄️ Schema SQL</a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ═══ USERS & ROLES TAB ═══ -->
<div id="adminTab-users" class="hidden">
  <div class="card">
    <div class="ch">
      <div class="ct">User Accounts (<?= count($users) ?>)</div>
      <div class="flex gap2">
        <input class="fc" placeholder="🔍 Search users…" style="width:170px" oninput="filterUsers(this.value)">
        <select class="fc" style="width:130px" id="roleFilter" onchange="filterUsers()">
          <option value="">All Roles</option>
          <option>Admin</option><option>Manager</option><option>HR</option><option>Staff</option>
        </select>
        <?php if ($canAdmin): ?>
        <button class="btn btn-p" onclick="openM('moCreateUser')">+ Create User</button>
        <?php endif; ?>
      </div>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>User</th><th>Email</th><th>Role</th><th>Access Level</th><th>Status</th><th>Created</th><?php if($canAdmin): ?><th>Actions</th><?php endif; ?></tr></thead>
        <tbody id="userBody">
          <?php foreach ($users as $u):
            $roleAccess = [
              'Admin'   => 'Full access — all modules',
              'Manager' => 'Orders, products, expenses, invoices',
              'HR'      => 'HRMS modules + payroll (read)',
              'Staff'   => 'Read-only access',
            ][$u['role']] ?? '—';
            $rColors = ['Admin'=>'re','Manager'=>'am','HR'=>'pu','Staff'=>'bl'];
            $rc = $rColors[$u['role']]??'gy';
          ?>
          <tr data-name="<?= strtolower(htmlspecialchars($u['name'].' '.$u['email'])) ?>" data-role="<?= $u['role'] ?>">
            <td>
              <div class="flex aic gap2">
                <div class="av av-sm" style="background:var(--<?= ['re'=>'red','am'=>'acc','pu'=>'pur','bl'=>'blu'][$rc]??'blu' ?>)"><?= strtoupper(substr($u['name'],0,1)) ?></div>
                <div>
                  <div class="t-bold"><?= htmlspecialchars($u['name']) ?></div>
                  <?php if($u['id']==1): ?><div class="txs tmut">Primary Administrator</div><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="tsec"><?= htmlspecialchars($u['email']) ?></td>
            <td>
              <?php if ($canAdmin && $u['id']!==1): ?>
              <select class="fc" style="width:110px;padding:4px 8px;font-size:11px"
                onchange="changeRole(<?= $u['id'] ?>,this.value,this)">
                <?php foreach (['Admin','Manager','HR','Staff'] as $r): ?>
                <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= $r ?></option>
                <?php endforeach; ?>
              </select>
              <?php else: ?>
              <span class="b <?= $rc ?>"><?= $u['role'] ?></span>
              <?php endif; ?>
            </td>
            <td class="tsec tsm"><?= $roleAccess ?></td>
            <td>
              <span class="b <?= $u['status']==='Active'?'gr':'gy' ?>"><?= $u['status'] ?></span>
            </td>
            <td class="tsec txs"><?= date('d M Y',strtotime($u['created_at'])) ?></td>
            <?php if ($canAdmin): ?>
            <td class="flex gap1">
              <button class="btn btn-g btn-sm" onclick="resetPassModal(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['name'])) ?>')" title="Reset password">🔑</button>
              <?php if ($u['id']!==(currentUser()['id']??0) && $u['id']!==1): ?>
              <button class="btn btn-s btn-sm" onclick="toggleUser(<?= $u['id'] ?>)"><?= $u['status']==='Active'?'🔒':'✅' ?></button>
              <button class="btn btn-d btn-sm" onclick="deleteUser(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['name'])) ?>')">🗑️</button>
              <?php endif; ?>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ═══ PERMISSIONS TAB ═══ -->
<div id="adminTab-permissions" class="hidden">
  <!-- Role permissions matrix -->
  <div class="card mb4">
    <div class="ch"><div class="ct">Module Access Matrix</div><div class="cs">What each role can do across all modules</div></div>
    <div class="tw">
      <table style="min-width:700px">
        <thead>
          <tr>
            <th>Module</th>
            <th><span class="b re">Admin</span></th>
            <th><span class="b am">Manager</span></th>
            <th><span class="b pu">HR</span></th>
            <th><span class="b bl">Staff</span></th>
            <?php if($canAdmin): ?><th>Action</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php
          $matrixModules = [
            'Dashboard'     => ['r','r','r','r'],
            'Products'      => ['w','w','r','-'],
            'Orders'        => ['w','w','-','-'],
            'Expenses'      => ['w','w','-','-'],
            'Invoices'      => ['w','w','-','-'],
            'Payroll'       => ['w','w','r*','-'],
            'Sales'         => ['w','r','r','-'],
            'Employees'     => ['w','w','w','-'],
            'Recruitment'   => ['w','r','w','-'],
            'Attendance'    => ['w','r','w','r'],
            'Leaves'        => ['w','r','w','apply'],
            'Performance'   => ['w','r','w','r'],
            'Shifts'        => ['w','r','w','r'],
            'Announcements' => ['w','w','w','r'],
            'Events'        => ['w','w','w','r'],
            'Resumes'       => ['w','r','r','-'],
            'ID Cards'      => ['w','-','-','-'],
            'Admin Panel'   => ['w','-','-','-'],
          ];
          $accessBadges = [
            'w'    => '<span class="b gr">✏️ Full</span>',
            'r'    => '<span class="b bl">👀 Read</span>',
            'r*'   => '<span class="b cy">👀 Read*</span>',
            '-'    => '<span class="b gy">🔒 None</span>',
            'apply'=> '<span class="b am">📝 Apply</span>',
          ];
         foreach ($matrixModules as $mod => $access): ?>
<tr>
  <td class="t-bold"><?= $mod ?></td>

  <?php foreach ($access as $a): ?>
  <td class="txt-c perm-cell" data-value="<?= $a ?>">
  <span class="view"><?= $accessBadges[$a] ?? '<span class="b gy">—</span>' ?></span>
</td>
  <?php endforeach; ?>

  <?php if($canAdmin): ?>
  <td class="txt-c">
    <button class="btn btn-sm btn-warning edit-btn">✏️ Edit</button>
<button class="btn btn-sm btn-success save-btn hidden">💾 Save</button>
  </td>
  <?php endif; ?>

</tr>
<?php endforeach; ?>
        </tbody>
      </table>
      <div class="cb" style="background:var(--bg2);padding:12px 14px">
        <div class="flex gap3 fw txs">
          <span><span class="b gr">✏️ Full</span> Read + Write + Delete</span>
          <span><span class="b bl">👀 Read</span> View only</span>
          <span><span class="b cy">👀 Read*</span> Read, can request write</span>
          <span><span class="b am">📝 Apply</span> Can submit requests</span>
          <span><span class="b gy">🔒 None</span> No access</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Permission Requests -->
  <div class="card">
    <div class="ch">
      <div class="ct">Temporary Access Requests</div>
      <span class="b <?= $pendingPerms>0?'am':'gr' ?>"><?= $pendingPerms ?> Pending</span>
    </div>
    <?php if (empty($permRequests)): ?>
    <div class="cb txt-c tmut">No access requests</div>
    <?php else: ?>
    <div class="tw">
      <table>
        <thead><tr><th>User</th><th>Module</th><th>Reason</th><th>Duration</th><th>Requested</th><th>Status</th><th>Expires</th><?php if($canAdmin): ?><th>Action</th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($permRequests as $pr): ?>
          <tr>
            <td class="t-bold"><?= htmlspecialchars($pr['req_name']) ?><div class="txs tmut"><?= htmlspecialchars($pr['req_email']) ?></div></td>
            <td><span class="b bl"><?= ucfirst($pr['module']) ?></span></td>
            <td class="tsec tsm" style="max-width:180px"><?= htmlspecialchars(mb_substr($pr['reason']??'—',0,80)) ?></td>
            <td class="tsec"><?= $pr['duration_hrs'] ?>h</td>
            <td class="tsec txs"><?= date('d M H:i',strtotime($pr['created_at'])) ?></td>
            <td><span class="b <?= $pr['status']==='Approved'?'gr':($pr['status']==='Pending'?'am':'re') ?>"><?= $pr['status'] ?></span></td>
            <td class="tsec txs"><?= $pr['expires_at']?date('d M H:i',strtotime($pr['expires_at'])):'—' ?></td>
            <?php if ($canAdmin): ?>
            <td class="flex gap1">
              <?php if ($pr['status']==='Pending'): ?>
              <button class="btn btn-ok btn-sm" onclick="approveReq(<?= $pr['id'] ?>,<?= $pr['duration_hrs'] ?>)">✅ Approve</button>
              <button class="btn btn-d btn-sm"  onclick="rejectReq(<?= $pr['id'] ?>)">❌ Reject</button>
              <?php endif; ?>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ═══ ACTIVITY LOG TAB ═══ -->
<div id="adminTab-activity" class="hidden">
  <div class="card">
    <div class="ch">
      <div class="ct">Activity Log</div>
      <div class="flex gap2">
        <input class="fc" placeholder="🔍 Filter…" style="width:160px" oninput="filterActivity(this.value)">
        <a class="btn btn-s btn-sm" href="?export=activity">📥 Export CSV</a>
      </div>
    </div>
    <div class="tw" style="max-height:500px;overflow-y:auto">
      <table>
        <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP</th></tr></thead>
        <tbody id="actBody">
          <?php foreach ($actLog as $log): ?>
          <tr data-search="<?= strtolower(htmlspecialchars(($log['uname']??'').' '.$log['action'].' '.$log['module'])) ?>">
            <td class="tsec txs no-wrap"><?= date('d M H:i',strtotime($log['created_at'])) ?></td>
            <td class="t-bold"><?= htmlspecialchars($log['uname']??'System') ?></td>
            <td><?= htmlspecialchars($log['action']) ?></td>
            <td><span class="b bl"><?= htmlspecialchars($log['module']??'—') ?></span></td>
            <td class="tsec tsm" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($log['details']??'') ?></td>
            <td class="tsec t-mono txs"><?= htmlspecialchars($log['ip']??'—') ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if(empty($actLog)): ?><tr><td colspan="6" class="txt-c tmut" style="padding:24px">No activity yet</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ═══ SETTINGS TAB ═══ -->
<div id="adminTab-settings" class="hidden">
  <div class="g2">
    <div class="card">
      <div class="ch"><div class="ct">⚙️ Business Settings</div></div>
      <div class="cb">
        <div class="fg"><label class="fl">Business Name</label><input class="fc" id="sysBiz" value="SBMS Business"></div>
        <div class="fg"><label class="fl">Business Email</label><input class="fc" type="email" id="sysEmail" value="admin@sbms.in"></div>
        <div class="fg"><label class="fl">Phone</label><input class="fc" id="sysPhone" value="+91 98765 43210"></div>
        <div class="fgrid">
          <div class="fg"><label class="fl">Currency</label>
            <select class="fc"><option>INR (₹)</option><option>USD ($)</option><option>EUR (€)</option></select>
          </div>
          <div class="fg"><label class="fl">Financial Year</label>
            <select class="fc"><option>April – March</option><option>January – December</option></select>
          </div>
          <div class="fg"><label class="fl">GST Default Rate</label>
            <select class="fc"><option>18%</option><option>12%</option><option>5%</option><option>0%</option></select>
          </div>
          <div class="fg"><label class="fl">Working Days</label>
            <select class="fc"><option>Mon–Fri (5 days)</option><option>Mon–Sat (6 days)</option></select>
          </div>
        </div>
        <button class="btn btn-p" onclick="toast('Business settings saved! ✅')">💾 Save Settings</button>
      </div>
    </div>
    <div class="card">
      <div class="ch"><div class="ct">⚡ Quick Actions</div></div>
      <div class="cb" style="display:flex;flex-direction:column;gap:10px">
        <a class="btn btn-s w100" href="<?= $B ?>/schema.sql" download>🗄️ Download Schema SQL</a>
        <a class="btn btn-s w100" href="?export=users">📥 Export Users List</a>
        <a class="btn btn-s w100" href="?export=activity">📥 Export Activity Log</a>
        <a class="btn btn-pu w100" href="<?= $B ?>/modules/id_cards.php">🪪 Manage ID Cards</a>
        <a class="btn btn-bl w100" href="<?= $B ?>/modules/resumes.php">📄 Manage Resumes</a>
        <button class="btn btn-s w100" onclick="toast('Payroll reminder emails sent!','i')">📧 Send Payroll Reminders</button>
        <button class="btn btn-d w100" onclick="toast('Data reset disabled in production ⚠️','w')">⚠️ Reset All Data</button>
      </div>
    </div>
  </div>
</div>

<?php if ($canAdmin): ?>
<!-- Create User Modal -->
<div class="mo" id="moCreateUser">
  <div class="mo-box mo-lg">
    <div class="mo-h">
      <div class="mo-t">👤 Create New User Account</div>
      <button class="mo-cl" onclick="closeM('moCreateUser')">✕</button>
    </div>
    <div class="mo-b">
      <!-- Role Quick Select -->
      <div class="fg">
        <label class="fl">Select Role</label>
        <div class="g4" style="gap:10px">
          <?php
          $roleCards = [
            'Admin'   => ['re','red','⚙️','Full system access, user management, all modules'],
            'Manager' => ['am','acc','📊','Operations access — orders, products, expenses, invoices'],
            'HR'      => ['pu','pur','👥','HRMS access — employees, recruitment, attendance, payroll view'],
            'Staff'   => ['bl','blu','👤','Read-only access — dashboard, leave apply, announcements'],
          ];
          foreach ($roleCards as $role => [$bClass,$color,$ic,$desc]):
          ?>
          <div onclick="selectRoleCard('<?= $role ?>')"
            class="role-card" id="roleCard<?= $role ?>"
            style="border:2px solid var(--bd);border-radius:10px;padding:12px;cursor:pointer;transition:.2s;text-align:center">
            <div style="font-size:24px;margin-bottom:6px"><?= $ic ?></div>
            <div class="fw6 tsm"><?= $role ?></div>
            <div class="txs tmut mt1" style="font-size:10px"><?= $desc ?></div>
          </div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" id="cuRole" value="Staff">
      </div>

      <div class="fgrid mt3">
        <div class="fg"><label class="fl">Full Name *</label><input class="fc" id="cuName" placeholder="User's full name"></div>
        <div class="fg"><label class="fl">Email *</label><input class="fc" id="cuEmail" type="email" placeholder="user@company.com"></div>
        <div class="fg"><label class="fl">Password *</label>
          <div class="ig"><span class="ii">🔒</span><input class="fc" id="cuPass" type="password" placeholder="Min 6 characters"></div>
        </div>
        <div class="fg"><label class="fl">Confirm Password *</label>
          <div class="ig"><span class="ii">🔒</span><input class="fc" id="cuPassConf" type="password" placeholder="Repeat password"></div>
        </div>
      </div>

      <div class="role-bar info mt2" id="roleAccessInfo">
        ℹ️ Select a role above to see access details.
      </div>
    </div>
    <div class="mo-f">
      <button class="btn btn-s" onclick="closeM('moCreateUser')">Cancel</button>
      <button class="btn btn-p" onclick="createUser()">✅ Create Account</button>
    </div>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="mo" id="moResetPass">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t" id="rpTitle">🔑 Reset Password</div><button class="mo-cl" onclick="closeM('moResetPass')">✕</button></div>
    <div class="mo-b">
      <div class="role-bar warn mb3">⚠️ This will immediately change the user's password.</div>
      <input type="hidden" id="rpUserId">
      <div class="fg"><label class="fl">New Password *</label><input class="fc" id="rpPass" type="password" placeholder="Min 6 characters"></div>
      <div class="fg"><label class="fl">Confirm Password *</label><input class="fc" id="rpPassConf" type="password" placeholder="Repeat password"></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moResetPass')">Cancel</button><button class="btn btn-d" onclick="submitResetPass()">🔑 Reset Password</button></div>
  </div>
</div>
<?php endif; ?>

<script>
// ── Tab switching ─────────────────────────────────────────
function switchAdminTab(name, btn) {
  document.querySelectorAll('[id^="adminTab-"]').forEach(t=>t.classList.add('hidden'));
  document.querySelectorAll('#adminTabs .tab').forEach(t=>t.classList.remove('active'));
  document.getElementById('adminTab-'+name)?.classList.remove('hidden');
  if (btn) btn.classList.add('active');
  else {
    const tabs = ['overview','users','permissions','activity','settings'];
    const idx = tabs.indexOf(name);
    if (idx>=0) document.querySelectorAll('#adminTabs .tab')[idx]?.classList.add('active');
  }
}

// ── Role card selection ───────────────────────────────────
const ROLE_ACCESS = {
  'Admin':   ['re','red','⚙️','Full access to ALL modules including Admin Panel, ID Cards, User Management. Can delete, edit, and reset anything.'],
  'Manager': ['am','acc','📊','Access to Orders, Products, Expenses, Invoices, Announcements. No HR/payroll write access.'],
  'HR':      ['pu','pur','👥','HRMS modules: Employees, Recruitment, Attendance, Leave, Performance, Shifts, Payroll (read only). Can request payroll edit access.'],
  'Staff':   ['bl','blu','👤','Read-only: Dashboard & Announcements only. Can apply for leaves. Cannot edit anything.'],
};

function selectRoleCard(role) {
  document.querySelectorAll('.role-card').forEach(c=>{
    c.style.borderColor = 'var(--bd)';
    c.style.background = 'transparent';
  });
  const card = document.getElementById('roleCard'+role);
  if (card) {
    card.style.borderColor = 'var(--acc)';
    card.style.background  = 'var(--accs)';
  }
  document.getElementById('cuRole').value = role;
  const [bClass,color,ic,desc] = ROLE_ACCESS[role]||['bl','blu','👤','Standard access'];
  document.getElementById('roleAccessInfo').innerHTML = `${ic} <strong>${role} Access:</strong> ${desc}`;
}

function prefillRole(role) {
  selectRoleCard(role);
  openM('moCreateUser');
}

// ── User CRUD ─────────────────────────────────────────────
function filterUsers(q) {
  if (typeof q === 'undefined') q = '';
  q = typeof q === 'string' ? q.toLowerCase() : '';
  const rf = document.getElementById('roleFilter')?.value || '';
  document.querySelectorAll('#userBody tr').forEach(r=>{
    const matchQ = !q || r.dataset.name?.includes(q);
    const matchR = !rf || r.dataset.role === rf;
    r.style.display = matchQ && matchR ? '' : 'none';
  });
}

function filterActivity(q) {
  q = q.toLowerCase();
  document.querySelectorAll('#actBody tr').forEach(r=>{
    r.style.display = !q || r.dataset.search?.includes(q) ? '' : 'none';
  });
}

async function createUser() {
  const name  = document.getElementById('cuName').value.trim();
  const email = document.getElementById('cuEmail').value.trim();
  const pass  = document.getElementById('cuPass').value;
  const conf  = document.getElementById('cuPassConf').value;
  const role  = document.getElementById('cuRole').value;
  if (!name||!email||!pass) { toast('All fields required','w'); return; }
  if (pass !== conf) { toast('Passwords do not match','w'); return; }
  if (pass.length < 6) { toast('Password must be at least 6 characters','w'); return; }
  if (role==='Staff' && !document.getElementById('cuRole').value) { toast('Select a role','w'); return; }
  const res = await apiPost({action:'create_user',name,email,password:pass,role});
  if (res.ok) {
    closeM('moCreateUser');
    toast(res.msg || role+' account created! ✅');
    setTimeout(()=>location.reload(),1200);
  } else toast(res.msg,'e');
}

async function changeRole(id, role, sel) {
  if (!confirm(`Change this user's role to ${role}? This affects their access immediately.`)) {
    location.reload(); return;
  }
  const res = await apiPost({action:'update_user_role',id,role});
  if (res.ok) toast('Role updated to '+role+' ✅');
  else { toast(res.msg,'e'); location.reload(); }
}

function resetPassModal(id, name) {
  document.getElementById('rpUserId').value = id;
  document.getElementById('rpTitle').textContent = '🔑 Reset Password — '+name;
  document.getElementById('rpPass').value='';
  document.getElementById('rpPassConf').value='';
  openM('moResetPass');
}

async function submitResetPass() {
  const pass = document.getElementById('rpPass').value;
  const conf = document.getElementById('rpPassConf').value;
  const id   = document.getElementById('rpUserId').value;
  if (!pass||pass.length<6) { toast('Password must be 6+ characters','w'); return; }
  if (pass!==conf) { toast('Passwords do not match','w'); return; }
  const res = await apiPost({action:'reset_password',id,password:pass});
  if (res.ok) { closeM('moResetPass'); toast(res.msg||'Password reset! ✅'); }
  else toast(res.msg,'e');
}

async function toggleUser(id) {
  await apiPost({action:'toggle_user',id});
  location.reload();
}

async function deleteUser(id, name) {
  if (!confirm(`Permanently delete "${name}"?\nThis cannot be undone.`)) return;
  const res = await apiPost({action:'delete_user',id});
  if (res.ok) { toast('User deleted','w'); location.reload(); }
  else toast(res.msg,'e');
}

async function approveReq(id, hrs) {
  if (!confirm(`Approve this request and grant access for ${hrs} hours?`)) return;
  const res = await apiPost({action:'approve_permission',id,hours:hrs});
  if (res.ok) { toast(res.msg||'Access granted! ✅'); location.reload(); }
}
async function rejectReq(id) {
  if (!confirm('Reject this access request?')) return;
  await apiPost({action:'reject_permission',id});
  toast('Request rejected','w'); location.reload();
}

// ── Handle URL hash for direct tab ──────────────────────
if (window.location.hash==='#permissions') switchAdminTab('permissions');

// Init role cards (select Staff by default)
selectRoleCard('Staff');
// EDIT CLICK
document.querySelectorAll(".edit-btn").forEach(btn=>{
  btn.addEventListener("click", function(){
    let row = this.closest("tr");

    row.querySelectorAll(".perm-cell").forEach(cell=>{
      let val = cell.dataset.value;

      cell.innerHTML = `
        <select class="perm-select">
          <option value="w" ${val==='w'?'selected':''}>Full</option>
          <option value="r" ${val==='r'?'selected':''}>Read</option>
          <option value="r*" ${val==='r*'?'selected':''}>Read*</option>
          <option value="apply" ${val==='apply'?'selected':''}>Apply</option>
          <option value="-" ${val==='-'?'selected':''}>None</option>
        </select>
      `;
    });

    this.classList.add("hidden");
    row.querySelector(".save-btn").classList.remove("hidden");
  });
});

// SAVE CLICK
document.querySelectorAll(".save-btn").forEach(btn=>{
  btn.addEventListener("click", function(){
    let row = this.closest("tr");

    row.querySelectorAll(".perm-cell").forEach(cell=>{
      let select = cell.querySelector("select");
      let val = select.value;
      cell.dataset.value = val;

      let badge = {
        'w':'<span class="b gr">✏️ Full</span>',
        'r':'<span class="b bl">👀 Read</span>',
        'r*':'<span class="b cy">👀 Read*</span>',
        'apply':'<span class="b am">📝 Apply</span>',
        '-':'<span class="b gy">🔒 None</span>'
      };

      cell.innerHTML = `<span class="view">${badge[val]}</span>`;
    });

    this.classList.add("hidden");
    row.querySelector(".edit-btn").classList.remove("hidden");
  });
});

</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
