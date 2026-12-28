// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { cleanup, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import AdminTicketBoard from "./AdminTicketBoard";

/**
 * The admin panel's board. It exists because the portal board left admins with
 * an empty list, so the first rule is that it talks to `/admin/tickets`. The
 * second: an internal note must never go out as a reply, and a status change
 * (which can email the customer) needs a deliberate click.
 */

const API = "https://api.tracht-digital.de";

/** A contact-form ticket: it belongs to no company. */
const TICKET = {
  id: 9,
  customer_id: null,
  subject: "Kontaktanfrage von Erika Muster",
  type: "contact",
  source: "contact",
  status_id: 1,
  status_name: "Offen",
  status_color: "info",
  priority: "high",
  customer_action_required: 0,
  from_name: "Erika Muster",
  from_email: "erika@example.de",
  from_company: "Muster KG",
  created_at: "2026-10-07 14:05:00",
  updated_at: "2026-10-08 09:30:00",
};

const DETAIL = {
  ...TICKET,
  description: "Zeile eins\nZeile zwei",
  customer_action_note: null,
  comments: [
    { id: 1, author_type: "customer", body: "Bitte helfen", is_internal: 0, created_at: "2026-10-07 15:00:00" },
    { id: 2, author_type: "owner", body: "Erst Vertrag prüfen", is_internal: 1, created_at: "2026-10-07 16:00:00" },
  ],
  attachments: [{ id: 3, filename: "log.txt", size_bytes: 12, created_at: "2026-10-07 14:06:00" }],
};

const STATUSES = [
  { id: 1, name: "Offen" },
  { id: 2, name: "Gelöst" },
];

let calls: Array<{ url: string; method: string; body: unknown }> = [];
let answers: Record<string, { status: number; body: unknown }> = {};

beforeEach(() => {
  primeRuntimeConfig(null);
  calls = [];
  answers = {
    "GET /admin/tickets": { status: 200, body: { tickets: [TICKET] } },
    "GET /admin/tickets/9": { status: 200, body: DETAIL },
    "GET /admin/ticket-statuses": { status: 200, body: { statuses: STATUSES } },
  };
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init?: RequestInit) => {
      const method = init?.method ?? "GET";
      calls.push({ url, method, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
      const { status, body } = answers[`${method} ${url.replace(API, "")}`] ?? { status: 200, body: {} };
      return { ok: status < 300, status, json: async () => body } as Response;
    }),
  );
});

afterEach(() => cleanup());

const sent = (method: string) => calls.filter((c) => c.method === method);

async function openTicket() {
  const u = userEvent.setup({ delay: null });
  render(<AdminTicketBoard />);
  await u.click(await screen.findByRole("button", { name: `${TICKET.subject} öffnen` }));
  await screen.findByRole("heading", { name: TICKET.subject });
  return u;
}

describe("the admin list", () => {
  it("reads every ticket from the admin route on the API host", async () => {
    render(<AdminTicketBoard />);
    await screen.findByRole("button", { name: `${TICKET.subject} öffnen` });
    expect(calls.map((c) => c.url)).toEqual([`${API}/admin/tickets`]);
  });

  it("shows sender, type, priority and both dates", async () => {
    render(<AdminTicketBoard />);
    const row = (await screen.findByRole("button", { name: `${TICKET.subject} öffnen` })).closest("li")!;
    for (const text of ["Erika Muster", "Kontaktanfrage", "Priorität Hoch", "07.10.2026, 14:05", "08.10.2026, 09:30"]) {
      expect(within(row).getByText(text)).toBeTruthy();
    }
  });

  it("says a failed load failed instead of claiming there are no tickets", async () => {
    answers["GET /admin/tickets"] = { status: 500, body: { tickets: [TICKET] } };
    render(<AdminTicketBoard />);
    expect((await screen.findByRole("alert")).textContent).toContain("HTTP 500");
    expect(screen.queryByText("Keine Tickets vorhanden.")).toBeNull();
    expect(screen.queryByRole("button", { name: TICKET.subject })).toBeNull();
  });
});

