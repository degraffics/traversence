#!/bin/bash
# tools/signup-tests/check-signup.sh <base>: Create account's human check (decisions/0097) and the site's own checks (0145 §3),
# on the design harness with TURNSTILE keys and HEALTH_TOKEN=harness-health-token in its .env. Gate 1's sign-up path
# (2026-12-02): "Create account didn't say Check your email" on staging, as register.php asked the headless check for a
# captcha that sign-in lets it skip. Expect: a person without the captcha refused; a check address with the token through;
# the token on any other address, or a wrong token, refused.
B=${1:-http://127.0.0.1:8790}; ok=0; bad=0; J=$(mktemp)
t() { if [ "$2" = "$3" ]; then ok=$((ok+1)); echo "ok   $1"; else bad=$((bad+1)); echo "FAIL $1 [got $2, want $3]"; fi; }
reg() {   # reg <email> <token or ''>: the HTTP status of Create account without a captcha
  rm -f $J.c; local csrf; csrf=$(curl -s -c $J.c -b $J.c -A 'Mozilla/5.0 Chrome/130' "$B/api/auth/session.php" | python3 -c 'import json,sys;print(json.load(sys.stdin).get("csrf_token",""))')
  curl -s -o $J -w '%{http_code}' -c $J.c -b $J.c -A 'Mozilla/5.0 Chrome/130' -H 'Content-Type: application/json' -H "X-CSRF-Token: $csrf" ${2:+-H "X-Check-Token: $2"} \
    -d "{\"email\":\"$1\",\"password\":\"Tv!harness9A\",\"over_18\":true,\"home_country\":\"US\"}" "$B/api/auth/register.php"; }
n=$RANDOM$RANDOM
t "a person with no captcha is refused" "$(reg person$n@example.com '')" 400
t "a check address with no token is refused" "$(reg check+a$n@traversence.com '')" 400
t "the token on someone else's address is refused" "$(reg person2$n@example.com harness-health-token)" 400
t "a wrong token is refused" "$(reg check+b$n@traversence.com wrong-token)" 400
c=$(reg check+su$n@traversence.com harness-health-token); t "a check address with the token gets through the human check" "$([ "$c" != 400 ] && echo through || echo "refused ($c): $(head -c 200 $J)")" through
rm -f $J $J.c; echo; echo "$ok passed, $bad failed"; [ $bad = 0 ]
