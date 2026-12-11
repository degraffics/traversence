PLAN:
- Cannot finish: this draft puts one question under QUESTIONS, because the ticket's decision text can be read two ways and the code I was given does not settle it.
- The ticket's brief says co-owner cover is counted once per shared pot, with spending summed by charged_to against that pot's own cents. Its later line says "per pot, not per member across pots". Both agree on per pot, so the rule itself is clear.
- What blocks a correct change: the current state() spent query sums cost by created_by for kinds 'topic_assist' and 'item_write'. The new cover rule needs, per member, a total over their own pot plus each business pot they co-own, and ai_jobs rows from 'free' asks are not charged to any pot. Where those free asks fall under the cover is not stated. Counting them under the member's own pot (by created_by) is what the brief says for "the member's own pot keeps created_by", so I treat that as decided.
- The reserve/settle lifecycle also needs the ai_jobs.status column type. The brief says the apply session checks this, so it is an Assumes, not a question.
- Assumes: AiClient::reserve and settle are new; ai_jobs.status accepts 'reserved' (the apply session verifies, else adds a migration).
- Assumes: Team::listingsOf returns [id => ['role', 'name']] as AiCredits already uses it.
- Assumes: Thresholds::get returns the stored or default value for 'ai_cover', as read now.
- I give no CHANGES, because the lock-and-reserve flow in AiAssist::ask and ItemWriter::write cannot be written safely without knowing the ai_jobs schema (status type, charged_to length 20, which truncates 'listing:<id>' for large ids) and the user's decision on the free-ask accounting above. A guessed schema edit risks a failed migration.

FILES:

CHANGES:

QUESTIONS:
- ai_jobs.charged_to is cut to 20 characters in AiClient::record (mb_substr 0,20), and its column width is not shown. Is the column at least 20 wide, so 'listing:<id>' holds for every id, and is ai_jobs.status an enum or a varchar? This decides whether the reserve step needs a migration, and only the live schema can answer it.
