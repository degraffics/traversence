PLAN:
I can't give a correct change from the carried text, so I'm asking instead of guessing. The work-queue edits depend on code that isn't in front of me.

- control-console.php: TV_WQ_SECTIONS, tv_cb_wq_trow, tv_cb_wq_sections and tv_cb_wq_list are fully shown. GaugeTasks::STAGES and GaugeTasks::HOLD are not shown. The brief says "audit/resolution stages map by position", and I can't write that mapping or the group keys without the real stage key lists.
- The wq data attributes are the contract between the PHP and admin-control.js. The Done list order is also affected by sorting. A wrong guess breaks the table, so I give no CHANGES.
- Assumes: the apply session adds tools/queue-table-tests/groups.php, and faq.md is untouched.

FILES:

CHANGES:

QUESTIONS:
- GaugeTasks::STAGES (all three ticket types: work, audit, resolution) and the HOLD constant are not in the carried text. Please supply their exact key lists in order, e.g. work: planning, building, implementation, confirmation. I need them for the position mapping of audit and resolution onto the phase groups.
