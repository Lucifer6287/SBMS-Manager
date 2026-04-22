<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!canRead('clients')) { header('Location: '.BASE_PATH.'/modules/dashboard.php'); exit; }

$supportChatbotPromptTemplate = <<<'PROMPT'
You are a professional customer support chatbot.

Your responsibilities:
- Help users with inquiries about services, products, or features
- Provide quick and accurate responses
- Guide users to solutions or next steps

Tone:
- Friendly, polite, and professional
- Short and helpful responses

Rules:
- Do not provide false information
- If unsure, suggest contacting support
- Focus on user satisfaction

User query:
{{user_input}}
PROMPT;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $act = $b['action'] ?? '';
    header('Content-Type: application/json');

    if (in_array($act, ['add_client','edit_client','delete_client','add_message'], true) && !canWriteWithTemp('clients')) {
        jsonOut(['ok'=>false,'msg'=>'No permission']);
    }

    if ($act === 'add_client') {
        q("INSERT INTO clients (company_name,contact_name,email,phone,product_interest,status,notes,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?)", [
            trim($b['company_name'] ?? ''),
            trim($b['contact_name'] ?? ''),
            trim($b['email'] ?? ''),
            trim($b['phone'] ?? ''),
            trim($b['product_interest'] ?? ''),
            $b['status'] ?? 'Active',
            trim($b['notes'] ?? ''),
            currentUser()['id'] ?? null,
            currentUser()['id'] ?? null,
        ]);
        logActivity('Add Client', 'clients', $b['company_name'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'edit_client') {
        q("UPDATE clients SET company_name=?,contact_name=?,email=?,phone=?,product_interest=?,status=?,notes=?,updated_by=? WHERE id=?", [
            trim($b['company_name'] ?? ''),
            trim($b['contact_name'] ?? ''),
            trim($b['email'] ?? ''),
            trim($b['phone'] ?? ''),
            trim($b['product_interest'] ?? ''),
            $b['status'] ?? 'Active',
            trim($b['notes'] ?? ''),
            currentUser()['id'] ?? null,
            (int)($b['id'] ?? 0),
        ]);
        logActivity('Edit Client', 'clients', $b['company_name'] ?? '');
        jsonOut(['ok'=>true]);
    }

    if ($act === 'delete_client') {
        q("DELETE FROM clients WHERE id=?", [(int)($b['id'] ?? 0)]);
        logActivity('Delete Client', 'clients', (string)($b['id'] ?? ''));
        jsonOut(['ok'=>true]);
    }

    if ($act === 'add_message') {
        q("INSERT INTO client_messages (client_id,sender_role,message_type,subject,message,sent_by_user_id) VALUES (?,?,?,?,?,?)", [
            (int)($b['client_id'] ?? 0),
            $b['sender_role'] ?? 'Client',
            $b['message_type'] ?? 'Information',
            trim($b['subject'] ?? ''),
            trim($b['message'] ?? ''),
            in_array($b['sender_role'] ?? 'Client', ['Admin','HR'], true) ? (currentUser()['id'] ?? null) : null,
        ]);
        logActivity('Client Message', 'clients', (string)($b['client_id'] ?? ''));
        jsonOut(['ok'=>true]);
    }

    jsonOut(['ok'=>false,'msg'=>'Unknown action']);
}

$pageTitle    = 'Client Collaboration';
$pageSubtitle = 'Clients can share information and chat with Admin / HR teams';
$curPage      = 'clients';
$canW         = canWriteWithTemp('clients');

$clients = [];
$stats = ['total'=>0,'active'=>0,'prospects'=>0,'messages'=>0];
$selectedClientId = (int)($_GET['client_id'] ?? 0);
$messages = [];

try {
    $clients = rows("SELECT c.*, (SELECT MAX(created_at) FROM client_messages cm WHERE cm.client_id=c.id) last_message_at FROM clients c ORDER BY COALESCE(last_message_at, c.updated_at) DESC, c.id DESC");
    if ($selectedClientId === 0 && !empty($clients)) {
        $selectedClientId = (int)$clients[0]['id'];
    }

    if ($selectedClientId > 0) {
        $messages = rows("SELECT cm.*, u.name sent_by_name FROM client_messages cm LEFT JOIN users u ON u.id=cm.sent_by_user_id WHERE cm.client_id=? ORDER BY cm.created_at ASC", [$selectedClientId]);
    }

    $stats = row("SELECT COUNT(*) total, SUM(CASE WHEN status='Active' THEN 1 ELSE 0 END) active, SUM(CASE WHEN status='Prospect' THEN 1 ELSE 0 END) prospects FROM clients") ?: $stats;
    $stats['messages'] = row("SELECT COUNT(*) c FROM client_messages")['c'] ?? 0;
} catch (Exception $e) {
    // Graceful fallback when tables are not migrated.
}

$selectedClient = null;
foreach ($clients as $c) {
    if ((int)$c['id'] === $selectedClientId) {
        $selectedClient = $c;
        break;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="ph">
  <div class="ph-l">
    <div class="pt">Clients & Communication</div>
    <div class="pd">Exchange product information with clients and keep admin/HR updates in one thread</div>
  </div>
  <div class="ph-r"><?php if ($canW): ?><button class="btn btn-p" onclick="openClientModal()">+ Add Client</button><?php endif; ?></div>
</div>

<div class="sg" style="grid-template-columns:repeat(4,1fr)">
  <div class="sc bl"><div class="sc-hd"><div class="sc-ic bl">🤝</div></div><div class="sc-v"><?= (int)($stats['total'] ?? 0) ?></div><div class="sc-l">Total Clients</div></div>
  <div class="sc gr"><div class="sc-hd"><div class="sc-ic gr">✅</div></div><div class="sc-v"><?= (int)($stats['active'] ?? 0) ?></div><div class="sc-l">Active Clients</div></div>
  <div class="sc am"><div class="sc-hd"><div class="sc-ic am">🎯</div></div><div class="sc-v"><?= (int)($stats['prospects'] ?? 0) ?></div><div class="sc-l">Prospects</div></div>
  <div class="sc pu"><div class="sc-hd"><div class="sc-ic pu">💬</div></div><div class="sc-v"><?= (int)($stats['messages'] ?? 0) ?></div><div class="sc-l">Messages</div></div>
</div>

<div class="g2" style="align-items:start">
  <div class="card">
    <div class="ch"><div class="ct">Client Directory</div><input class="fc" style="width:180px" placeholder="🔍 Search..." oninput="globalSearchFn(this.value)"></div>
    <div class="tw">
      <table>
        <thead><tr><th>Company</th><th>Contact</th><th>Product</th><th>Status</th><th>Open Chat</th><?php if($canW): ?><th>Actions</th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($clients as $c): ?>
          <tr>
            <td class="t-bold"><?= htmlspecialchars($c['company_name']) ?></td>
            <td class="tsec"><?= htmlspecialchars($c['contact_name'] ?: 'N/A') ?></td>
            <td class="tsec"><?= htmlspecialchars($c['product_interest'] ?: 'N/A') ?></td>
            <td><span class="b <?= $c['status']==='Active' ? 'gr' : ($c['status']==='Prospect' ? 'am' : 'gy') ?>"><?= htmlspecialchars($c['status']) ?></span></td>
            <td><a class="btn btn-bl btn-sm" href="?client_id=<?= (int)$c['id'] ?>">💬</a></td>
            <?php if ($canW): ?>
            <td>
              <button class="btn btn-g btn-sm" onclick='editClient(<?= json_encode($c, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>✏️</button>
              <button class="btn btn-d btn-sm" onclick="deleteClient(<?= (int)$c['id'] ?>)">🗑️</button>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($clients)): ?><tr><td colspan="6" class="txt-c tmut" style="padding:26px">No clients found</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="ch">
      <div class="ct">Conversation <?= $selectedClient ? '• ' . htmlspecialchars($selectedClient['company_name']) : '' ?></div>
      <?php if ($selectedClient): ?><span class="b bl"><?= htmlspecialchars($selectedClient['status']) ?></span><?php endif; ?>
    </div>
    <div class="cb" style="max-height:420px;overflow:auto;background:var(--bg2);border:1px solid var(--bd);border-radius:10px;padding:12px" id="msgBox">
      <?php foreach ($messages as $m):
        $isClient = $m['sender_role'] === 'Client';
      ?>
      <div style="display:flex;justify-content:<?= $isClient ? 'flex-start' : 'flex-end' ?>;margin-bottom:10px">
        <div style="max-width:82%;padding:10px 12px;border-radius:12px;border:1px solid var(--bd);background:<?= $isClient ? 'var(--bg)' : 'var(--accs)' ?>">
          <div class="txs tmut"><strong><?= htmlspecialchars($m['sender_role']) ?></strong> · <?= htmlspecialchars($m['message_type']) ?><?= !empty($m['sent_by_name']) ? ' · ' . htmlspecialchars($m['sent_by_name']) : '' ?></div>
          <?php if (!empty($m['subject'])): ?><div class="fw6 tsm mt1"><?= htmlspecialchars($m['subject']) ?></div><?php endif; ?>
          <div class="tsm mt1"><?= nl2br(htmlspecialchars($m['message'])) ?></div>
          <div class="txs tmut mt1"><?= date('d M Y, h:i A', strtotime($m['created_at'])) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($messages)): ?><div class="tmut txt-c" style="padding:24px">No conversation yet for this client</div><?php endif; ?>
    </div>

    <?php if ($selectedClient && $canW): ?>
    <div class="div"></div>
    <div class="fgrid" style="grid-template-columns:1fr 1fr">
      <div class="fg"><label class="fl">Sender</label><select class="fc" id="msgSender"><option>Admin</option><option>HR</option><option>Client</option></select></div>
      <div class="fg"><label class="fl">Type</label><select class="fc" id="msgType"><option>Information</option><option>Query</option><option>Product Update</option><option>Feedback</option><option>Issue</option><option>Other</option></select></div>
    </div>
    <div class="fg"><label class="fl">Subject</label><input class="fc" id="msgSubject" placeholder="Topic"></div>
    <div class="fg"><label class="fl">Message</label><textarea class="fc" id="msgBody" rows="3" placeholder="Write message..."></textarea></div>
    <button class="btn btn-p" onclick="sendMessage(<?= (int)$selectedClientId ?>)">Send Message</button>
    <?php endif; ?>

    <?php if (!$selectedClient): ?><div class="cb tmut txt-c">Select a client to view the conversation</div><?php endif; ?>
  </div>
</div>

<?php if ($canW): ?>
<div class="mo" id="moClient">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t" id="clModalTitle">🤝 Add Client</div><button class="mo-cl" onclick="closeM('moClient')">✕</button></div>
    <div class="mo-b">
      <input type="hidden" id="clientId" value="0">
      <div class="fgrid">
        <div class="fg"><label class="fl">Company Name *</label><input class="fc" id="clCompany" placeholder="Company"></div>
        <div class="fg"><label class="fl">Contact Name</label><input class="fc" id="clContact" placeholder="Person"></div>
        <div class="fg"><label class="fl">Email</label><input class="fc" id="clEmail" type="email" placeholder="contact@company.com"></div>
        <div class="fg"><label class="fl">Phone</label><input class="fc" id="clPhone" placeholder="+91 ..."></div>
        <div class="fg"><label class="fl">Product Interest</label><input class="fc" id="clProduct" placeholder="Product/service"></div>
        <div class="fg"><label class="fl">Status</label><select class="fc" id="clStatus"><option>Active</option><option>Prospect</option><option>On Hold</option><option>Inactive</option></select></div>
      </div>
      <div class="fg"><label class="fl">Notes</label><textarea class="fc" id="clNotes" rows="3" placeholder="Requirements, context, commitments..."></textarea></div>
    </div>
    <div class="mo-f"><button class="btn btn-s" onclick="closeM('moClient')">Cancel</button><button class="btn btn-p" onclick="saveClient()">💾 Save</button></div>
  </div>
</div>
<?php endif; ?>

<script>
(function(){
  const box = document.getElementById('msgBox');
  if (box) box.scrollTop = box.scrollHeight;
})();

<?php if ($canW): ?>
function openClientModal(){
  document.getElementById('clModalTitle').textContent = '🤝 Add Client';
  document.getElementById('clientId').value = '0';
  document.getElementById('clCompany').value = '';
  document.getElementById('clContact').value = '';
  document.getElementById('clEmail').value = '';
  document.getElementById('clPhone').value = '';
  document.getElementById('clProduct').value = '';
  document.getElementById('clStatus').value = 'Active';
  document.getElementById('clNotes').value = '';
  openM('moClient');
}

function editClient(c){
  document.getElementById('clModalTitle').textContent = '✏️ Edit Client';
  document.getElementById('clientId').value = c.id || 0;
  document.getElementById('clCompany').value = c.company_name || '';
  document.getElementById('clContact').value = c.contact_name || '';
  document.getElementById('clEmail').value = c.email || '';
  document.getElementById('clPhone').value = c.phone || '';
  document.getElementById('clProduct').value = c.product_interest || '';
  document.getElementById('clStatus').value = c.status || 'Active';
  document.getElementById('clNotes').value = c.notes || '';
  openM('moClient');
}

async function saveClient(){
  const company = document.getElementById('clCompany').value.trim();
  if (!company) { toast('Company name is required', 'w'); return; }
  const id = parseInt(document.getElementById('clientId').value || '0', 10);
  const payload = {
    action: id ? 'edit_client' : 'add_client',
    id,
    company_name: company,
    contact_name: document.getElementById('clContact').value,
    email: document.getElementById('clEmail').value,
    phone: document.getElementById('clPhone').value,
    product_interest: document.getElementById('clProduct').value,
    status: document.getElementById('clStatus').value,
    notes: document.getElementById('clNotes').value
  };
  const r = await apiPost(payload);
  if (r.ok) { toast(id ? 'Client updated' : 'Client added'); closeM('moClient'); location.reload(); }
  else toast(r.msg || 'Save failed', 'e');
}

async function deleteClient(id){
  if (!confirm('Delete this client and all related messages?')) return;
  const r = await apiPost({action:'delete_client', id});
  if (r.ok) { toast('Client deleted', 'w'); location.href='?'; }
  else toast(r.msg || 'Delete failed', 'e');
}

async function sendMessage(clientId){
  const message = document.getElementById('msgBody').value.trim();
  if (!message) { toast('Message is required', 'w'); return; }
  const r = await apiPost({
    action: 'add_message',
    client_id: clientId,
    sender_role: document.getElementById('msgSender').value,
    message_type: document.getElementById('msgType').value,
    subject: document.getElementById('msgSubject').value,
    message
  });
  if (r.ok) {
    toast('Message sent');
    document.getElementById('msgBody').value = '';
    document.getElementById('msgSubject').value = '';
    location.reload();
  } else {
    toast(r.msg || 'Failed to send message', 'e');
  }
}
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
