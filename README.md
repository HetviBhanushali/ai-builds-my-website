# AI Builds My Website

An AI-assisted website builder for small businesses, built with **Laravel, MySQL, Blade and Tailwind CSS**.

A business owner enters what they know (name, city, links, PDFs, price lists, photos). The app collects and cross-checks that information, asks the owner to confirm every fact, and only then uses AI to write a professional one-page website. The owner can edit any section, regenerate any single section, preview the draft, and publish it at a public URL.

> **The golden rule:** the app never invents business facts. If information is missing, it stays missing. If sources disagree, the owner is asked. AI-generated text is never treated as verified information.

## Links

| | |
|---|---|
| Source code | `https://github.com/HetviBhanushali/ai-builds-my-website` |
| Demo video (5 min) |  |
| Live website 1 | `http://localhost:8000/sites/twentyseven-bakery` only for educational purpose |
| Design decisions | [DECISIONS.md](DECISIONS.md) |

## Features

**Collect**
- Register, log in, and manage several businesses per account
- Add links (website, social media, Google Business listing) and upload PDFs, price lists (PDF, CSV, TXT) and photos
- Extract text from PDF, TXT and CSV files
- Read public business websites safely (SSRF-protected, respects `robots.txt`)
- Search the web (Tavily) and look up Google Places (optional) for the business, shown only as *suggestions*

**Verify**
- Every phone number, email, address, hours entry, description and service is stored as its own fact with its source
- Duplicate businesses are detected, and conflicting values (for example two phone numbers) are flagged
- Missing information is listed, never guessed
- The owner confirms, dismisses or adds each fact. Only **confirmed** facts ever reach the AI

**Generate and edit**
- AI writes the *words* (headline, about text, section titles, colour choice) as validated JSON. The *facts* (phone, email, address, hours, services, photos) are copied directly from confirmed facts by our own code
- A **fact guard** rejects AI text containing phone numbers, emails, links, times, prices or claims ("over 10 years") that are not in the confirmed facts
- Edit the text of any section, or regenerate **one section** with AI while all other sections stay untouched
- Full revision history with restore (restoring always re-applies the current confirmed facts)

**Publish**
- Private draft preview, then publish to `/sites/{slug}`
- Draft and live content are separate copies, so editing never changes the live site by accident
- Publishing is blocked while facts conflict or are out of date, and needs the owner to confirm they have read the site
- Unpublish at any time

## Screenshots

Add your screenshots to `docs/screenshots/` and replace the TODO lines below.

| # | What to show | File |
|---|---|---|
| 1 | Dashboard with businesses | TODO: `docs/screenshots/01-dashboard.png` |
| 2 | A business with links, uploaded files and extracted text | TODO: `docs/screenshots/02-sources.png` |
| 3 | Review facts page with a conflict ("Sources disagree") | TODO: `docs/screenshots/03-conflict.png` |
| 4 | Website editor with AI-written and "Your facts" labels | TODO: `docs/screenshots/04-editor.png` |
| 5 | Draft preview with the yellow preview bar | TODO: `docs/screenshots/05-preview.png` |
| 6 | Publish page with the checklist | TODO: `docs/screenshots/06-publish.png` |
| 7 | A published public website (desktop and phone width) | TODO: `docs/screenshots/07-public-site.png` |

## Tech stack

| Layer | Technology |
|---|---|
| Language and framework | PHP 8.3+, Laravel 13 |
| Database | MySQL 8 (JSON columns for website content) |
| Views | Blade (anonymous components), HTML |
| Styling | Tailwind CSS (via Vite) |
| JavaScript | Plain JS only for small confirm dialogs. No front-end framework |
| AI | Groq (default) or Gemini, selected with `AI_PROVIDER` |
| Web search | Tavily API (optional) |
| Business listings | Google Places API (New) (optional) |
| PDF reading | `smalot/pdfparser` (the only extra Composer package) |
| Tests | PHPUnit through `php artisan test` (SQLite in memory) |

## How it works

