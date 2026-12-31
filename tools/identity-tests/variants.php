<?php
// tools/identity-tests/variants.php: #339 r2, the identity check sees a name or address written another way.
//   php variants.php <app dir>   (the live sync-app with this build's app/ over it; no database: relate() and exact() only)
// The 'same' fixtures are the 7 live pairs of move 1216 (#7968/#9024, #4378/#8455, #6108/#5464, #6205/#6149,
// #6637/#8718, #5919/#5928, #4794/#4795): their names and address forms as the plan read them live; a street number
// the plan didn't quote and the phones are stand-ins, the same on both sides as they are live. The 'not exact'
// fixtures: practitioners on one hospital line, Libertyx's ATMs (one phone, 4 addresses), Tim's Landscape Creations at
// two addresses, Hatch Auto / Hatch Toyota; chains at E/W and N/S (Release & QA 1267, CTO 1269); a nation's government and
// its departments, and a public agency's own parts (Guard 1270): exact() takes $public as resolve() reads it
// (Claims::kind public or nation, Nations::at), so these run without a database. Before r2 none of the 7 was exact (sameName 0.33-0.75, addrKey apart).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/ListingIdentity.php")) { fwrite(STDERR, "usage: php variants.php <app dir>\n"); exit(2); }
foreach (['Database', 'Identity', 'Sources', 'WebIdentity', 'ListingIdentity'] as $f) if (is_file("$app/lib/$f.php")) require_once "$app/lib/$f.php";
require_once "$app/lib/crawler/AutoImport.php";
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$l = fn (string $name, string $addr, string $zip, string $phone, ?float $lat = null, ?float $lng = null, array $aka = []) =>
    ['name' => $name, 'address' => $addr, 'zip' => $zip, 'phone' => $phone, 'website' => '', 'aka' => $aka, 'lat' => $lat, 'lng' => $lng];
$c = fn (array $x) => ListingIdentity::cand(['name' => $x['name'], 'address' => $x['address'], 'zip' => $x['zip'], 'phone' => $x['phone'], 'lat' => $x['lat'], 'lng' => $x['lng']]);
$rel = fn (array $a, array $b, bool $main = false, ?bool $cleared = null) => ListingIdentity::relate($c($a), $b, $main, $cleared);
// Guard 1287, Release & QA 1291: one name inside the other, without $cleared (resolve() read publicPlace false), is held:
// live's same/covered kept, what only r2's squashed rule would match is 'maybe', never exact

echo "address key\n";
$k = fn (string $a) => ListingIdentity::addrKey($a);
$lo = fn (string $a, string $b) => ListingIdentity::addrLoose($a, $b);
$t('a directional missing on one side: 225 White Mountain Rd ~ 225 N White Mountain Rd', $lo('225 White Mountain Rd', '225 N White Mountain Rd') && $lo('225 N White Mountain Rd', '225 White Mountain Rd'));
$t('North and N alike: 100 North Main St = 100 N Main Street', $k('100 North Main St') === $k('100 N Main Street'));
$t('the key keeps its directional: 100 E Main St and 100 W Main St differ', $k('100 E Main St') !== $k('100 W Main St'));
$t('E is never W, N never S (loose too)', !$lo('100 E Main St', '100 W Main St') && !$lo('100 N Main St', '100 S Main St') && !$lo('100 E Main St', '100 West Main Street'));
$t('Arizona 61 = Highway 61 = Hwy 61 = AZ-61 = State Route 61 = US Hwy 61', count(array_unique(array_map($k, ['Arizona 61', 'Highway 61', 'Hwy 61', 'AZ-61', 'State Route 61', 'US Hwy 61', 'SR 61']))) === 1, array_map($k, ['Arizona 61', 'Highway 61', 'Hwy 61', 'AZ-61', 'State Route 61', 'US Hwy 61', 'SR 61']));
$t('a ZIP is never a highway (5 digits): "Show Low, AZ 85901" keeps 85901', str_contains($k('1 Deuce of Clubs, Show Low, AZ 85901'), '85901') && !str_contains($k('1 Deuce of Clubs, Show Low, AZ 85901'), 'hwy'), $k('1 Deuce of Clubs, Show Low, AZ 85901'));
$t('Wht Mtn Rd # Suiteb = White Mountain Rd # B', $k('2450 S Wht Mtn Rd # Suiteb') === $k('2450 S White Mountain Rd # B'), [$k('2450 S Wht Mtn Rd # Suiteb'), $k('2450 S White Mountain Rd # B')]);
$t('Mntn and a suite run into its letter: 10 Mntn Blvd Suiteb = 10 Mountain Boulevard', $k('10 Mntn Blvd Suiteb') === $k('10 Mountain Boulevard'));
$t('a street named like a suite word stays: 10 Unity Ln, 5 Steel St, 9 Spaceport Rd', $k('10 Unity Ln') === '10 unity ln' && $k('5 Steel St') === '5 steel st' && $k('9 Spaceport Rd') === '9 spaceport rd', [$k('10 Unity Ln'), $k('5 Steel St'), $k('9 Spaceport Rd')]);
$t('the street number still counts: 225 and 226 White Mountain Rd differ', $k('225 White Mountain Rd') !== $k('226 White Mountain Rd'));
$t('existing: street types both ways, Suite 5 dropped', $k('1234 Airport Road, Suite 5') === $k('1234 Airport Rd'));
$t('existing: a PO Box is never a street', $k('PO Box 190') === '');

