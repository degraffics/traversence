<?php
// php test_design_review_tones.php <root>/app
$app = rtrim($argv[1] ?? '', '/');
$fail = 0;
function chk(string $n, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail = 1; }
if (!function_exists('tv_w_e')) { function tv_w_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
$dir = sys_get_temp_dir() . '/drv' . getmypid();
@mkdir($dir . '/lib', 0777, true); @mkdir($dir . '/admin', 0777, true);
file_put_contents($dir . '/lib/DesignGate.php', '<?php final class DesignGate { public static function lines($pdo, $r) { return ["state" => ["page" => true], "next" => "Next.", "steps" => [
 ["A: passed", "ok", "", "s"], ["B: review to come", "wait", "", "s"], ["C: asked for changes: x", "held", "", "s"]]]; } }');
copy($app . '/admin/design-review.php', $dir . '/admin/design-review.php');
require $dir . '/admin/design-review.php';
$html = tv_cb_wq_design(new PDO('sqlite::memory:'), ['ticket' => 'work', 'stage' => 'planning']);
preg_match_all('/<p data-tv-status="([a-z]+)"([^>]*)>/', $html, $m, PREG_SET_ORDER);
chk('three status lines', count($m) === 3);
chk('held row is its own tone (bad)', ($m[2][1] ?? '') === 'bad');
chk('wait row stays info', ($m[1][1] ?? '') === 'info');
chk('every line has data-tv-keep (no x)', count($m) === 3 && !array_filter($m, fn ($x) => strpos($x[2], 'data-tv-keep') === false));
chk('changes row labelled', strpos($html, 'data-tv-label="Changes asked:"') !== false);
exit($fail);
