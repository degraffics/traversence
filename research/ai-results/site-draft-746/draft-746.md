PLAN:
No code change. The boundary named in #746 is already built and live (decisions/0069; AccountBoundary::ROOTS), and the brief says nothing new is to be drafted.
- app/lib/AccountBoundary.php: ROOTS holds the four own folders (public_html/traversence, its trvgo, staging.trvgo.us, traversence-private). check(), inside() and cpanel() refuse any path outside them, and resolve() follows symlinks and refuses link loops.
- app/lib/CPanel.php: uapi() and api2() call self::boundary(), which calls AccountBoundary::cpanel, before anything is sent. That covers Fileman and the Cron calls.
- app/lib/StrayFolders.php: it only calls Fileman::list_files, Fileman::get_file_content and DomainInfo::domains_data. All are read-only calls that AccountBoundary::READS allows inside the home. It carries the read-only NOTE.
- Test: tools/hostfolders-tests/account-boundary.php already exists. The brief says it passes 60, fails 0. The applying session adds no test.
Assumes: none. The brief states the existing test result; I did not run it.
Assumes: the brief's "Fileman" means cPanel's Fileman module called through CPanel::uapi, and no separate Fileman class exists. I was given no such class.
FILES:
(none: no file is changed)
CHANGES:
(none)
