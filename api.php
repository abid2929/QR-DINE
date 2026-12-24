<?php
declare(strict_types=1);
require __DIR__ . '/inc/core.php';

$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
$token = (string)($_GET['t'] ?? $in['t'] ?? '');

function table_by_token(string $t): array {
    $st = db()->prepare('SELECT * FROM tables WHERE token=? AND active=1'); $st->execute([$t]);
    $r = $st->fetch();
    if (!$r) json_out(['ok' => false, 'msg' => 'This table code is not valid. Please scan again.'], 404);
    return $r;
}

try { daily_check(); } catch (Throwable $e) { /* never block customers */ }

switch ($a) {

case 'menu':
    $t = table_by_token($token);
    $cats = db()->query('SELECT id,name FROM categories ORDER BY sort,id')->fetchAll();
    $items = db()->query('SELECT id,cat_id,name,descr,price,img,popular FROM items WHERE available=1 ORDER BY sort,id')->fetchAll();
    foreach ($items as &$i) { $i['id'] = (int)$i['id']; $i['cat_id'] = (int)$i['cat_id']; $i['price'] = (int)$i['price']; $i['popular'] = (int)$i['popular']; }
    $pay = [];
    foreach (['bkash' => 'bKash', 'nagad' => 'Nagad'] as $k => $label)
        if (S($k . '_on') === '1') $pay[] = ['key' => $k, 'label' => $label, 'no' => S($k . '_no'), 'type' => S($k . '_type') ?: 'Personal', 'fee' => (float)str_replace(',', '.', (string)S($k . '_fee', '0')), 'acname' => S($k . '_name', 'QR Dine (Demo)'), 'qr' => S($k . '_qr') ?: 'assets/img/pay/demo-qr-' . $k . '.webp'];
    if (S('bank_on') === '1' && trim(S('bank_acc')) !== '' && strpos(S('bank_info'), '__') === false) $pay[] = ['key' => 'bank', 'label' => 'Bank', 'info' => S('bank_info'), 'acc' => S('bank_acc'), 'qr' => S('bank_qr')];
    if (S('cash_on', '1') === '1') $pay[] = ['key' => 'cash', 'label' => 'Cash'];
    json_out(['ok' => true, 'table' => ['id' => (int)$t['id'], 'name' => $t['zone'] === 'outside' ? 'Outside' : $t['name'], 'outside' => $t['zone'] === 'outside'], 'cats' => $cats, 'items' => $items, 'pay' => $pay,
        'popup' => (S('popup_on') === '1' && (S('popup_until') === '' || S('popup_until') >= today())) ? ['kick' => S('popup_kick'), 'title' => S('popup_title'), 'text' => S('popup_text'), 'btn' => S('popup_btn'), 'search' => S('popup_search'), 'img' => S('popup_img'), 'banner' => S('popup_banner'), 'until' => S('popup_until'), 'v' => substr(md5(S('popup_title') . S('popup_text') . S('popup_banner')), 0, 8)] : null,
        'shop' => ['name' => S('name'), 'tagline' => S('tagline'), 'logo' => S('logo'), 'wifi_name' => S('wifi_name'), 'wifi_pass' => S('wifi_pass'), 'phone' => S('phone')],
        'ai' => S('ai_on') === '1',
        'loyal' => ['on' => S('loyal_on') === '1', 'days' => (int)S('loyal_days', '7'), 'reward' => S('loyal_reward')]]);

case 'register':
    table_by_token($token);
    $name = trim(mb_substr((string)($in['name'] ?? ''), 0, 60));
    $phone = clean_phone((string)($in['phone'] ?? ''));
    $email = strtolower(trim(mb_substr((string)($in['email'] ?? ''), 0, 120)));
    if ($name === '') json_out(['ok' => false, 'msg' => 'Please enter your name'], 422);
    if (!preg_match('/^01[3-9]\d{8}$/', $phone)) json_out(['ok' => false, 'msg' => 'Enter a valid 11-digit mobile number'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'msg' => 'Enter a valid Gmail / email'], 422);
    register_customer($phone, $name, $email);
    $c = customer($phone);
    json_out(['ok' => true, 'streak' => live_streak($c), 'rewards' => rewards_left($c), 'key' => customer_key($phone), 'photo' => (string)($c['photo'] ?? '')]);

case 'login':
    table_by_token($token);
    $id = strtolower(trim(mb_substr((string)($in['id'] ?? ''), 0, 120)));
    if (str_contains($id, '@')) { $st = db()->prepare('SELECT * FROM customers WHERE lower(email)=? ORDER BY last_day DESC LIMIT 1'); $st->execute([$id]); $c = $st->fetch() ?: null; }
    else $c = customer(clean_phone($id));
    if (!$c) json_out(['ok' => false, 'msg' => 'We could not find you. Please sign up once more.', 'new' => true]);
    json_out(['ok' => true, 'name' => $c['name'], 'phone' => $c['phone'], 'email' => (string)$c['email'], 'key' => customer_key($c['phone']), 'photo' => (string)($c['photo'] ?? '')]);

case 'profile':
    $phone = clean_phone((string)($_GET['phone'] ?? $in['phone'] ?? ''));
    $c = customer($phone);
    $key = (string)($_GET['key'] ?? $in['key'] ?? '');
    if (!$c || empty($c['ckey']) || !hash_equals($c['ckey'], $key)) json_out(['ok' => false, 'msg' => 'Please log in again', 'relogin' => true]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim(mb_substr((string)($in['name'] ?? $c['name']), 0, 60));
        $email = strtolower(trim(mb_substr((string)($in['email'] ?? $c['email']), 0, 120)));
        if ($name === '') json_out(['ok' => false, 'msg' => 'Please enter your name'], 422);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'msg' => 'Enter a valid Gmail / email'], 422);
        $photo = (string)$c['photo'];
        if (!empty($in['photo_remove'])) $photo = '';
        if (!empty($in['photo']) && preg_match('#^data:image/(webp|jpeg|png);base64,([A-Za-z0-9+/=]+)$#', (string)$in['photo'], $m)) {
            $bin = base64_decode($m[2], true);
            if ($bin === false || strlen($bin) > 600000 || !@getimagesizefromstring($bin)) json_out(['ok' => false, 'msg' => 'Photo is too big. Try another one.'], 422);
            @mkdir(ROOT . '/uploads/avatars', 0755, true);
            $file = 'uploads/avatars/' . substr(sha1($phone . random_bytes(8)), 0, 16) . '.' . ($m[1] === 'jpeg' ? 'jpg' : $m[1]);
            file_put_contents(ROOT . '/' . $file, $bin);
            if ($c['photo'] && str_starts_with($c['photo'], 'uploads/avatars/')) @unlink(ROOT . '/' . $c['photo']);
            $photo = $file;
        }
        db()->prepare('UPDATE customers SET name=?, email=?, photo=? WHERE phone=?')->execute([$name, $email, $photo, $phone]);
        $c = customer($phone);
    }
    $st = db()->prepare("SELECT id,items,total,status,pay_method,created_at FROM orders WHERE phone=? ORDER BY id DESC LIMIT 15"); $st->execute([$phone]);
    $orders = array_map(fn($o) => ['id' => (int)$o['id'], 'total' => (int)$o['total'], 'status' => $o['status'], 'pay' => $o['pay_method'], 'at' => $o['created_at'],
        'items' => array_map(fn($i) => $i['name'] . ' ×' . $i['qty'], json_decode($o['items'] ?: '[]', true) ?: [])], $st->fetchAll());
    json_out(['ok' => true, 'name' => $c['name'], 'phone' => $c['phone'], 'email' => (string)$c['email'], 'photo' => (string)$c['photo'],
        'since' => substr((string)$c['created_at'], 0, 10), 'visits' => (int)$c['visits'], 'streak' => live_streak($c), 'best' => (int)$c['best_streak'],
        'rewards' => rewards_left($c), 'earned' => (int)$c['rewards_earned'], 'days' => (int)S('loyal_days', '7'), 'reward' => S('loyal_reward'), 'orders' => $orders]);

