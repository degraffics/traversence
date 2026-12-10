PLAN:
- location-scope.js (the place-box style string): keep the pill's own ring in place of the removed input outline. `.tv-pbox:focus-within` gets `outline:2px solid var(--tv-focus,#C85A17);outline-offset:1px`, and its border-color becomes `#92400E`. The input keeps `outline:none` because the ring now sits on the pill (the pill is the visible focus indicator, not nothing). The placeholder `#8A7355` becomes `var(--tv-meta,#6B5A43)`. The pin and target icons keep `#B45309` (icons). The `#8A7355` on the disabled "soon" region chips (the line 518 equivalent) becomes `#6B5A43`.
- theme-tokens.php: add a global rule so any leftover `text-[#8A7355]` meta text uses `var(--tv-meta)`. Add a `:focus-visible` ring in `--tv-focus-dark` on umber surfaces. The `:focus-visible` rule already exists for light surfaces.
- header.php: change the text uses of `#B45309` in the `.tvs-*` rules (`.tvs-go`, `.tvs-peekb`, `.tvs-more`, `.tvs-gmap span`, `.tvs-link`, `.tvs-call`) from `var(--tv-icon,#B45309)` to `var(--tv-link,#92400E)`. The `.tvs-icon`, `.tvs-pin:hover`, `.tvs-pinc` and `.tvs-mapb` icon colours stay as they are.
- gallery-ui.php, location-modal.php, hub/build.php: replace the `#8A7355` text colours with `var(--tv-meta)` (in `build.php` the fallback is `#5C4632` already, only `.gb-note` and the other fallbacks change).
- Assumes: `--tv-meta` and `--tv-link` are defined by `tv_theme_tokens()`, which is already drawn on these pages.
- Assumes: the `›` in the ticket is the `.lm-na span:last-child` / `&rsaquo;` in `location-modal.php`; its colour is inherited `#FFFBF2` on umber, so it needs no change. Any `#B45309` text `›` lives in files not given.

FILES:
website/js/location-scope.js @ 2145c219b195990f
app/ui/theme-tokens.php @ f11b616eebf77c7f
app/ui/header.php @ 08cf2b345e0244e2
app/ui/gallery-ui.php @ b7bddb4c39449a97
app/ui/location-modal.php @ 8b47e1641357a12c
website/hub/build.php @ 422718fbb8393a75

CHANGES:
=== website/js/location-scope.js ===
<<<<<<< OLD
    + '.tv-pbox:focus-within{border-color:#B45309}.tv-pbox-pin{color:#B45309;flex:0 0 auto}'
=======
    + '.tv-pbox:focus-within{border-color:#92400E;outline:2px solid var(--tv-focus,#C85A17);outline-offset:1px}.tv-pbox-pin{color:#B45309;flex:0 0 auto}'
