/* QR Dine live demo: runs the real customer page in the browser with a fake, local "server".
   Everything is saved only in this browser (localStorage). No real orders, payments or emails. */
(function () {
  const MENU = window.DEMO_MENU;
  const K = 'aichademo_db';
  const load = () => { try { return JSON.parse(localStorage.getItem(K)) || null; } catch (e) { return null; } };
  let db = load() || {customers: {}, orders: [], scores: [], next: 7501};
  const save = () => localStorage.setItem(K, JSON.stringify(db));
  const pad = n => String(n).padStart(2, '0');
  const stamp = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  const today = () => stamp(new Date()).slice(0, 10);
  const key = () => Math.random().toString(36).slice(2, 12);
  const byId = id => MENU.items.find(i => i.id === +id);
  const ok = o => Object.assign({ok: true}, o);
  const fail = msg => ({ok: false, msg});
  const cust = phone => db.customers[phone] || null;
  const streak = c => { if (!c || !c.last_day) return 0; const d = (new Date(today()) - new Date(c.last_day)) / 864e5; return d <= 1 ? c.streak : 0; };
  // fake kitchen: a few other orders are always ahead, and each demo order moves on by itself
  // demo only: the shop 'confirms' the payment after 25 s (in the real system a person at admin / counter presses Confirm)
  const flow = [['pay_check', 0], ['new', 25], ['cooking', 45], ['ready', 85], ['served', 150]];
  const statusOf = o => { let s = 'pay_check'; const age = (Date.now() - o.t) / 1000; for (const [st, sec] of flow) if (age >= sec) s = st; return s; };
  const visit = c => { const t = today(); if (c.last_day === t) return; const gap = c.last_day ? (new Date(t) - new Date(c.last_day)) / 864e5 : 99; c.streak = gap === 1 ? c.streak + 1 : 1; c.visits++; c.last_day = t; if (c.streak >= MENU.loyal.days) { c.earned++; c.streak = 0; } c.best = Math.max(c.best || 0, c.streak); };
  const chatReply = msg => {
    const q = msg.toLowerCase(); let pool = MENU.items;
    const n = (q.match(/\d{2,4}/) || [])[0];
    if (n) pool = pool.filter(i => i.price <= +n);
    const hit = MENU.items.filter(i => q.split(/\W+/).some(w => w.length > 3 && (i.name + ' ' + i.descr).toLowerCase().includes(w)));
    if (hit.length) pool = hit;
    if (/popular|best|famous/.test(q)) pool = MENU.items.filter(i => i.popular);
    const pick = pool.slice().sort(() => Math.random() - .5).slice(0, 3);
    return ok({reply: pick.length ? (n ? `Here are some great picks within ৳${n}:` : 'You might love these:') : 'Sorry, I could not find that. Try asking for a budget or a dish name.', items: pick.map(i => i.id)});
  };
  const handle = (a, q, b) => {
    switch (a) {
      case 'menu': return ok(MENU);
      case 'register': {
        if (!b.name) return fail('Please enter your name');
        const c = cust(b.phone) || {phone: b.phone, streak: 0, visits: 0, earned: 0, used: 0, best: 0, since: today(), photo: ''};
        Object.assign(c, {name: b.name, email: b.email, key: c.key || key()}); db.customers[b.phone] = c; save();
        return ok({streak: streak(c), rewards: c.earned - c.used, key: c.key, photo: c.photo});
      }
      case 'login': {
        const id = String(b.id || '').toLowerCase();
        const c = id.includes('@') ? Object.values(db.customers).find(x => (x.email || '').toLowerCase() === id) : cust(id.replace(/\D/g, ''));
        if (!c) return {ok: false, msg: 'We could not find you. Please sign up once more.', new: true};
        return ok({name: c.name, phone: c.phone, email: c.email, key: c.key, photo: c.photo});
      }
      case 'profile': {
        const phone = q.get('phone') || b.phone; const c = cust(phone);
        if (!c || (q.get('key') || b.key) !== c.key) return {ok: false, msg: 'Please log in again', relogin: true};
        if (b.name) { c.name = b.name; c.email = b.email || c.email; if (b.photo_remove) c.photo = ''; if (b.photo) c.photo = b.photo; save(); }
        const orders = db.orders.filter(o => o.phone === phone).slice(-15).reverse().map(o => ({id: o.id, total: o.total, status: statusOf(o), pay: o.method, at: o.created_at, items: o.items.map(i => i.name + ' ×' + i.qty), lines: o.items.map(i => ({name: i.name, qty: i.qty, thumb: i.thumb || 'assets/img/logo-icon.webp'})), serial: 0}));
        return ok({name: c.name, phone: c.phone, email: c.email, photo: c.photo, since: c.since, visits: c.visits, streak: streak(c), best: c.best, rewards: c.earned - c.used, earned: c.earned, days: MENU.loyal.days, reward: MENU.loyal.reward, orders});
      }
      case 'loyalty': { const c = cust(q.get('phone')); return ok({known: !!c, name: c?.name || '', email: c?.email || '', streak: streak(c), visited_today: c?.last_day === today(), days: MENU.loyal.days, rewards: c ? c.earned - c.used : 0, reward: MENU.loyal.reward}); }
      case 'order': {
        const items = (b.items || []).map(l => { const i = byId(l.id); const big = l.size === 'L' && i && i.price_l; return i && {id: i.id, name: i.name + (i.price_l ? (big ? ' (L)' : ' (M)') : ''), qty: l.qty, price: big ? i.price_l : i.price, thumb: String(i.img || '').split('?')[0].replace('assets/img/menu/', 'assets/img/menu/s/')}; }).filter(Boolean);
        if (!items.length) return fail('Your cart is empty');
        const total = items.reduce((s, i) => s + i.qty * i.price, 0);
        const pm = MENU.pay.find(x => x.key === b.method); const fee = pm && pm.fee > 0 ? Math.ceil(total * pm.fee / 100) : 0;
        const o = {id: db.next++, t: Date.now(), created_at: stamp(new Date()), name: b.name, phone: b.phone, method: b.method, items, total: total + fee, fee, subtotal: total, place: b.place || '', device: b.device, msgs: []};
        db.orders.push(o);
        const c = cust(b.phone); if (c) visit(c);
        save(); return ok({id: o.id, status: 'pay_check'});
      }
      case 'table': {
        const dev = q.get('device') || b.device;
        const live = db.orders.filter(o => Date.now() - o.t < 4 * 3600e3 && (!o.device || o.device === dev));
        const rows = live.map(o => {
          const s = statusOf(o), r = {id: o.id, name: o.name, items: o.items.map(i => Object.assign({thumb: 'assets/img/logo-icon.webp'}, i)), total: o.total, fee: o.fee || 0, subtotal: o.subtotal || o.total, status: s, pay_method: o.method, reject_reason: '', created_at: o.created_at, place: o.place, day: o.created_at.slice(0, 10), own: true, msgs: o.msgs || [], serial: 0};
          if (s !== 'pay_check') r.serial = 3 + db.orders.filter(x => x.id <= o.id && statusOf(x) !== 'pay_check' && x.created_at.slice(0, 10) === r.day).length;
          if (s === 'served') r.done_at = stamp(new Date(o.t + 150e3)).slice(11, 16);
          if (['pay_check', 'new', 'cooking'].includes(s)) {
            const age = (Date.now() - o.t) / 60000, ahead = s === 'cooking' ? 0 : Math.max(0, 2 - Math.floor(age / 1.5));
            Object.assign(r, {ahead, eta: Math.max(2, 5 + ahead * 3 - (s === 'cooking' ? 2 : 0)), almost: false});
          }
          return r;
        });
        return ok({orders: rows, open_calls: []});
      }
      case 'help': {
        const o = db.orders.find(x => x.id === +(b.id || q.get('id'))); if (!o) return fail('This order can not be messaged');
        o.msgs = o.msgs || [];
        const hm = () => stamp(new Date()).slice(11, 16);
        if (b.text) { o.msgs.push({id: Date.now(), who: 'customer', body: String(b.text).slice(0, 400), at: hm()}); save();
          setTimeout(() => { o.msgs.push({id: Date.now(), who: 'staff', body: 'Sorry about that! We are checking it now.', at: hm()}); save(); }, 6000); }
        return ok({msgs: o.msgs});
      }
      case 'call': case 'review': return ok({});
      case 'score': db.scores.push({game: b.game, name: b.name, score: b.score, tbl: MENU.table.name, day: today()}); save(); return ok({});
      case 'board': {
        const rows = [{name: 'Nadia', score: 92, tbl: 'Table 3'}, {name: 'Tanvir', score: 85, tbl: 'Table 2'}].concat(db.scores.filter(s => s.game === q.get('game') && s.day === today()));
        return ok({rows: rows.sort((x, y) => y.score - x.score).slice(0, 8)});
      }
      case 'chat': return chatReply(b.msg || '');
    }
    return fail('unknown');
  };
  const real = window.fetch.bind(window);
  window.fetch = (url, opt) => {
    if (typeof url === 'string' && url.startsWith('api.php')) {
      const q = new URLSearchParams(url.split('?')[1] || '');
      let b = {}; try { b = opt && opt.body ? JSON.parse(opt.body) : {}; } catch (e) {}
      const res = handle(q.get('a'), q, b);
      return new Promise(r => setTimeout(() => r(new Response(JSON.stringify(res), {headers: {'Content-Type': 'application/json'}})), q.get('a') === 'menu' ? 0 : 180 + Math.random() * 250));
    }
    return real(url, opt);
  };
  window.qrDemoReset = () => { Object.keys(localStorage).filter(k => k.startsWith('qrdemo') || k.startsWith('tqr_')).forEach(k => localStorage.removeItem(k)); location.reload(); };
})();
