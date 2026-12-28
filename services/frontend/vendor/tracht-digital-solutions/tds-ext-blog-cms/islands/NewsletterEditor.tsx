import { useState } from "react";
import { Alert, toast } from "@tracht-digital-labs/tds-shared/components";
import { describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { sendFailure } from "./newsletterSend";

export interface IssueDraft {
  /** null until the issue is saved for the first time. */
  id: number | null;
  lang: string;
  subject: string;
  intro: string;
  post_slugs: string[];
}

interface Post {
  slug: string;
  lang: string;
  title: string;
}

/** The API's limit (`NewsletterRoutes::POSTS_MAX`). */
const POSTS_MAX = 10;

/** Write one issue: subject, introduction and the articles it links to. */
export default function NewsletterEditor({ blogKey, draft, onClose }: { blogKey: string; draft: IssueDraft; onClose: () => void }) {
  const base = `/blogs/${blogKey}/newsletter`;
  const [form, setForm] = useState<IssueDraft>(draft);
  const [testEmail, setTestEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const postsQuery = useCachedJson<{ posts: Post[] }>(`${base}/posts`);
  const published = (postsQuery.data?.posts ?? []).filter((p) => p.lang === form.lang);
  // A post taken offline after it was selected stays listed: it blocks the
  // sending, so there has to be a way to deselect it.
  const withdrawn = postsQuery.data
    ? form.post_slugs
        .filter((slug) => !published.some((p) => p.slug === slug))
        .map((slug) => ({ slug, lang: form.lang, title: `${slug} (nicht in der Liste der veröffentlichten Beiträge)` }))
    : [];
  const posts = [...withdrawn, ...published];

  const set = <K extends keyof IssueDraft>(key: K, value: IssueDraft[K]) => setForm((f) => ({ ...f, [key]: value }));

  /** Save and return the issue's id, or null when it did not work. */
  const save = async (): Promise<number | null> => {
    if (form.subject.trim() === "" || (form.intro.trim() === "" && form.post_slugs.length === 0)) {
      setProblem("Bitte geben Sie einen Betreff an, dazu eine Einleitung oder mindestens einen Beitrag.");
      return null;
    }
    setProblem(null);
    const { id, lang, subject, intro, post_slugs } = form;
    const res = await sendJson(id === null ? `${base}/issues` : `${base}/issues/${id}`, id === null ? "POST" : "PUT", { lang, subject, intro, post_slugs }).catch(() => null);
    if (!res?.ok) {
      toast.danger(describeFailure(res, "Speichern fehlgeschlagen"));
      return null;
    }
    const saved = id ?? ((await res.json()) as { id: number }).id;
    set("id", saved);
    return saved;
  };

  const saveAndClose = async () => {
    setBusy(true);
    const id = await save();
    setBusy(false);
    if (id === null) return;
    toast.success("Entwurf gespeichert.");
    onClose();
  };

  const test = async () => {
    setBusy(true);
    const id = await save();
    if (id !== null) {
      const res = await sendJson(`${base}/issues/${id}/test`, "POST", { email: testEmail.trim() }).catch(() => null);
      if (res?.ok) toast.success(`Testmail an ${testEmail.trim()} verschickt.`);
      else if (res?.status === 422) setProblem("Bitte geben Sie eine gültige E-Mail-Adresse für die Testmail an.");
      else if (res?.status === 409) setProblem("Ein ausgewählter Beitrag ist nicht mehr veröffentlicht.");
      else setProblem(await sendFailure(res, "Testmail fehlgeschlagen"));
    }
    setBusy(false);
  };

  return (
    <div className="tds-stack">
      <h2>{draft.id === null ? "Neue Ausgabe" : "Ausgabe bearbeiten"}</h2>
      {problem ? <Alert>{problem}</Alert> : null}
      <label className="tds-field-row">
        Sprache
        {/* Articles belong to one language, so the selection starts over. */}
        <select className="field-boxed" value={form.lang} onChange={(e) => setForm((f) => ({ ...f, lang: e.target.value, post_slugs: [] }))}>
          <option value="de">Deutsch</option>
          <option value="en">Englisch</option>
        </select>
      </label>
      <label className="tds-field-row">
        Betreff
        <input className="field-boxed" maxLength={200} value={form.subject} onChange={(e) => set("subject", e.target.value)} />
      </label>
      <label className="tds-field-row">
        Einleitung (reiner Text, eine Leerzeile trennt Absätze)
        <textarea className="field-boxed" rows={8} maxLength={5000} value={form.intro} onChange={(e) => set("intro", e.target.value)} />
      </label>
      <fieldset>
        <legend>Beiträge ({form.post_slugs.length} von höchstens {POSTS_MAX})</legend>
        {postsQuery.error ? <Alert>Beiträge konnten nicht geladen werden ({postsQuery.error.message}).</Alert> : null}
        {postsQuery.data && posts.length === 0 ? <p className="tds-empty">Keine veröffentlichten Beiträge in dieser Sprache.</p> : null}
        <ul className="tds-list">
          {posts.map((p) => {
            const checked = form.post_slugs.includes(p.slug);
            return (
              <li key={p.slug} className="tds-list__row">
                <label className="tds-toggle-row">
                  <input
                    type="checkbox"
                    checked={checked}
                    disabled={!checked && form.post_slugs.length >= POSTS_MAX}
                    onChange={() => set("post_slugs", checked ? form.post_slugs.filter((s) => s !== p.slug) : [...form.post_slugs, p.slug])}
                  />
                  {p.title}
                </label>
              </li>
            );
          })}
        </ul>
      </fieldset>
      <div className="tds-toolbar">
        <input className="field-boxed" type="email" aria-label="Adresse für die Testmail" placeholder="Adresse für die Testmail" value={testEmail} onChange={(e) => setTestEmail(e.target.value)} />
        <button className="btn btn-ghost" type="button" disabled={busy || testEmail.trim() === ""} onClick={() => void test()}>Speichern und Testmail senden</button>
      </div>
      <div className="tds-toolbar">
        <button className="btn btn-primary" type="button" disabled={busy} onClick={() => void saveAndClose()}>Entwurf speichern</button>
        <button className="btn btn-ghost" type="button" disabled={busy} onClick={onClose}>Abbrechen</button>
      </div>
    </div>
  );
}
