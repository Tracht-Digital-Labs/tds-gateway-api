import { useEffect, useState } from "react";
import { Skeleton, TabPanel, Tabs } from "@tracht-digital-labs/tds-shared/components";
import { AreaChart, BarList } from "./charts";
import {
  BROWSER_LABELS,
  CHANNEL_LABELS,
  DEVICE_LABELS,
  OS_LABELS,
  SITES,
  countryName,
  delta,
  duration,
  label,
  num,
  pct,
  readView,
  type Filter,
  type KeyCount,
  type SeriesPoint,
  type Totals,
  type View,
} from "./lib";
import PageDetail from "./PageDetail";
import { Card, Kpi, RangeFields, Section, rows, useReport } from "./parts";
import Ranking from "./Ranking";

type Tab = "overview" | "pages" | "sources" | "forms";

const TABS: Array<[Tab, string]> = [
  ["overview", "Übersicht"],
  ["pages", "Seiten-Ranking"],
  ["sources", "Herkunft & Klicks"],
  ["forms", "Formulare"],
];

export default function Dashboard() {
  // The address decides what to show, and the server render does not know it.
  const [view, setView] = useState<View | null>(null);
  useEffect(() => setView(readView(window.location.search)), []);

  if (!view) return <Skeleton height="12rem" />;
  return (
    <div className="tds-stack tds-stack--loose">
      {view.path ? (
        <PageDetail initial={view.filter} path={view.path} />
      ) : (
        <Reports initial={view.filter} initialTab={TABS.find(([id]) => id === view.tab)?.[0] ?? "overview"} />
      )}
      <p className="marginalia">
        Erfasst werden nur Besucher, die der Kategorie „Statistik“ zugestimmt haben, die Zahlen sind deshalb
        kleiner als die tatsächliche Reichweite. Keine IP-Adressen, keine Formularinhalte, keine Drittanbieter.
      </p>
    </div>
  );
}

function Reports({ initial, initialTab }: { initial: Filter; initialTab: Tab }) {
  const [filter, setFilter] = useState<Filter>(initial);
  const [tab, setTab] = useState<Tab>(initialTab);
  return (
    <>
      <FilterBar filter={filter} onChange={setFilter} />
      <Tabs label="Ansicht" idPrefix="analytics" tabs={TABS} value={tab} onChange={setTab} />
      <TabPanel idPrefix="analytics" id={tab} active>
        {tab === "overview" ? <OverviewTab filter={filter} /> : null}
        {tab === "pages" ? <PagesTab filter={filter} /> : null}
        {tab === "sources" ? <SourcesTab filter={filter} /> : null}
        {tab === "forms" ? <FormsTab filter={filter} /> : null}
      </TabPanel>
    </>
  );
}

function FilterBar({ filter, onChange }: { filter: Filter; onChange: (f: Filter) => void }) {
  return (
    <div className="tds-toolbar">
      <label className="tds-field-row">
        <span>Site</span>
        <select className="field-boxed" value={filter.site} onChange={(e) => onChange({ ...filter, site: e.target.value })}>
          <option value="">Alle Sites</option>
          {SITES.map((s) => (
            <option key={s.key} value={s.key}>
              {s.label}
            </option>
          ))}
        </select>
      </label>
      <RangeFields filter={filter} onChange={onChange} />
    </div>
  );
}

/* ------------------------------------------------------------------ */

interface Overview {
  totals: Totals;
  previous: Totals;
  series: SeriesPoint[];
}

