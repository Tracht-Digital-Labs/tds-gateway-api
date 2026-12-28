import { useState } from "react";
import { Tabs } from "@tracht-digital-labs/tds-shared/components";
import { delta, duration, num, pageHref, pct, siteLabel, type Filter } from "./lib";
import { Card, Section, useReport } from "./parts";

type Sort = "views" | "time" | "entries";

const SORTS: Array<[Sort, string]> = [
  ["views", "Meiste Aufrufe"],
  ["time", "Längste Verweildauer"],
  ["entries", "Meiste Einstiege"],
];

interface PageRow {
  site: string;
  path: string;
  pageviews: number;
  previousPageviews: number;
  visits: number;
  avgTimeMs: number | null;
  entries: number;
  exitRate: number | null;
  bounceRate: number | null;
}

interface Pages {
  pages: PageRow[];
  total: number;
  minTimed: number;
}

/** The most read pages; every row leads to the statistics of that page. */
export default function Ranking({ filter }: { filter: Filter }) {
  const [sort, setSort] = useState<Sort>("views");
  const report = useReport<Pages>("pages", filter, `sort=${sort}`);
  return (
    <Card
      title="Top-Seiten"
      note="Ø Zeit: wie lange die Seite je Besuch sichtbar war, nur aus Besuchen mit gemessener Zeit. Ausstiegsquote: Anteil der Aufrufe, nach denen der Besuch endete. Absprungrate: Besuche, die hier begannen und nach dieser Seite endeten."
    >
      <Tabs label="Rangliste nach" idPrefix="ranking" tabs={SORTS} value={sort} onChange={setSort} />
      <Section report={report}>
        {(d) =>
          d.pages.length === 0 ? (
            <p className="tds-empty">
              {sort === "time"
                ? `Noch keine Seite mit mindestens ${d.minTimed} Besuchen mit gemessener Zeit.`
                : "Keine Seitenaufrufe im Zeitraum."}
            </p>
          ) : (
            <>
              <table className="tds-table" tabIndex={0} role="region" aria-label="Top-Seiten">
                <thead>
                  <tr>
                    <th scope="col">Rang</th>
                    <th scope="col">Seite</th>
                    <th scope="col">Aufrufe</th>
                    <th scope="col">Zur Vorperiode</th>
                    <th scope="col">Besuche</th>
                    <th scope="col">Ø Zeit</th>
                    <th scope="col">Einstiege</th>
                    <th scope="col">Ausstiegsquote</th>
                    <th scope="col">Absprungrate</th>
                    {/* No `.sr-only` here: absolutely positioned, it widens the page past the scrolling table. */}
                    <th scope="col" aria-label="Details" />
                  </tr>
                </thead>
                <tbody>
                  {d.pages.map((p, i) => (
                    <tr key={`${p.site}${p.path}`}>
                      <td>{i + 1}</td>
                      <td style={{ overflowWrap: "anywhere", minWidth: "11rem" }}>
                        {p.path}
                        {filter.site ? null : <span className="marginalia"> · {siteLabel(p.site)}</span>}
                      </td>
                      <td>{num(p.pageviews)}</td>
                      <td>{change(p)}</td>
                      <td>{num(p.visits)}</td>
                      <td style={{ whiteSpace: "nowrap" }}>{duration(p.avgTimeMs)}</td>
                      <td>{num(p.entries)}</td>
                      <td>{pct(p.exitRate)}</td>
                      <td>{pct(p.bounceRate)}</td>
                      <td>
                        <a
                          className="btn btn-ghost text-xs"
                          href={pageHref({ ...filter, site: p.site }, p.path)}
                          aria-label={`Statistik zu ${p.path} (${siteLabel(p.site)})`}
                        >
                          Statistik
                        </a>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
              {d.total > d.pages.length ? (
                <p className="marginalia">
                  Die ersten {num(d.pages.length)} von {num(d.total)} Seiten.
                </p>
              ) : null}
            </>
          )
        }
      </Section>
    </Card>
  );
}

function change(p: PageRow): string {
  const d = delta(p.pageviews, p.previousPageviews);
  return d === null ? "neu" : `${d > 0 ? "+" : ""}${pct(d)}`;
}