echo "squashed name\n";
$sq = fn (string $a, string $b) => ListingIdentity::sameSquash($a, $b);
foreach ([["Mc Donald's", "McDonald's"], ["Baldwin & Jones Cpa's", 'Baldwin & Jones Cpas'], ['Continuous Rain Gutter Systs', 'Continuous Raingutter Systs'],
          ['Continuous Rain Gutter Systs', 'Continuous Raingutters'], ['Accentcare Personal Care', 'Accent Care'], ['Acdc Design', 'Acdc Design & Fabrication'],
          ['Apache Justice of the Peace', 'Apache County Justice of the Peace'], ['Pepsi', 'Pepsi-Cola'], ['The Pepsi Bottling Co', 'Pepsi Bottling Company, Inc.']] as [$a, $b])
    $t("'$a' and '$b' are one name", $sq($a, $b), [ListingIdentity::squash($a), ListingIdentity::squash($b)]);
foreach ([['Hatch Auto', 'Hatch Toyota'], ['Smith, John MD', 'Jones, Mary NP'], ['Ace', 'Ace Hardware']] as [$a, $b])
    $t("'$a' and '$b' are not one name", !$sq($a, $b), [ListingIdentity::squash($a), ListingIdentity::squash($b)]);
$t("apostrophe-s: Cpa's squashes to cpas", ListingIdentity::squash("Cpa's") === 'cpas');
$t('the name key the database guard holds is unchanged (r2 changes no stored name)', ListingIdentity::nameKey('Guardian Flights') === ListingIdentity::nameKey('Guardian Flight LLC'));

