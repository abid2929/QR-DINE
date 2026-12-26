(() => {
'use strict';
const $ = s => document.querySelector(s), $$ = s => [...document.querySelectorAll(s)];
const T = $('#app').dataset.t;
const tk = n => '৳' + Number(n).toLocaleString('en-IN');
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const LS = {get:(k,d)=>{try{return JSON.parse(localStorage.getItem('tqr_'+k))??d}catch(e){return d}},set:(k,v)=>localStorage.setItem('tqr_'+k,JSON.stringify(v))};
let device = LS.get('device'); if (!device) { device = Math.random().toString(36).slice(2, 12); LS.set('device', device); }

const api = async (a, body, q = '') => {
  const r = await fetch('api.php?a=' + a + '&t=' + T + '&device=' + device + q, body ? {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...body, t:T, device})} : {cache:'no-store'});
  return r.json().catch(() => ({ok:false,msg:'Network problem, please try again'}));
};
const toast = (m, err) => { const t = $('#toast'); t.textContent = m; t.className = 'toast on' + (err ? ' err' : ''); clearTimeout(toast.h); toast.h = setTimeout(() => t.className = 'toast', 2600); };
const copy = (txt, msg) => { (navigator.clipboard?.writeText(txt) || Promise.reject()).catch(() => { const i = document.createElement('textarea'); i.value = txt; document.body.appendChild(i); i.select(); document.execCommand('copy'); i.remove(); }); toast(msg || 'Copied'); };

let M = null;
let cart = LS.get('cart_' + T, {});
const me = LS.get('me', {name:'', phone:'', email:''});

function wipeMe() {
  Object.keys(localStorage).filter(k => k.startsWith('tqr_') && k !== 'tqr_device').forEach(k => localStorage.removeItem(k));
  try { sessionStorage.clear(); } catch (e) {}
  location.replace(location.pathname + location.search);
}
window.addEventListener('pageshow', e => { if (e.persisted && me.phone && !LS.get('me', {}).phone) location.reload(); });
const byId = id => M.items.find(i => i.id === +id);

/* ---------- sheet ---------- */
let sheetLocked = false;
const sheet = {
  open(html, lock) { sheetLocked = !!lock; $('#sheet').classList.remove('center', 'g2s'); $('#sheet').classList.toggle('gate', !!lock); $('#scrim').classList.toggle('gate', !!lock); document.body.classList.toggle('gated', !!lock); $('#sheetBody').innerHTML = html; $('#sheet').scrollTop = 0; $('#sheet').classList.add('on'); $('#scrim').classList.add('on'); document.body.classList.add('noscroll'); },
  close() { sheetLocked = false; $('#sheet').classList.remove('center', 'g2s'); $('#sheet').classList.remove('gate'); $('#scrim').classList.remove('gate'); document.body.classList.remove('gated'); $('#sheet').classList.remove('on'); $('#scrim').classList.remove('on'); document.body.classList.remove('noscroll'); clearInterval(watch.h); }
};
$('#scrim').onclick = () => { if (!sheetLocked) sheet.close(); };

/* ---------- tabs ---------- */
function go(v) {
  $$('.view').forEach(x => x.classList.toggle('on', x.id === 'v-' + v));
  $$('.tabs button').forEach(b => b.classList.toggle('on', b.dataset.v === v));
  window.scrollTo(0, 0);
  if (v === 'table') loadTable();
  if (v === 'games') { renderGame(); loadBoard(); }
  if (v === 'profile') loadProfile();
  renderCartBar();
}
$$('.tabs button').forEach(b => b.onclick = () => go(b.dataset.v));

