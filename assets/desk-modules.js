/* Dynamic Desk: modules */
(function () {
  'use strict';
  var K = window.K, $ = K.$, $$ = K.$$, esc = K.esc, money = K.money, I = K.ICONS, ic = K.ic, D = window.DESK;
  var greet = function () { var h = new Date().getHours(); return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening'; };
  var opts = function (list) { return list.map(function (x) { return [x, x]; }); };
  var period = function (p) {
    var t = K.today(), y = +t.slice(0, 4), m = +t.slice(5, 7), pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var last = function (yy, mm) { return K.iso(new Date(yy, mm, 0)); };
    if (p === 'last') { var lm = m === 1 ? 12 : m - 1, ly = m === 1 ? y - 1 : y; return [ly + '-' + pad(lm) + '-01', last(ly, lm)]; }
    if (p === 'quarter') { var q = Math.floor((m - 1) / 3) * 3 + 1; return [y + '-' + pad(q) + '-01', last(y, q + 2)]; }
    if (p === 'year') return [y + '-01-01', y + '-12-31'];
    if (p === '30') return [K.add(t, -30), t];
    return [y + '-' + pad(m) + '-01', last(y, m)];
  };
  K.period = period;

  /* ================================================================ DASHBOARD */
  K.V.home = function (v) {
    K.api('dashboard').then(function (d) {
      if (K.me.frontdesk) { frontHome(v, d); return; }
      var ch = d.sales_change, att = [];
      (d.neworders || []).forEach(function (o) { att.push(['var(--brand)', 'New website order ' + esc(o.number) + (o.name ? ' · ' + esc(o.name) : '') + (+o.paid > 0 ? ' · part paid' : ' · call to confirm'), money(o.total), '#sales/' + o.id]); });
      (d.overdue || []).forEach(function (o) { att.push(['var(--bad)', esc(o.number) + ' overdue · ' + esc(o.name), money(o.bal), '#sales/' + o.id]); });
      (d.unmatched || []).forEach(function (u) { att.push(['var(--warn)', 'Unmatched payment ' + esc(u.code) + ' from ' + esc(u.payer), money(u.amount), '#payments', { pay: { f: 'unmatched', q: u.code } }]); });
      if (d.to_pack) att.push(['var(--warn)', d.to_pack + ' paid website order' + (d.to_pack > 1 ? 's' : '') + ' to pack', 'Open', '#sales/web']);
      (d.low || []).forEach(function (p) { att.push(['var(--warn)', 'Low stock: ' + esc(p.name), (+p.stock) + ' left', '#stock/' + p.id]); });
      (d.licences || []).forEach(function (l) { att.push(['var(--brand)', esc(l.name) + ' renews ' + K.ds(l.expires), 'Renew', '#compliance']); });
      if (d.etims && d.etims.pending) att.push(['var(--brand)', d.etims.pending + ' invoice' + (d.etims.pending > 1 ? 's' : '') + ' waiting for eTIMS', 'Sign', '#compliance']);
      var stt = K.me.settings || {};
      if (K.can('settings') && !stt.pickup_address && (stt.delivery || []).some(function (o) { return /pick\s?-?up|collect/i.test(o.label || ''); })) att.push(['var(--warn)', 'Add your pickup address so customers who collect know where to go', 'Add', '#settings']);
      if (d.leads_new) att.push(['var(--ok)', d.leads_new + ' new lead' + (d.leads_new > 1 ? 's' : '') + ' to call', 'Call', '#crm']);
      var finding = 'Sales for ' + esc(d.month) + ' are ' + money(d.sales) + (ch != null ? ', ' + Math.abs(ch) + '% ' + (ch >= 0 ? 'ahead of' : 'behind') + ' last month' : '') + '.' + ((d.overdue || []).length ? ' ' + d.overdue.length + ' invoice' + (d.overdue.length > 1 ? 's need' : ' needs') + ' chasing.' : ' Nothing is overdue.');
      v.innerHTML = K.head(greet() + (/admin|^[a-z0-9_.-]+$/i.test(K.me.first || '') && !/ /.test(K.me.first) && /admin/i.test(K.me.first) ? '' : ', ' + esc(K.me.first)), finding, (K.can('reports') ? '<a class="btn" href="#reports">Reports</a>' : '') + (K.can('sales') ? '<button class="btn" data-nq>New quotation</button><button class="btn sun" data-ni>New invoice</button>' : '')) +
        '<div class="kpis"><div class="kpi link" data-go="#reports" data-set=\'{"rep": {"type": "sales", "p": "month"}}\'><small>Sales this month (before VAT)</small><b>' + money(d.sales) + '</b>' + (ch != null ? '<i class="' + (ch >= 0 ? 'up' : 'down') + '">' + (ch >= 0 ? '▲ ' : '▼ ') + Math.abs(ch) + '% vs last month</i>' : '<i class="mut">First month on the Desk</i>') + '</div>' +
        '<div class="kpi link" data-go="#payments" data-set=\'{"pay": {"f": "matched", "q": ""}}\'><small>Collected this month</small><b>' + money(d.collected) + '</b><i class="up">' + d.collected_n + ' payment' + (d.collected_n === 1 ? '' : 's') + ' matched</i></div>' +
        '<div class="kpi link" data-go="#sales" data-set=\'{"sales": {"tab": "invoice", "state": "owed", "q": ""}}\'><small>Owed by customers</small><b>' + money(d.owed) + '</b><i class="' + ((d.overdue || []).length ? 'down' : 'mut') + '">' + (d.overdue || []).length + ' overdue</i></div>' +
        '<div class="kpi link" data-go="#reports" data-set=\'{"rep": {"type": "pl", "p": "month"}}\'><small>Gross margin</small><b>' + d.margin + '%</b><i class="' + (d.margin >= d.margin_prev ? 'up' : 'down') + '">' + (d.margin === d.margin_prev ? 'Same as last month' : (d.margin > d.margin_prev ? '▲ ' : '▼ ') + Math.abs(d.margin - d.margin_prev) + (Math.abs(d.margin - d.margin_prev) === 1 ? ' point' : ' points') + ' vs last month') + '</i></div></div>' +
        '<div class="cols"><div class="box link" data-go="#reports" data-set=\'{"rep":{"type":"cashflow","p":"custom","from":"' + K.add(K.today(), -84) + '","to":"' + K.today() + '"}}\'><h3>Cash in and out</h3><p class="sub">Last 12 weeks</p><div class="fig" data-cash></div><div class="legend"><span><i style="background:var(--brand)"></i>Money in</span><span><i style="background:var(--sun)"></i>Money out</span></div></div>' +
        '<div class="box"><h3>Needs attention</h3><p class="sub">' + (att.length ? 'Open an item to deal with it' : 'All clear') + '</p><ul class="list">' + (att.length ? att.slice(0, 9).map(function (a) { return '<li class="click" data-go="' + a[3] + '"' + (a[4] ? " data-set='" + JSON.stringify(a[4]).replace(/'/g, '&#39;') + "'" : '') + '><span class="pip" style="background:' + a[0] + '"></span><span>' + a[1] + '</span><b class="mono">' + a[2] + '</b></li>'; }).join('') : '<li><span class="pip" style="background:var(--ok)"></span><span>Nothing overdue, unmatched or low.</span><span></span></li>') + '</ul></div></div>' +
        '<div class="cols three"><div class="box link" data-go="#reports" data-set=\'{"rep":{"type":"sales","p":"month"}}\'><h3>Sales by category</h3><p class="sub">This month</p>' + ((d.cats || []).length ? K.bars(d.cats.map(function (c) { return [c.label, c.value]; })) : '<div class="empty">No sales yet this month</div>') + '</div>' +
        '<div class="box link" data-go="#schedule"><h3>Today</h3><p class="sub">' + K.d(K.today()) + '</p><ul class="list">' + ((d.today || []).length ? d.today.map(function (e) { return '<li class="click" data-go="#schedule"><b class="mono">' + K.t(e.start) + '</b><span>' + esc(e.title) + '<small>' + esc([e.who, e.location].filter(Boolean).join(' · ')) + '</small></span><span class="st">' + esc(e.kind) + '</span></li>'; }).join('') : '<li><span></span><span class="mut">Nothing scheduled</span><span></span></li>') + '</ul></div>' +
        '<div class="box link" data-go="#payments" data-set=\'{"pay": {"f": "", "q": ""}}\'><h3>Latest payments</h3><p class="sub">All payment methods</p><ul class="list">' + ((d.recent || []).length ? d.recent.map(function (p) { return '<li class="click" data-go="#payments" data-set=\'' + JSON.stringify({ pay: { f: '', q: p.code } }).replace(/'/g, '&#39;') + '\'><span class="pip" style="background:' + (p.status === 'matched' ? 'var(--ok)' : 'var(--warn)') + '"></span><span>' + esc(p.payer || p.code) + '<small>' + esc(p.code) + ' · ' + (p.number ? esc(p.number) : 'unmatched') + '</small></span><b class="mono">' + money(p.amount) + '</b></li>'; }).join('') : '<li><span></span><span class="mut">No payments yet</span><span></span></li>') + '</ul></div></div>';
      if (!K.can('reports')) {
        $$('[data-go="#reports"]', v).forEach(function (el) {
          if (el.classList.contains('kpi') && /margin/i.test(el.textContent)) {
            if (K.can('crm')) { el.dataset.go = '#crm'; el.removeAttribute('data-set'); el.innerHTML = '<small>New enquiries</small><b>' + (d.leads_new || 0) + '</b><i class="mut">Waiting for a reply</i>'; }
            else el.remove();
          } else if (el.classList.contains('kpi') && K.can('sales')) { el.dataset.go = '#sales'; el.setAttribute('data-set', '{"sales": {"tab": "invoice", "state": "", "q": ""}}'); }
          else { el.classList.remove('link'); el.removeAttribute('data-go'); el.removeAttribute('data-set'); }
        });
      }
      if (K.can('reports')) K.barChart($('[data-cash]', v), d.weeks, ['in', 'out'], ['var(--brand)', 'var(--sun)']);
      else { K.barChart($('[data-cash]', v), d.weeks, ['in'], ['var(--brand)']); var cb = $('[data-cash]', v).closest('.box'); if (cb) { var lg = cb.querySelector('.legend'); if (lg) lg.innerHTML = '<span><i style="background:var(--brand)"></i>Money in</span>'; var h3 = cb.querySelector('h3'); if (h3) h3.textContent = 'Money in'; } }
      $$('[data-go]', v).forEach(function (el) { el.onclick = function () { location.hash = el.dataset.go; }; });
      var nq = $('[data-nq]', v), ni = $('[data-ni]', v);
      if (nq) nq.onclick = function () { K.editDoc('quote'); };
      if (ni) ni.onclick = function () { K.editDoc('invoice'); };
    }).catch(function (e) { v.innerHTML = '<div class="empty"><b>Could not load the dashboard</b>' + esc(e.message) + '</div>'; });
  };

  /* ================================================================ SALES */
  var salesState = { tab: 'invoice', state: '', q: '', sortKey: '', sortDir: 1 };
  // Front desk: their own work only. Quote a package, ask the office for anything else, see today's bookings.
  var frontHome = function (v, d) {
    v.innerHTML = K.head(greet() + ', ' + esc(K.me.first), 'Quote a ready package for the client in front of you, or ask the office for a quotation.', '') +
      '<div class="fdacts"><a class="fdbig" href="#packages">' + ic(I.packages || I.plus) + '<b>Quote a package</b><span>Ready systems at fixed prices</span></a><button class="fdbig" data-askq>' + ic(I.crm || I.plus) + '<b>Ask for a quotation</b><span>For anything that is not a package</span></button><a class="fdbig" href="#crm">' + ic(I.crm || I.plus) + '<b>Enquiries</b><span>' + (+d.leads_new || 0) + ' new</span></a></div>' +
      '<div class="cols"><div class="box"><h3>Quotations this month</h3><p class="kpib">' + (+d.quotes_month || 0) + '</p><a class="btn" href="#sales">Open quotations</a></div><div class="box"><h3>Today</h3><ul class="list">' + ((d.today || []).length ? d.today.map(function (e) { return '<li><b class="mono">' + K.t(e.start) + '</b> ' + esc(e.title) + '</li>'; }).join('') : '<li class="tiny">Nothing booked today.</li>') + '</ul></div></div>';
    $('[data-askq]', v).onclick = function () { K.askQuote(); };
  };
  K.askQuote = function (pre) {
    pre = pre || {};
    var m = K.modal('Ask for a quotation', '<p class="sub">For a client who needs something that is not a ready package. The office gets it straight away, by email and in Customers and leads.</p><div class="grid2">' + K.field('Client name', 'name', pre.name || '', 'text') + K.field('Phone', 'phone', pre.phone || '', 'tel') + '</div>' + K.field('Email (optional)', 'email', '', 'email') +
      K.field('What they need', 'need', pre.need || '', 'textarea', { ph: 'e.g. 3 solar floodlights, 50 W, for a compound in Ruiru' }) + K.field('The client is waiting in the office', 'wait', 1, 'toggle'),
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Send to the office</button>');
    $('[data-go]', m).onclick = function () { var b = K.read(m), bt = this; bt.disabled = true; K.api('quote-request', { body: b }).then(function (r) { K.closeModal(); K.toast(r.message); if (K.refreshBadges) K.refreshBadges(); }).catch(function (e) { bt.disabled = false; K.fail(e); }); };
  };
  K.V.sales = function (v, arg) {
    if (K.me.frontdesk) salesState.tab = 'quote';
    if (arg === 'web' && !K.me.frontdesk) salesState.tab = 'web';
    else if (arg && /^\d+$/.test(arg)) setTimeout(function () { K.openDoc(+arg); }, 50);
    var t = salesState.tab;
    var q = t === 'web' ? 'docs?type=invoice&source=web' : 'docs?type=' + t;
    v.innerHTML = K.head('Sales and invoices', 'Quotations become invoices in one click. Every invoice number doubles as the payment reference, so payments match themselves.', '<button class="btn" data-nq>' + ic(I.plus) + 'New quotation</button>' + (K.canBill() ? '<button class="btn sun" data-ni>' + ic(I.plus) + 'New invoice</button>' : '')) +
      K.tabs('sales', K.me.frontdesk ? [['quote', 'Quotations']] : [['invoice', 'Invoices'], ['quote', 'Quotations'], ['receipt', 'Receipts'], ['credit', 'Credit notes'], ['web', 'Website orders']], t) + '<div data-list><div class="boot" style="height:30vh"><div class="spin"></div></div></div>';
    $('[data-nq]', v).onclick = function () { K.editDoc('quote'); };
    var niB = $('[data-ni]', v); if (niB) niB.onclick = function () { K.editDoc('invoice'); };
    K.fillTabCounts();
    $$('[data-tabs] button', v).forEach(function (b) { b.onclick = function () { salesState.tab = b.dataset.t; salesState.state = ''; if (location.hash === '#sales') K.V.sales(v); else location.hash = 'sales'; }; });
    K.api(q).then(function (rows) {
      var host = $('[data-list]', v);
      var states = t === 'invoice' ? [['', 'All'], ['owed', 'Owed to us'], ['unpaid', 'Unpaid'], ['partial', 'Part paid'], ['overdue', 'Overdue'], ['paid', 'Paid'], ['void', 'Cancelled']] : t === 'quote' ? [['', 'All'], ['draft', 'Draft'], ['sent', 'Sent'], ['accepted', 'Accepted'], ['expired', 'Expired'], ['declined', 'Declined']] : t === 'web' ? [['', 'All'], ['awaiting_payment', 'Awaiting payment'], ['to_pack', 'To pack'], ['packed', 'Packed'], ['dispatched', 'Dispatched'], ['delivered', 'Delivered']] : [];
      var stOf = function (r) { return t === 'web' ? (r.fulfil || 'awaiting_payment') : r.state; };
      var hideVoid = function (st) { return t === 'invoice' && st === 'void'; };
      var stCount = function (k) { return rows.filter(function (r) { var st = stOf(r); return (!k && !hideVoid(st)) || st === k || (k === 'owed' && ['unpaid', 'partial', 'overdue'].indexOf(st) > -1 && K.confirmed(r)); }).length; };
      var draw = function () {
        var list = rows.filter(function (r) {
          var st = t === 'web' ? (r.fulfil || 'awaiting_payment') : r.state;
          return ((!salesState.state && (!hideVoid(st) || salesState.q)) || st === salesState.state || (salesState.state === 'owed' && ['unpaid', 'partial', 'overdue'].indexOf(st) > -1 && K.confirmed(r))) && K.qmatch(salesState.q, r.number + ' ' + (r.customer_name || '') + ' ' + (r.customer_phone || ''), r.customer_phone);
        });
        var live = list.filter(function (r) { return r.state !== 'void' && r.status !== 'void' && (t !== 'invoice' || K.confirmed(r)); }), total = live.reduce(function (a, r) { return a + r.total; }, 0), bal = live.reduce(function (a, r) { return a + (r.type === 'invoice' ? r.balance : 0); }, 0);
        var cols = [{ k: 'number', label: t === 'receipt' ? 'Receipt' : t === 'quote' ? 'Quotation' : t === 'credit' ? 'Credit note' : 'Invoice', f: function (r) { return '<b class="mono">' + esc(r.number) + '</b>'; } }, { k: 'customer_name', label: 'Customer', f: function (r) { return esc(r.customer_name || '—') + '<div class="tiny">' + esc(K.phone(r.customer_phone)) + '</div>'; } }, { k: 'date', label: 'Date', f: function (r) { return K.ds(r.date); } }];
        if (t === 'invoice' || t === 'web') cols.push({ k: 'due', label: 'Due', f: function (r) { if (r.due) return K.ds(r.due); var tm = String((r.meta && r.meta.terms) || '').trim(); return /^(cod|cash on delivery)$/i.test(tm) ? 'On delivery' : (tm ? esc(tm) : '<span class="mut">—</span>'); } });
        if (t === 'quote') cols.push({ k: 'due', label: 'Valid to', f: function (r) { return K.ds(r.due); } });
        cols.push({ k: 'total', label: 'Total', n: 1, f: function (r) { return money(r.total); } });
        if (t === 'invoice' || t === 'web') cols.push({ k: 'balance', label: 'Balance', n: 1, f: function (r) { return r.balance > 0 ? money(r.balance) : '<span class="mut">—</span>'; } });
        if (t === 'credit') cols.push({ k: 'x', label: 'Against invoice', f: function (r) { return esc((r.meta && r.meta.invoice) || ''); } }, { k: 'y', label: 'Reason', f: function (r) { return esc((r.meta && r.meta.reason) || ''); } });
        if (t === 'receipt') cols.push({ k: 'x', label: 'For invoice', f: function (r) { return esc(r.meta.invoice || ''); } }, { k: 'y', label: 'Paid by', f: function (r) { return esc((K.method(r.meta.method) + ' ') + (r.meta.code || '')); } });
        else cols.push({ k: 'state', label: 'Status', f: function (r) { return t === 'web' ? K.badge(r.fulfil || 'awaiting_payment') + ' ' + K.badge(r.state) : K.badge(r.state); } });
        if (t === 'invoice') cols.push({ k: 'etims_status', label: 'eTIMS', f: function (r) { return r.etims_status ? K.badge(r.etims_status) : ''; } });
        host.innerHTML = '<div class="box"><div class="toolbar"><input type="search" placeholder="Search number, customer or phone" value="' + esc(salesState.q) + '" data-q><div class="chips">' + states.map(function (s) { return '<button class="chip' + (salesState.state === s[0] ? ' on' : '') + '" data-st="' + s[0] + '">' + s[1] + ' <em>' + stCount(s[0]) + '</em></button>'; }).join('') + '</div><span class="tiny tsum">' + list.length + ' ' + ({ invoice: ['invoice', 'invoices'], quote: ['quotation', 'quotations'], receipt: ['receipt', 'receipts'], credit: ['credit note', 'credit notes'], web: ['order', 'orders'] }[t] || ['item', 'items'])[list.length === 1 ? 0 : 1] + ' · ' + money(total) + (bal ? ' · ' + money(bal) + ' owed' : '') + '</span></div>' +
          K.table(cols, list, { click: 1, sortKey: salesState.sortKey, sortDir: salesState.sortDir, empty: t === 'web' ? 'No website orders yet' : 'Nothing here yet', emptySub: t === 'web' ? 'Orders placed on the website appear here, already linked to their payment.' : '' }) + '</div>';
        $('[data-q]', host).oninput = function (e) { salesState.q = e.target.value; var p = e.target.selectionStart; draw(); var n = $('[data-q]', host); n.focus(); n.setSelectionRange(p, p); };
        $$('[data-st]', host).forEach(function (b) { b.onclick = function () { salesState.state = b.dataset.st; draw(); }; });
        $$('[data-row]', host).forEach(function (tr) { tr.onclick = function () { K.openDoc(+tr.dataset.row); }; });
        K.sortable(host, salesState, draw);
      };
      draw();
    }).catch(K.fail);
  };

  /* -------- document drawer -------- */
  K.openDoc = function (id) {
    var dbx = document.querySelector('.drawer.on .db'), keep = (K._openDocId === id && dbx) ? dbx.scrollTop : 0;
    if (K._openDocId !== id || !dbx) K.drawer('Opening…', '<div class="boot" style="height:40vh"><div class="spin"></div></div>', '', true);
    K._openDocId = id;
    K.api('docs/' + id).then(function (d) {
      if (d.limited) {
        var lc = d.customer || {};
        K.drawer('Order ' + esc(d.number), '<div style="padding:14px 16px"><dl class="kv"><dt>Customer</dt><dd><b>' + esc(lc.name || '—') + '</b></dd><dt>Phone</dt><dd>' + (lc.phone ? '<a href="tel:+' + esc(K.waNum(lc.phone)) + '">' + esc(K.phone(lc.phone)) + '</a>' : '—') + '</dd><dt>Location</dt><dd>' + esc(K.place(lc) || '—') + '</dd><dt>Date</dt><dd>' + K.d(d.date) + '</dd></dl></div><div class="box"><h3>Items to install</h3><ul class="list">' + (d.lines || []).map(function (l) { return '<li><span>' + esc(l.description) + '</span><b>× ' + K.num(l.qty) + '</b></li>'; }).join('') + '</ul></div>' + (d.notes ? '<div class="box"><h3>Notes</h3><p style="white-space:pre-line">' + esc(d.notes) + '</p></div>' : ''), '', true);
        return;
      }
      setTimeout(function () { var nb = document.querySelector('.drawer .db'); if (nb && keep) nb.scrollTop = keep; }, 0);
      var c = d.customer || {}, isInv = d.type === 'invoice', isQ = d.type === 'quote', isR = d.type === 'receipt';
      var waText = encodeURIComponent('Hello ' + (c.name || '') + ', here is your ' + (isQ ? 'quotation' : isInv ? 'invoice' : d.type === 'credit' ? 'credit note' : 'receipt') + ' ' + d.number + ' from ' + K.me.settings.business + ' for ' + money(d.total) + '.' + (isInv && d.balance > 0 ? ' Balance ' + money(d.balance) + '. Pay using reference ' + d.number + ' or online here: ' + d.pay_url : ' View it here: ' + d.public_pdf));
      var wa = 'https://wa.me/' + K.waNum(c.phone) + '?text=' + waText;
      var acts = [], acc = K.can('reports') || K.can('settings'), bill = K.can('sales') && (K.can('crm') || K.can('payments') || acc), payr = K.can('payments');
      var webPending = isInv && d.source === 'web' && !(+d.paid > 0) && ['to_pack', 'packed', 'dispatched', 'delivered'].indexOf(d.fulfil) < 0;
      acts.push('<button class="btn" data-a="pdf">' + ic(I.eye) + 'View PDF</button>');
      acts.push('<button class="btn" data-a="dl">' + ic(I.dl) + 'Download PDF</button>');
      var isVoid = d.state === 'void' || d.status === 'void';
      if (!isVoid) acts.push('<button class="btn" data-a="email">' + ic(I.mail) + 'Email</button>');
      acts.push('<a class="btn" target="_blank" rel="noopener" href="' + wa + '">' + ic(I.wa) + 'WhatsApp</a>');
      if (isInv && d.balance > 0 && d.state !== 'void' && d.customer_credit > 0 && acc) acts.push('<button class="btn sun" data-a="applycredit">' + ic(I.check) + 'Apply ' + money(Math.min(d.customer_credit, d.balance)) + ' credit</button>');
      if (isInv && d.balance > 0 && d.state !== 'void' && payr) { if (K.me.mpesa_ready) acts.push('<button class="btn sun" data-a="stk">' + ic(I.phone) + 'Request M-Pesa</button>'); acts.push('<button class="btn" data-a="pay">' + ic(I.cash) + 'Record payment</button>'); }
      var qm = d.meta || {}, instQ = isQ && qm.install, open = isQ && !qm.invoice_id && d.status !== 'declined' && d.state !== 'void';
      if (instQ && open && (payr || bill)) acts.push('<button class="btn sun" data-a="deposit">' + ic(I.cash) + 'Deposit received</button>');
      if (open && bill) { acts.push('<button class="btn' + (instQ ? '' : ' sun') + '" data-a="convert">' + ic(I.check) + (instQ ? 'Balance invoice (at completion)' : 'Convert to invoice') + '</button>'); }
      if (isQ && d.quote_url) acts.push('<button class="btn" data-a="qlink">' + ic(I.ext) + 'Online quotation link</button>');
      var isC = d.type === 'credit';
      if (!isR && !isC && !isVoid && (isQ ? K.can('sales') : bill) && !(isInv && d.paid > 0 && !K.can('settings'))) acts.push('<button class="btn" data-a="edit">' + ic(I.edit) + 'Edit</button>');
      if (!isR && !isC && bill) acts.push('<button class="btn" data-a="dup">' + ic(I.copy) + 'Duplicate</button>');
      if ((isR || isC) && !isVoid && acc) acts.push('<button class="btn danger" data-a="cancelrc">' + ic(I.x) + (isR ? 'Cancel this payment' : 'Cancel credit note') + '</button>');
      if (isInv && !isVoid && acc) acts.push('<button class="btn" data-a="credit">' + ic(I.x) + 'Credit note</button>');
      if (isInv && !isVoid && acc && d.paid - d.total > 0.5) acts.push('<button class="btn" data-a="refund">' + ic(I.cash) + 'Refund ' + money(d.paid - d.total) + '</button>');
      if (isInv && !isVoid && K.can('jobs')) acts.push('<button class="btn" data-a="job">' + ic(I.truck) + (d.job_id ? 'Open installation job' : 'Book installation') + '</button>');
      if (isQ && d.status !== 'accepted' && d.status !== 'declined' && bill) acts.push('<button class="btn" data-a="decline">Mark declined</button>');
      if (isInv && !d.paid && d.state !== 'void' && bill) acts.push('<button class="btn danger" data-a="void">' + ic(I.trash) + 'Cancel invoice</button>');
      if (isInv && isVoid && bill && !(d.meta && d.meta.reissued_as)) acts.push('<button class="btn sun" data-a="reissue">' + ic(I.cash) + 'Reissue and record payment</button>');
      var fulfil = '';
      if (isInv && !isVoid && (d.source === 'web' || d.fulfil)) {
        var fs = [['to_pack', 'To pack'], ['packed', 'Packed'], ['dispatched', 'Dispatched'], ['delivered', 'Delivered']];
        fulfil = '<div class="box"><h3>Delivery</h3><p class="sub">Customers see this on their order tracking page.</p><div class="fsteps">' + fs.map(function (f) { return '<button class="chip' + (d.fulfil === f[0] ? ' on' : '') + '" data-ff="' + f[0] + '">' + f[1] + '</button>'; }).join('') + '</div></div>';
      } else if (isInv && !isVoid && d.source !== 'web' && !(d.meta && d.meta.stock_done) && bill) {
        fulfil = '<div class="notice info">' + (d.balance > 0 ? 'Not yet delivered.' : 'Paid.') + ' <button class="btn sm" data-a="deliver">Mark delivered and take out of stock</button></div>';
      }
      var dep = isInv && !isVoid ? +d.advance || 0 : 0;
      if (dep) { var full = dep >= +d.total - 0.5, got = +d.paid >= dep - 0.5; fulfil = '<div class="notice ' + (got ? 'ok' : 'info') + '">' + (full ? 'Payment in full, in advance' : (d.meta && d.meta.advance ? 'Advance due now' : 'Deposit due now (' + (+d.meta.deposit) + '%)')) + ': <b>' + money(dep) + '</b> · ' + (got ? 'received' : money(dep - (+d.paid || 0)) + ' still to come' + (full ? '' : ' before work starts')) + '</div>' + (fulfil || ''); }
      if (isInv && +d.pending > 0) fulfil = '<div class="notice info">' + money(d.pending) + ' recorded and waiting for the bank. It counts once confirmed in Payments → Waiting for bank.</div>' + (fulfil || '');
      var etims = isInv && !isVoid && !webPending ? '<div class="box"><h3>KRA eTIMS</h3>' + (d.etims_status === 'signed' ? '<p>' + K.badge('signed') + ' eTIMS number <b class="mono">' + esc(d.etims_ref) + '</b></p>' : '<p class="sub">Sign this invoice on KRA eTIMS, then type its eTIMS number here.</p><div class="toolbar"><input placeholder="eTIMS invoice number" data-et style="max-width:260px"><button class="btn" data-a="etims">Save</button></div>') + '</div>' : '';
      var cr = [];
      (d.children || []).filter(function (x) { return x.type === 'credit'; }).forEach(function (x) { cr.push('<li><span><a href="#" data-open="' + x.id + '">Credit note ' + esc(x.number) + '</a>' + (x.status === 'void' ? ' ' + K.badge('void', 'Cancelled') : '') + '</span><b class="mono"' + (x.status === 'void' ? ' style="text-decoration:line-through;opacity:.6"' : '') + '>−' + money(x.total) + '</b></li>'); });
      ((d.meta && d.meta.refunds) || []).forEach(function (x) { cr.push('<li><span>Refund paid · ' + esc(K.method(x.method)) + (x.code ? ' · <span class="mono">' + esc(x.code) + '</span>' : '') + ' · ' + K.d(x.date) + '</span><b class="mono">' + money(x.amount) + '</b></li>'); });
      ((d.meta && d.meta.credits_applied) || []).forEach(function (x) { cr.push('<li><span>Credit applied from ' + esc(x.from) + ' (overpayment) · ' + K.d(x.date) + '</span><b class="mono">' + money(x.amount) + '</b></li>'); });
      ((d.meta && d.meta.credit_moved) || []).forEach(function (x) { cr.push('<li><span>Overpayment moved to ' + esc(x.to) + ' · ' + K.d(x.date) + '</span><b class="mono">−' + money(x.amount) + '</b></li>'); });
      var credits = cr.length ? '<div class="box"><h3>Credits</h3><ul class="list">' + cr.join('') + '</ul></div>' : '';
      var pays = (d.payments || []).length ? '<div class="box"><h3>Payments</h3>' + K.table([{ k: 'received', label: 'Date', f: function (p) { return K.ds(p.received); } }, { k: 'code', label: 'Code', f: function (p) { return '<span class="mono">' + esc(p.code) + '</span>'; } }, { k: 'method', label: 'Method', f: function (p) { return esc(K.method(p.method)); } }, { k: 'receipt', label: 'Receipt', f: function (p) { return esc(p.receipt || '') + (p.status === 'void' ? ' ' + K.badge('void', 'Cancelled') : p.status === 'pending' ? ' <span class="st">Waiting for the bank</span>' : ''); } }, { k: 'amount', label: 'Amount', n: 1, f: function (p) { return p.status === 'void' ? '<s class="mut">' + money(p.amount) + '</s>' : money(p.amount); } }], d.payments, { stack: false }) + '</div>' : '';
      var links = [];
      if (d.parent) links.push('From <a href="#" data-open="' + d.parent.id + '">' + esc(d.parent.number) + '</a>');
      (d.children || []).forEach(function (ch) { links.push((ch.type === 'receipt' ? 'Receipt ' : ch.type === 'invoice' ? 'Invoice ' : '') + '<a href="#" data-open="' + ch.id + '">' + esc(ch.number) + '</a>' + (ch.type === 'receipt' ? ' ' + money(ch.total) : '') + (ch.status === 'void' ? ' (cancelled)' : (ch.type === 'receipt' && (K.can('reports') || K.can('settings')) ? ' <button class="btn sm" data-fixp="' + ch.id + '" data-fixn="' + esc(ch.number) + '" data-fixa="' + (+ch.total) + '">Correct this payment</button>' : ''))); });
      var stks = (d.stk || []).length ? '<p class="tiny">Last M-Pesa prompt: ' + esc(d.stk[0].status) + ' · ' + esc(d.stk[0].message) + '</p>' : '';
      var cxl = isVoid && d.meta && d.meta.cancel_reason ? '<div class="notice"><b>Cancelled</b>' + (d.meta.cancelled_by ? ' by ' + esc(d.meta.cancelled_by) : '') + (d.meta.cancelled_on ? ' on ' + K.d(String(d.meta.cancelled_on).slice(0, 10)) : '') + '. Reason: ' + esc(d.meta.cancel_reason) + '</div>' : '';
      if (isVoid && d.meta && d.meta.reissued_as) cxl += '<div class="notice info">Reissued as <a href="#" data-open="' + (+d.meta.reissued_id) + '">' + esc(d.meta.reissued_as) + '</a>.</div>';
      var body = cxl + '<div class="docv"><div class="dvh"><div><b>' + esc(d.number) + '</b><div>' + K.badge(d.state) + (d.source === 'web' ? ' <span class="st">Website</span>' : '') + '</div></div><div style="text-align:right"><div class="tiny">' + (isQ ? 'Valid to ' + K.d(d.due) : isInv ? 'Due ' + K.d(d.due) : K.d(d.date)) + '</div><b>' + money(isInv && d.balance > 0 && !isVoid ? d.balance : d.total) + '</b><div class="tiny">' + (isInv ? (isVoid ? 'cancelled · nothing to pay' : d.balance <= 0 ? 'paid in full' + (+d.paid > +d.total + 0.5 ? ' · ' + money(d.paid - d.total) + ' overpaid, held as customer credit' : '') : d.balance < d.total ? 'still to pay · ' + (+d.credited > 0 ? money(d.credited) + ' credited, ' + money(Math.max(0, d.total - d.balance - d.credited)) + ' paid' : money(d.total - d.balance) + ' paid') + ' of ' + money(d.total) : 'to pay') : 'total') + '</div></div></div>' +
        '<div style="padding:14px 16px"><dl class="kv"><dt>Customer</dt><dd><b>' + esc(c.name || '—') + '</b></dd><dt>Phone</dt><dd>' + esc(K.phone(c.phone)) + '</dd>' + (d.meta && d.meta.location ? '<dt>Location</dt><dd>' + esc(K.uniqParts(d.meta.location)) + '</dd>' : '') + (c.email ? '<dt>Email</dt><dd>' + esc(c.email) + '</dd>' : '') + (c.kra ? '<dt>KRA PIN</dt><dd>' + esc(c.kra) + '</dd>' : '') + '<dt>Date</dt><dd>' + K.d(d.date) + '</dd>' + (links.length ? '<dt>Linked</dt><dd>' + links.join(' · ') + '</dd>' : '') + '</dl></div>' +
        (isR ? '<dl class="kv" style="padding:0 16px 14px"><dt>Amount received</dt><dd><b>' + money(d.total) + '</b></dd><dt>Paid by</dt><dd>' + esc(K.method(d.meta && d.meta.method)) + (d.meta && d.meta.code ? ' · <span class="mono">' + esc(d.meta.code) + '</span>' : '') + '</dd><dt>For invoice</dt><dd>' + esc((d.meta && d.meta.invoice) || '—') + '</dd><dt>Balance remaining</dt><dd>' + money((d.meta && d.meta.balance) || 0) + '</dd>' + (d.meta && +d.meta.credit > 0 ? '<dt>Customer credit</dt><dd class="up">' + money(d.meta.credit) + '</dd>' : '') + '</dl>' :
        '<table><thead><tr><th>Item</th><th>Unit</th><th class="n">Qty</th><th class="n">Price</th><th class="n">Amount</th></tr></thead><tbody>' + d.lines.map(function (l) { var ia = isInv && !isVoid && acc && K.me.income_accounts ? '<div><select class="sm" data-ia="' + l.id + '" aria-label="Income account for ' + esc(l.description) + '">' + Object.keys(K.me.income_accounts).map(function (k) { return '<option value="' + k + '"' + (String(l.income_account || '4000') === k ? ' selected' : '') + '>' + esc(k + ' ' + K.me.income_accounts[k]) + '</option>'; }).join('') + '</select></div>' : ''; return '<tr><td>' + esc(l.description) + ia + '</td><td>' + esc(l.unit || '') + '</td><td class="n">' + K.num(l.qty) + '</td><td class="n">' + K.moneyx(l.price, 1) + '</td><td class="n">' + K.moneyx(l.qty * l.price, 1) + '</td></tr>'; }).join('') + '</tbody></table>') +
        '<div class="tot">' + (d.vat ? '<div><span>Excl. VAT</span><span>' + money(d.subtotal) + '</span></div><div><span>VAT</span><span>' + money(d.vat) + '</span></div>' : (d.meta && +d.meta.no_vat ? '<div><span>Subtotal</span><span>' + money(d.subtotal || d.total) + '</span></div><div><span>VAT</span><span>Exempt</span></div>' : '')) + '<div class="g"><span>Total</span><span>' + money(d.total) + '</span></div>' + (isInv && d.paid ? (d.credited > 0 ? '<div><span>Credit notes</span><span>−' + money(d.credited) + '</span></div>' : '') + (d.paid - (d.credited || 0) > 0.005 ? '<div><span>Paid</span><span>' + money(d.paid - (d.credited || 0)) + '</span></div>' : '') + '<div><b>Balance</b><b>' + money(d.balance) + '</b></div>' : '') + '</div>' + (d.notes ? '<p style="padding:0 16px 14px;white-space:pre-line" class="tiny">' + esc(d.notes) + '</p>' : '') + '</div>' +
        '<div class="actgrid">' + acts.join('') + '</div>' + stks + fulfil + pays + credits + etims;
      var dr = K.drawer(esc(isQ ? 'Quotation' : isInv ? 'Invoice' : d.type === 'credit' ? 'Credit note' : 'Receipt') + ' ' + esc(d.number), body, '', true);
      // Website order: show what the store cannot cover, so it is sourced from the supplier and delivered direct.
      if (isInv && !isVoid && d.source === 'web' && d.fulfil !== 'delivered' && K.can('purchases')) {
        K.products().then(function (ps) {
          var pm = {}; ps.forEach(function (p) { pm[p.id] = p; });
          var sh = K.expandParts(d.lines, pm).filter(function (l) { var p = pm[l.product_id]; return p && p.kind === 'product' && +l.qty > Math.max(0, +p.stock); }).map(function (l) { var p = pm[l.product_id]; return { product_id: p.id, name: p.name, qty: Math.round((+l.qty - Math.max(0, +p.stock)) * 100) / 100, unit: K.unitOf(p) }; });
          var db = document.querySelector('.drawer.on .db') || document.querySelector('.drawer .db');
          if (!sh.length || !db || K._openDocId !== id) return;
          var bx = document.createElement('div'); bx.className = 'notice'; bx.style.margin = '12px 16px';
          bx.innerHTML = '<b>Not enough in the store for this order.</b> Short: ' + esc(sh.map(function (x) { return K.num(x.qty) + ' × ' + x.name; }).join(', ')) + '. Order it from the supplier and deliver direct. <button class="btn sm sun" data-srcw style="margin-left:6px">Order from supplier</button>';
          db.insertBefore(bx, db.firstChild);
          bx.querySelector('[data-srcw]').onclick = function () { K.newPO({ lines: sh, title: 'Order from supplier: ' + esc(d.number), note: 'Items this website order needs that are not in the store. Receive them when they arrive, then pack and send the order.', done: function () { K.openDoc(d.id); } }); };
        }).catch(function () {});
      }
      if (isInv && !isVoid && (K.can('reports') || K.can('settings'))) {
        var pc = function (html) { var db = document.querySelector('.drawer.on .db') || document.querySelector('.drawer .db'); if (!db || K._openDocId !== id) return; var bx = document.createElement('div'); bx.className = 'box'; bx.style.margin = '12px 16px'; bx.innerHTML = html; db.insertBefore(bx, db.firstChild); };
        if (+d.job_id > 0) {
          K.api('jobs/' + d.job_id + '/file').then(function (f) {
            var cs = f && f.costing; if (!cs) return;
            var pr = cs.purchase_rows || [], spent = cs.actual_cost || 0;
            pc('<h3>Project costs</h3><div class="kpis"><div class="kpi"><small>Agreed price (excl. VAT)</small><b>' + money(cs.agreed) + '</b></div><div class="kpi"><small>Costs so far</small><b>' + money(spent) + '</b><span class="tiny">' + pr.length + ' supplier item' + (pr.length === 1 ? '' : 's') + '</span></div><div class="kpi"><small>Profit so far</small><b class="' + (cs.actual_profit >= 0 ? 'up' : 'down') + '">' + money(cs.actual_profit) + '</b></div><div class="kpi"><small>Margin</small><b class="' + (cs.margin_pct >= (+K.me.settings.margin_alert || 15) ? 'up' : 'down') + '">' + (Math.round(cs.margin_pct * 10) / 10) + '%</b></div></div>' +
              '<p class="tiny">Received KES ' + K.num(d.paid || 0) + ' · balance KES ' + K.num(Math.max(0, d.balance || 0)) + '. <a href="#" data-opj>Open the project</a> for every purchase, expense and labour cost.</p>' + (K.can('purchases') ? '<button class="btn sun sm" data-ordp>' + ic(I.plus) + 'Order materials for this project</button>' : ''));
            var op = document.querySelector('.drawer [data-ordp]'); if (op) op.onclick = function () { K.orderForProject({ job: d.job_id, rows: cs.compare_rows || [], label: (c.name ? c.name + ' · ' : '') + d.number, done: function () { K.openDoc(d.id); } }); };
            var oj = document.querySelector('[data-opj]'); if (oj) oj.onclick = function (e) { e.preventDefault(); K.openJob = d.job_id; K.closeDrawer(); if (location.hash === '#jobs') K.route(); else location.hash = '#jobs'; };
          }).catch(function () {});
        } else {
          pc('<h3>Project costs</h3><p class="tiny" style="margin:0">No costs recorded for this invoice yet. When ordering from a supplier, choose <b>' + esc((c.name || 'this client') + ' · ' + d.number) + '</b> under <b>For</b>, and its profit and margin appear here.</p>' + (K.can('purchases') ? '<button class="btn sun sm" data-ordp>' + ic(I.plus) + 'Order materials for this project</button>' : ''));
          var op2 = document.querySelector('.drawer [data-ordp]'); if (op2) op2.onclick = function () { K.orderForProject({ doc: d, done: function () { K.openDoc(d.id); } }); };
        }
      }
      var act = function (a, extra) {
        return K.api('docs/' + d.id + '/action', { body: Object.assign({ action: a }, extra || {}) }).then(function (r) { K.dirty = true; if (r.message) K.toast(r.message); if (r.job_id) { K.openJob = r.job_id; K.dirty = false; K.closeDrawer(); if (location.hash === '#jobs') K.route(); else location.hash = '#jobs'; } return r; });
      };
      $$('[data-open]', dr).forEach(function (a) { a.onclick = function (e) { e.preventDefault(); K.openDoc(+a.dataset.open); }; });
      // A payment typed wrong (amount, method or code): cancel that receipt and enter it again, without touching the invoice.
      $$('[data-fixp]', dr).forEach(function (b) { b.onclick = function (e) { e.preventDefault(); K.confirm('Correct payment ' + esc(b.dataset.fixn) + ' of <b>' + money(+b.dataset.fixa) + '</b>? It is cancelled and kept on record, then you enter the right amount, method and code.', 'Correct it').then(function (y) { if (!y) return; K.api('docs/' + b.dataset.fixp + '/action', { body: { action: 'status', status: 'void' } }).then(function () { K.dirty = true; return K.api('docs/' + d.id); }).then(function (fresh) { K.openDoc(d.id); K.recordPayment(fresh); }).catch(K.fail); }); }; });
      $$('[data-ia]', dr).forEach(function (sel) { sel.onchange = function () { K.api('lines/' + sel.dataset.ia + '/account', { body: { account: sel.value } }).then(function (r) { K.toast(r.message); }).catch(function (e) { K.fail(e); K.openDoc(d.id); }); }; });
      $$('[data-ff]', dr).forEach(function (b) { b.onclick = function () {
        var go = function (cf) { (b.dataset.ff === 'delivered' ? act('deliver') : act('fulfil', { fulfil: b.dataset.ff, confirm: cf ? 1 : 0 })).then(function () { K.openDoc(d.id); K.refreshBadges(); }).catch(function (e) { if (e.code === 'soko_confirm') { K.confirm(esc(e.message), 'Continue').then(function (y) { if (y) go(1); }); return; } K.fail(e); }); };
        if ((b.dataset.ff === 'dispatched' || b.dataset.ff === 'delivered') && d.balance > 0) return K.confirm(esc(d.number) + ' still has ' + money(d.balance) + ' unpaid. ' + (b.dataset.ff === 'delivered' ? 'Mark it delivered' : 'Send it out') + ' anyway?', 'Yes, continue').then(function (y) { if (y) go(); });
        go();
      }; });
      $$('[data-a]', dr).forEach(function (b) {
        b.onclick = function () {
          var a = b.dataset.a;
          if (a === 'pdf') return K.open('docs/' + d.id + '/pdf');
          if (a === 'dl') return K.open('docs/' + d.id + '/pdf?download=1');
          if (a === 'edit') return K.editDoc(d.type, d);
          if (a === 'cancelrc') return K.confirm(isR ? 'Cancel payment ' + esc(d.number) + ' of <b>' + money(d.total) + '</b>? It comes off ' + esc((d.meta && d.meta.invoice) || 'the invoice') + ' and out of the books.' : 'Cancel credit note ' + esc(d.number) + '? The invoice balance goes back up and any items it returned leave stock again.', isR ? 'Cancel payment' : 'Cancel credit note', true).then(function (y) { if (!y) return; var cx = function (cf) { act('status', { status: 'void', confirm: cf ? 1 : 0 }).then(function () { K.openDoc(d.id); K.refreshBadges(); }).catch(function (e) { if (e.code === 'soko_confirm') { K.confirm(esc(e.message), 'Cancel it anyway', true).then(function (y2) { if (y2) cx(1); }); return; } K.fail(e); }); }; cx(0); });
          if (a === 'dup') return K.confirm('Create a new ' + (d.type === 'quote' ? 'quotation' : 'invoice') + ' dated today with the same customer and items?' + (d.type === 'invoice' ? ' It counts as a sale straight away; you can edit it before sending.' : ''), 'Create copy').then(function (y) { if (!y) return; return act('duplicate').then(function (r) { if (/^#sales\/\d+/.test(location.hash)) history.replaceState(null, '', '#sales/' + r.doc.id); K.openDoc(r.doc.id); }); }).catch(K.fail);
          if (a === 'deposit') {
            var dm = K.modal('Deposit received on ' + esc(d.number), '<p class="sub">An invoice is issued for the deposit now. The deposit is held as income received in advance until the balance invoice is issued at completion.</p><div class="grid2">' + K.field('Amount received' + (d.currency === 'USD' ? ' (USD)' : ''), 'amount', d.advance || '', 'number', { min: 0 }) + K.field('Date received', 'date', K.today(), 'date') + '</div><div class="grid2">' + K.field('Paid by', 'method', 'mpesa', 'select', { options: K.withBanks([['mpesa', 'M-Pesa'], ['bank', 'Bank transfer'], ['cash', 'Cash'], ['cheque', 'Cheque'], ['', 'Not paid yet: just issue the invoice']]) }) + K.field('Transaction code', 'code', '', 'text') + '</div>' + (d.currency === 'USD' ? K.field('Rate on the day (KES per USD)', 'rate', (K.me.settings || {}).usd_rate || d.rate, 'number', { step: '0.0001' }) : ''), '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Issue deposit invoice</button>');
            var dms = $('[name=method]', dm), dmc = $('[name=code]', dm), dml = dmc && dmc.closest('.f') && $('label', dmc.closest('.f'));
            var dmlab = function () { var v = dms.value; if (dml) dml.textContent = v === 'cash' ? 'Receipt or reference (optional)' : v === 'cheque' ? 'Cheque number' : v === '' ? 'Reference (not needed)' : v === 'bank' || /^\d{4}$/.test(v) ? 'Bank reference' : 'M-Pesa transaction code'; if (dmc) { dmc.placeholder = v === 'cash' ? 'Leave blank for cash' : v === 'mpesa' ? 'e.g. TKR4H2LQ9P' : ''; dmc.disabled = v === ''; } };
            if (dms) { dms.addEventListener('change', dmlab); dmlab(); }
            $('[data-go]', dm).onclick = function () { K.api('docs/' + d.id + '/deposit', { body: K.read(dm) }).then(function (r) { K.closeModal(); K.toast(r.message); K.openDoc(r.doc.id); }).catch(K.fail); };
            return;
          }
          if (a === 'qlink') {
            var ql = K.modal('Online quotation', '<p class="sub">The customer sees the quotation, the warranty and terms, and can accept it online.</p><div class="codebox">' + esc(d.quote_url) + '</div>', (c.phone ? '<a class="btn sun" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(c.phone) + '?text=' + encodeURIComponent('Hello ' + String(c.name || '').split(' ')[0] + ', here is your quotation ' + d.number + '. You can accept it online: ' + d.quote_url) + '">' + ic(I.wa) + 'Send on WhatsApp</a>' : '') + '<button class="btn" data-cp>' + ic(I.copy) + 'Copy link</button><button class="btn" data-mx>Close</button>');
            $('[data-cp]', ql).onclick = function () { navigator.clipboard.writeText(d.quote_url).then(function () { K.toast('Link copied'); }); };
            return;
          }
          if (a === 'convert') {
            var hasAdv = d.meta && d.meta.advance;
            var m = K.modal('Convert ' + esc(d.number) + ' to an invoice', '<p>This creates an invoice for ' + money(d.total) + ' and marks the quotation accepted.</p>' + (hasAdv ? '<p class="tiny">The advance on the quotation (' + money(d.advance || 0) + ') carries over to the invoice.</p>' : K.field('Ask for a ' + K.me.settings.deposit_percent + '% deposit to start the work', 'deposit', 0, 'toggle', { hint: 'The invoice shows the deposit amount. Any payment is matched to it.' })) + K.field('Invoice date', 'date', K.today(), 'date'), '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Create invoice</button>');
            $('[data-go]', m).onclick = function () { var cf = K.read(m); K.closeModal(); act('convert', { deposit: cf.deposit, date: cf.date }).then(function (r) { K.openDoc(r.doc.id); }).catch(K.fail); };
            return;
          }
          if (a === 'email') {
            var m2 = K.modal('Email ' + esc(d.number), K.field('To', 'to', c.email || '', 'email', { ph: 'customer@example.com' }) + K.field('Message (optional)', 'message', '', 'textarea', { ph: 'Leave blank for the standard message with the PDF attached.' }), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Send</button>');
            $('[data-go]', m2).onclick = function () { var f = K.read(m2); K.closeModal(); act('email', f).catch(K.fail); };
            return;
          }
          if (a === 'stk') {
            var m3 = K.modal('Request payment by M-Pesa', (K.me.mpesa_ready ? '' : '<div class="notice">M-Pesa prompts are not switched on yet. Until then, the customer pays to your Paybill using ' + esc(d.number) + ' as the account number.</div>') + K.field('Customer M-Pesa number', 'phone', K.phone(c.phone), 'tel') + K.field('Amount', 'amount', Math.ceil(d.balance), 'number', { hint: 'You can ask for part of the balance, for example a deposit.' }), '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Send prompt</button>');
            $('[data-go]', m3).onclick = function () { var f = K.read(m3); K.closeModal(); act('stk', f).then(function (r) { K.toast(r.message, !r.ok); }).catch(K.fail); };
            return;
          }
          if (a === 'pay') return K.recordPayment(d);
          if (a === 'reissue') return K.confirm('Issue a new invoice in place of ' + esc(d.number) + ', with the same client, items and project, and record the payment on it? ' + esc(d.number) + ' stays on record as cancelled.', 'Reissue').then(function (y) { if (!y) return; act('reissue').then(function (r) { K.route(); K.openDoc(r.doc.id); K.recordPayment(r.doc); }).catch(K.fail); });
          if (a === 'void') { var vm = K.modal('Cancel ' + esc(d.number), '<p class="sub">It stays on record, marked cancelled, with the reason below. Cancelled invoices are never deleted, so the numbers run without gaps for KRA and audit.</p>' + K.field('Reason for cancelling', 'reason', '', 'text', { ph: 'e.g. Wrong customer, amount typed wrong, client changed the order' }), '<button class="btn" data-mx>Keep it</button><button class="btn danger" data-go>Cancel invoice</button>'); var vr = $('[name=reason]', vm); if (vr) vr.focus(); $('[data-go]', vm).onclick = function () { var why = (vr.value || '').trim(); if (why.length < 3) { K.toast('Say why it is being cancelled.', true); vr.focus(); return; } this.disabled = true; var bt = this; act('void', { reason: why }).then(function () { K.closeModal(); K.openDoc(d.id); K.route(); }).catch(function (e) { bt.disabled = false; K.fail(e); }); }; return; }
          if (a === 'decline') return act('status', { status: 'declined' }).then(function () { K.openDoc(d.id); }).catch(K.fail);
          if (a === 'deliver') return act('deliver').then(function () { K.openDoc(d.id); }).catch(K.fail);
          if (a === 'job') return act('job').catch(K.fail);
          if (a === 'applycredit') return K.confirm(esc(c.name) + ' has ' + money(d.customer_credit) + ' in credit from an earlier overpayment. Apply ' + money(Math.min(d.customer_credit, d.balance)) + ' of it to ' + esc(d.number) + '?', 'Apply credit').then(function (y) { if (y) act('apply_credit').then(function () { K.openDoc(d.id); K.refreshBadges(); }).catch(K.fail); });
          if (a === 'refund') {
            var have = d.paid - d.total;
            var mr = K.modal('Refund on ' + esc(d.number), '<p class="sub">Record money paid back to the customer. It clears their credit balance.</p><div class="grid2">' + K.field('Amount', 'amount', Math.round(have * 100) / 100, 'number') + K.field('Date', 'date', K.today(), 'date') + '</div><div class="grid2">' + K.field('Paid from', 'method', 'mpesa', 'select', { options: K.withBanks([['mpesa', 'M-Pesa'], ['bank', 'Bank transfer'], ['cash', 'Cash']]) }) + K.field('Transaction code (optional)', 'code', '', 'text') + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-rf>Record refund</button>');
            $('[data-rf]', mr).onclick = function () { act('refund', K.read(mr)).then(function (r) { K.closeModal(); K.toast(r.message); K.openDoc(d.id); }).catch(K.fail); };
            return;
          }
          if (a === 'credit') {
            var mc = K.modal('Credit note against ' + esc(d.number), '<p class="sub">Use a credit note to reduce what the customer owes, for example for returned goods or a discount agreed after invoicing. It lowers sales and VAT in your accounts.</p><div class="grid2">' + K.field('Amount (including VAT)', 'amount', '', 'number') + K.field('Reason', 'reason', '', 'text', { ph: 'e.g. One panel returned' }) + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-cn>Issue credit note</button>');
            var pmc = {}; (productsCache || []).forEach(function (x) { pmc[x.id] = x; }); var goods = K.expandParts(d.lines, pmc).filter(function (l) { return +l.product_id > 0 && l.kind === 'product'; });
            $('.grid2', mc).insertAdjacentHTML('afterend', K.field('Credit note date', 'date', K.today(), 'date') + (goods.length ? '<h3 style="margin-top:12px">Items coming back (optional)</h3><p class="tiny">They go back into stock at the cost they were sold at.</p>' + goods.map(function (l) { return '<div class="grid2" style="align-items:center"><span>' + esc(l.description) + ' <span class="tiny">(' + K.num(l.qty) + ' sold)</span></span><input type="number" min="0" max="' + (+l.qty) + '" step="1" placeholder="0" data-rs="' + l.product_id + '" aria-label="Quantity returned of ' + esc(l.description) + '"></div>'; }).join('') : ''));
            $('[data-cn]', mc).onclick = function () { var f = K.read(mc); f.restock = $$('[data-rs]', mc).filter(function (i) { return +i.value > 0; }).map(function (i) { return { product_id: +i.dataset.rs, qty: +i.value }; }); if (!(+f.amount > 0)) { K.toast('Enter the amount of the credit note.', true); return; } if (!String(f.reason || '').trim()) { K.toast('Give the reason, for example "One panel returned".', true); return; } act('credit', f).then(function () { K.closeModal(); K.openDoc(d.id); K.refreshBadges(); }).catch(K.fail); };
            return;
          }
          if (a === 'etims') return act('etims', { ref: $('[data-et]', dr).value }).then(function () { K.openDoc(d.id); K.refreshBadges(); }).catch(K.fail);
        };
      });
    }).catch(K.fail);
  };

  K.recordPayment = function (doc) {
    var usd = doc && doc.currency === 'USD';
    var m = K.modal('Record a payment', (doc ? '<p class="tiny">Against ' + esc(doc.number) + ', balance ' + (usd ? 'USD ' + (+doc.balance).toFixed(2) : money(doc.balance)) + '</p>' : '') +
      (usd ? '<div class="grid2">' + K.field('Amount received (USD)', 'amount', '', 'number', { step: '0.01', min: 0 }) + K.field('Rate on the day (KES per USD)', 'rate', (K.me.settings || {}).usd_rate || doc.rate, 'number', { step: '0.0001', min: 0, hint: 'Paid into the I&M USD account. A different rate from the invoice is booked as an exchange gain or loss.' }) + '</div>' : '') +
      '<div class="grid2">' + K.field('Method', 'method', (!K.me.mpesa_ready && (K.me.settings.bank || {}).paybill) ? 'mpesa_bank' : 'mpesa', 'select', { options: K.withBanks([].concat((!K.me.mpesa_ready && (K.me.settings.bank || {}).paybill) ? [] : [['mpesa', 'M-Pesa']], [['mpesa_bank', K.method('mpesa_bank')], ['bank', 'Bank transfer'], ['cash', 'Cash'], ['card', 'Card'], ['cheque', 'Cheque']])) }) + (function () { var adv = doc ? +doc.advance || 0 : 0, left = adv && (+doc.paid || 0) < adv - 0.5 ? adv - (+doc.paid || 0) : 0; if (usd) return '<div></div>'; return K.field('Amount', 'amount', doc ? Math.ceil(left || doc.balance) : '', 'number', left ? { hint: 'This is the deposit still due. Change it if the customer paid a different amount.' } : {}); })() + '</div>' +
      '<div class="grid2">' + K.field('Transaction code, cheque number or reference', 'code', '', 'text', { ph: 'e.g. TKR4H2LQ9P' }) + K.field('Date received', 'date', K.today(), 'date') + '</div>' + '<p class="tiny" data-pnote hidden>Money paid into the bank waits in "Waiting for bank" until it shows on the bank statement. The customer is told it is being confirmed, and the receipt goes out once it clears.</p>' + (doc ? '' : K.field('Paid by', 'payer', '', 'text') + K.field('Account reference given', 'account_ref', '', 'text', { hint: 'If it matches an invoice number, it is matched automatically.' })),
      '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save payment</button>');
    var msel = $('[name=method]', m), pnote = $('[data-pnote]', m);
    var pchk = function () { var v = msel.value; pnote.hidden = !(v === 'mpesa_bank' || v === 'cheque' || ((v === 'bank' || /^\d{4}$/.test(v) && v !== '1000' && v !== '1010') && !K.can('reports'))); };
    msel.addEventListener('change', pchk); pchk();
    $('[data-go]', m).onclick = function () {
      var f = K.read(m); if (doc) f.doc_id = doc.id;
      var save = function () { return K.api('payments', { body: f }).then(function (r) { K.closeModal(); if (r.pending && r.wa) { var mw = K.modal('Waiting for the bank', '<p>' + esc(r.message) + '</p><p class="tiny">You can also let the customer know on WhatsApp.</p>', '<button class="btn" data-mx>Close</button><a class="btn sun" target="_blank" rel="noopener" href="' + esc(r.wa) + '">' + ic(I.wa) + 'Send on WhatsApp</a>'); } else K.toast(r.message); if (doc) K.openDoc(doc.id); K.refreshBadges(); if (K.mod === 'payments') K.route(); }); };
      save().catch(function (e) {
        if (e && e.code === 'soko_over') { K.confirm(esc(e.message) + ' Record the full amount anyway?', 'Record anyway').then(function (y) { if (y) { f.allow_over = 1; save().catch(K.fail); } }); return; }
        K.fail(e);
      });
    };
  };

  /* -------- quotation / invoice editor -------- */
  var productsCache = null;
  K.products = function (force) { if (productsCache && !force) return Promise.resolve(productsCache); return K.api('products').then(function (p) { productsCache = p; return p; }); };
  K.editDoc = function (type, doc, forCust, onSaved) {
    var isEdit = !!(doc && doc.id);
    Promise.all([K.products(), K.api('customers'), K.docPeople ? Promise.resolve(K.docPeople) : K.api('team/doc-people').catch(function () { return []; })]).then(function (res) {
      var prods = res[0], custs = res[1]; K.docPeople = res[2];
      if (!doc && forCust) forCust = custs.filter(function (x) { return +x.id === +forCust.id; })[0] || forCust;
      var lines = doc ? doc.lines.map(function (l) { return { product_id: l.product_id, description: l.description, qty: l.qty, price: l.price, unit: l.unit || '' }; }) : [];
      var cust = doc && doc.customer ? doc.customer : (forCust || null);
      var title = (isEdit ? 'Edit ' : 'New ') + (type === 'quote' ? 'quotation' : 'invoice') + (isEdit ? ' ' + esc(doc.number) : '');
      var body = '<div class="grid2"><div class="f custpick"><label>Customer</label><input placeholder="Search by name or phone, or type a new name" data-cs autocomplete="off" value="' + esc(cust ? cust.name : '') + '"><div class="dd" hidden data-cd></div></div><div class="f"><label>Phone</label><input data-cp inputmode="tel" value="' + esc(cust ? K.phone(cust.phone) : '') + '" placeholder="07XX XXX XXX"></div></div>' +
        '<div class="grid2">' + K.field('Email', 'email', cust ? cust.email : '', 'email') + K.field('KRA PIN', 'kra', cust ? cust.kra : '', 'text') + '</div>' + K.field('Location', 'location', (doc && doc.meta && doc.meta.location) || (cust ? K.place(cust) : ''), 'text', { ph: 'e.g. Kitengela, Kajiado County', hint: (type === 'quote' ? 'Site or delivery address, shown on the quotation.' : 'Site or delivery address, shown on the invoice.') }) + '<div class="grid2">' + K.field(type === 'quote' ? 'Quotation date' : 'Invoice date', 'date', doc && doc.date ? doc.date : K.today(), 'date') + K.field(type === 'quote' ? 'Valid until' : 'Due date', 'due', doc ? doc.due : K.add(K.today(), +(type === 'quote' ? K.me.settings.quote_valid : K.me.settings.invoice_due)), 'date') + '</div>' +

        '<div class="grid2">' + K.field('Currency', 'currency', doc && doc.currency ? doc.currency : 'KES', 'select', { options: [['KES', 'Kenya shillings (KES)'], ['USD', 'US dollars (USD)']], hint: 'USD documents show the I&M USD account and SWIFT code.' }) + '<div data-ratebox' + (doc && doc.currency === 'USD' ? '' : ' hidden') + '>' + K.field('Rate (KES per USD)', 'rate', doc && doc.currency === 'USD' ? doc.rate : ((K.me.settings || {}).usd_rate || ''), 'number', { step: '0.0001', min: 0, hint: 'Used for the accounts. Prices below are in USD.' }) + '</div></div>' +
        '<div class="scroll"><table class="lines"><thead><tr><th>Item</th><th class="n">Qty</th><th class="n">Unit price</th><th class="n">Amount</th><th></th></tr></thead><tbody data-ls></tbody></table></div><datalist id="doc-units">' + ['Pcs', 'Sheets', 'Metres', 'Rolls', 'Sets', 'Pairs', 'Lot', 'Days', 'Trips', 'Hours'].map(function (u) { return '<option value="' + u + '">'; }).join('') + '</datalist>' +
        '<div class="pickrow"><div class="custpick"><input placeholder="Add a product: type to search" data-ps autocomplete="off"><div class="dd" hidden data-pd></div></div><button class="btn" data-addpk>' + ic(I.plus) + 'Package</button><button class="btn" data-addc>' + ic(I.plus) + 'Custom line</button><button class="btn" data-addi>' + ic(I.plus) + 'Installation</button><button class="btn" data-addt>' + ic(I.plus) + 'Transport</button>' + (K.canProducts() ? '<button class="btn ghost" data-savepk title="Save the products on this quotation as a package you can quote again">Save items as a package</button>' : '') + '</div>' +
        (function () {
          var pm = (doc && doc.meta) || {}, st = K.me.settings || {}, off = K.can('reports'), adv = pm.advance || {};
          var open = pm.project_type || pm.requirements || pm.site_condition || adv.value || pm.terms || pm.warranty || pm.kva;
          var people = (K.docPeople || []).map(function (p) { return [p.id, p.name]; });
          var pb = pm.prepared_by || '';
          return '<details class="projbox"' + (open ? ' open' : '') + '><summary>Project, deposit and terms</summary><div class="grid3">' +
            K.field('Project type', 'project_type', pm.project_type || '', 'text', { ph: 'e.g. Solar backup, CCTV, Starlink' }) + K.field('Requirements', 'requirements', pm.requirements || '', 'text', { ph: 'e.g. 5 kW backup for the whole house' }) + K.field('Site condition', 'site_condition', pm.site_condition || '', 'text', { ph: 'Pick or type', list: 'site-conds', hint: 'Pick from the list or type your own.' }) + '</div><datalist id="site-conds">' + ['New site, iron sheet roof', 'New site, tiled roof', 'New site, concrete slab roof', 'New site, ground mount', 'Existing system, upgrade', 'Existing system, repair or replacement', 'Off-grid site, no KPLC'].map(function (x) { return '<option value="' + x + '">'; }).join('') + '</datalist>' +
            '<div class="grid3">' + K.field('System size (kVA)', 'kva', pm.kva || '', 'number', { step: '0.1', min: 0, hint: 'Used to set the workmanship warranty.' }) + K.field('Needs installation', 'install', pm.install === undefined ? (pm.kva || (pm.advance && pm.advance.value) ? 1 : 0) : pm.install, 'toggle', { hint: 'When the customer accepts, a job and a deposit request are created.' }) + (function () { var tiers = (st.warranty_tiers || []).map(function (t) { return t.label; }), cur = pm.workmanship || 'auto', opts2 = [['auto', 'From the system size']].concat(['1 month', '3 months', '6 months', '1 year', '2 years', '5 years'].concat(tiers).filter(function (x, i, a) { return a.indexOf(x) === i; }).map(function (x) { return [x, x]; })).concat([['none', 'None']]); if (cur !== 'auto' && cur !== 'none' && !opts2.some(function (o) { return o[0] === cur; })) opts2.push([cur, cur]); return K.field('Workmanship warranty', 'workmanship', cur, 'select', { options: opts2, hint: 'Printed on the documents, the installation page and the warranty card.' }); })() + '</div>' +
            '<div class="grid3">' + K.field('Deposit', 'advance_type', adv.type || '', 'select', { options: [['', 'Standard deposit (' + (+st.deposit_percent || 60) + '%)'], ['percent', 'Other percentage'], ['amount', 'Fixed amount']] }) + K.field('Deposit % or amount', 'advance', adv.value || '', 'number') +
            (people.length ? K.field('Prepared by', 'prepared_by', people.some(function (p) { return +p[0] === +pb; }) ? pb : '', 'select', { options: [['', 'Company only (no name)']].concat(people) }) : '<div class="f"><label>Prepared by</label><p class="tiny">Add the names allowed on documents in Settings.</p></div>') + '</div>' +
            '<div class="grid2">' + K.field('Payment terms', 'terms', pm.terms || '', 'text', { ph: /^\s*cod\s*$/i.test(st.payment_terms || 'COD') ? 'Cash on delivery' : st.payment_terms, hint: off ? '' : 'Only the owner, manager or accountant can give terms other than cash on delivery.' }) +
            (off ? K.field('Product warranties (leave empty to use each product\'s own)', 'warranty', pm.warranty || '', 'text', { ph: 'Built from the items on the document' }) : '<div class="f"><label>Product warranties</label><p class="tiny">Built from the items on the document. The owner, manager or accountant can change it.</p></div>') + '</div></details>';
        })() +
        (+K.me.settings.vat_registered ? K.field('VAT', 'vat_mode', doc && doc.meta && +doc.meta.no_vat ? 'none' : 'vat', 'select', { options: [['vat', 'Standard rated (' + (+K.me.settings.vat_rate || 16) + '%)'], ['none', 'Exempt']], hint: 'Exempt: no VAT is charged on any item. The ' + (type === 'quote' ? 'quotation' : 'invoice') + ' shows VAT as exempt.' }) : '') +
        K.field('Notes on the ' + (type === 'quote' ? 'quotation' : 'invoice'), 'notes', doc ? doc.notes : '', 'textarea', { ph: 'Scope, delivery terms' }) +
        '<div class="totbar"><span class="tiny" data-vat></span><span>Total <b data-tot>' + money(0) + '</b></span></div>';
      var m = K.modal(title, body, '<button class="btn" data-mx>Cancel</button><button class="btn" data-save="0">' + (type === 'quote' && !isEdit ? 'Save as draft' : 'Save') + '</button><button class="btn sun" data-save="1">Save and email</button>', true);
      // The valid-until or due date follows the document date: quotations 7 days, invoices 3 days (Settings), unless changed by hand.
      (function () { var dt = $('[name=date]', m), du = $('[name=due]', m), days = +(type === 'quote' ? K.me.settings.quote_valid : K.me.settings.invoice_due) || (type === 'quote' ? 7 : 3), own = isEdit;
        if (!dt || !du) return; du.addEventListener('input', function () { own = true; }); dt.addEventListener('change', function () { if (!own && dt.value) du.value = K.add(dt.value, days); }); })();
      var csel = $('[name=currency]', m), rbox = $('[data-ratebox]', m);
      if (csel && rbox) csel.addEventListener('change', function () { rbox.hidden = csel.value !== 'USD'; });
      if (type === 'invoice' && !K.can('reports')) { var ddue = $('[name=due]', m); if (ddue) { ddue.readOnly = true; ddue.title = 'The owner, manager or accountant sets due dates.'; } }
      var ls = $('[data-ls]', m);
      var draw = function () {
        ls.innerHTML = lines.length ? lines.map(function (l, i) { return '<tr><td class="d"><input value="' + esc(l.description) + '" data-ld="' + i + '" placeholder="Item description" aria-label="Item">' + (+l.product_id ? '' : '<div class="lnx"><input list="doc-units" value="' + esc(l.unit || '') + '" data-lu="' + i + '" placeholder="Unit (pcs, sheets, metres)" aria-label="Unit"><label><input type="checkbox" data-lsv="' + i + '"' + (l.save ? ' checked' : '') + '> Save to products for next time</label></div>') + '</td><td class="q"><input type="number" min="0" step="any" value="' + l.qty + '" data-lq="' + i + '" aria-label="Quantity" placeholder="Qty"></td><td class="p"><input type="number" min="0" step="any" value="' + l.price + '" data-lp="' + i + '" aria-label="Unit price" placeholder="Price"></td><td class="a" data-la="' + i + '">' + K.moneyx(l.qty * l.price, 1) + '</td><td><button class="btn ghost sm" data-lx="' + i + '" aria-label="Remove">' + ic(I.x) + '</button></td></tr>'; }).join('') : '<tr><td colspan="5" class="tiny" style="padding:16px">Add products below. Prices fill in from your catalogue and can be changed.</td></tr>';
        sum();
      };
      var sum = function () {
        var t = lines.reduce(function (a, l) { return a + l.qty * l.price; }, 0), r = +K.me.settings.vat_rate;
        $('[data-tot]', m).textContent = money(t);
        var cv = $('[name=vat_mode]', m), novat = cv && cv.value === 'none';
        $('[data-vat]', m).textContent = +K.me.settings.vat_registered ? (novat ? 'VAT exempt' : 'Includes VAT ' + money(t * r / (100 + r))) : '';
        lines.forEach(function (l, i) { var a = $('[data-la="' + i + '"]', m); if (a) a.textContent = K.moneyx(l.qty * l.price, 1); });
      };
      ls.addEventListener('input', function (e) {
        var x = e.target, i;
        if ((i = x.dataset.ld) != null) lines[i].description = x.value;
        if ((i = x.dataset.lq) != null) lines[i].qty = +x.value || 0;
        if ((i = x.dataset.lp) != null) lines[i].price = +x.value || 0;
        if ((i = x.dataset.lu) != null) lines[i].unit = x.value;
        if ((i = x.dataset.lsv) != null) lines[i].save = x.checked ? 1 : 0;
        sum();
      });
      ls.addEventListener('change', function (e) { var i = e.target.dataset.lsv; if (i != null) lines[i].save = e.target.checked ? 1 : 0; });
      ls.addEventListener('click', function (e) { var b = e.target.closest('[data-lx]'); if (b) { lines.splice(+b.dataset.lx, 1); draw(); } });
      var ps = $('[data-ps]', m), pd = $('[data-pd]', m);
      var pdraw = function () {
        var q = ps.value.toLowerCase(), list = prods.filter(function (p) { return !q || (p.name + ' ' + p.sku + ' ' + p.cat_name).toLowerCase().indexOf(q) > -1; }).slice(0, 12);
        pd.innerHTML = list.map(function (p) { return '<button type="button" data-pp="' + p.id + '"><span>' + esc(p.name) + '<br><small>' + esc(p.sku) + ' · ' + (p.kind === 'product' ? K.num(p.stock) + ' in stock' : p.kind === 'package' ? 'package of ' + (p.parts || []).length + ' items' : 'service') + '</small></span><b>' + money(p.price) + '</b></button>'; }).join('') || '<div class="tiny" style="padding:10px">No match. Use a custom line.</div>';
        pd.hidden = false;
      };
      ps.addEventListener('focus', pdraw); ps.addEventListener('input', pdraw);
      ps.addEventListener('blur', function () { setTimeout(function () { pd.hidden = true; }, 200); });
      pd.addEventListener('mousedown', function (e) {
        var b = e.target.closest('[data-pp]'); if (!b) return; e.preventDefault();
        var p = prods.filter(function (x) { return +x.id === +b.dataset.pp; })[0];
        var ex = lines.filter(function (l) { return +l.product_id === +p.id; })[0];
        if (ex) ex.qty++; else lines.push({ product_id: p.id, description: p.name, qty: 1, price: p.price });
        ps.value = ''; pd.hidden = true; draw();
      });
      // Packages: pick a ready system; transport is a separate line, free within the delivery area.
      $('[data-addpk]', m).onclick = function () {
        var packs = prods.filter(function (p) { return p.kind === 'package'; });
        if (!packs.length) { K.toast('No packages yet. Create them under Packages.', true); return; }
        var pm = K.modal('Add a package', '<div class="pkpick">' + packs.map(function (p) { return '<button type="button" class="pkrow" data-pkp="' + p.id + '"><span><b>' + esc(p.name) + '</b><small>' + esc((p.parts || []).map(function (x) { return K.num(x.qty) + ' × ' + x.name; }).join(', ')) + '</small></span><b>' + money(p.offer ? p.offer.price : p.price) + '</b></button>'; }).join('') + '</div>', '<button class="btn" data-mx>Close</button>');
        $$('[data-pkp]', pm).forEach(function (b) { b.onclick = function () {
          var p = packs.filter(function (x) { return +x.id === +b.dataset.pkp; })[0];
          lines.push({ product_id: p.id, description: p.name, qty: 1, price: p.offer ? p.offer.price : p.price });
          K.closeModal(); draw();
        }; });
      };
      $('[data-addt]', m).onclick = function () {
        var loc = $('[name=location]', m).value || '', hasPack = lines.some(function (l) { var p = prods.filter(function (x) { return +x.id === +l.product_id; })[0]; return p && p.kind === 'package'; });
        var freeNbo = hasPack && /nairobi/i.test(loc); // packages include delivery within Nairobi
        lines.push({ product_id: 0, description: 'Transport to site' + (loc ? ' (' + loc + ')' : '') + (freeNbo ? ': free within Nairobi' : ''), qty: 1, price: 0, unit: 'Trips' }); draw();
        if (freeNbo) return; var pr = $$('[data-lp]', m).pop(); if (pr) { pr.focus(); pr.select(); } };
      var spk = $('[data-savepk]', m); if (spk) spk.onclick = function () {
        var parts = [], seen = {};
        lines.forEach(function (l) { var p = prods.filter(function (x) { return +x.id === +l.product_id; })[0]; if (!p || p.kind === 'service') return;
          if (p.kind === 'package') (p.parts || []).forEach(function (pt) { seen[pt.product_id] = (seen[pt.product_id] || 0) + pt.qty * l.qty; });
          else seen[p.id] = (seen[p.id] || 0) + +l.qty; });
        Object.keys(seen).forEach(function (k) { parts.push({ product_id: +k, qty: seen[k] }); });
        if (!parts.length) { K.toast('Add products from the list first. Typed lines and services are not saved into a package.', true); return; }
        var tot = lines.reduce(function (a, l) { var p = prods.filter(function (x) { return +x.id === +l.product_id; })[0]; return a + (p && p.kind !== 'service' ? l.qty * l.price : 0); }, 0);
        K.editProduct(0, 'package', { name: ($('[name=requirements]', m) && $('[name=requirements]', m).value) || '', price: Math.round(tot), parts: parts, visible: 0, cat: (K.cats.filter(function (c) { return /kit|package/i.test(c.name + c.id); })[0] || K.cats[0] || {}).id }, function () { K.products(true).then(function (ps) { prods = ps; K.toast('Package saved. It is under Packages, ready to quote.'); }); });
      };
      $('[data-addc]', m).onclick = function () { lines.push({ product_id: 0, description: '', qty: 1, price: 0 }); draw(); var l = $$('[data-ld]', m).pop(); if (l) l.focus(); };
      $('[data-addi]', m).onclick = function () {
        var fee = lines.reduce(function (a, l) { var p = prods.filter(function (x) { return +x.id === +l.product_id; })[0]; return a + (p ? (p.install_fee || 0) * l.qty : 0); }, 0);
        lines.push({ product_id: 0, description: 'Installation and commissioning', qty: 1, price: fee || 21000 }); draw();
      };
      var cs = $('[data-cs]', m), cd = $('[data-cd]', m);
      var cdraw = function () {
        var q = cs.value.toLowerCase(), list = custs.filter(function (c) { return K.qmatch(q, c.name + ' ' + (c.email || '') + ' ' + c.phone, c.phone); }).slice(0, 8);
        cd.innerHTML = list.map(function (c) { return '<button type="button" data-cc="' + c.id + '"><span>' + esc(c.name) + '<br><small>' + esc([K.phone(c.phone), c.county].filter(Boolean).join(' · ')) + '</small></span>' + (c.owes > 0 ? '<small>owes ' + money(c.owes) + '</small>' : '') + '</button>'; }).join('') + (q && !custs.some(function (c) { return String(c.name).toLowerCase() === q.trim(); }) ? '<button type="button" data-cnew><span>New customer: <b>' + esc(cs.value) + '</b></span></button>' : '');
        cd.hidden = !cd.innerHTML;
      };
      cs.addEventListener('focus', function () { if (!cust) cdraw(); }); cs.addEventListener('input', function () { cust = null; cdraw(); });
      cs.addEventListener('blur', function () { setTimeout(function () { cd.hidden = true; }, 200); });
      cd.addEventListener('mousedown', function (e) {
        var b = e.target.closest('[data-cc]'); e.preventDefault();
        if (b) { cust = custs.filter(function (c) { return +c.id === +b.dataset.cc; })[0]; cs.value = cust.name; $('[data-cp]', m).value = K.phone(cust.phone); $('[name=email]', m).value = cust.email || ''; $('[name=kra]', m).value = cust.kra || ''; var lo = $('[name=location]', m); if (lo && !lo.value) lo.value = K.place(cust); }
        cd.hidden = true;
      });
      draw();
      var cvt = $('[name=vat_mode]', m); if (cvt) cvt.addEventListener('change', sum);
      $$('[data-save]', m).forEach(function (b) {
        b.onclick = function () {
          var f = K.read(m), lns = lines.filter(function (l) { return l.description && l.qty > 0; });
          if (!cs.value.trim()) { K.toast('Choose or type a customer.', true); cs.focus(); return; }
          if (!lns.length) { K.toast('Add at least one item.', true); return; }
          var payload = { type: type, lines: lns, date: f.date, due: f.due, notes: f.notes, send: +b.dataset.save, currency: f.currency || 'KES', rate: f.currency === 'USD' ? +f.rate || 0 : 1, project: { location: f.location || '', project_type: f.project_type || '', requirements: f.requirements || '', site_condition: f.site_condition || '', terms: f.terms || '', advance_type: f.advance_type || '', advance: f.advance || '', kva: f.kva || 0, install: f.install ? 1 : 0, workmanship: f.workmanship || 'auto' } };
          if (K.can('reports')) payload.project.warranty = f.warranty || '';
          if (f.prepared_by !== undefined) payload.project.prepared_by = f.prepared_by || 0;
          if ($('[name=vat_mode]', m)) payload.project.no_vat = $('[name=vat_mode]', m).value === 'none' ? 1 : 0;
            if (isEdit && doc.updated) payload.updated = doc.updated;
            if (f.due && f.date && f.due < f.date) { K.toast((type === 'quote' ? 'The valid-until date' : 'The due date') + ' cannot be before the ' + (type === 'quote' ? 'quotation' : 'invoice') + ' date.', true); return; } if (type === 'quote' && !isEdit && !+b.dataset.save) payload.status = 'draft';
          if (cust && +cust.id && cs.value.trim() === String(cust.name || '').trim()) { payload.customer_id = +cust.id; }
          else payload.customer = { name: cs.value.trim(), phone: $('[data-cp]', m).value, email: f.email, kra: f.kra, type: f.kra ? 'Business' : 'Home' };
          if (cust && +cust.id && (f.email !== (cust.email || '') || f.kra !== (cust.kra || ''))) K.api('customers/' + cust.id, { body: { email: f.email, kra: f.kra } });
          b.disabled = true;
          K.api(isEdit ? 'docs/' + doc.id : 'docs', { body: payload }).then(function (r) {
            if (lns.some(function (l) { return l.save; })) K.products(true);
            K.closeModal(); if (onSaved) onSaved(r); var mt = (isEdit ? 'Saved ' : 'Created ') + r.number; if (r._mail === 'sent') K.toast(mt + ' and emailed to ' + r.customer.email + '.'); else if (r._mail === 'noemail') K.toast(mt + '. Not emailed: add the customer\'s email address, or share it by WhatsApp.', true); else if (r._mail === 'failed') K.toast(mt + '. The email could not be sent; it stays as a draft. Share it by WhatsApp instead.', true); else K.toast(mt + '.');
            salesState.tab = type; if (K.mod === 'sales') K.route(); K.openDoc(r.id);
          }).catch(function (e) { b.disabled = false; K.fail(e); });
        };
      });
    }).catch(K.fail);
  };

  /* ================================================================ PAYMENTS */
  var payState = { f: '', q: '' };
  K.V.payments = function (v) {
    Promise.all([K.api('payments'), K.api('docs?type=invoice')]).then(function (res) {
      var rows = res[0], open = res[1].filter(function (d) { return d.balance > 0 && d.state !== 'void'; });
      var mon = K.today().slice(0, 7), month = rows.filter(function (p) { return p.status !== 'void' && String(p.received).slice(0, 7) === mon; });
      var un = rows.filter(function (p) { return p.status === 'unmatched'; });
      var mp = K.me.settings.mpesa || {};
      v.innerHTML = K.head('Payments', 'Every payment received, by any method, matched to the right invoice by its reference.', (K.me.mpesa_ready && K.can('reports') ? '<label class="btn" title="Statement downloaded from the M-Pesa business portal">' + ic(I.up || I.plus) + 'Import M-Pesa statement<input type="file" accept=".csv,text/csv" hidden data-stmt></label>' : '') + '<button class="btn sun" data-rec>' + ic(I.plus) + 'Record a payment</button>') +
        (K.me.mpesa_ready ? '' : ((K.me.settings.bank || {}).paybill ? '<div class="notice">Customers pay to Paybill ' + esc(K.me.settings.bank.paybill) + ' (account ' + esc(K.me.settings.bank.paybill_account || '') + '), which goes to ' + esc(K.me.settings.bank.name || 'the bank') + '. Record each payment with its M-Pesa code; it shows under "Waiting for bank" until ' + (K.can('reports') ? 'you confirm it or match it from the bank statement' : 'the office confirms it from the bank statement') + '. Once your own M-Pesa (Daraja) is set up in <a href="#settings/payments">Settings</a>, payments match to invoices on their own.</div>' : '<div class="notice">M-Pesa prompts at checkout are not switched on yet. Payments still match to invoices on their own when you forward M-Pesa SMS or import your statement (<a href="#settings/payments">set up in Settings</a>). You can also record any payment here with its reference.</div>')) +
        '<div class="kpis"><div class="kpi link" data-go="#reports" data-set=\'{"rep": {"type": "payments", "p": "month"}}\'><small>Received this month</small><b>' + money(month.reduce(function (a, p) { return a + p.amount; }, 0)) + '</b><i class="mut">' + month.length + ' payments</i></div>' +
        '<div class="kpi link" data-go="#payments" data-set=\'{"pay": {"f": "matched", "q": ""}}\'><small>Matched</small><b>' + (rows.length ? Math.round(rows.filter(function (p) { return p.status === 'matched'; }).length / rows.length * 100) : 0) + '%</b><i class="mut">by invoice number</i></div>' +
        '<div class="kpi link" data-go="#payments" data-set=\'{"pay": {"f": "unmatched", "q": ""}}\'><small>Waiting to match</small><b>' + un.length + '</b><i class="' + (un.length ? 'down' : 'up') + '">' + (un.length ? money(un.reduce(function (a, p) { return a + p.amount; }, 0)) : 'all matched') + '</i></div>' +
        (function () { var own = K.me.mpesa_ready && (mp.type === 'till' ? mp.till : mp.shortcode), bk = K.me.settings.bank || {}; return '<div class="kpi link" data-go="#settings/payments"><small>' + (own ? (mp.type === 'till' ? 'Till number' : 'Paybill') : 'Customers pay to') + '</small><b>' + esc(own || (bk.paybill ? 'Paybill ' + bk.paybill : 'Not set')) + '</b><i class="mut">' + (own ? (mp.type === 'till' ? 'Customers pay to this Till' : 'Account number = invoice number') : (bk.paybill ? 'Account ' + esc(bk.paybill_account || '') + ' (' + esc(bk.name || 'bank') + ')' : 'Add it in Settings → Payments')) + '</i></div>'; })() + '</div>' +
        (function () {
          var wt = rows.filter(function (p) { return p.status === 'pending'; }), off = K.can('reports');
          var w = wt.length ? '<div class="box"><h3>Waiting for the bank</h3><p class="sub">Paid into the bank by M-Pesa Paybill, cheque or transfer. Each counts once it shows on the bank statement' + (off ? '. Import the statement below, or confirm here.' : '. The office confirms them.') + '</p>' + K.table([
            { k: 'received', label: 'Recorded', f: function (p) { return K.ds(p.received); } },
            { k: 'code', label: 'Code / cheque', f: function (p) { return '<b class="mono">' + esc(p.code) + '</b><div class="tiny">' + esc(K.method(p.method)) + '</div>'; } },
            { k: 'payer', label: 'From', f: function (p) { return esc(p.payer || '—') + (p.invoice ? '<div class="tiny">for ' + esc(p.invoice) + '</div>' : ''); } },
            { k: 'amount', label: 'Amount', n: 1, f: function (p) { return money(p.amount); } },
            { k: 'id', label: '', f: function (p) { return off ? '<div class="acts"><button class="btn sm pri" data-wc="' + p.id + '">Confirm</button><button class="btn sm" data-wb="' + p.id + '">Not received</button></div>' : '<span class="st">Waiting</span>'; } }
          ], wt, { stack: false }) + '</div>' : '';
          var bk = off ? '<div class="box" data-bankbox2><h3>Bank statement</h3><p class="sub">Upload the statement CSV from internet banking. Each line is matched to what is already recorded; you confirm with one click.</p><div class="toolbar"><select data-bacc style="max-width:220px">' + K.withBanks([['1020', 'Bank']]).filter(function (o, i, a) { return a.map(function (x) { return String(x[0]); }).indexOf(String(o[0])) === i; }).map(function (o) { return '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>'; }).join('') + '</select><label class="btn">' + ic(I.up || I.plus) + 'Upload statement<input type="file" accept=".csv,text/csv" hidden data-bfile></label></div><div data-blines><p class="tiny">Loading…</p></div></div>' : '';
          return w + bk;
        })() +
        '<div class="box"><div class="toolbar"><input type="search" placeholder="Search code, name or phone" data-q value="' + esc(payState.q) + '"><div class="chips"><button class="chip' + (!payState.f ? ' on' : '') + '" data-f="">All <em>' + rows.length + '</em></button><button class="chip' + (payState.f === 'unmatched' ? ' on' : '') + '" data-f="unmatched">Unmatched <em>' + rows.filter(function (p) { return p.status === 'unmatched'; }).length + '</em></button><button class="chip' + (payState.f === 'matched' ? ' on' : '') + '" data-f="matched">Matched <em>' + rows.filter(function (p) { return p.status === 'matched'; }).length + '</em></button></div></div><div data-t></div></div>';
      var draw = function () {
        var list = rows.filter(function (p) { return (!payState.f || (payState.f === 'matched' ? p.status === 'matched' : p.status === 'unmatched')) && K.qmatch(payState.q, p.code + ' ' + p.payer + ' ' + p.phone + ' ' + p.account_ref, p.phone); });
        $('[data-t]', v).innerHTML = K.table([
          { k: 'received', label: 'Received', f: function (p) { return K.ds(p.received) + ' <span class="tiny">' + K.t(p.received) + '</span>'; } },
          { k: 'code', label: 'Code', f: function (p) { return '<b class="mono">' + esc(p.code) + '</b>'; } },
          { k: 'payer', label: 'From', f: function (p) { return esc(p.payer || '—') + '<div class="tiny">' + esc(K.phone(p.phone)) + '</div>'; } },
          { k: 'method', label: 'Method', f: function (p) { return esc(K.method(p.method)); } },
          { k: 'account_ref', label: 'Reference given', f: function (p) { return '<span class="mono">' + esc(p.account_ref) + '</span>'; } },
          { k: 'amount', label: 'Amount', n: 1, f: function (p) { return money(p.amount); } },
          { k: 'status', label: 'Matched to', f: function (p) { if (p.status === 'void') return K.badge('void', 'Cancelled'); if (p.status === 'pending') return '<span class="st">Waiting for the bank</span>' + (p.invoice ? '<div class="tiny">' + esc(p.invoice) + '</div>' : ''); return p.status === 'matched' ? K.badge('matched', esc(p.invoice)) + (p.receipt ? '<div class="tiny">' + esc(p.receipt) + '</div>' : '') : '<div style="display:flex;gap:6px;align-items:center">' + K.badge('unmatched') + '<select data-m="' + p.id + '" style="width:auto;min-height:32px;font-size:13px"><option value="">Match to…</option>' + open.map(function (o) { return '<option value="' + o.id + '">' + esc(o.number) + ' · ' + esc(o.customer_name) + ' · ' + money(o.balance) + '</option>'; }).join('') + '</select></div>'; } }
        ], list.slice(0, payState.n || 50), { empty: 'No payments yet', emptySub: 'Confirmed and recorded payments appear here.' }) + (list.length > (payState.n || 50) ? '<div class="toolbar" style="justify-content:center"><button class="btn" data-more>Show more (' + (list.length - (payState.n || 50)) + ' older)</button></div>' : '');
        var mo = $('[data-more]', v); if (mo) mo.onclick = function () { payState.n = (payState.n || 50) + 50; draw(); };
        $$('[data-m]', v).forEach(function (s) { s.onchange = function () { if (!s.value) return; var lab = s.options[s.selectedIndex].text; var pr = rows.filter(function (x) { return x.id == s.dataset.m; })[0]; K.confirm('Match ' + (pr ? '<b>' + money(pr.amount) + '</b> (' + esc(pr.code) + ')' : 'this payment') + ' to <b>' + esc(lab) + '</b>? A receipt will be issued to the customer.', 'Match and issue receipt').then(function (y) { if (!y) { s.value = ''; return; } var doMatch = function (over) { K.api('payments/' + s.dataset.m + '/match', { body: { doc_id: +s.value, allow_over: over ? 1 : 0 } }).then(function (r) { K.toast(r.message); K.refreshBadges(); K.route(); }).catch(function (e) { if (e.code === 'soko_over') { K.confirm(esc(e.message), 'Match and keep as credit').then(function (y2) { if (y2) doMatch(1); else s.value = ''; }); return; } s.value = ''; K.fail(e); }); }; doMatch(0); }); }; });
      };
      draw();
      $('[data-q]', v).oninput = function (e) { payState.q = e.target.value; draw(); };
      $$('[data-f]', v).forEach(function (b) { b.onclick = function () { payState.f = b.dataset.f; $$('[data-f]', v).forEach(function (x) { x.classList.toggle('on', x === b); }); draw(); }; });
      var st = $('[data-stmt]', v); if (st) st.onchange = function () { var f = st.files[0]; if (!f) return; var fd = new FormData(); fd.append('file', f); K.toast('Reading statement…'); fetch(DESK.api + 'payments/statement', { method: 'POST', body: fd, headers: { 'X-WP-Nonce': DESK.nonce }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { K.toast(r.message, !r.ok); if (r.ok) K.V.payments(v); K.refreshBadges(); }).catch(K.fail); };
      $('[data-rec]', v).onclick = function () { K.recordPayment(null); };
      $$('[data-wc]', v).forEach(function (b) { b.onclick = function () {
        var p = rows.filter(function (x) { return x.id == b.dataset.wc; })[0];
        var mc = K.modal('Confirm ' + esc(p.code), '<p>' + money(p.amount) + (p.invoice ? ' for ' + esc(p.invoice) : '') + ' has reached the bank. The receipt goes to the customer.</p>' + K.field(p.method === 'cheque' ? 'Date the cheque cleared' : 'Date it reached the bank', 'date', K.today(), 'date'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Confirm</button>');
        $('[data-go]', mc).onclick = function () { K.api('payments/' + p.id + '/confirm', { body: K.read(mc) }).then(function (r) { K.closeModal(); K.toast(r.message); K.refreshBadges(); K.route(); }).catch(K.fail); };
      }; });
      $$('[data-wb]', v).forEach(function (b) { b.onclick = function () {
        var p = rows.filter(function (x) { return x.id == b.dataset.wb; })[0];
        var mb = K.modal('Not received: ' + esc(p.code), '<p>' + money(p.amount) + ' comes off the record. The invoice balance stays open.</p>' + K.field('Reason', 'reason', '', 'text', { ph: 'e.g. Cheque bounced, or not on the statement after 5 days' }), '<button class="btn" data-mx>Cancel</button><button class="btn danger" data-go>Mark not received</button>');
        $('[data-go]', mb).onclick = function () { K.api('payments/' + p.id + '/bounce', { body: K.read(mb) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
      }; });
      var bbox = $('[data-bankbox2]', v);
      if (bbox) {
        var bacc = $('[data-bacc]', bbox), bl = $('[data-blines]', bbox);
        var loadB = function () {
          K.api('bank/lines?account=' + encodeURIComponent(bacc.value)).then(function (ls) {
            if (!ls.length) { bl.innerHTML = '<p class="tiny">No statement lines waiting.</p>'; return; }
            bl.innerHTML = K.table([
              { k: 'date', label: 'Date', f: function (l) { return K.ds(l.date); } },
              { k: 'description', label: 'Statement says', f: function (l) { return esc(l.description); } },
              { k: 'amount', label: 'Amount', n: 1, f: function (l) { return '<span class="' + (l.amount < 0 ? 'down' : 'up') + '">' + money(l.amount) + '</span>'; } },
              { k: 'id', label: 'What it is', f: function (l) { return '<div style="display:flex;gap:6px;align-items:center"><select data-bo="' + l.id + '" style="min-width:200px">' + l.options.map(function (o, i) { return '<option value="' + i + '">' + esc(o.label) + '</option>'; }).join('') + '<option value="ignore">Leave it out</option></select><button class="btn sm pri" data-bgo="' + l.id + '">Apply</button></div>'; } }
            ], ls, { stack: false });
            $$('[data-bgo]', bl).forEach(function (b) { b.onclick = function () {
              var l = ls.filter(function (x) { return x.id == b.dataset.bgo; })[0], sel = $('[data-bo="' + l.id + '"]', bl), o = sel.value === 'ignore' ? { type: 'ignore' } : l.options[+sel.value];
              b.disabled = true;
              K.api('bank/lines/' + l.id, { body: { type: o.type, match: o.id || 0, ref: o.ref || '' } }).then(function (r) { K.toast(r.message); K.refreshBadges(); loadB(); }).catch(function (e) { b.disabled = false; K.fail(e); });
            }; });
          }).catch(function (e) { bl.innerHTML = ''; K.fail(e); });
        };
        bacc.onchange = loadB; loadB();
        var upload = function (file, map) {
          var fd = new FormData(); fd.append('file', file); fd.append('account', bacc.value); if (map) fd.append('map', JSON.stringify(map));
          K.toast('Reading statement…');
          return fetch(DESK.api + 'bank/import', { method: 'POST', body: fd, headers: { 'X-WP-Nonce': DESK.nonce }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
            if (r.need_map) {
              var opt = [['-1', '— none —']].concat(r.headers.map(function (h, i) { return [String(i), h || ('Column ' + (i + 1))]; }));
              var mm = K.modal('Which columns are which?', '<p class="sub">Asked once: the next statements use the same columns.</p><div class="grid2">' + K.field('Date', 'date', String(r.map.date), 'select', { options: opt }) + K.field('Description', 'desc', String(r.map.desc), 'select', { options: opt }) + '</div><div class="grid3">' + K.field('Amount (one column, minus for money out)', 'amount', String(r.map.amount), 'select', { options: opt }) + K.field('Money in', 'in', String(r.map['in']), 'select', { options: opt }) + K.field('Money out', 'out', String(r.map.out), 'select', { options: opt }) + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Read statement</button>');
              $('[data-go]', mm).onclick = function () { var f = K.read(mm); Object.keys(f).forEach(function (k) { f[k] = +f[k]; }); K.closeModal(); upload(file, f); };
              return;
            }
            if (r.code) { K.toast(r.message, true); return; }
            K.toast(r.message); loadB();
          }).catch(K.fail);
        };
        $('[data-bfile]', bbox).onchange = function (e) { var f = e.target.files[0]; if (f) upload(f); e.target.value = ''; };
      }
    }).catch(K.fail);
  };

  /* ================================================================ CRM */
  var crmState = { tab: 'pipe', q: '', kind: '' };
  K.V.crm = function (v, arg) {
    if (arg && arg[0] === 'c') { crmState.tab = 'cust'; setTimeout(function () { K.openCustomer(+arg.slice(1)); }, 50); }
    var stages = K.me.settings.lead_stages || ['New', 'Contacted', 'Survey booked', 'Quoted', 'Won', 'Lost'];
    Promise.all([K.api('leads'), K.api('customers')]).then(function (res) {
      var leads = res[0], custs = res[1];
      if (arg && arg[0] === 'l') { crmState.tab = 'pipe'; var ld = leads.filter(function (l) { return l.id == arg.slice(1); })[0]; if (ld) setTimeout(function () { K.editLead(ld, stages); }, 60); }
      v.innerHTML = K.head('Customers and leads', 'Every solar calculator result, quote request and enquiry lands here as a lead. Drag a card to move it along.', '<button class="btn" data-nc>' + ic(I.plus) + 'New customer</button><button class="btn sun" data-nl>' + ic(I.plus) + 'New lead</button>') +
        K.tabs('crm', [['pipe', 'Pipeline', leads.filter(function (l) { return l.stage !== 'Won' && l.stage !== 'Lost'; }).length], ['cust', 'Customers', custs.length]], crmState.tab) + '<div data-body></div>';
      var body = $('[data-body]', v);
      $$('[data-tabs] button', v).forEach(function (b) { b.onclick = function () { crmState.tab = b.dataset.t; K.V.crm(v); }; });
      $('[data-nl]', v).onclick = function () { K.editLead(null, stages); };
      $('[data-nc]', v).onclick = function () { K.editCustomer(null); };
      if (crmState.tab === 'pipe') {
        var kinds = [['', 'All'], ['Solar', 'Solar'], ['IT', 'IT'], ['Transport', 'Transport']];
        body.innerHTML = '<div class="chips" style="margin-bottom:10px">' + kinds.map(function (k) { return '<button class="chip' + (crmState.kind === k[0] ? ' on' : '') + '" data-kind="' + k[0] + '">' + k[1] + ' <em>' + leads.filter(function (l) { return !k[0] || (l.kind || 'Solar') === k[0]; }).filter(function (l) { return l.stage !== 'Won' && l.stage !== 'Lost'; }).length + '</em></button>'; }).join('') + '</div><div class="board">' + stages.map(function (s) {
          var ls = leads.filter(function (l) { return l.stage === s && (!crmState.kind || (l.kind || 'Solar') === crmState.kind); });
          return '<div class="lane" data-lane="' + esc(s) + '"><h4>' + esc(s) + '<span>' + ls.length + (ls.length ? ' · ' + money(ls.reduce(function (a, l) { return a + +l.value; }, 0)) : '') + '</span></h4>' + ls.map(function (l) { return '<div class="ticket" draggable="true" data-lead="' + l.id + '"><b>' + esc(l.name) + '</b><small>' + esc(l.interest || '') + '</small><div class="row"><span class="st">' + esc(l.source || 'Direct') + '</span><small>' + (+l.value ? money(l.value) : '') + '</small></div></div>'; }).join('') + '</div>';
        }).join('') + '</div>';
        $$('[data-kind]', body).forEach(function (b) { b.onclick = function () { crmState.kind = b.dataset.kind; K.V.crm(v); }; });
        $$('[data-lead]', body).forEach(function (t) {
          t.onclick = function () { K.editLead(leads.filter(function (l) { return l.id == t.dataset.lead; })[0], stages); };
          t.ondragstart = function (e) { e.dataTransfer.setData('text', t.dataset.lead); t.classList.add('drag'); };
          t.ondragend = function () { t.classList.remove('drag'); };
        });
        $$('[data-lane]', body).forEach(function (l) {
          l.ondragover = function (e) { e.preventDefault(); l.classList.add('over'); };
          l.ondragleave = function () { l.classList.remove('over'); };
          l.ondrop = function (e) { e.preventDefault(); l.classList.remove('over'); var id = e.dataTransfer.getData('text'); K.api('leads/' + id, { body: { stage: l.dataset.lane } }).then(function () { K.toast('Moved to ' + l.dataset.lane); K.V.crm(v); K.refreshBadges(); }).catch(K.fail); };
        });
      } else {
        var draw = function () {
          var list = custs.filter(function (c) { return K.qmatch(crmState.q, c.name + ' ' + c.phone + ' ' + c.email + ' ' + c.county, c.phone); });
          body.innerHTML = '<div class="box"><div class="toolbar"><input type="search" placeholder="Search customers" value="' + esc(crmState.q) + '" data-q></div>' + K.table([
            { k: 'name', label: 'Customer', f: function (c) { return '<b>' + esc(c.name) + '</b><div class="tiny">' + esc(c.type) + '</div>'; } },
            { k: 'phone', label: 'Phone', f: function (c) { return esc(K.phone(c.phone)); } }, { k: 'email', label: 'Email' }, { k: 'county', label: 'County' },
            { k: 'invoices', label: 'Invoices', n: 1 }, { k: 'ltv', label: 'Bought', n: 1, f: function (c) { return money(c.ltv); } }, { k: 'owes', label: 'Owes', n: 1, f: function (c) { return (c.owes > 0 ? '<b class="down">' + money(c.owes) + '</b>' : '—') + (c.credit > 0 ? '<br><small class="up">' + money(c.credit) + ' credit</small>' : ''); } }
          ], list, { click: 1, sortKey: crmState.sortKey, sortDir: crmState.sortDir, empty: 'No customers yet' }) + '</div>';
          $('[data-q]', body).oninput = function (e) { crmState.q = e.target.value; var p = e.target.selectionStart; draw(); var n = $('[data-q]', body); n.focus(); n.setSelectionRange(p, p); };
          $$('[data-row]', body).forEach(function (tr) { tr.onclick = function () { K.openCustomer(+tr.dataset.row); }; });
          K.sortable(body, crmState, draw);
        };
        draw();
      }
    }).catch(K.fail);
  };
  K.editLead = function (l, stages) {
    l = l || { stage: 'New', source: 'Phone call' };
    var data = l.data && l.data.picks ? '<p class="tiny">Includes a solar calculator result.</p>' : '';
    var m = K.modal(l.id ? esc(l.name) : 'New lead', '<div class="grid2">' + K.field('Name', 'name', l.name, 'text') + K.field('Phone', 'phone', K.phone(l.phone), 'tel') + '</div><div class="grid2">' + K.field('Email', 'email', l.email, 'email') + K.field('County or area', 'county', l.county, 'text') + '</div>' +
      K.field('Interested in', 'interest', l.interest, 'text', { ph: 'e.g. 5 kW hybrid for a 4-bedroom house' }) + '<div class="grid3">' + K.field('Stage', 'stage', l.stage, 'select', { options: opts(stages) }) + K.field('Estimated value', 'value', l.value || '', 'number') + K.field('Source', 'source', l.source, 'select', { options: opts(['Website quote form', 'Solar calculator', 'Call-me-back request', 'IT enquiry', 'Transport request', 'Phone call', 'WhatsApp', 'Walk-in', 'Referral', 'Social media', 'Other']) }) + '</div>' + K.field('Type', 'kind', l.kind || 'Solar', 'select', { options: opts(['Solar', 'IT', 'Transport']) }) +
      K.field('Next follow-up', 'next_action', l.next_action || '', 'date') + K.field('Notes', 'notes', l.notes, 'textarea') + data,
      '<button class="btn" data-mx>Cancel</button>' + (l.id ? '<button class="btn danger" data-del>Delete</button>' : '') + (l.phone ? '<a class="btn" href="https://wa.me/' + K.waNum(l.phone) + '" target="_blank" rel="noopener">' + ic(I.wa) + 'WhatsApp</a>' : '') + (l.id && K.can('sales') ? '<button class="btn" data-q>Create quotation</button>' : '') + '<button class="btn pri" data-s>Save</button>');
    $('[data-s]', m).onclick = function () { var f = K.read(m); K.api('leads' + (l.id ? '/' + l.id : ''), { body: f }).then(function () { K.closeModal(); K.toast(f.stage === 'Won' && l.stage !== 'Won' ? 'Saved. ' + (f.name || 'The lead') + ' is now a customer.' : 'Saved'); if (/^#crm\/l/.test(location.hash)) history.replaceState(null, '', '#crm'); K.route(); K.refreshBadges(); }).catch(K.fail); };
    var del = $('[data-del]', m); if (del) del.onclick = function () { K.confirm('Delete this lead?', 'Delete', true).then(function (y) { if (y) K.api('leads/' + l.id, { method: 'DELETE' }).then(function () { K.toast('Deleted'); K.route(); }); }); };
    var qb = $('[data-q]', m);
    if (qb) qb.onclick = function () {
      var f = K.read(m); K.closeModal();
      // The lead moves to Quoted only once the quotation is actually saved.
      K.editDoc('quote', { lines: [], customer: { name: f.name, phone: f.phone, email: f.email, kra: '' }, notes: f.interest, due: K.add(K.today(), +K.me.settings.quote_valid) }, null, function () { K.api('leads/' + l.id, { body: { stage: 'Quoted' } }).then(function () { K.refreshBadges(); }).catch(function () {}); });
    };
  };
  K.editCustomer = function (c) {
    c = c || { type: 'Home' };
    var m = K.modal(c.id ? 'Edit ' + esc(c.name) : 'New customer', '<div class="grid2">' + K.field('Name', 'name', c.name, 'text') + K.field('Type', 'type', c.type, 'select', { options: opts(['Home', 'Business', 'Institution', 'Farm', 'NGO', 'Government']) }) + '</div><div class="grid2">' + K.field('Phone', 'phone', K.phone(c.phone), 'tel') + K.field('Email', 'email', c.email, 'email') + '</div><div class="grid2">' + K.field('KRA PIN', 'kra', c.kra, 'text') + K.field('County', 'county', c.county, 'text') + '</div>' + K.field('Address or location', 'address', c.address, 'text') + K.field('Notes', 'notes', c.notes, 'textarea'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Save</button>');
    $('[data-s]', m).onclick = function () {
      var f = K.read(m);
      var save = function () { return K.api('customers' + (c.id ? '/' + c.id : ''), { body: f }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }); };
      save().catch(function (e) {
        if (e && e.code === 'soko_dup') { K.confirm(esc(e.message) + ' Save a second customer with the same number anyway?', 'Save anyway').then(function (y) { if (y) { f.allow_dup = 1; save().catch(K.fail); } }); return; }
        K.fail(e);
      });
    };
  };
  K.openCustomer = function (id) {
    Promise.all([K.api('customers'), K.api('docs?customer=' + id)]).then(function (res) {
      var c = res[0].filter(function (x) { return +x.id === id; })[0]; if (!c) return;
      var docs = res[1];
      var dr = K.drawer(esc(c.name), '<div class="kpis"><div class="kpi"><small>Bought</small><b>' + money(c.ltv) + '</b></div><div class="kpi"><small>Owes</small><b class="' + (c.owes > 0 ? 'down' : '') + '">' + money(c.owes) + '</b>' + (c.credit > 0 ? '<i class="up">' + money(c.credit) + ' in credit</i>' : '') + '</div></div><dl class="kv"><dt>Phone</dt><dd>' + esc(K.phone(c.phone)) + '</dd><dt>Email</dt><dd>' + esc(c.email || '—') + '</dd><dt>KRA PIN</dt><dd>' + esc(c.kra || '—') + '</dd><dt>Location</dt><dd>' + esc(K.place(c) || '—') + '</dd>' + (c.notes ? '<dt>Notes</dt><dd>' + esc(c.notes) + '</dd>' : '') + '</dl>' +
        '<div class="actgrid"><button class="btn" data-e>' + ic(I.edit) + 'Edit</button><button class="btn" data-stmt>' + ic(I.dl) + 'Statement</button><button class="btn" data-cpage>' + ic(I.ext) + 'Customer page</button>' + (K.can('sales') ? '<button class="btn" data-nq>New quotation</button><button class="btn sun" data-ni>New invoice</button>' : '') + (c.phone ? '<a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(c.phone) + '">' + ic(I.wa) + 'WhatsApp</a><a class="btn" href="tel:+' + esc(String(c.phone).replace(/^\+/, '')) + '">' + ic(I.phone) + 'Call</a>' : '') + '</div>' +
        '<div class="box"><h3>History</h3>' + K.table([{ k: 'number', label: 'Document', f: function (d) { return '<b class="mono">' + esc(d.number) + '</b>'; } }, { k: 'date', label: 'Date', f: function (d) { return K.ds(d.date); } }, { k: 'total', label: 'Total', n: 1, f: function (d) { return money(d.total); } }, { k: 'state', label: 'Status', f: function (d) { return K.badge(d.state); } }], docs, { click: 1, stack: false, empty: 'No documents yet' }) + '</div>', '', true);
      $('[data-e]', dr).onclick = function () { K.editCustomer(c); };
      $('[data-cpage]', dr).onclick = function () { K.api('customers/' + c.id + '/link').then(function (r) { var mm = K.modal('Customer page for ' + esc(c.name), '<p class="sub">One private link with their quotations, invoices, statement, installations and support. Keep it for this customer only.</p><div class="codebox">' + esc(r.url) + '</div>', (c.phone ? '<a class="btn sun" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(c.phone) + '?text=' + encodeURIComponent('Hello ' + String(c.name).split(' ')[0] + ', your account page with quotations, invoices and warranties: ' + r.url) + '">' + ic(I.wa) + 'Send on WhatsApp</a>' : '') + '<button class="btn" data-cp>' + ic(I.copy) + 'Copy link</button><button class="btn" data-mx>Close</button>'); $('[data-cp]', mm).onclick = function () { navigator.clipboard.writeText(r.url).then(function () { K.toast('Link copied'); }); }; }).catch(K.fail); };
      $('[data-stmt]', dr).onclick = function () {
        var t = new Date(), f = new Date(t.getFullYear(), t.getMonth() - 2, 1), y = function (d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); };
        var m = K.modal('Statement for ' + esc(c.name), '<p class="sub">Invoices, payments, credit notes and refunds with a running balance, ready to send.</p><div class="grid2">' + K.field('From', 'from', y(f), 'date') + K.field('To', 'to', K.today(), 'date') + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>' + ic(I.dl) + 'Download PDF</button>');
        $('[data-go]', m).onclick = function () { var r = K.read(m); K.open('customers/' + c.id + '/statement?format=pdf&from=' + r.from + '&to=' + r.to); K.closeModal(); };
      };
      var nq = $('[data-nq]', dr), ni = $('[data-ni]', dr);
      var pre = { lines: [], customer: c, due: '' };
      if (nq) nq.onclick = function () { K.closeDrawer(); K.editDoc('quote', null, c); };
      if (ni) ni.onclick = function () { K.closeDrawer(); K.editDoc('invoice', null, c); };
      $$('[data-row]', dr).forEach(function (tr) { tr.onclick = function () { K.openDoc(+tr.dataset.row); }; });
    }).catch(K.fail);
  };

  /* ================================================================ INSTALLATIONS */
  K.V.jobs = function (v, arg) {
    var stages = K.me.settings.job_stages || ['Survey', 'Scheduled', 'Installing', 'Commissioned', 'Maintenance'];
    var checklist = K.me.settings.checklist || [];
    K.api('jobs').then(function (jobs) {
      // Phones: a plain list in the order a technician works (today first), not a board to drag on a small screen.
      if (window.matchMedia('(max-width: 700px)').matches && !K.jobsBoard) { phoneJobs(v, jobs, stages); return; }
      v.innerHTML = K.head('Installations', 'From survey to handover to aftercare. Drag a job to move it; open it to tick the checklist.', (K.can('crm') || K.can('settings') ? '<button class="btn sun" data-nj>' + ic(I.plus) + 'New job</button>' : '')) +
        '<div class="board">' + stages.map(function (s) {
          var js = jobs.filter(function (j) { return j.stage === s; });
          return '<div class="lane" data-lane="' + esc(s) + '"><h4>' + esc(s) + '<span>' + js.length + '</span></h4>' + js.map(function (j) { var done = (j.checklist || []).length, pct = checklist.length ? Math.round(done / checklist.length * 100) : 0; return '<div class="ticket" draggable="' + (j.mine === 0 ? 'false' : 'true') + '" data-job="' + j.id + '"><b>' + esc(j.customer || j.title) + '</b><small>' + esc(j.title) + (j.size ? ' · ' + esc(j.size) : '') + '</small><small>' + esc(j.location) + '</small><div class="row"><small>' + esc(j.techs || 'Unassigned') + '</small><span class="st">' + (j.date ? K.ds(j.date) : 'No date') + '</span></div><div class="prog"><i style="width:' + pct + '%"></i></div></div>'; }).join('') + '</div>';
        }).join('') + '</div>';
      var nj = $('[data-nj]', v); if (nj) nj.onclick = function () { K.editJob(null, stages, checklist); };
      if (K.openJob) { var oj = jobs.filter(function (j) { return j.id == K.openJob; })[0]; K.openJob = 0; if (oj) K.editJob(oj, stages, checklist); }
      if (/^\d+$/.test(arg || '') && K.jobFile) K.jobFile(+arg);
      $$('[data-job]', v).forEach(function (t) {
        t.onclick = function () { K.editJob(jobs.filter(function (j) { return j.id == t.dataset.job; })[0], stages, checklist); };
        t.ondragstart = function (e) { e.dataTransfer.setData('text', t.dataset.job); t.classList.add('drag'); };
        t.ondragend = function () { t.classList.remove('drag'); };
      });
      $$('[data-lane]', v).forEach(function (l) {
        l.ondragover = function (e) { e.preventDefault(); l.classList.add('over'); };
        l.ondragleave = function () { l.classList.remove('over'); };
        l.ondrop = function (e) { e.preventDefault(); l.classList.remove('over'); K.api('jobs/' + e.dataTransfer.getData('text'), { body: { stage: l.dataset.lane } }).then(function () { K.toast('Moved to ' + l.dataset.lane); K.V.jobs(v); }).catch(K.fail); };
      });
    }).catch(K.fail);
  };
  var phoneJobs = function (v, jobs, stages) {
    var today = K.today(), d10 = function (j) { return String(j.date || '').slice(0, 10); };
    var open = jobs.filter(function (j) { return !j.completed && j.stage !== stages[stages.length - 1]; });
    var groups = [
      ['Today', open.filter(function (j) { return d10(j) === today; })],
      ['Earlier, not finished', open.filter(function (j) { return d10(j) && d10(j) < today; })],
      ['Coming up', open.filter(function (j) { return d10(j) > today; }).sort(function (a, b) { return d10(a) < d10(b) ? -1 : 1; })],
      ['Needs a survey', open.filter(function (j) { return !d10(j) && j.stage === stages[0]; })],
      ['Not booked yet', open.filter(function (j) { return !d10(j) && j.stage !== stages[0]; })]
    ];
    v.innerHTML = K.head('Installations', 'Your jobs, today first. Tap one to open it.', '<button class="btn" data-board>Board</button>') +
      groups.filter(function (g) { return g[1].length; }).map(function (g) {
        return '<div class="pjgroup"><h3>' + esc(g[0]) + ' <span class="tiny">' + g[1].length + '</span></h3>' + g[1].map(function (j) {
          return '<button class="pjrow" data-pj="' + j.id + '"><span class="pjmain"><b>' + esc(j.customer || j.title) + '</b><small>' + esc([j.title !== j.customer ? j.title : '', j.location].filter(Boolean).join(' · ')) + '</small></span><span class="pjside">' + (d10(j) ? '<b>' + esc(d10(j) === today ? (String(j.date).slice(11, 16) || 'Today') : K.ds(d10(j))) + '</b>' : '') + '<i class="pill">' + esc(j.stage) + '</i></span></button>';
        }).join('') + '</div>';
      }).join('') + (open.length ? '' : '<div class="box empty"><p>No open jobs.</p></div>');
    $$('[data-pj]', v).forEach(function (b) { b.onclick = function () { K.jobFile(+b.dataset.pj, 'overview'); }; });
    $('[data-board]', v).onclick = function () { K.jobsBoard = 1; K.V.jobs(v); };
  };
  K.editJob = function (j, stages, checklist) {
    j = j || { stage: 'Survey', checklist: [] };
    Promise.all([K.api('customers'), K.api('team')]).then(function (res) {
      var custs = res[0], team = res[1];
      var done = j.checklist || [];
      var m = K.modal(j.id ? esc(j.customer || j.title) : 'New installation job',
        '<div class="grid2">' + (K.can('crm') || K.can('sales') ? K.field('Customer', 'customer_id', j.customer_id || '', 'select', { options: [['', 'Choose a customer']].concat(custs.map(function (c) { return [c.id, c.name]; })) }) : '<div class="f"><span class="flabel">Customer</span><p>' + esc(j.customer || 'No customer on this job') + (j.phone ? ' · <a href="tel:+' + esc(j.phone) + '">' + esc(K.phone(j.phone)) + '</a>' : '') + '</p><input type="hidden" name="customer_id" value="' + esc(j.customer_id || '') + '"></div>') + K.field('Work', 'title', j.title, 'text', { ph: 'e.g. 5 kW hybrid install' }) + '</div>' +
        '<div class="grid3">' + K.field('Stage', 'stage', j.stage, 'select', { options: opts(stages) }) + K.field('Date', 'date', j.date || '', 'date') + K.field('System size', 'size', j.size, 'text', { ph: 'e.g. 5 kW · 10 kWh' }) + '</div>' +
        '<div class="grid2">' + (K.can('crm') || K.can('sales') ? K.teamPick('techs', j.techs, team) : '<div class="f"><span class="flabel">Team</span><p>' + esc(j.techs || 'Not set yet') + '</p></div>') + K.field('Location', 'location', j.location, 'text') + '</div><datalist id="teamlist">' + team.map(function (t) { return '<option value="' + esc(t.name) + '">'; }).join('') + '</datalist>' +
        '<div class="flabel">Checklist</div><div data-cl>' + checklist.map(function (c) { return '<label class="tog"><span>' + esc(c) + '</span><input type="checkbox" class="sw" data-ck="' + esc(c) + '"' + (done.indexOf(c) > -1 ? ' checked' : '') + '></label>'; }).join('') + '</div>' +
        K.field('Notes', 'notes', j.notes, 'textarea') + (j.doc_number ? '<p class="tiny">Linked invoice: <a href="#" data-jdoc="' + j.doc_id + '">' + esc(j.doc_number) + '</a></p>' : '') + (j.id ? '<div data-jtr></div>' : ''),
        (j.id && (K.can('reports') || K.can('settings')) ? '<button class="btn danger" data-del>Delete</button>' : '') + (j.id && K.jobFile ? '<button class="btn" data-jf>Job file</button>' : '') + (j.phone ? '<a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(j.phone) + '">' + ic(I.wa) + 'WhatsApp customer</a>' : '') + '<button class="btn" data-mx>Cancel</button><button class="btn" data-sch>Save and add to schedule</button><button class="btn pri" data-s>Save</button>', true);
      if (j.id && j.mine === 0) {
        // Someone else's job: technicians can look, not change.
        $$('input,select,textarea', m).forEach(function (x) { x.disabled = true; });
        $$('[data-s],[data-sch]', m).forEach(function (b) { b.remove(); });
        $('.db', m).insertAdjacentHTML('afterbegin', '<div class="notice">You are not on this job, so you can view it but not change it.</div>');
      }
      var jfb = $('[data-jf]', m); if (jfb) jfb.onclick = function () { K.closeModal(); K.jobFile(j.id); };
      var jtr = $('[data-jtr]', m);
      if (jtr && j.mine !== 0) K.api('jobs/' + j.id + '/trainees').then(function (tr) {
        if (!tr.length) return;
        jtr.innerHTML = '<div class="flabel">Trainees on this job</div>' + tr.map(function (t) { return '<label class="tog"><span>' + esc(t.name) + '</span><input type="checkbox" class="sw" data-att="' + t.id + '"' + (t.attended ? ' checked' : '') + ' aria-label="' + esc(t.name) + ' attended"></label>'; }).join('') + '<p class="tiny">Tick those who came on site.</p>';
        $$('[data-att]', jtr).forEach(function (c) { c.onchange = function () { K.api('jobs/' + j.id + '/trainees', { body: { trainee: +c.dataset.att, attended: c.checked ? 1 : 0 } }).then(function () { K.toast('Saved'); }).catch(function (e) { c.checked = !c.checked; K.fail(e); }); }; });
      }).catch(function () {});
      var save = function (thenSchedule) {
        var f = K.read(m); f.checklist = $$('[data-ck]', m).filter(function (x) { return x.checked; }).map(function (x) { return x.dataset.ck; });
        if (!f.customer_id && !f.title) { K.toast('Choose a customer or describe the work.', true); return; }
        K.api('jobs' + (j.id ? '/' + j.id : ''), { body: f }).then(function (r) {
          K.closeModal(); K.toast('Saved');
          if (thenSchedule) { var c = custs.filter(function (x) { return x.id == f.customer_id; })[0]; return K.api('events', { body: { title: (c ? c.name + ': ' : '') + f.title, kind: 'Install', start: (f.date || K.today()) + ' 09:00:00', who: f.techs, location: f.location, job_id: r.id } }).then(function () { K.toast('Added to the schedule'); K.route(); }); }
          K.route();
        }).catch(K.fail);
      };
      var sb = $('[data-s]', m); if (sb) sb.onclick = function () { save(false); };
      var sc = $('[data-sch]', m); if (sc) sc.onclick = function () { save(true); };
      var del = $('[data-del]', m); if (del) del.onclick = function () { K.confirm('Delete this job?', 'Delete', true).then(function (y) { if (y) K.api('jobs/' + j.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.route(); }); }); };
    }).catch(K.fail);
  };

  /* ================================================================ SCHEDULE */
  var schedState = { start: null, who: '' };
  K.V.schedule = function (v) {
    var monday = function (iso) { var d = new Date(iso + 'T12:00:00'), w = (d.getDay() + 6) % 7; d.setDate(d.getDate() - w); return K.iso(d); };
    if (!schedState.start) schedState.start = monday(K.today());
    var from = schedState.start, to = K.add(from, 13);
    Promise.all([K.api('events?from=' + from + '&to=' + to), K.can('jobs') ? K.api('jobs').catch(function () { return []; }) : Promise.resolve([])]).then(function (res) {
      var evs = res[0], jobs = res[1] || [];
      var linked = {}; evs.forEach(function (e) { if (+e.job_id) linked[e.job_id] = 1; });
      jobs.forEach(function (j) { if (j.date && j.date >= from && j.date <= to && !linked[j.id] && !evs.some(function (e) { return String(e.start).slice(0, 10) === j.date && (String(e.title).toLowerCase().indexOf(String(j.title).toLowerCase()) > -1 || (j.location && e.location === j.location)); })) evs.push({ id: 'j' + j.id, job: j.id, title: j.title + (j.customer ? ' · ' + j.customer : ''), kind: 'Install', start: j.date + ' 08:00:00', who: j.techs || '', location: j.location || '', done: j.stage === 'Commissioned' ? 1 : 0 }); });
      var people = Array.from(new Set([].concat.apply([], evs.map(function (e) { return String(e.who || '').split(/\s*(?:,|&|\+\s*\d+)\s*/); })).map(function (x) { return x.trim(); }).filter(Boolean))).sort();
      var list = evs.filter(function (e) { return !schedState.who || String(e.who || '').indexOf(schedState.who) > -1; });
      var days = [];
      for (var i = 0; i < 14; i++) days.push(K.add(from, i));
      var wd = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
      var kc = function (k) { k = String(k || '').toLowerCase(); return k.indexOf('install') > -1 ? 'k-ins' : k.indexOf('survey') > -1 ? 'k-sur' : k.indexOf('maint') > -1 ? 'k-mnt' : k.indexOf('call') > -1 ? 'k-call' : k.indexOf('deliver') > -1 ? 'k-del' : k.indexOf('meet') > -1 ? 'k-meet' : 'k-oth'; };
      v.innerHTML = K.head('Schedule', 'Installs, surveys, calls and maintenance for the next two weeks. The team gets an email reminder the evening before.', '<button class="btn" data-prev>← Earlier</button><button class="btn" data-now>This week</button><button class="btn" data-next>Later →</button><button class="btn sun" data-ne>' + ic(I.plus) + 'Add</button>') +
        '<div class="box"><div class="toolbar"><select data-who><option value="">Everyone</option>' + people.map(function (p) { return '<option' + (p === schedState.who ? ' selected' : '') + '>' + esc(p) + '</option>'; }).join('') + '</select><span class="tiny">' + K.d(from) + ' to ' + K.d(to) + '</span><span class="legend"><i class="k-ins"></i>Install<i class="k-sur"></i>Survey<i class="k-mnt"></i>Maintenance<i class="k-call"></i>Call<i class="k-del"></i>Delivery<i class="k-meet"></i>Meeting<i class="k-oth"></i>Task</span></div>' +
        '<div class="cal">' + wd.map(function (w) { return '<div class="cal-h">' + w + '</div>'; }).join('') +
        days.map(function (d) {
          var es = list.filter(function (e) { return String(e.start).slice(0, 10) === d; }).sort(function (a, b) { return String(a.start).localeCompare(String(b.start)); });
          var past = d < K.today();
          return '<div class="cal-d' + (d === K.today() ? ' today' : '') + (past ? ' past' : '') + '" data-day="' + d + '"><span class="cal-n">' + K.ds(d) + '</span>' + es.map(function (e) { return '<button class="chip-ev ' + kc(e.kind) + (+e.done ? ' done' : '') + '" ' + (e.job ? 'data-oj="' + e.job + '"' : 'data-ee="' + e.id + '"') + ' title="' + esc(e.title) + '"><time>' + K.t(e.start) + '</time><b>' + esc(e.title) + '</b>' + (e.who ? '<small>' + esc(e.who) + '</small>' : '') + '</button>'; }).join('') + '<button class="cal-add" data-addday="' + d + '" aria-label="Add on ' + K.ds(d) + '">+</button></div>';
        }).join('') + '</div></div>';
      $$('[data-addday]', v).forEach(function (b) { b.onclick = function () { K.editEvent({ kind: 'Install', start: b.dataset.addday + ' 09:00:00', remind: 1 }); }; });
      $$('[data-oj]', v).forEach(function (b) { b.onclick = function () { K.openJob = +b.dataset.oj; location.hash = '#jobs'; }; });
      $('[data-prev]', v).onclick = function () { schedState.start = K.add(from, -7); K.V.schedule(v); };
      $('[data-next]', v).onclick = function () { schedState.start = K.add(from, 7); K.V.schedule(v); };
      $('[data-now]', v).onclick = function () { schedState.start = monday(K.today()); K.V.schedule(v); };
      $('[data-who]', v).onchange = function (e) { schedState.who = e.target.value; K.V.schedule(v); };
      $('[data-ne]', v).onclick = function () { K.editEvent(null); };
      $$('[data-ee]', v).forEach(function (b) { b.onclick = function () { K.editEvent(evs.filter(function (e) { return e.id == b.dataset.ee; })[0]); }; });
      $$('[data-done]', v).forEach(function (b) { b.onclick = function () { K.api('events/' + b.dataset.done, { body: { done: +b.dataset.v } }).then(function () { K.V.schedule(v); }); }; });
    }).catch(K.fail);
  };
  K.editEvent = function (e) {
    e = e || { kind: 'Install', start: K.today() + ' 09:00:00', remind: 1 };
    K.api('team').then(function (team) {
      var m = K.modal(e.id ? 'Edit' : 'Add to schedule', K.field('What', 'title', e.title, 'text', { ph: 'e.g. Site survey at Greenleaf Academy' }) + '<div class="grid3">' + K.field('Date', 'd', String(e.start).slice(0, 10), 'date') + K.field('Time', 't', K.t(e.start), 'time') + K.field('Type', 'kind', e.kind, 'select', { options: opts(['Install', 'Survey', 'Maintenance', 'Delivery', 'Call', 'Meeting', 'Task']) }) + '</div>' +
        '<div class="grid2">' + K.field('Who', 'who', e.who, 'text', { list: 'tl' }) + K.field('Where', 'location', e.location, 'text') + '</div><datalist id="tl">' + team.map(function (t) { return '<option value="' + esc(t.name) + '">'; }).join('') + '</datalist>' + K.field('Email a reminder the evening before', 'remind', e.remind, 'toggle'),
        (e.id ? ((K.can('reports') || K.can('settings')) ? '<button class="btn danger" data-del>Delete</button>' : '') + '<button class="btn" data-done>' + (+e.done ? 'Mark not done' : '✓ Mark done') + '</button>' : '') + '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Save</button>');
      var dn = $('[data-done]', m); if (dn) dn.onclick = function () { K.api('events/' + e.id, { body: { done: +e.done ? 0 : 1 } }).then(function () { K.closeModal(); K.toast(+e.done ? 'Marked not done.' : 'Marked done.'); K.route(); }).catch(K.fail); };
      $('[data-s]', m).onclick = function () { var f = K.read(m); f.start = f.d + ' ' + (f.t || '09:00') + ':00'; delete f.d; delete f.t; if (!f.title) { K.toast('Say what it is.', true); return; } K.api('events' + (e.id ? '/' + e.id : ''), { body: f }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }).catch(K.fail); };
      var del = $('[data-del]', m); if (del) del.onclick = function () { K.api('events/' + e.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.route(); }); };
    });
  };

  /* ================================================================ PRODUCTS AND STOCK */
  var stockState = { tab: 'items', q: '', cat: '', low: 0 };
  K.V.stock = function (v, arg) {
    if (arg && /^\d+$/.test(arg)) setTimeout(function () { K.editProduct(+arg); }, 60);
    K.products(true).then(function (ps) {
      var goods = ps.filter(function (p) { return p.kind === 'product'; });
      var val = goods.reduce(function (a, p) { return a + p.stock * (p.cost || 0); }, 0);
      var low = goods.filter(function (p) { return (p.stock - (p.held || 0)) <= p.reorder; });
      v.innerHTML = K.head('Products and stock', 'Your catalogue drives the website shop. Stock drops when an invoice is paid or delivered, and rises when a purchase order is received.', (K.can('purchases') ? '<a class="btn" href="#purchases">Purchase orders</a>' : '') + (K.me.sets_price ? '<button class="btn" data-imp>' + ic(I.dl) + 'Import price list</button>' : '') + (K.canProducts() ? '<button class="btn sun" data-np>' + ic(I.plus) + (stockState.tab === 'packs' ? 'New package' : 'Add product') + '</button>' : '')) +
        '<div class="kpis">' + (K.can('reports') ? '<div class="kpi link" data-go="#reports" data-set=\'{"rep": {"type": "stock", "p": "month"}}\'><small>Stock value at cost</small><b>' + money(val) + '</b></div>' : '<div class="kpi"><small>Units in stock</small><b>' + K.num(goods.reduce(function (a, p) { return a + (+p.stock || 0); }, 0)) + '</b></div>') + '<div class="kpi link" data-go="#stock" data-set=\'{"stock": {"tab": "items", "low": 0, "q": "", "cat": ""}}\'><small>Products</small><b>' + ps.length + '</b><i class="mut">' + ps.filter(function (p) { return +p.visible; }).length + ' on the website</i></div><div class="kpi link" data-go="#stock" data-set=\'{"stock": {"tab": "items", "low": 1, "q": "", "cat": ""}}\'><small>At or below reorder level</small><b>' + low.length + '</b><i class="' + (low.length ? 'down' : 'up') + '">' + (low.length ? 'order soon' : 'all good') + '</i></div></div>' +
        K.tabs('stock', [['items', 'Products', ps.filter(function (p) { return p.kind !== 'package'; }).length || ''], ['packs', 'Packages', ps.filter(function (p) { return p.kind === 'package'; }).length || '']].concat(K.canProducts() ? [['cats', 'Categories', (K.cats || []).length || '']] : []).concat([['show', 'Showroom QR', '']]), stockState.tab) + '<div data-b></div>';
      var npb = $('[data-np]', v); if (npb) npb.onclick = function () { K.editProduct(0, stockState.tab === 'packs' ? 'package' : ''); };
      var imb = $('[data-imp]', v); if (imb) imb.onclick = function () { K.importPrices(); };
      $$('[data-tabs] button', v).forEach(function (b) { b.onclick = function () { stockState.tab = b.dataset.t; K.V.stock(v); }; });
      var b = $('[data-b]', v);
      if (stockState.tab === 'cats' && K.canProducts()) return K.catEditor(b);
      if (stockState.tab === 'show') return K.showroom(b);
      var draw = function () {
        var list = ps.filter(function (p) { return (stockState.tab === 'packs' ? p.kind === 'package' : p.kind !== 'package') && (!stockState.cat || p.cat === stockState.cat) && (!stockState.low || (p.kind === 'product' && (p.stock - (p.held || 0)) <= p.reorder)) && (!stockState.q || (p.name + ' ' + p.sku + ' ' + p.brand).toLowerCase().indexOf(stockState.q.toLowerCase()) > -1); });
        b.innerHTML = '<div class="box"><div class="toolbar"><input type="search" placeholder="Search name, code or brand" value="' + esc(stockState.q) + '" data-q><select data-c><option value="">All categories</option>' + K.cats.map(function (c) { return '<option value="' + esc(c.id) + '"' + (stockState.cat === c.id ? ' selected' : '') + '>' + esc(c.name) + '</option>'; }).join('') + '</select><label class="tog" style="border:0;padding:0;gap:6px"><input type="checkbox" data-l' + (stockState.low ? ' checked' : '') + '> Low stock only</label></div>' +
          K.table([
            { k: 'name', label: 'Product', f: function (p) { return '<div style="display:flex;gap:10px;align-items:center"><span class="thumbc">' + (p.images && p.images[0] ? '<img src="' + esc(p.images[0]) + '" alt="">' : K.icon(p.icon, 28)) + '</span><span><b>' + esc(p.name) + '</b><div class="tiny">' + esc(p.sku) + (p.brand ? ' · ' + esc(p.brand) : '') + '</div></span></div>'; } },
            { k: 'cat_name', label: 'Category' },
            (K.can('reports') || K.can('purchases') ? { k: 'cost', label: 'Cost', n: 1, f: function (p) { return p.cost != null ? money(p.cost, 1) : ''; } } : null),
            { k: 'price', label: 'Price', n: 1, f: function (p) { return money(p.price, 1); } },
            { k: 'stock', label: stockState.tab === 'packs' ? 'Can supply now' : 'In stock', n: 1, f: function (p) { return p.kind === 'package' ? K.num(p.stock) + '<br><small class="tiny">' + (p.parts || []).length + ' items</small>' : p.kind !== 'product' ? '<span class="tiny">Service</span>' : ((p.stock - (p.held || 0)) <= p.reorder ? K.badge('low', K.num(p.stock)) : K.num(p.stock)) + (p.held > 0 ? '<br><small class="tiny" title="Held for unpaid website orders from the last 48 hours">' + K.num(p.held) + ' held</small>' : ''); } },
            { k: 'reorder', label: 'Reorder at', n: 1, f: function (p) { return p.kind === 'product' ? K.num(p.reorder) : ''; } },
            { k: 'visible', label: 'On website', f: function (p) { return (K.canProducts() ? '<input type="checkbox" class="sw" data-vis="' + p.id + '"' + (+p.visible ? ' checked' : '') + ' aria-label="Show on website">' : (+p.visible ? 'Yes' : 'Hidden')); } }
          ], list, { click: 1, sortKey: stockState.sortKey, sortDir: stockState.sortDir, empty: 'No products match' }) + '</div>';
        $('[data-q]', b).oninput = function (e) { stockState.q = e.target.value; var p = e.target.selectionStart; draw(); var n = $('[data-q]', b); n.focus(); n.setSelectionRange(p, p); };
        $('[data-c]', b).onchange = function (e) { stockState.cat = e.target.value; draw(); };
        $('[data-l]', b).onchange = function (e) { stockState.low = e.target.checked ? 1 : 0; draw(); };
        $$('[data-vis]', b).forEach(function (s) { s.onclick = function (e) { e.stopPropagation(); }; s.onchange = function () { K.api('products/' + s.dataset.vis, { body: { visible: s.checked ? 1 : 0 } }).then(function () { K.toast(s.checked ? 'Shown on the website' : 'Hidden from the website'); }).catch(function (e) { s.checked = !s.checked; K.fail(e); }); }; });
        $$('[data-row]', b).forEach(function (tr) { tr.onclick = function (e) { if (e.target.closest('[data-vis]')) return; tr.classList.add('loading'); K.editProduct(+tr.dataset.row); setTimeout(function () { tr.classList.remove('loading'); }, 2500); }; });
        K.sortable(b, stockState, draw);
      };
      draw();
    }).catch(K.fail);
  };
  K.editProduct = function (id, kind, preset, onSaved) {
    var load = id ? K.products().then(function (ps) { return ps.filter(function (p) { return +p.id === +id; })[0]; }) : Promise.resolve(null);
    Promise.all([load, id ? K.api('products/' + id + '/moves') : Promise.resolve([])]).then(function (res) {
      var p = res[0] || Object.assign({ kind: kind || 'product', visible: 1, vatable: 1, specs: {}, images: [], cat: (K.cats[0] || {}).id, unit: 'pc', warranty: '1 year' }, preset || {}), moves = res[1];
      var specs = Object.keys(p.specs || {}).map(function (k) { return [k, p.specs[k]]; });
      var images = (p.images || []).slice();
      var body = '<div class="grid2">' + K.field('Name', 'name', p.name, 'text') + K.field('Product code', 'sku', p.sku, 'text') + '</div>' +
        '<div class="grid3">' + K.field('Category', 'cat', p.cat, 'select', { options: K.cats.map(function (c) { return [c.id, c.name]; }) }) + K.field('Brand', 'brand', p.brand, 'text') + K.field('Type', 'kind', p.kind, 'select', { options: [['product', 'Product (counted in stock)'], ['package', 'Package (made of other products)'], ['service', 'Service']] }) + '</div>' +
        '<div class="grid3">' + K.field('Selling price (' + (window.DESK && DESK.vat_incl === 0 ? 'before VAT' : 'incl. VAT') + ')', 'price', p.price, 'number') + K.field('Was price (shows a saving)', 'was', p.was || '', 'number') + (K.can('reports') || K.can('purchases') ? K.field('Cost price', 'cost', p.cost, 'number', { hint: 'Used for profit reports. Only owners, accounts and purchasing staff can see it.' }) : '<div></div>') + '</div>' +
        (K.me.sets_price ? '<div class="grid3">' + K.field('Lowest price staff can quote', 'min_price', +p.min_price > 0 ? p.min_price : '', 'number', { hint: 'Leave blank for no limit. Below this, the owner or a manager must approve.' }) + '<div></div><div></div></div>' : '') +
        '<div class="box" data-packbox style="margin:4px 0 14px"><h3>What is in this package</h3><p class="sub">Pick each item and how many go into one package. Selling a package takes these items out of stock. Its cost is the cost of these items.</p><div data-parts></div><button class="btn sm" type="button" data-addpart>' + ic(I.plus) + 'Add item</button><div class="notice" data-packsum style="margin-top:10px"></div></div>' +
        '<div class="grid3" data-stockrow>' + (id ? '<div class="f"><label>In stock</label><div style="display:flex;gap:6px"><input value="' + K.num(p.stock) + '" disabled><button class="btn" data-adj type="button">Adjust</button></div></div>' : K.field('Opening stock', 'stock', 0, 'number')) + K.field('Reorder when at or below', 'reorder', p.reorder, 'number') + K.field('Installation fee', 'install_fee', p.install_fee || '', 'number', { hint: 'Offered at checkout. Leave blank to estimate.' }) + '</div>' +
        '<details class="projbox"' + (+p.offer_price > 0 ? ' open' : '') + '><summary>Online offer (website only)' + (p.offer ? ' · live: ' + K.num(p.offer.left) + ' of ' + K.num(p.offer.qty) + ' left' : (+p.offer_price > 0 ? ' · ended' : '')) + '</summary><p class="sub">A set number of pieces at a special price, for website orders only, for example a supplier allocation for a flash sale. The website shows the offer price and how many pieces are left; each online order takes pieces off. When they run out, or on the end date, the normal price returns. Quotations and invoices in the Desk always use the normal price.</p><div class="grid3">' + K.field('Offer price', 'offer_price', +p.offer_price || '', 'number', { min: 0 }) + K.field('Pieces on offer', 'offer_qty', +p.offer_qty || '', 'number', { min: 0, hint: 'Changing this starts the count again.' }) + K.field('Offer ends (optional)', 'offer_ends', p.offer_ends || '', 'date') + '</div><p class="tiny">To end the offer early, clear the offer price and save.</p></details>' +
        K.field('What it powers (one line shown on the shop)', 'runs', p.runs, 'text', { ph: 'e.g. Lights, TV, fridge and Wi-Fi, day and night' }) +
        '<div class="flabel">Photos</div><div class="imgs" data-imgs></div><p class="tiny">The first photo is the main one. Products without photos show a clean illustration.</p>' +
        '<div class="flabel" style="margin-top:12px">Specifications</div><div class="specrows" data-specs></div><button class="btn sm" type="button" data-addspec>' + ic(I.plus) + 'Add specification</button>' +
        '<div style="height:12px"></div>' + K.field('Description', 'description', p.description, 'textarea') +
        '<div class="grid3">' + K.field('Warranty', 'warranty', p.warranty, 'text') + K.field('Badge', 'tag', p.tag, 'text', { ph: 'e.g. Best seller' }) + K.field('Unit', 'unit', p.unit, 'text') + '</div>' +
        '<div class="grid2">' + K.field('Power (W) for the solar calculator', 'watts', p.watts || '', 'number', { hint: 'Panels and inverters' }) + K.field('Storage (kWh) for the solar calculator', 'kwh', p.kwh || '', 'number', { hint: 'Batteries and power stations' }) + '</div>' +
        K.field('Show on the website', 'visible', p.visible, 'toggle') + K.field('Feature on the home page', 'featured', p.featured, 'toggle') + K.field('Charge VAT', 'vatable', p.vatable, 'toggle') +
        (moves.length ? '<div class="box" style="margin-top:14px"><h3>Stock movements</h3>' + K.table([{ k: 'created', label: 'Date', f: function (x) { return K.ds(x.created); } }, { k: 'reason', label: 'Reason' }, { k: 'ref', label: 'Ref' }, { k: 'user', label: 'By' }, { k: 'qty', label: 'Qty', n: 1, f: function (x) { return (x.qty > 0 ? '+' : '') + K.num(x.qty); } }], moves.slice(0, 20), { stack: false }) + '</div>' : '');
      var m = K.modal(id ? esc(p.name) : 'New product', body, (id ? '<a class="btn" target="_blank" rel="noopener" href="' + esc(p.url) + '">' + ic(I.ext) + 'View on site</a>' + (K.canProducts() ? '<button class="btn danger" data-del>Delete</button>' : '') : '') + '<button class="btn" data-mx>' + (K.canProducts() ? 'Cancel' : 'Close') + '</button>' + (K.canProducts() ? '<button class="btn pri" data-s>Save</button>' : ''), true);
      var drawImgs = function () { $('[data-imgs]', m).innerHTML = images.map(function (u, i) { return '<div class="im"><img src="' + esc(u) + '" alt=""><button type="button" data-rmi="' + i + '" aria-label="Remove">✕</button></div>'; }).join('') + '<button type="button" class="add" data-addimg>+ Add photo</button>'; };
      var drawSpecs = function () { $('[data-specs]', m).innerHTML = specs.map(function (s, i) { return '<div class="r"><input value="' + esc(s[0]) + '" data-sk="' + i + '" placeholder="e.g. Capacity"><input value="' + esc(s[1]) + '" data-sv="' + i + '" placeholder="e.g. 5.12 kWh"><button type="button" class="btn ghost sm" data-sx="' + i + '" aria-label="Remove">' + ic(I.x) + '</button></div>'; }).join(''); };
      drawImgs(); drawSpecs();
      // Package parts: items from the product list, with quantities; cost and margin follow live.
      var parts = (p.parts || []).map(function (x) { return { product_id: +x.product_id, qty: +x.qty }; });
      var sc = K.can('reports') || K.can('purchases');
      K.products().then(function (all) {
        var pick = all.filter(function (x) { return x.kind !== 'package' && +x.id !== +id; });
        var byId = {}; pick.forEach(function (x) { byId[x.id] = x; });
        var nameOf = function (x) { return x.name + (x.sku ? ' (' + x.sku + ')' : ''); };
        var dl = '<datalist id="pk-list">' + pick.map(function (x) { return '<option value="' + esc(nameOf(x)) + '">'; }).join('') + '</datalist>';
        var sum = function () {
          var cost = parts.reduce(function (a, r) { var x = byId[r.product_id]; return a + (x ? (+x.cost || 0) * (+r.qty || 0) : 0); }, 0);
          var price = +$('[name=price]', m).value || 0, box = $('[data-packsum]', m);
          var cf = $('[name=cost]', m); if (cf && $('[name=kind]', m).value === 'package') cf.value = Math.round(cost * 100) / 100;
          if (!parts.length) { box.textContent = 'No items yet.'; return; }
          box.innerHTML = sc ? 'Items cost <b>' + money(cost) + '</b> · Selling price <b>' + money(price) + '</b> · Margin <b>' + money(price - cost) + '</b>' + (price > 0 ? ' (' + Math.round((price - cost) / price * 100) + '%)' : '') : parts.length + ' item' + (parts.length === 1 ? '' : 's') + ' in this package.';
        };
        var drawParts = function () {
          $('[data-parts]', m).innerHTML = dl + (parts.length ? '<table class="t"><thead><tr><th>Item</th><th class="n">Qty</th><th>Unit</th>' + (sc ? '<th class="n">Cost each</th><th class="n">Cost</th>' : '') + '<th></th></tr></thead><tbody>' + parts.map(function (r, i) {
            var x = byId[r.product_id];
            return '<tr><td><input list="pk-list" data-pn="' + i + '" value="' + esc(x ? nameOf(x) : '') + '" placeholder="Search products" style="min-width:220px"></td><td class="n"><input type="number" min="0" step="any" data-pq="' + i + '" value="' + (r.qty || '') + '" style="width:80px"></td><td>' + esc(x ? x.unit || 'pc' : '') + '</td>' + (sc ? '<td class="n">' + (x ? money(x.cost || 0) : '') + '</td><td class="n">' + (x ? money((x.cost || 0) * (r.qty || 0)) : '') + '</td>' : '') + '<td><button class="btn sm" type="button" data-px="' + i + '" aria-label="Remove">✕</button></td></tr>';
          }).join('') + '</tbody></table>' : '');
          sum();
        };
        m.addEventListener('change', function (e) {
          var t = e.target;
          if (t.dataset.pn != null) { var hit = pick.filter(function (x) { return nameOf(x) === t.value || x.name === t.value; })[0]; if (hit) { parts[t.dataset.pn].product_id = +hit.id; drawParts(); } else K.toast('Pick an item from the list. Add it under Products first if it is new.', true); }
          if (t.dataset.pq != null) { parts[t.dataset.pq].qty = +t.value; drawParts(); }
        });
        m.addEventListener('click', function (e) {
          if (e.target.closest('[data-addpart]')) { parts.push({ product_id: 0, qty: 1 }); drawParts(); var ins = $$('[data-pn]', m); if (ins.length) ins[ins.length - 1].focus(); }
          var x = e.target.closest('[data-px]'); if (x) { parts.splice(+x.dataset.px, 1); drawParts(); }
        });
        var pr = $('[name=price]', m); if (pr) pr.addEventListener('input', sum);
        drawParts();
      });
      var kindSync = function () {
        var pk = $('[name=kind]', m).value === 'package';
        $('[data-packbox]', m).style.display = pk ? '' : 'none';
        var sr = $('[data-stockrow]', m); if (sr) sr.style.display = pk ? 'none' : '';
        var cf = $('[name=cost]', m); if (cf) { cf.disabled = pk; }
        var lw = $('[name=watts]', m), lk = $('[name=kwh]', m);
        if (lw && lw.closest('.f')) $('label', lw.closest('.f')).textContent = pk ? 'Inverter size (W), used to match site surveys' : 'Power (W) for the solar calculator';
        if (lk && lk.closest('.f')) $('label', lk.closest('.f')).textContent = pk ? 'Battery (kWh), used to match site surveys' : 'Storage (kWh) for the solar calculator';
      };
      $('[name=kind]', m).addEventListener('change', kindSync); kindSync();
      m.getParts = function () { return parts.filter(function (r) { return r.product_id && r.qty > 0; }); };
      m.addEventListener('click', function (e) {
        var t = e.target;
        if (t.closest('[data-addimg]')) K.pickImage().then(function (u) { images = images.concat(u); drawImgs(); });
        var r = t.closest('[data-rmi]'); if (r) { images.splice(+r.dataset.rmi, 1); drawImgs(); }
        if (t.closest('[data-addspec]')) { specs.push(['', '']); drawSpecs(); }
        var sx = t.closest('[data-sx]'); if (sx) { specs.splice(+sx.dataset.sx, 1); drawSpecs(); }
      });
      m.addEventListener('input', function (e) { var t = e.target; if (t.dataset.sk != null) specs[t.dataset.sk][0] = t.value; if (t.dataset.sv != null) specs[t.dataset.sv][1] = t.value; });
      var adj = $('[data-adj]', m);
      if (adj) adj.onclick = function () {
        var m2 = K.modal('Adjust stock', '<p class="tiny">Currently ' + K.num(p.stock) + ' in stock.</p><div class="grid2">' + K.field('Change by', 'qty', '', 'number', { hint: 'Use a minus for items going out, for example -2.' }) + K.field('Reason', 'reason', 'Stock count', 'select', { options: opts(['Stock count', 'Damaged', 'Returned by customer', 'Used on a job', 'Found', 'Other']) }) + '</div>' + K.field('Reference (optional)', 'ref', '', 'text'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save</button>');
        $('[data-go]', m2).onclick = function () { K.api('products/' + id + '/adjust', { body: K.read(m2) }).then(function () { K.closeModal(); K.closeModal(); K.toast('Stock updated'); productsCache = null; K.route(); setTimeout(function () { K.editProduct(id); }, 300); }).catch(K.fail); };
      };
      $('[data-s]', m).onclick = function () {
        var f = K.read(m); f.images = images; f.specs = specs.filter(function (s) { return s[0]; }).map(function (s) { return { k: s[0], v: s[1] }; });
        if (!f.name) { K.toast('Give the product a name.', true); return; }
        if (f.kind === 'package') { f.parts = m.getParts(); delete f.cost; delete f.stock; delete f.reorder; if (!f.parts.length) { K.toast('Add the items that make up this package.', true); return; } }
        if (f.min_price !== undefined && +f.min_price > 0 && +f.price > 0 && +f.min_price > +f.price) { K.toast('The lowest price cannot be above the selling price.', true); return; }
        if (f.min_price === '') f.min_price = 0;
        var go = function () { K.api('products' + (id ? '/' + id : ''), { body: f }).then(function () { K.closeModal(); K.toast('Saved. The website shop is updated.'); productsCache = null; if (onSaved) onSaved(); else if (K.mod === 'stock' || K.mod === 'packages') K.route(); }).catch(K.fail); };
        if (f.cost !== undefined && +f.cost > 0 && +f.price > 0 && +f.cost > +f.price) return K.confirm('The cost price (' + money(f.cost) + ') is higher than the selling price (' + money(f.price) + '), so each sale makes a loss. Save anyway?', 'Save anyway').then(function (y) { if (y) go(); });
        go();
      };
      var del = $('[data-del]', m);
      if (del) del.onclick = function () { K.confirm('Delete ' + esc(p.name) + '? If it is on past invoices it will be hidden instead.', 'Delete', true).then(function (y) { if (y) K.api('products/' + id, { method: 'DELETE' }).then(function (r) { K.closeModal(); K.toast(r.message || 'Deleted'); productsCache = null; K.route(); }).catch(K.fail); }); };
    }).catch(K.fail);
  };

  /* ------------------------------------------------------------ Packages: ready systems to quote in one click */
  // A package is one line on a quotation (its items listed under it), one price, and its own margin.
  // Sales quote it as it is; transport is added only outside the free delivery area.
  K.quotePackage = function (pk, extra, cust) {
    var lines = [{ product_id: pk.id, description: pk.name, qty: 1, price: pk.offer ? pk.offer.price : pk.price }].concat(extra || []);
    var d = { lines: lines, date: K.today(), due: K.add(K.today(), +K.me.settings.quote_valid || 7), meta: { project_type: 'Solar PV system', requirements: pk.name, kva: +pk.watts > 0 ? Math.round(pk.watts / 100) / 10 : '', install: 1 } };
    if (cust && cust.id) d.customer = cust;
    K.editDoc('quote', d);
  };
  K.V.packages = function (v) {
    var st = { q: '' };
    var draw = function () {
      K.products(true).then(function (ps) {
        var packs = ps.filter(function (p) { return p.kind === 'package'; }), prof = K.can('reports') || K.can('purchases'), edit = K.canProducts();
        var q = st.q.toLowerCase(), list = packs.filter(function (p) { return !q || (p.name + ' ' + (p.runs || '') + ' ' + (p.parts || []).map(function (x) { return x.name; }).join(' ')).toLowerCase().indexOf(q) > -1; });
        list.sort(function (a, b) { return (+a.watts || 0) - (+b.watts || 0) || a.price - b.price; });
        v.innerHTML = K.head('Packages', 'Ready systems at one price. Quote one in a click: the items are listed under it on the quotation and come out of stock when it is sold.',
          '<button class="btn" data-askq>Ask for a quotation</button>' + (edit ? '<button class="btn sun" data-np>' + ic(I.plus) + 'New package</button>' : '')) +
          '<div class="toolbar"><input type="search" placeholder="Search packages, items or what they power" data-q value="' + esc(st.q) + '" style="max-width:360px"></div>' +
          (list.length ? '<div class="pkgrid">' + list.map(function (p) {
            var price = p.offer ? p.offer.price : p.price, margin = price - (+p.cost || 0);
            return '<article class="pkcard">' +
              '<header><div><h3>' + esc(p.name) + '</h3>' + (p.runs ? '<p class="tiny">' + esc(p.runs) + '</p>' : '') + '</div>' + (p.visible ? '' : '<span class="pill">Not on website</span>') + '</header>' +
              '<div class="pkprice">' + (p.offer ? '<s>' + money(p.price) + '</s> ' : '') + '<b>' + money(price) + '</b>' + (p.offer ? ' <span class="pill sun">Offer: ' + K.num(p.offer.left) + ' left</span>' : '') + '</div>' +
              '<ul class="pkparts">' + (p.parts || []).map(function (x) { return '<li><span>' + K.num(x.qty) + ' ×</span> ' + esc(x.name) + '</li>'; }).join('') + '</ul>' +
              '<div class="pkfoot"><span class="tiny">' + (K.num(p.stock) > 0 ? K.num(p.stock) + ' can be supplied from stock' : 'Items to order from suppliers') + (+p.min_price > 0 ? ' · lowest ' + money(p.min_price) : '') + '</span>' + (prof && +p.cost > 0 ? '<span class="tiny">Margin <b>' + money(margin) + '</b> (' + (price > 0 ? Math.round(margin / price * 100) : 0) + '%)</span>' : '') + '</div>' +
              '<div class="acts"><button class="btn sun sm" data-qp="' + p.id + '">' + ic(I.plus) + 'Quote this</button>' + (edit ? '<button class="btn sm" data-ep="' + p.id + '">Edit</button><button class="btn sm" data-dp="' + p.id + '">Copy as a new package</button>' : '') + '<a class="btn sm ghost" target="_blank" rel="noopener" href="' + esc(p.url || '#') + '">On website</a></div>' +
              '</article>';
          }).join('') + '</div>' : '<div class="box empty"><p>' + (packs.length ? 'No package matches.' : 'No packages yet.') + '</p>' + (edit && !packs.length ? '<p class="tiny">Click <b>New package</b>, give it a name such as "DynaSmart 5 kVA", then add the panels, inverter, battery and accessories that go into it. You can also save any quotation\'s items as a package from the quotation itself.</p>' : '') + '</div>');
        var aq = $('[data-askq]', v); if (aq) aq.onclick = function () { K.askQuote(); };
        var byId = {}; packs.forEach(function (p) { byId[p.id] = p; });
        var np = $('[data-np]', v); if (np) np.onclick = function () { K.editProduct(0, 'package', { cat: (K.cats.filter(function (c) { return /kit|package/i.test(c.name + c.id); })[0] || K.cats[0] || {}).id }, draw); };
        var qi = $('[data-q]', v); qi.oninput = function () { st.q = qi.value; clearTimeout(qi._t); qi._t = setTimeout(function () { draw(); setTimeout(function () { var x = $('[data-q]', v); if (x) { x.focus(); x.setSelectionRange(x.value.length, x.value.length); } }, 0); }, 250); };
        $$('[data-qp]', v).forEach(function (b) { b.onclick = function () { K.quotePackage(byId[b.dataset.qp]); }; });
        $$('[data-ep]', v).forEach(function (b) { b.onclick = function () { K.editProduct(+b.dataset.ep, 'package', null, draw); }; });
        $$('[data-dp]', v).forEach(function (b) { b.onclick = function () {
          var o = byId[b.dataset.dp];
          K.editProduct(0, 'package', { name: o.name + ' (custom)', cat: o.cat, price: o.price, min_price: o.min_price, runs: o.runs, description: o.description, warranty: o.warranty, watts: o.watts, kwh: o.kwh, install_fee: o.install_fee, visible: 0, parts: (o.parts || []).map(function (x) { return { product_id: x.product_id, qty: x.qty }; }) }, draw);
        }; });
      }).catch(K.fail);
    };
    draw();
  };
  /* Price list import: read the file, show what will change, then apply. */
  K.importPrices = function () {
    var file = null;
    var m = K.modal('Import price list', '<p class="sub">Use an Excel (.xlsx) or CSV file. The first row names the columns, for example: <b>Item, Code, Selling price, Cost, Lowest price, Category, Unit</b>. Products are matched by code, then by name. New products are added hidden from the website until you check them.</p>' +
      '<div class="f"><label>Price list file</label><input type="file" accept=".xlsx,.csv" data-pf></div><p class="tiny"><a href="#" data-tpl>Download a blank price list</a></p><div data-pv></div>',
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go disabled>Import</button>');
    var send = function (confirm) {
      var fd = new FormData(); fd.append('file', file); if (confirm) fd.append('confirm', '1');
      return fetch(DESK.api + 'products/import', { method: 'POST', body: fd, headers: { 'X-WP-Nonce': DESK.nonce }, credentials: 'same-origin' }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); });
    };
    var list = function (rows, label) { return rows.length ? '<h3 style="margin:12px 0 6px">' + label + ' (' + rows.length + ')</h3><div style="max-height:180px;overflow:auto"><table class="t"><tbody>' + rows.slice(0, 200).map(function (r) { return '<tr><td>' + esc(r.name) + '</td><td class="tiny">' + esc(r.change) + '</td></tr>'; }).join('') + '</tbody></table></div>' : ''; };
    $('[data-tpl]', m).onclick = function (e) {
      e.preventDefault();
      var csv = 'Item,Code,Selling price,Cost,Lowest price,Category,Unit\n550 W mono solar panel,PNL-550,18500,14200,17800,Solar panels,pc\n6 mm solar cable,CBL-6,180,120,,Accessories,m\n';
      var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' })); a.download = 'Price list.csv'; a.click();
    };
    $('[data-pf]', m).onchange = function (e) {
      file = e.target.files[0]; if (!file) return;
      $('[data-pv]', m).innerHTML = '<p class="tiny">Reading ' + esc(file.name) + '…</p>';
      send(false).then(function (r) {
        var n = r.new.length + r.updated.length;
        $('[data-pv]', m).innerHTML = '<div class="notice' + (n ? ' ok' : '') + '">' + r.new.length + ' new, ' + r.updated.length + ' to update, ' + r.unchanged + ' already up to date' + (r.skipped.length ? ', ' + r.skipped.length + ' skipped' : '') + '.</div>' + list(r.new, 'New products') + list(r.updated, 'Changes') + (r.skipped.length ? '<h3 style="margin:12px 0 6px">Skipped</h3><ul class="tiny">' + r.skipped.slice(0, 50).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '');
        var go = $('[data-go]', m); go.disabled = !n; go.textContent = n ? 'Import ' + n + ' change' + (n === 1 ? '' : 's') : 'Nothing to import';
      }).catch(function (er) { $('[data-pv]', m).innerHTML = '<div class="notice err">' + esc(er && er.message ? er.message : 'The file could not be read.') + '</div>'; });
    };
    $('[data-go]', m).onclick = function () {
      var b = this; b.disabled = true;
      send(true).then(function (r) { K.closeModal(); K.toast(r.new.length + ' added, ' + r.updated.length + ' updated.'); productsCache = null; if (K.mod === 'stock') K.route(); }).catch(function (er) { b.disabled = false; K.fail(er); });
    };
  };

  /* Showroom: printable QR stand cards and the product feed for the WhatsApp / Facebook catalogue. */
  K.showroom = function (host) {
    host.innerHTML = '<div class="box"><p class="tiny">Loading…</p></div>';
    K.api('showroom-cards?as=list').then(function (cards) {
      var feed = (K.me.site || '/') + 'wp-json/soko/v1/catalogue-feed';
      host.innerHTML = '<div class="box"><h3>QR stand cards</h3><p class="sub">Tick the cards to print. Each prints on its own A6 page (105 × 148 mm): print on 300 gsm card and stand it next to the items. Customers scan with the phone camera.</p>' +
        '<div class="checklist">' + cards.map(function (c) { return '<label class="tog" style="display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid var(--line)"><input type="checkbox" data-ck="' + esc(c.key) + '"' + (/^(packages|whatsapp|shop)$/.test(c.key) ? ' checked' : '') + '><span><b>' + esc(c.title) + '</b>' + (c.count ? ' <span class="tiny">' + c.count + ' item' + (c.count === 1 ? '' : 's') + '</span>' : '') + '<br><span class="tiny">Opens ' + esc(c.url.replace(/^https?:\/\//, '').split('?')[0]) + '</span></span></label>'; }).join('') + '</div>' +
        '<div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn" data-all>Tick all</button><button class="btn sun" data-print>' + ic(I.eye) + 'Open cards to print (PDF)</button></div></div>' +
        '<div class="box"><h3>WhatsApp and Facebook catalogue</h3><p class="sub">This link lists every product shown on the website, with prices, photos and online offers. In Meta Commerce Manager, open your catalogue, then <b>Data sources</b> &gt; <b>Data feed</b> &gt; <b>Scheduled feed</b>, paste the link and set it to update daily. Products without a photo are left out, because Meta does not accept them.</p>' +
        '<div class="codebox" style="word-break:break-all">' + esc(feed) + '</div><div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn" data-cpf>Copy link</button><a class="btn" target="_blank" rel="noopener" href="' + esc(feed) + '">' + ic(I.dl) + 'Download the file</a></div></div>';
      $('[data-print]', host).onclick = function () {
        var keys = $$('[data-ck]', host).filter(function (c) { return c.checked; }).map(function (c) { return c.dataset.ck; });
        if (!keys.length) { K.toast('Tick at least one card.', true); return; }
        K.open('showroom-cards?cards=' + encodeURIComponent(keys.join(',')));
      };
      $('[data-all]', host).onclick = function () { var on = $$('[data-ck]', host).some(function (c) { return !c.checked; }); $$('[data-ck]', host).forEach(function (c) { c.checked = on; }); this.textContent = on ? 'Untick all' : 'Tick all'; };
      $('[data-cpf]', host).onclick = function () { navigator.clipboard.writeText(feed).then(function () { K.toast('Link copied'); }); };
    }).catch(K.fail);
  };

  K.catEditor = function (host) {
    var cats = JSON.parse(JSON.stringify(K.cats)), names = Object.keys(D.icons);
    var draw = function () {
      host.innerHTML = '<div class="box"><p class="sub">Categories group the shop, the mega menu and the reports. Groups become the columns in the menu.</p>' + cats.map(function (c, i) { return '<div class="grid3" style="grid-template-columns:44px minmax(0,1fr) minmax(0,1fr) auto;align-items:end;border-bottom:1px solid var(--line);padding:10px 0"><button class="thumbc" data-ico="' + i + '" title="Change icon" style="border:0">' + K.icon(c.icon, 28) + '</button>' + K.field('Name', 'n' + i, c.name, 'text') + K.field('Menu group', 'g' + i, c.group, 'text') + '<div class="acts" style="margin-bottom:12px"><button class="btn sm ghost" data-up="' + i + '" aria-label="Move up" title="Move up">' + ic(I.up) + '</button><button class="btn sm ghost" data-dn="' + i + '" aria-label="Move down" title="Move down">' + ic(I.down) + '</button><button class="btn sm ghost" data-rm="' + i + '" aria-label="Remove category" title="Remove category">' + ic(I.trash) + '</button></div></div>'; }).join('') +
        '<div class="acts" style="margin-top:12px"><button class="btn" data-add>' + ic(I.plus) + 'Add category</button><button class="btn pri" data-save>Save categories</button></div></div>' +
        (JSON.stringify(cats) !== JSON.stringify(K.cats) ? '<div class="unsaved"><span>You have unsaved category changes.</span><button class="btn sm" data-discard>Discard</button><button class="btn pri sm" data-save>Save categories</button></div>' : '');
    };
    var pull = function () { cats.forEach(function (c, i) { var n = $('[name=n' + i + ']', host), g = $('[name=g' + i + ']', host); if (n) c.name = n.value; if (g) c.group = g.value; }); };
    draw();
    host.oninput = function () { pull(); if (!host.querySelector('.unsaved')) host.insertAdjacentHTML('beforeend', '<div class="unsaved"><span>You have unsaved category changes.</span><button class="btn sm" data-discard>Discard</button><button class="btn pri sm" data-save>Save categories</button></div>'); };
    host.onclick = function (e) {
      var t = e.target.closest('button'); if (!t) return; pull();
      if (t.dataset.discard != null) { cats = JSON.parse(JSON.stringify(K.cats)); draw(); return; }
      if (t.dataset.add != null) { cats.push({ id: '', name: 'New category', icon: 'panel', group: 'More' }); draw(); }
      if (t.dataset.up) { var i = +t.dataset.up; if (i) { cats.splice(i - 1, 0, cats.splice(i, 1)[0]); draw(); } }
      if (t.dataset.dn) { var j = +t.dataset.dn; if (j < cats.length - 1) { cats.splice(j + 1, 0, cats.splice(j, 1)[0]); draw(); } }
      if (t.dataset.rm) {
        var ci = +t.dataset.rm, cc = cats[ci];
        K.products().then(function (ps) {
          var n = cc.id ? ps.filter(function (p) { return p.cat === cc.id; }).length : 0;
          if (n) { K.toast(cc.name + ' has ' + n + ' product' + (n > 1 ? 's' : '') + '. Move them to another category first.', true); return; }
          K.confirm('Remove the category <b>' + esc(cc.name) + '</b>? It disappears from the shop menu when you save.', 'Remove', true).then(function (y) { if (y) { cats.splice(ci, 1); draw(); } });
        });
      }
      if (t.dataset.ico) {
        var k = +t.dataset.ico, m = K.modal('Choose an icon', '<div class="iconpick">' + names.map(function (n) { return '<button data-pick="' + n + '" class="' + (cats[k].icon === n ? 'on' : '') + '">' + K.icon(n, 28) + '</button>'; }).join('') + '</div>');
        m.addEventListener('click', function (ev) { var b = ev.target.closest('[data-pick]'); if (b) { cats[k].icon = b.dataset.pick; K.closeModal(); draw(); } });
      }
      if (t.dataset.save != null) K.api('categories', { body: cats }).then(function (r) { K.cats = r; K.toast('Categories saved'); draw(); }).catch(K.fail);
    };
  };

  /* ================================================================ PURCHASES */
  K.V.purchases = function (v) {
    Promise.all([K.api('purchases'), K.api('suppliers')]).then(function (res) {
      var pos = res[0], sup = res[1];
      v.innerHTML = K.head('Purchases', 'Order stock from suppliers. When goods arrive, receive the order and stock goes up automatically.', '<button class="btn" data-ns>' + ic(I.plus) + 'Supplier</button><button class="btn sun" data-np>' + ic(I.plus) + 'Purchase order</button>') +
        '<div class="kpis"><div class="kpi link" data-scroll="Purchase orders"><small>On order</small><b>' + money(pos.filter(function (p) { return p.status === 'ordered'; }).reduce(function (a, p) { return a + +p.total; }, 0)) + '</b></div><div class="kpi link" data-go="#reports" data-set=\'{"rep": {"type": "payables", "p": "month"}}\'><small>Received this month</small><b>' + money(pos.filter(function (p) { return p.status === 'received' && String(p.received).slice(0, 7) === K.today().slice(0, 7); }).reduce(function (a, p) { return a + +p.total; }, 0)) + '</b></div><div class="kpi link" data-scroll="Suppliers"><small>Suppliers</small><b>' + sup.length + '</b></div></div>' +
        '<div class="box"><h3>Purchase orders</h3>' + K.table([{ k: 'number', label: 'Order', f: function (p) { return '<b class="mono">' + esc(p.number) + '</b>'; } }, { k: 'supplier', label: 'Supplier' }, { k: 'date', label: 'Date', f: function (p) { return K.ds(p.date); } }, { k: 'x', label: 'Items', f: function (p) { return esc((p.items || []).map(function (l) { return K.num(l.qty) + (l.unit && l.unit !== 'Pcs' ? ' ' + l.unit : ' ×') + ' ' + l.name; }).join(', ')); } }, { k: 'total', label: 'Total', n: 1, f: function (p) { return money(p.total) + (+p.total - (+p.paid || 0) > 0.5 ? '<br><small class="down">' + money(p.total - (p.paid || 0)) + ' to pay</small>' : ''); } }, { k: 'status', label: 'Status', f: function (p) { return K.badge(p.status) + (p.status === 'ordered' ? ' <button class="btn sm" data-rc="' + p.id + '">Receive</button>' : ''); } }], pos, { empty: 'No purchase orders yet', click: 1 }) + '</div>' +
        '<div class="box"><h3>Suppliers</h3>' + K.table([{ k: 'name', label: 'Supplier', f: function (s) { return '<b>' + esc(s.name) + '</b>'; } }, { k: 'contact', label: 'Contact' }, { k: 'phone', label: 'Phone', f: function (s) { return esc(K.phone(s.phone)); } }, { k: 'email', label: 'Email' }, { k: 'kra', label: 'KRA PIN' }], sup, { click: 1, empty: 'No suppliers yet' }) + '</div>';
      $('[data-ns]', v).onclick = function () { K.editSupplier(null); };
      var inBox = function (tr, title) { var h = tr.closest('.box') && tr.closest('.box').querySelector('h3'); return h && h.textContent.trim() === title; };
      $$('[data-row]', v).filter(function (tr) { return inBox(tr, 'Suppliers'); }).forEach(function (tr) { tr.onclick = function () { K.editSupplier(sup.filter(function (s) { return s.id == tr.dataset.row; })[0]); }; });
      $$('[data-row]', v).filter(function (tr) { return inBox(tr, 'Purchase orders'); }).forEach(function (tr) { tr.addEventListener('click', function (e) { if (e.target.closest('button')) return; var po = pos.filter(function (p) { return p.id == tr.dataset.row; })[0]; if (po) K.openPO(po); }); });
      $$('[data-rc]', v).forEach(function (b) { b.onclick = function () { var po = pos.filter(function (p) { return p.id == b.dataset.rc; })[0]; var m = K.modal('Receive ' + esc(po.number), '<p>Enter what arrived. Anything still to come moves to a new order.</p><table class="lines"><thead><tr><th>Item</th><th class="n">Ordered</th><th class="n">Arrived</th><th class="n">Of these, broken</th></tr></thead><tbody>' + (po.items || []).map(function (l, i) { return '<tr><td>' + esc(l.name) + '</td><td class="n">' + K.num(l.qty) + (l.unit && l.unit !== 'Pcs' ? ' ' + esc(l.unit) : '') + '</td><td class="n"><input type="number" min="0" max="' + (+l.qty) + '" step="any" value="' + (+l.qty) + '" data-rq="' + i + '" style="width:90px" aria-label="Arrived: ' + esc(l.name) + '"></td><td class="n"><input type="number" min="0" step="any" value="" placeholder="0" data-rd="' + i + '" style="width:80px" aria-label="Broken: ' + esc(l.name) + '"></td></tr>'; }).join('') + '</tbody></table><div data-dmg hidden>' + K.field('What is wrong with the broken items?', 'damage_note', '', 'text', { ph: 'e.g. 2 panels with cracked glass' }) + '<div class="f"><span class="flabel">Photo of the damage</span><button class="btn sm" type="button" data-dph>Add photo</button> <small class="tiny" data-dphl></small></div><p class="tiny">Broken items are not added to stock, stay owed by the supplier, and a debit note is prepared for them.</p></div><p class="tiny">Already paid to the supplier: <b>' + money(po.paid || 0) + '</b> of ' + money(po.total) + '. Still to pay: <b>' + money(Math.max(0, po.total - (po.paid || 0))) + '</b>.</p><div class="grid2">' + K.field('Pay the supplier now (optional)', 'pay_now', '', 'number', { hint: 'Leave blank if you will pay later.' }) + K.field('Paid from', 'method', 'bank', 'select', { options: K.withBanks([['bank', 'Bank transfer'], ['mpesa', 'M-Pesa'], ['cash', 'Cash'], ['cheque', 'Cheque']]) }) + '</div><div class="grid2">' + K.field('Date received', 'date', K.today(), 'date', { hint: 'Cost prices become the average of stock on hand and this order.' }) + K.field('Supplier invoice number', 'supplier_inv', '', 'text', { hint: 'For the VAT return' }) + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Receive into stock</button>'); var dmgBox = $('[data-dmg]', m), dphoto = ''; $$('[data-rd]', m).forEach(function (i) { i.oninput = function () { dmgBox.hidden = !$$('[data-rd]', m).some(function (x) { return +x.value > 0; }); }; }); $('[data-dph]', m).onclick = function () { K.pickImage().then(function (u) { if (u) { dphoto = u; $('[data-dphl]', m).textContent = 'Photo added'; } }); }; $('[data-go]', m).onclick = function () { var rb = K.read(m); rb.qty = {}; rb.damaged = {}; rb.damage_photo = dphoto; $$('[data-rq]', m).forEach(function (i) { rb.qty[i.dataset.rq] = i.value; }); $$('[data-rd]', m).forEach(function (i) { if (+i.value > 0) rb.damaged[i.dataset.rd] = +i.value; }); K.api('purchases/' + po.id + '/receive', { body: rb }).then(function (r) { K.closeModal(); K.toast(r.message); productsCache = null; K.route(); }).catch(K.fail); }; }; });
      $('[data-np]', v).onclick = function () { K.newPO({ sup: sup }); };
    }).catch(K.fail);
  };
  /** New purchase order. o.for preselects the project; o.lines prefills items (product_id or name, qty, cost, quoted). */
  K.UNITS = ['Pcs', 'Metres', 'Rolls', 'Packets', 'Boxes', 'Sheets', 'Lengths', 'Sets', 'Pairs', 'Litres', 'Kg'];
  /** Unit for a product, written the way the order and documents show it. */
  K.unitOf = function (p) { var u = String((p && p.unit) || '').trim(), m = { pc: 'Pcs', pcs: 'Pcs', piece: 'Pcs', pieces: 'Pcs', unit: 'Pcs', m: 'Metres', metre: 'Metres', meter: 'Metres', metres: 'Metres', meters: 'Metres', roll: 'Rolls', packet: 'Packets', pkt: 'Packets', box: 'Boxes', sheet: 'Sheets', set: 'Sets', pair: 'Pairs', l: 'Litres', litre: 'Litres', kg: 'Kg', length: 'Lengths' }; return m[u.toLowerCase()] || u || 'Pcs'; };
  /** New purchase order. o.for preselects the project; o.lines prefills items (product_id or name, qty, unit, cost, quoted). */
  K.newPO = function (o) {
    o = o || {};
    Promise.all([K.products(), K.forTargets(), K.api('sprices').catch(function () { return []; }), o.sup ? Promise.resolve(o.sup) : K.api('suppliers')]).then(function (pr) {
      var ps = pr[0], tg = pr[1] || [], sp = pr[2] || [], sup = pr[3] || [];
      if (!sup.length) { K.toast('Add a supplier first, under Purchases.', true); return; }
      var goods = ps.filter(function (p) { return p.kind === 'product'; });
      var byName = function (n) { n = String(n || '').trim().toLowerCase(); return goods.filter(function (p) { return String(p.name).trim().toLowerCase() === n; })[0]; };
      var blank = function () { return { product_id: '', name: '', qty: '', unit: 'Pcs', cost: '', 'for': '', include: true }; };
      var lines = o.lines && o.lines.length ? o.lines.map(function (l) { var p = +l.product_id ? goods.filter(function (x) { return +x.id === +l.product_id; })[0] : byName(l.name); return { product_id: p ? p.id : '', name: p ? p.name : (l.name || ''), qty: l.qty || 1, unit: l.unit || (p ? K.unitOf(p) : 'Pcs'), cost: l.cost || '', 'for': '', quoted: l.quoted || 0, include: l.include !== false, got: l.got || 0, quotedQty: l.quotedQty || 0 }; }) : [blank()];
      var lastPrice = function (sid, pid, name) { var r = sp.filter(function (x) { return +x.supplier_id === +sid && (pid ? +x.product_id === +pid : String(x.item || '').toLowerCase() === String(name || '').toLowerCase()); })[0]; return r ? r.price : ''; };
      var typedNames = sp.filter(function (x) { return !+x.product_id && x.item; }).map(function (x) { return x.item; }).filter(function (n, i, a) { return a.indexOf(n) === i && !byName(n); });
      var m = K.modal(o.title || 'New purchase order', (o.note ? '<div class="notice info">' + o.note + '</div>' : '') +
        '<div class="grid3">' + K.field('Supplier', 'supplier_id', sup[0].id, 'select', { options: sup.map(function (s) { return [s.id, s.name]; }) }) + K.field('Order date', 'date', K.today(), 'date') + K.field('Expected', 'expected', '', 'date') + '</div>' +
        '<div class="f"><label>For</label>' + K.forSelect('for', o['for'] || '', tg, 'Stock (not for a project)') + '<span class="hint">The client\'s invoice or project this order is for. Its cost counts against that project\'s profit.</span></div>' +
        '<datalist id="po-items">' + goods.map(function (p) { return '<option value="' + esc(p.name) + '">'; }).join('') + typedNames.map(function (n) { return '<option value="' + esc(n) + '">'; }).join('') + '</datalist>' +
        '<datalist id="po-units">' + K.UNITS.map(function (u) { return '<option value="' + u + '">'; }).join('') + '</datalist>' +
        '<div class="scroll"><table class="lines poitems"><thead><tr><th></th><th>Item</th><th class="n">Qty</th><th>Unit</th><th class="n">Price per unit</th><th class="n">Amount</th><th></th></tr></thead><tbody data-pl></tbody></table></div>' +
        '<button class="btn sm" data-al>' + ic(I.plus) + 'Add item</button>' + K.field('Prices include VAT', 'vat_included', 1, 'toggle') + K.field('Notes', 'notes', '', 'textarea') + '<div class="totbar"><span class="tiny">Type to find an item, or type a new one. Quantities can be in metres, packets, rolls or pieces, and can have decimals (1.5).</span><span>Total <b data-pt>' + money(0) + '</b></span></div>',
        '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Create order</button>', true);
      var sid = function () { return ($('[name=supplier_id]', m) || {}).value; };
      var total = function () { return lines.reduce(function (a, l) { return a + (l.include === false ? 0 : (+l.qty || 0) * (+l.cost || 0)); }, 0); };
      var amt = function (i) { var c = $('[data-la="' + i + '"]', m); if (c) c.textContent = (+lines[i].qty && +lines[i].cost) ? money(+lines[i].qty * +lines[i].cost) : '—'; $('[data-pt]', m).textContent = money(total()); };
      var draw = function () {
        $('[data-pl]', m).innerHTML = lines.map(function (l, i) {
          var isNew = !l.product_id && String(l.name || '').trim();
          return '<tr' + (l.include === false ? ' class="off"' : '') + '><td class="ck"><input type="checkbox" data-li="' + i + '"' + (l.include === false ? '' : ' checked') + ' aria-label="Order this item"></td><td class="d"><input data-ln="' + i + '" list="po-items" value="' + esc(l.name) + '" placeholder="Type to find, or type a new item" aria-label="Item">' +
            '<div class="lnx">' + (isNew ? '<label><input type="checkbox" data-lsave="' + i + '"' + (l.save ? ' checked' : '') + '> New item: save to products</label>' : (l.product_id ? '<span class="tiny">In products</span>' : '')) +
            (l.quotedQty ? '<span class="tiny' + (l.got >= l.quotedQty ? ' up' : '') + '">' + (l.got >= l.quotedQty ? 'Already got ' + K.num(l.got) + ' of ' + K.num(l.quotedQty) : l.got > 0 ? 'Got ' + K.num(l.got) + ' of ' + K.num(l.quotedQty) + ' quoted' : K.num(l.quotedQty) + ' on the quotation') + '</span>' : '') + (l.quoted ? '<span class="tiny">Cost estimate ' + money(l.quoted) + ' a unit</span>' : '') +
            (l.showFor || l['for'] ? '<span style="flex:1;min-width:220px">' + K.forSelect('', l['for'], tg, 'Same as the order', 'data-lf="' + i + '"') + '</span>' : '<a href="#" class="tiny" data-lfo="' + i + '">For a different project?</a>') + '</div></td>' +
            '<td class="q"><input type="number" min="0" step="any" value="' + esc(l.qty) + '" data-lq="' + i + '" aria-label="Quantity" placeholder="0"></td>' +
            '<td class="u"><input list="po-units" value="' + esc(l.unit || 'Pcs') + '" data-lu="' + i + '" aria-label="Unit" style="width:96px"></td>' +
            '<td class="p"><input type="number" min="0" step="any" value="' + esc(l.cost) + '" data-lc="' + i + '" aria-label="Price per unit" placeholder="0"></td>' +
            '<td class="a" data-la="' + i + '">' + ((+l.qty && +l.cost) ? money(+l.qty * +l.cost) : '—') + '</td>' +
            '<td><button class="btn ghost sm" data-lx="' + i + '" aria-label="Remove">' + ic(I.x) + '</button></td></tr>';
        }).join('');
        $('[data-pt]', m).textContent = money(total());
      };
      lines.forEach(function (l) { if (!l.cost) l.cost = lastPrice(sid(), l.product_id, l.name) || ((goods.filter(function (x) { return +x.id === +l.product_id; })[0] || {}).cost) || ''; });
      draw();
      m.addEventListener('change', function (e) {
        var t = e.target;
        if (t.dataset.ln != null) {
          var k = +t.dataset.ln, p = byName(t.value);
          lines[k].name = p ? p.name : t.value; lines[k].product_id = p ? p.id : '';
          if (p) lines[k].unit = K.unitOf(p);
          if (!+lines[k].cost) lines[k].cost = lastPrice(sid(), p ? p.id : 0, t.value) || (p ? p.cost : '') || '';
          draw(); var q = $('[data-lq="' + k + '"]', m); if (q && !+lines[k].qty) q.focus();
        }
        if (t.dataset.lf != null) lines[+t.dataset.lf]['for'] = t.value;
        if (t.dataset.lsave != null) lines[+t.dataset.lsave].save = t.checked;
        if (t.dataset.lu != null) lines[+t.dataset.lu].unit = t.value;
        if (t.dataset.li != null) { lines[+t.dataset.li].include = t.checked; draw(); }
      });
      m.addEventListener('input', function (e) { var t = e.target; if (t.dataset.lq != null) { lines[t.dataset.lq].qty = t.value; amt(+t.dataset.lq); } if (t.dataset.lc != null) { lines[t.dataset.lc].cost = t.value; amt(+t.dataset.lc); } });
      m.addEventListener('click', function (e) {
        if (e.target.closest('[data-al]')) { lines.push(blank()); draw(); var ins = $$('[data-ln]', m); if (ins.length) ins[ins.length - 1].focus(); }
        var fo = e.target.closest('[data-lfo]'); if (fo) { e.preventDefault(); lines[+fo.dataset.lfo].showFor = true; draw(); }
        var x = e.target.closest('[data-lx]'); if (x) { lines.splice(+x.dataset.lx, 1); if (!lines.length) lines.push(blank()); draw(); }
      });
      $('[data-s]', m).onclick = function () {
        var f = K.read(m), ord = f['for'] || '';
        var use = lines.filter(function (l) { return l.include !== false && (l.product_id || String(l.name || '').trim()); });
        if (!use.length) { K.toast('Tick or add at least one item to order.', true); return; }
        if (use.some(function (l) { return !(+l.qty > 0); })) { K.toast('Enter the quantity on every item.', true); return; }
        if (use.some(function (l) { return !(+l.cost > 0); })) { K.toast('Enter the price per unit on every ticked item.', true); return; }
        f.lines = use.map(function (l) { return { product_id: l.product_id || 0, name: l.name || '', qty: l.qty, unit: l.unit || 'Pcs', cost: l.cost, save: l.save ? 1 : 0, 'for': l['for'] || ord }; });
        K.api('purchases', { body: f }).then(function (r) { K.closeModal(); K.toast(r.number + ' created'); if (o.done) o.done(r); else K.route(); }).catch(K.fail);
      };
    });
  };
  /** Order materials for a project: a purchase order already filled with what the quotation planned and is still to get. */
  K.orderForProject = function (o) {
    var skip = /\b(deposit|install|installation|commission|commissioning|labou?r|workmanship|transport|survey|service|wiring|delivery)\b/i;
    var open = function (lines, target, label) {
      if (lines.length && !lines.some(function (l) { return l.include !== false; })) K.toast('Everything on the quotation is already bought or issued. Tick an item to order more of it.');
      K.newPO({ 'for': target, lines: lines, title: 'Order materials' + (label ? ': ' + esc(label) : ''), note: 'Every item on the quotation is listed. Ticked items are still to get, at the quantity still needed; items already bought or issued are unticked. Untick anything you will take from the store, set today\'s price per unit, then create the order.', done: o.done });
    };
    if (o.job) {
      var lines = (o.rows || []).filter(function (r) { return r.quoted_qty > 0 && !r.accessories; }).map(function (r) { var need = Math.max(0, Math.round((r.quoted_qty - (r.actual_qty || 0)) * 100) / 100); return { product_id: +r.product_id || '', name: r.item, unit: r.unit || '', got: +r.actual_qty || 0, quotedQty: r.quoted_qty, include: need > 0, qty: need || r.quoted_qty, quoted: r.quoted_qty ? Math.round(r.quoted / r.quoted_qty) : 0 }; });
      return open(lines, 'job:' + o.job, o.label);
    }
    var d = o.doc, from = function (doc) {
      return K.products().then(function (ps) {
        var pmx = {}; ps.forEach(function (x) { pmx[x.id] = x; }); return K.expandParts(doc.lines, pmx).filter(function (l) { var p = +l.product_id ? ps.filter(function (x) { return +x.id === +l.product_id; })[0] : null; return p ? p.kind === 'product' : !skip.test(l.description || ''); }).map(function (l) { var p = +l.product_id ? ps.filter(function (x) { return +x.id === +l.product_id; })[0] : null; return { product_id: p ? p.id : '', name: p ? p.name : l.description, qty: +l.qty || 1, unit: l.unit && l.unit !== 'Lot' ? l.unit : '', quoted: p && +p.cost ? +p.cost : 0 }; });
      });
    };
    from(d).then(function (lines) {
      if (lines.length || !(d.parent && d.parent.id)) return lines;
      return K.api('docs/' + d.parent.id).then(from); // a deposit invoice carries one line: use its quotation's items
    }).then(function (lines) { open(lines, 'inv:' + d.id, (d.customer && d.customer.name ? d.customer.name + ' · ' : '') + d.number); }).catch(K.fail);
  };
  K.editSupplier = function (s) {
    s = s || {};
    var m = K.modal(s.id ? esc(s.name) : 'New supplier', '<div class="grid2">' + K.field('Name', 'name', s.name, 'text') + K.field('Contact person', 'contact', s.contact, 'text') + '</div><div class="grid3">' + K.field('Phone', 'phone', K.phone(s.phone), 'tel') + K.field('Email', 'email', s.email, 'email') + K.field('KRA PIN', 'kra', s.kra, 'text') + '</div>' + K.field('Notes', 'notes', s.notes, 'textarea'), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Save</button>');
    $('[data-s]', m).onclick = function () { K.api('suppliers' + (s.id ? '/' + s.id : ''), { body: K.read(m) }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }).catch(K.fail); };
  };

  /* ================================================================ EXPENSES */
  var expState = { p: 'month' };
  K.V.expenses = function (v) {
    var pr = period(expState.p);
    K.api('expenses?from=' + pr[0] + '&to=' + pr[1]).then(function (rows) {
      var by = {}; rows.forEach(function (r) { by[r.category] = (by[r.category] || 0) + +r.amount; });
      var arr = Object.keys(by).map(function (k) { return [k, by[k], 'var(--sun)']; }).sort(function (a, b) { return b[1] - a[1]; });
      v.innerHTML = K.head('Expenses', 'Record a cost in seconds: amount, category, how it was paid and a photo of the receipt.', '<select data-p style="width:auto">' + [['month', 'This month'], ['last', 'Last month'], ['quarter', 'This quarter'], ['year', 'This year']].map(function (o) { return '<option value="' + o[0] + '"' + (expState.p === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select><button class="btn sun" data-ne>' + ic(I.plus) + 'Add expense</button>') +
        '<div class="cols"><div class="box">' + K.table([{ k: 'date', label: 'Date', f: function (r) { return K.ds(r.date); } }, { k: 'category', label: 'Category' }, { k: 'description', label: 'Description', f: function (r) { return esc(r.description) + (r.receipt ? ' <a href="' + esc(r.receipt) + '" target="_blank" rel="noopener" class="tiny">receipt</a>' : ''); } }, { k: 'method', label: 'Paid by', f: function (r) { return r.unpaid ? (r.owed > 0 ? K.badge('unpaid', 'Owed ' + money(r.owed)) : K.badge('paid', 'Bill paid')) : esc(K.method(r.method)); } }, { k: 'amount', label: 'Amount', n: 1, f: function (r) { return money(r.amount); } }], rows, { click: 1, empty: 'No expenses in this period' }) + '</div>' +
        '<div class="box link" data-go="#reports" data-set=\'{"rep":{"type":"expenses","p":"month"}}\'><h3>Where the money went</h3><p class="sub">' + K.d(pr[0]) + ' to ' + K.d(pr[1]) + ' · ' + money(rows.reduce(function (a, r) { return a + +r.amount; }, 0)) + '</p>' + (arr.length ? K.bars(arr) : '<div class="empty">Nothing yet</div>') + '</div></div>';
      $('[data-p]', v).onchange = function (e) { expState.p = e.target.value; K.V.expenses(v); };
      $('[data-ne]', v).onclick = function () { K.editExpense(null); };
      $$('[data-row]', v).forEach(function (tr) { tr.onclick = function () { K.editExpense(rows.filter(function (r) { return r.id == tr.dataset.row; })[0]); }; });
    }).catch(K.fail);
  };
  K.openPO = function (po) {
    var bal = Math.max(0, (+po.total || 0) - (+po.paid || 0)), canPay = K.can('reports') || K.can('settings') || K.can('expenses');
    var m = K.modal(esc(po.number) + ' · ' + esc(po.supplier || 'Supplier'),
      '<dl class="kv"><dt>Ordered</dt><dd>' + K.d(po.date) + '</dd><dt>Status</dt><dd>' + K.badge(po.status) + (po.received ? ' ' + K.d(po.received) : '') + '</dd>' + (po.notes ? '<dt>Notes</dt><dd>' + esc(po.notes) + '</dd>' : '') + '</dl>' +
      '<div class="scroll"><table class="lines"><thead><tr><th>Item</th><th class="n">Qty</th><th class="n">Unit cost</th><th class="n">Amount</th></tr></thead><tbody>' + (po.items || []).map(function (l) { return '<tr><td>' + esc(l.name) + '</td><td class="n">' + K.num(l.qty) + '</td><td class="n">' + K.moneyx(l.cost, 1) + '</td><td class="n">' + K.moneyx(l.qty * l.cost, 1) + '</td></tr>'; }).join('') + '</tbody></table></div>' +
      '<div class="tot"><div class="g"><span>Total</span><span>' + money(po.total) + '</span></div><div><span>Paid or credited</span><span>' + money(po.paid || 0) + '</span></div><div><b>Still to pay</b><b>' + money(bal) + '</b></div></div>' +
      (bal > 0 && canPay ? '<h3 style="margin-top:14px">Record a supplier payment</h3><div class="grid3">' + K.field('Amount', 'amount', Math.ceil(bal), 'number') + K.field('Date', 'date', K.today(), 'date') + K.field('Method', 'method', 'bank', 'select', { options: K.withBanks([['bank', 'Bank transfer'], ['mpesa', 'M-Pesa'], ['cash', 'Cash'], ['cheque', 'Cheque']]) }) + '</div>' : ''),
      '<button class="btn" data-popdf>' + ic(I.dl) + 'Purchase order PDF</button>' + (po.status === 'received' ? '<button class="btn" data-asg>Charge items to a project</button><button class="btn" data-rt>Return items to supplier</button>' : '') + (po.status !== 'received' && !(+po.paid > 0) ? '<button class="btn danger" data-pcx>Cancel order</button>' : '') + '<button class="btn" data-mx>Close</button>' + (bal > 0 && canPay ? '<button class="btn pri" data-pp>Save payment</button>' : ''), true);
    $('[data-popdf]', m).onclick = function () { K.open('purchases/' + po.id + '/po.pdf'); };
    var pcx = $('[data-pcx]', m);
    if (pcx) pcx.onclick = function () { K.confirm('Cancel ' + esc(po.number) + '? It has not arrived and nothing is paid on it.', 'Cancel order', true).then(function (y) { if (y) K.api('purchases/' + po.id, { method: 'DELETE' }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); }); };
    var asg = $('[data-asg]', m);
    if (asg) asg.onclick = function () {
      K.forTargets().then(function (tg) {
        var free = (po.items || []).map(function (l, k) { return { l: l, k: k }; }).filter(function (x) { return !(+x.l.job_id > 0) && !(+po.job_id > 0 && x.l.job_id === undefined); });
        if (!free.length) { K.toast('Every item on this order is already charged to a project.'); return; }
        var ma = K.modal('Charge items from ' + esc(po.number) + ' to a project', '<p class="sub">Items you choose leave stock and their cost counts against the project\'s profit.</p>' +
          '<div class="f"><label>Project or invoice</label>' + K.forSelect('for', '', tg, 'Choose') + '</div>' +
          free.map(function (x) { return '<label style="display:flex;gap:8px;align-items:center;margin:6px 0"><input type="checkbox" data-ak="' + x.k + '" checked> ' + K.num(x.l.qty) + ' × ' + esc(x.l.name) + '</label>'; }).join(''),
          '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Charge to project</button>');
        $('[data-go]', ma).onclick = function () {
          var ref = ($('[name=for]', ma) || {}).value; if (!ref) { K.toast('Choose the project or invoice.', true); return; }
          var body = { lines: {} }; $$('[data-ak]', ma).forEach(function (c) { if (c.checked) body.lines[c.dataset.ak] = ref; });
          K.api('purchases/' + po.id + '/assign', { body: body }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail);
        };
      });
    };
    var rt = $('[data-rt]', m);
    if (rt) rt.onclick = function () {
      var mr = K.modal('Return items from ' + esc(po.number), '<p class="sub">Stock goes down and the supplier bill is reduced by what the items cost.</p><table class="lines"><thead><tr><th>Item</th><th class="n">Received</th><th class="n">Sending back</th></tr></thead><tbody>' + (po.items || []).map(function (l, i) { return l.product_id ? '<tr><td>' + esc(l.name) + '</td><td class="n">' + K.num(l.qty) + (l.unit && l.unit !== 'Pcs' ? ' ' + esc(l.unit) : '') + '</td><td class="n"><input type="number" min="0" max="' + (+l.qty) + '" step="any" placeholder="0" data-rtq="' + i + '" style="width:90px" aria-label="Returning: ' + esc(l.name) + '"></td></tr>' : ''; }).join('') + '</tbody></table><div class="grid2">' + K.field('Date', 'date', K.today(), 'date') + K.field('Reason', 'reason', '', 'text', { ph: 'e.g. Damaged on arrival' }) + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Record return</button>');
      $('[data-go]', mr).onclick = function () { var f = K.read(mr); f.qty = {}; $$('[data-rtq]', mr).forEach(function (i) { if (+i.value > 0) f.qty[i.dataset.rtq] = +i.value; }); K.api('purchases/' + po.id + '/return', { body: f }).then(function (r) { K.closeModal(); K.toast(r.message); productsCache = null; K.route(); }).catch(K.fail); };
    };
    var pp = $('[data-pp]', m);
    if (pp) pp.onclick = function () { K.api('purchases/' + po.id + '/pay', { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
  };
  K.editExpense = function (x) {
    x = x || { date: K.today(), method: 'M-Pesa', category: (K.me.settings.expense_cats || [])[0] };
    var receipt = x.receipt || '';
    var m = K.modal(x.id ? 'Edit expense' : 'Add expense', '<div class="grid2">' + K.field('Amount', 'amount', x.amount || '', 'number') + K.field('Date', 'date', x.date, 'date') + '</div><div class="grid2">' + K.field('Category', 'category', x.category, 'select', { options: opts((K.me.settings.expense_cats || ['Other']).concat(['Equipment or vehicle bought (kept as an asset)'])) }) + K.field('Paid by', 'method', x.method, 'select', { options: K.withBanks(opts(['M-Pesa', 'Bank', 'Cash', 'Card', 'Cheque', 'Not paid yet'])).concat([['Paid personally', 'Paid personally (pay back later)']]), hint: 'Choose "Not paid yet" for a bill you will pay later, or "Paid personally" when you paid from your own phone or pocket: it shows under claims to pay you back.' }) + '</div>' + K.field('Description', 'description', x.description, 'text') + '<div class="grid2">' + K.field('Reference or transaction code', 'reference', x.reference, 'text') + K.field('VAT included (for the VAT return)', 'vat', x.vat || '', 'number', { hint: 'Only when you have a VAT receipt.' }) + '</div><div class="grid2">' + K.field('Supplier', 'supplier', x.supplier || '', 'text') + K.field('Supplier KRA PIN', 'supplier_pin', x.supplier_pin || '', 'text', { hint: 'Needed to claim the VAT.' }) + '</div><div class="flabel">Receipt photo</div><div class="imgs" data-r></div>',
      (x.id && x.method !== 'Petty cash' ? '<button class="btn danger" data-del>Delete</button>' : '') + (x.id ? '<button class="btn" data-pv>' + ic(I.dl) + 'Payment voucher</button>' : '') + (x.id && x.owed > 0 ? '<button class="btn sun" data-payb>Pay ' + money(x.owed) + '</button>' : '') + '<button class="btn" data-mx>Cancel</button>' + (x.method === 'Petty cash' ? '' : '<button class="btn pri" data-s>Save</button>'));
    var pvb = $('[data-pv]', m); if (pvb) pvb.onclick = function () { K.open('expenses/' + x.id + '/voucher.pdf'); };
    if (x.method === 'Petty cash') { var pn = document.createElement('div'); pn.className = 'notice'; pn.textContent = 'Petty cash payment' + (x.status ? ' (' + x.status.toLowerCase() + ')' : '') + '. It is changed or removed under Petty cash, before it is surrendered.'; var db0 = $('.db', m); if (db0) db0.insertBefore(pn, db0.firstChild); }
    var pb = $('[data-payb]', m);
    if (pb) pb.onclick = function () {
      var mp = K.modal('Pay ' + esc(x.supplier || 'supplier'), '<p class="sub">' + esc(x.category) + (x.description ? ': ' + esc(x.description) : '') + ' · still to pay ' + money(x.owed) + '</p><div class="grid3">' + K.field('Amount', 'amount', x.owed, 'number') + K.field('Date', 'date', K.today(), 'date') + K.field('Paid from', 'method', 'mpesa', 'select', { options: K.withBanks([['mpesa', 'M-Pesa'], ['bank', 'Bank transfer'], ['cash', 'Cash'], ['cheque', 'Cheque']]) }) + '</div>', '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Save payment</button>');
      $('[data-go]', mp).onclick = function () { K.api('expenses/' + x.id + '/pay', { body: K.read(mp) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
    };
    var dr = function () { $('[data-r]', m).innerHTML = receipt ? '<div class="im"><img src="' + esc(receipt) + '" alt=""><button type="button" data-rr>✕</button></div>' : '<button type="button" class="add" data-ar>+ Add photo</button>'; };
    dr();
    m.addEventListener('click', function (e) { if (e.target.closest('[data-ar]')) K.pickImage().then(function (u) { receipt = Array.isArray(u) ? u[0] : u; dr(); }); if (e.target.closest('[data-rr]')) { receipt = ''; dr(); } });
    if ($('[data-s]', m)) $('[data-s]', m).onclick = function () { var f = K.read(m); f.receipt = receipt; if (!+f.amount) { K.toast('Enter the amount.', true); return; } K.api('expenses' + (x.id ? '/' + x.id : ''), { body: f }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }).catch(K.fail); };
    var del = $('[data-del]', m); if (del) del.onclick = function () { K.confirm('Delete this expense?', 'Delete', true).then(function (y) { if (y) K.api('expenses/' + x.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.route(); }); }); };
  };

  /* ================================================================ REPORTS */
  var repState = { type: 'pl', p: 'month', from: '', to: '' };
  var CAT = { pl: 'Profit and loss', cashflow: 'Cash flow', sales: 'Sales by product and category', customers: 'Sales by customer', receivables: 'Money owed', vat: 'VAT summary', stock: 'Stock valuation', payments: 'Payments received', expenses: 'Expenses', jobs: 'Installations', bs: 'Balance sheet', tb: 'Trial balance', gl: 'General ledger', payables: 'Bills owed to suppliers', jobprofit: 'Job profitability', lines: 'Margin by service line', centres: 'Cost centres (truck)', suppliers: 'Supplier performance', losses: 'Damage and losses', mpack: 'Management pack', projection: '5-year projection', partners: 'Support line: partner companies' };
  K.V.reports = function (v) {
    var pr = repState.p === 'custom' ? [repState.from || K.today(), repState.to || K.today()] : period(repState.p);
    v.innerHTML = K.head('Reports', 'Every report downloads as Excel or PDF, ready for your accountant or KRA.', '') +
      '<div class="box"><div class="toolbar"><select data-t style="width:auto">' + Object.keys(CAT).map(function (k) { return '<option value="' + k + '"' + (repState.type === k ? ' selected' : '') + '>' + CAT[k] + '</option>'; }).join('') + '</select><select data-p style="width:auto">' + [['month', 'This month'], ['last', 'Last month'], ['30', 'Last 30 days'], ['quarter', 'This quarter'], ['year', 'This year'], ['custom', 'Custom dates']].map(function (o) { return '<option value="' + o[0] + '"' + (repState.p === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>' + (repState.p === 'custom' ? '<input type="date" data-f value="' + pr[0] + '" style="width:auto"><input type="date" data-to value="' + pr[1] + '" style="width:auto">' : '') +
      '<span style="margin-left:auto" class="acts"><button class="btn" data-x="xlsx">' + ic(I.dl) + 'Excel</button><button class="btn" data-x="pdf">' + ic(I.dl) + 'PDF</button><button class="btn" data-x="csv">CSV</button></span></div><div data-r><div class="boot" style="height:30vh"><div class="spin"></div></div></div></div>' +
      '<div class="cols even"><div class="box" data-sched></div><div class="box" data-act></div></div>';
    $('[data-t]', v).onchange = function (e) { repState.type = e.target.value; K.V.reports(v); };
    $('[data-p]', v).onchange = function (e) { repState.p = e.target.value; K.V.reports(v); };
    var f = $('[data-f]', v), t = $('[data-to]', v);
    if (f) f.onchange = t.onchange = function () { repState.from = f.value; repState.to = t.value; K.V.reports(v); };
    $$('[data-x]', v).forEach(function (b) { b.onclick = function () { location.href = K.url('reports/' + repState.type + '?from=' + pr[0] + '&to=' + pr[1] + '&format=' + b.dataset.x + (repState.type === 'projection' ? '&growth=' + encodeURIComponent(repState.growth || '') + '&gm=' + encodeURIComponent(repState.gm || '') : '')); }; });
    var extra = repState.type === 'projection' ? '&growth=' + encodeURIComponent(repState.growth || '') + '&gm=' + encodeURIComponent(repState.gm || '') : '';
    K.api('reports/' + repState.type + '?from=' + pr[0] + '&to=' + pr[1] + extra).then(function (r) {
      var h = '<h2 style="font-size:24px;margin:6px 0 2px">' + esc(r.title) + '</h2><p class="tiny" style="margin-bottom:12px">' + esc(r.period) + '</p>';
      var kpiGo = function (label) {
        var l = String(label).toLowerCase();
        if (/owed|overdue|unpaid/.test(l)) return ['#sales', { sales: { tab: 'invoice', state: 'owed', q: '' } }];
        if (/net profit|expense/.test(l)) return ['#reports', { rep: { type: 'expenses' } }];
        if (/gross|margin|sales|revenue/.test(l)) return ['#reports', { rep: { type: 'sales' } }];
        if (/vat|tax/.test(l)) return ['#reports', { rep: { type: 'vat' } }];
        if (/stock|value/.test(l)) return ['#stock', { stock: { tab: 'items', low: 0, q: '', cat: '' } }];
        if (/paid|payment|collected|money in/.test(l)) return ['#payments', null];
        if (/job|install/.test(l)) return ['#jobs', null];
        if (/customer/.test(l)) return ['#crm', null];
        return null;
      };
      if (r.kpis.length) h += '<div class="kpis">' + r.kpis.map(function (k) { var g = kpiGo(k[0]); if (g && g[0] === '#reports' && g[1].rep.type === repState.type) g = null; return '<div class="kpi' + (g ? ' link' : '') + '"' + (g ? ' data-go="' + g[0] + '"' + (g[1] ? " data-set='" + JSON.stringify(g[1]).replace(/'/g, '&#39;') + "'" : '') + ' title="Open the detail"' : '') + '><small>' + esc(k[0]) + '</small><b>' + esc(k[1]) + '</b></div>'; }).join('') + '</div>';
      if (r.chart && r.chart.length && r.chart[0].in != null) h += '<div class="fig" data-ch></div><div class="legend"><span><i style="background:var(--brand)"></i>Money in</span><span><i style="background:var(--sun)"></i>Money out</span></div>';
      else if (r.chart && r.chart.length) h += '<div style="margin-bottom:14px">' + K.bars(r.chart.slice(0, 8).map(function (c) { return [c.label, c.value]; })) + '</div>';
      r.sections.forEach(function (s) {
        h += '<h3 style="margin:16px 0 6px">' + esc(s.title) + '</h3><div class="scroll"><table><thead><tr>' + s.head.map(function (x, i) { return '<th' + (i ? ' class="n"' : '') + '>' + esc(x) + '</th>'; }).join('') + '</tr></thead><tbody>' + s.rows.map(function (row) { var b = row._b; var cells = Object.keys(row).filter(function (k) { return k !== '_b'; }).map(function (k) { return row[k]; }); return '<tr' + (b ? ' style="font-weight:700;border-top:2px solid var(--ink)"' : '') + '>' + cells.map(function (c, i) { var num = i && typeof c === 'number'; return '<td' + (i && (num || !isNaN(+c) && c !== '' && c !== null) ? ' class="n"' : '') + '>' + (num ? (c < 0 ? '(' + money(-c, 1) + ')' : money(c, 1)) : (/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/.test(String(c)) ? K.d(String(c).slice(0, 10)) : esc(c))) + '</td>'; }).join('') + '</tr>'; }).join('') + (s.rows.length ? '' : '<tr><td class="tiny" colspan="' + s.head.length + '">Nothing in this period</td></tr>') + '</tbody></table></div>';
      });
      if (repState.type === 'projection') h = '<div class="grid3" data-proj>' + K.field('Yearly growth (%)', 'growth', repState.growth || '', 'number', { ph: 'From your figures', hint: 'Leave blank to use the last two years.' }) + K.field('Gross margin (%)', 'gm', repState.gm || '', 'number', { ph: 'From your figures' }) + '<div class="f"><label>&nbsp;</label><button class="btn" data-pr>Recalculate</button></div></div>' + h;
      $('[data-r]', v).innerHTML = h;
      var prb = $('[data-pr]', v); if (prb) prb.onclick = function () { var x = K.read($('[data-proj]', v)); repState.growth = x.growth; repState.gm = x.gm; K.V.reports(v); };
      var ch = $('[data-ch]', v); if (ch) K.barChart(ch, r.chart, ['in', 'out'], ['var(--brand)', 'var(--sun)']);
    }).catch(function (e) { $('[data-r]', v).innerHTML = '<div class="empty">' + esc(e.message) + '</div>'; });
    // scheduled reports
    var rs = K.me.settings.reports || {};
    var defs = [['daily', 'Daily summary', 'Every morning at 7:00: yesterday\'s sales, payments and what needs attention'], ['weekly', 'Weekly summary', 'Mondays at 7:00: sales, cash in, money owed, jobs completed and their profit, overdue tools and open tickets, with the sales Excel'], ['monthly', 'Month-end pack', '1st of the month: profit and loss, VAT summary and money owed'], ['lowstock', 'Low stock alert', 'Every morning when items reach their reorder level'], ['overdue', 'Payment reminders to customers', 'Emails the invoice 3 days after it falls due'], ['licences', 'Licence renewal reminders', '60, 30 and 7 days before expiry'], ['schedule', 'Schedule reminders to the team', 'At 18:00, the next day\'s jobs']];
    var sh = $('[data-sched]', v);
    if (K.can('settings')) {
      sh.innerHTML = '<h3>Scheduled reports and reminders</h3><p class="sub">Sent by email automatically. Leave "To" blank to use ' + esc(K.me.settings.notify_email) + '.</p>' + defs.map(function (d) { var x = rs[d[0]] || {}; return '<div class="tog"><span><b>' + d[1] + '</b><br><small class="tiny">' + d[2] + '</small><input placeholder="To (optional, comma-separated)" value="' + esc(x.to || '') + '" data-rt="' + d[0] + '" style="margin-top:6px;min-height:34px;font-size:14px"></span><input type="checkbox" class="sw" data-ro="' + d[0] + '"' + (+x.on ? ' checked' : '') + '></div>'; }).join('') + '<button class="btn pri" data-rsave style="margin-top:10px">Save schedule</button>';
      $('[data-rsave]', sh).onclick = function () { var out = {}; defs.forEach(function (d) { out[d[0]] = { on: $('[data-ro="' + d[0] + '"]', sh).checked ? 1 : 0, to: $('[data-rt="' + d[0] + '"]', sh).value }; }); K.api('settings', { body: { reports: out } }).then(function (s) { K.me.settings = s; K.toast('Schedule saved'); }).catch(K.fail); };
      K.api('activity').then(function (a) { $('[data-act]', v).innerHTML = '<h3>Activity log</h3><p class="sub">Who did what, most recent first</p><ul class="list">' + a.slice(0, 25).map(function (x) { return '<li><span class="tiny">' + K.ds(x.created) + ' ' + K.t(x.created) + '</span><span>' + esc(x.action) + '</span><small>' + esc(x.user || 'System') + '</small></li>'; }).join('') + '</ul>'; });
    } else { sh.remove(); $('[data-act]', v).remove(); }
  };

  /* ================================================================ COMPLIANCE */
  K.V.compliance = function (v) {
    var pr = period('month');
    Promise.all([K.api('docs?type=invoice'), K.api('licences'), K.api('reports/vat?from=' + pr[0] + '&to=' + pr[1])]).then(function (res) {
      var inv = res[0].filter(function (d) { return d.state !== 'void'; }), lic = res[1], vat = res[2];
      var pend = inv.filter(function (d) { return d.etims_status === 'pending' && d.status !== 'void' && K.confirmed(d); });
      var t = K.today(), y = +t.slice(0, 4), m = +t.slice(5, 7), d = +t.slice(8, 10);
      var next = function (day) { var mm = d > day ? m + 1 : m, yy = y; if (mm > 12) { mm = 1; yy++; } return yy + '-' + (mm < 10 ? '0' : '') + mm + '-' + (day < 10 ? '0' : '') + day; };
      var cal = [[next(9), 'PAYE, NSSF, SHIF and Housing Levy for last month'], [next(20), 'VAT return for last month on iTax']].concat(lic.map(function (l) { return [l.expires, 'Renew: ' + l.name + (l.holder ? ' (' + l.holder + ')' : '')]; })).filter(function (c) { return c[0] >= t; }).sort(function (a, b) { return a[0] < b[0] ? -1 : 1; }).slice(0, 8);
      var et = K.me.settings.etims || {};
      var pinWarn = +K.me.settings.vat_registered && !K.me.settings.kra_pin ? '<div class="notice warn">The business is set as VAT registered but has no KRA PIN, so the PIN is missing from invoices. ' + (K.can('settings') ? '<a href="#settings">Add the KRA PIN in Settings</a>.' : 'Ask the owner to add it in Settings.') + '</div>' : '';
      v.innerHTML = K.head('Tax and compliance', 'KRA eTIMS, VAT and the licences the business depends on, in one place.', '<button class="btn sun" data-nl>' + ic(I.plus) + 'Add licence or permit</button>') + pinWarn +
        '<div class="kpis"><div class="kpi link" data-go="#sales" data-set=\'{"sales": {"tab": "invoice", "state": "", "q": ""}}\'><small>Invoices waiting for eTIMS</small><b>' + pend.length + '</b><i class="' + (pend.length ? 'down' : 'up') + '">' + (pend.length ? 'sign and record the number' : 'all signed') + '</i></div>' + vat.kpis.map(function (k) { return '<div class="kpi link" data-go="#reports" data-set=\'{"rep":{"type":"vat","p":"month"}}\'><small>' + esc(k[0]) + ' (this month)</small><b>' + esc(k[1]) + '</b></div>'; }).join('') + '</div>' +
        (et.mode === 'off' ? '<div class="notice info">Sign each invoice on KRA eTIMS, then type its eTIMS number on the invoice here. Sending invoices to KRA automatically can be switched on later, once KRA approves it.</div>' : '') +
        '<div class="cols even"><div class="box"><h3>Invoices to sign on eTIMS</h3>' + (pend.length ? '<ul class="list">' + pend.map(function (p) { return '<li><b class="mono">' + esc(p.number) + '</b><span>' + esc(p.customer_name) + ' · ' + money(p.total) + '</span><span class="acts"><input placeholder="eTIMS number" data-en="' + p.id + '" style="width:150px;min-height:34px"><button class="btn sm" data-es="' + p.id + '">Save</button></span></li>'; }).join('') + '</ul>' : '<div class="empty"><b>All signed</b>Nothing waiting.</div>') + '</div>' +
        '<div class="box"><h3>Coming up</h3><ul class="sched">' + cal.map(function (c) { return '<li><time style="font-size:16px">' + K.ds(c[0]) + '<small>' + c[0].slice(0, 4) + '</small></time><span>' + esc(c[1]) + '</span><span></span></li>'; }).join('') + '</ul></div></div>' +
        '<div class="box"><h3>Licences and permits</h3><p class="sub">Reminders go out 60, 30 and 7 days before expiry.</p>' + K.table([{ k: 'name', label: 'Licence or permit', f: function (l) { return '<b>' + esc(l.name) + '</b>'; } }, { k: 'holder', label: 'Holder' }, { k: 'number', label: 'Number' }, { k: 'expires', label: 'Expires', f: function (l) { var days = Math.round((new Date(l.expires) - new Date(t)) / 864e5); return K.d(l.expires) + ' ' + K.badge(days < 0 ? 'overdue' : days <= 60 ? 'due' : 'ok', days < 0 ? 'Expired' : days <= 60 ? days + ' days' : 'Valid'); } }], lic, { click: 1, empty: 'No licences recorded', emptySub: 'Add EPRA licences, county permits and registrations.' }) + '</div>';
      $('[data-nl]', v).onclick = function () { K.editLicence(null); };
      $$('[data-row]', v).forEach(function (tr) { tr.onclick = function () { K.editLicence(lic.filter(function (l) { return l.id == tr.dataset.row; })[0]); }; });
      $$('[data-es]', v).forEach(function (b) { b.onclick = function () { var val = $('[data-en="' + b.dataset.es + '"]', v).value; if (!val) return; K.api('docs/' + b.dataset.es + '/action', { body: { action: 'etims', ref: val } }).then(function () { K.toast('Saved'); K.refreshBadges(); K.route(); }).catch(K.fail); }; });
    }).catch(K.fail);
  };
  K.editLicence = function (l) {
    l = l || {};
    var m = K.modal(l.id ? esc(l.name) : 'Add licence or permit', K.field('Name', 'name', l.name, 'text', { ph: 'e.g. EPRA solar PV licence (T2)' }) + '<div class="grid2">' + K.field('Holder', 'holder', l.holder, 'text') + K.field('Number', 'number', l.number, 'text') + '</div>' + K.field('Expires', 'expires', l.expires, 'date') + K.field('Notes', 'notes', l.notes, 'textarea'), (l.id ? '<button class="btn danger" data-del>Delete</button>' : '') + '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Save</button>');
    $('[data-s]', m).onclick = function () { K.api('licences' + (l.id ? '/' + l.id : ''), { body: K.read(m) }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }).catch(K.fail); };
    var del = $('[data-del]', m); if (del) del.onclick = function () { K.api('licences/' + l.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.route(); }); };
  };

  /* ================================================================ TEAM */
  var logState = { user: '', kind: '', from: '', to: '' };
  K.accessLog = function (v) {
    v.innerHTML = K.head('Team and access', 'Every sign-in, lock, refused attempt and action, with the time, device and session. Each sign-in has its own session code, so every action shows which sign-in it came from. Kept two years; nobody can delete it.', '') +
      K.tabs('team', [['people', 'People'], ['log', 'Sign-in log']], 'log') + '<div data-lg><div class="boot" style="height:30vh"><div class="spin"></div></div></div>';
    $$('[data-tabs="team"] button', v).forEach(function (b) { b.onclick = function () { location.hash = b.dataset.t === 'log' ? '#users/log' : '#users'; }; });
    var load = function () {
      var q = 'access-log?user=' + encodeURIComponent(logState.user) + '&kind=' + encodeURIComponent(logState.kind) + '&from=' + encodeURIComponent(logState.from) + '&to=' + encodeURIComponent(logState.to);
      K.api(q).then(function (r) {
        logState.from = r.from; logState.to = r.to;
        var EV = { signin: ['paid', 'Signed in'], signout: ['draft', 'Signed out'], failed: ['overdue', 'Failed sign-in'], refused: ['overdue', 'Refused'], password: ['partial', 'Password'], reset_asked: ['partial', 'Reset asked'], locked: ['draft', 'Locked'], unlocked: ['paid', 'Unlocked'], unlock_failed: ['overdue', 'Wrong password at lock'], while_locked: ['overdue', 'Tried while locked'], action: ['sent', 'Action'] };
        var box = $('[data-lg]', v);
        box.innerHTML = '<div class="box"><div class="toolbar" style="flex-wrap:wrap;gap:8px">' +
          '<select data-lu style="max-width:200px"><option value="">Everyone</option>' + r.people.map(function (p) { return '<option value="' + p.id + '"' + (String(p.id) === String(logState.user) ? ' selected' : '') + '>' + esc(p.name) + '</option>'; }).join('') + '</select>' +
          '<select data-lk style="max-width:220px">' + [['', 'Sign-ins and actions'], ['access', 'Sign-ins only'], ['problems', 'Failed and refused only'], ['actions', 'Actions only']].map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === logState.kind ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>' +
          '<input type="date" data-lf value="' + esc(r.from) + '" style="max-width:160px"><input type="date" data-lt value="' + esc(r.to) + '" style="max-width:160px">' +
          '<button class="btn" data-lcsv>' + ic(I.dl) + 'Excel</button></div>' +
          K.table([{ k: 'at', label: 'When', f: function (x) { return K.ds(x.at) + ' ' + x.at.slice(0, 4) + ', ' + K.t(x.at); } }, { k: 'who', label: 'Who', f: function (x) { return '<b>' + esc(x.who || '') + '</b>' + (x.login && x.login !== x.who ? '<br><small>' + esc(x.login) + '</small>' : ''); } }, { k: 'event', label: 'What', f: function (x) { var e = EV[x.event] || ['sent', x.event]; return K.badge(e[0], e[1]) + (x.detail ? '<br><small>' + esc(x.detail) + '</small>' : ''); } }, { k: 'device', label: 'Device and session', f: function (x) { return esc(x.device || '') + (x.ip || x.sid ? '<br><small class="mono">' + esc(x.ip || '') + (x.sid ? ' · ' + esc(x.sid) : '') + '</small>' : ''); } }], r.rows, { empty: 'Nothing in this period', stack: false }) + '</div>';
        var re = function () { logState.user = $('[data-lu]', box).value; logState.kind = $('[data-lk]', box).value; logState.from = $('[data-lf]', box).value; logState.to = $('[data-lt]', box).value; load(); };
        ['[data-lu]', '[data-lk]', '[data-lf]', '[data-lt]'].forEach(function (sel) { $(sel, box).onchange = re; });
        $('[data-lcsv]', box).onclick = function () {
          var cell = function (x) { x = String(x == null ? '' : x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; };
          var csv = [['When', 'Who', 'Username', 'What', 'Detail', 'Device', 'Network address', 'Session']].concat(r.rows.map(function (x) { return [x.at, x.who, x.login, (EV[x.event] || [0, x.event])[1], x.detail, x.device, x.ip, x.sid]; })).map(function (row) { return row.map(cell).join(','); }).join('\r\n');
          var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv' })); a.download = 'sign-in-log-' + r.from + '-to-' + r.to + '.csv'; document.body.appendChild(a); a.click(); a.remove();
        };
      }).catch(function (e) { $('[data-lg]', v).innerHTML = '<div class="box"><p class="sub">' + esc(e.message) + '</p></div>'; });
    };
    load();
  };
  K.V.users = function (v, arg) {
    if (arg === 'log') return K.accessLog(v);
    K.api('users').then(function (r) {
      v.innerHTML = K.head('Team and access', 'Give each person their own sign-in. They see only the parts of the Desk their role allows.', '<button class="btn sun" data-nu>' + ic(I.plus) + 'Add team member</button>') + K.tabs('team', [['people', 'People'], ['log', 'Sign-in log']], 'people') +
        '<div class="box">' + K.table([{ k: 'name', label: 'Name', f: function (u) { return '<b>' + esc(u.name) + '</b>' + (u.disabled ? ' ' + K.badge('void', 'Switched off') : ''); } }, { k: 'label', label: 'Role' }, { k: 'email', label: 'Email' }, { k: 'phone', label: 'Phone' }, { k: 'last', label: 'Last seen' }], r.users, { click: 1 }) + '</div>' +
        '<div class="box"><h3>What each role can open</h3><div class="scroll"><table class="matrix"><thead><tr><th>Area</th>' + r.roles.map(function (x) { return '<th>' + esc(x.label) + '</th>'; }).join('') + '</tr></thead><tbody>' + r.modules.map(function (m) { return '<tr><td>' + esc(m.label) + '</td>' + r.roles.map(function (x) { return '<td>' + (x.caps.indexOf(m.cap) > -1 ? '<span class="yes">✓</span>' : '<span class="no">—</span>') + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div></div>';
      if (K.can('settings')) {
        var tb = $('.box', v);
        if (tb) tb.insertAdjacentHTML('afterend', '<div class="box"><h3>Technicians on the shared login</h3><p class="sub">Names offered when someone signs in with the shared technician account, and in each job\'s Team. One name per line.</p><textarea data-crew rows="4" style="width:100%" placeholder="e.g.&#10;Kevin Otieno&#10;Dennis Mwangi">' + esc((K.me.settings.crew || '')) + '</textarea><div class="acts" style="margin-top:8px"><button class="btn pri" data-crews>Save names</button></div></div>');
        var cb = $('[data-crews]', v); if (cb) cb.onclick = function () { K.api('settings', { body: { crew: $('[data-crew]', v).value } }).then(function (n) { K.me.settings = n; K.me.crew = String(n.crew || '').split(/[\n,]+/).map(function (x) { return x.trim(); }).filter(Boolean); K.toast('Names saved'); }).catch(K.fail); };
      }
      $$('[data-tabs="team"] button', v).forEach(function (b) { b.onclick = function () { location.hash = b.dataset.t === 'log' ? '#users/log' : '#users'; }; });
      var edit = function (u) {
        u = u || { role: 'soko_sales' };
        if (u.role === 'administrator') { K.toast('This is the web team support account and cannot be changed here.', true); return; }
        var m = K.modal(u.id ? esc(u.name) : 'Add team member', '<div class="grid2">' + K.field('Full name', 'name', u.name, 'text') + K.field('Email' + (u.id ? '' : ' (optional)'), 'email', u.email, 'email') + '</div>' + (u.id ? K.field('Username', 'username', u.login || '', 'text', { hint: 'What they type to sign in.' }) : K.field('Username (when there is no email yet)', 'username', '', 'text')) + '<div class="grid2">' + K.field('Role', 'role', u.role, 'select', { options: r.roles.map(function (x) { return [x.id, x.label]; }) }) + K.field('Phone', 'phone', u.phone, 'tel') + '</div>' + '<div class="grid2">' + (u.day_rate !== undefined && u.day_rate !== null || !u.id ? K.field('Day rate (for job costing)', 'day_rate', u.day_rate || '', 'number', { min: 0, hint: 'What a day of this person costs the business. Used only to work out labour cost on jobs; leave blank if not needed.' }) : '') + K.field('Name on documents', 'doc_name', u.doc_name || '', 'text', { ph: 'e.g. Jane W., Sales', hint: 'Printed as "Prepared by" on quotations and invoices. Leave blank to print company details only.' }) + K.field('Mobile on documents (optional)', 'doc_mobile', u.doc_mobile || '', 'tel', { hint: 'Only if they want customers to call them directly.' }) + '</div>' + K.field('One login shared by all technicians', 'shared', +u.shared ? 1 : 0, 'toggle', { hint: 'For the Technician role. Every technician signs in with this one account, picks their name, and sees all open jobs. Add their names under Team and access.' }) + (u.id ? K.field('Switch off this account', 'disabled', u.disabled ? 1 : 0, 'toggle', { hint: 'They can no longer sign in. Their records stay.' }) + K.field('New password', 'password', '', 'text', { hint: 'Type a password for them (at least 8 characters), save, then share it with them. Leave blank to keep their current one.' }) + K.field('Email them a password reset link', 'reset', 0, 'toggle') : K.field('Password (optional)', 'password', '', 'text', { hint: 'Leave blank to create one. It is emailed to them and shown once here.' })), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>' + (u.id ? 'Save' : 'Create account') + '</button>');
        $('[data-s]', m).onclick = function () { var fm = K.read(m); K.api('users' + (u.id ? '/' + u.id : ''), { body: fm }).then(function (res) { K.closeModal(); if (res.password) K.modal('Account created', '<p>Share these details with ' + esc(K.read(m).name || 'them') + ' if the email does not arrive.</p><div class="codebox">Sign in: ' + esc(D.site) + 'desk/<br>Username: ' + esc(res.login) + '<br>Password: ' + esc(res.password) + '</div>', '<button class="btn pri" data-mx>Done</button>'); else K.toast(res.message); K.route(); }).catch(K.fail); };
      };
      $('[data-nu]', v).onclick = function () { edit(null); };
      $$('[data-row]', v).forEach(function (tr) { tr.onclick = function () { edit(r.users.filter(function (u) { return u.id == tr.dataset.row; })[0]); }; });
    }).catch(K.fail);
  };

  /* ================================================================ SETTINGS */
  K.V.settings = function (v, arg) {
    var tab = arg || 'business', s = K.me.settings;
    v.innerHTML = K.head('Settings', 'Business details, payments, documents, shop options and system tools.', '') + K.tabs('set', [['business', 'Business'], ['payments', 'Payments'], ['documents', 'Documents and tax'], ['shop', 'Shop'], ['jobsw', 'Jobs and warranty'], ['lists', 'Lists'], ['system', 'System']], tab) + '<div data-b class="box"></div>';
    $$('[data-tabs] button', v).forEach(function (b) { b.onclick = function () { location.hash = 'settings/' + b.dataset.t; }; });
    var b = $('[data-b]', v), save = function (data) { return K.api('settings', { body: data }).then(function (n) { K.me.settings = n; K.toast('Saved'); return n; }).catch(K.fail); };
    if (tab === 'business') {
      b.innerHTML = '<div class="grid2">' + K.field('Business name', 'business', s.business) + K.field('Tagline', 'tagline', s.tagline) + '</div><div class="grid3">' + K.field('Phone', 'phone', s.phone) + K.field('Second phone', 'phone2', s.phone2) + K.field('WhatsApp number', 'whatsapp', s.whatsapp, 'text', { hint: 'International format, for example 254712936685.' }) + '</div><div class="grid2">' + K.field('Email', 'email', s.email) + K.field('Send alerts and new orders to', 'notify_email', s.notify_email) + '</div>' + K.field('Postal address', 'address', s.address) + K.field('Pickup address (shop or warehouse)', 'pickup_address', s.pickup_address || '', 'text', { ph: 'e.g. Ground floor, Kenya Cinema Plaza, Moi Avenue, Nairobi', hint: 'Shown to customers who choose pickup, on checkout, tracking and the invoice.' }) + '<div class="grid2">' + K.field('Opening hours', 'hours', s.hours) + K.field('KRA PIN', 'kra_pin', s.kra_pin) + '</div>' + K.field('Delivery note on the website', 'stock_note', s.stock_note || '', 'text', { ph: 'e.g. Nairobi delivery same or next day', hint: 'Shown beside "Available" on product pages. The website never shows how many are in stock.' }) + '<button class="btn pri" data-s>Save</button>';
      $('[data-s]', b).onclick = function () { save(K.read(b)); };
    }
    if (tab === 'payments') {
      var mp = s.mpesa || {}, cb = K.me.callbacks || {};
      b.innerHTML = '<h3>How customers pay you</h3><p class="sub">Printed on every invoice and shown at checkout. The invoice number is the account number, so each payment finds its invoice.</p>' +
        '<div class="grid3">' + K.field('Customers pay to', 'type', mp.type, 'select', { options: [['paybill', 'Paybill'], ['till', 'Buy Goods Till']] }) + K.field('Paybill number', 'shortcode', mp.shortcode, 'text', { hint: 'For a Till, use the head office number.' }) + K.field('Till number', 'till', mp.till, 'text', { hint: 'Only if customers pay to a Till.' }) + '</div>' +
        '<div class="box" data-bankbox style="margin-top:18px"><h3>Bank transfer</h3><p class="sub">Shown on invoices and at checkout so customers can also pay into your bank account.</p><div class="grid2">' + K.field('Bank', 'name', (s.bank || {}).name, 'text', { ph: 'e.g. Equity Bank' }) + K.field('Branch', 'branch', (s.bank || {}).branch, 'text') + '</div><div class="grid2">' + K.field('Account name', 'account_name', (s.bank || {}).account_name, 'text') + K.field('Account number', 'account', (s.bank || {}).account, 'text') + '</div><div class="grid2">' + K.field('Bank Paybill (optional)', 'paybill', (s.bank || {}).paybill, 'text', { ph: 'e.g. 542542', hint: 'For customers paying into the bank from M-Pesa.' }) + K.field('Bank Paybill account number', 'paybill_account', (s.bank || {}).paybill_account, 'text') + '</div><button class="btn pri" data-sbank>Save bank details</button></div>' +
        '<h3 style="margin-top:22px">Payments match to invoices on their own</h3><p class="sub">Two free ways. Use either or both.</p>' +
        '<div class="box"><b>1. Forward M-Pesa messages from the business phone</b><ol class="sub" style="margin:8px 0 10px;padding-left:18px"><li>On the Android phone that receives the M-Pesa messages, install a free SMS forwarding app, such as "SMS Forwarder".</li><li>Set it to forward messages from <b>MPESA</b> to the address below.</li><li>Send a small test payment. It shows in Payments within seconds.</li></ol><div class="codebox" data-smsurl>Loading…</div><p class="tiny" data-smslast></p><button class="btn sm" data-copysms>Copy address</button></div>' +
        '<div class="box"><b>2. Upload your M-Pesa statement</b><p class="sub" style="margin-top:6px">Download your statement from the M-Pesa business portal as an Excel (CSV) file, then choose <b>Import M-Pesa statement</b> on the Payments page. Every payment is matched in one go, and none is counted twice.</p></div>' +
        '<h3 style="margin-top:22px">M-Pesa prompt at checkout</h3><p class="sub">Customers get a payment request on their phone when they order, and the invoice is marked paid the moment they enter their PIN. This needs a free Safaricom developer account, which your web team can set up with you.</p>' +
        K.field('Send M-Pesa prompts at checkout', 'stk', mp.stk, 'toggle') +
        '<details class="tech"><summary>Safaricom connection details (for your web team)</summary>' +
        '<ol class="steps-mini"><li>Create an account at <a href="https://developer.safaricom.co.ke" target="_blank" rel="noopener">developer.safaricom.co.ke</a>.</li><li>Choose Go Live, enter the Paybill or Till and confirm with the code sent to the M-Pesa admin phone.</li><li>Paste the Consumer Key, Consumer Secret and Passkey below, save, test, then register payment notifications.</li></ol>' +
        '<div class="grid2">' + K.field('Mode', 'env', mp.env, 'select', { options: [['sandbox', 'Testing'], ['live', 'Live']] }) + '<div></div></div>' +
        '<div class="grid3">' + K.field('Consumer Key', 'key', mp.key) + K.field('Consumer Secret', 'secret', mp.secret) + K.field('Passkey', 'passkey', mp.passkey) + '</div>' +
        '<p class="tiny">Payment notification addresses:</p><div class="codebox">' + esc(cb.confirm || '') + '</div><div class="codebox" style="margin-top:6px">' + esc(cb.stk || '') + '</div>' +
        '<div class="acts" style="margin-top:10px"><button class="btn" data-test>Test connection</button><button class="btn" data-reg>Register payment notifications</button></div></details>' +
        '<div class="acts" style="margin-top:16px"><button class="btn pri" data-s>Save</button></div>';
      $('[data-sbank]', b).onclick = function () { save({ bank: K.read($('[data-bankbox]', b)) }); };
      var ub = s.bank_usd || {};
      $('[data-bankbox]', b).insertAdjacentHTML('afterend', '<div class="box" data-usdbox style="margin-top:18px"><h3>US dollar account</h3><p class="sub">Printed on quotations and invoices made in US dollars, with the SWIFT code for transfers from abroad.</p><div class="grid2">' + K.field('Bank', 'name', ub.name) + K.field('Branch', 'branch', ub.branch) + '</div><div class="grid2">' + K.field('Account name', 'account_name', ub.account_name) + K.field('Account number', 'account', ub.account) + '</div><div class="grid3">' + K.field('Bank code', 'bank_code', ub.bank_code) + K.field('Branch code', 'branch_code', ub.branch_code) + K.field('SWIFT', 'swift', ub.swift) + '</div>' + K.field('Today\'s rate (KES per US dollar)', 'usd_rate', s.usd_rate || '', 'number', { step: '0.0001', min: 0, hint: 'Filled in on new US dollar documents and payments. Update it when the rate moves.' }) + '<div class="acts"><button class="btn pri" data-susd>Save US dollar account</button></div></div>');
      $('[data-susd]', b).onclick = function () { var x = K.read($('[data-usdbox]', b)), r = +x.usd_rate || 0; delete x.usd_rate; save({ bank_usd: x, usd_rate: r }); };
      $('[data-s]', b).onclick = function () { var f = K.read(b); ['name', 'branch', 'account_name', 'account'].forEach(function (k) { delete f[k]; }); save({ mpesa: f }).then(function () { K.api('me').then(function (me) { K.me = me; }); }); };
      $('[data-test]', b).onclick = function (e) { e.target.disabled = true; K.api('mpesa/test', { body: {} }).then(function (r) { K.toast(r.message, !r.ok); e.target.disabled = false; }).catch(function (er) { e.target.disabled = false; K.fail(er); }); };
      K.api('payments/sms-info').then(function (r) { $('[data-smsurl]', b).textContent = r.url; $('[data-smslast]', b).textContent = r.last ? 'Last SMS received ' + r.last : 'No forwarded SMS yet.'; $('[data-copysms]', b).onclick = function () { try { navigator.clipboard.writeText(r.url); K.toast('Copied'); } catch (e) { K.toast(r.url); } }; }).catch(function () {});
      $('[data-reg]', b).onclick = function () { K.api('mpesa/register', { body: {} }).then(function (r) { K.toast(r.message, !r.ok); }).catch(K.fail); };
    }
    if (tab === 'documents') {
      var et = s.etims || {};
      b.innerHTML = '<div class="grid3">' + K.field('VAT registered', 'vat_registered', s.vat_registered, 'select', { options: [[1, 'Yes'], [0, 'No']] }) + K.field('VAT rate %', 'vat_rate', s.vat_rate, 'number') + K.field('Prices include VAT', 'prices_incl_vat', s.prices_incl_vat, 'select', { options: [[1, 'Yes'], [0, 'No, add VAT on top']] }) + '</div>' +
        '<div class="grid3">' + K.field('Quotation prefix', 'prefix_quote', s.prefix_quote) + K.field('Invoice prefix', 'prefix_invoice', s.prefix_invoice) + K.field('Receipt prefix', 'prefix_receipt', s.prefix_receipt) + '</div>' +
        '<div class="grid3">' + K.field('Next quotation number', 'next_quote', s.next_quote, 'number') + K.field('Next invoice number', 'next_invoice', s.next_invoice, 'number') + K.field('Next receipt number', 'next_receipt', s.next_receipt, 'number') + '</div>' +
        '<div class="grid3">' + K.field('Quotations valid for (days)', 'quote_valid', s.quote_valid, 'number') + K.field('Invoices due in (days)', 'invoice_due', s.invoice_due, 'number') + K.field('Deposit to start work %', 'deposit_percent', s.deposit_percent, 'number') + '</div>' + K.field('Books closed up to (optional)', 'lock_date', s.lock_date || '', 'date', { hint: 'After filing VAT or closing a month, set this so nothing on or before the date can be added, changed or deleted.' }) +
        '<div class="grid2">' + K.field('Payment terms', 'payment_terms', s.payment_terms || '', 'text', { hint: 'Printed on quotations and invoices. Each document can use its own.' }) + K.field('Cheques payable to', 'cheques_to', s.cheques_to || '', 'text') + '</div>' +
        '<h3 style="margin-top:10px">Prepared by</h3><p class="sub">Only these people can be named as Prepared by on quotations and invoices.</p>' + [0, 1].map(function (i) { var p = (s.preparers || [])[i] || {}; return '<div class="grid2">' + K.field('Name ' + (i + 1), 'pp_name' + i, p.name || '', 'text') + K.field('Mobile', 'pp_mob' + i, p.mobile || '', 'text') + '</div>'; }).join('') +
        '<div class="grid2">' + K.field('Registered name on documents', 'legal_name', s.legal_name || '', 'text', { ph: 'e.g. Dynamic Smart Systems Ltd' }) + K.field('Website on documents', 'website', s.website || '', 'text', { ph: 'dynamicsmartsystems.com' }) + '</div>' +
        K.field('Address on documents (one line each)', 'doc_address', s.doc_address || '', 'textarea', { hint: 'Printed under the company name on quotations, invoices, receipts and job cards, followed by Tel, Email, Web and KRA PIN.' }) +
        '<h3 style="margin-top:10px">Printable forms</h3><p class="sub">Each form blank, to print and fill in by hand, and filled in as an example of how it looks once done.</p><table class="lines"><tbody>' + [['job-card', 'Job card'], ['petty-cash', 'Petty cash surrender'], ['statement', 'Statement of account']].map(function (f) { return '<tr><td><b>' + f[1] + '</b></td><td style="text-align:right;white-space:nowrap"><button type="button" class="btn sm" data-form="' + f[0] + '-blank">' + ic(I.dl || I.plus) + 'Blank</button> <button type="button" class="btn sm" data-form="' + f[0] + '-example">' + ic(I.dl || I.plus) + 'Filled</button></td></tr>'; }).join('') + '</tbody></table>' +
        '<h3 style="margin-top:18px">Signature and stamp</h3><p class="sub">The authorised signatory signs off job cards for the company. The stamp and signature also go on statements, receipts and payment vouchers. Use a clear photo or scan on white, or a PNG with a see-through background.</p>' +
        '<div class="grid2">' + K.field('Authorised signatory', 'jc_signatory', s.jc_signatory || '', 'text', { ph: 'e.g. James Gichinga' }) + K.field('Title', 'jc_signatory_title', s.jc_signatory_title || 'Technical Director', 'text') + '</div>' +
        '<div class="grid2">' + ['jc_signature', 'company_stamp'].map(function (k) { return '<div class="f"><label>' + (k === 'jc_signature' ? 'Signature' : 'Company stamp') + '</label><input type="hidden" name="' + k + '" value="' + esc(s[k] || '') + '"><div class="sigprev" data-prev="' + k + '">' + (s[k] ? '<img src="' + esc(s[k]) + '" alt="" style="max-height:70px;max-width:100%">' : '<span class="sub">None yet</span>') + '</div><div class="acts"><button type="button" class="btn sm" data-upimg="' + k + '">' + ic(I.plus) + 'Upload</button>' + (s[k] ? '<button type="button" class="btn sm ghost" data-rmimg="' + k + '">Remove</button>' : '') + '</div></div>'; }).join('') + '</div>' +
        K.field('Certifications (one per line: standard | what it covers)', 'certifications', s.certifications || '', 'textarea', { hint: 'Shown along the bottom of every quotation, invoice and receipt.' }) +
        K.field('Footer note on documents', 'invoice_note', s.invoice_note, 'textarea') + K.field('Bank details (printed on invoices)', 'bank_details', s.bank_details, 'textarea', { ph: 'Bank, branch, account name and number' }) +
        '<h3 style="margin-top:10px">KRA eTIMS</h3><div class="grid3">' + K.field('Mode', 'et_mode', et.mode, 'select', { options: [['off', 'Type eTIMS numbers myself'], ['oscu', 'Send to KRA automatically (after KRA approval)']] }) + K.field('Branch ID', 'et_branch', et.branch) + K.field('Device serial', 'et_serial', et.serial) + '</div><button class="btn pri" data-s>Save</button>';
      $$('[data-form]', b).forEach(function (x) { x.onclick = function () { K.open('forms/' + x.dataset.form + '.pdf'); }; });
      $$('[data-upimg]', b).forEach(function (x) { x.onclick = function () { K.pickImage().then(function (u) { u = Array.isArray(u) ? u[0] : u; if (!u) return; $('[name="' + x.dataset.upimg + '"]', b).value = u; $('[data-prev="' + x.dataset.upimg + '"]', b).innerHTML = '<img src="' + esc(u) + '" alt="" style="max-height:70px;max-width:100%">'; }); }; });
      $$('[data-rmimg]', b).forEach(function (x) { x.onclick = function () { $('[name="' + x.dataset.rmimg + '"]', b).value = ''; $('[data-prev="' + x.dataset.rmimg + '"]', b).innerHTML = '<span class="sub">Removed. Save to confirm.</span>'; }; });
      $('[data-s]', b).onclick = function () { var f = K.read(b); f.etims = { mode: f.et_mode, branch: f.et_branch, serial: f.et_serial, env: et.env, pin: et.pin, cmc: et.cmc }; delete f.et_mode; delete f.et_branch; delete f.et_serial; f.preparers = [0, 1].map(function (i) { return { name: (f['pp_name' + i] || '').trim(), mobile: (f['pp_mob' + i] || '').trim() }; }).filter(function (p) { return p.name; }); [0, 1].forEach(function (i) { delete f['pp_name' + i]; delete f['pp_mob' + i]; }); save(f); };
    }
    if (tab === 'jobsw') {
      var tiers = (s.warranty_tiers || []).slice(), ti = s.training_intake || {};
      var drawT = function () { return tiers.map(function (t, i) { return '<div class="grid3 rrow"><div class="f"><label>Systems up to (kVA)</label><input type="number" step="0.1" min="0" data-tu="' + i + '" value="' + esc(+t.upto ? t.upto : '') + '" placeholder="Leave blank for anything bigger"></div><div class="f"><label>Workmanship warranty</label><input data-tw="' + i + '" value="' + esc(t.label) + '" placeholder="e.g. 3 months"></div><div class="f"><label>&nbsp;</label><button class="btn ghost" type="button" data-tx="' + i + '">Remove</button></div></div>'; }).join(''); };
      b.innerHTML = '<h3>Workmanship warranty</h3><p class="sub">The system size (kVA) on a quotation picks the warranty printed on it and on the installation page. Smallest first.</p><div data-tiers>' + drawT() + '</div><button class="btn sm" type="button" data-ta>' + ic(I.plus) + 'Add a size band</button>' +
        '<h3 style="margin-top:22px">Jobs</h3><div class="grid2">' + K.field('Warn me when a job\'s margin falls below (%)', 'margin_alert', s.margin_alert, 'number', { min: 0, hint: 'An email goes to the notification address when costs cut into a job\'s profit.' }) + K.field('Service reminder after (months)', 'service_months', s.service_months, 'number', { min: 0, hint: 'Shown on the installation page. 0 for none.' }) + '</div>' +
        '<h3 style="margin-top:22px">Training page</h3><div class="grid2">' + K.field('Next intake', 'ti_text', ti.text || '', 'text', { ph: 'e.g. Next group starts January' }) + K.field('Show it until', 'ti_until', ti.until || '', 'date') + '</div>' + K.field('YouTube channel or live link', 'live_channel', s.live_channel || '', 'text', { hint: 'When set, the training page shows the live sessions section and the "Watch live sessions" card.' }) +
        '<div class="acts" style="margin-top:16px"><button class="btn pri" data-s>Save</button></div>';
      var bindT = function () { $$('[data-tx]', b).forEach(function (x) { x.onclick = function () { tiers.splice(+x.dataset.tx, 1); $('[data-tiers]', b).innerHTML = drawT(); bindT(); }; }); };
      bindT();
      $('[data-ta]', b).onclick = function () { tiers.push({ upto: 0, label: '' }); $('[data-tiers]', b).innerHTML = drawT(); bindT(); };
      $('[data-s]', b).onclick = function () {
        var f = K.read(b), t2 = $$('[data-tw]', b).map(function (w) { var i = w.dataset.tw; return { upto: +$('[data-tu="' + i + '"]', b).value || 0, label: w.value.trim() }; }).filter(function (t) { return t.label; });
        t2.sort(function (a, z) { return (a.upto || 1e9) - (z.upto || 1e9); });
        save({ warranty_tiers: t2, margin_alert: +f.margin_alert || 0, service_months: +f.service_months || 0, partner_fee: +s.partner_fee || 0, training_intake: { text: f.ti_text, until: f.ti_until }, live_channel: f.live_channel }).then(function () { tiers = t2; });
      };
    }
    if (tab === 'shop') {
      var del = (s.delivery || []).slice();
      var dr = function () { $('[data-del]', b).innerHTML = del.map(function (x, i) { return '<div class="grid3" style="grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) 120px 40px;align-items:end"><div class="f"><label>Option</label><input value="' + esc(x.label) + '" data-dl="' + i + '"></div><div class="f"><label>Note</label><input value="' + esc(x.note) + '" data-dn="' + i + '"></div><div class="f"><label>Fee</label><input type="number" value="' + esc(x.fee) + '" data-df="' + i + '"></div><button class="btn ghost sm" style="margin-bottom:12px" data-dx="' + i + '">' + ic(I.x) + '</button></div>'; }).join(''); };
      b.innerHTML = '<h3>Delivery options at checkout</h3><div data-del></div><button class="btn sm" data-da>' + ic(I.plus) + 'Add option</button><div style="height:14px"></div>' + K.field('Installation estimate when a product has no fee (% of price)', 'install_rate', s.install_rate, 'number') + '<button class="btn pri" data-s>Save</button>';
      dr();
      b.addEventListener('input', function (e) { var t = e.target; if (t.dataset.dl != null) del[t.dataset.dl].label = t.value; if (t.dataset.dn != null) del[t.dataset.dn].note = t.value; if (t.dataset.df != null) del[t.dataset.df].fee = +t.value; });
      b.addEventListener('click', function (e) { if (e.target.closest('[data-da]')) { del.push({ label: '', note: '', fee: 0 }); dr(); } var x = e.target.closest('[data-dx]'); if (x) { del.splice(+x.dataset.dx, 1); dr(); } });
      $('[data-s]', b).onclick = function () { save({ delivery: del.filter(function (d) { return d.label; }), install_rate: +K.read(b).install_rate }); };
    }
    if (tab === 'lists') {
      var lists = [['expense_cats', 'Expense categories'], ['lead_stages', 'Lead stages'], ['job_stages', 'Installation stages'], ['checklist', 'Installation checklist']];
      b.innerHTML = '<p class="sub">One item per line.</p><div class="grid2">' + lists.map(function (l) { return K.field(l[1], l[0], (s[l[0]] || []).join('\n'), 'textarea'); }).join('') + '</div><button class="btn pri" data-s>Save</button>';
      $('[data-s]', b).onclick = function () { var f = K.read(b), out = {}; lists.forEach(function (l) { out[l[0]] = f[l[0]].split('\n').map(function (x) { return x.trim(); }).filter(Boolean); }); save(out); };
    }
    if (tab === 'system') {
      b.innerHTML = '<h3>Screen lock</h3><p class="sub">The Desk locks after this many minutes without use, on every computer and phone. The person\'s own password opens it, so nobody can use a desk someone has walked away from.</p><div class="grid3">' + K.field('Screen lock', 'lock_on', +s.lock_on ? 1 : 0, 'select', { options: [[0, 'Off'], [1, 'On']] }) + K.field('Lock after (minutes)', 'lock_minutes', s.lock_minutes == null ? 10 : s.lock_minutes, 'number', { min: 1 }) + '</div><div class="acts"><button class="btn pri" data-lks>Save</button></div>' +
        '<h3 style="margin-top:22px">Email sending</h3><p class="sub">Receipts, invoices and reports go out from this mailbox, for example info@dynamicsmartsystems.com. Your email provider gives you these details.</p><div class="grid2">' + K.field('Mailbox address', 'user', (s.smtp || {}).user || '') + K.field('Mailbox password', 'pass', (s.smtp || {}).pass || '', 'password') + '</div>' +
        '<details class="tech"><summary>Mail server details (for your web team)</summary><div class="grid3">' + K.field('Outgoing mail server', 'host', (s.smtp || {}).host || '', 'text', { ph: 'e.g. mail.dynamicsmartsystems.com' }) + K.field('Port', 'port', (s.smtp || {}).port || 587, 'number') + K.field('Encryption', 'secure', (s.smtp || {}).secure || 'tls', 'select', { options: [['tls', 'Standard (port 587)'], ['ssl', 'Secure (port 465)'], ['none', 'None']] }) + '</div></details>' +
        '<div class="acts"><button class="btn pri" data-sm>Save</button><button class="btn" data-te>Send a test email</button></div>' +
        '<h3 style="margin-top:22px">Sample data</h3><p class="sub">Load sample customers, invoices, payments, jobs and expenses to explore the Desk. Remove them, together with any test orders, in one click before going live. Your products and website are not touched.</p><div class="acts"><button class="btn" data-dl>Load sample data</button><button class="btn danger" data-dr>Remove sample data</button></div>' +
        '<h3 style="margin-top:22px">Use the Desk as an app</h3><p class="sub">Install it once and open it like any other app, with its own icon. It always loads the latest version, so updates arrive by themselves.</p><ul class="appways"><li><b>Computer (Chrome or Edge)</b><span>Click <b>Install app</b> at the top of the Desk, or the install icon at the right of the address bar.</span></li><li><b>Android phone</b><span>Open the Desk in Chrome, tap the menu (⋮) and choose <b>Install app</b>.</span></li><li><b>iPhone</b><span>Open the Desk in Safari, tap Share and choose <b>Add to Home Screen</b>.</span></li></ul>' +
        (K.me.admin ? '<h3 style="margin-top:22px">Software</h3><p class="sub">Version ' + esc(K.me.version) + '. Updates are applied automatically.</p><div class="acts"><button class="btn" data-up>Check for updates</button></div><details class="tech"><summary>Private updates key (for your web team)</summary><p class="tiny">A read-only access key lets updates arrive when the software repositories are private. Paste it once; it is never shown again.</p><div class="grid2">' + K.field('Access key', 'ghkey', '', 'password', { ph: 'github_pat_…' }) + '<div class="f"><label>&nbsp;</label><button class="btn" data-ghk>Save key</button></div></div></details>' : '');
      if ($('[data-ghk]', b)) $('[data-ghk]', b).onclick = function () { var i = $('[name=ghkey]', b); K.api('system/key', { body: { key: i.value } }).then(function (r) { i.value = ''; K.toast(r.message); }).catch(K.fail); };
      if ($('[data-up]', b)) $('[data-up]', b).onclick = function (e) { e.target.disabled = true; e.target.textContent = 'Updating…'; K.api('system/update', { body: {} }).then(function (r) { K.toast(r.ok ? 'Updated to version ' + r.now + '. Reloading…' : 'You already have the latest version, or the update could not finish. Please try again later.', !r.ok); if (r.ok) setTimeout(function () { location.reload(); }, 1200); else e.target.disabled = false; }).catch(function (er) { e.target.disabled = false; K.fail(er); }); };
      $('[data-lks]', b).onclick = function () { var f = K.read(b), on = +f.lock_on ? 1 : 0, lm = Math.max(1, Math.min(240, +f.lock_minutes || 10)); save({ lock_on: on, lock_minutes: lm }).then(function () { window.DESK.lock_min = on ? lm : 0; }); };
      $('[data-sm]', b).onclick = function () { var f = K.read(b); save({ smtp: { host: f.host, port: +f.port, user: f.user, pass: f.pass, secure: f.secure } }); };
      $('[data-te]', b).onclick = function () { K.api('system/test-email', { body: {} }).then(function (r) { K.toast(r.message, !r.ok); }).catch(K.fail); };
      $('[data-dl]', b).onclick = function () { K.confirm('Load sample data? Any existing sample data is replaced.', 'Load').then(function (y) { if (y) K.api('system/demo', { body: {} }).then(function (r) { K.toast(r.message); K.refreshBadges(); }).catch(K.fail); }); };
      $('[data-dr]', b).onclick = function () { K.confirm('Remove all sample data? Real records stay.', 'Remove', true).then(function (y) { if (y) K.api('system/demo', { body: { remove: 1 } }).then(function (r) { K.toast(r.message); K.refreshBadges(); }).catch(K.fail); }); };
    }
  };
  K.S = { sales: salesState, pay: payState, crm: crmState, stock: stockState, exp: expState, rep: repState };
})();

/* Blog */
(function () {
  var $ = K.$, esc = K.esc;
  K.V.blog = function (v) {
    v.innerHTML = K.head('Blog', 'Buying guides and news for your customers. Write an article here, add a cover photo and publish it to the website.', '<button class="btn sun" data-new>' + K.ic(K.ICONS.plus) + 'New article</button>') + '<div class="box" data-list><div class="empty">Loading…</div></div>';
    var load = function () {
      K.api('blog').then(function (rows) {
        var l = $('[data-list]', v);
        if (!rows.length) { l.innerHTML = '<div class="empty">No articles yet. Write your first one.</div>'; return; }
        l.innerHTML = K.table([
          { label: 'Article', f: function (r) { return '<div class="blrow">' + (r.image ? '<img src="' + esc(r.image) + '" alt="">' : '<span class="blph"></span>') + '<div><b>' + esc(r.title) + '</b><br><span class="tiny">' + esc(String(r.excerpt || '').slice(0, 90)) + '</span></div></div>'; } },
          { label: 'Topic', k: 'topic' }, { label: 'Date', f: function (r) { return K.d(String(r.date).slice(0, 10)); } },
          { label: 'Status', f: function (r) { return r.status === 'publish' ? K.badge('paid', 'Published') : K.badge('draft', 'Draft'); } },
          { label: '', f: function (r) { return '<button class="btn sm" data-ed="' + r.id + '">Edit</button> ' + (r.status === 'publish' ? '<a class="btn sm ghost" target="_blank" href="' + esc(r.url) + '">View</a>' : ''); } }
        ], rows);
      }).catch(K.fail);
    };
    var edit = function (p) {
      p = p || { title: '', topic: '', excerpt: '', content: '', image: '', status: 'draft' };
      var d = K.drawer(p.id ? 'Edit article' : 'New article',
        K.field('Title', 'title', p.title, 'text', { req: 1 }) +
        '<div class="grid2">' + K.field('Topic', 'topic', p.topic, 'text', { ph: 'e.g. Buying guide' }) + '<div class="f"><label>Cover photo</label><div class="row"><img data-img src="' + esc(p.image || '') + '" alt="" style="width:96px;height:64px;object-fit:cover;border-radius:8px;background:#eef1f6' + (p.image ? '' : ';display:none') + '"><button type="button" class="btn sm" data-pick>Choose photo</button></div></div></div>' +
        K.field('Short summary (shown on the blog page)', 'excerpt', p.excerpt, 'textarea') +
        '<div class="f"><label>Article</label><div class="row" style="gap:6px;margin-bottom:6px"><button type="button" class="btn sm" data-fmt="h2">Heading</button><button type="button" class="btn sm" data-fmt="b">Bold</button><button type="button" class="btn sm" data-fmt="li">List item</button><button type="button" class="btn sm" data-fmt="a">Link</button></div><textarea name="content" style="min-height:340px">' + esc(p.content) + '</textarea><span class="hint">Leave an empty line between paragraphs.</span></div>',
        '<button class="btn" data-draft>Save draft</button><button class="btn pri" data-pub>' + (p.status === 'publish' ? 'Update' : 'Publish') + '</button>' + (p.id ? '<button class="btn danger" data-del style="margin-right:auto">Delete</button>' : ''));
      var img = p.image || '';
      $('[data-pick]', d).onclick = function () { K.pickImage().then(function (u) { if (u) { img = u; var i = $('[data-img]', d); i.src = u; i.style.display = ''; } }); };
      var ta = $('textarea[name=content]', d);
      d.addEventListener('click', function (e) {
        var b = e.target.closest('[data-fmt]'); if (!b) return;
        var s = ta.selectionStart, en = ta.selectionEnd, sel = ta.value.slice(s, en) || 'text', t = b.dataset.fmt, out;
        if (t === 'h2') out = '\n<h2>' + sel + '</h2>\n'; else if (t === 'b') out = '<strong>' + sel + '</strong>'; else if (t === 'li') out = '<ul><li>' + sel + '</li></ul>'; else { var u = prompt('Link address'); if (!u) return; out = '<a href="' + u + '">' + sel + '</a>'; }
        ta.setRangeText(out, s, en, 'end'); ta.focus();
      });
      var save = function (status) {
        var f = K.read(d); if (!f.title) { K.toast('Add a title', true); return; }
        K.api('blog', { body: { id: p.id, title: f.title, topic: f.topic, excerpt: f.excerpt, content: f.content, image: img, status: status } }).then(function () { K.toast(status === 'publish' ? 'Published' : 'Draft saved'); K.closeDrawer(); load(); }).catch(K.fail);
      };
      $('[data-draft]', d).onclick = function () { save('draft'); };
      $('[data-pub]', d).onclick = function () { save('publish'); };
      if (p.id) $('[data-del]', d).onclick = function () { K.confirm('Delete this article?', 'Delete', true).then(function (y) { if (y) K.api('blog/' + p.id, { method: 'DELETE' }).then(function () { K.toast('Deleted'); K.closeDrawer(); load(); }).catch(K.fail); }); };
    };
    $('[data-new]', v).onclick = function () { edit(); };
    v.addEventListener('click', function (e) { var b = e.target.closest('[data-ed]'); if (b) K.api('blog/' + b.dataset.ed).then(edit).catch(K.fail); });
    load();
  };

  /* ================================================================ TRAINING */
  var $$ = K.$$, money = K.money, I = K.ICONS, ic = K.ic, D = window.DESK;
  var opts = function (l) { return l.map(function (x) { return [x, x]; }); };
  var trState = { q: '' };
  var trWhen = function (t) {
    var n = (t.jobs || []).filter(function (j) { return +j.attended; }).length;
    if (t.stage === 'Completed') return t.cert_no ? esc(t.cert_no) : 'Finished ' + K.ds(t.finished || t.updated);
    if (t.stage === 'In training') return 'Since ' + K.ds(t.started) + (n ? ' · ' + n + (n === 1 ? ' job' : ' jobs') : '');
    return 'Applied ' + K.ds(t.created);
  };
  K.V.training = function (v) {
    K.api('training').then(function (r) {
      var list = r.trainees, stages = r.stages;
      v.innerHTML = K.head('Training', 'Applications for the hands-on technical training. Only the owner and managers see these details.', '<button class="btn sun" data-nt>' + ic(I.plus) + 'Add applicant</button>') +
        '<div class="board b5">' + stages.map(function (s) {
          var ls = list.filter(function (t) { return t.stage === s; });
          return '<div class="lane" data-tlane="' + esc(s) + '"><h4>' + esc(s) + '<span>' + ls.length + '</span></h4>' + ls.map(function (t) { return '<div class="ticket" draggable="' + (t.cert_no ? 'false' : 'true') + '" data-tr="' + t.id + '"><b>' + esc(t.name) + '</b><small>' + esc([t.course, t.school].filter(Boolean).join(' · ')) + '</small><div class="row"><span class="st">' + esc(t.interest === 'Both' || !t.interest ? 'Solar and IT' : t.interest) + '</span><small>' + trWhen(t) + '</small></div></div>'; }).join('') + '</div>';
        }).join('') + '</div>' + (list.length ? '' : '<div class="box"><p class="sub">No applications yet. They arrive from the Apply form on the Training page.</p></div>');
      $('[data-nt]', v).onclick = function () { K.newTrainee(); };
      $$('[data-tr]', v).forEach(function (t) {
        t.onclick = function () { K.editTrainee(list.filter(function (x) { return x.id == t.dataset.tr; })[0], r); };
        t.ondragstart = function (e) { e.dataTransfer.setData('text', t.dataset.tr); t.classList.add('drag'); };
        t.ondragend = function () { t.classList.remove('drag'); };
      });
      $$('[data-tlane]', v).forEach(function (l) {
        l.ondragover = function (e) { e.preventDefault(); l.classList.add('over'); };
        l.ondragleave = function () { l.classList.remove('over'); };
        l.ondrop = function (e) { e.preventDefault(); l.classList.remove('over'); K.api('training/' + e.dataTransfer.getData('text'), { body: { stage: l.dataset.tlane } }).then(function () { K.toast('Moved to ' + l.dataset.tlane); K.V.training(v); }).catch(K.fail); };
      });
    }).catch(K.fail);
  };
  K.newTrainee = function () {
    var m = K.modal('Add applicant', '<p class="tiny">For someone who applied by phone or in person. Website applications arrive here on their own.</p><div class="grid2">' + K.field('Full name', 'name', '', 'text') + K.field('Phone', 'phone', '', 'tel') + '</div><div class="grid2">' + K.field('School or college', 'school', '', 'text') + K.field('Course', 'course', '', 'text', { ph: 'e.g. Electrical installation' }) + '</div><div class="grid3">' + K.field('Interested in', 'interest', '', 'select', { options: [['', 'Choose…'], ['Solar', 'Solar'], ['IT', 'IT'], ['Both', 'Solar and IT']] }) + K.field('Can start', 'start', '', 'text', { ph: 'e.g. January 2027' }) + K.field('Email (optional)', 'email', '', 'email') + '</div>' + K.field('Date they applied', 'applied', K.today(), 'date') +
      K.field('They are 18 or over', 'adult', 0, 'toggle') + K.field('They agreed we can keep their details for this application', 'consent', 0, 'toggle', { hint: 'Applications that do not go ahead are deleted after 12 months.' }),
      '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Add</button>');
    $('[data-s]', m).onclick = function () { K.api('training', { body: K.read(m) }).then(function () { K.closeModal(); K.toast('Added under Applied'); K.route(); }).catch(K.fail); };
  };
  K.editTrainee = function (t, r) {
    var jobs = (t.jobs || []);
    var body = (t.cert_no ? '' : '<div class="grid2">' + K.field('Full name', 'name', t.name, 'text') + K.field('Phone', 'phone', K.phone(t.phone), 'tel') + '</div><div class="grid2">' + K.field('School or college', 'school', t.school, 'text') + K.field('Course', 'course', t.course || '', 'text') + '</div><div class="grid2">' + K.field('Interested in', 'interest', t.interest, 'select', { options: [['Solar', 'Solar'], ['IT', 'IT'], ['Both', 'Solar and IT']] }) + K.field('Can start', 'start_when', t.start_when || '', 'text') + '</div>' + K.field('Email (optional)', 'email', t.email || '', 'email') + '<p class="tiny">The name and "Interested in" are printed on the certificate. Applied ' + K.d(t.created) + '.</p>') + (!t.cert_no ? '' : '<dl class="kv"><dt>Phone</dt><dd>' + esc(K.phone(t.phone)) + '</dd>' + (t.email ? '<dt>Email</dt><dd>' + esc(t.email) + '</dd>' : '') + '<dt>School or college</dt><dd>' + esc(t.school) + '</dd>' + (t.course ? '<dt>Course</dt><dd>' + esc(t.course) + '</dd>' : '') + '<dt>Interested in</dt><dd>' + esc(t.interest === 'Both' ? 'Solar and IT' : t.interest) + '</dd>' + (t.start_when ? '<dt>Can start</dt><dd>' + esc(t.start_when) + '</dd>' : '') + '<dt>Applied</dt><dd>' + K.d(t.created) + '</dd>' + (t.cert_no ? '<dt>Certificate</dt><dd class="mono">' + esc(t.cert_no) + '</dd>' : '') + '</dl>') +
      (t.cert_no ? '<dl class="kv"><dt>Stage</dt><dd>Completed</dd><dt>Started</dt><dd>' + K.d(t.started) + '</dd><dt>Finished</dt><dd>' + K.d(t.finished) + '</dd></dl><p class="tiny">Certificate ' + esc(t.cert_no) + ' has been issued, so the stage and dates are fixed.</p>' : '<div class="grid3">' + K.field('Stage', 'stage', t.stage, 'select', { options: opts(r.stages) }) + K.field('Started', 'started', t.started || '', 'date') + K.field('Finished', 'finished', t.finished || '', 'date') + '</div>') +
      K.field('Progress notes', 'notes', t.notes || '', 'textarea') +
      (t.stage === 'Completed' ? '<div class="box" style="margin:10px 0"><b>For the training page</b>' + K.field('What they say about the training', 'quote', t.quote || '', 'textarea', { ph: 'In their words, one or two sentences' }) + K.field('They agree to it being shown on the website (first name and course only)', 'quote_ok', +t.quote_ok ? 1 : 0, 'toggle') + '</div>' : '') +
      '<div class="flabel">Jobs attended</div>' + (jobs.length ? '<ul class="list">' + jobs.map(function (j) { return '<li><span>' + esc(j.title || ('Job ' + j.job_id)) + (j.date ? ' · ' + K.d(j.date) : '') + ' · ' + (+j.attended ? 'attended' : 'not yet ticked') + '</span>' + (t.cert_no ? '' : '<button class="btn ghost sm" data-rj="' + j.job_id + '" aria-label="Remove">' + ic(I.x) + '</button>') + '</li>'; }).join('') + '</ul>' : '<p class="tiny">None yet.</p>') +
      (t.stage === 'In training' ? '<div class="toolbar"><select data-aj style="max-width:320px"><option value="">Add to a job…</option>' + r.jobs.filter(function (j) { var d = String(j.date || '').slice(0, 10); return (!d || !t.started || d >= t.started) && !jobs.some(function (x) { return +x.job_id === +j.id; }); }).map(function (j) { return '<option value="' + j.id + '">' + esc((j.title || 'Job ' + j.id) + (j.date ? ' · ' + K.d(j.date) : '')) + '</option>'; }).join('') + '</select></div>' : '');
    if (t.stage === 'Completed' && t.cert_ready) body = '<div class="notice warn">' + esc(t.cert_ready) + '</div>' + body;
    var m = K.modal(esc(t.name), body, (t.cert_no ? '' : '<button class="btn danger" data-del>Delete</button>') + (t.phone ? '<a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(t.phone) + '">' + ic(I.wa) + 'WhatsApp</a>' : '') + (t.stage === 'Completed' && !t.cert_ready ? '<button class="btn" data-cert>' + ic(I.dl) + 'Certificate</button>' : '') + '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-s>Save</button>');
    $('[data-s]', m).onclick = function () { K.api('training/' + t.id, { body: K.read(m) }).then(function () { K.closeModal(); K.toast('Saved'); K.route(); }).catch(K.fail); };
    var aj = $('[data-aj]', m); if (aj) aj.onchange = function () { if (!aj.value) return; K.api('training/' + t.id, { body: { add_job: +aj.value } }).then(function (nt) { K.closeModal(); K.toast('Added to the job. The technicians can tick attendance.'); K.editTrainee(nt, r); }).catch(K.fail); };
    $$('[data-rj]', m).forEach(function (b) { b.onclick = function () { K.api('training/' + t.id, { body: { remove_job: +b.dataset.rj } }).then(function (nt) { K.closeModal(); K.editTrainee(nt, r); }).catch(K.fail); }; });
    var cb = $('[data-cert]', m); if (cb) cb.onclick = function () { K.open('training/' + t.id + '/certificate'); };
    var dl = $('[data-del]', m); if (dl) dl.onclick = function () { K.confirm('Delete ' + esc(t.name) + '\'s application and record? This cannot be undone.', 'Delete', true).then(function (y) { if (y) K.api('training/' + t.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.toast('Deleted'); K.route(); }).catch(K.fail); }); };
  };

  /* ------------------------------------------------------------ careers: open roles on the website and applications, in the Desk */
  var carState = { tab: 'apps', role: '', q: '' };
  K.V.careers = function (v) {
    K.api('careers').then(function (r) {
      var list = r.applicants, stages = r.stages, roles = r.roles || [];
      var openN = roles.filter(function (x) { return +x.open; }).length;
      v.innerHTML = K.head('Careers', 'Applications from the Careers page on the website, with CVs. Only people with Careers access see them.', '<a class="btn" target="_blank" rel="noopener" href="' + esc((K.me.site || '/') .replace(/\/?$/, '/') + 'careers/') + '">Careers page</a><button class="btn sun" data-na>' + ic(I.plus) + 'Add applicant</button>') +
        K.tabs('car', [['apps', 'Applications', list.filter(function (a) { return a.stage !== 'Hired' && a.stage !== 'Not selected'; }).length || ''], ['roles', 'Open roles', openN || '']], carState.tab) + '<div data-cb></div>';
      $$('[data-tabs="car"] button', v).forEach(function (b) { b.onclick = function () { carState.tab = b.dataset.t; K.V.careers(v); }; });
      $('[data-na]', v).onclick = function () { K.editApplicant(null, r, function () { K.V.careers(v); }); };
      var cb = $('[data-cb]', v);
      if (carState.tab === 'roles') { rolesTab(cb, roles, r, function () { K.V.careers(v); }); return; }
      var names = Array.from(new Set(list.map(function (a) { return a.role; }).filter(Boolean)));
      var draw = function () {
        var q = carState.q.toLowerCase();
        var ls = list.filter(function (a) { return (!carState.role || a.role === carState.role) && (!q || (a.name + ' ' + a.phone + ' ' + a.location + ' ' + a.training).toLowerCase().indexOf(q) > -1); });
        $('[data-board]', cb).innerHTML = stages.map(function (s) {
          var l = ls.filter(function (a) { return a.stage === s; });
          return '<div class="lane" data-alane="' + esc(s) + '"><h4>' + esc(s) + '<span>' + l.length + '</span></h4>' + l.map(function (a) {
            return '<div class="ticket" draggable="true" data-ap="' + a.id + '"><b>' + esc(a.name) + '</b><small>' + esc(a.role) + '</small><small>' + esc([a.experience, a.licence && a.licence !== 'None' ? 'EPRA ' + a.licence : '', a.location].filter(Boolean).join(' · ')) + '</small><div class="meta"><span>' + K.ds(String(a.created).slice(0, 10)) + '</span>' + (a.has_cv ? '<span class="pill">CV</span>' : '') + (+a.rating ? '<span>' + '★'.repeat(+a.rating) + '</span>' : '') + '</div></div>';
          }).join('') + '</div>';
        }).join('');
        $$('[data-ap]', cb).forEach(function (t) {
          t.onclick = function () { K.editApplicant(list.filter(function (x) { return x.id == t.dataset.ap; })[0], r, function () { K.V.careers(v); }); };
          t.ondragstart = function (e) { e.dataTransfer.setData('text', t.dataset.ap); };
        });
        $$('[data-alane]', cb).forEach(function (l) {
          l.ondragover = function (e) { e.preventDefault(); l.classList.add('over'); };
          l.ondragleave = function () { l.classList.remove('over'); };
          l.ondrop = function (e) { e.preventDefault(); l.classList.remove('over'); K.api('careers/' + e.dataTransfer.getData('text'), { body: { stage: l.dataset.alane } }).then(function () { K.toast('Moved to ' + l.dataset.alane); K.V.careers(v); }).catch(K.fail); };
        });
      };
      cb.innerHTML = '<div class="toolbar"><input type="search" placeholder="Search name, phone, area or training" data-q value="' + esc(carState.q) + '" style="max-width:320px">' + (names.length > 1 ? '<select data-rf style="max-width:260px"><option value="">All roles</option>' + names.map(function (n) { return '<option' + (n === carState.role ? ' selected' : '') + '>' + esc(n) + '</option>'; }).join('') + '</select>' : '') + '</div>' +
        (list.length ? '<div class="board b6" data-board></div>' : '<div class="box empty"><p>No applications yet.</p><p class="tiny">Add the open roles under <b>Open roles</b>. Applications from the Careers page then arrive here with the CV, and you get an email for each one.</p></div>');
      $('[data-q]', cb).oninput = function () { carState.q = this.value; if (list.length) draw(); };
      var rf = $('[data-rf]', cb); if (rf) rf.onchange = function () { carState.role = rf.value; draw(); };
      if (list.length) draw();
    }).catch(K.fail);
  };
  var rolesTab = function (cb, roles, r, done) {
    var rows = roles.map(function (x) { return Object.assign({}, x); });
    var draw = function () {
      cb.innerHTML = '<p class="sub">Open roles show on the Careers page with an Apply button. Close a role when it is filled; it stays here to reopen later.</p>' +
        (rows.length ? rows.map(function (x, i) {
          return '<div class="box rolebox" data-ri="' + i + '"><div class="grid3">' + K.field('Job title', 'title', x.title, 'text', { ph: 'e.g. Solar PV technician' }) + K.field('Type', 'type', x.type || 'Full time', 'select', { options: r.types.map(function (t) { return [t, t]; }) }) + K.field('Location', 'location', x.location || '', 'text', { ph: 'e.g. Nairobi, with travel' }) + '</div>' +
            K.field('Short description', 'summary', x.summary || '', 'textarea', { ph: 'What the person will do, in two or three sentences' }) +
            K.field('What they need (one per line)', 'needs', x.needs || '', 'textarea', { ph: 'Certificate or diploma in electrical work\nEPRA T1 licence or working towards it\nComfortable working at height' }) +
            '<div class="grid3">' + K.field('Apply by (optional)', 'closes', x.closes || '', 'date') + K.field('Open on the website', 'open', +x.open ? 1 : 0, 'toggle') + '<div class="f" style="align-self:end"><button class="btn ghost" data-rx="' + i + '">Remove role</button></div></div></div>';
        }).join('') : '<div class="box empty"><p>No roles yet.</p></div>') +
        '<div class="toolbar"><button class="btn" data-ra>' + ic(I.plus) + 'Add a role</button><button class="btn pri" data-rs>Save roles</button></div>';
      $$('[data-ri]', cb).forEach(function (bx) { var i = +bx.dataset.ri; bx.oninput = bx.onchange = function () { var f = K.read(bx); Object.assign(rows[i], f, { id: rows[i].id }); }; });
      $('[data-ra]', cb).onclick = function () { rows.push({ title: '', type: 'Full time', location: '', summary: '', needs: '', closes: '', open: 1 }); draw(); var t = $$('[data-ri] [name=title]', cb).pop(); if (t) t.focus(); };
      $$('[data-rx]', cb).forEach(function (b) { b.onclick = function () { rows.splice(+b.dataset.rx, 1); draw(); }; });
      $('[data-rs]', cb).onclick = function () {
        $$('[data-ri]', cb).forEach(function (bx) { var i = +bx.dataset.ri; Object.assign(rows[i], K.read(bx), { id: rows[i].id }); });
        if (rows.some(function (x) { return !String(x.title || '').trim(); })) { K.toast('Give every role a job title, or remove it.', true); return; }
        K.api('careers/roles', { body: { roles: rows } }).then(function (res) { K.toast(res.message); done(); }).catch(K.fail);
      };
    };
    draw();
  };
  K.editApplicant = function (a, r, done) {
    var isNew = !a; a = a || { stage: 'New', role: '' };
    var roleOpts = Array.from(new Set((r.roles || []).map(function (x) { return x.title; }).concat(['Any future technician role'], a.role ? [a.role] : []))).map(function (t) { return [t, t]; });
    var exp = ['None yet', 'Less than 1 year', '1 to 2 years', '3 to 5 years', 'More than 5 years'].map(function (t) { return [t, t]; }), lic = ['None', 'T1', 'T2', 'T3', 'Applying for one'].map(function (t) { return [t, t]; });
    var body = (isNew ? '<p class="tiny">For someone who applied in person or by phone. Website applications arrive here on their own.</p><div class="grid2">' + K.field('Full name', 'name', '', 'text') + K.field('Phone', 'phone', '', 'tel') + '</div>' + K.field('Email (optional)', 'email', '', 'email') : '<dl class="kv"><dt>Phone</dt><dd>' + esc(K.phone(a.phone)) + '</dd>' + (a.email ? '<dt>Email</dt><dd>' + esc(a.email) + '</dd>' : '') + '<dt>Applied</dt><dd>' + K.d(String(a.created).slice(0, 10)) + '</dd></dl>' + (a.about ? '<div class="box" style="margin:8px 0"><b>In their words</b><p class="sub" style="white-space:pre-wrap">' + esc(a.about) + '</p></div>' : '')) +
      '<div class="grid2">' + K.field('Role', 'role', a.role || (roleOpts[0] || [''])[0], 'select', { options: roleOpts }) + K.field('Where they live', 'location', a.location || '', 'text') + '</div>' +
      '<div class="grid3">' + K.field('Training or qualification', 'training', a.training || '', 'text') + K.field('Experience', 'experience', a.experience || '', 'select', { options: [['', 'Not said']].concat(exp) }) + K.field('EPRA licence', 'licence', a.licence || '', 'select', { options: [['', 'Not said']].concat(lic) }) + '</div>' +
      (isNew ? K.field('They are 18 or over', 'adult', 0, 'toggle') + K.field('They agreed we can keep their details for this application', 'consent', 0, 'toggle', { hint: 'Applications that do not go ahead are deleted after 12 months.' }) :
        '<div class="grid3">' + K.field('Stage', 'stage', a.stage, 'select', { options: r.stages.map(function (s) { return [s, s]; }) }) + K.field('Interview', 'interview', a.interview ? String(a.interview).slice(0, 16).replace(' ', 'T') : '', 'datetime-local') + K.field('Rating', 'rating', String(+a.rating || 0), 'select', { options: [['0', 'Not rated'], ['1', '★'], ['2', '★★'], ['3', '★★★'], ['4', '★★★★'], ['5', '★★★★★']] }) + '</div>' +
        K.field('Notes', 'notes', a.notes || '', 'textarea', { ph: 'Interview notes, references called, practical test result' }));
    var foot = (isNew ? '<button class="btn" data-mx>Cancel</button>' : '<button class="btn danger" data-del>Delete</button>' + (a.has_cv ? '<button class="btn" data-cv>' + ic(I.dl) + 'Open CV</button>' : '') + '<a class="btn" href="tel:+' + esc(K.waNum(a.phone)) + '">Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/' + K.waNum(a.phone) + '">' + ic(I.wa) + 'WhatsApp</a>') + '<button class="btn pri" data-s>' + (isNew ? 'Add' : 'Save') + '</button>';
    var m = K.modal(isNew ? 'Add applicant' : esc(a.name), body, foot);
    $('[data-s]', m).onclick = function () { var f = K.read(m); K.api('careers' + (isNew ? '' : '/' + a.id), { body: f }).then(function () { K.closeModal(); K.toast(isNew ? 'Added under New' : 'Saved'); done(); }).catch(K.fail); };
    var cv = $('[data-cv]', m); if (cv) cv.onclick = function () { K.open('careers/' + a.id + '/cv'); };
    var dl = $('[data-del]', m); if (dl) dl.onclick = function () { K.confirm('Delete ' + esc(a.name) + '\'s application and CV? This cannot be undone.', 'Delete', true).then(function (y) { if (y) K.api('careers/' + a.id, { method: 'DELETE' }).then(function () { K.closeModal(); K.toast('Deleted'); done(); }).catch(K.fail); }); };
  };
})();
