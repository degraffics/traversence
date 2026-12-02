/* js/admin-releases.js — System Configuration → Releases (decisions/0145 Phase 5). The upload (through the one uploader,
 * target release_zip) and each release's buttons: each asks first where it changes the live site (data-confirm), shows
 * its spinner while it works (TvAsk.busy), then the site's notice beside it (TvAsk.say), and the release's card is drawn
 * again in place where it now stands (no reload). The page also keeps itself current: every 15 seconds while it's open,
 * each card whose release moved on (on staging, live, withdrawn) is drawn again, its notices with it, so a notice that
 * no longer applies is gone (Jason, 2026-11-18). The release pipeline's card (Pause with a reason, Resume) is drawn again the
 * same way, and with it every greyed button (Jason, 2026-12-02: the pipeline pause). */
(function () {
  var box = document.getElementById('rel');
  if (!box) return;
  var csrf = box.getAttribute('data-csrf') || '';
  var tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}

  function post(body) {
    return fetch('/admin/api/config/releases', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(window.tvSafe ? tvSafe(body) : body) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: { message: 'The server didn\'t answer clearly. Try again; still stuck? Write to support@traversence.com.' } }; }); })
      .then(function (j) { if (!j.ok) throw new Error((j.error && j.error.message) || 'Something went wrong. Try again.'); return j; });
  }
  function say(msg, el, bad) { if (window.TvAsk) TvAsk.say(msg, { anchor: el, bad: !!bad }); }
  function back(id) { setTimeout(function () { if (window.tvRelLook) tvRelLook(id); else { location.hash = id ? 'rel-' + id : ''; location.reload(); } }, 1600); }

  // the upload
  var up = box.querySelector('[data-rel-upload]'), note = box.querySelector('[data-rel-up-note]');
  if (up && window.TvUpload) {
    TvUpload.bind(up, { target: 'release_zip', ctx: { tz: tz }, el: box, done: function (res) {
      var r = (res && res[0]) || {};
      var ok = r.ok !== false && !r.error;
      var msg = (r.result && r.result.message) || r.message || (r.error && (r.error.message || r.error)) || (ok ? 'Uploaded.' : 'The upload didn\'t go through. Try again.');
      if (note) { note.hidden = false; note.textContent = msg; note.setAttribute('data-tv-status', ok ? 'ok' : 'bad'); }
      say(msg, up.closest('label') || box, !ok);
      if (ok) back((r.result && r.result.id) || r.id);
    } });
  }

  // Open on staging: the release's first page there, as the test account chosen, with the staging bar
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rel-enter]');
    if (!b || b.disabled) return;
    var id = b.getAttribute('data-rel-enter'), as = document.querySelector('[data-rel-as="' + id + '"]'), to = document.querySelector('[data-rel-to="' + id + '"]');   // the page it opens on (FRD §2C)
    TvAsk.busy(b, true);
    location.href = '/admin/api/config/releases?action=enter&id=' + encodeURIComponent(id) + '&as=' + encodeURIComponent(as ? as.value : '') + '&to=' + encodeURIComponent(to && to.value ? to.value : '/');
    setTimeout(function () { TvAsk.busy(b, false); }, 8000);
  });

  // a release's buttons
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-rel]');
    if (!btn || btn.disabled) return;
    var what = btn.getAttribute('data-rel'), id = +btn.getAttribute('data-id') || 0;
    if (what === 'pipeline') { var pw0 = document.querySelector('[data-rel-pipe-why]'); if (!pw0 || pw0.value.trim().length < 10) { say('Say why it\'s paused (a sentence) first.', pw0 || btn, true); if (pw0) pw0.focus(); return; } }   // before its yes
    if (btn.hasAttribute('data-confirm') && !TvAsk.gate(btn, btn.getAttribute('data-confirm'), { yes: btn.getAttribute('data-yes') || 'Yes', danger: btn.hasAttribute('data-danger') })) return;
    var body = { action: what, id: id, args: { tz: tz } };
    if (what === 'approve') {
      var f = document.querySelector('[data-rel-plan="' + id + '"]');
      if (f) f.querySelectorAll('input,textarea,select').forEach(function (x) { body.args[x.name] = x.value; });
    }
    if (what === 'review') {   // a part of the review given here (UI, UX, Functional), as on the staging bar
      body.args.part = btn.getAttribute('data-part'); body.args.ok = btn.getAttribute('data-ok') === '1' ? 1 : 0;
      var n = document.querySelector('[data-rel-note="' + id + ':' + body.args.part + '"]');
      body.args.text = n ? n.value : '';
      if (!body.args.ok && !body.args.text.trim()) { say('Say what needs changing first.', n || btn, true); if (n) n.focus(); return; }
    }
    if (what === 'pipeline') {   // the release pipeline paused: its reason, kept with the pause
      var pw = document.querySelector('[data-rel-pipe-why]');
      body.args.why = pw ? pw.value.trim() : '';
      if (body.args.why.length < 10) { say('Say why it\'s paused (a sentence) first.', pw || btn, true); if (pw) pw.focus(); return; }
    }
    if (what === 'pipeline_resume') body.action = 'resume';   // id 0: the pipeline's switch, as Pulse's Resume
    if (what === 'schedule') {
      var w = document.querySelector('[data-rel-when="' + id + '"]');
      if (!w || !w.value) { say('Choose the date and time first.', w || btn, true); return; }
      body.args.at = w.value;
    }
    if (what === 'settings') {
      var s = {}, form = btn.closest('[data-rel-settings]'), days = [];
      form.querySelectorAll('input').forEach(function (x) { if (x.name === 'days') { if (x.checked) days.push(x.value); } else s[x.name] = x.value; });
      s.days = days; body = { action: 'settings', settings: s };
    }
    var go = function () {
      TvAsk.busy(btn, true);
      post(body).then(function (j) { TvAsk.busy(btn, false); say(j.message || 'Done.', btn); if (what === 'pipeline') { var pw1 = document.querySelector('[data-rel-pipe-why]'); if (pw1) pw1.value = ''; } if (what !== 'settings') back(id); },
        function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
    };
    if (what === 'urgent') {
      TvAsk.ask('Why can\'t it wait? (recorded with the release)', '').then(function (why) {
        if (!why) return;
        body.args.reason = why; go();
      });
      return;
    }
    go();
  });
})();

