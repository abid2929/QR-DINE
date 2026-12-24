<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/core.php';
session_name('tqr_counter'); session_start();

if (isset($_POST['pin'])) {
    usleep(300000);
    if (hash_equals(S('counter_pin', '4321'), (string)$_POST['pin'])) { session_regenerate_id(true); $_SESSION['c'] = 1; header('Location: ./'); exit; }
    $err = 'পিন ভুল';
}
if (isset($_GET['out'])) { session_destroy(); header('Location: ./'); exit; }
$in = !empty($_SESSION['c']);

if ($in && isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'set' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0); $to = (string)($_POST['to'] ?? ''); $msg = '';
        if ($to === 'approve') {
            $st = db()->prepare("SELECT * FROM orders WHERE id=? AND status='pay_check'"); $st->execute([$id]); $o = $st->fetch();
            if ($o) { db()->prepare("UPDATE orders SET status='new', updated_at=? WHERE id=?")->execute([now(), $id]);
                $l = loyalty_visit($o['phone'], $o['name'], $o['email']); $msg = "#{$id} কিচেনে গেছে" . (!empty($l['earned']) ? ' · এই কাস্টমার আজ ফ্রি আইসক্রিম পেলেন' : ''); }
        } elseif ($to === 'reject') {
            $st = db()->prepare("SELECT * FROM orders WHERE id=? AND status='pay_check'"); $st->execute([$id]); $o = $st->fetch();
            if ($o) { db()->prepare("UPDATE orders SET status='rejected', reject_reason=?, updated_at=? WHERE id=?")->execute([mb_substr((string)($_POST['why'] ?? ''), 0, 120) ?: 'পেমেন্ট পাওয়া যায়নি', now(), $id]);
                if ($o['reward_used']) db()->prepare('UPDATE customers SET rewards_used=MAX(0,rewards_used-1) WHERE phone=?')->execute([$o['phone']]); $msg = "#{$id} বাতিল"; }
        } elseif ($to === 'served') {
            db()->prepare("UPDATE orders SET status='served', updated_at=? WHERE id=? AND status='ready'")->execute([now(), $id]); $msg = "#{$id} দেওয়া হয়েছে";
        } elseif ($to === 'call_done') db()->prepare('UPDATE calls SET done=1 WHERE id=?')->execute([$id]);
        json_out(['ok' => true, 'msg' => $msg]);
    }
    $q = fn($w) => db()->query("SELECT o.id,o.name,o.phone,o.items,o.total,o.fee,o.pay_method,o.pay_sender,o.trxid,o.proof,o.status,o.created_at,o.place,t.zone,t.name tbl FROM orders o LEFT JOIN tables t ON t.id=o.table_id WHERE $w ORDER BY o.id")->fetchAll();
    $fix = function (array $rows) { foreach ($rows as &$r) { $r['items'] = order_items($r); $r['id'] = (int)$r['id']; $r['total'] = (int)$r['total']; } return $rows; };
    $c = db()->query('SELECT c.id,c.kind,c.created_at,c.place,t.zone,t.name tbl FROM calls c LEFT JOIN tables t ON t.id=c.table_id WHERE c.done=0 ORDER BY c.id')->fetchAll();
    $day = date('Y-m-d');
    $st = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(total),0) s FROM orders WHERE day=? AND status NOT IN ('pay_check','rejected')"); $st->execute([$day]); $t = $st->fetch();
    json_out(['ok' => true, 'pay' => $fix($q("o.status='pay_check'")), 'kitchen' => $fix($q("o.status IN ('new','cooking')")), 'ready' => $fix($q("o.status='ready'")),
        'calls' => $c, 'today' => ['n' => (int)$t['n'], 's' => (int)$t['s']]]);
}
?><!DOCTYPE html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>কাউন্টার · <?= h(S('name')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@600&text=%E0%A7%B3&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/admin.css?v=<?= APP_VER ?>">
</head><body class="cnt">
<?php if (!$in): ?>
<form method="post" class="login"><div class="lg-in"><?php if (S('logo')): ?><img class="lg-logo" src="../<?= h(S('logo')) ?>" alt=""><?php endif; ?><h1>কাউন্টার</h1><p><?= h(S('name')) ?></p>
<?php if (!empty($err)): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<input name="pin" type="password" inputmode="numeric" placeholder="কাউন্টার পিন" autofocus><button class="btn ac">ঢুকুন</button></div></form>
<?php else: ?>
<header class="kh"><b>কাউন্টার · <?= h(S('name')) ?></b><span id="kClock"></span><span class="ct-today" id="today"></span>
<button class="btn sm ghost" id="snd">সাউন্ড চালু করুন</button><a class="btn sm ghost" href="?out=1">বের হন</a></header>
<div class="kcalls" id="kCalls"></div>
<main class="ccols">
  <section class="c-pay"><h2><i class="d pay"></i>পেমেন্ট চেক করুন <span id="n-pay"></span></h2><div id="c-pay"></div></section>
  <section><h2><i class="d ready"></i>রেডি, টেবিলে দিন <span id="n-ready"></span></h2><div id="c-ready"></div>
    <h2 class="sub"><i class="d cooking"></i>কিচেনে আছে <span id="n-kitchen"></span></h2><div id="c-kitchen"></div></section>
</main>
<div class="ct-toast" id="toast" hidden></div>
<script>
(() => {
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const bn = n => String(n).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]);
const tk = n => '৳' + Number(n).toLocaleString('en-IN');
let seen = null, sound = false, actx;
const beep = () => { if (!sound) return; actx = actx || new AudioContext(); [0, .2].forEach(t => { const o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = 740; o.connect(g); g.connect(actx.destination); g.gain.setValueAtTime(.25, actx.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, actx.currentTime + t + .16); o.start(actx.currentTime + t); o.stop(actx.currentTime + t + .18); }); };
$('#snd').onclick = () => { sound = !sound; $('#snd').textContent = sound ? 'সাউন্ড চালু আছে' : 'সাউন্ড বন্ধ'; if (sound) beep(); };
const ago = d => { const m = Math.max(0, Math.round((Date.now() - new Date(d.replace(' ', 'T') + '+06:00')) / 60000)); return m < 1 ? 'এইমাত্র' : bn(m) + ' মিনিট আগে'; };
const where = o => o.zone === 'outside' ? 'বাইরে' + (o.place ? ' · ' + esc(o.place) : '') : esc(o.tbl);
const PM = {bkash:'bKash', nagad:'Nagad', bank:'Bank', cash:'Cash'};
const KIND = {waiter:'ওয়েটার ডাকছে', water:'পানি চাই', bill:'বিল চাই'};
const items = o => `<ul>${o.items.map(i => `<li><b>${i.qty}×</b> ${esc(i.name)}</li>`).join('')}</ul>`;
function toast(t) { const e = $('#toast'); e.textContent = t; e.hidden = false; clearTimeout(e._t); e._t = setTimeout(() => e.hidden = true, 3000); }
async function load() {
  const r = await fetch('?ajax=list', {cache:'no-store'}).then(x => x.json()).catch(() => null); if (!r || !r.ok) return;
  const ids = r.pay.map(o => o.id).concat(r.ready.map(o => 'r' + o.id), r.calls.map(c => 'c' + c.id));
  if (seen && ids.some(i => !seen.includes(i))) beep(); seen = ids;
  $('#today').textContent = 'আজ ' + bn(r.today.n) + 'টি অর্ডার · ' + tk(r.today.s);
  $('#n-pay').textContent = r.pay.length || ''; $('#n-ready').textContent = r.ready.length || ''; $('#n-kitchen').textContent = r.kitchen.length || '';
  $('#c-pay').innerHTML = r.pay.map(o => `<div class="pc ${o.pay_method}"><div class="pc-h"><b>${where(o)}</b><span>#${o.id} · ${ago(o.created_at)}</span></div>
    <div class="pc-who">${esc(o.name)} · <a href="tel:${esc(o.phone)}">${esc(o.phone)}</a></div>
    <div class="pc-amt"><span class="pm pm-${o.pay_method}">${PM[o.pay_method] || ''}</span><b>${tk(o.total)}</b></div>
    ${o.pay_method === 'cash' ? '<div class="pc-pf">কাউন্টারে ক্যাশ নিন</div>' : `<div class="pc-pf">${o.pay_sender ? `যে নম্বর থেকে <b>${esc(o.pay_sender)}</b>` : ''}${o.trxid ? `<br>TrxID <b class="trx">${esc(o.trxid)}</b>` : ''}</div>${o.proof ? `<a class="pc-img" href="../${esc(o.proof)}" target="_blank"><img src="../${esc(o.proof)}" alt=""></a>` : ''}`}
    ${items(o)}
    <div class="pc-act"><button class="btn ok" data-id="${o.id}" data-to="approve">${o.pay_method === 'cash' ? 'ক্যাশ পেয়েছি, কিচেনে পাঠান' : 'টাকা পেয়েছি, কিচেনে পাঠান'}</button><button class="btn ghost danger" data-id="${o.id}" data-to="reject">বাতিল</button></div></div>`).join('') || '<p class="none">কোনো পেমেন্ট বাকি নেই</p>';
  $('#c-ready').innerHTML = r.ready.map(o => `<div class="tk ready"><div class="tk-h"><b>${where(o)}</b><span>#${o.id} · ${esc(o.name)}</span></div>${items(o)}<button class="btn full ok" data-id="${o.id}" data-to="served">দেওয়া হয়েছে</button></div>`).join('') || '<p class="none">কিছু রেডি নেই</p>';
  $('#c-kitchen').innerHTML = r.kitchen.map(o => `<div class="kl"><b>${where(o)}</b> #${o.id} <span class="st ${o.status}">${o.status === 'new' ? 'অপেক্ষায়' : 'রান্না হচ্ছে'}</span></div>`).join('') || '<p class="none">কোনো অর্ডার নেই</p>';
  $('#kCalls').innerHTML = r.calls.map(c => `<button class="call" data-call="${c.id}">${KIND[c.kind] || esc(c.kind)} · <b>${c.zone === 'outside' ? 'বাইরে: ' + esc(c.place || '') : esc(c.tbl)}</b> <small>শেষ</small></button>`).join('');
}
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-to]'), c = e.target.closest('[data-call]');
  if (!b && !c) return;
  const fd = new FormData(); fd.append('id', b ? b.dataset.id : c.dataset.call); fd.append('to', b ? b.dataset.to : 'call_done');
  if (b && b.dataset.to === 'reject') { const w = prompt('বাতিলের কারণ', 'পেমেন্ট পাওয়া যায়নি'); if (w === null) return; fd.append('why', w); }
  (b || c).disabled = true;
  const r = await fetch('?ajax=set', {method:'POST', body:fd}).then(x => x.json()).catch(() => null);
  if (r && r.msg) toast(r.msg); load();
});
setInterval(() => $('#kClock').textContent = new Date().toLocaleTimeString('bn-BD', {hour:'2-digit', minute:'2-digit'}), 1000);
load(); setInterval(load, 4000);
})();
</script>
<?php endif; ?>
</body></html>
