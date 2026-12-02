# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Admins and editors (internal staff).** One in-house team operates the whole network from the central admin. Admins manage magazines, RSS sources, templates, staff and site-wide publishing; editors work only in the magazines they are assigned to, writing, reviewing and publishing articles. Their day is operational: fetch RSS material, review AI rewrites, place customer backlinks, and publish.
- **Customers.** Businesses that buy backlinks. They do not log in; they may visit the public magazine sites to see their links, view only.
- **Public readers.** Anyone visiting a magazine site. View only, no accounts.

## Product Purpose

One central Laravel application that runs a network of magazine websites the company owns. Each magazine ("Superblog") is a server-rendered public site with its own domain, template and theme. The business purpose is sponsored backlinks for SEO: articles carry customers' brand and product/service links, placed by staff on the customers' behalf. Success is a network of credible, readable magazines whose articles keep those links in a trustworthy editorial context.

## Positioning

The magazines publish real, readable articles rather than link farms. Content starts as RSS source material, is rewritten by AI into a draft, and only a person can publish it. Customer links are separate, removable records, so a departing customer's links can be cleaned out without deleting articles.

## Operating Context

- Admin language is Swedish (Grund, Utseende, Flöden, Innehåll, Skriv artikel, Publicera). The public sites are Swedish too.
- Core workflow: add RSS feed, fetch items, AI rewrite (queued, then processing, then ready or failed), review in Innehåll, select, publish via Publicera. Manual articles are written in a block editor.
- Staff preview each magazine in the builder's live preview before and after it goes public.
- `docs/architecture.md` is the canonical source for product rules, roles, publication, dates and data safety. This file summarises; it does not override it.

## Capabilities and Constraints

- Article sources are `rss` and `manual`; AI is a transformation, never a source. AI never publishes.
- Selection, publication status and the frozen published snapshot are separate; saving a selection never publishes.
- Brand links appear under "Källor"; product/service links appear inline as sponsored links.
- One optional image per article, with descriptive or explicitly decorative alt text.
- Public pages are server-rendered Blade and must not depend on JavaScript for primary content.
- Planned, not built: domain-based public routing, scheduled RSS fetching with daily caps, persistent warnings, and a tool to search, remove or freeze a customer's backlinks by domain.
- **Naming (decided).** The app is called **Pressverket**. In the admin interface the managed site is a **magasin** ("magasinet", "Nytt magasin"). "Superblog" remains the internal term in code, routes and `docs/architecture.md`.

## Evidence on Hand

- Two templates exist: Modern ("Modern magasin") and Classic ("Klassisk tidning"), with selectable themes.
- No customer list, testimonials, traffic numbers or pricing exist in the repository. Do not invent any.

## Product Principles

1. **Editorial credibility first.** Backlinks only work inside articles that read as real journalism, so the public sites must look and read like trustworthy magazines.
2. **A person publishes, every time.** Automation prepares drafts; nothing goes live without explicit human action.
3. **Operational speed for a small team.** The admin is a daily tool: clear status, few clicks, no decorative clutter.
4. **Customer links are reversible.** Links must stay traceable and removable without damaging articles or their history.

## Accessibility & Inclusion

No formal standard has been confirmed. The existing code consistently uses semantic headings (one H1), labelled controls, `aria-current`/`aria-expanded` states, screen-reader-only text and keyboard focus rings. Keep that level as the floor.
