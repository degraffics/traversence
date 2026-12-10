PLAN:
I cannot give a correct change from the files provided; the questions below block it.

The right change touches code and facts I was not given:
- Database::t, Database::connection and Thresholds::GATES are used but not shown here. A new job script also needs the conventions of an existing one (for example how Scheduler::run is called). I assume only `Scheduler::run($job)` and the `JOBS`/`AUTO` entries.
- The source columns on `jurisdiction_laws` do not exist, and the brief says their migration is outside this ticket. Without the column names, `addLaw()` cannot store the URL, hash and fetch date, and `LawSources` cannot reopen a record on a changed text.
- Official-source details are facts I cannot know, so any endpoint, key or query would be a guess:
  - the GovInfo, eCFR and Federal Register API URLs and parameters;
  - whether GovInfo needs an API key (api.data.gov);
  - the official sites and their paths for AZ, NM, CO and UT;
  - which statutes to track for each.
- R38 ("polite and cached") has no definition I can see. The pace, cache lifetime and user agent must be Thresholds settings, and I cannot see how to add keys to `Thresholds::GATES`, because that file is not provided.
- Removing `OPENED` means AZ and NM close until their records are reviewed. That is intended by the ticket, but it is a gate decision that only a person can confirm.

QUESTIONS:
- What are the exact column names and types the migration adds to `jurisdiction_laws` for the source URL, text hash and fetch date, and has that migration been written?
- Which official endpoints and statute lists define each record's laws (US via GovInfo, the eCFR and the Federal Register; AZ, NM, CO and UT via their official sites)? Is a GovInfo API key available, and under what `.env` name?
- Please provide `app/lib/Thresholds.php` (for `GATES`) and an existing `*_tick.php` script, so the pace, cache and agent settings and the job can follow the house pattern.
- Confirm that removing `OPENED` should immediately close AZ and NM until their records are reviewed.
