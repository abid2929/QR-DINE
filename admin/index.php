<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/core.php';
session_name('tqr_admin'); session_start();

/* ---------- auth ---------- */
if (isset($_GET['out'])) { session_destroy(); header('Location: ./'); exit; }
if (isset($_POST['login'])) {
    usleep(300000);
    if (password_verify((string)$_POST['pass'], S('admin_pass'))) { session_regenerate_id(true); $_SESSION['a'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); header('Location: ./'); exit; }
    $loginErr = 'পাসওয়ার্ড ভুল';
}
$authed = !empty($_SESSION['a']);
if (!$authed && DEMO) { $_SESSION['a'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); $authed = true; }
if (!$authed) { login_page($loginErr ?? ''); exit; }
$CSRF = $_SESSION['csrf'];
if (S('site_url') !== base_url()) S_set('site_url', base_url());
try { daily_check(); } catch (Throwable $e) {}

$p = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'home')) ?: 'home';
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
if ($p === 'customers' && isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="customers-' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Name', 'Phone', 'Email', 'Member since', 'Last visit', 'Visits', 'Streak', 'Rewards earned', 'Rewards used']);
    foreach (db()->query('SELECT * FROM customers ORDER BY created_at') as $c) fputcsv($f, [$c['name'], $c['phone'], $c['email'], $c['created_at'], $c['last_day'], $c['visits'], live_streak($c), $c['rewards_earned'], $c['rewards_used']]);
    exit;
}
function back(string $msg, string $to = ''): never { $_SESSION['flash'] = $msg; header('Location: ' . ($to ?: $_SERVER['REQUEST_URI'])); exit; }
function csrf_ok(): void { if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Session expired. Reload.'); } }
function tok(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }

/* ---------- order actions ---------- */
function approve(int $id): string {
    $st = db()->prepare("SELECT * FROM orders WHERE id=? AND status='pay_check'"); $st->execute([$id]); $o = $st->fetch();
    if (!$o) return 'অর্ডারটি আগেই যাচাই হয়েছে';
    db()->prepare("UPDATE orders SET status='new', updated_at=? WHERE id=?")->execute([now(), $id]);
    $l = loyalty_visit($o['phone'], $o['name'], $o['email']);
    return "অর্ডার #{$id} কনফার্ম, কিচেনে গেছে।" . (!empty($l['earned']) ? ' 🎁 এই কাস্টমার আজ পুরস্কার পেলেন!' : '');
}
function reject(int $id, string $why): string {
    $st = db()->prepare("SELECT * FROM orders WHERE id=? AND status IN ('pay_check','new')"); $st->execute([$id]); $o = $st->fetch();
    if (!$o) return 'বাতিল করা যায়নি';
    db()->prepare("UPDATE orders SET status='rejected', reject_reason=?, updated_at=? WHERE id=?")->execute([$why ?: 'পেমেন্ট পাওয়া যায়নি', now(), $id]);
    if ($o['reward_used']) db()->prepare('UPDATE customers SET rewards_used=MAX(0,rewards_used-1) WHERE phone=?')->execute([$o['phone']]);
    return "অর্ডার #{$id} বাতিল হয়েছে";
}

/* ---------- ajax ---------- */
if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'badge') {
        json_out(['pay' => (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pay_check'")->fetchColumn(),
                  'calls' => (int)db()->query('SELECT COUNT(*) FROM calls WHERE done=0')->fetchColumn(),
                  'last' => (int)db()->query('SELECT COALESCE(MAX(id),0) FROM orders')->fetchColumn()]);
    }
    if ($_GET['ajax'] === 'pending') { pending_list(); exit; }
}

/* ---------- POST handlers ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $do = (string)($_POST['do'] ?? '');
    switch ($do) {
    case 'approve': back(approve((int)$_POST['id']));
    case 'reject': back(reject((int)$_POST['id'], trim((string)($_POST['why'] ?? ''))));
    case 'served': db()->prepare("UPDATE orders SET status='served',updated_at=? WHERE id=?")->execute([now(), (int)$_POST['id']]); back('পরিবেশন হয়েছে');
    case 'call_done': db()->prepare('UPDATE calls SET done=1 WHERE id=?')->execute([(int)$_POST['id']]); back('ঠিক আছে');

    case 'cat_add': db()->prepare('INSERT INTO categories(name,sort) VALUES(?,?)')->execute([trim($_POST['name']), (int)$_POST['sort']]); back('ক্যাটাগরি যোগ হয়েছে');
    case 'cat_save': db()->prepare('UPDATE categories SET name=?, sort=? WHERE id=?')->execute([trim($_POST['name']), (int)$_POST['sort'], (int)$_POST['id']]); back('সেভ হয়েছে');
    case 'cat_del':
        $n = db()->prepare('SELECT COUNT(*) FROM items WHERE cat_id=?'); $n->execute([(int)$_POST['id']]);
        if ($n->fetchColumn()) back('এই ক্যাটাগরিতে খাবার আছে, আগে সেগুলো সরান');
        db()->prepare('DELETE FROM categories WHERE id=?')->execute([(int)$_POST['id']]); back('মুছে ফেলা হয়েছে');

    case 'item_save':
        $id = (int)($_POST['id'] ?? 0);
        $img = (string)($_POST['old_img'] ?? '');
        $up = save_upload('photo', 'menu');
        if ($up) $img = $up;
        $vals = [(int)$_POST['cat_id'], trim($_POST['name']), trim($_POST['descr']), max(0, (int)$_POST['price']), $img,
                 isset($_POST['available']) ? 1 : 0, isset($_POST['popular']) ? 1 : 0, (int)$_POST['sort']];
        if ($id) { $vals[] = $id; db()->prepare('UPDATE items SET cat_id=?,name=?,descr=?,price=?,img=?,available=?,popular=?,sort=? WHERE id=?')->execute($vals); }
        else db()->prepare('INSERT INTO items(cat_id,name,descr,price,img,available,popular,sort) VALUES(?,?,?,?,?,?,?,?)')->execute($vals);
        back('খাবার সেভ হয়েছে', './?p=menu');
    case 'item_toggle': db()->prepare('UPDATE items SET available=1-available WHERE id=?')->execute([(int)$_POST['id']]); back('আপডেট হয়েছে');
    case 'item_del': db()->prepare('DELETE FROM items WHERE id=?')->execute([(int)$_POST['id']]); back('মুছে ফেলা হয়েছে', './?p=menu');

    case 'table_add':
        $n = max(1, min(50, (int)($_POST['count'] ?? 1)));
        $zone = ($_POST['zone'] ?? '') === 'outside' ? 'outside' : 'inside';
        $q = db()->prepare('SELECT COUNT(*) FROM tables WHERE zone=?'); $q->execute([$zone]); $max = (int)$q->fetchColumn();
        for ($i = 1; $i <= $n; $i++) db()->prepare('INSERT INTO tables(name,token,zone) VALUES(?,?,?)')->execute([($zone === 'outside' ? 'Outside · Point ' : 'Table ') . ($max + $i), new_token(), $zone]);
        back($zone === 'outside' ? "বাইরের {$n}টি পয়েন্ট যোগ হয়েছে" : "{$n}টি টেবিল যোগ হয়েছে");
    case 'table_save': db()->prepare('UPDATE tables SET name=?, active=? WHERE id=?')->execute([trim($_POST['name']), isset($_POST['active']) ? 1 : 0, (int)$_POST['id']]); back('সেভ হয়েছে');
    case 'table_newqr': db()->prepare('UPDATE tables SET token=? WHERE id=?')->execute([new_token(), (int)$_POST['id']]); back('নতুন QR তৈরি হয়েছে। পুরনো QR আর কাজ করবে না, নতুনটা প্রিন্ট করুন।');
    case 'table_del': db()->prepare('DELETE FROM tables WHERE id=?')->execute([(int)$_POST['id']]); back('টেবিল মুছে ফেলা হয়েছে');

    case 'settings':
        $keys = ['name','tagline','phone','address','wifi_name','wifi_pass','kitchen_pin','counter_pin','theme',
                 'bkash_no','bkash_type','bkash_name','nagad_name','nagad_no','nagad_type','bank_info','bank_acc','loyal_days','loyal_reward','loyal_item','email_from','ai_key','ai_model','friday_subject','friday_body','friday_hour','popup_kick','popup_title','popup_text','popup_btn','popup_search','popup_until','prep_base','prep_per','bkash_fee','nagad_fee'];
        foreach ($keys as $k) if (isset($_POST[$k])) S_set($k, trim((string)$_POST[$k]));
        foreach (($_POST['checks'] ?? '') ? explode(',', $_POST['checks']) : [] as $k) S_set($k, isset($_POST[$k]) ? '1' : '0');
        if ($l = save_upload('logo', 'logo')) S_set('logo', $l);
        foreach (['bkash', 'nagad', 'bank'] as $pk) {
            if ($l = save_upload($pk . '_qr', $pk . '-qr', 1400)) S_set($pk . '_qr', $l);
            if (!empty($_POST[$pk . '_qr_remove'])) S_set($pk . '_qr', '');
        }
        if (!empty($_POST['logo_remove'])) S_set('logo', '');
        if ($l = save_upload('popup_img_f', 'offer')) S_set('popup_img', $l);
        if ($l = save_upload('popup_banner_f', 'banner', 1200)) S_set('popup_banner', $l);
        if (!empty($_POST['popup_banner_remove'])) S_set('popup_banner', '');
        if (!DEMO && ($np = (string)($_POST['new_pass'] ?? '')) !== '') {
            if (strlen($np) < 6) back('নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষর দিন');
            S_set('admin_pass', password_hash($np, PASSWORD_DEFAULT));
        }
        back('সেটিং সেভ হয়েছে');
    case 'remind_now': $n = daily_check(true); back("রিমাইন্ডার চেক হয়েছে, {$n}টি ইমেইল গেছে");
    case 'friday_now': $n = friday_run(true); back("শুক্রবারের মেসেজ {$n} জনকে গেছে (একবারে ৪০ জন করে যায়, বাকি থাকলে আবার চাপুন)");
    case 'mail_test':
        $to = trim((string)($_POST['to'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) back('সঠিক ইমেইল দিন');
        $ok = send_reminder(['phone' => 'test', 'name' => 'টেস্ট', 'email' => $to, 'streak' => 4], (int)S('loyal_days', '7'));
        back($ok ? "টেস্ট ইমেইল {$to}-এ পাঠানো হয়েছে, ইনবক্স/স্প্যাম দেখুন" : 'ইমেইল যায়নি: হোস্টিংয়ে mail চালু আছে কিনা দেখুন');
    case 'review_ok': db()->prepare('UPDATE reviews SET approved=1-approved WHERE id=?')->execute([(int)$_POST['id']]); back('আপডেট হয়েছে');
    case 'review_del': db()->prepare('DELETE FROM reviews WHERE id=?')->execute([(int)$_POST['id']]); back('মুছে ফেলা হয়েছে');
    case 'gift_add': db()->prepare('UPDATE customers SET rewards_earned=rewards_earned+1 WHERE phone=?')->execute([clean_phone($_POST['phone'])]); back('একটি পুরস্কার যোগ হয়েছে');
    }
    back('');
}

function save_upload(string $field, string $prefix, int $max = 900): string {
    if (empty($_FILES[$field]['tmp_name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return '';
    $info = @getimagesize($_FILES[$field]['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
    if (!$ext || $_FILES[$field]['size'] > 8 * 1024 * 1024) back('শুধু JPG / PNG / WEBP ছবি দিন (৮MB এর কম)');
    $name = $prefix . '-' . date('ymdHis') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $dest = ROOT . '/uploads/' . $name;
    // resize to max 900px and save as webp when GD is available
    if (function_exists('imagewebp')) {
        $src = match ($ext) { 'jpg' => @imagecreatefromjpeg($_FILES[$field]['tmp_name']), 'png' => @imagecreatefrompng($_FILES[$field]['tmp_name']), default => @imagecreatefromwebp($_FILES[$field]['tmp_name']) };
        if ($src) {
            [$w, $hh] = [imagesx($src), imagesy($src)]; $sc = min(1, $max / max($w, $hh));
            $dst = imagecreatetruecolor((int)($w * $sc), (int)($hh * $sc));
            imagealphablending($dst, false); imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, (int)($w * $sc), (int)($hh * $sc), $w, $hh);
            imagewebp($dst, $dest . '.webp', 80);
            return 'uploads/' . $name . '.webp';
        }
    }
    move_uploaded_file($_FILES[$field]['tmp_name'], $dest . '.' . $ext);
    return 'uploads/' . $name . '.' . $ext;
}

/* ---------- views ---------- */
const STB = ['pay_check' => 'পেমেন্ট যাচাই বাকি', 'new' => 'কিচেনে নতুন', 'cooking' => 'রান্না হচ্ছে', 'ready' => 'রেডি', 'served' => 'পরিবেশন হয়েছে', 'rejected' => 'বাতিল'];
const PMB = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank', 'cash' => 'Cash'];

