# Identity tests

- `identity.php`, `identity-cards-test.php`: the company's identity (Work-queue #218): the sealed EIN and the CP 575, on MariaDB.
- `variants.php` (#339 r2): the listing identity check (`ListingIdentity`) sees a name or address written another way.
  The 7 live 'same' pairs of support move 1216 are same and exact; practitioners on one hospital line, Libertyx's ATMs,
  Tim's Landscape Creations at two addresses and Hatch Auto / Hatch Toyota are not. No database:
  `php variants.php <mirror's sync-app with the release's app/ laid over>`.