case 'loyalty':
    $phone = clean_phone((string)($_GET['phone'] ?? ''));
    $c = strlen($phone) === 11 ? customer($phone) : null;
    json_out(['ok' => true, 'known' => (bool)$c, 'name' => $c['name'] ?? '', 'email' => $c['email'] ?? '',
        'streak' => live_streak($c), 'visited_today' => ($c['last_day'] ?? '') === today(), 'days' => (int)S('loyal_days', '7'),
        'rewards' => rewards_left($c), 'reward' => S('loyal_reward')]);

case 'order':
    $t = table_by_token($token);
    $name = trim(mb_substr((string)($in['name'] ?? ''), 0, 60));
    $phone = clean_phone((string)($in['phone'] ?? ''));
    $email = trim(mb_substr((string)($in['email'] ?? ''), 0, 120));
    $method = (string)($in['method'] ?? '');
    $sender = preg_replace('/\D/', '', (string)($in['sender'] ?? ''));
    $last4 = substr(preg_replace('/\D/', '', (string)($in['last4'] ?? '')), -4);
    $proofData = (string)($in['proof'] ?? '');
    $trx = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['trxid'] ?? '')));
    $note = trim(mb_substr((string)($in['note'] ?? ''), 0, 600));
    $place = trim(mb_substr((string)($in['place'] ?? ''), 0, 120));
    if ($t['zone'] === 'outside' && $place === '') json_out(['ok' => false, 'msg' => 'Tell us where you are sitting outside (e.g. left of the gate)'], 422);
    if ($name === '') json_out(['ok' => false, 'msg' => 'Please enter your name'], 422);
    if (!preg_match('/^01[3-9]\d{8}$/', $phone)) json_out(['ok' => false, 'msg' => 'Enter a valid 11-digit mobile number'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'msg' => 'Please sign up with your Gmail before ordering'], 422);
    if (!in_array($method, ['bkash', 'nagad', 'bank', 'cash'], true) || S($method . '_on', $method === 'cash' ? '1' : '0') !== '1') json_out(['ok' => false, 'msg' => 'Choose a payment method'], 422);
    $proof = '';
    if ($method === 'cash') { $trx = ''; $sender = ''; $last4 = ''; $proofData = ''; }
    else {
        if ($proofData !== '') {
            if (!preg_match('#^data:image/(webp|jpeg|png);base64,([A-Za-z0-9+/=]+)$#', $proofData, $m)) json_out(['ok' => false, 'msg' => 'Screenshot could not be read. Try again.'], 422);
            $bin = base64_decode($m[2], true);
            if ($bin === false || strlen($bin) > 1500000 || !@getimagesizefromstring($bin)) json_out(['ok' => false, 'msg' => 'Screenshot is too big. Try again.'], 422);
            @mkdir(ROOT . '/uploads/proofs', 0755, true);
            $proof = 'uploads/proofs/' . date('ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . ($m[1] === 'jpeg' ? 'jpg' : $m[1]);
            file_put_contents(ROOT . '/' . $proof, $bin);
        }
        if (strlen($trx) < 6) $trx = '';
        if ($trx === '' && $proof === '' && strlen($last4) !== 4) json_out(['ok' => false, 'msg' => 'Add the TrxID, a screenshot or the last 4 digits'], 422);
        if ($last4 !== '' && strlen($sender) < 4) $sender = '••••' . $last4;
    }
    $dup = db()->prepare("SELECT COUNT(*) FROM orders WHERE trxid=? AND status<>'rejected'"); $dup->execute([$trx]);
    if ($trx !== '' && $dup->fetchColumn()) json_out(['ok' => false, 'msg' => 'An order was already placed with this TrxID'], 422);

    $lines = []; $sub = 0;
    $q = db()->prepare('SELECT id,name,price FROM items WHERE id=? AND available=1');
    foreach ((array)($in['items'] ?? []) as $row) {
        $id = (int)($row['id'] ?? 0); $qty = max(0, min(20, (int)($row['qty'] ?? 0)));
        if (!$id || !$qty) continue;
        $q->execute([$id]); $it = $q->fetch();
        if (!$it) continue;
        $lines[] = ['id' => (int)$it['id'], 'name' => $it['name'], 'qty' => $qty, 'price' => (int)$it['price']];
        $sub += $qty * (int)$it['price'];
    }
    if (!$lines) json_out(['ok' => false, 'msg' => 'Your cart is empty'], 422);

    $reward = 0;
    if (!empty($in['use_reward']) && S('loyal_on') === '1') {
        $c = customer($phone);
        if (rewards_left($c) > 0) {
            $reward = 1;
            $lines[] = ['id' => (int)S('loyal_item'), 'name' => '🎁 ' . S('loyal_reward'), 'qty' => 1, 'price' => 0, 'gift' => 1];
            db()->prepare('UPDATE customers SET rewards_used=rewards_used+1 WHERE phone=?')->execute([$phone]);
        }
    }
    $fee = pay_fee($method, $sub);
    $status = S('kitchen_before_verify') === '1' ? 'new' : 'pay_check';
    $oid = max(7501, (int)db()->query('SELECT COALESCE(MAX(id),0) FROM orders')->fetchColumn() + 1);
    db()->prepare('INSERT INTO orders(id,table_id,device,name,phone,email,items,subtotal,total,pay_method,pay_sender,trxid,note,status,reward_used,created_at,updated_at,day,place,proof,fee)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$oid, $t['id'], substr((string)($in['device'] ?? ''), 0, 40), $name, $phone, $email, json_encode($lines, JSON_UNESCAPED_UNICODE),
            $sub, $sub + $fee, $method, $sender, $trx, $note, $status, $reward, now(), now(), today(), $place, $proof, $fee]);
    if ($email !== '') register_customer($phone, $name, $email);
    json_out(['ok' => true, 'id' => $oid, 'status' => $status]);

