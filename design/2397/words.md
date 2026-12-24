# #2397: the words of a refused release (r2)

For the builder to copy. The states are drawn in `mockup.html` and the PNGs beside it. `{…}` is a field. All release, session and line data in the
drawings is example data, except the #2393 and #2387 names and times. Times are UTC and say so.

A field the check can't confirm keeps its place and reads:

- `not shown (the command below shows it)` when the record gives a command;
- `not shown (it couldn't be checked)` when it doesn't.

## How the page shows a record

"Sessions on it" on the Work queue ticket escapes the text and turns each line break into a new line. So:

- A blank line works as a gap. Links, bold and lists do not work: `- ` stays a hyphen and a URL is not clickable.
- The panel is 480px wide on a desktop and 384px on a phone, so 1280 and 390 read almost the same.
- Text wraps at spaces and hyphens only, not at `/`, `_` or `.`. **Measure the longest run in the finished line, not in each field:** a release name with underscores joins
  onto `releases/handover/`. Limit: **60 characters a run**. Checked against every test and map path in this repo and every file on the live mirror: the longest is 52, so nothing real is hidden.
- At 390 a run of up to about 45 characters fits. Nine paths today are longer (vendored PHP libraries and old research files); one of those makes the panel scroll a little sideways, and it is shown all the same,
  because the file name is what the reader needs. A release name is never hidden, since the command needs it. The cure is the page's (last section).
- The ticket's History keeps the first 300 characters only. Lines 1 and 2 carry what blocks it and who acts, and fit.
- The site refuses a result record that names a cause and says it is fixed without proof (`Corrections::unverifiedCause`). Never use "root cause",
  "caused by", "the cause is", "cause:" or "because of a bug" in these words. None below does.

## The record, one reason

```
Not sent: <headline>.
Next, <owner>: <step>.
<time line>

<facts, one a line; or a list when places share the code>

Then, <second owner>: <second step>.      (in-flight/unread and removals only)
<time line for the second owner>
<closing words: Z, P or none>
<after lines>
<Sync line, when the code rebuilds a file>

<resend line, for a release sent before>

<command lines, when the code has them>

Release: {stem}.zip, PR #{pr}
Reason code: <code> (exit {rc})
release-send {head12} {hash}
```

A part with nothing in it is left out with its blank line. **The last line is never cut:** `cmd_next` finds a refused head by it, and without it the same head is tried again every 15 minutes.
A refused head is not tried again until there is a new one, so every way on ends in a push.

## The record, several reasons

```
Not sent, 3 reasons. The first: another release that isn't live yet has the same file.
Next, the Project Manager: reason 1. Then the builder: reasons 2 and 3, in one push.
The Project Manager is due by 2026-12-25 00:11 UTC, 2 hours after this record (Urgent).
Time allowed for the builder: 15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).

1. Another release that isn't live yet has the same file (in-flight/claim)
Next, the Project Manager: say on this ticket which release goes first.
File: app/lib/SupportRun.php
Held by: donewhen-whole-2387
Session: session_01CXLi5jkxGNj998PySqXg77
Held since: 2026-12-24 21:59 UTC
If this release goes first: the Project Manager asks each session listed, on its own ticket, to release the file.
If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.

2. The zip breaks a site rule (new-failure)
Next, the builder: correct each place listed.
- app/lib/SupportQueue.php, line 412, site check R13: A new outside call goes through staging's gate
- app/lib/SupportRun.php, line 1207, site check R01: Every method a file calls exists

3. The zip changes a part nobody claimed for it (unclaimed)
Next, the builder: claim each part listed (command below).
File: app/lib/SupportQueue.php
Part: replyDraft

When all are done: the builder merges main into PR #2886's branch and pushes.
If the zip changed, it needs new Build records, and a new Tier 4 record where one is required. If not, its Build and Tier 4 records still count.
If a file was rebuilt: end "note" in releases/handover/support-reply-step-2393.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync it was rebuilt on.

The full text is private. To read it, a session with the mirror runs this on PR #2886's branch:
python3 tools/page-audit/zipcheck.py releases/handover/support-reply-step-2393.zip --mirror "<mirror folder>" --session session_01CXLi5i2iF2ayR9akzNhTjQ

To claim, the builder's session runs, once for each part:
python3 tools/page-audit/checkout.py claim "<file>::<part>" --change --why "<why>" --ticket 2393 --release support-reply-step-2393.zip

Release: support-reply-step-2393.zip, PR #2886
release-send b092771a540d 569cee10d6
```