function OverviewTab({ filter }: { filter: Filter }) {
  const report = useReport<Overview>("overview", filter);
  return (
    <Section report={report}>
      {(d) => {
        const t = d.totals;
        const p = d.previous;
        return (
          <div className="tds-stack tds-stack--loose">
            <div className="tds-grid-auto">
              <Kpi title="Besuche" value={num(t.visits)} change={delta(t.visits, p.visits)} />
              <Kpi title="Besucher" value={num(t.visitors)} change={delta(t.visitors, p.visitors)} />
              <Kpi title="Seitenaufrufe" value={num(t.pageviews)} change={delta(t.pageviews, p.pageviews)} />
              <Kpi title="Absprungrate" value={pct(t.bounceRate)} change={delta(t.bounceRate, p.bounceRate)} invert />
              <Kpi title="Ø Verweildauer" value={duration(t.avgDurationMs)} change={delta(t.avgDurationMs, p.avgDurationMs)} />
              <Kpi
                title="Wiederkehrend"
                value={t.visits > 0 ? pct(t.returning / t.visits) : "–"}
                change={delta(t.returning, p.returning)}
              />
            </div>
            <Card title="Verlauf" note="Linie: Besuche · gestrichelt: Seitenaufrufe">
              {t.visits === 0 && t.pageviews === 0 ? (
                <p className="tds-empty">Im gewählten Zeitraum wurden keine Besuche erfasst.</p>
              ) : (
                <AreaChart
                  label={`Besuche je Tag vom ${filter.from} bis ${filter.to}: insgesamt ${t.visits}`}
                  points={d.series.map((s) => ({ label: s.day, value: s.visits }))}
                  secondary={d.series.map((s) => ({ label: s.day, value: s.pageviews }))}
                />
              )}
            </Card>
            <RetentionNote days={d.retentionDays} />
          </div>
        );
      }}
    </Section>
  );
}

/* ------------------------------------------------------------------ */

interface ScrollPage {
  path: string;
  pageviews: number;
  reached: Record<"25" | "50" | "75" | "100", number>;
  sections: Array<{ id: string; count: number; share: number }>;
}

