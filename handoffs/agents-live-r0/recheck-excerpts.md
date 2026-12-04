# Excerpts of app/lib/TeamRunner.php as release #425 ships it (grep -n), for the Release & QA re-check

```
212:    public const RETENTION_QUIET_DAYS = 3;
680:    public static function applies(PDO $pdo, string $step, array $t): bool
684:        if ($step === 'gate') return $tk === 'work' && $sg === 'planning' && !self::openProposal($pdo, (int) $t['id'], 'gate')
691:            && !self::openProposal($pdo, (int) $t['id'], 'sequence') && !self::dismissedBefore($pdo, (int) $t['id'], 'sequence', 0) && self::sequenceFor($pdo, $t) !== null;
692:        if ($step === 'stall') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'stall') && self::stallFor($pdo, $t) !== null;
697:            && !self::openProposal($pdo, (int) $t['id'], 'release-watch') && self::releaseFor($pdo, $t) !== null;
700:            && !self::openProposal($pdo, (int) $t['id'], 'policy') && !self::dismissedBefore($pdo, (int) $t['id'], 'policy', 0) && self::policyFor($pdo, $t) !== null;
701:        if ($step === 'tier4-ops') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'tier4-ops') && self::tier4OpsFor($pdo, $t) !== null;   // the COO (role 3): only proposes
705:        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !self::openProposal($pdo, (int) $t['id'], '
706:            && !self::settledBefore($pdo, (int) $t['id'], 'privacy') && self::privacyTicket($pdo, (int) $t['id']) === 0 && self::privacyFor($pdo, $t) !== null;
708:            && !self::openProposal($pdo, (int) $t['id'], 'flow') && !self::dismissedBefore($pdo, (int) $t['id'], 'flow', 0) && self::flowFor($pdo, $t) !== null;
709:        if ($step === 'simplicity') return $tk === 'work' && !self::proposedBefore($pdo, (int) $t['id'], 'simplicity') && self::simplicityFor($pdo, $t) !== null;   // once per ticket: open, accepted or dismissed
712:        if ($step === 'triage-service') return $tk === 'work' && $sg === 'planning' && !self::triagedBefore($pdo, (int) $t['id'], 'triage-service') && self::triageServiceFor($pdo, $t) !== null;
714:            && !self::openProposal($pdo, (int) $t['id'], 'support') && !self::dismissedBefore($pdo, (int) $t['id'], 'support', 0) && self::supportFor($pdo, $t) !== null;
718:            && !self::openProposal($pdo, (int) $t['id'], 'order-check') && !self::dismissedBefore($pdo, (int) $t['id'], 'order-check', 0) && self::orderChecks($pdo, $t) !== [];
719:        if ($step === 'tier4-eng') return $tk === 'work' && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-eng') && self::tier4EngFor($pdo, $t) !== null;   // one review per ticket: open, accepted or dismissed
723:            && !str_starts_with((string) ($t['source'] ?? ''), self::CIO_SOURCE) && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-data')
726:        if ($step === 'tier4-mission') return $tk === 'work' && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-mission') && self::tier4MissionFor($pdo, $t) !== null;
728:            && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-money') && self::moneyReview($pdo, $t) !== null;
733:            && !self::proposedBefore($pdo, (int) $t['id'], 'triage-accounting') && self::triageAccountingFor($pdo, $t) !== null;
740:        if ($step === 'triage-sales') return $tk === 'work' && $sg === 'planning' && !self::proposedBefore($pdo, (int) $t['id'], 'triage-sales') && self::salesTriageFor($pdo, $t) !== null;
745:            && !self::openProposal($pdo, (int) $t['id'], 'seo') && !self::dismissedBefore($pdo, (int) $t['id'], 'seo', 0) && self::seoFor($pdo, $t) !== null;
747:            && !self::openProposal($pdo, (int) $t['id'], 'onboarding') && !self::dismissedBefore($pdo, (int) $t['id'], 'onboarding', 0) && self::onboardingFor($pdo, $t) !== null;
748:        if ($step === 'retention') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'retention')
749:            && !self::dismissedBefore($pdo, (int) $t['id'], 'retention', self::RETENTION_QUIET_DAYS) && self::retentionFor($pdo, $t) !== null;
1964:     * money, offers no credit or refund); idle RETENTION_QUIET_DAYS or more, a follow-up; else the first look a person takes.
1975:        elseif ($days >= self::RETENTION_QUIET_DAYS) $next = 'Follow up on ' . $what . ': it has waited ' . $days . ' days at ' . $stageName;
```

And app/lib/Releases.php (live), tier4Review's reader:
```
1810:            $st = $pdo->prepare("SELECT session, role, at, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?) ORDER BY id DESC LIMIT 1");
1813:                $v = preg_match('/^(?:Tier 4 review|Review) of release #\d+:\s*(pass|hold|ruling)\b\.?\s*(.*)$/is', (string) $x['body'], $m) ? strtolower($m[1]) : 'hold';
```