- **One reason is one code.** Places that share a code are a list under it, one line each, four at most, then `- and N more like these`.
- **Order and numbers:** reasons whose owner is not the builder come first, then the order the check found them.
- **Line 1:** the count and the first headline. **Line 2:** each owner with their reason numbers. The same form for two reasons or twenty.
- **Time:** one line for each owner, once, under line 2, naming the owner when there is more than one.
- **Shorter after lines:** each reason keeps only what is its own ("Several" in the list below). The push, the records and the Sync line are said once, at the end.
- **Too long:** stop before the reason that would pass 3,000 characters, never inside one, and count the closing lines in. The rest are listed by number, headline, code, and owner.
  Under them `The full text has the details.` when one of their codes has a command, else `Their details come with the next check.`
- **Still too long** (not seen with real combinations): headlines only, as many as fit, `- and N more reasons`, and the first command only.
- Each kind of command is given once. If `add()` hit its cap of 40, write `40 or more reasons` in line 1.

## The time line

| Owner | One owner in the record | Several owners |
|---|---|---|
| The builder | `Time allowed: 15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).` | `Time allowed for the builder: 15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).` |
| The Tier 4 executive | `Time allowed: 30 minutes (Critical), 2 hours (Urgent), 1 day (Due or Routine).` | `Time allowed for the Tier 4 executive: 30 minutes (Critical), 2 hours (Urgent), 1 day (Due or Routine).` |
| The Project Manager, the session manager | `Due by: {due} UTC, {window} after this record ({priority}).` | `The Project Manager is due by {due} UTC, {window} after this record ({priority}).` |

Sources: moves 21474 and 21475 (builder, Tier 4 executive); move 21482, the CTO's ruling (Project Manager, session manager).

For the last row the window is the one for the ticket's current status (0184 §2) at its window priority, counted from the refusal's record. Release work is in Resolving:

| Priority | Words |
|---|---|
| Critical | `45 minutes after this record (Critical)` |
| Urgent | `2 hours after this record (Urgent)`, drawn |
| Due, with a due date | `Due by: {due} UTC, the ticket's due date (Due).` |
| Due, no due date | `1 day after this record (Due, no due date set)` |
| Routine | `1 day after this record (Routine)` |

**PROPOSED BY THE BUILDER, NOT PART OF THE RULING: please review.** When the code can't read the priority (or the status has no window), it gives no due time and says (state 02):

- one owner: `Time allowed, counted from this record: 45 minutes (Critical), 2 hours (Urgent), by the ticket's due date, or 1 day if none is set (Due), 1 day (Routine).`
- several owners: `Time allowed for the Project Manager, counted from this record: 45 minutes (Critical), 2 hours (Urgent), by the ticket's due date, or 1 day if none is set (Due), 1 day (Routine).`

The record is written once, so it never says "late". Two cases the ruling doesn't cover: a due date that has already passed (these words would give a time in the past), and
in-flight/unread and removals, where the second owner's time runs from this record although the first owner acts before them.

## The closing words

| | Text |
|---|---|
| **Z**: the zip changes | Then push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required. |
| **P**: the zip stays the same | Then push to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count. |
| **own** | nothing added: the after lines say it |
| **Sync line** | End "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync it was rebuilt on. |
| **Resend line** | This release was sent before but not merged, so its handover files are no longer on the branch. To change anything: remove releases/inbox/{stem}.zip and this branch's deliveries/ changes, and add releases/handover/{stem}.zip and {stem}.json again. |

The resend line goes in for a release that was sent before and not merged. In that case every command reads `releases/inbox/{stem}.zip`.

## The command lines

**zip check**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch:
python3 tools/page-audit/zipcheck.py {zip} --mirror "<mirror folder>" --session {me}
```

**claim**

```
To claim, the builder's session runs, once for each part:
python3 tools/page-audit/checkout.py claim "<file>::<part>" --change --why "<why>" --ticket {ticket} --release {stem}.zip
```

**write the lists**

```
To write them, with the zip laid over the mirror (layover.py), a session with the mirror runs:
php tools/page-audit/service-defs.php --write "<that folder>/app"
```

**test**

```
The test's output is private. To read it, a session with the mirror runs these on PR #{pr}'s branch:
python3 tools/page-audit/layover.py {zip} --mirror "<mirror folder>" --out "<empty folder>"
{run} {test} "<that folder>/app"
```

**map**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch:
python3 tools/page-audit/map_check.py {map} --mirror "<mirror folder>" --zip {zip}
```

