I can't draft a real plan or code changes from this ticket yet, because I don't have what a session would need to apply anything as written. Here is what I have, what I'd be guessing at, and what I need.

**What the ticket gives me**
- Goal: Delivery reads the vendor's leg until Receive, then the leg to the client.
- Done when: Live, and Order #12 reads right.
- Scope: 0101's methods, the Change-how-it-goes step, vendor email.
- Brief: empty.

**What I cannot know from this**
1. **What "0101" is.** It could be a class, a file, a module, or a field-set ID. I'm not going to invent method names on it. R3 and R37 both argue against writing code against a surface I haven't seen.
2. **What "two legs on 0101's fields" means in the data model.** I'd be guessing at the field names, whether the legs are two sets of columns, two rows, or two address blocks, and how "Receive" is recorded (a status, a timestamp, an event).
3. **What "Delivery reads" refers to.** I don't know whether this is a screen, a document, a vendor email template, or a calculated field. The scope lists vendor email, so the email may be where the leg is read, but that's an inference, not a fact.
4. **What "a shipping work order with no ship-to comes to us" should do.** That is the title's second half, but the Goal and Done-when don't mention it. Does it default the destination to our address, or reroute the order? I won't pick one.
5. **What "Order #12 reads right" means.** I need the expected output for that order, ideally the before and after.
6. **The "Change-how-it-goes step".** I don't know where it lives or whether it's existing code to modify or a step to add.

**What I need to proceed**
- The file(s) or class behind 0101, or access to the repo path.
- The field names for the two legs and how Receive is marked.
- The current and expected rendering of Order #12.
- A decision on the no-ship-to case, or confirmation it's out of scope for this ticket.

**What I'd do once I have it**
A short plan: read 0101's current methods, add a single leg-selection method that returns the vendor leg before Receive and the client leg after, route the Delivery read and the vendor email through it, handle the no-ship-to case per your decision, then check against Order #12. I'd keep it PHP 8.0 compatible, with no match-unsafe or newer syntax.

If you can paste the relevant code or point me to it, I'll turn this into the exact diffs.
