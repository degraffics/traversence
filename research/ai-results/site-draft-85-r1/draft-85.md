PLAN:
- location-scope.js: the .tv-pbox pill gets a visible focus ring via :focus-within (the inner input keeps outline:none, so the pill carries the ring). The ring uses var(--tv-focus,#C85A17) (copper, an active system token). The placeholder #8A7355 becomes var(--tv-meta,#6B5A43). The one text-[#8A7355] (planned region chips) becomes text-[#6B5A43].
- theme-tokens.php: one rule maps leftover Tailwind text-[#8A7355] classes to var(--tv-meta), so the ~177 admin and other-js uses are covered until the follow-up. A :focus-visible ring in --tv-focus-dark is added for umber surfaces (.tvs-top, .tvs-panel.full .tvs-top, .tvpm). Because :root{} defines --tv-focus-dark, the ring works wherever the tokens are drawn.
- header.php: text uses of #B45309 in .tvs-go, .tvs-peekb, .tvs-more, .tvs-gmap span (the '›' glyph), .tvs-link and .tvs-call become var(--tv-link,#92400E). Icon colours (.tvs-bar .tvs-icon, .tvs-pin:hover) stay.
- gallery-ui.php (4 uses), location-modal.php (2 uses) and hub/build.php (3 uses): #8A7355 text becomes var(--tv-meta). In gallery-ui.php, .gl-mo small, .gl-f small and the .text-[#8A7355] class in tv_videos_section are covered; the last is a class on a PHP string, so I change that class to text-[#6B5A43] (the tv-meta fallback) rather than a CSS variable. In location-modal.php, the .lm-rr input:disabled+output rule and the close-button class text-[#8A7355] hover are covered. build.php covers .gb-note, .gb-steps li and .gb-ntf p fallbacks.
- Assumes: --tv-meta (mixed #2A1D14 35% into #7A6A52) is defined by tv_theme_tokens() on every page that loads these files, so var(--tv-meta) resolves with no fallback needed (the explicit fallback #6B5A43 is added where a page might not draw the tokens). The modal's &rsaquo; is left alone as ticket instructed.
- Tests under tools/ and faq.md are written by the applying session.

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
    + '.tv-pbox:focus-within{border-color:var(--tv-focus,#C85A17);outline:2px solid var(--tv-focus,#C85A17);outline-offset:1px}.tv-pbox-pin{color:#B45309;flex:0 0 auto}'
>>>>>>> NEW
<<<<<<< OLD
.tv-pbox-in::placeholder{color:#8A7355;font-weight:500}'
=======
.tv-pbox-in::placeholder{color:var(--tv-meta,#6B5A43);font-weight:500}'
>>>>>>> NEW
<<<<<<< OLD
'bg-[#3E2B1F] text-[#FFFBF2] hover:bg-[#2A1B12]' : 'bg-transparent text-[#8A7355] opacity-60 cursor-not-allowed');
=======
'bg-[#3E2B1F] text-[#FFFBF2] hover:bg-[#2A1B12]' : 'bg-transparent text-[#6B5A43] opacity-60 cursor-not-allowed');
>>>>>>> NEW

=== app/ui/theme-tokens.php ===
<<<<<<< OLD
  :focus-visible{outline:2px solid var(--tv-focus);outline-offset:2px}
=======
  :focus-visible{outline:2px solid var(--tv-focus);outline-offset:2px}
  :is(.tvs-top,.tvpm,#top-bar,#tv-nav) :focus-visible{outline-color:var(--tv-focus-dark)}   /* on umber surfaces the ring is sage (brand.md §8) */
  [class*='text-[#8A7355]']{color:var(--tv-meta)!important}   /* leftover #8A7355 text (3.5:1) reads as metadata text, 4.5:1; admin and js uses follow-up */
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
  .tvs-more{display:inline-block;font-size:.8rem;color:var(--tv-icon,#B45309);font-weight:600;
=======
  .tvs-more{display:inline-block;font-size:.8rem;color:var(--tv-link,#92400E);font-weight:600;
>>>>>>> NEW
<<<<<<< OLD
.tvs-gmap span{margin-left:auto;color:var(--tv-icon,#B45309);text-decoration:none}
=======
.tvs-gmap span{margin-left:auto;color:var(--tv-link,#92400E);text-decoration:none}
>>>>>>> NEW
<<<<<<< OLD
  .tvs-link{background:none;border:0;color:var(--tv-icon,#B45309);text-decoration:underline;
=======
  .tvs-link{background:none;border:0;color:var(--tv-link,#92400E);text-decoration:underline;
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
.gl-f small{display:block;color:#8A7355;font-size:.78rem;margin-top:.15rem}
=======
.gl-f small{display:block;color:var(--tv-meta,#6B5A43);font-size:.78rem;margin-top:.15rem}
>>>>>>> NEW
<<<<<<< OLD
<p class="text-sm mt-1 text-[#8A7355]">No videos yet.
=======
<p class="text-sm mt-1 text-[#6B5A43]">No videos yet.
>>>>>>> NEW
<<<<<<< OLD
<p class="text-xs mt-2 text-[#8A7355]">Your Channel is
=======
<p class="text-xs mt-2 text-[#6B5A43]">Your Channel is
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
