import { useRef, useState } from "react";
import { Alert, ConfirmDialog, Spinner, TabPanel, Tabs, toast } from "@tracht-digital-labs/tds-shared/components";
import { Collapse } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { FileDropZone } from "@tracht-digital-labs/tds-shared/dropzone";
// The escape-first renderer lives in tds-shared: the customer wiki renders
// handbook articles with the same function, and an XSS boundary must not
// exist twice.
import { renderMarkdown } from "@tracht-digital-labs/tds-shared/markdown";
import type { Author } from "./AuthorManager";
import { IMAGE_ACCEPT, imageKey, imageMarkdown, imageUrl, insertBlock, type BlogImage } from "./blogMedia";
import MediaLibrary, { AiMark, uploadImage } from "./MediaLibrary";
import { isImageUrl, slugFromTitle, type PostDraft } from "./post";
import { answerProblem, cleanFaq } from "./postAnswer";
import { PostAnswerFields } from "./PostAnswerFields";
import { formatSchedule, isScheduled } from "./schedule";
import ShortLinkPicker from "./ShortLinkPicker";

const EDITOR_TABS = [
  ["text", "Text"],
  ["cover", "Titelbild und Angaben"],
  ["search", "Suche und Antworten"],
] as const;

type EditorTab = (typeof EDITOR_TABS)[number][0];

