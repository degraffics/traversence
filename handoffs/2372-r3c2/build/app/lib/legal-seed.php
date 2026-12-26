<?php
// app/lib/legal-seed.php — the first drafts of the legal templates (decisions/0142 §1): today's Terms of Use and Privacy
// Policy as sections, the Marketplace section of the Terms (§3), a Seller Agreement, the store policies' master clauses and
// the checkout line. Read once, by LegalTexts::seed, when each template is first set up; from then on the templates in
// System Configuration → Content templates are the text. Filled with Jason's values and published as v2026.1 for launch
// (LegalTexts::launch; decisions/0142's note of 2026-12-16): an attorney's review is advised, not required.
// A section changed after launch is published by LegalTexts::UPDATES once its switch is on (the Terms' buying, cart and plans for
// v2026.2: #2372 R3c-2), so these drafts can carry words a little before they're live.
return json_decode(<<<'JSON'
{
 "terms": [
  {
   "key": "summary",
   "title": "The short version",
   "body": "- Traversence helps you find places, businesses and experiences. Use it fairly and lawfully.\n- Accounts are for adults, 18 and up. What you post stays yours; you let us show it on the site.\n- GO Codes you get or buy are yours to print and use, including for your business.\n- Don't use a GO Code or a trvgo.us link to mislead people or send them somewhere harmful; we switch those off.\n- Cards are processed by QuickBooks Payments (Intuit). Your card goes straight to them; we never see or keep it."
  },
  {
   "key": "agreement",
   "title": "This agreement",
   "body": "These terms are an agreement between you and {legal_name} (\"Traversence\", \"we\"), which runs traversence.com and trvgo.us. They cover the website, its tools, short links on trvgo.us, and GO Codes (together, \"the service\"). By using the service, or by creating an account or buying something, you agree to them. Our [Privacy Policy](/privacy.php) explains what we collect and why."
  },
  {
   "key": "license",
   "title": "Your license to use the service",
   "body": "We give you a personal, limited, non-exclusive, non-transferable license to use the service as these terms allow. You may not copy, resell or rebuild the service, scrape it in bulk, get around its limits or security, or use it to build a competing directory. We own the service, its design, its software and the Traversence and TRVGO names and marks; these terms don't give you any of them, except as this section says."
  },
  {
   "key": "accounts",
   "title": "Accounts",
   "body": "- You must be 18 or older to make an account. Give true details and keep your sign-in safe; you're responsible for what happens in your account.\n- You can delete your account any time (Delete my account). We may limit or close an account that breaks these terms, as explained in the FAQ under \"Can my account be limited or revoked?\"."
  },
  {
   "key": "content",
   "title": "What you post",
   "body": "Comments, photos, journeys, suggestions and anything else you post stay yours. You give us a worldwide, free license to store, show, resize and share them on the service, for as long as they're on it. Only post what you have the right to post. Don't post anything unlawful, hateful, harassing, sexual, misleading, or that shares someone's private information. We may remove posts that break these terms."
  },
  {
   "key": "listings",
   "title": "Listings and business owners",
   "body": "Listings come from public information and from owners. We work to keep them right but can't promise every detail is current: check with the business before you go. If you claim or add a business, you confirm you're allowed to act for it, and what you add must be accurate."
  },
  {
   "key": "business-quotes",
   "title": "Quotes, invoices and orders between a business and its customers",
   "body": "- **Between them, not us.** A business can send its customers quotes and invoices through Traversence and track their orders. The agreement, the price, the work and any refund are between the business and its customer; Traversence provides the tools and isn't a party to it.\n- **Payments go to the business.** Customers pay the business directly, through its own pay link or the way it says. Traversence doesn't take, hold or pass on those payments, and payments a business records are its own records.\n- **Approving.** Approving a quote by typing your name on its page is your agreement with that business to the quote as shown, including its terms and any deposit.\n- **Discount codes.** A business's discount codes are its own offers, on its own terms (dates, limits, once per customer). A code counts as used when the quote it's on is approved; a business can switch a code off at any time.\n- **Proofs and files.** Approving a proof on a quote's page is your approval of that version, to the business. A business's proofs and files count toward its plan's storage and are handed out only through the quote's private link or to its own team.\n- **The business's responsibility.** A business sends quotes only to people it's working with, keeps its prices, taxes and terms right, and uses its customers' details only for that work, as our Privacy Policy describes."
  },
  {
   "key": "business-handover",
   "title": "Handing over a business",
   "body": "The Owner of a business on Traversence can ask someone else to take it over. Nothing changes until that person accepts; then they're the Owner, with its listing, tools, team, plan and data, and the person before stays on its team as Manager unless they leave. A paid plan's card comes off at the handover, so the previous Owner isn't charged again: the plan runs to the end of the period already paid, and the new Owner adds their own card to keep it. An unanswered request lapses after 30 days."
  },
  {
   "key": "marketplace",
   "title": "Buying from businesses on the Marketplace",
   "body": "- **Who you're buying from.** Every item on the Marketplace is sold by the business that lists it, not by Traversence. Your order is a contract between you and that business, under its store policies, which you see and agree to before you pay. Traversence isn't a party to the sale.\n- **How you pay.** Card payments go straight to the business's own payment account (Stripe or Square), and the business's name appears on your card statement. Direct payments (Zelle, bank transfer, check, cash on pickup) go straight to the business, as its instructions say. Traversence never holds your money and takes no fee from the sale.\n- **More than one business.** A cart with items from several businesses is paid business by business. Each one sends its own receipt; we also send you a summary of the orders together.\n- **Returns, refunds and problems.** Ask the business first: its store policies set returns, cancellations, deposits and pickup or delivery. If you can't resolve it, tell us (Report on the order) and we'll look at whether the business is keeping to its policies and these terms. A dispute with your card company goes to the business, which answers it.\n- **What the business promises.** Businesses agree to sell lawfully, describe items accurately, honor their posted policies, and keep to our Seller Agreement and our list of items that can't be sold here. We may pause a business's shop or remove an item that doesn't.\n- **Taxes.** Each business charges and pays its own sales tax. If you buy tax-exempt, the certificate you give that business is between you and it.\n- **Your details.** Buying from a business makes you its customer: it receives what it needs to fill your order (name, contact, address for delivery) and keeps it as its own record. It may send you marketing only if you agree at checkout, and you can stop that any time. Linking a business is different: see Linking in the [FAQ](/faq.php).\n- **Records of what you agreed to.** When you place an order we keep a record: which version of these terms and of the business's store policies you were shown, when, and from what browser. The business can include it if it answers a dispute about the order."
  },
  {
   "key": "go-codes",
   "title": "GO Codes and trvgo.us links",
   "body": "- **Yours to use.** Once a GO Code is issued to you (free or paid), you may download it, print it, and use it on anything you make, for personal or business use, with no fee to us for each use.\n- **Through trvgo.us.** Every GO Code except Wi-Fi holds a short trvgo.us address that opens what you chose (your link, contact card, event, number, email or text), so scans are counted and a mistake can be corrected after printing. A Wi-Fi code holds the network itself.\n- **If Traversence closes.** Your GO Codes stay available to download for 90 days after we announce it, re-made to hold what they do directly (your link, number, card or event, without trvgo.us), so you can keep using them without us. trvgo.us addresses, Dynamic GO Codes and subscriptions stop working, as set out in your plan's terms.\n- **Unless it's refunded or charged back.** If a paid GO Code's payment is refunded or disputed through your card (a chargeback), the code is no longer yours: it leaves your account and its trvgo.us address shows a \"not active\" page. While a dispute is open the code is paused, and it comes back on if the dispute is decided in our favor. A Wi-Fi code can't be switched off once printed, but it leaves your account and may not be used.\n- **What's in it is up to you.** You're responsible for what a code holds and where it points, and for having the right to use any logo you add.\n- **Not allowed:** codes or links that point to malware, phishing, scams, or unlawful content, that pretend to be someone else, or that collect people's details under false pretenses. We may switch off any trvgo.us link or Dynamic GO Code that does, without notice. That includes a GO Code's trvgo.us address; a Wi-Fi code can't be switched off, but we may remove it from your account and refuse further service.\n- **Dynamic GO Codes** point through trvgo.us so you can change where they go. They need the QR plan or a listing on Core or higher. If that ends, your printed codes keep working: they fall back to your listing page, or to a page saying the code isn't active.\n- **Check before you print.** Test-scan a code at the size you'll print it. Colors, size, paper and light all affect scanning; we can't promise a code will scan on every phone in every place."
  },
  {
   "key": "buying",
   "title": "Buying GO Codes",
   "body": "- **Prices** are shown before you buy (a GO Code is $4.95 once, per code), plus sales tax where it applies, worked out from your billing address.\n- **Payment** is by card on our checkout page, processed by QuickBooks Payments (Intuit): your card number goes from your browser straight to Intuit, which handles it under its own terms; we never see or keep it. You can also pay on QuickBooks' own invoice page (card or bank transfer). As a guest, your card is charged when you tap Pay, the full amount at once. Signed in, an order from your cart is held on your card first and charged once it's set up: see [Ordering from your cart](#cart). As a guest, your codes are issued as soon as the payment goes through. Signed in, they're issued as soon as your order is charged, right after it's set up.\n- **Fixing a mistake:** you can change a code yourself while it's in your cart. Once it's issued, write to us and our team corrects it; because it goes through trvgo.us, the code you printed stays the same (a Wi-Fi code is a new picture to download).\n- **If something's wrong:** see [Fix it, credit, then refund](#fix-credit-refund) below.\n- **Guests** can buy without an account. Keep your receipt email: its link opens your codes on any device.\n- **Plans** renew until you cancel: see [Plans and automatic renewal](#plans)."
  },
  {
   "key": "cart",
   "title": "Ordering from your cart",
   "body": "- **One order, held first.** When you're signed in and place an order from your cart, its whole amount is held on your card (an authorization) and nothing is charged yet. It's charged once, when everything in it is set up: in full, or, if something couldn't be set up and you remove it, for the rest.\n- **If it can't be finished.** If nothing in it can be set up, if you cancel, or if it can't be set up in time (10 minutes at most), the hold is released, nothing is charged and everything stays in your cart. The hold is released by your bank. It usually leaves your statement within 10 business days, but your bank decides. After a charge for part of the order, the rest of the hold is released the same way.\n- **Domains** are held while they register and charged once registered. A registered domain is non-refundable, and we say so before you pay. A domain bought for a business is registered to that business, with WHOIS privacy on.\n- **Renewals that need confirming.** When a plan, pack or domain renewal has to be confirmed first, its amount is held, then charged once it's confirmed. If it can't be, the hold is released and we email you, so nothing lapses without a word.\n- **Buying for a business.** When you check out as a business whose billing you handle, the order and everything in it are the business's: it's paid from the business's own wallet and taxed from its billing address, the people who handle its billing see it, and its receipt goes to its billing email (or its owner's, until it has one). Items you move from your cart into a business's cart become the business's in the same way."
  },
  {
   "key": "plans",
   "title": "Plans and automatic renewal",
   "body": "- **Prices.** Each plan's price, what it includes and how often it's billed (monthly, or yearly at 10 months' price for 12) are on the Plans page before you choose. Storage and AI Assist packs are billed at full price on your plan's schedule: a pack added mid-period is charged for the rest of that period, then on the plan's schedule. A pack for an account on Free or on a trial waits until the account has a plan, and nothing is charged for it before then. Sales tax is added to plans where the law requires it.\n- **Automatic renewal.** By choosing a paid plan and adding a card, you authorize us to charge that card for the plan and any packs at the start of each period, at the price shown, until you cancel. Each charge is processed by QuickBooks Payments (Intuit), which keeps the card; we never see or keep the number. A receipt is emailed each time, and a yearly plan gets a reminder 7 days before it renews.\n- **Cancelling.** Choose *Stop at the end of this period* on the Plans page, any time. You keep the plan until the end of the period you've paid for and aren't charged again. Periods already started aren't refunded.\n- **Changes.** Moving to a bigger plan starts at once and the difference for the rest of the period is charged then; moving to a smaller one starts at your next renewal. If we change a plan's price, we tell you at least 30 days before it applies to you, and it starts at your next renewal after that.\n- **Trials.** A free trial starts only after you review it and agree to these Terms. It needs no card, and nothing is charged during it. We email you 5 days and 1 day before it ends, and on the day. To keep the plan, set up billing (add a card and choose *Keep my plan*); the plan's price is then charged from the day the trial ends, renewing as above. If you don't, the account goes back to the free plan on its own when the trial ends: nothing is charged, your listing and content stay, and the paid tools pause. You can end a trial early any time on the Plans page.\n- **Promo codes.** A code gives the offer it describes, between its dates, once per account, and only to whom it's for (anyone with it, or one business or person). It can't be exchanged for cash or combined with another code on the same purchase, and it never applies to storage or AI Assist packs. A percentage off a plan applies to the payments it says, then the plan's full price applies. We can end an offer at any time; codes already used keep what they gave.\n- **Declined payments.** If a renewal is declined we try again after 3 and 7 days; if it's still declined, the plan ends and the account goes back to the free plan. Your listing stays up."
  },
  {
   "key": "white-glove",
   "title": "White Glove services and your agent's access",
   "body": "- **What White Glove is.** Strategic Partner and Cornerstone plans include White Glove: our team sets up and keeps up your business on Traversence for you. That covers your listing and profile (details, hours, photos, categories, descriptions), your catalog, your content and posts, your storefront and pages, and your GO Codes and QR codes, and helping you with your customers, orders and messages.\n- **Your agent's access comes with the plan.** So we can do that work, choosing a plan that includes White Glove gives your assigned White Glove agent (a named member of our staff) access to your business on Traversence, from the day the plan starts, without a separate step. We email you who it is when it starts and whenever it changes to someone else; the person before loses access at once.\n- **What the access covers, and doesn't.** Your agent can change your listing, profile, catalog, content, storefront and codes, and can see your customers, orders and messages to help with them. They can't see or change your billing, payment methods or payouts, add or remove people on your team, see or change your keys, domain settings or connections, export your data, or close or delete your business. They only work on what White Glove covers or what you ask them to.\n- **Logged and visible.** Every change your agent makes is recorded with their staff ID, and you can see who has access in your Business portal (Settings & team). Your customers' information is used only to do this work, as our Privacy Policy describes.\n- **You can turn it off.** You can turn your agent's access off at any time, and on again, in Settings & team. While it's off, White Glove work that needs access waits, and your plan's price doesn't change.\n- **When it ends.** Access ends on its own when your plan no longer includes White Glove, or when your agent leaves our team (a new agent is then assigned and you're told)."
  },
  {
   "key": "agency-work",
   "title": "Design, video and other work we make for you",
   "body": "- **Proofs, concepts and work in progress are ours.** Anything we show you before the work is paid for in full (a digital proof, a concept, a sketch, a draft, an unfinished edit) remains Traversence's property. You may not use, publish, print or display it, or have someone else produce it, without our written permission.\n- **Once it's paid in full, it's yours.** When the work is paid in full under these terms, you receive the full, exclusive and perpetual right to use the final files and the concept in any way you choose. Concepts you didn't choose stay ours.\n- **Your files.** Released final files appear in your account's Assets, where you can download them. They count toward your account's storage.\n- **What you give us.** You confirm you have the right to the logos, photos, text and other material you send us to use in the work, and you let us use them for that work."
  },
  {
   "key": "fix-credit-refund",
   "title": "Fix it, credit, then refund",
   "body": "**All sales are final.** When there's a genuine problem we didn't expect, in production or with files you approved, we'll do our best to fix it first. If we can't fix it, we credit you for our failure.\n\nThis applies to everything you buy from Traversence: GO Codes, plans, storage, top-ups, design and video work, and printed or made-to-order products. If something isn't right, tell us at [support@traversence.com](mailto:support@traversence.com) within 14 days of receiving it, with your order number and, for physical items, photos.\n\n1. **We fix it first.** We correct, redo or replace what we got wrong: a code that won't scan, a design that doesn't match what you approved, a misprint, damage in shipping.\n1. **If it can't be fixed, a credit.** A full or partial credit on your Traversence account, used toward anything we sell. Credits last 90 days from the day they're given and aren't cash.\n1. **A refund only if neither works,** to the card or account you paid with, for the part that can't be fixed or credited.\n\n### What counts as a fix: digital and physical\n\n**Digital work** (designs, video, GO Codes, plans). A fix is limited to something that doesn't work, or that differs from the proof you approved. It isn't a chance for new creative revisions.\n\n- **A fix:** a GO Code or QR code that won't scan, or goes to the wrong place, because of an error on our side; a video or design file that won't open, has rendering glitches, or comes in a different resolution or format from the one agreed; a final file missing something (a logo, a line of text) that was on the proof you approved.\n- **Not a fix:** a change of mind after approval (\"a different color\", \"another font\"); a typo or other mistake that was on the proof when you initialled your approval; something outside what was ordered (a 16:9 version of a video ordered and approved as a 9:16 vertical short). We're glad to quote these as new work.\n\n**Printed and made-to-order products.** A fix is limited to a manufacturing defect or damage in transit that stops the product being used as intended.\n\n- **A fix:** items that arrive broken, torn, bent or otherwise damaged in shipping; printing or manufacturing errors such as a severe color shift beyond industry standards, bleeding text, or cuts out of line with the approved proof; the wrong size, material or quantity.\n- **Not a fix:** slight differences in color between a screen (lit, RGB) and ink or material (CMYK); damage after delivery, such as from opening the package with a blade or from handling and use.\n\n**Shipping delays.** Custom and made-to-order work can be held up by a carrier, which is out of your control and ours. If your package is delayed in transit, your 14 days to report a problem start only when the carrier's tracking marks it delivered to your address.\n\n**Made-to-order and custom products are final once you approve them.** Signs, banners, prints, apparel, merchandise, layouts and other custom work are made to your order, so before we make them we send you a proof (or, for a GO Code, you see it as you make it). When you approve it, the sale is final: we can't take back or refund something made to your approval because you changed your mind, or for a mistake that was in what you approved (a typo, a wrong phone number, a color choice). For an order we prepare for you, approving a proof means accepting its final-approval terms and initialling them. What we will always fix is our own error: something different from what you approved, a production defect, or damage in shipping.\n\n**Orders we prepare for you.** When we put an order together for you (business cards and other printed items, GO Codes, design or other custom work), we email you a private link to review it. There you approve each proof or tell us what to change, and then approve the order with your name. That approval is your approval of the order and of each proof on it, as described above. The order says how you pay: in full when you approve, a deposit when you approve and the rest before delivery, or an invoice to pay by its due date. Sales tax is added when you approve, from your billing address. A deposit pays for work we start on your approval, so it isn't refunded if you cancel after we've sent the order to be made; before that, cancelling refunds it in full. The link works until the date shown on it; ask us and we'll send it again.\n\n**Things outside anyone's control.** We're not responsible for what happens to a product after it's delivered: weather, sun, wear, how it's mounted or used, or a QR code printed too small or on a surface it won't scan from. Shipping damage reported within 14 days of delivery, with photos, is ours to fix. Delays caused by carriers, suppliers or events beyond our control aren't grounds for a refund, but we'll keep you informed and help where we can.\n\n**Subscriptions** (plans, storage, monthly packs) can be cancelled any time and end at the close of the period you've paid for; periods already started aren't refunded.\n\n**Chargebacks.** Please contact us before disputing a charge with your card: we answer quickly. A disputed payment pauses the order, and anything it paid for (codes, plans, credits) is suspended until the dispute is settled."
  },
  {
   "key": "others",
   "title": "Other companies' services",
   "body": "Some parts of the service rely on other companies, such as QuickBooks (Intuit) for payments, the sign-in providers you choose (Google, Apple, Microsoft, Facebook), and maps. Their own terms apply to what they do, and we're not responsible for them. Links to other websites are for your convenience; we don't control those sites.\n\nBusinesses on the Marketplace take card payments through their own **Stripe** or **Square** accounts, under those companies' terms; Traversence isn't a party to those payments. A business's owner ID check uses **Stripe Identity**, under Stripe's terms."
  },
  {
   "key": "disclaimer",
   "title": "No guarantees",
   "body": "We work to keep the service running, accurate and safe, but it's provided \"as is\" and \"as available\", without warranties of any kind, to the fullest extent the law allows. Plans for a trip, a visit or a business decision are yours to check."
  },
  {
   "key": "liability",
   "title": "Limits on liability",
   "body": "To the fullest extent the law allows, Traversence isn't liable for indirect, incidental, special or consequential losses, or for lost profits or data. Our total liability for any claim about the service is limited to what you paid us in the 12 months before the claim, or $50, whichever is more. Some places don't allow these limits, so they may not all apply to you.\n\nIf you use the service in a way that breaks these terms or the law and someone makes a claim against us because of it, you agree to cover our reasonable costs of that claim."
  },
  {
   "key": "ending",
   "title": "Ending",
   "body": "You can stop using the service any time. We may suspend or end your access if you break these terms. Codes you've already been issued stay yours to use, within the rules above."
  },
  {
   "key": "law",
   "title": "Law and disputes",
   "body": "These terms are governed by the laws of {state}, USA. Please contact us first so we can try to sort it out; if we can't, disputes go to the courts of {county}, {state}."
  },
  {
   "key": "changes",
   "title": "Changes",
   "body": "When these terms change, the date above changes. If a change matters, we'll tell you on the site or by email before it applies. Using the service after that means you accept the new terms."
  },
  {
   "key": "contact",
   "title": "Contact",
   "body": "{legal_name}, {address}. Email [{email}](mailto:{email})."
  }
 ],
 "privacy": [
  {
   "key": "summary",
   "title": "The short version",
   "body": "- **We never sell your information,** and we don't share it for advertising.\n- We don't track you across other websites, and there are no ads on Traversence.\n- **{analytics}Usage analytics and videos{else}Videos{/analytics} from YouTube are off until you say yes.** Everything works the same either way.\n- Private messages, your Address Book and your contact details stay private unless you choose to share them.\n- You can see, change, download or delete your information, and change your choices any time."
  },
  {
   "key": "choices",
   "title": "Your privacy choices",
   "body": "These are saved in this browser and, if you're signed in, on your account. You can also change them in Privacy Settings → Your tools.\n\n{choices_card}"
  },
  {
   "key": "who",
   "title": "Who we are",
   "body": "Traversence (traversence.com) is run by {legal_name}, {address}. Questions or requests about your information: [{email}](mailto:{email})."
  },
  {
   "key": "collect",
   "title": "What we collect",
   "body": "- **Your account:** email address, password (stored scrambled; we can't read it), display name, and that you confirmed you're 18 or older. A phone number only if you give one (to verify it, or to add or claim a business). We don't ask members for a postal address; a business's address is used only for that business.\n- **If you sign in with Google, Apple, Microsoft or Facebook:** that company tells us its ID for you, your email address and your name. Nothing else: not your password, contacts, photos or anything else in that account. Apple may give a \"Hide My Email\" address that forwards to you. We use them only to sign you in and to fill in your account. You can stop signing in that way any time by setting a password with \"Forgot password?\", and remove Traversence from that account; how, and how to have your data deleted, is on [Deleting your data](/data-deletion.php).\n- **What you post:** comments, journeys, photos, suggestions and reports. Photos have their hidden date and location removed unless you choose to keep them.\n- **Messages and your Address Book:** kept private, visible only to you and the people you message.\n- **Business owners:** what you give us to claim or add a business, and the checks we make to confirm it, if you agreed to Verification.\n- **Business cards you hand us:** when our team meets you, we may photograph your business card to add your business and keep in touch. The photo is kept privately for our team; the business's name, phone, address and website go on its listing, and the person's details stay in our sales notes, never public. Ask us and we'll delete them.\n- **Your place:** the place you choose to search around, kept in your browser, and on your account only if you save it. We never use your device's location unless you tap \"Use my location\", and then only for that search.\n- **Counts, not people:** how often pages, listings and places are visited, the order pages are visited in, which site a visit came from (its name only, like Google, never the address or your search), and what's searched in which area, as totals with no name, account or device attached. Search words are cleaned (email addresses and long numbers removed) and rare ones are deleted after 90 days.\n- **Short links and QR codes (trvgo.us):** when someone opens one, we count it by the day and the kind of phone (iPhone, Android, computer), nothing else: no IP address, location, account or cookie. A code being drawn as you type isn't kept. The codes you get are kept in your account (what they hold, how they look, and your logo if you add one) so you can download them again; anyone who scans a code can read what's in it.\n- **GO Codes without an account:** to keep your cart and codes for you, we set one cookie (tv_go) holding a random key; we store only a scrambled form of it, never anything about you. Your receipt email has a private link that opens your codes on any device. If you later sign in or create an account, those codes move into it.\n- **Buying GO Codes:** for each order we keep your name, email, billing address, what you bought and what you paid. QuickBooks (Intuit) receives your name, email and billing address to make the invoice and work out sales tax. Cards are processed by QuickBooks Payments: on our checkout page your card number, expiry date, security code and billing ZIP go from your browser straight to Intuit, which gives us back a one-time token to charge; we never see or keep card numbers, and our servers never receive them. We also keep each order's history (payments, fixes, credits, refunds and card disputes, and which of our team handled each) as business records; a credit or refund is recorded in QuickBooks too. Your GO Codes' scans are counted like any trvgo.us link: the day and the kind of phone, nothing else.\n- **Weather and roads on guides:** our server asks the National Weather Service and AZ 511 for a place's weather and road conditions. It sends the place's location, never yours, and nothing about you.\n- **When your order arrives:** when you tell us you have it, we keep that date, and any stars and words you add about how it went, or a problem you report, with the order for our team. We quote your words (with your first name) only if you tick the box saying we may.\n- **Your customer record:** when you buy from us (an order or a plan), our team sees one record for you, made from those orders and plans: your name, email, phone and company as you gave them, what you've bought and when, and the total. Our team may add notes and tags to it to look after you. It stays inside our team (in our separate admin database), is never shown on the site, and is never sold or shared.\n- **Messages from our pages' forms:** when you write to us through a form on one of our pages, we keep your name, email, phone (if you give it) and message to answer you and follow up; it also becomes your customer record with us (above). To keep out spam we keep a scrambled fingerprint of your internet address (not the address itself) to limit messages to a few an hour. We never add you to a mailing list from it.\n- **Server records:** like every website, our server briefly records requests (internet address, page, time, browser) to keep the site running and safe. Those records are kept for 30 days.{analytics}\n- **Usage analytics, only if you allow it:** see below.{/analytics}\n\nListings of businesses and places come from public information (a business's own website, official records, open map data and directories). Owners can claim their listing to correct it, make details private, or ask for it to be removed."
  },
  {
   "key": "use",
   "title": "How we use it",
   "body": "- To run your account, show what you post, deliver your messages, and keep the site safe from spam and abuse.\n- To confirm owners and contributors, when you've agreed to Verification.\n- To improve search and the site, from counts{analytics} and, if you allow it, from analytics{/analytics}.\n- To reach you about your account, on Traversence itself (notifications, your Pulse, a notice on the page). We use your email or phone only for official contact when we can't reach you there, such as when you can't sign in, and only when it's needed. Marketing email only if you haven't opted out, and you can opt out any time.\n- When you ask us for help or about our services, to reply to you, or to the contact you name, about what you asked.\n- With AI Assist & Learning, only if you turn it on (see Privacy Settings → Your tools). Never for ads, selling or profiling.\n- **Your AI Assist asks:** what you ask and the answer are kept under Your asks on the AI Assist page so you can copy them again and so we can send you a better answer when our research learns more. Only you see them; they're deleted with your account. Our team sees only counts and what they cost (where on the site asks come from, and the subjects we didn't know yet), never what you asked. The subjects asked about in a place, counted, help decide what its guide covers; never your words or who asked.\n- **Linking what you publish:** when you publish a journey or an experience, we find the places and businesses it names so they're linked and your piece shows on their pages. Claude reads your words for this only if you've turned on AI Assist & Learning; otherwise we match names from our own directory. You can take any tag off. When you @mention someone in a group post, only they are told, and only if they're in the group."
  },
  {
   "key": "cookies",
   "title": "Cookies and what your browser stores",
   "body": "**Always on, because the site needs them** (they can't be turned off):\n\n| Name | What it's for | How long |\n|---|---|---|\n| `traversence_session` | Keeps you signed in. | Until you close the browser or sign out |\n| `tv_gd` | A random number set only when you use a business's question form without an account, so the form can't be abused. It doesn't identify you. | 1 year |\n| `tv_2s` | Only for the Traversence team: a random key that lets a browser they chose to trust skip the emailed sign-in code. We keep only a scrambled form of it. | 30 days |\n| `tv_choices` | Remembers your privacy choices on this page. | 1 year |\n| Browser storage (`tv_…`) | Remembers things you set: menus left open, recent searches, your distance and place. It stays on your device and isn't sent to us. | Until you clear it |\n\n**Only if you say yes:**\n\n| Who | When | What they may store |\n|---|---|---|\n{analytics}| {analytics_name} | With Usage analytics on | Their cookies, to tell a returning visit from a new one. |\n{/analytics}| Cloudflare Turnstile | On the sign-in, sign-up and \"forgot password\" forms, once switched on | A check that you're a person, not a bot, usually without a puzzle. It looks at your browser and connection, not at who you are, and isn't used for ads. Cloudflare's [Turnstile Privacy Addendum](https://www.cloudflare.com/turnstile-privacy-policy/) says what it collects and how it's used. |\n| YouTube (Google) or Vimeo | When a video plays (with Videos on, or when you tap Play) | Their cookies and storage, under their own privacy policies |\n\n**Services that see your internet address when a page loads from them** (no cookies from us): Cloudflare R2 (photos and files load from there), OpenStreetMap (map tiles), Cloudflare's cdnjs (the map library, and the viewer that shows PDF proofs on an order's page), and the Tailwind CDN (page styles). Links to Google Maps open Google only when you tap them."
  },
  {
   "key": "analytics",
   "title": "Usage analytics",
   "body": "{analytics}If you allow it, {analytics_name} measures how the site is used: pages visited, how people move between them, the kind of device and browser, and roughly where (city level, from the internet address). We use it only to fix and improve Traversence. We don't sell it, don't use it for advertising, and don't let the analytics service use it for its own advertising.{/analytics}"
  },
  {
   "key": "videos",
   "title": "Videos",
   "body": "Some places, listings and journeys include a video hosted on YouTube or Vimeo. Until you allow Videos (or tap Play on one), a video shows only a Play button, and nothing loads from YouTube or Vimeo. When one plays, YouTube (Google) or Vimeo receives your internet address and the page you're on, and may set cookies, under their own privacy policies. We load YouTube in its privacy-enhanced mode."
  },
  {
   "key": "staff",
   "title": "When our staff look at your account",
   "body": "We don't look at accounts unless there's an issue (a report, a claim, a safety concern) or you ask us for help. A staff member must say why before opening yours, and every look is recorded with their name and the reason. They see the basics from your sign-up: display name, when you joined, whether your email and age are confirmed, whether you're Verified, your roles and your privacy choices. Your email and phone are shown only when needed to verify you or contact you officially, and that's recorded separately. No one, in any role, can read your private messages, your Address Book or your contact cards.\n\nIf your account breaks our guidelines, you hear from us first, on Traversence, with the steps to put it right and 24 hours to reply or ask for a review, before anything else happens. If access is ever revoked, we email you what happened, how to recover, and a link to ask a person to review it. [How notices work](/faq.php#can-my-account-be-limited-or-revoked)."
  },
  {
   "key": "share",
   "title": "Who we share it with",
   "body": "**We don't sell your personal information, and we don't share it for targeted advertising.** We share only what's needed with:\n\n- Companies that run parts of the service for us, under contract: hosting (Bluehost; background work runs on Railway), file storage (Cloudflare R2: photos, documents and files you add are kept there), email delivery (Bluehost for the site's own email; Amazon Web Services SES for personal and bulk email), text-message codes (Twilio){analytics}, and, if you allow it, analytics ({analytics_name}){/analytics}.\n- A business, when you message it or send it a question: what you write, and the contact details you choose to give.\n- The law: when required by a valid legal request, or to protect someone's safety."
  },
  {
   "key": "keep",
   "title": "How long we keep it",
   "body": "- Your account and what you post: until you delete them or your account.\n- Sign-in: until you sign out or close the browser; an unused sign-in is removed after 30 days.\n- Rare search words: 90 days. Visit counts: kept as totals.\n- Records of the choices you made: as long as your account exists, so we can show what you agreed to.\n- Records of what you accepted (terms, orders, store policies): 7 years; see Records of what you agreed to.\n- Notices on your account, reviews, and the record of staff opening it: as long as your account exists.\n- Server records and backups: 30 days."
  },
  {
   "key": "agreements",
   "title": "Records of what you agreed to",
   "body": "When you create an account, place an order with a business, or (for a business) publish store policies or accept the Seller Agreement, we keep a record of it: what you accepted (which document and which version, with a fingerprint of the exact text shown), the choices shown with it (a business's returns window, cancellations, deposits and house rules), when, and the internet address and browser it came from.\n\nThese records are only ever added to, never changed. They show what was agreed if there's ever a question, and a business may send an order's record to its payment company to answer a dispute about that order. We keep them **7 years**. If you delete your account, the records stay, because they're the legal record, but your name and email are removed from them; the internet address and browser are kept with the record."
  },
  {
   "key": "rights",
   "title": "Your rights",
   "body": "You can ask to see, correct, download or delete your information, and to withdraw any choice you made. Most of it you can do yourself in your account and Privacy Settings; for anything else, email [support@traversence.com](mailto:support@traversence.com). We'll answer within 30 days and won't treat you differently for asking.\n\nDepending on where you live (for example California, Colorado, Virginia, and other states, or the EU and UK), you may have further rights, such as to opt out of the sale or sharing of personal information. We don't sell or share it, so there's nothing to opt out of{analytics}, and turning off Usage analytics stops analytics too{/analytics}. If you're in the EU or UK, we rely on your consent for {analytics}analytics and {/analytics}videos, and on running the service you asked for (or our legitimate interest in keeping it safe) for the rest."
  },
  {
   "key": "delete",
   "title": "Deleting your account and data",
   "body": "Signed in, open **Dashboard → Privacy → Delete my account** ([/user/delete-account.php](/user/delete-account.php)) and follow the steps. Your account, profile, sign-in connections (Google, Apple, Microsoft or Facebook) and the information they gave us are deleted; you have 30 days to change your mind, then it's permanent. Records the law requires us to keep, such as receipts for purchases, are kept only as long as required.\n\nSigned in with Facebook and want to remove the connection too? In Facebook, go to **Settings & privacy → Settings → Apps and websites**, find Traversence and click **Remove**. Can't sign in any more? Email [support@traversence.com](mailto:support@traversence.com?subject=Delete%20my%20account) from the email address on your account, and we'll delete it for you within 30 days."
  },
  {
   "key": "children",
   "title": "Children",
   "body": "Traversence accounts are for adults, 18 and up. The site isn't directed to children under 13, and we don't knowingly collect their information."
  },
  {
   "key": "security",
   "title": "Keeping it safe",
   "body": "Connections are encrypted, passwords are stored scrambled, and access to personal information is limited to the staff who need it. No system is perfect: if something goes wrong that affects you, we'll tell you."
  },
  {
   "key": "changes",
   "title": "Changes",
   "body": "When this policy changes, the date above changes. If a change affects a choice you made ({analytics}analytics, {/analytics}videos, or a tool you turned on), we ask you again before it applies."
  }
 ],
 "seller": [
  {
   "key": "parties",
   "title": "This agreement",
   "body": "This Seller Agreement is between {legal_name} (\"Traversence\", \"we\") and the business that opens a shop on the Traversence Marketplace or a storefront on trvgo.us (\"you\"). It adds to the [Terms of Use](/terms.php), which also apply. You accept it before your shop goes live, and again when a new version needs it."
  },
  {
   "key": "seller",
   "title": "You are the seller",
   "body": "Every sale in your shop is between you and your customer. You set your prices, describe your items, fill your orders and answer your customers. Traversence provides the tools and isn't a party to the sale."
  },
  {
   "key": "payments",
   "title": "Payments go to you",
   "body": "- Card payments go straight to your own Stripe or Square account, under that company's terms; direct payments (Zelle, transfer, check, cash) go straight to you.\n- Traversence takes 0% of your sales and never holds, routes or settles your money. Your processor charges its own fees.\n- Refunds and chargebacks are yours to handle through your processor. We give you each order's record of what the buyer agreed to, to help you answer a dispute."
  },
  {
   "key": "selling",
   "title": "What you may sell",
   "body": "You sell lawfully and describe items accurately. You keep to our list of what can't be sold here (prohibited items are never listed; restricted items need your license and conditions; some items carry a notice) and to your processor's own rules, which can be stricter. We may hold an item for a look, ask you to confirm a license, or remove an item that breaks these rules, and we tell you why."
  },
  {
   "key": "warranties",
   "title": "What you promise",
   "body": "You promise that:\n- you own, or have the right to sell, everything you list, and it doesn't infringe anyone's copyright, trademark or other rights;\n- you hold every license, permit and registration your business and each item need (for example an Arizona TPT license, a cottage food registration, a liquor license, or a trade license for a service), and keep them current;\n- your items are lawful where you sell and send them, safe, not recalled, and as you describe them, and your services are done by people qualified and licensed for them;\n- what you tell us and your buyers (your business's identity, prices, conditions, availability) is true."
  },
  {
   "key": "policies",
   "title": "Your store policies",
   "body": "You set your returns, cancellations, deposits and house rules in Market 360°, and you honor them. Buyers see and accept them before they pay, and each order keeps a copy of the policies it was placed under, so a later change never rewrites an earlier order. The clauses saying you're the seller, Traversence isn't a party, and problems come to you first are part of every store's policies."
  },
  {
   "key": "customers",
   "title": "Your customers' information",
   "body": "You receive what you need to fill each order (name, contact, delivery address). Use it to fill the order and look after the customer, keep it safe, and send marketing only to customers who agreed to it at checkout. People who linked your business are not customers: you see their names and what they choose to share, live, and you may not export or copy them."
  },
  {
   "key": "indemnity",
   "title": "Responsibility for your products and claims",
   "body": "You are responsible for your products, services and listings, and for the sales you make. You will defend, indemnify and hold harmless {legal_name}, its owners, staff and agents from any claim, demand, fine, penalty, chargeback or loss, including reasonable legal fees, that comes from your products or services, your listings, your sales, or your breaking this agreement or the law. This doesn't cover a claim to the extent it's caused by Traversence's own wrongdoing."
  },
  {
   "key": "taxes",
   "title": "Taxes",
   "body": "You charge, collect and pay your own sales tax, and you decide who's tax-exempt."
  },
  {
   "key": "pausing",
   "title": "Our right to act",
   "body": "We may act at once, without waiting, when an item or shop is reported, receives a copyright, trademark or safety notice, is recalled, breaks this agreement or the law, or a payment processor tells us it breaks its rules. We may hide an item, pause your shop, or turn off card checkout through Traversence (disconnecting your Stripe or Square from our platform), and report to your payment processor where the law or its rules require. We don't hold or freeze your money: it's in your own account. Pausing closes the shop only: your listing and map pin stay. We tell you why and how to put it right; repeated problems can end your selling here."
  },
  {
   "key": "records",
   "title": "Records and verification",
   "body": "What you accept is recorded: which version, when, and from what internet address and browser. You agree that these records, and each order's record of what its buyer accepted, can be used to show who sold an item and what was agreed, including to a payment processor, a regulator or a court.\n\nIf your sales reach the levels set by the INFORM Consumers Act (200 or more sales and $5,000 or more in a year), you'll give us, and keep current, the information the law requires (your bank account, tax ID and contact details, verified through your payment processor where it can be), within 10 days of our asking and again each year. Past $20,000 a year, buyers are shown your business's name and contact details, as the law requires. Until it's provided, we may pause your shop."
  },
  {
   "key": "changes",
   "title": "Changes",
   "body": "When this agreement changes, its version and date change. If a change matters, we ask you to accept it before your next publish; otherwise it takes effect on its date."
  },
  {
   "key": "law",
   "title": "Law and disputes",
   "body": "This agreement is governed by the laws of {state}, USA; disputes go to the courts of {county}, {state}. Questions: [{email}](mailto:{email})."
  }
 ],
 "store_policies": [
  {
   "key": "seller",
   "title": "Who you're buying from",
   "locked": true,
   "body": "{business} is the seller. Your order is a contract between you and {business}, under these policies."
  },
  {
   "key": "not_party",
   "title": "Traversence's part",
   "locked": true,
   "body": "Traversence runs the Marketplace and isn't a party to the sale. Card payments go straight to {business}'s own payment account; Traversence never holds your money."
  },
  {
   "key": "disputes",
   "title": "Problems",
   "locked": true,
   "body": "Ask {business} first about returns, refunds or a problem with your order. If you can't resolve it, use Report on your order and we'll look at whether {business} is keeping to these policies."
  },
  {
   "key": "returns_final",
   "title": "Returns",
   "body": "All sales are final: no returns or refunds, unless the item isn't as described."
  },
  {
   "key": "returns_days",
   "title": "Returns",
   "body": "Return an item within {days} days of getting it, unused and in its original condition, for a refund. Ask {business} first."
  },
  {
   "key": "returns_exchange",
   "title": "Returns",
   "body": "Exchanges only: bring or send an item back within 14 days, unused, for another of equal value."
  },
  {
   "key": "cancel_until_ready",
   "title": "Cancellations",
   "body": "You can cancel until your order is ready or sent."
  },
  {
   "key": "cancel_24h",
   "title": "Cancellations",
   "body": "You can cancel within 24 hours of placing your order."
  },
  {
   "key": "cancel_none",
   "title": "Cancellations",
   "body": "Orders can't be cancelled once they're placed."
  },
  {
   "key": "deposit_nonrefundable",
   "title": "Deposits",
   "body": "Deposits are non-refundable once work begins."
  },
  {
   "key": "deposit_refundable",
   "title": "Deposits",
   "body": "Deposits are refundable until work begins."
  },
  {
   "key": "rules",
   "title": "House rules",
   "body": "{rules}"
  }
 ],
 "checkout": [
  {
   "key": "line",
   "title": "Above Place order",
   "body": "By placing this order you agree to {platform}'s [Terms](/terms.php) and {business}'s store policies. {business} is the seller; {platform} isn't a party to the sale."
  }
 ]
}
JSON, true);
