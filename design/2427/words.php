<?php
// #2427, the proposed words (design gate mockup): one function a line. mockup.php draws the page with these; the README lists their output.
declare(strict_types=1);

const TIER_NO = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'];

/** 1. The tier taken back, by "the system". $n: how many raises were the clock's (a clock line at Tier V that raised nothing isn't one). */
function tier_line(int $was, int $real, int $n): string
{
    return 'Tier ' . TIER_NO[$was] . ' → ' . TIER_NO[$real] . ', set by the system: the old clock rule had raised it ' . ($n === 1 ? 'once' : $n . ' times')
        . ', only because time passed, and time alone never changes a tier (decisions/0184 §2). The Project Manager or the Founder can set another with Change the tier (✎ in Details).';
}

/** 2. Why an unfinished "Answer the escalation" task is withdrawn. $asks: who a new one would ask, SupportRun::answerer($now). */
function answer_withdrawn(int $made, int $now, string $asks): string
{
    return 'superseded: it was made for Tier ' . TIER_NO[$made] . ', and this ticket is Tier ' . TIER_NO[$now] . '. If its question is still open, a new task asks the ' . $asks;
}

/** 3. Why a "Resolve task #N" task goes with it. */
function resolver_withdrawn(int $parent): string { return 'superseded: it only resolves task #' . $parent . ', withdrawn with it'; }

/** 4. The FAQ: the words it has now, and with one sentence added after them. */
const FAQ_WAS = 'time alone never changes its tier, which only a person\'s Escalate (with its reason) or a ruling does.';
const FAQ_NOW = FAQ_WAS . ' If an older rule raised a ticket\'s tier only because time passed, the site takes those raises back, and a line on the thread says why.';