/* ---------- banner slider ---------- */
(() => {
  const sl = $('#slides'), dots = $$('#sdots i'); let n = 0;
  const step = () => { const a = sl.children; return a.length > 1 ? a[1].offsetLeft - a[0].offsetLeft : sl.clientWidth; };
  const per = () => Math.max(1, Math.round(sl.clientWidth / step()));
  const last = () => Math.max(0, dots.length - Math.max(1, Math.round(sl.clientWidth / step())));
  const show = i => { n = i > last() ? 0 : i < 0 ? last() : i; sl.scrollTo({left: step() * n, behavior: 'smooth'}); mark(); };
  const mark = () => { const k = per(), pages = Math.ceil(dots.length / k), atEnd = sl.scrollLeft >= sl.scrollWidth - sl.clientWidth - 4, pg = atEnd ? pages - 1 : Math.min(pages - 1, Math.round(n / k)); dots.forEach((d, j) => { d.hidden = j >= pages; d.classList.toggle('on', j === pg); }); };
  sl.addEventListener('scroll', () => { n = Math.round(sl.scrollLeft / step()); mark(); }, {passive:true}); addEventListener('resize', mark); mark();
  setInterval(() => { if (document.visibilityState === 'visible' && $('#v-menu').classList.contains('on')) { const k = per(), nx = n + k; show(nx > last() ? 0 : nx); } }, 4500);
  $$('.slide').forEach(s => { s.onclick = () => showCat(s.dataset.c);
    const m = (s.style.backgroundImage || '').match(/url\(["']?([^"')]+)/); if (!m) return;
    const b = document.createElement('i'); b.className = 'sbg'; b.setAttribute('aria-hidden', 'true'); b.style.backgroundImage = `url("${m[1]}")`; s.prepend(b);
    const im = new Image(); im.onload = () => { s.style.setProperty('--r', (im.naturalWidth / im.naturalHeight).toFixed(3));
      try { const c = document.createElement('canvas'); c.width = c.height = 1; const x = c.getContext('2d'); x.drawImage(im, 0, 0, im.naturalWidth * .04, im.naturalHeight * .35, 0, 0, 1, 1); const d = x.getImageData(0, 0, 1, 1).data; s.style.setProperty('--bc', `rgb(${d[0]},${d[1]},${d[2]})`); } catch (e) {} };
      im.src = m[1]; });
})();

/* ---------- menu ---------- */
async function init() {
  M = await api('menu');
  if (!M.ok) { $('#menuList').innerHTML = `<div class="empty"><i>📷</i>${esc(M.msg)}</div>`; $('#tableChip').textContent = '—'; return; }
  const s = M.shop;
  $('#shopName').textContent = s.name; $('#tagline').textContent = s.tagline;
  $('#logo').innerHTML = s.logo ? `<img src="${esc(s.logo)}" alt="">` : esc(s.name.slice(0, 1));
  $('#tableChip').innerHTML = M.table.outside ? '🌳 Outside' : '🪑 ' + esc(M.table.name);
  $('#tName').textContent = !M.table.name ? '' : M.table.outside ? '· Outside' : '· ' + M.table.name;
  if (!M.table.on) { $('#tDesc').hidden = true; const cr = $('[data-call]')?.parentElement; if (cr) cr.hidden = true; }
  $('#wifiName').textContent = s.wifi_name; $('#wifiPass').textContent = s.wifi_pass;
  $('#cInfo').innerHTML = esc(s.name) + (/\d{6}/.test(s.phone || '') && !/X/i.test(s.phone) ? `<br><a href="tel:${esc(s.phone)}">${esc(s.phone)}</a>` : '') + (s.address ? `<br>${esc(s.address)}` : '');
  document.title = s.name + (M.table.name ? ' · ' + M.table.name : '');
  if (M.table.outside) $('#tDesc').textContent = 'Outside seating';
  Object.keys(cart).forEach(id => { if (!byId(id)) delete cart[id]; });
  renderMenu(); renderLoyalBanner(); renderCartBar();
  $('#loyalCard').hidden = true;
  $('#loyalText').innerHTML = `${M.loyal.days} days in a row = <b>${esc(M.loyal.reward)}</b>`;
  if (me.phone) $('#lPhone').value = me.phone;
  pollTable(); renderAv();
  if (me.phone && !me.at) { me.at = Date.now(); LS.set('me', me); }
  // let the guest look at the menu first, then ask them to log in
  const gskip = (() => { try { return sessionStorage.getItem('tqr_gskip'); } catch (e) { return null; } })();
  if (gskip) {}
  else if (!me.phone || !me.email) { const tryGate = () => { if (me.phone && me.email) return; if (document.querySelector('#sheet.on')) { gateT = setTimeout(tryGate, 2500); return; } openRegister(); }; gateT = setTimeout(tryGate, GATE_SEC * 1000); }
  else if (Date.now() - me.at > LOGIN_DAYS * 864e5) gateT = setTimeout(openLogin, GATE_SEC * 1000);
  else if (LS.get('seen', '') !== todayKey()) setTimeout(() => showWelcome(me.name, true), 500);
  else setTimeout(showPopup, 700);
  LS.set('seen', todayKey());
}
const todayKey = () => new Date().toLocaleDateString('en-CA');
/* sign-up / login screen: photo on top, dark form below */
function gateImg() {
  const it = M.items.find(i => /sundae_choco/.test(i.img || '')) || M.items.find(i => i.popular) || M.items[0];
  return M.shop.gate_img || (it ? it.img : '');
}
function gateOpen(head, body) {
  const img = gateImg();
  sheet.open(`<div class="g2"><div class="g2-ph"${img ? ` style="background-image:url('${esc(img)}')"` : ''}></div>
    <div class="g2-brand">${M.shop.logo ? `<img src="${esc(M.shop.logo)}" alt="">` : ''}<b>${esc(M.shop.name)}</b></div>
    <div class="g2-body"><div class="g2-h">${head}</div>${body}</div></div><button type="button" class="g2-x" id="gX" aria-label="Close"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>`, true);
  $('#sheet').classList.add('g2s'); $('#gX').onclick = gateClose;
}
/* login once per device; after 30 days only number OR Gmail is asked again */
const LOGIN_DAYS = 30;
function openLogin() {
  gateOpen(`<h2>Welcome back${me.name ? `, <em>${esc(firstName(me.name))}</em>` : ''}.</h2><p>Number or Gmail</p>`,
    `<div class="field"><label>Mobile number or Gmail</label><input id="gId" autocomplete="username" placeholder="01XXXXXXXXX or you@gmail.com"></div>
    <button class="btn ac full" id="gGo">Continue</button>
    <button class="btn ghost full" id="gNew">I'm new here</button>`);
  $('#gNew').onclick = () => { Object.assign(me, {name:'', phone:'', email:''}); openRegister(); };
  $('#gGo').onclick = async () => {
    let id = $('#gId').value.trim();
    if (!id.includes('@')) { id = bdPhone(id); if (!/^01[3-9]\d{8}$/.test(id)) return toast('Enter your number or Gmail', 1); }
    else if (!/^\S+@\S+\.\S+$/.test(id)) return toast('Enter a valid Gmail', 1);
    const b = $('#gGo'); b.disabled = true; b.classList.add('busy');
    const r = await api('login', {id});
    b.disabled = false; b.classList.remove('busy');
    if (!r.ok) { toast(r.msg || 'Not found', 1); if (r.new) { Object.assign(me, id.includes('@') ? {email:id, phone:''} : {phone:id, email:''}); openRegister(); } return; }
    Object.assign(me, {name:r.name, phone:r.phone, email:r.email || me.email, at:Date.now(), key:r.key || '', photo:r.photo || ''}); LS.set('me', me); renderAv();
    if (!me.email) return openRegister();
    renderLoyalBanner(); if (WANTPAY) { WANTPAY = 0; sheet.close(); toast('Welcome back, ' + firstName(r.name) + '!'); setTimeout(() => { openCart(); setTimeout(() => { const b = document.getElementById('toPay'); b && b.click(); }, 350); }, 300); } else showWelcome(r.name, true);
  };
}

function itemCtl(i) {
  const q = cart[i.id] || 0;
  return q ? `<div class="qty" data-id="${i.id}"><button data-d="-1" aria-label="Less">−</button><b>${q}</b><button data-d="1" aria-label="More">+</button></div>`
           : `<button class="add" data-add="${i.id}" aria-label="Add ${esc(i.name)}">+</button>`;
}
const card = i => `<div class="pcard" data-i="${i.id}" data-name="${esc((i.name + ' ' + i.descr).toLowerCase())}">
  <button class="fav" data-fav="${i.id}" aria-label="Save to favourites"><svg viewBox="0 0 24 24"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.6 1.2 5.2 3 1.6-1.8 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.3C19.5 16.4 12 21 12 21z"/></svg></button>
  <button class="pimg" data-open="${i.id}" aria-label="${esc(i.name)}${i.popular ? ' Best seller' : ''}"><img src="${esc(TH(i.img))}" alt="" loading="lazy" width="300" height="300">${i.popular ? '<span class="badge">Best seller</span>' : ''}</button>
  <div class="pbody"><h3 data-open="${i.id}">${esc(i.name)}</h3><p>${esc(i.descr)}</p>
  <div class="pfoot"><span class="price">${tk(i.price)}</span><span class="ctl" data-ctl="${i.id}">${itemCtl(i)}</span></div></div></div>`;
const CAT_TAG = {}, CAT_TAG_OLD = {'ai-scream':'Soft serve cones', 'sund-ai':'Sundae cups with toppings', 'ai-frappe':'Icy blended frappes', 'milk tea & boba':'Milk tea with chewy pearls', 'fruit tea & lemonade':'Fresh, fruity and cool', 'ai-coffee':'Hot and iced coffee', 'toppings':'Make it extra', 'biryani & rice':'Rice favourites', 'curry':'Rich gravies', 'grill & fast food':'Burgers, wraps and kebabs', 'salads & bowls':'Light and fresh', 'desserts':'Something sweet', 'drinks':'Hot and cold drinks'};
function renderMenu() {
  const first = c => M.items.find(i => i.cat_id === +c.id);
  $('#circles').innerHTML = M.cats.filter(first).map(c => `<button data-c="${c.id}"><span><img src="${esc(TH(first(c).img))}" alt="" loading="lazy"></span>${esc(c.name.replace(/\s*[\u0980-\u09FF].*$/, '') || c.name)}</button>`).join('');
  $('#cats').innerHTML = `<button data-c="all" class="${CUR === 'all' ? 'on' : ''}">All</button>` + M.cats.filter(first).map((c, n) => `<button data-c="${c.id}" class="${String(c.id) === CUR ? 'on' : ''}">${esc(c.name.replace(/\s*[\u0980-\u09FF].*$/, '') || c.name)}</button>`).join('');
  const pop = M.items.filter(i => i.popular);
  $('#popWrap').hidden = !pop.length;
  $('#pop').innerHTML = pop.map(card).join('');
  $('#menuList').innerHTML = M.cats.map(c => {
    const its = M.items.filter(i => i.cat_id === +c.id); if (!its.length) return '';
    const bn = (c.name.match(/[\u0980-\u09FF].*$/) || [''])[0];
    const nm = c.name.replace(/\s*[\u0980-\u09FF].*$/, '') || c.name, tag = CAT_TAG[nm.toLowerCase()] || '';
    return `<section class="catblock" id="c${c.id}"><div class="cat-h"><span class="cat-img"><img src="${esc(TH(its[0].img))}" alt="" loading="lazy"></span><div class="cat-t"><h2>${esc(nm)}</h2>${tag ? `<p>${esc(tag)}</p>` : ''}</div><span class="cat-n">${its.length} item${its.length > 1 ? 's' : ''}</span></div><div class="grid">${its.map(card).join('')}</div></section>`;
  }).join('');
  renderFav(); renderAgain(); if (CUR !== 'all') showCat(CUR, 0, 1);
}
function refreshCtl(id) { $$(`[data-ctl="${id}"]`).forEach(el => el.innerHTML = itemCtl(byId(id))); }
function setQty(id, q) {
  q = Math.max(0, Math.min(20, q));
  if (q) cart[id] = q; else delete cart[id];
  LS.set('cart_' + T, cart); refreshCtl(id); renderCartBar();
  const cb = $('#cartBar'); cb.classList.remove('pop'); void cb.offsetWidth; cb.classList.add('pop');
}
document.addEventListener('click', e => {
  const a = e.target.closest('[data-add]'); if (a) { const c = a.closest('.pcard,.pop > *,[data-i],.bk-it,li'), im = c && c.querySelector('img'); setQty(+a.dataset.add, 1); flyToCart(im); return; }
  const d = e.target.closest('.qty [data-d]'); if (d) { const id = +d.closest('.qty').dataset.id, dc = !d.closest('#sheet') && +d.dataset.d > 0 && d.closest('.pcard,.pop > *,[data-i]'), dim = dc && dc.querySelector('img'); setQty(id, (cart[id] || 0) + +d.dataset.d); if (dim) flyToCart(dim); if ($('#cartList')) renderCart(); return; }
  const o = e.target.closest('[data-open]'); if (o) { openItem(+o.dataset.open); return; }
  const c = e.target.closest('.cats button, .circles button'); if (c) showCat(c.dataset.c);
});
// highlight category chip while scrolling
const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { const id = en.target.id.slice(1); $$('.cats button').forEach(b => b.classList.toggle('on', b.dataset.c === id)); $(`.cats button[data-c="${id}"]`)?.scrollIntoView({inline:'center', block:'nearest'}); } }), {rootMargin:'-45% 0px -50% 0px'});
/* v1.9.8 category view: a chip shows only that category, sliding sideways (owner) */
let CUR = 'all';
function catOrder() { return ['all'].concat(M.cats.filter(c => M.items.some(i => i.cat_id === +c.id)).map(c => String(c.id))); }
function showCat(id, dir, quiet) {
  id = String(id || 'all'); const ord = catOrder(); if (!ord.includes(id)) id = 'all';
  const prev = CUR; CUR = id;
  if (dir === undefined) dir = ord.indexOf(id) >= ord.indexOf(prev) ? 1 : -1;
  const q = $('#q'); if (q && q.value) { q.value = ''; q.dispatchEvent(new Event('input')); }
  document.body.classList.toggle('catmode', id !== 'all');
  $$('#menuList .catblock').forEach(b => b.hidden = id !== 'all' && b.id !== 'c' + id);
  $$('.cats button').forEach(b => b.classList.toggle('on', b.dataset.c === id));
  const chip = $(`.cats button[data-c="${id}"]`); if (chip) { const n = $('#cats'); n.scrollTo({left: chip.offsetLeft - (n.clientWidth - chip.offsetWidth) / 2, behavior: quiet ? 'auto' : 'smooth'}); }
  if (quiet) return;
  if (id !== 'all' && prev === 'all') history.pushState({cat: 1}, '');
  if (id === 'all' && prev !== 'all' && history.state && history.state.cat) history.back();
  const v = $('#menuList'); v.classList.remove('sl-l', 'sl-r'); void v.offsetWidth; if (prev !== id) v.classList.add(dir > 0 ? 'sl-l' : 'sl-r');
  window.scrollTo({top: 0, behavior: 'auto'});
}
addEventListener('popstate', () => { if (CUR !== 'all') showCat('all', -1); });
(() => { let x0 = null, y0, t0; const el = document.getElementById('menuList');
  el.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; t0 = Date.now(); }, {passive: true});
  el.addEventListener('touchend', e => { if (x0 === null || !M || !M.ok) return; const dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0; x0 = null;
    if (Math.abs(dx) < 70 || Math.abs(dx) < Math.abs(dy) * 1.6 || Date.now() - t0 > 700) return;
    const ord = catOrder(), i = ord.indexOf(CUR), n = i + (dx < 0 ? 1 : -1); if (n >= 0 && n < ord.length) showCat(ord[n], dx < 0 ? 1 : -1); }, {passive: true});
})();
/* ---------- v1.9: drink options, favourites, order again ---------- */
const DRINK_RE = /tea|coffee|cappuccino|winter|frappe|lemon|boba|drink|juice|lassi|shake|float|latte|squash/i;
const isDrink = i => { const c = M.cats.find(c => +c.id === i.cat_id); return DRINK_RE.test((c ? c.name : '') + ' ' + i.name) && !/ice ?cream|scream|sund/i.test(c ? c.name : ''); };
const isHot = i => { const c = M.cats.find(c => +c.id === i.cat_id); return /\bhot\b/i.test(i.name) || /winter|hot/i.test(c ? c.name : ''); };
const SUGAR = ['0%', '50%', '100%'], ICE = ['Less ice', 'Normal ice'];
let OPTS = LS.get('opts_' + T, {});
const optOf = i => Object.assign({sugar:'100%', ice:'Normal ice', size:'Regular'}, OPTS[i.id] || {});
const bigOf = i => { if (+i.price_l > 0) return +i.price_l; const m = /Large\s*৳\s*(\d+)/.exec(i.descr || ''); return m ? +m[1] : 0; };
const isBig = i => bigOf(i) > 0 && optOf(i).size === 'Large';
const priceOf = i => isBig(i) ? bigOf(i) : i.price;
const descOf = i => (i.descr || '').replace(/\s*·?\s*Large\s*৳\s*\d+/, '');
const optText = i => { if (!isDrink(i)) return bigOf(i) ? (isBig(i) ? 'L size' : 'M size') : ''; const o = optOf(i); return (bigOf(i) ? (o.size === 'Large' ? 'L size' : 'M size') + ' · ' : '') + 'Sugar ' + o.sugar + (isHot(i) ? ' · Hot' : ' · ' + o.ice); };
const optsNote = () => cartLines().filter(l => isDrink(l) || bigOf(l)).map(l => `${l.name} x${l.qty}: ${optText(l)}`).join('; ');
let FAV = LS.get('fav', []);
function renderFav() {
  const its = FAV.map(byId).filter(Boolean);
  $('#favWrap').hidden = !its.length;
  $('#favRow').innerHTML = its.map(card).join('');
  $$('[data-fav]').forEach(b => b.classList.toggle('on', FAV.includes(+b.dataset.fav)));
}
document.addEventListener('click', e => {
  const f = e.target.closest('[data-fav]'); if (!f) return;
  e.stopPropagation(); const id = +f.dataset.fav;
  FAV = FAV.includes(id) ? FAV.filter(x => x !== id) : [id, ...FAV]; LS.set('fav', FAV.slice(0, 30));
  renderFav(); toast(FAV.includes(id) ? '♥ Saved to favourites' : 'Removed from favourites');
}, true);
function saveLast(id) {
  const last = LS.get('last_orders', []);
  last.unshift({id, at:Date.now(), items:Object.entries(cart).map(([k, q]) => [+k, q])});
  LS.set('last_orders', last.slice(0, 10));
}
function renderAgain() {
  const box = $('#againWrap'); box.hidden = true; return; /* owner: removed from home (Dec 26) */
  const o = LS.get('last_orders', [])[0];
  const its = o ? o.items.map(([id, q]) => ({...byId(id), qty:q})).filter(x => x.id) : [];
  if (!its.length) { box.hidden = true; return; }
  box.hidden = false;
  box.innerHTML = `<div class="again"><div class="ag-t"><small>Order again</small><b>Your last order</b><span>${its.map(i => esc(i.name) + (i.qty > 1 ? ' ×' + i.qty : '')).join(', ')}</span></div>
    <div class="ag-imgs">${its.slice(0, 3).map(i => `<img src="${esc(TH(i.img))}" alt="">`).join('')}</div><button class="ag-go" id="agGo">Add all · ${tk(its.reduce((s, i) => s + i.price * i.qty, 0))}</button></div>`;
  $('#agGo').onclick = () => { its.forEach(i => { cart[i.id] = Math.min(20, (cart[i.id] || 0) + i.qty); }); LS.set('cart_' + T, cart); renderMenu(); renderCartBar(); toast('Added to your cart'); openCart(); };
}

