import { describe, expect, it } from "vitest";
import { berlinNow, formatSchedule, isScheduled, toLocalInput } from "./schedule";

describe("berlinNow", () => {
  it("reads the Berlin clock, not the browser's, across daylight saving", () => {
    expect(berlinNow(new Date("2026-12-11T20:30:00Z"))).toBe("2026-12-11 21:30:00");
    expect(berlinNow(new Date("2026-07-01T07:00:00Z"))).toBe("2026-07-01 09:00:00");
  });
});

describe("isScheduled", () => {
  const now = "2026-12-11 21:30:00";

  it("is true only for a published post dated later", () => {
    expect(isScheduled({ draft: 0, published_at: "2026-12-12 09:00:00" }, now)).toBe(true);
    expect(isScheduled({ draft: 0, published_at: "2026-12-11 08:00:00" }, now)).toBe(false);
  });

  it("is false for a draft, whatever its date", () => {
    expect(isScheduled({ draft: 1, published_at: "2026-12-12 09:00:00" }, now)).toBe(false);
    expect(isScheduled({ draft: 0, published_at: null }, now)).toBe(false);
  });

  it("treats the current minute as live, matching the API's <= comparison", () => {
    expect(isScheduled({ draft: false, published_at: "2026-12-11 21:30:00" }, now)).toBe(false);
  });
});

describe("toLocalInput / formatSchedule", () => {
  it("round-trips the stored format into the date-time field", () => {
    expect(toLocalInput("2026-12-12 09:00:00")).toBe("2026-12-12T09:00");
    expect(toLocalInput(null)).toBe("");
  });

  it("formats German day.month.year, time", () => {
    expect(formatSchedule("2026-12-12T09:05")).toBe("12.12.2026, 09:05");
  });
});