case 'table':
    $t = table_by_token($token);
    $own = $t['zone'] === 'outside';
    $st = db()->prepare("SELECT id,device,name,items,total,status,pay_method,reject_reason,created_at,place FROM orders
        WHERE table_id=? AND created_at>=?" . ($own ? ' AND device=?' : '') . " ORDER BY id ASC");
    $st->execute(array_merge([$t['id'], date('Y-m-d H:i:s', strtotime('-4 hours'))], $own ? [substr((string)($_GET['device'] ?? ''), 0, 40)] : []));
    $rows = [];
    foreach ($st->fetchAll() as $o) {
        $o['items'] = order_items($o); $o['id'] = (int)$o['id']; $o['total'] = (int)$o['total'];
        if (in_array($o['status'], ['new', 'cooking', 'pay_check'], true)) {
            $q = db()->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('new','cooking') AND created_at>=?" . ($o['status'] === 'pay_check' ? '' : ' AND id<?'));
            $q->execute($o['status'] === 'pay_check' ? [date('Y-m-d H:i:s', strtotime('-6 hours'))] : [date('Y-m-d H:i:s', strtotime('-6 hours')), $o['id']]);
            $ahead = (int)$q->fetchColumn();
            $base = max(1, (int)(S('prep_base') ?: 5)); $per = max(1, (int)(S('prep_per') ?: 3));
            $o['ahead'] = $ahead; $o['serial'] = $ahead + 1;
            $o['eta'] = $base + $ahead * $per - ($o['status'] === 'cooking' ? (int)floor($base / 2) : 0);
        }
        $rows[] = $o;
    }
    $calls = db()->prepare('SELECT kind FROM calls WHERE table_id=? AND done=0'); $calls->execute([$t['id']]);
    json_out(['ok' => true, 'orders' => $rows, 'open_calls' => array_column($calls->fetchAll(), 'kind')]);

case 'call':
    $t = table_by_token($token);
    $kind = in_array($in['kind'] ?? '', ['waiter', 'bill', 'water'], true) ? $in['kind'] : 'waiter';
    $ex = db()->prepare('SELECT COUNT(*) FROM calls WHERE table_id=? AND kind=? AND done=0'); $ex->execute([$t['id'], $kind]);
    $place = trim(mb_substr((string)($in['place'] ?? ''), 0, 120));
    if ($t['zone'] === 'outside' && $place === '') json_out(['ok' => false, 'msg' => 'Tell us where you are'], 422);
    if ($t['zone'] === 'outside' || !$ex->fetchColumn()) db()->prepare('INSERT INTO calls(table_id,kind,created_at,place) VALUES(?,?,?,?)')->execute([$t['id'], $kind, now(), $place]);
    json_out(['ok' => true]);

case 'review':
    $t = table_by_token($token);
    $r = max(1, min(5, (int)($in['rating'] ?? 5)));
    $txt = trim(mb_substr((string)($in['text'] ?? ''), 0, 500));
    $nm = trim(mb_substr((string)($in['name'] ?? ''), 0, 60)) ?: 'Guest';
    db()->prepare('INSERT INTO reviews(table_id,name,rating,text,created_at) VALUES(?,?,?,?,?)')->execute([$t['id'], $nm, $r, $txt, now()]);
    json_out(['ok' => true]);

case 'score':
    $t = table_by_token($token);
    $game = in_array($in['game'] ?? '', ['memory', 'quiz'], true) ? $in['game'] : 'memory';
    $sc = max(0, min(10000, (int)($in['score'] ?? 0)));
    $nm = trim(mb_substr((string)($in['name'] ?? ''), 0, 30)) ?: $t['name'];
    db()->prepare('INSERT INTO scores(table_id,name,game,score,day,created_at) VALUES(?,?,?,?,?,?)')->execute([$t['id'], $nm, $game, $sc, today(), now()]);
    json_out(['ok' => true]);

case 'board':
    $game = in_array($_GET['game'] ?? '', ['memory', 'quiz'], true) ? $_GET['game'] : 'memory';
    $st = db()->prepare('SELECT s.name, t.name AS tbl, MAX(s.score) AS score FROM scores s LEFT JOIN tables t ON t.id=s.table_id
        WHERE s.day=? AND s.game=? GROUP BY s.table_id, s.name ORDER BY score DESC LIMIT 10');
    $st->execute([today(), $game]);
    json_out(['ok' => true, 'rows' => $st->fetchAll()]);

case 'chat':
    table_by_token($token);
    if (S('ai_on') !== '1') json_out(['ok' => false, 'msg' => 'The AI assistant is off right now']);
    $msg = trim(mb_substr((string)($in['msg'] ?? ''), 0, 300));
    if ($msg === '') json_out(['ok' => false, 'msg' => 'Type something']);
    $dev = substr((string)($in['device'] ?? 'x'), 0, 40);
    db()->exec('CREATE TABLE IF NOT EXISTS chat_use(device TEXT, day TEXT, n INT DEFAULT 0, PRIMARY KEY(device,day))');
    $u = db()->prepare('SELECT n FROM chat_use WHERE device=? AND day=?'); $u->execute([$dev, today()]);
    if ((int)$u->fetchColumn() >= 40) json_out(['ok' => true, 'reply' => 'That is a lot of questions for today 🙂 Please call a waiter for anything else.', 'items' => []]);
    db()->prepare('INSERT INTO chat_use(device,day,n) VALUES(?,?,1) ON CONFLICT(device,day) DO UPDATE SET n=n+1')->execute([$dev, today()]);

    $menu = db()->query('SELECT i.id,i.name,i.descr,i.price,i.popular,c.name cat FROM items i LEFT JOIN categories c ON c.id=i.cat_id WHERE i.available=1 ORDER BY c.sort,i.sort')->fetchAll();
    $hist = array_slice(array_filter((array)($in['history'] ?? []), 'is_array'), -6);
    $r = S('ai_key') ? ai_gemini($msg, $hist, $menu) : null;
    if (!$r) $r = ai_simple($msg, $menu);
    $valid = array_column($menu, 'id');
    $r['items'] = array_values(array_filter(array_map('intval', (array)($r['items'] ?? [])), fn($i) => in_array($i, array_map('intval', $valid), true)));
    json_out(['ok' => true, 'reply' => (string)$r['reply'], 'items' => array_slice($r['items'], 0, 4)]);

default:
    json_out(['ok' => false, 'msg' => 'unknown'], 400);
}

/* ---------- AI helpers ---------- */
function ai_gemini(string $msg, array $hist, array $menu): ?array {
    $lines = array_map(fn($m) => "{$m['id']} | {$m['cat']} | {$m['name']} | ৳{$m['price']} | {$m['descr']}" . ($m['popular'] ? ' | popular' : ''), $menu);
    $sys = 'You are the friendly waiter assistant of the restaurant "' . S('name') . '" in Bangladesh. Customers sit at a table and order from their phone; '
        . 'they pay first by bKash, Nagad or bank, then the counter prepares the order. Reply in English by default (short, warm, max 3 sentences); if the customer writes in Bangla, reply in Bangla. Prices are in Taka (Tk). '
        . 'Only suggest dishes from this menu (id | category | name | price | description):' . "\n" . implode("\n", $lines) . "\n"
        . 'Respect any budget the customer gives (total of suggested items must fit). Never invent dishes, prices or offers. '
        . (S('loyal_on') === '1' ? 'Loyalty offer: come ' . S('loyal_days') . ' days in a row and get ' . S('loyal_reward') . '. ' : '')
        . 'Wi-Fi: ' . S('wifi_name') . ' / password ' . S('wifi_pass') . '. For anything else (complaints, allergies you are unsure of), ask them to tap "Call staff" in the My Order tab. '
        . 'Return JSON: {"reply": string, "items": [menu ids you recommend, max 4]}.';
    $contents = [];
    foreach ($hist as $hm) {
        $t = trim(mb_substr((string)($hm['text'] ?? ''), 0, 400)); if ($t === '') continue;
        $contents[] = ['role' => ($hm['role'] ?? '') === 'ai' ? 'model' : 'user', 'parts' => [['text' => $t]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $msg]]];
    $body = json_encode(['systemInstruction' => ['parts' => [['text' => $sys]]], 'contents' => $contents,
        'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 600, 'responseMimeType' => 'application/json']], JSON_UNESCAPED_UNICODE);
    foreach (array_unique([S('ai_model', 'gemini-2.5-flash') ?: 'gemini-2.5-flash', 'gemini-flash-latest']) as $model) {
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . S('ai_key')]]);
        $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 404) continue;
        if ($code !== 200 || !$res) return null;
        $txt = json_decode($res, true)['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $j = json_decode(trim(preg_replace('/^```(json)?|```$/m', '', $txt)), true);
        if (is_array($j) && isset($j['reply'])) return $j;
        return $txt ? ['reply' => $txt, 'items' => []] : null;
    }
    return null;
}

