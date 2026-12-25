# #2397: the words of a refused release (r8)

For the builder to copy. The states are drawn in `mockup.html` and the PNGs beside it. `{…}` is a field. All release, session and line data in the
drawings is example data, except the #2393 and #2387 names and times. Times are UTC and say so.

A field the check can't confirm keeps its place and reads:

- `not shown (the command below shows it)` when the record gives a command;
- `not shown (it couldn't be checked)` when it doesn't.

Only that part is held back, as in `File: app/lib/SupportQueue.php, line not shown (the command below shows it)`. State 05 draws one. A failing check that is held back has its own words (chain-test/fails, below); state 17 draws it.

## How the page shows a record

"Sessions on it" on the Work queue ticket escapes the text and turns each line break into a new line. So:

- A blank line works as a gap. Links, bold and lists do not work: `- ` stays a hyphen and a URL is not clickable.
- The panel is 480px wide on a desktop and 384px on a phone, so 1280 and 390 read almost the same.
- Text wraps at spaces and hyphens only, not at `/`, `_` or `.`. **Measure the longest run in the finished line, not in each field:** a release name with underscores joins
  onto `releases/handover/`. Limit: **60 characters a run**; a field with a longer one reads as "not shown". Every test and map path in this repo and every file on the live mirror is 52 or under. Two old research files here are over 60, and neither can be in a zip.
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

<resend line, for a release sent before>

<after lines, in the order the code's entry below gives them>

<time lines for steps that wait>

<command lines, when the code has them>

Release: {stem}.zip, PR #{pr}
Reason code: <code> (exit {rc})
release-send {head12} {hash}
```

A part with nothing in it is left out with its blank line. In an entry's after lines, **[Then]** is the second owner's step with its own time line under it and a blank line on each side,
**[Sync line]**, **[Sync line, rebuild certain]** and **[Closing]** are the lines under "The lines used again and again".

- Every step names who does it, comes in the order it is done, and carries its condition.
- **The last line is never cut:** `cmd_next` finds a refused head by it, and without it the same head is tried again every 15 minutes.
- A refused head is tried again when there is a new push, or once more after the 6-hour trim of the queue file. The trim is no step, so the record leaves it out: the same zip would meet the same reason.

## The record, several reasons

```
Not sent, 3 reasons. The first: another release that isn't live yet has the same file.
Next, the Project Manager: reason 1. Next, the builder: reasons 2 and 3, in one push.
Time allowed for the Project Manager, counted from this record: 45 minutes (Critical), 2 hours (Urgent), 1 day (Routine). If the ticket is Due: by its due date, or 1 day if none is set.
Time allowed for the builder: 15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).
A step that waits counts its time from the ticket record of the step before it, or from the Sync it waits for.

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

If a file is rebuilt: before pushing, the builder ends "note" in releases/handover/support-reply-step-2393.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync it was rebuilt on.
When all are done: the builder merges main into PR #2886's branch and pushes, with the new zip if it changed.
A changed zip needs new Build records, and a new Tier 4 record where one is required. If it is unchanged, its Build and Tier 4 records still count.

The full text is private. To read it, a session with the mirror runs this on PR #2886's branch, with main merged in:
python3 tools/page-audit/zipcheck.py releases/handover/support-reply-step-2393.zip --mirror "<mirror folder>" --session session_01CXLi5i2iF2ayR9akzNhTjQ

To claim, the builder's session runs, once for each part:
python3 tools/page-audit/checkout.py claim "<file>::<part>" --change --why "<why>" --ticket 2393 --release support-reply-step-2393.zip

