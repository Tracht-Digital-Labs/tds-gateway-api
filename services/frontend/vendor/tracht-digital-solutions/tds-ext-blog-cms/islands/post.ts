import type { PostAnswer } from "./postAnswer";
import { isScheduled } from "./schedule";

/** One language version of an article, as the panel's list route returns it. */
export interface PostMeta {
  slug: string;
  lang: string;
  title: string;
  category?: string;
  cover_hint?: string | null;
  draft: number | boolean;
  machine_translated?: number | boolean;
  author_name?: string | null;
  published_at: string | null;
}

/** An article: its language versions share the slug. */
export interface Article {
  slug: string;
  title: string;
  category: string;
  cover: string | null;
  author: string | null;
  versions: PostMeta[];
}

export interface PostDraft extends PostAnswer {
  slug: string;
  lang: string;
  category: string;
  title: string;
  excerpt: string;
  meta_description: string;
  tags: string;
  cover_hint: string;
  body: string;
  author_id: number;
  draft: boolean;
  /** `datetime-local` value in Berlin time; "" = keep the stored date, or now on first publication. */
  published_at: string;
}

export const EMPTY_POST: PostDraft = {
  slug: "",
  lang: "de",
  category: "allgemein",
  title: "",
  excerpt: "",
  meta_description: "",
  tags: "",
  short_answer: "",
  related_product: "",
  faq: [],
  cover_hint: "",
  body: "",
  author_id: 0,
  draft: true,
  published_at: "",
};

export const LANGS = ["de", "en"] as const;

export const isImageUrl = (value: string | null | undefined): value is string => /^https?:\/\//.test(value ?? "");

/** Group the language versions of each article; German leads. The API's order is kept. */
export function groupArticles(posts: readonly PostMeta[]): Article[] {
  const bySlug = new Map<string, PostMeta[]>();
  for (const post of posts) bySlug.set(post.slug, [...(bySlug.get(post.slug) ?? []), post]);
  return [...bySlug].map(([slug, found]) => {
    const versions = found.sort((a, b) => a.lang.localeCompare(b.lang));
    const lead = versions[0]!;
    return {
      slug,
      title: lead.title,
      category: lead.category ?? "",
      cover: versions.map((v) => v.cover_hint).find(isImageUrl) ?? null,
      author: lead.author_name ?? null,
      versions,
    };
  });
}

export type StatusFilter = "all" | "published" | "scheduled" | "draft" | "untranslated";

export interface ArticleFilter {
  query: string;
  status: StatusFilter;
  category: string;
}

export const NO_FILTER: ArticleFilter = { query: "", status: "all", category: "" };

const statusOf = (post: PostMeta): StatusFilter =>
  isScheduled(post) ? "scheduled" : post.draft ? "draft" : "published";

/** The articles that match every part of the filter; one matching language version is enough. */
export function filterArticles(articles: readonly Article[], { query, status, category }: ArticleFilter): Article[] {
  const words = query.toLowerCase().split(/\s+/).filter(Boolean);
  return articles.filter((article) => {
    if (category !== "" && !article.versions.some((v) => v.category === category)) return false;
    if (status === "untranslated" && article.versions.length > 1) return false;
    if (status !== "all" && status !== "untranslated" && !article.versions.some((v) => statusOf(v) === status)) return false;
    const text = [article.slug, article.author, ...article.versions.map((v) => v.title)].join(" ").toLowerCase();
    return words.every((word) => text.includes(word));
  });
}

/** A slug from a title: umlauts spelled out, at most 64 characters, cut between words. */
export function slugFromTitle(title: string): string {
  const spelled = title
    .toLowerCase()
    .replaceAll("ä", "ae")
    .replaceAll("ö", "oe")
    .replaceAll("ü", "ue")
    .replaceAll("ß", "ss")
    .normalize("NFD")
    .replace(/[^a-z0-9\s-]/g, "")
    .replace(/[\s-]+/g, "-")
    .replace(/^-|-$/g, "");
  if (spelled.length <= 64) return spelled;
  const cut = spelled.slice(0, 65);
  return cut.slice(0, cut.lastIndexOf("-") > 0 ? cut.lastIndexOf("-") : 64);
}
