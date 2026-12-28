// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import AutoReplySettings from "./AutoReplySettings";

/** The automatic replies: a text equal to its default is not stored, and a missing mailer is named. */

const DEFAULTS = {
  autoreply_text_new: "Vorgabe neu",
  autoreply_text_reply: "Vorgabe Antwort",
  autoreply_text_rejected: "Vorgabe Absage",
  autoreply_signature: "Vorgabe Gruß",
};
let calls: Array<{ key: string; body: Record<string, unknown> }>;
let mailer: boolean;

beforeEach(() => {
  primeRuntimeConfig(null);
  calls = [];
  mailer = true;
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init?: RequestInit) => {
      const key = `${init?.method ?? "GET"} ${String(url).replace(/^https?:\/\/[^/]+/i, "")}`;
      calls.push({ key, body: typeof init?.body === "string" ? JSON.parse(init.body) : {} });
      const body = key === "GET /admin/tickets/autoreply"
        ? { texts: { ...DEFAULTS, autoreply_text_new: "Eigener Text" }, defaults: DEFAULTS, mailer_configured: mailer }
        : { settings: { notify_admin_on_new: true, autoreply_on_new: true, autoreply_on_reply: true, autoreply_on_rejected: false } };
      return new Response(JSON.stringify(body), { status: 200 });
    }),
  );
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const sent = (key: string) => calls.find((c) => c.key === key)?.body;

describe("AutoReplySettings", () => {
  it("stores own wording and leaves a default text empty", async () => {
    render(<AutoReplySettings />);
    await screen.findByDisplayValue("Eigener Text");
    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));
    await waitFor(() => expect(sent("PUT /admin/settings/support-tickets")).toEqual({
      settings: [
        { key: "autoreply_text_new", secret: false, value: "Eigener Text" },
        { key: "autoreply_text_reply", secret: false, value: "" },
        { key: "autoreply_text_rejected", secret: false, value: "" },
        { key: "autoreply_signature", secret: false, value: "" },
      ],
    }));
  });

  it("sends its own switches only", async () => {
    render(<AutoReplySettings />);
    await userEvent.click(await screen.findByRole("checkbox", { name: "Absender ohne Berechtigung informieren" }));
    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));
    await waitFor(() => expect(sent("PUT /admin/ticket-settings")).toEqual({
      autoreply_on_new: true,
      autoreply_on_reply: true,
      autoreply_on_rejected: true,
    }));
  });

  it("says when no mail can go out", async () => {
    mailer = false;
    render(<AutoReplySettings />);
    expect(await screen.findByText(/E-Mail-Versand ist nicht eingerichtet/)).toBeTruthy();
  });
});
