# #2383 build: gated releases go out without a person

Ticket #2383 (move 21132). Planning Go: move 21166 (PM), on plan r3 (move 21165). The plan is the PM's option (c) (move 21159), with the ADR manager's r2 conditions (21163) and the CTO's r2 conditions (21164).

## What this build adds (machinery only, no site page, so no design gate)

| Done-when | What | Check |
|---|---|---|
| 1 (rewritten in 21159) | `.github/workflows/release-send.yml` and `tools/page-audit/release_send.py`. A builder hands a release over on a claude/ PR as `releases/handover/<stem>.zip` and `<stem>.json` (`ticket`, `note`, `session`, plus optional `drops`, `callers_checked`, `allow_pending`, `team_ticket`). The workflow runs send.py's door, holding MIRROR_READ_TOKEN. It merges the PR through `land.py` (head sha pinned) once every gate on the ticket is Go. | `tools/workflow-tests/release_send_test.py`, `tools/rules-tests/test_session_hooks.py` (ReleaseSendOnly) |
| 2 | `tools/test-db.json` (committed, loopback only), `tools/test-db.local.json` (gitignored), `tools/page-audit/testdb.py`, `tools/test-db.php`. Precedence is env, then the local file, then the committed file, one group at a time. send.py's chain test and donewhen's named tests use them, and so do the 30 support-step5 PHP tests. The never-matching `MYSQL_TEST_DSN=*` allow rule is removed. | `tools/workflow-tests/test_db_config_test.py` |
| 3 | Gates come from the git history of `releases/queue-moves.json`, latest record per gate. Recorded with `queue.py record <id> decision --gate planning\|adr\|build\|tier4 --verdict go\|nogo [--sha <zip sha256>]`. Design gates come from DesignGate's own records (approve/notpage). Build and Tier 4 must cite the zip's sha256. Planning and Tier 4 must come from a session other than the builder's. Tier 4 is required only when the release is high-risk: data_reason, drops, a migration, a send.py PIPELINE file, or release.json `high_risk`. | `tools/workflow-tests/gates_test.py` (fixtures: #2379's gates re-recorded with the new fields) |
| 4 (live) | `tools/page-audit/no_person.py <ticket>`: release-send's "Sent and merged by code" record, `merged_by` github-actions[bot], the Live byte-checked record, and the session manager's record "no person: 0 permission_response events in <session>". | the first release through the workflow |

## The way back

`releases/rules.json` `session_hooks.release_send_only` is **false** in this build. While it is false, sessions still send as before, and the hook's new refusals and handover start text stay off. The session manager flips it to true once the first release through release-send.yml is Live; setting it back to false undoes it. A merged release is withdrawn on staging, or reverted by a PR.

## Known limits (for the Tier 4 session, move 21166)

- The named tests a PR carries run inside the job that has the private mirror on disk. Mitigations:
  - no secret and no git credential during that step;
  - main's tools are restored afterwards, and `core.hooksPath` is set to /dev/null;
  - the job fails if any file outside send.py's outputs changed.

  A malicious test could still print mirror files into the public log. This is the same exposure as beforeafter.yml today, limited to same-repo claude/ branches.
- `queue.py --as` / `QUEUE_AS` lets any session record under any role, so the adr and build gates' independence is a convention.
- main has no branch protection, so the session hook is the only fence.
- This ticket's own PR changes `.github/`, so the workflow token can't merge it. It is merged once, the old way.
- The gate check doesn't cross-check that the site applied a gate move rather than refused it.
- Not run here: the support-step5 tests against MariaDB with no environment set (no MariaDB in this session); they run in CI under site-test-setup.

## What the system learned

- An env-prefixed command (`MYSQL_TEST_DSN='…;…' python3 …`) never matches a `Bash(VAR=* cmd *)` allow rule when the value holds `;`, because the shell reads it as two commands. Config belongs in a file the tool reads.
- `degraffics/traversence` is public. Any workflow export (artifact, log, ref) of the private mirror publishes it, so a mirror-read workflow is not a read-only path.
- This session's proxy refuses artifact downloads (blob.core.windows.net).
- A one-repo cloud session reads `.claude/settings.json`: its SessionStart hook ran here, and `queue.py record` ran with no prompt.
- `git log -G` on the queue file finds a ticket's moves after the 6-hour trim, as long as each move is appended (as queue.py does).
