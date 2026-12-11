/**
 * Scheduled posts in the editor.
 *
 * `published_at` is Berlin wall-clock time without an offset
 * (`YYYY-MM-DD HH:MM:SS`): the API pins PHP and MySQL to Europe/Berlin
 * (tds-core-frontend-api `Support\TimeZone`). The editor therefore reads and
 * writes that clock directly and compares against "now in Berlin", never
 * against the browser's own zone, so a laptop abroad sees the same schedule.
 */

const ZONE = "Europe/Berlin";

/** `2026-12-11 21:30:00` for the current moment in Berlin. */
export function berlinNow(at: Date = new Date()): string {
  // sv-SE formats as ISO-like `YYYY-MM-DD HH:MM:SS`.
  return new Intl.DateTimeFormat("sv-SE", {
    timeZone: ZONE,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hourCycle: "h23",
  })
    .format(at)
    .replace("T", " ");
}

/** Stored value → `<input type="datetime-local">` value (`YYYY-MM-DDTHH:MM`), or "". */
export function toLocalInput(stored: string | null | undefined): string {
  const m = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(stored ?? "");
  return m ? `${m[1]}T${m[2]}` : "";
}

/** A published post whose date lies ahead: hidden on the site until then. */
export function isScheduled(
  post: { draft: number | boolean; published_at: string | null },
  now: string = berlinNow(),
): boolean {
  if (post.draft || !post.published_at) return false;
  const at = post.published_at.replace("T", " ");
  // Same fixed-width format on both sides, so a string comparison is a time comparison.
  return at.slice(0, 16) > now.slice(0, 16);
}

/** `12.12.2026, 09:00` for a stored or input value. */
export function formatSchedule(value: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value);
  return m ? `${m[3]}.${m[2]}.${m[1]}, ${m[4]}:${m[5]}` : value;
}
