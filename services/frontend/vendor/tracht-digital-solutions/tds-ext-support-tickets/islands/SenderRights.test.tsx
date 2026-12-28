// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import SenderRights from "./SenderRights";

/**
 * Who may open a ticket by email. Worth pinning: a grant that the stored rule
 * ignores must say so, a company is recognised by something, and withdrawing a
 * right asks first.
 */

type Reply = { status: number; body: unknown };
let replies: Record<string, Reply>;
let calls: Array<{ key: string; body: unknown }>;

const NS = "/admin/settings/support-tickets";
const rule = (mode: string, allowlist = "") => ({
  status: 200,
  body: { settings: [{ key: "ingest_mode", secret: false, value: mode }, { key: "ingest_allowlist", secret: false, value: allowlist }] },
});
const COMPANY = {
  id: 1, kind: "company", address: "mueller.de", name: null, company_id: 7, company_name: "Müller Bau", company_email: "info@mueller-bau.de",
};
const PERSON = {
  id: 2, kind: "person", address: "anna@example.de", name: "Anna Berg", company_id: null, company_name: null, company_email: null,
};

beforeEach(() => {
  primeRuntimeConfig(null);
  calls = [];
  replies = {
    [`GET ${NS}`]: rule("allowlist"),
    [`PUT ${NS}`]: { status: 200, body: {} },
    "GET /admin/tickets/senders": { status: 200, body: { senders: [COMPANY, PERSON] } },
    "POST /admin/tickets/senders": { status: 201, body: { id: 3 } },
    "DELETE /admin/tickets/senders/2": { status: 200, body: { ok: true } },
    "GET /admin/companies": { status: 200, body: { companies: [{ id: 7, name: "Müller Bau" }] } },
  };
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init?: RequestInit) => {
      const key = `${init?.method ?? "GET"} ${String(url).replace(/^https?:\/\/[^/]+/i, "")}`;
      calls.push({ key, body: typeof init?.body === "string" ? JSON.parse(init.body) : undefined });
      const reply = replies[key] ?? { status: 404, body: {} };
      return new Response(JSON.stringify(reply.body), { status: reply.status });
    }),
  );
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const sent = (key: string) => calls.find((c) => c.key === key)?.body;

describe("the list", () => {
  it("names each sender, what they are recognised by, and where tickets go", async () => {
    render(<SenderRights />);
    expect(await screen.findByText("info@mueller-bau.de · alle Adressen @mueller.de")).toBeTruthy();
    expect(screen.getByText("anna@example.de · ohne Firma")).toBeTruthy();
  });

  it("says when a company cannot be recognised by anything", async () => {
    replies["GET /admin/tickets/senders"] = {
      status: 200,
      body: { senders: [{ ...COMPANY, address: "", company_email: "" }] },
    };
    render(<SenderRights />);
    expect(await screen.findByText(/wird noch nicht erkannt/)).toBeTruthy();
  });

  it("withdraws a right only after asking", async () => {
    render(<SenderRights />);
    await userEvent.click(await screen.findByRole("button", { name: "Anna Berg: Recht entziehen" }));
    expect(sent("DELETE /admin/tickets/senders/2")).toBeUndefined();
    expect(calls.some((c) => c.key.startsWith("DELETE"))).toBe(false);
    const dialog = document.querySelector("dialog")!;
    await userEvent.click(within(dialog).getByText("Entziehen"));
    await waitFor(() => expect(calls.some((c) => c.key === "DELETE /admin/tickets/senders/2")).toBe(true));
  });
});

describe("the rule", () => {
  it("warns when the stored rule ignores the list, and switches it on request", async () => {
    replies[`GET ${NS}`] = rule("reply");
    render(<SenderRights />);
    await userEvent.click(await screen.findByRole("button", { name: "Berechtigte zulassen" }));
    await waitFor(() => expect(sent(`PUT ${NS}`)).toMatchObject({
      settings: expect.arrayContaining([{ key: "ingest_mode", secret: false, value: "allowlist" }]),
    }));
    await waitFor(() => expect(screen.queryByRole("button", { name: "Berechtigte zulassen" })).toBeNull());
  });

  it("keeps the entries of the old free-text list", async () => {
    replies[`GET ${NS}`] = rule("allowlist", "chef@kunde.de");
    render(<SenderRights />);
    expect(await screen.findByDisplayValue("chef@kunde.de")).toBeTruthy();
    await userEvent.click(screen.getByRole("button", { name: "Regel speichern" }));
    await waitFor(() => expect(sent(`PUT ${NS}`)).toMatchObject({
      settings: expect.arrayContaining([{ key: "ingest_allowlist", secret: false, value: "chef@kunde.de" }]),
    }));
  });
});

describe("adding a sender", () => {
  it("grants a company with its domain", async () => {
    render(<SenderRights />);
    await screen.findByRole("option", { name: "Müller Bau" });
    await userEvent.selectOptions(screen.getByRole("combobox", { name: "Art" }), "company");
    await userEvent.selectOptions(screen.getByRole("combobox", { name: "Firma" }), "7");
    await userEvent.type(screen.getByRole("textbox", { name: "Domain (optional)" }), "mueller.de");
    await userEvent.click(screen.getByRole("button", { name: "Eintragen" }));
    await waitFor(() => expect(sent("POST /admin/tickets/senders")).toEqual({
      kind: "company", address: "mueller.de", name: "", company_id: 7,
    }));
  });

  it("keeps the reason of a refusal at the form", async () => {
    replies["POST /admin/tickets/senders"] = { status: 422, body: { error: "Dieser Absender ist bereits eingetragen." } };
    render(<SenderRights />);
    await userEvent.type(await screen.findByRole("textbox", { name: "E-Mail-Adresse" }), "anna@example.de");
    await userEvent.click(screen.getByRole("button", { name: "Eintragen" }));
    expect(await screen.findByText(/bereits eingetragen/)).toBeTruthy();
  });

  it("offers people only when there is no company directory", async () => {
    replies["GET /admin/companies"] = { status: 404, body: {} };
    render(<SenderRights />);
    const company = (await screen.findByRole("option", { name: "Firma" })) as HTMLOptionElement;
    expect(company.disabled).toBe(true);
  });
});
