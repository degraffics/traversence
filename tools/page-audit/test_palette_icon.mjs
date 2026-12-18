// palette_icon-test (#2187): the brand's icon colour #b45309 (decisions/0138 line 11) is in the audit's PALETTE.
import { PALETTE } from './design-rules.mjs';
let n = 0, ok = 0;
const t = (name, c) => { n++; if (c) ok++; else console.log('FAIL', name); };
t('icon colour present', PALETTE.includes('#b45309'));
t('no duplicates', new Set(PALETTE).size === PALETTE.length);
t('existing colours kept', ['#a62b2b', '#92bea5', '#ffffff', '#000000'].every(c => PALETTE.includes(c)));
console.log(`${ok} of ${n} passed`); process.exit(ok === n ? 0 : 1);
