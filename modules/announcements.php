<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add') {
        $u = currentUser();
        q("INSERT INTO announcements (title,content,type,audience,posted_by,pinned) VALUES (?,?,?,?,?,?)",
          [$b['title'],$b['content'],$b['type'],$b['audience'],$u['id'],isset($b['pinned'])&&$b['pinned']?1:0]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') { q("DELETE FROM announcements WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    if ($act === 'toggle_pin') { q("UPDATE announcements SET pinned = NOT pinned WHERE id=?",[$b['id']]); jsonOut(['ok'=>true]); }
    jsonOut(['ok'=>false]);
}

$pageTitle = 'Announcements'; $pageSubtitle = 'Organizational communications'; $curPage = 'announcements';
$announcements = rows("SELECT a.*, u.name posted_by_name FROM announcements a LEFT JOIN users u ON u.id=a.posted_by ORDER BY a.pinned DESC, a.created_at DESC");
include __DIR__ . '/../includes/header.php';

$typeColors = ['General'=>'gy','HR'=>'pu','Policy'=>'bl','Event'=>'gr','Urgent'=>'re'];
$typeIcons  = ['General'=>'📢','HR'=>'👥','Policy'=>'📋','Event'=>'🎉','Urgent'=>'🚨'];
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Announcements</div><div class="pd">Post company-wide communications</div></div>
  <div class="ph-r"><button class="btn btn-p" onclick="openM('moAnn')">+ New Announcement</button></div>
</div>

<div class="g2">
  <div>
    <!-- Pinned -->
    <?php $pinned = array_filter($announcements, fn($a) => $a['pinned']); ?>
    <?php if (!empty($pinned)): ?>
    <div class="card mb4">
      <div class="ch"><div class="ct">📌 Pinned</div></div>
      <?php foreach ($pinned as $a): ?>
      <div style="padding:18px;border-bottom:1px solid var(--bd)">
        <div class="flex jcsb aic mb2">
          <div class="flex aic gap2">
            <span><?= $typeIcons[$a['type']] ?? '📢' ?></span>
            <span class="fw6"><?= htmlspecialchars($a['title']) ?></span>
          </div>
          <div class="flex gap1">
            <span class="b <?= $typeColors[$a['type']]??'gy' ?>"><?= $a['type'] ?></span>
            <span class="b <?= ['All'=>'gr','Admin'=>'re','HR'=>'pu','Staff'=>'bl'][$a['audience']]??'gy' ?>"><?= $a['audience'] ?></span>
          </div>
        </div>
        <div class="tsm tsec mb3"><?= nl2br(htmlspecialchars($a['content'])) ?></div>
        <div class="flex jcsb aic">
          <span class="txs tmut">by <?= htmlspecialchars($a['posted_by_name']??'System') ?> · <?= date('d M Y', strtotime($a['created_at'])) ?></span>
          <div class="flex gap1">
            <button class="btn btn-s btn-sm" onclick="togglePin(<?= $a['id'] ?>)">📌 Unpin</button>
            <button class="btn btn-d btn-sm" onclick="deleteAnn(<?= $a['id'] ?>)">🗑️</button>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- All -->
    <?php $notPinned = array_filter($announcements, fn($a) => !$a['pinned']); ?>
    <div class="card">
      <div class="ch"><div class="ct">All Announcements</div></div>
      <?php foreach ($notPinned as $a): ?>
      <div style="padding:16px 18px;border-bottom:1px solid var(--bd)">
        <div class="flex jcsb aic mb2">
          <div class="flex aic gap2">
            <span><?= $typeIcons[$a['type']] ?? '📢' ?></span>
            <span class="fw6 tsm"><?= htmlspecialchars($a['title']) ?></span>
          </div>
          <span class="b <?= $typeColors[$a['type']]??'gy' ?>"><?= $a['type'] ?></span>
        </div>
        <div class="tsm tsec mb3"><?= nl2br(htmlspecialchars(mb_substr($a['content'],0,200))) ?><?= mb_strlen($a['content'])>200?'…':'' ?></div>
        <div class="flex jcsb aic">
          <span class="txs tmut"><?= htmlspecialchars($a['posted_by_name']??'System') ?> · <?= date('d M Y', strtotime($a['created_at'])) ?> · For: <?= $a['audience'] ?></span>
          <div class="flex gap1">
            <button class="btn btn-g btn-sm" onclick="togglePin(<?= $a['id'] ?>)">📌 Pin</button>
            <button class="btn btn-d btn-sm" onclick="deleteAnn(<?= $a['id'] ?>)">🗑️</button>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($notPinned)): ?>
      <div class="cb txt-c tmut">No announcements yet</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Sidebar -->
  <div>
    <div class="card mb4">
      <div class="ch"><div class="ct">Quick Stats</div></div>
      <div class="cb">
        <?php foreach (['General','HR','Policy','Event','Urgent'] as $type): ?>
        <?php $cnt = count(array_filter($announcements, fn($a)=>$a['type']===$type)); ?>
        <div class="flex jcsb aic mb3">
          <span class="tsm"><?= $typeIcons[$type] ?> <?= $type ?></span>
          <span class="b <?= $typeColors[$type] ?>"><?= $cnt ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="ch"><div class="ct">Audience Reach</div></div>
      <div class="cb" style="display:flex;justify-content:center">
        <div style="height:200px;width:200px"><canvas id="audChart"></canvas></div>
      </div>
    </div>
  </div>
</div>

<!-- New Announcement Modal -->
<div class="mo" id="moAnn">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t">📢 New Announcement</div><button class="mo-cl" onclick="closeM('moAnn')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Title *</label><input class="fc" id="anTitle" placeholder="Announcement title"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Type</label><select class="fc" id="anType"><option>General</option><option>HR</option><option>Policy</option><option>Event</option><option>Urgent</option></select></div>
        <div class="fg"><label class="fl">Audience</label><select class="fc" id="anAud"><option>All</option><option>Admin</option><option>HR</option><option>Staff</option></select></div>
      </div>
      <div class="fg"><label class="fl">Content *</label><textarea class="fc" id="anContent" rows="5" placeholder="Write your announcement…"></textarea></div>
      <label class="flex aic gap2 tsm cursor-p"><input type="checkbox" id="anPin"> <span>📌 Pin this announcement</span></label>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moAnn')">Cancel</button><button class="btn btn-p" onclick="addAnn()">📢 Post</button></div>
  </div>
</div>

<script>
async function call(action,data={}){const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,...data})});return r.json();}

<?php
$audCounts = [];
foreach (['All','Admin','HR','Staff'] as $aud) {
    $audCounts[] = count(array_filter($announcements, fn($a) => $a['audience'] === $aud));
}
?>
(function(){const cc=getChartColors();new Chart(document.getElementById('audChart'),{type:'doughnut',data:{labels:['All','Admin','HR','Staff'],datasets:[{data:[<?= implode(',', $audCounts) ?>],backgroundColor:['#22c55e','#ef4444','#a855f7','#3b82f6'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:cc.text,font:{size:11},padding:8}}},cutout:'60%'}});})();

async function addAnn(){
  const title=document.getElementById('anTitle').value.trim();
  const content=document.getElementById('anContent').value.trim();
  if(!title||!content){toast('Title and content required','w');return;}
  const res=await call('add',{title,content,type:document.getElementById('anType').value,audience:document.getElementById('anAud').value,pinned:document.getElementById('anPin').checked});
  if(res.ok){closeM('moAnn');toast('Posted!');location.reload();}
}
async function togglePin(id){await call('toggle_pin',{id});location.reload();}
async function deleteAnn(id){if(!confirm('Delete?'))return;await call('delete',{id});toast('Deleted','w');location.reload();}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
