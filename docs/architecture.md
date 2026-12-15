# Superblog Architecture Blueprint

## 1. Purpose and decision status

Superblog is one Laravel application that centrally manages multiple public content websites. Public sites are server-rendered with Blade, and the central application manages their content and settings.

This document is the source of truth for the intended architecture and product rules. A status of **planned** means the decision is intentional but the feature is not implemented. A **confirmed** rule is an agreed product or architecture decision. An **open** item has not been decided. A difference between the current code and a planned or confirmed rule is an implementation gap; it does not mean the rule was accidental or outdated.

Decisions confirmed during the architecture review on 10 November 2026 are incorporated below. Open items are listed in the relevant sections and in Section 15.

## 2. Technology and deployment shape

* Laravel 13
* PHP 8.5+
* Blade
* MySQL 8.4 for the application database
* Vite, Tailwind and vanilla JavaScript/Alpine where appropriate
* Git and GitHub Actions

React and Next.js are not part of V1. Public Superblogs remain server-rendered HTML; primary content must not depend on JavaScript to render.

The application is one centrally managed Laravel installation serving the admin application and multiple public domains. The admin and login routes are served on the central application host only. A Superblog's configured domain serves that Superblog's public pages, not the admin interface. The central host is primarily `www.pressverket.se` (decided 3 December 2026), but it must stay configurable rather than hard-coded, so it can be changed later without code changes.

Production runs MySQL. The automated test suite uses SQLite in memory, so SQLite tests do not prove MySQL-specific migration or locking behavior. Test schema changes against a disposable MySQL database before production deployment. Use forward migrations, back up production data before destructive data changes, and never use database-wiping setup commands against a real environment.

## 3. Core content and source rules

**RSS supplies source material. AI transforms it. Laravel validates it. MySQL preserves the source and application state. Templates render it.**

AI is a processing mechanism, never an article source type. Valid article source types are:

* `rss`
* `manual`

An RSS-derived article originates from an RSS item and can be traced through `Article → RSS Item → RSS Source → Original URL` while those source records exist. Each RSS item can create at most one article. A manual article has no RSS item. Deleting an RSS item or source may remove that traceability; preserving it is not required for now.

The original RSS item is an immutable first-seen snapshot while it exists. AI processing and staff edits change the article, never the original RSS record. Deleting an RSS item or source must preserve the linked article, but may detach it from the deleted source record. Do not introduce an `ai` source type or create RSS-derived articles without an RSS item.

## 4. Main product domains

### Superblogs and domains

A Superblog represents one public website and has a name, a selected template, site settings, publishing settings, RSS sources, articles, and one current public domain.

The request host/domain identifies the Superblog. There is no Superblog slug in public URLs. A published Superblog is resolved at the root of its exact configured domain. Article pages use `/articles/{article-slug}` on that domain. Only the currently configured domain works; changing the domain does not preserve the old domain as an alias or redirect. The one exception, confirmed on 3 December 2026, is the `www` twin: a request for `www.<domain>` when the saved domain is `<domain>` (or the reverse) redirects with 301 to the saved domain, keeping path and query, but only while that Superblog is published. Both names need DNS and an SSL certificate in Forge for the redirect to be reachable. The old `/superblogs/{slug}` public URLs return 404 in production (confirmed 3 December 2026, no redirect).

A domain may be empty while the Superblog is being created or edited. It is required before publishing and must have a valid domain format. DNS/hosting verification is not part of the initial publishing check. Until a domain is configured and points to the application, the editor's authenticated preview is the way to view the Superblog. In local development only (`APP_ENV=local`), `/superblogs/{domain}` on the central host (for example `/superblogs/dagensbudbarare.se`, with a saved leading `www.` left out) renders a Superblog's public pages, because real domains do not point to DDEV; links on those pages stay on these local URLs. The full domain is used instead of the slug because it is unique and names the real site (decided 3 December 2026); Superblogs without a domain are viewed through the admin preview. These routes are never registered in other environments.

Domain resolution must not make admin routes available on customer domains. Public requests must only render Superblogs whose site status is published. Unpublished Superblogs and their articles remain available in the authorized admin preview but return 404 on public domains.

Status: implemented. The central host comes from `config('app.central_host')` (`CENTRAL_HOST`, defaulting to the `APP_URL` host); its routes, including admin, login, Google sign-in and `/studio-mode`, are registered on that host only. Every other host is resolved by the public routes' `{superblog:domain}` binding (`Superblog::resolveRouteBinding()` → `App\Support\PublicSite::resolve()`), so `route('public.superblogs.show', $superblog)` produces the magazine's own domain. The central host and its `www` twin are rejected as a Superblog domain both when saving Grund and when publishing. Verified with SQLite feature tests and local DDEV requests with Host headers; not verified with real DNS, Forge or production certificates.

### Templates

Templates are a fixed code-backed catalog. Admins cannot create or delete templates. An admin may rename an existing template and change its active checkbox. The name is unique. Inactive templates are not offered to new Superblogs, but existing Superblogs keep their selected template and remain editable.

Several templates are allowed (decided December 2026). The catalog in `config/templates.php` has five, in the order of the "Nytt magasin" cards: `template-modern` (Modern magasin, views in `templates/news`), `template-classic` (Klassisk tidning, `templates/classic`), `template-rutor` (Rutor, `templates/rutor`), `template-aventyr` (Äventyr, `templates/aventyr`) and `template-inredning` (Inredning, `templates/inredning`). There are six themes in `App\Support\Theme::NAMES`: `bondebladet`, `techenspraket`, `budbararen`, `neutral`, `skog` and `papper`. Every theme can be picked for every template.

Each template has an immutable internal key that is not displayed or editable in the admin UI. Code uses this key to select the homepage view, article view, theme defaults, and seed record. The editable name must never identify implementation behavior.

The intended persisted template data is an internal key, unique name, active state, ID, and timestamps. Template presentation behavior belongs in the code registry. The old slug, description, generic public layout, and settings columns were dropped on 8 December 2026 (`2026_12_08_000004`); a template's description now lives in the registry. Existing rows must be explicitly mapped to keys; do not guess identity from editable names or slugs. Preserve inactive templates already assigned to existing Superblogs.

The template default remains code-controlled (`template-modern`, confirmed in December 2026 when Rutor, Äventyr and Inredning were added).

A Superblog's template is selected during creation and cannot be changed afterward. The editor displays the assigned template as read-only information. Updates may omit `template_id`; if a request includes it, it must match the existing assignment. This keeps existing assignments valid even after their template becomes inactive.

Each template supplies both its homepage and article-page view. Public article pages must match their Superblog's selected template. The template registry also supplies the default theme and the default template used for newly created Superblogs. The catalog/default remains code-controlled; the database name is an admin label.

Every template's footer, on the front page and the article page, shows the publisher and contact details (JUR-04) through the shared partial `templates.partials.publisher`. All magazines share one publisher, Våning 18 AB, set in `config/publisher.php`; the responsible editor is "Redaktionen på <magazine name>". A missing email or organisation number is left out rather than shown empty. Not editable in admin (decided 14 December 2026).

Every magazine has three fixed pages, `/om-oss`, `/kontakt` and `/integritetspolicy` (`App\Support\MagazinePages`, decided 14 December 2026). They are linked from the footer of every template, and Om oss and Kontakt also from the header ("Information" menu; Integritetspolicy is footer-only, decided 14 December 2026), listed in the sitemap, and render inside the template's article layout (`page_layout` in `config/templates.php`) through `templates.page`. Each page is an article: `articles.page` holds its slug (unique per magazine), `source_type` is `page`, and staff with article access edit and publish it in the ordinary article editor, opened from the "Sidor" list under Innehåll or the preview's edit link. The row is made from a code-controlled default text the first time the page is opened in the editor; until a version is published, the magazine shows that default text. Pages cannot be deleted or duplicated, have no byline or customer links (links on them are ordinary links), and skip the 50-character introduction rule. A global scope on `Article` (`Article::PAGES_SCOPE`) keeps pages out of every ordinary article query (front pages, Innehåll, Publicera, sitemap article list, counts, caps); `Superblog::magazinePages()` and `articlesAndPages()` include them, and `{article}` route bindings under a magazine find them so the editor, image and publish routes work. The public page and the preview of a published magazine show the published version; the preview of an offline magazine shows the saved version. The contact page always ends with the publisher details from `config/publisher.php`. The default privacy text says the site sets only necessary cookies and no statistics or tracking cookies; it must be revised if that changes (for example when ads arrive).