/* ---------- menu chart ---------- */
function openChart() {
  const first = c => M.items.find(i => i.cat_id === +c.id);
  const cats = M.cats.filter(first), nm = c => c.name.replace(/\s*[\u0980-\u09FF].*$/, '') || c.name;
  sheet.open(`<div class="mc">
    <div class="mc-head"><div><small>${esc(M.shop.name)}${M.table.name ? ' · ' + esc(M.table.name) : ''}</small><h2>Our Menu</h2><p>${M.items.length} items</p></div><button class="mc-x" id="mcX" aria-label="Close">✕</button></div>
    <div class="mc-jump">${cats.map(c => `<button data-j="${c.id}">${esc(nm(c))}</button>`).join('')}</div>
    ${cats.map(c => { const its = M.items.filter(i => i.cat_id === +c.id);
      return `<section class="mc-cat" id="mc${c.id}"><button class="mc-ch" data-gc="${c.id}"><img src="${esc(TH(its[0].img))}" alt="" loading="lazy"><b>${esc(nm(c))}</b><span>${its.length}</span><i>View all ›</i></button>
      ${its.map(i => `<button class="mc-row" data-go="${i.id}"><img src="${esc(TH(i.img))}" alt="" loading="lazy"><span class="mc-n"><b>${esc(i.name)}</b>${i.popular ? '<em>Best seller</em>' : ''}</span><span class="mc-dots"></span><span class="mc-p">${tk(i.price)}</span><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>`).join('')}</section>`; }).join('')}</div>`);
  $('#mcX').onclick = () => sheet.close();
  $$('.mc-jump button').forEach(b => b.onclick = () => { const t = $('#mc' + b.dataset.j); $('#sheet').scrollTo({top:t.offsetTop - 60, behavior:'smooth'}); });
  const clearQ = () => { const q = $('#q'); if (q.value) { q.value = ''; q.dispatchEvent(new Event('input')); } go('menu'); sheet.close(); };
  $$('.mc-ch').forEach(b => b.onclick = () => { clearQ(); setTimeout(() => showCat(b.dataset.gc), 250); });
  $$('.mc-row').forEach(b => b.onclick = () => { clearQ(); setTimeout(() => {
    const it = byId(+b.dataset.go); if (it) showCat(it.cat_id);
    const el = $(`#menuList .pcard[data-i="${b.dataset.go}"]`); if (!el) return openItem(+b.dataset.go);
    el.scrollIntoView({behavior:'smooth', block:'center'}); el.classList.remove('flash'); void el.offsetWidth; el.classList.add('flash');
  }, 250); });
}
if ($('#menuBtn')) $('#menuBtn').onclick = () => { if (M && M.ok) openChart(); };
// search
$('#q').addEventListener('input', () => {
  const q = $('#q').value.trim().toLowerCase();
  if (q && CUR !== 'all') { CUR = 'all'; document.body.classList.toggle('catmode', false); $$('.cats button').forEach(b => b.classList.toggle('on', b.dataset.c === 'all')); }
  let hits = 0;
  $$('#menuList .pcard').forEach(c => { const ok = !q || c.dataset.name.includes(q); c.hidden = !ok; if (ok) hits++; });
  $$('#menuList .catblock').forEach(b => b.hidden = ![...b.querySelectorAll('.pcard')].some(c => !c.hidden));
  ['#slider', '#circles', '#popWrap', '#loyalBanner'].forEach(s => $(s).classList.toggle('hide', !!q));
  $('#noRes').hidden = !q || hits > 0;
});
function openItem(id) {
  const i = byId(id), dr = isDrink(i);
  const grp = (k, title, list, hint) => `<div class="opt"><div class="opt-h"><b>${title}</b><small>${hint}</small></div><div class="chips2" data-o="${k}">${list.map(v => `<button data-v="${v}">${v}</button>`).join('')}</div></div>`;
  sheet.open(`<div class="detail2"><div class="d-img"><img src="${esc(i.img)}" alt="">${i.popular ? '<span class="badge">Best seller</span>' : ''}<button class="fav ${FAV.includes(i.id) ? 'on' : ''}" data-fav="${i.id}" aria-label="Save to favourites"><svg viewBox="0 0 24 24"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.6 1.2 5.2 3 1.6-1.8 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.3C19.5 16.4 12 21 12 21z"/></svg></button></div>
   <div class="d-b"><div class="d-tr"><h2>${esc(i.name)}</h2><span class="price big" id="dPrice">${tk(priceOf(i))}</span></div><p class="muted">${esc(descOf(i))}</p>
   ${bigOf(i) ? `<div class="opt"><div class="opt-h"><b>Size</b><small></small></div><div class="chips2" data-o="size"><button data-v="Regular">M size · ${tk(i.price)}</button><button data-v="Large">L size · ${tk(bigOf(i))}</button></div></div>` : ''}${dr ? grp('sugar', 'Sugar', SUGAR, '') + (isHot(i) ? '' : grp('ice', 'Ice', ICE, '')) : ''}
   <div class="d-foot"><span class="ctl" data-ctl="${i.id}">${itemCtl(i)}</span><button class="btn ac" id="dBack">${cart[i.id] ? 'Done' : 'Add to order'}</button></div></div></div>`);
  const mark = () => { const o = optOf(i); $$('.chips2').forEach(g => g.querySelectorAll('button').forEach(b => b.classList.toggle('on', o[g.dataset.o] === b.dataset.v))); };
  $$('.chips2 button').forEach(b => b.onclick = () => { OPTS[i.id] = {...optOf(i), [b.parentNode.dataset.o]:b.dataset.v}; LS.set('opts_' + T, OPTS); mark(); $('#dPrice').textContent = tk(priceOf(i)); renderCartBar(); if ($('#cartList')) renderCart(); });
  mark();
  $('#dBack').onclick = () => { if (!cart[i.id]) setQty(i.id, 1); flyToCart($('.detail2 .d-img img')); sheet.close(); };
}

/* ---------- first visit ---------- */
function openRegister() {
  gateOpen(`<h2>${M.loyal.on ? `Your <em>${M.loyal.days}th visit</em> is on us.` : `Welcome to <em>${esc(M.shop.name)}</em>.`}</h2><p>Join in 10 seconds.</p>`,
    `<div class="field"><label>Your name</label><input id="gName" value="${esc(me.name)}" autocomplete="name" placeholder="e.g. Rahim"></div>
    <div class="field"><label>Mobile number</label><input id="gPhone" type="tel" inputmode="tel" maxlength="20" value="${esc(me.phone)}" autocomplete="tel" placeholder="01XXXXXXXXX"></div>
    <div class="field"><label>Gmail</label><input id="gEmail" type="email" value="${esc(me.email)}" autocomplete="email" placeholder="yourname@gmail.com"></div>
    <button class="btn ac full" id="gGo">Continue</button>`);
  $('#gGo').onclick = async () => {
    const name = $('#gName').value.trim(), phone = bdPhone($('#gPhone').value), email = $('#gEmail').value.trim();
    if (!name) return fieldErr($('#gName'), 'Please enter your name');
    if (!/^01[3-9]\d{8}$/.test(phone)) return fieldErr($('#gPhone'), 'Enter a real mobile number (01XXXXXXXXX)');
    { const ge = gmailErr(email); if (ge) return fieldErr($('#gEmail'), ge.msg, ge.fix); }
    const b = $('#gGo'); b.disabled = true; b.classList.add('busy');
    const r = await api('register', {name, phone, email});
    b.disabled = false; b.classList.remove('busy');
    if (!r.ok) return r.field === 'email' ? fieldErr($('#gEmail'), r.msg, r.fix) : toast(r.msg || 'Something went wrong', 1);
    Object.assign(me, {name, phone, email, at:Date.now(), key:r.key || '', photo:r.photo || ''}); LS.set('me', me); renderAv();
    renderLoyalBanner(); if (WANTPAY) { WANTPAY = 0; sheet.close(); toast('Welcome, ' + firstName(name) + '!'); setTimeout(() => { openCart(); setTimeout(() => { const b = document.getElementById('toPay'); b && b.click(); }, 350); }, 300); } else showWelcome(name, false);
  };
}

/* ---------- beautiful welcome after login ---------- */
const GATE_SEC = 12; let gateT = 0, WANTPAY = 0;
function gateClose() { sheet.close(); try { sessionStorage.setItem('tqr_gskip', '1'); } catch (e) {} if (WANTPAY) { WANTPAY = 0; setTimeout(openCart, 300); } }
const needLogin = () => { const out = !me.phone || !me.email || Date.now() - (me.at || 0) > LOGIN_DAYS * 864e5; if (out) { clearTimeout(gateT); (me.phone && me.email ? openLogin : openRegister)(); } return out; };
function showWelcome(name, back) {
  const first = esc(firstName(name));
  const conf = Array.from({length:26}, (_, n) => `<i style="--x:${(n * 37) % 100}%;--d:${(n % 7) * .12}s;--c:${['#e30613','#ffb800','#ff6b74','#1f9d61','#2a7de1','#ff8a3d'][n % 6]};--r:${n * 29}deg"></i>`).join('');
  sheet.open(`<div class="wel"><button class="wel-x" id="wX" aria-label="Close">✕</button><div class="conf">${conf}</div>
    ${M.shop.logo ? `<img class="wel-logo" src="${esc(M.shop.logo)}" alt="">` : ''}
    
    <h2 class="wel-h">${back ? 'Welcome back' : 'Welcome'}, <em>${first}</em>! </h2>
    
    ${M.loyal.on ? (back ? `<div class="wel-card nice" id="wStreak"><b>Keep your streak going</b><span>Day ${M.loyal.days} = ${esc(M.loyal.reward)}</span></div>` : `<div class="wel-card nice"><div class="wc-top"><span class="wc-ic">🎁</span><div><b>Your stamp card</b></div></div>
      <div class="wc-dots">${Array.from({length:M.loyal.days}, (_, n) => n === M.loyal.days - 1 ? '<i class="g">🍦</i>' : `<i class="${n ? '' : 'now'}">${n + 1}</i>`).join('')}</div>
      <p class="wc-foot">Day ${M.loyal.days} = <b>${esc(M.loyal.reward)}</b></p></div>`) : ''}
    <button class="btn ac full" id="wGo">Start ordering →</button></div>`);
  $('#sheet').classList.add('center');
  $('#wGo').onclick = () => { sheet.close(); setTimeout(showPopup, 350); };
  $('#wX').onclick = () => $('#wGo').click();
  if (back && M.loyal.on && me.phone) api('loyalty', null, '&phone=' + me.phone).then(r => {
    const box = $('#wStreak'); if (!r || !r.ok || !box) return;
    if (r.rewards > 0) box.innerHTML = `<b>You have a free ${esc(r.reward)}!</b><span>Add it to your order at checkout.</span>`;
    else if (r.streak > 0) box.innerHTML = `<b>You're on day ${r.streak} of ${r.days} 🔥</b><span>Order today to make it day ${r.streak + 1}. Day ${r.days} = ${esc(r.reward)}.</span>` + stamps(r.streak, r.days);
  });
}

