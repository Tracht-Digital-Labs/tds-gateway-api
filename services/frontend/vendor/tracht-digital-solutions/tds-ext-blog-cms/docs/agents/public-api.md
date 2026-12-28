# Public read API, site keys and page cache

## Public reads

The successor to `tds-content-api`'s open read. The public blog and landing page fetch these
server-side when rendering; never from a visitor's browser.

| Route | Returns |
|---|---|
| `GET /content/blog` | Published list; `lang`, `limit`, `cursor` |
| `GET /content/blog/popular` | Newest posts (there is no view counter) |
| `GET /content/blog/{slug:[a-z0-9-]+}` | One post |
| `GET /content/blog-media/{key:[a-f0-9]{24}}` | An article image. The exception: loaded by readers' browsers, so without a site key |
| `GET /content/topics` | `null` |
| `GET /content/snippets` | `[]` |

- Only rows with `draft = 0` **and** a `published_at` at or before now are returned. A later date is a
  scheduled post (see below). "Now" is computed in PHP (`date()`), the zone `published_at` is written in.
- The response is the camelCase `BlogPost` shape tds-shared defines; the body is markdown. The
  full read adds the answer blocks `shortAnswer`, `relatedProduct` (a shop slug) and `faq`
  (`[{question, answer}]`), `null`/`[]` when unset. Whether the service is still published is
  the consumer's check against `/content/shop/{slug}`, never this module's.
- The public site maps to the **default blog** (`defaultBlog()`). Without any `blog` row it is
  null and `/content/blog` answers `{"posts": []}`.
- These routes **degrade to an empty payload on any DB error**. Keep them read-only and free of
  permission checks.

## Scheduled posts

- A published save with a future `published_at` schedules the post. The editor sends Berlin wall-clock
  time without an offset (`islands/schedule.ts`); the API reads it in its pinned zone, Europe/Berlin.
- The core's scheduler runs the job `blog-cms:scheduled` every five minutes; `POST /blog-cms/scheduled` does
  the same (both `announceDue()`). It finds published rows that are due
  and have no `live_announced_at`, sends one `post` cache event each and stamps the row. A row whose
  site could not be reached stays due and is retried on the next call.
- A save stamps `live_announced_at` itself when the post is already due (the save fires its own event)
  and clears it otherwise, so re-scheduling a live post announces it again later. Migration 000034
  stamped every row that was public before.
- The route is **public by design**: it is idempotent and only acts on posts that are public anyway.
  A token would make the module verify a credential, which the core reserves for tds-ext-ai.
  tds-blog-frontend's `scheduled-posts.yml` calls it every 15 minutes, until the job has proven itself live.
- The machine translation copies the source's `published_at`, so the counterpart is scheduled too.

## Site keys (`SiteKeyProtected`)

`siteKeyRoutes()` declares `/content/blog`, `/content/topics`, `/content/snippets`.

- **Prefixes, not patterns.** `/content/blog` also covers `/content/blog/{slug}` and
  `/content/blog/popular`.
- **Never widen to `/content`.** That would gate website-cms's `/content/landing` and
  `/content/legal`, another module's surface.
- **Never list a route a visitor's browser calls.** A browser has no key, so `enforce` would
  become an outage on the public site.
- `php/tests/BlogCmsApiDocsTest.php` asserts every declared prefix covers a mounted route and
  none reaches an `/admin` route. An orphaned prefix leaves an **unprotected** route that looks
  deliberate.

## Page cache

- Each `blog` row has a `cache_url`; the shared token is `blog-cms/cache_token`
  (`BLOG_CACHE_TOKEN` fallback). A paired site connection (`/blogs/{blog}/connection`) is used
  via `ConnectedSiteCache` when present, otherwise the core `SiteCache`.
- `BlogRepository::blogs()`, `findBlog()` and the id lookup must **SELECT `cache_url`**.
  Omitting it makes every save and manual refresh a silent no-op.
- `Support\CacheOrigin` accepts only a pure http(s) origin (no userinfo, path, query or
  fragment), because the cache token is sent there.
- The module sends content **events** (`post` + slug + optional language), never URLs. A
  published save sends one event for the article, covering both language trees when it also
  rewrote the machine translation.
- `fireCache()` returns whether a request was dispatched; the save response exposes it as
  `cached`, and the manual route answers 503 instead of 202 when token or origin is missing.
- The transport is best-effort and can't prove the site finished rendering. UI copy says the
  refresh was **requested**, not completed.