Release: support-reply-step-2393.zip, PR #2886
release-send b092771a540d 569cee10d6
```

- **One reason is one code.** Places that share a code are a list under it, one line each, four at most, then `- and N more like these`. A holder reads `held by {release} ({session}), since {since} UTC`.
- **Order and numbers:** reasons whose owner is not the builder come first, then the order the check found them.
- **Line 1:** the count and the first headline. **Line 2:** `Next, <owner>: <reasons>.` for each owner. They can start together, so it never says "Then".
- **Time:** one line for each owner, once, under line 2, naming the owner when there is more than one. An owner whose only step waits is there too, but only when that step is in a reason shown whole: state 10 has no line for the Tier 4 executive. For a removal (drop) the line reads `Time allowed for the Tier 4 executive, if a removal is meant: 30 minutes (Critical), 2 hours (Urgent), 1 day (Due or Routine).`. When any step waits, one more line under them:
  `A step that waits counts its time from the ticket record of the step before it, or from the Sync it waits for.`
- **Shorter after lines:** each reason keeps only what is its own ("Several" in the list below).
- **The end, in this order:** the resend line when it applies, the Sync line when any code rebuilds a file, `When all are done: ...`, and the sentence about records.
- **Too long:** stop before the reason that would pass 3,000 characters, never inside one, and count the closing lines in. Then, above a list of the rest:
  - all for one owner: `{N} more reasons, all for {owner}. The full text has the details.`, and each line is `{n}. <headline> (<code>)`;
  - owners differ: `{N} more reasons. The full text has the details.`, and a builder's line is `{n}. <headline> (<code>), for the builder`. State 10 draws this one;
  - a line whose owner is not the builder gives the step: `{n}. <headline> (<code>). Next, {owner}: <step>.`;
  - one left: `1 more reason, for {owner}. ...`; when none of their codes has a command, `Their details come with the next check.` in place of the last sentence.
- **Still too long** (not seen with real combinations): headlines only, as many as fit, `- and N more reasons`, and the first command only.
- Each kind of command is given once. `add()` keeps 8 places for a code and 40 in all; the rest are counted by code and added to that code's `and N more like these`, so line 1's count is of codes and stays right.

## The time lines

| Owner | Text |
|---|---|
| The builder | `Time allowed: 15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).` |
| The Tier 4 executive | `Time allowed: 30 minutes (Critical), 2 hours (Urgent), 1 day (Due or Routine).` |
| The Project Manager, the session manager | `Time allowed, counted from this record: 45 minutes (Critical), 2 hours (Urgent), 1 day (Routine). If the ticket is Due: by its due date, or 1 day if none is set.` |

- Several owners: `Time allowed for the builder: ...`, `Time allowed for the Project Manager, counted from this record: ...`. An owner whose only step waits: `counted from the step before it`, or no such words for the builder and the Tier 4 executive.
- A step that waits for another person's step or another release's Sync: `Time allowed, counted from <that record or Sync>: ...`. Each code's entry gives the words.
- "That Sync" in in-flight/sent is the byte-checked one: the Sync commit on the live mirror's main that carries the release, as its byte-check record on that release's ticket names it.

Sources: moves 21474 and 21475 (builder, Tier 4 executive); 21482 as amended by 21500 (Project Manager, session manager); 21500 and 21502 (steps that wait).

### Later, once main carries the window priority, due date and status

Not drawn and not built now (move 21500). The Project Manager's and session manager's line then gives the due time:

| Priority | Words |
|---|---|
| Critical | `Due by: {due} UTC, 45 minutes after this record (Critical).` |
| Urgent | `Due by: {due} UTC, 2 hours after this record (Urgent).` |
| Due, with a due date | `Due by: {due} UTC, the ticket's due date (Due).` |
| Due, the date already passed | `Due by: {due} UTC, 1 day after this record (Due; the ticket's due date had passed).` |
| Due, no due date | `Due by: {due} UTC, 1 day after this record (Due; no due date set).` |
| Routine | `Due by: {due} UTC, 1 day after this record (Routine).` |

Several owners: `Due from the Project Manager by {due} UTC, ...`. A step that waits keeps its window and what it counts from.

## The lines used again and again

| | Text |
|---|---|
| **Closing Z**: the zip changes | Then the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required. |
| **Closing P**: the zip stays the same | Then the builder pushes to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count. |
| **Sync line**, always above the push | If a file is rebuilt: before pushing, the builder ends "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync it was rebuilt on. |
| **Sync line, rebuild certain** (in-flight/sent, stale-copy, stale-base; one reason only) | Before pushing, the builder ends "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync the file was rebuilt on. |
| **Resend lines**, one under the other | This release was sent before but not merged, so its handover files are no longer on the branch.<br>Before any push: the builder merges main into the branch and, if deliveries/README.md conflicts, takes main's copy.<br>Before changing the zip or its json: the builder also removes releases/inbox/{stem}.zip and deliveries/{stem}.json, makes deliveries/README.md the same as main's, and adds releases/handover/{stem}.zip and {stem}.json again.<br>The handover zip and json are in git, in the commit before "Release {stem}.zip: sent by release-send.yml". |

With a resend, every command reads `releases/inbox/{stem}.zip`.

## The command lines

**zip check**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in:
python3 tools/page-audit/zipcheck.py {zip} --mirror "<mirror folder>" --session {me}
```

**claim**

```
To claim, the builder's session runs, once for each part:
python3 tools/page-audit/checkout.py claim "<file>::<part>" --change --why "<why>" --ticket {ticket} --release {stem}.zip
```

**write the lists**

```
To write them, a session with the mirror runs these on PR #{pr}'s branch, with main merged in:
python3 tools/page-audit/layover.py {zip} --mirror "<mirror folder>" --out "<empty folder>"
php tools/page-audit/service-defs.php --write "<that folder>/app"
```

**named test**

```
The test's output is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in. It needs the local test database (MariaDB, tools/test-db.json) and runs each test the way the release check does, its 120-second limit included:
python3 tools/page-audit/donewhen.py tests --zip {zip} --mirror "<mirror folder>" --test {test}
```

When a test listed has a longer limit (`LONGER` in donewhen.py, #2423), the sentence ends: `its time limit included:`

**chain test**

```
The test's output is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in. It needs the local test database (MariaDB, tools/test-db.json), runs the test the way the release check does, with and without the zip, and marks each failing check that is new:
python3 tools/page-audit/donewhen.py tests --zip {zip} --mirror "<mirror folder>" --test {test}
```

**map**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in:
python3 tools/page-audit/map_check.py {map} --mirror "<mirror folder>" --zip {zip}
```