**rules**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch:
python3 tools/page-audit/rules_check.py {map} --mirror "<mirror folder>" --zip {zip}
```

**compare, these files**

```
To check, a session with a full, current copy of the mirror runs this. It prints a file's name only if it changed:
git -C "<mirror folder>" diff --name-only "<commit of this zip's Sync>" origin/main -- {mpath}
```

**compare**

```
To check, a session with a full, current copy of the mirror runs this. It prints every file that changed:
git -C "<mirror folder>" diff --name-only "<commit of this zip's Sync>" origin/main
```

`{zip}` is `releases/handover/{stem}.zip`. `{me}` is the builder's session from releases/handover/{stem}.json: without it the builder's own claims would read as blocks. When that file has `drops`,
`callers_checked` or `allow_pending`, add the same flag to the command. `{mpath}` is each listed file's path in the mirror, each in double quotes. `{run}` is `php`, `python3` or `node`, from the test's ending.
Codes marked "none" hold nothing back, so they carry no command.

## Every code

40 codes in 47 forms. A form has its own name after a slash, in the record and the run log, so a test can tell them apart.

### in-flight/claim

- **From:** zipcheck.py; the holder is a claim
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: {release}` / `Session: {session}` / `Held since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which release goes first
- **After lines:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release the file. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release the file.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Closing:** own. **Sync line:** yes. **Command:** zip check

### in-flight/sent

- **From:** zipcheck.py; the holder is a pending delivery record
- **Headline:** another release that isn't live yet has the same file and goes first
- **Facts:** `File: {path}` / `Held by: {release}, already sent`
- **Next, the builder:** wait for its Sync, then rebuild each file listed on the newest live copy
- **Closing:** Z. **Sync line:** yes. **Command:** zip check

### in-flight/released

- **From:** zipcheck.py; main shows the claim released since
- **Headline:** another release had the same file, and has released it since
- **Facts:** `File: {path}` / `Was held by: {release}` / `Session: {session}` / `Held since: {since} UTC` / `Released: {released} UTC`
- **Next, the builder:** check whether each file listed has changed on live since this zip's Sync (command below)
- **After lines:**
  - If none has: merge main into PR #{pr}'s branch and push. The zip is unchanged, so its Build and Tier 4 records still count.
  - If one has: rebuild it on the newest live copy and push the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If one has: rebuild it on the newest live copy.
- **Closing:** own. **Sync line:** yes. **Command:** compare, these files

### in-flight/unread

- **From:** zipcheck.py; the holder can't be confirmed on main
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: not shown (the command below shows it)`
- **Next, the builder:** run the command below and write the holder's name on this ticket
- **Then, the Project Manager:** say on this ticket which release goes first
- **After lines:**
  - If the command finds no holder now: merge main into PR #{pr}'s branch and push. The zip is unchanged, so its Build and Tier 4 records still count.
  - If this release goes first: the Project Manager asks the holder, on its own ticket, to release the file. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If the command finds no holder now: nothing more to do for this reason.
  - If this release goes first: the Project Manager asks the holder, on its own ticket, to release the file.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Closing:** own. **Sync line:** yes. **Command:** zip check

### claimed

