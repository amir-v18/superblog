# Superblog architecture

The source of truth for Superblog's product rules, architecture and decisions. Rules are stated as they are today; when and why each was decided is in the [decision log](#18-decision-log).

**Contents:** 1 How to use this document · 2 Principles · 3 Technology and deployment · 4 Magazines and domains · 5 Templates and public pages · 6 Articles and the editor · 7 Publishing · 8 RSS · 9 AI text · 10 Images · 11 SEO and dates · 12 Roles and accounts · 13 Customer links · 14 Warnings · 15 Data model · 16 Data safety and testing · 17 Open questions · 18 Decision log · 19 Implementation and verification notes

---

## 1. How to use this document

- **Confirmed** rule: an agreed decision. **Planned**: intended but not built. **Open**: not decided (see [section 17](#17-open-questions)).
- Where code differs from a planned or confirmed rule, the code has a gap; the rule is not wrong or outdated.
- Architecture is decided before implementation. Planned features and open questions are intentional, not defects.
- AI coding agents may implement bounded tasks but must not silently change confirmed decisions. If a requirement conflicts with this document, or needs a schema or architecture change, explain the decision, alternatives and trade-offs, and wait for approval.
- Work may be split into focused, low-overlap workstreams so the user and Oliver can work in parallel with few merge conflicts.
- Decisions from the architecture review on 10 November 2026 are included.

## 2. Principles

**RSS supplies source material. AI transforms it. Laravel validates it. MySQL preserves the source and application state. Templates render it.**

Boundaries:

- Laravel owns authorization, validation, publication and data integrity. MySQL owns persistent state.
- RSS is the automated content source. AI transforms source material and never invents independent news, facts or citations.
- Original RSS records stay separate from the transformed article. Articles own the final publishable content.
- Templates own public presentation and default SEO structure.
- One central admin manages all magazines. Public sites are server-rendered Blade HTML; primary content never depends on JavaScript.
- Staff sign-in is never reader authentication. There is no reader login.

Source rules:

- Article source types are `rss` and `manual` (the fixed pages use `page`, see [5.3](#53-fixed-pages)). AI is a processing step, never a source type: never add an `ai` type or create an RSS article without an RSS item.
- An RSS article is traceable `Article → RSS item → RSS source → original URL` while those records exist. One RSS item creates at most one article. A manual article has no RSS item.
- The RSS item is an immutable first-seen snapshot. AI and staff edits change the article, never the RSS item.
- Deleting an RSS item or source keeps the article but may detach it (traceability is not required to survive deletion).

Not in V1 without a concrete requirement: React/Next.js, microservices, multiple databases, Kubernetes, complex event-driven infrastructure, many-to-many RSS sources, a large permission framework, a separate SEO metadata database, a full rich-text suite. Prefer Laravel's built-in models, policies, Form Requests, database queue, scheduler and storage before adding packages or infrastructure.

## 3. Technology and deployment

- Laravel 13, PHP 8.5+, Blade, MySQL 8.4, Vite, Tailwind, vanilla JavaScript/Alpine where appropriate, Git and GitHub Actions.
- One Laravel installation serves the admin and all magazine domains.
- **Central host:** admin, login, Google sign-in and `/studio-mode` answer only on the central host: `config('app.central_host')`, from `CENTRAL_HOST`, defaulting to the `APP_URL` host. In production it is primarily `www.pressverket.se`, and it must stay configurable, never hard-coded.
- **Production:** Laravel Forge on AWS (the company already uses it), MySQL, Redis (cache), S3 for article images, a queue worker and the scheduler cron (`php artisan schedule:run` every minute). The suggested Forge setup (deploy script, queue worker, scheduler, environment, domains) is in the README under "Production"; it has not yet been tried on a real server. The built assets are not in Git, so the deploy runs `npm ci && npm run build`.
- **Local:** DDEV runs MySQL, Redis 7.4 (`.ddev/docker-compose.redis.yaml`, host `redis`), a queue worker and `php artisan schedule:work` as web daemons.
- **Queue:** the database queue by default. Production workers are the deployment's responsibility.
- **Cache:** `CACHE_STORE=failover`: Redis first (the kravspec's object cache), the database cache when Redis does not answer, so a Redis outage never breaks publishing, the front page, search or the rate limits. It holds the cached front pages ([5.4](#54-front-page)) and the rate limits. Sessions and the queue stay in the database. The deploy runs `cache:clear`.
- **Tests:** PHPUnit with SQLite in memory, so they do not prove MySQL-specific migrations or locking.

## 4. Magazines and domains

A magazine (Superblog) is one public website with a name, a template, site and publishing settings, RSS sources, articles and one current domain.

**Routing**

- The request host identifies the magazine; public URLs have no magazine slug. The front page is `/`, an article is `/articles/{article-slug}`.
- Only the current domain works. A changed domain keeps no alias or redirect.
- Exception, the `www` twin: `www.<domain>` when `<domain>` is saved (or the reverse) redirects 301 to the saved domain with path and query, only while the magazine is published. Both names need DNS and an SSL certificate in Forge.
- The old `/superblogs/{slug}` public URLs return 404 in production, with no redirect.
- Admin routes are never available on magazine domains. The central host and its `www` twin are refused as a magazine domain when saving Grund and when publishing.
- Implementation: every non-central host goes through the `{superblog:domain}` route binding (`Superblog::resolveRouteBinding()` → `App\Support\PublicSite::resolve()`), so `route('public.superblogs.show', $superblog)` gives the magazine's own domain.

**Domain and visibility**

- The domain may be empty while a magazine is being built. It is required, in a valid format, before publishing. DNS and hosting are not checked.
- Public requests render only published magazines. Unpublished magazines and their articles return 404 publicly but stay visible in the authorized admin preview.
- Until a domain points to the app, the admin preview is how to view the magazine.

**Local development** (`APP_ENV=local` only, never registered elsewhere)

- `/superblogs/{domain}` on the central host renders a magazine's public pages, e.g. `/superblogs/dagensbudbarare.se` (a saved leading `www.` is left out). Links on those pages stay on the local URLs. Magazines without a domain are viewed in the admin preview.

**Admin preview**

- Uses the same template views and content rules as the public site. A published magazine shows its published versions; an offline magazine shows its selected drafts (saved working versions).
- Preview routes are authenticated, authorized, `noindex` and never public. The preview article page is `admin.superblogs.preview.article`. Preview article links stay inside the preview, and each preview article has an editor link. Public article links open in the same tab, and article pages link back to the front page (inside the preview: the preview front page).

**404 pages**

- A 404 on a published magazine's domain (or locally its `/superblogs/{domain}/…` path) renders in the magazine's own template and theme (`App\Support\MagazineNotFoundPage`, `templates.not-found`): header, footer, a short message, the search form and a link to the front page, `noindex`.
- The magazine 404 page has no canonical link.
- The central host, unknown domains and unpublished magazines get the plain error page, so an unpublished magazine looks like it does not exist. On a magazine domain the plain page never mentions Pressverket. If the magazine page fails to render, the plain page is shown.

## 5. Templates and public pages

### 5.1 Templates and themes

- A fixed catalog in code (`config/templates.php`). Admins cannot create or delete templates; they can rename one (names are unique) and switch it active or inactive. Inactive templates are not offered to new magazines; magazines that use one keep it and stay editable.
- Five templates, in the order of the "Nytt magasin" cards:

  | Key | Name | Views |
  |---|---|---|
  | `template-modern` (default) | Modern magasin | `templates/news` |
  | `template-classic` | Klassisk tidning | `templates/classic` |
  | `template-rutor` | Rutor | `templates/rutor` |
  | `template-aventyr` | Äventyr | `templates/aventyr` |
  | `template-inredning` | Inredning | `templates/inredning` |

- Six themes (`App\Support\Theme::NAMES`): `bondebladet`, `techenspraket`, `budbararen`, `neutral`, `skog`, `papper`. Every theme works with every template. Article pages use the same theme fallback as the front page: the saved theme, else the template's.
- Each template has an immutable key (`seed_key`), never shown or editable. Code uses only the key to pick the front-page view, article view, page layout (`page_layout`), default theme and description. The editable name never identifies behavior. The default template stays in code.
- Stored template data: ID, key, unique name, active state, timestamps. Never guess a template's identity from its name.
- A magazine's template is chosen at creation and cannot change. Grund shows it read-only; an update may omit `template_id`, and one that includes it must match.
- Every article view includes the shared SEO partial `templates.partials.article-meta`.

### 5.2 Footer: publisher and contact (JUR-04)

- Every template's footer, on every page, shows the publisher and contact details through `templates.partials.publisher`.
- All magazines share one publisher, Våning 18 AB, set in `config/publisher.php` and not editable in admin. The responsible editor is "Redaktionen på {magazine name}". A missing email or organisation number is left out.

### 5.3 Fixed pages

- Every magazine has `/om-oss`, `/kontakt` and `/integritetspolicy` (`App\Support\MagazinePages`).
- Linked from every footer. Om oss and Kontakt are also in the header's "Information" menu; Integritetspolicy is footer-only. Listed in the sitemap. They render in the template's article layout through `templates.page`.
- Each page is an article with `source_type = page` and `articles.page` set to its slug (unique per magazine). Staff edit and publish it in the normal editor, opened from "Sidor" under Innehåll or from the preview's edit link.
- The row is created from a default text in code the first time the page is opened in the editor. Until a version is published, the magazine shows the default text.
- Pages cannot be deleted or duplicated, have no byline or customer links (links on them are ordinary), skip the 50-character introduction rule, and keep their own metadata (no "Sökmotorer" fields).
- `Article::PAGES_SCOPE` keeps pages out of every ordinary article query (front pages, Innehåll, Publicera, sitemap article list, counts, caps). `Superblog::magazinePages()` and `articlesAndPages()` include them, and `{article}` bindings under a magazine find them, so editor, image and publish routes work.
- Public pages and the preview of a published magazine show the published version; the preview of an offline magazine shows the saved version.
- The contact page always ends with the publisher details from `config/publisher.php`.
- The default privacy text says the site sets only necessary cookies, with no statistics or tracking cookies. It must be revised if that changes (for example when ads arrive).

### 5.4 Front page

- One combined timeline of manual and RSS articles, newest first, nine per page (`?sida=N`, numbered links that work without JavaScript). Page 1 fills the template's front-page positions first; later pages show a plain grid. A page past the last returns 404.
- "Mest lästa artiklar just nu" is a sidebar of published manual articles only: the five newest, not a popularity ranking.
- The "Aktuellt just nu" ticker under the masthead also shows manual articles only, as titles: the same ones as "Mest lästa" while there are five or fewer, otherwise the next ten. It is left out of the live page while empty.
- Page 1 of every template has one horizontal ad slot (728 × 90, 320 × 100 on phones) between the top stories and the grid. With no ad provider yet, it is a placeholder shown only in the admin preview.
- An article without an image shows a chart placeholder in the theme's colors (`x-infographic-placeholder`).
- **Cache** (`App\Support\FrontPageCache`): the public front page is stored as finished HTML per magazine, address and `?sida` page (other query strings share the page), for at most 10 minutes. Saving or deleting an article, the magazine, an image, an RSS source or item, or a template replaces the magazine's cache version after the transaction commits, so a change shows at once and a page rendered from old data is never stored under the new version. "Töm poster" (one query for all items) clears it explicitly. The key also holds the Stockholm date (Classic and Rutor print today's date) and the Vite build hash; every deploy clears the cache. Never the admin preview; not cached while Vite runs in dev mode. A cache error is reported and the page renders uncached; it never fails a save. Other writes that skip model events (raw query updates or deletes) do not clear it; app code changes public content through models. After a Redis outage, Redis may serve a page up to 10 minutes old.

### 5.5 Article page

- RSS and manual articles use the same layout per template. The title is the only H1.
- Shows the byline above "Skapad" (from `created_at`) and "Senast ändrad" whenever `content_modified_at` is later than `created_at`, also on the same day.
- AI-generated images are captioned "AI-genererad bild"; found photos "Foto: Pexels" or "Foto: Pixabay", the service name linking to the photo page (see [section 10](#10-images)).
- **Källor**: the article's actual RSS sources and the brand link.
  - Each source shows who published it (the RSS source's name, or the site's host name when the item or feed is gone), the original headline as a link, and the item's publication date when the feed gave one.
  - The published snapshot freezes only each source's headline and address; name and date are read from the immutable RSS item when the page renders, so existing snapshots keep their shape.
  - Every link in Källor opens in a new tab with `rel="noopener"`; the brand link also keeps `sponsored`. Customer links in the text are not listed in Källor.
  - The JSON-LD lists the sources under `isBasedOn` as `NewsArticle` items (headline, url, publisher, datePublished). The brand link is not a source.
- **Dela artikeln** (after Källor): plain links to the Facebook, LinkedIn and X share pages and an e-post (`mailto:`) link, all with the article's public address, opening in a new tab. No third-party script or cookie loads. "Kopiera länk" copies the address and appears only where JavaScript and the clipboard are available.
- **Läs också** (below the article, `ArticlePage::related()`): up to three other articles the same page would list. Manual articles come first, newest first; RSS articles fill the places left, from the same RSS feed first (the closest thing to a topic until categories exist), then newest. A manual article without an image shows the chart placeholder; an RSS article without one shows none. Published magazine and its preview: published versions. Offline magazine's preview: selected articles' saved versions, linking inside the preview.
- A body image block that does not match the article's own (published) image is left out instead of failing the whole page.

### 5.6 Search

- Every published magazine has reader search at `/sok?q=…` (`App\Support\ArticleSearch`, `PublicSearchController`), linked as "Sök" at the end of the header's "Information" menu.
- **What it searches:** published articles only, in their published snapshot: title, meta description, body text, and sources and links (the RSS item's headline and address, the brand link, and customer links by address and link text). It also matches the article's RSS feed by name or address. Never drafts or the fixed pages.
- **Preview search** (`admin.superblogs.preview.search`, same access as the preview) searches what the preview shows: published snapshots on a published magazine; on an offline magazine, the saved version of selected articles (links from the saved `article_links` rows). Results open the preview's article page.
- **Matching:** at least 2 characters, at most 100, first 5 words. Every word must appear (case-insensitive substring `LIKE`). Articles whose title contains the whole search come first, then newest. 10 per page with `?sida=N`.
- On MySQL the body is read as the document's text values only (`$**.text`), so the document structure never matches. SQLite (tests) searches the whole stored body.
- No search index: each search scans the magazine's published articles, which is fine at today's sizes. Throttled to 60 requests a minute. Result pages are `noindex, follow` and render in the article layout through `templates.search`.

### 5.7 Reader access

- No paywall and none planned: every public article is fully readable. A paywall would not help SEO, and one that hides text would hurt it.
- No reader login. The staff Google sign-in is never offered as reader login or used to hide content.

## 6. Articles and the editor

### 6.1 State

| Field | Meaning |
|---|---|
| `is_selected_for_publication` | The wanted inclusion, saved in Innehåll. |
| `status` | `draft` or `published`: whether it is live now. |
| `published_slug`, `published_snapshot` | The exact version and URL served publicly. |

- Selection and content edits stay pending until a publication action. Saving a selection never publishes or withdraws.
- An article is public only with a published snapshot, `published` status and a first-publication date, and only while its magazine is published.
- New manual articles keep their default selection. New RSS articles start unchecked; only a successful rewrite selects them. Queued, processing or failed articles cannot be published.
- Manual articles have one optional image and are always published by a person. RSS articles may publish themselves when the magazine allows it ([7.3](#73-automatic-publishing-of-rss-articles)).
- Only the current version is stored; there is no revision history in V1. For RSS articles the original RSS item remains.

### 6.2 Slugs

- Made from the title (`App\Support\ArticleSlug`), never typed. Unique within the magazine and against other articles' live `published_slug`; clashes get `-2`, `-3`….
- A title change changes the working slug on save; the new URL goes live at the next publication. The old URL is not redirected and returns 404 (an accepted SEO trade-off).

### 6.3 Byline

- The default byline is "Redaktionen på {magazine name}" (`Superblog::editorialByline()`), following the magazine's current name.
- New manual articles start with it (editable; an emptied byline is saved as such). Public pages and cards show it for every article without its own `author_name`, RSS articles included. The feed author is not shown. Older saved bylines are unchanged.
- The byline is metadata, not a content block; changing it does not change `content_modified_at`.

### 6.4 Editor and document format

- Feels like a document editor, not Markdown or a full rich-text suite. Controls: headings, bold, italic, links, text size, ordered and unordered lists. No tables, embeds, color or font controls. The toolbar stays visible while scrolling in its own card. Built on Blade and vanilla JavaScript, with no third-party editor engine.
- Bodies are versioned JSON documents in `articles.content` (LONGTEXT), with `content_format` `blocks_v1` or `legacy_html`.
  - Inline runs store plain text, approved marks and safe links. Browser HTML is never trusted; renderers escape text and output only approved semantic HTML.
  - The body starts with exactly one introduction paragraph. An H3 needs a preceding H2.
  - Blocks and list items have stable UUIDs for future targeted AI edits.
  - New manual articles use `blocks_v1`. Legacy HTML stays readable as `legacy_html` and is converted when a supported edit saves it; unsupported structure stays safely editable in legacy mode. There is no bulk conversion.
- Saving requires a title, a non-empty introduction, H2 before H3, and alt text (or "decorative") for an image.
- "Avbryt" returns to Innehåll; the browser warns about unsaved changes.
- Excerpts are removed.

### 6.5 Search-engine fields

- Optional meta title (`articles.meta_title`, at most 70 characters) and meta description (`meta_description`, at most 160), edited under "Sökmotorer", also on manual articles.
- The AI rewrite fills both (about 60 and 120–155 characters, Swedish, only facts from the source). A missing or odd value never fails the rewrite.
- Empty fields fall back to the title and to the introduction shortened to 160 characters. The meta title is used for `<title>` and `og:title`; the H1 and JSON-LD headline stay the article title.
- Both are part of the published snapshot. Changing them is an unpublished change but not a reader-facing content change (`content_modified_at` stays). Versions published before the fields existed fall back. Duplicera copies them.

### 6.6 Customer links

- **"Infoga länk"** is the only link control: selected text becomes the link text. Every link in the text is a customer (product/service) link; an article may have several. Only `http`/`https` addresses can be inserted.
- On every save the server reads the links from the text and keeps one `product` ArticleLink per distinct address and link text. They render as `sponsored`.
- **Brand link:** URL and link text, stored as a `brand` ArticleLink and shown under Källor.
- The link panel and brand fields accept `kund.se` or `www.kund.se` and save `https://…`.
- **Publication rule for manual articles:** a brand link and at least one link in the text are required to go live. Drafts can be saved without them.
  - Checked on every path that takes an article live: "Spara och publicera", single publish, batch publication (a failing article is skipped and reported).
  - Not checked when an already published article's update is published, so it stays live and updatable after its customer links are removed, until someone withdraws it. A withdrawn article needs both links again. RSS articles are not affected.
- **Address comparison** (`App\Support\CustomerUrl`): by site, not spelling. Scheme, a leading `www.`, host case, a trailing `/` and a `#fragment` do not matter; path and query do. Used by the publication check and to recognise customer links in the text.
- Do not add repeated generic link sentences to every new article.

### 6.7 Duplicera

- Copies the saved working version into a new manual draft in the same magazine and opens it.
- Copied: title with " (kopia)", body, byline, meta fields, image (as a new file and Media row, with the body's image block repointed, including photo credits), brand and product links.
- Not copied: publication state, dates, published slug, snapshot.
- An RSS article can be duplicated; the copy is a manual article without the RSS item, so it has no source in Källor and the RSS item keeps exactly one article.

## 7. Publishing

### 7.1 Publication actions

- **Innehåll → "Spara urval"** saves only the selection (both lists, including unsaved checks on other pages) and opens Publicera.
- **Publicera** shows selected drafts to publish, changed published articles to update, de-selected published articles to withdraw and, for admins only, a draft magazine to bring online. "Publicera ändringar" applies everything in one transaction and is disabled when nothing is pending.
- **Single publish** ("Spara och publicera" or publish one article) is open to admins and assigned editors and uses the same snapshot mechanism.
- Only admins publish or unpublish a whole magazine. Taking a magazine offline changes only its site status, never article statuses, snapshots or dates.
- Every path writes the public fields and `published_slug` into `published_snapshot`. Working edits stay private until a publication action (a person's, or automatic publishing of an RSS article).
- Old image files referenced by the previous snapshot stay until the new snapshot commits; then they are removed only if nothing else references them.

### 7.2 Publication checks

Applied to first publication, updates of published articles (the live version stays until the edit passes), "Spara och publicera", batch publication and automatic publishing (`App\Support\ArticlePublicationCheck`). A failing article is blocked; in a batch it is skipped while the rest is applied.

Blocks publication:

- an RSS article whose AI rewrite is not `ready` (or legacy `not_required`), or whose automatic image is pending;
- a `blocks_v1` document that cannot be read or references an image that is not the article's;
- legacy HTML without readable text or with an invalid structure;
- an introduction shorter than 50 characters (it is also the meta description and card teaser);
- a manual article without its customer links ([6.6](#66-customer-links)).

Not blocking: long titles (handled in [11](#11-seo-and-dates)), a minimum body length, a required image.

When Publicera skips an article, the reason becomes a `publication_blocked` warning on that article; the status message only says how many were skipped and points to Varningar. The warning closes when the article is published or de-selected.

### 7.3 Automatic publishing of RSS articles

- Each magazine has "Publicera RSS-artiklar automatiskt" under Automatik in Flöden (`superblogs.auto_publish_rss`), on by default. Admins change it.
- With it on, an RSS article publishes itself when its rewrite is `ready`, it is still a selected draft, it has its image (AI-made or its own) with no image job pending or failed, and it passes the publication checks. `App\Services\RssAutoPublisher` runs after the image job stores the image, or right after the rewrite when the article already had one.
- An article that fails a check, whose image failed, or that was edited while a job ran stays a selected draft for Publicera. Nothing else is retried.
- It publishes the article only, through the usual snapshot. It never brings an offline magazine online. Manual articles are never published automatically.
- The AI never decides to publish; this is the magazine's setting. Editors can review, edit or withdraw an automatically published article.

### 7.4 Flows

```text
RSS
Scheduled fetch within the daily cap (over-cap items saved as skipped), or Hämta nu
  ↓ fetch and deduplicate items
  ↓ keep the immutable RSS item snapshot
  ↓ create one unchecked draft; queue the AI rewrite after commit
  ↓ rewrite with the configured provider; validate blocks_v1
  ├─ failure → failed, unchecked draft; safe error and retry
  └─ success → ready, selected draft; an image follows when it has none
        ↓
  publishes itself if the magazine allows and checks pass; otherwise a person publishes

Manual
Assigned editor writes the article (visual editor, optional image with alt text)
  ↓ publication checks
  ├─ failure → stays a draft with clear errors
  └─ success → explicit publish action
```

## 8. RSS

### 8.1 Sources and items

- An RSS source belongs to one magazine: name, URL, active state, last fetched, last scheduled attempt. Interval, daily cap and automatic publishing are magazine settings, not per source.
- An RSS item belongs to one source and stores its identifiers, title, URL, author, publication date, content/summary and content hash. The first-seen snapshot is never overwritten.
- Deduplication within a source uses GUID, external ID, URL and content hash. The unique `articles.rss_item_id` is the final guard. Re-fetching never overwrites the snapshot, AI content or selection, and never queues a rewrite for an existing article.
- Different sources may cover the same story. Cross-source similarity detection belongs in content processing, not in the initial data model.
- When a fetch finds a new item it saves the snapshot, creates one unchecked RSS article, and queues the rewrite after the transaction commits.

### 8.2 Fetching

**Hämta nu** (admins, in Flöden)

- Imports a chosen number of items (1–500, default 1), newest first. Items that already became articles do not count.
- Always reads the whole feed. Takes new items and items an earlier scheduled fetch skipped over the cap (clears `skipped_at`, records `fetched_via = manual`).
- Neither follows nor counts toward the daily cap.

**Scheduled fetching**

- Each magazine has its own interval under Automatik in Flöden (`superblogs.rss_fetch_interval_minutes`): `Av`, presets from 15 minutes to 24 hours, or a custom 15–1440 minutes. Magazines created in admin start at 30 minutes (`Superblog::DEFAULT_RSS_FETCH_INTERVAL_MINUTES`); existing magazines kept their setting.
- The scheduler runs `rss:fetch-due` every minute (`routes/console.php`, `withoutOverlapping`, `onOneServer`). It claims each active source whose last scheduled attempt (`last_scheduled_fetch_at`) is at least its magazine's interval old (interval off: skipped) and queues one `FetchRssSource` job per source. Sources of unpublished magazines are fetched too.
- A failed feed waits for the next interval (one try) and raises the RSS warning.
- A scheduled fetch never touches existing items, so an article an editor deleted is not recreated.
- Saving a changed interval or cap ("Spara inställningar") clears the sources' `last_scheduled_fetch_at`, so they are fetched on the next scheduler minute within what is left of today's cap. Changing only the publishing switch does not.
- There is no global setting; the old one under Administration → Inställningar was copied to every magazine and its `app_settings` rows are no longer read.

**Daily cap**

- One cap per magazine (`superblogs.rss_daily_limit`, 1–500, default 5), for all its feeds together, per Europe/Stockholm calendar day. Set next to the interval.
- A scheduled fetch takes the newest new items first (by publication date; undated last).
- Items over the cap are saved as skipped (`rss_items.skipped_at`): the snapshot is kept, no article is created, nothing goes to AI. A later scheduled fetch imports them only on the same day when the cap has room again (for example after an admin raised it), newest first, counting toward the cap.
- Items skipped on an earlier day stay skipped for scheduled fetching, so no backlog builds up. Hämta nu can still take them, and an editor can create an article from one by hand. The items list marks them "Överhoppad (dagsgräns)".
- `rss_items.fetched_via` is `manual` or `scheduled` (null for older items).

### 8.3 Feed hardening (`RssFeedFetcher`)

- Every request sends the User-Agent `SuperblogRSS/1.0 (+APP_URL)`.
- A scheduled fetch sends back the feed's last `ETag` and `Last-Modified` (`rss_sources.etag`, `last_modified`) and treats `304` as success with nothing new. It sends them only within 24 hours of the last full read (`last_full_fetch_at`), so a server that wrongly answers 304 is still read at least daily.
- Changing the interval or cap, a feed's address, or deleting one or all of its items clears the validators.
- Consecutive failures are counted (`consecutive_failures`, manual and scheduled; a success resets it). The fifth pauses the feed: inactive, `paused_at` set, the warning says so, and Flöden shows "Pausad efter 5 misslyckade hämtningar i rad". Switching it on again resets the count; nothing re-enables it automatically.
- Adding a feed or changing its address test-fetches and parses it without saving. A failing feed is refused with the fetch's own message; a working one reports how many posts it has.

## 9. AI text

### 9.1 Rewrite

- Only newly created RSS articles are queued; manual articles never go to AI.
- The shared prompt (`App\Support\ArticleRewriteContract`) asks for a new Swedish article using only facts from the source, at least about 450 words (one A4 page) and more when the source has more, with 3–5 H2 sections of at least two paragraphs when the source supports it. Length comes only from explaining the source's facts, so a short source gives a shorter article. Length is not validated.
- The answer also carries the meta title and description ([6.5](#65-search-engine-fields)) and 2–4 English image search words ([10.2](#102-royalty-free-photos-first)).
- The prompt and schema reduce, but cannot rule out, factual errors. The original feed content is always kept.
- Valid output is stored as `blocks_v1`, then the article is marked `ready` and selected. A failure leaves the RSS snapshot unchanged and the article unchecked; a safe error shows in Innehåll, and an authorized user can retry ("Försök igen").
- `ai_status`: `not_required`, `queued`, `processing`, `ready`, `failed`. Other fields: `ai_error`, `ai_attempts`, `ai_job_token`, `ai_processing_started_at`. Existing and manual articles are `not_required`.
- Jobs use a per-article token, row locks and a content fingerprint, so stale work never overwrites an editor's changes. Jobs never publish; automatic publishing is a separate step ([7.3](#73-automatic-publishing-of-rss-articles)).
- Innehåll shows "Publicerad" in preference to the AI-ready label for published articles.

### 9.2 Providers

- `ARTICLE_REWRITE_PROVIDER` picks `openai` (default, Responses API), `anthropic` (Messages) or `gemini` (generateContent). Each adapter implements `ArticleRewriteProvider` and translates the same prompt and schema. `ArticleRewriteService`, the job, validation and the document format are provider-neutral.
- Settings per provider: `OPENAI_API_KEY` / `OPENAI_ARTICLE_MODEL` / `OPENAI_ARTICLE_TIMEOUT`, `ANTHROPIC_API_KEY` / `ANTHROPIC_ARTICLE_MODEL` / `ANTHROPIC_ARTICLE_TIMEOUT`, and `GEMINI_API_KEY` / `GEMINI_ARTICLE_MODEL` / `GEMINI_ARTICLE_TIMEOUT`. Keys live in ignored env files or deployment secrets, never in Git.
- Switching means changing only `ARTICLE_REWRITE_PROVIDER` after configuring that provider. Restart queue workers after configuration changes.
- A new provider implements `ArticleRewriteProvider` and is registered in `AppServiceProvider` (steps in the README). The workflow and the prompt/document contract do not change.

### 9.3 Timeouts

- Rewrite job: 75 seconds. The selected provider's timeout must be positive and under 75 (default 45). The queue connection's `retry_after` must be over 75 (database queue default 90).
- Startup validation rejects an invalid provider, timeout or retry setting with an error naming the environment variable.
- Queue drivers without a Laravel `retry_after` must set their own lease longer than the job timeout.

### 9.4 Provider outages

- When a provider refuses every request (HTTP 401/403/429, a missing or rejected key, quota or rate limit), adapters throw `ArticleRewriteServiceUnavailableException`.
- After the job's last retry, `RewriteRssArticle::failed()` raises one service-wide `ai_service_unavailable` error warning (no magazine) instead of one per article. While it is open, per-article AI warnings are not created; the articles still show as failed in Innehåll with retry. The next successful provider response resolves it.

## 10. Images

### 10.1 General

- An article has at most one image (unique index on `media.article_id`). An image block references its Media row; its caption belongs to the document.
- Uploads use the private `article_media` disk: JPEG, PNG or WebP up to 5 MB, with descriptive alt text unless marked decorative.
- **Storage:** the `article_media` disk is local files (`storage/app/article-media`) by default and a private S3 bucket under `article-media/` with `ARTICLE_MEDIA_DRIVER=s3` (the `AWS_` settings). Paths are the same on both, so Media rows and snapshots need no change. `superblog:copy-article-media-to-s3` copies existing files and never deletes local ones. Images are always streamed through `ArticleMediaController` with `no-store`, never from public bucket URLs; with S3 each image view is one read from the bucket. If that becomes slow or costly, the next step is redirecting to short-lived signed S3 URLs after the same check.
- Admin images are served only to users who can manage the magazine. Public images require the magazine and article to be published and selected, with a publication date.
- Feed photos from RSS items are never copied or republished; they usually belong to the original publisher.
- All stored images are re-encoded to JPEG, at most 1600 px wide.
- **Alt texts** are short (`ArticleImageService::shortAltText`, at most 12 words): a Pexels photo uses its description, a Pixabay photo its first three different tags, a photo with neither the article title, an AI illustration "AI-genererad illustration: {title}". Staff can write their own. Images saved before this keep theirs.

### 10.2 Royalty-free photos first

- The automatic image for an RSS article is a royalty-free photo when one is found, otherwise an AI illustration.
- `GenerateArticleImage` asks `App\Services\StockPhotoService`, which searches Pexels, then Pixabay (`PEXELS_API_KEY`, `PIXABAY_API_KEY`; a service without a key is skipped, so with no keys only AI images are made).
- The first photo that downloads from the service's own host (`pexels.com`, `pixabay.com`, https only, at most 20 MB) and decodes wins.
- The whole search has a 15-second budget (`STOCK_PHOTO_TIMEOUT`, 8 seconds per request), leaving the 75-second job time for the AI fallback.
- Search words: `articles.image_search_query`, 2–4 English words the rewrite returns as `image_keywords` (objects, places, activities or a mood; never people, brands, organizations or events), searched in English. Without them, the Swedish title is searched in Swedish.
- A found photo is not AI-generated. `media.source_name` (`Pexels`/`Pixabay`), `source_url`, `credit_name` and `credit_url` store the credit; they are part of the snapshot and copied by Duplicera. The page shows "Foto: Pexels" or "Foto: Pixabay" (`App\Support\PhotoCredit`), the service name linking to the photo's page on that service (`target="_blank" rel="nofollow noopener"`; an address outside the service's site falls back to its front page), as the services' API terms ask. The photographer is stored but not shown.

### 10.3 AI illustrations

- An editorial illustration: not photorealistic; no text, letters, numbers, logos or watermarks; no real or identifiable people; no specific real event shown as if documented.
- No brands: no brand, trademark, company or product name and no recognisable branded product, packaging or design, even if the article names one; a generic version is shown instead.
- The prompt uses only the article's title and introduction, treated as untrusted subject matter.
- `media.ai_generated` marks it; it is part of the snapshot, and the page captions it "AI-genererad bild".
- `ARTICLE_IMAGE_PROVIDER` picks `openai` (default) or `gemini`. Settings: `OPENAI_IMAGE_MODEL` (default `gpt-image-2`), `OPENAI_IMAGE_QUALITY` (default `medium`), `OPENAI_IMAGE_TIMEOUT`, `GEMINI_IMAGE_MODEL`, `GEMINI_IMAGE_TIMEOUT` (default 55 seconds). Same API keys as the text rewrite.

### 10.4 Automatic image job

- After a successful rewrite, an RSS article without an image gets one from the separate `GenerateArticleImage` job.
- Until it finishes, Innehåll shows "Hämtar bild…" and the article cannot be selected or published (`Article::aiPipelineStatus()` returns `image`). A failed image, or an image the editor adds, ends the wait.
- The job never replaces an image and skips the article if anyone changed it after queueing (working fingerprint). It inserts the image block right after the introduction.
- `articles.ai_image_status`: `queued`, `processing`, `failed` or null. A failure (no photo found and the AI image failed) raises an `ai_image_failed` warning; any image saved on the article clears it.

### 10.5 Editor buttons

- **"Hitta fri bild"** ("Hitta en annan fri bild" when there is an image; `admin.superblogs.articles.find-image`, 20 a minute) searches the stored search words, else the title, and fills the image field and credit.
- **"Generera bild med AI"** ("Generera ny bild med AI" when there is an image; 6 a minute per user) returns an illustration. The request can take up to about a minute.
- Both fill the image field as if uploaded; nothing is stored until Save, so normal upload validation and replace/remove rules apply.
- A file the user picks clears the AI flag. Any other new image, or removing the image, clears the credit. Save accepts a credit only for a known service (`Media::PHOTO_SOURCES`) and http(s) addresses.

## 11. SEO and dates

- SEO is a platform responsibility. Laravel enforces the publication checks before manual or automatic publication. Generated metadata is reused, not duplicated in the editor.
- Each page has a canonical URL, one H1, a logical heading hierarchy, semantic HTML, alt text, structured data, Open Graph metadata and robots directives. Brand and product links are optional content, not publication requirements for SEO.
- **Long titles** are not blocked. `og:title` is cut to at most 70 characters at a word boundary with "…", and the JSON-LD `headline` to at most 110 (Google's limit). `<title>` and the H1 keep the full title.
- **robots.txt and sitemap:** each published magazine domain serves `/robots.txt` (allows all, names the sitemap) and `/sitemap.xml` (front page, fixed pages, every live article by `published_slug` with `lastmod` from `content_modified_at`, else `published_at`; at most 50,000 URLs). Unpublished magazines give 404 for both. The central host's `/robots.txt` disallows everything. There is no static `public/robots.txt`. Locally the sitemap is also at `/superblogs/{domain}/sitemap.xml`.
- **`published_at`** is the first-publication date. Withdrawal and republishing never clear or replace it.
- **`content_modified_at`** changes only when a changed public version is published: title, body or formatting, image, or public links (including customer link removal). Not on first publication, unchanged republishing, selection changes, slug-only edits, meta field or byline changes, or taking a magazine offline. Never use `updated_at` for this.
- Structured data exposes `datePublished` (first publication) and `dateModified` (content modified).

## 12. Roles and accounts

- **Admins:** any number, all with the same rights, no hierarchy. Manage staff approval and assignments, templates, RSS feeds and Automatik (interval, cap, automatic publishing), Grund, appearance, whole-magazine publishing, and settings.
- **Editors:** every other approved account. Only their explicitly assigned magazines (owner/creator `user_id` grants nothing). They may:
  - create, edit, publish and delete articles, and use the preview;
  - remove a departing customer's links;
  - see warnings and use "Meddela admin".
- Editors may not manage staff, templates, RSS feeds, Grund, appearance or whole-magazine publishing. Their sidebar has Översikt (all assigned magazines), Varningar and Kundlänkar; their builder steps are numbered 1–3 (Innehåll, Skriv artikel, Publicera), admins' 1–6.
- Approval applies to everyone; pending and rejected accounts cannot use the admin.
- **Personal** (admins): approve or reject accounts, assign magazines, promote editors and demote admins. Role changes keep the user row, Google identity, approval and assignments. Self-demotion and removing the last admin are blocked. The update rechecks access and state in a transaction and locks admin rows in a stable order.
- **Google sign-in:**
  - The first sign-in of a new Google identity creates a pending editor account directly and lands on the approval page. Google sign-in never grants admin and never approves.
  - An email that already has an account gets the mapping-required page. Existing accounts are linked only by an operator, using Google's stable subject ID, never by email. Mapping keeps approval, flags, IDs and assignments.
- **Provisioning admins:** `superblog:create-super-admin` (interactive) and `superblog:make-super-admin {email}`. No one-admin limit. `superblog:map-google-identity … --admin-account` confirms an already approved admin and grants nothing.
- **Password login** exists only in `local` and `testing` (other environments return 404); production uses Google only.

## 13. Customer links

### 13.1 Kundlänkar overview

- Sidebar entry "Kundlänkar" (`/admin/kundlankar`; the old `/admin/backlankar` redirects), for admins and editors, limited to the magazines they can manage (`App\Support\CustomerLinkOverview`).
- Counts saved customer links, drafts included: brand links and links in the text. A customer is a link host without a leading `www.`.
- Overview: totals (links, customers, magazines and articles with customer links), customers with their links, articles and magazines (most links first), and every magazine with its links and customers.
- Search: part of a domain filters the list; a full domain or URL that names a customer opens its page.
- Customer page (`?doman=kund.se`): appearances per magazine, each article with status, link texts, addresses and place (text or Källor), and the removal behind a confirmation dialog.

### 13.2 Removing a customer's links (`App\Services\BacklinkRemover`)

- Matching is by URL host with a leading `www.` ignored on both sides (`CustomerUrl::host()`); other subdomains such as `shop.kund.se` are different customers. Searched in saved ArticleLinks, body links and the published snapshot. There is no customer table.
- Every matching link in the text is unwrapped: the link goes, its text and sentence stay (formatting kept), in `blocks_v1` and `legacy_html`. Matching ArticleLinks are deleted.
- The article's publication state and selection do not change. The working copy and the snapshot are cleaned separately, so live links disappear at once without publishing other working changes. A changed public version updates `content_modified_at`.
- Unwrapping cannot fail, so cleanup never withdraws an article or raises a warning. Old `backlink_cleanup_failed` warnings still resolve when their article is published again.
- RSS items are never changed.
- Consequence: a published manual article stays live and updatable without customer links; a withdrawn or never-published one needs new links to go live.

## 14. Warnings

- Persistent records (`warnings` table, `App\Models\Warning`, `App\Services\WarningRecorder`), not flash messages.
- Each belongs to a magazine and points at its subject (`rss_source_id` or `article_id`, cascading on delete). At most one open warning per type and subject; a repeat updates the message, `last_occurred_at` and `occurrences`.
- **Severity:** `error` when content is blocked (e.g. a feed cannot be fetched), `warning` for article-level problems.

| Type | Raised when | Resolved when |
|---|---|---|
| RSS fetch | `RssFeedFetcher::fetch()` gets an `RssFeedFetchException` (manual or scheduled) | the next successful fetch |
| AI rewrite | an `Article` `updated` hook sees `ai_status` become `failed` (a queued retry keeps it open) | the article is rewritten (`ready`) or published |
| `ai_service_unavailable` | the provider refuses every request ([9.4](#94-provider-outages)) | the next successful provider response |
| `ai_image_failed` | the automatic image failed | any image is saved on the article |
| `publication_blocked` | Publicera skipped the article | the article is published or de-selected |

- Failure writes must go through model saves, not query-builder updates, so the hook runs.
- Admins can also mark a warning "Åtgärdad" (`resolved_by`, `resolved_at`). Editors cannot close warnings; "Meddela admin" (`reported_by`, `reported_at`) puts it first in the admin list. In-app only, no email.
- Sidebar "Varningar" (`/admin/varningar`) for admins and editors. The badge counts open warnings the user can see (admins: all; editors: assigned magazines plus service-wide), red if any is an error, else orange. Each warning links to the fix: Flöden (admins), the feed's items (editors), or the article editor.

## 15. Data model

### 15.1 Tables

- **Users:** ID, name, unique email, password hash (kept for local/testing), nullable unique Google subject, approval status, admin flag, timestamps. No generic role column.
- **Superblogs:** ID, creator reference, template, unique name (MySQL ignores letter case; the form check does the same on every database), nullable unique domain, description, settings, status (`draft`/`published`), Automatik settings (`rss_fetch_interval_minutes`, `rss_daily_limit`, `auto_publish_rss`), timestamps. No slug.
- **Templates:** ID, immutable `seed_key`, unique editable name, active state, timestamps. The key is never an admin input.
- **RSS sources:** see [8.1](#81-sources-and-items); plus `etag`, `last_modified`, `last_full_fetch_at`, `consecutive_failures`, `paused_at`.
- **RSS items:** see [8.1](#81-sources-and-items); plus `skipped_at`, `fetched_via`.
- **Articles:** magazine, nullable unique `rss_item_id`, title, `author_name`, working slug (unique per magazine), `published_slug`, `published_snapshot`, `content`, `content_format`, `source_type`, `page` (fixed pages only), `status`, selection flag, `meta_title`, `meta_description`, `image_search_query`, AI state ([9.1](#91-rewrite)), `ai_image_status`, `published_at`, `content_modified_at`, timestamps.
- **Article links:** article, type (`brand` or `product`), URL, anchor text. Optional; removable without deleting the article.
- **Media:** article (unique), path, filename, MIME type, alt text, `ai_generated`, photo credit fields, timestamps.
- **Warnings:** see [section 14](#14-warnings).

### 15.2 Relationships

```text
User        hasMany Superblogs (creator; grants no access) · belongsToMany Superblogs (editor assignments)
Superblog   belongsTo User (creator) · belongsToMany Users (editors) · belongsTo Template
            hasMany RSS Sources · hasMany Articles
RSS Source  belongsTo Superblog · hasMany RSS Items
RSS Item    belongsTo RSS Source · hasOne Article (at most one)
Article     belongsTo Superblog · belongsTo RSS Item (nullable) · hasMany Article Links · hasMany Media (one by index)
```

RSS sources belong directly to one magazine; do not add many-to-many without a demonstrated requirement.

### 15.3 Deletion rules

- Deleting an article keeps its RSS item and source. It may remove its media record and unreferenced file, never a file still referenced elsewhere.
- Deleting an RSS item or source keeps the article (content, selection, status, first-publication date, timeline position); `articles.rss_item_id` becomes null (`nullOnDelete`). The article stays an RSS article without a source record.
- Deleting a magazine deletes its articles, sources, items, links and media records, but leaves shared physical files.
- Deleting a user must never cascade-delete magazines; ownership is handled explicitly.

## 16. Data safety and testing

**Migrations and data**

- Prefer additive migrations and backfills that keep existing records. Back up production before destructive changes. Never run `migrate:fresh`, a reset or other wiping setup against real or shared data.
- Never guess template identity from editable names; map legacy rows explicitly by a verified stable reference before dropping identity fields.
- Keep first-publication dates through withdrawal and migration. Backfill the modified date without inventing precision.
- New templates reach existing databases through a data migration that writes the rows out and does nothing on a database without template rows, so a deploy needs no seeding step. A new database gets the catalog from `TemplateSeeder`, which matches by key, keeps existing edits and refuses to guess at rows without a key.
- Verify MySQL-specific constraints and migrations on MySQL 8.4; SQLite tests are not MySQL verification. Do not run seeders or migrations against a developer's database unless asked.

**Testing**

- PHPUnit feature tests on SQLite in memory, with Google OAuth and AI/photo providers mocked; no real API calls or secrets.
- Cover authorization, host resolution, selection/status/date filters, migrations and backfill retries, publication transactions, the deletion rules, RSS deduplication and job idempotency.
- Use focused existing tests, Pint, `git diff --check` and the Vite build as fits the change. Add tests when asked or when the risk calls for it; do not add or run unnecessary ones.
- Never claim MySQL, browser or production behaviour that was not actually exercised.

## 17. Open questions

- **Forge setup in practice:** the README's production steps have not been run on a real server yet. Still to settle there: how magazine domains and their certificates are added at scale (one certificate per domain or shared), and the S3 bucket and IAM user.
- Anything marked planned or open in the sections above.

Decided and no longer open: OpenAI is the current text provider (Anthropic and Gemini selectable); images use OpenAI by default (Gemini selectable); deployment is Laravel Forge on AWS; the central host is `www.pressverket.se`, configurable; the default template is `template-modern`; the "ansvarig utgivare" question is solved ([5.2](#52-footer-publisher-and-contact-jur-04)).

## 18. Decision log

Dated decisions, newest first. "Replaced" is the earlier rule.

| Date | Decision | Replaced |
|---|---|---|
| 15 Dec 2026 | Photo credit links the service name to the photo page, nofollow (Pexels' API terms) | Plain-text credit (10 Dec) |
| 15 Dec 2026 | Article images can live in a private S3 bucket (`ARTICLE_MEDIA_DRIVER=s3`); copy command for existing images | Local disk only |
| 15 Dec 2026 | Redis cache with database failover; public front page cached as HTML, cleared after commit on every content change and on deploy | Database cache, no page caching |
| 15 Dec 2026 | Magazine-styled 404; share links; "Läs också" with manual articles first and a placeholder image | Plain 404 everywhere |
| 14 Dec 2026 | Reader search, including sources and links; preview search | — |
| 14 Dec 2026 | Fixed pages Om oss, Kontakt, Integritetspolicy; Integritetspolicy footer-only | — |
| 14 Dec 2026 | Publisher and contact in every footer, not editable | — |
| 14 Dec 2026 | Editable meta title and description, written by AI | Meta description only from the first paragraph, no SEO field |
| 14 Dec 2026 | Källor shows source name and date; links in a new tab; sources in JSON-LD | Headline link only |
| 14 Dec 2026 | Feed hardening: User-Agent, ETag/Last-Modified (with a daily full read after review feedback), pause after 5 failures, test-fetch on add | — |
| 14 Dec 2026 | New magazines fetch every 30 minutes | New magazines started with fetching off |
| 14 Dec 2026 | Rewrite aims for about 450 words | — |
| 14 Dec 2026 | Short alt texts; no brands in AI image prompts | — |
| 11 Dec 2026 | Later templates reach existing databases through a data migration (first: Rutor, Äventyr, Inredning) | — |
| Dec 2026 | Several templates (five), `template-modern` stays default | — |
| 10 Dec 2026 | Royalty-free photos (Pexels, then Pixabay) before AI images; plain-text credit | AI images only |
| 10 Dec 2026 | Hämta nu defaults to 1 item | — |
| 10 Dec 2026 | Same-day skipped items import when the cap has room again | — |
| 9 Dec 2026 | Automatic publishing of RSS articles per magazine, on by default (supervisor feedback) | A person published every article |
| 9 Dec 2026 | Interval and daily cap per magazine; changing them triggers a fetch | One global setting and a cap per source |
| 9 Dec 2026 | Hämta nu may import skipped items | Skipped items stayed skipped (7 Dec) |
| 9 Dec 2026 | Default byline "Redaktionen på {magazine}"; feed author not shown | Feed author / empty byline |
| 9 Dec 2026 | Every link in the text is a customer link; several allowed | One product link plus a separate ordinary link |
| 9 Dec 2026 | Customer link removal unwraps links | Removed the whole sentence; withdrew articles it could not clean, with a warning |
| 9 Dec 2026 | "Kundlänkar" overview page | "Ta bort kundlänkar" |
| 9 Dec 2026 | Manual-only "Aktuellt just nu" ticker; ad slot placeholder in the preview | — |
| 8 Dec 2026 | No paywall, `is_locked` dropped; legacy template columns, magazine slug and `has_all_superblogs_access` dropped | — |
| 8 Dec 2026 | First Google sign-in creates a pending account directly | A confirmation page showing the Google ID |
| 8 Dec 2026 | robots.txt and sitemap per domain | Static `public/robots.txt` |
| 7 Dec 2026 | AI article images (illustrations); feed photos never used | — |
| 7 Dec 2026 | Scheduled RSS fetching with a daily cap; skipped items do not build a backlog | Manual fetching only |
| 7 Dec 2026 | Customer addresses compare by site (`www`, scheme, case, trailing slash ignored) | `www` counted as another host |
| 7 Dec 2026 | Updates of live articles are not checked for customer links | They were checked |
| 7 Dec 2026 | A mismatching image block is left out instead of a 404 | — |
| 7 Dec 2026 | Publicera records skipped articles as warnings | Listed in the status message |
| 4 Dec 2026 | Duplicera; manual articles need customer links to publish (links rule changed 9 Dec) | — |
| 3 Dec 2026 | Slugs always from the title | Typed slugs |
| 3 Dec 2026 | Central host `www.pressverket.se`, configurable; Forge on AWS | — |
| 3 Dec 2026 | `www` twin redirect; old `/superblogs/{slug}` URLs return 404; local `/superblogs/{domain}` routes | — |
| 3 Dec 2026 | Introduction at least 50 characters to publish; long titles not blocked | — |
| 26 Nov 2026 | Published snapshots; retry-safe AI state | — |
| 11 Nov 2026 | Articles survive RSS item/source deletion | — |
| 10 Nov 2026 | Architecture review decisions incorporated | — |

## 19. Implementation and verification notes

What was built, how, and where it was verified. Refresh when major work ships.

**Verification limits**

- Feature tests run on SQLite. MySQL 8.4 was used where noted below. No live AI, Pexels or Pixabay call, real DNS, Forge, production certificate or real S3 bucket has been tested.
- Redis: the front page cache was checked read-only against DDEV Redis 7.4 (first request rendered, the second served from Redis). S3: only that the disk builds with the S3 driver; the copy command is tested with fake disks.
- Not checked in a browser: the preview article pages, the AI and photo buttons, the editor's sticky toolbar and Avbryt, and the image request's production timeout (up to about a minute).
- Host routing was also checked with local DDEV requests with Host headers. Search was checked read-only against DDEV MySQL.

**Migrations of note**

- `2026_11_11_000001_preserve_articles_when_rss_items_are_deleted`: `articles.rss_item_id` → `nullOnDelete()`. Verified on SQLite and disposable MySQL 8.4.
- `2026_11_26_000001_add_published_article_snapshots`: adds `published_slug` and `published_snapshot`, backfilled only for articles that were published, selected and had a first-publication time, copying fields, links, image metadata, sources, URLs and dates without changing source records. `2026_11_26_000002_add_article_ai_processing_state`: retry-safe AI state, `not_required` for older and manual articles. Both ran on disposable MySQL 8.4 with a synthetic published RSS article; a rollback with snapshot data was refused and left everything intact.
- Template keys: the forward migration mapped the approved local rows (ID 3 → `template-modern`, ID 4 → `template-classic`) and fails on conflicting or other unkeyed rows. It and the unique-name migration were tested on SQLite, not on DDEV, staging or production; check each environment's rows before rollout.
- `2026_12_08_000001`–`000004` dropped `is_locked`, `has_all_superblogs_access`, the magazine slug and the template slug/description/layout/settings. The magazine-name migration refuses to run while two names differ only in letter case (names differing in punctuation, like "Teknikbyn" and "Teknikbyn!", are different). Rolling back restores the columns, not their values. Older snapshots may still contain `is_locked`; nothing reads it.
- `2026_12_11_000001_add_rutor_aventyr_inredning_templates` adds the three newer templates.
- The one-image index on `media.article_id` was tested on SQLite and applied to local DDEV MySQL 8.4.
- Dates were not backfilled: existing `published_at` values stay as stored and `content_modified_at` starts null for older rows.

**Other notes**

- The Classic template has its own article view, `templates.classic.article` (newspaper sheet, masthead linking to the front page); Modern uses `templates.news.article`. Existing `Superblog.template_id` links were not changed by the key migration. The "Nytt magasin" modal reads template descriptions from `config/templates.php`.
- Template management has no create or delete routes and ignores extra request fields.
- Promoting an admin locks only the target row; creating an account relies on the unique email, so there is no global admin lock. Role tests also ran on disposable MySQL 8.4; simultaneous multi-process contention was not exercised.
