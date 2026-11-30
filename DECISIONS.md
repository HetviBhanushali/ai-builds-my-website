# DECISIONS.md

A record of the main design decisions made while building **AI Builds My Website**, why each was made, and the trade-offs accepted. Where a decision departs from the original brief, that is stated openly.

---

## 1. Core principle: facts and AI text are kept separate (the "golden rule")

**Decision:** Facts (phone, email, address, hours, services, photos, business name) live in the database with a source and a status. The AI only writes *wording* (headlines, about text, intros, taglines, accent colour). It never decides, edits, or invents a fact.

**Why:** A website that shows a wrong phone number or invented opening hours is worse than no website. Separating the two makes it structurally impossible for the model to change a fact.

**How it is enforced (defence in depth):**

| Layer | What it does |
|---|---|
| Confirmed-only input | Only `user_confirmed` facts are ever sent to the AI |
| Data fence | Source text is wrapped as untrusted data so it cannot act as instructions (prompt-injection defence) |
| JSON schema + validator | The AI's reply must match a fixed structure; anything else is rejected |
| Fact guard | Rejects AI text containing a phone, email, link, time, price or "N years" claim that is not in the confirmed facts |
| Code-copied facts | Contact details, services and photos are copied from confirmed facts by our code, not written by the AI |
| Human review | Publishing requires an explicit "I have read it" confirmation |

**Trade-off:** More code and more rejected generations, in exchange for output that can be trusted.

---

## 2. Architecture

| Decision | Why |
|---|---|
| One Laravel monolith, no separate services | Simplest thing that works; easy to explain and deploy |
| Laravel 13 / PHP 8.3 (fall back to Laravel 12 if PHP is 8.2) | Current major version; the guide is nearly identical for 12 |
| MySQL 8 with a dedicated `ai_site` DB user, `utf8mb4` | Required by the brief; least-privilege user; full Unicode for Hindi/Gujarati business names |
| Blade + Tailwind via Vite | Server-rendered pages, automatic output escaping, no front-end framework to maintain |
| Logic in service classes (`TextExtractionService`, `UrlFetchService`, `WebSearchService`, `GooglePlacesService`, `AiService`, `WebsiteEditor`) | Keeps controllers short and logic testable |
| Seven tables: `users`, `businesses`, `sources`, `business_facts`, `websites`, `website_revisions`, `ai_generation_logs` | Each table has one clear job; foreign keys enforced by MySQL |
| `cascadeOnDelete` for business → sources/websites; `nullOnDelete` for fact → source | Deleting a business cleans up everything; deleting a source keeps the fact but drops the link |
| Website content stored as JSON | Sections stay structured data, never raw HTML |
| Schema changes after creation go in new migrations | Never edit a migration that has already run |
| Config read through `config()`, not `env()` | `env()` stops working once config is cached |

---

## 3. Authentication

**Decision:** Hand-written registration/login using Laravel's built-in `Auth`, not a starter kit (Breeze etc.).

**Why:** A starter kit adds many generated files that I did not write and could not fully explain. Hand-written auth is about 60 lines and fully understood.

**Also:** Passwords hashed with `Hash::make()`; login limited to 10 attempts per minute; one generic message for any failed login so attackers cannot discover which emails are registered; `@csrf` on every form.

---

## 4. Businesses and uploads

| Decision | Why |
|---|---|
| Create form asks only for **name and city** | Everything else is added later on the business page, so upload code is written once |
| Ownership enforced by scoped queries (`$user->businesses()->findOrFail($id)`) | Another user's business returns 404, so changing the ID in the URL gives nothing |
| Uploads stored on the private disk (`storage/app/private`) and served through an owner-checking controller | Files in `public/` could be opened or executed by visitors |
| File type checked by real MIME content, never by file name | A `.jpg` containing PHP is rejected; PHP, SVG and empty files are blocked |
| Limit on number of files per upload | Prevents abuse and runaway storage |
| Normalised business name for duplicate detection | `"Sharma Bakery!"` and `"sharma bakery"` are flagged as the same; works for any language's letters |
| `rel="noopener noreferrer"` on external links | A linked site cannot control our page |

---

## 5. Reading uploaded files

**Decision:** Use `smalot/pdfparser` (pure PHP) for PDFs; read TXT and CSV directly. Store raw text on the source row with a status (`done` / `failed`).

**Why:** Reading PDFs by hand is very hard, so this is a genuinely necessary dependency, and it needs no system programs. Price lists are often CSV, so CSV is supported too.

**Handled cases:** empty text, scanned PDFs, damaged or password-protected PDFs, and non-UTF-8 files (Windows-1252 is converted). Failures show a message instead of crashing.

**Limitation:** Scanned PDFs (images of text) are not OCR'd.

---

## 6. Reading external links and searching the web

### 6.1 SSRF protection is built into `UrlFetchService`

Fetching a user-supplied URL is the riskiest feature in the app. Each attack has a specific defence:

| Attack | Defence |
|---|---|
| `file://`, `ftp://` | Only `http` and `https` allowed |
| `user:pass@host`, odd ports | Rejected; only ports 80 and 443 |
| Private/internal IPs (127.x, 192.168.x, 169.254.169.254 cloud metadata) | Hostname is resolved and every IP must be public |
| Redirect to a private address | Redirects followed manually (max 3); each hop re-checked |
| DNS rebinding | Connect to the exact IP that was checked (cURL `RESOLVE`) |
| Huge or endless responses | 8-second timeout, 2 MB limit (larger pages rejected, not truncated), HTML/plain text only |

### 6.2 Respect "no"

Pages that block bots via `robots.txt`, login walls, 403s, and social media or Google Maps links are marked **blocked** and never scraped. "Where permitted" in the brief is taken literally. `robots.txt` is parsed in a simplified way (only the `User-agent: *` group), which is documented as a limitation.

### 6.3 Web results are suggestions, not facts

Search results are saved as status `suggested` and used only when the owner clicks. A search can return a different business with the same name, so a human decides.

### 6.4 Search provider: Tavily instead of Brave *(change from the original plan)*

Brave Search was the first choice (Google's Custom Search API is closed to new customers and being discontinued on 1 January 2027). Brave requires a credit card even for its free plan, and mine was not accepted. **Tavily** gives 1,000 free credits a month with no card. Only `WebSearchService` and `config/research.php` changed; controllers, routes and views were untouched. Tavily's `include_answer` is set to `false` so it returns sources only and never generates its own answer, which would break the golden rule.

### 6.5 Google Places: implemented but not enabled

The Places API (New) is implemented in `GooglePlacesService`, but it requires a billing account, so `GOOGLE_PLACES_API_KEY` is empty in my demo and the button shows "Google Places is not set up". Owners can type their Google listing details by hand, which makes them confirmed facts immediately.

### 6.6 Rate limiting

Research actions are throttled to protect against cost and abuse (the 7th rapid click returns a 429).

---

## 7. Fact verification (Phase 7)

| Decision | Why |
|---|---|
| Facts are extracted with **regular expressions, not AI** | A regex can only return text that actually exists in the source, so it cannot invent anything |
| Statuses: `unverified`, `user_confirmed`, `rejected` | Simple and easy to reason about |
| Conflicts are **calculated on page load**, not stored | A stored conflict flag can go stale |
| Phone, email, address, hours, description are **single-value**; services are **multi-value** | Two different phone numbers conflict; a business can offer many services |
| Values are normalised and fingerprinted (`value_key`, md5) | `+91 98765 43210` and `098765-43210` count as the same number; indexed comparison |
| Evidence text stored with each fact | The owner can see exactly where it was found |
| Rejected facts stay in the database | Re-searching does not resurrect them |
| No code path lets extraction or the AI change a confirmed fact | Only the owner's own click can |
| Missing information is shown as missing | Never guessed |

---

## 8. AI provider: Groq as the default, Gemini kept selectable *(change from the brief)*

**What happened:** The brief names the Gemini API. When I tried to use it, my account was told "The Gemini API free tier is not available for this project. Please set up billing", and I could not pay.

**Decision:** Build a provider-neutral `AiService` with two drivers, **Groq** (free tier, no card, OpenAI-compatible) and **Gemini**. A single `.env` line (`AI_PROVIDER=groq|gemini`) switches between them.

**Why this way:**
- The Gemini integration is not thrown away; the project still contains it, as the brief asks.
- All the protection (fact fencing, schema validation, guard, cleaning, logging, retries) is in shared code; only request and response formats are provider-specific, so switching provider cannot weaken the golden rule.
- Model names are `.env` settings, so changes need no code edits.

**Honest limitations:**
- The Gemini driver was **not tested against a working key**, because no free-tier key was available. It is implemented and selectable, but unproven.
- I developed and demoed with Groq (`openai/gpt-oss-20b`).
- Groq's free tier has small rate limits, so avoid rapid repeated regeneration in the demo.
- Check Groq's data terms before sending real customers' details.
- Structured output is a helper, not a guarantee; our own validator is what makes output trustworthy. If a model rejects the schema format, the code falls back to plain JSON mode.

**Settings:** 30-second timeout, up to 3 attempts when the service is busy or down, 8192 max output tokens, every request and reply (including errors) written to `ai_generation_logs`.

---

## 9. Website generation (Phase 9)

| Decision | Why |
|---|---|
| Split content into **words** (AI) and **facts** (our code) | Even a misbehaving AI cannot change a phone number, because it never writes one |
| One predefined template (`classic`); the AI may only choose an accent from `blue, green, orange, rose, purple, slate` | "Predefined templates, AI suggests content and styling" without letting the AI invent CSS |
| Generation blocked while facts conflict or nothing is confirmed | Golden rule applies before generation |
| Content and its revision saved in one `DB::transaction` | Never one without the other |
| Unique slug (checked in code, unique index in DB) | Guarantees unique public URLs |

---

## 10. Templates and preview (Phase 10)

- Seven reusable anonymous Blade components (header, hero, about, services, gallery, contact, footer) assembled by `sites/classic.blade.php`.
- The accent colour map is written out in full class names inside a Blade file, because Tailwind only generates CSS for class names it can find in plain text. Building class names by string concatenation would produce unstyled output.
- Unknown accent falls back to `blue`.
- **Empty sections are hidden**, including their menu links, so a missing fact never leaves an empty box or a dead link.
- All output uses `{{ }}`; `{!! !!}` is never used (XSS defence).
- Photos deleted after generation are skipped, so there are no broken images.
- The draft preview is private to the owner.

---

## 11. Editing and regeneration (Phase 11)

| Decision | Why |
|---|---|
| Text is editable; **facts are not editable on the website** | Facts are changed in one place only (Review facts), so the site can never disagree with confirmed facts |
| "Facts changed" banner + "Update facts" button | Updates only fact fields; no AI call, no change to the owner's text |
| User edits are never blocked, but warned | The owner owns the site; if they type a phone, email, link, time, price or "N years" claim that is not confirmed, they are told to add and confirm it |
| AI section regeneration goes through the same fact guard | A rejected result saves nothing |
| Only the chosen section changes | Other sections stay exactly as they are |
| Revision history is append-only; "Restore" creates a new revision | Nothing is ever deleted |
| Restore re-syncs facts | Old wording returns, but with today's confirmed facts, not stale ones |
| Section names whitelisted | Anything else gives a 404 |

---

## 12. Publishing (Phase 12)

| Decision | Why |
|---|---|
| Two copies of content: `content` (working draft) and `published_content` (live snapshot) | Editing cannot accidentally change the live site; "Publish changes" is deliberate |
| Drafts and unpublished sites return a plain **404**, not 403 | A 403 would confirm the site exists |
| Publishing blocked if facts conflict, nothing is confirmed, or the site's facts are out of date | The golden rule applies to what is public |
| Mandatory "I have read it" checkbox | AI text goes live under the owner's name, so publishing is a human decision |
| Public URL `/sites/{slug}`, constrained to `[a-z0-9-]+` | Invalid slugs are rejected before our code runs |
| Public photos served by a separate route that only serves photos listed in the published content | PDFs, price lists and unused photos are never reachable publicly |
| Editable slug | Owner can choose a clean address, still unique |
| Every public route validates its own input | Public routes have no login to rely on |

---

## 13. Testing and security hardening (Phase 13)

**Tests:** Feature tests with `RefreshDatabase` on in-memory SQLite (never touches real MySQL data), `Http::fake()` for AI and search (fast, free, repeatable) and `Storage::fake()` for files. Seven test files cover each requirement in the brief:

| Requirement | Test |
|---|---|
| Authentication / authorization | `AuthorizationTest` |
| CSRF | `SecurityTest` (every POST form contains `@csrf`) |
| XSS | `SecurityTest` (no `{!!` in views), `PublishingTest` (hostile content shows as text) |
| SSRF | `SecurityTest` (13 dangerous addresses never opened) |
| Prompt injection | `AiServiceTest`, `WebsiteEditingTest` |
| File upload validation | `BusinessAndUploadTest` |
| AI downtime / invalid JSON | `AiServiceTest` (bad key, 503, broken JSON, wrong shape) |
| Duplicates, conflicts, missing info | `BusinessAndUploadTest`, `FactVerificationTest` |
| Unique slugs | `PublishingTest` |
| API key safety | `SecurityTest` + secret-scan commands |

**Hardening:**
- Security headers on every page: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`.
- Strict Content-Security-Policy on **public websites only**.
- Friendly error pages (404, 500, DB down) that leak nothing; `APP_DEBUG=false` in production.
- `.env` is git-ignored and untracked; keys are never in code; uploads are not in Git; no `public/storage` symlink.
- `composer audit` and `npm audit` before submission.

**Result:** 60 tests passing on the first run, 5 failures traced mostly to mistakes in the test code (a double `Http::fake`, a fragile wrong-password comparison) and a leftover `public/storage` link, which was a real finding and was removed.

---

## 14. Known limitations (stated honestly)

- **Gemini** driver is implemented but untested against a live key; development used Groq.
- **Google Places** is implemented but not enabled (needs billing).
- The **CSP covers public sites only**; the logged-in admin pages use small inline handlers that a strict policy would block.
- **No browser/visual tests**; layout on every device is not proven.
- **AI behaviour is tested against faked answers only**; a real model can still surprise us, which is why the validator, fact guard and human review exist.
- **Scanned PDFs** are not OCR'd.
- **`robots.txt`** is parsed in a simplified way.
- **Free-tier rate limits** (Groq, Tavily) restrict heavy use.
- **Dependency vulnerabilities** change over time; re-run `composer audit` before submitting.
