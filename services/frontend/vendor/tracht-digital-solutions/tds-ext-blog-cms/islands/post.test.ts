import { describe, expect, it } from "vitest";
import { filterArticles, groupArticles, NO_FILTER, slugFromTitle, type PostMeta } from "./post";

const post = (over: Partial<PostMeta>): PostMeta => ({
  slug: "a", lang: "de", title: "Titel", category: "seo", draft: 0, published_at: "2026-01-01", ...over,
});

const POSTS = [
  post({ slug: "website-kosten", lang: "en", title: "Website costs", cover_hint: "https://api.test/content/blog-media/x" }),
  post({ slug: "website-kosten", title: "Was kostet eine Website?", author_name: "Julian" }),
  post({ slug: "backup", title: "Backups prüfen", category: "it", draft: 1, published_at: null }),
  post({ slug: "termin", title: "Kommt noch", published_at: "2999-01-01 09:00:00" }),
];
const slugs = (filter: object) => filterArticles(groupArticles(POSTS), { ...NO_FILTER, ...filter }).map((a) => a.slug);

describe("groupArticles", () => {
  it("makes one article of its language versions, German first", () => {
    const [first, ...rest] = groupArticles(POSTS);
    expect(first).toMatchObject({ slug: "website-kosten", title: "Was kostet eine Website?", author: "Julian" });
    expect(first!.versions.map((v) => v.lang)).toEqual(["de", "en"]);
    expect(rest).toHaveLength(2);
  });

  it("shows the cover of any version, but not an old text hint", () => {
    expect(groupArticles(POSTS)[0]!.cover).toBe("https://api.test/content/blog-media/x");
    expect(groupArticles([post({ cover_hint: "Laptop auf Tisch" })])[0]!.cover).toBeNull();
  });
});

describe("filterArticles", () => {
  it("searches titles in both languages, slug and author, all words", () => {
    expect(slugs({ query: "costs" })).toEqual(["website-kosten"]);
    expect(slugs({ query: "julian kosten" })).toEqual(["website-kosten"]);
    expect(slugs({ query: "julian backup" })).toEqual([]);
  });

  it.each([
    ["draft", ["backup"]],
    ["scheduled", ["termin"]],
    ["published", ["website-kosten"]],
    ["untranslated", ["backup", "termin"]],
  ] as const)("filters by status %s", (status, expected) => {
    expect(slugs({ status })).toEqual(expected);
  });

  it("filters by category", () => {
    expect(slugs({ category: "it" })).toEqual(["backup"]);
  });
});

describe("slugFromTitle", () => {
  it.each([
    ["Was kostet eine Website?", "was-kostet-eine-website"],
    ["Größe & Maß: über Bäder", "groesse-mass-ueber-baeder"],
    ["  Café – neu  ", "cafe-neu"],
    ["???", ""],
  ])("%s", (title, slug) => {
    expect(slugFromTitle(title)).toBe(slug);
  });

  it("cuts a long title between words", () => {
    const slug = slugFromTitle("Warum eine langsame Website jeden Tag Anfragen kostet und was dagegen hilft");
    expect(slug.length).toBeLessThanOrEqual(64);
    expect(slug).toBe("warum-eine-langsame-website-jeden-tag-anfragen-kostet-und-was");
  });
});
