PLAN:
I can't write a safe draft from the excerpts given. The server side is the only part I could do with confidence, and it falls short.

- tv_cb_wq_trow assigns a row to a section key (needs/active/ready/backlog/done). The new phase groups map from `_stage`, `_tk` and `_state`, but the stage names and keys come from GaugeTasks (stageName, TICKETS, HOLD), which I can't see. A mapping of Planning, Building, Implementation, Confirmation, Waiting on approval and Stuck would be a guess, and R3 forbids inventing what is already defined.
- tv_cb_wq_tables and TV_WQ_SECTIONS: TV_WQ_SECTIONS is defined outside the excerpts. I can't see its tuple shape beyond `[name, say, open, ageCol]`, nor the CSS the folds use.
- Sorting in tv_cb_wq_list needs a comparable value for each column. Role, area, stage and title are strings in the rows, but id, age and due need numeric or date values that the row doesn't carry (`due_on` is not exposed in the row, and `age` is a display string). That requires editing tv_cb_wq_trow's row array, which I can't verify against its other consumers.
- admin-control.js: the wqtLoad/wqtRow/wqtInit changes depend on the group keys, which I can't derive without the above.
- Counts: `counts` currently iterates `$all` by section key, so the per-group counts follow once the groups exist.

No FILES or CHANGES are given: an incomplete draft would break the working queue.

FILES:

CHANGES:

QUESTIONS:
- What are the exact stage keys and names GaugeTasks defines per ticket type (`GaugeTasks::TICKETS`, `stageName`, `HOLD`), and which of them belong to Planning, Building, Implementation, Confirmation, Waiting on approval and Stuck?
- Where is TV_WQ_SECTIONS defined, and what do its entries look like? Will the new groups replace its folds in tv_cb_wq_tables, or sit beside them?
- Which field is "due" for sorting (`due_on`)? Should it be added to the row array as a raw value, along with a numeric `at` for the age sort?
- Can the draft also list the file that defines GaugeTasks (and the one defining TV_WQ_SECTIONS, if different) so the mapping is written from what is there?