/** No-key fallback: simple keyword + budget matching on the menu. */
function ai_simple(string $msg, array $menu): array {
    $m = mb_strtolower(strtr($msg, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']));
    $has = fn(array $w) => (bool)array_filter($w, fn($x) => mb_strpos($m, $x) !== false);
    if ($has(['wifi', 'ওয়াইফাই', 'ওয়াই-ফাই', 'নেট', 'পাসওয়ার্ড']))
        return ['reply' => 'Wi-Fi: ' . S('wifi_name') . ', password: ' . S('wifi_pass') . '. You can also find it in the More tab.', 'items' => []];
    if ($has(['পেমেন্ট', 'বিকাশ', 'bkash', 'নগদ', 'nagad', 'টাকা কিভাবে', 'pay']))
        return ['reply' => 'Add items to your cart and tap "Checkout". Pay by bKash, Nagad or bank, enter the TrxID, and your order goes straight to the counter.', 'items' => []];
    if ($has(['গিফট', 'ফ্রি', 'আইসক্রিম', 'পুরস্কার', 'offer', 'অফার']) && S('loyal_on') === '1')
        return ['reply' => 'Order ' . S('loyal_days') . ' days in a row and get a ' . S('loyal_reward_en', 'free ice cream') . ' 🎁 Miss a day and the count starts again.', 'items' => []];
    $pool = $menu; $why = 'Our customer favourites';
    $cat = fn(array $w) => array_values(array_filter($menu, fn($i) => (bool)array_filter($w, fn($x) => mb_stripos($i['cat'] . ' ' . $i['name'] . ' ' . $i['descr'], $x) !== false)));
    if ($has(['ঝাল কম', 'কম ঝাল', 'হালকা', 'বাচ্চা', 'kid', 'light'])) { $pool = $cat(['ক্রিমি', 'বার্গার', 'পাস্তা', 'রাইস', 'প্যানকেক', 'Creamy', 'Burger', 'Pasta', 'Rice', 'Pancake']); $why = 'Something light'; }
    elseif ($has(['ঝাল', 'spicy', 'মশলা'])) { $pool = $cat(['ঝাল', 'মশলা', 'কাবাব', 'ভুনা', 'টিক্কা', 'spicy', 'Kebab', 'Bhuna', 'Tikka']); $why = 'Something bold'; }
    elseif ($has(['বোবা', 'boba', 'পার্ল', 'pearl', 'মিল্ক টি'])) { $pool = $cat(['বোবা', 'Pearl', 'Boba', 'Milk Tea']); $why = 'Drinks and treats with boba pearls'; }
    elseif ($has(['গরম', 'hot', 'warm'])) { $pool = $cat(['Hot']); $why = 'Something hot'; }
    elseif ($has(['আইসক্রিম', 'সান্ডে', 'মিষ্টি', 'ডেজার্ট', 'dessert', 'sweet', 'ice'])) { $pool = $cat(['Dessert', 'Ice', 'Sundae', 'আইসক্রিম', 'সান্ডে']); $why = 'Our ice cream picks'; }
    elseif ($has(['ফল', 'ফ্রুট', 'লেবু', 'লেমন', 'fruit', 'lemon', 'citrus'])) { $pool = $cat(['Fruit', 'Lemon', 'Citrus']); $why = 'Fresh fruit teas and lemonade'; }
    elseif ($has(['কফি', 'coffee', 'লাতে', 'latte'])) { $pool = $cat(['Coffee', 'Americano']); $why = 'Coffee picks'; }
    elseif ($has(['ড্রিংক', 'ঠান্ডা', 'জুস', 'drink', 'frappe', 'ফ্রাপে'])) { $pool = $cat(['Frappe', 'Fruit', 'Milk Tea']); $why = 'Cold drinks'; }
    elseif ($has(['বিরিয়ানি', 'কাচ্চি', 'ভাত', 'rice', 'biryani'])) { $pool = $cat(['Biryani', 'Rice', 'Kacchi', 'বিরিয়ানি', 'রাইস', 'কাচ্চি']); $why = 'Rice dishes'; }
    elseif ($has(['বার্গার', 'পিজ্জা', 'burger', 'pizza', 'ফাস্ট'])) { $pool = $cat(['Fast Food', 'Burger', 'Pizza', 'Wrap']); $why = 'Fast food'; }
    if (!$pool) $pool = $menu;
    usort($pool, fn($a, $b) => $b['popular'] <=> $a['popular']);
    $budget = preg_match('/(\d{2,5})/', $m, $mm) ? (int)$mm[1] : 0;
    $pick = []; $sum = 0;
    foreach ($pool as $i) { if (count($pick) >= 3) break; if ($budget && $sum + $i['price'] > $budget) continue; $pick[] = $i; $sum += $i['price']; }
    if (!$pick) return ['reply' => 'Nothing fits that budget 🙂 Our lowest price is Tk ' . (int)min(array_column($menu, 'price')) . '.', 'items' => []];
    $reply = $why . ($budget ? ' (within Tk ' . $budget . ', total Tk ' . $sum . ')' : '') . ':';
    return ['reply' => $reply, 'items' => array_column($pick, 'id')];
}