function pending_list(): void {
    $rows = db()->query("SELECT o.*, t.name tbl, t.zone, c.photo cphoto FROM orders o LEFT JOIN tables t ON t.id=o.table_id LEFT JOIN customers c ON c.phone=o.phone WHERE o.status='pay_check' ORDER BY o.id")->fetchAll();
    if (!$rows) { echo '<div class="empty">✅ এখন কোনো পেমেন্ট যাচাই বাকি নেই</div>'; return; }
    foreach ($rows as $o) {
        echo '<div class="pay-card is-new"><span class="newtag">NEW</span><div class="pc-top"><div class="pc-who"><a href="./?p=customers&phone=' . h($o['phone']) . '" class="cav sm">' . ($o['cphoto'] ? '<img src="../' . h($o['cphoto']) . '" alt="">' : h(mb_strtoupper(mb_substr(trim((string)$o['name']) ?: '?', 0, 1)))) . '</a><div><b class="tblname">' . ($o['zone'] === 'outside' ? '🌳 বাইরে' : h($o['tbl'])) . '</b> <span class="muted">#' . $o['id'] . ' · ' . substr($o['created_at'], 11, 5) . '</span>'
            . '<div>' . h($o['name']) . ' · <a href="tel:' . h($o['phone']) . '">' . h($o['phone']) . '</a></div>' . ($o['place'] ? '<span class="place">📍 ' . h($o['place']) . '</span>' : '') . '</div></div>'
            . '<div class="amt">' . money((int)$o['total']) . (!empty($o['fee']) ? '<small class="fee">চার্জ ' . money((int)$o['fee']) . ' সহ</small>' : '') . '</div></div>'
            . '<div class="pc-pay"><span class="pm-' . h($o['pay_method']) . '">' . PMB[$o['pay_method']] . '</span>'
            . ($o['pay_method'] === 'cash' ? ' কাউন্টারে ক্যাশ দেবেন: <b>' . money((int)$o['total']) . '</b> নিন' : ($o['trxid'] ? ' TrxID: <b class="trx">' . h($o['trxid']) . '</b>' : '') . ($o['pay_sender'] ? ' · যে নম্বর থেকে: <b class="trx">' . h($o['pay_sender']) . '</b>' : '') . ($o['proof'] ? ' · 📷 স্ক্রিনশট দিয়েছে' : '')) . '</div>'
            . ($o['proof'] ? '<a class="proof-img" href="../' . h($o['proof']) . '" target="_blank"><img src="../' . h($o['proof']) . '" alt=""><span>বড় করে দেখুন</span></a>' : '')
            . '<div class="pc-items">' . implode(', ', array_map(fn($i) => h($i['name']) . ' ×' . $i['qty'], order_items($o))) . '</div>'
            . '<div class="pc-act"><form method="post" action="./?p=' . h($_GET['p'] ?? 'home') . '">' . tok() . '<input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="' . $o['id'] . '"><button class="btn ok">' . ($o['pay_method'] === 'cash' ? '💵 ক্যাশ পেয়েছি, কিচেনে পাঠান' : '✓ টাকা পেয়েছি, কিচেনে পাঠান') . '</button></form>'
            . '<form method="post" action="./?p=' . h($_GET['p'] ?? 'home') . '" onsubmit="this.why.value=prompt(\'বাতিলের কারণ\',\'পেমেন্ট পাওয়া যায়নি\')||\'\';return !!this.why.value">' . tok() . '<input type="hidden" name="do" value="reject"><input type="hidden" name="why"><input type="hidden" name="id" value="' . $o['id'] . '"><button class="btn ghost danger">বাতিল</button></form></div></div>';
    }
}

function login_page(string $err): void { ?>
<!DOCTYPE html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>অ্যাডমিন লগইন</title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@600&text=%E0%A7%B3&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/admin.css?v=<?= APP_VER ?>"></head><body>
<form method="post" class="login"><div class="lg-in"><div class="lg-mark"><?= h(mb_substr(S('name'), 0, 1)) ?></div><h1>অ্যাডমিন প্যানেল</h1><p><?= h(S('name')) ?></p>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<input type="password" name="pass" placeholder="পাসওয়ার্ড" autofocus><button class="btn ac" name="login" value="1">লগইন</button></div><?= credit_html() ?></form>
</body></html>
<?php }

