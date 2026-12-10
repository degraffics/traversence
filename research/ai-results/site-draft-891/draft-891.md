PLAN:
- Add one shared constant `MIRROR_LINE` to TaskCall holding the "already checked out at traverse-3way-sync/ … read it there, never clone it again" sentence, so no kind can lack it.
- In `briefFrom`, emit that constant for every kind (apply, verify and collect). The `--mirror` clause for `send.py` stays out of the constant and is added only for apply and verify, as a separate line.
- Assumes: the constant is built from the existing wording. It keeps the substrings 'traverse-3way-sync/' and 'never clone it again', which the test the apply session adds asserts for each kind.
- Assumes: the `Corrections::TYPES` change and the pm-task.yml step are follow-ups, not part of this draft.

FILES:
app/lib/TaskCall.php @ 107ba33465103e01

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public const BRIEF_MAX = 12000;
=======
    public const BRIEF_MAX = 12000;
    /**
     * Where the live mirror is, told to every kind of call so none can call it unreadable (#891, after #42's call): pm-task.yml has already
     * checked it out. One constant, so a kind added later can't lack it; the task-call test asserts it in the brief of each kind.
     */
    public const MIRROR_LINE = '- The live mirror is already checked out in this job at traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/): read it there; never clone it again.';
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'apply' || $kind === 'verify') $L[] = '- The live mirror is already checked out in this job at traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/): read it there, start every changed file from it, and pass --mirror traverse-3way-sync to send.py; never clone it again.';
=======
        $L[] = self::MIRROR_LINE;
        if ($kind === 'apply' || $kind === 'verify') $L[] = '- Start every changed file from the mirror, and pass --mirror traverse-3way-sync to send.py.';
>>>>>>> NEW