```
 owner input                      verification                         website
 -----------                      ------------                         -------
 name, city                       text extraction                      AI writes WORDS only
 links  ----> sources ---------->  (PDF/TXT/CSV/web)  ---> facts ---->  from CONFIRMED facts
 files                            regex finds phones,        |          (validated JSON schema)
 web search / Places              emails (never AI)          |                  |
                                                             v                  v
                                       owner confirms / dismisses /     fact guard checks the words
                                       adds facts. Conflicts are        code copies the FACTS in
                                       flagged and block generation     draft -> preview -> publish
```

Request flow: `routes/web.php` -> controller -> model / service -> Blade view.

## Architecture

A simple Laravel monolith with no extra frameworks.

```
app/
  Http/
    Controllers/
      AuthController.php         register, login, logout
      DashboardController.php    list of the user's businesses
      BusinessController.php     create, show, edit, delete (duplicate detection)
      SourceController.php       links and file uploads, private file download
      ResearchController.php     read links, web search, Google Places
      FactController.php         review, extract, confirm, dismiss, add facts
      WebsiteController.php      website page, generate, draft preview
      WebsiteEditController.php  edit and regenerate sections, refresh facts, restore
      PublishController.php      publish, unpublish, change address (slug)
      PublicSiteController.php   the public pages and public photos (no login)
    Middleware/
      SecurityHeaders.php        security headers on every page, CSP on public sites
  Models/                        User, Business, Source, BusinessFact, Website,
                                 WebsiteRevision, AiGenerationLog
  Services/
    TextExtractionService.php    PDF / TXT / CSV text, and shared text cleaning
    UrlFetchService.php          SSRF-safe page reader (own cURL code)
    WebSearchService.php         Tavily search
    GooglePlacesService.php      Google Places lookup
    FactService.php              fact extraction, conflicts, confirmed facts
    AiService.php                the single door to the AI (Groq / Gemini)
    WebsiteBuilderService.php    schemas, generation, fact guard
    WebsiteEditor.php            edits, section regeneration, history, restore
config/
  ai.php                         AI provider settings
  research.php                   search keys and page-reading limits
resources/views/
  layouts/ auth/ dashboard/ businesses/ facts/ websites/ errors/
  sites/classic.blade.php        the public website template
  components/site/               header, hero, about, services, gallery, contact, footer
tests/Feature/                   automated tests for the golden rules and security
```

### Database

| Table | Purpose |
|---|---|
| `users` | Accounts |
| `businesses` | Name and city, owned by a user |
| `sources` | Every link, file and search result, with its extracted text and status |
| `business_facts` | One row per fact: field, value, source, evidence text, status (`unverified`, `user_confirmed`, `rejected`) |
| `websites` | One per business: slug, status, `content` (draft JSON) and `published_content` (live JSON) |
| `website_revisions` | Append-only history of every change |
| `ai_generation_logs` | Every AI call: prompt, response, status, error |

```
users 1--* businesses 1--* sources 1--* business_facts (source can be removed; the fact stays)
businesses 1--* business_facts
businesses 1--1 websites 1--* website_revisions
businesses 1--* ai_generation_logs
```

Foreign keys use `cascadeOnDelete` for ownership (deleting a business deletes its sources, facts and website) and `nullOnDelete` where history should survive (a fact keeps existing if its source is deleted).

## Getting started

### Requirements

- PHP 8.3 or newer with the extensions `curl`, `mbstring`, `dom`, `pdo_mysql`, `fileinfo` and `zlib`
- Composer 2
- MySQL 8
- Node.js (LTS) and npm
- Git

For running the tests you also need `pdo_sqlite`.

### 1. Clone and install

```bash
git clone https://github.com/<your-username>/ai-builds-my-website.git
cd ai-builds-my-website
composer install
npm install
```

### 2. Create the database

Open the MySQL shell (`mysql -u root -p`) and run (choose your own password):

