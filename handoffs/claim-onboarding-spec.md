# Claim onboarding spec (Jason, 2026-12-30)

Support ticket key `claim-onboarding` (move 564). The text of Jason's document "Claims_Onboarding.docx", kept verbatim as the request.
The business card it goes with reads: FREE BUSINESS LISTING ON TRAVERSENCE.COM. 1 Claim Your Listing: trvgo.us/claim. 2 Publish stories & offers. 3 Grow your customer base.
Scan to claim (QR). Jason DeGraff, Founder, text/call 602-708-3795. Building connections & commerce to grow local economies.

Jason's asks alongside it: (1) trvgo.us/claim receives prospects and drives them to the claim page; (2) the claim page changes below;
(3) our own GO code creation path that bypasses the cart and always makes dynamic codes.

---

Traversence claim.php — Listing Claim & Onboarding Specification

Platform: Traversence (traversence.com/claim.php | Short Link / GO Code: trvgo.us/claim)Parent Entity: TRVGO LLC (DBA Traversence.com)Mission Tagline: Building connections & commerce to grow local economies.Target Audience: Local business owners, trades, service providers, and community organizations—many scanning the Traversence business card on a mobile phone, with or without a website.

ACTION: Scan or Type: Trvgo.us/claim into a browser to proceed…

1. Strategic Overview & Design Principles

This specification streamlines claim.php from a combined account gate / submission form / promo page into a single, mobile-first, white-glove onboarding flow. Every design choice mirrors the physical business card handed to prospects:

Zero Mental Fork ("Who & Where" First): Prospects should never have to guess whether their business is already indexed on Traversence before they start. One search-first gate routes them automatically to Claim or Add.

Card-to-Screen Continuity: Mirror the business card's 3-step promise (1. Confirm details -> 2. Enter email code -> 3. Publish stories & offers) and the mission tagline ("Building connections & commerce to grow local economies.").

Progressive Verification (No Premature Sign-In Wall): Keep account creation and email verification at the very end of the flow. Preserve everything the owner enters in PHP $_SESSION and/or browser sessionStorage.

No Social OAuth Scraping Overhead: Google and Facebook OAuth do not return business profile data without complex app reviews and permissions. Stick cleanly to email-code verification plus optional business card photo verification.

Human Backup Always Visible: Provide a calm, direct escape hatch for owners who prefer personal setup: Free to claim • No website needed • Prefer personal setup? Text/call Jason at 602-708-3795 or email support@traversence.com.

2. Visual & Header Guidelines

