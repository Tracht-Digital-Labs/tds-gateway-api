// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { fitSize, insertBlock, shrinkImage } from "./blogMedia";

describe("insertBlock", () => {
  it("puts the image between two paragraphs", () => {
    expect(insertBlock("Eins.\n\nZwei.", "![a](b)", 5).text).toBe("Eins.\n\n![a](b)\n\nZwei.");
  });

  it("splits a paragraph at the cursor", () => {
    expect(insertBlock("EinsZwei", "![a](b)", 4).text).toBe("Eins\n\n![a](b)\n\nZwei");
  });

  it("leaves the cursor behind the image", () => {
    const { text, cursor } = insertBlock("", "![a](b)", 0);
    expect(text.slice(0, cursor)).toBe("![a](b)\n\n");
  });
});

describe("fitSize", () => {
  it("scales the longest edge down and keeps the ratio", () => {
    expect(fitSize(4000, 3000)).toEqual({ width: 1920, height: 1440 });
    expect(fitSize(3000, 4000)).toEqual({ width: 1440, height: 1920 });
  });

  it("never scales up", () => {
    expect(fitSize(800, 600)).toEqual({ width: 800, height: 600 });
  });
});

describe("shrinkImage", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  /** A browser that can encode only the given types and falls back to PNG, as the standard says. */
  function browser(...encoders: string[]) {
    vi.stubGlobal("createImageBitmap", vi.fn(async () => ({ width: 4000, height: 3000, close() {} })));
    vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue({ drawImage() {} } as never);
    vi.spyOn(HTMLCanvasElement.prototype, "toBlob").mockImplementation((done, type = "image/png") =>
      done(new Blob(["x"], { type: encoders.includes(type) ? type : "image/png" })));
  }

  it.each([
    ["a photo becomes WebP", ["image/webp", "image/jpeg"], "image/jpeg", "foto.webp", "image/webp"],
    ["without WebP a photo becomes JPEG, not a huge PNG", ["image/jpeg"], "image/jpeg", "foto.jpg", "image/jpeg"],
    ["without WebP a PNG keeps its transparency", ["image/jpeg"], "image/png", "foto.png", "image/png"],
  ])("%s", async (_rule, encoders, source, name, type) => {
    browser(...encoders);
    const result = await shrinkImage(new File(["x"], "foto.orig", { type: source }));
    expect([result.name, result.type]).toEqual([name, type]);
  });
});