/* ---------- profile (with photo) ---------- */
const avHtml = (photo, name) => photo ? `<img src="${esc(photo)}" alt="">` : `<span>${esc((name || '?').trim().charAt(0).toUpperCase())}</span>`;
function renderAv() { const b = $('#hAv'); if (!b) return; b.hidden = !me.phone; b.innerHTML = avHtml(me.photo, me.name); renderHi(); }
function firstName(s) { const w = String(s || '').trim().split(/\s+/).filter(Boolean); const skip = /^(md\.?|mst\.?|mohammad|mohammed|muhammad|mohd\.?|mosammat|mosammot|most\.?|sk\.?|sheikh|dr\.?|engr\.?)$/i; const k = w.find(x => !skip.test(x)); return k || w[0] || ''; }
function renderHi() { const g = $('#h5gm'); if (!g) return; const n = firstName(me.name); const h = new Date().getHours(); g.innerHTML = `<i></i>${h >= 4 && h < 12 ? 'Good morning' : h >= 12 && h < 17 ? 'Good afternoon' : 'Good evening'}${n ? ', ' + esc(n) : ''}`; }
$('#hAv').onclick = () => go('profile');
async function ensureKey() {
  if (me.key || !me.phone) return;
  const r = await api('login', {id:me.phone});
  if (r.ok) { me.key = r.key; me.photo = r.photo; LS.set('me', me); }
}
async function loadProfile() {
  const box = $('#profBox');
  if (!me.phone) { box.innerHTML = `<div class="pad"><div class="empty"><i>👤</i>Log in to see your profile.</div><button class="btn ac full" id="pIn">Log in</button></div>`; $('#pIn').onclick = openRegister; return; }
  await ensureKey();
  const r = await api('profile', null, `&phone=${me.phone}&key=${encodeURIComponent(me.key || '')}`);
  if (!r.ok) { if (r.relogin) { me.key = ''; LS.set('me', me); openLogin(); } box.innerHTML = `<div class="empty"><i>👤</i>${esc(r.msg || 'Could not load')}</div>`; return; }
  me.photo = r.photo; me.name = r.name; me.email = r.email; LS.set('me', me); renderAv();
  const pct = Math.round(Math.min(r.streak, r.days) / r.days * 100);
  box.innerHTML = `<div class="prof-hero">
      <div class="prof-av"><div class="av-img" id="pAv">${avHtml(r.photo, r.name)}</div>
        <label class="av-cam" aria-label="Change photo"><input type="file" id="pFile" accept="image/*" hidden><svg viewBox="0 0 24 24"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg></label></div>
      <h2>${esc(r.name)}</h2><p>${esc(r.phone)} · ${esc(r.email)}</p>
      <span class="prof-since">Member since ${new Date(r.since + 'T00:00').toLocaleDateString('en-GB', {month:'short', year:'numeric'})}</span>
    </div>
    <div class="pad">
      <div class="prof-stats"><div><b>${r.visits}</b><span>Visits</span></div><div><b>${r.streak}</b><span>Day streak</span></div><div><b>${r.earned}</b><span>Free treats</span></div></div>
      ${M.loyal.on ? `<div class="card prof-stamp"><div class="ps-h"><h3>Stamp card</h3><span>${Math.min(r.streak, r.days)}/${r.days}</span></div>
        <div class="ps-bar"><i style="width:${pct}%"></i></div>${stamps(r.streak, r.days)}
        <p class="muted" style="margin-top:8px">${r.rewards ? `<b style="color:var(--ac)">${r.rewards} free ${esc(r.reward.replace(/^Free\s+/i, ''))} waiting!</b> Add it at checkout.` : `Order ${r.days} days in a row = <b>${esc(r.reward)}</b>.`}</p></div>` : ''}
      <div class="card"><h3>My details</h3>
        <div class="field"><label>Name</label><input id="pName" value="${esc(r.name)}"></div>
        <div class="field"><label>Gmail</label><input id="pEmail" type="email" value="${esc(r.email)}"></div>
        <div class="field"><label>Mobile</label><input value="${esc(r.phone)}" disabled></div>
        <button class="btn full" id="pSave">Save</button>
        ${r.photo ? `<button class="linkbtn" id="pRm">Remove photo</button>` : ''}</div>
      <div class="card"><h3>My orders</h3>${r.orders.length ? r.orders.map(o => `<div class="ph-o"><div><b>${o.serial ? 'Serial ' + o.serial + ' · ' : ''}#${o.id}</b> <small>${o.at.slice(0, 10)} · ${o.at.slice(11, 16)}</small><div class="oi-row">${(o.lines || []).map(l => `<img src="${esc(l.thumb)}" alt="" title="${esc(l.name)} ×${l.qty}" loading="lazy" onerror="this.src='assets/img/logo-icon.webp'">`).join('')}</div><p>${esc(o.items.join(', '))}</p></div><div class="ph-r"><b>${tk(o.total)}</b><span class="pill ${o.status}">${stLabel(o)}</span></div></div>`).join('') : '<p class="muted">No orders yet. Your first one is a tap away! 🍦</p>'}</div>
      <button class="btn ghost full" id="pOut">Log out from this phone</button>
    </div>`;
  const save = async extra => {
    const res = await api('profile', {phone:me.phone, key:me.key, name:$('#pName').value.trim(), email:$('#pEmail').value.trim(), ...extra});
    if (!res.ok) return toast(res.msg || 'Could not save', 1);
    toast('Saved ✓'); loadProfile();
  };
  $('#pSave').onclick = () => save({});
  if ($('#pRm')) $('#pRm').onclick = () => save({photo_remove:1});
  $('#pFile').onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    try { $('#pAv').innerHTML = '<span class="spin"></span>'; await save({photo: await shrink(f)}); } catch (x) { toast('Could not read this photo', 1); loadProfile(); }
  };
  $('#pOut').onclick = () => { if (!confirm('Log out from this phone?')) return; wipeMe(); };
}
/* resize photo on the phone to 320px square before upload */
function shrink(file) {
  return new Promise((ok, bad) => {
    const img = new Image(), url = URL.createObjectURL(file);
    img.onload = () => {
      const s = Math.min(img.width, img.height), c = document.createElement('canvas'); c.width = c.height = 320;
      c.getContext('2d').drawImage(img, (img.width - s) / 2, (img.height - s) / 2, s, s, 0, 0, 320, 320);
      URL.revokeObjectURL(url);
      let d = c.toDataURL('image/webp', .85); if (!d.startsWith('data:image/webp')) d = c.toDataURL('image/jpeg', .85);
      ok(d);
    };
    img.onerror = bad; img.src = url;
  });
}

/* ---------- offer popup (e.g. Winter Offer), once a day ---------- */
function showPopup() {
  const p = M.popup; if (!p || $('#sheet').classList.contains('on')) return;
  const key = todayKey() + p.v; if (LS.get('popup', '') === key) return; LS.set('popup', key);
  const flakes = Array.from({length:14}, (_, n) => `<i style="--x:${(n * 53) % 100}%;--d:${(n % 6) * .6}s;--t:${6 + n % 4}s;--s:${6 + (n * 7) % 8}px">❄</i>`).join('');
  const title = esc(p.title || '').replace(/(\d+\s?%)(\s?off)?/i, '<em>$1$2</em>');
  const pct = ((p.title || '').match(/\d+\s?%/) || [''])[0].replace(/\s/g, '');
  let until = '';
  if (p.until) { const d = new Date(p.until + 'T00:00:00'); if (!isNaN(d)) until = 'Valid till ' + d.toLocaleDateString('en-GB', {day:'numeric', month:'short'}); }
  const o = document.createElement('div'); o.className = 'offer';
  o.innerHTML = p.banner ? `<div class="of-card img"><button class="of-x" aria-label="Close">✕</button><img src="${esc(p.banner)}" alt=""><button class="btn ac full of-go">${esc(p.btn || 'Order now')}</button></div>`
    : `<div class="of-card pro">
      <div class="of-top">${p.img ? `<img src="${esc(p.img)}" alt="">` : ''}<div class="snow">${flakes}</div>
        <span class="of-kick">❄ ${esc(p.kick || 'Special offer')}</span><button class="of-x" aria-label="Close">✕</button>
        ${pct ? `<div class="of-seal"><b>${esc(pct)}</b><span>OFF</span></div>` : ''}</div>
      <div class="of-body"><h2>${title}</h2><p>${esc(p.text || '')}</p>
        ${until ? `<div class="of-meta"><span>${until}</span></div>` : ''}
        <button class="btn ac full of-go">${esc(p.btn || 'Order now')} <span>→</span></button>
        <button class="of-later">Maybe later</button></div></div>`;
  document.body.appendChild(o); requestAnimationFrame(() => o.classList.add('on'));
  const close = () => { o.classList.remove('on'); setTimeout(() => o.remove(), 300); };
  o.onclick = e => { if (e.target === o) close(); };
  o.querySelector('.of-x').onclick = close;
  const later = o.querySelector('.of-later'); if (later) later.onclick = close;
  o.querySelector('.of-go').onclick = () => { close(); if (p.search) { go('menu'); const q = $('#q'); q.value = p.search; q.dispatchEvent(new Event('input')); q.scrollIntoView({behavior:'smooth', block:'center'}); } };
}

/* ---------- cart ---------- */
const cartLines = () => Object.entries(cart).map(([id, q]) => { const i = byId(id); return i ? {...i, price:priceOf(i), qty:q} : {}; }).filter(x => x.id);
const cartTotal = () => cartLines().reduce((s, l) => s + l.qty * l.price, 0);
function renderCartBar() {
  const n = Object.values(cart).reduce((a, b) => a + b, 0);
  const show = n > 0 && $('#v-menu').classList.contains('on');
  $('#cartBar').hidden = !show;
  $('#cbCount').textContent = n; $('#cbTotal').textContent = tk(cartTotal());
  $('#aiFab').hidden = !$('#v-menu').classList.contains('on') || !(M && M.ai);
  $('#aiFab').classList.toggle('up', show);
}
$('#cartBar').onclick = () => openCart();


/* v1.9.9: Gmail + mobile checks with a short note under the field (and tap-to-fix for typos) */
const gmailErr = e => {
  e = String(e || '').trim().toLowerCase(); const m = e.match(/^([^@\s]+)@([^@\s]+)$/);
  if (!m) return {msg: 'Enter your Gmail (name@gmail.com)'};
  const [, u, d] = m, typo = ['gmial.com','gmal.com','gamil.com','gmaill.com','gnail.com','gmail.co','gmail.con','gmail.cm','gmail.om','gmail.comm','gmai.com','gmil.com','gmail.in','gmail.bd','googlemail.com'];
  if (d !== 'gmail.com') { if (typo.includes(d) || /^g\w{2,5}l?\.c\w{0,2}$/.test(d)) { const fix = u + '@gmail.com'; return {msg: 'Did you mean ' + fix + '?', fix}; } return {msg: 'Please use a Gmail address'}; }
  const plain = u.replace(/\./g, '');
  if (!/^[a-z0-9.]+$/.test(u) || u[0] === '.' || u.endsWith('.') || u.includes('..')) return {msg: 'Gmail names use only letters, numbers and dots'};
  if (plain.length < 6 || plain.length > 30) return {msg: 'A Gmail name is 6 to 30 characters'};
  if (!/[a-z]/.test(plain) || /^(.)\1+$/.test(plain) || /^(test|fake|demo|example|sample|asdf|qwer|abcd|xyz|dummy|noemail|nomail|none)/.test(plain) || /^(123456|abcdef|qwerty)/.test(plain)) return {msg: 'Please enter your real Gmail'};
  return null;
};
const fieldErr = (inp, msg, fix) => {
  if (!inp) return; const f = inp.closest('.field') || inp.parentElement; let n = f.querySelector('.ferr');
  if (!msg) { if (n) n.remove(); inp.classList.remove('bad'); return; }
  if (!n) { n = document.createElement('small'); n.className = 'ferr'; f.append(n); }
  n.innerHTML = fix ? `${esc(msg.replace(/ ?Did you mean .*$/, ''))}Did you mean <button type="button" class="ffix">${esc(fix)}</button>?` : esc(msg);
  inp.classList.add('bad');
  const b = n.querySelector('.ffix'); if (b) b.onclick = () => { inp.value = fix; fieldErr(inp); };
  inp.addEventListener('input', () => fieldErr(inp), {once: true});
};

const bdPhone = s => { let d = String(s || '').replace(/[০-৯]/g, c => '০১২৩৪৫৬৭৮৯'.indexOf(c)).replace(/\D/g, ''); if (d.length > 11) d = d.replace(/^0*88/, ''); d = d.replace(/^0+/, '0'); if (/^1[3-9]\d{8}$/.test(d)) d = '0' + d; return d; };

/* add to cart: the photo flies into the cart (owner: "bojha jabe animation hoye") */
window.flyToCart = img => {
  const vis = el => { if (!el || el.hidden) return null; const r = el.getBoundingClientRect(); return r.width && r.bottom > 0 && r.top < innerHeight ? r : null; };
  const tgEl = [document.querySelector('.seg-c'), document.getElementById('hBag'), document.getElementById('cartBar')].find(vis);
  if (!img || !tgEl) return; const a = img.getBoundingClientRect(), b = tgEl.getBoundingClientRect();
  if (!a.width || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const s = Math.min(a.width, a.height, 220), f = document.createElement('img'); f.src = img.currentSrc || img.src; f.className = 'fly';
  Object.assign(f.style, {left: (a.left + a.width / 2 - s / 2) + 'px', top: (a.top + a.height / 2 - s / 2) + 'px', width: s + 'px', height: s + 'px'});
  document.body.append(f);
  const dx = b.left + b.width / 2 - (a.left + a.width / 2), dy = b.top + b.height / 2 - (a.top + a.height / 2), k = 26 / s;
  const an = f.animate([{transform: 'translate(0,0) scale(1)', opacity: 1, borderRadius: '24px'},
    {transform: `translate(${dx * .45}px,${dy * .45 - 60}px) scale(${Math.max(k, .45)})`, opacity: 1, borderRadius: '50%', offset: .45},
    {transform: `translate(${dx}px,${dy}px) scale(${k})`, opacity: .9, borderRadius: '50%'}], {duration: 720, easing: 'cubic-bezier(.45,0,.25,1)'});
  an.onfinish = () => { f.replaceWith(); tgEl.classList.remove('cbump'); void tgEl.offsetWidth; tgEl.classList.add('cbump'); setTimeout(() => tgEl.classList.remove('cbump'), 600); };
};
const TH = s => (s && s.indexOf('assets/img/menu/') === 0) ? s.replace('assets/img/menu/', 'assets/img/menu/s/') : s;
let L = null;
const SHOW_WHO = false; // owner: hide name/number row in cart (set true to bring back)
function openCart() {
  sheet.open(`<h2>Your order</h2><div class="steps"><i class="on"></i><i></i><i></i></div>
    <div id="cartList"></div>
    ${me.phone && SHOW_WHO ? `<div class="who"><span>${esc(me.name || '')} · ${esc(me.phone || '')}</span><button id="editMe">Edit</button></div>` : ''}
    <div id="cLoyal"></div>
    ${M.table.outside ? `<div class="field"><label>Where are you sitting?</label><input id="cPlace" value="${esc(LS.get('place', ''))}" placeholder="e.g. left of the gate, under the red umbrella"></div>` : ''}
    <button class="btn ac full" id="toPay">Go to payment</button>`);
  renderCart();
  if ($('#editMe')) $('#editMe').onclick = openRegister;
  if (me.phone) checkLoyal(me.phone);
  $('#toPay').onclick = () => {
    if (!cartLines().length) return toast('Your cart is empty', 1);
    if (needLogin()) { WANTPAY = 1; return; }
    const place = $('#cPlace') ? $('#cPlace').value.trim() : '';
    if (M.table.outside && !place) return toast('Tell us where you are sitting', 1);
    if (place) LS.set('place', place);
    openPay({note: '', useReward: !!$('#useGift')?.checked, place});
  };
}
function renderCart() {
  const ls = cartLines();
  $('#cartList').innerHTML = ls.length ? ls.map(l => `<div class="cl"><img src="${esc(TH(l.img))}" alt=""><div class="n">${esc(l.name)}<small>${tk(l.price)} × ${l.qty}</small>${isDrink(l) ? `<button class="cl-opt" data-open="${l.id}">${optText(l)} · <u>Change</u></button>` : ''}</div><span class="ctl" data-ctl="${l.id}">${itemCtl(l)}</span></div>`).join('')
    + `<div class="tot"><span>Total</span><span>${tk(cartTotal())}</span></div>` : '<div class="empty"><i>🛒</i>Your cart is empty</div>';
}
async function checkLoyal(phone) {
  if (!M.loyal.on) return;
  L = await api('loyalty', null, '&phone=' + phone);
  if (!L.ok || !$('#cLoyal')) return;
  let h = '';
  if (L.rewards > 0) h += `<label class="gift"><input type="checkbox" id="useGift" checked><span>You have a reward: <b>${esc(L.reward)}</b>. Add it free to this order.</span></label>`;
  const next = L.visited_today ? L.streak : L.streak + 1;
  h += `<div class="lstat">Stamp <b>${L.visited_today ? L.streak : next}/${L.days}</b> · ${esc(L.reward)}</div>`;
  $('#cLoyal').innerHTML = h;
}

/* ---------- payment proof: TrxID, screenshot or last 4 digits ---------- */
let proofMode = 'trx', proofImg = '';
function proofBox(k) {
  proofImg = '';
  return `<div class="p3-proofwrap r5p"><div class="r5p-row">
    <input id="pTrx" autocapitalize="characters" autocomplete="off" placeholder="${k === 'bank' ? 'Reference no.' : (innerWidth < 600 ? 'TrxID' : 'Transaction ID (TrxID)')}">
    <i class="r5p-or" aria-hidden="true">or</i>
    <label class="r5p-shot" id="pfUp"><input type="file" id="pShot" accept="image/*" hidden><svg viewBox="0 0 24 24"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><span>Screenshot</span></label>
  </div><small class="r5p-msg" id="pfMsg"></small></div>`;
}
function wireProof() {
  const msg = $('#pfMsg'), trx = $('#pTrx'); if (!trx) return;
  trx.oninput = () => { msg.textContent = ''; trx.classList.remove('bad'); };
  $('#pShot').onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    try { proofImg = await shrinkShot(f); const l = $('#pfUp'); l.classList.add('done'); l.querySelector('span').textContent = 'Added'; let im = l.querySelector('img'); if (!im) { im = document.createElement('img'); l.prepend(im); } im.src = proofImg; msg.textContent = ''; trx.classList.remove('bad'); }
    catch (x) { toast('Could not read this image', 1); }
  };
}
function shrinkShot(file) {
  return new Promise((ok, bad) => {
    const img = new Image(), url = URL.createObjectURL(file);
    img.onload = () => {
      const sc = Math.min(1, 1100 / Math.max(img.width, img.height)), c = document.createElement('canvas');
      c.width = Math.round(img.width * sc); c.height = Math.round(img.height * sc);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
      let d = c.toDataURL('image/webp', .8); if (!d.startsWith('data:image/webp')) d = c.toDataURL('image/jpeg', .8);
      ok(d);
    };
    img.onerror = bad; img.src = url;
  });
}

/* ---------- payment: pay first ---------- */
const PM = {bkash:{c:'#e2136e', i:'b'}, nagad:{c:'#f6921e', i:'N'}, bank:{c:'#2a4b8d', i:'🏦'}, cash:{c:'#1f9d61', i:'৳'}};
const feeOf = (p, amt) => p && p.fee > 0 ? Math.ceil(amt * p.fee / 100) : 0;
function openPay(opt) {
  const sub = cartTotal(), pm = M.pay; let total = sub;
  if (!pm.length) return toast('Please call staff', 1);
  let method = LS.get('method', pm[0].key); if (!pm.find(p => p.key === method)) method = pm[0].key;
  let stage = 'send';
  const setStage = st => {
    stage = st; const box = $('.pay3'); if (!box) return;
    const p = pm.find(x => x.key === method);
    box.classList.toggle('st-proof', st === 'proof' && p.key !== 'cash');
    $('#place').textContent = p.key === 'cash' ? 'Place order' : `I've sent ${tk(total)}`;
    $('#sheet').scrollTop = 0;
    if (st === 'proof') setTimeout(() => { const i = proofMode === 'trx' ? $('#pTrx') : null; if (i) i.focus(); }, 250);
  };
  const draw = () => {
    const p = pm.find(x => x.key === method);
    const fee = feeOf(p, sub); total = sub + fee;
    $('#payAmt').textContent = tk(total);
    { const ls = cartLines(), shown = ls.slice(0, 3), more = ls.length - shown.length, raw = ls.reduce((a, i) => a + i.price * i.qty, 0);
      $('#payFee').innerHTML = shown.map(i => `<div><span>${esc(i.name)} ×${i.qty}</span><span>${tk(i.price * i.qty)}</span></div>`).join('')
        + (more > 0 ? `<div><span>+${more} more item${more > 1 ? 's' : ''}</span><span>${tk(ls.slice(3).reduce((a, i) => a + i.price * i.qty, 0))}</span></div>` : '')
        + (raw > sub ? `<div><span>Reward</span><span>−${tk(raw - sub)}</span></div>` : '')
        + (fee ? `<div><span>${p.label} charge</span><span>${tk(fee)}</span></div>` : ''); }
    $('#payTot').innerHTML = `<span>Total${M.table && M.table.on && M.table.name ? ' · ' + esc(M.table.name) : ''}</span><b>${tk(total)}</b>`;
    $('.p3-pf').textContent = fee ? `Includes ${p.label} charge ${tk(fee)}` : '';
    let h = '';
    if (p.key === 'cash') {
      h = `<div class="p3-sec"><i>2</i>Pay at the counter</div><div class="payinfo cash"><div class="pi-h"><b>Cash at the counter</b></div>
        <p class="cash-l">Pay <b class="amount">${tk(total)}</b> at the counter. Your order starts once staff confirm.</p></div>`;
    } else if (p.key === 'bank') {
      const rows = String(p.info || '').split('\n').map(l => l.trim()).filter(l => l && !/^a\/?c\s*no/i.test(l)).map(l => { const i = l.indexOf(':'); return i > 0 ? `<div><span>${esc(l.slice(0, i))}</span><b>${esc(l.slice(i + 1).trim())}</b></div>` : `<div class="bk-note">${esc(l)}</div>`; }).join('');
      h = `<div class="payinfo bankt">
        <div class="bk-main">${p.qr ? `<img class="bk-qr" src="${esc(p.qr)}" alt="Bank QR">` : ''}<div class="bk-acc"><small>Account number</small><b>${esc(p.acc)}</b>
        <button class="p3-cpy" data-copy="${esc(p.acc)}"><svg viewBox="0 0 24 24"><path d="M16 1H4a2 2 0 0 0-2 2v14h2V3h12zm3 4H8a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2zm0 16H8V7h11z"/></svg>Copy number</button></div></div>
        ${rows ? `<div class="bk-rows">${rows}</div>` : ''}
        </div>
        ${proofBox('bank')}`;
    } else {
      const merchant = p.type === 'Merchant', act = merchant ? 'Payment' : p.type === 'Agent' ? 'Cash Out' : 'Send Money';
      h = `<div class="p3-sec"><i>2</i>Send money</div>
      <div class="payinfo pro p3card qrbig" style="--pc:${PM[p.key].c}">
        <div class="p3-top"><img class="pi-logo" src="assets/img/pay/${p.key}.svg" alt="${p.label}"><span class="ptype">${esc(p.type)} account</span></div>
        <div class="pi-main">
          ${p.qr ? `<button class="pi-qr" type="button" aria-label="Enlarge QR"><img class="payqr" src="${esc(p.qr)}" alt="${p.label} QR"></button>` : ''}
          <div class="pi-acc r5"><span class="r5-tag"><img src="assets/img/pay/${p.key}.svg" alt="">${esc(p.type)}</span><b class="r5-no">${esc(String(p.no).replace(/^(\d{5})(\d{6})$/, '$1-$2'))}</b><span class="r5-nm">${esc(p.acname || M.shop.name)}</span><button class="p3-cpy r5-cpy" data-copy="${esc(p.no)}"><svg viewBox="0 0 24 24"><path d="M16 1H4a2 2 0 0 0-2 2v14h2V3h12zm3 4H8a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2zm0 16H8V7h11z"/></svg>Copy number</button></div>
        </div>
      </div>
        ${proofBox(p.key)}`;
    }
    $('#payBox').innerHTML = h;
    $$('.payqr').forEach(q => q.onclick = () => q.classList.toggle('big'));
    
    { $$('.p3-proofwrap').forEach(x => { if (!x.closest('#payBox')) x.remove(); }); const pw = $('#payBox .p3-proofwrap'), pmb = $('.pm'); if (pw && pmb && $('.pay3.rcpt')) pmb.after(pw); }
    if (p.key !== 'cash') wireProof();
    setStage('send');
    $$('.pm button').forEach(b => b.classList.toggle('on', b.dataset.m === method));
  };
  sheet.open(`<div class="pay3">
    <div class="p3-head"><button class="p3-back" id="back" aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button><h2>Payment</h2><span class="p3-safe"><svg viewBox="0 0 24 24"><path d="M12 2 4 5v6c0 5 3.4 9.5 8 11 4.6-1.5 8-6 8-11V5z"/></svg>Secure</span></div>
    <div class="p3-steps"><span class="done"><i>✓</i>Cart</span><b></b><span class="on"><i>2</i>Pay</span><b></b><span><i>3</i>Done</span></div>
    <div class="paysum p3sum"><div class="p3-amt"><small>Total to pay</small><b class="amount" id="payAmt">${tk(total)}</b></div><span class="p3-pf"></span>
      <div class="p3-rows" id="payFee"></div><div class="p3-tot" id="payTot"></div></div>
    <div class="p3-sec"><i>1</i>Pay with</div>
    <div class="pm">${pm.map(p => `<button data-m="${p.key}" style="--pc:${PM[p.key].c}"><span class="pl pl-${p.key}"><img src="assets/img/pay/${p.key}.svg" alt="${p.label}"></span><b>${p.label}</b><small>${p.key === 'cash' ? 'Pay at counter' : p.key === 'bank' ? 'Bank transfer' : esc(p.type)}</small></button>`).join('')}</div>
    <div id="payBox"></div>
    <div class="p3-foot"><button class="btn ac full" id="place">Confirm</button></div></div>`);
  $('.pay3').classList.add('rcpt'); $('#payBox').after($('.pm'));
  draw();
  $$('.pm button').forEach(b => b.onclick = () => { method = b.dataset.m; LS.set('method', method); draw(); });
  $('#back').onclick = () => stage === 'proof' ? setStage('send') : openCart();
  $('#place').onclick = async () => {
    let trx = method === 'cash' ? '' : ($('#pTrx')?.value.trim() || ''); const last4 = '', proof = method === 'cash' ? '' : proofImg;
    if (method !== 'cash') {
      const ok = trx.replace(/[^A-Za-z0-9]/g, '').length >= 6;
      if (!ok && !proof) { const m = $('#pfMsg'); if (m) m.textContent = trx ? 'Check the TrxID, or add a screenshot' : 'Enter the TrxID or add a screenshot'; $('#pTrx')?.classList.add('bad'); $('#pTrx')?.scrollIntoView({block: 'center', behavior: 'smooth'}); return; }
      if (!ok) trx = '';
    }
    const sender = '';
    const btn = $('#place'); btn.disabled = true; btn.textContent = 'Sending…'; btn.classList.add('busy');
    const r = await api('order', {name:me.name, phone:me.phone, email:me.email, note:[opt.note, optsNote()].filter(Boolean).join(' | '), use_reward:opt.useReward, place:opt.place,
      method, sender, trxid:trx, last4, proof, items:cartLines().map(l => ({id:l.id, qty:l.qty, size:isBig(l) ? 'L' : ''}))});
    if (!r.ok) { btn.disabled = false; btn.classList.remove('busy'); setStage(stage); return toast(r.msg || 'Something went wrong', 1); }
    saveLast(r.id); cart = {}; LS.set('cart_' + T, cart); renderMenu(); renderCartBar();
    const mine = LS.get('mine', []); mine.push(r.id); LS.set('mine', mine.slice(-30));
    watch(r.id, r.status, method === 'cash');
  };
}
document.addEventListener('click', e => { const c = e.target.closest('[data-copy]'); if (c) copy(c.dataset.copy, 'Number copied'); });