```sql
CREATE DATABASE ai_builds_my_website CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ai_site'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON ai_builds_my_website.* TO 'ai_site'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Configure the environment

```bash
cp .env.example .env          # Windows (cmd): copy .env.example .env
php artisan key:generate
```

Open `.env` and set the database values:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ai_builds_my_website
DB_USERNAME=ai_site
DB_PASSWORD=choose-a-strong-password
```

### 4. API keys (all optional)

The app runs without any key. Features that need a key show a friendly "not set up" message.

| Variable | Used for | Where to get it |
|---|---|---|
| `AI_PROVIDER` | `groq` (default) or `gemini` | n/a |
| `GROQ_API_KEY`, `GROQ_MODEL` | AI generation with Groq | console.groq.com |
| `GEMINI_API_KEY`, `GEMINI_MODEL` | AI generation with Gemini | aistudio.google.com/apikey |
| `TAVILY_API_KEY` | "Search the web" | app.tavily.com |
| `GOOGLE_PLACES_API_KEY` | "Search Google Places" (needs a billing-enabled Google Cloud project) | Google Cloud Console |

**Never commit `.env`.** It is listed in `.gitignore`. Only `.env.example` (with empty values) is committed.

### 5. Create the tables and run

```bash
php artisan migrate
npm run dev            # terminal 1: builds the CSS
php artisan serve      # terminal 2: starts the app
```

Open `http://127.0.0.1:8000`, register an account, and add your first business.

If your PHP upload limits are small, set `upload_max_filesize = 10M` and `post_max_size = 100M` in `php.ini` (uploads allow 10 files of up to 10 MB each).

## Using the app (the demo flow)

1. **Create a business** (name and city).
2. **Add information:** add links, upload PDFs, price lists and photos, and optionally click "Search the web".
3. **Read** the links you trust ("Read page"). Search results stay suggestions until you read them.
4. Open **Review facts** and click "Find facts in my sources". Confirm or dismiss each suggestion, resolve any conflict, and add anything missing by hand.
5. Open **Website** and click "Generate website".
6. **Edit** a section by hand, then **regenerate** a single section with AI.
7. **Preview** the draft in a new tab.
8. Open **Publish**, tick the review box, and publish. Anyone can now open `/sites/<your-slug>`.
9. Repeat for another business.

## Testing

```bash
php artisan test
```

The tests use an in-memory SQLite database (a safety check refuses to run against any other database), a faked AI, and fake file storage. No real API calls are made and your MySQL data is never touched. They cover:

- Authorization: other users and guests cannot reach anyone else's pages
- Fact rules: extraction only creates suggestions, confirmed facts are never overwritten, conflicts block generation and publishing
- AI handling: only confirmed facts are sent, the data fence cannot be broken, bad keys, downtime and invalid JSON are handled, the key is never logged
- Fact guard and section regeneration (only the chosen section changes)
- Uploads: PHP, SVG and empty files are rejected, and files are stored privately
- Publishing: drafts are never public, only published photos are served, hostile content is escaped
- Security scans: no unescaped output in views, a CSRF token in every form, no hard-coded keys, SSRF addresses are never opened

## Security

| Concern | What we do |
|---|---|
| Authentication | Laravel sessions, hashed passwords, session regeneration on login, login throttling |
| Authorization | Every query starts from the logged-in user's own businesses. Other people's data returns 404 |
| CSRF | Laravel CSRF protection with `@csrf` in every form (checked by a test) |
| XSS | Output is escaped with `{{ }}`. No `{!! !!}` anywhere (checked by a test). AI output and user text have HTML tags removed |
| SSRF | Only http(s) on ports 80 and 443, every resolved IP must be public, the connection is pinned to the checked IP, redirects are followed manually and re-checked, size and time limits |
| Respecting restrictions | Social media and Google Maps are never fetched. `robots.txt` is honoured. 401, 403 and 429 responses mark a source `blocked` |
| Prompt injection | Only confirmed facts are sent, fenced as data and JSON-escaped. Output is schema-validated, cleaned and checked by the fact guard. AI output is never executed |
| File uploads | Type checked from file content, size and count limits, empty files rejected, random file names, stored outside `public/`, served only through controllers |
| Secrets | Keys live in `.env`, are read through `config/`, are sent in headers (not URLs) and are never logged |
| Headers | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS over HTTPS, and a strict Content-Security-Policy (no scripts) on public websites outside local development |
| Errors | Friendly error pages that show no technical details |

