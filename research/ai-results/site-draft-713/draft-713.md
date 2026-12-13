PLAN:
The only file I was given under tools/page-audit is a directory listing (names, shas and sizes), not the text of tools/page-audit/paths.mjs. I cannot write an OLD block that matches exactly once in a file whose content I have not seen, and a new path has to follow the structure paths.mjs already uses. The same goes for the town list in towns.mjs and for the sandbox flow in paths-staging.mjs.
Without those, I would be guessing:
- how paths.mjs declares a path (the object shape, the step helpers, the assertions, the exit code and how "green" is reported),
- which towns are the 1A towns and their URL slugs,
- how the sandbox is selected so that no real money moves (a sandbox host, a test payment token, a flag),
- the Shop, plan-buy and Marketplace-buy routes and their button, form and confirmation selectors.
Assumes (nothing carried yet; these would be read from the files once given): none of the above is assumed in code. Writing it would put invented selectors and routes into a money-protecting gate, which would make a green result meaningless.
The "5 runs in a row" part of the Done-when is a run result, not a code change. It is recorded by whoever runs the paths in the sandbox, after the Tier 4 review. It is outside what this draft can change.
FILES:
(none; no change drafted)
CHANGES:
(none)
QUESTIONS:
- Please carry the text of tools/page-audit/paths.mjs (and the parts of towns.mjs and paths-staging.mjs that name the 1A towns and the sandbox switch) so the new eat/stay/see/read-guide, Shop, plan-buy and Marketplace-buy paths can be written in the file's own shape. Only the directory listing was supplied, so there is nothing to anchor an OLD block to.