- **From:** zipcheck.py; send.py take_claims
- **Headline:** another session has claimed this part
- **Facts:** `File: {path}` / `Part: {name}` / `Claimed by: {session}` / `Claimed since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which session goes first
- **After lines:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release its claim. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release its claim.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Closing:** own. **Sync line:** yes. **Command:** zip check

### unclaimed

- **From:** zipcheck.py
- **Headline:** the zip changes a part nobody claimed for it
- **Facts:** `File: {path}` / `Part: {name}`
- **Next, the builder:** claim each part listed (command below)
- **After lines:**
  - Then merge main into PR #{pr}'s branch and push. The zip is unchanged, so its Build and Tier 4 records still count.
- **Closing:** own. **Sync line:** no. **Command:** claim

### stale-mirror

- **From:** zipcheck.py
- **Headline:** a newer Sync landed while this check ran
- **Facts:** `Newest Sync: {sha}`
- **Next, the builder:** merge main into PR #{pr}'s branch and push
- **After lines:**
  - The next run reads the newest live copy.
  - The zip is unchanged, so its Build and Tier 4 records still count.
- **Several:**
  - The next run reads the newest live copy.
- **Closing:** own. **Sync line:** no. **Command:** none

### stale-copy

- **From:** zipcheck.py
- **Headline:** the zip would take out lines put live after it was built
- **Facts:** `File: {path}` / `Live lines it would take out: {count}`
- **Next, the builder:** rebuild each file listed on the newest live copy, with only this release's changes
- **Closing:** Z. **Sync line:** yes. **Command:** zip check

### drop/name

- **From:** zipcheck.py
- **Headline:** the zip removes something that is live
- **Facts:** `File: {path}` / `Removed: {name}`
- **Next, the builder:** put back what is listed
- **After lines:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names it in "drops" in releases/handover/{stem}.json and pushes. The zip is unchanged, but the removal needs a Tier 4 record.
- **Several:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names it in "drops" in releases/handover/{stem}.json. The zip is unchanged, but the removal needs a Tier 4 record.
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### drop/faq

- **From:** zipcheck.py
- **Headline:** the zip removes FAQ questions that are live
- **Facts:** `File: {path}` / `Questions removed: {count}`
- **Next, the builder:** put each question back
- **After lines:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names it in "drops" in releases/handover/{stem}.json and pushes. The zip is unchanged, but the removal needs a Tier 4 record. A question with a comma in it can't be named there: put it back in this release.
- **Several:**
  - If the removal is meant: the Tier 4 executive records a Prior Ruling Check on this ticket, then the builder names it in "drops" in releases/handover/{stem}.json. The zip is unchanged, but the removal needs a Tier 4 record. A question with a comma in it can't be named there: put it back in this release.
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### broken-caller

- **From:** zipcheck.py
- **Headline:** live code still calls a function the old way
- **Facts:** `File: {path}` / `Function: {name}`
- **Next, the builder:** keep the old arguments working, or change the callers in this zip
- **After lines:**
  - If every call has been checked and fits: name the function in "callers_checked" in releases/handover/{stem}.json and push. The zip is unchanged, so its Build and Tier 4 records still count.
- **Several:**
  - If every call has been checked and fits: name the function in "callers_checked" in releases/handover/{stem}.json.
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### new-failure

- **From:** zipcheck.py; the id and title from audit.py
- **Headline:** the zip breaks a site rule
- **Facts:** `File: {path}, line {line}` / `Site check {rule}: {title}`
- **Next, the builder:** correct each place listed
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### migration

- **From:** zipcheck.py
- **Headline:** a migration changes or removes data without saying so
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason", and name anything it drops under "removes"
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### service-lists

- **From:** zipcheck.py
- **Headline:** the outside services' lists don't match their source
- **Facts:** none
- **Next, the builder:** write the lists again (command below) and put the ones it changes in the zip
- **Closing:** Z. **Sync line:** no. **Command:** write the lists

### faq-file

- **From:** zipcheck.py
- **Headline:** new FAQ questions must each have their own file
- **Facts:** `File: {path}` / `New questions: {count}`
- **Next, the builder:** move each new question to its own file under app/ui/faq/
- **Closing:** Z. **Sync line:** no. **Command:** zip check

### ticket

- **From:** zipcheck.py; send.py
- **Headline:** release.json's ticket isn't open
- **Facts:** none
- **Next, the Project Manager:** reopen the ticket, or name the open one this release belongs to
- **After lines:**
  - If it was reopened: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another ticket was named: the builder puts it in release.json and in "ticket" in releases/handover/{stem}.json and pushes. It needs its own start, Planning, design and Build records on that ticket, and a Tier 4 record where one is required.
- **Several:**
  - If another ticket was named: the builder puts it in release.json and in "ticket" in releases/handover/{stem}.json. It needs its own start, Planning, design and Build records on that ticket, and a Tier 4 record where one is required.
- **Closing:** own. **Sync line:** no. **Command:** none

### named-test

- **From:** send.py
- **Headline:** a test this release names fails
- **Facts:** `Test: {test}`
- **Next, the builder:** run each test listed (commands below) and correct what fails
- **After lines:**
  - If only the test changes: push it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changes: push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Closing:** own. **Sync line:** no. **Command:** test

### missing-tests

- **From:** send.py; package_gate.py
- **Headline:** a test this release names isn't in the repo
- **Facts:** `Test: {test}`
- **Next, the builder:** add each test file listed to PR #{pr}'s branch, under tools/<area>-tests/
- **After lines:**
  - Then push. The zip is unchanged, so its Build and Tier 4 records still count.
  - If release.json has the wrong name: correct it there and push the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If the ticket's Done when has the wrong name: the Project Manager corrects it there. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Several:**
  - If release.json has the wrong name: correct it there.
  - If the ticket's Done when has the wrong name: the Project Manager corrects it there.
- **Closing:** own. **Sync line:** no. **Command:** none

### chain-test/fails

- **From:** send.py pipeline_check; the test ran
- **Headline:** the end-to-end chain test fails with this zip
- **Facts:** `Test: {test}` / `New failing checks: {count}`
- **Next, the builder:** run the test (commands below) and correct what fails in the zip
- **Closing:** Z. **Sync line:** no. **Command:** test

### chain-test/not-run

- **From:** send.py pipeline_check; no lib folder, or an OS error
- **Headline:** the end-to-end chain test couldn't run
- **Facts:** `Test: {test}`
- **Next, the session manager:** find out why the workflow couldn't run it, and put that right
- **After lines:**
  - Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Closing:** own. **Sync line:** no. **Command:** none

### out-of-scope

- **From:** package_gate.py
- **Headline:** the zip has a file outside this release's scope
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out, or add it to "scope" in release.json if the ticket covers it
- **Closing:** Z. **Sync line:** no. **Command:** none

### runtime-paths

- **From:** package_gate.py
- **Headline:** the code reads a folder the live site doesn't keep
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** make the code read its data from a file or table that is on live, not from migrations, handoffs, tools or design
- **Closing:** Z. **Sync line:** no. **Command:** none

### stale-base

- **From:** package_gate.py
- **Headline:** a file in the zip has changed on live since it was built
- **Facts:** `File: {path}`
- **Next, the builder:** rebuild each file listed on the newest live copy
- **Closing:** Z. **Sync line:** yes. **Command:** none

### removals

- **From:** package_gate.py
- **Headline:** the release removes a file with no ruling behind it
- **Facts:** `File: {path}`
- **Next, the Tier 4 executive:** record a Prior Ruling Check on this ticket, naming the decision the removal carries out
- **Then, the builder:** add that decision to release.json as "prior_ruling"
- **After lines:**
  - Then push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If no decision covers it: the builder leaves the file in place and pushes a zip without the removal.
- **Several:**
  - If no decision covers it: the builder leaves the file in place.
- **Closing:** own. **Sync line:** no. **Command:** none

### failure-no-ticket

- **From:** rules_check.py failure_problems
- **Headline:** a failure would only be logged, and no ticket would open
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** make the code open a ticket at each line listed, with {intake}
- **After lines:**
  - The log line may stay.
- **Closing:** Z. **Sync line:** no. **Command:** none

### not-site-path

- **From:** send.py guard
- **Headline:** the zip has a file that isn't part of the site
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out of the zip; tests and notes go on PR #{pr}'s branch
- **Closing:** Z. **Sync line:** no. **Command:** none

### not-add-only

- **From:** send.py guard
- **Headline:** a migration changes a table instead of adding to it
- **Facts:** `File: {path}`
- **Next, the builder:** write the change as a new column or table
- **Closing:** Z. **Sync line:** no. **Command:** none

### data-reason

- **From:** send.py guard
- **Headline:** a migration changes live data with no reason given
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason"
- **After lines:**
  - Changing live data always needs a Tier 4 record.
- **Closing:** Z. **Sync line:** no. **Command:** none

### wrong-database

- **From:** send.py guard
- **Headline:** a migration names a table that lives in another database
- **Facts:** `File: {path}`
- **Next, the builder:** take the table out of the migration and add the change in code, in that table's own database
- **Closing:** Z. **Sync line:** no. **Command:** none

### map/item

- **From:** send.py map_problems
- **Headline:** the integration map doesn't match the release
- **Facts:** `Map: {map}` / `Item: {item}`
- **Next, the builder:** run the command below and correct each item listed, in the map or in the zip
- **After lines:**
  - If only the map changes: push it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changes: push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Closing:** own. **Sync line:** no. **Command:** map

### map/no-file

- **From:** send.py map_problems
- **Headline:** the integration map isn't in the repo
- **Facts:** `Map: {map}`
- **Next, the builder:** add it to PR #{pr}'s branch as handoffs/{ticket}-map.json
- **After lines:**
  - Then push. The zip is unchanged, so its Build and Tier 4 records still count.
  - If release.json names another path: correct "map" there and push the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If release.json names another path: correct "map" there.
- **Closing:** own. **Sync line:** no. **Command:** none

### rules

- **From:** send.py map_problems (rules_check.py)
- **Headline:** the release misses a rule that applies to it
- **Facts:** `Map: {map}` / `Rule {item}: {title}`
- **Next, the builder:** run the command below and correct what it names, in the map or in the zip
- **After lines:**
  - If only the map changes: push it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changes: push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Closing:** own. **Sync line:** no. **Command:** rules

### base-not-provable

- **From:** package_gate.py
- **Headline:** the check couldn't tell whether live has changed since this zip was built
- **Facts:** none
- **Next, the builder:** check whether any file in the zip has changed on live since its own Sync (command below)
- **After lines:**
  - If none has changed: end "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the newest Sync's time, and push. The zip is unchanged, so its Build and Tier 4 records still count.
  - If one has changed: rebuild it on the newest live copy and push the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If none has changed: end "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the newest Sync's time.
  - If one has changed: rebuild it on the newest live copy.
- **Closing:** own. **Sync line:** yes. **Command:** compare

### no-sync-time

- **From:** package_gate.py
- **Headline:** the handover doesn't say which Sync the zip was built on
- **Facts:** none
- **Next, the builder:** end "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC"
- **Closing:** P. **Sync line:** no. **Command:** none

### no-scope

- **From:** package_gate.py
- **Headline:** release.json doesn't say which files the release may change
- **Facts:** none
- **Next, the builder:** add "scope" to release.json: the files or folders the ticket covers
- **Closing:** Z. **Sync line:** no. **Command:** none

### no-tests

- **From:** package_gate.py
- **Headline:** release.json names no test
- **Facts:** none
- **Next, the builder:** add "tests" to release.json, or "no_tests_reason" saying why there can be none
- **Closing:** Z. **Sync line:** no. **Command:** none

### no-map

- **From:** send.py map_problems
- **Headline:** the release changes a page and names no integration map
- **Facts:** none
- **Next, the builder:** add handoffs/{ticket}-map.json to PR #{pr}'s branch and name it as "map" in release.json
- **Closing:** Z. **Sync line:** no. **Command:** none

### done-when

- **From:** send.py guard
- **Headline:** release.json has no Done-when check that can run before live
- **Facts:** none
- **Next, the builder:** write "done_when" in release.json as a page and the words it shows, or a test; or say in "done_when_live" why only live can show it
- **Closing:** Z. **Sync line:** no. **Command:** none

### missing-evidence

- **From:** package_gate.py
- **Headline:** release.json has no evidence
- **Facts:** none
- **Next, the builder:** add "evidence" to release.json: what was run or read, and what it showed
- **Closing:** Z. **Sync line:** no. **Command:** none

### switch

- **From:** send.py guard
- **Headline:** release.json names a switch that doesn't exist
- **Facts:** none
- **Next, the builder:** set "switch" in release.json to a switch on live or in the zip, or leave it empty
- **Closing:** Z. **Sync line:** no. **Command:** none

### name-used

- **From:** send.py
- **Headline:** the zip's name can't be used
- **Facts:** none
- **Next, the builder:** give the zip and its json a new name that was never sent before (letters, digits, ".", "_" and "-")
- **Closing:** P. **Sync line:** no. **Command:** none

### too-many-files

- **From:** send.py
- **Headline:** the zip has more than 400 files
- **Facts:** none
- **Next, the builder:** split it into releases that each fit, and name the ones still to come in "more" in release.json
- **Closing:** Z. **Sync line:** no. **Command:** none

### release-json

- **From:** send.py
- **Headline:** release.json is missing or can't be read
- **Facts:** none
- **Next, the builder:** put a valid release.json at the top of the zip; "more", if used, is a sentence naming what comes next
- **Closing:** Z. **Sync line:** no. **Command:** none

### delivery-log

- **From:** send.py
- **Headline:** the release couldn't be written to the delivery log
- **Facts:** none
- **Next, the builder:** merge main into PR #{pr}'s branch and push
- **After lines:**
  - The zip is unchanged, so its Build and Tier 4 records still count.
  - If it happens twice: the builder tells the session manager, who looks after the release tools.
- **Several:**
  - If it happens twice: the builder tells the session manager, who looks after the release tools.
- **Closing:** own. **Sync line:** no. **Command:** none

### team-ticket

- **From:** send.py fence_check
- **Headline:** this release isn't matched to an agent's brief that may be built
- **Facts:** none
- **Next, the Project Manager:** check that the ticket's brief is on the build list and isn't held for the Founder
- **After lines:**
  - If release.json already names it in "team_ticket": the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If release.json has no "team_ticket": the builder adds the ticket's number there and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If release.json has no "team_ticket": the builder adds the ticket's number there.
- **Closing:** own. **Sync line:** no. **Command:** none

### unclassified/opened

- **From:** any exit with no code
- **Headline:** the check stopped it but gave no reason we can show (reason not classified)
- **Facts:** none
- **Next, the builder:** run the command below and correct each BLOCK it prints
- **After lines:**
  - If it prints a BLOCK and the zip changes: push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that is done, the builder merges main into PR #{pr}'s branch and pushes.
  - A ticket was opened to fix the release tool: "{ticket_title}". Its number shows in the Work queue shortly.
- **Several:**
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that is done, the builder merges main into PR #{pr}'s branch and pushes.
  - A ticket was opened to fix the release tool: "{ticket_title}". Its number shows in the Work queue shortly.
- **Closing:** own. **Sync line:** no. **Command:** zip check

### unclassified/open

- **From:** any exit with no code; the ticket is there already
- **Headline:** the check stopped it but gave no reason we can show (reason not classified)
- **Facts:** none
- **Next, the builder:** run the command below and correct each BLOCK it prints
- **After lines:**
  - If it prints a BLOCK and the zip changes: push the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that is done, the builder merges main into PR #{pr}'s branch and pushes.
  - A ticket to fix the release tool is already open: #{ticket_no} "{ticket_title}".
- **Several:**
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that is done, the builder merges main into PR #{pr}'s branch and pushes.
  - A ticket to fix the release tool is already open: #{ticket_no} "{ticket_title}".
- **Closing:** own. **Sync line:** no. **Command:** zip check

Notes on the codes:

- **in-flight:** a holder with a pending delivery record is `sent`; a claim is `claim`. A sent release always goes first, so when both hold one file both reasons show.
- **in-flight/released:** used only when main's history shows it. If the holder went live instead, the same Next is right: the file will have changed.
- **claimed on a shared file with no holder** is gone: `send.py` always names the parts it claims, so a handover can't reach it.
- **failure-no-ticket:** `{intake}` is `SupportIntake::receive('system', …)` until `SupportIntake::failure()` is on live, then that. `rules_check.py` already tells which.
- **unclassified:** `{ticket_title}` is `A refusal in <tool> <function>() has no reason code`; without a known function, `A refusal in <tool> has no reason code`.

## The run log

The log is public and has no owner to address, so it says what and where, on one line each.

```
PR #{pr} ({stem}.zip) not sent (exit {rc}), {n} reason(s), {p} places
  <code>: <facts joined by commas; the headline when there are none>