Every published magazine has a reader search at `/sok?q=…` (`App\Support\ArticleSearch`, `PublicSearchController`, decided 14 December 2026), linked as "Sök" at the end of the header's "Information" menu in every template. It searches only published articles and only their published snapshot (title, meta description, body text, and sources and links: the RSS item's headline and address, the brand link and the customer links with address and link text), never a later draft or the fixed pages. It also matches the RSS feed an article came from, by the feed's name or address (decided 14 December 2026). The builder's preview has its own search (`admin.superblogs.preview.search`, same access as the preview) that searches what the preview shows: the published snapshot on a published magazine, and on an offline magazine the saved working version of the articles selected for publication (links from the saved `article_links` rows); results open the preview's article page. A search needs at least 2 characters (at most 100, first 5 words); every word must appear, matching is case-insensitive substring LIKE, and articles whose title contains the whole search come first, then the newest; 10 per page with `?sida=N`. On MySQL the body is read as the article document's text values only (`$**.text`), so the document's structure never matches; SQLite (the tests) searches the whole stored body. There is no search index: every search scans the magazine's published articles, which is fine at today's sizes, and the route is throttled to 60 requests a minute. Result pages are `noindex, follow` and render inside the template's article layout through `templates.search`.

Under every template's article (decided 15 December 2026), after Källor: "Dela artikeln" links to Facebook, LinkedIn and X share pages and an e-post (`mailto:`) link, all with the article's public address, as plain links opening in a new tab, so no third-party script or cookie loads on the magazine; "Kopiera länk" copies the address and appears only where JavaScript and the clipboard are available. Below the article, "Läs också" (`ArticlePage::related()`) shows up to three other articles the same page would list (published version on a published magazine and its preview, the selected articles' saved version in an offline magazine's preview, linking inside the preview). Manual articles come first, newest first; RSS articles fill the places left, from the same RSS feed first as the closest thing to a topic until categories exist, then the newest. A manual article without an image shows the front page's chart placeholder (`x-infographic-placeholder`), so it always has a picture; an RSS article without one shows none.

A 404 on a published magazine's domain (or locally its `/superblogs/{domain}/…` path) renders in the magazine's own template and theme (`App\Support\MagazineNotFoundPage`, `templates.not-found`, decided 15 December 2026): its header and footer, a short message, the search form and a link to the front page, `noindex`. The central host, unknown domains and unpublished magazines keep the plain error page, so an unpublished magazine still looks like it does not exist. If rendering the magazine page fails, the plain page is shown.

### Articles

Articles are the final content shown on a Superblog. They may be RSS-derived or manual. Article selection for the website and actual article publication status are separate values:

* `is_selected_for_publication` is the desired inclusion choice saved in Innehåll.
* `status` (`draft` or `published`) records whether the article is currently published.
* `published_slug` and `published_snapshot` hold the exact article version and URL currently served publicly. Selection and content edits are pending until a person applies them through a publication action.

Saving selection never publishes or withdraws articles. “Spara urval” in Innehåll saves the current selection (both lists, including unsaved checks on other pages) and opens Publicera. Taking a whole Superblog offline changes the Superblog status only; it does not change article statuses, snapshots, or dates.

Public content includes articles with a published snapshot, published status, and valid first-publication timestamp, and only when their Superblog is published. The public timeline is one combined chronological feed, newest first, for manual and RSS articles. The “Mest lästa artiklar just nu” sidebar is a chronological list of published manual articles only. It is not a popularity ranking. It shows the five newest. The “Aktuellt just nu” ticker under the masthead also holds manual articles only, as titles: the same ones as “Mest lästa” while there are five or fewer, otherwise the next ten that do not fit there. It is left out of the live page while empty (decided 9 December 2026).

Manual articles have one optional image and are always published by an explicit editor action. Newly fetched RSS articles are rewritten by a background job, and AI creates or updates a draft. A successful rewrite becomes `ready` and selected; queued, processing, or failed articles remain unchecked and cannot be published. Since 9 December 2026 a magazine can let its RSS articles publish themselves (see Automatic publishing of RSS articles); otherwise, and always for manual articles, a person applies every publication change.

New manual articles retain their existing default selection behavior. Newly fetched RSS articles start unchecked while rewriting; only a successful rewrite selects them.

Public articles are always fully readable. The old `is_locked` flag was dropped on 8 December 2026. The public page must never offer the admin/staff login as a reader login.

Article slugs identify individual articles. Since 3 December 2026 staff no longer type a slug: it is always made from the title (`App\Support\ArticleSlug`), unique within the Superblog and also against other articles' live `published_slug`, with `-2`, `-3`… added on a clash. Changing the title changes the working slug on save; the new URL goes live with the next publication, and the old URL does not redirect and will return 404. This is an accepted SEO/link-stability trade-off.

### Article editing and presentation

Excerpts are removed for now. Search-engine metadata (decided 14 December 2026, replacing "generated only from the first paragraph, not an edited SEO field"): every article has an optional meta title (`articles.meta_title`, at most 70 characters) and meta description (`meta_description`, at most 160). The AI rewrite writes both (`meta_title` about 60 characters and `meta_description` 120–155, Swedish, only facts from the source); a missing or odd value never fails the rewrite. Staff can edit them under "Sökmotorer" in the editor, also on manual articles. An empty field falls back to the article title and to the introduction shortened to 160 characters. The meta title is used for `<title>` and `og:title`; the H1 and the JSON-LD headline stay the article title. Both are part of the published snapshot: changing them is an unpublished change, but not a reader-facing content change (`content_modified_at` stays), and versions published before they existed fall back. Duplicera copies them. The fixed pages (Om oss, Kontakt, Integritetspolicy) keep their own metadata and do not show the fields. RSS and manual article pages use the same article layout. The shared “Källor” box lists actual RSS sources and the brand website. Each source shows who published it (the RSS source's name, or the site's host name when the item or feed is gone), the original headline as a link, and the item's publication date when the feed gave one (decided 14 December 2026). The published snapshot still freezes only each source's headline and address; name and date are read from the immutable RSS item when the page renders, so existing snapshots keep their shape and show no unpublished changes. Every link in Källor, the brand link included, opens in a new tab with `rel="noopener"` (the brand link keeps `sponsored`). The article JSON-LD lists the sources under `isBasedOn` as `NewsArticle` items with headline, url, publisher and datePublished; the brand link is not a source and is left out. The visual editor has one link insertion control, “Infoga länk”: selected article text becomes the link text. Every link in the text is a customer (product/service) link, and an article may have several (decided 9 December 2026; before that there was one product link and a separate ordinary link). Only `http`/`https` addresses can be inserted. On every save the server reads the links from the saved text and keeps one `product` ArticleLink per distinct address and link text; links in the text render as sponsored and do not appear in the Källor box. Do not add repeated generic link sentences to every new article.

