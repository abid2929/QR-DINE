<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/core.php';
session_name('tqr_kitchen'); session_start();

if (isset($_POST['pin'])) {
    if (hash_equals(S('kitchen_pin'), (string)$_POST['pin'])) { $_SESSION['k'] = 1; header('Location: ./'); exit; }
    $err = 'পিন ভুল';
}
if (isset($_GET['out'])) { session_destroy(); header('Location: ./'); exit; }
$in = !empty($_SESSION['k']);

if ($in && isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'set' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0); $to = (string)($_POST['to'] ?? '');
        if (in_array($to, ['cooking', 'ready', 'served'], true))
            db()->prepare("UPDATE orders SET status=?, updated_at=? WHERE id=? AND status IN ('new','cooking','ready')")->execute([$to, now(), $id]);
        if ($to === 'call_done') db()->prepare('UPDATE calls SET done=1 WHERE id=?')->execute([$id]);
        json_out(['ok' => true]);
    }
    $o = db()->query("SELECT o.id,o.name,o.items,o.note,o.status,o.updated_at,o.created_at,o.place,t.zone,t.name tbl FROM orders o LEFT JOIN tables t ON t.id=o.table_id
        WHERE o.status IN ('new','cooking','ready') ORDER BY o.id")->fetchAll();
    foreach ($o as &$r) { $r['items'] = order_items($r); $r['id'] = (int)$r['id']; }
    $c = db()->query('SELECT c.id,c.kind,c.created_at,c.place,t.zone,t.name tbl FROM calls c LEFT JOIN tables t ON t.id=c.table_id WHERE c.done=0 ORDER BY c.id')->fetchAll();
    $p = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pay_check'")->fetchColumn();
    json_out(['ok' => true, 'orders' => $o, 'calls' => $c, 'pay_check' => $p, 'now' => time()]);
}
?><!DOCTYPE html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>কিচেন · <?= h(S('name')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@600&text=%E0%A7%B3&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/admin.css?v=<?= APP_VER ?>">
</head><body class="kds">
<?php if (!$in): ?>
<form method="post" class="login"><div class="lg-in"><div class="lg-mark">👨‍🍳</div><h1>কিচেন স্ক্রিন</h1><p><?= h(S('name')) ?></p>
<?php if (!empty($err)): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<input name="pin" type="password" inputmode="numeric" placeholder="কিচেন পিন" autofocus><button class="btn ac">ঢুকুন</button></div></form>
<?php else: ?>
<header class="kh"><b>কিচেন · <?= h(S('name')) ?></b><span id="kClock"></span><span class="kpay" id="kPay" hidden></span>
<button class="btn sm ghost" id="snd">🔔 সাউন্ড চালু</button><a class="btn sm ghost" href="?out=1">বের হন</a></header>
<div class="kcalls" id="kCalls"></div>
<main class="kcols">
  <section><h2><i class="d new"></i>নতুন <span id="n-new"></span></h2><div id="c-new"></div></section>
  <section><h2><i class="d cooking"></i>রান্না হচ্ছে <span id="n-cooking"></span></h2><div id="c-cooking"></div></section>
  <section><h2><i class="d ready"></i>রেডি, পরিবেশন করুন <span id="n-ready"></span></h2><div id="c-ready"></div></section>
</main>
<script>
(() => {
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let seen = null, sound = false, actx;
const beep = () => { if (!sound) return; actx = actx || new AudioContext(); [0, .22, .44].forEach(t => { const o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = 880; o.connect(g); g.connect(actx.destination); g.gain.setValueAtTime(.25, actx.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, actx.currentTime + t + .18); o.start(actx.currentTime + t); o.stop(actx.currentTime + t + .2); }); };
$('#snd').onclick = () => { sound = !sound; $('#snd').textContent = sound ? '🔔 সাউন্ড চালু আছে' : '🔕 সাউন্ড বন্ধ'; if (sound) beep(); };
const ago = d => { const m = Math.max(0, Math.round((Date.now() - new Date(d.replace(' ', 'T') + '+06:00')) / 60000)); return m < 1 ? 'এইমাত্র' : String(m).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) + ' মিনিট'; };
const next = {new:['cooking','রান্না শুরু'], cooking:['ready','রেডি'], ready:['served','পরিবেশন হয়েছে']};
const KIND = {waiter:'🙋 ওয়েটার ডাকছে', water:'💧 পানি চাই', bill:'🧾 রসিদ চাই'};
async function load() {
  const r = await fetch('?ajax=list', {cache:'no-store'}).then(x => x.json()).catch(() => null); if (!r || !r.ok) return;
  const ids = r.orders.map(o => o.id).concat(r.calls.map(c => 'c' + c.id));
  if (seen && ids.some(i => !seen.includes(i))) beep();
  seen = ids;
  ['new', 'cooking', 'ready'].forEach(s => {
    const list = r.orders.filter(o => o.status === s);
    $('#n-' + s).textContent = list.length || '';
    $('#c-' + s).innerHTML = list.map(o => `<div class="tk ${s}"><div class="tk-h"><b>${o.zone === 'outside' ? '🌳 বাইরে' : esc(o.tbl)}</b><span>#${o.id} · ${ago(o.created_at)}</span></div>
      ${o.zone === 'outside' ? `<p class="tk-p">📍 ${esc(o.place || '')} · ${esc(o.name)}</p>` : ''}<ul>${o.items.map(i => `<li><b>${i.qty}×</b> ${esc(i.name)}</li>`).join('')}</ul>${o.note ? `<p class="tk-n">📝 ${esc(o.note)}</p>` : ''}
      <button class="btn full ${s === 'ready' ? 'ok' : 'ac'}" data-id="${o.id}" data-to="${next[s][0]}">${next[s][1]}</button></div>`).join('') || '<p class="none">কোনো অর্ডার নেই</p>';
  });
  $('#kCalls').innerHTML = r.calls.map(c => `<button class="call" data-call="${c.id}">${KIND[c.kind] || c.kind} · <b>${c.zone === 'outside' ? '🌳 বাইরে: ' + esc(c.place || '') : esc(c.tbl)}</b> <small>✓ শেষ</small></button>`).join('');
  $('#kPay').hidden = !r.pay_check; $('#kPay').textContent = r.pay_check + 'টি পেমেন্ট যাচাই বাকি (অ্যাডমিন)';
}
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-to]'), c = e.target.closest('[data-call]');
  if (!b && !c) return;
  const fd = new FormData(); fd.append('id', b ? b.dataset.id : c.dataset.call); fd.append('to', b ? b.dataset.to : 'call_done');
  (b || c).disabled = true;
  await fetch('?ajax=set', {method:'POST', body:fd}); load();
});
setInterval(() => $('#kClock').textContent = new Date().toLocaleTimeString('bn-BD', {hour:'2-digit', minute:'2-digit'}), 1000);
load(); setInterval(load, 5000);
})();
</script>
<?php endif; ?>
</body></html>
