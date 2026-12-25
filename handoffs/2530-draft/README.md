# #2530 6a draft (not a release)

Built on the live mirror 04e0394. The test runs against a site copy with release 1 (#2525) stood in by test scaffolding only, so `SupportQueue.php` is not here; once #2525 is live this is rebased on its copy and zipped. `releases/support-intake-map.json` already holds the staff block, byte-equal to `app/data/support-intake-map.json` here.

SupportRun.php.diff (startTask: a test ticket starts no run) and SupportQueue.php.diff (nextInOrder: a test ticket never takes the turn) are diffs on the live copy; SupportQueue.php.diff also holds the #2525 stand-in (marked STAND-IN, around open()), which is never shipped.
