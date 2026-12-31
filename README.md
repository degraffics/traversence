# Traversence

The record of Traversence's governance and technical documentation. `main` is the one current copy.

The site's code isn't here. It runs on the server and in OneDrive, and its live mirror is
[`degraffics/traverse-3way-sync`](https://github.com/degraffics/traverse-3way-sync) (`sync-storage/` = `website/`,
`sync-app/` = `app/`, `sync-trvgo/` = `trvgo/`). Build rules for Claude sessions are in `CLAUDE.md`.

## Start here

| File | What it is |
|---|---|
| `charter.md` | Mission and vision |
| `prd.md` | Functional spec and feature roadmap |
| `architecture.md` | System architecture and operational spec (living) |
| `traversence-platform-spec.md` | The live master technical spec: an append-only phase log |
| `decisions/` | Architecture Decision Records, numbered `0001`–`0184`; `0183` is the operating model (guard rails, money, claims); `0184` is the support queue (fields, statuses, stage checks). A newer decision can replace an older one. |

## Business and brand

| File | What it is |
|---|---|
| `commercial.md` | Pricing tiers, partner model, revenue and cost projections |
| `brand.md` | Brand identity and UI/UX guidelines |
| `regions.md` | Pilot geography: geo-hub zones, micro-clusters, towns |
| `phases.md` | Phased development and phase gates |
| `future-considerations.md` | Parked, speculative ideas (not scheduled) |
| `claude-docs/` | Exports of the Claude Docs: Traversence BRD and FRD, SJ Portables BRD and FRD, competitive positioning |

## Site structure and admin

| File | What it is |
|---|---|
| `site-audit/pages.md` | Page structure and routing: every page, live or coming (it replaced `routes.md`, archived in `site-audit/archive/`, P6) |
| `master-aos.md` | Master Administrative & Operational Specification (Traversence and TRVGO) |
| `aos-gap-review.md` | What's built and what's left against the AOS |
| `ux-review.md` | UI/UX check of the visitor path, start to finish, against the build standards (2026-11-01) |
| `admin-architecture.md` | The admin: modules, widgets, workflows |
| `admin-map-v2.md`, `workspace-map.md`, `admin-rebuild-batch-plan.md` | Admin structure proposals and the rebuild plan |
| `business-portal-architecture.md` | The business portal (the admin, scoped to a business) |
| `marketplace-architecture.md` | The marketplace (§8: the hand-off for storefronts and Connect your domain) |
| `market360-build-briefs.md` | The seven build briefs for Market 360° (decisions/0141, 0142), one zip each, in order |
| `community-scope.md` | Community build: what's live and proposed, how it compares (Nextdoor, Google, Meta, Messenger, AI chats), its decisions |
| `toolkit.md` | The Traversence toolkit |
| `faq.md` | The site's FAQ, shipped as `app/ui/faq.md` |
| `archive.md` | Register of archived and removed site pages |
| `design/` | Reference mockups and the design directives (`css-theme-brand.md`, `table-standard.md`); index in its README |

## Process

| File | What it is |
|---|---|
| `workflow.md` | How the documentation is governed and kept |
| `research/` | Research notes and audits, dated; index in its README |
| `site-audit/` | The site audit and phased releases (decisions/0145): phases, punch list, rules, scorecard, page tree, paths, page map, proposals |
| `tools/page-audit/` | The site audit's code checks, the zip check, check-out (`checkout.py`), the delivery log, the browser and path checks, the search and layout probes, Piece 3's before-and-after check; index in its README |
| `.github/workflows/release-ping.yml` | Tells the live site the moment a build lands in `releases/inbox/` (`/api/releases-pull.php`), so it's taken within a minute |
| `.github/workflows/live-read.yml` | A build's live read (Jason, 2026-11-23): Run workflow signs in as the test Executive, reads only the named admin pages (`tools/page-audit/live-read.mjs`), keeps them one day as the run's artifact, sealed to the `LIVE_READ_KEY` secret (nothing uploaded without it; the verifier opens it with `tools/page-audit/sealed.py` and deletes it: sm-liveread-artifact), never committed; no page's words go in its log (the repository is public): with `expect` (what each page must show) the log says only CHECK PASS/FAIL and numbers (a pattern's, the site share's, the queue's size; Done-when results without their words), which a session reads with `python3 tools/page-audit/live_read_words.py <run id> [<key>]` (it then deletes the log; sm-liveread-words) |
| `tools/batch/` | `batch.py`: non-urgent analysis sent to Claude's Batch API at half price, from the API credit, never the site's $40 (Jason, 2026-11-28): submit with a `--max-usd` limit, status, fetch the answers and the real cost into `research/ai-results/`; needs `BATCH_API_KEY` in the environment; every job names its Work-queue ticket, or it's refused (`test_batch_ticket.py`; Jason, 2026-11-28); $50 a month of API credit (Jason, 2026-12-03, decisions/0180's note): month-to-date spend tracked, new submits stop at the ceiling |
| `tools/` | Each build's tests by area (`*-tests/`), `ticket.py` (no work without a ticket) and the Work queue's seeds; index in `tools/README.md` |
| `.claude/settings.json` | Claude Code permissions for sessions here: archiving a finished session (Jason, 2026-11-18), and emailing or pushing to Jason (2026-11-25), are allowed without a prompt, and so are the repo's release and ticket tools (`send.py`, `checkout.py`, `queue.py`, `support_move.py`; Jason, 2026-12-24); CLAUDE.md's Standing OKs lists the rest |
| `.claude/skills/page-review/` | The page review (Phase 4): findings to verdicts and proposals in `site-audit/proposals.md` |
| `handoffs/` | Hand-offs from one Claude session to the next (`session-manager.md`, `builder-playbook.md`, `decided-not-live.md` and each build's record); index in its README |
| `deliveries/` | Every zip and whether each file reached the live site (generated); `deliveries/releases/`: each release's record, written by the site's Releases page |
| `releases/batch.json` | Today's batch for the Founder's OK, written by the session manager (decisions/0179 rule 1; P2-5); `gauges.py` carries it, and `releases/gauge-pickups.json`'s emailed answers, into `gauges.json` |
| `releases/inbox/` | Claude's finished builds as release zips (put there by `tools/page-audit/send.py`); the live site takes each onto staging (decisions/0159 §5, Phase 6) |
| `CLAUDE.md` | Rules every Claude session follows (loaded automatically) |
| `readme-history.md` | The original README's change log, Sept–Oct 2026 |

## Workers

| Folder | What it is |
|---|---|
| `workers/crawler/` | The guide-crawl worker (Railway; Common Crawl's bulk reads from its URL Index since 2.15.0, `tests/test_cc_columnar.py`), and W0 Indexer (`indexer.py`, always on, its own Railway service from `railway.indexer.json`; decisions/0164 §1.4) |
| `workers/video/` | The video worker: 720p and 1080p copies of posted videos (Railway, ffmpeg, decisions/0153 §8) |
| `workers/storefront-edge/` | The edge for businesses' own domains on their storefronts (Fly.io, decisions/0139) |
| `workers/lexicon/` | Builders for the site's word data (from WordNet) |
| `extension/vault/` | The Traversence Vault browser extension (Chrome and Edge, staff, decisions/0156) |
