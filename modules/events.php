<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body(); $act = $b['action'] ?? '';
    header('Content-Type: application/json');
    if ($act === 'add') {
        if (!canWrite('events')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("INSERT INTO events (title,description,type,start_date,end_date,location,all_day,color,created_by)
           VALUES (?,?,?,?,?,?,?,?,?)",
          [$b['title'],$b['description']??'',$b['type']??'Meeting',$b['start_date'],$b['end_date']??null,
           $b['location']??'',(int)($b['all_day']??0),$b['color']??'#3b82f6',currentUser()['id']]);
        logActivity('Add Event','events',$b['title']);
        jsonOut(['ok'=>true,'id'=>lastId()]);
    }
    if ($act === 'edit') {
        if (!canWrite('events')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("UPDATE events SET title=?,description=?,type=?,start_date=?,end_date=?,location=?,all_day=?,color=? WHERE id=?",
          [$b['title'],$b['description']??'',$b['type']??'Meeting',$b['start_date'],$b['end_date']??null,
           $b['location']??'',(int)($b['all_day']??0),$b['color']??'#3b82f6',$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'delete') {
        if (!canWrite('events')) jsonOut(['ok'=>false,'msg'=>'No permission']);
        q("DELETE FROM events WHERE id=?",[$b['id']]);
        jsonOut(['ok'=>true]);
    }
    if ($act === 'get') {
        $evs = rows("SELECT * FROM events ORDER BY start_date");
        jsonOut(['ok'=>true,'data'=>$evs]);
    }
    jsonOut(['ok'=>false,'msg'=>'Unknown']);
}

$pageTitle    = 'Events Calendar';
$pageSubtitle = 'Company events, holidays & meetings';
$curPage      = 'events';
$events       = rows("SELECT e.*, u.name creator FROM events e LEFT JOIN users u ON u.id=e.created_by ORDER BY e.start_date");
$canW         = canWrite('events');
$typeColors   = ['Meeting'=>'#3b82f6','Holiday'=>'#22c55e','Training'=>'#f5a623','Conference'=>'#a855f7','Other'=>'#9ca3b8'];
include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l"><div class="pt">Events & Calendar</div><div class="pd"><?= count($events) ?> upcoming events</div></div>
  <div class="ph-r">
    <div class="flex gap2">
      <button class="btn btn-s" id="btnListView" onclick="setView('list')">☰ List</button>
      <button class="btn btn-s" id="btnCalView"  onclick="setView('cal')">📅 Calendar</button>
    </div>
    <?php if ($canW): ?>
    <button class="btn btn-p" onclick="openM('moEvent')">+ Add Event</button>
    <?php endif; ?>
  </div>
</div>

<!-- Type filter pills -->
<div class="flex gap2 mb4 fw">
  <button class="btn btn-s btn-sm active-filter" onclick="filterEvType('')"  data-type="">All</button>
  <?php foreach ($typeColors as $t => $c): ?>
  <button class="btn btn-sm" style="background:<?= $c ?>22;color:<?= $c ?>;border:1px solid <?= $c ?>44"
    onclick="filterEvType('<?= $t ?>')" data-type="<?= $t ?>"><?= $t ?></button>
  <?php endforeach; ?>
</div>

<!-- Calendar View -->
<div id="calView" class="card mb4">
  <div class="ch">
    <div class="ct" id="calTitle"><?= date('F Y') ?></div>
    <div class="flex gap2">
      <button class="btn btn-s btn-sm" onclick="calNav(-1)">◀</button>
      <button class="btn btn-s btn-sm" onclick="calNav(0)">Today</button>
      <button class="btn btn-s btn-sm" onclick="calNav(1)">▶</button>
    </div>
  </div>
  <div class="cb">
    <!-- Day labels -->
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:3px;margin-bottom:6px">
      <?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $d): ?>
      <div style="text-align:center;font-size:10px;font-weight:700;color:var(--tm);letter-spacing:1px;text-transform:uppercase;padding:4px 0"><?= $d ?></div>
      <?php endforeach; ?>
    </div>
    <div class="ev-cal" id="calGrid" style="display:grid;grid-template-columns:repeat(7,1fr);gap:3px"></div>
  </div>
</div>

<!-- List View -->
<div id="listView" class="hidden">
  <div class="card">
    <div class="ch"><div class="ct">All Events</div></div>
    <div id="evList">
      <?php foreach ($events as $ev):
        $tc = $typeColors[$ev['type']] ?? '#9ca3b8';
        $sd = date('d M Y', strtotime($ev['start_date']));
        $ed = $ev['end_date'] ? date('d M Y', strtotime($ev['end_date'])) : '';
      ?>
      <div class="ev-row flex aic gap3" style="padding:14px 18px;border-bottom:1px solid var(--bd)"
           data-type="<?= $ev['type'] ?>">
        <div style="width:4px;height:50px;background:<?= $tc ?>;border-radius:99px;flex-shrink:0"></div>
        <div style="width:54px;flex-shrink:0;text-align:center">
          <div style="font-size:20px;font-weight:700;color:<?= $tc ?>;font-family:'Playfair Display',serif"><?= date('d',strtotime($ev['start_date'])) ?></div>
          <div style="font-size:10px;color:var(--tm);text-transform:uppercase"><?= date('M',strtotime($ev['start_date'])) ?></div>
        </div>
        <div class="f1">
          <div class="fw6"><?= htmlspecialchars($ev['title']) ?></div>
          <div class="txs tmut mt1">
            <?php if ($ev['location']): ?><span>📍 <?= htmlspecialchars($ev['location']) ?></span> · <?php endif; ?>
            <span><?= $sd ?><?= $ed && $ed!==$sd ? ' → '.$ed : '' ?></span>
            <?php if (!$ev['all_day'] && str_contains($ev['start_date'],' ')): ?>
            · <span><?= date('h:i A',strtotime($ev['start_date'])) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($ev['description']): ?>
          <div class="tsm tsec mt1"><?= htmlspecialchars(mb_substr($ev['description'],0,100)) ?><?= mb_strlen($ev['description'])>100?'…':'' ?></div>
          <?php endif; ?>
        </div>
        <div class="flex aic gap2 no-wrap">
          <span class="b" style="background:<?= $tc ?>22;color:<?= $tc ?>"><?= $ev['type'] ?></span>
          <?php if ($canW): ?>
          <button class="btn btn-g btn-sm" onclick='editEvent(<?= json_encode($ev) ?>)'>✏️</button>
          <button class="btn btn-d btn-sm" onclick="delEvent(<?= $ev['id'] ?>)">🗑️</button>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($events)): ?>
      <div class="cb txt-c tmut" style="padding:40px">No events scheduled</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($canW): ?>
<!-- Add/Edit Event Modal -->
<div class="mo" id="moEvent">
  <div class="mo-box">
    <div class="mo-h"><div class="mo-t" id="evMoTitle">📆 Add Event</div><button class="mo-cl" onclick="closeM('moEvent')">✕</button></div>
    <div class="mo-b">
      <div class="fg"><label class="fl">Title *</label><input class="fc" id="evTitle" placeholder="Event title"></div>
      <div class="fgrid">
        <div class="fg"><label class="fl">Type</label>
          <select class="fc" id="evType">
            <option>Meeting</option><option>Holiday</option><option>Training</option><option>Conference</option><option>Other</option>
          </select>
        </div>
        <div class="fg"><label class="fl">Color</label>
          <input class="fc" id="evColor" type="color" value="#3b82f6" style="height:40px;cursor:pointer">
        </div>
        <div class="fg"><label class="fl">Start Date/Time *</label>
          <input class="fc" id="evStart" type="datetime-local" value="<?= date('Y-m-d\TH:i') ?>">
        </div>
        <div class="fg"><label class="fl">End Date/Time</label>
          <input class="fc" id="evEnd" type="datetime-local">
        </div>
      </div>
      <div class="fg"><label class="fl">Location</label><input class="fc" id="evLoc" placeholder="Office, Online, etc."></div>
      <div class="fg"><label class="fl">Description</label><textarea class="fc" id="evDesc" rows="3" placeholder="Details…"></textarea></div>
      <label class="flex aic gap2 tsm cursor-p"><input type="checkbox" id="evAllDay"> <span>All-day event</span></label>
    </div>
    <div class="mo-f">
      <input type="hidden" id="evId" value="0">
      <button class="btn btn-s" onclick="closeM('moEvent')">Cancel</button>
      <button class="btn btn-p" onclick="saveEvent()">💾 Save</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const EVENTS = <?= json_encode($events) ?>;
const TYPE_COLORS = <?= json_encode($typeColors) ?>;
let calYear = new Date().getFullYear();
let calMonth = new Date().getMonth();
let currentView = 'cal';
let filteredType = '';

function setView(v) {
  currentView = v;
  document.getElementById('calView').classList.toggle('hidden', v === 'list');
  document.getElementById('listView').classList.toggle('hidden', v === 'cal');
  document.getElementById('btnCalView').classList.toggle('btn-p', v==='cal');
  document.getElementById('btnCalView').classList.toggle('btn-s', v!=='cal');
  document.getElementById('btnListView').classList.toggle('btn-p', v==='list');
  document.getElementById('btnListView').classList.toggle('btn-s', v!=='list');
}

function filterEvType(type) {
  filteredType = type;
  document.querySelectorAll('[data-type]').forEach(el => {
    if (el.classList.contains('btn')) el.classList.toggle('btn-p', el.dataset.type === type);
    else el.style.display = (!type || el.dataset.type === type) ? '' : 'none';
  });
  renderCal();
}

function calNav(dir) {
  if (dir === 0) { calYear = new Date().getFullYear(); calMonth = new Date().getMonth(); }
  else { calMonth += dir; if (calMonth > 11) { calMonth=0; calYear++; } if (calMonth < 0) { calMonth=11; calYear--; } }
  renderCal();
}

function renderCal() {
  const grid = document.getElementById('calGrid');
  const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
  document.getElementById('calTitle').textContent = months[calMonth] + ' ' + calYear;

  const firstDay = new Date(calYear, calMonth, 1).getDay();
  const daysInMonth = new Date(calYear, calMonth+1, 0).getDate();
  const today = new Date();
  let html = '';

  // Empty cells
  for (let i=0; i<firstDay; i++) html += '<div style="min-height:70px"></div>';

  for (let d=1; d<=daysInMonth; d++) {
    const ds = `${calYear}-${String(calMonth+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
    const isToday = (today.getFullYear()===calYear && today.getMonth()===calMonth && today.getDate()===d);
    const dayEvs = EVENTS.filter(e => {
      const sd = e.start_date.substring(0,10);
      const ed = (e.end_date||e.start_date).substring(0,10);
      return ds >= sd && ds <= ed && (!filteredType || e.type === filteredType);
    });
    const dayNoStyle = isToday
      ? 'color:var(--acc);font-weight:700;background:var(--accs);width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center'
      : 'color:var(--tm)';
    html += `<div style="min-height:70px;background:var(--bg2);border:1px solid ${isToday?'var(--acc)':'var(--bd)'};border-radius:6px;padding:6px;transition:var(--tr)" onmouseover="this.style.borderColor='var(--bdl)'" onmouseout="this.style.borderColor='${isToday?'var(--acc)':'var(--bd)'}'">
      <div style="font-size:11px;margin-bottom:3px"><span style="${dayNoStyle}">${d}</span></div>
      ${dayEvs.slice(0,3).map(e => {
        const c = TYPE_COLORS[e.type] || '#9ca3b8';
        return `<div class="ev-chip" style="background:${c}22;color:${c};border:1px solid ${c}44" onclick='viewEvent(${JSON.stringify(e).replace(/'/g,"\\'")})'>${e.title}</div>`;
      }).join('')}
      ${dayEvs.length > 3 ? `<div style="font-size:9px;color:var(--tm);margin-top:2px">+${dayEvs.length-3} more</div>` : ''}
    </div>`;
  }
  grid.innerHTML = html;
}

function viewEvent(ev) {
  const c = TYPE_COLORS[ev.type] || '#9ca3b8';
  const sd = new Date(ev.start_date).toLocaleString('en-IN',{dateStyle:'medium',timeStyle:'short'});
  const ed = ev.end_date ? new Date(ev.end_date).toLocaleString('en-IN',{dateStyle:'medium',timeStyle:'short'}) : '';
  alert(`📆 ${ev.title}\n\nType: ${ev.type}\nStart: ${sd}${ed?'\nEnd: '+ed:''}\nLocation: ${ev.location||'N/A'}\n\n${ev.description||''}`);
}

<?php if ($canW): ?>
function editEvent(ev) {
  document.getElementById('evId').value = ev.id;
  document.getElementById('evTitle').value = ev.title;
  document.getElementById('evType').value = ev.type;
  document.getElementById('evColor').value = ev.color || '#3b82f6';
  document.getElementById('evStart').value = ev.start_date?.replace(' ','T').substring(0,16) || '';
  document.getElementById('evEnd').value   = ev.end_date?.replace(' ','T').substring(0,16) || '';
  document.getElementById('evLoc').value   = ev.location || '';
  document.getElementById('evDesc').value  = ev.description || '';
  document.getElementById('evAllDay').checked = !!ev.all_day;
  document.getElementById('evMoTitle').textContent = '✏️ Edit Event';
  openM('moEvent');
}
async function saveEvent() {
  const title = document.getElementById('evTitle').value.trim();
  const start = document.getElementById('evStart').value;
  if (!title || !start) { toast('Title and start date required','w'); return; }
  const id = parseInt(document.getElementById('evId').value) || 0;
  const res = await apiPost({action: id?'edit':'add', id, title,
    type: document.getElementById('evType').value,
    color: document.getElementById('evColor').value,
    start_date: start.replace('T',' '),
    end_date: document.getElementById('evEnd').value.replace('T',' ') || null,
    location: document.getElementById('evLoc').value,
    description: document.getElementById('evDesc').value,
    all_day: document.getElementById('evAllDay').checked ? 1 : 0
  });
  if (res.ok) { closeM('moEvent'); toast(id?'Event updated!':'Event added!'); location.reload(); }
  else toast(res.msg,'e');
}
async function delEvent(id) {
  if (!confirm('Delete this event?')) return;
  const res = await apiPost({action:'delete', id});
  if (res.ok) { toast('Deleted','w'); location.reload(); }
}
<?php endif; ?>

renderCal();
setView('cal');
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
