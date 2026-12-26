// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { TOAST_EVENT } from "@tracht-digital-labs/tds-shared/toast";
import { cleanup, createEvent, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import KanbanBoard from "./KanbanBoard";

/**
 * The board writes to two modules. What must hold: a move reaches the right
 * route with the right status, never emails a customer, and is taken back when
 * the API refuses it.
 */

const API = "https://api.tracht-digital.de";
const TICKET = { id: 7, subject: "Login geht nicht", priority: "urgent", stage: "open", status_id: 1, from_name: "Max", created_at: "2026-12-20 10:00:00" };
const REQUEST = { id: 7, name: "Erika Muster", email: "e@example.de", company: "Muster KG", subject: null, excerpt: "Neue Website", status: "new", created_at: "2026-12-21 10:00:00" };
const STATUSES = [
  { id: 5, stage: "backlog" },
  { id: 1, stage: "open" },
  { id: 2, stage: "in_progress" },
  { id: 3, stage: "done" },
];

let calls: Array<{ url: string; method: string; body: unknown }>;
let answers: Record<string, { status: number; body: unknown }>;

beforeEach(() => {
  primeRuntimeConfig(null);
  calls = [];
  answers = {
    "GET /admin/tickets": { status: 200, body: { tickets: [TICKET] } },
    "GET /admin/ticket-statuses": { status: 200, body: { statuses: STATUSES } },
    "GET /contact/messages?status=open&limit=500": { status: 200, body: { messages: [REQUEST] } },
    "GET /contact/messages?status=handled&limit=100": { status: 200, body: { messages: [] } },
  };
  vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
    const method = init?.method ?? "GET";
    calls.push({ url, method, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
    const { status, body } = answers[`${method} ${url.replace(API, "")}`] ?? { status: 200, body: { ok: true } };
    return { ok: status < 300, status, json: async () => body } as Response;
  }));
});
afterEach(() => cleanup());

const column = (name: string) => screen.getByRole("region", { name });
const patches = () => calls.filter((c) => c.method === "PATCH");
const cardOf = (title: string) => screen.getByRole("link", { name: title }).closest("li")!;

function dragTo(title: string, target: Element) {
  const dataTransfer = { setData: vi.fn(), effectAllowed: "" };
  fireEvent.dragStart(cardOf(title), { dataTransfer });
  fireEvent.dragOver(target, { dataTransfer });
  fireEvent.drop(target, { dataTransfer });
}

async function loaded() {
  render(<KanbanBoard />);
  await screen.findByText("Login geht nicht");
}

describe("board", () => {
  it("shows tickets and requests side by side, newest first", async () => {
    await loaded();
    expect(within(column("Offen")).getAllByRole("link").map((a) => a.textContent)).toEqual(["Neue Website", "Login geht nicht"]);
    expect(within(column("Backlog")).getByText("Keine Karten")).toBeTruthy();
    expect(calls.every((c) => c.url.startsWith(API))).toBe(true);
    expect(screen.getByRole("link", { name: "Login geht nicht" }).getAttribute("href")).toBe("/tickets?id=7&from=board");
    expect(screen.getByRole("link", { name: "Neue Website" }).getAttribute("href")).toBe("/kontakt?id=7&from=board");
  });

  it("moves a dragged ticket without emailing the customer", async () => {
    await loaded();
    dragTo("Login geht nicht", column("Backlog"));
    expect(within(column("Backlog")).getByText("Login geht nicht")).toBeTruthy();
    await waitFor(() => expect(patches()).toHaveLength(1));
    expect(patches()[0]).toMatchObject({ url: `${API}/admin/tickets/7`, body: { status_id: 5, notify: false } });
  });

  it("moves a dragged request through its own route", async () => {
    await loaded();
    dragTo("Neue Website", column("In Bearbeitung"));
    await waitFor(() => expect(patches()).toHaveLength(1));
    expect(patches()[0]).toMatchObject({ url: `${API}/contact/messages/7`, body: { status: "in_progress" } });
  });

  it("sorts inside a column without touching the ticket's status", async () => {
    await loaded();
    const target = cardOf("Neue Website");
    target.getBoundingClientRect = () => ({ top: 100, height: 100 }) as DOMRect;
    fireEvent.dragStart(cardOf("Login geht nicht"), { dataTransfer: { setData: vi.fn() } });
    // jsdom drops clientY from drag events.
    const over = createEvent.dragOver(target);
    Object.defineProperty(over, "clientY", { value: 110 });
    fireEvent(target, over);
    fireEvent.drop(target);
    await waitFor(() => expect(patches()).toHaveLength(1));
    expect(Object.keys(patches()[0]!.body as object)).toEqual(["board_position"]);
    expect(within(column("Offen")).getAllByRole("link")[0]!.textContent).toBe("Login geht nicht");
  });

  it("moves with the select, for touch and keyboard", async () => {
    await loaded();
    await userEvent.selectOptions(screen.getByLabelText("„Neue Website“ verschieben"), "Erledigt");
    await waitFor(() => expect(patches()[0]).toMatchObject({ body: { status: "handled" } }));
    expect(within(column("Erledigt")).getByText("Neue Website")).toBeTruthy();
  });

  it("puts the card back and says so when the API refuses", async () => {
    answers["PATCH /admin/tickets/7"] = { status: 500, body: { error: "x" } };
    const toasts: string[] = [];
    const onToast = (e: Event) => toasts.push(JSON.stringify((e as CustomEvent).detail));
    window.addEventListener(TOAST_EVENT, onToast);
    await loaded();
    dragTo("Login geht nicht", column("Backlog"));
    await waitFor(() => expect(within(column("Offen")).getByText("Login geht nicht")).toBeTruthy());
    expect(toasts.join()).toContain("500");
    window.removeEventListener(TOAST_EVENT, onToast);
  });

  it("does not send a ticket to a column without a status", async () => {
    await loaded();
    dragTo("Login geht nicht", column("Wartet"));
    expect(within(column("Offen")).getByText("Login geht nicht")).toBeTruthy();
    expect(patches()).toHaveLength(0);
  });

  it("keeps the requests on screen when tickets fail to load", async () => {
    answers["GET /admin/tickets"] = { status: 403, body: { tickets: [TICKET] } };
    render(<KanbanBoard />);
    expect(await screen.findByText("Neue Website")).toBeTruthy();
    expect(screen.queryByText("Login geht nicht")).toBeNull();
    expect(screen.getByText(/Tickets konnten nicht geladen werden/)).toBeTruthy();
  });

  it("filters by kind and by text", async () => {
    await loaded();
    await userEvent.click(screen.getByRole("button", { name: "Tickets" }));
    expect(screen.queryByText("Neue Website")).toBeNull();
    await userEvent.click(screen.getByRole("button", { name: "Alle" }));
    await userEvent.type(screen.getByRole("searchbox"), "muster kg");
    expect(screen.queryByText("Login geht nicht")).toBeNull();
    expect(screen.getByText("Neue Website")).toBeTruthy();
  });
});
