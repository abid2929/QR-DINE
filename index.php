<?php
declare(strict_types=1);
require __DIR__ . '/inc/core.php';
$t = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$name = S('name');
$theme = preg_match('/^#[0-9a-fA-F]{6}$/', S('theme')) ? S('theme') : '#e30613';
$logo = is_file(__DIR__ . '/assets/img/logo.webp') ? 'assets/img/logo.webp' : S('logo');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= h($theme) ?>">
<meta name="robots" content="noindex">
<title><?= h($name) ?> · Order from your table</title>
<link rel="icon" href="assets/img/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Fraunces:ital,opsz,wght@1,9..144,600&family=Anek+Bangla:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@700&text=%E0%A7%B3&display=swap" rel="stylesheet">
<link rel="preload" as="image" href="assets/img/banner1.webp">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VER ?>">
<style>:root{--ac:<?= h($theme) ?>}</style>
</head>
<body>
<?php if (!$t): ?>
<main class="landing">
  <div class="land-card">
    <?php if ($logo): ?><img src="<?= h($logo) ?>" alt="<?= h($name) ?>" class="land-logo"><?php endif; ?>
    <h1>Order right from your table</h1>
    <p>Scan the <b>QR code</b> on your table, or tap your phone on the <b>NFC tag</b>. The menu opens, you order and pay, and we bring it to you.</p>
    <div class="land-steps"><span>1 · Scan</span><span>2 · Order</span><span>3 · Pay</span><span>4 · Enjoy</span></div>
  </div>
  <?= credit_html() ?>