echo "the 7 live pairs: same and exact\n";
$pairs = [
    '#7968/#9024' => [$l("Mc Donald's", '225 White Mountain Rd', '85901', '928-537-0001', 34.2531, -110.0297), $l("McDonald's", '225 N White Mountain Rd', '85901', '(928) 537-0001', 34.2533, -110.0298)],
    '#4378/#8455' => [$l("Baldwin & Jones Cpa's", '1191 E Hall St', '85901', '928-537-0002'), $l('Baldwin & Jones Cpas', '1191 E Hall St', '85901', '928-537-0002')],
    '#6108/#5464' => [$l('Continuous Rain Gutter Systs', 'Arizona 61', '85924', '928-337-0003'), $l('Continuous Raingutters', 'Highway 61', '85924', '928-337-0003')],
    '#6205/#6149' => [$l('Accentcare Personal Care', '2450 S Wht Mtn Rd # Suiteb', '85901', '928-537-0004'), $l('Accent Care', '2450 S White Mountain Rd # B', '85901', '928-537-0004')],
    '#6637/#8718' => [$l('Acdc Design', '1500 W Mcneil St', '85901', '928-537-0005'), $l('Acdc Design & Fabrication', '1500 W Mcneil St', '85901', '928-537-0005')],
    '#5919/#5928' => [$l('Apache Justice of the Peace', '70 W 3rd S', '85936', '928-337-0006'), $l('Apache County Justice of the Peace', '70 W 3rd S', '85936', '928-337-0006')],
    '#4794/#4795' => [$l('Pepsi', '2121 W Deuce of Clubs', '85901', '928-537-0007'), $l('Pepsi-Cola', '2121 Deuce of Clubs', '85901', '928-537-0007')],
];
foreach ($pairs as $ids => [$a, $b]) {
    $r = $rel($a, $b, false, true);
    $t("$ids '{$a['name']}' / '{$b['name']}': same and exact (cleared, as resolve() clears it)", $r['kind'] === 'same' && ListingIdentity::exact($r), $r);
    $r = $rel($b, $a, false, true);
    $t("$ids the other way round too", $r['kind'] === 'same' && ListingIdentity::exact($r), $r);
    if (ListingIdentity::squashHow($a['name'], $b['name']) === 'inside') {
        $r = $rel($a, $b);
        $t("$ids not cleared (fold(), the import paths): held, never exact, kind " . $r['kind'] . " (live's kept; what only r2 would match, maybe)", $r['held'] && empty($r['squash']) && !ListingIdentity::exact($r), $r);
    }
}
$r = $rel($l("Mc Donald's", '225 White Mountain Rd', '85901', '928-537-0001'), $l('Golden Arches', '225 N White Mountain Rd', '85901', '928-537-0001', null, null, ["McDonald's"]));
$t('another name it goes by (aka) counts as its name', !empty($r['squash']), $r);

echo "not exact\n";
$hosp = '2200 E Show Low Lake Rd';
$r = $rel($l('Smith, John MD', $hosp, '85901', '928-537-6300'), $l('Jones, Mary NP', $hosp, '85901', '928-537-6300'), true);
$t('practitioners on one hospital line are not twins', !ListingIdentity::exact($r) && $r['kind'] !== 'same', $r);
$r = $rel($l('Smith, John MD', $hosp, '85901', '928-537-6300'), $l('Smith John Md Pc', $hosp, '85901', '928-537-6300'), true);
$t('a main line is never proof for the squashed rule', empty($r['squash']), $r);
$atm = [['1001 E Deuce of Clubs', 34.2540, -110.0200], ['451 W White Mountain Blvd', 34.1290, -109.9600], ['1351 E Hwy 260', 34.1100, -109.9200], ['100 W Cleveland St', 34.5050, -109.3600]];
foreach ([[0, 1], [0, 2], [1, 3]] as [$i, $j]) {
    $r = $rel($l('Libertyx Bitcoin ATM', $atm[$i][0], '85901', '800-555-0199', $atm[$i][1], $atm[$i][2]), $l('Libertyx Bitcoin ATM', $atm[$j][0], '85935', '800-555-0199', $atm[$j][1], $atm[$j][2]));
    $t("Libertyx at {$atm[$i][0]} and {$atm[$j][0]}: not exact", !ListingIdentity::exact($r), $r);
}
$r = $rel($l("Tim's Landscape Creations", '3300 S White Mountain Rd', '85901', '928-537-0008', 34.2150, -110.0050), $l('Tims Landscape Creations', '5 N 9th St', '85936', '928-537-0008', 34.5040, -109.3610));
$t("Tim's Landscape Creations at two addresses (a branch): not exact", !ListingIdentity::exact($r) && $r['kind'] === 'branch', $r);
$r = $rel($l('Hatch Auto', '1501 E Deuce of Clubs', '85901', '928-537-0009'), $l('Hatch Toyota', '1501 E Deuce of Clubs', '85901', '928-537-0009'));
$t('Hatch Auto / Hatch Toyota: not exact', !ListingIdentity::exact($r) && empty($r['squash']), $r);
$r = $rel($l("McDonald's", '225 White Mountain Rd', '85901', '928-537-0001'), $l("Mc Donald's", '225 White Mountain Rd', '85901', '928-537-9999'));
$t('the squashed rule needs the same phone', empty($r['squash']), $r);
$r = $rel($l("McDonald's", '225 White Mountain Rd', '85901', '928-537-0001', 34.2531, -110.0297), $l("Mc Donald's", '4500 S White Mountain Rd', '85901', '928-537-0001', 34.2000, -110.0000));
$t('the squashed rule needs the same address or points within branch_m', empty($r['squash']) && !ListingIdentity::exact($r), $r);
$r = $rel($l("McDonald's", '1 Unknown Way', '85901', '928-537-0001', 34.2531, -110.0297), $l("Mc Donald's", '99 Other Rd', '85901', '928-537-0001', 34.2535, -110.0299));
$t('points within branch_m count as the same place', !empty($r['squash']) && ListingIdentity::exact($r), $r);

