# tools/args_guard.sh — the shell twin of tools/args_guard.php (support ticket 405, sm-test-copies-root): sourced by tools
# whose cp -r / rm -rf takes a path from an argument. Refuses (one usage line, exit 2) BEFORE any copy when the path is
# missing or empty, resolves to /, $HOME or a folder above it, sits one level under /, or (a source) lacks its marker.
#   . "$(dirname "$0")/../args_guard.sh"
#   tv_guard_src "<usage>" "$LIVE" lib      # a source: must exist as a folder holding its marker (marker optional)
#   tv_guard_dst "<usage>" "$OUT"           # a destination: may not exist yet; its parent must
tv_guard_squash() { printf '%s\n' "$1" | sed 's#//*#/#g'; }   # bash's pwd -P keeps a leading '//' (POSIX allows it): collapse every run of slashes (R&QA, move 1589)
tv_guard_why() {   # $1 path, $2 1 = source, $3 marker
  [ -n "$1" ] || { echo "is missing or empty"; return 0; }
  if [ -d "$1" ]; then r=$(cd "$1" && pwd -P)
  elif [ "$2" = 1 ]; then echo "is not a folder ($1)"; return 0
  else par=$(cd "$(dirname "$1")" 2>/dev/null && pwd -P) || { echo "has no parent folder ($1)"; return 0; }; r="${par%/}/$(basename "$1")"; fi
  r=$(tv_guard_squash "$r"); r="${r%/}"
  [ -n "$r" ] || { echo "resolves to / ($1)"; return 0; }
  if [ -n "${HOME:-}" ]; then h=$(cd "$HOME" 2>/dev/null && pwd -P || echo "$HOME"); h=$(tv_guard_squash "$h"); h="${h%/}"
    if [ -n "$h" ]; then case "$h/" in "$r/"*) echo "resolves to \$HOME or a folder above it ($r)"; return 0;; esac; fi; fi
  case "${r#/}" in */*) ;; *) echo "is too near / ($r)"; return 0;; esac
  if [ -n "${3:-}" ] && [ ! -e "$r/$3" ]; then echo "is not the expected tree (no $3 in $r)"; return 0; fi
  return 0
}
tv_guard_src() { w=$(tv_guard_why "$2" 1 "${3:-}"); [ -z "$w" ] || { echo "usage: $1   (refused before any copy: $w)" >&2; exit 2; }; }
tv_guard_dst() { w=$(tv_guard_why "$2" 0 ""); [ -z "$w" ] || { echo "usage: $1   (refused before any copy: $w)" >&2; exit 2; }; }
