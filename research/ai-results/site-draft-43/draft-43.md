I can't draft code changes for this ticket yet, because I haven't been shown the repo, and the ticket doesn't name the files or structures involved. Anything I wrote would be invented, and the session applying it would be applying guesses as if they were facts.

What I can't know from the ticket alone:

- **Where the Service register lives.** I don't know whether it's a table, a config array, a class, or a JSON file, or what field holds a service's tier.
- **How "cap" is modelled.** The ticket says the cap is the prepaid balance, which implies it is read from somewhere (a provider API, a stored figure, a manual entry). If it's a stored figure, something has to keep it current. If it's fetched, I need the endpoint and its failure behaviour.
- **What "the Ledger" is.** It might be a page, a view, or a table of spend. I don't know what it currently shows for a free-tier service or where its labels come from.
- **Which callers use Gemini, and which key each uses.** The scope line ("which key and tier each caller uses") suggests more than one key already exists. I need the call sites and how keys are selected before I can say what changes.
- **Whether a paid-tier key already exists** and where it's stored. I won't invent a key name or an environment variable.
- **What the CLAUDE.md rules R3, R7, R11 and R37 require here.** I was pointed at them but they aren't in front of me, so I can't claim the plan complies with them.

The Brief field is also empty, so there's no stated approach to build on.

To produce a plan a session can apply as written, I need:

1. The file(s) defining the Service register and its Gemini entry.
2. The code that computes or reads the cap.
3. The Ledger's rendering code.
4. A grep or listing of every place a Gemini key or tier is chosen.
5. The text of R3, R7, R11 and R37, or confirmation of which apply.
6. Where the prepaid balance comes from.

Once I have those, I'll write the plan with exact edits, PHP 8.0 compatible (no 8.1+ features such as enums, readonly properties or first-class callable syntax), and a check against "register, cap and Ledger say paid tier and the balance."

If it helps to move faster, paste the register and Ledger files plus the Gemini call sites, and I'll draft from those.
