#!/usr/bin/env bash
# tools/page-audit/pw-install.sh — Playwright and Chromium for the runners' page jobs (beforeafter, live-read, pm-task,
# search-probe, site-checks), one way for all (help plan G28, #628).
# Why: on some ubuntu-26.04 runners (provisioner 20261207.648) apt-get update reached only packages.microsoft.com, not the
# Ubuntu archive, so `playwright install --with-deps` couldn't find its fonts (fonts-unifont, xfonts-cyrillic…) and the after
# look or live read failed (runs 48575613534, 48567484418, 48642148895); a retry on the same runner fails the same way, and
# beforeafter.yml's retries ran apt under `timeout`, which can leave dpkg's lock behind.
# How: the npm package (retried: the registry can blink); the browser's system packages once, apt never killed, waiting for
# apt's lock rather than failing on it; when they can't be installed, the browser alone (the runner image already carries
# Chromium's libraries; the fonts are only fallbacks), said as a warning so the log shows it. Exit 1 only when the browser
# itself can't be had.
#   bash tools/page-audit/pw-install.sh            (PW_VERSION overrides the pinned version)
set -u
V="${PW_VERSION:-1.48.2}"
for i in 1 2 3; do
  timeout 150 npm install --no-save --no-audit --no-fund "playwright@$V" && break
  [ "$i" = 3 ] && { echo "::error::npm couldn't install playwright@$V"; exit 1; }
  echo "npm install try $i didn't finish; trying again"; sleep 5
done
# apt's lock: wait up to 3 minutes for another apt (the image's own unattended upgrade) rather than fail on it
export DEBIAN_FRONTEND=noninteractive
if command -v fuser >/dev/null 2>&1; then
  for i in $(seq 1 36); do sudo fuser /var/lib/dpkg/lock-frontend /var/lib/dpkg/lock >/dev/null 2>&1 || break; echo "apt is busy; waiting"; sleep 5; done
fi
if npx playwright install-deps chromium; then
  echo "Chromium's system packages: installed."
else
  echo "::warning::Chromium's system packages couldn't be installed on this runner (apt: $(grep -h '^deb\|^URIs' /etc/apt/sources.list /etc/apt/sources.list.d/* 2>/dev/null | grep -c archive.ubuntu) Ubuntu archive source(s)); going on with the browser alone (help plan G28)."
fi
for i in 1 2 3; do
  npx playwright install chromium && { echo "Chromium: installed."; exit 0; }
  echo "Chromium download try $i didn't finish; trying again"; sleep 10
done
echo "::error::Chromium couldn't be downloaded"; exit 1