describe("an opened ticket", () => {
  it("opens a ticket that belongs to no company and shows who wrote it", async () => {
    await openTicket();
    expect(screen.getByRole("link", { name: "erika@example.de" }).getAttribute("href")).toBe("mailto:erika@example.de");
    expect(screen.getByText("Muster KG")).toBeTruthy();
    expect(screen.getByText("Kontaktformular")).toBeTruthy();
  });

  it("downloads attachments through the admin route", async () => {
    answers["GET /admin/tickets/9/attachments/3"] = { status: 404, body: {} };
    const u = await openTicket();
    await u.click(screen.getByRole("button", { name: "log.txt herunterladen" }));
    await waitFor(() => expect(calls.map((c) => c.url)).toContain(`${API}/admin/tickets/9/attachments/3`));
  });

  it("puts the owner on the reader's side and marks internal notes", async () => {
    await openTicket();
    const customer = screen.getByText("Bitte helfen").closest("li")!;
    const owner = screen.getByText("Erst Vertrag prüfen").closest("li")!;
    expect(customer.className).toContain("tds-thread__item--other");
    expect(owner.className).toContain("tds-thread__item--own");
    expect(within(customer).getByText("Erika Muster")).toBeTruthy();
    expect(within(customer).getByText("07.10.2026, 15:00")).toBeTruthy();
    expect(within(customer).queryByText("Intern")).toBeNull();
    expect(within(owner).getByText("Intern")).toBeTruthy();
  });
});

describe("answering", () => {
  it("sends a public reply unless the note is marked internal", async () => {
    const u = await openTicket();
    await u.type(screen.getByLabelText("Antwort"), "Danke");
    await u.click(screen.getByRole("button", { name: "Senden" }));
    await waitFor(() => expect(sent("POST")).toHaveLength(1));
    expect(sent("POST")[0]).toMatchObject({
      url: `${API}/admin/tickets/9/comments`,
      body: { body: "Danke", is_internal: false },
    });
  });

  it("sends an internal note as internal", async () => {
    const u = await openTicket();
    await u.click(screen.getByRole("checkbox", { name: /Interne Notiz/ }));
    await u.type(screen.getByRole("textbox"), "Nur für uns");
    await u.click(screen.getByRole("button", { name: "Notiz speichern" }));
    await waitFor(() => expect(sent("POST")).toHaveLength(1));
    expect(sent("POST")[0]!.body).toEqual({ body: "Nur für uns", is_internal: true });
  });
});

describe("changing the status", () => {
  it("saves only on the button, never on selection", async () => {
    const u = await openTicket();
    const save = (await screen.findByRole("button", { name: "Status speichern" })) as HTMLButtonElement;
    expect(save.disabled).toBe(true);
    await u.selectOptions(screen.getByLabelText("Status ändern"), "2");
    expect(sent("PATCH")).toHaveLength(0);
    await u.click(save);
    await waitFor(() => expect(sent("PATCH")).toHaveLength(1));
    expect(sent("PATCH")[0]).toMatchObject({ url: `${API}/admin/tickets/9`, body: { status_id: 2 } });
  });
});

describe("a link from the board", () => {
  afterEach(() => window.history.replaceState(null, "", "/"));

  it("opens the named ticket and leads back to the board", async () => {
    window.history.replaceState(null, "", "/tickets?id=9&from=board");
    render(<AdminTicketBoard />);
    const back = await screen.findByRole("link", { name: "← Zum Board" });
    expect(back.getAttribute("href")).toBe("/board");
    expect(screen.getByText(/Zeile eins/)).toBeTruthy();
  });

  it("returns to the list when the link did not come from the board", async () => {
    window.history.replaceState(null, "", "/tickets?id=9");
    render(<AdminTicketBoard />);
    await userEvent.click(await screen.findByRole("button", { name: "← Zurück" }));
    expect(window.location.search).toBe("");
  });
});
