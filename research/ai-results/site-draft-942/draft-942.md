PLAN:
This cannot be drafted yet: the work needs code I was not given, and the faq.md I was handed has no backups paragraph to edit.
Assumes: DataMove::GROUPS (its shape, and how a group's tables and connection are read), Database::connection() and Database::t(), StagingGate::here(), and the encryption helper the site already uses. I was not given them.
Assumes: the "backups paragraph" in the FAQ now lives in a file under app/ui/faq/. faq.md itself is only a pointer, so the update belongs to the apply session. The brief's own R16 note puts FAQ files with the session, so it is not a question here.
Also blocked: the storage/backups/ and storage/backup-state.json paths. The new job needs the key for encrypting dumps. Which config or key mechanism holds it is only knowable from the code, so I name DataMove::GROUPS and the encryption helper here instead of guessing at them.
Nothing is changed in the carried files, to avoid an OLD/NEW mismatch against live text I cannot see in full.

FILES:

CHANGES:

QUESTIONS:
- DataMove::GROUPS (app/admin/DataMove.php) is not given. Please carry its definition (shape: group => tables/connection) so NightlyBackup::run() can dump each group.
- Which existing class or function encrypts data at rest (and where the key is read from)? NightlyBackup must reuse it, never invent key handling. Please carry its definition.
- The new files (NightlyBackup.php, nightly_backup.php) are listed as "new", but their destination's directory conventions (storage/backups/ writable, ignored by git) are not shown. Please carry a sibling lib file and script as <reference> (e.g. app/scripts/preflight_tick.php) so the new script matches the house pattern.