Palette: Warm earth-tone brand identity — deep umber (#3E2B1F), warm vellum (#EFE3C8), and parchment (#f8f5ec).

Header Discipline: Remove the global directory search bar and category dropdowns on claim.php to prevent exit ramps. Keep only a subtle ‹ Back to Get Local link and a quiet help link.

3. End-to-End User Flow

Phase 0: The "Who & Where" Entry Gate (Initial Screen)

Keep the initial screen minimal so it fits cleanly above the fold on mobile devices.

Headline: Claim or Add Your Free Listing

Subhead: Let’s check if your business is already on Traversence.

Inputs:

Who: Business name (required)

Where: Town / City + State (defaulted to AZ, editable)

Primary Button: Find My Business (plus live autocomplete once both fields contain 2+ characters)

Quiet Secondary Link: Not the owner? Suggest a business instead

Phase 1: Smart Routing (MySQL Lookup Results)

Query the existing MySQL entities database using normalized matching (strip punctuation, apostrophes, and common suffixes like LLC, Inc., and The). Route prospects based on the result:

Match Result

What the Prospect Sees

Next Action

Unclaimed Exact / Close Match

Compact card showing Business Name • Town, ST • Category • Address

Claim This Listing — Jumps directly to Phase 2 with existing record data pre-filled for quick review.

Multiple Matches (e.g., NEXUS / multi-location or similar names)

List of matching cards with street address or unit clearly differentiated

Select the exact location to claim, OR tap My business isn't listed here to open Phase 2 (Add New).

Already Claimed

Notice: "This listing is already managed by an owner."

Request Access / Contact Support — Routes to manual support without hitting a dead end.

No Match Found

Positive prompt: "[Business Name] in [Town, ST] isn't listed yet—let's get you live in 2 minutes."

Automatically expands the Add New Business form in Phase 2 with Name, Town, and State pre-filled.

Phase 2: Fast-Track Auto-Fill, Essentials & Verification

3-Step Progress Strip

Display directly above the form fields to mirror the business card:1. Confirm details -> 2. Enter email code -> 3. Publish stories & offers

Fast-Track Auto-Fill Options (Top of Phase 2)

Reduce mobile typing—especially for owners without websites—using two optional shortcuts:

Snap a Photo of Your Business Card (Primary Fast-Track & Verification Accelerator):

Mobile camera trigger: <input type="file" accept="image/*" capture="environment">

Server-side OCR extraction extracts JSON fields: business_name, owner_name, phone, email, street_address, city, state, website.

Pre-fills the form with a label: "Read from your card — please double-check."

Acts as a trust and verification signal alongside the 6-digit email code (never shown publicly on the listing).

Privacy note under button: "For verification & quick setup only—never shown publicly."

Paste Your Website URL (Instant PHP cURL Pre-Fill):

Only runs synchronous real-time fetch for standard business websites (3–5 second timeout).

Prioritizes JSON-LD (schema.org/LocalBusiness) structured data first, then falls back to <title>, <meta name="description">, og:image, mailto:, and tel: links.

Marks populated fields as "Imported from your website — please confirm."

Graceful fallback if blocked or timed out: "Couldn't read that site automatically—we saved the link and you can fill in the basics below."

Facebook Page URL (Async / Background Enrichment Only):

Do not scrape Facebook in real time during signup (login walls and rate limits from shared hosting IPs cause timeouts).

Accept and validate the URL, save it to the listing record, and let the background research crawler or manual review enrich it later.

Core Form Fields (Add New Business)

Business Name & Town/State: Pre-filled from Phase 0 (editable).

Categories: Pick up to 4 categories (first = main listing).

Business Phone: Cell phone is fine.

Business Email: Private contact/verification email (accept any valid ABC@BCA.AAA format, including personal Gmail/Yahoo addresses—never restrict to role-based emails). Note clearly that it is not shown publicly. Only display the "Yours is filled in" message if the user is actually signed in.

Location: Street address OR Use where I am now map pin button with privacy note: "Only used to set your initial map pin if you don't have a street address."

Collapsed Optional Drawer: Add hours, website, Facebook, & what you offer (optional)

Primary Submit Action & Verification

Button: Email Me My Activation Code

Account creation or sign-in is handled seamlessly inside this final step.

Send a 6-digit verification code to the entered email address. Once confirmed, the listing goes live.

Phase 3: Confirmation & Immediate Momentum

Land the verified owner directly on their live listing dashboard.

Present one clear next win that echoes Step 2 on the business card: "Add your first story, photo, or offer."

4. Technical Implementation Checklist (PHP 8+ / MySQL)

Name Normalization on Lookup: Normalize case, strip punctuation/apostrophes, and ignore trailing suffixes (LLC, Inc, The) during the Phase 0/1 SQL lookup to prevent duplicate listings across spelling variations.

State Persistence: Store Phase 0 inputs and Phase 2 form/import payloads in $_SESSION (with sessionStorage backup on the client) so owners never lose typed data during email verification or mobile back-navigation.

Secure Card Photo Storage: Store uploaded business card images outside the public web directory (or inside an access-controlled admin folder), recording only the protected file path in MySQL for quick founder/admin verification.

Email Validation Rule: Accept any valid email matching standard ABC@BCA.AAA formatting—do not penalize or block small businesses using personal email providers.

Footer & Support Strip: Keep the lower page clean with a single authoritative footer strip containing Free to claim • No website needed • Prefer personal setup? Text/call Jason at 602-708-3795 or email support@traversence.com and avoid duplicating the top CTA block.

Additionally, explaining NAP (Name, Address, Phone) is a great addition, as long as you keep it off the critical path so it doesn't slow down mobile signups.

Small-town business owners often don't know the marketing acronym "NAP," and many accidentally hurt their own local SEO by listing "St." in one place, "Street" in another, or a personal cell phone on Facebook and a landline on Google. Framing it in plain English positions Traversence as a partner that knows how local visibility works—without turning claim.php into a textbook.

Where to Put It in claim.php

Don't put a big lecture above the form: Keep Phase 0 (Who & Where) and the top of Phase 2 crisp and fast.

Do put a tiny inline helper right next to Name, Address, and Phone in Phase 2:

Pro Tip — Match your Name, Address & Phone (NAP): Use the exact same business name, street address, and phone number you show on Google, Facebook, or your business card. Search engines use matching info to verify you're real and rank you higher locally.

Optional expandable link (Why does this matter?): Tapping it opens a brief 3-bullet tooltip explaining:

Builds trust with Google & AI search: Consistent details across directories prove your business is legitimate and active.

Helps customers actually reach you: No dead phone numbers or conflicting addresses when someone is ready to call or drive over.

Protects against duplicates: One exact Name + Town + Phone identity keeps your reviews and authority in one place instead of splitting them.

Bonus Value for Your Card-Scan & Website Auto-Fill

Because your Phase 2 flow already pulls data from a business card photo or website URL, you can even turn NAP into a subtle feature: "Imported from your card — double-check that this matches your Google/Facebook listing so customers and search engines always see the same info."