echo "public places and nations' land (Guard move 1270, CTO move 1269)\n";
$tc = '1 Main St, Window Rock';
foreach ([['Navajo Nation', 'Navajo Nation Museum'], ['Hopi Tribe', 'Hopi Tribe Health Department'], ['White Mountain Apache Tribe', 'White Mountain Apache Tribe Game and Fish Department'], ["Tohono O'odham Nation", "Tohono O'odham Nation Police Department"]] as [$x, $y]) {
    $r = $rel($l($x, $tc, '86515', '928-871-0010', 35.6800, -109.0500), $l($y, $tc, '86515', '928-871-0010', 35.6801, -109.0501));
    $t("'$x' / '$y' (one switchboard, one complex): not exact, no squashed match", !ListingIdentity::exact($r) && empty($r['squash']), $r);
    $r = $rel($l($x, $tc, '86515', '928-871-0010', 35.6800, -109.0500), $l($y, $tc, '86515', '928-871-0010', 35.6801, -109.0501));
    $t("'$x' / '$y' as a public place too: not exact", !ListingIdentity::exact($r, null, true), $r);
}
$r = $rel($l('Navajo Nation', $tc, '86515', '928-871-0010'), $l('Navajo Nation Inc', $tc, '86515', '928-871-0010'));
$t('a nation named alike (squashed equal) still matches its own listing', !empty($r['squash']) && ($r['squash_how'] ?? '') === 'equal', $r);
$jp = $pairs['#5919/#5928'];
$r = $rel($jp[0], $jp[1]);
$t('#5919/#5928 at a public place (not cleared): same as live, held, not exact, so beforeShow sends it to the identity queue', $r['kind'] === 'same' && $r['held'] && !ListingIdentity::exact($r, null, true), $r);
$aca = [$l('Apache County Attorney', '245 W 1st S', '85936', '928-337-7560'), $l('Apache County Attorney Victim Services', '245 W 1st S', '85936', '928-337-7560')];
$r = $rel($aca[0], $aca[1]);
$t('CTO 1269 (3) chosen: Apache County Attorney / its Victim Services, same phone and address: a public place: covered as live, held, not exact', $r['kind'] === 'covered' && $r['held'] && !ListingIdentity::exact($r, null, true), $r);
$t('the same shape for a business (one inside the other, same phone and address), cleared: exact', ListingIdentity::exact($rel($l('Acme Plumbing', '9 Main St', '85901', '928-537-0101'), $l('Acme Plumbing & Heating', '9 Main St', '85901', '928-537-0101'), false, true)));
// Guard 1287's examples on a nation's land, through relate() with no clearing (fold's and IntakeStager's call): held, never
// exact, live's kind kept (Release & QA 1291: live's containment matching on a nation's land is move 1289's Suggest a change)
foreach ([['Kayenta Health Center', 'Kayenta Health Center Dental Clinic', 'Hwy 163', '86033', '928-697-4000'], ['Twin Arrows Navajo Casino', 'Twin Arrows Navajo Casino Resort', '22181 Resort Blvd', '86004', '928-856-7200']] as [$x, $y, $ad, $z, $ph]) {
    $r = $rel($l($x, $ad, $z, $ph), $l($y, $ad, $z, $ph));
    $t("'$x' / '$y', not cleared: held, never exact, not promoted (" . $r['kind'] . ', as live)', $r['held'] && empty($r['squash']) && !ListingIdentity::exact($r), $r);
    $f = ListingIdentity::fold([['name' => $x, 'where' => ['address' => $ad, 'zip' => $z], 'actions' => ['phone' => $ph], 'geo' => ['latitude' => 36.72, 'longitude' => -110.25]], ['name' => $y, 'where' => ['address' => $ad, 'zip' => $z], 'actions' => ['phone' => $ph], 'geo' => ['latitude' => 36.72, 'longitude' => -110.25]]]);
    $t("'$x' / '$y' through fold() (NpiBulk, OpenLoads): as live (" . count($f) . ' find(s): fold joins only live\'s same)', count($f) === ($r['kind'] === 'same' ? 1 : 2), $f);
}
// Release & QA 1291: containment live already matched keeps live's kind (no import makes a duplicate)
$r = $rel($l('Smith', '4 Main St', '85901', '928-537-0200'), $l('Smith Dental', '4 Main St', '85901', '928-537-0200'));
$t("'Smith' / 'Smith Dental' (one phone and address): covered as live, held, not exact", $r['kind'] === 'covered' && $r['held'] && !ListingIdentity::exact($r), $r);
$r = $rel($l('Hopi Cultural Center', '5 Hwy 264', '86043', '928-734-0960'), $l('Hopi Cultural Center Restaurant', '5 Hwy 264', '86043', '928-734-0960'));
$t("'Hopi Cultural Center' / '…Restaurant': same as live, held, not exact", $r['kind'] === 'same' && $r['held'] && !ListingIdentity::exact($r), $r);
// the literal names of the Guard's note (neither inside the other, no squashed match): not this release's rule; relate()
// passes AutoImport::relationTo's verdict through unchanged, as live ('covered' at one phone and address: open, see the PR)
foreach ([['Kayenta Health Center', 'Kayenta Dental Clinic'], ['Twin Arrows Casino', 'Twin Arrows Resort']] as [$x, $y]) {
    $r = $rel($l($x, 'Hwy 163', '86033', '928-697-4000'), $l($y, 'Hwy 163', '86033', '928-697-4000'));
    $t("'$x' / '$y' (same phone and address): not same, not exact, no squashed match (" . $r['kind'] . ', as live)', $r['kind'] !== 'same' && !ListingIdentity::exact($r) && empty($r['squash']), $r);
}
$r = $rel($l('Show Low Public Library', '180 N 9th St', '85901', '928-532-4070'), $l('ShowLow Public Library', '180 N 9th St', '85901', '928-532-4070'));
$t('a public place written another way (squashed equal) is still exact', ListingIdentity::exact($r, null, true), $r);

