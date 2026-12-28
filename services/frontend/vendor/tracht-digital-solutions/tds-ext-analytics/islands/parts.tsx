import { useEffect, useState, type ReactNode } from "react";
import { Alert, Skeleton } from "@tracht-digital-labs/tds-shared/components";
import type { BarRow } from "./charts";
import { addDays, berlinDay, loadReport, pct, type Filter, type KeyCount, type Loaded } from "./lib";

/** Building blocks the dashboard and the view of one page share. */

export interface Meta {
  retentionDays?: number;
  geoip?: boolean;
}

/** Load a report whenever the filter changes; a stale answer never overwrites a newer one. */
export function useReport<T>(name: string, filter: Filter, extra = ""): Loaded<T & Meta> {
  const [state, setState] = useState<Loaded<T & Meta>>({ state: "loading" });
  useEffect(() => {
    let live = true;
    setState({ state: "loading" });
    void loadReport<T & Meta>(name, filter, extra).then((r) => {
      if (live) setState(r);
    });
    return () => {
      live = false;
    };
  }, [name, extra, filter.site, filter.host, filter.from, filter.to]);
  return state;
}

export function RangeFields({ filter, onChange }: { filter: Filter; onChange: (f: Filter) => void }) {
  const today = berlinDay();
  const preset = (days: number) => onChange({ ...filter, from: addDays(today, -(days - 1)), to: today });
  return (
    <>
      <label className="tds-field-row">
        <span>Von</span>
        <input
          className="field-boxed"
          type="date"
          value={filter.from}
          max={filter.to}
          onChange={(e) => e.target.value && onChange({ ...filter, from: e.target.value })}
        />
      </label>
      <label className="tds-field-row">
        <span>Bis</span>
        <input
          className="field-boxed"
          type="date"
          value={filter.to}
          min={filter.from}
          max={today}
          onChange={(e) => e.target.value && onChange({ ...filter, to: e.target.value })}
        />
      </label>
      <span className="tds-row" role="group" aria-label="Zeitraum">
        {[7, 30, 90].map((d) => (
          <button key={d} type="button" className="btn btn-ghost" onClick={() => preset(d)}>
            {d} Tage
          </button>
        ))}
      </span>
    </>
  );
}

/** Loading, error and success rendered the same way in every tab. */
export function Section<T>({ report, children }: { report: Loaded<T & Meta>; children: (data: T & Meta) => ReactNode }) {
  if (report.state === "loading") {
    return (
      <div className="tds-stack" aria-busy="true">
        <Skeleton height="6rem" />
        <Skeleton height="12rem" />
      </div>
    );
  }
  if (report.state === "error") {
    return (
      <Alert>
        {report.message}
      </Alert>
    );
  }
  return <>{children(report.data)}</>;
}

export function Card({ title, children, note }: { title: string; children: ReactNode; note?: string }) {
  return (
    <section className="tds-card tds-stack p-4">
      <h2>{title}</h2>
      {note ? <p className="marginalia">{note}</p> : null}
      {children}
    </section>
  );
}

export function Kpi({ title, value, change, invert }: { title: string; value: string; change: number | null; invert?: boolean }) {
  // For the bounce rate a rise is the bad direction.
  const good = change === null ? null : invert ? change < 0 : change > 0;
  return (
    <div className="stat-tile tds-stack tds-stack--tight" style={{ padding: "1rem" }}>
      <span className="marginalia">{title}</span>
      <strong style={{ fontSize: "1.75rem", lineHeight: 1.1 }}>{value}</strong>
      <span className={good === null ? "marginalia" : good ? "chip chip--success" : "chip chip--warning"}>
        {change === null ? "kein Vergleich" : `${change > 0 ? "+" : ""}${pct(change)} zur Vorperiode`}
      </span>
    </div>
  );
}

export const rows = (list: KeyCount[], name: (k: string) => string = (k) => k || "Unbekannt"): BarRow[] => {
  const total = list.reduce((s, r) => s + r.count, 0);
  return list.map((r) => ({ key: r.key || "_", label: name(r.key), value: r.count, hint: total > 0 ? pct(r.count / total) : undefined }));
};