const ST = {pay_check:'Checking payment', new:'Order confirmed', cooking:'Preparing', ready:'Ready! Please collect', served:'Delivered', rejected:'Payment not found'};
const stLabel = o => o.status === 'rejected' && o.serial ? 'Cancelled' : ST[o.status] || o.status;
const STEP = {pay_check:1, new:2, cooking:3, ready:4, served:5};
function watch(id, status, cash) {
  const draw = o => {
    const s = o?.status || status;
    const icon = s === 'pay_check' ? '<span class="spin"></span>' : s === 'rejected' ? '⚠️' : s === 'ready' || s === 'served' ? '✅' : '🍦';
    sheet.open(`<div class="big-ok ${s !== 'pay_check' ? 'done' : ''}"><div class="ic">${icon}</div><h2>${o && o.serial && s !== 'pay_check' && s !== 'rejected' ? 'Serial ' + o.serial : 'Order #' + id}</h2>
      <p>${s === 'pay_check' ? (cash ? 'Please pay at the counter.' : 'Checking your payment…')
        : s === 'rejected' ? esc(o?.reject_reason || 'Payment not found') + '. You can send it again from My order.'
        : 'Payment received! ' + ST[s] + '.'}</p>${s === 'pay_check' ? '<small class="muted">This page updates by itself</small>' : ''}</div>
      <div class="track">${[1,2,3,4].map(n => `<i class="${(STEP[s] || 0) >= n + (s === 'pay_check' ? 1 : 0) ? 'on' : ''}"></i>`).join('')}</div>
      <div style="height:14px"></div>
      <button class="btn full" id="wDone">OK</button>
      <button class="btn ghost full" style="margin-top:8px" id="wGame">Play a game while you wait</button>`);
    $('#wDone').onclick = () => { sheet.close(); go('table'); };
    $('#wGame').onclick = () => { sheet.close(); go('games'); };
  };
  draw();
  clearInterval(watch.h);
  watch.h = setInterval(async () => {
    const r = await api('table'); if (!r.ok) return;
    const o = r.orders.find(x => x.id === id); if (!o) return;
    if (o.status !== status) { status = o.status; draw(o); if (status !== 'pay_check') { clearInterval(watch.h); toast(status === 'rejected' ? 'Payment not found' : 'Payment confirmed! Your order is being made'); } }
  }, 4000);
}