// each release folds to one line (Jason, 2026-11-17): open while it needs him, as the page draws it; what he opens or closes
// is remembered per release until its state changes (then the page's default again); a link to #rel-N opens that one and
// goes to it
(function () {
  function key(d) { return 'tv-rel-fold:' + d.getAttribute('data-rel-fold'); }
  function fold(d) {   // also for a card drawn again by the page's own look (below): its state read when it toggles
    var st = d.getAttribute('data-rel-state') || '';
    try { var v = localStorage.getItem(key(d)); if (v) { var p = v.split(':'); if (p[0] === st) d.open = p[1] === '1'; else localStorage.removeItem(key(d)); } } catch (x) {}
    d.addEventListener('toggle', function () { if (d._tvHash || d._tvDrawn) { d._tvHash = false; d._tvDrawn = false; return; } try { localStorage.setItem(key(d), (d.getAttribute('data-rel-state') || '') + ':' + (d.open ? '1' : '0')); } catch (x) {} });
  }
  window.tvRelFold = fold;
  Array.prototype.forEach.call(document.querySelectorAll('details[data-rel-fold]'), fold);
  function toHash() {
    var m = /^#rel-(\d+)$/.exec(location.hash || ''); if (!m) return;
    var d = document.getElementById('rel-' + m[1]); if (!d || d.tagName !== 'DETAILS') return;
    if (!d.open) { d._tvHash = true; d.open = true; }   // opened by a link: not remembered as his choice
    setTimeout(function () { d.scrollIntoView({ block: 'start' }); }, 0);
  }
  toHash();
  window.addEventListener('hashchange', toHash);
})();

