// @vitest-environment jsdom
import { afterEach, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import TicketSettingsTabs from "./TicketSettingsTabs";

const mounted = vi.hoisted(() => [] as string[]);
const panel = vi.hoisted(() => (name: string) => ({
  default: () => {
    mounted.push(name);
    return <input aria-label={name} />;
  },
}));
vi.mock("./ImapSettings", () => panel("Postfachfeld"));
vi.mock("./SenderRights", () => panel("Rechtefeld"));
vi.mock("./AutoReplySettings", () => panel("Antwortfeld"));
vi.mock("./NotificationSettings", () => panel("Meldungsfeld"));

afterEach(cleanup);

it("loads a tab when it is opened and keeps what was typed in the others", async () => {
  render(<TicketSettingsTabs />);
  expect(mounted).toEqual(["Postfachfeld"]);
  await userEvent.type(screen.getByLabelText("Postfachfeld"), "imap");
  await userEvent.click(screen.getByRole("tab", { name: "Berechtigungen" }));
  expect(mounted).toContain("Rechtefeld");
  expect(mounted).not.toContain("Antwortfeld");
  await userEvent.click(screen.getByRole("tab", { name: "Postfach" }));
  expect(screen.getByLabelText<HTMLInputElement>("Postfachfeld").value).toBe("imap");
});
