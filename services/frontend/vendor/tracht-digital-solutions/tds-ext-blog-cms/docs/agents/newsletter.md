# Newsletter

Signup on the public blog, confirmation by mail, the subscriber list and the issues in the panel (`/newsletter`).
PHP: `php/src/Newsletter/`. Panel: `islands/Newsletter*.tsx`. Public pages: tds-blog-frontend (`src/lib/newsletter.ts`).

## Subscribers

- `POST /newsletter/subscribe` stores a **pending** address and mails a confirmation link (48 hours). Only a confirmed
  address gets issues. Expired pending rows are deleted on the next signup or panel visit.
- **The answer never depends on whether an address is known.** Guards: honeypot, 5 mails per visitor and 10 minutes
  (hashed IP, last `X-Forwarded-For` entry), one mail per address and 10 minutes.
- A mail that did not go out is a 503, never a success.
- **Leaving deletes the row**, by link or in the panel. Deliveries hold no address and keep an issue's counts.
- The confirmation token is stored hashed. The unsubscribe token is stored as it is, because every issue repeats it.
- Public routes are called by a browser: never put them under a `siteKeyRoutes()` prefix. They serve the default blog.
- Permissions are `newsletter:read` / `newsletter:write`, apart from `blog:*`: authors and AI tokens hold those.

## Issues

- Subject, plain-text introduction and up to 10 published posts, in one language; it goes to the subscribers of that
  language. No markdown: its only renderer lives in tds-shared (TypeScript).
- `start` freezes titles, excerpts and links and queues one delivery per subscriber. `batch` sends up to 20; the panel
  repeats it until `remaining` is 0. No cron runs on the API host, so a closed tab pauses the issue and "Versand
  fortsetzen" continues it.
- **Nobody gets an issue twice:** the unique key (issue, subscriber) stops a second start, and `claimNext()` claims each
  row with an UPDATE. A claim older than 10 minutes becomes `unclear` and is never retried; `failed` can be.
- Links use the connected site's origin, then `cache_url`, never the request's host. Tokens sit in the URL fragment.

- The confirmation mail is a template (`NewsletterMail`), editable in the panel. An issue is a fragment: logo, footer and
  imprint come from the core's mail frame.

## Limits

- The contract's `Email` has no headers, so mails carry no `List-Unsubscribe`. That needs tds-frontend-contract and
  the core's `SmtpMailer` first.
- `NewsletterTest` needs MySQL: `TDS_TEST_DB_DSN` on an **empty** database (it drops the `blog*` tables).
