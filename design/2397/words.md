# #2397: the words of a refused release

For the builder to copy. The states are drawn in `mockup.html` and the PNGs beside it. `{…}` is a field; a field the check can't
confirm reads `not shown (it couldn't be checked)` in its place, and nothing else changes. Times are UTC and say so.

## How the page shows a record

"Sessions on it" on the Work queue ticket escapes the text and turns each line break into a new line. So:

- A blank line works as a gap. Links, bold and lists do not work: `- ` stays a hyphen and a URL is not clickable.
- The panel is 480px wide on a desktop and 384px on a phone, so 1280 and 390 read almost the same. Short lines matter on both.
- Text wraps at spaces and hyphens only, not at `/`, `_` or `.`. A run of more than 40 characters with neither can make the panel scroll sideways at 390
  (measured: 41 wide letters or 45 mixed ones). No site, test or map path today has a longer run, apart from the vendored PHP libraries, and the longest function name and a session id are 32.
  A value with a longer run reads as one that can't be checked. That limit goes in the field's own shape check.
- The ticket's History keeps the first 300 characters only. The first two lines carry what blocks it and who acts, and fit.
- The site refuses a result record that names a cause and says it is fixed without proof (`Corrections::unverifiedCause`). Never use "root cause",
  "caused by", "the cause is", "cause:" or "because of a bug" in these words. None below does.

## The record, one reason

```
Not sent: <headline>.
Next, <owner>: <step>, within the step's own time allowed.

<facts, one a line>

<after lines>

<full-text lines, when the code has them>

Release: {stem}.zip, PR #{pr}
Reason code: <code> (exit {rc})
release-send {head12} {hash}
```

A block with nothing in it is left out with its blank line.

## The record, several reasons

```
Not sent, 3 reasons: another release that isn't live yet has the same file; and more below.
Next: each reason below names who does what, within the step's own time allowed. One push can carry them all.

1. Another release that isn't live yet has the same file (in-flight)
File: app/lib/SupportRun.php
Held by: donewhen-whole-2387
Its session: session_01CXLi5jkxGNj998PySqXg77
Since: 2026-12-24 21:59 UTC
Next, the Project Manager: say on this ticket which release goes first.
If this release goes first: the other session gives the file up.
If the other goes first: after its Sync, the builder rebuilds the file on the newest live copy.

2. The zip breaks a site rule (new-failure)
- app/lib/SupportQueue.php, line 412, rule R13 A new outside call goes through staging's gate
- app/lib/SupportRun.php, line 1207, rule R01 Every method a file calls exists
Next, the builder: correct each line listed.

3. The zip changes a part nobody claimed for it (unclaimed)
File: app/lib/SupportQueue.php
Part: replyDraft
Next, the builder: claim each part listed (python3 tools/page-audit/checkout.py claim <file>::<part> --change --why "…" --ticket 2393).

When all are done: the builder pushes to PR #2886. A new zip needs new Build records (and Tier 4 where required); an unchanged zip keeps its records.

The full text is private. To read it, a session with the mirror runs:
python3 tools/page-audit/zipcheck.py releases/handover/support-reply-step-2393.zip --mirror <mirror> --session session_01CXLi5i2iF2ayR9akzNhTjQ

Release: support-reply-step-2393.zip, PR #2886 (exit 1)
release-send b092771a540d 569cee10d6
```

- **One reason is one code.** Places that share a code are a list under it, on one line each, four at most, then `- and N more like these`.
- **Order:** reasons whose owner is not the builder come first, then the order the check found them.
- **First line:** with two reasons, both headlines. With three or more, the first headline and `; and more below`.
- **After lines are shortened:** the push and gate-record words are dropped from each reason, because "When all are done" says them once.
- **Too long:** stop before the reason that would pass 3,000 characters, never inside one. Then `And N more reasons: <codes>. The full text has the details.` When those codes have no full-text command: `Their details come with the next check.`
- Each kind of full-text command is given once, in the order its reasons appear.
- Measure the length with the closing lines included. **The last line must never be cut:** `cmd_next` finds a refused head by that line, and without it the same head
  is tried again every 15 minutes. If `add()` hit its cap of 40, say `40 or more reasons` in the first line.

