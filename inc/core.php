<?php
// TableQR core: database, settings, helpers. PHP 8 + SQLite.
declare(strict_types=1);
date_default_timezone_set('Asia/Dhaka');
define('APP_VER', '1.2.0');
define('ROOT', dirname(__DIR__));
define('DATA', ROOT . '/data');

if (!is_dir(DATA)) @mkdir(DATA, 0755, true);
if (!is_dir(ROOT . '/uploads')) @mkdir(ROOT . '/uploads', 0755, true);

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $new = !file_exists(DATA . '/tableqr.sqlite');
    $pdo = new PDO('sqlite:' . DATA . '/tableqr.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=4000;');
    if ($new) { schema($pdo); seed($pdo); }
    migrate($pdo);
    if ($new && DEMO) demo_data($pdo);
    return $pdo;
}

function schema(PDO $d): void {
    $d->exec("
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS categories(id INTEGER PRIMARY KEY, name TEXT, sort INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS items(id INTEGER PRIMARY KEY, cat_id INT, name TEXT, descr TEXT, price INT, img TEXT,
        available INT DEFAULT 1, popular INT DEFAULT 0, sort INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS tables(id INTEGER PRIMARY KEY, name TEXT, token TEXT UNIQUE, active INT DEFAULT 1, zone TEXT DEFAULT 'inside');
    CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY, table_id INT, device TEXT, name TEXT, phone TEXT, email TEXT,
        items TEXT, subtotal INT, total INT, pay_method TEXT, pay_sender TEXT, trxid TEXT, note TEXT,
        status TEXT, reward_used INT DEFAULT 0, reject_reason TEXT, created_at TEXT, updated_at TEXT, day TEXT, place TEXT);
    CREATE INDEX IF NOT EXISTS o_status ON orders(status);
    CREATE INDEX IF NOT EXISTS o_table ON orders(table_id, day);
    CREATE TABLE IF NOT EXISTS customers(phone TEXT PRIMARY KEY, name TEXT, email TEXT, streak INT DEFAULT 0, last_day TEXT,
        visits INT DEFAULT 0, rewards_earned INT DEFAULT 0, rewards_used INT DEFAULT 0, best_streak INT DEFAULT 0,
        reminded_for TEXT, created_at TEXT, friday_sent TEXT);
    CREATE TABLE IF NOT EXISTS calls(id INTEGER PRIMARY KEY, table_id INT, kind TEXT, created_at TEXT, done INT DEFAULT 0, place TEXT);
    CREATE TABLE IF NOT EXISTS reviews(id INTEGER PRIMARY KEY, table_id INT, name TEXT, rating INT, text TEXT, created_at TEXT, approved INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS scores(id INTEGER PRIMARY KEY, table_id INT, name TEXT, game TEXT, score INT, day TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS chat_use(device TEXT, day TEXT, n INT DEFAULT 0, PRIMARY KEY(device,day));
    CREATE TABLE IF NOT EXISTS email_log(id INTEGER PRIMARY KEY, phone TEXT, email TEXT, subject TEXT, ok INT, created_at TEXT);
    ");
}

function seed(PDO $d): void {
    $s = [
        'name' => 'QR Dine Café', 'tagline' => 'Demo Restaurant',
        'phone' => '01XXXXXXXXX', 'address' => 'Dhaka', 'email_from' => '',
        'wifi_name' => 'QRDine-Guest', 'wifi_pass' => '12345678',
        'logo' => 'assets/img/logo-icon.webp', 'admin_pass' => password_hash('admin123', PASSWORD_DEFAULT), 'kitchen_pin' => '1234',
        'bkash_on' => '1', 'bkash_no' => '01XXXXXXXXX', 'bkash_type' => 'Personal',
        'nagad_on' => '1', 'nagad_no' => '01XXXXXXXXX', 'nagad_type' => 'Personal',
        'bank_on' => '1', 'bank_info' => '',
        'kitchen_before_verify' => '0',
        'bkash_fee' => '1.85', 'nagad_fee' => '1.49', 'prep_base' => '5', 'prep_per' => '3', 'popup_on' => '1', 'popup_kick' => 'Winter Offer', 'popup_title' => 'Warm up with 20% off ❄️',
        'popup_text' => 'Cappuccino and all hot drinks are 20% off this winter. Order now from your table.',
        'popup_btn' => 'See hot drinks', 'popup_search' => 'cappuccino', 'popup_img' => 'assets/img/menu/cappuccino.webp', 'popup_banner' => '', 'popup_until' => '',
        'cash_on' => '1', 'bkash_name' => 'QR Dine (Demo)', 'nagad_name' => 'QR Dine (Demo)', 'bkash_qr' => '', 'nagad_qr' => '', 'bank_qr' => '', 'bank_acc' => '',
        'loyal_on' => '1', 'loyal_days' => '7', 'loyal_reward' => 'Free Vanilla Ice Cream', 'loyal_item' => '',
        'remind_on' => '1', 'friday_on' => '1', 'friday_hour' => '11', 'friday_last' => '',
        'friday_subject' => 'Happy Friday! Something tasty is waiting at QR Dine 🍔',
        'friday_body' => "Happy Friday! Treat yourself this weekend.
Smash burgers, kacchi and creamy sundaes are waiting for you.

Remember: visit 7 days in a row and your ice cream is on us!", 'ai_on' => '1', 'ai_key' => '', 'ai_model' => 'gemini-2.5-flash', 'last_check' => '', 'theme' => '#e30613',
    ];
    $st = $d->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)');
    foreach ($s as $k => $v) $st->execute([$k, $v]);

    $cats = ['Biryani & Rice', 'Curry', 'Grill & Fast Food', 'Salads & Bowls', 'Desserts', 'Drinks'];
    foreach ($cats as $i => $c) $d->prepare('INSERT INTO categories(name,sort) VALUES(?,?)')->execute([$c, $i]);
    $I = 'assets/img/menu/';
    $items = [
        [1, 'Chicken Biryani', 'Fragrant basmati rice, tender chicken, egg and potato', 420, 'biryani', 1],
        [1, 'Kacchi Special', 'Slow-cooked mutton kacchi, dum style', 480, 'kacchi', 1],
        [1, 'Egg Fried Rice', 'Fried rice with vegetables, egg and lemon', 280, 'friedrice', 0],
        [2, 'Butter Chicken', 'Chicken in a creamy tomato butter gravy', 360, 'butterchicken', 1],
        [2, 'Beef Bhuna', 'Beef slow-cooked in thick spicy masala', 390, 'beefbhuna', 0],
        [2, 'Chicken Tikka Masala', 'Tandoori tikka in spiced gravy, with rice', 350, 'tikka', 0],
        [2, 'Prawn Malai Curry', 'Prawns cooked in coconut milk', 450, 'prawn', 0],
        [3, 'Chicken Seekh Kebab', '6 charcoal-grilled kebabs', 320, 'kebab', 1],
        [3, 'Classic Beef Burger', 'Juicy beef patty, cheese, lettuce and sauce', 290, 'burger', 1],
        [3, 'Double Smash Burger', 'Two patties, double cheese, with fries', 380, 'doubleburger', 0],
        [3, 'Chicken Supreme Pizza', '10 inch, chicken, capsicum, mozzarella', 650, 'pizza', 0],
        [3, 'Margherita Pizza', 'Tomato, basil and fresh mozzarella', 550, 'margherita', 0],
        [3, 'Chicken Wrap', 'Grilled chicken, salad and garlic sauce', 240, 'wrap', 0],
        [3, 'Samosa (4 pcs)', 'Crispy samosas with tamarind chutney', 120, 'samosa', 0],
        [3, 'Red Sauce Pasta', 'Penne with chicken and tomato sauce', 320, 'pasta', 0],
        [4, 'Grilled Chicken Bowl', 'Grilled chicken, egg, corn and vegetables', 340, 'bowl', 0],
        [4, 'Garden Salad', 'Fresh vegetables, olives, honey mustard', 220, 'salad', 0],
        [5, 'Vanilla Ice Cream', 'Two scoops of vanilla ice cream', 150, 'icecream', 0],
        [5, 'Strawberry Cone', 'Strawberry soft serve cone', 120, 'cone', 0],
        [5, 'Chocolate Sundae', 'Chocolate sauce, cookies and cream', 220, 'sundae', 1],
        [5, 'Glazed Donuts (2)', 'Chocolate and sprinkle donuts', 180, 'donut', 0],
        [5, 'Honey Pancakes', 'Pancakes with honey, banana and butter', 260, 'pancake', 0],
        [6, 'Cappuccino', 'Fresh espresso with milk foam', 180, 'cappuccino', 0],
        [6, 'Mango Juice', 'Fresh ripe mango juice', 160, 'mango', 1],
        [6, 'Blue Lagoon Mocktail', 'Lemon, mint and soda', 220, 'mocktail', 0],
        [6, 'Lemon Iced Tea', 'Chilled lemon tea', 190, 'icedtea', 0],
    ];
    $st = $d->prepare('INSERT INTO items(cat_id,name,descr,price,img,popular,sort) VALUES(?,?,?,?,?,?,?)');
    foreach ($items as $i => $it) $st->execute([$it[0], $it[1], $it[2], $it[3], $I . $it[4] . '.webp', $it[5], $i]);
    $ice = $d->query("SELECT id FROM items WHERE img LIKE '%icecream%'")->fetchColumn();
    $d->prepare("UPDATE settings SET v=? WHERE k='loyal_item'")->execute([(string)$ice]);

    for ($t = 1; $t <= 5; $t++) $d->prepare('INSERT INTO tables(name,token,zone) VALUES(?,?,?)')->execute(['Table ' . $t, new_token(), 'inside']);
    for ($t = 1; $t <= 3; $t++) $d->prepare('INSERT INTO tables(name,token,zone) VALUES(?,?,?)')->execute(['Outside · Point ' . $t, new_token(), 'outside']);
}

function migrate(PDO $d): void {
    $cols = fn($t) => array_column($d->query("PRAGMA table_info($t)")->fetchAll(), 'name');
    if (!in_array('zone', $cols('tables'), true)) $d->exec("ALTER TABLE tables ADD COLUMN zone TEXT DEFAULT 'inside'");
    if (!in_array('place', $cols('calls'), true)) $d->exec('ALTER TABLE calls ADD COLUMN place TEXT');
    if (!in_array('place', $cols('orders'), true)) $d->exec('ALTER TABLE orders ADD COLUMN place TEXT');
    if (!in_array('friday_sent', $cols('customers'), true)) $d->exec('ALTER TABLE customers ADD COLUMN friday_sent TEXT');
    if (!in_array('proof', $cols('orders'), true)) $d->exec('ALTER TABLE orders ADD COLUMN proof TEXT');
    if (!in_array('photo', $cols('customers'), true)) $d->exec('ALTER TABLE customers ADD COLUMN photo TEXT');
    if (!in_array('ckey', $cols('customers'), true)) $d->exec('ALTER TABLE customers ADD COLUMN ckey TEXT');
    if (!in_array('fee', $cols('orders'), true)) $d->exec('ALTER TABLE orders ADD COLUMN fee INT DEFAULT 0');
}

/** Public demo: admin opens without a password and sample data is added. Set to false for a real shop. */
if (!defined('DEMO')) define('DEMO', true);

/** Sample customers and orders for the public demo (fake people, fake numbers). */
function demo_data(PDO $d): void {
    $ppl = [['Rahim Uddin', '01700000001', 'rahim.demo@example.com', 5], ['Nusrat Jahan', '01700000002', 'nusrat.demo@example.com', 2], ['Tanvir Ahmed', '01700000003', 'tanvir.demo@example.com', 7],
            ['Sadia Islam', '01700000004', 'sadia.demo@example.com', 1], ['Arif Hasan', '01700000005', 'arif.demo@example.com', 3]];
    $now = date('Y-m-d H:i:s'); $today = date('Y-m-d'); $y = date('Y-m-d', strtotime('-1 day'));
    foreach ($ppl as [$n, $ph, $em, $st])
        $d->prepare('INSERT OR IGNORE INTO customers(phone,name,email,streak,last_day,visits,rewards_earned,rewards_used,best_streak,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')
          ->execute([$ph, $n, $em, $st, $y, $st + 4, $st >= 7 ? 1 : 0, 0, $st, date('Y-m-d H:i:s', strtotime('-20 days'))]);
    $items = $d->query('SELECT id,name,price FROM items')->fetchAll();
    $tables = $d->query('SELECT id FROM tables ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $rows = [['bkash', 'pay_check', 0], ['nagad', 'pay_check', 1], ['cash', 'pay_check', 2], ['bkash', 'new', 3], ['bank', 'cooking', 4], ['nagad', 'ready', 0], ['cash', 'served', 1], ['bkash', 'served', 2]];
    foreach ($rows as $k => [$m, $status, $pi]) {
        [$n, $ph, $em] = $ppl[$pi]; $a = $items[($k * 5) % count($items)]; $b = $items[($k * 7 + 3) % count($items)];
        $lines = [['id' => (int)$a['id'], 'name' => $a['name'], 'qty' => 1, 'price' => (int)$a['price']], ['id' => (int)$b['id'], 'name' => $b['name'], 'qty' => 2, 'price' => (int)$b['price']]];
        $tot = (int)$a['price'] + 2 * (int)$b['price'];
        $d->prepare('INSERT INTO orders(id,table_id,device,name,phone,email,items,subtotal,total,pay_method,pay_sender,trxid,note,status,reward_used,created_at,updated_at,day,place) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([7501 + $k, $tables[$k % count($tables)], 'demo', $n, $ph, $em, json_encode($lines, JSON_UNESCAPED_UNICODE), $tot, $tot, $m,
              $m === 'cash' || $m === 'bank' ? '' : '••••' . (4810 + $k), $m === 'cash' ? '' : 'DEMO' . (7301 + $k) . 'X', '', $status, 0, $now, $now, $today, '']);
    }
}

/** Per-customer key so only this customer's phone can change the profile. */
function customer_key(string $phone): string {
    $c = customer($phone); if (!$c) return '';
    if (!empty($c['ckey'])) return $c['ckey'];
    $k = bin2hex(random_bytes(12));
    db()->prepare('UPDATE customers SET ckey=? WHERE phone=?')->execute([$k, $phone]);
    return $k;
}

/** Save or update a customer from the first-visit form. */
function register_customer(string $phone, string $name, string $email): void {
    $c = customer($phone);
    if ($c) db()->prepare("UPDATE customers SET name=?, email=COALESCE(NULLIF(?,''),email) WHERE phone=?")->execute([$name ?: $c['name'], $email, $phone]);
    else db()->prepare('INSERT INTO customers(phone,name,email,streak,visits,created_at) VALUES(?,?,?,0,0,?)')->execute([$phone, $name, $email, now()]);
}

function new_token(): string { return substr(bin2hex(random_bytes(8)), 0, 10); }

function S(string $k, string $def = ''): string {
    static $c = null;
    if ($c === null) { $c = []; foreach (db()->query('SELECT k,v FROM settings') as $r) $c[$r['k']] = $r['v']; }
    return $c[$k] ?? $def;
}
function S_set(string $k, string $v): void {
    db()->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k, $v]);
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function yesterday(): string { return date('Y-m-d', strtotime('-1 day')); }
function bn(int|string $n): string { return strtr((string)$n, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']); }
function money(int $n): string { return '৳' . bn(number_format($n)); }
function clean_phone(string $p): string {
    $p = preg_replace('/\D/', '', strtr($p, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']));
    if (strlen($p) > 11) $p = preg_replace('/^0*88/', '', $p);
    $p = preg_replace('/^0+/', '0', $p);
    if (preg_match('/^1[3-9]\d{8}$/', $p)) $p = '0' . $p;
    return $p;
}
function base_url(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $dir = preg_replace('#/(admin|kitchen)$#', '', $dir);
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}
function json_out($x, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($x, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- Loyalty: N days in a row = 1 reward ----------
function customer(string $phone): ?array {
    $st = db()->prepare('SELECT * FROM customers WHERE phone=?'); $st->execute([$phone]);
    return $st->fetch() ?: null;
}
/** Live streak: if the last visit was before yesterday, the streak is already broken. */
function live_streak(?array $c): int {
    if (!$c || !$c['last_day']) return 0;
    return ($c['last_day'] >= yesterday()) ? (int)$c['streak'] : 0;
}
function rewards_left(?array $c): int { return $c ? max(0, (int)$c['rewards_earned'] - (int)$c['rewards_used']) : 0; }

/** Called when an order's payment is approved. Counts one visit per day. */
function loyalty_visit(string $phone, string $name, string $email): array {
    if (S('loyal_on') !== '1' || strlen($phone) < 11) return ['earned' => false];
    $need = max(2, (int)S('loyal_days', '7'));
    $c = customer($phone);
    $earned = false;
    if (!$c) {
        db()->prepare('INSERT INTO customers(phone,name,email,streak,last_day,visits,best_streak,created_at) VALUES(?,?,?,1,?,1,1,?)')
            ->execute([$phone, $name, $email, today(), now()]);
        $streak = 1;
    } else {
        if ($c['last_day'] === today()) return ['earned' => false, 'streak' => (int)$c['streak']];
        $streak = ($c['last_day'] === yesterday()) ? (int)$c['streak'] + 1 : 1;
        $earnedN = (int)$c['rewards_earned'];
        if ($streak >= $need) { $earned = true; $earnedN++; }
        db()->prepare('UPDATE customers SET name=?, email=COALESCE(NULLIF(?,\'\'),email), streak=?, last_day=?, visits=visits+1,
                       rewards_earned=?, best_streak=MAX(best_streak,?) WHERE phone=?')
            ->execute([$name ?: $c['name'], $email, $earned ? 0 : $streak, today(), $earnedN, $streak, $phone]);
    }
    return ['earned' => $earned, 'streak' => $earned ? $need : $streak];
}

// ---------- Daily check: email customers who missed a day ----------
function daily_check(bool $force = false): int {
    try { friday_run(); } catch (Throwable $e) {}
    if (!$force && S('last_check') === today()) return 0;
    S_set('last_check', today());
    if (S('remind_on') !== '1') return 0;
    $need = (int)S('loyal_days', '7');
    // last visit = day before yesterday => they missed yesterday; streak was alive (>0); not yet emailed for that visit
    $dby = date('Y-m-d', strtotime('-2 day'));
    $st = db()->prepare("SELECT * FROM customers WHERE last_day=? AND streak>0 AND email<>'' AND email IS NOT NULL AND (reminded_for IS NULL OR reminded_for<>last_day)");
    $st->execute([$dby]);
    $n = 0;
    foreach ($st->fetchAll() as $c) {
        $ok = send_reminder($c, $need);
        db()->prepare('UPDATE customers SET reminded_for=? WHERE phone=?')->execute([$c['last_day'], $c['phone']]);
        $n += $ok ? 1 : 0;
    }
    return $n;
}

function site_url(): string { return S('site_url') ?: base_url(); }

/** Phone-friendly HTML email in the shop's colours. $blocks = inner HTML. */
function email_html(string $title, string $blocks): string {
    $ac = S('theme', '#e30613'); $name = h(S('name')); $url = h(site_url());
    $logo = is_file(ROOT . '/assets/img/logo.webp') ? $url . 'assets/img/logo-mail.png' : '';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($title) . '</title></head>'
      . '<body style="margin:0;padding:0;background:#fff3f3;font-family:Arial,Helvetica,sans-serif;color:#1b1814">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff3f3"><tr><td align="center" style="padding:18px 10px">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:22px;overflow:hidden">'
      . '<tr><td align="center" style="background:' . $ac . ';padding:26px 20px 22px">'
      . ($logo ? '<img src="' . $logo . '" width="84" height="84" alt="' . $name . '" style="display:block;border-radius:20px;border:0">' : '')
      . '<div style="color:#ffffff;font-size:24px;font-weight:700;margin-top:10px">' . $name . '</div>'
      . '<div style="color:#ffd9db;font-size:13px">' . h(S('tagline')) . '</div></td></tr>'
      . '<tr><td style="padding:26px 22px 8px;font-size:16px;line-height:1.65">' . $blocks . '</td></tr>'
      . '<tr><td align="center" style="padding:8px 22px 26px"><a href="' . $url . '" style="display:inline-block;background:' . $ac . ';color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;padding:14px 30px;border-radius:14px">Order on your next visit</a></td></tr>'
      . '<tr><td align="center" style="background:#faf5f0;padding:16px 20px;font-size:12.5px;color:#7a7168;line-height:1.6">'
      . h(S('address')) . (S('phone') ? ' · ' . h(S('phone')) : '') . '<br>You get this email because you joined ' . $name . '.</td></tr>'
      . '</table></td></tr></table></body></html>';
}

function send_mail(array $c, string $subject, string $html, string $kind): bool {
    $name = S('name');
    $from = S('email_from') ?: ('no-reply@' . preg_replace('/^www\./', '', parse_url(site_url(), PHP_URL_HOST) ?: 'localhost'));
    $headers = "From: =?UTF-8?B?" . base64_encode($name) . "?= <{$from}>\r\nReply-To: {$from}\r\nMIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    $ok = @mail($c['email'], '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($html)), $headers);
    db()->prepare('INSERT INTO email_log(phone,email,subject,ok,created_at) VALUES(?,?,?,?,?)')
        ->execute([$c['phone'], $c['email'], "[$kind] " . $subject, $ok ? 1 : 0, now()]);
    return (bool)$ok;
}

function dots_html(int $filled, int $need): string {
    $ac = S('theme', '#e30613'); $o = '<table role="presentation" cellpadding="0" cellspacing="4" style="margin:14px auto"><tr>';
    for ($i = 1; $i <= $need; $i++) {
        $on = $i <= $filled;
        $o .= '<td align="center" style="width:34px;height:34px;border-radius:10px;font-size:' . ($i === $need ? '18' : '13') . 'px;font-weight:700;'
            . ($on ? "background:$ac;color:#fff" : 'background:#f4ece4;color:#9a8f84') . '">' . ($i === $need ? '🍦' : (string)$i) . '</td>';
    }
    return $o . '</tr></table>';
}

function send_reminder(array $c, int $need): bool {
    $name = S('name'); $nm = h($c['name'] ?: 'friend');
    $subject = "{$c['name']}, we missed you yesterday! 🍦";
    $html = email_html($subject,
        '<div style="font-size:21px;font-weight:700;margin-bottom:6px">Hi ' . $nm . ',</div>'
        . 'We missed you at <b>' . h($name) . '</b> yesterday 😢<br>Your <b>' . (int)$c['streak'] . '-day streak</b> has ended.'
        . dots_html((int)$c['streak'], $need)
        . '<div style="background:#fff1f1;border-radius:14px;padding:14px 16px;text-align:center">Order <b>' . $need . ' days in a row</b> and get<br><b style="font-size:18px;color:' . h(S('theme', '#e30613')) . '">' . h(S('loyal_reward')) . '</b></div>'
        . '<p style="margin:16px 0 0;text-align:center">Come in today and start again from day 1! 💪</p>');
    return send_mail($c, $subject, $html, 'মিস');
}

/** Friday message to every registered customer with an email. Sends in small batches per request. */
function friday_run(bool $force = false): int {
    if (S('friday_on') !== '1') return 0;
    if (!$force && (date('N') !== '5' || (int)date('G') < (int)S('friday_hour', '11'))) return 0;
    $st = db()->prepare("SELECT * FROM customers WHERE email<>'' AND email IS NOT NULL AND (friday_sent IS NULL OR friday_sent<>?) LIMIT 40");
    $st->execute([today()]);
    $n = 0;
    foreach ($st->fetchAll() as $c) {
        $subject = S('friday_subject');
        $body = nl2br(h(S('friday_body')));
        $html = email_html($subject, '<div style="font-size:21px;font-weight:700;margin-bottom:8px">Hi ' . h($c['name'] ?: 'friend') . ',</div>' . $body
            . (S('loyal_on') === '1' ? '<div style="margin-top:16px;text-align:center;font-size:14px;color:#7a7168">Your current streak:</div>' . dots_html(live_streak($c), (int)S('loyal_days', '7')) : ''));
        db()->prepare('UPDATE customers SET friday_sent=? WHERE phone=?')->execute([today(), $c['phone']]);
        $n += send_mail($c, $subject, $html, 'শুক্রবার') ? 1 : 0;
    }
    if ($n || !$st->fetchAll()) S_set('friday_last', today());
    return $n;
}

function order_items(array $o): array { return json_decode($o['items'] ?: '[]', true) ?: []; }

function credit_html(): string {
    return '<div class="credit"><span class="cr-l">Designed &amp; developed by</span><span class="cr-n">'
        . '<a href="https://www.linkedin.com/in/abid-islam-a926ab2b5/" target="_blank" rel="noopener"><i class="ci ci-in">in</i>Abid Islam</a>'
        . '</span></div>';
}

/** bKash / Nagad charge in taka for an amount (percent set in admin). */
function pay_fee(string $method, int $amount): int {
    if (!in_array($method, ['bkash', 'nagad'], true)) return 0;
    $pct = (float)str_replace(',', '.', (string)S($method . '_fee', '0'));
    return $pct > 0 ? (int)ceil($amount * $pct / 100) : 0;
}
