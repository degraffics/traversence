```yaml
name: Batch on the record
# decisions/0182 release 1, ticket #286 (widens move 879). The PM asks (AuditClock::batch → repository_dispatch 'pm-batch'
# {jobs, ticket, max_usd}), or a person does (workflow_dispatch). Submit, record it on the ticket, poll with backoff
# (1, 2, 4… min, capped at 10, 3 h), fetch, BLANK check, then commit the answers under research/ai-results/<name>/ with
# the ticket's records (cost, BLANK, paths) in releases/queue-moves.json, the way beforeafter.yml commits its verdict.
# A failure or timeout becomes an incident on the ticket (0182 §2.4), never a retry. Resume: batch=<id>.
# Secrets: BATCH_API_KEY.
run-name: pm-batch #${{ github.event.client_payload.ticket || inputs.ticket }} ${{ github.event.client_payload.jobs || inputs.jobs }}
on:
  repository_dispatch:
    types: [pm-batch]   # client_payload: {jobs, ticket, max_usd, by, batch?}
  workflow_dispatch:
    inputs:
      jobs: { description: 'The jobs file on main (.jsonl)', required: true }
      ticket: { description: 'Its Work-queue ticket number', required: true }
      max_usd: { description: 'The most it may spend (US dollars, at most 50)', required: true }
      batch: { description: 'Resume only: an existing batch id', required: false, default: '' }

permissions:
  contents: write

jobs:
  batch:
    concurrency:
      group: pm-batch-${{ github.event.client_payload.ticket || inputs.ticket }}
      cancel-in-progress: false
    runs-on: ubuntu-latest
    timeout-minutes: 210
    env:
      JOBS: ${{ github.event.client_payload.jobs || inputs.jobs }}
      TICKET: ${{ github.event.client_payload.ticket || inputs.ticket }}
      MAX_USD: ${{ github.event.client_payload.max_usd || inputs.max_usd }}
      BATCH_IN: ${{ github.event.client_payload.batch || inputs.batch }}
      RUN: ${{ github.server_url }}/${{ github.repository }}/actions/runs/${{ github.run_id }}
    steps:
      - uses: actions/checkout@v4

      - name: Who commits
        run: |
          git config user.name "pm-batch"
          git config user.email "pm-batch@users.noreply.github.com"

      - name: What was asked
        run: python3 tools/batch/pm_batch.py check

      - name: Submit
        if: env.BATCH_IN == ''
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py submit "$JOBS" --max-usd "$MAX_USD" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the submit stopped: nothing was sent" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }
          echo "BATCH=$(python3 tools/batch/pm_batch.py batch-id)" >> "$GITHUB_ENV"

      - name: Record the submit on the ticket now
        if: env.BATCH_IN == ''
        run: |
          python3 tools/batch/pm_batch.py commit --msg "Batch: task #$TICKET submitted ($BATCH)" || echo "::warning::The submit record goes with the answers' commit."

      - name: Poll (1, 2, 4… minutes, capped at 10; 3 hours)
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: python3 tools/batch/pm_batch.py poll

      - name: Fetch
        env:
          BATCH_API_KEY: ${{ secrets.BATCH_API_KEY }}
        run: |
          python3 tools/batch/batch.py fetch "$BATCH" --jobs "$JOBS" --out "$OUT" --defer-records "$RUNNER_TEMP/pm-batch-moves.json" \
            || { echo "the fetch of $BATCH stopped; answers saved so far are kept" > "$RUNNER_TEMP/pm-batch-why.txt"; exit 1; }

      - name: The BLANK check
        run: python3 tools/batch/pm_batch.py blank --out "$OUT"

      - name: Commit the answers and the ticket's records
        run: |
          python3 tools/batch/pm_batch.py commit --out "$OUT" --msg "Batch: task #$TICKET answers ($BATCH), $OUT"

      - name: Tell the site the answer is ready (/api/queue-pull.php)
        if: always()
        continue-on-error: true
        run: |
          url=https://traversence.com/api/queue-pull.php
          cookie='humans_21909=1'   # the host's bot check (research/bluehost-bot-check-2026-11-15.md)
          for try in 1 2 3; do
            code=$(curl -sS -o out.txt -w '%{http_code}' -X POST --max-time 60 -A 'Mozilla/5.0 (compatible; TraversenceQueuePing/1.0)' -H 'Content-Type: application/json' -H 'Accept: application/json, */*' --data '{}' -b "$cookie" "$url" || echo 000)
            echo "try $try: $code"; head -c 1500 out.txt; echo
            if [ "$code" = 200 ] || [ "$code" = 404 ]; then exit 0; fi
            if [ "$code" = 409 ]; then n=$(grep -o 'humans_[0-9]*=[0-9]*' out.txt | head -1); [ -n "$n" ] && cookie="$n"; fi
            if [ "$code" = 429 ]; then sleep 25; continue; fi
            sleep 10
          done
          echo "::warning::The site didn't apply the moves now; the next ping (10 minutes) will."

      - name: On a failure, an incident on the ticket (answers kept)
        if: failure()
        run: |
          python3 tools/batch/pm_batch.py incident || true
          python3 tools/batch/pm_batch.py commit --out "${OUT:-}" --msg "Batch: task #$TICKET stopped (${BATCH:-not sent})"
```