<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('project_management')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if (in_array($act, ['add_project','edit_project','delete_project','add_update'], true) && !canWriteWithTemp('project_management')) {
        jsonOut(['ok'=>false,'msg'=>'No permission']);
    }

    if ($act === 'add_project') {
        $progress = max(0, min(100, (int)($b['progress_pct'] ?? 0)));
        q("INSERT INTO project_management (project_name,client_id,owner_name,product_name,current_location,status,priority,progress_pct,start_date,due_date,description,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", [
            trim($b['project_name'] ?? ''),
            !empty($b['client_id']) ? (int)$b['client_id'] : null,
            trim($b['owner_name'] ?? ''),
            trim($b['product_name'] ?? ''),
            trim($b['current_location'] ?? ''),
            $b['status'] ?? 'Planned',
            $b['priority'] ?? 'Medium',
            $progress,
            !empty($b['start_date']) ? $b['start_date'] : null,
            !empty($b['due_date']) ? $b['due_date'] : null,
            trim($b['description'] ?? ''),
            currentUser()['id'] ?? null,
            currentUser()['id'] ?? null,
        ]);
        $pid = (int)lastId();
        q("INSERT INTO project_updates (project_id,update_note,location,status,progress_pct,updated_by) VALUES (?,?,?,?,?,?)", [
            $pid,
            'Project created in management board',
            trim($b['current_location'] ?? ''),
            $b['status'] ?? 'Planned',
            $progress,
            currentUser()['id'] ?? null,
        ]);
        logActivity('Add Project', 'project_management', $b['project_name'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'edit_project') {
        $progress = max(0, min(100, (int)($b['progress_pct'] ?? 0)));
        q("UPDATE project_management SET project_name=?, client_id=?, owner_name=?, product_name=?, current_location=?, status=?, priority=?, progress_pct=?, start_date=?, due_date=?, description=?, updated_by=? WHERE id=?", [
            trim($b['project_name'] ?? ''),
            !empty($b['client_id']) ? (int)$b['client_id'] : null,
            trim($b['owner_name'] ?? ''),
            trim($b['product_name'] ?? ''),
            trim($b['current_location'] ?? ''),
            $b['status'] ?? 'Planned',
            $b['priority'] ?? 'Medium',
            $progress,
            !empty($b['start_date']) ? $b['start_date'] : null,
            !empty($b['due_date']) ? $b['due_date'] : null,
            trim($b['description'] ?? ''),
            currentUser()['id'] ?? null,
            (int)($b['id'] ?? 0),
        ]);
        q("INSERT INTO project_updates (project_id,update_note,location,status,progress_pct,updated_by) VALUES (?,?,?,?,?,?)", [
            (int)($b['id'] ?? 0),
            'Project details edited',
            trim($b['current_location'] ?? ''),
            $b['status'] ?? 'Planned',
            $progress,
            currentUser()['id'] ?? null,
        ]);
        logActivity('Edit Project', 'project_management', $b['project_name'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete_project') {
        q("DELETE FROM project_management WHERE id=?", [(int)($b['id'] ?? 0)]);
        logActivity('Delete Project', 'project_management', (string)($b['id'] ?? ''));
        jsonOut(['ok'=>true]);
    }

    if ($act === 'add_update') {
        $pid = (int)($b['project_id'] ?? 0);
        $progress = max(0, min(100, (int)($b['progress_pct'] ?? 0)));
        q("INSERT INTO project_updates (project_id,update_note,location,status,progress_pct,updated_by) VALUES (?,?,?,?,?,?)", [
            $pid,
            trim($b['update_note'] ?? ''),
            trim($b['location'] ?? ''),
            $b['status'] ?? 'In Progress',
            $progress,
            currentUser()['id'] ?? null,
        ]);
        q("UPDATE project_management SET current_location=?, status=?, progress_pct=?, updated_by=? WHERE id=?", [
            trim($b['location'] ?? ''),
            $b['status'] ?? 'In Progress',
            $progress,
            currentUser()['id'] ?? null,
            $pid,
        ]);
        logActivity('Project Update', 'project_management', (string)$pid);
        jsonOut(['ok'=>true]);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

$pageTitle    = 'Project Management';
$pageSubtitle = 'Know who is working on what project and where it currently is';
$curPage      = 'project_management';
$canW         = canWriteWithTemp('project_management');

$projects = [];
$clients = [];
$statusBreakdown = [];
$recentUpdates = [];
$stats = ['total'=>0,'active'=>0,'completed'=>0,'avg_progress'=>0];

try {
    $projects = rows("SELECT pm.*, c.company_name FROM project_management pm LEFT JOIN clients c ON c.id=pm.client_id ORDER BY pm.updated_at DESC, pm.id DESC");
    $clients = rows("SELECT id, company_name FROM clients ORDER BY company_name");
    $statusBreakdown = rows("SELECT status, COUNT(*) cnt FROM project_management GROUP BY status ORDER BY cnt DESC");
    $recentUpdates = rows("SELECT pu.*, pm.project_name, u.name updated_user FROM project_updates pu JOIN project_management pm ON pm.id=pu.project_id LEFT JOIN users u ON u.id=pu.updated_by ORDER BY pu.created_at DESC LIMIT 12");
    $stats = row("SELECT COUNT(*) total, SUM(CASE WHEN status IN ('In Progress','Review') THEN 1 ELSE 0 END) active, SUM(CASE WHEN status='Completed' THEN 1 ELSE 0 END) completed, AVG(progress_pct) avg_progress FROM project_management") ?: $stats;
} catch (Exception $e) {
    // Keep graceful empty UI if schema is not migrated yet.
}

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l">
    <div class="pt">Project Tracking Board</div>
    <div class="pd">See owner, project, product, location and progress in real-time</div>
  </div>
  <div class="ph-r"><?php if ($canW): ?><button class="btn btn-p" onclick="openProjectModal()">+ New Project</button><?php endif; ?></div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">🗂️</div></div><div class="sc-v"><?= (int)($stats['total'] ?? 0) ?></div><div class="sc-l">Total Projects</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">🚧</div></div><div class="sc-v"><?= (int)($stats['active'] ?? 0) ?></div><div class="sc-l">In Progress/Review</div></div>
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">✅</div></div><div class="sc-v"><?= (int)($stats['completed'] ?? 0) ?></div><div class="sc-l">Completed</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">📊</div></div><div class="sc-v"><?= (int)round((float)($stats['avg_progress'] ?? 0)) ?>%</div><div class="sc-l">Average Progress</div></div>
</div>

<div class="g2 mb4">
  <div class="card">
    <div class="ch"><div class="ct">Status Distribution</div></div>
    <div class="cb" style="display:flex;justify-content:center"><div style="height:220px;width:220px"><canvas id="statusMix"></canvas></div></div>
  </div>
  <div class="card">
    <div class="ch"><div class="ct">Recent Project Updates</div></div>
    <div class="cb">
      <?php foreach ($recentUpdates as $u): ?>
      <div style="padding:10px 0;border-bottom:1px solid var(--bd)">
        <div class="fw6 tsm"><?= htmlspecialchars($u['project_name']) ?> <span class="b bl"><?= htmlspecialchars($u['status']) ?></span></div>
        <div class="txs tmut mt1">📍 <?= htmlspecialchars($u['location'] ?: 'N/A') ?> · <?= (int)$u['progress_pct'] ?>% · <?= date('d M Y, h:i A', strtotime($u['created_at'])) ?></div>
        <div class="tsm tsec mt1"><?= htmlspecialchars(mb_substr((string)($u['update_note'] ?? ''), 0, 110)) ?><?= mb_strlen((string)($u['update_note'] ?? '')) > 110 ? '...' : '' ?></div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($recentUpdates)): ?><div class="tmut txt-c" style="padding:30px">No update logs yet</div><?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="ch"><div class="ct">Project List</div><input class="fc" style="width:220px" placeholder="🔍 Search projects..." oninput="globalSearchFn(this.value)"></div>
  <div class="tw">
    <table>
      <thead><tr><th>#</th><th>Project</th><th>Client</th><th>Owner (Who)</th><th>Product (What)</th><th>Location (Where)</th><th>Status</th><th>Priority</th><th>Progress</th><th>Timeline</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
      <tbody>
        <?php foreach ($projects as $p):
          $statusClass = in_array($p['status'], ['Completed'], true) ? 'gr' : (in_array($p['status'], ['Blocked'], true) ? 're' : 'bl');
        ?>
        <tr>
          <td class="tmut txs"><?= (int)$p['id'] ?></td>
          <td class="t-bold"><?= htmlspecialchars($p['project_name']) ?></td>
          <td class="tsec"><?= htmlspecialchars($p['company_name'] ?: 'N/A') ?></td>
          <td><?= htmlspecialchars($p['owner_name'] ?: 'N/A') ?></td>
          <td><?= htmlspecialchars($p['product_name'] ?: 'N/A') ?></td>
          <td><?= htmlspecialchars($p['current_location'] ?: 'N/A') ?></td>
          <td><span class="b <?= $statusClass ?>"><?= htmlspecialchars($p['status']) ?></span></td>
          <td><span class="b am"><?= htmlspecialchars($p['priority']) ?></span></td>
          <td style="min-width:120px"><div class="pb-w sm"><div class="pb-f" style="width:<?= (int)$p['progress_pct'] ?>%"></div></div><div class="txs tmut mt1"><?= (int)$p['progress_pct'] ?>%</div></td>
          <td class="tsec"><?= $p['start_date'] ?: 'N/A' ?> → <?= $p['due_date'] ?: 'N/A' ?></td>
          <?php if ($canW): ?>
          <td>
            <div class="flex gap1 no-wrap">
              <button class="btn btn-g btn-sm" onclick='editProject(<?= json_encode($p, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>✏️</button>
              <button class="btn btn-pu btn-sm" onclick="openUpdateModal(<?= (int)$p['id'] ?>, '<?= htmlspecialchars(addslashes($p['project_name'])) ?>')">📝</button>
              <button class="btn btn-d btn-sm" onclick="deleteProject(<?= (int)$p['id'] ?>)">🗑️</button>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($projects)): ?><tr><td colspan="11" class="txt-c tmut" style="padding:26px">No project records found</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canW): ?>
<div class="mo" id="moProject">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t" id="projModalTitle">🗂️ Add Project</div><button class="mo-cl" onclick="closeM('moProject')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="projId" value="0">
      <div class="fg"><label class="fl">Project Name *</label><input class="fc" id="projName" placeholder="Project title"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Client</label><select class="fc" id="projClient"><option value="">Select client</option><?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['company_name']) ?></option><?php endforeach; ?></select></div>
        <div class="fg"><label class="fl">Owner (Who)</label><input class="fc" id="projOwner" placeholder="Project owner/lead"></div>
        <div class="fg"><label class="fl">Product (What)</label><input class="fc" id="projProduct" placeholder="Product or service"></div>
        <div class="fg"><label class="fl">Current Location (Where)</label><input class="fc" id="projLocation" placeholder="Branch, city, team, stage"></div>
        <div class="fg"><label class="fl">Status</label><select class="fc" id="projStatus"><option>Planned</option><option>In Progress</option><option>Review</option><option>Blocked</option><option>Completed</option><option>On Hold</option></select></div>
        <div class="fg"><label class="fl">Priority</label><select class="fc" id="projPriority"><option>Low</option><option selected>Medium</option><option>High</option><option>Critical</option></select></div>
        <div class="fg"><label class="fl">Progress (%)</label><input class="fc" id="projProgress" type="number" min="0" max="100" value="0"></div>
        <div class="fg"><label class="fl">Start Date</label><input class="fc" id="projStart" type="date"></div>
        <div class="fg"><label class="fl">Due Date</label><input class="fc" id="projDue" type="date"></div>
      </div>
      <div class="fg"><label class="fl">Description</label><textarea class="fc" id="projDesc" rows="3" placeholder="Scope, blockers, notes..."></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moProject')">Cancel</button><button class="btn btn-p" onclick="saveProject()">💾 Save</button></div>
  </div>
</div>

<div class="mo" id="moUpdate">
  <div class="mo-box mo-md">
    <div class="mo-h"><div class="mo-t">📝 Project Update</div><button class="mo-cl" onclick="closeM('moUpdate')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="updProjectId" value="0">
      <div class="fg"><label class="fl">Project</label><input class="fc" id="updProjectName" disabled></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Status</label><select class="fc" id="updStatus"><option>In Progress</option><option>Review</option><option>Blocked</option><option>Completed</option><option>On Hold</option></select></div>
        <div class="fg"><label class="fl">Progress (%)</label><input class="fc" id="updProgress" type="number" min="0" max="100" value="0"></div>
        <div class="fg"><label class="fl">Location</label><input class="fc" id="updLocation" placeholder="Current location/stage"></div>
      </div>
      <div class="fg"><label class="fl">Update Note</label><textarea class="fc" id="updNote" rows="3" placeholder="What changed in this update?"></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moUpdate')">Cancel</button><button class="btn btn-p" onclick="saveUpdate()">💾 Add Update</button></div>
  </div>
</div>
<?php endif; ?>

<script>
(function(){
  const cc = getChartColors();
  const labels = <?= json_encode(array_column($statusBreakdown, 'status')) ?: '["No Data"]' ?>;
  const dataVals = <?= json_encode(array_map('intval', array_column($statusBreakdown, 'cnt'))) ?: '[1]' ?>;
  new Chart(document.getElementById('statusMix'), {
    type:'doughnut',
    data:{labels:labels, datasets:[{data:dataVals, backgroundColor:['#3b82f6','#22c55e','#f5a623','#ef4444','#a855f7','#9ca3af'], borderWidth:0}]},
    options:{responsive:true, maintainAspectRatio:false, plugins:{legend:{position:'bottom', labels:{color:cc.text}}}, cutout:'58%'}
  });
})();

<?php if ($canW): ?>
function openProjectModal(){
  document.getElementById('projModalTitle').textContent = '🗂️ Add Project';
  document.getElementById('projId').value = '0';
  document.getElementById('projName').value = '';
  document.getElementById('projClient').value = '';
  document.getElementById('projOwner').value = '';
  document.getElementById('projProduct').value = '';
  document.getElementById('projLocation').value = '';
  document.getElementById('projStatus').value = 'Planned';
  document.getElementById('projPriority').value = 'Medium';
  document.getElementById('projProgress').value = '0';
  document.getElementById('projStart').value = '';
  document.getElementById('projDue').value = '';
  document.getElementById('projDesc').value = '';
  openM('moProject');
}

function editProject(p){
  document.getElementById('projModalTitle').textContent = '✏️ Edit Project';
  document.getElementById('projId').value = p.id || 0;
  document.getElementById('projName').value = p.project_name || '';
  document.getElementById('projClient').value = p.client_id || '';
  document.getElementById('projOwner').value = p.owner_name || '';
  document.getElementById('projProduct').value = p.product_name || '';
  document.getElementById('projLocation').value = p.current_location || '';
  document.getElementById('projStatus').value = p.status || 'Planned';
  document.getElementById('projPriority').value = p.priority || 'Medium';
  document.getElementById('projProgress').value = p.progress_pct || 0;
  document.getElementById('projStart').value = p.start_date || '';
  document.getElementById('projDue').value = p.due_date || '';
  document.getElementById('projDesc').value = p.description || '';
  openM('moProject');
}

async function saveProject(){
  const projectName = document.getElementById('projName').value.trim();
  if (!projectName) { toast('Project name is required', 'w'); return; }
  const id = parseInt(document.getElementById('projId').value || '0', 10);
  const payload = {
    action: id ? 'edit_project' : 'add_project',
    id,
    project_name: projectName,
    client_id: document.getElementById('projClient').value,
    owner_name: document.getElementById('projOwner').value,
    product_name: document.getElementById('projProduct').value,
    current_location: document.getElementById('projLocation').value,
    status: document.getElementById('projStatus').value,
    priority: document.getElementById('projPriority').value,
    progress_pct: document.getElementById('projProgress').value,
    start_date: document.getElementById('projStart').value,
    due_date: document.getElementById('projDue').value,
    description: document.getElementById('projDesc').value
  };
  const r = await apiPost(payload);
  if (r.ok) { toast(id ? 'Project updated' : 'Project added'); closeM('moProject'); location.reload(); }
  else toast(r.msg || 'Save failed', 'e');
}

function openUpdateModal(id, name){
  document.getElementById('updProjectId').value = id;
  document.getElementById('updProjectName').value = name;
  document.getElementById('updStatus').value = 'In Progress';
  document.getElementById('updProgress').value = '50';
  document.getElementById('updLocation').value = '';
  document.getElementById('updNote').value = '';
  openM('moUpdate');
}

async function saveUpdate(){
  const note = document.getElementById('updNote').value.trim();
  if (!note) { toast('Update note is required', 'w'); return; }
  const payload = {
    action: 'add_update',
    project_id: document.getElementById('updProjectId').value,
    status: document.getElementById('updStatus').value,
    progress_pct: document.getElementById('updProgress').value,
    location: document.getElementById('updLocation').value,
    update_note: note
  };
  const r = await apiPost(payload);
  if (r.ok) { toast('Update added'); closeM('moUpdate'); location.reload(); }
  else toast(r.msg || 'Failed to add update', 'e');
}

async function deleteProject(id){
  if (!confirm('Delete this project and its update history?')) return;
  const r = await apiPost({action:'delete_project', id});
  if (r.ok) { toast('Project deleted', 'w'); location.reload(); }
  else toast(r.msg || 'Delete failed', 'e');
}
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