/* ---------- my order ---------- */
function queueBox(o) {
  const day = o.day ? new Date(o.day + 'T00:00:00').toLocaleDateString('en-GB', {day:'numeric', month:'short'}) : '';
  const num = `<div class="q-n"><small>Serial</small><b>${o.serial || '–'}</b></div>`;
  if (o.status === 'pay_check') return `<div class="queue wait"><div class="q-n"><span class="spin"></span></div><div class="q-t"><b>Checking your payment</b><span>${o.pay_method === 'cash' ? 'Please pay ' + tk(o.total) + ' at the counter' : 'Your serial comes once it is confirmed'}</span></div></div>`;
  if (o.status === 'rejected') { const re = o.own && o.pay_method !== 'cash' && !o.serial; return `<div class="queue off"><div class="q-n"><b>!</b></div><div class="q-t"><b>${esc(o.reject_reason || 'Payment not found')}</b><span>${re ? 'Check and send it again' : 'Order cancelled · message us if you have a question'}</span></div></div>${re ? `<button class="btn ac full resend" data-resend="${o.id}">Send TrxID or screenshot again</button>` : ''}`; }
  if (o.status === 'served') return `<div class="queue done">${num}<div class="q-t"><b>Delivered${o.done_at ? ' at ' + fmtT(o.done_at) : ''}</b><span>${day}</span></div></div>`;
  if (o.status === 'ready') return `<div class="queue ready">${num}<div class="q-t"><b>Ready! Please collect</b><span>Show serial ${o.serial} at the counter</span></div></div>`;
  if (o.ahead == null) return '';
  const lo = Math.max(1, o.eta - 2), hi = o.eta + 3;
  const at = new Date(Date.now() + o.eta * 60000).toLocaleTimeString('en-US', {hour:'numeric', minute:'2-digit'});
  const head = o.status === 'cooking' ? (o.almost ? 'Almost ready' : 'Being prepared') : o.ahead ? `${o.ahead} order${o.ahead > 1 ? 's' : ''} before you` : "You're next!";
  const sub = o.almost ? 'Just a moment more' : `Ready in about ${lo}–${hi} min · around ${at}`;
  return `<div class="queue">${num}<div class="q-t"><b>${head}</b><span>${sub} · ${day}</span></div></div>`;
}
const fmtT = hm => { const [h, m] = hm.split(':').map(Number); return new Date(2000, 0, 1, h, m).toLocaleTimeString('en-US', {hour:'numeric', minute:'2-digit'}); };
/* ---------- any problem? message the shop about this order ---------- */
const helpRow = o => {
  const m = o.msgs || [], lastStaff = m.filter(x => x.who === 'staff').pop(), seen = LS.get('hseen', {})[o.id] || 0;
  const fresh = lastStaff && lastStaff.id > seen;
  return `<button class="hlp-c ${fresh ? 'fresh' : ''}" data-help="${o.id}"><svg viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg><span>${lastStaff ? (fresh ? 'Shop replied: ' : 'Shop: ') + esc(lastStaff.body) : m.length ? 'Message sent · tap to see' : 'Any problem? Message us'}</span></button>`;
};
const HELP_Q = ['Order is late', 'Wrong item', 'Something is missing', 'Payment problem'];
function openHelp(id) {
  const draw = msgs => {
    const last = msgs.filter(x => x.who === 'staff').pop(); if (last) { const h = LS.get('hseen', {}); h[id] = last.id; LS.set('hseen', h); }
    const box = $('#hMsgs'); if (!box) return;
    box.innerHTML = msgs.length ? msgs.map(m => `<p class="${m.who === 'staff' ? 'st' : 'me'}">${esc(m.body)}<small>${m.who === 'staff' ? 'Ai-CHA' : 'You'} · ${fmtT(m.at)}</small></p>`).join('') : '<p class="hint">Tell us what went wrong. A person at the shop will reply here.</p>';
    box.scrollTop = box.scrollHeight;
  };
  sheet.open(`<div class="hlp-s"><div class="hlp-top"><h2>Order #${id}</h2><button class="mc-x" id="hX" aria-label="Close">✕</button></div>
    <div class="hlp-msgs" id="hMsgs"></div>
    <div class="hlp-q">${HELP_Q.map(q => `<button data-hq="${q}">${q}</button>`).join('')}</div>
    <form class="hlp-f" id="hF"><input id="hT" maxlength="400" placeholder="Write a message" autocomplete="off"><button class="btn ac" id="hS">Send</button></form></div>`);
  $('#hX').onclick = () => sheet.close();
  const send = async txt => {
    txt = txt.trim(); if (!txt) return; $('#hS').disabled = true;
    const r = await api('help', {id, text:txt}); $('#hS').disabled = false;
    if (!r.ok) return toast(r.msg || 'Something went wrong', 1);
    $('#hT').value = ''; draw(r.msgs); loadTable();
  };
  $('#hF').onsubmit = e => { e.preventDefault(); send($('#hT').value); };
  $$('[data-hq]').forEach(b => b.onclick = () => { const t = $('#hT'); t.value = b.dataset.hq + (t.value ? ': ' + t.value : ''); t.focus(); });
  api('help', null, '&id=' + id).then(r => r.ok && draw(r.msgs));
  clearInterval(watch.h); watch.h = setInterval(async () => { if (!$('#hMsgs')) return clearInterval(watch.h); const r = await api('help', null, '&id=' + id); if (r.ok) draw(r.msgs); }, 5000);
}
function openResend(id) {
  sheet.open(`<div class="hlp-s"><div class="hlp-top"><h2>Send payment again</h2><button class="mc-x" id="hX" aria-label="Close">✕</button></div>
    <p class="muted" style="margin:0 0 12px">Order #${id}</p>${proofBox('bkash')}<div style="height:14px"></div><button class="btn ac full" id="rsGo">Send again</button></div>`);
  wireProof(); $('#hX').onclick = () => sheet.close();
  $('#rsGo').onclick = async () => {
    let trx = $('#pTrx').value.replace(/[^A-Za-z0-9]/g, ''); if (trx.length < 6) trx = '';
    if (!trx && !proofImg) { $('#pfMsg').textContent = 'Enter the TrxID or add a screenshot'; return; }
    $('#rsGo').disabled = true; $('#rsGo').textContent = 'Sending…';
    const r = await api('reproof', {id, trxid:trx, proof:proofImg});
    if (!r.ok) { $('#rsGo').disabled = false; $('#rsGo').textContent = 'Send again'; return toast(r.msg || 'Something went wrong', 1); }
    watch(id, 'pay_check', false); loadTable();
  };
}
document.addEventListener('click', e => {
  const h = e.target.closest('[data-help]'); if (h) return openHelp(+h.dataset.help);
  const r = e.target.closest('[data-resend]'); if (r) return openResend(+r.dataset.resend);
});
async function loadTable() {
  const r = await api('table'); if (!r.ok) return;
  const mine = LS.get('mine', []);
  const box = $('#tableOrders');
  if (!r.orders.length) { box.innerHTML = '<div class="empty"><i>🧋</i>No orders yet</div>'; $('#tSum').hidden = true; }
  else box.innerHTML = r.orders.map(o => `<div class="ord"><div class="ord-h"><div><b>#${o.id} · ${esc(o.name)}${M.table.on && (o.own || mine.includes(o.id)) ? ' (you)' : ''}</b><small>${o.created_at.slice(11, 16)} · ${o.pay_method.toUpperCase()}${o.place ? ' · 📍 ' + esc(o.place) : ''}</small></div><span class="pill st-${o.status}">${stLabel(o)}</span></div>
     ${queueBox(o)}
     <ul class="oi-c">${o.items.map(i => `<li><img src="${esc(i.thumb)}" alt="" loading="lazy" onerror="this.src='assets/img/logo-icon.webp'"><span>${esc(i.name)} × ${i.qty}</span><span>${i.price ? tk(i.price * i.qty) : 'Free'}</span></li>`).join('')}${o.fee ? `<li class="fee"><i></i><span>${o.pay_method === 'nagad' ? 'Nagad' : o.pay_method === 'bkash' ? 'bKash' : 'Payment'} charge</span><span>${tk(o.fee)}</span></li>` : ''}</ul>
     ${o.status !== 'rejected' ? `<div class="track">${[1,2,3,4,5].map(n => `<i class="${(STEP[o.status] || 0) >= n ? 'on' : ''}"></i>`).join('')}</div>` : ''}${o.own ? helpRow(o) : ''}</div>`).join('');
  const paid = r.orders.filter(o => o.status !== 'pay_check' && o.status !== 'rejected').reduce((s, o) => s + o.total, 0);
  $('#tSum').hidden = !(paid > 0); if (paid > 0) { $('#tSum').innerHTML = `<span>Total paid</span><span>${tk(paid)}</span>`; }
  $$('[data-call]').forEach(b => b.classList.toggle('sent', r.open_calls.includes(b.dataset.call)));
  $('#tDot').hidden = !r.orders.some(o => o.status === 'ready');
}
function pollTable() { setInterval(() => { if (document.visibilityState === 'visible') loadTable(); }, 10000); loadTable(); }
$$('[data-call]').forEach(b => b.onclick = async () => {
  let place = '';
  if (M.table.outside) { place = prompt('Where are you? (e.g. left of the gate)', LS.get('place', '')) || ''; if (!place.trim()) return; LS.set('place', place.trim()); }
  const r = await api('call', {kind:b.dataset.call, place});
  if (!r.ok) return toast(r.msg || 'Something went wrong', 1);
  b.classList.add('sent'); toast({waiter:'Staff are on the way', water:'Water is coming', bill:'Receipt is coming'}[b.dataset.call]);
});

/* ---------- loyalty ---------- */
const stamps = (streak, days) => `<div class="ldots">${Array.from({length:days}, (_, n) => n === days - 1 ? `<i class="g ${n < streak ? 'f' : ''}">🍦</i>` : `<i class="${n < streak ? 'f' : ''}">${n + 1}</i>`).join('')}</div>`;
async function renderLoyalBanner() {
  const b = $('#loyalBanner'); if (!M.loyal.on) return;
  let streak = 0, rewards = 0;
  if (me.phone) { const r = await api('loyalty', null, '&phone=' + me.phone); if (r.ok) { streak = r.streak; rewards = r.rewards; } }
  b.hidden = false; b.classList.add('slim'); b.classList.toggle('gift', rewards > 0);
  const ic = rewards ? '<svg viewBox="0 0 24 24"><path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0"/></svg>' : '<svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/></svg>';
  const d = M.loyal.days, rw = esc(M.loyal.reward.replace(/^Free\s+/i, ''));
  b.innerHTML = `<span class="st-ic">${ic}</span><div class="st-s">${rewards ? `<b>Your free ${rw} is ready</b><span>Add it at checkout</span>` : `<b>Stamp ${streak} of ${d}</b><span>Free ${rw} on day ${d}</span>`}</div>
    <div class="st-dots">${Array.from({length:d}, (_, n) => `<i class="${n === d - 1 ? 'gift' : n < streak ? 'on' : ''}"></i>`).join('')}</div>`;
  b.onclick = () => go('profile');
}
$('#lCheck').onclick = async () => {
  const p = bdPhone($('#lPhone').value);
  if (!/^01[3-9]\d{8}$/.test(p)) return toast('Enter a valid mobile number', 1);
  const r = await api('loyalty', null, '&phone=' + p);
  if (!r.known) { $('#lResult').innerHTML = `<p class="muted" style="margin-top:10px">No visits on this number yet. Order today to start day 1!</p>`; return; }
  $('#lResult').innerHTML = stamps(r.streak, r.days) + `<p class="muted">${r.streak} day${r.streak === 1 ? '' : 's'} in a row${r.visited_today ? ' (today counted)' : ''}. ${r.rewards ? `<b>${r.rewards} reward${r.rewards > 1 ? 's' : ''} waiting 🎁</b>` : `${Math.max(0, r.days - r.streak)} more to go.`}</p>`;
};
$('#copyWifi').onclick = () => copy(M.shop.wifi_pass, 'Password copied');

/* ---------- review ---------- */
let rating = 5;
const paintStars = () => $$('#stars button').forEach(b => b.classList.toggle('on', +b.dataset.r <= rating));
$$('#stars button').forEach(b => b.onclick = () => { rating = +b.dataset.r; paintStars(); }); paintStars();
$('#rSend').onclick = async () => {
  const r = await api('review', {rating, name:$('#rName').value || me.name, text:$('#rText').value});
  if (r.ok) { $('#rText').value = ''; toast('Thank you!'); }
};

