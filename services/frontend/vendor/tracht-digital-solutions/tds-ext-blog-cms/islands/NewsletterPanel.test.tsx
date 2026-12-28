// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { cleanup, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { resetCache } from "@tracht-digital-labs/tds-shared/data";
import NewsletterPanel from "./NewsletterPanel";

type Answer = { status?: number; body?: unknown };

/** `"METHOD /path"` → answers in order; the last one repeats. */
let answers: Record<string, Answer[]>;
let calls: Array<{ key: string; url: string; body: unknown }>;

const NL = "/blogs/ratgeber/newsletter";
const SUBSCRIBERS = `GET ${NL}/subscribers`;
const NONE = { queued: 0, sending: 0, sent: 0, failed: 0, unclear: 0 };
const issue = (over: object) => ({
  id: 7, lang: "de", subject: "Januar", intro: "Hallo", post_slugs: ["backup"], status: "draft",
  created_at: "2026-12-01 10:00:00", sent_at: null, deliveries: NONE, ...over,
});

beforeEach(() => {
  resetCache();
  primeRuntimeConfig(null);
  calls = [];
  answers = {
    "GET /newsletter/blogs": [{ body: { blogs: [{ blog_key: "ratgeber", name: "Ratgeber" }] } }],
    [SUBSCRIBERS]: [{
      body: {
        subscribers: [{ id: 3, email: "a@example.org", lang: "de", status: "confirmed", created_at: "2026-12-01 10:00:00", confirmed_at: "2026-12-01 10:05:00" }],
        matching: 1,
        counts: { confirmed: 41, pending: 2, confirmed_de: 40, confirmed_en: 1 },
      },
    }],
    [`GET ${NL}/posts`]: [{ body: { posts: [{ slug: "backup", lang: "de", title: "Backup" }, { slug: "backup", lang: "en", title: "Backups" }] } }],
    [`GET ${NL}/issues`]: [{ body: { issues: [issue({})] } }],
  };
  vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
    const key = `${init?.method ?? "GET"} ${String(url).replace(/^https?:\/\/[^/]+/i, "")}`;
    calls.push({ key, url, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
    const queue = answers[key] ?? [{ status: 404 }];
    const { status = 200, body = {} } = queue.length > 1 ? queue.shift()! : queue[0]!;
    return new Response(JSON.stringify(body), { status });
  }));
});

afterEach(cleanup);

const called = (key: string) => calls.filter((c) => c.key === key);
const user = userEvent.setup({ delay: null });
const click = async (name: string | RegExp) => user.click(await screen.findByRole("button", { name }));
const openIssues = async () => user.click(await screen.findByRole("tab", { name: "Ausgaben" }));
const confirmDialog = async (name: string) =>
  user.click(within(await screen.findByRole("dialog")).getByRole("button", { name }));

it("asks the API host, not the panel's own", async () => {
  render(<NewsletterPanel />);
  await screen.findByText("a@example.org");
  expect(calls[0]!.url).toBe("https://api.tracht-digital.de/newsletter/blogs");
});

it("removes a subscriber only after the confirmation", async () => {
  answers[`DELETE ${NL}/subscribers/3`] = [{}];
  render(<NewsletterPanel />);
  await click("a@example.org austragen");
  expect(called(`DELETE ${NL}/subscribers/3`)).toHaveLength(0);
  await confirmDialog("Austragen");
  await waitFor(() => expect(called(`DELETE ${NL}/subscribers/3`)).toHaveLength(1));
  await waitFor(() => expect(called(SUBSCRIBERS).length).toBeGreaterThan(1));
});

it("searches on the server", async () => {
  render(<NewsletterPanel />);
  await user.type(await screen.findByRole("searchbox"), "a+b@x");
  await click("Suchen");
  await waitFor(() => expect(called(`${SUBSCRIBERS}?q=a%2Bb%40x`)).toHaveLength(1));
});