/** One language version of an article. */
export default function PostEditor({
  blogKey,
  post,
  isExisting,
  authors,
  cacheConfigured,
  onDone,
  onCancel,
}: {
  blogKey: string;
  post: PostDraft;
  isExisting: boolean;
  authors: Author[];
  /** Whether this blog has a page-cache address — see the save message below. */
  cacheConfigured: boolean;
  onDone: () => void;
  onCancel: () => void;
}) {
  const [form, setForm] = useState<PostDraft>(post);
  const [status, setStatus] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState(false);
  const [tab, setTab] = useState<EditorTab>("text");
  const [picking, setPicking] = useState(false);
  /** Until the slug is typed by hand it follows the title. */
  const [slugTouched, setSlugTouched] = useState(isExisting || post.slug !== "");
  const bodyRef = useRef<HTMLTextAreaElement>(null);
  const [confirmDelete, setConfirmDelete] = useState(false);

  const set = <K extends keyof PostDraft>(field: K, value: PostDraft[K]) =>
    setForm((f) => ({ ...f, [field]: value }));

  const setTitle = (title: string) =>
    setForm((f) => ({ ...f, title, slug: slugTouched ? f.slug : slugFromTitle(title) }));

  /** Put a block or a link into the text where the cursor last stood. */
  const insert = (markdown: string, asBlock: boolean) => {
    const at = bodyRef.current?.selectionStart ?? form.body.length;
    const next = asBlock
      ? insertBlock(form.body, markdown, at)
      : { text: form.body.slice(0, at) + markdown + form.body.slice(at), cursor: at + markdown.length };
    set("body", next.text);
    // After React has written the new value, which moves the cursor to the end.
    requestAnimationFrame(() => {
      bodyRef.current?.focus();
      bodyRef.current?.setSelectionRange(next.cursor, next.cursor);
    });
  };

  const save = async () => {
    if (!/^[a-z0-9-]{2,64}$/.test(form.slug)) {
      setStatus("Slug muss kebab-case sein (a-z, 0-9, -).");
      setTab("text");
      return;
    }
    if (form.title.trim() === "" || form.body.trim() === "") {
      setStatus("Titel und Inhalt sind erforderlich.");
      setTab("text");
      return;
    }
    const answerIssue = answerProblem(form);
    if (answerIssue !== null) {
      setStatus(answerIssue);
      setTab("search");
      return;
    }
    setBusy(true);
    setStatus(null);
    const res = await sendJson(`/blogs/${blogKey}/posts/${form.slug}`, "PUT", {
        lang: form.lang,
        category: form.category.trim() || "allgemein",
        title: form.title.trim(),
        excerpt: form.excerpt.trim(),
        meta_description: form.meta_description.trim(),
        tags: form.tags.trim(),
        short_answer: form.short_answer.trim(),
        related_product: form.related_product.trim(),
        faq: cleanFaq(form.faq),
        cover_hint: form.cover_hint.trim(),
        body: form.body,
        author_id: form.author_id,
        draft: form.draft,
        // Berlin wall-clock without an offset, which the API reads in its own zone.
        published_at: form.draft ? "" : form.published_at,
      }).catch(() => null);
    setBusy(false);
    if (res === null) {
      // The editor stays open with everything typed into it.
      toast.danger("Speichern fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (!res.ok) {
      // Never swallow the status: it is what tells "session expired" from
      // "service down" apart in a bug report.
      toast.danger(`Speichern fehlgeschlagen (HTTP ${res.status}).`);
      return;
    }
    const body = (await res.json().catch(() => ({}))) as { cached?: boolean };
    // The API reports whether THIS article's pages were really asked to
    // re-render. A draft never triggers one, so inferring it from `ok` would
    // promise a rebuild after every draft save.
    const scheduled = isScheduled({ draft: form.draft, published_at: form.published_at || null });
    toast.success(
      scheduled
        ? `Beitrag geplant für ${formatSchedule(form.published_at)}. Er erscheint dann automatisch.`
        : body.cached === true
        ? "Beitrag gespeichert, der Neubau seiner Seiten wurde angefragt."
        : form.draft
          ? "Entwurf gespeichert. Entwürfe sind nicht öffentlich."
          : cacheConfigured
            ? "Beitrag gespeichert. Der Seiten-Cache konnte nicht angestoßen werden."
            : "Beitrag gespeichert. Für diesen Blog ist kein Seiten-Cache hinterlegt.",
    );
    onDone();
  };

  // This delete had NO confirmation at all — a single click on „Löschen" wiped
  // the post. It is now gated by the same <ConfirmDialog> as every other
  // destructive action.
  const remove = async () => {
    setBusy(true);
    const res = await apiFetch(`/blogs/${blogKey}/posts/${form.slug}?lang=${form.lang}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setConfirmDelete(false);
    if (res === null) {
      toast.danger("Löschen fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (res.ok) {
      toast.success("Beitrag gelöscht.");
      onDone();
    } else {
      toast.danger(`Löschen fehlgeschlagen (HTTP ${res.status}).`);
    }
  };

  return (
    <div className="blog-editor tds-stack">
      <button className="btn btn-ghost" type="button" onClick={onCancel}>← Beiträge</button>
      <h2>{isExisting ? "Beitrag bearbeiten" : "Neuer Beitrag"}</h2>

      <Tabs tabs={EDITOR_TABS} value={tab} onChange={setTab} label="Bereiche des Beitrags" idPrefix="post-editor" />

      <TabPanel idPrefix="post-editor" id="text" active={tab === "text"} className="tds-stack">
        <label className="tds-field-row">
          Titel
          <input className="field-boxed" value={form.title} onChange={(e) => setTitle(e.target.value)} placeholder="Titel des Beitrags" />
        </label>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <label className="tds-field-row">
            Slug
            <input className="field-boxed"
              value={form.slug}
              onChange={(e) => {
                setSlugTouched(true);
                set("slug", e.target.value);
              }}
              placeholder="mein-beitrag"
              disabled={isExisting}
            />
          </label>
          <label className="tds-field-row">
            Sprache
            <select className="field-boxed" value={form.lang} onChange={(e) => set("lang", e.target.value)} disabled={isExisting}>
              <option value="de">de</option>
              <option value="en">en</option>
            </select>
          </label>
          <label className="tds-field-row">
            Kategorie
            <input className="field-boxed" value={form.category} onChange={(e) => set("category", e.target.value)} placeholder="allgemein" />
          </label>
        </div>

        <div className="tds-field-row">
          <div className="tds-row tds-row--between">
            <span>Inhalt (Markdown)</span>
            <div className="tds-toolbar">
              {preview ? null : (
                <>
                  <ShortLinkPicker onPick={(markdown) => insert(markdown, false)} />
                  <button type="button" className="btn btn-ghost" aria-expanded={picking} onClick={() => setPicking((v) => !v)}>
                    Bild einfügen
                  </button>
                </>
              )}
              <button type="button" className="btn btn-ghost" onClick={() => setPreview((v) => !v)}>
                {preview ? "Bearbeiten" : "Vorschau"}
              </button>
            </div>
          </div>
          <Collapse open={picking && !preview}>
            <MediaLibrary
              blogKey={blogKey}
              pick={{
                label: "Einfügen",
                needsAlt: true,
                onPick: (image) => {
                  insert(imageMarkdown(image), true);
                  setPicking(false);
                },
              }}
            />
          </Collapse>
          {preview ? (
            <div
              className="blog-editor__preview prose"
              dangerouslySetInnerHTML={{ __html: renderMarkdown(form.body) }}
            />
          ) : (
            <textarea
              ref={bodyRef}
              className="field-boxed"
              aria-label="Inhalt (Markdown)"
              value={form.body}
              onChange={(e) => set("body", e.target.value)}
              rows={18}
              spellCheck={false}
              placeholder="# Überschrift&#10;&#10;Text in Markdown …"
            />
          )}
        </div>
      </TabPanel>

      <TabPanel idPrefix="post-editor" id="cover" active={tab === "cover"} className="tds-stack">
        <CoverField
          blogKey={blogKey}
          value={form.cover_hint}
          open={tab === "cover"}
          onChange={(value) => set("cover_hint", value)}
        />
        <label className="tds-field-row">
          Auszug
          <input className="field-boxed" value={form.excerpt} onChange={(e) => set("excerpt", e.target.value)} placeholder="Kurzbeschreibung (optional)" />
        </label>
        <label className="tds-field-row">
          Autor
          <select className="field-boxed" value={String(form.author_id)} onChange={(e) => set("author_id", Number(e.target.value))}>
            <option value="0">Kein Autor</option>
            {authors.map((a) => (
              <option key={a.id} value={a.id}>{a.name}</option>
            ))}
          </select>
        </label>
        <label className="tds-field-row">
          Tags / Keywords
          <input className="field-boxed"
            value={form.tags}
            onChange={(e) => set("tags", e.target.value)}
            maxLength={200}
            placeholder="komma, getrennt, keywords"
          />
        </label>
      </TabPanel>

      <TabPanel idPrefix="post-editor" id="search" active={tab === "search"} className="tds-stack">
        <label className="tds-field-row">
          Meta-Description (SEO)
          <input className="field-boxed"
            value={form.meta_description}
            onChange={(e) => set("meta_description", e.target.value)}
            maxLength={300}
            placeholder="Suchmaschinen-Beschreibung (≤160 Zeichen ideal)"
          />
        </label>
        <PostAnswerFields
          value={{ short_answer: form.short_answer, related_product: form.related_product, faq: form.faq }}
          onChange={(a) => setForm((f) => ({ ...f, ...a }))}
        />
      </TabPanel>

      <label className="blog-editor__publish">
        <input type="checkbox" checked={!form.draft} onChange={(e) => set("draft", !e.target.checked)} />
        Veröffentlichen (sonst Entwurf)
      </label>

      {form.draft ? null : (
        <div className="tds-field-row">
          <label htmlFor="blog-editor-published-at">Veröffentlichen am (Zeit in Berlin)</label>
          <input
            id="blog-editor-published-at"
            className="field-boxed"
            type="datetime-local"
            value={form.published_at}
            onChange={(e) => set("published_at", e.target.value)}
            aria-describedby="blog-editor-published-at-hint"
          />
          <span id="blog-editor-published-at-hint" className="text-xs opacity-70">
            Leer lassen für sofort. Ein Termin in der Zukunft plant den Beitrag: Er bleibt bis dahin
            unsichtbar und erscheint dann automatisch, mit bis zu 15 Minuten Verzögerung.
          </span>
        </div>
      )}

      {/* Validation only now — outcomes are toasts. */}
      <Collapse open={Boolean(status)}>
        <Alert>{status}</Alert>
      </Collapse>

      <div className="tds-toolbar">
        <button className="btn btn-primary" type="button" onClick={save} disabled={busy}>Speichern</button>
        {isExisting ? (
          <button type="button" className="btn btn-danger" onClick={() => setConfirmDelete(true)} disabled={busy}>Löschen</button>
        ) : null}
      </div>

      <ConfirmDialog
        open={confirmDelete}
        title={`Beitrag „${form.title || form.slug}“ löschen?`}
        message="Die Sprachfassung wird dauerhaft entfernt. Das lässt sich nicht rückgängig machen."
        busy={busy}
        onConfirm={() => void remove()}
        onCancel={() => setConfirmDelete(false)}
      />
    </div>
  );
}

/** How the blog crops the cover (Article.astro and listing.css in tds-blog-frontend). */
const COVER_CROPS = [
  ["Im Artikel", "aspect-[3/2]"],
  ["In der Übersicht", "aspect-video"],
] as const;

/** The article's cover: a preview as the blog crops it, a drop zone, and the library to reuse an image. */
function CoverField({
  blogKey,
  value,
  open,
  onChange,
}: {
  blogKey: string;
  value: string;
  /** The tab is showing; until then the library is not loaded. */
  open: boolean;
  onChange: (value: string) => void;
}) {
  const [choosing, setChoosing] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const chosen = isImageUrl(value);
  const key = chosen ? imageKey(value) : null;
  const library = useCachedJson<{ media: BlogImage[] }>(open && key ? `/blogs/${blogKey}/media` : null);
  const image = library.data?.media.find((m) => m.key === key);

  const choose = (image: BlogImage) => {
    onChange(imageUrl(image));
    setChoosing(false);
    setProblem(null);
  };

  const upload = async (file: File) => {
    setProblem(null);
    setUploading(true);
    const result = await uploadImage(blogKey, file);
    setUploading(false);
    if (result.image) choose(result.image);
    else setProblem(result.problem);
  };

  return (
    <section className="tds-stack tds-stack--tight">
      <div className="tds-row tds-row--between">
        <h3>Titelbild</h3>
        <div className="tds-toolbar">
          <button type="button" className="btn btn-ghost" aria-expanded={choosing} onClick={() => setChoosing((v) => !v)}>
            Aus vorhandenen wählen
          </button>
          {value !== "" ? (
            <button type="button" className="btn btn-ghost" onClick={() => onChange("")}>
              Titelbild entfernen
            </button>
          ) : null}
        </div>
      </div>
      {chosen ? (
        <div className="grid gap-4 sm:grid-cols-2 max-w-3xl">
          {COVER_CROPS.map(([where, crop]) => (
            <figure key={where} className="tds-stack tds-stack--tight">
              <span className="relative block">
                <img src={value} alt={`Titelbild-Vorschau: ${where}`} className={`w-full object-cover ${crop}`} />
                {image?.aiGenerated ? (
                  <span className="absolute right-2 bottom-2 px-2 rounded bg-black/65 text-white text-xs">KI-Bild</span>
                ) : null}
              </span>
              <figcaption className="marginalia">{where}</figcaption>
            </figure>
          ))}
        </div>
      ) : null}
      {image ? <AiMark blogKey={blogKey} image={image} /> : null}
      {value !== "" && !chosen ? <p className="marginalia">Hinterlegter Bild-Hinweis: {value}</p> : null}
      {value === "" ? <p className="marginalia">Ohne eigenes Titelbild gestaltet der Blog eines aus dem Titel.</p> : null}
      <FileDropZone
        label={chosen ? "Titelbild ersetzen" : "Titelbild auswählen"}
        hint="oder hierher ziehen · JPEG, PNG oder WebP"
        activeLabel="Loslassen, um es als Titelbild zu verwenden"
        accept={IMAGE_ACCEPT}
        disabled={uploading}
        onFiles={([file]) => {
          if (file) void upload(file);
        }}
      >
        {uploading ? <Spinner size="sm" /> : null}
      </FileDropZone>
      {problem ? <Alert>{problem}</Alert> : null}
      <Collapse open={open && choosing}>
        <MediaLibrary blogKey={blogKey} upload={false} pick={{ label: "Als Titelbild", onPick: choose }} />
      </Collapse>
    </section>
  );
}