/* ---------- AI chat ---------- */
let chatLog = LS.get('chat_' + T, []);
const bubble = m => `<div class="bub ${m.role === 'ai' ? 'a' : 'u'}">${esc(m.text)}${m.items && m.items.length ? `<div class="sug">${m.items.map(id => byId(id)).filter(Boolean).map(i => `<div class="s"><img src="${esc(TH(i.img))}" alt=""><div>${esc(i.name)}<small>${tk(i.price)}</small></div><span class="ctl" data-ctl="${i.id}">${itemCtl(i)}</span></div>`).join('')}</div>` : ''}</div>`;
function openChat() {
  const hello = {role:'ai', text:`Hi${me.name ? ' ' + me.name : ''}! What would you like today?`};
  sheet.open(`<h2><img class="ai-peng" src="assets/img/penguin.webp?v=2" alt="">Ask me</h2><div class="chat" id="chat"></div>
    <div class="chips">${['Something under ৳250', 'What is most popular?', 'Something with boba', 'Suggest for 2 people', 'Something hot'].map(c => `<button>${c}</button>`).join('')}</div>
    <form class="ask" id="askF"><input id="askI" placeholder="Ask me anything…" autocomplete="off"><button aria-label="Send">➤</button></form>`);
  const box = $('#chat');
  const draw = () => { box.innerHTML = [hello, ...chatLog].map(bubble).join(''); box.scrollTop = box.scrollHeight; };
  draw();
  const send = async q => {
    q = q.trim(); if (!q) return;
    chatLog.push({role:'me', text:q}); draw();
    box.insertAdjacentHTML('beforeend', '<div class="bub a typing">typing…</div>'); box.scrollTop = box.scrollHeight;
    const r = await api('chat', {msg:q, history:chatLog.slice(-7, -1).map(m => ({role:m.role, text:m.text}))});
    chatLog.push({role:'ai', text:r.ok ? r.reply : (r.msg || 'Sorry, I cannot answer right now'), items:r.items || []});
    chatLog = chatLog.slice(-20); LS.set('chat_' + T, chatLog); if ($('#chat')) draw();
  };
  $$('.chips button').forEach(b => b.onclick = () => send(b.textContent));
  $('#askF').onsubmit = e => { e.preventDefault(); const i = $('#askI'); send(i.value); i.value = ''; };
}
$('#aiFab').onclick = openChat;

/* ---------- games ---------- */
let G = 'memory';
$$('.gtabs button').forEach(b => b.onclick = () => { G = b.dataset.g; $$('.gtabs button').forEach(x => x.classList.toggle('on', x === b)); renderGame(); loadBoard(); });
async function loadBoard() {
  const r = await api('board', null, '&game=' + G);
  $('#board').innerHTML = r.rows?.length ? r.rows.map(x => `<li><span>${esc(x.name)} <small class="muted">· ${esc(x.tbl || '')}</small></span><b>${x.score}</b></li>`).join('') : '<li class="none"><span>Nobody has played today. Be the first!</span></li>';
}
async function saveScore(score) { await api('score', {game:G, score, name:me.name || M.table.name}); loadBoard(); }
function renderGame() { G === 'memory' ? memory() : quiz(); }
function memory() {
  const em = ['🍦','🧋','🍓','🥭','🍫','🍋','☕','🍨'];
  const deck = [...em, ...em].sort(() => Math.random() - .5);
  let open = [], done = 0, moves = 0, t0 = Date.now(), lock = false;
  $('#game').innerHTML = `<div class="ginfo"><span id="gMoves">Moves: 0</span><span>Find the pairs</span></div><div class="mem">${deck.map((e, i) => `<button data-i="${i}">${e}</button>`).join('')}</div>`;
  $$('.mem button').forEach(b => b.onclick = () => {
    if (lock || b.classList.contains('open') || b.classList.contains('done')) return;
    b.classList.add('open'); open.push(b);
    if (open.length === 2) {
      moves++; $('#gMoves').textContent = 'Moves: ' + moves; lock = true;
      const [a, c] = open;
      setTimeout(() => {
        if (deck[a.dataset.i] === deck[c.dataset.i]) { a.classList.add('done'); c.classList.add('done'); done++; }
        a.classList.remove('open'); c.classList.remove('open'); open = []; lock = false;
        if (done === em.length) {
          const secs = Math.round((Date.now() - t0) / 1000), score = Math.max(10, 1000 - moves * 20 - secs * 3);
          $('#game').insertAdjacentHTML('beforeend', `<div class="card" style="margin-top:12px;text-align:center"><h3>Great job!</h3><p>${moves} moves in ${secs}s. Score <b>${score}</b></p><button class="btn sm" id="again">Play again</button></div>`);
          $('#again').onclick = memory; saveScore(score);
        }
      }, 650);
    }
  });
}
const QZ = [
  ['What are boba pearls made from?', ['Tapioca', 'Chocolate', 'Jelly'], 0],
  ['Where did bubble tea become famous first?', ['Japan', 'Taiwan', 'Thailand'], 1],
  ['Where does soft-serve ice cream come from?', ['A machine', 'A box', 'A freezer tray'], 0],
  ['A latte has more of…', ['Milk', 'Water', 'Sugar'], 0],
  ['Which fruit is called the "king of fruits" in Bangladesh?', ['Mango', 'Jackfruit', 'Banana'], 0],
  ['What gives brown sugar milk tea its stripes?', ['Brown sugar syrup', 'Coffee', 'Chocolate'], 0],
  ['A "sundae" is ice cream with…', ['Toppings and sauce', 'Hot tea', 'Bread'], 0],
  ['Which drink is made with espresso and hot water?', ['Americano', 'Latte', 'Frappe'], 0],
  ['What is Bangladesh\'s national fish?', ['Rui', 'Hilsa', 'Pangas'], 1],
  ['Ice cream is stored at…', ['Below 0°C', '20°C', '50°C'], 0],
];
function quiz() {
  const qs = [...QZ].sort(() => Math.random() - .5).slice(0, 6); let n = 0, right = 0, t0 = Date.now();
  const show = () => {
    if (n === qs.length) {
      const score = right * 100 + Math.max(0, 60 - Math.round((Date.now() - t0) / 1000)) * 2;
      $('#game').innerHTML = `<div class="card" style="text-align:center"><h3>${right}/${qs.length} correct!</h3><p>Score <b>${score}</b></p><button class="btn sm" id="again">Play again</button></div>`;
      $('#again').onclick = quiz; saveScore(score); return;
    }
    const [q, o, a] = qs[n];
    $('#game').innerHTML = `<div class="quiz"><div class="ginfo"><span>Question ${n + 1}/${qs.length}</span><span>Correct: ${right}</span></div><p class="q">${q}</p><div class="opts">${o.map((x, i) => `<button data-i="${i}">${x}</button>`).join('')}</div></div>`;
    $$('.opts button').forEach(b => b.onclick = () => {
      $$('.opts button').forEach(x => x.disabled = true);
      if (+b.dataset.i === a) { b.classList.add('r'); right++; } else { b.classList.add('w'); $$('.opts button')[a].classList.add('r'); }
      setTimeout(() => { n++; show(); }, 800);
    });
  };
  show();
}


/* v1.9.9: menu book (owner: "like the menu book on the shop table") — cover + one page per category, page-turn */
(() => {
  const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let P = 0, pages = [], busy = false, root = null;
  const tkB = n => '৳' + n;
  const cover = () => `<div class="bk-page bk-cover"><div class="bk-cv-in">
      <img class="bk-cv-peng" src="assets/img/penguin.webp?v=2" alt="">
      <img class="bk-cv-logo" src="${esc((M.shop && M.shop.logo) || 'assets/img/logo.webp')}" alt="">
      <h2>${esc(M.shop.name)}</h2><p>${esc(M.shop.tagline || '')}</p><span class="bk-cv-hint">Menu</span></div></div>`;
  const page = (c, n) => {
    const its = M.items.filter(i => i.cat_id === c.id);
    return `<div class="bk-page bk-paper"><div class="bk-pg-in">
      <div class="bk-pg-top"><span>${String(n).padStart(2, '0')}</span><h3>${esc(c.name)}</h3></div>
      <div class="bk-list">${its.map(i => `<button class="bk-it" data-bk="${i.id}"><img src="${esc(TH(i.img))}" alt="" loading="lazy">
        <span class="bk-tx"><b>${esc(i.name)}${i.popular ? '<em>Best seller</em>' : ''}</b><small>${esc(i.descr || '')}</small></span>
        <span class="bk-pr">${tkB(i.price)}</span></button>`).join('')}</div>
      <div class="bk-pg-foot">${esc(M.shop.name)} · ${n} / ${pages.length}</div></div></div>`;
  };
  const html = i => page(pages[i], i + 1); // owner: no cover page, the book opens on the first page
  const dots = () => root.querySelector('.bk-dots').innerHTML = pages.map((_, i) => `<i class="${i === P ? 'on' : ''}"></i>`).join('');
  const nav = () => { root.querySelector('.bk-prev').disabled = P === 0; root.querySelector('.bk-next').disabled = P === pages.length - 1; dots();
    root.querySelectorAll('.bk-tabs button').forEach((b, i) => { b.classList.toggle('on', i === P); if (i === P) b.scrollIntoView({inline: 'center', block: 'nearest', behavior: 'smooth'}); }); };
  const jump = to => { if (busy || to === P) return; const st = root.querySelector('.bk-stage'); st.innerHTML = html(to); const pg = st.firstElementChild; P = to; nav(); if (!RM) { pg.classList.add('bk-in'); setTimeout(() => pg.classList.remove('bk-in'), 400); } };
  const turn = dir => {
    const to = P + dir; if (busy || to < 0 || to >= pages.length) return;
    const st = root.querySelector('.bk-stage'), cur = st.querySelector('.bk-page');
    if (RM) { st.innerHTML = html(to); P = to; nav(); return; }
    busy = true;
    const under = document.createElement('div'); under.innerHTML = html(dir > 0 ? to : P); const uEl = under.firstElementChild;
    if (dir > 0) { // flip the current page away to the left, the next page waits underneath
      st.prepend(uEl); cur.classList.add('bk-flip');
      requestAnimationFrame(() => requestAnimationFrame(() => cur.classList.add('go')));
      setTimeout(() => { cur.remove(); P = to; nav(); busy = false; }, 620);
    } else { // bring the previous page back over the current one
      const top = document.createElement('div'); top.innerHTML = html(to); const tEl = top.firstElementChild;
      tEl.classList.add('bk-flip', 'go'); st.append(tEl);
      requestAnimationFrame(() => requestAnimationFrame(() => tEl.classList.remove('go')));
      setTimeout(() => { cur.remove(); tEl.classList.remove('bk-flip'); P = to; nav(); busy = false; }, 620);
    }
  };
  window.openBook = start => {
    if (!M || !M.ok) return;
    pages = M.cats.filter(c => M.items.some(x => x.cat_id === c.id));
    P = Math.max(0, pages.findIndex(c => c.id === start));
    root = document.createElement('div'); root.className = 'bk'; root.id = 'book';
    root.innerHTML = `<div class="bk-bar"><div class="bk-tabs">${pages.map((c, i) => `<button data-pg="${i}">${esc(c.name)}</button>`).join('')}</div><button class="bk-x" aria-label="Close">✕</button></div>
      <div class="bk-stage">${html(P)}</div>
      <div class="bk-nav"><button class="bk-prev" aria-label="Previous page"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button><div class="bk-dots"></div><button class="bk-next" aria-label="Next page"><svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg></button></div>`;
    document.body.append(root); document.body.classList.add('bk-open');
    requestAnimationFrame(() => root.classList.add('on'));
    nav();
    const close = () => { root.classList.remove('on'); document.body.classList.remove('bk-open'); setTimeout(() => root.remove(), 300); };
    root.querySelector('.bk-x').onclick = close;
    root.querySelector('.bk-tabs').onclick = e => { const b = e.target.closest('[data-pg]'); if (b) jump(+b.dataset.pg); };
    root.querySelector('.bk-prev').onclick = () => turn(-1);
    root.querySelector('.bk-next').onclick = () => turn(1);
    root.querySelector('.bk-stage').addEventListener('click', e => {
      const b = e.target.closest('[data-bk]'); if (b) { close(); setTimeout(() => openItem(+b.dataset.bk), 200); return; }
      if (e.target.closest('.bk-cover')) turn(1);
    });
    let x0 = null, y0 = null;
    root.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, {passive: true});
    root.addEventListener('touchend', e => { if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0; x0 = null; if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.3) turn(dx < 0 ? 1 : -1); }, {passive: true});
    root.addEventListener('keydown', e => { if (e.key === 'ArrowRight') turn(1); if (e.key === 'ArrowLeft') turn(-1); if (e.key === 'Escape') close(); });
    root.tabIndex = -1; root.focus();
  };
  const USE_BOOK = true; // owner OK'd the inside page (no cover)
  const mb = document.getElementById('menuBtn'); if (mb && USE_BOOK) mb.onclick = () => window.openBook();
})();