**rules**

```
The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in:
python3 tools/page-audit/rules_check.py {map} --mirror "<mirror folder>" --zip {zip}
```

**compare, these files**

```
To check, a session with a full, current copy of the mirror runs this. It prints a file's name only if it changed:
git -C "<mirror folder>" diff --name-only "<commit of this zip's Sync>" origin/main -- {mpath}
```

**compare**

```
To check, a session with a full, current copy of the mirror runs this. It prints every file that changed; look for the zip's files in the list:
git -C "<mirror folder>" diff --name-only "<commit of this zip's Sync>" origin/main
```

`{zip}` is `releases/handover/{stem}.zip`. `{me}` is the builder's session from releases/handover/{stem}.json: without it the builder's own claims would read as blocks. When that file has `drops`,
`callers_checked` or `allow_pending`, add the same flag to the command, its value quoted by code for the shell (Python's `shlex.quote`): an FAQ question can have spaces, apostrophes and double quotes.
Example, with a made-up question: `Why doesn't "Open now" show my shop?` becomes `--drops 'Why doesn'"'"'t "Open now" show my shop?'`.
When several named tests are listed, `--test {test}` is repeated for each, on the one line. Each path is quoted with `shlex.quote`, like every other value.
`{mpath}` is each listed file's path in the mirror, each in double quotes.
Codes marked "none" hold nothing back, so they carry no command.

## Every code

40 codes in 48 forms. A form has its own name after a slash, in the record and the run log, so a test can tell them apart.

### in-flight/claim

- **From:** zipcheck.py; the holder is a claim
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: {release}` / `Session: {session}` / `Held since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which release goes first
- **After lines:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release the file. Once it is released, the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
  - [Sync line]
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Time, counted from:** the builder, from the ticket record that the file is released, or from the other release's Sync
- **Several:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release the file.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Command:** zip check

### in-flight/sent

- **From:** zipcheck.py; the holder is a pending delivery record
- **Headline:** another release that isn't live yet has the same file and goes first
- **Facts:** `File: {path}` / `Held by: {release}, already sent`
- **Next, the builder:** wait for its Sync, then rebuild each file listed on the newest live copy
- **Its time counts from:** that Sync, as the byte-check record on that release's ticket names it, or from the record that it was withdrawn
- **After lines:**
  - [Sync line, rebuild certain]
  - [Closing Z]
  - If the other release is withdrawn instead: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Several:**
  - The builder's time for this reason counts from that Sync, as the byte-check record on that release's ticket names it, or from the record that it was withdrawn.
  - If the other release is withdrawn instead: nothing more to do for this reason.
- **Command:** zip check

### in-flight/released

- **From:** zipcheck.py; main shows the claim released since
- **Headline:** another release had the same file, and has released it since
- **Facts:** `File: {path}` / `Was held by: {release}` / `Session: {session}` / `Held since: {since} UTC` / `Released: {released} UTC`
- **Next, the builder:** check whether each file listed has changed on live since this zip's Sync (command below)
- **After lines:**
  - If none has changed: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If one has changed: the builder rebuilds it on the newest live copy.
  - [Sync line]
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If none has changed: nothing more to do for this reason.
  - If one has changed: the builder rebuilds it on the newest live copy.
- **Command:** compare, these files

### in-flight/unread

- **From:** zipcheck.py; the holder can't be confirmed on main
- **Headline:** another release that isn't live yet has the same file
- **Facts:** `File: {path}` / `Held by: not shown (the command below shows it)`
- **Next, the builder:** run the command below and write the holder's name on this ticket
- **[Then]:** Then, if there is a holder, the Project Manager: say on this ticket which release goes first. **Its time counts from:** the builder's ticket record naming the holder
- **After lines:**
  - If the command finds no holder now: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - [Then]
  - If this release goes first: the Project Manager asks the holder, on its own ticket, to release the file. Once it is released, the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
  - [Sync line]
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Time, counted from:** the builder, from the ticket record that the file is released, or from the other release's Sync
- **Several:**
  - If the command finds no holder now: nothing more to do for this reason.
  - [Then]
  - If this release goes first: the Project Manager asks the holder, on its own ticket, to release the file.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Command:** zip check

### claimed

- **From:** zipcheck.py; send.py take_claims
- **Headline:** another session has claimed this part
- **Facts:** `File: {path}` / `Part: {name}` / `Claimed by: {session}` / `Claimed since: {since} UTC`
- **Next, the Project Manager:** say on this ticket which release goes first
- **After lines:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release its claim. Once it is released, the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
  - [Sync line]
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Time, counted from:** the builder, from the ticket record that the claim is released, or from the other release's Sync
- **Several:**
  - If this release goes first: the Project Manager asks each session listed, on its own ticket, to release its claim.
  - If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.
- **Command:** zip check

### unclaimed

- **From:** zipcheck.py
- **Headline:** the zip changes a part nobody claimed for it
- **Facts:** `File: {path}` / `Part: {name}`
- **Next, the builder:** claim each part listed (command below)
- **After lines:**
  - Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Command:** claim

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
- **Command:** none

### stale-copy

- **From:** zipcheck.py
- **Headline:** the zip would take out lines put live after it was built
- **Facts:** `File: {path}` / `Live lines it would take out: {count}`
- **Next, the builder:** rebuild each file listed on the newest live copy, with only this release's changes
- **After lines:**
  - [Sync line, rebuild certain]
  - [Closing Z]
- **Command:** zip check

### drop/name

- **From:** zipcheck.py
- **Headline:** the zip removes something that is live
- **Facts:** `File: {path}` / `Removed: {name}`
- **Next, the builder:** put back what is listed
- **After lines:**
  - [Closing Z]
  - If the removal is meant: the builder says so on this ticket, and the Tier 4 executive records a Prior Ruling Check there. Then the builder names what is removed in "drops" in releases/handover/{stem}.json and pushes. The zip is unchanged, but the removal needs a Tier 4 record.
- **Time, counted from:** the Tier 4 executive, if a removal is meant, from the builder's ticket record
- **Time, counted from:** the builder, from the record of that check
- **Several:**
  - If the removal is meant: the builder says so on this ticket, and the Tier 4 executive records a Prior Ruling Check there. Then the builder names what is removed in "drops" in releases/handover/{stem}.json. The removal needs a Tier 4 record, even if the zip is unchanged.
- **Command:** zip check

### drop/faq

- **From:** zipcheck.py
- **Headline:** the zip removes FAQ questions that are live
- **Facts:** `File: {path}` / `Questions removed: {count}`
- **Next, the builder:** put each question back
- **After lines:**
  - [Closing Z]
  - If the removal is meant: the builder says so on this ticket, and the Tier 4 executive records a Prior Ruling Check there. Then the builder names what is removed in "drops" in releases/handover/{stem}.json and pushes. The zip is unchanged, but the removal needs a Tier 4 record. A question with a comma in it can't be named there: the builder puts it back in this release.
- **Time, counted from:** the Tier 4 executive, if a removal is meant, from the builder's ticket record
- **Time, counted from:** the builder, from the record of that check
- **Several:**
  - If the removal is meant: the builder says so on this ticket, and the Tier 4 executive records a Prior Ruling Check there. Then the builder names what is removed in "drops" in releases/handover/{stem}.json. The removal needs a Tier 4 record, even if the zip is unchanged. A question with a comma in it can't be named there: the builder puts it back in this release.
- **Command:** zip check

### broken-caller

- **From:** zipcheck.py
- **Headline:** live code still calls a function the old way
- **Facts:** `File: {path}` / `Function: {name}`
- **Next, the builder:** keep the old arguments working, or change the callers in this zip
- **After lines:**
  - [Closing Z]
  - If every call has been checked and fits: the builder names the function in "callers_checked" in releases/handover/{stem}.json and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Several:**
  - If every call has been checked and fits: the builder names the function in "callers_checked" in releases/handover/{stem}.json.
- **Command:** zip check

### new-failure

- **From:** zipcheck.py; the id and title from audit.py
- **Headline:** the zip breaks a site rule
- **Facts:** `File: {path}, line {line}` / `Site check {rule}: {title}`
- **Next, the builder:** correct each place listed
- **After lines:**
  - [Closing Z]
- **Command:** zip check

### migration

- **From:** zipcheck.py
- **Headline:** a migration changes or removes data without saying so
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason", and name anything it drops under "removes"
- **After lines:**
  - [Closing Z]
- **Command:** zip check

### service-lists

- **From:** zipcheck.py
- **Headline:** the outside services' lists don't match their source
- **Facts:** none
- **Next, the builder:** write the lists again (commands below) and put the ones it changes in the zip
- **After lines:**
  - [Closing Z]
- **Command:** write the lists

### faq-file

- **From:** zipcheck.py
- **Headline:** new FAQ questions must each have their own file
- **Facts:** `File: {path}` / `New questions: {count}`
- **Next, the builder:** move each new question to its own file under app/ui/faq/
- **After lines:**
  - [Closing Z]
- **Command:** zip check

### ticket

- **From:** zipcheck.py; send.py
- **Headline:** release.json's ticket isn't open
- **Facts:** none
- **Next, the Project Manager:** reopen the ticket, or say on it which open ticket this release belongs to
- **After lines:**
  - If it was reopened: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If another ticket was named: the builder puts it in release.json and in "ticket" in releases/handover/{stem}.json, and pushes the new zip to PR #{pr}. That ticket needs its own start, Planning, design and Build records, and a Tier 4 record where one is required.
- **Time, counted from:** the builder, from the Project Manager's ticket record
- **Several:**
  - If another ticket was named: the builder puts it in release.json and in "ticket" in releases/handover/{stem}.json. That ticket needs its own start, Planning, design and Build records, and a Tier 4 record where one is required.
- **Command:** none

### named-test

- **From:** send.py
- **Headline:** a test this release names fails
- **Facts:** `Test: {test}`
- **Next, the builder:** run each test listed (command below) and correct what fails
- **After lines:**
  - If only the test changed: the builder pushes it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Command:** named test

### missing-tests

- **From:** send.py; package_gate.py
- **Headline:** a test this release names isn't in the repo
- **Facts:** `Test: {test}`
- **Next, the builder:** add each test file listed to PR #{pr}'s branch, under tools/<area>-tests/
- **After lines:**
  - [Closing P]
  - If release.json has the wrong name: the builder corrects it there and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If the ticket's Done when has the wrong name: the builder says so on this ticket, and the Project Manager corrects it there. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Time, counted from:** the Project Manager, from the builder's ticket record
- **Time, counted from:** the builder, from the Project Manager's ticket record
- **Several:**
  - If release.json has the wrong name: the builder corrects it there.
  - If the ticket's Done when has the wrong name: the builder says so on this ticket, and the Project Manager corrects it there.
- **Command:** none

### chain-test/fails

- **From:** send.py pipeline_check; the test ran
- **Headline:** the end-to-end chain test fails with this zip
- **Facts:** `Test: {test}` / `New failing check: {check}`
- **Next, the builder:** run the test (command below) and correct each new failing check
- **After lines:**
  - The test can also print checks that fail on live without this zip. They don't stop this release: the command marks the new ones.
  - [Closing Z]
- **Several:**
  - The test can also print checks that fail on live without this zip. They don't stop this release: the command marks the new ones.
- **Command:** chain test
- **A check that live runs and the zip's run doesn't** (#2423, move 21857): the check doesn't fail, so it is never called failing.
  - Fact line, in place of `New failing check: {check}`: `Missing with this zip: {check}` or `Skipped with this zip: {check}`. The public log says the same, in lower case.
  - Headline, only when no check newly fails: `the end-to-end chain test doesn't run every check with this zip`
  - Next, the builder: `run the test (command below) and correct what keeps each check listed from running and passing`
  - The line about checks that fail on live ends: `the command marks the ones that do.`
  - After [Closing Z]: `A missing check runs on live but not with this zip. A skipped one needs a tool that wasn't found: the test's output names it. If the command marks none: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.`. Several: its first two sentences only, after the line above.
  - The lead sentence above the command ends: `and marks each check that newly fails, is missing or is skipped:`
  - These words are used when at least one check is missing or skipped, also beside new failing ones. The rest is as above.

### chain-test/not-run

- **From:** send.py pipeline_check; no lib folder, or an OS error
- **Headline:** the end-to-end chain test couldn't run
- **Facts:** `Test: {test}`
- **Next, the session manager:** find out why the workflow couldn't run it, and put that right
- **After lines:**
  - Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
- **Time, counted from:** the builder, from the session manager's ticket record
- **Command:** none

### out-of-scope

- **From:** package_gate.py
- **Headline:** the zip has a file outside this release's scope
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out, or add it to "scope" in release.json if the ticket covers it
- **After lines:**
  - [Closing Z]
- **Command:** none

### runtime-paths

- **From:** package_gate.py
- **Headline:** the code reads a folder the live site doesn't keep
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** make the code read its data from a file or table that is on live, not from migrations, handoffs, tools or design
- **After lines:**
  - [Closing Z]
- **Command:** none

### stale-base

- **From:** package_gate.py
- **Headline:** a file in the zip has changed on live since it was built
- **Facts:** `File: {path}`
- **Next, the builder:** rebuild each file listed on the newest live copy
- **After lines:**
  - [Sync line, rebuild certain]
  - [Closing Z]
- **Command:** none

### removals

- **From:** package_gate.py
- **Headline:** the release removes a file with no ruling behind it
- **Facts:** `File: {path}`
- **Next, the Tier 4 executive:** record a Prior Ruling Check on this ticket, naming the decision the removal carries out
- **[Then]:** Then, if a decision covers the removal, the builder: add that decision to release.json as "prior_ruling". **Its time counts from:** the Tier 4 executive's ticket record
- **After lines:**
  - [Then]
  - If no decision covers it: the Tier 4 executive says so on this ticket, and the builder leaves the file in place.
  - In both cases, the builder then pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - [Then]
  - If no decision covers it: the Tier 4 executive says so on this ticket, and the builder leaves the file in place.
- **Command:** none

### failure-no-ticket

- **From:** rules_check.py failure_problems
- **Headline:** a failure would only be logged, and no ticket would open
- **Facts:** `File: {path}, line {line}`
- **Next, the builder:** make the code open a ticket at each line listed, with {intake}
- **After lines:**
  - The log line may stay.
  - [Closing Z]
- **Several:**
  - The log line may stay.
- **Command:** none

### not-site-path

- **From:** send.py guard
- **Headline:** the zip has a file that isn't part of the site
- **Facts:** `File: {path}`
- **Next, the builder:** take each file listed out of the zip; tests and notes go on PR #{pr}'s branch
- **After lines:**
  - [Closing Z]
- **Command:** none

### not-add-only

- **From:** send.py guard
- **Headline:** a migration changes a table instead of adding to it
- **Facts:** `File: {path}`
- **Next, the builder:** write the change as a new column or table
- **After lines:**
  - [Closing Z]
- **Command:** none

### data-reason

- **From:** send.py guard
- **Headline:** a migration changes live data with no reason given
- **Facts:** `File: {path}`
- **Next, the builder:** add the reason to release.json as "data_reason"
- **After lines:**
  - [Closing Z]
  - Changing live data always needs a Tier 4 record.
- **Several:**
  - Changing live data always needs a Tier 4 record.
- **Command:** none

### wrong-database

- **From:** send.py guard
- **Headline:** a migration names a table that lives in another database
- **Facts:** `File: {path}`
- **Next, the builder:** take the table out of the migration and add the change in code, in that table's own database
- **After lines:**
  - [Closing Z]
- **Command:** none

### map/item

- **From:** send.py map_problems
- **Headline:** the integration map doesn't match the release
- **Facts:** `Map: {map}` / `Item: {item}`
- **Next, the builder:** run the command below and correct each item listed, in the map or in the zip
- **After lines:**
  - If only the map changed: the builder pushes it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Command:** map

### map/no-file

- **From:** send.py map_problems
- **Headline:** the integration map isn't in the repo
- **Facts:** `Map: {map}`
- **Next, the builder:** add it to PR #{pr}'s branch as handoffs/{ticket}-map.json
- **After lines:**
  - [Closing P]
  - If release.json names another path: the builder corrects "map" there and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If release.json names another path: the builder corrects "map" there.
- **Command:** none

### rules

- **From:** send.py map_problems (rules_check.py)
- **Headline:** the release misses a rule that applies to it
- **Facts:** `Map: {map}` / `Rule {item}: {title}`
- **Next, the builder:** run the command below and correct what it names, in the map or in the zip
- **After lines:**
  - If only the map changed: the builder pushes it to PR #{pr}. The zip is unchanged, so its Build and Tier 4 records still count.
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Command:** rules

### base-not-provable

- **From:** package_gate.py
- **Headline:** the check couldn't tell whether live has changed since this zip was built
- **Facts:** none
- **Next, the builder:** check whether any file in the zip has changed on live since its own Sync (command below)
- **After lines:**
  - If none has changed: the builder ends "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the newest Sync, and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If one has changed: the builder rebuilds it on the newest live copy.
  - [Sync line]
  - If the zip changed: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Several:**
  - If none has changed: the builder ends "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the newest Sync.
  - If one has changed: the builder rebuilds it on the newest live copy.
- **Command:** compare

### no-sync-time

- **From:** package_gate.py
- **Headline:** the handover doesn't say which Sync the zip was built on
- **Facts:** none
- **Next, the builder:** end "note" in releases/handover/{stem}.json with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync the zip was built on
- **After lines:**
  - [Closing P]
- **Command:** none

### no-scope

- **From:** package_gate.py
- **Headline:** release.json doesn't say which files the release may change
- **Facts:** none
- **Next, the builder:** add "scope" to release.json: the files or folders the ticket covers
- **After lines:**
  - [Closing Z]
- **Command:** none

### no-tests

- **From:** package_gate.py
- **Headline:** release.json names no test
- **Facts:** none
- **Next, the builder:** add "tests" to release.json, or "no_tests_reason" saying why there can be none
- **After lines:**
  - [Closing Z]
- **Command:** none

### no-map

- **From:** send.py map_problems
- **Headline:** the release changes a page and names no integration map
- **Facts:** none
- **Next, the builder:** add handoffs/{ticket}-map.json to PR #{pr}'s branch and name it as "map" in release.json
- **After lines:**
  - [Closing Z]
- **Command:** none

### done-when

- **From:** send.py guard
- **Headline:** release.json has no Done-when check that can run before live
- **Facts:** none
- **Next, the builder:** write "done_when" in release.json as a page and the words it shows, or a test; or say in "done_when_live" why only live can show it
- **After lines:**
  - [Closing Z]
- **Command:** none

### missing-evidence

- **From:** package_gate.py
- **Headline:** release.json has no evidence
- **Facts:** none
- **Next, the builder:** add "evidence" to release.json: what was run or read, and what it showed
- **After lines:**
  - [Closing Z]
- **Command:** none

### switch

- **From:** send.py guard
- **Headline:** release.json names a switch that doesn't exist
- **Facts:** none
- **Next, the builder:** set "switch" in release.json to a switch on live or in the zip, or leave it empty
- **After lines:**
  - [Closing Z]
- **Command:** none

### name-used

- **From:** send.py
- **Headline:** the zip's name can't be used
- **Facts:** none
- **Next, the builder:** give the zip and its json a new name that was never sent before (letters, digits, ".", "_" and "-")
- **After lines:**
  - [Closing P]
- **Command:** none

### too-many-files

- **From:** send.py
- **Headline:** the zip has more than 400 files
- **Facts:** none
- **Next, the builder:** split it into releases that each fit, and name the ones still to come in "more" in release.json
- **After lines:**
  - [Closing Z]
- **Command:** none

### release-json

- **From:** send.py
- **Headline:** release.json is missing or can't be read
- **Facts:** none
- **Next, the builder:** put a valid release.json at the top of the zip; "more", if used, is a sentence naming what comes next
- **After lines:**
  - [Closing Z]
- **Command:** none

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
- **Command:** none

### team-ticket

- **From:** send.py fence_check
- **Headline:** this release isn't matched to an agent's brief that may be built
- **Facts:** none
- **Next, the Project Manager:** check that the ticket's brief is on the build list and isn't held for the Founder, and say so on this ticket
- **After lines:**
  - Once the brief may be built: if release.json already names the ticket in "team_ticket", the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If release.json has no "team_ticket": the builder adds the ticket's number there and pushes the new zip. The new zip needs new Build records, and a new Tier 4 record where one is required.
- **Time, counted from:** the builder, from the Project Manager's ticket record
- **Several:**
  - If release.json has no "team_ticket": the builder adds the ticket's number there.
- **Command:** none

### unclassified/new-ticket

- **From:** any exit with no code
- **Headline:** the check stopped it but gave no reason we can show (reason not classified)
- **Facts:** none
- **Next, the builder:** run the command below and correct each BLOCK it prints
- **After lines:**
  - If it prints a BLOCK and the zip changes: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If it prints a BLOCK and the zip doesn't change: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that ticket is done, the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - A ticket was opened to fix the release tool: "{ticket_title}". Its number shows in the Work queue shortly.
- **Time, counted from:** the Project Manager, from the builder's ticket record
- **Time, counted from:** the builder, from the record that closes that ticket
- **Several:**
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below.
  - A ticket was opened to fix the release tool: "{ticket_title}". Its number shows in the Work queue shortly.
- **Command:** zip check

### unclassified/no-ticket

- **From:** any exit with no code, when opening its ticket failed (added at Build; the content editor's words, move 21593)
- As unclassified/new-ticket, with this last line in place of "A ticket was opened …":
  - The ticket to fix the release tool couldn't be opened. Whatever the command prints, the Project Manager opens it: "{ticket_title}".
- Its first time line reads: `Time allowed for the Project Manager, counted from this record to open that ticket, and from the builder's ticket record to have this release wait on it: ` and the usual times.

### unclassified/open-ticket

- **From:** any exit with no code; the ticket is there already
- **Headline:** the check stopped it but gave no reason we can show (reason not classified)
- **Facts:** none
- **Next, the builder:** run the command below and correct each BLOCK it prints
- **After lines:**
  - If it prints a BLOCK and the zip changes: the builder pushes the new zip to PR #{pr}. The new zip needs new Build records, and a new Tier 4 record where one is required.
  - If it prints a BLOCK and the zip doesn't change: the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below. Once that ticket is done, the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.
  - A ticket to fix the release tool is already open: #{ticket_no} "{ticket_title}".
- **Time, counted from:** the Project Manager, from the builder's ticket record
- **Time, counted from:** the builder, from the record that closes that ticket
- **Several:**
  - If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below.
  - A ticket to fix the release tool is already open: #{ticket_no} "{ticket_title}".
- **Command:** zip check

Notes on the codes:

- **in-flight:** a holder with a pending delivery record is `sent`; a claim is `claim`. A sent release always goes first, so when both hold one file both reasons show. With several sent holders: `wait for the last of their Syncs`, and `If all are withdrawn instead`, and the time counts from `the record that the last of them was withdrawn`.
- **in-flight/released:** used only when main's history shows it. If the holder went live instead, the same Next is right: the file will have changed.
- **claimed on a shared file with no holder** is gone: `send.py` always names the parts it claims, so a handover can't reach it.
- **chain-test/fails:** the test is named once, then one line for each new failing check (`new` in `pipeline_check`), four at most, then `- and N more like these`.
  - **Safety rule:** a check's name is shown only when that exact text is in the test file on main. Otherwise it reads `not shown (the command below marks it)`: a name built while the test runs could carry private text.
  - A name is printed as `[step] name`, and the test file holds the step and the name as two PHP strings, with `\'` for an apostrophe. Compare each part, with those escapes undone; the printed line as a whole is never in the file. All 172 checks in the file today pass this.
  - **The test stopped before it named any check:** there is one line, `New failing check: none named (the test stopped first)`, and these words change:
    - Next, the builder: `run the test (command below) and correct what stops it`
    - the line `The test can also print checks that fail on live without this zip. …` is left out, and the lead sentence above the command ends `the way the release check does, with and without the zip:`
    - after `[Closing Z]`: `If the test stops without the zip too: the builder says so on this ticket, and the session manager corrects the test. Then the builder merges main into PR #{pr}'s branch and pushes. The zip is unchanged, so its Build and Tier 4 records still count.` With several reasons, only its first sentence, under the facts.
    - time lines: the session manager, counted from the builder's ticket record; the builder, counted from the session manager's.
  - A blank line stands above `Then the builder pushes the new zip` when this is the only reason.
  - Today `send.py` stops at this test with no other reason, so the forms with other reasons are for a later change.
- **failure-no-ticket:** `{intake}` is `SupportIntake::receive('system', …)` until `SupportIntake::failure()` is on live, then that. `rules_check.py` already tells which.
- **unclassified:** `{ticket_title}` is `A refusal in <tool> <function>() has no reason code`; without a known function, `A refusal in <tool> has no reason code`.

## The run log

The log is public and has no owner to address, so it says what and where, on one line each.

```
PR #{pr} ({stem}.zip) not sent (exit {rc}), {n} reason(s), {p} places
  <code>: <facts joined by commas; the headline when there are none>
Next: on ticket #{ticket}, https://traversence.com/admin/config/control?tab=development#wq-{ticket}
```

A fact the check can't confirm reads `not shown` and no more, since the log prints no command (added at Build; move 21593).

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
12. **Every Next has a time**, by the rulings above, and so has a step that waits.

## Suggestions only: they need a page change, out of scope here

- The records in "Sessions on it" don't break long words. The Thread below them does (`overflow-wrap:anywhere`).
- PR numbers, ticket numbers and the run could be links. The first line could be bold, and a command could be in a code box with a copy button.
- The page's header is in MST and the record in UTC. One zone would read better (R27).

## What r4 to r8 changed, and why

| Asked (move, number) | Taken? | Codes | States |
|---|---|---|---|
| 21518.1: flag values quoted by code | Yes, with an example | The command lines | none drawn |
| 21518.2: new failing checks by name, and a line about checks that fail on live (its words are r7's) | Yes, with the safety rule | chain-test/fails | 17, drawn for the first time |
| 21514.1, 21515, 21516.1, 21517.3: the Tier 4 executive's time says "if a removal is meant" | Yes; no line when the step is only in a listed reason | drop/name, drop/faq | 10 (line gone), 20 |
| 21514.2: a listed reason that isn't the builder's gives its Next | Yes | Several reasons | 10 |
| 21514.3, 21516.2: "Before pushing, the builder ends ..." where the rebuild is certain | Yes, one reason only. With several, the line serves them all and keeps its "If" | in-flight/sent, stale-copy, stale-base | 03, 13, 16 |
| 21514.5, 21515, 21517.1 and 2: the resend words on four lines, and "The handover zip and json are in git" | Yes | Resend lines | 16 |
| 21515, 21517.4: a blank line above the time lines for steps that wait | Yes, in every code that has them | in-flight/claim, in-flight/unread, claimed, drop/name, drop/faq, ticket, missing-tests, chain-test/not-run, team-ticket, unclassified/new-ticket, unclassified/open-ticket | 01, 05, 06, 12, 15, 18, 19 |
| 21515: "If the other release is withdrawn instead" | Yes | in-flight/sent | 03 |
| 21518: when the time starts if it is withdrawn | Yes, alone and with several reasons | in-flight/sent | 03 |
| 21513.1: "In both cases, the builder then pushes ..." | Yes | removals | 02 |
| 21513.3: "If none has changed:", "If one has changed:" | Yes | in-flight/released | 04 |
| 21513.2: "The removal needs a Tier 4 record, even if the zip is unchanged." | Yes, with several reasons | drop/name, drop/faq | 20 |
| **r5.** 21523: a blank line above "Then the builder pushes the new zip" | Yes | chain-test/fails | 17 |
| **r8.** 21546, 21547, 21548: one command, `donewhen.py tests --zip`, runs a failed test through the check's own code (r7 had it in `refusal_reasons.py`) | Yes, in place of every layover, copy, unzip, export and run line of r4 to r6 | named-test, chain-test/fails | 11, 17 |
| **r7.** 21527, 21537: a new failing check can be told from those that fail on live | Yes: the command marks the new ones, so one line serves every case | chain-test/fails | 17 |
| **r7.** 21523, 21524: a held-back check says where it is | Yes: "not shown (the command below marks it)", this field only | chain-test/fails | 17 |
| **r7.** 21546: the test stopped, and it stops without the zip too | Yes, with the builder's push after it and a time for each step | chain-test/fails | none drawn |
| **r7.** 21546: "with main merged in" | Yes, in every command run on the PR's branch | Every code whose command is zip check, map, rules, write the lists, named test or chain test | 01, 03, 05 to 11, 13, 16 to 20 |

States the same as r3: 00, 14 and 21.

State 17 was "a field left out" (new-failure with its line held back). It now draws chain-test/fails with one name held back, so it still shows that case.

Not taken: 21514.4, the byte-check source as its own sentence in 03 (not in the r4 request).
State 10 measures 2,802 characters (2,837 in r3). A second whole reason still doesn't fit.
