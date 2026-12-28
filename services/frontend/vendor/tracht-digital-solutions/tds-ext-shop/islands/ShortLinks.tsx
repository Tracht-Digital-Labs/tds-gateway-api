import { useState, type FormEvent } from "react";

import { apiFetch, describeFailureFrom, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { Alert, ConfirmDialog, FormAlert, Spinner } from "@tracht-digital-labs/tds-shared/components";
import { invalidate, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { toast } from "@tracht-digital-labs/tds-shared/toast";

interface ShortLink {
  id: number;
  slug: string;
  label: string;
  target: string;
  /** The address to use in an article. */
  url: string;
  active: boolean;
  /** Last 30 days. */
  clicks: number;
}

const EMPTY = { slug: "", label: "", target: "" };

/**
 * Affiliate short links. The partner address is kept here once, so a changed
 * partner tag does not mean editing every article.
 */
export default function ShortLinks() {
  const query = useCachedJson<{ links: ShortLink[] }>("/shop/links");
  const links = query.data?.links ?? [];
  const [form, setForm] = useState(EMPTY);
  /** The link being edited; null while the form creates a new one. */
  const [editing, setEditing] = useState<ShortLink | null>(null);
  const [removing, setRemoving] = useState<ShortLink | null>(null);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  const edit = (link: ShortLink | null) => {
    setEditing(link);
    setForm(link ?? EMPTY);
    setProblem(null);
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setProblem(null);
    const { slug, label, target } = form;
    const res = await (editing
      ? sendJson(`/shop/links/${editing.id}`, "PUT", { label, target })
      : sendJson("/shop/links", "POST", { slug, label, target })
    ).catch(() => null);
    setBusy(false);
    if (!res?.ok) {
      setProblem(await describeFailureFrom(res, "Speichern fehlgeschlagen"));
      return;
    }
    toast.success(editing ? "Link gespeichert." : "Link angelegt.");
    edit(null);
    invalidate("/shop/links");
  };

  const toggle = async (link: ShortLink) => {
    const res = await sendJson(`/shop/links/${link.id}`, "PUT", { active: !link.active }).catch(() => null);
    if (!res?.ok) {
      toast.danger(await describeFailureFrom(res, "Umschalten fehlgeschlagen"));
      return;
    }
    toast.success(link.active ? "Link ausgeschaltet." : "Link eingeschaltet.");
    invalidate("/shop/links");
  };

  const copy = async (link: ShortLink) => {
    try {
      await navigator.clipboard.writeText(link.url);
      toast.success("Adresse kopiert.");
    } catch {
      toast.danger("Kopieren nicht möglich. Die Adresse steht in der Zeile.");
    }
  };

  const remove = async () => {
    if (!removing) return;
    setBusy(true);
    const res = await apiFetch(`/shop/links/${removing.id}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setRemoving(null);
    if (!res?.ok) {
      toast.danger(await describeFailureFrom(res, "Löschen fehlgeschlagen"));
      return;
    }
    toast.success("Link gelöscht.");
    if (editing?.id === removing.id) edit(null);
    invalidate("/shop/links");
  };

  return (
    <div className="tds-stack tds-stack--loose">
      <form className="tds-card tds-stack" onSubmit={(e) => void submit(e)}>
        <h2>{editing ? `„${editing.label}“ bearbeiten` : "Neuer Link"}</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <label className="tds-field-row">
            <span>Bezeichnung</span>
            <input
              className="field-boxed"
              required
              maxLength={200}
              value={form.label}
              placeholder="Hosting bei Beispielpartner"
              onChange={(e) => setForm({ ...form, label: e.target.value })}
            />
          </label>
          <label className="tds-field-row">
            <span>Kürzel</span>
            <input
              className="field-boxed"
              required
              maxLength={64}
              value={form.slug}
              placeholder="hosting"
              disabled={editing !== null}
              onChange={(e) => setForm({ ...form, slug: e.target.value })}
            />
            <span className="marginalia">Ergibt die Adresse /go/{form.slug || "hosting"} und bleibt danach fest.</span>
          </label>
        </div>
        <label className="tds-field-row">
          <span>Partner-Adresse</span>
          <input
            className="field-boxed"
            type="url"
            required
            value={form.target}
            placeholder="https://…"
            onChange={(e) => setForm({ ...form, target: e.target.value })}
          />
          <span className="marginalia">Mit Partner-Kennung. Amazon-Produkte bitte als Produkt im Shop anlegen.</span>
        </label>
        <FormAlert message={problem} />
        <div className="tds-toolbar">
          {editing ? (
            <button type="button" className="btn btn-ghost" onClick={() => edit(null)}>
              Abbrechen
            </button>
          ) : null}
          <button type="submit" className="btn btn-primary" disabled={busy} aria-busy={busy}>
            {editing ? "Speichern" : "Anlegen"}
          </button>
        </div>
      </form>

      {query.error ? <Alert>Links konnten nicht geladen werden ({query.error.message}).</Alert> : null}
      {query.loading ? <Spinner /> : null}
      {!query.loading && !query.error && links.length === 0 ? <p className="tds-empty">Noch keine Links.</p> : null}
      {links.length > 0 ? (
        <ul className="tds-list">
          {links.map((link) => (
            <li className="tds-list__row" key={link.id}>
              <div className="tds-stack tds-stack--tight">
                <span className="tds-row">
                  <strong>{link.label}</strong>
                  <span className={link.active ? "chip chip--success" : "chip chip--neutral"}>
                    {link.active ? "Aktiv" : "Aus"}
                  </span>
                </span>
                <code className="break-all">{link.url}</code>
                <span className="marginalia break-all">
                  {link.clicks} Klicks in 30 Tagen · führt zu {link.target}
                </span>
              </div>
              <div className="tds-toolbar">
                <button type="button" className="btn btn-ghost" aria-label={`${link.label}: Adresse kopieren`} onClick={() => void copy(link)}>
                  Kopieren
                </button>
                <button type="button" className="btn btn-ghost" aria-label={`${link.label} bearbeiten`} onClick={() => edit(link)}>
                  Bearbeiten
                </button>
                <button
                  type="button"
                  className="btn btn-ghost"
                  aria-label={`${link.label} ${link.active ? "ausschalten" : "einschalten"}`}
                  onClick={() => void toggle(link)}
                >
                  {link.active ? "Ausschalten" : "Einschalten"}
                </button>
                <button type="button" className="btn btn-danger" aria-label={`${link.label} löschen`} onClick={() => setRemoving(link)}>
                  Löschen
                </button>
              </div>
            </li>
          ))}
        </ul>
      ) : null}
      <ConfirmDialog
        open={removing !== null}
        title={`Link „${removing?.label ?? ""}“ löschen?`}
        message="In Artikeln, die ihn verwenden, führt er danach ins Leere."
        busy={busy}
        onConfirm={() => void remove()}
        onCancel={() => setRemoving(null)}
      />
    </div>
  );
}
