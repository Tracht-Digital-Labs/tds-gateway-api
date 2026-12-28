// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { primeRuntimeConfig, resetApiBase } from "@tracht-digital-labs/tds-shared/api";
import Dashboard from "./Dashboard";
import WidgetBody from "./WidgetBody";

const totals = { visits: 12, visitors: 10, returning: 3, pageviews: 30, bounceRate: 0.25, avgDurationMs: 65000 };
const series = [
  { day: "2026-10-08", visits: 5, pageviews: 12 },
  { day: "2026-10-09", visits: 7, pageviews: 18 },
];

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

beforeEach(() => {
  primeRuntimeConfig(null);
  resetApiBase();
  document.head.innerHTML = '<meta name="tds-api-base" content="https://api.test">';
});

afterEach(() => {
  cleanup();
  history.replaceState(null, "", "/");
});

describe("Dashboard", () => {
  it("loads the overview from the absolute API host and renders the KPIs", async () => {
    const fetchMock = vi.fn().mockResolvedValue(json({ totals, previous: { ...totals, visits: 6 }, series, retentionDays: 90 }));
    vi.stubGlobal("fetch", fetchMock);
    render(<Dashboard />);

    await screen.findByText("Besuche");
    const url = String(fetchMock.mock.calls[0]?.[0]);
    expect(url.startsWith("https://api.test/analytics/overview?")).toBe(true);
    expect(url).toContain("from=");
    expect(screen.getByText("+100 % zur Vorperiode")).toBeTruthy();
    expect(screen.getByRole("img", { name: /Besuche je Tag/ })).toBeTruthy();
  });

  it("shows a failed load in the flow, never as an empty statistic", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(json({ error: "Statistik ist nicht verfügbar (Datenbank)." }, 503)));
    render(<Dashboard />);
    expect((await screen.findByRole("alert")).textContent).toContain("nicht verfügbar");
    expect(screen.queryByText(/keine Besuche erfasst/)).toBeNull();
  });

  it("reloads with the chosen site", async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(json({ totals, previous: totals, series })));
    vi.stubGlobal("fetch", fetchMock);
    render(<Dashboard />);
    await screen.findByText("Besuche");
    fireEvent.change(screen.getByLabelText("Site"), { target: { value: "blog" } });
    await waitFor(() => expect(fetchMock.mock.calls.some((c) => String(c[0]).includes("site=blog"))).toBe(true));
  });

  it("renders the form funnel by field name", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockImplementation((url: string) =>
        Promise.resolve(
          String(url).includes("/forms")
            ? json({ forms: [{ form: "contact", started: 4, submitted: 1, abandoned: 3, conversion: 0.25, abandonedAt: [{ field: "message", count: 2 }, { field: "email", count: 1 }] }] })
            : json({ totals, previous: totals, series }),
        ),
      ),
    );
    render(<Dashboard />);
    fireEvent.click(screen.getByRole("tab", { name: "Formulare" }));
    expect(await screen.findByText("Kontaktformular")).toBeTruthy();
    expect(screen.getByText("message")).toBeTruthy();
  });
});

describe("Ranking", () => {
  const row = { site: "blog", path: "/seo", pageviews: 30, previousPageviews: 20, visits: 25, avgTimeMs: 95000, entries: 5, exitRate: 0.5, bounceRate: null };

  it("ranks the pages, switches to the time ranking and links each row to its page", async () => {
    history.replaceState(null, "", "/statistik?tab=pages&from=2026-11-01&to=2026-11-30");
    const fetchMock = vi.fn().mockImplementation(async (url: string) => String(url).includes("/scroll") ? json({ pages: [] }) : json({ pages: [row, { ...row, path: "/neu", previousPageviews: 0 }], total: 60, minTimed: 3 }));
    vi.stubGlobal("fetch", fetchMock);
    render(<Dashboard />);

    const link = await screen.findByRole("link", { name: "Statistik zu /seo (Blog)" });
    expect(link.getAttribute("href")).toBe("/statistik?from=2026-11-01&to=2026-11-30&site=blog&path=%2Fseo");
    expect(screen.getByText("+50 %")).toBeTruthy();
    expect(screen.getAllByText("1:35 min")).toHaveLength(2);
    expect(screen.getByText("Die ersten 2 von 60 Seiten.")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Längste Verweildauer" }));
    await waitFor(() => expect(fetchMock.mock.calls.some((c) => String(c[0]).includes("sort=time"))).toBe(true));
  });
});

describe("PageDetail", () => {
  const totals = { pageviews: 10, visits: 8, timed: 4, timeMs: 240000, avgTimeMs: 60000, entries: 3, exits: 2, exitRate: 0.2, bounceRate: 0.5 };
  const page = {
    path: "/seo", url: "https://blog.tracht-digital.de/seo", totals, previous: { ...totals, pageviews: 5 }, rank: 2, ranked: 40, series,
    reached: { "25": 0.9, "50": 0.6, "75": 0.4, "100": 0.1 }, sections: [{ key: "faq", count: 4, share: 0.4 }],
    channel: [{ key: "search", count: 6 }], ref: [], country: [], device: [], cta: [], outbound: [],
  };

  it("opens from another list by host and path", async () => {
    history.replaceState(null, "", "/statistik?host=blog.tracht-digital.de&path=%2Fseo");
    const fetchMock = vi.fn().mockImplementation(async () => json(page));
    vi.stubGlobal("fetch", fetchMock);
    render(<Dashboard />);

    expect(await screen.findByText(/Platz 2 von 40 Seiten/)).toBeTruthy();
    const url = new URL(String(fetchMock.mock.calls[0]?.[0]));
    expect(url.pathname).toBe("/analytics/page");
    expect([url.searchParams.get("host"), url.searchParams.get("path")]).toEqual(["blog.tracht-digital.de", "/seo"]);
    expect(screen.getByText("1:00 min")).toBeTruthy();
    expect(screen.getByText("+100 % zur Vorperiode")).toBeTruthy();
    expect(screen.getByText("Suchmaschine")).toBeTruthy();
  });

  it("says why a page has no numbers", async () => {
    history.replaceState(null, "", "/statistik?host=fremd.example&path=%2Fx");
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(json({ error: "Diese Site wird nicht gemessen." }, 404)));
    render(<Dashboard />);
    expect((await screen.findByRole("alert")).textContent).toContain("nicht gemessen");
  });
});

describe("WidgetBody", () => {
  it("shows the seven-day visits", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(json({ totals, series })));
    render(<WidgetBody />);
    expect(await screen.findByText("12")).toBeTruthy();
  });

  it("shows a dash, not a zero, when the API is down", async () => {
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("offline")));
    render(<WidgetBody />);
    expect(await screen.findByText("–")).toBeTruthy();
  });
});
