// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { primeRuntimeConfig } from "@tracht-digital-labs/tds-shared/api";
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import WidgetBody from "./WidgetBody";

/** The "Neue Freelancer" widget: how many sign-ups are still marked new. */

beforeEach(() => {
  primeRuntimeConfig(null);
  vi.stubGlobal(
    "fetch",
    vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ new: 3 }) }) as Response),
  );
});

afterEach(() => cleanup());

describe("the widget", () => {
  it("reads its summary endpoint on the API host, with credentials", async () => {
    render(<WidgetBody />);
    await waitFor(() => expect(fetch).toHaveBeenCalled());
    const call = (fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0]!;
    expect(call[0]).toBe("https://api.tracht-digital.de/freelancer-pool/summary");
    expect(call[1]).toMatchObject({ credentials: "include" });
  });

  it("shows the count of new sign-ups", async () => {
    render(<WidgetBody />);
    expect(await screen.findByText("3")).toBeTruthy();
  });
});
