import { useEffect, useState } from "react";
import { Alert, ConfirmDialog, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedItem, AnimatedList, Collapse } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { staleClass } from "@tracht-digital-labs/tds-shared/data";

export interface Author {
  id: number;
  user_id?: number | null;
  name: string;
  bio?: string | null;
  avatar_url?: string | null;
}

interface PanelUser {
  id: number;
  email: string;
  name?: string | null;
  isAdmin?: boolean;
  isBlogAuthor?: boolean;
}

/**
 * Edit one byline in place. Removing and re-adding an author would detach
 * every post (ON DELETE SET NULL), so a typo in a bio needs its own route.
 */
function AuthorEditRow({ author, onDone }: { author: Author; onDone: (saved: boolean) => void }) {
  const [name, setName] = useState(author.name);
  const [bio, setBio] = useState(author.bio ?? "");
  const [avatar, setAvatar] = useState(author.avatar_url ?? "");
  const [problem, setProblem] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const save = async () => {
    if (name.trim().length < 2) {
      setProblem("Name ist erforderlich.");
      return;
    }
    setSaving(true);
    const res = await sendJson(`/blog/authors/${author.id}`, "PUT", {
      name: name.trim(),
      bio: bio.trim(),
      avatar_url: avatar.trim(),
    }).catch(() => null);
    setSaving(false);
    if (res === null) {
      toast.danger("Speichern fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (!res.ok) {
      toast.danger(`Speichern fehlgeschlagen (HTTP ${res.status}).`);
      return;
    }
    toast.success("Autor gespeichert. Veröffentlichte Seiten zeigen die Änderung nach dem nächsten Cache-Neubau.");
    onDone(true);
  };

  return (
    <div className="flex flex-wrap items-end gap-2 w-full">
      <label className="tds-field-row">
        <span>Name</span>
        <input className="field-boxed" value={name} onChange={(e) => setName(e.target.value)} />
      </label>
      <label className="tds-field-row grow">
        <span>Kurzbio</span>
        <input className="field-boxed" value={bio} onChange={(e) => setBio(e.target.value)} />
      </label>
      <label className="tds-field-row">
        <span>Avatar-URL</span>
        <input className="field-boxed" value={avatar} onChange={(e) => setAvatar(e.target.value)} />
      </label>
      <button type="button" className="btn btn-primary" disabled={saving} onClick={() => void save()}>Speichern</button>
      <button type="button" className="btn" disabled={saving} onClick={() => onDone(false)}>Abbrechen</button>
      <Collapse open={Boolean(problem)}>
        <Alert>{problem}</Alert>
      </Collapse>
    </div>
  );
}

/** Manage the byline registry: list authors, add, edit or remove one. */
export default function AuthorManager({
  authors,
  loading,
  stale,
  error,
  onChange,
}: {
  authors: Author[];
  loading: boolean;
  stale: boolean;
  error: Error | null;
  onChange: () => void;
}) {
  const [name, setName] = useState("");
  const [bio, setBio] = useState("");
  const [avatar, setAvatar] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [panelUsers, setPanelUsers] = useState<PanelUser[]>([]);
  const [pickedUser, setPickedUser] = useState("");
  const [pendingDelete, setPendingDelete] = useState<Author | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);

  // Panel users eligible to be a byline: blog authors (admins are implicit).
  useEffect(() => {
    apiFetch("/auth/admin/users")
      .then((r) => (r.ok ? r.json() : { users: [] }))
      .then((d: { users?: PanelUser[] }) =>
        setPanelUsers((d.users ?? []).filter((u) => u.isBlogAuthor || u.isAdmin)))
      .catch(() => setPanelUsers([]));
  }, []);

  // user_ids already imported as a snapshot, so we don't offer them twice.
  const linkedUserIds = new Set(authors.map((a) => a.user_id).filter((v): v is number => typeof v === "number"));
  const importable = panelUsers.filter((u) => !linkedUserIds.has(u.id));

  const post = async (payload: Record<string, unknown>, reset?: () => void) => {
    const res = await sendJson("/blog/authors", "POST", payload).catch(() => null);
    if (res === null) {
      toast.danger("Speichern fehlgeschlagen, die API ist nicht erreichbar.");
      return;
    }
    if (res.ok) {
      reset?.();
      setStatus(null);
      onChange();
    } else {
      toast.danger(`Speichern fehlgeschlagen (HTTP ${res.status}).`);
    }
  };

  const add = () => {
    if (name.trim().length < 2) {
      setStatus("Name ist erforderlich.");
      return;
    }
    void post({ name: name.trim(), bio: bio.trim(), avatar_url: avatar.trim() }, () => {
      setName("");
      setBio("");
      setAvatar("");
    });
  };

  const importUser = () => {
    const u = panelUsers.find((x) => String(x.id) === pickedUser);
    if (!u) return;
    void post({ user_id: u.id, name: (u.name ?? u.email).trim() }, () => setPickedUser(""));
  };

  const confirmRemove = async () => {
    const a = pendingDelete;
    if (!a) return;
    setDeleting(true);
    try {
      const res = await apiFetch(`/blog/authors/${a.id}`, { method: "DELETE" });
      setPendingDelete(null);
      if (res.ok) onChange();
    } catch {
      // apiFetch rejects when the request never reaches the API; without this
      // the rejection went unhandled and the dialog stayed open on nothing.
      setPendingDelete(null);
      toast.danger("Löschen fehlgeschlagen, die API ist nicht erreichbar.");
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="blog-authors">
      {error ? (
        <Alert>
          {authors.length === 0
            ? `Autoren konnten nicht geladen werden (${error.message}).`
            : `Die Autoren konnten nicht aktualisiert werden (${error.message}). Die angezeigten Daten können veraltet sein.`}
        </Alert>
      ) : null}
      {loading ? (
        <p><Spinner /></p>
      ) : authors.length === 0 ? (
        <p className="text-xs opacity-60">Noch keine Autoren.</p>
      ) : (
        <AnimatedList className={staleClass(stale, "tds-list")} aria-busy={stale}>
          {authors.map((a) => (
            <AnimatedItem key={a.id} className="tds-list__row">
              {editingId === a.id ? (
                <AuthorEditRow
                  author={a}
                  onDone={(saved) => {
                    setEditingId(null);
                    if (saved) onChange();
                  }}
                />
              ) : (
                <>
                  <div>
                    <span className="tds-row">
                      <strong>{a.name}</strong>
                      {a.user_id ? <span className="chip chip--cat-violet">Panel-Nutzer</span> : null}
                    </span>
                    {a.bio ? <span className="marginalia">{a.bio}</span> : null}
                  </div>
                  <div className="tds-toolbar">
                    <button type="button" className="btn btn-ghost" onClick={() => setEditingId(a.id)}>Bearbeiten</button>
                    <button type="button" className="btn btn-danger" onClick={() => setPendingDelete(a)}>Entfernen</button>
                  </div>
                </>
              )}
            </AnimatedItem>
          ))}
        </AnimatedList>
      )}

      <ConfirmDialog
        open={pendingDelete !== null}
        title={`Autor „${pendingDelete?.name ?? ""}“ entfernen?`}
        message="Bestehende Beiträge behalten die Byline nicht."
        confirmLabel="Entfernen"
        busy={deleting}
        onConfirm={() => void confirmRemove()}
        onCancel={() => setPendingDelete(null)}
      />

      {importable.length > 0 ? (
        <div className="flex flex-wrap items-end gap-2 mt-3">
          {/* A real label: the loose "Aus Panel-Nutzer:" text beside the
              select named nothing, so the select announced as an unnamed
              combobox. */}
          <label className="tds-field-row">
            <span>Aus Panel-Nutzer</span>
            <select className="field-boxed" value={pickedUser} onChange={(e) => setPickedUser(e.target.value)}>
              <option value="">Nutzer wählen</option>
              {importable.map((u) => (
                <option key={u.id} value={u.id}>{u.name ?? u.email}</option>
              ))}
            </select>
          </label>
          <button className="btn btn-primary" type="button" onClick={importUser} disabled={pickedUser === ""}>Als Autor übernehmen</button>
        </div>
      ) : null}

      {/* Visible labels: placeholders alone vanish on the first keystroke and
          are skipped by many screen readers. */}
      <div className="flex flex-wrap items-end gap-2 mt-2">
        <label className="tds-field-row">
          <span>Gast-Autor</span>
          <input className="field-boxed" value={name} onChange={(e) => setName(e.target.value)} placeholder="Name (Gast-Autor)" />
        </label>
        <label className="tds-field-row">
          <span>Kurzbio</span>
          <input className="field-boxed" value={bio} onChange={(e) => setBio(e.target.value)} placeholder="Kurzbio (optional)" />
        </label>
        <label className="tds-field-row">
          <span>Avatar-URL</span>
          <input className="field-boxed" value={avatar} onChange={(e) => setAvatar(e.target.value)} placeholder="Avatar-URL (optional)" />
        </label>
        <button className="btn btn-primary" type="button" onClick={add}>Autor hinzufügen</button>
      </div>
      {/* Validation only now — outcomes are toasts. */}
      <Collapse open={Boolean(status)}>
        <Alert>{status}</Alert>
      </Collapse>
    </div>
  );
}
