/* claim-card.js — the business card photo on the claim page (#322 C4; Jason's spec "Snap a Photo of Your Business Card";
   move 837: on both paths, Add and claiming a listing). Each [data-claim-card] box (claim.php's $cardBox) has a camera
   input (capture=environment). A photo goes through the one uploader (TvUpload, target claim_card), made 1600 px on the
   phone first; the server keeps it privately for this visit (ClaimCard) and, while reading is switched on, reads it.
     Add:   what was read fills the empty fields, each marked "Read from your card — please double-check." with the NAP tip.
     Claim: how the card compares with the listing (a match helps verify you; a difference is a quick check, never a block).
     Reading on since C4b (Jason's ruling, support #322 move 1012). Off, failed or held by a limit (the day's runs, the AI cap,
     the API balance's floor): the photo is still kept for our team; the details are typed in (never a dead end, R26).
   Take it again replaces the photo; Remove photo deletes it (listing/api/claim-start.php card_remove). */
(function () {
  var root = document.getElementById('claim');
  if (!root) return;
  var csrf = root.getAttribute('data-csrf') || '';
  // the Add form's fields for what a card says (claim.php's #cl-new)
  var ADD = { name: 'n-name', phone: 'n-phone', email: 'n-email', street: 'n-addr', town: 'n-town', state: 'n-state', website: 'n-web' };
  var WORDS = { name: 'name', phone: 'phone', street: 'street', town: 'town', email: 'email' };

  function list(a) { a = (a || []).map(function (k) { return WORDS[k] || k; }); return a.length > 1 ? a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1] : (a[0] || ''); }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function clearMarks(form) { Array.prototype.forEach.call(form.querySelectorAll('.cl-read[data-card-mark]'), function (m) { m.remove(); }); }

  /** Add: what the card says goes into the empty fields (never over what someone typed), each marked. Returns [filled, kept]. */
  function fill(box, fields) {
    var form = box.closest('form'); if (!form) return [[], []];
    clearMarks(form);
    var filled = [], kept = [];
    Object.keys(ADD).forEach(function (k) {
      var v = (fields && fields[k]) || '', el = document.getElementById(ADD[k]);
      if (!v || !el) return;
      if (el.value.trim() !== '' && el.value.trim().toLowerCase() !== v.toLowerCase() && !el.hasAttribute('data-card-filled')) { kept.push(k); return; }
      el.value = v; el.setAttribute('data-card-filled', '1');
      el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true }));
      filled.push(k);
      var m = document.createElement('span'); m.className = 'cl-read'; m.setAttribute('data-card-mark', ''); m.textContent = 'Read from your card — please double-check.';
      el.insertAdjacentElement('afterend', m);
      if (k === 'website') { var d = el.closest('details'); if (d) d.open = true; }
    });
    // town and state share one row: one mark under the town speaks for both (the state's column is too narrow at 390)
    if (filled.indexOf('town') >= 0 && filled.indexOf('state') >= 0) {
      var sm = document.querySelector('#' + ADD.state + ' + [data-card-mark]'), tm = document.querySelector('#' + ADD.town + ' + [data-card-mark]');
      if (sm) sm.remove(); if (tm) tm.textContent = 'Read from your card (town and state) — please double-check.';
    }
    return [filled, kept];
  }

  function show(box, html) {
    var out = box.querySelector('[data-card-out]'), msg = box.querySelector('[data-card-msg]');
    out.hidden = false; msg.innerHTML = html;
    var c = box.querySelector('[data-card-coming]'); if (c) c.hidden = true;
  }

  function said(box, card) {
    var add = box.getAttribute('data-mode') === 'add', st = card && card.state;
    if (st === 'read' && add) {
      var r = fill(box, card.fields);
      return '<b>Read from your card — please double-check.</b> Make sure it matches your Google or Facebook listing, so customers and search engines always see the same name, address and phone.'
        + (r[1].length ? ' We kept what you\'d typed for the ' + esc(list(r[1])) + '.' : '') + (r[0].length ? '' : ' Nothing new to fill in.');
    }
    if (st === 'read') {
      var k = card.check || {};
      if (k.result === 'match') return '<b>Your card matches this listing</b> (' + esc(list(k.same)) + '). That helps us verify you, alongside your email code.';
      if (k.result === 'differs') return '<b>Got your card.</b> Its ' + esc(list(k.differs)) + ' differ' + (k.differs.length === 1 ? 's' : '') + ' from the listing. That\'s fine: our team takes a quick look, and nothing is held up.';
      return '<b>Got your card.</b> Our team compares it with this listing, alongside your email code.';
    }
    // failed: the call failed or showed nothing (take it again), or reading waits on a limit (held: the day's runs, the cap): type it in instead (R26)
    if (st === 'failed') return '<b>' + esc((card && card.why) || 'We couldn\'t read that card.') + '</b> Type your details ' + (add ? 'below' : 'in') + ' instead: the photo is still kept for our team\'s check.' + (card && card.held ? '' : ' Or take it again in good light.');
    return add ? '<b>Got your card.</b> It\'s kept private for our team\'s quick check. Filling this in from it is coming: please type your details below.'
      : '<b>Got your card.</b> Our team compares it with this listing, alongside your email code. Nothing is held up.';
  }

  function send(box, file) {
    var img = box.querySelector('[data-card-thumb]');
    try { if (img.src) URL.revokeObjectURL(img.src); img.src = URL.createObjectURL(file); } catch (x) {}
    show(box, 'Sending your card…');
    if (!window.TvUpload) { show(box, '<b>The photo couldn\'t be sent from this page.</b> Reload it and try again, or type your details in.'); return; }
    TvUpload.send([file], { target: 'claim_card', ctx: { mode: box.getAttribute('data-mode'), entity: +box.getAttribute('data-entity') || 0 }, el: box.querySelector('label.cl-b'), shrink: 1600, ask: false, csrf: csrf })
      .then(function (r) {
        var card = r && r[0] && r[0].card;
        if (!card) throw new Error('');
        box.setAttribute('data-card-state', card.state);
        show(box, said(box, card));
      }, function (x) {
        box.setAttribute('data-card-state', 'error');
        show(box, '<b>The photo didn\'t send</b> (the reason is just above). Take it again, or type your details in instead.');
      });
  }

  function remove(box) {
    var form = box.closest('form'); if (form) clearMarks(form);
    fetch('/listing/api/claim-start.php', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'card_remove' }) })
      .then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error && d.error.message) || '');
        var img = box.querySelector('[data-card-thumb]'); try { URL.revokeObjectURL(img.src); } catch (x) {} img.removeAttribute('src');
        box.querySelector('[data-card-out]').hidden = true; box.removeAttribute('data-card-state');
        var inp = box.querySelector('[data-card-input]'); if (inp) inp.value = '';
        var c = box.querySelector('[data-card-coming]'); if (c) c.hidden = false;
        if (window.TvAsk && TvAsk.say) TvAsk.say('Photo removed. Nothing of it is kept.', { anchor: box.querySelector('label.cl-b') });
      }).catch(function (x) { show(box, '<b>The photo wasn\'t removed.</b> ' + esc((x && x.message) || 'Check your connection.') + ' Try again, or email support@traversence.com.'); });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-claim-card]'), function (box) {
    var inp = box.querySelector('[data-card-input]');
    inp.addEventListener('change', function () { var f = inp.files && inp.files[0]; if (f) { send(box, f); inp.value = ''; } });   // cleared, so the same photo can be taken again
    box.querySelector('[data-card-remove]').addEventListener('click', function () { remove(box); });
  });
})();