## The closing words

| Used when | Text |
|---|---|
| **Z**: the zip changes | Then push the new zip to PR #{pr}. It needs new Build records (and Tier 4 where required). |
| **P**: the zip stays the same | Then push to PR #{pr}. The zip and its gate records stand. |
| **own**: the after lines already say it | nothing added |

"Any commit" may be an empty one. The zip's sha256 stays the same, so its Build and Tier 4 records still count.

## The full-text lines

**zip check**

```
The full text is private. To read it, a session with the mirror runs:
python3 tools/page-audit/zipcheck.py releases/handover/{stem}.zip --mirror <mirror> --session {me}
```

**test**

```
The test's output is private. To read it, a session with the mirror runs:
python3 tools/page-audit/layover.py releases/handover/{stem}.zip --mirror <mirror> --out <empty folder>
{run} {test} <that folder>/app
```

**map**

```
The full text is private. To read it, a session with the mirror runs:
python3 tools/page-audit/map_check.py {map} --mirror <mirror> --zip releases/handover/{stem}.zip
```

**rules**

```
The full text is private. To read it, a session with the mirror runs:
python3 tools/page-audit/rules_check.py {map} --mirror <mirror> --zip releases/handover/{stem}.zip
```

**compare**

```
To compare, a session with a full copy of the mirror runs:
git -C <mirror> diff --name-only <the zip's Sync commit> origin/main
```

`{me}` is the builder's session from the handover json: without it the builder's own claims would read as blocks. When the handover json has `drops`,
`callers_checked` or `allow_pending`, add the same flag to the command. `{run}` is `php`, `python3` or `node`, from the test's ending. Codes marked "none" hold nothing
back, so they carry no command.

## Every code

Each Next ends with "within the step's own time allowed" in the record. The table leaves it out.

### in-flight

- **From:** zipcheck.py
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: {release}` / `Its session: {session}` / `Since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which release goes first
- **After lines:**
  - If this release goes first: the other session gives the file up, then the builder pushes any commit to PR #{pr}. The zip and its gate records stand.
  - If the other goes first: after its Sync, the builder rebuilds the file on the newest live copy and pushes the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** zip check

### in-flight (released since)

- **From:** zipcheck.py
- **Headline:** another release had the same file, and has given it up since
- **Facts:** `File: {path}` / `Was held by: {release}` / `Its session: {session}` / `Since: {since} UTC` / `Given up: {released} UTC, after this check ran`
- **Next, the builder:** see whether the file has changed on live since this zip's Sync
- **After lines:**
  - If it has not changed: push any commit to PR #{pr}. The zip and its gate records stand.
  - If it has changed: rebuild the file on the newest live copy and push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** zip check

### in-flight (holder not read back)