// the page keeps itself current (Jason, 2026-11-18: "release page needs to update to current states as releases are
// processed"; "alerts and notices need to be cleared once fixed or changed"): every 15 seconds while it's showing (and at
// once when it's shown again), the page is read again and each card whose release changed is drawn again in place, its
// notices and checks with it; a new release appears in its place at the top. A card with a field being typed in or a
// press still working waits for the next look. What's open stays open; a release whose state changed opens as the page
// would draw it. No reload, no jump.
(function () {
  var box = document.getElementById('rel');
  if (!box || !window.fetch || !window.DOMParser) return;
  var going = false;
  function sig(el) { var s = el.innerHTML, h = 0; for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0; return el.getAttribute('data-rel-state') + ':' + s.length + ':' + h; }
  function held(el) {
    var a = document.activeElement;
    if (a && el.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) return true;
    if (el.querySelector('[aria-busy="true"],.is-busy,.tv-busy')) return true;
    var typed = false;
    Array.prototype.forEach.call(el.querySelectorAll('input:not([type=checkbox]):not([type=radio]),textarea'), function (x) { if (x.value !== x.defaultValue) typed = true; });
    return typed;
  }
  function look(goTo) {
    if (going || (document.hidden && !goTo)) return;
    going = true;
    fetch(location.pathname + location.search, { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (html) {
      if (!html) return;
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var np = doc.querySelector('[data-rel-pipe]'), cp = document.querySelector('[data-rel-pipe]');   // the release pipeline's card: paused or running
      if (np && cp && np.getAttribute('data-rel-pipe') !== cp.getAttribute('data-rel-pipe') && !held(cp)) cp.parentNode.replaceChild(document.importNode(np, true), cp);
      var fresh = doc.querySelectorAll('details[data-rel-fold]');
      if (!fresh.length) return;
      var mine = document.querySelectorAll('details[data-rel-fold]');
      var anchor = mine.length ? mine[0] : null, parent = anchor ? anchor.parentNode : box.parentNode;
      Array.prototype.forEach.call(fresh, function (n) {
        var id = n.getAttribute('data-rel-fold'), cur = document.getElementById('rel-' + id), nsig = sig(n);
        if (!cur) {   // a new release: in its place, above the ones already shown
          var add = document.importNode(n, true); add._tvSig = nsig;
          parent.insertBefore(add, anchor ? anchor : box.nextSibling);
          if (window.tvRelFold) tvRelFold(add);
          return;
        }
        if (cur._tvSig === undefined && cur.getAttribute('data-rel-state') === n.getAttribute('data-rel-state')) { cur._tvSig = nsig; return; }   // the first look: as drawn
        if (cur._tvSig === nsig || held(cur)) return;
        var same = cur.getAttribute('data-rel-state') === n.getAttribute('data-rel-state'), wasOpen = cur.open;
        var nu = document.importNode(n, true); nu._tvSig = nsig;
        cur.parentNode.replaceChild(nu, cur);
        if (window.tvRelFold) tvRelFold(nu);
        if (same && nu.open !== wasOpen) { nu._tvDrawn = true; nu.open = wasOpen; }
      });
      if (window.TvTime) TvTime.paint(document);
      if (window.tvRelFilter) tvRelFilter();
      if (goTo) { var d = document.getElementById('rel-' + goTo); if (d) { if (!d.open) { d._tvDrawn = true; d.open = true; } d.scrollIntoView({ block: 'nearest' }); } }
    }).catch(function () {}).then(function () { going = false; });
  }
  window.tvRelLook = look;
  setInterval(look, 15000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) look(); });
})();

// search and the one Shown filter (Jason, 2026-11-18: "formatted like our standard table format"): rows not matching are
// hidden, a release the page draws again is filtered the same way, and the choice is kept for the next visit
(function () {
  var q = document.querySelector('[data-rel-q]'), sh = document.querySelector('[data-rel-show]'), none = document.querySelector('[data-rel-none]');
  if (!q || !sh) return;
  try { var v = localStorage.getItem('tv-rel-show'); if (v !== null) sh.value = v; } catch (x) {}
  function run() {
    var t = (q.value || '').trim().toLowerCase(), k = sh.value, n = 0;
    Array.prototype.forEach.call(document.querySelectorAll('details[data-rel-fold]'), function (d) {
      var ok = (!t || (d.getAttribute('data-rel-text') || '').indexOf(t) >= 0) && (!k || (' ' + (d.getAttribute('data-rel-kind') || '') + ' ').indexOf(' ' + k + ' ') >= 0);
      d.hidden = !ok; if (ok) n++;
    });
    if (none) none.hidden = n > 0;
  }
  window.tvRelFilter = run;
  q.addEventListener('input', run);
  sh.addEventListener('change', function () { try { localStorage.setItem('tv-rel-show', sh.value); } catch (x) {} run(); });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-rel-clear]')) { q.value = ''; sh.value = ''; try { localStorage.removeItem('tv-rel-show'); } catch (x) {} run(); } });
  run();
})();
