<?php
// app/lib/CompanyIdentity.php — Traversence's own identity records that must never be plain text (Work-queue #218,
// "Traversence's identity: TRVGO LLC entity facts and the sealed EIN"; queue moves 198-201). The legal name, address and
// governing law stay in System Configuration → Settings (decisions/0142 §1, EnvSettings LEGAL_*). What's here:
//   * the company's EIN, sealed with MarketPay::seal as the INFORM note seals a seller's tax ID (0142's note of
//     2026-11-04), only its last 4 in the clear. Never in .env or Settings: their values are plain text (move 198).
//     Entered by the Founder's own staff login only ("Jason types it in himself"). Replacing it keeps the one before,
//     sealed, so Put back undoes it (R23).
//   * the full number, shown only to a person's own active staff login that is the Founder or an Executive in Finance
//     (the CFO's role): Access::can(FULL) and then narrowed here, because can() passes every Executive and the Team's
//     agents act through canAs(), never this. Refused on the command line, so no scheduled job or agent opens it. Every
//     view is logged before the number is returned.
//   * the IRS's CP 575 letter (the EIN's confirmation), added through the one uploader (target company_doc, R31) and
//     kept in a locked private folder as a claim's document is (Claims::document, decisions/0123); opening it is the same
//     gate as the full number, and logged.
// TIN matching (QuickBooks, Stripe, Square) works only from about TIN_MATCH_FROM: the IRS's EIN assignment page says
// e-file, e-pay and TIN matching wait up to two weeks (design/ein-application-reference.md §1.11; move 200).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/MarketPay.php';

final class CompanyIdentity
{
    /** Who sees the page, who adds the CP 575, who sees the full number (System Configuration → Permissions shows them). */
    public const VIEW = ['config.identity.view', ['min' => 'staff', 'depts' => ['fin']]];
    public const FULL = ['config.identity.ein_full', ['min' => 'executive', 'depts' => ['fin']]];
    public const FULL_WHY = 'Only the Founder and the CFO\'s role (an Executive in Finance) see the full number';
    /** The IRS: e-file, e-pay and TIN matching from about this date (the EIN was issued 2026-12-03). */
    public const TIN_MATCH_FROM = '2026-12-17';
    /** How long a shown number stays on screen before it hides again (seconds). */
    public const SHOW_SECONDS = 60;
    public const DOC_MAX = 25 * 1024 * 1024;
    public const DOC_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    /** The log's words for each kind of entry. */
    public const WHAT = ['set' => 'Entered the EIN', 'replace' => 'Replaced the EIN', 'putback' => 'Put back the EIN', 'view' => 'Saw the full EIN',
        'doc' => 'Added the CP 575', 'doc_replace' => 'Replaced the CP 575', 'doc_open' => 'Opened the CP 575', 'refused' => 'Was refused'];

    /** Test seam: true or false stands in for PHP_SAPI === 'cli' (tools/identity-tests); null in use. */
    public static ?bool $cliTest = null;
    /** Test seam: the staff login acting, instead of Access::staff(). */
    public static ?array $staffTest = null;