>>>>>>> NEW
<<<<<<< OLD
.tv-pbox-in::placeholder{color:#8A7355;font-weight:500}'
=======
.tv-pbox-in::placeholder{color:var(--tv-meta,#6B5A43);font-weight:500}'
>>>>>>> NEW
<<<<<<< OLD
'bg-transparent text-[#8A7355] opacity-60 cursor-not-allowed');
=======
'bg-transparent text-[#6B5A43] opacity-60 cursor-not-allowed');
>>>>>>> NEW

=== app/ui/theme-tokens.php ===
<<<<<<< OLD
  :focus-visible{outline:2px solid var(--tv-focus);outline-offset:2px}
=======
  :focus-visible{outline:2px solid var(--tv-focus);outline-offset:2px}
  :is(#top-bar,#tv-nav,.tvs-top,.tvpm,.tv-as) :focus-visible{outline-color:var(--tv-focus-dark)}
  [class*="text-[#8A7355]"]{color:var(--tv-meta)!important}
>>>>>>> NEW

=== app/ui/header.php ===
<<<<<<< OLD
  .tvs-go{font-size:.72rem;color:var(--tv-icon,#B45309);font-weight:700;white-space:nowrap}
=======
  .tvs-go{font-size:.72rem;color:var(--tv-link,#92400E);font-weight:700;white-space:nowrap}
>>>>>>> NEW
<<<<<<< OLD
background:var(--tv-card-a);color:var(--tv-icon,#B45309);cursor:pointer}.tvs-peekb:hover
=======
background:var(--tv-card-a);color:var(--tv-link,#92400E);cursor:pointer}.tvs-peekb:hover
>>>>>>> NEW
<<<<<<< OLD
  .tvs-more{display:inline-block;font-size:.8rem;color:var(--tv-icon,#B45309);
=======
  .tvs-more{display:inline-block;font-size:.8rem;color:var(--tv-link,#92400E);
>>>>>>> NEW
<<<<<<< OLD
.tvs-gmap span{margin-left:auto;color:var(--tv-icon,#B45309);
=======
.tvs-gmap span{margin-left:auto;color:var(--tv-link,#92400E);
>>>>>>> NEW
<<<<<<< OLD
  .tvs-link{background:none;border:0;color:var(--tv-icon,#B45309);
=======
  .tvs-link{background:none;border:0;color:var(--tv-link,#92400E);
>>>>>>> NEW
<<<<<<< OLD
background:var(--tv-field);color:var(--tv-icon,#B45309);text-decoration:none;font-weight:700;font-size:.82rem}
=======
background:var(--tv-field);color:var(--tv-link,#92400E);text-decoration:none;font-weight:700;font-size:.82rem}
>>>>>>> NEW

=== app/ui/gallery-ui.php ===
<<<<<<< OLD
.gl-mo small{color:#8A7355;font-weight:400}
=======
.gl-mo small{color:var(--tv-meta,#6B5A43);font-weight:400}
>>>>>>> NEW
<<<<<<< OLD
.gl-f small{display:block;color:#8A7355;
=======
.gl-f small{display:block;color:var(--tv-meta,#6B5A43);
>>>>>>> NEW
<<<<<<< OLD
No videos yet. Keep a post with a video that you shared with everyone, and it goes to your Channel here; albums with videos show as playlists.</p>';
    elseif ($own && $ch && $ch['visibility'] !== 'public') $h .= '<p class="text-xs mt-2 text-[#8A7355]">
=======
No videos yet. Keep a post with a video that you shared with everyone, and it goes to your Channel here; albums with videos show as playlists.</p>';
    elseif ($own && $ch && $ch['visibility'] !== 'public') $h .= '<p class="text-xs mt-2 text-[#6B5A43]">
>>>>>>> NEW
<<<<<<< OLD
$h .= '<p class="text-sm mt-1 text-[#8A7355]">No videos yet.
=======
$h .= '<p class="text-sm mt-1 text-[#6B5A43]">No videos yet.
>>>>>>> NEW

=== app/ui/location-modal.php ===
<<<<<<< OLD
    .lm-rr input:disabled+output{color:#8A7355}
=======
    .lm-rr input:disabled+output{color:var(--tv-meta,#6B5A43)}
>>>>>>> NEW
<<<<<<< OLD
class="absolute top-3 right-4 text-[#8A7355] hover:text-[#3E2B1F] text-xl">
=======
class="absolute top-3 right-4 text-[#6B5A43] hover:text-[#3E2B1F] text-xl">
>>>>>>> NEW

=== website/hub/build.php ===
<<<<<<< OLD
.gb-steps li{display:flex;align-items:center;gap:.55rem;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line,#EADFC4);border-radius:.6rem;padding:.45rem .65rem;font-size:.92rem;color:var(--tv-meta,#8A7355)}
=======
.gb-steps li{display:flex;align-items:center;gap:.55rem;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line,#EADFC4);border-radius:.6rem;padding:.45rem .65rem;font-size:.92rem;color:var(--tv-meta,#6B5A43)}
>>>>>>> NEW
<<<<<<< OLD
  .gb-note{font-size:.8rem;color:var(--tv-meta,#8A7355);margin:.4rem 0 0}
=======
  .gb-note{font-size:.8rem;color:var(--tv-meta,#6B5A43);margin:.4rem 0 0}
>>>>>>> NEW
<<<<<<< OLD
  .gb-ntf p{flex:1 1 100%;margin:0;font-size:.8rem;color:var(--tv-meta,#8A7355)}
=======
  .gb-ntf p{flex:1 1 100%;margin:0;font-size:.8rem;color:var(--tv-meta,#6B5A43)}
>>>>>>> NEW

QUESTIONS:
- none