$nav = ['home' => ['🏠', 'ড্যাশবোর্ড'], 'orders' => ['🧾', 'অর্ডার'], 'menu' => ['🍽️', 'মেনু'], 'tables' => ['🔳', 'টেবিল ও QR'],
        'customers' => ['👥', 'কাস্টমার'], 'payment' => ['💳', 'পেমেন্ট'], 'loyalty' => ['🎁', 'পুরস্কার'], 'reviews' => ['⭐', 'রিভিউ'], 'settings' => ['⚙️', 'সেটিং']];
if ($p === 'print') { print_qr(); exit; }
if (!isset($nav[$p])) $p = 'home';
?><!DOCTYPE html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($nav[$p][1]) ?> · অ্যাডমিন</title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@600&text=%E0%A7%B3&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/admin.css?v=<?= APP_VER ?>">
</head><body>
<header class="ah">
  <a class="ab" href="./"><?php if (S('logo')): ?><img class="ab-logo" src="../<?= h(S('logo')) ?>" alt=""><?php else: ?><span><?= h(mb_substr(S('name'), 0, 1)) ?></span><?php endif; ?><b><?= h(S('name')) ?></b></a>
  <nav class="an"><?php foreach ($nav as $k => [$ic, $lb]): ?><a href="./?p=<?= $k ?>" class="<?= $k === $p ? 'on' : '' ?>"><?= $lb ?><?php if ($k === 'home'): ?><i class="bdg" id="bdg" hidden></i><?php endif; ?></a><?php endforeach; ?></nav>
  <div class="aa"><a href="../counter/" target="_blank" class="btn sm ghost">কাউন্টার</a><a href="../kitchen/" target="_blank" class="btn sm ghost">কিচেন</a><a href="./?out=1" class="btn sm ghost">বের হন</a></div>
</header>
<main class="am">
<?php if ($flash): ?><div class="alert"><?= h($flash) ?></div><?php endif; ?>
<?php
switch ($p) {

case 'home':
    $d = today();
    $q = fn($sql) => (function () use ($sql, $d) { $s = db()->prepare($sql); $s->execute([$d]); return $s->fetchColumn(); })();
    $sales = (int)$q("SELECT COALESCE(SUM(total),0) FROM orders WHERE day=? AND status NOT IN ('pay_check','rejected')");
    $cnt = (int)$q("SELECT COUNT(*) FROM orders WHERE day=? AND status NOT IN ('pay_check','rejected')");
    $pend = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pay_check'")->fetchColumn();
    $kit = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','cooking')")->fetchColumn();
    $gifts = (int)$q("SELECT COUNT(*) FROM orders WHERE day=? AND reward_used=1 AND status<>'rejected'");
    $calls = db()->query('SELECT c.*, t.name tbl, t.zone FROM calls c LEFT JOIN tables t ON t.id=c.table_id WHERE c.done=0 ORDER BY c.id')->fetchAll();
    ?>
    <h1 class="pt">আজকের অবস্থা <small><?= bn(date('d-m-Y')) ?></small></h1>
    <div class="stats">
      <div class="st"><small>আজকের বিক্রি</small><b><?= money($sales) ?></b></div>
      <div class="st"><small>কনফার্ম অর্ডার</small><b><?= bn($cnt) ?></b></div>
      <div class="st warn"><small>পেমেন্ট যাচাই বাকি</small><b><?= bn($pend) ?></b></div>
      <div class="st"><small>কিচেনে চলছে</small><b><?= bn($kit) ?></b></div>
      <div class="st"><small>আজ ফ্রি গিফট দেওয়া</small><b><?= bn($gifts) ?></b></div>
    </div>
    <?php if ($calls): ?><h2 class="h2">টেবিল থেকে ডাকছে</h2><div class="calls"><?php foreach ($calls as $c): ?>
      <form method="post" class="call-c"><?= tok() ?><input type="hidden" name="do" value="call_done"><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <span><?= ['waiter' => '🙋 ওয়েটার', 'water' => '💧 পানি', 'bill' => '🧾 রসিদ'][$c['kind']] ?? h($c['kind']) ?> · <b><?= $c['zone'] === 'outside' ? '🌳 বাইরে: ' . h($c['place']) : h($c['tbl']) ?></b> · <?= substr($c['created_at'], 11, 5) ?></span><button class="btn sm ok">✓ হয়েছে</button></form>
    <?php endforeach; ?></div><?php endif; ?>
    <h2 class="h2">পেমেন্ট যাচাই করুন <small class="muted">bKash / Nagad / ব্যাংক অ্যাপে TrxID আর টাকার পরিমাণ মিলিয়ে নিন</small></h2>
    <div id="pending"><?php pending_list(); ?></div>
    <?php break;

case 'orders':
    $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['day'] ?? '') ? $_GET['day'] : today();
    $fs = array_key_exists($_GET['s'] ?? '', STB) ? $_GET['s'] : '';
    $sql = 'SELECT o.*, t.name tbl, t.zone FROM orders o LEFT JOIN tables t ON t.id=o.table_id WHERE o.day=?' . ($fs ? ' AND o.status=?' : '') . ' ORDER BY o.id DESC';
    $st = db()->prepare($sql); $st->execute($fs ? [$day, $fs] : [$day]); $rows = $st->fetchAll();
    ?>
    <h1 class="pt">অর্ডার</h1>
    <form class="filters"><input type="hidden" name="p" value="orders"><input type="date" name="day" value="<?= h($day) ?>">
      <select name="s"><option value="">সব অবস্থা</option><?php foreach (STB as $k => $v): ?><option value="<?= $k ?>" <?= $fs === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
      <button class="btn sm">দেখুন</button></form>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>টেবিল</th><th>কাস্টমার</th><th>খাবার</th><th>টাকা</th><th>পেমেন্ট</th><th>অবস্থা</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $o): $isNew = in_array($o['status'], ['pay_check', 'new'], true); ?><tr<?= $isNew ? ' class="is-new"' : '' ?>>
      <td>#<?= $o['id'] ?><?= $isNew ? ' <span class="newtag">NEW</span>' : '' ?><br><small class="muted"><?= substr($o['created_at'], 11, 5) ?></small></td><td><?= $o['zone'] === 'outside' ? '🌳 বাইরে' : h($o['tbl']) ?><?= $o['place'] ? '<br><span class="place">📍 ' . h($o['place']) . '</span>' : '' ?></td>
      <td><?= h($o['name']) ?><br><a href="tel:<?= h($o['phone']) ?>"><?= h($o['phone']) ?></a></td>
      <td class="its"><?= implode('<br>', array_map(fn($i) => h($i['name']) . ' ×' . $i['qty'], order_items($o))) ?><?= $o['note'] ? '<br><small>📝 ' . h($o['note']) . '</small>' : '' ?></td>
      <td><b><?= money((int)$o['total']) ?></b></td>
      <td><span class="pm-<?= h($o['pay_method']) ?>"><?= PMB[$o['pay_method']] ?? '' ?></span><br><small><?= h($o['pay_sender']) ?><br><?= h($o['trxid']) ?></small><?php if (!empty($o['proof'])): ?><br><a href="../<?= h($o['proof']) ?>" target="_blank">📷 স্ক্রিনশট</a><?php endif; ?></td>
      <td><span class="pill s-<?= $o['status'] ?>"><?= STB[$o['status']] ?></span><?= $o['status'] === 'rejected' ? '<br><small>' . h($o['reject_reason']) . '</small>' : '' ?></td>
      <td class="act">
        <?php if ($o['status'] === 'pay_check'): ?><form method="post"><?= tok() ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn sm ok">✓ কনফার্ম</button></form><?php endif; ?>
        <?php if (in_array($o['status'], ['new', 'cooking', 'ready'], true)): ?><form method="post"><?= tok() ?><input type="hidden" name="do" value="served"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn sm ghost">পরিবেশন</button></form><?php endif; ?>
        <?php if (in_array($o['status'], ['pay_check', 'new'], true)): ?><form method="post" onsubmit="this.why.value=prompt('বাতিলের কারণ','পেমেন্ট পাওয়া যায়নি')||'';return !!this.why.value"><?= tok() ?><input type="hidden" name="do" value="reject"><input type="hidden" name="why"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn sm ghost danger">বাতিল</button></form><?php endif; ?>
      </td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">এই দিনে কোনো অর্ডার নেই</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php break;

