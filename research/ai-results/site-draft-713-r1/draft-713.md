PLAN:
- Add a launch-gate streak to tools/page-audit/paths.mjs: after the history is written, compute for each launch id (every 1A town path of kind town, plus plan-buy, shop-buy, market-buy, each as who "guest" for town paths and "member" for buys) the count of consecutive most recent runs where the path's status was "passed".
- A run where the id is absent from history, or its status is skipped, waits, stuck, issues or failed, ends the streak. So a skipped sandbox run never counts, which is the R29-safe behaviour.
- Add streak and gate2_green (true only when every launch id has streak>=5) to paths.json (written after the history, so the OUT write moves below the history block) and print a "Gate 2" table in paths.md.
- paths-staging.mjs: no change. The buy runners already stop before the card unless Test mode shows (payInCart, the notest stuck, status "stuck", not passed), and market-buy always ends stuck, so it cannot count yet. A skip comes from w.skip (status "skipped") or from the "waits" results, which are left out of history.
- Assumes: the "needed streak" of 5 is the ticket's number. Per the Limits rule it should be a Thresholds setting, but this is tooling (no PHP), so it is an env var PATHS_GATE_RUNS defaulting to 5 with its source (ticket #713, decisions/0181 §1 item 2) in a comment.
- Assumes: the history entries have the shape {at, run, paths:[{id, who, status}]} as written in this file.
- Tests (tools/path-checker-tests) are added by the applying session, as stated.

FILES:
tools/page-audit/paths.mjs @ bd6aa127d0e38b09

CHANGES:
=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health };
writeFileSync(OUT, JSON.stringify(data, null, 1));
=======
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health };
>>>>>>> NEW
=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
hist = hist.slice(-60);
writeFileSync(HIST, JSON.stringify(hist, null, 0).replace(/\},\{"at"/g, '},\n{"at"'));
=======
hist = hist.slice(-60);
writeFileSync(HIST, JSON.stringify(hist, null, 0).replace(/\},\{"at"/g, '},\n{"at"'));

// Launch gate 2 (decisions/0181 §1 item 2): green N runs in a row. N = 5 from ticket #713 / decisions/0181 §1.
const GATE_RUNS = +(process.env.PATHS_GATE_RUNS || 5);
// the consecutive most recent runs where the path passed; a run without it, skipped, stuck, issues or failed ends the streak
const streakOf = (id, who) => { let n = 0; for (let i = hist.length - 1; i >= 0; i--) { const p = (hist[i].paths || []).find(x => x.id === id && x.who === who); if (p && p.status === 'passed') n++; else break; } return n; };
const GATE_IDS = [...LAUNCH.map(d => [d.id, d.who[0]])];
const gate = GATE_IDS.map(([id, who]) => ({ id, who, streak: streakOf(id, who) }));
data.gate2 = { needed: GATE_RUNS, paths: gate, gate2_green: gate.length > 0 && gate.every(g => g.streak >= GATE_RUNS) };
writeFileSync(OUT, JSON.stringify(data, null, 1));
>>>>>>> NEW
=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
L.push('', '## Guide paths', '', `${GUIDE_TOTAL} live guide
=======
if (data.gate2.paths.length) {
  L.push('', '## Launch gate 2: green in a row', '', `decisions/0181 §1 item 2: every path below passed ${GATE_RUNS} runs in a row (a skipped or waiting run doesn't count). Gate 2 green: **${data.gate2.gate2_green ? 'yes' : 'no'}**. The Tier 4 review is recorded on the ticket before any live release.`, '', '| Path | Streak | Needed |', '|---|---|---|');
  for (const g of data.gate2.paths) L.push(`| ${esc(g.id)} | ${g.streak} | ${GATE_RUNS} |`);
}
L.push('', '## Guide paths', '', `${GUIDE_TOTAL} live guide
>>>>>>> NEW