## Deployment notes

This project has not been tested on a production server yet (TODO: update this section if you deploy it). If you deploy it, you need:

- PHP 8.3+ with the extensions above, and MySQL 8
- `composer install --no-dev --optimize-autoloader` and `npm run build`
- `APP_ENV=production`, `APP_DEBUG=false`, a correct `APP_URL`, and `SESSION_SECURE_COOKIE=true` when served over HTTPS
- `php artisan migrate --force`
- **A persistent, private disk for `storage/app/private`.** Uploaded files are saved there. On hosts with a temporary file system, uploads (and therefore gallery photos) disappear when the app restarts
- Outbound HTTPS access to your AI and search providers (some free hosts block it)
- The web server's document root must be the `public/` folder
- Do **not** run `php artisan storage:link`. Private uploads must never be reachable through `public/`

## Known limitations

These are real limits of the current version, not hidden problems.

**Collecting information**
- Scanned PDFs and photos of documents cannot be read (no OCR)
- Websites that build their content with JavaScript give little or no text, because no JavaScript is run
- Social media pages and Google Maps pages are never read. Owners add those details by hand
- Only PDF, TXT and CSV are read. Excel and Word files are not supported
- Reading a page happens during the click, so the page waits a few seconds

**Facts**
- Automatic fact finding is deliberately narrow: Indian mobile numbers, numbers with a `+` country code, and email addresses (plus addresses from Google listings). Landlines, hours, services and descriptions are added by hand
- A business has one phone, one email, one address, one hours entry and one description. A second phone number counts as a conflict
- Duplicate-business detection compares the exact name and city inside one account only
- There is no edit button for facts: remove and add instead

**AI**
- The default provider is Groq. The Gemini driver is implemented but could not be tested against a working key (the free tier was unavailable for the developer's account)
- Google Places needs a billing-enabled Google Cloud project and was not enabled for the demo
- The fact guard catches patterns (numbers, emails, links, times, prices, years, "N years / customers") but not every vague claim such as "family-owned". The owner must read the result before publishing
- Prompt injection can be reduced but not eliminated. This is why several independent layers exist
- Generation is synchronous (no queue), and free-tier rate limits apply

**Websites**
- One template (`classic`) with six accent colours
- Public URLs use `/sites/{slug}`. There are no custom domains
- The Content-Security-Policy covers public websites only, not the logged-in app
- Published pages may be cached by browsers for 60 seconds
- Uploaded photos are served through PHP, which is simple but slower than static files
- If two browser tabs edit the same website, the last save wins

**Accounts**
- There is no password reset, email verification or two-factor login
- History is capped at the latest 15 entries in the interface (all entries stay in the database)
- Times are shown in the application timezone (UTC unless `APP_TIMEZONE` is set)

## Troubleshooting

| Problem | Fix |
|---|---|
| Pages have no styling | Start `npm run dev` (or run `npm run build`) |
| `SQLSTATE[HY000] [2002]` | MySQL is not running, or the `DB_*` values are wrong. Run `php artisan config:clear` |
| `cURL error 60` (SSL certificate) | Windows PHP has no certificate list. Download `cacert.pem` from curl.se and set `curl.cainfo` and `openssl.cafile` in `php.ini` |
| "The AI is not set up" | Add the key for your `AI_PROVIDER` to `.env`, then run `php artisan config:clear` |
| Tests say "Tests must use SQLite in memory" | Uncomment the two SQLite lines in `phpunit.xml` and enable `pdo_sqlite` |
| Uploads fail with "failed to upload" | Raise `upload_max_filesize` and `post_max_size` in `php.ini` |

## Licence and purpose

Built as an internship assignment. See [DECISIONS.md](DECISIONS.md) for why things are built the way they are.
