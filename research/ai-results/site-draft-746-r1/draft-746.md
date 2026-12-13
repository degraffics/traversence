PLAN:
Nothing new to build (decisions/0069; #746). All three files are already live and meet the Done-when. Naming them here, each with its fingerprint, is for the AFTER audit.
- app/lib/AccountBoundary.php: ROOTS lists public_html/traversence, its trvgo folder, staging.trvgo.us and traversence-private. check(), inside() and cpanel() refuse any path outside them, symlink loops included. Read-only calls (READS) may look anywhere inside the account's home and only report.
- app/lib/CPanel.php: uapi() and api2() both call self::boundary(), which calls AccountBoundary::cpanel before any request goes out. That covers every Fileman call and every cron call.
- app/lib/StrayFolders.php: only lists (Fileman list_files and get_file_content, DomainInfo domains_data). It carries the read-only NOTE, and report() sets 'ours' => false. Its only mutating path is CPanel, which refuses outside the boundary.
- Test: tools/hostfolders-tests/account-boundary.php already exists and passes (60 passed, 0 failed). The apply session adds none.
Assumes: no change is needed to any file, so CHANGES is empty and applying this draft leaves the files as they are.

FILES:
app/lib/AccountBoundary.php @ 5dc7638830b5cc3f
app/lib/CPanel.php @ 4e931e60f8cafb29
app/lib/StrayFolders.php @ a4c6425b0b519ace

CHANGES:
