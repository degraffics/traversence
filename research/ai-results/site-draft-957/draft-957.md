PLAN:
Assumes: I cannot edit faq.md or write tests here (the applying session does both), so I change only the two code files.
Assumes: tv_cb_wq_list's sort-key check is in code not carried in the excerpts. The OLD block that names the allowed key list is not visible to me, so I cannot edit it with an exact-once block. This is a blocker; see QUESTIONS.
Assumes: control-console.php carries `tv_cb_wq_trow` row with `at` (created ISO) and `sort.age`; I add `isNew` and `entered` as an alias there.
Plan once the sort check is known: in tv_cb_wq_trow add `'isNew' => !$closed && ($now - $ts($t['at'])) < 86400`, and `'entered' => the created epoch` under sort. In tv_cb_wq_list map sort `entered` to key `age` with dir desc for newest. In admin-control.js add an Entered column (sortable, key entered, painted by wqAge), a New badge beside the title when r.isNew, a "N new tickets entered" notice comparing ids with localStorage `tv-wq-seen` (first visit records ids only), with a Sort by newest action, and 'Entered <time>' in .wq-cm on phones.

FILES:

CHANGES:

QUESTIONS:
- The sortKey check inside `tv_cb_wq_list` (the allowed list that today reads `['id','title','stage','role','area','age','due']`) is carried only as the code above; the excerpt for this function omits that line, so no OLD block there occurs exactly once with certainty. Please provide the exact line containing the allowed sort-key list and the `$dir` handling, or confirm that I may edit the `$sortKey` array shown in `tv_cb_wq_list` (`if (!in_array($sortKey, ['id', 'title', 'stage', 'role', 'area', 'age', 'due'], true)) $sortKey = '';`) and the related lines.
