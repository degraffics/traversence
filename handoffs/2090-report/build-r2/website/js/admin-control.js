/* js/admin-control.js — System Configuration → System Control Board (decisions/0171, release 2b). Each button asks first
 * where it changes something (data-confirm), shows its spinner (TvAsk.busy), answers beside itself (TvAsk.say), and the
 * board is drawn again in place: the stages, where the system stands and each system with its processes, keeping what's
 * open. The board also looks again every 30 seconds while it's showing, and at once when its tab is shown again. The
 * pre-flight fold below is left as it is (its own script runs it). The find box narrows the rows to those whose words,
 * needs or sources hold what's typed; Open all and Close all open or close every row; a held process's link in Holding now
 * opens it; Re-test the four runs the query timings one after another (2026-11-18, laid out after Jason's example board). */
(function () {
  var box = document.getElementById('cb');
  if (!box) return;
  var csrf = box.getAttribute('data-csrf') || '', going = false;

  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(window.tvSafe ? tvSafe(body) : body) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: { message: 'The server didn\'t answer clearly. Try again; still stuck? Write to support@traversence.com.' } }; }); })
      .then(function (j) { if (!j.ok) throw new Error((j.error && j.error.message) || 'Something went wrong. Try again.'); return j; });
  }
  function say(msg, el, bad) { if (window.TvAsk) TvAsk.say(msg, { anchor: el, bad: !!bad }); }

  // an Incident Report's root cause, written by a person (02 §2.6, P12); the answer beside the button, the words in place
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb-ircause]'); if (!b || b.disabled || !window.TvAsk) return;
    e.preventDefault();
    TvAsk.ask('Its root cause, in words', b.getAttribute('data-cb-cur') || '', { yes: 'Write it' }).then(function (v) {
      if (!v) return;
      TvAsk.busy(b, true);
      var z = ''; try { z = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) {}
      post('/admin/api/config/control', { action: 'ircause', id: b.getAttribute('data-cb-ircause'), value: v, tz: z }).then(function (j) {
        TvAsk.busy(b, false); say(j.message || 'Written.', b, false);
        // the line drawn again as the kit draws status lines: Confirmed, with its words
        var rc = b.closest('section') && b.closest('section').querySelector('.cb-rc');
        if (rc) { var p = document.createElement('p'); p.setAttribute('data-tv-status', 'ok'); p.setAttribute('data-tv-label', 'Confirmed:'); p.setAttribute('data-tv-keep', '');
          p.textContent = v; rc.innerHTML = ''; rc.appendChild(p); if (TvAsk.statuses) TvAsk.statuses(rc); }
        b.setAttribute('data-cb-cur', v); b.textContent = 'Change the root cause';
      }, function (err) { TvAsk.busy(b, false); say(err.message, b, true); });
    });
  });
  // an Incident Report's own page (03 §7) carries only its root cause's button: nothing of the board's to draw again
  if (box.classList.contains('cb-irpage')) return;


  // a system's counts filter its rows (Jason, 2026-11-19: "click on trip or held and have the section filter to those"):
  // a press opens the system and shows only that light; again, or Show all, shows every row. Kept through each redraw.
  var lf = {};
  function lfApply() {
    box.querySelectorAll('details.cb-sys').forEach(function (sys) {
      var k = lf[sys.id] || '', on = sys.querySelector('.cb-lfon'), names = { ok: 'working', bad: 'tripped', hold: 'held', warn: 'on a backup', maint: 'in maintenance', off: 'off', wait: 'not tested' };
      sys.querySelectorAll('details.cb-p[data-light]').forEach(function (p) { p.style.display = k && p.getAttribute('data-light') !== k ? 'none' : ''; });
      sys.querySelectorAll('.cb-sum [data-cb-lf]').forEach(function (b) { var is = !!k && b.getAttribute('data-cb-lf') === k; b.classList.toggle('on', is); b.setAttribute('aria-pressed', is ? 'true' : 'false'); });
      if (on) { on.hidden = !k; var w = on.querySelector('[data-cb-lfw]'); if (w) w.textContent = k ? 'Showing only the ' + (names[k] || k) + ' ones.' : ''; }
    });
  }
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb-lf]'); if (!b) return;
    e.preventDefault(); e.stopPropagation();
    var sys = b.closest('details.cb-sys'); if (!sys) return;
    var k = b.getAttribute('data-cb-lf');
    lf[sys.id] = k && lf[sys.id] !== k ? k : '';
    sys.open = true; lfApply();
  }, true);

  // a report's downloads (release 5b): the server builds the CSV or the page as a file; saved here as a file
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb-dl]'); if (!b) return;
    e.preventDefault(); if (window.TvAsk) TvAsk.busy(b, true);
    post('/admin/api/config/control', { action: 'report', format: b.getAttribute('data-cb-dl'), scope: b.getAttribute('data-cb-scope') || '', range: b.getAttribute('data-cb-range') || 'day' }).then(function (j) {
      if (window.TvAsk) TvAsk.busy(b, false);
      var url = URL.createObjectURL(new Blob([j.body], { type: j.type + ';charset=utf-8' })), a = document.createElement('a');
      a.href = url; a.download = j.name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
      say(j.message, b);
    }, function (err) { if (window.TvAsk) TvAsk.busy(b, false); say(err.message, b, true); });
  });

  // the board drawn again in place
  function redraw() {
    if (going) return; going = true;
    var open = {}; box.querySelectorAll('details[id]').forEach(function (d) { open[d.id] = d.open; });
    fetch(location.pathname + location.search, { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (html) {
      if (!html) return;
      var doc = new DOMParser().parseFromString(html, 'text/html'), nb = doc.getElementById('cb');
      if (!nb) return;
      if (box.querySelector('[aria-busy="true"]')) return;   // a press is still working: next time
      ['.cb-strip', '#cb-q3', '.cb-stage', '#cb-alarms', '#cb-times', '#maintenance > summary', '#maintenance .cb-mlist', '#maintenance .cb-uplist', '#cb-p-site-needs'].forEach(function (sel) { var a = box.querySelector(sel), b = nb.querySelector(sel); if (!a || !b) return; var nu = document.importNode(b, true);
        if (nu.id && nu.id in open) nu.open = open[nu.id]; nu.querySelectorAll('details[id]').forEach(function (d) { if (d.id in open) d.open = open[d.id]; });   // what's open stays open
        a.parentNode.replaceChild(nu, a); });
      nb.querySelectorAll('details.cb-sys').forEach(function (n) {
        var cur = document.getElementById(n.id), nu = document.importNode(n, true);
        nu.querySelectorAll('details[id]').forEach(function (d) { if (d.id in open) d.open = open[d.id]; });
        if (n.id in open) nu.open = open[n.id];
        // a notice or an "are you sure" under a row stays where it was (the redraw would wipe it a second after a press)
        var keep = cur ? Array.prototype.map.call(cur.querySelectorAll('.tv-note, .tv-ask'), function (n) { var p = n.previousElementSibling; return [n, p && p.id]; }) : [];
        if (cur) cur.parentNode.replaceChild(nu, cur);
        keep.forEach(function (k) { var after = k[1] && nu.querySelector('#' + CSS.escape(k[1])); if (after) after.parentNode.insertBefore(k[0], after.nextSibling); });
      });
      filter(); afilter(); loadOpen(); lfApply(); tabsApply(); tableReload();
      if (window.TvTime) TvTime.paint(box);
    }).catch(function () {}).then(function () { going = false; });
  }
  // the logbook (0171 §10, release 5a): its one filter (a dropdown button), Show older, and Log an entry with the device's zone
  var logScope = '';
  function logLoad(before, btn) {
    var list = box.querySelector('[data-cb-loglist]'); if (!list) return;
    if (btn) TvAsk.busy(btn, true);
    post('/admin/api/config/control', { action: 'logfeed', scope: logScope, before: before || 0 }).then(function (j) {
      if (btn) { TvAsk.busy(btn, false); var li = btn.closest('li'); if (li) li.remove(); list.insertAdjacentHTML('beforeend', j.html || ''); } else list.innerHTML = j.html || '';
      if (window.TvTime) TvTime.paint(list);
    }, function (err) { if (btn) TvAsk.busy(btn, false); say(err.message, btn || list, true); });
  }
  box.addEventListener('click', function (e) {
    var lb = e.target.closest('[data-cb-logb]'), lw = e.target.closest('.cb-lgw');
    if (lb) { var l = lw.querySelector('.ak-fl'), open = l.hidden; l.hidden = !open; lb.setAttribute('aria-expanded', open ? 'true' : 'false'); return; }
    var lv = e.target.closest('[data-cb-logv]');
    if (lv && lw) { logScope = lv.getAttribute('data-cb-logv'); lw.querySelectorAll('[data-cb-logv]').forEach(function (x) { x.classList.toggle('on', x === lv); });
      lw.querySelector('[data-cb-logname]').textContent = lv.getAttribute('data-label') || lv.textContent; lw.querySelector('.ak-fl').hidden = true; lw.querySelector('[data-cb-logb]').setAttribute('aria-expanded', 'false'); logLoad(0); return; }
    var more = e.target.closest('[data-cb-logmore]');
    if (more) { logLoad(parseInt(more.getAttribute('data-cb-logmore'), 10) || 0, more); return; }
    var note = e.target.closest('[data-cb-lognote]');
    if (note && !note.disabled) { var f = document.getElementById('cb-log-form'); if (!f || !f.reportValidity()) return;
      var tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) {}
      TvAsk.busy(note, true);
      post('/admin/api/config/control', { action: 'lognote', text: f.elements.text.value, scope: f.elements.scope.value, tz: tz }).then(function (j) { TvAsk.busy(note, false); f.reset(); say(j.message || 'Logged.', note); logLoad(0); },
        function (err) { TvAsk.busy(note, false); say(err.message, note, true); }); }
  });
  box.addEventListener('submit', function (e) { if (e.target.id === 'cb-log-form') { e.preventDefault(); var b = e.target.querySelector('[data-cb-lognote]'); if (b) b.click(); } });

  // the historian's trends (0171 §6, release 4b): each loads when its row or system opens, its range buttons switch it in
  // place, and a redraw puts it back from a 5-minute cache (with the range chosen) instead of asking again
  var trCache = {}, trRange = {};
  function loadTrend(h, range, btn) {
    var id = h.getAttribute('data-cb-trend'); range = range || trRange[id] || '24h'; trRange[id] = range;
    var k = id + '|' + range, c = trCache[k];
    if (c && Date.now() - c[0] < 300000) { h.innerHTML = c[1]; h.setAttribute('data-loaded', range); return; }
    if (btn) TvAsk.busy(btn, true); else h.setAttribute('aria-busy', 'true');
    post('/admin/api/config/control', { action: 'trend', id: id, range: range }).then(function (j) {
      trCache[k] = [Date.now(), j.html || '']; h.removeAttribute('aria-busy'); if (btn) TvAsk.busy(btn, false);
      h.innerHTML = j.html || ''; h.setAttribute('data-loaded', range);
    }, function (err) { h.removeAttribute('aria-busy'); if (btn) TvAsk.busy(btn, false); say(err.message, btn || h, true); });
  }
  function loadOpen() {
    box.querySelectorAll('details.cb-p[open] .cb-trend, details.cb-sys[open] > .cb-sys-tr .cb-trend, details.cb-trends[open] .cb-trend').forEach(function (h) {
      var id = h.getAttribute('data-cb-trend'); if (h.getAttribute('data-loaded') !== (trRange[id] || '24h')) loadTrend(h); });
  }
  box.addEventListener('toggle', function (e) { if (e.target.open && e.target.matches && e.target.matches('details.cb-p, details.cb-sys, details.cb-trends')) loadOpen(); }, true);
  box.addEventListener('click', function (e) {
    var r = e.target.closest('[data-cb-range]'); if (!r) return;
    var h = r.closest('.cb-trend'); if (h) { e.preventDefault(); loadTrend(h, r.getAttribute('data-cb-range'), r); }
  });
  loadOpen();
  // find: each process row whose words, needs or sources hold every word typed; its system opens
  var q = box.querySelector('[data-cb-filter]');
  function filter() {
    var words = ((q && q.value) || '').toLowerCase().split(/\s+/).filter(Boolean), any = false;
    box.querySelectorAll('details.cb-sys').forEach(function (sys) {
      var shown = 0;
      sys.querySelectorAll('details.cb-p').forEach(function (p) {
        var hay = p.getAttribute('data-q') || '', hit = words.every(function (w) { return hay.indexOf(w) >= 0; });
        p.hidden = !hit; if (hit) shown++;
      });
      sys.hidden = words.length > 0 && shown === 0;
      if (words.length && shown) sys.open = true;
      if (shown) any = true;
    });
    var none = box.querySelector('.cb-none'); if (none) none.hidden = any || !words.length;
  }
  if (q) q.addEventListener('input', filter);
  // the queue's one filter: a dropdown button (icon, current choice, count, ▾) that admin-kit.js moves into the page's header
  // (Open, Acknowledged, Cleared, All; or a level), kept through each redraw, with each choice's count
  var aShow = 'open', fw = document.querySelector('.cb-afw');
  // an acknowledged trip stays in the Open list and its counts while it holds (D5: one count on every surface; 02 row 15,
  // g4 F1: "Acknowledge never turns it green"); an acknowledged warning or notice moves under Acknowledged
  // Open is the board's one alarm count (ControlAlarms::counts; 02-state-model P9): every open trip, seen, pressed and waiting
  // for its run ("started") or not, and the warnings not yet seen. Notices are never in it: they're under Notices (the
  // header said 12, the chips 14 and this filter 32 for the same list, 2026-11-24)
  function hit(li, k) { var st = li.getAttribute('data-astate'), lv = li.getAttribute('data-alevel'), live = st !== 'cleared' && (lv === 'trip' || st === 'open');
    return k === 'all' || (k === 'ack' && st === 'ack') || (k === 'open' && live && lv !== 'notice') || (['trip', 'warning', 'notice'].indexOf(k) >= 0 && lv === k && live); }
  function afilter() {
    var list = box.querySelectorAll('#cb-alarms ul.cb-al:not(.cb-al-in) > li[data-astate]'), n = 0;   // a group counts once; its alarms show inside it
    list.forEach(function (li) { var h = hit(li, aShow); li.hidden = !h; if (h) n++; });
    // inside a group, its members follow the same choice (2026-11-19: an acknowledged warning still showed in an open group)
    box.querySelectorAll('#cb-alarms ul.cb-al-in > li[data-astate]').forEach(function (li) { li.hidden = aShow !== 'all' && !hit(li, aShow); });
    var none = box.querySelector('#cb-alarms .cb-anone'); if (none) none.hidden = n > 0 || !list.length;
    if (!fw) return;
    // counts are alarms, not rows: a group counts each of its alarms, as the panel and the top bar do (Jason, 2026-11-19)
    var many = function (li, k) { var m = li.querySelectorAll('ul.cb-al-in > li[data-astate]'), c = 0; if (!m.length) return hit(li, k) ? 1 : 0; m.forEach(function (x) { if (hit(x, k)) c++; }); return c; };
    n = 0; list.forEach(function (li) { n += many(li, aShow); });
    fw.querySelectorAll('[data-cb-afv]').forEach(function (b) { var k = b.getAttribute('data-cb-afv'), c = 0; list.forEach(function (li) { c += many(li, k); });
      b.querySelector('i').textContent = c; b.classList.toggle('on', k === aShow); if (k === aShow) fw.querySelector('[data-cb-afname]').textContent = b.firstChild.textContent; });
    fw.querySelector('[data-cb-afcount]').textContent = n;
  }
  // the logbook's list: a box finds a part; a system's heading stays while any of its parts match
  box.addEventListener('input', function (e) {
    var q = e.target.closest('[data-cb-logq]'); if (!q) return;
    var w = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean), fl = q.closest('.ak-fl'), any = false;
    fl.querySelectorAll('[data-cb-lgs]').forEach(function (g) { var hit = false;
      g.querySelectorAll('.cb-lgp').forEach(function (b) { var s = b.getAttribute('data-q') || '', ok = w.every(function (x) { return s.indexOf(x) >= 0; }); b.hidden = !ok; if (ok) hit = true; });
      var h = g.querySelector('button.cb-lgh'); if (h && !hit && w.length && w.every(function (x) { return (h.getAttribute('data-q') || '').indexOf(x) >= 0; })) hit = true;
      g.hidden = !hit; if (hit) any = true; });
    var all = fl.querySelector('.cb-lgh[data-cb-logv=""]'); if (all) all.hidden = w.length > 0;
    var none = fl.querySelector('.cb-lgnone'); if (none) none.hidden = any;
  });
  if (fw) fw.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb-afb]'), l = fw.querySelector('.ak-fl');
    if (b) { var open = l.hidden; l.hidden = !open; b.setAttribute('aria-expanded', open ? 'true' : 'false'); return; }
    var v = e.target.closest('[data-cb-afv]');
    if (v) { aShow = v.getAttribute('data-cb-afv'); l.hidden = true; fw.querySelector('[data-cb-afb]').setAttribute('aria-expanded', 'false'); afilter(); if (box.hasAttribute('data-tab')) toTab('observe');
      // the list it filters comes into view, so a pick is seen to do something (Jason, 2026-11-19: "the drop down doesn't do anything")
      var al = document.getElementById('cb-alarms'); if (al) { al.open = true; al.scrollIntoView({ behavior: 'smooth', block: 'start' }); al.classList.add('ak-landed'); setTimeout(function () { al.classList.remove('ak-landed'); }, 2600); } }
  });
  afilter();
  // the six stages are tabs (Jason, 2026-11-19: "When clicked that information is what is on page, everything else goes
  // away"): each shows only its part; the one the system is in opens first; a link to a part opens its tab; kept through redraws
  // the opening view (2026-11-23): Board shows "Is it delivering?" alone; Development is its own page (Jason, 2026-11-23:
  // "development is its own page, not side by side on control board"); Paused now is its own page (its
  // chip); the stage and table rows are Diagnostics' and show only there
  var DIAG = 'preflight startup observe shutdown maintenance history alarms log ledger upkeep reports scheduler incidents';
  var PARTS = [['#cb-deliver', 'deliver'], ['#cb-dev', 'development'], ['.cb-landh', 'deliver'], ['#cb-paused-page', 'paused'], ['.cb-diagnav', DIAG], ['#cb-incidents', 'incidents'], ['#cb-report', 'report'], ['#cb-rpcard', 'deliver'], ['#preflight', 'preflight'], ['#cb-pfres', 'preflight startup'], ['#cb-controls', 'startup observe shutdown maintenance'], ['#cb-alarms', 'observe'], ['#cb-times', 'observe'],
    ['#maintenance', 'maintenance'], ['#log', 'history'], ['#reports', 'history reports'],
    // the board's tables and pages as tabs (decisions/0175's note, release 2b part A): Alarms, Logbook, Ledger, Upkeep,
    // Reports, Scheduled tasks; Automation in Start-up; the system pre-flight's page in Pre-flight and Start-up
    ['#cb-tab-alarms', 'alarms'], ['#cb-tab-log', 'log'], ['#cb-tab-ledger', 'ledger'], ['#cb-tab-upkeep', 'upkeep'], ['#cb-tab-scheduler', 'scheduler'],
    ['#cb-tab-startup', 'startup'], ['#cb-tab-pfpage', 'preflight startup'], ['#cb-trends', 'history'], ['#cb-site-needs', 'preflight observe'], ['#cb-systems', 'startup observe shutdown maintenance'], ['details.cb-sys', 'startup observe shutdown maintenance']];
  var tab = box.getAttribute('data-tab') || 'deliver';   // "Is it delivering?" is the first view (03 §4, §27)
  function tabsApply() {
    if (!box.hasAttribute('data-tab')) return;   // a process's own page: everything shows
    PARTS.forEach(function (p) { box.querySelectorAll(p[0]).forEach(function (el) { el.classList.toggle('cb-offtab', (' ' + p[1] + ' ').indexOf(' ' + tab + ' ') < 0); }); });
    box.querySelectorAll('[data-cb-tab]:not([data-cb-rail]):not([data-cb-prail])').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-cb-tab') === tab ? 'true' : 'false'); });
    // the rail's current view: Development, Board, or Diagnostics for any stage or table (Paused now is none of them)
    var cur = tab === 'development' ? 'development' : tab === 'deliver' ? 'deliver' : tab === 'report' ? 'report' : (' ' + DIAG + ' ').indexOf(' ' + tab + ' ') >= 0 ? 'diagnostics' : '';
    box.querySelectorAll('[data-cb-rail], [data-cb-prail]').forEach(function (b) { if ((b.getAttribute('data-cb-rail') || b.getAttribute('data-cb-prail')) === cur) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current'); });
    // the alarm queue's filter shows with its queue (#cb-alarms, Diagnostics → Observation and reporting) only: on the other pages it was a second count with no
    // list under it (Jason, 2026-11-24: "visual chaos"); admin-kit.js moved it into the header, so it's found by its class
    var afw = document.querySelector('.cb-afw'); if (afw) afw.style.display = tab === 'observe' ? '' : 'none';
    // the phone's ☰ names the page it's on (Board, Development, Diagnostics, or Paused now)
    var pn = box.querySelector('[data-cb-pname]'); if (pn) pn.textContent = { development: 'Development', deliver: 'Board', report: 'Report', diagnostics: 'Diagnostics' }[cur] || (tab === 'paused' ? 'Paused now' : 'Board');
  }
  // "What's wrong now": one chip's list open at a time; ×, Esc, a click outside or choosing an item closes it
  function popsShut(but) { box.querySelectorAll('details.cb-pop[open]').forEach(function (d) { if (d !== but) d.open = false; }); }
  box.addEventListener('toggle', function (e) { if (e.target.matches && e.target.matches('details.cb-pop') && e.target.open) popsShut(e.target); }, true);
  box.addEventListener('click', function (e) { if (e.target.closest('.cb-px')) { e.preventDefault(); popsShut(null); return; } if (e.target.closest('.cb-popb .cb-qj, .cb-popb [data-cb-prail]')) setTimeout(function () { popsShut(null); }, 0); });
  document.addEventListener('click', function (e) { if (!e.target.closest('details.cb-pop')) popsShut(null); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box.querySelector('details.cb-pop[open]')) popsShut(null); });
  function tabOf(el) { for (var i = 0; i < PARTS.length; i++) { var c = el.closest(PARTS[i][0]); if (c) return PARTS[i][1].split(' ')[0]; } return ''; }
  function toTab(t) { if (!t) return; if (t !== tab) spClose(); tab = t; box.setAttribute('data-tab', t); tabsApply(); lazy(); rpLoad(); }
  // #2090: the Report view, drawn in place the first time it opens (from ?sreport=1, read only; no frame), then at the part asked for
  var rpGo = '';
  function rpGoNow() { var el = rpGo && document.getElementById(rpGo); if (el) { rpGo = ''; setTimeout(function () { el.scrollIntoView({ block: 'start', behavior: 'smooth' }); }, 60); } }
  function rpLoad() {
    var slot = tab === 'report' && box.querySelector('[data-cb-rp]:not([data-loaded])'); if (!slot) { rpGoNow(); return; }
    slot.setAttribute('data-loaded', '1'); slot.setAttribute('aria-busy', 'true');
    fetch(location.pathname + '?sreport=1', { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('HTTP ' + r.status)); }).then(function (html) {
      var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-rp'); slot.removeAttribute('aria-busy');
      if (!d) throw new Error('no Report in the answer');
      slot.innerHTML = d.innerHTML; if (window.TvTime) TvTime.paint(slot); rpGoNow();
    }).catch(function (err) { slot.removeAttribute('aria-busy'); slot.removeAttribute('data-loaded');
      slot.innerHTML = '<p data-tv-status="bad" data-tv-label="Couldn\'t load the Report:">' + String(err.message || err).replace(/[<&]/g, '') + ' <button type="button" class="ak-b cb-xs" data-cb-rpre>Try again</button></p>'; });
  }
  box.addEventListener('click', function (e) { var g = e.target.closest('[data-rp-go]'); if (g) rpGo = g.getAttribute('data-rp-go'); if (e.target.closest('[data-cb-rpre]')) { e.preventDefault(); rpLoad(); } }, true);
  // a tab's page with its own forms, loaded in place the first time its tab opens (Scheduled tasks, Automation, the
  // pre-flight's page): a frame the height of its page, its links opening in the board's one side panel (peek=1); a link's
  // own spot (#job-<key>, #pf-<line>) goes with it when the board doesn't have it itself
  function lazy() {
    box.querySelectorAll('[data-cb-lazy]').forEach(function (p) {
      if (p.classList.contains('cb-offtab') || p.getAttribute('data-cb-loaded')) return;
      p.setAttribute('data-cb-loaded', '1');
      var h = decodeURIComponent((location.hash || '').slice(1)), at = h && h.indexOf('=') < 0 && !document.getElementById(h) ? '#' + encodeURIComponent(h) : '';
      var f = document.createElement('iframe'); f.className = 'cb-lazyf'; f.title = p.getAttribute('data-cb-lazyt') || 'Part of the board'; f.src = p.getAttribute('data-cb-lazy') + at;
      p.innerHTML = ''; p.appendChild(f);
      var fit = function () { try { var d = f.contentDocument; if (d && d.documentElement) f.style.height = Math.max(192, d.documentElement.scrollHeight) + 'px'; } catch (e) {} };
      f.addEventListener('load', function () { fit(); try { new ResizeObserver(fit).observe(f.contentDocument.documentElement); } catch (e) { setInterval(fit, 1000); } });
    });
  }
  function fromHash() { var id = decodeURIComponent((location.hash || '').slice(1)); if (!id || id.indexOf('=') >= 0) return;
    // #2090: the Report's stage links (#wq-<stage>): the Work queue's section opened, on its view, in view
    var wm = /^wq-([a-z_]+)$/.exec(id), wd = wm && box.querySelector('details.wq-sec[data-wq-sec="' + wm[1] + '"]');
    if (wd) { toTab(tabOf(wd) || 'development'); if (!wd.open) wd.open = true; setTimeout(function () { wd.scrollIntoView({ block: 'start', behavior: 'smooth' }); }, 60); return; }
    var el = document.getElementById(id); if (!el || !box.contains(el)) return; toTab(tabOf(el));
    // an alarm the filter hides (acknowledged): the filter shows its kind, so a link to it never lands on nothing (Jason, 2026-11-19: "alarm list link sends me to dead end")
    var li = el.closest('li[data-astate]'), st = li && li.getAttribute('data-astate');
    if (li && li.hidden && st) { aShow = st === 'open' ? 'open' : st; afilter(); var al = document.getElementById('cb-alarms'); if (al) al.open = true; var g = li.closest('details'); if (g) g.open = true;
      setTimeout(function () { li.scrollIntoView({ block: 'center', behavior: 'smooth' }); li.classList.add('ak-landed'); setTimeout(function () { li.classList.remove('ak-landed'); }, 2600); }, 80); } }
  var MAIN = { preflight: '#preflight', observe: '#cb-alarms', maintenance: '#maintenance', history: '#log' };   // a tab's own panel opens with it
  box.addEventListener('click', function (e) { var b = e.target.closest('[data-cb-tab]'); if (!b) return; toTab(b.getAttribute('data-cb-tab'));
    var m = MAIN[tab] && box.querySelector(MAIN[tab]); if (m && m.tagName === 'DETAILS') m.open = true; window.scrollTo({ top: Math.max(0, box.getBoundingClientRect().top + window.scrollY - 8), behavior: 'smooth' }); });
  window.addEventListener('hashchange', fromHash);
  // an old address (Scheduled tasks, Automation, Pre-flight, the board's tables) lands here with ?tab=<its tab>
  // any tab the board draws a part for, or has a button for anywhere on the page (the side menu holds Development's since
  // config-rail, #291: ?tab=development opened the Board; Jason, 2026-11-26)
  (function () { var m = /[?&]tab=([a-z]+)/.exec(location.search); if (!m) return; var t = m[1];
    var known = t === 'development' || t === 'deliver' || t === 'paused' || PARTS.some(function (p) { return (' ' + p[1] + ' ').indexOf(' ' + t + ' ') >= 0; }) || !!document.querySelector('[data-cb-tab="' + t + '"]');
    if (known) tab = t, box.setAttribute('data-tab', tab); })();
  fromHash(); tabsApply(); lazy(); rpLoad();
  box.addEventListener('click', function (e) {
    // More / Less: the same line opens in place, nothing repeated
    var mb = e.target.closest('[data-cb-more]');
    if (mb) { var c = mb.closest('[data-cb-clamp]'); if (c) { if (e.target.closest('a')) return; e.preventDefault(); var on = !c.classList.contains('open'), t = c.querySelector('button[data-cb-more]'); c.classList.toggle('open', on);
      if (t) { t.setAttribute('aria-expanded', on ? 'true' : 'false'); t.setAttribute('aria-label', on ? 'Fold it to one line' : 'Show all of it'); t.title = t.getAttribute('aria-label'); } } return; }
    var all = e.target.closest('[data-cb-all]');
    if (all) { var on = all.getAttribute('data-cb-all') === '1'; box.querySelectorAll('details.cb-sys, details.cb-p').forEach(function (d) { if (!d.hidden) d.open = on; });
      box.querySelectorAll('#cb-systems tr.akt-grp').forEach(function (g) { if ((g.getAttribute('aria-expanded') === 'true') !== on) { var gb = g.querySelector('[data-ak-grp]'); if (gb) gb.click(); } }); return; }
    var go = e.target.closest('[data-cb-go]');
    if (go && !document.getElementById(go.getAttribute('data-cb-go')) && /^cb-p-/.test(go.getAttribute('data-cb-go'))) {   // a part's row lives on its own page now (#192): open it there, never a dead link
      e.preventDefault(); var ref = go.getAttribute('data-cb-go').slice(5); if (window.TvAsk && TvAsk.peek) TvAsk.peek('/admin/config/control?proc=' + encodeURIComponent(ref), go.textContent || 'Its own page'); else location.href = '/admin/config/control?proc=' + encodeURIComponent(ref); return; }
    if (go) { var t = document.getElementById(go.getAttribute('data-cb-go')); if (t) { e.preventDefault(); var s = t.closest('details.cb-sys'); if (s) s.open = true; t.open = true; t.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
  });
  // opened from a link to a part of the board (the top bar's light: #cb-alarms): that part opens, everything else stays closed
  function openHash() { var t = location.hash && document.getElementById(location.hash.slice(1)); if (!t || !box.contains(t)) return;
    for (var d = t; d && d !== box; d = d.parentElement) if (d.tagName === 'DETAILS') d.open = true;
    setTimeout(function () { t.scrollIntoView({ block: 'start' }); }, 50); }
  openHash(); window.addEventListener('hashchange', openHash);
  setInterval(function () { if (!document.hidden) redraw(); }, 30000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) redraw(); });

  // the parts' table (the admin's one table, T1): its rows reload with the board, and its buttons act as the board's own
  function tableReload() { var t = box.querySelector('#cb-systems [data-ak-table]'); if (t && t.__list && !t.querySelector('.akt-rml:not([hidden])')) t.__list.load(); }
  // a system's counts filter its parts (Jason, 2026-11-19, again after the table: "thought I could click listed items on the
  // right to filter the rows?"): each count on a group row ("2 tripped · 2 held") is a link that picks that light in the
  // table's own Show menu and opens the system; pressed again, every part shows. Built here, beside the table component.
  var gOpen = {};   // the systems opened by hand, kept through every reload of the table (the old board kept what was open)
  box.addEventListener('click', function (e) { var gb = e.target.closest('#cb-systems [data-ak-grp]'); if (!gb || e.target.closest('[data-cb-gf]')) return;
    setTimeout(function () { var g = gb.closest('tr.akt-grp'); if (g) { if (g.getAttribute('aria-expanded') === 'true') gOpen[g.getAttribute('data-grp')] = 1; else delete gOpen[g.getAttribute('data-grp')]; } }, 0); });
  var gfWant = null;   // { grp, v, old }: the system to open once the table has drawn the new rows
  function gfShow() {   // the Show menu's choices: { "tripped": "bad", "held": "hold", … } and the one chosen now
    var t = box.querySelector('#cb-systems [data-ak-table]'), m = {}, on = '';
    if (t) t.querySelectorAll('.ak-fb[data-fk="show"] + .ak-fl [data-fv]').forEach(function (b) {
      var w = (b.firstChild && b.firstChild.nodeType === 3 ? b.firstChild.nodeValue : b.textContent).trim().toLowerCase(), v = b.getAttribute('data-fv');
      if (v) m[w] = v; if (b.classList.contains('on')) on = v; });
    return { map: m, on: on, t: t };
  }
  function gfPaint() {
    var f = gfShow(); if (!f.t) return;
    f.t.querySelectorAll('tr.akt-grp .akt-gt > small').forEach(function (sm) {
      if (sm.getAttribute('data-cb-gf-done') === f.on) return;
      var txt = sm.getAttribute('data-cb-gf-text') || sm.textContent; sm.setAttribute('data-cb-gf-text', txt);
      sm.innerHTML = txt.split(' · ').map(function (part) {
        var mm = /^(\d+)\s+(.+)$/.exec(part.trim()), k = mm && f.map[mm[2].toLowerCase()];
        if (!k) return part.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
        return '<span role="button" tabindex="0" class="cb-lf' + (f.on === k ? ' on' : '') + '" data-cb-gf="' + k + '" title="' + (f.on === k ? 'Show every part' : 'Show only the ' + mm[2] + ' parts') + '">' + part + '</span>';
      }).join(' · ');
      sm.setAttribute('data-cb-gf-done', f.on);
    });
    f.t.querySelectorAll('tr.akt-grp').forEach(function (g) { if (g._cbk) return; g._cbk = 1;   // a row drawn anew: open again if it was open
      if (gOpen[g.getAttribute('data-grp')] && g.getAttribute('aria-expanded') !== 'true') { var gb = g.querySelector('[data-ak-grp]'); if (gb) gb.click(); } });
    if (gfWant && f.on === gfWant.v) { var g = f.t.querySelector('tr.akt-grp[data-grp="' + gfWant.grp + '"]');
      if (g && g !== gfWant.old) { gfWant = null; if (g.getAttribute('aria-expanded') !== 'true') { var gb = g.querySelector('[data-ak-grp]'); if (gb) gb.click(); } } }
  }
  function gfPick(el, e) {
    e.preventDefault(); e.stopPropagation();   // the count, not the group's own open and close
    var f = gfShow(), k = el.getAttribute('data-cb-gf'), v = f.on === k ? '' : k, tr = el.closest('tr.akt-grp');
    gfWant = v && tr ? { grp: tr.getAttribute('data-grp'), v: v, old: tr } : null;
    var opt = f.t && f.t.querySelector('.ak-fb[data-fk="show"] + .ak-fl [data-fv="' + v + '"]'); if (opt) opt.click();
  }
  box.addEventListener('click', function (e) { var el = e.target.closest('[data-cb-gf]'); if (el && box.contains(el)) gfPick(el, e); }, true);
  box.addEventListener('keydown', function (e) { var el = e.target.closest && e.target.closest('[data-cb-gf]'); if (el && (e.key === 'Enter' || e.key === ' ')) gfPick(el, e); }, true);
  (function () { var t = box.querySelector('#cb-systems'); if (t && window.MutationObserver) new MutationObserver(function () { gfPaint(); }).observe(t, { childList: true, subtree: true }); gfPaint(); })();

  box.addEventListener('tv-table:act', function (e) {
    var d = e.detail || {}, r = d.row || {}, k = d.key, btn = d.button, list = d.list;
    if (!d.list || !d.list.el || !d.list.el.closest('#cb-systems')) return;
    e.preventDefault();
    if (k === 'page') { if (window.TvAsk && TvAsk.peek) TvAsk.peek('/admin/config/control?proc=' + encodeURIComponent(r.ref || ''), r.name || 'Its own page'); return; }
    var map = { check: ['check', r.id], resolve: ['resolve', String(r.trip_id || '')], start: ['start1', r.id], stop: ['stop', r.id], maintout: ['maintout', r.id], maintback: ['maintback', String(r.maint_id || '')] }, m = map[k];
    if (!m) return;
    var go = function (extra) { if (window.TvAsk) TvAsk.busy(btn, true);
      return post('/admin/api/config/control', Object.assign({ action: m[0], id: m[1] }, extra || {})).then(function (j) { if (window.TvAsk) TvAsk.busy(btn, false); say(j.message || 'Done.', btn, !!j.bad); setTimeout(function () { if (list) list.load(); }, 900); },
        function (err) { if (window.TvAsk) TvAsk.busy(btn, false); say(err.message, btn, true); }); };
    if (k === 'maintout') { TvAsk.ask('Why is it going out?', '', { yes: 'Take it out' }).then(function (v) { if (v) go({ value: v }); }); return; }
    var svc = /^svc:/.test(r.id || '');   // an outside service: Pause, not Shut down (decisions/0173 §2)
    var ask = { stop: svc ? ['Pause ' + (r.name || 'it') + '? Nothing of ours calls it until it\'s activated again; its key stays.', 'Pause it', true] : ['Shut ' + (r.name || 'it') + ' down? Its tasks first, then the workflow. What\'s running finishes.', 'Shut it down', true], maintback: ['Put ' + (r.name || 'it') + ' back? Its check runs first; it starts again only if the check isn\'t red.', 'Put it back'] }[k];
    if (ask && !TvAsk.gate(btn, ask[0], { yes: ask[1], danger: !!ask[2] })) return;
    go();
  });

  // the views' side panels (03 §27: "each a side panel with Back, closing by ×, Esc and a click outside"; CLAUDE.md
  // "Everything that pops open closes"): one at a time; a card or a drill button opens one, Back opens its snapshot again
  var spBg = null, spFrom = null;
  function spClose() { var o = box.querySelector('.cb-sp:not([hidden])'); if (!o) return; o.hidden = true; if (spBg) spBg.hidden = true; document.documentElement.style.overflow = ''; if (spFrom && document.body.contains(spFrom)) { try { spFrom.focus(); } catch (x) {} } spFrom = null; }
  function spOpen(id, from, at) {
    var p = document.getElementById(id); if (!p || !box.contains(p)) return;
    box.querySelectorAll('.cb-sp:not([hidden])').forEach(function (x) { x.hidden = true; });
    if (!spBg) { spBg = document.createElement('div'); spBg.className = 'cb-spbg'; spBg.addEventListener('click', spClose); box.appendChild(spBg); }
    spBg.hidden = false; p.hidden = false; document.documentElement.style.overflow = 'hidden';   // one scrollbar: the panel's (03 §28.5)
    if (from && !from.closest('.cb-sp')) spFrom = from;
    var x = p.querySelector('[data-cb-spx]'); if (x) x.focus();
    var t = at && document.getElementById(at); if (t) setTimeout(function () { t.scrollIntoView({ block: 'start' }); }, 30); else p.scrollTop = 0;
    if (window.TvTime) TvTime.paint(p); if (window.TvCopy) TvCopy.scan(p);
    gdLoad(p);
  }
  // a gauge's detail (its items, criteria and setup words: ControlGauges::detail) loads when its panel first opens, so the
  // board's first draw never fetches it (the session, 2026-11-22); a failure says so with Try again
  function gdLoad(p) {
    p.querySelectorAll('[data-cb-gd]:not([data-loaded])').forEach(function (slot) {
      slot.setAttribute('data-loaded', '1'); slot.setAttribute('aria-busy', 'true');
      fetch(location.pathname + '?gauge=' + encodeURIComponent(slot.getAttribute('data-cb-gd')), { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('HTTP ' + r.status)); }).then(function (html) {
        var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-gd'); slot.removeAttribute('aria-busy');
        if (!d) throw new Error('no detail in the answer');
        slot.innerHTML = d.innerHTML; if (window.TvTime) TvTime.paint(slot);
      }).catch(function (err) { slot.removeAttribute('aria-busy'); slot.removeAttribute('data-loaded');
        slot.innerHTML = '<p data-tv-status="bad" data-tv-label="Couldn\'t load its detail:">' + String(err.message || err).replace(/[<&]/g, '') + ' <button type="button" class="ak-b cb-xs" data-cb-gdre>Try again</button></p>'; });
    });
  }
  box.addEventListener('click', function (e) { var b = e.target.closest('[data-cb-gdre]'); if (b) { e.preventDefault(); gdLoad(b.closest('.cb-sp')); } });
  box.addEventListener('click', function (e) {
    var x = e.target.closest('[data-cb-spx]'); if (x && box.contains(x)) { e.preventDefault(); spClose(); return; }
    var o = e.target.closest('[data-cb-sp]'); if (o && box.contains(o)) { e.preventDefault(); spOpen(o.getAttribute('data-cb-sp'), o, o.getAttribute('data-cb-spat')); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box.querySelector('.cb-sp:not([hidden])')) { e.stopPropagation(); spClose(); } }, true);

  // Site health on the board (check-register.md, "Site health: one notification path", Jason 2026-11-22): its old Pulse
  // case's actions kept, through Pulse's own manage actions for sitehealth:open (Mark fixed, Set aside with why, Check
  // again, Run the checks now); the list is drawn again from the board after each
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb-sh]'); if (!b || b.disabled || !box.contains(b)) return;
    e.preventDefault();
    var what = b.getAttribute('data-cb-sh'), args = b.hasAttribute('data-state') ? { state: b.getAttribute('data-state') } : {};
    var send = function () { TvAsk.busy(b, true);
      post('/admin/api/pulse', { do: 'manage', key: 'sitehealth:open', what: what, args: args }).then(function (j) { TvAsk.busy(b, false); say(j.message || 'Done.', b);
        setTimeout(function () { fetch(location.pathname + location.search, { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (html) {
          var nu = html && new DOMParser().parseFromString(html, 'text/html').getElementById('site-health'), cur = document.getElementById('site-health');
          if (nu && cur) { cur.parentNode.replaceChild(document.importNode(nu, true), cur); if (window.TvTime) TvTime.paint(box); if (window.TvCopy) TvCopy.scan(box); } }).catch(function () {}); }, 900); },
        function (err) { TvAsk.busy(b, false); say(err.message, b, true); }); };
    if (b.hasAttribute('data-ask')) { TvAsk.ask(b.getAttribute('data-ask'), '', { yes: 'Set it aside' }).then(function (v) { if (v === null || v === undefined || v === false || !String(v).trim()) return; args.note = String(v); send(); }); return; }
    if (b.hasAttribute('data-confirm') && !TvAsk.gate(b, b.getAttribute('data-confirm'), { yes: b.getAttribute('data-yes') || 'Yes' })) return;
    send();
  });

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cb]');
    if (!b || b.disabled || !box.contains(b)) return;
    if (b.closest('summary')) e.preventDefault();   // a button on a row's line works without opening or closing it
    // a button on a row's line answers under the whole row, full width: beside it, its narrow cell squeezed the words into a
    // column a letter wide (Jason, 2026-11-18, the Workers' Check)
    var at = b.closest('summary') ? b.closest('details') : b;
    if (b.hasAttribute('data-confirm') && !TvAsk.gate(b, b.getAttribute('data-confirm'), { yes: b.getAttribute('data-yes') || 'Yes', danger: b.hasAttribute('data-danger'), anchor: at })) return;
    var act = b.getAttribute('data-cb'), id = b.getAttribute('data-cb-id') || '';
    TvAsk.busy(b, true);
    var req = act === 'timings'
      ? ['ms:radius', 'ms:rollup', 'ms:graph', 'ms:index'].reduce(function (p, k) { return p.then(function (bad) { return post('/admin/api/config/control', { action: 'check', id: k }).then(function (j) { return bad || !!j.bad; }); }); }, Promise.resolve(false))
          .then(function (bad) { return { message: bad ? 'Re-tested: one or more is over its limit (noted; it holds nothing).' : 'Re-tested: all four are within their limits.', bad: bad }; })
      : act === 'preflight'
      ? post('/admin/api/config/preflight', { action: 'start', mode: 'new' }).then(function () { return { message: 'The pre-flight is running on the server; the board shows it as it goes.' }; })
      : b.hasAttribute('data-cb-form')   // a form's fields (a maintenance window: its times sent as moments, from this device's zone)
      ? (function () { var f = document.getElementById(b.getAttribute('data-cb-form')), body = { action: act, id: id };
          if (!f) return Promise.reject(new Error('The form isn\'t on the page; reload it.'));
          if (!f.reportValidity()) return Promise.resolve({ message: '', skip: true });
          Array.prototype.forEach.call(f.elements, function (el) { if (!el.name) return; body[el.name] = el.type === 'datetime-local' ? (el.value ? String(Math.floor(new Date(el.value).getTime() / 1000)) : '') : el.value; });
          return post('/admin/api/config/control', body).then(function (j) { f.reset(); return j; }); })()
      : b.hasAttribute('data-cb-ask')   // a step that needs one value first (Raise the cap): asked in the site's own box
      ? TvAsk.ask(b.getAttribute('data-cb-ask'), b.getAttribute('data-cb-val') || '', { yes: b.getAttribute('data-cb-yes') || 'Set it' }).then(function (v) { if (v === null || v === undefined || v === false) return { message: '', skip: true }; return post('/admin/api/config/control', { action: act, id: id, value: String(v) }); })
      : post('/admin/api/config/control', { action: act, id: id });
    req.then(function (j) { TvAsk.busy(b, false); if (j.skip) return;
      // a trip resolved leaves the queue at once, for the logbook (Jason, 2026-11-19: the red row stayed after "Resolved")
      var li = (act === 'resolve' || (act === 'svccheck' && /^(Closed|It answered)/.test(j.message || ''))) && !j.bad ? b.closest('li[id^="cb-alarm-"]') : null;   // and an issue its check closed
      if (li) { var host = li.parentNode && li.parentNode.closest ? (li.parentNode.closest('li[id^="cb-alarm-"]') || li.parentNode.closest('details') || li.parentNode) : null;
        li.remove(); say((j.message || 'Resolved.') + ' It\'s in the logbook.', host || box, false); redraw(); return; }
      // acknowledged: out of the open list at once, and where it went (Jason, 2026-11-19: "I acknowledged this but it is still listed")
      var ak = act === 'ack' && !j.bad && aShow === 'open' ? b.closest('li[id^="cb-alarm-"]') : null;
      // a trip acknowledged stays where it is, seen (D5; 02 row 96: "the light stays red"), and the board says so
      if (ak && ak.getAttribute('data-alevel') === 'trip') { ak.setAttribute('data-astate', 'ack'); say('Acknowledged: marked seen. It stays in the Open list while it holds; Check and start again is still on it.', ak, false); afilter(); setTimeout(redraw, 1200); return; }
      if (ak) { ak.setAttribute('data-astate', 'ack'); ak.hidden = true; say('Acknowledged: it\'s under Acknowledged (the filter), and comes back if it gets worse.', ak.parentNode.closest('details') || box, false); afilter(); setTimeout(redraw, 1200); return; }
      say(j.message || 'Done.', at, !!j.bad); setTimeout(redraw, 1200); },
      function (err) { TvAsk.busy(b, false); say(err.message, at, true); });
  });
  // ---- the gauge panel as a drill-down (approved by Jason, 2026-11-23; handoffs/gauge-panel.md; CLAUDE.md "Every action is a
  // task"): the bar and its legend filter the list; a row opens in place; a finding or a check opens over the panel with Back;
  // Request a fix, Approve the scope and Approve the target are one cycle each: the press, then its line in place with Undo
  function cbgRoot(el) { return el && el.closest ? el.closest('.cbg') || (el.closest('.cb-sp') ? el.closest('.cb-sp') : null) : null; }
  function cbgFilter(g, f) {
    var on = f && f !== 'all' && g._f !== f ? f : null; g._f = on;
    var ul = g.querySelector('.cbg-items'); if (!ul) return;
    g.querySelectorAll('.cbg-it[data-cbg-b]').forEach(function (li) { li.hidden = !!(on && li.getAttribute('data-cbg-b') !== on); });
    ul.classList.toggle('cbg-all', !!on);
    g.querySelectorAll('.cbg-seg,.cbg-lg').forEach(function (x) { x.setAttribute('aria-pressed', String(x.getAttribute('data-cbg-f') === on)); });
    var h = g.querySelector('[data-cbg-h]'), all = g.querySelector('.cbg-lh [data-cbg-f=all]'), more = g.querySelector('[data-cbg-more]');
    var n = g.querySelectorAll('.cbg-it[data-cbg-b]:not([hidden])').length, lg = on && g.querySelector('.cbg-lg[data-cbg-f="' + on + '"]');
    if (h) h.textContent = on ? n + ' · ' + lg.textContent.replace(/\s*\d+\s*$/, '').trim() : 'What needs you first';
    if (all) all.hidden = !on; if (more) more.hidden = !!on;
    if (on) ul.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
  function cbgLine(btn, html, id) {   // a finished step replaces its form (Jason, 2026-11-23): the line, Undo beside it
    var d = document.createElement('div'); d.className = 'cbg-done';
    d.innerHTML = '<span>' + html + '</span>' + (id ? '<button type="button" class="cbg-sl" data-cbg="undo" data-id="' + id + '">Undo</button>' : '');
    btn.hidden = true; d._btn = btn; (btn.closest('.cbg-acts') || btn).insertAdjacentElement('afterend', d); return d;
  }
  function closeMore() { box.querySelectorAll('.cbg-rm [role=menu]').forEach(function (x) { if (!x.hidden) { x.hidden = true; x.classList.remove('up', 'lft'); x.previousElementSibling.setAttribute('aria-expanded', 'false'); } }); }
  document.addEventListener('click', function (e) { if (!e.target.closest('.cbg-rm')) closeMore(); });   // a click outside closes a row's ⋯
  function cbgEsc(t) { return String(t || '').replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  box.addEventListener('click', function (e) {
    var t = e.target.closest('button,a'); var leg = box.querySelector('.cbg-dleg:not([hidden])');
    if (leg && !e.target.closest('.cbg-dleg,.cbg-info')) { leg.hidden = true; var i0 = leg.parentNode.querySelector('.cbg-info'); if (i0) i0.setAttribute('aria-expanded', 'false'); }
    if (!t || !box.contains(t)) return;
    var g = cbgRoot(t);
    if (t.classList.contains('cbg-info')) { var l = t.parentNode.querySelector('.cbg-dleg'); l.hidden = !l.hidden; t.setAttribute('aria-expanded', String(!l.hidden)); return; }
    if (t.classList.contains('cbg-dlx')) { t.closest('.cbg-dleg').hidden = true; var i1 = t.closest('.cbg-key').querySelector('.cbg-info'); if (i1) i1.setAttribute('aria-expanded', 'false'); return; }
    if (t.hasAttribute('data-cbg-f') && g) { e.preventDefault(); cbgFilter(g, t.getAttribute('data-cbg-f')); return; }
    if (t.hasAttribute('data-cbg-more') && g) { g.querySelector('.cbg-items').classList.add('cbg-all'); t.hidden = true; return; }
    if (t.classList.contains('cbg-ex')) { var ib = t.closest('.cbg-it').querySelector('.cbg-ib'); ib.hidden = !ib.hidden; t.setAttribute('aria-expanded', String(!ib.hidden)); return; }
    if (t.hasAttribute('data-cbg-to')) { e.preventDefault(); var c = document.getElementById((t.getAttribute('href') || '').slice(1)); if (c) { c.scrollIntoView({ block: 'center', behavior: 'smooth' }); c.classList.add('cbg-flash'); setTimeout(function () { c.classList.remove('cbg-flash'); }, 1400); var cb = c.querySelector('.cbg-b'); if (cb) cb.focus({ preventScroll: true }); } return; }
    if (t.hasAttribute('data-cbg-rm')) {   // a row's ⋯: its other moves (one open at a time; ×-less, so Esc and a click outside close it)
      var l = t.nextElementSibling, on = l.hidden; closeMore(); l.hidden = !on; t.setAttribute('aria-expanded', String(on));
      if (on && l.getBoundingClientRect().left < 0) l.classList.add('lft');   // no room to its left (a phone): it opens to the right
      if (on && l.getBoundingClientRect().bottom > window.innerHeight) l.classList.add('up');
      return;
    }
    if (t.closest('.cbg-rm [role=menu]')) closeMore();
    if (t.hasAttribute('data-cbg-src')) { var d = t.closest('.cbg-ib').querySelector('.cbg-src'); if (d) { d.open = true; d.scrollIntoView({ block: 'nearest' }); } return; }
    if (t.hasAttribute('data-cbg-open') && g) {   // a finding or a check over the panel, with Back; its Request a fix presses the row's
      e.preventDefault(); var sub = g.querySelector('[data-cbg-sub="' + t.getAttribute('data-cbg-open') + '"]'); if (!sub) return;
      sub._from = t.closest('.cbg-it'); var px = sub.querySelector('[data-cbg-proxy]'); if (px) px.hidden = !(sub._from && sub._from.querySelector('[data-cbg=fix]:not([hidden])'));
      sub.hidden = false; var sp = sub.closest('.cb-sp'); if (sp) sp.scrollTop = 0; sub.querySelector('[data-cbg-back]').focus(); return; }
    if (t.hasAttribute('data-cbg-back')) { var s0 = t.closest('.cbg-sub'); s0.hidden = true; if (s0._from) { var x0 = s0._from.querySelector('.cbg-ex'); if (x0) x0.focus(); } return; }
    if (t.hasAttribute('data-cbg-proxy')) { var s1 = t.closest('.cbg-sub'), fb = s1._from && s1._from.querySelector('[data-cbg=fix]'); s1.hidden = true; if (fb) fb.click(); return; }
    var act = t.getAttribute('data-cbg'); if (!act || t.disabled) return;
    e.preventDefault();
    var body = act === 'undo' ? { action: 'gaugeundo', id: t.getAttribute('data-id') }
      : { action: act === 'fix' ? 'gaugefix' : 'gaugeapprove', kind: act, id: t.getAttribute('data-g'), item: t.getAttribute('data-item') || '', b: t.getAttribute('data-b') || '',
          what: t.getAttribute('data-what') || '', build: t.getAttribute('data-build') || '', value: t.getAttribute('data-value') || '', title: t.getAttribute('data-title') || '' };
    try { body.tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) {}
    TvAsk.busy(t, true);
    post('/admin/api/config/control', body).then(function (j) {
      TvAsk.busy(t, false);
      if (act === 'undo') { var d = t.closest('.cbg-done'); var b0 = d && (d._btn || (d.parentNode && d.parentNode.querySelector('[data-cbg][hidden]'))); if (b0) b0.hidden = false; if (d) d.remove(); say(j.message || 'Undone.', b0 || g || box); return; }
      cbgLine(t, j.line ? j.line : cbgEsc(j.message || 'Done.'), j.id || '');
      if (window.TvTime) TvTime.paint(t.parentNode);
    }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); });
  });
  window.addEventListener('keydown', function (e) {   // Esc closes the dots' legend, then a sub view, before the panel (window's capture runs first)
    if (e.key !== 'Escape') return;
    var m = box.querySelector('.cbg-rm [role=menu]:not([hidden])'); if (m) { e.stopImmediatePropagation(); e.stopPropagation(); closeMore(); m.previousElementSibling.focus(); return; }
    var l = box.querySelector('.cbg-dleg:not([hidden])'); if (l) { e.stopImmediatePropagation(); e.stopPropagation(); l.hidden = true; return; }
    var s2 = box.querySelector('.cbg-sub:not([hidden])'); if (s2) { e.stopImmediatePropagation(); e.stopPropagation(); s2.hidden = true; }
  }, true);
  // ---- the Work queue on Development (Jason, 2026-11-24): Add a task, and each task's cycle in place: Take it, Name its
  // release, ✎ Edit (History kept), History, ⋯ Move to a session / Withdraw with a reason. After each press the section is
  // read again from the server, so its gauge, counts and rows say the state now (CLAUDE.md "words follow the state").
  function wqTz() { try { return Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) { return ''; } }
  function wqFilter(sec, f) {
    sec._f = f || 'all'; var n = 0, ul = sec.querySelector('.wq-main'), all = sec.querySelector('.wq-all');
    if (ul && (sec._f !== 'all' || sec._all)) ul.classList.add('wq-showall'); else if (ul) ul.classList.remove('wq-showall');
    if (all) all.hidden = !!(ul && ul.classList.contains('wq-showall'));
    sec.querySelectorAll('.wq-main .wq-it').forEach(function (li) { var on = sec._f === 'all' || li.getAttribute('data-wq-st') === sec._f || 'tk:' + li.getAttribute('data-wq-tk') === sec._f || 'stage:' + li.getAttribute('data-wq-stage') === sec._f || (sec._f.indexOf('agent:') === 0 && (' ' + (li.getAttribute('data-wq-agent') || '') + ' ').indexOf(' ' + sec._f.slice(6) + ' ') >= 0) || 'lane:' + li.getAttribute('data-wq-lane') === sec._f; li.hidden = !on; if (on) n++; });   // by state, type or stage (Piece 2)
    sec.querySelectorAll('.wq-main .wq-grp').forEach(function (g) {   // a group row shows while one of its rows does; a filter on Taken opens them
      var any = g.querySelector('.wq-it:not([hidden])'); g.hidden = !any; if (sec._f === 'taken') g.querySelector('details').open = true; });
    sec.querySelectorAll('[data-wq-f]').forEach(function (b) { b.setAttribute('aria-checked', String(b.getAttribute('data-wq-f') === sec._f)); });
    var lb = sec.querySelector('[data-wq-f="' + sec._f + '"]'), fl = sec.querySelector('[data-wq-fl]'), fn = sec.querySelector('[data-wq-fn]'), none = sec.querySelector('.wq-none');
    if (fl && lb) fl.textContent = lb.firstChild.textContent.trim(); if (fn) fn.textContent = String(n);
    if (none) none.hidden = n > 0 || !sec.querySelector('.wq-list');
  }
  function wqMenu(sec, open) {
    var m = sec.querySelector('.wq-fm [role=menu]'), b = sec.querySelector('[data-wq-fb]'); if (!m) return;
    m.hidden = !open; b.setAttribute('aria-expanded', String(open));
    // wholly inside the window (decisions/0058 §11, table-standard §12; the Design reviewer on R2): shifted back in from either edge
    m.style.transform = ''; if (open) { var r = m.getBoundingClientRect(), W = document.documentElement.clientWidth, dx = 0;
      if (r.right > W - 3) dx = W - 3 - r.right; if (r.left + dx < 3) dx = 3 - r.left; if (dx) m.style.transform = 'translateX(' + Math.round(dx) + 'px)'; }
  }
  function wqReload(sec, focusId) {
    var f = sec._f || 'all', sa = sec._all;
    return fetch(location.href, { credentials: 'include' }).then(function (r) { return r.text(); }).then(function (html) {
      var d = new DOMParser().parseFromString(html, 'text/html'), n = d.getElementById('cb-wq'); if (!n) { location.reload(); return; }
      sec.replaceWith(n); n.querySelectorAll('[data-tv-status]').length && window.TvAsk && TvAsk.statuses && TvAsk.statuses();
      if (window.TvTime) TvTime.paint(n); n._all = sa; wqFilter(n, f);
      wqtInit(n, sec._wqt);   // the table (#186) reads its rows again, its search and filters kept
      var row = focusId && n.querySelector('#wq-' + focusId); if (row) { row.scrollIntoView({ block: 'nearest' }); row.classList.add('cbg-flash'); setTimeout(function () { row.classList.remove('cbg-flash'); }, 1400); }
      return n;
    });
  }
  function wqFirst(sec, id) {   // a task just added: first in the list, marked, the list's paging kept
    var li = id && sec.querySelector('.wq-main > #wq-' + id), ul = sec.querySelector('.wq-main'); if (!li || !ul) return;
    li.removeAttribute('data-wq-more'); ul.insertBefore(li, ul.firstChild); li.classList.add('wq-new');
    var more = ul.children[10]; if (more && !sec._all) more.setAttribute('data-wq-more', '');
  }
  function wqSend(sec, btn, body, id) {
    body.tz = wqTz(); TvAsk.busy(btn, true);
    return post('/admin/api/config/control', body).then(function (j) {
      TvAsk.busy(btn, false);
      return wqReload(sec, j.id || id).then(function (n) { if (n && body.action === 'qadd') wqFirst(n, j.id); var at = n && ((j.id || id) && n.querySelector('#wq-' + (j.id || id) + ' .wq-st')) || n; say(j.message || 'Done.', at); });
    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
  }
  // the filter menu closes on any click outside it, anywhere on the page (CLAUDE.md "Everything that pops open closes")
  document.addEventListener('click', function (e) { if (e.target.closest('.wq-fm')) return; document.querySelectorAll('#cb-wq').forEach(function (s2) { wqMenu(s2, false); }); });
  box.addEventListener('click', function (e) {
    var sec = e.target.closest('#cb-wq'); if (!sec) return;
    if (!e.target.closest('.wq-fm')) wqMenu(sec, false);
    var t = e.target.closest('button'); if (!t || t.disabled) return;
    if (t.hasAttribute('data-wq-fb')) { wqMenu(sec, t.getAttribute('aria-expanded') !== 'true'); return; }
    if (t.hasAttribute('data-wq-f')) { wqFilter(sec, t.getAttribute('data-wq-f')); wqMenu(sec, false); sec.querySelector('[data-wq-fb]').focus(); return; }
    var act = t.getAttribute('data-wq'); if (!act) return;
    var form = sec.querySelector('[data-wq-form]'), li = t.closest('.wq-it'), id = li ? li.getAttribute('data-wq-id') : '';
    if (act === 'all') { sec._all = true; wqFilter(sec, sec._f); return; }
    if (act === 'add') { form.hidden = false; t.hidden = true; form.querySelector('select').focus(); return; }
    if (act === 'cancel') { var ef = t.closest('.wq-edit'); if (ef) { ef.remove(); return; } form.hidden = true; form.reset(); form.querySelector('.wq-newarea').hidden = true; var ab = sec.querySelector('[data-wq=add]'); ab.hidden = false; ab.focus(); return; }
    if (act === 'relback') { if (!TvAsk.gate(t, 'Roll this release back? Its files go back to what was live before it.', { yes: 'Roll back', danger: true })) return; TvAsk.busy(t, true);   // rule 2's Undo (P3-3): the Releases page's own Roll back
      post('/admin/api/config/releases', { action: 'back', id: +t.getAttribute('data-id') }).then(function (j) { TvAsk.busy(t, false); wqReload(sec, 0).then(function () { say(j.message || 'Rolled back.', sec.querySelector('.wq-batch') || sec); }); }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); }); return; }
    if (act === 'batchok') { wqSend(sec, t, { action: 'qbatch', date: t.getAttribute('data-date'), value: t.getAttribute('data-value') }, ''); return; }   // Approve the batch (P2-5)
    if (act === 'team') { wqSend(sec, t, { action: 'qassign', id: id, owner: t.getAttribute('data-owner') }, id); return; }   // Give it to the Team (P2-3)
    if (act === 'take') { wqSend(sec, t, { action: 'qassign', id: id }, id); return; }
    if (act === 'handoff') {   // decisions/0180 R2: one lane at a time, with a note the next lane reads
      var here = li.getAttribute('data-wq-lane'), lanes = [];
      sec.querySelectorAll('[data-wq-f^="lane:"]').forEach(function (b) { var k = b.getAttribute('data-wq-f').slice(5); if (k !== here) lanes.push([k, b.firstChild.textContent.replace(/^Lane: /, '').trim(), '']); });
      TvAsk.choose('Hand task #' + id + ' to which lane?', lanes, '', { yes: 'Next', note: 'One lane at a time (decisions/0180 §7): the lane it goes to takes it up with your note.' }).then(function (to) {
        if (!to) return; var nm = (lanes.filter(function (x) { return x[0] === to; })[0] || [to, to])[1];
        TvAsk.ask('Your note for ' + nm + ' (what it needs to know; it goes with the ticket)', '', { multiline: true, yes: 'Hand it off', required: 'Add a note for ' + nm + ': what it needs to know.' }).then(function (n) { if (n && n.trim()) wqSend(sec, t, { action: 'qhandoff', id: id, lane: to, note: n.trim() }, id); });
      });
      return;
    }
    if (act === 'move') { TvAsk.ask('Move task #' + id + ' to which session? (its name, as the session manager lists it)', '').then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qassign', id: id, owner: v.trim() }, id); }); return; }
    if (act === 'rel') { TvAsk.ask('The release that fixes task #' + id + ' (its zip\'s name, e.g. work-queue.zip). The task is done by itself once it\'s live.', '').then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qrelease', id: id, rel: v.trim() }, id); }); return; }
    if (act === 'withdraw') { TvAsk.ask('Why withdraw task #' + id + '? (kept with it, in its History)', '', { multiline: true, yes: 'Withdraw it' }).then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qwithdraw', id: id, reason: v.trim() }, id); }); return; }
    if (act === 'hist') {
      var slot = li.querySelector('.wq-slot'), open = slot.querySelector('.wq-hist');
      if (open) { open.remove(); t.setAttribute('aria-expanded', 'false'); return; }
      TvAsk.busy(t, true);
      post('/admin/api/config/control', { action: 'qhistory', id: id }).then(function (j) {
        TvAsk.busy(t, false); var d = document.createElement('div'); d.className = 'wq-hist';
        d.innerHTML = '<p class="wq-hh">History</p>' + (j.rows && j.rows.length ? '<ol>' + j.rows.map(function (r) { return '<li><time datetime="' + cbgEsc(r.at) + '" data-tv-time' + (r.tz ? ' data-tz="' + cbgEsc(r.tz) + '"' : '') + '>' + cbgEsc(r.at) + '</time> · ' + cbgEsc(r.what) + ' <span>(' + cbgEsc(r.who) + ')</span></li>'; }).join('') + '</ol>' : '<p>Nothing logged yet.</p>');
        slot.appendChild(d); t.setAttribute('aria-expanded', 'true'); if (window.TvTime) TvTime.paint(d);
      }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); });
      return;
    }
    if (act === 'edit') {   // the record someone entered: Edit in place, the old words kept in its History (CLAUDE.md "Edit or Undo")
      var slot2 = li.querySelector('.wq-slot'); if (slot2.querySelector('.wq-edit')) { slot2.querySelector('input').focus(); return; }
      var f2 = document.createElement('form'); f2.className = 'wq-form wq-edit';
      var sel = form.querySelector('select').cloneNode(true); sel.querySelector('option[value="area:new"]').remove(); sel.value = li.getAttribute('data-gauge');
      f2.innerHTML = '<button type="button" class="cb-spx wq-x" data-wq="cancel" aria-label="Close">×</button><label>Gauge or area</label>'
        + '<label>What needs to be done<input name="what" maxlength="400" required data-spell></label><label>Why<textarea name="why" rows="2" maxlength="400" required data-spell></textarea></label>'
        + '<label>Source<input name="source" maxlength="255" spellcheck="false"></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save task #' + id + '</button><button type="button" class="cbg-b cbg-o" data-wq="cancel">Cancel</button></div>';
      f2.querySelector('label').appendChild(sel);
      f2.what.value = li.getAttribute('data-what'); f2.why.value = li.getAttribute('data-why'); f2.source.value = li.getAttribute('data-source');
      slot2.appendChild(f2); f2.what.focus();
    }
  });
  box.addEventListener('change', function (e) {
    var s = e.target.closest('#cb-wq [data-wq-form] select'); if (!s) return;
    var na = s.form.querySelector('.wq-newarea'); na.hidden = s.value !== 'area:new'; if (!na.hidden) na.querySelector('input').focus();
  });
  box.addEventListener('submit', function (e) {
    var f = e.target.closest('#cb-wq .wq-form'); if (!f) return; e.preventDefault();
    var sec = f.closest('#cb-wq'), btn = f.querySelector('[type=submit]'), g = f.gauge.value;
    if (g === 'area:new') { var nm = (f.area.value || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); if (!nm) { say('Name the new area.', f.area, true); return; } g = 'area:' + nm.slice(0, 60); }
    var li = f.closest('.wq-it');
    var body = li ? { action: 'qedit', id: li.getAttribute('data-wq-id'), gauge: g, what: f.what.value, why: f.why.value, source: f.source.value }
      : { action: 'qadd', gauge: g, what: f.what.value, why: f.why.value, source: f.source.value, ticket: f.ticket ? f.ticket.value : 'work' };
    wqSend(sec, btn, body, li ? li.getAttribute('data-wq-id') : '');
  });
  // ---- Create new ticket, a conversation (the A-fix; decisions/0180's note of 2026-12-02 ~22:20 UTC): a Title, a Type and the
  // first words start it; the Project Manager answers in the thread. Its panel is read from the page (?wqdraft=<id>) as it
  // opens and after each step, so it says the conversation as it is; every step has its Undo there. Files and screenshots go
  // through the one uploader (decisions/0127). Nothing is queued until the Founder's Approve.
  function wiShow(sec, id) {
    var b = sec.querySelector('[data-wq-draft]'), form = sec.querySelector('[data-wqi-form]'), ab = sec.querySelector('[data-wqi=new]');
    if (!b) return Promise.resolve(null); b.setAttribute('aria-busy', 'true');
    return fetch(location.pathname + '?wqdraft=' + encodeURIComponent(id), { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('The draft didn\'t open (HTTP ' + r.status + '). Try again.')); }).then(function (html) {
      var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-wqi'); if (!d) throw new Error('The draft didn\'t open. Reload the page: it is kept under Drafts.');
      b.innerHTML = d.innerHTML; b.removeAttribute('aria-busy'); b.hidden = false; b.setAttribute('data-id', id); if (form) form.hidden = true; if (ab) ab.hidden = true;
      if (window.TvTime) TvTime.paint(b); if (window.TvAsk && TvAsk.statuses) TvAsk.statuses();
      var th = b.querySelector('.wqi-th'); if (th && th.lastElementChild) th.lastElementChild.scrollIntoView({ block: 'nearest' }); else b.scrollIntoView({ block: 'nearest' }); return b;
    });
  }
  function wiClose(sec) { var b = sec.querySelector('[data-wq-draft]'), ab = sec.querySelector('[data-wqi=new]'); if (b) { b.hidden = true; b.innerHTML = ''; } if (ab) { ab.hidden = false; ab.focus(); } }
  function wiStep(sec, btn, body, reload) {   // a step on a draft; Approve, Undo and Discard also read the queue again (its row, its drafts line)
    body.tz = wqTz(); TvAsk.busy(btn, true);
    return post('/admin/api/config/control', body).then(function (j) {
      TvAsk.busy(btn, false);
      var go = reload ? wqReload(sec, j.task || 0) : Promise.resolve(sec);
      return go.then(function (n) { n = n || sec; if (j.task) wqFirst(n, j.task); return wiShow(n, body.id).then(function (b) { say(j.message || 'Done.', b || n); }); });
    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
  }
  box.addEventListener('click', function (e) {
    var t = e.target.closest('#cb-wq [data-wqi]'); if (!t || t.disabled || t.tagName === 'INPUT') return;
    var sec = t.closest('#cb-wq'), act = t.getAttribute('data-wqi'), id = t.getAttribute('data-id') || (t.closest('[data-wq-draft]') || {}).getAttribute && t.closest('[data-wq-draft]').getAttribute('data-id');
    if (act === 'new') { var nf = sec.querySelector('[data-wqi-form]'); wiClose(sec); nf.hidden = false; t.hidden = true; nf.querySelector('[name=title]').focus(); return; }
    if (act === 'cancel') { var cf = sec.querySelector('[data-wqi-form]'); cf.hidden = true; cf.reset(); var nb = sec.querySelector('[data-wqi=new]'); nb.hidden = false; nb.focus(); return; }
    if (act === 'close') { wiClose(sec); return; }
    if (act === 'open') { wiShow(sec, id).catch(function (err) { say(err.message, t, true); }); return; }
    if (act === 'refrm') { wiStep(sec, t, { action: 'irefrm', id: id, ref: t.getAttribute('data-ref') }, false); return; }
    if (act === 'discard') { if (!TvAsk.gate(t, 'Discard conversation #' + id + '? Nothing is queued; Undo brings it back for a day.', { yes: 'Discard it', danger: true })) return; wiStep(sec, t, { action: 'idiscard', id: id }, true); return; }
    if (act === 'undo') { wiStep(sec, t, { action: 'iundo', id: id }, true); return; }
    if (act === 'approve') { wiStep(sec, t, { action: 'iapprove', id: id }, true); return; }
  });
  function wiFiles(sec, id, files, el) {   // files and screenshots, through the one uploader (decisions/0127), then the conversation read again
    if (!files.length) return Promise.resolve(null);
    if (!window.TvUpload) return Promise.reject(new Error('The uploader didn\'t load. Reload the page and add the files again: the conversation is kept.'));
    return TvUpload.send(files, { target: 'ticket_ref', ctx: { draft: +id }, el: el }).then(function (res) { var last = (res || []).filter(function (x) { return x && x.message; }).pop(); return last ? last.message : 'Added.'; });
  }
  box.addEventListener('submit', function (e) {   // start a conversation: Title, Type, the first words (and any files)
    var f = e.target.closest('#cb-wq [data-wqi-form]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
    var sec = f.closest('#cb-wq'), btn = f.querySelector('[type=submit]'), it = f.querySelector('[name=intent]:checked'), files = f.files && f.files.files ? Array.prototype.slice.call(f.files.files) : [];
    if (!it) { say('Choose its Type first.', f.querySelector('.wq-intent'), true); return; }
    TvAsk.busy(btn, true);
    post('/admin/api/config/control', { action: 'istart', title: f.querySelector('[name=title]').value, intent: it.value, words: f.words.value, tz: wqTz() }).then(function (j) {
      TvAsk.busy(btn, false); f.reset(); f.hidden = true;
      return wiFiles(sec, j.id, files, btn).then(function (m) { return wqReload(sec, 0); }, function (err) { say(err.message, btn, true); return wqReload(sec, 0); })
        .then(function (n) { n = n || sec; return wiShow(n, j.id).then(function (b) { say(j.message, b); }); });
    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
  }, true);
  box.addEventListener('submit', function (e) {   // a reply in the conversation: the PM drafts again and answers
    var f = e.target.closest('#cb-wq [data-wqi-say]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
    wiStep(f.closest('#cb-wq'), f.querySelector('[type=submit]'), { action: 'isay', id: f.getAttribute('data-id'), words: f.words.value }, false);
  }, true);
  box.addEventListener('submit', function (e) {   // the plan's edits, saved together
    var f = e.target.closest('#cb-wq [data-wqi-plan]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
    var body = { action: 'iedit', id: f.getAttribute('data-id') };
    ['tier', 'gauge', 'goal', 'in_scope', 'out_scope', 'needs', 'checks', 'done_when', 'adrs'].forEach(function (k) { if (f[k]) body[k] = f[k].value; });
    wiStep(f.closest('#cb-wq'), f.querySelector('[type=submit]'), body, false);
  }, true);
  box.addEventListener('change', function (e) {   // files or screenshots added to a conversation
    var inp = e.target.closest('#cb-wq [data-wqi-file]'); if (!inp || !inp.files || !inp.files.length) return;
    var sec = inp.closest('#cb-wq'), id = inp.getAttribute('data-id'), files = Array.prototype.slice.call(inp.files);
    wiFiles(sec, id, files, inp).then(function (m) { return wiShow(sec, id).then(function (b) { say(m || 'Added.', b); }); }, function (err) { say(err.message, inp, true); });
  });
  window.addEventListener('keydown', function (e) {   // Esc closes the filter's menu, then an open form
    if (e.key !== 'Escape') return; var sec = box.querySelector('#cb-wq'); if (!sec) return;
    var m = sec.querySelector('.wq-fm [role=menu]:not([hidden])'); if (m) { e.stopImmediatePropagation(); wqMenu(sec, false); sec.querySelector('[data-wq-fb]').focus(); return; }
    var ef = sec.querySelector('.wq-edit'); if (ef && ef.contains(document.activeElement)) { e.stopImmediatePropagation(); ef.remove(); return; }
    var af = sec.querySelector('[data-wq-form]:not([hidden])'); if (af && af.contains(document.activeElement)) { e.stopImmediatePropagation(); af.querySelector('[data-wq=cancel]').click(); return; }
    var nfx = sec.querySelector('[data-wqi-form]:not([hidden])'); if (nfx && nfx.contains(document.activeElement)) { e.stopImmediatePropagation(); nfx.querySelector('[data-wqi=cancel]').click(); return; }
    var dbx = sec.querySelector('[data-wq-draft]:not([hidden])'); if (dbx && dbx.contains(document.activeElement)) { e.stopImmediatePropagation(); wiClose(sec); }   // the conversation is kept
  }, true);
  // ---- the Work queue as a table (#186; design/work-queue-table revision 2, the design gate's passes, queue moves 95–99):
  // one search (/) and one Filters (its tags with ×, the count "N of M tickets") over the folds; each open fold reads its rows
  // from the server (config/wq, tv_cb_wq_list) and draws them (a card per row on a phone). A press acts through the board's
  // control API; the rows are read again in place, the row is marked, and the answer shows in the corner (TvAsk.say), with
  // Undo after an assign and Try again after a failure. Folds open or closed are kept in this browser (localStorage).
  var WQ_EMPTY = { needs: 'Nothing needs you. Only a Tier 5 ruling with a complete brief lands here, one at a time; a brief still being written waits in Backlog and shows here once complete. Everything else goes to its owner.',
    order: 'No ticket is open in Planning, Building, Implementation or Confirmation.',   // #186: the order of work
    planning: 'No ticket is in Planning.', building: 'No ticket is in Building.', implementation: 'No ticket is in Implementation.',
    confirmation: 'No ticket is in Confirmation.', stuck: 'Nothing is stuck: no ticket is on hold or stale.',
    done: 'Nothing has been completed or withdrawn yet.' };
  var WQ_COLS = [['Status', ''], ['ID', 'id'], ['Title', 'title'], ['Stage', 'stage'], ['Assigned role', 'role'], ['Area', 'area'], ['Age', 'age'], ['Next action', '']];
  var WQ_MENU = [['assign', 'Assign to a role…'], ['take', 'Take it myself'], ['move', 'Move to a session…'], ['request', 'Request a session (manual override)'], ['rel', 'Name its release…'], ['page', 'Open its page'], ['hist', 'History'], ['handoff', 'Hand off to another lane…'], ['withdraw', 'Withdraw, with a reason…']];
  function wqGet(q) {   // the config/wq tool's list, as the admin's lists read it (GET, the same answer)
    return fetch('/admin/api/config/wq?' + Object.keys(q).filter(function (k) { return q[k] !== '' && q[k] != null; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&'), { credentials: 'include', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: { message: 'The server didn\'t answer clearly.' } }; }); })
      .then(function (j) { if (!j.ok) throw new Error((j.error && j.error.message) || 'The rows didn\'t load.'); return j; });
  }
  function wqJ(sec, a) { var w = sec.querySelector('.wq-secs'); try { return JSON.parse((w && w.getAttribute(a)) || 'null'); } catch (x) { return null; } }
  function wqStore(v) { try { if (v === undefined) return JSON.parse(localStorage.getItem('tv-wq-open') || 'null'); localStorage.setItem('tv-wq-open', JSON.stringify(v)); } catch (x) { return null; } }
  function wqtQ(sec, more) { var s = sec._wqt, q = { action: 'list', per: 25 }; if (s.q) q.q = s.q;
    var so = (more && more.sec && s.sort && s.sort[more.sec]) || null; if (so && so.k) { q.sort = so.k; q.dir = so.d; } Object.keys(s.f).forEach(function (k) { if (s.f[k]) q[k] = s.f[k]; }); return Object.assign(q, more || {}); }
  function wqAge(iso) { try { return window.TvTime && TvTime.fmt ? TvTime.fmt(iso) : new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' }); } catch (x) { return iso; } }
  function wqtRow(sec, key, r, first) {
    var E = cbgEsc, off = r._off || {}, ses = r.sess, ro = r.role || {};
    var pill = '<span class="wq-pill" title="' + E(ro.name) + '"><span class="wq-av" aria-hidden="true">' + E(ro.ini) + '</span>' + E(ro.name) + (ro.pm ? ' <span class="wq-pm">· PM</span>' : '') + '</span>';
    var age = '<span class="wq-age" title="' + E(wqAge(r.at)) + '">' + E(r.age) + '</span>';
    var menu = WQ_MENU.map(function (m) { var o = off[m[0]]; return '<button type="button" role="menuitem" data-wqt-act="' + m[0] + '"' + (o ? ' disabled' : '') + '>' + E(m[1]) + (o ? '<small>' + E(o) + '</small>' : '') + '</button>'; }).join('');
    var nx = r.next || {};
    return '<tr data-wqt-id="' + r.id + '">'
      + '<td class="wq-c-st">' + (r.n ? '<span class="wq-n" title="' + E('Number ' + r.n + ' in the order of work') + '" aria-label="' + E('Number ' + r.n + ' in the order of work') + '">' + r.n + '</span>' : '')   // #186: its place in the one order
      + '<span class="wq-st ' + E((r.status || {}).tone) + '"><i aria-hidden="true"></i>' + E((r.status || {}).word) + '</span> <span class="wq-id wq-id-p">#' + r.id + '</span></td>'
      + '<td class="wq-c-id"><span class="wq-id">#' + r.id + '</span></td>'
      + '<td class="wq-c-t"><button type="button" class="wq-tt" data-wqt-open="' + r.id + '">' + E(r.title) + '</button>'
      + (r.chips && r.chips.length ? '<span class="wq-chips">' + r.chips.map(function (c) { return '<span class="wq-chip ' + E(c.k) + '" title="' + E(c.t || c.w) + '">' + E(c.w) + '</span>'; }).join('') + '</span>' : '')   // level, Late, Stalled, a special request (#609 r2)
      + (r.sub ? '<span class="wq-sub" title="' + E(r.sub) + '">' + E(r.sub).replace(/ · /g, '\u00a0· ') + '</span>' : '')   // a wrapped line never starts with "·" (#609 r2)
      + (ses ? '<span class="wq-ss">' + E(ses.who) + (ses.id ? ' · <a href="' + E(ses.href) + '" target="_blank" rel="noopener" title="Open ' + E(ses.id) + '">' + E(ses.id.slice(0, 14)) + '…</a>' : '') + '</span>' : '') + '</td>'
      + '<td class="wq-c-sg"><span class="wq-stg">' + E(r.stage) + '</span></td>'
      + '<td class="wq-c-ro">' + pill + '<span class="wq-cm">' + E(r.stage) + ' · ' + E(r.area) + ' ·\u00a0' + age + '</span></td>'   // "· <age>" kept together on a phone (#201's review)
      + '<td class="wq-c-ar"><span class="wq-ar">' + E(r.area) + '</span></td>'
      + '<td class="wq-c-ag r">' + age + '</td>'
      + '<td class="wq-c-act wq-act"><button type="button" class="wq-b1' + (first && key === 'needs' ? ' fill' : '') + '" data-wqt-act="' + E(nx.act) + '"' + (nx.title ? ' title="' + E(nx.title) + '"' : '') + '>' + E(nx.label) + '</button>'
      + '<span class="wq-mw"><button type="button" class="wq-ic" data-wqt-more aria-haspopup="menu" aria-expanded="false" aria-label="More for #' + r.id + '" title="More">⋯</button><span class="wq-mm" role="menu" hidden>' + menu + '</span></span></td></tr>';
  }
  function wqtLoad(sec, key, more) {
    var d = sec.querySelector('details.wq-sec[data-wq-sec="' + key + '"]'); if (!d) return Promise.resolve();
    var slot = d.querySelector('[data-wq-rows]'), st = sec._wqt.sec[key] || (sec._wqt.sec[key] = { page: 0, rows: [] });
    if (!more) { st.page = 0; slot.setAttribute('aria-busy', 'true'); }
    return wqGet(wqtQ(sec, { sec: key, page: more ? st.page + 1 : 0 })).then(function (j) {
      if (more) { st.page++; st.rows = st.rows.concat(j.rows || []); } else st.rows = j.rows || [];
      st.total = j.total || 0; slot.removeAttribute('aria-busy');
      if (!st.rows.length) {
        var filtered = sec._wqt.q || Object.keys(sec._wqt.f).some(function (k) { return sec._wqt.f[k]; });
        slot.innerHTML = '<p class="wq-empty">' + cbgEsc(filtered ? 'Nothing here matches the search or the filters.' : WQ_EMPTY[key]) + (filtered ? ' <button type="button" class="wq-b1" data-wqt-clear>Clear them</button>' : '') + '</p>';
        return;
      }
      var so = (sec._wqt.sort || {})[key] || {}, ageL = d.getAttribute('data-wq-age') || 'Age';
      var th = WQ_COLS.map(function (c, i) {
        var label = i === 6 ? ageL : c[0], on = c[1] && so.k === c[1], aria = on ? (so.d === 'desc' ? 'descending' : 'ascending') : (c[1] ? 'none' : '');
        if (key === 'order') return '<th' + (i >= 6 ? ' class="r"' : '') + ' scope="col">' + cbgEsc(label) + '</th>';   // #186 r2b (Design review): In order is the order; it isn't re-sorted
        return '<th' + (i >= 6 ? ' class="r"' : '') + ' scope="col"' + (aria ? ' aria-sort="' + aria + '"' : '') + '>' + (c[1] ? '<button type="button" class="wq-sb" data-wqt-sort="' + c[1] + '" aria-label="Sort by ' + cbgEsc(label) + '">' + cbgEsc(label) + (on ? (so.d === 'desc' ? ' ▼' : ' ▲') : '') + '</button>' : cbgEsc(label)) + '</th>';
      }).join('');
      var sel = '<label class="wq-sortsel" data-wq-cardsort>Sort <select data-wqt-sort-sel="' + key + '"><option value="">Default order</option>' + WQ_COLS.filter(function (c) { return c[1]; }).map(function (c) {
        return ['asc', 'desc'].map(function (dd) { var v = c[1] + ':' + dd; return '<option value="' + v + '"' + (so.k === c[1] && so.d === dd ? ' selected' : '') + '>' + cbgEsc((c[0] === 'Age' ? ageL : c[0]) + (dd === 'asc' ? ' (low to high)' : ' (high to low)')) + '</option>'; }).join(''); }).join('') + '</select></label>';
      if (key === 'order') sel = '';
      slot.innerHTML = sel + '<table class="wq-t' + (key === 'planning' || key === 'building' ? ' compact' : '') + '"><thead><tr>' + th + '</tr></thead><tbody>'
        + st.rows.map(function (r, i) { return wqtRow(sec, key, r, i === 0); }).join('') + '</tbody></table>'
        + (st.rows.length < st.total ? '<button type="button" class="wq-more" data-wqt-more-rows>Show ' + Math.min(25, st.total - st.rows.length) + ' more (' + st.rows.length + ' of ' + st.total + ' shown)</button>' : '');
    }).catch(function (x) { slot.removeAttribute('aria-busy'); slot.innerHTML = '<p class="wq-empty">' + cbgEsc(x.message || 'The rows didn\'t load.') + ' <button type="button" class="wq-b1" data-wqt-retry>Try again</button></p>'; });
  }
  function wqtCounts(sec) {
    return wqGet(wqtQ(sec, { sec: 'counts' })).then(function (j) {
      var c = j.counts || {}; sec._wqt.counts = c;
      Object.keys(c).forEach(function (k) { var n = sec.querySelector('[data-wq-sn="' + k + '"]'); if (n) n.textContent = String(c[k]); });
      var cn = sec.querySelector('[data-wq-cnt]'); if (cn) cn.textContent = (c._match || 0) + ' of ' + (c._total || 0) + ' tickets';
      var stl = sec.querySelector('[data-wqt-stalled]'), ns = +(c['status:stalled'] || 0), on = sec._wqt.f.status === 'stalled';   // the Stalled count (#609 r2)
      if (stl) { stl.querySelector('[data-wq-nst]').textContent = String(ns); stl.hidden = !ns && !on; stl.setAttribute('aria-pressed', String(on)); stl.title = on ? 'Show all tickets again (removes the Stalled filter)' : 'Show only the stalled tickets (Critical quiet past 1 hour, Urgent past 4 hours)'; }
      wqtFilters(sec);
    }).catch(function () {});
  }
  function wqtRefresh(sec, id) {
    var open = [].slice.call(sec.querySelectorAll('details.wq-sec[open]')).map(function (d) { return wqtLoad(sec, d.getAttribute('data-wq-sec')); });
    return Promise.all(open.concat([wqtCounts(sec)])).then(function () {
      var tr = id && sec.querySelector('tr[data-wqt-id="' + id + '"]'); if (!tr) return;
      tr.classList.add('cbg-flash'); try { tr.scrollIntoView({ block: 'nearest' }); } catch (x) {}
      setTimeout(function () { tr.classList.remove('cbg-flash'); }, 1600);
    });
  }
  function wqtFilters(sec) {   // the Filters menu (one value per group, each with its count) and its tags with ×
    var F = wqJ(sec, 'data-wq-filters') || [], s = sec._wqt, c = s.counts || {}, fl = sec.querySelector('[data-wq-flist]'), tags = sec.querySelector('[data-wq-tags]'), n = 0, th = '';
    if (fl) fl.innerHTML = F.map(function (g) { return '<fieldset><legend>' + cbgEsc(g[1]) + '</legend>' + g[2].map(function (o) {
      return '<button type="button" data-wqt-f="' + cbgEsc(g[0]) + '" data-v="' + cbgEsc(o[0]) + '" aria-pressed="' + (s.f[g[0]] === o[0]) + '">' + cbgEsc(o[1]) + '<i>' + (c[g[0] + ':' + o[0]] != null ? c[g[0] + ':' + o[0]] : '') + '</i></button>'; }).join('') + '</fieldset>'; }).join('');
    F.forEach(function (g) { var v = s.f[g[0]]; if (!v) return; n++; var o = g[2].filter(function (x) { return x[0] === v; })[0];
      th += '<span class="wq-tag">' + cbgEsc(g[1] + ': ' + (o ? o[1] : v)) + '<button type="button" data-wqt-untag="' + cbgEsc(g[0]) + '" aria-label="Remove the ' + cbgEsc(g[1]) + ' filter" title="Remove">×</button></span>'; });
    if (s.q) th = '<span class="wq-tag">' + cbgEsc('Search: ' + s.q) + '<button type="button" data-wqt-untag="q" aria-label="Clear the search" title="Clear">×</button></span>' + th;
    if (tags) tags.innerHTML = th;
    var b = sec.querySelector('[data-wq-fcount]'); if (b) { b.textContent = String(n); b.hidden = !n; }
  }
  function wqtInit(sec, keep) {
    if (!sec || !sec.querySelector('.wq-secs') || sec._wqt) return;
    sec._wqt = keep ? { q: keep.q, f: keep.f, sec: {}, sort: keep.sort || {} } : { q: '', f: {}, sec: {}, sort: {} };
    var saved = wqStore();
    if (saved) sec.querySelectorAll('details.wq-sec').forEach(function (d) { var k = d.getAttribute('data-wq-sec'); if (k in saved) d.open = !!saved[k]; });
    var qi = sec.querySelector('[data-wq-q]'); if (qi) qi.value = sec._wqt.q || '';
    sec.querySelectorAll('details.wq-sec').forEach(function (d) {
      d.addEventListener('toggle', function () { var o = wqStore() || {}; o[d.getAttribute('data-wq-sec')] = d.open; wqStore(o); if (d.open) wqtLoad(sec, d.getAttribute('data-wq-sec')); });
    });
    wqtFilters(sec); wqtRefresh(sec);
  }
  function wqtSay(sec, msg, bad, label, fn) {   // the answer in the corner (TvAsk.say, R24), with Undo or Try again
    var at = sec.querySelector('[data-wq-ta]'), b = TvAsk.say(msg, { anchor: at, bad: !!bad });
    if (b && label) { var u = document.createElement('button'); u.type = 'button'; u.className = 'wq-tu'; u.textContent = label; u.addEventListener('click', function () { b.remove(); fn(); }); b.appendChild(u); }
    if (b && !bad) setTimeout(function () { if (b.isConnected) b.remove(); }, 8000);
    return b;
  }
  function wqtRowOf(sec, id) { var r = null; Object.keys(sec._wqt.sec).forEach(function (k) { (sec._wqt.sec[k].rows || []).forEach(function (x) { if (String(x.id) === String(id)) r = x; }); }); return r; }
  function wqtDo(sec, btn, body, id, ok) {   // a press: the control API, the rows read again in place, the answer in the corner
    body.tz = wqTz(); if (btn) TvAsk.busy(btn, true);
    return post('/admin/api/config/control', body).then(function (j) {
      if (btn) TvAsk.busy(btn, false);
      return wqtRefresh(sec, id).then(function () { if (ok) ok(j); else wqtSay(sec, j.message || 'Done.'); });
    }, function (err) { if (btn) TvAsk.busy(btn, false); wqtSay(sec, '#' + id + ' didn\'t change: ' + err.message + ' Nothing changed on the row.', true, 'Try again', function () { wqtDo(sec, null, body, id, ok); }); });
  }
  function wqtAssign(sec, id, role, was) {
    var owner = 'system · ' + role, body = { action: 'qassign', id: id, owner: owner }, tryIt = function () {
      body.tz = wqTz();
      post('/admin/api/config/control', body).then(function (j) {
        wqtRefresh(sec, id).then(function () { wqtSay(sec, '#' + id + ' assigned to ' + role + '. The row is updated.', false, 'Undo', function () {
          post('/admin/api/config/wq', { action: 'act', id: id, act: 'unassign', input: { was: was, now: owner } }).then(function (k) { wqtRefresh(sec, id).then(function () { wqtSay(sec, k.message || 'Undone.'); }); },
            function (err) { wqtSay(sec, err.message, true); }); }); });
      }, function (err) { wqtSay(sec, '#' + id + ' wasn\'t assigned: ' + (err.message || 'the site didn\'t answer') + ' Nothing changed on the row.', true, 'Try again', tryIt); });
    };
    tryIt();
  }
  function wqAmClose(sec) { var m = sec.querySelector('.wq-am'); if (m && !m.hidden) { m.hidden = true; if (m._from) { m._from.setAttribute('aria-expanded', 'false'); try { m._from.focus(); } catch (x) {} } } }
  function wqAmOpen(sec, btn, r) {
    var m = sec.querySelector('.wq-am'); if (!m || !r) return;
    var areas = wqJ(sec, 'data-wq-areas') || {}, roles = wqJ(sec, 'data-wq-roles') || [], a = areas[r.areaKey] || ['', []], sug = (a[1] || []).slice(0, 4), cur = (r.role || {}).name;
    if (cur && sug.indexOf(cur) < 0 && cur !== 'Founder') sug = [cur].concat(sug).slice(0, 4);
    var why = {}; roles.forEach(function (x) { why[x[0]] = x[1]; });
    var b = function (n) { var w = why[n] || ''; return '<button type="button" data-wq-role="' + cbgEsc(n) + '"' + (n === cur ? ' class="hi"' : '') + (w ? ' disabled' : '') + ' title="' + cbgEsc(n) + '"><span class="wq-pill"><span class="wq-av" aria-hidden="true">' + cbgEsc(wqIni(n)) + '</span>' + cbgEsc(n) + '</span>'
      + (n === cur ? '<small>current</small>' : n === 'Project Manager' ? '<small>on every ticket</small>' : '') + '</button>' + (w ? '<span class="why">' + cbgEsc(w) + '</span>' : ''); };
    m.querySelector('[data-wq-amt]').textContent = 'Assign #' + r.id;
    m.querySelector('[data-wq-ama]').textContent = a[0] || r.area || 'this ticket';
    m.querySelector('[data-wq-amsug]').innerHTML = sug.map(b).join('');
    var all = m.querySelector('[data-wq-amall]'); all.innerHTML = roles.map(function (x) { return x[0]; }).filter(function (n) { return sug.indexOf(n) < 0; }).map(b).join(''); all.hidden = true;
    m.querySelector('[data-wq-amq]').value = ''; m.querySelector('[data-wq-amshow]').hidden = false;
    m._r = r; m._from = btn; m.hidden = false; btn.setAttribute('aria-expanded', 'true');
    if (document.documentElement.clientWidth >= 768) {   // under its button, wholly inside the window (0058 §11); a sheet from the bottom on a phone
      var s = sec.getBoundingClientRect(), rb = btn.getBoundingClientRect(), W = document.documentElement.clientWidth, w = m.offsetWidth || 300;
      m.style.left = Math.round(Math.min(Math.max(3 - s.left, rb.right - s.left - w), W - 3 - w - s.left)) + 'px'; m.style.top = Math.round(rb.bottom - s.top + 6) + 'px';
    } else { m.style.left = ''; m.style.top = ''; }
    var f = m.querySelector('[data-wq-amsug] button:not([disabled])'); if (f) f.focus();
  }
  function wqIni(n) { var w = String(n).split(/[\s,&\/]+/).filter(function (x) { return x && !/^(and|of|the)$/i.test(x); }); return (w.length === 1 ? w[0].slice(0, 2) : w[0].charAt(0) + w[1].charAt(0)).toUpperCase(); }
  function wqtAct(sec, key, id, btn) {   // one press, from the row's button or its ⋯
    var r = wqtRowOf(sec, id) || { id: id, role: {}, areaKey: 'engineering' };
    if (key === 'assign') { wqAmOpen(sec, btn, r); return; }
    if (key === 'take') { wqtDo(sec, btn, { action: 'qassign', id: id }, id); return; }
    if (key === 'request') { TvAsk.busy(btn, true); post('/admin/api/config/wq', { action: 'act', id: id, act: 'request', input: {} }).then(function (j) { TvAsk.busy(btn, false); wqtRefresh(sec, id).then(function () { wqtSay(sec, j.message || 'Requested.'); }); },
      function (err) { TvAsk.busy(btn, false); wqtSay(sec, err.message, true, 'Try again', function () { wqtAct(sec, 'request', id, btn); }); }); return; }
    if (key === 'rel') { TvAsk.ask('The release that fixes task #' + id + ' (its zip\'s name, e.g. work-queue.zip). The task is done by itself once it\'s live.', '').then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qrelease', id: id, rel: v.trim() }, id); }); return; }
    if (key === 'move') { TvAsk.ask('Move task #' + id + ' to which session? (its name, as the session manager lists it)', '').then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qassign', id: id, owner: v.trim() }, id); }); return; }
    if (key === 'withdraw') { TvAsk.ask('Why withdraw task #' + id + '? (kept with it, in its History)', '', { multiline: true, yes: 'Withdraw it' }).then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qwithdraw', id: id, reason: v.trim() }, id); }); return; }
    if (key === 'handoff') {
      var lanes = (wqJ(sec, 'data-wq-lanes') || []).map(function (l) { return [l[0], l[1], '']; });
      TvAsk.choose('Hand task #' + id + ' to which lane?', lanes, '', { yes: 'Next', note: 'One lane at a time (decisions/0180 §7): the lane it goes to takes it up with your note.' }).then(function (to) {
        if (!to) return; var nm = (lanes.filter(function (x) { return x[0] === to; })[0] || [to, to])[1];
        TvAsk.ask('Your note for ' + nm + ' (what it needs to know; it goes with the ticket)', '', { multiline: true, yes: 'Hand it off', required: 'Add a note for ' + nm + ': what it needs to know.' }).then(function (n) { if (n && n.trim()) wqtDo(sec, btn, { action: 'qhandoff', id: id, lane: to, note: n.trim() }, id); });
      });
      return;
    }
    // its page beside the queue (Decide, Open, History): ✎ on each field there, its History at the foot
    if (!document.getElementById('cb-sp-wq')) return;
    spOpen('cb-sp-wq', btn); wqpLoad(String(id)).then(function () { if (key === 'hist') { var h = document.querySelector('#cb-sp-wq [data-wqp="hist"]'); if (h) h.click(); } });
  }
  function wqtMenus(sec, except) { sec.querySelectorAll('.wq-mm:not([hidden])').forEach(function (m) { if (m !== except) { m.hidden = true; m.previousSibling.setAttribute('aria-expanded', 'false'); } }); }
  function wqtFl(sec, open) { var l = sec.querySelector('[data-wq-flist]'), b = sec.querySelector('[data-wq-flt]'); if (!l) return; l.hidden = !open; b.setAttribute('aria-expanded', String(open)); }
  document.addEventListener('click', function (e) {
    var sec = e.target.closest('#cb-wq'); if (!sec || !sec._wqt) { document.querySelectorAll('#cb-wq').forEach(function (s) { if (s._wqt) { wqtMenus(s); wqtFl(s, false); var m = s.querySelector('.wq-am'); if (m && !m.hidden) wqAmClose(s); } }); return; }
    var t = e.target;
    if (!t.closest('.wq-mw')) wqtMenus(sec);
    if (!t.closest('.wq-fw')) wqtFl(sec, false);
    var am = sec.querySelector('.wq-am');
    if (am && !am.hidden && !am.contains(t) && !(am._from && am._from.contains(t))) wqAmClose(sec);
    var b = t.closest('button'); if (!b || b.disabled) return;
    if (b.hasAttribute('data-wq-flt')) { wqtFl(sec, b.getAttribute('aria-expanded') !== 'true'); return; }
    if (b.hasAttribute('data-wqt-stalled')) { sec._wqt.f.status = sec._wqt.f.status === 'stalled' ? '' : 'stalled'; wqtFilters(sec); wqtRefresh(sec); return; }   // one tap: only the stalled
    if (b.hasAttribute('data-wqt-f')) { var g = b.getAttribute('data-wqt-f'), v = b.getAttribute('data-v'); sec._wqt.f[g] = sec._wqt.f[g] === v ? '' : v;
      if (g === 'status' && v === 'merged' && sec._wqt.f[g]) { var dn = sec.querySelector('details.wq-sec[data-wq-sec="done"]'); if (dn && !dn.open) dn.open = true; }   // Consolidated tickets sit in Done and withdrawn
      wqtFilters(sec); wqtRefresh(sec); return; }
    if (b.hasAttribute('data-wqt-sort')) { var dsec = b.closest('details.wq-sec'), sk = dsec.getAttribute('data-wq-sec'), cur = (sec._wqt.sort || (sec._wqt.sort = {}))[sk] || {}, kk = b.getAttribute('data-wqt-sort');
      sec._wqt.sort[sk] = { k: kk, d: cur.k === kk && cur.d === 'asc' ? 'desc' : 'asc' }; wqtLoad(sec, sk); return; }
    if (b.hasAttribute('data-wqt-untag')) { var k = b.getAttribute('data-wqt-untag'); if (k === 'q') { sec._wqt.q = ''; var qi = sec.querySelector('[data-wq-q]'); if (qi) qi.value = ''; } else sec._wqt.f[k] = ''; wqtFilters(sec); wqtRefresh(sec); return; }
    if (b.hasAttribute('data-wqt-clear')) { sec._wqt.q = ''; sec._wqt.f = {}; var q2 = sec.querySelector('[data-wq-q]'); if (q2) q2.value = ''; wqtFilters(sec); wqtRefresh(sec); return; }
    if (b.hasAttribute('data-wqt-retry')) { wqtRefresh(sec); return; }
    if (b.hasAttribute('data-wqt-more-rows')) { var d = b.closest('details.wq-sec'); TvAsk.busy(b, true); wqtLoad(sec, d.getAttribute('data-wq-sec'), true); return; }
    if (b.hasAttribute('data-wqt-more')) { var mm = b.nextSibling, was = !mm.hidden; wqtMenus(sec, mm); mm.hidden = was; b.setAttribute('aria-expanded', String(!was));
      if (!was) { mm.classList.remove('up'); var mb = mm.getBoundingClientRect(); if (mb.bottom > window.innerHeight - 8 && b.getBoundingClientRect().top - mb.height > 8) mm.classList.add('up'); } return; }
    if (b.hasAttribute('data-wqt-act')) { var tr = b.closest('tr[data-wqt-id]'); if (!tr) return; e.preventDefault(); wqtMenus(sec); var from = b.closest('.wq-mm') ? b.closest('.wq-mw').firstChild : b; wqtAct(sec, b.getAttribute('data-wqt-act'), +tr.getAttribute('data-wqt-id'), from); return; }
    if (b.hasAttribute('data-wqt-open')) { e.preventDefault(); spOpen('cb-sp-wq', b); wqpLoad(b.getAttribute('data-wqt-open')); return; }
    if (am && am.contains(b)) {
      if (b.classList.contains('wq-amx')) { wqAmClose(sec); return; }
      if (b.hasAttribute('data-wq-amshow')) { am.querySelector('[data-wq-amall]').hidden = false; b.hidden = true; return; }
      var r = am._r; if (!r) return;
      if (b.hasAttribute('data-wq-amme')) { wqAmClose(sec); wqtDo(sec, null, { action: 'qassign', id: r.id }, r.id); return; }
      if (b.hasAttribute('data-wq-amsess')) { wqAmClose(sec); wqtAct(sec, 'move', r.id, am._from); return; }
      if (b.hasAttribute('data-wq-role')) { var role = b.getAttribute('data-wq-role'); wqAmClose(sec); if (role === (r.role || {}).name && r.owner === 'system · ' + role) { wqtSay(sec, '#' + r.id + ' is already with ' + role + '.'); return; } wqtAssign(sec, r.id, role, r.owner || ''); }
    }
  });
  document.addEventListener('change', function (e) {
    var s = e.target.closest('#cb-wq [data-wqt-sort-sel]'); if (!s) return;
    var sec = s.closest('#cb-wq'), key = s.getAttribute('data-wqt-sort-sel'), p = s.value.split(':');
    (sec._wqt.sort || (sec._wqt.sort = {}))[key] = p[0] ? { k: p[0], d: p[1] || 'asc' } : {}; wqtLoad(sec, key);
  });
  document.addEventListener('input', function (e) {
    var q = e.target.closest('#cb-wq [data-wq-q]');
    if (q) { var sec = q.closest('#cb-wq'); clearTimeout(sec._wqtT); sec._wqtT = setTimeout(function () { sec._wqt.q = q.value.trim(); wqtFilters(sec); wqtRefresh(sec); }, 300); return; }
    var aq = e.target.closest('#cb-wq [data-wq-amq]'); if (!aq) return;
    var m = aq.closest('.wq-am'), v = aq.value.trim().toLowerCase(), all = m.querySelector('[data-wq-amall]');
    all.hidden = false; m.querySelector('[data-wq-amshow]').hidden = true;
    m.querySelectorAll('[data-wq-role]').forEach(function (x) { var hide = v !== '' && x.getAttribute('data-wq-role').toLowerCase().indexOf(v) < 0; x.hidden = hide; var w = x.nextSibling; if (w && w.classList && w.classList.contains('why')) w.hidden = hide; });
  });
  document.addEventListener('keydown', function (e) {
    var sec = document.getElementById('cb-wq'); if (!sec || !sec._wqt) return;
    if (e.key === 'Escape') {
      var m = sec.querySelector('.wq-am'); if (m && !m.hidden) { e.stopImmediatePropagation(); wqAmClose(sec); return; }
      var fl = sec.querySelector('[data-wq-flist]:not([hidden])'); if (fl) { e.stopImmediatePropagation(); wqtFl(sec, false); sec.querySelector('[data-wq-flt]').focus(); return; }
      var mm = sec.querySelector('.wq-mm:not([hidden])'); if (mm) { e.stopImmediatePropagation(); wqtMenus(sec); mm.previousSibling.focus(); return; }
      return;
    }
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    var t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
    if (!sec.getClientRects().length) return;   // the queue isn't on screen (another tab of the board)
    var qi = sec.querySelector('[data-wq-q]'); if (!qi) return; e.preventDefault(); qi.focus(); try { qi.select(); } catch (x) {}
  }, true);
  wqtInit(document.getElementById('cb-wq'));

  // ---- a Work queue task's page, in the side panel (Jason, 2026-11-24: "Each task must open and allow me to scope and set
  // priorities and work that needs to be done"): its scope, priority and steps, each ✎ Edit with its History; after each
  // press the page and the queue are read again, so both say the state now
  function wqpLoad(id, focusSel) {
    var p = document.getElementById('cb-sp-wq'), body = p && p.querySelector('.wqp-body'); if (!body) return Promise.resolve();
    body.setAttribute('aria-busy', 'true');
    return fetch(location.pathname + '?wqtask=' + encodeURIComponent(id), { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('HTTP ' + r.status)); }).then(function (html) {
      var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-wqp'); if (!d) throw new Error('no page in the answer');
      body.innerHTML = d.innerHTML; body.removeAttribute('aria-busy'); if (window.TvTime) TvTime.paint(body);
      if (window.TvAsk && TvAsk.statuses) TvAsk.statuses(body);   // its status lines drawn as the site draws them (the fence's line, P3-6)
      var f = focusSel && body.querySelector(focusSel); if (f) f.focus();
    }).catch(function (err) { body.removeAttribute('aria-busy');
      body.innerHTML = '<p data-tv-status="bad" data-tv-label="Couldn\'t open the task:">' + cbgEsc(err.message || err) + ' <button type="button" class="ak-b cb-xs" data-wqp="retry" data-id="' + cbgEsc(id) + '">Try again</button></p>'; });
  }
  function wqpFind(f, id) {
    var ul = f.querySelector('.wqp-ares'); f._n = (f._n || 0) + 1; var n = f._n;
    post('/admin/api/config/control', { action: 'qadrfind', id: id, q: f.q.value }).then(function (j) {
      if (n !== f._n) return;   // a newer search answered first
      ul.innerHTML = (j.rows || []).length ? j.rows.map(function (r) { return '<li><button type="button" data-wqp="adrpick" data-adr="' + cbgEsc(r.adr) + '"' + (r.have ? ' disabled title="Already attached"' : '') + '><b>' + cbgEsc(r.adr) + '</b> · ' + cbgEsc(r.title) + (r.status ? ' <small>' + cbgEsc(r.status) + '</small>' : '') + (r.have ? ' <small>(attached)</small>' : '') + '</button></li>'; }).join('')
        : '<li class="wqp-none">No decision matches. Try its number, or another word from its title.</li>';
    }, function (err) { ul.innerHTML = '<li class="wqp-none">' + cbgEsc(err.message) + '</li>'; });
  }
  function wqpDocFind(f, id) {   // #46: the documents list, searched
    var ul = f.querySelector('.wqp-dres'); f._n = (f._n || 0) + 1; var n = f._n;
    post('/admin/api/config/control', { action: 'qdocfind', id: id, q: f.q.value }).then(function (j) {
      if (n !== f._n) return;
      ul.innerHTML = (j.rows || []).length ? j.rows.map(function (r) { return '<li><button type="button" data-wqp="docpick" data-doc="' + cbgEsc(r.doc) + '"' + (r.have ? ' disabled title="Already attached"' : '') + '>' + cbgEsc(r.title) + (r.have ? ' <small>(attached)</small>' : '') + '</button></li>'; }).join('')
        : '<li class="wqp-none">No document matches. Try another word from its title.</li>';
    }, function (err) { ul.innerHTML = '<li class="wqp-none">' + cbgEsc(err.message) + '</li>'; });
  }
  box.addEventListener('input', function (e) { var f = e.target.closest('#cb-sp-wq [data-wqp-dform]'); if (!f) return; clearTimeout(f._t); f._t = setTimeout(function () { wqpDocFind(f, f.closest('.wqp').getAttribute('data-wqp-id')); }, 220); });
  box.addEventListener('input', function (e) { var f = e.target.closest('#cb-sp-wq [data-wqp-aform]'); if (!f) return; clearTimeout(f._t); f._t = setTimeout(function () { wqpFind(f, f.closest('.wqp').getAttribute('data-wqp-id')); }, 220); });
  function wqpSend(btn, body, id, at) {
    body.tz = wqTz(); TvAsk.busy(btn, true);
    return post('/admin/api/config/control', body).then(function (j) {
      TvAsk.busy(btn, false);
      var sec = box.querySelector('#cb-wq'); if (sec) wqReload(sec, '');
      return wqpLoad(id).then(function () { var p = document.getElementById('cb-sp-wq'); say(j.message || 'Saved.', (at && p.querySelector(at)) || p.querySelector('.wqp-st')); });
    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
  }
  box.addEventListener('click', function (e) {
    var t = e.target.closest('button'); if (!t || t.disabled) return;
    if (t.getAttribute('data-wq') === 'page') {   // a row's name: its page in the side panel
      e.preventDefault(); var id = t.closest('.wq-it').getAttribute('data-wq-id'), p = document.getElementById('cb-sp-wq'); if (!p) return;
      p.querySelector('.wqp-body').innerHTML = '<p class="ak-note">Task #' + cbgEsc(id) + ': its scope, priority and steps are loading…</p>';
      spOpen('cb-sp-wq', t); wqpLoad(id); return;
    }
    var act = t.getAttribute('data-wqp'); if (!act || !t.closest('#cb-sp-wq')) return;
    e.preventDefault();
    var pg = t.closest('.wqp'), id = act === 'retry' ? t.getAttribute('data-id') : pg && pg.getAttribute('data-wqp-id');
    if (act === 'retry') { wqpLoad(id); return; }
    if (act === 'take') { wqpSend(t, { action: 'qassign', id: id }, id, '.wqp-st'); return; }
    if (act === 'rel') {   // its release, named in place (a dialog would open behind the panel)
      var stl = t.closest('.wqp-st'); if (stl.nextElementSibling && stl.nextElementSibling.classList.contains('wqp-rf')) { stl.nextElementSibling.querySelector('input').focus(); return; }
      var rf = document.createElement('form'); rf.className = 'wq-form wqp-ef wqp-rf';
      rf.innerHTML = '<label>The release that fixes it (its zip\'s name; the task is done by itself once it\'s live)<input name="rel" maxlength="120" required spellcheck="false" placeholder="e.g. work-queue.zip"></label><div class="cbg-acts"><button type="submit" class="cbg-b">Name its release</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      stl.insertAdjacentElement('afterend', rf); rf.rel.focus(); return;
    }
    // Piece 2 (handoffs/piece2-team.md §4.2, §8): a stage move through its gate, or back with a reason; No decision applies; a
    // brief's choice fields; Send to the Founder; the Founder's answer (A, B, or in their words), each in place, never a pop-up
    if (act === 'move') { wqpSend(t, { action: 'qmove', id: id, to: t.getAttribute('data-to') }, id, '.wqp-gate'); return; }
    if (act === 'send') { wqpSend(t, { action: 'qsend', id: id }, id, '.wqp-strip'); return; }
    if (act === 'noadr') { wqpSend(t, { action: 'qnoadr', id: id }, id, '.wqp-adrs'); return; }
    if (act === 'flag') { wqpSend(t, { action: 'qflag', id: id, value: t.getAttribute('data-v') }, id, '.wqp-strip'); return; }   // P2-4: a person checks words that suggest Tier 3
    if (act === 'runundo' || act === 'runaccept' || act === 'rundismiss') { var rl = t.closest('.wqp-run'); wqpSend(t, { action: 'q' + act, id: id, rid: rl.getAttribute('data-rid') }, id, '[data-rid="' + rl.getAttribute('data-rid') + '"]'); return; }   // the Team's runs (P2-3)
    if (act === 'ans') { wqpSend(t, { action: 'qanswer', id: id, ans: t.getAttribute('data-a') }, id, '.wqp-strip'); return; }
    if (act === 'back' || act === 'bchoose' || act === 'answords') {
      var host = t.closest('.wqp-gate, dd, .wqp-ans'), nx = host.nextElementSibling; if (nx && nx.classList.contains('wqp-xf')) { (nx.querySelector('select, textarea')).focus(); return; }
      var xf = document.createElement('form'); xf.className = 'wq-form wqp-ef wqp-xf'; xf.setAttribute('data-x', act);
      if (act === 'back') xf.innerHTML = '<label>Back to<select name="to">' + JSON.parse(t.getAttribute('data-stages')).map(function (o) { return '<option value="' + cbgEsc(o[0]) + '">' + cbgEsc(o[1]) + '</option>'; }).reverse().join('') + '</select></label>'
        + '<label>Why (kept in its History)<textarea name="why" rows="2" maxlength="400" required data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Move it back</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      else if (act === 'bchoose') { xf.setAttribute('data-f', t.getAttribute('data-f')); xf.innerHTML = '<label>' + cbgEsc(t.getAttribute('data-l')) + '<select name="v"><option value="">Not set</option>' + JSON.parse(t.getAttribute('data-opts')).map(function (o) { return '<option value="' + cbgEsc(o[0]) + '"' + (o[0] === t.getAttribute('data-v') ? ' selected' : '') + '>' + cbgEsc(o[1]) + '</option>'; }).join('') + '</select></label>'
        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>'; }
      else xf.innerHTML = (t.getAttribute('data-edit') ? '<label>The answer<select name="ans"><option value="a">Option A</option><option value="b">Option B</option><option value="o">In my words</option></select></label>' : '<input type="hidden" name="ans" value="o">')
        + '<label>Your answer, in your words (it becomes the precedent)<textarea name="words" rows="3" maxlength="4000" data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save the answer</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      host.insertAdjacentElement('afterend', xf); (xf.querySelector('select, textarea')).focus(); return;
    }
    if (act === 'edit') {   // a scope field: Edit in place, the old words kept in its History
      var dd = t.closest('dd'); if (dd.querySelector('.wqp-ef')) { dd.querySelector('textarea').focus(); return; }
      var f = document.createElement('form'); f.className = 'wq-form wqp-ef'; f.setAttribute('data-f', t.getAttribute('data-f')); if (t.getAttribute('data-brief')) f.setAttribute('data-brief', '1');   // a brief's field (Piece 2)
      f.innerHTML = '<label>' + cbgEsc(t.getAttribute('data-l')) + '<textarea name="v" rows="3" maxlength="4000" data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save ' + cbgEsc(t.getAttribute('data-l').toLowerCase()) + '</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      f.v.value = t.getAttribute('data-v') || ''; dd.parentNode.appendChild(f); f.v.focus(); return;
    }
    if (act === 'ecancel') { var ef = t.closest('form'); var b0 = ef.classList.contains('wqp-rf') ? ef.previousElementSibling.querySelector('[data-wqp=rel]') : ef.classList.contains('wqp-pf') ? ef.previousElementSibling.querySelector('[data-wqp=prio]') : ef.classList.contains('wqp-df') ? ef.previousElementSibling.querySelector('[data-wqp=due]') : ef.classList.contains('wqp-ae') ? ef.previousElementSibling.querySelector('[data-wqp=adredit]') : ef.parentNode.querySelector('[data-wqp=edit],[data-wqp=sedit]'); ef.remove(); if (b0) b0.focus(); return; }
    if (act === 'due') {   // its due date, in place (decisions/0181 §2's note of 2026-12-02); a day, or empty for none
      var du = t.closest('.wqp-du'); if (du.nextElementSibling && du.nextElementSibling.classList.contains('wqp-df')) { du.nextElementSibling.querySelector('input').focus(); return; }
      var df = document.createElement('form'); df.className = 'wq-form wqp-ef wqp-df';
      df.innerHTML = '<label>Due (a day; empty for none)<input type="date" name="d"></label>'   // #186 r2: a date says why (Jason, move 13476: no invented dates)
        + '<label>Why this date: who needs it by then<input type="text" name="w" maxlength="255" data-spell placeholder="e.g. the partner\'s launch on that day"></label>'
        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the due date</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      df.d.value = t.getAttribute('data-v') || ''; df.w.value = t.getAttribute('data-why') || ''; du.parentNode.insertBefore(df, du.nextSibling); df.d.focus(); return;
    }
    if (act === 'prio') {   // the priority, in place: each choice with what it means (CLAUDE.md "Words and lists")
      var pr = t.closest('.wqp-pr'); if (pr.nextElementSibling && pr.nextElementSibling.classList.contains('wqp-pf')) { pr.nextElementSibling.querySelector('input').focus(); return; }
      var cur = t.getAttribute('data-v') || '', ch = [['1', 'Critical', 'live harm, money or the site down: starts at once, stalled after 1 hour, Jason told'], ['2', 'Urgent', 'today: stalled after 4 hours'], ['3', 'Due', 'by its due date, overdue first (set the date first)'], ['4', 'Routine', 'oldest first, rising as it waits']], ab = t.getAttribute('data-ab') || '';   // the levels (#609)
      var pf = document.createElement('form'); pf.className = 'wq-form wqp-ef wqp-pf';
      pf.innerHTML = '<fieldset class="wqp-ch wqp-lv"><legend>Priority</legend>' + ch.map(function (c) { return '<label><input type="radio" name="p" value="' + c[0] + '"' + (c[0] === cur ? ' checked' : '') + '><b>' + c[1] + '</b><small>' + cbgEsc(c[2]) + '</small></label>'; }).join('') + '</fieldset>'   // each meaning under its name, indented alike (#609 r2)
        + '<label for="wqp-ab-' + id + '">A special request of</label><small class="wqp-help" id="wqp-abh-' + id + '">Who asked. Leave it empty when it isn\'t one; a special request starts Urgent.</small><input type="text" id="wqp-ab-' + id + '" name="ab" maxlength="120" data-spell aria-describedby="wqp-abh-' + id + '" value="' + cbgEsc(ab) + '">'
        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the priority</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      pr.insertAdjacentElement('afterend', pf); pf.querySelector('input:checked, input').focus(); return;
    }
    if (act === 'docadd') { var df = pg.querySelector('[data-wqp-dform]'); df.hidden = false; t.hidden = true; df.q.focus(); wqpDocFind(df, id); return; }
    if (act === 'dcancel') { var df2 = pg.querySelector('[data-wqp-dform]'); df2.hidden = true; df2.reset(); var db2 = pg.querySelector('[data-wqp=docadd]'); db2.hidden = false; db2.focus(); return; }
    if (act === 'docpick') { wqpSend(t, { action: 'qdoc', id: id, doc: t.getAttribute('data-doc') }, id, '.wqp-docs'); return; }
    if (act === 'docedit') {   // the attached documents, as a record: Edit (untick to detach), each change in the History
      var dh = t.closest('.wqp-h'); if (dh.nextElementSibling && dh.nextElementSibling.classList.contains('wqp-de')) { dh.nextElementSibling.querySelector('input').focus(); return; }
      var de = document.createElement('form'); de.className = 'wq-form wqp-ef wqp-de';
      de.innerHTML = '<fieldset class="wqp-ch"><legend>Attached documents (untick to detach)</legend>' + [].map.call(pg.querySelectorAll('.wqp-docs li'), function (li2) {
        return '<label><input type="checkbox" name="keep" value="' + cbgEsc(li2.getAttribute('data-doc')) + '" checked> ' + cbgEsc(li2.querySelector('a').textContent) + '</label>'; }).join('') + '</fieldset>'
        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the documents</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      dh.insertAdjacentElement('afterend', de); de.querySelector('input').focus(); return;
    }
    if (act === 'adradd') { var af = pg.querySelector('[data-wqp-aform]'); af.hidden = false; t.hidden = true; af.q.focus(); wqpFind(af, id); return; }
    if (act === 'acancel') { var af2 = pg.querySelector('[data-wqp-aform]'); af2.hidden = true; af2.reset(); var ab2 = pg.querySelector('[data-wqp=adradd]'); ab2.hidden = false; ab2.focus(); return; }
    if (act === 'adrpick') { wqpSend(t, { action: 'qadr', id: id, adr: t.getAttribute('data-adr') }, id, '.wqp-adrs'); return; }
    if (act === 'adredit') {   // the attached decisions, as a record: Edit (untick to detach), each change in the History
      var hd = t.closest('.wqp-h'); if (hd.nextElementSibling && hd.nextElementSibling.classList.contains('wqp-ae')) { hd.nextElementSibling.querySelector('input').focus(); return; }
      var ae = document.createElement('form'); ae.className = 'wq-form wqp-ef wqp-ae';
      ae.innerHTML = '<fieldset class="wqp-ch"><legend>Attached decisions (untick to detach)</legend>' + [].map.call(pg.querySelectorAll('.wqp-adrs li'), function (li2) {
        return '<label><input type="checkbox" name="keep" value="' + cbgEsc(li2.getAttribute('data-adr')) + '" checked> ' + cbgEsc(li2.querySelector('a').textContent) + '</label>'; }).join('') + '</fieldset>'
        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the decisions</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      hd.insertAdjacentElement('afterend', ae); ae.querySelector('input').focus(); return;
    }
    var li = t.closest('.wqp-step'), sid = li && li.getAttribute('data-sid');
    if (act === 'confirm') { wqpSend(t, { action: 'qstepedit', id: sid, done: 1 }, id, '[data-sid="' + sid + '"]'); return; }
    if (act === 'sedit') {   // a step: its words, and whether it's confirmed (corrected here, never undone)
      var slot = li.querySelector('.wqp-slot'); if (slot.querySelector('form')) { slot.querySelector('input').focus(); return; }
      var g = document.createElement('form'); g.className = 'wq-form wqp-ef wqp-se';
      g.innerHTML = '<label>See<input name="see" maxlength="600" data-spell></label><label>Do<input name="do_what" maxlength="600" required data-spell></label><label>Confirm<input name="confirm" maxlength="600" data-spell></label>'
        + '<label class="wqp-ck"><input type="checkbox" name="done"> Confirmed done</label><div class="cbg-acts"><button type="submit" class="cbg-b">Save step ' + cbgEsc(li.querySelector('.wqp-n').textContent) + '</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
      g.see.value = li.getAttribute('data-see'); g.do_what.value = li.getAttribute('data-do'); g.confirm.value = li.getAttribute('data-confirm'); g.done.checked = li.getAttribute('data-done') === '1';
      slot.appendChild(g); g.do_what.focus(); return;
    }
    if (act === 'sadd') { var sf = pg.querySelector('[data-wqp-sform]'); sf.hidden = false; t.hidden = true; sf.do_what.focus(); return; }
    if (act === 'scancel') { var sf2 = pg.querySelector('[data-wqp-sform]'); sf2.hidden = true; sf2.reset(); var ab = pg.querySelector('[data-wqp=sadd]'); ab.hidden = false; ab.focus(); return; }
    if (act === 'hist') {
      var hs = pg.querySelector('.wqp-hslot'), open = hs.querySelector('.wq-hist'); if (open) { open.remove(); t.setAttribute('aria-expanded', 'false'); return; }
      TvAsk.busy(t, true);
      post('/admin/api/config/control', { action: 'qhistory', id: id }).then(function (j) {
        TvAsk.busy(t, false); var d = document.createElement('div'); d.className = 'wq-hist';
        d.innerHTML = '<p class="wq-hh">History</p>' + (j.rows && j.rows.length ? '<ol>' + j.rows.map(function (r) { return '<li><time datetime="' + cbgEsc(r.at) + '" data-tv-time' + (r.tz ? ' data-tz="' + cbgEsc(r.tz) + '"' : '') + '>' + cbgEsc(r.at) + '</time> · ' + cbgEsc(r.what) + ' <span>(' + cbgEsc(r.who) + ')</span></li>'; }).join('') + '</ol>' : '<p>Nothing logged yet.</p>');
        hs.appendChild(d); t.setAttribute('aria-expanded', 'true'); if (window.TvTime) TvTime.paint(d);
      }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); });
    }
  });
  box.addEventListener('submit', function (e) {
    var f = e.target.closest('#cb-sp-wq form'); if (!f) return; e.preventDefault();
    var id = f.closest('.wqp').getAttribute('data-wqp-id'), btn = f.querySelector('[type=submit]');
    if (f.hasAttribute('data-wqp-sform')) { wqpSend(btn, { action: 'qstep', id: id, see: f.see.value, do_what: f.do_what.value, confirm: f.confirm.value }, id, '.wqp-steps li:last-child'); return; }
    if (f.classList.contains('wqp-se')) { var sid = f.closest('.wqp-step').getAttribute('data-sid'); wqpSend(btn, { action: 'qstepedit', id: sid, see: f.see.value, do_what: f.do_what.value, confirm: f.confirm.value, done: f.done.checked ? 1 : 0 }, id, '[data-sid="' + sid + '"]'); return; }
    if (f.hasAttribute('data-wqp-tform')) { wqpSend(btn, { action: 'qpost', id: id, body: f.body.value }, id, '[data-wqp-thread]'); return; }
    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
    if (f.hasAttribute('data-wqp-dform')) { wqpDocFind(f, id); return; }
    if (f.classList.contains('wqp-de')) { wqpSend(btn, { action: 'qdockeep', id: id, keep: [].map.call(f.querySelectorAll('input[name=keep]:checked'), function (x) { return x.value; }) }, id, '.wqp-docs'); return; }
    if (f.classList.contains('wqp-ae')) { wqpSend(btn, { action: 'qadrkeep', id: id, keep: [].map.call(f.querySelectorAll('input[name=keep]:checked'), function (x) { return x.value; }) }, id, '.wqp-adrs'); return; }
    if (f.classList.contains('wqp-rf')) { wqpSend(btn, { action: 'qrelease', id: id, rel: f.rel.value.trim() }, id, '.wqp-st'); return; }
    if (f.classList.contains('wqp-df')) {   // #186 r2: a date needs its reason; none for no date
      if (f.d.value && f.w.value.trim().length < 5) { say('Say why this date: who needs it by then. A date without a reason is never counted as Late.', f.w, true); f.w.focus(); return; }
      wqpSend(btn, { action: 'qedit', id: id, due_on: f.d.value, due_why: f.d.value ? f.w.value.trim() : '' }, id, '.wqp-du'); return; }
    if (f.classList.contains('wqp-pf')) { var pv = f.querySelector('input[name=p]:checked'), pb = f.previousElementSibling.querySelector('[data-wqp=prio]'), pd = { action: 'qedit', id: id };   // only what changed: a new tag alone starts Urgent (#609)
      if (pv && pv.value !== (pb && pb.getAttribute('data-v') || '')) pd.priority = pv.value; if (f.ab.value.trim() !== (pb && pb.getAttribute('data-ab') || '')) pd.asked_by = f.ab.value.trim();
      wqpSend(btn, pd, id, '.wqp-pr'); return; }
    if (f.classList.contains('wqp-xf')) {   // Piece 2: back a stage, a brief's choice, the Founder's answer in words
      var x = f.getAttribute('data-x');
      if (x === 'back') { wqpSend(btn, { action: 'qmove', id: id, to: f.to.value, why: f.why.value }, id, '.wqp-gate'); return; }
      if (x === 'bchoose') { wqpSend(btn, { action: 'qbrief', id: id, field: f.getAttribute('data-f'), value: f.v.value }, id, '[data-wqp-f="' + f.getAttribute('data-f') + '"]'); return; }
      wqpSend(btn, { action: 'qanswer', id: id, ans: f.ans.value, words: f.words.value }, id, '.wqp-strip'); return;
    }
    if (f.getAttribute('data-brief')) { wqpSend(btn, { action: 'qbrief', id: id, field: f.getAttribute('data-f'), value: f.v.value }, id, '[data-wqp-f="' + f.getAttribute('data-f') + '"]'); return; }
    var k = f.getAttribute('data-f'), body = { action: 'qedit', id: id }; body[k] = f.v.value;
    wqpSend(btn, body, id, '[data-wqp-f="' + k + '"]');
  });
})();
