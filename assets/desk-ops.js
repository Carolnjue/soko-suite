/* Dynamic Desk: operations (job file, job card, tools and equipment, damage and loss, support, supplier prices, claims, packing, board) */
(function () {
  'use strict';
  var K = window.K, $ = K.$, $$ = K.$$, esc = K.esc, money = K.money, I = K.ICONS, ic = K.ic;
  I.tickets = 'M4 5h16v4a3 3 0 0 0 0 6v4H4v-4a3 3 0 0 0 0-6zM13 5v2M13 11v2M13 17v2';
  I.equipment = 'M14.7 6.3a4 4 0 0 1-5.4 5.4L4 17v3h3l5.3-5.3a4 4 0 0 1 5.4-5.4l-2.6 2.6-2.1-.6-.6-2.1z';
  I.board = 'M3 3v18h18M7 15l4-4 3 3 5-6';
  I.packing = 'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8';
  var num = K.num, d = K.d, ds = K.ds;
  var sel = function (opts, v) { return opts.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(v) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join(''); };
  var pct = function (n) { return (Math.round((+n || 0) * 10) / 10) + '%'; };
  var team = null;
  var teamList = function () { if (team) return Promise.resolve(team); return K.api('team').then(function (t) { team = (t || []).map(function (u) { return u.name || u.display_name; }).filter(Boolean); return team; }).catch(function () { team = []; return team; }); };

  /* ------------------------------------------------------------ photos: compress on the phone, upload, or keep for later when offline */
  var shrink = function (file) {
    return new Promise(function (res) {
      var r = new FileReader();
      r.onload = function () {
        var img = new Image();
        img.onload = function () {
          var s = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement('canvas');
          c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          res(c.toDataURL('image/jpeg', 0.72));
        };
        img.onerror = function () { res(null); };
        img.src = r.result;
      };
      r.readAsDataURL(file);
    });
  };
  var dataToFile = function (data, name) { var b = atob(data.split(',')[1]), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return new File([a], name, { type: 'image/jpeg' }); };
  var here = function () { return new Promise(function (res) { if (!navigator.geolocation) return res(''); navigator.geolocation.getCurrentPosition(function (p) { res(p.coords.latitude.toFixed(5) + ',' + p.coords.longitude.toFixed(5)); }, function () { res(''); }, { timeout: 6000, maximumAge: 60000 }); }); };

  /* ------------------------------------------------------------ offline queue for job cards */
  var QK = 'soko_sheet_queue';
  var queue = function () { try { return JSON.parse(localStorage.getItem(QK) || '[]'); } catch (e) { return []; } };
  var setQueue = function (q) { try { localStorage.setItem(QK, JSON.stringify(q)); return true; } catch (e) { K.toast('The phone is out of space for offline photos. Connect to send what is waiting.', true); return false; } };
  var flushing = false;
  K.flushSheets = function () {
    var q = queue(); if (!q.length || flushing || !navigator.onLine) return;
    flushing = true;
    var item = q[0];
    var photos = function (list) { return Promise.all((list || []).map(function (p) { return p.data ? K.upload(dataToFile(p.data, 'job-' + item.job + '-' + Date.now() + '.jpg')).then(function (u) { return { url: u, at: p.at, geo: p.geo }; }) : Promise.resolve(p); })); };
    Promise.all([photos(item.body.before), photos(item.body.after)]).then(function (r) {
      item.body.before = r[0]; item.body.after = r[1];
      return K.api('jobs/' + item.job + '/sheet', { body: item.body });
    }).then(function () {
      var q2 = queue(); q2.shift(); setQueue(q2); flushing = false;
      K.toast('Job card for JOB-' + item.job + ' sent.');
      K.flushSheets();
    }).catch(function () { flushing = false; });
  };
  window.addEventListener('online', K.flushSheets);
  setTimeout(K.flushSheets, 4000);

  /* ------------------------------------------------------------ signature pad */
  var pad = function (canvas) {
    var ctx = canvas.getContext('2d'), drawing = false, used = false, last = null;
    var fit = function () { var r = canvas.getBoundingClientRect(); canvas.width = r.width * 2; canvas.height = r.height * 2; ctx.scale(2, 2); ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.strokeStyle = '#0f1d36'; };
    fit();
    var pos = function (e) { var r = canvas.getBoundingClientRect(), t = e.touches ? e.touches[0] : e; return [t.clientX - r.left, t.clientY - r.top]; };
    var down = function (e) { e.preventDefault(); drawing = true; last = pos(e); };
    var move = function (e) { if (!drawing) return; e.preventDefault(); var p = pos(e); ctx.beginPath(); ctx.moveTo(last[0], last[1]); ctx.lineTo(p[0], p[1]); ctx.stroke(); last = p; used = true; };
    var up = function () { drawing = false; };
    canvas.addEventListener('pointerdown', down); canvas.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
    return { used: function () { return used; }, clear: function () { ctx.clearRect(0, 0, canvas.width, canvas.height); used = false; }, data: function () { return used ? canvas.toDataURL('image/png') : ''; } };
  };

  /* ============================================================ JOB FILE */
  var jfState = { tab: 'overview' };
  K.jobFile = function (id, tab) {
    if (tab) jfState.tab = tab;
    if (jfState.svJob !== id) { jfState.svJob = id; jfState.svStep = 1; }
    K.api('jobs/' + id + '/file').then(function (f) {
      var j = f.job, c = f.customer || {}, cs = f.costing;
      var tabs = [['overview', 'Overview'], ['survey', 'Site survey'], ['materials', 'Materials'], ['sheet', 'Job card'], ['costs', 'Costs and claims'], ['support', 'Support']];
      var dr = K.drawer(esc(j.title) + ' <small class="tiny">JOB-' + j.id + '</small>',
        '<div class="jfhead"><div><b>' + esc(c.name || 'No customer') + '</b><span>' + esc([j.location, j.size || (+j.kva ? K.num(j.kva) + ' kVA' : ''), j.techs].filter(Boolean).join(' · ')) + '</span></div><div>' + (j.completed ? K.badge('paid', 'Completed ' + ds(j.completed)) : K.badge('pending', j.stage)) + (!j.completed && (K.can('crm') || K.can('sales')) && j.stage === (((K.me.settings || {}).job_stages || [])[0] || 'Survey') ? ' <button class="btn sun sm" data-book>' + ic(I.check) + 'Survey done: book installation</button>' : '') + '</div></div>' +
        K.tabs('jf', tabs, jfState.tab) + '<div data-jfb></div>',
        '<button class="btn" data-pdf="sheet">' + ic(I.dl) + 'Job card PDF</button>' + (cs ? '<button class="btn" data-pdf="report">' + ic(I.dl) + 'Job report</button>' : '') + (j.completed ? '<button class="btn" data-pdf="card">' + ic(I.dl) + 'Warranty card</button><button class="btn" data-pdf="sticker">' + ic(I.dl) + 'System label</button>' : '') +
        (f.can_work && !j.completed ? '<button class="btn sun" data-done>' + ic(I.check) + 'Complete job</button>' : '') + (j.completed && (K.can('reports') || K.can('settings')) ? '<button class="btn" data-reopen>Reopen</button>' : ''), true);
      $$('[data-tabs="jf"] button', dr).forEach(function (b) { b.onclick = function () { jfState.tab = b.dataset.t; K.jobFile(id); }; });
      $$('[data-pdf]', dr).forEach(function (b) { b.onclick = function () { K.open('jobs/' + id + '/' + b.dataset.pdf + '.pdf'); }; });
      var body = $('[data-jfb]', dr), reload = function (t) { K.jobFile(id, t); };
      var bk = $('[data-book]', dr);
      if (bk) bk.onclick = function () {
        K.api('team').then(function (team) {
          var st = (K.me.settings || {}).job_stages || [], next = st[1] || 'Scheduled';
          var m = K.modal('Book the installation', '<p class="sub">The survey is done. Pick the installation date and who is going: the job moves to ' + esc(next) + ' and goes on the schedule.</p>' + '<div class="grid2">' + K.field('Installation date', 'date', j.date && j.date >= K.today() ? j.date : K.add(K.today(), 1), 'date') + K.field('Start time', 'time', '08:00', 'time') + '</div>' + K.teamPick('techs', j.techs, team), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Book installation</button>');
          $('[data-go]', m).onclick = function () {
            var x = K.read(m); if (!x.date) { K.toast('Pick the installation date.', true); return; }
            this.disabled = true;
            K.api('jobs/' + id, { body: { stage: next, date: x.date, techs: x.techs } }).then(function () {
              return K.api('events', { body: { title: (c.name ? c.name + ': ' : '') + 'Installation', kind: 'Install', start: x.date + ' ' + (x.time || '08:00') + ':00', who: x.techs, location: j.location || '', job_id: id } });
            }).then(function () { K.closeModal(); K.toast('Installation booked for ' + K.d(x.date) + ' and added to the schedule.'); reload(); }).catch(K.fail);
          };
        }).catch(K.fail);
      };
      var done = $('[data-done]', dr);
      if (done) done.onclick = function () {
        var signed = j.sheet && j.sheet.signed_at;
        var outT = (f.equipment || []).filter(function (t) { return t.holder; });
        var m = K.modal('Complete JOB-' + j.id, (outT.length ? '<div class="notice">' + outT.length + ' tool' + (outT.length === 1 ? ' is' : 's are') + ' still out on this job: ' + esc(outT.map(function (t) { return t.name + ' (' + t.holder + ')'; }).join(', ')) + '. Sign them back in on the Materials tab.</div>' : '') + (signed ? '<p>The job card was signed by <b>' + esc(j.sheet.client_name) + '</b>.</p>' : '<div class="notice">The job card is not signed yet. Get it signed on the phone, or add a photo of the signed paper job card on the Job card tab.</div>' + (K.can('reports') || K.can('settings') ? K.field('Complete without a signed job card', 'without_sheet', 0, 'toggle') : '')) +
          K.field('Completion date', 'date', K.today(), 'date', { hint: 'Materials used on the job are booked as cost on this date. Anything invoiced but not issued from the store is issued now.' }),
          '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Complete job</button>');
        $('[data-go]', m).onclick = function () { K.api('jobs/' + id + '/complete', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.dirty = true; reload('overview'); }).catch(K.fail); };
      };
      var ro = $('[data-reopen]', dr);
      if (ro) ro.onclick = function () { K.confirm('Reopen this job? Its cost moves back to work in progress until it is completed again.', 'Reopen').then(function (y) { if (y) K.api('jobs/' + id + '/complete', { body: { action: 'reopen' } }).then(function (r) { K.toast(r.message); K.dirty = true; reload(); }).catch(K.fail); }); };

      /* ---- overview ---- */
      if (jfState.tab === 'overview') {
        var tl = f.timeline.slice().reverse();
        body.innerHTML = K.jobSteps(f) + (cs ? costCard(cs) : '') +
          (f.docs.length ? '<div class="box"><h3>Quotations and invoices</h3>' + K.table([{ k: 'number', label: 'Number', f: function (x) { return '<a href="#" data-jdoc="' + x.id + '"><b class="mono">' + esc(x.number) + '</b></a>'; } }, { k: 'type', label: 'Type', f: function (x) { return x.type === 'quote' ? 'Quotation' : 'Invoice'; } }, { k: 'date', label: 'Date', f: function (x) { return ds(x.date); } }, { k: 'state', label: 'Status', f: function (x) { return K.badge(x.state || x.status); } }, x0(f.docs[0], 'total') ? { k: 'total', label: 'Total', n: 1, f: function (x) { return (x.currency === 'USD' ? 'USD ' + (+x.total).toFixed(2) : money(x.total)); } } : null], f.docs, { stack: false }) + '</div>' : '') +
          (f.install ? '<div class="box"><h3>Installation page</h3><p class="sub">The QR label and warranty card open this page. It shows the system, warranties and service history; no phone number, address or photos.</p><div class="acts"><a class="btn" target="_blank" rel="noopener" href="' + esc(K.me.site || (window.DESK && DESK.site) || '/') + 'installation/?c=' + esc(f.install.code) + '">' + ic(I.ext) + 'Open the page</a>' + (c.phone ? '<a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(c.phone) + '?text=' + encodeURIComponent('Hello ' + String(c.name || '').split(' ')[0] + ', your installation page with warranties and support: ' + (window.DESK ? DESK.site : '/') + 'installation/?c=' + f.install.code) + '">' + ic(I.wa) + 'Send on WhatsApp</a>' : '') + '</div>' + (f.install.next_service ? '<p class="tiny">Next service due ' + d(f.install.next_service) + '.</p>' : '') + '</div>' : '') +
          '<div class="box"><h3>Timeline</h3>' + (f.can_work ? '<div class="jfnote"><input data-note placeholder="Add a note to the job file" style="flex:1"><button class="btn" data-addnote>Add note</button></div>' : '') +
          '<ol class="tline">' + tl.map(function (t) { return '<li class="k-' + esc(t.kind) + '"><time>' + (t.at ? ds(t.at) + ' ' + K.t(t.at) : '') + '</time><span>' + esc(t.text) + (t.who ? ' <small>' + esc(t.who) + '</small>' : '') + '</span></li>'; }).join('') + '</ol></div>' +
          (f.reviews.length ? '<div class="box"><h3>Reviews</h3>' + f.reviews.map(function (r) { return '<p>' + (r.kind === 'supplier' ? '<b>' + esc(r.supplier) + '</b>: quality ' + r.quality + ', delivery ' + r.delivery + ', price ' + r.price : '<b>Client</b>: ' + '★★★★★'.slice(0, +r.rating) + '☆☆☆☆☆'.slice(0, 5 - r.rating)) + (r.comment ? '<br><small>' + esc(r.comment) + '</small>' : '') + '</p>'; }).join('') + '</div>' : '');
        $$('[data-stepgo]', body).forEach(function (b) { b.onclick = function () { var g = b.dataset.stepgo; if (/^doc:/.test(g)) { K.closeDrawer && K.closeDrawer(); K.openDoc(+g.slice(4)); } else if (g === 'book') { var bkb = $('[data-book]', dr); if (bkb) bkb.click(); } else if (g === 'done') { var dn = $('[data-done]', dr); if (dn) dn.click(); } else { jfState.tab = g; K.jobFile(id); } }; });
        var an = $('[data-addnote]', body);
        if (an) an.onclick = function () { var t = $('[data-note]', body).value.trim(); if (!t) return; K.api('jobs/' + id + '/note', { body: { text: t } }).then(function () { reload(); }).catch(K.fail); };
      }

      /* ---- materials ---- */
      if (jfState.tab === 'materials') {
        var held = {}; f.held.forEach(function (h) { held[h.product_id] = h; });
        var sc = (j.sheet && j.sheet.site_check) || {}, bought = f.bought || [];
        var low = function (x) { return String(x || '').toLowerCase().trim(); };
        var gotFor = function (name) { var n = low(name); return bought.filter(function (b) { var bn = low(b.name); return bn === n || (n.length > 5 && bn.length > 5 && (bn.indexOf(n) > -1 || n.indexOf(bn) > -1)); }); };
        var used = {};
        var rows = f.planned.map(function (p) { if (p.typed) { var g = gotFor(p.name); g.forEach(function (b) { used[b.key] = 1; }); var q = g.reduce(function (a, b) { return a + b.qty; }, 0); return { key: p.key, product_id: 0, typed: 1, acc: /accessor|sundr|consumable/i.test(p.name) ? 1 : 0, name: p.name + (p.unit && p.unit !== 'Lot' ? ' (' + p.unit + ')' : ''), planned: p.qty, issued: q, returned: 0, used: q, stock: '' }; } var h = held[p.product_id] || {}; return { key: 'p' + p.product_id, product_id: p.product_id, name: p.name, planned: p.qty, issued: h.issued || 0, returned: h.returned || 0, used: h.qty || 0, stock: p.stock }; });
        var extras = [];
        f.held.forEach(function (h) { if (!f.planned.some(function (p) { return p.product_id === h.product_id; })) extras.push({ key: 'p' + h.product_id, product_id: h.product_id, name: h.name, planned: 0, issued: h.issued, returned: h.returned, used: h.qty, stock: '' }); });
        bought.forEach(function (b) { if (!used[b.key]) extras.push({ key: b.key, product_id: 0, typed: 1, name: b.name, planned: 0, issued: b.qty, returned: 0, used: b.qty, stock: '' }); });
        var ticked = function (r) { return '<label class="sitechk"><input type="checkbox" data-sc="' + esc(r.key) + '"' + (sc[r.key] ? ' checked' : '') + (f.can_work && !j.completed ? '' : ' disabled') + ' aria-label="Checked on site: ' + esc(r.name) + '">' + (sc[r.key] ? '<small>' + esc(sc[r.key].by || '') + '</small>' : '') + '</label>'; };
        var cols = function (extra) { return [{ k: 'name', label: 'Item', f: function (r) { return esc(r.name) + (r.typed && !extra && !r.acc ? ' <span class="st">' + (r.issued > 0 ? 'Bought for the job' : 'To buy') + '</span>' : ''); } }].concat(extra ? [] : [{ k: 'planned', label: 'On the quotation', n: 1, f: function (r) { return num(r.planned); } }]).concat([{ k: 'issued', label: extra ? 'Got' : 'Issued or bought', n: 1, f: function (r) { return r.acc ? '<span class="tiny">See accessories below</span>' : num(r.issued); } }, { k: 'returned', label: 'Returned', n: 1, f: function (r) { return r.typed ? '' : num(r.returned); } }, { k: 'used', label: 'On the job', n: 1, f: function (r) { return r.acc ? '' : '<b' + (!extra && r.used + 0.0001 < r.planned ? ' class="down"' : '') + '>' + num(r.used) + '</b>'; } }, f.can_issue ? { k: 'stock', label: 'In store', n: 1, f: function (r) { return r.stock === '' ? '' : num(r.stock); } } : null, { k: 'key', label: 'Checked on site', f: ticked }]).filter(Boolean); };
        body.innerHTML = '<p class="sub">Everything on the quotation except installation and transport, with what went out to site. The team ticks each item on site against what the client was promised. Items leave stock when issued; their cost counts to the job when it is completed.</p>' +
          '<div class="box"><h3>Items the client was promised</h3>' + K.table(cols(false), rows, { empty: 'No items on the quotation yet', stack: false }) + '</div>' +
          '<div class="box"><h3>Tools on this job</h3>' + ((f.equipment || []).length ? K.table([{ k: 'name', label: 'Tool', f: function (t) { return esc(t.name) + (t.tag ? ' <span class="tiny mono">' + esc(t.tag) + '</span>' : ''); } }, { k: 'holder', label: 'With' }, { k: 'due', label: 'Due back', f: function (t) { return t.due ? ds(t.due) : ''; } }, { k: 'id', label: '', f: function (t) { return (K.can('equipment') || K.can('settings')) ? '<button class="btn sm" data-tin="' + t.id + '">Returned</button>' : ''; } }], f.equipment, { stack: false }) : '<p class="tiny" style="margin:0 0 8px">No tools signed out to this job.</p>') + ((K.can('equipment') || K.can('settings')) && !j.completed ? '<button class="btn" data-tout>' + ic(I.plus) + 'Issue tools</button>' : '') + '</div>' +
          (extras.length ? '<div class="box"><h3>Accessories and extras</h3><p class="sub">Not listed on the quotation: block board, wall plugs, conduit and the like. Their cost counts against the accessories line.</p>' + K.table(cols(true), extras, { stack: false }) + '</div>' : '') +
          (j.completed ? '<p class="tiny">This job is completed. Reopen it to change materials.</p>' : '<div class="acts">' + (f.can_issue ? '<button class="btn sun" data-iss>Issue items to the job</button>' : '') + (f.can_return && f.held.length ? '<button class="btn" data-ret>Return unused items</button>' : '') + (f.can_return ? '<button class="btn" data-brk>Report broken or missing</button>' : '') + '</div>') +
          (f.purchases.length ? '<div class="box"><h3>Bought for this job</h3>' + K.table([{ k: 'number', label: 'Order' }, { k: 'supplier', label: 'Supplier' }, { k: 'status', label: 'Status', f: function (p) { return K.badge(p.status); } }], f.purchases, { stack: false }) + '</div>' : '');
        $$('[data-sc]', body).forEach(function (c) { c.onchange = function () { var o = {}; o[c.dataset.sc] = c.checked ? 1 : 0; K.api('jobs/' + id + '/sheet', { body: { site_check: o } }).then(function () { K.toast(c.checked ? 'Ticked as on site' : 'Tick removed'); }).catch(function (e) { c.checked = !c.checked; K.fail(e); }); }; });
        $$('[data-tin]', body).forEach(function (b) { b.onclick = function () { var m = K.modal('Tool returned', K.field('Condition', 'cond', 'OK', 'select', { options: [['OK', 'OK'], ['Needs repair', 'Needs repair'], ['Damaged', 'Damaged'], ['Lost', 'Lost']] }) + K.field('Note', 'note', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Sign back in</button>'); $('[data-go]', m).onclick = function () { K.api('equipment/' + b.dataset.tin + '/in', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); reload(); }).catch(K.fail); }; }; });
        var tout = $('[data-tout]', body);
        if (tout) tout.onclick = function () {
          Promise.all([K.api('equipment'), K.api('tool-kits').catch(function () { return []; }), K.api('team').catch(function () { return []; })]).then(function (res) {
            var eq = res[0].filter(function (e) { return !e.holder && ['Lost', 'Retired', 'Damaged'].indexOf(e.cond) < 0; }), kits = res[1] || [], team = res[2] || [];
            var kinds = {}; eq.forEach(function (e) { var k = e.kind || 'Other tools'; (kinds[k] = kinds[k] || []).push(e); });
            var first = String(j.techs || '').split(',')[0].trim();
            var m = K.modal('Issue tools to JOB-' + j.id,
              (kits.length ? '<div class="f"><label>Tool kit</label><select data-kit><option value="">Pick a kit, or tick tools below</option>' + kits.map(function (k, i) { return '<option value="' + i + '">' + esc(k.name) + ' (' + k.ids.length + ')</option>'; }).join('') + '</select></div>' : '<p class="sub">Tick the tools going to site. Save them as a kit (for example "Solar installation" or "Welding") to issue them in one step next time.</p>') +
              (eq.length ? Object.keys(kinds).sort().map(function (k) { return '<div class="flabel">' + esc(k) + '</div>' + kinds[k].map(function (e) { return '<label class="tog"><span>' + esc(e.name) + (e.tag ? ' <small class="tiny mono">' + esc(e.tag) + '</small>' : '') + (e.cond !== 'OK' ? ' <small class="down">' + esc(e.cond) + '</small>' : '') + '</span><input type="checkbox" class="sw" data-tq="' + e.id + '"></label>'; }).join(''); }).join('') : '<div class="notice">Every tool is out or not usable. Add tools under Tools and equipment.</div>') +
              '<div class="grid2">' + K.field('Taken by', 'holder', first, 'text', { list: 'tk-team' }) + K.field('Due back', 'due', j.date && j.date >= K.today() ? K.add(j.date, 1) : K.add(K.today(), 1), 'date') + '</div><datalist id="tk-team">' + team.map(function (t) { return '<option value="' + esc(t.name) + '">'; }).join('') + '</datalist>' +
              K.field('Save these tools as a kit (optional)', 'kit', '', 'text', { ph: 'e.g. Solar installation, Welding, CCTV' }),
              '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Issue tools</button>');
            var ks = $('[data-kit]', m); if (ks) ks.onchange = function () { var k = kits[+ks.value]; $$('[data-tq]', m).forEach(function (c) { c.checked = !!k && k.ids.indexOf(+c.dataset.tq) > -1; }); };
            $('[data-go]', m).onclick = function () {
              var x = K.read(m), ids = $$('[data-tq]', m).filter(function (c) { return c.checked; }).map(function (c) { return +c.dataset.tq; });
              if (!ids.length) { K.toast('Tick at least one tool.', true); return; }
              if (String(x.holder || '').trim().length < 2) { K.toast('Who is taking them?', true); return; }
              var bt = this; bt.disabled = true; var ok = 0, bad = [];
              var save = x.kit && x.kit.trim() ? K.api('tool-kits', { body: { name: x.kit.trim(), ids: ids } }).catch(function () {}) : Promise.resolve();
              save.then(function () { return ids.reduce(function (p, tid) { return p.then(function () { return K.api('equipment/' + tid + '/out', { body: { holder: x.holder, job_id: id, due: x.due } }).then(function () { ok++; }).catch(function (e) { bad.push(e.message); }); }); }, Promise.resolve()); })
                .then(function () { K.closeModal(); K.toast(ok + ' tool' + (ok === 1 ? '' : 's') + ' issued to ' + x.holder + '.' + (bad.length ? ' ' + bad.join(' ') : ''), !!bad.length); reload(); });
            };
          }).catch(K.fail);
        };
        var iss = $('[data-iss]', body);
        if (iss) iss.onclick = function () {
          K.products().then(function (ps) {
            var goods = ps.filter(function (p) { return p.kind === 'product'; });
            var pre = rows.filter(function (r) { return !r.typed && r.planned > r.issued - r.returned; });
            var m = K.modal('Issue items to JOB-' + j.id, '<p class="sub">Planned items still to issue are filled in. Change the quantities to what is actually going out.</p><table class="lines"><thead><tr><th>Item</th><th class="n">In store</th><th class="n">Issue</th></tr></thead><tbody data-il>' + pre.map(function (r) { return '<tr><td>' + esc(r.name) + '</td><td class="n">' + num(r.stock) + '</td><td class="n"><input type="number" min="0" step="any" style="width:90px" data-iq="' + r.product_id + '" value="' + Math.max(0, Math.min(+r.stock, r.planned - (r.issued - r.returned))) + '"></td></tr>'; }).join('') + '</tbody></table>' +
              '<div class="grid2"><div class="f"><label>Add another item</label><select data-ia><option value="">Choose…</option>' + sel(goods.map(function (p) { return [p.id, p.name + ' (' + num(p.stock) + ' in store)']; }), '') + '</select></div><div></div></div>' + K.field('Extra items beyond the invoice', 'extra', 0, 'toggle', { hint: 'Tick only for items that are not on an older invoice (that stock already left when it was invoiced).' }),
              '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Issue</button>');
            $('[data-ia]', m).onchange = function (e) { var p = goods.filter(function (x) { return x.id == e.target.value; })[0]; if (!p) return; $('[data-il]', m).insertAdjacentHTML('beforeend', '<tr><td>' + esc(p.name) + '</td><td class="n">' + num(p.stock) + '</td><td class="n"><input type="number" min="0" step="any" style="width:90px" data-iq="' + p.id + '" value="1"></td></tr>'); e.target.value = ''; };
            $('[data-go]', m).onclick = function () { var items = $$('[data-iq]', m).map(function (i) { return { product_id: +i.dataset.iq, qty: +i.value }; }).filter(function (x) { return x.qty > 0; }); K.api('jobs/' + id + '/issue', { body: { items: items, extra: K.read(m).extra } }).then(function (r) { K.closeModal(); K.toast(r.message); K.dirty = true; reload(); }).catch(K.fail); };
          });
        };
        var ret = $('[data-ret]', body);
        if (ret) ret.onclick = function () {
          var m = K.modal('Return unused items', '<table class="lines"><thead><tr><th>Item</th><th class="n">On the job</th><th class="n">Returning</th></tr></thead><tbody>' + f.held.filter(function (h) { return h.qty > 0; }).map(function (h) { return '<tr><td>' + esc(h.name) + '</td><td class="n">' + num(h.qty) + '</td><td class="n"><input type="number" min="0" max="' + h.qty + '" step="any" style="width:90px" data-rq="' + h.product_id + '" value=""></td></tr>'; }).join('') + '</tbody></table>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Return to store</button>');
          $('[data-go]', m).onclick = function () { var items = $$('[data-rq]', m).map(function (i) { return { product_id: +i.dataset.rq, qty: +i.value }; }).filter(function (x) { return x.qty > 0; }); K.api('jobs/' + id + '/return', { body: { items: items } }).then(function (r) { K.closeModal(); K.toast(r.message); K.dirty = true; reload(); }).catch(K.fail); };
        };
        var brk = $('[data-brk]', body);
        if (brk) brk.onclick = function () { K.reportDamage({ job_id: id, items: rows }); };
      }

      /* ---- job card ---- */
      if (jfState.tab === 'sheet') sheetTab(body, f, reload);

      /* ---- site survey ---- */
      if (jfState.tab === 'survey') surveyTab(body, f, reload);

      /* ---- costs and claims ---- */
      if (jfState.tab === 'costs') {
        var a = cs ? cs.actual : null;
        body.innerHTML = (cs ? costCard(cs) + '<div class="box"><h3>Where the cost comes from</h3>' + K.table([{ k: 'k', label: '' }, { k: 'e', label: 'Expected', n: 1 }, { k: 'a', label: 'Actual', n: 1 }], [
          { k: 'Materials (from the store and bought for the project)', e: money(cs.expected.materials), a: money(a.materials) },
          { k: 'Other items bought for the project', e: '', a: money(a.direct) },
          { k: 'Labour' + (cs.day_rate ? ' (' + money(cs.day_rate) + ' a day for the crew)' : ''), e: money(cs.expected.labour), a: money(a.labour) },
          { k: 'Transport and other job expenses', e: '', a: money(a.expenses) },
          { k: 'Damage and losses', e: '', a: money(a.losses) }
        ], { stack: false }) + ((K.can('reports') || K.can('crm') || K.can('settings')) ? '<div class="grid3" data-lab>' + K.field('Planned days on site', 'plan_days', (j.sheet && j.sheet.plan_days) || '', 'number', { step: '0.5', min: 0 }) + K.field('Actual days on site', 'days', +j.labour_days || '', 'number', { step: '0.5', min: 0 }) + '<div class="f"><label>&nbsp;</label><button class="btn" data-slab>Save days</button></div></div><p class="tiny">Labour uses each technician\'s day rate from Team. Leave blank if you do not track labour per job.</p>' : '') + '</div>' : '') +
          ((cs && cs.compare_rows && cs.compare_rows.length) || K.can('purchases') ? '<div class="box"><h3>Charged against cost, item by item</h3><p class="sub">What the client pays for each item on the quotation, beside what it really cost: issued from the store, bought from suppliers, or paid in cash or M-Pesa for this project. Small items not on the quotation (block board, wall plugs, conduit) count against the accessories line.</p>' + (cs && cs.compare_rows && cs.compare_rows.length ? K.table([{ k: 'item', label: 'Item', f: function (r) { return esc(r.item) + (r.extra ? ' <span class="st">Not on the quotation</span>' : '') + (r.parts && r.parts.length ? '<div class="tiny">Includes ' + esc(r.parts.slice(0, 8).join(', ')) + (r.parts.length > 8 ? ' and ' + (r.parts.length - 8) + ' more' : '') + '</div>' : ''); } }, { k: 'quoted_qty', label: 'Quoted', n: 1, f: function (r) { return r.quoted_qty ? K.num(r.quoted_qty) : '<span class="mut">—</span>'; } }, { k: 'charged', label: 'Charged (excl. VAT)', n: 1, f: function (r) { return r.charged ? money(r.charged) : '<span class="mut">—</span>'; } }, { k: 'actual', label: 'Actual cost', n: 1, f: function (r) { return r.actual ? money(r.actual) : '<span class="mut">Not bought yet</span>'; } }, { k: 'margin', label: 'Margin', n: 1, f: function (r) { if (!r.actual) return '<span class="mut">—</span>'; var pc = r.charged ? Math.round(r.margin / r.charged * 100) : null; return '<b class="' + (r.margin < 0 || (pc !== null && pc < (+K.me.settings.margin_alert || 15)) ? 'down' : 'up') + '">' + money(r.margin) + (pc !== null ? ' · ' + pc + '%' : '') + '</b>'; } }], cs.compare_rows, { stack: false }) : '<p class="tiny">Nothing quoted or bought for this project yet.</p>') + (K.can('purchases') ? '<button class="btn sun" data-ordp>' + ic(I.plus) + 'Order materials for this project</button>' : '') + '</div>' : '') +
          ((cs && cs.purchase_rows && cs.purchase_rows.length) ? '<div class="box"><h3>Bought from suppliers for this project</h3>' + K.table([{ k: 'date', label: 'Date', f: function (r) { return ds(r.date); } }, { k: 'number', label: 'Order', f: function (r) { return '<span class="mono">' + esc(r.number) + '</span>'; } }, { k: 'supplier', label: 'Supplier' }, { k: 'item', label: 'Item' }, { k: 'qty', label: 'Qty', n: 1, f: function (r) { return K.num(r.qty); } }, { k: 'status', label: 'Status', f: function (r) { return K.badge(r.status); } }, { k: 'cost', label: 'Cost', n: 1, f: function (r) { return money(r.cost); } }], cs.purchase_rows, { stack: false }) + '</div>' : '') +
          '<div class="box"><h3>Job expenses and claims</h3><p class="sub">Fuel, fares, meals or small items paid on the job. Staff who paid from their own pocket send a claim; the accountant approves it and pays it back.</p>' +
          ((cs && cs.expense_rows.length) ? K.table([{ k: 'date', label: 'Date', f: function (e) { return ds(e.date); } }, { k: 'category', label: 'Category' }, { k: 'description', label: 'Details' }, { k: 'reference', label: 'Code' }, { k: 'status', label: 'Status', f: function (e) { return e.status ? K.badge(e.status) : ''; } }, { k: 'amount', label: 'Amount', n: 1, f: function (e) { return money(e.amount); } }], cs.expense_rows, { stack: false }) : '') +
          (f.can_work ? '<button class="btn sun" data-claim>' + ic(I.plus) + 'Claim a job expense</button>' : '') + '</div>' +
          (f.incidents.length ? '<div class="box"><h3>Damage and loss</h3>' + K.table([{ k: 'date', label: 'Date', f: function (x) { return ds(x.date); } }, { k: 'label', label: 'What' }, { k: 'note', label: 'Details' }, { k: 'status', label: 'Outcome', f: function (x) { return K.badge(x.status); } }], f.incidents, { stack: false }) + '</div>' : '');
        // Item-by-item margins first: it is what the owner checks most.
        var chb = $$('.box', body).filter(function (x) { var h = x.querySelector('h3'); return h && /^Charged against cost/.test(h.textContent); })[0], wcb = $$('.box', body).filter(function (x) { var h = x.querySelector('h3'); return h && /^Where the cost comes from/.test(h.textContent); })[0];
        if (chb && wcb) wcb.parentNode.insertBefore(chb, wcb);
        var sl = $('[data-slab]', body);
        if (sl) sl.onclick = function () { var x = K.read($('[data-lab]', body)); K.api('jobs/' + id + '/labour', { body: { days: +x.days || 0, plan_days: x.plan_days === '' ? 0 : +x.plan_days } }).then(function () { K.toast('Saved'); reload(); }).catch(K.fail); };
        var cl = $('[data-claim]', body);
        if (cl) cl.onclick = function () { K.claimForm(id, function () { reload(); }); };
        var op = $('[data-ordp]', body);
        if (op) op.onclick = function () { K.orderForProject({ job: id, rows: (cs && cs.compare_rows) || [], done: function () { reload(); } }); };
      }

      /* ---- support ---- */
      if (jfState.tab === 'support') {
        body.innerHTML = '<div class="box"><h3>Support tickets</h3>' + K.table([{ k: 'number', label: 'Ticket', f: function (t) { return '<b class="mono">' + esc(t.number) + '</b>'; } }, { k: 'problem', label: 'Problem' }, { k: 'status', label: 'Status', f: function (t) { return K.badge(t.status); } }, { k: 'created', label: 'Opened', f: function (t) { return ds(t.created); } }], f.tickets, { empty: 'No support requests on this job', stack: false }) + (K.can('tickets') ? '<button class="btn sun" data-nt>' + ic(I.plus) + 'New ticket for this job</button>' : '') + '</div>' +
          (f.equipment.length ? '<div class="box"><h3>Tools out on this job</h3>' + K.table([{ k: 'tag', label: 'Tag' }, { k: 'name', label: 'Item' }, { k: 'holder', label: 'With' }, { k: 'due', label: 'Due back', f: function (e) { return ds(e.due); } }], f.equipment, { stack: false }) + '</div>' : '') +
          (f.can_work && j.completed ? '<div class="box"><h3>Client review</h3><p class="sub">Record the client\'s rating at handover. Only reviews they agree to share can go on the website.</p><div class="grid2">' + K.field('Rating', 'rating', 5, 'select', { options: [[5, '5, excellent'], [4, '4, good'], [3, '3, fair'], [2, '2, poor'], [1, '1, very poor']] }) + K.field('Comment', 'comment', '', 'text') + '</div>' + K.field('The client agrees to show it on the website', 'consent', 0, 'toggle') + '<button class="btn" data-rv>Save review</button></div>' : '');
        var nt = $('[data-nt]', body);
        if (nt) nt.onclick = function () { K.editTicket(null, { job_id: id, customer_id: c.id, name: c.name, phone: c.phone }); };
        var rv = $('[data-rv]', body);
        if (rv) rv.onclick = function () { K.api('jobs/' + id + '/review', { body: K.read(rv.closest('.box')) }).then(function (r) { K.toast(r.message); reload(); }).catch(K.fail); };
      }
    }).catch(K.fail);
  };
  var x0 = function (o, k) { return o && o[k] !== undefined; };
  var costCard = function (cs) {
    var alertAt = +K.me.settings.margin_alert || 15, est = cs.expected_cost > 0.5, ok = cs.margin_pct >= alertAt;
    return '<div class="kpis jfk"><div class="kpi"><small>Agreed price (excl. VAT)</small><b>' + money(cs.agreed) + '</b><span class="tiny">from the ' + esc(cs.agreed_from || 'job') + '</span></div>' +
      '<div class="kpi"><small>Expected profit</small><b>' + (est ? money(cs.expected_profit) : '—') + '</b><span class="tiny">' + (est ? 'cost estimate ' + money(cs.expected_cost) : 'no cost estimate on the quotation') + '</span></div>' +
      '<div class="kpi"><small>Profit so far</small><b class="' + (cs.actual_profit >= 0 && ok ? 'up' : 'down') + '">' + money(cs.actual_profit) + '</b><span class="tiny">cost so far ' + money(cs.actual_cost) + '</span></div>' +
      '<div class="kpi"><small>Margin</small><b class="' + (ok ? 'up' : 'down') + '">' + pct(cs.margin_pct) + '</b><span class="tiny">' + (est && Math.abs(cs.variance) > 0.5 ? (cs.variance > 0 ? '+' : '') + money(cs.variance) + ' against the estimate' : 'alert below ' + alertAt + '%') + '</span></div></div>';
  };

  /* ------------------------------------------------------------ job card tab: works on the phone, offline too */
  /* The job card's own details: what goes on the printed card, editable until both sides have signed. */
  var jcBox = function (j, sh, f) {
    var locked = !!(sh.signed_at && sh.dss_at);
    var conds = (f.conditions || ['Tested working', 'Working', 'Partly working', 'Faulty', 'Under repair', 'Warranty expired']).map(function (c) { return [c, c]; });
    var arrived = sh.arrived ? String(sh.arrived).slice(0, 10) : '';
    var fd = function (lab, k, v, t, o) { return '<div' + (locked ? ' data-lockf' : '') + '>' + K.field(lab, k, v, t, o || {}) + '</div>'; };
    return '<div class="box"><h3>Job card</h3>' +
      (locked ? '<div class="notice ok">Signed by the client and for the company, so the card is final. Only its status can change, and each change is kept with the date.</div>' : '<p class="sub">This is what prints on the job card the client receives. Write it in full; nothing here is fixed wording.</p>') +
      fd('Job', 'job_label', sh.job_label || String(j.title || '').replace(/\s*·\s*(INV|QUO|Q)-?\d+\s*$/, ''), 'text', { hint: 'Short summary in the Job column, e.g. 8kW with 16kWh lithium battery and 7kWp solar.' }) +
      '<div class="grid3">' + fd('Installation started', 'started', sh.started || arrived || j.date || '', 'date') + fd('Commissioned on', 'commissioned', sh.commissioned || j.completed || '', 'date') + fd('Completed on', 'completed_on', sh.completed_on || j.completed || '', 'date') + '</div>' +
      '<div class="grid2">' + K.field('Status', 'condition', sh.condition || 'Tested working', 'select', { options: conds, hint: locked ? 'Changing it later is recorded in the status history.' : '' }) + (locked ? K.field('Reason for the change', 'condition_note', '', 'text', { ph: 'e.g. Inverter fault found on service visit' }) : K.field('Requested by', 'requested_by', sh.requested_by || '', 'text', { ph: 'Who asked for the work' })) + '</div>' +
      fd('Site description', 'site_desc', sh.site_desc || '', 'textarea', { ph: 'The site and the scope, e.g. Supply and installation of an 8kW solar PV system with a 16.1kWh lithium battery, testing and commissioning.' }) +
      fd('Job description and remarks', 'work', sh.work || '', 'textarea', { ph: 'What was supplied and installed, where, and how it was protected and earthed.' }) +
      fd('Solution', 'solution', sh.solution || '', 'textarea', { ph: 'How the system now runs for the client, e.g. solar first with KPLC as backup, remote monitoring on Wi-Fi.' }) +
      fd('Warranty', 'warranty_note', sh.warranty_note || f.warranty_default || '', 'text', { hint: 'Filled in from the products on the job. Change it if anything was agreed differently.' }) +
      (sh.vcode ? '<p class="tiny">Check code <b class="mono">' + esc(String(sh.vcode).replace(/(.{4})(?=.)/g, '$1-')) + '</b>' + (sh.fp ? ' · fingerprint <b class="mono">' + esc(sh.fp) + '</b>' : '') + ' · anyone can confirm the card at <a target="_blank" rel="noopener" href="' + esc((f.verify_url || '/verify/') + '?c=' + sh.vcode) + '">' + esc(String(f.verify_url || '/verify/').replace(/^https?:\/\//, '')) + '</a></p>' : '') +
      (sh.dss_at ? '<p class="tiny">Signed for the company by ' + esc(sh.dss_name || '') + ' on ' + ds(sh.dss_at) + '.</p>' : '') +
      '</div>';
  };

  var sheetTab = function (body, f, reload) {
    var j = f.job, sh = j.sheet || {}, id = j.id, c = f.customer || {};
    var before = (sh.before || []).slice(), after = (sh.after || []).slice();
    var signed = !!sh.signed_at, locked = !!(sh.signed_at && sh.dss_at);
    var waiting = queue().filter(function (q) { return q.job === id; }).length;
    var rowsH = function (list, key, ph) { return '<div data-rows="' + key + '">' + (list.length ? list : [{ item: '', value: '' }]).map(function (r) { return '<div class="grid2 rrow"><input data-ri placeholder="' + ph[0] + '" value="' + esc(r.item) + '"><input data-rv placeholder="' + ph[1] + '" value="' + esc(r.value) + '"></div>'; }).join('') + '</div><button class="btn sm" type="button" data-addr="' + key + '">' + ic(I.plus) + 'Add a line</button>'; };
    var thumbs = function (list) { return list.map(function (p, i) { return '<figure><img src="' + esc(p.data || p.url) + '" alt=""><figcaption>' + (p.at ? ds(p.at) + ' ' + K.t(p.at) : '') + (p.data ? ' · waiting' : '') + '</figcaption>' + (f.can_work && !signed ? '<button type="button" class="btn ghost sm" data-rmph="' + i + '" aria-label="Remove photo">' + ic(I.x) + '</button>' : '') + '</figure>'; }).join(''); };
    body.innerHTML = (waiting ? '<div class="notice">' + waiting + ' saved job card' + (waiting > 1 ? 's are' : ' is') + ' waiting on this phone and will send when there is signal.</div>' : '') +
      (signed ? '<div class="notice ok">Signed by ' + esc(sh.client_name) + ' on ' + d(sh.signed_at) + ' ' + K.t(sh.signed_at) + '.' + (c.phone ? ' <a target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(c.phone) + '?text=' + encodeURIComponent('Hello ' + String(c.name || '').split(' ')[0] + ', thank you. Your job card for JOB-' + id + ' is ready; we will also email it.') + '">Tell the client on WhatsApp</a>' : '') + '</div>' : '') +
      '<div class="box"><h3>On arrival</h3>' + (sh.arrived ? '<p>Arrived ' + d(sh.arrived) + ' ' + K.t(sh.arrived) + '</p>' : (f.can_work ? '<button class="btn sun" data-arr>I have arrived on site</button>' : '<p class="sub">Not recorded.</p>')) +
      '<div class="flabel">Before photos</div><div class="phgrid" data-ph="before">' + thumbs(before) + '</div>' + (f.can_work && !signed ? '<label class="btn sm">' + ic(I.plus) + 'Take or add photos<input type="file" accept="image/*" capture="environment" multiple hidden data-up="before"></label>' : '') + '</div>' +
      jcBox(j, sh, f) +
      '<div class="box"><h3>Serial numbers and photos</h3>' +
      '<div class="flabel">Serial numbers</div>' + rowsH(sh.serials || [], 'serials', ['Item, e.g. Inverter', 'Serial number']) +
      '<div class="flabel" style="margin-top:12px">Test readings at handover</div>' + rowsH(sh.readings || [], 'readings', ['Check, e.g. Battery charge', 'Reading']) +
      '<div class="flabel" style="margin-top:12px">After photos</div><div class="phgrid" data-ph="after">' + thumbs(after) + '</div>' + (f.can_work && !signed ? '<label class="btn sm">' + ic(I.plus) + 'Take or add photos<input type="file" accept="image/*" capture="environment" multiple hidden data-up="after"></label>' : '') + '</div>' +
      '<div class="box"><h3>Handover</h3>' + K.field('Client comment', 'comment', sh.comment || '', 'textarea', { ph: 'Type what the client says, or use the microphone on the keyboard' }) +
      '<div class="grid2">' + K.field('Client name', 'client_name', sh.client_name || c.name || '', 'text') + K.field('Technician name', 'tech_name', sh.tech_name || (K.me.name || ''), 'text') + '</div>' +
      (signed ? '' : '<div class="flabel">Client signature</div><canvas class="sigpad" data-sig></canvas><button class="btn sm ghost" type="button" data-sigc>Clear</button>') +
      K.field('Client agrees to service reminders', 'optin', sh.optin ? 1 : 0, 'toggle', { hint: 'Sends a reminder when the next service is due.' }) + '</div>' +
      (f.can_work || f.can_dss ? '<div class="acts"><button class="btn" data-save>Save</button>' + (signed || !f.can_work ? '' : '<button class="btn sun" data-sign>Client signs off</button>') + (f.can_dss && !sh.dss_at ? '<button class="btn" data-dss>' + ic(I.check) + 'Sign off for the company</button>' : '') + '<button class="btn ghost" data-jcpdf>' + ic(I.dl) + 'Job card PDF</button></div>' : '') +
      '<details class="tech"><summary>No phone on site? Use the paper job card</summary><p class="sub">Print the blank job card, fill it in by hand and get it signed, then add a photo of it here.</p><div class="acts"><button class="btn" data-paper>Print blank job card</button>' + (f.can_work ? '<button class="btn" data-ppic>Add photo of signed job card</button>' : '') + '</div>' + (sh.paper ? '<p class="tiny"><a target="_blank" rel="noopener" href="' + esc(sh.paper) + '">Signed paper job card</a></p>' : '') + '</details>';
    $$('[data-lockf] input, [data-lockf] textarea, [data-lockf] select', body).forEach(function (el) { el.disabled = true; });
    var sig = $('[data-sig]', body) ? pad($('[data-sig]', body)) : null;
    var sc = $('[data-sigc]', body); if (sc) sc.onclick = function () { sig.clear(); };
    $$('[data-addr]', body).forEach(function (b) { b.onclick = function () { $('[data-rows="' + b.dataset.addr + '"]', body).insertAdjacentHTML('beforeend', '<div class="grid2 rrow"><input data-ri><input data-rv></div>'); }; });
    var lists = { before: before, after: after };
    var redrawPh = function (k) { $('[data-ph="' + k + '"]', body).innerHTML = thumbs(lists[k]); bindRm(); };
    var bindRm = function () { $$('[data-rmph]', body).forEach(function (b) { b.onclick = function () { var k = b.closest('[data-ph]').dataset.ph; lists[k].splice(+b.dataset.rmph, 1); redrawPh(k); }; }); };
    bindRm();
    $$('[data-up]', body).forEach(function (inp) {
      inp.onchange = function (e) {
        var k = inp.dataset.up, files = Array.prototype.slice.call(e.target.files);
        here().then(function (geo) {
          files.forEach(function (fl) {
            shrink(fl).then(function (data) {
              if (!data) return;
              var at = new Date(), stamp = K.iso(at) + ' ' + at.toTimeString().slice(0, 8);
              var item = { data: data, at: stamp, geo: geo };
              lists[k].push(item); redrawPh(k);
              if (navigator.onLine) K.upload(dataToFile(data, 'job-' + id + '-' + k + '.jpg')).then(function (u) { delete item.data; item.url = u; redrawPh(k); }).catch(function () {});
            });
          });
        });
      };
    });
    var collect = function () {
      var x = K.read(body), rows = function (key) { return $$('[data-rows="' + key + '"] .rrow', body).map(function (r) { return { item: $('[data-ri]', r).value.trim(), value: $('[data-rv]', r).value.trim() }; }).filter(function (r) { return r.item || r.value; }); };
      var out = { requested_by: x.requested_by, comment: x.comment, client_name: x.client_name, tech_name: x.tech_name, optin: x.optin, serials: rows('serials'), readings: rows('readings'), before: lists.before, after: lists.after, condition: x.condition, condition_note: x.condition_note };
      if (!locked) ['job_label', 'started', 'commissioned', 'completed_on', 'site_desc', 'work', 'solution', 'warranty_note'].forEach(function (k) { if (k in x) out[k] = x[k]; });
      return out;
    };
    var send = function (b, msg) {
      var pending = b.before.concat(b.after).some(function (p) { return p.data; });
      if (!navigator.onLine || pending) {
        var q = queue().filter(function (x) { return !(x.job === id && !x.body.signed); }); q.push({ job: id, body: b }); if (setQueue(q)) K.toast(navigator.onLine ? 'Saved. Photos are uploading.' : 'No signal: saved on this phone. It sends by itself when you are back online.');
        K.flushSheets(); return Promise.resolve();
      }
      b.before = b.before.map(function (p) { return { url: p.url, at: p.at, geo: p.geo }; }); b.after = b.after.map(function (p) { return { url: p.url, at: p.at, geo: p.geo }; });
      return K.api('jobs/' + id + '/sheet', { body: b }).then(function () { K.toast(msg || 'Saved'); reload('sheet'); }).catch(function (e) { if (!e.status) { var q = queue(); q.push({ job: id, body: b }); setQueue(q); K.toast('No signal: saved on this phone.'); } else K.fail(e); });
    };
    var dss = $('[data-dss]', body); if (dss) dss.onclick = function () {
      var b = collect(); b.dss_sign = 1;
      K.confirm('Sign off this job card for the company? Your authorised signatory\'s name and signature (Settings, Documents) go on it. Once the client has also signed, the card can no longer be changed.', 'Sign off').then(function (ok) { if (ok) send(b, 'Signed off for the company.'); });
    };
    var jp = $('[data-jcpdf]', body); if (jp) jp.onclick = function () { K.open('jobs/' + id + '/sheet.pdf'); };
    var arr = $('[data-arr]', body); if (arr) arr.onclick = function () { var b = collect(); b.arrived = 1; send(b, 'Arrival recorded'); };
    var sv = $('[data-save]', body); if (sv) sv.onclick = function () { send(collect()); };
    var sg = $('[data-sign]', body); if (sg) sg.onclick = function () {
      var b = collect();
      if (!b.client_name) { K.toast('Write the client\'s name.', true); return; }
      if (!sig || !sig.used()) { K.toast('Ask the client to sign in the box.', true); return; }
      b.client_sig = sig.data(); b.signed = 1;
      send(b, 'Signed. The job card is on the job file.');
    };
    $('[data-paper]', body).onclick = function () { K.open('jobs/' + id + '/sheet.pdf'); };
    var pp = $('[data-ppic]', body); if (pp) pp.onclick = function () { K.takePhoto().then(function (u) { if (u) K.api('jobs/' + id + '/sheet', { body: { paper: u } }).then(function () { K.toast('Signed paper job card added.'); reload('sheet'); }).catch(K.fail); }); };
  };


  /* The job from start to finish, with where it is now and the one thing to do next. */
  K.jobSteps = function (f) {
    var j = f.job, docs = f.docs || [], q = docs.filter(function (d) { return d.type === 'quote'; }), inv = docs.filter(function (d) { return d.type === 'invoice' && d.state !== 'void'; });
    var paid = inv.reduce(function (a, d) { return a + (+d.paid || 0); }, 0), total = inv.reduce(function (a, d) { return a + (+d.total || 0); }, 0);
    var pos = f.purchases || [], openPo = pos.filter(function (p) { return /order|partial|draft|sent/i.test(p.status || ''); });
    var steps = [
      { t: 'Quotation accepted', ok: q.some(function (d) { return d.status === 'accepted'; }) || inv.length > 0, go: q[0] ? 'doc:' + q[0].id : '', btn: 'Open the quotation' },
      { t: 'Deposit received', ok: paid > 0, go: inv[0] ? 'doc:' + inv[0].id : '', btn: 'Record the deposit' },
      { t: 'Site survey', ok: +f.surveyed > 0, go: 'survey', btn: 'Do the survey' },
      { t: 'Materials ready', ok: (pos.length > 0 && !openPo.length) || (f.held || []).length > 0, go: 'materials', btn: openPo.length ? 'Receive the order' : 'Order or set aside materials' },
      { t: 'Installation booked', ok: !!j.date || !!j.completed, go: 'book', btn: 'Book the installation' },
      { t: 'Installed and signed off', ok: !!j.completed, go: j.sheet && j.sheet.signed_at ? 'done' : 'sheet', btn: j.sheet && j.sheet.signed_at ? 'Complete the job' : 'Fill in the job card' },
      { t: 'Paid in full', ok: total > 0 && paid >= total - 1, go: inv[0] ? 'doc:' + inv[0].id : '', btn: 'Record the balance' }
    ];
    var next = steps.filter(function (x) { return !x.ok; })[0];
    return '<div class="box jsteps"><h3>Where this job is</h3><ol>' + steps.map(function (x, i) { return '<li class="' + (x.ok ? 'ok' : x === next ? 'now' : '') + '"><span>' + (x.ok ? '✓' : i + 1) + '</span>' + esc(x.t) + '</li>'; }).join('') + '</ol>' +
      (next ? '<div class="jnext"><span>Next: <b>' + esc(next.t) + '</b></span>' + (next.go ? '<button class="btn sun sm" data-stepgo="' + esc(next.go) + '">' + esc(next.btn) + '</button>' : '') + '</div>' : '<div class="jnext"><span><b>Done.</b> Everything on this job is complete and paid.</span></div>') + '</div>';
  };
  /* ------------------------------------------------------------ site survey: what the technician finds before the quotation */
  // Built so a new technician can do it alone: seven short steps, tap answers instead of typing,
  // common appliances in one tap with typical watts, and the system size and matching package worked out at the end.
  var APPLIANCES = [['LED bulb', 10, 6, 6], ['TV (32-43")', 80, 1, 6], ['TV (50"+)', 150, 1, 6], ['Wi-Fi router', 15, 1, 24], ['Decoder', 20, 1, 6], ['Phone charging', 10, 4, 3], ['Laptop', 65, 1, 6], ['Desktop computer', 200, 1, 8], ['Fridge', 150, 1, 10], ['Deep freezer', 200, 1, 12], ['Water dispenser', 500, 1, 4], ['Stand fan', 60, 2, 6], ['Microwave', 1200, 1, 0.3], ['Blender', 400, 1, 0.2], ['Toaster', 900, 1, 0.2], ['Washing machine', 500, 1, 1], ['Water pump (0.5 HP)', 400, 1, 2], ['Water pump (1 HP)', 750, 1, 2], ['CCTV (4 cameras + DVR)', 60, 1, 24], ['Air conditioner 1 ton', 1200, 1, 6], ['Iron box', 1000, 1, 0.5], ['Electric kettle', 2000, 1, 0.3], ['Instant shower', 3000, 1, 0.5], ['Electric cooker', 2000, 1, 1]];
  var HEAVY = /kettle|instant shower|cooker|iron/i; // advise against running these on the inverter
  var surveyTab = function (body, f, reload) {
    var j = f.job;
    Promise.all([K.api('surveys?job_id=' + j.id), K.products ? K.products().catch(function () { return []; }) : Promise.resolve([])]).then(function (res) {
      var list = res[0], prods = res[1] || [];
      var sv = list[0] || { data: {} }, x = sv.data || {}, photos = (x.photos || []).slice(), shots = Object.assign({}, x.shots || {});
      var apps = (x.appliances && x.appliances.length ? x.appliances : []);
      var ro = !f.can_work;
      var chips = function (name, val, opts) { return '<div class="chips svch" data-ch="' + name + '">' + opts.map(function (o) { return '<button type="button" class="chip' + (String(val || '') === o ? ' on' : '') + '" data-cv="' + esc(o) + '">' + esc(o) + '</button>'; }).join('') + '</div><input type="hidden" name="' + name + '" value="' + esc(val || '') + '">'; };
      var q = function (label, hint, inner) { return '<div class="svq"><label>' + label + '</label>' + (hint ? '<p class="tiny">' + hint + '</p>' : '') + inner + '</div>'; };
      var row = function (a) { return '<div class="svapp" data-app><input data-an placeholder="Appliance" value="' + esc(a.name) + '" aria-label="Appliance"><label>Watts<input type="number" min="0" data-aw value="' + esc(a.watts) + '"></label><label>How many<input type="number" min="1" data-aq value="' + esc(a.qty) + '"></label><label>Hours a day<input type="number" min="0" max="24" step="0.1" data-ah value="' + esc(a.hours) + '"></label><button type="button" class="btn sm ghost" data-ax aria-label="Remove">✕</button></div>'; };
      var SHOTS = [['roof', 'Roof where panels go'], ['db', 'Distribution board (DB)'], ['meter', 'KPLC meter'], ['spot', 'Where the inverter will go'], ['route', 'Cable route']];
      var step = function (n, title, inner) { return '<section class="box svstep" data-step="' + n + '"><h3><span class="svn">' + n + '</span>' + title + '</h3>' + inner + '</section>'; };
      body.innerHTML = '<p class="sub">Do this on site, step by step. Tap the answers; type only where asked. Everything saves to this job, and the last step gives the system size and the package to quote.</p><div class="svprog" data-prog></div>' +
        step(1, 'What does the customer want?', q('Main reason', '', chips('goal', x.goal, ['Backup during outages', 'Cut the KPLC bill', 'Off-grid (no KPLC)', 'Water pumping', 'Lighting / security', 'CCTV'])) + q('Power now', '', chips('supply', x.supply, ['KPLC, reliable', 'KPLC, frequent outages', 'Generator', 'No power'])) + '<div class="grid2">' + K.field('Monthly power bill (KES)', 'bill', x.bill || '', 'number', { min: 0 }) + K.field('Outages, how often', 'outages', x.outages || '', 'text', { ph: 'e.g. 2 to 3 times a week, 4 hours' }) + '</div>') +
        step(2, 'What will run on solar?', '<p class="tiny">Tap what the customer has. Change the numbers if needed: hours are how long it runs in a day.</p><div class="chips svadd">' + APPLIANCES.map(function (a, i) { return '<button type="button" class="chip" data-ap="' + i + '">+ ' + esc(a[0]) + '</button>'; }).join('') + '</div><div data-apps>' + apps.map(row).join('') + '</div>' + (ro ? '' : '<button class="btn sm" type="button" data-aa>' + ic(I.plus) + 'Other appliance</button>') + '<div class="notice" data-heavy hidden></div>') +
        step(3, 'Roof and panels', q('Roof type', '', chips('roof', x.roof, ['Iron sheets', 'Tiles', 'Concrete slab', 'Ground mount', 'Other'])) + q('Which way does the best roof face?', 'Use the phone compass. North-facing is best in Kenya.', chips('orientation', x.orientation, ['North', 'East', 'West', 'South', 'Flat'])) + q('Shade on the roof', 'Trees, tanks or buildings that shade the panels at any time of day.', chips('shading', x.shading, ['No shade', 'Morning only', 'Afternoon only', 'Heavy shade'])) + '<div class="grid2">' + K.field('Roof space for panels (m²)', 'roof_space', x.roof_space || '', 'number', { min: 0, hint: 'Each panel needs about 2.6 m².' }) + '<div>' + q('Building height', '', chips('floors', x.floors, ['Bungalow', '1 floor up', '2+ floors up'])) + '</div></div>') +
        step(4, 'Wiring', '<div class="grid2">' + K.field('Panels to inverter (m)', 'distance', x.distance || '', 'number', { min: 0, hint: 'Pace it out. This sets the solar cable to quote.' }) + K.field('Inverter to DB board (m)', 'db_distance', x.db_distance || '', 'number', { min: 0 }) + '</div>' + q('Where the inverter and battery will go', 'Indoors, dry, out of direct sun, with air around it.', chips('inverter_spot', x.inverter_spot, ['Store room', 'Corridor', 'Garage', 'Kitchen wall', 'Outside shelter'])) + q('DB board', '', chips('db', x.db, ['Good, has space', 'Old or full', 'No DB board'])) + q('Earthing', '', chips('earthing', x.earthing, ['Earth rod present', 'No earth rod', 'Not sure']))) +
        step(5, 'Access and safety', q('Ladder needed', '', chips('ladder', x.ladder, ['Our ladder is enough', 'Need a longer ladder', 'Scaffolding needed'])) + K.field('Anything the team should know', 'access', x.access || '', 'text', { ph: 'e.g. gate code, dogs, parking, best time to work' })) +
        step(6, 'Photos', '<p class="tiny">One photo each, if you can.</p><div class="svshots">' + SHOTS.map(function (sh) { var u = shots[sh[0]]; return '<button type="button" class="svshot' + (u ? ' has' : '') + '" data-shot="' + sh[0] + '">' + (u ? '<img src="' + esc(u) + '" alt="">' : '<span>+</span>') + '<small>' + esc(sh[1]) + '</small></button>'; }).join('') + '</div>' + (photos.length ? '<div class="phgrid">' + photos.map(function (u) { return '<figure><img src="' + esc(u) + '" alt=""></figure>'; }).join('') + '</div>' : '') + K.field('Notes', 'notes', x.notes || '', 'textarea', { ph: 'Anything else seen on site' })) +
        step(7, 'Result', '<div class="kpis" data-load></div><div data-reco></div>') +
        '<div class="acts svacts svnav"><button class="btn" data-sb>Back</button><span class="svlab" data-sl></span><button class="btn sun" data-sn>Next</button>' + (ro ? '' : '<button class="btn pri" data-ss>Save survey</button><button class="btn sun" data-sk>Save and set size on the job</button>') + '</div>';
      var calc = function () {
        var w = 0, e = 0, heavy = [];
        $$('[data-app]', body).forEach(function (r) { var ww = +$('[data-aw]', r).value || 0, qn = +$('[data-aq]', r).value || 1, h = +$('[data-ah]', r).value || 0, nm = $('[data-an]', r).value; w += ww * qn; e += ww * qn * h; if (HEAVY.test(nm)) heavy.push(nm); });
        var kva = w > 0 ? Math.max(1, Math.ceil(w * 1.25 / 800)) : 0, kwh = e / 1000;
        var batt = kwh > 0 ? Math.ceil(kwh * 0.7 / 0.9 / 2.5) * 2.5 : 0, panels = kwh > 0 ? Math.max(1, Math.ceil(kwh * 1000 / (580 * 4.5 * 0.8))) : 0;
        $('[data-load]', body).innerHTML = '<div class="kpi"><small>Running together</small><b>' + K.num(w) + ' W</b></div><div class="kpi"><small>Energy a day</small><b>' + K.num(Math.round(kwh * 10) / 10) + ' kWh</b></div><div class="kpi"><small>Inverter</small><b>' + (kva ? kva + ' kVA' : '-') + '</b></div><div class="kpi"><small>Battery</small><b>' + (batt ? batt + ' kWh' : '-') + '</b></div><div class="kpi"><small>Panels (about 580 W)</small><b>' + (panels || '-') + '</b></div>';
        var hv = $('[data-heavy]', body); hv.hidden = !heavy.length; hv.innerHTML = heavy.length ? '<b>Heavy loads:</b> ' + esc(heavy.join(', ')) + '. Advise gas, or a solar water heater for the shower, instead of running these on the inverter; they make the system much bigger. Remove them from the list if the customer agrees.' : '';
        var packs = prods.filter(function (p) { return p.kind === 'package'; }), fit = packs.filter(function (p) { return (+p.watts || 0) >= kva * 1000 && (!batt || (+p.kwh || 0) >= batt); }).sort(function (a, b2) { return (a.offer ? a.offer.price : a.price) - (b2.offer ? b2.offer.price : b2.price); })[0];
        var rc = $('[data-reco]', body);
        rc.innerHTML = !kva ? '<p class="tiny">Add the appliances in step 2 to see the size.</p>' : fit ? '<div class="notice ok">Package that fits: <b>' + esc(fit.name) + '</b> at ' + money(fit.offer ? fit.offer.price : fit.price) + '. ' + (K.can('crm') ? '<button class="btn sm sun" type="button" data-qfit="' + fit.id + '">Quote this package</button>' : 'The office will quote it.') + '</div>' : '<div class="notice">No package matches ' + kva + ' kVA with ' + batt + ' kWh of battery. The office will build a custom quotation from this survey.</div>';
        var qf = $('[data-qfit]', body); if (qf) qf.onclick = function () { K.quotePackage(fit, [], f.customer); };
        var done = ['goal', 'roof', 'orientation', 'inverter_spot'].filter(function (k) { var i = $('[name=' + k + ']', body); return i && i.value; }).length + (w > 0 ? 1 : 0) + (Object.keys(shots).length ? 1 : 0);
        $('[data-prog]', body).innerHTML = '<div class="bar"><i style="width:' + Math.round(done / 6 * 100) + '%"></i></div><small>' + done + ' of 6 key answers</small>';
        return { kva: kva, batt: batt, panels: panels };
      };
      body.addEventListener('click', function (e) {
        if (ro) return;
        var c = e.target.closest('[data-ch] [data-cv]');
        if (c) { var g = c.closest('[data-ch]'), inp = $('input[name=' + g.dataset.ch + ']', g.parentNode); var on = !c.classList.contains('on'); $$('[data-cv]', g).forEach(function (b) { b.classList.remove('on'); }); if (on) c.classList.add('on'); inp.value = on ? c.dataset.cv : ''; calc(); return; }
        var ap = e.target.closest('[data-ap]');
        if (ap) { var a = APPLIANCES[+ap.dataset.ap]; var ex = $$('[data-app]', body).filter(function (r) { return $('[data-an]', r).value === a[0]; })[0]; if (ex) { var qi = $('[data-aq]', ex); qi.value = (+qi.value || 0) + 1; } else $('[data-apps]', body).insertAdjacentHTML('beforeend', row({ name: a[0], watts: a[1], qty: a[2], hours: a[3] })); calc(); return; }
        var ax = e.target.closest('[data-ax]'); if (ax) { ax.closest('[data-app]').remove(); calc(); return; }
        var sh = e.target.closest('[data-shot]');
        if (sh) { K.takePhoto().then(function (u) { if (u) { shots[sh.dataset.shot] = u; sh.classList.add('has'); sh.innerHTML = '<img src="' + esc(u) + '" alt=""><small>' + esc(SHOTS.filter(function (z) { return z[0] === sh.dataset.shot; })[0][1]) + '</small>'; calc(); } }); }
      });
      calc();
      body.addEventListener('input', function (e) { if (e.target.closest('[data-app]')) calc(); });
      var aa = $('[data-aa]', body); if (aa) aa.onclick = function () { $('[data-apps]', body).insertAdjacentHTML('beforeend', row({ name: '', watts: '', qty: 1, hours: '' })); var n = $$('[data-an]', body).pop(); if (n) n.focus(); };
      var save = function (setKva) {
        var b = K.read(body); b.job_id = j.id; b.photos = photos; b.shots = shots;
        b.appliances = $$('[data-app]', body).map(function (r) { return { name: $('[data-an]', r).value, watts: +$('[data-aw]', r).value || 0, qty: +$('[data-aq]', r).value || 1, hours: +$('[data-ah]', r).value || 0 }; }).filter(function (a) { return a.name; });
        var res2 = calc(); b.battery_kwh = res2.batt; b.panels = res2.panels;
        K.api('surveys' + (sv.id ? '/' + sv.id : ''), { body: b }).then(function (r) {
          if (setKva && r.data.suggest_kva) return K.api('jobs/' + j.id, { body: { kva: r.data.suggest_kva, size: r.data.suggest_kva + ' kVA' } }).then(function () { K.toast('Saved. The job is set to ' + r.data.suggest_kva + ' kVA.'); reload('survey'); });
          K.toast(r.message); reload('survey');
        }).catch(K.fail);
      };
      // One step per screen: Back and Next, saving quietly at every Next so nothing is lost if the phone drops signal.
      var TITLES = ['What does the customer want?', 'What will run on solar?', 'Roof and panels', 'Wiring', 'Access and safety', 'Photos', 'Result'];
      var dr = body.closest('.drawer'); if (dr) dr.classList.add('svmode');
      var quiet = function () {
        if (ro) return Promise.resolve();
        var b = K.read(body); b.job_id = j.id; b.photos = photos; b.shots = shots;
        b.appliances = $$('[data-app]', body).map(function (r) { return { name: $('[data-an]', r).value, watts: +$('[data-aw]', r).value || 0, qty: +$('[data-aq]', r).value || 1, hours: +$('[data-ah]', r).value || 0 }; }).filter(function (a) { return a.name; });
        var r2 = calc(); b.battery_kwh = r2.batt; b.panels = r2.panels;
        return K.api('surveys' + (sv.id ? '/' + sv.id : ''), { body: b }).then(function (r) { if (!sv.id && r.id) sv.id = r.id; }).catch(K.fail);
      };
      var cur = Math.min(7, Math.max(1, jfState.svStep || 1));
      var show = function (n) {
        cur = n; jfState.svStep = n;
        $$('[data-step]', body).forEach(function (st) { st.hidden = +st.dataset.step !== n; });
        $('[data-sl]', body).textContent = 'Step ' + n + ' of 7 · ' + TITLES[n - 1];
        $('[data-sb]', body).disabled = n === 1;
        $('[data-sn]', body).style.display = n === 7 ? 'none' : '';
        $$('[data-ss],[data-sk]', body).forEach(function (b) { b.style.display = n !== 7 ? 'none' : ''; });
        if (n === 7) calc();
        var top = body.closest('.db') || body; top.scrollTop = 0;
      };
      $('[data-sn]', body).onclick = function () { var bt = this; bt.disabled = true; quiet().then(function () { bt.disabled = false; show(Math.min(7, cur + 1)); }); };
      $('[data-sb]', body).onclick = function () { show(Math.max(1, cur - 1)); };
      show(cur);
      var ss = $('[data-ss]', body); if (ss) ss.onclick = function () { save(false); };
      var sk = $('[data-sk]', body); if (sk) sk.onclick = function () { save(true); };
      if (ro) $$('input,select,textarea,button.chip', body).forEach(function (i) { i.disabled = true; });
    }).catch(K.fail);
  };

  /* ------------------------------------------------------------ claims */
  K.claimForm = function (jobId, done) {
    var receipt = '';
    var m = K.modal('Claim a job expense', '<div class="grid2">' + K.field('Amount you paid', 'amount', '', 'number', { min: 0 }) + K.field('Date', 'date', K.today(), 'date') + '</div><div class="grid2">' + K.field('What for', 'category', 'Transport and fuel', 'select', { options: [['Transport and fuel', 'Transport and fuel'], ['Meals', 'Meals'], ['Small materials', 'Small materials'], ['Hire', 'Hire of tools or labour'], ['Other job costs', 'Other']] }) + K.field('M-Pesa or receipt code', 'reference', '', 'text', { ph: 'e.g. TKR4H2LQ9P' }) + '</div>' + K.field('Details', 'description', '', 'text', { ph: 'e.g. Fare Utawala to Kitengela and back' }) + '<div class="f"><span class="flabel">Receipt photo</span><button class="btn sm" type="button" data-rc>Add photo</button> <small class="tiny" data-rcl></small></div>',
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Send claim</button>');
    $('[data-rc]', m).onclick = function () { K.takePhoto().then(function (u) { if (u) { receipt = u; $('[data-rcl]', m).textContent = 'Photo added'; } }); };
    $('[data-go]', m).onclick = function () { var b = K.read(m); b.receipt = receipt; K.api('jobs/' + jobId + '/claim', { body: b }).then(function (r) { K.closeModal(); K.toast(r.message); if (done) done(); }).catch(K.fail); };
  };
  K.claimsBox = function (host) {
    K.api('claims').then(function (rows) {
      var waiting = rows.filter(function (r) { return r.status === 'Submitted'; }).length, owed = rows.filter(function (r) { return r.status === 'Approved'; });
      host.innerHTML = '<div class="box"><h3>Staff claims' + (waiting ? ' <em class="pill">' + waiting + ' to approve</em>' : '') + '</h3><p class="sub">Job costs staff paid themselves. Approving records the cost on the job and what is owed to the person' + (owed.length ? ' (' + money(owed.reduce(function (a, r) { return a + +r.amount; }, 0)) + ' owed now)' : '') + '; paying it back clears it.</p>' +
        K.table([{ k: 'date', label: 'Date', f: function (r) { return ds(r.date); } }, { k: 'who', label: 'Staff' }, { k: 'job', label: 'Job' }, { k: 'category', label: 'For', f: function (r) { return esc(r.category) + (r.description ? '<br><small>' + esc(r.description) + '</small>' : ''); } }, { k: 'reference', label: 'Code' }, { k: 'amount', label: 'Amount', n: 1, f: function (r) { return money(r.amount); } }, { k: 'status', label: 'Status', f: function (r) { return K.badge(r.status) + (r.receipt ? ' <a target="_blank" rel="noopener" href="' + esc(r.receipt) + '">receipt</a>' : ''); } }, { k: 'x', label: '', f: function (r) { return (K.can('expenses') && r.status === 'Submitted' && +r.claimant !== +K.me.id ? '<button class="btn sm" data-ca="approve" data-id="' + r.id + '">Approve</button><button class="btn sm ghost" data-ca="reject" data-id="' + r.id + '">Reject</button>' : '') + (K.can('expenses') && r.status === 'Approved' ? '<button class="btn sm" data-ca="reimburse" data-id="' + r.id + '">Paid back</button>' : '') + '<button class="btn sm ghost" data-cpdf="' + r.id + '" aria-label="Claim PDF">' + ic(I.dl) + '</button>'; } }], rows, { empty: 'No claims yet', stack: false }) + '</div>';
      $$('[data-cpdf]', host).forEach(function (b) { b.onclick = function () { K.open('claims/' + b.dataset.cpdf + '.pdf'); }; });
      $$('[data-ca]', host).forEach(function (b) {
        b.onclick = function () {
          var w = b.dataset.ca, go = function (extra) { K.api('claims/' + b.dataset.id + '/' + w, { body: extra || {} }).then(function (r) { K.closeModal(); K.toast(r.message); K.claimsBox(host); }).catch(K.fail); };
          if (w === 'reject') { var m = K.modal('Reject claim', K.field('Reason', 'reason', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn danger" data-go>Reject</button>'); $('[data-go]', m).onclick = function () { go(K.read(m)); }; return; }
          if (w === 'reimburse') { var m2 = K.modal('Pay back the claim', K.field('Paid from', 'method', 'mpesa', 'select', { options: K.withBanks([['mpesa', 'M-Pesa'], ['cash', 'Cash'], ['bank', 'Bank transfer']]) }), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Record payment</button>'); $('[data-go]', m2).onclick = function () { go(K.read(m2)); }; return; }
          go();
        };
      });
    }).catch(function () { host.innerHTML = ''; });
  };

  /* ------------------------------------------------------------ damage and loss */
  K.reportDamage = function (ctx) {
    ctx = ctx || {};
    var photo = '';
    K.products().then(function (ps) {
      var goods = ps.filter(function (p) { return p.kind === 'product'; });
      var m = K.modal('Report broken, lost or missing', K.field('What happened', 'kind', 'site', 'select', { options: [['site', 'Broken on site'], ['short', 'Missing from a delivery'], ['arrival', 'Arrived broken (not through Receive)']] }) +
        '<div class="grid2">' + K.field('Item', 'product_id', '', 'select', { options: [['', 'Choose the item']].concat((ctx.items && ctx.items.length ? ctx.items.map(function (r) { return [r.product_id, r.name]; }) : goods.map(function (p) { return [p.id, p.name]; }))) }) + K.field('Quantity', 'qty', 1, 'number', { min: 0, step: 'any' }) + '</div>' +
        K.field('Details', 'note', '', 'textarea', { ph: 'How it happened, and anything the manager should know' }) + '<div class="f"><span class="flabel">Photo</span><button class="btn sm" type="button" data-ph>Add photo</button> <small class="tiny" data-phl></small></div>',
        '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Send report</button>');
      $('[data-ph]', m).onclick = function () { K.takePhoto().then(function (u) { if (u) { photo = u; $('[data-phl]', m).textContent = 'Photo added'; } }); };
      $('[data-go]', m).onclick = function () { var b = K.read(m); b.job_id = ctx.job_id || 0; b.photo = photo; K.api('incidents', { body: b }).then(function (r) { K.closeModal(); K.toast(r.message); if (ctx.job_id) K.jobFile(ctx.job_id); else K.route(); }).catch(K.fail); };
    });
  };
  var incidentsBox = function (host) {
    K.api('incidents').then(function (rows) {
      var decide = K.can('reports') || K.can('settings') || K.can('purchases');
      host.innerHTML = '<div class="box"><h3>Damage and loss</h3><p class="sub">Every broken, lost or missing item, who reported it and what was decided. Open reports wait for the manager.</p>' +
        K.table([{ k: 'date', label: 'Date', f: function (r) { return ds(r.date); } }, { k: 'label', label: 'What' }, { k: 'x', label: 'Item', f: function (r) { return esc(r.product || r.equipment || '') + (+r.qty ? ' × ' + num(r.qty) : ''); } }, { k: 'job', label: 'Job / supplier', f: function (r) { return esc(r.job || r.supplier || ''); } }, { k: 'person', label: 'Person', f: function (r) { return esc(r.person || r.by); } }, r0(rows, 'cost') ? { k: 'cost', label: 'Cost', n: 1, f: function (r) { return money(r.cost); } } : null, { k: 'status', label: 'Outcome', f: function (r) { return K.badge(r.status) + (r.photo ? ' <a target="_blank" rel="noopener" href="' + esc(r.photo) + '">photo</a>' : ''); } }, { k: 'y', label: '', f: function (r) { return (decide && ['Open', 'Claim from supplier'].indexOf(r.status) > -1 ? '<button class="btn sm" data-dec="' + r.id + '">Decide</button>' : '') + (r.supplier_id && +r.supplier_id ? '<button class="btn sm ghost" data-dn="' + r.id + '">Debit note</button>' : ''); } }], rows, { empty: 'Nothing reported', stack: false }) + '<button class="btn" data-rep>' + ic(I.plus) + 'Report damage or loss</button></div>';
      $('[data-rep]', host).onclick = function () { K.reportDamage({}); };
      $$('[data-dn]', host).forEach(function (b) { b.onclick = function () { K.open('incidents/' + b.dataset.dn + '/debit-note.pdf'); }; });
      $$('[data-dec]', host).forEach(function (b) {
        b.onclick = function () {
          var r = rows.filter(function (x) { return x.id == b.dataset.dec; })[0];
          var opts = [];
          if (+r.job_id) opts.push(['Charged to job', 'Charge the cost to the job']);
          if (+r.supplier_id) opts.push(['Claim from supplier', 'Claim from the supplier (debit note)'], ['Recovered', 'Supplier replaced or credited it']);
          opts.push(['Written off', 'Write off as a company loss'], ['Closed', 'Close, no cost']);
          var m = K.modal('Decide: ' + esc(r.label), '<p>' + esc(r.note) + '</p>' + K.field('Decision', 'status', opts[0][0], 'select', { options: opts }) + (r0([r], 'cost') ? K.field('Cost', 'cost', r.cost, 'number', { min: 0, hint: 'Repair or replacement cost' }) : '') + (+r.equip_id && (K.can('reports') || K.can('settings')) ? K.field('This item is on the books as equipment', 'on_books', 0, 'toggle', { hint: 'Tick only if it was recorded as an asset (Equipment and vehicles); small tools bought as expenses are not.' }) : '') + K.field('Note', 'note', '', 'text'),
            '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save decision</button>');
          $('[data-go]', m).onclick = function () { K.api('incidents/' + r.id, { body: K.read(m) }).then(function (x) { K.closeModal(); K.toast(x.message); incidentsBox(host); }).catch(K.fail); };
        };
      });
    }).catch(K.fail);
  };
  var r0 = function (rows, k) { return rows.length && rows[0][k] !== undefined; };

  /* ============================================================ TOOLS AND EQUIPMENT */
  var eqState = { tab: 'out' };
  K.V.equipment = function (v, arg) {
    if (arg) eqState.tab = arg;
    Promise.all([K.api('equipment'), K.api('jobs').catch(function () { return []; }), teamList()]).then(function (res) {
      var rows = res[0], jobs = res[1].filter(function (j) { return !j.completed; }), manage = K.can('equipment') || K.can('settings');
      var out = rows.filter(function (r) { return r.holder; }), late = out.filter(function (r) { return +r.overdue; });
      v.innerHTML = K.head('Tools and equipment', 'Every drill, ladder, meter and set of PPE: who has it, for which job, and when it is due back.', manage ? '<button class="btn" data-pdfo>' + ic(I.dl) + 'Print list</button><button class="btn sun" data-ne>' + ic(I.plus) + 'Add item</button>' : '') +
        '<div class="kpis"><div class="kpi"><small>Items</small><b>' + rows.length + '</b></div><div class="kpi"><small>Out now</small><b>' + out.length + '</b></div><div class="kpi"><small>Overdue</small><b class="' + (late.length ? 'down' : '') + '">' + late.length + '</b></div><div class="kpi"><small>Needs repair or lost</small><b>' + rows.filter(function (r) { return ['Needs repair', 'Damaged', 'Lost'].indexOf(r.cond) > -1; }).length + '</b></div></div>' +
        K.tabs('eq', [['out', 'Out and overdue', late.length || ''], ['all', 'Register', rows.length || ''], ['damage', 'Damage and loss']], eqState.tab) + '<div data-eb></div>';
      $$('[data-tabs="eq"] button', v).forEach(function (b) { b.onclick = function () { eqState.tab = b.dataset.t; K.V.equipment(v); }; });
      var ne = $('[data-ne]', v); if (ne) ne.onclick = function () { editEq(null); };
      var po = $('[data-pdfo]', v); if (po) po.onclick = function () { K.open('equipment/record.pdf?which=' + (eqState.tab === 'out' ? 'out' : 'all')); };
      var b = $('[data-eb]', v);
      if (eqState.tab === 'damage') { incidentsBox(b); return; }
      var list = eqState.tab === 'out' ? out.sort(function (a, z) { return (+z.overdue) - (+a.overdue) || String(a.due).localeCompare(String(z.due)); }) : rows;
      b.innerHTML = '<div class="box">' + K.table([{ k: 'tag', label: 'Tag', f: function (r) { return '<b class="mono">' + esc(r.tag) + '</b>'; } }, { k: 'name', label: 'Item', f: function (r) { return esc(r.name) + (r.kind ? '<br><small>' + esc(r.kind) + '</small>' : ''); } }, { k: 'holder', label: 'With', f: function (r) { return r.holder ? esc(r.holder) : '<span class="tiny">In store</span>'; } }, { k: 'job', label: 'Job', f: function (r) { return esc(r.job || ''); } }, { k: 'due', label: 'Due back', f: function (r) { return r.due ? (+r.overdue ? '<b class="down">' + ds(r.due) + ', overdue</b>' : ds(r.due)) : ''; } }, { k: 'cond', label: 'Condition', f: function (r) { return K.badge(r.cond === 'OK' ? 'paid' : 'overdue', r.cond); } }, manage ? { k: 'x', label: '', f: function (r) { return r.holder ? '<button class="btn sm" data-in="' + r.id + '">Sign in</button>' : (['OK', 'Needs repair'].indexOf(r.cond) > -1 ? '<button class="btn sm" data-out="' + r.id + '">Sign out</button>' : ''); } } : null], list, { click: manage, empty: eqState.tab === 'out' ? 'Everything is in the store' : 'No items yet', emptySub: eqState.tab === 'out' ? '' : 'Add tools, meters, ladders and PPE so every sign-out is recorded.', stack: false }) + '</div>';
      var find = function (idv) { return rows.filter(function (r) { return r.id == idv; })[0]; };
      $$('[data-out]', b).forEach(function (x) { x.onclick = function (e) { e.stopPropagation(); signOut(find(x.dataset.out), jobs); }; });
      $$('[data-in]', b).forEach(function (x) { x.onclick = function (e) { e.stopPropagation(); signIn(find(x.dataset.in)); }; });
      $$('[data-row]', b).forEach(function (tr) { tr.addEventListener('click', function (e) { if (e.target.closest('button')) return; editEq(find(tr.dataset.row)); }); });
    }).catch(K.fail);
  };
  var editEq = function (e) {
    e = e || { cond: 'OK' };
    var m = K.modal(e.id ? esc(e.name) : 'Add a tool or equipment item', '<div class="grid2">' + K.field('Name', 'name', e.name || '', 'text', { ph: 'e.g. Makita cordless drill' }) + K.field('Tag number', 'tag', e.tag || '', 'text', { ph: 'Left blank: EQ-001, EQ-002…', hint: 'Write it on the item with a marker or a label.' }) + '</div><div class="grid3">' + K.field('Type', 'kind', e.kind || '', 'select', { options: [['', 'Choose'], ['Power tool', 'Power tool'], ['Hand tool', 'Hand tool'], ['Meter or tester', 'Meter or tester'], ['Ladder or access', 'Ladder or access'], ['PPE', 'PPE'], ['Vehicle kit', 'Vehicle kit'], ['Other', 'Other']] }) + K.field('Condition', 'cond', e.cond, 'select', { options: [['OK', 'OK'], ['Needs repair', 'Needs repair'], ['Damaged', 'Damaged'], ['Lost', 'Lost'], ['Retired', 'Retired']] }) + K.field('Replacement value', 'value', e.value || '', 'number', { min: 0 }) + '</div>' + K.field('Notes', 'notes', e.notes || '', 'textarea') + (e.id ? '<div data-elog><p class="tiny">Loading history…</p></div>' : ''),
      '<button class="btn" data-mx>Close</button><button class="btn pri" data-go>Save</button>', true);
    if (e.id) K.api('equipment/' + e.id + '/log').then(function (log) { $('[data-elog]', m).innerHTML = '<div class="flabel">History</div>' + K.table([{ k: 'created', label: 'When', f: function (l) { return ds(l.created) + ' ' + K.t(l.created); } }, { k: 'action', label: 'What', f: function (l) { return { out: 'Signed out', 'in': 'Signed in', added: 'Added' }[l.action] || esc(l.action); } }, { k: 'holder', label: 'Person' }, { k: 'job', label: 'Job' }, { k: 'cond', label: 'Condition' }, { k: 'note', label: 'Note' }, { k: 'by', label: 'Recorded by' }], log, { stack: false }); });
    $('[data-go]', m).onclick = function () { K.api('equipment' + (e.id ? '/' + e.id : ''), { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
  };
  var signOut = function (e, jobs) {
    var m = K.modal('Sign out ' + esc(e.name), K.field('Who is taking it', 'holder', '', 'text', { list: 'eqteam' }) + '<datalist id="eqteam">' + (team || []).map(function (n) { return '<option value="' + esc(n) + '">'; }).join('') + '</datalist>' + '<div class="grid2">' + K.field('For job', 'job_id', '', 'select', { options: [['', 'Not for a job']].concat(jobs.map(function (j) { return [j.id, j.title]; })) }) + K.field('Due back', 'due', K.add(K.today(), 1), 'date') + '</div>',
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Sign out</button>');
    $('[data-go]', m).onclick = function () { K.api('equipment/' + e.id + '/out', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
  };
  var signIn = function (e) {
    var photo = '';
    var m = K.modal('Sign in ' + esc(e.name), '<p>Out with <b>' + esc(e.holder) + '</b>' + (e.job ? ' for ' + esc(e.job) : '') + '.</p>' + K.field('Condition on return', 'cond', 'OK', 'select', { options: [['OK', 'OK'], ['Needs repair', 'Needs repair'], ['Damaged', 'Damaged'], ['Lost', 'Not returned: lost']] }) + K.field('Note', 'note', '', 'text') + '<div class="f" data-dp hidden><span class="flabel">Photo of the damage</span><button class="btn sm" type="button" data-ph>Add photo</button> <small class="tiny" data-phl></small></div>',
      '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Sign in</button>');
    $('[name=cond]', m).onchange = function (x) { $('[data-dp]', m).hidden = ['Damaged', 'Lost'].indexOf(x.target.value) < 0; };
    $('[data-ph]', m).onclick = function () { K.takePhoto().then(function (u) { if (u) { photo = u; $('[data-phl]', m).textContent = 'Photo added'; } }); };
    $('[data-go]', m).onclick = function () { var b = K.read(m); b.photo = photo; K.api('equipment/' + e.id + '/in', { body: b }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
  };

  /* ============================================================ SUPPORT */
  var tkState = { f: 'open' };
  K.V.tickets = function (v) {
    K.api('tickets').then(function (rows) {
      var open = rows.filter(function (t) { return ['Fixed', 'Closed'].indexOf(t.status) < 0; });
      var fixed = rows.filter(function (t) { return t.closed; }), avg = fixed.length ? Math.round(fixed.reduce(function (a, t) { return a + t.age; }, 0) / fixed.length) : 0;
      var list = tkState.f === 'open' ? open : rows;
      v.innerHTML = K.head('Support', 'Every call, WhatsApp or report from an installation page, until it is fixed.', K.can('tickets') ? '<button class="btn sun" data-nt>' + ic(I.plus) + 'New ticket</button>' : '') +
        '<div class="kpis"><div class="kpi"><small>Open</small><b>' + open.length + '</b></div><div class="kpi"><small>Urgent or high</small><b class="' + (open.some(function (t) { return t.priority === 'Urgent'; }) ? 'down' : '') + '">' + open.filter(function (t) { return t.priority === 'Urgent' || t.priority === 'High'; }).length + '</b></div><div class="kpi"><small>Visits booked</small><b>' + open.filter(function (t) { return t.status === 'Visit booked'; }).length + '</b></div><div class="kpi"><small>Average time to fix</small><b>' + (fixed.length ? (avg < 48 ? avg + ' h' : Math.round(avg / 24) + ' days') : '-') + '</b></div></div>' +
        K.tabs('tk', [['open', 'Open', open.length || ''], ['all', 'All', rows.length || '']].concat(rows.some(function (t) { return t.partner; }) ? [['partners', 'Partner companies']] : []), tkState.f) +
        '<div class="box">' + K.table([{ k: 'number', label: 'Ticket', f: function (t) { return '<b class="mono">' + esc(t.number) + '</b><br><small>' + ds(t.created) + '</small>'; } }, { k: 'name', label: 'Customer', f: function (t) { return esc(t.customer || t.name) + (t.job ? '<br><small>' + esc(t.job) + '</small>' : '') + (t.partner ? '<br><small>Installed by ' + esc(t.partner) + '</small>' : ''); } }, { k: 'problem', label: 'Problem' }, { k: 'priority', label: 'Priority', f: function (t) { return K.badge({ Urgent: 'overdue', High: 'partial', Normal: 'sent', Low: 'draft' }[t.priority] || 'sent', t.priority); } }, { k: 'assigned', label: 'With' }, { k: 'status', label: 'Status', f: function (t) { return K.badge(t.status === 'Fixed' || t.status === 'Closed' ? 'paid' : 'pending', t.status) + (t.visit && t.status === 'Visit booked' ? '<br><small>' + ds(t.visit) + ' ' + K.t(t.visit) + '</small>' : ''); } }], list, { click: K.can('tickets'), empty: tkState.f === 'open' ? 'No open tickets' : 'No tickets yet', stack: false }) + '</div>';
      $$('[data-tabs="tk"] button', v).forEach(function (b) { b.onclick = function () { tkState.f = b.dataset.t; K.V.tickets(v); }; });
      if (tkState.f === 'partners') { var bx = $('.box', v); bx.innerHTML = ''; partnersBox(bx, rows); return; }
      var nt = $('[data-nt]', v); if (nt) nt.onclick = function () { K.editTicket(null, {}); };
      $$('[data-row]', v).forEach(function (tr) { tr.onclick = function () { K.editTicket(rows.filter(function (t) { return t.id == tr.dataset.row; })[0]); }; });
    }).catch(K.fail);
  };
  K.editTicket = function (t, pre) {
    pre = pre || {};
    Promise.all([K.api('customers').catch(function () { return []; }), K.api('jobs').catch(function () { return []; }), teamList()]).then(function (res) {
      var custs = res[0], jobs = res[1];
      if (!t) {
        var m = K.modal('New support ticket', '<div class="grid2">' + K.field('Customer', 'customer_id', pre.customer_id || '', 'select', { options: [['', 'Not a customer yet / unknown']].concat(custs.map(function (c) { return [c.id, c.name]; })) }) + K.field('Job', 'job_id', pre.job_id || '', 'select', { options: [['', 'No job']].concat(jobs.map(function (j) { return [j.id, j.title]; })) }) + '</div><div class="grid2">' + K.field('Caller name', 'name', pre.name || '', 'text', { hint: 'Filled from the customer if left blank.' }) + K.field('Phone', 'phone', pre.phone ? K.phone(pre.phone) : '', 'tel') + '</div>' + K.field('Problem', 'problem', '', 'textarea') + '<div class="grid3">' + K.field('Priority', 'priority', 'Normal', 'select', { options: [['Urgent', 'Urgent: no power'], ['High', 'High'], ['Normal', 'Normal'], ['Low', 'Low']] }) + K.field('How it came in', 'source', 'Phone', 'select', { options: [['Phone', 'Phone call'], ['WhatsApp', 'WhatsApp'], ['Email', 'Email'], ['Visit', 'Walk-in']] }) + K.field('Assign to', 'assigned', '', 'text', { list: 'tkteam' }) + '</div><datalist id="tkteam">' + (team || []).map(function (n) { return '<option value="' + esc(n) + '">'; }).join('') + '</datalist>',
          '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Open ticket</button>');
        $('[data-go]', m).onclick = function () { K.api('tickets', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.dirty = true; if (K.mod === 'tickets') K.route(); else if (pre.job_id) K.jobFile(pre.job_id); }).catch(K.fail); };
        return;
      }
      var m2 = K.modal(esc(t.number) + ' · ' + esc(t.customer || t.name), '<p><b>' + esc(t.problem) + '</b></p><p class="tiny">' + esc([t.phone ? K.phone(t.phone) : '', t.job, 'opened ' + d(t.created) + ' ' + K.t(t.created), 'via ' + t.source].filter(Boolean).join(' · ')) + '</p>' +
        '<div class="grid3">' + K.field('Status', 'status', t.status, 'select', { options: [['Open', 'Open'], ['Visit booked', 'Visit booked'], ['Waiting', 'Waiting for parts or client'], ['Fixed', 'Fixed'], ['Closed', 'Closed']] }) + K.field('Priority', 'priority', t.priority, 'select', { options: [['Urgent', 'Urgent'], ['High', 'High'], ['Normal', 'Normal'], ['Low', 'Low']] }) + K.field('With', 'assigned', t.assigned, 'text', { list: 'tkteam2' }) + '</div><datalist id="tkteam2">' + (team || []).map(function (n) { return '<option value="' + esc(n) + '">'; }).join('') + '</datalist>' +
        '<div class="grid2">' + K.field('Book a visit', 'visit', '', 'datetime-local') + K.field('Job', 'job_id', t.job_id || '', 'select', { options: [['0', 'No job']].concat(jobs.map(function (j) { return [j.id, j.title]; })) }) + '</div>' +
        '<details class="tech"' + (t.findings || t.work_done ? ' open' : '') + '><summary>Service visit report</summary><p class="sub">What the client receives after the visit. The status also updates the job card.</p>' + K.field('What we found', 'findings', t.findings || '', 'textarea', { ph: 'The cause of the problem' }) + K.field('Work done', 'work_done', t.work_done || '', 'textarea', { ph: 'What was repaired, replaced, reset or tested' }) + K.field('System status after the visit', 'outcome', t.outcome || '', 'select', { options: [['', 'Not set yet'], ['Tested working', 'Tested working'], ['Working', 'Working'], ['Partly working', 'Partly working'], ['Faulty', 'Faulty'], ['Under repair', 'Under repair'], ['Warranty expired', 'Warranty expired']] }) + '</details>' +
        K.field('Add to the log', 'note', '', 'textarea', { ph: 'What was done or said' }) +
        '<div class="flabel">Log</div><ol class="tline">' + (t.log || []).slice().reverse().map(function (l) { return '<li><time>' + ds(l.at) + ' ' + K.t(l.at) + '</time><span>' + esc(l.text) + (l.by ? ' <small>' + esc(l.by) + '</small>' : '') + '</span></li>'; }).join('') + '</ol>',
        (t.phone ? '<a class="btn" href="tel:' + esc(t.phone) + '">' + ic(I.phone) + 'Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(t.phone) + '">' + ic(I.wa) + 'WhatsApp</a>' : '') + (+t.job_id ? '<button class="btn" data-tjf>Job file</button>' : '') + '<button class="btn" data-trp>' + ic(I.dl) + 'Service report</button><button class="btn" data-mx>Close</button><button class="btn pri" data-go>Save</button>', true);
      $('[data-trp]', m2).onclick = function () { K.api('tickets/' + t.id, { body: K.read(m2) }).then(function () { K.open('tickets/' + t.id + '/report.pdf'); }).catch(K.fail); };
      var tj = $('[data-tjf]', m2); if (tj) tj.onclick = function () { K.closeModal(); K.jobFile(+t.job_id, 'support'); };
      $('[data-go]', m2).onclick = function () { K.api('tickets/' + t.id, { body: K.read(m2) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
    });
  };

  /* ------------------------------------------------------------ partner companies: their customers use our support line */
  var partnersBox = function (host, tickets) {
    K.api('partners').then(function (r) {
      var ps = r.partners, fee = r.fee;
      host.innerHTML = '<h3>Partner companies</h3><p class="sub">Solar companies whose customers use your support line. Each installation they register gets an installation page and QR label; calls about it become tickets here, and the company is emailed about each one.' + (fee > 0 ? ' Monthly fee: <b>' + money(fee) + '</b> a company.' : ' The monthly fee is not set yet (Settings, Jobs and warranty).') + '</p>' +
        '<div class="acts" style="margin-bottom:10px">' + (K.can('crm') || K.can('settings') ? '<button class="btn" data-np>' + ic(I.plus) + 'Add a partner company</button>' : '') + (K.can('sales') && fee > 0 ? '<button class="btn" data-pinv>Invoice this month</button>' : '') + '</div>' +
        K.table([{ k: 'name', label: 'Company', f: function (p) { return '<b>' + esc(p.name) + '</b><br><small>' + esc(K.phone(p.phone)) + (p.email ? ' · ' + esc(p.email) : '') + '</small>'; } }, { k: 'installs', label: 'Installations', n: 1 }, { k: 'month', label: 'Calls this month', n: 1 }, { k: 'open', label: 'Open', n: 1 }, { k: 'avg_fix_h', label: 'Average time to fix', n: 1, f: function (p) { return p.avg_fix_h == null ? '' : (p.avg_fix_h < 48 ? p.avg_fix_h + ' h' : Math.round(p.avg_fix_h / 24) + ' days'); } }, { k: 'x', label: '', f: function (p) { return '<button class="btn sm sun" data-reg="' + p.id + '">Register installation</button><button class="btn sm" data-list="' + p.id + '">Installations</button>'; } }], ps, { empty: 'No partner companies yet', emptySub: 'Add the first one when a company signs up for the support line.', stack: false });
      var np = $('[data-np]', host);
      if (np) np.onclick = function () { var m = K.modal('Add a partner company', '<div class="grid2">' + K.field('Company name', 'name', '', 'text') + K.field('Support contact phone', 'phone', '', 'tel') + '</div><div class="grid2">' + K.field('Email (told about every call)', 'email', '', 'email') + K.field('Town', 'county', '', 'text') + '</div>' + K.field('Notes', 'notes', '', 'textarea', { ph: 'Agreement, start date, contact person' }), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Add</button>'); $('[data-go]', m).onclick = function () { K.api('partners', { body: K.read(m) }).then(function (x) { K.closeModal(); K.toast(x.message); partnersBox(host, tickets); }).catch(K.fail); }; };
      var pi = $('[data-pinv]', host);
      if (pi) pi.onclick = function () { K.confirm('Raise this month\'s support line invoice for every partner company with installations? Companies already invoiced for this month are skipped.', 'Raise invoices').then(function (y) { if (y) K.api('partners/invoice', { body: {} }).then(function (x) { K.toast(x.message); }).catch(K.fail); }); };
      $$('[data-list]', host).forEach(function (b) { b.onclick = function () { var p = ps.filter(function (x) { return x.id == b.dataset.list; })[0]; K.api('partners/' + p.id + '/installs').then(function (list) { K.modal('Installations by ' + esc(p.name), K.table([{ k: 'name', label: 'Customer', f: function (i) { return esc(i.name) + '<br><small>' + esc(K.phone(i.phone)) + '</small>'; } }, { k: 'system', label: 'System' }, { k: 'installed', label: 'Installed', f: function (i) { return ds(i.installed); } }, { k: 'x', label: '', f: function (i) { return '<a class="btn sm" target="_blank" rel="noopener" href="' + esc(i.url) + '">' + ic(I.ext) + 'Page</a>'; } }], list, { empty: 'None registered yet', stack: false }), '<button class="btn" data-mx>Close</button>', true); }).catch(K.fail); }; });
      $$('[data-reg]', host).forEach(function (b) { b.onclick = function () { regInstall(ps.filter(function (x) { return x.id == b.dataset.reg; })[0], function () { partnersBox(host, tickets); }); }; });
    }).catch(K.fail);
  };
  var regInstall = function (p, done) {
    var row = function (k, a, b2) { return '<div class="grid2 rrow" data-' + k + '><input data-a placeholder="' + a + '"><input data-b placeholder="' + b2 + '"></div>'; };
    var m = K.modal('Register an installation by ' + esc(p.name), '<p class="sub">The customer gets an installation page and a QR label; calls about the system come to your support line and ' + esc(p.name) + ' is told.</p>' +
      '<div class="grid2">' + K.field('Customer name', 'name', '', 'text') + K.field('Customer phone', 'phone', '', 'tel') + '</div><div class="grid2">' + K.field('Customer email (optional)', 'email', '', 'email') + K.field('Town or area', 'county', '', 'text') + '</div>' +
      '<div class="grid3">' + K.field('System', 'system', '', 'text', { ph: 'e.g. 5 kVA hybrid system' }) + K.field('Size', 'size', '', 'text', { ph: 'e.g. 5 kVA' }) + K.field('Installed on', 'installed', K.today(), 'date') + '</div>' +
      K.field('Their workmanship warranty', 'workmanship', '', 'text', { ph: 'e.g. 1 year' }) +
      '<div class="flabel">Main items and their manufacturer warranty</div><div data-comps>' + row('c', 'Item, e.g. Hybrid inverter 5 kW', 'Warranty, e.g. 5 years') + row('c', 'Item, e.g. Lithium battery 5 kWh', 'Warranty, e.g. 6 years') + row('c', 'Item, e.g. Solar panels', 'Warranty, e.g. 25 years') + '</div>' +
      '<div class="flabel" style="margin-top:10px">Serial numbers</div><div data-sers>' + row('s', 'Item', 'Serial number') + row('s', 'Item', 'Serial number') + '</div>' +
      K.field('The customer agrees to service reminders', 'optin', 0, 'toggle'),
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Register</button>', true);
    $('[data-go]', m).onclick = function () {
      var b = K.read(m), pick = function (sel2) { return $$(sel2, m).map(function (r) { return { a: $('[data-a]', r).value.trim(), b: $('[data-b]', r).value.trim() }; }).filter(function (x) { return x.a || x.b; }); };
      b.components = pick('[data-c]').map(function (x) { return { item: x.a, warranty: x.b }; });
      b.serials = pick('[data-s]').map(function (x) { return { item: x.a, value: x.b }; });
      K.api('partners/' + p.id + '/installs', { body: b }).then(function (r) {
        K.closeModal();
        var mm = K.modal('Registered', '<p>' + esc(r.message) + '</p><div class="codebox">' + esc(r.url) + '</div>', (b.phone ? '<a class="btn sun" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(b.phone) + '?text=' + encodeURIComponent('Hello ' + String(b.name).split(' ')[0] + ', your solar system now has 24/7 support from Dynamic Smart Systems. Your warranty and support page: ' + r.url) + '">' + ic(I.wa) + 'Send to the customer</a>' : '') + '<button class="btn" data-mx>Close</button>');
        if (done) done();
      }).catch(K.fail);
    };
  };

  /* ============================================================ SUPPLIER PRICES (added to Purchases) */
  var basePurchases = K.V.purchases;
  if (basePurchases) K.V.purchases = function (v, arg) {
    basePurchases(v, arg);
    var wait = setInterval(function () {
      if (!v.isConnected) { clearInterval(wait); return; }
      if (!$('.head', v)) return;
      clearInterval(wait);
      var host = document.createElement('div'); v.appendChild(host);
      pricesBox(host);
    }, 120);
  };
  var pricesBox = function (host) {
    Promise.all([K.api('sprices'), K.api('suppliers/scores'), K.api('suppliers')]).then(function (res) {
      var rows = res[0], scores = res[1], sup = res[2];
      var by = {}; rows.forEach(function (r) { (by[r.name] = by[r.name] || []).push(r); });
      var items = Object.keys(by).sort();
      host.innerHTML = '<div class="box"><h3>Supplier prices</h3><p class="sub">The last price from each supplier for each item, from every order received and every quotation typed in. The cheapest is marked.</p>' +
        '<div class="acts" style="margin-bottom:10px"><button class="btn" data-rfq>' + ic(I.mail) + 'Ask suppliers for prices</button><button class="btn" data-addp>' + ic(I.plus) + 'Add a quoted price</button><button class="btn" data-rate>Rate a supplier</button><input type="search" data-pq placeholder="Find an item" style="max-width:240px"></div>' +
        (items.length ? '<div data-pl>' + items.map(function (n) { var list = by[n].sort(function (a, b) { return a.price - b.price; }), best = list[0], next = list[1]; return '<div class="pcmp" data-pn="' + esc(n.toLowerCase()) + '"><b>' + esc(n) + '</b>' + (next ? '<small class="up"> ' + esc(best.supplier) + ' is ' + money(next.price - best.price) + ' cheaper than ' + esc(next.supplier) + '</small>' : '') + '<div class="pcrow">' + list.map(function (r) { return '<span class="' + (+r.cheapest ? 'best' : '') + '"><em>' + esc(r.supplier) + (r.score ? ' · ' + r.score + '★' : '') + '</em><b>' + money(r.price) + '</b><small>' + ds(r.date) + (r.source === 'quoted' ? ', quoted' : '') + '</small></span>'; }).join('') + '</div></div>'; }).join('') + '</div>' : '<div class="empty"><b>No prices yet</b>They fill in as orders are received, or add a supplier\'s quoted price.</div>') + '</div>' +
        '<div class="box"><h3>Supplier scores</h3><p class="sub">Staff ratings after each job (quality, delivery, price; out of 5), orders delivered on time and items that arrived broken.</p>' + K.table([{ k: 'name', label: 'Supplier' }, { k: 'overall', label: 'Score', n: 1, f: function (s) { return s.overall ? '<b>' + s.overall + '</b> / 5' : '<span class="tiny">Not rated</span>'; } }, { k: 'quality', label: 'Quality', n: 1, f: function (s) { return s.quality || ''; } }, { k: 'delivery', label: 'Delivery', n: 1, f: function (s) { return s.delivery || ''; } }, { k: 'price', label: 'Price', n: 1, f: function (s) { return s.price || ''; } }, { k: 'on_time', label: 'On time', n: 1, f: function (s) { return s.on_time == null ? '' : s.on_time + '%'; } }, { k: 'broken', label: 'Broken or short', n: 1 }, { k: 'orders', label: 'Orders', n: 1 }], scores.filter(function (s) { return s.overall; }), { stack: false, empty: 'No scores yet', emptySub: 'Rate a supplier after a job, or set expected delivery dates on orders.' }) + '</div>';
      var q = $('[data-pq]', host); if (q) q.oninput = function () { var t = q.value.toLowerCase(); $$('[data-pn]', host).forEach(function (x) { x.hidden = t && x.dataset.pn.indexOf(t) < 0; }); };
      $('[data-addp]', host).onclick = function () { K.products().then(function (ps) { var m = K.modal('Add a quoted price', K.field('Supplier', 'supplier_id', sup.length ? sup[0].id : '', 'select', { options: sup.map(function (s) { return [s.id, s.name]; }) }) + K.field('Item', 'product_id', '', 'select', { options: [['', 'Choose']].concat(ps.filter(function (p) { return p.kind === 'product'; }).map(function (p) { return [p.id, p.name]; })) }) + '<div class="grid2">' + K.field('Unit price', 'price', '', 'number', { min: 0 }) + K.field('Date quoted', 'date', K.today(), 'date') + '</div>' + K.field('Their quotation number', 'ref', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save</button>'); $('[data-go]', m).onclick = function () { K.api('sprices', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); pricesBox(host); }).catch(K.fail); }; }); };
      $('[data-rate]', host).onclick = function () { K.api('jobs').catch(function () { return []; }).then(function (jobs) { var stars = function (n) { return K.field(n[1], n[0], 4, 'select', { options: [[5, '5, excellent'], [4, '4, good'], [3, '3, fair'], [2, '2, poor'], [1, '1, very poor']] }); }; var m = K.modal('Rate a supplier', K.field('Supplier', 'sid', sup.length ? sup[0].id : '', 'select', { options: sup.map(function (s) { return [s.id, s.name]; }) }) + K.field('After which job (optional)', 'job_id', '', 'select', { options: [['', 'General']].concat(jobs.map(function (j) { return [j.id, j.title]; })) }) + '<div class="grid3">' + stars(['quality', 'Quality of items']) + stars(['delivery', 'Delivery time']) + stars(['price', 'Price']) + '</div>' + K.field('Comment', 'comment', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save rating</button>'); $('[data-go]', m).onclick = function () { var b = K.read(m); K.api('suppliers/' + b.sid + '/rate', { body: b }).then(function (r) { K.closeModal(); K.toast(r.message); pricesBox(host); }).catch(K.fail); }; }); };
      $('[data-rfq]', host).onclick = function () {
        K.products().then(function (ps) {
          var goods = ps.filter(function (p) { return p.kind === 'product'; });
          var m = K.modal('Ask suppliers for prices', '<p class="sub">Pick the items and suppliers. Each supplier gets the same request, ready to send on WhatsApp or email.</p><div data-rl></div><button class="btn sm" type="button" data-ra>' + ic(I.plus) + 'Add item</button><div class="flabel" style="margin-top:12px">Suppliers</div>' + sup.map(function (s) { return '<label class="tog"><span>' + esc(s.name) + '</span><input type="checkbox" class="sw" data-rs="' + s.id + '"></label>'; }).join('') + '<div class="grid2">' + K.field('Prices needed by', 'by', K.add(K.today(), 2), 'date') + K.field('Note', 'note', '', 'text', { ph: 'e.g. Delivery to Utawala' }) + '</div>',
            '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Prepare requests</button>', true);
          var addRow = function () { $('[data-rl]', m).insertAdjacentHTML('beforeend', '<div class="grid2 rrow"><select data-rp><option value="">Choose item</option>' + sel(goods.map(function (p) { return [p.id, p.name]; }), '') + '</select><input type="number" min="0" step="any" data-rq placeholder="Quantity"></div>'); };
          addRow(); $('[data-ra]', m).onclick = addRow;
          $('[data-go]', m).onclick = function () {
            var b = K.read(m); b.items = $$('.rrow', m).map(function (r) { return { product_id: +$('[data-rp]', r).value, qty: +$('[data-rq]', r).value }; }).filter(function (x) { return x.product_id && x.qty > 0; }); b.suppliers = $$('[data-rs]', m).filter(function (x) { return x.checked; }).map(function (x) { return +x.dataset.rs; });
            K.api('rfq', { body: b }).then(function (r) {
              K.closeModal();
              K.modal('Requests ready', r.requests.map(function (q) { return '<div class="box"><b>' + esc(q.supplier) + '</b><pre class="codebox" style="white-space:pre-wrap">' + esc(q.text) + '</pre><div class="acts">' + (q.whatsapp ? '<a class="btn sun" target="_blank" rel="noopener" href="' + esc(q.whatsapp) + '">' + ic(I.wa) + 'WhatsApp</a>' : '') + (q.email ? '<a class="btn" href="' + esc(q.email) + '">' + ic(I.mail) + 'Email</a>' : '') + '</div></div>'; }).join('') + '<p class="tiny">When the prices come back, add them with "Add a quoted price" so they show side by side.</p>', '<button class="btn" data-mx>Done</button>', true);
            }).catch(K.fail);
          };
        });
      };
    }).catch(function () { host.innerHTML = ''; });
  };

  /* ============================================================ PETTY CASH (imprest): float, payments, surrender, approval */
  K.pettyBox = function (host, opts) {
    opts = opts || {};
    K.api('petty').then(function (p) {
      if (!p.finance && !p.me.holds) { host.innerHTML = ''; return; }
      var me = p.me, fin = +p.finance;
      var waiting = p.surrenders.filter(function (s) { return +s.can_approve; }).length;
      var html = '<div class="box"><h3>Petty cash' + (waiting ? ' <em class="pill">' + waiting + ' to approve</em>' : '') + '</h3>' +
        '<p class="sub">Each person holding petty cash records every payment as they make it, with the M-Pesa code. At the end of the period they surrender; someone else approves it, finance receives it, and the payments reach the books and the jobs.</p>';
      if (me.holds) {
        html += '<div class="kpis"><div class="kpi"><small>Cash I should have</small><b class="' + (me.balance < 0 ? 'down' : '') + '">' + money(me.balance) + '</b></div>' + (me.float ? '<div class="kpi"><small>My float</small><b>' + money(me.float) + '</b></div>' : '') + '<div class="kpi"><small>Payments not yet surrendered</small><b>' + p.mine.length + '</b></div></div>' +
          '<div class="acts"><button class="btn sun" data-pspend>' + ic(I.plus) + 'Record a payment</button>' + (p.mine.length ? '<button class="btn" data-psurr>Surrender ' + p.mine.length + ' payment' + (p.mine.length > 1 ? 's' : '') + '</button>' : '') + '</div>';
        if (p.mine.length) html += K.table([
          { k: 'date', label: 'Date', f: function (r) { return ds(r.date) + (r.paid_time ? '<br><small>' + esc(r.paid_time) + '</small>' : ''); } },
          { k: 'reference', label: 'M-Pesa ref', f: function (r) { return '<span class="mono">' + esc(r.reference || '—') + '</span>'; } },
          { k: 'supplier', label: 'Paid to' },
          { k: 'description', label: 'Particulars', f: function (r) { return esc(r.description) + (r.job ? '<br><small>' + esc(r.job) + '</small>' : ''); } },
          { k: 'amount', label: 'Amount', cls: 'num', f: function (r) { return money(r.amount); } },
          { k: 'x', label: '', f: function (r) { return '<button class="btn ghost sm" data-pdel="' + r.id + '" aria-label="Remove">' + ic(I.trash) + '</button>'; } }
        ], p.mine);
      }
      if (fin) {
        html += '<h3 style="margin-top:16px">Who holds petty cash</h3>' + (p.holders.length ? K.table([
          { k: 'name', label: 'Holder' },
          { k: 'float', label: 'Float', cls: 'num', f: function (r) { return r.float ? money(r.float) : '—'; } },
          { k: 'balance', label: 'Should have now', cls: 'num', f: function (r) { return '<b class="' + (r.balance < 0 ? 'down' : '') + '">' + money(r.balance) + '</b>'; } },
          { k: 'open', label: 'Not surrendered', f: function (r) { return r.open ? r.open + ' · ' + money(r.open_total) : '—'; } },
          { k: 'x', label: '', f: function (r) { return '<button class="btn sm" data-pgive="' + r.id + '">Give or take back cash</button>'; } }
        ], p.holders) : '<p class="sub">No one holds petty cash yet.</p>') +
          '<div class="acts"><button class="btn" data-pgive="0">' + ic(I.plus) + 'Issue petty cash to someone</button></div>';
      }
      if (p.surrenders.length) {
        html += '<h3 style="margin-top:16px">Surrenders</h3>' + K.table([
          { k: 'number', label: 'No.', f: function (r) { return '<b class="mono">' + esc(r.number) + '</b><br><small>' + ds(r.date) + '</small>'; } },
          { k: 'holder_name', label: 'By' },
          { k: 'period', label: 'Period', f: function (r) { return ds(r.period_from) + (r.period_to !== r.period_from ? ' – ' + ds(r.period_to) : ''); } },
          { k: 'amount', label: 'Amount', cls: 'num', f: function (r) { return money(r.amount); } },
          { k: 'status', label: 'Status', f: function (r) { return K.badge({ Submitted: 'pending', Approved: 'accepted', Received: 'received', Rejected: 'declined' }[r.status] || 'draft', r.status === 'Submitted' ? 'Waiting for approval' : r.status === 'Rejected' ? 'Sent back' : r.status) + (r.approved_name && r.status !== 'Submitted' ? '<br><small>' + esc(r.approved_name) + '</small>' : ''); } },
          { k: 'x', label: '', f: function (r) { return '<div class="acts"><button class="btn sm" data-ppdf="' + r.id + '">' + ic(I.dl) + 'PDF</button>' + (+r.can_approve ? '<button class="btn sm pri" data-pact="approve" data-id="' + r.id + '">Approve</button><button class="btn sm ghost" data-pact="reject" data-id="' + r.id + '">Send back</button>' : '') + (+r.can_receive ? '<button class="btn sm" data-pact="receive" data-id="' + r.id + '">Received by finance</button>' : '') + (fin && r.status === 'Received' ? '<button class="btn sm" data-ptop="' + r.holder + '" data-amt="' + r.amount + '">Top up float</button>' : '') + '</div>'; } }
        ], p.surrenders);
      }
      host.innerHTML = html + '</div>';
      var again = function () { K.pettyBox(host, opts); K.refreshBadges && K.refreshBadges(); };
      var jobsOpt = function (sel) { if (!sel) return; K.forTargets().then(function (tg) { var w = document.createElement('div'); w.innerHTML = K.forSelect('job_id', '', tg, 'Not for a project'); var lab = sel.closest('.f') && sel.closest('.f').querySelector('label'); if (lab) lab.textContent = 'For (project or invoice, optional)'; while (w.firstChild) sel.parentNode.insertBefore(w.firstChild, sel); sel.remove(); }); };
      var sp = $('[data-pspend]', host); if (sp) sp.onclick = function () {
        var now = new Date(), receipt = '';
        var m = K.modal('Record a petty cash payment', '<div class="grid2">' + K.field('Date', 'date', K.iso(now), 'date') + K.field('Time', 'time', now.toTimeString().slice(0, 5), 'time') + '</div>' +
          '<div class="grid2">' + K.field('M-Pesa code', 'reference', '', 'text', { ph: 'e.g. UG6RAR38W', hint: 'Leave blank only for a cash payment.' }) + K.field('Amount (KES)', 'amount', '', 'number', { min: 0 }) + '</div>' +
          K.field('Paid to', 'paid_to', '', 'text', { ph: 'Person or shop, with the till or account number if any' }) + K.field('Particulars', 'particulars', '', 'text', { ph: 'What it was for, e.g. Lunch allowance, 2 technicians' }) +
          '<div class="grid2">' + K.field('Expense category', 'category', '', 'select', { options: [['', 'Choose']].concat((p.cats || []).map(function (c) { return [c, c]; })) }) + '<div class="f"><label>For a job (optional)</label><select name="job_id"><option value="0">Not for a job</option></select></div></div>' +
          '<div class="acts"><button type="button" class="btn sm" data-prc>' + ic(I.plus) + 'Add a photo of the receipt</button><span class="tiny" data-prcs></span></div>',
          '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save</button>');
        jobsOpt($('[name=job_id]', m));
        $('[data-prc]', m).onclick = function () { K.takePhoto().then(function (u) { u = Array.isArray(u) ? u[0] : u; if (u) { receipt = u; $('[data-prcs]', m).textContent = 'Receipt added.'; } }); };
        $('[data-go]', m).onclick = function () { var f = K.read(m); if (!f.category) { K.toast('Choose the expense category.', true); return; } f.receipt = receipt; K.api('petty/spend', { body: f }).then(function (r) { K.closeModal(); K.toast(r.message); again(); }).catch(K.fail); };
      };
      var su = $('[data-psurr]', host); if (su) su.onclick = function () {
        var tot = p.mine.reduce(function (a, r) { return a + (+r.amount || 0); }, 0);
        var m = K.modal('Surrender petty cash', '<p>' + p.mine.length + ' payment' + (p.mine.length > 1 ? 's' : '') + ', <b>' + money(tot) + '</b>, from ' + ds(p.mine[0].date) + ' to ' + ds(p.mine[p.mine.length - 1].date) + '.</p>' +
          K.field('Department', 'department', '', 'text', { ph: 'e.g. Operations' }) +
          K.field('Cash I have counted now (KES)', 'counted', '', 'number', { min: 0, hint: 'You should have ' + money(me.balance) + ' left. Count it and enter what you have; any difference is shown on the surrender.' }) +
          K.field('Notes (optional)', 'notes', '', 'textarea'),
          '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Send for approval</button>');
        $('[data-go]', m).onclick = function () { var f = K.read(m); K.api('petty/surrender', { body: f }).then(function (r) { K.closeModal(); K.toast(r.message); again(); }).catch(K.fail); };
      };
      $$('[data-pdel]', host).forEach(function (b) { b.onclick = function () { K.confirm('Remove this payment?', 'Remove', true).then(function (ok) { if (ok) K.api('petty/spend/' + b.dataset.pdel + '/delete', { body: {} }).then(function (r) { K.toast(r.message); again(); }).catch(K.fail); }); }; });
      $$('[data-ppdf]', host).forEach(function (b) { b.onclick = function () { K.open('petty/surrender/' + b.dataset.ppdf + '.pdf'); }; });
      var giveForm = function (holder, kind, amt) {
        var opts2 = (p.staff || []).map(function (u) { return [u.id, u.name]; });
        var m = K.modal(kind === 'topup' ? 'Top up the float' : 'Give or take back petty cash', K.field('Holder', 'holder', holder || '', 'select', { options: [['', 'Choose']].concat(opts2) }) +
          '<div class="grid2">' + K.field('What', 'kind', kind || 'issue', 'select', { options: [['issue', 'Issue cash'], ['topup', 'Top up the float'], ['return', 'Take back unused cash']] }) + K.field('Amount (KES)', 'amount', amt || '', 'number', { min: 0 }) + '</div>' +
          '<div class="grid2">' + K.field('From or into', 'method', 'M-Pesa', 'select', { options: [['M-Pesa', 'M-Pesa'], ['Bank', 'Bank'], ['Cash', 'Cash on hand']] }) + K.field('M-Pesa or bank reference', 'reference', '', 'text') + '</div>' +
          '<div class="grid2">' + K.field('Date', 'date', K.iso(new Date()), 'date') + K.field('Float to keep (KES, optional)', 'float', '', 'number', { min: 0, hint: 'The fixed amount this person should hold. Each top-up brings them back to it.' }) + '</div>',
          '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save</button>');
        $('[data-go]', m).onclick = function () { var f = K.read(m); K.api('petty/issue', { body: f }).then(function (r) { K.closeModal(); K.toast(r.message); again(); }).catch(K.fail); };
      };
      $$('[data-pgive]', host).forEach(function (b) { b.onclick = function () { giveForm(+b.dataset.pgive || '', 'issue'); }; });
      $$('[data-ptop]', host).forEach(function (b) { b.onclick = function () { giveForm(+b.dataset.ptop, 'topup', b.dataset.amt); }; });
      $$('[data-pact]', host).forEach(function (b) {
        b.onclick = function () {
          var w = b.dataset.pact, go = function (extra) { K.api('petty/surrender/' + b.dataset.id + '/' + w, { body: extra || {} }).then(function (r) { K.closeModal(); K.toast(r.message); again(); }).catch(K.fail); };
          if (w === 'reject') { var m = K.modal('Send the surrender back', K.field('What needs correcting', 'reason', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn danger" data-go>Send back</button>'); $('[data-go]', m).onclick = function () { go(K.read(m)); }; return; }
          if (w === 'approve') { var s0 = p.surrenders.filter(function (x) { return +x.id === +b.dataset.id; })[0] || {}; var m2 = K.modal('Approve ' + esc(s0.number || ''), '<p>Check each payment against its M-Pesa message or receipt before approving. Open the PDF to see them all.</p>' + K.field('Cash counted (KES)', 'counted', s0.counted == null ? '' : s0.counted, 'number', { min: 0, hint: 'Should be ' + money(s0.expected) + '. A shortage or surplus is put through the books.' }), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Approve</button>'); $('[data-go]', m2).onclick = function () { go(K.read(m2)); }; return; }
          go();
        };
      });
    }).catch(function () { host.innerHTML = ''; });
  };

  /* ============================================================ CLAIMS (added to Expenses) */
  var baseExpenses = K.V.expenses;
  if (baseExpenses) K.V.expenses = function (v, arg) {
    baseExpenses(v, arg);
    var wait = setInterval(function () {
      if (!v.isConnected) { clearInterval(wait); return; }
      if (!$('.head', v)) return;
      clearInterval(wait);
      var host = document.createElement('div'); $('.head', v).insertAdjacentElement('afterend', host);
      K.claimsBox(host);
      var ph = document.createElement('div'); host.insertAdjacentElement('beforebegin', ph); K.pettyBox(ph);
    }, 120);
  };

  /* ============================================================ EXPENSES: job and cost centre */
  var baseEditExpense = K.editExpense;
  if (baseEditExpense) K.editExpense = function (x) {
    baseEditExpense(x);
    x = x || {};
    var m = $('.modal .mbox'); if (!m) return;
    var host = document.createElement('div'); host.className = 'grid2';
    var db = $('.db', m); db.appendChild(host);
    host.innerHTML = '<div class="f"><label>For a job (optional)</label><select name="job_id"><option value="0">Not for a job</option></select></div>' + K.field('Cost centre (optional)', 'cost_centre', x.cost_centre || '', 'text', { list: 'ccl', hint: 'e.g. Truck: fuel, service, driver, insurance' }) + '<datalist id="ccl"><option value="Truck"><option value="Office"><option value="Training"></datalist>';
    K.forTargets().then(function (tg) { var s2 = $('[name=job_id]', host); if (!s2) return; var w = document.createElement('div'); w.innerHTML = K.forSelect('job_id', x.job_id || '', tg, 'Not for a project'); var lab = s2.closest('.f') && s2.closest('.f').querySelector('label'); if (lab) lab.textContent = 'For (project or invoice, optional)'; while (w.firstChild) s2.parentNode.insertBefore(w.firstChild, s2); s2.remove(); }).catch(function () {});
  };

  /* ============================================================ DASHBOARD: tools overdue, open support */
  var baseHome = K.V.home;
  if (baseHome) K.V.home = function (v, arg) {
    baseHome(v, arg);
    var wants = [];
    if (!K.can('expenses')) { var pw = setInterval(function () { if (!v.isConnected) { clearInterval(pw); return; } var hd = $('.head', v); if (!hd) return; clearInterval(pw); var ph = document.createElement('div'); hd.insertAdjacentElement('afterend', ph); K.pettyBox(ph); }, 120); }
    if (K.can('equipment')) wants.push(K.api('equipment').then(function (r) { var late = r.filter(function (e) { return +e.overdue; }); var tx = late.length + ' overdue ' + late.map(function (e) { return e.id; }).join(','); return late.length && !K.dismissed(tx) ? '<a class="notice" data-dkey="' + esc(tx) + '" href="#equipment" style="display:block;text-decoration:none">' + late.length + ' tool' + (late.length > 1 ? 's are' : ' is') + ' overdue: ' + esc(late.slice(0, 3).map(function (e) { return e.name + ' (' + e.holder + ')'; }).join(', ')) + (late.length > 3 ? '…' : '') + '</a>' : ''; }).catch(function () { return ''; }));
    if (K.can('tickets')) wants.push(K.api('tickets').then(function (r) { var u = r.filter(function (t) { return t.priority === 'Urgent' && ['Fixed', 'Closed'].indexOf(t.status) < 0; }); var tx = 'urgent ' + u.map(function (t) { return t.id; }).join(','); return u.length && !K.dismissed(tx) ? '<a class="notice" data-dkey="' + esc(tx) + '" href="#tickets" style="display:block;text-decoration:none">' + u.length + ' urgent support ticket' + (u.length > 1 ? 's' : '') + ' open.</a>' : ''; }).catch(function () { return ''; }));
    if (!wants.length) return;
    Promise.all(wants).then(function (parts) {
      var html = parts.join(''); if (!html) return;
      var wait = setInterval(function () { if (!v.isConnected) { clearInterval(wait); return; } var hd = $('.head', v); if (!hd) return; clearInterval(wait); hd.insertAdjacentHTML('afterend', '<div>' + html + '</div>'); }, 120);
    });
  };

  /* ============================================================ JOBS TO SUPPLY (added to Products and stock for the store) */
  var baseStock = K.V.stock;
  if (baseStock) K.V.stock = function (v, arg) {
    baseStock(v, arg);
    if (!(K.can('equipment') || K.can('settings'))) return;
    var wait = setInterval(function () {
      if (!v.isConnected) { clearInterval(wait); return; }
      if (!$('.head', v)) return;
      clearInterval(wait);
      K.api('jobs').then(function (jobs) {
        jobs = jobs.filter(function (j) { return !j.completed && j.stage !== 'Maintenance'; }).sort(function (a, b) { return String(a.date || '9').localeCompare(String(b.date || '9')); });
        if (!jobs.length) return;
        var host = document.createElement('div'); $('.head', v).insertAdjacentElement('afterend', host);
        host.innerHTML = '<div class="box"><h3>Jobs to supply</h3><p class="sub">Open the materials of a job to issue what the team takes, and to take back what they return.</p>' + K.table([{ k: 'date', label: 'Date', f: function (j) { return j.date ? ds(j.date) : '<span class="tiny">Not set</span>'; } }, { k: 'title', label: 'Job' }, { k: 'techs', label: 'Team' }, { k: 'stage', label: 'Stage' }, { k: 'x', label: '', f: function (j) { return '<button class="btn sm" data-jm="' + j.id + '">Materials</button>'; } }], jobs.slice(0, 12), { stack: false }) + '</div>';
        $$('[data-jm]', host).forEach(function (b) { b.onclick = function () { K.jobFile(+b.dataset.jm, 'materials'); }; });
      }).catch(function () {});
    }, 120);
  };

  /* ============================================================ ORDERS TO PACK (store keeper: no prices) */
  K.V.packing = function (v) {
    Promise.all([K.api('docs?type=invoice'), K.products()]).then(function (res0) {
      var open0 = res0[0].filter(function (r) { return r.fulfil && r.fulfil !== 'delivered' && r.fulfil !== 'awaiting_payment' && !(r.lines && r.lines.length); });
      return Promise.all(open0.slice(0, 40).map(function (r) { return K.api('docs/' + r.id).then(function (d) { r.lines = d.lines; }).catch(function () {}); })).then(function () { return res0; });
    }).then(function (res0) {
      var rows = res0[0], ps = res0[1], pmap = {}; ps.forEach(function (p) { pmap[p.id] = p; });
      // What the store cannot cover for each order: sourced from the supplier and delivered direct.
      var need = {}, shortOf = function (r) { return K.expandParts(r.lines, pmap).filter(function (l) { var p = pmap[l.product_id]; return p && p.kind === 'product' && +l.qty > Math.max(0, +p.stock); }).map(function (l) { var p = pmap[l.product_id]; return { product_id: p.id, name: p.name, qty: Math.round((+l.qty - Math.max(0, +p.stock)) * 100) / 100, unit: K.unitOf ? K.unitOf(p) : '' }; }); };
      var steps = { to_pack: 'To pack', packed: 'Packed', dispatched: 'On the way', delivered: 'Delivered' };
      var open = rows.filter(function (r) { return r.fulfil !== 'delivered'; });
      v.innerHTML = K.head('Orders to pack', 'Confirmed orders: pack them, print the delivery note, and mark them as they go out. Prices are not shown here.', '') +
        '<div class="box">' + K.table([{ k: 'number', label: 'Order', f: function (r) { return '<b class="mono">' + esc(r.number) + '</b><br><small>' + ds(r.date) + '</small>'; } }, { k: 'customer_name', label: 'Customer', f: function (r) { return esc(r.customer_name) + (r.customer && r.customer.county ? '<br><small>' + esc(r.customer.county) + '</small>' : ''); } }, { k: 'x', label: 'Items', f: function (r) { return esc((r.lines || []).map(function (l) { return K.num(l.qty) + ' × ' + l.description; }).join(', ')); } }, { k: 'fulfil', label: 'Step', f: function (r) { var sh = r.fulfil === 'to_pack' ? shortOf(r) : []; need[r.id] = sh; return K.badge(r.fulfil, steps[r.fulfil] || r.fulfil) + (sh.length ? '<div class="tiny down" style="margin-top:4px">Short: ' + esc(sh.map(function (x) { return K.num(x.qty) + ' × ' + x.name; }).join(', ')) + '</div><button class="btn sm sun" data-src="' + r.id + '" style="margin-top:4px">Order from supplier</button>' : ''); } }, { k: 'y', label: '', f: function (r) { return '<button class="btn sm ghost" data-dn="' + r.id + '">' + ic(I.dl) + 'Delivery note</button>' + (r.fulfil === 'to_pack' ? '<button class="btn sm" data-st="packed" data-id="' + r.id + '">Packed</button>' : '') + (r.fulfil === 'packed' ? '<button class="btn sm" data-st="dispatched" data-id="' + r.id + '">Sent out</button>' : ''); } }], open, { empty: 'Nothing to pack', stack: false }) + '</div>';
      $$('[data-dn]', v).forEach(function (b) { b.onclick = function () { K.open('pack/' + b.dataset.dn + '/note.pdf'); }; });
      $$('[data-src]', v).forEach(function (b) { b.onclick = function () { var r = rows.filter(function (x) { return +x.id === +b.dataset.src; })[0]; K.newPO({ lines: need[b.dataset.src] || [], title: 'Order from supplier: ' + esc(r ? r.number : ''), note: 'Items this order needs that are not in the store. They come into stock when you receive them, then go out on this order. If the rider collects from the supplier and delivers straight to the client, receive the order first, then mark this order packed.', done: function () { K.V.packing(v); } }); }; });
      $$('[data-st]', v).forEach(function (b) {
        b.onclick = function () {
          var go = function (confirm) { K.api('docs/' + b.dataset.id + '/action', { body: { action: 'fulfil', fulfil: b.dataset.st, confirm: confirm ? 1 : 0 } }).then(function (r) { K.toast(r.message || 'Saved'); K.V.packing(v); }).catch(function (e) { if (e.code === 'soko_confirm') { K.confirm(esc(e.message), 'Continue').then(function (y) { if (y) go(1); }); return; } K.fail(e); }); };
          go(0);
        };
      });
    }).catch(K.fail);
  };

  /* ============================================================ JOB PROFITABILITY (Board, and Reports for the office) */
  K.jobProfit = function (host) {
    K.api('costing').then(function (rows) {
      rows = rows.filter(function (r) { return r.agreed > 0 || r.actual_cost > 0; });
      var done = rows.filter(function (r) { return r.completed; }), sum = function (list, k) { return list.reduce(function (a, r) { return a + (+r[k] || 0); }, 0); };
      var ag = sum(done, 'agreed'), pr = sum(done, 'actual_profit'), alert = +K.me.settings.margin_alert || 15;
      host.innerHTML = '<div class="box"><h3>Profit per project</h3><p class="sub">Each job\'s agreed price against what it actually cost (materials, things bought for it, job expenses, labour where tracked, and damage). Amounts exclude VAT.</p>' +
        '<div class="kpis"><div class="kpi"><small>Completed jobs</small><b>' + done.length + '</b></div><div class="kpi"><small>Their agreed value</small><b>' + money(ag) + '</b></div><div class="kpi"><small>Their profit</small><b class="' + (pr >= 0 ? 'up' : 'down') + '">' + money(pr) + '</b></div><div class="kpi"><small>Average margin</small><b>' + (ag ? pct(pr / ag * 100) : '-') + '</b></div><div class="kpi"><small>Below ' + alert + '% margin</small><b class="down">' + rows.filter(function (r) { return r.agreed > 0 && r.margin_pct < alert; }).length + '</b></div></div>' +
        K.table([{ k: 'title', label: 'Job', f: function (r) { return '<b>' + esc(r.title) + '</b><br><small>' + esc(r.customer || '') + '</small>'; } }, { k: 'completed', label: 'Completed', f: function (r) { return r.completed ? ds(r.completed) : '<span class="tiny">' + esc(r.stage) + '</span>'; } }, { k: 'agreed', label: 'Agreed', n: 1, f: function (r) { return money(r.agreed); } }, { k: 'expected_profit', label: 'Expected profit', n: 1, f: function (r) { return money(r.expected_profit); } }, { k: 'actual_cost', label: 'Cost so far', n: 1, f: function (r) { return money(r.actual_cost); } }, { k: 'actual_profit', label: 'Profit', n: 1, f: function (r) { return r.completed ? '<b class="' + (r.actual_profit >= r.expected_profit - 0.5 ? 'up' : 'down') + '">' + money(r.actual_profit) + '</b>' : '<span class="tiny">' + money(r.actual_profit) + ' so far</span>'; } }, { k: 'margin_pct', label: 'Margin', n: 1, f: function (r) { return '<span class="' + (r.margin_pct < alert ? 'down' : '') + '">' + pct(r.margin_pct) + '</span>'; } }], rows, { click: 1, empty: 'No jobs with prices yet', stack: false }) + '</div>';
      if (K.can('reports') || K.can('jobs')) $$('[data-row]', host).forEach(function (tr) { tr.onclick = function () { K.jobFile(+tr.dataset.row, 'costs'); }; });
    }).catch(function (e) { host.innerHTML = '<div class="box"><p class="sub">' + esc(e.message) + '</p></div>'; });
  };
  K.V.board = function (v) {
    v.innerHTML = K.head('Board reports', 'A read-only view of how the business is doing: profit by job, suppliers, support and losses. Nothing can be changed from here.', '') + '<div data-bjp></div><div data-bsup></div>';
    K.jobProfit($('[data-bjp]', v));
    Promise.all([K.api('suppliers/scores').catch(function () { return []; }), K.api('tickets').catch(function () { return []; }), K.api('incidents').catch(function () { return []; })]).then(function (res) {
      var sc = res[0], tk = res[1], inc = res[2], open = tk.filter(function (t) { return ['Fixed', 'Closed'].indexOf(t.status) < 0; });
      $('[data-bsup]', v).innerHTML = '<div class="cols"><div class="box"><h3>Support</h3><dl class="kv"><dt>Open tickets</dt><dd>' + open.length + '</dd><dt>Fixed in total</dt><dd>' + tk.filter(function (t) { return t.closed; }).length + '</dd></dl></div><div class="box"><h3>Damage and loss</h3><dl class="kv"><dt>Reports</dt><dd>' + inc.length + '</dd>' + (r0(inc, 'cost') ? '<dt>Cost charged or written off</dt><dd>' + money(inc.filter(function (i) { return ['Charged to job', 'Written off'].indexOf(i.status) > -1; }).reduce(function (a, i) { return a + +i.cost; }, 0)) + '</dd>' : '') + '</dl></div></div>' +
        '<div class="box"><h3>Supplier scores</h3>' + K.table([{ k: 'name', label: 'Supplier' }, { k: 'overall', label: 'Score', n: 1, f: function (s) { return s.overall ? s.overall + ' / 5' : ''; } }, { k: 'on_time', label: 'On time', n: 1, f: function (s) { return s.on_time == null ? '' : s.on_time + '%'; } }, { k: 'broken', label: 'Broken or short', n: 1 }, { k: 'orders', label: 'Orders', n: 1 }], sc.filter(function (s) { return s.overall; }), { stack: false, empty: 'No supplier scores yet' }) + '</div>';
    });
  };
})();
