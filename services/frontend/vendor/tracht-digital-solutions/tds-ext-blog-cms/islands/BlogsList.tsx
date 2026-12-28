import { useMemo, useState } from "react";
import { Alert, Spinner, TabPanel, Tabs, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedItem, AnimatedList, Collapse, Presence, TabIndicator } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { invalidate, staleClass, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { PageStats, usePageStats, type StatsPage } from "@tracht-digital-labs/tds-shared/admin";
import AuthorManager, { type Author } from "./AuthorManager";
import MediaLibrary from "./MediaLibrary";
import {
  EMPTY_POST,
  filterArticles,
  groupArticles,
  LANGS,
  NO_FILTER,
  type Article,
  type ArticleFilter,
  type PostDraft,
  type PostMeta,
  type StatusFilter,
} from "./post";
import { answerFromPost } from "./postAnswer";
import PostEditor from "./PostEditor";
import { formatSchedule, isScheduled, toLocalInput } from "./schedule";

interface Blog {
  id: number;
  blog_key: string;
  name: string;
  /**
   * Origin of the public blog whose page cache a save rebuilds. Configured
   * under Einstellungen → Blog, not here.
   */
  cache_url?: string | null;
}

/**
 * Blog-CMS — the CONTENT screen: pick a blog, pick an article, edit it.
 *
 * ### What is deliberately NOT here any more
 *
 * Adding and connecting a blog moved to **Einstellungen → Blog**
 * (`BlogRegistry.tsx`). Connection controls were sitting above the article list, on
 * the screen someone opens to write. This one answers a single question: what
 * does this article say.
 *
 * ### Stale-while-revalidate
 *
 * The blog list, the article list and the author list all read through
 * `useCachedJson`, so returning to this screen paints last visit's contents
 * immediately and refreshes them behind the user. A list being refreshed wears
 * `tds-stale` — dimmed and pulsing — because data that may already be wrong
 * must not look current.
 */
export default function BlogsList() {
  const blogsQuery = useCachedJson<{ blogs: Blog[] }>("/blogs");
  const blogs = useMemo(() => blogsQuery.data?.blogs ?? [], [blogsQuery.data]);
  const [selectedKey, setSelectedKey] = useState<string | null>(null);

  // Follow the registry: a blog that disappears (or the first one to arrive)
  // must not leave the screen pointing at nothing. Derived, not written back by
  // an effect: the effect's stale closure overwrote a click that landed before
  // it ran (seen in CI on the website CMS's twin of this screen).
  const selected = blogs.find((b) => b.blog_key === selectedKey) ?? blogs[0] ?? null;

  if (blogsQuery.loading) {
    return (
      <p>
        <Spinner />
      </p>
    );
  }

  if (blogsQuery.error && blogs.length === 0) {
    return (
      <Alert>
        Blogs konnten nicht geladen werden ({blogsQuery.error.message}).
      </Alert>
    );
  }

  if (blogs.length === 0) {
    return (
      <div className="tds-empty">
        <p>Noch kein Blog verbunden.</p>
        <p className="marginalia">
          Blogs werden unter <a className="link-underline" href="/einstellungen">Einstellungen → Blog</a>{" "}
          hinzugefügt. Dort liegt auch, wohin ein veröffentlichter Beitrag den Seiten-Cache
          schickt.
        </p>
      </div>
    );
  }

  return (
    <div
      className={staleClass(blogsQuery.stale, "blog-list tds-stack")}
      aria-busy={blogsQuery.stale}
    >
      {blogsQuery.error ? (
        <Alert>
          Die Blog-Liste konnte nicht aktualisiert werden ({blogsQuery.error.message}).
          Die angezeigten Daten können veraltet sein.
        </Alert>
      ) : null}
      {/* One blog is the overwhelmingly common case, so the picker only earns
          its space when there is a choice to make. */}
      {blogs.length > 1 ? (
        <div
          className="tds-toolbar"
          role="group"
          aria-label="Blog wählen"
        >
          {blogs.map((b) => (
            <button
              key={b.id}
              type="button"
              className={b.blog_key === selected?.blog_key ? "chip tds-tab chip--info" : "chip tds-tab chip--neutral"}
              aria-pressed={b.blog_key === selected?.blog_key}
              onClick={() => setSelectedKey(b.blog_key)}
            >
              {b.name}
              {b.blog_key === selected?.blog_key ? <TabIndicator group="blog-picker" /> : null}
            </button>
          ))}
        </div>
      ) : null}

      {selected ? (
        <Presence view={selected.blog_key}>
          <BlogPosts key={selected.blog_key} blog={selected} />
        </Presence>
      ) : null}
    </div>
  );
}

const BLOG_TABS = [
  ["posts", "Beiträge"],
  ["images", "Bilder"],
  ["authors", "Autoren"],
  ["translation", "Übersetzung"],
] as const;

type BlogTab = (typeof BLOG_TABS)[number][0];

/** One blog's articles, images and authors, plus the editor for the chosen article. */
function BlogPosts({ blog }: { blog: Blog }) {
  const postsQuery = useCachedJson<{ posts: PostMeta[] }>(`/blogs/${blog.blog_key}/posts`);
  const authorsQuery = useCachedJson<{ authors: Author[] }>("/blog/authors");
  const authors = useMemo(() => authorsQuery.data?.authors ?? [], [authorsQuery.data]);

  const [tab, setTab] = useState<BlogTab>("posts");
  const [filter, setFilter] = useState<ArticleFilter>(NO_FILTER);
  const articles = useMemo(() => groupArticles(postsQuery.data?.posts ?? []), [postsQuery.data]);
  const [editing, setEditing] = useState<PostDraft | null>(null);
  /** True when the editor targets an existing (blog, slug, lang) — locks slug/lang. */
  const [isExisting, setIsExisting] = useState(false);
  const [backfillStatus, setBackfillStatus] = useState<string | null>(null);
  const [cacheStatus, setCacheStatus] = useState<string | null>(null);

  const cacheConfigured = Boolean((blog.cache_url ?? "").trim());

  const backfill = async () => {
    setBackfillStatus("Übersetzungen werden erzeugt …");
    const res = await apiFetch(`/blogs/${blog.blog_key}/translations/backfill`, { method: "POST" }).catch(() => null);
    if (res === null) {
      // apiFetch rejects when the request never reaches the API; uncaught, the
      // progress line stayed on screen for good.
      setBackfillStatus(null);
      toast.danger("Übersetzungslauf fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (res.ok) {
      const d = await res.json().catch(() => ({}));
      setBackfillStatus(null);
      toast.success(`Fertig: ${d.created ?? 0} erstellt, ${d.skipped ?? 0} übersprungen.`);
      invalidate(`/blogs/${blog.blog_key}/`);
    } else if (res.status === 503) {
      // A missing key is a CONFIGURATION problem, not a transient outcome —
      // it stays on screen until someone sets the key.
      setBackfillStatus("Automatische Übersetzung ist nicht konfiguriert (Einstellungen → Blog).");
    } else {
      setBackfillStatus(null);
      toast.danger(`Übersetzungslauf fehlgeschlagen (HTTP ${res.status}).`);
    }
  };

  /**
   * Re-render the cached pages of ONE article.
   *
   * This is the case the whole page cache exists for: correcting one paragraph
   * used to cost a rebuild of the entire corpus. Publishing does it by itself —
   * this button is the catch-up for when that did not land.
   */
  const rebuildArticle = async (slug: string) => {
    setCacheStatus(`Seiten von „${slug}“ werden neu gebaut …`);
    const res = await sendJson(`/blogs/${blog.blog_key}/cache/rebuild`, "POST", { slug }).catch(() => null);
    if (res === null) {
      setCacheStatus(null);
      toast.danger("Cache-Neubau fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (res.ok) {
      setCacheStatus(null);
      toast.success(`Cache-Neubau für „${slug}“ wurde angefragt.`);
    } else if (res.status === 422) {
      // A persistent configuration gap, so it stays on screen: a vanishing
      // message would leave the operator pressing a button that can never work.
      setCacheStatus("Für diesen Blog ist keine Adresse hinterlegt (Einstellungen → Blog).");
    } else if (res.status === 503) {
      setCacheStatus("Der Seiten-Cache ist nicht vollständig konfiguriert (Token unter Einstellungen → Blog prüfen).");
    } else {
      setCacheStatus(null);
      toast.danger(`Cache-Neubau fehlgeschlagen (HTTP ${res.status}).`);
    }
  };

  const openPost = async (p: PostMeta) => {
    const res = await apiFetch(`/blogs/${blog.blog_key}/posts/${p.slug}?lang=${p.lang}`).catch(() => null);
    if (res === null) {
      toast.danger("Beitrag konnte nicht geladen werden, die API ist nicht erreichbar.");
      return;
    }
    if (!res.ok) {
      toast.danger(`Beitrag konnte nicht geladen werden (HTTP ${res.status}).`);
      return;
    }
    const d = await res.json();
    setIsExisting(true);
    setEditing({
      slug: p.slug,
      lang: p.lang,
      category: (d.category as string) ?? "allgemein",
      title: (d.title as string) ?? p.title,
      excerpt: (d.excerpt as string) ?? "",
      meta_description: (d.meta_description as string) ?? "",
      tags: (d.tags as string) ?? "",
      ...answerFromPost(d),
      cover_hint: (d.cover_hint as string) ?? "",
      body: (d.body as string) ?? "",
      author_id: (d.author_id as number) ?? 0,
      draft: Boolean(d.draft ?? p.draft),
      published_at: toLocalInput((d.published_at as string | null | undefined) ?? p.published_at),
    });
  };

  const newPost = (preset: Partial<PostDraft> = {}) => {
    setIsExisting(false);
    setEditing({ ...EMPTY_POST, ...preset });
  };

  const editor = editing ? (
      <PostEditor
        blogKey={blog.blog_key}
        post={editing}
        isExisting={isExisting}
        authors={authors}
        cacheConfigured={cacheConfigured}
        onDone={() => {
          setEditing(null);
          invalidate(`/blogs/${blog.blog_key}/`);
        }}
        onCancel={() => setEditing(null)}
      />
  ) : null;

  // Plain JSX, not an inner component (which would remount on every render).
  const list = (
    <div className="blog-posts tds-stack">
      <div className="tds-row tds-row--between">
        <h2>{blog.name}</h2>
        <button className="btn btn-primary" type="button" onClick={() => newPost()}>
          Neuer Beitrag
        </button>
      </div>
      <Tabs tabs={BLOG_TABS} value={tab} onChange={setTab} label="Bereiche des Blogs" idPrefix="blog" />

      <TabPanel idPrefix="blog" id="posts" active={tab === "posts"} className="tds-stack">
        {postsQuery.error ? (
          <Alert>
            {articles.length === 0
              ? `Beiträge konnten nicht geladen werden (${postsQuery.error.message}).`
              : `Die Beiträge konnten nicht aktualisiert werden (${postsQuery.error.message}). Die angezeigten Daten können veraltet sein.`}
          </Alert>
        ) : null}
        <Collapse open={Boolean(cacheStatus)}>
          <Alert tone="neutral">
            {cacheStatus}
          </Alert>
        </Collapse>
        {postsQuery.loading ? (
          <p>
            <Spinner />
          </p>
        ) : (
          <ArticleList
            articles={articles}
            origin={blog.cache_url}
            stale={postsQuery.stale}
            filter={filter}
            onFilter={setFilter}
            onOpen={(post) => void openPost(post)}
            onTranslate={(article, lang) => newPost({ slug: article.slug, lang, category: article.category || "allgemein" })}
            onRebuild={(slug) => void rebuildArticle(slug)}
          />
        )}
      </TabPanel>

      <TabPanel idPrefix="blog" id="images" active={tab === "images"} unmount>
        <MediaLibrary blogKey={blog.blog_key} />
      </TabPanel>

      <TabPanel idPrefix="blog" id="authors" active={tab === "authors"} unmount>
        <AuthorManager
          authors={authors}
          loading={authorsQuery.loading}
          stale={authorsQuery.stale}
          error={authorsQuery.error}
          onChange={() => invalidate("/blog/authors")}
        />
      </TabPanel>

      <TabPanel idPrefix="blog" id="translation" active={tab === "translation"} className="tds-stack">
        <p className="marginalia">
          Beim Speichern eines veröffentlichten Beitrags wird die Gegensprache per DeepL
          erzeugt (Schlüssel unter Einstellungen → Blog). Vorhandene Beiträge lassen
          sich hier nachziehen.
        </p>
        <Collapse open={Boolean(backfillStatus)}>
          <Alert tone="neutral">
            {backfillStatus}
          </Alert>
        </Collapse>
        <div className="tds-toolbar">
          <button className="btn btn-primary" type="button" onClick={backfill}>
            Übersetzungen nachziehen
          </button>
        </div>
      </TabPanel>
    </div>
  );

  // List <-> editor, cross-faded in place.
  const view = editing ? `edit-${isExisting ? `${editing.slug}-${editing.lang}` : "new"}` : "list";
  return <Presence view={view}>{editor ?? list}</Presence>;
}

const STATUS_FILTERS: ReadonlyArray<readonly [StatusFilter, string]> = [
  ["all", "Alle"],
  ["published", "Veröffentlicht"],
  ["scheduled", "Geplant"],
  ["draft", "Entwurf"],
  ["untranslated", "Nur in einer Sprache"],
];

/** The articles, one row each: what it is on the left, what can be done on the right. */
function ArticleList({
  articles,
  origin,
  stale,
  filter,
  onFilter,
  onOpen,
  onTranslate,
  onRebuild,
}: {
  articles: Article[];
  /** Address of the public blog; its visitor numbers stand beside each article. */
  origin: string | null | undefined;
  stale: boolean;
  filter: ArticleFilter;
  onFilter: (filter: ArticleFilter) => void;
  onOpen: (post: PostMeta) => void;
  onTranslate: (article: Article, lang: string) => void;
  onRebuild: (slug: string) => void;
}) {
  const stats = usePageStats(origin);
  if (articles.length === 0) return <p className="tds-empty">Noch keine Beiträge.</p>;

  const categories = [...new Set(articles.flatMap((a) => a.versions.map((v) => v.category ?? "")))].filter(Boolean).sort();
  const shown = filterArticles(articles, filter);

  return (
    <>
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <label className="tds-field-row">
          <span>Suche</span>
          <input
            className="field-boxed"
            type="search"
            value={filter.query}
            placeholder="Titel, Slug oder Autor"
            onChange={(e) => onFilter({ ...filter, query: e.target.value })}
          />
        </label>
        <label className="tds-field-row">
          <span>Status</span>
          <select
            className="field-boxed"
            value={filter.status}
            onChange={(e) => onFilter({ ...filter, status: e.target.value as StatusFilter })}
          >
            {STATUS_FILTERS.map(([id, label]) => (
              <option key={id} value={id}>{label}</option>
            ))}
          </select>
        </label>
        <label className="tds-field-row">
          <span>Kategorie</span>
          <select className="field-boxed" value={filter.category} onChange={(e) => onFilter({ ...filter, category: e.target.value })}>
            <option value="">Alle</option>
            {categories.map((category) => (
              <option key={category} value={category}>{category}</option>
            ))}
          </select>
        </label>
      </div>
      <p className="marginalia" aria-live="polite">
        {shown.length === articles.length ? `${articles.length} Beiträge` : `${shown.length} von ${articles.length} Beiträgen`}
      </p>
      {shown.length === 0 ? (
        <p className="tds-empty">Kein Beitrag passt zu dieser Auswahl.</p>
      ) : (
        <AnimatedList className={staleClass(stale, "tds-list")} aria-busy={stale}>
          {shown.map((article) => (
            <AnimatedItem key={article.slug} className="tds-list__row">
              <div className="flex items-start gap-3">
                {article.cover ? (
                  <img src={article.cover} alt="" width={64} height={48} loading="lazy" className="w-16 h-12 object-cover" />
                ) : null}
                <div className="tds-stack tds-stack--tight min-w-0">
                  <strong>{article.title}</strong>
                  <span className="marginalia break-all">
                    {[article.slug, article.category, article.author].filter(Boolean).join(" · ")}
                  </span>
                  <span className="tds-row">
                    {article.versions.map((version) => (
                      <VersionStatus key={version.lang} version={version} />
                    ))}
                  </span>
                  <PageStats stats={stats} pages={publicPages(article)} name={article.title} />
                </div>
              </div>
              <div className="tds-toolbar">
                {LANGS.map((lang) => {
                  const version = article.versions.find((v) => v.lang === lang);
                  return version ? (
                    <button
                      key={lang}
                      className="btn btn-ghost"
                      type="button"
                      aria-label={`${version.title} bearbeiten (${lang})`}
                      onClick={() => onOpen(version)}
                    >
                      {lang.toUpperCase()} bearbeiten
                    </button>
                  ) : (
                    <button
                      key={lang}
                      className="btn btn-ghost"
                      type="button"
                      aria-label={`${lang.toUpperCase()}-Fassung von ${article.slug} anlegen`}
                      onClick={() => onTranslate(article, lang)}
                    >
                      {lang.toUpperCase()} anlegen
                    </button>
                  );
                })}
                {/* Nothing of a draft is public, so there is nothing to rebuild. */}
                {article.versions.some((v) => !v.draft) ? (
                  <button
                    className="btn btn-ghost"
                    type="button"
                    title="Nur die Seiten dieses Beitrags neu rendern"
                    onClick={() => onRebuild(article.slug)}
                  >
                    Cache neu bauen
                  </button>
                ) : null}
              </div>
            </AnimatedItem>
          ))}
        </AnimatedList>
      )}
    </>
  );
}

/** The published language versions; a draft and a scheduled article have no page yet. */
function publicPages(article: Article): StatsPage[] {
  return article.versions
    .filter((v) => !v.draft && !isScheduled(v))
    .map((v) => ({ path: `${v.lang === "en" ? "/en" : ""}/${v.slug}`, label: v.lang.toUpperCase() }));
}

function VersionStatus({ version }: { version: PostMeta }) {
  const lang = version.lang.toUpperCase();
  const auto = version.machine_translated ? ", automatisch übersetzt" : "";
  if (isScheduled(version) && version.published_at) {
    return <span className="chip chip--info">{lang}: Geplant für {formatSchedule(version.published_at)}{auto}</span>;
  }
  return version.draft ? (
    <span className="chip chip--warning">{lang}: Entwurf{auto}</span>
  ) : (
    <span className="chip chip--success">{lang}: Veröffentlicht{auto}</span>
  );
}
