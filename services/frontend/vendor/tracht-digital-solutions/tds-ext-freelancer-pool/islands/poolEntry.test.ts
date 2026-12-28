import { describe, expect, it } from "vitest";
import { formatDate, linkLabel } from "./poolEntry";

describe("how a pool entry reads in the list", () => {
  it("shows the UTC timestamp as a German date", () => {
    expect(formatDate("2026-12-16 08:30:00")).toBe("16.12.2026");
  });

  it("keeps an unparseable date as it came", () => {
    expect(formatDate("gestern")).toBe("gestern");
  });

  it("names a link by host and path, without www and trailing slash", () => {
    expect(linkLabel("https://www.linkedin.com/in/erika-muster/")).toBe("linkedin.com/in/erika-muster");
    expect(linkLabel("https://github.com")).toBe("github.com");
  });
});