function PagesTab({ filter }: { filter: Filter }) {
  const scroll = useReport<{ pages: ScrollPage[] }>("scroll", filter);
  return (
    <div className="tds-stack tds-stack--loose">
      <Ranking filter={filter} />
      <Section report={scroll}>
        {(d) => (
          <Card title="Scrolltiefe" note="Anteil der Aufrufe, die 25, 50, 75 und 100 % der Seite erreicht haben, und die erreichten Abschnitte.">
            {d.pages.length === 0 ? (
              <p className="tds-empty">Keine Daten im Zeitraum.</p>
            ) : (
              <ul className="tds-list">
                {d.pages.slice(0, 15).map((p) => (
                  <li key={p.path} className="tds-list__row">
                    <div className="tds-stack tds-stack--tight" style={{ flex: "1 1 100%", minWidth: 0 }}>
                    <strong style={{ overflowWrap: "anywhere" }}>{p.path}</strong>
                    <span className="tds-row">
                      {(["25", "50", "75", "100"] as const).map((m) => (
                        <span key={m} className="chip chip--neutral">
                          {m} %: {pct(p.reached[m])}
                        </span>
                      ))}
                    </span>
                    {p.sections.length > 0 ? (
                      <BarList
                        empty=""
                        max={p.pageviews}
                        rows={p.sections.map((s) => ({ key: s.id, label: `#${s.id}`, value: s.count, hint: pct(s.share) }))}
                      />
                    ) : null}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
      </Section>
    </div>
  );
}

/* ------------------------------------------------------------------ */

type Sources = Record<"channel" | "ref" | "source" | "medium" | "campaign" | "country" | "device" | "browser" | "os" | "lang", KeyCount[]>;

function SourcesTab({ filter }: { filter: Filter }) {
  const sources = useReport<Sources>("sources", filter);
  const clicks = useReport<{ cta: KeyCount[]; outbound: KeyCount[] }>("clicks", filter);
  return (
    <div className="tds-stack tds-stack--loose">
      <Section report={sources}>
        {(d) => (
          <div className="tds-grid-auto">
            <Card title="Kanäle">
              <BarList empty="Keine Besuche." rows={rows(d.channel, (k) => label(CHANNEL_LABELS, k))} />
            </Card>
            <Card title="Verweisende Seiten">
              <BarList empty="Keine Verweise." rows={rows(d.ref.filter((r) => r.key !== ""))} />
            </Card>
            <Card title="Kampagnen (utm_campaign)">
              <BarList empty="Keine Kampagnen." rows={rows(d.campaign.filter((r) => r.key !== ""))} />
            </Card>
            <Card title="Quellen (utm_source)">
              <BarList empty="Keine getaggten Links." rows={rows(d.source.filter((r) => r.key !== ""))} />
            </Card>
            <Card title="Länder" note={d.geoip ? "IP-Geolokalisierung: DB-IP.com (CC BY 4.0)" : "Länderdatenbank noch nicht geladen."}>
              <BarList empty="Keine Besuche." rows={rows(d.country, countryName)} />
            </Card>
            <Card title="Geräte">
              <BarList empty="Keine Besuche." rows={rows(d.device, (k) => label(DEVICE_LABELS, k))} />
            </Card>
            <Card title="Browser">
              <BarList empty="Keine Besuche." rows={rows(d.browser, (k) => label(BROWSER_LABELS, k))} />
            </Card>
            <Card title="Betriebssysteme">
              <BarList empty="Keine Besuche." rows={rows(d.os, (k) => label(OS_LABELS, k))} />
            </Card>
            <Card title="Sprache">
              <BarList empty="Keine Besuche." rows={rows(d.lang, (k) => (k === "en" ? "Englisch" : k === "de" ? "Deutsch" : k))} />
            </Card>
          </div>
        )}
      </Section>
      <Section report={clicks}>
        {(d) => (
          <div className="tds-grid-auto">
            <Card title="Klicks auf Schaltflächen" note="Elemente mit data-track-Namen.">
              <BarList empty="Keine Klicks erfasst." rows={rows(d.cta)} />
            </Card>
            <Card title="Ausgehende Links" note="Zieldomain von Links, die die Site verlassen.">
              <BarList empty="Keine ausgehenden Klicks." rows={rows(d.outbound)} />
            </Card>
          </div>
        )}
      </Section>
    </div>
  );
}

/* ------------------------------------------------------------------ */

interface FormRow {
  form: string;
  started: number;
  submitted: number;
  abandoned: number;
  conversion: number | null;
  abandonedAt: Array<{ field: string; count: number }>;
}

const FORM_LABELS: Record<string, string> = {
  contact: "Kontaktformular",
  newsletter: "Newsletter",
  login: "Anmeldung",
  checkout: "Kasse",
};

function FormsTab({ filter }: { filter: Filter }) {
  const forms = useReport<{ forms: FormRow[] }>("forms", filter);
  return (
    <Section report={forms}>
      {(d) =>
        d.forms.length === 0 ? (
          <p className="tds-empty">Im Zeitraum hat niemand ein markiertes Formular begonnen.</p>
        ) : (
          <div className="tds-grid-auto">
            {d.forms.map((f) => (
              <Card key={f.form} title={label(FORM_LABELS, f.form)}>
                <BarList
                  empty=""
                  max={f.started}
                  rows={[
                    { key: "started", label: "Begonnen", value: f.started },
                    { key: "submitted", label: "Abgeschickt", value: f.submitted, hint: pct(f.conversion) },
                    { key: "abandoned", label: "Abgebrochen", value: f.abandoned },
                  ]}
                />
                <h3>Abgebrochen nach Feld</h3>
                <p className="marginalia">Das zuletzt ausgefüllte Feld, nur sein Name, nie der Inhalt.</p>
                <BarList empty="Kein Abbruch." rows={f.abandonedAt.map((a) => ({ key: a.field, label: a.field, value: a.count }))} />
              </Card>
            ))}
          </div>
        )
      }
    </Section>
  );
}

function RetentionNote({ days }: { days?: number }) {
  if (!days) return null;
  return (
    <p className="marginalia">
      Einzelne Besuche werden {days} Tage gespeichert, danach bleiben nur anonyme Tagessummen. Besucher zählen in
      älteren Zeiträumen je Tag.
    </p>
  );
}