The editor should feel like a document editor, not Markdown or a full-featured rich-text suite. Its essential controls are headings, bold, italic, links, text size and ordered/unordered lists. It does not need tables, embeds, color, or font controls. Article bodies use versioned JSON documents in the existing `articles.content` LONGTEXT column, identified by `content_format` (`legacy_html` or `blocks_v1`). Structured inline runs store plain text, approved formatting marks and safe links; browser-supplied HTML is not authoritative. Renderers escape text and emit only approved semantic HTML. Existing HTML remains readable as `legacy_html` until safely converted. The article title supplies the page's only H1; the body starts with exactly one introduction paragraph, and an H3 requires a preceding H2. Stable UUIDs identify blocks and list items for future targeted AI edits. Brand and product/service backlinks remain separate ArticleLink records; brand links render in Källor, while product/service links render inline in selected article text. Manual article images are handled separately from the text editor.

Only the current article version is stored. For RSS articles, the original first-seen RSS item remains available separately; there is no general article revision-history system in V1.


Duplicating (decided 4 December 2026): `Duplicera` in the article editor copies the saved working version into a new manual draft in the same magazine and opens it. Copied: title with " (kopia)", body, byline, image (as a new file and Media row, with the body's image block repointed), and the brand and product links. Not copied: publication state, dates, published slug, and live snapshot. An RSS article can be duplicated too; the copy is a manual article without the RSS item, so it has no Källor source link and the RSS item keeps exactly one article.

Manual articles require customer links before publication (decided 4 December 2026, changed 9 December 2026): a brand link with URL and link text (shown under Källor), and at least one link in the article text. Drafts can be saved without them. The check runs on every path that takes an article live (`Spara och publicera`, single publish, Innehåll batch publication); in batch publication a failing article is skipped and reported. An article that is already published is not checked when its update is published (changed 7 December 2026; before that, updates of live articles were checked too), so it stays live and can be updated after its customer links are removed, until someone withdraws it. A withdrawn article must have both links again to go live. RSS articles are not affected. Customer web addresses compare by site, not spelling (decided 7 December 2026, `App\Support\CustomerUrl`): `http`/`https`, a leading `www.`, host letter case, a trailing `/` and a `#fragment` do not matter, while path and query do. This applies to the publication check and to recognising the brand/product links in the text (`rel="sponsored"`). The brand link fields and the editor's link panel accept `kund.se` or `www.kund.se` without `https://` and save it with `https://`. Consequence: after a customer's links are removed, a published manual article stays live and can still be updated; only a withdrawn or never-published one needs new customer links to go live.
Status: the inline visual editor, structured `blocks_v1` creation/editing, separate backlink editing, safe legacy conversion/fallback, structured public rendering, and one-image article media workflow are implemented. New manual articles use `blocks_v1`. Existing RSS-created and legacy articles remain `legacy_html` until a supported edit converts them; unsupported legacy structure remains safely editable in legacy mode. New RSS articles use the AI rewrite workflow below, and AI article images are described there too; bulk legacy conversion is not implemented.

### RSS and AI processing

The manual RSS fetch action (`Hämta nu`) lets an editor choose how many items to import for that request (default 1 since 10 December 2026, allowed 1–500), newest first. Since 9 December 2026 it takes both new items and items an earlier scheduled fetch skipped over the daily cap; items that already became articles do not consume the requested quantity.

Scheduled fetching (implemented 7 December 2026; per magazine since 9 December 2026):

* Each magazine has its own interval, set by admins under Automatik in the Flöden tab (`superblogs.rss_fetch_interval_minutes`): `Av` or presets from 15 minutes to 24 hours, or a custom 15–1440 minutes. A magazine created in admin starts at 30 minutes (`Superblog::DEFAULT_RSS_FETCH_INTERVAL_MINUTES`, decided 14 December 2026; before that it started off, because every new item spends AI credits); the daily cap of 5 limits that cost. Existing magazines kept their setting. Saving a changed interval or cap (`Spara inställningar`) clears the magazine's sources' `last_scheduled_fetch_at`, so they are fetched on the next scheduler minute within what is left of today's cap (decided 9 December 2026); changing only the publishing switch does not. The global setting under Administration → Inställningar was removed on 9 December 2026; the migration copied its values to the existing magazines, and the old `app_settings` rows are no longer read.
* Feed hardening (decided 14 December 2026, `RssFeedFetcher`):
  * Every request sends the User-Agent `SuperblogRSS/1.0 (+APP_URL)`.
  * A scheduled fetch sends back the feed's last `ETag` and `Last-Modified` (`rss_sources.etag`, `last_modified`) and treats a `304` as a success with nothing new. `Hämta nu` always reads the whole feed, because it can take posts skipped earlier. A scheduled fetch asks only within 24 hours of the last full read (`rss_sources.last_full_fetch_at`), so a server that answers 304 although the feed changed is still read at least once a day (decided 14 December 2026, review feedback). Changing the interval or cap, a feed's address, or deleting one or all of its RSS items clears the validators.
  * Failed fetches in a row are counted (`consecutive_failures`, manual and scheduled alike; a success resets it). The fifth pauses the feed: it becomes inactive with `paused_at` set, the RSS warning says so, and Flöden shows "Pausad efter 5 misslyckade hämtningar i rad". Switching it on again resets the count; nothing turns it back on automatically.
  * Adding a feed, or changing its address, test-fetches and parses it without saving anything. A feed that fails is refused in the form with the fetch's own message; a working one reports how many posts it holds.
* The scheduler runs `rss:fetch-due` every minute (`routes/console.php`, `withoutOverlapping`, `onOneServer`). It claims each active source whose last scheduled attempt (`rss_sources.last_scheduled_fetch_at`) is at least its magazine's interval old (magazines with the interval off are skipped), then queues one `FetchRssSource` job per source. A failed feed waits for the next interval (one try) and raises the usual RSS warning. All active sources are fetched, also for magazines that are not published yet.
* Each magazine has one daily cap (`superblogs.rss_daily_limit`, 1–500, default 5; set next to the interval under Automatik). It limits scheduled imports for all of the magazine's feeds together per Europe/Stockholm calendar day (decided 9 December 2026; before that one global cap counted per source). A scheduled fetch takes the newest new items first (by publication date; undated items last). New items over the remaining cap are saved as skipped (`rss_items.skipped_at`): the snapshot is kept, no article is created and nothing is sent to AI, and a later scheduled fetch imports them only on the same Europe/Stockholm day, when the cap has room again, for example after an admin raised it (newest first, counting toward the cap; decided 10 December 2026). Posts skipped on an earlier day stay skipped for scheduled fetching, so no backlog builds up (decided 7 December 2026); `Hämta nu` can take them since 9 December 2026. The items list marks them `Överhoppad (dagsgräns)`, and an editor can still create an article from one by hand.
* A scheduled fetch never touches existing items, so an article an editor deleted is not recreated. The manual `Hämta nu` keeps its own 1–500 quantity, neither follows nor counts toward the daily cap (decided 7 December 2026), and, unlike scheduled fetches, may import skipped items: it clears `skipped_at` and records `fetched_via = manual` (decided 9 December 2026, replacing the 7 December rule that skipped items stay skipped). `rss_items.fetched_via` records `manual` or `scheduled` (null for older items).
* Production needs Laravel's scheduler cron (`php artisan schedule:run` every minute) as well as the queue worker. DDEV runs `php artisan schedule:work` as a second web daemon for local development.

When a fetch discovers a new RSS item, it saves the immutable source snapshot and creates one unchecked RSS Article, then queues rewriting after the transaction commits. Re-fetching skips existing articles and never resets their selection or queues duplicate rewrites. The database queue is configured by default. DDEV supervises a local queue worker in the web container; production queue workers remain the responsibility of the deployment environment. Manual articles are never queued for AI.

Rewrite length (decided 14 December 2026): the shared prompt asks for at least about 450 words (one A4 page), more when the source has more, and 3–5 H2 sections with at least two paragraphs each when the source supports it. The length must come only from explaining the source's own facts; the rule that the AI uses only facts from the source is unchanged, so a short source still gives a shorter article. Length is not validated, and a short rewrite does not fail or get marked.

The provider is selected by `ARTICLE_REWRITE_PROVIDER` (`openai`, `anthropic`, or `gemini`). Each adapter implements `ArticleRewriteProvider` and translates the same shared prompt/schema to its provider API; `ArticleRewriteService`, the queue job, output validation, and document format remain provider-neutral. Provider credentials, models, and timeouts are configured separately with `OPENAI_API_KEY` / `OPENAI_ARTICLE_MODEL` / `OPENAI_ARTICLE_TIMEOUT`, `ANTHROPIC_API_KEY` / `ANTHROPIC_ARTICLE_MODEL` / `ANTHROPIC_ARTICLE_TIMEOUT`, and `GEMINI_API_KEY` / `GEMINI_ARTICLE_MODEL` / `GEMINI_ARTICLE_TIMEOUT`. Keep credentials in ignored local environment files or deployment secrets, never source control. Switch providers by changing only `ARTICLE_REWRITE_PROVIDER` after configuring that provider's credentials and model. Restart long-running queue workers after configuration changes so they load the new provider settings. Add a future provider by implementing `ArticleRewriteProvider` and registering it in `AppServiceProvider`; do not change the rewrite workflow or shared prompt/document contract.

The rewrite job timeout is 75 seconds. The selected provider's timeout must be positive and shorter than 75 seconds; the active queue connection's configured `retry_after` must be greater than 75 seconds. Startup validation rejects invalid provider, timeout, or retry settings with an error naming the relevant environment variable. Defaults remain 45 seconds for provider requests, 75 seconds for the job, and 90 seconds for the database queue. Queue drivers without a Laravel `retry_after` setting must configure their visibility/retry lease longer than the job timeout in their own infrastructure.

`ai_status` is `not_required`, `queued`, `processing`, `ready`, or `failed`. Only newly created RSS-derived articles enter the queue. Successful output is validated and stored as `blocks_v1`, then marked ready and checked. Failures leave the original RSS snapshot unchanged and the article unchecked; a safe error appears in Innehåll and an authorized editor can retry failed work. Jobs use a per-article token, row locks, and a content fingerprint so stale work cannot overwrite concurrent editor changes. Jobs never publish. Publication rejects RSS articles unless their status is `ready` or legacy-compatible `not_required`.

Status: manual RSS fetching with a per-request item limit, new-item rewriting through OpenAI Responses, Anthropic Messages, or Gemini generateContent adapters, shared output normalization, retry state, and human-controlled publication are implemented. The Innehåll list shows `Publicerad` in preference to the AI-ready label for published articles. Provider tests use mocked HTTP responses; no live API call or credential was used in verification. Scheduled fetching with a shared daily cap per source is implemented (see above). AI images are implemented (see below); AI-driven publishing is not. Feed fetch failures and failed rewrites are recorded as warnings (see Warnings).

### AI article images

Decided 7 December 2026:

* Every AI image is a generated editorial illustration: not photorealistic, no text or logos, no real or identifiable people, and no depiction of a specific real event as if documented. The prompt uses only the article's title and introduction, treated as untrusted subject matter.
* Feed photos from RSS items are never copied or republished, because they usually belong to the original publisher.
* An RSS article gets an illustration automatically after a successful rewrite, if it has no image. `GenerateArticleImage` is a separate job. Until it finishes, the article shows "Hämtar bild…" in Innehåll and cannot be selected or published (`Article::aiPipelineStatus()` returns `image`), so a quick publish never leaves it without its image. A failed image, or an image the editor adds, ends the wait. The job never replaces an image and skips the article if anyone changed it after the job was queued (working fingerprint). It inserts the image block right after the introduction. `articles.ai_image_status` is `queued`, `processing`, `failed`, or null; a failure raises an `ai_image_failed` warning, and any image saved on the article clears it.
* Every article (manual or RSS, new or saved) has "Generera bild med AI" in the editor. The endpoint (throttled to 6 a minute per user) returns the image to the browser, which fills the image field as if it were uploaded; nothing is stored until the editor saves, so the normal upload validation and replace/remove rules apply. A file the user picks clears the AI flag.
* The illustration prompt bans brands (decided 14 December 2026): no brand, trademark, company or product name and no recognizable branded product, packaging or design, even if the article names one; a generic, unbranded version is shown instead. This comes on top of no text, logos or watermarks and no identifiable people.
* `media.ai_generated` marks generated images. It is part of the published snapshot, and public article pages show "AI-genererad bild" in the image caption.
* The provider is selected by `ARTICLE_IMAGE_PROVIDER` (`openai` default, or `gemini`), with `OPENAI_IMAGE_MODEL` (default `gpt-image-2`), `OPENAI_IMAGE_QUALITY` (default `medium`), `OPENAI_IMAGE_TIMEOUT`, `GEMINI_IMAGE_MODEL` and `GEMINI_IMAGE_TIMEOUT` (55 seconds by default). They use the same API keys as the text rewrite. Images are re-encoded to JPEG at most 1600 px wide, with alt text "AI-genererad illustration: {title}".

Status: implemented and covered by feature tests with faked provider responses. No live image API call, browser check, or production timeout check (the editor request can take up to about a minute) has been done.

Royalty-free photos first (decided 10 December 2026, supervisor feedback):

* The automatic image for an RSS article is a royalty-free photo when one is found, and the AI illustration above only otherwise. `GenerateArticleImage` asks `App\Services\StockPhotoService`, which searches Pexels first, then Pixabay (`PEXELS_API_KEY`, `PIXABAY_API_KEY`; a service without a key is skipped, so without keys nothing changes). The first photo that downloads from the service's own host (`pexels.com`, `pixabay.com`, https only, at most 20 MB) and decodes wins; it is re-encoded to JPEG like every other image. The whole search has a 15-second budget (`STOCK_PHOTO_TIMEOUT`, 8 seconds per request), so the 75-second job still has time for the AI fallback.
* The search words are `articles.image_search_query`: 2–4 English words the AI rewrite returns as `image_keywords` (objects, places, activities or a mood; never people, brands, organizations or events), searched with an English locale. Without them the Swedish title is searched with a Swedish locale.
* Alt texts are short (decided 14 December 2026, `ArticleImageService::shortAltText`, at most 12 words): a Pexels photo uses its own description, a Pixabay photo (which has only a tag list) its first three different tags, a photo without either the article title, and an AI illustration "AI-genererad illustration: {title}". Staff can still write their own in the editor. Images saved before this keep their alt text.
* A found photo is not AI-generated (`media.ai_generated` false). `media.source_name` (`Pexels` or `Pixabay`), `source_url`, `credit_name` and `credit_url` keep its credit; they are part of the published snapshot and copied by Duplicera. Public article pages show "Foto: Pexels" or "Foto: Pixabay" under the photo as plain text without links (`App\Support\PhotoCredit`, decided 10 December 2026); the photographer and addresses stay stored but are not shown. Feed photos are still never used.
* The editor has "Hitta fri bild" next to "Generera bild med AI" (`admin.superblogs.articles.find-image`, throttled to 20 a minute). It searches the article's stored search words, or else its title, and fills the image field and its credit like the AI button; nothing is stored until Save. Any other new image, or removing the image, clears the credit. The save request accepts a credit only for a known service and http(s) addresses.
* Innehåll shows "Hämtar bild…" while the automatic image is pending. Without a found photo and with a failed AI image, the existing failure and warning apply.

Status: implemented and covered by feature tests with faked Pexels, Pixabay and OpenAI responses. No live Pexels or Pixabay call or browser check has been done.

### SEO and publication dates

SEO is a platform responsibility. Laravel must enforce required SEO/content validation before either manual or automatic publication; failed required checks block that article until corrected. In a batch publish action, validate each selected draft independently: keep invalid articles as drafts and report each title and reason while applying other valid article transitions. Automatically generated metadata should be reused rather than duplicated in the article editor.

The platform should provide a canonical URL, one H1, a logical heading hierarchy, semantic HTML, appropriate image alt text, structured data, Open Graph metadata, robots directives, sitemap, and `robots.txt` as applicable. Article title is the page H1. The meta title and description come from the article's search-engine fields, else from the title and the first paragraph (see the article rules above). Brand/product/service links are useful optional content, not universal publication requirements.

`published_at` means the first-publication date. Withdrawal and republishing do not clear or replace it. A separate reader-facing `content_modified_at` timestamp changes only when a changed public version is applied (title, body/formatting, image, or public-facing links). First publication, unchanged republishing, selection changes, and taking a whole Superblog offline do not update it. Future changes to public-facing ArticleLink records must also update it. Do not use the generic technical `updated_at` as this value if selection or internal status changes can touch it. Expose the first publication date as `datePublished` and the content-modified date as `dateModified` in appropriate HTML/structured data.

Status: automatic SEO metadata and separate first-publication/content-modified date behavior are implemented in part. Publication currently blocks on: an RSS article whose AI rewrite is not ready; a `blocks_v1` document that cannot be read or references an image that is not the article's; legacy HTML without readable text or with an invalid structure; and an introduction shorter than 50 characters (decided 3 December 2026), because the introduction is also the meta description and card teaser. Saving already requires a title, a non-empty introduction, H2 before H3, and alt text (or "decorative") for an image. The same checks apply to first publication, to updates of published articles (the live version stays until the edit passes), and to "Spara och publicera"; Publicera skips each failing article and lists its title and reason.

Since 8 December 2026 each published Superblog domain serves `/robots.txt` (allows all and names the sitemap) and `/sitemap.xml` (the homepage plus every live article by its `published_slug`, with `lastmod` from `content_modified_at`, else `published_at`; at most 50,000 URLs). Drafts give 404 for both, like their pages. The central admin host's `/robots.txt` disallows everything. The static `public/robots.txt` was removed so Laravel answers per host. Locally the sitemap is also at `/superblogs/{domain}/sitemap.xml`.

Long titles are not blocked (decided 3 December 2026). Instead the article page shortens `og:title` to at most 70 characters at a word boundary with "…", so social cards are not cut mid-word, and the JSON-LD `headline` to at most 110 characters (Google's limit). The `<title>` element and the H1 keep the full title. A minimum body length and a required article image were offered as blocking checks and not chosen.

### Roles and permissions

There may be multiple admin accounts, and all admins have the same privileges. Other approved staff are editors. The application must allow an operator to explicitly provision additional admins; it must not enforce a one-admin limit. Google email matching and automatic account creation must never grant admin access.

An editor can only access explicitly assigned Superblogs. Ownership/creator `user_id` does not grant access. The old `has_all_superblogs_access` flag was dropped on 8 December 2026 without a review of its values, since it no longer granted access.

Editors may:

* Create, edit, publish, and delete articles in assigned Superblogs.
* Remove a departing customer's backlinks.
* See warnings and inform an admin, who resolves them.

Editors may not manage staff, templates, RSS sources, Superblog Grund settings, or appearance.

Admins manage the central application, staff approval/assignments, templates, RSS settings including each magazine's Automatik (fetch interval, daily cap and automatic publishing), and site settings. Approval applies to admins as well; pending and rejected accounts cannot use admin functionality. Admins share these privileges rather than forming a hierarchy among themselves.

New Google identities may create only ordinary pending staff accounts. Since 8 December 2026 the first Google sign-in creates that pending account directly, without a confirmation page or showing the Google ID; the user lands on the approval-waiting page and an admin approves them under Personal. An email that already has an account still gets the mapping-required page. Existing accounts are associated by an operator-controlled mapping using Google's stable subject identifier, never silently by email. Existing approval, flags, user IDs, and Superblog assignments are preserved when an identity is mapped.

### Customer link overview

The sidebar entry `Kundlänkar` (`/admin/kundlankar`, renamed from `Ta bort kundlänkar` on 9 December 2026; the old `/admin/backlankar` redirects) is one page for admins and editors, limited to the magazines they can manage (`App\Support\CustomerLinkOverview`). It counts saved customer links: brand links under Källor and the links in the text, drafts included. A customer is a link host without a leading `www.`, the same rule as removal.

* Overview: totals (links, customers, magazines and articles with customer links), a customer list with links, articles and magazines per customer (most links first), and every magazine with its total links and number of customers.
* Search: part of a domain filters the customer list; a full domain or URL that names a customer opens the customer's page.
* Customer page (`?doman=kund.se`): how many times the customer appears per magazine, each article with its status, link texts, addresses and place (in the text or Källor), and at the end the removal below, behind a confirmation dialog.

### Customer backlink removal

When a customer leaves, the application searches stored article links and links in article body content by URL host. `kund.se` and `www.kund.se` are the same customer (changed 7 December 2026; before that `www` counted as another host); other subdomains such as `shop.kund.se` are different hosts. There is no customer table in V1.

Remove matching customer links, not the article and not its text: every matching link is unwrapped, so the link disappears and its text and sentence stay (decided 9 December 2026; before that, the whole sentence around a product link was removed, and an article whose sentence could not be removed safely was withdrawn with a warning). The article's publication state and selection are left unchanged.

Implementation (`App\Services\BacklinkRemover`, the removal on the customer's page in `Kundlänkar`):

* Admins and editors open the customer's page in Kundlänkar (from the list, or by searching for a bare host or a URL; the host is lowercased) and see the affected articles in the magazines they can manage before confirming. Editors only reach their assigned magazines.
* Matching is by URL host, with a leading `www.` ignored on both sides (`App\Support\CustomerUrl::host()`), in saved ArticleLinks, in body links, and in the frozen public snapshot.
* Every matching link in the text is unwrapped and keeps its text, in `blocks_v1` and in `legacy_html` (formatting inside and around the link stays). Matching saved ArticleLinks are deleted.
* The working copy and the published snapshot are cleaned separately, so live links disappear immediately without publishing unrelated working changes. A changed public version of a published article updates `content_modified_at`.
* Unwrapping cannot fail, so cleanup never withdraws an article or raises a warning. `backlink_cleanup_failed` warnings from before 9 December 2026 still resolve when their article is published again.
* RSS source items are never changed.

Status: implemented. Tests run on SQLite.

### Warnings

Warnings are persistent application records, not just one-off flash messages. Admins and editors can see them; editors can inform an admin but cannot resolve them. Admins resolve the underlying problem. Examples include an RSS connection failure or an AI rewrite/image failure. Avoid duplicate active warnings for the same underlying issue where practical.

Implementation (`warnings` table, `App\Models\Warning`, `App\Services\WarningRecorder`):

* Each warning belongs to a magazine and points at its subject (`rss_source_id` or `article_id`; both cascade on delete). There is at most one open warning per type and subject; a repeat updates the message, `last_occurred_at`, and `occurrences`.
* Severity: `error` when something blocks content (an RSS feed cannot be fetched), `warning` for article-level problems (one AI rewrite failed).
* RSS: `RssFeedFetcher::fetch()` raises the warning on any `RssFeedFetchException` and resolves it after a successful fetch, so manual and future scheduled fetches behave the same.
* AI: an `Article` `updated` hook raises the warning when `ai_status` becomes `failed` and resolves it when the article is rewritten (`ready`) or published. A queued retry keeps it open. Failure writes must go through model saves, not query-builder updates, so the hook runs.
* AI service: when a provider refuses every request (HTTP 401/403/429, a rejected or missing API key, or quota/rate limit reached), the adapters throw `ArticleRewriteServiceUnavailableException`. After the job's last retry, `RewriteRssArticle::failed()` raises one service-wide `error` warning (`ai_service_unavailable`, no magazine, shown to admins and editors; editors can only use `Meddela admin`) instead of one warning per article. While it is open, per-article AI warnings are not created; the affected articles still show as failed in Innehåll with retry. The next successful provider response resolves it.
* Resolution is automatic when the problem is gone; admins can also mark a warning `Åtgärdad` (`resolved_by`, `resolved_at`). Editors cannot close warnings; they use `Meddela admin` (`reported_by`, `reported_at`), which places the warning first in the admin list. Reporting is in-app only, with no email.
* The sidebar entry `Varningar` (`/admin/varningar`) is shown to admins and editors. Its badge counts open warnings the user can see (admins: all; editors: assigned magazines plus service-wide warnings): red when any open warning is an error, otherwise orange. Each warning links to where it is fixed: the Flöden tab (admins) or the feed's items (editors), or the article editor.

Status: implemented for RSS fetch failures, failed AI rewrites and a blocked AI service (backlink cleanup no longer raises warnings since 9 December 2026). Failed automatic AI images raise `ai_image_failed` warnings through the same recorder. When Publicera skips a selected article that fails a publication check, the reason is recorded as a `publication_blocked` warning for that article instead of being listed in the status message, which only says how many were skipped and points to Varningar (decided 7 December 2026). The warning closes when the article is published or deselected.

### Reader access and paywalls

There is no paywall and none is planned (decided 8 December 2026). A paywall would not help SEO, and one that leaves text out of the page would hurt it, so every public article is fully readable. There is no reader login; the admin/staff Google sign-in flow must never be presented as reader login or used to hide public article content.

Status: the unused `is_locked` flag was removed from the code, the published snapshot and the database on 8 December 2026. Older published snapshots may still hold an `is_locked` key; nothing reads it.

## 5. Data model and relationships

### Users

The current identity/access model uses an ID, name, unique email, password hash retained for local/testing support, nullable unique Google subject, approval status, admin privilege flag, and timestamps. A separate generic role column is not required for the current admin/editor rules. Pending and rejected accounts remain blocked from admin features. Admin accounts are not limited to one.

### Superblogs

Target fields include ID, creator/owner reference, template key/reference, name, unique nullable current domain, description, settings, published/draft status, and timestamps. The Superblog slug was dropped on 8 December 2026; a unique index on `name` now keeps names unique (MySQL ignores letter case, and the form check does the same on every database). A domain is required at publishing time, not at draft creation.

### Templates

Target fields: ID, immutable internal template key, unique editable name, active state, and timestamps. The key is used by code, seeders and template data migrations; it is never an admin input. A new database gets its templates from `TemplateSeeder`. An existing database gets each later template from a data migration that writes the row out and skips a database without template rows, so a deploy needs no separate seeding step (decided 11 December 2026, first used for Rutor, Äventyr and Inredning in `2026_12_11_000001`). The active state controls whether a template is offered for new Superblogs. Existing Superblogs retain inactive templates.

### RSS sources and items

An RSS source belongs directly to one Superblog. A source has a name, URL, active state, last-fetched timestamp, last scheduled-fetch attempt, and timestamps. The scheduled-fetch interval, the daily cap and automatic publishing are magazine settings (`superblogs.rss_fetch_interval_minutes`, `rss_daily_limit`, `auto_publish_rss`), not per source.

An RSS item belongs to one source and stores its original identifiers, title, URL, author, publication date, original content/summary, content hash, and timestamps. The first-seen snapshot is not overwritten by later fetches or AI processing.

### Articles

An article belongs to one Superblog and has at most one RSS item (nullable for manual articles). A unique database constraint on `rss_item_id` protects the one-article-per-RSS-item rule while allowing multiple nulls for manual articles. Article data includes title, optional `author_name` byline, a per-Superblog unique working slug, `published_slug`, `published_snapshot`, content and its `content_format` (`legacy_html` or `blocks_v1`), source type (`rss` or `manual`), status (`draft` or `published`), selection flag, AI processing state, first publication timestamp, reader-facing content-modified timestamp, and timestamps. The AI state fields are `ai_status`, `ai_error`, `ai_attempts`, `ai_job_token`, and `ai_processing_started_at`; existing/manual articles default to `not_required`. Since 9 December 2026 the default byline is the magazine's editorial team, “Redaktionen på {magazine name}” (`Superblog::editorialByline()`): new manual articles start with it (still editable, and an emptied byline is saved as it), and public pages and homepage cards show it for every article without its own `author_name`, RSS articles included. The original feed author is no longer shown. It follows the magazine's current name. Bylines saved before that date are unchanged. The byline appears above “Skapad” and, when applicable, “Senast ändrad”. The byline is metadata, not a content block, and changing it does not change `content_modified_at`.

### Article links and media

Article links belong to one article and contain type, URL, and anchor text. Brand/product/service links are optional and can be removed without deleting an article.

Media belongs to an article and stores a path, filename, MIME type, alt text, an `ai_generated` flag, and timestamps. An article may have one optional image, enforced by a unique index on `media.article_id`; an image block references its Media row, while its caption belongs to the structured document. Manual image uploads use the private fixed `article_media` disk, accept JPEG/PNG/WebP up to 5 MB, and require descriptive alt text unless marked decorative. Admin images are served only to users who can manage that Superblog; public images require the Superblog and article to be published, selected, and to have a publication date. The one-image index migration was tested with SQLite and applied to local DDEV MySQL 8.4. Article deletion may remove its media record and unreferenced physical file, but must not delete a file still referenced elsewhere.

### Relationship summary

```text
User
  hasMany Superblogs (creator/owner reference; does not grant access)
  belongsToMany Superblogs (explicit editor assignments)

Superblog
  belongsTo User (creator/owner reference)
  belongsToMany Users (assigned editors)
  belongsTo Template (immutable template key identifies implementation)
  hasMany RSS Sources
  hasMany Articles

RSS Source
  belongsTo Superblog
  hasMany RSS Items

RSS Item
  belongsTo RSS Source
  hasOne Article (at most one)

Article
  belongsTo Superblog
  belongsTo RSS Item (nullable)
  hasMany Article Links
  hasMany Media
```

For V1, RSS sources belong directly to a Superblog; do not add a many-to-many RSS relationship without a demonstrated requirement.

Deleting an article preserves its RSS item and source. Deleting an RSS item or its RSS source must preserve any linked article, including its content, selection, publication status, first-publication date, and position/order in the timeline. The nullable `articles.rss_item_id` may be set to null when its RSS item is deleted; the article remains an RSS-derived article, but its source record is no longer available. Deleting a Superblog deletes its dependent articles, sources, items, links, and media records, while leaving shared physical media files intact. User ownership/assignments must not make deleting a user cascade-delete Superblogs accidentally; ownership must be handled explicitly.

## 6. Core content flows

### Automated RSS content

```text
Manual fetch action, or scheduled fetch within the daily cap (over-cap items saved as skipped)
    ↓
Fetch source and deduplicate items
    ↓
Preserve immutable RSS Item snapshot
    ↓
Create one unchecked draft and queue AI rewrite after commit
    ↓
Rewrite with the configured provider and validate blocks_v1
    ├── failure → failed, unchecked draft; show safe error and allow retry
    └── success → ready, checked draft; an AI image follows when it has none
          ↓
Magazine publishes automatically (on by default) once the image is in and the checks pass,
otherwise a human applies publication changes
```

AI cannot invent unrelated articles, source facts, or citations. The prompt and output schema reduce this risk but cannot guarantee factual accuracy. Preserve original feed content even when a rewrite is generated. The AI never decides to publish: automatic publishing is the magazine's own setting, and editors can review, edit or withdraw an automatically published article afterwards.

### Automatic publishing of RSS articles

Decided 9 December 2026 (supervisor feedback), replacing the rule that a person publishes every article:

* Each magazine has `Publicera RSS-artiklar automatiskt` under Automatik in Flöden (`superblogs.auto_publish_rss`), on by default for new and existing magazines. Admins change it.
* With it on, an RSS article publishes itself when its rewrite is `ready`, it is still a selected draft, it has its image (AI-made or its own) and no image job is pending or failed, and it passes the same checks as every other publication path (`App\Support\ArticlePublicationCheck`). `App\Services\RssAutoPublisher` runs after the image job stores the image, or right after the rewrite when the article already had one.
* An article that fails a check, whose image failed or that was edited while a job ran stays a selected draft for an editor in Publicera. Nothing else is retried automatically.
* It publishes the article only, through the usual snapshot; it never brings an offline magazine online. Manual articles are never published automatically.

### Manual content

```text
Assigned editor creates article
    ↓
Basic visual editor (headings, bold/italic, links, text size, lists)
    ↓
Optional article image with alt text
    ↓
Required SEO/content validation
    ├── failure → remain draft with clear errors
    └── success → explicit publish action
```

### Publishing

Selection controls desired inclusion; status and the published snapshot control what is live. “Spara urval” in Innehåll saves only the selection and opens Publicera. Publicera shows selected drafts to publish, changed published articles to update, selected published articles to withdraw, and (for admins only) a draft Superblog to bring online. “Publicera ändringar” applies the pending changes in one transaction and is disabled when none exist. Queued, processing, or failed RSS articles cannot be published. Individual article publishing is available to admins and assigned editors and uses the same snapshot mechanism. Editors cannot publish or unpublish the whole Superblog; admins can. Taking the Superblog offline changes only its site status and does not alter article statuses, snapshots, or publication dates.

Every publication path saves the public-facing fields and `published_slug` to the same `published_snapshot`. Working edits remain private until a publication action (an editor's, or automatic publishing of an RSS article). `published_at` is set only on first publication and preserved through withdrawal and republication. `content_modified_at` changes only when a newly published snapshot changes reader-visible content; editing a draft, changing selection, changing site status, or republishing unchanged content does not update it. Old image files referenced by the prior snapshot remain available until the replacement snapshot commits, then are removed only if no article or snapshot still references them.

## 7. Public rendering and URLs

The public request host resolves the Superblog by its exact current configured domain. The homepage is at `/`; an article is at `/articles/{article-slug}`. The public controller verifies that the Superblog is published and scopes article lookup to it. An article from another Superblog, a draft/withdrawn article, or an article without a first-publication date and published snapshot returns 404. A body image block that does not match the article's own (published) image is left out when rendering instead of returning 404 for the whole article (decided 7 December 2026, after a save-and-publish bug produced such a mismatch). An Innehåll selection edit alone does not change the live version; withdrawal takes effect when pending publication changes are applied.

Admin preview uses the same template views/content rules, but may render selected drafts for an offline Superblog. Preview routes stay authenticated and authorized and are never exposed as public routes. The homepage shows the combined chronological timeline, nine articles per page (`?sida=N`, with numbered page links that work without JavaScript). Page 1 fills the template's front-page positions first; later pages show only a grid of older articles. A page past the last one returns 404. The manual-only “Mest lästa artiklar just nu” sidebar remains separate from that timeline. Page 1 of every template has one horizontal ad slot (728 × 90, 320 × 100 on phones) between the top stories and the article grid. There is no ad provider yet, so it is a placeholder shown only in the admin preview (decided 9 December 2026).

Status: the admin preview has its own authorized, noindexed article page (`admin.superblogs.preview.article`) that follows the preview homepage's rules: the published snapshot for a published Superblog, otherwise the working version of a selected article. Preview article links stay inside the preview and each preview article has an editor link; public article links open in the same tab, and article pages link back to their Superblog's homepage (the preview homepage inside the preview). Verified with SQLite feature tests only, not in a browser.

## 8. Duplicate protection and source audit

RSS ingestion deduplicates within a source using stable feed identifiers such as GUID, external ID, source URL, and content hash. The database unique key on `articles.rss_item_id` is the final guard against duplicate Article creation. Repeated fetches must not overwrite the RSS source snapshot, AI content, or article publication selection, and must not queue a rewrite for an existing article.

Different sources may describe the same underlying story. Cross-source similarity detection belongs in content processing and should not complicate the initial database model without a demonstrated need.

## 9. Migration and data-safety rules

* Prefer additive migrations and backfills that preserve existing records.
* Do not infer template identity from editable names or slugs. Map legacy template rows explicitly by ID or another verified stable reference before dropping old identity fields.
* Template slug/layout/description/settings, the Superblog slug, `has_all_superblogs_access` and `is_locked` were dropped on 8 December 2026 (`2026_12_08_000001`–`000004`). The Superblog-name migration refuses to run while two names differ only in letter case. Rolling back restores the columns but not their old values.
* Preserve first-publication dates during withdrawal and migration. Backfill the reader-facing modified date without inventing historical precision.
* Back up production before destructive schema/data changes. Never run `migrate:fresh`, database reset, or equivalent destructive setup against real/shared data.
* Verify MySQL-specific constraints and migrations on MySQL 8.4; SQLite CI is useful but is not MySQL runtime verification.

## 10. Testing and verification approach

The project uses PHPUnit feature tests with SQLite in memory and mocks Google OAuth. Tests should cover authorization, public host/domain resolution, article selection/status/date filters, migration/backfill retries, publication transactions, the distinct deletion rules for articles, RSS data, and Superblogs, RSS duplicate handling, and job idempotency.

When a change relies on MySQL behavior (foreign keys, unique nullable indexes, locking, or DDL), run a separate disposable MySQL 8.4 verification. Do not run seeders or migrations against a developer's existing database unless explicitly requested.

Use the existing Laravel test suite, Pint, `git diff --check`, and Vite build as applicable. Do not claim behavior was verified on MySQL, in a browser, or in production unless that environment was actually exercised.

Do not add or run unnecessary tests. Use focused existing tests and lightweight checks appropriate to the change; add tests when explicitly requested or needed to verify meaningful risk.

## 11. Implementation status snapshot

This snapshot is based on source inspection and verification on 26 November 2026. It records implementation gaps relative to the agreed target; it does not invalidate intentionally planned or open blueprint sections.

* Public Superblog routes are host-based (`/` and `/articles/{slug}` on the Superblog's domain) and admin/login routes answer on the central host only. `/superblogs/{domain}` exists only in local development.
* The Superblog has a unique name and a nullable unique domain; its slug column was dropped on 8 December 2026. Names that differ only in letter case count as the same name; names that differ in punctuation (for example "Teknikbyn" and "Teknikbyn!") are now different names.
* Template behavior now uses immutable `seed_key` values, not editable names or slugs. The forward data migration maps the approved local rows (ID 3 to `template-modern`, ID 4 to `template-classic`) and fails on conflicting or other unkeyed records; the seeder matches by key, preserves existing edits, and refuses to guess at unkeyed rows. `Superblog.template_id` relationships are unchanged. Template management now permits only renaming and active/inactive changes; create and delete routes are absent, and extra request fields are ignored. A unique-name index migration refuses to proceed if duplicate names exist. Both migrations were tested on SQLite but not run against DDEV, staging, or production; verify each environment's rows before rollout. The legacy slug/description/layout/settings columns were dropped on 8 December 2026; the "Nytt magasin" modal reads each template's description from `config/templates.php`. Public article views are selected through the key registry. Since 8 December 2026 the Classic template has its own article view, `templates.classic.article` (the newspaper sheet and a masthead linking to the front page), and Modern keeps `templates.news.article` (the Modern template's site views live in the `templates.news` folder). Both include the shared article SEO partial `templates.partials.article-meta`, and article pages use the same theme fallback as the front page (saved theme, else the template's theme).
* Superblog template selection is fixed at creation. The Grund tab displays the assigned template name without an editor; update requests may omit `template_id` and are rejected if they try to change it. Existing inactive assignments remain valid.
* Approved editors now require an explicit Superblog assignment; the legacy `has_all_superblogs_access` flag no longer grants access. Editors can manage articles and use the assigned blog's preview. Their sidebar contains only Översikt, where all assigned Superblogs are listed regardless of publication status; editor builder steps are numbered 1–3, while the admin sidebar and six-step numbering remain unchanged. Grund, appearance, RSS source changes, and whole-Superblog publish/unpublish are admin-only. The legacy `has_all_superblogs_access` column was dropped on 8 December 2026.
* Multiple-admin provisioning is implemented through the interactive create command and explicit promotion command. Promotion locks only the target user row in a transaction; creating an account relies on the unique email constraint, so there is no global one-admin lock. Google identity mapping uses `--admin-account` to confirm an already-approved admin and never grants admin status.
* Staff Management now lets approved admins promote approved editors and demote other admins. Role changes preserve the user row, Google identity, approval status, and Superblog assignments; self-demotion and removing the final admin are blocked. The existing staff-update endpoint rechecks access and target state transactionally and locks admin rows in stable order for role and approval actions. Feature tests use SQLite, with focused role tests also run against disposable MySQL 8.4; simultaneous multi-process contention was not directly exercised.
* The inline editor stores validated versioned `blocks_v1` documents with stable block/list-item UUIDs, and public article pages render semantic HTML from them. Supported legacy HTML is converted safely when saved through the editor; unsupported legacy content stays in sanitized legacy mode rather than being silently discarded. RSS item snapshots remain separate and unchanged. One private article image can be uploaded, replaced, removed, captioned, and given descriptive or decorative alt text. Image references are checked against the article, public delivery rechecks publication visibility, and the database enforces at most one Media record per article. The editor uses the existing Blade/vanilla-JavaScript stack; no third-party editor engine was added.
* The additive migration `2026_11_26_000001_add_published_article_snapshots` adds `published_slug` and `published_snapshot`; it backfills only articles that were published, selected, and had a first-publication time. Existing article fields, ArticleLinks, image metadata, RSS source details, URLs, and publication dates are copied without changing their source records. `2026_11_26_000002_add_article_ai_processing_state` adds retry-safe AI state; older/manual articles receive `not_required`. SQLite tests cover backfill and rollback protection. Both migrations ran successfully on a disposable MySQL 8.4 database with a synthetic previously published RSS article, backlink, and image metadata. A rollback attempt with snapshot data was refused and left the columns, rows, and migration records intact.
* Public article rendering and the homepage now use the published snapshot and immutable `published_slug`. Article edits and selection changes stay private until explicitly published. Individual publication and batch publication use the same snapshot service. Batch publishing applies new articles, edits, withdrawals, and admin-only Superblog go-live together in a transaction. Editors can publish individual articles but cannot publish/unpublish a whole Superblog. Article content-modified time is updated only when publishing a changed public snapshot. Old snapshot images are retained until the replacement snapshot is published.
* New RSS articles are queued for AI rewriting after their source item and draft Article are committed. Re-fetches do not create or queue duplicates. A successful rewrite stores validated `blocks_v1`, then marks the article ready and selected; failed, queued, and processing articles stay unchecked and cannot publish. Jobs use per-article tokens, locks, and a working fingerprint to avoid overwriting concurrent editor changes. OpenAI (Responses API) is the current configured provider and the default for `ARTICLE_REWRITE_PROVIDER`; the provider-neutral service also supports the Anthropic and Gemini adapters through the same setting. The test suite uses mocked output only, with no real API request or secret. Rewriting always produces drafts; only a human publication action makes content live. Provider adapter/configuration, workflow and publication behavior are covered by feature tests; manual browser and live-provider behavior were not verified.
* Excerpt has been removed. Public meta description is the article's meta description field, else the first paragraph (since 14 December 2026).
* `published_at` is preserved as the first-publication date across withdrawal and republication. `content_modified_at` is updated when a changed working version is applied to the public snapshot, not when the editor merely saves it; publication, republishing unchanged content, selection-only changes, slug-only edits, and whole-Superblog unpublishing do not change it. Public article pages show “Skapad” from `created_at` and show “Senast ändrad” whenever `content_modified_at` is later than `created_at`, including when both dates fall on the same calendar day; structured data includes a known actual modification timestamp. Existing dates were not backfilled: existing `published_at` values remain as stored, and `content_modified_at` starts null for existing rows because historical modification times cannot be reliably inferred.
* The forward migration `2026_11_11_000001_preserve_articles_when_rss_items_are_deleted` changes `articles.rss_item_id` to `nullOnDelete()`. Deleting an RSS item or source detaches the article without removing its content, selection, status, publication date, or timeline record. The original migrations remain unchanged. SQLite and a disposable MySQL 8.4 database were used to verify the migration and preservation behavior.
* RSS fetching is manual with a per-request limit of 1–500 items (default 1), or scheduled with each magazine's own interval (off by default) and daily cap shared by its feeds. Database queue infrastructure and automatic text rewriting of newly fetched articles are implemented. DDEV starts and supervises the queue worker only for local development; production queue operation remains deployment-managed. AI article images and per-magazine automatic publishing of RSS articles are implemented. Persistent warnings for RSS fetch failures and failed AI rewrites are implemented; backlink-cleanup warnings are not yet. Manual articles always need a person to publish them.
* There is no paywall or reader login; all public articles are fully readable.

These notes should be refreshed when major workflow milestones ship. The target architecture and confirmed decisions remain authoritative until changed through review.

## 12. Open decisions and implementation details

* OpenAI is the current text rewrite provider. The code also supports Anthropic and Gemini, selectable with `ARTICLE_REWRITE_PROVIDER` without workflow changes. Image generation uses OpenAI by default and also supports Gemini with `ARTICLE_IMAGE_PROVIDER` (decided 7 December 2026).
* Deployment uses Laravel Forge on AWS, which the company already uses (decided 3 December 2026). The Forge setup for the queue worker, the scheduler cron (`schedule:run` every minute, needed for scheduled RSS fetching) and the magazines' domains and certificates remains open. The central admin hostname is primarily `www.pressverket.se` and must remain configurable (see Section 2).
* The default template is decided: `template-modern`, confirmed in December 2026 when the registry grew to five templates. It stays code-controlled.

## 13. Architectural boundaries

* Laravel owns authorization, validation, publication, and data-integrity rules.
* MySQL owns persistent application state.
* RSS is the automated source of content.
* AI transforms source material and does not invent independent news.
* Original RSS source records remain separate from transformed article content.
* Templates own public presentation and default SEO structure.
* Articles own final publishable content.
* One central admin application manages all Superblogs.
* Public sites use server-rendered Blade HTML.
* Preserve existing authentication and staff approval; do not use staff sign-in as reader authentication.

## 14. V1 scope discipline

Do not introduce the following without a concrete requirement:

* React/Next.js
* Microservices
* Multiple databases
* Kubernetes
* Complex event-driven infrastructure
* Many-to-many RSS sources
* A large permission framework
* A separate SEO metadata database without a demonstrated need
* A full rich-text suite when the basic editor requirements are sufficient

Prefer Laravel's built-in models, policies, Form Requests, database queue, scheduler, and storage abstraction before adding packages or infrastructure.

## 15. Decision and change workflow

Architecture is decided before implementation. Planned features and questions in this document are intentional; do not treat them as defects simply because code does not implement them yet.

AI coding agents may implement bounded tasks but must not silently change confirmed decisions. If a requirement conflicts with this document or if implementation needs a schema/architecture change, explain the decision, alternatives, and trade-offs and wait for approval.

After the application skeleton, work may be split into focused, low-overlap workstreams so the user and Oliver can work in parallel with minimal merge conflicts.
