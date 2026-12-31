// tools/page-audit/live-read-words.mjs — sm-liveread-words (support move 636): a page's words in the run's log, for a session whose network
// can't fetch the run's artifact (its blob host is refused). With TO_LOG=1, live-read.mjs prints one block per page read:
//   === WORDS BEGIN <name> ===
//   WORDSB64 <i>/<n> <base64 of the page's text, UTF-8, at most 60,000 characters a line>
//   === WORDS END <name> ===
// <name> is the artifact's file name without .txt (letters, digits, . _ -). Base64, because GitHub's log masking turns '{' runs into ***
// (#151's lesson). Read back with tools/page-audit/live_read_words.py <run id> [<name>], which deletes the run's log once read (R7: live
// words leave the run only through the test accounts' read, and never stay in a log or a commit).
export const BEGIN = (name) => `=== WORDS BEGIN ${name} ===`;
export const END = (name) => `=== WORDS END ${name} ===`;
export const LINE = 60000;

export function wordsBlock(name, text) {
  const safe = String(name).replace(/[^A-Za-z0-9._-]+/g, '_');
  const b = Buffer.from(String(text ?? ''), 'utf8').toString('base64'); const n = Math.max(1, Math.ceil(b.length / LINE));
  const out = [BEGIN(safe)];
  for (let i = 0; i < n; i++) out.push(`WORDSB64 ${i + 1}/${n} ` + b.slice(i * LINE, (i + 1) * LINE));
  out.push(END(safe));
  return out;
}
