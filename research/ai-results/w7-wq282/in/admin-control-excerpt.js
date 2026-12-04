// EXCERPT of admin-control.js: every line mentioning cb-wq or workqueue, 12 lines of context
511-    var m = box.querySelector('.cbg-rm [role=menu]:not([hidden])'); if (m) { e.stopImmediatePropagation(); e.stopPropagation(); closeMore(); m.previousElementSibling.focus(); return; }
512-    var l = box.querySelector('.cbg-dleg:not([hidden])'); if (l) { e.stopImmediatePropagation(); e.stopPropagation(); l.hidden = true; return; }
513-    var s2 = box.querySelector('.cbg-sub:not([hidden])'); if (s2) { e.stopImmediatePropagation(); e.stopPropagation(); s2.hidden = true; }
514-  }, true);
515-  // ---- the Work queue on Development (Jason, 2026-11-24): Add a task, and each task's cycle in place: Take it, Name its
516-  // release, ✎ Edit (History kept), History, ⋯ Move to a session / Withdraw with a reason. After each press the section is
517-  // read again from the server, so its gauge, counts and rows say the state now (CLAUDE.md "words follow the state").
518-  function wqTz() { try { return Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (x) { return ''; } }
519-  function wqFilter(sec, f) {
520-    sec._f = f || 'all'; var n = 0, ul = sec.querySelector('.wq-main'), all = sec.querySelector('.wq-all');
521-    if (ul && (sec._f !== 'all' || sec._all)) ul.classList.add('wq-showall'); else if (ul) ul.classList.remove('wq-showall');
522-    if (all) all.hidden = !!(ul && ul.classList.contains('wq-showall'));
523:    sec.querySelectorAll('.wq-main .wq-it').forEach(function (li) { var on = sec._f === 'all' || li.getAttribute('data-wq-st') === sec._f || 'tk:' + li.getAttribute('data-wq-tk') === sec._f || 'stage:' + li.getAttribute('data-wq-stage') === sec._f || (sec._f.indexOf('agent:') === 0 && (' ' + (li.getAttribute('data-wq-agent') || '') + ' ').indexOf(' ' + sec._f.slice(6) + ' ') >= 0) || 'lane:' + li.getAttribute('data-wq-lane') === sec._f; li.hidden = !on; if (on) n++; });   // by state, type or stage (Piece 2)
524-    sec.querySelectorAll('.wq-main .wq-grp').forEach(function (g) {   // a group row shows while one of its rows does; a filter on Taken opens them
525-      var any = g.querySelector('.wq-it:not([hidden])'); g.hidden = !any; if (sec._f === 'taken') g.querySelector('details').open = true; });
526:    sec.querySelectorAll('[data-wq-f]').forEach(function (b) { b.setAttribute('aria-checked', String(b.getAttribute('data-wq-f') === sec._f)); });
527:    var lb = sec.querySelector('[data-wq-f="' + sec._f + '"]'), fl = sec.querySelector('[data-wq-fl]'), fn = sec.querySelector('[data-wq-fn]'), none = sec.querySelector('.wq-none');
528-    if (fl && lb) fl.textContent = lb.firstChild.textContent.trim(); if (fn) fn.textContent = String(n);
529-    if (none) none.hidden = n > 0 || !sec.querySelector('.wq-list');
530-  }
531-  function wqMenu(sec, open) {
532:    var m = sec.querySelector('.wq-fm [role=menu]'), b = sec.querySelector('[data-wq-fb]'); if (!m) return;
533-    m.hidden = !open; b.setAttribute('aria-expanded', String(open));
534-    // wholly inside the window (decisions/0058 §11, table-standard §12; the Design reviewer on R2): shifted back in from either edge
535-    m.style.transform = ''; if (open) { var r = m.getBoundingClientRect(), W = document.documentElement.clientWidth, dx = 0;
536-      if (r.right > W - 3) dx = W - 3 - r.right; if (r.left + dx < 3) dx = 3 - r.left; if (dx) m.style.transform = 'translateX(' + Math.round(dx) + 'px)'; }
537-  }
538-  function wqReload(sec, focusId) {
539-    var f = sec._f || 'all', sa = sec._all;
540-    return fetch(location.href, { credentials: 'include' }).then(function (r) { return r.text(); }).then(function (html) {
541:      var d = new DOMParser().parseFromString(html, 'text/html'), n = d.getElementById('cb-wq'); if (!n) { location.reload(); return; }
542-      sec.replaceWith(n); n.querySelectorAll('[data-tv-status]').length && window.TvAsk && TvAsk.statuses && TvAsk.statuses();
543-      if (window.TvTime) TvTime.paint(n); n._all = sa; wqFilter(n, f);
544-      wqtInit(n, sec._wqt);   // the table (#186) reads its rows again, its search and filters kept
545-      var row = focusId && n.querySelector('#wq-' + focusId); if (row) { row.scrollIntoView({ block: 'nearest' }); row.classList.add('cbg-flash'); setTimeout(function () { row.classList.remove('cbg-flash'); }, 1400); }
546-      return n;
547-    });
548-  }
549-  function wqFirst(sec, id) {   // a task just added: first in the list, marked, the list's paging kept
550-    var li = id && sec.querySelector('.wq-main > #wq-' + id), ul = sec.querySelector('.wq-main'); if (!li || !ul) return;
551:    li.removeAttribute('data-wq-more'); ul.insertBefore(li, ul.firstChild); li.classList.add('wq-new');
552:    var more = ul.children[10]; if (more && !sec._all) more.setAttribute('data-wq-more', '');
553-  }
554-  function wqSend(sec, btn, body, id) {
555-    body.tz = wqTz(); TvAsk.busy(btn, true);
556-    return post('/admin/api/config/control', body).then(function (j) {
557-      TvAsk.busy(btn, false);
558-      return wqReload(sec, j.id || id).then(function (n) { if (n && body.action === 'qadd') wqFirst(n, j.id); var at = n && ((j.id || id) && n.querySelector('#wq-' + (j.id || id) + ' .wq-st')) || n; say(j.message || 'Done.', at); });
559-    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
560-  }
561-  // the filter menu closes on any click outside it, anywhere on the page (CLAUDE.md "Everything that pops open closes")
562:  document.addEventListener('click', function (e) { if (e.target.closest('.wq-fm')) return; document.querySelectorAll('#cb-wq').forEach(function (s2) { wqMenu(s2, false); }); });
563-  box.addEventListener('click', function (e) {
564:    var sec = e.target.closest('#cb-wq'); if (!sec) return;
565-    if (!e.target.closest('.wq-fm')) wqMenu(sec, false);
566-    var t = e.target.closest('button'); if (!t || t.disabled) return;
567:    if (t.hasAttribute('data-wq-fb')) { wqMenu(sec, t.getAttribute('aria-expanded') !== 'true'); return; }
568:    if (t.hasAttribute('data-wq-f')) { wqFilter(sec, t.getAttribute('data-wq-f')); wqMenu(sec, false); sec.querySelector('[data-wq-fb]').focus(); return; }
569:    var act = t.getAttribute('data-wq'); if (!act) return;
570:    var form = sec.querySelector('[data-wq-form]'), li = t.closest('.wq-it'), id = li ? li.getAttribute('data-wq-id') : '';
571-    if (act === 'all') { sec._all = true; wqFilter(sec, sec._f); return; }
572-    if (act === 'add') { form.hidden = false; t.hidden = true; form.querySelector('select').focus(); return; }
573:    if (act === 'cancel') { var ef = t.closest('.wq-edit'); if (ef) { ef.remove(); return; } form.hidden = true; form.reset(); form.querySelector('.wq-newarea').hidden = true; var ab = sec.querySelector('[data-wq=add]'); ab.hidden = false; ab.focus(); return; }
574-    if (act === 'relback') { if (!TvAsk.gate(t, 'Roll this release back? Its files go back to what was live before it.', { yes: 'Roll back', danger: true })) return; TvAsk.busy(t, true);   // rule 2's Undo (P3-3): the Releases page's own Roll back
575-      post('/admin/api/config/releases', { action: 'back', id: +t.getAttribute('data-id') }).then(function (j) { TvAsk.busy(t, false); wqReload(sec, 0).then(function () { say(j.message || 'Rolled back.', sec.querySelector('.wq-batch') || sec); }); }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); }); return; }
576-    if (act === 'batchok') { wqSend(sec, t, { action: 'qbatch', date: t.getAttribute('data-date'), value: t.getAttribute('data-value') }, ''); return; }   // Approve the batch (P2-5)
577-    if (act === 'team') { wqSend(sec, t, { action: 'qassign', id: id, owner: t.getAttribute('data-owner') }, id); return; }   // Give it to the Team (P2-3)
578-    if (act === 'take') { wqSend(sec, t, { action: 'qassign', id: id }, id); return; }
579-    if (act === 'handoff') {   // decisions/0180 R2: one lane at a time, with a note the next lane reads
580:      var here = li.getAttribute('data-wq-lane'), lanes = [];
581:      sec.querySelectorAll('[data-wq-f^="lane:"]').forEach(function (b) { var k = b.getAttribute('data-wq-f').slice(5); if (k !== here) lanes.push([k, b.firstChild.textContent.replace(/^Lane: /, '').trim(), '']); });
582-      TvAsk.choose('Hand task #' + id + ' to which lane?', lanes, '', { yes: 'Next', note: 'One lane at a time (decisions/0180 §7): the lane it goes to takes it up with your note.' }).then(function (to) {
583-        if (!to) return; var nm = (lanes.filter(function (x) { return x[0] === to; })[0] || [to, to])[1];
584-        TvAsk.ask('Your note for ' + nm + ' (what it needs to know; it goes with the ticket)', '', { multiline: true, yes: 'Hand it off', required: 'Add a note for ' + nm + ': what it needs to know.' }).then(function (n) { if (n && n.trim()) wqSend(sec, t, { action: 'qhandoff', id: id, lane: to, note: n.trim() }, id); });
585-      });
586-      return;
587-    }
588-    if (act === 'move') { TvAsk.ask('Move task #' + id + ' to which session? (its name, as the session manager lists it)', '').then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qassign', id: id, owner: v.trim() }, id); }); return; }
589-    if (act === 'rel') { TvAsk.ask('The release that fixes task #' + id + ' (its zip\'s name, e.g. work-queue.zip). The task is done by itself once it\'s live.', '').then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qrelease', id: id, rel: v.trim() }, id); }); return; }
590-    if (act === 'withdraw') { TvAsk.ask('Why withdraw task #' + id + '? (kept with it, in its History)', '', { multiline: true, yes: 'Withdraw it' }).then(function (v) { if (v && v.trim()) wqSend(sec, t, { action: 'qwithdraw', id: id, reason: v.trim() }, id); }); return; }
591-    if (act === 'hist') {
592-      var slot = li.querySelector('.wq-slot'), open = slot.querySelector('.wq-hist');
593-      if (open) { open.remove(); t.setAttribute('aria-expanded', 'false'); return; }
594-      TvAsk.busy(t, true);
595-      post('/admin/api/config/control', { action: 'qhistory', id: id }).then(function (j) {
596-        TvAsk.busy(t, false); var d = document.createElement('div'); d.className = 'wq-hist';
597-        d.innerHTML = '<p class="wq-hh">History</p>' + (j.rows && j.rows.length ? '<ol>' + j.rows.map(function (r) { return '<li><time datetime="' + cbgEsc(r.at) + '" data-tv-time' + (r.tz ? ' data-tz="' + cbgEsc(r.tz) + '"' : '') + '>' + cbgEsc(r.at) + '</time> · ' + cbgEsc(r.what) + ' <span>(' + cbgEsc(r.who) + ')</span></li>'; }).join('') + '</ol>' : '<p>Nothing logged yet.</p>');
598-        slot.appendChild(d); t.setAttribute('aria-expanded', 'true'); if (window.TvTime) TvTime.paint(d);
599-      }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); });
600-      return;
601-    }
602-    if (act === 'edit') {   // the record someone entered: Edit in place, the old words kept in its History (CLAUDE.md "Edit or Undo")
603-      var slot2 = li.querySelector('.wq-slot'); if (slot2.querySelector('.wq-edit')) { slot2.querySelector('input').focus(); return; }
604-      var f2 = document.createElement('form'); f2.className = 'wq-form wq-edit';
605-      var sel = form.querySelector('select').cloneNode(true); sel.querySelector('option[value="area:new"]').remove(); sel.value = li.getAttribute('data-gauge');
606:      f2.innerHTML = '<button type="button" class="cb-spx wq-x" data-wq="cancel" aria-label="Close">×</button><label>Gauge or area</label>'
607-        + '<label>What needs to be done<input name="what" maxlength="400" required data-spell></label><label>Why<textarea name="why" rows="2" maxlength="400" required data-spell></textarea></label>'
608:        + '<label>Source<input name="source" maxlength="255" spellcheck="false"></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save task #' + id + '</button><button type="button" class="cbg-b cbg-o" data-wq="cancel">Cancel</button></div>';
609-      f2.querySelector('label').appendChild(sel);
610-      f2.what.value = li.getAttribute('data-what'); f2.why.value = li.getAttribute('data-why'); f2.source.value = li.getAttribute('data-source');
611-      slot2.appendChild(f2); f2.what.focus();
612-    }
613-  });
614-  box.addEventListener('change', function (e) {
615:    var s = e.target.closest('#cb-wq [data-wq-form] select'); if (!s) return;
616-    var na = s.form.querySelector('.wq-newarea'); na.hidden = s.value !== 'area:new'; if (!na.hidden) na.querySelector('input').focus();
617-  });
618-  box.addEventListener('submit', function (e) {
619:    var f = e.target.closest('#cb-wq .wq-form'); if (!f) return; e.preventDefault();
620:    var sec = f.closest('#cb-wq'), btn = f.querySelector('[type=submit]'), g = f.gauge.value;
621-    if (g === 'area:new') { var nm = (f.area.value || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); if (!nm) { say('Name the new area.', f.area, true); return; } g = 'area:' + nm.slice(0, 60); }
622-    var li = f.closest('.wq-it');
623:    var body = li ? { action: 'qedit', id: li.getAttribute('data-wq-id'), gauge: g, what: f.what.value, why: f.why.value, source: f.source.value }
624-      : { action: 'qadd', gauge: g, what: f.what.value, why: f.why.value, source: f.source.value, ticket: f.ticket ? f.ticket.value : 'work' };
625:    wqSend(sec, btn, body, li ? li.getAttribute('data-wq-id') : '');
626-  });
627-  // ---- Create new ticket, a conversation (the A-fix; decisions/0180's note of 2026-12-02 ~22:20 UTC): a Title, a Type and the
628-  // first words start it; the Project Manager answers in the thread. Its panel is read from the page (?wqdraft=<id>) as it
629-  // opens and after each step, so it says the conversation as it is; every step has its Undo there. Files and screenshots go
630-  // through the one uploader (decisions/0127). Nothing is queued until the Founder's Approve.
631-  function wiShow(sec, id) {
632:    var b = sec.querySelector('[data-wq-draft]'), form = sec.querySelector('[data-wqi-form]'), ab = sec.querySelector('[data-wqi=new]');
633-    if (!b) return Promise.resolve(null); b.setAttribute('aria-busy', 'true');
634-    return fetch(location.pathname + '?wqdraft=' + encodeURIComponent(id), { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('The draft didn\'t open (HTTP ' + r.status + '). Try again.')); }).then(function (html) {
635:      var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-wqi'); if (!d) throw new Error('The draft didn\'t open. Reload the page: it is kept under Drafts.');
636-      b.innerHTML = d.innerHTML; b.removeAttribute('aria-busy'); b.hidden = false; b.setAttribute('data-id', id); if (form) form.hidden = true; if (ab) ab.hidden = true;
637-      if (window.TvTime) TvTime.paint(b); if (window.TvAsk && TvAsk.statuses) TvAsk.statuses();
638-      var th = b.querySelector('.wqi-th'); if (th && th.lastElementChild) th.lastElementChild.scrollIntoView({ block: 'nearest' }); else b.scrollIntoView({ block: 'nearest' }); return b;
639-    });
640-  }
641:  function wiClose(sec) { var b = sec.querySelector('[data-wq-draft]'), ab = sec.querySelector('[data-wqi=new]'); if (b) { b.hidden = true; b.innerHTML = ''; } if (ab) { ab.hidden = false; ab.focus(); } }
642-  function wiStep(sec, btn, body, reload) {   // a step on a draft; Approve, Undo and Discard also read the queue again (its row, its drafts line)
643-    body.tz = wqTz(); TvAsk.busy(btn, true);
644-    return post('/admin/api/config/control', body).then(function (j) {
645-      TvAsk.busy(btn, false);
646-      var go = reload ? wqReload(sec, j.task || 0) : Promise.resolve(sec);
647-      return go.then(function (n) { n = n || sec; if (j.task) wqFirst(n, j.task); return wiShow(n, body.id).then(function (b) { say(j.message || 'Done.', b || n); }); });
648-    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
649-  }
650-  box.addEventListener('click', function (e) {
651:    var t = e.target.closest('#cb-wq [data-wqi]'); if (!t || t.disabled || t.tagName === 'INPUT') return;
652:    var sec = t.closest('#cb-wq'), act = t.getAttribute('data-wqi'), id = t.getAttribute('data-id') || (t.closest('[data-wq-draft]') || {}).getAttribute && t.closest('[data-wq-draft]').getAttribute('data-id');
653:    if (act === 'new') { var nf = sec.querySelector('[data-wqi-form]'); wiClose(sec); nf.hidden = false; t.hidden = true; nf.querySelector('[name=title]').focus(); return; }
654:    if (act === 'cancel') { var cf = sec.querySelector('[data-wqi-form]'); cf.hidden = true; cf.reset(); var nb = sec.querySelector('[data-wqi=new]'); nb.hidden = false; nb.focus(); return; }
655-    if (act === 'close') { wiClose(sec); return; }
656-    if (act === 'open') { wiShow(sec, id).catch(function (err) { say(err.message, t, true); }); return; }
657-    if (act === 'refrm') { wiStep(sec, t, { action: 'irefrm', id: id, ref: t.getAttribute('data-ref') }, false); return; }
658-    if (act === 'discard') { if (!TvAsk.gate(t, 'Discard conversation #' + id + '? Nothing is queued; Undo brings it back for a day.', { yes: 'Discard it', danger: true })) return; wiStep(sec, t, { action: 'idiscard', id: id }, true); return; }
659-    if (act === 'undo') { wiStep(sec, t, { action: 'iundo', id: id }, true); return; }
660-    if (act === 'approve') { wiStep(sec, t, { action: 'iapprove', id: id }, true); return; }
661-  });
662-  function wiFiles(sec, id, files, el) {   // files and screenshots, through the one uploader (decisions/0127), then the conversation read again
663-    if (!files.length) return Promise.resolve(null);
664-    if (!window.TvUpload) return Promise.reject(new Error('The uploader didn\'t load. Reload the page and add the files again: the conversation is kept.'));
665-    return TvUpload.send(files, { target: 'ticket_ref', ctx: { draft: +id }, el: el }).then(function (res) { var last = (res || []).filter(function (x) { return x && x.message; }).pop(); return last ? last.message : 'Added.'; });
666-  }
667-  box.addEventListener('submit', function (e) {   // start a conversation: Title, Type, the first words (and any files)
668:    var f = e.target.closest('#cb-wq [data-wqi-form]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
669:    var sec = f.closest('#cb-wq'), btn = f.querySelector('[type=submit]'), it = f.querySelector('[name=intent]:checked'), files = f.files && f.files.files ? Array.prototype.slice.call(f.files.files) : [];
670-    if (!it) { say('Choose its Type first.', f.querySelector('.wq-intent'), true); return; }
671-    TvAsk.busy(btn, true);
672-    post('/admin/api/config/control', { action: 'istart', title: f.querySelector('[name=title]').value, intent: it.value, words: f.words.value, tz: wqTz() }).then(function (j) {
673-      TvAsk.busy(btn, false); f.reset(); f.hidden = true;
674-      return wiFiles(sec, j.id, files, btn).then(function (m) { return wqReload(sec, 0); }, function (err) { say(err.message, btn, true); return wqReload(sec, 0); })
675-        .then(function (n) { n = n || sec; return wiShow(n, j.id).then(function (b) { say(j.message, b); }); });
676-    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
677-  }, true);
678-  box.addEventListener('submit', function (e) {   // a reply in the conversation: the PM drafts again and answers
679:    var f = e.target.closest('#cb-wq [data-wqi-say]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
680:    wiStep(f.closest('#cb-wq'), f.querySelector('[type=submit]'), { action: 'isay', id: f.getAttribute('data-id'), words: f.words.value }, false);
681-  }, true);
682-  box.addEventListener('submit', function (e) {   // the plan's edits, saved together
683:    var f = e.target.closest('#cb-wq [data-wqi-plan]'); if (!f) return; e.preventDefault(); e.stopImmediatePropagation();
684-    var body = { action: 'iedit', id: f.getAttribute('data-id') };
685-    ['tier', 'gauge', 'goal', 'in_scope', 'out_scope', 'needs', 'checks', 'done_when', 'adrs'].forEach(function (k) { if (f[k]) body[k] = f[k].value; });
686:    wiStep(f.closest('#cb-wq'), f.querySelector('[type=submit]'), body, false);
687-  }, true);
688-  box.addEventListener('change', function (e) {   // files or screenshots added to a conversation
689:    var inp = e.target.closest('#cb-wq [data-wqi-file]'); if (!inp || !inp.files || !inp.files.length) return;
690:    var sec = inp.closest('#cb-wq'), id = inp.getAttribute('data-id'), files = Array.prototype.slice.call(inp.files);
691-    wiFiles(sec, id, files, inp).then(function (m) { return wiShow(sec, id).then(function (b) { say(m || 'Added.', b); }); }, function (err) { say(err.message, inp, true); });
692-  });
693-  window.addEventListener('keydown', function (e) {   // Esc closes the filter's menu, then an open form
694:    if (e.key !== 'Escape') return; var sec = box.querySelector('#cb-wq'); if (!sec) return;
695:    var m = sec.querySelector('.wq-fm [role=menu]:not([hidden])'); if (m) { e.stopImmediatePropagation(); wqMenu(sec, false); sec.querySelector('[data-wq-fb]').focus(); return; }
696-    var ef = sec.querySelector('.wq-edit'); if (ef && ef.contains(document.activeElement)) { e.stopImmediatePropagation(); ef.remove(); return; }
697:    var af = sec.querySelector('[data-wq-form]:not([hidden])'); if (af && af.contains(document.activeElement)) { e.stopImmediatePropagation(); af.querySelector('[data-wq=cancel]').click(); return; }
698:    var nfx = sec.querySelector('[data-wqi-form]:not([hidden])'); if (nfx && nfx.contains(document.activeElement)) { e.stopImmediatePropagation(); nfx.querySelector('[data-wqi=cancel]').click(); return; }
699:    var dbx = sec.querySelector('[data-wq-draft]:not([hidden])'); if (dbx && dbx.contains(document.activeElement)) { e.stopImmediatePropagation(); wiClose(sec); }   // the conversation is kept
700-  }, true);
701-  // ---- the Work queue as a table (#186; design/work-queue-table revision 2, the design gate's passes, queue moves 95–99):
702-  // one search (/) and one Filters (its tags with ×, the count "N of M tickets") over the folds; each open fold reads its rows
703-  // from the server (config/wq, tv_cb_wq_list) and draws them (a card per row on a phone). A press acts through the board's
704-  // control API; the rows are read again in place, the row is marked, and the answer shows in the corner (TvAsk.say), with
705-  // Undo after an assign and Try again after a failure. Folds open or closed are kept in this browser (localStorage).
706-  var WQ_EMPTY = { needs: 'Nothing needs your ruling. Only Tier 5 decisions land here; everything else goes to its owner.',
707-    active: 'No session is working a ticket right now. Ready to run tickets wait below for one.',
708-    ready: 'Nothing is ready to run. The Project Manager moves a ticket here once its scope gate passes.',
709-    backlog: 'Nothing waits in the backlog: every open ticket is with a session or ready to run.',
710-    done: 'Nothing was closed this week yet.' };
711-  var WQ_MENU = [['assign', 'Assign to a role…'], ['take', 'Take it myself'], ['move', 'Move to a session…'], ['request', 'Request session'], ['rel', 'Name its release…'], ['page', 'Open its page'], ['hist', 'History'], ['handoff', 'Hand off to another lane…'], ['withdraw', 'Withdraw, with a reason…']];
--
713-    return fetch('/admin/api/config/wq?' + Object.keys(q).filter(function (k) { return q[k] !== '' && q[k] != null; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&'), { credentials: 'include', headers: { Accept: 'application/json' } })
714-      .then(function (r) { return r.json().catch(function () { return { ok: false, error: { message: 'The server didn\'t answer clearly.' } }; }); })
715-      .then(function (j) { if (!j.ok) throw new Error((j.error && j.error.message) || 'The rows didn\'t load.'); return j; });
716-  }
717-  function wqJ(sec, a) { var w = sec.querySelector('.wq-secs'); try { return JSON.parse((w && w.getAttribute(a)) || 'null'); } catch (x) { return null; } }
718-  function wqStore(v) { try { if (v === undefined) return JSON.parse(localStorage.getItem('tv-wq-open') || 'null'); localStorage.setItem('tv-wq-open', JSON.stringify(v)); } catch (x) { return null; } }
719-  function wqtQ(sec, more) { var s = sec._wqt, q = { action: 'list', per: 25 }; if (s.q) q.q = s.q; Object.keys(s.f).forEach(function (k) { if (s.f[k]) q[k] = s.f[k]; }); return Object.assign(q, more || {}); }
720-  function wqAge(iso) { try { return window.TvTime && TvTime.fmt ? TvTime.fmt(iso) : new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' }); } catch (x) { return iso; } }
721-  function wqtRow(sec, key, r, first) {
722-    var E = cbgEsc, off = r._off || {}, ses = r.sess, ro = r.role || {};
723-    var pill = '<span class="wq-pill" title="' + E(ro.name) + '"><span class="wq-av" aria-hidden="true">' + E(ro.ini) + '</span>' + E(ro.name) + (ro.pm ? ' <span class="wq-pm">· PM</span>' : '') + '</span>';
724-    var age = '<span class="wq-age" title="' + E(wqAge(r.at)) + '">' + E(r.age) + '</span>';
725:    var menu = WQ_MENU.map(function (m) { var o = off[m[0]]; return '<button type="button" role="menuitem" data-wqt-act="' + m[0] + '"' + (o ? ' disabled' : '') + '>' + E(m[1]) + (o ? '<small>' + E(o) + '</small>' : '') + '</button>'; }).join('');
726-    var nx = r.next || {};
727:    return '<tr data-wqt-id="' + r.id + '">'
728-      + '<td class="wq-c-st"><span class="wq-st ' + E((r.status || {}).tone) + '"><i aria-hidden="true"></i>' + E((r.status || {}).word) + '</span> <span class="wq-id wq-id-p">#' + r.id + '</span></td>'
729-      + '<td class="wq-c-id"><span class="wq-id">#' + r.id + '</span></td>'
730:      + '<td class="wq-c-t"><button type="button" class="wq-tt" data-wqt-open="' + r.id + '">' + E(r.title) + '</button>' + (r.sub ? '<span class="wq-sub" title="' + E(r.sub) + '">' + E(r.sub) + '</span>' : '')
731-      + (ses ? '<span class="wq-ss">' + E(ses.who) + (ses.id ? ' · <a href="' + E(ses.href) + '" target="_blank" rel="noopener" title="Open ' + E(ses.id) + '">' + E(ses.id.slice(0, 14)) + '…</a>' : '') + '</span>' : '') + '</td>'
732-      + '<td class="wq-c-sg"><span class="wq-stg">' + E(r.stage) + '</span></td>'
733-      + '<td class="wq-c-ro">' + pill + '<span class="wq-cm">' + E(r.stage) + ' · ' + E(r.area) + ' ·\u00a0' + age + '</span></td>'   // "· <age>" kept together on a phone (#201's review)
734-      + '<td class="wq-c-ar"><span class="wq-ar">' + E(r.area) + '</span></td>'
735-      + '<td class="wq-c-ag r">' + age + '</td>'
736:      + '<td class="wq-c-act wq-act"><button type="button" class="wq-b1' + (first && key === 'needs' ? ' fill' : '') + '" data-wqt-act="' + E(nx.act) + '">' + E(nx.label) + '</button>'
737:      + '<span class="wq-mw"><button type="button" class="wq-ic" data-wqt-more aria-haspopup="menu" aria-expanded="false" aria-label="More for #' + r.id + '" title="More">⋯</button><span class="wq-mm" role="menu" hidden>' + menu + '</span></span></td></tr>';
738-  }
739-  function wqtLoad(sec, key, more) {
740:    var d = sec.querySelector('details.wq-sec[data-wq-sec="' + key + '"]'); if (!d) return Promise.resolve();
741:    var slot = d.querySelector('[data-wq-rows]'), st = sec._wqt.sec[key] || (sec._wqt.sec[key] = { page: 0, rows: [] });
742-    if (!more) { st.page = 0; slot.setAttribute('aria-busy', 'true'); }
743-    return wqGet(wqtQ(sec, { sec: key, page: more ? st.page + 1 : 0 })).then(function (j) {
744-      if (more) { st.page++; st.rows = st.rows.concat(j.rows || []); } else st.rows = j.rows || [];
745-      st.total = j.total || 0; slot.removeAttribute('aria-busy');
746-      if (!st.rows.length) {
747-        var filtered = sec._wqt.q || Object.keys(sec._wqt.f).some(function (k) { return sec._wqt.f[k]; });
748:        slot.innerHTML = '<p class="wq-empty">' + cbgEsc(filtered ? 'Nothing here matches the search or the filters.' : WQ_EMPTY[key]) + (filtered ? ' <button type="button" class="wq-b1" data-wqt-clear>Clear them</button>' : '') + '</p>';
749-        return;
750-      }
751:      var cols = ['Status', 'ID', 'Title', 'Stage', 'Assigned role', 'Area', d.getAttribute('data-wq-age') || 'Age', 'Next action'];
752-      slot.innerHTML = '<table class="wq-t' + (key === 'ready' ? ' compact' : '') + '"><thead><tr>' + cols.map(function (c, i) { return '<th' + (i >= 6 ? ' class="r"' : '') + ' scope="col">' + cbgEsc(c) + '</th>'; }).join('') + '</tr></thead><tbody>'
753-        + st.rows.map(function (r, i) { return wqtRow(sec, key, r, i === 0); }).join('') + '</tbody></table>'
754:        + (st.rows.length < st.total ? '<button type="button" class="wq-more" data-wqt-more-rows>Show ' + Math.min(25, st.total - st.rows.length) + ' more (' + st.rows.length + ' of ' + st.total + ' shown)</button>' : '');
755:    }).catch(function (x) { slot.removeAttribute('aria-busy'); slot.innerHTML = '<p class="wq-empty">' + cbgEsc(x.message || 'The rows didn\'t load.') + ' <button type="button" class="wq-b1" data-wqt-retry>Try again</button></p>'; });
756-  }
757-  function wqtCounts(sec) {
758-    return wqGet(wqtQ(sec, { sec: 'counts' })).then(function (j) {
759-      var c = j.counts || {}; sec._wqt.counts = c;
760:      Object.keys(c).forEach(function (k) { var n = sec.querySelector('[data-wq-sn="' + k + '"]'); if (n) n.textContent = String(c[k]); });
761:      var cn = sec.querySelector('[data-wq-cnt]'); if (cn) cn.textContent = (c._match || 0) + ' of ' + (c._total || 0) + ' tickets';
762-      wqtFilters(sec);
763-    }).catch(function () {});
764-  }
765-  function wqtRefresh(sec, id) {
766:    var open = [].slice.call(sec.querySelectorAll('details.wq-sec[open]')).map(function (d) { return wqtLoad(sec, d.getAttribute('data-wq-sec')); });
767-    return Promise.all(open.concat([wqtCounts(sec)])).then(function () {
768:      var tr = id && sec.querySelector('tr[data-wqt-id="' + id + '"]'); if (!tr) return;
769-      tr.classList.add('cbg-flash'); try { tr.scrollIntoView({ block: 'nearest' }); } catch (x) {}
770-      setTimeout(function () { tr.classList.remove('cbg-flash'); }, 1600);
771-    });
772-  }
773-  function wqtFilters(sec) {   // the Filters menu (one value per group, each with its count) and its tags with ×
774:    var F = wqJ(sec, 'data-wq-filters') || [], s = sec._wqt, c = s.counts || {}, fl = sec.querySelector('[data-wq-flist]'), tags = sec.querySelector('[data-wq-tags]'), n = 0, th = '';
775-    if (fl) fl.innerHTML = F.map(function (g) { return '<fieldset><legend>' + cbgEsc(g[1]) + '</legend>' + g[2].map(function (o) {
776:      return '<button type="button" data-wqt-f="' + cbgEsc(g[0]) + '" data-v="' + cbgEsc(o[0]) + '" aria-pressed="' + (s.f[g[0]] === o[0]) + '">' + cbgEsc(o[1]) + '<i>' + (c[g[0] + ':' + o[0]] != null ? c[g[0] + ':' + o[0]] : '') + '</i></button>'; }).join('') + '</fieldset>'; }).join('');
777-    F.forEach(function (g) { var v = s.f[g[0]]; if (!v) return; n++; var o = g[2].filter(function (x) { return x[0] === v; })[0];
778:      th += '<span class="wq-tag">' + cbgEsc(g[1] + ': ' + (o ? o[1] : v)) + '<button type="button" data-wqt-untag="' + cbgEsc(g[0]) + '" aria-label="Remove the ' + cbgEsc(g[1]) + ' filter" title="Remove">×</button></span>'; });
779:    if (s.q) th = '<span class="wq-tag">' + cbgEsc('Search: ' + s.q) + '<button type="button" data-wqt-untag="q" aria-label="Clear the search" title="Clear">×</button></span>' + th;
780-    if (tags) tags.innerHTML = th;
781:    var b = sec.querySelector('[data-wq-fcount]'); if (b) { b.textContent = String(n); b.hidden = !n; }
782-  }
783-  function wqtInit(sec, keep) {
784-    if (!sec || !sec.querySelector('.wq-secs') || sec._wqt) return;
785-    sec._wqt = keep ? { q: keep.q, f: keep.f, sec: {} } : { q: '', f: {}, sec: {} };
786-    var saved = wqStore();
787:    if (saved) sec.querySelectorAll('details.wq-sec').forEach(function (d) { var k = d.getAttribute('data-wq-sec'); if (k in saved) d.open = !!saved[k]; });
788:    var qi = sec.querySelector('[data-wq-q]'); if (qi) qi.value = sec._wqt.q || '';
789-    sec.querySelectorAll('details.wq-sec').forEach(function (d) {
790:      d.addEventListener('toggle', function () { var o = wqStore() || {}; o[d.getAttribute('data-wq-sec')] = d.open; wqStore(o); if (d.open) wqtLoad(sec, d.getAttribute('data-wq-sec')); });
791-    });
792-    wqtFilters(sec); wqtRefresh(sec);
793-  }
794-  function wqtSay(sec, msg, bad, label, fn) {   // the answer in the corner (TvAsk.say, R24), with Undo or Try again
795:    var at = sec.querySelector('[data-wq-ta]'), b = TvAsk.say(msg, { anchor: at, bad: !!bad });
796-    if (b && label) { var u = document.createElement('button'); u.type = 'button'; u.className = 'wq-tu'; u.textContent = label; u.addEventListener('click', function () { b.remove(); fn(); }); b.appendChild(u); }
797-    if (b && !bad) setTimeout(function () { if (b.isConnected) b.remove(); }, 8000);
798-    return b;
799-  }
800-  function wqtRowOf(sec, id) { var r = null; Object.keys(sec._wqt.sec).forEach(function (k) { (sec._wqt.sec[k].rows || []).forEach(function (x) { if (String(x.id) === String(id)) r = x; }); }); return r; }
801-  function wqtDo(sec, btn, body, id, ok) {   // a press: the control API, the rows read again in place, the answer in the corner
802-    body.tz = wqTz(); if (btn) TvAsk.busy(btn, true);
803-    return post('/admin/api/config/control', body).then(function (j) {
804-      if (btn) TvAsk.busy(btn, false);
805-      return wqtRefresh(sec, id).then(function () { if (ok) ok(j); else wqtSay(sec, j.message || 'Done.'); });
806-    }, function (err) { if (btn) TvAsk.busy(btn, false); wqtSay(sec, '#' + id + ' didn\'t change: ' + err.message + ' Nothing changed on the row.', true, 'Try again', function () { wqtDo(sec, null, body, id, ok); }); });
807-  }
--
810-      body.tz = wqTz();
811-      post('/admin/api/config/control', body).then(function (j) {
812-        wqtRefresh(sec, id).then(function () { wqtSay(sec, '#' + id + ' assigned to ' + role + '. The row is updated.', false, 'Undo', function () {
813-          post('/admin/api/config/wq', { action: 'act', id: id, act: 'unassign', input: { was: was, now: owner } }).then(function (k) { wqtRefresh(sec, id).then(function () { wqtSay(sec, k.message || 'Undone.'); }); },
814-            function (err) { wqtSay(sec, err.message, true); }); }); });
815-      }, function (err) { wqtSay(sec, '#' + id + ' wasn\'t assigned: ' + (err.message || 'the site didn\'t answer') + ' Nothing changed on the row.', true, 'Try again', tryIt); });
816-    };
817-    tryIt();
818-  }
819-  function wqAmClose(sec) { var m = sec.querySelector('.wq-am'); if (m && !m.hidden) { m.hidden = true; if (m._from) { m._from.setAttribute('aria-expanded', 'false'); try { m._from.focus(); } catch (x) {} } } }
820-  function wqAmOpen(sec, btn, r) {
821-    var m = sec.querySelector('.wq-am'); if (!m || !r) return;
822:    var areas = wqJ(sec, 'data-wq-areas') || {}, roles = wqJ(sec, 'data-wq-roles') || [], a = areas[r.areaKey] || ['', []], sug = (a[1] || []).slice(0, 4), cur = (r.role || {}).name;
823-    if (cur && sug.indexOf(cur) < 0 && cur !== 'Founder') sug = [cur].concat(sug).slice(0, 4);
824-    var why = {}; roles.forEach(function (x) { why[x[0]] = x[1]; });
825:    var b = function (n) { var w = why[n] || ''; return '<button type="button" data-wq-role="' + cbgEsc(n) + '"' + (n === cur ? ' class="hi"' : '') + (w ? ' disabled' : '') + ' title="' + cbgEsc(n) + '"><span class="wq-pill"><span class="wq-av" aria-hidden="true">' + cbgEsc(wqIni(n)) + '</span>' + cbgEsc(n) + '</span>'
826-      + (n === cur ? '<small>current</small>' : n === 'Project Manager' ? '<small>on every ticket</small>' : '') + '</button>' + (w ? '<span class="why">' + cbgEsc(w) + '</span>' : ''); };
827:    m.querySelector('[data-wq-amt]').textContent = 'Assign #' + r.id;
828:    m.querySelector('[data-wq-ama]').textContent = a[0] || r.area || 'this ticket';
829:    m.querySelector('[data-wq-amsug]').innerHTML = sug.map(b).join('');
830:    var all = m.querySelector('[data-wq-amall]'); all.innerHTML = roles.map(function (x) { return x[0]; }).filter(function (n) { return sug.indexOf(n) < 0; }).map(b).join(''); all.hidden = true;
831:    m.querySelector('[data-wq-amq]').value = ''; m.querySelector('[data-wq-amshow]').hidden = false;
832-    m._r = r; m._from = btn; m.hidden = false; btn.setAttribute('aria-expanded', 'true');
833-    if (document.documentElement.clientWidth >= 768) {   // under its button, wholly inside the window (0058 §11); a sheet from the bottom on a phone
834-      var s = sec.getBoundingClientRect(), rb = btn.getBoundingClientRect(), W = document.documentElement.clientWidth, w = m.offsetWidth || 300;
835-      m.style.left = Math.round(Math.min(Math.max(3 - s.left, rb.right - s.left - w), W - 3 - w - s.left)) + 'px'; m.style.top = Math.round(rb.bottom - s.top + 6) + 'px';
836-    } else { m.style.left = ''; m.style.top = ''; }
837:    var f = m.querySelector('[data-wq-amsug] button:not([disabled])'); if (f) f.focus();
838-  }
839-  function wqIni(n) { var w = String(n).split(/[\s,&\/]+/).filter(function (x) { return x && !/^(and|of|the)$/i.test(x); }); return (w.length === 1 ? w[0].slice(0, 2) : w[0].charAt(0) + w[1].charAt(0)).toUpperCase(); }
840-  function wqtAct(sec, key, id, btn) {   // one press, from the row's button or its ⋯
841-    var r = wqtRowOf(sec, id) || { id: id, role: {}, areaKey: 'engineering' };
842-    if (key === 'assign') { wqAmOpen(sec, btn, r); return; }
843-    if (key === 'take') { wqtDo(sec, btn, { action: 'qassign', id: id }, id); return; }
844-    if (key === 'request') { TvAsk.busy(btn, true); post('/admin/api/config/wq', { action: 'act', id: id, act: 'request', input: {} }).then(function (j) { TvAsk.busy(btn, false); wqtRefresh(sec, id).then(function () { wqtSay(sec, j.message || 'Requested.'); }); },
845-      function (err) { TvAsk.busy(btn, false); wqtSay(sec, err.message, true, 'Try again', function () { wqtAct(sec, 'request', id, btn); }); }); return; }
846-    if (key === 'rel') { TvAsk.ask('The release that fixes task #' + id + ' (its zip\'s name, e.g. work-queue.zip). The task is done by itself once it\'s live.', '').then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qrelease', id: id, rel: v.trim() }, id); }); return; }
847-    if (key === 'move') { TvAsk.ask('Move task #' + id + ' to which session? (its name, as the session manager lists it)', '').then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qassign', id: id, owner: v.trim() }, id); }); return; }
848-    if (key === 'withdraw') { TvAsk.ask('Why withdraw task #' + id + '? (kept with it, in its History)', '', { multiline: true, yes: 'Withdraw it' }).then(function (v) { if (v && v.trim()) wqtDo(sec, btn, { action: 'qwithdraw', id: id, reason: v.trim() }, id); }); return; }
849-    if (key === 'handoff') {
850:      var lanes = (wqJ(sec, 'data-wq-lanes') || []).map(function (l) { return [l[0], l[1], '']; });
851-      TvAsk.choose('Hand task #' + id + ' to which lane?', lanes, '', { yes: 'Next', note: 'One lane at a time (decisions/0180 §7): the lane it goes to takes it up with your note.' }).then(function (to) {
852-        if (!to) return; var nm = (lanes.filter(function (x) { return x[0] === to; })[0] || [to, to])[1];
853-        TvAsk.ask('Your note for ' + nm + ' (what it needs to know; it goes with the ticket)', '', { multiline: true, yes: 'Hand it off', required: 'Add a note for ' + nm + ': what it needs to know.' }).then(function (n) { if (n && n.trim()) wqtDo(sec, btn, { action: 'qhandoff', id: id, lane: to, note: n.trim() }, id); });
854-      });
855-      return;
856-    }
857-    // its page beside the queue (Decide, Open, History): ✎ on each field there, its History at the foot
858-    if (!document.getElementById('cb-sp-wq')) return;
859:    spOpen('cb-sp-wq', btn); wqpLoad(String(id)).then(function () { if (key === 'hist') { var h = document.querySelector('#cb-sp-wq [data-wqp="hist"]'); if (h) h.click(); } });
860-  }
861-  function wqtMenus(sec, except) { sec.querySelectorAll('.wq-mm:not([hidden])').forEach(function (m) { if (m !== except) { m.hidden = true; m.previousSibling.setAttribute('aria-expanded', 'false'); } }); }
862:  function wqtFl(sec, open) { var l = sec.querySelector('[data-wq-flist]'), b = sec.querySelector('[data-wq-flt]'); if (!l) return; l.hidden = !open; b.setAttribute('aria-expanded', String(open)); }
863-  document.addEventListener('click', function (e) {
864:    var sec = e.target.closest('#cb-wq'); if (!sec || !sec._wqt) { document.querySelectorAll('#cb-wq').forEach(function (s) { if (s._wqt) { wqtMenus(s); wqtFl(s, false); var m = s.querySelector('.wq-am'); if (m && !m.hidden) wqAmClose(s); } }); return; }
865-    var t = e.target;
866-    if (!t.closest('.wq-mw')) wqtMenus(sec);
867-    if (!t.closest('.wq-fw')) wqtFl(sec, false);
868-    var am = sec.querySelector('.wq-am');
869-    if (am && !am.hidden && !am.contains(t) && !(am._from && am._from.contains(t))) wqAmClose(sec);
870-    var b = t.closest('button'); if (!b || b.disabled) return;
871:    if (b.hasAttribute('data-wq-flt')) { wqtFl(sec, b.getAttribute('aria-expanded') !== 'true'); return; }
872:    if (b.hasAttribute('data-wqt-f')) { var g = b.getAttribute('data-wqt-f'), v = b.getAttribute('data-v'); sec._wqt.f[g] = sec._wqt.f[g] === v ? '' : v; wqtFilters(sec); wqtRefresh(sec); return; }
873:    if (b.hasAttribute('data-wqt-untag')) { var k = b.getAttribute('data-wqt-untag'); if (k === 'q') { sec._wqt.q = ''; var qi = sec.querySelector('[data-wq-q]'); if (qi) qi.value = ''; } else sec._wqt.f[k] = ''; wqtFilters(sec); wqtRefresh(sec); return; }
874:    if (b.hasAttribute('data-wqt-clear')) { sec._wqt.q = ''; sec._wqt.f = {}; var q2 = sec.querySelector('[data-wq-q]'); if (q2) q2.value = ''; wqtFilters(sec); wqtRefresh(sec); return; }
875:    if (b.hasAttribute('data-wqt-retry')) { wqtRefresh(sec); return; }
876:    if (b.hasAttribute('data-wqt-more-rows')) { var d = b.closest('details.wq-sec'); TvAsk.busy(b, true); wqtLoad(sec, d.getAttribute('data-wq-sec'), true); return; }
877:    if (b.hasAttribute('data-wqt-more')) { var mm = b.nextSibling, was = !mm.hidden; wqtMenus(sec, mm); mm.hidden = was; b.setAttribute('aria-expanded', String(!was));
878-      if (!was) { mm.classList.remove('up'); var mb = mm.getBoundingClientRect(); if (mb.bottom > window.innerHeight - 8 && b.getBoundingClientRect().top - mb.height > 8) mm.classList.add('up'); } return; }
879:    if (b.hasAttribute('data-wqt-act')) { var tr = b.closest('tr[data-wqt-id]'); if (!tr) return; e.preventDefault(); wqtMenus(sec); var from = b.closest('.wq-mm') ? b.closest('.wq-mw').firstChild : b; wqtAct(sec, b.getAttribute('data-wqt-act'), +tr.getAttribute('data-wqt-id'), from); return; }
880:    if (b.hasAttribute('data-wqt-open')) { e.preventDefault(); spOpen('cb-sp-wq', b); wqpLoad(b.getAttribute('data-wqt-open')); return; }
881-    if (am && am.contains(b)) {
882-      if (b.classList.contains('wq-amx')) { wqAmClose(sec); return; }
883:      if (b.hasAttribute('data-wq-amshow')) { am.querySelector('[data-wq-amall]').hidden = false; b.hidden = true; return; }
884-      var r = am._r; if (!r) return;
885:      if (b.hasAttribute('data-wq-amme')) { wqAmClose(sec); wqtDo(sec, null, { action: 'qassign', id: r.id }, r.id); return; }
886:      if (b.hasAttribute('data-wq-amsess')) { wqAmClose(sec); wqtAct(sec, 'move', r.id, am._from); return; }
887:      if (b.hasAttribute('data-wq-role')) { var role = b.getAttribute('data-wq-role'); wqAmClose(sec); if (role === (r.role || {}).name && r.owner === 'system · ' + role) { wqtSay(sec, '#' + r.id + ' is already with ' + role + '.'); return; } wqtAssign(sec, r.id, role, r.owner || ''); }
888-    }
889-  });
890-  document.addEventListener('input', function (e) {
891:    var q = e.target.closest('#cb-wq [data-wq-q]');
892:    if (q) { var sec = q.closest('#cb-wq'); clearTimeout(sec._wqtT); sec._wqtT = setTimeout(function () { sec._wqt.q = q.value.trim(); wqtFilters(sec); wqtRefresh(sec); }, 300); return; }
893:    var aq = e.target.closest('#cb-wq [data-wq-amq]'); if (!aq) return;
894:    var m = aq.closest('.wq-am'), v = aq.value.trim().toLowerCase(), all = m.querySelector('[data-wq-amall]');
895:    all.hidden = false; m.querySelector('[data-wq-amshow]').hidden = true;
896:    m.querySelectorAll('[data-wq-role]').forEach(function (x) { var hide = v !== '' && x.getAttribute('data-wq-role').toLowerCase().indexOf(v) < 0; x.hidden = hide; var w = x.nextSibling; if (w && w.classList && w.classList.contains('why')) w.hidden = hide; });
897-  });
898-  document.addEventListener('keydown', function (e) {
899:    var sec = document.getElementById('cb-wq'); if (!sec || !sec._wqt) return;
900-    if (e.key === 'Escape') {
901-      var m = sec.querySelector('.wq-am'); if (m && !m.hidden) { e.stopImmediatePropagation(); wqAmClose(sec); return; }
902:      var fl = sec.querySelector('[data-wq-flist]:not([hidden])'); if (fl) { e.stopImmediatePropagation(); wqtFl(sec, false); sec.querySelector('[data-wq-flt]').focus(); return; }
903-      var mm = sec.querySelector('.wq-mm:not([hidden])'); if (mm) { e.stopImmediatePropagation(); wqtMenus(sec); mm.previousSibling.focus(); return; }
904-      return;
905-    }
906-    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
907-    var t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
908-    if (!sec.getClientRects().length) return;   // the queue isn't on screen (another tab of the board)
909:    var qi = sec.querySelector('[data-wq-q]'); if (!qi) return; e.preventDefault(); qi.focus(); try { qi.select(); } catch (x) {}
910-  }, true);
911:  wqtInit(document.getElementById('cb-wq'));
912-
913-  // ---- a Work queue task's page, in the side panel (Jason, 2026-11-24: "Each task must open and allow me to scope and set
914-  // priorities and work that needs to be done"): its scope, priority and steps, each ✎ Edit with its History; after each
915-  // press the page and the queue are read again, so both say the state now
916-  function wqpLoad(id, focusSel) {
917-    var p = document.getElementById('cb-sp-wq'), body = p && p.querySelector('.wqp-body'); if (!body) return Promise.resolve();
918-    body.setAttribute('aria-busy', 'true');
919-    return fetch(location.pathname + '?wqtask=' + encodeURIComponent(id), { credentials: 'include' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('HTTP ' + r.status)); }).then(function (html) {
920:      var d = new DOMParser().parseFromString(html, 'text/html').getElementById('cb-wqp'); if (!d) throw new Error('no page in the answer');
921-      body.innerHTML = d.innerHTML; body.removeAttribute('aria-busy'); if (window.TvTime) TvTime.paint(body);
922-      if (window.TvAsk && TvAsk.statuses) TvAsk.statuses(body);   // its status lines drawn as the site draws them (the fence's line, P3-6)
923-      var f = focusSel && body.querySelector(focusSel); if (f) f.focus();
924-    }).catch(function (err) { body.removeAttribute('aria-busy');
925:      body.innerHTML = '<p data-tv-status="bad" data-tv-label="Couldn\'t open the task:">' + cbgEsc(err.message || err) + ' <button type="button" class="ak-b cb-xs" data-wqp="retry" data-id="' + cbgEsc(id) + '">Try again</button></p>'; });
926-  }
927-  function wqpFind(f, id) {
928-    var ul = f.querySelector('.wqp-ares'); f._n = (f._n || 0) + 1; var n = f._n;
929-    post('/admin/api/config/control', { action: 'qadrfind', id: id, q: f.q.value }).then(function (j) {
930-      if (n !== f._n) return;   // a newer search answered first
931:      ul.innerHTML = (j.rows || []).length ? j.rows.map(function (r) { return '<li><button type="button" data-wqp="adrpick" data-adr="' + cbgEsc(r.adr) + '"' + (r.have ? ' disabled title="Already attached"' : '') + '><b>' + cbgEsc(r.adr) + '</b> · ' + cbgEsc(r.title) + (r.status ? ' <small>' + cbgEsc(r.status) + '</small>' : '') + (r.have ? ' <small>(attached)</small>' : '') + '</button></li>'; }).join('')
932-        : '<li class="wqp-none">No decision matches. Try its number, or another word from its title.</li>';
933-    }, function (err) { ul.innerHTML = '<li class="wqp-none">' + cbgEsc(err.message) + '</li>'; });
934-  }
935:  box.addEventListener('input', function (e) { var f = e.target.closest('#cb-sp-wq [data-wqp-aform]'); if (!f) return; clearTimeout(f._t); f._t = setTimeout(function () { wqpFind(f, f.closest('.wqp').getAttribute('data-wqp-id')); }, 220); });
936-  function wqpSend(btn, body, id, at) {
937-    body.tz = wqTz(); TvAsk.busy(btn, true);
938-    return post('/admin/api/config/control', body).then(function (j) {
939-      TvAsk.busy(btn, false);
940:      var sec = box.querySelector('#cb-wq'); if (sec) wqReload(sec, '');
941-      return wqpLoad(id).then(function () { var p = document.getElementById('cb-sp-wq'); say(j.message || 'Saved.', (at && p.querySelector(at)) || p.querySelector('.wqp-st')); });
942-    }, function (err) { TvAsk.busy(btn, false); say(err.message, btn, true); });
943-  }
944-  box.addEventListener('click', function (e) {
945-    var t = e.target.closest('button'); if (!t || t.disabled) return;
946:    if (t.getAttribute('data-wq') === 'page') {   // a row's name: its page in the side panel
947:      e.preventDefault(); var id = t.closest('.wq-it').getAttribute('data-wq-id'), p = document.getElementById('cb-sp-wq'); if (!p) return;
948-      p.querySelector('.wqp-body').innerHTML = '<p class="ak-note">Task #' + cbgEsc(id) + ': its scope, priority and steps are loading…</p>';
949-      spOpen('cb-sp-wq', t); wqpLoad(id); return;
950-    }
951:    var act = t.getAttribute('data-wqp'); if (!act || !t.closest('#cb-sp-wq')) return;
952-    e.preventDefault();
953:    var pg = t.closest('.wqp'), id = act === 'retry' ? t.getAttribute('data-id') : pg && pg.getAttribute('data-wqp-id');
954-    if (act === 'retry') { wqpLoad(id); return; }
955-    if (act === 'take') { wqpSend(t, { action: 'qassign', id: id }, id, '.wqp-st'); return; }
956-    if (act === 'rel') {   // its release, named in place (a dialog would open behind the panel)
957-      var stl = t.closest('.wqp-st'); if (stl.nextElementSibling && stl.nextElementSibling.classList.contains('wqp-rf')) { stl.nextElementSibling.querySelector('input').focus(); return; }
958-      var rf = document.createElement('form'); rf.className = 'wq-form wqp-ef wqp-rf';
959:      rf.innerHTML = '<label>The release that fixes it (its zip\'s name; the task is done by itself once it\'s live)<input name="rel" maxlength="120" required spellcheck="false" placeholder="e.g. work-queue.zip"></label><div class="cbg-acts"><button type="submit" class="cbg-b">Name its release</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
960-      stl.insertAdjacentElement('afterend', rf); rf.rel.focus(); return;
961-    }
962-    // Piece 2 (handoffs/piece2-team.md §4.2, §8): a stage move through its gate, or back with a reason; No decision applies; a
963-    // brief's choice fields; Send to the Founder; the Founder's answer (A, B, or in their words), each in place, never a pop-up
964-    if (act === 'move') { wqpSend(t, { action: 'qmove', id: id, to: t.getAttribute('data-to') }, id, '.wqp-gate'); return; }
965-    if (act === 'send') { wqpSend(t, { action: 'qsend', id: id }, id, '.wqp-strip'); return; }
966-    if (act === 'noadr') { wqpSend(t, { action: 'qnoadr', id: id }, id, '.wqp-adrs'); return; }
967-    if (act === 'flag') { wqpSend(t, { action: 'qflag', id: id, value: t.getAttribute('data-v') }, id, '.wqp-strip'); return; }   // P2-4: a person checks words that suggest Tier 3
968-    if (act === 'runundo' || act === 'runaccept' || act === 'rundismiss') { var rl = t.closest('.wqp-run'); wqpSend(t, { action: 'q' + act, id: id, rid: rl.getAttribute('data-rid') }, id, '[data-rid="' + rl.getAttribute('data-rid') + '"]'); return; }   // the Team's runs (P2-3)
969-    if (act === 'ans') { wqpSend(t, { action: 'qanswer', id: id, ans: t.getAttribute('data-a') }, id, '.wqp-strip'); return; }
970-    if (act === 'back' || act === 'bchoose' || act === 'answords') {
971-      var host = t.closest('.wqp-gate, dd, .wqp-ans'), nx = host.nextElementSibling; if (nx && nx.classList.contains('wqp-xf')) { (nx.querySelector('select, textarea')).focus(); return; }
972-      var xf = document.createElement('form'); xf.className = 'wq-form wqp-ef wqp-xf'; xf.setAttribute('data-x', act);
973-      if (act === 'back') xf.innerHTML = '<label>Back to<select name="to">' + JSON.parse(t.getAttribute('data-stages')).map(function (o) { return '<option value="' + cbgEsc(o[0]) + '">' + cbgEsc(o[1]) + '</option>'; }).reverse().join('') + '</select></label>'
974:        + '<label>Why (kept in its History)<textarea name="why" rows="2" maxlength="400" required data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Move it back</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
975-      else if (act === 'bchoose') { xf.setAttribute('data-f', t.getAttribute('data-f')); xf.innerHTML = '<label>' + cbgEsc(t.getAttribute('data-l')) + '<select name="v"><option value="">Not set</option>' + JSON.parse(t.getAttribute('data-opts')).map(function (o) { return '<option value="' + cbgEsc(o[0]) + '"' + (o[0] === t.getAttribute('data-v') ? ' selected' : '') + '>' + cbgEsc(o[1]) + '</option>'; }).join('') + '</select></label>'
976:        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>'; }
977-      else xf.innerHTML = (t.getAttribute('data-edit') ? '<label>The answer<select name="ans"><option value="a">Option A</option><option value="b">Option B</option><option value="o">In my words</option></select></label>' : '<input type="hidden" name="ans" value="o">')
978:        + '<label>Your answer, in your words (it becomes the precedent)<textarea name="words" rows="3" maxlength="4000" data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save the answer</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
979-      host.insertAdjacentElement('afterend', xf); (xf.querySelector('select, textarea')).focus(); return;
980-    }
981-    if (act === 'edit') {   // a scope field: Edit in place, the old words kept in its History
982-      var dd = t.closest('dd'); if (dd.querySelector('.wqp-ef')) { dd.querySelector('textarea').focus(); return; }
983-      var f = document.createElement('form'); f.className = 'wq-form wqp-ef'; f.setAttribute('data-f', t.getAttribute('data-f')); if (t.getAttribute('data-brief')) f.setAttribute('data-brief', '1');   // a brief's field (Piece 2)
984:      f.innerHTML = '<label>' + cbgEsc(t.getAttribute('data-l')) + '<textarea name="v" rows="3" maxlength="4000" data-spell></textarea></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save ' + cbgEsc(t.getAttribute('data-l').toLowerCase()) + '</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
985-      f.v.value = t.getAttribute('data-v') || ''; dd.parentNode.appendChild(f); f.v.focus(); return;
986-    }
987:    if (act === 'ecancel') { var ef = t.closest('form'); var b0 = ef.classList.contains('wqp-rf') ? ef.previousElementSibling.querySelector('[data-wqp=rel]') : ef.classList.contains('wqp-pf') ? ef.previousElementSibling.querySelector('[data-wqp=prio]') : ef.classList.contains('wqp-df') ? ef.previousElementSibling.querySelector('[data-wqp=due]') : ef.classList.contains('wqp-ae') ? ef.previousElementSibling.querySelector('[data-wqp=adredit]') : ef.parentNode.querySelector('[data-wqp=edit],[data-wqp=sedit]'); ef.remove(); if (b0) b0.focus(); return; }
988-    if (act === 'due') {   // its due date, in place (decisions/0181 §2's note of 2026-12-02); a day, or empty for none
989-      var du = t.closest('.wqp-du'); if (du.nextElementSibling && du.nextElementSibling.classList.contains('wqp-df')) { du.nextElementSibling.querySelector('input').focus(); return; }
990-      var df = document.createElement('form'); df.className = 'wq-form wqp-ef wqp-df';
991:      df.innerHTML = '<label>Due (a day; empty for none)<input type="date" name="d"></label><div class="cbg-acts"><button type="submit" class="cbg-b">Save the due date</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
992-      df.d.value = t.getAttribute('data-v') || ''; du.parentNode.insertBefore(df, du.nextSibling); df.d.focus(); return;
993-    }
994-    if (act === 'prio') {   // the priority, in place: each choice with what it means (CLAUDE.md "Words and lists")
995-      var pr = t.closest('.wqp-pr'); if (pr.nextElementSibling && pr.nextElementSibling.classList.contains('wqp-pf')) { pr.nextElementSibling.querySelector('input').focus(); return; }
996-      var cur = t.getAttribute('data-v') || '', ch = [['1', 'Priority 1', 'first: the next one taken'], ['2', 'Priority 2', 'next, once the 1s are taken'], ['3', 'Priority 3', 'when there\'s room'], ['', 'Not set', 'listed after the ones with a priority']];
997-      var pf = document.createElement('form'); pf.className = 'wq-form wqp-ef wqp-pf';
998-      pf.innerHTML = '<fieldset class="wqp-ch"><legend>Priority</legend>' + ch.map(function (c) { return '<label><input type="radio" name="p" value="' + c[0] + '"' + (c[0] === cur ? ' checked' : '') + '> <b>' + c[1] + '</b> <small>' + cbgEsc(c[2]) + '</small></label>'; }).join('') + '</fieldset>'
999:        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the priority</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
1000-      pr.insertAdjacentElement('afterend', pf); pf.querySelector('input:checked, input').focus(); return;
1001-    }
1002:    if (act === 'adradd') { var af = pg.querySelector('[data-wqp-aform]'); af.hidden = false; t.hidden = true; af.q.focus(); wqpFind(af, id); return; }
1003:    if (act === 'acancel') { var af2 = pg.querySelector('[data-wqp-aform]'); af2.hidden = true; af2.reset(); var ab2 = pg.querySelector('[data-wqp=adradd]'); ab2.hidden = false; ab2.focus(); return; }
1004-    if (act === 'adrpick') { wqpSend(t, { action: 'qadr', id: id, adr: t.getAttribute('data-adr') }, id, '.wqp-adrs'); return; }
1005-    if (act === 'adredit') {   // the attached decisions, as a record: Edit (untick to detach), each change in the History
1006-      var hd = t.closest('.wqp-h'); if (hd.nextElementSibling && hd.nextElementSibling.classList.contains('wqp-ae')) { hd.nextElementSibling.querySelector('input').focus(); return; }
1007-      var ae = document.createElement('form'); ae.className = 'wq-form wqp-ef wqp-ae';
1008-      ae.innerHTML = '<fieldset class="wqp-ch"><legend>Attached decisions (untick to detach)</legend>' + [].map.call(pg.querySelectorAll('.wqp-adrs li'), function (li2) {
1009-        return '<label><input type="checkbox" name="keep" value="' + cbgEsc(li2.getAttribute('data-adr')) + '" checked> ' + cbgEsc(li2.querySelector('a').textContent) + '</label>'; }).join('') + '</fieldset>'
1010:        + '<div class="cbg-acts"><button type="submit" class="cbg-b">Save the decisions</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
1011-      hd.insertAdjacentElement('afterend', ae); ae.querySelector('input').focus(); return;
1012-    }
1013-    var li = t.closest('.wqp-step'), sid = li && li.getAttribute('data-sid');
1014-    if (act === 'confirm') { wqpSend(t, { action: 'qstepedit', id: sid, done: 1 }, id, '[data-sid="' + sid + '"]'); return; }
1015-    if (act === 'sedit') {   // a step: its words, and whether it's confirmed (corrected here, never undone)
1016-      var slot = li.querySelector('.wqp-slot'); if (slot.querySelector('form')) { slot.querySelector('input').focus(); return; }
1017-      var g = document.createElement('form'); g.className = 'wq-form wqp-ef wqp-se';
1018-      g.innerHTML = '<label>See<input name="see" maxlength="600" data-spell></label><label>Do<input name="do_what" maxlength="600" required data-spell></label><label>Confirm<input name="confirm" maxlength="600" data-spell></label>'
1019:        + '<label class="wqp-ck"><input type="checkbox" name="done"> Confirmed done</label><div class="cbg-acts"><button type="submit" class="cbg-b">Save step ' + cbgEsc(li.querySelector('.wqp-n').textContent) + '</button><button type="button" class="cbg-b cbg-o" data-wqp="ecancel">Cancel</button></div>';
1020-      g.see.value = li.getAttribute('data-see'); g.do_what.value = li.getAttribute('data-do'); g.confirm.value = li.getAttribute('data-confirm'); g.done.checked = li.getAttribute('data-done') === '1';
1021-      slot.appendChild(g); g.do_what.focus(); return;
1022-    }
1023:    if (act === 'sadd') { var sf = pg.querySelector('[data-wqp-sform]'); sf.hidden = false; t.hidden = true; sf.do_what.focus(); return; }
1024:    if (act === 'scancel') { var sf2 = pg.querySelector('[data-wqp-sform]'); sf2.hidden = true; sf2.reset(); var ab = pg.querySelector('[data-wqp=sadd]'); ab.hidden = false; ab.focus(); return; }
1025-    if (act === 'hist') {
1026-      var hs = pg.querySelector('.wqp-hslot'), open = hs.querySelector('.wq-hist'); if (open) { open.remove(); t.setAttribute('aria-expanded', 'false'); return; }
1027-      TvAsk.busy(t, true);
1028-      post('/admin/api/config/control', { action: 'qhistory', id: id }).then(function (j) {
1029-        TvAsk.busy(t, false); var d = document.createElement('div'); d.className = 'wq-hist';
1030-        d.innerHTML = '<p class="wq-hh">History</p>' + (j.rows && j.rows.length ? '<ol>' + j.rows.map(function (r) { return '<li><time datetime="' + cbgEsc(r.at) + '" data-tv-time' + (r.tz ? ' data-tz="' + cbgEsc(r.tz) + '"' : '') + '>' + cbgEsc(r.at) + '</time> · ' + cbgEsc(r.what) + ' <span>(' + cbgEsc(r.who) + ')</span></li>'; }).join('') + '</ol>' : '<p>Nothing logged yet.</p>');
1031-        hs.appendChild(d); t.setAttribute('aria-expanded', 'true'); if (window.TvTime) TvTime.paint(d);
1032-      }, function (err) { TvAsk.busy(t, false); say(err.message, t, true); });
1033-    }
1034-  });
1035-  box.addEventListener('submit', function (e) {
1036-    var f = e.target.closest('#cb-sp-wq form'); if (!f) return; e.preventDefault();
1037:    var id = f.closest('.wqp').getAttribute('data-wqp-id'), btn = f.querySelector('[type=submit]');
1038:    if (f.hasAttribute('data-wqp-sform')) { wqpSend(btn, { action: 'qstep', id: id, see: f.see.value, do_what: f.do_what.value, confirm: f.confirm.value }, id, '.wqp-steps li:last-child'); return; }
1039-    if (f.classList.contains('wqp-se')) { var sid = f.closest('.wqp-step').getAttribute('data-sid'); wqpSend(btn, { action: 'qstepedit', id: sid, see: f.see.value, do_what: f.do_what.value, confirm: f.confirm.value, done: f.done.checked ? 1 : 0 }, id, '[data-sid="' + sid + '"]'); return; }
1040:    if (f.hasAttribute('data-wqp-aform')) { wqpFind(f, id); return; }
1041-    if (f.classList.contains('wqp-ae')) { wqpSend(btn, { action: 'qadrkeep', id: id, keep: [].map.call(f.querySelectorAll('input[name=keep]:checked'), function (x) { return x.value; }) }, id, '.wqp-adrs'); return; }
1042-    if (f.classList.contains('wqp-rf')) { wqpSend(btn, { action: 'qrelease', id: id, rel: f.rel.value.trim() }, id, '.wqp-st'); return; }
1043-    if (f.classList.contains('wqp-df')) { wqpSend(btn, { action: 'qedit', id: id, due_on: f.d.value }, id, '.wqp-du'); return; }
1044-    if (f.classList.contains('wqp-pf')) { var pv = f.querySelector('input[name=p]:checked'); wqpSend(btn, { action: 'qedit', id: id, priority: pv ? pv.value : '' }, id, '.wqp-pr'); return; }
1045-    if (f.classList.contains('wqp-xf')) {   // Piece 2: back a stage, a brief's choice, the Founder's answer in words
1046-      var x = f.getAttribute('data-x');
1047-      if (x === 'back') { wqpSend(btn, { action: 'qmove', id: id, to: f.to.value, why: f.why.value }, id, '.wqp-gate'); return; }
1048:      if (x === 'bchoose') { wqpSend(btn, { action: 'qbrief', id: id, field: f.getAttribute('data-f'), value: f.v.value }, id, '[data-wqp-f="' + f.getAttribute('data-f') + '"]'); return; }
1049-      wqpSend(btn, { action: 'qanswer', id: id, ans: f.ans.value, words: f.words.value }, id, '.wqp-strip'); return;
1050-    }
1051:    if (f.getAttribute('data-brief')) { wqpSend(btn, { action: 'qbrief', id: id, field: f.getAttribute('data-f'), value: f.v.value }, id, '[data-wqp-f="' + f.getAttribute('data-f') + '"]'); return; }
1052-    var k = f.getAttribute('data-f'), body = { action: 'qedit', id: id }; body[k] = f.v.value;
1053:    wqpSend(btn, body, id, '[data-wqp-f="' + k + '"]');
1054-  });
1055-})();
