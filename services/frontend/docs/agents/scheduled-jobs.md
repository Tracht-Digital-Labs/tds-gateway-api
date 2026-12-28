# Scheduled jobs and the page monitor

## Who runs the jobs

The host starts no process of its own (no cron, no CLI, `proc_open` disabled). So somebody calls `/jobs/tick` often and
the tick runs what is due:

1. **The gateway**, after answering an ordinary request, at most once a minute (`Support\AfterResponse` there).
2. **An outside caller** ("fetch this URL" every minute). Needed for punctual work when nobody visits. The route is
   public and needs no secret: it only does what is due, at most every 20 seconds, and its answer says nothing.

The panel page "Zeitpläne" shows when each of the two last called (`app_job_tick`).

## `Jobs\JobRunner`

- Jobs come from `ModuleRegistry::scheduledJobs()` plus the core's own (`Bootstrap`), and from the panel (`job_key` NULL:
  fetch a public https address, by cron expression or once).
- **One `UPDATE` claims a job and moves `next_run` on.** Two ticks never run it twice, missed slots collapse into one run,
  a run that dies is not repeated at once. The lease keeps the next slot out while a run is going.
- Times are **Unix seconds**; only `CronSchedule` knows Berlin time.
- `UrlFetch` is the only way out for typed addresses: https, port 443, public IPs only, pinned, no redirects.
- Route handlers must not be `static`: Slim binds them to the container.

## `Seo\SeoMonitor` (job `core:seo`, panel page "Sichtbarkeit")

Reads the live sites like a crawler: sitemap, `robots.txt` and `llms.txt` hourly, every page daily, new ones at once.
`PageAudit` lists what is missing for SEO, GEO and AEO. New and changed pages (hash of title, description and article
text) go to IndexNow; pages known from the first read do not. A failed report stays pending. The IndexNow key is public
by design. Never run it from a development machine against production: empty `app_seo_site` first.
