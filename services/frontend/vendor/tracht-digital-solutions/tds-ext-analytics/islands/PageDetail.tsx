import { useState } from "react";
import { AreaChart, BarList } from "./charts";
import {
  CHANNEL_LABELS,
  DEVICE_LABELS,
  countryName,
  delta,
  duration,
  label,
  num,
  pct,
  query,
  type Filter,
  type KeyCount,
  type SeriesPoint,
} from "./lib";
import { Card, Kpi, RangeFields, Section, rows, useReport } from "./parts";

interface PageTotals {
  pageviews: number;
  visits: number;
  timed: number;
  timeMs: number;
  avgTimeMs: number | null;
  entries: number;
  exits: number;
  exitRate: number | null;
  bounceRate: number | null;
}

interface PageReport {
  path: string;
  url: string;
  totals: PageTotals;
  previous: PageTotals;
  rank: number | null;
  ranked: number;
  series: SeriesPoint[];
  reached: Record<"25" | "50" | "75" | "100", number>;
  sections: Array<{ key: string; count: number; share: number }>;
  channel: KeyCount[];
  ref: KeyCount[];
  country: KeyCount[];
  device: KeyCount[];
  cta: KeyCount[];
  outbound: KeyCount[];
}

/** Everything about one page, opened from the ranking or from an entry in another panel list. */
export default function PageDetail({ initial, path }: { initial: Filter; path: string }) {
  const [filter, setFilter] = useState<Filter>(initial);
  const report = useReport<PageReport>("page", filter, new URLSearchParams({ path }).toString());
  return (
    <>
      <div className="tds-stack tds-stack--tight">
        <a className="btn btn-ghost" style={{ alignSelf: "flex-start" }} href={`/statistik?tab=pages&${query({ ...filter, host: undefined })}`}>
          Zum Seiten-Ranking
        </a>
        <h2 style={{ overflowWrap: "anywhere" }}>{path}</h2>
        {/* `*` stands for the order token, so there is no such address. */}
        {report.state === "ok" && !path.includes("*") ? (
          <a className="link-underline" href={report.data.url} target="_blank" rel="noopener" style={{ overflowWrap: "anywhere" }}>
            {report.data.url}
          </a>
        ) : null}
      </div>
      <div className="tds-toolbar">
        <RangeFields filter={filter} onChange={setFilter} />
      </div>
      <Section report={report}>{(d) => <Figures data={d} filter={filter} geoip={d.geoip} />}</Section>
    </>
  );
}

function Figures({ data: d, filter, geoip }: { data: PageReport; filter: Filter; geoip?: boolean }) {
  const t = d.totals;
  const p = d.previous;
  if (t.pageviews === 0) {
    return <p className="tds-empty">Diese Seite wurde im gewählten Zeitraum nicht aufgerufen.</p>;
  }
  return (
    <div className="tds-stack tds-stack--loose">
      <div className="tds-grid-auto">
        <Kpi title="Aufrufe" value={num(t.pageviews)} change={delta(t.pageviews, p.pageviews)} />
        <Kpi title="Besuche" value={num(t.visits)} change={delta(t.visits, p.visits)} />
        <Kpi title="Ø Zeit auf der Seite" value={duration(t.avgTimeMs)} change={delta(t.avgTimeMs, p.avgTimeMs)} />
        <Kpi title="Absprungrate" value={pct(t.bounceRate)} change={delta(t.bounceRate, p.bounceRate)} invert />
      </div>
      <p className="marginalia">
        {d.rank === null ? "" : `Platz ${num(d.rank)} von ${num(d.ranked)} Seiten dieser Site nach Aufrufen. `}
        {t.avgTimeMs === null
          ? "Für diesen Zeitraum liegt keine gemessene Zeit vor."
          : `Die Zeit stammt aus ${num(t.timed)} ${t.timed === 1 ? "Besuch" : "Besuchen"}, insgesamt ${duration(t.timeMs)}.`}
      </p>
      <Card title="Verlauf" note="Linie: Besuche · gestrichelt: Aufrufe">
        <AreaChart
          label={`Besuche der Seite je Tag vom ${filter.from} bis ${filter.to}: insgesamt ${t.visits}`}
          points={d.series.map((s) => ({ label: s.day, value: s.visits }))}
          secondary={d.series.map((s) => ({ label: s.day, value: s.pageviews }))}
        />
      </Card>
      <div className="tds-grid-auto">
        <Card title="Ein- und Ausstiege" note="Wie viele Besuche hier begannen und endeten.">
          <BarList
            empty=""
            max={t.pageviews}
            rows={[
              { key: "entries", label: "Einstiege", value: t.entries },
              { key: "exits", label: "Ausstiege", value: t.exits, hint: pct(t.exitRate) },
            ]}
          />
        </Card>
        <Card title="Scrolltiefe" note="Anteil der Aufrufe, die so weit gekommen sind.">
          <span className="tds-row">
            {(["25", "50", "75", "100"] as const).map((m) => (
              <span key={m} className="chip chip--neutral">
                {m} %: {pct(d.reached[m])}
              </span>
            ))}
          </span>
        </Card>
        {d.sections.length > 0 ? (
          <Card title="Erreichte Abschnitte">
            <BarList
              empty=""
              max={t.pageviews}
              rows={d.sections.map((s) => ({ key: s.key, label: `#${s.key}`, value: s.count, hint: pct(s.share) }))}
            />
          </Card>
        ) : null}
        <Card title="Kanäle" note="Woher die Besuche kamen, in denen die Seite gelesen wurde.">
          <BarList empty="Keine Besuche." rows={rows(d.channel, (k) => label(CHANNEL_LABELS, k))} />
        </Card>
        <Card title="Verweisende Seiten">
          <BarList empty="Keine Verweise." rows={rows(d.ref)} />
        </Card>
        <Card title="Geräte">
          <BarList empty="Keine Besuche." rows={rows(d.device, (k) => label(DEVICE_LABELS, k))} />
        </Card>
        <Card title="Länder" note={geoip ? "IP-Geolokalisierung: DB-IP.com (CC BY 4.0)" : "Länderdatenbank noch nicht geladen."}>
          <BarList empty="Keine Besuche." rows={rows(d.country, countryName)} />
        </Card>
        <Card title="Klicks auf Schaltflächen">
          <BarList empty="Keine Klicks erfasst." rows={rows(d.cta)} />
        </Card>
        <Card title="Ausgehende Links">
          <BarList empty="Keine ausgehenden Klicks." rows={rows(d.outbound)} />
        </Card>
      </div>
    </div>
  );
}