case 'menu':
    $cats = db()->query('SELECT * FROM categories ORDER BY sort,id')->fetchAll();
    $edit = null;
    if (isset($_GET['edit'])) { $s = db()->prepare('SELECT * FROM items WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: null; }
    if (isset($_GET['edit']) || isset($_GET['new'])): $e = $edit ?: ['id' => 0, 'cat_id' => $cats[0]['id'] ?? 0, 'name' => '', 'descr' => '', 'price' => '', 'img' => '', 'available' => 1, 'popular' => 0, 'sort' => 0]; ?>
      <h1 class="pt"><?= $e['id'] ? 'খাবার এডিট' : 'নতুন খাবার' ?></h1>
      <form method="post" enctype="multipart/form-data" class="card form">
        <?= tok() ?><input type="hidden" name="do" value="item_save"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><input type="hidden" name="old_img" value="<?= h($e['img']) ?>">
        <div class="g2">
          <label>নাম<input name="name" required value="<?= h($e['name']) ?>"></label>
          <label>দাম (৳)<input name="price" type="number" min="0" required value="<?= h($e['price']) ?>"></label>
          <label>ক্যাটাগরি<select name="cat_id"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $c['id'] == $e['cat_id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?></select></label>
          <label>সিরিয়াল (ছোট নম্বর আগে)<input name="sort" type="number" value="<?= (int)$e['sort'] ?>"></label>
        </div>
        <label>বিবরণ<textarea name="descr" rows="2"><?= h($e['descr']) ?></textarea></label>
        <div class="photo-row"><?php if ($e['img']): ?><img src="../<?= h($e['img']) ?>" alt=""><?php endif; ?><label>ছবি <small>(JPG/PNG, নিজে থেকেই ছোট হয়ে যাবে)</small><input type="file" name="photo" accept="image/*"></label></div>
        <div class="checks"><label><input type="checkbox" name="available" <?= $e['available'] ? 'checked' : '' ?>> মেনুতে দেখাবে (স্টকে আছে)</label>
        <label><input type="checkbox" name="popular" <?= $e['popular'] ? 'checked' : '' ?>> "জনপ্রিয়" সারিতে দেখাবে</label></div>
        <div class="row-btn"><button class="btn ac">সেভ করুন</button><a href="./?p=menu" class="btn ghost">ফিরে যান</a></div>
      </form>
      <?php if ($e['id']): ?><form method="post" onsubmit="return confirm('মুছে ফেলবেন?')"><?= tok() ?><input type="hidden" name="do" value="item_del"><input type="hidden" name="id" value="<?= $e['id'] ?>"><button class="btn sm ghost danger">এই খাবার মুছুন</button></form><?php endif; ?>
    <?php else: ?>
      <h1 class="pt">মেনু <a href="./?p=menu&new=1" class="btn sm ac">+ নতুন খাবার</a></h1>
      <?php foreach ($cats as $c): $its = db()->prepare('SELECT * FROM items WHERE cat_id=? ORDER BY sort,id'); $its->execute([$c['id']]); ?>
        <div class="catrow"><form method="post" class="inline"><?= tok() ?><input type="hidden" name="do" value="cat_save"><input type="hidden" name="id" value="<?= $c['id'] ?>">
          <input name="name" value="<?= h($c['name']) ?>" class="catname"><input name="sort" type="number" value="<?= (int)$c['sort'] ?>" class="sortin" title="সিরিয়াল"><button class="btn sm ghost">সেভ</button></form>
          <form method="post" onsubmit="return confirm('ক্যাটাগরি মুছবেন?')"><?= tok() ?><input type="hidden" name="do" value="cat_del"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn sm ghost danger">মুছুন</button></form></div>
        <div class="items"><?php foreach ($its as $i): ?>
          <div class="it <?= $i['available'] ? '' : 'off' ?>"><img src="../<?= h($i['img']) ?>" alt="" loading="lazy"><div><b><?= h($i['name']) ?></b><span><?= money((int)$i['price']) ?><?= $i['popular'] ? ' · ⭐' : '' ?></span></div>
            <form method="post"><?= tok() ?><input type="hidden" name="do" value="item_toggle"><input type="hidden" name="id" value="<?= $i['id'] ?>"><button class="btn sm <?= $i['available'] ? 'ok' : 'ghost' ?>" title="স্টক"><?= $i['available'] ? 'আছে' : 'শেষ' ?></button></form>
            <a class="btn sm ghost" href="./?p=menu&edit=<?= $i['id'] ?>">এডিট</a></div>
        <?php endforeach; ?></div>
      <?php endforeach; ?>
      <form method="post" class="card inline"><?= tok() ?><input type="hidden" name="do" value="cat_add"><input name="name" placeholder="নতুন ক্যাটাগরির নাম" required><input name="sort" type="number" value="<?= count($cats) ?>" class="sortin"><button class="btn sm ac">+ ক্যাটাগরি</button></form>
    <?php endif; break;

case 'tables':
    $ts = db()->query("SELECT * FROM tables ORDER BY CASE zone WHEN 'inside' THEN 0 ELSE 1 END, id")->fetchAll(); $base = base_url(); ?>
    <h1 class="pt">টেবিল ও QR কোড <a href="./?p=print" target="_blank" class="btn sm ac">🖨️ সব QR প্রিন্ট করুন</a></h1>
    <p class="muted"><span class="zone in">ভেতরে</span> টেবিলের অর্ডার টেবিল নম্বরসহ আসে। <span class="zone">বাইরে</span> পয়েন্টে কোনো নম্বর নেই: কাস্টমার নিজে লিখে দেয় কোথায় বসেছে (যেমন "গেটের বাম পাশে"), অর্ডারে সেটাই দেখাবে।<br>প্রতিটা টেবিলের নিজের QR কোড আছে। প্রিন্ট করে টেবিলে লাগিয়ে দিন। কাস্টমার স্ক্যান করলে সেই টেবিলের নামে অর্ডার আসবে।</p>
    <details class="card nfc-guide"><summary>📶 NFC স্টিকার লাগাবেন? (ফোন ছোঁয়ালেই মেনু খুলবে) — নিয়ম দেখুন</summary>
      <ol>
        <li><b>NFC স্টিকার কিনুন:</b> NTAG213 বা NTAG215 (Daraz-এ "NFC sticker NTAG213" লিখে খুঁজুন, প্রতি পিস ৩০–৮০ টাকা)। প্রতি টেবিলে ১টা।</li>
        <li><b>ফোনে অ্যাপ নামান:</b> Play Store / App Store থেকে ফ্রি <b>"NFC Tools"</b> (wakdev)। ফোনের সেটিং থেকে NFC চালু করুন।</li>
        <li>নিচে যে টেবিলের স্টিকার বানাবেন, তার <b>"NFC লিংক" কপি</b> করুন।</li>
        <li>NFC Tools খুলে: <b>Write → Add a record → URL / URI</b> → কপি করা লিংক পেস্ট করুন → OK।</li>
        <li><b>Write</b> চাপুন, তারপর স্টিকারটা ফোনের পেছনে ছোঁয়ান। "Write complete" দেখালে হয়ে গেছে।</li>
        <li>চাইলে <b>Other → Lock tag</b> করে দিন, যাতে কেউ লিংক বদলাতে না পারে (লক করলে আর বদলানো যাবে না)।</li>
        <li>স্টিকারটা টেবিলের QR কার্ডের পাশে বা টেবিলের নিচে লাগান। কাস্টমার ফোন ছোঁয়ালেই সেই টেবিলের মেনু খুলবে।</li>
      </ol>
      <p class="muted">মনে রাখবেন: Android-এ NFC চালু থাকলেই কাজ করে, iPhone XS বা নতুন মডেলে নিজে থেকেই কাজ করে। যাদের ফোনে NFC নেই তারা QR স্ক্যান করবে, তাই QR কার্ডও রাখুন। কোনো টেবিলে "নতুন QR" চাপলে সেই টেবিলের NFC স্টিকারও নতুন লিংক দিয়ে আবার লিখতে হবে।</p>
    </details>
    <div class="qgrid"><?php foreach ($ts as $t): $url = $base . '?t=' . $t['token']; ?>
      <div class="qc <?= $t['active'] ? '' : 'off' ?>"><span class="zone <?= $t['zone'] === 'outside' ? '' : 'in' ?>" style="justify-self:center"><?= $t['zone'] === 'outside' ? '🌳 বাইরে' : 'ভেতরে' ?></span><div class="qr" data-qr="<?= h($url) ?>"></div>
        <form method="post"><?= tok() ?><input type="hidden" name="do" value="table_save"><input type="hidden" name="id" value="<?= $t['id'] ?>">
          <input name="name" value="<?= h($t['name']) ?>"><label class="ck"><input type="checkbox" name="active" <?= $t['active'] ? 'checked' : '' ?>> চালু</label><button class="btn sm ghost">সেভ</button></form>
        <div class="nfc"><span>📶 NFC লিংক</span><input readonly value="<?= h($url) ?>" onclick="this.select()"><button type="button" class="btn sm ghost" data-copy="<?= h($url) ?>">কপি</button></div>
        <a href="<?= h($url) ?>" target="_blank" class="lnk">টেস্ট করে দেখুন ↗</a>
        <div class="qa"><form method="post" onsubmit="return confirm('নতুন QR বানালে পুরনো প্রিন্ট করা QR আর NFC স্টিকার কাজ করবে না। ঠিক আছে?')"><?= tok() ?><input type="hidden" name="do" value="table_newqr"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn sm ghost">নতুন QR</button></form>
        <form method="post" onsubmit="return confirm('টেবিল মুছবেন?')"><?= tok() ?><input type="hidden" name="do" value="table_del"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn sm ghost danger">মুছুন</button></form></div></div>
    <?php endforeach; ?></div>
    <form method="post" class="card inline"><?= tok() ?><input type="hidden" name="do" value="table_add"><label>কয়টা যোগ করবেন<input name="count" type="number" min="1" max="50" value="1"></label><label>কোথায়<select name="zone"><option value="inside">ভেতরে (টেবিল নম্বরসহ)</option><option value="outside">বাইরে (নম্বর ছাড়া)</option></select></label><button class="btn sm ac">+ যোগ করুন</button></form>
    <script src="../assets/qrcode.js"></script>
    <script>document.querySelectorAll('[data-qr]').forEach(el=>{const q=qrcode(0,'M');q.addData(el.dataset.qr);q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:2,scalable:true});});
    document.addEventListener('click',e=>{const b=e.target.closest('[data-copy]');if(!b)return;const done=()=>{b.textContent='✓';setTimeout(()=>b.textContent='কপি',1500)};
      if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(b.dataset.copy).then(done)}else{const i=b.previousElementSibling;i.select();document.execCommand('copy');done()}});</script>
    <?php break;

