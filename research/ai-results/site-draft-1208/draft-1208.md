PLAN:
- live-read.mjs: the sign-in (staffIn inside the try) is wrapped so a final unreachable sign-in exits 3 with a one-line cause (bot check 409 humans_ / refused / timeout) before the ::error::. Exit 2 stays the reader-empty code, and the later "sent back to sign in" fail stays exit 1.
- outcome.py main 'read': READ_OK=3 maps to MACHINERY_SITE with the cause appended. The cause comes from an optional env READ_CAUSE; when the workflow does not pass it, the line is unchanged. MACHINERY_SITE's leading words are unchanged, so TaskCall::machinery still reads 'site-unreachable'.
- Assumes: pm-task.yml's 'read' step sets READ_OK to the live read's exit code (0 for success, 2 for the reader, 3 new). The workflow is out of scope, so READ_CAUSE is not set by it; I read it with a default of ''. Any other nonzero READ_OK today falls to the execution-file path as before.
- Assumes: check-kit.mjs staffIn throws on an unreachable sign-in, with a message carrying the cause text. I only classify the message, so a differently worded one falls back to "unreachable".
- Assumes: TaskCall::machinery matches 'live site could not be read' anywhere in the detail, so an appended cause does not break it.
- Tests: not written here. The apply session adds READ_OK 0/2/3 cases to tools/pm-task/test_outcome.py and keeps G15 green.

FILES:
tools/pm-task/outcome.py @ 806eb21d3ba54d14
tools/page-audit/live-read.mjs @ 4cebab8eaded6e4c

CHANGES:
=== tools/pm-task/outcome.py ===
<<<<<<< OLD
        if os.environ.get('KIND') == 'verify' and os.environ.get('READ_OK') in ('0', '2'):
=======
        if os.environ.get('KIND') == 'verify' and os.environ.get('READ_OK') in ('0', '2', '3'):
>>>>>>> NEW
<<<<<<< OLD
            status, line = 'failed', MACHINERY_READER if os.environ.get('READ_OK') == '2' else MACHINERY_SITE
=======
            status, line = 'failed', MACHINERY_READER if os.environ.get('READ_OK') == '2' else MACHINERY_SITE
            cause = re.sub(r'\s+', ' ', os.environ.get('READ_CAUSE', '')).strip()[:120]
            if os.environ.get('READ_OK') == '3' and cause:   # live-read.mjs exit 3: the final sign-in was unreachable; its one-line cause, after the unchanged leading words
                line += ' (cause: %s)' % cause
>>>>>>> NEW

=== tools/page-audit/live-read.mjs ===
<<<<<<< OLD
  await staffIn(ctx, exec);
  let refused = 0;
=======
  try { await staffIn(ctx, exec); } catch (e) {
    // the final sign-in could not reach the site (check-kit's reaching() already retried it): exit 3, not 1, with a one-line cause,
    // so outcome.py maps it to the machinery's 'site-unreachable' with the cause (exit 2 stays the reader-empty code)
    const msg = String((e && e.message) || e).replace(/\s+/g, ' ').slice(0, 200);
    const cause = /humans_|409/.test(msg) ? 'bot check (409 humans_)' : /refused|ECONNREFUSED/i.test(msg) ? 'connection refused' : /time(d)?[ -]?out|ETIMEDOUT/i.test(msg) ? 'timeout' : 'unreachable';
    console.log(`live read: the live site could not be read: ${cause} (${msg})`);
    console.log(`::error::The live read could not sign in: ${cause}.`);
    process.exit(3);
  }
  let refused = 0;
>>>>>>> NEW