    // ---- tables (its own; additive, app/migrations/2026-12-03_company_identity.sql makes the same) -------------------------

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('company_identity') . " (fact VARCHAR(20) NOT NULL PRIMARY KEY, sealed TEXT NULL, last4 VARCHAR(4) NOT NULL DEFAULT '',
            prev_sealed TEXT NULL, prev_last4 VARCHAR(4) NOT NULL DEFAULT '', doc_path VARCHAR(255) NOT NULL DEFAULT '', doc_name VARCHAR(160) NOT NULL DEFAULT '',
            doc_bytes INT NOT NULL DEFAULT 0, uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', at DATETIME NULL, tz VARCHAR(64) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('company_identity_log') . " (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, fact VARCHAR(20) NOT NULL, what VARCHAR(20) NOT NULL,
            last4 VARCHAR(4) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, staff_id INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '', KEY fact (fact, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    private static function row(PDO $pdo, string $fact): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM ' . Database::t('company_identity') . ' WHERE fact = ?'); $st->execute([$fact]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** What the page shows for the EIN: set or not, its last 4, who and when; never the number. */
    public static function ein(PDO $pdo): array
    {
        $r = self::row($pdo, 'ein');
        return ['set' => !empty($r['sealed']), 'last4' => (string) ($r['last4'] ?? ''), 'prev_last4' => !empty($r['prev_sealed']) ? (string) $r['prev_last4'] : '',
            'who' => (string) ($r['who'] ?? ''), 'at' => (string) ($r['at'] ?? ''), 'tz' => (string) ($r['tz'] ?? '')];
    }

    /** The CP 575 on the record: its name, size, who and when, or [] when none yet. */
    public static function doc(PDO $pdo): array
    {
        $r = self::row($pdo, 'cp575');
        return !empty($r['doc_path']) ? ['name' => (string) $r['doc_name'], 'bytes' => (int) $r['doc_bytes'], 'who' => (string) $r['who'], 'at' => (string) $r['at'], 'tz' => (string) $r['tz']] : [];
    }

    // ---- who may do what -------------------------------------------------------------------------------------------------

    /** The test seams count only on a bench (TV_TEST); on the site the real answers always apply (the CIO's F4). */
    private static function bench(): bool { return (string) getenv('TV_TEST') === '1'; }

    private static function cli(): bool { return self::bench() && self::$cliTest !== null ? self::$cliTest : PHP_SAPI === 'cli'; }

    private static function staff(): ?array
    {
        if (self::bench() && self::$staffTest !== null) return self::$staffTest ?: null;
        require_once __DIR__ . '/../admin/Access.php';
        return Access::staff();
    }

    /** A person's own active staff login, never a job, an agent or an Assistant's borrowed level: [level, dept] or why not. */
    private static function person(): array
    {
        if (self::cli()) return [null, 'The EIN opens only for a person signed in on the site, never for a scheduled job or an agent.'];
        $s = self::staff();
        if ($s === null || ($s['status'] ?? '') !== 'active') return [null, 'Sign in with your own staff login first.'];
        require_once __DIR__ . '/Workspaces.php';
        return [Workspaces::levelOf($s), ''];
    }

    /** May this person enter or replace the EIN? Only the Founder's own login (move 198: Jason types it in himself). [ok, why not] */
    public static function maySet(): array
    {
        [$lv, $why] = self::person();
        if ($lv === null) return [false, $why];
        return $lv[0] === 'founder' ? [true, ''] : [false, 'Only the Founder enters or changes the company\'s EIN'];
    }

    /** May this person see the full EIN and open the CP 575? The Founder, or an Executive in Finance (the CFO's role). */
    public static function mayFull(): array
    {
        [$lv, $why] = self::person();
        if ($lv === null) return [false, $why];
        if ($lv[0] === 'founder') return [true, ''];
        if (!(self::bench() && self::$staffTest !== null)) { require_once __DIR__ . '/../admin/Access.php'; [$ok] = Access::can(self::FULL[0], self::FULL[1]); if (!$ok) return [false, self::FULL_WHY]; }
        return $lv[0] === 'executive' && $lv[1] === 'fin' ? [true, ''] : [false, self::FULL_WHY];
    }

    /** May this person add or replace the CP 575? The same people who see the full number. */
    public static function mayAddDoc(): array { return self::mayFull(); }

    /** The seal's key must be the site's own APP_SECRET: MarketPay::sealKey() falls back to DB_PASSWORD, which changes when the
     *  database password does (the CIO's F2). Throws with the fix when it isn't set. */
    public static function needSecret(): void
    {
        if (trim((string) (getenv('APP_SECRET') ?: '')) === '')
            throw new RuntimeException('The site\'s APP_SECRET isn\'t set, so the EIN can\'t be sealed safely yet: add APP_SECRET to .env (cPanel File Manager, the home folder), then enter it here.');
    }

    // ---- the EIN -----------------------------------------------------------------------------------------------------------

    /** What people type ("12-3456789", spaces) made into the 9 digits, or why it isn't an EIN. [digits, why] */
    public static function clean(string $typed): array
    {
        $d = preg_replace('/[\s\-\.]/', '', trim($typed));
        if ($d === '') return ['', 'Type the 9-digit EIN from the IRS\'s letter (CP 575), like 12-3456789.'];
        if (!ctype_digit($d)) return ['', 'An EIN is digits only (a dash after the first two is fine): letters and other marks aren\'t part of it.'];
        if (strlen($d) !== 9) return ['', 'An EIN is 9 digits; that was ' . strlen($d) . '. Check it against the CP 575, like 12-3456789.'];
        if (in_array(substr($d, 0, 2), ['00', '07', '08', '09', '17', '18', '19', '28', '29', '49', '69', '70', '78', '79', '89', '96', '97'], true))
            return ['', 'An EIN never starts with ' . substr($d, 0, 2) . ': the IRS doesn\'t use that prefix. Check the first two digits on the CP 575.'];
        return [$d, ''];
    }

    /** "12-3456789" (the IRS's way of writing it). */
    public static function format(string $d): string { return strlen($d) === 9 ? substr($d, 0, 2) . '-' . substr($d, 2) : $d; }

    /** The Founder enters (or replaces) the EIN: sealed, its last 4 kept; the one before kept sealed for Put back. */
    public static function setEin(PDO $pdo, string $typed, int $uid, string $who, string $tz): string
    {
        [$ok, $why] = self::maySet();
        if (!$ok) { self::log($pdo, 'ein', 'refused', '', $uid, $who, $tz, 'enter'); throw new RuntimeException($why . '.'); }
        [$d, $bad] = self::clean($typed);
        self::needSecret();
        if ($d === '') throw new InvalidArgumentException($bad);
        $r = self::row($pdo, 'ein');
        if (!empty($r['sealed']) && MarketPay::unseal((string) $r['sealed']) === $d) return 'That\'s the EIN already on record (ending ' . substr($d, -4) . '): nothing changed.';
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO ' . Database::t('company_identity') . ' (fact, sealed, last4, prev_sealed, prev_last4, uid, who, at, tz) VALUES (\'ein\', ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE sealed = VALUES(sealed), last4 = VALUES(last4), prev_sealed = VALUES(prev_sealed), prev_last4 = VALUES(prev_last4), uid = VALUES(uid), who = VALUES(who), at = VALUES(at), tz = VALUES(tz)')
            ->execute([MarketPay::seal($d), substr($d, -4), $r['sealed'] ?? null, (string) ($r['last4'] ?? ''), $uid, mb_substr($who, 0, 80), $now, mb_substr($tz, 0, 64)]);
        $was = (string) ($r['last4'] ?? '');
        self::log($pdo, 'ein', $was !== '' ? 'replace' : 'set', substr($d, -4), $uid, $who, $tz, $was !== '' ? 'was ending ' . $was : '');
        return $was !== '' ? 'Saved: the EIN ending ' . substr($d, -4) . ' replaced the one ending ' . $was . '. Put back undoes it.' : 'Saved, sealed: the EIN ending ' . substr($d, -4) . ' is on record.';
    }

    /** Put back the EIN from before the last replace (the Founder only): the two swap, so it can be undone again. */
    public static function putBack(PDO $pdo, int $uid, string $who, string $tz): string
    {
        [$ok, $why] = self::maySet();
        if (!$ok) throw new RuntimeException($why . '.');
        $r = self::row($pdo, 'ein');
        if (empty($r['prev_sealed'])) throw new RuntimeException('There\'s no earlier EIN to put back.');
        $pdo->prepare('UPDATE ' . Database::t('company_identity') . ' SET sealed = ?, last4 = ?, prev_sealed = ?, prev_last4 = ?, uid = ?, who = ?, at = ?, tz = ? WHERE fact = \'ein\'')
            ->execute([$r['prev_sealed'], $r['prev_last4'], $r['sealed'], $r['last4'], $uid, mb_substr($who, 0, 80), gmdate('Y-m-d H:i:s'), mb_substr($tz, 0, 64)]);
        self::log($pdo, 'ein', 'putback', (string) $r['prev_last4'], $uid, $who, $tz, 'was ending ' . $r['last4']);
        return 'Put back: the EIN ending ' . $r['prev_last4'] . ' is on record again (the one ending ' . $r['last4'] . ' can be put back the same way).';
    }

    /** The full number for an allowed person, logged first. ['ein' => '12-3456789', 'seconds' => 60]. */
    public static function reveal(PDO $pdo, int $uid, string $who, string $tz): array
    {
        [$ok, $why] = self::mayFull();
        if (!$ok) { self::log($pdo, 'ein', 'refused', '', $uid, $who, $tz, 'see'); throw new RuntimeException($why . '.'); }
        $r = self::row($pdo, 'ein');
        if (empty($r['sealed'])) throw new RuntimeException('No EIN is on record yet: the Founder enters it here.');
        $d = MarketPay::unseal((string) $r['sealed']);
        if ($d === '') throw new RuntimeException('The EIN on record couldn\'t be opened: the site\'s key has changed since it was entered. The Founder enters it again from the CP 575.');
        self::log($pdo, 'ein', 'view', (string) $r['last4'], $uid, $who, $tz);   // logged before it's shown
        return ['ein' => self::format($d), 'seconds' => self::SHOW_SECONDS];
    }

    // ---- the CP 575 --------------------------------------------------------------------------------------------------------

    /** The uploader's check (target company_doc): may this person add it? Throws with why not. */
    public static function canDocument(): void
    {
        [$ok, $why] = self::mayAddDoc();
        if (!$ok) throw new InvalidArgumentException($why . '.');
    }

    /** Keeps the CP 575 (from the uploader) in the locked private folder; the one before is removed (its log stays). */
    public static function document(PDO $pdo, array $file, int $uid, string $who, string $tz): string
    {
        self::canDocument();
        self::needSecret();
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) $file['tmp_name'])) throw new InvalidArgumentException('The file didn\'t arrive. Try again.');
        if ((int) $file['size'] > self::DOC_MAX) throw new InvalidArgumentException('That file is over 25 MB.');
        $type = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']) ?: '';
        if (!isset(self::DOC_TYPES[$type])) throw new InvalidArgumentException('Send the CP 575 as a PDF (as the IRS gives it), or a JPG or PNG photo of it.');
        require_once __DIR__ . '/Store.php';
        $dir = self::lockedDir();
        $name = 'cp575-' . bin2hex(random_bytes(12)) . '.' . self::DOC_TYPES[$type];
        if (!@rename((string) $file['tmp_name'], "$dir/$name") && !@copy((string) $file['tmp_name'], "$dir/$name")) throw new RuntimeException('The file couldn\'t be saved. Try again.');
        @chmod("$dir/$name", 0600);
        Store::keep("$dir/$name");   // to S3, private (decisions/0123)
        $r = self::row($pdo, 'cp575');
        if (!empty($r['doc_path']) && !str_contains((string) $r['doc_path'], '..')) Store::remove(self::storage() . '/' . $r['doc_path']);
        $pdo->prepare('INSERT INTO ' . Database::t('company_identity') . ' (fact, doc_path, doc_name, doc_bytes, uid, who, at, tz) VALUES (\'cp575\', ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE doc_path = VALUES(doc_path), doc_name = VALUES(doc_name), doc_bytes = VALUES(doc_bytes), uid = VALUES(uid), who = VALUES(who), at = VALUES(at), tz = VALUES(tz)')
            ->execute([$name, mb_substr(basename((string) $file['name']), 0, 160), (int) $file['size'], $uid, mb_substr($who, 0, 80), gmdate('Y-m-d H:i:s'), mb_substr($tz, 0, 64)]);
        self::log($pdo, 'cp575', !empty($r['doc_path']) ? 'doc_replace' : 'doc', '', $uid, $who, $tz, mb_substr(basename((string) $file['name']), 0, 160));
        return !empty($r['doc_path']) ? 'The CP 575 is replaced on the record.' : 'The CP 575 is on the record, kept private.';
    }

    /** The CP 575 to open, for an allowed person, logged first: [path, name, mime]. */
    public static function openDoc(PDO $pdo, int $uid, string $who, string $tz): array
    {
        [$ok, $why] = self::mayFull();
        if (!$ok) { self::log($pdo, 'cp575', 'refused', '', $uid, $who, $tz, 'open'); throw new RuntimeException($why . '.'); }
        $r = self::row($pdo, 'cp575');
        if (empty($r['doc_path']) || str_contains((string) $r['doc_path'], '..')) throw new RuntimeException('No CP 575 is on the record yet: add it here.');
        require_once __DIR__ . '/Store.php';
        $path = self::storage() . '/' . $r['doc_path'];
        $local = Store::local($path);
        if ($local === '' || !is_file($local)) throw new RuntimeException('The CP 575 couldn\'t be read just now. Try again in a minute; if it stays missing, add it again from the IRS\'s letter.');
        self::log($pdo, 'cp575', 'doc_open', '', $uid, $who, $tz);
        $ext = strtolower(pathinfo((string) $r['doc_path'], PATHINFO_EXTENSION));
        return [$local, (string) ($r['doc_name'] ?: 'CP575.' . $ext), (string) (array_search($ext, self::DOC_TYPES, true) ?: 'application/octet-stream')];
    }

    private static function storage(): string
    {
        return rtrim((string) (getenv('COMPANY_DOC_STORAGE') ?: dirname(__DIR__, 4) . '/traversence-private/company'), '/');
    }

    private static function lockedDir(): string
    {
        $root = self::storage();
        $old = umask(0077);
        try {
            if (!is_dir($root) && !@mkdir($root, 0700, true)) throw new RuntimeException('The file couldn\'t be saved (storage folder).');
            @chmod($root, 0700);
            if (!is_file("$root/.htaccess")) @file_put_contents("$root/.htaccess", "# The company's own documents: never served (Work-queue #218).\nRequire all denied\nOptions -Indexes\n");
        } finally { umask($old); }
        return $root;
    }

    // ---- the log -----------------------------------------------------------------------------------------------------------

    public static function log(PDO $pdo, string $fact, string $what, string $last4, int $uid, string $who, string $tz, string $note = ''): void
    {
        self::ensure($pdo);
        $s = self::cli() ? null : self::staff();
        $pdo->prepare('INSERT INTO ' . Database::t('company_identity_log') . ' (fact, what, last4, uid, staff_id, who, at, tz, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$fact, $what, $last4, $uid, (int) ($s['id'] ?? 0), mb_substr($who !== '' ? $who : (string) ($s['name'] ?? ''), 0, 80), gmdate('Y-m-d H:i:s'), mb_substr($tz, 0, 64), mb_substr($note, 0, 255)]);
    }

    /** The newest entries first. */
    public static function history(PDO $pdo, int $n = 50): array
    {
        self::ensure($pdo);
        return $pdo->query('SELECT fact, what, last4, who, at, tz, note FROM ' . Database::t('company_identity_log') . ' ORDER BY id DESC LIMIT ' . max(1, min($n, 500)))->fetchAll(PDO::FETCH_ASSOC);
    }

    /** What works now and what waits for the IRS (the date line on the EIN card). [tone, words] */
    public static function tinLine(?string $today = null): array
    {
        $t = $today ?? gmdate('Y-m-d');
        if ($t >= self::TIN_MATCH_FROM) return ['ok', 'The IRS has had the EIN two weeks: e-file, e-pay and TIN matching (QuickBooks, Stripe and Square checking it) should work now. If a check still fails, the name must read TRVGO LLC as the IRS has it.'];
        return ['info', 'Usable now for banking and licenses. E-file, e-pay and TIN matching (QuickBooks, Stripe and Square checking it) work from about ' . date('M j, Y', (int) strtotime(self::TIN_MATCH_FROM)) . ', when the IRS has had it two weeks: a check that fails before then isn\'t a wrong number.'];
    }
}