case 'payment': ?>
    <h1 class="pt">পেমেন্ট সেটিং</h1>
    <p class="muted" style="margin:-6px 0 12px">কাস্টমার আগে পেমেন্ট করবে, আপনি "টাকা পেয়েছি" চাপলে তবেই অর্ডার কিচেনে যাবে। ক্যাশ হলে কাউন্টারে টাকা নিয়ে "ক্যাশ পেয়েছি" চাপুন।</p>
    <form method="post" class="card form" enctype="multipart/form-data"><?= tok() ?><input type="hidden" name="do" value="settings"><input type="hidden" name="checks" value="bkash_on,nagad_on,bank_on,cash_on,kitchen_before_verify">
      <div class="paybox bk"><label class="ck big"><input type="checkbox" name="bkash_on" <?= S('bkash_on') === '1' ? 'checked' : '' ?>> bKash চালু</label>
        <div class="g2"><label>অ্যাকাউন্টের নাম (QR-এর নিচে দেখাবে)<input name="bkash_name" value="<?= h(S('bkash_name', 'QR Dine (Demo)')) ?>"></label>
        <label>bKash নম্বর<input name="bkash_no" value="<?= h(S('bkash_no')) ?>" inputmode="numeric"></label>
        <label>নম্বরের ধরন (কাস্টমার দেখবে)<select name="bkash_type"><?php foreach (['Personal' => 'Personal (Send Money)', 'Agent' => 'Agent (Cash Out)', 'Merchant' => 'Merchant (Payment)'] as $k => $v): ?><option value="<?= $k ?>" <?= S('bkash_type') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label>bKash চার্জ % (কাস্টমারের বিলে যোগ হবে, ০ = চার্জ নেই)<input name="bkash_fee" inputmode="decimal" value="<?= h(S('bkash_fee')) ?>"></label></div>
        <div class="qrup"><?php if (S('bkash_qr')): ?><img src="../<?= h(S('bkash_qr')) ?>" alt=""><?php else: ?><span class="noqr">ডেমো QR</span><?php endif; ?>
          <div><label>bKash QR কোডের ছবি <small class="muted">(মার্চেন্ট/অ্যাপ থেকে QR এর স্ক্রিনশট)</small><input type="file" name="bkash_qr" accept="image/*"></label>
          <?php if (S('bkash_qr')): ?><label class="ck"><input type="checkbox" name="bkash_qr_remove" value="1"> QR সরিয়ে দিন</label><?php endif; ?></div></div></div>
      <div class="paybox na"><label class="ck big"><input type="checkbox" name="nagad_on" <?= S('nagad_on') === '1' ? 'checked' : '' ?>> Nagad চালু</label>
        <div class="g2"><label>অ্যাকাউন্টের নাম (QR-এর নিচে দেখাবে)<input name="nagad_name" value="<?= h(S('nagad_name', 'QR Dine (Demo)')) ?>"></label>
        <label>Nagad নম্বর<input name="nagad_no" value="<?= h(S('nagad_no')) ?>" inputmode="numeric"></label>
        <label>নম্বরের ধরন (কাস্টমার দেখবে)<select name="nagad_type"><?php foreach (['Personal' => 'Personal (Send Money)', 'Agent' => 'Agent (Cash Out)', 'Merchant' => 'Merchant (Payment)'] as $k => $v): ?><option value="<?= $k ?>" <?= S('nagad_type') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label>Nagad চার্জ % (কাস্টমারের বিলে যোগ হবে, ০ = চার্জ নেই)<input name="nagad_fee" inputmode="decimal" value="<?= h(S('nagad_fee')) ?>"></label></div>
        <div class="qrup"><?php if (S('nagad_qr')): ?><img src="../<?= h(S('nagad_qr')) ?>" alt=""><?php else: ?><span class="noqr">ডেমো QR</span><?php endif; ?>
          <div><label>Nagad QR কোডের ছবি <small class="muted">(মার্চেন্ট/অ্যাপ থেকে QR এর স্ক্রিনশট)</small><input type="file" name="nagad_qr" accept="image/*"></label>
          <?php if (S('nagad_qr')): ?><label class="ck"><input type="checkbox" name="nagad_qr_remove" value="1"> QR সরিয়ে দিন</label><?php endif; ?></div></div></div>
      <div class="paybox bn"><label class="ck big"><input type="checkbox" name="bank_on" <?= S('bank_on') === '1' ? 'checked' : '' ?>> ব্যাংক ট্রান্সফার চালু</label>
        <label>ব্যাংকের তথ্য (কাস্টমার যা দেখবে)<textarea name="bank_info" rows="4" placeholder="Bank: City Bank PLC&#10;A/C Name: Ai-CHA&#10;Branch: Gulshan&#10;Routing: 225261234"><?= h(S('bank_info')) ?></textarea></label>
        <label>অ্যাকাউন্ট নম্বর (কপি বাটনে যাবে; খালি থাকলে কাস্টমার Bank দেখবে না)<input name="bank_acc" value="<?= h(S('bank_acc')) ?>"></label>
        <div class="qrup"><?php if (S('bank_qr')): ?><img src="../<?= h(S('bank_qr')) ?>" alt=""><?php else: ?><span class="noqr">ডেমো QR</span><?php endif; ?>
          <div><label>ব্যাংক QR (ঐচ্ছিক)<input type="file" name="bank_qr" accept="image/*"></label>
          <?php if (S('bank_qr')): ?><label class="ck"><input type="checkbox" name="bank_qr_remove" value="1"> QR সরিয়ে দিন</label><?php endif; ?></div></div></div>
      <div class="paybox ca"><label class="ck big"><input type="checkbox" name="cash_on" <?= S('cash_on', '1') === '1' ? 'checked' : '' ?>> ক্যাশ (কাউন্টারে টাকা) চালু</label>
        <p class="muted">কাস্টমার "Cash" বাছলে অর্ডার এখানে অপেক্ষায় থাকবে। কাউন্টারে টাকা পেলে "ক্যাশ পেয়েছি" চাপুন, তখন কিচেনে যাবে।</p></div>
      <label class="ck"><input type="checkbox" name="kitchen_before_verify" <?= S('kitchen_before_verify') === '1' ? 'checked' : '' ?>> যাচাইয়ের আগেই অর্ডার কিচেনে পাঠান <small class="muted">(সাধারণত বন্ধ রাখুন: টাকা মেলানোর পরেই রান্না শুরু হবে)</small></label>
      <button class="btn ac">সেভ করুন</button>
    </form>
    <?php break;