</main>
<?php else: ?>
<div id="app" data-t="<?= h($t) ?>">
  <header class="top">
    <div class="brand"><span class="logo" id="logo"></span><div><b id="shopName"><?= h($name) ?></b><small id="tagline"><?= h(S('tagline')) ?></small></div></div>
    <div class="tright"><span class="tchip" id="tableChip" hidden>…</span><button class="mchip" id="menuBtn" aria-label="Open full menu"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>Menu</button><button class="hav" id="hAv" aria-label="My profile" hidden></button></div>
  </header>

  <!-- MENU -->
  <section class="view on" id="v-menu">
    <div class="h5top"><span class="h5gm" id="h5gm"><i></i>Welcome</span><h1 class="h5hi" id="h5hi">What's your<br><em>sweet treat</em> today?</h1><div class="search"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="q" type="search" placeholder="Search biryani, burger, dessert…" autocomplete="off"></div>
    <button class="stamp" id="loyalBanner" hidden></button></div>

    <div class="slider" id="slider">
      <div class="slides" id="slides">
        <a class="slide" data-c="3" style="background-image:url(assets/img/banner1.webp)"><div><span class="kick">New · Grill</span><h1>Double<br>Smash Burger</h1><em>Two patties, double cheese</em><b class="cta">Order now</b></div></a>
        <a class="slide" data-c="5" style="background-image:url(assets/img/banner2.webp)"><div><span class="kick">Best seller</span><h1>Chocolate<br>Sundae</h1><em>Cookies, cream and chocolate</em><b class="cta">Order now</b></div></a>
        <a class="slide" data-c="1" style="background-image:url(assets/img/banner3.webp)"><div><span class="kick">Chef special</span><h1>Kacchi<br>Special</h1><em>Slow-cooked, dum style</em><b class="cta">Order now</b></div></a>
      </div>
      <div class="sdots" id="sdots"><i class="on"></i><i></i><i></i></div>
    </div>


    <div class="circles" id="circles"></div>
    <nav class="cats" id="cats"></nav>

    <div id="againWrap" hidden></div><div id="favWrap" hidden><div class="sec-h"><h2>Your favourites</h2></div><div class="pop" id="favRow"></div></div>
    <div id="popWrap"><div class="sec-h"><h2>Best sellers</h2></div><div class="pop" id="pop"></div></div>
    <div id="menuList"></div>
    <div class="empty" id="noRes" hidden><i>🔍</i>Nothing found. Try another word.</div>
    <div class="pad"><?= credit_html() ?></div>
    <div class="spacer"></div>
  </section>

  <!-- MY ORDER -->
  <section class="view" id="v-table">
    <div class="pad">
      <h2 class="ttl">My order <span id="tName"></span></h2>
      <p class="muted" id="tDesc">Orders from this table.</p>
      <div class="svc">
        <button data-call="waiter"><i class="ic"><svg viewBox="0 0 24 24"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0"/></svg></i>Call staff</button>
        <button data-call="water"><i class="ic"><svg viewBox="0 0 24 24"><path d="M12 3s6 6.6 6 11a6 6 0 0 1-12 0c0-4.4 6-11 6-11z"/></svg></i>Water</button>
        <button data-call="bill"><i class="ic"><svg viewBox="0 0 24 24"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3"/></svg></i>Bill</button>
      </div>
      <div id="tableOrders"></div>
      <div class="tsum" id="tSum" hidden></div>
    </div>
    <div class="spacer"></div>
  </section>

  <!-- GAMES -->
  <section class="view" id="v-games">
    <div class="pad">
      <h2 class="ttl">Play while you wait</h2>
      
      <div class="gtabs"><button class="on" data-g="memory">Memory</button><button data-g="quiz">Quiz</button></div>
      <div id="game"></div>
      <h3 class="sub">Today's leaderboard</h3>
      <ol class="board" id="board"></ol>
    </div>
    <div class="spacer"></div>
  </section>

  <!-- PROFILE -->
  <section class="view" id="v-profile">
    <div id="profBox"><div class="empty"><span class="spin" style="display:inline-block"></span></div></div>
    <div class="spacer"></div>
  </section>

  <!-- MORE -->
  <section class="view" id="v-more">
    <div class="pad">
      <div class="card wifi">
        <div><small>Free Wi-Fi</small><b id="wifiName"></b><span>Password: <code id="wifiPass"></code></span></div>
        <button class="btn sm" id="copyWifi">Copy</button>
      </div>
      <div class="card" id="loyalCard" hidden>
        <h3>🍦 Stamp card</h3>
        <p class="muted" id="loyalText"></p>
        <div class="row"><input id="lPhone" inputmode="numeric" maxlength="14" placeholder="Your mobile number"><button class="btn sm" id="lCheck">Check</button></div>
        <div id="lResult"></div>
      </div>
      <div class="card">
        <h3>Rate us</h3>
        <div class="stars" id="stars"><button data-r="1">★</button><button data-r="2">★</button><button data-r="3">★</button><button data-r="4">★</button><button data-r="5">★</button></div>
        <input id="rName" type="hidden">
        <textarea id="rText" rows="3" placeholder="How was everything today?"></textarea>
        <button class="btn full" id="rSend">Send review</button>
      </div>
      <div class="card contact"><h3>Contact</h3><p id="cInfo"></p></div>
      <?= credit_html() ?>
    </div>
    <div class="spacer"></div>
  </section>

  <button class="aifab" id="aiFab" aria-label="Ask AI" hidden><span>✨</span><b>Ask AI</b></button>
  <button class="cartbar" id="cartBar" hidden><span class="cb-n" id="cbCount"></span><b>View cart</b><span id="cbTotal"></span></button>

  <nav class="tabs">
    <button class="on" data-v="menu"><svg viewBox="0 0 24 24"><path d="M3 10.5 12 4l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>Menu</button>
    <button data-v="table"><svg viewBox="0 0 24 24"><path d="M6 7h12l-1 13H7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>My order<i class="dot" id="tDot" hidden></i></button>
    <button data-v="games"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="11" rx="4"/><path d="M8 11v3M6.5 12.5h3M15 12h.01M17 14h.01"/></svg>Games</button>
    <button data-v="profile"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>Profile</button>
    <button data-v="more"><svg viewBox="0 0 24 24"><circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/></svg>More</button>
  </nav>

  <div class="scrim" id="scrim"></div>
  <div class="sheet" id="sheet" role="dialog" aria-modal="true"><div class="grab"></div><div id="sheetBody"></div></div>
  <div class="toast" id="toast"></div>
</div>
<script src="assets/app.js?v=<?= APP_VER ?>"></script>
<?php endif; ?>
</body>
</html>