echo "chains: E/W and N/S at the same number and street stay apart\n";
foreach ([['100 N Main St', '100 S Main St']] as [$x, $y]) {
    $r = $rel($l('Dollar General', $x, '85901', '928-537-3333'), $l('Dollar General', $y, '85901', '928-537-4444'));
    $t("CTO 1269: Dollar General at $x and $y (two phones): not exact", !ListingIdentity::exact($r), $r);
}
foreach ([['100 E Main St', '100 W Main St'], ['50 E 1st St', '50 W 1st St'], ['100 N White Mountain Blvd', '100 S White Mountain Blvd'], ['1200 East Deuce of Clubs', '1200 W Deuce of Clubs']] as [$x, $y]) {
    $r = $rel($l('Circle K', $x, '85901', '928-537-1111'), $l('Circle K', $y, '85901', '928-537-2222'));
    $t("Circle K at $x and $y (two phones): not exact", !ListingIdentity::exact($r), $r);
    $r = $rel($l('Circle K Store', $x, '85901', '928-537-1111'), $l('Circle K', $y, '85901', '928-537-2222'));
    $t("Circle K Store / Circle K at $x and $y: not exact", !ListingIdentity::exact($r), $r);
    $r = $rel($l("Circle K's", $x, '85901', '928-537-1111', 34.25, -110.03), $l('Circle K', $y, '85901', '928-537-1111', 34.26, -110.05));
    $t("the squashed path, one phone, at $x and $y, points apart: no squash match", empty($r['squash']), $r);
}

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
