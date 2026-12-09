PLAN:
I cannot write a safe change here. The only file supplied is app/lib/DbUpdates.php, and it is marked as new, meaning it does not exist yet. The ticket speaks of "DbUpdates::autoRun and all()'s state", so those must live in an existing file I have not been given. Producing a new DbUpdates.php would replace or duplicate that code, which breaks R3 (build on what is there, never drop) and 0182 §2.1 (OLD/NEW blocks must match exact text occurring once in an existing file).
Also missing: the zip check that must refuse such a file, the db_updates_log schema, how autoRun currently decides "already there", decision 0162 (which needs the note), and the #284 seed file for the bench run.
No CHANGES given until the real files are supplied.

FILES:
(none)

CHANGES:
(none)

QUESTIONS:
- Where do DbUpdates::autoRun and all() actually live? The supplied app/lib/DbUpdates.php is marked "new". Is the real path different, or is the file missing from the context?
- Please provide the current source of autoRun and all(), including how the "already there" check (table existence) is made.
- What is the db_updates_log schema (column holding the file name, and any status/outcome column)?
- Where is the zip check that should refuse such a file, and which file holds it?
- Where is decision 0162 so the note can be added, and what format do notes take there?
- Where is the #284 seed (handoffs/task-seed.md, task-seed-2) and how is the "bench" run performed, so the done-when can be verified?
