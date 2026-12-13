PLAN:
No code change is made: the ticket's remaining work is verification, and the given files already match the brief.
- pw-install.sh: kept as is (npm retry, apt-lock wait, `install-deps chromium` once with no timeout, warning plus fallback to `playwright install chromium`, exit 1 only if the browser can't be had).
- The sudo gap: `npx playwright install-deps chromium` runs without sudo; Playwright's install-deps runs apt through sudo itself when it is not root, and the runner user has passwordless sudo. So no change. If it failed, the script falls back to the browser alone with a warning.
- Five workflows (read in full here): beforeafter.yml (one step), live-read.yml, pm-task.yml (the verify read step), search-probe.yml, site-checks.yml (two steps, daily and light). Each calls only `bash tools/page-audit/pw-install.sh`. No `timeout` around apt and no `install --with-deps` remains. The only text matching "timeout" in beforeafter.yml's Playwright step is `timeout-minutes: 8`, which bounds the whole step, not apt.
- No edits, so no OLD/NEW blocks. A change to a .github/workflows file would wait for Tier 4 review in any case.
For the applying session (not changed here):
- Add the tools test: `bash -n tools/page-audit/pw-install.sh`; a run with a stub `npx` where install-deps fails, expecting the warning and exit 0; a run where the browser install fails, expecting exit 1 (stub `sleep` and `npm`, and set PW_VERSION).
- Grep the five workflows for the single call (site-checks twice).
- Run live-read.yml on main, confirm it passes, and record the run id on the ticket.
Assumes: Playwright's `install-deps` runs apt through sudo itself when not root (stated in the brief, not checkable from these files).
Assumes: the runner user has passwordless sudo, as on GitHub-hosted ubuntu runners.
FILES:
CHANGES:
