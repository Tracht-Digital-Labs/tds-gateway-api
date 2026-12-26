import { formatDateTime, parseDate } from "@tracht-digital-labs/tds-shared/format";

/**
 * A date with its time, or nothing when the API sent none. The API writes
 * Berlin time without a zone, which `formatDateTime` reads as local time.
 */
export default function Timestamp({ value, label }: { value: string | null | undefined; label?: string }) {
  if (!value || parseDate(value) === null) return null;
  return (
    <span>
      {label ? `${label} ` : null}
      <time dateTime={value}>{formatDateTime(value)}</time>
    </span>
  );
}