it("names the recipients, then sends batch after batch until nobody is left", async () => {
  answers[`POST ${NL}/issues/7/start`] = [{ body: { remaining: 40 } }];
  answers[`POST ${NL}/issues/7/batch`] = [{ body: { sent: 20, failed: 0, remaining: 20 } }, { body: { sent: 20, failed: 0, remaining: 0 } }];
  render(<NewsletterPanel />);
  await openIssues();
  await click("Versenden");
  expect((await screen.findByRole("dialog")).textContent).toContain("an 40 bestätigte Abonnenten");
  expect(called(`POST ${NL}/issues/7/start`)).toHaveLength(0);
  await confirmDialog("Versenden");
  await waitFor(() => expect(called(`POST ${NL}/issues/7/batch`)).toHaveLength(2));
  expect(called(`POST ${NL}/issues/7/start`)).toHaveLength(1);
});

it("continues an interrupted issue without starting it again", async () => {
  answers[`GET ${NL}/issues`] = [{ body: { issues: [issue({ status: "sending", deliveries: { ...NONE, sent: 20, queued: 5 } })] } }];
  answers[`POST ${NL}/issues/7/batch`] = [{ body: { sent: 5, failed: 0, remaining: 0 } }];
  render(<NewsletterPanel />);
  await openIssues();
  await click("Versand fortsetzen");
  await waitFor(() => expect(called(`POST ${NL}/issues/7/batch`)).toHaveLength(1));
  expect(called(`POST ${NL}/issues/7/start`)).toHaveLength(0);
});

it("stops when the mail server refuses a whole batch", async () => {
  answers[`POST ${NL}/issues/7/start`] = [{ body: { remaining: 40 } }];
  answers[`POST ${NL}/issues/7/batch`] = [{ body: { sent: 0, failed: 20, remaining: 20 } }];
  render(<NewsletterPanel />);
  await openIssues();
  await click("Versenden");
  await confirmDialog("Versenden");
  await screen.findByText(/hat alle E-Mails abgelehnt/);
  expect(called(`POST ${NL}/issues/7/batch`)).toHaveLength(1);
});

it("says where to set up a missing mail server", async () => {
  answers[`POST ${NL}/issues/7/start`] = [{ status: 503, body: { error: "x", code: "mailer" } }];
  render(<NewsletterPanel />);
  await openIssues();
  await click("Versenden");
  await confirmDialog("Versenden");
  await screen.findByText(/kein E-Mail-Versand eingerichtet/);
});

it("saves a new issue once and tests the saved one", async () => {
  answers[`POST ${NL}/issues`] = [{ status: 201, body: { id: 9 } }];
  answers[`PUT ${NL}/issues/9`] = [{}];
  answers[`POST ${NL}/issues/9/test`] = [{}];
  render(<NewsletterPanel />);
  await openIssues();
  await click("Neue Ausgabe");
  await click("Entwurf speichern");
  await screen.findByText(/Bitte geben Sie einen Betreff an/);

  await user.type(screen.getByLabelText("Betreff"), "Februar");
  await user.click(await screen.findByRole("checkbox", { name: "Backup" }));
  expect(screen.queryByRole("checkbox", { name: "Backups" })).toBeNull();
  await user.type(screen.getByLabelText("Adresse für die Testmail"), "ich@example.org");
  await click("Speichern und Testmail senden");
  await waitFor(() => expect(called(`POST ${NL}/issues/9/test`)[0]?.body).toEqual({ email: "ich@example.org" }));
  expect(called(`POST ${NL}/issues`)[0]?.body).toEqual({ lang: "de", subject: "Februar", intro: "", post_slugs: ["backup"] });

  await waitFor(() => expect((screen.getByRole("button", { name: "Entwurf speichern" }) as HTMLButtonElement).disabled).toBe(false));
  await click("Entwurf speichern");
  await waitFor(() => expect(called(`PUT ${NL}/issues/9`)).toHaveLength(1));
  expect(called(`POST ${NL}/issues`)).toHaveLength(1);
});
