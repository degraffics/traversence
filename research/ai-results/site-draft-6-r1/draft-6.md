PLAN:
- I can only change the three listed files, and I can see only manifests.php. The brief says PaidLedger must read Operations::register(), Operations::costs(), OutsideServices::COMPANIES and Services::PLANS, but I cannot see any of those files. I do not know their method names, array shapes, field names or billing-page URL fields, so I cannot write PaidLedger.php or the console file without inventing them.
- What I can do safely is the manifests.php edit: add the 'paidledger' section (Ledger) beside 'costs', with html renderer tv_admin_mod_paid_ledger. I do not add a require_once for the console file, because adding it without the console file existing would fatal every admin page.
- The new files PaidLedger.php and paid-ledger-console.php are not drafted. I need the shapes of Operations::register() and Operations::costs(), OutsideServices::COMPANIES and its billing-link field, Services::PLANS, and how another console file such as bookkeeper-console.php draws its table and cards (the tv-bleed and data-out conventions).
- Once those are supplied, the next pass adds the two new files, the require_once at the top of manifests.php, and the test file named in the ticket.

FILES:
app/admin/manifests.php @ c6e456045494ee6d

CHANGES:
=== app/admin/manifests.php ===
<<<<<<< OLD
        'board' => $W('Workflow board', 'chart', [['html', 'tv_admin_mod_board']]),
=======
        'paidledger' => $W('Ledger', 'chart', [['html', 'tv_admin_mod_paid_ledger']]),   // one row per paid account: cap, spend, bills, source (Work-queue #6; app/admin/paid-ledger-console.php)
        'board' => $W('Workflow board', 'chart', [['html', 'tv_admin_mod_board']]),
>>>>>>> NEW

QUESTIONS:
- What are the exact shapes returned by Operations::register(PDO) and Operations::costs(PDO) (keys for service, cap, cost this month, provider/source words, services spend, plans)?
- What are OutsideServices::COMPANIES's structure and the field holding each service's billing-page URL, and the structure of Services::PLANS?
- Please supply app/admin/bookkeeper-console.php (or similar) so the new console matches the existing table/card, tv-bleed and data-out conventions, and say where the require_once should sit at the top of manifests.php (it currently has none).
- Until those are known, the 'paidledger' section points at a renderer that does not exist yet; should it ship hidden, or wait for the next pass?