- **From:** zipcheck.py
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: not shown (it couldn't be read back)`
- **Next, the builder:** run the command below and write the holder's name on this ticket
- **After lines:**
  - Then the Project Manager says on this ticket which release goes first.
  - If the command finds no holder now: the builder pushes any commit to PR #{pr}. The zip and its gate records stand.
- **Closing:** own. **Full text:** zip check

### claimed

- **From:** zipcheck.py; send.py take_claims
- **Headline:** another session has this part checked out
- **Facts:** `File: {path}` / `Part: {name}` / `Checked out by: {session}` / `Since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which session goes first
- **After lines:**
  - If this release goes first: the other session gives the part up, then the builder pushes any commit to PR #{pr}. The zip and its gate records stand.
  - If the other goes first: after its Sync, the builder rebuilds the file on the newest live copy and pushes the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** zip check

### claimed (shared file, nobody holds it)

- **From:** send.py take_claims (a hotspot file)
- **Headline:** a file many releases share must be claimed part by part
- **Facts:** `File: {path}`
- **Next, the builder:** claim each part this release changes (python3 tools/page-audit/checkout.py claim <file>::<part> --change --why "…" --ticket {ticket})
- **Closing:** P. **Full text:** zip check

### unclaimed

- **From:** zipcheck.py
- **Headline:** the zip changes a part nobody claimed for it
- **Facts:** `File: {path}` / `Part: {name}`
- **Next, the builder:** claim each part listed (python3 tools/page-audit/checkout.py claim <file>::<part> --change --why "…" --ticket {ticket})
- **Closing:** P. **Full text:** zip check

### stale-mirror

- **From:** zipcheck.py
- **Headline:** a newer Sync landed while this check ran
- **Facts:** `Newest Sync: {sha}`
- **Next, the builder:** push any commit to PR #{pr}; the next run reads the newest live copy
- **After lines:**
  - The zip and its gate records stand, unless the next run names a file to rebuild.
- **Closing:** own. **Full text:** zip check

### stale-copy

- **From:** zipcheck.py
- **Headline:** the zip would take out lines put live after it was built
- **Facts:** `File: {path}` / `Lines: {count}`
- **Next, the builder:** rebuild each file listed on the newest live copy, with only this release's changes
- **Closing:** Z. **Full text:** zip check

### drop

- **From:** zipcheck.py
- **Headline:** the zip removes something that is live
- **Facts:** `File: {path}` / `Removed: {name}`
- **Next, the builder:** put back what is listed
- **After lines:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names it in "drops" in the handover json and pushes. That way the zip stays the same, and it needs a Tier 4 record.
- **Closing:** Z. **Full text:** zip check

### drop (FAQ questions)

- **From:** zipcheck.py
- **Headline:** the zip removes something that is live
- **Facts:** `File: {path}` / `Removed: {count} FAQ questions`
- **Next, the builder:** put back what is listed
- **After lines:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names them in "drops" in the handover json and pushes. That way the zip stays the same, and it needs a Tier 4 record.
- **Closing:** Z. **Full text:** zip check

### broken-caller

- **From:** zipcheck.py
- **Headline:** live code still calls a function the old way
- **Facts:** `File: {path}` / `Function: {name}`
- **Next, the builder:** keep the old arguments working, or change the callers in this zip
- **After lines:**
  - If every call has been checked and fits: name the function in "callers_checked" in the handover json and push. That way the zip stays the same.
- **Closing:** Z. **Full text:** zip check

### new-failure

- **From:** zipcheck.py
- **Headline:** the zip breaks a site rule
- **Facts:** `File: {path}, line {line}` / `Rule: {rule} {title}`
- **Next, the builder:** correct each line listed
- **Closing:** Z. **Full text:** zip check

### migration

- **From:** zipcheck.py
- **Headline:** a migration changes or removes data without saying so
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason", and name anything it drops under "removes"
- **Closing:** Z. **Full text:** zip check

### service-lists

- **From:** zipcheck.py
- **Headline:** the outside services' lists don't match their source
- **Facts:** none
- **Next, the builder:** run tools/page-audit/service-defs.php --write on the app folder and add the lists it rewrites to the zip
- **Closing:** Z. **Full text:** zip check

### faq-file

- **From:** zipcheck.py
- **Headline:** new FAQ questions must each have their own file
- **Facts:** `File: {path}` / `Questions: {count}`
- **Next, the builder:** move each new question to its own file under app/ui/faq/
- **Closing:** Z. **Full text:** zip check

### ticket

- **From:** zipcheck.py; send.py
- **Headline:** release.json's ticket isn't open
- **Facts:** none
- **Next, the Project Manager:** reopen the ticket, or name the open one this release belongs to
- **After lines:**
  - If it was reopened: the builder pushes any commit to PR #{pr}. The zip and its gate records stand.
  - If another ticket was named: the builder puts it in release.json and the handover json and pushes the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** none

### named-test

- **From:** send.py
- **Headline:** a test this release names fails
- **Facts:** `Test: {test}`
- **Next, the builder:** run each test listed with the commands below and correct what fails
- **After lines:**
  - If only the test changes: push it to PR #{pr}. The zip and its gate records stand.
  - If the zip changes: push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** test

### missing-tests

- **From:** send.py; package_gate.py
- **Headline:** a test this release names isn't in the repo
- **Facts:** `Test: {test}`
- **Next, the builder:** add each test file listed to PR #{pr}'s branch
- **After lines:**
  - Then push. The zip and its gate records stand.
  - If the name is wrong: correct it in release.json and push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** none

### chain-test

- **From:** send.py
- **Headline:** the end-to-end chain test fails with this zip
- **Facts:** `Test: {test}` / `New failing checks: {count}`
- **Next, the builder:** run the test with the commands below and correct what fails in the zip
- **Closing:** Z. **Full text:** test

### out-of-scope

- **From:** package_gate.py
- **Headline:** the zip has a file outside this release's scope
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out, or add it to "scope" in release.json if the ticket covers it
- **Closing:** Z. **Full text:** none

### runtime-paths

- **From:** package_gate.py
- **Headline:** the code reads a folder the live site doesn't keep
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** make the code read its data from a file or table that is on live (not migrations, handoffs, tools or design)
- **Closing:** Z. **Full text:** none

### stale-base

- **From:** package_gate.py
- **Headline:** a file in the zip has changed on live since it was built
- **Facts:** `File: {path}`
- **Next, the builder:** rebuild each file listed on the newest live copy and set the handover note to that Sync
- **Closing:** Z. **Full text:** none

### removals

- **From:** package_gate.py
- **Headline:** the release removes a file with no ruling behind it
- **Facts:** `File: {path}`
- **Next, the Tier 4 executive:** record a Prior Ruling Check on this ticket, naming the decision the removal carries out
- **After lines:**
  - Then the builder adds that decision to release.json as "prior_ruling" and pushes the new zip, which needs new Build and Tier 4 records.
  - If no decision covers it: the builder leaves the file in place and pushes a zip without the removal.
- **Closing:** own. **Full text:** none

### failure-no-ticket

- **From:** rules_check.py failure_problems
- **Headline:** a failure would only be logged, and no ticket would open
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** open a ticket there with SupportIntake::failure(); the log line may stay
- **Closing:** Z. **Full text:** none

### not-site-path

- **From:** send.py guard
- **Headline:** the zip has a file that isn't part of the site
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out of the zip; tests and notes go on the PR's branch
- **Closing:** Z. **Full text:** none

### not-add-only

- **From:** send.py guard
- **Headline:** a migration changes a table instead of adding to it
- **Facts:** `File: {path}`
- **Next, the builder:** write the change as a new column or table
- **Closing:** Z. **Full text:** none

### data-reason

- **From:** send.py guard
- **Headline:** a migration changes live data with no reason given
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason"
- **After lines:**
  - Changing live data also needs a Tier 4 record.
- **Closing:** Z. **Full text:** none

### wrong-database

- **From:** send.py guard
- **Headline:** a migration names a table that lives in another database
- **Facts:** `File: {path}`
- **Next, the builder:** take the table out of the migration and add the change in code, in that table's own database
- **Closing:** Z. **Full text:** none

### map

- **From:** send.py map_problems
- **Headline:** the integration map doesn't match the release
- **Facts:** `Map: {map}` / `Item: {item}`
- **Next, the builder:** run the command below and correct each item listed in the map, or in the zip
- **After lines:**
  - If only the map changes: push it to PR #{pr}. The zip and its gate records stand.
  - If the zip changes: push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** map

### map (no such file)

- **From:** send.py map_problems
- **Headline:** the integration map isn't in the repo
- **Facts:** `Map: {map}`
- **Next, the builder:** add the map to PR #{pr}'s branch
- **After lines:**
  - Then push. The zip and its gate records stand.
  - If the name is wrong: correct "map" in release.json and push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** none

### rules

- **From:** send.py map_problems (rules_check.py)
- **Headline:** the release misses a rule that applies to it
- **Facts:** `Map: {map}` / `Rule: {item} {title}`
- **Next, the builder:** run the command below and correct what it names in the map, or in the zip
- **After lines:**
  - If only the map changes: push it to PR #{pr}. The zip and its gate records stand.
  - If the zip changes: push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** rules

### base-not-provable

- **From:** package_gate.py
- **Headline:** the check couldn't tell whether live has changed since this zip was built
- **Facts:** none
- **Next, the builder:** on a full copy of the mirror, compare the zip's files between its own Sync and the newest one (command below)
- **After lines:**
  - If none changed: put the newest Sync's time in "note" in releases/handover/{stem}.json and push. The zip and its gate records stand.
  - If one changed: rebuild that file on the newest live copy and push the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** compare

### no-sync-time

- **From:** package_gate.py
- **Headline:** the handover note doesn't say which Sync the zip was built on
- **Facts:** none
- **Next, the builder:** end "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC"
- **Closing:** P. **Full text:** none

### no-scope

- **From:** package_gate.py
- **Headline:** release.json doesn't say which files the release may change
- **Facts:** none
- **Next, the builder:** add "scope" to release.json: the files or folders the ticket covers
- **Closing:** Z. **Full text:** none

### no-tests

- **From:** package_gate.py
- **Headline:** release.json names no test
- **Facts:** none
- **Next, the builder:** add "tests" to release.json, or "no_tests_reason" saying why there can be none
- **Closing:** Z. **Full text:** none

### no-map

- **From:** send.py map_problems
- **Headline:** the release changes a page and names no integration map
- **Facts:** none
- **Next, the builder:** add handoffs/<ticket>-map.json to the PR's branch and name it as "map" in release.json
- **Closing:** Z. **Full text:** none

### done-when

- **From:** send.py guard
- **Headline:** release.json has no Done-when check that can run before live
- **Facts:** none
- **Next, the builder:** write "done_when" in release.json as a page and the words it shows, or a test; or say in "done_when_live" why only live can show it
- **Closing:** Z. **Full text:** none

### missing-evidence

- **From:** package_gate.py
- **Headline:** release.json has no evidence
- **Facts:** none
- **Next, the builder:** add "evidence" to release.json: what was run or read, and what it showed
- **Closing:** Z. **Full text:** none

### switch

- **From:** send.py guard
- **Headline:** release.json names a switch that doesn't exist
- **Facts:** none
- **Next, the builder:** set "switch" in release.json to a switch on live or in the zip, or leave it empty
- **Closing:** Z. **Full text:** none

### name-used

- **From:** send.py
- **Headline:** the zip's name can't be used
- **Facts:** none
- **Next, the builder:** rename the zip and its json to a new name (letters, digits, ".", "_" and "-") and push
- **After lines:**
  - Each release needs a name that was never sent before. The zip itself stays the same, so its gate records stand.
- **Closing:** own. **Full text:** none

### too-many-files

- **From:** send.py
- **Headline:** the zip has more than 400 files
- **Facts:** none
- **Next, the builder:** split it into releases that each fit, and name the ones still to come in "more" in release.json
- **Closing:** Z. **Full text:** none

### release-json

- **From:** send.py
- **Headline:** release.json is missing or can't be read
- **Facts:** none
- **Next, the builder:** put a valid release.json at the top of the zip; "more", if used, is a sentence naming what comes next
- **Closing:** Z. **Full text:** none

### delivery-log

- **From:** send.py
- **Headline:** the release couldn't be written to the delivery log
- **Facts:** none
- **Next, the builder:** push any commit to PR #{pr} to try again
- **After lines:**
  - The zip and its gate records stand.
  - If it happens twice: the builder tells the session manager, who looks after the release tools.
- **Closing:** own. **Full text:** none

### team-ticket

- **From:** send.py fence_check
- **Headline:** the release doesn't match an agent's brief that may be built
- **Facts:** none
- **Next, the Project Manager:** check that the ticket's brief is on the build list and isn't held for the Founder
- **After lines:**
  - Then the builder puts the ticket's number in release.json as "team_ticket" and pushes the new zip, which needs new Build records (and Tier 4 where required).
- **Closing:** own. **Full text:** none

### unclassified

- **From:** any exit with no code
- **Headline:** reason not classified
- **Facts:** none
- **Next, the builder:** run the command below and correct what it blocks
- **After lines:**
  - If it blocks nothing: the builder says so on this ticket. The Project Manager then has this release wait on the ticket below, and the builder pushes any commit once that ticket is done.
  - Opened for the release tool: "{ticket_title}". Its number shows in the Work queue shortly.
- **Closing:** own. **Full text:** zip check

### unclassified (ticket already open)

- **From:** any exit with no code
- **Headline:** reason not classified
- **Facts:** none
- **Next, the builder:** run the command below and correct what it blocks
- **After lines:**
  - If it blocks nothing: the builder says so on this ticket. The Project Manager then has this release wait on the ticket below, and the builder pushes any commit once that ticket is done.
  - Already open for the release tool: #{ticket_no} "{ticket_title}". No second ticket was opened.
- **Closing:** own. **Full text:** zip check

Notes on the codes:

- **in-flight:** "gives the file up" covers both kinds of holder: a claim is released (`checkout.py release`), a release already sent is withdrawn. One set of words serves both.
- **in-flight, given up since:** used only when main's history shows it, as the plan says. If the holder went live instead, the same Next is right: the file will have changed.
- **drop** and **broken-caller** have a second way that keeps the zip as it is, through the handover json.
- **unclassified:** `{ticket_title}` is `A refusal in <tool> <function>() has no reason code`; without a known function, `A refusal in <tool> has no reason code`.

## The run log

The log is public and has no owner to address, so it says what and where, on one line each. The facts are the same, joined with commas.

```
PR #{pr} ({stem}.zip) not sent (exit {rc}), {n} reason(s)
  <code>: <facts joined by commas; the headline when there are none>
Next steps: on ticket #{ticket}, https://traversence.com/admin/config/control#wq-{ticket}
```

The send job prints the same lines, before the holder is looked up on main.

## Where the plan's words should change, and why

1. **The key moves to the end.** The record opens with `release-send b092771a540d 569cee10d6` today, so that is what staff read first and it fills the History line. `recorded()`
   looks for it anywhere in the file, so the last line works. Keep it whole and on one line.
2. **Words first, code second.** The plan opens with "The zip check didn't pass (exit 1). in-flight: …". Staff don't know "in-flight". The headline says it plainly and the code is at the end, as the Done when asks.
3. **In-flight says what each choice means.** The plan covers only "the other rebuilds". The real case needed the other session to give its claim up and a push with the same zip (moves 21401, 21405).
4. **"A push tries it again" becomes "push any commit".** A refused head is skipped until the head changes, so the reader needs to know that an unchanged zip still needs a push.
5. **Holder not read back has its own Next.** The Project Manager can't choose between two releases when one has no name. The builder reads the name first.
6. **No step says "run send.py".** The session hook refuses it to builders (`release_send_only`). The plan's "the full text still prints where a session runs send.py" is true of the tool, not of a session's rights.
7. **unclassified has a way on when the zip check passes.** Without it the builder is stuck: the text is in send.py's output, which they can't produce. The release waits on the tool's ticket, by name.
8. **stale-mirror is not the builder's to rebuild.** The run checks out the mirror itself, so a newer Sync landed during the run. A push is enough.
9. **package_gate.problems is not named to the reader.** It is a function, not a command, and those codes hold nothing back once their fields are shown. If a reviewer wants it kept, the tool needs a command line first.
10. **claimed needs a second form.** `take_claims` also refuses a shared file claimed whole, and then nobody holds it.
11. **name-used covers three refusals:** sent before, already in the inbox, and characters the site refuses. The last has no code in the plan. `--door-only` outside the workflow has none either; a handover can't reach it.

## Suggestions only: they need a page change, out of scope here

- The records in "Sessions on it" don't break long words. The Thread below them does (`overflow-wrap:anywhere`).
- PR numbers, ticket numbers and the run could be links.
- The first line could be bold, and a command could be in a code box with a copy button.
