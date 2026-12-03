# Company identity: the screens (Work-queue #218)

System Configuration → Company identity (`/admin/config/identity`), rendered from the build's own code with bench data
(a made-up EIN ending 0199; no real number anywhere), at 1280 and 390, by `tools/identity-tests/identity.php` and Playwright.

| Screen | 1280 | 390 |
|---|---|---|
| The Founder (enters, replaces, puts back, shows, adds and opens the CP 575) | `company-identity-founder-1280.png` | `company-identity-founder-390.png` |
| Finance staff (last 4 only; every other action greyed with its reason) | `company-identity-finance-1280.png` | `company-identity-finance-390.png` |
| Show full number pressed (hides itself after a minute, or on Hide) | | `company-identity-shown-390.png` |

The admin's page frame (header, sidebar, section dropdown) isn't drawn; the section's content is, with the admin kit's
CSS and tokens. No sideways scroll at 390; the entry box gets tv-password.js's Show/Hide.
