# "main by PR": the Founder's steps, in order

Support ticket `sm-main-writer-apps` (#562, move 3425). Builder, session `session_01CXLi5hgusLdQozcA9qgnrN`, 2027-01-01. The plan is
the CTO's: move 2664 (the finding), move 3229 (C) (the revised order and the bypass list), move 3308 (the switch advisory, closed by
`sm-queue-switch-fold`, move 3423). Nothing here has been changed by an agent. Each step is a GitHub or `.env` setting only the
Founder makes, with how to undo it and what to check after it.

**Before step 1, the code is in place:**

- **The records fold is on.** `releases/rules.json` `session_hooks.records_fold` is `true` on main (2027-01-01). So the sessions'
  records reach main as github-actions, not as degraffics.
- **The site release `site-app-token-562` is live** (PR #3154). `DocsRepo` writes as the site's own GitHub App once its `.env`
  names are set. Until then it writes with `GITHUB_DOCS_TOKEN`, as today.
- **The workflows PR is merged** (the guard-rail PR, "main-writer"). Each job that pushes to main (the list below) pushes as the
  records-writer app once `RECORDS_WRITER_APP_ID` is set. Until then it pushes with `GITHUB_TOKEN`, as today.

Until step 6, nothing changes on the site or in any workflow.

---

## Step 1. Administration and the Claude GitHub App (closes (c) in move 2664). This can't be done as written

**What GitHub allows.** Open https://github.com/settings/installations, then Claude, then **Configure**. The page lists the app's
permissions and lets you choose its repositories, or uninstall it. It has no control to take one permission away. Only the app's owner
(Anthropic) sets what the app asks for, and an installer can only accept that set or uninstall the app. The CTO's refinement in 3229
(B) still holds: the sessions' token is the app's user-to-server token, so what it can do is capped both by the app's permissions and
by the role of the account it acts for. That account is **degraffics**, which is the repository's admin.

**What would close it.** This is a Founder decision (Tier 5), and it is open:
- **(a)** Connect the Claude sessions through a separate GitHub account that has only the **Write** role on
  `degraffics/traversence` and `degraffics/traverse-3way-sync`. Add it at
  https://github.com/degraffics/traversence/settings/access and https://github.com/degraffics/traverse-3way-sync/settings/access,
  then connect it at https://claude.ai/connect-github. A Write-role token can't edit rulesets, protection or secrets, whatever the
  app asks for. It would also let the ruleset name the sessions' pusher apart from degraffics.
- **(b)** Keep degraffics. Then (c) stays closed only by the session hooks (`align.py pre` refuses a session's `gh api` writes to
  rulesets, protection and secrets), as Release & QA's ceiling says.

- **Undo (a):** remove that account at the two `settings/access` pages above and reconnect degraffics at https://claude.ai/connect-github.
- **Check after (a):** in a new session, `gh api repos/degraffics/traversence --jq .permissions` shows `"admin": false`. Also
  `gh api repos/degraffics/traversence/rulesets/30449394 -X PUT` is refused with 403 or 404, but only run that if the hook allows it.

## Step 2. Cut the site's PAT (`GITHUB_DOCS_TOKEN`) to Contents only

Open https://github.com/settings/personal-access-tokens, then the token in `.env` as `GITHUB_DOCS_TOKEN`, then **Edit**:
- Repository access: **Only select repositories**: `degraffics/traversence`.
- Repository permissions: **Contents: Read and write** (GitHub adds **Metadata: Read** itself). Set everything else to **No access**.

**What this stops:** `GitHubSecrets` (the site writing `CHECK_ACCOUNTS` to Actions secrets) needs **Secrets: Read and write**.
Without it, the test accounts' block falls back to the one-time block a person copies, as `TestAccounts` already does. Keep **Secrets: Read
and write** only if you want the site to keep writing that secret. Everything else the PAT does keeps working:
- `repository_dispatch`, through `AuditClock` and the task calls, needs Contents write.
- The reads of this public repository are covered by Metadata and Contents.

- **Undo:** the same page. Give back the permissions it had. The token's value doesn't change, so `.env` is untouched.
- **Check after:** the site's Releases page still takes a build from `releases/inbox/` (its inbox listing is a Contents read). The
  next release record commit on main still lands. After step 6, the PAT is only the fallback for writes.

## Step 3. Create the two GitHub Apps

Create each at https://github.com/settings/apps/new, owned by degraffics.

**3a. The site's app**, for example "Traversence site":
- Homepage URL: `https://traversence.com`. Webhook: untick **Active** (no webhook).
- Repository permissions: **Contents: Read and write**. Metadata: Read is added by GitHub. Set nothing else.
- Where it can be installed: **Only on this account**. Create it.
- On its page, https://github.com/settings/apps/<its slug>, note the **App ID**. Then **Generate a private key**: a `.pem` file downloads.
- **Install App**, then degraffics, then **Only select repositories**: `degraffics/traversence`. The installation's number is the
  last part of its URL, https://github.com/settings/installations/<number>.

**3b. The records-writer app**, for example "Traversence records writer":
- The same settings: Contents **Read and write** only, no webhook, only on this account. Installed only on
  `degraffics/traversence`. Note its App ID and generate its private key.

- **Undo:** each app's page, https://github.com/settings/apps/<slug>, then **Advanced**, then **Delete GitHub App**. Uninstalling it at
  https://github.com/settings/installations is enough to stop it.
- **Check after:** https://github.com/settings/installations lists both apps. Each shows "Read and write access to code" and only
  `degraffics/traversence`.

## Step 4. Give each app its settings

**4a. The site's app, in `.env`** (the Founder only; agents never write `.env`). Open https://my.bluehost.com/hosting/app, then cPanel,
then **File Manager**.
- Upload the site app's `.pem` to the folder that holds `.env`, which is outside `public_html`. Set its permissions to `0600`.
- Add three lines to `.env`:
  - `GITHUB_SITE_APP_ID=<the site app's App ID>`
  - `GITHUB_SITE_APP_KEY_FILE=<the .pem's absolute path, as File Manager shows it>`
  - `GITHUB_SITE_APP_INSTALLATION_ID=<its installation number>`. This one is optional. Without it, the site looks the number up.
- Keep `GITHUB_DOCS_TOKEN` as it is. It is the fallback while the app is being proven.
- **Undo:** delete the three lines. The site is back on `GITHUB_DOCS_TOKEN` at its next request. The kept token in
  `app/storage/docs/site-app-token.json` is no longer used once the app id is gone.
- **Check after:** the next release record or delivery record the site writes on main, https://github.com/degraffics/traversence/commits/main/deliveries,
  shows the app as its author ("<app name>[bot]"), not degraffics. If it still shows degraffics, the app gave no token and the site
  fell back. The usual causes are a wrong key path or the app not being installed on the repository. The site asks it again after 5 minutes.

**4b. The records-writer app, in this repository's Actions settings.** Do these in this order. The variable goes last, because it is
the switch.
1. Create the environment at https://github.com/degraffics/traversence/settings/environments/new, named exactly `records-writer`.
   - Under **Deployment branches and tags**, choose **Selected branches and tags** and add the rule `main`.
   - Under **Environment secrets**, add **`RECORDS_WRITER_KEY`**: paste the whole content of the records-writer app's `.pem`.
   - Add no required reviewers. The writers run unattended.
2. Add the repository variable at https://github.com/degraffics/traversence/settings/variables/actions/new. **`RECORDS_WRITER_APP_ID`**
   = the records-writer app's App ID.

- **Undo:** delete the variable at https://github.com/degraffics/traversence/settings/variables/actions. Every workflow job is back
  on `GITHUB_TOKEN` at its next run, and the environment and key can stay. To remove them too, use
  https://github.com/degraffics/traversence/settings/environments, then `records-writer`, then **Delete environment**.
- **Check after:** the next run of records-fold.yml, https://github.com/degraffics/traversence/actions/workflows/records-fold.yml,
  runs its job **fold-app**, not **fold**. Any main-writing run's log shows "Pushes from this job go as the records-writer app." The
  commits on main from the workflows show "<app name>[bot]" as the pusher: https://github.com/degraffics/traversence/activity?ref=main.
  If a run's log shows the warning "the records-writer app gave no token", the key or the installation is wrong. That job still
  pushed with `GITHUB_TOKEN`.
- **Note for the CTO:** pushes made with the app's token start workflows, which `GITHUB_TOKEN` pushes never did. So a push from
  release-send or the fold to `releases/*-moves.json` or `deliveries/*.json` now starts release-send.yml, claims-on-live.yml and
  support-live-read.yml by their `push:` triggers, as the site's pushes already do. Each of those workflows runs one at a time and
  records a refused head once, so a chain stops when nothing is new. Watch the first hour's runs for a loop.

**The jobs that switch** (each has `environment: ${{ vars.RECORDS_WRITER_APP_ID != '' && 'records-writer' || '' }}` and the
`.github/actions/main-writer` step after its checkout): beforeafter `check`; claims-on-live `return`; gauge-requests `read`;
heartbeat `beat`; lexicon-demonyms `build`; pm-run `read`, `triage`, `triage-batch`, `review`, `apply`, `deliver`, `plan`, `end`;
pm-task `gate`, `task`, `report`; release-send `pick`, `land`; run-failures `record`; search-probe `probe`; site-audit `audit`;
site-checks `checks`, `light`; support-live-read `start`, `ticket`; support-task `task`. records-fold keeps its own `fold`/`fold-app`.
claude.yml (the Claude app's assistant on comments) doesn't switch. Under the ruleset it reaches main only through a PR.

## Step 5. Default workflow permissions: read

Open https://github.com/degraffics/traversence/settings/actions, then **Workflow permissions**. Choose **Read repository contents and
packages permissions** and untick **Allow GitHub Actions to create and approve pull requests**. Save.

Every workflow here declares its own permissions except queue-ping and release-ping, which only call the site
(`tools/workflow-tests/test_main_writer.py` `test_default_read_is_safe`). So nothing that writes today loses its write. A workflow that a
`claude/` branch adds or edits, and that runs on its own `pull_request`, gets a read-only `GITHUB_TOKEN` unless it asks for more.
A workflow that asks for more still gets it: step 6 is what stops that reaching main.

- **Undo:** the same page. Choose **Read and write permissions**.
- **Check after:** the next scheduled site-checks or heartbeat run succeeds and its commit lands on main.

## Step 6. Add the "main by PR" ruleset

Only after steps 3 and 4 have been checked (both apps seen as pushers on main). Open
https://github.com/degraffics/traversence/settings/rules/new?target=branch.
- Name: `main by PR`. Enforcement: **Active**. Target branches: **Include default branch**.
- **Bypass list:** add the two apps only, the site's app and the records writer, each set to **Always allow**. Don't add degraffics,
  the Repository admin role, GitHub Actions or the Claude app (3229 (C)).
- Rules: **Require a pull request before merging**, with 0 required approvals, so release-send and the sessions' own merges of
  approved PRs (R19) still work by code. Tick **Require review from Code Owners** only once `.github/CODEOWNERS` is on main (2664's
  `/.github/workflows/ @degraffics`, `/releases/handover/ @degraffics`), which is a separate PR. Keep ruleset 30449394's "protect
  main" (deletion, non-fast-forward) as it is.

- **Undo:** https://github.com/degraffics/traversence/settings/rules, then `main by PR`. Set Enforcement to **Disabled**, or delete it.
- **Check after** (within the hour):
  - A session's raw `git push` to main is refused by GitHub, as well as by the hook.
  - The site's next record lands on main as its app.
  - records-fold lands a session's move as the records writer.
  - release-send merges a handover PR.
  - https://github.com/degraffics/traversence/actions shows no run failing on "protected branch".
  - If a job pushes with `GITHUB_TOKEN` (its log shows the app warning), its push is refused. Fix its key or installation
    (step 4b), then run it again.

---

## What the system learned

- An installer can't narrow a third-party GitHub App's permissions. Only its owner can. A user-to-server token is capped by the
  account's role too, so lowering the role of the account a session acts for is what takes its admin away.
- A job's `environment:` can be an expression, and an empty result runs the job with no environment (throwaway probe run
  53133929488, 2027-01-01, on branch `claude/env-expr-probe-562`; a session can't delete a branch, so it stays until someone
  removes it at https://github.com/degraffics/traversence/branches). So one workflow file serves both sides of a settings switch,
  without a second job.
- actions/checkout v4 keeps its credential in `.git/config`, and v6 in an included file. A later credential swap has to clear both.