/* v1.9.9: "Menu PDF" at the bottom of the home page: printable menu built from the live menu (Save as PDF) */
window.openMenuPdf = async () => {
  if (!M || !M.ok) return;
  const w = window.open('', '_blank'); if (!w) return toast('Allow pop-ups to open the PDF', 1);
  w.document.write('<p style="font:16px sans-serif;padding:30px">Preparing menu…</p>');
  const base = location.href.replace(/[^/]*([?#].*)?$/, '');
  const small = (src, png) => new Promise(ok => { const im = new Image(); im.crossOrigin = 'anonymous'; im.onload = () => { try { const c = document.createElement('canvas'), s = 200, r = Math.min(im.width, im.height); c.width = c.height = s; c.getContext('2d').drawImage(im, (im.width - r) / 2, (im.height - r) / 2, r, r, 0, 0, s, s); ok(png ? c.toDataURL('image/png') : c.toDataURL('image/jpeg', .78)); } catch (e) { ok(base + src); } }; im.onerror = () => ok(''); im.src = base + src; });
  const cats = M.cats.map(c => ({c, its: M.items.filter(i => i.cat_id === c.id)})).filter(x => x.its.length);
  const pics = {}; await Promise.all(M.items.map(async i => { pics[i.id] = await small(TH(i.img)); }));
  const peng = await small('assets/img/penguin.webp?v=2', 1);
  // fill A4 pages column by column (mm): row 19.5, section title 18; page 1 also carries the header
  const ROW = 14.3, HEAD = 17, CAP = 262, CAP1 = 222, pages = [[[], []]]; let pg = 0, col = 0, used = 0;
  const cap = () => pg === 0 ? CAP1 : CAP;
  const next = () => { if (col === 0) col = 1; else { pages.push([[], []]); pg++; col = 0; } used = 0; };
  cats.forEach(x => { let its = x.its.slice(), first = true;
    while (its.length) { const room = Math.floor((cap() - used - HEAD) / ROW); if (room < 1 || (room < its.length && (its.length <= 6 || room < 3) && used > 0)) next();
      const n = Math.max(1, Math.floor((cap() - used - HEAD) / ROW)), part = its.splice(0, n);
      pages[pg][col].push({c: x.c, its: part, more: !first}); used += HEAD + part.length * ROW; first = false; if (its.length) next(); } });
  const sec = x => `<section><h2>${esc(x.c.name)}</h2>${x.its.map(i => `<div class="it"><img src="${pics[i.id]}" alt=""><div><b>${esc(i.name)}</b>${i.descr ? `<small>${esc(i.descr)}</small>` : ''}</div><span>৳${i.price}</span></div>`).join('')}</section>`;
  const page = (cols, head) => `<div class="pg">${head}<div class="cols"><div>${cols[0].map(sec).join('')}</div><div>${cols[1].map(sec).join('')}</div></div><div class="ft">${esc(M.shop.name)} · ${esc(M.shop.tagline || '')}</div></div>`;
  const head = `<header><img src="${peng}" alt=""><div><h1>${esc(M.shop.name)}</h1><p>${esc(M.shop.tagline || '')}</p></div><span>Menu</span></header>`;
  w.document.open();
  w.document.write(`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${esc(M.shop.name)} menu</title>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@1,700&family=Manrope:wght@500;700;800&display=swap" rel="stylesheet">
  <style>@page{size:A4;margin:0}*{box-sizing:border-box}html,body{margin:0;background:#2a0d0b}body{font-family:Manrope,sans-serif;color:#2a1611;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .pg{width:210mm;height:297mm;margin:0 auto 8mm;background:#f6eee3;position:relative;overflow:hidden;display:flex;flex-direction:column;padding:12mm 12mm 9mm;break-after:page}
  .pg::before{content:"";position:absolute;inset:5mm;border:.5mm solid #c9a27a;border-radius:3mm;pointer-events:none}
  .pg:last-child{break-after:auto;margin-bottom:0}
  header{display:flex;align-items:center;gap:6mm;background:linear-gradient(135deg,#c4000d,#7a0008);color:#fff;margin:-12mm -12mm 7mm;padding:9mm 14mm}
  header img{width:24mm;height:24mm;object-fit:contain;filter:drop-shadow(0 2mm 2mm rgba(0,0,0,.35))}
  header h1{font:italic 700 15mm/1 Fraunces,serif;margin:0}header p{margin:1.5mm 0 0;font-size:3.4mm;letter-spacing:1mm;text-transform:uppercase;color:#ffd7a8}
  header span{margin-left:auto;border:.4mm solid rgba(255,215,160,.7);border-radius:20mm;padding:2mm 6mm;font-size:3.4mm;letter-spacing:1.2mm;text-transform:uppercase;color:#ffe3c2}
  .cols{flex:1;display:grid;grid-template-columns:1fr 1fr;gap:9mm;align-content:start}
  section{margin:0 0 5mm;break-inside:avoid}
  h2{height:13mm;display:flex;align-items:flex-end;box-sizing:border-box;font:italic 700 7.4mm/1.1 Fraunces,serif;color:#2a1611;border-bottom:.45mm solid #c9a27a;padding-bottom:1.8mm;margin:0 0 1mm}
  .it{display:grid;grid-template-columns:12mm 1fr auto;gap:3.5mm;align-items:center;height:15.5mm;padding:0;border-bottom:.25mm dashed rgba(42,22,17,.22)}
  .it img{width:12mm;height:12mm;border-radius:50%;object-fit:cover;box-shadow:0 .8mm 1.6mm rgba(0,0,0,.25)}
  .it b{display:block;font-size:4mm;font-weight:800;line-height:1.2}.it small{display:block;font-size:3.1mm;color:#7a6259;margin-top:.6mm;line-height:1.25}
  .it span{font-weight:800;color:#c4000d;font-size:3.9mm;white-space:nowrap}
  .ft{text-align:center;font-size:2.8mm;letter-spacing:.8mm;text-transform:uppercase;color:#a0522d}
  @media screen and (max-width:800px){.pg{transform-origin:top left;zoom:.46}}</style></head>
  <body>${pages.map((c, k) => page(c, k ? '' : head)).join('')}
  <script>document.fonts.ready.then(()=>setTimeout(()=>print(),400))<\/script></body></html>`);
  w.document.close();
};
{ const b = document.getElementById('menuPdf'); if (b) b.onclick = e => { e.preventDefault(); openMenuPdf(); }; }

document.addEventListener('focusout', e => { const t = e.target; if (t && (t.id === 'gPhone' || t.id === 'lPhone' || (t.id === 'gId' && !t.value.includes('@')))) { const v = bdPhone(t.value); if (/^01[3-9]\d{8}$/.test(v)) t.value = v; } });

/* sheets: pull down to close (phone), and a close button on the item page */
(() => {
  const sh = $('#sheet'); let y0 = null, dy = 0, drag = false, t0 = 0;
  sh.addEventListener('touchstart', e => { if (sheetLocked || sh.classList.contains('center')) { y0 = null; return; } y0 = e.touches[0].clientY; t0 = Date.now(); dy = 0; drag = false; }, {passive: true});
  sh.addEventListener('touchmove', e => {
    if (y0 === null) return; const d = e.touches[0].clientY - y0;
    if (!drag) { if (d > 6 && sh.scrollTop <= 0 && !e.target.closest('.pop,.chips2,.cats,input,textarea')) { drag = true; sh.style.transition = 'none'; } else if (d < -6 || sh.scrollTop > 0) { y0 = null; return; } }
    if (drag) { dy = Math.max(0, d); sh.style.transform = `translate(-50%, ${dy}px)`; if (e.cancelable) e.preventDefault(); }
  }, {passive: false});
  const end = () => { if (!drag) { y0 = null; return; } drag = false; y0 = null; sh.style.transition = ''; const fast = dy > 40 && Date.now() - t0 < 260;
    if (dy > Math.min(140, sh.offsetHeight * .25) || fast) { sh.style.transform = ''; sheet.close(); } else sh.style.transform = ''; };
  sh.addEventListener('touchend', end); sh.addEventListener('touchcancel', end);
  new MutationObserver(() => { const d = sh.querySelector('.detail2 .d-img'); if (d && !d.querySelector('.d-x')) { const b = document.createElement('button'); b.type = 'button'; b.className = 'd-x'; b.setAttribute('aria-label', 'Close'); b.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>'; b.onclick = () => sheet.close(); d.append(b); } }).observe($('#sheetBody'), {childList: true});
})();
init();
})();

/* AI button steps aside while scrolling */
{ let st = 0; addEventListener('scroll', () => { document.body.classList.add('scrolling'); clearTimeout(st); st = setTimeout(() => document.body.classList.remove('scrolling'), 700); }, {passive:true}); }

/* Ask AI lives in the header */
{ const f = document.getElementById('aiFab'), t = document.querySelector('.tright'); if (f && t) t.prepend(f); }

/* v1.9.8: arrow buttons on sideways product rows (owner: show there is more) */
(() => {
  const ARR = d => `<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="${d > 0 ? 'M9 5l7 7-7 7' : 'M15 5l-7 7 7 7'}"/></svg>`;
  const upd = r => { const w = r.closest('.rail'); if (!w) return; const max = r.scrollWidth - r.clientWidth - 4;
    w.querySelector('.rl-l').classList.toggle('show', r.scrollLeft > 30); w.querySelector('.rl-r').classList.toggle('show', max > 30 && r.scrollLeft < max - 26); };
  const setup = () => document.querySelectorAll('.pop').forEach(r => {
    if (!r.parentElement.classList.contains('rail')) {
      const w = document.createElement('div'); w.className = 'rail'; r.before(w); w.append(r);
      [-1, 1].forEach(d => { const b = document.createElement('button'); b.type = 'button'; b.className = 'rl ' + (d > 0 ? 'rl-r' : 'rl-l'); b.setAttribute('aria-label', d > 0 ? 'More' : 'Back'); b.innerHTML = ARR(d);
        b.onclick = e => { e.stopPropagation(); const c = r.querySelector(':scope > *'); r.scrollBy({left: d * ((c ? c.offsetWidth + 12 : 160) * (r.clientWidth > 600 ? 2 : 1)), behavior: 'smooth'}); }; w.append(b); });
      r.addEventListener('scroll', () => upd(r), {passive: true});
    }
    upd(r);
  });
  let t; new MutationObserver(() => { clearTimeout(t); t = setTimeout(setup, 120); }).observe(document.body, {childList: true, subtree: true});
  addEventListener('resize', setup); setup();
})();

/* v1.9.8: cart lives in the header at the top of the page, floating pill only after scrolling (never covers the first products) */
(() => {
  const t = document.querySelector('.tright'), cb = document.getElementById('cartBar'); if (!t || !cb) return;
  const b = document.createElement('button'); b.type = 'button'; b.className = 'hbag'; b.id = 'hBag'; b.hidden = true; b.setAttribute('aria-label', 'Cart');
  b.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg><i></i>';
  const menu = document.getElementById('menuBtn'); menu && menu.parentElement === t ? t.insertBefore(b, menu) : t.append(b);
  b.onclick = () => cb.click();
  const sync = () => { const n = (document.getElementById('cbCount') || {}).textContent || ''; b.querySelector('i').textContent = n; b.hidden = cb.hidden || !n; };
  new MutationObserver(sync).observe(cb, {attributes: true, childList: true, subtree: true, characterData: true}); sync();
  const deep = () => document.body.classList.toggle('deep', scrollY > 380); addEventListener('scroll', deep, {passive: true}); deep();
})();
/* v1.9.9: header design 5 (owner picked from 5 options): one pill "Menu | Cart" + big penguin "Ask AI" by the heading. Set HEADER_STYLE = 0 to go back. */
(() => {
  const HEADER_STYLE = 5; if (HEADER_STYLE !== 5) return;
  const t = document.querySelector('.tright'), cb = document.getElementById('cartBar'), mb = document.getElementById('menuBtn'), ai = document.getElementById('aiFab'), top = document.querySelector('.h5top');
  if (!t || !cb || !mb) return;
  document.body.classList.add('hd5');
  const s = document.createElement('div'); s.className = 'seg';
  s.innerHTML = '<button type="button" class="seg-m"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>Menu</button><button type="button" class="seg-c" aria-label="Cart"><svg viewBox="0 0 24 24"><path d="M6 7h12l-1 13H7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg><span class="n" hidden></span></button>';
  t.append(s);
  s.querySelector('.seg-m').onclick = () => mb.click();
  s.querySelector('.seg-c').onclick = () => cb.click();
  const n = s.querySelector('.n');
  const sync = () => { const c = ((document.getElementById('cbCount') || {}).textContent || '').trim(); n.textContent = c; n.hidden = !c || c === '0' || cb.hidden; };
  new MutationObserver(sync).observe(cb, {attributes: true, childList: true, subtree: true, characterData: true}); sync();
  if (top && ai) {
    const p = document.createElement('button'); p.type = 'button'; p.className = 'peek'; p.setAttribute('aria-label', 'Ask me');
    p.innerHTML = '<img src="assets/img/penguin.webp?v=2" alt=""><b>Ask me</b>'; top.append(p);
    p.onclick = () => ai.click();
    const ps = () => { p.hidden = ai.hidden; }; new MutationObserver(ps).observe(ai, {attributes: true}); ps();
  }
})();
