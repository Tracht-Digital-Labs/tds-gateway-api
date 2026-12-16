// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import PoolList from "./PoolList";

const ERIKA = {
  id: 7,
  name: "Erika Muster",
  email: "erika@example.org",
  phone: "+49 40 123456",
  location: "Hamburg",
  work_mode: "both",
  skills: "React, TypeScript",
  message: null,
  links: ["https://www.linkedin.com/in/erika-muster"],
  lang: "de",
  status: "new",
  note: null,
  consent_at: "2026-12-16 08:30:00",
  consent_version: "2026-12-16",
  created_at: "2026-12-16 08:30:00",
};

type Call = { url: string; method: string; body?: unknown };
let calls: Call[] = [];
let listReply: { status: number; body?: unknown } | "offline" = { status: 200, body: { entries: [ERIKA] } };

beforeEach(() => {
  primeRuntimeConfig(null);
  calls = [];
  listReply = { status: 200, body: { entries: [ERIKA] } };
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init?: RequestInit) => {
      const method = init?.method ?? "GET";
      calls.push({ url, method, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
      if (method === "GET") {
        if (listReply === "offline") throw new TypeError("Failed to fetch");
        const r = listReply;
        return { ok: r.status < 300, status: r.status, json: async () => r.body ?? {} } as Response;
      }
      return { ok: true, status: 200, json: async () => ({ ok: true }) } as Response;
    }),
  );
});

afterEach(() => cleanup());

const path = (url: string) => new URL(url).pathname + new URL(url).search;

describe("the pool list", () => {
  it("loads the new sign-ups first", async () => {
    render(<PoolList />);
    expect(await screen.findByText("Erika Muster")).toBeTruthy();
    expect(path(calls[0]!.url)).toBe("/freelancer-pool/entries?status=new");
  });

  it("shows where each profile link goes and the consent date", async () => {
    render(<PoolList />);
    const link = await screen.findByRole("link", { name: "linkedin.com/in/erika-muster" });
    expect(link.getAttribute("rel")).toContain("noopener");
    expect(screen.getByText(/Einwilligung am 16\.12\.2026/)).toBeTruthy();
  });

  it("says so when the list cannot be loaded instead of showing an empty pool", async () => {
    listReply = "offline";
    render(<PoolList />);
    expect(await screen.findByText("Der Freelancer-Pool konnte nicht geladen werden.")).toBeTruthy();
  });

  it("changes the status with PATCH", async () => {
    const u = userEvent.setup();
    render(<PoolList />);
    await u.selectOptions(await screen.findByLabelText("Status"), "contacted");
    await waitFor(() => expect(calls.some((c) => c.method === "PATCH")).toBe(true));
    const patch = calls.find((c) => c.method === "PATCH")!;
    expect(path(patch.url)).toBe("/freelancer-pool/entries/7");
    expect(patch.body).toEqual({ status: "contacted" });
  });

  it("deletes only after the confirmation", async () => {
    const u = userEvent.setup();
    render(<PoolList />);
    await u.click(await screen.findByRole("button", { name: "Löschen" }));
    expect(calls.some((c) => c.method === "DELETE")).toBe(false);
    await u.click(screen.getByRole("button", { name: "Endgültig löschen" }));
    await waitFor(() => expect(calls.some((c) => c.method === "DELETE" && path(c.url) === "/freelancer-pool/entries/7")).toBe(true));
  });
});
