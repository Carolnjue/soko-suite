/* Dynamic Desk: Opportunity Radar (tenders and projects, Admin reports and drafts, bid checklist, repeat customers, price watch) */
(function () {
  'use strict';
  var K = window.K, $ = K.$, $$ = K.$$, esc = K.esc, money = K.money, I = K.ICONS, ic = K.ic, d = K.d, ds = K.ds;
  I.radar = 'M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0-18 0M12 12m-5 0a5 5 0 1 0 10 0a5 5 0 1 0-10 0M12 12l6-6';
  var S = { tab: 'board', f: 'open', q: '' };
  if (!document.getElementById('rd-css')) { var st = document.createElement('style'); st.id = 'rd-css'; st.textContent = '.rd-t{white-space:normal;max-width:460px;overflow-wrap:anywhere}[data-tabs=rd],[data-tabs=rf]{flex-wrap:wrap;overflow:visible}@media(max-width:700px){.rd-t{max-width:none}[data-tabs=rd] button,[data-tabs=rf] button{flex:0 0 auto}}'; document.head.appendChild(st); }
  var STATUS = ['New', 'Reviewing', 'Bidding', 'Submitted', 'Won', 'Lost', 'Dropped'];
  var fitCls = function (f) { return f >= 70 ? 'paid' : (f >= 45 ? 'partial' : 'draft'); };
  var daysTxt = function (o) { if (o.days == null) return '<span class="tiny">No date</span>'; if (o.days < 0) return '<span class="tiny">Closed</span>'; return '<b' + (o.days <= 3 ? ' class="down"' : '') + '>' + (o.days === 0 ? 'Today' : o.days + ' day' + (o.days === 1 ? '' : 's')) + '</b><br><small>' + ds(o.closes) + ' ' + K.t(o.closes) + '</small>'; };
  var team = null;
  var teamList = function () { if (team) return Promise.resolve(team); return K.api('team').then(function (t) { team = (t || []).map(function (u) { return [u.id, u.name || u.display_name]; }); return team; }).catch(function () { return []; }); };

  K.V.radar = function (v, arg) {
    /* The Radar now runs as its own board at /radar/. */
    var home = (window.SOKO_DESK && SOKO_DESK.home) || (location.origin + '/');
    v.innerHTML = '<div class="empty" style="padding:48px 16px;text-align:center">Opening the Opportunity Radar…</div>';
    location.href = home.replace(/\/?$/, '/') + 'radar/';
    return;
    if (arg) S.tab = arg;
    v.innerHTML = K.head('Opportunity Radar', 'Tenders and projects found for Dynamic Smart Systems every morning, with a fit score, a short report and drafts that wait for you to send.', '<button class="btn" data-chk>Check now</button><button class="btn" data-lnk>Add from a link</button><button class="btn sun" data-add>' + ic(I.plus) + 'Add opportunity</button>') +
      K.tabs('rd', [['board', 'Opportunities'], ['repeat', 'Repeat customers'], ['prices', 'Prices'], ['drafts', 'Drafts'], ['docs', 'Bid documents'], ['setup', 'Keywords and sources']], S.tab) + '<div data-rb></div>';
    $$('[data-tabs="rd"] button', v).forEach(function (b) { b.onclick = function () { S.tab = b.dataset.t; K.V.radar(v); }; });
    $('[data-add]', v).onclick = function () { editOpp({}); };
    $('[data-lnk]', v).onclick = fromLink;
    $('[data-chk]', v).onclick = function (e) { var b = e.currentTarget; b.disabled = true; b.textContent = 'Checking…'; K.api('radar/check', { body: {} }).then(function (r) { K.toast(r.message); S.tab = 'board'; K.V.radar(v); }).catch(function (x) { b.disabled = false; b.textContent = 'Check now'; K.fail(x); }); };
    var box = $('[data-rb]', v);
    ({ board: board, repeat: repeat, prices: prices, drafts: drafts, docs: docs, setup: setup })[S.tab](box);
  };

  /* ------------------------------------------------------------ opportunities */
  var board = function (box) {
    K.api('radar').then(function (rows) {
      var open = rows.filter(function (o) { return ['Won', 'Lost', 'Dropped'].indexOf(o.status) < 0 && !(o.days != null && o.days < 0 && o.status === 'New'); });
      var good = open.filter(function (o) { return o.fit >= 60; }), bid = open.filter(function (o) { return o.status === 'Bidding' || o.status === 'Submitted'; });
      var won = rows.filter(function (o) { return o.status === 'Won'; }).length, lost = rows.filter(function (o) { return o.status === 'Lost'; }).length;
      var soon = open.filter(function (o) { return o.days != null && o.days >= 0 && o.days <= 7 && (o.status === 'Reviewing' || o.status === 'Bidding'); });
      var list = S.f === 'open' ? open : (S.f === 'good' ? good : (S.f === 'bid' ? bid : rows));
      if (S.q) { var q = S.q.toLowerCase(); list = list.filter(function (o) { return (o.title + ' ' + o.buyer + ' ' + o.county).toLowerCase().indexOf(q) >= 0; }); }
      box.innerHTML = '<div class="kpis"><div class="kpi"><small>Open</small><b>' + open.length + '</b></div><div class="kpi"><small>Good fit (60+)</small><b>' + good.length + '</b></div><div class="kpi"><small>Closing in 7 days</small><b class="' + (soon.length ? 'down' : '') + '">' + soon.length + '</b></div><div class="kpi"><small>Won / lost</small><b>' + won + ' / ' + lost + '</b></div></div>' +
        '<div class="toolbar">' + K.tabs('rf', [['open', 'Open', open.length || ''], ['good', 'Good fit', good.length || ''], ['bid', 'Bidding', bid.length || ''], ['all', 'All', rows.length || '']], S.f) + '<input type="search" placeholder="Search title, buyer or county" data-q value="' + esc(S.q) + '" style="max-width:260px"></div>' +
        '<div class="box">' + K.table([
          { k: 'fit', label: 'Fit', n: 1, f: function (o) { return '<span class="st ' + fitCls(o.fit) + '">' + o.fit + '</span>'; } },
          { k: 'title', label: 'Opportunity', f: function (o) { return '<div class="rd-t"><b>' + esc(o.title) + '</b></div><small>' + esc([o.buyer, o.county, o.source].filter(Boolean).join(' · ')) + '</small><br><small class="tiny">' + esc(o.fit_why) + '</small>'; } },
          { k: 'closes', label: 'Closes', f: daysTxt },
          { k: 'status', label: 'Status', f: function (o) { return K.badge(o.status, o.status) + (o.owner ? '<br><small>' + esc(o.owner) + '</small>' : ''); } }
        ], list, { click: 1, empty: 'Nothing here yet', emptySub: ' Press Check now, or add one from a link.' }) + '</div>';
      $$('[data-tabs="rf"] button', box).forEach(function (b) { b.onclick = function () { S.f = b.dataset.t; board(box); }; });
      var qi = $('[data-q]', box); qi.oninput = function () { S.q = qi.value; clearTimeout(qi._t); qi._t = setTimeout(function () { board(box); setTimeout(function () { var n = $('[data-q]', box); n.focus(); n.setSelectionRange(n.value.length, n.value.length); }, 0); }, 350); };
      $$('[data-row]', box).forEach(function (tr) { tr.onclick = function () { openOpp(+tr.dataset.row); }; });
    }).catch(K.fail);
  };

  var openOpp = function (id) {
    Promise.all([K.api('radar/' + id), K.api('radar/documents').catch(function () { return []; }), teamList()]).then(function (res) {
      var o = res[0], docsL = res[1], tm = res[2], ck = o.checklist || [];
      var rep = String(o.report || '').split('\n').map(function (l) { var p = l.split(': '); return '<li>' + (p.length > 1 ? '<b>' + esc(p.shift()) + ':</b> ' + esc(p.join(': ')) : esc(l)) + '</li>'; }).join('');
      var dl = docsL.length ? docsL.map(function (x) { return '<label class="tog" style="padding:4px 0"><span>' + esc(x.name) + ' <small class="tiny">' + (x.expires ? (x.state === 'expired' ? '<b class="down">expired ' + d(x.expires) + '</b>' : (x.state === 'soon' ? 'expires ' + d(x.expires) : 'valid to ' + d(x.expires))) : '') + '</small></span><input type="checkbox" class="sw" data-ck="' + x.id + '"' + (ck.indexOf(+x.id) >= 0 ? ' checked' : '') + '></label>'; }).join('') : '<p class="tiny">Add your certificates and licences under Tax and compliance, with expiry dates; they appear here to tick for each bid.</p>';
      var res2 = o.result || {};
      var m = K.modal(esc(o.title),
        '<p class="tiny">' + esc([o.buyer, o.county, o.category, o.ext_ref, 'from ' + o.source].filter(Boolean).join(' · ')) + '</p>' +
        '<div class="kpis"><div class="kpi"><small>Fit</small><b>' + o.fit + '</b></div><div class="kpi"><small>Closes</small><b>' + (o.closes ? ds(o.closes) + ' ' + K.t(o.closes) : 'Not set') + '</b></div><div class="kpi"><small>Bid security</small><b>' + (+o.bid_security ? money(o.bid_security) : '—') + '</b></div><div class="kpi"><small>Tender fee</small><b>' + (+o.fee ? money(o.fee) : 'Free') + '</b></div></div>' +
        '<div class="flabel">Admin’s report</div><ul class="tiny" style="line-height:1.6;margin:0 0 10px 18px">' + rep + '</ul>' +
        (o.url ? '<p><a class="btn" target="_blank" rel="noopener" href="' + esc(o.url) + '">' + ic(I.dl) + 'Open the tender document</a></p>' : '') +
        '<div class="grid3">' + K.field('Status', 'status', o.status, 'select', { options: STATUS.map(function (s) { return [s, s]; }) }) + K.field('Handled by', 'owner_id', o.owner_id, 'select', { options: [['0', 'Nobody yet']].concat(tm) }) + K.field('Closes', 'closes', o.closes ? String(o.closes).slice(0, 16).replace(' ', 'T') : '', 'datetime-local') + '</div>' +
        '<div class="grid3">' + K.field('Site visit or pre-bid meeting', 'site_visit', o.site_visit ? String(o.site_visit).slice(0, 16).replace(' ', 'T') : '', 'datetime-local') + K.field('Bid security (KES)', 'bid_security', +o.bid_security || '', 'number') + K.field('Our estimate of the value (KES)', 'est_value', +o.est_value || '', 'number') + '</div>' +
        '<div class="flabel">Bid checklist: documents needed for this bid</div><div data-cks>' + dl + '</div>' +
        '<div data-lost' + (o.status === 'Lost' || o.status === 'Dropped' ? '' : ' hidden') + '><div class="grid3">' + K.field('Who won', 'winner', res2.winner || '', 'text') + K.field('Winning price (KES)', 'wprice', res2.price || '', 'number') + K.field('Reason', 'reason', res2.reason || '', 'text', { ph: 'e.g. price, missing document, no bid' }) + '</div></div>' +
        K.field('Notes', 'notes', o.notes || '', 'textarea') +
        '<div class="flabel">Drafts by Admin <small class="tiny">kept here until someone sends them</small></div><div class="acts" style="flex-wrap:wrap;margin-bottom:8px">' + (o.kind === 'repeat' ? '<button class="btn" data-dr="repeat">Reminder to the customer</button>' : '<button class="btn" data-dr="cover">Bid cover letter</button><button class="btn" data-dr="supplier">Price request to a supplier</button><button class="btn" data-dr="intro">Introduction to an NGO or contractor</button>') + '</div>' +
        ((o.drafts || []).length ? K.table([{ k: 'subject', label: 'Draft', f: function (x) { return esc(x.subject) + '<br><small>' + ds(x.created) + '</small>'; } }, { k: 'status', label: 'Status', f: function (x) { return K.badge(x.status === 'Sent' ? 'sent' : 'draft', x.status); } }], o.drafts, { click: 1 }) : ''),
        (+o.quote_id ? '<button class="btn" data-q>Open bid quotation</button>' : '<button class="btn" data-q>Prepare bid quotation</button>') + (o.status !== 'Won' ? '<button class="btn sun" data-won>Mark as won</button>' : (+o.job_id ? '<button class="btn" data-job>Open the job</button>' : '')) + '<button class="btn" data-mx>Close</button><button class="btn pri" data-go>Save</button>', true);
      $('[name=status]', m).onchange = function (e) { $('[data-lost]', m).hidden = ['Lost', 'Dropped'].indexOf(e.target.value) < 0; };
      var save = function () {
        var b = K.read(m);
        b.checklist = $$('[data-ck]', m).filter(function (x) { return x.checked; }).map(function (x) { return +x.dataset.ck; });
        b.result = { winner: b.winner, price: b.wprice, reason: b.reason }; delete b.winner; delete b.wprice; delete b.reason;
        $$('[data-ck]', m).forEach(function (x) { delete b[x.name]; });
        return K.api('radar/' + o.id, { body: b });
      };
      $('[data-go]', m).onclick = function () { save().then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
      $$('[data-dr]', m).forEach(function (b) { b.onclick = function () { save().then(function () { return K.api('radar/' + o.id + '/draft', { body: { kind: b.dataset.dr } }); }).then(function (r) { K.toast(r.message); K.closeModal(); editDraft(r.id, function () { openOpp(o.id); }); }).catch(K.fail); }; });
      $$('[data-row]', m).forEach(function (tr) { tr.onclick = function () { K.closeModal(); editDraft(+tr.dataset.row, function () { openOpp(o.id); }); }; });
      $('[data-q]', m).onclick = function () {
        save().then(function () {
          K.closeModal();
          if (+o.quote_id) { location.hash = '#sales'; K.toast('Open the quotation from Sales.'); return; }
          K.editDoc('quote', null, { name: o.buyer || o.title }, function (r) { K.api('radar/' + o.id, { body: { quote_id: r.id, status: 'Bidding' } }).then(function () { K.toast('Quotation linked to this bid.'); }); });
        }).catch(K.fail);
      };
      var w = $('[data-won]', m); if (w) w.onclick = function () { save().then(function () { return K.confirm('Mark this as won? The buyer becomes a customer' + (+o.quote_id ? ', the bid quotation becomes an invoice' : '') + ' and a job opens in Installations.', 'Mark as won'); }).then(function (y) { if (!y) return; K.api('radar/' + o.id + '/won', { body: {} }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); }).catch(K.fail); };
      var jb = $('[data-job]', m); if (jb) jb.onclick = function () { K.closeModal(); K.jobFile ? K.jobFile(+o.job_id) : (location.hash = '#jobs'); };
    }).catch(K.fail);
  };

  var editOpp = function (pre) {
    var m = K.modal('Add an opportunity', K.field('Title', 'title', pre.title || '', 'text', { ph: 'e.g. Supply and installation of solar PV at Kiambu Level 4 Hospital' }) +
      '<div class="grid2">' + K.field('Buyer', 'buyer', pre.buyer || '', 'text') + K.field('County or town', 'county', pre.county || '', 'text') + '</div>' +
      '<div class="grid3">' + K.field('Type', 'kind', pre.kind || 'tender', 'select', { options: [['tender', 'Tender or RFQ'], ['ngo', 'NGO or partner project'], ['repeat', 'Existing customer'], ['lead', 'Lead from a call or WhatsApp']] }) + K.field('Closes', 'closes', pre.closes ? String(pre.closes).slice(0, 16).replace(' ', 'T') : '', 'datetime-local') + K.field('Reference', 'ext_ref', pre.ext_ref || '', 'text') + '</div>' +
      K.field('Link to the tender or advert', 'url', pre.url || '', 'url') + K.field('Notes', 'notes', pre.notes || '', 'textarea', { ph: 'Who told you, what they need' }) + (pre.note ? '<p class="tiny">' + esc(pre.note) + '</p>' : ''),
      '<button class="btn" data-mx>Cancel</button><button class="btn sun" data-go>Add to the Radar</button>');
    $('[data-go]', m).onclick = function () { var b = K.read(m); b.source = pre.url ? 'Added from a link' : 'Added by hand'; K.api('radar', { body: b }).then(function (r) { K.closeModal(); K.toast('Added. Admin scored it.'); openOpp(r.id); }).catch(K.fail); };
  };
  var fromLink = function () {
    var m = K.modal('Add from a link', K.field('Paste the link to the tender or advert', 'url', '', 'url', { ph: 'https://…' }), '<button class="btn" data-mx>Cancel</button><button class="btn pri" data-go>Read the page</button>');
    $('[data-go]', m).onclick = function (e) { e.currentTarget.disabled = true; K.api('radar/link', { body: K.read(m) }).then(function (r) { K.closeModal(); editOpp(r); }).catch(function (x) { e.currentTarget.disabled = false; K.fail(x); }); };
  };

  /* ------------------------------------------------------------ drafts */
  var editDraft = function (id, back) {
    K.api('radar/drafts').then(function (all) {
      var x = all.filter(function (r) { return +r.id === +id; })[0]; if (!x) return;
      var sent = x.status === 'Sent';
      var m = K.modal((sent ? 'Sent: ' : 'Draft by Admin: ') + esc(x.subject), K.field('Send to (email)', 'to_email', x.to_email || '', 'text', { ph: 'name@example.com, several separated by commas' }) + K.field('Subject', 'subject', x.subject, 'text') + K.field('Message', 'body', x.body, 'textarea') + (sent ? '<p class="tiny">Sent ' + ds(x.sent_at) + ' ' + K.t(x.sent_at) + '.</p>' : '<p class="tiny">Nothing is sent until you press Send.</p>'),
        (sent ? '' : '<button class="btn" data-del>Delete</button><button class="btn" data-cp>Copy text</button><button class="btn" data-sv>Save draft</button><button class="btn sun" data-send>Send</button>') + '<button class="btn" data-mx>Close</button>', true);
      var ta = $('textarea', m); if (ta) ta.style.minHeight = '260px';
      if (sent) { $$('input,textarea', m).forEach(function (i) { i.readOnly = true; }); return; }
      var done = function (r) { K.closeModal(); K.toast(r.message); if (back) back(); else K.route(); };
      $('[data-sv]', m).onclick = function () { K.api('radar/drafts/' + id, { body: K.read(m) }).then(done).catch(K.fail); };
      $('[data-send]', m).onclick = function () { var b = K.read(m); K.confirm('Send this email to ' + (b.to_email || 'nobody yet') + '?', 'Send').then(function (y) { if (y) K.api('radar/drafts/' + id + '/send', { body: b }).then(done).catch(K.fail); }); };
      $('[data-del]', m).onclick = function () { K.api('radar/drafts/' + id, { body: { delete: 1 } }).then(done).catch(K.fail); };
      $('[data-cp]', m).onclick = function () { var b = K.read(m); try { navigator.clipboard.writeText(b.subject + '\n\n' + b.body); K.toast('Copied.'); } catch (e) { K.toast('Select the text and copy it.', true); } };
    }).catch(K.fail);
  };
  var drafts = function (box) {
    K.api('radar/drafts').then(function (rows) {
      box.innerHTML = '<div class="box"><p class="sub">Cover letters, price requests, introductions and reminders that Admin drafted. Each one waits here until a member of the team checks it and presses Send.</p>' + K.table([{ k: 'subject', label: 'Draft', f: function (x) { return '<b>' + esc(x.subject) + '</b><br><small>' + esc(x.opp || '') + '</small>'; } }, { k: 'created', label: 'Drafted', f: function (x) { return ds(x.created); } }, { k: 'status', label: 'Status', f: function (x) { return K.badge(x.status === 'Sent' ? 'sent' : 'draft', x.status === 'Sent' ? 'Sent ' + ds(x.sent_at) : 'Waiting to send'); } }], rows, { click: 1, empty: 'No drafts yet', emptySub: ' Open an opportunity and choose a draft.' }) + '</div>';
      $$('[data-row]', box).forEach(function (tr) { tr.onclick = function () { editDraft(+tr.dataset.row); }; });
    }).catch(K.fail);
  };

  /* ------------------------------------------------------------ repeat customers */
  var repeat = function (box) {
    K.api('radar/repeat').then(function (rows) {
      box.innerHTML = '<div class="box"><p class="sub">Work due from customers you have already installed for: routine services and battery checks. Add one to the Radar to track it and let Admin draft the reminder.</p>' + K.table([
        { k: 'due', label: 'Due', f: function (r) { return d(r.due); } },
        { k: 'name', label: 'Customer', f: function (r) { return '<b>' + esc(r.name || 'Customer') + '</b><br><small>' + esc(K.phone(r.phone || '')) + '</small>'; } },
        { k: 'what', label: 'Work', f: function (r) { return esc(r.what) + '<br><small>' + esc(r.system) + '</small><br><small class="tiny">' + esc(r.why) + '</small>'; } },
        { label: '', f: function (r) { return r.added ? '<span class="tiny">On the Radar</span>' : '<button class="btn" data-rp="' + esc(r.key) + '">Add to Radar</button>'; } }
      ], rows, { empty: 'Nothing due yet', emptySub: ' Completed installations appear here when a service or battery check is due.' }) + '</div>';
      $$('[data-rp]', box).forEach(function (b) { b.onclick = function () { var r = rows.filter(function (x) { return x.key === b.dataset.rp; })[0]; K.api('radar', { body: { title: r.what + ': ' + (r.name || '') + ', ' + r.system, buyer: r.name, kind: 'repeat', source: 'Existing customer', closes: r.due + ' 17:00', notes: r.why + (r.email ? '\nEmail: ' + r.email : '') + (r.phone ? '\nPhone: ' + r.phone : '') } }).then(function (x) { K.api('radar/' + x.id, { body: { status: 'Reviewing' } }); b.outerHTML = '<span class="tiny">On the Radar</span>'; K.toast('Added to the Radar.'); }).catch(K.fail); }; });
    }).catch(K.fail);
  };

  /* ------------------------------------------------------------ prices */
  var prices = function (box) {
    Promise.all([K.api('radar/prices'), K.products ? K.products() : Promise.resolve([]), K.api('radar/settings')]).then(function (res) {
      var rows = res[0], prods = res[1], cfg = res[2], seesCost = rows.some(function (r) { return 'our_cost' in r; }) || cfg.can;
      var moved = rows.filter(function (r) { return Math.abs(r.change) >= +cfg.alert_pct; }), risk = rows.filter(function (r) { return (r.at_risk || []).length; });
      box.innerHTML = '<div class="kpis"><div class="kpi"><small>Watched</small><b>' + rows.length + '</b></div><div class="kpi"><small>Moved ' + cfg.alert_pct + '% or more</small><b class="' + (moved.length ? 'down' : '') + '">' + moved.length + '</b></div><div class="kpi"><small>Quotations at risk</small><b class="' + (risk.length ? 'down' : '') + '">' + risk.reduce(function (a, r) { return a + r.at_risk.length; }, 0) + '</b></div></div>' +
        '<div class="acts" style="margin-bottom:10px"><button class="btn sun" data-np>' + ic(I.plus) + 'Watch a product</button></div>' +
        (risk.length ? '<div class="notice warn"><b>Re-quote before customers accept.</b> ' + risk.map(function (r) { return esc(r.name) + ': ' + r.at_risk.map(function (q) { return esc(q.number) + ' (' + esc(q.customer || '') + ')'; }).join(', '); }).join('; ') + '</div>' : '') +
        '<div class="box">' + K.table([
          { k: 'name', label: 'Product', f: function (r) { return '<b>' + esc(r.name) + '</b><br><small>' + esc([r.side, r.seller, r.status].filter(Boolean).join(' · ')) + '</small>' + (r.product ? '<br><small class="tiny">Our product: ' + esc(r.product) + '</small>' : ''); } },
          { k: 'last_price', label: 'Price now', n: 1, f: function (r) { return +r.last_price ? money(r.last_price) + (r.change ? '<br><small class="' + (r.change > 0 ? 'down' : 'up') + '">' + (r.change > 0 ? '+' : '') + r.change + '%</small>' : '') : '<span class="tiny">Not yet</span>'; } },
          { k: 'our_price', label: 'Our selling price', n: 1, f: function (r) { return +r.our_price ? money(r.our_price) : '—'; } },
          seesCost ? { k: 'suggested', label: 'Suggested', n: 1, f: function (r) { return r.suggested && Math.abs(r.suggested - r.our_price) >= 50 ? money(r.suggested) : '—'; } } : null,
          { k: 'last_checked', label: 'Checked', f: function (r) { return r.last_checked ? ds(r.last_checked) + (r.last_status === 'manual' && r.url ? '<br><small class="tiny">Enter by hand</small>' : '') : '—'; } }
        ], rows, { click: 1, empty: 'No products watched yet', emptySub: ' Add the power stations, panels, batteries and inverters you sell or compare against.' }) + '</div>';
      $('[data-np]', box).onclick = function () { editWatch({}, prods, seesCost, cfg); };
      $$('[data-row]', box).forEach(function (tr) { tr.onclick = function () { editWatch(rows.filter(function (r) { return +r.id === +tr.dataset.row; })[0], prods, seesCost, cfg); }; });
    }).catch(K.fail);
  };
  var editWatch = function (w, prods, seesCost, cfg) {
    var m = K.modal(w.id ? esc(w.name) : 'Watch a product price',
      '<div class="grid2">' + K.field('Product', 'name', w.name || '', 'text', { ph: 'e.g. EcoFlow Delta 2 Max, 3 kW portable power station' }) + K.field('Seller', 'seller', w.seller || '', 'text', { ph: 'e.g. Solar Shop, your supplier' }) + '</div>' +
      '<div class="grid3">' + K.field('Whose price', 'side', w.side || 'Competitor', 'select', { options: [['Competitor', 'A competitor’s shelf price']].concat(seesCost ? [['Supplier', 'Our supplier’s price to us']] : []) }) + K.field('Status', 'status', w.status || 'Watching', 'select', { options: [['Selling', 'We sell it'], ['Watching', 'Watching'], ['Test one unit', 'Test one unit'], ['Dropped', 'Dropped']] }) + K.field('Our product', 'product_id', w.product_id || '', 'select', { options: [['0', 'Not linked']].concat((prods || []).map(function (p) { return [p.id, p.name]; })) }) + '</div>' +
      K.field('Shop page link', 'url', w.url || '', 'url', { hint: 'Checked every morning where the shop publishes its price. Shops that block checks are entered by hand.' }) +
      '<div class="grid2">' + K.field('Price today (KES)', 'price', '', 'number', { hint: w.id ? 'Leave blank to keep the last price' : '' }) + K.field('Availability', 'availability', '', 'text', { ph: 'In stock, pre-order…' }) + '</div>' +
      (w.suggested && cfg.can ? '<div class="notice"><b>Suggested selling price: ' + money(w.suggested) + '</b> (keeps your current margin on the new cost). <button class="btn" data-ap>Use this price</button></div>' : '') +
      '<div data-hist></div>',
      (w.id ? '<button class="btn" data-del>Stop watching</button>' : '') + '<button class="btn" data-mx>Close</button><button class="btn pri" data-go>Save</button>', true);
    if (w.id) K.api('radar/prices/' + w.id + '/history').then(function (h) { if (h.length) $('[data-hist]', m).innerHTML = '<div class="flabel">Price history</div>' + K.table([{ k: 'observed', label: 'Date', f: function (x) { return ds(x.observed); } }, { k: 'price', label: 'Price', n: 1, f: function (x) { return money(x.price); } }, { k: 'method', label: 'How', f: function (x) { return x.method === 'auto' ? 'Read from the shop page' : (x.method === 'applied' ? esc(x.availability) : 'Entered by hand' + (x.availability ? ' · ' + esc(x.availability) : '')); } }], h); });
    $('[data-go]', m).onclick = function () { K.api('radar/prices' + (w.id ? '/' + w.id : ''), { body: K.read(m) }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
    var del = $('[data-del]', m); if (del) del.onclick = function () { K.api('radar/prices/' + w.id, { body: { delete: 1 } }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); };
    var ap = $('[data-ap]', m); if (ap) ap.onclick = function () { K.confirm('Change the selling price to ' + money(w.suggested) + '? The website shop shows it at once.', 'Change price').then(function (y) { if (y) K.api('radar/prices/' + w.id + '/apply', { body: { price: w.suggested } }).then(function (r) { K.closeModal(); K.toast(r.message); K.route(); }).catch(K.fail); }); };
  };

  /* ------------------------------------------------------------ bid documents */
  var docs = function (box) {
    K.api('radar/documents').then(function (rows) {
      box.innerHTML = '<div class="box"><p class="sub">Certificates and licences tenders ask for. They are kept under Tax and compliance; expired ones lower every fit score until renewed.</p>' + K.table([{ k: 'name', label: 'Document', f: function (r) { return '<b>' + esc(r.name) + '</b>' + (r.number ? '<br><small>' + esc(r.number) + '</small>' : ''); } }, { k: 'expires', label: 'Expires', f: function (r) { return r.expires ? (r.state === 'expired' ? '<b class="down">Expired ' + d(r.expires) + '</b>' : (r.state === 'soon' ? '<b>' + d(r.expires) + '</b> <small>soon</small>' : d(r.expires))) : '—'; } }], rows, { empty: 'No documents yet', emptySub: ' Add the tax compliance certificate, CR12, business permit, EPRA and NCA licences under Tax and compliance.' }) + (K.can('compliance') ? '<p><a class="btn" href="#compliance">Open Tax and compliance</a></p>' : '') + '</div>';
    }).catch(K.fail);
  };

  /* ------------------------------------------------------------ keywords and sources */
  var setup = function (box) {
    K.api('radar/settings').then(function (c) {
      var h = c.health || {}, src = [['ppip', 'Government tenders (tenders.go.ke): counties, KPLC, KenGen, schools, hospitals'], ['rerec', 'REREC: solar street lights, high masts'], ['undp', 'UNDP Kenya']];
      box.innerHTML = '<div class="box"><h3>Sources</h3>' + K.table([{ k: 'n', label: 'Source', f: function (s) { return esc(s[1]); } }, { label: 'Last read', f: function (s) { var x = h[s[0]]; return x ? (x.error ? '<b class="down">Not reachable</b><br><small>' + esc(x.error) + '</small>' : ds(x.ok) + ' ' + K.t(x.ok)) : '<span class="tiny">Not yet</span>'; } }], src) +
        '<p class="tiny">Other portals (UNGM, NGO sites, KenGen, newspapers): add them with Add from a link, or by hand.</p>' +
        '<h3>What to look for</h3>' + K.field('Keywords (comma separated)', 'keywords', (c.keywords || []).join(', '), 'textarea', { hint: 'Each morning the Radar searches for these words' }) +
        K.field('Counties you usually work in (comma separated; blank means all of Kenya)', 'counties', (c.counties || []).join(', '), 'text') +
        '<div class="grid2">' + K.field('Price alert when a price moves by (%)', 'alert_pct', c.alert_pct, 'number') + K.field('We qualify for AGPO-reserved tenders', 'agpo', c.agpo, 'toggle') + '</div>' +
        (c.can ? '<button class="btn pri" data-sv>Save</button>' : '<p class="tiny">The owner or manager changes these.</p>') + '</div>';
      var sv = $('[data-sv]', box); if (sv) sv.onclick = function () { K.api('radar/settings', { body: K.read(box) }).then(function (r) { K.toast(r.message); }).catch(K.fail); };
    }).catch(K.fail);
  };
})();