case 'customers':
    $q = trim((string)($_GET['q'] ?? ''));
    $one = clean_phone((string)($_GET['phone'] ?? ''));
    $avatar = fn($c, $cls = 'cav') => '<span class="' . $cls . '">' . (!empty($c['photo']) ? '<img src="../' . h($c['photo']) . '" alt="">' : h(mb_strtoupper(mb_substr(trim((string)$c['name']) ?: '?', 0, 1)))) . '</span>';
    if ($one && ($c = customer($one))):
        $st = db()->prepare("SELECT o.*, t.name tbl, t.zone FROM orders o LEFT JOIN tables t ON t.id=o.table_id WHERE o.phone=? ORDER BY o.id DESC LIMIT 100"); $st->execute([$one]); $os = $st->fetchAll();
        $spent = array_sum(array_map(fn($o) => in_array($o['status'], ['new', 'cooking', 'ready', 'served'], true) ? (int)$o['total'] : 0, $os));
        $fav = []; foreach ($os as $o) foreach (order_items($o) as $i) if (empty($i['gift'])) $fav[$i['name']] = ($fav[$i['name']] ?? 0) + $i['qty'];
        arsort($fav); ?>
    <a href="./?p=customers" class="muted">← সব কাস্টমার</a>
    <div class="card cdet"><?= $avatar($c, 'cav big') ?><div><h1 class="pt" style="margin:0"><?= h($c['name']) ?></h1>
      <div>📞 <a href="tel:<?= h($c['phone']) ?>"><?= h($c['phone']) ?></a> · ✉️ <?= h($c['email']) ?: '—' ?></div>
      <div class="muted">মেম্বার হয়েছেন: <?= h(substr((string)$c['created_at'], 0, 10)) ?> · শেষ এসেছেন: <?= h($c['last_day'] ?: '—') ?></div></div></div>
    <div class="cstats">
      <div><b><?= bn((int)$c['visits']) ?></b><span>মোট ভিজিট</span></div>
      <div><b><?= bn(count($os)) ?></b><span>মোট অর্ডার</span></div>
      <div><b><?= money($spent) ?></b><span>মোট খরচ</span></div>
      <div><b><?= bn(live_streak($c)) ?> 🔥</b><span>টানা দিন (সেরা <?= bn((int)$c['best_streak']) ?>)</span></div>
      <div><b><?= bn((int)$c['rewards_earned']) ?> / <?= bn((int)$c['rewards_used']) ?></b><span>পুরস্কার পেয়েছে / নিয়েছে</span></div>
    </div>
    <?php if ($fav): ?><div class="card"><b>❤️ প্রিয় আইটেম:</b> <?= implode(', ', array_map(fn($n, $q) => h($n) . ' ×' . bn($q), array_keys(array_slice($fav, 0, 5, true)), array_slice($fav, 0, 5, true))) ?></div><?php endif; ?>
    <h2 class="h2">অর্ডারের ইতিহাস</h2>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>সময়</th><th>টেবিল</th><th>আইটেম</th><th>টাকা</th><th>পেমেন্ট</th><th>অবস্থা</th></tr></thead><tbody>
    <?php foreach ($os as $o): ?><tr><td><?= $o['id'] ?></td><td><?= h($o['created_at']) ?></td><td><?= $o['zone'] === 'outside' ? '🌳 বাইরে' . ($o['place'] ? '<br><small>📍 ' . h($o['place']) . '</small>' : '') : h($o['tbl']) ?></td>
      <td class="its"><?= implode(', ', array_map(fn($i) => h($i['name']) . ' ×' . $i['qty'], order_items($o))) ?></td><td><?= money((int)$o['total']) ?></td>
      <td><span class="pm-<?= h($o['pay_method']) ?>"><?= PMB[$o['pay_method']] ?? '' ?></span></td><td><?= ['pay_check' => '⏳ পেমেন্ট যাচাই', 'new' => '✅ কনফার্ম', 'cooking' => '🍳 তৈরি হচ্ছে', 'ready' => '🔔 রেডি', 'served' => '✔️ দেওয়া হয়েছে', 'rejected' => '❌ বাতিল'][$o['status']] ?? h($o['status']) ?></td></tr><?php endforeach; ?>
    <?php if (!$os): ?><tr><td colspan="7" class="empty">এখনো কোনো অর্ডার নেই</td></tr><?php endif; ?></tbody></table></div>
    <?php else:
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.phone=c.phone) n_orders, (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.phone=c.phone AND o.status IN (\'new\',\'cooking\',\'ready\',\'served\')) spent FROM customers c';
        if ($q !== '') { $st = db()->prepare($sql . ' WHERE c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? ORDER BY c.last_day DESC LIMIT 500'); $st->execute(["%$q%", "%$q%", "%$q%"]); $cs = $st->fetchAll(); }
        else $cs = db()->query($sql . ' ORDER BY c.last_day DESC, c.created_at DESC LIMIT 500')->fetchAll();
        $tot = (int)db()->query('SELECT COUNT(*) FROM customers')->fetchColumn(); ?>
    <h1 class="pt">কাস্টমার <span class="muted" style="font-size:15px">মোট <?= bn($tot) ?> জন</span>
      <a class="btn sm ghost" href="./?p=customers&csv=1">⬇️ Excel (CSV) ডাউনলোড</a></h1>
    <form class="csearch"><input type="hidden" name="p" value="customers"><input name="q" value="<?= h($q) ?>" placeholder="নাম, নম্বর বা Gmail দিয়ে খুঁজুন"><button class="btn sm">খুঁজুন</button></form>
    <div class="cgrid">
    <?php foreach ($cs as $c): $ls = live_streak($c); $cNew = !empty($c['created_at']) && strtotime($c['created_at']) > time() - 86400; ?>
      <a class="ccard<?= $cNew ? ' is-new' : '' ?>" href="./?p=customers&phone=<?= h($c['phone']) ?>"><?= $avatar($c) ?>
        <div class="cc-b"><b><?= h($c['name']) ?><?= $cNew ? ' <span class="newtag">NEW</span>' : '' ?></b><span><?= h($c['phone']) ?></span><span class="muted"><?= h($c['email']) ?: '—' ?></span>
        <div class="cc-t"><i>🧾 <?= bn((int)$c['n_orders']) ?></i><i>💰 <?= money((int)$c['spent']) ?></i><i>🔥 <?= bn($ls) ?></i><?php if (rewards_left($c) > 0): ?><i class="gift">🎁 <?= bn(rewards_left($c)) ?></i><?php endif; ?></div></div></a>
    <?php endforeach; ?>
    <?php if (!$cs): ?><div class="empty">কোনো কাস্টমার পাওয়া যায়নি</div><?php endif; ?></div>
    <?php endif;
    break;

case 'loyalty':
    $cs = db()->query('SELECT * FROM customers ORDER BY last_day DESC, visits DESC LIMIT 300')->fetchAll();
    $items = db()->query('SELECT id,name FROM items ORDER BY name')->fetchAll();
    $log = db()->query('SELECT * FROM email_log ORDER BY id DESC LIMIT 30')->fetchAll(); ?>
    <h1 class="pt">টানা আসার পুরস্কার</h1>
    <form method="post" class="card form"><?= tok() ?><input type="hidden" name="do" value="settings"><input type="hidden" name="checks" value="loyal_on,remind_on,friday_on">
      <label class="ck big"><input type="checkbox" name="loyal_on" <?= S('loyal_on') === '1' ? 'checked' : '' ?>> পুরস্কার চালু</label>
      <div class="g2"><label>টানা কত দিন আসতে হবে<input name="loyal_days" type="number" min="2" max="60" value="<?= h(S('loyal_days')) ?>"></label>
      <label>পুরস্কারের নাম (কাস্টমার যা দেখবে)<input name="loyal_reward" value="<?= h(S('loyal_reward')) ?>"></label>
      <label>কোন খাবারটা ফ্রি<select name="loyal_item"><?php foreach ($items as $i): ?><option value="<?= $i['id'] ?>" <?= S('loyal_item') == $i['id'] ? 'selected' : '' ?>><?= h($i['name']) ?></option><?php endforeach; ?></select></label>
      <label>ইমেইল কোন ঠিকানা থেকে যাবে <small>(খালি রাখলে no-reply@আপনার-ডোমেইন)</small><input name="email_from" type="email" value="<?= h(S('email_from')) ?>" placeholder="info@yourdomain.com"></label></div>
      <label class="ck"><input type="checkbox" name="remind_on" <?= S('remind_on') === '1' ? 'checked' : '' ?>> কেউ এক দিন না আসলে পরের দিন তাকে সুন্দর একটা ইমেইল যাবে</label>
      <div class="paybox"><label class="ck big"><input type="checkbox" name="friday_on" <?= S('friday_on') === '1' ? 'checked' : '' ?>> প্রতি শুক্রবার সবার Gmail-এ মেসেজ যাবে</label>
        <div class="g2"><label>বিষয় (Subject)<input name="friday_subject" value="<?= h(S('friday_subject')) ?>"></label>
        <label>কয়টা বাজলে যাবে (শুক্রবার, ২৪ ঘণ্টা হিসাবে)<input name="friday_hour" type="number" min="0" max="23" value="<?= h(S('friday_hour', '11')) ?>"></label></div>
        <label>মেসেজ<textarea name="friday_body" rows="4"><?= h(S('friday_body')) ?></textarea></label>
        <p class="muted">শেষ পাঠানো হয়েছে: <?= h(S('friday_last') ?: 'এখনো না') ?> · মোট <?= bn((int)db()->query("SELECT COUNT(*) FROM customers WHERE email<>''")->fetchColumn()) ?> জনের Gmail আছে</p></div>
      <p class="muted">নিয়ম: দিনে একবার অর্ডার (পেমেন্ট কনফার্ম হলে) = ১ দিন। টানা <?= bn(S('loyal_days')) ?> দিন হলে ১টা পুরস্কার জমা হয়, কাস্টমার পরের অর্ডারে ফ্রি নিতে পারে। এক দিন বাদ গেলে গোনা আবার ১ থেকে শুরু।</p>
      <button class="btn ac">সেভ করুন</button>
    </form>
    <h2 class="h2">কাস্টমার (<?= bn(count($cs)) ?>) <form method="post" class="inline-r"><?= tok() ?><input type="hidden" name="do" value="remind_now"><button class="btn sm ghost">📧 এখনই রিমাইন্ডার চেক করুন</button></form>
    <form method="post" class="inline-r" onsubmit="return confirm('এখনই সবাইকে শুক্রবারের মেসেজ পাঠাবেন?')"><?= tok() ?><input type="hidden" name="do" value="friday_now"><button class="btn sm ghost">📅 শুক্রবারের মেসেজ এখনই পাঠান</button></form>
    <form method="post" class="inline-r"><?= tok() ?><input type="hidden" name="do" value="mail_test"><input name="to" type="email" placeholder="নিজের Gmail" style="width:180px;height:36px;padding:4px 10px"> <button class="btn sm ghost">টেস্ট ইমেইল</button></form></h2>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>কাস্টমার</th><th>ইমেইল</th><th>টানা দিন</th><th>শেষ এসেছেন</th><th>মোট ভিজিট</th><th>পুরস্কার (পেয়েছে / নিয়েছে)</th><th></th></tr></thead><tbody>
    <?php foreach ($cs as $c): $ls = live_streak($c); ?><tr><td><a href="./?p=customers&phone=<?= h($c['phone']) ?>"><b><?= h($c['name']) ?></b></a><br><a href="tel:<?= h($c['phone']) ?>"><?= h($c['phone']) ?></a></td><td><?= h($c['email']) ?: '<span class="muted">—</span>' ?></td>
      <td><div class="strk"><?php for ($i = 1; $i <= (int)S('loyal_days'); $i++): ?><i class="<?= $i <= $ls ? 'f' : '' ?>"></i><?php endfor; ?></div><?= bn($ls) ?>/<?= bn(S('loyal_days')) ?></td>
      <td><?= h($c['last_day']) ?></td><td><?= bn($c['visits']) ?></td><td><?= bn($c['rewards_earned']) ?> / <?= bn($c['rewards_used']) ?></td>
      <td><form method="post" onsubmit="return confirm('এই কাস্টমারকে হাতে একটা পুরস্কার দেবেন?')"><?= tok() ?><input type="hidden" name="do" value="gift_add"><input type="hidden" name="phone" value="<?= h($c['phone']) ?>"><button class="btn sm ghost">+ গিফট</button></form></td></tr><?php endforeach; ?>
    <?php if (!$cs): ?><tr><td colspan="7" class="empty">এখনো কোনো কাস্টমার নেই</td></tr><?php endif; ?></tbody></table></div>
    <h2 class="h2">পাঠানো ইমেইল</h2>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>সময়</th><th>কাকে</th><th>বিষয়</th><th>অবস্থা</th></tr></thead><tbody>
    <?php foreach ($log as $l): ?><tr><td><?= h($l['created_at']) ?></td><td><?= h($l['email']) ?></td><td><?= h($l['subject']) ?></td><td><?= $l['ok'] ? '✅ গেছে' : '❌ যায়নি' ?></td></tr><?php endforeach; ?>
    <?php if (!$log): ?><tr><td colspan="4" class="empty">এখনো কোনো ইমেইল যায়নি</td></tr><?php endif; ?></tbody></table></div>
    <?php break;

case 'reviews':
    $rs = db()->query('SELECT r.*, t.name tbl FROM reviews r LEFT JOIN tables t ON t.id=r.table_id ORDER BY r.id DESC LIMIT 200')->fetchAll();
    $avg = db()->query('SELECT AVG(rating) a, COUNT(*) n FROM reviews')->fetch(); ?>
    <h1 class="pt">রিভিউ <small>গড় <?= $avg['n'] ? bn(number_format((float)$avg['a'], 1)) : '—' ?> ★ (<?= bn($avg['n']) ?>টি)</small></h1>
    <?php foreach ($rs as $r): ?><div class="card rv"><div><b><?= str_repeat('★', (int)$r['rating']) ?><span class="muted"><?= str_repeat('★', 5 - (int)$r['rating']) ?></span></b> <?= h($r['name']) ?> · <span class="muted"><?= h($r['tbl']) ?> · <?= h($r['created_at']) ?></span><p><?= nl2br(h($r['text'])) ?></p></div>
      <form method="post"><?= tok() ?><input type="hidden" name="do" value="review_del"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm ghost danger">মুছুন</button></form></div><?php endforeach; ?>
    <?php if (!$rs): ?><div class="empty">এখনো কোনো রিভিউ নেই</div><?php endif; break;

case 'settings': ?>
    <h1 class="pt">সেটিং</h1>
    <form method="post" enctype="multipart/form-data" class="card form"><?= tok() ?><input type="hidden" name="do" value="settings">
      <div class="g2"><label>রেস্টুরেন্টের নাম<input name="name" value="<?= h(S('name')) ?>"></label>
      <label>ছোট লাইন (নামের নিচে)<input name="tagline" value="<?= h(S('tagline')) ?>"></label>
      <label>ফোন<input name="phone" value="<?= h(S('phone')) ?>"></label>
      <label>ঠিকানা<input name="address" value="<?= h(S('address')) ?>"></label>
      <label>Wi-Fi নাম<input name="wifi_name" value="<?= h(S('wifi_name')) ?>"></label>
      <label>Wi-Fi পাসওয়ার্ড<input name="wifi_pass" value="<?= h(S('wifi_pass')) ?>"></label>
      <label>ব্র্যান্ড রং<input name="theme" type="color" value="<?= h(S('theme')) ?>"></label>
      <label>কিচেন স্ক্রিনের পিন<input name="kitchen_pin" value="<?= h(S('kitchen_pin')) ?>"></label><label>কাউন্টার স্ক্রিনের পিন<input name="counter_pin" value="<?= h(S('counter_pin', '4321')) ?>"></label></div>
      <div class="row2"><label>একটা অর্ডার বানাতে কত মিনিট (প্রথম অর্ডার)<input type="number" min="1" name="prep_base" value="<?= h(S('prep_base') ?: '5') ?>"></label>
      <label>লাইনে আগের প্রতিটা অর্ডারের জন্য আরো কত মিনিট<input type="number" min="1" name="prep_per" value="<?= h(S('prep_per') ?: '3') ?>"></label></div>
      <p class="muted" style="margin:-4px 0 12px;font-size:12.5px">কাস্টমার "My order"-এ তার সিরিয়াল আর আনুমানিক সময় দেখবে। যেমন আগে ১০টা অর্ডার থাকলে: ৫ + ১০×৩ = প্রায় ৩৫ মিনিট।</p>
      <div class="photo-row"><?php if (S('logo')): ?><img src="../<?= h(S('logo')) ?>" alt=""><label class="ck"><input type="checkbox" name="logo_remove" value="1"> লোগো সরান</label><?php endif; ?><label>লোগো<input type="file" name="logo" accept="image/*"></label></div>
      <input type="hidden" name="checks" value="ai_on,popup_on">
      <div class="paybox ca"><label class="ck big"><input type="checkbox" name="popup_on" <?= S('popup_on') === '1' ? 'checked' : '' ?>> ঢোকার সময় অফার পপআপ (যেমন Winter Offer) চালু</label>
        <p class="muted">কাস্টমার দিনে একবার দেখবে। লেখা ইংরেজিতে দিন (কাস্টমার পেজ ইংলিশ)।</p>
        <div class="g2"><label>ছোট লেবেল<input name="popup_kick" value="<?= h(S('popup_kick')) ?>" placeholder="Winter Offer"></label>
        <label>বড় হেডিং<input name="popup_title" value="<?= h(S('popup_title')) ?>"></label>
        <label>বাটনের লেখা<input name="popup_btn" value="<?= h(S('popup_btn')) ?>"></label>
        <label>বাটন চাপলে মেনুতে যা খুঁজবে <small>(যেমন hot, boba)</small><input name="popup_search" value="<?= h(S('popup_search')) ?>"></label>
        <label>শেষ তারিখ <small>(খালি = সবসময়)</small><input type="date" name="popup_until" value="<?= h(S('popup_until')) ?>"></label></div>
        <label>লেখা<textarea name="popup_text" rows="2"><?= h(S('popup_text')) ?></textarea></label>
        <div class="photo-row"><?php if (S('popup_img')): ?><img src="../<?= h(S('popup_img')) ?>" alt=""><?php endif; ?><label>গোল ছবি (খাবারের ছবি)<input type="file" name="popup_img_f" accept="image/*"></label></div>
        <div class="photo-row"><?php if (S('popup_banner')): ?><img src="../<?= h(S('popup_banner')) ?>" alt=""><label class="ck"><input type="checkbox" name="popup_banner_remove" value="1"> ব্যানার সরান</label><?php endif; ?><label>অথবা পুরো ডিজাইন করা ব্যানার ছবি দিন <small>(দিলে উপরের লেখার বদলে শুধু এই ছবি দেখাবে)</small><input type="file" name="popup_banner_f" accept="image/*"></label></div></div>
      <div class="paybox"><label class="ck big"><input type="checkbox" name="ai_on" <?= S('ai_on') === '1' ? 'checked' : '' ?>> ✨ AI সহকারী চালু (কাস্টমার মেনু নিয়ে প্রশ্ন করতে পারবে)</label>
        <div class="g2"><label>Google Gemini API key <small>(ফ্রি: aistudio.google.com থেকে নিন, AIza দিয়ে শুরু। খালি থাকলে সাধারণ উত্তর দিবে)</small><input name="ai_key" value="<?= h(S('ai_key')) ?>" autocomplete="off" placeholder="AIza..."></label>
        <label>মডেল <small>(না বুঝলে যেমন আছে রাখুন)</small><input name="ai_model" value="<?= h(S('ai_model', 'gemini-2.5-flash')) ?>"></label></div></div>
      <label>নতুন অ্যাডমিন পাসওয়ার্ড <small>(বদলাতে না চাইলে খালি রাখুন)</small><input name="new_pass" type="password" autocomplete="new-password"></label>
      <button class="btn ac">সেভ করুন</button>
    </form>
    <div class="card"><b>লিংকগুলো</b><p class="muted">কাস্টমার পেজ: টেবিলের QR থেকে খোলে · কিচেন: <a href="../kitchen/" target="_blank"><?= h(base_url()) ?>kitchen/</a> · অ্যাডমিন: <?= h(base_url()) ?>admin/<br>
    দিনে একবার নিজে থেকেই রিমাইন্ডার চেক হয়। আরো নিশ্চিত চাইলে cPanel &gt; Cron Jobs-এ দিনে একবার চালান: <code>php <?= h(ROOT) ?>/cron.php</code></p></div>
    <?php break;
}
?>
<?= credit_html() ?>
</main>
<script>
(() => {
  let last = null, actx;
  const beep = () => { try { actx = actx || new AudioContext(); const o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = 760; o.connect(g); g.connect(actx.destination); g.gain.setValueAtTime(.2, actx.currentTime); g.gain.exponentialRampToValueAtTime(.001, actx.currentTime + .5); o.start(); o.stop(actx.currentTime + .5); } catch (e) {} };
  async function tick() {
    const r = await fetch('./?ajax=badge', {cache:'no-store'}).then(x => x.json()).catch(() => null); if (!r) return;
    const b = document.getElementById('bdg'); const n = r.pay + r.calls; b.hidden = !n; b.textContent = n;
    if (last !== null && r.last > last) { beep(); const pd = document.getElementById('pending'); if (pd) pd.innerHTML = await fetch('./?ajax=pending&p=home').then(x => x.text()); }
    last = r.last; document.title = (n ? '(' + n + ') ' : '') + document.title.replace(/^\(\d+\) /, '');
  }
  tick(); setInterval(tick, 7000);
})();
</script>
</body></html>
<?php
function print_qr(): void {
    $ts = db()->query('SELECT * FROM tables WHERE active=1 ORDER BY id')->fetchAll(); $base = base_url(); ?>
<!DOCTYPE html><html lang="bn"><head><meta charset="utf-8"><title>QR প্রিন্ট</title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@500;700&family=Outfit:wght@700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@600&text=%E0%A7%B3&display=swap" rel="stylesheet">
<style>*{box-sizing:border-box;margin:0}body{font-family:"Hind Siliguri",sans-serif;background:#eee}
.bar{padding:14px;text-align:center;background:#16130f;color:#fff}.bar button{font:inherit;padding:8px 18px;border-radius:8px;border:0;background:<?= h(S('theme')) ?>;color:#fff;font-weight:700;cursor:pointer}
.sheet{display:grid;grid-template-columns:repeat(2,1fr);gap:8mm;padding:10mm;max-width:210mm;margin:0 auto;background:#fff}
.tent{border:1.5px solid #16130f;border-radius:6mm;padding:7mm 6mm;text-align:center;break-inside:avoid;page-break-inside:avoid}
.tent .nm{font-family:Outfit,sans-serif;font-weight:800;font-size:20px;letter-spacing:.5px}
.tent .tb{display:inline-block;margin:6px 0 10px;background:<?= h(S('theme')) ?>;color:#fff;font-weight:700;padding:3px 14px;border-radius:99px;font-size:15px}
.tent .qr svg{width:52mm;height:52mm}
.tent p{font-size:13px;margin-top:6px;font-weight:700}.tent small{display:block;color:#666;font-size:11px;margin-top:3px}
.pays{display:flex;justify-content:center;gap:6px;margin-top:8px}.pays span{font-size:10.5px;font-weight:700;color:#fff;padding:2px 8px;border-radius:5px}
@media print{.bar{display:none}body{background:#fff}.sheet{padding:6mm}}</style></head><body>
<div class="bar">প্রতি পাতায় ৪টা কার্ড। কেটে টেবিলে লাগান। <button onclick="print()">🖨️ প্রিন্ট</button></div>
<div class="sheet"><?php foreach ($ts as $t): ?><div class="tent"><div class="nm"><?= h(S('name')) ?></div><div class="tb"><?= $t['zone'] === 'outside' ? 'বাইরে বসে অর্ডার' : h($t['name']) ?></div>
<div class="qr" data-qr="<?= h($base . '?t=' . $t['token']) ?>"></div><p>📱 স্ক্যান করুন অথবা 📶 ফোন ছোঁয়ান</p><small>মেনু দেখুন · অর্ডার করুন · কোনো অ্যাপ লাগবে না</small>
<div class="pays"><?php if (S('bkash_on') === '1'): ?><span style="background:#e2136e">bKash</span><?php endif; ?><?php if (S('nagad_on') === '1'): ?><span style="background:#f6921e">Nagad</span><?php endif; ?><?php if (S('bank_on') === '1'): ?><span style="background:#2a4b8d">Bank</span><?php endif; ?><?php if (S('cash_on', '1') === '1'): ?><span style="background:#1f9d61">Cash</span><?php endif; ?></div></div><?php endforeach; ?></div>
<script src="../assets/qrcode.js"></script>
<script>document.querySelectorAll('[data-qr]').forEach(el=>{const q=qrcode(0,'M');q.addData(el.dataset.qr);q.make();el.innerHTML=q.createSvgTag({cellSize:5,margin:1,scalable:true});});</script>
</body></html>
<?php }
