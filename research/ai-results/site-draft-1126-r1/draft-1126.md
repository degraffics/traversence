PLAN:
I cannot give a correct change for this ticket from the code carried, so I am asking instead of guessing.

The Done-when items read as follows:
1. PRE-STAGE at send: the stale-base refusal and scope check belong with send.py or send-side code, not in Releases::fromUpload. That file is not carried, and its zip format (base fingerprints) is unknown to me.
2. BEFORE saves its expectations on the release record, and AFTER on live compares to them, with only that pass setting Done: BeforeAfter::begin and BeforeAfter::advance own this. Their code was not given. Releases::checkedByAdvocates only receives a verdict array.
3. capacityWhy takes the call kind, and code-only kinds continue when plan usage is held: the carried UsageMeter::capacityWhy already accepts $kind but ignores it. TaskCall::start passes it and always Delays on a capacity wait. Which kinds are code-only is not defined anywhere in the code I was given.
4. Claims by section: Checkouts::now already carries 'functions' per claim, but TaskCall::held and checkout.py match by path alone. checkout.py is not carried.
5. Check-in on the byte check: ReleaseWatch::check records the pass but has no claim-return step.

Assumes: BeforeAfter::begin, BeforeAfter::advance and BeforeAfter::state, whose definitions I was not given.
Assumes: tools/page-audit/checkout.py, whose release/return subcommand semantics I do not know.

FILES:

CHANGES:

QUESTIONS:
- Which call kinds are code-only (no Claude call) and may continue when plan usage is out? Is it exactly: verify by byte check, and apply of tools-only tickets? Today TaskCall::KINDS has apply, verify, collect, scope, approve, mockup, design-review and release-review, and every one is a Claude call.
- Where is the PRE-STAGE gate to live: in Releases::fromUpload, or in send.py? What does the zip carry as the file "base" (which field of release.json or a sidecar), so the stale-base comparison against the live copy can be written?
- Where should a release's saved BEFORE expectations be stored: a new site_release_settings key, or a column on site_releases? A new table would need classing in staging-tables.php.
- What is the claims file format for a section key (path::function) in releases/checkouts.json, and which repo writes it (checkout.py), so Checkouts and TaskCall::held can match by section?
