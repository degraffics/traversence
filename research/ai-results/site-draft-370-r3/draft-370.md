PLAN:
I can't produce a correct change from the files given, so I'm giving no CHANGES.

The ticket needs edits in TV_WQ_SECTIONS, tv_cb_wq_trow, tv_cb_wq_sections, tv_cb_wq_list and tv_cb_wq_tables (control-console.php), and in WQ_EMPTY, wqtQ, wqtLoad, wqtRow and wqtInit (admin-control.js). Both files are carried in full, so every OLD block can be taken verbatim. What blocks me is a different gap in the brief.

The brief's key and stage mapping is incomplete. It says audit and resolution stages map "by position", then trails off ("planning/building/implementation... decided/confirmed to confirmation"). Writing a wrong position map would mis-group tickets silently, and that is a visible, hard-to-spot behavior defect.

Assumes: tv_cb_wq_trow's current section keys (needs, active, ready, backlog, done) are all replaced. The old active/ready/backlog keys are gone, so every reference to them must change together: the section loops, WQ_EMPTY, the section tuple, and the sort/dir whitelist.

QUESTIONS:
- Confirm the exact stage-to-group map for audit and resolution tickets. My reading: audit found→planning, diagnosing→building, confirmed→confirmation; resolution brief→planning, waiting→needs (Tier 5), decided→confirmation. Implementation is reached by work tickets only. Should audit "confirmed" and resolution "decided" both go to confirmation, and does audit have nothing in implementation?
- Should the section lists for TV_WQ_SECTIONS keep the tuple order [name, say, open, ageCol], with open default true only for needs and the stage groups that hold live work (planning, building, implementation, confirmation), and false for stuck and done? Or should only needs be open by default as today?
