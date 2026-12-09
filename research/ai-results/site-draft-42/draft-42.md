The ticket arrived with an empty Brief. That leaves me without the part that would tell me what #284's case actually is, what "0162 has its note" means, or how the zip check is meant to refuse such a file. I'd rather say so now than invent a plan and have a session apply it as written.

**What I can reasonably infer from the title, Goal, and Scope:**
- `DbUpdates::autoRun` (and the state reported by `all()`) currently treats a migration file as "already run" when the tables it would create already exist, instead of consulting that file's own `db_updates_log` row.
- For a data migration (one that inserts or transforms rows rather than creating tables), table existence says nothing about whether it ran, so it gets silently skipped.
- The fix direction is: `autoRun` and `all()` decide "run" solely from a `db_updates_log` entry keyed to that file. Table existence is never evidence.
- Separately, the zip check (the packaging/validation step) should reject a migration file that relies on table-existence detection rather than a log entry.

**What I cannot know and won't guess at:**
1. **#284's case.** I don't have its contents. I can't tell what input to reproduce on the bench, what the expected end state is, or whether it involves a specific migration file.
2. **"0162 has its note."** I don't know whether 0162 is a migration number, a ticket, or a doc. I also don't know where the note lives or what it should say.
3. **The current code.** I haven't seen `DbUpdates::autoRun`, `all()`, the `db_updates_log` schema (columns, key, whether it records per-file name or number), or the zip check. Any diff I wrote now would be fabricated against code I haven't read.
4. **How files declare table-based detection today.** If migrations carry a "creates table X" marker the runner uses, the zip check needs to detect that marker. I don't know its form.
5. **Existing installs.** Dropping table-existence detection could cause already-applied migrations on live sites, which have no log row, to re-run. Whether a backfill of log rows is needed is a real risk I can't assess without the data and history.

**What I need to proceed:**
- The ticket Brief, or at minimum #284's text and the meaning of "0162's note."
- The source of `DbUpdates` (autoRun, all()), the `db_updates_log` table definition, and the zip check.
- A decision on the re-run risk for existing installs (backfill vs. accept).

Once I have those, I'll return a concrete plan with exact changes, the bench steps for #284, and the 0162 note, all written to be applied as-is. Until then, any code from me would be a guess presented as a plan.