Next: on ticket #{ticket}, https://traversence.com/admin/config/control?tab=development#wq-{ticket}
```

`, {p} places` only when it is more than the reasons. The send job prints the same lines, before the holder is looked up on main.

## Where the plan's words should change, and why

1. **The key moves to the end.** It opens the record today, so staff read it first and it fills the History line. `recorded()` looks for it anywhere in the file.
2. **Words first, code second.** Staff don't know "in-flight". The headline says it plainly.
3. **In-flight says what each choice means**, and who asks the other session. The plan covers only "the other rebuilds".
4. **"A push tries it again" becomes "merge main into the branch and push".** A refused head is skipped until the head changes.
5. **Holder not read back has its own Next.** The Project Manager can't choose between two releases when one has no name.
6. **No step says "run send.py".** The session hook refuses it to builders (`release_send_only`).
7. **unclassified has a way on when the command prints no BLOCK.** The release waits on the tool's ticket, by name.
8. **stale-mirror needs no rebuild.** The run checks out the mirror itself, so a push is enough.
9. **package_gate.problems is not named to the reader.** It is a function, not a command, and those codes hold nothing back.
10. **Codes have forms:** in-flight has four; drop, chain-test, map and unclassified have two each. A sent holder, a chain test that couldn't run and a resend are new.
11. **name-used covers three refusals:** sent before, already in the inbox, and characters the site refuses. The last has no code in the plan. `--door-only` outside the workflow has none either; a handover can't reach it.
12. **Every Next has a time**, by the rulings above.

## Suggestions only: they need a page change, out of scope here

- The records in "Sessions on it" don't break long words. The Thread below them does (`overflow-wrap:anywhere`).
- PR numbers, ticket numbers and the run could be links. The first line could be bold, and a command could be in a code box with a copy button.
- "Late" belongs on the ticket's card or the queue row, worked out from the due time when the page opens.
- The page's header is in MST and the record in UTC. One zone would read better (R27).

## The must-changes, and where each went

| Asked (review, number) | Taken? | Where |
|---|---|---|
| Simplicity 1, Editorial 6, Staff Views 2, UI/UX 2: line 2 names the owners | Yes | Several reasons; 07, 08, 10, 20 |
| Simplicity 2, Editorial 5, Staff Views 1, Editor 1: the time phrase | Yes, by the rulings: its own line with real figures. Staff Views' figures now serve the Project Manager and session manager only | The time line; every state |
| Simplicity 3, Staff Views 2: reasons that don't fit | Yes, a numbered line each | 10 |
| Simplicity 4: a command to compare the file | Yes | in-flight/released; 04 |
| Editorial 1: one word per idea | Yes | in-flight, claimed |
| Editorial 2: one pair of consequence words | Yes | Closing words |
| Editorial 3: one name for the handover file | Yes. The resend line gives the .json by name only, beside its .zip's full path | Every code |
| Editorial 4, Editor 2, UI/UX 1, Release & QA 1: "push any commit" | Yes, in Release & QA's words | Every push with the same zip |
| Staff Views 4: change "note" and push | No. Four reviews chose merging main, and "note" holds the Sync time the check reads. The 6-hour retry stays out of the record: the same zip would meet the same reason, so it is no step | - |
| Editorial 7: Site check R13 | Yes | new-failure; 08, 09, 17, run log |
| Editorial 8, Editor 4, 5 and 6: words that don't fit their state | Yes. "correct each BLOCK it prints" over Editor's "what it says is wrong", as settled | 13, 17, 18, 19; drop |
| Staff Views 3: who asks the other session | Yes, also with several reasons | in-flight, claimed |
| Staff Views 5: unclassified says what happened, and the ticket lines | Yes, with Editor's headline | 18, 19 |
| Editor 3: the new Sync time after a rebuild | Yes; said once with several reasons | Sync line |
| Editor 7, Release & QA 7: failure-no-ticket | Yes | failure-no-ticket |
| UI/UX 3: two holders, two reasons, more than four places | Yes | 06, 07, 09 |
| UI/UX 4: closing words in the template | Yes | The record, one reason |
| UI/UX 5: the run-log link | Yes | 21 |
| UI/UX 6: measure the finished line, a limit that lets real paths show | Yes: 60. A longer-than-45 run is shown and may scroll, never hidden | How the page shows a record; 20 |
| Release & QA 2: holder already sent | Yes, as its own form owned by the builder | in-flight/sent; 03 |
| Release & QA 3: another ticket needs its own records | Yes | ticket |
| Release & QA 4: the map's file name | Yes | map/no-file |
| Release & QA 5: tools/<area>-tests/, and the Done when | Yes | missing-tests; 15 |
| Release & QA 6: the chain test couldn't run | Yes | chain-test/not-run; 12 |
| Release & QA 8: drop claimed's second form, quote the claim | Yes | claimed, unclaimed; 08 |
| Release & QA 9: split team-ticket | Yes | team-ticket |
| Release & QA 10: a resend | Yes | Resend line; 16 |
| Brief: a name for each form; examples marked | Yes | Every code; every state's note |
| Move 21482: the Project Manager's and session manager's due time | Yes | 01, 08, 12; the proposed fallback in 02 |
