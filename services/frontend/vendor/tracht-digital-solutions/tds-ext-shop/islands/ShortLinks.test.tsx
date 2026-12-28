// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { resetCache } from "@tracht-digital-labs/tds-shared/data";
import ShortLinks from "./ShortLinks";

const LINK = { id: 4, slug: "hosting", label: "Hosting", target: "https://partner.test/?id=9", url: "https://shop.test/go/hosting", active: true, clicks: 12 };

let calls: Array<{ url: string; method: string; body: unknown }> = [];
let answer: { status: number; body: unknown } = { status: 200, body: { ok: true } };

beforeEach(() => {
  resetCache();
  primeRuntimeConfig(null);
  calls = [];
  answer = { status: 200, body: { ok: true } };
  vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
    const method = init?.method ?? "GET";
    calls.push({ url: String(url), method, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
    const hit = method === "GET" ? { status: 200, body: { links: [LINK] } } : answer;
    return new Response(JSON.stringify(hit.body), { status: hit.status });
  }));
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const change = () => calls.find((c) => c.method !== "GET");

describe("ShortLinks", () => {
  it("shows the article address and keeps every button in the group on the right", async () => {
    render(<ShortLinks />);
    const row = (await screen.findByText("https://shop.test/go/hosting")).closest("li")!;
    expect(calls[0]!.url).toMatch(/^https?:\/\/[^/]+\/shop\/links$/);
    const actions = row.lastElementChild!;
    expect(actions.className).toBe("tds-toolbar");
    for (const button of within(row).getAllByRole("button")) expect(actions.contains(button)).toBe(true);
  });

  it("creates a link", async () => {
    const u = userEvent.setup({ delay: null });
    render(<ShortLinks />);
    await screen.findByText("Hosting");
    await u.type(screen.getByLabelText("Bezeichnung"), "Domain");
    await u.type(screen.getByRole("textbox", { name: /Kürzel/ }), "domain");
    await u.type(screen.getByRole("textbox", { name: /Partner-Adresse/ }), "https://partner.test/d");
    await u.click(screen.getByRole("button", { name: "Anlegen" }));
    await waitFor(() => expect(change()).toMatchObject({ method: "POST", body: { slug: "domain", label: "Domain", target: "https://partner.test/d" } }));
  });

  it("keeps the slug fixed while editing, because articles carry it", async () => {
    const u = userEvent.setup({ delay: null });
    render(<ShortLinks />);
    await u.click(await screen.findByRole("button", { name: "Hosting bearbeiten" }));
    expect((screen.getByRole("textbox", { name: /Kürzel/ }) as HTMLInputElement).disabled).toBe(true);
    await u.click(screen.getByRole("button", { name: "Speichern" }));
    await waitFor(() => expect(change()?.body).toEqual({ label: "Hosting", target: LINK.target }));
    expect(change()!.url).toMatch(/\/shop\/links\/4$/);
  });

  it("shows the server's reason and keeps what was typed", async () => {
    answer = { status: 422, body: { error: "Amazon-Links gehören als Produkt in den Shop." } };
    const u = userEvent.setup({ delay: null });
    render(<ShortLinks />);
    await screen.findByText("Hosting");
    await u.type(screen.getByLabelText("Bezeichnung"), "Lampe");
    await u.type(screen.getByRole("textbox", { name: /Kürzel/ }), "lampe");
    await u.type(screen.getByRole("textbox", { name: /Partner-Adresse/ }), "https://amzn.to/x");
    await u.click(screen.getByRole("button", { name: "Anlegen" }));
    expect(await screen.findByText(/gehören als Produkt/)).toBeTruthy();
    expect((screen.getByLabelText("Bezeichnung") as HTMLInputElement).value).toBe("Lampe");
  });

  it("asks before deleting", async () => {
    const u = userEvent.setup({ delay: null });
    render(<ShortLinks />);
    await u.click(await screen.findByRole("button", { name: "Hosting löschen" }));
    expect(change()).toBeUndefined();
    await u.click(await screen.findByRole("button", { name: "Löschen" }));
    await waitFor(() => expect(change()?.method).toBe("DELETE"));
  });
});
