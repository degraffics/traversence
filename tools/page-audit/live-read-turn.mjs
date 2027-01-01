// tools/page-audit/live-read-turn.mjs — sm-liveread-concurrency (incident 2027-01-01 16:41): parallel live reads, one sign-in at a time.
// CTO move 3533 lets by-hand reads run side by side (each in its own concurrency group, nothing pending cancelled). Each one signed
// the same test login in afresh, within seconds of the others, so their two-step codes collided and the site's sign-in limit locked the
// login ("Too many tries", 15 minutes) and every read after it failed. A job-level concurrency group can't serialize them: GitHub keeps
// one pending run per group and cancels the rest (what 3533 fixed). So each run takes its turn here: it waits while any earlier live-read
// run (a smaller run id) that signs in hasn't finished its sign-in step, then signs in. The reads themselves still run in parallel.
// Pure decisions (blockers, lastStep, throttle back-off) are exported for tools/workflow-tests/test_live_read_concurrency.py.

export const SIGNIN_STEP = 'Sign in (one run at a time)';   // live-read.yml's step name: the turn is read from it
const NO_SIGNIN = /^Live read (report|expected)\b/;   // run-name "Live read <read> <call>": these reads sign nothing in

/** Earlier runs still ahead of mine: [{id, why}] from the runs list and each run's jobs (jobsOf(id) -> jobs[]). */
export async function blockers(runs, jobsOf, myId) {
  const out = [];
  for (const r of runs.filter((r) => r.id < myId && r.status !== 'completed' && !NO_SIGNIN.test(r.display_title || r.name || '')).sort((a, b) => a.id - b.id)) {
    const jobs = await jobsOf(r.id);
    const job = (jobs || []).find((j) => j.name === 'read');
    if (!job) { out.push({ id: r.id, why: 'not started' }); continue; }
    if (job.status === 'completed') continue;
    const step = (job.steps || []).find((s) => s.name === SIGNIN_STEP);
    if (!step || step.status !== 'completed') out.push({ id: r.id, why: step ? 'signing in' : 'before its sign-in' });
  }
  return out;
}

/** The latest two-step step (30 s) an earlier run's sign-in step ended in: a code from it would be refused as used. */
export function lastStep(jobsList) {
  let last = 0;
  for (const jobs of jobsList) for (const j of jobs || []) for (const s of j.steps || []) {
    if (s.name === SIGNIN_STEP && s.completed_at) last = Math.max(last, Math.floor(Date.parse(s.completed_at) / 30000));
  }
  return last;
}

/** How long to wait before try n (1-based) after the site said its limit holds `held` seconds; null once past the budget. */
export function backoff(held, n, spent, budget, tries = 3) {
  if (n > tries) return null;
  const s = Math.max(1, held) + 15 * 2 ** (n - 1);   // the stated time, then a growing margin (15, 30, 60 s)
  return spent + s <= budget ? s : null;
}

/** GitHub's API, read only (actions: read), with the run's own token. */
export function github(repo = process.env.GITHUB_REPOSITORY, token = process.env.GITHUB_TOKEN, api = process.env.GITHUB_API_URL || 'https://api.github.com') {
  const get = async (path) => {
    const r = await fetch(`${api}/repos/${repo}${path}`, { headers: { Authorization: `Bearer ${token}`, Accept: 'application/vnd.github+json', 'User-Agent': 'traversence-live-read' } });
    if (!r.ok) throw new Error(`GitHub API ${path.split('?')[0]} answered HTTP ${r.status}`);
    return r.json();
  };
  return {
    runs: async () => (await get('/actions/workflows/live-read.yml/runs?per_page=50')).workflow_runs || [],
    jobs: async (id) => (await get(`/actions/runs/${id}/jobs?per_page=20`)).jobs || [],
  };
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** Wait for this run's turn to sign in (bounded). Returns {waited, step, ok}; ok false when the bound ran out first. */
export async function waitTurn({ myId = Number(process.env.GITHUB_RUN_ID || 0), gh = github(), maxS = 900, log = console.log } = {}) {
  const t0 = Date.now(); let said = '', every = 15000, last = 0;
  for (;;) {
    let ahead;
    try {
      const runs = await gh.runs(); const cache = {};
      const jobsOf = async (id) => (cache[id] ??= await gh.jobs(id));
      ahead = await blockers(runs, jobsOf, myId);
      last = lastStep(Object.values(cache));
    } catch (e) {   // the API can't be read: go on, the sign-in's own back-off still guards the limit
      log(`::warning::sign-in turn: ${String(e.message || e).slice(0, 120)}; signing in without waiting for a turn`);
      return { waited: Math.round((Date.now() - t0) / 1000), step: last, ok: true };
    }
    const waited = Math.round((Date.now() - t0) / 1000);
    if (!ahead.length) { if (waited) log(`sign-in turn: mine after ${waited} s`); return { waited, step: last, ok: true }; }
    if (waited >= maxS) return { waited, step: last, ok: false, ahead };
    const now = ahead.map((a) => `${a.id} ${a.why}`).join(', ');
    if (now !== said) { log(`sign-in turn: waiting for earlier read${ahead.length > 1 ? 's' : ''} ${now}`); said = now; }
    await sleep(every); every = Math.min(every + 5000, 30000);   // at most a few API calls a minute per waiting run
  }
}
